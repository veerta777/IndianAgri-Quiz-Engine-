<?php
/**
 * Test Suite: Course Management & Learning Module.
 * Verifies isolated schema, 5-level curriculum builder, reordering, rich topic content,
 * reuse of existing Question Bank/Quiz Engine/Bulk Import, membership gating, permanent progress,
 * and [iaq_courses] shortcode rendering.
 *
 * @package IndianAgri_Quiz_Engine
 */

require_once __DIR__ . '/bootstrap.php';

class Test_Courses {

	public static function run() {
		echo "\nRunning Course Management & Learning Module Test Suite...\n";

		self::test_course_crud_and_curriculum_hierarchy();
		self::test_drag_drop_reordering_and_topic_media();
		self::test_mcq_and_bulk_import_reuse();
		self::test_membership_gating_and_persistent_progress();
		self::test_frontend_shortcode_rendering();

		echo "Test_Courses: ALL PASS\n";
	}

	private static function test_course_crud_and_curriculum_hierarchy() {
		$course_id = IAQ_Courses::save_course(
			array(
				'title'               => 'B.Sc. (Hons.) Agriculture',
				'code'                => 'BSC-AGRI',
				'category'            => 'Degree Program',
				'duration'            => '8 Semesters',
				'instructor'          => 'Dr. R.K. Sharma',
				'description'         => 'Complete 4-year undergraduate agricultural curriculum.',
				'learning_objectives' => "Master Agronomy Principles\nUnderstand Soil Properties\nCrack Competitive Exams",
				'access_type'         => 'membership',
				'status'              => 'published',
			)
		);
		if ( is_wp_error( $course_id ) || ! $course_id ) {
			throw new Exception( 'Failed to create course.' );
		}

		$sem1 = IAQ_Courses::save_semester( array( 'course_id' => $course_id, 'title' => 'Semester I' ) );
		$sem2 = IAQ_Courses::save_semester( array( 'course_id' => $course_id, 'title' => 'Semester II' ) );
		if ( is_wp_error( $sem1 ) || is_wp_error( $sem2 ) ) {
			throw new Exception( 'Failed to create semesters.' );
		}

		$subj_agro = IAQ_Courses::save_subject( array( 'course_id' => $course_id, 'semester_id' => $sem1, 'title' => 'Fundamentals of Agronomy', 'code' => 'AGRO-101' ) );
		$subj_soil = IAQ_Courses::save_subject( array( 'course_id' => $course_id, 'semester_id' => $sem1, 'title' => 'Soil Science', 'code' => 'SOIL-102' ) );
		if ( is_wp_error( $subj_agro ) || is_wp_error( $subj_soil ) ) {
			throw new Exception( 'Failed to create course subjects.' );
		}

		$unit1 = IAQ_Courses::save_unit( array( 'course_id' => $course_id, 'semester_id' => $sem1, 'subject_id' => $subj_agro, 'title' => 'Unit 1: Introduction to Agronomy' ) );
		$unit2 = IAQ_Courses::save_unit( array( 'course_id' => $course_id, 'semester_id' => $sem1, 'subject_id' => $subj_agro, 'title' => 'Unit 2: Tillage' ) );
		if ( is_wp_error( $unit1 ) || is_wp_error( $unit2 ) ) {
			throw new Exception( 'Failed to create course units.' );
		}

		$t1 = IAQ_Courses::save_topic(
			array(
				'unit_id'           => $unit1,
				'title'             => 'Meaning and Scope',
				'study_notes'       => '<h3>Agronomy Basics</h3><table><tr><th>Crop</th><th>Season</th></tr><tr><td>Rice</td><td>Kharif</td></tr></table>',
				'exam_points'       => 'Father of Agronomy: Pietro de Crescenzi',
				'pdf_url'           => 'https://indianagriexam.com/notes/agronomy-intro.pdf',
				'youtube_url'       => 'https://www.youtube.com/watch?v=dQw4w9WgXcQ',
				'diagram_urls_text' => "https://indianagriexam.com/diagrams/crop-cycle.png | Crop Cycle\n",
				'is_free_preview'   => 1,
				'status'            => 'published',
			)
		);
		$t2 = IAQ_Courses::save_topic(
			array(
				'unit_id'     => $unit1,
				'title'       => 'Classification of Crops',
				'study_notes' => '<p>Kharif, Rabi, and Zaid crop seasons in India.</p>',
				'status'      => 'published',
			)
		);
		$t3 = IAQ_Courses::save_topic(
			array(
				'unit_id'     => $unit2,
				'title'       => 'Types of Tillage',
				'study_notes' => '<p>Primary and secondary tillage implements.</p>',
				'status'      => 'published',
			)
		);

		$tree = IAQ_Courses::get_course_curriculum( $course_id, 0, true );
		if ( 2 !== (int) $tree['stats']['semesters_count'] || 2 !== (int) $tree['stats']['subjects_count'] || 3 !== (int) $tree['stats']['total_topics'] ) {
			throw new Exception( 'Curriculum hierarchy stats mismatch.' );
		}
		if ( 'https://www.youtube.com/embed/dQw4w9WgXcQ?rel=0' !== IAQ_Courses::get_youtube_embed_url( 'https://www.youtube.com/watch?v=dQw4w9WgXcQ' ) ) {
			throw new Exception( 'YouTube embed parser mismatch.' );
		}

		$loaded_t1 = IAQ_Courses::get_topic( $t1 );
		if ( empty( $loaded_t1->diagrams_list ) || 'Crop Cycle' !== $loaded_t1->diagrams_list[0]['caption'] ) {
			throw new Exception( 'Topic scientific diagrams list not parsed properly.' );
		}

		$rich_styles = IAQ_Courses_Admin::allow_rich_course_styles( array() );
		if ( ! in_array( 'color', $rich_styles, true ) || ! in_array( 'background-color', $rich_styles, true ) || ! in_array( 'font-size', $rich_styles, true ) ) {
			throw new Exception( 'Rich WordPress text formatting styles not allowed in safe_style_css.' );
		}

		// Verify direct Course -> Subject -> Lesson flow, duplicate_course, and set_course_status.
		$direct_cid  = IAQ_Courses::save_course( array( 'title' => 'Direct Course Demo', 'status' => 'published', 'access_type' => 'free' ) );
		$direct_subj = IAQ_Courses::save_subject( array( 'course_id' => $direct_cid, 'title' => 'Direct Subject' ) );
		$direct_top  = IAQ_Courses::save_topic( array( 'subject_id' => $direct_subj, 'title' => 'Direct Chapter Lesson', 'study_notes' => 'Lesson text', 'status' => 'published' ) );
		if ( is_wp_error( $direct_subj ) || is_wp_error( $direct_top ) || ! $direct_top ) {
			throw new Exception( 'Direct Course -> Subject -> Lesson creation failed.' );
		}
		$dup_cid = IAQ_Courses::duplicate_course( $direct_cid );
		$dup_tree = $dup_cid ? IAQ_Courses::get_course_curriculum( (int) $dup_cid, 0, false ) : array();
		if ( is_wp_error( $dup_cid ) || ! $dup_cid || 1 !== (int) ( $dup_tree['stats']['total_topics'] ?? 0 ) ) {
			throw new Exception( 'Course duplication failed to clone curriculum.' );
		}
		IAQ_Courses::set_course_status( $dup_cid, 'published' );
		$dup_obj = IAQ_Courses::get_course( $dup_cid );
		if ( ! $dup_obj || 'published' !== $dup_obj->status ) {
			throw new Exception( 'Course status toggle failed.' );
		}
		IAQ_Courses::delete_course( $dup_cid, true );
		IAQ_Courses::delete_course( $direct_cid, true );

		echo "  [PASS] Course CRUD and 5-level + direct Subject->Lesson curriculum hierarchy verified.\n";
	}

