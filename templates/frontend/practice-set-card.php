<?php
/**
 * Frontend: Single Practice Set Card component.
 * Rendered within Book, Subject, and Exam-Subject practice set listings.
 * Styled matching the clean minimal #08783F accordion list row design.
 *
 * @package IndianAgri_Quiz_Engine
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( empty( $pq ) || ! is_object( $pq ) ) {
	return;
}

$user_id              = is_user_logged_in() ? get_current_user_id() : 0;
$can_solve            = isset( $pq->can_attempt ) ? (bool) $pq->can_attempt : ( class_exists( 'IAQ_Access_Control' ) ? IAQ_Access_Control::can_attempt_quiz( $user_id, $pq ) : true );
$attempt_status       = isset( $pq->attempt_status ) ? $pq->attempt_status : 'not_attempted';
$has_completed        = ! empty( $pq->has_completed ) || ( 'completed' === $attempt_status );
$completed_attempt_id = ! empty( $pq->completed_attempt_id ) ? (int) $pq->completed_attempt_id : ( 'completed' === $attempt_status && ! empty( $pq->latest_attempt_id ) ? (int) $pq->latest_attempt_id : 0 );
$set_num              = isset( $pq->practice_set_number ) ? (int) $pq->practice_set_number : 1;

$base_nav_url = class_exists( 'IAQ_Frontend' )
	? IAQ_Frontend::get_preserved_base_url()
	: remove_query_arg( array( 'iaq_quiz_id', 'iaq_action', 'attempt_id', 'iaq_take', 'iaq_mode' ), ( function_exists( 'get_permalink' ) && get_permalink() ? get_permalink() : '/' ) );

// Target URL for attempting / retaking / viewing test.
$attempt_url = add_query_arg( array( 'iaq_quiz_id' => (int) $pq->id, 'iaq_mode' => 'practice' ), $base_nav_url );
$retake_url  = add_query_arg(
	array(
		'iaq_quiz_id' => (int) $pq->id,
		'iaq_mode'    => 'practice',
		'iaq_action'  => 'retake',
	),
	$base_nav_url
);
$result_args = array(
	'iaq_quiz_id' => (int) $pq->id,
	'iaq_action'  => 'view_result',
);
if ( $completed_attempt_id > 0 ) {
	$result_args['attempt_id'] = $completed_attempt_id;
} elseif ( ! empty( $pq->latest_attempt_id ) ) {
	$result_args['attempt_id'] = (int) $pq->latest_attempt_id;
}
$result_url = add_query_arg( $result_args, $base_nav_url );

// Clean title and real metadata.
$display_title = ! empty( $pq->title ) ? $pq->title : sprintf( __( 'Practice Set %d', 'indianagri-quiz-engine' ), $set_num );
$action_url    = $has_completed ? $result_url : $attempt_url;
$question_cnt  = ! empty( $pq->total_questions ) ? (int) $pq->total_questions : 0;
$difficulty    = ! empty( $pq->difficulty ) ? sanitize_key( $pq->difficulty ) : '';
$filter_status = $has_completed ? 'completed' : ( 'in_progress' === $attempt_status ? 'in_progress' : 'not_attempted' );
$search_title  = function_exists( 'mb_strtolower' ) ? mb_strtolower( $display_title, 'UTF-8' ) : strtolower( $display_title );
?>

<div class="iaq-item-row iaq-ps-set-card"
	id="practice-set-card-<?php echo esc_attr( $pq->id ); ?>"
	data-set-title="<?php echo esc_attr( $search_title ); ?>"
	data-status="<?php echo esc_attr( $filter_status ); ?>">
	<div class="iaq-item-left">
		<div class="iaq-item-doc-icon" title="<?php esc_attr_e( 'Practice Set', 'indianagri-quiz-engine' ); ?>">
			<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.1" stroke-linecap="round" stroke-linejoin="round">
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
			<?php if ( $question_cnt > 0 || ! empty( $difficulty ) ) : ?>
				<div class="iaq-ps-set-meta-sub">
					<?php if ( $question_cnt > 0 ) : ?>
						<span class="iaq-ps-set-meta-chip">
							<svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><path d="M9.09 9a3 3 0 0 1 5.83 1c0 2-3 3-3 3"/><line x1="12" y1="17" x2="12.01" y2="17"/></svg>
							<?php printf( esc_html( _n( '%d Question', '%d Questions', $question_cnt, 'indianagri-quiz-engine' ) ), $question_cnt ); ?>
						</span>
					<?php endif; ?>
					<?php if ( ! empty( $difficulty ) ) : ?>
						<span class="iaq-ps-diff-chip is-<?php echo esc_attr( $difficulty ); ?>">
							<?php echo esc_html( ucfirst( $difficulty ) ); ?>
						</span>
					<?php endif; ?>
				</div>
			<?php endif; ?>
		</div>
	</div>

	<div class="iaq-item-center">
		<?php if ( $has_completed ) : ?>
			<span class="iaq-status-badge is-completed">
				<?php esc_html_e( 'Completed', 'indianagri-quiz-engine' ); ?>
			</span>
		<?php elseif ( 'in_progress' === $attempt_status ) : ?>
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
		<?php if ( ! $can_solve ) : ?>
			<a href="<?php echo esc_url( function_exists( 'get_permalink' ) ? get_permalink() : '/subscription-plans' ); ?>" class="iaq-item-btn is-unlock" title="<?php esc_attr_e( 'Premium Practice Set — Subscription Required', 'indianagri-quiz-engine' ); ?>">
				<svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect width="18" height="11" x="3" y="11" rx="2" ry="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/></svg>
				<span><?php esc_html_e( 'Unlock', 'indianagri-quiz-engine' ); ?></span>
			</a>
		<?php elseif ( 'completed' === $attempt_status ) : ?>
			<a href="<?php echo esc_url( $result_url ); ?>" class="iaq-item-btn is-view" title="<?php esc_attr_e( 'View Result & Explanations', 'indianagri-quiz-engine' ); ?>">
				<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/></svg>
				<span><?php esc_html_e( 'View Result', 'indianagri-quiz-engine' ); ?></span>
			</a>
			<a href="<?php echo esc_url( $retake_url ); ?>" class="iaq-item-btn is-retake" title="<?php esc_attr_e( 'Retake this Practice Set', 'indianagri-quiz-engine' ); ?>">
				<svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M1 4v6h6"/><path d="M3.51 15a9 9 0 1 0 2.13-9.36L1 10"/></svg>
				<span><?php esc_html_e( 'Retake', 'indianagri-quiz-engine' ); ?></span>
			</a>
		<?php elseif ( 'in_progress' === $attempt_status && $has_completed ) : ?>
			<a href="<?php echo esc_url( $result_url ); ?>" class="iaq-item-btn is-view" title="<?php esc_attr_e( 'View Previous Completed Result', 'indianagri-quiz-engine' ); ?>">
				<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/></svg>
				<span><?php esc_html_e( 'View Result', 'indianagri-quiz-engine' ); ?></span>
			</a>
			<a href="<?php echo esc_url( $attempt_url ); ?>" class="iaq-item-btn is-continue">
				<svg width="11" height="11" viewBox="0 0 24 24" fill="currentColor" stroke="currentColor" stroke-width="1"><polygon points="5 3 19 12 5 21 5 3"/></svg>
				<span><?php esc_html_e( 'Continue', 'indianagri-quiz-engine' ); ?></span>
			</a>
		<?php elseif ( 'in_progress' === $attempt_status ) : ?>
			<a href="<?php echo esc_url( $attempt_url ); ?>" class="iaq-item-btn is-continue iaq-item-btn-resume">
				<svg width="11" height="11" viewBox="0 0 24 24" fill="currentColor" stroke="currentColor" stroke-width="1"><polygon points="5 3 19 12 5 21 5 3"/></svg>
				<span><?php esc_html_e( 'Resume', 'indianagri-quiz-engine' ); ?></span>
			</a>
		<?php else : ?>
			<a href="<?php echo esc_url( $attempt_url ); ?>" class="iaq-item-btn is-start iaq-item-btn-start-solid">
				<span><?php esc_html_e( 'Start', 'indianagri-quiz-engine' ); ?></span>
				<svg width="11" height="11" viewBox="0 0 24 24" fill="currentColor" stroke="none"><polygon points="6 3 20 12 6 21 6 3"/></svg>
			</a>
		<?php endif; ?>
	</div>
</div>
