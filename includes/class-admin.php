<?php
/**
 * Admin controller: Menus, views, asset registration, forms, and AJAX actions.
 *
 * @package IndianAgri_Quiz_Engine
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class IAQ_Admin
 */
class IAQ_Admin {

	/**
	 * Notices to display.
	 *
	 * @var array
	 */
	private $notices = array();

	/**
	 * Initialize admin hooks.
	 */
	public function init() {
		add_filter( 'user_has_cap', array( $this, 'filter_admin_capabilities' ), 10, 4 );
		add_action( 'admin_menu', array( $this, 'register_admin_menus' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_assets' ) );
		add_action( 'admin_init', array( $this, 'handle_form_submissions' ) );
		add_action( 'admin_notices', array( $this, 'render_notices' ) );

		// AJAX endpoints.
		add_action( 'wp_ajax_iaq_get_topics_by_subject', array( $this, 'ajax_get_topics_by_subject' ) );
		add_action( 'wp_ajax_iaq_get_subject_practice_sets', array( $this, 'ajax_get_subject_practice_sets' ) );

		if ( class_exists( 'IAQ_Courses_Admin' ) ) {
			IAQ_Courses_Admin::init();
		}
	}

	/**
	 * Automatically grant IAQ and administrative capabilities to administrators and super admins.
	 * Prevents "Sorry, you are not allowed to access this page." on fresh installs, upgrades, or custom role setups.
	 *
	 * @param array   $allcaps All capabilities of the user.
	 * @param array   $caps    Required primitive capabilities.
	 * @param array   $args    Arguments passed to current_user_can.
	 * @param WP_User $user    User object.
	 * @return array
	 */
	public function filter_admin_capabilities( $allcaps, $caps, $args, $user ) {
		if ( ! empty( $user->roles ) && ( in_array( 'administrator', (array) $user->roles, true ) || ( function_exists( 'is_super_admin' ) && is_super_admin( $user->ID ) ) ) ) {
			$allcaps['manage_iaq_quizzes'] = true;
			$allcaps['manage_options']     = true;
		}
		if ( ! empty( $allcaps['manage_options'] ) ) {
			$allcaps['manage_iaq_quizzes'] = true;
		}
		return $allcaps;
	}

	/**
	 * Determine the lowest sufficient capability required to access IAQ admin menus.
	 *
	 * @return string
	 */
	public function get_menu_capability() {
		if ( current_user_can( 'manage_iaq_quizzes' ) ) {
			return 'manage_iaq_quizzes';
		}
		if ( current_user_can( 'manage_options' ) ) {
			return 'manage_options';
		}
		if ( current_user_can( 'administrator' ) ) {
			return 'administrator';
		}
		return 'manage_options';
	}

	/**
	 * Register WordPress admin menus and submenus.
	 */
	public function register_admin_menus() {
		$capability = $this->get_menu_capability();

		// Top-level menu: Dashboard & Analytics.
		add_menu_page(
			__( 'IndianAgri Quiz Engine', 'indianagri-quiz-engine' ),
			__( 'Agri Quiz Engine', 'indianagri-quiz-engine' ),
			$capability,
			'iaq-dashboard',
			array( $this, 'render_dashboard_page' ),
			'dashicons-welcome-learn-more',
			56
		);

		// 1. Dashboard.
		add_submenu_page(
			'iaq-dashboard',
			__( 'Dashboard & Analytics', 'indianagri-quiz-engine' ),
			__( 'Dashboard', 'indianagri-quiz-engine' ),
			$capability,
			'iaq-dashboard',
			array( $this, 'render_dashboard_page' )
		);

		// 2. Examinations.
		add_submenu_page(
			'iaq-dashboard',
			__( 'Examinations & Categories', 'indianagri-quiz-engine' ),
			__( 'Examinations', 'indianagri-quiz-engine' ),
			$capability,
			'iaq-examinations',
			array( $this, 'render_examinations_page' )
		);

		// 3. Practice Books.
		add_submenu_page(
			'iaq-dashboard',
			__( 'Practice Books', 'indianagri-quiz-engine' ),
			__( 'Practice Books', 'indianagri-quiz-engine' ),
			$capability,
			'iaq-books',
			array( $this, 'render_books_page' )
		);

		// 3. Subjects & Topics.
		add_submenu_page(
			'iaq-dashboard',
			__( 'Subjects & Topics', 'indianagri-quiz-engine' ),
			__( 'Subjects & Topics', 'indianagri-quiz-engine' ),
			$capability,
			'iaq-subjects-topics',
			array( $this, 'render_subjects_topics_page' )
		);

		// 4. Question Bank.
		add_submenu_page(
			'iaq-dashboard',
			__( 'Question Bank', 'indianagri-quiz-engine' ),
			__( 'Question Bank', 'indianagri-quiz-engine' ),
			$capability,
			'iaq-question-bank',
			array( $this, 'render_question_bank_page' )
		);

		// 5. Add New Question.
		add_submenu_page(
			'iaq-dashboard',
			__( 'Add New Question', 'indianagri-quiz-engine' ),
			__( 'Add Question', 'indianagri-quiz-engine' ),
			$capability,
			'iaq-add-question',
			array( $this, 'render_add_question_page' )
		);

		// 6. Quizzes & Mock Tests.
		add_submenu_page(
			'iaq-dashboard',
			__( 'Quizzes & Mock Tests', 'indianagri-quiz-engine' ),
			__( 'Quizzes & Mocks', 'indianagri-quiz-engine' ),
			$capability,
			'iaq-quizzes',
			array( $this, 'render_quizzes_page' )
		);

		// 7. Add New Quiz.
		add_submenu_page(
			'iaq-dashboard',
			__( 'Add New Quiz', 'indianagri-quiz-engine' ),
			__( 'Add New Quiz', 'indianagri-quiz-engine' ),
			$capability,
			'iaq-add-quiz',
			array( $this, 'render_add_quiz_page' )
		);

		// 7b. Mock Test Hierarchy.
		add_submenu_page(
			'iaq-dashboard',
			__( 'Mock Test Hierarchy', 'indianagri-quiz-engine' ),
			__( 'Mock Test Hierarchy', 'indianagri-quiz-engine' ),
			$capability,
			'iaq-mock-tests',
			array( $this, 'render_mock_tests_page' )
		);

		// 7c. Previous Year Question Papers (PYQ).
		add_submenu_page(
			'iaq-dashboard',
			__( 'Previous Year Question Papers (PYQ)', 'indianagri-quiz-engine' ),
			__( 'PYQ Papers', 'indianagri-quiz-engine' ),
			$capability,
			'iaq-pyq',
			array( $this, 'render_pyq_page' )
		);

		// 8. Subscription Plans.
		add_submenu_page(
			'iaq-dashboard',
			__( 'Subscription Plans', 'indianagri-quiz-engine' ),
			__( 'Subscription Plans', 'indianagri-quiz-engine' ),
			$capability,
			'iaq-subscription-plans',
			array( $this, 'render_subscription_plans_page' )
		);

		// 9. Student Subscriptions.
		add_submenu_page(
			'iaq-dashboard',
			__( 'Student Subscriptions Audit', 'indianagri-quiz-engine' ),
			__( 'Student Subscriptions', 'indianagri-quiz-engine' ),
			$capability,
			'iaq-user-subscriptions',
			array( $this, 'render_user_subscriptions_page' )
		);

		// 10. Evaluation & Attempts.
		add_submenu_page(
			'iaq-dashboard',
			__( 'Quiz Attempts & Results', 'indianagri-quiz-engine' ),
			__( 'Evaluation & Results', 'indianagri-quiz-engine' ),
			$capability,
			'iaq-attempts',
			array( $this, 'render_attempts_page' )
		);

		// 11. Import & Export.
		add_submenu_page(
			'iaq-dashboard',
			__( 'Import / Export', 'indianagri-quiz-engine' ),
			__( 'Import / Export', 'indianagri-quiz-engine' ),
			$capability,
			'iaq-import-export',
			array( $this, 'render_import_export_page' )
		);

		// 12. Settings.
		add_submenu_page(
			'iaq-dashboard',
			__( 'Settings', 'indianagri-quiz-engine' ),
			__( 'Settings', 'indianagri-quiz-engine' ),
			$capability,
			'iaq-settings',
			array( $this, 'render_settings_page' )
		);

		// 13. Student Doubts & Error Reports Inbox.
		$open_reports = 0;
		$all_reports  = get_option( 'iaq_chapter_reports', array() );
		if ( is_array( $all_reports ) ) {
			foreach ( $all_reports as $r ) {
				if ( is_array( $r ) && 'resolved' !== ( $r['status'] ?? 'open' ) ) {
					$open_reports++;
				}
			}
		}
		$doubts_label = __( 'Doubts & Reports', 'indianagri-quiz-engine' );
		if ( $open_reports > 0 ) {
			$doubts_label .= ' <span class="awaiting-mod count-' . (int) $open_reports . '"><span class="pending-count">' . (int) $open_reports . '</span></span>';
		}
		add_submenu_page(
			'iaq-dashboard',
			__( 'Doubts & Reports', 'indianagri-quiz-engine' ),
			$doubts_label,
			$capability,
			'iaq-doubts-reports',
			array( $this, 'render_doubts_reports_page' )
		);

		if ( class_exists( 'IAQ_Courses_Admin' ) ) {
			IAQ_Courses_Admin::register_menus( $capability );
		}
	}

	/**
	 * Enqueue admin scripts and stylesheets.
	 *
	 * @param string $hook_suffix Current admin page hook.
	 */
	public function enqueue_assets( $hook_suffix ) {
		// Only enqueue on our plugin pages.
		if ( strpos( $hook_suffix, 'iaq-' ) === false ) {
			return;
		}

		$use_min   = ! ( defined( 'SCRIPT_DEBUG' ) && SCRIPT_DEBUG );
		$admin_css = ( $use_min && file_exists( IAQ_PLUGIN_DIR . 'assets/css/admin.min.css' ) )
			? 'assets/css/admin.min.css'
			: 'assets/css/admin.css';
		$admin_js  = ( $use_min && file_exists( IAQ_PLUGIN_DIR . 'assets/js/admin.min.js' ) )
			? 'assets/js/admin.min.js'
			: 'assets/js/admin.js';

		if ( class_exists( 'IAQ_Courses_Admin' ) ) {
			IAQ_Courses_Admin::enqueue_assets( $hook_suffix );
		}

		// Enable WordPress Media Library picker on Books management screen.
		if ( false !== strpos( $hook_suffix, 'iaq-books' ) && function_exists( 'wp_enqueue_media' ) ) {
			wp_enqueue_media();
		}

		wp_enqueue_style(
			'iaq-admin-styles',
			IAQ_PLUGIN_URL . $admin_css,
			array(),
			IAQ_VERSION
		);

		wp_enqueue_script(
			'iaq-admin-scripts',
			IAQ_PLUGIN_URL . $admin_js,
			array( 'jquery' ),
			IAQ_VERSION,
			true
		);

		wp_localize_script(
			'iaq-admin-scripts',
			'iaqAdminData',
			array(
				'ajaxUrl'   => admin_url( 'admin-ajax.php' ),
				'nonce'     => wp_create_nonce( 'iaq_admin_ajax_nonce' ),
				'i18n'      => array(
					'confirmDelete' => __( 'Are you sure you want to delete this item? This action cannot be undone.', 'indianagri-quiz-engine' ),
					'selectTopic'   => __( 'Select Topic', 'indianagri-quiz-engine' ),
					'allTopics'     => __( 'All Topics', 'indianagri-quiz-engine' ),
					'loading'       => __( 'Loading...', 'indianagri-quiz-engine' ),
				),
			)
		);
	}

	/**
	 * Handle admin form submissions (CRUD, CSV Import, CSV Export).
	 */
	public function handle_form_submissions() {
		if ( ! is_admin() || ( ! current_user_can( 'manage_options' ) && ! current_user_can( 'manage_iaq_quizzes' ) && ! current_user_can( 'administrator' ) ) ) {
			return;
		}

		// Ensure mobile REST API catalog transients stay fresh after any IAQ admin mutation.
		if ( ( ! empty( $_POST ) || isset( $_GET['action'] ) ) && isset( $_REQUEST['page'] ) && 0 === strpos( sanitize_key( $_REQUEST['page'] ), 'iaq-' ) ) {
			if ( class_exists( 'IAQ_Rest_Api' ) && method_exists( 'IAQ_Rest_Api', 'flush_catalog_transients' ) ) {
				IAQ_Rest_Api::flush_catalog_transients();
			}
		}

		// 1. Download Sample CSV.
		if ( isset( $_GET['iaq_action'] ) && 'download_sample_csv' === $_GET['iaq_action'] ) {
			check_admin_referer( 'iaq_download_sample_csv' );
			IAQ_Import_Export::generate_sample_csv();
		}

		// 1b. Download Sample JSON.
		if ( isset( $_GET['iaq_action'] ) && 'download_sample_json' === $_GET['iaq_action'] ) {
			check_admin_referer( 'iaq_download_sample_json' );
			IAQ_Import_Export::generate_sample_json();
		}

		// 2. Export CSV.
		if ( isset( $_GET['iaq_action'] ) && 'export_csv' === $_GET['iaq_action'] ) {
			check_admin_referer( 'iaq_export_csv' );
			$filter_args = array(
				'search'        => isset( $_GET['s'] ) ? sanitize_text_field( wp_unslash( $_GET['s'] ) ) : '',
				'subject_id'    => isset( $_GET['subject_id'] ) ? absint( $_GET['subject_id'] ) : 0,
				'topic_id'      => isset( $_GET['topic_id'] ) ? absint( $_GET['topic_id'] ) : 0,
				'exam_category' => isset( $_GET['exam_category'] ) ? sanitize_text_field( wp_unslash( $_GET['exam_category'] ) ) : '',
				'difficulty'    => isset( $_GET['difficulty'] ) ? sanitize_key( $_GET['difficulty'] ) : '',
				'status'        => isset( $_GET['status'] ) ? sanitize_key( $_GET['status'] ) : '',
			);
			IAQ_Import_Export::export_to_csv( $filter_args );
		}

		// 3. Save Question.
		if ( isset( $_POST['iaq_save_question'] ) ) {
			check_admin_referer( 'iaq_save_question_nonce' );

			$result = IAQ_Question_Bank::save_question( $_POST );
			if ( is_wp_error( $result ) ) {
				$this->add_notice( 'error', $result->get_error_message() );
			} else {
				$message = ! empty( $_POST['id'] ) ? 'question_updated' : 'question_created';
				wp_safe_redirect( add_query_arg( array( 'page' => 'iaq-question-bank', 'message' => $message ), admin_url( 'admin.php' ) ) );
				exit;
			}
		}

		// 4. Delete Single Question.
		if ( isset( $_GET['action'] ) && 'delete' === $_GET['action'] && isset( $_GET['id'] ) && isset( $_GET['page'] ) && 'iaq-question-bank' === $_GET['page'] ) {
			check_admin_referer( 'iaq_delete_question_' . absint( $_GET['id'] ) );
			IAQ_Question_Bank::delete_question( absint( $_GET['id'] ) );
			wp_safe_redirect( add_query_arg( array( 'page' => 'iaq-question-bank', 'message' => 'question_deleted' ), admin_url( 'admin.php' ) ) );
			exit;
		}

		// 5. Bulk Actions on Questions.
		if ( isset( $_POST['iaq_bulk_action_submit'] ) && ! empty( $_POST['bulk_action'] ) && ! empty( $_POST['question_ids'] ) ) {
			check_admin_referer( 'iaq_bulk_questions_nonce' );
			$action = sanitize_key( $_POST['bulk_action'] );
			$ids    = array_map( 'absint', (array) $_POST['question_ids'] );

			if ( 'delete' === $action ) {
				$count = IAQ_Question_Bank::bulk_delete_questions( $ids );
				wp_safe_redirect( add_query_arg( array( 'page' => 'iaq-question-bank', 'message' => 'bulk_deleted', 'count' => $count ), admin_url( 'admin.php' ) ) );
				exit;
			} elseif ( in_array( $action, array( 'published', 'draft', 'archived' ), true ) ) {
				$count = IAQ_Question_Bank::bulk_update_status( $ids, $action );
				wp_safe_redirect( add_query_arg( array( 'page' => 'iaq-question-bank', 'message' => 'bulk_status_updated', 'count' => $count ), admin_url( 'admin.php' ) ) );
				exit;
			}
		}

		// 6. Save Subject.
		if ( isset( $_POST['iaq_save_subject'] ) ) {
			check_admin_referer( 'iaq_save_subject_nonce' );
			$result = IAQ_Question_Bank::save_subject( $_POST );
			if ( is_wp_error( $result ) ) {
				$this->add_notice( 'error', $result->get_error_message() );
			} else {
				wp_safe_redirect( add_query_arg( array( 'page' => 'iaq-subjects-topics', 'message' => 'subject_saved' ), admin_url( 'admin.php' ) ) );
				exit;
			}
		}

		// 7. Delete Subject.
		if ( isset( $_GET['iaq_action'] ) && 'delete_subject' === $_GET['iaq_action'] && isset( $_GET['id'] ) ) {
			check_admin_referer( 'iaq_delete_subject_' . absint( $_GET['id'] ) );
			IAQ_Question_Bank::delete_subject( absint( $_GET['id'] ) );
			wp_safe_redirect( add_query_arg( array( 'page' => 'iaq-subjects-topics', 'message' => 'subject_deleted' ), admin_url( 'admin.php' ) ) );
			exit;
		}

		// 8. Save Topic.
		if ( isset( $_POST['iaq_save_topic'] ) ) {
			check_admin_referer( 'iaq_save_topic_nonce' );
			$result = IAQ_Question_Bank::save_topic( $_POST );
			if ( is_wp_error( $result ) ) {
				$this->add_notice( 'error', $result->get_error_message() );
			} else {
				wp_safe_redirect( add_query_arg( array( 'page' => 'iaq-subjects-topics', 'message' => 'topic_saved' ), admin_url( 'admin.php' ) ) );
				exit;
			}
		}

		// 9. Delete Topic.
		if ( isset( $_GET['iaq_action'] ) && 'delete_topic' === $_GET['iaq_action'] && isset( $_GET['id'] ) ) {
			check_admin_referer( 'iaq_delete_topic_' . absint( $_GET['id'] ) );
			IAQ_Question_Bank::delete_topic( absint( $_GET['id'] ) );
			wp_safe_redirect( add_query_arg( array( 'page' => 'iaq-subjects-topics', 'message' => 'topic_deleted' ), admin_url( 'admin.php' ) ) );
			exit;
		}

		// 10. Handle File Upload & Import (CSV or JSON).
		if ( isset( $_POST['iaq_upload_csv'] ) ) {
			check_admin_referer( 'iaq_upload_csv_nonce' );

			if ( empty( $_FILES['csv_file']['tmp_name'] ) || ! is_uploaded_file( $_FILES['csv_file']['tmp_name'] ) ) {
				$this->add_notice( 'error', __( 'Please choose a valid JSON or CSV file to upload.', 'indianagri-quiz-engine' ) );
				return;
			}

			$file_name = sanitize_file_name( $_FILES['csv_file']['name'] );
			$ext       = strtolower( pathinfo( $file_name, PATHINFO_EXTENSION ) );

			if ( ! in_array( $ext, array( 'csv', 'json' ), true ) ) {
				$this->add_notice( 'error', __( 'Invalid file extension. Only .json and .csv files are supported.', 'indianagri-quiz-engine' ) );
				return;
			}

			$max_upload_bytes = 10 * 1024 * 1024; // 10 MB limit.
			$file_size        = isset( $_FILES['csv_file']['size'] ) ? (int) $_FILES['csv_file']['size'] : 0;
			if ( $file_size <= 0 || $file_size > $max_upload_bytes ) {
				$this->add_notice( 'error', __( 'Invalid file size. Please upload a CSV or JSON file smaller than 10 MB.', 'indianagri-quiz-engine' ) );
				return;
			}

			$head_bytes = @file_get_contents( $_FILES['csv_file']['tmp_name'], false, null, 0, 512 );
			if ( is_string( $head_bytes ) && ( false !== stripos( $head_bytes, '<?php' ) || false !== strpos( $head_bytes, "\x00" ) ) ) {
				$this->add_notice( 'error', __( 'Uploaded file failed content validation.', 'indianagri-quiz-engine' ) );
				return;
			}

			$target_quiz_id     = ! empty( $_POST['assign_quiz_id'] ) ? absint( $_POST['assign_quiz_id'] ) : 0;
			$duplicate_handling = ! empty( $_POST['duplicate_handling'] ) && in_array( $_POST['duplicate_handling'], array( 'skip', 'update', 'allow' ), true ) ? sanitize_key( $_POST['duplicate_handling'] ) : 'skip';
			$import_res         = IAQ_Import_Export::import_from_file( $_FILES['csv_file']['tmp_name'], $target_quiz_id, null, $file_name, $duplicate_handling );
			if ( ! $import_res['success'] ) {
				$this->add_notice( 'error', $import_res['message'] );
			} else {
				if ( $target_quiz_id > 0 ) {
					$msg = sprintf(
						/* translators: 1: imported count, 2: skipped count, 3: quiz id */
						__( 'Import complete: %1$d questions imported and assigned directly to Quiz/Set #%3$d. %2$d rows skipped.', 'indianagri-quiz-engine' ),
						$import_res['imported'],
						$import_res['skipped'],
						$target_quiz_id
					);
				} else {
					$msg = sprintf(
						/* translators: 1: imported count, 2: skipped count */
						__( 'Import complete: %1$d questions imported successfully. %2$d rows skipped.', 'indianagri-quiz-engine' ),
						$import_res['imported'],
						$import_res['skipped']
					);
				}

				if ( ! empty( $import_res['errors'] ) ) {
					$msg .= '<br><ul style="margin-top:6px;list-style:disc;padding-left:20px;">';
					foreach ( $import_res['errors'] as $err ) {
						$msg .= '<li>' . esc_html( $err ) . '</li>';
					}
					$msg .= '</ul>';
				}

				$this->add_notice( 'success', $msg );
			}
		}

		// 11. Save Plugin Settings.
		if ( isset( $_POST['iaq_save_settings'] ) ) {
			check_admin_referer( 'iaq_save_settings_nonce' );

			$brand_color = sanitize_hex_color( $_POST['brand_color'] );
			if ( empty( $brand_color ) ) {
				$brand_color = '#117E3A';
			}

			$settings = array(
				'brand_color'                    => $brand_color,
				'default_duration'               => absint( $_POST['default_duration'] ),
				'default_marks'                  => max( 0.01, floatval( $_POST['default_marks'] ) ),
				'default_negative_marks'         => max( 0.00, floatval( $_POST['default_negative_marks'] ) ),
				'default_pass_percentage'        => isset( $_POST['default_pass_percentage'] ) ? floatval( $_POST['default_pass_percentage'] ) : 40.00,
				'default_max_attempts'           => isset( $_POST['default_max_attempts'] ) ? absint( $_POST['default_max_attempts'] ) : 0,
				'default_shuffle_questions'      => isset( $_POST['default_shuffle_questions'] ) ? ( ! empty( $_POST['default_shuffle_questions'] ) ? 1 : 0 ) : 1,
				'default_shuffle_options'        => isset( $_POST['default_shuffle_options'] ) ? ( ! empty( $_POST['default_shuffle_options'] ) ? 1 : 0 ) : 1,
				'default_access_type'            => ! empty( $_POST['default_access_type'] ) && in_array( $_POST['default_access_type'], array( 'free', 'paid' ), true ) ? $_POST['default_access_type'] : 'paid',
				'default_show_answers_mode'      => ! empty( $_POST['default_show_answers_mode'] ) && in_array( $_POST['default_show_answers_mode'], array( 'after_submission', 'immediate', 'never' ), true ) ? $_POST['default_show_answers_mode'] : 'after_submission',
				'default_instructions'           => ! empty( $_POST['default_instructions'] ) ? wp_kses_post( wp_unslash( $_POST['default_instructions'] ) ) : '',
				'delete_data_on_uninstall'       => ! empty( $_POST['delete_data_on_uninstall'] ) ? 1 : 0,
				'enable_hindi_support'           => ! empty( $_POST['enable_hindi_support'] ) ? 1 : 0,
				// Student Learning Features Toggles
				'enable_bookmarks'               => isset( $_POST['enable_bookmarks'] ) ? 1 : 0,
				'enable_wrong_notebook'          => isset( $_POST['enable_wrong_notebook'] ) ? 1 : 0,
				'enable_custom_practice'         => isset( $_POST['enable_custom_practice'] ) ? 1 : 0,
				'enable_leaderboard'             => isset( $_POST['enable_leaderboard'] ) ? 1 : 0,
				'enable_study_streaks'           => isset( $_POST['enable_study_streaks'] ) ? 1 : 0,
				// Leaderboard Configuration
				'leaderboard_name_type'          => ! empty( $_POST['leaderboard_name_type'] ) && in_array( $_POST['leaderboard_name_type'], array( 'pseudonym', 'display_name', 'first_name' ), true ) ? $_POST['leaderboard_name_type'] : 'pseudonym',
				'leaderboard_limit'              => isset( $_POST['leaderboard_limit'] ) ? max( 5, min( 50, absint( $_POST['leaderboard_limit'] ) ) ) : 10,
				// Custom Practice Limits
				'custom_practice_max_questions'  => isset( $_POST['custom_practice_max_questions'] ) ? max( 5, min( 100, absint( $_POST['custom_practice_max_questions'] ) ) ) : 50,
				// Bulk CSV Import Limit (Defaults to 200)
				'bulk_import_max_limit'          => isset( $_POST['bulk_import_max_limit'] ) ? max( 10, min( 1000, absint( $_POST['bulk_import_max_limit'] ) ) ) : 200,
				// Recommendations & Streaks Rules
				'recommendations_focus_weak_areas'=> isset( $_POST['recommendations_focus_weak_areas'] ) ? 1 : 0,
				'streak_qualifying_activity'     => ! empty( $_POST['streak_qualifying_activity'] ) ? sanitize_key( $_POST['streak_qualifying_activity'] ) : 'quiz_completed',
				// Mobile Application Update & Version Settings
				'app_latest_version'             => ! empty( $_POST['app_latest_version'] ) ? sanitize_text_field( wp_unslash( $_POST['app_latest_version'] ) ) : '1.1.0',
			'whatsapp_support_number'        => isset( $_POST['whatsapp_support_number'] ) ? preg_replace( '/[^0-9]/', '', wp_unslash( $_POST['whatsapp_support_number'] ) ) : '',
				'app_min_version'                => ! empty( $_POST['app_min_version'] ) ? sanitize_text_field( wp_unslash( $_POST['app_min_version'] ) ) : '1.0.0',
				'app_force_update'               => ! empty( $_POST['app_force_update'] ) ? 1 : 0,
				'app_update_title'               => ! empty( $_POST['app_update_title'] ) ? sanitize_text_field( wp_unslash( $_POST['app_update_title'] ) ) : __( 'Exciting New Update Available!', 'indianagri-quiz-engine' ),
				'app_update_message'             => ! empty( $_POST['app_update_message'] ) ? sanitize_textarea_field( wp_unslash( $_POST['app_update_message'] ) ) : '',
				'app_release_notes'              => ! empty( $_POST['app_release_notes'] ) ? sanitize_textarea_field( wp_unslash( $_POST['app_release_notes'] ) ) : '',
				'app_update_url'                 => ! empty( $_POST['app_update_url'] ) ? esc_url_raw( wp_unslash( $_POST['app_update_url'] ) ) : 'https://github.com/veerta777/IndianAgri-Quiz-Engine-/releases/latest/download/IndianAgriExam.apk',
				'app_update_date'                => ! empty( $_POST['app_update_date'] ) ? sanitize_text_field( wp_unslash( $_POST['app_update_date'] ) ) : current_time( 'Y-m-d' ),
				// Mobile Google OAuth Settings (preserve existing secret if masked input left blank)
				'google_client_id'               => isset( $_POST['google_client_id'] ) ? sanitize_text_field( wp_unslash( $_POST['google_client_id'] ) ) : '',
				'google_client_secret'           => ( isset( $_POST['google_client_secret'] ) && '' !== trim( (string) $_POST['google_client_secret'] ) )
					? sanitize_text_field( wp_unslash( $_POST['google_client_secret'] ) )
					: (string) get_option( 'iaq_google_client_secret', '' ),
				'google_auto_register'           => isset( $_POST['google_auto_register'] ) ? 1 : 0,
				// Mobile Razorpay Payment Gateway Settings (preserve existing secret if masked input left blank)
				'razorpay_key_id'                => isset( $_POST['razorpay_key_id'] ) ? sanitize_text_field( wp_unslash( $_POST['razorpay_key_id'] ) ) : '',
				'razorpay_key_secret'            => ( isset( $_POST['razorpay_key_secret'] ) && '' !== trim( (string) $_POST['razorpay_key_secret'] ) )
					? sanitize_text_field( wp_unslash( $_POST['razorpay_key_secret'] ) )
					: (string) get_option( 'iaq_razorpay_key_secret', '' ),
			);

			update_option( 'iaq_settings', $settings );
			update_option( 'iaq_delete_data_on_uninstall', $settings['delete_data_on_uninstall'] );
			update_option( 'iaq_leaderboard_enabled', $settings['enable_leaderboard'] );
			update_option( 'iaq_leaderboard_name_type', $settings['leaderboard_name_type'] );
			update_option( 'iaq_custom_practice_max_questions', $settings['custom_practice_max_questions'] );
			update_option( 'iaq_bulk_import_max_limit', $settings['bulk_import_max_limit'] );
			update_option( 'iaq_enable_bookmarks', $settings['enable_bookmarks'] );
			update_option( 'iaq_enable_wrong_notebook', $settings['enable_wrong_notebook'] );
			update_option( 'iaq_enable_study_streaks', $settings['enable_study_streaks'] );
			// Update individual options for fast REST query
			update_option( 'iaq_app_latest_version', $settings['app_latest_version'] );
		update_option( 'iaq_whatsapp_support_number', $settings['whatsapp_support_number'] );
			update_option( 'iaq_app_min_version', $settings['app_min_version'] );
			update_option( 'iaq_app_force_update', $settings['app_force_update'] );
			update_option( 'iaq_app_update_title', $settings['app_update_title'] );
			update_option( 'iaq_app_update_message', $settings['app_update_message'] );
			update_option( 'iaq_app_release_notes', $settings['app_release_notes'] );
			update_option( 'iaq_app_update_url', $settings['app_update_url'] );
			update_option( 'iaq_app_update_date', $settings['app_update_date'] );
			update_option( 'iaq_google_client_id', $settings['google_client_id'] );
			update_option( 'iaq_google_client_secret', $settings['google_client_secret'] );
			update_option( 'iaq_google_auto_register', $settings['google_auto_register'] );
			update_option( 'iaq_razorpay_key_id', $settings['razorpay_key_id'] );
			update_option( 'iaq_razorpay_key_secret', $settings['razorpay_key_secret'] );

			$this->add_notice( 'success', __( 'Plugin settings saved successfully.', 'indianagri-quiz-engine' ) );
		}

		// 12. Save Quiz.
		if ( isset( $_POST['iaq_save_quiz'] ) ) {
			check_admin_referer( 'iaq_save_quiz_nonce' );

			$result = IAQ_Quiz_Builder::save_quiz( $_POST );
			if ( is_wp_error( $result ) ) {
				$this->add_notice( 'error', $result->get_error_message() );
			} else {
				$is_update = ! empty( $_POST['id'] );
				$message   = $is_update ? 'quiz_updated' : 'quiz_created';
				wp_safe_redirect( add_query_arg( array( 'page' => 'iaq-quizzes', 'message' => $message ), admin_url( 'admin.php' ) ) );
				exit;
			}
		}

		// 13. Delete Single Quiz.
		if ( isset( $_GET['action'] ) && 'delete' === $_GET['action'] && isset( $_GET['id'] ) && isset( $_GET['page'] ) && 'iaq-quizzes' === $_GET['page'] ) {
			check_admin_referer( 'iaq_delete_quiz_' . absint( $_GET['id'] ) );
			IAQ_Quiz_Builder::delete_quiz( absint( $_GET['id'] ) );
			wp_safe_redirect( add_query_arg( array( 'page' => 'iaq-quizzes', 'message' => 'quiz_deleted' ), admin_url( 'admin.php' ) ) );
			exit;
		}

		// 14. Bulk Actions on Quizzes.
		if ( isset( $_POST['iaq_bulk_quizzes_submit'] ) && ! empty( $_POST['bulk_action'] ) && ! empty( $_POST['quiz_ids'] ) ) {
			check_admin_referer( 'iaq_bulk_quizzes_nonce' );
			$action = sanitize_key( $_POST['bulk_action'] );
			$ids    = array_map( 'absint', (array) $_POST['quiz_ids'] );

			if ( 'delete' === $action ) {
				$count = IAQ_Quiz_Builder::bulk_delete_quizzes( $ids );
				wp_safe_redirect( add_query_arg( array( 'page' => 'iaq-quizzes', 'message' => 'bulk_quizzes_deleted', 'count' => $count ), admin_url( 'admin.php' ) ) );
				exit;
			} elseif ( in_array( $action, array( 'published', 'draft', 'archived' ), true ) ) {
				$count = IAQ_Quiz_Builder::bulk_update_quiz_status( $ids, $action );
				wp_safe_redirect( add_query_arg( array( 'page' => 'iaq-quizzes', 'message' => 'bulk_quizzes_status', 'count' => $count ), admin_url( 'admin.php' ) ) );
				exit;
			}
		}

		// 15. Assign Selected Questions to Quiz.
		if ( isset( $_POST['iaq_add_selected_questions'] ) && ! empty( $_POST['quiz_id'] ) ) {
			check_admin_referer( 'iaq_assign_questions_nonce' );
			$quiz_id = absint( $_POST['quiz_id'] );
			$q_ids   = ! empty( $_POST['selected_question_ids'] ) ? array_map( 'absint', (array) $_POST['selected_question_ids'] ) : array();

			if ( empty( $q_ids ) ) {
				$this->add_notice( 'warning', __( 'Please select at least one question to add.', 'indianagri-quiz-engine' ) );
			} else {
				$added = IAQ_Quiz_Builder::assign_questions_to_quiz( $quiz_id, $q_ids );
				wp_safe_redirect(
					add_query_arg(
						array(
							'page'    => 'iaq-quizzes',
							'action'  => 'manage_questions',
							'id'      => $quiz_id,
							'message' => 'questions_assigned',
							'count'   => $added,
						),
						admin_url( 'admin.php' )
					)
				);
				exit;
			}
		}

		// 16. Auto-Assign Questions to Quiz.
		if ( isset( $_POST['iaq_do_auto_assign'] ) && ! empty( $_POST['quiz_id'] ) ) {
			check_admin_referer( 'iaq_auto_assign_nonce' );
			$quiz_id  = absint( $_POST['quiz_id'] );
			$criteria = array(
				'count'         => absint( $_POST['auto_count'] ),
				'subject_id'    => absint( $_POST['auto_subject_id'] ),
				'difficulty'    => sanitize_key( $_POST['auto_difficulty'] ),
			);

			$added = IAQ_Quiz_Builder::auto_assign_questions( $quiz_id, $criteria );
			wp_safe_redirect(
				add_query_arg(
					array(
						'page'    => 'iaq-quizzes',
						'action'  => 'manage_questions',
						'id'      => $quiz_id,
						'message' => 'questions_auto_assigned',
						'count'   => $added,
					),
					admin_url( 'admin.php' )
				)
			);
			exit;
		}

		// 17. Remove Question from Quiz.
		if ( isset( $_GET['action'] ) && 'remove_question' === $_GET['action'] && ! empty( $_GET['id'] ) && ! empty( $_GET['question_id'] ) && isset( $_GET['page'] ) && 'iaq-quizzes' === $_GET['page'] ) {
			$quiz_id = absint( $_GET['id'] );
			$q_id    = absint( $_GET['question_id'] );
			check_admin_referer( 'iaq_remove_q_' . $quiz_id . '_' . $q_id );

			IAQ_Quiz_Builder::remove_question_from_quiz( $quiz_id, $q_id );
			wp_safe_redirect(
				add_query_arg(
					array(
						'page'    => 'iaq-quizzes',
						'action'  => 'manage_questions',
						'id'      => $quiz_id,
						'message' => 'question_removed',
					),
					admin_url( 'admin.php' )
				)
			);
			exit;
		}

		// 18. Duplicate Quiz.
		if ( isset( $_GET['action'] ) && 'duplicate' === $_GET['action'] && isset( $_GET['id'] ) && isset( $_GET['page'] ) && 'iaq-quizzes' === $_GET['page'] ) {
			check_admin_referer( 'iaq_duplicate_quiz_' . absint( $_GET['id'] ) );
			$new_quiz_id = IAQ_Quiz_Builder::duplicate_quiz( absint( $_GET['id'] ) );
			if ( is_wp_error( $new_quiz_id ) ) {
				$this->add_notice( 'error', $new_quiz_id->get_error_message() );
			} else {
				wp_safe_redirect( add_query_arg( array( 'page' => 'iaq-quizzes', 'message' => 'quiz_duplicated' ), admin_url( 'admin.php' ) ) );
				exit;
			}
		}

		// 19. Save Examination.
		if ( isset( $_POST['iaq_save_examination'] ) ) {
			check_admin_referer( 'iaq_save_examination_nonce' );
			$res = IAQ_Examinations::save_examination( $_POST );
			if ( is_wp_error( $res ) ) {
				$this->add_notice( 'error', $res->get_error_message() );
			} else {
				wp_safe_redirect( add_query_arg( array( 'page' => 'iaq-examinations', 'message' => 'exam_saved' ), admin_url( 'admin.php' ) ) );
				exit;
			}
		}

		// 20. Duplicate Examination.
		if ( isset( $_GET['action'] ) && 'duplicate' === $_GET['action'] && isset( $_GET['id'] ) && isset( $_GET['page'] ) && 'iaq-examinations' === $_GET['page'] ) {
			check_admin_referer( 'iaq_duplicate_exam_' . absint( $_GET['id'] ) );
			$res = IAQ_Examinations::duplicate_examination( absint( $_GET['id'] ) );
			if ( is_wp_error( $res ) ) {
				$this->add_notice( 'error', $res->get_error_message() );
			} else {
				wp_safe_redirect( add_query_arg( array( 'page' => 'iaq-examinations', 'message' => 'exam_duplicated' ), admin_url( 'admin.php' ) ) );
				exit;
			}
		}

		// 21. Delete Examination.
		if ( isset( $_GET['action'] ) && 'delete' === $_GET['action'] && isset( $_GET['id'] ) && isset( $_GET['page'] ) && 'iaq-examinations' === $_GET['page'] ) {
			check_admin_referer( 'iaq_delete_exam_' . absint( $_GET['id'] ) );
			IAQ_Examinations::delete_examination( absint( $_GET['id'] ) );
			wp_safe_redirect( add_query_arg( array( 'page' => 'iaq-examinations', 'message' => 'exam_deleted' ), admin_url( 'admin.php' ) ) );
			exit;
		}

		// 22. Save Subscription Plan.
		if ( isset( $_POST['iaq_save_plan'] ) ) {
			check_admin_referer( 'iaq_save_plan_nonce' );
			$res = IAQ_Access_Control::save_plan( $_POST );
			if ( is_wp_error( $res ) ) {
				$this->add_notice( 'error', $res->get_error_message() );
			} else {
				wp_safe_redirect( add_query_arg( array( 'page' => 'iaq-subscription-plans', 'message' => 'plan_saved' ), admin_url( 'admin.php' ) ) );
				exit;
			}
		}

		// 23. Delete Subscription Plan.
		if ( isset( $_GET['action'] ) && 'delete' === $_GET['action'] && isset( $_GET['id'] ) && isset( $_GET['page'] ) && 'iaq-subscription-plans' === $_GET['page'] ) {
			check_admin_referer( 'iaq_delete_plan_' . absint( $_GET['id'] ) );
			IAQ_Access_Control::delete_plan( absint( $_GET['id'] ) );
			wp_safe_redirect( add_query_arg( array( 'page' => 'iaq-subscription-plans', 'message' => 'plan_deleted' ), admin_url( 'admin.php' ) ) );
			exit;
		}

		// 24. Manual Grant Student Subscription.
		if ( isset( $_POST['iaq_manual_grant_subscription'] ) ) {
			check_admin_referer( 'iaq_manual_grant_subscription_nonce' );
			$user_id   = absint( $_POST['user_id'] );
			$plan_id   = absint( $_POST['plan_id'] );
			$order_ref = ! empty( $_POST['order_ref'] ) ? sanitize_text_field( wp_unslash( $_POST['order_ref'] ) ) : 'MANUAL-ADMIN-GRANT';

			$wc_order_id = is_numeric( $order_ref ) ? absint( $order_ref ) : null;
			$notes       = is_numeric( $order_ref ) ? sprintf( __( 'Manual admin grant (WC Order #%d)', 'indianagri-quiz-engine' ), $wc_order_id ) : $order_ref;

			$res = IAQ_Access_Control::grant_subscription( $user_id, $plan_id, $wc_order_id, $notes );
			if ( is_wp_error( $res ) ) {
				$this->add_notice( 'error', $res->get_error_message() );
			} else {
				wp_safe_redirect( add_query_arg( array( 'page' => 'iaq-user-subscriptions', 'message' => 'sub_granted' ), admin_url( 'admin.php' ) ) );
				exit;
			}
		}

		// 25. Revoke Student Subscription.
		if ( isset( $_GET['action'] ) && 'revoke' === $_GET['action'] && isset( $_GET['id'] ) && isset( $_GET['page'] ) && 'iaq-user-subscriptions' === $_GET['page'] ) {
			check_admin_referer( 'iaq_revoke_sub_' . absint( $_GET['id'] ) );
			IAQ_Access_Control::revoke_subscription( absint( $_GET['id'] ) );
			wp_safe_redirect( add_query_arg( array( 'page' => 'iaq-user-subscriptions', 'message' => 'sub_revoked' ), admin_url( 'admin.php' ) ) );
			exit;
		}

		// 25b. Manual Sync Expired Subscriptions Sweep.
		if ( isset( $_POST['iaq_sync_expired_subs'] ) ) {
			check_admin_referer( 'iaq_sync_expired_subs_nonce' );
			if ( function_exists( 'delete_transient' ) ) {
				delete_transient( 'iaq_subs_global_sweep_lock' );
				delete_transient( 'iaq_sub_analytics_v1' );
			}
			IAQ_Access_Control::sync_expired_subscriptions();
			wp_safe_redirect( add_query_arg( array( 'page' => 'iaq-user-subscriptions', 'message' => 'subs_synced' ), admin_url( 'admin.php' ) ) );
			exit;
		}

		// 26. Save Book.
		if ( isset( $_POST['iaq_save_book'] ) ) {
			check_admin_referer( 'iaq_save_book_nonce' );
			$book_data    = $_POST;
			$upload_error = '';

			if ( ! empty( $_FILES['book_cover_file']['name'] ) && ! empty( $_FILES['book_cover_file']['tmp_name'] ) && is_uploaded_file( $_FILES['book_cover_file']['tmp_name'] ) ) {
				if ( ! function_exists( 'wp_handle_upload' ) ) {
					require_once ABSPATH . 'wp-admin/includes/file.php';
				}
				if ( ! function_exists( 'media_handle_upload' ) ) {
					require_once ABSPATH . 'wp-admin/includes/media.php';
				}
				if ( ! function_exists( 'wp_generate_attachment_metadata' ) ) {
					require_once ABSPATH . 'wp-admin/includes/image.php';
				}

				$allowed_mimes = array(
					'jpg|jpeg|jpe' => 'image/jpeg',
					'png'          => 'image/png',
					'gif'          => 'image/gif',
					'webp'         => 'image/webp',
				);
				$filetype = wp_check_filetype_and_ext(
					$_FILES['book_cover_file']['tmp_name'],
					sanitize_file_name( wp_unslash( $_FILES['book_cover_file']['name'] ) ),
					$allowed_mimes
				);

				if ( empty( $filetype['type'] ) ) {
					$upload_error = __( 'Invalid image format. Please upload a JPG, PNG, GIF, or WebP image.', 'indianagri-quiz-engine' );
				} else {
					$attachment_id = media_handle_upload( 'book_cover_file', 0 );
					if ( is_wp_error( $attachment_id ) ) {
						$upload_error = $attachment_id->get_error_message();
					} else {
						$uploaded_url = wp_get_attachment_url( $attachment_id );
						if ( ! empty( $uploaded_url ) ) {
							$book_data['cover_image_url'] = $uploaded_url;
						}
					}
				}
			}

			if ( ! empty( $upload_error ) ) {
				$this->add_notice( 'error', $upload_error );
			} else {
				$res = IAQ_Practice_Sets::save_book( $book_data );
				if ( is_wp_error( $res ) ) {
					$this->add_notice( 'error', $res->get_error_message() );
				} else {
					wp_safe_redirect( add_query_arg( array( 'page' => 'iaq-books', 'message' => 'book_saved' ), admin_url( 'admin.php' ) ) );
					exit;
				}
			}
		}

		// 27. Delete or Archive Book.
		if ( isset( $_GET['iaq_action'] ) && 'delete_book' === $_GET['iaq_action'] && isset( $_GET['id'] ) && isset( $_GET['page'] ) && 'iaq-books' === $_GET['page'] ) {
			check_admin_referer( 'iaq_delete_book_' . absint( $_GET['id'] ) );
			IAQ_Practice_Sets::delete_book( absint( $_GET['id'] ) );
			wp_safe_redirect( add_query_arg( array( 'page' => 'iaq-books', 'message' => 'book_deleted' ), admin_url( 'admin.php' ) ) );
			exit;
		}

		// 28. Assign Quiz to Book.
		if ( isset( $_POST['iaq_assign_book_quiz'] ) ) {
			check_admin_referer( 'iaq_assign_book_quiz_nonce' );
			$b_id          = absint( $_POST['book_id'] );
			$q_id          = absint( $_POST['quiz_id'] );
			$order         = isset( $_POST['sort_order'] ) ? intval( $_POST['sort_order'] ) : 0;
			$main_title_id = isset( $_POST['main_title_id'] ) ? absint( $_POST['main_title_id'] ) : 0;
			IAQ_Practice_Sets::assign_quiz_to_book( $b_id, $q_id, $order, $main_title_id );
			wp_safe_redirect( add_query_arg( array( 'page' => 'iaq-books', 'action' => 'manage_sets', 'book_id' => $b_id, 'message' => 'quiz_assigned_to_book' ), admin_url( 'admin.php' ) ) );
			exit;
		}

		// 28a-1. Save Main Title for Book.
		if ( isset( $_POST['iaq_save_book_main_title'] ) ) {
			check_admin_referer( 'iaq_save_book_main_title_nonce' );
			$b_id = absint( $_POST['book_id'] );
			$res  = IAQ_Practice_Sets::save_book_main_title( $_POST );
			if ( is_wp_error( $res ) ) {
				$this->add_notice( 'error', $res->get_error_message() );
			}
			wp_safe_redirect( add_query_arg( array( 'page' => 'iaq-books', 'action' => 'manage_sets', 'book_id' => $b_id, 'message' => 'main_title_saved' ), admin_url( 'admin.php' ) ) );
			exit;
		}

		// 28a-2. Delete Main Title from Book.
		if ( isset( $_GET['iaq_action'] ) && 'delete_book_main_title' === $_GET['iaq_action'] && isset( $_GET['title_id'] ) && isset( $_GET['book_id'] ) ) {
			$t_id = absint( $_GET['title_id'] );
			$b_id = absint( $_GET['book_id'] );
			check_admin_referer( 'iaq_delete_book_main_title_' . $t_id );
			IAQ_Practice_Sets::delete_book_main_title( $t_id );
			wp_safe_redirect( add_query_arg( array( 'page' => 'iaq-books', 'action' => 'manage_sets', 'book_id' => $b_id, 'message' => 'main_title_deleted' ), admin_url( 'admin.php' ) ) );
			exit;
		}

		// 28a-3. Move Book Practice Set to another Main Title.
		if ( isset( $_POST['iaq_move_book_practice_set_main_title'] ) ) {
			check_admin_referer( 'iaq_move_book_practice_set_main_title_nonce' );
			$b_id          = absint( $_POST['book_id'] );
			$q_id          = absint( $_POST['quiz_id'] );
			$main_title_id = isset( $_POST['main_title_id'] ) ? absint( $_POST['main_title_id'] ) : 0;
			$sort_order    = isset( $_POST['sort_order'] ) ? intval( $_POST['sort_order'] ) : 0;
			IAQ_Practice_Sets::assign_quiz_to_book( $b_id, $q_id, $sort_order, $main_title_id );
			wp_safe_redirect( add_query_arg( array( 'page' => 'iaq-books', 'action' => 'manage_sets', 'book_id' => $b_id, 'message' => 'practice_set_moved' ), admin_url( 'admin.php' ) ) );
			exit;
		}

		// 28b. Create Practice Set for Book (with optional Bulk CSV Import).
		if ( isset( $_POST['iaq_create_book_practice_set'] ) ) {
			check_admin_referer( 'iaq_create_book_practice_set_nonce' );
			$b_id          = absint( $_POST['book_id'] );
			$book          = IAQ_Practice_Sets::get_book( $b_id );
			$sort_order    = isset( $_POST['sort_order'] ) ? max( 1, intval( $_POST['sort_order'] ) ) : 1;
			$set_title     = ! empty( $_POST['set_title'] ) ? sanitize_text_field( wp_unslash( $_POST['set_title'] ) ) : sprintf( __( 'Practice Set %d', 'indianagri-quiz-engine' ), $sort_order );
			$subject_id    = ! empty( $_POST['subject_id'] ) ? absint( $_POST['subject_id'] ) : ( $book ? (int) $book->subject_id : 0 );
			$main_title_id = isset( $_POST['main_title_id'] ) ? absint( $_POST['main_title_id'] ) : 0;

			if ( ! empty( $_POST['new_main_title_inline'] ) ) {
				$inline_title = sanitize_text_field( wp_unslash( $_POST['new_main_title_inline'] ) );
				$new_tid      = IAQ_Practice_Sets::save_book_main_title(
					array(
						'book_id' => $b_id,
						'title'   => $inline_title,
					)
				);
				if ( ! is_wp_error( $new_tid ) && $new_tid > 0 ) {
					$main_title_id = (int) $new_tid;
				}
			}

			// Save Quiz
			$quiz_data = array(
				'title'               => $set_title,
				'slug'                => sanitize_title( ( $book ? $book->slug . '-' : '' ) . $set_title ),
				'quiz_type'           => 'practice',
				'book_id'             => $b_id,
				'subject_id'          => $subject_id,
				'topic_id'            => 0,
				'duration_minutes'    => isset( $_POST['duration_minutes'] ) ? absint( $_POST['duration_minutes'] ) : 20,
				'correct_marks'       => isset( $_POST['correct_marks'] ) ? floatval( $_POST['correct_marks'] ) : 1.00,
				'negative_marks'      => isset( $_POST['negative_marks'] ) ? floatval( $_POST['negative_marks'] ) : 0.25,
				'pass_percentage'     => isset( $_POST['pass_percentage'] ) ? floatval( $_POST['pass_percentage'] ) : 50.00,
				'show_answers_mode'   => 'immediate',
				'status'              => 'published',
				'access_type'         => isset( $_POST['access_type'] ) && in_array( sanitize_text_field( $_POST['access_type'] ), array( 'free', 'paid' ), true ) ? sanitize_text_field( $_POST['access_type'] ) : ( $book && 'free' === $book->access_type ? 'free' : 'paid' ),
				'shuffle_questions'   => 1,
				'shuffle_options'     => 1,
				'display_order'       => $sort_order,
			);

			$quiz_id = IAQ_Quiz_Builder::save_quiz( $quiz_data );
			if ( is_wp_error( $quiz_id ) ) {
				$this->add_notice( 'error', $quiz_id->get_error_message() );
			} else {
				// Attach quiz to this book (with optional Main Title).
				IAQ_Practice_Sets::assign_quiz_to_book( $b_id, $quiz_id, $sort_order, $main_title_id );

				// Check if bulk CSV or JSON was uploaded.
				$imported_count = 0;
				if ( ! empty( $_FILES['csv_file']['tmp_name'] ) && is_uploaded_file( $_FILES['csv_file']['tmp_name'] ) ) {
					$ext = strtolower( pathinfo( $_FILES['csv_file']['name'], PATHINFO_EXTENSION ) );
					if ( in_array( $ext, array( 'csv', 'json' ), true ) ) {
						$import_res = IAQ_Import_Export::import_from_file( $_FILES['csv_file']['tmp_name'], $quiz_id, null, $_FILES['csv_file']['name'] );
						if ( ! empty( $import_res['success'] ) ) {
							$imported_count = (int) $import_res['imported'];
						}
					}
				}

				if ( $imported_count > 0 ) {
					wp_safe_redirect(
						add_query_arg(
							array(
								'page'    => 'iaq-books',
								'action'  => 'manage_sets',
								'book_id' => $b_id,
								'message' => 'practice_set_created_with_import',
								'count'   => $imported_count,
							),
							admin_url( 'admin.php' )
						)
					);
				} else {
					wp_safe_redirect(
						add_query_arg(
							array(
								'page'    => 'iaq-books',
								'action'  => 'manage_sets',
								'book_id' => $b_id,
								'message' => 'practice_set_created',
							),
							admin_url( 'admin.php' )
						)
					);
				}
				exit;
			}
		}

		// 28c. Bulk Import Questions Directly to a Practice Set.
		if ( isset( $_POST['iaq_bulk_import_to_quiz'] ) ) {
			check_admin_referer( 'iaq_bulk_import_to_quiz_nonce' );
			$b_id    = isset( $_POST['book_id'] ) ? absint( $_POST['book_id'] ) : 0;
			$ex_id   = isset( $_POST['exam_id'] ) ? absint( $_POST['exam_id'] ) : 0;
			$s_id    = isset( $_POST['subject_id'] ) ? absint( $_POST['subject_id'] ) : 0;
			$c_id    = isset( $_POST['category_id'] ) ? absint( $_POST['category_id'] ) : 0;
			$quiz_id = absint( $_POST['quiz_id'] );

			if ( empty( $_FILES['csv_file']['tmp_name'] ) || ! is_uploaded_file( $_FILES['csv_file']['tmp_name'] ) ) {
				$this->add_notice( 'error', __( 'Please choose a valid JSON or CSV file to upload.', 'indianagri-quiz-engine' ) );
			} else {
				$ext = strtolower( pathinfo( $_FILES['csv_file']['name'], PATHINFO_EXTENSION ) );
				if ( ! in_array( $ext, array( 'csv', 'json' ), true ) ) {
					$this->add_notice( 'error', __( 'Invalid file extension. Only .json and .csv files are supported.', 'indianagri-quiz-engine' ) );
				} else {
					$import_res = IAQ_Import_Export::import_from_file( $_FILES['csv_file']['tmp_name'], $quiz_id, null, $_FILES['csv_file']['name'] );
					if ( empty( $import_res['success'] ) ) {
						$this->add_notice( 'error', $import_res['message'] );
					} else {
						if ( $c_id && $ex_id && $s_id ) {
							$redirect = add_query_arg(
								array(
									'page'        => 'iaq-mock-tests',
									'category_id' => $c_id,
									'exam_id'     => $ex_id,
									'subject_id'  => $s_id,
									'message'     => 'practice_set_imported',
									'count'       => (int) $import_res['imported'],
								),
								admin_url( 'admin.php' )
							);
						} elseif ( $b_id ) {
							$redirect = add_query_arg(
								array(
									'page'    => 'iaq-books',
									'action'  => 'manage_sets',
									'book_id' => $b_id,
									'message' => 'practice_set_imported',
									'count'   => (int) $import_res['imported'],
								),
								admin_url( 'admin.php' )
							);
						} elseif ( $ex_id && $s_id ) {
							$redirect = add_query_arg(
								array(
									'page'       => 'iaq-examinations',
									'action'     => 'manage_subject_quizzes',
									'exam_id'    => $ex_id,
									'subject_id' => $s_id,
									'message'    => 'practice_set_imported',
									'count'      => (int) $import_res['imported'],
								),
								admin_url( 'admin.php' )
							);
						} elseif ( $s_id || ! empty( $_POST['from_subjects_topics'] ) ) {
							$redirect = add_query_arg(
								array(
									'page'       => 'iaq-subjects-topics',
									'subject_id' => $s_id,
									'message'    => 'practice_set_imported',
									'count'      => (int) $import_res['imported'],
								),
								admin_url( 'admin.php' )
							);
						} else {
							$redirect = add_query_arg(
								array(
									'page'    => 'iaq-quizzes',
									'message' => 'practice_set_imported',
									'count'   => (int) $import_res['imported'],
								),
								admin_url( 'admin.php' )
							);
						}
						wp_safe_redirect( $redirect );
						exit;
					}
				}
			}
		}

		// 28d-1. Save Main Title for Subject.
		if ( isset( $_POST['iaq_save_subject_main_title'] ) ) {
			check_admin_referer( 'iaq_save_subject_main_title_nonce' );
			$s_id = absint( $_POST['subject_id'] );
			$res  = IAQ_Practice_Sets::save_subject_main_title( $_POST );
			if ( is_wp_error( $res ) ) {
				$this->add_notice( 'error', $res->get_error_message() );
			}
			wp_safe_redirect( add_query_arg( array( 'page' => 'iaq-subjects-topics', 'subject_id' => $s_id, 'message' => 'main_title_saved' ), admin_url( 'admin.php' ) ) );
			exit;
		}

		// 28d-2. Delete Main Title from Subject.
		if ( isset( $_GET['iaq_action'] ) && 'delete_subject_main_title' === $_GET['iaq_action'] && isset( $_GET['title_id'] ) && isset( $_GET['subject_id'] ) ) {
			$t_id = absint( $_GET['title_id'] );
			$s_id = absint( $_GET['subject_id'] );
			check_admin_referer( 'iaq_delete_subject_main_title_' . $t_id );
			IAQ_Practice_Sets::delete_subject_main_title( $t_id );
			wp_safe_redirect( add_query_arg( array( 'page' => 'iaq-subjects-topics', 'subject_id' => $s_id, 'message' => 'main_title_deleted' ), admin_url( 'admin.php' ) ) );
			exit;
		}

		// 28d-3. Assign Existing Quiz to Subject Main Title.
		if ( isset( $_POST['iaq_assign_subject_main_title_quiz'] ) ) {
			check_admin_referer( 'iaq_assign_subject_main_title_quiz_nonce' );
			$s_id          = absint( $_POST['subject_id'] );
			$q_id          = absint( $_POST['quiz_id'] );
			$main_title_id = isset( $_POST['main_title_id'] ) ? absint( $_POST['main_title_id'] ) : 0;
			$sort_order    = isset( $_POST['sort_order'] ) ? intval( $_POST['sort_order'] ) : 0;
			IAQ_Practice_Sets::assign_quiz_to_subject_main_title( $s_id, $q_id, $sort_order, $main_title_id );
			wp_safe_redirect( add_query_arg( array( 'page' => 'iaq-subjects-topics', 'subject_id' => $s_id, 'message' => 'practice_set_moved' ), admin_url( 'admin.php' ) ) );
			exit;
		}

		// 28d-4. Move Subject Practice Set to another Main Title.
		if ( isset( $_POST['iaq_move_subject_practice_set_main_title'] ) ) {
			check_admin_referer( 'iaq_move_subject_practice_set_main_title_nonce' );
			$s_id          = absint( $_POST['subject_id'] );
			$q_id          = absint( $_POST['quiz_id'] );
			$main_title_id = isset( $_POST['main_title_id'] ) ? absint( $_POST['main_title_id'] ) : 0;
			$sort_order    = isset( $_POST['sort_order'] ) ? intval( $_POST['sort_order'] ) : 0;
			IAQ_Practice_Sets::assign_quiz_to_subject_main_title( $s_id, $q_id, $sort_order, $main_title_id );
			wp_safe_redirect( add_query_arg( array( 'page' => 'iaq-subjects-topics', 'subject_id' => $s_id, 'message' => 'practice_set_moved' ), admin_url( 'admin.php' ) ) );
			exit;
		}

		// 28d. Create Practice Set for Subject (with optional Bulk CSV/JSON Import).
		if ( isset( $_POST['iaq_create_subject_practice_set'] ) ) {
			check_admin_referer( 'iaq_create_subject_practice_set_nonce' );
			$s_id          = absint( $_POST['subject_id'] );
			$t_id          = isset( $_POST['topic_id'] ) ? absint( $_POST['topic_id'] ) : 0;
			$subject       = IAQ_Question_Bank::get_subject( $s_id );
			$sort_order    = isset( $_POST['sort_order'] ) ? max( 1, intval( $_POST['sort_order'] ) ) : 1;
			$set_title     = ! empty( $_POST['set_title'] ) ? sanitize_text_field( wp_unslash( $_POST['set_title'] ) ) : sprintf( __( '%s - Practice Set %d', 'indianagri-quiz-engine' ), ( $subject ? $subject->name : 'Practice Set' ), $sort_order );
			$main_title_id = isset( $_POST['main_title_id'] ) ? absint( $_POST['main_title_id'] ) : 0;

			if ( ! empty( $_POST['new_main_title_inline'] ) ) {
				$inline_title = sanitize_text_field( wp_unslash( $_POST['new_main_title_inline'] ) );
				$new_tid      = IAQ_Practice_Sets::save_subject_main_title(
					array(
						'subject_id' => $s_id,
						'title'      => $inline_title,
					)
				);
				if ( ! is_wp_error( $new_tid ) && $new_tid > 0 ) {
					$main_title_id = (int) $new_tid;
				}
			}

			$quiz_data = array(
				'title'                 => $set_title,
				'slug'                  => sanitize_title( ( $subject ? $subject->slug . '-' : '' ) . $set_title ),
				'quiz_type'             => 'practice',
				'subject_id'            => $s_id,
				'topic_id'              => $t_id,
				'subject_main_title_id' => $main_title_id,
				'duration_minutes'      => isset( $_POST['duration_minutes'] ) ? absint( $_POST['duration_minutes'] ) : 20,
				'correct_marks'         => isset( $_POST['correct_marks'] ) ? floatval( $_POST['correct_marks'] ) : 1.00,
				'negative_marks'        => isset( $_POST['negative_marks'] ) ? floatval( $_POST['negative_marks'] ) : 0.25,
				'pass_percentage'       => isset( $_POST['pass_percentage'] ) ? floatval( $_POST['pass_percentage'] ) : 50.00,
				'show_answers_mode'     => 'immediate',
				'status'                => 'published',
				'access_type'           => isset( $_POST['access_type'] ) && in_array( sanitize_text_field( $_POST['access_type'] ), array( 'free', 'paid' ), true ) ? sanitize_text_field( $_POST['access_type'] ) : 'paid',
				'shuffle_questions'     => 1,
				'shuffle_options'       => 1,
				'display_order'         => $sort_order,
			);

			$quiz_id = IAQ_Quiz_Builder::save_quiz( $quiz_data );
			if ( is_wp_error( $quiz_id ) ) {
				$this->add_notice( 'error', $quiz_id->get_error_message() );
			} else {
				$imported_count = 0;
				if ( ! empty( $_FILES['csv_file']['tmp_name'] ) && is_uploaded_file( $_FILES['csv_file']['tmp_name'] ) ) {
					$ext = strtolower( pathinfo( $_FILES['csv_file']['name'], PATHINFO_EXTENSION ) );
					if ( in_array( $ext, array( 'csv', 'json' ), true ) ) {
						$import_res = IAQ_Import_Export::import_from_file( $_FILES['csv_file']['tmp_name'], $quiz_id, null, $_FILES['csv_file']['name'] );
						if ( ! empty( $import_res['success'] ) ) {
							$imported_count = (int) $import_res['imported'];
						}
					}
				}

				if ( $imported_count > 0 ) {
					wp_safe_redirect(
						add_query_arg(
							array(
								'page'       => 'iaq-subjects-topics',
								'subject_id' => $s_id,
								'message'    => 'practice_set_created_with_import',
								'count'      => $imported_count,
							),
							admin_url( 'admin.php' )
						)
					);
				} else {
					wp_safe_redirect(
						add_query_arg(
							array(
								'page'       => 'iaq-subjects-topics',
								'subject_id' => $s_id,
								'message'    => 'practice_set_created',
							),
							admin_url( 'admin.php' )
						)
					);
				}
				exit;
			}
		}

		// 28e. Delete Practice Set from Subject View.
		if ( isset( $_GET['iaq_action'] ) && 'delete_subject_practice_set' === $_GET['iaq_action'] && isset( $_GET['quiz_id'] ) ) {
			$quiz_id = absint( $_GET['quiz_id'] );
			$s_id    = isset( $_GET['subject_id'] ) ? absint( $_GET['subject_id'] ) : 0;
			check_admin_referer( 'iaq_delete_subject_quiz_' . $quiz_id );
			IAQ_Quiz_Builder::delete_quiz( $quiz_id );
			wp_safe_redirect( add_query_arg( array( 'page' => 'iaq-subjects-topics', 'subject_id' => $s_id, 'message' => 'quiz_deleted' ), admin_url( 'admin.php' ) ) );
			exit;
		}

		// 29. Remove Quiz from Book.
		if ( isset( $_GET['iaq_action'] ) && 'remove_book_quiz' === $_GET['iaq_action'] && isset( $_GET['book_id'] ) && isset( $_GET['quiz_id'] ) ) {
			$b_id = absint( $_GET['book_id'] );
			$q_id = absint( $_GET['quiz_id'] );
			check_admin_referer( 'iaq_remove_book_quiz_' . $b_id . '_' . $q_id );
			IAQ_Practice_Sets::remove_quiz_from_book( $b_id, $q_id );
			wp_safe_redirect( add_query_arg( array( 'page' => 'iaq-books', 'action' => 'manage_sets', 'book_id' => $b_id, 'message' => 'quiz_removed_from_book' ), admin_url( 'admin.php' ) ) );
			exit;
		}

		// 30. Assign Subject to Examination.
		if ( isset( $_POST['iaq_assign_exam_subject'] ) ) {
			check_admin_referer( 'iaq_assign_exam_subject_nonce' );
			$ex_id = absint( $_POST['exam_id'] );
			$s_id  = absint( $_POST['subject_id'] );
			$order = isset( $_POST['display_order'] ) ? intval( $_POST['display_order'] ) : 0;
			IAQ_Practice_Sets::assign_subject_to_exam( $ex_id, $s_id, $order );
			wp_safe_redirect( add_query_arg( array( 'page' => 'iaq-examinations', 'action' => 'manage_subjects', 'exam_id' => $ex_id, 'message' => 'exam_subject_saved' ), admin_url( 'admin.php' ) ) );
			exit;
		}

		// 31. Remove Subject from Examination.
		if ( isset( $_GET['iaq_action'] ) && 'remove_exam_subject' === $_GET['iaq_action'] && isset( $_GET['exam_id'] ) && isset( $_GET['subject_id'] ) ) {
			$ex_id = absint( $_GET['exam_id'] );
			$s_id  = absint( $_GET['subject_id'] );
			check_admin_referer( 'iaq_remove_exam_sub_' . $ex_id . '_' . $s_id );
			IAQ_Practice_Sets::remove_subject_from_exam( $ex_id, $s_id );
			wp_safe_redirect( add_query_arg( array( 'page' => 'iaq-examinations', 'action' => 'manage_subjects', 'exam_id' => $ex_id, 'message' => 'exam_subject_removed' ), admin_url( 'admin.php' ) ) );
			exit;
		}

		// 32. Assign Quiz to Examination-Subject.
		if ( isset( $_POST['iaq_assign_exam_subject_quiz'] ) ) {
			check_admin_referer( 'iaq_assign_esq_nonce' );
			$ex_id         = absint( $_POST['exam_id'] );
			$s_id          = absint( $_POST['subject_id'] );
			$q_id          = absint( $_POST['quiz_id'] );
			$order         = isset( $_POST['sort_order'] ) ? intval( $_POST['sort_order'] ) : 0;
			$main_title_id = isset( $_POST['main_title_id'] ) ? absint( $_POST['main_title_id'] ) : 0;
			IAQ_Practice_Sets::assign_quiz_to_exam_subject( $ex_id, $s_id, $q_id, $order, $main_title_id );
			wp_safe_redirect( add_query_arg( array( 'page' => 'iaq-examinations', 'action' => 'manage_subject_quizzes', 'exam_id' => $ex_id, 'subject_id' => $s_id, 'message' => 'esq_saved' ), admin_url( 'admin.php' ) ) );
			exit;
		}

		// 32a. Save Main Title for Examination + Subject.
		if ( isset( $_POST['iaq_save_main_title'] ) ) {
			check_admin_referer( 'iaq_save_main_title_nonce' );
			$ex_id = absint( $_POST['exam_id'] );
			$s_id  = absint( $_POST['subject_id'] );
			$res   = IAQ_Practice_Sets::save_exam_subject_main_title( $_POST );
			if ( is_wp_error( $res ) ) {
				$this->add_notice( 'error', $res->get_error_message() );
			}
			wp_safe_redirect( add_query_arg( array( 'page' => 'iaq-examinations', 'action' => 'manage_subject_quizzes', 'exam_id' => $ex_id, 'subject_id' => $s_id, 'message' => 'main_title_saved' ), admin_url( 'admin.php' ) ) );
			exit;
		}

		// 32b. Delete Main Title from Examination + Subject.
		if ( isset( $_GET['iaq_action'] ) && 'delete_main_title' === $_GET['iaq_action'] && isset( $_GET['title_id'] ) && isset( $_GET['exam_id'] ) && isset( $_GET['subject_id'] ) ) {
			$t_id  = absint( $_GET['title_id'] );
			$ex_id = absint( $_GET['exam_id'] );
			$s_id  = absint( $_GET['subject_id'] );
			check_admin_referer( 'iaq_delete_main_title_' . $t_id );
			IAQ_Practice_Sets::delete_exam_subject_main_title( $t_id );
			wp_safe_redirect( add_query_arg( array( 'page' => 'iaq-examinations', 'action' => 'manage_subject_quizzes', 'exam_id' => $ex_id, 'subject_id' => $s_id, 'message' => 'main_title_deleted' ), admin_url( 'admin.php' ) ) );
			exit;
		}

		// 32c. Create Practice Set for Examination + Subject (with optional Bulk CSV/JSON Import).
		if ( isset( $_POST['iaq_create_exam_subject_practice_set'] ) ) {
			check_admin_referer( 'iaq_create_esq_practice_set_nonce' );
			$ex_id         = absint( $_POST['exam_id'] );
			$s_id          = absint( $_POST['subject_id'] );
			$exam          = IAQ_Examinations::get_examination( $ex_id );
			$subject       = IAQ_Question_Bank::get_subject( $s_id );
			$sort_order    = isset( $_POST['sort_order'] ) ? max( 1, intval( $_POST['sort_order'] ) ) : 1;
			$set_title     = ! empty( $_POST['set_title'] ) ? sanitize_text_field( wp_unslash( $_POST['set_title'] ) ) : sprintf( __( 'Practice Set %d', 'indianagri-quiz-engine' ), $sort_order );
			$main_title_id = isset( $_POST['main_title_id'] ) ? absint( $_POST['main_title_id'] ) : 0;

			// If admin typed a new Main Title name inline
			if ( ! empty( $_POST['new_main_title_inline'] ) ) {
				$inline_title = sanitize_text_field( wp_unslash( $_POST['new_main_title_inline'] ) );
				$new_tid = IAQ_Practice_Sets::save_exam_subject_main_title(
					array(
						'exam_id'    => $ex_id,
						'subject_id' => $s_id,
						'title'      => $inline_title,
					)
				);
				if ( ! is_wp_error( $new_tid ) && $new_tid > 0 ) {
					$main_title_id = (int) $new_tid;
				}
			}

			// Save Quiz
			$quiz_data = array(
				'title'               => $set_title,
				'slug'                => sanitize_title( ( $exam ? $exam->code . '-' : '' ) . ( $subject ? $subject->slug . '-' : '' ) . $set_title ),
				'quiz_type'           => 'practice',
				'exam_category'       => $exam ? $exam->name : '',
				'subject_id'          => $s_id,
				'topic_id'            => 0,
				'duration_minutes'    => isset( $_POST['duration_minutes'] ) ? absint( $_POST['duration_minutes'] ) : 20,
				'correct_marks'       => isset( $_POST['correct_marks'] ) ? floatval( $_POST['correct_marks'] ) : 1.00,
				'negative_marks'      => isset( $_POST['negative_marks'] ) ? floatval( $_POST['negative_marks'] ) : 0.25,
				'pass_percentage'     => isset( $_POST['pass_percentage'] ) ? floatval( $_POST['pass_percentage'] ) : 50.00,
				'show_answers_mode'   => 'immediate',
				'status'              => 'published',
				'access_type'         => isset( $_POST['access_type'] ) && in_array( sanitize_text_field( $_POST['access_type'] ), array( 'free', 'paid' ), true ) ? sanitize_text_field( $_POST['access_type'] ) : 'paid',
				'shuffle_questions'   => 1,
				'shuffle_options'     => 1,
				'display_order'       => $sort_order,
			);

			$quiz_id = IAQ_Quiz_Builder::save_quiz( $quiz_data );
			if ( is_wp_error( $quiz_id ) ) {
				$this->add_notice( 'error', $quiz_id->get_error_message() );
			} else {
				// Attach quiz to this exam-subject-main_title combination.
				IAQ_Practice_Sets::assign_quiz_to_exam_subject( $ex_id, $s_id, $quiz_id, $sort_order, $main_title_id );

				// Check if bulk CSV or JSON was uploaded.
				$imported_count = 0;
				if ( ! empty( $_FILES['csv_file']['tmp_name'] ) && is_uploaded_file( $_FILES['csv_file']['tmp_name'] ) ) {
					$ext = strtolower( pathinfo( $_FILES['csv_file']['name'], PATHINFO_EXTENSION ) );
					if ( in_array( $ext, array( 'csv', 'json' ), true ) ) {
						$import_res = IAQ_Import_Export::import_from_file( $_FILES['csv_file']['tmp_name'], $quiz_id, null, $_FILES['csv_file']['name'] );
						if ( ! empty( $import_res['success'] ) ) {
							$imported_count = (int) $import_res['imported'];
						}
					}
				}

				if ( $imported_count > 0 ) {
					wp_safe_redirect(
						add_query_arg(
							array(
								'page'       => 'iaq-examinations',
								'action'     => 'manage_subject_quizzes',
								'exam_id'    => $ex_id,
								'subject_id' => $s_id,
								'message'    => 'practice_set_created_with_import',
								'count'      => $imported_count,
							),
							admin_url( 'admin.php' )
						)
					);
				} else {
					wp_safe_redirect(
						add_query_arg(
							array(
								'page'       => 'iaq-examinations',
								'action'     => 'manage_subject_quizzes',
								'exam_id'    => $ex_id,
								'subject_id' => $s_id,
								'message'    => 'practice_set_created',
							),
							admin_url( 'admin.php' )
						)
					);
				}
				exit;
			}
		}

		// 32d. Move Practice Set to another Main Title.
		if ( isset( $_POST['iaq_move_practice_set_main_title'] ) ) {
			check_admin_referer( 'iaq_move_practice_set_main_title_nonce' );
			$ex_id         = absint( $_POST['exam_id'] );
			$s_id          = absint( $_POST['subject_id'] );
			$q_id          = absint( $_POST['quiz_id'] );
			$main_title_id = isset( $_POST['main_title_id'] ) ? absint( $_POST['main_title_id'] ) : 0;
			$sort_order    = isset( $_POST['sort_order'] ) ? intval( $_POST['sort_order'] ) : 0;
			IAQ_Practice_Sets::assign_quiz_to_exam_subject( $ex_id, $s_id, $q_id, $sort_order, $main_title_id );
			wp_safe_redirect( add_query_arg( array( 'page' => 'iaq-examinations', 'action' => 'manage_subject_quizzes', 'exam_id' => $ex_id, 'subject_id' => $s_id, 'message' => 'practice_set_moved' ), admin_url( 'admin.php' ) ) );
			exit;
		}

		// 33. Remove Quiz from Examination-Subject.
		if ( isset( $_GET['iaq_action'] ) && 'remove_exam_subject_quiz' === $_GET['iaq_action'] && isset( $_GET['exam_id'] ) && isset( $_GET['subject_id'] ) && isset( $_GET['quiz_id'] ) ) {
			$ex_id = absint( $_GET['exam_id'] );
			$s_id  = absint( $_GET['subject_id'] );
			$q_id  = absint( $_GET['quiz_id'] );
			check_admin_referer( 'iaq_remove_esq_' . $ex_id . '_' . $s_id . '_' . $q_id );
			IAQ_Practice_Sets::remove_quiz_from_exam_subject( $ex_id, $s_id, $q_id );
			wp_safe_redirect( add_query_arg( array( 'page' => 'iaq-examinations', 'action' => 'manage_subject_quizzes', 'exam_id' => $ex_id, 'subject_id' => $s_id, 'message' => 'esq_removed' ), admin_url( 'admin.php' ) ) );
			exit;
		}

		// 34. Save Mock Category.
		if ( isset( $_POST['iaq_save_mock_category'] ) ) {
			check_admin_referer( 'iaq_save_mock_category_nonce' );
			$res = IAQ_Mock_Tests::save_category( $_POST );
			if ( is_wp_error( $res ) ) {
				$this->add_notice( 'error', $res->get_error_message() );
			} else {
				wp_safe_redirect( add_query_arg( array( 'page' => 'iaq-mock-tests', 'tab' => 'categories', 'message' => 'mock_category_saved' ), admin_url( 'admin.php' ) ) );
				exit;
			}
		}

		// 35. Delete Mock Category.
		if ( isset( $_GET['iaq_action'] ) && 'delete_mock_category' === $_GET['iaq_action'] && isset( $_GET['id'] ) ) {
			check_admin_referer( 'iaq_delete_mock_cat_' . absint( $_GET['id'] ) );
			IAQ_Mock_Tests::delete_category( absint( $_GET['id'] ) );
			wp_safe_redirect( add_query_arg( array( 'page' => 'iaq-mock-tests', 'tab' => 'categories', 'message' => 'mock_category_deleted' ), admin_url( 'admin.php' ) ) );
			exit;
		}

		// 36. Save State / University.
		if ( isset( $_POST['iaq_save_state_university'] ) ) {
			check_admin_referer( 'iaq_save_state_university_nonce' );
			$res = IAQ_Mock_Tests::save_state_university( $_POST );
			if ( is_wp_error( $res ) ) {
				$this->add_notice( 'error', $res->get_error_message() );
			} else {
				wp_safe_redirect( add_query_arg( array( 'page' => 'iaq-mock-tests', 'tab' => 'states_univs', 'message' => 'state_univ_saved' ), admin_url( 'admin.php' ) ) );
				exit;
			}
		}

		// 37. Delete State / University.
		if ( isset( $_GET['iaq_action'] ) && 'delete_state_university' === $_GET['iaq_action'] && isset( $_GET['id'] ) ) {
			check_admin_referer( 'iaq_delete_state_univ_' . absint( $_GET['id'] ) );
			IAQ_Mock_Tests::delete_state_university( absint( $_GET['id'] ) );
			wp_safe_redirect( add_query_arg( array( 'page' => 'iaq-mock-tests', 'tab' => 'states_univs', 'message' => 'state_univ_deleted' ), admin_url( 'admin.php' ) ) );
			exit;
		}

		// 38. Save Vacancy.
		if ( isset( $_POST['iaq_save_mock_vacancy'] ) ) {
			check_admin_referer( 'iaq_save_mock_vacancy_nonce' );
			$res = IAQ_Mock_Tests::save_vacancy( $_POST );
			if ( is_wp_error( $res ) ) {
				$this->add_notice( 'error', $res->get_error_message() );
			} else {
				wp_safe_redirect( add_query_arg( array( 'page' => 'iaq-mock-tests', 'tab' => 'vacancies', 'message' => 'vacancy_saved' ), admin_url( 'admin.php' ) ) );
				exit;
			}
		}

		// 39. Delete Vacancy.
		if ( isset( $_GET['iaq_action'] ) && 'delete_mock_vacancy' === $_GET['iaq_action'] && isset( $_GET['id'] ) ) {
			check_admin_referer( 'iaq_delete_mock_vac_' . absint( $_GET['id'] ) );
			IAQ_Mock_Tests::delete_vacancy( absint( $_GET['id'] ) );
			wp_safe_redirect( add_query_arg( array( 'page' => 'iaq-mock-tests', 'tab' => 'vacancies', 'message' => 'vacancy_deleted' ), admin_url( 'admin.php' ) ) );
			exit;
		}

		// 40. Save Series.
		if ( isset( $_POST['iaq_save_mock_series'] ) ) {
			check_admin_referer( 'iaq_save_mock_series_nonce' );
			$res = IAQ_Mock_Tests::save_series( $_POST );
			if ( is_wp_error( $res ) ) {
				$this->add_notice( 'error', $res->get_error_message() );
			} else {
				wp_safe_redirect( add_query_arg( array( 'page' => 'iaq-mock-tests', 'tab' => 'series', 'message' => 'series_saved' ), admin_url( 'admin.php' ) ) );
				exit;
			}
		}

		// 41. Delete Series.
		if ( isset( $_GET['iaq_action'] ) && 'delete_mock_series' === $_GET['iaq_action'] && isset( $_GET['id'] ) ) {
			check_admin_referer( 'iaq_delete_mock_ser_' . absint( $_GET['id'] ) );
			IAQ_Mock_Tests::delete_series( absint( $_GET['id'] ) );
			wp_safe_redirect( add_query_arg( array( 'page' => 'iaq-mock-tests', 'tab' => 'series', 'message' => 'series_deleted' ), admin_url( 'admin.php' ) ) );
			exit;
		}

		// 42. Attach Mock Quiz.
		if ( isset( $_POST['iaq_attach_mock_quiz'] ) ) {
			check_admin_referer( 'iaq_attach_mock_quiz_nonce' );
			$quiz_id = absint( $_POST['quiz_id'] );
			$context = array(
				'category_id' => ! empty( $_POST['category_id'] ) ? absint( $_POST['category_id'] ) : null,
				'exam_id'     => ! empty( $_POST['exam_id'] ) ? absint( $_POST['exam_id'] ) : null,
				'subject_id'  => ! empty( $_POST['subject_id'] ) ? absint( $_POST['subject_id'] ) : null,
				'vacancy_id'  => ! empty( $_POST['vacancy_id'] ) ? absint( $_POST['vacancy_id'] ) : null,
				'state_id'    => ! empty( $_POST['state_id'] ) ? absint( $_POST['state_id'] ) : null,
				'series_id'   => ! empty( $_POST['series_id'] ) ? absint( $_POST['series_id'] ) : null,
				'sort_order'  => ! empty( $_POST['sort_order'] ) ? absint( $_POST['sort_order'] ) : 1,
			);
			IAQ_Mock_Tests::attach_quiz_to_mock_context( $quiz_id, $context );
			wp_safe_redirect( add_query_arg( array( 'page' => 'iaq-mock-tests', 'tab' => 'quizzes', 'category_id' => $context['category_id'], 'exam_id' => $context['exam_id'], 'message' => 'quiz_attached' ), admin_url( 'admin.php' ) ) );
			exit;
		}

		// 43. Detach Mock Quiz.
		if ( isset( $_GET['iaq_action'] ) && 'detach_mock_quiz' === $_GET['iaq_action'] && isset( $_GET['rel_id'] ) ) {
			$rel_id = absint( $_GET['rel_id'] );
			check_admin_referer( 'iaq_detach_mock_rel_' . $rel_id );
			IAQ_Mock_Tests::detach_quiz_from_mock_context( $rel_id );
			wp_safe_redirect( add_query_arg( array( 'page' => 'iaq-mock-tests', 'tab' => 'quizzes', 'message' => 'quiz_detached' ), admin_url( 'admin.php' ) ) );
			exit;
		}

		// 44. Save Examination under Mock Category.
		if ( isset( $_POST['iaq_save_category_exam'] ) ) {
			check_admin_referer( 'iaq_save_category_exam_nonce' );
			$cat_id = isset( $_POST['category_id'] ) ? absint( $_POST['category_id'] ) : 0;
			$res    = IAQ_Examinations::save_examination( $_POST );
			if ( is_wp_error( $res ) ) {
				$this->add_notice( 'error', $res->get_error_message() );
			} else {
				$redirect = add_query_arg(
					array(
						'page'        => 'iaq-mock-tests',
						'category_id' => $cat_id,
						'message'     => 'exam_saved',
					),
					admin_url( 'admin.php' )
				);
				wp_safe_redirect( $redirect );
				exit;
			}
		}

		// 45. Delete Examination under Mock Category.
		if ( isset( $_GET['iaq_action'] ) && 'delete_category_exam' === $_GET['iaq_action'] && isset( $_GET['exam_id'] ) ) {
			$exam_id = absint( $_GET['exam_id'] );
			$cat_id  = isset( $_GET['category_id'] ) ? absint( $_GET['category_id'] ) : 0;
			check_admin_referer( 'iaq_delete_cat_exam_' . $exam_id );
			IAQ_Examinations::delete_examination( $exam_id );
			$redirect = add_query_arg(
				array(
					'page'        => 'iaq-mock-tests',
					'category_id' => $cat_id,
					'message'     => 'exam_deleted',
				),
				admin_url( 'admin.php' )
			);
			wp_safe_redirect( $redirect );
			exit;
		}

		// 46. Assign Subject to Examination in Mock Hierarchy.
		if ( isset( $_POST['iaq_assign_mock_hierarchy_subject'] ) ) {
			check_admin_referer( 'iaq_assign_mock_hierarchy_subject_nonce' );
			$cat_id  = isset( $_POST['category_id'] ) ? absint( $_POST['category_id'] ) : 0;
			$exam_id = isset( $_POST['exam_id'] ) ? absint( $_POST['exam_id'] ) : 0;
			$subj_id = isset( $_POST['subject_id'] ) ? absint( $_POST['subject_id'] ) : 0;
			$order   = isset( $_POST['display_order'] ) ? absint( $_POST['display_order'] ) : 0;

			// Quick create subject if name provided
			if ( ! empty( $_POST['new_subject_name'] ) ) {
				$new_name = sanitize_text_field( $_POST['new_subject_name'] );
				$new_sub  = IAQ_Question_Bank::save_subject(
					array(
						'name'        => $new_name,
						'slug'        => sanitize_title( $new_name ),
						'description' => '',
					)
				);
				if ( ! is_wp_error( $new_sub ) && $new_sub ) {
					$subj_id = absint( $new_sub );
				}
			}

			if ( $exam_id && $subj_id ) {
				IAQ_Practice_Sets::assign_subject_to_exam( $exam_id, $subj_id, $order );
				$redirect = add_query_arg(
					array(
						'page'        => 'iaq-mock-tests',
						'category_id' => $cat_id,
						'exam_id'     => $exam_id,
						'message'     => 'exam_subject_saved',
					),
					admin_url( 'admin.php' )
				);
				wp_safe_redirect( $redirect );
				exit;
			}
		}

		// 47. Remove Subject from Examination in Mock Hierarchy.
		if ( isset( $_GET['iaq_action'] ) && 'remove_mock_hierarchy_subject' === $_GET['iaq_action'] && isset( $_GET['exam_id'] ) && isset( $_GET['subject_id'] ) ) {
			$exam_id = absint( $_GET['exam_id'] );
			$subj_id = absint( $_GET['subject_id'] );
			$cat_id  = isset( $_GET['category_id'] ) ? absint( $_GET['category_id'] ) : 0;
			check_admin_referer( 'iaq_remove_mock_subj_' . $exam_id . '_' . $subj_id );
			IAQ_Practice_Sets::remove_subject_from_exam( $exam_id, $subj_id );
			$redirect = add_query_arg(
				array(
					'page'        => 'iaq-mock-tests',
					'category_id' => $cat_id,
					'exam_id'     => $exam_id,
					'message'     => 'exam_subject_removed',
				),
				admin_url( 'admin.php' )
			);
			wp_safe_redirect( $redirect );
			exit;
		}

		// 48. Create Mock Test under Exam + Subject with Optional Bulk Import.
		if ( isset( $_POST['iaq_create_mock_context_quiz'] ) ) {
			check_admin_referer( 'iaq_create_mock_context_quiz_nonce' );
			$cat_id     = isset( $_POST['category_id'] ) ? absint( $_POST['category_id'] ) : 0;
			$exam_id    = isset( $_POST['exam_id'] ) ? absint( $_POST['exam_id'] ) : 0;
			$subj_id    = isset( $_POST['subject_id'] ) ? absint( $_POST['subject_id'] ) : 0;
			$title      = ! empty( $_POST['title'] ) ? sanitize_text_field( $_POST['title'] ) : '';
			$sort_order = isset( $_POST['display_order'] ) ? absint( $_POST['display_order'] ) : 1;

			$exam_obj   = $exam_id ? IAQ_Examinations::get_examination( $exam_id ) : null;
			$subj_obj   = $subj_id ? IAQ_Question_Bank::get_subject( $subj_id ) : null;

			if ( empty( $title ) ) {
				$prefix = $exam_obj ? $exam_obj->name : 'Mock';
				$sub_nm = $subj_obj ? $subj_obj->name : '';
				$title  = trim( "{$prefix} {$sub_nm} - Mock Test {$sort_order}" );
			}

			$quiz_data = array(
				'title'             => $title,
				'slug'              => sanitize_title( $title ),
				'quiz_type'         => 'mock',
				'exam_category'     => $exam_obj ? $exam_obj->name : '',
				'subject_id'        => $subj_id,
				'topic_id'          => 0,
				'duration_minutes'  => isset( $_POST['duration_minutes'] ) ? absint( $_POST['duration_minutes'] ) : 120,
				'correct_marks'     => isset( $_POST['correct_marks'] ) ? floatval( $_POST['correct_marks'] ) : 4.00,
				'negative_marks'    => isset( $_POST['negative_marks'] ) ? floatval( $_POST['negative_marks'] ) : 1.00,
				'pass_percentage'   => isset( $_POST['pass_percentage'] ) ? floatval( $_POST['pass_percentage'] ) : 50.00,
				'show_answers_mode' => 'after_submission',
				'status'            => 'published',
				'access_type'       => isset( $_POST['access_type'] ) && in_array( $_POST['access_type'], array( 'free', 'paid' ), true ) ? $_POST['access_type'] : 'paid',
				'shuffle_questions' => 1,
				'shuffle_options'   => 1,
				'display_order'     => $sort_order,
			);

			$quiz_id = IAQ_Quiz_Builder::save_quiz( $quiz_data );
			if ( is_wp_error( $quiz_id ) ) {
				$this->add_notice( 'error', $quiz_id->get_error_message() );
			} else {
				// Attach quiz to mock context
				IAQ_Mock_Tests::attach_quiz_to_mock_context(
					$quiz_id,
					array(
						'category_id' => $cat_id,
						'exam_id'     => $exam_id,
						'subject_id'  => $subj_id,
						'sort_order'  => $sort_order,
					)
				);

				// Bulk import file if provided
				$imported_count = 0;
				if ( ! empty( $_FILES['csv_file']['tmp_name'] ) && is_uploaded_file( $_FILES['csv_file']['tmp_name'] ) ) {
					$ext = strtolower( pathinfo( $_FILES['csv_file']['name'], PATHINFO_EXTENSION ) );
					if ( in_array( $ext, array( 'csv', 'json' ), true ) ) {
						$import_res = IAQ_Import_Export::import_from_file( $_FILES['csv_file']['tmp_name'], $quiz_id, null, $_FILES['csv_file']['name'] );
						if ( ! empty( $import_res['success'] ) ) {
							$imported_count = (int) $import_res['imported'];
						}
					}
				}

				$msg = $imported_count > 0 ? 'practice_set_created_with_import' : 'practice_set_created';
				$redirect = add_query_arg(
					array(
						'page'        => 'iaq-mock-tests',
						'category_id' => $cat_id,
						'exam_id'     => $exam_id,
						'subject_id'  => $subj_id,
						'message'     => $msg,
						'count'       => $imported_count,
					),
					admin_url( 'admin.php' )
				);
				wp_safe_redirect( $redirect );
				exit;
			}
		}

		// 49. Detach / Delete Mock Context Quiz.
		if ( isset( $_GET['iaq_action'] ) && 'delete_mock_context_quiz' === $_GET['iaq_action'] && isset( $_GET['quiz_id'] ) ) {
			$quiz_id = absint( $_GET['quiz_id'] );
			$cat_id  = isset( $_GET['category_id'] ) ? absint( $_GET['category_id'] ) : 0;
			$exam_id = isset( $_GET['exam_id'] ) ? absint( $_GET['exam_id'] ) : 0;
			$subj_id = isset( $_GET['subject_id'] ) ? absint( $_GET['subject_id'] ) : 0;
			$rel_id  = isset( $_GET['rel_id'] ) ? absint( $_GET['rel_id'] ) : 0;

			check_admin_referer( 'iaq_delete_mock_quiz_' . $quiz_id );
			if ( $rel_id ) {
				IAQ_Mock_Tests::detach_quiz_from_mock_context( $rel_id );
			}
			IAQ_Quiz_Builder::delete_quiz( $quiz_id );

			$redirect = add_query_arg(
				array(
					'page'        => 'iaq-mock-tests',
					'category_id' => $cat_id,
					'exam_id'     => $exam_id,
					'subject_id'  => $subj_id,
					'message'     => 'quiz_deleted',
				),
				admin_url( 'admin.php' )
			);
			wp_safe_redirect( $redirect );
			exit;
		}

		// 50. Save Previous Year Question Paper (PYQ).
		if ( isset( $_POST['iaq_action'] ) && 'save_pyq_paper' === $_POST['iaq_action'] ) {
			check_admin_referer( 'iaq_save_pyq_paper_nonce' );
			$res = IAQ_PYQ::save_paper( $_POST );
			if ( is_wp_error( $res ) ) {
				$this->add_notice( 'error', $res->get_error_message() );
			} else {
				wp_safe_redirect( add_query_arg( array( 'page' => 'iaq-pyq', 'tab' => 'papers', 'message' => 'pyq_paper_saved' ), admin_url( 'admin.php' ) ) );
				exit;
			}
		}

		// 51. Delete Previous Year Question Paper (PYQ).
		if ( isset( $_GET['iaq_action'] ) && 'delete_pyq_paper' === $_GET['iaq_action'] && isset( $_GET['quiz_id'] ) ) {
			$quiz_id = absint( $_GET['quiz_id'] );
			check_admin_referer( 'iaq_delete_pyq_' . $quiz_id );
			IAQ_PYQ::delete_paper( $quiz_id );
			wp_safe_redirect( add_query_arg( array( 'page' => 'iaq-pyq', 'tab' => 'papers', 'message' => 'pyq_paper_deleted' ), admin_url( 'admin.php' ) ) );
			exit;
		}

		// 52. Bulk Import Questions to PYQ Paper.
		if ( isset( $_POST['iaq_action'] ) && 'bulk_import_pyq' === $_POST['iaq_action'] ) {
			check_admin_referer( 'iaq_pyq_bulk_import_nonce' );
			$quiz_id = isset( $_POST['quiz_id'] ) ? absint( $_POST['quiz_id'] ) : 0;
			if ( ! $quiz_id ) {
				$this->add_notice( 'error', __( 'Target PYQ Paper is required.', 'indianagri-quiz-engine' ) );
			} elseif ( empty( $_FILES['csv_file']['tmp_name'] ) || ! is_uploaded_file( $_FILES['csv_file']['tmp_name'] ) ) {
				$this->add_notice( 'error', __( 'Please choose a valid CSV file to upload.', 'indianagri-quiz-engine' ) );
			} else {
				$import_res = IAQ_Import_Export::import_from_file( $_FILES['csv_file']['tmp_name'], $quiz_id, null, $_FILES['csv_file']['name'] );
				if ( empty( $import_res['success'] ) ) {
					$this->add_notice( 'error', $import_res['message'] );
				} else {
					wp_safe_redirect( add_query_arg( array( 'page' => 'iaq-pyq', 'tab' => 'papers', 'message' => 'pyq_questions_imported', 'count' => (int) $import_res['imported'] ), admin_url( 'admin.php' ) ) );
					exit;
				}
			}
		}
	}

	/**
	 * AJAX endpoint to return topics JSON for selected subject.
	 */
	public function ajax_get_topics_by_subject() {
		check_ajax_referer( 'iaq_admin_ajax_nonce', 'nonce' );

		if ( ! current_user_can( 'manage_options' ) && ! current_user_can( 'manage_iaq_quizzes' ) && ! current_user_can( 'administrator' ) ) {
			wp_send_json_error( array( 'message' => 'Unauthorized' ) );
		}

		$subject_id = isset( $_GET['subject_id'] ) ? absint( $_GET['subject_id'] ) : 0;
		$topics     = IAQ_Question_Bank::get_topics( $subject_id );

		wp_send_json_success( array( 'topics' => $topics ) );
	}

	/**
	 * AJAX endpoint to return practice sets JSON for selected subject.
	 */
	public function ajax_get_subject_practice_sets() {
		check_ajax_referer( 'iaq_admin_ajax_nonce', 'nonce' );

		if ( ! current_user_can( 'manage_options' ) && ! current_user_can( 'manage_iaq_quizzes' ) && ! current_user_can( 'administrator' ) ) {
			wp_send_json_error( array( 'message' => 'Unauthorized' ) );
		}

		$subject_id = isset( $_GET['subject_id'] ) ? absint( $_GET['subject_id'] ) : 0;
		$quizzes    = IAQ_Practice_Sets::get_subject_quizzes( $subject_id, '' );

		wp_send_json_success( array( 'quizzes' => $quizzes ) );
	}

	/**
	 * Helper to register a notice.
	 *
	 * @param string $type Notice type: 'success', 'error', 'warning', 'info'.
	 * @param string $message Notice content.
	 */
	public function add_notice( $type, $message ) {
		$this->notices[] = array(
			'type'    => $type,
			'message' => $message,
		);
	}

	/**
	 * Display registered admin notices or query-param triggered messages.
	 */
	public function render_notices() {
		if ( isset( $_GET['message'] ) ) {
			$msg_key = sanitize_key( $_GET['message'] );
			$count   = isset( $_GET['count'] ) ? absint( $_GET['count'] ) : 0;

			$map = array(
				'question_created'        => array( 'success', __( 'Question created successfully.', 'indianagri-quiz-engine' ) ),
				'question_updated'        => array( 'success', __( 'Question updated successfully.', 'indianagri-quiz-engine' ) ),
				'question_deleted'        => array( 'success', __( 'Question deleted.', 'indianagri-quiz-engine' ) ),
				'bulk_deleted'            => array( 'success', sprintf( __( '%d questions deleted successfully.', 'indianagri-quiz-engine' ), $count ) ),
				'bulk_status_updated'     => array( 'success', sprintf( __( '%d questions status updated.', 'indianagri-quiz-engine' ), $count ) ),
				'subject_saved'           => array( 'success', __( 'Subject saved successfully.', 'indianagri-quiz-engine' ) ),
				'subject_deleted'         => array( 'success', __( 'Subject deleted.', 'indianagri-quiz-engine' ) ),
				'topic_saved'             => array( 'success', __( 'Topic saved successfully.', 'indianagri-quiz-engine' ) ),
				'topic_deleted'           => array( 'success', __( 'Topic deleted.', 'indianagri-quiz-engine' ) ),
				'quiz_created'            => array( 'success', __( 'Quiz created successfully. You can now assign questions.', 'indianagri-quiz-engine' ) ),
				'quiz_updated'            => array( 'success', __( 'Quiz settings updated successfully.', 'indianagri-quiz-engine' ) ),
				'quiz_deleted'            => array( 'success', __( 'Quiz deleted successfully.', 'indianagri-quiz-engine' ) ),
				'bulk_quizzes_deleted'    => array( 'success', sprintf( __( '%d quizzes deleted successfully.', 'indianagri-quiz-engine' ), $count ) ),
				'bulk_quizzes_status'     => array( 'success', sprintf( __( '%d quizzes status updated.', 'indianagri-quiz-engine' ), $count ) ),
				'questions_assigned'      => array( 'success', sprintf( __( '%d questions assigned to quiz successfully.', 'indianagri-quiz-engine' ), $count ) ),
				'questions_auto_assigned' => array( 'success', sprintf( __( '%d questions auto-assigned to quiz from Question Bank.', 'indianagri-quiz-engine' ), $count ) ),
				'question_removed'        => array( 'success', __( 'Question removed from quiz.', 'indianagri-quiz-engine' ) ),
				'exam_saved'              => array( 'success', __( 'Examination saved successfully.', 'indianagri-quiz-engine' ) ),
				'exam_deleted'            => array( 'success', __( 'Examination deleted successfully.', 'indianagri-quiz-engine' ) ),
				'exam_duplicated'         => array( 'success', __( 'Examination duplicated successfully.', 'indianagri-quiz-engine' ) ),
				'plan_saved'              => array( 'success', __( 'Subscription plan saved successfully.', 'indianagri-quiz-engine' ) ),
				'plan_deleted'            => array( 'success', __( 'Subscription plan deleted successfully.', 'indianagri-quiz-engine' ) ),
				'sub_granted'             => array( 'success', __( 'Subscription entitlement granted successfully to student.', 'indianagri-quiz-engine' ) ),
				'sub_revoked'             => array( 'success', __( 'Subscription entitlement revoked successfully.', 'indianagri-quiz-engine' ) ),
				'quiz_duplicated'         => array( 'success', __( 'Quiz duplicated successfully as draft.', 'indianagri-quiz-engine' ) ),
				'book_saved'              => array( 'success', __( 'Practice book saved successfully.', 'indianagri-quiz-engine' ) ),
				'book_deleted'            => array( 'success', __( 'Practice book archived successfully.', 'indianagri-quiz-engine' ) ),
				'quiz_assigned_to_book'            => array( 'success', __( 'Practice set assigned to book successfully.', 'indianagri-quiz-engine' ) ),
				'quiz_removed_from_book'           => array( 'success', __( 'Practice set removed from book.', 'indianagri-quiz-engine' ) ),
				'practice_set_created'             => array( 'success', __( 'Practice set created and attached to book successfully.', 'indianagri-quiz-engine' ) ),
				'practice_set_created_with_import' => array( 'success', sprintf( __( 'Practice set created and %d questions bulk imported and assigned successfully!', 'indianagri-quiz-engine' ), $count ) ),
				'practice_set_imported'            => array( 'success', sprintf( __( '%d questions bulk imported and assigned to practice set successfully!', 'indianagri-quiz-engine' ), $count ) ),
				'exam_subject_saved'               => array( 'success', __( 'Subject associated with examination successfully.', 'indianagri-quiz-engine' ) ),
				'exam_subject_removed'    => array( 'success', __( 'Subject removed from examination.', 'indianagri-quiz-engine' ) ),
				'main_title_saved'        => array( 'success', __( 'Main Title saved successfully.', 'indianagri-quiz-engine' ) ),
				'main_title_deleted'      => array( 'success', __( 'Main Title removed successfully. Any attached quizzes were preserved.', 'indianagri-quiz-engine' ) ),
				'practice_set_moved'      => array( 'success', __( 'Practice Set moved to selected Main Title successfully.', 'indianagri-quiz-engine' ) ),
				'esq_saved'               => array( 'success', __( 'Practice set assigned to examination subject.', 'indianagri-quiz-engine' ) ),
				'esq_removed'             => array( 'success', __( 'Practice set removed from examination subject.', 'indianagri-quiz-engine' ) ),
				'mock_category_saved'     => array( 'success', __( 'Mock test category saved successfully.', 'indianagri-quiz-engine' ) ),
				'mock_category_deleted'   => array( 'success', __( 'Mock test category deleted successfully.', 'indianagri-quiz-engine' ) ),
				'state_univ_saved'        => array( 'success', __( 'State or University entry saved successfully.', 'indianagri-quiz-engine' ) ),
				'state_univ_deleted'      => array( 'success', __( 'State or University entry deleted successfully.', 'indianagri-quiz-engine' ) ),
				'vacancy_saved'           => array( 'success', __( 'Recruitment vacancy saved successfully.', 'indianagri-quiz-engine' ) ),
				'vacancy_deleted'         => array( 'success', __( 'Recruitment vacancy deleted successfully.', 'indianagri-quiz-engine' ) ),
				'series_saved'            => array( 'success', __( 'Mock test series saved successfully.', 'indianagri-quiz-engine' ) ),
				'series_deleted'          => array( 'success', __( 'Mock test series deleted successfully.', 'indianagri-quiz-engine' ) ),
				'quiz_attached'           => array( 'success', __( 'Mock test context attachment saved successfully.', 'indianagri-quiz-engine' ) ),
				'quiz_detached'           => array( 'success', __( 'Mock test detached from hierarchy context.', 'indianagri-quiz-engine' ) ),
				'pyq_paper_saved'         => array( 'success', __( 'Previous Year Question Paper saved successfully.', 'indianagri-quiz-engine' ) ),
				'pyq_paper_deleted'       => array( 'success', __( 'Previous Year Question Paper deleted successfully.', 'indianagri-quiz-engine' ) ),
				'pyq_questions_imported'  => array( 'success', sprintf( __( '%d questions bulk imported and sequentially assigned to PYQ paper.', 'indianagri-quiz-engine' ), $count ) ),
			);

			if ( isset( $map[ $msg_key ] ) ) {
				$this->notices[] = array(
					'type'    => $map[ $msg_key ][0],
					'message' => $map[ $msg_key ][1],
				);
			}
		}

		foreach ( $this->notices as $notice ) {
			printf(
				'<div class="notice notice-%1$s is-dismissible iaq-notice"><p>%2$s</p></div>',
				esc_attr( $notice['type'] ),
				wp_kses_post( $notice['message'] )
			);
		}
	}

	/**
	 * Render Question Bank main table page.
	 */
	public function render_question_bank_page() {
		// If edit action requested, route to question form template.
		if ( isset( $_GET['action'] ) && 'edit' === $_GET['action'] && ! empty( $_GET['id'] ) ) {
			$question_id = absint( $_GET['id'] );
			$question    = IAQ_Question_Bank::get_question( $question_id );
			include IAQ_PLUGIN_DIR . 'templates/admin/question-form.php';
			return;
		}

		include IAQ_PLUGIN_DIR . 'templates/admin/question-bank.php';
	}

	/**
	 * Render Add New Question view.
	 */
	public function render_add_question_page() {
		$question = null;
		include IAQ_PLUGIN_DIR . 'templates/admin/question-form.php';
	}

	/**
	 * Render Quizzes list page or routed sub-actions.
	 */
	public function render_quizzes_page() {
		$action  = isset( $_GET['action'] ) ? sanitize_key( $_GET['action'] ) : '';
		$quiz_id = isset( $_GET['id'] ) ? absint( $_GET['id'] ) : 0;

		if ( 'edit' === $action && $quiz_id > 0 ) {
			$quiz = IAQ_Quiz_Builder::get_quiz( $quiz_id );
			include IAQ_PLUGIN_DIR . 'templates/admin/quiz-form.php';
			return;
		}

		if ( 'manage_questions' === $action && $quiz_id > 0 ) {
			$quiz = IAQ_Quiz_Builder::get_quiz( $quiz_id );
			include IAQ_PLUGIN_DIR . 'templates/admin/quiz-questions.php';
			return;
		}

		include IAQ_PLUGIN_DIR . 'templates/admin/quizzes-list.php';
	}

	/**
	 * Render Add New Quiz view.
	 */
	public function render_add_quiz_page() {
		$quiz = null;
		include IAQ_PLUGIN_DIR . 'templates/admin/quiz-form.php';
	}

	/**
	 * Render Subjects & Topics management page.
	 */
	public function render_subjects_topics_page() {
		include IAQ_PLUGIN_DIR . 'templates/admin/subjects-topics.php';
	}

	/**
	 * Render Import/Export page.
	 */
	public function render_import_export_page() {
		include IAQ_PLUGIN_DIR . 'templates/admin/import-export.php';
	}

	/**
	 * Render Settings page.
	 */
	public function render_settings_page() {
		$settings = get_option(
			'iaq_settings',
			array(
				'brand_color'              => '#117E3A',
				'default_duration'         => 60,
				'default_marks'            => 1.00,
				'default_negative_marks'   => 0.25,
				'delete_data_on_uninstall' => 0,
				'enable_hindi_support'     => 1,
			)
		);
		include IAQ_PLUGIN_DIR . 'templates/admin/settings.php';
	}

	/**
	 * Render Admin Dashboard and Analytics view.
	 */
	public function render_dashboard_page() {
		include IAQ_PLUGIN_DIR . 'templates/admin/dashboard.php';
	}

	/**
	 * Render Examinations management view.
	 */
	public function render_examinations_page() {
		include IAQ_PLUGIN_DIR . 'templates/admin/examinations.php';
	}

	/**
	 * Render Subscription Plans catalog view.
	 */
	public function render_subscription_plans_page() {
		include IAQ_PLUGIN_DIR . 'templates/admin/subscription-plans.php';
	}

	/**
	 * Render Student Subscriptions audit & entitlements view.
	 */
	public function render_user_subscriptions_page() {
		include IAQ_PLUGIN_DIR . 'templates/admin/user-subscriptions.php';
	}

	/**
	 * Render Examination Attempts evaluation view.
	 */
	public function render_attempts_page() {
		include IAQ_PLUGIN_DIR . 'templates/admin/attempts-list.php';
	}

	/**
	 * Render Practice Books management page.
	 */
	public function render_books_page() {
		include IAQ_PLUGIN_DIR . 'templates/admin/books.php';
	}

	/**
	 * Render Mock Tests Hierarchy management view.
	 */
	public function render_mock_tests_page() {
		include IAQ_PLUGIN_DIR . 'templates/admin/mock-tests.php';
	}

	/**
	 * Render Previous Year Question Papers (PYQ) management view.
	 */
	public function render_pyq_page() {
		include IAQ_PLUGIN_DIR . 'templates/admin/pyq.php';
	}

	/**
	 * Render Student Doubts & Chapter Error Reports Inbox with inline reply + email notification.
	 */
	public function render_doubts_reports_page() {
		if ( ! current_user_can( 'manage_iaq_quizzes' ) && ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to view this page.', 'indianagri-quiz-engine' ) );
		}

		$reports = get_option( 'iaq_chapter_reports', array() );
		if ( ! is_array( $reports ) ) {
			$reports = array();
		}

		$notice = '';
		if ( 'POST' === ( $_SERVER['REQUEST_METHOD'] ?? '' ) && isset( $_POST['iaq_report_nonce'] ) && wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['iaq_report_nonce'] ) ), 'iaq_manage_chapter_reports' ) ) {
			$action    = sanitize_key( wp_unslash( $_POST['iaq_report_action'] ?? '' ) );
			$report_id = sanitize_text_field( wp_unslash( $_POST['report_id'] ?? '' ) );

			if ( 'delete' === $action && $report_id ) {
				$reports = array_values( array_filter( $reports, function( $r ) use ( $report_id ) {
					return ( $r['id'] ?? '' ) !== $report_id;
				} ) );
				update_option( 'iaq_chapter_reports', $reports, false );
				$notice = 'deleted';
			} elseif ( 'reply' === $action && $report_id ) {
				$reply_text = sanitize_textarea_field( wp_unslash( $_POST['admin_reply'] ?? '' ) );
				foreach ( $reports as &$r ) {
					if ( ( $r['id'] ?? '' ) === $report_id ) {
						$r['admin_reply'] = $reply_text;
						$r['status']      = 'resolved';
						$r['replied_at']  = current_time( 'mysql' );
						if ( ! empty( $r['user_email'] ) && is_email( $r['user_email'] ) && '' !== trim( $reply_text ) ) {
							$subject = sprintf( '[IndianAgriExam] Reply to your %s: %s', ( 'error' === ( $r['type'] ?? '' ) ? 'error report' : 'doubt' ), ( $r['topic'] ?? 'Chapter' ) );
							$body    = sprintf(
								"Hi %s,\n\nThank you for reaching out about \"%s\".\n\nYour message:\n%s\n\nTeam IndianAgriExam reply:\n%s\n\nYou can also view this reply inside the mobile app under Profile → My Doubts & Reports.\n",
								( $r['user_name'] ?? 'Student' ),
								( $r['topic'] ?? 'Chapter' ),
								( $r['message'] ?? '' ),
								$reply_text
							);
							@wp_mail( $r['user_email'], $subject, $body );
						}
						break;
					}
				}
				unset( $r );
				update_option( 'iaq_chapter_reports', $reports, false );
				$notice = 'replied';
			}
		}

