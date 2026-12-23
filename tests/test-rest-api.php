<?php
/**
 * Test Suite: WordPress REST API Controller (iaq/v1)
 *
 * Verifies all mobile REST endpoints, Bearer token authentication,
 * dashboard summary, examination catalogue, practice sets (books, subjects, exams),
 * mock test hierarchy, CBT attempt lifecycle (start, immediate feedback, anti-tamper lock),
 * mock test answer key concealment, results review, bookmarks, notebook, custom practice,
 * study streaks, leaderboard, and subscription checkout.
 *
 * @package IndianAgri_Quiz_Engine
 */

require_once __DIR__ . '/bootstrap.php';

class Test_Rest_Api {

	public static function run() {
		echo "Running REST API (iaq/v1) Test Suite...\n";

		// Initialize REST API routes.
		IAQ_Rest_Api::register_routes();

		self::test_route_registration();
		self::test_auth_login_and_token_generation();
		self::test_google_oauth_flow();
		self::test_token_authentication_middleware();
		self::test_single_device_subscription_enforcement();
		self::test_dashboard_summary_endpoint();
		self::test_examinations_endpoint();
		self::test_practice_sets_endpoints();
		self::test_mock_tests_endpoints();
		self::test_quiz_cbt_lifecycle_and_immediate_feedback();
		self::test_mock_test_key_concealment_on_rest();
		self::test_learning_features_endpoints();
		self::test_subscriptions_endpoints();
		self::test_app_version_endpoint();
		self::test_live_catalog_parity_and_no_cache();
		self::test_courses_endpoints();

		echo "Test_Rest_Api: ALL PASS\n\n";
	}

	private static function test_route_registration() {
		global $mock_rest_routes;

		$expected_routes = array(
			'/iaq/v1/auth/login',
			'/iaq/v1/auth/register',
			'/iaq/v1/auth/forgot-password',
			'/iaq/v1/auth/google/config',
			'/iaq/v1/auth/google/native',
			'/iaq/v1/auth/google/init',
			'/iaq/v1/auth/google/callback',
			'/iaq/v1/auth/google/exchange',
			'/iaq/v1/auth/me',
			'/iaq/v1/dashboard/summary',
			'/iaq/v1/examinations',
			'/iaq/v1/practice-sets/books',
			'/iaq/v1/practice-sets/subjects',
			'/iaq/v1/mock-tests/categories',
			'/iaq/v1/mock-tests/hierarchy',
			'/iaq/v1/learning/bookmarks',
			'/iaq/v1/learning/wrong-notebook',
			'/iaq/v1/learning/study-streaks',
			'/iaq/v1/learning/leaderboard',
			'/iaq/v1/subscriptions/plans',
			'/iaq/v1/subscriptions/checkout-url',
			'/iaq/v1/subscriptions/razorpay/create-order',
			'/iaq/v1/subscriptions/razorpay/verify',
			'/iaq/v1/app/version',
			'/iaq/v1/app/download',
			'/iaq/v1/courses',
		);

		foreach ( $expected_routes as $route ) {
			assert( isset( $mock_rest_routes[ $route ] ), "Expected route {$route} was not registered" );
		}

		echo "  [PASS] All expected REST API routes registered under /iaq/v1/ namespace\n";
	}

	private static function test_auth_login_and_token_generation() {
		// Test valid login.
		$req = new WP_REST_Request( 'POST', '/iaq/v1/auth/login' );
		$req->set_param( 'username', 'virendra' );
		$req->set_param( 'password', 'correct_password' );

		$res = IAQ_Rest_Api::handle_login( $req );
		assert( ! is_wp_error( $res ), 'Valid login returned WP_Error' );
		$data = $res->get_data();

		assert( ! empty( $data['token'] ), 'Login response missing auth token' );
		assert( isset( $data['user']['id'] ) && $data['user']['id'] === 1, 'Login response user ID mismatch' );
		assert( isset( $data['user']['email'] ), 'Login response user email missing' );

		// Test invalid login.
		$bad_req = new WP_REST_Request( 'POST', '/iaq/v1/auth/login' );
		$bad_req->set_param( 'username', 'virendra' );
		$bad_req->set_param( 'password', 'invalid' );

		$bad_res = IAQ_Rest_Api::handle_login( $bad_req );
		assert( is_wp_error( $bad_res ), 'Invalid login did not return WP_Error' );
		assert( $bad_res->get_error_code() === 'invalid_credentials', 'Unexpected error code on invalid credentials' );

		echo "  [PASS] Student authentication, token issuance, and credential validation verified\n";
	}

	private static function test_token_authentication_middleware() {
		$token = IAQ_Rest_Api::generate_auth_token( 1 );
		assert( ! empty( $token ), 'Auth token generation failed' );

		// Set header in simulated server.
		$_SERVER['HTTP_AUTHORIZATION'] = 'Bearer ' . $token;

		$extracted_token = IAQ_Rest_Api::get_bearer_token();
		assert( $extracted_token === $token, 'Extracted Bearer token does not match generated token' );

		$user_id = IAQ_Rest_Api::determine_current_user_from_bearer_token( false );
		assert( $user_id === 1, 'Bearer token did not resolve to user ID 1' );

		// Verify REDIRECT_HTTP_AUTHORIZATION fallback (shared Apache/LiteSpeed hosting).
		unset( $_SERVER['HTTP_AUTHORIZATION'] );
		$_SERVER['REDIRECT_HTTP_AUTHORIZATION'] = 'Bearer ' . $token;
		assert( IAQ_Rest_Api::get_bearer_token() === $token, 'REDIRECT_HTTP_AUTHORIZATION fallback did not extract token' );
		unset( $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] );

		// Test token revocation.
		$_SERVER['HTTP_AUTHORIZATION'] = 'Bearer ' . $token;
		IAQ_Rest_Api::revoke_token( 1, $token );
		$revoked_user = IAQ_Rest_Api::determine_current_user_from_bearer_token( false );
		assert( $revoked_user === false, 'Revoked token was still accepted' );