	private static function test_drag_drop_reordering_and_topic_media() {
		$courses = IAQ_Courses::get_courses();
		$cid     = (int) $courses[0]->id;
		$tree    = IAQ_Courses::get_course_curriculum( $cid, 0, true );
		$unit1   = $tree['semesters'][0]->subjects[0]->units[0];
		$orig_t1 = (int) $unit1->topics[0]->id;
		$orig_t2 = (int) $unit1->topics[1]->id;

		// Reverse topic order cleanly via reorder_level.
		IAQ_Courses::reorder_level( 'topic', array( $orig_t2, $orig_t1 ) );
		$updated = IAQ_Courses::get_course_curriculum( $cid, 0, true );
		$u1_after = $updated['semesters'][0]->subjects[0]->units[0];
		if ( (int) $u1_after->topics[0]->id !== $orig_t2 || (int) $u1_after->topics[1]->id !== $orig_t1 ) {
			throw new Exception( 'Drag-and-drop topic reorder did not persist.' );
		}

		echo "  [PASS] Drag-and-drop level reordering verified.\n";
	}

	private static function test_mcq_and_bulk_import_reuse() {
		global $wpdb;
		$t_questions = IAQ_Database::get_table_name( 'questions' );
		$courses     = IAQ_Courses::get_courses();
		$cid         = (int) $courses[0]->id;
		$tree        = IAQ_Courses::get_course_curriculum( $cid, 0, true );
		$topic_id    = (int) $tree['semesters'][0]->subjects[0]->units[0]->topics[0]->id;

		// 1. Create a question via Question Bank and assign without duplication.
		$subjects = IAQ_Question_Bank::get_subjects();
		$sid      = ! empty( $subjects ) ? (int) $subjects[0]->id : 1;

		$qb_count_before = count( $wpdb->tables[ $t_questions ] );
		$new_qid = IAQ_Courses::create_and_assign_question_to_topic(
			$topic_id,
			array(
				'subject_id'     => $sid,
				'question_text'  => 'Which implement is used for primary tillage?',
				'option_a'       => 'Mould board plough',
				'option_b'       => 'Seed drill',
				'option_c'       => 'Sprayer',
				'option_d'       => 'Duster',
				'correct_option' => 'A',
				'explanation'    => 'Mould board plough turns the soil and is a primary tillage implement.',
				'marks'          => 1.0,
				'negative_marks' => 0.25,
				'status'         => 'published',
			),
			'practice'
		);
		if ( is_wp_error( $new_qid ) || ! $new_qid ) {
			throw new Exception( 'Failed to create and assign MCQ to course topic.' );
		}

		// Reusing the same Question Bank MCQ on a 2nd topic must NOT duplicate question row.
		$topic2_id = (int) $tree['semesters'][0]->subjects[0]->units[0]->topics[1]->id;
		$qb_after_create = count( $wpdb->tables[ $t_questions ] );
		IAQ_Courses::assign_question_to_topic( $topic2_id, $new_qid, 'practice' );
		$qb_after_reuse = count( $wpdb->tables[ $t_questions ] );
		if ( $qb_after_reuse !== $qb_after_create ) {
			throw new Exception( 'Assigning existing Question Bank MCQ to a second course topic duplicated the question record!' );
		}

		// 2. Bulk import JSON MCQs directly into Topic Quiz using IAQ_Import_Export.
		$sample_json = wp_json_encode(
			array(
				array(
					'question_text'  => 'Zero tillage is most widely adopted in India for which crop after rice?',
					'option_a'       => 'Wheat',
					'option_b'       => 'Sugarcane',
					'option_c'       => 'Cotton',
					'option_d'       => 'Groundnut',
					'correct_option' => 'A',
					'explanation'    => 'Zero-till wheat in rice-wheat cropping system saves time and moisture.',
				),
			)
		);
		$tmp = tempnam( sys_get_temp_dir(), 'iaq_crs_' ) . '.json';
		file_put_contents( $tmp, $sample_json );
		$imp = IAQ_Courses::bulk_import_questions_to_topic( $topic_id, $tmp, 'topic_mcqs.json', 'practice' );
		@unlink( $tmp );

		if ( empty( $imp['success'] ) || 1 !== (int) $imp['imported'] ) {
			throw new Exception( 'Topic bulk MCQ import failed.' );
		}

		$attached = IAQ_Courses::get_topic_quizzes( $topic_id );
		if ( empty( $attached ) || (int) $attached[0]->total_questions < 2 ) {
			throw new Exception( 'Topic quiz expected >= 2 attached MCQs after creation + bulk import.' );
		}

		echo "  [PASS] Question Bank reuse, MCQ creation, and Bulk Import inside Course Topics verified.\n";
	}

