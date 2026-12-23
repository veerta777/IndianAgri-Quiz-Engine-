<?php
/**
 * Test Suite: Practice Sets Module Redesign.
 * Verifies Practice by Book, Practice by Subjects, Practice by Exams,
 * dynamic contextual numbering starting at 1, zero quiz duplication,
 * and administrator management without code changes.
 *
 * @package IndianAgri_Quiz_Engine
 */

class Test_Practice_Sets {

	public static function run() {
		echo "\nRunning Practice Sets Redesign Test Suite...\n";

		self::test_books_crud_and_validation();
		self::test_book_quizzes_assignment_and_dynamic_numbering();
		self::test_practice_by_subjects_hierarchy();
		self::test_practice_by_exams_hierarchy();
		self::test_zero_quiz_duplication_across_categories();
		self::test_archival_and_unpublished_filtering();
		self::test_access_control_gating();
		self::test_frontend_shortcode_rendering();
		self::test_exam_subject_practice_set_creation_and_import();
		self::test_subject_practice_sets_management_and_bulk_upload();
		self::test_unified_practice_pathways();
		self::test_exam_subject_main_titles_hierarchy();
		self::test_book_and_subject_main_titles_hierarchy();
		self::test_auto_series_folder_grouping();

		echo "Test_Practice_Sets: ALL PASS\n";
	}

	/**
	 * 1. Administrator can add, edit, and archive multiple books without code changes.
	 */
	private static function test_books_crud_and_validation() {
		// Validation: empty title fails
		$invalid = IAQ_Practice_Sets::save_book( array( 'title' => '' ) );
		if ( ! is_wp_error( $invalid ) ) {
			throw new Exception( 'Failed: Expected WP_Error when creating book with empty title.' );
		}

		// Create Book 1: Nem Raj Sundha
		$book1_id = IAQ_Practice_Sets::save_book(
			array(
				'title'           => 'A Competitive Book of Agriculture',
				'author'          => 'Nem Raj Sundha',
				'description'     => 'Comprehensive handbook covering general agriculture.',
				'cover_image_url' => 'https://example.com/sundha.jpg',
				'access_type'     => 'free',
				'display_order'   => 1,
				'status'          => 'published',
			)
		);

		if ( is_wp_error( $book1_id ) || ! $book1_id ) {
			throw new Exception( 'Failed to create Book 1.' );
		}

		// Create Book 2: Arun Katyayan
		$book2_id = IAQ_Practice_Sets::save_book(
			array(
				'title'           => 'Fundamental of Agriculture Vol 1 & 2',
				'author'          => 'Arun Katyayan',
				'description'     => 'Core concepts of Agronomy, Soil Science, and Plant Breeding.',
				'cover_image_url' => 'https://example.com/katyayan.jpg',
				'access_type'     => 'paid',
				'display_order'   => 2,
				'status'          => 'published',
			)
		);

		if ( is_wp_error( $book2_id ) || ! $book2_id ) {
			throw new Exception( 'Failed to create Book 2.' );
		}

		// Retrieve and verify
		$retrieved = IAQ_Practice_Sets::get_book( $book1_id );
		if ( ! $retrieved || 'Nem Raj Sundha' !== $retrieved->author ) {
			throw new Exception( 'Retrieved book author does not match created attributes.' );
		}

		// Edit book
		$update_res = IAQ_Practice_Sets::save_book(
			array(
				'id'              => $book1_id,
				'title'           => 'A Competitive Book of Agriculture (Updated Edition)',
				'author'          => 'Nem Raj Sundha',
				'status'          => 'published',
				'display_order'   => 1,
			)
		);
		$updated_book = IAQ_Practice_Sets::get_book( $book1_id );
		if ( 'A Competitive Book of Agriculture (Updated Edition)' !== $updated_book->title ) {
			throw new Exception( 'Book title update was not persisted.' );
		}

		echo "  [PASS] Administrator can add, edit, and configure multiple books without code changes.\n";
	}

	/**
	 * 2. Assign practice sets to a book and verify dynamic numbering starting at 1.
	 */
	private static function test_book_quizzes_assignment_and_dynamic_numbering() {
		$book = IAQ_Practice_Sets::get_books( array( 'limit' => 1 ) );
		if ( empty( $book ) ) {
			throw new Exception( 'No book available for quiz assignment test.' );
		}
		$book_id = $book[0]->id;

		// Create 3 practice set quizzes
		$q1_id = IAQ_Quiz_Builder::save_quiz(
			array(
				'title'            => 'Soil Texture & Structure Practice Set',
				'quiz_type'        => 'practice',
				'duration_minutes' => 30,
				'correct_marks'    => 1.0,
				'negative_marks'   => 0.25,
				'status'           => 'published',
				'display_order'    => 10,
			)
		);
		$q2_id = IAQ_Quiz_Builder::save_quiz(
			array(
				'title'            => 'Soil Fertility & Nutrients Practice Set',
				'quiz_type'        => 'practice',
				'duration_minutes' => 30,
				'correct_marks'    => 1.0,
				'negative_marks'   => 0.25,
				'status'           => 'published',
				'display_order'    => 20,
			)
		);
		$q3_id = IAQ_Quiz_Builder::save_quiz(
			array(
				'title'            => 'Soil Chemistry & pH Practice Set',
				'quiz_type'        => 'practice',
				'duration_minutes' => 30,
				'correct_marks'    => 1.0,
				'negative_marks'   => 0.25,
				'status'           => 'published',
				'display_order'    => 30,
			)
		);

		// Assign to book with custom sequence: Q3 first, Q1 second, Q2 third
		IAQ_Practice_Sets::assign_quiz_to_book( $book_id, $q3_id, 1 );
		IAQ_Practice_Sets::assign_quiz_to_book( $book_id, $q1_id, 2 );
		IAQ_Practice_Sets::assign_quiz_to_book( $book_id, $q2_id, 3 );

		$book_quizzes = IAQ_Practice_Sets::get_book_quizzes( $book_id, 'published' );
		if ( count( $book_quizzes ) < 3 ) {
			throw new Exception( 'Book quizzes count mismatch. Expected at least 3 assigned sets.' );
		}

		// Verify dynamic numbering restarts at 1 based on book sort order
		if ( 1 !== (int) $book_quizzes[0]->practice_set_number || (int) $book_quizzes[0]->id !== $q3_id ) {
			throw new Exception( 'Expected Set 1 to be Q3 based on sort order.' );
		}
		if ( 2 !== (int) $book_quizzes[1]->practice_set_number || (int) $book_quizzes[1]->id !== $q1_id ) {
			throw new Exception( 'Expected Set 2 to be Q1 based on sort order.' );
		}
		if ( 3 !== (int) $book_quizzes[2]->practice_set_number || (int) $book_quizzes[2]->id !== $q2_id ) {
			throw new Exception( 'Expected Set 3 to be Q2 based on sort order.' );
		}

		// Reorder book quizzes: change order so Q1 is first, then Q2, then Q3
		IAQ_Practice_Sets::reorder_book_quizzes( $book_id, array( $q1_id, $q2_id, $q3_id ) );
		$reordered = IAQ_Practice_Sets::get_book_quizzes( $book_id, 'published' );

		if ( (int) $reordered[0]->id !== $q1_id || 1 !== (int) $reordered[0]->practice_set_number ) {
			throw new Exception( 'Reordering failed: Q1 should now be Set 1.' );
		}
		if ( (int) $reordered[1]->id !== $q2_id || 2 !== (int) $reordered[1]->practice_set_number ) {
			throw new Exception( 'Reordering failed: Q2 should now be Set 2.' );
		}

		echo "  [PASS] Book practice sets assignment, dynamic numbering restarting at 1, and admin reordering verified.\n";
	}

