<?php
/**
 * Test Suite: Subscription Plans, Calendar Expiry, & WooCommerce Monetization
 *
 * @package IndianAgri_Quiz_Engine
 */

class Test_Subscriptions_Monetization {

	public static function run() {
		echo "\nRunning Test_Subscriptions_Monetization...\n";

		self::test_plan_creation_and_attributes();
		self::test_trial_plan_at_rs_9_before_monthly();
		self::test_calendar_aware_expiry_calculations();
		self::test_student_subscription_provisioning_and_stacking();
		self::test_admin_manual_revocation();
		self::test_woocommerce_order_processing_and_idempotency();
		self::test_woocommerce_refund_revocation();
		self::test_automatic_student_deactivation_on_expiry_and_reactivation();
		self::test_subscription_analytics_and_remaining_time();

		echo "Test_Subscriptions_Monetization: ALL PASS\n";
	}

	private static function test_plan_creation_and_attributes() {
		$plan_id = IAQ_Access_Control::save_plan(
			array(
				'name'              => 'ASRB NET Agronomy 6-Month Pass',
				'code'              => 'asrb-agronomy-6m',
				'description'       => 'Full test series for ASRB NET Agronomy aspirants.',
				'price'             => 199.00,
				'duration_value'    => 6,
				'duration_unit'     => 'months',
				'access_type'       => 'exam_specific',
				'included_exam_ids' => 'asrb-net-agronomy',
				'wc_product_id'     => 1001,
				'is_featured'       => 1,
				'status'            => 'active',
			)
		);

		if ( is_wp_error( $plan_id ) || ! $plan_id ) {
			throw new Exception( 'Failed to create subscription plan.' );
		}

		$plan = IAQ_Access_Control::get_plan( $plan_id );
		if ( ! $plan || 'ASRB NET Agronomy 6-Month Pass' !== $plan->name ) {
			throw new Exception( 'Retrieved subscription plan does not match saved parameters.' );
		}
		if ( 'exam_specific' !== $plan->access_type || 'asrb-net-agronomy' !== $plan->included_exam_ids ) {
			throw new Exception( 'Exam specific scope was not properly saved.' );
		}

		echo "  [PASS] Subscription plan creation and scoped attributes verified.\n";
	}

	private static function test_calendar_aware_expiry_calculations() {
		// 1. Days calculation
		$start_days = '2026-03-01 10:00:00';
		$exp_days   = IAQ_Access_Control::calculate_calendar_expiry( $start_days, 15, 'days' );
		if ( '2026-03-16 10:00:00' !== $exp_days ) {
			throw new Exception( "Calendar days calculation failed: expected 2026-03-16 10:00:00, got {$exp_days}" );
		}

		// 2. Month-end non-leap year (Jan 31 + 1 month = Feb 28)
		$start_jan = '2026-01-31 12:00:00';
		$exp_feb   = IAQ_Access_Control::calculate_calendar_expiry( $start_jan, 1, 'months' );
		if ( '2026-02-28 12:00:00' !== $exp_feb ) {
			throw new Exception( "Month-end calculation (non-leap) failed: expected 2026-02-28 12:00:00, got {$exp_feb}" );
		}

		// 3. Month-end leap year (Jan 31, 2024 + 1 month = Feb 29, 2024)
		$start_leap_jan = '2024-01-31 12:00:00';
		$exp_leap_feb   = IAQ_Access_Control::calculate_calendar_expiry( $start_leap_jan, 1, 'months' );
		if ( '2024-02-29 12:00:00' !== $exp_leap_feb ) {
			throw new Exception( "Month-end calculation (leap year) failed: expected 2024-02-29 12:00:00, got {$exp_leap_feb}" );
		}

		// 4. Leap year Feb 29 transition to non-leap year (Feb 29, 2024 + 1 year = Feb 28, 2025)
		$start_leap_feb = '2024-02-29 15:30:00';
		$exp_year_next  = IAQ_Access_Control::calculate_calendar_expiry( $start_leap_feb, 1, 'years' );
		if ( '2025-02-28 15:30:00' !== $exp_year_next ) {
			throw new Exception( "Leap year to non-leap year transition failed: expected 2025-02-28 15:30:00, got {$exp_year_next}" );
		}

		// 5. Quarter end (Mar 31 + 3 months = Jun 30)
		$start_mar = '2026-03-31 08:00:00';
		$exp_jun   = IAQ_Access_Control::calculate_calendar_expiry( $start_mar, 3, 'months' );
		if ( '2026-06-30 08:00:00' !== $exp_jun ) {
			throw new Exception( "Quarter-end month adjustment failed: expected 2026-06-30 08:00:00, got {$exp_jun}" );
		}

		echo "  [PASS] Calendar-aware expiry calculation (month-ends & leap years) verified.\n";
	}

