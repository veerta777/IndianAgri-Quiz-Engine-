<?php
/**
 * Defensive Security Audit Verification Tests.
 * Runs locally against Mock_WPDB / WordPress stubs — never touches the live site.
 */

require_once __DIR__ . '/bootstrap.php';

$pass = 0;
$fail = 0;

function sec_assert( $condition, $label ) {
	global $pass, $fail;
	if ( $condition ) {
		echo "[PASS] {$label}\n";
		$pass++;
	} else {
		echo "[FAIL] {$label}\n";
		$fail++;
	}
}

echo "\n=== Running Defensive Security Verification Tests ===\n\n";

// 1. Privilege escalation check: manage_iaq_quizzes must NOT grant manage_options.
$admin_ctrl = new IAQ_Admin();
$non_admin_user = (object) array( 'ID' => 999, 'roles' => array( 'editor' ) );
$caps_in = array( 'manage_iaq_quizzes' => true );
$caps_out = $admin_ctrl->filter_admin_capabilities( $caps_in, array( 'manage_options' ), array(), $non_admin_user );
sec_assert( empty( $caps_out['manage_options'] ), 'manage_iaq_quizzes does NOT escalate to manage_options' );

$real_admin = (object) array( 'ID' => 1, 'roles' => array( 'administrator' ) );
$admin_caps = $admin_ctrl->filter_admin_capabilities( array( 'manage_options' => true ), array( 'manage_iaq_quizzes' ), array(), $real_admin );
sec_assert( ! empty( $admin_caps['manage_iaq_quizzes'] ), 'administrator / manage_options still receives manage_iaq_quizzes' );

// 2. Forgot-password response message must be identical for existing vs non-existing users.
$req_missing = new WP_REST_Request( 'POST', '/iaq/v1/auth/forgot-password' );
$req_missing->set_param( 'user_login', 'nonexistent_student_xyz@example.com' );
$res_missing = IAQ_Rest_Api::handle_forgot_password( $req_missing );
$msg_missing = is_object( $res_missing ) && method_exists( $res_missing, 'get_data' ) ? ( $res_missing->get_data()['message'] ?? '' ) : '';

$GLOBALS['mock_users'][77] = (object) array(
	'ID'           => 77,
	'user_login'   => 'sec_test_student',
	'user_email'   => 'sec_test_student@example.com',
	'display_name' => 'Sec Test Student',
);
$req_exists = new WP_REST_Request( 'POST', '/iaq/v1/auth/forgot-password' );
$req_exists->set_param( 'user_login', 'sec_test_student@example.com' );
$res_exists = IAQ_Rest_Api::handle_forgot_password( $req_exists );
$msg_exists = is_object( $res_exists ) && method_exists( $res_exists, 'get_data' ) ? ( $res_exists->get_data()['message'] ?? '' ) : '';
sec_assert( $msg_missing !== '' && $msg_missing === $msg_exists, 'forgot-password returns uniform message (prevents account enumeration)' );

// 3. Rate limiting triggers HTTP 429 after threshold.
$_SERVER['REMOTE_ADDR'] = '198.51.100.42';
$rl_blocked = false;
for ( $i = 0; $i < 15; $i++ ) {
	$r = IAQ_Rest_Api::check_auth_rate_limit( 'login', 'ratelimit_user', 5, 600 );
	if ( is_wp_error( $r ) && 'rate_limited' === $r->get_error_code() ) {
		$rl_blocked = true;
		break;
	}
}
sec_assert( $rl_blocked, 'auth rate limiter blocks excessive attempts with WP_Error rate_limited' );

// 4. Registration rejects weak passwords (< 8 characters).
update_option( 'users_can_register', 1 );
$req_weak = new WP_REST_Request( 'POST', '/iaq/v1/auth/register' );
$req_weak->set_param( 'username', 'weak_pwd_student' );
$req_weak->set_param( 'email', 'weak_pwd_student@example.com' );
$req_weak->set_param( 'password', '12345' );
$res_weak = IAQ_Rest_Api::handle_register( $req_weak );
sec_assert( is_wp_error( $res_weak ) && 'weak_password' === $res_weak->get_error_code(), 'REST register rejects passwords shorter than 8 characters' );

// 5. Google OAuth exchange rejects missing exchange code when exchange_code_hash is set.
$poll_secret = 'test_poll_secret_123456';
$state       = 'sec_oauth_sess_1';
$t_key_ref   = new ReflectionMethod( 'IAQ_Rest_Api', 'google_oauth_transient_key' );
$t_key_ref->setAccessible( true );
$oauth_t_key = $t_key_ref->invoke( null, $state );
set_transient(
	$oauth_t_key,
	array(
		'status'             => 'ready',
		'user_id'            => 77,
		'poll_secret_hash'   => hash( 'sha256', $poll_secret ),
		'exchange_code_hash' => hash( 'sha256', 'expected_code_abc' ),
	),
	300
);
$req_oauth = new WP_REST_Request( 'POST', '/iaq/v1/auth/google/exchange' );
$req_oauth->set_param( 'state', $state );
$req_oauth->set_param( 'poll_secret', $poll_secret );
$req_oauth->set_param( 'code', '' );
$res_oauth = IAQ_Rest_Api::handle_google_oauth_exchange( $req_oauth );
sec_assert( is_wp_error( $res_oauth ) && 'invalid_exchange_code' === $res_oauth->get_error_code(), 'Google OAuth exchange rejects omitted code when exchange_code_hash is present' );

