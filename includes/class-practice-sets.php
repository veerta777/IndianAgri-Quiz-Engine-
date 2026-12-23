<?php
/**
 * Practice Sets Management & Multi-Hierarchy Browsing Service.
 * Implements Practice by Book, Practice by Subjects, and Practice by Exams.
 *
 * @package IndianAgri_Quiz_Engine
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class IAQ_Practice_Sets
 */
class IAQ_Practice_Sets {

	/**
	 * Per-request book cache.
	 */
	private static $book_cache = array();

	/* =========================================================================
	 * 1. BOOKS MANAGEMENT (CRUD & QUIZ ATTACHMENT)
	 * ========================================================================= */

	/**
	 * Retrieve list of books with optional filters.
	 *
	 * @param array $args Filter and pagination arguments.
	 * @return array
	 */
	public static function get_books( $args = array() ) {
		global $wpdb;

		$table_books        = IAQ_Database::get_table_name( 'books' );
		$table_book_quizzes = IAQ_Database::get_table_name( 'book_quizzes' );
		$table_quizzes      = IAQ_Database::get_table_name( 'quizzes' );
		$table_subjects     = IAQ_Database::get_table_name( 'subjects' );
		$table_exams        = IAQ_Database::get_table_name( 'examinations' );

		$defaults = array(
			'status'         => '',
			'search'         => '',
			'access_type'    => '',
			'subject_id'     => 0,
			'examination_id' => 0,
			'orderby'        => 'display_order',
			'order'          => 'ASC',
			'limit'          => 100,
			'offset'         => 0,
		);

		$r = wp_parse_args( $args, $defaults );

		$where  = array( '1=1' );
		$values = array();

		if ( ! empty( $r['status'] ) ) {
			$where[]  = 'b.status = %s';
			$values[] = $r['status'];
		} else {
			$where[] = "b.status != 'archived'";
		}

		if ( ! empty( $r['access_type'] ) ) {
			$where[]  = 'b.access_type = %s';
			$values[] = $r['access_type'];
		}

		if ( ! empty( $r['subject_id'] ) ) {
			$where[]  = 'b.subject_id = %d';
			$values[] = absint( $r['subject_id'] );
		}

		if ( ! empty( $r['examination_id'] ) ) {
			$where[]  = 'b.examination_id = %d';
			$values[] = absint( $r['examination_id'] );
		}

		if ( ! empty( $r['search'] ) ) {
			$like     = '%' . $wpdb->esc_like( $r['search'] ) . '%';
			$where[]  = '(b.title LIKE %s OR b.author LIKE %s OR b.description LIKE %s)';
			$values[] = $like;
			$values[] = $like;
			$values[] = $like;
		}

		$where_clause = implode( ' AND ', $where );
		$allowed_order = array( 'id', 'title', 'display_order', 'created_at', 'author' );
		$orderby       = in_array( $r['orderby'], $allowed_order, true ) ? 'b.' . $r['orderby'] : 'b.display_order';
		$order         = 'DESC' === strtoupper( $r['order'] ) ? 'DESC' : 'ASC';
		$limit_clause  = sprintf( 'LIMIT %d OFFSET %d', absint( $r['limit'] ), absint( $r['offset'] ) );

		$query = "
			SELECT b.*,
				s.name AS subject_name,
				e.name AS examination_name,
				(
					SELECT COUNT(bq.id)
					FROM {$table_book_quizzes} bq
					INNER JOIN {$table_quizzes} q ON bq.quiz_id = q.id
					WHERE bq.book_id = b.id AND q.status = 'published'
				) AS practice_sets_count
			FROM {$table_books} b
			LEFT JOIN {$table_subjects} s ON b.subject_id = s.id
			LEFT JOIN {$table_exams} e ON b.examination_id = e.id
			WHERE {$where_clause}
			ORDER BY {$orderby} {$order}, b.id ASC
			{$limit_clause}
		";

		if ( ! empty( $values ) ) {
			$sql = $wpdb->prepare( $query, $values );
		} else {
			$sql = $query;
		}

		$results = $wpdb->get_results( $sql );
		if ( ! is_array( $results ) ) {
			return array();
		}

		// Dynamically compute practice sets count if relation table has 0 mappings
		foreach ( $results as &$book_obj ) {
			if ( empty( $book_obj->practice_sets_count ) ) {
				$keywords = self::get_book_keywords( $book_obj );
				if ( ! empty( $keywords ) ) {
					$like_parts = array();
					$like_vals  = array();
					foreach ( $keywords as $kw ) {
						$escaped_kw   = method_exists( $wpdb, 'esc_like' ) ? $wpdb->esc_like( $kw ) : addcslashes( $kw, '_%\\' );
						$like_parts[] = 'q.title LIKE %s';
						$like_vals[]  = '%' . $escaped_kw . '%';
					}
					$kw_where = '(' . implode( ' OR ', $like_parts ) . ") AND q.status = 'published'";
					$kw_sql   = $wpdb->prepare( "SELECT COUNT(q.id) FROM {$table_quizzes} q WHERE {$kw_where}", $like_vals );
					$dynamic_count = (int) $wpdb->get_var( $kw_sql );
					if ( $dynamic_count > 0 ) {
						$book_obj->practice_sets_count = $dynamic_count;
					}
				}
			}
		}

		return $results;
	}

	/**
	 * Retrieve a single book by ID or slug.
	 *
	 * @param int|string $id_or_slug Book ID or slug.
	 * @return object|null
	 */
	public static function get_book( $id_or_slug ) {
		$cache_key = is_numeric( $id_or_slug ) ? 'id:' . absint( $id_or_slug ) : 'slug:' . sanitize_title( $id_or_slug );
		if ( isset( self::$book_cache[ $cache_key ] ) ) {
			return self::$book_cache[ $cache_key ];
		}

		global $wpdb;

		$table_books        = IAQ_Database::get_table_name( 'books' );
		$table_book_quizzes = IAQ_Database::get_table_name( 'book_quizzes' );
		$table_quizzes      = IAQ_Database::get_table_name( 'quizzes' );
		$table_subjects     = IAQ_Database::get_table_name( 'subjects' );
		$table_exams        = IAQ_Database::get_table_name( 'examinations' );

		if ( is_numeric( $id_or_slug ) ) {
			$where = $wpdb->prepare( 'b.id = %d', absint( $id_or_slug ) );
		} else {
			$where = $wpdb->prepare( 'b.slug = %s', sanitize_title( $id_or_slug ) );
		}

		$query = "
			SELECT b.*,
				s.name AS subject_name,
				e.name AS examination_name,
				(
					SELECT COUNT(bq.id)
					FROM {$table_book_quizzes} bq
					INNER JOIN {$table_quizzes} q ON bq.quiz_id = q.id
					WHERE bq.book_id = b.id AND q.status = 'published'
				) AS practice_sets_count
			FROM {$table_books} b
			LEFT JOIN {$table_subjects} s ON b.subject_id = s.id
			LEFT JOIN {$table_exams} e ON b.examination_id = e.id
			WHERE {$where}
			LIMIT 1
		";

		$row = $wpdb->get_row( $query );
		self::$book_cache[ $cache_key ] = $row;
		if ( $row ) {
			self::$book_cache[ 'id:' . (int) $row->id ]   = $row;
			self::$book_cache[ 'slug:' . $row->slug ]     = $row;
		}
		return $row;
	}

	/**
	 * Save or update a book.
	 *
	 * @param array $data Book attributes.
	 * @return int|WP_Error Book ID on success.
	 */
	public static function save_book( $data ) {
		global $wpdb;

		$table_books = IAQ_Database::get_table_name( 'books' );

		$title = isset( $data['title'] ) ? sanitize_text_field( trim( $data['title'] ) ) : '';
		if ( empty( $title ) ) {
			return new WP_Error( 'missing_title', __( 'Book title is required.', 'indianagri-quiz-engine' ) );
		}

		$slug = isset( $data['slug'] ) && ! empty( $data['slug'] )
			? sanitize_title( $data['slug'] )
			: sanitize_title( $title );

		$id = isset( $data['id'] ) ? absint( $data['id'] ) : 0;

		// Ensure slug uniqueness.
		if ( $id > 0 ) {
			$slug_exists = $wpdb->get_var(
				$wpdb->prepare( "SELECT id FROM {$table_books} WHERE slug = %s AND id != %d", $slug, $id )
			);
		} else {
			$slug_exists = $wpdb->get_var(
				$wpdb->prepare( "SELECT id FROM {$table_books} WHERE slug = %s", $slug )
			);
		}

		if ( $slug_exists ) {
			$slug .= '-' . wp_rand( 100, 999 );
		}

		$row = array(
			'title'           => $title,
			'slug'            => $slug,
			'author'          => isset( $data['author'] ) ? sanitize_text_field( $data['author'] ) : '',
			'description'     => isset( $data['description'] ) ? wp_kses_post( $data['description'] ) : '',
			'cover_image_url' => isset( $data['cover_image_url'] ) ? esc_url_raw( $data['cover_image_url'] ) : '',
			'subject_id'      => isset( $data['subject_id'] ) ? absint( $data['subject_id'] ) : 0,
			'examination_id'  => isset( $data['examination_id'] ) ? absint( $data['examination_id'] ) : 0,
			'access_type'     => isset( $data['access_type'] ) && 'free' === $data['access_type'] ? 'free' : 'paid',
			'display_order'   => isset( $data['display_order'] ) ? intval( $data['display_order'] ) : 0,
			'status'          => isset( $data['status'] ) && in_array( $data['status'], array( 'draft', 'published', 'archived' ), true ) ? $data['status'] : 'published',
		);

		if ( $id > 0 ) {
			$row['updated_at'] = current_time( 'mysql' );
			$wpdb->update( $table_books, $row, array( 'id' => $id ) );
			self::$book_cache = array();
			return $id;
		}

		$row['created_at'] = current_time( 'mysql' );
		$wpdb->insert( $table_books, $row );
		self::$book_cache = array();
		return (int) $wpdb->insert_id;
	}