	private static function test_student_subscription_provisioning_and_stacking() {
		$user_id = 42;
		$plan    = IAQ_Access_Control::get_plan_by_code( 'asrb-agronomy-6m' );
		if ( ! $plan ) {
			throw new Exception( 'Could not find test subscription plan.' );
		}

		// Initial grant
		$sub_id_1 = IAQ_Access_Control::grant_subscription( $user_id, $plan->id, null, 'Test Initial Grant' );
		if ( is_wp_error( $sub_id_1 ) || ! $sub_id_1 ) {
			throw new Exception( 'Failed to grant initial student subscription.' );
		}

		$sub_1 = IAQ_Access_Control::get_user_subscriptions( $user_id, 'active' );
		if ( empty( $sub_1 ) || 1 !== count( $sub_1 ) ) {
			throw new Exception( 'Student active subscription list did not reflect initial grant.' );
		}

		$first_expiry = $sub_1[0]->expiry_date;

		// Stacking renewal: grant same plan again before expiry
		$sub_id_2 = IAQ_Access_Control::grant_subscription( $user_id, $plan->id, null, 'Test Stacking Grant' );
		if ( is_wp_error( $sub_id_2 ) || ! $sub_id_2 ) {
			throw new Exception( 'Failed to grant stacked subscription renewal.' );
		}

		global $wpdb;
		$table_subs = IAQ_Database::get_table_name( 'user_subscriptions' );
		$sub_record_2 = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table_subs} WHERE id = %d", $sub_id_2 ) );

		// The second subscription start date must chain from the first expiry date
		if ( $sub_record_2->start_date !== $first_expiry ) {
			throw new Exception( "Stacked subscription start date ({$sub_record_2->start_date}) did not chain from previous expiry ({$first_expiry})." );
		}