	/**
	 * 3. Practice by Subjects: Subject catalog and sequential dynamic numbering.
	 */
	private static function test_practice_by_subjects_hierarchy() {
		$subjects = IAQ_Practice_Sets::get_subjects_catalog();
		if ( empty( $subjects ) ) {
			throw new Exception( 'Expected agricultural subjects catalog to return records.' );
		}

		// Pick first subject (e.g., Agronomy)
		$target_subj = $subjects[0];
		$subj_quizzes = IAQ_Practice_Sets::get_subject_quizzes( $target_subj->id, 'published' );

		// If no practice sets yet, create 2 for this subject
		if ( empty( $subj_quizzes ) ) {
			IAQ_Quiz_Builder::save_quiz(
				array(
					'title'         => 'Agronomy Tillage & Sowing Drill',
					'quiz_type'     => 'practice',
					'subject_id'    => $target_subj->id,
					'status'        => 'published',
					'display_order' => 1,
				)
			);
			IAQ_Quiz_Builder::save_quiz(
				array(
					'title'         => 'Agronomy Irrigation Methods Drill',
					'quiz_type'     => 'practice',
					'subject_id'    => $target_subj->id,
					'status'        => 'published',
					'display_order' => 2,
				)
			);
			$subj_quizzes = IAQ_Practice_Sets::get_subject_quizzes( $target_subj->id, 'published' );
		}

		// Verify practice set numbering starts at 1
		$expected_num = 1;
		foreach ( $subj_quizzes as $sq ) {
			if ( (int) $sq->practice_set_number !== $expected_num ) {
				throw new Exception( sprintf( 'Subject quiz numbering mismatch. Expected Set %d, got %d.', $expected_num, $sq->practice_set_number ) );
			}
			$expected_num++;
		}

		// Verify min_practice_sets = 2 filter excludes subjects with < 2 practice sets while retaining qualifying ones
		if ( count( $subjects ) >= 2 ) {
			$sparse_subj = $subjects[1];
			IAQ_Quiz_Builder::save_quiz(
				array(
					'title'         => 'Sparse Single Practice Set Only',
					'quiz_type'     => 'practice',
					'subject_id'    => $sparse_subj->id,
					'status'        => 'published',
					'display_order' => 1,
				)
			);

			$filtered_subjects = IAQ_Practice_Sets::get_subjects_catalog( array( 'min_practice_sets' => 2 ) );
			$filtered_ids      = array_map( function( $s ) { return (int) $s->id; }, $filtered_subjects );
			if ( ! in_array( (int) $target_subj->id, $filtered_ids, true ) ) {
				throw new Exception( 'Subject with >= 2 practice sets was wrongly excluded by min_practice_sets filter.' );
			}
			if ( in_array( (int) $sparse_subj->id, $filtered_ids, true ) ) {
				throw new Exception( 'Subject with only 1 practice set must be excluded from Subject-wise Practice Sets.' );
			}
		}

		echo "  [PASS] Practice by Subjects catalog (>= 2 sets filter) and sequential numbering starting at Set 1 verified.\n";
	}

	/**
	 * 4. Practice by Exams: Exam -> Configured Subjects -> Practice Sets hierarchy.
	 */
	private static function test_practice_by_exams_hierarchy() {
		$exams = IAQ_Practice_Sets::get_exams_catalog();
		if ( empty( $exams ) ) {
			throw new Exception( 'Expected examinations catalog to return active examinations.' );
		}

		$exam = $exams[0];
		$all_subjects = IAQ_Question_Bank::get_subjects();
		if ( count( $all_subjects ) < 2 ) {
			IAQ_Question_Bank::save_subject(
				array(
					'name'        => 'Soil Science',
					'slug'        => 'soil-science',
					'description' => 'Soil physical and chemical properties and plant nutrition.',
				)
			);
			$all_subjects = IAQ_Question_Bank::get_subjects();
		}

		$subj_a = $all_subjects[0];
		$subj_b = $all_subjects[1];

		// Assign only Subject A to this exam
		IAQ_Practice_Sets::assign_subject_to_exam( $exam->id, $subj_a->id, 1 );

		$assigned_subjects = IAQ_Practice_Sets::get_exam_subjects( $exam->id );
		$assigned_ids      = array_map( function( $s ) { return (int) $s->id; }, $assigned_subjects );

		if ( ! in_array( (int) $subj_a->id, $assigned_ids, true ) ) {
			throw new Exception( 'Subject A was not found in exam assigned subjects.' );
		}

		// Attach 2 quizzes to this Exam-Subject combination
		$q_a1 = IAQ_Quiz_Builder::save_quiz(
			array(
				'title'         => $exam->code . ' ' . $subj_a->name . ' Mock Practice 1',
				'quiz_type'     => 'practice',
				'subject_id'    => $subj_a->id,
				'exam_category' => $exam->name,
				'status'        => 'published',
			)
		);
		$q_a2 = IAQ_Quiz_Builder::save_quiz(
			array(
				'title'         => $exam->code . ' ' . $subj_a->name . ' Mock Practice 2',
				'quiz_type'     => 'practice',
				'subject_id'    => $subj_a->id,
				'exam_category' => $exam->name,
				'status'        => 'published',
			)
		);

		IAQ_Practice_Sets::assign_quiz_to_exam_subject( $exam->id, $subj_a->id, $q_a1, 1 );
		IAQ_Practice_Sets::assign_quiz_to_exam_subject( $exam->id, $subj_a->id, $q_a2, 2 );

		$exam_subj_quizzes = IAQ_Practice_Sets::get_exam_subject_quizzes( $exam->id, $subj_a->id, 'published' );
		if ( count( $exam_subj_quizzes ) < 2 ) {
			throw new Exception( 'Exam-Subject practice sets count mismatch.' );
		}

		// Verify numbering restarts at Set 1 for this examination-subject combo
		if ( 1 !== (int) $exam_subj_quizzes[0]->practice_set_number ) {
			throw new Exception( 'Exam-Subject first quiz must be numbered Set 1.' );
		}
		if ( 2 !== (int) $exam_subj_quizzes[1]->practice_set_number ) {
			throw new Exception( 'Exam-Subject second quiz must be numbered Set 2.' );
		}

		echo "  [PASS] Practice by Exams (Exam → Assigned Subjects → Practice Sets) hierarchy verified.\n";
	}

	/**
	 * 5. Zero Quiz Duplication: Same underlying quiz ID reused across Book, Subject, and Exam.
	 */
	private static function test_zero_quiz_duplication_across_categories() {
		global $wpdb;
		$t_quizzes = IAQ_Database::get_table_name( 'quizzes' );

		// Create a single canonical quiz
		$canonical_quiz_id = IAQ_Quiz_Builder::save_quiz(
			array(
				'title'            => 'Universal Agronomy Weed Science Set',
				'quiz_type'        => 'practice',
				'duration_minutes' => 45,
				'correct_marks'    => 2.0,
				'negative_marks'   => 0.5,
				'status'           => 'published',
			)
		);

		// Record total quiz count in database
		$count_before = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$t_quizzes}" );

