<?php
/**
 * Independent Course Management & Curriculum Learning Module.
 * Supports Course -> Semester -> Subject -> Unit -> Topic (Notes, Diagrams, PDF, Video, MCQs, Topic Test)
 * while reusing existing Question Bank, Quiz Builder, Bulk Import, Attempts, and Membership Access Control.
 *
 * @package IndianAgri_Quiz_Engine
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class IAQ_Courses {

	/* =========================================================================
	 * 1. COURSE CRUD
	 * ========================================================================= */

	/**
	 * Retrieve courses list.
	 *
	 * @param array $args Query filters.
	 * @return array
	 */
	public static function get_courses( $args = array() ) {
		global $wpdb;

		$table_courses   = IAQ_Database::get_table_name( 'courses' );
		$table_semesters = IAQ_Database::get_table_name( 'course_semesters' );
		$table_subjects  = IAQ_Database::get_table_name( 'course_subjects' );
		$table_topics    = IAQ_Database::get_table_name( 'course_topics' );

		$defaults = array(
			'status'  => '',
			'search'  => '',
			'orderby' => 'display_order',
			'order'   => 'ASC',
			'limit'   => 100,
			'offset'  => 0,
		);
		$r = wp_parse_args( $args, $defaults );

		$where  = array( '1=1' );
		$params = array();

		if ( ! empty( $r['status'] ) ) {
			$where[]  = 'c.status = %s';
			$params[] = $r['status'];
		} else {
			$where[] = "c.status != 'archived'";
		}

		if ( ! empty( $r['search'] ) ) {
			$like     = '%' . $wpdb->esc_like( $r['search'] ) . '%';
			$where[]  = '(c.title LIKE %s OR c.code LIKE %s OR c.category LIKE %s OR c.description LIKE %s)';
			$params[] = $like;
			$params[] = $like;
			$params[] = $like;
			$params[] = $like;
		}

		$where_sql     = implode( ' AND ', $where );
		$allowed_order = array( 'id', 'title', 'display_order', 'created_at' );
		$orderby       = in_array( $r['orderby'], $allowed_order, true ) ? 'c.' . $r['orderby'] : 'c.display_order';
		$order         = 'DESC' === strtoupper( $r['order'] ) ? 'DESC' : 'ASC';
		$limit_sql     = sprintf( 'LIMIT %d OFFSET %d', absint( $r['limit'] ), absint( $r['offset'] ) );

		$sql = "SELECT c.*,
			(SELECT COUNT(*) FROM {$table_semesters} s WHERE s.course_id = c.id AND s.status = 'active') AS semesters_count,
			(SELECT COUNT(*) FROM {$table_subjects} sb WHERE sb.course_id = c.id AND sb.status = 'active') AS subjects_count,
			(SELECT COUNT(*) FROM {$table_topics} t WHERE t.course_id = c.id AND t.status = 'published') AS topics_count
			FROM {$table_courses} c
			WHERE {$where_sql}
			ORDER BY {$orderby} {$order}, c.id ASC
			{$limit_sql}";

		if ( ! empty( $params ) ) {
			$sql = $wpdb->prepare( $sql, $params );
		}

		$rows = $wpdb->get_results( $sql );
		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * Retrieve single course by ID.
	 *
	 * @param int $course_id Course ID.
	 * @return object|null
	 */
	public static function get_course( $course_id ) {
		global $wpdb;
		$course_id = absint( $course_id );
		if ( ! $course_id ) {
			return null;
		}
		$table = IAQ_Database::get_table_name( 'courses' );
		return $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE id = %d", $course_id ) );
	}

	/**
	 * Create or update a course.
	 *
	 * @param array $data Course fields.
	 * @return int|WP_Error Course ID or error.
	 */
	public static function save_course( array $data ) {
		global $wpdb;
		$table = IAQ_Database::get_table_name( 'courses' );

		$id    = isset( $data['id'] ) ? absint( $data['id'] ) : 0;
		$title = isset( $data['title'] ) ? sanitize_text_field( wp_unslash( $data['title'] ) ) : '';
		if ( empty( $title ) ) {
			return new WP_Error( 'missing_title', __( 'Course title is required.', 'indianagri-quiz-engine' ) );
		}

		$slug_base = ! empty( $data['slug'] ) ? sanitize_title( wp_unslash( $data['slug'] ) ) : sanitize_title( $title );
		if ( empty( $slug_base ) ) {
			$slug_base = 'course-' . time();
		}

		// Ensure unique slug safely.
		$slug     = $slug_base;
		$existing = $wpdb->get_var(
			$wpdb->prepare( "SELECT id FROM {$table} WHERE slug = %s AND id != %d LIMIT 1", $slug, $id )
		);
		if ( $existing ) {
			$slug = $slug_base . '-' . time();
		}

		$code       = isset( $data['code'] ) ? sanitize_text_field( wp_unslash( $data['code'] ) ) : '';
		$thumb      = isset( $data['thumbnail_url'] ) ? esc_url_raw( wp_unslash( $data['thumbnail_url'] ) ) : '';
		$desc       = isset( $data['description'] ) ? wp_kses_post( wp_unslash( $data['description'] ) ) : '';
		$category   = isset( $data['category'] ) ? sanitize_text_field( wp_unslash( $data['category'] ) ) : 'Degree Program';
		$duration   = isset( $data['duration'] ) ? sanitize_text_field( wp_unslash( $data['duration'] ) ) : '';
		$instructor = isset( $data['instructor'] ) ? sanitize_text_field( wp_unslash( $data['instructor'] ) ) : '';
		$objectives = isset( $data['learning_objectives'] ) ? sanitize_textarea_field( wp_unslash( $data['learning_objectives'] ) ) : '';
		$access     = ( isset( $data['access_type'] ) && 'free' === sanitize_key( $data['access_type'] ) ) ? 'free' : 'membership';
		$order      = isset( $data['display_order'] ) ? intval( $data['display_order'] ) : 0;
		$raw_status = isset( $data['status'] ) ? sanitize_key( $data['status'] ) : 'draft';
		$status     = in_array( $raw_status, array( 'draft', 'published', 'archived' ), true ) ? $raw_status : 'draft';

		$fields = array(
			'title'               => $title,
			'slug'                => $slug,
			'code'                => $code,
			'thumbnail_url'       => $thumb,
			'description'         => $desc,
			'category'            => $category,
			'duration'            => $duration,
			'instructor'          => $instructor,
			'learning_objectives' => $objectives,
			'access_type'         => $access,
			'display_order'       => $order,
			'status'              => $status,
		);

		$formats = array( '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%d', '%s' );

		if ( $id > 0 ) {
			$fields['updated_at'] = current_time( 'mysql' );
			$formats[]            = '%s';
			$wpdb->update( $table, $fields, array( 'id' => $id ), $formats, array( '%d' ) );
			return $id;
		}

		$fields['created_by'] = get_current_user_id();
		$formats[]            = '%d';
		$fields['created_at'] = current_time( 'mysql' );
		$formats[]            = '%s';

		$wpdb->insert( $table, $fields, $formats );
		return (int) $wpdb->insert_id;
	}

	/**
	 * Archive or delete a course.
	 *
	 * @param int  $course_id Course ID.
	 * @param bool $permanent Permanent delete flag.
	 * @return bool
	 */
	public static function delete_course( $course_id, $permanent = false ) {
		global $wpdb;
		$course_id     = absint( $course_id );
		$table_courses = IAQ_Database::get_table_name( 'courses' );
		if ( ! $course_id ) {
			return false;
		}

		if ( $permanent ) {
			$wpdb->delete( IAQ_Database::get_table_name( 'course_progress' ), array( 'course_id' => $course_id ), array( '%d' ) );
			$wpdb->delete( IAQ_Database::get_table_name( 'course_topic_quizzes' ), array( 'course_id' => $course_id ), array( '%d' ) );
			$wpdb->delete( IAQ_Database::get_table_name( 'course_topics' ), array( 'course_id' => $course_id ), array( '%d' ) );
			$wpdb->delete( IAQ_Database::get_table_name( 'course_units' ), array( 'course_id' => $course_id ), array( '%d' ) );
			$wpdb->delete( IAQ_Database::get_table_name( 'course_subjects' ), array( 'course_id' => $course_id ), array( '%d' ) );
			$wpdb->delete( IAQ_Database::get_table_name( 'course_semesters' ), array( 'course_id' => $course_id ), array( '%d' ) );
			return (bool) $wpdb->delete( $table_courses, array( 'id' => $course_id ), array( '%d' ) );
		}

		return (bool) $wpdb->update(
			$table_courses,
			array( 'status' => 'archived', 'updated_at' => current_time( 'mysql' ) ),
			array( 'id' => $course_id ),
			array( '%s', '%s' ),
			array( '%d' )
		);
	}

	/**
	 * Toggle a course between published and draft status cleanly.
	 *
	 * @param int    $course_id Course ID.
	 * @param string $status    Target status ('published' or 'draft').
	 * @return bool
	 */
	public static function set_course_status( $course_id, $status ) {
		global $wpdb;
		$course_id = absint( $course_id );
		$status    = in_array( $status, array( 'published', 'draft' ), true ) ? $status : 'draft';
		if ( ! $course_id ) {
			return false;
		}
		return (bool) $wpdb->update(
			IAQ_Database::get_table_name( 'courses' ),
			array(
				'status'     => $status,
				'updated_at' => current_time( 'mysql' ),
			),
			array( 'id' => $course_id ),
			array( '%s', '%s' ),
			array( '%d' )
		);
	}

	/**
	 * Duplicate a course and its curriculum structure (linking existing quizzes without duplicating questions).
	 *
	 * @param int $course_id Source course ID.
	 * @return int|WP_Error New course ID or error.
	 */
	public static function duplicate_course( $course_id ) {
		$source = self::get_course( $course_id );
		if ( ! $source ) {
			return new WP_Error( 'not_found', __( 'Source course not found.', 'indianagri-quiz-engine' ) );
		}

		$new_course_id = self::save_course(
			array(
				'title'               => $source->title . ' ' . __( '(Copy)', 'indianagri-quiz-engine' ),
				'code'                => ! empty( $source->code ) ? $source->code . '-COPY' : '',
				'thumbnail_url'       => $source->thumbnail_url,
				'description'         => $source->description,
				'category'            => $source->category,
				'duration'            => $source->duration,
				'instructor'          => $source->instructor,
				'learning_objectives' => $source->learning_objectives,
				'access_type'         => $source->access_type,
				'display_order'       => (int) $source->display_order + 1,
				'status'              => 'draft',
			)
		);
		if ( is_wp_error( $new_course_id ) || ! $new_course_id ) {
			return $new_course_id;
		}

		$curr = self::get_course_curriculum( (int) $source->id, 0, false );
		if ( ! empty( $curr['semesters'] ) ) {
			foreach ( $curr['semesters'] as $sem ) {
				$new_sem = self::save_semester(
					array(
						'course_id'   => $new_course_id,
						'title'       => $sem->title,
						'description' => $sem->description ?? '',
						'sort_order'  => (int) $sem->sort_order,
						'status'      => $sem->status ?? 'active',
					)
				);
				if ( is_wp_error( $new_sem ) || ! $new_sem ) {
					continue;
				}
				foreach ( $sem->subjects as $subj ) {
					$new_subj = self::save_subject(
						array(
							'course_id'         => $new_course_id,
							'semester_id'       => $new_sem,
							'linked_subject_id' => $subj->linked_subject_id ?? null,
							'title'             => $subj->title,
							'code'              => $subj->code ?? '',
							'description'       => $subj->description ?? '',
							'sort_order'        => (int) $subj->sort_order,
							'status'            => $subj->status ?? 'active',
						)
					);
					if ( is_wp_error( $new_subj ) || ! $new_subj ) {
						continue;
					}
					foreach ( $subj->units as $unit ) {
						$new_unit = self::save_unit(
							array(
								'course_id'   => $new_course_id,
								'semester_id' => $new_sem,
								'subject_id'  => $new_subj,
								'title'       => $unit->title,
								'description' => $unit->description ?? '',
								'sort_order'  => (int) $unit->sort_order,
								'status'      => $unit->status ?? 'active',
							)
						);
						if ( is_wp_error( $new_unit ) || ! $new_unit ) {
							continue;
						}
						foreach ( $unit->topics as $tp ) {
							$new_tp = self::save_topic(
								array(
									'course_id'         => $new_course_id,
									'semester_id'       => $new_sem,
									'subject_id'        => $new_subj,
									'unit_id'           => $new_unit,
									'title'             => $tp->title,
									'study_notes'       => $tp->study_notes ?? '',
									'exam_points'       => $tp->exam_points ?? '',
									'pdf_url'           => $tp->pdf_url ?? '',
									'video_url'         => $tp->video_url ?? '',
									'youtube_url'       => $tp->youtube_url ?? '',
									'diagram_urls'      => $tp->diagrams_list ?? array(),
									'is_free_preview'   => ! empty( $tp->is_free_preview ) ? 1 : 0,
									'estimated_minutes' => (int) ( $tp->estimated_minutes ?? 15 ),
									'sort_order'        => (int) $tp->sort_order,
									'status'            => $tp->status ?? 'published',
								)
							);
							if ( ! is_wp_error( $new_tp ) && $new_tp > 0 && ! empty( $tp->quizzes ) ) {
								foreach ( $tp->quizzes as $tq ) {
									self::link_quiz_to_topic( $new_course_id, $new_tp, (int) $tq->quiz_id, $tq->item_role ?? 'practice', $tq->title_override ?? '' );
								}
							}
						}
					}
				}
			}
		}

		return $new_course_id;
	}

	/* =========================================================================
	 * 2. CURRICULUM LEVELS: SEMESTER, SUBJECT, UNIT, TOPIC
	 * ========================================================================= */

	/**
	 * Get semesters for a course.
	 *
	 * @param int $course_id Course ID.
	 * @return array
	 */
	public static function get_semesters( $course_id ) {
		global $wpdb;
		$table = IAQ_Database::get_table_name( 'course_semesters' );
		$rows  = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT * FROM {$table} WHERE course_id = %d ORDER BY sort_order ASC, id ASC",
				absint( $course_id )
			)
		);
		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * Save or update a semester.
	 *
	 * @param array $data Semester fields.
	 * @return int|WP_Error
	 */
	public static function save_semester( array $data ) {
		global $wpdb;
		$table     = IAQ_Database::get_table_name( 'course_semesters' );
		$id        = isset( $data['id'] ) ? absint( $data['id'] ) : 0;
		$course_id = isset( $data['course_id'] ) ? absint( $data['course_id'] ) : 0;
		$title     = isset( $data['title'] ) ? sanitize_text_field( wp_unslash( $data['title'] ) ) : '';

		if ( ! $course_id || empty( $title ) ) {
			return new WP_Error( 'missing_fields', __( 'Course and Semester title are required.', 'indianagri-quiz-engine' ) );
		}

		$sort_order = isset( $data['sort_order'] ) ? intval( $data['sort_order'] ) : 0;
		if ( ! $id && $sort_order <= 0 ) {
			$max        = (int) $wpdb->get_var( $wpdb->prepare( "SELECT MAX(sort_order) FROM {$table} WHERE course_id = %d", $course_id ) );
			$sort_order = $max + 1;
		}

		$fields = array(
			'course_id'   => $course_id,
			'title'       => $title,
			'description' => isset( $data['description'] ) ? sanitize_textarea_field( wp_unslash( $data['description'] ) ) : '',
			'sort_order'  => $sort_order,
			'status'      => ( isset( $data['status'] ) && 'inactive' === $data['status'] ) ? 'inactive' : 'active',
		);

		if ( $id > 0 ) {
			$wpdb->update( $table, $fields, array( 'id' => $id ), array( '%d', '%s', '%s', '%d', '%s' ), array( '%d' ) );
			return $id;
		}

		$fields['created_at'] = current_time( 'mysql' );
		$wpdb->insert( $table, $fields, array( '%d', '%s', '%s', '%d', '%s', '%s' ) );
		return (int) $wpdb->insert_id;
	}

	/**
	 * Delete a semester and its nested curriculum items.
	 *
	 * @param int $semester_id Semester ID.
	 * @return bool
	 */
	public static function delete_semester( $semester_id ) {
		global $wpdb;
		$semester_id = absint( $semester_id );
		if ( ! $semester_id ) {
			return false;
		}

		$topics = $wpdb->get_results( $wpdb->prepare( 'SELECT id FROM ' . IAQ_Database::get_table_name( 'course_topics' ) . ' WHERE semester_id = %d', $semester_id ) );
		if ( is_array( $topics ) ) {
			foreach ( $topics as $t ) {
				self::delete_topic( (int) $t->id );
			}
		}
		$wpdb->delete( IAQ_Database::get_table_name( 'course_units' ), array( 'semester_id' => $semester_id ), array( '%d' ) );
		$wpdb->delete( IAQ_Database::get_table_name( 'course_subjects' ), array( 'semester_id' => $semester_id ), array( '%d' ) );
		return (bool) $wpdb->delete( IAQ_Database::get_table_name( 'course_semesters' ), array( 'id' => $semester_id ), array( '%d' ) );
	}

	/**
	 * Ensure a course has at least one active semester and return its ID.
	 * Allows creating Subjects directly under a Course cleanly.
	 *
	 * @param int $course_id Course ID.
	 * @return int Semester ID.
	 */
	public static function ensure_default_semester( $course_id ) {
		global $wpdb;
		$course_id = absint( $course_id );
		if ( ! $course_id ) {
			return 0;
		}
		$table    = IAQ_Database::get_table_name( 'course_semesters' );
		$existing = (int) $wpdb->get_var(
			$wpdb->prepare( "SELECT id FROM {$table} WHERE course_id = %d AND status = 'active' ORDER BY sort_order ASC, id ASC LIMIT 1", $course_id )
		);
		if ( $existing > 0 ) {
			return $existing;
		}
		$created = self::save_semester(
			array(
				'course_id' => $course_id,
				'title'     => __( 'Main Curriculum', 'indianagri-quiz-engine' ),
			)
		);
		return is_wp_error( $created ) ? 0 : absint( $created );
	}

	/**
	 * Ensure a course subject has at least one unit and return its ID.
	 * Allows creating Chapters/Lessons directly under a Subject cleanly.
	 *
	 * @param int $subject_id Course subject ID.
	 * @return int Unit ID.
	 */
	public static function ensure_default_unit( $subject_id ) {
		global $wpdb;
		$subject_id = absint( $subject_id );
		if ( ! $subject_id ) {
			return 0;
		}
		$table    = IAQ_Database::get_table_name( 'course_units' );
		$existing = (int) $wpdb->get_var(
			$wpdb->prepare( "SELECT id FROM {$table} WHERE subject_id = %d AND status = 'active' ORDER BY sort_order ASC, id ASC LIMIT 1", $subject_id )
		);
		if ( $existing > 0 ) {
			return $existing;
		}
		$created = self::save_unit(
			array(
				'subject_id' => $subject_id,
				'title'      => __( 'Chapters & Lessons', 'indianagri-quiz-engine' ),
			)
		);
		return is_wp_error( $created ) ? 0 : absint( $created );
	}

	/**
	 * Save or update a course subject inside a semester (auto-creates default semester if omitted).
	 *
	 * @param array $data Subject fields.
	 * @return int|WP_Error
	 */
	public static function save_subject( array $data ) {
		global $wpdb;
		$table       = IAQ_Database::get_table_name( 'course_subjects' );
		$id          = isset( $data['id'] ) ? absint( $data['id'] ) : 0;
		$course_id   = isset( $data['course_id'] ) ? absint( $data['course_id'] ) : 0;
		$semester_id = isset( $data['semester_id'] ) ? absint( $data['semester_id'] ) : 0;
		$title       = isset( $data['title'] ) ? sanitize_text_field( wp_unslash( $data['title'] ) ) : '';

		if ( ! $semester_id && $course_id > 0 ) {
			$semester_id = self::ensure_default_semester( $course_id );
		}

		if ( ! $course_id || ! $semester_id || empty( $title ) ) {
			return new WP_Error( 'missing_fields', __( 'Course, Semester, and Subject title are required.', 'indianagri-quiz-engine' ) );
		}

		$sort_order = isset( $data['sort_order'] ) ? intval( $data['sort_order'] ) : 0;
		if ( ! $id && $sort_order <= 0 ) {
			$max        = (int) $wpdb->get_var( $wpdb->prepare( "SELECT MAX(sort_order) FROM {$table} WHERE semester_id = %d", $semester_id ) );
			$sort_order = $max + 1;
		}

		$fields = array(
			'course_id'         => $course_id,
			'semester_id'       => $semester_id,
			'linked_subject_id' => ! empty( $data['linked_subject_id'] ) ? absint( $data['linked_subject_id'] ) : null,
			'title'             => $title,
			'code'              => isset( $data['code'] ) ? sanitize_text_field( wp_unslash( $data['code'] ) ) : '',
			'description'       => isset( $data['description'] ) ? sanitize_textarea_field( wp_unslash( $data['description'] ) ) : '',
			'sort_order'        => $sort_order,
			'status'            => ( isset( $data['status'] ) && 'inactive' === $data['status'] ) ? 'inactive' : 'active',
		);

		$formats = array( '%d', '%d', '%d', '%s', '%s', '%s', '%d', '%s' );
		if ( $id > 0 ) {
			$wpdb->update( $table, $fields, array( 'id' => $id ), $formats, array( '%d' ) );
			return $id;
		}

		$fields['created_at'] = current_time( 'mysql' );
		$formats[]            = '%s';
		$wpdb->insert( $table, $fields, $formats );
		return (int) $wpdb->insert_id;
	}

	/**
	 * Delete a course subject and nested units/topics.
	 *
	 * @param int $subject_id Course subject ID.
	 * @return bool
	 */
	public static function delete_subject( $subject_id ) {
		global $wpdb;
		$subject_id = absint( $subject_id );
		if ( ! $subject_id ) {
			return false;
		}

		$topics = $wpdb->get_results( $wpdb->prepare( 'SELECT id FROM ' . IAQ_Database::get_table_name( 'course_topics' ) . ' WHERE subject_id = %d', $subject_id ) );
		if ( is_array( $topics ) ) {
			foreach ( $topics as $t ) {
				self::delete_topic( (int) $t->id );
			}
		}
		$wpdb->delete( IAQ_Database::get_table_name( 'course_units' ), array( 'subject_id' => $subject_id ), array( '%d' ) );
		return (bool) $wpdb->delete( IAQ_Database::get_table_name( 'course_subjects' ), array( 'id' => $subject_id ), array( '%d' ) );
	}

	/**
	 * Save or update a unit inside a course subject.
	 *
	 * @param array $data Unit fields.
	 * @return int|WP_Error
	 */
	public static function save_unit( array $data ) {
		global $wpdb;
		$table      = IAQ_Database::get_table_name( 'course_units' );
		$id         = isset( $data['id'] ) ? absint( $data['id'] ) : 0;
		$subject_id = isset( $data['subject_id'] ) ? absint( $data['subject_id'] ) : 0;
		$title      = isset( $data['title'] ) ? sanitize_text_field( wp_unslash( $data['title'] ) ) : '';

		if ( ! $subject_id || empty( $title ) ) {
			return new WP_Error( 'missing_fields', __( 'Subject and Unit title are required.', 'indianagri-quiz-engine' ) );
		}

		$subj_row    = $wpdb->get_row( $wpdb->prepare( 'SELECT course_id, semester_id FROM ' . IAQ_Database::get_table_name( 'course_subjects' ) . ' WHERE id = %d', $subject_id ) );
		$course_id   = isset( $data['course_id'] ) && absint( $data['course_id'] ) ? absint( $data['course_id'] ) : ( $subj_row ? (int) $subj_row->course_id : 0 );
		$semester_id = isset( $data['semester_id'] ) && absint( $data['semester_id'] ) ? absint( $data['semester_id'] ) : ( $subj_row ? (int) $subj_row->semester_id : 0 );

		$sort_order = isset( $data['sort_order'] ) ? intval( $data['sort_order'] ) : 0;
		if ( ! $id && $sort_order <= 0 ) {
			$max        = (int) $wpdb->get_var( $wpdb->prepare( "SELECT MAX(sort_order) FROM {$table} WHERE subject_id = %d", $subject_id ) );
			$sort_order = $max + 1;
		}

		$fields = array(
			'course_id'   => $course_id,
			'semester_id' => $semester_id,
			'subject_id'  => $subject_id,
			'title'       => $title,
			'description' => isset( $data['description'] ) ? sanitize_textarea_field( wp_unslash( $data['description'] ) ) : '',
			'sort_order'  => $sort_order,
			'status'      => ( isset( $data['status'] ) && 'inactive' === $data['status'] ) ? 'inactive' : 'active',
		);

		if ( $id > 0 ) {
			$wpdb->update( $table, $fields, array( 'id' => $id ), array( '%d', '%d', '%d', '%s', '%s', '%d', '%s' ), array( '%d' ) );
			return $id;
		}

		$fields['created_at'] = current_time( 'mysql' );
		$wpdb->insert( $table, $fields, array( '%d', '%d', '%d', '%s', '%s', '%d', '%s', '%s' ) );
		return (int) $wpdb->insert_id;
	}

	/**
	 * Delete a unit and its topics.
	 *
	 * @param int $unit_id Unit ID.
	 * @return bool
	 */
	public static function delete_unit( $unit_id ) {
		global $wpdb;
		$unit_id = absint( $unit_id );
		if ( ! $unit_id ) {
			return false;
		}
		$topics = $wpdb->get_results( $wpdb->prepare( 'SELECT id FROM ' . IAQ_Database::get_table_name( 'course_topics' ) . ' WHERE unit_id = %d', $unit_id ) );
		if ( is_array( $topics ) ) {
			foreach ( $topics as $t ) {
				self::delete_topic( (int) $t->id );
			}
		}
		return (bool) $wpdb->delete( IAQ_Database::get_table_name( 'course_units' ), array( 'id' => $unit_id ), array( '%d' ) );
	}

	/**
	 * Get single topic with decoded diagrams.
	 *
	 * @param int $topic_id Topic ID.
	 * @return object|null
	 */
	public static function get_topic( $topic_id ) {
		global $wpdb;
		$topic_id = absint( $topic_id );
		if ( ! $topic_id ) {
			return null;
		}
		$table = IAQ_Database::get_table_name( 'course_topics' );
		$row   = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE id = %d", $topic_id ) );
		if ( $row ) {
			$decoded            = ! empty( $row->diagram_urls ) ? json_decode( $row->diagram_urls, true ) : array();
			$row->diagrams_list = is_array( $decoded ) ? $decoded : array();
		}
		return $row;
	}

	/**
	 * Create or update a topic inside a unit.
	 *
	 * @param array $data Topic fields.
	 * @return int|WP_Error
	 */
	public static function save_topic( array $data ) {
		global $wpdb;
		$table   = IAQ_Database::get_table_name( 'course_topics' );
		$id      = isset( $data['id'] ) ? absint( $data['id'] ) : 0;
		$unit_id = isset( $data['unit_id'] ) ? absint( $data['unit_id'] ) : 0;
		$title   = isset( $data['title'] ) ? sanitize_text_field( wp_unslash( $data['title'] ) ) : '';

		if ( ! $unit_id && $id > 0 ) {
			$existing = self::get_topic( $id );
			$unit_id  = $existing ? (int) $existing->unit_id : 0;
		} elseif ( ! $unit_id && ! empty( $data['subject_id'] ) ) {
			$unit_id = self::ensure_default_unit( absint( $data['subject_id'] ) );
		}

		if ( ! $unit_id || empty( $title ) ) {
			return new WP_Error( 'missing_fields', __( 'Unit and Topic title are required.', 'indianagri-quiz-engine' ) );
		}

		$unit_row    = $wpdb->get_row( $wpdb->prepare( 'SELECT course_id, semester_id, subject_id FROM ' . IAQ_Database::get_table_name( 'course_units' ) . ' WHERE id = %d', $unit_id ) );
		$course_id   = ! empty( $data['course_id'] ) ? absint( $data['course_id'] ) : ( $unit_row ? (int) $unit_row->course_id : 0 );
		$semester_id = ! empty( $data['semester_id'] ) ? absint( $data['semester_id'] ) : ( $unit_row ? (int) $unit_row->semester_id : 0 );
		$subject_id  = ! empty( $data['subject_id'] ) ? absint( $data['subject_id'] ) : ( $unit_row ? (int) $unit_row->subject_id : 0 );

		$sort_order = isset( $data['sort_order'] ) ? intval( $data['sort_order'] ) : 0;
		if ( ! $id && $sort_order <= 0 ) {
			$max        = (int) $wpdb->get_var( $wpdb->prepare( "SELECT MAX(sort_order) FROM {$table} WHERE unit_id = %d", $unit_id ) );
			$sort_order = $max + 1;
		}

		$slug = sanitize_title( $title );
		if ( empty( $slug ) ) {
			$slug = 'topic-' . time();
		}

		$diagrams = array();
		if ( isset( $data['diagram_urls'] ) && is_array( $data['diagram_urls'] ) ) {
			foreach ( $data['diagram_urls'] as $diag ) {
				$d_url = isset( $diag['url'] ) ? esc_url_raw( wp_unslash( $diag['url'] ) ) : '';
				if ( ! empty( $d_url ) ) {
					$diagrams[] = array(
						'url'     => $d_url,
						'caption' => isset( $diag['caption'] ) ? sanitize_text_field( wp_unslash( $diag['caption'] ) ) : '',
					);
				}
			}
		} elseif ( isset( $data['diagram_urls_text'] ) && is_string( $data['diagram_urls_text'] ) ) {
			$lines = explode( "\n", wp_unslash( $data['diagram_urls_text'] ) );
			foreach ( $lines as $ln ) {
				$parts = array_map( 'trim', explode( '|', $ln, 2 ) );
				$d_url = ! empty( $parts[0] ) ? esc_url_raw( $parts[0] ) : '';
				if ( ! empty( $d_url ) ) {
					$diagrams[] = array(
						'url'     => $d_url,
						'caption' => isset( $parts[1] ) ? sanitize_text_field( $parts[1] ) : '',
					);
				}
			}
		}

		$fields = array(
			'course_id'         => $course_id,
			'semester_id'       => $semester_id,
			'subject_id'        => $subject_id,
			'unit_id'           => $unit_id,
			'title'             => $title,
			'slug'              => $slug,
			'study_notes'       => isset( $data['study_notes'] ) ? wp_kses_post( wp_unslash( $data['study_notes'] ) ) : '',
			'exam_points'       => isset( $data['exam_points'] ) ? wp_kses_post( wp_unslash( $data['exam_points'] ) ) : '',
			'pdf_url'           => isset( $data['pdf_url'] ) ? esc_url_raw( wp_unslash( $data['pdf_url'] ) ) : '',
			'video_url'         => isset( $data['video_url'] ) ? esc_url_raw( wp_unslash( $data['video_url'] ) ) : '',
			'youtube_url'       => isset( $data['youtube_url'] ) ? esc_url_raw( wp_unslash( $data['youtube_url'] ) ) : '',
			'diagram_urls'      => wp_json_encode( $diagrams ),
			'quiz_id'           => ! empty( $data['quiz_id'] ) ? absint( $data['quiz_id'] ) : null,
			'is_free_preview'   => ! empty( $data['is_free_preview'] ) ? 1 : 0,
			'estimated_minutes' => isset( $data['estimated_minutes'] ) ? max( 1, absint( $data['estimated_minutes'] ) ) : 15,
			'sort_order'        => $sort_order,
			'status'            => ( isset( $data['status'] ) && 'draft' === $data['status'] ) ? 'draft' : 'published',
		);

		$formats = array( '%d', '%d', '%d', '%d', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%d', '%d', '%d', '%d', '%s' );

		if ( $id > 0 ) {
			self::record_topic_revision( $id );
			$fields['updated_at'] = current_time( 'mysql' );
			$formats[]            = '%s';
			$wpdb->update( $table, $fields, array( 'id' => $id ), $formats, array( '%d' ) );
			if ( ! empty( $fields['quiz_id'] ) ) {
				self::link_quiz_to_topic( $course_id, $id, $fields['quiz_id'], 'practice' );
			}
			self::save_topic_hindi_content( $id, $data );
			return $id;
		}

		$fields['created_at'] = current_time( 'mysql' );
		$formats[]            = '%s';
		$wpdb->insert( $table, $fields, $formats );
		$new_id = (int) $wpdb->insert_id;

		if ( $new_id > 0 && ! empty( $fields['quiz_id'] ) ) {
			self::link_quiz_to_topic( $course_id, $new_id, $fields['quiz_id'], 'practice' );
		}
		if ( $new_id > 0 ) {
			self::save_topic_hindi_content( $new_id, $data );
		}

		return $new_id;
	}

	/**
	 * Persist optional Hindi lesson notes & exam points without altering existing DB schema.
	 *
	 * @param int   $topic_id Topic ID.
	 * @param array $data     Submitted form data.
	 */
	public static function save_topic_hindi_content( $topic_id, array $data ) {
		$topic_id = absint( $topic_id );
		if ( ! $topic_id ) {
			return;
		}
		if ( ! isset( $data['study_notes_hi'] ) && ! isset( $data['exam_points_hi'] ) ) {
			return;
		}
		$existing = self::get_topic_hindi_content( $topic_id );
		$hi_notes = isset( $data['study_notes_hi'] )
			? wp_kses_post( wp_unslash( $data['study_notes_hi'] ) )
			: $existing['study_notes_hi'];
		$hi_pts   = isset( $data['exam_points_hi'] )
			? wp_kses_post( wp_unslash( $data['exam_points_hi'] ) )
			: $existing['exam_points_hi'];

		if ( '' === trim( $hi_notes ) && '' === trim( $hi_pts ) ) {
			delete_option( 'iaq_course_topic_hi_' . $topic_id );
		} else {
			update_option(
				'iaq_course_topic_hi_' . $topic_id,
				array(
					'study_notes_hi' => $hi_notes,
					'exam_points_hi' => $hi_pts,
				),
				false
			);
		}
	}

	/**
	 * Fetch optional Hindi content for a lesson.
	 *
	 * @param int $topic_id Topic ID.
	 * @return array
	 */
	public static function get_topic_hindi_content( $topic_id ) {
		$topic_id = absint( $topic_id );
		$raw      = $topic_id > 0 ? get_option( 'iaq_course_topic_hi_' . $topic_id, array() ) : array();
		return array(
			'study_notes_hi' => ( is_array( $raw ) && ! empty( $raw['study_notes_hi'] ) ) ? (string) $raw['study_notes_hi'] : '',
			'exam_points_hi' => ( is_array( $raw ) && ! empty( $raw['exam_points_hi'] ) ) ? (string) $raw['exam_points_hi'] : '',
		);
	}

	/**
	 * Duplicate a lesson (English + Hindi notes, diagrams, media, and linked quizzes).
	 *
	 * @param int $topic_id Original Topic ID.
	 * @return int|WP_Error New Topic ID or error.
	 */
	public static function duplicate_topic( $topic_id ) {
		$topic_id = absint( $topic_id );
		$orig     = self::get_topic( $topic_id );
		if ( ! $orig ) {
			return new WP_Error( 'not_found', __( 'Lesson not found.', 'indianagri-quiz-engine' ) );
		}

		$hi = self::get_topic_hindi_content( $topic_id );
		$new_id = self::save_topic(
			array(
				'course_id'         => (int) $orig->course_id,
				'semester_id'       => (int) $orig->semester_id,
				'subject_id'        => (int) $orig->subject_id,
				'unit_id'           => (int) $orig->unit_id,
				'title'             => $orig->title . ' ' . __( '(Copy)', 'indianagri-quiz-engine' ),
				'study_notes'       => (string) ( $orig->study_notes ?? '' ),
				'exam_points'       => (string) ( $orig->exam_points ?? '' ),
				'study_notes_hi'    => $hi['study_notes_hi'],
				'exam_points_hi'    => $hi['exam_points_hi'],
				'pdf_url'           => (string) ( $orig->pdf_url ?? '' ),
				'video_url'         => (string) ( $orig->video_url ?? '' ),
				'youtube_url'       => (string) ( $orig->youtube_url ?? '' ),
				'diagram_urls'      => ! empty( $orig->diagram_urls ) ? json_decode( (string) $orig->diagram_urls, true ) : array(),
				'is_free_preview'   => ! empty( $orig->is_free_preview ) ? 1 : 0,
				'estimated_minutes' => max( 1, (int) ( $orig->estimated_minutes ?? 15 ) ),
				'status'            => 'draft',
			)
		);

		if ( ! is_wp_error( $new_id ) && $new_id > 0 ) {
			$quizzes = self::get_topic_quizzes( $topic_id );
			if ( is_array( $quizzes ) ) {
				foreach ( $quizzes as $qz ) {
					$qid = (int) ( $qz->quiz_id ?? $qz->id ?? 0 );
					if ( $qid > 0 ) {
						self::link_quiz_to_topic(
							(int) $orig->course_id,
							$new_id,
							$qid,
							! empty( $qz->item_role ) ? (string) $qz->item_role : 'practice',
							! empty( $qz->title_override ) ? (string) $qz->title_override : ''
						);
					}
				}
			}
		}

		return $new_id;
	}

	/**
	 * Parse rich lesson HTML into ordered structured textbook blocks shared between
	 * the WordPress frontend and the Flutter mobile app.
	 *
	 * @param string $html Lesson HTML content.
	 * @return array List of blocks: [ 'type' => string, 'label' => string, 'body' => string ].
	 */
	public static function parse_lesson_blocks( $html ) {
		$html = trim( (string) $html );
		if ( '' === $html ) {
			return array();
		}

		$to_plain = function( $s ) {
			$s = str_ireplace( array( '</p>', '</div>', '</li>', '<br>', '<br/>', '<br />', '</h1>', '</h2>', '</h3>', '</h4>', '</tr>' ), "\n", (string) $s );
			$s = html_entity_decode( wp_strip_all_tags( $s ), ENT_QUOTES, 'UTF-8' );
			$s = preg_replace( "/\n{3,}/", "\n\n", $s );
			return trim( (string) $s );
		};

		$blocks  = array();
		$pattern = '/<div\s+class="[^"]*iaq-blk\s+iaq-blk-([a-z]+)[^"]*"[^>]*>(.*?)<\/div>/is';
		$offset  = 0;

		if ( preg_match_all( $pattern, $html, $matches, PREG_OFFSET_CAPTURE ) ) {
			foreach ( $matches[0] as $idx => $full_match ) {
				$pos = (int) $full_match[1];
				if ( $pos > $offset ) {
					$before = $to_plain( substr( $html, $offset, $pos - $offset ) );
					if ( '' !== $before ) {
						$blocks[] = array(
							'type'  => 'text',
							'label' => '',
							'body'  => $before,
						);
					}
				}

				$type  = strtolower( (string) $matches[1][ $idx ][0] );
				$inner = (string) $matches[2][ $idx ][0];
				$label = ucfirst( $type );
				if ( preg_match( '/<strong[^>]*class="[^"]*iaq-blk-title[^"]*"[^>]*>(.*?)<\/strong>/is', $inner, $lm ) ) {
					$label = trim( wp_strip_all_tags( html_entity_decode( $lm[1], ENT_QUOTES, 'UTF-8' ) ) );
					$inner = str_replace( $lm[0], '', $inner );
				}
				$body = $to_plain( $inner );
				if ( '' !== $body || '' !== $label ) {
					$blocks[] = array(
						'type'  => $type,
						'label' => $label,
						'body'  => $body,
					);
				}
				$offset = $pos + strlen( (string) $full_match[0] );
			}
		}

		if ( $offset < strlen( $html ) ) {
			$after = $to_plain( substr( $html, $offset ) );
			if ( '' !== $after ) {
				$blocks[] = array(
					'type'  => 'text',
					'label' => '',
					'body'  => $after,
				);
			}
		}

		return $blocks;
	}

	/**
	 * Delete a topic and its progress/quiz mappings (without deleting shared quizzes or questions).
	 *
	 * @param int $topic_id Topic ID.
	 * @return bool
	 */
	public static function delete_topic( $topic_id ) {
		global $wpdb;
		$topic_id = absint( $topic_id );
		if ( ! $topic_id ) {
			return false;
		}
		delete_option( 'iaq_course_topic_hi_' . $topic_id );
		delete_option( 'iaq_course_topic_revs_' . $topic_id );
		$wpdb->delete( IAQ_Database::get_table_name( 'course_progress' ), array( 'topic_id' => $topic_id ), array( '%d' ) );
		$wpdb->delete( IAQ_Database::get_table_name( 'course_topic_quizzes' ), array( 'topic_id' => $topic_id ), array( '%d' ) );
		return (bool) $wpdb->delete( IAQ_Database::get_table_name( 'course_topics' ), array( 'id' => $topic_id ), array( '%d' ) );
	}

	/**
	 * Record a lightweight revision snapshot before updating a chapter (keeps latest 10).
	 *
	 * @param int $topic_id Topic ID.
	 */
	public static function record_topic_revision( $topic_id ) {
		$topic_id = absint( $topic_id );
		if ( ! $topic_id ) {
			return;
		}
		$prev = self::get_topic( $topic_id );
		if ( ! $prev ) {
			return;
		}
		$hi = self::get_topic_hindi_content( $topic_id );
		$revs = get_option( 'iaq_course_topic_revs_' . $topic_id, array() );
		if ( ! is_array( $revs ) ) {
			$revs = array();
		}
		$user = function_exists( 'wp_get_current_user' ) ? wp_get_current_user() : null;
		$author = ( is_object( $user ) && ! empty( $user->display_name ) ) ? (string) $user->display_name : 'Admin';
		array_unshift(
			$revs,
			array(
				'rev_id'         => uniqid( 'rev_' ),
				'saved_at'       => current_time( 'mysql' ),
				'author'         => $author,
				'title'          => (string) ( $prev->title ?? '' ),
				'study_notes'    => (string) ( $prev->study_notes ?? '' ),
				'exam_points'    => (string) ( $prev->exam_points ?? '' ),
				'study_notes_hi' => $hi['study_notes_hi'],
				'exam_points_hi' => $hi['exam_points_hi'],
			)
		);
		$revs = array_slice( $revs, 0, 10 );
		update_option( 'iaq_course_topic_revs_' . $topic_id, $revs, false );
	}

	/**
	 * Get saved revision snapshots for a chapter (newest first).
	 *
	 * @param int $topic_id Topic ID.
	 * @return array
	 */
	public static function get_topic_revisions( $topic_id ) {
		$topic_id = absint( $topic_id );
		$revs     = $topic_id > 0 ? get_option( 'iaq_course_topic_revs_' . $topic_id, array() ) : array();
		return is_array( $revs ) ? $revs : array();
	}

	/**
	 * Restore a chapter back to a saved revision snapshot.
	 *
	 * @param int    $topic_id Topic ID.
	 * @param string $rev_id   Revision ID.
	 * @return bool
	 */
	public static function restore_topic_revision( $topic_id, $rev_id ) {
		$topic_id = absint( $topic_id );
		$rev_id   = sanitize_text_field( (string) $rev_id );
		if ( ! $topic_id || '' === $rev_id ) {
			return false;
		}
		$revs   = self::get_topic_revisions( $topic_id );
		$target = null;
		foreach ( $revs as $r ) {
			if ( isset( $r['rev_id'] ) && (string) $r['rev_id'] === $rev_id ) {
				$target = $r;
				break;
			}
		}
		if ( ! $target ) {
			return false;
		}
		$orig = self::get_topic( $topic_id );
		if ( ! $orig ) {
			return false;
		}
		$res = self::save_topic(
			array(
				'id'                => $topic_id,
				'course_id'         => (int) $orig->course_id,
				'semester_id'       => (int) $orig->semester_id,
				'subject_id'        => (int) $orig->subject_id,
				'unit_id'           => (int) $orig->unit_id,
				'title'             => ! empty( $target['title'] ) ? $target['title'] : $orig->title,
				'study_notes'       => (string) ( $target['study_notes'] ?? '' ),
				'exam_points'       => (string) ( $target['exam_points'] ?? '' ),
				'study_notes_hi'    => (string) ( $target['study_notes_hi'] ?? '' ),
				'exam_points_hi'    => (string) ( $target['exam_points_hi'] ?? '' ),
				'pdf_url'           => (string) ( $orig->pdf_url ?? '' ),
				'video_url'         => (string) ( $orig->video_url ?? '' ),
				'youtube_url'       => (string) ( $orig->youtube_url ?? '' ),
				'diagram_urls'      => ! empty( $orig->diagram_urls ) ? json_decode( (string) $orig->diagram_urls, true ) : array(),
				'is_free_preview'   => ! empty( $orig->is_free_preview ) ? 1 : 0,
				'estimated_minutes' => max( 1, (int) ( $orig->estimated_minutes ?? 15 ) ),
				'status'            => (string) ( $orig->status ?? 'published' ),
			)
		);
		return ! is_wp_error( $res ) && $res > 0;
	}

	/**
	 * Toggle student bookmark on a chapter (stored in usermeta).
	 *
	 * @param int $user_id  User ID.
	 * @param int $topic_id Chapter/Topic ID.
	 * @return bool True if bookmarked after toggle, false if removed.
	 */
	public static function toggle_chapter_bookmark( $user_id, $topic_id ) {
		$user_id  = absint( $user_id );
		$topic_id = absint( $topic_id );
		if ( ! $user_id || ! $topic_id ) {
			return false;
		}
		$list = get_user_meta( $user_id, '_iaq_bookmarked_chapters', true );
		$list = is_array( $list ) ? array_values( array_unique( array_map( 'absint', $list ) ) ) : array();
		if ( in_array( $topic_id, $list, true ) ) {
			$list = array_values( array_diff( $list, array( $topic_id ) ) );
			update_user_meta( $user_id, '_iaq_bookmarked_chapters', $list );
			return false;
		}
		$list[] = $topic_id;
		update_user_meta( $user_id, '_iaq_bookmarked_chapters', $list );
		return true;
	}

	/**
	 * Check whether a student has bookmarked a chapter.
	 *
	 * @param int $user_id  User ID.
	 * @param int $topic_id Chapter/Topic ID.
	 * @return bool
	 */
	public static function is_chapter_bookmarked( $user_id, $topic_id ) {
		$user_id  = absint( $user_id );
		$topic_id = absint( $topic_id );
		if ( ! $user_id || ! $topic_id ) {
			return false;
		}
		$list = get_user_meta( $user_id, '_iaq_bookmarked_chapters', true );
		return is_array( $list ) && in_array( $topic_id, array_map( 'absint', $list ), true );
	}

	/**
	 * Dynamically reorder semesters, subjects, units, or topics via drag-and-drop.
	 *
	 * @param string $level       'semester' | 'subject' | 'unit' | 'topic'.
	 * @param array  $ordered_ids Array of IDs in new visual sequence.
	 * @return bool
	 */
	public static function reorder_level( $level, array $ordered_ids ) {
		global $wpdb;

		$map = array(
			'semester' => 'course_semesters',
			'subject'  => 'course_subjects',
			'unit'     => 'course_units',
			'topic'    => 'course_topics',
		);

		if ( ! isset( $map[ $level ] ) || empty( $ordered_ids ) ) {
			return false;
		}

		$table = IAQ_Database::get_table_name( $map[ $level ] );
		$pos   = 1;
		foreach ( $ordered_ids as $item_id ) {
			$item_id = absint( $item_id );
			if ( $item_id > 0 ) {
				$wpdb->update( $table, array( 'sort_order' => $pos++ ), array( 'id' => $item_id ), array( '%d' ), array( '%d' ) );
			}
		}

		return true;
	}

	/* =========================================================================
	 * 3. MCQ & QUIZ ENGINE INTEGRATION (ZERO DUPLICATION)
	 * ========================================================================= */

	/**
	 * Link an existing IAQ quiz (Practice Set / Topic Test) to a topic.
	 *
	 * @param int    $course_id      Course ID.
	 * @param int    $topic_id       Topic ID.
	 * @param int    $quiz_id        Existing quiz ID.
	 * @param string $item_role      'practice' | 'test'.
	 * @param string $title_override Optional display label.
	 * @return bool
	 */
	public static function link_quiz_to_topic( $course_id, $topic_id, $quiz_id, $item_role = 'practice', $title_override = '' ) {
		global $wpdb;

		$course_id = absint( $course_id );
		$topic_id  = absint( $topic_id );
		$quiz_id   = absint( $quiz_id );
		$item_role = in_array( $item_role, array( 'practice', 'test' ), true ) ? $item_role : 'practice';

		if ( ! $topic_id || ! $quiz_id ) {
			return false;
		}

		if ( ! $course_id ) {
			$topic     = self::get_topic( $topic_id );
			$course_id = $topic ? (int) $topic->course_id : 0;
		}

		$table_tq = IAQ_Database::get_table_name( 'course_topic_quizzes' );
		$existing = $wpdb->get_var(
			$wpdb->prepare( "SELECT id FROM {$table_tq} WHERE topic_id = %d AND quiz_id = %d LIMIT 1", $topic_id, $quiz_id )
		);

		if ( $existing ) {
			$wpdb->update(
				$table_tq,
				array(
					'item_role'      => $item_role,
					'title_override' => sanitize_text_field( $title_override ),
				),
				array( 'id' => (int) $existing ),
				array( '%s', '%s' ),
				array( '%d' )
			);
			return true;
		}

		$max_order = (int) $wpdb->get_var( $wpdb->prepare( "SELECT MAX(sort_order) FROM {$table_tq} WHERE topic_id = %d", $topic_id ) );
		$wpdb->insert(
			$table_tq,
			array(
				'course_id'      => $course_id,
				'topic_id'       => $topic_id,
				'quiz_id'        => $quiz_id,
				'item_role'      => $item_role,
				'title_override' => sanitize_text_field( $title_override ),
				'sort_order'     => $max_order + 1,
				'created_at'     => current_time( 'mysql' ),
			),
			array( '%d', '%d', '%d', '%s', '%s', '%d', '%s' )
		);

		return true;
	}

	/**
	 * Detach a quiz from a topic (without deleting the quiz or its questions).
	 *
	 * @param int $topic_id Topic ID.
	 * @param int $quiz_id  Quiz ID.
	 * @return bool
	 */
	public static function unlink_quiz_from_topic( $topic_id, $quiz_id ) {
		global $wpdb;
		$table_tq = IAQ_Database::get_table_name( 'course_topic_quizzes' );
		$table_t  = IAQ_Database::get_table_name( 'course_topics' );

		$wpdb->delete(
			$table_tq,
			array(
				'topic_id' => absint( $topic_id ),
				'quiz_id'  => absint( $quiz_id ),
			),
			array( '%d', '%d' )
		);

		$wpdb->query(
			$wpdb->prepare(
				"UPDATE {$table_t} SET quiz_id = NULL WHERE id = %d AND quiz_id = %d",
				absint( $topic_id ),
				absint( $quiz_id )
			)
		);

		return true;
	}

	/**
	 * Ensure a dedicated practice or test quiz exists for a topic and return its ID.
	 *
	 * @param int    $topic_id  Topic ID.
	 * @param string $item_role 'practice' | 'test'.
	 * @param array  $args      Quiz metadata overrides.
	 * @return int|WP_Error Quiz ID or error.
	 */
	public static function ensure_topic_quiz( $topic_id, $item_role = 'practice', array $args = array() ) {
		$topic_id  = absint( $topic_id );
		$item_role = in_array( $item_role, array( 'practice', 'test' ), true ) ? $item_role : 'practice';
		$topic     = self::get_topic( $topic_id );

		if ( ! $topic ) {
			return new WP_Error( 'invalid_topic', __( 'Course topic not found.', 'indianagri-quiz-engine' ) );
		}

		// Reuse linked quiz of the requested role if already attached.
		$existing_links = self::get_topic_quizzes( $topic_id, 0 );
		foreach ( $existing_links as $lnk ) {
			if ( $lnk->item_role === $item_role ) {
				return (int) $lnk->quiz_id;
			}
		}

		if ( 'practice' === $item_role && ! empty( $topic->quiz_id ) ) {
			self::link_quiz_to_topic( (int) $topic->course_id, $topic_id, (int) $topic->quiz_id, 'practice' );
			return (int) $topic->quiz_id;
		}

		global $wpdb;
		$subj_row = $wpdb->get_row(
			$wpdb->prepare( 'SELECT linked_subject_id, title FROM ' . IAQ_Database::get_table_name( 'course_subjects' ) . ' WHERE id = %d', $topic->subject_id )
		);
		$course_row = self::get_course( (int) $topic->course_id );

		$title_suffix = ( 'test' === $item_role ) ? __( 'Topic Test', 'indianagri-quiz-engine' ) : __( 'Topic Practice MCQs', 'indianagri-quiz-engine' );
		$quiz_title   = ! empty( $args['title'] ) ? sanitize_text_field( $args['title'] ) : $topic->title . ' — ' . $title_suffix;

		$quiz_data = array(
			'title'             => $quiz_title,
			'quiz_type'         => 'practice',
			'subject_id'        => ( $subj_row && ! empty( $subj_row->linked_subject_id ) ) ? (int) $subj_row->linked_subject_id : 0,
			'exam_category'     => $course_row ? $course_row->title : 'General Agriculture',
			'duration_minutes'  => isset( $args['duration_minutes'] ) ? absint( $args['duration_minutes'] ) : ( 'test' === $item_role ? 20 : 0 ),
			'correct_marks'     => isset( $args['correct_marks'] ) ? floatval( $args['correct_marks'] ) : 1.0,
			'negative_marks'    => isset( $args['negative_marks'] ) ? floatval( $args['negative_marks'] ) : 0.25,
			'pass_percentage'   => isset( $args['pass_percentage'] ) ? floatval( $args['pass_percentage'] ) : 50.0,
			'shuffle_questions' => 1,
			'shuffle_options'   => 1,
			'access_type'       => ( ! empty( $topic->is_free_preview ) || ( $course_row && 'free' === $course_row->access_type ) ) ? 'free' : 'paid',
			'show_answers_mode' => ( 'test' === $item_role ) ? 'after_submit' : 'immediate',
			'status'            => 'published',
		);

		$quiz_id = IAQ_Quiz_Builder::save_quiz( $quiz_data );
		if ( is_wp_error( $quiz_id ) || ! $quiz_id ) {
			return is_wp_error( $quiz_id ) ? $quiz_id : new WP_Error( 'quiz_create_failed', __( 'Could not create topic quiz.', 'indianagri-quiz-engine' ) );
		}

		self::link_quiz_to_topic( (int) $topic->course_id, $topic_id, (int) $quiz_id, $item_role );
		if ( empty( $topic->quiz_id ) && 'practice' === $item_role ) {
			$wpdb->update(
				IAQ_Database::get_table_name( 'course_topics' ),
				array( 'quiz_id' => (int) $quiz_id ),
				array( 'id' => $topic_id ),
				array( '%d' ),
				array( '%d' )
			);
		}

		return (int) $quiz_id;
	}

	/**
	 * Assign an existing Question Bank MCQ to a topic's practice/test quiz without duplication.
	 *
	 * @param int    $topic_id    Topic ID.
	 * @param int    $question_id Existing question ID.
	 * @param string $item_role   'practice' | 'test'.
	 * @return bool|WP_Error
	 */
	public static function assign_question_to_topic( $topic_id, $question_id, $item_role = 'practice' ) {
		$quiz_id = self::ensure_topic_quiz( $topic_id, $item_role );
		if ( is_wp_error( $quiz_id ) ) {
			return $quiz_id;
		}
		return IAQ_Quiz_Builder::assign_questions_to_quiz( (int) $quiz_id, array( absint( $question_id ) ) );
	}

	/**
	 * Create a new Question Bank MCQ and assign it directly to a topic quiz.
	 *
	 * @param int    $topic_id      Topic ID.
	 * @param array  $question_data Question Bank fields.
	 * @param string $item_role     'practice' | 'test'.
	 * @return int|WP_Error Created Question ID or error.
	 */
	public static function create_and_assign_question_to_topic( $topic_id, array $question_data, $item_role = 'practice' ) {
		$quiz_id = self::ensure_topic_quiz( $topic_id, $item_role );
		if ( is_wp_error( $quiz_id ) ) {
			return $quiz_id;
		}

		$question_id = IAQ_Question_Bank::save_question( $question_data );
		if ( is_wp_error( $question_id ) ) {
			return $question_id;
		}

		IAQ_Quiz_Builder::assign_questions_to_quiz( (int) $quiz_id, array( (int) $question_id ) );
		return (int) $question_id;
	}

	/**
	 * Bulk import CSV/JSON MCQs into a topic quiz using existing IAQ_Import_Export.
	 *
	 * @param int    $topic_id      Topic ID.
	 * @param string $file_path     Uploaded temp file path.
	 * @param string $original_name Original filename.
	 * @param string $item_role     'practice' | 'test'.
	 * @return array
	 */
	public static function bulk_import_questions_to_topic( $topic_id, $file_path, $original_name, $item_role = 'practice' ) {
		$quiz_id = self::ensure_topic_quiz( $topic_id, $item_role );
		if ( is_wp_error( $quiz_id ) ) {
			return array(
				'success' => false,
				'message' => $quiz_id->get_error_message(),
			);
		}
		return IAQ_Import_Export::import_from_file( $file_path, (int) $quiz_id, null, $original_name );
	}

	/**
	 * Get all quizzes attached to a topic, enriched with student latest attempt info.
	 *
	 * @param int $topic_id Topic ID.
	 * @param int $user_id  Optional student ID.
	 * @return array
	 */
	public static function get_topic_quizzes( $topic_id, $user_id = 0 ) {
		global $wpdb;
		$topic_id = absint( $topic_id );
		if ( ! $topic_id ) {
			return array();
		}

		$table_tq      = IAQ_Database::get_table_name( 'course_topic_quizzes' );
		$table_quizzes = IAQ_Database::get_table_name( 'quizzes' );

		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT tq.*, q.title AS quiz_title, q.quiz_type, q.total_questions, q.total_marks,
				        q.duration_minutes, q.correct_marks, q.negative_marks, q.show_answers_mode, q.status AS quiz_status
				 FROM {$table_tq} tq
				 INNER JOIN {$table_quizzes} q ON tq.quiz_id = q.id
				 WHERE tq.topic_id = %d AND q.status != 'archived'
				 ORDER BY tq.sort_order ASC, tq.id ASC",
				$topic_id
			)
		);

		$rows = is_array( $rows ) ? $rows : array();
		if ( $user_id > 0 && ! empty( $rows ) && class_exists( 'IAQ_Quiz_Attempt' ) ) {
			$quiz_ids     = array_map( function( $r ) { return (int) $r->quiz_id; }, $rows );
			$attempts_map = IAQ_Quiz_Attempt::get_user_latest_attempts_map( $user_id, $quiz_ids );
			foreach ( $rows as &$r ) {
				$r->latest_attempt = isset( $attempts_map[ (int) $r->quiz_id ] ) ? $attempts_map[ (int) $r->quiz_id ] : null;
			}
		}

		return $rows;
	}

	/* =========================================================================
	 * 4. NESTED CURRICULUM TREE & STUDENT PROGRESS
	 * ========================================================================= */

	/**
	 * Build complete 5-level curriculum tree: Course -> Semesters -> Subjects -> Units -> Topics -> Quizzes.
	 * Calculates student completion & accuracy metrics without touching existing progress tables.
	 *
	 * @param int  $course_id      Course ID.
	 * @param int  $user_id        Optional user ID for progress decoration.
	 * @param bool $published_only Filter draft topics when rendering to students.
	 * @return array
	 */
	public static function get_course_curriculum( $course_id, $user_id = 0, $published_only = false ) {
		global $wpdb;
		$course_id = absint( $course_id );
		if ( ! $course_id ) {
			return array( 'semesters' => array(), 'stats' => array() );
		}

		$table_sem   = IAQ_Database::get_table_name( 'course_semesters' );
		$table_subj  = IAQ_Database::get_table_name( 'course_subjects' );
		$table_unit  = IAQ_Database::get_table_name( 'course_units' );
		$table_topic = IAQ_Database::get_table_name( 'course_topics' );
		$table_tq    = IAQ_Database::get_table_name( 'course_topic_quizzes' );
		$table_q     = IAQ_Database::get_table_name( 'quizzes' );
		$table_prog  = IAQ_Database::get_table_name( 'course_progress' );

		$semesters = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$table_sem} WHERE course_id = %d ORDER BY sort_order ASC, id ASC", $course_id ) );
		$subjects  = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$table_subj} WHERE course_id = %d ORDER BY sort_order ASC, id ASC", $course_id ) );
		$units     = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$table_unit} WHERE course_id = %d ORDER BY sort_order ASC, id ASC", $course_id ) );

		$topic_status_sql = $published_only ? "AND status = 'published'" : '';
		$topics           = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$table_topic} WHERE course_id = %d {$topic_status_sql} ORDER BY sort_order ASC, id ASC", $course_id ) );

		$topic_quizzes_rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT tq.*, q.title AS quiz_title, q.total_questions, q.duration_minutes, q.show_answers_mode, q.status AS quiz_status
				 FROM {$table_tq} tq
				 INNER JOIN {$table_q} q ON tq.quiz_id = q.id
				 WHERE tq.course_id = %d AND q.status != 'archived'
				 ORDER BY tq.sort_order ASC, tq.id ASC",
				$course_id
			)
		);

		$progress_by_topic = array();
		$last_topic_id     = 0;
		$last_accessed_at  = '';
		if ( $user_id > 0 ) {
			$prog_rows = $wpdb->get_results(
				$wpdb->prepare(
					"SELECT * FROM {$table_prog} WHERE user_id = %d AND course_id = %d",
					absint( $user_id ),
					$course_id
				)
			);
			if ( is_array( $prog_rows ) ) {
				foreach ( $prog_rows as $pr ) {
					$progress_by_topic[ (int) $pr->topic_id ] = $pr;
					if ( ! empty( $pr->last_accessed_at ) && $pr->last_accessed_at >= $last_accessed_at ) {
						$last_accessed_at = $pr->last_accessed_at;
						$last_topic_id    = (int) $pr->topic_id;
					}
				}
			}
		}

		// Batch load user's latest quiz attempts for any quizzes linked in this course.
		$attempts_map = array();
		if ( $user_id > 0 && is_array( $topic_quizzes_rows ) && ! empty( $topic_quizzes_rows ) && class_exists( 'IAQ_Quiz_Attempt' ) ) {
			$all_q_ids    = array_unique( array_map( function( $r ) { return (int) $r->quiz_id; }, $topic_quizzes_rows ) );
			$loaded_map   = IAQ_Quiz_Attempt::get_user_latest_attempts_map( $user_id, $all_q_ids );
			$attempts_map = is_array( $loaded_map ) ? $loaded_map : array();
		}

		// Index topic quizzes by topic_id.
		$quizzes_by_topic = array();
		$linked_quiz_ids  = array();
		if ( is_array( $topic_quizzes_rows ) ) {
			foreach ( $topic_quizzes_rows as $tqr ) {
				$tqr->latest_attempt = isset( $attempts_map[ (int) $tqr->quiz_id ] ) ? $attempts_map[ (int) $tqr->quiz_id ] : null;
				$quizzes_by_topic[ (int) $tqr->topic_id ][] = $tqr;
				$linked_quiz_ids[ (int) $tqr->quiz_id ]     = true;
			}
		}

		// Index topics by unit_id.
		$topics_by_unit = array();
		$total_topics   = 0;
		$done_topics    = 0;
		if ( is_array( $topics ) ) {
			foreach ( $topics as $tp ) {
				$decoded           = ! empty( $tp->diagram_urls ) ? json_decode( $tp->diagram_urls, true ) : array();
				$tp->diagrams_list = is_array( $decoded ) ? $decoded : array();
				$tp->quizzes       = isset( $quizzes_by_topic[ (int) $tp->id ] ) ? $quizzes_by_topic[ (int) $tp->id ] : array();
				$tp->is_completed  = ( isset( $progress_by_topic[ (int) $tp->id ] ) && ! empty( $progress_by_topic[ (int) $tp->id ]->is_completed ) );
				$tp->notes_read    = ( isset( $progress_by_topic[ (int) $tp->id ] ) && ! empty( $progress_by_topic[ (int) $tp->id ]->notes_read ) );

				$total_topics++;
				if ( $tp->is_completed ) {
					$done_topics++;
				}
				$topics_by_unit[ (int) $tp->unit_id ][] = $tp;
			}
		}

		// Index units by subject_id.
		$units_by_subject = array();
		if ( is_array( $units ) ) {
			foreach ( $units as $u ) {
				$u_topics     = isset( $topics_by_unit[ (int) $u->id ] ) ? $topics_by_unit[ (int) $u->id ] : array();
				$u_done       = 0;
				foreach ( $u_topics as $ut ) {
					if ( $ut->is_completed ) {
						$u_done++;
					}
				}
				$u->topics          = $u_topics;
				$u->total_topics    = count( $u_topics );
				$u->completed_count = $u_done;
				$units_by_subject[ (int) $u->subject_id ][] = $u;
			}
		}

		// Index subjects by semester_id.
		$subjects_by_sem = array();
		if ( is_array( $subjects ) ) {
			foreach ( $subjects as $sb ) {
				$sb_units = isset( $units_by_subject[ (int) $sb->id ] ) ? $units_by_subject[ (int) $sb->id ] : array();
				$sb_total = 0;
				$sb_done  = 0;
				foreach ( $sb_units as $su ) {
					$sb_total += (int) $su->total_topics;
					$sb_done  += (int) $su->completed_count;
				}
				$sb->units           = $sb_units;
				$sb->total_topics    = $sb_total;
				$sb->completed_count = $sb_done;
				$sb->progress_pct    = $sb_total > 0 ? (int) round( ( $sb_done / $sb_total ) * 100 ) : 0;
				$subjects_by_sem[ (int) $sb->semester_id ][] = $sb;
			}
		}

		// Assemble semesters tree.
		$sem_tree = array();
		if ( is_array( $semesters ) ) {
			foreach ( $semesters as $sm ) {
				$sm_subjs = isset( $subjects_by_sem[ (int) $sm->id ] ) ? $subjects_by_sem[ (int) $sm->id ] : array();
				$sm_total = 0;
				$sm_done  = 0;
				foreach ( $sm_subjs as $ssb ) {
					$sm_total += (int) $ssb->total_topics;
					$sm_done  += (int) $ssb->completed_count;
				}
				$sm->subjects        = $sm_subjs;
				$sm->total_topics    = $sm_total;
				$sm->completed_count = $sm_done;
				$sm->progress_pct    = $sm_total > 0 ? (int) round( ( $sm_done / $sm_total ) * 100 ) : 0;
				$sem_tree[]          = $sm;
			}
		}

		// Calculate MCQ accuracy across completed topic attempts.
		$mcq_accuracy = null;
		$mcq_attempts = 0;
		$pct_sum      = 0.0;
		foreach ( $attempts_map as $att ) {
			if ( $att && isset( $att->status ) && 'completed' === $att->status ) {
				$mcq_attempts++;
				$pct_sum += floatval( $att->percentage );
			}
		}
		if ( $mcq_attempts > 0 ) {
			$mcq_accuracy = round( $pct_sum / $mcq_attempts, 1 );
		}

		return array(
			'semesters' => $sem_tree,
			'stats'     => array(
				'semesters_count'       => count( $sem_tree ),
				'subjects_count'        => is_array( $subjects ) ? count( $subjects ) : 0,
				'units_count'           => is_array( $units ) ? count( $units ) : 0,
				'total_topics'          => $total_topics,
				'completed_topics'      => $done_topics,
				'pending_topics'        => max( 0, $total_topics - $done_topics ),
				'progress_pct'          => $total_topics > 0 ? (int) round( ( $done_topics / $total_topics ) * 100 ) : 0,
				'last_accessed_topic'   => $last_topic_id,
				'mcq_accuracy'          => $mcq_accuracy,
				'completed_assessments' => $mcq_attempts,
				'linked_quizzes_count'  => count( $linked_quiz_ids ),
			),
		);
	}

	/* =========================================================================
	 * 5. MEMBERSHIP ACCESS CONTROL (REUSING EXISTING IAQ_Access_Control)
	 * ========================================================================= */

	/**
	 * Verify whether a user can open a course or topic using existing membership & device limits.
	 *
	 * @param int         $user_id User ID.
	 * @param object      $course  Course row.
	 * @param object|null $topic   Optional Topic row.
	 * @return array { allowed: bool, reason: string, code: string }
	 */
	public static function check_course_access( $user_id, $course, $topic = null ) {
		$user_id = (int) $user_id;

		if ( ! $course ) {
			return array(
				'allowed' => false,
				'code'    => 'not_found',
				'reason'  => __( 'Course not found.', 'indianagri-quiz-engine' ),
			);
		}

		if ( user_can( $user_id, 'manage_options' ) || user_can( $user_id, 'manage_iaq_quizzes' ) || user_can( $user_id, 'administrator' ) ) {
			return array(
				'allowed' => true,
				'code'    => 'admin',
				'reason'  => __( 'Administrator access.', 'indianagri-quiz-engine' ),
			);
		}

		if ( 'free' === ( $course->access_type ?? 'membership' ) ) {
			return array(
				'allowed' => true,
				'code'    => 'free_course',
				'reason'  => __( 'Free open course.', 'indianagri-quiz-engine' ),
			);
		}

		if ( $topic && ! empty( $topic->is_free_preview ) ) {
			return array(
				'allowed' => true,
				'code'    => 'free_preview',
				'reason'  => __( 'Free preview topic.', 'indianagri-quiz-engine' ),
			);
		}

		if ( $user_id <= 0 ) {
			return array(
				'allowed' => false,
				'code'    => 'login_required',
				'reason'  => __( 'Please sign in with your student account to access this course.', 'indianagri-quiz-engine' ),
			);
		}

		// Reuse existing membership validity (respecting existing expiry rules, 1-device / 2-device limits, and OTP session enforcement).
		$active_subs = class_exists( 'IAQ_Access_Control' ) ? IAQ_Access_Control::get_user_active_subscriptions( $user_id ) : array();
		if ( empty( $active_subs ) ) {
			return array(
				'allowed' => false,
				'code'    => 'membership_required',
				'reason'  => __( 'Active IndianAgriExam Membership is required to unlock full course materials and assessments. Your progress is safely saved.', 'indianagri-quiz-engine' ),
			);
		}

		if ( class_exists( 'IAQ_Access_Control' ) && method_exists( 'IAQ_Access_Control', 'validate_current_web_device_session' ) && ! IAQ_Access_Control::validate_current_web_device_session( $user_id ) ) {
			return array(
				'allowed' => false,
				'code'    => 'device_limit',
				'reason'  => __( 'Session inactive due to your plan device limit. Please sign in again on this device.', 'indianagri-quiz-engine' ),
			);
		}

		return array(
			'allowed' => true,
			'code'    => 'member',
			'reason'  => __( 'Active membership verified.', 'indianagri-quiz-engine' ),
		);
	}

	/* =========================================================================
	 * 6. PROGRESS PERSISTENCE & ANALYTICS
	 * ========================================================================= */

	/**
	 * Record that a student accessed a topic (without marking it completed yet).
	 *
	 * @param int $user_id  Student ID.
	 * @param int $topic_id Topic ID.
	 * @return bool
	 */
	public static function record_topic_access( $user_id, $topic_id ) {
		global $wpdb;
		$user_id  = absint( $user_id );
		$topic_id = absint( $topic_id );
		if ( ! $user_id || ! $topic_id ) {
			return false;
		}

		$topic = self::get_topic( $topic_id );
		if ( ! $topic ) {
			return false;
		}

		$table = IAQ_Database::get_table_name( 'course_progress' );
		$now   = current_time( 'mysql' );
		$row   = $wpdb->get_row(
			$wpdb->prepare( "SELECT id FROM {$table} WHERE user_id = %d AND topic_id = %d LIMIT 1", $user_id, $topic_id )
		);

		if ( $row ) {
			$wpdb->update(
				$table,
				array(
					'notes_read'       => 1,
					'last_accessed_at' => $now,
					'updated_at'       => $now,
				),
				array( 'id' => (int) $row->id ),
				array( '%d', '%s', '%s' ),
				array( '%d' )
			);
			return true;
		}

		$wpdb->insert(
			$table,
			array(
				'user_id'          => $user_id,
				'course_id'        => (int) $topic->course_id,
				'semester_id'      => (int) $topic->semester_id,
				'subject_id'       => (int) $topic->subject_id,
				'unit_id'          => (int) $topic->unit_id,
				'topic_id'         => $topic_id,
				'is_completed'     => 0,
				'notes_read'       => 1,
				'last_accessed_at' => $now,
				'created_at'       => $now,
				'updated_at'       => $now,
			),
			array( '%d', '%d', '%d', '%d', '%d', '%d', '%d', '%d', '%s', '%s', '%s' )
		);

		return true;
	}

	/**
	 * Toggle topic completion for a student.
	 *
	 * @param int  $user_id   Student ID.
	 * @param int  $topic_id  Topic ID.
	 * @param bool $completed Completion state.
	 * @return bool
	 */
	public static function mark_topic_completed( $user_id, $topic_id, $completed = true ) {
		global $wpdb;
		$user_id  = absint( $user_id );
		$topic_id = absint( $topic_id );
		if ( ! $user_id || ! $topic_id ) {
			return false;
		}

		$topic = self::get_topic( $topic_id );
		if ( ! $topic ) {
			return false;
		}

		$table = IAQ_Database::get_table_name( 'course_progress' );
		$now   = current_time( 'mysql' );
		$val   = $completed ? 1 : 0;
		$row   = $wpdb->get_row(
			$wpdb->prepare( "SELECT id FROM {$table} WHERE user_id = %d AND topic_id = %d LIMIT 1", $user_id, $topic_id )
		);

		if ( $row ) {
			$wpdb->update(
				$table,
				array(
					'is_completed'     => $val,
					'notes_read'       => 1,
					'completed_at'     => $completed ? $now : null,
					'last_accessed_at' => $now,
					'updated_at'       => $now,
				),
				array( 'id' => (int) $row->id ),
				array( '%d', '%d', '%s', '%s', '%s' ),
				array( '%d' )
			);
			return true;
		}

		$wpdb->insert(
			$table,
			array(
				'user_id'          => $user_id,
				'course_id'        => (int) $topic->course_id,
				'semester_id'      => (int) $topic->semester_id,
				'subject_id'       => (int) $topic->subject_id,
				'unit_id'          => (int) $topic->unit_id,
				'topic_id'         => $topic_id,
				'is_completed'     => $val,
				'notes_read'       => 1,
				'completed_at'     => $completed ? $now : null,
				'last_accessed_at' => $now,
				'created_at'       => $now,
				'updated_at'       => $now,
			),
			array( '%d', '%d', '%d', '%d', '%d', '%d', '%d', '%d', '%s', '%s', '%s', '%s' )
		);

		return true;
	}

	/**
	 * Admin reporting: Retrieve student progress rows across courses.
	 *
	 * @param int $course_id Optional filter by course ID.
	 * @return array
	 */
	public static function get_admin_course_progress_summary( $course_id = 0 ) {
		global $wpdb;
		$table_prog    = IAQ_Database::get_table_name( 'course_progress' );
		$table_courses = IAQ_Database::get_table_name( 'courses' );
		$table_topics  = IAQ_Database::get_table_name( 'course_topics' );
		$table_users   = $wpdb->users;

		$where  = array( '1=1' );
		$params = array();
		if ( absint( $course_id ) > 0 ) {
			$where[]  = 'p.course_id = %d';
			$params[] = absint( $course_id );
		}
		$where_sql = implode( ' AND ', $where );

		$sql = "SELECT p.user_id, p.course_id, c.title AS course_title,
				u.display_name, u.user_email,
				SUM(CASE WHEN p.is_completed = 1 THEN 1 ELSE 0 END) AS completed_topics,
				MAX(p.last_accessed_at) AS last_activity,
				(SELECT COUNT(*) FROM {$table_topics} t WHERE t.course_id = p.course_id AND t.status = 'published') AS total_topics
			FROM {$table_prog} p
			INNER JOIN {$table_courses} c ON p.course_id = c.id
			LEFT JOIN {$table_users} u ON p.user_id = u.ID
			WHERE {$where_sql}
			GROUP BY p.user_id, p.course_id
			ORDER BY last_activity DESC
			LIMIT 200";

		if ( ! empty( $params ) ) {
			$sql = $wpdb->prepare( $sql, $params );
		}

		$rows = $wpdb->get_results( $sql );
		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * Convert a YouTube watch / share / shorts URL into a safe embed URL.
	 *
	 * @param string $url Raw YouTube URL.
	 * @return string Embed URL or empty string.
	 */
	public static function get_youtube_embed_url( $url ) {
		$url = trim( (string) $url );
		if ( empty( $url ) ) {
			return '';
		}
		if ( preg_match( '/(?:youtube\.com\/(?:watch\?v=|embed\/|shorts\/)|youtu\.be\/)([A-Za-z0-9_-]{11})/', $url, $m ) ) {
			return 'https://www.youtube.com/embed/' . $m[1] . '?rel=0';
		}
		return '';
	}

	/**
	 * Generate frontend courses portal URL.
	 *
	 * @param string $view   'catalog' | 'course' | 'topic'.
	 * @param array  $params Extra query params.
	 * @return string
	 */
	public static function get_url( $view = 'catalog', $params = array() ) {
		global $post;
		$base_url = function_exists( 'get_permalink' ) ? get_permalink() : '/';
		$base_url = remove_query_arg( array( 'iaq_course_view', 'course_id', 'topic_id', 'iaq_quiz_id', 'iaq_action', 'attempt_id' ), $base_url );
		$args     = array();
		if ( ( isset( $_GET['iaq_tab'] ) && 'courses' === $_GET['iaq_tab'] ) || isset( $_GET['iaq_course_view'] ) || isset( $_GET['course_id'] ) || isset( $_GET['topic_id'] ) || ( is_object( $post ) && ! empty( $post->post_content ) && function_exists( 'has_shortcode' ) && has_shortcode( $post->post_content, 'iaq_student_dashboard' ) ) ) {
			$args['iaq_tab'] = 'courses';
		}
		if ( 'catalog' !== $view && ! empty( $view ) ) {
			$args['iaq_course_view'] = sanitize_key( $view );
		}
		foreach ( $params as $k => $v ) {
			$args[ $k ] = sanitize_text_field( $v );
		}
		return add_query_arg( $args, $base_url );
	}

	/**
	 * Read-only listing of Tutor LMS courses with topic & lesson counts and import status.
	 * Never modifies or deletes any Tutor LMS records.
	 *
	 * @return array
	 */
	public static function get_tutor_lms_courses() {
		global $wpdb;
		if ( ! isset( $wpdb->posts ) || empty( $wpdb->posts ) ) {
			return array();
		}

		$posts = $wpdb->get_results(
			"SELECT ID, post_title, post_status, post_modified
			 FROM {$wpdb->posts}
			 WHERE post_type = 'courses'
			   AND post_status IN ('publish','draft','private')
			 ORDER BY post_title ASC, ID DESC"
		);
		if ( empty( $posts ) || ! is_array( $posts ) ) {
			return array();
		}

		$import_map = get_option( 'iaq_tutor_import_map', array() );
		if ( ! is_array( $import_map ) ) {
			$import_map = array();
		}

		$results = array();
		foreach ( $posts as $p ) {
			$cid = (int) $p->ID;
			$topic_ids = $wpdb->get_col(
				$wpdb->prepare(
					"SELECT ID FROM {$wpdb->posts} WHERE post_type = 'topics' AND post_parent = %d AND post_status IN ('publish','draft','private')",
					$cid
				)
			);
			$topic_ids    = is_array( $topic_ids ) ? array_map( 'absint', $topic_ids ) : array();
			$topics_count = count( $topic_ids );
			$lessons_count = 0;

			if ( ! empty( $topic_ids ) ) {
				$ph = implode( ',', array_fill( 0, count( $topic_ids ), '%d' ) );
				$lessons_count = (int) $wpdb->get_var(
					$wpdb->prepare(
						"SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type = 'lesson' AND post_parent IN ({$ph}) AND post_status IN ('publish','draft','private')",
						$topic_ids
					)
				);
			}

			$mapped_id = isset( $import_map[ $cid ] ) ? (int) $import_map[ $cid ] : 0;
			if ( $mapped_id > 0 && ! self::get_course( $mapped_id ) ) {
				$mapped_id = 0;
			}

			$results[] = array(
				'tutor_id'        => $cid,
				'title'           => (string) $p->post_title,
				'status'          => (string) $p->post_status,
				'modified'        => (string) $p->post_modified,
				'topics_count'    => $topics_count,
				'lessons_count'   => $lessons_count,
				'imported_iaq_id' => $mapped_id,
			);
		}

		return $results;
	}

	/**
	 * Safely copy a single Tutor LMS course into IAQ Course Management as a DRAFT.
	 * Maps: Tutor Course -> IAQ Course, Tutor Topic -> IAQ Subject, Tutor Lesson -> IAQ Chapter.
	 * Strictly READ-ONLY on Tutor LMS tables/posts; prevents duplicate imports.
	 *
	 * @param int $tutor_course_id Tutor LMS course post ID.
	 * @return array|WP_Error { iaq_course_id, already_imported, subjects_created, chapters_created }
	 */
	public static function import_course_from_tutor_lms( $tutor_course_id ) {
		global $wpdb;
		$tutor_course_id = absint( $tutor_course_id );
		if ( ! $tutor_course_id ) {
			return new WP_Error( 'invalid_course', __( 'Invalid Tutor LMS course ID.', 'indianagri-quiz-engine' ) );
		}

		$import_map = get_option( 'iaq_tutor_import_map', array() );
		if ( ! is_array( $import_map ) ) {
			$import_map = array();
		}

		if ( isset( $import_map[ $tutor_course_id ] ) && (int) $import_map[ $tutor_course_id ] > 0 ) {
			$existing_id = (int) $import_map[ $tutor_course_id ];
			if ( self::get_course( $existing_id ) ) {
				return array(
					'iaq_course_id'    => $existing_id,
					'already_imported' => true,
					'subjects_created' => 0,
					'chapters_created' => 0,
				);
			}
		}

		$post = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT ID, post_title, post_content, post_excerpt FROM {$wpdb->posts} WHERE ID = %d AND post_type = 'courses'",
				$tutor_course_id
			)
		);
		if ( ! $post ) {
			return new WP_Error( 'not_found', __( 'Tutor LMS course not found.', 'indianagri-quiz-engine' ) );
		}

		$thumb_url = '';
		if ( function_exists( 'get_the_post_thumbnail_url' ) ) {
			$t_url = get_the_post_thumbnail_url( $tutor_course_id, 'large' );
			if ( is_string( $t_url ) ) {
				$thumb_url = $t_url;
			}
		}

		$desc = ! empty( $post->post_content ) ? (string) $post->post_content : (string) $post->post_excerpt;

		// Create IAQ course as DRAFT so admin can review before publishing.
		$iaq_course_id = self::save_course(
			array(
				'title'         => (string) $post->post_title,
				'description'   => $desc,
				'thumbnail_url' => $thumb_url,
				'access_type'   => 'membership',
				'status'        => 'draft',
			)
		);
		if ( is_wp_error( $iaq_course_id ) || ! $iaq_course_id ) {
			return is_wp_error( $iaq_course_id ) ? $iaq_course_id : new WP_Error( 'course_create_failed', __( 'Could not create IAQ course.', 'indianagri-quiz-engine' ) );
		}

		$sem_id = self::save_semester(
			array(
				'course_id'  => (int) $iaq_course_id,
				'title'      => __( 'Main Curriculum', 'indianagri-quiz-engine' ),
				'sort_order' => 1,
			)
		);
		if ( is_wp_error( $sem_id ) || ! $sem_id ) {
			$sem_id = 0;
		}

		// Copy Tutor LMS Topics -> IAQ Subjects.
		$tutor_topics = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT ID, post_title, post_content, menu_order
				 FROM {$wpdb->posts}
				 WHERE post_type = 'topics'
				   AND post_parent = %d
				   AND post_status IN ('publish','draft','private')
				 ORDER BY menu_order ASC, ID ASC",
				$tutor_course_id
			)
		);

		$subjects_created = 0;
		$chapters_created = 0;

		if ( is_array( $tutor_topics ) ) {
			$s_order = 1;
			foreach ( $tutor_topics as $tt ) {
				$iaq_subj_id = self::save_subject(
					array(
						'course_id'   => (int) $iaq_course_id,
						'semester_id' => (int) $sem_id,
						'title'       => ! empty( $tt->post_title ) ? (string) $tt->post_title : sprintf( __( 'Topic %d', 'indianagri-quiz-engine' ), $s_order ),
						'description' => (string) ( $tt->post_content ?? '' ),
						'sort_order'  => $s_order++,
					)
				);
				if ( is_wp_error( $iaq_subj_id ) || ! $iaq_subj_id ) {
					continue;
				}
				++$subjects_created;

				// Copy Tutor LMS Lessons -> IAQ Chapters (preserving full HTML + video URLs).
				$tutor_lessons = $wpdb->get_results(
					$wpdb->prepare(
						"SELECT ID, post_title, post_content, menu_order
						 FROM {$wpdb->posts}
						 WHERE post_type = 'lesson'
						   AND post_parent = %d
						   AND post_status IN ('publish','draft','private')
						 ORDER BY menu_order ASC, ID ASC",
						(int) $tt->ID
					)
				);

				if ( is_array( $tutor_lessons ) ) {
					$l_order = 1;
					foreach ( $tutor_lessons as $tl ) {
						$yt_url  = '';
						$mp4_url = '';
						if ( function_exists( 'get_post_meta' ) ) {
							$video_meta = get_post_meta( (int) $tl->ID, '_video', true );
							if ( is_array( $video_meta ) ) {
								if ( ! empty( $video_meta['source_youtube'] ) ) {
									$yt_url = esc_url_raw( (string) $video_meta['source_youtube'] );
								} elseif ( ! empty( $video_meta['source_external_url'] ) ) {
									$ext = (string) $video_meta['source_external_url'];
									if ( false !== strpos( $ext, 'youtu' ) ) {
										$yt_url = esc_url_raw( $ext );
									} else {
										$mp4_url = esc_url_raw( $ext );
									}
								}
							}
						}

						$new_tid = self::save_topic(
							array(
								'course_id'         => (int) $iaq_course_id,
								'semester_id'       => (int) $sem_id,
								'subject_id'        => (int) $iaq_subj_id,
								'title'             => ! empty( $tl->post_title ) ? (string) $tl->post_title : sprintf( __( 'Chapter %d', 'indianagri-quiz-engine' ), $l_order ),
								'study_notes'       => (string) ( $tl->post_content ?? '' ),
								'youtube_url'       => $yt_url,
								'video_url'         => $mp4_url,
								'estimated_minutes' => 15,
								'sort_order'        => $l_order++,
								'status'            => 'published',
							)
						);
						if ( ! is_wp_error( $new_tid ) && $new_tid > 0 ) {
							++$chapters_created;
						}
					}
				}
			}
		}

		$import_map[ $tutor_course_id ] = (int) $iaq_course_id;
		update_option( 'iaq_tutor_import_map', $import_map, false );

		return array(
			'iaq_course_id'    => (int) $iaq_course_id,
			'already_imported' => false,
			'subjects_created' => $subjects_created,
			'chapters_created' => $chapters_created,
		);
	}

	/**
	 * Read-only listing of Tutor LMS quizzes with question counts and import status.
	 * Never modifies or deletes any Tutor LMS records.
	 *
	 * @return array
	 */
	public static function get_tutor_lms_quizzes() {
		global $wpdb;
		if ( ! isset( $wpdb->posts ) || empty( $wpdb->posts ) ) {
			return array();
		}

		$posts = $wpdb->get_results(
			"SELECT ID, post_title, post_status, post_parent
			 FROM {$wpdb->posts}
			 WHERE post_type = 'tutor_quiz'
			   AND post_status IN ('publish','draft','private')
			 ORDER BY post_title ASC, ID DESC"
		);
		if ( empty( $posts ) || ! is_array( $posts ) ) {
			return array();
		}

		$q_table = $wpdb->prefix . 'tutor_quiz_questions';
		$has_q_table = ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $q_table ) ) === $q_table );

		$import_map = get_option( 'iaq_tutor_quiz_import_map', array() );
		if ( ! is_array( $import_map ) ) {
			$import_map = array();
		}

		$results = array();
		foreach ( $posts as $p ) {
			$qid = (int) $p->ID;
			$q_count = $has_q_table
				? (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$q_table} WHERE quiz_id = %d", $qid ) )
				: 0;

			$parent_title = '';
			if ( ! empty( $p->post_parent ) ) {
				$parent_post = $wpdb->get_row(
					$wpdb->prepare( "SELECT post_title, post_parent, post_type FROM {$wpdb->posts} WHERE ID = %d", (int) $p->post_parent )
				);
				if ( $parent_post ) {
					if ( 'topics' === $parent_post->post_type && ! empty( $parent_post->post_parent ) ) {
						$course_title = (string) $wpdb->get_var(
							$wpdb->prepare( "SELECT post_title FROM {$wpdb->posts} WHERE ID = %d", (int) $parent_post->post_parent )
						);
						$parent_title = $course_title ? $course_title . ' › ' . $parent_post->post_title : (string) $parent_post->post_title;
					} else {
						$parent_title = (string) $parent_post->post_title;
					}
				}
			}

			$mapped_id = isset( $import_map[ $qid ] ) ? (int) $import_map[ $qid ] : 0;
			if ( $mapped_id > 0 && class_exists( 'IAQ_Quiz_Builder' ) && ! IAQ_Quiz_Builder::get_quiz( $mapped_id ) ) {
				$mapped_id = 0;
			}

			$results[] = array(
				'tutor_quiz_id'   => $qid,
				'title'           => (string) $p->post_title,
				'parent_label'    => $parent_title,
				'status'          => (string) $p->post_status,
				'questions_count' => $q_count,
				'imported_iaq_id' => $mapped_id,
			);
		}

		return $results;
	}

	/**
	 * Safely copy a single Tutor LMS quiz into IAQ as a Draft Practice Set, Mock Test, or PYQ.
	 * Strictly READ-ONLY on Tutor LMS tables; prevents duplicate quiz imports.
	 *
	 * @param int    $tutor_quiz_id Tutor LMS quiz post ID.
	 * @param string $target_type   'practice' | 'mock' | 'previous_year'.
	 * @param int    $exam_year     Optional exam year (for PYQ).
	 * @return array|WP_Error { iaq_quiz_id, already_imported, questions_imported }
	 */
	public static function import_quiz_from_tutor_lms( $tutor_quiz_id, $target_type = 'practice', $exam_year = 0 ) {
		global $wpdb;
		$tutor_quiz_id = absint( $tutor_quiz_id );
		$target_type   = in_array( $target_type, array( 'practice', 'mock', 'previous_year' ), true ) ? $target_type : 'practice';
		$exam_year     = absint( $exam_year );

		if ( ! $tutor_quiz_id ) {
			return new WP_Error( 'invalid_quiz', __( 'Invalid Tutor LMS quiz ID.', 'indianagri-quiz-engine' ) );
		}

		$import_map = get_option( 'iaq_tutor_quiz_import_map', array() );
		if ( ! is_array( $import_map ) ) {
			$import_map = array();
		}

		if ( isset( $import_map[ $tutor_quiz_id ] ) && (int) $import_map[ $tutor_quiz_id ] > 0 ) {
			$existing_id = (int) $import_map[ $tutor_quiz_id ];
			if ( class_exists( 'IAQ_Quiz_Builder' ) && IAQ_Quiz_Builder::get_quiz( $existing_id ) ) {
				return array(
					'iaq_quiz_id'        => $existing_id,
					'already_imported'   => true,
					'questions_imported' => 0,
				);
			}
		}

		$quiz_post = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT ID, post_title, post_content FROM {$wpdb->posts} WHERE ID = %d AND post_type = 'tutor_quiz'",
				$tutor_quiz_id
			)
		);
		if ( ! $quiz_post ) {
			return new WP_Error( 'not_found', __( 'Tutor LMS quiz not found.', 'indianagri-quiz-engine' ) );
		}

		$quiz_payload = array(
			'title'             => ! empty( $quiz_post->post_title ) ? (string) $quiz_post->post_title : 'Imported Quiz #' . $tutor_quiz_id,
			'description'       => (string) ( $quiz_post->post_content ?? '' ),
			'quiz_type'         => $target_type,
			'access_type'       => 'free',
			'duration_minutes'  => ( 'practice' === $target_type ) ? 0 : 60,
			'correct_marks'     => 1.0,
			'negative_marks'    => 0.25,
			'show_answers_mode' => ( 'practice' === $target_type ) ? 'immediate' : 'after_submission',
			'status'            => 'draft',
		);
		if ( 'previous_year' === $target_type && $exam_year > 1990 && $exam_year <= 2100 ) {
			$quiz_payload['exam_year'] = $exam_year;
		}

		$iaq_quiz_id = IAQ_Quiz_Builder::save_quiz( $quiz_payload );
		if ( is_wp_error( $iaq_quiz_id ) || ! $iaq_quiz_id ) {
			return is_wp_error( $iaq_quiz_id ) ? $iaq_quiz_id : new WP_Error( 'quiz_create_failed', __( 'Could not create IAQ quiz.', 'indianagri-quiz-engine' ) );
		}

		$q_table = $wpdb->prefix . 'tutor_quiz_questions';
		$a_table = $wpdb->prefix . 'tutor_quiz_question_answers';
		$has_q   = ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $q_table ) ) === $q_table );
		$has_a   = ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $a_table ) ) === $a_table );

		$assigned_qids = array();
		if ( $has_q && $has_a ) {
			$tutor_questions = $wpdb->get_results(
				$wpdb->prepare(
					"SELECT * FROM {$q_table} WHERE quiz_id = %d ORDER BY question_order ASC, question_id ASC",
					$tutor_quiz_id
				)
			);

			if ( is_array( $tutor_questions ) ) {
				$letters = array( 'A', 'B', 'C', 'D' );
				foreach ( $tutor_questions as $tq ) {
					$answers = $wpdb->get_results(
						$wpdb->prepare(
							"SELECT * FROM {$a_table} WHERE belongs_question_id = %d ORDER BY answer_order ASC, answer_id ASC LIMIT 4",
							(int) $tq->question_id
						)
					);
					if ( empty( $answers ) || ! is_array( $answers ) ) {
						continue;
					}

					$opts    = array( 'A' => '', 'B' => '', 'C' => '', 'D' => '' );
					$correct = 'A';
					$i       = 0;
					foreach ( $answers as $ans ) {
						if ( $i >= 4 ) {
							break;
						}
						$letter          = $letters[ $i ];
						$opts[ $letter ] = wp_strip_all_tags( (string) ( $ans->answer_title ?? '' ) );
						if ( ! empty( $ans->is_correct ) ) {
							$correct = $letter;
						}
						++$i;
					}
					if ( '' === trim( $opts['A'] ) || '' === trim( $opts['B'] ) ) {
						continue;
					}

					$stem = wp_strip_all_tags( (string) ( $tq->question_title ?? '' ) );
					if ( ! empty( $tq->question_description ) ) {
						$desc_txt = trim( wp_strip_all_tags( (string) $tq->question_description ) );
						if ( '' !== $desc_txt ) {
							$stem = trim( $stem . "\n" . $desc_txt );
						}
					}
					if ( '' === trim( $stem ) ) {
						continue;
					}

					$new_qid = IAQ_Question_Bank::save_question(
						array(
							'question_text'  => $stem,
							'option_a'       => $opts['A'],
							'option_b'       => $opts['B'],
							'option_c'       => '' !== trim( $opts['C'] ) ? $opts['C'] : '—',
							'option_d'       => '' !== trim( $opts['D'] ) ? $opts['D'] : '—',
							'correct_option' => $correct,
							'explanation'    => wp_kses_post( (string) ( $tq->answer_explanation ?? '' ) ),
							'marks'          => ! empty( $tq->question_mark ) ? (float) $tq->question_mark : 1.0,
							'negative_marks' => 0.25,
							'status'         => 'active',
						)
					);
					if ( ! is_wp_error( $new_qid ) && $new_qid > 0 ) {
						$assigned_qids[] = (int) $new_qid;
					}
				}
			}
		}

		if ( ! empty( $assigned_qids ) ) {
			IAQ_Quiz_Builder::assign_questions_to_quiz( (int) $iaq_quiz_id, $assigned_qids );
		}

		$import_map[ $tutor_quiz_id ] = (int) $iaq_quiz_id;
		update_option( 'iaq_tutor_quiz_import_map', $import_map, false );

		return array(
			'iaq_quiz_id'        => (int) $iaq_quiz_id,
			'already_imported'   => false,
			'questions_imported' => count( $assigned_qids ),
		);
	}
}