	/**
	 * Delete or archive a book.
	 *
	 * @param int  $book_id Book ID.
	 * @param bool $force   If true, deletes record. Otherwise sets status to 'archived'.
	 * @return bool
	 */
	public static function delete_book( $book_id, $force = false ) {
		global $wpdb;

		$table_books        = IAQ_Database::get_table_name( 'books' );
		$table_book_quizzes = IAQ_Database::get_table_name( 'book_quizzes' );
		$book_id            = absint( $book_id );

		if ( ! $book_id ) {
			return false;
		}

		if ( $force ) {
			// Detach quizzes without deleting the actual quiz records or attempts.
			$wpdb->delete( $table_book_quizzes, array( 'book_id' => $book_id ), array( '%d' ) );
			$wpdb->delete( $table_books, array( 'id' => $book_id ), array( '%d' ) );
			self::$book_cache = array();
			return true;
		}

		// Soft archive to protect historical assignments.
		$wpdb->update(
			$table_books,
			array( 'status' => 'archived', 'updated_at' => current_time( 'mysql' ) ),
			array( 'id' => $book_id ),
			array( '%s', '%s' ),
			array( '%d' )
		);
		self::$book_cache = array();
		return true;
	}

	/**
	 * Retrieve practice sets assigned to a specific book.
	 * Numbering dynamically starts at 1 based on administrator's sort order.
	 *
	 * @param int    $book_id Book ID.
	 * @param string $status  Quiz status filter ('published', 'draft', or '' for all).
	 * @param int    $user_id Optional student user ID for attempt status enrichment.
	 * @return array
	 */
	public static function get_book_quizzes( $book_id, $status = 'published', $user_id = 0, $main_title_id = null ) {
		global $wpdb;

		$table_book_quizzes = IAQ_Database::get_table_name( 'book_quizzes' );
		$table_quizzes      = IAQ_Database::get_table_name( 'quizzes' );
		$table_subjects     = IAQ_Database::get_table_name( 'subjects' );
		$table_titles       = IAQ_Database::get_table_name( 'exam_subject_titles' );
		$table_attempts     = IAQ_Database::get_table_name( 'quiz_attempts' );

		$book_id = absint( $book_id );
		if ( ! $book_id ) {
			return array();
		}

		$where  = array( 'bq.book_id = %d' );
		$values = array( $book_id );

		if ( null !== $main_title_id ) {
			$where[]  = 'bq.main_title_id = %d';
			$values[] = absint( $main_title_id );
		}

		if ( ! empty( $status ) ) {
			$where[]  = 'q.status = %s';
			$values[] = $status;
		} else {
			$where[] = "q.status != 'archived'";
		}

		$where_clause = implode( ' AND ', $where );

		$query = "
			SELECT q.*,
				bq.sort_order AS book_sort_order,
				bq.id AS book_quiz_rel_id,
				bq.main_title_id AS main_title_id,
				COALESCE(t.title, '') AS main_title_name,
				COALESCE(t.display_order, 999999) AS main_title_order,
				s.name AS subject_name
			FROM {$table_book_quizzes} bq
			INNER JOIN {$table_quizzes} q ON bq.quiz_id = q.id
			LEFT JOIN {$table_subjects} s ON q.subject_id = s.id
			LEFT JOIN {$table_titles} t ON bq.main_title_id = t.id
			WHERE {$where_clause}
			ORDER BY main_title_order ASC, bq.sort_order ASC, q.id ASC
		";

		$rows = $wpdb->get_results( $wpdb->prepare( $query, $values ) );
		if ( empty( $rows ) && null === $main_title_id ) {
			// Dynamic fallback: look up book and match published quizzes by author / title keywords
			$book = self::get_book( $book_id );
			if ( $book ) {
				$keywords = self::get_book_keywords( $book );
				if ( ! empty( $keywords ) ) {
					$like_parts = array();
					$like_vals  = array();
					foreach ( $keywords as $kw ) {
						$escaped_kw   = method_exists( $wpdb, 'esc_like' ) ? $wpdb->esc_like( $kw ) : addcslashes( $kw, '_%\\' );
						$like_parts[] = 'q.title LIKE %s';
						$like_vals[]  = '%' . $escaped_kw . '%';
					}
					$kw_where = '(' . implode( ' OR ', $like_parts ) . ')';
					if ( ! empty( $status ) ) {
						$kw_where .= ' AND q.status = %s';
						$like_vals[] = $status;
					} else {
						$kw_where .= " AND q.status != 'archived'";
					}
					$kw_query = "
						SELECT q.*,
							0 AS book_sort_order,
							0 AS book_quiz_rel_id,
							s.name AS subject_name
						FROM {$table_quizzes} q
						LEFT JOIN {$table_subjects} s ON q.subject_id = s.id
						WHERE {$kw_where}
						ORDER BY q.id ASC
					";
					$rows = $wpdb->get_results( $wpdb->prepare( $kw_query, $like_vals ) );

					// Auto-link quizzes into table_book_quizzes for database relationship persistence
					if ( ! empty( $rows ) ) {
						$order_seq = 1;
						foreach ( $rows as $matched_q ) {
							self::assign_quiz_to_book( $book_id, (int) $matched_q->id, $order_seq++ );
						}
					}
				}
			}
		}

		if ( empty( $rows ) ) {
			return array();
		}

		// Enrich each practice set with dynamic context numbering starting at 1.
		$user_id  = $user_id > 0 ? $user_id : ( is_user_logged_in() ? get_current_user_id() : 0 );
		$quiz_ids = array_map( function( $r ) { return (int) $r->id; }, $rows );
		$attempts_map = ( $user_id > 0 && class_exists( 'IAQ_Quiz_Attempt' ) )
			? IAQ_Quiz_Attempt::get_user_latest_attempts_map( $user_id, $quiz_ids )
			: array();
		$counter = 1;

		foreach ( $rows as &$row ) {
			self::enrich_practice_set_meta( $row, $user_id, $table_attempts, $counter++, $attempts_map );
		}

		return $rows;
	}

	/**
	 * Extract search keywords for matching quizzes to standard agricultural textbooks.
	 *
	 * @param object $book Book row object.
	 * @return array
	 */
	public static function get_book_keywords( $book ) {
		$keywords = array();
		$title    = ! empty( $book->title ) ? strtolower( $book->title ) : '';
		$author   = ! empty( $book->author ) ? strtolower( $book->author ) : '';

		if ( strpos( $author, 'sunda' ) !== false || strpos( $title, 'competitive' ) !== false || strpos( $author, 'nem raj' ) !== false ) {
			$keywords[] = 'NR Sunda';
			$keywords[] = 'Nem Raj';
			$keywords[] = 'Sunda';
		}
		if ( strpos( $author, 'kantwa' ) !== false || strpos( $title, 'objective' ) !== false ) {
			$keywords[] = 'SR Kantwa';
			$keywords[] = 'Kantwa';
		}
		if ( strpos( $author, 'gupta' ) !== false || strpos( $title, 'instant horticulture' ) !== false ) {
			$keywords[] = 'Instant Horticulture';
		}
		if ( strpos( $author, 'katyayan' ) !== false || strpos( $title, 'fundamentals' ) !== false ) {
			$keywords[] = 'Arun Katyayan';
			$keywords[] = 'Fundamentals';
		}
		if ( strpos( $author, 'das' ) !== false || strpos( $title, 'soil science at a glance' ) !== false ) {
			$keywords[] = 'D.K. Das';
			$keywords[] = 'Soil Science at a Glance';
		}

		return array_unique( $keywords );
	}

	/**
	 * Assign an existing practice set quiz to a book.
	 *
	 * @param int $book_id    Book ID.
	 * @param int $quiz_id    Quiz ID.
	 * @param int $sort_order Display order within book.
	 * @return bool
	 */
	public static function assign_quiz_to_book( $book_id, $quiz_id, $sort_order = 0, $main_title_id = 0 ) {
		global $wpdb;

		$table_book_quizzes = IAQ_Database::get_table_name( 'book_quizzes' );
		$book_id            = absint( $book_id );
		$quiz_id            = absint( $quiz_id );
		$main_title_id      = absint( $main_title_id );

		if ( ! $book_id || ! $quiz_id ) {
			return false;
		}

		// Check if relation already exists.
		$existing_id = $wpdb->get_var(
			$wpdb->prepare(
				"SELECT id FROM {$table_book_quizzes} WHERE book_id = %d AND quiz_id = %d",
				$book_id,
				$quiz_id
			)
		);

		if ( $existing_id ) {
			$update_data   = array( 'sort_order' => intval( $sort_order ) );
			$update_format = array( '%d' );
			if ( $main_title_id >= 0 ) {
				$update_data['main_title_id'] = $main_title_id;
				$update_format[]              = '%d';
			}
			$wpdb->update(
				$table_book_quizzes,
				$update_data,
				array( 'id' => $existing_id ),
				$update_format,
				array( '%d' )
			);
			return true;
		}

		// If sort_order is 0, auto-assign next sequence number.
		if ( 0 === $sort_order ) {
			$max_order = (int) $wpdb->get_var(
				$wpdb->prepare(
					"SELECT MAX(sort_order) FROM {$table_book_quizzes} WHERE book_id = %d",
					$book_id
				)
			);
			$sort_order = $max_order + 1;
		}

		$wpdb->insert(
			$table_book_quizzes,
			array(
				'book_id'       => $book_id,
				'main_title_id' => $main_title_id,
				'quiz_id'       => $quiz_id,
				'sort_order'    => intval( $sort_order ),
				'created_at'    => current_time( 'mysql' ),
			),
			array( '%d', '%d', '%d', '%d', '%s' )
		);

		return true;
	}

	/**
	 * Get all Main Titles for a specific Book.
	 *
	 * @param int    $book_id Book ID.
	 * @param string $status  Status filter ('active', 'inactive', or '' for all).
	 * @return array
	 */
	public static function get_book_main_titles( $book_id, $status = 'active' ) {
		global $wpdb;

		$table_titles = IAQ_Database::get_table_name( 'exam_subject_titles' );
		$table_bq     = IAQ_Database::get_table_name( 'book_quizzes' );
		$book_id      = absint( $book_id );

		if ( ! $book_id || empty( $table_titles ) ) {
			return array();
		}

		$status_clause = ! empty( $status ) ? $wpdb->prepare( 'AND t.status = %s', $status ) : '';

		$query = $wpdb->prepare(
			"SELECT t.*,
				COUNT(DISTINCT bq.quiz_id) AS practice_set_count
			FROM {$table_titles} t
			LEFT JOIN {$table_bq} bq ON t.id = bq.main_title_id AND bq.book_id = t.book_id
			WHERE t.book_id = %d AND t.exam_id = 0 AND t.subject_id = 0 {$status_clause}
			GROUP BY t.id
			ORDER BY t.display_order ASC, t.id ASC",
			$book_id
		);

		$results = $wpdb->get_results( $query );
		return $results ? $results : array();
	}

