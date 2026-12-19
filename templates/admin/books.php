<?php
/**
 * Books Management Admin Template.
 * Allows administrators to add, edit, archive, and manage agricultural books,
 * upload cover images, associate subjects/examinations, and manage assigned practice sets.
 *
 * @package IndianAgri_Quiz_Engine
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$action    = isset( $_GET['action'] ) ? sanitize_key( $_GET['action'] ) : '';
$book_id   = isset( $_GET['book_id'] ) ? absint( $_GET['book_id'] ) : ( isset( $_GET['edit_id'] ) ? absint( $_GET['edit_id'] ) : 0 );
$edit_book = ( 'edit' === $action && $book_id ) ? IAQ_Practice_Sets::get_book( $book_id ) : null;

$subjects = IAQ_Question_Bank::get_subjects();
$exams    = IAQ_Examinations::get_examinations();

// If managing practice sets for a specific book:
if ( 'manage_sets' === $action && $book_id ) :
	$book              = IAQ_Practice_Sets::get_book( $book_id );
	$assigned_quizzes  = IAQ_Practice_Sets::get_book_quizzes( $book_id, '' ); // Get all statuses for admin
	$main_titles       = IAQ_Practice_Sets::get_book_main_titles( $book_id, '' );
	$grouped_hierarchy = IAQ_Practice_Sets::get_book_grouped_hierarchy( $book_id, '' );
	$all_quizzes       = IAQ_Quiz_Builder::get_quizzes( array( 'per_page' => 200, 'orderby' => 'title', 'order' => 'ASC' ) );
	$assigned_ids      = array_map( function( $q ) { return (int) $q->id; }, $assigned_quizzes );
	$target_title_id   = isset( $_GET['title_id'] ) ? absint( $_GET['title_id'] ) : 0;
	$edit_title_id     = isset( $_GET['edit_title_id'] ) ? absint( $_GET['edit_title_id'] ) : 0;
	$editing_title     = $edit_title_id ? IAQ_Practice_Sets::get_book_main_title( $edit_title_id ) : null;
	$next_set_number   = count( $assigned_quizzes ) + 1;
	$next_title_order  = count( $main_titles ) + 1;
	?>
	<div class="wrap iaq-admin-wrap">
		<div class="iaq-header-banner">
			<div class="iaq-header-title">
				<div class="iaq-header-badge"><?php esc_html_e( 'Practice by Book Hierarchy', 'indianagri-quiz-engine' ); ?></div>
				<h1><?php printf( esc_html__( 'Manage Practice Sets: %s', 'indianagri-quiz-engine' ), esc_html( $book ? $book->title : '' ) ); ?></h1>
				<p class="iaq-header-desc">
					<?php esc_html_e( 'Organize book drills using the full hierarchy: Book → Main Titles (Chapters / Units) → Multiple Practice Sets → Questions.', 'indianagri-quiz-engine' ); ?>
				</p>
			</div>
			<div class="iaq-header-actions" style="margin-top:12px;">
				<a href="<?php echo esc_url( admin_url( 'admin.php?page=iaq-books' ) ); ?>" class="iaq-btn iaq-btn-outline">
					<span class="dashicons dashicons-arrow-left-alt"></span> <?php esc_html_e( 'Back to All Books', 'indianagri-quiz-engine' ); ?>
				</a>
				<a href="<?php echo esc_url( admin_url( 'admin.php?page=iaq-add-quiz&quiz_type=practice&book_id=' . $book_id . ( $book && $book->subject_id ? '&subject_id=' . $book->subject_id : '' ) ) ); ?>" class="iaq-btn iaq-btn-primary">
					<span class="dashicons dashicons-plus-alt"></span> <?php esc_html_e( 'Create New Quiz for this Book', 'indianagri-quiz-engine' ); ?>
				</a>
			</div>
		</div>

		<div class="iaq-two-col-layout" style="display:grid;grid-template-columns:380px 1fr;gap:24px;margin-top:20px;">
			<!-- Form Column: Main Title + Create Practice Set with Bulk Import -->
			<div class="iaq-form-column">
				<!-- Card 0: Create or Edit Main Title -->
				<div class="iaq-card" style="border: 2px solid <?php echo $editing_title ? '#ea580c' : '#0284c7'; ?>;margin-bottom:20px;">
					<div class="iaq-card-header" style="background:<?php echo $editing_title ? '#fff7ed' : '#f0f9ff'; ?>;display:flex;justify-content:space-between;align-items:center;">
						<h2 style="color:<?php echo $editing_title ? '#c2410c' : '#0369a1'; ?>;font-size:15px;margin:0;">
							<span class="dashicons <?php echo $editing_title ? 'dashicons-edit' : 'dashicons-category'; ?>"></span>
							<?php echo $editing_title ? esc_html__( '1. Edit / Rename Main Title', 'indianagri-quiz-engine' ) : esc_html__( '1. Add Main Title', 'indianagri-quiz-engine' ); ?>
						</h2>
						<span class="iaq-pill" style="background:<?php echo $editing_title ? '#ea580c' : '#0284c7'; ?>;color:#fff;font-size:10px;font-weight:700;text-transform:uppercase;">
							<?php echo $editing_title ? esc_html__( 'Editing Title', 'indianagri-quiz-engine' ) : esc_html__( 'Step 1: Title', 'indianagri-quiz-engine' ); ?>
						</span>
					</div>
					<div class="iaq-card-body">
						<form method="post" action="<?php echo esc_url( admin_url( 'admin.php?page=iaq-books&action=manage_sets&book_id=' . $book_id ) ); ?>">
							<?php wp_nonce_field( 'iaq_save_book_main_title_nonce' ); ?>
							<input type="hidden" name="book_id" value="<?php echo esc_attr( $book_id ); ?>">
							<?php if ( $editing_title ) : ?>
								<input type="hidden" name="id" value="<?php echo esc_attr( $editing_title->id ); ?>">
							<?php endif; ?>

							<div class="iaq-form-group">
								<label for="book-main-title-name"><?php esc_html_e( 'Main Title Name', 'indianagri-quiz-engine' ); ?> <span class="iaq-required">*</span></label>
								<input type="text" name="title" id="book-main-title-name" class="iaq-input iaq-full-width" placeholder="<?php esc_attr_e( 'e.g. Unit 1: General Agriculture', 'indianagri-quiz-engine' ); ?>" value="<?php echo esc_attr( $editing_title ? $editing_title->title : '' ); ?>" required>
								<span class="iaq-card-help">
									<?php echo $editing_title ? esc_html__( 'Renaming this title updates it immediately across the student portal.', 'indianagri-quiz-engine' ) : esc_html__( 'Chapter or unit folder under which practice sets will be grouped.', 'indianagri-quiz-engine' ); ?>
								</span>
							</div>

							<div class="iaq-form-group">
								<label for="book-main-title-order"><?php esc_html_e( 'Display Position / Order', 'indianagri-quiz-engine' ); ?></label>
								<input type="number" min="1" name="display_order" id="book-main-title-order" class="iaq-input iaq-full-width" value="<?php echo esc_attr( $editing_title ? $editing_title->display_order : $next_title_order ); ?>">
							</div>

							<div style="margin-top:14px;">
								<button type="submit" name="iaq_save_book_main_title" class="iaq-btn iaq-full-width" style="background:<?php echo $editing_title ? '#ea580c' : '#0284c7'; ?>;color:#fff;font-weight:700;padding:8px 14px;">
									<span class="dashicons <?php echo $editing_title ? 'dashicons-saved' : 'dashicons-plus-alt'; ?>"></span>
									<?php echo $editing_title ? esc_html__( 'Save & Update Main Title', 'indianagri-quiz-engine' ) : esc_html__( '+ Create Main Title', 'indianagri-quiz-engine' ); ?>
								</button>
								<?php if ( $editing_title ) : ?>
									<div style="margin-top:8px;text-align:center;">
										<a href="<?php echo esc_url( admin_url( 'admin.php?page=iaq-books&action=manage_sets&book_id=' . $book_id ) ); ?>" class="iaq-link" style="font-size:12px;color:#64748b;text-decoration:none;">
											<?php esc_html_e( '← Cancel Editing / Create New Title', 'indianagri-quiz-engine' ); ?>
										</a>
									</div>
								<?php endif; ?>
							</div>
						</form>
					</div>
				</div>

				<!-- Card 1: 1-Click Create & Bulk Import -->
				<div class="iaq-card" style="border: 2px solid #117E3A;">
					<div class="iaq-card-header" style="background:#f0fdf4;display:flex;justify-content:space-between;align-items:center;">
						<h2 style="color:#117E3A;font-size:15px;margin:0;">
							<span class="dashicons dashicons-upload"></span> <?php printf( esc_html__( '2. Create Practice Set %d & Import', 'indianagri-quiz-engine' ), $next_set_number ); ?>
						</h2>
						<span class="iaq-pill" style="background:#117E3A;color:#fff;font-size:10px;font-weight:700;text-transform:uppercase;">Step 2: Sets</span>
					</div>
					<div class="iaq-card-body">
						<form method="post" enctype="multipart/form-data" action="<?php echo esc_url( admin_url( 'admin.php?page=iaq-books&action=manage_sets&book_id=' . $book_id ) ); ?>">
							<?php wp_nonce_field( 'iaq_create_book_practice_set_nonce' ); ?>
							<input type="hidden" name="book_id" value="<?php echo esc_attr( $book_id ); ?>">

							<div class="iaq-form-group">
								<label for="new-book-main-title"><?php esc_html_e( 'Select Main Title (Unit)', 'indianagri-quiz-engine' ); ?></label>
								<select name="main_title_id" id="new-book-main-title" class="iaq-select iaq-full-width">
									<option value="0"><?php esc_html_e( '— General (No Main Title) —', 'indianagri-quiz-engine' ); ?></option>
									<?php foreach ( $main_titles as $mt ) : ?>
										<option value="<?php echo esc_attr( $mt->id ); ?>" <?php selected( $target_title_id, $mt->id ); ?>>
											<?php echo esc_html( $mt->title ); ?> (<?php echo esc_html( $mt->practice_set_count ); ?> Sets)
										</option>
									<?php endforeach; ?>
								</select>
							</div>

							<div class="iaq-form-group" style="margin-top:-6px;">
								<input type="text" name="new_main_title_inline" placeholder="<?php esc_attr_e( 'Or type new Main Title directly here...', 'indianagri-quiz-engine' ); ?>" class="iaq-input iaq-full-width" style="font-size:12px;">
							</div>

							<div class="iaq-form-group">
								<label for="new-set-title"><?php esc_html_e( 'Practice Set Title', 'indianagri-quiz-engine' ); ?> <span class="iaq-required">*</span></label>
								<input type="text" name="set_title" id="new-set-title" class="iaq-input iaq-full-width" value="<?php echo esc_attr( sprintf( __( 'Practice Set %d', 'indianagri-quiz-engine' ), $next_set_number ) ); ?>" required>
							</div>

							<div class="iaq-form-group">
								<label for="new-set-access"><?php esc_html_e( 'Access Control / Paywall', 'indianagri-quiz-engine' ); ?> <span class="iaq-required">*</span></label>
								<select name="access_type" id="new-set-access" class="iaq-select iaq-full-width">
									<option value="paid" selected><?php esc_html_e( 'Paid (Subscription Required)', 'indianagri-quiz-engine' ); ?></option>
									<option value="free"><?php esc_html_e( 'Free (Open Practice / Demo)', 'indianagri-quiz-engine' ); ?></option>
								</select>
								<span class="iaq-card-help"><?php esc_html_e( 'Paid practice sets require an active student subscription to attempt.', 'indianagri-quiz-engine' ); ?></span>
							</div>

							<div style="display:grid;grid-template-columns:1fr 1fr;gap:12px;">
								<div class="iaq-form-group">
									<label for="new-set-order"><?php esc_html_e( 'Display Position', 'indianagri-quiz-engine' ); ?></label>
									<input type="number" min="1" name="sort_order" id="new-set-order" class="iaq-input iaq-full-width" value="<?php echo esc_attr( $next_set_number ); ?>">
									<span class="iaq-card-help"><?php esc_html_e( 'Set # in sequence', 'indianagri-quiz-engine' ); ?></span>
								</div>
								<div class="iaq-form-group">
									<label for="new-set-duration"><?php esc_html_e( 'Duration (Mins)', 'indianagri-quiz-engine' ); ?></label>
									<input type="number" min="0" name="duration_minutes" id="new-set-duration" class="iaq-input iaq-full-width" value="20">
									<span class="iaq-card-help"><?php esc_html_e( '0 for untimed', 'indianagri-quiz-engine' ); ?></span>
								</div>
							</div>

							<div class="iaq-form-group">
								<label for="new-set-subject"><?php esc_html_e( 'Subject', 'indianagri-quiz-engine' ); ?></label>
								<select name="subject_id" id="new-set-subject" class="iaq-select iaq-full-width">
									<option value="0"><?php esc_html_e( '— Select Subject —', 'indianagri-quiz-engine' ); ?></option>
									<?php foreach ( $subjects as $s ) : ?>
										<option value="<?php echo esc_attr( $s->id ); ?>" <?php selected( $book && (int) $book->subject_id === (int) $s->id ); ?>>
											<?php echo esc_html( $s->name ); ?>
										</option>
									<?php endforeach; ?>
								</select>
							</div>

							<div style="display:grid;grid-template-columns:1fr 1fr;gap:12px;">
								<div class="iaq-form-group">
									<label for="new-set-marks"><?php esc_html_e( 'Marks (+)', 'indianagri-quiz-engine' ); ?></label>
									<input type="number" step="0.01" min="0.01" name="correct_marks" id="new-set-marks" class="iaq-input iaq-full-width" value="1.00">
								</div>
								<div class="iaq-form-group">
									<label for="new-set-neg"><?php esc_html_e( 'Negative (-)', 'indianagri-quiz-engine' ); ?></label>
									<input type="number" step="0.01" min="0.00" name="negative_marks" id="new-set-neg" class="iaq-input iaq-full-width" value="0.25">
								</div>
							</div>

							<div class="iaq-form-group" style="background:#f8fafc;padding:12px;border:1px dashed #cbd5e1;border-radius:6px;margin-top:8px;">
								<div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:6px;">
									<label for="new-set-csv" style="font-weight:700;color:#0f172a;margin:0;">
										<span class="dashicons dashicons-media-spreadsheet" style="color:#117E3A;vertical-align:middle;"></span>
										<?php esc_html_e( 'Bulk Import Questions (JSON / CSV)', 'indianagri-quiz-engine' ); ?>
									</label>
									<a href="<?php echo esc_url( admin_url( 'admin.php?page=iaq-import-export' ) ); ?>" class="iaq-link" style="font-size:11px;color:#117E3A;font-weight:600;text-decoration:none;" title="<?php esc_attr_e( 'Download JSON or CSV templates with Hindi & English agriculture questions', 'indianagri-quiz-engine' ); ?>">
										<span class="dashicons dashicons-download" style="font-size:13px;vertical-align:middle;"></span> Templates
									</a>
								</div>
								<input type="file" name="csv_file" id="new-set-csv" accept=".json,.csv" class="iaq-full-width" style="font-size:12px;">
								<span class="iaq-card-help" style="display:block;margin-top:4px;">
									<?php printf( esc_html__( 'Upload JSON or CSV (up to 200 MCQs at a time) to immediately complete Practice Set %d with questions attached.', 'indianagri-quiz-engine' ), $next_set_number ); ?>
								</span>
							</div>

							<div style="margin-top:16px;">
								<button type="submit" name="iaq_create_book_practice_set" class="iaq-btn iaq-btn-primary iaq-full-width" style="padding:10px 16px;font-size:14px;font-weight:700;">
									<span class="dashicons dashicons-plus-alt"></span> <?php printf( esc_html__( 'Create Practice Set %d & Import', 'indianagri-quiz-engine' ), $next_set_number ); ?>
								</button>
							</div>
						</form>
					</div>
				</div>

				<!-- Card 2: Attach Existing Practice Set -->
				<div class="iaq-card" style="margin-top:20px;">
					<div class="iaq-card-header">
						<h2><span class="dashicons dashicons-paperclip"></span> <?php esc_html_e( 'Or Attach Existing Quiz', 'indianagri-quiz-engine' ); ?></h2>
					</div>
					<div class="iaq-card-body">
						<form method="post" action="<?php echo esc_url( admin_url( 'admin.php?page=iaq-books&action=manage_sets&book_id=' . $book_id ) ); ?>">
							<?php wp_nonce_field( 'iaq_assign_book_quiz_nonce' ); ?>
							<input type="hidden" name="book_id" value="<?php echo esc_attr( $book_id ); ?>">

							<div class="iaq-form-group">
								<label for="attach-book-main-title"><?php esc_html_e( 'Assign Under Main Title', 'indianagri-quiz-engine' ); ?></label>
								<select name="main_title_id" id="attach-book-main-title" class="iaq-select iaq-full-width">
									<option value="0"><?php esc_html_e( '— General (No Main Title) —', 'indianagri-quiz-engine' ); ?></option>
									<?php foreach ( $main_titles as $mt ) : ?>
										<option value="<?php echo esc_attr( $mt->id ); ?>" <?php selected( $target_title_id, $mt->id ); ?>>
											<?php echo esc_html( $mt->title ); ?>
										</option>
									<?php endforeach; ?>
								</select>
							</div>

							<div class="iaq-form-group">
								<label for="assign-quiz-id"><?php esc_html_e( 'Select Quiz / Practice Set', 'indianagri-quiz-engine' ); ?> <span class="iaq-required">*</span></label>
								<select name="quiz_id" id="assign-quiz-id" class="iaq-select iaq-full-width" required>
									<option value=""><?php esc_html_e( '— Select a Practice Set —', 'indianagri-quiz-engine' ); ?></option>
									<?php foreach ( $all_quizzes as $q ) : ?>
										<option value="<?php echo esc_attr( $q->id ); ?>">
											#<?php echo esc_html( $q->id ); ?>: <?php echo esc_html( $q->title ); ?> (<?php echo esc_html( $q->total_questions ); ?> Qs)<?php echo in_array( (int) $q->id, $assigned_ids, true ) ? ' [' . esc_html__( 'Already Assigned - Reassign', 'indianagri-quiz-engine' ) . ']' : ''; ?>
										</option>
									<?php endforeach; ?>
								</select>
							</div>

							<div class="iaq-form-group">
								<label for="assign-sort-order"><?php esc_html_e( 'Display Position / Sort Order', 'indianagri-quiz-engine' ); ?></label>
								<input type="number" min="1" name="sort_order" id="assign-sort-order" class="iaq-input iaq-full-width" value="<?php echo esc_attr( $next_set_number ); ?>">
							</div>

							<div style="margin-top:16px;">
								<button type="submit" name="iaq_assign_book_quiz" class="iaq-btn iaq-btn-outline iaq-full-width">
									<span class="dashicons dashicons-saved"></span> <?php esc_html_e( 'Attach Existing Quiz', 'indianagri-quiz-engine' ); ?>
								</button>
							</div>
						</form>
					</div>
				</div>

				<!-- Book Details Summary -->
				<?php if ( $book ) : ?>
					<div class="iaq-card" style="margin-top:20px;">
						<div class="iaq-card-header">
							<h2><span class="dashicons dashicons-book-alt"></span> <?php esc_html_e( 'Book Summary', 'indianagri-quiz-engine' ); ?></h2>
						</div>
						<div class="iaq-card-body" style="font-size:13px;line-height:1.6;color:#475569;">
							<?php if ( ! empty( $book->cover_image_url ) ) : ?>
								<div style="text-align:center;margin-bottom:12px;">
									<img src="<?php echo esc_url( $book->cover_image_url ); ?>" alt="<?php echo esc_attr( $book->title ); ?>" style="max-height:120px;border-radius:6px;box-shadow:0 2px 6px rgba(0,0,0,0.1);">
								</div>
							<?php endif; ?>
							<div><strong><?php esc_html_e( 'Author/Source:', 'indianagri-quiz-engine' ); ?></strong> <?php echo esc_html( $book->author ? $book->author : 'N/A' ); ?></div>
							<div><strong><?php esc_html_e( 'Subject:', 'indianagri-quiz-engine' ); ?></strong> <?php echo esc_html( $book->subject_name ? $book->subject_name : 'General' ); ?></div>
							<div><strong><?php esc_html_e( 'Examination:', 'indianagri-quiz-engine' ); ?></strong> <?php echo esc_html( $book->examination_name ? $book->examination_name : 'All' ); ?></div>
							<div><strong><?php esc_html_e( 'Access:', 'indianagri-quiz-engine' ); ?></strong> <?php echo 'paid' === $book->access_type ? '<span class="iaq-pill iaq-pill-paid">Paid</span>' : '<span class="iaq-pill iaq-pill-free">Free</span>'; ?></div>
							<div><strong><?php esc_html_e( 'Status:', 'indianagri-quiz-engine' ); ?></strong> <?php echo esc_html( ucfirst( $book->status ) ); ?></div>
						</div>
					</div>
				<?php endif; ?>
			</div>

			<!-- Assigned Practice Sets List Column -->
			<div class="iaq-list-column">
				<div class="iaq-card">
					<div class="iaq-card-header" style="display:flex;justify-content:space-between;align-items:center;">
						<h2>
							<span class="dashicons dashicons-networking"></span>
							<?php printf( esc_html__( 'Main Titles & Practice Sets Hierarchy (%1$d Titles, %2$d Sets)', 'indianagri-quiz-engine' ), count( $main_titles ), count( $assigned_quizzes ) ); ?>
						</h2>
					</div>
					<div class="iaq-card-body" style="padding:16px;">
						<?php if ( empty( $main_titles ) && empty( $assigned_quizzes ) ) : ?>
							<div style="padding:40px;text-align:center;color:#64748b;">
								<span class="dashicons dashicons-book" style="font-size:48px;width:48px;height:48px;color:#cbd5e1;margin-bottom:12px;"></span>
								<h3 style="margin:0 0 8px 0;color:#334155;"><?php esc_html_e( 'No Main Titles or Practice Sets Assigned Yet', 'indianagri-quiz-engine' ); ?></h3>
								<p style="margin:0;font-size:13px;"><?php esc_html_e( 'Use "1. Add Main Title" on the left to organize chapters/units, then create Practice Sets under each title.', 'indianagri-quiz-engine' ); ?></p>
							</div>
						<?php else : ?>
							<?php foreach ( $grouped_hierarchy as $group ) : ?>
								<div class="iaq-main-title-block" style="border:1px solid #e2e8f0;border-radius:8px;margin-bottom:20px;overflow:hidden;box-shadow:0 1px 3px rgba(0,0,0,0.04);">
									<div class="iaq-main-title-header" style="background:#f8fafc;padding:12px 16px;border-bottom:1px solid #e2e8f0;display:flex;justify-content:space-between;align-items:center;">
										<div style="display:flex;align-items:center;gap:10px;">
											<span class="dashicons dashicons-portfolio" style="color:#0284c7;font-size:20px;width:20px;height:20px;"></span>
											<h3 style="margin:0;font-size:15px;color:#0f172a;font-weight:700;">
												<?php echo esc_html( $group['title'] ); ?>
											</h3>
											<span class="iaq-pill" style="background:#e0f2fe;color:#0369a1;font-size:11px;font-weight:700;">
												<?php printf( esc_html__( '%d Practice Sets', 'indianagri-quiz-engine' ), count( $group['practice_sets'] ) ); ?>
											</span>
										</div>
										<div style="display:flex;align-items:center;gap:8px;">
											<?php if ( ! empty( $group['id'] ) ) : ?>
												<a href="<?php echo esc_url( admin_url( 'admin.php?page=iaq-books&action=manage_sets&book_id=' . $book_id . '&edit_title_id=' . $group['id'] ) ); ?>" class="iaq-table-action" style="color:#0284c7;" title="<?php esc_attr_e( 'Edit / Rename this Main Title', 'indianagri-quiz-engine' ); ?>">
													<span class="dashicons dashicons-edit"></span>
												</a>
												<a href="<?php echo esc_url( admin_url( 'admin.php?page=iaq-books&action=manage_sets&book_id=' . $book_id . '&title_id=' . $group['id'] ) ); ?>" class="iaq-btn iaq-btn-outline" style="padding:3px 8px;font-size:11px;" title="<?php esc_attr_e( 'Preselect this Main Title to add sets', 'indianagri-quiz-engine' ); ?>">
													<span class="dashicons dashicons-plus-alt" style="font-size:12px;vertical-align:middle;"></span> <?php esc_html_e( '+ Add Set', 'indianagri-quiz-engine' ); ?>
												</a>
												<a href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin.php?page=iaq-books&action=manage_sets&book_id=' . $book_id . '&iaq_action=delete_book_main_title&title_id=' . $group['id'] ), 'iaq_delete_book_main_title_' . $group['id'] ) ); ?>" class="iaq-table-action iaq-action-delete" title="<?php esc_attr_e( 'Delete this Main Title (quizzes remain preserved)', 'indianagri-quiz-engine' ); ?>" onclick="return confirm('<?php esc_attr_e( 'Are you sure you want to delete this Main Title? Any practice sets under it will remain in the system.', 'indianagri-quiz-engine' ); ?>');">
													<span class="dashicons dashicons-trash"></span>
												</a>
											<?php endif; ?>
										</div>
									</div>

									<?php if ( empty( $group['practice_sets'] ) ) : ?>
										<div style="padding:20px;text-align:center;color:#64748b;font-size:13px;">
											<?php esc_html_e( 'No practice sets attached to this Main Title yet. Use the form on the left to add sets.', 'indianagri-quiz-engine' ); ?>
										</div>
									<?php else : ?>
										<table class="iaq-admin-table" style="width:100%;border-collapse:collapse;">
											<thead>
												<tr style="background:#ffffff;border-bottom:1px solid #e2e8f0;text-align:left;font-size:12px;color:#64748b;">
													<th style="padding:10px 14px;width:75px;"><?php esc_html_e( 'Set #', 'indianagri-quiz-engine' ); ?></th>
													<th style="padding:10px 14px;"><?php esc_html_e( 'Practice Set Title', 'indianagri-quiz-engine' ); ?></th>
													<th style="padding:10px 14px;width:80px;"><?php esc_html_e( 'Questions', 'indianagri-quiz-engine' ); ?></th>
													<th style="padding:10px 14px;width:70px;"><?php esc_html_e( 'Marks', 'indianagri-quiz-engine' ); ?></th>
													<th style="padding:10px 14px;width:80px;"><?php esc_html_e( 'Duration', 'indianagri-quiz-engine' ); ?></th>
													<th style="padding:10px 14px;width:75px;"><?php esc_html_e( 'Status', 'indianagri-quiz-engine' ); ?></th>
													<th style="padding:10px 14px;text-align:right;width:170px;"><?php esc_html_e( 'Actions', 'indianagri-quiz-engine' ); ?></th>
												</tr>
											</thead>
											<tbody>
												<?php foreach ( $group['practice_sets'] as $pq ) : ?>
													<tr style="border-bottom:1px solid #f1f5f9;">
														<td style="padding:10px 14px;font-weight:700;color:#117E3A;">
															<?php printf( esc_html__( 'Set %d', 'indianagri-quiz-engine' ), esc_html( $pq->practice_set_number ) ); ?>
														</td>
														<td style="padding:10px 14px;">
															<strong><?php echo esc_html( $pq->title ); ?></strong>
															<div style="font-size:11px;color:#64748b;margin-top:2px;">
																Quiz ID: #<?php echo esc_html( $pq->id ); ?>
																<?php if ( ! empty( $pq->subject_name ) ) : ?>
																	&bull; <?php echo esc_html( $pq->subject_name ); ?>
																<?php endif; ?>
																&bull; <?php echo 'paid' === $pq->access_type ? '<span style="color:#d97706;">Paid</span>' : '<span style="color:#117E3A;">Free</span>'; ?>
															</div>
														</td>
														<td style="padding:10px 14px;color:#475569;font-weight:600;"><?php echo esc_html( $pq->total_questions ); ?> Qs</td>
														<td style="padding:10px 14px;color:#475569;"><?php echo esc_html( $pq->total_marks ); ?></td>
														<td style="padding:10px 14px;color:#475569;">
															<?php echo $pq->duration_minutes > 0 ? esc_html( $pq->duration_minutes ) . 'm' : esc_html__( 'Untimed', 'indianagri-quiz-engine' ); ?>
														</td>
														<td style="padding:10px 14px;">
															<span class="iaq-status-badge iaq-status-<?php echo esc_attr( $pq->status ); ?>">
																<?php echo esc_html( ucfirst( $pq->status ) ); ?>
															</span>
														</td>
														<td style="padding:10px 14px;text-align:right;">
															<button type="button" class="iaq-table-action iaq-btn-trigger-move-modal" data-quiz-id="<?php echo esc_attr( $pq->id ); ?>" data-quiz-title="<?php echo esc_attr( $pq->title ); ?>" data-current-title-id="<?php echo esc_attr( isset( $pq->main_title_id ) ? $pq->main_title_id : 0 ); ?>" data-sort-order="<?php echo esc_attr( isset( $pq->book_sort_order ) ? $pq->book_sort_order : 1 ); ?>" title="<?php esc_attr_e( 'Change / Move to Another Main Title', 'indianagri-quiz-engine' ); ?>" style="color:#0284c7;background:none;border:none;cursor:pointer;">
																<span class="dashicons dashicons-randomize"></span>
															</button>
															<button type="button" class="iaq-table-action iaq-btn-trigger-modal" data-quiz-id="<?php echo esc_attr( $pq->id ); ?>" data-quiz-title="<?php echo esc_attr( $pq->title ); ?>" title="<?php esc_attr_e( 'Bulk Import Questions into this Set', 'indianagri-quiz-engine' ); ?>" style="color:#117E3A;background:none;border:none;cursor:pointer;">
																<span class="dashicons dashicons-upload"></span>
															</button>
															<a href="<?php echo esc_url( admin_url( 'admin.php?page=iaq-quizzes&action=manage_questions&id=' . $pq->id ) ); ?>" class="iaq-table-action" title="<?php esc_attr_e( 'Manage & View Questions', 'indianagri-quiz-engine' ); ?>">
																<span class="dashicons dashicons-list-view"></span>
															</a>
															<a href="<?php echo esc_url( admin_url( 'admin.php?page=iaq-quizzes&action=edit&id=' . $pq->id ) ); ?>" class="iaq-table-action" title="<?php esc_attr_e( 'Edit Quiz Settings', 'indianagri-quiz-engine' ); ?>">
																<span class="dashicons dashicons-edit"></span>
															</a>
															<a href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin.php?page=iaq-books&action=manage_sets&book_id=' . $book_id . '&iaq_action=remove_book_quiz&quiz_id=' . $pq->id ), 'iaq_remove_book_quiz_' . $book_id . '_' . $pq->id ) ); ?>" class="iaq-table-action iaq-action-delete" title="<?php esc_attr_e( 'Detach from this book', 'indianagri-quiz-engine' ); ?>" onclick="return confirm('<?php esc_attr_e( 'Are you sure you want to remove this practice set from this book? The quiz and its questions will remain in the system.', 'indianagri-quiz-engine' ); ?>');">
																<span class="dashicons dashicons-no-alt"></span>
															</a>
														</td>
													</tr>
												<?php endforeach; ?>
											</tbody>
										</table>
									<?php endif; ?>
								</div>
							<?php endforeach; ?>
						<?php endif; ?>
					</div>
				</div>
			</div>
		</div>

		<!-- Modal: Move Book Practice Set to Another Main Title -->
		<div id="iaq-move-set-modal" style="display:none;position:fixed;top:0;left:0;right:0;bottom:0;background:rgba(15,23,42,0.6);z-index:99999;align-items:center;justify-content:center;">
			<div style="background:#fff;border-radius:8px;max-width:500px;width:90%;box-shadow:0 10px 25px rgba(0,0,0,0.2);overflow:hidden;">
				<div style="padding:16px 20px;background:#f8fafc;border-bottom:1px solid #e2e8f0;display:flex;justify-content:space-between;align-items:center;">
					<h3 style="margin:0;font-size:16px;color:#0f172a;display:flex;align-items:center;gap:8px;">
						<span class="dashicons dashicons-randomize" style="color:#0284c7;"></span>
						<span><?php esc_html_e( 'Move Practice Set to Another Main Title', 'indianagri-quiz-engine' ); ?></span>
					</h3>
					<button type="button" onclick="document.getElementById('iaq-move-set-modal').style.display='none';" style="background:none;border:none;cursor:pointer;color:#64748b;font-size:20px;">&times;</button>
				</div>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin.php?page=iaq-books&action=manage_sets&book_id=' . $book_id ) ); ?>" style="padding:20px;">
					<?php wp_nonce_field( 'iaq_move_book_practice_set_main_title_nonce' ); ?>
					<input type="hidden" name="book_id" value="<?php echo esc_attr( $book_id ); ?>">
					<input type="hidden" name="quiz_id" id="iaq-move-quiz-id" value="0">

					<div style="margin-bottom:16px;background:#f0f9ff;padding:12px;border:1px solid #bae6fd;border-radius:6px;">
						<div style="font-size:11px;color:#0369a1;font-weight:700;text-transform:uppercase;"><?php esc_html_e( 'Selected Practice Set', 'indianagri-quiz-engine' ); ?></div>
						<div id="iaq-move-quiz-title" style="font-size:14px;font-weight:700;color:#0f172a;margin-top:4px;"></div>
					</div>

					<div class="iaq-form-group" style="margin-bottom:14px;">
						<label for="iaq-move-target-title" style="display:block;font-weight:600;margin-bottom:6px;font-size:13px;"><?php esc_html_e( 'Select Target Main Title (Unit)', 'indianagri-quiz-engine' ); ?> <span class="iaq-required">*</span></label>
						<select name="main_title_id" id="iaq-move-target-title" class="iaq-select iaq-full-width" style="width:100%;padding:8px 10px;border:1px solid #cbd5e1;border-radius:6px;font-size:13px;">
							<option value="0"><?php esc_html_e( '— General (No Main Title) —', 'indianagri-quiz-engine' ); ?></option>
							<?php foreach ( $main_titles as $mt ) : ?>
								<option value="<?php echo esc_attr( $mt->id ); ?>">
									<?php echo esc_html( $mt->title ); ?> (<?php echo esc_html( $mt->practice_set_count ); ?> Sets)
								</option>
							<?php endforeach; ?>
						</select>
					</div>

					<div class="iaq-form-group" style="margin-bottom:16px;">
						<label for="iaq-move-sort-order" style="display:block;font-weight:600;margin-bottom:6px;font-size:13px;"><?php esc_html_e( 'Display Position / Sort Order', 'indianagri-quiz-engine' ); ?></label>
						<input type="number" min="1" name="sort_order" id="iaq-move-sort-order" class="iaq-input iaq-full-width" style="width:100%;padding:8px 10px;border:1px solid #cbd5e1;border-radius:6px;font-size:13px;" value="1">
					</div>

					<div style="display:flex;justify-content:flex-end;gap:10px;">
						<button type="button" class="iaq-btn iaq-btn-outline" onclick="document.getElementById('iaq-move-set-modal').style.display='none';"><?php esc_html_e( 'Cancel', 'indianagri-quiz-engine' ); ?></button>
						<button type="submit" name="iaq_move_book_practice_set_main_title" class="iaq-btn iaq-btn-primary" style="background:#0284c7;">
							<span class="dashicons dashicons-randomize"></span> <?php esc_html_e( 'Move Practice Set', 'indianagri-quiz-engine' ); ?>
						</button>
					</div>
				</form>
			</div>
		</div>

		<!-- Quick Bulk Import Modal for Existing Practice Set -->
		<div id="iaq-quiz-import-modal" style="display:none;position:fixed;top:0;left:0;right:0;bottom:0;background:rgba(15,23,42,0.6);z-index:99999;align-items:center;justify-content:center;">
			<div style="background:#fff;border-radius:8px;max-width:500px;width:90%;box-shadow:0 10px 25px rgba(0,0,0,0.2);overflow:hidden;">
				<div style="padding:16px 20px;background:#f8fafc;border-bottom:1px solid #e2e8f0;display:flex;justify-content:space-between;align-items:center;">
					<h3 style="margin:0;font-size:16px;color:#0f172a;display:flex;align-items:center;gap:8px;">
						<span class="dashicons dashicons-upload" style="color:#117E3A;"></span>
						<span id="iaq-modal-title"><?php esc_html_e( 'Bulk Import Questions', 'indianagri-quiz-engine' ); ?></span>
					</h3>
					<button type="button" onclick="document.getElementById('iaq-quiz-import-modal').style.display='none';" style="background:none;border:none;font-size:20px;cursor:pointer;color:#64748b;">&times;</button>
				</div>
				<form method="post" enctype="multipart/form-data" action="<?php echo esc_url( admin_url( 'admin.php?page=iaq-books&action=manage_sets&book_id=' . $book_id ) ); ?>" style="padding:20px;">
					<?php wp_nonce_field( 'iaq_bulk_import_to_quiz_nonce' ); ?>
					<input type="hidden" name="book_id" value="<?php echo esc_attr( $book_id ); ?>">
					<input type="hidden" name="quiz_id" id="iaq-modal-quiz-id" value="0">

					<p style="margin:0 0 16px 0;font-size:13px;color:#475569;">
						<?php esc_html_e( 'Select a JSON or CSV file containing questions (up to 200 MCQs at a time). All valid questions will be imported into the Question Bank and automatically assigned to this practice set.', 'indianagri-quiz-engine' ); ?>
					</p>

					<div class="iaq-form-group">
						<label for="iaq-modal-csv" style="font-weight:600;display:block;margin-bottom:6px;"><?php esc_html_e( 'Select Questions File (JSON or CSV)', 'indianagri-quiz-engine' ); ?> <span class="iaq-required">*</span></label>
						<input type="file" name="csv_file" id="iaq-modal-csv" accept=".json,.csv" class="iaq-full-width" required>
					</div>

					<div style="margin-top:20px;display:flex;justify-content:flex-end;gap:10px;">
						<button type="button" class="iaq-btn iaq-btn-outline" onclick="document.getElementById('iaq-quiz-import-modal').style.display='none';"><?php esc_html_e( 'Cancel', 'indianagri-quiz-engine' ); ?></button>
						<button type="submit" name="iaq_bulk_import_to_quiz" class="iaq-btn iaq-btn-primary">
							<span class="dashicons dashicons-upload"></span> <?php esc_html_e( 'Upload & Assign to Set', 'indianagri-quiz-engine' ); ?>
						</button>
					</div>
				</form>
			</div>
		</div>

		<script>
		document.addEventListener('DOMContentLoaded', function() {
			var triggers = document.querySelectorAll('.iaq-btn-trigger-modal');
			var modal    = document.getElementById('iaq-quiz-import-modal');
			var modalTitle = document.getElementById('iaq-modal-title');
			var modalQuizId = document.getElementById('iaq-modal-quiz-id');

			triggers.forEach(function(btn) {
				btn.addEventListener('click', function() {
					var qid   = this.getAttribute('data-quiz-id');
					var title = this.getAttribute('data-quiz-title');
					modalQuizId.value = qid;
					modalTitle.textContent = 'Import Questions to: ' + title;
					modal.style.display = 'flex';
				});
			});

			var moveTriggers      = document.querySelectorAll('.iaq-btn-trigger-move-modal');
			var moveModal         = document.getElementById('iaq-move-set-modal');
			var moveQuizIdInput   = document.getElementById('iaq-move-quiz-id');
			var moveQuizTitleEl   = document.getElementById('iaq-move-quiz-title');
			var moveTargetSelect  = document.getElementById('iaq-move-target-title');
			var moveSortOrderInput = document.getElementById('iaq-move-sort-order');

			moveTriggers.forEach(function(btn) {
				btn.addEventListener('click', function() {
					var qid        = this.getAttribute('data-quiz-id');
					var title      = this.getAttribute('data-quiz-title');
					var curTitleId = this.getAttribute('data-current-title-id');
					var sortOrder  = this.getAttribute('data-sort-order');
					if (moveQuizIdInput) moveQuizIdInput.value = qid;
					if (moveQuizTitleEl) moveQuizTitleEl.textContent = title + ' (Quiz #' + qid + ')';
					if (moveTargetSelect && curTitleId !== null) moveTargetSelect.value = curTitleId;
					if (moveSortOrderInput && sortOrder) moveSortOrderInput.value = sortOrder;
					if (moveModal) moveModal.style.display = 'flex';
				});
			});
		});
		</script>
	</div>
	<?php
	return;
endif;

// Default View: Books Catalog Table + Add/Edit Form
$books = IAQ_Practice_Sets::get_books( array( 'status' => '' ) );
?>

<div class="wrap iaq-admin-wrap">
	<div class="iaq-header-banner">
		<div class="iaq-header-title">
			<div class="iaq-header-badge"><?php esc_html_e( 'IndianAgriExam.com', 'indianagri-quiz-engine' ); ?></div>
			<h1><?php esc_html_e( 'Practice Books Management', 'indianagri-quiz-engine' ); ?></h1>
			<p class="iaq-header-desc">
				<?php esc_html_e( 'Manage agricultural reference books, author attributions, cover artwork, and organize practice sets by book without modifying code.', 'indianagri-quiz-engine' ); ?>
			</p>
		</div>
	</div>

	<div class="iaq-two-col-layout" style="display:grid;grid-template-columns:360px 1fr;gap:24px;margin-top:20px;">
		<!-- Add / Edit Book Form Column -->
		<div class="iaq-form-column">
			<div class="iaq-card">
				<div class="iaq-card-header">
					<h2>
						<span class="dashicons dashicons-<?php echo $edit_book ? 'edit' : 'plus-alt'; ?>"></span>
						<?php echo $edit_book ? esc_html__( 'Edit Practice Book', 'indianagri-quiz-engine' ) : esc_html__( 'Add New Practice Book', 'indianagri-quiz-engine' ); ?>
					</h2>
				</div>
				<div class="iaq-card-body">
					<form method="post" enctype="multipart/form-data" action="<?php echo esc_url( admin_url( 'admin.php?page=iaq-books' ) ); ?>">
						<?php wp_nonce_field( 'iaq_save_book_nonce' ); ?>
						<?php if ( $edit_book ) : ?>
							<input type="hidden" name="id" value="<?php echo esc_attr( $edit_book->id ); ?>">
						<?php endif; ?>

						<div class="iaq-form-group">
							<label for="book-title"><?php esc_html_e( 'Book Title', 'indianagri-quiz-engine' ); ?> <span class="iaq-required">*</span></label>
							<input type="text" name="title" id="book-title" class="iaq-input iaq-full-width" value="<?php echo esc_attr( $edit_book ? $edit_book->title : '' ); ?>" placeholder="<?php esc_attr_e( 'e.g., A Competitive Book of Agriculture', 'indianagri-quiz-engine' ); ?>" required>
						</div>

						<div class="iaq-form-group">
							<label for="book-author"><?php esc_html_e( 'Author / Source', 'indianagri-quiz-engine' ); ?></label>
							<input type="text" name="author" id="book-author" class="iaq-input iaq-full-width" value="<?php echo esc_attr( $edit_book ? $edit_book->author : '' ); ?>" placeholder="<?php esc_attr_e( 'e.g., Nem Raj Sundha, Arun Katyayan', 'indianagri-quiz-engine' ); ?>">
						</div>

						<div class="iaq-form-group">
							<label for="book-slug"><?php esc_html_e( 'URL Slug', 'indianagri-quiz-engine' ); ?></label>
							<input type="text" name="slug" id="book-slug" class="iaq-input iaq-full-width" value="<?php echo esc_attr( $edit_book ? $edit_book->slug : '' ); ?>" placeholder="<?php esc_attr_e( 'e.g., nem-raj-sundha-agriculture', 'indianagri-quiz-engine' ); ?>">
						</div>

						<?php $current_cover = $edit_book && ! empty( $edit_book->cover_image_url ) ? $edit_book->cover_image_url : ''; ?>
						<div class="iaq-form-group">
							<label for="book-cover-file"><?php esc_html_e( 'Book Cover Image', 'indianagri-quiz-engine' ); ?></label>
							<input type="hidden" name="cover_image_url" id="book-cover" value="<?php echo esc_attr( $current_cover ); ?>">

							<div style="display:flex;align-items:center;gap:12px;padding:10px;background:#f8fafc;border:1px solid #cbd5e1;border-radius:8px;margin-bottom:8px;">
								<div id="iaq-book-cover-preview-wrap" style="width:54px;height:70px;border-radius:6px;overflow:hidden;border:1px solid #e2e8f0;background:#ffffff;display:flex;align-items:center;justify-content:center;flex-shrink:0;">
									<img id="iaq-book-cover-preview" src="<?php echo esc_url( $current_cover ); ?>" alt="" style="width:100%;height:100%;object-fit:cover;<?php echo empty( $current_cover ) ? 'display:none;' : ''; ?>">
									<span id="iaq-book-cover-placeholder" class="dashicons dashicons-book-alt" style="font-size:26px;width:26px;height:26px;color:#94a3b8;<?php echo ! empty( $current_cover ) ? 'display:none;' : ''; ?>"></span>
								</div>
								<div style="display:flex;flex-direction:column;gap:6px;flex:1;min-width:0;">
									<div style="display:flex;gap:6px;flex-wrap:wrap;">
										<button type="button" id="iaq-select-book-cover-btn" class="iaq-btn iaq-btn-outline" style="padding:5px 10px;font-size:12px;">
											<span class="dashicons dashicons-format-image" style="font-size:14px;width:14px;height:14px;"></span> <?php esc_html_e( 'Select / Upload Image', 'indianagri-quiz-engine' ); ?>
										</button>
										<button type="button" id="iaq-remove-book-cover-btn" class="iaq-btn iaq-btn-outline" style="padding:5px 10px;font-size:12px;color:#dc2626;border-color:#fecaca;<?php echo empty( $current_cover ) ? 'display:none;' : ''; ?>">
											<?php esc_html_e( 'Remove', 'indianagri-quiz-engine' ); ?>
										</button>
									</div>
									<input type="file" name="book_cover_file" id="book-cover-file" accept="image/jpeg,image/png,image/gif,image/webp" style="font-size:11.5px;max-width:100%;">
								</div>
							</div>
							<span class="iaq-card-help"><?php esc_html_e( 'Upload an image file or choose from WordPress Media Library (JPG, PNG, WebP).', 'indianagri-quiz-engine' ); ?></span>
						</div>

						<div class="iaq-form-group">
							<label for="book-subject"><?php esc_html_e( 'Associated Subject', 'indianagri-quiz-engine' ); ?></label>
							<select name="subject_id" id="book-subject" class="iaq-select iaq-full-width">
								<option value="0"><?php esc_html_e( '— General / Multiple Subjects —', 'indianagri-quiz-engine' ); ?></option>
								<?php foreach ( $subjects as $subj ) : ?>
									<option value="<?php echo esc_attr( $subj->id ); ?>" <?php selected( $edit_book ? $edit_book->subject_id : 0, $subj->id ); ?>>
										<?php echo esc_html( $subj->name ); ?>
									</option>
								<?php endforeach; ?>
							</select>
						</div>

						<div class="iaq-form-group">
							<label for="book-exam"><?php esc_html_e( 'Associated Examination', 'indianagri-quiz-engine' ); ?></label>
							<select name="examination_id" id="book-exam" class="iaq-select iaq-full-width">
								<option value="0"><?php esc_html_e( '— All Examinations / Competitive Exams —', 'indianagri-quiz-engine' ); ?></option>
								<?php foreach ( $exams as $ex ) : ?>
									<option value="<?php echo esc_attr( $ex->id ); ?>" <?php selected( $edit_book ? $edit_book->examination_id : 0, $ex->id ); ?>>
										<?php echo esc_html( $ex->name ); ?> (<?php echo esc_html( $ex->code ); ?>)
									</option>
								<?php endforeach; ?>
							</select>
						</div>

						<div style="display:grid;grid-template-columns:1fr 1fr;gap:12px;">
							<div class="iaq-form-group">
								<label for="book-access"><?php esc_html_e( 'Access Tier', 'indianagri-quiz-engine' ); ?></label>
								<select name="access_type" id="book-access" class="iaq-select iaq-full-width">
									<option value="paid" <?php selected( $edit_book ? $edit_book->access_type : 'paid', 'paid' ); ?>><?php esc_html_e( 'Paid / Premium', 'indianagri-quiz-engine' ); ?></option>
									<option value="free" <?php selected( $edit_book ? $edit_book->access_type : '', 'free' ); ?>><?php esc_html_e( 'Free', 'indianagri-quiz-engine' ); ?></option>
								</select>
							</div>

							<div class="iaq-form-group">
								<label for="book-order"><?php esc_html_e( 'Display Order', 'indianagri-quiz-engine' ); ?></label>
								<input type="number" min="0" name="display_order" id="book-order" class="iaq-input iaq-full-width" value="<?php echo esc_attr( $edit_book ? $edit_book->display_order : 0 ); ?>">
							</div>
						</div>

						<div class="iaq-form-group">
							<label for="book-status"><?php esc_html_e( 'Publication Status', 'indianagri-quiz-engine' ); ?></label>
							<select name="status" id="book-status" class="iaq-select iaq-full-width">
								<option value="published" <?php selected( $edit_book ? $edit_book->status : 'published', 'published' ); ?>><?php esc_html_e( 'Published (Live)', 'indianagri-quiz-engine' ); ?></option>
								<option value="draft" <?php selected( $edit_book ? $edit_book->status : '', 'draft' ); ?>><?php esc_html_e( 'Draft (Hidden)', 'indianagri-quiz-engine' ); ?></option>
								<option value="archived" <?php selected( $edit_book ? $edit_book->status : '', 'archived' ); ?>><?php esc_html_e( 'Archived', 'indianagri-quiz-engine' ); ?></option>
							</select>
						</div>

						<div class="iaq-form-group">
							<label for="book-desc"><?php esc_html_e( 'Book Overview / Description', 'indianagri-quiz-engine' ); ?></label>
							<textarea name="description" id="book-desc" rows="3" class="iaq-textarea iaq-full-width" placeholder="<?php esc_attr_e( 'Brief summary of book chapters and exam focus...', 'indianagri-quiz-engine' ); ?>"><?php echo esc_textarea( $edit_book ? $edit_book->description : '' ); ?></textarea>
						</div>

						<div style="margin-top:20px;display:flex;gap:10px;">
							<button type="submit" name="iaq_save_book" class="iaq-btn iaq-btn-primary" style="flex:1;">
								<span class="dashicons dashicons-saved"></span> <?php echo $edit_book ? esc_html__( 'Update Book', 'indianagri-quiz-engine' ) : esc_html__( 'Save Book', 'indianagri-quiz-engine' ); ?>
							</button>
							<?php if ( $edit_book ) : ?>
								<a href="<?php echo esc_url( admin_url( 'admin.php?page=iaq-books' ) ); ?>" class="iaq-btn iaq-btn-outline">
									<?php esc_html_e( 'Cancel', 'indianagri-quiz-engine' ); ?>
								</a>
							<?php endif; ?>
						</div>
					</form>
				</div>
			</div>
		</div>

		<!-- Books Table Column -->
		<div class="iaq-list-column">
			<div class="iaq-card">
				<div class="iaq-card-header" style="display:flex;justify-content:space-between;align-items:center;">
					<h2>
						<span class="dashicons dashicons-book"></span>
						<?php printf( esc_html__( 'Configured Books (%d)', 'indianagri-quiz-engine' ), count( $books ) ); ?>
					</h2>
				</div>
				<div class="iaq-card-body" style="padding:0;">
					<?php if ( empty( $books ) ) : ?>
						<div style="padding:40px;text-align:center;color:#64748b;">
							<span class="dashicons dashicons-book-alt" style="font-size:48px;width:48px;height:48px;color:#cbd5e1;margin-bottom:12px;"></span>
							<h3 style="margin:0 0 8px 0;color:#334155;"><?php esc_html_e( 'No Books Found', 'indianagri-quiz-engine' ); ?></h3>
							<p style="margin:0;font-size:13px;"><?php esc_html_e( 'Add your first reference book using the form on the left.', 'indianagri-quiz-engine' ); ?></p>
						</div>
					<?php else : ?>
						<table class="iaq-admin-table" style="width:100%;border-collapse:collapse;">
							<thead>
								<tr style="background:#f8fafc;border-bottom:1px solid #e2e8f0;text-align:left;">
									<th style="padding:12px 16px;width:54px;"><?php esc_html_e( 'Cover', 'indianagri-quiz-engine' ); ?></th>
									<th style="padding:12px 16px;"><?php esc_html_e( 'Book & Author', 'indianagri-quiz-engine' ); ?></th>
									<th style="padding:12px 16px;width:120px;"><?php esc_html_e( 'Practice Sets', 'indianagri-quiz-engine' ); ?></th>
									<th style="padding:12px 16px;width:80px;"><?php esc_html_e( 'Access', 'indianagri-quiz-engine' ); ?></th>
									<th style="padding:12px 16px;width:70px;"><?php esc_html_e( 'Order', 'indianagri-quiz-engine' ); ?></th>
									<th style="padding:12px 16px;width:80px;"><?php esc_html_e( 'Status', 'indianagri-quiz-engine' ); ?></th>
									<th style="padding:12px 16px;text-align:right;width:170px;"><?php esc_html_e( 'Actions', 'indianagri-quiz-engine' ); ?></th>
								</tr>
							</thead>
							<tbody>
								<?php foreach ( $books as $b ) : ?>
									<tr style="border-bottom:1px solid #f1f5f9;">
										<td style="padding:12px 16px;">
											<?php if ( ! empty( $b->cover_image_url ) ) : ?>
												<img src="<?php echo esc_url( $b->cover_image_url ); ?>" alt="<?php echo esc_attr( $b->title ); ?>" style="width:36px;height:48px;object-fit:cover;border-radius:4px;box-shadow:0 1px 3px rgba(0,0,0,0.1);">
											<?php else : ?>
												<div style="width:36px;height:48px;background:linear-gradient(135deg, #117E3A, #0d5f2c);color:#fff;border-radius:4px;display:flex;align-items:center;justify-content:center;font-size:18px;">
													<span class="dashicons dashicons-book-alt" style="font-size:18px;width:18px;height:18px;"></span>
												</div>
											<?php endif; ?>
										</td>
										<td style="padding:12px 16px;">
											<div style="font-weight:700;color:#0f172a;font-size:14px;">
												<a href="<?php echo esc_url( admin_url( 'admin.php?page=iaq-books&action=manage_sets&book_id=' . $b->id ) ); ?>" style="color:#0f172a;text-decoration:none;">
													<?php echo esc_html( $b->title ); ?>
												</a>
											</div>
											<div style="font-size:12px;color:#64748b;margin-top:2px;">
												<?php if ( ! empty( $b->author ) ) : ?>
													<span><?php printf( esc_html__( 'By %s', 'indianagri-quiz-engine' ), esc_html( $b->author ) ); ?></span> &bull;
												<?php endif; ?>
												<?php echo esc_html( $b->subject_name ? $b->subject_name : 'General Agriculture' ); ?>
												<?php if ( ! empty( $b->examination_name ) ) : ?>
													&bull; <span class="iaq-pill iaq-pill-category" style="padding:2px 6px;font-size:10px;"><?php echo esc_html( $b->examination_name ); ?></span>
												<?php endif; ?>
											</div>
										</td>
										<td style="padding:12px 16px;">
											<a href="<?php echo esc_url( admin_url( 'admin.php?page=iaq-books&action=manage_sets&book_id=' . $b->id ) ); ?>" class="iaq-pill" style="background:#f0fdf4;color:#117E3A;font-weight:700;text-decoration:none;display:inline-flex;align-items:center;gap:4px;">
												<span class="dashicons dashicons-list-view" style="font-size:14px;width:14px;height:14px;"></span>
												<?php printf( esc_html__( '%d Sets', 'indianagri-quiz-engine' ), (int) $b->practice_sets_count ); ?>
											</a>
										</td>
										<td style="padding:12px 16px;">
											<?php echo 'paid' === $b->access_type ? '<span class="iaq-pill iaq-pill-paid">Paid</span>' : '<span class="iaq-pill iaq-pill-free">Free</span>'; ?>
										</td>
										<td style="padding:12px 16px;color:#64748b;font-weight:600;">
											<?php echo esc_html( $b->display_order ); ?>
										</td>
										<td style="padding:12px 16px;">
											<span class="iaq-status-badge iaq-status-<?php echo esc_attr( $b->status ); ?>">
												<?php echo esc_html( ucfirst( $b->status ) ); ?>
											</span>
										</td>
										<td style="padding:12px 16px;text-align:right;white-space:nowrap;">
											<a href="<?php echo esc_url( admin_url( 'admin.php?page=iaq-books&action=manage_sets&book_id=' . $b->id ) ); ?>" class="iaq-btn iaq-btn-primary" style="padding:4px 8px;font-size:12px;margin-right:4px;" title="<?php esc_attr_e( 'Create New Practice Set or Bulk Import', 'indianagri-quiz-engine' ); ?>">
												<span class="dashicons dashicons-plus-alt" style="font-size:13px;vertical-align:middle;margin-right:2px;"></span><?php esc_html_e( '+ Set', 'indianagri-quiz-engine' ); ?>
											</a>
											<a href="<?php echo esc_url( admin_url( 'admin.php?page=iaq-books&action=manage_sets&book_id=' . $b->id ) ); ?>" class="iaq-btn iaq-btn-outline" style="padding:4px 8px;font-size:12px;margin-right:4px;" title="<?php esc_attr_e( 'Manage Practice Sets', 'indianagri-quiz-engine' ); ?>">
												<?php esc_html_e( 'Manage Sets', 'indianagri-quiz-engine' ); ?>
											</a>
											<a href="<?php echo esc_url( admin_url( 'admin.php?page=iaq-books&action=edit&edit_id=' . $b->id ) ); ?>" class="iaq-table-action" title="<?php esc_attr_e( 'Edit Book', 'indianagri-quiz-engine' ); ?>">
												<span class="dashicons dashicons-edit"></span>
											</a>
											<a href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin.php?page=iaq-books&iaq_action=delete_book&id=' . $b->id ), 'iaq_delete_book_' . $b->id ) ); ?>" class="iaq-table-action iaq-action-delete" title="<?php esc_attr_e( 'Archive Book', 'indianagri-quiz-engine' ); ?>" onclick="return confirm('<?php esc_attr_e( 'Are you sure you want to archive this book? Historical student attempts will be safely preserved.', 'indianagri-quiz-engine' ); ?>');">
												<span class="dashicons dashicons-trash"></span>
											</a>
										</td>
									</tr>
								<?php endforeach; ?>
							</tbody>
						</table>
					<?php endif; ?>
				</div>
			</div>
		</div>
	</div>
</div>
<script>
document.addEventListener('DOMContentLoaded', function() {
	var urlInput   = document.getElementById('book-cover');
	var fileInput  = document.getElementById('book-cover-file');
	var previewImg = document.getElementById('iaq-book-cover-preview');
	var placeholder = document.getElementById('iaq-book-cover-placeholder');
	var selectBtn  = document.getElementById('iaq-select-book-cover-btn');
	var removeBtn  = document.getElementById('iaq-remove-book-cover-btn');
	var mediaFrame = null;

	function showPreview(src) {
		if (src) {
			if (previewImg) { previewImg.src = src; previewImg.style.display = 'block'; }
			if (placeholder) { placeholder.style.display = 'none'; }
			if (removeBtn) { removeBtn.style.display = 'inline-flex'; }
		} else {
			if (previewImg) { previewImg.removeAttribute('src'); previewImg.style.display = 'none'; }
			if (placeholder) { placeholder.style.display = 'inline-block'; }
			if (removeBtn) { removeBtn.style.display = 'none'; }
		}
	}

	if (selectBtn) {
		selectBtn.addEventListener('click', function(e) {
			e.preventDefault();
			if (typeof wp !== 'undefined' && wp.media) {
				if (mediaFrame) {
					mediaFrame.open();
					return;
				}
				mediaFrame = wp.media({
					title: 'Select Book Cover Image',
					button: { text: 'Use This Image' },
					library: { type: 'image' },
					multiple: false
				});
				mediaFrame.on('select', function() {
					var attachment = mediaFrame.state().get('selection').first().toJSON();
					if (attachment && attachment.url) {
						if (urlInput) { urlInput.value = attachment.url; }
						if (fileInput) { fileInput.value = ''; }
						showPreview(attachment.url);
					}
				});
				mediaFrame.open();
			} else if (fileInput) {
				fileInput.click();
			}
		});
	}

	if (fileInput) {
		fileInput.addEventListener('change', function() {
			if (this.files && this.files[0]) {
				var reader = new FileReader();
				reader.onload = function(ev) {
					showPreview(ev.target.result);
				};
				reader.readAsDataURL(this.files[0]);
			}
		});
	}

	if (removeBtn) {
		removeBtn.addEventListener('click', function(e) {
			e.preventDefault();
			if (urlInput) { urlInput.value = ''; }
			if (fileInput) { fileInput.value = ''; }
			showPreview('');
		});
	}
});
</script>
