<?php
/**
 * Subscription monetization and access control engine.
 *
 * @package IndianAgri_Quiz_Engine
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class IAQ_Access_Control {

	/**
	 * User meta keys storing active device sessions for subscribed students.
	 */
	const ACTIVE_DEVICE_META_KEY   = '_iaq_active_device_session';
	const ACTIVE_SESSIONS_META_KEY = '_iaq_active_device_sessions';

	/**
	 * Per-request memoization caches to eliminate N+1 database queries.
	 */
	private static $plans_cache            = array();
	private static $active_subs_cache      = array();
	private static $all_subs_cache         = array();
	private static $synced_users           = array();
	private static $quiz_exam_ids_cache    = array();
	private static $current_request_tokens = array();

	/**
	 * Initialize hooks for WooCommerce order processing.
	 */
	public static function init() {
		// WooCommerce payment hooks.
		add_action( 'woocommerce_order_status_completed', array( __CLASS__, 'handle_wc_order_activated' ) );
		add_action( 'woocommerce_order_status_processing', array( __CLASS__, 'handle_wc_order_activated' ) );
		add_action( 'woocommerce_order_status_refunded', array( __CLASS__, 'handle_wc_order_refunded' ) );
		add_action( 'woocommerce_order_status_cancelled', array( __CLASS__, 'handle_wc_order_cancelled' ) );

		// Scheduled cron for automatic subscription expiration and student deactivation.
		add_action( 'iaq_hourly_subscription_sweep', array( __CLASS__, 'sync_expired_subscriptions' ) );
		if ( function_exists( 'wp_next_scheduled' ) && ! wp_next_scheduled( 'iaq_hourly_subscription_sweep' ) ) {
			wp_schedule_event( time(), 'hourly', 'iaq_hourly_subscription_sweep' );
		}

		// WooCommerce Product Edit page direct plan linking.
		add_action( 'woocommerce_product_options_general_product_data', array( __CLASS__, 'add_wc_product_subscription_field' ) );
		add_action( 'woocommerce_process_product_meta', array( __CLASS__, 'save_wc_product_subscription_field' ) );

		// Real-time synchronization and single-device enforcement for subscribed students.
		add_action( 'set_logged_in_cookie', array( __CLASS__, 'handle_set_logged_in_cookie' ), 20, 6 );
		add_action( 'wp_login', array( __CLASS__, 'on_user_login' ), 10, 2 );
		add_action( 'wp_logout', array( __CLASS__, 'on_user_logout' ), 10, 1 );
		add_action( 'init', array( __CLASS__, 'enforce_single_device_on_request' ), 20 );
		add_filter( 'login_message', array( __CLASS__, 'filter_single_device_login_message' ) );

		// WooCommerce Order Thank You page subscription confirmation banner.
		add_action( 'woocommerce_thankyou', array( __CLASS__, 'render_order_thankyou_subscription_banner' ), 5 );

		// Deferred version policy sync so it always executes after DB schema creation (init priority 5).
		add_action( 'init', array( __CLASS__, 'run_version_policy_sync' ), 8 );
	}

	/**
	 * Perform one-time-per-version subscription catalog and access policy sync.
	 */
	public static function run_version_policy_sync() {
		$synced_ver = defined( 'IAQ_VERSION' ) ? IAQ_VERSION : '1.0.0';
		if ( get_option( 'iaq_access_policy_synced_ver' ) !== $synced_ver && class_exists( 'IAQ_Database' ) ) {
			update_option( 'iaq_access_policy_synced_ver', $synced_ver );
			IAQ_Database::ensure_trial_plan();
			IAQ_Database::apply_access_tier_policy();
		}
	}

	/**
	 * Synchronize student subscription status upon WordPress user login
	 * and enforce single-device active session for subscribed students.
	 *
	 * @param string  $user_login User login username.
	 * @param WP_User $user       WP_User object.
	 */
	public static function on_user_login( $user_login, $user ) {
		if ( ! $user || empty( $user->ID ) ) {
			return;
		}
		$uid = (int) $user->ID;
		self::sync_expired_subscriptions( $uid );

		if ( self::should_enforce_single_device_session( $uid ) ) {
			$session_token = ! empty( self::$current_request_tokens[ $uid ] )
				? self::$current_request_tokens[ $uid ]
				: ( function_exists( 'wp_get_session_token' ) ? wp_get_session_token() : '' );

			if ( ! empty( $session_token ) && empty( self::$current_request_tokens[ $uid ] ) ) {
				self::register_single_active_device( $uid, 'web', $session_token );
			}
		}
	}

	/**
	 * Determine the maximum number of simultaneous active devices allowed for a user.
	 * Returns 0 when unrestricted (admins, quiz managers, or free/non-subscribed students).
	 *
	 * @param int $user_id WordPress User ID.
	 * @return int 0 = unlimited, 1 = single device, 2+ = multi-device plan limit.
	 */
	public static function get_user_max_devices( $user_id ) {
		$user_id = (int) $user_id;
		if ( $user_id <= 0 ) {
			return 0;
		}

		// Administrators and quiz managers are exempt.
		if ( function_exists( 'user_can' ) && ( user_can( $user_id, 'manage_options' ) || user_can( $user_id, 'manage_iaq_quizzes' ) || user_can( $user_id, 'administrator' ) ) ) {
			return 0;
		}
		if ( function_exists( 'is_super_admin' ) && is_super_admin( $user_id ) ) {
			return 0;
		}

		self::sync_expired_subscriptions( $user_id );
		$active_subs = self::get_user_active_subscriptions( $user_id );
		if ( empty( $active_subs ) ) {
			return 0;
		}

		$max_devices = 1;
		foreach ( $active_subs as $sub ) {
			$limit = ! empty( $sub->max_devices_snapshot ) ? absint( $sub->max_devices_snapshot ) : 0;
			if ( $limit <= 0 && ! empty( $sub->plan_id ) ) {
				$plan_obj = self::get_plan( (int) $sub->plan_id );
				if ( $plan_obj && ! empty( $plan_obj->max_devices ) ) {
					$limit = absint( $plan_obj->max_devices );
				}
			}
			if ( $limit > $max_devices ) {
				$max_devices = $limit;
			}
		}

		return max( 1, $max_devices );
	}

	/**
	 * Determine whether device-limit login enforcement applies to a user.
	 * Strictly applies only to non-admin students with an active subscription.
	 *
	 * @param int $user_id WordPress User ID.
	 * @return bool
	 */
	public static function should_enforce_single_device_session( $user_id ) {
		return self::get_user_max_devices( $user_id ) > 0;
	}

	/**
	 * Retrieve ordered active device session slots for a user (oldest -> newest).
	 *
	 * @param int $user_id WordPress User ID.
	 * @return array
	 */
	public static function get_active_device_slots( $user_id ) {
		$user_id = (int) $user_id;
		if ( $user_id <= 0 ) {
			return array();
		}

		$slots = get_user_meta( $user_id, self::ACTIVE_SESSIONS_META_KEY, true );
		if ( is_array( $slots ) && ! empty( $slots ) ) {
			return array_values(
				array_filter(
					$slots,
					function( $s ) {
						return is_array( $s ) && ! empty( $s['token_hash'] );
					}
				)
			);
		}

		$legacy = get_user_meta( $user_id, self::ACTIVE_DEVICE_META_KEY, true );
		if ( is_array( $legacy ) && ! empty( $legacy['token_hash'] ) ) {
			return array( $legacy );
		}

		return array();
	}

	/**
	 * Remove a specific device session slot by token hash.
	 *
	 * @param int    $user_id    WordPress User ID.
	 * @param string $token_hash SHA-256 hash of session token.
	 */
	public static function remove_device_session_slot( $user_id, $token_hash ) {
		$user_id = (int) $user_id;
		if ( $user_id <= 0 || empty( $token_hash ) ) {
			return;
		}

		$slots     = self::get_active_device_slots( $user_id );
		$remaining = array();
		foreach ( $slots as $slot ) {
			if ( ! hash_equals( (string) $slot['token_hash'], (string) $token_hash ) ) {
				$remaining[] = $slot;
			}
		}

		if ( empty( $remaining ) ) {
			delete_user_meta( $user_id, self::ACTIVE_SESSIONS_META_KEY );
			delete_user_meta( $user_id, self::ACTIVE_DEVICE_META_KEY );
		} else {
			update_user_meta( $user_id, self::ACTIVE_SESSIONS_META_KEY, $remaining );
			$latest = end( $remaining );
			update_user_meta( $user_id, self::ACTIVE_DEVICE_META_KEY, $latest );
		}
	}

	/**
	 * Register an active device session for a subscribed student (supports 1-device or 2-device FIFO limits).
	 * Evicts the oldest session(s) when active slots exceed the user's max_devices limit.
	 *
	 * @param int    $user_id   WordPress User ID.
	 * @param string $channel   Session channel ('web' or 'rest').
	 * @param string $raw_token Raw WP session token or REST Bearer token.
	 */
	public static function register_single_active_device( $user_id, $channel, $raw_token ) {
		$user_id = (int) $user_id;
		if ( $user_id <= 0 || empty( $raw_token ) ) {
			return;
		}

		$limit = self::get_user_max_devices( $user_id );
		if ( $limit <= 0 ) {
			return;
		}

		$channel    = ( 'rest' === $channel ) ? 'rest' : 'web';
		$token_hash = hash( 'sha256', (string) $raw_token );
		$user_agent = isset( $_SERVER['HTTP_USER_AGENT'] ) ? substr( sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ), 0, 140 ) : '';

		if ( 'web' === $channel ) {
			self::$current_request_tokens[ $user_id ] = $raw_token;
		}

		$slots = array();
		foreach ( self::get_active_device_slots( $user_id ) as $existing_slot ) {
			if ( ! hash_equals( (string) $existing_slot['token_hash'], $token_hash ) ) {
				$slots[] = $existing_slot;
			}
		}

		$new_slot = array(
			'channel'    => $channel,
			'token_hash' => $token_hash,
			'issued_at'  => time(),
			'user_agent' => $user_agent,
		);
		$slots[] = $new_slot;

		$evicted_slots = array();
		while ( count( $slots ) > $limit ) {
			$evicted_slots[] = array_shift( $slots );
		}

		// Evict superseded REST Bearer tokens from token store.
		if ( ! empty( $evicted_slots ) && class_exists( 'IAQ_Rest_Api' ) ) {
			$rest_tokens = get_user_meta( $user_id, IAQ_Rest_Api::TOKEN_META_KEY, true );
			if ( is_array( $rest_tokens ) ) {
				$changed = false;
				foreach ( $evicted_slots as $ev ) {
					if ( 'rest' === ( $ev['channel'] ?? '' ) && ! empty( $ev['token_hash'] ) && isset( $rest_tokens[ $ev['token_hash'] ] ) ) {
						unset( $rest_tokens[ $ev['token_hash'] ] );
						$changed = true;
					}
				}
				if ( $changed ) {
					update_user_meta( $user_id, IAQ_Rest_Api::TOKEN_META_KEY, $rest_tokens );
				}
			}
		}

		// On strict 1-device plans, also purge other WP browser/REST tokens immediately.
		if ( 1 === $limit ) {
			if ( 'web' === $channel ) {
				if ( class_exists( 'WP_Session_Tokens' ) ) {
					$sessions = WP_Session_Tokens::get_instance( $user_id );
					if ( $sessions ) {
						$sessions->destroy_others( $raw_token );
					}
				}
				if ( class_exists( 'IAQ_Rest_Api' ) ) {
					update_user_meta( $user_id, IAQ_Rest_Api::TOKEN_META_KEY, array() );
				}
			} else {
				if ( class_exists( 'WP_Session_Tokens' ) ) {
					$sessions = WP_Session_Tokens::get_instance( $user_id );
					if ( $sessions ) {
						$sessions->destroy_all();
					}
				}
			}
		}

		update_user_meta( $user_id, self::ACTIVE_SESSIONS_META_KEY, $slots );
		update_user_meta( $user_id, self::ACTIVE_DEVICE_META_KEY, $new_slot );
	}

	/**
	 * Verify whether a web session token is within the user's allowed active device slots.
	 *
	 * @param int    $user_id   WordPress User ID.
	 * @param string $raw_token Raw WordPress session token.
	 * @return bool
	 */
	public static function is_web_session_valid_for_user( $user_id, $raw_token ) {
		$user_id = (int) $user_id;
		if ( $user_id <= 0 || empty( $raw_token ) ) {
			return false;
		}
		$limit = self::get_user_max_devices( $user_id );
		if ( $limit <= 0 ) {
			return true;
		}

		$slots = self::get_active_device_slots( $user_id );
		if ( empty( $slots ) ) {
			return true;
		}

		$cur_hash = hash( 'sha256', (string) $raw_token );
		foreach ( $slots as $slot ) {
			if ( 'web' === ( $slot['channel'] ?? '' ) && hash_equals( (string) $slot['token_hash'], $cur_hash ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Verify whether a REST Bearer token hash is within the user's allowed active device slots.
	 * Claims a free slot if fewer than max_devices slots are currently occupied.
	 *
	 * @param int    $user_id    WordPress User ID.
	 * @param string $token_hash SHA-256 token hash.
	 * @param string $raw_token  Optional raw token for claiming an open slot.
	 * @return bool
	 */
	public static function is_rest_session_valid_for_user( $user_id, $token_hash, $raw_token = '' ) {
		$user_id = (int) $user_id;
		if ( $user_id <= 0 || empty( $token_hash ) ) {
			return false;
		}
		$limit = self::get_user_max_devices( $user_id );
		if ( $limit <= 0 ) {
			return true;
		}

		$slots = self::get_active_device_slots( $user_id );
		foreach ( $slots as $slot ) {
			if ( 'rest' === ( $slot['channel'] ?? '' ) && hash_equals( (string) $slot['token_hash'], (string) $token_hash ) ) {
				return true;
			}
		}

		if ( count( $slots ) < $limit && ! empty( $raw_token ) ) {
			self::register_single_active_device( $user_id, 'rest', $raw_token );
			return true;
		}

		return empty( $slots );
	}

	/**
	 * Capture newly created WordPress auth cookie token and terminate prior sessions for subscribed students.
	 *
	 * @param string $logged_in_cookie Cookie string.
	 * @param int    $expire           Cookie expiration timestamp.
	 * @param int    $expiration       Session expiration timestamp.
	 * @param int    $user_id          User ID.
	 * @param string $scheme           Authentication scheme.
	 * @param string $token            Session token (WP 4.9+).
	 */
	public static function handle_set_logged_in_cookie( $logged_in_cookie, $expire, $expiration, $user_id, $scheme, $token = '' ) {
		$user_id = (int) $user_id;
		if ( $user_id <= 0 || ! self::should_enforce_single_device_session( $user_id ) ) {
			return;
		}

		if ( empty( $token ) && function_exists( 'wp_parse_auth_cookie' ) && ! empty( $logged_in_cookie ) ) {
			$parsed = wp_parse_auth_cookie( $logged_in_cookie, 'logged_in' );
			if ( is_array( $parsed ) && ! empty( $parsed['token'] ) ) {
				$token = $parsed['token'];
			}
		}

		if ( ! empty( $token ) ) {
			self::register_single_active_device( $user_id, 'web', $token );
		}
	}

	/**
	 * Enforce single-device active session on every WordPress page load / AJAX request.
	 */
	public static function enforce_single_device_on_request() {
		if ( defined( 'REST_REQUEST' ) && REST_REQUEST ) {
			return;
		}
		if ( function_exists( 'is_admin' ) && is_admin() && function_exists( 'current_user_can' ) && current_user_can( 'edit_posts' ) ) {
			return;
		}
		if ( ! function_exists( 'is_user_logged_in' ) || ! is_user_logged_in() ) {
			return;
		}

		$user_id = get_current_user_id();
		$limit = self::get_user_max_devices( $user_id );
		if ( $limit <= 0 ) {
			return;
		}

		$cur_token = ! empty( self::$current_request_tokens[ $user_id ] )
			? self::$current_request_tokens[ $user_id ]
			: ( function_exists( 'wp_get_session_token' ) ? wp_get_session_token() : '' );

		if ( empty( $cur_token ) ) {
			return;
		}

		$slots = self::get_active_device_slots( $user_id );
		if ( ! self::is_web_session_valid_for_user( $user_id, $cur_token ) ) {
			// If slots remain open (e.g. upgraded to 2-device plan), claim an open slot cleanly.
			if ( count( $slots ) < $limit ) {
				self::register_single_active_device( $user_id, 'web', $cur_token );
				return;
			}
			// Destroy only this superseded browser token, preserving the newer active device(s).
			if ( class_exists( 'WP_Session_Tokens' ) ) {
				$sessions = WP_Session_Tokens::get_instance( $user_id );
				if ( $sessions ) {
					$sessions->destroy( $cur_token );
				}
			}
			if ( function_exists( 'wp_clear_auth_cookie' ) ) {
				wp_clear_auth_cookie();
			}
			if ( function_exists( 'wp_set_current_user' ) ) {
				wp_set_current_user( 0 );
			}

			if ( function_exists( 'wp_doing_ajax' ) && wp_doing_ajax() ) {
				wp_send_json_error(
					array(
						'code'    => 'iaq_single_device_logged_out',
						'message' => __( 'You were signed out because your subscribed account logged in from another device.', 'indianagri-quiz-engine' ),
					),
					401
				);
			}

			if ( ( ! defined( 'DOING_CRON' ) || ! DOING_CRON ) && ! headers_sent() && empty( $_GET['iaq_single_device'] ) && function_exists( 'wp_safe_redirect' ) ) {
				$login_url = class_exists( 'IAQ_Frontend' ) ? IAQ_Frontend::get_student_login_url() : wp_login_url();
				wp_safe_redirect( add_query_arg( 'iaq_single_device', '1', $login_url ) );
				exit;
			}
		}
	}

	/**
	 * Clear active device record when the active web session explicitly logs out.
	 *
	 * @param int $user_id WordPress User ID.
	 */
	public static function on_user_logout( $user_id = 0 ) {
		$user_id = (int) $user_id;
		if ( $user_id <= 0 ) {
			return;
		}
		$cur_token = function_exists( 'wp_get_session_token' ) ? wp_get_session_token() : '';
		if ( ! empty( $cur_token ) ) {
			self::remove_device_session_slot( $user_id, hash( 'sha256', (string) $cur_token ) );
		} else {
			$active = get_user_meta( $user_id, self::ACTIVE_DEVICE_META_KEY, true );
			if ( is_array( $active ) && ! empty( $active['token_hash'] ) ) {
				self::remove_device_session_slot( $user_id, (string) $active['token_hash'] );
			}
		}
	}

	/**
	 * Show clear sign-out notice on wp-login.php if redirected due to active device limit.
	 *
	 * @param string $message Existing login message HTML.
	 * @return string
	 */
	public static function filter_single_device_login_message( $message ) {
		if ( ! empty( $_GET['iaq_single_device'] ) ) {
			$notice = '<div class="message" style="border-left:4px solid #d97706;background:#fffbeb;color:#92400e;padding:12px 14px;margin-bottom:16px;">'
				. esc_html__( 'You were signed out because your subscribed account reached its active device limit and was logged in on another device.', 'indianagri-quiz-engine' )
				. '</div>';
			return $notice . $message;
		}
		return $message;
	}

	/**
	 * Clear cached subscription plans.
	 */
	public static function clear_plans_cache() {
		self::$plans_cache = array();
	}

	/**
	 * Retrieve subscription plans.
	 *
	 * @param array $args Query filters.
	 * @return array
	 */
	public static function get_plans( $args = array() ) {
		global $wpdb;

		$table_name = IAQ_Database::get_table_name( 'subscription_plans' );

		$defaults = array(
			'status'  => 'active',
			'orderby' => 'display_order',
			'order'   => 'ASC',
		);
		$r = wp_parse_args( $args, $defaults );

		$cache_key = md5( serialize( $r ) );
		if ( ! defined( 'IAQ_TESTING' ) && isset( self::$plans_cache[ $cache_key ] ) ) {
			return self::$plans_cache[ $cache_key ];
		}

		$where = array( '1=1' );
		$values = array();

		if ( ! empty( $r['status'] ) ) {
			$where[]  = 'status = %s';
			$values[] = $r['status'];
		} else {
			$where[] = "status != 'archived'";
		}

		$where_clause = implode( ' AND ', $where );
		$allowed_orderby = array( 'id', 'name', 'code', 'price', 'display_order', 'created_at', 'status' );
		$orderby         = in_array( $r['orderby'], $allowed_orderby, true ) ? $r['orderby'] : 'display_order';
		$order           = 'DESC' === strtoupper( $r['order'] ) ? 'DESC' : 'ASC';
		$order_by        = "{$orderby} {$order}";

		$query = "SELECT * FROM {$table_name} WHERE {$where_clause} ORDER BY {$order_by}";

		if ( ! empty( $values ) ) {
			$sql = $wpdb->prepare( $query, $values );
		} else {
			$sql = $query;
		}

		$results = $wpdb->get_results( $sql );
		$res     = is_array( $results ) ? $results : array();
		if ( ! defined( 'IAQ_TESTING' ) ) {
			self::$plans_cache[ $cache_key ] = $res;
		}
		return $res;
	}

	/**
	 * Retrieve subscription plans (alias for get_plans).
	 *
	 * @param array $args Query filters.
	 * @return array
	 */
	public static function get_subscription_plans( $args = array() ) {
		return self::get_plans( $args );
	}

	/**
	 * Retrieve a single subscription plan by ID.
	 *
	 * @param int $plan_id Plan ID.
	 * @return object|null
	 */
	public static function get_plan( $plan_id ) {
		global $wpdb;
		$table_name = IAQ_Database::get_table_name( 'subscription_plans' );
		return $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table_name} WHERE id = %d", $plan_id ) );
	}

	/**
	 * Retrieve a single subscription plan by unique code.
	 *
	 * @param string $code Plan unique code.
	 * @return object|null
	 */
	public static function get_plan_by_code( $code ) {
		global $wpdb;
		$table_name = IAQ_Database::get_table_name( 'subscription_plans' );
		return $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table_name} WHERE slug = %s", $code ) );
	}

	/**
	 * Save or update a subscription plan.
	 *
	 * @param array $data Plan parameters.
	 * @param int   $plan_id Optional Plan ID for update.
	 * @return int|WP_Error
	 */
	public static function save_plan( $data, $plan_id = 0 ) {
		global $wpdb;

		$table_name = IAQ_Database::get_table_name( 'subscription_plans' );

		if ( empty( $data['name'] ) ) {
			return new WP_Error( 'missing_name', __( 'Plan title is required.', 'indianagri-quiz-engine' ) );
		}

		$plan_id       = $plan_id ? absint( $plan_id ) : ( ! empty( $data['id'] ) ? absint( $data['id'] ) : 0 );
		$name          = sanitize_text_field( $data['name'] );
		$slug          = ! empty( $data['code'] ) ? sanitize_title( $data['code'] ) : ( ! empty( $data['slug'] ) ? sanitize_title( $data['slug'] ) : sanitize_title( $name ) );
		$desc          = ! empty( $data['description'] ) ? sanitize_textarea_field( $data['description'] ) : '';
		$price         = isset( $data['price'] ) ? floatval( $data['price'] ) : 0.00;
		$currency      = ! empty( $data['currency'] ) ? sanitize_text_field( $data['currency'] ) : 'INR';
		$duration_val  = ! empty( $data['duration_value'] ) ? absint( $data['duration_value'] ) : 1;
		$duration_unit = ! empty( $data['duration_unit'] ) && in_array( $data['duration_unit'], array( 'days', 'months', 'years' ), true ) ? $data['duration_unit'] : 'months';
		
		// Support both access_type and access_scope (from admin template)
		$raw_access = ! empty( $data['access_type'] ) ? $data['access_type'] : ( ! empty( $data['access_scope'] ) ? $data['access_scope'] : 'all_access' );
		if ( 'specific_exams' === $raw_access ) {
			$raw_access = 'exam_specific';
		}
		$access_type   = in_array( $raw_access, array( 'all_access', 'exam_specific' ), true ) ? $raw_access : 'all_access';
		$max_devices   = isset( $data['max_devices'] ) ? max( 1, min( 5, absint( $data['max_devices'] ) ) ) : 1;
		$wc_product_id = ! empty( $data['wc_product_id'] ) ? absint( $data['wc_product_id'] ) : null;
		$is_featured   = ! empty( $data['is_featured'] ) ? 1 : 0;
		$display_order = isset( $data['display_order'] ) ? intval( $data['display_order'] ) : 0;
		$features      = ! empty( $data['features'] ) ? sanitize_textarea_field( $data['features'] ) : '';
		$status        = ! empty( $data['status'] ) && in_array( $data['status'], array( 'active', 'inactive', 'archived' ), true ) ? $data['status'] : 'active';

		// Handle included examination categories/IDs (support included_exam_ids and included_categories alias)
		$raw_included = ! empty( $data['included_exam_ids'] ) ? $data['included_exam_ids'] : ( ! empty( $data['included_categories'] ) ? $data['included_categories'] : '' );
		$included_exam_ids = '';
		if ( 'exam_specific' === $access_type && ! empty( $raw_included ) ) {
			if ( is_array( $raw_included ) ) {
				$included_exam_ids = implode( ',', array_map( 'sanitize_text_field', $raw_included ) );
			} else {
				$included_exam_ids = sanitize_text_field( $raw_included );
			}
		}

		$payload = array(
			'name'              => $name,
			'slug'              => $slug,
			'description'       => $desc,
			'price'             => $price,
			'currency'          => $currency,
			'duration_value'    => $duration_val,
			'duration_unit'     => $duration_unit,
			'access_type'       => $access_type,
			'max_devices'       => $max_devices,
			'included_exam_ids' => $included_exam_ids,
			'wc_product_id'     => $wc_product_id,
			'is_featured'       => $is_featured,
			'display_order'     => $display_order,
			'features'          => $features,
			'status'            => $status,
		);

		if ( $plan_id > 0 ) {
			$payload['updated_at'] = current_time( 'mysql' );
			$wpdb->update( $table_name, $payload, array( 'id' => $plan_id ), array( '%s', '%s', '%s', '%f', '%s', '%d', '%s', '%s', '%d', '%s', '%d', '%d', '%d', '%s', '%s', '%s' ), array( '%d' ) );
			self::$plans_cache = array();
			return $plan_id;
		}

		$payload['created_at'] = current_time( 'mysql' );
		$wpdb->insert( $table_name, $payload, array( '%s', '%s', '%s', '%f', '%s', '%d', '%s', '%s', '%d', '%s', '%d', '%d', '%d', '%s', '%s', '%s' ) );
		self::$plans_cache = array();
		return (int) $wpdb->insert_id;
	}

	/**
	 * Calculate calendar-aware subscription expiry date.
	 *
	 * Properly handles month-end boundaries (e.g. Jan 31 + 1 month = Feb 28/29)
	 * and leap years in the WordPress site's configured timezone.
	 *
	 * @param string $start_date_str Start date (Y-m-d H:i:s).
	 * @param int    $duration_value Numeric quantity.
	 * @param string $duration_unit  'days', 'months', or 'years'.
	 * @return string Expiry datetime in 'Y-m-d H:i:s'.
	 */
	public static function calculate_calendar_expiry( $start_date_str, $duration_value, $duration_unit ) {
		$tz_string = get_option( 'timezone_string' );
		if ( ! $tz_string ) {
			$tz_string = 'UTC';
		}

		try {
			$tz    = new DateTimeZone( $tz_string );
			$start = new DateTime( $start_date_str, $tz );
		} catch ( Exception $e ) {
			$tz    = new DateTimeZone( 'UTC' );
			$start = new DateTime( 'now', $tz );
		}

		$duration_value = absint( $duration_value );

		if ( 'days' === $duration_unit ) {
			$start->modify( "+{$duration_value} days" );
			return $start->format( 'Y-m-d H:i:s' );
		}

		if ( 'months' === $duration_unit ) {
			$orig_day = (int) $start->format( 'j' );
			$start->modify( 'first day of this month' );
			$start->modify( "+{$duration_value} months" );
			$days_in_target_month = (int) $start->format( 't' );
			$target_day = min( $orig_day, $days_in_target_month );
			$start->setDate( (int) $start->format( 'Y' ), (int) $start->format( 'n' ), $target_day );
			return $start->format( 'Y-m-d H:i:s' );
		}

		if ( 'years' === $duration_unit ) {
			$orig_month = (int) $start->format( 'n' );
			$orig_day   = (int) $start->format( 'j' );
			$target_year = (int) $start->format( 'Y' ) + $duration_value;

			// Handle Feb 29 leap year transition to non-leap year
			if ( 2 === $orig_month && 29 === $orig_day ) {
				$is_leap = ( ( $target_year % 4 === 0 && $target_year % 100 !== 0 ) || $target_year % 400 === 0 );
				$target_day = $is_leap ? 29 : 28;
			} else {
				$target_day = $orig_day;
			}

			$start->setDate( $target_year, $orig_month, $target_day );
			return $start->format( 'Y-m-d H:i:s' );
		}

		$start->modify( "+{$duration_value} months" );
		return $start->format( 'Y-m-d H:i:s' );
	}

	/**
	 * Grant a student subscription entitlement.
	 *
	 * Extends existing active subscription if user already holds one for this plan.
	 *
	 * @param int      $user_id WordPress User ID.
	 * @param int      $plan_id Subscription Plan ID.
	 * @param int|null $wc_order_id Optional WooCommerce order reference.
	 * @param string   $notes Audit notes.
	 * @return int|WP_Error Subscription ID.
	 */
	public static function grant_subscription( $user_id, $plan_id, $wc_order_id = null, $notes = '' ) {
		global $wpdb;

		$table_subs = IAQ_Database::get_table_name( 'user_subscriptions' );
		$plan       = self::get_plan( $plan_id );

		if ( ! $plan ) {
			return new WP_Error( 'invalid_plan', __( 'Subscription plan does not exist.', 'indianagri-quiz-engine' ) );
		}

		$now = current_time( 'mysql' );

		// Check if user already holds an active subscription for this plan (stack/extend duration)
		$existing = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT * FROM {$table_subs} WHERE user_id = %d AND plan_id = %d AND status = 'active' AND expiry_date > %s ORDER BY expiry_date DESC LIMIT 1",
				$user_id,
				$plan_id,
				$now
			)
		);

		$base_start = $now;
		if ( $existing && ! empty( $existing->expiry_date ) ) {
			$base_start = $existing->expiry_date;
		}

		$expiry_date = self::calculate_calendar_expiry( $base_start, $plan->duration_value, $plan->duration_unit );

		$payload = array(
			'user_id'                    => absint( $user_id ),
			'plan_id'                    => absint( $plan_id ),
			'plan_name_snapshot'         => $plan->name,
			'price_snapshot'             => $plan->price,
			'currency_snapshot'          => $plan->currency,
			'access_type_snapshot'       => $plan->access_type,
			'max_devices_snapshot'       => ! empty( $plan->max_devices ) ? max( 1, absint( $plan->max_devices ) ) : 1,
			'included_exam_ids_snapshot' => ! empty( $plan->included_exam_ids ) ? $plan->included_exam_ids : '',
			'start_date'                 => $base_start,
			'expiry_date'                => $expiry_date,
			'wc_order_id'                => $wc_order_id ? absint( $wc_order_id ) : null,
			'payment_status'             => 'completed',
			'status'                     => 'active',
			'notes'                      => $notes,
			'created_at'                 => $now,
		);

		$inserted = $wpdb->insert( $table_subs, $payload );
		if ( false === $inserted ) {
			// Self-healing fallback for live sites upgraded via ZIP where a new snapshot column may be missing.
			if ( class_exists( 'IAQ_Database' ) && method_exists( 'IAQ_Database', 'create_tables' ) ) {
				IAQ_Database::create_tables();
				$inserted = $wpdb->insert( $table_subs, $payload );
			}
			if ( false === $inserted ) {
				unset( $payload['max_devices_snapshot'] );
				$inserted = $wpdb->insert( $table_subs, $payload );
			}
		}
		if ( false === $inserted ) {
			return new WP_Error(
				'db_insert_error',
				sprintf( __( 'Could not insert subscription record: %s', 'indianagri-quiz-engine' ), isset( $wpdb->last_error ) ? (string) $wpdb->last_error : 'unknown DB error' )
			);
		}

		$inserted_id = (int) $wpdb->insert_id;
		if ( $inserted_id > 0 ) {
			self::clear_subscription_cache( (int) $user_id );
			self::sync_student_deactivation_status( (int) $user_id );

			if ( function_exists( 'get_current_user_id' ) && (int) $user_id === (int) get_current_user_id() && self::should_enforce_single_device_session( $user_id ) ) {
				$cur_web_token = function_exists( 'wp_get_session_token' ) ? wp_get_session_token() : '';
				if ( ! empty( $cur_web_token ) ) {
					self::register_single_active_device( $user_id, 'web', $cur_web_token );
				}
			}
		}

		return $inserted_id;
	}

	/**
	 * Revoke or cancel an active student subscription.
	 *
	 * @param int    $subscription_id Subscription record ID.
	 * @param string $notes_or_status Notes string or status ('cancelled', 'refunded').
	 * @param string $notes Optional additional notes.
	 * @return bool
	 */
	public static function revoke_subscription( $subscription_id, $notes_or_status = '', $notes = '' ) {
		global $wpdb;
		$table_subs = IAQ_Database::get_table_name( 'user_subscriptions' );

		$sub = $wpdb->get_row( $wpdb->prepare( "SELECT user_id FROM {$table_subs} WHERE id = %d", $subscription_id ) );

		$status      = 'cancelled';
		$final_notes = '';

		if ( in_array( $notes_or_status, array( 'cancelled', 'refunded' ), true ) ) {
			$status      = $notes_or_status;
			$final_notes = $notes;
		} else {
			$final_notes = $notes_or_status;
			if ( in_array( $notes, array( 'cancelled', 'refunded' ), true ) ) {
				$status = $notes;
			}
		}

		$update = array(
			'status' => $status,
		);
		if ( ! empty( $final_notes ) ) {
			$update['notes'] = $final_notes;
		}

		$res = (bool) $wpdb->update(
			$table_subs,
			$update,
			array( 'id' => absint( $subscription_id ) )
		);

		if ( $sub && ! empty( $sub->user_id ) ) {
			self::clear_subscription_cache( (int) $sub->user_id );
			self::sync_student_deactivation_status( (int) $sub->user_id );
		}

		return $res;
	}

	/**
	 * Retrieve subscriptions for a student.
	 *
	 * @param int    $user_id WordPress User ID.
	 * @param string $status Filter by status ('all', 'active', 'expired', 'revoked').
	 * @return array
	 */
	public static function get_user_subscriptions( $user_id, $status = 'all' ) {
		global $wpdb;

		if ( empty( $user_id ) ) {
			return array();
		}

		$table_subs = IAQ_Database::get_table_name( 'user_subscriptions' );
		$now        = current_time( 'mysql' );

		if ( 'active' === $status ) {
			return self::get_user_active_subscriptions( $user_id );
		}

		if ( 'expired' === $status ) {
			$rows = $wpdb->get_results(
				$wpdb->prepare(
					"SELECT * FROM {$table_subs} WHERE user_id = %d AND (status = 'expired' OR expiry_date < %s) ORDER BY expiry_date DESC",
					$user_id,
					$now
				)
			);
			return $rows ? $rows : array();
		}

		if ( 'all' !== $status ) {
			$rows = $wpdb->get_results(
				$wpdb->prepare(
					"SELECT * FROM {$table_subs} WHERE user_id = %d AND status = %s ORDER BY id DESC",
					$user_id,
					$status
				)
			);
			return $rows ? $rows : array();
		}

		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT * FROM {$table_subs} WHERE user_id = %d ORDER BY id DESC",
				$user_id
			)
		);

		return $rows ? $rows : array();
	}

	/**
	 * Invalidate active subscriptions cache for a user or all users.
	 *
	 * @param int $user_id Optional user ID.
	 */
	public static function clear_subscription_cache( $user_id = 0 ) {
		$user_id = (int) $user_id;
		if ( $user_id > 0 ) {
			unset( self::$active_subs_cache[ $user_id ] );
			unset( self::$all_subs_cache[ $user_id ] );
			unset( self::$synced_users[ $user_id ] );
		} else {
			self::$active_subs_cache = array();
			self::$all_subs_cache    = array();
			self::$synced_users      = array();
		}
		if ( function_exists( 'delete_transient' ) ) {
			delete_transient( 'iaq_sub_analytics_v1' );
			delete_transient( 'iaq_subs_global_sweep_lock' );
		}
	}

	/**
	 * Retrieve all active subscriptions for a student.
	 *
	 * @param int $user_id WordPress User ID.
	 * @return array
	 */
	public static function get_user_active_subscriptions( $user_id ) {
		$user_id = (int) $user_id;
		if ( empty( $user_id ) ) {
			return array();
		}

		if ( ! defined( 'IAQ_TESTING' ) && isset( self::$active_subs_cache[ $user_id ] ) ) {
			return self::$active_subs_cache[ $user_id ];
		}

		global $wpdb;

		$table_subs = IAQ_Database::get_table_name( 'user_subscriptions' );
		$now        = current_time( 'mysql' );

		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT * FROM {$table_subs} 
				 WHERE user_id = %d AND status = 'active' AND expiry_date >= %s 
				 ORDER BY expiry_date DESC",
				$user_id,
				$now
			)
		);

		$res = $rows ? $rows : array();
		if ( ! defined( 'IAQ_TESTING' ) ) {
			self::$active_subs_cache[ $user_id ] = $res;
		}
		return $res;
	}

	/**
	 * Check whether a student can attempt a quiz (boolean helper).
	 *
	 * @param int        $user_id WordPress User ID.
	 * @param int|object $quiz Quiz ID or quiz object.
	 * @return bool
	 */
	public static function can_attempt_quiz( $user_id, $quiz ) {
		$check = self::check_user_entitlement( $user_id, $quiz );
		return ! empty( $check['allowed'] );
	}

	/**
	 * Central server-side entitlement check: Determine if user can access a quiz.
	 *
	 * @param int        $user_id WordPress User ID.
	 * @param int|object $quiz Quiz ID or quiz object.
	 * @return array Array with 'allowed' (bool) and 'reason' (string).
	 */
	public static function check_user_entitlement( $user_id, $quiz ) {
		if ( is_numeric( $quiz ) ) {
			$quiz = IAQ_Quiz_Builder::get_quiz( $quiz );
		}

		if ( ! $quiz ) {
			return array(
				'allowed' => false,
				'reason'  => __( 'Examination could not be found.', 'indianagri-quiz-engine' ),
			);
		}

		// 1. Free quizzes are accessible to all
		if ( 'free' === $quiz->access_type ) {
			return array(
				'allowed' => true,
				'reason'  => __( 'Free examination.', 'indianagri-quiz-engine' ),
			);
		}

		// 2. Administrators always have access
		if ( user_can( $user_id, 'manage_options' ) || user_can( $user_id, 'manage_iaq_quizzes' ) || user_can( $user_id, 'administrator' ) || ( function_exists( 'is_super_admin' ) && is_super_admin( $user_id ) ) ) {
			return array(
				'allowed' => true,
				'reason'  => __( 'Administrator bypass.', 'indianagri-quiz-engine' ),
			);
		}

		// 3. Guests cannot access premium quizzes
		if ( empty( $user_id ) ) {
			return array(
				'allowed' => false,
				'reason'  => __( 'Please log in to your account to verify your subscription access.', 'indianagri-quiz-engine' ),
			);
		}

		// 4. Run lazy expiration sweep for student to guarantee real-time deactivation consistency.
		self::sync_expired_subscriptions( $user_id );

		// 5. Inspect student's active subscriptions
		$active_subs = self::get_user_active_subscriptions( $user_id );
		if ( empty( $active_subs ) ) {
			$all_subs = self::get_user_subscriptions( $user_id, 'all' );
			if ( ! empty( $all_subs ) ) {
				return array(
					'allowed' => false,
					'reason'  => __( 'Your subscription is complete and your student access has been automatically deactivated. Please renew your plan to continue taking examinations.', 'indianagri-quiz-engine' ),
					'code'    => 'subscription_expired',
				);
			}

			return array(
				'allowed' => false,
				'reason'  => __( 'This examination is premium. You do not have an active subscription covering this paper. Please subscribe to unlock.', 'indianagri-quiz-engine' ),
				'code'    => 'no_subscription',
			);
		}

		foreach ( $active_subs as $sub ) {
			// All-Access plan grants immediate entry
			if ( 'all_access' === $sub->access_type_snapshot ) {
				return array(
					'allowed' => true,
					'reason'  => sprintf( __( 'Unlocked via %s (Active until %s)', 'indianagri-quiz-engine' ), $sub->plan_name_snapshot, $sub->expiry_date ),
				);
			}

			// Examination-specific subscription
			if ( 'exam_specific' === $sub->access_type_snapshot && ! empty( $sub->included_exam_ids_snapshot ) ) {
				$allowed_exams = array_map( 'trim', explode( ',', $sub->included_exam_ids_snapshot ) );

				$cache_qid = (int) $quiz->id;
				if ( isset( self::$quiz_exam_ids_cache[ $cache_qid ] ) ) {
					$quiz_exam_identifiers = self::$quiz_exam_ids_cache[ $cache_qid ];
				} else {
					// Collect direct exam identifiers
					$quiz_exam_identifiers = array();
					if ( ! empty( $quiz->exam_category ) ) {
						$quiz_exam_identifiers[] = (string) $quiz->exam_category;
					}
					if ( ! empty( $quiz->examination_id ) ) {
						$quiz_exam_identifiers[] = (string) $quiz->examination_id;
					}

					// If it's a practice set, check exam associations in exam_subject_quizzes and books
					if ( isset( $quiz->quiz_type ) && 'practice' === $quiz->quiz_type ) {
						global $wpdb;
						$table_esq   = IAQ_Database::get_table_name( 'exam_subject_quizzes' );
						$table_exams = IAQ_Database::get_table_name( 'examinations' );
						$table_bq    = IAQ_Database::get_table_name( 'book_quizzes' );
						$table_books = IAQ_Database::get_table_name( 'books' );

						// Check exam_subject_quizzes
						$esq_exams = $wpdb->get_results(
							$wpdb->prepare(
								"SELECT e.id, e.name, e.code, e.slug 
								 FROM {$table_esq} esq
								 INNER JOIN {$table_exams} e ON esq.exam_id = e.id
								 WHERE esq.quiz_id = %d",
								$quiz->id
							)
						);
						if ( ! empty( $esq_exams ) ) {
							foreach ( $esq_exams as $ex ) {
								$quiz_exam_identifiers[] = (string) $ex->id;
								$quiz_exam_identifiers[] = (string) $ex->code;
								$quiz_exam_identifiers[] = (string) $ex->slug;
								$quiz_exam_identifiers[] = (string) $ex->name;
							}
						}

						// Check parent book's examination_id
						$book_exams = $wpdb->get_results(
							$wpdb->prepare(
								"SELECT b.examination_id, e.id, e.name, e.code, e.slug
								 FROM {$table_bq} bq
								 INNER JOIN {$table_books} b ON bq.book_id = b.id
								 LEFT JOIN {$table_exams} e ON b.examination_id = e.id
								 WHERE bq.quiz_id = %d",
								$quiz->id
							)
						);
						if ( ! empty( $book_exams ) ) {
							foreach ( $book_exams as $bex ) {
								if ( ! empty( $bex->examination_id ) ) {
									$quiz_exam_identifiers[] = (string) $bex->examination_id;
								}
								if ( ! empty( $bex->code ) ) {
									$quiz_exam_identifiers[] = (string) $bex->code;
									$quiz_exam_identifiers[] = (string) $bex->slug;
									$quiz_exam_identifiers[] = (string) $bex->name;
								}
							}
						}
					}

					// If it's a mock test or PYQ paper, check exam associations in mock_test_relations
					if ( isset( $quiz->quiz_type ) && in_array( $quiz->quiz_type, array( 'mock', 'previous_year' ), true ) ) {
						global $wpdb;
						$table_rel   = IAQ_Database::get_table_name( 'mock_test_relations' );
						$table_exams = IAQ_Database::get_table_name( 'examinations' );
						$rel_exams = $wpdb->get_results(
							$wpdb->prepare(
								"SELECT r.exam_id, e.name, e.code, e.slug 
								 FROM {$table_rel} r 
								 LEFT JOIN {$table_exams} e ON r.exam_id = e.id 
								 WHERE r.quiz_id = %d",
								$quiz->id
							)
						);
						if ( ! empty( $rel_exams ) ) {
							foreach ( $rel_exams as $rex ) {
								if ( ! empty( $rex->exam_id ) ) {
									$quiz_exam_identifiers[] = (string) $rex->exam_id;
								}
								if ( ! empty( $rex->code ) ) {
									$quiz_exam_identifiers[] = (string) $rex->code;
									$quiz_exam_identifiers[] = (string) $rex->slug;
									$quiz_exam_identifiers[] = (string) $rex->name;
								}
							}
						}
					}

					if ( ! defined( 'IAQ_TESTING' ) ) {
						self::$quiz_exam_ids_cache[ $cache_qid ] = $quiz_exam_identifiers;
					}
				}

				if ( ! empty( array_intersect( $allowed_exams, $quiz_exam_identifiers ) ) ) {
					return array(
						'allowed' => true,
						'reason'  => sprintf( __( 'Unlocked via %s (Active until %s)', 'indianagri-quiz-engine' ), $sub->plan_name_snapshot, $sub->expiry_date ),
					);
				}
			}
		}

		return array(
			'allowed' => false,
			'reason'  => __( 'Your current active subscription does not cover this examination category. Please upgrade or choose an All-Access plan.', 'indianagri-quiz-engine' ),
		);
	}

	/**
	 * WooCommerce Order Activated Hook (Processing or Completed).
	 *
	 * Idempotently provisions subscription for user upon verified payment.
	 *
	 * @param int $order_id WooCommerce Order ID.
	 */
	public static function handle_wc_order_activated( $order_id ) {
		if ( ! function_exists( 'wc_get_order' ) ) {
			return;
		}

		$order = wc_get_order( $order_id );
		if ( ! $order ) {
			return;
		}

		$user_id = $order->get_user_id();
		if ( ! $user_id ) {
			// Resolve or auto-create student account via order billing email
			$billing_email = sanitize_email( $order->get_billing_email() );
			if ( ! empty( $billing_email ) ) {
				$existing_user = get_user_by( 'email', $billing_email );
				if ( $existing_user ) {
					$user_id = (int) $existing_user->ID;
					$order->set_customer_id( $user_id );
					$order->save();
				} else {
					$username = sanitize_user( current( explode( '@', $billing_email ) ) );
					if ( empty( $username ) || username_exists( $username ) ) {
						$username .= '_' . wp_rand( 100, 999 );
					}
					$password = wp_generate_password( 12, false );
					$new_uid  = wp_create_user( $username, $password, $billing_email );
					if ( ! is_wp_error( $new_uid ) ) {
						$user_id = (int) $new_uid;
						$order->set_customer_id( $user_id );
						$order->save();
						if ( function_exists( 'wp_new_user_notification' ) ) {
							wp_new_user_notification( $user_id, null, 'both' );
						}
					}
				}
			}
		}

		if ( ! $user_id ) {
			return;
		}

		// Prevent duplicate processing
		if ( 'yes' === $order->get_meta( '_iaq_subscription_provisioned' ) ) {
			return;
		}

		global $wpdb;
		$table_plans = IAQ_Database::get_table_name( 'subscription_plans' );

		$provisioned = 0;
		foreach ( $order->get_items() as $item ) {
			$product_id   = is_callable( array( $item, 'get_product_id' ) ) ? $item->get_product_id() : 0;
			$variation_id = is_callable( array( $item, 'get_variation_id' ) ) ? $item->get_variation_id() : 0;

			// Match plan mapped to this WC product ID or variation ID
			$plan = null;
			if ( ! empty( $variation_id ) ) {
				$plan = $wpdb->get_row(
					$wpdb->prepare( "SELECT * FROM {$table_plans} WHERE wc_product_id = %d AND status = 'active'", $variation_id )
				);
			}
			if ( ! $plan && ! empty( $product_id ) ) {
				$plan = $wpdb->get_row(
					$wpdb->prepare( "SELECT * FROM {$table_plans} WHERE wc_product_id = %d AND status = 'active'", $product_id )
				);
			}

			// Fallback: check WooCommerce product meta _iaq_linked_plan_id
			if ( ! $plan ) {
				$meta_plan_id = 0;
				if ( ! empty( $variation_id ) ) {
					$meta_plan_id = absint( get_post_meta( $variation_id, '_iaq_linked_plan_id', true ) );
				}
				if ( ! $meta_plan_id && ! empty( $product_id ) ) {
					$meta_plan_id = absint( get_post_meta( $product_id, '_iaq_linked_plan_id', true ) );
				}
				if ( $meta_plan_id > 0 ) {
					$plan = self::get_plan( $meta_plan_id );
				}
			}

			if ( $plan ) {
				self::grant_subscription(
					$user_id,
					$plan->id,
					$order_id,
					sprintf( 'Auto-provisioned via WooCommerce Order #%d', $order_id )
				);
				$provisioned++;
			}
		}

		if ( $provisioned > 0 ) {
			$order->update_meta_data( '_iaq_subscription_provisioned', 'yes' );
			$order->add_order_note( sprintf( __( 'IndianAgri Quiz Engine: Granted %d active subscription plan(s) to student.', 'indianagri-quiz-engine' ), $provisioned ) );
			$order->save();
		}
	}

	/**
	 * Render Quiz Engine subscription plan selector inside WooCommerce Product edit screen.
	 */
	public static function add_wc_product_subscription_field() {
		global $post;
		if ( ! $post || empty( $post->ID ) ) {
			return;
		}

		$plans = self::get_plans( array( 'status' => 'active' ) );
		$options = array(
			'' => __( '— No Quiz Subscription Linked —', 'indianagri-quiz-engine' ),
		);
		$current_plan_id = '';

		foreach ( $plans as $p ) {
			$options[ $p->id ] = sprintf( '%s (₹%s, %d %s)', $p->name, number_format( (float) $p->price, 0 ), $p->duration_value, ucfirst( $p->duration_unit ) );
			if ( (int) $p->wc_product_id === (int) $post->ID ) {
				$current_plan_id = (string) $p->id;
			}
		}

		if ( empty( $current_plan_id ) ) {
			$saved_meta = get_post_meta( $post->ID, '_iaq_linked_plan_id', true );
			if ( ! empty( $saved_meta ) ) {
				$current_plan_id = (string) $saved_meta;
			}
		}

		echo '<div class="options_group show_if_simple show_if_variable">';
		woocommerce_wp_select(
			array(
				'id'          => '_iaq_linked_plan_id',
				'label'       => __( 'IndianAgri Quiz Plan', 'indianagri-quiz-engine' ),
				'description' => __( 'Select the Quiz Engine subscription plan granted to students when purchasing this product.', 'indianagri-quiz-engine' ),
				'desc_tip'    => true,
				'value'       => $current_plan_id,
				'options'     => $options,
			)
		);
		echo '</div>';
	}

	/**
	 * Save Quiz Engine subscription plan setting on WooCommerce Product edit screen.
	 *
	 * @param int $post_id Product post ID.
	 */
	public static function save_wc_product_subscription_field( $post_id ) {
		if ( ! isset( $_POST['_iaq_linked_plan_id'] ) ) {
			return;
		}

		global $wpdb;
		$table_plans = IAQ_Database::get_table_name( 'subscription_plans' );
		$selected_plan_id = absint( $_POST['_iaq_linked_plan_id'] );

		update_post_meta( $post_id, '_iaq_linked_plan_id', $selected_plan_id );

		// Clear old plan that pointed to this product if changed
		$wpdb->query(
			$wpdb->prepare(
				"UPDATE {$table_plans} SET wc_product_id = NULL WHERE wc_product_id = %d AND id != %d",
				$post_id,
				$selected_plan_id
			)
		);

		// Link new plan
		if ( $selected_plan_id > 0 ) {
			$wpdb->update(
				$table_plans,
				array( 'wc_product_id' => $post_id ),
				array( 'id' => $selected_plan_id ),
				array( '%d' ),
				array( '%d' )
			);
		}
	}

	/**
	 * Display a subscription activation banner on WooCommerce order received / thank you page.
	 *
	 * @param int $order_id WooCommerce order ID.
	 */
	public static function render_order_thankyou_subscription_banner( $order_id ) {
		if ( ! $order_id || ! function_exists( 'wc_get_order' ) ) {
			return;
		}

		$order = wc_get_order( $order_id );
		if ( ! $order ) {
			return;
		}

		// Ensure order activation is evaluated in real-time
		self::handle_wc_order_activated( $order_id );

		$has_quiz_plan = false;
		global $wpdb;
		$table_plans = IAQ_Database::get_table_name( 'subscription_plans' );

		foreach ( $order->get_items() as $item ) {
			$product_id   = $item->get_product_id();
			$variation_id = $item->get_variation_id();
			$plan = null;
			if ( $variation_id ) {
				$plan = $wpdb->get_row( $wpdb->prepare( "SELECT id FROM {$table_plans} WHERE wc_product_id = %d AND status = 'active'", $variation_id ) );
			}
			if ( ! $plan && $product_id ) {
				$plan = $wpdb->get_row( $wpdb->prepare( "SELECT id FROM {$table_plans} WHERE wc_product_id = %d AND status = 'active'", $product_id ) );
			}
			if ( ! $plan && $product_id ) {
				$meta_pid = absint( get_post_meta( $product_id, '_iaq_linked_plan_id', true ) );
				if ( $meta_pid > 0 ) {
					$plan = true;
				}
			}
			if ( $plan ) {
				$has_quiz_plan = true;
				break;
			}
		}

		if ( ! $has_quiz_plan ) {
			return;
		}

		$is_logged_in  = is_user_logged_in();
		$practice_url  = home_url( '/practice-quiz/' );
		$dashboard_url = self::get_student_dashboard_url();
		?>
		<div style="background:#ecfdf5;border:2px solid #10b981;border-radius:12px;padding:24px;margin:20px 0 30px 0;text-align:center;">
			<div style="font-size:36px;margin-bottom:8px;">🎓 ✅</div>
			<h2 style="color:#065f46;margin:0 0 8px 0;font-size:22px;font-weight:700;">
				<?php esc_html_e( 'Your Quiz Subscription is Activated!', 'indianagri-quiz-engine' ); ?>
			</h2>
			<p style="color:#047857;font-size:15px;margin:0 0 18px 0;max-width:600px;margin-left:auto;margin-right:auto;">
				<?php esc_html_e( 'Your payment was successful and your full access to all agricultural mock tests, practice sets, and solutions is unlocked.', 'indianagri-quiz-engine' ); ?>
			</p>
			<?php if ( ! $is_logged_in ) : ?>
				<p style="color:#b45309;background:#fef3c7;padding:10px 16px;border-radius:8px;font-size:14px;display:inline-block;margin:0 0 16px 0;">
					⚠️ <?php printf( esc_html__( 'Please log in with your email (%s) to start taking your examinations.', 'indianagri-quiz-engine' ), esc_html( $order->get_billing_email() ) ); ?>
				</p>
				<div>
					<?php $thankyou_login_url = class_exists( 'IAQ_Frontend' ) ? IAQ_Frontend::get_student_login_url( $practice_url ) : wp_login_url( $practice_url ); ?>
					<a href="<?php echo esc_url( $thankyou_login_url ); ?>" style="display:inline-block;background:#117E3A;color:#fff;padding:12px 28px;border-radius:8px;font-weight:700;text-decoration:none;font-size:15px;box-shadow:0 4px 6px -1px rgba(17,126,58,0.25);">
						<?php esc_html_e( 'Log In & Start Practicing', 'indianagri-quiz-engine' ); ?> &rarr;
					</a>
				</div>
			<?php else : ?>
				<div style="display:flex;gap:12px;justify-content:center;flex-wrap:wrap;align-items:center;">
					<a href="<?php echo esc_url( $practice_url ); ?>" style="display:inline-block;background:#117E3A;color:#fff;padding:13px 28px;border-radius:8px;font-weight:700;text-decoration:none;font-size:15px;box-shadow:0 4px 6px -1px rgba(17,126,58,0.25);">
						<?php esc_html_e( 'Start Practicing Quizzes Now', 'indianagri-quiz-engine' ); ?> &rarr;
					</a>
					<a href="<?php echo esc_url( $dashboard_url ); ?>" style="display:inline-block;background:#0f172a;color:#fff;padding:13px 24px;border-radius:8px;font-weight:700;text-decoration:none;font-size:15px;">
						<?php esc_html_e( 'Student Dashboard', 'indianagri-quiz-engine' ); ?>
					</a>
				</div>
			<?php endif; ?>
		</div>
		<?php
	}

	/**
	 * Retrieve or automatically create the public Student Dashboard page URL.
	 *
	 * Guaranteed never to return a 404!
	 *
	 * @return string Public URL to student dashboard.
	 */
	public static function get_student_dashboard_url() {
		// 1. Check if a custom dashboard URL is explicitly configured
		$configured_url = get_option( 'iaq_student_dashboard_url', '' );
		if ( ! empty( $configured_url ) ) {
			return esc_url( $configured_url );
		}

		// 2. Search for any published page containing the shortcode [iaq_student_dashboard]
		global $wpdb;
		$page_id = $wpdb->get_var(
			"SELECT ID FROM {$wpdb->posts} 
			 WHERE post_type = 'page' 
			   AND post_status = 'publish' 
			   AND post_content LIKE '%[iaq_student_dashboard%' 
			 ORDER BY ID ASC LIMIT 1"
		);

		if ( $page_id ) {
			return get_permalink( (int) $page_id );
		}

		// 3. Search for existing page by common slugs ('student-dashboard', 'dashboard', 'my-dashboard')
		foreach ( array( 'student-dashboard', 'dashboard', 'my-dashboard' ) as $slug ) {
			$page = get_page_by_path( $slug );
			if ( $page && 'publish' === $page->post_status ) {
				// Make sure our shortcode is inside this page
				if ( false === strpos( $page->post_content, '[iaq_student_dashboard]' ) ) {
					wp_update_post(
						array(
							'ID'           => $page->ID,
							'post_content' => $page->post_content . "\n\n" . '[iaq_student_dashboard]',
						)
					);
				}
				return get_permalink( $page->ID );
			}
		}

		// 4. Automatically create the "Student Dashboard" page if none of the above exist
		return self::ensure_student_dashboard_page();
	}

	/**
	 * Automatically create the Student Dashboard page with shortcode if missing.
	 *
	 * @return string URL of created page.
	 */
	public static function ensure_student_dashboard_page() {
		global $wpdb;
		$existing_id = $wpdb->get_var(
			"SELECT ID FROM {$wpdb->posts} 
			 WHERE post_type = 'page' 
			   AND post_status = 'publish' 
			   AND (post_name = 'student-dashboard' OR post_content LIKE '%[iaq_student_dashboard%')
			 LIMIT 1"
		);

		if ( $existing_id ) {
			return get_permalink( (int) $existing_id );
		}

		$new_page_id = wp_insert_post(
			array(
				'post_title'     => 'Student Dashboard',
				'post_name'      => 'student-dashboard',
				'post_content'   => '<!-- wp:shortcode -->[iaq_student_dashboard]<!-- /wp:shortcode -->',
				'post_status'    => 'publish',
				'post_type'      => 'page',
				'comment_status' => 'closed',
			)
		);

		if ( $new_page_id && ! is_wp_error( $new_page_id ) ) {
			if ( function_exists( 'flush_rewrite_rules' ) ) {
				flush_rewrite_rules( false );
			}
			return get_permalink( (int) $new_page_id );
		}

		// Fallback: WooCommerce My Account page or site root
		if ( function_exists( 'wc_get_page_permalink' ) ) {
			$myaccount_url = wc_get_page_permalink( 'myaccount' );
			if ( ! empty( $myaccount_url ) ) {
				return $myaccount_url;
			}
		}

		return home_url( '/' );
	}

	/**
	 * Automatically sweep and transition completed/expired subscriptions to 'expired' status,
	 * and update student active state accordingly.
	 *
	 * @param int|null $user_id Optional specific user ID to evaluate. If null, sweeps globally.
	 * @return int Number of subscriptions transitioned to expired.
	 */
	public static function sync_expired_subscriptions( $user_id = null ) {
		if ( $user_id && ! defined( 'IAQ_TESTING' ) && isset( self::$synced_users[ (int) $user_id ] ) ) {
			return 0;
		}

		global $wpdb;
		$table_subs = IAQ_Database::get_table_name( 'user_subscriptions' );
		$now        = current_time( 'mysql' );
		$is_mock    = ( defined( 'IAQ_TESTING' ) && IAQ_TESTING ) || ( class_exists( 'Mock_WPDB', false ) && $wpdb instanceof Mock_WPDB );

		// Production global sweep: use a 5-minute lock upfront and bounded batch to prevent O(N) timeouts.
		if ( ! $user_id && ! $is_mock ) {
			if ( function_exists( 'get_transient' ) && false !== get_transient( 'iaq_subs_global_sweep_lock' ) ) {
				return 0;
			}
			if ( function_exists( 'set_transient' ) ) {
				set_transient( 'iaq_subs_global_sweep_lock', 1, 300 );
			}

			$sample_uids = $wpdb->get_col(
				$wpdb->prepare(
					"SELECT DISTINCT user_id FROM {$table_subs} WHERE status = 'active' AND expiry_date < %s LIMIT 25",
					$now
				)
			);

			$transitioned_count = 0;
			if ( ! empty( $sample_uids ) ) {
				$transitioned_count = (int) $wpdb->query(
					$wpdb->prepare(
						"UPDATE {$table_subs} SET status = 'expired', updated_at = %s WHERE status = 'active' AND expiry_date < %s",
						$now,
						$now
					)
				);

				if ( function_exists( 'delete_transient' ) ) {
					delete_transient( 'iaq_sub_analytics_v1' );
				}

				foreach ( $sample_uids as $uid ) {
					$uid = (int) $uid;
					if ( $uid > 0 ) {
						unset( self::$active_subs_cache[ $uid ], self::$all_subs_cache[ $uid ], self::$synced_users[ $uid ] );
						self::sync_student_deactivation_status( $uid );
					}
				}
			}

			return $transitioned_count;
		}

		if ( $user_id ) {
			$expired_rows = $wpdb->get_results(
				$wpdb->prepare(
					"SELECT id, user_id, expiry_date FROM {$table_subs} WHERE user_id = %d AND status = 'active' AND expiry_date < %s",
					$user_id,
					$now
				)
			);
		} else {
			$expired_rows = $wpdb->get_results(
				$wpdb->prepare(
					"SELECT id, user_id, expiry_date FROM {$table_subs} WHERE status = 'active' AND expiry_date < %s",
					$now
				)
			);
		}

		if ( empty( $expired_rows ) ) {
			if ( $user_id ) {
				if ( ! defined( 'IAQ_TESTING' ) ) {
					self::$synced_users[ (int) $user_id ] = true;
				}
				self::sync_student_deactivation_status( (int) $user_id );
			}
			return 0;
		}

		$affected_user_ids = array();
		$transitioned_count = 0;
		foreach ( $expired_rows as $row ) {
			if ( ! empty( $row->expiry_date ) && strtotime( $row->expiry_date ) >= strtotime( $now ) ) {
				continue;
			}

			$wpdb->update(
				$table_subs,
				array(
					'status'     => 'expired',
					'updated_at' => $now,
				),
				array( 'id' => (int) $row->id ),
				array( '%s', '%s' ),
				array( '%d' )
			);
			$affected_user_ids[ (int) $row->user_id ] = true;
			$transitioned_count++;
		}

		// Evaluate student account active state for all affected students.
		foreach ( array_keys( $affected_user_ids ) as $uid ) {
			self::clear_subscription_cache( (int) $uid );
			self::sync_student_deactivation_status( (int) $uid );
		}

		return $transitioned_count;
	}

	/**
	 * Evaluate and update student account status based on active subscriptions.
	 *
	 * When a student's subscription is complete and no active subscriptions remain:
	 * Deactivates the student status, sets user meta, and triggers hook.
	 *
	 * @param int $user_id WordPress User ID.
	 * @return bool True if student is active, false if deactivated.
	 */
	public static function sync_student_deactivation_status( $user_id ) {
		if ( empty( $user_id ) ) {
			return false;
		}

		// Administrators and instructors are exempt from student deactivation.
		if ( user_can( $user_id, 'manage_options' ) || user_can( $user_id, 'manage_iaq_quizzes' ) || user_can( $user_id, 'administrator' ) || ( function_exists( 'is_super_admin' ) && is_super_admin( $user_id ) ) ) {
			update_user_meta( $user_id, '_iaq_student_active', 1 );
			update_user_meta( $user_id, '_iaq_subscription_status', 'active' );
			return true;
		}

		$active_subs = self::get_user_active_subscriptions( $user_id );
		$is_active   = ! empty( $active_subs );

		if ( $is_active ) {
			if ( 1 !== (int) get_user_meta( $user_id, '_iaq_student_active', true ) ) {
				update_user_meta( $user_id, '_iaq_student_active', 1 );
			}
			if ( 'active' !== get_user_meta( $user_id, '_iaq_subscription_status', true ) ) {
				update_user_meta( $user_id, '_iaq_subscription_status', 'active' );
			}
			if ( '' !== get_user_meta( $user_id, '_iaq_deactivated_at', true ) ) {
				delete_user_meta( $user_id, '_iaq_deactivated_at' );
			}
		} else {
			// Check if the user had at least one subscription that has completed/expired.
			$all_subs = self::get_user_subscriptions( $user_id, 'all' );
			if ( ! empty( $all_subs ) ) {
				update_user_meta( $user_id, '_iaq_student_active', 0 );
				update_user_meta( $user_id, '_iaq_subscription_status', 'expired' );
				if ( ! get_user_meta( $user_id, '_iaq_deactivated_at', true ) ) {
					update_user_meta( $user_id, '_iaq_deactivated_at', current_time( 'mysql' ) );
				}

				/**
				 * Fires when a student account is automatically deactivated after subscription completes.
				 *
				 * @param int   $user_id  Student WordPress User ID.
				 * @param array $all_subs All past subscription records.
				 */
				do_action( 'iaq_student_subscription_completed_deactivated', $user_id, $all_subs );
			}
		}

		return $is_active;
	}

	/**
	 * Check if a student user is currently active with valid subscription.
	 *
	 * @param int $user_id WordPress User ID.
	 * @return bool
	 */
	public static function is_student_active( $user_id ) {
		if ( empty( $user_id ) ) {
			return false;
		}
		if ( function_exists( 'user_can' ) && ( user_can( $user_id, 'manage_options' ) || user_can( $user_id, 'manage_iaq_quizzes' ) || user_can( $user_id, 'administrator' ) || ( function_exists( 'is_super_admin' ) && is_super_admin( $user_id ) ) ) ) {
			return true;
		}
		self::sync_expired_subscriptions( $user_id );
		$active_meta = get_user_meta( $user_id, '_iaq_student_active', true );
		if ( '' !== $active_meta ) {
			return (bool) $active_meta;
		}
		return self::sync_student_deactivation_status( $user_id );
	}

	/**
	 * WooCommerce Order Refunded Hook.
	 *
	 * @param int $order_id WooCommerce Order ID.
	 */
	public static function handle_wc_order_refunded( $order_id ) {
		global $wpdb;
		$table_subs = IAQ_Database::get_table_name( 'user_subscriptions' );

		$affected_uids = $wpdb->get_col(
			$wpdb->prepare( "SELECT DISTINCT user_id FROM {$table_subs} WHERE wc_order_id = %d", $order_id )
		);

		$wpdb->update(
			$table_subs,
			array(
				'status'     => 'refunded',
				'notes'      => sprintf( 'Revoked due to WooCommerce Order #%d refund', $order_id ),
				'updated_at' => current_time( 'mysql' ),
			),
			array( 'wc_order_id' => $order_id, 'status' => 'active' ),
			array( '%s', '%s', '%s' ),
			array( '%d', '%s' )
		);

		if ( ! empty( $affected_uids ) ) {
			foreach ( $affected_uids as $uid ) {
				self::sync_student_deactivation_status( (int) $uid );
			}
		}
	}

	/**
	 * WooCommerce Order Cancelled Hook.
	 *
	 * @param int $order_id WooCommerce Order ID.
	 */
	public static function handle_wc_order_cancelled( $order_id ) {
		global $wpdb;
		$table_subs = IAQ_Database::get_table_name( 'user_subscriptions' );

		$affected_uids = $wpdb->get_col(
			$wpdb->prepare( "SELECT DISTINCT user_id FROM {$table_subs} WHERE wc_order_id = %d", $order_id )
		);

		$wpdb->update(
			$table_subs,
			array(
				'status'     => 'cancelled',
				'notes'      => sprintf( 'Cancelled due to WooCommerce Order #%d cancellation', $order_id ),
				'updated_at' => current_time( 'mysql' ),
			),
			array( 'wc_order_id' => $order_id, 'status' => 'active' ),
			array( '%s', '%s', '%s' ),
			array( '%d', '%s' )
		);

		if ( ! empty( $affected_uids ) ) {
			foreach ( $affected_uids as $uid ) {
				self::sync_student_deactivation_status( (int) $uid );
			}
		}
	}

	/**
	 * Format human-readable remaining time until a subscription's expiry date.
	 *
	 * @param string $expiry_date MySQL datetime string.
	 * @return array{is_expired:bool,is_expiring_soon:bool,seconds_left:int,label:string}
	 */
	public static function format_remaining_time( $expiry_date ) {
		if ( empty( $expiry_date ) ) {
			return array(
				'is_expired'       => true,
				'is_expiring_soon' => false,
				'seconds_left'     => 0,
				'label'            => __( 'N/A', 'indianagri-quiz-engine' ),
			);
		}

		$now_ts    = function_exists( 'current_time' ) ? (int) current_time( 'timestamp' ) : time();
		$expiry_ts = strtotime( $expiry_date );

		if ( false === $expiry_ts ) {
			return array(
				'is_expired'       => true,
				'is_expiring_soon' => false,
				'seconds_left'     => 0,
				'label'            => __( 'Invalid Date', 'indianagri-quiz-engine' ),
			);
		}

		$diff = $expiry_ts - $now_ts;
		if ( $diff <= 0 ) {
			$ago_days = (int) floor( abs( $diff ) / 86400 );
			$ago_lbl  = ( $ago_days >= 1 )
				? sprintf( _n( 'Expired %d day ago', 'Expired %d days ago', $ago_days, 'indianagri-quiz-engine' ), $ago_days )
				: __( 'Expired today', 'indianagri-quiz-engine' );

			return array(
				'is_expired'       => true,
				'is_expiring_soon' => false,
				'seconds_left'     => 0,
				'label'            => $ago_lbl,
			);
		}

		$days_total = (int) floor( $diff / 86400 );
		$hours      = (int) floor( ( $diff % 86400 ) / 3600 );
		$mins       = (int) floor( ( $diff % 3600 ) / 60 );

		if ( $days_total >= 30 ) {
			$months    = (int) floor( $days_total / 30 );
			$rem_days  = $days_total % 30;
			$label     = ( $rem_days > 0 )
				? sprintf( __( '%1$d mo, %2$d d left', 'indianagri-quiz-engine' ), $months, $rem_days )
				: sprintf( _n( '%d month left', '%d months left', $months, 'indianagri-quiz-engine' ), $months );
		} elseif ( $days_total >= 1 ) {
			$label = ( $hours > 0 )
				? sprintf( __( '%1$dd %2$dh left', 'indianagri-quiz-engine' ), $days_total, $hours )
				: sprintf( _n( '%d day left', '%d days left', $days_total, 'indianagri-quiz-engine' ), $days_total );
		} elseif ( $hours >= 1 ) {
			$label = sprintf( __( '%1$dh %2$dm left', 'indianagri-quiz-engine' ), $hours, $mins );
		} else {
			$label = sprintf( _n( '%d min left', '%d mins left', max( 1, $mins ), 'indianagri-quiz-engine' ), max( 1, $mins ) );
		}

		return array(
			'is_expired'       => false,
			'is_expiring_soon' => ( $diff <= ( 7 * 86400 ) ),
			'seconds_left'     => $diff,
			'label'            => $label,
		);
	}

	/**
	 * Compute subscription purchase counts, active students, expiring soon, and plan-wise totals.
	 *
	 * @return array
	 */
	public static function get_subscription_analytics() {
		global $wpdb;
		$table_subs = IAQ_Database::get_table_name( 'user_subscriptions' );
		$now        = current_time( 'mysql' );
		$now_ts     = function_exists( 'current_time' ) ? (int) current_time( 'timestamp' ) : time();
		$soon_ts    = $now_ts + ( 7 * 86400 );
		$soon_mysql = date( 'Y-m-d H:i:s', $soon_ts );
		$is_mock    = ( defined( 'IAQ_TESTING' ) && IAQ_TESTING ) || ( class_exists( 'Mock_WPDB', false ) && $wpdb instanceof Mock_WPDB );

		if ( ! $is_mock && function_exists( 'get_transient' ) ) {
			$cached = get_transient( 'iaq_sub_analytics_v1' );
			if ( false !== $cached && is_array( $cached ) ) {
				return $cached;
			}
		}

		$summary = array(
			'active_students'     => 0,
			'active_records'      => 0,
			'total_purchases'     => 0,
			'paid_wc_purchases'   => 0,
			'expiring_soon_count' => 0,
			'total_revenue'       => 0.0,
			'by_plan'             => array(),
		);

		// Fast SQL aggregation in production MySQL to avoid loading full subscription tables into PHP memory.
		if ( ! $is_mock ) {
			try {
				$cols     = $wpdb->get_col( "DESCRIBE {$table_subs}", 0 );
				$cols_map = is_array( $cols ) ? array_flip( $cols ) : array();

				$price_col  = isset( $cols_map['price_snapshot'] ) ? 'price_snapshot' : ( isset( $cols_map['amount_paid'] ) ? 'amount_paid' : '0' );
				$order_col  = isset( $cols_map['wc_order_id'] ) ? 'wc_order_id' : ( isset( $cols_map['order_id'] ) ? 'order_id' : '' );
				$pname_col  = isset( $cols_map['plan_name_snapshot'] ) ? 'plan_name_snapshot' : ( isset( $cols_map['plan_name'] ) ? 'plan_name' : '' );
				$scope_col  = isset( $cols_map['access_type_snapshot'] ) ? 'access_type_snapshot' : ( isset( $cols_map['access_scope'] ) ? 'access_scope' : '' );

				$order_expr = ! empty( $order_col ) ? "{$order_col} IS NOT NULL AND {$order_col} > 0" : '1 = 0';
				$pname_expr = ! empty( $pname_col ) ? "MAX({$pname_col})" : 'NULL';
				$scope_expr = ! empty( $scope_col ) ? "MAX({$scope_col})" : 'NULL';

				$agg = $wpdb->get_row(
					$wpdb->prepare(
						"SELECT
							COUNT(DISTINCT CASE WHEN status = 'active' AND expiry_date >= %s THEN user_id ELSE NULL END) AS active_students,
							COALESCE(SUM(CASE WHEN status = 'active' AND expiry_date >= %s THEN 1 ELSE 0 END), 0) AS active_records,
							COALESCE(SUM(CASE WHEN status NOT IN ('cancelled','refunded','revoked') THEN 1 ELSE 0 END), 0) AS total_purchases,
							COALESCE(SUM(CASE WHEN status NOT IN ('cancelled','refunded','revoked') AND {$order_expr} THEN 1 ELSE 0 END), 0) AS paid_wc_purchases,
							COALESCE(SUM(CASE WHEN status = 'active' AND expiry_date >= %s AND expiry_date <= %s THEN 1 ELSE 0 END), 0) AS expiring_soon_count,
							COALESCE(SUM(CASE WHEN status NOT IN ('cancelled','refunded','revoked') THEN {$price_col} ELSE 0 END), 0) AS total_revenue
						FROM {$table_subs}",
						$now,
						$now,
						$now,
						$soon_mysql
					)
				);

				if ( $agg ) {
					$summary['active_students']     = (int) $agg->active_students;
					$summary['active_records']      = (int) $agg->active_records;
					$summary['total_purchases']     = (int) $agg->total_purchases;
					$summary['paid_wc_purchases']   = (int) $agg->paid_wc_purchases;
					$summary['expiring_soon_count'] = (int) $agg->expiring_soon_count;
					$summary['total_revenue']       = (float) $agg->total_revenue;
				}

				$plan_rows = $wpdb->get_results(
					$wpdb->prepare(
						"SELECT
							plan_id,
							{$pname_expr} AS plan_name,
							{$scope_expr} AS access_type,
							COUNT(DISTINCT CASE WHEN status = 'active' AND expiry_date >= %s THEN user_id ELSE NULL END) AS active_students,
							COALESCE(SUM(CASE WHEN status NOT IN ('cancelled','refunded','revoked') THEN 1 ELSE 0 END), 0) AS total_purchases,
							COALESCE(SUM(CASE WHEN status NOT IN ('cancelled','refunded','revoked') THEN {$price_col} ELSE 0 END), 0) AS revenue
						FROM {$table_subs}
						GROUP BY plan_id
						ORDER BY active_students DESC, total_purchases DESC
						LIMIT 50",
						$now
					)
				);

				if ( is_array( $plan_rows ) ) {
					foreach ( $plan_rows as $pr ) {
						$pid = (int) $pr->plan_id;
						$summary['by_plan'][] = array(
							'plan_id'         => $pid,
							'plan_name'       => ! empty( $pr->plan_name ) ? $pr->plan_name : sprintf( __( 'Plan #%d', 'indianagri-quiz-engine' ), $pid ),
							'access_type'     => ! empty( $pr->access_type ) ? $pr->access_type : 'all_access',
							'active_students' => (int) $pr->active_students,
							'total_purchases' => (int) $pr->total_purchases,
							'revenue'         => (float) $pr->revenue,
						);
					}
				}

				if ( function_exists( 'set_transient' ) ) {
					set_transient( 'iaq_sub_analytics_v1', $summary, 60 );
				}
			} catch ( \Throwable $e ) {
				return $summary;
			}

			return $summary;
		}

		$rows = $wpdb->get_results( "SELECT id, user_id, plan_id, plan_name_snapshot, price_snapshot, access_type_snapshot, start_date, expiry_date, wc_order_id, status FROM {$table_subs} ORDER BY id DESC" );
		if ( empty( $rows ) ) {
			return $summary;
		}

		$active_uids = array();
		$plan_stats  = array();

		foreach ( $rows as $r ) {
			$pid        = (int) $r->plan_id;
			$plan_label = ! empty( $r->plan_name_snapshot ) ? $r->plan_name_snapshot : ( ! empty( $r->plan_name ) ? $r->plan_name : sprintf( __( 'Plan #%d', 'indianagri-quiz-engine' ), $pid ) );
			$price      = isset( $r->price_snapshot ) ? (float) $r->price_snapshot : ( isset( $r->amount_paid ) ? (float) $r->amount_paid : 0.0 );
			$scope      = ! empty( $r->access_type_snapshot ) ? $r->access_type_snapshot : ( ! empty( $r->access_scope ) ? $r->access_scope : 'all_access' );
			$exp_ts     = ! empty( $r->expiry_date ) ? strtotime( $r->expiry_date ) : 0;
			$is_act     = ( 'active' === $r->status && $exp_ts >= $now_ts );

			if ( ! isset( $plan_stats[ $pid ] ) ) {
				$plan_stats[ $pid ] = array(
					'plan_id'         => $pid,
					'plan_name'       => $plan_label,
					'access_type'     => $scope,
					'active_uids'     => array(),
					'active_students' => 0,
					'total_purchases' => 0,
					'revenue'         => 0.0,
				);
			}

			if ( ! in_array( $r->status, array( 'cancelled', 'refunded', 'revoked' ), true ) ) {
				$summary['total_purchases']++;
				$plan_stats[ $pid ]['total_purchases']++;
				$summary['total_revenue']            += $price;
				$plan_stats[ $pid ]['revenue']       += $price;
				if ( ! empty( $r->wc_order_id ) && (int) $r->wc_order_id > 0 ) {
					$summary['paid_wc_purchases']++;
				}
			}

			if ( $is_act ) {
				$summary['active_records']++;
				$active_uids[ (int) $r->user_id ]               = true;
				$plan_stats[ $pid ]['active_uids'][ (int) $r->user_id ] = true;
				if ( $r->expiry_date <= $soon_mysql ) {
					$summary['expiring_soon_count']++;
				}
			}
		}

		$summary['active_students'] = count( $active_uids );

		foreach ( $plan_stats as &$ps ) {
			$ps['active_students'] = count( $ps['active_uids'] );
			unset( $ps['active_uids'] );
		}
		unset( $ps );

		usort(
			$plan_stats,
			function( $a, $b ) {
				if ( $a['active_students'] !== $b['active_students'] ) {
					return $b['active_students'] <=> $a['active_students'];
				}
				return $b['total_purchases'] <=> $a['total_purchases'];
			}
		);

		$summary['by_plan'] = $plan_stats;
		return $summary;
	}
}
