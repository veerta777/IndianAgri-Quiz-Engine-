<?php
/**
 * Frontend: Course Creation & Learning Portal Template ([iaq_courses]).
 * Independent IndianAgriExam green-and-white Poppins interface.
 *
 * @package IndianAgri_Quiz_Engine
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$view    = isset( $view ) ? $view : 'catalog';
$user_id = get_current_user_id();
?>

<div class="iaq-crs-wrap" id="iaq-courses-portal">

<?php
// =============================================================================
// VIEW 1: COURSE CATALOG
// =============================================================================
if ( 'catalog' === $view ) :
	global $post;
	$search_val       = isset( $_GET['crs_search'] ) ? sanitize_text_field( wp_unslash( $_GET['crs_search'] ) ) : '';
	$in_dash_ctx      = ( isset( $_GET['iaq_tab'] ) && 'courses' === $_GET['iaq_tab'] ) || ( is_object( $post ) && ! empty( $post->post_content ) && function_exists( 'has_shortcode' ) && has_shortcode( $post->post_content, 'iaq_student_dashboard' ) );
	$catalog_cats     = array();
	foreach ( $courses as $cc ) {
		if ( ! empty( $cc->category ) && ! in_array( $cc->category, $catalog_cats, true ) ) {
			$catalog_cats[] = $cc->category;
		}
	}
	?>
	<div class="iaq-crs-banner">
		<div>
			<span class="iaq-crs-kicker"><?php esc_html_e( 'IndianAgriExam Structured Learning', 'indianagri-quiz-engine' ); ?></span>
			<h1 class="iaq-crs-title"><?php esc_html_e( 'Agricultural Courses & Study Programs', 'indianagri-quiz-engine' ); ?></h1>
			<p class="iaq-crs-sub"><?php esc_html_e( 'Explore subject-wise structured courses with rich study notes, diagrams, PDFs, lectures, and integrated topic MCQs.', 'indianagri-quiz-engine' ); ?></p>
		</div>
		<form method="get" action="" class="iaq-crs-search-form">
			<?php if ( isset( $_GET['page'] ) ) : ?>
				<input type="hidden" name="page" value="<?php echo esc_attr( sanitize_key( $_GET['page'] ) ); ?>">
			<?php endif; ?>
			<?php if ( $in_dash_ctx ) : ?>
				<input type="hidden" name="iaq_tab" value="courses">
			<?php endif; ?>
			<input type="search" name="crs_search" value="<?php echo esc_attr( $search_val ); ?>" class="iaq-crs-input" placeholder="<?php esc_attr_e( 'Search courses or codes...', 'indianagri-quiz-engine' ); ?>">
			<button type="submit" class="iaq-crs-btn iaq-crs-btn-primary"><?php esc_html_e( 'Search', 'indianagri-quiz-engine' ); ?></button>
			<?php
			if ( class_exists( 'IAQ_Frontend' ) && method_exists( 'IAQ_Frontend', 'render_display_mode_switcher' ) ) {
				echo IAQ_Frontend::render_display_mode_switcher();
			}
			?>
		</form>
	</div>

	<?php if ( count( $catalog_cats ) > 1 ) : ?>
		<div class="iaq-crs-cat-pills">
			<button type="button" class="iaq-crs-cat-pill is-active" data-cat="all"><?php esc_html_e( 'All Courses', 'indianagri-quiz-engine' ); ?></button>
			<?php foreach ( $catalog_cats as $cat_name ) : ?>
				<button type="button" class="iaq-crs-cat-pill" data-cat="<?php echo esc_attr( $cat_name ); ?>"><?php echo esc_html( $cat_name ); ?></button>
			<?php endforeach; ?>
		</div>
	<?php endif; ?>

	<?php if ( empty( $courses ) ) : ?>
		<div class="iaq-crs-lock-card">
			<h3><?php esc_html_e( 'No Published Courses Yet', 'indianagri-quiz-engine' ); ?></h3>
			<p class="iaq-crs-sub"><?php esc_html_e( 'Structured courses will appear here as soon as they are published.', 'indianagri-quiz-engine' ); ?></p>
		</div>
	<?php else : ?>
		<div class="iaq-crs-grid">
			<?php foreach ( $courses as $c ) :
				$c_curr  = $user_id > 0 ? IAQ_Courses::get_course_curriculum( (int) $c->id, $user_id, true ) : array( 'stats' => array() );
				$c_pct   = isset( $c_curr['stats']['progress_pct'] ) ? (int) $c_curr['stats']['progress_pct'] : 0;
				$c_last  = isset( $c_curr['stats']['last_accessed_topic'] ) ? (int) $c_curr['stats']['last_accessed_topic'] : 0;
				$c_url   = IAQ_Courses::get_url( 'course', array( 'course_id' => $c->id ) );
				$c_is_done = ( $user_id > 0 && (int) $c->topics_count > 0 && $c_pct >= 100 );
			?>
				<div class="iaq-crs-card" data-course-cat="<?php echo esc_attr( $c->category ?? '' ); ?>">
					<div class="iaq-crs-thumb">
						<?php if ( ! empty( $c->thumbnail_url ) ) : ?>
							<img src="<?php echo esc_url( $c->thumbnail_url ); ?>" alt="<?php echo esc_attr( $c->title ); ?>" loading="lazy">
						<?php else : ?>
							<div style="text-align:center;padding:18px;">
								<svg width="48" height="48" viewBox="0 0 24 24" fill="none" stroke="#08783f" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><path d="M22 10v6M2 10l10-5 10 5-10 5z"/><path d="M6 12v5c3 3 9 3 12 0v-5"/></svg>
								<?php if ( ! empty( $c->code ) ) : ?>
									<div style="font-size:11px;font-weight:700;color:#08783f;margin-top:4px;letter-spacing:0.04em;"><?php echo esc_html( $c->code ); ?></div>
								<?php endif; ?>
							</div>
						<?php endif; ?>
					</div>
					<div class="iaq-crs-card-body">
						<div class="iaq-crs-pills">
							<span class="iaq-crs-badge <?php echo 'free' === $c->access_type ? 'iaq-crs-badge-green' : 'iaq-crs-badge-amber'; ?>">
								<?php echo 'free' === $c->access_type ? esc_html__( 'Free Course', 'indianagri-quiz-engine' ) : esc_html__( 'Membership', 'indianagri-quiz-engine' ); ?>
							</span>
							<?php if ( $c_is_done ) : ?>
								<span class="iaq-crs-badge iaq-crs-badge-green">&#10003; <?php esc_html_e( 'Completed', 'indianagri-quiz-engine' ); ?></span>
							<?php endif; ?>
							<?php if ( ! empty( $c->category ) ) : ?>
								<span class="iaq-crs-badge iaq-crs-badge-slate"><?php echo esc_html( $c->category ); ?></span>
							<?php endif; ?>
						</div>
						<h2 class="iaq-crs-card-title"><?php echo esc_html( $c->title ); ?></h2>
						<div class="iaq-crs-card-meta">
							<?php
							if ( (int) $c->semesters_count > 1 ) {
								printf( esc_html__( '%1$d Semesters • %2$d Subjects • %3$d Lessons', 'indianagri-quiz-engine' ), (int) $c->semesters_count, (int) $c->subjects_count, (int) $c->topics_count );
							} else {
								printf( esc_html__( '%1$d Subjects • %2$d Lessons', 'indianagri-quiz-engine' ), (int) $c->subjects_count, (int) $c->topics_count );
							}
							?>
							<?php if ( ! empty( $c->duration ) ) echo ' &bull; ' . esc_html( $c->duration ); ?>
						</div>
						<?php if ( ! empty( $c->instructor ) ) : ?>
							<div style="font-size:11.5px;color:#64748b;margin-bottom:12px;">
								<?php esc_html_e( 'By', 'indianagri-quiz-engine' ); ?> <strong><?php echo esc_html( $c->instructor ); ?></strong>
							</div>
						<?php endif; ?>
						<?php if ( $user_id > 0 && (int) $c->topics_count > 0 ) : ?>
							<div style="margin-bottom:14px;">
								<div style="display:flex;justify-content:space-between;font-size:11.5px;margin-bottom:4px;font-weight:600;color:#08783f;">
									<span><?php esc_html_e( 'Your Progress', 'indianagri-quiz-engine' ); ?></span>
									<span><?php echo esc_html( $c_pct ); ?>%</span>
								</div>
								<div class="iaq-crs-progress-bar"><div class="iaq-crs-progress-fill" style="width:<?php echo esc_attr( $c_pct ); ?>%;"></div></div>
							</div>
						<?php endif; ?>
						<div style="margin-top:auto;">
							<a href="<?php echo esc_url( $c_url ); ?>" class="iaq-crs-btn iaq-crs-btn-primary" style="width:100%;">
								<?php echo $c_last > 0 ? esc_html__( 'Continue Learning →', 'indianagri-quiz-engine' ) : esc_html__( 'Explore Course →', 'indianagri-quiz-engine' ); ?>
							</a>
						</div>
					</div>
				</div>
			<?php endforeach; ?>
		</div>
	<?php endif; ?>

<?php
// =============================================================================
// VIEW 2: COURSE DETAIL & CURRICULUM OVERVIEW (SCREENSHOT 4 ARCHITECTURE)
// =============================================================================
elseif ( 'course' === $view && ! empty( $course ) ) :
	$stats         = isset( $curriculum['stats'] ) ? $curriculum['stats'] : array();
	$semesters     = isset( $curriculum['semesters'] ) ? $curriculum['semesters'] : array();
	$last_topic_id = ! empty( $stats['last_accessed_topic'] ) ? (int) $stats['last_accessed_topic'] : 0;
	$first_topic_id = 0;
	$subjects_count = 0;
	foreach ( $semesters as $sm ) {
		$subjects_count += count( $sm->subjects );
		foreach ( $sm->subjects as $sb ) {
			foreach ( $sb->units as $un ) {
				if ( ! $first_topic_id && ! empty( $un->topics ) ) {
					$first_topic_id = (int) $un->topics[0]->id;
				}
			}
		}
	}
	$resume_topic_id = $last_topic_id > 0 ? $last_topic_id : $first_topic_id;
	$objectives      = ! empty( $course->learning_objectives ) ? array_filter( array_map( 'trim', explode( "\n", $course->learning_objectives ) ) ) : array();
	$total_topics    = (int) ( $stats['total_topics'] ?? 0 );
	$done_topics     = (int) ( $stats['completed_topics'] ?? 0 );
	$prog_pct        = (int) ( $stats['progress_pct'] ?? 0 );
	$has_multi_sem   = count( $semesters ) > 1 || ( 1 === count( $semesters ) && 'Main Curriculum' !== $semesters[0]->title );
	$fb_summary      = method_exists( 'IAQ_Courses_Frontend', 'get_course_feedback' )
		? IAQ_Courses_Frontend::get_course_feedback( (int) $course->id )
		: array( 'items' => array(), 'count' => 0, 'average' => 0 );
	$user_fb         = null;
	if ( $user_id > 0 && ! empty( $fb_summary['items'] ) ) {
		foreach ( $fb_summary['items'] as $fb_item ) {
			if ( (int) ( $fb_item['user_id'] ?? 0 ) === (int) $user_id ) {
				$user_fb = $fb_item;
				break;
			}
		}
	}
	?>
	<div class="iaq-crs-breadcrumbs">
		<a href="<?php echo esc_url( IAQ_Courses::get_url( 'catalog' ) ); ?>">&larr; <?php esc_html_e( 'All Courses', 'indianagri-quiz-engine' ); ?></a>
		<span>&rsaquo;</span>
		<span><?php echo esc_html( $course->title ); ?></span>
	</div>

	<section class="iaq-crs-ov-hero-card">
		<div class="iaq-crs-ov-hero-left">
			<div class="iaq-crs-pills" style="margin-bottom:10px;">
				<?php if ( ! empty( $course->category ) ) : ?>
					<span class="iaq-crs-badge iaq-crs-badge-green"><?php echo esc_html( $course->category ); ?></span>
				<?php endif; ?>
				<?php if ( ! empty( $course->code ) ) : ?>
					<span class="iaq-crs-badge iaq-crs-badge-slate"><?php echo esc_html( $course->code ); ?></span>
				<?php endif; ?>
				<span class="iaq-crs-badge iaq-crs-badge-outline"><?php echo 'free' === $course->access_type ? esc_html__( 'Free Access', 'indianagri-quiz-engine' ) : esc_html__( 'Membership Course', 'indianagri-quiz-engine' ); ?></span>
			</div>

			<h1 class="iaq-crs-ov-title"><?php echo esc_html( $course->title ); ?></h1>

			<div class="iaq-crs-ov-meta-line">
				<?php if ( ! empty( $course->instructor ) ) : ?>
					<span class="iaq-crs-ov-by-inline">
						<span class="iaq-crs-ov-by-dot"><?php echo esc_html( strtoupper( substr( $course->instructor, 0, 1 ) ) ); ?></span>
						<span><?php printf( esc_html__( 'By %s', 'indianagri-quiz-engine' ), esc_html( $course->instructor ) ); ?></span>
					</span>
				<?php endif; ?>
				<?php if ( ! empty( $course->duration ) ) : ?>
					<span>&bull; <?php echo esc_html( $course->duration ); ?></span>
				<?php endif; ?>
			</div>

			<div class="iaq-crs-ov-stats-row">
				<div class="iaq-crs-ov-stat-pill">
					<svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M4 19.5A2.5 2.5 0 0 1 6.5 17H20"/><path d="M6.5 2H20v20H6.5A2.5 2.5 0 0 1 4 19.5v-15A2.5 2.5 0 0 1 6.5 2z"/></svg>
					<strong><?php echo esc_html( $subjects_count ); ?></strong>
					<span><?php echo 1 === $subjects_count ? esc_html__( 'Subject', 'indianagri-quiz-engine' ) : esc_html__( 'Subjects', 'indianagri-quiz-engine' ); ?></span>
				</div>
				<div class="iaq-crs-ov-stat-pill">
					<svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/></svg>
					<strong><?php echo esc_html( $total_topics ); ?></strong>
					<span><?php echo 1 === $total_topics ? esc_html__( 'Chapter', 'indianagri-quiz-engine' ) : esc_html__( 'Chapters', 'indianagri-quiz-engine' ); ?></span>
				</div>
				<div class="iaq-crs-ov-stat-pill">
					<svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="22 12 18 12 15 21 9 3 6 12 2 12"/></svg>
					<strong><?php echo esc_html( $prog_pct ); ?>%</strong>
					<span><?php esc_html_e( 'Done', 'indianagri-quiz-engine' ); ?></span>
				</div>
			</div>

			<div class="iaq-crs-ov-hero-actions">
				<?php if ( $resume_topic_id > 0 ) : ?>
					<a href="<?php echo esc_url( IAQ_Courses::get_url( 'topic', array( 'course_id' => $course->id, 'topic_id' => $resume_topic_id ) ) ); ?>" class="iaq-crs-btn iaq-crs-btn-primary iaq-crs-ov-cta-btn">
						<?php echo $last_topic_id > 0 ? esc_html__( 'Continue Learning', 'indianagri-quiz-engine' ) : esc_html__( 'Start Learning', 'indianagri-quiz-engine' ); ?> &rarr;
					</a>
				<?php endif; ?>
				<a href="#iaq-crs-content-section" class="iaq-crs-btn iaq-crs-btn-outline iaq-crs-ov-sec-btn">
					<?php esc_html_e( 'View Syllabus', 'indianagri-quiz-engine' ); ?>
				</a>
			</div>
		</div>

		<div class="iaq-crs-ov-hero-right">
			<div class="iaq-crs-ov-hero-img">
				<?php if ( ! empty( $course->thumbnail_url ) ) : ?>
					<img src="<?php echo esc_url( $course->thumbnail_url ); ?>" alt="<?php echo esc_attr( $course->title ); ?>">
				<?php else : ?>
					<svg width="64" height="64" viewBox="0 0 24 24" fill="none" stroke="#08783f" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"><path d="M22 10v6M2 10l10-5 10 5-10 5z"/><path d="M6 12v5c3 3 9 3 12 0v-5"/></svg>
				<?php endif; ?>
			</div>
		</div>
	</section>

	<div class="iaq-crs-ov-grid">
		<!-- Left Main Column (Tabs, About, Course Content Accordions) -->
		<div class="iaq-crs-ov-main">
			<div class="iaq-crs-ov-tabs">
				<button type="button" class="iaq-crs-ov-tab is-active" data-target="#iaq-crs-about-section">
					<svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"/><line x1="12" y1="16" x2="12" y2="12"/><line x1="12" y1="8" x2="12.01" y2="8"/></svg>
					<?php esc_html_e( 'Course Info', 'indianagri-quiz-engine' ); ?>
				</button>
				<button type="button" class="iaq-crs-ov-tab" data-target="#iaq-crs-content-section">
					<svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="8" y1="6" x2="21" y2="6"/><line x1="8" y1="12" x2="21" y2="12"/><line x1="8" y1="18" x2="21" y2="18"/><line x1="3" y1="6" x2="3.01" y2="6"/><line x1="3" y1="12" x2="3.01" y2="12"/><line x1="3" y1="18" x2="3.01" y2="18"/></svg>
					<?php esc_html_e( 'Course Content', 'indianagri-quiz-engine' ); ?>
					<span class="iaq-crs-ov-tab-count"><?php echo esc_html( $total_topics ); ?></span>
				</button>
				<button type="button" class="iaq-crs-ov-tab" data-target="#iaq-crs-feedback-section">
					<svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/></svg>
					<?php esc_html_e( 'Feedback', 'indianagri-quiz-engine' ); ?>
					<span class="iaq-crs-ov-tab-count iaq-crs-fb-tab-count"><?php echo esc_html( (int) $fb_summary['count'] ); ?></span>
				</button>
			</div>

			<?php if ( ! empty( $course->description ) || ! empty( $objectives ) ) : ?>
				<div class="iaq-crs-about-box iaq-crs-ov-card iaq-crs-info-premium" id="iaq-crs-about-section">
					<?php if ( ! empty( $course->description ) ) :
						$desc_plain  = wp_strip_all_tags( $course->description );
						$word_count  = str_word_count( $desc_plain );
						$read_mins   = max( 1, (int) ceil( $word_count / 180 ) );
						$has_rich    = (bool) preg_match( '/<(table|ul|ol|h[2-4])\b/i', $course->description );
						$is_long     = ( strlen( $desc_plain ) > 420 ) || $has_rich;
					?>
						<div class="iaq-crs-info-head">
							<div class="iaq-crs-ov-section-head" style="margin-bottom:0;">
								<span class="iaq-crs-ov-section-icon iaq-crs-info-icon">
									<svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M2 3h6a4 4 0 0 1 4 4v14a3 3 0 0 0-3-3H2z"/><path d="M22 3h-6a4 4 0 0 0-4 4v14a3 3 0 0 1 3-3h7z"/></svg>
								</span>
								<div>
									<h3><?php esc_html_e( 'Course Info & Overview', 'indianagri-quiz-engine' ); ?></h3>
									<span class="iaq-crs-info-sub"><?php esc_html_e( 'Complete syllabus highlights, structure & study guidance', 'indianagri-quiz-engine' ); ?></span>
								</div>
							</div>
							<span class="iaq-crs-info-read-pill">
								<svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/></svg>
								<?php printf( esc_html__( '%d min read', 'indianagri-quiz-engine' ), $read_mins ); ?>
							</span>
						</div>

						<div class="iaq-crs-sub iaq-crs-about-clamp <?php echo $is_long ? 'is-clamped' : ''; ?>" id="iaq-crs-about-body">
							<?php echo wp_kses_post( wpautop( $course->description ) ); ?>
						</div>

						<?php if ( $is_long ) : ?>
							<div class="iaq-crs-show-more-wrap">
								<button type="button" class="iaq-crs-show-more-btn" id="iaq-crs-show-more-btn" data-iaq-about-toggle="1" aria-expanded="false" aria-controls="iaq-crs-about-body" data-more-label="<?php esc_attr_e( 'Show More Details', 'indianagri-quiz-engine' ); ?>" data-less-label="<?php esc_attr_e( 'Show Less', 'indianagri-quiz-engine' ); ?>">
									<span class="iaq-crs-sm-label"><?php esc_html_e( 'Show More Details', 'indianagri-quiz-engine' ); ?></span>
									<svg class="iaq-crs-sm-chevron" width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="6 9 12 15 18 9"/></svg>
								</button>
							</div>
						<?php endif; ?>
					<?php endif; ?>

					<?php if ( ! empty( $objectives ) ) : ?>
						<div class="iaq-crs-exam-points-box iaq-crs-ov-learn-box">
							<strong class="iaq-crs-ov-learn-title"><?php esc_html_e( 'What You Will Learn', 'indianagri-quiz-engine' ); ?></strong>
							<ul class="iaq-crs-ov-learn-list">
								<?php foreach ( $objectives as $obj ) : ?>
									<li>
										<span class="iaq-crs-ov-learn-check">&#10003;</span>
										<span><?php echo esc_html( $obj ); ?></span>
									</li>
								<?php endforeach; ?>
							</ul>
						</div>
					<?php endif; ?>
				</div>
			<?php endif; ?>

			<div id="iaq-crs-content-section" class="iaq-crs-content-wrap">
				<div class="iaq-crs-content-toolbar">
					<div class="iaq-crs-ov-section-head" style="margin-bottom:0;">
						<span class="iaq-crs-ov-section-icon">
							<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M4 19.5A2.5 2.5 0 0 1 6.5 17H20"/><path d="M6.5 2H20v20H6.5A2.5 2.5 0 0 1 4 19.5v-15A2.5 2.5 0 0 1 6.5 2z"/></svg>
						</span>
						<h3><?php esc_html_e( 'Course Content', 'indianagri-quiz-engine' ); ?></h3>
						<span class="iaq-crs-badge iaq-crs-badge-green" style="margin-left:4px;"><?php printf( esc_html__( '%1$d Subjects &bull; %2$d Chapters', 'indianagri-quiz-engine' ), $subjects_count, $total_topics ); ?></span>
					</div>
					<div class="iaq-crs-content-tools">
						<input type="search" id="iaq-crs-overview-search" class="iaq-crs-lesson-search" placeholder="<?php esc_attr_e( 'Search chapters or topics...', 'indianagri-quiz-engine' ); ?>">
						<button type="button" class="iaq-crs-btn iaq-crs-btn-outline iaq-crs-btn-sm iaq-crs-ov-expand-all"><?php esc_html_e( 'Expand All', 'indianagri-quiz-engine' ); ?></button>
					</div>
				</div>

				<?php if ( ! empty( $semesters ) ) : ?>
					<?php if ( $has_multi_sem ) : ?>
						<div class="iaq-crs-sem-tabs">
							<?php foreach ( $semesters as $idx => $sem ) : ?>
								<button type="button" class="iaq-crs-sem-tab <?php echo 0 === $idx ? 'is-active' : ''; ?>" data-semester-id="<?php echo esc_attr( $sem->id ); ?>">
									<?php echo esc_html( $sem->title ); ?> (<?php echo esc_html( (int) $sem->progress_pct ); ?>%)
								</button>
							<?php endforeach; ?>
						</div>
					<?php endif; ?>

					<?php foreach ( $semesters as $idx => $sem ) : ?>
						<div class="iaq-crs-sem-panel" data-semester-panel="<?php echo esc_attr( $sem->id ); ?>" style="<?php echo ( ! $has_multi_sem || 0 === $idx ) ? '' : 'display:none;'; ?>">
							<?php if ( empty( $sem->subjects ) ) : ?>
								<div class="iaq-crs-lock-card"><p><?php esc_html_e( 'Subjects for this curriculum will be published soon.', 'indianagri-quiz-engine' ); ?></p></div>
							<?php else : ?>
								<?php foreach ( $sem->subjects as $s_idx => $subj ) :
									$has_explicit_units = count( $subj->units ) > 1 || ( 1 === count( $subj->units ) && 'Chapters & Lessons' !== $subj->units[0]->title );
									$subj_total         = (int) $subj->total_topics;
									$subj_done          = (int) $subj->completed_count;
									$subj_pct           = $subj_total > 0 ? (int) round( ( $subj_done / $subj_total ) * 100 ) : 0;
								?>
									<div class="iaq-crs-acc-card <?php echo $s_idx > 0 ? 'is-collapsed' : ''; ?>">
										<div class="iaq-crs-acc-head">
											<span class="iaq-crs-acc-left">
												<span class="iaq-crs-acc-idx"><?php echo esc_html( sprintf( '%02d', $s_idx + 1 ) ); ?></span>
												<span class="iaq-crs-acc-title"><?php echo esc_html( $subj->title ); ?></span>
											</span>
											<span class="iaq-crs-acc-right">
												<span class="iaq-crs-acc-mini-prog" aria-hidden="true">
													<span class="iaq-crs-acc-mini-fill" style="width:<?php echo esc_attr( $subj_pct ); ?>%;"></span>
												</span>
												<span class="iaq-crs-acc-count"><?php printf( esc_html__( '%1$d/%2$d', 'indianagri-quiz-engine' ), $subj_done, $subj_total ); ?></span>
												<?php if ( $subj_total > 0 && $subj_done >= $subj_total ) : ?>
													<span class="iaq-crs-badge iaq-crs-badge-green">&#10003;</span>
												<?php endif; ?>
												<span class="iaq-crs-acc-chevron" aria-hidden="true">
													<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><polyline points="6 9 12 15 18 9"/></svg>
												</span>
											</span>
										</div>
										<div class="iaq-crs-acc-body">
											<?php $chap_num = 0; ?>
											<?php foreach ( $subj->units as $unit ) : ?>
												<?php if ( $has_explicit_units ) : ?>
													<div class="iaq-crs-acc-unit-lbl"><?php echo esc_html( $unit->title ); ?></div>
												<?php endif; ?>
												<?php foreach ( $unit->topics as $tp ) :
													$chap_num++;
													$tp_url       = IAQ_Courses::get_url( 'topic', array( 'course_id' => $course->id, 'topic_id' => $tp->id ) );
													$tp_access    = IAQ_Courses::check_course_access( $user_id, $course, $tp );
													$is_quiz_only = ! empty( $tp->quizzes ) && empty( $tp->study_notes );
												?>
													<a href="<?php echo esc_url( $tp_url ); ?>" class="iaq-crs-acc-row">
														<span class="iaq-crs-acc-row-left">
															<span class="iaq-crs-acc-num"><?php echo esc_html( sprintf( '%02d', $chap_num ) ); ?></span>
															<?php if ( $is_quiz_only ) : ?>
																<svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="flex-shrink:0;color:#08783f;"><circle cx="12" cy="12" r="10"/><path d="M9.09 9a3 3 0 0 1 5.83 1c0 2-3 3-3 3"/><line x1="12" y1="17" x2="12.01" y2="17"/></svg>
															<?php else : ?>
																<svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="flex-shrink:0;color:#64748b;"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/><line x1="16" y1="13" x2="8" y2="13"/><line x1="16" y1="17" x2="8" y2="17"/></svg>
															<?php endif; ?>
															<span class="iaq-crs-acc-row-title"><?php echo esc_html( $tp->title ); ?></span>
														</span>
														<span class="iaq-crs-acc-row-right">
															<?php if ( ! empty( $tp->youtube_url ) || ! empty( $tp->video_url ) ) : ?>
																<span class="iaq-crs-res-tag">Video</span>
															<?php endif; ?>
															<?php if ( ! empty( $tp->pdf_url ) ) : ?>
																<span class="iaq-crs-res-tag">PDF</span>
															<?php endif; ?>
															<?php if ( ! empty( $tp->is_free_preview ) ) : ?>
																<span class="iaq-crs-badge iaq-crs-badge-green"><?php esc_html_e( 'Free Preview', 'indianagri-quiz-engine' ); ?></span>
															<?php endif; ?>
															<?php if ( ! empty( $tp->quizzes ) ) : ?>
																<span class="iaq-crs-badge iaq-crs-badge-slate"><?php printf( esc_html__( '%d MCQ', 'indianagri-quiz-engine' ), count( $tp->quizzes ) ); ?></span>
															<?php endif; ?>
															<?php if ( ! empty( $tp->is_completed ) ) : ?>
																<span class="iaq-crs-acc-done-dot" title="<?php esc_attr_e( 'Completed', 'indianagri-quiz-engine' ); ?>">&#10003;</span>
															<?php elseif ( empty( $tp_access['allowed'] ) ) : ?>
																<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="#94a3b8" stroke-width="2"><rect x="3" y="11" width="18" height="11" rx="2" ry="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/></svg>
															<?php else : ?>
																<span class="iaq-crs-acc-arrow" aria-hidden="true">&rarr;</span>
															<?php endif; ?>
														</span>
													</a>
												<?php endforeach; ?>
											<?php endforeach; ?>
										</div>
									</div>
								<?php endforeach; ?>
							<?php endif; ?>
						</div>
					<?php endforeach; ?>
				<?php endif; ?>
			</div>

			<!-- Student Feedback & Reviews Card -->
			<section class="iaq-crs-ov-card iaq-crs-fb-card" id="iaq-crs-feedback-section">
				<div class="iaq-crs-fb-head">
					<div class="iaq-crs-ov-section-head" style="margin-bottom:0;">
						<span class="iaq-crs-ov-section-icon">
							<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/></svg>
						</span>
						<div>
							<h3><?php esc_html_e( 'Student Feedback & Reviews', 'indianagri-quiz-engine' ); ?></h3>
							<p class="iaq-crs-fb-subtitle"><?php esc_html_e( 'Share your thoughts, suggestions, or report any error in this course.', 'indianagri-quiz-engine' ); ?></p>
						</div>
					</div>
					<div class="iaq-crs-fb-avg-badge" id="iaq-crs-fb-avg-badge">
						<span class="iaq-crs-fb-avg-star">&#9733;</span>
						<strong id="iaq-crs-fb-avg-num"><?php echo $fb_summary['count'] > 0 ? esc_html( number_format( (float) $fb_summary['average'], 1 ) ) : '—'; ?></strong>
						<span id="iaq-crs-fb-avg-count">(<?php echo esc_html( (int) $fb_summary['count'] ); ?>)</span>
					</div>
				</div>

				<?php if ( $user_id > 0 ) :
					$init_rating  = $user_fb ? (int) ( $user_fb['rating'] ?? 0 ) : 0;
					$init_comment = $user_fb ? (string) ( $user_fb['comment'] ?? '' ) : '';
				?>
					<form class="iaq-crs-fb-form" id="iaq-crs-fb-form" data-course-id="<?php echo esc_attr( $course->id ); ?>">
						<div class="iaq-crs-fb-rating-row">
							<span class="iaq-crs-fb-lbl"><?php esc_html_e( 'Your Rating', 'indianagri-quiz-engine' ); ?></span>
							<div class="iaq-crs-fb-stars" role="radiogroup" aria-label="<?php esc_attr_e( 'Rate this course', 'indianagri-quiz-engine' ); ?>">
								<?php for ( $st = 1; $st <= 5; $st++ ) : ?>
									<button type="button" class="iaq-crs-fb-star <?php echo $st <= $init_rating ? 'is-active' : ''; ?>" data-value="<?php echo esc_attr( $st ); ?>" aria-label="<?php printf( esc_attr__( '%d out of 5 stars', 'indianagri-quiz-engine' ), $st ); ?>">&#9733;</button>
								<?php endfor; ?>
							</div>
							<span class="iaq-crs-fb-rating-text" id="iaq-crs-fb-rating-text"><?php echo $init_rating > 0 ? esc_html( $init_rating . '/5' ) : esc_html__( 'Select stars', 'indianagri-quiz-engine' ); ?></span>
							<input type="hidden" name="rating" id="iaq-crs-fb-rating" value="<?php echo esc_attr( $init_rating ); ?>">
						</div>

						<textarea name="comment" id="iaq-crs-fb-comment" class="iaq-crs-fb-textarea" rows="3" maxlength="1000" placeholder="<?php esc_attr_e( 'Write your feedback about the course content, notes, or syllabus...', 'indianagri-quiz-engine' ); ?>"><?php echo esc_textarea( $init_comment ); ?></textarea>

						<div class="iaq-crs-fb-actions">
							<span class="iaq-crs-fb-msg" id="iaq-crs-fb-msg" role="status" aria-live="polite"></span>
							<button type="submit" class="iaq-crs-btn iaq-crs-btn-primary iaq-crs-fb-submit" id="iaq-crs-fb-submit">
								<?php echo $user_fb ? esc_html__( 'Update Feedback', 'indianagri-quiz-engine' ) : esc_html__( 'Submit Feedback', 'indianagri-quiz-engine' ); ?>
							</button>
						</div>
					</form>
				<?php else : ?>
					<div class="iaq-crs-fb-login-note">
						<?php esc_html_e( 'Please sign in to submit your rating and feedback for this course.', 'indianagri-quiz-engine' ); ?>
					</div>
				<?php endif; ?>

				<div class="iaq-crs-fb-list" id="iaq-crs-fb-list">
					<?php if ( empty( $fb_summary['items'] ) ) : ?>
						<div class="iaq-crs-fb-empty"><?php esc_html_e( 'No reviews yet. Be the first student to share feedback!', 'indianagri-quiz-engine' ); ?></div>
					<?php else : ?>
						<?php foreach ( array_slice( $fb_summary['items'], 0, 10 ) as $fb ) :
							$fb_name   = ! empty( $fb['name'] ) ? $fb['name'] : __( 'Student', 'indianagri-quiz-engine' );
							$fb_rating = max( 1, min( 5, (int) ( $fb['rating'] ?? 5 ) ) );
							$fb_date   = ! empty( $fb['date'] ) ? $fb['date'] : ( ! empty( $fb['time'] ) ? wp_date( 'M j, Y', (int) $fb['time'] ) : '' );
						?>
							<div class="iaq-crs-fb-item">
								<div class="iaq-crs-fb-item-top">
									<div class="iaq-crs-fb-author">
										<span class="iaq-crs-fb-avatar"><?php echo esc_html( strtoupper( substr( $fb_name, 0, 1 ) ) ); ?></span>
										<div>
											<strong class="iaq-crs-fb-name"><?php echo esc_html( $fb_name ); ?></strong>
											<?php if ( $fb_date ) : ?>
												<span class="iaq-crs-fb-date"><?php echo esc_html( $fb_date ); ?></span>
											<?php endif; ?>
										</div>
									</div>
									<div class="iaq-crs-fb-item-stars" aria-label="<?php printf( esc_attr__( '%d out of 5 stars', 'indianagri-quiz-engine' ), $fb_rating ); ?>">
										<?php echo str_repeat( '&#9733;', $fb_rating ); ?><span class="is-dim"><?php echo str_repeat( '&#9733;', 5 - $fb_rating ); ?></span>
									</div>
								</div>
								<p class="iaq-crs-fb-text"><?php echo esc_html( $fb['comment'] ?? '' ); ?></p>
							</div>
						<?php endforeach; ?>
					<?php endif; ?>
				</div>
			</section>
		</div>

		<!-- Right Sticky Sidebar (Course Progress Card + Metadata + Instructor Box) -->
		<aside class="iaq-crs-ov-sidebar">
			<div class="iaq-crs-ov-box iaq-crs-ov-prog-card">
				<div class="iaq-crs-ov-prog-top">
					<div>
						<div class="iaq-crs-ov-prog-label"><?php esc_html_e( 'Course Progress', 'indianagri-quiz-engine' ); ?></div>
						<div class="iaq-crs-ov-prog-sub"><?php printf( esc_html__( '%1$d of %2$d chapters', 'indianagri-quiz-engine' ), $done_topics, $total_topics ); ?></div>
					</div>
					<div class="iaq-crs-ov-prog-pct"><?php echo esc_html( $prog_pct ); ?>%</div>
				</div>
				<div class="iaq-crs-progress-bar iaq-crs-ov-prog-bar">
					<div class="iaq-crs-progress-fill" style="width:<?php echo esc_attr( $prog_pct ); ?>%;"></div>
				</div>

				<?php if ( $resume_topic_id > 0 ) : ?>
					<a href="<?php echo esc_url( IAQ_Courses::get_url( 'topic', array( 'course_id' => $course->id, 'topic_id' => $resume_topic_id ) ) ); ?>" class="iaq-crs-btn iaq-crs-btn-primary" style="width:100%;justify-content:center;">
						<?php echo $last_topic_id > 0 ? esc_html__( 'Continue Learning', 'indianagri-quiz-engine' ) : esc_html__( 'Start Learning', 'indianagri-quiz-engine' ); ?> &rarr;
					</a>
				<?php endif; ?>

				<ul class="iaq-crs-ov-meta-list">
					<?php if ( ! empty( $course->category ) ) : ?>
						<li>
							<span class="iaq-crs-ov-meta-ico">
								<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="18" y1="20" x2="18" y2="10"/><line x1="12" y1="20" x2="12" y2="4"/><line x1="6" y1="20" x2="6" y2="14"/></svg>
							</span>
							<span><?php echo esc_html( $course->category ); ?></span>
						</li>
					<?php endif; ?>
					<li>
						<span class="iaq-crs-ov-meta-ico">
							<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M4 19.5A2.5 2.5 0 0 1 6.5 17H20"/><path d="M6.5 2H20v20H6.5A2.5 2.5 0 0 1 4 19.5v-15A2.5 2.5 0 0 1 6.5 2z"/></svg>
						</span>
						<span><?php printf( esc_html__( '%1$d Subjects &bull; %2$d Lessons', 'indianagri-quiz-engine' ), $subjects_count, $total_topics ); ?></span>
					</li>
					<?php if ( ! empty( $course->duration ) ) : ?>
						<li>
							<span class="iaq-crs-ov-meta-ico">
								<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/></svg>
							</span>
							<span><?php echo esc_html( $course->duration ); ?></span>
						</li>
					<?php endif; ?>
					<li>
						<span class="iaq-crs-ov-meta-ico">
							<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/></svg>
						</span>
						<span><?php echo 'free' === $course->access_type ? esc_html__( 'Free Open Access', 'indianagri-quiz-engine' ) : esc_html__( 'Membership Included (1D/2D)', 'indianagri-quiz-engine' ); ?></span>
					</li>
					<?php if ( null !== ( $stats['mcq_accuracy'] ?? null ) ) : ?>
						<li>
							<span class="iaq-crs-ov-meta-ico">
								<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="22 12 18 12 15 21 9 3 6 12 2 12"/></svg>
							</span>
							<span><?php printf( esc_html__( 'MCQ Accuracy: %s%%', 'indianagri-quiz-engine' ), esc_html( $stats['mcq_accuracy'] ) ); ?></span>
						</li>
					<?php endif; ?>
				</ul>
			</div>

			<?php if ( ! empty( $course->instructor ) ) : ?>
				<div class="iaq-crs-ov-box iaq-crs-ov-instructor-card">
					<div class="iaq-crs-ov-instructor-lbl"><?php esc_html_e( 'A course by', 'indianagri-quiz-engine' ); ?></div>
					<div class="iaq-crs-ov-instructor-row">
						<span class="iaq-crs-ov-instructor-avatar">
							<?php echo esc_html( strtoupper( substr( $course->instructor, 0, 1 ) ) ); ?>
						</span>
						<div>
							<strong class="iaq-crs-ov-instructor-name"><?php echo esc_html( $course->instructor ); ?></strong>
							<span class="iaq-crs-ov-instructor-sub"><?php esc_html_e( 'IndianAgriExam Portal', 'indianagri-quiz-engine' ); ?></span>
						</div>
					</div>
				</div>
			<?php endif; ?>
		</aside>
	</div>

<?php
// =============================================================================
// VIEW 3: DISTRACTION-FREE COURSE PLAYER (SCREENSHOT 5 ARCHITECTURE)
// =============================================================================
elseif ( 'topic' === $view && ! empty( $course ) && ! empty( $topic ) ) :
	$stats         = isset( $curriculum['stats'] ) ? $curriculum['stats'] : array();
	$semesters     = isset( $curriculum['semesters'] ) ? $curriculum['semesters'] : array();
	$flat_topics      = array();
	$cur_topic_obj    = $topic;
	$active_subj_title = '';
	foreach ( $semesters as $sm ) {
		foreach ( $sm->subjects as $sb ) {
			foreach ( $sb->units as $un ) {
				foreach ( $un->topics as $ut ) {
					$flat_topics[] = $ut;
					if ( (int) $ut->id === (int) $topic->id ) {
						$cur_topic_obj     = $ut;
						$active_subj_title = $sb->title;
					}
				}
			}
		}
	}
	$prev_topic_id = 0;
	$next_topic_id = 0;
	for ( $i = 0; $i < count( $flat_topics ); $i++ ) {
		if ( (int) $flat_topics[ $i ]->id === (int) $topic->id ) {
			$prev_topic_id = $i > 0 ? (int) $flat_topics[ $i - 1 ]->id : 0;
			$next_topic_id = ( $i + 1 < count( $flat_topics ) ) ? (int) $flat_topics[ $i + 1 ]->id : 0;
			break;
		}
	}
	$is_done         = ! empty( $cur_topic_obj->is_completed );
	$course_back_url = IAQ_Courses::get_url( 'course', array( 'course_id' => $course->id ) );
	$has_multi_sem   = count( $semesters ) > 1 || ( 1 === count( $semesters ) && 'Main Curriculum' !== $semesters[0]->title );
	?>
	<div class="iaq-crs-player-shell">
		<!-- Dark Green Top Player Header Bar (Screenshot 5 Architecture) -->
		<div class="iaq-crs-player-topbar">
			<div class="iaq-crs-player-top-left">
				<button type="button" class="iaq-crs-sidebar-toggle" title="<?php esc_attr_e( 'Toggle Course Content Sidebar', 'indianagri-quiz-engine' ); ?>">
					<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="3" width="18" height="18" rx="2"/><line x1="9" y1="3" x2="9" y2="21"/></svg>
					<span class="iaq-crs-toggle-lbl"><?php esc_html_e( 'Lessons', 'indianagri-quiz-engine' ); ?></span>
				</button>
				<span class="iaq-crs-player-course-name" title="<?php echo esc_attr( $course->title ); ?>"><?php echo esc_html( $course->title ); ?></span>
			</div>
			<div class="iaq-crs-player-top-right">
				<?php
				if ( class_exists( 'IAQ_Frontend' ) && method_exists( 'IAQ_Frontend', 'render_display_mode_switcher' ) ) {
					echo IAQ_Frontend::render_display_mode_switcher();
				}
				?>
				<?php if ( $user_id > 0 && ! empty( $access['allowed'] ) ) :
					$is_bm = method_exists( 'IAQ_Courses', 'is_chapter_bookmarked' ) ? IAQ_Courses::is_chapter_bookmarked( $user_id, (int) $topic->id ) : false;
					?>
					<button type="button"
						id="iaq-crs-bookmark-btn"
						class="iaq-crs-btn iaq-crs-btn-sm"
						style="background:<?php echo $is_bm ? '#fef3c7' : 'rgba(255,255,255,0.16)'; ?>;color:<?php echo $is_bm ? '#92400e' : '#ffffff'; ?>;border-color:<?php echo $is_bm ? '#fcd34d' : 'rgba(255,255,255,0.35)'; ?>;"
						data-topic-id="<?php echo esc_attr( $topic->id ); ?>"
						data-bookmarked="<?php echo $is_bm ? '1' : '0'; ?>">
						<?php echo $is_bm ? '&#9733; ' . esc_html__( 'Bookmarked', 'indianagri-quiz-engine' ) : '&#9734; ' . esc_html__( 'Bookmark', 'indianagri-quiz-engine' ); ?>
					</button>
					<script>
					(function(){
						var btn = document.getElementById('iaq-crs-bookmark-btn');
						if (!btn || !window.iaqCoursesFront) return;
						btn.addEventListener('click', function(){
							var tid = btn.getAttribute('data-topic-id');
							var fd = new FormData();
							fd.append('action', 'iaq_toggle_chapter_bookmark');
							fd.append('nonce', iaqCoursesFront.nonce);
							fd.append('topic_id', tid);
							fetch(iaqCoursesFront.ajaxUrl, { method: 'POST', body: fd, credentials: 'same-origin' })
								.then(function(r){ return r.json(); })
								.then(function(res){
									if (!res || !res.success) return;
									var bm = !!res.data.is_bookmarked;
									btn.setAttribute('data-bookmarked', bm ? '1' : '0');
									btn.innerHTML = bm ? '&#9733; Bookmarked' : '&#9734; Bookmark';
									btn.style.background = bm ? '#fef3c7' : 'rgba(255,255,255,0.16)';
									btn.style.color = bm ? '#92400e' : '#ffffff';
									btn.style.borderColor = bm ? '#fcd34d' : 'rgba(255,255,255,0.35)';
								});
						});
					})();
					</script>
					<form method="post" action="" style="margin:0;">
						<?php wp_nonce_field( 'iaq_course_topic_complete_nonce' ); ?>
						<input type="hidden" name="topic_id" value="<?php echo esc_attr( $topic->id ); ?>">
						<input type="hidden" name="completed_state" value="<?php echo $is_done ? '0' : '1'; ?>">
						<button type="submit"
							name="iaq_mark_topic_toggle"
							class="iaq-crs-btn iaq-crs-btn-sm iaq-crs-complete-btn"
							style="background:rgba(255,255,255,0.16);color:#ffffff;border-color:rgba(255,255,255,0.35);"
							data-topic-id="<?php echo esc_attr( $topic->id ); ?>"
							data-next-state="<?php echo $is_done ? '0' : '1'; ?>"
							data-done-label="&#10003; <?php esc_attr_e( 'Completed', 'indianagri-quiz-engine' ); ?>"
							data-todo-label="&#10003; <?php esc_attr_e( 'Mark as Complete', 'indianagri-quiz-engine' ); ?>">
							<?php echo $is_done ? '&#10003; ' . esc_html__( 'Completed', 'indianagri-quiz-engine' ) : '&#10003; ' . esc_html__( 'Mark as Complete', 'indianagri-quiz-engine' ); ?>
						</button>
					</form>
				<?php endif; ?>
				<a href="<?php echo esc_url( $course_back_url ); ?>" class="iaq-crs-btn iaq-crs-btn-sm" style="background:rgba(255,255,255,0.14);color:#ffffff;border-color:rgba(255,255,255,0.28);" title="<?php esc_attr_e( 'Back to Course Overview', 'indianagri-quiz-engine' ); ?>">&times;</a>
			</div>
		</div>

		<div class="iaq-crs-reader-layout">
			<!-- Left: Accordion Course Content Sidebar (Theme-proof div wrapper) -->
			<div class="iaq-crs-reader-sidebar">
				<div class="iaq-crs-player-side-head">
					<div class="iaq-crs-player-side-title" style="display:flex;justify-content:space-between;align-items:center;font-size:13.5px;font-weight:700;color:#0f172a;margin-bottom:6px;">
						<span><?php esc_html_e( 'Course Content', 'indianagri-quiz-engine' ); ?></span>
						<span class="iaq-crs-live-pct" style="color:#08783f;font-size:12px;"><?php echo esc_html( (int) ( $stats['progress_pct'] ?? 0 ) ); ?>%</span>
					</div>
					<div class="iaq-crs-progress-bar">
						<div class="iaq-crs-progress-fill iaq-crs-live-fill" style="width:<?php echo esc_attr( (int) ( $stats['progress_pct'] ?? 0 ) ); ?>%;"></div>
					</div>
				</div>

				<?php foreach ( $semesters as $sm ) : ?>
					<?php if ( $has_multi_sem ) : ?>
						<div class="iaq-crs-side-sem-lbl" style="padding:8px 14px;font-size:11px;font-weight:700;text-transform:uppercase;color:#08783f;background:#f8fafc;border-bottom:1px solid #e2e8f0;"><?php echo esc_html( $sm->title ); ?></div>
					<?php endif; ?>
					<?php foreach ( $sm->subjects as $sb ) :
						$subj_has_active = false;
						foreach ( $sb->units as $chk_u ) {
							foreach ( $chk_u->topics as $chk_t ) {
								if ( (int) $chk_t->id === (int) $topic->id ) {
									$subj_has_active = true;
									break 2;
								}
							}
						}
					?>
						<div class="iaq-crs-side-subj <?php echo $subj_has_active ? 'is-open' : ''; ?>">
							<div class="iaq-crs-side-subj-head">
								<span><?php echo esc_html( $sb->title ); ?></span>
								<span style="font-size:11.5px;color:#64748b;flex-shrink:0;"><?php echo esc_html( (int) $sb->completed_count . '/' . (int) $sb->total_topics ); ?> &#9662;</span>
							</div>
							<div class="iaq-crs-side-subj-list">
								<?php foreach ( $sb->units as $un ) : ?>
									<?php foreach ( $un->topics as $st ) :
										$active_cls = ( (int) $st->id === (int) $topic->id ) ? ' is-active' : '';
										$st_url     = IAQ_Courses::get_url( 'topic', array( 'course_id' => $course->id, 'topic_id' => $st->id ) );
									?>
										<a href="<?php echo esc_url( $st_url ); ?>" class="iaq-crs-side-topic<?php echo esc_attr( $active_cls ); ?>" data-topic-id="<?php echo esc_attr( $st->id ); ?>">
											<span style="display:flex;align-items:center;gap:8px;min-width:0;">
												<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="flex-shrink:0;opacity:0.75;"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/></svg>
												<span><?php echo esc_html( $st->title ); ?></span>
											</span>
											<span class="iaq-crs-side-check" style="flex-shrink:0;font-weight:700;color:<?php echo ! empty( $st->is_completed ) ? '#08783f' : '#cbd5e1'; ?>;">
												<?php echo ! empty( $st->is_completed ) ? '&#10003;' : '&#9675;'; ?>
											</span>
										</a>
									<?php endforeach; ?>
								<?php endforeach; ?>
							</div>
						</div>
					<?php endforeach; ?>
				<?php endforeach; ?>
			</div>

			<!-- Right: Centered Study Article + Footer Prev/Next (Theme-proof div wrapper) -->
			<div class="iaq-crs-reader-main">
				<?php if ( empty( $access['allowed'] ) ) : ?>
					<div class="iaq-crs-player-article">
						<div class="iaq-crs-lock-card">
							<svg width="44" height="44" viewBox="0 0 24 24" fill="none" stroke="#08783f" stroke-width="2" style="margin-bottom:10px;"><rect x="3" y="11" width="18" height="11" rx="2" ry="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/></svg>
							<h2><?php esc_html_e( 'Membership Required to Unlock This Lesson', 'indianagri-quiz-engine' ); ?></h2>
							<p class="iaq-crs-sub" style="margin-bottom:18px;"><?php echo esc_html( $access['reason'] ); ?></p>
							<?php if ( 'login_required' === ( $access['code'] ?? '' ) ) :
								$redirect_self = IAQ_Courses::get_url( 'topic', array( 'course_id' => $course->id, 'topic_id' => $topic->id ) );
								$login_link    = class_exists( 'IAQ_Frontend' ) ? IAQ_Frontend::get_student_login_url( $redirect_self ) : ( function_exists( 'wp_login_url' ) ? wp_login_url( $redirect_self ) : home_url( '/wp-login.php' ) );
							?>
								<a href="<?php echo esc_url( $login_link ); ?>" class="iaq-crs-btn iaq-crs-btn-primary">
									<?php esc_html_e( 'Sign In to Continue →', 'indianagri-quiz-engine' ); ?>
								</a>
							<?php else :
								$pricing_link = class_exists( 'IAQ_Frontend' ) ? IAQ_Frontend::get_pricing_url() : home_url( '/subscriptions/' );
							?>
								<a href="<?php echo esc_url( $pricing_link ); ?>" class="iaq-crs-btn iaq-crs-btn-primary">
									<?php esc_html_e( 'View Membership Plans →', 'indianagri-quiz-engine' ); ?>
								</a>
							<?php endif; ?>
						</div>
					</div>
				<?php else : ?>
					<div class="iaq-crs-player-subtabs">
						<div class="iaq-crs-subtabs-left">
							<a href="#iaq-crs-lesson-overview" class="iaq-crs-player-subtab is-active">
								<svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M4 19.5A2.5 2.5 0 0 1 6.5 17H20"/><path d="M6.5 2H20v20H6.5A2.5 2.5 0 0 1 4 19.5v-15A2.5 2.5 0 0 1 6.5 2z"/></svg>
								<?php esc_html_e( 'Overview', 'indianagri-quiz-engine' ); ?>
							</a>
							<?php if ( ! empty( $cur_topic_obj->quizzes ) ) : ?>
								<a href="#iaq-crs-lesson-mcqs" class="iaq-crs-player-subtab">
									<svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"/><path d="M9.09 9a3 3 0 0 1 5.83 1c0 2-3 3-3 3"/><line x1="12" y1="17" x2="12.01" y2="17"/></svg>
									<?php printf( esc_html__( 'Practice MCQs (%d)', 'indianagri-quiz-engine' ), count( $cur_topic_obj->quizzes ) ); ?>
								</a>
							<?php endif; ?>
						</div>
						<div class="iaq-crs-reader-tools" aria-label="<?php esc_attr_e( 'Reading Size', 'indianagri-quiz-engine' ); ?>">
							<button type="button" class="iaq-crs-font-btn" data-font-size="sm" title="<?php esc_attr_e( 'Compact Text', 'indianagri-quiz-engine' ); ?>">A-</button>
							<button type="button" class="iaq-crs-font-btn is-active" data-font-size="md" title="<?php esc_attr_e( 'Default Text', 'indianagri-quiz-engine' ); ?>">A</button>
							<button type="button" class="iaq-crs-font-btn" data-font-size="lg" title="<?php esc_attr_e( 'Large Comfortable Text', 'indianagri-quiz-engine' ); ?>">A+</button>
						</div>
					</div>

					<div class="iaq-crs-player-article" id="iaq-crs-lesson-overview">
						<?php if ( ! empty( $active_subj_title ) ) : ?>
							<div style="font-size:12px;font-weight:600;color:#64748b;margin-bottom:4px;"><?php echo esc_html( $active_subj_title ); ?></div>
						<?php endif; ?>
						<h1 style="margin:0 0 6px;font-size:21px;font-weight:700;color:#08783f;"><?php echo esc_html( $topic->title ); ?></h1>
						<div style="font-size:12px;color:#64748b;margin-bottom:14px;display:flex;align-items:center;gap:10px;flex-wrap:wrap;">
							<span><?php printf( esc_html__( 'Estimated Study Time: %d mins', 'indianagri-quiz-engine' ), (int) $topic->estimated_minutes ); ?></span>
							<?php if ( ! empty( $cur_topic_obj->quizzes ) ) : ?>
								<a href="#iaq-crs-lesson-mcqs" class="iaq-crs-jump-mcq-pill">
									<?php printf( esc_html__( 'Chapter MCQs (%d) ↓', 'indianagri-quiz-engine' ), count( $cur_topic_obj->quizzes ) ); ?>
								</a>
							<?php endif; ?>
						</div>

						<?php
						$yt_embed = ! empty( $topic->youtube_url ) ? IAQ_Courses::get_youtube_embed_url( $topic->youtube_url ) : '';
						if ( ! empty( $yt_embed ) ) :
							?>
							<div class="iaq-crs-video-box">
								<iframe src="<?php echo esc_url( $yt_embed ); ?>" frameborder="0" allow="accelerometer; autoplay; clipboard-write; encrypted-media; gyroscope; picture-in-picture" allowfullscreen></iframe>
							</div>
						<?php elseif ( ! empty( $topic->video_url ) ) : ?>
							<div class="iaq-crs-video-box">
								<video controls preload="metadata" src="<?php echo esc_url( $topic->video_url ); ?>"></video>
							</div>
						<?php endif; ?>

						<?php
						$topic_hi   = method_exists( 'IAQ_Courses', 'get_topic_hindi_content' ) ? IAQ_Courses::get_topic_hindi_content( (int) $topic->id ) : array( 'study_notes_hi' => '', 'exam_points_hi' => '' );
						$has_hi     = ( '' !== trim( $topic_hi['study_notes_hi'] ) || '' !== trim( $topic_hi['exam_points_hi'] ) );
						?>
						<!-- Reading Progress Bar (inline styles prevent stale-CSS hiding) -->
						<div class="iaq-crs-read-progress-track" id="iaq-crs-read-progress-track" aria-hidden="true" style="position:fixed;top:0;left:0;right:0;z-index:2147483000;width:100%;height:4px;background:rgba(15,23,42,0.14);pointer-events:none;margin:0;display:block;">
							<div class="iaq-crs-read-progress-fill" id="iaq-crs-read-progress" style="width:3%;height:100%;background:linear-gradient(90deg,#08783f 0%,#16a34a 55%,#4ade80 100%);transition:width 0.08s linear;box-shadow:0 1px 8px rgba(34,197,94,0.6);display:block;"></div>
						</div>

						<?php if ( $has_hi ) : ?>
							<div class="iaq-crs-lang-tabs" role="tablist" aria-label="<?php esc_attr_e( 'Lesson Language', 'indianagri-quiz-engine' ); ?>">
								<button type="button" class="iaq-crs-lang-btn is-active" data-crs-lang="en">&#127468;&#127463; <?php esc_html_e( 'English', 'indianagri-quiz-engine' ); ?></button>
								<button type="button" class="iaq-crs-lang-btn" data-crs-lang="hi">&#127470;&#127475; <?php esc_html_e( 'हिन्दी', 'indianagri-quiz-engine' ); ?></button>
							</div>
						<?php endif; ?>

						<!-- Auto-Generated Internal Chapter Table of Contents -->
						<nav class="iaq-crs-toc" id="iaq-crs-toc" aria-label="<?php esc_attr_e( 'Chapter Contents', 'indianagri-quiz-engine' ); ?>" style="display:none;">
							<button type="button" class="iaq-crs-toc-toggle" id="iaq-crs-toc-toggle" aria-expanded="true">
								<span class="iaq-crs-toc-title"><?php esc_html_e( 'In This Chapter', 'indianagri-quiz-engine' ); ?></span>
								<span class="iaq-crs-toc-meta">
									<span id="iaq-crs-toc-count"></span>
									<span class="iaq-crs-toc-chevron">&#9662;</span>
								</span>
							</button>
							<ol class="iaq-crs-toc-list" id="iaq-crs-toc-list"></ol>
						</nav>

						<?php if ( ! empty( $topic->study_notes ) ) : ?>
							<div class="iaq-crs-notes-body iaq-crs-lang-pane" data-crs-pane="en">
								<?php echo wp_kses_post( wpautop( $topic->study_notes ) ); ?>
							</div>
						<?php endif; ?>

						<?php if ( $has_hi && ! empty( $topic_hi['study_notes_hi'] ) ) : ?>
							<div class="iaq-crs-notes-body iaq-crs-lang-pane" data-crs-pane="hi" style="display:none;">
								<?php echo wp_kses_post( wpautop( $topic_hi['study_notes_hi'] ) ); ?>
							</div>
						<?php endif; ?>

						<?php if ( ! empty( $topic->diagrams_list ) ) : ?>
							<div class="iaq-crs-diagrams-grid">
								<?php foreach ( $topic->diagrams_list as $diag ) : ?>
									<figure class="iaq-crs-diagram-card">
										<img src="<?php echo esc_url( $diag['url'] ); ?>" alt="<?php echo esc_attr( $diag['caption'] ?? '' ); ?>" loading="lazy">
										<?php if ( ! empty( $diag['caption'] ) ) : ?>
											<figcaption style="font-size:12px;color:#475569;margin-top:6px;"><?php echo esc_html( $diag['caption'] ); ?></figcaption>
										<?php endif; ?>
									</figure>
								<?php endforeach; ?>
							</div>
						<?php endif; ?>

						<?php if ( ! empty( $topic->exam_points ) ) : ?>
							<div class="iaq-crs-exam-points-box iaq-crs-lang-pane" data-crs-pane="en">
								<strong style="color:#08783f;display:block;margin-bottom:6px;"><?php esc_html_e( 'Important Examination Points', 'indianagri-quiz-engine' ); ?></strong>
								<div class="iaq-crs-notes-body" style="font-size:14px;">
									<?php echo wp_kses_post( wpautop( $topic->exam_points ) ); ?>
								</div>
							</div>
						<?php endif; ?>

						<?php if ( $has_hi && ! empty( $topic_hi['exam_points_hi'] ) ) : ?>
							<div class="iaq-crs-exam-points-box iaq-crs-lang-pane" data-crs-pane="hi" style="display:none;">
								<strong style="color:#08783f;display:block;margin-bottom:6px;"><?php esc_html_e( 'महत्वपूर्ण परीक्षा बिंदु', 'indianagri-quiz-engine' ); ?></strong>
								<div class="iaq-crs-notes-body" style="font-size:14px;">
									<?php echo wp_kses_post( wpautop( $topic_hi['exam_points_hi'] ) ); ?>
								</div>
							</div>
						<?php endif; ?>

						<script>
						(function(){
							var bar = document.getElementById('iaq-crs-read-progress');
							var track = document.getElementById('iaq-crs-read-progress-track') || (bar ? bar.parentElement : null);
							if (track && track.parentElement !== document.body) {
								document.body.appendChild(track);
							}
							if (bar && track) {
								var articleEl = document.getElementById('iaq-crs-lesson-overview');
								var positionTrack = function() {
									var ab = document.getElementById('wpadminbar');
									var topPx = (ab && window.getComputedStyle(ab).position === 'fixed') ? Math.round(ab.getBoundingClientRect().height) : 0;
									track.style.top = topPx + 'px';
								};
								var updateBar = function() {
									positionTrack();
									var pct = 3;
									if (articleEl) {
										var rect = articleEl.getBoundingClientRect();
										var total = Math.max(1, articleEl.offsetHeight - window.innerHeight * 0.55);
										var scrolled = Math.max(0, -rect.top + 80);
										pct = Math.min(100, Math.max(3, Math.round((scrolled / total) * 100)));
									} else {
										var h = Math.max(1, document.documentElement.scrollHeight - window.innerHeight);
										pct = Math.min(100, Math.max(3, Math.round((window.scrollY / h) * 100)));
									}
									bar.style.width = pct + '%';
								};
								document.addEventListener('scroll', updateBar, true);
								window.addEventListener('scroll', updateBar, { passive: true });
								window.addEventListener('resize', updateBar, { passive: true });
								updateBar();
							}
							document.querySelectorAll('.iaq-crs-lang-btn').forEach(function(btn){
								btn.addEventListener('click', function(){
									var lang = btn.getAttribute('data-crs-lang') || 'en';
									document.querySelectorAll('.iaq-crs-lang-btn').forEach(function(b){ b.classList.toggle('is-active', b === btn); });
									document.querySelectorAll('.iaq-crs-lang-pane').forEach(function(p){
										p.style.display = (p.getAttribute('data-crs-pane') === lang) ? '' : 'none';
									});
									if (typeof window.iaqBuildChapterToc === 'function') window.iaqBuildChapterToc();
								});
							});

							// Auto-build Internal Chapter Table of Contents (EN/HI aware).
							window.iaqBuildChapterToc = function() {
								var toc = document.getElementById('iaq-crs-toc');
								var list = document.getElementById('iaq-crs-toc-list');
								var cnt = document.getElementById('iaq-crs-toc-count');
								if (!toc || !list) return;
								var panes = document.querySelectorAll('.iaq-crs-notes-body.iaq-crs-lang-pane');
								var activePane = null;
								panes.forEach(function(p){ if (p.style.display !== 'none') activePane = p; });
								if (!activePane) activePane = document.querySelector('.iaq-crs-notes-body');
								if (!activePane) { toc.style.display = 'none'; return; }
								var headings = activePane.querySelectorAll('h2, h3');
								if (headings.length < 2) { toc.style.display = 'none'; return; }
								list.innerHTML = '';
								headings.forEach(function(h, idx){
									var id = h.id || ('iaq-sec-' + idx);
									h.id = id;
									var li = document.createElement('li');
									li.className = (h.tagName === 'H3') ? 'is-sub' : '';
									var a = document.createElement('a');
									a.href = '#' + id;
									a.textContent = (h.textContent || '').trim();
									a.addEventListener('click', function(e){
										e.preventDefault();
										h.scrollIntoView({ behavior: 'smooth', block: 'start' });
									});
									li.appendChild(a);
									list.appendChild(li);
								});
								if (cnt) cnt.textContent = headings.length + ' sections';
								toc.style.display = '';
							};
							var tocToggle = document.getElementById('iaq-crs-toc-toggle');
							if (tocToggle) {
								tocToggle.addEventListener('click', function(){
									var toc = document.getElementById('iaq-crs-toc');
									var collapsed = toc.classList.toggle('is-collapsed');
									tocToggle.setAttribute('aria-expanded', collapsed ? 'false' : 'true');
								});
							}
							window.iaqBuildChapterToc();

							// Zoomable Diagrams & Images Lightbox.
							var lb = document.getElementById('iaq-crs-img-lightbox');
							if (!lb) {
								lb = document.createElement('div');
								lb.id = 'iaq-crs-img-lightbox';
								lb.className = 'iaq-crs-lightbox';
								lb.innerHTML = '<button type="button" class="iaq-crs-lb-close" aria-label="Close">&times;</button>' +
									'<div class="iaq-crs-lb-toolbar">' +
									'<button type="button" class="iaq-crs-lb-zoom" data-z="out">&minus;</button>' +
									'<button type="button" class="iaq-crs-lb-zoom" data-z="reset">100%</button>' +
									'<button type="button" class="iaq-crs-lb-zoom" data-z="in">+</button>' +
									'</div>' +
									'<div class="iaq-crs-lb-stage"><img src="" alt="" id="iaq-crs-lb-img"></div>' +
									'<div class="iaq-crs-lb-cap" id="iaq-crs-lb-cap"></div>';
								document.body.appendChild(lb);
								var lbImg = document.getElementById('iaq-crs-lb-img');
								var zoom = 1;
								var setZoom = function(z){ zoom = Math.min(3, Math.max(0.75, z)); lbImg.style.transform = 'scale(' + zoom + ')'; };
								lb.querySelector('.iaq-crs-lb-close').addEventListener('click', function(){ lb.classList.remove('is-open'); setZoom(1); });
								lb.addEventListener('click', function(e){ if (e.target === lb || e.target.classList.contains('iaq-crs-lb-stage')) { lb.classList.remove('is-open'); setZoom(1); } });
								lb.querySelectorAll('.iaq-crs-lb-zoom').forEach(function(zb){
									zb.addEventListener('click', function(){
										var act = zb.getAttribute('data-z');
										if (act === 'in') setZoom(zoom + 0.35);
										else if (act === 'out') setZoom(zoom - 0.35);
										else setZoom(1);
									});
								});
								document.addEventListener('keydown', function(e){ if (e.key === 'Escape' && lb.classList.contains('is-open')) { lb.classList.remove('is-open'); setZoom(1); } });
							}
							document.querySelectorAll('.iaq-crs-notes-body img, .iaq-crs-diagram-card img').forEach(function(img){
								img.classList.add('iaq-crs-zoomable');
								img.addEventListener('click', function(){
									var lbImg = document.getElementById('iaq-crs-lb-img');
									var lbCap = document.getElementById('iaq-crs-lb-cap');
									lbImg.src = img.currentSrc || img.src;
									lbImg.alt = img.alt || '';
									lbImg.style.transform = 'scale(1)';
									var fig = img.closest('figure');
									var capText = (fig && fig.querySelector('figcaption')) ? fig.querySelector('figcaption').textContent : (img.alt || '');
									lbCap.textContent = capText;
									lbCap.style.display = capText ? '' : 'none';
									lb.classList.add('is-open');
								});
							});
						})();
						</script>

						<?php if ( ! empty( $topic->pdf_url ) ) : ?>
							<div class="iaq-crs-pdf-card">
								<div style="display:flex;align-items:center;gap:10px;">
									<span style="font-size:22px;">&#128196;</span>
									<div>
										<strong style="font-size:13.5px;color:#0f172a;display:block;"><?php esc_html_e( 'Downloadable Study PDF', 'indianagri-quiz-engine' ); ?></strong>
										<span style="font-size:12px;color:#64748b;"><?php echo esc_html( $topic->title ); ?></span>
									</div>
								</div>
								<a href="<?php echo esc_url( $topic->pdf_url ); ?>" target="_blank" rel="noopener noreferrer" class="iaq-crs-btn iaq-crs-btn-primary iaq-crs-btn-sm">
									<?php esc_html_e( 'Open / Download PDF', 'indianagri-quiz-engine' ); ?> &#8599;
								</a>
							</div>
						<?php endif; ?>

						<?php if ( ! empty( $cur_topic_obj->quizzes ) ) : ?>
							<div class="iaq-crs-quiz-box iaq-crs-chapter-mcq-card" id="iaq-crs-lesson-mcqs">
								<div class="iaq-crs-mcq-card-head">
									<div>
										<h3><?php esc_html_e( 'Chapter Practice MCQs & Assessment', 'indianagri-quiz-engine' ); ?></h3>
										<p><?php esc_html_e( 'Test your understanding of this chapter with instant feedback and solutions.', 'indianagri-quiz-engine' ); ?></p>
									</div>
									<span class="iaq-crs-badge iaq-crs-badge-green"><?php printf( esc_html__( '%d Set(s)', 'indianagri-quiz-engine' ), count( $cur_topic_obj->quizzes ) ); ?></span>
								</div>
								<?php foreach ( $cur_topic_obj->quizzes as $tq ) :
									$quiz_launch_url = add_query_arg(
										array(
											'iaq_quiz_id' => (int) $tq->quiz_id,
											'course_id'   => (int) $course->id,
											'topic_id'    => (int) $topic->id,
										),
										IAQ_Courses::get_url( 'topic', array( 'course_id' => $course->id, 'topic_id' => $topic->id ) )
									);
									$att = isset( $tq->latest_attempt ) ? $tq->latest_attempt : null;
								?>
									<div class="iaq-crs-topic-row" style="margin-bottom:8px;">
										<div>
											<span class="iaq-crs-badge <?php echo 'test' === $tq->item_role ? 'iaq-crs-badge-amber' : 'iaq-crs-badge-green'; ?>">
												<?php echo 'test' === $tq->item_role ? esc_html__( 'Topic Test', 'indianagri-quiz-engine' ) : esc_html__( 'Practice MCQs', 'indianagri-quiz-engine' ); ?>
											</span>
											<strong style="margin-left:6px;"><?php echo esc_html( ! empty( $tq->title_override ) ? $tq->title_override : $tq->quiz_title ); ?></strong>
											<div style="font-size:12px;color:#64748b;margin-top:3px;">
												<?php printf( esc_html__( '%d Questions', 'indianagri-quiz-engine' ), (int) $tq->total_questions ); ?>
												<?php if ( $att && 'completed' === $att->status ) : ?>
													&bull; <strong style="color:#08783f;"><?php printf( esc_html__( 'Score: %s%%', 'indianagri-quiz-engine' ), esc_html( $att->percentage ) ); ?></strong>
												<?php elseif ( $att && 'in_progress' === $att->status ) : ?>
													&bull; <strong style="color:#d97706;"><?php esc_html_e( 'In Progress', 'indianagri-quiz-engine' ); ?></strong>
												<?php endif; ?>
											</div>
										</div>
										<a href="<?php echo esc_url( $quiz_launch_url ); ?>" class="iaq-crs-btn iaq-crs-btn-primary iaq-crs-btn-sm">
											<?php echo ( $att && 'in_progress' === $att->status ) ? esc_html__( 'Resume Practice →', 'indianagri-quiz-engine' ) : esc_html__( 'Start MCQs →', 'indianagri-quiz-engine' ); ?>
										</a>
									</div>
								<?php endforeach; ?>
							</div>
						<?php endif; ?>
					</div>

					<!-- Bottom Prev / Complete & Next Bar (Screenshot 5 Architecture) -->
					<div class="iaq-crs-player-footer">
						<?php if ( $prev_topic_id > 0 ) : ?>
							<a href="<?php echo esc_url( IAQ_Courses::get_url( 'topic', array( 'course_id' => $course->id, 'topic_id' => $prev_topic_id ) ) ); ?>" class="iaq-crs-btn iaq-crs-btn-outline">&larr; <?php esc_html_e( 'Previous', 'indianagri-quiz-engine' ); ?></a>
						<?php else : ?>
							<span class="iaq-crs-btn iaq-crs-btn-outline" style="opacity:0.45;cursor:default;">&larr; <?php esc_html_e( 'Previous', 'indianagri-quiz-engine' ); ?></span>
						<?php endif; ?>

						<?php if ( $next_topic_id > 0 ) :
							$next_url = IAQ_Courses::get_url( 'topic', array( 'course_id' => $course->id, 'topic_id' => $next_topic_id ) );
						?>
							<?php if ( $user_id > 0 && ! $is_done ) : ?>
								<button type="button" class="iaq-crs-btn iaq-crs-btn-primary iaq-crs-complete-next-btn" data-topic-id="<?php echo esc_attr( $topic->id ); ?>" data-next-url="<?php echo esc_url( $next_url ); ?>">
									<?php esc_html_e( 'Complete & Next', 'indianagri-quiz-engine' ); ?> &rarr;
								</button>
							<?php else : ?>
								<a href="<?php echo esc_url( $next_url ); ?>" class="iaq-crs-btn iaq-crs-btn-primary"><?php esc_html_e( 'Next', 'indianagri-quiz-engine' ); ?> &rarr;</a>
							<?php endif; ?>
						<?php else : ?>
							<a href="<?php echo esc_url( $course_back_url ); ?>" class="iaq-crs-btn iaq-crs-btn-primary"><?php esc_html_e( 'Back to Course Overview', 'indianagri-quiz-engine' ); ?></a>
						<?php endif; ?>
					</div>
				<?php endif; ?>
			</div>
		</div>
	</div>
<?php endif; ?>
</div>
