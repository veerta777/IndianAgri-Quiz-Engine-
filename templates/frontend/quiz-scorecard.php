<?php
/**
 * Frontend: Official Examination / Practice Set View Result & Solutions Page.
 * Displayed via ?iaq_action=view_result or [iaq_quiz_results id="123"].
 *
 * @package IndianAgri_Quiz_Engine
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( empty( $scorecard ) || ! is_array( $scorecard ) ) {
	return;
}

$total_q         = max( 0, (int) ( $scorecard['total_questions'] ?? 0 ) );
$correct_count   = max( 0, (int) ( $scorecard['correct_answers'] ?? 0 ) );
$incorrect_count = max( 0, (int) ( $scorecard['incorrect_answers'] ?? 0 ) );
$unattempted_cnt = isset( $scorecard['unattempted_questions'] ) ? max( 0, (int) $scorecard['unattempted_questions'] ) : max( 0, $total_q - ( $correct_count + $incorrect_count ) );
$attempted_count = $correct_count + $incorrect_count;

$score_pct          = isset( $scorecard['percentage'] ) ? round( (float) $scorecard['percentage'], 1 ) : 0.0;
$attempted_accuracy = isset( $scorecard['attempted_accuracy'] )
	? round( (float) $scorecard['attempted_accuracy'], 1 )
	: ( $attempted_count > 0 ? round( ( $correct_count / $attempted_count ) * 100, 1 ) : 0.0 );

$correct_ratio     = $total_q > 0 ? round( ( $correct_count / $total_q ) * 100, 1 ) : 0.0;
$incorrect_ratio   = $total_q > 0 ? round( ( $incorrect_count / $total_q ) * 100, 1 ) : 0.0;
$unattempted_ratio = $total_q > 0 ? round( ( $unattempted_cnt / $total_q ) * 100, 1 ) : 0.0;

$quiz_type          = ! empty( $scorecard['quiz_type'] ) ? $scorecard['quiz_type'] : 'practice';
$is_practice_type   = ( 'practice' === $quiz_type );
$header_badge_label = ! empty( $scorecard['subject_name'] ) ? $scorecard['subject_name'] : ( ! empty( $scorecard['exam_category'] ) ? $scorecard['exam_category'] : __( 'Examination', 'indianagri-quiz-engine' ) );
if ( ! empty( $scorecard['subject_name'] ) && ! empty( $scorecard['exam_category'] ) && 0 !== strcasecmp( $scorecard['subject_name'], $scorecard['exam_category'] ) ) {
	$header_badge_label = $scorecard['subject_name'] . ' • ' . $scorecard['exam_category'];
}

$mistakes_count     = $incorrect_count + $unattempted_cnt;
$quiz_id_for_retake = ! empty( $scorecard['quiz_id'] ) ? (int) $scorecard['quiz_id'] : ( isset( $_GET['iaq_quiz_id'] ) ? absint( $_GET['iaq_quiz_id'] ) : 0 );
$scorecard_base_url = class_exists( 'IAQ_Frontend' )
	? IAQ_Frontend::get_preserved_base_url( array( 'iaq_quiz_id', 'iaq_action', 'attempt_id', 'iaq_take' ) )
	: remove_query_arg( array( 'attempt_id', 'iaq_action', 'iaq_take' ), ( function_exists( 'get_permalink' ) && get_permalink() ? get_permalink() : '/' ) );
$list_back_url = class_exists( 'IAQ_Frontend' )
	? IAQ_Frontend::get_preserved_base_url()
	: remove_query_arg( array( 'iaq_quiz_id', 'iaq_action', 'attempt_id', 'iaq_take', 'iaq_mode' ), ( function_exists( 'get_permalink' ) && get_permalink() ? get_permalink() : '/' ) );

$retake_url = $quiz_id_for_retake > 0 ? add_query_arg(
	array(
		'iaq_quiz_id' => $quiz_id_for_retake,
		'iaq_action'  => 'retake',
	),
	$scorecard_base_url
) : '';
$retake_mistakes_url = ( $quiz_id_for_retake > 0 && $mistakes_count > 0 && ! empty( $scorecard['attempt_id'] ) ) ? add_query_arg(
	array(
		'iaq_quiz_id' => $quiz_id_for_retake,
		'iaq_action'  => 'retake_mistakes',
		'attempt_id'  => (int) $scorecard['attempt_id'],
	),
	$scorecard_base_url
) : '';

$has_solutions_view = ( ! empty( $questions ) && 'never' !== ( $scorecard['show_answers_mode'] ?? 'after_submission' ) );
$neg_deductions     = ! empty( $scorecard['negative_deductions'] ) ? (float) $scorecard['negative_deductions'] : 0.0;
?>

<div class="iaq-portal-wrapper iaq-standalone-scorecard iaq-view-result-page">
	<div class="iaq-results-card iaq-res-surface">

		<!-- 1. HEADER SECTION -->
		<div class="iaq-results-header iaq-res-hero-card">
			<span class="iaq-pill iaq-pill-category iaq-res-cat-pill"><?php echo esc_html( $header_badge_label ); ?></span>
			<h2 class="iaq-results-title"><?php echo esc_html( $scorecard['quiz_title'] ); ?></h2>

			<div class="iaq-res-verdict-wrap">
				<div class="iaq-verdict-badge <?php echo ! empty( $scorecard['passed'] ) ? 'iaq-verdict-passed' : 'iaq-verdict-failed'; ?>">
					<?php if ( ! empty( $scorecard['passed'] ) ) : ?>
						<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="10"/><polyline points="8.5 12.5 11 15 16 9.5"/></svg>
						<span><?php esc_html_e( 'PASSED', 'indianagri-quiz-engine' ); ?></span>
					<?php else : ?>
						<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/></svg>
						<span><?php esc_html_e( 'NEEDS IMPROVEMENT', 'indianagri-quiz-engine' ); ?></span>
					<?php endif; ?>
				</div>
			</div>

			<div class="iaq-res-meta-strip">
				<?php if ( ! empty( $scorecard['end_time'] ) ) : ?>
					<span><?php esc_html_e( 'Completed on', 'indianagri-quiz-engine' ); ?>: <strong><?php echo esc_html( $scorecard['end_time'] ); ?></strong></span>
				<?php endif; ?>
				<?php if ( ! empty( $scorecard['rank'] ) ) : ?>
					<span class="iaq-res-meta-chip">
						<?php printf( esc_html__( 'AIR #%1$s / %2$s', 'indianagri-quiz-engine' ), esc_html( $scorecard['rank'] ), esc_html( ! empty( $scorecard['cohort_count'] ) ? $scorecard['cohort_count'] : 1 ) ); ?>
					</span>
				<?php endif; ?>
				<?php if ( isset( $scorecard['percentile'] ) && null !== $scorecard['percentile'] ) : ?>
					<span class="iaq-res-meta-chip">
						<?php printf( esc_html__( '%sth Percentile', 'indianagri-quiz-engine' ), esc_html( $scorecard['percentile'] ) ); ?>
					</span>
				<?php endif; ?>
			</div>
		</div>

		<!-- 2. SCORE SUMMARY SECTION -->
		<div class="iaq-res-panel">
			<div class="iaq-res-panel-head">
				<h3 class="iaq-res-panel-title">
					<svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><line x1="18" x2="18" y1="20" y2="10"/><line x1="12" x2="12" y1="20" y2="4"/><line x1="6" x2="6" y1="20" y2="14"/></svg>
					<span><?php esc_html_e( 'Score Summary', 'indianagri-quiz-engine' ); ?></span>
				</h3>
			</div>

			<div class="iaq-score-matrix iaq-res-summary-grid">
				<div class="iaq-stat-tile is-score">
					<div class="iaq-stat-top">
						<span class="iaq-stat-icon is-green" aria-hidden="true">
							<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.1" stroke-linecap="round" stroke-linejoin="round"><path d="M6 9H4.5a2.5 2.5 0 0 1 0-5H6"/><path d="M18 9h1.5a2.5 2.5 0 0 0 0-5H18"/><path d="M4 22h16"/><path d="M10 14.66V17c0 .55-.45 1-1 1H7c-.55 0-1-.45-1-1v-2.34"/><path d="M18 14.66V17c0 .55-.45 1-1 1h-2c-.55 0-1-.45-1-1v-2.34"/><path d="M6 2v7a6 6 0 0 0 12 0V2Z"/></svg>
						</span>
						<span class="iaq-stat-label"><?php esc_html_e( 'Score Earned', 'indianagri-quiz-engine' ); ?></span>
					</div>
					<span class="iaq-stat-big"><?php echo esc_html( $scorecard['score'] ); ?> <small>/ <?php echo esc_html( $scorecard['total_marks'] ); ?></small></span>
					<span class="iaq-stat-sub<?php echo $neg_deductions > 0 ? ' is-negative-deduction' : ''; ?>">
						<?php
						if ( $neg_deductions > 0 ) {
							printf( esc_html__( 'Negative: -%s', 'indianagri-quiz-engine' ), esc_html( $neg_deductions ) );
						} else {
							esc_html_e( 'Marks obtained', 'indianagri-quiz-engine' );
						}
						?>
					</span>
				</div>

				<div class="iaq-stat-tile is-percent">
					<div class="iaq-stat-top">
						<span class="iaq-stat-icon is-blue" aria-hidden="true">
							<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.1" stroke-linecap="round" stroke-linejoin="round"><line x1="19" y1="5" x2="5" y2="19"/><circle cx="6.5" cy="6.5" r="2.5"/><circle cx="17.5" cy="17.5" r="2.5"/></svg>
						</span>
						<span class="iaq-stat-label"><?php esc_html_e( 'Score Percentage', 'indianagri-quiz-engine' ); ?></span>
					</div>
					<span class="iaq-stat-big"><?php echo esc_html( $score_pct ); ?>%</span>
					<span class="iaq-stat-sub"><?php esc_html_e( 'Of total marks', 'indianagri-quiz-engine' ); ?></span>
				</div>

				<div class="iaq-stat-tile is-attempted-acc">
					<div class="iaq-stat-top">
						<span class="iaq-stat-icon is-emerald" aria-hidden="true">
							<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.1" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><circle cx="12" cy="12" r="6"/><circle cx="12" cy="12" r="2"/></svg>
						</span>
						<span class="iaq-stat-label"><?php esc_html_e( 'Attempted Accuracy', 'indianagri-quiz-engine' ); ?></span>
					</div>
					<span class="iaq-stat-big"><?php echo esc_html( $attempted_accuracy ); ?>%</span>
					<span class="iaq-stat-sub">
						<?php printf( esc_html__( '%1$d / %2$d attempted', 'indianagri-quiz-engine' ), $correct_count, $attempted_count ); ?>
					</span>
				</div>

				<div class="iaq-stat-tile is-accuracy">
					<div class="iaq-stat-top">
						<span class="iaq-stat-icon is-green" aria-hidden="true">
							<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"/><polyline points="22 4 12 14.01 9 11.01"/></svg>
						</span>
						<span class="iaq-stat-label"><?php esc_html_e( 'Correct / Total', 'indianagri-quiz-engine' ); ?></span>
					</div>
					<span class="iaq-stat-big"><?php echo esc_html( $correct_count ); ?> <small>/ <?php echo esc_html( $total_q ); ?></small></span>
					<span class="iaq-stat-sub"><?php esc_html_e( 'Questions solved right', 'indianagri-quiz-engine' ); ?></span>
				</div>

				<div class="iaq-stat-tile is-time">
					<div class="iaq-stat-top">
						<span class="iaq-stat-icon is-amber" aria-hidden="true">
							<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.1" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/></svg>
						</span>
						<span class="iaq-stat-label"><?php esc_html_e( 'Time Taken', 'indianagri-quiz-engine' ); ?></span>
					</div>
					<span class="iaq-stat-big"><?php echo esc_html( ! empty( $scorecard['time_spent_formatted'] ) ? $scorecard['time_spent_formatted'] : '--' ); ?></span>
					<span class="iaq-stat-sub"><?php esc_html_e( 'Elapsed duration', 'indianagri-quiz-engine' ); ?></span>
				</div>
			</div>
		</div>

		<!-- 3. QUESTION BREAKDOWN SECTION (Interactive Progress Rows) -->
		<div class="iaq-res-panel">
			<div class="iaq-res-panel-head">
				<h3 class="iaq-res-panel-title">
					<svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21.21 15.89A10 10 0 1 1 8 2.83"/><path d="M22 12A10 10 0 0 0 12 2v10z"/></svg>
					<span><?php esc_html_e( 'Question Breakdown', 'indianagri-quiz-engine' ); ?></span>
				</h3>
				<span class="iaq-res-panel-hint"><?php esc_html_e( 'Tap any row to filter those questions below', 'indianagri-quiz-engine' ); ?></span>
			</div>

			<div class="iaq-breakdown-row iaq-breakdown-bars-list">
				<div class="iaq-breakdown-item is-correct iaq-filter-trigger" data-filter="correct" role="button" tabindex="0" title="<?php esc_attr_e( 'Click to view correct questions', 'indianagri-quiz-engine' ); ?>">
					<div class="iaq-bd-left">
						<span class="iaq-bd-count"><?php echo esc_html( $correct_count ); ?></span>
						<span class="iaq-bd-label"><?php esc_html_e( 'Correct Answers', 'indianagri-quiz-engine' ); ?></span>
					</div>
					<div class="iaq-bd-bar-track" aria-hidden="true">
						<div class="iaq-bd-bar-fill is-correct" style="width: <?php echo esc_attr( $correct_ratio ); ?>%;"></div>
					</div>
					<div class="iaq-bd-action">
						<span class="iaq-bd-pct"><?php echo esc_html( $correct_ratio ); ?>%</span>
						<span class="iaq-bd-tap"><?php esc_html_e( 'Tap to view', 'indianagri-quiz-engine' ); ?> &rarr;</span>
					</div>
				</div>

				<div class="iaq-breakdown-item is-incorrect iaq-filter-trigger" data-filter="incorrect" role="button" tabindex="0" title="<?php esc_attr_e( 'Click to view incorrect questions', 'indianagri-quiz-engine' ); ?>">
					<div class="iaq-bd-left">
						<span class="iaq-bd-count"><?php echo esc_html( $incorrect_count ); ?></span>
						<span class="iaq-bd-label"><?php esc_html_e( 'Incorrect Answers', 'indianagri-quiz-engine' ); ?></span>
					</div>
					<div class="iaq-bd-bar-track" aria-hidden="true">
						<div class="iaq-bd-bar-fill is-incorrect" style="width: <?php echo esc_attr( $incorrect_ratio ); ?>%;"></div>
					</div>
					<div class="iaq-bd-action">
						<span class="iaq-bd-pct"><?php echo esc_html( $incorrect_ratio ); ?>%</span>
						<span class="iaq-bd-tap"><?php esc_html_e( 'Tap to view', 'indianagri-quiz-engine' ); ?> &rarr;</span>
					</div>
				</div>

				<div class="iaq-breakdown-item is-unattempted iaq-filter-trigger" data-filter="unattempted" role="button" tabindex="0" title="<?php esc_attr_e( 'Click to view unattempted questions', 'indianagri-quiz-engine' ); ?>">
					<div class="iaq-bd-left">
						<span class="iaq-bd-count"><?php echo esc_html( $unattempted_cnt ); ?></span>
						<span class="iaq-bd-label"><?php esc_html_e( 'Unattempted', 'indianagri-quiz-engine' ); ?></span>
					</div>
					<div class="iaq-bd-bar-track" aria-hidden="true">
						<div class="iaq-bd-bar-fill is-unattempted" style="width: <?php echo esc_attr( $unattempted_ratio ); ?>%;"></div>
					</div>
					<div class="iaq-bd-action">
						<span class="iaq-bd-pct"><?php echo esc_html( $unattempted_ratio ); ?>%</span>
						<span class="iaq-bd-tap"><?php esc_html_e( 'Tap to view', 'indianagri-quiz-engine' ); ?> &rarr;</span>
					</div>
				</div>
			</div>
		</div>

		<!-- 4. SHARE SECTION -->
		<?php
		$share_quiz_title = ! empty( $scorecard['quiz_title'] ) ? $scorecard['quiz_title'] : __( 'Agricultural Examination', 'indianagri-quiz-engine' );
		$air_share_str    = ! empty( $scorecard['rank'] ) ? sprintf( "\nAll India Rank: AIR #%s / %s", $scorecard['rank'], ! empty( $scorecard['cohort_count'] ) ? $scorecard['cohort_count'] : 1 ) : '';
		$share_score_text = sprintf(
			"IndianAgriExam.com Result\nTest: %s%s\nScore: %s / %s (%s%%)\nAttempted Accuracy: %s%% (%s / %s Correct)%s\n\nTest your preparation here:\n%s",
			$share_quiz_title,
			$air_share_str,
			$scorecard['score'],
			$scorecard['total_marks'],
			$score_pct,
			$attempted_accuracy,
			$correct_count,
			$attempted_count,
			( isset( $scorecard['percentile'] ) && null !== $scorecard['percentile'] ) ? "\nPercentile: " . $scorecard['percentile'] . 'th %ile' : '',
			esc_url( ( function_exists( 'get_permalink' ) && get_permalink() ) ? get_permalink() : home_url( '/' ) )
		);
		$wa_url          = 'https://api.whatsapp.com/send?text=' . rawurlencode( $share_score_text );
		$quiz_target_url = ( function_exists( 'get_permalink' ) && get_permalink() ) ? get_permalink() : home_url( '/' );
		$tg_url          = 'https://t.me/share/url?url=' . rawurlencode( $quiz_target_url ) . '&text=' . rawurlencode( $share_score_text );
		?>
		<div class="iaq-share-bar iaq-res-share-panel">
			<div class="iaq-res-share-copy">
				<span class="iaq-res-share-icon" aria-hidden="true">
					<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.1" stroke-linecap="round" stroke-linejoin="round"><circle cx="18" cy="5" r="3"/><circle cx="6" cy="12" r="3"/><circle cx="18" cy="19" r="3"/><line x1="8.59" y1="13.51" x2="15.42" y2="17.49"/><line x1="15.41" y1="6.51" x2="8.59" y2="10.49"/></svg>
				</span>
				<div>
					<h4 class="iaq-res-share-title"><?php esc_html_e( 'Share your achievement', 'indianagri-quiz-engine' ); ?></h4>
					<p class="iaq-res-share-sub"><?php esc_html_e( 'Proud of your score? Challenge your friends & study groups!', 'indianagri-quiz-engine' ); ?></p>
				</div>
			</div>
			<div class="iaq-res-share-actions">
				<a href="<?php echo esc_url( $wa_url ); ?>" class="iaq-share-btn is-whatsapp" target="_blank" rel="noopener noreferrer">
					<svg width="16" height="16" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M.057 24l1.687-6.163c-1.041-1.804-1.588-3.849-1.587-5.946.003-6.556 5.338-11.891 11.893-11.891 3.181.001 6.167 1.24 8.413 3.488 2.245 2.248 3.481 5.236 3.48 8.414-.003 6.557-5.338 11.892-11.893 11.892-1.99-.001-3.951-.5-5.688-1.448l-6.305 1.654zm6.597-3.807c1.676.995 3.276 1.591 5.392 1.592 5.448 0 9.886-4.434 9.889-9.885.002-5.462-4.415-9.89-9.881-9.892-5.452 0-9.887 4.434-9.889 9.884-.001 2.225.651 3.891 1.746 5.634l-.999 3.648 3.742-.981zm11.387-5.464c-.074-.124-.272-.198-.57-.347-.297-.149-1.758-.868-2.031-.967-.272-.099-.47-.149-.669.149-.198.297-.768.967-.941 1.165-.173.198-.347.223-.644.074-.297-.149-1.255-.462-2.39-1.475-.883-.788-1.48-1.761-1.653-2.059-.173-.297-.018-.458.13-.606.134-.133.297-.347.446-.521.151-.172.2-.296.3-.495.099-.198.05-.372-.025-.521-.075-.148-.669-1.611-.916-2.206-.242-.579-.487-.501-.669-.51l-.57-.01c-.198 0-.52.074-.792.372s-1.04 1.016-1.04 2.479 1.065 2.876 1.213 3.074c.149.198 2.095 3.2 5.076 4.487.709.306 1.263.489 1.694.626.712.226 1.36.194 1.872.118.571-.085 1.758-.719 2.006-1.413.248-.695.248-1.29.173-1.414z"/></svg>
					<span><?php esc_html_e( 'Share on WhatsApp', 'indianagri-quiz-engine' ); ?></span>
				</a>
				<a href="<?php echo esc_url( $tg_url ); ?>" class="iaq-share-btn is-telegram" target="_blank" rel="noopener noreferrer">
					<svg width="16" height="16" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M12 0c-6.627 0-12 5.373-12 12s5.373 12 12 12 12-5.373 12-12-5.373-12-12-12zm5.894 8.221l-1.97 9.28c-.145.658-.537.818-1.084.508l-3-2.21-1.446 1.394c-.14.18-.357.295-.6.295-.002 0-.003 0-.005 0l.213-3.054 5.56-5.022c.24-.213-.054-.334-.373-.121l-6.869 4.326-2.96-.924c-.643-.204-.657-.643.136-.953l11.57-4.461c.537-.194 1.006.131.828.916z"/></svg>
					<span><?php esc_html_e( 'Share on Telegram', 'indianagri-quiz-engine' ); ?></span>
				</a>
			</div>
		</div>

		<!-- 5. ACTION BUTTONS SECTION -->
		<div class="iaq-results-actions iaq-res-primary-actions">
			<?php if ( $has_solutions_view ) : ?>
				<button type="button" class="iaq-btn-action-primary iaq-res-cta-main" id="iaq-res-static-review-btn">
					<svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.1" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/><line x1="16" y1="13" x2="8" y2="13"/><line x1="16" y1="17" x2="8" y2="17"/></svg>
					<span><?php esc_html_e( 'Review Detailed Solutions & Explanations', 'indianagri-quiz-engine' ); ?></span>
				</button>
			<?php endif; ?>

			<button type="button" class="iaq-btn-print iaq-res-cta-outline-grey" onclick="window.print();">
				<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.1" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="6 9 6 2 18 2 18 9"/><path d="M6 18H4a2 2 0 0 1-2-2v-5a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v5a2 2 0 0 1-2 2h-2"/><rect x="6" y="14" width="12" height="8"/></svg>
				<span><?php esc_html_e( 'Print Scorecard / Download PDF', 'indianagri-quiz-engine' ); ?></span>
			</button>

			<?php if ( ! empty( $retake_mistakes_url ) ) : ?>
				<a href="<?php echo esc_url( $retake_mistakes_url ); ?>" class="iaq-btn-retake is-mistakes-only iaq-res-cta-outline-green">
					<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 12a9 9 0 1 1-2.64-6.36"/><polyline points="21 3 21 9 15 9"/></svg>
					<span><?php printf( esc_html__( 'Re-attempt Mistakes Only ( %d )', 'indianagri-quiz-engine' ), $mistakes_count ); ?></span>
				</a>
			<?php endif; ?>

			<?php if ( $quiz_id_for_retake > 0 && ! empty( $retake_url ) ) : ?>
				<a href="<?php echo esc_url( $retake_url ); ?>" class="iaq-btn-retake iaq-res-cta-outline-green">
					<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 12a9 9 0 1 1-2.64-6.36"/><polyline points="21 3 21 9 15 9"/></svg>
					<span><?php echo $is_practice_type ? esc_html__( 'Retake Practice Set', 'indianagri-quiz-engine' ) : esc_html__( 'Retake Test', 'indianagri-quiz-engine' ); ?></span>
				</a>
			<?php endif; ?>

			<a href="<?php echo esc_url( $list_back_url ); ?>" class="iaq-btn-back-list iaq-res-cta-soft-green">
				<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><line x1="19" y1="12" x2="5" y2="12"/><polyline points="12 19 5 12 12 5"/></svg>
				<span><?php esc_html_e( 'Back to Student Dashboard', 'indianagri-quiz-engine' ); ?></span>
			</a>
		</div>

		<!-- Subject & Topic Mastery Breakdown -->
		<?php if ( ! empty( $breakdown ) ) : ?>
			<div class="iaq-subject-analytics-card">
				<div class="iaq-subject-analytics-header">
					<h3 class="iaq-analytics-title">
						<span class="dashicons dashicons-chart-pie"></span> <?php esc_html_e( 'Domain & Subject-Wise Performance Breakdown', 'indianagri-quiz-engine' ); ?>
					</h3>
					<span class="iaq-analytics-subtitle"><?php esc_html_e( 'Evaluate topic strengths and identify areas for competitive exam revision', 'indianagri-quiz-engine' ); ?></span>
				</div>
				<div class="iaq-analytics-table-responsive">
					<table class="iaq-analytics-table">
						<thead>
							<tr>
								<th><?php esc_html_e( 'Subject / Domain', 'indianagri-quiz-engine' ); ?></th>
								<th><?php esc_html_e( 'Questions', 'indianagri-quiz-engine' ); ?></th>
								<th><?php esc_html_e( 'Attempted', 'indianagri-quiz-engine' ); ?></th>
								<th><?php esc_html_e( 'Correct', 'indianagri-quiz-engine' ); ?></th>
								<th><?php esc_html_e( 'Score', 'indianagri-quiz-engine' ); ?></th>
								<th><?php esc_html_e( 'Accuracy', 'indianagri-quiz-engine' ); ?></th>
								<th><?php esc_html_e( 'Mastery Rating', 'indianagri-quiz-engine' ); ?></th>
							</tr>
						</thead>
						<tbody>
							<?php foreach ( $breakdown as $sb ) : ?>
								<?php
								$mastery_cls = 'is-mastery-weak';
								if ( 'strong' === $sb['mastery_level'] ) {
									$mastery_cls = 'is-mastery-strong';
								} elseif ( 'moderate' === $sb['mastery_level'] ) {
									$mastery_cls = 'is-mastery-moderate';
								}
								?>
								<tr>
									<td><strong><?php echo esc_html( $sb['subject_name'] ); ?></strong></td>
									<td><?php echo esc_html( $sb['total_questions'] ); ?></td>
									<td><?php echo esc_html( $sb['attempted'] ); ?></td>
									<td><span class="iaq-score-pos"><?php echo esc_html( $sb['correct'] ); ?></span></td>
									<td><strong><?php echo esc_html( $sb['score'] ); ?></strong></td>
									<td><?php echo esc_html( $sb['accuracy_percent'] ); ?>%</td>
									<td><span class="iaq-mastery-badge <?php echo esc_attr( $mastery_cls ); ?>"><?php echo esc_html( $sb['mastery_label'] ); ?></span></td>
								</tr>
							<?php endforeach; ?>
						</tbody>
					</table>
				</div>
			</div>
		<?php endif; ?>

		<!-- All India Rank List (AIR Leaderboard) -->
		<?php
		$lb_entries = ! empty( $leaderboard['entries'] ) ? $leaderboard['entries'] : ( ! empty( $scorecard['leaderboard']['entries'] ) ? $scorecard['leaderboard']['entries'] : array() );
		$lb_total   = ! empty( $leaderboard['total'] ) ? (int) $leaderboard['total'] : ( ! empty( $scorecard['leaderboard']['total'] ) ? (int) $scorecard['leaderboard']['total'] : ( ! empty( $scorecard['cohort_count'] ) ? (int) $scorecard['cohort_count'] : 1 ) );
		$cur_rank   = ! empty( $scorecard['rank'] ) ? (int) $scorecard['rank'] : ( ! empty( $leaderboard['current_user_rank']['rank'] ) ? (int) $leaderboard['current_user_rank']['rank'] : null );
		if ( ! empty( $lb_entries ) ) :
			?>
			<div class="iaq-air-leaderboard-card" style="margin-top: 24px; background: #ffffff; border: 1px solid #e2e8f0; border-radius: 12px; padding: 20px; box-shadow: 0 1px 3px rgba(0,0,0,0.04);">
				<div class="iaq-air-header" style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 10px; margin-bottom: 16px; border-bottom: 1px solid #e2e8f0; padding-bottom: 12px;">
					<div>
						<h3 style="margin: 0 0 4px 0; font-size: 17px; font-weight: 700; color: #0f172a;">
							<?php esc_html_e( 'All India Rank List (AIR Leaderboard)', 'indianagri-quiz-engine' ); ?>
						</h3>
						<span style="font-size: 13px; color: #64748b;">
							<?php printf( esc_html__( 'Live ranking among %d verified candidate attempts across India', 'indianagri-quiz-engine' ), $lb_total ); ?>
						</span>
					</div>
					<?php if ( ! empty( $cur_rank ) ) : ?>
						<div style="background: #f0fdf4; border: 1px solid #bbf7d0; border-radius: 8px; padding: 6px 14px; display: inline-flex; align-items: center; gap: 6px;">
							<span style="font-size: 12px; font-weight: 600; color: #475569;"><?php esc_html_e( 'Your Rank:', 'indianagri-quiz-engine' ); ?></span>
							<strong style="font-size: 15px; color: #08783F;">AIR #<?php echo esc_html( $cur_rank ); ?></strong>
						</div>
					<?php endif; ?>
				</div>

				<div class="iaq-analytics-table-responsive">
					<table class="iaq-analytics-table iaq-air-table">
						<thead>
							<tr>
								<th style="width: 90px; text-align: center;"><?php esc_html_e( 'AIR Rank', 'indianagri-quiz-engine' ); ?></th>
								<th><?php esc_html_e( 'Candidate', 'indianagri-quiz-engine' ); ?></th>
								<th style="text-align: center;"><?php esc_html_e( 'Score', 'indianagri-quiz-engine' ); ?></th>
								<th style="text-align: center;"><?php esc_html_e( 'Percentage', 'indianagri-quiz-engine' ); ?></th>
								<th style="text-align: center;"><?php esc_html_e( 'Time Taken', 'indianagri-quiz-engine' ); ?></th>
								<th style="text-align: center;"><?php esc_html_e( 'Badge', 'indianagri-quiz-engine' ); ?></th>
							</tr>
						</thead>
						<tbody>
							<?php
							$found_current_user = false;
							foreach ( $lb_entries as $entry ) :
								if ( ! empty( $entry['is_current_user'] ) ) {
									$found_current_user = true;
								}
								$row_class = ! empty( $entry['is_current_user'] ) ? 'iaq-air-row-self' : '';
								$rank_num  = (int) $entry['rank'];
								?>
								<tr class="<?php echo esc_attr( $row_class ); ?>">
									<td style="text-align: center;">
										<?php if ( 1 === $rank_num ) : ?>
											<span class="iaq-air-badge is-rank-1">AIR 1</span>
										<?php elseif ( 2 === $rank_num ) : ?>
											<span class="iaq-air-badge is-rank-2">AIR 2</span>
										<?php elseif ( 3 === $rank_num ) : ?>
											<span class="iaq-air-badge is-rank-3">AIR 3</span>
										<?php else : ?>
											<span class="iaq-air-badge is-rank-other">#<?php echo esc_html( $rank_num ); ?></span>
										<?php endif; ?>
									</td>
									<td>
										<strong><?php echo esc_html( $entry['display_name'] ); ?></strong>
										<?php if ( ! empty( $entry['is_current_user'] ) ) : ?>
											<span class="iaq-pill iaq-pill-self" style="background:#08783F; color:#fff; font-size:10.5px; padding:2px 7px; border-radius:10px; margin-left:6px;"><?php esc_html_e( 'You', 'indianagri-quiz-engine' ); ?></span>
										<?php endif; ?>
									</td>
									<td style="text-align: center;">
										<strong class="iaq-score-pos"><?php echo esc_html( number_format( $entry['score'], 2 ) ); ?></strong>
									</td>
									<td style="text-align: center;">
										<?php echo esc_html( number_format( $entry['percentage'], 1 ) ); ?>%
									</td>
									<td style="text-align: center; color: #64748b; font-size: 13px;">
										<?php echo esc_html( ! empty( $entry['time_spent_formatted'] ) ? $entry['time_spent_formatted'] : ( ! empty( $entry['time_spent_seconds'] ) ? sprintf( '%02dm %02ds', floor( (int) $entry['time_spent_seconds'] / 60 ), (int) $entry['time_spent_seconds'] % 60 ) : '--' ) ); ?>
									</td>
									<td style="text-align: center;">
										<?php if ( $rank_num <= 3 ) : ?>
											<span style="font-size: 11.5px; font-weight: 700; color: #0f172a; background: #f1f5f9; border: 1px solid #cbd5e1; padding: 2px 8px; border-radius: 4px;"><?php esc_html_e( 'Top Ranker', 'indianagri-quiz-engine' ); ?></span>
										<?php elseif ( $entry['percentage'] >= 75 ) : ?>
											<span style="font-size: 11.5px; font-weight: 700; color: #08783F; background: #f0fdf4; border: 1px solid #bbf7d0; padding: 2px 8px; border-radius: 4px;"><?php esc_html_e( 'Distinction', 'indianagri-quiz-engine' ); ?></span>
										<?php else : ?>
											<span style="font-size: 11.5px; font-weight: 600; color: #475569; background: #f8fafc; border: 1px solid #e2e8f0; padding: 2px 8px; border-radius: 4px;"><?php esc_html_e( 'Qualified', 'indianagri-quiz-engine' ); ?></span>
										<?php endif; ?>
									</td>
								</tr>
							<?php endforeach; ?>

							<?php
							if ( ! $found_current_user && ! empty( $leaderboard['current_user_rank'] ) ) :
								$cur = $leaderboard['current_user_rank'];
								?>
								<tr class="iaq-air-row-divider">
									<td colspan="6" style="text-align:center; color:#94a3b8; font-weight:bold; padding:4px 0; background:#f8fafc;">•••</td>
								</tr>
								<tr class="iaq-air-row-self" style="background:#f0fdf4;">
									<td style="text-align: center;">
										<span class="iaq-air-badge is-rank-other" style="background:#08783F; color:#fff; border-color:#08783F;">#<?php echo esc_html( $cur['rank'] ); ?></span>
									</td>
									<td>
										<strong><?php echo esc_html( $cur['display_name'] ); ?></strong>
										<span class="iaq-pill iaq-pill-self" style="background:#08783F; color:#fff; font-size:10.5px; padding:2px 7px; border-radius:10px; margin-left:6px;"><?php esc_html_e( 'You', 'indianagri-quiz-engine' ); ?></span>
									</td>
									<td style="text-align: center;">
										<strong class="iaq-score-pos"><?php echo esc_html( number_format( $cur['score'], 2 ) ); ?></strong>
									</td>
									<td style="text-align: center;">
										<?php echo esc_html( number_format( $cur['percentage'], 1 ) ); ?>%
									</td>
									<td style="text-align: center; color: #64748b; font-size: 13px;">
										<?php echo esc_html( ! empty( $cur['time_spent_formatted'] ) ? $cur['time_spent_formatted'] : ( ! empty( $cur['time_spent_seconds'] ) ? sprintf( '%02dm %02ds', floor( (int) $cur['time_spent_seconds'] / 60 ), (int) $cur['time_spent_seconds'] % 60 ) : '--' ) ); ?>
									</td>
									<td style="text-align: center;">
										<span style="font-size: 11.5px; font-weight: 700; color: #08783F; background: #f0fdf4; border: 1px solid #bbf7d0; padding: 2px 8px; border-radius: 4px;"><?php esc_html_e( 'Your AIR Standing', 'indianagri-quiz-engine' ); ?></span>
									</td>
								</tr>
							<?php endif; ?>
						</tbody>
					</table>
				</div>
			</div>
		<?php endif; ?>

		<!-- Detailed Solutions & Question-by-Question Analysis -->
		<?php if ( $has_solutions_view ) : ?>
			<div class="iaq-solutions-section" id="iaq-solutions-section" style="margin-top: 32px;">
				<div style="border-bottom: 2px solid #e2e8f0; padding-bottom: 14px; margin-bottom: 20px;">
					<h3 style="margin: 0 0 6px 0; font-size: 19px; font-weight: 700; color: #0f172a;">
						<?php esc_html_e( 'Question-by-Question Solutions & Explanations', 'indianagri-quiz-engine' ); ?>
					</h3>
					<span style="font-size: 13px; color: #64748b;">
						<?php esc_html_e( 'Review your responses alongside verified answer keys and detailed agricultural notes.', 'indianagri-quiz-engine' ); ?>
					</span>
				</div>

				<!-- Interactive Filter Tabs: All, Correct, Incorrect, Unattempted -->
				<div class="iaq-filter-tabs-bar" style="margin-bottom: 24px; display: flex; gap: 8px; flex-wrap: wrap;">
					<button type="button" class="iaq-filter-tab is-active" data-filter="all">
						<?php esc_html_e( 'All Questions', 'indianagri-quiz-engine' ); ?> (<?php echo count( $questions ); ?>)
					</button>
					<button type="button" class="iaq-filter-tab is-correct-tab" data-filter="correct">
						<span class="iaq-tab-dot is-correct-dot"></span> <?php esc_html_e( 'Correct', 'indianagri-quiz-engine' ); ?> (<?php echo $correct_count; ?>)
					</button>
					<button type="button" class="iaq-filter-tab is-incorrect-tab" data-filter="incorrect">
						<span class="iaq-tab-dot is-incorrect-dot"></span> <?php esc_html_e( 'Incorrect (Wrong)', 'indianagri-quiz-engine' ); ?> (<?php echo $incorrect_count; ?>)
					</button>
					<button type="button" class="iaq-filter-tab is-unattempted-tab" data-filter="unattempted">
						<span class="iaq-tab-dot is-unattempted-dot"></span> <?php esc_html_e( 'Unattempted', 'indianagri-quiz-engine' ); ?> (<?php echo $unattempted_cnt; ?>)
					</button>
				</div>

				<div class="iaq-solutions-list">
					<?php
					$current_uid     = get_current_user_id();
					$bookmarked_qids = ( $current_uid > 0 && class_exists( 'IAQ_Bookmarks' ) ) ? IAQ_Bookmarks::get_bookmarked_question_ids( $current_uid ) : array();
					?>
					<?php foreach ( $questions as $q ) : ?>
						<?php
						$status = 'unattempted';
						if ( 1 === $q['is_correct'] ) {
							$status = 'correct';
						} elseif ( 0 === $q['is_correct'] ) {
							$status = 'incorrect';
						}
						$is_bookmarked = in_array( (int) $q['id'], $bookmarked_qids, true );
						?>
						<div class="iaq-solution-card is-status-<?php echo esc_attr( $status ); ?>">
							<div class="iaq-sol-card-header">
								<div class="iaq-sol-badges">
									<span class="iaq-sol-qnum"><?php printf( esc_html__( 'Question %d', 'indianagri-quiz-engine' ), $q['index'] ); ?></span>
									<?php if ( ! empty( $q['subject_name'] ) ) : ?>
										<span class="iaq-pill iaq-pill-category"><?php echo esc_html( $q['subject_name'] ); ?></span>
									<?php endif; ?>
								</div>
								<div class="iaq-sol-header-right" style="display: flex; align-items: center; gap: 8px;">
									<button type="button" class="iaq-sol-bookmark-btn <?php echo $is_bookmarked ? 'is-bookmarked' : ''; ?>" data-question-id="<?php echo (int) $q['id']; ?>" title="<?php echo $is_bookmarked ? esc_attr__( 'Bookmarked - Click to remove', 'indianagri-quiz-engine' ) : esc_attr__( 'Bookmark this question for revision', 'indianagri-quiz-engine' ); ?>">
										<svg class="iaq-bm-icon" width="13" height="13" viewBox="0 0 24 24" fill="<?php echo $is_bookmarked ? '#f59e0b' : 'none'; ?>" stroke="currentColor" stroke-width="2"><path d="M19 21l-7-5-7 5V5a2 2 0 0 1 2-2h10a2 2 0 0 1 2 2z"/></svg>
										<span class="iaq-bm-text"><?php echo $is_bookmarked ? esc_html__( 'Bookmarked', 'indianagri-quiz-engine' ) : esc_html__( 'Bookmark', 'indianagri-quiz-engine' ); ?></span>
									</button>
									<?php if ( 'correct' === $status ) : ?>
										<span class="iaq-sol-status-badge is-correct">
											<span class="dashicons dashicons-yes"></span> <?php printf( esc_html__( 'Correct (+%s)', 'indianagri-quiz-engine' ), $q['marks_awarded'] ); ?>
										</span>
									<?php elseif ( 'incorrect' === $status ) : ?>
										<span class="iaq-sol-status-badge is-incorrect">
											<span class="dashicons dashicons-no"></span> <?php printf( esc_html__( 'Incorrect (%s)', 'indianagri-quiz-engine' ), $q['marks_awarded'] ); ?>
										</span>
									<?php else : ?>
										<span class="iaq-sol-status-badge is-unattempted">
											<span class="dashicons dashicons-minus"></span> <?php esc_html_e( 'Not Attempted (0.00)', 'indianagri-quiz-engine' ); ?>
										</span>
									<?php endif; ?>
								</div>
							</div>

							<div class="iaq-sol-qtext">
								<?php echo wp_kses_post( class_exists( 'IAQ_Quiz_Attempt' ) ? IAQ_Quiz_Attempt::clean_content( $q['question_text'] ) : $q['question_text'] ); ?>
								<?php if ( ! empty( $q['question_text_hi'] ) && $q['question_text_hi'] !== $q['question_text'] ) : ?>
									<div class="iaq-qtext-hi" style="margin-top:6px; color:#334155; font-weight:500;">
										<?php echo wp_kses_post( class_exists( 'IAQ_Quiz_Attempt' ) ? IAQ_Quiz_Attempt::clean_content( $q['question_text_hi'] ) : $q['question_text_hi'] ); ?>
									</div>
								<?php endif; ?>
							</div>

							<!-- Options -->
							<div class="iaq-sol-options-grid">
								<?php
								$options = array(
									'A' => class_exists( 'IAQ_Quiz_Attempt' ) ? IAQ_Quiz_Attempt::clean_content( $q['option_a'] ) : $q['option_a'],
									'B' => class_exists( 'IAQ_Quiz_Attempt' ) ? IAQ_Quiz_Attempt::clean_content( $q['option_b'] ) : $q['option_b'],
									'C' => class_exists( 'IAQ_Quiz_Attempt' ) ? IAQ_Quiz_Attempt::clean_content( $q['option_c'] ) : $q['option_c'],
									'D' => class_exists( 'IAQ_Quiz_Attempt' ) ? IAQ_Quiz_Attempt::clean_content( $q['option_d'] ) : $q['option_d'],
								);
								foreach ( $options as $k => $opt_text ) :
									$is_correct_opt  = ( $k === $q['correct_option'] );
									$is_selected_opt = ( $k === $q['selected_option'] );
									$opt_cls         = '';
									if ( $is_correct_opt ) {
										$opt_cls = 'is-correct-answer';
									} elseif ( $is_selected_opt ) {
										$opt_cls = 'is-user-wrong';
									}
									$opt_hi = ! empty( $q[ 'option_' . strtolower( $k ) . '_hi' ] ) ? ( class_exists( 'IAQ_Quiz_Attempt' ) ? IAQ_Quiz_Attempt::clean_content( $q[ 'option_' . strtolower( $k ) . '_hi' ] ) : $q[ 'option_' . strtolower( $k ) . '_hi' ] ) : '';
									?>
									<div class="iaq-sol-option-item <?php echo esc_attr( $opt_cls ); ?>">
										<span class="iaq-sol-opt-key"><?php echo esc_html( $k ); ?></span>
										<span class="iaq-sol-opt-label">
											<?php echo wp_kses_post( $opt_text ); ?>
											<?php if ( ! empty( $opt_hi ) && $opt_hi !== $opt_text ) : ?>
												<span class="iaq-opt-hi" style="color:#64748b;font-weight:normal;">(<?php echo wp_kses_post( $opt_hi ); ?>)</span>
											<?php endif; ?>
										</span>
										<?php if ( $is_correct_opt && $is_selected_opt ) : ?>
											<span class="iaq-sol-opt-tag"><?php esc_html_e( '✓ Your Correct Choice', 'indianagri-quiz-engine' ); ?></span>
										<?php elseif ( $is_correct_opt ) : ?>
											<span class="iaq-sol-opt-tag"><?php esc_html_e( '✓ Correct Answer', 'indianagri-quiz-engine' ); ?></span>
										<?php elseif ( $is_selected_opt ) : ?>
											<span class="iaq-sol-opt-tag"><?php esc_html_e( '✗ Your Choice', 'indianagri-quiz-engine' ); ?></span>
										<?php endif; ?>
									</div>
								<?php endforeach; ?>
							</div>

							<!-- Explanation -->
							<?php if ( ! empty( $q['explanation'] ) ) : ?>
								<div class="iaq-sol-explanation-box">
									<h4 class="iaq-sol-expl-title">
										<span class="dashicons dashicons-lightbulb"></span> <?php esc_html_e( 'Detailed Scientific Explanation & Reference:', 'indianagri-quiz-engine' ); ?>
									</h4>
									<div class="iaq-sol-expl-content">
										<?php echo wp_kses_post( wpautop( $q['explanation'] ) ); ?>
									</div>
								</div>
							<?php endif; ?>
						</div>
					<?php endforeach; ?>
				</div>
			</div>
		<?php endif; ?>

	</div>
</div>