		unset( $_SERVER['HTTP_AUTHORIZATION'] );
		echo "  [PASS] Bearer token resolution, middleware validation, and revocation verified\n";
	}

	private static function test_single_device_subscription_enforcement() {
		$free_student = 9501;
		$sub_student  = 9502;
		$admin_user   = 1;

		// 1. Free (unsubscribed) student can stay logged in on multiple devices simultaneously.
		assert( false === IAQ_Access_Control::should_enforce_single_device_session( $free_student ), 'Free student must NOT be restricted to one device' );
		$free_t1 = IAQ_Rest_Api::generate_auth_token( $free_student );
		$free_t2 = IAQ_Rest_Api::generate_auth_token( $free_student );

		$_SERVER['HTTP_AUTHORIZATION'] = 'Bearer ' . $free_t1;
		assert( $free_student === IAQ_Rest_Api::determine_current_user_from_bearer_token( false ), 'Free student device 1 token should stay valid' );
		$_SERVER['HTTP_AUTHORIZATION'] = 'Bearer ' . $free_t2;
		assert( $free_student === IAQ_Rest_Api::determine_current_user_from_bearer_token( false ), 'Free student device 2 token should also stay valid' );

		// 2. Subscribed student is strictly limited to 1 active device at a time.
		$plans = IAQ_Access_Control::get_plans();
		$plan_id = ! empty( $plans ) ? (int) $plans[0]->id : (int) IAQ_Access_Control::save_plan(
			array(
				'name'           => 'Single Device Test Plan',
				'code'           => 'sd_test_' . time(),
				'price'          => 199,
				'duration_value' => 30,
				'duration_unit'  => 'days',
				'access_type'    => 'all_access',
				'status'         => 'active',
			)
		);
		$sub_id = IAQ_Access_Control::grant_subscription( $sub_student, $plan_id, null, 'Single-device policy test' );
		assert( ! is_wp_error( $sub_id ) && $sub_id > 0, 'Failed to grant test subscription' );
		assert( true === IAQ_Access_Control::should_enforce_single_device_session( $sub_student ), 'Subscribed student must enforce single-device policy' );

		$sub_m1 = IAQ_Rest_Api::generate_auth_token( $sub_student );
		$_SERVER['HTTP_AUTHORIZATION'] = 'Bearer ' . $sub_m1;
		assert( $sub_student === IAQ_Rest_Api::determine_current_user_from_bearer_token( false ), 'Subscribed student first mobile device must authenticate' );

		// Logging in on a second mobile device must invalidate the first device token.
		$sub_m2 = IAQ_Rest_Api::generate_auth_token( $sub_student );
		$_SERVER['HTTP_AUTHORIZATION'] = 'Bearer ' . $sub_m1;
		assert( false === IAQ_Rest_Api::determine_current_user_from_bearer_token( false ), 'Previous mobile token must be invalidated after new login' );
		$_SERVER['HTTP_AUTHORIZATION'] = 'Bearer ' . $sub_m2;
		assert( $sub_student === IAQ_Rest_Api::determine_current_user_from_bearer_token( false ), 'Latest mobile device token must remain valid' );

		// Logging in via Web browser must invalidate active mobile token and stale web tokens.
		IAQ_Access_Control::register_single_active_device( $sub_student, 'web', 'web-session-active-1' );
		$_SERVER['HTTP_AUTHORIZATION'] = 'Bearer ' . $sub_m2;
		assert( false === IAQ_Rest_Api::determine_current_user_from_bearer_token( false ), 'Mobile token must be invalidated when subscribed student logs in on web' );
		assert( true === IAQ_Access_Control::is_web_session_valid_for_user( $sub_student, 'web-session-active-1' ), 'Active web session must validate' );
		assert( false === IAQ_Access_Control::is_web_session_valid_for_user( $sub_student, 'web-session-stale-0' ), 'Stale web session must fail validation' );

		// Logging back in via mobile invalidates the active web session.
		$sub_m3 = IAQ_Rest_Api::generate_auth_token( $sub_student );
		assert( false === IAQ_Access_Control::is_web_session_valid_for_user( $sub_student, 'web-session-active-1' ), 'Web session must be invalidated after newer mobile login' );
		$_SERVER['HTTP_AUTHORIZATION'] = 'Bearer ' . $sub_m3;
		assert( $sub_student === IAQ_Rest_Api::determine_current_user_from_bearer_token( false ), 'Newest mobile session must authenticate cleanly' );

		// 3. Administrators are exempt even if granted a subscription.
		assert( false === IAQ_Access_Control::should_enforce_single_device_session( $admin_user ), 'Admin accounts must be exempt from single-device limit' );
		$adm_t1 = IAQ_Rest_Api::generate_auth_token( $admin_user );
		$adm_t2 = IAQ_Rest_Api::generate_auth_token( $admin_user );
		$_SERVER['HTTP_AUTHORIZATION'] = 'Bearer ' . $adm_t1;
		assert( $admin_user === IAQ_Rest_Api::determine_current_user_from_bearer_token( false ), 'Admin multi-device token 1 should remain valid' );
		$_SERVER['HTTP_AUTHORIZATION'] = 'Bearer ' . $adm_t2;
		assert( $admin_user === IAQ_Rest_Api::determine_current_user_from_bearer_token( false ), 'Admin multi-device token 2 should remain valid' );

		// 4. Student on a 2-Device Plan can stay logged in on 2 devices simultaneously (FIFO eviction on 3rd).
		$dual_student = 9503;
		$plan_2d_id   = (int) IAQ_Access_Control::save_plan(
			array(
				'name'           => 'Monthly 2-Device Test Plan',
				'code'           => 'dual_test_' . time(),
				'price'          => 49,
				'duration_value' => 1,
				'duration_unit'  => 'months',
				'max_devices'    => 2,
				'access_type'    => 'all_access',
				'status'         => 'active',
			)
		);
		$dual_sub_id = IAQ_Access_Control::grant_subscription( $dual_student, $plan_2d_id, null, '2-device policy test' );
		assert( ! is_wp_error( $dual_sub_id ) && $dual_sub_id > 0, 'Failed to grant 2-device subscription' );
		assert( 2 === IAQ_Access_Control::get_user_max_devices( $dual_student ), '2-device plan student must resolve max_devices = 2' );
		assert( true === IAQ_Access_Control::should_enforce_single_device_session( $dual_student ), '2-device subscriber still has active device-slot enforcement' );

		$dual_m1 = IAQ_Rest_Api::generate_auth_token( $dual_student );
		$dual_w1 = 'dual-web-session-1';
		IAQ_Access_Control::register_single_active_device( $dual_student, 'web', $dual_w1 );

		// Both Mobile 1 and Web 1 must be simultaneously valid!
		$_SERVER['HTTP_AUTHORIZATION'] = 'Bearer ' . $dual_m1;
		assert( $dual_student === IAQ_Rest_Api::determine_current_user_from_bearer_token( false ), '2-Device slot 1 (Mobile) must remain valid alongside Web' );
		assert( true === IAQ_Access_Control::is_web_session_valid_for_user( $dual_student, $dual_w1 ), '2-Device slot 2 (Web) must remain valid alongside Mobile' );

		// 3rd login (Mobile 2) must evict ONLY the oldest slot (Mobile 1) while keeping Web 1 and Mobile 2 active.
		$dual_m2 = IAQ_Rest_Api::generate_auth_token( $dual_student );
		$_SERVER['HTTP_AUTHORIZATION'] = 'Bearer ' . $dual_m1;
		assert( false === IAQ_Rest_Api::determine_current_user_from_bearer_token( false ), 'Oldest device (Mobile 1) must be evicted on 3rd concurrent login' );
		assert( true === IAQ_Access_Control::is_web_session_valid_for_user( $dual_student, $dual_w1 ), 'Second-newest device (Web 1) must stay active on 3rd login' );
		$_SERVER['HTTP_AUTHORIZATION'] = 'Bearer ' . $dual_m2;
		assert( $dual_student === IAQ_Rest_Api::determine_current_user_from_bearer_token( false ), 'Newest device (Mobile 2) must authenticate cleanly' );

		unset( $_SERVER['HTTP_AUTHORIZATION'] );
		echo "  [PASS] Subscription 1-Device and 2-Device FIFO session enforcement verified across Web and Mobile REST\n";
	}

	private static function test_dashboard_summary_endpoint() {
		wp_set_current_user( 1 );

		$res  = IAQ_Rest_Api::get_dashboard_summary();
		$data = $res->get_data();

		assert( isset( $data['stats'] ), 'Dashboard summary missing stats' );
		assert( isset( $data['streaks'] ), 'Dashboard summary missing streaks' );
		assert( isset( $data['recent_history'] ), 'Dashboard summary missing recent_history' );
		assert( isset( $data['subject_mastery'] ), 'Dashboard summary missing subject_mastery' );

		echo "  [PASS] Student dashboard summary REST payload verified\n";
	}

	private static function test_examinations_endpoint() {
		global $wpdb;
		$res  = IAQ_Rest_Api::get_examinations();
		$data = $res->get_data();
		assert( is_array( $data ) && count( $data ) >= 10, 'Examinations list must include all competitive examinations' );
		assert( isset( $data[0]->assigned_subjects_count ) && isset( $data[0]->practice_sets_count ), 'Examination catalog items must include subject & set counts' );

		$first_exam_id = (int) $data[0]->id;
		$req_det       = new WP_REST_Request( 'GET', '/iaq/v1/examinations/' . $first_exam_id );
		$req_det->set_param( 'id', $first_exam_id );
		$det_res = IAQ_Rest_Api::get_examination_details( $req_det )->get_data();
		assert( isset( $det_res['examination'] ) && isset( $det_res['subjects'] ) && is_array( $det_res['subjects'] ), 'Examination details endpoint must return examination and subjects without error' );

		$req_ep = new WP_REST_Request( 'GET', '/iaq/v1/practice-sets/exams/' . $first_exam_id );
		$req_ep->set_param( 'id', $first_exam_id );
		$ep_res = IAQ_Rest_Api::get_exam_practice_sets( $req_ep )->get_data();
		assert( isset( $ep_res['subject_hierarchy'] ) && is_array( $ep_res['subject_hierarchy'] ), 'Exam practice sets endpoint must include structured subject_hierarchy' );

		// Simulate partial live DB (only 1 exam & 1 mock category) and confirm ensure_default_examinations_and_categories restores all missing ones idempotently.
		$t_ex = IAQ_Database::get_table_name( 'examinations' );
		$t_mc = IAQ_Database::get_table_name( 'mock_categories' );
		$kept_ex = array_slice( $wpdb->tables[ $t_ex ], 0, 1, true );
		$kept_mc = array_slice( $wpdb->tables[ $t_mc ], 0, 1, true );
		$wpdb->tables[ $t_ex ] = $kept_ex;
		$wpdb->tables[ $t_mc ] = $kept_mc;
		IAQ_Database::ensure_default_examinations_and_categories();
		assert( count( $wpdb->tables[ $t_ex ] ) >= 10, 'Default examinations must be restored when only partial exams exist' );
		assert( count( $wpdb->tables[ $t_mc ] ) >= 10, 'All 10 default mock categories must be restored when only partial categories exist' );

		echo "  [PASS] Examination catalog, hierarchy & partial-DB seed recovery REST endpoint verified\n";
	}

	private static function test_practice_sets_endpoints() {
		// Books catalog.
		$res_books  = IAQ_Rest_Api::get_practice_books();
		$data_books = $res_books->get_data();
		assert( is_array( $data_books ), 'Practice books did not return an array' );

		// Subjects catalog & transient flush helper.
		IAQ_Rest_Api::flush_catalog_transients();
		$res_subs  = IAQ_Rest_Api::get_practice_subjects();
		$data_subs = $res_subs->get_data();
		assert( is_array( $data_subs ), 'Practice subjects did not return an array' );

		// Book & Subject grouped chapters presence.
		if ( ! empty( $data_books ) ) {
			$req_b = new WP_REST_Request( 'GET', '/iaq/v1/practice-sets/books/' . (int) $data_books[0]->id );
			$req_b->set_param( 'id', (int) $data_books[0]->id );
			$res_b = IAQ_Rest_Api::get_book_practice_sets( $req_b )->get_data();
			assert( array_key_exists( 'chapters', $res_b ) && array_key_exists( 'sets', $res_b ), 'Book endpoint missing chapters/sets keys' );
		}
		if ( ! empty( $data_subs ) ) {
			$req_s = new WP_REST_Request( 'GET', '/iaq/v1/practice-sets/subjects/' . (int) $data_subs[0]->id );
			$req_s->set_param( 'id', (int) $data_subs[0]->id );
			$res_s = IAQ_Rest_Api::get_subject_practice_sets( $req_s )->get_data();
			assert( array_key_exists( 'chapters', $res_s ) && array_key_exists( 'sets', $res_s ), 'Subject endpoint missing chapters/sets keys' );
		}

		echo "  [PASS] Practice Sets (Books and Subjects catalogs) verified\n";
	}

	private static function test_mock_tests_endpoints() {
		// Categories.
		$res_cats  = IAQ_Rest_Api::get_mock_categories();
		$data_cats = $res_cats->get_data();
		assert( is_array( $data_cats ), 'Mock categories did not return an array' );

		// Hierarchy drilldown.
		$req = new WP_REST_Request( 'GET', '/iaq/v1/mock-tests/hierarchy' );
		$res_hier  = IAQ_Rest_Api::get_mock_hierarchy( $req );
		$data_hier = $res_hier->get_data();
		assert( is_array( $data_hier ), 'Mock hierarchy drilldown did not return an array' );

		echo "  [PASS] Mock Tests (10 categories & dynamic hierarchy) verified\n";
	}

	private static function test_quiz_cbt_lifecycle_and_immediate_feedback() {
		global $wpdb;
		wp_set_current_user( 1 );

		// Seed a Practice Set with immediate feedback.
		$table_quizzes = $wpdb->prefix . 'iaq_quizzes';
		$wpdb->insert(
			$table_quizzes,
			array(
				'title'             => 'REST Practice Set - Agronomy',
				'slug'              => 'rest-practice-agronomy',
				'quiz_type'         => 'practice',
				'show_answers_mode' => 'immediate',
				'duration_minutes'  => 15,
				'total_questions'   => 1,
				'total_marks'       => 4.00,
				'correct_marks'     => 4.00,
				'negative_marks'    => 1.00,
				'pass_percentage'   => 40.00,
				'max_attempts'      => 0,
				'exam_category'     => 'General',
				'status'            => 'published',
				'access_type'       => 'free',
			)
		);
		$quiz_id = (int) $wpdb->insert_id;

		// Seed a Question.
		$table_questions = $wpdb->prefix . 'iaq_questions';
		$wpdb->insert(
			$table_questions,
			array(
				'subject_id'     => 1,
				'topic_id'       => 1,
				'exam_category'  => 'General',
				'difficulty'     => 'medium',
				'question_text'  => 'Which crop is known as Queen of Cereals?',
				'option_a'       => 'Wheat',
				'option_b'       => 'Maize',
				'option_c'       => 'Rice',
				'option_d'       => 'Barley',
				'correct_option' => 'B',
				'marks'          => 4.00,
				'negative_marks' => 1.00,
				'explanation'    => 'Maize (Zea mays) is known as Queen of Cereals due to high yield potential.',
				'status'         => 'published',
			)
		);
		$q_id = (int) $wpdb->insert_id;

		// Attach question.
		$wpdb->insert(
			$wpdb->prefix . 'iaq_quiz_questions',
			array(
				'quiz_id'        => $quiz_id,
				'question_id'    => $q_id,
				'question_order' => 1,
			)
		);

		// 1. Start Attempt via REST.
		$start_req = new WP_REST_Request( 'POST', "/iaq/v1/quiz/{$quiz_id}/start" );
		$start_req->set_param( 'id', $quiz_id );
		$start_res = IAQ_Rest_Api::start_or_resume_quiz_attempt( $start_req );
		assert( ! is_wp_error( $start_res ), 'Start attempt returned error' );
		$start_data = $start_res->get_data();
		$attempt_id = (int) $start_data['attempt_id'];
		assert( $attempt_id > 0, 'Attempt ID not returned' );
		assert( ! empty( $start_data['is_immediate'] ), 'is_immediate flag should be true for immediate practice set' );

		// 2. Save Answer via REST (Option B = Correct).
		$ans_req = new WP_REST_Request( 'POST', "/iaq/v1/quiz/attempt/{$attempt_id}/save-answer" );
		$ans_req->set_param( 'id', $attempt_id );
		$ans_req->set_param( 'question_id', $q_id );
		$ans_req->set_param( 'selected_option', 'B' );
		$ans_req->set_param( 'time_spent_seconds', 25 );

		$ans_res = IAQ_Rest_Api::save_quiz_answer( $ans_req );
		assert( ! is_wp_error( $ans_res ), 'Save answer returned error' );
		$ans_data = $ans_res->get_data();

		assert( $ans_data['is_correct'] === true, 'Correct answer was marked incorrect' );
		assert( (float) $ans_data['marks_awarded'] === 4.00, 'Marks awarded mismatch' );
		assert( ! empty( $ans_data['explanation'] ), 'Explanation missing from immediate feedback' );

		// 3. Anti-Tamper check: Resubmitting different answer on same question is locked.
		$tamper_req = new WP_REST_Request( 'POST', "/iaq/v1/quiz/attempt/{$attempt_id}/save-answer" );
		$tamper_req->set_param( 'id', $attempt_id );
		$tamper_req->set_param( 'question_id', $q_id );
		$tamper_req->set_param( 'selected_option', 'A' );
		$tamper_res = IAQ_Rest_Api::save_quiz_answer( $tamper_req );
		$tamper_data = $tamper_res->get_data();
		assert( ! empty( $tamper_data['is_locked'] ), 'Anti-tamper: question was not locked against score change' );
		assert( $tamper_data['selected'] === 'B', 'Anti-tamper: recorded answer was altered' );

		// 4. Submit Attempt via REST.
		$sub_req = new WP_REST_Request( 'POST', "/iaq/v1/quiz/attempt/{$attempt_id}/submit" );
		$sub_req->set_param( 'id', $attempt_id );
		$sub_res = IAQ_Rest_Api::submit_quiz_attempt( $sub_req );
		assert( ! is_wp_error( $sub_res ), 'Submit attempt returned error' );

		// 5. Fetch Scorecard via REST.
		$card_req = new WP_REST_Request( 'GET', "/iaq/v1/quiz/attempt/{$attempt_id}/scorecard" );
		$card_req->set_param( 'id', $attempt_id );
		$card_res = IAQ_Rest_Api::get_attempt_scorecard( $card_req );
		assert( ! is_wp_error( $card_res ), 'Get scorecard returned error' );
		$card_data = $card_res->get_data();
		assert( (float) $card_data['scorecard']['score'] === 4.00, 'Scorecard score calculation mismatch' );

		echo "  [PASS] Quiz CBT lifecycle, immediate feedback card, anti-tamper answer freeze, and scorecard verified\n";
	}

	private static function test_mock_test_key_concealment_on_rest() {
		global $wpdb;
		wp_set_current_user( 1 );

		// Seed a Mock Test (quiz_type = 'mock').
		$table_quizzes = $wpdb->prefix . 'iaq_quizzes';
		$wpdb->insert(
			$table_quizzes,
			array(
				'title'             => 'REST Mock Test - ICAR JRF',
				'slug'              => 'rest-mock-jrf',
				'quiz_type'         => 'mock',
				'show_answers_mode' => 'after_submission',
				'duration_minutes'  => 60,
				'total_questions'   => 1,
				'total_marks'       => 4.00,
				'correct_marks'     => 4.00,
				'negative_marks'    => 1.00,
				'pass_percentage'   => 40.00,
				'max_attempts'      => 0,
				'exam_category'     => 'General',
				'status'            => 'published',
				'access_type'       => 'free',
			)
		);
		$mock_id = (int) $wpdb->insert_id;

		// Seed question.
		$table_questions = $wpdb->prefix . 'iaq_questions';
		$wpdb->insert(
			$table_questions,
			array(
				'subject_id'     => 1,
				'topic_id'       => 1,
				'exam_category'  => 'General',
				'difficulty'     => 'hard',
				'question_text'  => 'Secret mock question?',
				'option_a'       => 'A',
				'option_b'       => 'B',
				'option_c'       => 'C',
				'option_d'       => 'D',
				'correct_option' => 'C',
				'marks'          => 4.00,
				'negative_marks' => 1.00,
				'explanation'    => 'Confidential scientific explanation.',
				'status'         => 'published',
			)
		);
		$mock_q_id = (int) $wpdb->insert_id;

		$wpdb->insert(
			$wpdb->prefix . 'iaq_quiz_questions',
			array(
				'quiz_id'        => $mock_id,
				'question_id'    => $mock_q_id,
				'question_order' => 1,
			)
		);

		// Start Mock Attempt.
		$req = new WP_REST_Request( 'POST', "/iaq/v1/quiz/{$mock_id}/start" );
		$req->set_param( 'id', $mock_id );
		$res = IAQ_Rest_Api::start_or_resume_quiz_attempt( $req );
		$data = $res->get_data();
		$attempt_id = (int) $data['attempt_id'];

		// Verify questions payload conceals correct_option and explanation.
		$first_q = $data['questions'][0];
		assert( ! isset( $first_q->correct_option ), 'Mock test question payload leaked correct_option' );
		assert( ! isset( $first_q->explanation ), 'Mock test question payload leaked explanation' );

		// Save Answer on Mock Test.
		$ans_req = new WP_REST_Request( 'POST', "/iaq/v1/quiz/attempt/{$attempt_id}/save-answer" );
		$ans_req->set_param( 'id', $attempt_id );
		$ans_req->set_param( 'question_id', $mock_q_id );
		$ans_req->set_param( 'selected_option', 'A' );
		$ans_res = IAQ_Rest_Api::save_quiz_answer( $ans_req );
		$ans_data = $ans_res->get_data();

		assert( ! isset( $ans_data['correct_option'] ), 'Mock test save-answer leaked correct_option' );
		assert( ! isset( $ans_data['explanation'] ), 'Mock test save-answer leaked explanation' );
		assert( ! isset( $ans_data['is_correct'] ), 'Mock test save-answer leaked is_correct' );

		echo "  [PASS] Server-side Mock Test strict answer key concealment verified on REST\n";
	}

	private static function test_learning_features_endpoints() {
		wp_set_current_user( 1 );

		// Bookmarks toggle.
		$req_bm = new WP_REST_Request( 'POST', '/iaq/v1/learning/bookmarks/toggle' );
		$req_bm->set_param( 'question_id', 1 );
		$req_bm->set_param( 'notes', 'Review for JRF Agronomy' );
		$res_bm = IAQ_Rest_Api::toggle_bookmark( $req_bm );
		assert( ! is_wp_error( $res_bm ), 'Toggle bookmark returned error' );

		// Bookmarks list.
		$res_bms = IAQ_Rest_Api::get_bookmarks( new WP_REST_Request( 'GET', '/iaq/v1/learning/bookmarks' ) );
		assert( isset( $res_bms->get_data()['bookmarks'] ), 'Bookmarks list missing data' );

		// Wrong notebook list.
		$res_wb = IAQ_Rest_Api::get_wrong_notebook( new WP_REST_Request( 'GET', '/iaq/v1/learning/wrong-notebook' ) );
		assert( isset( $res_wb->get_data()['entries'] ), 'Wrong notebook missing entries' );

		// Study streaks.
		$res_st = IAQ_Rest_Api::get_study_streaks();
		assert( isset( $res_st->get_data()['current_streak'] ), 'Streaks missing current_streak' );

		// Leaderboard.
		$res_lb = IAQ_Rest_Api::get_leaderboard( new WP_REST_Request( 'GET', '/iaq/v1/learning/leaderboard' ) );
		assert( ! is_wp_error( $res_lb ), 'Leaderboard returned error' );

		echo "  [PASS] Student learning tools (Bookmarks, Wrong Notebook, Streaks, Leaderboard) verified\n";
	}

	private static function test_subscriptions_endpoints() {
		// Pricing plans.
		$res_plans = IAQ_Rest_Api::get_subscription_plans();
		assert( is_array( $res_plans->get_data() ), 'Subscription plans did not return an array' );

		// Checkout URL.
		global $wpdb;
		$table_plans = $wpdb->prefix . 'iaq_subscription_plans';
		$wpdb->insert(
			$table_plans,
			array(
				'name'           => 'All-Access Annual Pass',
				'slug'           => 'all-access-annual-rest',
				'price'          => 1999.00,
				'currency'       => 'INR',
				'duration_value' => 12,
				'duration_unit'  => 'months',
				'access_type'    => 'full_access',
				'wc_product_id'  => 999,
				'status'         => 'active',
			)
		);
		$plan_id = (int) $wpdb->insert_id;

		$req_checkout = new WP_REST_Request( 'POST', '/iaq/v1/subscriptions/checkout-url' );
		$req_checkout->set_param( 'plan_id', $plan_id );
		$res_checkout = IAQ_Rest_Api::get_checkout_url( $req_checkout );
		assert( ! is_wp_error( $res_checkout ), 'Checkout URL returned error' );
		$data_checkout = $res_checkout->get_data();
		assert( strpos( $data_checkout['checkout_url'], 'add-to-cart=999' ) !== false, 'Checkout URL missing WooCommerce cart param' );

		// Razorpay In-App Checkout flow.
		global $mock_wp_http_responses;
		wp_set_current_user( 1 );
		update_option( 'iaq_settings', array() );
		delete_option( 'iaq_razorpay_key_id' );
		delete_option( 'iaq_razorpay_key_secret' );
		delete_option( 'woocommerce_razorpay_settings' );

		$rzp_unconf_req = new WP_REST_Request( 'POST', '/iaq/v1/subscriptions/razorpay/create-order' );
		$rzp_unconf_req->set_param( 'plan_id', $plan_id );
		$rzp_unconf_res = IAQ_Rest_Api::handle_razorpay_create_order( $rzp_unconf_req );
		assert( is_wp_error( $rzp_unconf_res ) && 'razorpay_not_configured' === $rzp_unconf_res->get_error_code(), 'Expected 503 when Razorpay keys missing' );

		// Automatic fallback to WooCommerce Razorpay plugin settings.
		update_option(
			'woocommerce_razorpay_settings',
			array(
				'key_id'     => 'rzp_test_wc_key',
				'key_secret' => 'wc_rzp_secret_123456',
			)
		);
		$mock_wp_http_responses['https://api.razorpay.com/v1/orders'] = array(
			'response' => array( 'code' => 200 ),
			'body'     => wp_json_encode(
				array(
					'id'       => 'order_mock_rzp_001',
					'amount'   => 199900,
					'currency' => 'INR',
				)
			),
		);

		$rzp_ord_res = IAQ_Rest_Api::handle_razorpay_create_order( $rzp_unconf_req );
		assert( ! is_wp_error( $rzp_ord_res ), 'Razorpay create-order returned WP_Error' );
		$rzp_ord_data = $rzp_ord_res->get_data();
		assert( 'order_mock_rzp_001' === $rzp_ord_data['order_id'] && 'rzp_test_wc_key' === $rzp_ord_data['key_id'], 'Razorpay order response mismatch' );
		assert( 199900 === (int) $rzp_ord_data['amount_paise'] && ! array_key_exists( 'key_secret', $rzp_ord_data ), 'Razorpay amount mismatch or secret exposed!' );

		// Bad HMAC signature must fail with 403.
		$bad_ver_req = new WP_REST_Request( 'POST', '/iaq/v1/subscriptions/razorpay/verify' );
		$bad_ver_req->set_param( 'plan_id', $plan_id );
		$bad_ver_req->set_param( 'razorpay_order_id', 'order_mock_rzp_001' );
		$bad_ver_req->set_param( 'razorpay_payment_id', 'pay_mock_001' );
		$bad_ver_req->set_param( 'razorpay_signature', 'invalid_sig' );
		$bad_ver_res = IAQ_Rest_Api::handle_razorpay_verify_payment( $bad_ver_req );
		assert( is_wp_error( $bad_ver_res ) && 'invalid_razorpay_signature' === $bad_ver_res->get_error_code(), 'Invalid Razorpay signature was not rejected' );

		// Valid HMAC signature must activate subscription immediately.
		$valid_sig   = hash_hmac( 'sha256', 'order_mock_rzp_001|pay_mock_001', 'wc_rzp_secret_123456' );
		$good_ver_req = new WP_REST_Request( 'POST', '/iaq/v1/subscriptions/razorpay/verify' );
		$good_ver_req->set_param( 'plan_id', $plan_id );
		$good_ver_req->set_param( 'razorpay_order_id', 'order_mock_rzp_001' );
		$good_ver_req->set_param( 'razorpay_payment_id', 'pay_mock_001' );
		$good_ver_req->set_param( 'razorpay_signature', $valid_sig );
		$good_ver_res = IAQ_Rest_Api::handle_razorpay_verify_payment( $good_ver_req );
		assert( ! is_wp_error( $good_ver_res ), 'Valid Razorpay verify returned WP_Error' );
		$good_ver_data = $good_ver_res->get_data();
		assert( ! empty( $good_ver_data['success'] ) && ! empty( $good_ver_data['subscriptions'] ), 'Verified Razorpay payment did not return active subscriptions' );

		// Replay must fail (order transient consumed).
		$replay_ver_res = IAQ_Rest_Api::handle_razorpay_verify_payment( $good_ver_req );
		assert( is_wp_error( $replay_ver_res ) && 'razorpay_order_expired' === $replay_ver_res->get_error_code(), 'Razorpay verify was replayable after completion!' );

		echo "  [PASS] Subscription plans, Razorpay order/HMAC verify, WooCommerce fallback, and checkout redirection verified\n";
	}

	private static function test_app_version_endpoint() {
		// Test app version information with current client version 1.0.0
		$req = new WP_REST_Request( 'GET', '/iaq/v1/app/version' );
		$req->set_param( 'current_version', '1.0.0' );
		$res = IAQ_Rest_Api::get_app_version_info( $req );
		assert( ! is_wp_error( $res ), 'App version endpoint returned error' );
		$data = $res->get_data();

		assert( $data['success'] === true, 'App version endpoint success flag false' );
		assert( ! empty( $data['latest_version'] ), 'Latest version is empty' );
		assert( ! empty( $data['update_url'] ), 'Update URL is empty' );
		assert( is_array( $data['release_notes'] ), 'Release notes should be an array' );
		assert( isset( $data['is_update_available'] ), 'is_update_available flag missing' );
		assert( isset( $data['is_force_update'] ), 'is_force_update flag missing' );

		// Test Mobile App Install Telemetry (WhatsApp sideloaded installs + v1.2.0 adoption + tracked APK downloads).
		delete_option( IAQ_Rest_Api::INSTALLS_OPTION_KEY );
		delete_option( IAQ_Rest_Api::DOWNLOADS_OPTION_KEY );
		update_option( 'iaq_app_latest_version', '1.2.0' );

		// Unauthenticated phone #1 opens v1.2.0 twice -> counts as 1 unique phone.
		wp_set_current_user( 0 );
		$ping1 = new WP_REST_Request( 'GET', '/iaq/v1/app/version' );
		$ping1->set_param( 'current_version', '1.2.0' );
		$ping1->set_param( 'install_id', 'phone_alpha_11112222' );
		IAQ_Rest_Api::get_app_version_info( $ping1 );
		IAQ_Rest_Api::get_app_version_info( $ping1 );

		// Unauthenticated phone #2 opens older v1.1.0 -> total 2 unique phones, 1 on v1.2.0.
		$ping2 = new WP_REST_Request( 'GET', '/iaq/v1/app/version' );
		$ping2->set_param( 'current_version', '1.1.0' );
		$ping2->set_param( 'install_id', 'phone_beta_33334444' );
		IAQ_Rest_Api::get_app_version_info( $ping2 );

		// Authenticated student logs in on v1.2.0 via header telemetry.
		delete_user_meta( 1, IAQ_Rest_Api::TOKEN_META_KEY );
		$_SERVER['HTTP_X_IAQ_INSTALL_ID']  = 'phone_alpha_11112222';
		$_SERVER['HTTP_X_IAQ_APP_VERSION'] = '1.2.0';
		IAQ_Rest_Api::generate_auth_token( 1 );
		unset( $_SERVER['HTTP_X_IAQ_INSTALL_ID'], $_SERVER['HTTP_X_IAQ_APP_VERSION'] );

		// Tracked direct APK download endpoint increments persistent download counter & redirects 302.
		$dl_res = IAQ_Rest_Api::handle_tracked_apk_download();
		assert( 302 === $dl_res->get_status() && ! empty( $dl_res->get_headers()['Location'] ), 'Tracked APK download did not return 302 Location header' );

		$analytics = IAQ_Rest_Api::get_mobile_app_analytics();
		assert( 2 === (int) $analytics['unique_phone_installs'], 'Expected 2 unique phone installs, got ' . $analytics['unique_phone_installs'] );
		assert( 1 === (int) $analytics['v120_phones'], 'Expected 1 phone on v1.2.0' );
		assert( (int) $analytics['logged_in_students'] >= 1, 'Expected at least 1 logged-in student with mobile token' );
		assert( (int) $analytics['logged_in_latest'] >= 1, 'Expected at least 1 logged-in student on v1.2.0' );
		assert( 1 === (int) $analytics['tracked_apk_downloads'], 'Expected 1 tracked APK download' );

		echo "  [PASS] Mobile App Version, Unique Phone Installs, v1.2.0 Adoption & Tracked Download verified\n";
	}

	private static function test_live_catalog_parity_and_no_cache() {
		global $wpdb;

		// 1. Draft books must NEVER leak into /practice-sets/books even if 0 published books exist.
		$existing_books = IAQ_Practice_Sets::get_books( array( 'status' => '' ) );
		foreach ( $existing_books as $eb ) {
			IAQ_Practice_Sets::delete_book( (int) $eb->id, true );
		}

		$draft_book_id = IAQ_Practice_Sets::save_book(
			array(
				'title'  => 'Unpublished Draft Book',
				'author' => 'Draft Author',
				'status' => 'draft',
			)
		);
		assert( $draft_book_id > 0, 'Failed to seed draft book' );

		$books_res = IAQ_Rest_Api::get_practice_books();
		assert( ! is_wp_error( $books_res ), 'get_practice_books returned error' );
		$books_data = $books_res->get_data();
		assert( is_array( $books_data ) && empty( $books_data ), 'Draft book leaked into /practice-sets/books!' );

		// 2. Immediately publishing a book must appear immediately in REST without transient lag.
		$pub_book_id = IAQ_Practice_Sets::save_book(
			array(
				'title'  => 'Live Published Textbook',
				'author' => 'Live Author',
				'status' => 'published',
			)
		);
		$books_live_res = IAQ_Rest_Api::get_practice_books();
		$books_live     = $books_live_res->get_data();
		assert( count( $books_live ) === 1 && (int) $books_live[0]->id === $pub_book_id, 'Newly published book did not appear immediately' );

		// Archiving/deleting immediately removes it from mobile REST response.
		IAQ_Practice_Sets::delete_book( $pub_book_id );
		$books_after_del = IAQ_Rest_Api::get_practice_books()->get_data();
		assert( empty( $books_after_del ), 'Deleted book still returned in REST response' );

		// 3. Strict no-cache headers are applied to /iaq/v1 REST responses.
		$sample_resp = new WP_REST_Response( array( 'ok' => true ), 200 );
		$sample_req  = new WP_REST_Request( 'GET', '/iaq/v1/mock-tests/categories' );
		$filtered    = IAQ_Rest_Api::apply_no_cache_rest_headers( $sample_resp, null, $sample_req );
		$headers     = $filtered->get_headers();
		assert( isset( $headers['Cache-Control'] ) && strpos( $headers['Cache-Control'], 'no-store' ) !== false, 'Missing no-store Cache-Control header on REST response' );
		assert( isset( $headers['X-LiteSpeed-Cache-Control'] ) && $headers['X-LiteSpeed-Cache-Control'] === 'no-cache', 'Missing X-LiteSpeed-Cache-Control: no-cache header' );

		// 4. Draft PYQ paper years must NOT leak into IAQ_PYQ::get_available_years() or /pyq/categories.
		$wpdb->insert(
			$wpdb->prefix . 'iaq_quizzes',
			array(
				'title'     => 'Draft PYQ 2099',
				'slug'      => 'draft-pyq-2099',
				'quiz_type' => 'previous_year',
				'pyq_year'  => 2099,
				'status'    => 'draft',
			)
		);
		$years = IAQ_PYQ::get_available_years();
		assert( ! in_array( 2099, array_map( 'intval', $years ), true ), 'Draft PYQ year leaked into available years!' );

		// 5. ?only_with_content=1 excludes empty seeded exams, mock categories, and PYQ categories.
		$empty_exams_req = new WP_REST_Request( 'GET', '/iaq/v1/examinations' );
		$empty_exams_req->set_param( 'only_with_content', '1' );
		$filtered_exams = IAQ_Rest_Api::get_examinations( $empty_exams_req )->get_data();
		foreach ( $filtered_exams as $fex ) {
			assert( (int) ( $fex->practice_sets_count ?? 0 ) > 0, 'only_with_content=1 leaked a 0-set examination!' );
		}

		$empty_mc_cat_id = (int) IAQ_Mock_Tests::save_category(
			array(
				'name'   => 'Empty Mock Stream',
				'slug'   => 'empty-mock-stream-' . time(),
				'status' => 'active',
			)
		);
		$mc_only_req = new WP_REST_Request( 'GET', '/iaq/v1/mock-tests/categories' );
		$mc_only_req->set_param( 'only_with_content', '1' );
		$mc_only_data = IAQ_Rest_Api::get_mock_categories( $mc_only_req )->get_data();
		foreach ( $mc_only_data as $mc ) {
			assert( (int) $mc->id !== $empty_mc_cat_id && (int) ( $mc->mock_tests_count ?? 0 ) > 0, 'Empty mock category leaked when only_with_content=1!' );
		}

		$mh_req = new WP_REST_Request( 'GET', '/iaq/v1/mock-tests/hierarchy' );
		$mh_req->set_param( 'category_id', $empty_mc_cat_id );
		$mh_data = IAQ_Rest_Api::get_mock_hierarchy( $mh_req )->get_data();
		assert( empty( $mh_data['examinations'] ) && empty( $mh_data['mock_tests'] ), 'Empty mock category returned dummy fallback exams or mocks!' );

		$pyq_h_req = new WP_REST_Request( 'GET', '/iaq/v1/pyq/hierarchy' );
		$pyq_h_req->set_param( 'category_id', $empty_mc_cat_id );
		$pyq_h_data = IAQ_Rest_Api::get_pyq_hierarchy( $pyq_h_req )->get_data();
		assert( empty( $pyq_h_data['examinations'] ) && empty( $pyq_h_data['pyq_papers'] ), 'Empty PYQ category returned dummy fallback exams or papers!' );

		echo "  [PASS] Live REST catalog parity (no draft/dummy leakage) and instant no-cache headers verified\n";
	}

	private static function test_courses_endpoints() {
		wp_set_current_user( 1 );

		// Draft course must stay hidden from /courses
		$draft_cid = IAQ_Courses::save_course(
			array(
				'title'  => 'Draft Hidden Mobile Course',
				'status' => 'draft',
			)
		);
		$pub_cid = IAQ_Courses::save_course(
			array(
				'title'       => 'Live Mobile Sync Course',
				'code'        => 'SYNC-101',
				'category'    => 'Agronomy',
				'access_type' => 'free',
				'status'      => 'published',
			)
		);
		assert( $pub_cid > 0, 'Failed to create published course' );

		$sem_id  = IAQ_Courses::save_semester( array( 'course_id' => $pub_cid, 'title' => 'Semester 1' ) );
		$subj_id = IAQ_Courses::save_subject( array( 'course_id' => $pub_cid, 'semester_id' => $sem_id, 'title' => 'Crop Science' ) );
		$unit_id = IAQ_Courses::save_unit( array( 'course_id' => $pub_cid, 'semester_id' => $sem_id, 'subject_id' => $subj_id, 'title' => 'Unit 1: Basics' ) );
		$tp_id   = IAQ_Courses::save_topic(
			array(
				'course_id'   => $pub_cid,
				'semester_id' => $sem_id,
				'subject_id'  => $subj_id,
				'unit_id'     => $unit_id,
				'title'       => 'Lesson 1: Soil Moisture',
				'study_notes' => '<p>Field capacity and <strong>wilting point</strong> notes.</p>',
				'exam_points' => '<p>Key ICAR JRF formula note.</p>',
				'status'      => 'published',
			)
		);

		$catalog = IAQ_Rest_Api::get_courses_catalog()->get_data();
		$titles  = array_map( function( $c ) { return $c['title']; }, $catalog );
		assert( in_array( 'Live Mobile Sync Course', $titles, true ), 'Newly published course missing from /iaq/v1/courses' );
		assert( ! in_array( 'Draft Hidden Mobile Course', $titles, true ), 'Draft course leaked into /iaq/v1/courses' );

		$detail_req = new WP_REST_Request( 'GET', '/iaq/v1/courses/' . $pub_cid );
		$detail_req->set_param( 'id', $pub_cid );
		$detail = IAQ_Rest_Api::get_course_details( $detail_req )->get_data();
		assert( isset( $detail['curriculum']['semesters'] ) && ! empty( $detail['curriculum']['semesters'] ), 'Course curriculum missing from /courses/<id>' );

		$topic_req = new WP_REST_Request( 'GET', '/iaq/v1/courses/topic/' . $tp_id );
		$topic_req->set_param( 'topic_id', $tp_id );
		$topic_res = IAQ_Rest_Api::get_course_topic_details( $topic_req )->get_data();
		assert( false === $topic_res['access_denied'], 'Expected open access for free course topic' );
		assert( false !== strpos( $topic_res['topic']['notes_plain'], 'wilting point' ), 'Topic notes_plain missing content' );

		$done_req = new WP_REST_Request( 'POST', '/iaq/v1/courses/topic/' . $tp_id . '/complete' );
		$done_req->set_param( 'topic_id', $tp_id );
		$done_req->set_param( 'completed', true );
		$done_res = IAQ_Rest_Api::handle_course_topic_complete( $done_req )->get_data();
		assert( true === $done_res['is_completed'] && 100 === (int) $done_res['stats']['progress_pct'], 'Expected 100% completion after completing single lesson' );

		// Dashboard active_course picks up latest accessed course automatically
		$summary = IAQ_Rest_Api::get_dashboard_summary()->get_data();
		assert( ! empty( $summary['active_course'] ) && (int) $summary['active_course']['course_id'] === $pub_cid, 'Expected active_course in /dashboard/summary' );

		IAQ_Courses::delete_course( $draft_cid, true );
		IAQ_Courses::delete_course( $pub_cid, true );
		wp_set_current_user( 0 );

		echo "  [PASS] Live Courses REST endpoints (/courses, /courses/<id>, /topic, /complete, active_course) verified\n";
	}

	private static function test_google_oauth_flow() {
		global $mock_wp_http_responses;

		// 1. Unconfigured Google OAuth must return 503.
		update_option( 'iaq_settings', array() );
		delete_option( 'iaq_google_client_id' );
		delete_option( 'iaq_google_client_secret' );

		$unconf_res = IAQ_Rest_Api::handle_google_oauth_init( new WP_REST_Request( 'POST', '/iaq/v1/auth/google/init' ) );
		assert( is_wp_error( $unconf_res ) && 'google_oauth_not_configured' === $unconf_res->get_error_code(), 'Expected 503 error when Google OAuth is unconfigured' );

		// 2. Configure Google OAuth credentials and init flow.
		update_option( 'iaq_google_client_id', 'test-client-id.apps.googleusercontent.com' );
		update_option( 'iaq_google_client_secret', 'GOCSPX-test-secret' );
		update_option( 'iaq_google_auto_register', 1 );

		$init_res = IAQ_Rest_Api::handle_google_oauth_init( new WP_REST_Request( 'POST', '/iaq/v1/auth/google/init' ) );
		assert( ! is_wp_error( $init_res ), 'Google OAuth init failed with configured credentials' );
		$init_data = $init_res->get_data();

		assert( ! empty( $init_data['auth_url'] ) && strpos( $init_data['auth_url'], 'accounts.google.com/o/oauth2/v2/auth' ) !== false, 'Invalid Google auth_url' );
		assert( ! empty( $init_data['state'] ) && ! empty( $init_data['poll_secret'] ), 'Missing OAuth state or poll_secret' );

		// 3. Pending exchange returns status = pending, and wrong poll_secret returns 403.
		$bad_secret_req = new WP_REST_Request( 'POST', '/iaq/v1/auth/google/exchange' );
		$bad_secret_req->set_param( 'state', $init_data['state'] );
		$bad_secret_req->set_param( 'poll_secret', 'wrong-secret' );
		$bad_secret_res = IAQ_Rest_Api::handle_google_oauth_exchange( $bad_secret_req );
		assert( is_wp_error( $bad_secret_res ) && 'invalid_poll_secret' === $bad_secret_res->get_error_code(), 'Wrong poll_secret was not rejected' );

		$pending_req = new WP_REST_Request( 'POST', '/iaq/v1/auth/google/exchange' );
		$pending_req->set_param( 'state', $init_data['state'] );
		$pending_req->set_param( 'poll_secret', $init_data['poll_secret'] );
		$pending_res = IAQ_Rest_Api::handle_google_oauth_exchange( $pending_req );
		assert( ! is_wp_error( $pending_res ) && 'pending' === $pending_res->get_data()['status'], 'Pending OAuth exchange did not report pending status' );

		// 4. Mock Google token + userinfo endpoints and invoke browser callback.
		$mock_wp_http_responses['https://oauth2.googleapis.com/token'] = array(
			'response' => array( 'code' => 200 ),
			'body'     => wp_json_encode( array( 'access_token' => 'mock-google-access-token' ) ),
		);
		$mock_wp_http_responses['https://www.googleapis.com/oauth2/v3/userinfo'] = array(
			'response' => array( 'code' => 200 ),
			'body'     => wp_json_encode(
				array(
					'sub'            => 'google-sub-999',
					'email'          => 'new_google_student@gmail.com',
					'email_verified' => true,
					'name'           => 'New Google Student',
					'given_name'     => 'New',
					'family_name'    => 'Student',
					'picture'        => 'https://lh3.googleusercontent.com/a/mock',
				)
			),
		);

		$cb_req = new WP_REST_Request( 'GET', '/iaq/v1/auth/google/callback' );
		$cb_req->set_param( 'state', $init_data['state'] );
		$cb_req->set_param( 'code', 'mock-google-auth-code' );
		$cb_res = IAQ_Rest_Api::handle_google_oauth_callback( $cb_req );
		$html   = $cb_res->get_data();

		assert( is_string( $html ) && strpos( $html, 'indianagriexam://auth?' ) !== false, 'Google OAuth callback HTML missing app deep link' );
		assert( preg_match( '/code=([^&"\']+)/', $html, $matches ) === 1, 'Deep link missing one-time exchange code' );
		$exchange_code = urldecode( $matches[1] );

		// 5. Complete exchange using state + poll_secret + code, and verify Bearer token works + replay fails.
		$ex_req = new WP_REST_Request( 'POST', '/iaq/v1/auth/google/exchange' );
		$ex_req->set_param( 'state', $init_data['state'] );
		$ex_req->set_param( 'poll_secret', $init_data['poll_secret'] );
		$ex_req->set_param( 'code', $exchange_code );
		$ex_res = IAQ_Rest_Api::handle_google_oauth_exchange( $ex_req );
		assert( ! is_wp_error( $ex_res ), 'Completed Google OAuth exchange returned error' );
		$ex_data = $ex_res->get_data();
		assert( ! empty( $ex_data['token'] ) && 'completed' === $ex_data['status'], 'Google OAuth exchange missing Bearer token' );

		$_SERVER['HTTP_AUTHORIZATION'] = 'Bearer ' . $ex_data['token'];
		assert( IAQ_Rest_Api::determine_current_user_from_bearer_token( false ) === (int) $ex_data['user']['id'], 'Bearer token issued via Google OAuth failed authentication middleware' );
		unset( $_SERVER['HTTP_AUTHORIZATION'] );

		// Replay must fail (one-time transient deleted).
		$replay_res = IAQ_Rest_Api::handle_google_oauth_exchange( $ex_req );
		assert( is_wp_error( $replay_res ) && 'oauth_session_expired' === $replay_res->get_error_code(), 'Google OAuth session was replayable after completion!' );

		// 6. Verify public Google OAuth config endpoint never exposes client_secret.
		$pub_cfg = IAQ_Rest_Api::get_public_google_oauth_config()->get_data();
		assert( ! empty( $pub_cfg['enabled'] ) && ! empty( $pub_cfg['native_enabled'] ) && ! empty( $pub_cfg['web_fallback'] ), 'Public Google OAuth config flags mismatch' );
		assert( 'test-client-id.apps.googleusercontent.com' === $pub_cfg['web_client_id'], 'Public Google OAuth config client_id mismatch' );
		assert( ! array_key_exists( 'client_secret', $pub_cfg ), 'Security violation: client_secret exposed in public Google OAuth config!' );

		// 7. Native Google Sign-In: reject mismatched audience, then accept valid ID token and issue Bearer token.
		$bad_token_url = 'https://oauth2.googleapis.com/tokeninfo?id_token=bad-aud-token';
		$mock_wp_http_responses[ $bad_token_url ] = array(
			'response' => array( 'code' => 200 ),
			'body'     => wp_json_encode(
				array(
					'iss'            => 'https://accounts.google.com',
					'aud'            => 'other-app.apps.googleusercontent.com',
					'sub'            => 'google-sub-bad',
					'email'          => 'bad@gmail.com',
					'email_verified' => 'true',
					'exp'            => (string) ( time() + 3600 ),
				)
			),
		);
		$bad_native_req = new WP_REST_Request( 'POST', '/iaq/v1/auth/google/native' );
		$bad_native_req->set_param( 'id_token', 'bad-aud-token' );
		$bad_native_res = IAQ_Rest_Api::handle_google_native_login( $bad_native_req );
		assert( is_wp_error( $bad_native_res ) && 'google_audience_mismatch' === $bad_native_res->get_error_code(), 'Mismatched Google token audience was not rejected' );

		$good_token_url = 'https://oauth2.googleapis.com/tokeninfo?id_token=valid-native-id-token';
		$mock_wp_http_responses[ $good_token_url ] = array(
			'response' => array( 'code' => 200 ),
			'body'     => wp_json_encode(
				array(
					'iss'            => 'https://accounts.google.com',
					'aud'            => 'test-client-id.apps.googleusercontent.com',
					'sub'            => 'google-sub-native-1',
					'email'          => 'student1@indianagriexam.com',
					'email_verified' => 'true',
					'name'           => 'Student One',
					'given_name'     => 'Student',
					'family_name'    => 'One',
					'exp'            => (string) ( time() + 3600 ),
				)
			),
		);
		$native_req = new WP_REST_Request( 'POST', '/iaq/v1/auth/google/native' );
		$native_req->set_param( 'id_token', 'valid-native-id-token' );
		$native_res = IAQ_Rest_Api::handle_google_native_login( $native_req );
		assert( ! is_wp_error( $native_res ), 'Valid Native Google Sign-In returned WP_Error' );
		$native_data = $native_res->get_data();
		assert( ! empty( $native_data['token'] ) && 'google_native' === $native_data['auth_method'], 'Native Google Sign-In did not issue token cleanly' );

		$_SERVER['HTTP_AUTHORIZATION'] = 'Bearer ' . $native_data['token'];
		assert( IAQ_Rest_Api::determine_current_user_from_bearer_token( false ) === (int) $native_data['user']['id'], 'Native Google Bearer token failed authentication middleware' );
		unset( $_SERVER['HTTP_AUTHORIZATION'] );

		echo "  [PASS] Native + Browser Google OAuth 2.0 flow (config, ID token verification, callback deep-link, user sync, one-time token exchange) verified\n";
	}
}