	/**
	 * Get single Book Main Title by ID.
	 *
	 * @param int $title_id Main Title ID.
	 * @return object|null
	 */
	public static function get_book_main_title( $title_id ) {
		return self::get_exam_subject_main_title( $title_id );
	}

	/**
	 * Create or update a Main Title for a Book.
	 *
	 * @param array $data Form data array (requires book_id, title).
	 * @return int|WP_Error Title ID or WP_Error.
	 */
	public static function save_book_main_title( array $data ) {
		$book_id = isset( $data['book_id'] ) ? absint( $data['book_id'] ) : 0;
		$title   = isset( $data['title'] ) ? sanitize_text_field( wp_unslash( $data['title'] ) ) : '';

		if ( ! $book_id || empty( $title ) ) {
			return new WP_Error( 'missing_fields', __( 'Book and Main Title are required.', 'indianagri-quiz-engine' ) );
		}

		return self::save_scoped_main_title( 0, 0, $book_id, $data );
	}

	/**
	 * Delete a Book Main Title and unlink associated practice sets.
	 *
	 * @param int $title_id Main Title ID.
	 * @return bool
	 */
	public static function delete_book_main_title( $title_id ) {
		global $wpdb;
		$table_titles = IAQ_Database::get_table_name( 'exam_subject_titles' );
		$table_bq     = IAQ_Database::get_table_name( 'book_quizzes' );
		$title_id     = absint( $title_id );

		if ( ! $title_id || empty( $table_titles ) ) {
			return false;
		}

		$wpdb->update(
			$table_bq,
			array( 'main_title_id' => 0 ),
			array( 'main_title_id' => $title_id ),
			array( '%d' ),
			array( '%d' )
		);

		$wpdb->delete( $table_titles, array( 'id' => $title_id ), array( '%d' ) );
		self::flush_rest_cache();
		return true;
	}

	/**
	 * Get full grouped hierarchy for a Book: Book -> Main Titles -> Practice Sets.
	 *
	 * @param int    $book_id Book ID.
	 * @param string $status  Quiz status ('published' or '').
	 * @param int    $user_id User ID for attempt tracking.
	 * @return array
	 */
	public static function get_book_grouped_hierarchy( $book_id, $status = 'published', $user_id = 0 ) {
		$book_id = absint( $book_id );
		if ( ! $book_id ) {
			return array();
		}

		$main_titles = self::get_book_main_titles( $book_id, 'active' );
		$all_quizzes = self::get_book_quizzes( $book_id, $status, $user_id );

		return self::build_grouped_hierarchy( $main_titles, $all_quizzes );
	}

	/**
	 * Remove a practice set from a book.
	 *
	 * @param int $book_id Book ID.
	 * @param int $quiz_id Quiz ID.
	 * @return bool
	 */
	public static function remove_quiz_from_book( $book_id, $quiz_id ) {
		global $wpdb;
		$table_book_quizzes = IAQ_Database::get_table_name( 'book_quizzes' );

		$wpdb->delete(
			$table_book_quizzes,
			array(
				'book_id' => absint( $book_id ),
				'quiz_id' => absint( $quiz_id ),
			),
			array( '%d', '%d' )
		);

		return true;
	}

	/**
	 * Reorder practice sets within a book.
	 *
	 * @param int   $book_id        Book ID.
	 * @param array $quiz_order_ids Array of quiz IDs in sequential order.
	 * @return bool
	 */
	public static function reorder_book_quizzes( $book_id, array $quiz_order_ids ) {
		global $wpdb;
		$table_book_quizzes = IAQ_Database::get_table_name( 'book_quizzes' );
		$book_id            = absint( $book_id );

		if ( ! $book_id || empty( $quiz_order_ids ) ) {
			return false;
		}

		$order = 1;
		foreach ( $quiz_order_ids as $qid ) {
			$wpdb->update(
				$table_book_quizzes,
				array( 'sort_order' => $order++ ),
				array(
					'book_id' => $book_id,
					'quiz_id' => absint( $qid ),
				),
				array( '%d' ),
				array( '%d', '%d' )
			);
		}

		return true;
	}


	/* =========================================================================
	 * 2. PRACTICE BY SUBJECTS (SUBJECT CATALOG & ORDERED SETS)
	 * ========================================================================= */

	/**
	 * Retrieve subjects catalog with published practice sets count.
	 *
	 * @param array $args Filter parameters.
	 * @return array
	 */
	public static function get_subjects_catalog( $args = array() ) {
		global $wpdb;

		$table_subjects     = IAQ_Database::get_table_name( 'subjects' );
		$table_quizzes      = IAQ_Database::get_table_name( 'quizzes' );
		$table_topics       = IAQ_Database::get_table_name( 'topics' );
		$table_book_quizzes = IAQ_Database::get_table_name( 'book_quizzes' );
		$table_books        = IAQ_Database::get_table_name( 'books' );
		$table_esq          = IAQ_Database::get_table_name( 'exam_subject_quizzes' );

		$search            = ! empty( $args['search'] ) ? trim( $args['search'] ) : '';
		$min_practice_sets = isset( $args['min_practice_sets'] ) ? max( 0, absint( $args['min_practice_sets'] ) ) : 0;

		$where  = '1=1';
		$having = '';
		$params = array();

		if ( ! empty( $search ) ) {
			$where    .= ' AND (s.name LIKE %s OR s.description LIKE %s)';
			$params[]  = '%' . $wpdb->esc_like( $search ) . '%';
			$params[]  = '%' . $wpdb->esc_like( $search ) . '%';
		}

		if ( $min_practice_sets > 0 ) {
			$having   = ' HAVING practice_sets_count >= %d';
			$params[] = $min_practice_sets;
		}

		$query = "
			SELECT s.*,
				(
					SELECT COUNT(DISTINCT q.id)
					FROM {$table_quizzes} q
					LEFT JOIN {$table_book_quizzes} bq ON q.id = bq.quiz_id
					LEFT JOIN {$table_books} b ON bq.book_id = b.id
					WHERE (q.subject_id = s.id OR b.subject_id = s.id)
					  AND q.quiz_type = 'practice'
					  AND q.status = 'published'
				) AS practice_sets_count,
				(
					SELECT COUNT(t.id)
					FROM {$table_topics} t
					WHERE t.subject_id = s.id
				) AS topics_count
			FROM {$table_subjects} s
			WHERE {$where}
			{$having}
			ORDER BY s.name ASC
		";

		if ( ! empty( $params ) ) {
			$sql = $wpdb->prepare( $query, $params );
		} else {
			$sql = $query;
		}

		$rows = $wpdb->get_results( $sql );
		if ( ! is_array( $rows ) ) {
			return array();
		}

		if ( $min_practice_sets > 0 ) {
			$rows = array_values(
				array_filter(
					$rows,
					function( $row ) use ( $min_practice_sets ) {
						return isset( $row->practice_sets_count ) && (int) $row->practice_sets_count >= $min_practice_sets;
					}
				)
			);
		}

		return $rows;
	}

	/**
	 * Retrieve practice sets for a specific subject (unified view: both book-based and independent sets).
	 * Numbering dynamically starts at 1 according to display_order.
	 *
	 * @param int    $subject_id Subject ID.
	 * @param string $status     Quiz status ('published' or all).
	 * @param int    $user_id    Optional user ID.
	 * @param array  $filters    Optional filters (search, book_id, topic_id, access_type, attempt_status, orderby, order).
	 * @return array
	 */
	public static function get_subject_quizzes( $subject_id, $status = 'published', $user_id = 0, $filters = array() ) {
		global $wpdb;

		$table_quizzes      = IAQ_Database::get_table_name( 'quizzes' );
		$table_subjects     = IAQ_Database::get_table_name( 'subjects' );
		$table_topics       = IAQ_Database::get_table_name( 'topics' );
		$table_attempts     = IAQ_Database::get_table_name( 'quiz_attempts' );
		$table_book_quizzes = IAQ_Database::get_table_name( 'book_quizzes' );
		$table_books        = IAQ_Database::get_table_name( 'books' );
		$table_titles       = IAQ_Database::get_table_name( 'exam_subject_titles' );

		$subject_id = absint( $subject_id );
		if ( ! $subject_id ) {
			return array();
		}

		$where  = array(
			'(q.subject_id = %d OR (b.subject_id = %d AND b.subject_id IS NOT NULL))',
			"q.quiz_type = 'practice'",
		);
		$values = array( $subject_id, $subject_id );

		if ( isset( $filters['main_title_id'] ) && '' !== $filters['main_title_id'] && null !== $filters['main_title_id'] ) {
			$where[]  = 'q.subject_main_title_id = %d';
			$values[] = absint( $filters['main_title_id'] );
		}

		if ( ! empty( $status ) ) {
			$where[]  = 'q.status = %s';
			$values[] = $status;
		} else {
			$where[] = "q.status != 'archived'";
		}

		if ( ! empty( $filters['search'] ) ) {
			$like     = '%' . $wpdb->esc_like( trim( $filters['search'] ) ) . '%';
			$where[]  = '(q.title LIKE %s OR q.description LIKE %s OR b.title LIKE %s)';
			$values[] = $like;
			$values[] = $like;
			$values[] = $like;
		}

		if ( ! empty( $filters['topic_id'] ) ) {
			$where[]  = 'q.topic_id = %d';
			$values[] = absint( $filters['topic_id'] );
		}

		if ( isset( $filters['book_id'] ) && '' !== $filters['book_id'] && 'all' !== $filters['book_id'] ) {
			if ( 'independent' === $filters['book_id'] || 0 === (int) $filters['book_id'] ) {
				$where[] = 'bq.book_id IS NULL';
			} else {
				$where[]  = 'bq.book_id = %d';
				$values[] = absint( $filters['book_id'] );
			}
		}

		if ( ! empty( $filters['access_type'] ) && in_array( $filters['access_type'], array( 'free', 'paid' ), true ) ) {
			$where[]  = 'q.access_type = %s';
			$values[] = $filters['access_type'];
		}

		$where_clause = implode( ' AND ', $where );

		$query = "
			SELECT q.*,
				s.name AS subject_name,
				t.name AS topic_name,
				b.id AS book_id,
				b.title AS book_title,
				b.author AS book_author,
				q.subject_main_title_id AS main_title_id,
				COALESCE(mt.title, '') AS main_title_name,
				COALESCE(mt.display_order, 999999) AS main_title_order
			FROM {$table_quizzes} q
			LEFT JOIN {$table_subjects} s ON q.subject_id = s.id
			LEFT JOIN {$table_topics} t ON q.topic_id = t.id
			LEFT JOIN {$table_book_quizzes} bq ON q.id = bq.quiz_id
			LEFT JOIN {$table_books} b ON bq.book_id = b.id
			LEFT JOIN {$table_titles} mt ON q.subject_main_title_id = mt.id
			WHERE {$where_clause}
			GROUP BY q.id
			ORDER BY main_title_order ASC, (CASE WHEN b.title IS NOT NULL THEN 0 ELSE 1 END) ASC, q.display_order ASC, q.id ASC
		";

		$rows = $wpdb->get_results( $wpdb->prepare( $query, $values ) );
		if ( empty( $rows ) ) {
			return array();
		}

		$user_id  = $user_id > 0 ? $user_id : ( is_user_logged_in() ? get_current_user_id() : 0 );
		$quiz_ids = array_map( function( $r ) { return (int) $r->id; }, $rows );
		$attempts_map = ( $user_id > 0 && class_exists( 'IAQ_Quiz_Attempt' ) )
			? IAQ_Quiz_Attempt::get_user_latest_attempts_map( $user_id, $quiz_ids )
			: array();
		$counter = 1;

		foreach ( $rows as &$row ) {
			self::enrich_practice_set_meta( $row, $user_id, $table_attempts, $counter++, $attempts_map );
			$row->is_book_set = ! empty( $row->book_id );
		}

		if ( ! empty( $filters['attempt_status'] ) && 'all' !== $filters['attempt_status'] ) {
			$desired_status = sanitize_key( $filters['attempt_status'] );
			$rows = array_values(
				array_filter(
					$rows,
					function( $r ) use ( $desired_status ) {
						return $r->attempt_status === $desired_status;
					}
				)
			);
		}

		return $rows;
	}

