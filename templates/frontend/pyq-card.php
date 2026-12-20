<?php
/**
 * Frontend: Individual Previous Year Question Paper (PYQ) Card Component.
 * Styled matching the clean accordion list row design.
 *
 * @package IndianAgri_Quiz_Engine
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( empty( $paper ) ) {
	return;
}

$pyq_year       = ! empty( $paper->pyq_year ) ? (int) $paper->pyq_year : (int) date( 'Y' );
$pyq_session    = ! empty( $paper->pyq_session ) ? trim( $paper->pyq_session ) : '';
$is_paid        = ( 'paid' === $paper->access_type );
$is_accessible        = isset( $paper->can_solve ) ? (bool) $paper->can_solve : ( ! $is_paid );
$attempt_st           = isset( $paper->attempt_status ) ? $paper->attempt_status : 'not_attempted';
$has_completed        = ! empty( $paper->has_completed ) || ( 'completed' === $attempt_st );
$completed_attempt_id = ! empty( $paper->completed_attempt_id ) ? (int) $paper->completed_attempt_id : ( 'completed' === $attempt_st && ! empty( $paper->latest_attempt_id ) ? (int) $paper->latest_attempt_id : 0 );
$score_pct            = isset( $paper->latest_percentage ) ? (float) $paper->latest_percentage : null;
$score_val            = isset( $paper->latest_score ) ? (float) $paper->latest_score : null;

$base_nav_url = class_exists( 'IAQ_Frontend' )
	? IAQ_Frontend::get_preserved_base_url()
	: remove_query_arg( array( 'iaq_quiz_id', 'iaq_action', 'attempt_id', 'iaq_take', 'iaq_mode' ), ( function_exists( 'get_permalink' ) && get_permalink() ? get_permalink() : '/' ) );

// Target attempt link
$attempt_url = add_query_arg( array( 'iaq_quiz_id' => $paper->id ), $base_nav_url );
if ( isset( $_GET['page'] ) && strpos( sanitize_key( $_GET['page'] ), 'iaq-preview' ) !== false ) {
	$attempt_url = add_query_arg(
		array(
			'page'        => sanitize_key( $_GET['page'] ),
			'iaq_quiz_id' => $paper->id,
		),
		'/'
	);
}

$retake_url = add_query_arg(
	array(
		'iaq_quiz_id' => $paper->id,
		'iaq_action'  => 'retake',
	),
	$attempt_url
);

$result_args = array(
	'iaq_quiz_id' => $paper->id,
	'iaq_action'  => 'view_result',
);
if ( $completed_attempt_id > 0 ) {
	$result_args['attempt_id'] = $completed_attempt_id;
} elseif ( ! empty( $paper->latest_attempt_id ) ) {
	$result_args['attempt_id'] = (int) $paper->latest_attempt_id;
}
$result_url = add_query_arg( $result_args, $attempt_url );

$sub_plans_url = add_query_arg(
	array( 'page' => 'iaq-preview-subscription-plans' ),
	function_exists( 'get_permalink' ) ? get_permalink() : '/'
);

$display_title = ! empty( $paper->title ) ? $paper->title : sprintf( __( '%d Official Question Paper', 'indianagri-quiz-engine' ), $pyq_year );
if ( ! empty( $pyq_session ) && false === stripos( $display_title, $pyq_session ) ) {
	$display_title .= ' (' . $pyq_session . ')';
}
$action_url = $has_completed ? $result_url : $attempt_url;
?>

<div class="iaq-item-row iaq-pyq-card <?php echo $is_paid ? 'is-paid' : 'is-free'; ?> <?php echo ! $is_accessible ? 'is-locked' : ''; ?>" id="pyq-paper-card-<?php echo esc_attr( $paper->id ); ?>">
	<div class="iaq-item-left">
		<div class="iaq-item-doc-icon" title="<?php esc_attr_e( 'Official Question Paper', 'indianagri-quiz-engine' ); ?>">
			<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="#ffffff" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
				<path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/>
				<polyline points="14 2 14 8 20 8"/>
				<line x1="16" y1="13" x2="8" y2="13"/>
				<line x1="16" y1="17" x2="8" y2="17"/>
			</svg>
		</div>
		<div class="iaq-item-title-wrap">
			<h4 class="iaq-item-title">
				<a href="<?php echo esc_url( $action_url ); ?>" aria-label="<?php echo esc_attr( $display_title ); ?>">
					<?php echo esc_html( $display_title ); ?>
				</a>
			</h4>
		</div>
	</div>

	<div class="iaq-item-center">
		<?php if ( $has_completed ) : ?>
			<span class="iaq-status-badge is-completed">
				<?php esc_html_e( 'Completed', 'indianagri-quiz-engine' ); ?>
			</span>
		<?php elseif ( 'in_progress' === $attempt_st ) : ?>
			<span class="iaq-status-badge is-in-progress">
				<?php esc_html_e( 'In Progress', 'indianagri-quiz-engine' ); ?>
			</span>
		<?php else : ?>
			<span class="iaq-status-badge is-not-started">
				<?php esc_html_e( 'Not Started', 'indianagri-quiz-engine' ); ?>
			</span>
		<?php endif; ?>
	</div>

	<div class="iaq-item-right">
		<?php if ( ! $is_accessible ) : ?>
			<a href="<?php echo esc_url( $sub_plans_url ); ?>" class="iaq-item-btn is-unlock" title="<?php esc_attr_e( 'Premium Paper — Subscription Required', 'indianagri-quiz-engine' ); ?>">
				<svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect width="18" height="11" x="3" y="11" rx="2" ry="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/></svg>
				<span><?php esc_html_e( 'Unlock', 'indianagri-quiz-engine' ); ?></span>
			</a>
		<?php elseif ( 'completed' === $attempt_st ) : ?>
			<a href="<?php echo esc_url( $result_url ); ?>" class="iaq-item-btn is-view" title="<?php esc_attr_e( 'View Result & Explanations', 'indianagri-quiz-engine' ); ?>">
				<svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="#16a34a" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/></svg>
				<span><?php esc_html_e( 'View Result', 'indianagri-quiz-engine' ); ?></span>
			</a>
			<a href="<?php echo esc_url( $retake_url ); ?>" class="iaq-item-btn is-retake" title="<?php esc_attr_e( 'Retake this Paper', 'indianagri-quiz-engine' ); ?>">
				<svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M1 4v6h6"/><path d="M3.51 15a9 9 0 1 0 2.13-9.36L1 10"/></svg>
				<span><?php esc_html_e( 'Retake', 'indianagri-quiz-engine' ); ?></span>
			</a>
		<?php elseif ( 'in_progress' === $attempt_st && $has_completed ) : ?>
			<a href="<?php echo esc_url( $result_url ); ?>" class="iaq-item-btn is-view" title="<?php esc_attr_e( 'View Previous Completed Result', 'indianagri-quiz-engine' ); ?>">
				<svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="#16a34a" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/></svg>
				<span><?php esc_html_e( 'View Result', 'indianagri-quiz-engine' ); ?></span>
			</a>
			<a href="<?php echo esc_url( $attempt_url ); ?>" class="iaq-item-btn is-continue">
				<svg width="11" height="11" viewBox="0 0 24 24" fill="#ffffff" stroke="#ffffff" stroke-width="1"><polygon points="5 3 19 12 5 21 5 3"/></svg>
				<span><?php esc_html_e( 'Continue', 'indianagri-quiz-engine' ); ?></span>
			</a>
		<?php elseif ( 'in_progress' === $attempt_st ) : ?>
			<a href="<?php echo esc_url( $attempt_url ); ?>" class="iaq-item-btn is-continue">
				<svg width="11" height="11" viewBox="0 0 24 24" fill="#ffffff" stroke="#ffffff" stroke-width="1"><polygon points="5 3 19 12 5 21 5 3"/></svg>
				<span><?php esc_html_e( 'Continue', 'indianagri-quiz-engine' ); ?></span>
			</a>
		<?php else : ?>
			<a href="<?php echo esc_url( $attempt_url ); ?>" class="iaq-item-btn is-start">
				<svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="#16a34a" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><polygon points="5 3 19 12 5 21 5 3"/></svg>
				<span><?php esc_html_e( 'Start', 'indianagri-quiz-engine' ); ?></span>
			</a>
		<?php endif; ?>
	</div>
</div>
