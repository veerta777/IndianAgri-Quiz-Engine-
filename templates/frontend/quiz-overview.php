<?php
/**
 * Frontend: Quiz Overview & Candidate Instructions Card.
 * Displayed via shortcode [iaq_quiz id="123"].
 *
 * @package IndianAgri_Quiz_Engine
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( empty( $quiz ) || ! is_object( $quiz ) ) {
	return;
}

$types     = IAQ_Quiz_Builder::get_quiz_types();
$type_meta = isset( $types[ $quiz->quiz_type ] ) ? $types[ $quiz->quiz_type ] : array( 'label' => ucfirst( $quiz->quiz_type ), 'badge_color' => '#117E3A' );

$is_practice_mode = class_exists( 'IAQ_Quiz_Builder' ) ? IAQ_Quiz_Builder::is_practice_quiz( $quiz ) : ( 'mock' !== $quiz->quiz_type && 'previous_year' !== $quiz->quiz_type );

// Preload questions for instantaneous 0ms client-side CBT startup
$preload_payload = array(
	'quiz_id'           => (int) $quiz->id,
	'quiz_type'         => $quiz->quiz_type,
	'attempt_id'        => ( ! empty( $active_attempt ) && ! empty( $active_attempt->id ) ) ? (int) $active_attempt->id : ( 9999000 + (int) $quiz->id ),
	'questions'         => array(),
	'remaining_seconds' => ( (int) $quiz->duration_minutes > 0 ) ? ( (int) $quiz->duration_minutes * 60 ) : null,
	'is_immediate'      => $is_practice_mode,
	'show_answers_mode' => $is_practice_mode ? 'immediate' : $quiz->show_answers_mode,
);

if ( class_exists( 'IAQ_Quiz_Builder' ) ) {
	$raw_assigned = IAQ_Quiz_Builder::get_quiz_questions( $quiz->id );
	if ( empty( $raw_assigned ) && ! empty( $quiz->subject_id ) ) {
		global $wpdb;
		$t_q = $wpdb->prefix . 'iaq_questions';
		$raw_assigned = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$t_q} WHERE subject_id = %d ORDER BY id ASC LIMIT 50", $quiz->subject_id ) );
	}
	if ( ! empty( $raw_assigned ) && ! empty( $mistake_question_ids ) && is_array( $mistake_question_ids ) ) {
		$raw_assigned = array_filter(
			$raw_assigned,
			function( $rq ) use ( $mistake_question_ids ) {
				return in_array( (int) $rq->id, $mistake_question_ids, true );
			}
		);
		$raw_assigned = array_values( $raw_assigned );
	}
	if ( ! empty( $raw_assigned ) ) {
		// Randomize Question Order (q no) across Practice Sets, Mock Tests, and PYQ Papers
		$should_shuffle_questions = ! isset( $quiz->shuffle_questions ) || (int) $quiz->shuffle_questions !== 0;
		if ( $should_shuffle_questions ) {
			$q_seed = ( ! empty( $active_attempt ) && ! empty( $active_attempt->id ) ) ? (int) $active_attempt->id : ( (int) $quiz->id * 1000 + mt_rand( 1000, 99999999 ) );
			mt_srand( $q_seed );
			shuffle( $raw_assigned );
			mt_srand();
		}

		$should_shuffle_options = ! isset( $quiz->shuffle_options ) || (int) $quiz->shuffle_options !== 0;
		$p_idx = 1;
		foreach ( $raw_assigned as $rq ) {
			$clean_fn = function( $txt ) {
				return class_exists( 'IAQ_Quiz_Attempt' ) ? IAQ_Quiz_Attempt::clean_content( $txt ) : trim( preg_replace( '/\s*\[cite:?\s*[^\]]+\]/i', '', $txt ) );
			};

			$opt_a = array( 'key' => 'A', 'text' => $clean_fn( $rq->option_a ) );
			$opt_b = array( 'key' => 'B', 'text' => $clean_fn( $rq->option_b ) );
			$opt_c = array( 'key' => 'C', 'text' => $clean_fn( $rq->option_c ) );
			$opt_d = array( 'key' => 'D', 'text' => $clean_fn( $rq->option_d ) );
			if ( ! empty( $rq->option_a_hi ) ) $opt_a['text_hi'] = $clean_fn( $rq->option_a_hi );
			if ( ! empty( $rq->option_b_hi ) ) $opt_b['text_hi'] = $clean_fn( $rq->option_b_hi );
			if ( ! empty( $rq->option_c_hi ) ) $opt_c['text_hi'] = $clean_fn( $rq->option_c_hi );
			if ( ! empty( $rq->option_d_hi ) ) $opt_d['text_hi'] = $clean_fn( $rq->option_d_hi );

			$opts = array( $opt_a, $opt_b, $opt_c, $opt_d );

			// Randomize Option Order (A, B, C, D) for every question
			if ( $should_shuffle_options ) {
				$opt_seed = ( ! empty( $active_attempt ) && ! empty( $active_attempt->id ) ) ? (int) ( $active_attempt->id * 1000 + $rq->id ) : ( (int) $rq->id * 100 + mt_rand( 100, 999999 ) );
				mt_srand( $opt_seed );
				shuffle( $opts );
				mt_srand();
			}

			$q_payload = array(
				'index'            => $p_idx++,
				'id'               => (int) $rq->id,
				'question_text'    => $clean_fn( $rq->question_text ),
				'question_text_hi' => ! empty( $rq->question_text_hi ) ? $clean_fn( $rq->question_text_hi ) : '',
				'subject_name'     => isset( $rq->subject_name ) ? $rq->subject_name : '',
				'topic_name'       => isset( $rq->topic_name ) ? $rq->topic_name : '',
				'marks'            => (float) $rq->marks,
				'negative_marks'   => (float) $rq->negative_marks,
				'option_a'         => $clean_fn( $rq->option_a ),
				'option_b'         => $clean_fn( $rq->option_b ),
				'option_c'         => $clean_fn( $rq->option_c ),
				'option_d'         => $clean_fn( $rq->option_d ),
				'option_a_hi'      => ! empty( $rq->option_a_hi ) ? $clean_fn( $rq->option_a_hi ) : '',
				'option_b_hi'      => ! empty( $rq->option_b_hi ) ? $clean_fn( $rq->option_b_hi ) : '',
				'option_c_hi'      => ! empty( $rq->option_c_hi ) ? $clean_fn( $rq->option_c_hi ) : '',
				'option_d_hi'      => ! empty( $rq->option_d_hi ) ? $clean_fn( $rq->option_d_hi ) : '',
				'options'          => $opts,
				'selected'         => null,
				'is_marked'        => 0,
			);

			if ( $is_practice_mode ) {
				$q_payload['correct_option'] = strtoupper( trim( $rq->correct_option ) );
				$q_payload['explanation']    = class_exists( 'IAQ_Quiz_Attempt' ) ? IAQ_Quiz_Attempt::clean_explanation( $rq->explanation ) : $rq->explanation;
			}

			$preload_payload['questions'][] = $q_payload;
		}
	}
}
$effective_questions = ( ! empty( $mistake_question_ids ) && ! empty( $raw_assigned ) ) ? count( $raw_assigned ) : (int) $quiz->total_questions;
$effective_marks     = ( ! empty( $mistake_question_ids ) && ! empty( $raw_assigned ) ) ? number_format( (float) count( $raw_assigned ) * (float) $quiz->correct_marks, 2 ) : $quiz->total_marks;
$type_color          = ! empty( $type_meta['badge_color'] ) ? $type_meta['badge_color'] : '#117E3A';
?>

<script type="application/json" id="iaq-preloaded-quiz-<?php echo esc_attr( $quiz->id ); ?>">
<?php echo wp_json_encode( $preload_payload ); ?>
</script>

<div class="iaq-exam-card" id="iaq-quiz-overview-<?php echo esc_attr( $quiz->id ); ?>">
	<div class="iaq-exam-card-accent" aria-hidden="true"></div>

	<!-- Header -->
	<div class="iaq-exam-header">
		<div class="iaq-exam-badges">
			<span class="iaq-pill iaq-pill-category">
				<svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M22 10v6M2 10l10-5 10 5-10 5z"/><path d="M6 12v5c3 3 9 3 12 0v-5"/></svg>
				<?php echo esc_html( $quiz->exam_category ); ?>
			</span>
			<span class="iaq-pill iaq-pill-type" style="--iaq-type-color: <?php echo esc_attr( $type_color ); ?>;">
				<span class="iaq-pill-dot" aria-hidden="true"></span>
				<?php echo esc_html( $type_meta['label'] ); ?>
			</span>
			<?php if ( 'paid' === $quiz->access_type ) : ?>
				<span class="iaq-pill iaq-pill-paid">
					<svg width="11" height="11" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M12 2l2.9 6.26L22 9.27l-5 4.87 1.18 6.88L12 17.77l-6.18 3.25L7 14.14 2 9.27l7.1-1.01L12 2z"/></svg>
					<?php esc_html_e( 'Premium Test', 'indianagri-quiz-engine' ); ?>
				</span>
			<?php else : ?>
				<span class="iaq-pill iaq-pill-free">
					<svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="20 6 9 17 4 12"/></svg>
					<?php esc_html_e( 'Free Test', 'indianagri-quiz-engine' ); ?>
				</span>
			<?php endif; ?>
		</div>
		<h2 class="iaq-exam-title"><?php echo esc_html( $quiz->title ); ?></h2>
		<?php if ( ! empty( $quiz->description ) ) : ?>
			<div class="iaq-exam-description"><?php echo wp_kses_post( wpautop( $quiz->description ) ); ?></div>
		<?php endif; ?>
	</div>

	<div class="iaq-exam-body">
		<!-- Parameters Matrix -->
		<div class="iaq-param-grid">
			<div class="iaq-param-box iaq-param-questions">
				<span class="iaq-param-icon" aria-hidden="true">
					<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M9 11l3 3L22 4"/><path d="M21 12v7a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11"/></svg>
				</span>
				<span class="iaq-param-label"><?php esc_html_e( 'Total Questions', 'indianagri-quiz-engine' ); ?></span>
				<span class="iaq-param-val"><?php echo esc_html( $effective_questions ); ?></span>
			</div>
			<div class="iaq-param-box iaq-param-marks">
				<span class="iaq-param-icon" aria-hidden="true">
					<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polygon points="12 2 15.09 8.26 22 9.27 17 14.14 18.18 21.02 12 17.77 5.82 21.02 7 14.14 2 9.27 8.91 8.26 12 2"/></svg>
				</span>
				<span class="iaq-param-label"><?php esc_html_e( 'Total Marks', 'indianagri-quiz-engine' ); ?></span>
				<span class="iaq-param-val"><?php echo esc_html( $effective_marks ); ?></span>
			</div>
			<div class="iaq-param-box iaq-param-duration">
				<span class="iaq-param-icon" aria-hidden="true">
					<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/></svg>
				</span>
				<span class="iaq-param-label"><?php esc_html_e( 'Duration', 'indianagri-quiz-engine' ); ?></span>
				<span class="iaq-param-val">
					<?php echo ( $quiz->duration_minutes > 0 ) ? sprintf( esc_html__( '%d Mins', 'indianagri-quiz-engine' ), $quiz->duration_minutes ) : esc_html__( 'Untimed', 'indianagri-quiz-engine' ); ?>
				</span>
			</div>
			<div class="iaq-param-box iaq-param-marking">
				<span class="iaq-param-icon" aria-hidden="true">
					<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 3v18"/><path d="M5 8h14"/><path d="M7 16h10"/></svg>
				</span>
				<span class="iaq-param-label"><?php esc_html_e( 'Marking Scheme', 'indianagri-quiz-engine' ); ?></span>
				<span class="iaq-param-val iaq-val-marking">
					+<?php echo esc_html( $quiz->correct_marks ); ?> / -<?php echo esc_html( $quiz->negative_marks ); ?>
				</span>
			</div>
			<div class="iaq-param-box iaq-param-pass">
				<span class="iaq-param-icon" aria-hidden="true">
					<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><circle cx="12" cy="12" r="6"/><circle cx="12" cy="12" r="2"/></svg>
				</span>
				<span class="iaq-param-label"><?php esc_html_e( 'Pass Score', 'indianagri-quiz-engine' ); ?></span>
				<span class="iaq-param-val"><?php echo esc_html( $quiz->pass_percentage ); ?>%</span>
			</div>
			<div class="iaq-param-box iaq-param-attempts">
				<span class="iaq-param-icon" aria-hidden="true">
					<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polyline points="23 4 23 10 17 10"/><polyline points="1 20 1 14 7 14"/><path d="M3.51 9a9 9 0 0 1 14.85-3.36L23 10M1 14l4.64 4.36A9 9 0 0 0 20.49 15"/></svg>
				</span>
				<span class="iaq-param-label"><?php esc_html_e( 'Attempts Allowed', 'indianagri-quiz-engine' ); ?></span>
				<span class="iaq-param-val">
					<?php echo ( $quiz->max_attempts > 0 ) ? esc_html( $quiz->max_attempts ) : esc_html__( 'Unlimited', 'indianagri-quiz-engine' ); ?>
				</span>
			</div>
		</div>

		<!-- Instructions -->
		<?php if ( ! empty( $quiz->instructions ) ) : ?>
			<div class="iaq-instructions-card">
				<h4 class="iaq-instructions-title">
					<span class="iaq-instructions-icon" aria-hidden="true">
						<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><line x1="12" y1="16" x2="12" y2="12"/><line x1="12" y1="8" x2="12.01" y2="8"/></svg>
					</span>
					<?php esc_html_e( 'Examination Instructions & Guidelines', 'indianagri-quiz-engine' ); ?>
				</h4>
				<div class="iaq-instructions-content">
					<?php echo wp_kses_post( wpautop( $quiz->instructions ) ); ?>
				</div>
			</div>
		<?php endif; ?>

		<!-- CTA Bar -->
		<div class="iaq-start-bar">
			<?php if ( ! is_user_logged_in() ) : ?>
				<?php if ( $is_practice_mode && 'paid' !== $quiz->access_type ) : ?>
					<div class="iaq-launch-footer">
						<div class="iaq-launch-info">
							<span class="iaq-launch-badge-icon" aria-hidden="true">
								<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><polygon points="13 2 3 14 12 14 11 22 21 10 12 10 13 2"/></svg>
							</span>
							<div class="iaq-launch-copy">
								<strong><?php esc_html_e( 'Instant Practice Mode', 'indianagri-quiz-engine' ); ?></strong>
								<span><?php esc_html_e( 'Includes instant answer verification and detailed explanations.', 'indianagri-quiz-engine' ); ?></span>
							</div>
						</div>
						<div class="iaq-cta-actions">
							<button type="button" class="iaq-btn-start" id="iaq-start-quiz-btn" data-quiz-id="<?php echo esc_attr( $quiz->id ); ?>">
								<span><?php esc_html_e( 'Start Practice Now', 'indianagri-quiz-engine' ); ?></span>
								<svg class="iaq-btn-arrow" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><line x1="5" y1="12" x2="19" y2="12"/><polyline points="12 5 19 12 12 19"/></svg>
							</button>
						</div>
					</div>
				<?php else : ?>
					<div class="iaq-login-alert">
						<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="11" width="18" height="11" rx="2" ry="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/></svg>
						<span>
							<?php
							$overview_login_url = class_exists( 'IAQ_Frontend' ) ? IAQ_Frontend::get_student_login_url() : wp_login_url( get_permalink() );
							printf(
								/* translators: %s: login url */
								wp_kses_post( __( 'Please <a href="%s">log in to your account</a> to attempt this examination.', 'indianagri-quiz-engine' ) ),
								esc_url( $overview_login_url )
							);
							?>
						</span>
					</div>
				<?php endif; ?>
			<?php else : ?>
				<?php
				$user_id     = get_current_user_id();
				$entitlement = IAQ_Access_Control::check_user_entitlement( $user_id, $quiz );
				?>
				<?php if ( ! $entitlement['allowed'] ) : ?>
					<div class="iaq-locked-card">
						<div class="iaq-locked-icon-wrap" aria-hidden="true">
							<svg width="26" height="26" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="11" width="18" height="11" rx="2" ry="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/></svg>
						</div>
						<h3 class="iaq-locked-title"><?php esc_html_e( 'Premium Examination — Subscription Required', 'indianagri-quiz-engine' ); ?></h3>
						<p class="iaq-locked-desc"><?php echo esc_html( $entitlement['reason'] ); ?></p>
						<a href="<?php echo esc_url( apply_filters( 'iaq_pricing_page_url', '?page=iaq-preview-subscription-plans' ) ); ?>" class="iaq-btn-start iaq-btn-unlock">
							<svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="9" cy="21" r="1"/><circle cx="20" cy="21" r="1"/><path d="M1 1h4l2.68 13.39a2 2 0 0 0 2 1.61h9.72a2 2 0 0 0 2-1.61L23 6H6"/></svg>
							<span><?php esc_html_e( 'Explore Subscription Plans & Unlock', 'indianagri-quiz-engine' ); ?></span>
							<svg class="iaq-btn-arrow" width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><line x1="5" y1="12" x2="19" y2="12"/><polyline points="12 5 19 12 12 19"/></svg>
						</a>
					</div>
				<?php else : ?>
					<div class="iaq-cta-actions">
						<?php if ( ! empty( $active_attempt ) ) : ?>
							<div class="iaq-launch-footer iaq-launch-footer--resume">
								<div class="iaq-launch-info">
									<span class="iaq-status-chip iaq-status-chip--amber">
										<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/></svg>
										<?php esc_html_e( 'Attempt in progress', 'indianagri-quiz-engine' ); ?>
									</span>
									<div class="iaq-launch-copy">
										<span><?php esc_html_e( 'Your previous responses are saved and ready to resume.', 'indianagri-quiz-engine' ); ?></span>
									</div>
								</div>
								<div class="iaq-banner-actions">
									<?php if ( ! empty( $completed_attempt ) ) : ?>
										<a href="<?php echo esc_url( add_query_arg( array( 'iaq_quiz_id' => $quiz->id, 'iaq_action' => 'view_result', 'attempt_id' => $completed_attempt->id ), remove_query_arg( array( 'iaq_take' ) ) ) ); ?>" class="iaq-btn iaq-btn-outline iaq-btn-compact iaq-btn-view-result">
											<svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/></svg>
											<span><?php esc_html_e( 'Previous Result', 'indianagri-quiz-engine' ); ?></span>
										</a>
									<?php endif; ?>
									<button type="button" class="iaq-btn-start iaq-btn-resume" id="iaq-start-quiz-btn" data-quiz-id="<?php echo esc_attr( $quiz->id ); ?>">
										<span><?php esc_html_e( 'Resume Examination Now', 'indianagri-quiz-engine' ); ?></span>
										<svg class="iaq-btn-arrow" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><line x1="5" y1="12" x2="19" y2="12"/><polyline points="12 5 19 12 12 19"/></svg>
									</button>
								</div>
							</div>
						<?php elseif ( ! empty( $mistake_question_ids ) && ! empty( $raw_assigned ) ) : ?>
							<div class="iaq-overview-banner iaq-overview-banner--danger">
								<div class="iaq-banner-left">
									<span class="iaq-banner-tag iaq-banner-tag--danger"><?php esc_html_e( 'MISTAKES DRILL', 'indianagri-quiz-engine' ); ?></span>
									<strong class="iaq-banner-text">
										<?php printf( esc_html__( 'Targeted Drill: Re-attempting %d weak questions', 'indianagri-quiz-engine' ), count( $raw_assigned ) ); ?>
									</strong>
								</div>
								<div class="iaq-banner-actions">
									<a href="<?php echo esc_url( add_query_arg( array( 'iaq_quiz_id' => $quiz->id, 'iaq_action' => 'retake' ) ) ); ?>" class="iaq-btn iaq-btn-outline iaq-btn-compact">
										<?php esc_html_e( 'Switch to Full Test', 'indianagri-quiz-engine' ); ?>
									</a>
									<button type="button" class="iaq-btn-start iaq-btn-danger" id="iaq-start-quiz-btn" data-quiz-id="<?php echo esc_attr( $quiz->id ); ?>">
										<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/></svg>
										<span><?php printf( esc_html__( 'Start Mistakes Drill Now (%d Questions)', 'indianagri-quiz-engine' ), count( $raw_assigned ) ); ?></span>
										<svg class="iaq-btn-arrow" width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><line x1="5" y1="12" x2="19" y2="12"/><polyline points="12 5 19 12 12 19"/></svg>
									</button>
								</div>
							</div>
						<?php elseif ( ! empty( $completed_attempt ) ) : ?>
							<div class="iaq-overview-banner iaq-overview-banner--success">
								<div class="iaq-banner-left">
									<span class="iaq-banner-tag iaq-banner-tag--success">
										<?php echo ( ! empty( $completed_attempt->passed ) ) ? esc_html__( 'PASSED', 'indianagri-quiz-engine' ) : esc_html__( 'COMPLETED', 'indianagri-quiz-engine' ); ?>
									</span>
									<strong class="iaq-banner-text">
										<?php printf( esc_html__( 'Previous Score: %s / %s (%s%%)', 'indianagri-quiz-engine' ), esc_html( $completed_attempt->score ), esc_html( $completed_attempt->total_marks ), esc_html( $completed_attempt->percentage ) ); ?>
									</strong>
								</div>
								<div class="iaq-banner-actions">
									<a href="<?php echo esc_url( add_query_arg( array( 'iaq_quiz_id' => $quiz->id, 'iaq_action' => 'view_result', 'attempt_id' => $completed_attempt->id ), remove_query_arg( array( 'iaq_take' ) ) ) ); ?>" class="iaq-btn iaq-btn-outline iaq-btn-compact iaq-btn-view-result">
										<svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/></svg>
										<span><?php esc_html_e( 'View Result & Solutions', 'indianagri-quiz-engine' ); ?></span>
									</a>
									<button type="button" class="iaq-btn-start" id="iaq-start-quiz-btn" data-quiz-id="<?php echo esc_attr( $quiz->id ); ?>">
										<svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M1 4v6h6"/><path d="M3.51 15a9 9 0 1 0 2.13-9.36L1 10"/></svg>
										<span><?php esc_html_e( 'Retake Examination', 'indianagri-quiz-engine' ); ?></span>
										<svg class="iaq-btn-arrow" width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><line x1="5" y1="12" x2="19" y2="12"/><polyline points="12 5 19 12 12 19"/></svg>
									</button>
								</div>
							</div>
						<?php else : ?>
							<div class="iaq-launch-footer">
								<div class="iaq-launch-info">
									<span class="iaq-launch-badge-icon" aria-hidden="true">
										<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/><polyline points="9 12 11 14 15 10"/></svg>
									</span>
									<div class="iaq-launch-copy">
										<strong>
											<?php echo $is_practice_mode ? esc_html__( 'Practice Mode Ready', 'indianagri-quiz-engine' ) : esc_html__( 'CBT Exam Interface Ready', 'indianagri-quiz-engine' ); ?>
										</strong>
										<span>
											<?php
											echo $is_practice_mode
												? esc_html__( 'Instant answer checking, bookmarking & detailed scorecard included.', 'indianagri-quiz-engine' )
												: esc_html__( 'Interactive question palette, live ranking & detailed analysis.', 'indianagri-quiz-engine' );
											?>
										</span>
									</div>
								</div>
								<button type="button" class="iaq-btn-start" id="iaq-start-quiz-btn" data-quiz-id="<?php echo esc_attr( $quiz->id ); ?>">
									<span><?php esc_html_e( 'Start Examination Now', 'indianagri-quiz-engine' ); ?></span>
									<svg class="iaq-btn-arrow" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><line x1="5" y1="12" x2="19" y2="12"/><polyline points="12 5 19 12 12 19"/></svg>
								</button>
							</div>
						<?php endif; ?>
					</div>
				<?php endif; ?>
			<?php endif; ?>
		</div>
	</div>
</div>