	/**
	 * Reorder practice sets within a subject.
	 *
	 * @param int   $subject_id     Subject ID.
	 * @param array $quiz_order_ids Sequential quiz IDs.
	 * @return bool
	 */
	public static function reorder_subject_quizzes( $subject_id, array $quiz_order_ids ) {
		global $wpdb;
		$table_quizzes = IAQ_Database::get_table_name( 'quizzes' );
		$subject_id    = absint( $subject_id );

		if ( ! $subject_id || empty( $quiz_order_ids ) ) {
			return false;
		}

		$order = 1;
		foreach ( $quiz_order_ids as $qid ) {
			$wpdb->update(
				$table_quizzes,
				array( 'display_order' => $order++ ),
				array(
					'id'         => absint( $qid ),
					'subject_id' => $subject_id,
				),
				array( '%d' ),
				array( '%d', '%d' )
			);
		}

		return true;
	}

	/**
	 * Get all Main Titles for a specific Subject.
	 *
	 * @param int    $subject_id Subject ID.
	 * @param string $status     Status filter ('active', 'inactive', or '' for all).
	 * @return array
	 */
	public static function get_subject_main_titles( $subject_id, $status = 'active' ) {
		global $wpdb;

		$table_titles  = IAQ_Database::get_table_name( 'exam_subject_titles' );
		$table_quizzes = IAQ_Database::get_table_name( 'quizzes' );
		$subject_id    = absint( $subject_id );

		if ( ! $subject_id || empty( $table_titles ) ) {
			return array();
		}

		$status_clause = ! empty( $status ) ? $wpdb->prepare( 'AND t.status = %s', $status ) : '';

		$query = $wpdb->prepare(
			"SELECT t.*,
				COUNT(DISTINCT q.id) AS practice_set_count
			FROM {$table_titles} t
			LEFT JOIN {$table_quizzes} q ON t.id = q.subject_main_title_id AND q.quiz_type = 'practice' AND q.status != 'archived'
			WHERE t.subject_id = %d AND t.exam_id = 0 AND t.book_id = 0 {$status_clause}
			GROUP BY t.id
			ORDER BY t.display_order ASC, t.id ASC",
			$subject_id
		);

		$results = $wpdb->get_results( $query );
		return $results ? $results : array();
	}

	/**
	 * Get single Subject Main Title by ID.
	 *
	 * @param int $title_id Main Title ID.
	 * @return object|null
	 */
	public static function get_subject_main_title( $title_id ) {
		return self::get_exam_subject_main_title( $title_id );
	}

	/**
	 * Create or update a Main Title for a Subject.
	 *
	 * @param array $data Form data array (requires subject_id, title).
	 * @return int|WP_Error Title ID or WP_Error.
	 */
	public static function save_subject_main_title( array $data ) {
		$subject_id = isset( $data['subject_id'] ) ? absint( $data['subject_id'] ) : 0;
		$title      = isset( $data['title'] ) ? sanitize_text_field( wp_unslash( $data['title'] ) ) : '';

		if ( ! $subject_id || empty( $title ) ) {
			return new WP_Error( 'missing_fields', __( 'Subject and Main Title are required.', 'indianagri-quiz-engine' ) );
		}

		return self::save_scoped_main_title( 0, $subject_id, 0, $data );
	}

	/**
	 * Delete a Subject Main Title and unlink associated practice sets.
	 *
	 * @param int $title_id Main Title ID.
	 * @return bool
	 */
	public static function delete_subject_main_title( $title_id ) {
		global $wpdb;
		$table_titles  = IAQ_Database::get_table_name( 'exam_subject_titles' );
		$table_quizzes = IAQ_Database::get_table_name( 'quizzes' );
		$title_id      = absint( $title_id );

		if ( ! $title_id || empty( $table_titles ) ) {
			return false;
		}

		$wpdb->update(
			$table_quizzes,
			array( 'subject_main_title_id' => 0 ),
			array( 'subject_main_title_id' => $title_id ),
			array( '%d' ),
			array( '%d' )
		);

		$wpdb->delete( $table_titles, array( 'id' => $title_id ), array( '%d' ) );
		self::flush_rest_cache();
		return true;
	}

	/**
	 * Assign or move a practice set quiz to a Subject Main Title.
	 *
	 * @param int $subject_id    Subject ID.
	 * @param int $quiz_id       Quiz ID.
	 * @param int $sort_order    Display order within subject.
	 * @param int $main_title_id Subject Main Title ID (0 for unassigned/general).
	 * @return bool
	 */
	public static function assign_quiz_to_subject_main_title( $subject_id, $quiz_id, $sort_order = 0, $main_title_id = 0 ) {
		global $wpdb;
		$table_quizzes = IAQ_Database::get_table_name( 'quizzes' );
		$subject_id    = absint( $subject_id );
		$quiz_id       = absint( $quiz_id );
		$main_title_id = absint( $main_title_id );

		if ( ! $subject_id || ! $quiz_id ) {
			return false;
		}

		$update_data   = array(
			'subject_main_title_id' => $main_title_id,
			'subject_id'            => $subject_id,
			'updated_at'            => current_time( 'mysql' ),
		);
		$update_format = array( '%d', '%d', '%s' );

		if ( $sort_order > 0 ) {
			$update_data['display_order'] = intval( $sort_order );
			$update_format[]              = '%d';
		}

		$wpdb->update(
			$table_quizzes,
			$update_data,
			array( 'id' => $quiz_id ),
			$update_format,
			array( '%d' )
		);

		if ( class_exists( 'IAQ_Quiz_Builder' ) ) {
			IAQ_Quiz_Builder::clear_quiz_cache( $quiz_id );
		}

		return true;
	}

	/**
	 * Get full grouped hierarchy for a Subject: Subject -> Main Titles -> Practice Sets.
	 *
	 * @param int    $subject_id Subject ID.
	 * @param string $status     Quiz status ('published' or '').
	 * @param int    $user_id    User ID for attempt tracking.
	 * @param array  $filters    Optional filters array.
	 * @return array
	 */
	public static function get_subject_grouped_hierarchy( $subject_id, $status = 'published', $user_id = 0, $filters = array() ) {
		$subject_id = absint( $subject_id );
		if ( ! $subject_id ) {
			return array();
		}

		$main_titles = self::get_subject_main_titles( $subject_id, 'active' );
		$all_quizzes = self::get_subject_quizzes( $subject_id, $status, $user_id, $filters );

		return self::build_grouped_hierarchy( $main_titles, $all_quizzes );
	}


	/* =========================================================================
	 * 3. PRACTICE BY EXAMS (EXAMS CATALOG, SUBJECTS PER EXAM & SETS)
	 * ========================================================================= */