	private static function test_membership_gating_and_persistent_progress() {
		global $wpdb;
		$courses = IAQ_Courses::get_courses();
		$course  = $courses[0];
		$tree    = IAQ_Courses::get_course_curriculum( (int) $course->id, 0, true );
		$topics  = $tree['semesters'][0]->subjects[0]->units[0]->topics;

		$free_preview_topic = null;
		$paid_topic         = null;
		foreach ( $topics as $tp ) {
			if ( ! empty( $tp->is_free_preview ) ) $free_preview_topic = $tp;
			else $paid_topic = $tp;
		}
		if ( ! $free_preview_topic || ! $paid_topic ) {
			throw new Exception( 'Expected both a free preview topic and membership-gated topic.' );
		}

		$student_id = 8801;

		// Guest & unsubscribed student: free preview allowed, paid topic denied.
		$guest_free = IAQ_Courses::check_course_access( 0, $course, $free_preview_topic );
		$guest_paid = IAQ_Courses::check_course_access( 0, $course, $paid_topic );
		if ( empty( $guest_free['allowed'] ) || ! empty( $guest_paid['allowed'] ) ) {
			throw new Exception( 'Free preview vs guest access gating failed.' );
		}

		$unsub_paid = IAQ_Courses::check_course_access( $student_id, $course, $paid_topic );
		if ( ! empty( $unsub_paid['allowed'] ) || 'membership_required' !== $unsub_paid['code'] ) {
			throw new Exception( 'Expected membership_required denial for unsubscribed student.' );
		}

		// Grant existing IAQ subscription -> access allowed!
		$plan   = IAQ_Access_Control::get_plan_by_code( 'monthly-all-access' );
		$sub_id = IAQ_Access_Control::grant_subscription( $student_id, (int) $plan->id, null, 'Course Test Subscription' );

		$member_paid = IAQ_Courses::check_course_access( $student_id, $course, $paid_topic );
		if ( empty( $member_paid['allowed'] ) ) {
			throw new Exception( 'Subscribed student should unlock membership-required course topics.' );
		}

		// Student completes topic 1 & accesses topic 2.
		IAQ_Courses::mark_topic_completed( $student_id, (int) $free_preview_topic->id, true );
		IAQ_Courses::record_topic_access( $student_id, (int) $paid_topic->id );

		$prog_tree = IAQ_Courses::get_course_curriculum( (int) $course->id, $student_id, true );
		if ( 1 !== (int) $prog_tree['stats']['completed_topics'] || (int) $prog_tree['stats']['last_accessed_topic'] !== (int) $paid_topic->id ) {
			throw new Exception( 'Student course progress or last accessed topic mismatch.' );
		}

		// Simulate membership expiry: access blocked, YET progress remains completely preserved!
		$t_subs = IAQ_Database::get_table_name( 'user_subscriptions' );
		if ( isset( $wpdb->tables[ $t_subs ][ $sub_id ] ) ) {
			$wpdb->tables[ $t_subs ][ $sub_id ]->expiry_date = date( 'Y-m-d H:i:s', strtotime( '-2 days' ) );
		}
		$expired_check = IAQ_Courses::check_course_access( $student_id, $course, $paid_topic );
		if ( ! empty( $expired_check['allowed'] ) ) {
			throw new Exception( 'Expired membership must deny access to protected course topics.' );
		}
		$prog_while_expired = IAQ_Courses::get_course_curriculum( (int) $course->id, $student_id, true );
		if ( 1 !== (int) $prog_while_expired['stats']['completed_topics'] ) {
			throw new Exception( 'Course progress must remain preserved when membership expires.' );
		}

		// Renew membership -> access restored with full prior progress!
		IAQ_Access_Control::grant_subscription( $student_id, (int) $plan->id, null, 'Course Test Renewal' );
		$renewed_check = IAQ_Courses::check_course_access( $student_id, $course, $paid_topic );
		if ( empty( $renewed_check['allowed'] ) ) {
			throw new Exception( 'Renewed membership must restore access to course topics.' );
		}

		echo "  [PASS] Existing membership/expiry integration and persistent course progress verified.\n";
	}