		// 1. Assign to Book
		$books = IAQ_Practice_Sets::get_books( array( 'limit' => 1 ) );
		IAQ_Practice_Sets::assign_quiz_to_book( $books[0]->id, $canonical_quiz_id, 1 );

		// 2. Assign to Exam-Subject
		$exams = IAQ_Practice_Sets::get_exams_catalog();
		$subjects = IAQ_Question_Bank::get_subjects();
		IAQ_Practice_Sets::assign_quiz_to_exam_subject( $exams[0]->id, $subjects[0]->id, $canonical_quiz_id, 1 );

		// Record total quiz count after assignments
		$count_after = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$t_quizzes}" );

		// Verification: ZERO new quizzes created in table_quizzes
		if ( $count_after !== $count_before ) {
			throw new Exception( 'Duplication detected! Assigning a quiz to multiple categories should NEVER create new quiz records.' );
		}

		// Verify that get_book_quizzes returns the exact same quiz ID
		$b_quizzes = IAQ_Practice_Sets::get_book_quizzes( $books[0]->id, 'published' );
		$found_in_book = false;
		foreach ( $b_quizzes as $bq ) {
			if ( (int) $bq->id === $canonical_quiz_id ) {
				$found_in_book = true;
				break;
			}
		}
		if ( ! $found_in_book ) {
			throw new Exception( 'Canonical quiz ID not found in book quizzes listing.' );
		}

		// Verify that get_exam_subject_quizzes returns the exact same quiz ID
		$es_quizzes = IAQ_Practice_Sets::get_exam_subject_quizzes( $exams[0]->id, $subjects[0]->id, 'published' );
		$found_in_exam = false;
		foreach ( $es_quizzes as $eq ) {
			if ( (int) $eq->id === $canonical_quiz_id ) {
				$found_in_exam = true;
				break;
			}
		}
		if ( ! $found_in_exam ) {
			throw new Exception( 'Canonical quiz ID not found in exam-subject quizzes listing.' );
		}

		echo "  [PASS] Zero Quiz Duplication verified across Book, Subject, and Exam categories.\n";
	}

	/**
	 * 6. Archival and unpublished filtering: Draft/Archived content hidden from students.
	 */
	private static function test_archival_and_unpublished_filtering() {
		// Create a draft book
		$draft_book_id = IAQ_Practice_Sets::save_book(
			array(
				'title'  => 'Draft Unpublished Book',
				'status' => 'draft',
			)
		);

		// Published query should not contain draft book
		$published_books = IAQ_Practice_Sets::get_books( array( 'status' => 'published' ) );
		foreach ( $published_books as $pb ) {
			if ( (int) $pb->id === $draft_book_id ) {
				throw new Exception( 'Draft book unexpectedly appeared in published books query.' );
			}
		}

		// Soft archive book
		IAQ_Practice_Sets::delete_book( $draft_book_id, false );
		$archived_book = IAQ_Practice_Sets::get_book( $draft_book_id );
		if ( 'archived' !== $archived_book->status ) {
			throw new Exception( 'Soft delete did not set book status to archived.' );
		}

		echo "  [PASS] Draft and archived content safely excluded from student-facing queries.\n";
	}

	/**
	 * 7. Access Control gating for practice sets.
	 */
	private static function test_access_control_gating() {
		// Free quiz should be accessible to guest (user_id = 0)
		$free_q_id = IAQ_Quiz_Builder::save_quiz(
			array(
				'title'       => 'Open Free Practice Set',
				'access_type' => 'free',
				'status'      => 'published',
			)
		);
		if ( ! IAQ_Access_Control::can_attempt_quiz( 0, $free_q_id ) ) {
			throw new Exception( 'Free quiz should be accessible to all students.' );
		}

		// Paid quiz should be blocked for unsubscribed user
		$paid_q_id = IAQ_Quiz_Builder::save_quiz(
			array(
				'title'       => 'Premium VIP Practice Set',
				'quiz_type'   => 'practice',
				'access_type' => 'paid',
				'status'      => 'published',
			)
		);
		if ( IAQ_Access_Control::can_attempt_quiz( 9999, $paid_q_id ) ) {
			throw new Exception( 'Paid quiz was not blocked for unsubscribed student.' );
		}

		// Ensure start_or_resume_attempt rejects unsubscribed student
		$attempt_res = IAQ_Quiz_Attempt::start_or_resume_attempt( $paid_q_id, 9999 );
		if ( ! is_wp_error( $attempt_res ) || 'access_denied' !== $attempt_res->get_error_code() ) {
			throw new Exception( 'Expected access_denied WP_Error for unsubscribed student attempting practice set.' );
		}

		// Verify practice set list queries enrich is_locked and can_attempt flags correctly
		$test_book_id = IAQ_Practice_Sets::save_book(
			array(
				'title'       => 'Test Subscription Book',
				'status'      => 'published',
				'access_type' => 'paid',
			)
		);
		IAQ_Practice_Sets::assign_quiz_to_book( $test_book_id, $paid_q_id, 1 );

		// For unsubscribed student (ID 9999), is_locked must be true
		$unsub_sets = IAQ_Practice_Sets::get_book_practice_sets( $test_book_id, 9999 );
		if ( empty( $unsub_sets ) ) {
			throw new Exception( 'Failed to retrieve book practice sets for unsubscribed student.' );
		}
		if ( ! $unsub_sets[0]->is_locked || $unsub_sets[0]->can_attempt ) {
			throw new Exception( 'Practice set row should have is_locked=true and can_attempt=false for unsubscribed student.' );
		}

		// Grant All-Access subscription to student 9999
		$all_access_plan = IAQ_Access_Control::get_plan_by_code( 'monthly-all-access' );
		if ( $all_access_plan ) {
			IAQ_Access_Control::grant_subscription( 9999, $all_access_plan->id, null, 'Practice Set Test Grant' );

			// Now is_locked must be false and can_attempt must be true
			$sub_sets = IAQ_Practice_Sets::get_book_practice_sets( $test_book_id, 9999 );
			if ( $sub_sets[0]->is_locked || ! $sub_sets[0]->can_attempt ) {
				throw new Exception( 'Practice set row should be unlocked for active All-Access subscriber.' );
			}
			if ( ! IAQ_Access_Control::can_attempt_quiz( 9999, $paid_q_id ) ) {
				throw new Exception( 'Subscribed student should be allowed to attempt practice set.' );
			}
		}

		echo "  [PASS] Server-side access control paywall gating verified across practice sets.\n";
	}

	/**
	 * 8. Shortcode rendering: [iaq_practice_sets] renders landing and subviews.
	 */
	private static function test_frontend_shortcode_rendering() {
		$frontend = new IAQ_Frontend();

		// 1. Landing View
		$landing_html = $frontend->render_practice_sets_shortcode( array() );
		if ( false === strpos( $landing_html, 'iaq-practice-module-wrap' ) ) {
			throw new Exception( 'Practice Sets container missing from shortcode output.' );
		}
		if ( false === strpos( $landing_html, 'Practice by Book' ) || false === strpos( $landing_html, 'Practice by Subjects' ) || false === strpos( $landing_html, 'Practice by Exams' ) ) {
			throw new Exception( 'All 3 required categories must appear on landing page.' );
		}

		// 2. Books Catalog View
		$books_html = $frontend->render_practice_sets_shortcode( array( 'view' => 'books' ) );
		if ( false === strpos( $books_html, 'iaq-ps-books-grid' ) && false === strpos( $books_html, 'iaq-ps-empty-state' ) ) {
			throw new Exception( 'Books catalog grid missing from books view.' );
		}

		// 2b. View "book" without book_id must always fall back to books catalog (never auto-open a single book)
		$book_fallback_html = $frontend->render_practice_sets_shortcode( array( 'view' => 'book' ) );
		if ( false === strpos( $book_fallback_html, 'iaq-ps-books-grid' ) && false === strpos( $book_fallback_html, 'iaq-ps-empty-state' ) ) {
			throw new Exception( 'View without book_id must fall back to available books catalog.' );
		}

		// 3. Subjects Catalog View
		$subjects_html = $frontend->render_practice_sets_shortcode( array( 'view' => 'subjects' ) );
		if ( false === strpos( $subjects_html, 'iaq-ps-subjects-grid' ) && false === strpos( $subjects_html, 'iaq-ps-empty-state' ) ) {
			throw new Exception( 'Subjects catalog grid missing from subjects view.' );
		}
		if ( false === strpos( $subjects_html, 'iaq-ps-subjects-hero' ) || false === strpos( $subjects_html, 'Practice by Subject' ) ) {
			throw new Exception( 'Subjects catalog hero banner missing Practice by Subject header.' );
		}

		// 4. Exams Catalog View
		$exams_html = $frontend->render_practice_sets_shortcode( array( 'view' => 'exams' ) );
		if ( false === strpos( $exams_html, 'iaq-ps-exams-grid' ) && false === strpos( $exams_html, 'iaq-ps-empty-state' ) ) {
			throw new Exception( 'Exams catalog grid missing from exams view.' );
		}

		// 5. Delegation from [iaq_quiz_list type="practice"]
		$delegated_html = $frontend->render_quiz_list_shortcode( array( 'type' => 'practice' ) );
		if ( false === strpos( $delegated_html, 'iaq-practice-module-wrap' ) ) {
			throw new Exception( '[iaq_quiz_list type="practice"] did not delegate to practice sets module.' );
		}

		echo "  [PASS] Shortcode [iaq_practice_sets] rendering, views, and legacy delegation verified.\n";
	}

	/**
	 * 9. Exam-Subject Practice Set 1-Click creation and Bulk Import verified.
	 */
	private static function test_exam_subject_practice_set_creation_and_import() {
		$exams    = IAQ_Examinations::get_examinations();
		$subjects = IAQ_Question_Bank::get_subjects();
		$exam_id  = $exams[0]->id;
		$subj_id  = $subjects[0]->id;

		// Create quiz directly configured for Exam-Subject
		$set_title = 'ICAR Bulk Import Test Set';
		$quiz_id   = IAQ_Quiz_Builder::save_quiz(
			array(
				'title'            => $set_title,
				'quiz_type'        => 'practice',
				'exam_category'    => $exams[0]->name,
				'subject_id'       => $subj_id,
				'duration_minutes' => 25,
				'correct_marks'    => 2.0,
				'negative_marks'   => 0.5,
				'status'           => 'published',
				'access_type'      => 'free',
				'display_order'    => 5,
			)
		);

		if ( ! $quiz_id || is_wp_error( $quiz_id ) ) {
			throw new Exception( 'Failed to create exam-subject practice set.' );
		}

		// Assign to exam-subject
		IAQ_Practice_Sets::assign_quiz_to_exam_subject( $exam_id, $subj_id, $quiz_id, 5 );

		// Verify retrieval
		$assigned = IAQ_Practice_Sets::get_exam_subject_quizzes( $exam_id, $subj_id );
		$found    = false;
		foreach ( $assigned as $a ) {
			if ( (int) $a->id === (int) $quiz_id ) {
				$found = true;
				break;
			}
		}
		if ( ! $found ) {
			throw new Exception( 'Newly assigned exam-subject practice set not found in assigned quizzes query.' );
		}

		// Bulk import sample JSON question into this quiz
		$sample_json = json_encode(
			array(
				array(
					'question_text' => 'What is the optimal sowing depth for wheat crop?',
					'option_a'      => '2-3 cm',
					'option_b'      => '4-5 cm',
					'option_c'      => '8-10 cm',
					'option_d'      => '12-15 cm',
					'correct_option'=> 'B',
					'explanation'   => 'Optimal depth for semi-dwarf wheat varieties is 4-5 cm depending on coleoptile length.',
					'marks'         => 2.0,
					'negative_marks'=> 0.5,
				),
			)
		);

		$tmp_file = tempnam( sys_get_temp_dir(), 'iaq_test_esq_' ) . '.json';
		file_put_contents( $tmp_file, $sample_json );

		$res = IAQ_Import_Export::import_from_file( $tmp_file, $quiz_id, null, 'wheat_test.json' );
		@unlink( $tmp_file );

		if ( empty( $res['success'] ) || 1 !== (int) $res['imported'] ) {
			throw new Exception( 'Failed to bulk import question into exam-subject practice set: ' . ( isset( $res['message'] ) ? $res['message'] : '' ) );
		}

		// Verify quiz total questions updated
		$updated_quiz = IAQ_Quiz_Builder::get_quiz( $quiz_id );
		if ( 1 !== (int) $updated_quiz->total_questions ) {
			throw new Exception( 'Quiz total_questions was not incremented to 1 after bulk import.' );
		}

		echo "  [PASS] Exam-Subject Practice Set 1-Click creation and Bulk Import verified.\n";
	}

	/**
	 * 10. Verify Subject Practice Set listing, title display, and bulk import.
	 */
	private static function test_subject_practice_sets_management_and_bulk_upload() {
		// 1. Create a dedicated test subject
		$subject_id = IAQ_Question_Bank::save_subject(
			array(
				'name'        => 'Agricultural Meteorology',
				'slug'        => 'agri-meteorology',
				'description' => 'Atmospheric and weather science applied to agriculture.',
			)
		);

		if ( ! $subject_id || is_wp_error( $subject_id ) ) {
			throw new Exception( 'Failed to create test subject for practice sets.' );
		}

		// 2. Create Practice Set 1 for this subject
		$quiz_id_1 = IAQ_Quiz_Builder::save_quiz(
			array(
				'title'            => 'Agri-Meteorology Practice Set 1',
				'quiz_type'        => 'practice',
				'subject_id'       => $subject_id,
				'topic_id'         => 0,
				'duration_minutes' => 25,
				'correct_marks'    => 1.0,
				'negative_marks'   => 0.25,
				'status'           => 'published',
				'access_type'      => 'paid',
				'display_order'    => 1,
			)
		);

		if ( ! $quiz_id_1 || is_wp_error( $quiz_id_1 ) ) {
			throw new Exception( 'Failed to create Practice Set 1 for subject.' );
		}

		// 3. Create Practice Set 2 for this subject
		$quiz_id_2 = IAQ_Quiz_Builder::save_quiz(
			array(
				'title'            => 'Agri-Meteorology Practice Set 2',
				'quiz_type'        => 'practice',
				'subject_id'       => $subject_id,
				'topic_id'         => 0,
				'duration_minutes' => 30,
				'correct_marks'    => 2.0,
				'negative_marks'   => 0.5,
				'status'           => 'published',
				'access_type'      => 'free',
				'display_order'    => 2,
			)
		);

		if ( ! $quiz_id_2 || is_wp_error( $quiz_id_2 ) ) {
			throw new Exception( 'Failed to create Practice Set 2 for subject.' );
		}

		// 4. Retrieve practice sets for this subject
		$sets = IAQ_Practice_Sets::get_subject_quizzes( $subject_id, '' );
		if ( count( $sets ) !== 2 ) {
			throw new Exception( 'Expected 2 practice sets for subject, got ' . count( $sets ) );
		}

		if ( 'Agri-Meteorology Practice Set 1' !== $sets[0]->title || 'Agri-Meteorology Practice Set 2' !== $sets[1]->title ) {
			throw new Exception( 'Practice set names do not match expected titles.' );
		}

		// 5. Bulk upload questions into Practice Set 1
		$bulk_json = json_encode(
			array(
				array(
					'question_text' => 'Which instrument measures photosynthetically active radiation (PAR)?',
					'option_a'      => 'Quantum Sensor',
					'option_b'      => 'Pyranometer',
					'option_c'      => 'Anemometer',
					'option_d'      => 'Hygrometer',
					'correct_option'=> 'A',
					'explanation'   => 'Quantum sensors measure PAR in micromoles per square meter per second.',
					'marks'         => 1.0,
					'negative_marks'=> 0.25,
				),
				array(
					'question_text' => 'What is the standard height of an anemometer in an agromet observatory?',
					'option_a'      => '1 meter',
					'option_b'      => '2 meters',
					'option_c'      => '5 meters',
					'option_d'      => '10 meters',
					'correct_option'=> 'B',
					'explanation'   => 'Agrometeorological standard height for anemometers is 2 meters above ground level.',
					'marks'         => 1.0,
					'negative_marks'=> 0.25,
				),
			)
		);

		$tmp_file = tempnam( sys_get_temp_dir(), 'iaq_test_subj_ps_' ) . '.json';
		file_put_contents( $tmp_file, $bulk_json );

		$import_res = IAQ_Import_Export::import_from_file( $tmp_file, $quiz_id_1, null, 'meteorology_mcqs.json' );
		@unlink( $tmp_file );

		if ( empty( $import_res['success'] ) || 2 !== (int) $import_res['imported'] ) {
			throw new Exception( 'Failed to bulk import questions into subject practice set.' );
		}

		// Verify practice set question count
		$updated_q1 = IAQ_Quiz_Builder::get_quiz( $quiz_id_1 );
		if ( 2 !== (int) $updated_q1->total_questions ) {
			throw new Exception( 'Practice Set 1 total_questions was not incremented to 2 after bulk import.' );
		}

		// 6. Verify get_subjects() returns updated practice_sets_count
		$subjects = IAQ_Question_Bank::get_subjects();
		$found_subject = null;
		foreach ( $subjects as $s ) {
			if ( (int) $s->id === (int) $subject_id ) {
				$found_subject = $s;
				break;
			}
		}

		if ( ! $found_subject || (int) $found_subject->practice_sets_count < 2 ) {
			throw new Exception( 'Subject practice_sets_count was not correctly populated in get_subjects().' );
		}

		echo "  [PASS] Subject Practice Sets listing, title display, and Bulk Import verified.\n";
	}

	/**
	 * 11. Unified Practice by Book & Practice by Subjects.
	 * Verifies that all relevant book practice sets are accessible through Practice by Subjects,
	 * displaying book origin metadata, zero duplication, and synchronized attempt status.
	 */
	private static function test_unified_practice_pathways() {
		$test_subject_id = IAQ_Question_Bank::save_subject( array( 'name' => 'Unified Pathway Agronomy' ) );
		$test_book_id    = IAQ_Practice_Sets::save_book(
			array(
				'title'      => 'Principles of Agronomy Handbook',
				'subject_id' => $test_subject_id,
				'status'     => 'published',
			)
		);

		// 1. Create an Independent Subject Practice Set
		$q_subject_id = IAQ_Quiz_Builder::save_quiz(
			array(
				'title'          => 'Independent Subject Drill - Weed Management',
				'quiz_type'      => 'practice',
				'practice_scope' => 'subject',
				'subject_id'     => $test_subject_id,
				'status'         => 'published',
				'display_order'  => 101,
			)
		);

		// 2. Create a Book Practice Set mapped to the same subject
		$q_book_id = IAQ_Quiz_Builder::save_quiz(
			array(
				'title'          => 'Book Practice Set - Chapter 1 Agronomy Basics',
				'quiz_type'      => 'practice',
				'practice_scope' => 'book',
				'book_id'        => $test_book_id,
				'subject_id'     => $test_subject_id,
				'status'         => 'published',
				'display_order'  => 102,
			)
		);

		// Verification 1: Subject list must contain BOTH independent subject set AND book practice set
		$subject_quizzes = IAQ_Practice_Sets::get_subject_quizzes( $test_subject_id, 'published' );
		$subject_quiz_ids = array_map( function( $q ) { return (int) $q->id; }, $subject_quizzes );

		if ( ! in_array( $q_subject_id, $subject_quiz_ids, true ) ) {
			throw new Exception( 'Independent subject practice set missing from get_subject_quizzes.' );
		}
		if ( ! in_array( $q_book_id, $subject_quiz_ids, true ) ) {
			throw new Exception( 'Failed: Book practice set must be accessible via get_subject_quizzes under its subject.' );
		}

		// Verification 2: Book origin metadata must be present on the book set within subject quizzes
		$found_book_quiz = null;
		foreach ( $subject_quizzes as $sq ) {
			if ( (int) $sq->id === (int) $q_book_id ) {
				$found_book_quiz = $sq;
				break;
			}
		}
		if ( ! $found_book_quiz || empty( $found_book_quiz->book_title ) || (int) $found_book_quiz->book_id !== (int) $test_book_id ) {
			throw new Exception( 'Book practice set did not retain book origin metadata when retrieved via subject pathway.' );
		}

		// Verification 3: Book quizzes must still contain q_book_id
		$book_quizzes = IAQ_Practice_Sets::get_book_quizzes( $test_book_id, 'published' );
		$book_quiz_ids = array_map( function( $q ) { return (int) $q->id; }, $book_quizzes );

		if ( ! in_array( $q_book_id, $book_quiz_ids, true ) ) {
			throw new Exception( 'Book practice set missing from get_book_quizzes.' );
		}

		// Verification 4: Book filter inside subject quizzes
		$filtered_by_book = IAQ_Practice_Sets::get_subject_quizzes( $test_subject_id, 'published', 0, array( 'book_id' => $test_book_id ) );
		$filtered_ids = array_map( function( $q ) { return (int) $q->id; }, $filtered_by_book );
		if ( ! in_array( $q_book_id, $filtered_ids, true ) || in_array( $q_subject_id, $filtered_ids, true ) ) {
			throw new Exception( 'Filtering subject quizzes by book_id failed.' );
		}

		// Verification 5: Filter by independent subject sets
		$independent_only = IAQ_Practice_Sets::get_subject_quizzes( $test_subject_id, 'published', 0, array( 'book_id' => 'independent' ) );
		$ind_ids = array_map( function( $q ) { return (int) $q->id; }, $independent_only );
		if ( ! in_array( $q_subject_id, $ind_ids, true ) || in_array( $q_book_id, $ind_ids, true ) ) {
			throw new Exception( 'Filtering subject quizzes by independent failed.' );
		}

		echo "  [PASS] Unified Practice by Book & Practice by Subjects verified: dual pathways to the same underlying question bank with zero duplication.\n";
	}

	/**
	 * 12. Examination -> Subject -> Main Title -> Multiple Practice Sets -> Questions hierarchy verified.
	 */
	private static function test_exam_subject_main_titles_hierarchy() {
		$exams    = IAQ_Examinations::get_examinations();
		$subjects = IAQ_Question_Bank::get_subjects();
		$exam_id  = (int) $exams[0]->id;
		$subj_id  = (int) $subjects[0]->id;

		// 1. Create unlimited Main Titles under this exam + subject
		$title_1_id = IAQ_Practice_Sets::save_exam_subject_main_title(
			array(
				'exam_id'       => $exam_id,
				'subject_id'    => $subj_id,
				'title'         => '1. Principles of Agronomy',
				'display_order' => 1,
			)
		);
		$title_2_id = IAQ_Practice_Sets::save_exam_subject_main_title(
			array(
				'exam_id'       => $exam_id,
				'subject_id'    => $subj_id,
				'title'         => '2. Crop Ecology and Geography',
				'display_order' => 2,
			)
		);

		if ( ! $title_1_id || is_wp_error( $title_1_id ) || ! $title_2_id || is_wp_error( $title_2_id ) ) {
			throw new Exception( 'Failed to create Main Titles under examination and subject.' );
		}

		// 2. Attach multiple practice sets under Title 1
		$q1 = IAQ_Quiz_Builder::save_quiz(
			array(
				'title'         => 'Agronomy Principles Set 1',
				'quiz_type'     => 'practice',
				'subject_id'    => $subj_id,
				'exam_category' => $exams[0]->name,
				'status'        => 'published',
			)
		);
		$q2 = IAQ_Quiz_Builder::save_quiz(
			array(
				'title'         => 'Agronomy Principles Set 2',
				'quiz_type'     => 'practice',
				'subject_id'    => $subj_id,
				'exam_category' => $exams[0]->name,
				'status'        => 'published',
			)
		);

		IAQ_Practice_Sets::assign_quiz_to_exam_subject( $exam_id, $subj_id, $q1, 1, $title_1_id );
		IAQ_Practice_Sets::assign_quiz_to_exam_subject( $exam_id, $subj_id, $q2, 2, $title_1_id );

		// 3. Attach multiple practice sets under Title 2
		$q3 = IAQ_Quiz_Builder::save_quiz(
			array(
				'title'         => 'Crop Ecology Set 1',
				'quiz_type'     => 'practice',
				'subject_id'    => $subj_id,
				'exam_category' => $exams[0]->name,
				'status'        => 'published',
			)
		);
		$q4 = IAQ_Quiz_Builder::save_quiz(
			array(
				'title'         => 'Crop Ecology Set 2',
				'quiz_type'     => 'practice',
				'subject_id'    => $subj_id,
				'exam_category' => $exams[0]->name,
				'status'        => 'published',
			)
		);
		$q5 = IAQ_Quiz_Builder::save_quiz(
			array(
				'title'         => 'Crop Ecology Set 3',
				'quiz_type'     => 'practice',
				'subject_id'    => $subj_id,
				'exam_category' => $exams[0]->name,
				'status'        => 'published',
			)
		);

		IAQ_Practice_Sets::assign_quiz_to_exam_subject( $exam_id, $subj_id, $q3, 1, $title_2_id );
		IAQ_Practice_Sets::assign_quiz_to_exam_subject( $exam_id, $subj_id, $q4, 2, $title_2_id );
		IAQ_Practice_Sets::assign_quiz_to_exam_subject( $exam_id, $subj_id, $q5, 3, $title_2_id );

		// 4. Verify get_exam_subject_main_titles counts
		$titles = IAQ_Practice_Sets::get_exam_subject_main_titles( $exam_id, $subj_id );
		if ( count( $titles ) < 2 ) {
			throw new Exception( 'Expected at least 2 main titles returned.' );
		}

		$t1 = null;
		$t2 = null;
		foreach ( $titles as $t ) {
			if ( (int) $t->id === (int) $title_1_id ) $t1 = $t;
			if ( (int) $t->id === (int) $title_2_id ) $t2 = $t;
		}

		if ( ! $t1 || 2 !== (int) $t1->practice_set_count ) {
			throw new Exception( 'Title 1 practice set count expected 2, got: ' . ( $t1 ? $t1->practice_set_count : 'null' ) );
		}
		if ( ! $t2 || 3 !== (int) $t2->practice_set_count ) {
			throw new Exception( 'Title 2 practice set count expected 3, got: ' . ( $t2 ? $t2->practice_set_count : 'null' ) );
		}

		// 5. Verify get_exam_subject_grouped_hierarchy
		$grouped = IAQ_Practice_Sets::get_exam_subject_grouped_hierarchy( $exam_id, $subj_id );
		$grp_t1 = null;
		$grp_t2 = null;
		foreach ( $grouped as $g ) {
			if ( (int) $g['id'] === (int) $title_1_id ) $grp_t1 = $g;
			if ( (int) $g['id'] === (int) $title_2_id ) $grp_t2 = $g;
		}

		if ( ! $grp_t1 || count( $grp_t1['practice_sets'] ) !== 2 ) {
			throw new Exception( 'Grouped hierarchy Title 1 sets count mismatch.' );
		}
		if ( ! $grp_t2 || count( $grp_t2['practice_sets'] ) !== 3 ) {
			throw new Exception( 'Grouped hierarchy Title 2 sets count mismatch.' );
		}

		// Verify practice_set_number restarts at 1 for each Main Title
		if ( 1 !== (int) $grp_t1['practice_sets'][0]->practice_set_number || 2 !== (int) $grp_t1['practice_sets'][1]->practice_set_number ) {
			throw new Exception( 'Practice set numbering within Title 1 must start at Set 1.' );
		}
		if ( 1 !== (int) $grp_t2['practice_sets'][0]->practice_set_number || 3 !== (int) $grp_t2['practice_sets'][2]->practice_set_number ) {
			throw new Exception( 'Practice set numbering within Title 2 must start at Set 1.' );
		}

		// 6. Verify Frontend Shortcode Rendering of Main Titles Hierarchy
		$frontend = new IAQ_Frontend();
		$html = $frontend->render_practice_sets_shortcode(
			array(
				'view'       => 'exam_subject',
				'exam_id'    => $exam_id,
				'subject_id' => $subj_id,
			)
		);

		if ( false === strpos( $html, '1. Principles of Agronomy' ) || false === strpos( $html, '2. Crop Ecology and Geography' ) ) {
			throw new Exception( 'Frontend failed to render Main Titles headers in Practice by Exams view.' );
		}
		if ( false === strpos( $html, 'iaq-ps-main-title-section' ) ) {
			throw new Exception( 'Frontend failed to render Main Titles sections.' );
		}

		// 7. Verify Main Title deletion safety (unlinks quizzes without deleting them)
		$del_ok = IAQ_Practice_Sets::delete_exam_subject_main_title( $title_1_id );
		if ( ! $del_ok ) {
			throw new Exception( 'Failed to delete Main Title.' );
		}

		$post_del_titles = IAQ_Practice_Sets::get_exam_subject_main_titles( $exam_id, $subj_id );
		$found_deleted = false;
		foreach ( $post_del_titles as $pdt ) {
			if ( (int) $pdt->id === (int) $title_1_id ) $found_deleted = true;
		}
		if ( $found_deleted ) {
			throw new Exception( 'Deleted Main Title still returned in get_exam_subject_main_titles.' );
		}

		// Quizzes q1 and q2 must still exist
		$q1_check = IAQ_Quiz_Builder::get_quiz( $q1 );
		if ( ! $q1_check ) {
			throw new Exception( 'Quiz q1 was erroneously deleted upon Main Title removal.' );
		}

		// 8. Verify Renaming Main Title preserves all assigned quizzes under it
		$renamed_title = '2. Advanced Crop Ecology & Climate Studies';
		$rename_res = IAQ_Practice_Sets::save_exam_subject_main_title(
			array(
				'id'         => $title_2_id,
				'exam_id'    => $exam_id,
				'subject_id' => $subj_id,
				'title'      => $renamed_title,
			)
		);
		if ( (int) $rename_res !== (int) $title_2_id ) {
			throw new Exception( 'Failed to rename Main Title ID: ' . $title_2_id );
		}

		$fetched_t2 = IAQ_Practice_Sets::get_exam_subject_main_title( $title_2_id );
		if ( ! $fetched_t2 || $fetched_t2->title !== $renamed_title ) {
			throw new Exception( 'Renamed Main Title title mismatch.' );
		}

		// Verify practice sets q3, q4, q5 are still assigned to the renamed title
		$t2_quizzes = IAQ_Practice_Sets::get_exam_subject_quizzes( $exam_id, $subj_id, 'published', 0, $title_2_id );
		if ( count( $t2_quizzes ) !== 3 ) {
			throw new Exception( 'Renaming Main Title must retain all 3 assigned practice sets.' );
		}

		// 9. Verify Moving / Reassigning Practice Set to another Main Title
		$title_3_id = IAQ_Practice_Sets::save_exam_subject_main_title(
			array(
				'exam_id'    => $exam_id,
				'subject_id' => $subj_id,
				'title'      => '3. Agricultural Meteorology',
			)
		);

		// Move q3 from Title 2 to Title 3
		$move_ok = IAQ_Practice_Sets::assign_quiz_to_exam_subject( $exam_id, $subj_id, $q3, 1, $title_3_id );
		if ( ! $move_ok ) {
			throw new Exception( 'Failed to move practice set q3 to Title 3.' );
		}

		// Verify Title 2 now has 2 practice sets and Title 3 has 1 practice set
		$t2_quizzes_after = IAQ_Practice_Sets::get_exam_subject_quizzes( $exam_id, $subj_id, 'published', 0, $title_2_id );
		$t3_quizzes_after = IAQ_Practice_Sets::get_exam_subject_quizzes( $exam_id, $subj_id, 'published', 0, $title_3_id );

		if ( count( $t2_quizzes_after ) !== 2 ) {
			throw new Exception( 'Title 2 count expected 2 after moving set, got: ' . count( $t2_quizzes_after ) );
		}
		if ( count( $t3_quizzes_after ) !== 1 || (int) $t3_quizzes_after[0]->id !== (int) $q3 ) {
			throw new Exception( 'Title 3 count expected 1 containing q3.' );
		}

		echo "  [PASS] Examination → Subject → Main Title → Multiple Practice Sets → Questions hierarchy verified.\n";
	}

	/**
	 * 13. Book & Subject Main Titles collapsible accordion hierarchy verified identically to Exam-Subject view.
	 */
	private static function test_book_and_subject_main_titles_hierarchy() {
		// 1. Practice by Book -> Main Titles -> Practice Sets
		$book_id = IAQ_Practice_Sets::save_book(
			array(
				'title'  => 'Book Hierarchy Test Volume',
				'author' => 'Test Author',
				'status' => 'published',
			)
		);
		$bt1 = IAQ_Practice_Sets::save_book_main_title(
			array(
				'book_id'       => $book_id,
				'title'         => 'Book Unit I: Basics',
				'display_order' => 1,
			)
		);
		$bt2 = IAQ_Practice_Sets::save_book_main_title(
			array(
				'book_id'       => $book_id,
				'title'         => 'Book Unit II: Advanced',
				'display_order' => 2,
			)
		);
		if ( ! $bt1 || is_wp_error( $bt1 ) || ! $bt2 || is_wp_error( $bt2 ) ) {
			throw new Exception( 'Failed to create Book Main Titles.' );
		}

		$bq1 = IAQ_Quiz_Builder::save_quiz( array( 'title' => 'Book Unit 1 Set 1', 'quiz_type' => 'practice', 'status' => 'published' ) );
		$bq2 = IAQ_Quiz_Builder::save_quiz( array( 'title' => 'Book Unit 1 Set 2', 'quiz_type' => 'practice', 'status' => 'published' ) );
		$bq3 = IAQ_Quiz_Builder::save_quiz( array( 'title' => 'Book Unit 2 Set 1', 'quiz_type' => 'practice', 'status' => 'published' ) );

		IAQ_Practice_Sets::assign_quiz_to_book( $book_id, $bq1, 1, $bt1 );
		IAQ_Practice_Sets::assign_quiz_to_book( $book_id, $bq2, 2, $bt1 );
		IAQ_Practice_Sets::assign_quiz_to_book( $book_id, $bq3, 1, $bt2 );

		$book_hierarchy = IAQ_Practice_Sets::get_book_grouped_hierarchy( $book_id, 'published', 0 );
		if ( count( $book_hierarchy ) < 2 || count( $book_hierarchy[0]['practice_sets'] ) !== 2 || count( $book_hierarchy[1]['practice_sets'] ) !== 1 ) {
			throw new Exception( 'Book grouped hierarchy structure mismatch.' );
		}
		if ( 1 !== (int) $book_hierarchy[1]['practice_sets'][0]->practice_set_number ) {
			throw new Exception( 'Practice set numbering within Book Unit 2 must restart at 1.' );
		}

		$frontend  = new IAQ_Frontend();
		$book_html = $frontend->render_practice_sets_shortcode(
			array(
				'view'         => 'book',
				'book_id'      => $book_id,
				'in_dashboard' => 1,
			)
		);
		if ( false === strpos( $book_html, 'Book Unit I: Basics' ) || false === strpos( $book_html, 'Book Unit II: Advanced' ) || false === strpos( $book_html, 'iaq-ps-main-title-section' ) ) {
			throw new Exception( 'Frontend Book view must render collapsible Main Title folders matching Exam-Subject format.' );
		}
		foreach ( array( 'iaq-ps-topbar', 'Back to Dashboard', 'iaq-ps-book-hero-card', 'iaq-ps-book-stats-strip', 'iaq-ps-progress-bar-card', 'Your Progress', 'iaq-ps-controls-row', 'All Sets', 'Not Started', 'In Progress', 'Completed', 'iaq-ps-chapter-card' ) as $ui_token ) {
			if ( false === strpos( $book_html, $ui_token ) ) {
				throw new Exception( 'Redesigned Book Practice Sets UI missing expected element: ' . $ui_token );
			}
		}

		// 2. Practice by Subject -> Main Titles -> Practice Sets
		$subjects = IAQ_Question_Bank::get_subjects();
		$subj_id  = (int) $subjects[1]->id;

		$st1 = IAQ_Practice_Sets::save_subject_main_title(
			array(
				'subject_id'    => $subj_id,
				'title'         => 'Subject Unit I: Fundamentals',
				'display_order' => 1,
			)
		);
		$st2 = IAQ_Practice_Sets::save_subject_main_title(
			array(
				'subject_id'    => $subj_id,
				'title'         => 'Subject Unit II: Applied',
				'display_order' => 2,
			)
		);
		if ( ! $st1 || is_wp_error( $st1 ) || ! $st2 || is_wp_error( $st2 ) ) {
			throw new Exception( 'Failed to create Subject Main Titles.' );
		}

		$sq1 = IAQ_Quiz_Builder::save_quiz( array( 'title' => 'Subject Unit 1 Set 1', 'quiz_type' => 'practice', 'subject_id' => $subj_id, 'status' => 'published', 'subject_main_title_id' => $st1 ) );
		$sq2 = IAQ_Quiz_Builder::save_quiz( array( 'title' => 'Subject Unit 2 Set 1', 'quiz_type' => 'practice', 'subject_id' => $subj_id, 'status' => 'published', 'subject_main_title_id' => $st2 ) );

		$subj_hierarchy = IAQ_Practice_Sets::get_subject_grouped_hierarchy( $subj_id, 'published', 0 );
		$found_st1 = false;
		$found_st2 = false;
		foreach ( $subj_hierarchy as $sg ) {
			if ( (int) $sg['id'] === (int) $st1 && count( $sg['practice_sets'] ) === 1 ) $found_st1 = true;
			if ( (int) $sg['id'] === (int) $st2 && count( $sg['practice_sets'] ) === 1 ) $found_st2 = true;
		}
		if ( ! $found_st1 || ! $found_st2 ) {
			throw new Exception( 'Subject grouped hierarchy mismatch.' );
		}

		$subj_html = $frontend->render_practice_sets_shortcode(
			array(
				'view'       => 'subject',
				'subject_id' => $subj_id,
			)
		);
		if ( false === strpos( $subj_html, 'Subject Unit I: Fundamentals' ) || false === strpos( $subj_html, 'Subject Unit II: Applied' ) || false === strpos( $subj_html, 'iaq-ps-main-title-section' ) ) {
			throw new Exception( 'Frontend Subject view must render collapsible Main Title folders matching Exam-Subject format.' );
		}

		// Clean delete safety checks
		IAQ_Practice_Sets::delete_book_main_title( $bt1 );
		IAQ_Practice_Sets::delete_subject_main_title( $st1 );
		if ( ! IAQ_Quiz_Builder::get_quiz( $bq1 ) || ! IAQ_Quiz_Builder::get_quiz( $sq1 ) ) {
			throw new Exception( 'Deleting Book or Subject Main Title must preserve underlying quizzes.' );
		}

		echo "  [PASS] Practice by Books & Practice by Subjects Main Titles collapsible folder format verified.\n";
	}

	/**
	 * 14. Auto-grouping similar numbered sets (e.g. "Agricultural Entomology Practice set 1..3" & "SR Kantawa Entomology set 1..3") into separate folders.
	 */
	private static function test_auto_series_folder_grouping() {
		// Stem extraction edge cases
		if ( 'Agricultural Entomology' !== IAQ_Practice_Sets::extract_series_folder_title( 'Agricultural Entomology Practice set 1' ) ) {
			throw new Exception( 'Failed to extract Agricultural Entomology stem.' );
		}
		if ( 'SR Kantawa Entomology' !== IAQ_Practice_Sets::extract_series_folder_title( 'SR Kantawa Entomology set 2' ) ) {
			throw new Exception( 'Failed to extract SR Kantawa Entomology stem.' );
		}
		if ( 'Book Unit 1' !== IAQ_Practice_Sets::extract_series_folder_title( 'Book Unit 1 Set 2' ) ) {
			throw new Exception( 'Single-pass stem extraction must preserve Book Unit 1.' );
		}
		if ( 'Vitamin B12' !== IAQ_Practice_Sets::extract_series_folder_title( 'Vitamin B12' ) ) {
			throw new Exception( 'Alphanumeric code Vitamin B12 must not be stripped.' );
		}

		// Create a dedicated test subject with two numbered series + 1 singleton (all without manual main_title_id)
		$subj_id = IAQ_Question_Bank::save_subject(
			array(
				'name'        => 'Series Folder Grouping Entomology Test',
				'description' => 'Verifies automatic folder creation per series.',
				'status'      => 'active',
			)
		);
		if ( ! $subj_id || is_wp_error( $subj_id ) ) {
			throw new Exception( 'Failed to create test subject for series grouping.' );
		}

		// Insert out of natural order (10 before 2) to confirm natural numeric sorting within each folder
		$titles = array(
			'Agricultural Entomology Practice set 1',
			'Agricultural Entomology Practice set 10',
			'Agricultural Entomology Practice set 2',
			'SR Kantawa Entomology set 1',
			'SR Kantawa Entomology set 2',
			'SR Kantawa Entomology set 3',
			'Insect Ecology Quick Drill',
		);
		foreach ( $titles as $t ) {
			IAQ_Quiz_Builder::save_quiz(
				array(
					'title'      => $t,
					'quiz_type'  => 'practice',
					'subject_id' => $subj_id,
					'status'     => 'published',
				)
			);
		}

		$hierarchy = IAQ_Practice_Sets::get_subject_grouped_hierarchy( $subj_id, 'published', 0 );
		$by_title  = array();
		foreach ( $hierarchy as $grp ) {
			$by_title[ $grp['title'] ] = $grp['practice_sets'];
		}

		if ( ! isset( $by_title['Agricultural Entomology'] ) || 3 !== count( $by_title['Agricultural Entomology'] ) ) {
			throw new Exception( 'Expected dedicated folder "Agricultural Entomology" with 3 sets.' );
		}
		if ( 'Agricultural Entomology Practice set 2' !== $by_title['Agricultural Entomology'][1]->title ) {
			throw new Exception( 'Expected natural numeric order (set 1, set 2, set 10) inside auto folder.' );
		}
		if ( ! isset( $by_title['SR Kantawa Entomology'] ) || 3 !== count( $by_title['SR Kantawa Entomology'] ) ) {
			throw new Exception( 'Expected dedicated folder "SR Kantawa Entomology" with 3 sets.' );
		}
		if ( 1 !== (int) $by_title['SR Kantawa Entomology'][0]->practice_set_number || 3 !== (int) $by_title['SR Kantawa Entomology'][2]->practice_set_number ) {
			throw new Exception( 'Sequential numbering inside SR Kantawa Entomology folder must run 1..3.' );
		}
		if ( ! isset( $by_title['General Practice Sets'] ) || 1 !== count( $by_title['General Practice Sets'] ) ) {
			throw new Exception( 'Singleton set should be placed into General Practice Sets.' );
		}

		$frontend  = new IAQ_Frontend();
		$subj_html = $frontend->render_practice_sets_shortcode(
			array(
				'view'       => 'subject',
				'subject_id' => $subj_id,
			)
		);
		if ( false === strpos( $subj_html, 'Agricultural Entomology' ) || false === strpos( $subj_html, 'SR Kantawa Entomology' ) ) {
			throw new Exception( 'Frontend Subject view must render auto-grouped folder headers.' );
		}

		echo "  [PASS] Auto-grouping similar numbered sets into separate collapsible folders verified.\n";
	}
}