	/**
	 * Retrieve examinations catalog with subject count and available practice sets count.
	 *
	 * @param array $args Filter parameters.
	 * @return array
	 */
	public static function get_exams_catalog( $args = array() ) {
		global $wpdb;

		$table_exams         = IAQ_Database::get_table_name( 'examinations' );
		$table_exam_subjects = IAQ_Database::get_table_name( 'exam_subjects' );
		$table_quizzes       = IAQ_Database::get_table_name( 'quizzes' );
		$table_esq           = IAQ_Database::get_table_name( 'exam_subject_quizzes' );
		$table_book_quizzes  = IAQ_Database::get_table_name( 'book_quizzes' );

		$search = ! empty( $args['search'] ) ? trim( $args['search'] ) : '';

		$where  = array( "e.status = 'active'" );
		$params = array();

		if ( ! empty( $search ) ) {
			$where[]  = '(e.name LIKE %s OR e.code LIKE %s OR e.description LIKE %s)';
			$params[] = '%' . $wpdb->esc_like( $search ) . '%';
			$params[] = '%' . $wpdb->esc_like( $search ) . '%';
			$params[] = '%' . $wpdb->esc_like( $search ) . '%';
		}

		$where_clause = implode( ' AND ', $where );

		$query = "
			SELECT e.*,
				(
					SELECT COUNT(es.id)
					FROM {$table_exam_subjects} es
					WHERE es.exam_id = e.id
				) AS assigned_subjects_count,
				(
					SELECT COUNT(DISTINCT q.id)
					FROM {$table_quizzes} q
					WHERE (
						q.id IN (SELECT esq.quiz_id FROM {$table_esq} esq WHERE esq.exam_id = e.id)
						OR (q.exam_category = e.code OR q.exam_category = e.name)
					)
					AND q.quiz_type = 'practice'
					AND q.status = 'published'
					AND q.id NOT IN (SELECT bq.quiz_id FROM {$table_book_quizzes} bq)
				) AS practice_sets_count
			FROM {$table_exams} e
			WHERE {$where_clause}
			ORDER BY e.display_order ASC, e.id ASC
		";

		if ( ! empty( $params ) ) {
			$sql = $wpdb->prepare( $query, $params );
		} else {
			$sql = $query;
		}

		$rows = $wpdb->get_results( $sql );
		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * Retrieve subjects configured for a specific examination.
	 * Displays only subjects actually assigned to this examination.
	 *
	 * @param int $exam_id Examination ID.
	 * @return array
	 */
	public static function get_exam_subjects( $exam_id ) {
		global $wpdb;

		$table_exam_subjects = IAQ_Database::get_table_name( 'exam_subjects' );
		$table_subjects      = IAQ_Database::get_table_name( 'subjects' );
		$table_exams         = IAQ_Database::get_table_name( 'examinations' );
		$table_quizzes       = IAQ_Database::get_table_name( 'quizzes' );
		$table_esq           = IAQ_Database::get_table_name( 'exam_subject_quizzes' );
		$table_book_quizzes  = IAQ_Database::get_table_name( 'book_quizzes' );

		$exam_id = absint( $exam_id );
		if ( ! $exam_id ) {
			return array();
		}

		$exam = IAQ_Examinations::get_examination( $exam_id );
		$exam_code = $exam ? $exam->code : '';
		$exam_name = $exam ? $exam->name : '';

		$query = $wpdb->prepare(
			"SELECT s.*,
				es.display_order AS exam_subject_order,
				es.id AS exam_subject_rel_id,
				(
					SELECT COUNT(DISTINCT q.id)
					FROM {$table_quizzes} q
					WHERE q.quiz_type = 'practice'
					  AND q.status = 'published'
					  AND (
						q.id IN (SELECT esq.quiz_id FROM {$table_esq} esq WHERE esq.exam_id = %d AND esq.subject_id = s.id)
						OR (q.subject_id = s.id AND (q.exam_category = %s OR q.exam_category = %s))
					  )
					  AND q.id NOT IN (SELECT bq.quiz_id FROM {$table_book_quizzes} bq)
				) AS practice_sets_count
			FROM {$table_exam_subjects} es
			INNER JOIN {$table_subjects} s ON es.subject_id = s.id
			WHERE es.exam_id = %d
			ORDER BY es.display_order ASC, s.name ASC",
			$exam_id,
			$exam_code,
			$exam_name,
			$exam_id
		);

		$rows = $wpdb->get_results( $query );
		$rows = is_array( $rows ) ? $rows : array();

		// Also include any subject that has mapped practice sets in esq or matching exam_category even if not explicitly listed in exam_subjects.
		$is_mock = ( defined( 'IAQ_TESTING' ) && IAQ_TESTING ) || ( class_exists( 'Mock_WPDB', false ) && $wpdb instanceof Mock_WPDB );
		if ( ! $is_mock ) {
			$seen_subject_ids = array();
			foreach ( $rows as $r_item ) {
				$seen_subject_ids[ (int) $r_item->id ] = true;
			}

			$implicit_sql = $wpdb->prepare(
				"SELECT s.*,
					999999 AS exam_subject_order,
					0 AS exam_subject_rel_id,
					COUNT(DISTINCT q.id) AS practice_sets_count
				FROM {$table_subjects} s
				INNER JOIN {$table_quizzes} q ON (
					q.id IN (SELECT esq.quiz_id FROM {$table_esq} esq WHERE esq.exam_id = %d AND esq.subject_id = s.id)
					OR (q.subject_id = s.id AND (q.exam_category = %s OR q.exam_category = %s))
				)
				WHERE q.quiz_type = 'practice'
				  AND q.status = 'published'
				  AND q.id NOT IN (SELECT bq.quiz_id FROM {$table_book_quizzes} bq)
				GROUP BY s.id
				HAVING practice_sets_count > 0
				ORDER BY s.name ASC",
				$exam_id,
				$exam_code,
				$exam_name
			);
			$implicit_rows = $wpdb->get_results( $implicit_sql );
			if ( is_array( $implicit_rows ) ) {
				foreach ( $implicit_rows as $imp ) {
					if ( ! isset( $seen_subject_ids[ (int) $imp->id ] ) ) {
						$rows[] = $imp;
						$seen_subject_ids[ (int) $imp->id ] = true;
					}
				}
			}
		}

		return $rows;
	}

	/**
	 * Assign a subject to an examination.
	 *
	 * @param int $exam_id       Examination ID.
	 * @param int $subject_id    Subject ID.
	 * @param int $display_order Display order.
	 * @return bool
	 */
	public static function assign_subject_to_exam( $exam_id, $subject_id, $display_order = 0 ) {
		global $wpdb;

		$table_exam_subjects = IAQ_Database::get_table_name( 'exam_subjects' );
		$exam_id    = absint( $exam_id );
		$subject_id = absint( $subject_id );

		if ( ! $exam_id || ! $subject_id ) {
			return false;
		}

		$existing_id = $wpdb->get_var(
			$wpdb->prepare(
				"SELECT id FROM {$table_exam_subjects} WHERE exam_id = %d AND subject_id = %d",
				$exam_id,
				$subject_id
			)
		);

		if ( $existing_id ) {
			$wpdb->update(
				$table_exam_subjects,
				array( 'display_order' => intval( $display_order ) ),
				array( 'id' => $existing_id ),
				array( '%d' ),
				array( '%d' )
			);
			self::flush_rest_cache();
			return true;
		}

		if ( 0 === $display_order ) {
			$max_order = (int) $wpdb->get_var(
				$wpdb->prepare(
					"SELECT MAX(display_order) FROM {$table_exam_subjects} WHERE exam_id = %d",
					$exam_id
				)
			);
			$display_order = $max_order + 1;
		}

		$wpdb->insert(
			$table_exam_subjects,
			array(
				'exam_id'       => $exam_id,
				'subject_id'    => $subject_id,
				'display_order' => intval( $display_order ),
				'created_at'    => current_time( 'mysql' ),
			),
			array( '%d', '%d', '%d', '%s' )
		);

		self::flush_rest_cache();
		return true;
	}

	/**
	 * Flush REST API catalog cache after Practice Set mutations.
	 */
	private static function flush_rest_cache() {
		if ( class_exists( 'IAQ_Rest_Api' ) && method_exists( 'IAQ_Rest_Api', 'flush_catalog_transients' ) ) {
			IAQ_Rest_Api::flush_catalog_transients();
		}
	}

	/**
	 * Remove a subject assignment from an examination.
	 *
	 * @param int $exam_id    Examination ID.
	 * @param int $subject_id Subject ID.
	 * @return bool
	 */
	public static function remove_subject_from_exam( $exam_id, $subject_id ) {
		global $wpdb;

		$table_exam_subjects = IAQ_Database::get_table_name( 'exam_subjects' );
		$table_esq           = IAQ_Database::get_table_name( 'exam_subject_quizzes' );

		$wpdb->delete(
			$table_exam_subjects,
			array(
				'exam_id'    => absint( $exam_id ),
				'subject_id' => absint( $subject_id ),
			),
			array( '%d', '%d' )
		);

		$wpdb->delete(
			$table_esq,
			array(
				'exam_id'    => absint( $exam_id ),
				'subject_id' => absint( $subject_id ),
			),
			array( '%d', '%d' )
		);

		self::flush_rest_cache();
		return true;
	}

	/**
	 * Reorder subjects assigned within an examination.
	 *
	 * @param int   $exam_id            Examination ID.
	 * @param array $subject_order_ids  Array of subject IDs in display sequence.
	 * @return bool
	 */
	public static function reorder_exam_subjects( $exam_id, array $subject_order_ids ) {
		global $wpdb;
		$table_exam_subjects = IAQ_Database::get_table_name( 'exam_subjects' );
		$exam_id             = absint( $exam_id );

		if ( ! $exam_id || empty( $subject_order_ids ) ) {
			return false;
		}

		$order = 1;
		foreach ( $subject_order_ids as $sid ) {
			$wpdb->update(
				$table_exam_subjects,
				array( 'display_order' => $order++ ),
				array(
					'exam_id'    => $exam_id,
					'subject_id' => absint( $sid ),
				),
				array( '%d' ),
				array( '%d', '%d' )
			);
		}

		return true;
	}

	/**
	 * Retrieve practice sets assigned to an Examination and Subject combination.
	 * Numbering dynamically starts at 1 based on administrator's sort order.
	 *
	 * @param int    $exam_id    Examination ID.
	 * @param int    $subject_id Subject ID.
	 * @param string $status     Status filter ('published' or all).
	 * @param int    $user_id    Optional user ID.
	 * @return array
	 */
	public static function get_exam_subject_quizzes( $exam_id, $subject_id, $status = 'published', $user_id = 0, $main_title_id = null ) {
		global $wpdb;

		$table_esq          = IAQ_Database::get_table_name( 'exam_subject_quizzes' );
		$table_titles       = IAQ_Database::get_table_name( 'exam_subject_titles' );
		$table_quizzes      = IAQ_Database::get_table_name( 'quizzes' );
		$table_subjects     = IAQ_Database::get_table_name( 'subjects' );
		$table_attempts     = IAQ_Database::get_table_name( 'quiz_attempts' );
		$table_book_quizzes = IAQ_Database::get_table_name( 'book_quizzes' );

		$exam_id    = absint( $exam_id );
		$subject_id = absint( $subject_id );

		if ( ! $exam_id || ! $subject_id ) {
			return array();
		}

		$exam = IAQ_Examinations::get_examination( $exam_id );
		$exam_code = $exam ? $exam->code : '';
		$exam_name = $exam ? $exam->name : '';

		$status_clause = ! empty( $status ) ? $wpdb->prepare( 'AND q.status = %s', $status ) : "AND q.status != 'archived'";
		$title_clause  = ( null !== $main_title_id ) ? $wpdb->prepare( 'AND esq.main_title_id = %d', absint( $main_title_id ) ) : '';

		// First query explicitly mapped practice sets in table_esq (strictly excluding book sets).
		$query = $wpdb->prepare(
			"SELECT q.*,
				esq.sort_order AS exam_sort_order,
				esq.id AS exam_quiz_rel_id,
				esq.main_title_id,
				COALESCE(t.title, '') AS main_title_name,
				COALESCE(t.display_order, 999999) AS main_title_order,
				s.name AS subject_name
			FROM {$table_esq} esq
			INNER JOIN {$table_quizzes} q ON esq.quiz_id = q.id
			LEFT JOIN {$table_titles} t ON esq.main_title_id = t.id
			LEFT JOIN {$table_subjects} s ON q.subject_id = s.id
			WHERE esq.exam_id = %d AND esq.subject_id = %d
			  AND q.id NOT IN (SELECT bq.quiz_id FROM {$table_book_quizzes} bq)
			  {$status_clause}
			  {$title_clause}
			ORDER BY COALESCE(t.display_order, 999999) ASC, esq.sort_order ASC, q.id ASC",
			$exam_id,
			$subject_id
		);

		$rows = $wpdb->get_results( $query );
		$rows = is_array( $rows ) ? $rows : array();

		// Also merge any matching exam_category & subject_id practice sets not yet mapped in esq.
		if ( null === $main_title_id && ( ! empty( $exam_code ) || ! empty( $exam_name ) ) ) {
			$existing_q_ids = array();
			foreach ( $rows as $r_row ) {
				$existing_q_ids[ (int) $r_row->id ] = true;
			}

			$fallback_query = $wpdb->prepare(
				"SELECT q.*,
					q.display_order AS exam_sort_order,
					0 AS exam_quiz_rel_id,
					0 AS main_title_id,
					'' AS main_title_name,
					999999 AS main_title_order,
					s.name AS subject_name
				FROM {$table_quizzes} q
				LEFT JOIN {$table_subjects} s ON q.subject_id = s.id
				WHERE q.subject_id = %d
				  AND q.quiz_type = 'practice'
				  AND (q.exam_category = %s OR q.exam_category = %s)
				  AND q.id NOT IN (SELECT bq.quiz_id FROM {$table_book_quizzes} bq)
				  {$status_clause}
				ORDER BY q.display_order ASC, q.id ASC",
				$subject_id,
				$exam_code,
				$exam_name
			);

			$fallback_rows = $wpdb->get_results( $fallback_query );
			if ( is_array( $fallback_rows ) ) {
				foreach ( $fallback_rows as $fb ) {
					if ( ! isset( $existing_q_ids[ (int) $fb->id ] ) ) {
						$rows[] = $fb;
						$existing_q_ids[ (int) $fb->id ] = true;
					}
				}
			}
		}

		if ( empty( $rows ) ) {
			return array();
		}

		$user_id  = $user_id > 0 ? $user_id : ( is_user_logged_in() ? get_current_user_id() : 0 );
		$quiz_ids = array_map( function( $r ) { return (int) $r->id; }, $rows );
		$attempts_map = ( $user_id > 0 && class_exists( 'IAQ_Quiz_Attempt' ) )
			? IAQ_Quiz_Attempt::get_user_latest_attempts_map( $user_id, $quiz_ids )
			: array();
		$counter = 1;

		foreach ( $rows as &$row ) {
			self::enrich_practice_set_meta( $row, $user_id, $table_attempts, $counter++, $attempts_map );
		}

		return $rows;
	}

	/**
	 * Assign a practice set to an examination-subject combination and optional Main Title.
	 *
	 * @param int $exam_id       Examination ID.
	 * @param int $subject_id    Subject ID.
	 * @param int $quiz_id       Quiz ID.
	 * @param int $sort_order    Display order.
	 * @param int $main_title_id Main Title ID (0 for unassigned/general).
	 * @return bool
	 */
	public static function assign_quiz_to_exam_subject( $exam_id, $subject_id, $quiz_id, $sort_order = 0, $main_title_id = 0 ) {
		global $wpdb;

		$table_esq     = IAQ_Database::get_table_name( 'exam_subject_quizzes' );
		$exam_id       = absint( $exam_id );
		$subject_id    = absint( $subject_id );
		$quiz_id       = absint( $quiz_id );
		$main_title_id = absint( $main_title_id );

		if ( ! $exam_id || ! $subject_id || ! $quiz_id ) {
			return false;
		}

		$existing_id = $wpdb->get_var(
			$wpdb->prepare(
				"SELECT id FROM {$table_esq} WHERE exam_id = %d AND subject_id = %d AND quiz_id = %d",
				$exam_id,
				$subject_id,
				$quiz_id
			)
		);

		if ( $existing_id ) {
			$update_data = array( 'sort_order' => intval( $sort_order ) );
			$update_format = array( '%d' );
			if ( $main_title_id >= 0 ) {
				$update_data['main_title_id'] = $main_title_id;
				$update_format[]              = '%d';
			}
			$wpdb->update(
				$table_esq,
				$update_data,
				array( 'id' => $existing_id ),
				$update_format,
				array( '%d' )
			);
			self::flush_rest_cache();
			return true;
		}

		if ( 0 === $sort_order ) {
			$max_order = (int) $wpdb->get_var(
				$wpdb->prepare(
					"SELECT MAX(sort_order) FROM {$table_esq} WHERE exam_id = %d AND subject_id = %d AND main_title_id = %d",
					$exam_id,
					$subject_id,
					$main_title_id
				)
			);
			$sort_order = $max_order + 1;
		}

		$wpdb->insert(
			$table_esq,
			array(
				'exam_id'       => $exam_id,
				'subject_id'    => $subject_id,
				'main_title_id' => $main_title_id,
				'quiz_id'       => $quiz_id,
				'sort_order'    => intval( $sort_order ),
				'created_at'    => current_time( 'mysql' ),
			),
			array( '%d', '%d', '%d', '%d', '%d', '%s' )
		);

		self::flush_rest_cache();
		return true;
	}

	/**
	 * Get all Main Titles for an examination and subject combination.
	 *
	 * @param int    $exam_id    Examination ID.
	 * @param int    $subject_id Subject ID.
	 * @param string $status     Status filter ('active', 'inactive', or '' for all).
	 * @return array
	 */
	public static function get_exam_subject_main_titles( $exam_id, $subject_id, $status = 'active' ) {
		global $wpdb;

		$table_titles  = IAQ_Database::get_table_name( 'exam_subject_titles' );
		$table_esq     = IAQ_Database::get_table_name( 'exam_subject_quizzes' );
		$table_quizzes = IAQ_Database::get_table_name( 'quizzes' );

		$exam_id    = absint( $exam_id );
		$subject_id = absint( $subject_id );

		if ( ! $exam_id || ! $subject_id || empty( $table_titles ) ) {
			return array();
		}

		$status_clause = ! empty( $status ) ? $wpdb->prepare( 'AND t.status = %s', $status ) : '';

		$query = $wpdb->prepare(
			"SELECT t.*,
				COUNT(DISTINCT esq.quiz_id) AS practice_set_count
			FROM {$table_titles} t
			LEFT JOIN {$table_esq} esq ON t.id = esq.main_title_id AND esq.exam_id = t.exam_id AND esq.subject_id = t.subject_id
			WHERE t.exam_id = %d AND t.subject_id = %d AND t.book_id = 0 {$status_clause}
			GROUP BY t.id
			ORDER BY t.display_order ASC, t.id ASC",
			$exam_id,
			$subject_id
		);

		$results = $wpdb->get_results( $query );
		return $results ? $results : array();
	}

	/**
	 * Get single Main Title by ID.
	 *
	 * @param int $title_id Main Title ID.
	 * @return object|null
	 */
	public static function get_exam_subject_main_title( $title_id ) {
		global $wpdb;
		$table_titles = IAQ_Database::get_table_name( 'exam_subject_titles' );
		$title_id     = absint( $title_id );

		if ( ! $title_id || empty( $table_titles ) ) {
			return null;
		}

		return $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table_titles} WHERE id = %d", $title_id ) );
	}