// 6. Mock test questions catalog MUST NOT leak correct_option / explanation / demo_answer.
global $wpdb;
$q_table = IAQ_Database::get_table_name( 'questions' );
$quiz_table = IAQ_Database::get_table_name( 'quizzes' );
$qq_table = IAQ_Database::get_table_name( 'quiz_questions' );

$q_id = IAQ_Question_Bank::save_question( array(
	'question_text'  => 'What is the botanical name of wheat?',
	'option_a'       => 'Triticum aestivum',
	'option_b'       => 'Oryza sativa',
	'option_c'       => 'Zea mays',
	'option_d'       => 'Hordeum vulgare',
	'correct_option' => 'A',
	'explanation'    => 'SECRET EXPLANATION FOR MOCK TEST',
	'marks'          => 1.0,
	'negative_marks' => 0.25,
	'status'         => 'active',
) );
$mock_quiz_id = IAQ_Quiz_Builder::save_quiz( array(
	'title'             => 'Security Audit Free Mock Test',
	'quiz_type'         => 'mock',
	'access_type'       => 'free',
	'status'            => 'published',
	'duration_minutes'  => 30,
	'shuffle_questions' => 0,
	'shuffle_options'   => 0,
) );
IAQ_Quiz_Builder::assign_questions_to_quiz( $mock_quiz_id, array( $q_id ) );

$req_mock = new WP_REST_Request( 'GET', '/iaq/v1/quiz/' . $mock_quiz_id . '/questions' );
$req_mock->set_param( 'id', $mock_quiz_id );
$res_mock = IAQ_Rest_Api::get_quiz_questions_catalog( $req_mock );
$mock_data = is_object( $res_mock ) && method_exists( $res_mock, 'get_data' ) ? $res_mock->get_data() : array();
$first_q = $mock_data['questions'][0] ?? array();
sec_assert(
	! empty( $first_q )
	&& ! isset( $first_q['correct_option'] )
	&& ! isset( $first_q['explanation'] )
	&& ! isset( $first_q['demo_answer'] )
	&& ! isset( $first_q['demo_explanation'] )
	&& ! isset( $first_q['immediate_feedback'] ),
	'Mock test /questions catalog strips correct_option, explanation, demo_answer, and immediate_feedback'
);

// 7. Practice set questions catalog STILL exposes immediate_feedback (backward compatibility).
$prac_quiz_id = IAQ_Quiz_Builder::save_quiz( array(
	'title'             => 'Security Audit Practice Set',
	'quiz_type'         => 'practice',
	'access_type'       => 'free',
	'status'            => 'published',
	'duration_minutes'  => 0,
	'shuffle_questions' => 0,
	'shuffle_options'   => 0,
) );
IAQ_Quiz_Builder::assign_questions_to_quiz( $prac_quiz_id, array( $q_id ) );
$req_prac = new WP_REST_Request( 'GET', '/iaq/v1/quiz/' . $prac_quiz_id . '/questions' );
$req_prac->set_param( 'id', $prac_quiz_id );
$res_prac = IAQ_Rest_Api::get_quiz_questions_catalog( $req_prac );
$prac_data = is_object( $res_prac ) && method_exists( $res_prac, 'get_data' ) ? $res_prac->get_data() : array();
$first_pq = $prac_data['questions'][0] ?? array();
sec_assert(
	isset( $first_pq['correct_option'] ) && 'A' === $first_pq['correct_option'] && isset( $first_pq['immediate_feedback'] ),
	'Practice set /questions catalog retains immediate feedback for backward compatibility'
);

// 8. Demo start endpoint MUST NOT expose answer key on Mock Tests.
$req_demo = new WP_REST_Request( 'POST', '/iaq/v1/quiz/' . $mock_quiz_id . '/start' );
$req_demo->set_param( 'id', $mock_quiz_id );
$req_demo->set_param( 'demo_mode', 1 );
$res_demo = IAQ_Rest_Api::start_or_resume_quiz_attempt( $req_demo );
$demo_data = is_object( $res_demo ) && method_exists( $res_demo, 'get_data' ) ? $res_demo->get_data() : array();
$first_dq = $demo_data['questions'][0] ?? array();
sec_assert(
	! empty( $first_dq ) && ! isset( $first_dq['immediate_feedback'] ) && empty( $demo_data['is_immediate'] ),
	'Mock test demo /start does NOT leak immediate_feedback answer keys'
);

echo "\n=== Security Verification Summary: {$pass} passed, {$fail} failed ===\n";
exit( $fail > 0 ? 1 : 0 );
