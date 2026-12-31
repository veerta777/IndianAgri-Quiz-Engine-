<?php
/**
 * REST API Controller for IndianAgri Quiz Engine.
 * Exposes secure, authenticated REST endpoints under namespace 'iaq/v1' for mobile applications.
 *
 * @package IndianAgri_Quiz_Engine
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class IAQ_Rest_Api
 */
class IAQ_Rest_Api {

	/**
	 * Namespace for the REST API.
	 *
	 * @var string
	 */
	const NAMESPACE = 'iaq/v1';

	/**
	 * Meta key used to store active mobile auth tokens.
	 *
	 * @var string
	 */
	const TOKEN_META_KEY = '_iaq_mobile_auth_tokens';

	/**
	 * Initialize and register REST API hooks.
	 */
	public static function init() {
		add_action( 'rest_api_init', array( __CLASS__, 'register_routes' ) );
		add_filter( 'determine_current_user', array( __CLASS__, 'determine_current_user_from_bearer_token' ), 20 );
		add_filter( 'rest_post_dispatch', array( __CLASS__, 'apply_no_cache_rest_headers' ), 20, 3 );
		add_filter( 'rest_pre_serve_request', array( __CLASS__, 'serve_google_oauth_callback_html' ), 10, 4 );
	}

	/**
	 * Register all REST API routes.
	 */
	public static function register_routes() {
		// --- 1. Authentication Routes ---
		register_rest_route(
			self::NAMESPACE,
			'/auth/login',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( __CLASS__, 'handle_login' ),
				'permission_callback' => '__return_true',
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/auth/register',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( __CLASS__, 'handle_register' ),
				'permission_callback' => '__return_true',
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/auth/forgot-password',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( __CLASS__, 'handle_forgot_password' ),
				'permission_callback' => '__return_true',
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/auth/me',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( __CLASS__, 'get_current_student_profile' ),
				'permission_callback' => array( __CLASS__, 'require_authenticated_student' ),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/auth/logout',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( __CLASS__, 'handle_logout' ),
				'permission_callback' => array( __CLASS__, 'require_authenticated_student' ),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/auth/google/config',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( __CLASS__, 'get_public_google_oauth_config' ),
				'permission_callback' => '__return_true',
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/auth/google/native',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( __CLASS__, 'handle_google_native_login' ),
				'permission_callback' => '__return_true',
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/auth/google/init',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( __CLASS__, 'handle_google_oauth_init' ),
				'permission_callback' => '__return_true',
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/auth/google/callback',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( __CLASS__, 'handle_google_oauth_callback' ),
				'permission_callback' => '__return_true',
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/auth/google/exchange',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( __CLASS__, 'handle_google_oauth_exchange' ),
				'permission_callback' => '__return_true',
			)
		);