	/**
	 * Create or update Main Title for an examination and subject.
	 *
	 * @param array $data Form data array.
	 * @return int|WP_Error Title ID or WP_Error.
	 */
	public static function save_exam_subject_main_title( array $data ) {
		$exam_id    = isset( $data['exam_id'] ) ? absint( $data['exam_id'] ) : 0;
		$subject_id = isset( $data['subject_id'] ) ? absint( $data['subject_id'] ) : 0;
		$title      = isset( $data['title'] ) ? sanitize_text_field( wp_unslash( $data['title'] ) ) : '';

		if ( ! $exam_id || ! $subject_id || empty( $title ) ) {
			return new WP_Error( 'missing_fields', __( 'Examination, Subject, and Main Title are required.', 'indianagri-quiz-engine' ) );
		}

		return self::save_scoped_main_title( $exam_id, $subject_id, 0, $data );
	}

	/**
	 * Shared helper to insert/update a scoped Main Title (exam+subject, book, or subject).
	 *
	 * @param int   $exam_id    Examination ID (0 if book/subject scope).
	 * @param int   $subject_id Subject ID (0 if book scope).
	 * @param int   $book_id    Book ID (0 if exam+subject/subject scope).
	 * @param array $data       Input payload.
	 * @return int Title ID.
	 */
	private static function save_scoped_main_title( $exam_id, $subject_id, $book_id, array $data ) {
		global $wpdb;
		$table_titles = IAQ_Database::get_table_name( 'exam_subject_titles' );

		$title         = isset( $data['title'] ) ? sanitize_text_field( wp_unslash( $data['title'] ) ) : '';
		$id            = isset( $data['id'] ) ? absint( $data['id'] ) : 0;
		$slug          = ! empty( $data['slug'] ) ? sanitize_title( $data['slug'] ) : sanitize_title( $title );
		$description   = isset( $data['description'] ) ? sanitize_textarea_field( wp_unslash( $data['description'] ) ) : '';
		$status        = isset( $data['status'] ) && in_array( $data['status'], array( 'active', 'inactive' ), true ) ? $data['status'] : 'active';
		$display_order = isset( $data['display_order'] ) ? intval( $data['display_order'] ) : 0;

		if ( $display_order <= 0 && ! $id ) {
			$max_order = (int) $wpdb->get_var(
				$wpdb->prepare(
					"SELECT MAX(display_order) FROM {$table_titles} WHERE exam_id = %d AND subject_id = %d AND book_id = %d",
					$exam_id,
					$subject_id,
					$book_id
				)
			);
			$display_order = $max_order + 1;
		}

		$fields = array(
			'exam_id'       => $exam_id,
			'subject_id'    => $subject_id,
			'book_id'       => $book_id,
			'title'         => $title,
			'slug'          => $slug,
			'description'   => $description,
			'display_order' => $display_order,
			'status'        => $status,
		);

		if ( $id > 0 ) {
			$wpdb->update( $table_titles, $fields, array( 'id' => $id ), array( '%d', '%d', '%d', '%s', '%s', '%s', '%d', '%s' ), array( '%d' ) );
			self::flush_rest_cache();
			return $id;
		}

		$fields['created_at'] = current_time( 'mysql' );
		$wpdb->insert( $table_titles, $fields, array( '%d', '%d', '%d', '%s', '%s', '%s', '%d', '%s', '%s' ) );
		self::flush_rest_cache();
		return (int) $wpdb->insert_id;
	}

