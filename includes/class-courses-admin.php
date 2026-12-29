<?php
/**
 * Admin controller for the isolated Course Management module.
 * Handles menus, assets, form actions, and drag-and-drop AJAX reordering
 * without altering existing IAQ admin pages or handlers.
 *
 * @package IndianAgri_Quiz_Engine
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class IAQ_Courses_Admin {

	/**
	 * Hook isolated Course Management handlers.
	 */
	public static function init() {
		add_action( 'admin_init', array( __CLASS__, 'handle_actions' ) );
		add_action( 'wp_ajax_iaq_course_reorder_level', array( __CLASS__, 'ajax_reorder_level' ) );
		add_action( 'wp_ajax_iaq_course_search_qb_questions', array( __CLASS__, 'ajax_search_qb_questions' ) );
		add_filter( 'safe_style_css', array( __CLASS__, 'allow_rich_course_styles' ) );
	}

	/**
	 * Ensure WordPress wp_kses_post preserves text colors, background highlights,
	 * font sizes, borders, and alignment inside Course & Lesson rich text content.
	 *
	 * @param array $styles Allowed CSS properties.
	 * @return array
	 */
	public static function allow_rich_course_styles( $styles ) {
		$extra = array(
			'color',
			'background-color',
			'font-size',
			'font-weight',
			'font-style',
			'text-decoration',
			'text-align',
			'line-height',
			'border',
			'border-color',
			'border-collapse',
			'padding',
			'margin',
		);
		return array_values( array_unique( array_merge( (array) $styles, $extra ) ) );
	}

	/**
	 * Render a full-featured WordPress Visual + HTML editor with visible Color, Highlight,
	 * Bold, Italic, Underline, Font Size, Alignment, Subscript/Superscript, and Media controls.
	 *
	 * @param string $content       Initial HTML content.
	 * @param string $editor_id     Unique DOM ID.
	 * @param string $textarea_name Form field name.
	 * @param int    $rows          Editor height in rows.
	 */
	public static function render_rich_wp_editor( $content, $editor_id, $textarea_name, $rows = 12 ) {
		if ( ! function_exists( 'wp_editor' ) ) {
			echo '<textarea name="' . esc_attr( $textarea_name ) . '" id="' . esc_attr( $editor_id ) . '" rows="' . absint( $rows ) . '" class="iaq-textarea iaq-full-width">' . esc_textarea( (string) $content ) . '</textarea>';
			return;
		}
		wp_editor(
			(string) $content,
			$editor_id,
			array(
				'textarea_name'    => $textarea_name,
				'textarea_rows'    => absint( $rows ),
				'wpautop'          => true,
				'default_editor'   => 'tinymce',
				'media_buttons'    => true,
				'drag_drop_upload' => true,
				'quicktags'        => true,
				'tinymce'          => array(
					'wpautop'                       => true,
					'wordpress_adv_hidden'          => false,
					'paste_as_text'                 => false,
					'paste_remove_styles_if_webkit' => false,
					'toolbar1'                      => 'formatselect,fontsizeselect,bold,italic,underline,forecolor,backcolor,alignleft,aligncenter,alignright,alignjustify,bullist,numlist,link,undo,redo,removeformat,fullscreen',
					'toolbar2'                      => 'fontselect,strikethrough,outdent,indent,blockquote,hr,pastetext,charmap',
					'block_formats'                 => 'Paragraph=p;Heading 1=h1;Heading 2=h2;Heading 3=h3;Heading 4=h4;Preformatted=pre',
					'fontsize_formats'              => '12px 13px 14px 15px 16px 18px 20px 22px 24px 28px 32px',
					'content_style'                 => 'body{font-family:Poppins,system-ui,-apple-system,sans-serif;font-size:15px;line-height:1.72;color:#1e293b;padding:14px 18px;max-width:920px;margin:0 auto;}h1,h2,h3{color:#065f31;font-weight:700;margin-top:1.2em;}table{border-collapse:collapse;width:100%;margin:12px 0;}th,td{border:1px solid #cbd5e1;padding:8px 10px;}th{background:#f1f5f9;font-weight:700;}.iaq-blk{margin:14px 0;padding:14px 16px;border-radius:10px;border-left:4px solid #08783f;background:#f0fdf4;}.iaq-blk-title{display:block;margin-bottom:4px;font-size:12px;font-weight:800;text-transform:uppercase;letter-spacing:0.45px;color:#065f46;}.iaq-blk-concept{border-left-color:#0284c7;background:#f0f9ff;}.iaq-blk-concept .iaq-blk-title{color:#075985;}.iaq-blk-exam{border-left-color:#d97706;background:#fffbeb;}.iaq-blk-exam .iaq-blk-title{color:#92400e;}.iaq-blk-example{border-left-color:#7c3aed;background:#f5f3ff;}.iaq-blk-example .iaq-blk-title{color:#5b21b6;}.iaq-blk-revision{border-left-color:#0d9488;background:#f0fdfa;}.iaq-blk-revision .iaq-blk-title{color:#115e59;}.iaq-blk-note{border-left-color:#dc2626;background:#fef2f2;}.iaq-blk-note .iaq-blk-title{color:#991b1b;}.iaq-blk-summary,.iaq-blk-takeaways{border-left-color:#15803d;background:#ecfdf5;}.iaq-blk-authors{border-left-color:#0f766e;background:#f0fdfa;}.iaq-blk-facts{border-left-color:#2563eb;background:#eff6ff;}.iaq-blk-scientific{border-left-color:#16a34a;background:#f0fdf4;font-style:italic;}.iaq-blk-formula{border-left-color:#4f46e5;background:#eef2ff;}.iaq-blk-comparison{border-left-color:#475569;background:#f8fafc;}.iaq-blk-flowchart{border-left-color:#0891b2;background:#ecfeff;}.iaq-blk-diagram{border-left-color:#059669;background:#f0fdf4;}.iaq-blk-pyq{border-left-color:#7e22ce;background:#faf5ff;}.iaq-blk-jrf{border-left-color:#b45309;background:#fffbeb;}.iaq-blk-trick{border-left-color:#e11d48;background:#fff1f2;}',
				),
			)
		);
	}

	/**
	 * Register the Course Management top-level menu and its 4 submenus.
	 *
	 * @param string $capability Capability slug.
	 */
	public static function register_menus( $capability ) {
		add_menu_page(
			__( 'Course Management', 'indianagri-quiz-engine' ),
			__( 'Course Management', 'indianagri-quiz-engine' ),
			$capability,
			'iaq-courses',
			array( __CLASS__, 'render_all_courses_page' ),
			'dashicons-book-alt',
			57
		);

		add_submenu_page(
			'iaq-courses',
			__( 'All Courses', 'indianagri-quiz-engine' ),
			__( 'All Courses', 'indianagri-quiz-engine' ),
			$capability,
			'iaq-courses',
			array( __CLASS__, 'render_all_courses_page' )
		);

		add_submenu_page(
			'iaq-courses',
			__( 'Add New Course', 'indianagri-quiz-engine' ),
			__( 'Add New Course', 'indianagri-quiz-engine' ),
			$capability,
			'iaq-add-course',
			array( __CLASS__, 'render_add_course_page' )
		);

		add_submenu_page(
			'iaq-courses',
			__( 'Course Curriculum', 'indianagri-quiz-engine' ),
			__( 'Course Curriculum', 'indianagri-quiz-engine' ),
			$capability,
			'iaq-course-curriculum',
			array( __CLASS__, 'render_curriculum_page' )
		);

		add_submenu_page(
			'iaq-courses',
			__( 'Course Progress', 'indianagri-quiz-engine' ),
			__( 'Course Progress', 'indianagri-quiz-engine' ),
			$capability,
			'iaq-course-progress',
			array( __CLASS__, 'render_progress_page' )
		);

		add_submenu_page(
			'iaq-courses',
			__( 'Import from Tutor LMS', 'indianagri-quiz-engine' ),
			__( 'Import from Tutor LMS', 'indianagri-quiz-engine' ),
			$capability,
			'iaq-import-tutor-lms',
			array( __CLASS__, 'render_import_tutor_lms_page' )
		);
	}

	/**
	 * Enqueue isolated assets strictly on Course Management screens.
	 *
	 * @param string $hook_suffix Admin page hook suffix.
	 */
	public static function enqueue_assets( $hook_suffix ) {
		if ( false === strpos( $hook_suffix, 'iaq-course' ) && false === strpos( $hook_suffix, 'iaq-add-course' ) ) {
			return;
		}

		if ( function_exists( 'wp_enqueue_media' ) ) {
			wp_enqueue_media();
		}

		wp_enqueue_style(
			'iaq-courses-admin-css',
			IAQ_PLUGIN_URL . 'assets/css/courses-admin.css',
			array(),
			IAQ_VERSION
		);

		wp_enqueue_script(
			'iaq-courses-admin-js',
			IAQ_PLUGIN_URL . 'assets/js/courses-admin.js',
			array( 'jquery' ),
			IAQ_VERSION,
			true
		);

		if ( function_exists( 'wp_localize_script' ) ) {
			wp_localize_script(
				'iaq-courses-admin-js',
				'iaqCoursesAdmin',
				array(
					'ajaxUrl' => admin_url( 'admin-ajax.php' ),
					'nonce'   => function_exists( 'wp_create_nonce' ) ? wp_create_nonce( 'iaq_courses_ajax_nonce' ) : '',
				)
			);
		}
	}

	/**
	 * Process Course Management form POST/GET mutations safely.
	 */
	public static function handle_actions() {
		if ( ! is_admin() || ( ! current_user_can( 'manage_options' ) && ! current_user_can( 'manage_iaq_quizzes' ) && ! current_user_can( 'administrator' ) ) ) {
			return;
		}

		// 1. Save / Update Course.
		if ( isset( $_POST['iaq_save_course'] ) ) {
			check_admin_referer( 'iaq_save_course_nonce' );
			if ( ! empty( $_POST['iaq_force_publish'] ) ) {
				$_POST['status'] = 'published';
			}
			$res = IAQ_Courses::save_course( $_POST );
			if ( ! is_wp_error( $res ) && $res > 0 ) {
				$next_step = isset( $_POST['next_step'] ) ? sanitize_key( $_POST['next_step'] ) : 'curriculum';
				if ( 'additional' === $next_step ) {
					$dest = admin_url( 'admin.php?page=iaq-add-course&course_id=' . absint( $res ) . '&step=additional&msg=course_saved' );
				} elseif ( 'basics' === $next_step ) {
					$dest = admin_url( 'admin.php?page=iaq-add-course&course_id=' . absint( $res ) . '&step=basics&msg=course_saved' );
				} else {
					$dest = admin_url( 'admin.php?page=iaq-course-curriculum&course_id=' . absint( $res ) . '&msg=course_saved' );
				}
				wp_safe_redirect( $dest );
				exit;
			}
		}

		// 2. Archive Course.
		if ( isset( $_GET['iaq_course_action'] ) && 'delete_course' === $_GET['iaq_course_action'] && isset( $_GET['course_id'] ) ) {
			$cid = absint( $_GET['course_id'] );
			check_admin_referer( 'iaq_delete_course_' . $cid );
			IAQ_Courses::delete_course( $cid );
			wp_safe_redirect( admin_url( 'admin.php?page=iaq-courses&msg=course_deleted' ) );
			exit;
		}

		// 2B. Toggle Course Published/Draft Status.
		if ( isset( $_GET['iaq_course_action'] ) && 'toggle_status' === $_GET['iaq_course_action'] && isset( $_GET['course_id'] ) ) {
			$cid    = absint( $_GET['course_id'] );
			$target = isset( $_GET['target'] ) ? sanitize_key( $_GET['target'] ) : 'published';
			check_admin_referer( 'iaq_toggle_course_status_' . $cid );
			IAQ_Courses::set_course_status( $cid, $target );
			wp_safe_redirect( admin_url( 'admin.php?page=iaq-courses&msg=course_saved' ) );
			exit;
		}

		// 2C. Duplicate Course.
		if ( isset( $_GET['iaq_course_action'] ) && 'duplicate_course' === $_GET['iaq_course_action'] && isset( $_GET['course_id'] ) ) {
			$cid = absint( $_GET['course_id'] );
			check_admin_referer( 'iaq_duplicate_course_' . $cid );
			$new_id = IAQ_Courses::duplicate_course( $cid );
			if ( ! is_wp_error( $new_id ) && $new_id > 0 ) {
				wp_safe_redirect( admin_url( 'admin.php?page=iaq-course-curriculum&course_id=' . absint( $new_id ) . '&msg=course_duplicated' ) );
				exit;
			}
			wp_safe_redirect( admin_url( 'admin.php?page=iaq-courses' ) );
			exit;
		}

		// 2D. Read-Only 1-Click Import Single Course from Tutor LMS.
		if ( isset( $_POST['iaq_import_tutor_course'] ) && isset( $_POST['tutor_course_id'] ) ) {
			check_admin_referer( 'iaq_import_tutor_nonce' );
			$tid = absint( $_POST['tutor_course_id'] );
			$res = IAQ_Courses::import_course_from_tutor_lms( $tid );
			if ( ! is_wp_error( $res ) && ! empty( $res['iaq_course_id'] ) ) {
				$flag = ! empty( $res['already_imported'] ) ? 'already_imported' : 'tutor_imported';
				wp_safe_redirect(
					admin_url(
						'admin.php?page=iaq-course-curriculum&course_id=' . absint( $res['iaq_course_id'] ) .
						'&msg=' . $flag .
						'&imp_subj=' . absint( $res['subjects_created'] ) .
						'&imp_chap=' . absint( $res['chapters_created'] )
					)
				);
				exit;
			}
			wp_safe_redirect( admin_url( 'admin.php?page=iaq-import-tutor-lms&err=import_failed' ) );
			exit;
		}

		// 2E. Read-Only 1-Click Import Single Quiz from Tutor LMS -> Practice Set / Mock Test / PYQ.
		if ( isset( $_POST['iaq_import_tutor_quiz'] ) && isset( $_POST['tutor_quiz_id'] ) ) {
			check_admin_referer( 'iaq_import_tutor_quiz_nonce' );
			$tqid        = absint( $_POST['tutor_quiz_id'] );
			$target_type = isset( $_POST['target_type'] ) ? sanitize_key( $_POST['target_type'] ) : 'practice';
			$exam_year   = isset( $_POST['exam_year'] ) ? absint( $_POST['exam_year'] ) : 0;
			$res         = IAQ_Courses::import_quiz_from_tutor_lms( $tqid, $target_type, $exam_year );
			if ( ! is_wp_error( $res ) && ! empty( $res['iaq_quiz_id'] ) ) {
				wp_safe_redirect(
					admin_url(
						'admin.php?page=iaq-quizzes&action=manage_questions&id=' . absint( $res['iaq_quiz_id'] ) .
						'&tutor_q_imported=' . absint( $res['questions_imported'] )
					)
				);
				exit;
			}
			wp_safe_redirect( admin_url( 'admin.php?page=iaq-import-tutor-lms&tab=quizzes&err=import_failed' ) );
			exit;
		}

		// 3. Save Semester.
		if ( isset( $_POST['iaq_save_course_semester'] ) ) {
			check_admin_referer( 'iaq_course_curriculum_nonce' );
			$cid = absint( $_POST['course_id'] ?? 0 );
			IAQ_Courses::save_semester( $_POST );
			wp_safe_redirect( admin_url( 'admin.php?page=iaq-course-curriculum&course_id=' . $cid . '&msg=saved' ) );
			exit;
		}

		// 4. Delete Semester.
		if ( isset( $_GET['iaq_course_action'] ) && 'delete_semester' === $_GET['iaq_course_action'] && isset( $_GET['semester_id'] ) ) {
			$sid = absint( $_GET['semester_id'] );
			$cid = absint( $_GET['course_id'] ?? 0 );
			check_admin_referer( 'iaq_delete_semester_' . $sid );
			IAQ_Courses::delete_semester( $sid );
			wp_safe_redirect( admin_url( 'admin.php?page=iaq-course-curriculum&course_id=' . $cid . '&msg=deleted' ) );
			exit;
		}

		// 5. Save Course Subject.
		if ( isset( $_POST['iaq_save_course_subject'] ) ) {
			check_admin_referer( 'iaq_course_curriculum_nonce' );
			$cid = absint( $_POST['course_id'] ?? 0 );
			IAQ_Courses::save_subject( $_POST );
			wp_safe_redirect( admin_url( 'admin.php?page=iaq-course-curriculum&course_id=' . $cid . '&msg=saved' ) );
			exit;
		}

		// 6. Delete Course Subject.
		if ( isset( $_GET['iaq_course_action'] ) && 'delete_subject' === $_GET['iaq_course_action'] && isset( $_GET['subject_id'] ) ) {
			$sub_id = absint( $_GET['subject_id'] );
			$cid    = absint( $_GET['course_id'] ?? 0 );
			check_admin_referer( 'iaq_delete_subject_' . $sub_id );
			IAQ_Courses::delete_subject( $sub_id );
			wp_safe_redirect( admin_url( 'admin.php?page=iaq-course-curriculum&course_id=' . $cid . '&msg=deleted' ) );
			exit;
		}

		// 7. Save Unit.
		if ( isset( $_POST['iaq_save_course_unit'] ) ) {
			check_admin_referer( 'iaq_course_curriculum_nonce' );
			$cid = absint( $_POST['course_id'] ?? 0 );
			IAQ_Courses::save_unit( $_POST );
			wp_safe_redirect( admin_url( 'admin.php?page=iaq-course-curriculum&course_id=' . $cid . '&msg=saved' ) );
			exit;
		}

		// 8. Delete Unit.
		if ( isset( $_GET['iaq_course_action'] ) && 'delete_unit' === $_GET['iaq_course_action'] && isset( $_GET['unit_id'] ) ) {
			$uid = absint( $_GET['unit_id'] );
			$cid = absint( $_GET['course_id'] ?? 0 );
			check_admin_referer( 'iaq_delete_unit_' . $uid );
			IAQ_Courses::delete_unit( $uid );
			wp_safe_redirect( admin_url( 'admin.php?page=iaq-course-curriculum&course_id=' . $cid . '&msg=deleted' ) );
			exit;
		}

		// 9. Quick Add Topic or Save Full Topic Content.
		if ( isset( $_POST['iaq_save_course_topic'] ) ) {
			check_admin_referer( 'iaq_course_curriculum_nonce' );
			$cid = absint( $_POST['course_id'] ?? 0 );
			$res = IAQ_Courses::save_topic( $_POST );
			$tid = ( ! is_wp_error( $res ) && $res > 0 ) ? absint( $res ) : absint( $_POST['id'] ?? 0 );
			$stay_topic = ! empty( $_POST['stay_on_topic'] ) && $tid > 0;
			$url = $stay_topic
				? admin_url( 'admin.php?page=iaq-course-curriculum&course_id=' . $cid . '&action=edit_topic&topic_id=' . $tid . '&msg=topic_saved' )
				: admin_url( 'admin.php?page=iaq-course-curriculum&course_id=' . $cid . '&msg=saved' );
			wp_safe_redirect( $url );
			exit;
		}

		// 9B. Quick Add Quiz / Practice MCQs item inside a Subject directly.
		if ( isset( $_POST['iaq_quick_add_subject_quiz'] ) ) {
			check_admin_referer( 'iaq_course_curriculum_nonce' );
			$cid      = absint( $_POST['course_id'] ?? 0 );
			$subj_id  = absint( $_POST['subject_id'] ?? 0 );
			$sem_id   = absint( $_POST['semester_id'] ?? 0 );
			$unit_id  = absint( $_POST['unit_id'] ?? 0 );
			$q_title  = isset( $_POST['title'] ) ? sanitize_text_field( wp_unslash( $_POST['title'] ) ) : '';
			$role     = sanitize_key( $_POST['item_role'] ?? 'practice' );
			$link_qid = absint( $_POST['quiz_id'] ?? 0 );

			if ( $cid > 0 && $subj_id > 0 && ! empty( $q_title ) ) {
				$t_res = IAQ_Courses::save_topic(
					array(
						'course_id'   => $cid,
						'semester_id' => $sem_id,
						'subject_id'  => $subj_id,
						'unit_id'     => $unit_id,
						'title'       => $q_title,
						'status'      => 'published',
					)
				);
				if ( ! is_wp_error( $t_res ) && $t_res > 0 ) {
					if ( $link_qid > 0 ) {
						IAQ_Courses::link_quiz_to_topic( $cid, $t_res, $link_qid, $role, $q_title );
					} else {
						IAQ_Courses::ensure_topic_quiz( $t_res, $role );
					}
					wp_safe_redirect( admin_url( 'admin.php?page=iaq-course-curriculum&course_id=' . $cid . '&action=edit_topic&topic_id=' . absint( $t_res ) . '&msg=topic_saved' ) );
					exit;
				}
			}
			wp_safe_redirect( admin_url( 'admin.php?page=iaq-course-curriculum&course_id=' . $cid . '&msg=saved' ) );
			exit;
		}

		// 10. Delete Topic.
		if ( isset( $_GET['iaq_course_action'] ) && 'delete_topic' === $_GET['iaq_course_action'] && isset( $_GET['topic_id'] ) ) {
			$tid = absint( $_GET['topic_id'] );
			$cid = absint( $_GET['course_id'] ?? 0 );
			check_admin_referer( 'iaq_delete_topic_' . $tid );
			IAQ_Courses::delete_topic( $tid );
			wp_safe_redirect( admin_url( 'admin.php?page=iaq-course-curriculum&course_id=' . $cid . '&msg=deleted' ) );
			exit;
		}

		// 10B. Duplicate Topic / Lesson.
		if ( isset( $_GET['iaq_course_action'] ) && 'duplicate_topic' === $_GET['iaq_course_action'] && isset( $_GET['topic_id'] ) ) {
			$tid = absint( $_GET['topic_id'] );
			$cid = absint( $_GET['course_id'] ?? 0 );
			check_admin_referer( 'iaq_duplicate_topic_' . $tid );
			$new_tid = IAQ_Courses::duplicate_topic( $tid );
			if ( ! is_wp_error( $new_tid ) && $new_tid > 0 ) {
				wp_safe_redirect( admin_url( 'admin.php?page=iaq-course-curriculum&course_id=' . $cid . '&action=edit_topic&topic_id=' . absint( $new_tid ) . '&msg=topic_saved' ) );
				exit;
			}
			wp_safe_redirect( admin_url( 'admin.php?page=iaq-course-curriculum&course_id=' . $cid ) );
			exit;
		}

		// 10C. Restore Chapter Revision Snapshot.
		if ( isset( $_GET['iaq_course_action'] ) && 'restore_topic_rev' === $_GET['iaq_course_action'] && isset( $_GET['topic_id'], $_GET['rev_id'] ) ) {
			$tid    = absint( $_GET['topic_id'] );
			$cid    = absint( $_GET['course_id'] ?? 0 );
			$rev_id = sanitize_text_field( wp_unslash( $_GET['rev_id'] ) );
			check_admin_referer( 'iaq_restore_rev_' . $tid );
			IAQ_Courses::restore_topic_revision( $tid, $rev_id );
			wp_safe_redirect( admin_url( 'admin.php?page=iaq-course-curriculum&course_id=' . $cid . '&action=edit_topic&topic_id=' . $tid . '&msg=topic_saved' ) );
			exit;
		}

		// 11. Link existing Quiz / Topic Test to Topic.
		if ( isset( $_POST['iaq_link_topic_quiz'] ) ) {
			check_admin_referer( 'iaq_topic_mcq_nonce' );
			$cid  = absint( $_POST['course_id'] ?? 0 );
			$tid  = absint( $_POST['topic_id'] ?? 0 );
			$qid  = absint( $_POST['quiz_id'] ?? 0 );
			$role = sanitize_key( $_POST['item_role'] ?? 'practice' );
			$lbl  = sanitize_text_field( wp_unslash( $_POST['title_override'] ?? '' ) );
			IAQ_Courses::link_quiz_to_topic( $cid, $tid, $qid, $role, $lbl );
			wp_safe_redirect( admin_url( 'admin.php?page=iaq-course-curriculum&course_id=' . $cid . '&action=edit_topic&topic_id=' . $tid . '&msg=quiz_linked' ) );
			exit;
		}

		// 12. Unlink Quiz from Topic.
		if ( isset( $_GET['iaq_course_action'] ) && 'unlink_topic_quiz' === $_GET['iaq_course_action'] && isset( $_GET['topic_id'], $_GET['quiz_id'] ) ) {
			$cid = absint( $_GET['course_id'] ?? 0 );
			$tid = absint( $_GET['topic_id'] );
			$qid = absint( $_GET['quiz_id'] );
			check_admin_referer( 'iaq_unlink_topic_quiz_' . $tid . '_' . $qid );
			IAQ_Courses::unlink_quiz_from_topic( $tid, $qid );
			wp_safe_redirect( admin_url( 'admin.php?page=iaq-course-curriculum&course_id=' . $cid . '&action=edit_topic&topic_id=' . $tid . '&msg=quiz_unlinked' ) );
			exit;
		}

		// 13. Assign existing Question Bank MCQ to Topic.
		if ( isset( $_POST['iaq_assign_topic_qb_question'] ) ) {
			check_admin_referer( 'iaq_topic_mcq_nonce' );
			$cid   = absint( $_POST['course_id'] ?? 0 );
			$tid   = absint( $_POST['topic_id'] ?? 0 );
			$role  = sanitize_key( $_POST['item_role'] ?? 'practice' );
			$q_ids = isset( $_POST['question_ids'] ) && is_array( $_POST['question_ids'] ) ? array_map( 'absint', $_POST['question_ids'] ) : array();
			if ( ! empty( $_POST['question_id'] ) ) {
				$q_ids[] = absint( $_POST['question_id'] );
			}
			foreach ( $q_ids as $qb_id ) {
				if ( $qb_id > 0 ) {
					IAQ_Courses::assign_question_to_topic( $tid, $qb_id, $role );
				}
			}
			wp_safe_redirect( admin_url( 'admin.php?page=iaq-course-curriculum&course_id=' . $cid . '&action=edit_topic&topic_id=' . $tid . '&msg=mcq_assigned' ) );
			exit;
		}

		// 14. Create New MCQ & Assign directly to Topic.
		if ( isset( $_POST['iaq_create_topic_mcq'] ) ) {
			check_admin_referer( 'iaq_topic_mcq_nonce' );
			$cid  = absint( $_POST['course_id'] ?? 0 );
			$tid  = absint( $_POST['topic_id'] ?? 0 );
			$role = sanitize_key( $_POST['item_role'] ?? 'practice' );

			$q_payload = array(
				'subject_id'     => absint( $_POST['qb_subject_id'] ?? 1 ),
				'difficulty'     => sanitize_key( $_POST['difficulty'] ?? 'medium' ),
				'question_text'  => isset( $_POST['question_text'] ) ? wp_kses_post( wp_unslash( $_POST['question_text'] ) ) : '',
				'option_a'       => isset( $_POST['option_a'] ) ? wp_kses_post( wp_unslash( $_POST['option_a'] ) ) : '',
				'option_b'       => isset( $_POST['option_b'] ) ? wp_kses_post( wp_unslash( $_POST['option_b'] ) ) : '',
				'option_c'       => isset( $_POST['option_c'] ) ? wp_kses_post( wp_unslash( $_POST['option_c'] ) ) : '',
				'option_d'       => isset( $_POST['option_d'] ) ? wp_kses_post( wp_unslash( $_POST['option_d'] ) ) : '',
				'correct_option' => isset( $_POST['correct_option'] ) ? strtoupper( sanitize_key( $_POST['correct_option'] ) ) : 'A',
				'marks'          => isset( $_POST['marks'] ) ? floatval( $_POST['marks'] ) : 1.0,
				'negative_marks' => isset( $_POST['negative_marks'] ) ? floatval( $_POST['negative_marks'] ) : 0.25,
				'explanation'    => isset( $_POST['explanation'] ) ? wp_kses_post( wp_unslash( $_POST['explanation'] ) ) : '',
				'status'         => 'published',
			);
			IAQ_Courses::create_and_assign_question_to_topic( $tid, $q_payload, $role );
			wp_safe_redirect( admin_url( 'admin.php?page=iaq-course-curriculum&course_id=' . $cid . '&action=edit_topic&topic_id=' . $tid . '&msg=mcq_created' ) );
			exit;
		}

		// 15. Bulk Import CSV / JSON MCQs into Topic.
		if ( isset( $_POST['iaq_bulk_import_topic_mcqs'] ) ) {
			check_admin_referer( 'iaq_topic_mcq_nonce' );
			$cid  = absint( $_POST['course_id'] ?? 0 );
			$tid  = absint( $_POST['topic_id'] ?? 0 );
			$role = sanitize_key( $_POST['item_role'] ?? 'practice' );
			$cnt  = 0;

			if ( ! empty( $_FILES['import_file']['tmp_name'] ) && is_uploaded_file( $_FILES['import_file']['tmp_name'] ) ) {
				$import_res = IAQ_Courses::bulk_import_questions_to_topic(
					$tid,
					$_FILES['import_file']['tmp_name'],
					sanitize_file_name( $_FILES['import_file']['name'] ),
					$role
				);
				$cnt = ! empty( $import_res['imported'] ) ? (int) $import_res['imported'] : 0;
			}
			wp_safe_redirect( admin_url( 'admin.php?page=iaq-course-curriculum&course_id=' . $cid . '&action=edit_topic&topic_id=' . $tid . '&msg=mcq_imported&imported=' . $cnt ) );
			exit;
		}
	}

	/**
	 * AJAX handler for Tutor LMS-style drag-and-drop reordering across all hierarchy levels.
	 */
	public static function ajax_reorder_level() {
		check_ajax_referer( 'iaq_courses_ajax_nonce', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) && ! current_user_can( 'manage_iaq_quizzes' ) ) {
			wp_send_json_error( array( 'message' => __( 'Unauthorized.', 'indianagri-quiz-engine' ) ), 403 );
		}

		$level = isset( $_POST['level'] ) ? sanitize_key( $_POST['level'] ) : '';
		$ids   = isset( $_POST['ordered_ids'] ) && is_array( $_POST['ordered_ids'] ) ? array_map( 'absint', $_POST['ordered_ids'] ) : array();

		$ok = IAQ_Courses::reorder_level( $level, $ids );
		if ( ! $ok ) {
			wp_send_json_error( array( 'message' => __( 'Invalid reorder payload.', 'indianagri-quiz-engine' ) ) );
		}

		wp_send_json_success( array( 'reordered' => count( $ids ) ) );
	}

	/**
	 * AJAX live search across Question Bank MCQs for the Topic Content Editor.
	 */
	public static function ajax_search_qb_questions() {
		check_ajax_referer( 'iaq_courses_ajax_nonce', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) && ! current_user_can( 'manage_iaq_quizzes' ) ) {
			wp_send_json_error( array( 'message' => __( 'Unauthorized.', 'indianagri-quiz-engine' ) ), 403 );
		}

		$subject_id = isset( $_POST['subject_id'] ) ? absint( $_POST['subject_id'] ) : 0;
		$search     = isset( $_POST['search'] ) ? sanitize_text_field( wp_unslash( $_POST['search'] ) ) : '';
		$questions  = IAQ_Question_Bank::get_questions(
			array(
				'subject_id' => $subject_id,
				'search'     => $search,
				'per_page'   => 60,
				'status'     => 'published',
			)
		);

		$items = array();
		foreach ( $questions as $q ) {
			$items[] = array(
				'id'         => (int) $q->id,
				'label'      => wp_trim_words( wp_strip_all_tags( $q->question_text ), 14 ),
				'difficulty' => ! empty( $q->difficulty ) ? ucfirst( $q->difficulty ) : 'Medium',
			);
		}

		wp_send_json_success( array( 'items' => $items ) );
	}

	public static function render_all_courses_page() {
		$course_tab = 'list';
		include IAQ_PLUGIN_DIR . 'templates/admin/courses.php';
	}

	public static function render_add_course_page() {
		$course_tab = 'add';
		include IAQ_PLUGIN_DIR . 'templates/admin/courses.php';
	}

	public static function render_curriculum_page() {
		$course_tab = 'curriculum';
		include IAQ_PLUGIN_DIR . 'templates/admin/courses.php';
	}

	public static function render_progress_page() {
		$course_tab = 'progress';
		include IAQ_PLUGIN_DIR . 'templates/admin/courses.php';
	}

	/**
	 * Render safe, read-only 1-click Tutor LMS Course Importer screen.
	 * Lets admins pick only real courses one by one (skipping Practice Set courses).
	 */
	public static function render_import_tutor_lms_page() {
		$active_tab    = ( isset( $_GET['tab'] ) && 'quizzes' === $_GET['tab'] ) ? 'quizzes' : 'courses';
		$tutor_courses = ( 'courses' === $active_tab && class_exists( 'IAQ_Courses' ) ) ? IAQ_Courses::get_tutor_lms_courses() : array();
		$tutor_quizzes = ( 'quizzes' === $active_tab && class_exists( 'IAQ_Courses' ) ) ? IAQ_Courses::get_tutor_lms_quizzes() : array();
		?>
		<div class="wrap iaq-admin-wrap" style="max-width:1180px;">
			<div style="background:linear-gradient(135deg,#08783f,#065f31);color:#fff;padding:20px 24px;border-radius:14px;margin:16px 0 18px;display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:12px;">
				<div>
					<h1 style="margin:0 0 6px;color:#fff;font-size:22px;font-weight:800;"><?php esc_html_e( 'Import from Tutor LMS (Read-Only)', 'indianagri-quiz-engine' ); ?></h1>
					<p style="margin:0;color:#d1fae5;font-size:13.5px;"><?php esc_html_e( 'Pick Courses or Quizzes (Practice Sets / Mock Tests / PYQ) one by one. Nothing in Tutor LMS is modified or deleted.', 'indianagri-quiz-engine' ); ?></p>
				</div>
				<a href="<?php echo esc_url( admin_url( 'admin.php?page=iaq-courses' ) ); ?>" class="button" style="background:#fff;color:#065f31;border:0;font-weight:700;padding:6px 14px;height:auto;">&larr; <?php esc_html_e( 'All IAQ Courses', 'indianagri-quiz-engine' ); ?></a>
			</div>

			<!-- Tabs: Courses | Quizzes (Practice Sets / Mock Tests / PYQ) -->
			<div style="display:flex;gap:8px;margin-bottom:16px;flex-wrap:wrap;">
				<a href="<?php echo esc_url( admin_url( 'admin.php?page=iaq-import-tutor-lms' ) ); ?>" class="button <?php echo 'courses' === $active_tab ? 'button-primary' : ''; ?>" style="<?php echo 'courses' === $active_tab ? 'background:#08783f;border-color:#065f31;' : ''; ?>font-weight:700;padding:4px 16px;">&#128218; <?php esc_html_e( 'Courses', 'indianagri-quiz-engine' ); ?></a>
				<a href="<?php echo esc_url( admin_url( 'admin.php?page=iaq-import-tutor-lms&tab=quizzes' ) ); ?>" class="button <?php echo 'quizzes' === $active_tab ? 'button-primary' : ''; ?>" style="<?php echo 'quizzes' === $active_tab ? 'background:#08783f;border-color:#065f31;' : ''; ?>font-weight:700;padding:4px 16px;">&#10067; <?php esc_html_e( 'Quizzes (Practice Sets / Mock Tests / PYQ)', 'indianagri-quiz-engine' ); ?></a>
			</div>

			<?php if ( isset( $_GET['err'] ) ) : ?>
				<div class="notice notice-error"><p><?php esc_html_e( 'Could not import the selected Tutor LMS item. Please try again.', 'indianagri-quiz-engine' ); ?></p></div>
			<?php endif; ?>

			<div style="margin-bottom:14px;">
				<input type="search" id="iaq-tutor-search" placeholder="<?php esc_attr_e( 'Search by title...', 'indianagri-quiz-engine' ); ?>" style="width:100%;max-width:420px;padding:9px 14px;border-radius:10px;border:1px solid #cbd5e1;font-size:13.5px;">
			</div>

			<?php if ( 'quizzes' === $active_tab ) : ?>
				<?php if ( empty( $tutor_quizzes ) ) : ?>
					<div style="background:#fff;border:1px solid #e2e8f0;border-radius:12px;padding:32px;text-align:center;color:#475569;">
						<p style="font-size:14px;margin:0;"><?php esc_html_e( 'No Tutor LMS quizzes were found on this WordPress site (post type: tutor_quiz).', 'indianagri-quiz-engine' ); ?></p>
					</div>
				<?php else : ?>
					<div style="background:#fff;border:1px solid #e2e8f0;border-radius:12px;overflow:hidden;">
						<table class="widefat striped" id="iaq-tutor-table" style="border:0;">
							<thead>
								<tr>
									<th style="padding:12px 16px;font-weight:700;"><?php esc_html_e( 'Tutor LMS Quiz Title', 'indianagri-quiz-engine' ); ?></th>
									<th style="padding:12px 10px;font-weight:700;width:85px;"><?php esc_html_e( 'MCQs', 'indianagri-quiz-engine' ); ?></th>
									<th style="padding:12px 16px;font-weight:700;width:390px;text-align:right;"><?php esc_html_e( 'Import As', 'indianagri-quiz-engine' ); ?></th>
								</tr>
							</thead>
							<tbody>
								<?php foreach ( $tutor_quizzes as $tq ) : ?>
									<tr data-title="<?php echo esc_attr( strtolower( $tq['title'] . ' ' . $tq['parent_label'] ) ); ?>">
										<td style="padding:12px 16px;">
											<div style="font-weight:600;color:#0f172a;"><?php echo esc_html( $tq['title'] ); ?></div>
											<?php if ( ! empty( $tq['parent_label'] ) ) : ?>
												<div style="font-size:11.5px;color:#64748b;margin-top:2px;"><?php echo esc_html( $tq['parent_label'] ); ?></div>
											<?php endif; ?>
										</td>
										<td style="padding:12px 10px;font-weight:600;"><?php echo esc_html( (int) $tq['questions_count'] ); ?></td>
										<td style="padding:12px 16px;text-align:right;">
											<?php if ( ! empty( $tq['imported_iaq_id'] ) ) : ?>
												<a href="<?php echo esc_url( admin_url( 'admin.php?page=iaq-quizzes&action=manage_questions&id=' . absint( $tq['imported_iaq_id'] ) ) ); ?>" class="button" style="border-color:#08783f;color:#08783f;font-weight:600;">
													&#10003; <?php esc_html_e( 'Imported — Open', 'indianagri-quiz-engine' ); ?> &rarr;
												</a>
											<?php else : ?>
												<form method="post" action="" style="display:inline-flex;gap:6px;align-items:center;flex-wrap:wrap;justify-content:flex-end;margin:0;">
													<?php wp_nonce_field( 'iaq_import_tutor_quiz_nonce' ); ?>
													<input type="hidden" name="tutor_quiz_id" value="<?php echo esc_attr( $tq['tutor_quiz_id'] ); ?>">
													<select name="target_type" style="font-size:12px;height:30px;">
														<option value="practice"><?php esc_html_e( 'Practice Set', 'indianagri-quiz-engine' ); ?></option>
														<option value="mock"><?php esc_html_e( 'Mock Test', 'indianagri-quiz-engine' ); ?></option>
														<option value="previous_year"><?php esc_html_e( 'PYQ Paper', 'indianagri-quiz-engine' ); ?></option>
													</select>
													<input type="number" name="exam_year" placeholder="Year" min="1995" max="2035" style="width:68px;font-size:12px;height:30px;" title="<?php esc_attr_e( 'Optional exam year (for PYQ)', 'indianagri-quiz-engine' ); ?>">
													<button type="submit" name="iaq_import_tutor_quiz" class="button button-primary" style="background:#08783f;border-color:#065f31;font-weight:700;height:30px;">
														&#8681; <?php esc_html_e( 'Import Quiz', 'indianagri-quiz-engine' ); ?>
													</button>
												</form>
											<?php endif; ?>
										</td>
									</tr>
								<?php endforeach; ?>
							</tbody>
						</table>
					</div>
				<?php endif; ?>
			<?php elseif ( empty( $tutor_courses ) ) : ?>
				<div style="background:#fff;border:1px solid #e2e8f0;border-radius:12px;padding:32px;text-align:center;color:#475569;">
					<p style="font-size:14px;margin:0;"><?php esc_html_e( 'No Tutor LMS courses were found on this WordPress site (post type: courses).', 'indianagri-quiz-engine' ); ?></p>
				</div>
			<?php else : ?>
				<div style="background:#fff;border:1px solid #e2e8f0;border-radius:12px;overflow:hidden;">
					<table class="widefat striped" id="iaq-tutor-table" style="border:0;">
						<thead>
							<tr>
								<th style="padding:12px 16px;font-weight:700;"><?php esc_html_e( 'Tutor LMS Course Title', 'indianagri-quiz-engine' ); ?></th>
								<th style="padding:12px 12px;font-weight:700;width:110px;"><?php esc_html_e( 'Status', 'indianagri-quiz-engine' ); ?></th>
								<th style="padding:12px 12px;font-weight:700;width:110px;"><?php esc_html_e( 'Topics', 'indianagri-quiz-engine' ); ?></th>
								<th style="padding:12px 12px;font-weight:700;width:110px;"><?php esc_html_e( 'Lessons', 'indianagri-quiz-engine' ); ?></th>
								<th style="padding:12px 16px;font-weight:700;width:230px;text-align:right;"><?php esc_html_e( 'Action', 'indianagri-quiz-engine' ); ?></th>
							</tr>
						</thead>
						<tbody>
							<?php foreach ( $tutor_courses as $tc ) : ?>
								<tr data-title="<?php echo esc_attr( strtolower( $tc['title'] ) ); ?>">
									<td style="padding:12px 16px;font-weight:600;color:#0f172a;"><?php echo esc_html( $tc['title'] ); ?></td>
									<td style="padding:12px 12px;">
										<span style="display:inline-block;padding:2px 9px;border-radius:999px;font-size:11.5px;font-weight:700;background:<?php echo 'publish' === $tc['status'] ? '#dcfce7' : '#f1f5f9'; ?>;color:<?php echo 'publish' === $tc['status'] ? '#065f31' : '#475569'; ?>;">
											<?php echo esc_html( ucfirst( $tc['status'] ) ); ?>
										</span>
									</td>
									<td style="padding:12px 12px;"><?php echo esc_html( (int) $tc['topics_count'] ); ?></td>
									<td style="padding:12px 12px;"><?php echo esc_html( (int) $tc['lessons_count'] ); ?></td>
									<td style="padding:12px 16px;text-align:right;">
										<?php if ( ! empty( $tc['imported_iaq_id'] ) ) : ?>
											<a href="<?php echo esc_url( admin_url( 'admin.php?page=iaq-course-curriculum&course_id=' . absint( $tc['imported_iaq_id'] ) ) ); ?>" class="button" style="border-color:#08783f;color:#08783f;font-weight:600;">
												&#10003; <?php esc_html_e( 'Imported — Open', 'indianagri-quiz-engine' ); ?> &rarr;
											</a>
										<?php else : ?>
											<form method="post" action="" style="display:inline;margin:0;">
												<?php wp_nonce_field( 'iaq_import_tutor_nonce' ); ?>
												<input type="hidden" name="tutor_course_id" value="<?php echo esc_attr( $tc['tutor_id'] ); ?>">
												<button type="submit" name="iaq_import_tutor_course" class="button button-primary" style="background:#08783f;border-color:#065f31;font-weight:700;">
													&#8681; <?php esc_html_e( 'Import to IAQ', 'indianagri-quiz-engine' ); ?>
												</button>
											</form>
										<?php endif; ?>
									</td>
								</tr>
							<?php endforeach; ?>
						</tbody>
					</table>
				</div>
			<?php endif; ?>
			<script>
			(function(){
				var inp = document.getElementById('iaq-tutor-search');
				if (!inp) return;
				inp.addEventListener('input', function(){
					var q = (inp.value || '').toLowerCase().trim();
					document.querySelectorAll('#iaq-tutor-table tbody tr').forEach(function(tr){
						var t = tr.getAttribute('data-title') || '';
						tr.style.display = (!q || t.indexOf(q) !== -1) ? '' : 'none';
					});
				});
			})();
			</script>
		</div>
		<?php
	}
}