	private static function test_frontend_shortcode_rendering() {
		$courses = IAQ_Courses::get_courses();
		$cid     = (int) $courses[0]->id;
		$tree    = IAQ_Courses::get_course_curriculum( $cid, 0, true );
		$topics  = $tree['semesters'][0]->subjects[0]->units[0]->topics;
		$tid     = (int) $topics[0]->id;
		foreach ( $topics as $tp ) {
			if ( ! empty( $tp->is_free_preview ) ) {
				$tid = (int) $tp->id;
				break;
			}
		}

		$catalog_html = IAQ_Courses_Frontend::render_courses_shortcode( array() );
		if ( false === strpos( $catalog_html, 'B.Sc. (Hons.) Agriculture' ) ) {
			throw new Exception( 'Courses catalog shortcode missing published course.' );
		}

		$course_html = IAQ_Courses_Frontend::render_courses_shortcode( array( 'view' => 'course', 'course_id' => $cid ) );
		if ( false === strpos( $course_html, 'Semester I' ) || false === strpos( $course_html, 'Fundamentals of Agronomy' ) || false === strpos( $course_html, 'iaq-crs-ov-grid' ) || false === strpos( $course_html, 'iaq-crs-overview-search' ) ) {
			throw new Exception( 'Course overview shortcode missing Semester / Subject curriculum or live search.' );
		}

		$_GET['iaq_course_view'] = 'topic';
		$_GET['course_id']       = $cid;
		$_GET['topic_id']        = $tid;
		$topic_html              = IAQ_Courses_Frontend::render_courses_shortcode( array() );
		unset( $_GET['iaq_course_view'], $_GET['course_id'], $_GET['topic_id'] );

		if ( false === strpos( $topic_html, 'Important Examination Points' ) || false === strpos( $topic_html, 'iaq-crs-player-shell' ) || false === strpos( $topic_html, 'iaq-crs-reader-layout' ) || false === strpos( $topic_html, 'iaq-crs-font-btn' ) ) {
			throw new Exception( 'Topic study reader shortcode failed to render study content.' );
		}
		if ( false !== strpos( $topic_html, '<aside' ) || false !== strpos( $topic_html, '<main' ) ) {
			throw new Exception( 'Course player should use theme-proof div layout wrappers instead of aside/main.' );
		}

		echo "  [PASS] Frontend [iaq_courses] catalog, curriculum, and topic reader verified.\n";
	}
}