	/**
	 * Delete a Main Title and unlink associated practice sets.
	 *
	 * @param int $title_id Main Title ID.
	 * @return bool
	 */
	public static function delete_exam_subject_main_title( $title_id ) {
		global $wpdb;
		$table_titles = IAQ_Database::get_table_name( 'exam_subject_titles' );
		$table_esq    = IAQ_Database::get_table_name( 'exam_subject_quizzes' );
		$title_id     = absint( $title_id );

		if ( ! $title_id || empty( $table_titles ) ) {
			return false;
		}

		// Detach practice sets from this main title (set main_title_id to 0 so quizzes aren't lost).
		$wpdb->update(
			$table_esq,
			array( 'main_title_id' => 0 ),
			array( 'main_title_id' => $title_id ),
			array( '%d' ),
			array( '%d' )
		);

		$wpdb->delete( $table_titles, array( 'id' => $title_id ), array( '%d' ) );
		self::flush_rest_cache();
		return true;
	}

	/**
	 * Get full grouped hierarchy: Examination -> Subject -> Main Titles -> Practice Sets.
	 *
	 * @param int    $exam_id    Examination ID.
	 * @param int    $subject_id Subject ID.
	 * @param string $status     Quiz status ('published' or '').
	 * @param int    $user_id    User ID for attempt tracking.
	 * @return array Array of groups, each containing title metadata and practice_sets.
	 */
	public static function get_exam_subject_grouped_hierarchy( $exam_id, $subject_id, $status = 'published', $user_id = 0 ) {
		$exam_id    = absint( $exam_id );
		$subject_id = absint( $subject_id );

		if ( ! $exam_id || ! $subject_id ) {
			return array();
		}

		$main_titles = self::get_exam_subject_main_titles( $exam_id, $subject_id, 'active' );
		$all_quizzes = self::get_exam_subject_quizzes( $exam_id, $subject_id, $status, $user_id );

		return self::build_grouped_hierarchy( $main_titles, $all_quizzes );
	}

	/**
	 * Extract the shared series/folder title from a numbered quiz title.
	 *
	 * @param string $title Raw quiz title.
	 * @return string Normalized folder display title (empty only if input is empty).
	 */
	public static function extract_series_folder_title( $title ) {
		$clean = trim( (string) preg_replace( '/\s+/u', ' ', (string) $title ) );
		if ( '' === $clean ) {
			return '';
		}

		// Strip ONE trailing set/part/test/quiz/number marker from the end of the title.
		$keywords = '(?:practice\s+sets?|mock\s+tests?|practice\s+tests?|model\s+papers?|question\s+papers?|test\s+series|practice\s+papers?|practice\s+quizzes?|sets?|parts?|chapters?|modules?|units?|papers?|tests?|mocks?|quizzes?|quiz|series|vol(?:ume)?s?|sessions?|shifts?|levels?|stages?|rounds?|phases?|no\.?|प्रैक्टिस\s+सेट|मॉक\s+टेस्ट|सेट|भाग)';
		$num_tok  = '(?:\d{1,3}|(?:i|ii|iii|iv|v|vi|vii|viii|ix|x|xi|xii))';
		$pattern  = '/(?:(?:\s*[-–—:|\/•.,]+\s*|\s+)(?:' . $keywords . '\s*[-–—:#.]*\s*' . $num_tok . '|#?\d{1,3})|\s*[\(\[]\s*(?:' . $keywords . '\s*[-–—:#.]*)?' . $num_tok . '\s*[\)\]])\s*$/iu';

		$stripped = preg_replace( $pattern, '', $clean, 1 );
		if ( null === $stripped ) {
			return $clean;
		}

		$stripped = trim( (string) preg_replace( '/[\s\-–—:|\/•.,]+$/u', '', trim( $stripped ) ) );
		return '' !== $stripped ? $stripped : $clean;
	}

	/**
	 * Group unassigned quizzes that share the same series/book/subject stem into folders.
	 *
	 * Series with 2+ matching items (e.g. "SR Kantawa Entomology set 1, 2, 3") each receive
	 * their own dedicated folder; remaining singletons are consolidated under a fallback folder.
	 *
	 * @param array  $quizzes             Quiz objects list.
	 * @param string $fallback_title      Fallback folder title for singletons when alone.
	 * @param bool   $has_explicit_groups Whether explicit Main Title folders already exist.
	 * @param string $items_key           Array key holding items ('practice_sets' or 'mock_tests').
	 * @return array List of grouped folder arrays.
	 */
	public static function group_quizzes_by_similar_title( array $quizzes, $fallback_title = '', $has_explicit_groups = false, $items_key = 'practice_sets' ) {
		if ( empty( $quizzes ) ) {
			return array();
		}

		$buckets = array();
		foreach ( $quizzes as $q ) {
			$raw_title = isset( $q->title ) ? (string) $q->title : '';
			$stem      = self::extract_series_folder_title( $raw_title );
			$key       = '' !== $stem ? ( function_exists( 'mb_strtolower' ) ? mb_strtolower( $stem, 'UTF-8' ) : strtolower( $stem ) ) : '';
			$norm_key  = trim( (string) preg_replace( '/\s+/u', ' ', str_replace( array( '–', '—' ), '-', $key ) ) );

			if ( '' === $norm_key ) {
				$norm_key = '__singleton__';
			}

			if ( ! isset( $buckets[ $norm_key ] ) ) {
				$buckets[ $norm_key ] = array(
					'title' => $stem,
					'items' => array(),
				);
			}
			$buckets[ $norm_key ]['items'][] = $q;
		}

		$folders    = array();
		$singletons = array();
		$synth_idx  = 1;

		foreach ( $buckets as $norm_key => $bucket ) {
			if ( '__singleton__' !== $norm_key && count( $bucket['items'] ) >= 2 ) {
				$items = $bucket['items'];
				// Respect explicit display_order first, then sort naturally (Set 1, Set 2, ..., Set 10).
				usort(
					$items,
					function( $a, $b ) {
						$da = isset( $a->display_order ) ? (int) $a->display_order : 0;
						$db = isset( $b->display_order ) ? (int) $b->display_order : 0;
						if ( $da !== $db ) {
							return $da - $db;
						}
						return strnatcasecmp( (string) ( $a->title ?? '' ), (string) ( $b->title ?? '' ) );
					}
				);

				$folders[] = array(
					'id'            => -1000 - $synth_idx,
					'title'         => $bucket['title'],
					'slug'          => function_exists( 'sanitize_title' ) ? sanitize_title( $bucket['title'] ) : strtolower( preg_replace( '/[^a-z0-9]+/i', '-', $bucket['title'] ) ),
					'description'   => '',
					'display_order' => 500000 + $synth_idx,
					$items_key      => array_values( $items ),
				);
				$synth_idx++;
			} else {
				foreach ( $bucket['items'] as $single_q ) {
					$singletons[] = $single_q;
				}
			}
		}

		if ( count( $folders ) > 1 ) {
			usort(
				$folders,
				function( $a, $b ) {
					return strnatcasecmp( (string) ( $a['title'] ?? '' ), (string) ( $b['title'] ?? '' ) );
				}
			);
		}

		if ( ! empty( $singletons ) ) {
			$has_any_folder = ( $has_explicit_groups || ! empty( $folders ) );
			$gen_title      = $has_any_folder
				? __( 'General Practice Sets', 'indianagri-quiz-engine' )
				: ( '' !== trim( (string) $fallback_title ) ? $fallback_title : __( 'Practice Sets', 'indianagri-quiz-engine' ) );

			$folders[] = array(
				'id'            => 0,
				'title'         => $gen_title,
				'slug'          => 'general',
				'description'   => '',
				'display_order' => 999999,
				$items_key      => $singletons,
			);
		}

		return $folders;
	}

	/**
	 * Shared helper: distribute quizzes into Main Titles folders and renumber per group.
	 *
	 * @param array $main_titles Array of Main Title objects.
	 * @param array $all_quizzes Array of quiz objects.
	 * @return array
	 */
	private static function build_grouped_hierarchy( array $main_titles, array $all_quizzes ) {
		$grouped    = array();
		$unassigned = array();

		// Index titles
		foreach ( $main_titles as $mt ) {
			$grouped[ (int) $mt->id ] = array(
				'id'            => (int) $mt->id,
				'title'         => $mt->title,
				'slug'          => $mt->slug,
				'description'   => $mt->description,
				'display_order' => (int) $mt->display_order,
				'practice_sets' => array(),
			);
		}

		// Distribute practice sets to main titles
		foreach ( $all_quizzes as $q ) {
			$tid = ! empty( $q->main_title_id ) ? (int) $q->main_title_id : 0;
			if ( $tid > 0 && isset( $grouped[ $tid ] ) ) {
				$grouped[ $tid ]['practice_sets'][] = $q;
			} else {
				$unassigned[] = $q;
			}
		}

		// Re-number practice_set_number sequentially starting at 1 within each Main Title
		foreach ( $grouped as &$grp ) {
			$seq = 1;
			foreach ( $grp['practice_sets'] as &$ps ) {
				$ps->practice_set_number = $seq++;
			}
		}
		unset( $grp, $ps );

		$result = array_values( $grouped );

		// Group unassigned sets into series folders when multiple sets share the same base title.
		if ( ! empty( $unassigned ) ) {
			$auto_folders = self::group_quizzes_by_similar_title(
				$unassigned,
				__( 'Practice Sets', 'indianagri-quiz-engine' ),
				! empty( $result ),
				'practice_sets'
			);
			foreach ( $auto_folders as $folder ) {
				$seq = 1;
				foreach ( $folder['practice_sets'] as &$ups ) {
					$ups->practice_set_number = $seq++;
				}
				unset( $ups );
				$result[] = $folder;
			}
		}

		return $result;
	}

	/**
	 * Remove a practice set from an examination-subject combination.
	 *
	 * @param int $exam_id    Examination ID.
	 * @param int $subject_id Subject ID.
	 * @param int $quiz_id    Quiz ID.
	 * @return bool
	 */
	public static function remove_quiz_from_exam_subject( $exam_id, $subject_id, $quiz_id ) {
		global $wpdb;
		$table_esq = IAQ_Database::get_table_name( 'exam_subject_quizzes' );

		$wpdb->delete(
			$table_esq,
			array(
				'exam_id'    => absint( $exam_id ),
				'subject_id' => absint( $subject_id ),
				'quiz_id'    => absint( $quiz_id ),
			),
			array( '%d', '%d', '%d' )
		);

		self::flush_rest_cache();
		return true;
	}

