<?php
/**
 * Frontend: Practice Sets Module Template.
 * Implements Practice by Book, Practice by Subjects, and Practice by Exams
 * with a clean, minimal #08783F educational dashboard interface.
 *
 * @package IndianAgri_Quiz_Engine
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$user_id      = get_current_user_id();
$view         = isset( $view ) ? $view : 'landing';
$in_dashboard = ! empty( $atts['in_dashboard'] );
$search_term  = isset( $_GET['ps_search'] ) ? sanitize_text_field( wp_unslash( $_GET['ps_search'] ) ) : '';
$access_filt  = isset( $_GET['ps_access'] ) ? sanitize_key( $_GET['ps_access'] ) : '';
$iaq_img_base = defined( 'IAQ_PLUGIN_URL' ) ? rtrim( IAQ_PLUGIN_URL, '/' ) : '';

// Helper to generate URLs while preserving existing page context.
$page_url = function( $subview = '', $params = array() ) {
	return IAQ_Practice_Sets::get_url( $subview, $params );
};

$dashboard_home_url = remove_query_arg(
	array( 'iaq_ps_view', 'book_id', 'subject_id', 'exam_id', 'ps_search', 'ps_access', 'ps_book', 'ps_topic', 'ps_status', 'iaq_tab' ),
	$page_url()
);

// Helper to resolve book cover image consistently without distortion.
$resolve_book_cover = function( $b ) use ( $iaq_img_base ) {
	if ( ! empty( $b->cover_image_url ) ) {
		return $b->cover_image_url;
	}
	$title_lower = isset( $b->title ) ? strtolower( $b->title ) : '';
	if ( false !== strpos( $title_lower, 'competitive' ) ) {
		return $iaq_img_base . '/assets/images/book_competitive_agri.jpg';
	}
	if ( false !== strpos( $title_lower, 'horticulture' ) ) {
		return $iaq_img_base . '/assets/images/book_instant_horticulture.jpg';
	}
	if ( false !== strpos( $title_lower, 'objective' ) ) {
		return $iaq_img_base . '/assets/images/book_objective_agri.jpg';
	}
	return $iaq_img_base . '/assets/images/book_general_agri.jpg';
};

// Shared Student Progress + Live Search/Status Filter renderer for set list views.
$render_ps_progress_and_controls = function( $all_quizzes ) {
	$total_sets     = is_array( $all_quizzes ) ? count( $all_quizzes ) : 0;
	$completed_sets = 0;

	if ( $total_sets > 0 ) {
		foreach ( $all_quizzes as $q_item ) {
			if ( ! empty( $q_item->has_completed ) || 'completed' === ( $q_item->attempt_status ?? '' ) ) {
				$completed_sets++;
			}
		}
	}

	$progress_pct = $total_sets > 0 ? (int) round( ( $completed_sets / $total_sets ) * 100 ) : 0;
	?>
	<!-- Student Progress Strip -->
	<div class="iaq-ps-progress-bar-card" data-total-sets="<?php echo esc_attr( $total_sets ); ?>">
		<div class="iaq-ps-progress-left">
			<span class="iaq-ps-progress-icon" aria-hidden="true">
				<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><line x1="18" x2="18" y1="20" y2="10"/><line x1="12" x2="12" y1="20" y2="4"/><line x1="6" x2="6" y1="20" y2="14"/></svg>
			</span>
			<span class="iaq-ps-progress-label"><?php esc_html_e( 'Your Progress', 'indianagri-quiz-engine' ); ?></span>
		</div>
		<div class="iaq-ps-progress-track" role="progressbar" aria-valuenow="<?php echo esc_attr( $progress_pct ); ?>" aria-valuemin="0" aria-valuemax="100">
			<div class="iaq-ps-progress-fill" style="width: <?php echo esc_attr( $progress_pct ); ?>%;"></div>
		</div>
		<div class="iaq-ps-progress-summary">
			<span class="iaq-ps-progress-fraction"><?php echo esc_html( $completed_sets . ' / ' . $total_sets ); ?> <?php esc_html_e( 'Completed', 'indianagri-quiz-engine' ); ?></span>
			<span class="iaq-ps-progress-pct-chip">(<?php echo esc_html( $progress_pct ); ?>%)</span>
		</div>
	</div>

	<!-- Search & Status Filter Controls -->
	<div class="iaq-ps-controls-row">
		<div class="iaq-ps-live-search-wrap">
			<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="#64748b" stroke-width="2.1" stroke-linecap="round" stroke-linejoin="round" class="iaq-ps-search-icon" aria-hidden="true"><circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/></svg>
			<input type="search"
				class="iaq-ps-live-search-input"
				placeholder="<?php esc_attr_e( 'Search chapters or practice sets...', 'indianagri-quiz-engine' ); ?>"
				aria-label="<?php esc_attr_e( 'Search chapters or practice sets', 'indianagri-quiz-engine' ); ?>">
		</div>
		<div class="iaq-ps-status-filters" role="group" aria-label="<?php esc_attr_e( 'Filter practice sets by status', 'indianagri-quiz-engine' ); ?>">
			<button type="button" class="iaq-ps-filter-pill is-active" data-status-filter="all"><?php esc_html_e( 'All Sets', 'indianagri-quiz-engine' ); ?></button>
			<button type="button" class="iaq-ps-filter-pill" data-status-filter="not_attempted"><?php esc_html_e( 'Not Started', 'indianagri-quiz-engine' ); ?></button>
			<button type="button" class="iaq-ps-filter-pill" data-status-filter="in_progress"><?php esc_html_e( 'In Progress', 'indianagri-quiz-engine' ); ?></button>
			<button type="button" class="iaq-ps-filter-pill" data-status-filter="completed"><?php esc_html_e( 'Completed', 'indianagri-quiz-engine' ); ?></button>
		</div>
	</div>
	<?php
};

// Shared collapsible chapter-accordion renderer.
$render_ps_folder_hierarchy = function( $grouped_list, $flat_quizzes, $fallback_title ) {
	$sections = array();

	if ( ! empty( $grouped_list ) && is_array( $grouped_list ) ) {
		foreach ( $grouped_list as $grp ) {
			if ( ! empty( $grp['practice_sets'] ) ) {
				$sections[] = $grp;
			}
		}
	}

	if ( empty( $sections ) && ! empty( $flat_quizzes ) ) {
		$sections[] = array(
			'id'            => 0,
			'title'         => $fallback_title,
			'practice_sets' => $flat_quizzes,
		);
	}

	// Expand the first chapter containing an in-progress set, or the first chapter overall.
	$expanded_index = 0;
	foreach ( $sections as $idx => $sec ) {
		foreach ( $sec['practice_sets'] as $p_item ) {
			if ( 'in_progress' === ( $p_item->attempt_status ?? '' ) && empty( $p_item->has_completed ) ) {
				$expanded_index = $idx;
				break 2;
			}
		}
	}
	?>
	<div class="iaq-ps-hierarchy-container">
		<?php foreach ( $sections as $idx => $group ) :
			$sets              = $group['practice_sets'];
			$set_count         = count( $sets );
			$completed_in_grp  = 0;
			$questions_in_grp  = 0;

			foreach ( $sets as $p_item ) {
				if ( ! empty( $p_item->has_completed ) || 'completed' === ( $p_item->attempt_status ?? '' ) ) {
					$completed_in_grp++;
				}
				if ( ! empty( $p_item->total_questions ) ) {
					$questions_in_grp += (int) $p_item->total_questions;
				}
			}

			$grp_pct       = $set_count > 0 ? (int) round( ( $completed_in_grp / $set_count ) * 100 ) : 0;
			$is_collapsed  = ( count( $sections ) > 1 && $idx !== $expanded_index );
			$chapter_title = ! empty( $group['title'] ) ? $group['title'] : $fallback_title;
			$search_chap   = function_exists( 'mb_strtolower' ) ? mb_strtolower( $chapter_title, 'UTF-8' ) : strtolower( $chapter_title );
		?>
			<div class="iaq-folder-card iaq-ps-main-title-section iaq-ps-chapter-card<?php echo $is_collapsed ? ' is-collapsed' : ''; ?>"
				data-chapter-title="<?php echo esc_attr( $search_chap ); ?>">
				<div class="iaq-folder-header" role="button" tabindex="0" aria-expanded="<?php echo $is_collapsed ? 'false' : 'true'; ?>">
					<div class="iaq-folder-header-left">
						<span class="iaq-ps-chapter-icon" aria-hidden="true">
							<svg width="19" height="19" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.1" stroke-linecap="round" stroke-linejoin="round"><path d="M2 3h6a4 4 0 0 1 4 4v14a3 3 0 0 0-3-3H2z"/><path d="M22 3h-6a4 4 0 0 0-4 4v14a3 3 0 0 1 3-3h7z"/></svg>
						</span>
						<div class="iaq-ps-chapter-head-text">
							<h3 class="iaq-folder-title"><?php echo esc_html( $chapter_title ); ?></h3>
							<div class="iaq-ps-chapter-meta">
								<span><?php printf( esc_html( _n( '%d Practice Set', '%d Practice Sets', $set_count, 'indianagri-quiz-engine' ) ), $set_count ); ?></span>
								<?php if ( $questions_in_grp > 0 ) : ?>
									<span class="iaq-ps-dot" aria-hidden="true">&bull;</span>
									<span><?php printf( esc_html( _n( '%d Question', '%d Questions', $questions_in_grp, 'indianagri-quiz-engine' ) ), $questions_in_grp ); ?></span>
								<?php endif; ?>
							</div>
						</div>
					</div>
					<div class="iaq-folder-header-right">
						<span class="iaq-folder-pct-pill">
							<?php echo esc_html( $grp_pct ); ?>% <?php esc_html_e( 'Complete', 'indianagri-quiz-engine' ); ?>
						</span>
						<span class="iaq-folder-chevron" aria-hidden="true">
							<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.3" stroke-linecap="round" stroke-linejoin="round"><polyline points="6 9 12 15 18 9"/></svg>
						</span>
					</div>
				</div>
				<div class="iaq-folder-body">
					<?php foreach ( $sets as $pq ) : ?>
						<?php include IAQ_PLUGIN_DIR . 'templates/frontend/practice-set-card.php'; ?>
					<?php endforeach; ?>
				</div>
			</div>
		<?php endforeach; ?>
	</div>

	<div class="iaq-ps-filter-empty" style="display:none;">
		<svg width="36" height="36" viewBox="0 0 24 24" fill="none" stroke="#94a3b8" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/></svg>
		<p><?php esc_html_e( 'No chapters or practice sets match your search or status filter.', 'indianagri-quiz-engine' ); ?></p>
		<button type="button" class="iaq-ps-reset-filters-btn"><?php esc_html_e( 'Reset Filters', 'indianagri-quiz-engine' ); ?></button>
	</div>
	<?php
};
?>

<div class="iaq-practice-module-wrap" id="iaq-practice-sets-engine">

	<?php if ( 'landing' !== $view ) : ?>
	<!-- Minimal Top Breadcrumb & Back Bar -->
	<div class="iaq-ps-topbar">
		<nav class="iaq-ps-breadcrumbs" aria-label="<?php esc_attr_e( 'Breadcrumb', 'indianagri-quiz-engine' ); ?>">
			<a href="<?php echo esc_url( $in_dashboard ? $dashboard_home_url : $page_url() ); ?>" class="iaq-ps-bc-item">
				<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.1" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 9l9-7 9 7v11a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z"/><polyline points="9 22 9 12 15 12 15 22"/></svg>
				<span><?php esc_html_e( 'Home', 'indianagri-quiz-engine' ); ?></span>
			</a>
			<span class="iaq-ps-bc-sep" aria-hidden="true">&rsaquo;</span>
			<a href="<?php echo esc_url( $page_url() ); ?>" class="iaq-ps-bc-item">
				<?php esc_html_e( 'Practice Sets', 'indianagri-quiz-engine' ); ?>
			</a>

			<?php if ( 'books' === $view || 'book' === $view ) : ?>
				<span class="iaq-ps-bc-sep" aria-hidden="true">&rsaquo;</span>
				<?php if ( 'book' === $view && ! empty( $book ) ) : ?>
					<a href="<?php echo esc_url( $page_url( 'books' ) ); ?>" class="iaq-ps-bc-item">
						<?php esc_html_e( 'Practice by Book', 'indianagri-quiz-engine' ); ?>
					</a>
					<span class="iaq-ps-bc-sep" aria-hidden="true">&rsaquo;</span>
					<span class="iaq-ps-bc-current"><?php echo esc_html( $book->title ); ?></span>
				<?php else : ?>
					<span class="iaq-ps-bc-current"><?php esc_html_e( 'Practice by Book', 'indianagri-quiz-engine' ); ?></span>
				<?php endif; ?>

			<?php elseif ( 'subjects' === $view || 'subject' === $view ) : ?>
				<span class="iaq-ps-bc-sep" aria-hidden="true">&rsaquo;</span>
				<?php if ( 'subject' === $view && ! empty( $subject ) ) : ?>
					<a href="<?php echo esc_url( $page_url( 'subjects' ) ); ?>" class="iaq-ps-bc-item">
						<?php esc_html_e( 'Practice by Subjects', 'indianagri-quiz-engine' ); ?>
					</a>
					<span class="iaq-ps-bc-sep" aria-hidden="true">&rsaquo;</span>
					<span class="iaq-ps-bc-current"><?php echo esc_html( $subject->name ); ?></span>
				<?php else : ?>
					<span class="iaq-ps-bc-current"><?php esc_html_e( 'Practice by Subjects', 'indianagri-quiz-engine' ); ?></span>
				<?php endif; ?>

			<?php elseif ( 'exams' === $view || 'exam' === $view || 'exam_subject' === $view ) : ?>
				<span class="iaq-ps-bc-sep" aria-hidden="true">&rsaquo;</span>
				<?php if ( ( 'exam' === $view || 'exam_subject' === $view ) && ! empty( $exam ) ) : ?>
					<a href="<?php echo esc_url( $page_url( 'exams' ) ); ?>" class="iaq-ps-bc-item">
						<?php esc_html_e( 'Practice by Exams', 'indianagri-quiz-engine' ); ?>
					</a>
					<span class="iaq-ps-bc-sep" aria-hidden="true">&rsaquo;</span>
					<?php if ( 'exam_subject' === $view && ! empty( $subject ) ) : ?>
						<a href="<?php echo esc_url( $page_url( 'exam', array( 'exam_id' => $exam->id ) ) ); ?>" class="iaq-ps-bc-item">
							<?php echo esc_html( $exam->name ); ?>
						</a>
						<span class="iaq-ps-bc-sep" aria-hidden="true">&rsaquo;</span>
						<span class="iaq-ps-bc-current"><?php echo esc_html( $subject->name ); ?></span>
					<?php else : ?>
						<span class="iaq-ps-bc-current"><?php echo esc_html( $exam->name ); ?></span>
					<?php endif; ?>
				<?php else : ?>
					<span class="iaq-ps-bc-current"><?php esc_html_e( 'Practice by Exams', 'indianagri-quiz-engine' ); ?></span>
				<?php endif; ?>
			<?php endif; ?>
		</nav>

		<div class="iaq-ps-topbar-actions">
			<?php if ( $in_dashboard ) : ?>
				<a href="<?php echo esc_url( $dashboard_home_url ); ?>" class="iaq-ps-back-pill">
					&larr; <?php esc_html_e( 'Back to Dashboard', 'indianagri-quiz-engine' ); ?>
				</a>
			<?php else : ?>
				<a href="<?php echo esc_url( $page_url() ); ?>" class="iaq-ps-back-pill">
					&larr; <?php esc_html_e( 'Back to Practice Sets', 'indianagri-quiz-engine' ); ?>
				</a>
			<?php endif; ?>
		</div>
	</div>
	<?php endif; ?>

	<?php
	// =========================================================================
	// VIEW 1: ROOT LANDING VIEW (3 LEARNING PATHWAYS)
	// =========================================================================
	if ( 'landing' === $view ) :
		$iaq_books_img    = $iaq_img_base . '/assets/images/pathway_books.jpg';
		$iaq_subjects_img = $iaq_img_base . '/assets/images/pathway_subjects.jpg';
		$iaq_exams_img    = $iaq_img_base . '/assets/images/pathway_exams.jpg';
		$books_link       = $page_url( 'books' );
		$subjects_link    = $page_url( 'subjects' );
		$exams_link       = $page_url( 'exams' );
		?>
		<div class="iaq-ps-landing-header-card">
			<span class="iaq-ps-pill-tag"><?php esc_html_e( 'Practice Sets & Learning Pathways', 'indianagri-quiz-engine' ); ?></span>
			<h2 class="iaq-ps-section-heading"><?php esc_html_e( 'Choose Your Practice Pathway', 'indianagri-quiz-engine' ); ?></h2>
			<p class="iaq-ps-section-sub"><?php esc_html_e( 'Master agricultural competitive examinations through standard books, topic-wise subject drills, or exam-oriented practice sets.', 'indianagri-quiz-engine' ); ?></p>
		</div>

		<div class="iaq-ps-clean-grid-3 iaq-ps-landing-grid">
			<!-- Card 1: Practice by Books -->
			<div class="iaq-ps-pathway-tile" id="card-practice-by-book" onclick="window.location.href='<?php echo esc_url( $books_link ); ?>';" role="button" tabindex="0">
				<div class="iaq-ps-tile-top">
					<div class="iaq-ps-tile-art">
						<img src="<?php echo esc_url( $iaq_books_img ); ?>" alt="<?php esc_attr_e( 'Practice by Books', 'indianagri-quiz-engine' ); ?>" loading="lazy" />
					</div>
					<div class="iaq-ps-tile-body">
						<span class="iaq-ps-tile-kicker"><?php esc_html_e( 'CHAPTER-WISE PRACTICE', 'indianagri-quiz-engine' ); ?></span>
						<h3 class="iaq-ps-tile-title"><?php esc_html_e( 'Practice by Book', 'indianagri-quiz-engine' ); ?></h3>
						<p class="iaq-ps-tile-desc"><?php esc_html_e( 'Chapter-wise MCQs from standard agricultural reference textbooks.', 'indianagri-quiz-engine' ); ?></p>
					</div>
				</div>
				<div class="iaq-ps-tile-foot">
					<span class="iaq-ps-tile-meta"><?php esc_html_e( 'Chapter Drills • Instant Solutions', 'indianagri-quiz-engine' ); ?></span>
					<a href="<?php echo esc_url( $books_link ); ?>" class="iaq-ps-primary-btn" onclick="event.stopPropagation();">
						<?php esc_html_e( 'Browse Books', 'indianagri-quiz-engine' ); ?> &rarr;
					</a>
				</div>
			</div>

			<!-- Card 2: Practice by Subjects -->
			<div class="iaq-ps-pathway-tile" id="card-practice-by-subjects" onclick="window.location.href='<?php echo esc_url( $subjects_link ); ?>';" role="button" tabindex="0">
				<div class="iaq-ps-tile-top">
					<div class="iaq-ps-tile-art">
						<img src="<?php echo esc_url( $iaq_subjects_img ); ?>" alt="<?php esc_attr_e( 'Practice by Subjects', 'indianagri-quiz-engine' ); ?>" loading="lazy" />
					</div>
					<div class="iaq-ps-tile-body">
						<span class="iaq-ps-tile-kicker"><?php esc_html_e( 'TOPIC-WISE PRACTICE', 'indianagri-quiz-engine' ); ?></span>
						<h3 class="iaq-ps-tile-title"><?php esc_html_e( 'Practice by Subjects', 'indianagri-quiz-engine' ); ?></h3>
						<p class="iaq-ps-tile-desc"><?php esc_html_e( 'Sequential topic drills across Agronomy, Soil Science, Horticulture & more.', 'indianagri-quiz-engine' ); ?></p>
					</div>
				</div>
				<div class="iaq-ps-tile-foot">
					<span class="iaq-ps-tile-meta"><?php esc_html_e( 'Core Disciplines • Structured Units', 'indianagri-quiz-engine' ); ?></span>
					<a href="<?php echo esc_url( $subjects_link ); ?>" class="iaq-ps-primary-btn" onclick="event.stopPropagation();">
						<?php esc_html_e( 'Browse Subjects', 'indianagri-quiz-engine' ); ?> &rarr;
					</a>
				</div>
			</div>

			<!-- Card 3: Practice by Exams -->
			<div class="iaq-ps-pathway-tile" id="card-practice-by-exams" onclick="window.location.href='<?php echo esc_url( $exams_link ); ?>';" role="button" tabindex="0">
				<div class="iaq-ps-tile-top">
					<div class="iaq-ps-tile-art">
						<img src="<?php echo esc_url( $iaq_exams_img ); ?>" alt="<?php esc_attr_e( 'Practice by Exams', 'indianagri-quiz-engine' ); ?>" loading="lazy" />
					</div>
					<div class="iaq-ps-tile-body">
						<span class="iaq-ps-tile-kicker"><?php esc_html_e( 'COMPETITIVE EXAMS', 'indianagri-quiz-engine' ); ?></span>
						<h3 class="iaq-ps-tile-title"><?php esc_html_e( 'Practice by Exams', 'indianagri-quiz-engine' ); ?></h3>
						<p class="iaq-ps-tile-desc"><?php esc_html_e( 'Targeted practice sets aligned with ICAR JRF, ASRB NET, CUET PG & IBPS AFO.', 'indianagri-quiz-engine' ); ?></p>
					</div>
				</div>
				<div class="iaq-ps-tile-foot">
					<span class="iaq-ps-tile-meta"><?php esc_html_e( 'Exam Syllabus • Subject Mapping', 'indianagri-quiz-engine' ); ?></span>
					<a href="<?php echo esc_url( $exams_link ); ?>" class="iaq-ps-primary-btn" onclick="event.stopPropagation();">
						<?php esc_html_e( 'Browse Exams', 'indianagri-quiz-engine' ); ?> &rarr;
					</a>
				</div>
			</div>
		</div>

	<?php
	// =========================================================================
	// VIEW 2: PRACTICE BY BOOK — BOOKS CATALOG
	// =========================================================================
	elseif ( 'books' === $view ) :
		?>
		<div class="iaq-ps-section-banner">
			<div class="iaq-ps-section-banner-copy">
				<span class="iaq-ps-pill-tag"><?php esc_html_e( 'Practice by Book', 'indianagri-quiz-engine' ); ?></span>
				<h1 class="iaq-ps-page-title"><?php esc_html_e( 'Standard Agricultural Reference Books', 'indianagri-quiz-engine' ); ?></h1>
				<p class="iaq-ps-page-sub"><?php esc_html_e( 'Select a reference textbook to practice chapter-wise MCQs with detailed explanations and progress tracking.', 'indianagri-quiz-engine' ); ?></p>
			</div>
			<form method="get" action="<?php echo esc_url( $page_url( 'books' ) ); ?>" class="iaq-ps-catalog-search">
				<input type="hidden" name="iaq_ps_view" value="books">
				<?php if ( isset( $_GET['page'] ) ) : ?>
					<input type="hidden" name="page" value="<?php echo esc_attr( sanitize_key( $_GET['page'] ) ); ?>">
				<?php endif; ?>
				<div class="iaq-ps-live-search-wrap">
					<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="#64748b" stroke-width="2.1" stroke-linecap="round" stroke-linejoin="round" class="iaq-ps-search-icon" aria-hidden="true"><circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/></svg>
					<input type="text" name="ps_search" value="<?php echo esc_attr( $search_term ); ?>" placeholder="<?php esc_attr_e( 'Search by book title or author...', 'indianagri-quiz-engine' ); ?>" class="iaq-ps-live-search-input">
				</div>
				<button type="submit" class="iaq-ps-primary-btn"><?php esc_html_e( 'Search', 'indianagri-quiz-engine' ); ?></button>
				<?php if ( ! empty( $search_term ) ) : ?>
					<a href="<?php echo esc_url( $page_url( 'books' ) ); ?>" class="iaq-ps-back-pill"><?php esc_html_e( 'Clear', 'indianagri-quiz-engine' ); ?></a>
				<?php endif; ?>
			</form>
		</div>

		<?php if ( empty( $books ) ) : ?>
			<div class="iaq-ps-empty-state">
				<svg width="48" height="48" viewBox="0 0 24 24" fill="none" stroke="#94a3b8" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" style="margin-bottom:10px;"><path d="M4 19.5v-15A2.5 2.5 0 0 1 6.5 2H20v20H6.5a2.5 2.5 0 0 1-2.5-2.5Z"/><path d="M6 6h10"/><path d="M6 10h10"/></svg>
				<h3><?php esc_html_e( 'No Books Found', 'indianagri-quiz-engine' ); ?></h3>
				<p><?php esc_html_e( 'No published practice books matched your search criteria.', 'indianagri-quiz-engine' ); ?></p>
			</div>
		<?php else : ?>
			<div class="iaq-ps-clean-grid-3 iaq-ps-books-grid">
				<?php foreach ( $books as $b ) :
					$cover_img    = $resolve_book_cover( $b );
					$raw_author   = ! empty( $b->author ) ? trim( $b->author ) : '';
					$clean_author = preg_replace( '/^(by\s+)?ref[e|r]+nce(\s+by)?\s*[:\-]?\s*/i', '', $raw_author );
					$b_desc       = ! empty( $b->description ) ? wp_strip_all_tags( $b->description ) : __( 'Chapter-wise practice questions for agricultural competitive examinations.', 'indianagri-quiz-engine' );
					$sets_num     = (int) ( $b->practice_sets_count ?? 0 );
					$book_link    = $page_url( 'book', array( 'book_id' => $b->id ) );
					$is_free_book = ( 'free' === ( $b->access_type ?? 'paid' ) );
				?>
					<div class="iaq-ps-book-card iaq-premium-book-card" onclick="window.location.href='<?php echo esc_url( $book_link ); ?>';">
						<div class="iaq-ps-book-card-head">
							<div class="iaq-ps-book-thumb">
								<img src="<?php echo esc_url( $cover_img ); ?>" alt="<?php echo esc_attr( $b->title ); ?>" loading="lazy">
							</div>
							<div class="iaq-ps-book-card-intro">
								<span class="iaq-ps-access-pill <?php echo $is_free_book ? 'is-free' : 'is-premium'; ?>">
									<?php echo $is_free_book ? esc_html__( 'Free Access', 'indianagri-quiz-engine' ) : esc_html__( 'Premium', 'indianagri-quiz-engine' ); ?>
								</span>
								<h3 class="iaq-ps-book-card-title">
									<a href="<?php echo esc_url( $book_link ); ?>" onclick="event.stopPropagation();">
										<?php echo esc_html( $b->title ); ?>
									</a>
								</h3>
								<?php if ( ! empty( $clean_author ) ) : ?>
									<div class="iaq-ps-book-card-author">
										<?php printf( esc_html__( 'Author: %s', 'indianagri-quiz-engine' ), esc_html( $clean_author ) ); ?>
									</div>
								<?php endif; ?>
							</div>
						</div>

						<p class="iaq-ps-book-card-desc">
							<?php echo esc_html( wp_trim_words( $b_desc, 18 ) ); ?>
						</p>

						<div class="iaq-ps-book-card-foot">
							<span class="iaq-ps-book-count-chip">
								<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.1" stroke-linecap="round" stroke-linejoin="round"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/></svg>
								<?php printf( esc_html( _n( '%d Practice Set', '%d Practice Sets', $sets_num, 'indianagri-quiz-engine' ) ), $sets_num ); ?>
							</span>
							<a href="<?php echo esc_url( $book_link ); ?>" class="iaq-ps-primary-btn" onclick="event.stopPropagation();">
								<?php esc_html_e( 'Open Book', 'indianagri-quiz-engine' ); ?> &rarr;
							</a>
						</div>
					</div>
				<?php endforeach; ?>
			</div>
		<?php endif; ?>

	<?php
	// =========================================================================
	// VIEW 3: PRACTICE BY BOOK — INDIVIDUAL BOOK DETAILS & CHAPTERS
	// =========================================================================
	elseif ( 'book' === $view && ! empty( $book ) ) :
		$book_cover_url = $resolve_book_cover( $book );
		$raw_author     = ! empty( $book->author ) ? trim( $book->author ) : '';
		$clean_author   = preg_replace( '/^(by\s+)?ref[e|r]+nce(\s+by)?\s*[:\-]?\s*/i', '', $raw_author );
		$book_publisher = ! empty( $book->publisher ) ? trim( $book->publisher ) : '';

		$book_hierarchy = isset( $grouped_hierarchy ) && ! empty( $grouped_hierarchy )
			? $grouped_hierarchy
			: IAQ_Practice_Sets::get_book_grouped_hierarchy( $book->id, 'published', $user_id );

		$total_book_sets = is_array( $quizzes ) ? count( $quizzes ) : 0;
		$total_book_qs   = is_array( $quizzes ) ? array_sum( array_map( function( $q ) { return (int) ( $q->total_questions ?? 0 ); }, $quizzes ) ) : 0;
		$total_chapters  = 0;
		if ( ! empty( $book_hierarchy ) && is_array( $book_hierarchy ) ) {
			foreach ( $book_hierarchy as $ch_grp ) {
				if ( ! empty( $ch_grp['practice_sets'] ) ) {
					$total_chapters++;
				}
			}
		}
		if ( 0 === $total_chapters && $total_book_sets > 0 ) {
			$total_chapters = 1;
		}
		$is_free_book = ( 'free' === ( $book->access_type ?? 'paid' ) );
		?>
		<!-- Book Information Section -->
		<div class="iaq-ps-book-hero-card">
			<div class="iaq-ps-book-hero-cover">
				<img src="<?php echo esc_url( $book_cover_url ); ?>" alt="<?php echo esc_attr( $book->title ); ?>">
			</div>
			<div class="iaq-ps-book-hero-body">
				<div class="iaq-ps-book-badges">
					<span class="iaq-ps-pill-tag is-check">
						<svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="20 6 9 17 4 12"/></svg>
						<?php esc_html_e( 'Practice by Book', 'indianagri-quiz-engine' ); ?>
					</span>
					<span class="iaq-ps-access-pill <?php echo $is_free_book ? 'is-free' : 'is-premium'; ?>">
						<?php echo $is_free_book ? esc_html__( 'Free Access', 'indianagri-quiz-engine' ) : esc_html__( 'Premium Book', 'indianagri-quiz-engine' ); ?>
					</span>
					<?php if ( ! empty( $book->subject_name ) ) : ?>
						<span class="iaq-ps-tag-neutral"><?php echo esc_html( $book->subject_name ); ?></span>
					<?php endif; ?>
					<?php if ( ! empty( $book->examination_name ) ) : ?>
						<span class="iaq-ps-tag-neutral"><?php echo esc_html( $book->examination_name ); ?></span>
					<?php endif; ?>
				</div>

				<h1 class="iaq-ps-book-hero-title"><?php echo esc_html( $book->title ); ?></h1>

				<?php if ( ! empty( $clean_author ) || ! empty( $book_publisher ) ) : ?>
					<div class="iaq-ps-book-hero-meta">
						<?php if ( ! empty( $clean_author ) ) : ?>
							<span><strong><?php esc_html_e( 'Author:', 'indianagri-quiz-engine' ); ?></strong> <?php echo esc_html( $clean_author ); ?></span>
						<?php endif; ?>
						<?php if ( ! empty( $clean_author ) && ! empty( $book_publisher ) ) : ?>
							<span class="iaq-ps-meta-sep" aria-hidden="true">|</span>
						<?php endif; ?>
						<?php if ( ! empty( $book_publisher ) ) : ?>
							<span><strong><?php esc_html_e( 'Publisher:', 'indianagri-quiz-engine' ); ?></strong> <?php echo esc_html( $book_publisher ); ?></span>
						<?php endif; ?>
					</div>
				<?php endif; ?>

				<?php if ( ! empty( $book->description ) ) : ?>
					<div class="iaq-ps-book-hero-desc">
						<?php echo esc_html( wp_trim_words( wp_strip_all_tags( $book->description ), 28 ) ); ?>
					</div>
				<?php endif; ?>

				<div class="iaq-ps-book-stats-strip">
					<div class="iaq-ps-bstat-item">
						<span class="iaq-ps-bstat-icon" aria-hidden="true">
							<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.1" stroke-linecap="round" stroke-linejoin="round"><path d="M2 3h6a4 4 0 0 1 4 4v14a3 3 0 0 0-3-3H2z"/><path d="M22 3h-6a4 4 0 0 0-4 4v14a3 3 0 0 1 3-3h7z"/></svg>
						</span>
						<div class="iaq-ps-bstat-copy">
							<span class="iaq-ps-bstat-num"><?php echo esc_html( $total_book_sets ); ?></span>
							<span class="iaq-ps-bstat-lbl"><?php esc_html_e( 'Practice Sets', 'indianagri-quiz-engine' ); ?></span>
						</div>
					</div>
					<div class="iaq-ps-bstat-item">
						<span class="iaq-ps-bstat-icon" aria-hidden="true">
							<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.1" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><path d="M9.09 9a3 3 0 0 1 5.83 1c0 2-3 3-3 3"/><line x1="12" y1="17" x2="12.01" y2="17"/></svg>
						</span>
						<div class="iaq-ps-bstat-copy">
							<span class="iaq-ps-bstat-num"><?php echo esc_html( $total_book_qs ); ?></span>
							<span class="iaq-ps-bstat-lbl"><?php esc_html_e( 'Questions', 'indianagri-quiz-engine' ); ?></span>
						</div>
					</div>
					<div class="iaq-ps-bstat-item">
						<span class="iaq-ps-bstat-icon" aria-hidden="true">
							<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.1" stroke-linecap="round" stroke-linejoin="round"><polygon points="12 2 2 7 12 12 22 7 12 2"/><polyline points="2 17 12 22 22 17"/><polyline points="2 12 12 17 22 12"/></svg>
						</span>
						<div class="iaq-ps-bstat-copy">
							<span class="iaq-ps-bstat-num"><?php echo esc_html( $total_chapters ); ?></span>
							<span class="iaq-ps-bstat-lbl"><?php echo esc_html( _n( 'Chapter', 'Chapters', $total_chapters, 'indianagri-quiz-engine' ) ); ?></span>
						</div>
					</div>
				</div>
			</div>
		</div>

		<?php if ( empty( $quizzes ) ) : ?>
			<div class="iaq-ps-empty-state">
				<svg width="48" height="48" viewBox="0 0 24 24" fill="none" stroke="#94a3b8" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" style="margin-bottom:12px;"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/><line x1="16" y1="13" x2="8" y2="13"/><line x1="16" y1="17" x2="8" y2="17"/></svg>
				<h3><?php esc_html_e( 'No Practice Sets Available for this Book', 'indianagri-quiz-engine' ); ?></h3>
				<p><?php esc_html_e( 'No practice sets have been added to this book yet.', 'indianagri-quiz-engine' ); ?></p>
				<a href="<?php echo esc_url( $page_url( 'books' ) ); ?>" class="iaq-ps-back-pill" style="margin-top:12px;">
					&larr; <?php esc_html_e( 'Back to Books Catalog', 'indianagri-quiz-engine' ); ?>
				</a>
			</div>
		<?php else : ?>
			<?php
			$render_ps_progress_and_controls( $quizzes );
			$book_fallback = ! empty( $book->title ) ? $book->title : __( 'Practice Sets', 'indianagri-quiz-engine' );
			$render_ps_folder_hierarchy( $book_hierarchy, $quizzes, $book_fallback );
			?>
		<?php endif; ?>

	<?php
	// =========================================================================
	// VIEW 4: PRACTICE BY SUBJECTS — SUBJECTS CATALOG
	// =========================================================================
	elseif ( 'subjects' === $view ) :
		?>
		<div class="iaq-ps-section-banner">
			<div class="iaq-ps-section-banner-copy">
				<span class="iaq-ps-pill-tag"><?php esc_html_e( 'Practice by Subjects', 'indianagri-quiz-engine' ); ?></span>
				<h1 class="iaq-ps-page-title"><?php esc_html_e( 'Topic-Wise Subject Chapter Drills', 'indianagri-quiz-engine' ); ?></h1>
				<p class="iaq-ps-page-sub"><?php esc_html_e( 'Master core agricultural disciplines with structured practice sets and detailed explanations.', 'indianagri-quiz-engine' ); ?></p>
			</div>
			<form method="get" action="<?php echo esc_url( $page_url( 'subjects' ) ); ?>" class="iaq-ps-catalog-search">
				<input type="hidden" name="iaq_ps_view" value="subjects">
				<?php if ( isset( $_GET['page'] ) ) : ?>
					<input type="hidden" name="page" value="<?php echo esc_attr( sanitize_key( $_GET['page'] ) ); ?>">
				<?php endif; ?>
				<div class="iaq-ps-live-search-wrap">
					<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="#64748b" stroke-width="2.1" stroke-linecap="round" stroke-linejoin="round" class="iaq-ps-search-icon" aria-hidden="true"><circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/></svg>
					<input type="text" name="ps_search" value="<?php echo esc_attr( $search_term ); ?>" placeholder="<?php esc_attr_e( 'Search by subject name...', 'indianagri-quiz-engine' ); ?>" class="iaq-ps-live-search-input">
				</div>
				<button type="submit" class="iaq-ps-primary-btn"><?php esc_html_e( 'Search', 'indianagri-quiz-engine' ); ?></button>
				<?php if ( ! empty( $search_term ) ) : ?>
					<a href="<?php echo esc_url( $page_url( 'subjects' ) ); ?>" class="iaq-ps-back-pill"><?php esc_html_e( 'Clear', 'indianagri-quiz-engine' ); ?></a>
				<?php endif; ?>
			</form>
		</div>

		<?php if ( empty( $subjects ) ) : ?>
			<div class="iaq-ps-empty-state">
				<svg width="48" height="48" viewBox="0 0 24 24" fill="none" stroke="#94a3b8" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" style="margin-bottom:10px;"><rect width="7" height="7" x="3" y="3" rx="1.5"/><rect width="7" height="7" x="14" y="3" rx="1.5"/><rect width="7" height="7" x="14" y="14" rx="1.5"/><rect width="7" height="7" x="3" y="14" rx="1.5"/></svg>
				<h3><?php esc_html_e( 'No Subjects Found', 'indianagri-quiz-engine' ); ?></h3>
				<p><?php esc_html_e( 'No subjects currently match your search criteria.', 'indianagri-quiz-engine' ); ?></p>
			</div>
		<?php else : ?>
			<div class="iaq-ps-clean-grid-3 iaq-ps-subjects-grid">
				<?php foreach ( $subjects as $subj ) :
					$subj_link = $page_url( 'subject', array( 'subject_id' => $subj->id ) );
				?>
					<div class="iaq-ps-catalog-card" onclick="window.location.href='<?php echo esc_url( $subj_link ); ?>';">
						<div class="iaq-ps-cat-top">
							<span class="iaq-ps-chapter-icon" aria-hidden="true">
								<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.1" stroke-linecap="round" stroke-linejoin="round"><path d="M11 20A7 7 0 0 1 9.8 6.1C15.5 5 17 4.48 19 2c1 2 2 4.18 2 8 0 5.5-4.78 10-10 10Z"/><path d="M2 21c0-3 1.85-5.36 5.08-6C9.5 14.52 12 13 13 12"/></svg>
							</span>
							<span class="iaq-ps-pill-tag">
								<?php printf( esc_html( _n( '%d Practice Set', '%d Practice Sets', (int) $subj->practice_sets_count, 'indianagri-quiz-engine' ) ), (int) $subj->practice_sets_count ); ?>
							</span>
						</div>

						<h3 class="iaq-ps-cat-title">
							<a href="<?php echo esc_url( $subj_link ); ?>" onclick="event.stopPropagation();">
								<?php echo esc_html( $subj->name ); ?>
							</a>
						</h3>

						<?php if ( ! empty( $subj->description ) ) : ?>
							<p class="iaq-ps-cat-desc"><?php echo esc_html( wp_trim_words( wp_strip_all_tags( $subj->description ), 16 ) ); ?></p>
						<?php endif; ?>

						<div class="iaq-ps-cat-foot">
							<span class="iaq-ps-book-count-chip">
								<?php printf( esc_html( _n( '%d Topic', '%d Topics', (int) $subj->topics_count, 'indianagri-quiz-engine' ) ), (int) $subj->topics_count ); ?>
							</span>
							<a href="<?php echo esc_url( $subj_link ); ?>" class="iaq-ps-primary-btn" onclick="event.stopPropagation();">
								<?php esc_html_e( 'Explore Subject', 'indianagri-quiz-engine' ); ?> &rarr;
							</a>
						</div>
					</div>
				<?php endforeach; ?>
			</div>
		<?php endif; ?>

	<?php
	// =========================================================================
	// VIEW 5: PRACTICE BY SUBJECTS — INDIVIDUAL SUBJECT SETS LIST
	// =========================================================================
	elseif ( 'subject' === $view && ! empty( $subject ) ) :
		$subj_filters_fallback = array(
			'search'         => isset( $_GET['ps_search'] ) ? sanitize_text_field( wp_unslash( $_GET['ps_search'] ) ) : '',
			'book_id'        => isset( $_GET['ps_book'] ) ? sanitize_text_field( wp_unslash( $_GET['ps_book'] ) ) : '',
			'topic_id'       => isset( $_GET['ps_topic'] ) ? absint( $_GET['ps_topic'] ) : 0,
			'access_type'    => isset( $_GET['ps_access'] ) ? sanitize_key( $_GET['ps_access'] ) : '',
			'attempt_status' => isset( $_GET['ps_status'] ) ? sanitize_key( $_GET['ps_status'] ) : '',
		);
		$subject_hierarchy = isset( $grouped_hierarchy ) && ! empty( $grouped_hierarchy )
			? $grouped_hierarchy
			: IAQ_Practice_Sets::get_subject_grouped_hierarchy( $subject->id, 'published', $user_id, $subj_filters_fallback );

		$total_subj_sets = is_array( $quizzes ) ? count( $quizzes ) : 0;
		$total_subj_qs   = is_array( $quizzes ) ? array_sum( array_map( function( $q ) { return (int) ( $q->total_questions ?? 0 ); }, $quizzes ) ) : 0;
		$total_subj_ch   = 0;
		if ( ! empty( $subject_hierarchy ) && is_array( $subject_hierarchy ) ) {
			foreach ( $subject_hierarchy as $sg ) {
				if ( ! empty( $sg['practice_sets'] ) ) {
					$total_subj_ch++;
				}
			}
		}
		if ( 0 === $total_subj_ch && $total_subj_sets > 0 ) {
			$total_subj_ch = 1;
		}
		?>
		<div class="iaq-ps-section-banner is-detail">
			<div class="iaq-ps-section-banner-copy">
				<span class="iaq-ps-pill-tag"><?php esc_html_e( 'Practice by Subject', 'indianagri-quiz-engine' ); ?></span>
				<h1 class="iaq-ps-page-title"><?php echo esc_html( $subject->name ); ?></h1>
				<?php if ( ! empty( $subject->description ) ) : ?>
					<p class="iaq-ps-page-sub"><?php echo esc_html( wp_trim_words( wp_strip_all_tags( $subject->description ), 28 ) ); ?></p>
				<?php else : ?>
					<p class="iaq-ps-page-sub"><?php esc_html_e( 'Step-by-step topic drills arranged sequentially with detailed explanations.', 'indianagri-quiz-engine' ); ?></p>
				<?php endif; ?>
			</div>
			<div class="iaq-ps-book-stats-strip is-compact">
				<div class="iaq-ps-bstat-item">
					<span class="iaq-ps-bstat-num"><?php echo esc_html( $total_subj_sets ); ?></span>
					<span class="iaq-ps-bstat-lbl"><?php esc_html_e( 'Practice Sets', 'indianagri-quiz-engine' ); ?></span>
				</div>
				<div class="iaq-ps-bstat-item">
					<span class="iaq-ps-bstat-num"><?php echo esc_html( $total_subj_qs ); ?></span>
					<span class="iaq-ps-bstat-lbl"><?php esc_html_e( 'Questions', 'indianagri-quiz-engine' ); ?></span>
				</div>
				<div class="iaq-ps-bstat-item">
					<span class="iaq-ps-bstat-num"><?php echo esc_html( $total_subj_ch ); ?></span>
					<span class="iaq-ps-bstat-lbl"><?php echo esc_html( _n( 'Chapter', 'Chapters', $total_subj_ch, 'indianagri-quiz-engine' ) ); ?></span>
				</div>
			</div>
		</div>

		<!-- Source / Access Server Filters (Preserved for Subject Drills) -->
		<form method="get" action="<?php echo esc_url( $page_url( 'subject', array( 'subject_id' => $subject->id ) ) ); ?>" class="iaq-ps-subject-server-filters">
			<input type="hidden" name="iaq_ps_view" value="subject">
			<input type="hidden" name="subject_id" value="<?php echo esc_attr( $subject->id ); ?>">
			<?php if ( isset( $_GET['page'] ) ) : ?>
				<input type="hidden" name="page" value="<?php echo esc_attr( sanitize_key( $_GET['page'] ) ); ?>">
			<?php endif; ?>
			<select name="ps_book" class="iaq-ps-select" onchange="this.form.submit()" aria-label="<?php esc_attr_e( 'Filter by Book Source', 'indianagri-quiz-engine' ); ?>">
				<option value="all"><?php esc_html_e( 'All Sources (Books & Drills)', 'indianagri-quiz-engine' ); ?></option>
				<option value="independent" <?php selected( isset( $_GET['ps_book'] ) && 'independent' === $_GET['ps_book'] ); ?>><?php esc_html_e( 'Independent Subject Drills', 'indianagri-quiz-engine' ); ?></option>
				<?php
				$subj_books = IAQ_Practice_Sets::get_books( array( 'status' => 'published' ) );
				foreach ( $subj_books as $sb ) :
				?>
					<option value="<?php echo esc_attr( $sb->id ); ?>" <?php selected( isset( $_GET['ps_book'] ) && (int) $_GET['ps_book'] === (int) $sb->id ); ?>>
						<?php echo esc_html( $sb->title ); ?>
					</option>
				<?php endforeach; ?>
			</select>
			<select name="ps_access" class="iaq-ps-select" onchange="this.form.submit()" aria-label="<?php esc_attr_e( 'Filter by Access Level', 'indianagri-quiz-engine' ); ?>">
				<option value=""><?php esc_html_e( 'All Access', 'indianagri-quiz-engine' ); ?></option>
				<option value="free" <?php selected( isset( $_GET['ps_access'] ) && 'free' === $_GET['ps_access'] ); ?>><?php esc_html_e( 'Free', 'indianagri-quiz-engine' ); ?></option>
				<option value="paid" <?php selected( isset( $_GET['ps_access'] ) && 'paid' === $_GET['ps_access'] ); ?>><?php esc_html_e( 'Premium', 'indianagri-quiz-engine' ); ?></option>
			</select>
			<?php if ( ! empty( $_GET['ps_search'] ) || ! empty( $_GET['ps_book'] ) || ! empty( $_GET['ps_access'] ) ) : ?>
				<a href="<?php echo esc_url( $page_url( 'subject', array( 'subject_id' => $subject->id ) ) ); ?>" class="iaq-ps-back-pill"><?php esc_html_e( 'Reset Source', 'indianagri-quiz-engine' ); ?></a>
			<?php endif; ?>
		</form>

		<?php if ( empty( $quizzes ) ) : ?>
			<div class="iaq-ps-empty-state">
				<svg width="48" height="48" viewBox="0 0 24 24" fill="none" stroke="#94a3b8" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" style="margin-bottom:12px;"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/></svg>
				<h3><?php esc_html_e( 'No Practice Sets Available for this Subject', 'indianagri-quiz-engine' ); ?></h3>
				<p><?php esc_html_e( 'No practice sets have been created for this subject yet.', 'indianagri-quiz-engine' ); ?></p>
				<a href="<?php echo esc_url( $page_url( 'subjects' ) ); ?>" class="iaq-ps-back-pill" style="margin-top:12px;">
					&larr; <?php esc_html_e( 'Back to All Subjects', 'indianagri-quiz-engine' ); ?>
				</a>
			</div>
		<?php else : ?>
			<?php
			$render_ps_progress_and_controls( $quizzes );
			$subj_fallback = ! empty( $subject->name ) ? $subject->name : __( 'Practice Sets', 'indianagri-quiz-engine' );
			$render_ps_folder_hierarchy( $subject_hierarchy, $quizzes, $subj_fallback );
			?>
		<?php endif; ?>

	<?php
	// =========================================================================
	// VIEW 6: PRACTICE BY EXAMS — EXAMINATIONS CATALOG
	// =========================================================================
	elseif ( 'exams' === $view ) :
		?>
		<div class="iaq-ps-section-banner">
			<div class="iaq-ps-section-banner-copy">
				<span class="iaq-ps-pill-tag"><?php esc_html_e( 'Practice by Exams', 'indianagri-quiz-engine' ); ?></span>
				<h1 class="iaq-ps-page-title"><?php esc_html_e( 'Competitive Agricultural Examinations', 'indianagri-quiz-engine' ); ?></h1>
				<p class="iaq-ps-page-sub"><?php esc_html_e( 'Select a target examination to browse syllabus-aligned subject drills and practice sets.', 'indianagri-quiz-engine' ); ?></p>
			</div>
			<form method="get" action="<?php echo esc_url( $page_url( 'exams' ) ); ?>" class="iaq-ps-catalog-search">
				<input type="hidden" name="iaq_ps_view" value="exams">
				<?php if ( isset( $_GET['page'] ) ) : ?>
					<input type="hidden" name="page" value="<?php echo esc_attr( sanitize_key( $_GET['page'] ) ); ?>">
				<?php endif; ?>
				<div class="iaq-ps-live-search-wrap">
					<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="#64748b" stroke-width="2.1" stroke-linecap="round" stroke-linejoin="round" class="iaq-ps-search-icon" aria-hidden="true"><circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/></svg>
					<input type="text" name="ps_search" value="<?php echo esc_attr( $search_term ); ?>" placeholder="<?php esc_attr_e( 'Search exam name or code (ICAR, NET)...', 'indianagri-quiz-engine' ); ?>" class="iaq-ps-live-search-input">
				</div>
				<button type="submit" class="iaq-ps-primary-btn"><?php esc_html_e( 'Search', 'indianagri-quiz-engine' ); ?></button>
				<?php if ( ! empty( $search_term ) ) : ?>
					<a href="<?php echo esc_url( $page_url( 'exams' ) ); ?>" class="iaq-ps-back-pill"><?php esc_html_e( 'Clear', 'indianagri-quiz-engine' ); ?></a>
				<?php endif; ?>
			</form>
		</div>

		<?php if ( empty( $exams ) ) : ?>
			<div class="iaq-ps-empty-state">
				<svg width="48" height="48" viewBox="0 0 24 24" fill="none" stroke="#94a3b8" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" style="margin-bottom:10px;"><circle cx="12" cy="8" r="6"/><path d="M15.477 12.89 17 22l-5-3-5 3 1.523-9.11"/></svg>
				<h3><?php esc_html_e( 'No Examinations Found', 'indianagri-quiz-engine' ); ?></h3>
				<p><?php esc_html_e( 'No competitive examinations match your search criteria.', 'indianagri-quiz-engine' ); ?></p>
			</div>
		<?php else : ?>
			<div class="iaq-ps-clean-grid-3 iaq-ps-exams-grid">
				<?php foreach ( $exams as $ex ) :
					$ex_link = $page_url( 'exam', array( 'exam_id' => $ex->id ) );
				?>
					<div class="iaq-ps-catalog-card" onclick="window.location.href='<?php echo esc_url( $ex_link ); ?>';">
						<div class="iaq-ps-cat-top">
							<span class="iaq-ps-pill-tag"><?php echo esc_html( $ex->code ); ?></span>
							<?php if ( ! empty( $ex->category ) ) : ?>
								<span class="iaq-ps-tag-neutral"><?php echo esc_html( $ex->category ); ?></span>
							<?php endif; ?>
						</div>

						<h3 class="iaq-ps-cat-title">
							<a href="<?php echo esc_url( $ex_link ); ?>" onclick="event.stopPropagation();">
								<?php echo esc_html( $ex->name ); ?>
							</a>
						</h3>

						<?php if ( ! empty( $ex->description ) ) : ?>
							<p class="iaq-ps-cat-desc"><?php echo esc_html( wp_trim_words( wp_strip_all_tags( $ex->description ), 16 ) ); ?></p>
						<?php endif; ?>

						<div class="iaq-ps-cat-foot">
							<span class="iaq-ps-book-count-chip">
								<?php echo esc_html( (int) $ex->assigned_subjects_count ); ?> <?php echo esc_html( _n( 'Subject', 'Subjects', (int) $ex->assigned_subjects_count, 'indianagri-quiz-engine' ) ); ?> &bull;
								<?php echo esc_html( (int) $ex->practice_sets_count ); ?> <?php echo esc_html( _n( 'Set', 'Sets', (int) $ex->practice_sets_count, 'indianagri-quiz-engine' ) ); ?>
							</span>
							<a href="<?php echo esc_url( $ex_link ); ?>" class="iaq-ps-primary-btn" onclick="event.stopPropagation();">
								<?php esc_html_e( 'Open Exam', 'indianagri-quiz-engine' ); ?> &rarr;
							</a>
						</div>
					</div>
				<?php endforeach; ?>
			</div>
		<?php endif; ?>

	<?php
	// =========================================================================
	// VIEW 7: PRACTICE BY EXAMS — EXAMINATION SUBJECT SELECTION
	// =========================================================================
	elseif ( 'exam' === $view && ! empty( $exam ) ) :
		?>
		<div class="iaq-ps-section-banner">
			<div class="iaq-ps-section-banner-copy">
				<div class="iaq-ps-book-badges" style="margin-bottom:8px;">
					<span class="iaq-ps-pill-tag"><?php esc_html_e( 'Competitive Examination', 'indianagri-quiz-engine' ); ?></span>
					<?php if ( ! empty( $exam->code ) ) : ?>
						<span class="iaq-ps-tag-neutral"><?php echo esc_html( $exam->code ); ?></span>
					<?php endif; ?>
					<?php if ( ! empty( $exam->category ) ) : ?>
						<span class="iaq-ps-tag-neutral"><?php echo esc_html( $exam->category ); ?></span>
					<?php endif; ?>
				</div>
				<h1 class="iaq-ps-page-title"><?php echo esc_html( $exam->name ); ?></h1>
				<?php if ( ! empty( $exam->description ) ) : ?>
					<p class="iaq-ps-page-sub"><?php echo esc_html( wp_trim_words( wp_strip_all_tags( $exam->description ), 28 ) ); ?></p>
				<?php endif; ?>
			</div>
		</div>

		<?php if ( empty( $exam_subjects ) ) : ?>
			<div class="iaq-ps-empty-state">
				<svg width="48" height="48" viewBox="0 0 24 24" fill="none" stroke="#94a3b8" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" style="margin-bottom:12px;"><rect width="7" height="7" x="3" y="3" rx="1.5"/><rect width="7" height="7" x="14" y="3" rx="1.5"/><rect width="7" height="7" x="14" y="14" rx="1.5"/><rect width="7" height="7" x="3" y="14" rx="1.5"/></svg>
				<h3><?php esc_html_e( 'No Subjects Assigned to this Examination', 'indianagri-quiz-engine' ); ?></h3>
				<p><?php esc_html_e( 'No subjects have been configured for this examination yet.', 'indianagri-quiz-engine' ); ?></p>
				<a href="<?php echo esc_url( $page_url( 'exams' ) ); ?>" class="iaq-ps-back-pill" style="margin-top:12px;">
					&larr; <?php esc_html_e( 'Back to All Examinations', 'indianagri-quiz-engine' ); ?>
				</a>
			</div>
		<?php else : ?>
			<?php
			$exam_subjects_sorted = $exam_subjects;
			usort(
				$exam_subjects_sorted,
				function( $a, $b ) {
					$ca = (int) ( $a->practice_sets_count ?? 0 );
					$cb = (int) ( $b->practice_sets_count ?? 0 );
					if ( ( $ca > 0 ) !== ( $cb > 0 ) ) {
						return ( $cb > 0 ) <=> ( $ca > 0 );
					}
					$oa = isset( $a->exam_subject_order ) ? (int) $a->exam_subject_order : 999999;
					$ob = isset( $b->exam_subject_order ) ? (int) $b->exam_subject_order : 999999;
					if ( $oa !== $ob ) {
						return $oa <=> $ob;
					}
					return strcasecmp( (string) ( $a->name ?? '' ), (string) ( $b->name ?? '' ) );
				}
			);
			?>
			<div class="iaq-ps-clean-grid-3 iaq-ps-subjects-grid">
				<?php foreach ( $exam_subjects_sorted as $esub ) :
					$scount    = (int) $esub->practice_sets_count;
					$esub_link = $page_url( 'exam_subject', array( 'exam_id' => $exam->id, 'subject_id' => $esub->id ) );
				?>
					<div class="iaq-ps-catalog-card" onclick="window.location.href='<?php echo esc_url( $esub_link ); ?>';">
						<div class="iaq-ps-cat-top">
							<span class="iaq-ps-chapter-icon" aria-hidden="true">
								<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.1" stroke-linecap="round" stroke-linejoin="round"><path d="M4 19.5v-15A2.5 2.5 0 0 1 6.5 2H20v20H6.5a2.5 2.5 0 0 1-2.5-2.5Z"/><path d="M6 6h10"/><path d="M6 10h10"/></svg>
							</span>
							<span class="iaq-ps-pill-tag">
								<?php printf( esc_html( _n( '%d Set Available', '%d Sets Available', $scount, 'indianagri-quiz-engine' ) ), $scount ); ?>
							</span>
						</div>

						<h3 class="iaq-ps-cat-title">
							<a href="<?php echo esc_url( $esub_link ); ?>" onclick="event.stopPropagation();">
								<?php echo esc_html( $esub->name ); ?>
							</a>
						</h3>

						<?php if ( ! empty( $esub->description ) ) : ?>
							<p class="iaq-ps-cat-desc"><?php echo esc_html( wp_trim_words( wp_strip_all_tags( $esub->description ), 16 ) ); ?></p>
						<?php endif; ?>

						<div class="iaq-ps-cat-foot">
							<span class="iaq-ps-book-count-chip"><?php echo esc_html( $exam->code ); ?></span>
							<a href="<?php echo esc_url( $esub_link ); ?>" class="iaq-ps-primary-btn" onclick="event.stopPropagation();">
								<?php esc_html_e( 'View Practice Sets', 'indianagri-quiz-engine' ); ?> &rarr;
							</a>
						</div>
					</div>
				<?php endforeach; ?>
			</div>
		<?php endif; ?>

	<?php
	// =========================================================================
	// VIEW 8: PRACTICE BY EXAMS — EXAMINATION + SUBJECT PRACTICE SETS LIST
	// =========================================================================
	elseif ( 'exam_subject' === $view && ! empty( $exam ) && ! empty( $subject ) ) :
		$grouped_hierarchy = isset( $grouped_hierarchy ) && ! empty( $grouped_hierarchy )
			? $grouped_hierarchy
			: IAQ_Practice_Sets::get_exam_subject_grouped_hierarchy( $exam->id, $subject->id, 'published', $user_id );

		$total_es_sets = is_array( $quizzes ) ? count( $quizzes ) : 0;
		$total_es_qs   = is_array( $quizzes ) ? array_sum( array_map( function( $q ) { return (int) ( $q->total_questions ?? 0 ); }, $quizzes ) ) : 0;
		$total_es_ch   = 0;
		if ( ! empty( $grouped_hierarchy ) && is_array( $grouped_hierarchy ) ) {
			foreach ( $grouped_hierarchy as $eg ) {
				if ( ! empty( $eg['practice_sets'] ) ) {
					$total_es_ch++;
				}
			}
		}
		if ( 0 === $total_es_ch && $total_es_sets > 0 ) {
			$total_es_ch = 1;
		}
		?>
		<div class="iaq-ps-section-banner is-detail">
			<div class="iaq-ps-section-banner-copy">
				<div class="iaq-ps-book-badges" style="margin-bottom:8px;">
					<span class="iaq-ps-pill-tag"><?php echo esc_html( $exam->code ); ?></span>
					<span class="iaq-ps-tag-neutral"><?php echo esc_html( $subject->name ); ?></span>
				</div>
				<h1 class="iaq-ps-page-title"><?php printf( esc_html__( '%1$s — %2$s Practice Sets', 'indianagri-quiz-engine' ), esc_html( $exam->name ), esc_html( $subject->name ) ); ?></h1>
				<p class="iaq-ps-page-sub"><?php esc_html_e( 'Sequential practice drills and question sets aligned with the examination syllabus.', 'indianagri-quiz-engine' ); ?></p>
			</div>
			<div class="iaq-ps-book-stats-strip is-compact">
				<div class="iaq-ps-bstat-item">
					<span class="iaq-ps-bstat-num"><?php echo esc_html( $total_es_sets ); ?></span>
					<span class="iaq-ps-bstat-lbl"><?php esc_html_e( 'Practice Sets', 'indianagri-quiz-engine' ); ?></span>
				</div>
				<div class="iaq-ps-bstat-item">
					<span class="iaq-ps-bstat-num"><?php echo esc_html( $total_es_qs ); ?></span>
					<span class="iaq-ps-bstat-lbl"><?php esc_html_e( 'Questions', 'indianagri-quiz-engine' ); ?></span>
				</div>
				<div class="iaq-ps-bstat-item">
					<span class="iaq-ps-bstat-num"><?php echo esc_html( $total_es_ch ); ?></span>
					<span class="iaq-ps-bstat-lbl"><?php echo esc_html( _n( 'Chapter', 'Chapters', $total_es_ch, 'indianagri-quiz-engine' ) ); ?></span>
				</div>
			</div>
		</div>

		<?php if ( empty( $quizzes ) ) : ?>
			<div class="iaq-ps-empty-state">
				<svg width="48" height="48" viewBox="0 0 24 24" fill="none" stroke="#94a3b8" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" style="margin-bottom:12px;"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/></svg>
				<h3><?php esc_html_e( 'No Practice Sets Available for this Combination', 'indianagri-quiz-engine' ); ?></h3>
				<p><?php esc_html_e( 'No practice sets have been added to this examination and subject yet.', 'indianagri-quiz-engine' ); ?></p>
				<a href="<?php echo esc_url( $page_url( 'exam', array( 'exam_id' => $exam->id ) ) ); ?>" class="iaq-ps-back-pill" style="margin-top:12px;">
					&larr; <?php printf( esc_html__( 'Back to %s Subjects', 'indianagri-quiz-engine' ), esc_html( $exam->code ) ); ?>
				</a>
			</div>
		<?php else : ?>
			<?php
			$render_ps_progress_and_controls( $quizzes );
			$exam_subj_fallback = ! empty( $subject->name ) ? $subject->name : __( 'Practice Sets', 'indianagri-quiz-engine' );
			$render_ps_folder_hierarchy( $grouped_hierarchy, $quizzes, $exam_subj_fallback );
			?>
		<?php endif; ?>

	<?php endif; ?>

</div>