		$filter   = sanitize_key( wp_unslash( $_GET['filter'] ?? 'all' ) );
		$filtered = array_filter( $reports, function( $r ) use ( $filter ) {
			if ( 'open' === $filter ) {
				return 'resolved' !== ( $r['status'] ?? 'open' );
			}
			if ( 'resolved' === $filter ) {
				return 'resolved' === ( $r['status'] ?? 'open' );
			}
			return true;
		} );
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'Student Doubts & Chapter Error Reports', 'indianagri-quiz-engine' ); ?></h1>
			<?php if ( 'replied' === $notice ) : ?>
				<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Reply saved, marked Resolved, and emailed to the student (also visible inside the mobile app).', 'indianagri-quiz-engine' ); ?></p></div>
			<?php elseif ( 'deleted' === $notice ) : ?>
				<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Entry deleted.', 'indianagri-quiz-engine' ); ?></p></div>
			<?php endif; ?>

			<p style="margin:12px 0;">
				<a href="<?php echo esc_url( admin_url( 'admin.php?page=iaq-doubts-reports&filter=all' ) ); ?>" class="button <?php echo 'all' === $filter ? 'button-primary' : ''; ?>">All (<?php echo count( $reports ); ?>)</a>
				<a href="<?php echo esc_url( admin_url( 'admin.php?page=iaq-doubts-reports&filter=open' ) ); ?>" class="button <?php echo 'open' === $filter ? 'button-primary' : ''; ?>">Open</a>
				<a href="<?php echo esc_url( admin_url( 'admin.php?page=iaq-doubts-reports&filter=resolved' ) ); ?>" class="button <?php echo 'resolved' === $filter ? 'button-primary' : ''; ?>">Resolved</a>
			</p>

			<?php if ( empty( $filtered ) ) : ?>
				<div class="card" style="max-width:720px;padding:18px;">
					<p><?php esc_html_e( 'No doubts or error reports found in this view.', 'indianagri-quiz-engine' ); ?></p>
				</div>
			<?php else : ?>
				<table class="widefat striped" style="margin-top:10px;">
					<thead>
						<tr>
							<th style="width:140px;"><?php esc_html_e( 'Type / Status', 'indianagri-quiz-engine' ); ?></th>
							<th style="width:200px;"><?php esc_html_e( 'Student & Chapter', 'indianagri-quiz-engine' ); ?></th>
							<th><?php esc_html_e( 'Message & Reply', 'indianagri-quiz-engine' ); ?></th>
							<th style="width:110px;"><?php esc_html_e( 'Actions', 'indianagri-quiz-engine' ); ?></th>
						</tr>
					</thead>
					<tbody>
						<?php foreach ( $filtered as $row ) : ?>
							<?php
							$rid      = (string) ( $row['id'] ?? '' );
							$is_error = 'error' === ( $row['type'] ?? 'doubt' );
							$resolved = 'resolved' === ( $row['status'] ?? 'open' );
							?>
							<tr>
								<td>
									<span style="display:inline-block;padding:2px 8px;border-radius:4px;font-weight:700;font-size:11px;color:#fff;background:<?php echo $is_error ? '#dc2626' : '#08783f'; ?>;">
										<?php echo $is_error ? 'ERROR' : 'DOUBT'; ?>
									</span><br>
									<span style="display:inline-block;margin-top:4px;padding:2px 8px;border-radius:4px;font-weight:600;font-size:11px;background:<?php echo $resolved ? '#dcfce7;color:#166534' : '#fef3c7;color:#92400e'; ?>;">
										<?php echo $resolved ? 'Resolved' : 'Open'; ?>
									</span><br>
									<small><?php echo esc_html( strtoupper( (string) ( $row['lang'] ?? 'en' ) ) ); ?> • <?php echo esc_html( (string) ( $row['created_at'] ?? '' ) ); ?></small>
								</td>
								<td>
									<strong><?php echo esc_html( (string) ( $row['user_name'] ?? 'Student' ) ); ?></strong><br>
									<small><?php echo esc_html( (string) ( $row['user_email'] ?? '' ) ); ?></small><br><br>
									<em><?php echo esc_html( (string) ( $row['topic'] ?? 'Chapter' ) ); ?></em>
								</td>
								<td>
									<p style="margin-top:0;"><strong><?php echo nl2br( esc_html( (string) ( $row['message'] ?? '' ) ) ); ?></strong></p>
									<?php if ( ! empty( $row['admin_reply'] ) ) : ?>
										<div style="background:#ecfdf5;border-left:3px solid #08783f;padding:8px 10px;margin-bottom:8px;border-radius:4px;">
											<small style="color:#065f31;font-weight:700;">Your Reply (<?php echo esc_html( (string) ( $row['replied_at'] ?? '' ) ); ?>):</small><br>
											<?php echo nl2br( esc_html( (string) $row['admin_reply'] ) ); ?>
										</div>
									<?php endif; ?>
									<form method="post" style="margin-top:6px;">
										<?php wp_nonce_field( 'iaq_manage_chapter_reports', 'iaq_report_nonce' ); ?>
										<input type="hidden" name="iaq_report_action" value="reply">
										<input type="hidden" name="report_id" value="<?php echo esc_attr( $rid ); ?>">
										<textarea name="admin_reply" rows="2" class="large-text" placeholder="<?php esc_attr_e( 'Write your reply (visible in app & emailed to student)...', 'indianagri-quiz-engine' ); ?>"><?php echo esc_textarea( (string) ( $row['admin_reply'] ?? '' ) ); ?></textarea>
										<p style="margin:6px 0 0;"><button type="submit" class="button button-primary button-small"><?php esc_html_e( 'Send Reply & Mark Resolved', 'indianagri-quiz-engine' ); ?></button></p>
									</form>
								</td>
								<td>
									<form method="post" onsubmit="return confirm('Delete this entry?');">
										<?php wp_nonce_field( 'iaq_manage_chapter_reports', 'iaq_report_nonce' ); ?>
										<input type="hidden" name="iaq_report_action" value="delete">
										<input type="hidden" name="report_id" value="<?php echo esc_attr( $rid ); ?>">
										<button type="submit" class="button button-link-delete"><?php esc_html_e( 'Delete', 'indianagri-quiz-engine' ); ?></button>
									</form>
								</td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>
			<?php endif; ?>
		</div>
		<?php
	}
}
