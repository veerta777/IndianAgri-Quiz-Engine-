<?php
/**
 * Admin: Course Management Template (All Courses, Add/Edit Course, Drag-and-Drop Curriculum Builder, Topic Editor, Course Progress).
 *
 * @package IndianAgri_Quiz_Engine
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$course_tab   = isset( $course_tab ) ? $course_tab : 'list';
$action       = isset( $_GET['action'] ) ? sanitize_key( $_GET['action'] ) : '';
$builder_step = isset( $_GET['step'] ) ? sanitize_key( $_GET['step'] ) : 'basics';
$course_id    = isset( $_GET['course_id'] ) ? absint( $_GET['course_id'] ) : 0;
$topic_id     = isset( $_GET['topic_id'] ) ? absint( $_GET['topic_id'] ) : 0;
$msg          = isset( $_GET['msg'] ) ? sanitize_key( $_GET['msg'] ) : '';

$all_courses   = IAQ_Courses::get_courses();
if ( 'curriculum' === $course_tab && ! $course_id && ! empty( $all_courses ) ) {
	$course_id = (int) $all_courses[0]->id;
}
$builder_course = $course_id ? IAQ_Courses::get_course( $course_id ) : null;
$is_builder_tab = in_array( $course_tab, array( 'add', 'curriculum' ), true );
?>

<div class="wrap iaq-admin-wrap iaq-cm-wrap">
	<?php if ( ! $is_builder_tab ) : ?>
	<div class="iaq-header-banner">
		<div class="iaq-header-title">
			<div class="iaq-header-badge"><?php esc_html_e( 'Course Creation & LMS Module', 'indianagri-quiz-engine' ); ?></div>
			<h1><?php esc_html_e( 'Course Management', 'indianagri-quiz-engine' ); ?></h1>
			<p class="iaq-header-desc"><?php esc_html_e( 'Create structured agricultural courses (Course → Subject → Chapters/Lessons & MCQs) with study notes, PDFs, diagrams, and integrated quizzes.', 'indianagri-quiz-engine' ); ?></p>
		</div>
	</div>
	<?php endif; ?>

	<?php if ( ! empty( $msg ) ) : ?>
		<div class="notice notice-success is-dismissible" style="margin:12px 0;">
			<p>
				<?php
				if ( 'course_saved' === $msg ) {
					esc_html_e( 'Course saved successfully.', 'indianagri-quiz-engine' );
				} elseif ( 'course_duplicated' === $msg ) {
					esc_html_e( 'Course duplicated as a Draft. Review and publish when ready.', 'indianagri-quiz-engine' );
				} elseif ( 'topic_saved' === $msg ) {
					esc_html_e( 'Lesson study content saved successfully.', 'indianagri-quiz-engine' );
				} elseif ( 'mcq_imported' === $msg ) {
					printf( esc_html__( '%d MCQs imported and attached to topic.', 'indianagri-quiz-engine' ), absint( $_GET['imported'] ?? 0 ) );
				} elseif ( 'tutor_imported' === $msg ) {
					printf(
						esc_html__( 'Imported from Tutor LMS successfully as a Draft! Created %1$d Subjects and %2$d Chapters. Review and publish when ready.', 'indianagri-quiz-engine' ),
						absint( $_GET['imp_subj'] ?? 0 ),
						absint( $_GET['imp_chap'] ?? 0 )
					);
				} elseif ( 'already_imported' === $msg ) {
					esc_html_e( 'This Tutor LMS course was already imported — opened the existing IAQ course.', 'indianagri-quiz-engine' );
				} else {
					esc_html_e( 'Changes saved.', 'indianagri-quiz-engine' );
				}
				?>
			</p>
		</div>
	<?php endif; ?>

	<?php if ( ! $is_builder_tab ) : ?>
	<nav class="iaq-cm-nav-tabs">
		<a href="<?php echo esc_url( admin_url( 'admin.php?page=iaq-courses' ) ); ?>" class="iaq-cm-nav-tab <?php echo 'list' === $course_tab ? 'is-active' : ''; ?>">
			<span class="dashicons dashicons-welcome-learn-more"></span> <?php esc_html_e( 'All Courses', 'indianagri-quiz-engine' ); ?>
		</a>
		<a href="<?php echo esc_url( admin_url( 'admin.php?page=iaq-add-course' ) ); ?>" class="iaq-cm-nav-tab <?php echo 'add' === $course_tab ? 'is-active' : ''; ?>">
			<span class="dashicons dashicons-plus-alt"></span> <?php esc_html_e( 'Add New Course', 'indianagri-quiz-engine' ); ?>
		</a>
		<a href="<?php echo esc_url( admin_url( 'admin.php?page=iaq-course-curriculum' . ( $course_id ? '&course_id=' . $course_id : '' ) ) ); ?>" class="iaq-cm-nav-tab <?php echo 'curriculum' === $course_tab ? 'is-active' : ''; ?>">
			<span class="dashicons dashicons-list-view"></span> <?php esc_html_e( 'Course Curriculum', 'indianagri-quiz-engine' ); ?>
		</a>
		<a href="<?php echo esc_url( admin_url( 'admin.php?page=iaq-course-progress' . ( $course_id ? '&course_id=' . $course_id : '' ) ) ); ?>" class="iaq-cm-nav-tab <?php echo 'progress' === $course_tab ? 'is-active' : ''; ?>">
			<span class="dashicons dashicons-chart-bar"></span> <?php esc_html_e( 'Course Progress', 'indianagri-quiz-engine' ); ?>
		</a>
		<a href="<?php echo esc_url( admin_url( 'admin.php?page=iaq-import-tutor-lms' ) ); ?>" class="iaq-cm-nav-tab" style="background:#f0fdf4;color:#08783f;border-color:#bbf7d0;font-weight:700;">
			<span class="dashicons dashicons-download"></span> <?php esc_html_e( 'Import from Tutor LMS', 'indianagri-quiz-engine' ); ?>
		</a>
	</nav>
	<?php endif; ?>

	<?php
	// =========================================================================
	// TAB 1: ALL COURSES
	// =========================================================================
	if ( 'list' === $course_tab ) :
		$list_search = isset( $_GET['crs_q'] ) ? sanitize_text_field( wp_unslash( $_GET['crs_q'] ) ) : '';
		$list_status = isset( $_GET['crs_status'] ) ? sanitize_key( $_GET['crs_status'] ) : '';
		$filtered_courses = IAQ_Courses::get_courses( array( 'search' => $list_search, 'status' => $list_status ) );
		?>
		<div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:16px;flex-wrap:wrap;gap:12px;background:#fff;padding:14px 18px;border:1px solid #e2e8f0;border-radius:12px;">
			<form method="get" action="<?php echo esc_url( admin_url( 'admin.php' ) ); ?>" style="display:flex;gap:8px;align-items:center;flex-wrap:wrap;">
				<input type="hidden" name="page" value="iaq-courses">
				<input type="search" name="crs_q" value="<?php echo esc_attr( $list_search ); ?>" class="iaq-input" placeholder="<?php esc_attr_e( 'Search courses or codes...', 'indianagri-quiz-engine' ); ?>" style="min-width:220px;">
				<select name="crs_status" class="iaq-select" onchange="this.form.submit()">
					<option value=""><?php esc_html_e( 'All Statuses', 'indianagri-quiz-engine' ); ?></option>
					<option value="published" <?php selected( $list_status, 'published' ); ?>><?php esc_html_e( 'Published', 'indianagri-quiz-engine' ); ?></option>
					<option value="draft" <?php selected( $list_status, 'draft' ); ?>><?php esc_html_e( 'Draft', 'indianagri-quiz-engine' ); ?></option>
				</select>
				<button type="submit" class="iaq-btn iaq-btn-outline"><?php esc_html_e( 'Filter', 'indianagri-quiz-engine' ); ?></button>
			</form>
			<div style="display:flex;align-items:center;gap:12px;">
				<span style="font-size:12.5px;color:#64748b;"><?php printf( esc_html__( '%d Courses', 'indianagri-quiz-engine' ), count( $filtered_courses ) ); ?></span>
				<a href="<?php echo esc_url( admin_url( 'admin.php?page=iaq-add-course' ) ); ?>" class="iaq-btn iaq-btn-primary">
					+ <?php esc_html_e( 'Create New Course', 'indianagri-quiz-engine' ); ?>
				</a>
			</div>
		</div>

		<?php if ( empty( $filtered_courses ) ) : ?>
			<div class="iaq-card" style="padding:48px;text-align:center;">
				<span class="dashicons dashicons-book-alt" style="font-size:48px;width:48px;height:48px;color:#94a3b8;margin-bottom:10px;"></span>
				<h3><?php esc_html_e( 'No Matching Courses Found', 'indianagri-quiz-engine' ); ?></h3>
				<p style="color:#64748b;"><?php esc_html_e( 'Create your first structured agricultural course (e.g. B.Sc. Agriculture or ICAR JRF Complete Course).', 'indianagri-quiz-engine' ); ?></p>
				<a href="<?php echo esc_url( admin_url( 'admin.php?page=iaq-add-course' ) ); ?>" class="iaq-btn iaq-btn-primary"><?php esc_html_e( 'Add First Course', 'indianagri-quiz-engine' ); ?></a>
			</div>
		<?php else : ?>
			<div class="iaq-cm-grid-cards">
				<?php foreach ( $filtered_courses as $c ) :
					$next_stat  = 'published' === $c->status ? 'draft' : 'published';
					$stat_label = 'published' === $c->status ? __( 'Set Draft', 'indianagri-quiz-engine' ) : __( 'Publish', 'indianagri-quiz-engine' );
					$c_preview  = IAQ_Courses::get_url( 'course', array( 'course_id' => $c->id ) );
				?>
					<div class="iaq-cm-course-card">
						<div class="iaq-cm-course-thumb">
							<?php if ( ! empty( $c->thumbnail_url ) ) : ?>
								<img src="<?php echo esc_url( $c->thumbnail_url ); ?>" alt="<?php echo esc_attr( $c->title ); ?>">
							<?php else : ?>
								<span class="dashicons dashicons-welcome-learn-more" style="font-size:48px;width:48px;height:48px;color:#08783f;"></span>
							<?php endif; ?>
						</div>
						<div class="iaq-cm-course-body">
							<div style="display:flex;gap:6px;flex-wrap:wrap;margin-bottom:8px;">
								<span class="iaq-cm-pill <?php echo 'published' === $c->status ? 'iaq-cm-pill-green' : 'iaq-cm-pill-slate'; ?>"><?php echo esc_html( ucfirst( $c->status ) ); ?></span>
								<span class="iaq-cm-pill <?php echo 'free' === $c->access_type ? 'iaq-cm-pill-blue' : 'iaq-cm-pill-amber'; ?>"><?php echo 'free' === $c->access_type ? esc_html__( 'Free Course', 'indianagri-quiz-engine' ) : esc_html__( 'Membership (1D/2D)', 'indianagri-quiz-engine' ); ?></span>
								<?php if ( ! empty( $c->code ) ) : ?>
									<span class="iaq-cm-pill iaq-cm-pill-slate"><?php echo esc_html( $c->code ); ?></span>
								<?php endif; ?>
							</div>
							<h3 style="margin:0 0 6px;font-size:16px;color:#0f172a;"><?php echo esc_html( $c->title ); ?></h3>
							<div style="font-size:12px;color:#64748b;margin-bottom:8px;">
								<?php echo esc_html( $c->category ); ?>
								<?php if ( ! empty( $c->duration ) ) echo ' &bull; ' . esc_html( $c->duration ); ?>
								<?php if ( ! empty( $c->instructor ) ) echo ' &bull; ' . esc_html( $c->instructor ); ?>
							</div>
							<div style="margin-top:auto;font-size:12px;font-weight:600;color:#08783f;">
								<?php
								if ( (int) $c->semesters_count > 1 ) {
									printf( esc_html__( '%1$d Semesters • %2$d Subjects • %3$d Lessons', 'indianagri-quiz-engine' ), (int) $c->semesters_count, (int) $c->subjects_count, (int) $c->topics_count );
								} else {
									printf( esc_html__( '%1$d Subjects • %2$d Chapters / Lessons', 'indianagri-quiz-engine' ), (int) $c->subjects_count, (int) $c->topics_count );
								}
								?>
							</div>
						</div>
						<div class="iaq-cm-course-actions">
							<a href="<?php echo esc_url( admin_url( 'admin.php?page=iaq-course-curriculum&course_id=' . $c->id ) ); ?>" class="iaq-btn iaq-btn-primary" style="padding:5px 10px;font-size:12px;">
								<?php esc_html_e( 'Curriculum', 'indianagri-quiz-engine' ); ?>
							</a>
							<a href="<?php echo esc_url( admin_url( 'admin.php?page=iaq-add-course&course_id=' . $c->id ) ); ?>" class="iaq-btn iaq-btn-outline" style="padding:5px 10px;font-size:12px;">
								<?php esc_html_e( 'Edit', 'indianagri-quiz-engine' ); ?>
							</a>
							<a href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin.php?page=iaq-courses&iaq_course_action=toggle_status&course_id=' . $c->id . '&target=' . $next_stat ), 'iaq_toggle_course_status_' . $c->id ) ); ?>" class="iaq-btn iaq-btn-outline" style="padding:5px 9px;font-size:11.5px;">
								<?php echo esc_html( $stat_label ); ?>
							</a>
							<a href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin.php?page=iaq-courses&iaq_course_action=duplicate_course&course_id=' . $c->id ), 'iaq_duplicate_course_' . $c->id ) ); ?>" class="iaq-btn iaq-btn-outline" style="padding:5px 9px;font-size:11.5px;" onclick="return confirm('Duplicate this course and its curriculum structure?');">
								<?php esc_html_e( 'Duplicate', 'indianagri-quiz-engine' ); ?>
							</a>
							<a href="<?php echo esc_url( $c_preview ); ?>" target="_blank" rel="noopener noreferrer" class="iaq-btn iaq-btn-outline" style="padding:5px 9px;font-size:11.5px;">
								&#8599;
							</a>
							<a href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin.php?page=iaq-courses&iaq_course_action=delete_course&course_id=' . $c->id ), 'iaq_delete_course_' . $c->id ) ); ?>" class="iaq-btn iaq-btn-outline" style="padding:5px 9px;font-size:11.5px;color:#b91c1c;" onclick="return confirm('Archive this course?');">
								<?php esc_html_e( 'Archive', 'indianagri-quiz-engine' ); ?>
							</a>
						</div>
					</div>
				<?php endforeach; ?>
			</div>
		<?php endif; ?>

	<?php
	// =========================================================================
	// TAB 2: 3-STEP COURSE BUILDER — STEP 1 (BASICS) & STEP 3 (ADDITIONAL)
	// =========================================================================
	elseif ( 'add' === $course_tab ) :
		$edit_course   = $course_id ? IAQ_Courses::get_course( $course_id ) : null;
		$show_additional = ( 'additional' === $builder_step );
		$preview_url   = $edit_course ? IAQ_Courses::get_url( 'course', array( 'course_id' => $edit_course->id ) ) : '';
		?>
		<form method="post" action="" id="iaq-course-builder-form" novalidate>
			<?php wp_nonce_field( 'iaq_save_course_nonce' ); ?>
			<?php if ( $edit_course ) : ?>
				<input type="hidden" name="id" value="<?php echo esc_attr( $edit_course->id ); ?>">
			<?php endif; ?>
			<input type="hidden" name="next_step" id="iaq-cb-next-step-input" value="<?php echo $show_additional ? 'additional' : 'curriculum'; ?>">

			<div class="iaq-cb-shell">
				<!-- Distraction-Free 3-Step Course Builder Topbar (Screenshot 1 & 3 Architecture) -->
				<div class="iaq-cb-topbar">
					<div class="iaq-cb-brand">
						<span class="iaq-cb-brand-mark"><span class="dashicons dashicons-welcome-learn-more"></span></span>
						<span><?php esc_html_e( 'Course Builder', 'indianagri-quiz-engine' ); ?></span>
					</div>

					<div class="iaq-cb-stepper">
						<button type="button" class="iaq-cb-step iaq-cb-step-toggle <?php echo ! $show_additional ? 'is-active' : 'is-done'; ?>" data-step="basics" data-step-target="basics">
							<span class="iaq-cb-step-num">1</span>
							<span><?php esc_html_e( 'Basics', 'indianagri-quiz-engine' ); ?></span>
						</button>
						<span class="iaq-cb-step-line"></span>
						<?php if ( $edit_course ) : ?>
							<a href="<?php echo esc_url( admin_url( 'admin.php?page=iaq-course-curriculum&course_id=' . $edit_course->id ) ); ?>" class="iaq-cb-step">
								<span class="iaq-cb-step-num">2</span>
								<span><?php esc_html_e( 'Curriculum', 'indianagri-quiz-engine' ); ?></span>
							</a>
						<?php else : ?>
							<button type="submit" name="iaq_save_course" class="iaq-cb-step" onclick="document.getElementById('iaq-cb-next-step-input').value='curriculum';">
								<span class="iaq-cb-step-num">2</span>
								<span><?php esc_html_e( 'Curriculum', 'indianagri-quiz-engine' ); ?></span>
							</button>
						<?php endif; ?>
						<span class="iaq-cb-step-line"></span>
						<button type="button" class="iaq-cb-step iaq-cb-step-toggle <?php echo $show_additional ? 'is-active' : ''; ?>" data-step="additional" data-step-target="additional">
							<span class="iaq-cb-step-num">3</span>
							<span><?php esc_html_e( 'Additional', 'indianagri-quiz-engine' ); ?></span>
						</button>
					</div>

					<div class="iaq-cb-top-actions">
						<?php if ( ! empty( $preview_url ) ) : ?>
							<a href="<?php echo esc_url( $preview_url ); ?>" target="_blank" rel="noopener noreferrer" class="iaq-btn iaq-btn-outline" style="padding:6px 12px;font-size:12.5px;">
								<?php esc_html_e( 'Preview', 'indianagri-quiz-engine' ); ?> &#8599;
							</a>
						<?php endif; ?>
						<button type="submit" name="iaq_save_course" class="iaq-btn iaq-btn-primary" style="padding:7px 16px;font-size:12.5px;">
							<?php echo $edit_course ? esc_html__( 'Update Course', 'indianagri-quiz-engine' ) : esc_html__( 'Save & Continue', 'indianagri-quiz-engine' ); ?>
						</button>
						<a href="<?php echo esc_url( admin_url( 'admin.php?page=iaq-courses' ) ); ?>" class="iaq-btn iaq-btn-outline" title="<?php esc_attr_e( 'Back to All Courses', 'indianagri-quiz-engine' ); ?>" style="padding:6px 10px;font-size:15px;line-height:1;">&times;</a>
					</div>
				</div>

				<!-- STEP 1: BASICS PANEL (Screenshot 1 Architecture) -->
				<div class="iaq-cb-canvas iaq-cb-step-panel" data-step-panel="basics" style="<?php echo $show_additional ? 'display:none;' : ''; ?>">
					<div class="iaq-cb-basics-grid">
						<!-- Left Main Column -->
						<div>
							<div class="iaq-cb-panel">
								<label class="iaq-cb-panel-label"><?php esc_html_e( 'Course Title', 'indianagri-quiz-engine' ); ?> <span class="iaq-required">*</span></label>
								<input type="text" name="title" class="iaq-input iaq-full-width" required placeholder="<?php esc_attr_e( 'e.g. B.Sc. Agriculture (Hons.) 3rd Semester', 'indianagri-quiz-engine' ); ?>" value="<?php echo esc_attr( $edit_course ? $edit_course->title : '' ); ?>">
								<?php if ( $edit_course && ! empty( $preview_url ) ) : ?>
									<div style="font-size:11.5px;color:#64748b;margin-top:6px;">
										<?php esc_html_e( 'Course URL:', 'indianagri-quiz-engine' ); ?>
										<a href="<?php echo esc_url( $preview_url ); ?>" target="_blank" style="color:#08783f;text-decoration:none;"><?php echo esc_html( $preview_url ); ?></a>
									</div>
								<?php endif; ?>
							</div>

							<div class="iaq-cb-panel">
								<label class="iaq-cb-panel-label"><?php esc_html_e( 'Description (Rich Text, Colors & Media)', 'indianagri-quiz-engine' ); ?></label>
								<?php IAQ_Courses_Admin::render_rich_wp_editor( $edit_course ? $edit_course->description : '', 'iaq_course_description', 'description', 8 ); ?>
							</div>

							<div class="iaq-cb-options-box">
								<div class="iaq-cb-options-nav">
									<button type="button" class="iaq-cb-opt-tab is-active" data-opt-tab="general">
										<span class="dashicons dashicons-admin-generic" style="font-size:16px;width:16px;height:16px;"></span>
										<?php esc_html_e( 'General', 'indianagri-quiz-engine' ); ?>
									</button>
									<button type="button" class="iaq-cb-opt-tab" data-opt-tab="ordering">
										<span class="dashicons dashicons-sort" style="font-size:16px;width:16px;height:16px;"></span>
										<?php esc_html_e( 'Structure', 'indianagri-quiz-engine' ); ?>
									</button>
								</div>
								<div class="iaq-cb-options-body">
									<div class="iaq-cb-opt-pane" data-opt-pane="general">
										<div class="iaq-form-group" style="margin-bottom:12px;">
											<label><?php esc_html_e( 'Course Category', 'indianagri-quiz-engine' ); ?></label>
											<input type="text" name="category" class="iaq-input iaq-full-width" value="<?php echo esc_attr( $edit_course ? $edit_course->category : 'Academic Notes' ); ?>" placeholder="Academic Notes, Degree Program, Competitive Exam">
										</div>
										<div class="iaq-form-group" style="margin-bottom:0;">
											<label><?php esc_html_e( 'Course Code', 'indianagri-quiz-engine' ); ?></label>
											<input type="text" name="code" class="iaq-input iaq-full-width" placeholder="e.g. BSC-AGRI-S3" value="<?php echo esc_attr( $edit_course ? $edit_course->code : '' ); ?>">
										</div>
									</div>
									<div class="iaq-cb-opt-pane" data-opt-pane="ordering" style="display:none;">
										<div class="iaq-form-group" style="margin-bottom:8px;">
											<label><?php esc_html_e( 'Display Order', 'indianagri-quiz-engine' ); ?></label>
											<input type="number" name="display_order" min="0" class="iaq-input iaq-full-width" value="<?php echo esc_attr( $edit_course ? $edit_course->display_order : 0 ); ?>">
										</div>
										<div style="font-size:12px;color:#64748b;">
											<?php esc_html_e( 'Lower numbers appear first in the Student Dashboard Courses catalog.', 'indianagri-quiz-engine' ); ?>
										</div>
									</div>
								</div>
							</div>
						</div>

						<!-- Right Sidebar Column (Screenshot 1 Architecture) -->
						<div>
							<div class="iaq-cb-panel">
								<label class="iaq-cb-panel-label"><?php esc_html_e( 'Visibility', 'indianagri-quiz-engine' ); ?></label>
								<select name="status" class="iaq-select iaq-full-width">
									<option value="published" <?php selected( $edit_course ? $edit_course->status : 'published', 'published' ); ?>><?php esc_html_e( 'Published (Public)', 'indianagri-quiz-engine' ); ?></option>
									<option value="draft" <?php selected( $edit_course ? $edit_course->status : '', 'draft' ); ?>><?php esc_html_e( 'Draft (Hidden)', 'indianagri-quiz-engine' ); ?></option>
								</select>
							</div>

							<div class="iaq-cb-panel">
								<label class="iaq-cb-panel-label"><?php esc_html_e( 'Featured Image', 'indianagri-quiz-engine' ); ?></label>
								<div class="iaq-cb-thumb-preview" id="iaq-cb-thumb-preview-box">
									<?php if ( $edit_course && ! empty( $edit_course->thumbnail_url ) ) : ?>
										<img src="<?php echo esc_url( $edit_course->thumbnail_url ); ?>" alt="<?php echo esc_attr( $edit_course->title ); ?>">
									<?php else : ?>
										<span><?php esc_html_e( 'No thumbnail selected (16:9 recommended)', 'indianagri-quiz-engine' ); ?></span>
									<?php endif; ?>
								</div>
								<input type="url" name="thumbnail_url" id="iaq-course-thumb-input" class="iaq-input iaq-full-width" style="margin-bottom:8px;font-size:12px;" value="<?php echo esc_attr( $edit_course ? $edit_course->thumbnail_url : '' ); ?>" placeholder="https://...">
								<div style="display:flex;gap:8px;">
									<button type="button" class="iaq-btn iaq-btn-outline iaq-cm-media-pick" data-target="#iaq-course-thumb-input" data-title="Select Course Thumbnail" style="flex:1;font-size:12px;"><?php esc_html_e( 'Upload / Choose Image', 'indianagri-quiz-engine' ); ?></button>
									<button type="button" class="iaq-btn iaq-btn-outline iaq-cb-clear-thumb" style="font-size:12px;color:#b91c1c;"><?php esc_html_e( 'Clear', 'indianagri-quiz-engine' ); ?></button>
								</div>
							</div>

							<div class="iaq-cb-panel">
								<label class="iaq-cb-panel-label"><?php esc_html_e( 'Access & Membership Model', 'indianagri-quiz-engine' ); ?></label>
								<?php $cur_access = $edit_course ? $edit_course->access_type : 'membership'; ?>
								<div class="iaq-cb-radio-row">
									<label class="iaq-cb-radio-pill">
										<input type="radio" name="access_type" value="free" <?php checked( $cur_access, 'free' ); ?>>
										<span><?php esc_html_e( 'Free', 'indianagri-quiz-engine' ); ?></span>
									</label>
									<label class="iaq-cb-radio-pill">
										<input type="radio" name="access_type" value="membership" <?php checked( $cur_access, 'membership' ); ?>>
										<span><?php esc_html_e( 'Membership (1D/2D)', 'indianagri-quiz-engine' ); ?></span>
									</label>
								</div>
								<div style="font-size:11.5px;color:#64748b;margin-top:8px;">
									<?php esc_html_e( 'Uses existing IndianAgriExam active membership plans & device rules automatically.', 'indianagri-quiz-engine' ); ?>
								</div>
							</div>

							<div class="iaq-cb-panel">
								<label class="iaq-cb-panel-label"><?php esc_html_e( 'Instructor / Author', 'indianagri-quiz-engine' ); ?></label>
								<input type="text" name="instructor" class="iaq-input iaq-full-width" value="<?php echo esc_attr( $edit_course ? $edit_course->instructor : 'IndianAgriExam.com Faculty' ); ?>">
							</div>
						</div>
					</div>

					<div class="iaq-cb-bottom-nav">
						<button type="submit" name="iaq_save_course" class="iaq-btn iaq-btn-primary" onclick="document.getElementById('iaq-cb-next-step-input').value='curriculum';">
							<?php esc_html_e( 'Next: Curriculum →', 'indianagri-quiz-engine' ); ?>
						</button>
					</div>
				</div>

				<!-- STEP 3: ADDITIONAL PANEL (Screenshot 3 Architecture) -->
				<div class="iaq-cb-canvas iaq-cb-step-panel" data-step-panel="additional" style="<?php echo $show_additional ? '' : 'display:none;max-width:780px;'; ?>max-width:780px;">
					<div class="iaq-cb-panel" style="padding:24px 26px;">
						<h2 style="margin:0 0 4px;font-size:17px;color:#0f172a;"><?php esc_html_e( 'Overview & Additional Information', 'indianagri-quiz-engine' ); ?></h2>
						<p style="margin:0 0 18px;font-size:13px;color:#64748b;"><?php esc_html_e( 'Provide essential course details to inform students before they start learning.', 'indianagri-quiz-engine' ); ?></p>

						<div class="iaq-form-group">
							<label><?php esc_html_e( 'What Will Students Learn? (One benefit per line)', 'indianagri-quiz-engine' ); ?></label>
							<textarea name="learning_objectives" rows="5" class="iaq-textarea iaq-full-width" placeholder="<?php esc_attr_e( 'Master semester-wise syllabus notes and diagrams&#10;Practice chapter-wise agricultural exam MCQs', 'indianagri-quiz-engine' ); ?>"><?php echo esc_textarea( $edit_course ? $edit_course->learning_objectives : '' ); ?></textarea>
						</div>

						<div class="iaq-form-group">
							<label><?php esc_html_e( 'Total Course Duration', 'indianagri-quiz-engine' ); ?></label>
							<input type="text" name="duration" class="iaq-input iaq-full-width" value="<?php echo esc_attr( $edit_course ? $edit_course->duration : '' ); ?>" placeholder="<?php esc_attr_e( 'e.g. 8 Semesters / 6 Months / 45 Hours', 'indianagri-quiz-engine' ); ?>">
						</div>

						<div style="padding:14px 16px;background:#ecfdf5;border:1px solid #bbf7d0;border-radius:10px;font-size:12.5px;color:#065f46;margin-top:8px;">
							<strong><?php esc_html_e( 'Integrated Membership & Progress:', 'indianagri-quiz-engine' ); ?></strong>
							<?php esc_html_e( 'Student enrollments, 1-device / 2-device membership checks, and persistent lesson completion progress work automatically with your existing IndianAgriExam portal.', 'indianagri-quiz-engine' ); ?>
						</div>
					</div>

					<div class="iaq-cb-bottom-nav" style="justify-content:space-between;">
						<?php if ( $edit_course ) : ?>
							<a href="<?php echo esc_url( admin_url( 'admin.php?page=iaq-course-curriculum&course_id=' . $edit_course->id ) ); ?>" class="iaq-btn iaq-btn-outline">&larr; <?php esc_html_e( 'Previous: Curriculum', 'indianagri-quiz-engine' ); ?></a>
						<?php else : ?>
							<button type="button" class="iaq-btn iaq-btn-outline iaq-cb-step-toggle" data-step="basics">&larr; <?php esc_html_e( 'Previous: Basics', 'indianagri-quiz-engine' ); ?></button>
						<?php endif; ?>
						<input type="hidden" name="iaq_force_publish" id="iaq-force-publish-input" value="0">
						<button type="submit" name="iaq_save_course" class="iaq-btn iaq-btn-primary" onclick="document.getElementById('iaq-force-publish-input').value='1';var st=document.querySelector('select[name=status]');if(st)st.value='published';document.getElementById('iaq-cb-next-step-input').value='additional';">
							<?php esc_html_e( 'Save & Publish Course', 'indianagri-quiz-engine' ); ?>
						</button>
					</div>
				</div>
			</div>
		</form>

	<?php
	// =========================================================================
	// TAB 3A: TOPIC CONTENT & MCQ EDITOR (WITHIN CURRICULUM)
	// =========================================================================
	elseif ( 'curriculum' === $course_tab && 'edit_topic' === $action && $topic_id > 0 ) :
		$topic        = IAQ_Courses::get_topic( $topic_id );
		$course       = $topic ? IAQ_Courses::get_course( (int) $topic->course_id ) : null;
		$topic_quizzes = $topic ? IAQ_Courses::get_topic_quizzes( $topic_id ) : array();
		$all_quizzes  = IAQ_Quiz_Builder::get_quizzes( array( 'per_page' => 200, 'orderby' => 'title', 'order' => 'ASC' ) );
		$qb_subjects  = IAQ_Question_Bank::get_subjects();
		$qb_subject_id = isset( $_GET['qb_subj'] ) ? absint( $_GET['qb_subj'] ) : 0;
		$qb_questions = IAQ_Question_Bank::get_questions( array( 'subject_id' => $qb_subject_id, 'per_page' => 40, 'status' => 'published' ) );
		$diagrams_text = '';
		if ( $topic && ! empty( $topic->diagrams_list ) ) {
			$lines = array();
			foreach ( $topic->diagrams_list as $dl ) {
				$lines[] = $dl['url'] . ( ! empty( $dl['caption'] ) ? ' | ' . $dl['caption'] : '' );
			}
			$diagrams_text = implode( "\n", $lines );
		}
		$topic_preview_url = ( $topic && $course ) ? IAQ_Courses::get_url( 'topic', array( 'course_id' => $course->id, 'topic_id' => $topic->id ) ) : '';
		?>
		<div class="iaq-cb-shell">
			<div class="iaq-cb-topbar">
				<div class="iaq-cb-brand">
					<a href="<?php echo esc_url( admin_url( 'admin.php?page=iaq-course-curriculum&course_id=' . ( $topic ? $topic->course_id : $course_id ) ) ); ?>" class="iaq-btn iaq-btn-outline" style="padding:5px 11px;font-size:12px;">
						&larr; <?php esc_html_e( 'Curriculum', 'indianagri-quiz-engine' ); ?>
					</a>
					<span><?php echo esc_html( $course ? $course->title : __( 'Lesson Editor', 'indianagri-quiz-engine' ) ); ?></span>
				</div>
				<div class="iaq-cb-top-actions">
					<?php if ( ! empty( $topic_preview_url ) ) : ?>
						<a href="<?php echo esc_url( $topic_preview_url ); ?>" target="_blank" rel="noopener noreferrer" class="iaq-btn iaq-btn-outline" style="padding:6px 12px;font-size:12.5px;">
							<?php esc_html_e( 'Preview Lesson', 'indianagri-quiz-engine' ); ?> &#8599;
						</a>
					<?php endif; ?>
					<?php if ( $topic ) : ?>
						<button type="submit" form="iaq-topic-content-form" name="iaq_save_course_topic" class="iaq-btn iaq-btn-primary" style="padding:7px 16px;font-size:12.5px;">
							<?php esc_html_e( 'Save Lesson Material', 'indianagri-quiz-engine' ); ?>
						</button>
					<?php endif; ?>
				</div>
			</div>

			<?php if ( $topic ) : ?>
			<div class="iaq-cb-canvas" id="iaq-ce-root">
				<!-- Premium 5-Tab Chapter Editor Card -->
				<div class="iaq-card" id="iaq-ce-main-card" style="border-radius:16px;overflow:hidden;border:1px solid #e2e8f0;box-shadow:0 4px 20px rgba(15,23,42,0.04);">
					<div style="padding:18px 24px 12px;border-bottom:1px solid #e2e8f0;background:#ffffff;display:flex;justify-content:space-between;align-items:center;gap:12px;flex-wrap:wrap;">
						<div style="display:flex;align-items:center;gap:10px;">
							<span style="display:inline-flex;align-items:center;justify-content:center;width:32px;height:32px;border-radius:8px;background:#eaf7ef;color:#08783f;font-size:16px;">&#128214;</span>
							<h2 style="margin:0;font-size:20px;font-weight:800;color:#0f172a;"><?php esc_html_e( 'Chapter Editor', 'indianagri-quiz-engine' ); ?></h2>
							<span class="iaq-cm-pill <?php echo 'published' === $topic->status ? 'iaq-cm-pill-green' : 'iaq-cm-pill-slate'; ?>" style="font-size:11.5px;padding:3px 10px;">
								<?php echo 'published' === $topic->status ? esc_html__( 'Published', 'indianagri-quiz-engine' ) : esc_html__( 'Draft', 'indianagri-quiz-engine' ); ?>
							</span>
						</div>
						<div style="display:flex;align-items:center;gap:10px;flex-wrap:wrap;">
							<span id="iaq-ce-autosave-status" style="font-size:12px;color:#08783f;font-weight:600;background:#ecfdf5;padding:4px 10px;border-radius:999px;border:1px solid #bbf7d0;">&#9679; <?php esc_html_e( 'Saved', 'indianagri-quiz-engine' ); ?></span>
							<button type="button" class="iaq-btn iaq-btn-outline" id="iaq-ce-focus-toggle" style="padding:6px 12px;font-size:12px;" title="<?php esc_attr_e( 'Toggle Distraction-Free Writing Mode', 'indianagri-quiz-engine' ); ?>">&#9974; <?php esc_html_e( 'Focus Mode', 'indianagri-quiz-engine' ); ?></button>
							<button type="submit" form="iaq-topic-content-form" name="iaq_save_course_topic" class="iaq-btn iaq-btn-primary" style="padding:7px 18px;font-size:12.5px;font-weight:700;"><?php esc_html_e( 'Save Chapter', 'indianagri-quiz-engine' ); ?></button>
						</div>
					</div>

					<!-- 5 Clean Navigation Tabs -->
					<div class="iaq-ce-tabs" role="tablist" aria-label="<?php esc_attr_e( 'Chapter Editor Tabs', 'indianagri-quiz-engine' ); ?>">
						<button type="button" class="iaq-ce-tab is-active" data-ce-tab="content">&#128221; <?php esc_html_e( 'Content Editor', 'indianagri-quiz-engine' ); ?></button>
						<button type="button" class="iaq-ce-tab" data-ce-tab="mcqs">&#10067; <?php printf( esc_html__( 'MCQs (%d)', 'indianagri-quiz-engine' ), count( $topic_quizzes ) ); ?></button>
						<button type="button" class="iaq-ce-tab" data-ce-tab="media">&#128247; <?php esc_html_e( 'Media', 'indianagri-quiz-engine' ); ?></button>
						<button type="button" class="iaq-ce-tab" data-ce-tab="settings">&#9881; <?php esc_html_e( 'Settings', 'indianagri-quiz-engine' ); ?></button>
						<button type="button" class="iaq-ce-tab" data-ce-tab="preview">&#128065; <?php esc_html_e( 'Preview', 'indianagri-quiz-engine' ); ?></button>
						<button type="button" class="iaq-ce-tab" data-ce-tab="history">&#128339; <?php esc_html_e( 'History', 'indianagri-quiz-engine' ); ?></button>
					</div>

					<div class="iaq-card-body" style="padding:22px 24px;">
						<form method="post" action="" id="iaq-topic-content-form">
							<?php wp_nonce_field( 'iaq_course_curriculum_nonce' ); ?>
							<input type="hidden" name="id" value="<?php echo esc_attr( $topic->id ); ?>">
							<input type="hidden" name="course_id" value="<?php echo esc_attr( $topic->course_id ); ?>">
							<input type="hidden" name="unit_id" value="<?php echo esc_attr( $topic->unit_id ); ?>">
							<input type="hidden" name="stay_on_topic" value="1">

							<!-- TAB 1: FULL-WIDTH CONTENT EDITOR -->
							<div class="iaq-ce-pane is-active" data-ce-pane="content">
								<div class="iaq-form-group" style="margin-bottom:16px;">
									<label style="font-size:11.5px;font-weight:700;letter-spacing:0.6px;text-transform:uppercase;color:#64748b;margin-bottom:6px;display:block;"><?php esc_html_e( 'Chapter Title', 'indianagri-quiz-engine' ); ?> <span class="iaq-required">*</span></label>
									<input type="text" name="title" class="iaq-input iaq-full-width" required value="<?php echo esc_attr( $topic->title ); ?>" style="font-size:18px;font-weight:700;padding:12px 14px;border-radius:10px;border-color:#cbd5e1;">
								</div>

						<?php
						$topic_hi = method_exists( 'IAQ_Courses', 'get_topic_hindi_content' ) ? IAQ_Courses::get_topic_hindi_content( (int) $topic->id ) : array( 'study_notes_hi' => '', 'exam_points_hi' => '' );
						?>
						<!-- Language Tabs + Live Preview Action -->
						<div style="display:flex;justify-content:space-between;align-items:center;gap:10px;flex-wrap:wrap;margin:14px 0 10px;padding:8px 10px;background:#f8fafc;border:1px solid #e2e8f0;border-radius:10px;">
							<div style="display:flex;gap:6px;" role="tablist" aria-label="<?php esc_attr_e( 'Lesson Language Tabs', 'indianagri-quiz-engine' ); ?>">
								<button type="button" class="iaq-btn iaq-btn-primary iaq-cm-lang-tab is-active" data-lang="en" style="padding:6px 14px;font-size:12.5px;">&#127468;&#127463; <?php esc_html_e( 'English', 'indianagri-quiz-engine' ); ?></button>
								<button type="button" class="iaq-btn iaq-btn-outline iaq-cm-lang-tab" data-lang="hi" style="padding:6px 14px;font-size:12.5px;">&#127470;&#127475; <?php esc_html_e( 'हिन्दी (Hindi)', 'indianagri-quiz-engine' ); ?></button>
							</div>
							<button type="button" class="iaq-btn iaq-btn-outline" id="iaq-cm-open-preview" style="padding:6px 14px;font-size:12.5px;border-color:#08783f;color:#08783f;font-weight:700;">
								&#128065; <?php esc_html_e( 'Preview (Desktop / Mobile)', 'indianagri-quiz-engine' ); ?>
							</button>
						</div>

						<!-- Streamlined 1-Click Textbook Content Blocks -->
						<div style="position:sticky;top:32px;z-index:30;margin-bottom:12px;padding:10px 14px;background:#f8fafc;border:1px solid #e2e8f0;border-radius:12px;box-shadow:0 2px 8px rgba(15,23,42,0.04);">
							<div style="display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:8px;">
								<div style="display:flex;flex-wrap:wrap;align-items:center;gap:6px;">
									<span style="font-size:11px;font-weight:800;color:#08783f;text-transform:uppercase;letter-spacing:0.45px;margin-right:4px;"><?php esc_html_e( 'Blocks:', 'indianagri-quiz-engine' ); ?></span>
									<button type="button" class="button button-small iaq-cm-insert-blk" data-blk="definition" style="border-color:#08783f;color:#065f46;background:#f0fdf4;font-weight:600;">&#128216; <?php esc_html_e( 'Definition', 'indianagri-quiz-engine' ); ?></button>
									<button type="button" class="button button-small iaq-cm-insert-blk" data-blk="concept" style="border-color:#0284c7;color:#075985;background:#f0f9ff;font-weight:600;">&#128161; <?php esc_html_e( 'Key Concept', 'indianagri-quiz-engine' ); ?></button>
									<button type="button" class="button button-small iaq-cm-insert-blk" data-blk="exam" style="border-color:#d97706;color:#92400e;background:#fffbeb;font-weight:600;">&#11088; <?php esc_html_e( 'Exam Point', 'indianagri-quiz-engine' ); ?></button>
									<button type="button" class="button button-small iaq-cm-insert-blk" data-blk="example" style="border-color:#7c3aed;color:#5b21b6;background:#f5f3ff;font-weight:600;">&#129514; <?php esc_html_e( 'Example', 'indianagri-quiz-engine' ); ?></button>
									<button type="button" class="button button-small iaq-cm-insert-blk" data-blk="table" style="border-color:#475569;color:#1e293b;background:#ffffff;font-weight:600;">&#9638; <?php esc_html_e( 'Table', 'indianagri-quiz-engine' ); ?></button>
								</div>
								<div style="display:flex;align-items:center;gap:4px;">
									<button type="button" class="button button-small iaq-blk-act" data-act="up" title="<?php esc_attr_e( 'Move current block up', 'indianagri-quiz-engine' ); ?>">&#8593;</button>
									<button type="button" class="button button-small iaq-blk-act" data-act="down" title="<?php esc_attr_e( 'Move current block down', 'indianagri-quiz-engine' ); ?>">&#8595;</button>
									<button type="button" class="button button-small iaq-blk-act" data-act="dup" title="<?php esc_attr_e( 'Duplicate current block', 'indianagri-quiz-engine' ); ?>">&#10697; <?php esc_html_e( 'Copy Block', 'indianagri-quiz-engine' ); ?></button>
									<button type="button" class="button button-small iaq-blk-act" data-act="del" style="color:#b91c1c;" title="<?php esc_attr_e( 'Delete current block', 'indianagri-quiz-engine' ); ?>">&#128465;</button>
								</div>
							</div>
							<details style="margin-top:8px;">
								<summary style="cursor:pointer;font-size:11.5px;font-weight:700;color:#475569;"><?php esc_html_e( 'More blocks ▾ (Quick Revision, Important Note, Author Definition, Scientific Names, Formula, PYQ, JRF, Flowchart, Summary...)', 'indianagri-quiz-engine' ); ?></summary>
								<div style="display:flex;flex-wrap:wrap;gap:6px;padding-top:8px;">
									<button type="button" class="button button-small iaq-cm-insert-blk" data-blk="revision">&#9889; <?php esc_html_e( 'Quick Revision', 'indianagri-quiz-engine' ); ?></button>
									<button type="button" class="button button-small iaq-cm-insert-blk" data-blk="note">&#10071; <?php esc_html_e( 'Important Note', 'indianagri-quiz-engine' ); ?></button>
									<button type="button" class="button button-small iaq-cm-insert-blk" data-blk="authors">&#128218; <?php esc_html_e( "Author's Definition", 'indianagri-quiz-engine' ); ?></button>
									<button type="button" class="button button-small iaq-cm-insert-blk" data-blk="facts">&#128204; <?php esc_html_e( 'Important Facts', 'indianagri-quiz-engine' ); ?></button>
									<button type="button" class="button button-small iaq-cm-insert-blk" data-blk="scientific">&#127807; <?php esc_html_e( 'Scientific Names', 'indianagri-quiz-engine' ); ?></button>
									<button type="button" class="button button-small iaq-cm-insert-blk" data-blk="formula">&#129518; <?php esc_html_e( 'Formula', 'indianagri-quiz-engine' ); ?></button>
									<button type="button" class="button button-small iaq-cm-insert-blk" data-blk="comparison">&#128202; <?php esc_html_e( 'Comparison Table', 'indianagri-quiz-engine' ); ?></button>
									<button type="button" class="button button-small iaq-cm-insert-blk" data-blk="flowchart">&#128256; <?php esc_html_e( 'Flowchart', 'indianagri-quiz-engine' ); ?></button>
									<button type="button" class="button button-small iaq-cm-insert-blk" data-blk="diagram">&#128444; <?php esc_html_e( 'Diagram + Caption', 'indianagri-quiz-engine' ); ?></button>
									<button type="button" class="button button-small iaq-cm-insert-blk" data-blk="summary">&#128221; <?php esc_html_e( 'Chapter Summary', 'indianagri-quiz-engine' ); ?></button>
									<button type="button" class="button button-small iaq-cm-insert-blk" data-blk="pyq">&#127919; <?php esc_html_e( 'Previous Year Question', 'indianagri-quiz-engine' ); ?></button>
									<button type="button" class="button button-small iaq-cm-insert-blk" data-blk="jrf">&#127942; <?php esc_html_e( 'JRF Important Points', 'indianagri-quiz-engine' ); ?></button>
									<button type="button" class="button button-small iaq-cm-insert-blk" data-blk="takeaways">&#10004; <?php esc_html_e( 'Key Takeaways', 'indianagri-quiz-engine' ); ?></button>
									<button type="button" class="button button-small iaq-cm-insert-blk" data-blk="trick">&#129504; <?php esc_html_e( 'Memory Trick', 'indianagri-quiz-engine' ); ?></button>
									<button type="button" class="button button-small iaq-cm-insert-blk" data-blk="checklist">&#9745; <?php esc_html_e( 'Checklist', 'indianagri-quiz-engine' ); ?></button>
									<button type="button" class="button button-small iaq-cm-insert-blk" data-blk="divider">&#8212; <?php esc_html_e( 'Divider', 'indianagri-quiz-engine' ); ?></button>
								</div>
							</details>
						</div>

						<!-- English Editor Pane -->
						<div class="iaq-cm-lang-pane" data-lang-pane="en">
							<div class="iaq-form-group">
								<?php IAQ_Courses_Admin::render_rich_wp_editor( $topic->study_notes, 'iaq_topic_study_notes', 'study_notes', 20 ); ?>
							</div>

							<details style="margin-top:12px;border:1px solid #e2e8f0;border-radius:10px;padding:10px 14px;background:#f8fafc;">
								<summary style="cursor:pointer;font-size:12.5px;font-weight:700;color:#475569;"><?php esc_html_e( 'Optional: Separate Exam Points Callout Box (English)', 'indianagri-quiz-engine' ); ?></summary>
								<div style="margin-top:10px;">
									<?php IAQ_Courses_Admin::render_rich_wp_editor( $topic->exam_points, 'iaq_topic_exam_points', 'exam_points', 5 ); ?>
								</div>
							</details>
						</div>

						<!-- Hindi Editor Pane -->
						<div class="iaq-cm-lang-pane" data-lang-pane="hi" style="display:none;">
							<div class="iaq-form-group">
								<?php IAQ_Courses_Admin::render_rich_wp_editor( $topic_hi['study_notes_hi'], 'iaq_topic_study_notes_hi', 'study_notes_hi', 20 ); ?>
							</div>

							<details style="margin-top:12px;border:1px solid #e2e8f0;border-radius:10px;padding:10px 14px;background:#f8fafc;">
								<summary style="cursor:pointer;font-size:12.5px;font-weight:700;color:#475569;"><?php esc_html_e( 'वैकल्पिक: अलग महत्वपूर्ण परीक्षा बिंदु बॉक्स (हिन्दी)', 'indianagri-quiz-engine' ); ?></summary>
								<div style="margin-top:10px;">
									<?php IAQ_Courses_Admin::render_rich_wp_editor( $topic_hi['exam_points_hi'], 'iaq_topic_exam_points_hi', 'exam_points_hi', 5 ); ?>
								</div>
							</details>
						</div>

						<!-- Live Desktop / Mobile Preview Modal -->
						<div id="iaq-cm-preview-modal" style="display:none;position:fixed;inset:0;z-index:100000;background:rgba(15,23,42,0.72);align-items:center;justify-content:center;padding:20px;">
							<div style="background:#ffffff;border-radius:16px;max-width:960px;width:100%;max-height:90vh;display:flex;flex-direction:column;overflow:hidden;box-shadow:0 24px 64px rgba(0,0,0,0.35);">
								<div style="display:flex;justify-content:space-between;align-items:center;padding:12px 18px;border-bottom:1px solid #e2e8f0;background:#f8fafc;flex-wrap:wrap;gap:10px;">
									<strong style="font-size:14px;color:#0f172a;"><?php esc_html_e( 'Student Textbook Preview', 'indianagri-quiz-engine' ); ?></strong>
									<div style="display:flex;gap:8px;align-items:center;flex-wrap:wrap;">
										<button type="button" class="button iaq-cm-prev-vp is-active" data-vp="desktop">&#128187; <?php esc_html_e( 'Desktop', 'indianagri-quiz-engine' ); ?></button>
										<button type="button" class="button iaq-cm-prev-vp" data-vp="mobile">&#128241; <?php esc_html_e( 'Mobile (375px)', 'indianagri-quiz-engine' ); ?></button>
										<button type="button" class="button iaq-cm-prev-lang is-active" data-plang="en">EN</button>
										<button type="button" class="button iaq-cm-prev-lang" data-plang="hi">हिन्दी</button>
										<button type="button" class="button" id="iaq-cm-close-preview" style="font-weight:700;">&times; <?php esc_html_e( 'Close', 'indianagri-quiz-engine' ); ?></button>
									</div>
								</div>
								<div style="flex:1;overflow-y:auto;padding:20px;background:#e2e8f0;display:flex;justify-content:center;align-items:flex-start;">
									<div id="iaq-cm-preview-frame" style="width:100%;max-width:860px;height:fit-content;background:#ffffff;border-radius:14px;padding:24px;box-sizing:border-box;overflow-x:hidden;box-shadow:0 4px 20px rgba(0,0,0,0.08);transition:max-width 0.2s ease;">
										<h2 id="iaq-cm-preview-title" style="margin:0 0 14px;color:#0f172a;font-size:22px;line-height:1.3;"></h2>
										<div id="iaq-cm-preview-body" class="iaq-crs-notes-body" style="font-size:15px;line-height:1.75;color:#1e293b;"></div>
										<div id="iaq-cm-preview-points-wrap" style="display:none;margin-top:18px;padding:14px 16px;background:#f0fdf4;border-left:4px solid #08783f;border-radius:10px;">
											<strong style="color:#08783f;display:block;margin-bottom:6px;"><?php esc_html_e( 'Important Examination Points', 'indianagri-quiz-engine' ); ?></strong>
											<div id="iaq-cm-preview-points" style="font-size:14px;line-height:1.65;"></div>
										</div>
									</div>
								</div>
							</div>
						</div>

						<style>
							.iaq-blk { margin: 14px 0; padding: 14px 16px; border-radius: 10px; border-left: 4px solid #08783f; background: #f0fdf4; box-sizing: border-box; max-width: 100%; overflow-wrap: break-word; overflow-x: auto; }
							#iaq-cm-preview-frame.is-mobile-preview { padding: 14px !important; border-radius: 22px !important; border: 6px solid #0f172a; }
							#iaq-cm-preview-frame.is-mobile-preview h2 { font-size: 18px !important; line-height: 1.35 !important; }
							#iaq-cm-preview-frame.is-mobile-preview h3 { font-size: 15.5px !important; }
							#iaq-cm-preview-frame.is-mobile-preview .iaq-blk { padding: 11px 12px; margin: 11px 0; font-size: 13.5px; line-height: 1.6; }
							#iaq-cm-preview-frame.is-mobile-preview .iaq-blk ul { padding-left: 18px; margin: 6px 0; }
							#iaq-cm-preview-frame.is-mobile-preview .iaq-blk-comparison table { display: block; width: 100%; overflow-x: auto; -webkit-overflow-scrolling: touch; font-size: 12.5px; border-collapse: collapse; }
							#iaq-cm-preview-frame.is-mobile-preview .iaq-blk-comparison th,
							#iaq-cm-preview-frame.is-mobile-preview .iaq-blk-comparison td { padding: 6px 8px; min-width: 92px; vertical-align: top; }
							#iaq-cm-preview-frame.is-mobile-preview .iaq-blk-flowchart table,
							#iaq-cm-preview-frame.is-mobile-preview .iaq-blk-flowchart tbody,
							#iaq-cm-preview-frame.is-mobile-preview .iaq-blk-flowchart tr,
							#iaq-cm-preview-frame.is-mobile-preview .iaq-blk-flowchart td { display: block !important; width: 100% !important; box-sizing: border-box !important; }
							#iaq-cm-preview-frame.is-mobile-preview .iaq-blk-flowchart tr { margin-bottom: 4px; }
							#iaq-cm-preview-frame.is-mobile-preview .iaq-blk-flowchart td { margin-bottom: 5px; border-radius: 8px; }
							.iaq-blk-title { display: block; margin-bottom: 5px; font-size: 13px; text-transform: uppercase; letter-spacing: 0.4px; }
							.iaq-blk-definition { border-left-color: #08783f; background: #f0fdf4; }
							.iaq-blk-definition .iaq-blk-title { color: #065f46; }
							.iaq-blk-concept { border-left-color: #0284c7; background: #f0f9ff; }
							.iaq-blk-concept .iaq-blk-title { color: #075985; }
							.iaq-blk-exam { border-left-color: #d97706; background: #fffbeb; }
							.iaq-blk-exam .iaq-blk-title { color: #92400e; }
							.iaq-blk-example { border-left-color: #7c3aed; background: #f5f3ff; }
							.iaq-blk-example .iaq-blk-title { color: #5b21b6; }
							.iaq-blk-revision { border-left-color: #0d9488; background: #f0fdfa; }
							.iaq-blk-revision .iaq-blk-title { color: #115e59; }
							.iaq-blk-summary { border-left-color: #15803d; background: #ecfdf5; border: 1px solid #bbf7d0; border-left-width: 4px; }
							.iaq-blk-summary .iaq-blk-title { color: #14532d; }
							.iaq-blk-note { border-left-color: #dc2626; background: #fef2f2; }
							.iaq-blk-note .iaq-blk-title { color: #991b1b; }
							.iaq-blk-authors { border-left-color: #0f766e; background: #f0fdfa; }
							.iaq-blk-authors .iaq-blk-title { color: #115e59; }
							.iaq-blk-facts { border-left-color: #2563eb; background: #eff6ff; }
							.iaq-blk-facts .iaq-blk-title { color: #1e40af; }
							.iaq-blk-scientific { border-left-color: #16a34a; background: #f0fdf4; font-style: italic; }
							.iaq-blk-scientific .iaq-blk-title { color: #166534; font-style: normal; }
							.iaq-blk-formula { border-left-color: #4f46e5; background: #eef2ff; }
							.iaq-blk-formula .iaq-blk-title { color: #3730a3; }
							.iaq-blk-comparison { border-left-color: #475569; background: #f8fafc; }
							.iaq-blk-comparison .iaq-blk-title { color: #1e293b; }
							.iaq-blk-flowchart { border-left-color: #0891b2; background: #ecfeff; }
							.iaq-blk-flowchart .iaq-blk-title { color: #155e75; }
							.iaq-blk-diagram { border-left-color: #059669; background: #f0fdf4; }
							.iaq-blk-diagram .iaq-blk-title { color: #065f46; }
							.iaq-blk-pyq { border-left-color: #7e22ce; background: #faf5ff; }
							.iaq-blk-pyq .iaq-blk-title { color: #6b21a8; }
							.iaq-blk-jrf { border-left-color: #b45309; background: #fffbeb; }
							.iaq-blk-jrf .iaq-blk-title { color: #92400e; }
							.iaq-blk-takeaways { border-left-color: #08783f; background: #ecfdf5; }
							.iaq-blk-takeaways .iaq-blk-title { color: #065f31; }
							.iaq-blk-trick { border-left-color: #e11d48; background: #fff1f2; }
							.iaq-blk-trick .iaq-blk-title { color: #9f1239; }
							.iaq-ce-tabs { display: flex; gap: 6px; padding: 10px 24px; background: #f8fafc; border-bottom: 1px solid #e2e8f0; flex-wrap: wrap; }
							.iaq-ce-tab { border: 1px solid transparent; background: transparent; color: #475569; font-weight: 600; font-size: 13px; padding: 7px 14px; border-radius: 999px; cursor: pointer; }
							.iaq-ce-tab:hover { background: #eef7ea; color: #08783f; }
							.iaq-ce-tab.is-active { background: #dcfce7; color: #065f31; border-color: #bbf7d0; font-weight: 700; }
							.iaq-ce-pane { display: none; }
							.iaq-ce-pane.is-active { display: block; }
							#iaq-ce-main-card.is-focus-mode { position: fixed; inset: 0; z-index: 99999; border-radius: 0; overflow: auto; background: #ffffff; }
							.iaq-cm-prev-vp.is-active, .iaq-cm-prev-lang.is-active { background: #08783f; color: #fff; border-color: #08783f; }
						</style>

						<script>
						(function(){
							var activeLang = 'en';
							var prevLang = 'en';
							var templates = {
								definition: '<div class="iaq-blk iaq-blk-definition"><strong class="iaq-blk-title">Definition</strong><p>Write a clear, concise definition here.</p></div><p></p>',
								concept: '<div class="iaq-blk iaq-blk-concept"><strong class="iaq-blk-title">Key Concept</strong><p>Explain the core scientific concept here.</p></div><p></p>',
								exam: '<div class="iaq-blk iaq-blk-exam"><strong class="iaq-blk-title">Important Exam Point</strong><ul><li>High-yield exam fact for ICAR JRF / AFO / SRF.</li></ul></div><p></p>',
								example: '<div class="iaq-blk iaq-blk-example"><strong class="iaq-blk-title">Example</strong><p>Add a practical agricultural example here.</p></div><p></p>',
								revision: '<div class="iaq-blk iaq-blk-revision"><strong class="iaq-blk-title">Quick Revision</strong><ul><li>Bullet point 1</li><li>Bullet point 2</li></ul></div><p></p>',
								summary: '<div class="iaq-blk iaq-blk-summary"><strong class="iaq-blk-title">Chapter Summary</strong><ul><li>Main takeaway 1</li><li>Main takeaway 2</li></ul></div><p></p>',
								note: '<div class="iaq-blk iaq-blk-note"><strong class="iaq-blk-title">Important Note</strong><p>Insert important clarification here.</p></div><p></p>',
								authors: '<div class="iaq-blk iaq-blk-authors"><strong class="iaq-blk-title">Author\'s Definition</strong><p>"Insert quoted definition here." — Author Name (Year)</p></div><p></p>',
								facts: '<div class="iaq-blk iaq-blk-facts"><strong class="iaq-blk-title">Important Facts</strong><ul><li>Key fact 1</li><li>Key fact 2</li></ul></div><p></p>',
								scientific: '<div class="iaq-blk iaq-blk-scientific"><strong class="iaq-blk-title">Scientific Name</strong><p>Common Name: <em>Genus species</em> (Family: ...)</p></div><p></p>',
								formula: '<div class="iaq-blk iaq-blk-formula"><strong class="iaq-blk-title">Formula</strong><p><strong>Formula Name =</strong> Numerator / Denominator × 100</p></div><p></p>',
								comparison: '<div class="iaq-blk iaq-blk-comparison"><strong class="iaq-blk-title">Comparison Table</strong><table style="width:100%;border-collapse:collapse;margin-top:8px;"><thead><tr><th style="border:1px solid #cbd5e1;padding:7px;background:#e2e8f0;">Feature</th><th style="border:1px solid #cbd5e1;padding:7px;background:#e2e8f0;">Type A</th><th style="border:1px solid #cbd5e1;padding:7px;background:#e2e8f0;">Type B</th></tr></thead><tbody><tr><td style="border:1px solid #cbd5e1;padding:7px;">Characteristic</td><td style="border:1px solid #cbd5e1;padding:7px;">Detail A</td><td style="border:1px solid #cbd5e1;padding:7px;">Detail B</td></tr></tbody></table></div><p></p>',
								flowchart: '<div class="iaq-blk iaq-blk-flowchart"><strong class="iaq-blk-title">Flowchart</strong><p>Step 1 &rarr; Step 2 &rarr; Step 3 &rarr; Final Outcome</p></div><p></p>',
								diagram: '<div class="iaq-blk iaq-blk-diagram"><strong class="iaq-blk-title">Diagram with Caption</strong><p>[Insert image here using Add Media]</p><p><em>Fig: Enter clear figure caption.</em></p></div><p></p>',
								pyq: '<div class="iaq-blk iaq-blk-pyq"><strong class="iaq-blk-title">Previous Year Question (PYQ)</strong><p><strong>Q.</strong> Enter question stem (Exam Year)?</p><p><strong>Ans:</strong> Correct option with short explanation.</p></div><p></p>',
								jrf: '<div class="iaq-blk iaq-blk-jrf"><strong class="iaq-blk-title">JRF Important Points</strong><ul><li>High-probability ICAR JRF / SRF fact.</li></ul></div><p></p>',
								takeaways: '<div class="iaq-blk iaq-blk-takeaways"><strong class="iaq-blk-title">Key Takeaways</strong><ul><li>Takeaway 1</li><li>Takeaway 2</li></ul></div><p></p>',
								trick: '<div class="iaq-blk iaq-blk-trick"><strong class="iaq-blk-title">Memory Trick / Mnemonic</strong><p>Write easy recall shortcut here.</p></div><p></p>',
								checklist: '<ul><li>&#9744; Topic checkpoint 1</li><li>&#9744; Topic checkpoint 2</li></ul><p></p>',
								divider: '<hr /><p></p>',
								table: '<table style="width:100%;border-collapse:collapse;margin:12px 0;"><thead><tr><th style="border:1px solid #cbd5e1;padding:8px;background:#f1f5f9;">Parameter</th><th style="border:1px solid #cbd5e1;padding:8px;background:#f1f5f9;">Details</th></tr></thead><tbody><tr><td style="border:1px solid #cbd5e1;padding:8px;">Crop / Term</td><td style="border:1px solid #cbd5e1;padding:8px;">Value / Description</td></tr></tbody></table><p></p>'
							};
							var templatesHi = {
								definition: '<div class="iaq-blk iaq-blk-definition"><strong class="iaq-blk-title">परिभाषा (Definition)</strong><p>यहाँ सरल और स्पष्ट परिभाषा लिखें।</p></div><p></p>',
								concept: '<div class="iaq-blk iaq-blk-concept"><strong class="iaq-blk-title">मुख्य अवधारणा (Key Concept)</strong><p>यहाँ मुख्य वैज्ञानिक अवधारणा समझाएं।</p></div><p></p>',
								exam: '<div class="iaq-blk iaq-blk-exam"><strong class="iaq-blk-title">महत्वपूर्ण परीक्षा बिंदु (Exam Point)</strong><ul><li>ICAR JRF / AFO / SRF के लिए महत्वपूर्ण तथ्य।</li></ul></div><p></p>',
								example: '<div class="iaq-blk iaq-blk-example"><strong class="iaq-blk-title">उदाहरण (Example)</strong><p>यहाँ व्यावहारिक कृषि उदाहरण लिखें।</p></div><p></p>',
								revision: '<div class="iaq-blk iaq-blk-revision"><strong class="iaq-blk-title">त्वरित रिवीजन (Quick Revision)</strong><ul><li>बिंदु 1</li><li>बिंदु 2</li></ul></div><p></p>',
								summary: '<div class="iaq-blk iaq-blk-summary"><strong class="iaq-blk-title">अध्याय सारांश (Chapter Summary)</strong><ul><li>मुख्य निष्कर्ष 1</li><li>मुख्य निष्कर्ष 2</li></ul></div><p></p>',
								note: '<div class="iaq-blk iaq-blk-note"><strong class="iaq-blk-title">महत्वपूर्ण टिप्पणी (Important Note)</strong><p>यहाँ स्पष्टीकरण लिखें।</p></div><p></p>',
								authors: '<div class="iaq-blk iaq-blk-authors"><strong class="iaq-blk-title">लेखक की परिभाषा</strong><p>"परिभाषा यहाँ लिखें।" — लेखक (वर्ष)</p></div><p></p>',
								facts: '<div class="iaq-blk iaq-blk-facts"><strong class="iaq-blk-title">महत्वपूर्ण तथ्य</strong><ul><li>तथ्य 1</li><li>तथ्य 2</li></ul></div><p></p>',
								scientific: '<div class="iaq-blk iaq-blk-scientific"><strong class="iaq-blk-title">वैज्ञानिक नाम</strong><p>नाम: <em>Genus species</em> (कुल: ...)</p></div><p></p>',
								formula: '<div class="iaq-blk iaq-blk-formula"><strong class="iaq-blk-title">सूत्र (Formula)</strong><p><strong>सूत्र =</strong> अंश / हर × 100</p></div><p></p>',
								comparison: templates.comparison,
								flowchart: '<div class="iaq-blk iaq-blk-flowchart"><strong class="iaq-blk-title">फ्लोचार्ट</strong><p>चरण 1 &rarr; चरण 2 &rarr; चरण 3 &rarr; परिणाम</p></div><p></p>',
								diagram: templates.diagram,
								pyq: '<div class="iaq-blk iaq-blk-pyq"><strong class="iaq-blk-title">पिछले वर्ष का प्रश्न (PYQ)</strong><p><strong>प्र.</strong> प्रश्न यहाँ लिखें?</p><p><strong>उत्तर:</strong> सही विकल्प व संक्षिप्त व्याख्या।</p></div><p></p>',
								jrf: '<div class="iaq-blk iaq-blk-jrf"><strong class="iaq-blk-title">JRF महत्वपूर्ण बिंदु</strong><ul><li>ICAR JRF / SRF हेतु मुख्य तथ्य।</li></ul></div><p></p>',
								takeaways: '<div class="iaq-blk iaq-blk-takeaways"><strong class="iaq-blk-title">मुख्य निष्कर्ष</strong><ul><li>निष्कर्ष 1</li><li>निष्कर्ष 2</li></ul></div><p></p>',
								trick: '<div class="iaq-blk iaq-blk-trick"><strong class="iaq-blk-title">याद रखने की ट्रिक</strong><p>आसान ट्रिक यहाँ लिखें।</p></div><p></p>',
								checklist: templates.checklist,
								divider: templates.divider,
								table: templates.table
							};

							function getEditorHtml(id) {
								if (window.tinymce && tinymce.get(id) && !tinymce.get(id).isHidden()) {
									return tinymce.get(id).getContent();
								}
								var el = document.getElementById(id);
								return el ? el.value : '';
							}
							function insertIntoEditor(id, html) {
								if (window.tinymce && tinymce.get(id) && !tinymce.get(id).isHidden()) {
									tinymce.get(id).execCommand('mceInsertContent', false, html);
								} else {
									var el = document.getElementById(id);
									if (el) el.value += '\n' + html;
								}
							}
							function renderPreview() {
								var titleEl = document.querySelector('input[name="title"]');
								document.getElementById('iaq-cm-preview-title').textContent = titleEl ? titleEl.value : 'Lesson Preview';
								var notesId = (prevLang === 'hi') ? 'iaq_topic_study_notes_hi' : 'iaq_topic_study_notes';
								var ptsId = (prevLang === 'hi') ? 'iaq_topic_exam_points_hi' : 'iaq_topic_exam_points';
								var bodyHtml = getEditorHtml(notesId);
								var ptsHtml = getEditorHtml(ptsId);
								document.getElementById('iaq-cm-preview-body').innerHTML = bodyHtml || '<p style="color:#64748b;">No study notes added for this language yet.</p>';
								var pw = document.getElementById('iaq-cm-preview-points-wrap');
								if (ptsHtml && ptsHtml.replace(/<[^>]+>/g,'').trim().length > 0) {
									pw.style.display = 'block';
									document.getElementById('iaq-cm-preview-points').innerHTML = ptsHtml;
								} else {
									pw.style.display = 'none';
								}
							}

							document.querySelectorAll('.iaq-cm-lang-tab').forEach(function(btn){
								btn.addEventListener('click', function(){
									activeLang = btn.getAttribute('data-lang') || 'en';
									document.querySelectorAll('.iaq-cm-lang-tab').forEach(function(b){
										var act = b === btn;
										b.classList.toggle('iaq-btn-primary', act);
										b.classList.toggle('iaq-btn-outline', !act);
									});
									document.querySelectorAll('.iaq-cm-lang-pane').forEach(function(p){
										p.style.display = (p.getAttribute('data-lang-pane') === activeLang) ? 'block' : 'none';
									});
								});
							});

							document.querySelectorAll('.iaq-cm-insert-blk').forEach(function(btn){
								btn.addEventListener('click', function(){
									var key = btn.getAttribute('data-blk');
									var map = (activeLang === 'hi') ? templatesHi : templates;
									var targetId = (activeLang === 'hi') ? 'iaq_topic_study_notes_hi' : 'iaq_topic_study_notes';
									if (map[key]) insertIntoEditor(targetId, map[key]);
								});
							});

							// Block reorder / duplicate / delete controls inside TinyMCE Visual Editor
							document.querySelectorAll('.iaq-blk-act').forEach(function(btn){
								btn.addEventListener('click', function(){
									var act = btn.getAttribute('data-act');
									var targetId = (activeLang === 'hi') ? 'iaq_topic_study_notes_hi' : 'iaq_topic_study_notes';
									var ed = (window.tinymce && tinymce.get(targetId)) ? tinymce.get(targetId) : null;
									if (!ed || ed.isHidden()) {
										alert('Please switch to the Visual tab to move, duplicate, or delete a block.');
										return;
									}
									var node = ed.selection.getNode();
									var blk = node ? ed.dom.getParent(node, '.iaq-blk') : null;
									if (!blk) {
										alert('Click inside any colored textbook block first.');
										return;
									}
									ed.undoManager.transact(function(){
										if (act === 'del') {
											ed.dom.remove(blk);
										} else if (act === 'dup') {
											var clone = blk.cloneNode(true);
											ed.dom.insertAfter(clone, blk);
										} else if (act === 'up' && blk.previousElementSibling) {
											blk.parentNode.insertBefore(blk, blk.previousElementSibling);
										} else if (act === 'down' && blk.nextElementSibling) {
											ed.dom.insertAfter(blk, blk.nextElementSibling);
										}
									});
									ed.fire('change');
								});
							});

							var modal = document.getElementById('iaq-cm-preview-modal');
							var openBtn = document.getElementById('iaq-cm-open-preview');
							var closeBtn = document.getElementById('iaq-cm-close-preview');
							if (modal && modal.parentNode !== document.body) {
								// Move modal to <body> so hiding the Content Editor tab never hides the preview overlay.
								document.body.appendChild(modal);
							}
							if (openBtn && modal) {
								openBtn.addEventListener('click', function(){
									prevLang = activeLang;
									document.querySelectorAll('.iaq-cm-prev-lang').forEach(function(b){
										b.classList.toggle('is-active', b.getAttribute('data-plang') === prevLang);
									});
									renderPreview();
									modal.style.display = 'flex';
								});
							}
							if (closeBtn && modal) {
								closeBtn.addEventListener('click', function(){ modal.style.display = 'none'; });
								modal.addEventListener('click', function(e){
									if (e.target === modal) modal.style.display = 'none';
								});
								document.addEventListener('keydown', function(e){
									if (e.key === 'Escape' && modal.style.display === 'flex') modal.style.display = 'none';
								});
							}
							document.querySelectorAll('.iaq-cm-prev-vp').forEach(function(btn){
								btn.addEventListener('click', function(){
									document.querySelectorAll('.iaq-cm-prev-vp').forEach(function(b){ b.classList.toggle('is-active', b === btn); });
									var frame = document.getElementById('iaq-cm-preview-frame');
									var isMob = btn.getAttribute('data-vp') === 'mobile';
									frame.style.maxWidth = isMob ? '375px' : '860px';
									frame.classList.toggle('is-mobile-preview', isMob);
								});
							});
							document.querySelectorAll('.iaq-cm-prev-lang').forEach(function(btn){
								btn.addEventListener('click', function(){
									prevLang = btn.getAttribute('data-plang') || 'en';
									document.querySelectorAll('.iaq-cm-prev-lang').forEach(function(b){ b.classList.toggle('is-active', b === btn); });
									renderPreview();
								});
							});

							// 5-Tab Chapter Editor navigation
							document.querySelectorAll('.iaq-ce-tab').forEach(function(tab){
								tab.addEventListener('click', function(){
									var target = tab.getAttribute('data-ce-tab');
									document.querySelectorAll('.iaq-ce-tab').forEach(function(t){ t.classList.toggle('is-active', t === tab); });
									document.querySelectorAll('.iaq-ce-pane').forEach(function(p){ p.classList.toggle('is-active', p.getAttribute('data-ce-pane') === target); });
									if (target === 'preview' && openBtn) {
										openBtn.click();
									}
								});
							});

							// Distraction-Free Focus Mode toggle
							var focusBtn = document.getElementById('iaq-ce-focus-toggle');
							var mainCard = document.getElementById('iaq-ce-main-card');
							if (focusBtn && mainCard) {
								focusBtn.addEventListener('click', function(){
									var active = mainCard.classList.toggle('is-focus-mode');
									focusBtn.textContent = active ? '✕ Exit Focus' : '⛶ Focus Mode';
								});
							}

							// Force Visual (TinyMCE) mode on load + clear Saved vs Unsaved status tracking
							var autoStatus = document.getElementById('iaq-ce-autosave-status');
							var isDirty = false;
							function setStatus(text, type) {
								if (!autoStatus) return;
								autoStatus.textContent = text;
								if (type === 'dirty') {
									autoStatus.style.color = '#92400e';
									autoStatus.style.background = '#fffbeb';
									autoStatus.style.borderColor = '#fde68a';
								} else if (type === 'draft') {
									autoStatus.style.color = '#075985';
									autoStatus.style.background = '#f0f9ff';
									autoStatus.style.borderColor = '#bae6fd';
								} else {
									autoStatus.style.color = '#08783f';
									autoStatus.style.background = '#ecfdf5';
									autoStatus.style.borderColor = '#bbf7d0';
								}
							}
							function markDirty() {
								if (!isDirty) {
									isDirty = true;
									setStatus('● Unsaved changes', 'dirty');
								}
							}
							var titleInput = document.querySelector('input[name="title"]');
							if (titleInput) titleInput.addEventListener('input', markDirty);

							// Ensure WordPress Visual tab opens by default instead of plain-text Code tab
							setTimeout(function(){
								['iaq_topic_study_notes', 'iaq_topic_study_notes_hi'].forEach(function(id){
									var tmceBtn = document.getElementById(id + '-tmce');
									if (tmceBtn && document.getElementById('wp-' + id + '-wrap') && document.getElementById('wp-' + id + '-wrap').classList.contains('html-active')) {
										tmceBtn.click();
									}
									if (window.tinymce && tinymce.get(id)) {
										tinymce.get(id).on('input change keyup', markDirty);
									}
									var ta = document.getElementById(id);
									if (ta) ta.addEventListener('input', markDirty);
								});
							}, 350);

							var draftKey = 'iaq_ch_draft_' + <?php echo (int) $topic->id; ?>;
							setInterval(function(){
								if (!isDirty) return;
								try {
									var payload = {
										en: getEditorHtml('iaq_topic_study_notes'),
										hi: getEditorHtml('iaq_topic_study_notes_hi'),
										ts: new Date().toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' })
									};
									localStorage.setItem(draftKey, JSON.stringify(payload));
									setStatus('● Unsaved changes • Draft saved ' + payload.ts, 'draft');
								} catch (e) {}
							}, 10000);
						})();
						</script>
							</div><!-- /data-ce-pane="content" -->

							<!-- TAB 3: MEDIA (Diagrams, PDF, Video) -->
							<div class="iaq-ce-pane" data-ce-pane="media">

						<div class="iaq-form-group">
							<label><?php esc_html_e( 'Scientific Diagrams / Images (URL | Optional Caption per line)', 'indianagri-quiz-engine' ); ?></label>
							<div style="display:flex;gap:8px;align-items:flex-start;">
								<textarea name="diagram_urls_text" id="iaq-topic-diagrams-input" rows="3" class="iaq-textarea iaq-full-width" placeholder="https://example.com/soil-profile.png | Soil Horizon Diagram"><?php echo esc_textarea( $diagrams_text ); ?></textarea>
								<button type="button" class="iaq-btn iaq-btn-outline iaq-cm-media-pick" data-target="#iaq-topic-diagrams-input" data-append="1" data-title="Add Scientific Diagram"><?php esc_html_e( '+ Add Diagram', 'indianagri-quiz-engine' ); ?></button>
							</div>
						</div>

						<div class="iaq-form-group">
							<label><?php esc_html_e( 'PDF Study Document URL', 'indianagri-quiz-engine' ); ?></label>
							<div style="display:flex;gap:8px;">
								<input type="url" name="pdf_url" id="iaq-topic-pdf-input" class="iaq-input iaq-full-width" value="<?php echo esc_attr( $topic->pdf_url ); ?>" placeholder="https://.../notes.pdf">
								<button type="button" class="iaq-btn iaq-btn-outline iaq-cm-media-pick" data-target="#iaq-topic-pdf-input" data-title="Select PDF Document"><?php esc_html_e( 'Upload PDF', 'indianagri-quiz-engine' ); ?></button>
							</div>
						</div>

						<div style="display:grid;grid-template-columns:1fr 1fr;gap:12px;">
							<div class="iaq-form-group">
								<label><?php esc_html_e( 'YouTube Lecture URL', 'indianagri-quiz-engine' ); ?></label>
								<input type="url" name="youtube_url" class="iaq-input iaq-full-width" value="<?php echo esc_attr( $topic->youtube_url ); ?>" placeholder="https://www.youtube.com/watch?v=...">
							</div>
							<div class="iaq-form-group">
								<label><?php esc_html_e( 'Direct Video URL (MP4)', 'indianagri-quiz-engine' ); ?></label>
								<input type="url" name="video_url" class="iaq-input iaq-full-width" value="<?php echo esc_attr( $topic->video_url ); ?>" placeholder="https://.../lecture.mp4">
							</div>
						</div>

						<div style="margin-top:16px;">
							<button type="submit" name="iaq_save_course_topic" class="iaq-btn iaq-btn-primary">
								<?php esc_html_e( 'Save Chapter Media', 'indianagri-quiz-engine' ); ?>
							</button>
						</div>
							</div><!-- /data-ce-pane="media" -->

							<!-- TAB 4: SETTINGS -->
							<div class="iaq-ce-pane" data-ce-pane="settings">
								<div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(220px,1fr));gap:16px;max-width:720px;">
									<div class="iaq-form-group">
										<label><?php esc_html_e( 'Estimated Reading Time (Minutes)', 'indianagri-quiz-engine' ); ?></label>
										<input type="number" min="1" name="estimated_minutes" class="iaq-input iaq-full-width" value="<?php echo esc_attr( $topic->estimated_minutes ); ?>">
									</div>
									<div class="iaq-form-group">
										<label><?php esc_html_e( 'Chapter Status', 'indianagri-quiz-engine' ); ?></label>
										<select name="status" class="iaq-select iaq-full-width">
											<option value="published" <?php selected( $topic->status, 'published' ); ?>><?php esc_html_e( 'Published', 'indianagri-quiz-engine' ); ?></option>
											<option value="draft" <?php selected( $topic->status, 'draft' ); ?>><?php esc_html_e( 'Draft', 'indianagri-quiz-engine' ); ?></option>
										</select>
									</div>
								</div>
								<div class="iaq-form-group" style="margin-top:8px;">
									<label style="font-weight:600;cursor:pointer;">
										<input type="checkbox" name="is_free_preview" value="1" <?php checked( ! empty( $topic->is_free_preview ) ); ?>>
										<?php esc_html_e( 'Free Preview Chapter (Allow non-subscribed students to read this chapter)', 'indianagri-quiz-engine' ); ?>
									</label>
								</div>
								<div style="margin-top:16px;">
									<button type="submit" name="iaq_save_course_topic" class="iaq-btn iaq-btn-primary">
										<?php esc_html_e( 'Save Chapter Settings', 'indianagri-quiz-engine' ); ?>
									</button>
								</div>
							</div><!-- /data-ce-pane="settings" -->

							<!-- TAB 5: PREVIEW LAUNCHER -->
							<div class="iaq-ce-pane" data-ce-pane="preview">
								<div style="text-align:center;padding:30px 16px;">
									<p style="font-size:14px;color:#475569;margin-bottom:14px;"><?php esc_html_e( 'Preview your formatted Chapter in Desktop or Mobile view before publishing.', 'indianagri-quiz-engine' ); ?></p>
									<button type="button" class="iaq-btn iaq-btn-primary" onclick="document.getElementById('iaq-cm-open-preview').click();">&#128065; <?php esc_html_e( 'Open Live Desktop / Mobile Preview', 'indianagri-quiz-engine' ); ?></button>
								</div>
							</div><!-- /data-ce-pane="preview" -->

							<!-- TAB 6: CHAPTER REVISION HISTORY -->
							<div class="iaq-ce-pane" data-ce-pane="history">
								<?php
								$topic_revs = method_exists( 'IAQ_Courses', 'get_topic_revisions' ) ? IAQ_Courses::get_topic_revisions( (int) $topic->id ) : array();
								if ( empty( $topic_revs ) ) :
									?>
									<p style="color:#64748b;font-size:13.5px;padding:18px 0;"><?php esc_html_e( 'No previous revisions yet. Every time you click Save Chapter, a backup snapshot is stored automatically (up to 10 revisions).', 'indianagri-quiz-engine' ); ?></p>
								<?php else : ?>
									<table class="widefat striped" style="border:1px solid #e2e8f0;border-radius:10px;overflow:hidden;">
										<thead>
											<tr>
												<th style="padding:10px 14px;"><?php esc_html_e( 'Saved At', 'indianagri-quiz-engine' ); ?></th>
												<th style="padding:10px 14px;"><?php esc_html_e( 'Author', 'indianagri-quiz-engine' ); ?></th>
												<th style="padding:10px 14px;"><?php esc_html_e( 'Title', 'indianagri-quiz-engine' ); ?></th>
												<th style="padding:10px 14px;text-align:right;"><?php esc_html_e( 'Action', 'indianagri-quiz-engine' ); ?></th>
											</tr>
										</thead>
										<tbody>
											<?php foreach ( $topic_revs as $rev ) :
												$restore_url = wp_nonce_url(
													admin_url( 'admin.php?page=iaq-course-curriculum&course_id=' . absint( $topic->course_id ) . '&iaq_course_action=restore_topic_rev&topic_id=' . absint( $topic->id ) . '&rev_id=' . rawurlencode( (string) ( $rev['rev_id'] ?? '' ) ) ),
													'iaq_restore_rev_' . absint( $topic->id )
												);
												?>
												<tr>
													<td style="padding:10px 14px;font-weight:600;"><?php echo esc_html( (string) ( $rev['saved_at'] ?? '' ) ); ?></td>
													<td style="padding:10px 14px;"><?php echo esc_html( (string) ( $rev['author'] ?? 'Admin' ) ); ?></td>
													<td style="padding:10px 14px;"><?php echo esc_html( (string) ( $rev['title'] ?? '' ) ); ?></td>
													<td style="padding:10px 14px;text-align:right;">
														<a href="<?php echo esc_url( $restore_url ); ?>" class="button button-small" onclick="return confirm('Restore this chapter to the selected revision? The current version will also be saved in History.');"><?php esc_html_e( 'Restore', 'indianagri-quiz-engine' ); ?></a>
													</td>
												</tr>
											<?php endforeach; ?>
										</tbody>
									</table>
								<?php endif; ?>
							</div><!-- /data-ce-pane="history" -->
						</form><!-- /#iaq-topic-content-form -->

						<!-- TAB 2: MCQs (Full clean workspace outside main chapter form!) -->
						<div class="iaq-ce-pane" data-ce-pane="mcqs">
				<div class="iaq-card" style="margin-bottom:16px;">
					<div class="iaq-card-header">
						<h2><?php esc_html_e( 'Attached Topic MCQs & Tests', 'indianagri-quiz-engine' ); ?></h2>
					</div>
					<div class="iaq-card-body">
						<?php if ( empty( $topic_quizzes ) ) : ?>
							<p style="color:#64748b;font-size:13px;"><?php esc_html_e( 'No MCQs or Topic Tests attached yet. Use the panels below to create, bulk import, or assign existing questions.', 'indianagri-quiz-engine' ); ?></p>
						<?php else : ?>
							<?php foreach ( $topic_quizzes as $tq ) : ?>
								<div style="display:flex;justify-content:space-between;align-items:center;padding:10px;border:1px solid #e2e8f0;border-radius:8px;margin-bottom:8px;gap:8px;flex-wrap:wrap;">
									<div>
										<span class="iaq-cm-pill <?php echo 'test' === $tq->item_role ? 'iaq-cm-pill-blue' : 'iaq-cm-pill-green'; ?>"><?php echo 'test' === $tq->item_role ? esc_html__( 'Topic Test', 'indianagri-quiz-engine' ) : esc_html__( 'Practice MCQs', 'indianagri-quiz-engine' ); ?></span>
										<strong style="margin-left:6px;"><?php echo esc_html( ! empty( $tq->title_override ) ? $tq->title_override : $tq->quiz_title ); ?></strong>
										<div style="font-size:12px;color:#64748b;margin-top:2px;"><?php printf( esc_html__( '%d Questions • %s Marks', 'indianagri-quiz-engine' ), (int) $tq->total_questions, esc_html( $tq->total_marks ) ); ?></div>
									</div>
									<div style="display:flex;gap:6px;">
										<a href="<?php echo esc_url( admin_url( 'admin.php?page=iaq-quizzes&action=manage_questions&id=' . $tq->quiz_id ) ); ?>" class="iaq-btn iaq-btn-outline" style="padding:4px 8px;font-size:11px;"><?php esc_html_e( 'Manage Qs', 'indianagri-quiz-engine' ); ?></a>
										<a href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin.php?page=iaq-course-curriculum&course_id=' . $topic->course_id . '&iaq_course_action=unlink_topic_quiz&topic_id=' . $topic->id . '&quiz_id=' . $tq->quiz_id ), 'iaq_unlink_topic_quiz_' . $topic->id . '_' . $tq->quiz_id ) ); ?>" class="iaq-btn iaq-btn-outline" style="padding:4px 8px;font-size:11px;color:#b91c1c;"><?php esc_html_e( 'Unlink', 'indianagri-quiz-engine' ); ?></a>
									</div>
								</div>
							<?php endforeach; ?>
						<?php endif; ?>

						<form method="post" action="" style="margin-top:12px;padding-top:12px;border-top:1px solid #e2e8f0;">
							<?php wp_nonce_field( 'iaq_topic_mcq_nonce' ); ?>
							<input type="hidden" name="course_id" value="<?php echo esc_attr( $topic->course_id ); ?>">
							<input type="hidden" name="topic_id" value="<?php echo esc_attr( $topic->id ); ?>">
							<label style="font-size:12px;font-weight:700;display:block;margin-bottom:6px;"><?php esc_html_e( 'Link Existing IAQ Practice Set / Topic Test (Zero Duplication)', 'indianagri-quiz-engine' ); ?></label>
							<select name="quiz_id" class="iaq-select iaq-full-width" style="margin-bottom:8px;" required>
								<option value=""><?php esc_html_e( '— Select Existing Quiz —', 'indianagri-quiz-engine' ); ?></option>
								<?php foreach ( $all_quizzes as $qz ) : ?>
									<option value="<?php echo esc_attr( $qz->id ); ?>"><?php echo esc_html( $qz->title . ' (' . (int) $qz->total_questions . ' Qs)' ); ?></option>
								<?php endforeach; ?>
							</select>
							<div style="display:flex;gap:8px;">
								<select name="item_role" class="iaq-select">
									<option value="practice"><?php esc_html_e( 'Topic Practice MCQs', 'indianagri-quiz-engine' ); ?></option>
									<option value="test"><?php esc_html_e( 'Topic Test', 'indianagri-quiz-engine' ); ?></option>
								</select>
								<button type="submit" name="iaq_link_topic_quiz" class="iaq-btn iaq-btn-outline" style="flex:1;"><?php esc_html_e( 'Link Quiz', 'indianagri-quiz-engine' ); ?></button>
							</div>
						</form>
					</div>
				</div>

				<!-- Bulk Import CSV/JSON into Topic -->
				<div class="iaq-card" style="margin-bottom:16px;">
					<div class="iaq-card-header"><h2><?php esc_html_e( 'Bulk Import MCQs (CSV / JSON)', 'indianagri-quiz-engine' ); ?></h2></div>
					<div class="iaq-card-body">
						<form method="post" enctype="multipart/form-data" action="">
							<?php wp_nonce_field( 'iaq_topic_mcq_nonce' ); ?>
							<input type="hidden" name="course_id" value="<?php echo esc_attr( $topic->course_id ); ?>">
							<input type="hidden" name="topic_id" value="<?php echo esc_attr( $topic->id ); ?>">
							<select name="item_role" class="iaq-select iaq-full-width" style="margin-bottom:8px;">
								<option value="practice"><?php esc_html_e( 'Import into Topic Practice MCQs', 'indianagri-quiz-engine' ); ?></option>
								<option value="test"><?php esc_html_e( 'Import into Topic Test', 'indianagri-quiz-engine' ); ?></option>
							</select>
							<input type="file" name="import_file" accept=".csv,.json" required style="margin-bottom:10px;width:100%;">
							<button type="submit" name="iaq_bulk_import_topic_mcqs" class="iaq-btn iaq-btn-primary iaq-full-width"><?php esc_html_e( 'Upload & Import MCQs', 'indianagri-quiz-engine' ); ?></button>
						</form>
					</div>
				</div>

				<!-- Create New MCQ directly inside Topic -->
				<div class="iaq-card" style="margin-bottom:16px;">
					<div class="iaq-card-header"><h2><?php esc_html_e( 'Create New MCQ for Topic', 'indianagri-quiz-engine' ); ?></h2></div>
					<div class="iaq-card-body">
						<form method="post" action="">
							<?php wp_nonce_field( 'iaq_topic_mcq_nonce' ); ?>
							<input type="hidden" name="course_id" value="<?php echo esc_attr( $topic->course_id ); ?>">
							<input type="hidden" name="topic_id" value="<?php echo esc_attr( $topic->id ); ?>">
							<div style="display:flex;gap:8px;margin-bottom:8px;">
								<select name="qb_subject_id" class="iaq-select" style="flex:1;">
									<?php foreach ( $qb_subjects as $qbs ) : ?>
										<option value="<?php echo esc_attr( $qbs->id ); ?>"><?php echo esc_html( $qbs->name ); ?></option>
									<?php endforeach; ?>
								</select>
								<select name="difficulty" class="iaq-select">
									<option value="easy"><?php esc_html_e( 'Easy', 'indianagri-quiz-engine' ); ?></option>
									<option value="medium" selected><?php esc_html_e( 'Medium', 'indianagri-quiz-engine' ); ?></option>
									<option value="hard"><?php esc_html_e( 'Hard', 'indianagri-quiz-engine' ); ?></option>
								</select>
							</div>
							<textarea name="question_text" rows="2" class="iaq-textarea iaq-full-width" placeholder="<?php esc_attr_e( 'Enter question stem...', 'indianagri-quiz-engine' ); ?>" required style="margin-bottom:6px;"></textarea>
							<input type="text" name="option_a" class="iaq-input iaq-full-width" placeholder="Option A" required style="margin-bottom:4px;">
							<input type="text" name="option_b" class="iaq-input iaq-full-width" placeholder="Option B" required style="margin-bottom:4px;">
							<input type="text" name="option_c" class="iaq-input iaq-full-width" placeholder="Option C" required style="margin-bottom:4px;">
							<input type="text" name="option_d" class="iaq-input iaq-full-width" placeholder="Option D" required style="margin-bottom:6px;">
							<div style="display:grid;grid-template-columns:1fr 1fr 1fr;gap:6px;margin-bottom:6px;">
								<select name="correct_option" class="iaq-select"><option value="A">Ans: A</option><option value="B">Ans: B</option><option value="C">Ans: C</option><option value="D">Ans: D</option></select>
								<input type="number" step="0.25" name="marks" class="iaq-input" value="1" title="Marks">
								<input type="number" step="0.25" name="negative_marks" class="iaq-input" value="0.25" title="Negative Marks">
							</div>
							<textarea name="explanation" rows="2" class="iaq-textarea iaq-full-width" placeholder="<?php esc_attr_e( 'Scientific explanation & examination note...', 'indianagri-quiz-engine' ); ?>" style="margin-bottom:8px;"></textarea>
							<button type="submit" name="iaq_create_topic_mcq" class="iaq-btn iaq-btn-primary iaq-full-width"><?php esc_html_e( '+ Add MCQ to Topic', 'indianagri-quiz-engine' ); ?></button>
						</form>
					</div>
				</div>

				<!-- Assign Existing Question Bank MCQs (with Subject + Keyword Live Search) -->
				<div class="iaq-card">
					<div class="iaq-card-header"><h2><?php esc_html_e( 'Assign Existing Question Bank MCQs', 'indianagri-quiz-engine' ); ?></h2></div>
					<div class="iaq-card-body">
						<div style="display:grid;grid-template-columns:1fr 1fr;gap:6px;margin-bottom:8px;">
							<select id="iaq-qb-subj-filter" class="iaq-select" style="font-size:12px;">
								<option value="0"><?php esc_html_e( 'All Subjects', 'indianagri-quiz-engine' ); ?></option>
								<?php foreach ( $qb_subjects as $qbs ) : ?>
									<option value="<?php echo esc_attr( $qbs->id ); ?>" <?php selected( $qb_subject_id, $qbs->id ); ?>><?php echo esc_html( $qbs->name ); ?></option>
								<?php endforeach; ?>
							</select>
							<input type="search" id="iaq-qb-search-input" class="iaq-input" placeholder="<?php esc_attr_e( 'Search MCQ text...', 'indianagri-quiz-engine' ); ?>" style="font-size:12px;">
						</div>
						<form method="post" action="">
							<?php wp_nonce_field( 'iaq_topic_mcq_nonce' ); ?>
							<input type="hidden" name="course_id" value="<?php echo esc_attr( $topic->course_id ); ?>">
							<input type="hidden" name="topic_id" value="<?php echo esc_attr( $topic->id ); ?>">
							<div id="iaq-qb-results-list" style="max-height:210px;overflow-y:auto;border:1px solid #e2e8f0;border-radius:8px;padding:8px;margin-bottom:10px;">
								<?php if ( empty( $qb_questions ) ) : ?>
									<div style="font-size:12px;color:#64748b;padding:8px;"><?php esc_html_e( 'No matching Question Bank MCQs found.', 'indianagri-quiz-engine' ); ?></div>
								<?php else : ?>
									<?php foreach ( $qb_questions as $qbq ) : ?>
										<label style="display:block;font-size:12px;padding:5px 0;border-bottom:1px solid #f1f5f9;cursor:pointer;">
											<input type="checkbox" name="question_ids[]" value="<?php echo esc_attr( $qbq->id ); ?>">
											<?php echo esc_html( wp_trim_words( wp_strip_all_tags( $qbq->question_text ), 12 ) ); ?>
										</label>
									<?php endforeach; ?>
								<?php endif; ?>
							</div>
							<div style="display:flex;gap:8px;">
								<select name="item_role" class="iaq-select" style="font-size:12px;">
									<option value="practice"><?php esc_html_e( 'Practice MCQs', 'indianagri-quiz-engine' ); ?></option>
									<option value="test"><?php esc_html_e( 'Topic Test', 'indianagri-quiz-engine' ); ?></option>
								</select>
								<button type="submit" name="iaq_assign_topic_qb_question" class="iaq-btn iaq-btn-outline" style="flex:1;"><?php esc_html_e( 'Assign Selected MCQs', 'indianagri-quiz-engine' ); ?></button>
							</div>
						</form>
					</div>
				</div>
			</div>
		</div>
		</div>
		<?php endif; ?>
		</div>

	<?php
	// =========================================================================
	// TAB 3B: MODERN CURRICULUM BUILDER (SCREENSHOT 2 ARCHITECTURE)
	// =========================================================================
	elseif ( 'curriculum' === $course_tab ) :
		$active_course = $course_id ? IAQ_Courses::get_course( $course_id ) : null;
		$curriculum    = $active_course ? IAQ_Courses::get_course_curriculum( $active_course->id, 0, false ) : array( 'semesters' => array(), 'stats' => array() );
		$iaq_subjects  = IAQ_Question_Bank::get_subjects();
		$all_quizzes   = IAQ_Quiz_Builder::get_quizzes( array( 'per_page' => 200, 'orderby' => 'title', 'order' => 'ASC' ) );
		$semesters     = isset( $curriculum['semesters'] ) ? $curriculum['semesters'] : array();
		$has_multi_sem = count( $semesters ) > 1 || ( 1 === count( $semesters ) && 'Main Curriculum' !== $semesters[0]->title );
		$preview_url   = $active_course ? IAQ_Courses::get_url( 'course', array( 'course_id' => $active_course->id ) ) : '';
		?>
		<div class="iaq-cb-shell">
			<!-- Distraction-Free 3-Step Course Builder Topbar -->
			<div class="iaq-cb-topbar">
				<div class="iaq-cb-brand">
					<span class="iaq-cb-brand-mark"><span class="dashicons dashicons-welcome-learn-more"></span></span>
					<span><?php esc_html_e( 'Course Builder', 'indianagri-quiz-engine' ); ?></span>
				</div>

				<div class="iaq-cb-stepper">
					<?php if ( $active_course ) : ?>
						<a href="<?php echo esc_url( admin_url( 'admin.php?page=iaq-add-course&course_id=' . $active_course->id . '&step=basics' ) ); ?>" class="iaq-cb-step is-done">
							<span class="iaq-cb-step-num">1</span>
							<span><?php esc_html_e( 'Basics', 'indianagri-quiz-engine' ); ?></span>
						</a>
					<?php else : ?>
						<a href="<?php echo esc_url( admin_url( 'admin.php?page=iaq-add-course' ) ); ?>" class="iaq-cb-step">
							<span class="iaq-cb-step-num">1</span>
							<span><?php esc_html_e( 'Basics', 'indianagri-quiz-engine' ); ?></span>
						</a>
					<?php endif; ?>
					<span class="iaq-cb-step-line"></span>
					<span class="iaq-cb-step is-active">
						<span class="iaq-cb-step-num">2</span>
						<span><?php esc_html_e( 'Curriculum', 'indianagri-quiz-engine' ); ?></span>
					</span>
					<span class="iaq-cb-step-line"></span>
					<?php if ( $active_course ) : ?>
						<a href="<?php echo esc_url( admin_url( 'admin.php?page=iaq-add-course&course_id=' . $active_course->id . '&step=additional' ) ); ?>" class="iaq-cb-step">
							<span class="iaq-cb-step-num">3</span>
							<span><?php esc_html_e( 'Additional', 'indianagri-quiz-engine' ); ?></span>
						</a>
					<?php else : ?>
						<span class="iaq-cb-step" style="opacity:0.55;cursor:default;">
							<span class="iaq-cb-step-num">3</span>
							<span><?php esc_html_e( 'Additional', 'indianagri-quiz-engine' ); ?></span>
						</span>
					<?php endif; ?>
				</div>

				<div class="iaq-cb-top-actions">
					<?php if ( ! empty( $preview_url ) ) : ?>
						<a href="<?php echo esc_url( $preview_url ); ?>" target="_blank" rel="noopener noreferrer" class="iaq-btn iaq-btn-outline" style="padding:6px 12px;font-size:12.5px;">
							<?php esc_html_e( 'Preview', 'indianagri-quiz-engine' ); ?> &#8599;
						</a>
					<?php endif; ?>
					<?php if ( $active_course ) : ?>
						<a href="<?php echo esc_url( admin_url( 'admin.php?page=iaq-add-course&course_id=' . $active_course->id . '&step=additional' ) ); ?>" class="iaq-btn iaq-btn-primary" style="padding:7px 14px;font-size:12.5px;">
							<?php esc_html_e( 'Next: Additional →', 'indianagri-quiz-engine' ); ?>
						</a>
					<?php endif; ?>
					<a href="<?php echo esc_url( admin_url( 'admin.php?page=iaq-courses' ) ); ?>" class="iaq-btn iaq-btn-outline" title="<?php esc_attr_e( 'Back to All Courses', 'indianagri-quiz-engine' ); ?>" style="padding:6px 10px;font-size:15px;line-height:1;">&times;</a>
				</div>
			</div>

			<div class="iaq-cb-curr-canvas">
				<div class="iaq-cb-curr-head">
					<div style="display:flex;align-items:center;gap:12px;flex-wrap:wrap;">
						<?php if ( $active_course ) : ?>
							<a href="<?php echo esc_url( admin_url( 'admin.php?page=iaq-add-course&course_id=' . $active_course->id . '&step=basics' ) ); ?>" class="iaq-cb-pill-btn" title="<?php esc_attr_e( 'Back to Basics', 'indianagri-quiz-engine' ); ?>">&larr;</a>
						<?php endif; ?>
						<h2 style="margin:0;font-size:18px;color:#0f172a;"><?php esc_html_e( 'Curriculum', 'indianagri-quiz-engine' ); ?></h2>
						<form method="get" action="<?php echo esc_url( admin_url( 'admin.php' ) ); ?>" style="display:inline-flex;">
							<input type="hidden" name="page" value="iaq-course-curriculum">
							<select name="course_id" class="iaq-select" onchange="this.form.submit()" style="min-width:240px;font-size:12.5px;">
								<?php if ( empty( $all_courses ) ) : ?>
									<option value="0"><?php esc_html_e( 'No courses found — Create one first', 'indianagri-quiz-engine' ); ?></option>
								<?php else : ?>
									<?php foreach ( $all_courses as $ac ) : ?>
										<option value="<?php echo esc_attr( $ac->id ); ?>" <?php selected( $course_id, $ac->id ); ?>><?php echo esc_html( $ac->title ); ?></option>
									<?php endforeach; ?>
								<?php endif; ?>
							</select>
						</form>
					</div>

					<?php if ( $active_course ) : ?>
						<div style="display:flex;gap:10px;align-items:center;flex-wrap:wrap;">
							<button type="button" class="iaq-cb-pill-btn iaq-cm-toggle-next" data-target="#iaq-add-semester-form">+ <?php esc_html_e( 'Add Semester', 'indianagri-quiz-engine' ); ?></button>
							<button type="button" class="iaq-cb-pill-btn iaq-cb-expand-all"><?php esc_html_e( 'Expand All', 'indianagri-quiz-engine' ); ?></button>
						</div>
					<?php endif; ?>
				</div>

				<?php if ( $active_course ) : ?>
					<!-- Optional Add Semester Form -->
					<form method="post" action="" id="iaq-add-semester-form" class="iaq-cm-inline-form" style="display:none;margin-bottom:16px;">
						<?php wp_nonce_field( 'iaq_course_curriculum_nonce' ); ?>
						<input type="hidden" name="course_id" value="<?php echo esc_attr( $active_course->id ); ?>">
						<input type="text" name="title" class="iaq-input" style="min-width:260px;" placeholder="<?php esc_attr_e( 'e.g. Semester I', 'indianagri-quiz-engine' ); ?>" required>
						<input type="text" name="description" class="iaq-input" style="min-width:200px;" placeholder="<?php esc_attr_e( 'Optional description...', 'indianagri-quiz-engine' ); ?>">
						<button type="submit" name="iaq_save_course_semester" class="iaq-btn iaq-btn-primary"><?php esc_html_e( 'Save Semester', 'indianagri-quiz-engine' ); ?></button>
					</form>

					<?php
					// If no semester exists yet, allow adding the very first Subject directly (backend auto-creates default Semester)!
					if ( empty( $semesters ) ) :
						?>
						<div class="iaq-cb-panel" style="text-align:center;padding:34px 24px;">
							<h3 style="margin:0 0 6px;font-size:17px;color:#0f172a;"><?php esc_html_e( 'Add Your First Subject & Chapters', 'indianagri-quiz-engine' ); ?></h3>
							<p style="margin:0 0 18px;font-size:13px;color:#64748b;"><?php esc_html_e( 'Create subjects inside this course, then add Chapters/Lessons (text, PDFs, diagrams, videos) and MCQs inside each subject.', 'indianagri-quiz-engine' ); ?></p>
							<form method="post" action="" class="iaq-cm-inline-form" style="justify-content:center;max-width:620px;margin:0 auto;">
								<?php wp_nonce_field( 'iaq_course_curriculum_nonce' ); ?>
								<input type="hidden" name="course_id" value="<?php echo esc_attr( $active_course->id ); ?>">
								<input type="text" name="title" class="iaq-input" style="min-width:260px;" placeholder="<?php esc_attr_e( 'Subject Name (e.g. Fundamentals of Agronomy)', 'indianagri-quiz-engine' ); ?>" required>
								<select name="linked_subject_id" class="iaq-select">
									<option value="0"><?php esc_html_e( '— Link IAQ Subject (Optional) —', 'indianagri-quiz-engine' ); ?></option>
									<?php foreach ( $iaq_subjects as $isub ) : ?>
										<option value="<?php echo esc_attr( $isub->id ); ?>"><?php echo esc_html( $isub->name ); ?></option>
									<?php endforeach; ?>
								</select>
								<button type="submit" name="iaq_save_course_subject" class="iaq-btn iaq-btn-primary">+ <?php esc_html_e( 'Add Subject', 'indianagri-quiz-engine' ); ?></button>
							</form>
						</div>
					<?php else : ?>
						<div data-iaq-drag-list="semester">
							<?php foreach ( $semesters as $sem_idx => $sem ) : ?>
								<?php if ( $has_multi_sem ) : ?>
									<div class="iaq-cm-semester-box" style="margin-bottom:14px;" draggable="true" data-iaq-drag-item="semester" data-item-id="<?php echo esc_attr( $sem->id ); ?>">
										<div class="iaq-cm-node-head">
											<div class="iaq-cm-node-left">
												<span class="iaq-cm-drag-handle" title="Drag to reorder">&#8942;&#8942;</span>
												<strong style="font-size:14.5px;color:#0f172a;"><?php echo esc_html( $sem->title ); ?></strong>
												<span class="iaq-cm-pill iaq-cm-pill-green"><?php printf( esc_html__( '%d Subjects • %d Lessons', 'indianagri-quiz-engine' ), count( $sem->subjects ), (int) $sem->total_topics ); ?></span>
											</div>
											<div style="display:flex;gap:6px;flex-wrap:wrap;">
												<button type="button" class="iaq-cb-pill-btn iaq-cm-toggle-next" data-target="#iaq-edit-sem-<?php echo esc_attr( $sem->id ); ?>"><?php esc_html_e( 'Rename', 'indianagri-quiz-engine' ); ?></button>
												<a href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin.php?page=iaq-course-curriculum&course_id=' . $active_course->id . '&iaq_course_action=delete_semester&semester_id=' . $sem->id ), 'iaq_delete_semester_' . $sem->id ) ); ?>" class="iaq-cb-pill-btn" style="color:#b91c1c;" onclick="return confirm('Delete this semester and its subjects/lessons?');"><?php esc_html_e( 'Delete', 'indianagri-quiz-engine' ); ?></a>
											</div>
										</div>
										<div class="iaq-cm-node-body">
											<form method="post" action="" id="iaq-edit-sem-<?php echo esc_attr( $sem->id ); ?>" class="iaq-cm-inline-form" style="display:none;margin-bottom:12px;">
												<?php wp_nonce_field( 'iaq_course_curriculum_nonce' ); ?>
												<input type="hidden" name="id" value="<?php echo esc_attr( $sem->id ); ?>">
												<input type="hidden" name="course_id" value="<?php echo esc_attr( $active_course->id ); ?>">
												<input type="hidden" name="sort_order" value="<?php echo esc_attr( $sem->sort_order ); ?>">
												<input type="text" name="title" class="iaq-input" value="<?php echo esc_attr( $sem->title ); ?>" required>
												<button type="submit" name="iaq_save_course_semester" class="iaq-btn iaq-btn-primary"><?php esc_html_e( 'Update Semester', 'indianagri-quiz-engine' ); ?></button>
											</form>
								<?php endif; ?>

								<div data-iaq-drag-list="subject">
									<?php foreach ( $sem->subjects as $subj_idx => $subj ) :
										$is_subj_collapsed = ( $sem_idx > 0 || $subj_idx > 0 );
										$subj_topic_count  = 0;
										foreach ( $subj->units as $cnt_u ) {
											$subj_topic_count += count( $cnt_u->topics );
										}
										$has_explicit_units = count( $subj->units ) > 1 || ( 1 === count( $subj->units ) && 'Chapters & Lessons' !== $subj->units[0]->title );
									?>
										<div class="iaq-cb-subj-card <?php echo $is_subj_collapsed ? 'is-collapsed' : ''; ?>" draggable="true" data-iaq-drag-item="subject" data-item-id="<?php echo esc_attr( $subj->id ); ?>">
											<div class="iaq-cb-subj-head">
												<div class="iaq-cm-node-left">
													<span class="iaq-cm-drag-handle" title="Drag to reorder Subject">&#8942;&#8942;</span>
													<strong style="font-size:14px;color:#0f172a;"><?php echo esc_html( $subj->title ); ?></strong>
													<span class="iaq-cm-pill iaq-cm-pill-slate"><?php printf( esc_html__( '%d Lessons', 'indianagri-quiz-engine' ), $subj_topic_count ); ?></span>
												</div>
												<div style="display:flex;align-items:center;gap:6px;">
													<button type="button" class="iaq-cb-pill-btn iaq-cm-toggle-next" data-target="#iaq-rename-subj-<?php echo esc_attr( $subj->id ); ?>" style="padding:3px 9px;font-size:11.5px;"><?php esc_html_e( 'Rename', 'indianagri-quiz-engine' ); ?></button>
													<a href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin.php?page=iaq-course-curriculum&course_id=' . $active_course->id . '&iaq_course_action=delete_subject&subject_id=' . $subj->id ), 'iaq_delete_subject_' . $subj->id ) ); ?>" class="iaq-cb-pill-btn" style="padding:3px 9px;font-size:11.5px;color:#b91c1c;" onclick="return confirm('Delete this subject and all its chapters/lessons?');"><?php esc_html_e( 'Delete', 'indianagri-quiz-engine' ); ?></a>
													<span style="color:#64748b;font-size:13px;padding:0 4px;">&#9662;</span>
												</div>
											</div>

											<div class="iaq-cb-subj-body">
												<!-- Rename Subject Inline Form (Preserves Linked Question Bank Subject) -->
												<form method="post" action="" id="iaq-rename-subj-<?php echo esc_attr( $subj->id ); ?>" class="iaq-cm-inline-form" style="display:none;margin-bottom:10px;">
													<?php wp_nonce_field( 'iaq_course_curriculum_nonce' ); ?>
													<input type="hidden" name="id" value="<?php echo esc_attr( $subj->id ); ?>">
													<input type="hidden" name="course_id" value="<?php echo esc_attr( $active_course->id ); ?>">
													<input type="hidden" name="semester_id" value="<?php echo esc_attr( $sem->id ); ?>">
													<input type="hidden" name="sort_order" value="<?php echo esc_attr( $subj->sort_order ); ?>">
													<input type="text" name="title" class="iaq-input" value="<?php echo esc_attr( $subj->title ); ?>" required style="min-width:220px;flex:1;">
													<select name="linked_subject_id" class="iaq-select">
														<option value="0"><?php esc_html_e( '— Link IAQ Subject (Optional) —', 'indianagri-quiz-engine' ); ?></option>
														<?php foreach ( $iaq_subjects as $isub ) : ?>
															<option value="<?php echo esc_attr( $isub->id ); ?>" <?php selected( (int) ( $subj->linked_subject_id ?? 0 ), (int) $isub->id ); ?>><?php echo esc_html( $isub->name ); ?></option>
														<?php endforeach; ?>
													</select>
													<button type="submit" name="iaq_save_course_subject" class="iaq-btn iaq-btn-primary"><?php esc_html_e( 'Update Subject', 'indianagri-quiz-engine' ); ?></button>
												</form>

												<div data-iaq-drag-list="unit">
													<?php foreach ( $subj->units as $unit ) : ?>
														<?php if ( $has_explicit_units ) : ?>
															<div class="iaq-cm-unit-box" draggable="true" data-iaq-drag-item="unit" data-item-id="<?php echo esc_attr( $unit->id ); ?>" style="margin-bottom:8px;">
																<div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:6px;gap:8px;">
																	<div style="display:flex;align-items:center;gap:8px;">
																		<span class="iaq-cm-drag-handle">&#8942;&#8942;</span>
																		<strong style="font-size:12.5px;color:#08783f;"><?php echo esc_html( $unit->title ); ?></strong>
																	</div>
																	<div style="display:flex;gap:6px;">
																		<button type="button" class="iaq-cb-pill-btn iaq-cm-toggle-next" data-target="#iaq-add-topic-unit-<?php echo esc_attr( $unit->id ); ?>" style="padding:2px 8px;font-size:11px;">+ <?php esc_html_e( 'Lesson', 'indianagri-quiz-engine' ); ?></button>
																		<button type="button" class="iaq-cb-pill-btn iaq-cm-toggle-next" data-target="#iaq-rename-unit-<?php echo esc_attr( $unit->id ); ?>" style="padding:2px 8px;font-size:11px;"><?php esc_html_e( 'Rename', 'indianagri-quiz-engine' ); ?></button>
																		<a href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin.php?page=iaq-course-curriculum&course_id=' . $active_course->id . '&iaq_course_action=delete_unit&unit_id=' . $unit->id ), 'iaq_delete_unit_' . $unit->id ) ); ?>" class="iaq-cb-pill-btn" style="padding:2px 8px;font-size:11px;color:#b91c1c;" onclick="return confirm('Delete unit?');">&times;</a>
																	</div>
																</div>
																<form method="post" action="" id="iaq-rename-unit-<?php echo esc_attr( $unit->id ); ?>" class="iaq-cm-inline-form" style="display:none;margin-bottom:8px;">
																	<?php wp_nonce_field( 'iaq_course_curriculum_nonce' ); ?>
																	<input type="hidden" name="id" value="<?php echo esc_attr( $unit->id ); ?>">
																	<input type="hidden" name="course_id" value="<?php echo esc_attr( $active_course->id ); ?>">
																	<input type="hidden" name="semester_id" value="<?php echo esc_attr( $sem->id ); ?>">
																	<input type="hidden" name="subject_id" value="<?php echo esc_attr( $subj->id ); ?>">
																	<input type="hidden" name="sort_order" value="<?php echo esc_attr( $unit->sort_order ); ?>">
																	<input type="text" name="title" class="iaq-input" value="<?php echo esc_attr( $unit->title ); ?>" required style="min-width:220px;">
																	<button type="submit" name="iaq_save_course_unit" class="iaq-btn iaq-btn-primary"><?php esc_html_e( 'Save Unit Name', 'indianagri-quiz-engine' ); ?></button>
																</form>
																<form method="post" action="" id="iaq-add-topic-unit-<?php echo esc_attr( $unit->id ); ?>" class="iaq-cm-inline-form" style="display:none;margin-bottom:8px;">
																	<?php wp_nonce_field( 'iaq_course_curriculum_nonce' ); ?>
																	<input type="hidden" name="course_id" value="<?php echo esc_attr( $active_course->id ); ?>">
																	<input type="hidden" name="semester_id" value="<?php echo esc_attr( $sem->id ); ?>">
																	<input type="hidden" name="subject_id" value="<?php echo esc_attr( $subj->id ); ?>">
																	<input type="hidden" name="unit_id" value="<?php echo esc_attr( $unit->id ); ?>">
																	<input type="text" name="title" class="iaq-input" style="min-width:220px;" placeholder="<?php esc_attr_e( 'Chapter / Lesson Title...', 'indianagri-quiz-engine' ); ?>" required>
																	<button type="submit" name="iaq_save_course_topic" class="iaq-btn iaq-btn-primary"><?php esc_html_e( 'Add & Edit Content', 'indianagri-quiz-engine' ); ?></button>
																	<input type="hidden" name="stay_on_topic" value="1">
																</form>
														<?php endif; ?>

														<div data-iaq-drag-list="topic">
															<?php foreach ( $unit->topics as $tp ) :
																$has_quizzes = ! empty( $tp->quizzes );
															?>
																<div class="iaq-cb-lesson-row" draggable="true" data-iaq-drag-item="topic" data-item-id="<?php echo esc_attr( $tp->id ); ?>">
																	<div class="iaq-cb-lesson-left">
																		<span class="iaq-cm-drag-handle" title="Drag to reorder">&#8942;&#8942;</span>
																		<span class="iaq-cb-lesson-icon">
																			<?php if ( $has_quizzes && empty( $tp->study_notes ) ) : ?>
																				<span class="dashicons dashicons-editor-help" style="font-size:17px;width:17px;height:17px;color:#08783f;"></span>
																			<?php else : ?>
																				<span class="dashicons dashicons-media-text" style="font-size:17px;width:17px;height:17px;"></span>
																			<?php endif; ?>
																		</span>
																		<span style="font-weight:500;"><?php echo esc_html( $tp->title ); ?></span>
																		<?php if ( ! empty( $tp->study_notes ) ) : ?><span class="iaq-cm-pill iaq-cm-pill-slate">Notes</span><?php endif; ?>
																		<?php if ( ! empty( $tp->pdf_url ) ) : ?><span class="iaq-cm-pill iaq-cm-pill-slate">PDF</span><?php endif; ?>
																		<?php if ( ! empty( $tp->youtube_url ) || ! empty( $tp->video_url ) ) : ?><span class="iaq-cm-pill iaq-cm-pill-slate">Video</span><?php endif; ?>
																		<?php if ( $has_quizzes ) : ?><span class="iaq-cm-pill iaq-cm-pill-green"><?php printf( esc_html__( '%d MCQ', 'indianagri-quiz-engine' ), count( $tp->quizzes ) ); ?></span><?php endif; ?>
																		<?php if ( ! empty( $tp->is_free_preview ) ) : ?><span class="iaq-cm-pill iaq-cm-pill-blue">Free Preview</span><?php endif; ?>
																	</div>
																	<div style="display:flex;gap:6px;align-items:center;">
																		<a href="<?php echo esc_url( admin_url( 'admin.php?page=iaq-course-curriculum&course_id=' . $active_course->id . '&action=edit_topic&topic_id=' . $tp->id ) ); ?>" class="iaq-cb-pill-btn" style="padding:3px 10px;font-size:11.5px;">
																			<?php esc_html_e( 'Edit Content & MCQs', 'indianagri-quiz-engine' ); ?>
																		</a>
																		<a href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin.php?page=iaq-course-curriculum&course_id=' . $active_course->id . '&iaq_course_action=duplicate_topic&topic_id=' . $tp->id ), 'iaq_duplicate_topic_' . $tp->id ) ); ?>" class="iaq-cb-pill-btn" style="padding:3px 9px;font-size:11.5px;" title="<?php esc_attr_e( 'Duplicate Lesson', 'indianagri-quiz-engine' ); ?>">
																			<?php esc_html_e( 'Copy', 'indianagri-quiz-engine' ); ?>
																		</a>
																		<a href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin.php?page=iaq-course-curriculum&course_id=' . $active_course->id . '&iaq_course_action=delete_topic&topic_id=' . $tp->id ), 'iaq_delete_topic_' . $tp->id ) ); ?>" class="iaq-cb-pill-btn" style="padding:3px 8px;font-size:11.5px;color:#b91c1c;" onclick="return confirm('Delete this chapter/lesson?');">&times;</a>
																	</div>
																</div>
															<?php endforeach; ?>
														</div>

														<?php if ( $has_explicit_units ) : ?>
															</div>
														<?php endif; ?>
													<?php endforeach; ?>
												</div>

												<!-- Subject Card Footer Actions (Screenshot 2: + Lesson / + Quiz / + Unit) -->
												<div class="iaq-cb-subj-footer">
													<div class="iaq-cb-footer-btns">
														<button type="button" class="iaq-cb-pill-btn iaq-cm-toggle-next" data-target="#iaq-quick-lesson-<?php echo esc_attr( $subj->id ); ?>">+ <?php esc_html_e( 'Lesson / Chapter', 'indianagri-quiz-engine' ); ?></button>
														<button type="button" class="iaq-cb-pill-btn iaq-cm-toggle-next" data-target="#iaq-quick-quiz-<?php echo esc_attr( $subj->id ); ?>">+ <?php esc_html_e( 'Quiz / MCQ', 'indianagri-quiz-engine' ); ?></button>
														<button type="button" class="iaq-cb-pill-btn iaq-cm-toggle-next" data-target="#iaq-add-unit-subj-<?php echo esc_attr( $subj->id ); ?>">+ <?php esc_html_e( 'Unit Group', 'indianagri-quiz-engine' ); ?></button>
													</div>
												</div>

												<!-- Inline Quick + Lesson / Chapter Form (Direct under Subject!) -->
												<form method="post" action="" id="iaq-quick-lesson-<?php echo esc_attr( $subj->id ); ?>" class="iaq-cm-inline-form" style="display:none;">
													<?php wp_nonce_field( 'iaq_course_curriculum_nonce' ); ?>
													<input type="hidden" name="course_id" value="<?php echo esc_attr( $active_course->id ); ?>">
													<input type="hidden" name="semester_id" value="<?php echo esc_attr( $sem->id ); ?>">
													<input type="hidden" name="subject_id" value="<?php echo esc_attr( $subj->id ); ?>">
													<?php if ( ! empty( $subj->units ) ) : ?>
														<input type="hidden" name="unit_id" value="<?php echo esc_attr( $subj->units[0]->id ); ?>">
													<?php endif; ?>
													<input type="text" name="title" class="iaq-input" style="min-width:260px;flex:1;" placeholder="<?php esc_attr_e( 'Chapter / Lesson Title (e.g. Meaning and Scope)', 'indianagri-quiz-engine' ); ?>" required>
													<label style="font-size:12px;"><input type="checkbox" name="is_free_preview" value="1"> <?php esc_html_e( 'Free Preview', 'indianagri-quiz-engine' ); ?></label>
													<button type="submit" name="iaq_save_course_topic" class="iaq-btn iaq-btn-primary"><?php esc_html_e( 'Add Lesson & Edit Notes →', 'indianagri-quiz-engine' ); ?></button>
													<input type="hidden" name="stay_on_topic" value="1">
												</form>

												<!-- Inline Quick + Quiz / MCQ Form -->
												<form method="post" action="" id="iaq-quick-quiz-<?php echo esc_attr( $subj->id ); ?>" class="iaq-cm-inline-form" style="display:none;">
													<?php wp_nonce_field( 'iaq_course_curriculum_nonce' ); ?>
													<input type="hidden" name="course_id" value="<?php echo esc_attr( $active_course->id ); ?>">
													<input type="hidden" name="semester_id" value="<?php echo esc_attr( $sem->id ); ?>">
													<input type="hidden" name="subject_id" value="<?php echo esc_attr( $subj->id ); ?>">
													<?php if ( ! empty( $subj->units ) ) : ?>
														<input type="hidden" name="unit_id" value="<?php echo esc_attr( $subj->units[0]->id ); ?>">
													<?php endif; ?>
													<input type="text" name="title" class="iaq-input" style="min-width:220px;flex:1;" placeholder="<?php esc_attr_e( 'MCQ / Quiz Title (e.g. Unit 1 Practice MCQs)', 'indianagri-quiz-engine' ); ?>" required>
													<select name="item_role" class="iaq-select">
														<option value="practice"><?php esc_html_e( 'Practice MCQs', 'indianagri-quiz-engine' ); ?></option>
														<option value="test"><?php esc_html_e( 'Topic Test', 'indianagri-quiz-engine' ); ?></option>
													</select>
													<select name="quiz_id" class="iaq-select" style="max-width:210px;">
														<option value="0"><?php esc_html_e( '+ Create Fresh Topic Quiz', 'indianagri-quiz-engine' ); ?></option>
														<?php foreach ( $all_quizzes as $qz ) : ?>
															<option value="<?php echo esc_attr( $qz->id ); ?>"><?php echo esc_html( $qz->title . ' (' . (int) $qz->total_questions . ' Qs)' ); ?></option>
														<?php endforeach; ?>
													</select>
													<button type="submit" name="iaq_quick_add_subject_quiz" class="iaq-btn iaq-btn-primary"><?php esc_html_e( 'Add & Open MCQs →', 'indianagri-quiz-engine' ); ?></button>
												</form>

												<!-- Optional Inline + Unit Group Form -->
												<form method="post" action="" id="iaq-add-unit-subj-<?php echo esc_attr( $subj->id ); ?>" class="iaq-cm-inline-form" style="display:none;">
													<?php wp_nonce_field( 'iaq_course_curriculum_nonce' ); ?>
													<input type="hidden" name="course_id" value="<?php echo esc_attr( $active_course->id ); ?>">
													<input type="hidden" name="semester_id" value="<?php echo esc_attr( $sem->id ); ?>">
													<input type="hidden" name="subject_id" value="<?php echo esc_attr( $subj->id ); ?>">
													<input type="text" name="title" class="iaq-input" style="min-width:240px;" placeholder="<?php esc_attr_e( 'Unit Title (e.g. Unit 1: Introduction)', 'indianagri-quiz-engine' ); ?>" required>
													<button type="submit" name="iaq_save_course_unit" class="iaq-btn iaq-btn-primary"><?php esc_html_e( 'Save Unit Group', 'indianagri-quiz-engine' ); ?></button>
												</form>
											</div>
										</div>
									<?php endforeach; ?>
								</div>

								<!-- Add Subject Button Inside Semester -->
								<div style="margin-top:8px;">
									<button type="button" class="iaq-cb-add-subj-btn iaq-cm-toggle-next" data-target="#iaq-add-subj-sem-<?php echo esc_attr( $sem->id ); ?>">
										+ <?php esc_html_e( 'Add Subject', 'indianagri-quiz-engine' ); ?>
									</button>
									<form method="post" action="" id="iaq-add-subj-sem-<?php echo esc_attr( $sem->id ); ?>" class="iaq-cm-inline-form" style="display:none;margin-top:10px;">
										<?php wp_nonce_field( 'iaq_course_curriculum_nonce' ); ?>
										<input type="hidden" name="course_id" value="<?php echo esc_attr( $active_course->id ); ?>">
										<input type="hidden" name="semester_id" value="<?php echo esc_attr( $sem->id ); ?>">
										<input type="text" name="title" class="iaq-input" style="min-width:250px;flex:1;" placeholder="<?php esc_attr_e( 'Subject Name (e.g. Principles of Genetics 3(2+1))', 'indianagri-quiz-engine' ); ?>" required>
										<select name="linked_subject_id" class="iaq-select">
											<option value="0"><?php esc_html_e( '— Link IAQ Subject (Optional) —', 'indianagri-quiz-engine' ); ?></option>
											<?php foreach ( $iaq_subjects as $isub ) : ?>
												<option value="<?php echo esc_attr( $isub->id ); ?>"><?php echo esc_html( $isub->name ); ?></option>
											<?php endforeach; ?>
										</select>
										<button type="submit" name="iaq_save_course_subject" class="iaq-btn iaq-btn-primary"><?php esc_html_e( 'Save Subject', 'indianagri-quiz-engine' ); ?></button>
									</form>
								</div>

								<?php if ( $has_multi_sem ) : ?>
										</div>
									</div>
								<?php endif; ?>
							<?php endforeach; ?>
						</div>

						<div class="iaq-cb-bottom-nav" style="justify-content:space-between;">
							<a href="<?php echo esc_url( admin_url( 'admin.php?page=iaq-add-course&course_id=' . $active_course->id . '&step=basics' ) ); ?>" class="iaq-btn iaq-btn-outline">&larr; <?php esc_html_e( 'Previous: Basics', 'indianagri-quiz-engine' ); ?></a>
							<a href="<?php echo esc_url( admin_url( 'admin.php?page=iaq-add-course&course_id=' . $active_course->id . '&step=additional' ) ); ?>" class="iaq-btn iaq-btn-primary"><?php esc_html_e( 'Next: Additional →', 'indianagri-quiz-engine' ); ?></a>
						</div>
					<?php endif; ?>
				<?php endif; ?>
			</div>
		</div>

	<?php
	// =========================================================================
	// TAB 4: COURSE PROGRESS ANALYTICS
	// =========================================================================
	elseif ( 'progress' === $course_tab ) :
		$progress_rows = IAQ_Courses::get_admin_course_progress_summary( $course_id );
		?>
		<div class="iaq-card">
			<div class="iaq-card-header" style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:12px;">
				<h2><?php esc_html_e( 'Student Course Progress Tracker', 'indianagri-quiz-engine' ); ?></h2>
				<form method="get" action="<?php echo esc_url( admin_url( 'admin.php' ) ); ?>" style="display:flex;gap:8px;align-items:center;">
					<input type="hidden" name="page" value="iaq-course-progress">
					<select name="course_id" class="iaq-select" onchange="this.form.submit()">
						<option value="0"><?php esc_html_e( 'All Courses', 'indianagri-quiz-engine' ); ?></option>
						<?php foreach ( $all_courses as $ac ) : ?>
							<option value="<?php echo esc_attr( $ac->id ); ?>" <?php selected( $course_id, $ac->id ); ?>><?php echo esc_html( $ac->title ); ?></option>
						<?php endforeach; ?>
					</select>
				</form>
			</div>
			<div class="iaq-card-body" style="padding:0;">
				<table class="iaq-table">
					<thead>
						<tr>
							<th><?php esc_html_e( 'Student', 'indianagri-quiz-engine' ); ?></th>
							<th><?php esc_html_e( 'Course', 'indianagri-quiz-engine' ); ?></th>
							<th><?php esc_html_e( 'Completed Topics', 'indianagri-quiz-engine' ); ?></th>
							<th><?php esc_html_e( 'Progress %', 'indianagri-quiz-engine' ); ?></th>
							<th><?php esc_html_e( 'Last Accessed', 'indianagri-quiz-engine' ); ?></th>
						</tr>
					</thead>
					<tbody>
						<?php if ( empty( $progress_rows ) ) : ?>
							<tr><td colspan="5" style="text-align:center;padding:30px;color:#64748b;"><?php esc_html_e( 'No course learning activity recorded yet.', 'indianagri-quiz-engine' ); ?></td></tr>
						<?php else : ?>
							<?php foreach ( $progress_rows as $pr ) :
								$done = (int) $pr->completed_topics;
								$tot  = max( 1, (int) $pr->total_topics );
								$pct  = min( 100, (int) round( ( $done / $tot ) * 100 ) );
							?>
								<tr>
									<td>
										<strong><?php echo esc_html( $pr->display_name ? $pr->display_name : 'Student #' . $pr->user_id ); ?></strong>
										<?php if ( ! empty( $pr->user_email ) ) : ?>
											<div style="font-size:11px;color:#64748b;"><?php echo esc_html( $pr->user_email ); ?></div>
										<?php endif; ?>
									</td>
									<td><?php echo esc_html( $pr->course_title ); ?></td>
									<td><?php echo esc_html( $done . ' / ' . (int) $pr->total_topics ); ?></td>
									<td><span class="iaq-cm-pill iaq-cm-pill-green"><?php echo esc_html( $pct ); ?>%</span></td>
									<td><?php echo esc_html( $pr->last_activity ); ?></td>
								</tr>
							<?php endforeach; ?>
						<?php endif; ?>
					</tbody>
				</table>
			</div>
		</div>
	<?php endif; ?>
</div>