		echo "  [PASS] Student subscription entitlement provisioning and stacking verified.\n";
	}

	private static function test_admin_manual_revocation() {
		$user_id = 42;
		$subs    = IAQ_Access_Control::get_user_subscriptions( $user_id, 'active' );
		if ( empty( $subs ) ) {
			throw new Exception( 'No active subscriptions found for revocation test.' );
		}

		$target_sub_id = $subs[0]->id;
		$res = IAQ_Access_Control::revoke_subscription( $target_sub_id, 'Admin manually revoked for fraud violation' );

		if ( ! $res ) {
			throw new Exception( 'Failed to revoke student subscription.' );
		}

		global $wpdb;
		$table_subs = IAQ_Database::get_table_name( 'user_subscriptions' );
		$revoked_row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table_subs} WHERE id = %d", $target_sub_id ) );

		if ( 'cancelled' !== $revoked_row->status ) {
			throw new Exception( 'Revoked subscription status was not updated to cancelled.' );
		}
		if ( strpos( $revoked_row->notes, 'Admin manually revoked' ) === false ) {
			throw new Exception( 'Audit note not appended to revoked subscription.' );
		}

		echo "  [PASS] Admin manual entitlement revocation and audit notes verified.\n";
	}

	private static function test_woocommerce_order_processing_and_idempotency() {
		global $mock_wc_orders;

		$student_id = 99;
		$order_id   = 7788;

		// Create mock order
		$order = new Mock_WC_Order( $order_id, $student_id );
		$order->items[] = new Mock_WC_Order_Item( 1001 ); // Maps to asrb-agronomy-6m
		$mock_wc_orders[ $order_id ] = $order;

		// Trigger order activation hook
		IAQ_Access_Control::handle_wc_order_activated( $order_id );

		// Verify subscription was created for student 99
		$student_subs = IAQ_Access_Control::get_user_subscriptions( $student_id, 'active' );
		if ( empty( $student_subs ) ) {
			throw new Exception( 'WooCommerce order activation failed to provision subscription for customer.' );
		}

		// Verify idempotency flag
		if ( 'yes' !== $order->get_meta( '_iaq_subscription_provisioned' ) ) {
			throw new Exception( 'WooCommerce order did not receive _iaq_subscription_provisioned metadata.' );
		}

		$count_before = count( $student_subs );

		// Simulate duplicate webhook / order status change
		IAQ_Access_Control::handle_wc_order_activated( $order_id );

		$student_subs_after = IAQ_Access_Control::get_user_subscriptions( $student_id, 'active' );
		if ( count( $student_subs_after ) !== $count_before ) {
			throw new Exception( 'Idempotency failure: duplicate order event created duplicate subscription!' );
		}

		echo "  [PASS] WooCommerce payment verification & idempotent provisioning verified.\n";
	}

	private static function test_woocommerce_refund_revocation() {
		$student_id = 99;
		$order_id   = 7788;

		// Trigger refund hook
		IAQ_Access_Control::handle_wc_order_refunded( $order_id );

		global $wpdb;
		$table_subs = IAQ_Database::get_table_name( 'user_subscriptions' );
		$sub = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table_subs} WHERE wc_order_id = %d", $order_id ) );

		if ( ! $sub || 'refunded' !== $sub->status ) {
			throw new Exception( 'WooCommerce refund hook failed to revoke student entitlement.' );
		}

		echo "  [PASS] WooCommerce refund event revocation policy verified.\n";
	}

	private static function test_automatic_student_deactivation_on_expiry_and_reactivation() {
		global $wpdb;

		$student_id = 555;
		$plan       = IAQ_Access_Control::get_plan_by_code( 'asrb-agronomy-6m' );
		if ( ! $plan ) {
			throw new Exception( 'Could not find subscription plan for deactivation test.' );
		}

		// 1. Grant subscription to student
		$sub_id = IAQ_Access_Control::grant_subscription( $student_id, $plan->id, null, 'Deactivation Test Grant' );
		if ( ! $sub_id || is_wp_error( $sub_id ) ) {
			throw new Exception( 'Failed to grant subscription in deactivation test.' );
		}

		// Verify student is active
		if ( ! IAQ_Access_Control::is_student_active( $student_id ) ) {
			throw new Exception( 'Student should be active after valid subscription grant.' );
		}
		if ( 1 !== (int) get_user_meta( $student_id, '_iaq_student_active', true ) ) {
			throw new Exception( '_iaq_student_active user meta should be 1.' );
		}
		if ( 'active' !== get_user_meta( $student_id, '_iaq_subscription_status', true ) ) {
			throw new Exception( '_iaq_subscription_status user meta should be active.' );
		}

		// 2. Simulate subscription expiry: set expiry_date into the past
		$past_date = gmdate( 'Y-m-d H:i:s', time() - 3600 ); // 1 hour ago
		$table_subs = IAQ_Database::get_table_name( 'user_subscriptions' );
		$wpdb->update(
			$table_subs,
			array( 'expiry_date' => $past_date ),
			array( 'id' => (int) $sub_id )
		);

		// Track action firing
		$action_fired = false;
		$hook_callback = function( $uid, $subs ) use ( &$action_fired, $student_id ) {
			if ( (int) $uid === $student_id ) {
				$action_fired = true;
			}
		};
		add_action( 'iaq_student_subscription_completed_deactivated', $hook_callback, 10, 2 );

		// Run automated sweep
		$transitioned = IAQ_Access_Control::sync_expired_subscriptions( $student_id );
		if ( 1 !== $transitioned ) {
			throw new Exception( "Expected 1 subscription transitioned, got {$transitioned}." );
		}

		// Verify subscription record status transitioned to 'expired'
		$sub_row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table_subs} WHERE id = %d", $sub_id ) );
		if ( 'expired' !== $sub_row->status ) {
			throw new Exception( "Subscription row status was not updated to 'expired', got {$sub_row->status}." );
		}

		// Verify student account is deactivated
		if ( IAQ_Access_Control::is_student_active( $student_id ) ) {
			throw new Exception( 'Student should be deactivated after subscription expired.' );
		}
		if ( 0 !== (int) get_user_meta( $student_id, '_iaq_student_active', true ) ) {
			throw new Exception( '_iaq_student_active meta should be 0 after deactivation.' );
		}
		if ( 'expired' !== get_user_meta( $student_id, '_iaq_subscription_status', true ) ) {
			throw new Exception( '_iaq_subscription_status meta should be expired.' );
		}
		if ( ! get_user_meta( $student_id, '_iaq_deactivated_at', true ) ) {
			throw new Exception( '_iaq_deactivated_at timestamp meta should be set.' );
		}
		if ( ! $action_fired ) {
			throw new Exception( 'iaq_student_subscription_completed_deactivated action did not fire.' );
		}

		// Verify entitlement check returns subscription_expired
		$quiz = (object) array(
			'id'            => 101,
			'access_type'   => 'premium',
			'exam_category' => 'asrb-net-agronomy',
		);
		$entitlement = IAQ_Access_Control::check_user_entitlement( $student_id, $quiz );
		if ( ! empty( $entitlement['allowed'] ) || 'subscription_expired' !== $entitlement['code'] ) {
			throw new Exception( 'Entitlement check should return subscription_expired denial.' );
		}

		// 3. Renew / grant new subscription: student should automatically be reactivated
		$renewal_sub_id = IAQ_Access_Control::grant_subscription( $student_id, $plan->id, null, 'Renewal Test Grant' );
		if ( ! $renewal_sub_id || is_wp_error( $renewal_sub_id ) ) {
			throw new Exception( 'Failed to grant renewal subscription.' );
		}

		if ( ! IAQ_Access_Control::is_student_active( $student_id ) ) {
			throw new Exception( 'Student should be reactivated after renewal grant.' );
		}
		if ( 1 !== (int) get_user_meta( $student_id, '_iaq_student_active', true ) ) {
			throw new Exception( '_iaq_student_active meta should be 1 after reactivation.' );
		}
		if ( 'active' !== get_user_meta( $student_id, '_iaq_subscription_status', true ) ) {
			throw new Exception( '_iaq_subscription_status meta should be active after reactivation.' );
		}
		if ( get_user_meta( $student_id, '_iaq_deactivated_at', true ) ) {
			throw new Exception( '_iaq_deactivated_at timestamp should be deleted upon reactivation.' );
		}

		// Clean up hook
		remove_action( 'iaq_student_subscription_completed_deactivated', $hook_callback, 10 );

		echo "  [PASS] Automatic student deactivation on expiry and instant reactivation on renewal verified.\n";
	}

	private static function test_trial_plan_at_rs_9_before_monthly() {
		global $wpdb;
		// Seed a legacy yearly plan and legacy 7-day ₹9 single-device plan to verify cleanup removes/archives both.
		$table_plans = IAQ_Database::get_table_name( 'subscription_plans' );
		$wpdb->insert(
			$table_plans,
			array(
				'name'           => 'Yearly All Access',
				'slug'           => 'yearly-all-access',
				'price'          => 499.00,
				'currency'       => 'INR',
				'duration_value' => 1,
				'duration_unit'  => 'years',
				'access_type'    => 'all_access',
				'max_devices'    => 1,
				'status'         => 'active',
			)
		);

		IAQ_Database::seed_default_data();
		IAQ_Database::ensure_trial_plan();

		$active_plans = IAQ_Access_Control::get_plans( array( 'status' => 'active' ) );
		foreach ( $active_plans as $ap ) {
			if ( in_array( $ap->slug, array( '7-day-trial-pass', 'yearly-all-access' ), true ) || 'years' === $ap->duration_unit ) {
				throw new Exception( 'Removed Single-Device 7-day trial or Yearly plan must NOT remain active: ' . $ap->slug );
			}
		}

		$trial_1d     = IAQ_Access_Control::get_plan_by_code( '5-day-trial-pass' );
		$monthly_1d   = IAQ_Access_Control::get_plan_by_code( 'monthly-all-access' );
		$quarterly_1d = IAQ_Access_Control::get_plan_by_code( 'quarterly-all-access' );
		$six_mo_1d    = IAQ_Access_Control::get_plan_by_code( 'six-month-all-access' );
		if ( ! $trial_1d || 9.00 !== (float) $trial_1d->price || 5 !== (int) $trial_1d->duration_value || 'days' !== $trial_1d->duration_unit || 1 !== (int) $trial_1d->max_devices || 'active' !== $trial_1d->status ) {
			throw new Exception( 'Single-device 5-day trial pass (₹9 / 5 days / 1 device) missing or misconfigured.' );
		}
		if ( ! $monthly_1d || 39.00 !== (float) $monthly_1d->price || 1 !== (int) $monthly_1d->max_devices ) {
			throw new Exception( 'Single-device monthly plan (₹39 / 1 month / 1 device) missing or misconfigured.' );
		}
		if ( ! $quarterly_1d || 129.00 !== (float) $quarterly_1d->price || ! $six_mo_1d || 249.00 !== (float) $six_mo_1d->price ) {
			throw new Exception( 'Single-device quarterly (₹129) or six-month (₹249) plan price mismatch.' );
		}

		$trial_2d     = IAQ_Access_Control::get_plan_by_code( '7-day-trial-pass-2d' );
		$monthly_2d   = IAQ_Access_Control::get_plan_by_code( 'monthly-all-access-2d' );
		$quarterly_2d = IAQ_Access_Control::get_plan_by_code( 'quarterly-all-access-2d' );
		$six_mo_2d    = IAQ_Access_Control::get_plan_by_code( 'six-month-all-access-2d' );
		if ( ! $trial_2d || 15.00 !== (float) $trial_2d->price || 7 !== (int) $trial_2d->duration_value || 'days' !== $trial_2d->duration_unit || 2 !== (int) $trial_2d->max_devices ) {
			throw new Exception( '2-Device 7-day trial pass (₹15 / 7 days / 2 devices) missing or misconfigured.' );
		}
		if ( ! $monthly_2d || 49.00 !== (float) $monthly_2d->price || 2 !== (int) $monthly_2d->max_devices ) {
			throw new Exception( '2-Device monthly plan (₹49 / 1 month / 2 devices) missing or misconfigured.' );
		}
		if ( ! $quarterly_2d || 149.00 !== (float) $quarterly_2d->price || ! $six_mo_2d || 279.00 !== (float) $six_mo_2d->price ) {
			throw new Exception( '2-Device quarterly (₹149) or six-month (₹279) plan missing or misconfigured.' );
		}

		// Verify 5-Day Trial Pass (Single Device) & 7-Day Trial Pass (2 Devices) appear before their Monthly plans
		$trial_1d_index   = -1;
		$monthly_1d_index = -1;
		$trial_2d_index   = -1;
		$monthly_2d_index = -1;
		foreach ( $active_plans as $idx => $p ) {
			if ( '5-day-trial-pass' === $p->slug ) {
				$trial_1d_index = $idx;
			} elseif ( 'monthly-all-access' === $p->slug ) {
				$monthly_1d_index = $idx;
			} elseif ( '7-day-trial-pass-2d' === $p->slug ) {
				$trial_2d_index = $idx;
			} elseif ( 'monthly-all-access-2d' === $p->slug ) {
				$monthly_2d_index = $idx;
			}
		}

		if ( $trial_1d_index < 0 || $monthly_1d_index < 0 || $trial_1d_index >= $monthly_1d_index ) {
			throw new Exception( "Single-Device 5-Day Trial plan must appear before Monthly All Access. Trial index: {$trial_1d_index}, Monthly index: {$monthly_1d_index}" );
		}
		if ( $trial_2d_index < 0 || $monthly_2d_index < 0 || $trial_2d_index >= $monthly_2d_index ) {
			throw new Exception( "2-Device 7-Day Trial plan must appear before 2-Device Monthly All Access. Trial index: {$trial_2d_index}, Monthly index: {$monthly_2d_index}" );
		}

		// Verify 5-day expiry calculation
		$start_time = '2026-05-01 10:00:00';
		$exp_time   = IAQ_Access_Control::calculate_calendar_expiry( $start_time, $trial_1d->duration_value, $trial_1d->duration_unit );
		if ( '2026-05-06 10:00:00' !== $exp_time ) {
			throw new Exception( "5-day trial expiry calculation mismatch: expected 2026-05-06 10:00:00, got {$exp_time}" );
		}

		// Test provisioning trial subscription to student and verifying snapshot max_devices
		$user_id = 8888;
		$sub_id  = IAQ_Access_Control::grant_subscription( $user_id, $trial_1d->id, null, '5-Day Trial Activation Test' );
		if ( ! $sub_id || is_wp_error( $sub_id ) ) {
			throw new Exception( 'Failed to grant 5-day trial subscription to student.' );
		}

		$user_subs = IAQ_Access_Control::get_user_subscriptions( $user_id, 'active' );
		if ( empty( $user_subs ) || (int) $user_subs[0]->plan_id !== (int) $trial_1d->id ) {
			throw new Exception( 'Student active subscription for 5-day trial was not found.' );
		}

		// Verify frontend select-first subscription UI renders both tiers, summary box, and one disabled Subscribe Now button with 5-Day Trial ₹9 (1D) and no Yearly plan
		if ( class_exists( 'IAQ_Frontend' ) && method_exists( 'IAQ_Frontend', 'render_subscription_plans_shortcode' ) ) {
			$frontend     = new IAQ_Frontend();
			$pricing_html = $frontend->render_subscription_plans_shortcode();
			if ( false === strpos( $pricing_html, 'data-device-tier="1"' ) || false === strpos( $pricing_html, 'data-device-tier="2"' ) ) {
				throw new Exception( 'Subscription pricing template did not render the 1-Device / 2-Device tier switcher.' );
			}
			if ( false === strpos( $pricing_html, 'data-max-devices="2"' ) ) {
				throw new Exception( 'Subscription pricing template did not render 2-Device plan cards.' );
			}
			if ( false === strpos( $pricing_html, '₹9' ) || false === strpos( $pricing_html, '5 Days' ) ) {
				throw new Exception( 'Subscription pricing page must display Single-Device 5-Day Trial Pass at ₹9 / 5 Days.' );
			}
			if ( false !== strpos( $pricing_html, 'Yearly' ) ) {
				throw new Exception( 'Subscription pricing page must NOT display Yearly plan.' );
			}
			if ( 1 !== substr_count( $pricing_html, 'class="iaq-subscribe-submit-btn"' ) ) {
				throw new Exception( 'Subscription pricing page must render exactly one common Subscribe Now button.' );
			}
			if ( false === strpos( $pricing_html, 'iaq-plan-summary' ) || false === strpos( $pricing_html, 'class="iaq-subscribe-submit-btn" disabled' ) ) {
				throw new Exception( 'Subscription pricing page must include summary area and initially disabled Subscribe Now button.' );
			}
		}

		echo "  [PASS] Single Device (₹9 5-Day/₹39/₹129/₹249, no yearly) & Two-Device (₹15 7-Day/₹49/₹149/₹279) plans & UI verified.\n";
	}

	private static function test_subscription_analytics_and_remaining_time() {
		$now_ts  = function_exists( 'current_time' ) ? (int) current_time( 'timestamp' ) : time();
		$soon    = date( 'Y-m-d H:i:s', $now_ts + ( 3 * 86400 ) + 7200 );
		$long    = date( 'Y-m-d H:i:s', $now_ts + ( 45 * 86400 ) );
		$expired = date( 'Y-m-d H:i:s', $now_ts - ( 2 * 86400 ) );

		$r_soon = IAQ_Access_Control::format_remaining_time( $soon );
		if ( $r_soon['is_expired'] || ! $r_soon['is_expiring_soon'] || false === strpos( $r_soon['label'], '3d' ) ) {
			throw new Exception( 'Remaining time formatter mismatch for 3d expiring soon: ' . print_r( $r_soon, true ) );
		}

		$r_long = IAQ_Access_Control::format_remaining_time( $long );
		if ( $r_long['is_expired'] || $r_long['is_expiring_soon'] || false === strpos( $r_long['label'], '1 mo' ) ) {
			throw new Exception( 'Remaining time formatter mismatch for 45d remaining: ' . print_r( $r_long, true ) );
		}

		$r_exp = IAQ_Access_Control::format_remaining_time( $expired );
		if ( ! $r_exp['is_expired'] || false === strpos( $r_exp['label'], 'Expired' ) ) {
			throw new Exception( 'Remaining time formatter mismatch for expired: ' . print_r( $r_exp, true ) );
		}

		$analytics = IAQ_Access_Control::get_subscription_analytics();
		if ( $analytics['active_students'] < 1 || $analytics['total_purchases'] < 1 || empty( $analytics['by_plan'] ) ) {
			throw new Exception( 'Subscription analytics did not aggregate active students or plan breakdown: ' . print_r( $analytics, true ) );
		}

		// Verify global expiration sweep executes cleanly and updates stats without error.
		$swept = IAQ_Access_Control::sync_expired_subscriptions();
		if ( ! is_int( $swept ) || $swept < 0 ) {
			throw new Exception( 'Global sync_expired_subscriptions() must return a non-negative integer.' );
		}

		// Verify Student Subscriptions admin audit template renders cleanly with pagination & device badges.
		$admin_tpl = IAQ_PLUGIN_DIR . 'templates/admin/user-subscriptions.php';
		if ( file_exists( $admin_tpl ) ) {
			ob_start();
			include $admin_tpl;
			$admin_html = ob_get_clean();
			if ( false === strpos( $admin_html, 'Student Subscriptions &amp; Entitlements Audit' ) || false === strpos( $admin_html, 'iaq_sync_expired_subs' ) ) {
				throw new Exception( 'Admin Student Subscriptions template did not render expected audit content.' );
			}
		}

		echo "  [PASS] Subscription purchase analytics, plan breakdown, admin audit template, and remaining time countdown verified.\n";
	}
}