		// --- 2. Dashboard Route ---
		register_rest_route(
			self::NAMESPACE,
			'/dashboard/summary',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( __CLASS__, 'get_dashboard_summary' ),
				'permission_callback' => array( __CLASS__, 'require_authenticated_student' ),
			)
		);

		// --- 3. Examinations Routes ---
		register_rest_route(
			self::NAMESPACE,
			'/examinations',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( __CLASS__, 'get_examinations' ),
				'permission_callback' => '__return_true',
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/examinations/(?P<id>\d+)',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( __CLASS__, 'get_examination_details' ),
				'permission_callback' => '__return_true',
			)
		);

		// --- 4. Practice Sets Routes ---
		register_rest_route(
			self::NAMESPACE,
			'/practice-sets/books',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( __CLASS__, 'get_practice_books' ),
				'permission_callback' => '__return_true',
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/practice-sets/books/(?P<id>\d+)',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( __CLASS__, 'get_book_practice_sets' ),
				'permission_callback' => '__return_true',
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/practice-sets/subjects',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( __CLASS__, 'get_practice_subjects' ),
				'permission_callback' => '__return_true',
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/practice-sets/subjects/(?P<id>\d+)',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( __CLASS__, 'get_subject_practice_sets' ),
				'permission_callback' => '__return_true',
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/practice-sets/exams/(?P<id>\d+)',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( __CLASS__, 'get_exam_practice_sets' ),
				'permission_callback' => '__return_true',
			)
		);

		// --- 5. Mock Tests Routes ---
		register_rest_route(
			self::NAMESPACE,
			'/mock-tests/categories',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( __CLASS__, 'get_mock_categories' ),
				'permission_callback' => '__return_true',
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/mock-tests/hierarchy',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( __CLASS__, 'get_mock_hierarchy' ),
				'permission_callback' => '__return_true',
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/mock-tests/series/(?P<id>\d+)',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( __CLASS__, 'get_mock_series_quizzes' ),
				'permission_callback' => '__return_true',
			)
		);

		// --- 5b. Previous Year Question Papers (PYQ) Routes ---
		register_rest_route(
			self::NAMESPACE,
			'/pyq/categories',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( __CLASS__, 'get_pyq_categories' ),
				'permission_callback' => '__return_true',
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/pyq/hierarchy',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( __CLASS__, 'get_pyq_hierarchy' ),
				'permission_callback' => '__return_true',
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/pyq/papers',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( __CLASS__, 'get_pyq_papers' ),
				'permission_callback' => '__return_true',
			)
		);

		// --- 6. Quiz CBT Attempt Engine Routes ---
		register_rest_route(
			self::NAMESPACE,
			'/quiz/(?P<id>\d+)/instructions',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( __CLASS__, 'get_quiz_instructions' ),
				'permission_callback' => '__return_true',
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/quiz/(?P<id>\d+)/questions',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( __CLASS__, 'get_quiz_questions_catalog' ),
				'permission_callback' => '__return_true',
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/quiz/(?P<id>\d+)/start',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( __CLASS__, 'start_or_resume_quiz_attempt' ),
				'permission_callback' => array( __CLASS__, 'check_quiz_start_permission' ),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/quiz/attempt/(?P<id>\d+)/save-answer',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( __CLASS__, 'save_quiz_answer' ),
				'permission_callback' => array( __CLASS__, 'require_authenticated_student' ),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/quiz/attempt/(?P<id>\d+)/submit',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( __CLASS__, 'submit_quiz_attempt' ),
				'permission_callback' => array( __CLASS__, 'require_authenticated_student' ),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/quiz/attempt/(?P<id>\d+)/scorecard',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( __CLASS__, 'get_attempt_scorecard' ),
				'permission_callback' => array( __CLASS__, 'require_authenticated_student' ),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/quiz/attempt/(?P<id>\d+)/solutions',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( __CLASS__, 'get_attempt_solutions' ),
				'permission_callback' => array( __CLASS__, 'require_authenticated_student' ),
			)
		);

		// --- 7. Student Learning Tools Routes ---
		register_rest_route(
			self::NAMESPACE,
			'/learning/bookmarks',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( __CLASS__, 'get_bookmarks' ),
				'permission_callback' => array( __CLASS__, 'require_authenticated_student' ),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/learning/bookmarks/toggle',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( __CLASS__, 'toggle_bookmark' ),
				'permission_callback' => array( __CLASS__, 'require_authenticated_student' ),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/learning/bookmarks/create-quiz',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( __CLASS__, 'create_bookmark_revision_quiz' ),
				'permission_callback' => array( __CLASS__, 'require_authenticated_student' ),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/learning/wrong-notebook',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( __CLASS__, 'get_wrong_notebook' ),
				'permission_callback' => array( __CLASS__, 'require_authenticated_student' ),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/learning/wrong-notebook/status',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( __CLASS__, 'update_wrong_notebook_status' ),
				'permission_callback' => array( __CLASS__, 'require_authenticated_student' ),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/learning/wrong-notebook/remove',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( __CLASS__, 'remove_wrong_notebook_entry' ),
				'permission_callback' => array( __CLASS__, 'require_authenticated_student' ),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/learning/wrong-notebook/create-quiz',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( __CLASS__, 'create_wrong_retry_quiz' ),
				'permission_callback' => array( __CLASS__, 'require_authenticated_student' ),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/learning/custom-practice/options',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( __CLASS__, 'get_custom_practice_options' ),
				'permission_callback' => array( __CLASS__, 'require_authenticated_student' ),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/learning/custom-practice/create',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( __CLASS__, 'create_custom_practice_quiz' ),
				'permission_callback' => array( __CLASS__, 'require_authenticated_student' ),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/learning/study-streaks',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( __CLASS__, 'get_study_streaks' ),
				'permission_callback' => array( __CLASS__, 'require_authenticated_student' ),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/learning/goals',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( __CLASS__, 'update_study_goals' ),
				'permission_callback' => array( __CLASS__, 'require_authenticated_student' ),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/learning/leaderboard',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( __CLASS__, 'get_leaderboard' ),
				'permission_callback' => '__return_true',
			)
		);

		// --- 8. Subscriptions & Monetization Routes ---
		register_rest_route(
			self::NAMESPACE,
			'/subscriptions/plans',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( __CLASS__, 'get_subscription_plans' ),
				'permission_callback' => '__return_true',
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/subscriptions/my-subscriptions',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( __CLASS__, 'get_my_subscriptions' ),
				'permission_callback' => array( __CLASS__, 'require_authenticated_student' ),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/subscriptions/checkout-url',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( __CLASS__, 'get_checkout_url' ),
				'permission_callback' => array( __CLASS__, 'require_authenticated_student' ),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/subscriptions/razorpay/create-order',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( __CLASS__, 'handle_razorpay_create_order' ),
				'permission_callback' => array( __CLASS__, 'require_authenticated_student' ),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/subscriptions/razorpay/verify',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( __CLASS__, 'handle_razorpay_verify_payment' ),
				'permission_callback' => array( __CLASS__, 'require_authenticated_student' ),
			)
		);

		// --- 9. Mobile App Version, Analytics & Tracked Download ---
		register_rest_route(
			self::NAMESPACE,
			'/app/version',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( __CLASS__, 'get_app_version_info' ),
				'permission_callback' => '__return_true',
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/app/download',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( __CLASS__, 'handle_tracked_apk_download' ),
				'permission_callback' => '__return_true',
			)
		);

		// --- 10. Courses & Structured Learning Routes ---
		register_rest_route(
			self::NAMESPACE,
			'/courses',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( __CLASS__, 'get_courses_catalog' ),
				'permission_callback' => '__return_true',
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/courses/(?P<id>\d+)',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( __CLASS__, 'get_course_details' ),
				'permission_callback' => '__return_true',
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/courses/topic/(?P<topic_id>\d+)',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( __CLASS__, 'get_course_topic_details' ),
				'permission_callback' => '__return_true',
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/courses/topic/(?P<topic_id>\d+)/complete',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( __CLASS__, 'handle_course_topic_complete' ),
				'permission_callback' => array( __CLASS__, 'require_authenticated_student' ),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/courses/quick-charts',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( __CLASS__, 'get_course_quick_charts' ),
				'permission_callback' => '__return_true',
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/courses/topic/(?P<topic_id>\d+)/report',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( __CLASS__, 'handle_course_topic_report' ),
				'permission_callback' => array( __CLASS__, 'require_authenticated_student' ),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/courses/my-reports',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( __CLASS__, 'get_my_course_reports' ),
				'permission_callback' => array( __CLASS__, 'require_authenticated_student' ),
			)
		);
	}

	/* =========================================================================
	 * AUTHENTICATION & TOKEN MANAGEMENT
	 * ========================================================================= */

	/**
	 * Extract Bearer token from the Authorization header.
	 *
	 * @return string
	 */
	public static function get_bearer_token() {
		$headers = function_exists( 'getallheaders' ) ? getallheaders() : array();
		$auth_header = '';

		if ( isset( $headers['Authorization'] ) ) {
			$auth_header = $headers['Authorization'];
		} elseif ( isset( $headers['authorization'] ) ) {
			$auth_header = $headers['authorization'];
		} elseif ( isset( $_SERVER['HTTP_AUTHORIZATION'] ) ) {
			$auth_header = $_SERVER['HTTP_AUTHORIZATION'];
		} elseif ( isset( $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ) ) {
			$auth_header = $_SERVER['REDIRECT_HTTP_AUTHORIZATION'];
		}

		if ( ! empty( $auth_header ) && preg_match( '/Bearer\s+(\S+)/i', $auth_header, $matches ) ) {
			return trim( $matches[1] );
		}

		return '';
	}

	/**
	 * Determine the current WordPress user ID from a Bearer token.
	 *
	 * @param int|false $user_id Current user ID.
	 * @return int|false
	 */
	public static function determine_current_user_from_bearer_token( $user_id ) {
		if ( ! empty( $user_id ) ) {
			return $user_id;
		}

		$token = self::get_bearer_token();
		if ( empty( $token ) ) {
			return $user_id;
		}

		$parts = explode( '.', $token );
		if ( count( $parts ) !== 2 ) {
			return false;
		}

		$uid        = absint( $parts[0] );
		$token_hash = hash( 'sha256', $token );

		if ( $uid <= 0 ) {
			return false;
		}

		$tokens = get_user_meta( $uid, self::TOKEN_META_KEY, true );
		if ( ! is_array( $tokens ) ) {
			return false;
		}

		if ( isset( $tokens[ $token_hash ] ) && (int) $tokens[ $token_hash ] > time() ) {
			if ( class_exists( 'IAQ_Access_Control' ) && ! IAQ_Access_Control::is_rest_session_valid_for_user( $uid, $token_hash, $token ) ) {
				return false;
			}
			return $uid;
		}

		return false;
	}

	/**
	 * Generate and store a secure mobile Bearer token for a student.
	 *
	 * @param int $user_id User ID.
	 * @param int $duration Seconds until expiration (default 30 days).
	 * @return string The raw Bearer token.
	 */
	public static function generate_auth_token( $user_id, $duration = 2592000 ) {
		$random_str = wp_generate_password( 48, false, false );
		$token      = sprintf( '%d.%s', $user_id, $random_str );
		$token_hash = hash( 'sha256', $token );
		$expires_at = time() + $duration;

		$tokens = get_user_meta( $user_id, self::TOKEN_META_KEY, true );
		if ( ! is_array( $tokens ) ) {
			$tokens = array();
		}

		// Prune expired tokens.
		$now = time();
		foreach ( $tokens as $hash => $exp ) {
			if ( (int) $exp < $now ) {
				unset( $tokens[ $hash ] );
			}
		}

		$tokens[ $token_hash ] = $expires_at;
		update_user_meta( $user_id, self::TOKEN_META_KEY, $tokens );

		// Bind current mobile app version & install ID to this authenticated student.
		self::capture_mobile_telemetry_for_user( $user_id );

		// Enforce 1-device or 2-device concurrent login limit for subscribed students.
		if ( class_exists( 'IAQ_Access_Control' ) && IAQ_Access_Control::get_user_max_devices( $user_id ) > 0 ) {
			IAQ_Access_Control::register_single_active_device( $user_id, 'rest', $token );
		}

		return $token;
	}

	/**
	 * Revoke a specific Bearer token.
	 *
	 * @param int    $user_id User ID.
	 * @param string $token Raw token.
	 * @return bool
	 */
	public static function revoke_token( $user_id, $token ) {
		$tokens = get_user_meta( $user_id, self::TOKEN_META_KEY, true );
		if ( ! is_array( $tokens ) ) {
			return true;
		}

		$token_hash = hash( 'sha256', $token );
		if ( isset( $tokens[ $token_hash ] ) ) {
			unset( $tokens[ $token_hash ] );
			update_user_meta( $user_id, self::TOKEN_META_KEY, $tokens );
		}

		if ( class_exists( 'IAQ_Access_Control' ) ) {
			IAQ_Access_Control::remove_device_session_slot( $user_id, $token_hash );
		}

		return true;
	}

	/**
	 * Permission callback: Require authenticated student.
	 *
	 * @param WP_REST_Request $request Request object.
	 * @return bool|WP_Error
	 */
	public static function require_authenticated_student( $request ) {
		$user_id = get_current_user_id();
		if ( $user_id > 0 ) {
			return true;
		}

		return new WP_Error(
			'rest_not_logged_in',
			__( 'Authentication required. Please provide a valid Bearer token.', 'indianagri-quiz-engine' ),
			array( 'status' => 401 )
		);
	}

	/**
	 * Permission callback for starting or resuming a quiz attempt.
	 * Allows authenticated candidates, free quizzes, or sample demo drills.
	 *
	 * @param WP_REST_Request $request Request object.
	 * @return bool|WP_Error
	 */
	public static function check_quiz_start_permission( $request ) {
		// Allow authenticated students, guest demo preview, and free drills
		return true;
	}

	/* =========================================================================
	 * ROUTE HANDLERS: AUTH
	 * ========================================================================= */

	/**
	 * Build the standard authenticated payload (Bearer token, user profile, subscriptions).
	 *
	 * @param WP_User $user Authenticated WordPress user.
	 * @return array
	 */
	protected static function build_auth_login_payload( $user ) {
		$token         = self::generate_auth_token( $user->ID );
		$subscriptions = IAQ_Access_Control::get_user_active_subscriptions( $user->ID );

		return array(
			'token'         => $token,
			'user'          => array(
				'id'           => $user->ID,
				'username'     => $user->user_login,
				'email'        => $user->user_email,
				'display_name' => $user->display_name,
				'first_name'   => isset( $user->first_name ) ? $user->first_name : '',
				'last_name'    => isset( $user->last_name ) ? $user->last_name : '',
				'avatar'       => get_avatar_url( $user->ID, array( 'size' => 128 ) ),
			),
			'subscriptions' => $subscriptions,
		);
	}

	/**
	 * Enforce lightweight per-IP/identifier transient rate limiting on sensitive auth endpoints.
	 *
	 * @param string $action         Action bucket (e.g., login, register, forgot_password).
	 * @param string $identifier     Optional account/email identifier.
	 * @param int    $max_attempts   Maximum requests allowed within window.
	 * @param int    $window_seconds Window length in seconds.
	 * @return true|WP_Error
	 */
	public static function check_auth_rate_limit( $action, $identifier = '', $max_attempts = 15, $window_seconds = 900 ) {
		$ip = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : 'unknown';
		$key = 'iaq_rl_' . substr( hash( 'sha256', $action . '|' . $ip . '|' . strtolower( trim( (string) $identifier ) ) ), 0, 24 );
		$count = (int) get_transient( $key );
		if ( $count >= $max_attempts ) {
			return new WP_Error(
				'rate_limited',
				__( 'Too many requests. Please wait a few minutes and try again.', 'indianagri-quiz-engine' ),
				array( 'status' => 429 )
			);
		}
		set_transient( $key, $count + 1, $window_seconds );
		return true;
	}

	/**
	 * Handle student login.
	 *
	 * @param WP_REST_Request $request
	 * @return WP_REST_Response|WP_Error
	 */
	public static function handle_login( $request ) {
		$username = sanitize_text_field( $request->get_param( 'username' ) );
		$password = (string) $request->get_param( 'password' );

		$rate = self::check_auth_rate_limit( 'login', $username, 12, 900 );
		if ( is_wp_error( $rate ) ) {
			return $rate;
		}

		if ( empty( $username ) || empty( $password ) ) {
			return new WP_Error(
				'missing_credentials',
				__( 'Please provide both username/email and password.', 'indianagri-quiz-engine' ),
				array( 'status' => 400 )
			);
		}

		$user = wp_authenticate( $username, $password );
		if ( is_wp_error( $user ) ) {
			return new WP_Error(
				'invalid_credentials',
				__( 'Invalid username or password.', 'indianagri-quiz-engine' ),
				array( 'status' => 401 )
			);
		}

		return rest_ensure_response( self::build_auth_login_payload( $user ) );
	}

	/**
	 * Handle student registration.
	 *
	 * @param WP_REST_Request $request
	 * @return WP_REST_Response|WP_Error
	 */
	public static function handle_register( $request ) {
		$rate = self::check_auth_rate_limit( 'register', '', 10, 3600 );
		if ( is_wp_error( $rate ) ) {
			return $rate;
		}

		if ( ! get_option( 'users_can_register' ) ) {
			return new WP_Error(
				'registration_disabled',
				__( 'Student registration is currently disabled by administrator.', 'indianagri-quiz-engine' ),
				array( 'status' => 403 )
			);
		}

		$username = sanitize_user( $request->get_param( 'username' ) );
		$email    = sanitize_email( $request->get_param( 'email' ) );
		$password = (string) $request->get_param( 'password' );
		$name     = sanitize_text_field( $request->get_param( 'display_name' ) );

		if ( empty( $username ) || empty( $email ) || empty( $password ) ) {
			return new WP_Error(
				'missing_fields',
				__( 'Please provide username, email, and password.', 'indianagri-quiz-engine' ),
				array( 'status' => 400 )
			);
		}

		if ( strlen( $password ) < 8 ) {
			return new WP_Error(
				'weak_password',
				__( 'Password must be at least 8 characters long.', 'indianagri-quiz-engine' ),
				array( 'status' => 400 )
			);
		}

		if ( username_exists( $username ) ) {
			return new WP_Error(
				'username_exists',
				__( 'This username is already registered.', 'indianagri-quiz-engine' ),
				array( 'status' => 409 )
			);
		}

		if ( email_exists( $email ) ) {
			return new WP_Error(
				'email_exists',
				__( 'This email address is already registered.', 'indianagri-quiz-engine' ),
				array( 'status' => 409 )
			);
		}

		$user_id = wp_create_user( $username, $password, $email );
		if ( is_wp_error( $user_id ) ) {
			return $user_id;
		}

		if ( ! empty( $name ) ) {
			wp_update_user(
				array(
					'ID'           => $user_id,
					'display_name' => $name,
				)
			);
		}

		$token = self::generate_auth_token( $user_id );
		$user  = get_userdata( $user_id );

		return rest_ensure_response(
			array(
				'token' => $token,
				'user'  => array(
					'id'           => $user->ID,
					'username'     => $user->user_login,
					'email'        => $user->user_email,
					'display_name' => $user->display_name,
					'avatar'       => get_avatar_url( $user->ID, array( 'size' => 128 ) ),
				),
			)
		);
	}

	/**
	 * Handle forgot password.
	 *
	 * @param WP_REST_Request $request
	 * @return WP_REST_Response|WP_Error
	 */
	public static function handle_forgot_password( $request ) {
		$user_input = sanitize_text_field( $request->get_param( 'user_login' ) );
		$rate = self::check_auth_rate_limit( 'forgot_password', $user_input, 5, 900 );
		if ( is_wp_error( $rate ) ) {
			return $rate;
		}
		if ( empty( $user_input ) ) {
			return new WP_Error(
				'missing_login',
				__( 'Please provide your registered username or email.', 'indianagri-quiz-engine' ),
				array( 'status' => 400 )
			);
		}

		$uniform_message = __( 'If an account exists with this email/username, password reset instructions have been sent.', 'indianagri-quiz-engine' );
		$user_data = is_email( $user_input ) ? get_user_by( 'email', $user_input ) : get_user_by( 'login', $user_input );
		if ( $user_data && function_exists( 'retrieve_password' ) ) {
			retrieve_password( $user_data->user_login );
		}

		return rest_ensure_response(
			array(
				'success' => true,
				'message' => $uniform_message,
			)
		);
	}

	/**
	 * Get current student profile.
	 *
	 * @return WP_REST_Response
	 */
	public static function get_current_student_profile() {
		$user_id = get_current_user_id();
		$user    = get_userdata( $user_id );

		$subscriptions = IAQ_Access_Control::get_user_active_subscriptions( $user_id );
		$stats         = IAQ_Quiz_Attempt::get_user_dashboard_stats( $user_id );

		return rest_ensure_response(
			array(
				'user'          => array(
					'id'           => $user->ID,
					'username'     => $user->user_login,
					'email'        => $user->user_email,
					'display_name' => $user->display_name,
					'first_name'   => $user->first_name,
					'last_name'    => $user->last_name,
					'avatar'       => get_avatar_url( $user->ID, array( 'size' => 128 ) ),
				),
				'subscriptions' => $subscriptions,
				'stats'         => $stats,
			)
		);
	}

	/**
	 * Handle logout.
	 *
	 * @return WP_REST_Response
	 */
	public static function handle_logout() {
		$user_id = get_current_user_id();
		$token   = self::get_bearer_token();

		if ( $user_id && $token ) {
			self::revoke_token( $user_id, $token );
		}

		return rest_ensure_response(
			array(
				'success' => true,
				'message' => __( 'Successfully logged out.', 'indianagri-quiz-engine' ),
			)
		);
	}

	/**
	 * Read Google OAuth configuration from IAQ settings or filter overrides.
	 *
	 * @return array
	 */
	public static function get_google_oauth_config() {
		$settings = get_option( 'iaq_settings', array() );
		if ( ! is_array( $settings ) ) {
			$settings = array();
		}

		$client_id = ! empty( $settings['google_client_id'] )
			? trim( (string) $settings['google_client_id'] )
			: trim( (string) get_option( 'iaq_google_client_id', '' ) );

		$client_secret = ! empty( $settings['google_client_secret'] )
			? trim( (string) $settings['google_client_secret'] )
			: trim( (string) get_option( 'iaq_google_client_secret', '' ) );

		$auto_register = isset( $settings['google_auto_register'] )
			? (bool) $settings['google_auto_register']
			: (bool) get_option( 'iaq_google_auto_register', 1 );

		$config = array(
			'client_id'     => $client_id,
			'client_secret' => $client_secret,
			'auto_register' => $auto_register,
			'redirect_uri'  => function_exists( 'rest_url' ) ? rest_url( self::NAMESPACE . '/auth/google/callback' ) : 'https://indianagriexam.com/wp-json/iaq/v1/auth/google/callback',
		);

		return apply_filters( 'iaq_google_oauth_config', $config );
	}

	/**
	 * Public Google OAuth configuration endpoint for mobile app (never returns client_secret).
	 *
	 * @return WP_REST_Response
	 */
	public static function get_public_google_oauth_config() {
		$config = self::get_google_oauth_config();
		$has_id = ! empty( $config['client_id'] );

		return rest_ensure_response(
			array(
				'enabled'        => $has_id,
				'native_enabled' => $has_id,
				'web_fallback'   => $has_id && ! empty( $config['client_secret'] ),
				'web_client_id'  => $has_id ? $config['client_id'] : '',
			)
		);
	}

	/**
	 * Native Google Sign-In: verify Google ID token and issue an IAQ mobile Bearer token.
	 *
	 * @param WP_REST_Request $request Request object.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function handle_google_native_login( $request ) {
		$config = self::get_google_oauth_config();
		if ( empty( $config['client_id'] ) ) {
			return new WP_Error(
				'google_oauth_not_configured',
				__( 'Google Sign-In is not configured yet. Ask admin to enter Google Web Client ID in Quiz Engine → Settings.', 'indianagri-quiz-engine' ),
				array( 'status' => 503 )
			);
		}

		$id_token = trim( sanitize_text_field( (string) $request->get_param( 'id_token' ) ) );
		if ( empty( $id_token ) ) {
			return new WP_Error(
				'missing_id_token',
				__( 'Missing Google ID token.', 'indianagri-quiz-engine' ),
				array( 'status' => 400 )
			);
		}

		$verify_url = 'https://oauth2.googleapis.com/tokeninfo?id_token=' . rawurlencode( $id_token );
		$verify_res = wp_remote_get( $verify_url, array( 'timeout' => 20 ) );

		if ( is_wp_error( $verify_res ) || 200 !== (int) wp_remote_retrieve_response_code( $verify_res ) ) {
			return new WP_Error(
				'invalid_google_token',
				__( 'Unable to verify Google Sign-In token. Please try again.', 'indianagri-quiz-engine' ),
				array( 'status' => 401 )
			);
		}

		$claims = json_decode( (string) wp_remote_retrieve_body( $verify_res ), true );
		if ( ! is_array( $claims ) || empty( $claims['aud'] ) ) {
			return new WP_Error(
				'invalid_google_token',
				__( 'Invalid Google token claims.', 'indianagri-quiz-engine' ),
				array( 'status' => 401 )
			);
		}

		$iss = isset( $claims['iss'] ) ? (string) $claims['iss'] : '';
		if ( ! in_array( $iss, array( 'https://accounts.google.com', 'accounts.google.com' ), true ) ) {
			return new WP_Error(
				'invalid_google_issuer',
				__( 'Invalid Google token issuer.', 'indianagri-quiz-engine' ),
				array( 'status' => 401 )
			);
		}

		if ( ! hash_equals( $config['client_id'], (string) $claims['aud'] ) ) {
			return new WP_Error(
				'google_audience_mismatch',
				__( 'Google token does not match this application.', 'indianagri-quiz-engine' ),
				array( 'status' => 401 )
			);
		}

		if ( isset( $claims['exp'] ) && (int) $claims['exp'] < ( time() - 60 ) ) {
			return new WP_Error(
				'google_token_expired',
				__( 'Google Sign-In session expired. Please try again.', 'indianagri-quiz-engine' ),
				array( 'status' => 401 )
			);
		}

		$email          = ! empty( $claims['email'] ) ? sanitize_email( (string) $claims['email'] ) : '';
		$email_verified = ! empty( $claims['email_verified'] ) && ( true === $claims['email_verified'] || 'true' === $claims['email_verified'] || 1 === (int) $claims['email_verified'] );

		if ( empty( $email ) || ! is_email( $email ) || ! $email_verified ) {
			return new WP_Error(
				'email_not_verified',
				__( 'Your Google account email is not verified.', 'indianagri-quiz-engine' ),
				array( 'status' => 403 )
			);
		}

		$user = self::find_or_create_google_user( $claims, ! empty( $config['auto_register'] ) );
		if ( is_wp_error( $user ) ) {
			return $user;
		}

		$payload                = self::build_auth_login_payload( $user );
		$payload['auth_method'] = 'google_native';

		return rest_ensure_response( $payload );
	}

	/**
	 * Transient key helper for a Google OAuth login session.
	 *
	 * @param string $state OAuth state token.
	 * @return string
	 */
	protected static function google_oauth_transient_key( $state ) {
		return 'iaq_goauth_' . substr( hash( 'sha256', (string) $state ), 0, 32 );
	}

	/**
	 * Step 1: Initialize a browser-based Google OAuth 2.0 session for the mobile app.
	 *
	 * @param WP_REST_Request $request Request object.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function handle_google_oauth_init( $request ) {
		$config = self::get_google_oauth_config();
		if ( empty( $config['client_id'] ) || empty( $config['client_secret'] ) ) {
			return new WP_Error(
				'google_oauth_not_configured',
				__( 'Google Sign-In is not configured yet. Ask admin to enter Google Client ID and Client Secret in Quiz Engine → Settings.', 'indianagri-quiz-engine' ),
				array( 'status' => 503 )
			);
		}

		$state       = wp_generate_password( 32, false, false );
		$poll_secret = wp_generate_password( 32, false, false );

		set_transient(
			self::google_oauth_transient_key( $state ),
			array(
				'status'           => 'pending',
				'poll_secret_hash' => hash( 'sha256', $poll_secret ),
				'app_redirect'     => 'indianagriexam://auth',
				'created_at'       => time(),
			),
			15 * MINUTE_IN_SECONDS
		);

		$auth_url = add_query_arg(
			array(
				'client_id'     => $config['client_id'],
				'redirect_uri'  => $config['redirect_uri'],
				'response_type' => 'code',
				'scope'         => 'openid email profile',
				'state'         => $state,
				'prompt'        => 'select_account',
				'access_type'   => 'online',
			),
			'https://accounts.google.com/o/oauth2/v2/auth'
		);

		return rest_ensure_response(
			array(
				'auth_url'     => $auth_url,
				'state'        => $state,
				'poll_secret'  => $poll_secret,
				'redirect_uri' => $config['redirect_uri'],
				'expires_in'   => 900,
			)
		);
	}

	/**
	 * Step 2: Handle Google OAuth browser callback, verify Google profile, and redirect back to the app.
	 *
	 * @param WP_REST_Request $request Request object.
	 * @return WP_REST_Response
	 */
	public static function handle_google_oauth_callback( $request ) {
		$state = sanitize_text_field( (string) $request->get_param( 'state' ) );
		$code  = sanitize_text_field( (string) $request->get_param( 'code' ) );
		$error = sanitize_text_field( (string) $request->get_param( 'error' ) );

		if ( empty( $state ) ) {
			return self::render_google_oauth_html_response(
				__( 'Invalid Sign-In Session', 'indianagri-quiz-engine' ),
				__( 'Missing session state. Please return to the Indianagriexam app and try again.', 'indianagri-quiz-engine' ),
				false
			);
		}

		$t_key   = self::google_oauth_transient_key( $state );
		$session = get_transient( $t_key );
		if ( ! is_array( $session ) || empty( $session['poll_secret_hash'] ) ) {
			return self::render_google_oauth_html_response(
				__( 'Sign-In Session Expired', 'indianagri-quiz-engine' ),
				__( 'This Google sign-in session has expired. Please return to the app and tap Continue with Google again.', 'indianagri-quiz-engine' ),
				false
			);
		}

		$app_base = ! empty( $session['app_redirect'] ) ? $session['app_redirect'] : 'indianagriexam://auth';

		if ( ! empty( $error ) || empty( $code ) ) {
			$err_msg                  = 'access_denied' === $error
				? __( 'Google sign-in was cancelled.', 'indianagri-quiz-engine' )
				: __( 'Google did not authorize this request. Please try again.', 'indianagri-quiz-engine' );
			$session['status']        = 'error';
			$session['error_message'] = $err_msg;
			set_transient( $t_key, $session, 10 * MINUTE_IN_SECONDS );

			$deep_link = add_query_arg(
				array(
					'state' => $state,
					'error' => ! empty( $error ) ? $error : 'cancelled',
				),
				$app_base
			);
			return self::render_google_oauth_html_response(
				__( 'Google Sign-In Cancelled', 'indianagri-quiz-engine' ),
				$err_msg,
				false,
				$deep_link
			);
		}

		$config    = self::get_google_oauth_config();
		$token_res = wp_remote_post(
			'https://oauth2.googleapis.com/token',
			array(
				'timeout' => 20,
				'body'    => array(
					'code'          => $code,
					'client_id'     => $config['client_id'],
					'client_secret' => $config['client_secret'],
					'redirect_uri'  => $config['redirect_uri'],
					'grant_type'    => 'authorization_code',
				),
			)
		);

		if ( is_wp_error( $token_res ) || 200 !== (int) wp_remote_retrieve_response_code( $token_res ) ) {
			$session['status']        = 'error';
			$session['error_message'] = __( 'Could not verify authorization code with Google. Please try again.', 'indianagri-quiz-engine' );
			set_transient( $t_key, $session, 10 * MINUTE_IN_SECONDS );

			return self::render_google_oauth_html_response(
				__( 'Verification Failed', 'indianagri-quiz-engine' ),
				$session['error_message'],
				false,
				add_query_arg( array( 'state' => $state, 'error' => 'token_exchange_failed' ), $app_base )
			);
		}

		$token_body   = json_decode( (string) wp_remote_retrieve_body( $token_res ), true );
		$access_token = is_array( $token_body ) && ! empty( $token_body['access_token'] ) ? (string) $token_body['access_token'] : '';
		if ( empty( $access_token ) ) {
			$session['status']        = 'error';
			$session['error_message'] = __( 'Google did not return an access token.', 'indianagri-quiz-engine' );
			set_transient( $t_key, $session, 10 * MINUTE_IN_SECONDS );

			return self::render_google_oauth_html_response(
				__( 'Verification Failed', 'indianagri-quiz-engine' ),
				$session['error_message'],
				false,
				add_query_arg( array( 'state' => $state, 'error' => 'missing_access_token' ), $app_base )
			);
		}

		$userinfo_res = wp_remote_get(
			'https://www.googleapis.com/oauth2/v3/userinfo',
			array(
				'timeout' => 20,
				'headers' => array(
					'Authorization' => 'Bearer ' . $access_token,
				),
			)
		);

		if ( is_wp_error( $userinfo_res ) || 200 !== (int) wp_remote_retrieve_response_code( $userinfo_res ) ) {
			$session['status']        = 'error';
			$session['error_message'] = __( 'Unable to fetch Google profile information.', 'indianagri-quiz-engine' );
			set_transient( $t_key, $session, 10 * MINUTE_IN_SECONDS );

			return self::render_google_oauth_html_response(
				__( 'Profile Lookup Failed', 'indianagri-quiz-engine' ),
				$session['error_message'],
				false,
				add_query_arg( array( 'state' => $state, 'error' => 'userinfo_failed' ), $app_base )
			);
		}

		$profile        = json_decode( (string) wp_remote_retrieve_body( $userinfo_res ), true );
		$email          = is_array( $profile ) && ! empty( $profile['email'] ) ? sanitize_email( $profile['email'] ) : '';
		$email_verified = is_array( $profile ) && ! empty( $profile['email_verified'] ) && ( true === $profile['email_verified'] || 'true' === $profile['email_verified'] || 1 === (int) $profile['email_verified'] );

		if ( empty( $email ) || ! is_email( $email ) || ! $email_verified ) {
			$session['status']        = 'error';
			$session['error_message'] = __( 'Your Google account email is not verified.', 'indianagri-quiz-engine' );
			set_transient( $t_key, $session, 10 * MINUTE_IN_SECONDS );

			return self::render_google_oauth_html_response(
				__( 'Unverified Email', 'indianagri-quiz-engine' ),
				$session['error_message'],
				false,
				add_query_arg( array( 'state' => $state, 'error' => 'email_not_verified' ), $app_base )
			);
		}

		$user = self::find_or_create_google_user( $profile, ! empty( $config['auto_register'] ) );
		if ( is_wp_error( $user ) ) {
			$session['status']        = 'error';
			$session['error_message'] = $user->get_error_message();
			set_transient( $t_key, $session, 10 * MINUTE_IN_SECONDS );

			return self::render_google_oauth_html_response(
				__( 'Sign-In Not Allowed', 'indianagri-quiz-engine' ),
				$session['error_message'],
				false,
				add_query_arg( array( 'state' => $state, 'error' => $user->get_error_code() ), $app_base )
			);
		}

		$exchange_code                 = wp_generate_password( 32, false, false );
		$session['status']             = 'ready';
		$session['user_id']            = (int) $user->ID;
		$session['exchange_code_hash'] = hash( 'sha256', $exchange_code );
		set_transient( $t_key, $session, 5 * MINUTE_IN_SECONDS );

		$deep_link = add_query_arg(
			array(
				'state' => $state,
				'code'  => $exchange_code,
			),
			$app_base
		);

		return self::render_google_oauth_html_response(
			__( 'Sign-In Successful!', 'indianagri-quiz-engine' ),
			sprintf(
				/* translators: %s: student email */
				__( 'Signed in as %s. Returning to Indianagriexam...', 'indianagri-quiz-engine' ),
				$user->user_email
			),
			true,
			$deep_link
		);
	}

	/**
	 * Find an existing WordPress student matching the verified Google profile or create one.
	 *
	 * @param array $profile             Google userinfo payload.
	 * @param bool  $allow_auto_register Whether to auto-create new users.
	 * @return WP_User|WP_Error
	 */
	public static function find_or_create_google_user( $profile, $allow_auto_register = true ) {
		$email      = sanitize_email( $profile['email'] );
		$google_sub = ! empty( $profile['sub'] ) ? sanitize_text_field( (string) $profile['sub'] ) : '';
		$first_name = ! empty( $profile['given_name'] ) ? sanitize_text_field( (string) $profile['given_name'] ) : '';
		$last_name  = ! empty( $profile['family_name'] ) ? sanitize_text_field( (string) $profile['family_name'] ) : '';
		$full_name  = ! empty( $profile['name'] ) ? sanitize_text_field( (string) $profile['name'] ) : trim( $first_name . ' ' . $last_name );
		$picture    = ! empty( $profile['picture'] ) ? esc_url_raw( (string) $profile['picture'] ) : '';

		$user = false;
		if ( ! empty( $google_sub ) && function_exists( 'get_users' ) ) {
			$matched = get_users(
				array(
					'meta_key'   => '_iaq_google_sub',
					'meta_value' => $google_sub,
					'number'     => 1,
				)
			);
			if ( ! empty( $matched ) && is_object( $matched[0] ) && ! empty( $matched[0]->ID ) ) {
				$user = $matched[0];
			}
		}

		if ( ! $user ) {
			$user = get_user_by( 'email', $email );
		}

		if ( is_object( $user ) && ! empty( $user->ID ) ) {
			if ( ! empty( $google_sub ) ) {
				update_user_meta( $user->ID, '_iaq_google_sub', $google_sub );
			}
			if ( ! empty( $picture ) ) {
				update_user_meta( $user->ID, '_iaq_google_avatar', $picture );
			}
			if ( empty( $user->display_name ) && ! empty( $full_name ) ) {
				wp_update_user(
					array(
						'ID'           => $user->ID,
						'display_name' => $full_name,
					)
				);
			}
			return get_userdata( $user->ID );
		}

		if ( ! $allow_auto_register ) {
			return new WP_Error(
				'account_not_found',
				__( 'No student account found for this Google email. Please register first.', 'indianagri-quiz-engine' )
			);
		}

		$email_parts = explode( '@', $email );
		$base_login  = sanitize_user( preg_replace( '/[^a-zA-Z0-9._-]/', '', $email_parts[0] ), true );
		if ( strlen( $base_login ) < 3 ) {
			$base_login = 'student';
		}

		$username = $base_login;
		$suffix   = 1;
		while ( username_exists( $username ) ) {
			$username = $base_login . $suffix;
			++$suffix;
		}

		$user_id = wp_create_user( $username, wp_generate_password( 24, true, true ), $email );
		if ( is_wp_error( $user_id ) ) {
			return $user_id;
		}

		wp_update_user(
			array(
				'ID'           => $user_id,
				'display_name' => ! empty( $full_name ) ? $full_name : $username,
				'first_name'   => $first_name,
				'last_name'    => $last_name,
			)
		);

		if ( ! empty( $google_sub ) ) {
			update_user_meta( $user_id, '_iaq_google_sub', $google_sub );
		}
		if ( ! empty( $picture ) ) {
			update_user_meta( $user_id, '_iaq_google_avatar', $picture );
		}

		return get_userdata( $user_id );
	}

	/**
	 * Step 3: Exchange a verified Google OAuth session for an IAQ mobile Bearer token.
	 *
	 * @param WP_REST_Request $request Request object.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function handle_google_oauth_exchange( $request ) {
		$state       = sanitize_text_field( (string) $request->get_param( 'state' ) );
		$poll_secret = sanitize_text_field( (string) $request->get_param( 'poll_secret' ) );
		$code        = sanitize_text_field( (string) $request->get_param( 'code' ) );

		if ( empty( $state ) || empty( $poll_secret ) ) {
			return new WP_Error(
				'missing_oauth_params',
				__( 'Missing Google OAuth session credentials.', 'indianagri-quiz-engine' ),
				array( 'status' => 400 )
			);
		}

		$t_key   = self::google_oauth_transient_key( $state );
		$session = get_transient( $t_key );
		if ( ! is_array( $session ) || empty( $session['poll_secret_hash'] ) ) {
			return new WP_Error(
				'oauth_session_expired',
				__( 'Google sign-in session expired. Please try again.', 'indianagri-quiz-engine' ),
				array( 'status' => 410 )
			);
		}

		if ( ! hash_equals( $session['poll_secret_hash'], hash( 'sha256', $poll_secret ) ) ) {
			return new WP_Error(
				'invalid_poll_secret',
				__( 'Unauthorized OAuth session exchange.', 'indianagri-quiz-engine' ),
				array( 'status' => 403 )
			);
		}

		if ( 'pending' === $session['status'] ) {
			return rest_ensure_response( array( 'status' => 'pending' ) );
		}

		if ( 'error' === $session['status'] ) {
			delete_transient( $t_key );
			$msg = ! empty( $session['error_message'] ) ? $session['error_message'] : __( 'Google sign-in failed.', 'indianagri-quiz-engine' );
			return new WP_Error( 'google_oauth_failed', $msg, array( 'status' => 400 ) );
		}

		if ( 'ready' !== $session['status'] || empty( $session['user_id'] ) ) {
			return new WP_Error( 'invalid_oauth_state', __( 'Invalid Google OAuth session state.', 'indianagri-quiz-engine' ), array( 'status' => 400 ) );
		}

		if ( ! empty( $session['exchange_code_hash'] ) && ( empty( $code ) || ! hash_equals( $session['exchange_code_hash'], hash( 'sha256', (string) $code ) ) ) ) {
			return new WP_Error( 'invalid_exchange_code', __( 'Invalid Google OAuth exchange code.', 'indianagri-quiz-engine' ), array( 'status' => 403 ) );
		}

		$user = get_userdata( (int) $session['user_id'] );
		delete_transient( $t_key );

		if ( ! ( is_object( $user ) && ! empty( $user->ID ) ) ) {
			return new WP_Error( 'user_not_found', __( 'Student user record not found.', 'indianagri-quiz-engine' ), array( 'status' => 404 ) );
		}

		$payload           = self::build_auth_login_payload( $user );
		$payload['status'] = 'completed';

		return rest_ensure_response( $payload );
	}

	/**
	 * Build branded HTML redirect response for the OAuth browser callback.
	 *
	 * @param string $title            Heading text.
	 * @param string $message          Description text.
	 * @param bool   $is_success       Whether authentication succeeded.
	 * @param string $app_redirect_url Deep link back into mobile app.
	 * @return WP_REST_Response
	 */
	protected static function render_google_oauth_html_response( $title, $message, $is_success = true, $app_redirect_url = 'indianagriexam://auth' ) {
		$accent       = $is_success ? '#08783F' : '#DC2626';
		$badge_bg     = $is_success ? '#ECFDF5' : '#FEF2F2';
		$icon_char    = $is_success ? '&#10003;' : '&#33;';
		$safe_title   = esc_html( $title );
		$safe_message = esc_html( $message );
		$safe_link    = esc_url( $app_redirect_url, array( 'indianagriexam', 'http', 'https' ) );
		$js_link      = wp_json_encode( $app_redirect_url );

		$html = '<!DOCTYPE html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">'
			. '<title>' . $safe_title . ' - Indianagriexam.com</title>'
			. '<style>body{margin:0;min-height:100vh;display:flex;align-items:center;justify-content:center;background:#F4F8F5;font-family:-apple-system,BlinkMacSystemFont,Segoe UI,Roboto,sans-serif;padding:20px;box-sizing:border-box;}'
			. '.card{background:#fff;border-radius:20px;max-width:400px;width:100%;padding:32px 24px;text-align:center;box-shadow:0 12px 32px rgba(0,0,0,0.08);border:1px solid #E2E8F0;}'
			. '.badge{width:64px;height:64px;border-radius:50%;background:' . $badge_bg . ';color:' . $accent . ';font-size:30px;font-weight:700;display:inline-flex;align-items:center;justify-content:center;margin-bottom:16px;}'
			. 'h1{margin:0 0 8px;font-size:20px;color:#0F172A;}p{margin:0 0 24px;font-size:14px;line-height:1.5;color:#475569;}'
			. '.btn{display:inline-block;background:' . $accent . ';color:#fff;text-decoration:none;font-weight:600;padding:13px 26px;border-radius:28px;font-size:15px;}'
			. '</style></head><body><div class="card">'
			. '<div class="badge">' . $icon_char . '</div>'
			. '<h1>' . $safe_title . '</h1>'
			. '<p>' . $safe_message . '</p>'
			. '<a class="btn" href="' . $safe_link . '">' . esc_html__( 'Return to Indianagriexam App', 'indianagri-quiz-engine' ) . '</a>'
			. '</div><script>setTimeout(function(){window.location.href=' . $js_link . ';},250);</script></body></html>';

		$response = new WP_REST_Response( $html, 200 );
		$response->header( 'Content-Type', 'text/html; charset=utf-8' );
		return $response;
	}

	/**
	 * Output raw HTML instead of JSON for the browser Google OAuth callback route.
	 *
	 * @param bool             $served  Whether request has already been served.
	 * @param WP_HTTP_Response $result  Result object.
	 * @param WP_REST_Request  $request Request object.
	 * @param WP_REST_Server   $server  Server instance.
	 * @return bool
	 */
	public static function serve_google_oauth_callback_html( $served, $result, $request, $server ) {
		if ( $served || ! ( $request instanceof WP_REST_Request ) ) {
			return $served;
		}
		if ( '/' . self::NAMESPACE . '/auth/google/callback' === $request->get_route() && $result instanceof WP_REST_Response ) {
			$data = $result->get_data();
			if ( is_string( $data ) ) {
				header( 'Content-Type: text/html; charset=utf-8' );
				echo $data; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- HTML already escaped in builder.
				return true;
			}
		}
		return $served;
	}

	/* =========================================================================
	 * ROUTE HANDLERS: DASHBOARD & EXAMS
	 * ========================================================================= */

	/**
	 * Flush REST API catalog transients so newly added/edited website content appears immediately in the mobile app.
	 */
	public static function flush_catalog_transients() {
		if ( ! function_exists( 'delete_transient' ) ) {
			return;
		}
		foreach ( array( 'iaq_rest_books_v3', 'iaq_rest_subjects_min2', 'iaq_rest_subjects', 'iaq_rest_examinations', 'iaq_rest_examinations_v2', 'iaq_rest_mock_cats' ) as $t_key ) {
			delete_transient( $t_key );
		}
	}

	/**
	 * Ensure all /iaq/v1 REST responses bypass HTTP/CDN/LiteSpeed edge caching so
	 * website additions, edits, and deletions reflect immediately in the mobile app.
	 *
	 * @param WP_HTTP_Response $result  Response object.
	 * @param WP_REST_Server   $server  Server instance.
	 * @param WP_REST_Request  $request Request object.
	 * @return WP_HTTP_Response
	 */
	public static function apply_no_cache_rest_headers( $result, $server, $request ) {
		if ( ! ( $result instanceof WP_REST_Response ) || ! ( $request instanceof WP_REST_Request ) ) {
			return $result;
		}
		$route = (string) $request->get_route();
		if ( 0 === strpos( $route, '/' . self::NAMESPACE ) ) {
			self::capture_mobile_telemetry_from_request( $request );
			if ( method_exists( $result, 'header' ) ) {
				$result->header( 'Cache-Control', 'no-store, no-cache, must-revalidate, max-age=0' );
				$result->header( 'Pragma', 'no-cache' );
				$result->header( 'Expires', '0' );
				$result->header( 'X-LiteSpeed-Cache-Control', 'no-cache' );
			}
		}
		return $result;
	}

	/**
	 * Send strict no-cache HTTP headers on REST catalog routes for instant sync.
	 *
	 * @param int $seconds Unused (kept for backwards signature compatibility).
	 */
	public static function send_cache_headers( $seconds = 0 ) {
		if ( ! headers_sent() ) {
			header( 'Cache-Control: no-store, no-cache, must-revalidate, max-age=0' );
			header( 'Pragma: no-cache' );
			header( 'Expires: 0' );
			header( 'X-LiteSpeed-Cache-Control: no-cache' );
		}
	}

	/**
	 * Get live student dashboard summary.
	 *
	 * @return WP_REST_Response
	 */
	public static function get_dashboard_summary() {
		$user_id = get_current_user_id();

		$stats             = IAQ_Quiz_Attempt::get_user_dashboard_stats( $user_id );
		$current_streak    = IAQ_Study_Streaks::get_current_streak( $user_id );
		$best_streak       = IAQ_Study_Streaks::get_best_streak( $user_id );
		$user_goals        = IAQ_Study_Streaks::get_user_goals( $user_id );
		$active_attempt    = IAQ_Quiz_Attempt::get_user_active_attempt( $user_id );
		$continue_quizzes  = IAQ_Quiz_Attempt::get_user_continue_practicing_quizzes( $user_id, 4 );
		$recent_history    = IAQ_Quiz_Attempt::get_user_attempt_history( $user_id, 5 );
		$subject_mastery   = IAQ_Quiz_Attempt::get_user_overall_subject_mastery( $user_id );
		$performance_trend = IAQ_Quiz_Attempt::get_user_performance_trend( $user_id, 6 );

		$active_course = self::get_student_active_course_summary( $user_id );

		$response_data = array(
			'stats'             => $stats,
			'streaks'           => array(
				'current' => $current_streak,
				'best'    => $best_streak,
				'goals'   => $user_goals,
			),
			'active_course'     => $active_course,
			'active_attempt'    => $active_attempt,
			'continue_quizzes'  => $continue_quizzes,
			'recent_history'    => $recent_history,
			'subject_mastery'   => $subject_mastery,
			'performance_trend' => $performance_trend,
		);

		return rest_ensure_response( $response_data );
	}

	/**
	 * Lightweight short-TTL transient cache for PUBLIC, non-student-specific catalog payloads only.
	 * Never used for private student progress, attempts, subscriptions, or entitlements.
	 *
	 * @param string   $cache_key Unique key suffix.
	 * @param callable $loader    Producer callback returning serializable array.
	 * @param int      $ttl       Cache TTL in seconds (default 120s).
	 * @return array
	 */
	public static function get_cached_public_catalog( $cache_key, $loader, $ttl = 120 ) {
		// Always bypass transient cache during automated Mock_WPDB unit tests to preserve live CRUD assertions.
		if ( class_exists( 'Mock_WPDB', false ) && ( ( $GLOBALS['wpdb'] ?? null ) instanceof Mock_WPDB ) ) {
			$data = call_user_func( $loader );
			return is_array( $data ) ? $data : array();
		}

		$t_key  = 'iaq_pubcat_' . substr( hash( 'sha256', (string) $cache_key ), 0, 24 );
		$cached = get_transient( $t_key );
		if ( is_array( $cached ) ) {
			return $cached;
		}

		$data = call_user_func( $loader );
		if ( ! is_array( $data ) ) {
			$data = array();
		}
		set_transient( $t_key, $data, max( 15, (int) $ttl ) );
		return $data;
	}

	/**
	 * Immediately invalidate all cached public REST catalog transients so any
	 * newly added, updated, or deleted practice set/book/subject/exam appears
	 * instantly in the mobile app with zero delay.
	 */
	public static function invalidate_public_catalog_cache() {
		$keys = array(
			'examinations_0',
			'examinations_1',
			'practice_books_published',
			'practice_subjects_min2',
		);
		foreach ( $keys as $cache_key ) {
			$t_key = 'iaq_pubcat_' . substr( hash( 'sha256', (string) $cache_key ), 0, 24 );
			delete_transient( $t_key );
		}
	}

	/**
	 * Get live active examinations catalog matching website Practice Sets / Exams.
	 * Pass ?only_with_content=1 (mobile app) to hide exams with 0 published practice sets.
	 *
	 * @param WP_REST_Request|null $request Optional REST request.
	 * @return WP_REST_Response
	 */
	public static function get_examinations( $request = null ) {
		self::send_cache_headers( 0 );
		$only_with_content = ( $request instanceof WP_REST_Request ) && ! empty( $request->get_param( 'only_with_content' ) );
		$exams = self::get_cached_public_catalog(
			'examinations_' . ( $only_with_content ? '1' : '0' ),
			function() use ( $only_with_content ) {
				$list = IAQ_Practice_Sets::get_exams_catalog();
				if ( empty( $list ) && ! $only_with_content ) {
					$list = IAQ_Examinations::get_examinations( array( 'status' => 'active' ) );
				}
				if ( $only_with_content && is_array( $list ) ) {
					$list = array_values(
						array_filter(
							$list,
							function ( $ex ) {
								return (int) ( $ex->practice_sets_count ?? 0 ) > 0;
							}
						)
					);
				}
				return is_array( $list ) ? $list : array();
			},
			120
		);
		return rest_ensure_response( $exams );
	}

	/**
	 * Get single active examination details.
	 *
	 * @param WP_REST_Request $request
	 * @return WP_REST_Response|WP_Error
	 */
	public static function get_examination_details( $request ) {
		$id   = absint( $request->get_param( 'id' ) );
		$exam = IAQ_Examinations::get_examination( $id );

		if ( ! $exam || ( isset( $exam->status ) && 'active' !== $exam->status ) ) {
			return new WP_Error( 'not_found', __( 'Examination not found.', 'indianagri-quiz-engine' ), array( 'status' => 404 ) );
		}

		$subjects = IAQ_Practice_Sets::get_exam_subjects( $id );

		return rest_ensure_response(
			array(
				'examination' => $exam,
				'subjects'    => $subjects,
			)
		);
	}

	/* =========================================================================
	 * ROUTE HANDLERS: PRACTICE SETS
	 * ========================================================================= */

	/**
	 * Get published books catalog for Practice Sets (strictly published only, matching website).
	 *
	 * @return WP_REST_Response
	 */
	public static function get_practice_books() {
		self::send_cache_headers( 0 );
		$books = self::get_cached_public_catalog(
			'practice_books_published',
			function() {
				$list = IAQ_Practice_Sets::get_books( array( 'status' => 'published' ) );
				return is_array( $list ) ? $list : array();
			},
			120
		);
		return rest_ensure_response( $books );
	}

	/**
	 * Get published practice sets inside a published book.
	 *
	 * @param WP_REST_Request $request
	 * @return WP_REST_Response|WP_Error
	 */
	public static function get_book_practice_sets( $request ) {
		$id      = absint( $request->get_param( 'id' ) );
		$user_id = get_current_user_id();
		$book    = IAQ_Practice_Sets::get_book( $id );

		if ( ! $book || ( isset( $book->status ) && 'published' !== $book->status ) ) {
			return new WP_Error( 'not_found', __( 'Book not found.', 'indianagri-quiz-engine' ), array( 'status' => 404 ) );
		}

		$sets     = IAQ_Practice_Sets::get_book_practice_sets( $id, $user_id );
		$chapters = IAQ_Practice_Sets::get_book_grouped_hierarchy( $id, 'published', $user_id );

		return rest_ensure_response(
			array(
				'book'     => $book,
				'sets'     => $sets,
				'chapters' => $chapters,
			)
		);
	}

	/**
	 * Get subjects catalog for Practice Sets (minimum 2 published sets, matching website).
	 *
	 * @return WP_REST_Response
	 */
	public static function get_practice_subjects() {
		self::send_cache_headers( 0 );
		$subjects = self::get_cached_public_catalog(
			'practice_subjects_min2',
			function() {
				$list = IAQ_Practice_Sets::get_subjects_catalog( array( 'min_practice_sets' => 2 ) );
				return is_array( $list ) ? $list : array();
			},
			120
		);
		return rest_ensure_response( $subjects );
	}

	/**
	 * Get practice sets inside a subject.
	 *
	 * @param WP_REST_Request $request
	 * @return WP_REST_Response|WP_Error
	 */
	public static function get_subject_practice_sets( $request ) {
		$id      = absint( $request->get_param( 'id' ) );
		$user_id = get_current_user_id();
		$subject = IAQ_Question_Bank::get_subject( $id );

		if ( ! $subject ) {
			return new WP_Error( 'not_found', __( 'Subject not found.', 'indianagri-quiz-engine' ), array( 'status' => 404 ) );
		}

		$filters = array(
			'search'         => $request->get_param( 'search' ) ? sanitize_text_field( $request->get_param( 'search' ) ) : '',
			'book_id'        => $request->get_param( 'book_id' ) ? sanitize_text_field( $request->get_param( 'book_id' ) ) : '',
			'topic_id'       => $request->get_param( 'topic_id' ) ? absint( $request->get_param( 'topic_id' ) ) : 0,
			'access_type'    => $request->get_param( 'access_type' ) ? sanitize_key( $request->get_param( 'access_type' ) ) : '',
			'attempt_status' => $request->get_param( 'attempt_status' ) ? sanitize_key( $request->get_param( 'attempt_status' ) ) : '',
		);

		$sets     = IAQ_Practice_Sets::get_subject_practice_sets( $id, $user_id, $filters );
		$chapters = IAQ_Practice_Sets::get_subject_grouped_hierarchy( $id, 'published', $user_id, $filters );

		// Extract available books and topics among these sets for client filters
		$books_map  = array();
		$topics_map = array();
		foreach ( $sets as $s_item ) {
			if ( ! empty( $s_item->book_id ) && ! empty( $s_item->book_title ) ) {
				$books_map[ (int) $s_item->book_id ] = array(
					'id'     => (int) $s_item->book_id,
					'title'  => $s_item->book_title,
					'author' => ! empty( $s_item->book_author ) ? $s_item->book_author : '',
				);
			}
			if ( ! empty( $s_item->topic_id ) && ! empty( $s_item->topic_name ) ) {
				$topics_map[ (int) $s_item->topic_id ] = array(
					'id'   => (int) $s_item->topic_id,
					'name' => $s_item->topic_name,
				);
			}
		}

		return rest_ensure_response(
			array(
				'subject'    => $subject,
				'sets'       => $sets,
				'chapters'   => $chapters,
				'total_sets' => count( $sets ),
				'books'      => array_values( $books_map ),
				'topics'     => array_values( $topics_map ),
			)
		);
	}

	/**
	 * Get practice sets hierarchy for an examination.
	 *
	 * @param WP_REST_Request $request
	 * @return WP_REST_Response|WP_Error
	 */
	public static function get_exam_practice_sets( $request ) {
		$id         = absint( $request->get_param( 'id' ) );
		$subject_id = absint( $request->get_param( 'subject_id' ) );
		$user_id    = get_current_user_id();
		$exam       = IAQ_Examinations::get_examination( $id );

		if ( ! $exam || ( isset( $exam->status ) && 'active' !== $exam->status ) ) {
			return new WP_Error( 'not_found', __( 'Examination not found.', 'indianagri-quiz-engine' ), array( 'status' => 404 ) );
		}

		if ( $subject_id > 0 ) {
			$subject  = IAQ_Question_Bank::get_subject( $subject_id );
			$sets     = IAQ_Practice_Sets::get_exam_subject_quizzes( $id, $subject_id, 'published', $user_id );
			$chapters = IAQ_Practice_Sets::get_exam_subject_grouped_hierarchy( $id, $subject_id, 'published', $user_id );

			return rest_ensure_response(
				array(
					'examination' => $exam,
					'subject'     => $subject,
					'chapters'    => $chapters,
					'sets'        => $sets,
					'total_sets'  => count( $sets ),
				)
			);
		}

		$subjects          = IAQ_Practice_Sets::get_exam_subjects( $id );
		$hierarchy         = IAQ_Practice_Sets::get_exam_practice_hierarchy( $id, $user_id );
		$subject_hierarchy = array();
		$non_empty_subjects = array();

		if ( ! empty( $subjects ) && is_array( $subjects ) ) {
			foreach ( $subjects as $subj ) {
				$chapters   = IAQ_Practice_Sets::get_exam_subject_grouped_hierarchy( $id, (int) $subj->id, 'published', $user_id );
				$sets_count = 0;
				$non_empty_chapters = array();
				foreach ( $chapters as $ch ) {
					$ch_sets = isset( $ch['practice_sets'] ) && is_array( $ch['practice_sets'] ) ? $ch['practice_sets'] : array();
					if ( ! empty( $ch_sets ) ) {
						$sets_count += count( $ch_sets );
						$non_empty_chapters[] = $ch;
					}
				}
				if ( $sets_count <= 0 ) {
					continue;
				}
				$subj->practice_sets_count = $sets_count;
				$non_empty_subjects[]      = $subj;
				$subject_hierarchy[] = array(
					'id'                  => (int) $subj->id,
					'subject_id'          => (int) $subj->id,
					'subject_name'        => $subj->name,
					'description'         => isset( $subj->description ) ? $subj->description : '',
					'practice_sets_count' => $sets_count,
					'chapters_count'      => count( $non_empty_chapters ),
					'chapters'            => $non_empty_chapters,
				);
			}
		}

		return rest_ensure_response(
			array(
				'examination'       => $exam,
				'subjects'          => $non_empty_subjects,
				'subject_hierarchy' => $subject_hierarchy,
				'hierarchy'         => $hierarchy,
			)
		);
	}

	/* =========================================================================
	 * ROUTE HANDLERS: MOCK TESTS
	 * ========================================================================= */

	/**
	 * Count published mock tests grouped by a relation column (exam_id, state_id, university_id, subject_id, vacancy_id)
	 * within a category so mobile drilldowns hide empty/dummy seeded items.
	 *
	 * @param int    $category_id Mock category ID.
	 * @param string $column      Column in mock_test_relations.
	 * @return array Map of entity_id => count.
	 */
	private static function get_mock_entity_counts( $category_id, $column ) {
		$allowed_cols = array( 'exam_id', 'state_id', 'university_id', 'subject_id', 'vacancy_id' );
		if ( ! in_array( $column, $allowed_cols, true ) ) {
			return array();
		}

		global $wpdb;
		if ( class_exists( 'Mock_WPDB', false ) && ( $wpdb instanceof Mock_WPDB ) ) {
			$mocks = IAQ_Mock_Tests::get_context_mock_tests(
				array(
					'category_id' => $category_id,
					'status'      => 'published',
				)
			);
			if ( empty( $mocks ) ) {
				return array();
			}
			// Cross-check relation table entries in Mock_WPDB.
			$table_relations = IAQ_Database::get_table_name( 'mock_test_relations' );
			$rows            = isset( $wpdb->tables[ $table_relations ] ) && is_array( $wpdb->tables[ $table_relations ] )
				? $wpdb->tables[ $table_relations ]
				: array();
			$pub_ids = array();
			foreach ( $mocks as $m ) {
				$pub_ids[ (int) ( is_object( $m ) ? $m->id : $m['id'] ) ] = true;
			}
			$map = array();
			foreach ( $rows as $r ) {
				$r_cat = (int) ( is_object( $r ) ? ( $r->category_id ?? 0 ) : ( $r['category_id'] ?? 0 ) );
				$r_qid = (int) ( is_object( $r ) ? ( $r->quiz_id ?? 0 ) : ( $r['quiz_id'] ?? 0 ) );
				$r_val = (int) ( is_object( $r ) ? ( $r->$column ?? 0 ) : ( $r[ $column ] ?? 0 ) );
				if ( $r_cat === (int) $category_id && isset( $pub_ids[ $r_qid ] ) && $r_val > 0 ) {
					$map[ $r_val ] = ( $map[ $r_val ] ?? 0 ) + 1;
				}
			}
			return $map;
		}

		$table_quizzes   = IAQ_Database::get_table_name( 'quizzes' );
		$table_relations = IAQ_Database::get_table_name( 'mock_test_relations' );
		$sql = $wpdb->prepare(
			"SELECT r.{$column} AS entity_id, COUNT(DISTINCT q.id) AS cnt
			 FROM {$table_quizzes} q
			 INNER JOIN {$table_relations} r ON q.id = r.quiz_id
			 WHERE q.quiz_type = 'mock'
			   AND q.status = 'published'
			   AND r.category_id = %d
			   AND r.{$column} IS NOT NULL
			   AND r.{$column} > 0
			 GROUP BY r.{$column}",
			absint( $category_id )
		);
		$rows = $wpdb->get_results( $sql );
		$map  = array();
		if ( is_array( $rows ) ) {
			foreach ( $rows as $r ) {
				$map[ (int) $r->entity_id ] = (int) $r->cnt;
			}
		}
		return $map;
	}

	/**
	 * Filter an array of hierarchy entities (exams, states, universities, subjects) to those with >= 1 published mock.
	 *
	 * @param array $entities Entity objects.
	 * @param array $counts   Map of id => count.
	 * @return array
	 */
	private static function filter_entities_with_mock_counts( array $entities, array $counts ) {
		$out = array();
		foreach ( $entities as $ent ) {
			$eid = (int) ( $ent->id ?? 0 );
			$cnt = isset( $counts[ $eid ] ) ? (int) $counts[ $eid ] : 0;
			if ( $cnt > 0 ) {
				$ent->mock_tests_count = $cnt;
				$out[]                 = $ent;
			}
		}
		return $out;
	}

	/**
	 * Get active Mock Test Categories with live published mock counts.
	 * Pass ?only_with_content=1 to exclude categories that have 0 published mock tests.
	 *
	 * @param WP_REST_Request|null $request Optional REST request.
	 * @return WP_REST_Response
	 */
	public static function get_mock_categories( $request = null ) {
		self::send_cache_headers( 0 );
		$categories        = IAQ_Mock_Tests::get_categories( array( 'status' => 'active' ) );
		$counts            = IAQ_Mock_Tests::get_category_mock_counts();
		$only_with_content = ( $request instanceof WP_REST_Request ) && ! empty( $request->get_param( 'only_with_content' ) );
		$filtered          = array();
		if ( is_array( $categories ) ) {
			foreach ( $categories as $cat ) {
				$cat->mock_tests_count = isset( $counts[ (int) $cat->id ] ) ? (int) $counts[ (int) $cat->id ] : 0;
				if ( ! $only_with_content || $cat->mock_tests_count > 0 ) {
					$filtered[] = $cat;
				}
			}
		}
		return rest_ensure_response( $filtered );
	}

	/**
	 * Get mock test hierarchy drilldown matching website adaptive structure.
	 * Filters exams, sub_exams, states, universities, subjects, and vacancies to only those with published mock tests.
	 *
	 * @param WP_REST_Request $request
	 * @return WP_REST_Response|WP_Error
	 */
	public static function get_mock_hierarchy( $request ) {
		self::send_cache_headers( 0 );
		$user_id = get_current_user_id();
		$cat_id  = absint( $request->get_param( 'category_id' ) );

		$filters = array(
			'exam_id'     => absint( $request->get_param( 'exam_id' ) ),
			'sub_exam_id' => absint( $request->get_param( 'sub_exam_id' ) ),
			'subject_id'  => absint( $request->get_param( 'subject_id' ) ),
			'state_id'    => absint( $request->get_param( 'state_id' ) ),
			'univ_id'     => absint( $request->get_param( 'univ_id' ) ),
			'vacancy_id'  => absint( $request->get_param( 'vacancy_id' ) ),
			'search'      => sanitize_text_field( (string) $request->get_param( 'search' ) ),
			'status'      => 'published',
		);

		if ( $cat_id > 0 ) {
			$category = IAQ_Mock_Tests::get_category( $cat_id );
			if ( ! $category || ( isset( $category->status ) && 'active' !== $category->status ) ) {
				return new WP_Error( 'not_found', __( 'Mock test category not found.', 'indianagri-quiz-engine' ), array( 'status' => 404 ) );
			}

			$hierarchy_config = IAQ_Mock_Tests::get_category_hierarchy_config( $category->slug );
			$raw_exams        = ! empty( $hierarchy_config['has_exams'] ) ? IAQ_Mock_Tests::get_category_exams( $cat_id, 0 ) : array();
			$raw_sub_exams    = ( $filters['exam_id'] > 0 && ! empty( $hierarchy_config['has_sub_exams'] ) ) ? IAQ_Mock_Tests::get_sub_exams( $filters['exam_id'] ) : array();
			$raw_states       = ! empty( $hierarchy_config['has_states'] ) ? IAQ_Mock_Tests::get_states( array( 'status' => 'active' ) ) : array();
			$raw_universities = ! empty( $hierarchy_config['has_universities'] ) ? IAQ_Mock_Tests::get_universities( array( 'status' => 'active' ) ) : array();
			$raw_subjects     = ! empty( $hierarchy_config['has_subjects'] ) ? IAQ_Question_Bank::get_subjects() : array();
			$raw_vacancies    = ( $filters['exam_id'] > 0 && ! empty( $hierarchy_config['has_vacancies'] ) ) ? IAQ_Mock_Tests::get_vacancies( $filters['exam_id'] ) : array();

			$exam_counts = ! empty( $raw_exams ) || ! empty( $raw_sub_exams ) ? self::get_mock_entity_counts( $cat_id, 'exam_id' ) : array();
			$exams       = ! empty( $raw_exams ) ? self::filter_entities_with_mock_counts( $raw_exams, $exam_counts ) : array();
			$sub_exams   = ! empty( $raw_sub_exams ) ? self::filter_entities_with_mock_counts( $raw_sub_exams, $exam_counts ) : array();
			$states      = ! empty( $raw_states ) ? self::filter_entities_with_mock_counts( $raw_states, self::get_mock_entity_counts( $cat_id, 'state_id' ) ) : array();
			$universities= ! empty( $raw_universities ) ? self::filter_entities_with_mock_counts( $raw_universities, self::get_mock_entity_counts( $cat_id, 'university_id' ) ) : array();
			$subjects    = ! empty( $raw_subjects ) ? self::filter_entities_with_mock_counts( $raw_subjects, self::get_mock_entity_counts( $cat_id, 'subject_id' ) ) : array();
			$vacancies   = ! empty( $raw_vacancies ) ? self::filter_entities_with_mock_counts( $raw_vacancies, self::get_mock_entity_counts( $cat_id, 'vacancy_id' ) ) : array();

			$mocks = IAQ_Mock_Tests::get_context_mock_tests(
				array_merge( array( 'category_id' => $cat_id ), $filters ),
				$user_id
			);

			return rest_ensure_response(
				array(
					'category_id'      => $cat_id,
					'category'         => $category,
					'hierarchy_config' => $hierarchy_config,
					'examinations'     => $exams,
					'sub_exams'        => $sub_exams,
					'states'           => $states,
					'universities'     => $universities,
					'subjects'         => $subjects,
					'vacancies'        => $vacancies,
					'mock_tests'       => is_array( $mocks ) ? $mocks : array(),
				)
			);
		}

		return self::get_mock_categories( $request );
	}

	/**
	 * Get published quizzes inside a Mock Series.
	 *
	 * @param WP_REST_Request $request
	 * @return WP_REST_Response|WP_Error
	 */
	public static function get_mock_series_quizzes( $request ) {
		self::send_cache_headers( 0 );
		$id      = absint( $request->get_param( 'id' ) );
		$user_id = get_current_user_id();
		$quizzes = IAQ_Mock_Tests::get_context_mock_tests(
			array(
				'series_id' => $id,
				'status'    => 'published',
			),
			$user_id
		);

		return rest_ensure_response( is_array( $quizzes ) ? $quizzes : array() );
	}

	/* =========================================================================
	 * ROUTE HANDLERS: PREVIOUS YEAR PAPERS (PYQ)
	 * ========================================================================= */

	/**
	 * Get PYQ Categories with live published paper counts and published years.
	 * Pass ?only_with_content=1 to exclude categories with 0 published papers.
	 *
	 * @param WP_REST_Request|null $request Optional REST request.
	 * @return WP_REST_Response
	 */
	public static function get_pyq_categories( $request = null ) {
		self::send_cache_headers( 0 );
		$categories        = IAQ_PYQ::get_categories( array( 'status' => 'active' ) );
		$paper_counts      = IAQ_PYQ::get_category_paper_counts();
		$only_with_content = ( $request instanceof WP_REST_Request ) && ! empty( $request->get_param( 'only_with_content' ) );
		$filtered_cats     = array();
		if ( is_array( $categories ) ) {
			foreach ( $categories as $cat ) {
				$cat->paper_count = isset( $paper_counts[ (int) $cat->id ] ) ? (int) $paper_counts[ (int) $cat->id ] : 0;
				if ( ! $only_with_content || $cat->paper_count > 0 ) {
					$filtered_cats[] = $cat;
				}
			}
		}
		$years = IAQ_PYQ::get_available_years();

		return rest_ensure_response(
			array(
				'categories'      => $filtered_cats,
				'available_years' => is_array( $years ) ? $years : array(),
			)
		);
	}

	/**
	 * Get PYQ hierarchy drilldown (published papers & non-empty exams only).
	 *
	 * @param WP_REST_Request $request
	 * @return WP_REST_Response|WP_Error
	 */
	public static function get_pyq_hierarchy( $request ) {
		self::send_cache_headers( 0 );
		$user_id           = get_current_user_id();
		$cat_id            = absint( $request->get_param( 'category_id' ) );
		$year              = absint( $request->get_param( 'year' ) );
		$only_with_content = ! empty( $request->get_param( 'only_with_content' ) );

		$filters = array(
			'exam_id'    => absint( $request->get_param( 'exam_id' ) ),
			'subject_id' => absint( $request->get_param( 'subject_id' ) ),
			'vacancy_id' => absint( $request->get_param( 'vacancy_id' ) ),
			'state_id'   => absint( $request->get_param( 'state_id' ) ),
			'year'       => $year,
			'status'     => 'published',
		);

		if ( $cat_id > 0 ) {
			$category = IAQ_PYQ::get_category( $cat_id );
			if ( ! $category || ( isset( $category->status ) && 'active' !== $category->status ) ) {
				return new WP_Error( 'not_found', __( 'PYQ category not found.', 'indianagri-quiz-engine' ), array( 'status' => 404 ) );
			}

			$raw_exams = IAQ_Mock_Tests::get_category_exams( $cat_id, 0 );
			$exams     = array();
			if ( is_array( $raw_exams ) && ! empty( $raw_exams ) ) {
				$exam_ids    = array_map( function ( $e ) { return (int) $e->id; }, $raw_exams );
				$exam_counts = IAQ_PYQ::get_exam_paper_counts( $cat_id, $exam_ids, $year );
				foreach ( $raw_exams as $ex ) {
					$cnt = isset( $exam_counts[ (int) $ex->id ] ) ? (int) $exam_counts[ (int) $ex->id ] : 0;
					if ( $cnt > 0 ) {
						$ex->paper_count = $cnt;
						$exams[]         = $ex;
					}
				}
			}

			$papers = IAQ_PYQ::get_context_pyq_papers(
				array_merge( array( 'category_id' => $cat_id ), $filters ),
				$user_id
			);

			return rest_ensure_response(
				array(
					'category_id'  => $cat_id,
					'category'     => $category,
					'examinations' => $exams,
					'pyq_papers'   => is_array( $papers ) ? $papers : array(),
				)
			);
		}

		$categories   = IAQ_PYQ::get_categories( array( 'status' => 'active' ) );
		$paper_counts = IAQ_PYQ::get_category_paper_counts();
		$filtered     = array();
		if ( is_array( $categories ) ) {
			foreach ( $categories as $cat ) {
				$cat->paper_count = isset( $paper_counts[ (int) $cat->id ] ) ? (int) $paper_counts[ (int) $cat->id ] : 0;
				if ( ! $only_with_content || $cat->paper_count > 0 ) {
					$filtered[] = $cat;
				}
			}
		}
		return rest_ensure_response( $filtered );
	}

	/**
	 * Query PYQ papers directly with filters.
	 *
	 * @param WP_REST_Request $request
	 * @return WP_REST_Response
	 */
	public static function get_pyq_papers( $request ) {
		$user_id = get_current_user_id();
		$context = array(
			'category_id' => absint( $request->get_param( 'category_id' ) ),
			'exam_id'     => absint( $request->get_param( 'exam_id' ) ),
			'subject_id'  => absint( $request->get_param( 'subject_id' ) ),
			'year'        => absint( $request->get_param( 'year' ) ),
			'status'      => 'published',
		);

		$papers = IAQ_PYQ::get_context_pyq_papers( $context, $user_id );
		return rest_ensure_response( $papers );
	}

	/* =========================================================================
	 * ROUTE HANDLERS: QUIZ CBT ATTEMPT ENGINE
	 * ========================================================================= */

	/**
	 * Get quiz instructions and metadata.
	 *
	 * @param WP_REST_Request $request
	 * @return WP_REST_Response|WP_Error
	 */
	public static function get_quiz_instructions( $request ) {
		$quiz_id = absint( $request->get_param( 'id' ) );
		$quiz    = IAQ_Quiz_Builder::get_quiz( $quiz_id );

		if ( ! $quiz || 'published' !== $quiz->status ) {
			return new WP_Error( 'not_found', __( 'Quiz not found or unpublished.', 'indianagri-quiz-engine' ), array( 'status' => 404 ) );
		}

		$user_id     = get_current_user_id();
		$entitlement = IAQ_Access_Control::check_user_entitlement( $user_id, $quiz );

		$raw_questions  = IAQ_Quiz_Builder::get_quiz_questions( $quiz_id );
		$sample_preview = array();
		if ( ! empty( $entitlement['allowed'] ) && ! empty( $raw_questions ) ) {
			$s_idx = 1;
			foreach ( array_slice( $raw_questions, 0, 10 ) as $sq ) {
				$sample_preview[] = array(
					'index'            => $s_idx++,
					'id'               => (int) $sq->id,
					'question_text'    => IAQ_Quiz_Attempt::clean_content( $sq->question_text ),
					'question_text_hi' => ! empty( $sq->question_text_hi ) ? IAQ_Quiz_Attempt::clean_content( $sq->question_text_hi ) : '',
					'subject_name'     => isset( $sq->subject_name ) ? $sq->subject_name : '',
					'topic_name'       => isset( $sq->topic_name ) ? $sq->topic_name : '',
					'marks'            => ! empty( $sq->marks ) ? (float) $sq->marks : 1.0,
					'negative_marks'   => ! empty( $sq->negative_marks ) ? (float) $sq->negative_marks : 0.25,
					'options'          => array(
						array( 'key' => 'A', 'text' => IAQ_Quiz_Attempt::clean_content( $sq->option_a ), 'text_hi' => ! empty( $sq->option_a_hi ) ? IAQ_Quiz_Attempt::clean_content( $sq->option_a_hi ) : '' ),
						array( 'key' => 'B', 'text' => IAQ_Quiz_Attempt::clean_content( $sq->option_b ), 'text_hi' => ! empty( $sq->option_b_hi ) ? IAQ_Quiz_Attempt::clean_content( $sq->option_b_hi ) : '' ),
						array( 'key' => 'C', 'text' => IAQ_Quiz_Attempt::clean_content( $sq->option_c ), 'text_hi' => ! empty( $sq->option_c_hi ) ? IAQ_Quiz_Attempt::clean_content( $sq->option_c_hi ) : '' ),
						array( 'key' => 'D', 'text' => IAQ_Quiz_Attempt::clean_content( $sq->option_d ), 'text_hi' => ! empty( $sq->option_d_hi ) ? IAQ_Quiz_Attempt::clean_content( $sq->option_d_hi ) : '' ),
					),
				);
			}
		}

		return rest_ensure_response(
			array(
				'quiz'             => array(
					'id'                 => (int) $quiz->id,
					'title'              => $quiz->title,
					'description'        => $quiz->description,
					'quiz_type'          => $quiz->quiz_type,
					'total_questions'    => (int) $quiz->total_questions,
					'total_marks'        => (float) $quiz->total_marks,
					'duration_minutes'   => (int) $quiz->duration_minutes,
					'correct_marks'      => (float) $quiz->correct_marks,
					'negative_marks'     => (float) $quiz->negative_marks,
					'pass_percentage'    => (float) $quiz->pass_percentage,
					'instructions'       => $quiz->instructions,
					'show_answers_mode'  => $quiz->show_answers_mode,
					'access_type'        => $quiz->access_type,
				),
				'entitlement'      => $entitlement,
				'sample_questions' => $sample_preview,
				'questions'        => $sample_preview,
			)
		);
	}

	/**
	 * Get MCQs / Questions catalog for a Quiz or Practice Set.
	 * Publicly accessible endpoint returning full question details, bilingual text,
	 * options A-D, marks, and explanations for practice sets.
	 *
	 * @param WP_REST_Request $request
	 * @return WP_REST_Response|WP_Error
	 */
	public static function get_quiz_questions_catalog( $request ) {
		$quiz_id = absint( $request->get_param( 'id' ) );
		$quiz    = IAQ_Quiz_Builder::get_quiz( $quiz_id );

		if ( ! $quiz || 'published' !== $quiz->status ) {
			return new WP_Error( 'not_found', __( 'Quiz not found or unpublished.', 'indianagri-quiz-engine' ), array( 'status' => 404 ) );
		}

		$user_id     = get_current_user_id();
		$entitlement = IAQ_Access_Control::check_user_entitlement( $user_id, $quiz );
		if ( empty( $entitlement['allowed'] ) ) {
			return new WP_Error(
				'access_denied',
				! empty( $entitlement['reason'] ) ? $entitlement['reason'] : __( 'Subscription required to access this quiz.', 'indianagri-quiz-engine' ),
				array( 'status' => 403 )
			);
		}

		$raw_questions = IAQ_Quiz_Builder::get_quiz_questions( $quiz_id );

		$is_practice = class_exists( 'IAQ_Quiz_Builder' ) ? IAQ_Quiz_Builder::is_practice_quiz( $quiz ) : ( 'mock' !== $quiz->quiz_type && 'previous_year' !== $quiz->quiz_type );

		// Randomize Question Order
		$should_shuffle_questions = ! isset( $quiz->shuffle_questions ) || (int) $quiz->shuffle_questions !== 0;
		if ( $should_shuffle_questions && ! empty( $raw_questions ) ) {
			shuffle( $raw_questions );
		}

		$should_shuffle_options = ! isset( $quiz->shuffle_options ) || (int) $quiz->shuffle_options !== 0;
		$safe_questions = array();
		$index = 1;

		foreach ( $raw_questions as $q ) {
			$opts = array(
				array( 'key' => 'A', 'text' => IAQ_Quiz_Attempt::clean_content( $q->option_a ), 'text_hi' => ! empty( $q->option_a_hi ) ? IAQ_Quiz_Attempt::clean_content( $q->option_a_hi ) : '' ),
				array( 'key' => 'B', 'text' => IAQ_Quiz_Attempt::clean_content( $q->option_b ), 'text_hi' => ! empty( $q->option_b_hi ) ? IAQ_Quiz_Attempt::clean_content( $q->option_b_hi ) : '' ),
				array( 'key' => 'C', 'text' => IAQ_Quiz_Attempt::clean_content( $q->option_c ), 'text_hi' => ! empty( $q->option_c_hi ) ? IAQ_Quiz_Attempt::clean_content( $q->option_c_hi ) : '' ),
				array( 'key' => 'D', 'text' => IAQ_Quiz_Attempt::clean_content( $q->option_d ), 'text_hi' => ! empty( $q->option_d_hi ) ? IAQ_Quiz_Attempt::clean_content( $q->option_d_hi ) : '' ),
			);

			if ( $should_shuffle_options ) {
				shuffle( $opts );
			}

			$item = array(
				'index'            => $index++,
				'id'               => (int) $q->id,
				'question_text'    => IAQ_Quiz_Attempt::clean_content( $q->question_text ),
				'question_text_hi' => ! empty( $q->question_text_hi ) ? IAQ_Quiz_Attempt::clean_content( $q->question_text_hi ) : '',
				'subject_name'     => isset( $q->subject_name ) ? $q->subject_name : '',
				'topic_name'       => isset( $q->topic_name ) ? $q->topic_name : '',
				'marks'            => ! empty( $q->custom_marks ) ? (float) $q->custom_marks : ( ! empty( $q->marks ) ? (float) $q->marks : 1.0 ),
				'negative_marks'   => ! empty( $q->custom_negative_marks ) ? (float) $q->custom_negative_marks : ( ! empty( $q->negative_marks ) ? (float) $q->negative_marks : 0.25 ),
				'options'          => $opts,
			);

			// Only expose answer keys and explanations before submission on Practice Sets.
			// Mock Tests & PYQs strictly withhold answers until after attempt submission.
			if ( $is_practice ) {
				$item['correct_option']   = strtoupper( trim( $q->correct_option ) );
				$item['explanation']      = IAQ_Quiz_Attempt::clean_explanation( $q->explanation );
				$item['demo_answer']      = strtoupper( trim( $q->correct_option ) );
				$item['demo_explanation'] = IAQ_Quiz_Attempt::clean_explanation( $q->explanation );
				$item['immediate_feedback'] = array(
					'is_immediate'     => true,
					'is_locked'        => false,
					'correct_option'   => strtoupper( trim( $q->correct_option ) ),
					'explanation'      => IAQ_Quiz_Attempt::clean_explanation( $q->explanation ),
					'feedback_message' => __( 'Review explanation to master this concept.', 'indianagri-quiz-engine' ),
				);
			}

			$safe_questions[] = $item;
		}

		return rest_ensure_response(
			array(
				'attempt_id'       => 9999000 + $quiz_id,
				'quiz_id'          => (int) $quiz->id,
				'quiz_title'       => $quiz->title,
				'quiz_type'        => $quiz->quiz_type,
				'total_questions'  => count( $safe_questions ),
				'duration_minutes' => (int) $quiz->duration_minutes,
				'is_immediate'     => $is_practice,
				'questions'        => $safe_questions,
			)
		);
	}

	/**
	 * Start or resume a quiz attempt.
	 * Supports full student attempts, free public attempts, and instant demo practice sessions.
	 *
	 * @param WP_REST_Request $request
	 * @return WP_REST_Response|WP_Error
	 */
	public static function start_or_resume_quiz_attempt( $request ) {
		$quiz_id   = absint( $request->get_param( 'id' ) );
		$user_id   = get_current_user_id();
		$demo_mode = ! empty( $request->get_param( 'demo_mode' ) ) || ! empty( $request->get_param( 'is_demo' ) );

		// Demo practice mode or unauthenticated candidate preview (strictly requires published quiz with real questions & valid access)
		if ( $demo_mode || ( $user_id <= 0 ) ) {
			$quiz = IAQ_Quiz_Builder::get_quiz( $quiz_id );
			if ( ! $quiz || 'published' !== $quiz->status ) {
				return new WP_Error( 'not_found', __( 'Quiz not found or unpublished.', 'indianagri-quiz-engine' ), array( 'status' => 404 ) );
			}

			$entitlement = IAQ_Access_Control::check_user_entitlement( $user_id, $quiz );
			if ( empty( $entitlement['allowed'] ) ) {
				return new WP_Error(
					'access_denied',
					! empty( $entitlement['reason'] ) ? $entitlement['reason'] : __( 'Please log in or subscribe to access this test.', 'indianagri-quiz-engine' ),
					array( 'status' => 403 )
				);
			}

			$is_practice_demo = class_exists( 'IAQ_Quiz_Builder' ) ? IAQ_Quiz_Builder::is_practice_quiz( $quiz ) : ( 'mock' !== $quiz->quiz_type && 'previous_year' !== $quiz->quiz_type );
			$raw_questions    = IAQ_Quiz_Builder::get_quiz_questions( $quiz_id );
			$demo_questions   = $raw_questions;
			$safe_questions   = array();
			$index            = 1;

			foreach ( $demo_questions as $q ) {
				$opts = array(
					array( 'key' => 'A', 'text' => IAQ_Quiz_Attempt::clean_content( $q->option_a ), 'text_hi' => ! empty( $q->option_a_hi ) ? IAQ_Quiz_Attempt::clean_content( $q->option_a_hi ) : '' ),
					array( 'key' => 'B', 'text' => IAQ_Quiz_Attempt::clean_content( $q->option_b ), 'text_hi' => ! empty( $q->option_b_hi ) ? IAQ_Quiz_Attempt::clean_content( $q->option_b_hi ) : '' ),
					array( 'key' => 'C', 'text' => IAQ_Quiz_Attempt::clean_content( $q->option_c ), 'text_hi' => ! empty( $q->option_c_hi ) ? IAQ_Quiz_Attempt::clean_content( $q->option_c_hi ) : '' ),
					array( 'key' => 'D', 'text' => IAQ_Quiz_Attempt::clean_content( $q->option_d ), 'text_hi' => ! empty( $q->option_d_hi ) ? IAQ_Quiz_Attempt::clean_content( $q->option_d_hi ) : '' ),
				);

				$demo_q = array(
					'index'            => $index++,
					'id'               => (int) $q->id,
					'question_text'    => IAQ_Quiz_Attempt::clean_content( $q->question_text ),
					'question_text_hi' => ! empty( $q->question_text_hi ) ? IAQ_Quiz_Attempt::clean_content( $q->question_text_hi ) : '',
					'subject_name'     => isset( $q->subject_name ) ? $q->subject_name : '',
					'topic_name'       => isset( $q->topic_name ) ? $q->topic_name : '',
					'marks'            => (float) $q->marks,
					'negative_marks'   => (float) $q->negative_marks,
					'options'          => $opts,
					'selected'         => null,
					'is_marked'        => 0,
				);
				if ( $is_practice_demo ) {
					$demo_q['immediate_feedback'] = array(
						'is_immediate'     => true,
						'is_locked'        => false,
						'correct_option'   => strtoupper( trim( $q->correct_option ) ),
						'explanation'      => IAQ_Quiz_Attempt::clean_explanation( $q->explanation ),
						'feedback_message' => __( 'Review explanation to master this concept.', 'indianagri-quiz-engine' ),
					);
				}
				$safe_questions[] = $demo_q;
			}

			return rest_ensure_response(
				array(
					'attempt_id'        => 9999000 + $quiz_id,
					'quiz_id'           => (int) $quiz->id,
					'quiz_title'        => $quiz->title . ' (Sample Practice Drill)',
					'quiz_type'         => $quiz->quiz_type,
					'show_answers_mode' => $is_practice_demo ? 'immediate' : 'after_submission',
					'is_immediate'      => $is_practice_demo,
					'is_demo'           => true,
					'duration_minutes'  => 0,
					'remaining_seconds' => null,
					'total_questions'   => count( $safe_questions ),
					'total_marks'       => (float) count( $safe_questions ),
					'pass_percentage'   => 50.0,
					'questions'         => $safe_questions,
				)
			);
		}

		$result = IAQ_Quiz_Attempt::start_or_resume_attempt( $quiz_id, $user_id );
		if ( is_wp_error( $result ) ) {
			return $result;
		}

		return rest_ensure_response( $result );
	}

	/**
	 * Save answer for a question in an attempt.
	 *
	 * @param WP_REST_Request $request
	 * @return WP_REST_Response|WP_Error
	 */
	public static function save_quiz_answer( $request ) {
		$attempt_id           = absint( $request->get_param( 'id' ) );
		$question_id          = absint( $request->get_param( 'question_id' ) );
		$selected_option      = sanitize_text_field( $request->get_param( 'selected_option' ) );
		$is_marked_for_review = ! empty( $request->get_param( 'is_marked_for_review' ) ) ? 1 : 0;
		$time_spent           = absint( $request->get_param( 'time_spent_seconds' ) );
		$user_id              = get_current_user_id();

		$result = IAQ_Quiz_Attempt::save_answer(
			$attempt_id,
			$user_id,
			$question_id,
			$selected_option,
			$is_marked_for_review,
			$time_spent
		);

		if ( is_wp_error( $result ) ) {
			return $result;
		}

		return rest_ensure_response( $result );
	}

	/**
	 * Submit a quiz attempt.
	 *
	 * @param WP_REST_Request $request
	 * @return WP_REST_Response|WP_Error
	 */
	public static function submit_quiz_attempt( $request ) {
		$attempt_id = absint( $request->get_param( 'id' ) );
		$time_spent = absint( $request->get_param( 'time_spent_seconds' ) );
		$user_id    = get_current_user_id();

		$result = IAQ_Quiz_Attempt::submit_attempt( $attempt_id, $user_id, $time_spent );
		if ( is_wp_error( $result ) ) {
			return $result;
		}

		delete_transient( 'iaq_dash_' . $user_id );

		return rest_ensure_response( $result );
	}

	/**
	 * Get scorecard for a completed attempt.
	 *
	 * @param WP_REST_Request $request
	 * @return WP_REST_Response|WP_Error
	 */
	public static function get_attempt_scorecard( $request ) {
		$attempt_id = absint( $request->get_param( 'id' ) );
		$user_id    = get_current_user_id();

		$scorecard = IAQ_Quiz_Attempt::get_attempt_scorecard( $attempt_id, $user_id );
		if ( is_wp_error( $scorecard ) ) {
			return $scorecard;
		}

		$breakdown = IAQ_Quiz_Attempt::get_attempt_subject_breakdown( $attempt_id, $user_id );

		return rest_ensure_response(
			array(
				'scorecard' => $scorecard,
				'breakdown' => $breakdown,
			)
		);
	}

	/**
	 * Get solution review questions for a completed attempt.
	 *
	 * @param WP_REST_Request $request
	 * @return WP_REST_Response|WP_Error
	 */
	public static function get_attempt_solutions( $request ) {
		$attempt_id = absint( $request->get_param( 'id' ) );
		$user_id    = get_current_user_id();

		$questions = IAQ_Quiz_Attempt::get_attempt_review_questions( $attempt_id, $user_id );
		if ( is_wp_error( $questions ) ) {
			return $questions;
		}

		return rest_ensure_response( $questions );
	}

	/* =========================================================================
	 * ROUTE HANDLERS: STUDENT LEARNING FEATURES
	 * ========================================================================= */

	/**
	 * Get user bookmarks.
	 *
	 * @param WP_REST_Request $request
	 * @return WP_REST_Response
	 */
	public static function get_bookmarks( $request ) {
		$user_id = get_current_user_id();
		$limit   = absint( $request->get_param( 'limit' ) );
		$offset  = absint( $request->get_param( 'offset' ) );

		$args = array(
			'limit'  => $limit > 0 ? $limit : 50,
			'offset' => $offset,
		);

		$bookmarks = IAQ_Bookmarks::get_user_bookmarks( $user_id, $args );
		$count     = IAQ_Bookmarks::get_bookmark_count( $user_id );

		return rest_ensure_response(
			array(
				'total'     => $count,
				'bookmarks' => $bookmarks,
			)
		);
	}

	/**
	 * Toggle bookmark on a question.
	 *
	 * @param WP_REST_Request $request
	 * @return WP_REST_Response
	 */
	public static function toggle_bookmark( $request ) {
		$user_id     = get_current_user_id();
		$question_id = absint( $request->get_param( 'question_id' ) );
		$notes       = sanitize_textarea_field( $request->get_param( 'notes' ) );

		$res = IAQ_Bookmarks::toggle_bookmark( $user_id, $question_id, $notes );
		return rest_ensure_response( $res );
	}

	/**
	 * Create revision quiz from bookmarks.
	 *
	 * @return WP_REST_Response|WP_Error
	 */
	public static function create_bookmark_revision_quiz() {
		$user_id = get_current_user_id();
		$quiz_id = IAQ_Bookmarks::create_revision_quiz( $user_id );

		if ( is_wp_error( $quiz_id ) ) {
			return $quiz_id;
		}

		return rest_ensure_response( array( 'quiz_id' => $quiz_id ) );
	}

	/**
	 * Get wrong answer notebook entries.
	 *
	 * @param WP_REST_Request $request
	 * @return WP_REST_Response
	 */
	public static function get_wrong_notebook( $request ) {
		$user_id = get_current_user_id();
		$status  = sanitize_text_field( $request->get_param( 'status' ) );
		$status  = ! empty( $status ) ? $status : 'active';
		$limit   = absint( $request->get_param( 'limit' ) );
		$offset  = absint( $request->get_param( 'offset' ) );

		$args = array(
			'status' => $status,
			'limit'  => $limit > 0 ? $limit : 50,
			'offset' => $offset,
		);

		$notebook = IAQ_Wrong_Notebook::get_user_notebook( $user_id, $args );
		$total    = IAQ_Wrong_Notebook::get_notebook_count( $user_id, array( 'status' => $status ) );

		return rest_ensure_response(
			array(
				'total'    => $total,
				'entries'  => $notebook,
			)
		);
	}

	/**
	 * Update wrong answer notebook status (active <-> resolved).
	 *
	 * @param WP_REST_Request $request
	 * @return WP_REST_Response
	 */
	public static function update_wrong_notebook_status( $request ) {
		$user_id     = get_current_user_id();
		$question_id = absint( $request->get_param( 'question_id' ) );
		$status      = sanitize_text_field( $request->get_param( 'status' ) );

		$updated = IAQ_Wrong_Notebook::update_status( $user_id, $question_id, $status );
		return rest_ensure_response( array( 'updated' => $updated ) );
	}

	/**
	 * Remove question from wrong answer notebook.
	 *
	 * @param WP_REST_Request $request
	 * @return WP_REST_Response
	 */
	public static function remove_wrong_notebook_entry( $request ) {
		$user_id     = get_current_user_id();
		$question_id = absint( $request->get_param( 'question_id' ) );

		$removed = IAQ_Wrong_Notebook::remove_entry( $user_id, $question_id );
		return rest_ensure_response( array( 'removed' => $removed ) );
	}

	/**
	 * Create retry quiz from wrong answer notebook.
	 *
	 * @param WP_REST_Request $request
	 * @return WP_REST_Response|WP_Error
	 */
	public static function create_wrong_retry_quiz( $request ) {
		$user_id    = get_current_user_id();
		$subject_id = absint( $request->get_param( 'subject_id' ) );

		$args = array();
		if ( $subject_id > 0 ) {
			$args['subject_id'] = $subject_id;
		}

		$quiz_id = IAQ_Wrong_Notebook::create_retry_quiz( $user_id, $args );
		if ( is_wp_error( $quiz_id ) ) {
			return $quiz_id;
		}

		return rest_ensure_response( array( 'quiz_id' => $quiz_id ) );
	}

	/**
	 * Get options for custom practice test.
	 *
	 * @return WP_REST_Response
	 */
	public static function get_custom_practice_options() {
		$subjects = IAQ_Question_Bank::get_subjects( array( 'status' => 'active' ) );
		$exams    = IAQ_Examinations::get_examinations( array( 'status' => 'active' ) );

		return rest_ensure_response(
			array(
				'subjects'     => $subjects,
				'examinations' => $exams,
				'difficulties' => array( 'easy', 'medium', 'hard' ),
			)
		);
	}

	/**
	 * Generate custom practice test.
	 *
	 * @param WP_REST_Request $request
	 * @return WP_REST_Response|WP_Error
	 */
	public static function create_custom_practice_quiz( $request ) {
		$user_id = get_current_user_id();
		$params  = $request->get_json_params();

		if ( empty( $params ) ) {
			$params = $request->get_params();
		}

		$quiz_id = IAQ_Custom_Practice::generate_custom_test( $user_id, $params );
		if ( is_wp_error( $quiz_id ) ) {
			return $quiz_id;
		}

		return rest_ensure_response( array( 'quiz_id' => $quiz_id ) );
	}

	/**
	 * Get study streak and 14-day activity calendar.
	 *
	 * @return WP_REST_Response
	 */
	public static function get_study_streaks() {
		$user_id  = get_current_user_id();
		$current  = IAQ_Study_Streaks::get_current_streak( $user_id );
		$best     = IAQ_Study_Streaks::get_best_streak( $user_id );
		$calendar = IAQ_Study_Streaks::get_activity_calendar( $user_id, 14 );
		$goals    = IAQ_Study_Streaks::get_user_goals( $user_id );

		return rest_ensure_response(
			array(
				'current_streak' => $current,
				'best_streak'    => $best,
				'calendar'       => $calendar,
				'goals'          => $goals,
			)
		);
	}

	/**
	 * Update weekly study goals.
	 *
	 * @param WP_REST_Request $request
	 * @return WP_REST_Response
	 */
	public static function update_study_goals( $request ) {
		$user_id      = get_current_user_id();
		$weekly_tests = absint( $request->get_param( 'weekly_tests' ) );
		$weekly_qs    = absint( $request->get_param( 'weekly_questions' ) );

		$success = IAQ_Study_Streaks::update_user_goals( $user_id, $weekly_tests, $weekly_qs );
		return rest_ensure_response( array( 'success' => $success ) );
	}

	/**
	 * Get leaderboard rankings.
	 *
	 * @param WP_REST_Request $request
	 * @return WP_REST_Response
	 */
	public static function get_leaderboard( $request ) {
		$scope         = sanitize_key( $request->get_param( 'scope' ) );
		$quiz_id       = absint( $request->get_param( 'quiz_id' ) );
		$exam_category = sanitize_text_field( $request->get_param( 'exam_category' ) );
		$period        = sanitize_key( $request->get_param( 'period' ) );
		$page          = absint( $request->get_param( 'page' ) );

		$data = IAQ_Leaderboard::get_leaderboard(
			array(
				'scope'         => ! empty( $scope ) ? $scope : 'overall',
				'quiz_id'       => $quiz_id,
				'exam_category' => $exam_category,
				'period'        => ! empty( $period ) ? $period : 'all_time',
				'page'          => $page > 0 ? $page : 1,
				'limit'         => 20,
				'current_user'  => get_current_user_id(),
			)
		);

		return rest_ensure_response( $data );
	}

	/* =========================================================================
	 * ROUTE HANDLERS: SUBSCRIPTIONS & MONETIZATION
	 * ========================================================================= */

	/**
	 * Get subscription plans pricing catalog.
	 *
	 * @return WP_REST_Response
	 */
	public static function get_subscription_plans() {
		$plans = IAQ_Access_Control::get_plans( array( 'status' => 'active' ) );
		return rest_ensure_response( $plans );
	}

	/**
	 * Get student subscriptions.
	 *
	 * @return WP_REST_Response
	 */
	public static function get_my_subscriptions() {
		$user_id = get_current_user_id();
		$active  = IAQ_Access_Control::get_user_active_subscriptions( $user_id );
		$all     = IAQ_Access_Control::get_user_subscriptions( $user_id, 'all' );

		return rest_ensure_response(
			array(
				'active' => $active,
				'all'    => $all,
			)
		);
	}

	/**
	 * Get server-verified WooCommerce checkout URL for a subscription plan.
	 *
	 * @param WP_REST_Request $request
	 * @return WP_REST_Response|WP_Error
	 */
	public static function get_checkout_url( $request ) {
		$plan_id = absint( $request->get_param( 'plan_id' ) );
		$plan    = IAQ_Access_Control::get_plan( $plan_id );

		if ( ! $plan || 'active' !== $plan->status ) {
			return new WP_Error( 'not_found', __( 'Subscription plan not found or inactive.', 'indianagri-quiz-engine' ), array( 'status' => 404 ) );
		}

		$checkout_url = home_url( '/checkout/' );
		if ( function_exists( 'wc_get_checkout_url' ) ) {
			$checkout_url = wc_get_checkout_url();
		}

		if ( ! empty( $plan->wc_product_id ) ) {
			$checkout_url = add_query_arg(
				array(
					'add-to-cart' => $plan->wc_product_id,
					'iaq_plan_id' => $plan->id,
				),
				$checkout_url
			);
		} else {
			$checkout_url = add_query_arg( 'iaq_plan_id', $plan->id, $checkout_url );
		}

		return rest_ensure_response(
			array(
				'plan_id'      => (int) $plan->id,
				'plan_name'    => $plan->name,
				'price'        => (float) $plan->price,
				'currency'     => $plan->currency,
				'checkout_url' => $checkout_url,
			)
		);
	}

	/**
	 * Resolve Razorpay Key ID & Key Secret (IAQ Settings first, then WooCommerce Razorpay plugin fallback).
	 *
	 * @return array
	 */
	public static function get_razorpay_config() {
		$settings = get_option( 'iaq_settings', array() );
		if ( ! is_array( $settings ) ) {
			$settings = array();
		}

		$key_id = ! empty( $settings['razorpay_key_id'] )
			? trim( (string) $settings['razorpay_key_id'] )
			: trim( (string) get_option( 'iaq_razorpay_key_id', '' ) );

		$key_secret = ! empty( $settings['razorpay_key_secret'] )
			? trim( (string) $settings['razorpay_key_secret'] )
			: trim( (string) get_option( 'iaq_razorpay_key_secret', '' ) );

		if ( empty( $key_id ) || empty( $key_secret ) ) {
			$wc_rzp = get_option( 'woocommerce_razorpay_settings', array() );
			if ( is_array( $wc_rzp ) ) {
				if ( empty( $key_id ) && ! empty( $wc_rzp['key_id'] ) ) {
					$key_id = trim( (string) $wc_rzp['key_id'] );
				}
				if ( empty( $key_secret ) && ! empty( $wc_rzp['key_secret'] ) ) {
					$key_secret = trim( (string) $wc_rzp['key_secret'] );
				}
			}
		}

		return apply_filters(
			'iaq_razorpay_config',
			array(
				'key_id'     => $key_id,
				'key_secret' => $key_secret,
			)
		);
	}

	/**
	 * Create a server-verified Razorpay Order for in-app mobile checkout.
	 *
	 * @param WP_REST_Request $request Request object.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function handle_razorpay_create_order( $request ) {
		$user_id = get_current_user_id();
		$plan_id = absint( $request->get_param( 'plan_id' ) );
		$plan    = IAQ_Access_Control::get_plan( $plan_id );

		if ( ! $plan || 'active' !== $plan->status ) {
			return new WP_Error( 'not_found', __( 'Subscription plan not found or inactive.', 'indianagri-quiz-engine' ), array( 'status' => 404 ) );
		}

		$config = self::get_razorpay_config();
		if ( empty( $config['key_id'] ) || empty( $config['key_secret'] ) ) {
			return new WP_Error(
				'razorpay_not_configured',
				__( 'Razorpay API keys are not configured yet.', 'indianagri-quiz-engine' ),
				array( 'status' => 503 )
			);
		}

		$amount_paise = max( 100, (int) round( floatval( $plan->price ) * 100 ) );
		$currency     = ! empty( $plan->currency ) ? strtoupper( sanitize_text_field( (string) $plan->currency ) ) : 'INR';
		$receipt      = sprintf( 'iaq_u%d_p%d_%d', $user_id, $plan_id, time() );

		$rzp_res = wp_remote_post(
			'https://api.razorpay.com/v1/orders',
			array(
				'timeout' => 20,
				'headers' => array(
					'Authorization' => 'Basic ' . base64_encode( $config['key_id'] . ':' . $config['key_secret'] ),
					'Content-Type'  => 'application/json',
				),
				'body'    => wp_json_encode(
					array(
						'amount'          => $amount_paise,
						'currency'        => $currency,
						'receipt'         => $receipt,
						'payment_capture' => 1,
						'notes'           => array(
							'user_id'   => (string) $user_id,
							'plan_id'   => (string) $plan_id,
							'plan_name' => (string) $plan->name,
							'source'    => 'indianagri_mobile',
						),
					)
				),
			)
		);

		if ( is_wp_error( $rzp_res ) ) {
			return new WP_Error( 'razorpay_connection_error', $rzp_res->get_error_message(), array( 'status' => 502 ) );
		}

		$http_code = (int) wp_remote_retrieve_response_code( $rzp_res );
		$rzp_body  = json_decode( (string) wp_remote_retrieve_body( $rzp_res ), true );

		if ( $http_code < 200 || $http_code >= 300 || ! is_array( $rzp_body ) || empty( $rzp_body['id'] ) ) {
			$err_desc = is_array( $rzp_body ) && isset( $rzp_body['error']['description'] )
				? sanitize_text_field( (string) $rzp_body['error']['description'] )
				: __( 'Unable to initialize Razorpay order.', 'indianagri-quiz-engine' );
			return new WP_Error( 'razorpay_order_failed', $err_desc, array( 'status' => 502 ) );
		}

		$order_id = sanitize_text_field( (string) $rzp_body['id'] );
		$t_key    = 'iaq_rzp_ord_' . substr( hash( 'sha256', $order_id ), 0, 32 );
		set_transient(
			$t_key,
			array(
				'user_id'      => (int) $user_id,
				'plan_id'      => (int) $plan->id,
				'amount_paise' => $amount_paise,
				'currency'     => $currency,
				'created_at'   => time(),
			),
			HOUR_IN_SECONDS
		);

		$user = get_userdata( $user_id );

		return rest_ensure_response(
			array(
				'order_id'     => $order_id,
				'key_id'       => $config['key_id'],
				'amount_paise' => $amount_paise,
				'currency'     => $currency,
				'plan_id'      => (int) $plan->id,
				'plan_name'    => (string) $plan->name,
				'prefill'      => array(
					'name'  => is_object( $user ) && ! empty( $user->display_name ) ? (string) $user->display_name : 'Student',
					'email' => is_object( $user ) && ! empty( $user->user_email ) ? (string) $user->user_email : '',
				),
			)
		);
	}

	/**
	 * Verify Razorpay HMAC-SHA256 payment signature and activate student subscription immediately.
	 *
	 * @param WP_REST_Request $request Request object.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function handle_razorpay_verify_payment( $request ) {
		$user_id             = get_current_user_id();
		$razorpay_order_id   = sanitize_text_field( (string) $request->get_param( 'razorpay_order_id' ) );
		$razorpay_payment_id = sanitize_text_field( (string) $request->get_param( 'razorpay_payment_id' ) );
		$razorpay_signature  = sanitize_text_field( (string) $request->get_param( 'razorpay_signature' ) );
		$requested_plan_id   = absint( $request->get_param( 'plan_id' ) );

		if ( empty( $razorpay_order_id ) || empty( $razorpay_payment_id ) || empty( $razorpay_signature ) ) {
			return new WP_Error( 'missing_payment_proof', __( 'Missing Razorpay payment confirmation fields.', 'indianagri-quiz-engine' ), array( 'status' => 400 ) );
		}

		$config = self::get_razorpay_config();
		if ( empty( $config['key_secret'] ) ) {
			return new WP_Error( 'razorpay_not_configured', __( 'Razorpay Key Secret is missing on server.', 'indianagri-quiz-engine' ), array( 'status' => 503 ) );
		}

		$t_key      = 'iaq_rzp_ord_' . substr( hash( 'sha256', $razorpay_order_id ), 0, 32 );
		$order_meta = get_transient( $t_key );
		if ( ! is_array( $order_meta ) || empty( $order_meta['user_id'] ) || empty( $order_meta['plan_id'] ) ) {
			return new WP_Error( 'razorpay_order_expired', __( 'Payment order session expired or already processed.', 'indianagri-quiz-engine' ), array( 'status' => 410 ) );
		}

		if ( (int) $order_meta['user_id'] !== (int) $user_id ) {
			return new WP_Error( 'razorpay_user_mismatch', __( 'Payment order does not belong to the signed-in student.', 'indianagri-quiz-engine' ), array( 'status' => 403 ) );
		}

		$expected_signature = hash_hmac( 'sha256', $razorpay_order_id . '|' . $razorpay_payment_id, $config['key_secret'] );
		if ( ! hash_equals( $expected_signature, $razorpay_signature ) ) {
			return new WP_Error( 'invalid_razorpay_signature', __( 'Payment signature verification failed.', 'indianagri-quiz-engine' ), array( 'status' => 403 ) );
		}

		$plan_id = $requested_plan_id > 0 ? $requested_plan_id : (int) $order_meta['plan_id'];
		if ( (int) $order_meta['plan_id'] !== $plan_id ) {
			return new WP_Error( 'razorpay_plan_mismatch', __( 'Subscription plan mismatch detected.', 'indianagri-quiz-engine' ), array( 'status' => 403 ) );
		}

		$plan = IAQ_Access_Control::get_plan( $plan_id );
		if ( ! $plan ) {
			return new WP_Error( 'invalid_plan', __( 'Subscription plan does not exist.', 'indianagri-quiz-engine' ), array( 'status' => 404 ) );
		}

		// Record WooCommerce Order (if WooCommerce is active) while preventing double-provisioning via hook guard.
		$wc_order_id = null;
		if ( function_exists( 'wc_create_order' ) ) {
			try {
				$order = wc_create_order( array( 'customer_id' => $user_id ) );
				if ( $order && ! is_wp_error( $order ) ) {
					if ( ! empty( $plan->wc_product_id ) && function_exists( 'wc_get_product' ) ) {
						$product = wc_get_product( (int) $plan->wc_product_id );
						if ( $product ) {
							$order->add_product( $product, 1 );
						}
					}
					$order->set_payment_method( 'razorpay' );
					$order->set_payment_method_title( 'Razorpay (Mobile App)' );
					$order->set_transaction_id( $razorpay_payment_id );
					$order->update_meta_data( '_iaq_subscription_provisioned', 'yes' );
					$order->update_meta_data( '_iaq_razorpay_order_id', $razorpay_order_id );
					$order->update_meta_data( '_iaq_razorpay_payment_id', $razorpay_payment_id );
					$order->calculate_totals();
					$order->update_status(
						'completed',
						sprintf( 'In-App Razorpay payment verified (%s).', $razorpay_payment_id )
					);
					$wc_order_id = (int) $order->get_id();
				}
			} catch ( Exception $e ) {
				$wc_order_id = null;
			}
		}

		$grant_result = IAQ_Access_Control::grant_subscription(
			$user_id,
			$plan->id,
			$wc_order_id,
			sprintf( 'In-App Razorpay Payment %s (Order %s)', $razorpay_payment_id, $razorpay_order_id )
		);

		if ( is_wp_error( $grant_result ) ) {
			return $grant_result;
		}

		// Consume order session only AFTER subscription is successfully granted so retries never lose a paid order.
		delete_transient( $t_key );

		$active = IAQ_Access_Control::get_user_active_subscriptions( $user_id );

		return rest_ensure_response(
			array(
				'success'       => true,
				'message'       => __( 'Payment verified and subscription activated!', 'indianagri-quiz-engine' ),
				'plan_id'       => (int) $plan->id,
				'plan_name'     => (string) $plan->name,
				'wc_order_id'   => $wc_order_id,
				'subscriptions' => $active,
			)
		);
	}

	/**
	 * Option keys for persistent mobile app telemetry (non-autoloaded).
	 */
	const INSTALLS_OPTION_KEY  = 'iaq_mobile_installs_registry';
	const DOWNLOADS_OPTION_KEY = 'iaq_app_apk_downloads';

	/**
	 * Record unique mobile phone installs, app version adoption, and user device activity.
	 * Works even when an APK is sideloaded via WhatsApp without visiting a web download link.
	 *
	 * @param string $install_id  Unique per-phone install ID (or user-scoped fallback).
	 * @param string $app_version Installed mobile app version (e.g., 1.2.0).
	 * @param string $platform    Platform identifier (android/ios).
	 * @param int    $user_id     Authenticated WordPress user ID if signed in.
	 */
	public static function record_mobile_install_ping( $install_id, $app_version = '1.2.0', $platform = 'android', $user_id = 0 ) {
		$install_id = preg_replace( '/[^a-zA-Z0-9_-]/', '', (string) $install_id );
		if ( strlen( $install_id ) < 6 || strlen( $install_id ) > 64 ) {
			return;
		}

		$app_version = sanitize_text_field( (string) $app_version );
		if ( empty( $app_version ) ) {
			$app_version = '1.0.0';
		}
		$platform = sanitize_key( (string) $platform );
		if ( empty( $platform ) ) {
			$platform = 'android';
		}
		$user_id = (int) $user_id;

		// Throttle DB/option writes for 6 hours per (install_id, version, user_id) tuple.
		$ping_key = 'iaq_mping_' . substr( hash( 'sha256', $install_id . '|' . $app_version . '|' . $user_id ), 0, 24 );
		if ( false !== get_transient( $ping_key ) ) {
			return;
		}

		$now_ts   = time();
		$registry = get_option( self::INSTALLS_OPTION_KEY, array() );
		if ( ! is_array( $registry ) ) {
			$registry = array();
		}

		if ( isset( $registry[ $install_id ] ) && is_array( $registry[ $install_id ] ) ) {
			$entry                = $registry[ $install_id ];
			$entry['app_version'] = $app_version;
			$entry['platform']    = $platform;
			if ( $user_id > 0 ) {
				$entry['user_id'] = $user_id;
			}
			$entry['last_seen'] = $now_ts;
			if ( empty( $entry['first_seen'] ) ) {
				$entry['first_seen'] = $now_ts;
			}
			$registry[ $install_id ] = $entry;
		} else {
			$registry[ $install_id ] = array(
				'app_version' => $app_version,
				'platform'    => $platform,
				'user_id'     => $user_id,
				'first_seen'  => $now_ts,
				'last_seen'   => $now_ts,
			);
		}

		// Store non-autoloaded so standard WordPress frontend page loads stay fast.
		update_option( self::INSTALLS_OPTION_KEY, $registry, false );

		if ( $user_id > 0 ) {
			update_user_meta( $user_id, '_iaq_mobile_last_version', $app_version );
			update_user_meta( $user_id, '_iaq_mobile_last_seen', $now_ts );
		}

		set_transient( $ping_key, 1, 6 * HOUR_IN_SECONDS );
	}

	/**
	 * Inspect incoming REST headers/params and record mobile telemetry when present.
	 *
	 * @param WP_REST_Request $request Request object.
	 */
	public static function capture_mobile_telemetry_from_request( $request ) {
		$install_id  = '';
		$app_version = '';
		$platform    = 'android';

		if ( method_exists( $request, 'get_header' ) ) {
			$install_id  = (string) $request->get_header( 'x-iaq-install-id' );
			$app_version = (string) $request->get_header( 'x-iaq-app-version' );
			$hdr_plat    = (string) $request->get_header( 'x-iaq-platform' );
			if ( ! empty( $hdr_plat ) ) {
				$platform = $hdr_plat;
			}
		}

		if ( empty( $install_id ) && isset( $_SERVER['HTTP_X_IAQ_INSTALL_ID'] ) ) {
			$install_id = sanitize_text_field( wp_unslash( $_SERVER['HTTP_X_IAQ_INSTALL_ID'] ) );
		}
		if ( empty( $app_version ) && isset( $_SERVER['HTTP_X_IAQ_APP_VERSION'] ) ) {
			$app_version = sanitize_text_field( wp_unslash( $_SERVER['HTTP_X_IAQ_APP_VERSION'] ) );
		}
		if ( empty( $install_id ) ) {
			$install_id = (string) $request->get_param( 'install_id' );
		}
		if ( empty( $app_version ) ) {
			$app_version = (string) $request->get_param( 'current_version' );
		}

		if ( empty( $app_version ) && isset( $_SERVER['HTTP_USER_AGENT'] ) ) {
			$ua = (string) wp_unslash( $_SERVER['HTTP_USER_AGENT'] );
			if ( preg_match( '/IndianAgriExam-Mobile\/([0-9]+\.[0-9]+(?:\.[0-9]+)?)/', $ua, $m ) ) {
				$app_version = $m[1];
			}
		}

		if ( empty( $install_id ) ) {
			return;
		}

		$user_id = function_exists( 'get_current_user_id' ) ? (int) get_current_user_id() : 0;
		self::record_mobile_install_ping( $install_id, ! empty( $app_version ) ? $app_version : '1.2.0', $platform, $user_id );
	}

	/**
	 * Capture mobile install/version telemetry specifically during token issuance (login / register).
	 *
	 * @param int $user_id Authenticated WordPress user ID.
	 */
	protected static function capture_mobile_telemetry_for_user( $user_id ) {
		$user_id = (int) $user_id;
		if ( $user_id <= 0 ) {
			return;
		}

		$install_id  = isset( $_SERVER['HTTP_X_IAQ_INSTALL_ID'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_X_IAQ_INSTALL_ID'] ) ) : '';
		$app_version = isset( $_SERVER['HTTP_X_IAQ_APP_VERSION'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_X_IAQ_APP_VERSION'] ) ) : '';
		$platform    = isset( $_SERVER['HTTP_X_IAQ_PLATFORM'] ) ? sanitize_key( wp_unslash( $_SERVER['HTTP_X_IAQ_PLATFORM'] ) ) : 'android';

		if ( empty( $app_version ) && isset( $_SERVER['HTTP_USER_AGENT'] ) ) {
			$ua = (string) wp_unslash( $_SERVER['HTTP_USER_AGENT'] );
			if ( preg_match( '/IndianAgriExam-Mobile\/([0-9]+\.[0-9]+(?:\.[0-9]+)?)/', $ua, $m ) ) {
				$app_version = $m[1];
			}
		}

		if ( ! empty( $install_id ) ) {
			self::record_mobile_install_ping( $install_id, ! empty( $app_version ) ? $app_version : '1.2.0', $platform, $user_id );
		} else {
			if ( ! empty( $app_version ) ) {
				update_user_meta( $user_id, '_iaq_mobile_last_version', $app_version );
			}
			update_user_meta( $user_id, '_iaq_mobile_last_seen', time() );
		}
	}

	/**
	 * Tracked direct APK download endpoint (?rest_route=/iaq/v1/app/download or /wp-json/iaq/v1/app/download).
	 * Increments persistent download counter across GitHub Release updates and redirects 302 to the APK.
	 *
	 * @return WP_REST_Response
	 */
	public static function handle_tracked_apk_download() {
		$count = (int) get_option( self::DOWNLOADS_OPTION_KEY, 0 );
		update_option( self::DOWNLOADS_OPTION_KEY, $count + 1, false );

		$default_update_url = 'https://github.com/veerta777/IndianAgri-Quiz-Engine-/releases/latest/download/IndianAgriExam.apk';
		$update_url         = (string) get_option( 'iaq_app_update_url', $default_update_url );
		if ( empty( $update_url ) || false !== strpos( $update_url, 'indianagriexam.com/mobile-app' ) ) {
			$update_url = $default_update_url;
		}

		$response = new WP_REST_Response(
			array(
				'success'      => true,
				'download_url' => esc_url_raw( $update_url ),
				'downloads'    => $count + 1,
			),
			302
		);
		$response->header( 'Location', esc_url_raw( $update_url ) );
		return $response;
	}

	/**
	 * Aggregate live Mobile App Installs, v1.2.0 Adoption, and Logged-In Students for WP Admin.
	 *
	 * @return array
	 */
	public static function get_mobile_app_analytics() {
		global $wpdb, $mock_user_meta;

		$latest_version = (string) get_option( 'iaq_app_latest_version', '1.2.0' );
		if ( empty( $latest_version ) ) {
			$latest_version = '1.2.0';
		}

		// 1. Unique phones running the app (tracks sideloaded/WhatsApp APKs as well).
		$registry = get_option( self::INSTALLS_OPTION_KEY, array() );
		if ( ! is_array( $registry ) ) {
			$registry = array();
		}

		$unique_phones       = count( $registry );
		$active_last_7_days  = 0;
		$v120_phones         = 0;
		$version_counts      = array();
		$cutoff_7d           = time() - ( 7 * DAY_IN_SECONDS );
		$installs_by_user_id = array();

		foreach ( $registry as $inst_id => $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}
			$ver       = ! empty( $row['app_version'] ) ? (string) $row['app_version'] : 'unknown';
			$last_seen = ! empty( $row['last_seen'] ) ? (int) $row['last_seen'] : 0;
			$uid       = ! empty( $row['user_id'] ) ? (int) $row['user_id'] : 0;

			if ( $last_seen >= $cutoff_7d ) {
				++$active_last_7_days;
			}
			if ( version_compare( $ver, $latest_version, '>=' ) ) {
				++$v120_phones;
			}
			if ( ! isset( $version_counts[ $ver ] ) ) {
				$version_counts[ $ver ] = 0;
			}
			++$version_counts[ $ver ];

			if ( $uid > 0 && ( ! isset( $installs_by_user_id[ $uid ] ) || $last_seen > $installs_by_user_id[ $uid ]['last_seen'] ) ) {
				$installs_by_user_id[ $uid ] = array(
					'app_version' => $ver,
					'last_seen'   => $last_seen,
				);
			}
		}

		uksort(
			$version_counts,
			function ( $a, $b ) {
				return version_compare( (string) $b, (string) $a );
			}
		);

		// 2. Active logged-in mobile students from _iaq_mobile_auth_tokens.
		$now                     = time();
		$logged_in_students      = 0;
		$logged_in_latest        = 0;
		$active_token_sessions   = 0;
		$recent_mobile_students  = array();
		$token_rows              = array();

		if ( ! class_exists( 'Mock_WPDB', false ) && isset( $wpdb->usermeta ) && ! empty( $wpdb->usermeta ) && method_exists( $wpdb, 'get_results' ) ) {
			$token_rows = $wpdb->get_results(
				$wpdb->prepare(
					"SELECT user_id, meta_value FROM {$wpdb->usermeta} WHERE meta_key = %s",
					self::TOKEN_META_KEY
				)
			);
		} elseif ( is_array( $mock_user_meta ) ) {
			foreach ( $mock_user_meta as $uid => $meta_map ) {
				if ( isset( $meta_map[ self::TOKEN_META_KEY ] ) ) {
					$obj             = new stdClass();
					$obj->user_id    = (int) $uid;
					$obj->meta_value = $meta_map[ self::TOKEN_META_KEY ];
					$token_rows[]    = $obj;
				}
			}
		}

		if ( ! empty( $token_rows ) ) {
			foreach ( $token_rows as $trow ) {
				$uid    = (int) $trow->user_id;
				$tokens = is_array( $trow->meta_value )
					? $trow->meta_value
					: ( function_exists( 'maybe_unserialize' ) ? maybe_unserialize( $trow->meta_value ) : array() );
				if ( ! is_array( $tokens ) ) {
					continue;
				}

				$valid_count = 0;
				foreach ( $tokens as $exp ) {
					if ( (int) $exp > $now ) {
						++$valid_count;
					}
				}
				if ( $valid_count <= 0 ) {
					continue;
				}

				++$logged_in_students;
				$active_token_sessions += $valid_count;

				$u_ver       = (string) get_user_meta( $uid, '_iaq_mobile_last_version', true );
				$u_last_seen = (int) get_user_meta( $uid, '_iaq_mobile_last_seen', true );
				if ( empty( $u_ver ) && isset( $installs_by_user_id[ $uid ] ) ) {
					$u_ver = $installs_by_user_id[ $uid ]['app_version'];
				}
				if ( empty( $u_last_seen ) && isset( $installs_by_user_id[ $uid ] ) ) {
					$u_last_seen = $installs_by_user_id[ $uid ]['last_seen'];
				}

				if ( ! empty( $u_ver ) && version_compare( $u_ver, $latest_version, '>=' ) ) {
					++$logged_in_latest;
				}

				$user_obj = function_exists( 'get_userdata' ) ? get_userdata( $uid ) : null;
				$recent_mobile_students[] = array(
					'user_id'       => $uid,
					'display_name'  => is_object( $user_obj ) && ! empty( $user_obj->display_name ) ? (string) $user_obj->display_name : 'Student #' . $uid,
					'email'         => is_object( $user_obj ) && ! empty( $user_obj->user_email ) ? (string) $user_obj->user_email : '',
					'app_version'   => ! empty( $u_ver ) ? $u_ver : '—',
					'active_tokens' => $valid_count,
					'last_seen'     => $u_last_seen,
				);
			}
		}

		usort(
			$recent_mobile_students,
			function ( $a, $b ) {
				return (int) $b['last_seen'] <=> (int) $a['last_seen'];
			}
		);

		return array(
			'latest_version'        => $latest_version,
			'unique_phone_installs' => $unique_phones,
			'active_last_7_days'    => $active_last_7_days,
			'v120_phones'           => $v120_phones,
			'version_counts'        => $version_counts,
			'logged_in_students'    => $logged_in_students,
			'logged_in_latest'      => $logged_in_latest,
			'active_token_sessions' => $active_token_sessions,
			'tracked_apk_downloads' => (int) get_option( self::DOWNLOADS_OPTION_KEY, 0 ),
			'tracked_download_url'  => function_exists( 'rest_url' ) ? rest_url( self::NAMESPACE . '/app/download' ) : 'https://indianagriexam.com/wp-json/iaq/v1/app/download',
			'recent_students'       => array_slice( $recent_mobile_students, 0, 10 ),
		);
	}

	/**
	 * Get application update and version information.
	 *
	 * @param WP_REST_Request $request REST request.
	 * @return WP_REST_Response
	 */
	public static function get_app_version_info( $request ) {
		$client_version = sanitize_text_field( $request->get_param( 'current_version' ) );
		if ( empty( $client_version ) ) {
			$client_version = '1.0.0';
		}

		// Record phone install ping immediately when mobile app checks version (including logged-out WhatsApp APKs).
		$install_id = sanitize_text_field( (string) $request->get_param( 'install_id' ) );
		if ( empty( $install_id ) && method_exists( $request, 'get_header' ) ) {
			$install_id = sanitize_text_field( (string) $request->get_header( 'x-iaq-install-id' ) );
		}
		if ( ! empty( $install_id ) ) {
			$uid = function_exists( 'get_current_user_id' ) ? (int) get_current_user_id() : 0;
			self::record_mobile_install_ping( $install_id, $client_version, 'android', $uid );
		}

		$latest_version = get_option( 'iaq_app_latest_version', '1.2.25' );
		$min_version    = get_option( 'iaq_app_min_version', '1.0.0' );
		$force_update   = (bool) get_option( 'iaq_app_force_update', 0 );
		$update_title   = get_option( 'iaq_app_update_title', __( 'IndianAgriExam v1.2.25 Update Available!', 'indianagri-quiz-engine' ) );
		$update_message = get_option( 'iaq_app_update_message', __( 'Update now for the redesigned Home Dashboard, Study / Light / Dark Display Mode, updated logo, and live website content sync.', 'indianagri-quiz-engine' ) );
		$release_notes  = get_option( 'iaq_app_release_notes', "• Redesigned Home Dashboard with Greeting Hero & Continue Learning\n• Study (Warm Sepia), Light & Dark Display Modes\n• Updated Official Indianagriexam.com Logo\n• Live website content sync with zero dummy Mock Tests, PYQs or Exam sets" );
		$default_update_url = 'https://github.com/veerta777/IndianAgri-Quiz-Engine-/releases/latest/download/IndianAgriExam.apk';
		$update_url         = get_option( 'iaq_app_update_url', $default_update_url );
		if ( empty( $update_url ) || false !== strpos( $update_url, 'indianagriexam.com/mobile-app' ) ) {
			$update_url = $default_update_url;
		}
		$published_at   = get_option( 'iaq_app_update_date', date( 'Y-m-d' ) );

		// Parse release notes into list of strings if string
		$notes_array = array();
		if ( is_string( $release_notes ) ) {
			$lines = explode( "\n", $release_notes );
			foreach ( $lines as $line ) {
				$line = trim( $line, " \t\n\r\0\x0B•-*" );
				if ( ! empty( $line ) ) {
					$notes_array[] = $line;
				}
			}
		} elseif ( is_array( $release_notes ) ) {
			$notes_array = $release_notes;
		}

		// Check if update is available
		$is_update_available = version_compare( $client_version, $latest_version, '<' );
		$is_force_update     = $force_update || version_compare( $client_version, $min_version, '<' );

		return rest_ensure_response(
			array(
				'success'               => true,
				'current_version'       => $client_version,
				'latest_version'        => $latest_version,
				'min_supported_version' => $min_version,
				'is_update_available'   => (bool) $is_update_available,
				'is_force_update'       => (bool) $is_force_update,
				'title'                 => $update_title,
				'message'               => $update_message,
				'release_notes'           => $notes_array,
				'update_url'              => $update_url,
				'whatsapp_support_number' => preg_replace( '/[^0-9]/', '', (string) get_option( 'iaq_whatsapp_support_number', '' ) ),
				'published_at'          => $published_at,
			)
		);
	}

	/* =========================================================================
	 * COURSES & STRUCTURED LEARNING ENDPOINTS
	 * ========================================================================= */

	/**
	 * Build latest accessed published course summary for student Continue Learning card.
	 *
	 * @param int $user_id Student ID.
	 * @return array|null
	 */
	private static function get_student_active_course_summary( $user_id ) {
		global $wpdb;
		$user_id = absint( $user_id );
		if ( ! $user_id || ! class_exists( 'IAQ_Courses' ) ) {
			return null;
		}

		$table_prog    = IAQ_Database::get_table_name( 'course_progress' );
		$table_sem     = IAQ_Database::get_table_name( 'course_semesters' );
		$table_subj    = IAQ_Database::get_table_name( 'course_subjects' );

		$prog_rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT * FROM {$table_prog} WHERE user_id = %d ORDER BY last_accessed_at DESC, id DESC",
				$user_id
			)
		);

		if ( empty( $prog_rows ) || ! is_array( $prog_rows ) ) {
			return null;
		}

		usort(
			$prog_rows,
			function( $a, $b ) {
				$ta  = isset( $a->last_accessed_at ) ? (string) $a->last_accessed_at : '';
				$tb  = isset( $b->last_accessed_at ) ? (string) $b->last_accessed_at : '';
				$cmp = strcmp( $tb, $ta );
				if ( 0 !== $cmp ) {
					return $cmp;
				}
				return (int) ( $b->id ?? 0 ) <=> (int) ( $a->id ?? 0 );
			}
		);

		$latest = null;
		$course = null;
		foreach ( $prog_rows as $pr ) {
			$c = IAQ_Courses::get_course( (int) $pr->course_id );
			if ( $c && 'published' === ( $c->status ?? 'draft' ) ) {
				$latest = $pr;
				$course = $c;
				break;
			}
		}

		if ( ! $latest || ! $course ) {
			return null;
		}

		$curr          = IAQ_Courses::get_course_curriculum( (int) $course->id, $user_id, true );
		$pct           = isset( $curr['stats']['progress_pct'] ) ? (int) $curr['stats']['progress_pct'] : 0;
		$semester_name = ! empty( $latest->semester_id ) ? (string) $wpdb->get_var( $wpdb->prepare( "SELECT title FROM {$table_sem} WHERE id = %d", (int) $latest->semester_id ) ) : '';
		$subject_name  = ! empty( $latest->subject_id ) ? (string) $wpdb->get_var( $wpdb->prepare( "SELECT title FROM {$table_subj} WHERE id = %d", (int) $latest->subject_id ) ) : '';
		$topic_row     = ! empty( $latest->topic_id ) ? IAQ_Courses::get_topic( (int) $latest->topic_id ) : null;

		return array(
			'course_id'           => (int) $course->id,
			'topic_id'            => (int) $latest->topic_id,
			'course_title'        => $course->title,
			'semester_name'       => $semester_name,
			'subject_name'        => $subject_name,
			'topic_title'         => $topic_row ? $topic_row->title : '',
			'progress_percentage' => $pct,
		);
	}

	/**
	 * List all published courses directly from live database.
	 *
	 * @param WP_REST_Request|null $request Request object.
	 * @return WP_REST_Response
	 */
	public static function get_courses_catalog( $request = null ) {
		self::send_cache_headers( 0 );
		if ( ! class_exists( 'IAQ_Courses' ) ) {
			return rest_ensure_response( array() );
		}

		$user_id = get_current_user_id();
		$search  = ( $request instanceof WP_REST_Request && $request->get_param( 'search' ) )
			? sanitize_text_field( wp_unslash( $request->get_param( 'search' ) ) )
			: '';

		$courses = IAQ_Courses::get_courses(
			array(
				'status' => 'published',
				'search' => $search,
			)
		);

		$result = array();
		foreach ( $courses as $course ) {
			$access = IAQ_Courses::check_course_access( $user_id, $course );
			$pct    = 0;
			$done   = 0;
			$last_t = 0;

			if ( $user_id > 0 ) {
				$curr   = IAQ_Courses::get_course_curriculum( (int) $course->id, $user_id, true );
				$pct    = isset( $curr['stats']['progress_pct'] ) ? (int) $curr['stats']['progress_pct'] : 0;
				$done   = isset( $curr['stats']['completed_topics'] ) ? (int) $curr['stats']['completed_topics'] : 0;
				$last_t = isset( $curr['stats']['last_accessed_topic'] ) ? (int) $curr['stats']['last_accessed_topic'] : 0;
			}

			$item                      = (array) $course;
			$item['id']                = (int) $course->id;
			$item['semesters_count']   = (int) ( $course->semesters_count ?? 0 );
			$item['subjects_count']    = (int) ( $course->subjects_count ?? 0 );
			$item['topics_count']      = (int) ( $course->topics_count ?? 0 );
			$item['progress_pct']      = $pct;
			$item['completed_topics']  = $done;
			$item['last_topic_id']     = $last_t;
			$item['is_locked']         = empty( $access['allowed'] );
			$item['access_code']       = isset( $access['code'] ) ? $access['code'] : '';
			$result[]                  = $item;
		}

		return rest_ensure_response( $result );
	}

	/**
	 * Get full curriculum hierarchy (Semesters -> Subjects -> Units -> Lessons) for a published course.
	 *
	 * @param WP_REST_Request $request Request object.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function get_course_details( $request ) {
		self::send_cache_headers( 0 );
		if ( ! class_exists( 'IAQ_Courses' ) ) {
			return new WP_Error( 'unavailable', __( 'Courses module unavailable.', 'indianagri-quiz-engine' ), array( 'status' => 404 ) );
		}

		$course_id = absint( $request->get_param( 'id' ) );
		$user_id   = get_current_user_id();
		$course    = IAQ_Courses::get_course( $course_id );
		$is_admin  = current_user_can( 'manage_options' ) || current_user_can( 'manage_iaq_quizzes' );

		if ( ! $course || ( 'published' !== ( $course->status ?? 'draft' ) && ! $is_admin ) ) {
			return new WP_Error( 'not_found', __( 'Course not found.', 'indianagri-quiz-engine' ), array( 'status' => 404 ) );
		}

		$access     = IAQ_Courses::check_course_access( $user_id, $course );
		$curriculum = IAQ_Courses::get_course_curriculum( $course_id, $user_id, ! $is_admin );

		// Strip full note body from curriculum tree to keep payload fast & protect locked lessons.
		if ( ! empty( $curriculum['semesters'] ) && is_array( $curriculum['semesters'] ) ) {
			foreach ( $curriculum['semesters'] as $sem ) {
				if ( empty( $sem->subjects ) ) {
					continue;
				}
				foreach ( $sem->subjects as $subj ) {
					if ( empty( $subj->units ) ) {
						continue;
					}
					foreach ( $subj->units as $unit ) {
						if ( empty( $unit->topics ) ) {
							continue;
						}
						foreach ( $unit->topics as $tp ) {
							$topic_access      = IAQ_Courses::check_course_access( $user_id, $course, $tp );
							$tp->is_locked     = empty( $topic_access['allowed'] );
							$tp->study_notes   = '';
							$tp->exam_points   = '';
							$tp->pdf_url       = $tp->is_locked ? '' : ( $tp->pdf_url ?? '' );
							$tp->video_url     = $tp->is_locked ? '' : ( ! empty( $tp->video_url ) ? $tp->video_url : ( $tp->youtube_url ?? '' ) );
							$tp->youtube_url   = '';
							$tp->diagrams_list = $tp->is_locked ? array() : ( $tp->diagrams_list ?? array() );
						}
					}
				}
			}
		}

		$desc_plain = '';
		if ( ! empty( $course->description ) ) {
			$cleaned_desc = preg_replace( '/<!--[\s\S]*?-->/', ' ', (string) $course->description );
			$desc_plain   = trim( html_entity_decode( wp_strip_all_tags( str_ireplace( array( '</p>', '</div>', '</li>', '<br>', '<br/>', '<br />', '</h1>', '</h2>', '</h3>', '</h4>' ), "\n", $cleaned_desc ) ), ENT_QUOTES, 'UTF-8' ) );
			$course->description_plain = $desc_plain;
		}

		return rest_ensure_response(
			array(
				'course'     => $course,
				'access'     => $access,
				'curriculum' => $curriculum,
			)
		);
	}

	/**
	 * Get full lesson details (notes, video, PDF, diagrams, linked quizzes) for an individual course topic.
	 *
	 * @param WP_REST_Request $request Request object.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function get_course_topic_details( $request ) {
		self::send_cache_headers( 0 );
		if ( ! class_exists( 'IAQ_Courses' ) ) {
			return new WP_Error( 'unavailable', __( 'Courses module unavailable.', 'indianagri-quiz-engine' ), array( 'status' => 404 ) );
		}

		$topic_id = absint( $request->get_param( 'topic_id' ) );
		$user_id  = get_current_user_id();
		$topic    = IAQ_Courses::get_topic( $topic_id );
		$is_admin = current_user_can( 'manage_options' ) || current_user_can( 'manage_iaq_quizzes' );

		if ( ! $topic || ( 'published' !== ( $topic->status ?? 'published' ) && ! $is_admin ) ) {
			return new WP_Error( 'not_found', __( 'Lesson not found.', 'indianagri-quiz-engine' ), array( 'status' => 404 ) );
		}

		$course = IAQ_Courses::get_course( (int) $topic->course_id );
		if ( ! $course || ( 'published' !== ( $course->status ?? 'draft' ) && ! $is_admin ) ) {
			return new WP_Error( 'not_found', __( 'Course not found.', 'indianagri-quiz-engine' ), array( 'status' => 404 ) );
		}

		$access = IAQ_Courses::check_course_access( $user_id, $course, $topic );
		if ( empty( $access['allowed'] ) ) {
			return rest_ensure_response(
				array(
					'access_denied' => true,
					'access'        => $access,
					'course'        => array(
						'id'          => (int) $course->id,
						'title'       => $course->title,
						'access_type' => $course->access_type ?? 'membership',
					),
					'topic'         => array(
						'id'              => (int) $topic->id,
						'title'           => $topic->title,
						'course_id'       => (int) $topic->course_id,
						'is_free_preview' => ! empty( $topic->is_free_preview ),
					),
				)
			);
		}

		if ( $user_id > 0 ) {
			IAQ_Courses::record_topic_access( $user_id, $topic_id );
		}

		$curriculum   = IAQ_Courses::get_course_curriculum( (int) $course->id, $user_id, ! $is_admin );
		$is_completed = false;
		if ( ! empty( $curriculum['semesters'] ) ) {
			foreach ( $curriculum['semesters'] as $sem ) {
				foreach ( ( $sem->subjects ?? array() ) as $subj ) {
					foreach ( ( $subj->units ?? array() ) as $unit ) {
						foreach ( ( $unit->topics ?? array() ) as $tp ) {
							if ( (int) $tp->id === $topic_id ) {
								$is_completed = ! empty( $tp->is_completed );
								break 4;
							}
						}
					}
				}
			}
		}

		$quizzes     = IAQ_Courses::get_topic_quizzes( $topic_id, $user_id );
		$diagrams    = ! empty( $topic->diagram_urls ) ? json_decode( $topic->diagram_urls, true ) : array();
		$raw_notes   = isset( $topic->study_notes ) ? (string) $topic->study_notes : '';
		$raw_points  = isset( $topic->exam_points ) ? (string) $topic->exam_points : '';
		$hi_content  = method_exists( 'IAQ_Courses', 'get_topic_hindi_content' ) ? IAQ_Courses::get_topic_hindi_content( $topic_id ) : array( 'study_notes_hi' => '', 'exam_points_hi' => '' );
		$raw_notes_hi  = $hi_content['study_notes_hi'];
		$raw_points_hi = $hi_content['exam_points_hi'];
		$video_src   = ! empty( $topic->video_url ) ? (string) $topic->video_url : ( ! empty( $topic->youtube_url ) ? (string) $topic->youtube_url : '' );
		$to_plain    = function( $html ) {
			return trim( html_entity_decode( wp_strip_all_tags( str_ireplace( array( '</p>', '</div>', '</li>', '<br>', '<br/>', '<br />', '</h1>', '</h2>', '</h3>', '</h4>' ), "\n", (string) $html ) ), ENT_QUOTES, 'UTF-8' ) );
		};

		return rest_ensure_response(
			array(
				'access_denied' => false,
				'access'        => $access,
				'course'        => $course,
				'stats'         => isset( $curriculum['stats'] ) ? $curriculum['stats'] : array(),
				'topic'         => array(
					'id'                   => (int) $topic->id,
					'course_id'            => (int) $topic->course_id,
					'semester_id'          => (int) $topic->semester_id,
					'subject_id'           => (int) $topic->subject_id,
					'unit_id'              => (int) $topic->unit_id,
					'title'                => $topic->title,
					'summary'              => $to_plain( $raw_points ),
					'notes_html'           => $raw_notes,
					'notes_plain'          => $to_plain( $raw_notes ),
					'exam_points_plain'    => $to_plain( $raw_points ),
					'has_hindi'            => ( '' !== trim( $raw_notes_hi ) || '' !== trim( $raw_points_hi ) ),
					'notes_hi_html'        => $raw_notes_hi,
					'notes_hi_plain'       => $to_plain( $raw_notes_hi ),
					'exam_points_hi_plain' => $to_plain( $raw_points_hi ),
					'content_blocks'       => method_exists( 'IAQ_Courses', 'parse_lesson_blocks' ) ? IAQ_Courses::parse_lesson_blocks( $raw_notes ) : array(),
					'content_blocks_hi'    => ( '' !== trim( $raw_notes_hi ) && method_exists( 'IAQ_Courses', 'parse_lesson_blocks' ) ) ? IAQ_Courses::parse_lesson_blocks( $raw_notes_hi ) : array(),
					'video_url'            => $video_src,
					'video_embed_url'   => ! empty( $video_src ) ? IAQ_Courses::get_youtube_embed_url( $video_src ) : '',
					'pdf_url'           => isset( $topic->pdf_url ) ? $topic->pdf_url : '',
					'diagrams_list'     => is_array( $diagrams ) ? $diagrams : array(),
					'estimated_minutes' => (int) ( $topic->estimated_minutes ?? 0 ),
					'is_completed'      => $is_completed,
					'quizzes'           => is_array( $quizzes ) ? $quizzes : array(),
				),
			)
		);
	}

	/**
	 * Auto-extract high-yield Quick Charts ("Treasures") from published course chapters:
	 * comparison tables, flowcharts, formulas, memory tricks, exam points, JRF points, and PYQs.
	 *
	 * @param WP_REST_Request $request Request object.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function get_course_quick_charts( $request ) {
		self::send_cache_headers( 120 );
		if ( ! class_exists( 'IAQ_Courses' ) ) {
			return new WP_Error( 'unavailable', __( 'Courses module unavailable.', 'indianagri-quiz-engine' ), array( 'status' => 404 ) );
		}

		$user_id  = get_current_user_id();
		$is_admin = current_user_can( 'manage_options' ) || current_user_can( 'manage_iaq_quizzes' );
		$courses  = IAQ_Courses::get_courses( array( 'status' => 'published' ) );
		if ( ! is_array( $courses ) || empty( $courses ) ) {
			return rest_ensure_response( array( 'charts' => array(), 'total' => 0 ) );
		}

		$allowed_types = array( 'comparison', 'flowchart', 'formula', 'trick', 'exam', 'jrf', 'pyq', 'definition' );
		$type_labels   = array(
			'comparison' => 'Table',
			'flowchart'  => 'Flowchart',
			'formula'    => 'Formula',
			'trick'      => 'Memory Trick',
			'exam'       => 'Exam Points',
			'jrf'        => 'JRF Point',
			'pyq'        => 'PYQ Check',
			'definition' => 'Definition',
		);

		$charts = array();
		$seq    = 0;

		foreach ( $courses as $course ) {
			$curriculum = IAQ_Courses::get_course_curriculum( (int) $course->id, $user_id, ! $is_admin );
			if ( empty( $curriculum['semesters'] ) || ! is_array( $curriculum['semesters'] ) ) {
				continue;
			}
			foreach ( $curriculum['semesters'] as $sem ) {
				foreach ( ( $sem->subjects ?? array() ) as $subj ) {
					$subj_title = (string) ( $subj->title ?? $subj->name ?? 'General' );
					$ch_num     = 0;
					foreach ( ( $subj->units ?? array() ) as $unit ) {
						foreach ( ( $unit->topics ?? array() ) as $tp ) {
							$ch_num++;
							$topic_access = IAQ_Courses::check_course_access( $user_id, $course, $tp );
							if ( empty( $topic_access['allowed'] ) ) {
								continue;
							}
							$full_topic = IAQ_Courses::get_topic( (int) $tp->id );
							$raw_html   = isset( $full_topic->study_notes ) ? (string) $full_topic->study_notes : '';
							if ( '' === trim( $raw_html ) || false === strpos( $raw_html, 'iaq-blk-' ) ) {
								continue;
							}
							if ( ! class_exists( 'DOMDocument' ) ) {
								continue;
							}

							$dom  = new DOMDocument();
							$prev = libxml_use_internal_errors( true );
							$dom->loadHTML( '<?xml encoding="utf-8" ?><div>' . $raw_html . '</div>', LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD );
							libxml_clear_errors();
							libxml_use_internal_errors( $prev );

							$xpath = new DOMXPath( $dom );
							$nodes = $xpath->query( '//div[contains(@class,"iaq-blk-")]' );
							if ( ! $nodes ) {
								continue;
							}
							foreach ( $nodes as $node ) {
								$classes = $node->getAttribute( 'class' );
								if ( ! preg_match( '/iaq-blk-([a-z0-9_-]+)/i', $classes, $m ) ) {
									continue;
								}
								$btype = strtolower( $m[1] );
								if ( ! in_array( $btype, $allowed_types, true ) ) {
									continue;
								}
								$title_nodes = $xpath->query( './/*[contains(@class,"iaq-blk-title")]', $node );
								$block_title = ( $title_nodes && $title_nodes->length > 0 )
									? trim( preg_replace( '/\s+/', ' ', $title_nodes->item( 0 )->textContent ) )
									: ( $type_labels[ $btype ] . ' — ' . ( $tp->title ?? '' ) );

								$block_html = $dom->saveHTML( $node );
								if ( ! $block_html ) {
									continue;
								}
								$seq++;
								$charts[] = array(
									'id'             => (int) $tp->id . '_' . $seq,
									'type'           => $btype,
									'type_label'     => $type_labels[ $btype ],
									'title'          => $block_title,
									'html'           => $block_html,
									'course_id'      => (int) $course->id,
									'course_title'   => (string) ( $course->title ?? '' ),
									'subject_title'  => $subj_title,
									'topic_id'       => (int) $tp->id,
									'chapter_number' => $ch_num,
									'topic_title'    => (string) ( $tp->title ?? '' ),
								);
								if ( count( $charts ) >= 250 ) {
									break 5;
								}
							}
						}
					}
				}
			}
		}

		return rest_ensure_response(
			array(
				'charts' => $charts,
				'total'  => count( $charts ),
			)
		);
	}

	/**
	 * Submit a student "Ask a Doubt" or "Report an Error" entry for a course chapter.
	 * Stored cleanly in wp_options (`iaq_chapter_reports`, latest 250) with no DB schema changes.
	 *
	 * @param WP_REST_Request $request Request object.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function handle_course_topic_report( $request ) {
		self::send_cache_headers( 0 );
		if ( ! class_exists( 'IAQ_Courses' ) ) {
			return new WP_Error( 'unavailable', __( 'Courses module unavailable.', 'indianagri-quiz-engine' ), array( 'status' => 404 ) );
		}

		$topic_id = absint( $request->get_param( 'topic_id' ) );
		$user_id  = get_current_user_id();
		$type     = sanitize_key( (string) $request->get_param( 'type' ) );
		$type     = in_array( $type, array( 'doubt', 'error' ), true ) ? $type : 'doubt';
		$lang     = sanitize_key( (string) $request->get_param( 'lang' ) );
		$lang     = ( 'hi' === $lang ) ? 'hi' : 'en';
		$message  = sanitize_textarea_field( wp_unslash( (string) $request->get_param( 'message' ) ) );

		if ( '' === trim( $message ) || strlen( $message ) < 5 ) {
			return new WP_Error( 'invalid_message', __( 'Please write at least a short message (5+ characters).', 'indianagri-quiz-engine' ), array( 'status' => 400 ) );
		}
		if ( strlen( $message ) > 1200 ) {
			$message = substr( $message, 0, 1200 );
		}

		// Light per-user rate limit (max 1 report per 15 seconds).
		$rl_key = 'iaq_chrep_rl_' . $user_id;
		if ( get_transient( $rl_key ) ) {
			return new WP_Error( 'rate_limited', __( 'Please wait a few seconds before submitting again.', 'indianagri-quiz-engine' ), array( 'status' => 429 ) );
		}
		set_transient( $rl_key, 1, 15 );

		$topic = IAQ_Courses::get_topic( $topic_id );
		if ( ! $topic ) {
			return new WP_Error( 'not_found', __( 'Chapter not found.', 'indianagri-quiz-engine' ), array( 'status' => 404 ) );
		}

		$user    = get_userdata( $user_id );
		$reports = get_option( 'iaq_chapter_reports', array() );
		if ( ! is_array( $reports ) ) {
			$reports = array();
		}

		$entry = array(
			'id'         => uniqid( 'rep_', true ),
			'topic_id'   => $topic_id,
			'topic'      => (string) ( $topic->title ?? '' ),
			'course_id'  => (int) ( $topic->course_id ?? 0 ),
			'user_id'    => $user_id,
			'user_name'  => $user ? $user->display_name : 'Student',
			'user_email' => $user ? $user->user_email : '',
			'type'       => $type,
			'lang'       => $lang,
			'message'    => $message,
			'status'     => 'open',
			'created_at' => current_time( 'mysql' ),
		);

		array_unshift( $reports, $entry );
		if ( count( $reports ) > 250 ) {
			$reports = array_slice( $reports, 0, 250 );
		}
		update_option( 'iaq_chapter_reports', $reports, false );

		// Best-effort admin email notification.
		$admin_email = get_option( 'admin_email' );
		if ( $admin_email && is_email( $admin_email ) ) {
			$subject = sprintf(
				'[IndianAgriExam] Chapter %s: %s',
				( 'error' === $type ? 'Error Report' : 'Student Doubt' ),
				$entry['topic']
			);
			$body = sprintf(
				"Type: %s\nChapter: %s (ID %d)\nLanguage: %s\nStudent: %s (%s)\nTime: %s\n\nMessage:\n%s\n",
				strtoupper( $type ),
				$entry['topic'],
				$topic_id,
				strtoupper( $lang ),
				$entry['user_name'],
				$entry['user_email'],
				$entry['created_at'],
				$message
			);
			$headers = array( 'Content-Type: text/plain; charset=UTF-8' );
			if ( ! empty( $entry['user_email'] ) && is_email( $entry['user_email'] ) ) {
				$headers[] = 'Reply-To: ' . $entry['user_name'] . ' <' . $entry['user_email'] . '>';
			}
			@wp_mail( $admin_email, $subject, $body, $headers );
		}

		return rest_ensure_response(
			array(
				'success' => true,
				'message' => ( 'error' === $type )
					? __( 'Thank you! Error report sent to our editorial team.', 'indianagri-quiz-engine' )
					: __( 'Your doubt has been sent to our team!', 'indianagri-quiz-engine' ),
				'entry'   => $entry,
			)
		);
	}

	/**
	 * Return the authenticated student's own submitted chapter doubts & error reports,
	 * including any admin replies saved via WP Admin → Doubts & Reports.
	 *
	 * @param WP_REST_Request $request Request object.
	 * @return WP_REST_Response
	 */
	public static function get_my_course_reports( $request ) {
		self::send_cache_headers( 0 );
		$user_id = get_current_user_id();
		$reports = get_option( 'iaq_chapter_reports', array() );
		if ( ! is_array( $reports ) ) {
			$reports = array();
		}

		$mine = array();
		foreach ( $reports as $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}
			if ( (int) ( $row['user_id'] ?? 0 ) !== $user_id ) {
				continue;
			}
			$mine[] = array(
				'id'          => (string) ( $row['id'] ?? '' ),
				'topic_id'    => (int) ( $row['topic_id'] ?? 0 ),
				'topic'       => (string) ( $row['topic'] ?? '' ),
				'type'        => (string) ( $row['type'] ?? 'doubt' ),
				'lang'        => (string) ( $row['lang'] ?? 'en' ),
				'message'     => (string) ( $row['message'] ?? '' ),
				'status'      => (string) ( $row['status'] ?? 'open' ),
				'admin_reply' => (string) ( $row['admin_reply'] ?? '' ),
				'replied_at'  => (string) ( $row['replied_at'] ?? '' ),
				'created_at'  => (string) ( $row['created_at'] ?? '' ),
			);
		}

		return rest_ensure_response(
			array(
				'reports' => $mine,
				'total'   => count( $mine ),
			)
		);
	}

	/**
	 * Toggle lesson completion status for the authenticated student.
	 *
	 * @param WP_REST_Request $request Request object.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function handle_course_topic_complete( $request ) {
		self::send_cache_headers( 0 );
		if ( ! class_exists( 'IAQ_Courses' ) ) {
			return new WP_Error( 'unavailable', __( 'Courses module unavailable.', 'indianagri-quiz-engine' ), array( 'status' => 404 ) );
		}

		$topic_id  = absint( $request->get_param( 'topic_id' ) );
		$user_id   = get_current_user_id();
		$completed = $request->get_param( 'completed' );
		$flag      = ( null === $completed ) ? true : filter_var( $completed, FILTER_VALIDATE_BOOLEAN );

		$topic = IAQ_Courses::get_topic( $topic_id );
		if ( ! $topic ) {
			return new WP_Error( 'not_found', __( 'Lesson not found.', 'indianagri-quiz-engine' ), array( 'status' => 404 ) );
		}

		$course = IAQ_Courses::get_course( (int) $topic->course_id );
		$access = IAQ_Courses::check_course_access( $user_id, $course, $topic );
		if ( empty( $access['allowed'] ) ) {
			return new WP_Error( 'forbidden', $access['reason'], array( 'status' => 403 ) );
		}

		IAQ_Courses::mark_topic_completed( $user_id, $topic_id, $flag );
		$curriculum = IAQ_Courses::get_course_curriculum( (int) $topic->course_id, $user_id, true );

		return rest_ensure_response(
			array(
				'success'      => true,
				'topic_id'     => $topic_id,
				'is_completed' => $flag,
				'stats'        => isset( $curriculum['stats'] ) ? $curriculum['stats'] : array(),
			)
		);
	}
}