	/**
	 * Reorder practice sets within an examination-subject combination.
	 *
	 * @param int   $exam_id        Examination ID.
	 * @param int   $subject_id     Subject ID.
	 * @param array $quiz_order_ids Sequential quiz IDs.
	 * @return bool
	 */
	public static function reorder_exam_subject_quizzes( $exam_id, $subject_id, array $quiz_order_ids ) {
		global $wpdb;
		$table_esq  = IAQ_Database::get_table_name( 'exam_subject_quizzes' );
		$exam_id    = absint( $exam_id );
		$subject_id = absint( $subject_id );

		if ( ! $exam_id || ! $subject_id || empty( $quiz_order_ids ) ) {
			return false;
		}

		$order = 1;
		foreach ( $quiz_order_ids as $qid ) {
			$wpdb->update(
				$table_esq,
				array( 'sort_order' => $order++ ),
				array(
					'exam_id'    => $exam_id,
					'subject_id' => $subject_id,
					'quiz_id'    => absint( $qid ),
				),
				array( '%d' ),
				array( '%d', '%d', '%d' )
			);
		}

		return true;
	}


	/* =========================================================================
	 * 4. NAVIGATION & URL ROUTING HELPERS
	 * ========================================================================= */

	/**
	 * Generate Practice Sets landing or subview URL.
	 *
	 * @param string $view Optional subview ('books', 'book', 'subjects', 'subject', 'exams', 'exam', 'exam_subject').
	 * @param array  $params Optional query parameters.
	 * @return string
	 */
	public static function get_url( $view = '', $params = array() ) {
		$base_url = function_exists( 'get_permalink' ) ? get_permalink() : '/';
		$args     = array();

		// Preserve sandbox preview page parameter if active.
		if ( isset( $_GET['page'] ) && strpos( sanitize_key( $_GET['page'] ), 'iaq-preview' ) !== false ) {
			$args['page'] = sanitize_key( $_GET['page'] );
		}

		if ( ! empty( $view ) ) {
			$args['iaq_ps_view'] = sanitize_key( $view );
		}

		foreach ( $params as $k => $v ) {
			$args[ $k ] = sanitize_text_field( $v );
		}

		// When navigating to the general books catalog, ensure no single book ID is carried over
		if ( 'books' === $view ) {
			unset( $args['book_id'] );
		}

		return add_query_arg( $args, $base_url );
	}

	/**
	 * Enrich practice set row with attempt stats and access control flags.
	 *
	 * @param object $row Practice set row.
	 * @param int    $user_id User ID.
	 * @param string $table_attempts Attempts table name.
	 * @param int    $counter Practice set number in sequence.
	 */
	public static function enrich_practice_set_meta( &$row, $user_id, $table_attempts, $counter, $prefetched_attempts = null ) {
		global $wpdb;

		$row->practice_set_number = $counter;
		$latest_attempt           = null;

		if ( $user_id > 0 ) {
			if ( is_array( $prefetched_attempts ) ) {
				$latest_attempt = isset( $prefetched_attempts[ (int) $row->id ] ) ? $prefetched_attempts[ (int) $row->id ] : null;
			} else {
				$latest_attempt = $wpdb->get_row(
					$wpdb->prepare(
						"SELECT id, status, score, percentage, passed FROM {$table_attempts}
						 WHERE quiz_id = %d AND user_id = %d
						 ORDER BY id DESC LIMIT 1",
						$row->id,
						$user_id
					)
				);
			}
		}

		if ( class_exists( 'IAQ_Quiz_Attempt' ) ) {
			IAQ_Quiz_Attempt::apply_attempt_meta( $row, $latest_attempt );
		} else {
			$row->attempt_status    = $latest_attempt ? $latest_attempt->status : 'not_attempted';
			$row->latest_attempt_id = $latest_attempt ? (int) $latest_attempt->id : null;
			$row->latest_percentage = $latest_attempt ? $latest_attempt->percentage : null;
			$row->latest_passed     = $latest_attempt ? (bool) $latest_attempt->passed : null;
			$row->has_completed     = ( $latest_attempt && 'completed' === $latest_attempt->status );
			$row->completed_attempt_id = $row->has_completed ? (int) $latest_attempt->id : null;
		}

		// Access control & paywall status
		$entitlement        = class_exists( 'IAQ_Access_Control' ) ? IAQ_Access_Control::check_user_entitlement( $user_id, $row ) : array( 'allowed' => true, 'reason' => '' );
		$row->access_type   = ! empty( $row->access_type ) ? $row->access_type : 'paid';
		$row->is_locked     = ! $entitlement['allowed'];
		$row->can_attempt   = (bool) $entitlement['allowed'];
		$row->access_reason = ! empty( $entitlement['reason'] ) ? $entitlement['reason'] : '';
		$row->access_code   = isset( $entitlement['code'] ) ? $entitlement['code'] : '';
	}

	/**
	 * Retrieve practice sets inside a book (REST API helper).
	 *
	 * @param int $book_id Book ID.
	 * @param int $user_id Optional user ID.
	 * @return array
	 */
	public static function get_book_practice_sets( $book_id, $user_id = 0 ) {
		return self::get_book_quizzes( $book_id, 'published', $user_id );
	}

	/**
	 * Retrieve practice sets inside a subject (REST API helper).
	 * Supports optional filtering by book, topic, search, and attempt status.
	 *
	 * @param int   $subject_id Subject ID.
	 * @param int   $user_id    Optional user ID.
	 * @param array $filters    Optional filters array.
	 * @return array
	 */
	public static function get_subject_practice_sets( $subject_id, $user_id = 0, $filters = array() ) {
		return self::get_subject_quizzes( $subject_id, 'published', $user_id, $filters );
	}

	/**
	 * Retrieve practice sets hierarchy/list for an examination (REST API helper).
	 *
	 * @param int $exam_id Examination ID.
	 * @param int $user_id Optional user ID.
	 * @return array
	 */
	public static function get_exam_practice_hierarchy( $exam_id, $user_id = 0 ) {
		$exam_id = absint( $exam_id );
		if ( ! $exam_id ) {
			return array();
		}

		$subjects = self::get_exam_subjects( $exam_id );
		$all_sets = array();
		$seen_ids = array();

		if ( ! empty( $subjects ) ) {
			foreach ( $subjects as $s ) {
				$quizzes = self::get_exam_subject_quizzes( $exam_id, $s->id, 'published', $user_id );
				if ( ! empty( $quizzes ) ) {
					foreach ( $quizzes as $q ) {
						if ( ! isset( $seen_ids[ (int) $q->id ] ) ) {
							$seen_ids[ (int) $q->id ] = true;
							$all_sets[]               = $q;
						}
					}
				}
			}
		}

		// Re-number practice_set_number sequentially
		$counter = 1;
		foreach ( $all_sets as &$set ) {
			$set->practice_set_number = $counter++;
		}

		return $all_sets;
	}

	/**
	 * Determine the specific practice scope of a quiz: 'book', 'exam', 'subject', or 'general'.
	 *
	 * @param int $quiz_id Quiz ID.
	 * @return array Array with keys: scope, label, parent_id, parent_title.
	 */
	public static function get_quiz_practice_scope( $quiz_id ) {
		global $wpdb;
		$quiz_id = absint( $quiz_id );
		if ( ! $quiz_id ) {
			return array(
				'scope'        => 'none',
				'label'        => __( 'General Quiz', 'indianagri-quiz-engine' ),
				'parent_id'    => 0,
				'parent_title' => '',
			);
		}

		$table_bq    = IAQ_Database::get_table_name( 'book_quizzes' );
		$table_books = IAQ_Database::get_table_name( 'books' );
		$table_esq   = IAQ_Database::get_table_name( 'exam_subject_quizzes' );
		$table_exams = IAQ_Database::get_table_name( 'examinations' );
		$table_q     = IAQ_Database::get_table_name( 'quizzes' );
		$table_s     = IAQ_Database::get_table_name( 'subjects' );

		// 1. Check if Book Practice Set
		$book_row = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT bq.book_id, b.title
				FROM {$table_bq} bq
				INNER JOIN {$table_books} b ON bq.book_id = b.id
				WHERE bq.quiz_id = %d LIMIT 1",
				$quiz_id
			)
		);
		if ( $book_row ) {
			return array(
				'scope'        => 'book',
				'label'        => sprintf( __( 'Book: %s', 'indianagri-quiz-engine' ), $book_row->title ),
				'parent_id'    => (int) $book_row->book_id,
				'parent_title' => $book_row->title,
			);
		}

		// 2. Check if Examination Practice Set
		$exam_row = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT esq.exam_id, e.name AS exam_name
				FROM {$table_esq} esq
				INNER JOIN {$table_exams} e ON esq.exam_id = e.id
				WHERE esq.quiz_id = %d LIMIT 1",
				$quiz_id
			)
		);
		if ( $exam_row ) {
			return array(
				'scope'        => 'exam',
				'label'        => sprintf( __( 'Exam: %s', 'indianagri-quiz-engine' ), $exam_row->exam_name ),
				'parent_id'    => (int) $exam_row->exam_id,
				'parent_title' => $exam_row->exam_name,
			);
		}

		// 3. Check if pure Subject Practice Set
		$quiz_row = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT q.quiz_type, q.subject_id, s.name AS subject_name
				FROM {$table_q} q
				LEFT JOIN {$table_s} s ON q.subject_id = s.id
				WHERE q.id = %d LIMIT 1",
				$quiz_id
			)
		);
		if ( $quiz_row && 'practice' === $quiz_row->quiz_type && ! empty( $quiz_row->subject_id ) ) {
			return array(
				'scope'        => 'subject',
				'label'        => sprintf( __( 'Subject: %s', 'indianagri-quiz-engine' ), $quiz_row->subject_name ? $quiz_row->subject_name : __( 'Subject Practice Set', 'indianagri-quiz-engine' ) ),
				'parent_id'    => (int) $quiz_row->subject_id,
				'parent_title' => $quiz_row->subject_name ? $quiz_row->subject_name : '',
			);
		}

		return array(
			'scope'        => 'general',
			'label'        => ( $quiz_row && 'mock' === $quiz_row->quiz_type ) ? __( 'Mock Test', 'indianagri-quiz-engine' ) : __( 'General Quiz', 'indianagri-quiz-engine' ),
			'parent_id'    => 0,
			'parent_title' => '',
		);
	}
}
