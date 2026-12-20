<?php
/**
 * Student Subscriptions Audit & Entitlements admin template.
 *
 * @package IndianAgri_Quiz_Engine
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

global $wpdb;
$table_subs = IAQ_Database::get_table_name( 'user_subscriptions' );

$analytics     = IAQ_Access_Control::get_subscription_analytics();
$status_filter = isset( $_GET['status'] ) ? sanitize_key( $_GET['status'] ) : '';
$plan_filter   = isset( $_GET['plan_id'] ) ? absint( $_GET['plan_id'] ) : 0;
$search_term   = isset( $_GET['s'] ) ? sanitize_text_field( wp_unslash( $_GET['s'] ) ) : '';
$paged         = isset( $_GET['paged'] ) ? max( 1, absint( $_GET['paged'] ) ) : 1;
$per_page      = 25;
$offset        = ( $paged - 1 ) * $per_page;
$now_mysql     = current_time( 'mysql' );
$now_ts        = function_exists( 'current_time' ) ? (int) current_time( 'timestamp' ) : time();
$soon_mysql    = date( 'Y-m-d H:i:s', $now_ts + ( 7 * 86400 ) );

$where  = array( '1=1' );
$params = array();

if ( 'active' === $status_filter ) {
	$where[]  = "status = 'active' AND expiry_date >= %s";
	$params[] = $now_mysql;
} elseif ( 'expiring_soon' === $status_filter ) {
	$where[]  = "status = 'active' AND expiry_date >= %s AND expiry_date <= %s";
	$params[] = $now_mysql;
	$params[] = $soon_mysql;
} elseif ( 'expired' === $status_filter ) {
	$where[]  = "(status = 'expired' OR (status = 'active' AND expiry_date < %s))";
	$params[] = $now_mysql;
} elseif ( in_array( $status_filter, array( 'revoked', 'cancelled', 'refunded' ), true ) ) {
	if ( 'revoked' === $status_filter ) {
		$where[] = "status IN ('cancelled', 'refunded')";
	} else {
		$where[]  = 'status = %s';
		$params[] = $status_filter;
	}
}

if ( $plan_filter > 0 ) {
	$where[]  = 'plan_id = %d';
	$params[] = $plan_filter;
}

if ( '' !== trim( $search_term ) ) {
	$needle       = trim( $search_term );
	$like_needle  = '%' . $wpdb->esc_like( $needle ) . '%';
	$search_ors   = array( 'plan_name_snapshot LIKE %s', 'notes LIKE %s' );
	$search_vals  = array( $like_needle, $like_needle );

	if ( is_numeric( $needle ) ) {
		$search_ors[]  = 'user_id = %d';
		$search_vals[] = absint( $needle );
		$search_ors[]  = 'wc_order_id = %d';
		$search_vals[] = absint( $needle );
	} elseif ( class_exists( 'WP_User_Query' ) ) {
		$user_q = new WP_User_Query(
			array(
				'search'         => '*' . $needle . '*',
				'search_columns' => array( 'user_login', 'user_email', 'display_name' ),
				'fields'         => 'ID',
				'number'         => 50,
			)
		);
		$matched_uids = array_filter( array_map( 'absint', (array) $user_q->get_results() ) );
		if ( ! empty( $matched_uids ) ) {
			$u_placeholders = implode( ',', array_fill( 0, count( $matched_uids ), '%d' ) );
			$search_ors[]   = "user_id IN ({$u_placeholders})";
			$search_vals    = array_merge( $search_vals, $matched_uids );
		}
	}

	$where[] = '(' . implode( ' OR ', $search_ors ) . ')';
	$params  = array_merge( $params, $search_vals );
}

$where_sql   = implode( ' AND ', $where );
$count_query = "SELECT COUNT(*) FROM {$table_subs} WHERE {$where_sql}";
$total_items = ! empty( $params )
	? (int) $wpdb->get_var( $wpdb->prepare( $count_query, $params ) )
	: (int) $wpdb->get_var( $count_query );
$total_pages = max( 1, (int) ceil( $total_items / $per_page ) );
if ( $paged > $total_pages ) {
	$paged  = $total_pages;
	$offset = ( $paged - 1 ) * $per_page;
}

$data_query    = "SELECT * FROM {$table_subs} WHERE {$where_sql} ORDER BY id DESC LIMIT %d OFFSET %d";
$data_params   = array_merge( $params, array( $per_page, $offset ) );
$subscriptions = $wpdb->get_results( $wpdb->prepare( $data_query, $data_params ) );
if ( ! is_array( $subscriptions ) ) {
	$subscriptions = array();
}

// Preload user records & active subscription map in batch for just the current page (<= 25 rows).
$user_cache      = array();
$active_uids_map = array();
if ( ! empty( $subscriptions ) ) {
	$uids = array_values(
		array_unique(
			array_filter(
				array_map( function( $s ) { return (int) $s->user_id; }, $subscriptions ),
				function( $id ) { return $id > 0; }
			)
		)
	);
	if ( ! empty( $uids ) ) {
		foreach ( $uids as $uid ) {
			$user_cache[ $uid ] = function_exists( 'get_userdata' ) ? get_userdata( $uid ) : false;
		}
		$placeholders = implode( ',', array_fill( 0, count( $uids ), '%d' ) );
		$act_params   = array_merge( $uids, array( $now_mysql ) );
		$act_uids     = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT DISTINCT user_id FROM {$table_subs} WHERE user_id IN ({$placeholders}) AND status = 'active' AND expiry_date >= %s",
				$act_params
			)
		);
		if ( is_array( $act_uids ) ) {
			foreach ( $act_uids as $auid ) {
				$active_uids_map[ (int) $auid ] = true;
			}
		}
	}
}

$plans    = IAQ_Access_Control::get_plans( array( 'status' => 'active' ) );
$all_plans = IAQ_Access_Control::get_plans( array( 'status' => '' ) );

// Map exam IDs to readable names for exam_specific scopes
$exam_name_map = array();
if ( class_exists( 'IAQ_Examinations' ) ) {
	foreach ( IAQ_Examinations::get_examinations( array( 'status' => '' ) ) as $ex_item ) {
		$exam_name_map[ (int) $ex_item->id ] = ! empty( $ex_item->code ) ? $ex_item->code : $ex_item->name;
	}
}
?>

<div class="wrap iaq-admin-wrap">
	<div class="iaq-header-banner">
		<div class="iaq-header-title">
			<div class="iaq-header-badge"><?php esc_html_e( 'IndianAgriExam.com', 'indianagri-quiz-engine' ); ?></div>
			<h1><?php esc_html_e( 'Student Subscriptions & Entitlements Audit', 'indianagri-quiz-engine' ); ?></h1>
			<p class="iaq-header-desc">
				<?php esc_html_e( 'Track how many students purchased each plan or mock test package, monitor remaining active plan duration, view WooCommerce orders, and manage entitlements.', 'indianagri-quiz-engine' ); ?>
			</p>
		<div class="iaq-header-actions">
			<form method="post" action="<?php echo esc_url( admin_url( 'admin.php?page=iaq-user-subscriptions' ) ); ?>" style="margin:0;">
				<?php wp_nonce_field( 'iaq_sync_expired_subs_nonce' ); ?>
				<button type="submit" name="iaq_sync_expired_subs" class="iaq-btn iaq-btn-outline">
					<span class="dashicons dashicons-update"></span> <?php esc_html_e( 'Sync Expired Status', 'indianagri-quiz-engine' ); ?>
				</button>
			</form>
		</div>
	</div>

	<!-- Purchase & Validity Overview Cards -->
	<div style="display:grid;grid-template-columns:repeat(auto-fit, minmax(210px, 1fr));gap:16px;margin-top:20px;">
		<div class="iaq-card" style="padding:18px;border-left:4px solid #117E3A;">
			<div style="font-size:11px;font-weight:700;color:#64748b;text-transform:uppercase;letter-spacing:0.5px;">
				<?php esc_html_e( 'Active Purchased Students', 'indianagri-quiz-engine' ); ?>
			</div>
			<div style="font-size:28px;font-weight:800;color:#0f172a;margin-top:4px;">
				<?php echo esc_html( number_format_i18n( $analytics['active_students'] ) ); ?>
			</div>
			<div style="font-size:12px;color:#117E3A;margin-top:2px;font-weight:600;">
				<?php printf( esc_html__( '%d active plan records', 'indianagri-quiz-engine' ), (int) $analytics['active_records'] ); ?>
			</div>
		</div>

		<div class="iaq-card" style="padding:18px;border-left:4px solid #0284c7;">
			<div style="font-size:11px;font-weight:700;color:#64748b;text-transform:uppercase;letter-spacing:0.5px;">
				<?php esc_html_e( 'Total Plan Purchases', 'indianagri-quiz-engine' ); ?>
			</div>
			<div style="font-size:28px;font-weight:800;color:#0f172a;margin-top:4px;">
				<?php echo esc_html( number_format_i18n( $analytics['total_purchases'] ) ); ?>
			</div>
			<div style="font-size:12px;color:#0284c7;margin-top:2px;font-weight:600;">
				<?php printf( esc_html__( '%d via WooCommerce checkout', 'indianagri-quiz-engine' ), (int) $analytics['paid_wc_purchases'] ); ?>
			</div>
		</div>

		<a href="<?php echo esc_url( admin_url( 'admin.php?page=iaq-user-subscriptions&status=expiring_soon' ) ); ?>" class="iaq-card" style="padding:18px;border-left:4px solid #d97706;text-decoration:none;display:block;">
			<div style="font-size:11px;font-weight:700;color:#64748b;text-transform:uppercase;letter-spacing:0.5px;">
				<?php esc_html_e( 'Expiring Within 7 Days', 'indianagri-quiz-engine' ); ?>
			</div>
			<div style="font-size:28px;font-weight:800;color:#b45309;margin-top:4px;">
				<?php echo esc_html( number_format_i18n( $analytics['expiring_soon_count'] ) ); ?>
			</div>
			<div style="font-size:12px;color:#b45309;margin-top:2px;font-weight:600;">
				<?php esc_html_e( 'Click to filter expiring plans →', 'indianagri-quiz-engine' ); ?>
			</div>
		</a>

		<div class="iaq-card" style="padding:18px;border-left:4px solid #7c3aed;">
			<div style="font-size:11px;font-weight:700;color:#64748b;text-transform:uppercase;letter-spacing:0.5px;">
				<?php esc_html_e( 'Subscription Revenue', 'indianagri-quiz-engine' ); ?>
			</div>
			<div style="font-size:28px;font-weight:800;color:#0f172a;margin-top:4px;">
				&#8377;<?php echo esc_html( number_format_i18n( $analytics['total_revenue'], 2 ) ); ?>
			</div>
			<div style="font-size:12px;color:#7c3aed;margin-top:2px;font-weight:600;">
				<?php esc_html_e( 'All non-cancelled enrollments', 'indianagri-quiz-engine' ); ?>
			</div>
		<div class="iaq-header-actions">
			<form method="post" action="<?php echo esc_url( admin_url( 'admin.php?page=iaq-user-subscriptions' ) ); ?>" style="margin:0;">
				<?php wp_nonce_field( 'iaq_sync_expired_subs_nonce' ); ?>
				<button type="submit" name="iaq_sync_expired_subs" class="iaq-btn iaq-btn-outline">
					<span class="dashicons dashicons-update"></span> <?php esc_html_e( 'Sync Expired Status', 'indianagri-quiz-engine' ); ?>
				</button>
			</form>
		</div>
	</div>

	<!-- Plan-Wise Buyer Breakdown -->
	<?php if ( ! empty( $analytics['by_plan'] ) ) : ?>
		<div class="iaq-card" style="margin-top:16px;padding:14px 18px;">
			<div style="display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:10px;margin-bottom:10px;">
				<strong style="font-size:13px;color:#0f172a;">
					<span class="dashicons dashicons-chart-bar" style="color:#117E3A;vertical-align:middle;margin-right:4px;"></span>
					<?php esc_html_e( 'Purchased Students by Plan (Click a plan to filter):', 'indianagri-quiz-engine' ); ?>
				</strong>
				<?php if ( $plan_filter > 0 ) : ?>
					<a href="<?php echo esc_url( remove_query_arg( 'plan_id' ) ); ?>" style="font-size:12px;color:#dc2626;font-weight:600;text-decoration:none;">
						&times; <?php esc_html_e( 'Clear Plan Filter', 'indianagri-quiz-engine' ); ?>
					</a>
				<?php endif; ?>
			</div>
			<div style="display:flex;flex-wrap:wrap;gap:10px;">
				<?php foreach ( $analytics['by_plan'] as $pb ) :
					$is_sel    = ( $plan_filter === (int) $pb['plan_id'] );
					$plan_link = add_query_arg( array( 'page' => 'iaq-user-subscriptions', 'plan_id' => (int) $pb['plan_id'] ), admin_url( 'admin.php' ) );
					?>
					<a href="<?php echo esc_url( $plan_link ); ?>" style="display:inline-flex;align-items:center;gap:8px;padding:8px 12px;border-radius:8px;border:1px solid <?php echo $is_sel ? '#117E3A' : '#e2e8f0'; ?>;background:<?php echo $is_sel ? '#f0fdf4' : '#f8fafc'; ?>;text-decoration:none;color:#0f172a;font-size:12.5px;">
						<span style="font-weight:700;"><?php echo esc_html( $pb['plan_name'] ); ?></span>
						<span style="background:#dcfce7;color:#15803d;padding:2px 8px;border-radius:999px;font-weight:700;font-size:11px;">
							<?php printf( esc_html( _n( '%d Active', '%d Active', (int) $pb['active_students'], 'indianagri-quiz-engine' ) ), (int) $pb['active_students'] ); ?>
						</span>
						<span style="color:#64748b;font-size:11px;">
							(<?php printf( esc_html( _n( '%d total', '%d total', (int) $pb['total_purchases'], 'indianagri-quiz-engine' ) ), (int) $pb['total_purchases'] ); ?>)
						</span>
					</a>
				<?php endforeach; ?>
			</div>
		</div>
	<?php endif; ?>

	<div class="iaq-two-col-layout" style="display:grid;grid-template-columns:340px 1fr;gap:24px;margin-top:20px;">
		<!-- Manual Grant Column -->
		<div class="iaq-form-column">
			<div class="iaq-card">
				<div class="iaq-card-header">
					<h2><span class="dashicons dashicons-admin-users"></span> <?php esc_html_e( 'Manual Entitlement Grant', 'indianagri-quiz-engine' ); ?></h2>
					<span class="iaq-card-help"><?php esc_html_e( 'Authorize an account for complimentary or offline payments.', 'indianagri-quiz-engine' ); ?></span>
				</div>
				<div class="iaq-card-body">
					<form method="post" action="<?php echo esc_url( admin_url( 'admin.php?page=iaq-user-subscriptions' ) ); ?>">
						<?php wp_nonce_field( 'iaq_manual_grant_subscription_nonce' ); ?>

						<div class="iaq-form-group">
							<label for="grant-user-id"><?php esc_html_e( 'WordPress User ID', 'indianagri-quiz-engine' ); ?> <span class="iaq-required">*</span></label>
							<input type="number" name="user_id" id="grant-user-id" class="iaq-input iaq-full-width" placeholder="e.g. 1" required>
							<span class="iaq-card-help"><?php esc_html_e( 'Enter student user ID from WP Users list.', 'indianagri-quiz-engine' ); ?></span>
						</div>

						<div class="iaq-form-group">
							<label for="grant-plan-id"><?php esc_html_e( 'Subscription Plan', 'indianagri-quiz-engine' ); ?> <span class="iaq-required">*</span></label>
							<select name="plan_id" id="grant-plan-id" class="iaq-select iaq-full-width" required>
								<option value=""><?php esc_html_e( '-- Select Plan --', 'indianagri-quiz-engine' ); ?></option>
								<?php foreach ( $plans as $pl ) : ?>
									<option value="<?php echo esc_attr( $pl->id ); ?>">
										<?php echo esc_html( $pl->name ); ?> (&#8377;<?php echo esc_html( $pl->price ); ?> / <?php echo esc_html( $pl->duration_value . ' ' . $pl->duration_unit ); ?>)
									</option>
								<?php endforeach; ?>
							</select>
						</div>

						<div class="iaq-form-group">
							<label for="grant-order-ref"><?php esc_html_e( 'Order ID / Note', 'indianagri-quiz-engine' ); ?></label>
							<input type="text" name="order_ref" id="grant-order-ref" class="iaq-input iaq-full-width" value="MANUAL-ADMIN-GRANT" placeholder="e.g. 1234 or MANUAL-OFFLINE">
						</div>

						<div style="margin-top:20px;">
							<button type="submit" name="iaq_manual_grant_subscription" class="iaq-btn iaq-btn-primary iaq-full-width">
								<span class="dashicons dashicons-yes-alt"></span> <?php esc_html_e( 'Grant Entitlement', 'indianagri-quiz-engine' ); ?>
							</button>
						</div>
					</form>
				</div>
			</div>
		</div>

		<!-- Subscriptions Audit Table Column -->
		<div class="iaq-table-column">
			<div class="iaq-card">
				<div class="iaq-card-header" style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:12px;">
					<h2 style="margin:0;"><span class="dashicons dashicons-media-spreadsheet"></span> <?php printf( esc_html__( 'Student Subscriptions Records (%d)', 'indianagri-quiz-engine' ), $total_items ); ?></h2>
					<div class="iaq-filter-links" style="display:flex;gap:8px;font-size:12.5px;flex-wrap:wrap;align-items:center;">
						<a href="<?php echo esc_url( admin_url( 'admin.php?page=iaq-user-subscriptions' . ( $plan_filter ? '&plan_id=' . $plan_filter : '' ) ) ); ?>" style="<?php echo empty( $status_filter ) ? 'font-weight:700;color:#117E3A;' : 'color:#64748b;'; ?>"><?php esc_html_e( 'All', 'indianagri-quiz-engine' ); ?></a>
						<span>|</span>
						<a href="<?php echo esc_url( admin_url( 'admin.php?page=iaq-user-subscriptions&status=active' . ( $plan_filter ? '&plan_id=' . $plan_filter : '' ) ) ); ?>" style="<?php echo 'active' === $status_filter ? 'font-weight:700;color:#117E3A;' : 'color:#64748b;'; ?>"><?php esc_html_e( 'Active', 'indianagri-quiz-engine' ); ?></a>
						<span>|</span>
						<a href="<?php echo esc_url( admin_url( 'admin.php?page=iaq-user-subscriptions&status=expiring_soon' . ( $plan_filter ? '&plan_id=' . $plan_filter : '' ) ) ); ?>" style="<?php echo 'expiring_soon' === $status_filter ? 'font-weight:700;color:#d97706;' : 'color:#64748b;'; ?>"><?php esc_html_e( 'Expiring ≤7d', 'indianagri-quiz-engine' ); ?></a>
						<span>|</span>
						<a href="<?php echo esc_url( admin_url( 'admin.php?page=iaq-user-subscriptions&status=expired' . ( $plan_filter ? '&plan_id=' . $plan_filter : '' ) ) ); ?>" style="<?php echo 'expired' === $status_filter ? 'font-weight:700;color:#117E3A;' : 'color:#64748b;'; ?>"><?php esc_html_e( 'Expired', 'indianagri-quiz-engine' ); ?></a>
						<span>|</span>
						<a href="<?php echo esc_url( admin_url( 'admin.php?page=iaq-user-subscriptions&status=revoked' . ( $plan_filter ? '&plan_id=' . $plan_filter : '' ) ) ); ?>" style="<?php echo in_array( $status_filter, array( 'revoked', 'cancelled', 'refunded' ), true ) ? 'font-weight:700;color:#dc2626;' : 'color:#64748b;'; ?>"><?php esc_html_e( 'Cancelled / Refunded', 'indianagri-quiz-engine' ); ?></a>
					</div>
				</div>

				<!-- Search & Plan Filter Bar -->
				<div style="padding:12px 16px;background:#f8fafc;border-bottom:1px solid #e2e8f0;">
					<form method="get" action="<?php echo esc_url( admin_url( 'admin.php' ) ); ?>" style="display:flex;gap:10px;flex-wrap:wrap;align-items:center;">
						<input type="hidden" name="page" value="iaq-user-subscriptions">
						<?php if ( ! empty( $status_filter ) ) : ?>
							<input type="hidden" name="status" value="<?php echo esc_attr( $status_filter ); ?>">
						<?php endif; ?>
						<input type="text" name="s" value="<?php echo esc_attr( $search_term ); ?>" placeholder="<?php esc_attr_e( 'Search student name, email, user ID, order #...', 'indianagri-quiz-engine' ); ?>" class="iaq-input" style="flex:1;min-width:200px;">
						<select name="plan_id" class="iaq-select" style="max-width:230px;" onchange="this.form.submit()">
							<option value="0"><?php esc_html_e( 'All Plans', 'indianagri-quiz-engine' ); ?></option>
							<?php foreach ( $all_plans as $ap ) : ?>
								<option value="<?php echo esc_attr( $ap->id ); ?>" <?php selected( $plan_filter, (int) $ap->id ); ?>>
									<?php echo esc_html( $ap->name ); ?>
								</option>
							<?php endforeach; ?>
						</select>
						<button type="submit" class="iaq-btn iaq-btn-primary"><?php esc_html_e( 'Filter', 'indianagri-quiz-engine' ); ?></button>
						<?php if ( ! empty( $search_term ) || $plan_filter > 0 || ! empty( $status_filter ) ) : ?>
							<a href="<?php echo esc_url( admin_url( 'admin.php?page=iaq-user-subscriptions' ) ); ?>" class="iaq-btn iaq-btn-outline"><?php esc_html_e( 'Reset', 'indianagri-quiz-engine' ); ?></a>
						<?php endif; ?>
					</form>
				</div>

				<div class="iaq-card-body" style="padding:0;overflow-x:auto;">
					<table class="iaq-table">
						<thead>
							<tr>
								<th><?php esc_html_e( 'ID', 'indianagri-quiz-engine' ); ?></th>
								<th><?php esc_html_e( 'Student / User', 'indianagri-quiz-engine' ); ?></th>
								<th><?php esc_html_e( 'Plan Name', 'indianagri-quiz-engine' ); ?></th>
								<th><?php esc_html_e( 'Scope', 'indianagri-quiz-engine' ); ?></th>
								<th><?php esc_html_e( 'Order / Note', 'indianagri-quiz-engine' ); ?></th>
								<th><?php esc_html_e( 'Valid Period', 'indianagri-quiz-engine' ); ?></th>
								<th><?php esc_html_e( 'Time Remaining', 'indianagri-quiz-engine' ); ?></th>
								<th><?php esc_html_e( 'Status', 'indianagri-quiz-engine' ); ?></th>
								<th style="text-align:right;"><?php esc_html_e( 'Actions', 'indianagri-quiz-engine' ); ?></th>
							</tr>
						</thead>
						<tbody>
							<?php if ( empty( $subscriptions ) ) : ?>
								<tr>
									<td colspan="9" class="iaq-no-records" style="text-align:center;padding:30px;">
										<?php esc_html_e( 'No subscription records found.', 'indianagri-quiz-engine' ); ?>
									</td>
								</tr>
							<?php else : ?>
								<?php foreach ( $subscriptions as $sub ) : ?>
									<?php
									$user_obj   = isset( $user_cache[ (int) $sub->user_id ] ) ? $user_cache[ (int) $sub->user_id ] : get_userdata( $sub->user_id );
									$user_label = $user_obj ? $user_obj->display_name . ' (' . $user_obj->user_email . ')' : 'User #' . $sub->user_id;

									$plan_title = ! empty( $sub->plan_name_snapshot ) ? $sub->plan_name_snapshot : ( ! empty( $sub->plan_name ) ? $sub->plan_name : sprintf( __( 'Plan #%d', 'indianagri-quiz-engine' ), (int) $sub->plan_id ) );
									$price_val  = isset( $sub->price_snapshot ) ? $sub->price_snapshot : ( isset( $sub->amount_paid ) ? $sub->amount_paid : '0.00' );
									$curr_val   = ! empty( $sub->currency_snapshot ) ? $sub->currency_snapshot : ( ! empty( $sub->currency ) ? $sub->currency : 'INR' );
									$scope_val  = ! empty( $sub->access_type_snapshot ) ? $sub->access_type_snapshot : ( ! empty( $sub->access_scope ) ? $sub->access_scope : 'all_access' );
									$exam_raw   = ! empty( $sub->included_exam_ids_snapshot ) ? $sub->included_exam_ids_snapshot : ( ! empty( $sub->included_categories ) ? $sub->included_categories : '' );

									$exam_labels = array();
									if ( ! empty( $exam_raw ) ) {
										foreach ( array_filter( array_map( 'trim', explode( ',', $exam_raw ) ) ) as $eid ) {
											if ( is_numeric( $eid ) && isset( $exam_name_map[ (int) $eid ] ) ) {
												$exam_labels[] = $exam_name_map[ (int) $eid ];
											} else {
												$exam_labels[] = $eid;
											}
										}
									}

									$rem_info  = IAQ_Access_Control::format_remaining_time( $sub->expiry_date );
									$is_active = ( 'active' === $sub->status && ! $rem_info['is_expired'] );
									$wc_oid    = ! empty( $sub->wc_order_id ) ? absint( $sub->wc_order_id ) : ( ! empty( $sub->order_id ) ? absint( $sub->order_id ) : 0 );
									$order_txt = $wc_oid > 0 ? '#' . $wc_oid : ( ! empty( $sub->notes ) ? $sub->notes : ( ! empty( $sub->gateway_ref ) ? $sub->gateway_ref : __( 'Manual', 'indianagri-quiz-engine' ) ) );

									$revoke_url = wp_nonce_url(
										admin_url( 'admin.php?page=iaq-user-subscriptions&action=revoke&id=' . $sub->id ),
										'iaq_revoke_sub_' . $sub->id
									);
									?>
									<tr>
										<td>
											<span class="iaq-id-pill">#<?php echo esc_html( $sub->id ); ?></span>
										</td>
										<td>
											<strong><?php echo esc_html( $user_label ); ?></strong>
											<div style="font-size:11px;color:#64748b;">UID: <?php echo esc_html( $sub->user_id ); ?></div>
											<?php
											$is_admin_user  = ( $user_obj && ( user_can( $user_obj, 'manage_options' ) || user_can( $user_obj, 'manage_iaq_quizzes' ) || user_can( $user_obj, 'administrator' ) ) );
											$row_uid_active = $is_admin_user || ! empty( $active_uids_map[ (int) $sub->user_id ] );
											if ( ! $row_uid_active ) :
											?>
												<span class="iaq-badge" style="background:#fef2f2;color:#b91c1c;font-size:10px;padding:1px 6px;margin-top:3px;display:inline-block;border:1px solid #fecdd3;border-radius:999px;font-weight:600;"><?php esc_html_e( 'Access Deactivated', 'indianagri-quiz-engine' ); ?></span>
											<?php else : ?>
												<span class="iaq-badge" style="background:#f0fdf4;color:#166534;font-size:10px;padding:1px 6px;margin-top:3px;display:inline-block;border:1px solid #bbf7d0;border-radius:999px;font-weight:600;"><?php esc_html_e( 'Access Active', 'indianagri-quiz-engine' ); ?></span>
											<?php endif; ?>
										</td>
										<td>
											<?php
											$sub_max_dev = isset( $sub->max_devices_snapshot ) ? max( 1, (int) $sub->max_devices_snapshot ) : ( isset( $sub->plan_max_devices ) ? max( 1, (int) $sub->plan_max_devices ) : 1 );
											$sub_dev_bg  = ( $sub_max_dev >= 2 ) ? '#ECFDF5' : '#F3F4F6';
											$sub_dev_fg  = ( $sub_max_dev >= 2 ) ? '#08783F' : '#374151';
											?>
											<strong><?php echo esc_html( $plan_title ); ?></strong>
											<div style="display:flex;align-items:center;gap:6px;flex-wrap:wrap;margin-top:2px;">
												<span style="font-size:11px;color:#117E3A;font-weight:600;">&#8377;<?php echo esc_html( $price_val ); ?> <?php echo esc_html( $curr_val ); ?></span>
												<span style="display:inline-block;padding:1px 7px;border-radius:10px;font-size:10px;font-weight:700;background:<?php echo esc_attr( $sub_dev_bg ); ?>;color:<?php echo esc_attr( $sub_dev_fg ); ?>;">
													<?php
													/* translators: %d: simultaneous device count */
													echo esc_html( sprintf( _n( '%d Device', '%d Devices', $sub_max_dev, 'indianagri-quiz-engine' ), $sub_max_dev ) );
													?>
												</span>
											</div>
										</td>
										<td>
											<?php if ( 'all_access' === $scope_val ) : ?>
												<span class="iaq-badge" style="background:#e8f5e9;color:#117E3A;font-weight:700;"><?php esc_html_e( 'All Access', 'indianagri-quiz-engine' ); ?></span>
											<?php else : ?>
												<span class="iaq-badge" style="background:#e0f2fe;color:#0369a1;font-weight:600;">
													<?php echo ! empty( $exam_labels ) ? esc_html( implode( ', ', $exam_labels ) ) : esc_html__( 'Exam Specific', 'indianagri-quiz-engine' ); ?>
												</span>
											<?php endif; ?>
										</td>
										<td>
											<?php if ( $wc_oid > 0 ) : ?>
												<a href="<?php echo esc_url( admin_url( 'post.php?post=' . $wc_oid . '&action=edit' ) ); ?>" style="font-family:monospace;background:#f8fafc;padding:2px 6px;border-radius:4px;font-size:11px;border:1px solid #e2e8f0;text-decoration:none;color:#0284c7;font-weight:700;">
													WC <?php echo esc_html( $order_txt ); ?>
												</a>
											<?php else : ?>
												<code style="background:#f8fafc;padding:2px 6px;border-radius:4px;font-size:11px;"><?php echo esc_html( $order_txt ); ?></code>
											<?php endif; ?>
										</td>
										<td>
											<div style="font-size:12px;">
												<?php
												$start_ts = ! empty( $sub->start_date ) ? strtotime( (string) $sub->start_date ) : false;
												$exp_ts   = ! empty( $sub->expiry_date ) ? strtotime( (string) $sub->expiry_date ) : false;
												?>
												<span><?php echo esc_html( $start_ts ? date( 'M j, Y', $start_ts ) : '—' ); ?></span>
												&rarr;
												<strong><?php echo esc_html( $exp_ts ? date( 'M j, Y', $exp_ts ) : '—' ); ?></strong>
											</div>
										</td>
										<td>
											<?php if ( $is_active && $rem_info['is_expiring_soon'] ) : ?>
												<span style="display:inline-block;background:#fef3c7;color:#b45309;border:1px solid #fde68a;padding:3px 9px;border-radius:999px;font-size:11.5px;font-weight:700;white-space:nowrap;">
													<?php echo esc_html( $rem_info['label'] ); ?>
												</span>
											<?php elseif ( $is_active ) : ?>
												<span style="display:inline-block;background:#dcfce7;color:#15803d;border:1px solid #bbf7d0;padding:3px 9px;border-radius:999px;font-size:11.5px;font-weight:700;white-space:nowrap;">
													<?php echo esc_html( $rem_info['label'] ); ?>
												</span>
											<?php elseif ( in_array( $sub->status, array( 'cancelled', 'refunded', 'revoked' ), true ) ) : ?>
												<span style="color:#94a3b8;font-size:11.5px;">&mdash;</span>
											<?php else : ?>
												<span style="display:inline-block;background:#fef2f2;color:#b91c1c;border:1px solid #fecaca;padding:3px 9px;border-radius:999px;font-size:11.5px;font-weight:600;white-space:nowrap;">
													<?php echo esc_html( $rem_info['label'] ); ?>
												</span>
											<?php endif; ?>
										</td>
										<td>
											<?php if ( $is_active ) : ?>
												<span class="iaq-badge iaq-status-published"><?php esc_html_e( 'Active', 'indianagri-quiz-engine' ); ?></span>
											<?php elseif ( 'cancelled' === $sub->status || 'revoked' === $sub->status ) : ?>
												<span class="iaq-badge" style="background:#fee2e2;color:#991b1b;"><?php esc_html_e( 'Cancelled', 'indianagri-quiz-engine' ); ?></span>
											<?php elseif ( 'refunded' === $sub->status ) : ?>
												<span class="iaq-badge" style="background:#fee2e2;color:#991b1b;"><?php esc_html_e( 'Refunded', 'indianagri-quiz-engine' ); ?></span>
											<?php else : ?>
												<span class="iaq-badge iaq-status-draft"><?php esc_html_e( 'Expired', 'indianagri-quiz-engine' ); ?></span>
											<?php endif; ?>
										</td>
										<td style="text-align:right;">
											<?php if ( 'active' === $sub->status ) : ?>
												<a href="<?php echo esc_url( $revoke_url ); ?>" class="iaq-action-btn iaq-btn-delete iaq-confirm-delete" title="<?php esc_attr_e( 'Revoke Subscription', 'indianagri-quiz-engine' ); ?>">
													<span class="dashicons dashicons-dismiss"></span> <?php esc_html_e( 'Revoke', 'indianagri-quiz-engine' ); ?>
												</a>
											<?php else : ?>
												<span style="color:#94a3b8;font-size:12px;">&mdash;</span>
											<?php endif; ?>
										</td>
									</tr>
								<?php endforeach; ?>
							<?php endif; ?>
						</tbody>
					</table>
					<?php if ( $total_pages > 1 ) : ?>
						<div style="display:flex;align-items:center;justify-content:space-between;padding:12px 16px;border-top:1px solid #e2e8f0;background:#f8fafc;flex-wrap:wrap;gap:10px;">
							<span style="font-size:12.5px;color:#64748b;">
								<?php printf( esc_html__( 'Page %1$d of %2$d (%3$d records)', 'indianagri-quiz-engine' ), $paged, $total_pages, $total_items ); ?>
							</span>
							<div style="display:flex;gap:8px;">
								<?php if ( $paged > 1 ) : ?>
									<a href="<?php echo esc_url( add_query_arg( 'paged', $paged - 1 ) ); ?>" class="iaq-btn iaq-btn-outline" style="padding:4px 12px;font-size:12px;">&larr; <?php esc_html_e( 'Previous', 'indianagri-quiz-engine' ); ?></a>
								<?php endif; ?>
								<?php if ( $paged < $total_pages ) : ?>
									<a href="<?php echo esc_url( add_query_arg( 'paged', $paged + 1 ) ); ?>" class="iaq-btn iaq-btn-outline" style="padding:4px 12px;font-size:12px;"><?php esc_html_e( 'Next', 'indianagri-quiz-engine' ); ?> &rarr;</a>
								<?php endif; ?>
							</div>
						</div>
					<?php endif; ?>
				</div>
			</div>
		<div class="iaq-header-actions">
			<form method="post" action="<?php echo esc_url( admin_url( 'admin.php?page=iaq-user-subscriptions' ) ); ?>" style="margin:0;">
				<?php wp_nonce_field( 'iaq_sync_expired_subs_nonce' ); ?>
				<button type="submit" name="iaq_sync_expired_subs" class="iaq-btn iaq-btn-outline">
					<span class="dashicons dashicons-update"></span> <?php esc_html_e( 'Sync Expired Status', 'indianagri-quiz-engine' ); ?>
				</button>
			</form>
		</div>
	</div>
</div>
