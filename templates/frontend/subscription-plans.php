<?php
/**
 * Frontend: Subscription Plans Catalog & Monetization Pricing Table.
 * Rendered via shortcode [iaq_subscription_plans].
 *
 * @package IndianAgri_Quiz_Engine
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$plans           = IAQ_Access_Control::get_plans( array( 'status' => 'active' ) );
$user_id         = get_current_user_id();
$active_subs     = $user_id ? IAQ_Access_Control::get_user_subscriptions( $user_id, 'active' ) : array();
$active_plan_ids = ! empty( $active_subs ) ? array_map( 'intval', wp_list_pluck( $active_subs, 'plan_id' ) ) : array();

$has_1d_plans = false;
$has_2d_plans = false;
if ( ! empty( $plans ) ) {
	foreach ( $plans as $p_item ) {
		$p_dev = isset( $p_item->max_devices ) ? max( 1, (int) $p_item->max_devices ) : 1;
		if ( $p_dev >= 2 ) {
			$has_2d_plans = true;
		} else {
			$has_1d_plans = true;
		}
	}
}
$has_both_tiers   = ( $has_1d_plans && $has_2d_plans );
$default_dev_tier = $has_1d_plans ? 1 : 2;
$default_dev_name = ( 2 === $default_dev_tier ) ? __( 'Two Devices', 'indianagri-quiz-engine' ) : __( 'Single Device', 'indianagri-quiz-engine' );
?>

<div class="iaq-pricing-wrapper iaq-select-first-pricing" data-default-device-tier="<?php echo esc_attr( $default_dev_tier ); ?>">
	<div class="iaq-pricing-surface">
		<div class="iaq-pricing-header">
			<h2>
				<?php esc_html_e( 'Choose Your Access Plan', 'indianagri-quiz-engine' ); ?>
			</h2>
			<p>
				<?php esc_html_e( 'Select your preferred device access.', 'indianagri-quiz-engine' ); ?>
			</p>
		</div>

		<?php if ( empty( $plans ) ) : ?>
			<div class="iaq-notice-box iaq-notice-info" style="text-align: center; padding: 24px;">
				<p><?php esc_html_e( 'No subscription plans are currently active. Please check back soon.', 'indianagri-quiz-engine' ); ?></p>
			</div>
		<?php else : ?>
			<?php if ( $has_both_tiers ) : ?>
				<div class="iaq-device-tier-wrap">
					<div class="iaq-device-tier-switcher" role="tablist" aria-label="<?php esc_attr_e( 'Device Access Selector', 'indianagri-quiz-engine' ); ?>">
						<button type="button" role="tab" aria-selected="true" class="iaq-device-tier-btn is-active" data-device-tier="1" data-device-label="<?php esc_attr_e( 'Single Device', 'indianagri-quiz-engine' ); ?>">
							<span><?php esc_html_e( 'Single Device', 'indianagri-quiz-engine' ); ?></span>
						</button>
						<button type="button" role="tab" aria-selected="false" class="iaq-device-tier-btn" data-device-tier="2" data-device-label="<?php esc_attr_e( 'Two Devices', 'indianagri-quiz-engine' ); ?>">
							<span><?php esc_html_e( 'Two Devices', 'indianagri-quiz-engine' ); ?></span>
							<span class="iaq-dt-popular-badge"><?php esc_html_e( 'Most Popular', 'indianagri-quiz-engine' ); ?></span>
						</button>
					</div>
					<p class="iaq-device-tier-note" data-note-1="<?php esc_attr_e( 'Use your subscription on any one registered device.', 'indianagri-quiz-engine' ); ?>" data-note-2="<?php esc_attr_e( 'Use your subscription on two registered devices.', 'indianagri-quiz-engine' ); ?>">
						<?php esc_html_e( 'Use your subscription on any one registered device.', 'indianagri-quiz-engine' ); ?>
					</p>
				</div>
			<?php endif; ?>

			<div class="iaq-plans-section-label">
				<?php esc_html_e( 'Select subscription duration', 'indianagri-quiz-engine' ); ?>
			</div>

			<div class="iaq-plans-grid" role="radiogroup" aria-label="<?php esc_attr_e( 'Subscription duration plans', 'indianagri-quiz-engine' ); ?>">
				<?php
				foreach ( $plans as $plan ) :
					$is_featured    = ( 1 === (int) $plan->is_featured );
					$is_owned       = in_array( (int) $plan->id, $active_plan_ids, true );
					$p_max_devices  = isset( $plan->max_devices ) ? max( 1, (int) $plan->max_devices ) : 1;
					$p_tier_key     = ( $p_max_devices >= 2 ) ? 2 : 1;
					$is_tier_hidden = ( $has_both_tiers && $p_tier_key !== $default_dev_tier );
					$display_name   = trim( str_replace( '(2 Devices)', '', (string) $plan->name ) );
					$d_val          = (int) $plan->duration_value;
					$d_unit         = ucfirst( $plan->duration_unit );
					if ( 1 === $d_val && 's' === strtolower( substr( $d_unit, -1 ) ) ) {
						$d_unit = substr( $d_unit, 0, -1 );
					}
					$duration_label = $d_val . ' ' . $d_unit;
					$price_int      = number_format( (float) $plan->price, 0 );

					// Preserve existing WooCommerce / Razorpay checkout URL construction.
					$checkout_url = '#';
					if ( ! empty( $plan->wc_product_id ) && function_exists( 'wc_get_checkout_url' ) ) {
						$checkout_url = add_query_arg( 'add-to-cart', $plan->wc_product_id, wc_get_checkout_url() );
					} elseif ( ! empty( $plan->wc_product_id ) ) {
						$checkout_url = add_query_arg( 'add-to-cart', $plan->wc_product_id, home_url( '/' ) );
					} else {
						$checkout_url = apply_filters( 'iaq_subscription_checkout_url', '#', $plan );
					}

					$card_classes = 'iaq-plan-card iaq-selectable-plan-card'
						. ( $is_featured ? ' is-featured' : '' )
						. ( $is_owned ? ' is-owned' : '' )
						. ( $is_tier_hidden ? ' is-tier-hidden' : '' );
					?>
					<button
						type="button"
						role="radio"
						aria-checked="false"
						class="<?php echo esc_attr( $card_classes ); ?>"
						data-plan-id="<?php echo esc_attr( (int) $plan->id ); ?>"
						data-max-devices="<?php echo esc_attr( $p_tier_key ); ?>"
						data-device-label="<?php echo esc_attr( ( 2 === $p_tier_key ) ? __( 'Two Devices', 'indianagri-quiz-engine' ) : __( 'Single Device', 'indianagri-quiz-engine' ) ); ?>"
						data-plan-title="<?php echo esc_attr( $display_name ); ?>"
						data-duration-label="<?php echo esc_attr( $duration_label ); ?>"
						data-price-formatted="<?php echo esc_attr( '₹' . $price_int ); ?>"
						data-checkout-url="<?php echo esc_url( $checkout_url ); ?>"
						<?php echo $is_owned ? 'data-owned="1" disabled' : ''; ?>
						<?php echo $is_tier_hidden ? 'style="display: none;"' : ''; ?>
					>
						<?php if ( $is_featured || $is_owned ) : ?>
							<div class="iaq-plan-card-badges">
								<?php if ( $is_featured ) : ?>
									<span class="iaq-plan-popular-badge"><?php esc_html_e( 'Most Popular', 'indianagri-quiz-engine' ); ?></span>
								<?php endif; ?>
								<?php if ( $is_owned ) : ?>
									<span class="iaq-plan-owned-badge"><?php esc_html_e( 'Active Plan', 'indianagri-quiz-engine' ); ?></span>
								<?php endif; ?>
							</div>
						<?php endif; ?>

						<div class="iaq-plan-card-head">
							<span class="iaq-plan-card-title"><?php echo esc_html( $display_name ); ?></span>
							<span class="iaq-plan-select-check" aria-hidden="true">
								<svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"><polyline points="20 6 9 17 4 12"/></svg>
							</span>
						</div>

						<div class="iaq-plan-price">
							<span class="iaq-plan-price-amount">&#8377;<?php echo esc_html( $price_int ); ?></span>
							<span class="iaq-plan-price-period"><?php echo esc_html( $duration_label ); ?></span>
						</div>
					</button>
				<?php endforeach; ?>
			</div>

			<div class="iaq-plan-summary" aria-live="polite">
				<div class="iaq-plan-summary-row">
					<span class="iaq-sum-label"><?php esc_html_e( 'Selected plan', 'indianagri-quiz-engine' ); ?></span>
					<strong class="iaq-sum-value iaq-sum-device-val"><?php echo esc_html( $default_dev_name ); ?></strong>
				</div>
				<div class="iaq-plan-summary-row">
					<span class="iaq-sum-label"><?php esc_html_e( 'Subscription', 'indianagri-quiz-engine' ); ?></span>
					<strong class="iaq-sum-value iaq-sum-duration-val is-placeholder" data-placeholder="<?php esc_attr_e( 'Select a duration above', 'indianagri-quiz-engine' ); ?>">
						<?php esc_html_e( 'Select a duration above', 'indianagri-quiz-engine' ); ?>
					</strong>
				</div>
				<div class="iaq-plan-summary-row is-total">
					<span class="iaq-sum-label"><?php esc_html_e( 'Total Amount', 'indianagri-quiz-engine' ); ?></span>
					<strong class="iaq-sum-total iaq-sum-price-val is-placeholder" data-placeholder="&#8377;0">&#8377;0</strong>
				</div>
			</div>

			<div class="iaq-plan-checkout-wrap">
				<button type="button" class="iaq-subscribe-submit-btn" disabled aria-disabled="true">
					<?php esc_html_e( 'Subscribe Now', 'indianagri-quiz-engine' ); ?> &rarr;
				</button>
				<p class="iaq-subscribe-helper" data-default-msg="<?php esc_attr_e( 'Please select a subscription plan above to continue to secure payment.', 'indianagri-quiz-engine' ); ?>" data-missing-product-msg="<?php esc_attr_e( 'Checkout product is not linked yet for this plan. Please configure its WooCommerce Product ID in Admin → Subscription Plans.', 'indianagri-quiz-engine' ); ?>">
					<?php esc_html_e( 'Please select a subscription plan above to continue to secure payment.', 'indianagri-quiz-engine' ); ?>
				</p>
			</div>
		<?php endif; ?>
	</div>
</div>
