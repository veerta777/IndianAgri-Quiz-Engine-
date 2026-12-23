<?php
/**
 * Frontend shortcodes, template loaders, and examination landing cards.
 * Compatible with Elementor Free and standard WordPress pages.
 *
 * @package IndianAgri_Quiz_Engine
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class IAQ_Frontend
 */
class IAQ_Frontend {

	/**
	 * Initialize frontend hooks and shortcode registration.
	 */
	public function init() {
		add_shortcode( 'iaq_quiz', array( $this, 'render_quiz_shortcode' ) );
		add_shortcode( 'iaq_quiz_list', array( $this, 'render_quiz_list_shortcode' ) );
		add_shortcode( 'iaq_practice_sets', array( $this, 'render_practice_sets_shortcode' ) );
		add_shortcode( 'iaq_mock_tests', array( $this, 'render_mock_tests_shortcode' ) );
		add_shortcode( 'iaq_pyq', array( $this, 'render_pyq_shortcode' ) );
		add_shortcode( 'iaq_previous_year_papers', array( $this, 'render_pyq_shortcode' ) );
		add_shortcode( 'iaq_student_dashboard', array( $this, 'render_student_dashboard' ) );
		add_shortcode( 'iaq_quiz_results', array( $this, 'render_results_shortcode' ) );
		add_shortcode( 'iaq_subscription_plans', array( $this, 'render_subscription_plans_shortcode' ) );

		add_action( 'wp_enqueue_scripts', array( $this, 'register_frontend_assets' ) );
		add_filter( 'wp_resource_hints', array( $this, 'add_resource_hints' ), 10, 2 );

		// Student Learning Features AJAX Endpoints
		add_action( 'wp_ajax_iaq_toggle_bookmark', array( $this, 'ajax_toggle_bookmark' ) );
		add_action( 'wp_ajax_iaq_create_revision_quiz', array( $this, 'ajax_create_revision_quiz' ) );
		add_action( 'wp_ajax_iaq_update_notebook_status', array( $this, 'ajax_update_notebook_status' ) );
		add_action( 'wp_ajax_iaq_remove_notebook_entry', array( $this, 'ajax_remove_notebook_entry' ) );
		add_action( 'wp_ajax_iaq_create_retry_quiz', array( $this, 'ajax_create_retry_quiz' ) );
		add_action( 'wp_ajax_iaq_generate_custom_test', array( $this, 'ajax_generate_custom_test' ) );
		add_action( 'wp_ajax_iaq_update_study_goals', array( $this, 'ajax_update_study_goals' ) );
		add_action( 'wp_ajax_iaq_get_leaderboard', array( $this, 'ajax_get_leaderboard' ) );

		// Mobile App Download URL handler / redirect
		add_action( 'template_redirect', array( $this, 'handle_mobile_app_download_redirect' ) );

		if ( class_exists( 'IAQ_Courses_Frontend' ) ) {
			IAQ_Courses_Frontend::init();
		}
	}

	/**
	 * Track whether frontend script data has been localized in this request.
	 *
	 * @var bool
	 */
	private $script_localized = false;

	/**
	 * Track whether resource hints are needed on this request.
	 *
	 * @var bool|null
	 */
	private $assets_needed = null;

	/**
	 * Determine whether the current page contains an IAQ shortcode or IAQ route query parameter.
	 *
	 * @return bool
	 */
	private function should_preload_assets() {
		if ( null !== $this->assets_needed ) {
			return $this->assets_needed;
		}

		// Always preload if an IAQ URL action/tab/quiz parameter is active.
		$iaq_params = array( 'iaq_quiz_id', 'iaq_ps_view', 'iaq_mt_view', 'iaq_pyq_view', 'iaq_course_view', 'course_id', 'topic_id', 'iaq_tab', 'attempt_id' );
		foreach ( $iaq_params as $param ) {
			if ( isset( $_GET[ $param ] ) ) {
				$this->assets_needed = true;
				return true;
			}
		}

		global $post;
		if ( is_object( $post ) && ! empty( $post->post_content ) && function_exists( 'has_shortcode' ) ) {
			$shortcodes = array(
				'iaq_quiz',
				'iaq_quiz_list',
				'iaq_practice_sets',
				'iaq_mock_tests',
				'iaq_pyq',
				'iaq_previous_year_papers',
				'iaq_student_dashboard',
				'iaq_quiz_results',
				'iaq_subscription_plans',
				'iaq_courses',
			);
			foreach ( $shortcodes as $sc ) {
				if ( has_shortcode( $post->post_content, $sc ) ) {
					$this->assets_needed = true;
					return true;
				}
			}
		}

		$this->assets_needed = false;
		return false;
	}

	/**
	 * Preconnect to Google Fonts domains only when IAQ frontend assets are loaded.
	 *
	 * @param array  $urls Array of resources.
	 * @param string $relation_type Relation type ('preconnect', 'dns-prefetch').
	 * @return array
	 */
	public function add_resource_hints( $urls, $relation_type ) {
		if ( 'preconnect' === $relation_type && ( $this->should_preload_assets() || wp_style_is( 'iaq-frontend-styles', 'enqueued' ) ) ) {
			$urls[] = array(
				'href' => 'https://fonts.googleapis.com',
			);
			$urls[] = array(
				'href'        => 'https://fonts.gstatic.com',
				'crossorigin' => 'anonymous',
			);
		}
		return $urls;
	}

	/**
	 * Register frontend stylesheet and quiz script (and only pre-enqueue if page uses IAQ).
	 */
	public function register_frontend_assets() {
		$use_min  = ! ( defined( 'SCRIPT_DEBUG' ) && SCRIPT_DEBUG );
		$css_rel  = ( $use_min && file_exists( IAQ_PLUGIN_DIR . 'assets/css/frontend.min.css' ) )
			? 'assets/css/frontend.min.css'
			: 'assets/css/frontend.css';
		$js_rel   = ( $use_min && file_exists( IAQ_PLUGIN_DIR . 'assets/js/quiz-engine.min.js' ) )
			? 'assets/js/quiz-engine.min.js'
			: 'assets/js/quiz-engine.js';

		$css_ver  = file_exists( IAQ_PLUGIN_DIR . $css_rel )
			? IAQ_VERSION . '.' . filemtime( IAQ_PLUGIN_DIR . $css_rel )
			: IAQ_VERSION;
		$js_ver   = file_exists( IAQ_PLUGIN_DIR . $js_rel )
			? IAQ_VERSION . '.' . filemtime( IAQ_PLUGIN_DIR . $js_rel )
			: IAQ_VERSION;

		wp_register_style(
			'iaq-google-fonts',
			'https://fonts.googleapis.com/css2?family=Noto+Sans+Devanagari:wght@400;500;600;700&family=Poppins:wght@400;500;600;700;800;900&display=swap',
			array(),
			null
		);

		wp_register_style(
			'iaq-frontend-styles',
			IAQ_PLUGIN_URL . $css_rel,
			array( 'dashicons', 'iaq-google-fonts' ),
			$css_ver
		);

		wp_register_script(
			'iaq-quiz-engine',
			IAQ_PLUGIN_URL . $js_rel,
			array( 'jquery' ),
			$js_ver,
			true
		);

		if ( $this->should_preload_assets() ) {
			$this->enqueue_frontend_assets();
		}
	}

	/**
	 * Ensure frontend assets and localized script data are enqueued cleanly once per page.
	 */
	private function enqueue_frontend_assets() {
		wp_enqueue_style( 'dashicons' );
		wp_enqueue_style( 'iaq-frontend-styles' );
		wp_enqueue_script( 'iaq-quiz-engine' );

		// Only load Courses portal assets when the page actually renders Courses.
		if ( class_exists( 'IAQ_Courses_Frontend' ) && ( isset( $_GET['iaq_course_view'] ) || isset( $_GET['course_id'] ) || isset( $_GET['topic_id'] ) || ( isset( $GLOBALS['post'] ) && is_object( $GLOBALS['post'] ) && ! empty( $GLOBALS['post']->post_content ) && function_exists( 'has_shortcode' ) && has_shortcode( $GLOBALS['post']->post_content, 'iaq_courses' ) ) ) ) {
			IAQ_Courses_Frontend::enqueue_assets();
		}

		if ( ! $this->script_localized && function_exists( 'wp_localize_script' ) ) {
			$this->script_localized = true;
			$ajax_url = function_exists( 'admin_url' ) ? admin_url( 'admin-ajax.php' ) : '/wp-admin/admin-ajax.php';
			$is_https = ( function_exists( 'is_ssl' ) && is_ssl() )
				|| ( isset( $_SERVER['HTTP_X_FORWARDED_PROTO'] ) && 'https' === $_SERVER['HTTP_X_FORWARDED_PROTO'] )
				|| ( isset( $_SERVER['SERVER_PORT'] ) && 443 == (int) $_SERVER['SERVER_PORT'] )
				|| ( function_exists( 'home_url' ) && strpos( home_url(), 'https://' ) === 0 );
			if ( $is_https && function_exists( 'set_url_scheme' ) ) {
				$ajax_url = set_url_scheme( $ajax_url, 'https' );
			}

			wp_localize_script(
				'iaq-quiz-engine',
				'iaqQuizData',
				array(
					'ajaxUrl'          => $ajax_url,
					'restStartUrl'     => function_exists( 'rest_url' ) ? esc_url_raw( rest_url( 'iaq/v1/quiz/{id}/start' ) ) : '',
					'restQuestionsUrl' => function_exists( 'rest_url' ) ? esc_url_raw( rest_url( 'iaq/v1/quiz/{id}/questions' ) ) : '',
					'nonce'            => function_exists( 'wp_create_nonce' ) ? wp_create_nonce( 'iaq_quiz_nonce' ) : '',
					'isLoggedIn'       => is_user_logged_in(),
					'userId'           => get_current_user_id(),
					'bookmarkedIds'    => ( is_user_logged_in() && class_exists( 'IAQ_Bookmarks' ) ) ? IAQ_Bookmarks::get_bookmarked_question_ids( get_current_user_id() ) : array(),
					'i18n'             => array(
						'starting'      => __( 'Initializing examination session...', 'indianagri-quiz-engine' ),
						'saving'        => __( 'Saving...', 'indianagri-quiz-engine' ),
						'saved'         => __( 'Synchronized', 'indianagri-quiz-engine' ),
						'submitting'    => __( 'Submitting examination...', 'indianagri-quiz-engine' ),
						'confirmSubmit' => __( 'Are you sure you want to submit your examination?', 'indianagri-quiz-engine' ),
						'leaveConfirm'  => __( 'You have an examination in progress. Leaving this page may cause progress loss.', 'indianagri-quiz-engine' ),
					),
				)
			);
		}
	}

	/**
	 * Inline crisp SVG left-arrow icon for navigation back buttons (avoids Dashicon dependency on frontend).
	 *
	 * @return string SVG markup.
	 */
	private function get_back_arrow_svg() {
		return '<svg class="iaq-back-icon" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><line x1="19" y1="12" x2="5" y2="12"/><polyline points="12 19 5 12 12 5"/></svg>';
	}

	/**
	 * Render single quiz shortcode: [iaq_quiz id="123"]
	 *
	 * @param array $atts Shortcode attributes.
	 * @return string HTML output.
	 */
	public function render_quiz_shortcode( $atts ) {
		$this->enqueue_frontend_assets();

		$atts = shortcode_atts(
			array(
				'id' => 0,
			),
			$atts,
			'iaq_quiz'
		);

		$quiz_id = absint( $atts['id'] );
		if ( ! $quiz_id ) {
			return '<div class="iaq-notice-box iaq-notice-warning">' . esc_html__( 'Please provide a valid quiz ID (e.g., [iaq_quiz id="123"]).', 'indianagri-quiz-engine' ) . '</div>';
		}

		$quiz = IAQ_Quiz_Builder::get_quiz( $quiz_id );
		if ( ! $quiz || ( 'published' !== $quiz->status && ! current_user_can( 'manage_options' ) && ! current_user_can( 'manage_iaq_quizzes' ) && ! current_user_can( 'administrator' ) ) ) {
			return '<div class="iaq-notice-box iaq-notice-error">' . esc_html__( 'The requested quiz was not found or is currently unpublished.', 'indianagri-quiz-engine' ) . '</div>';
		}

		// Check for active in-progress attempt or completed attempt.
		$active_attempt    = null;
		$completed_attempt = null;
		$user_id           = get_current_user_id();
		$action            = isset( $_GET['iaq_action'] ) ? sanitize_key( $_GET['iaq_action'] ) : '';

		if ( $user_id > 0 ) {
			global $wpdb;
			$table_attempts = $wpdb->prefix . 'iaq_quiz_attempts';
			$active_attempt = $wpdb->get_row(
				$wpdb->prepare(
					"SELECT * FROM {$table_attempts} WHERE quiz_id = %d AND user_id = %d AND status = 'in_progress' ORDER BY id DESC LIMIT 1",
					$quiz_id,
					$user_id
				)
			);

			$completed_attempt = $wpdb->get_row(
				$wpdb->prepare(
					"SELECT * FROM {$table_attempts} WHERE quiz_id = %d AND user_id = %d AND status = 'completed' ORDER BY id DESC LIMIT 1",
					$quiz_id,
					$user_id
				)
			);
		}

		// When student requests to view result or inspect completed attempt
		if ( 'view_result' === $action || ( isset( $_GET['attempt_id'] ) && absint( $_GET['attempt_id'] ) > 0 && 'retake_mistakes' !== $action ) ) {
			$attempt_id = isset( $_GET['attempt_id'] ) ? absint( $_GET['attempt_id'] ) : ( $completed_attempt ? (int) $completed_attempt->id : 0 );
			if ( $attempt_id > 0 ) {
				return $this->render_results_shortcode( array( 'id' => $attempt_id ) );
			}
		}

		// When student requests targeted re-attempt of mistake questions
		$mistake_question_ids = array();
		if ( 'retake_mistakes' === $action ) {
			$target_attempt_id = isset( $_GET['attempt_id'] ) ? absint( $_GET['attempt_id'] ) : ( $completed_attempt ? (int) $completed_attempt->id : 0 );
			if ( $target_attempt_id > 0 ) {
				global $wpdb;
				$table_answers = $wpdb->prefix . 'iaq_attempt_answers';
				$raw_mistakes = $wpdb->get_col(
					$wpdb->prepare(
						"SELECT question_id FROM {$table_answers} WHERE attempt_id = %d AND (is_correct = 0 OR is_correct IS NULL OR selected_option IS NULL OR selected_option = '')",
						$target_attempt_id
					)
				);
				if ( ! empty( $raw_mistakes ) ) {
					$mistake_question_ids = array_values( array_unique( array_filter( array_map( 'intval', (array) $raw_mistakes ) ) ) );
				}
			}
		}

		ob_start();
		include IAQ_PLUGIN_DIR . 'templates/frontend/quiz-overview.php';
		include IAQ_PLUGIN_DIR . 'templates/frontend/quiz-interface.php';
		return self::clean_shortcode_html( ob_get_clean() );
	}

	/**
	 * Render quiz list shortcode: [iaq_quiz_list type="mock" category="ICAR AIEEA"]
	 *
	 * @param array $atts Shortcode attributes.
	 * @return string HTML output.
	 */
	public function render_quiz_list_shortcode( $atts ) {
		$this->enqueue_frontend_assets();

		$atts = shortcode_atts(
			array(
				'type'     => '',
				'category' => '',
				'limit'    => 12,
			),
			$atts,
			'iaq_quiz_list'
		);

		if ( 'practice' === $atts['type'] || isset( $_GET['iaq_ps_view'] ) ) {
			return $this->render_practice_sets_shortcode( $atts );
		}

		if ( 'previous_year' === $atts['type'] || isset( $_GET['iaq_pyq_view'] ) ) {
			return $this->render_pyq_shortcode( $atts );
		}

		if ( 'mock' === $atts['type'] || isset( $_GET['iaq_mt_view'] ) ) {
			return $this->render_mock_tests_shortcode( $atts );
		}

		$query_args = array(
			'status'        => 'published',
			'quiz_type'     => sanitize_key( $atts['type'] ),
			'exam_category' => sanitize_text_field( $atts['category'] ),
			'per_page'      => max( 1, absint( $atts['limit'] ) ),
			'page'          => 1,
			'orderby'       => 'id',
			'order'         => 'DESC',
		);

		$quizzes = IAQ_Quiz_Builder::get_quizzes( $query_args );

		ob_start();
		include IAQ_PLUGIN_DIR . 'templates/frontend/quiz-list.php';
		return self::clean_shortcode_html( ob_get_clean() );
	}

	/**
	 * Render Practice Sets multi-hierarchy browsing shortcode: [iaq_practice_sets]
	 * Supports:
	 * 1. Practice by Book
	 * 2. Practice by Subjects
	 * 3. Practice by Exams
	 *
	 * @param array $atts Shortcode attributes.
	 * @return string HTML output.
	 */
	public function render_practice_sets_shortcode( $atts = array() ) {
		$this->enqueue_frontend_assets();

		// If a quiz attempt was initiated, render the examination overview/screen
		if ( isset( $_GET['iaq_quiz_id'] ) && absint( $_GET['iaq_quiz_id'] ) > 0 ) {
			$q_id      = absint( $_GET['iaq_quiz_id'] );
			$back_url  = self::get_preserved_base_url();
			$quiz_html = $this->render_quiz_shortcode( array( 'id' => $q_id ) );
			return '<div class="iaq-practice-attempt-wrapper"><div class="iaq-exam-return-nav"><a href="' . esc_url( $back_url ) . '" class="iaq-btn iaq-btn-outline iaq-back-btn">' . $this->get_back_arrow_svg() . '<span>' . esc_html__( 'Back to Practice Sets', 'indianagri-quiz-engine' ) . '</span></a></div>' . $quiz_html . '</div>';
		}

		$atts = shortcode_atts(
			array(
				'category'     => '',
				'view'         => '',
				'book_id'      => 0,
				'subject_id'   => 0,
				'exam_id'      => 0,
				'limit'        => 12,
				'in_dashboard' => 0,
			),
			$atts,
			'iaq_practice_sets'
		);

		// Determine view mode
		$view = 'landing';
		if ( isset( $_GET['iaq_ps_view'] ) ) {
			$view = sanitize_key( $_GET['iaq_ps_view'] );
		} elseif ( ! empty( $atts['view'] ) ) {
			$view = sanitize_key( $atts['view'] );
		} elseif ( ! empty( $atts['category'] ) ) {
			$view = sanitize_key( $atts['category'] );
		}

		// Ensure clicking Practice by Book always opens the catalog of available books
		if ( 'books' === $view || ( 'book' === $view && ( empty( $_GET['book_id'] ) && empty( $atts['book_id'] ) ) ) ) {
			$view = 'books';
		}

		$user_id       = get_current_user_id();
		$books         = array();
		$book          = null;
		$subjects      = array();
		$subject       = null;
		$exams         = array();
		$exam          = null;
		$exam_subjects = array();
		$quizzes           = array();
		$grouped_hierarchy = array();

		switch ( $view ) {
			case 'books':
				$search = isset( $_GET['ps_search'] ) ? sanitize_text_field( wp_unslash( $_GET['ps_search'] ) ) : '';
				$books  = IAQ_Practice_Sets::get_books( array( 'status' => 'published', 'search' => $search ) );
				break;

			case 'book':
				$b_id = isset( $_GET['book_id'] ) ? absint( $_GET['book_id'] ) : ( isset( $atts['book_id'] ) ? absint( $atts['book_id'] ) : 0 );
				$book = $b_id > 0 ? IAQ_Practice_Sets::get_book( $b_id ) : null;
				if ( ! $book ) {
					// Fallback to all available books catalog so candidate always sees available books
					$view   = 'books';
					$search = isset( $_GET['ps_search'] ) ? sanitize_text_field( wp_unslash( $_GET['ps_search'] ) ) : '';
					$books  = IAQ_Practice_Sets::get_books( array( 'status' => 'published', 'search' => $search ) );
				} else {
					$quizzes           = IAQ_Practice_Sets::get_book_quizzes( $book->id, 'published', $user_id );
					$grouped_hierarchy = IAQ_Practice_Sets::get_book_grouped_hierarchy( $book->id, 'published', $user_id );
				}
				break;

			case 'subjects':
				$search   = isset( $_GET['ps_search'] ) ? sanitize_text_field( wp_unslash( $_GET['ps_search'] ) ) : '';
				$subjects = IAQ_Practice_Sets::get_subjects_catalog(
					array(
						'search'            => $search,
						'min_practice_sets' => 2,
					)
				);
				break;

			case 'subject':
				$s_id    = isset( $_GET['subject_id'] ) ? absint( $_GET['subject_id'] ) : absint( $atts['subject_id'] );
				$subject = IAQ_Question_Bank::get_subject( $s_id );
				$filters = array(
					'search'         => isset( $_GET['ps_search'] ) ? sanitize_text_field( wp_unslash( $_GET['ps_search'] ) ) : '',
					'book_id'        => isset( $_GET['ps_book'] ) ? sanitize_text_field( wp_unslash( $_GET['ps_book'] ) ) : '',
					'topic_id'       => isset( $_GET['ps_topic'] ) ? absint( $_GET['ps_topic'] ) : 0,
					'access_type'    => isset( $_GET['ps_access'] ) ? sanitize_key( $_GET['ps_access'] ) : '',
					'attempt_status' => isset( $_GET['ps_status'] ) ? sanitize_key( $_GET['ps_status'] ) : '',
				);
				$quizzes           = $subject ? IAQ_Practice_Sets::get_subject_quizzes( $subject->id, 'published', $user_id, $filters ) : array();
				$grouped_hierarchy = $subject ? IAQ_Practice_Sets::get_subject_grouped_hierarchy( $subject->id, 'published', $user_id, $filters ) : array();
				break;

			case 'exams':
				$search = isset( $_GET['ps_search'] ) ? sanitize_text_field( wp_unslash( $_GET['ps_search'] ) ) : '';
				$exams  = IAQ_Practice_Sets::get_exams_catalog( array( 'search' => $search ) );
				break;

			case 'exam':
				$e_id          = isset( $_GET['exam_id'] ) ? absint( $_GET['exam_id'] ) : absint( $atts['exam_id'] );
				$exam          = IAQ_Examinations::get_examination( $e_id );
				$exam_subjects = $exam ? IAQ_Practice_Sets::get_exam_subjects( $exam->id ) : array();
				break;

			case 'exam_subject':
				$e_id    = isset( $_GET['exam_id'] ) ? absint( $_GET['exam_id'] ) : absint( $atts['exam_id'] );
				$s_id    = isset( $_GET['subject_id'] ) ? absint( $_GET['subject_id'] ) : absint( $atts['subject_id'] );
				$exam    = IAQ_Examinations::get_examination( $e_id );
				$subject = IAQ_Question_Bank::get_subject( $s_id );
				$quizzes = ( $exam && $subject ) ? IAQ_Practice_Sets::get_exam_subject_quizzes( $exam->id, $subject->id, 'published', $user_id ) : array();
				$grouped_hierarchy = ( $exam && $subject ) ? IAQ_Practice_Sets::get_exam_subject_grouped_hierarchy( $exam->id, $subject->id, 'published', $user_id ) : array();
				break;

			case 'landing':
			default:
				$view     = 'landing';
				$books    = IAQ_Practice_Sets::get_books( array( 'status' => 'published', 'limit' => 6 ) );
				$subjects = IAQ_Practice_Sets::get_subjects_catalog( array( 'min_practice_sets' => 2 ) );
				$exams    = IAQ_Practice_Sets::get_exams_catalog();
				break;
		}

		ob_start();
		include IAQ_PLUGIN_DIR . 'templates/frontend/practice-sets.php';
		return self::clean_shortcode_html( ob_get_clean() );
	}

	/**
	 * Render Mock Tests multi-hierarchy browsing shortcode: [iaq_mock_tests]
	 * Supports the 10 Main Mock Test Categories, Examinations, Subjects, Vacancies, States, and Series.
	 *
	 * @param array $atts Shortcode attributes.
	 * @return string HTML output.
	 */
	public function render_mock_tests_shortcode( $atts = array() ) {
		$this->enqueue_frontend_assets();

		// If a quiz attempt was initiated, render the examination overview/screen
		if ( isset( $_GET['iaq_quiz_id'] ) && absint( $_GET['iaq_quiz_id'] ) > 0 ) {
			$q_id      = absint( $_GET['iaq_quiz_id'] );
			$back_url  = self::get_preserved_base_url();
			$quiz_html = $this->render_quiz_shortcode( array( 'id' => $q_id ) );
			return '<div class="iaq-mock-attempt-wrapper"><div class="iaq-exam-return-nav"><a href="' . esc_url( $back_url ) . '" class="iaq-btn iaq-btn-outline iaq-back-btn">' . $this->get_back_arrow_svg() . '<span>' . esc_html__( 'Back to Mock Tests', 'indianagri-quiz-engine' ) . '</span></a></div>' . $quiz_html . '</div>';
		}

		$atts = shortcode_atts(
			array(
				'category'    => '',
				'category_id' => 0,
				'exam_id'     => 0,
				'subject_id'  => 0,
				'vacancy_id'  => 0,
				'state_id'    => 0,
				'series_id'   => 0,
				'view'        => '',
				'limit'       => 12,
			),
			$atts,
			'iaq_mock_tests'
		);

		$is_other_module_route = (
			! isset( $_GET['iaq_mt_view'] ) && (
				isset( $_GET['iaq_pyq_view'] ) ||
				isset( $_GET['pyq_year'] ) ||
				isset( $_GET['iaq_ps_view'] ) ||
				isset( $_GET['book_id'] ) ||
				( isset( $_GET['iaq_tab'] ) && in_array( $_GET['iaq_tab'], array( 'pyq', 'practice-sets' ), true ) )
			)
		);

		// Determine view mode
		$view = 'landing';
		if ( ! $is_other_module_route && isset( $_GET['iaq_mt_view'] ) ) {
			$view = sanitize_key( $_GET['iaq_mt_view'] );
		} elseif ( ! empty( $atts['view'] ) ) {
			$view = sanitize_key( $atts['view'] );
		} elseif ( ! empty( $atts['category_id'] ) || ! empty( $atts['category'] ) ) {
			$view = 'category';
		}

		$cat_id    = ( ! $is_other_module_route && isset( $_GET['category_id'] ) ) ? absint( $_GET['category_id'] ) : absint( $atts['category_id'] );
		$exam_id   = ( ! $is_other_module_route && isset( $_GET['exam_id'] ) ) ? absint( $_GET['exam_id'] ) : absint( $atts['exam_id'] );
		$sub_id    = ( ! $is_other_module_route && isset( $_GET['subject_id'] ) ) ? absint( $_GET['subject_id'] ) : absint( $atts['subject_id'] );
		$vac_id    = ( ! $is_other_module_route && isset( $_GET['vacancy_id'] ) ) ? absint( $_GET['vacancy_id'] ) : absint( $atts['vacancy_id'] );
		$state_id  = ( ! $is_other_module_route && isset( $_GET['state_id'] ) ) ? absint( $_GET['state_id'] ) : absint( $atts['state_id'] );
		$univ_id   = ( ! $is_other_module_route && isset( $_GET['university_id'] ) ) ? absint( $_GET['university_id'] ) : 0;
		$series_id = ( ! $is_other_module_route && isset( $_GET['series_id'] ) ) ? absint( $_GET['series_id'] ) : absint( $atts['series_id'] );

		// If category slug/code provided in atts or GET
		if ( ! $cat_id && ! empty( $atts['category'] ) ) {
			$cat_by_slug = IAQ_Mock_Tests::get_category( $atts['category'] );
			if ( $cat_by_slug ) {
				$cat_id = (int) $cat_by_slug->id;
			}
		}

		$category      = $cat_id ? IAQ_Mock_Tests::get_category( $cat_id ) : null;
		$exam          = $exam_id ? IAQ_Examinations::get_examination( $exam_id ) : null;
		$subject       = $sub_id ? IAQ_Question_Bank::get_subject( $sub_id ) : null;
		$state         = null;
		$university    = null;
		$vacancy       = null;
		$series        = $series_id ? IAQ_Mock_Tests::get_series( $series_id ) : null;

		$categories    = array();
		$exams         = array();
		$sub_exams     = array();
		$subjects      = array();
		$exam_subjects = array();
		$states        = array();
		$universities  = array();
		$vacancies     = array();
		$quizzes       = array();

		// Auto-resolve view if not explicitly landing or when drilling down
		if ( 'landing' === $view && ( $cat_id || $exam_id || $sub_id || $vac_id || $state_id || $univ_id || $series_id ) ) {
			if ( $series_id || $vac_id || ( $exam_id && $sub_id ) ) {
				$view = 'tests';
			} elseif ( $exam_id ) {
				$view = 'exam';
			} elseif ( $cat_id ) {
				$view = 'category';
			}
		}

		switch ( $view ) {
			case 'category':
				if ( $category ) {
					$cfg = IAQ_Mock_Tests::get_category_hierarchy_config( $category->slug );
					if ( ! empty( $cfg['has_states'] ) ) {
						$states = IAQ_Mock_Tests::get_states();
					} elseif ( ! empty( $cfg['has_universities'] ) ) {
						$universities = IAQ_Mock_Tests::get_universities();
					} elseif ( ! empty( $cfg['has_subjects'] ) && empty( $cfg['has_exams'] ) ) {
						$subjects = IAQ_Question_Bank::get_subjects();
					} elseif ( ! empty( $cfg['has_exams'] ) ) {
						$exams = IAQ_Mock_Tests::get_category_exams( $category->id );
					} else {
						// General Agriculture or flat category -> direct tests
						$quizzes = IAQ_Mock_Tests::get_context_mock_tests( array( 'category_id' => $category->id ) );
					}
				}
				break;

			case 'exam':
				if ( $exam ) {
					$sub_exams     = IAQ_Mock_Tests::get_sub_exams( $exam->id );
					$vacancies     = IAQ_Mock_Tests::get_vacancies( $exam->id );
					$exam_subjects = IAQ_Practice_Sets::get_exam_subjects( $exam->id );
					if ( empty( $sub_exams ) && empty( $vacancies ) && empty( $exam_subjects ) ) {
						$quizzes = IAQ_Mock_Tests::get_context_mock_tests( array( 'category_id' => $cat_id, 'exam_id' => $exam->id ) );
					}
				}
				break;

			case 'state':
				if ( $state_id ) {
					global $wpdb;
					$tbl_states = IAQ_Database::get_table_name( 'mock_states_universities' );
					$state      = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$tbl_states} WHERE id = %d AND type = 'state'", $state_id ) );
					if ( $category ) {
						$exams = IAQ_Mock_Tests::get_category_exams( $category->id, 0 );
					}
					// If no exams found for this state, fetch context mock tests
					if ( empty( $exams ) ) {
						$quizzes = IAQ_Mock_Tests::get_context_mock_tests( array( 'category_id' => $cat_id, 'state_id' => $state_id ) );
					}
				}
				break;

			case 'university':
				if ( $univ_id ) {
					global $wpdb;
					$tbl_states = IAQ_Database::get_table_name( 'mock_states_universities' );
					$university = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$tbl_states} WHERE id = %d AND type = 'university'", $univ_id ) );
					$quizzes    = IAQ_Mock_Tests::get_context_mock_tests( array( 'category_id' => $cat_id, 'university_id' => $univ_id ) );
				}
				break;

			case 'vacancy':
				if ( $vac_id ) {
					global $wpdb;
					$tbl_vac = IAQ_Database::get_table_name( 'mock_vacancies' );
					$vacancy = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$tbl_vac} WHERE id = %d", $vac_id ) );
					$quizzes = IAQ_Mock_Tests::get_context_mock_tests( array( 'category_id' => $cat_id, 'exam_id' => $exam_id, 'vacancy_id' => $vac_id ) );
				}
				break;

			case 'exam_subject':
			case 'subject':
				$quizzes = IAQ_Mock_Tests::get_context_mock_tests( array( 'category_id' => $cat_id, 'exam_id' => $exam_id, 'subject_id' => $sub_id ) );
				break;

			case 'series':
			case 'tests':
				$quizzes = IAQ_Mock_Tests::get_context_mock_tests(
					array(
						'category_id' => $cat_id,
						'exam_id'     => $exam_id,
						'subject_id'  => $sub_id,
						'vacancy_id'  => $vac_id,
						'state_id'    => $state_id,
						'series_id'   => $series_id,
					)
				);
				break;

			case 'landing':
			default:
				$view       = 'landing';
				$categories = IAQ_Mock_Tests::get_categories( array( 'status' => 'active' ) );
				break;
		}

		ob_start();
		include IAQ_PLUGIN_DIR . 'templates/frontend/mock-tests.php';
		return self::clean_shortcode_html( ob_get_clean() );
	}

	/**
	 * Render Previous Year Question Papers (PYQ) [iaq_pyq] or [iaq_previous_year_papers].
	 * Reuses the existing Mock Test hierarchy navigation with strict quiz_type = 'previous_year' separation.
	 *
	 * @param array $atts Shortcode attributes.
	 * @return string HTML output.
	 */
	public function render_pyq_shortcode( $atts = array() ) {
		$this->enqueue_frontend_assets();

		// If a quiz attempt was initiated, render the examination overview/screen
		if ( isset( $_GET['iaq_quiz_id'] ) && absint( $_GET['iaq_quiz_id'] ) > 0 ) {
			$q_id      = absint( $_GET['iaq_quiz_id'] );
			$back_url  = self::get_preserved_base_url();
			$quiz_html = $this->render_quiz_shortcode( array( 'id' => $q_id ) );
			return '<div class="iaq-mock-attempt-wrapper"><div class="iaq-exam-return-nav"><a href="' . esc_url( $back_url ) . '" class="iaq-btn iaq-btn-outline iaq-back-btn">' . $this->get_back_arrow_svg() . '<span>' . esc_html__( 'Back to Previous Year Papers', 'indianagri-quiz-engine' ) . '</span></a></div>' . $quiz_html . '</div>';
		}

		$atts = shortcode_atts(
			array(
				'category'    => '',
				'category_id' => 0,
				'exam_id'     => 0,
				'subject_id'  => 0,
				'vacancy_id'  => 0,
				'state_id'    => 0,
				'series_id'   => 0,
				'year'        => 0,
				'view'        => '',
				'limit'       => 20,
			),
			$atts,
			'iaq_pyq'
		);

		$is_other_module_route = (
			! isset( $_GET['iaq_pyq_view'] ) && (
				isset( $_GET['iaq_mt_view'] ) ||
				isset( $_GET['iaq_ps_view'] ) ||
				isset( $_GET['book_id'] ) ||
				( isset( $_GET['iaq_tab'] ) && in_array( $_GET['iaq_tab'], array( 'mock-tests', 'practice-sets' ), true ) )
			)
		);

		// Determine view mode
		$view = 'landing';
		if ( ! $is_other_module_route && isset( $_GET['iaq_pyq_view'] ) ) {
			$view = sanitize_key( $_GET['iaq_pyq_view'] );
		} elseif ( ! empty( $atts['view'] ) ) {
			$view = sanitize_key( $atts['view'] );
		} elseif ( ! empty( $atts['category_id'] ) || ! empty( $atts['category'] ) ) {
			$view = 'category';
		}

		$cat_id      = ( ! $is_other_module_route && isset( $_GET['category_id'] ) ) ? absint( $_GET['category_id'] ) : absint( $atts['category_id'] );
		$exam_id     = ( ! $is_other_module_route && isset( $_GET['exam_id'] ) ) ? absint( $_GET['exam_id'] ) : absint( $atts['exam_id'] );
		$sub_id      = ( ! $is_other_module_route && isset( $_GET['subject_id'] ) ) ? absint( $_GET['subject_id'] ) : absint( $atts['subject_id'] );
		$vac_id      = ( ! $is_other_module_route && isset( $_GET['vacancy_id'] ) ) ? absint( $_GET['vacancy_id'] ) : absint( $atts['vacancy_id'] );
		$state_id    = ( ! $is_other_module_route && isset( $_GET['state_id'] ) ) ? absint( $_GET['state_id'] ) : absint( $atts['state_id'] );
		$univ_id     = ( ! $is_other_module_route && isset( $_GET['university_id'] ) ) ? absint( $_GET['university_id'] ) : 0;
		$series_id   = ( ! $is_other_module_route && isset( $_GET['series_id'] ) ) ? absint( $_GET['series_id'] ) : absint( $atts['series_id'] );
		$year_filter = ( ! $is_other_module_route && isset( $_GET['pyq_year'] ) ) ? absint( $_GET['pyq_year'] ) : absint( $atts['year'] );

		// If category slug/code provided in atts or GET
		if ( ! $cat_id && ! empty( $atts['category'] ) ) {
			$cat_by_slug = IAQ_PYQ::get_category( $atts['category'] );
			if ( $cat_by_slug ) {
				$cat_id = (int) $cat_by_slug->id;
			}
		}

		$category      = $cat_id ? IAQ_PYQ::get_category( $cat_id ) : null;
		$exam          = $exam_id ? IAQ_Examinations::get_examination( $exam_id ) : null;
		$subject       = $sub_id ? IAQ_Question_Bank::get_subject( $sub_id ) : null;
		$state         = null;
		$university    = null;
		$vacancy       = null;
		$series        = $series_id ? IAQ_Mock_Tests::get_series( $series_id ) : null;

		$categories    = array();
		$examinations  = array();
		$sub_exams     = array();
		$subjects      = array();
		$exam_subjects = array();
		$quizzes       = array();

		// Auto-resolve view if not explicitly landing or when drilling down
		if ( 'landing' === $view && ( $cat_id || $exam_id || $sub_id || $vac_id || $state_id || $univ_id || $series_id ) ) {
			if ( $series_id || $vac_id || ( $exam_id && $sub_id ) ) {
				$view = 'tests';
			} elseif ( $exam_id ) {
				$view = 'exam';
			} elseif ( $cat_id ) {
				$view = 'category';
			}
		}

		switch ( $view ) {
			case 'category':
				if ( $category ) {
					$cfg = IAQ_PYQ::get_category_hierarchy_config( $category->slug );
					if ( ! empty( $cfg['has_exams'] ) ) {
						$examinations = IAQ_Mock_Tests::get_category_exams( $category->id );
					}
					$quizzes = IAQ_PYQ::get_context_pyq_papers(
						array(
							'category_id' => $category->id,
							'year'        => $year_filter,
						)
					);
				}
				break;

			case 'exam':
				if ( $exam ) {
					$exam_subjects = IAQ_Practice_Sets::get_exam_subjects( $exam->id );
					$quizzes       = IAQ_PYQ::get_context_pyq_papers(
						array(
							'category_id' => $cat_id,
							'exam_id'     => $exam->id,
							'year'        => $year_filter,
						)
					);
				}
				break;

			case 'exam_subject':
			case 'subject':
			case 'tests':
				$quizzes = IAQ_PYQ::get_context_pyq_papers(
					array(
						'category_id' => $cat_id,
						'exam_id'     => $exam_id,
						'subject_id'  => $sub_id,
						'vacancy_id'  => $vac_id,
						'state_id'    => $state_id,
						'series_id'   => $series_id,
						'year'        => $year_filter,
					)
				);
				break;

			case 'landing':
			default:
				$view       = 'landing';
				$categories = IAQ_PYQ::get_categories( array( 'status' => 'active' ) );
				$quizzes    = IAQ_PYQ::get_context_pyq_papers(
					array(
						'year'  => $year_filter,
						'limit' => 6,
					)
				);
				break;
		}

		ob_start();
		include IAQ_PLUGIN_DIR . 'templates/frontend/pyq.php';
		return self::clean_shortcode_html( ob_get_clean() );
	}

	/**
	 * Render Student Examination Dashboard [iaq_student_dashboard] (Phase 5).
	 *
	 * @param array $atts Shortcode attributes.
	 * @return string HTML output.
	 */
	public function render_student_dashboard( $atts = array() ) {
		$this->enqueue_frontend_assets();

		$atts = shortcode_atts(
			array(
				'limit' => 20,
			),
			$atts,
			'iaq_student_dashboard'
		);

		$limit = absint( $atts['limit'] );
		if ( ! $limit ) {
			$limit = 20;
		}

		$user_id = is_user_logged_in() ? get_current_user_id() : 0;
		$action  = isset( $_GET['iaq_action'] ) ? sanitize_key( $_GET['iaq_action'] ) : '';

		// Handle direct scorecard review inside student dashboard (skip when launching retake_mistakes drill).
		if ( isset( $_GET['attempt_id'] ) && absint( $_GET['attempt_id'] ) > 0 && 'retake_mistakes' !== $action ) {
			$attempt_id   = absint( $_GET['attempt_id'] );
			$back_url     = self::get_preserved_base_url();
			$results_html = $this->render_results_shortcode( array( 'id' => $attempt_id ) );
			return '<div class="iaq-student-portal iaq-portal-fullscreen" id="iaq-student-portal"><div class="iaq-student-dashboard-subview"><div class="iaq-exam-return-nav"><a href="' . esc_url( $back_url ) . '" class="iaq-btn iaq-btn-outline iaq-back-btn">' . $this->get_back_arrow_svg() . '<span>' . esc_html__( 'Back to Student Dashboard', 'indianagri-quiz-engine' ) . '</span></a></div>' . $results_html . '</div></div>';
		}

		// Handle direct examination taking inside student dashboard
		if ( isset( $_GET['iaq_quiz_id'] ) && absint( $_GET['iaq_quiz_id'] ) > 0 ) {
			$q_id        = absint( $_GET['iaq_quiz_id'] );
			$back_url    = self::get_preserved_base_url();
			$back_label  = ( isset( $_GET['topic_id'] ) && absint( $_GET['topic_id'] ) > 0 )
				? __( 'Back to Course Topic', 'indianagri-quiz-engine' )
				: ( ( isset( $_GET['course_id'] ) && absint( $_GET['course_id'] ) > 0 ) ? __( 'Back to Course', 'indianagri-quiz-engine' ) : __( 'Back to Student Dashboard', 'indianagri-quiz-engine' ) );
			$quiz_html   = $this->render_quiz_shortcode( array( 'id' => $q_id ) );
			return '<div class="iaq-student-portal iaq-portal-fullscreen" id="iaq-student-portal"><div class="iaq-student-dashboard-subview"><div class="iaq-exam-return-nav"><a href="' . esc_url( $back_url ) . '" class="iaq-btn iaq-btn-outline iaq-back-btn">' . $this->get_back_arrow_svg() . '<span>' . esc_html( $back_label ) . '</span></a></div>' . $quiz_html . '</div></div>';
		}

		// Determine initial active view pane early so guest login gates skip all dashboard & module queries
		$active_tab = 'dashboard';
		if ( isset( $_GET['iaq_course_view'] ) || isset( $_GET['course_id'] ) || isset( $_GET['topic_id'] ) || ( isset( $_GET['iaq_tab'] ) && 'courses' === $_GET['iaq_tab'] ) ) {
			$active_tab = 'courses';
		} elseif ( isset( $_GET['iaq_pyq_view'] ) || isset( $_GET['pyq_year'] ) || ( isset( $_GET['iaq_tab'] ) && 'pyq' === $_GET['iaq_tab'] ) ) {
			$active_tab = 'pyq';
		} elseif ( isset( $_GET['iaq_ps_view'] ) || isset( $_GET['book_id'] ) || ( isset( $_GET['iaq_tab'] ) && 'practice-sets' === $_GET['iaq_tab'] ) ) {
			$active_tab = 'practice-sets';
		} elseif ( isset( $_GET['iaq_mt_view'] ) || isset( $_GET['category_id'] ) || isset( $_GET['exam_id'] ) || isset( $_GET['state_id'] ) || isset( $_GET['univ_id'] ) || isset( $_GET['vacancy_id'] ) || isset( $_GET['series_id'] ) || ( isset( $_GET['iaq_tab'] ) && 'mock-tests' === $_GET['iaq_tab'] ) ) {
			$active_tab = 'mock-tests';
		} elseif ( isset( $_GET['iaq_tab'] ) ) {
			$active_tab = sanitize_key( $_GET['iaq_tab'] );
		}

		$is_guest_allowed_view = in_array( $active_tab, array( 'practice-sets', 'mock-tests', 'pyq', 'examinations', 'subscriptions', 'courses' ), true ) || isset( $_GET['iaq_ps_view'] ) || isset( $_GET['iaq_mt_view'] ) || isset( $_GET['iaq_pyq_view'] ) || isset( $_GET['iaq_course_view'] );
		if ( ! $user_id && ! $is_guest_allowed_view ) {
			ob_start();
			include IAQ_PLUGIN_DIR . 'templates/frontend/student-dashboard.php';
			return self::clean_shortcode_html( ob_get_clean() );
		}

		$stats            = IAQ_Quiz_Attempt::get_user_dashboard_stats( $user_id );
		$history          = $user_id > 0 ? IAQ_Quiz_Attempt::get_user_attempt_history( $user_id, $limit ) : array();
		$active_attempt   = $user_id > 0 ? IAQ_Quiz_Attempt::get_user_active_attempt( $user_id ) : null;
		$subject_mastery  = $user_id > 0 ? IAQ_Quiz_Attempt::get_user_overall_subject_mastery( $user_id ) : array();
		$subscriptions    = $user_id > 0 ? IAQ_Access_Control::get_user_subscriptions( $user_id, 'active' ) : array();
		$available_plans  = empty( $subscriptions ) ? IAQ_Access_Control::get_plans( array( 'status' => 'active' ) ) : array();
		$continue_quizzes  = IAQ_Quiz_Attempt::get_user_continue_practicing_quizzes( $user_id, 4 );
		$quiz_counts       = IAQ_Quiz_Builder::get_published_quiz_counts();
		$performance_trend = $user_id > 0 ? IAQ_Quiz_Attempt::get_user_performance_trend( $user_id, 6 ) : array();

		// Additional Student Learning Features Datasets
		$bookmarks           = $user_id > 0 ? IAQ_Bookmarks::get_user_bookmarks( $user_id, array( 'limit' => 20 ) ) : array();
		$total_bookmarks     = $user_id > 0 ? IAQ_Bookmarks::get_bookmark_count( $user_id ) : 0;
		$wrong_notebook      = $user_id > 0 ? IAQ_Wrong_Notebook::get_user_notebook( $user_id, array( 'status' => 'active', 'limit' => 20 ) ) : array();
		$total_wrong_active  = $user_id > 0 ? IAQ_Wrong_Notebook::get_notebook_count( $user_id, array( 'status' => 'active' ) ) : 0;
		$total_wrong_resolved= $user_id > 0 ? IAQ_Wrong_Notebook::get_notebook_count( $user_id, array( 'status' => 'resolved' ) ) : 0;
		$current_streak      = $user_id > 0 ? IAQ_Study_Streaks::get_current_streak( $user_id ) : 0;
		$best_streak         = $user_id > 0 ? IAQ_Study_Streaks::get_best_streak( $user_id ) : 0;
		$study_calendar      = $user_id > 0 ? IAQ_Study_Streaks::get_activity_calendar( $user_id, 14 ) : array();
		$user_goals          = $user_id > 0 ? IAQ_Study_Streaks::get_user_goals( $user_id ) : array();
		$examinations        = IAQ_Examinations::get_examinations( array( 'status' => 'active' ) );
		$subjects            = IAQ_Question_Bank::get_subjects( array( 'status' => 'active' ) );
		$leaderboard_enabled = IAQ_Leaderboard::is_enabled();
		$leaderboard_data    = $leaderboard_enabled ? IAQ_Leaderboard::get_leaderboard( array( 'limit' => 10, 'current_user' => $user_id ) ) : null;

		// Render integrated modules into dashboard panes
		$practice_sets_html      = $this->render_practice_sets_shortcode( array( 'in_dashboard' => 1 ) );
		$mock_tests_html         = $this->render_mock_tests_shortcode();
		$pyq_html                = $this->render_pyq_shortcode();
		$courses_html            = class_exists( 'IAQ_Courses_Frontend' ) ? IAQ_Courses_Frontend::render_courses_shortcode() : '';
		$subscription_plans_html = $this->render_subscription_plans_shortcode();

		ob_start();
		include IAQ_PLUGIN_DIR . 'templates/frontend/student-dashboard.php';
		return self::clean_shortcode_html( ob_get_clean() );
	}

	/**
	 * Get direct link to a quiz overview or attempt CBT interface.
	 *
	 * @param int    $quiz_id Quiz ID.
	 * @param string $action Optional action parameter (e.g. 'attempt').
	 * @param string $base_url Optional base URL to append query arguments to.
	 * @return string
	 */
	public static function get_quiz_url( $quiz_id, $action = '', $base_url = '' ) {
		$args = array( 'iaq_quiz_id' => absint( $quiz_id ) );
		if ( ! empty( $action ) ) {
			$args['iaq_action'] = sanitize_key( $action );
		}

		// Resolve base URL safely (handles AJAX and non-AJAX contexts)
		if ( empty( $base_url ) ) {
			if ( ! empty( $_POST['current_url'] ) ) {
				$base_url = esc_url_raw( wp_unslash( $_POST['current_url'] ) );
			} elseif ( ! empty( $_GET['current_url'] ) ) {
				$base_url = esc_url_raw( wp_unslash( $_GET['current_url'] ) );
			} elseif ( ( function_exists( 'wp_doing_ajax' ) && wp_doing_ajax() ) || ( defined( 'DOING_AJAX' ) && DOING_AJAX ) ) {
				$referer = function_exists( 'wp_get_referer' ) ? wp_get_referer() : '';
				if ( ! empty( $referer ) && false === strpos( $referer, 'admin-ajax.php' ) ) {
					$base_url = $referer;
				}
			}
		}

		if ( empty( $base_url ) && function_exists( 'get_permalink' ) ) {
			$permalink = get_permalink();
			if ( ! empty( $permalink ) && false === strpos( $permalink, 'admin-ajax.php' ) ) {
				$base_url = $permalink;
			}
		}

		if ( empty( $base_url ) ) {
			$base_url = function_exists( 'home_url' ) ? home_url( '/' ) : '/';
		}

		// Strip any fragment/hash so query args are not placed after the hash
		if ( false !== strpos( $base_url, '#' ) ) {
			$base_url = strtok( $base_url, '#' );
		}

		// Strip existing quiz/action/attempt parameters so they don't compound
		$base_url = remove_query_arg( array( 'iaq_quiz_id', 'iaq_action', 'attempt_id' ), $base_url );

		if ( ( isset( $_GET['page'] ) && 'iaq-preview-student-dashboard' === $_GET['page'] ) || ( false !== strpos( $base_url, 'iaq-preview-student-dashboard' ) ) ) {
			$args['page'] = 'iaq-preview-student-quiz';
		}
		return apply_filters( 'iaq_quiz_url', add_query_arg( $args, $base_url ), $quiz_id, $action );
	}

	/**
	 * Get direct link to quiz listings grid.
	 *
	 * @param string $type Optional quiz type ('practice', 'mock', 'previous_year').
	 * @param string $category Optional category name.
	 * @return string
	 */
	public static function get_quiz_list_url( $type = '', $category = '' ) {
		$args = array();
		if ( 'practice' === $type ) {
			$args['iaq_tab'] = 'practice-sets';
		} elseif ( 'mock' === $type ) {
			$args['iaq_tab'] = 'mock-tests';
		} elseif ( 'previous_year' === $type ) {
			$args['iaq_tab'] = 'pyq';
		} else {
			$args['iaq_tab'] = 'examinations';
		}
		if ( ! empty( $category ) ) {
			$args['exam_category'] = sanitize_text_field( $category );
		}
		if ( isset( $_GET['page'] ) && 'iaq-preview-student-dashboard' === $_GET['page'] ) {
			$args['page'] = 'iaq-preview-student-list';
		}
		return apply_filters( 'iaq_quiz_list_url', add_query_arg( $args, get_permalink() ), $type, $category );
	}

	/**
	 * Build a clean URL preserving current page/view/filter parameters while stripping quiz session args.
	 *
	 * @param array $strip_keys Query parameter keys to remove.
	 * @return string
	 */
	public static function get_preserved_base_url( array $strip_keys = array( 'iaq_quiz_id', 'iaq_action', 'attempt_id', 'iaq_take', 'iaq_mode' ) ) {
		$current_uri = '';
		if ( ! empty( $_SERVER['REQUEST_URI'] ) ) {
			$current_uri = wp_unslash( $_SERVER['REQUEST_URI'] );
		} elseif ( function_exists( 'get_permalink' ) && get_permalink() ) {
			$current_uri = get_permalink();
		} else {
			$current_uri = '/';
		}

		if ( false !== strpos( $current_uri, '#' ) ) {
			$current_uri = strtok( $current_uri, '#' );
		}

		return remove_query_arg( $strip_keys, $current_uri );
	}

	/**
	 * Get direct link to scorecard results view.
	 *
	 * @param int $attempt_id Attempt ID.
	 * @return string
	 */
	public static function get_results_url( $attempt_id ) {
		$args = array( 'attempt_id' => absint( $attempt_id ) );
		if ( isset( $_GET['page'] ) && 'iaq-preview-student-dashboard' === $_GET['page'] ) {
			$args['page'] = 'iaq-preview-student-results';
		}
		return apply_filters( 'iaq_results_url', add_query_arg( $args, get_permalink() ), $attempt_id );
	}

	/**
	 * Get direct link to subscription plans catalog.
	 *
	 * @return string
	 */
	public static function get_pricing_url() {
		$args = array( 'iaq_tab' => 'subscriptions' );
		if ( isset( $_GET['page'] ) && 'iaq-preview-student-dashboard' === $_GET['page'] ) {
			$args['page'] = 'iaq-preview-subscription-plans';
		}
		return apply_filters( 'iaq_pricing_page_url', add_query_arg( $args, get_permalink() ) );
	}

	/**
	 * Strip standalone HTML comments and line-break whitespace between tags so
	 * WordPress/Elementor wpautop() cannot inject <p> or <br> elements inside Grid/Flex layouts.
	 *
	 * @param string $html Rendered HTML markup.
	 * @return string
	 */
	public static function clean_shortcode_html( $html ) {
		if ( empty( $html ) || ! is_string( $html ) ) {
			return $html;
		}

		$placeholders = array();
		$html = preg_replace_callback(
			'/<(textarea|pre|script|style)\b[^>]*>.*?<\/\1>/is',
			function( $m ) use ( &$placeholders ) {
				$key                  = '<!--IAQ_RAW_' . count( $placeholders ) . '-->';
				$placeholders[ $key ] = $m[0];
				return $key;
			},
			$html
		);

		$html = preg_replace( '/<!--(?!IAQ_RAW_|\[if).*?-->/s', '', $html );
		$html = preg_replace( '/[ \t]*\r?\n[ \t\r\n]*/', ' ', $html );

		if ( ! empty( $placeholders ) ) {
			$html = strtr( $html, $placeholders );
		}

		return $html;
	}

	/**
	 * Resolve the student login / registration portal URL (prefers Tutor LMS /dashboard/).
	 *
	 * @param string $redirect_to Optional URL to return to after login.
	 * @return string
	 */
	public static function get_student_login_url( $redirect_to = '' ) {
		if ( empty( $redirect_to ) ) {
			$req_url = self::get_preserved_base_url( array() );
			if ( ! empty( $req_url ) && '/' === substr( $req_url, 0, 1 ) && function_exists( 'home_url' ) ) {
				$redirect_to = home_url( $req_url );
			} elseif ( ! empty( $req_url ) ) {
				$redirect_to = $req_url;
			} elseif ( function_exists( 'get_permalink' ) && get_permalink() ) {
				$redirect_to = get_permalink();
			} elseif ( function_exists( 'home_url' ) ) {
				$redirect_to = home_url( '/' );
			} else {
				$redirect_to = '/';
			}
		}

		$portal_login_url = '';
		if ( function_exists( 'tutor_utils' ) && is_callable( array( tutor_utils(), 'tutor_dashboard_url' ) ) ) {
			$portal_login_url = tutor_utils()->tutor_dashboard_url();
		} elseif ( function_exists( 'get_page_by_path' ) ) {
			$dash_page = get_page_by_path( 'dashboard' );
			if ( $dash_page && ! empty( $dash_page->ID ) && function_exists( 'get_permalink' ) ) {
				$portal_login_url = get_permalink( (int) $dash_page->ID );
			}
		}

		if ( empty( $portal_login_url ) && function_exists( 'home_url' ) ) {
			$portal_login_url = home_url( '/dashboard/' );
		}

		$current_path = function_exists( 'wp_parse_url' ) ? wp_parse_url( $redirect_to, PHP_URL_PATH ) : parse_url( $redirect_to, PHP_URL_PATH );
		$login_path   = function_exists( 'wp_parse_url' ) ? wp_parse_url( $portal_login_url, PHP_URL_PATH ) : parse_url( $portal_login_url, PHP_URL_PATH );

		if ( $current_path && $login_path && trim( (string) $current_path, '/' ) === trim( (string) $login_path, '/' ) ) {
			$login_url = wp_login_url( $redirect_to );
		} elseif ( ! empty( $portal_login_url ) ) {
			$login_url = ! empty( $redirect_to ) ? add_query_arg( 'redirect_to', $redirect_to, $portal_login_url ) : $portal_login_url;
		} else {
			$login_url = wp_login_url( $redirect_to );
		}

		return apply_filters( 'iaq_student_login_url', $login_url, $redirect_to );
	}

	/**
	 * Render Quiz Results & Scorecard shortcode: [iaq_quiz_results id="123"]
	 *
	 * @param array $atts Shortcode attributes.
	 * @return string HTML output.
	 */
	public function render_results_shortcode( $atts = array() ) {
		$this->enqueue_frontend_assets();

		$atts = shortcode_atts(
			array(
				'id' => 0,
			),
			$atts,
			'iaq_quiz_results'
		);

		$attempt_id = absint( $atts['id'] );
		if ( ! $attempt_id && isset( $_GET['attempt_id'] ) ) {
			$attempt_id = absint( $_GET['attempt_id'] );
		}

		$user_id = get_current_user_id();

		if ( ! $attempt_id && $user_id > 0 ) {
			global $wpdb;
			$table_attempts = $wpdb->prefix . 'iaq_quiz_attempts';

			if ( isset( $_GET['iaq_quiz_id'] ) && absint( $_GET['iaq_quiz_id'] ) > 0 ) {
				$q_id       = absint( $_GET['iaq_quiz_id'] );
				$attempt_id = (int) $wpdb->get_var(
					$wpdb->prepare(
						"SELECT id FROM {$table_attempts} WHERE quiz_id = %d AND user_id = %d AND status = 'completed' ORDER BY id DESC LIMIT 1",
						$q_id,
						$user_id
					)
				);
			}

			if ( ! $attempt_id ) {
				$attempt_id = (int) $wpdb->get_var(
					$wpdb->prepare(
						"SELECT id FROM {$table_attempts} WHERE user_id = %d AND status = 'completed' ORDER BY id DESC LIMIT 1",
						$user_id
					)
				);
			}
		}

		if ( ! $attempt_id ) {
			return '<div class="iaq-notice-box iaq-notice-info">' . esc_html__( 'No completed examination attempt found to display.', 'indianagri-quiz-engine' ) . '</div>';
		}

		$scorecard = IAQ_Quiz_Attempt::get_attempt_scorecard( $attempt_id, $user_id );
		if ( is_wp_error( $scorecard ) ) {
			return '<div class="iaq-notice-box iaq-notice-error">' . esc_html( $scorecard->get_error_message() ) . '</div>';
		}

		$questions   = IAQ_Quiz_Attempt::get_attempt_review_questions( $attempt_id, $user_id );
		$breakdown   = isset( $scorecard['subject_breakdown'] ) ? $scorecard['subject_breakdown'] : IAQ_Quiz_Attempt::get_attempt_subject_breakdown( $attempt_id, $user_id );
		$leaderboard = ! empty( $scorecard['leaderboard'] ) ? $scorecard['leaderboard'] : (
			( ! empty( $scorecard['quiz_id'] ) && class_exists( 'IAQ_Leaderboard' ) ) ?
			IAQ_Leaderboard::get_leaderboard( array( 'scope' => 'quiz', 'quiz_id' => (int) $scorecard['quiz_id'], 'limit' => 10, 'current_user' => $user_id ) ) :
			array()
		);

		ob_start();
		include IAQ_PLUGIN_DIR . 'templates/frontend/quiz-scorecard.php';
		return self::clean_shortcode_html( ob_get_clean() );
	}

	/**
	 * Render Subscription Plans Pricing Catalog: [iaq_subscription_plans]
	 *
	 * @param array $atts Shortcode attributes.
	 * @return string HTML output.
	 */
	public function render_subscription_plans_shortcode( $atts = array() ) {
		$this->enqueue_frontend_assets();

		ob_start();
		include IAQ_PLUGIN_DIR . 'templates/frontend/subscription-plans.php';
		return self::clean_shortcode_html( ob_get_clean() );
	}

	/**
	 * AJAX: Toggle Bookmark on a Question.
	 */
	public function ajax_toggle_bookmark() {
		check_ajax_referer( 'iaq_quiz_nonce', 'nonce' );

		$user_id = get_current_user_id();
		if ( $user_id <= 0 ) {
			wp_send_json_error( array( 'message' => __( 'You must be logged in to bookmark questions.', 'indianagri-quiz-engine' ) ) );
		}

		$question_id = isset( $_POST['question_id'] ) ? absint( $_POST['question_id'] ) : 0;
		$notes       = isset( $_POST['notes'] ) ? sanitize_textarea_field( $_POST['notes'] ) : '';

		$result = IAQ_Bookmarks::toggle_bookmark( $user_id, $question_id, $notes );
		wp_send_json_success( $result );
	}

	/**
	 * AJAX: Generate Bookmark Revision Quiz.
	 */
	public function ajax_create_revision_quiz() {
		check_ajax_referer( 'iaq_quiz_nonce', 'nonce' );

		$user_id = get_current_user_id();
		if ( $user_id <= 0 ) {
			wp_send_json_error( array( 'message' => __( 'Authentication required.', 'indianagri-quiz-engine' ) ) );
		}

		$quiz_id = IAQ_Bookmarks::create_revision_quiz( $user_id );
		if ( is_wp_error( $quiz_id ) ) {
			wp_send_json_error( array( 'message' => $quiz_id->get_error_message() ) );
		}

		$current_url = ! empty( $_POST['current_url'] ) ? esc_url_raw( wp_unslash( $_POST['current_url'] ) ) : '';
		wp_send_json_success(
			array(
				'quiz_id'      => $quiz_id,
				'redirect_url' => self::get_quiz_url( $quiz_id, 'attempt', $current_url ),
			)
		);
	}

	/**
	 * AJAX: Update status of Wrong Answer Notebook entry.
	 */
	public function ajax_update_notebook_status() {
		check_ajax_referer( 'iaq_quiz_nonce', 'nonce' );

		$user_id = get_current_user_id();
		if ( $user_id <= 0 ) {
			wp_send_json_error( array( 'message' => __( 'Authentication required.', 'indianagri-quiz-engine' ) ) );
		}

		$question_id = isset( $_POST['question_id'] ) ? absint( $_POST['question_id'] ) : 0;
		$status      = isset( $_POST['status'] ) ? sanitize_text_field( $_POST['status'] ) : 'resolved';

		$updated = IAQ_Wrong_Notebook::update_status( $user_id, $question_id, $status );
		wp_send_json_success( array( 'updated' => $updated ) );
	}

	/**
	 * AJAX: Remove entry from Wrong Answer Notebook.
	 */
	public function ajax_remove_notebook_entry() {
		check_ajax_referer( 'iaq_quiz_nonce', 'nonce' );

		$user_id = get_current_user_id();
		if ( $user_id <= 0 ) {
			wp_send_json_error( array( 'message' => __( 'Authentication required.', 'indianagri-quiz-engine' ) ) );
		}

		$question_id = isset( $_POST['question_id'] ) ? absint( $_POST['question_id'] ) : 0;
		$removed     = IAQ_Wrong_Notebook::remove_entry( $user_id, $question_id );
		wp_send_json_success( array( 'removed' => $removed ) );
	}

	/**
	 * AJAX: Generate Retry Quiz for Wrong Answer Notebook.
	 */
	public function ajax_create_retry_quiz() {
		check_ajax_referer( 'iaq_quiz_nonce', 'nonce' );

		$user_id = get_current_user_id();
		if ( $user_id <= 0 ) {
			wp_send_json_error( array( 'message' => __( 'Authentication required.', 'indianagri-quiz-engine' ) ) );
		}

		$args = array();
		if ( ! empty( $_POST['subject_id'] ) ) {
			$args['subject_id'] = absint( $_POST['subject_id'] );
		}

		$quiz_id = IAQ_Wrong_Notebook::create_retry_quiz( $user_id, $args );
		if ( is_wp_error( $quiz_id ) ) {
			wp_send_json_error( array( 'message' => $quiz_id->get_error_message() ) );
		}

		$current_url = ! empty( $_POST['current_url'] ) ? esc_url_raw( wp_unslash( $_POST['current_url'] ) ) : '';
		wp_send_json_success(
			array(
				'quiz_id'      => $quiz_id,
				'redirect_url' => self::get_quiz_url( $quiz_id, 'attempt', $current_url ),
			)
		);
	}

	/**
	 * AJAX: Generate Custom Practice Test.
	 */
	public function ajax_generate_custom_test() {
		check_ajax_referer( 'iaq_quiz_nonce', 'nonce' );

		$user_id = get_current_user_id();
		if ( $user_id <= 0 ) {
			wp_send_json_error( array( 'message' => __( 'Authentication required.', 'indianagri-quiz-engine' ) ) );
		}

		$quiz_id = IAQ_Custom_Practice::generate_custom_test( $user_id, $_POST );
		if ( is_wp_error( $quiz_id ) ) {
			wp_send_json_error( array( 'message' => $quiz_id->get_error_message() ) );
		}

		$current_url = ! empty( $_POST['current_url'] ) ? esc_url_raw( wp_unslash( $_POST['current_url'] ) ) : '';
		wp_send_json_success(
			array(
				'quiz_id'      => $quiz_id,
				'redirect_url' => self::get_quiz_url( $quiz_id, 'attempt', $current_url ),
			)
		);
	}

	/**
	 * AJAX: Update Student Study Goals.
	 */
	public function ajax_update_study_goals() {
		check_ajax_referer( 'iaq_quiz_nonce', 'nonce' );

		$user_id = get_current_user_id();
		if ( $user_id <= 0 ) {
			wp_send_json_error( array( 'message' => __( 'Authentication required.', 'indianagri-quiz-engine' ) ) );
		}

		$weekly_tests = isset( $_POST['weekly_tests'] ) ? absint( $_POST['weekly_tests'] ) : 5;
		$weekly_qs    = isset( $_POST['weekly_questions'] ) ? absint( $_POST['weekly_questions'] ) : 50;

		$success = IAQ_Study_Streaks::update_user_goals( $user_id, $weekly_tests, $weekly_qs );
		wp_send_json_success( array( 'success' => $success ) );
	}

	/**
	 * AJAX: Fetch Leaderboard Data.
	 */
	public function ajax_get_leaderboard() {
		$scope         = isset( $_POST['scope'] ) ? sanitize_key( $_POST['scope'] ) : 'overall';
		$quiz_id       = isset( $_POST['quiz_id'] ) ? absint( $_POST['quiz_id'] ) : 0;
		$exam_category = isset( $_POST['exam_category'] ) ? sanitize_text_field( $_POST['exam_category'] ) : '';
		$period        = isset( $_POST['period'] ) ? sanitize_key( $_POST['period'] ) : 'all_time';
		$page          = isset( $_POST['page'] ) ? absint( $_POST['page'] ) : 1;

		$data = IAQ_Leaderboard::get_leaderboard(
			array(
				'scope'         => $scope,
				'quiz_id'       => $quiz_id,
				'exam_category' => $exam_category,
				'period'        => $period,
				'page'          => $page,
				'limit'         => 10,
				'current_user'  => get_current_user_id(),
			)
		);

		wp_send_json_success( $data );
	}

	/**
	 * Render reusable Study / Light / Dark Display Mode switcher pill.
	 *
	 * @return string HTML markup.
	 */
	public static function render_display_mode_switcher() {
		static $script_emitted = false;
		ob_start();
		?>
		<div class="iaq-display-mode-group" role="group" aria-label="<?php esc_attr_e( 'Display Mode', 'indianagri-quiz-engine' ); ?>">
			<button type="button" class="iaq-mode-btn" data-iaq-mode-btn="study" title="<?php esc_attr_e( 'Study Mode (Warm Sepia Eye Comfort)', 'indianagri-quiz-engine' ); ?>">
				<svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M2 3h6a4 4 0 0 1 4 4v14a3 3 0 0 0-3-3H2z"/><path d="M22 3h-6a4 4 0 0 0-4 4v14a3 3 0 0 1 3-3h7z"/></svg>
				<span><?php esc_html_e( 'Study', 'indianagri-quiz-engine' ); ?></span>
			</button>
			<button type="button" class="iaq-mode-btn is-active" data-iaq-mode-btn="light" title="<?php esc_attr_e( 'Light Mode', 'indianagri-quiz-engine' ); ?>">
				<svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="4"/><path d="M12 2v2"/><path d="M12 20v2"/><path d="m4.93 4.93 1.41 1.41"/><path d="m17.66 17.66 1.41 1.41"/><path d="M2 12h2"/><path d="M20 12h2"/><path d="m6.34 17.66-1.41 1.41"/><path d="m19.07 4.93-1.41 1.41"/></svg>
				<span><?php esc_html_e( 'Light', 'indianagri-quiz-engine' ); ?></span>
			</button>
			<button type="button" class="iaq-mode-btn" data-iaq-mode-btn="dark" title="<?php esc_attr_e( 'Dark Mode', 'indianagri-quiz-engine' ); ?>">
				<svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 3a6 6 0 0 0 9 9 9 9 0 1 1-9-9Z"/></svg>
				<span><?php esc_html_e( 'Dark', 'indianagri-quiz-engine' ); ?></span>
			</button>
		</div>
		<?php
		if ( ! $script_emitted ) {
			$script_emitted = true;
			?>
			<script>
			(function(){
				try {
					var m = localStorage.getItem('iaq_display_mode') || 'light';
					if (m !== 'study' && m !== 'dark' && m !== 'light') m = 'light';
					document.documentElement.setAttribute('data-iaq-display-mode', m);
				} catch(e) {}
			})();
			</script>
			<?php
		}
		return ob_get_clean();
	}

	/**
	 * Handle redirect for mobile app download requests.
	 * Redirects requests for /mobile-app/ or ?iaq_download_app=1 to the direct APK download asset.
	 */
	public function handle_mobile_app_download_redirect() {
		$uri = isset( $_SERVER['REQUEST_URI'] ) ? esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '';
		$is_mobile_app_slug = ( false !== strpos( $uri, '/mobile-app' ) );
		$is_query_download  = isset( $_GET['iaq_download_app'] );

		if ( $is_mobile_app_slug || $is_query_download ) {
			$download_url = get_option( 'iaq_app_update_url', 'https://github.com/veerta777/IndianAgri-Quiz-Engine-/releases/latest/download/IndianAgriExam.apk' );
			if ( empty( $download_url ) || false !== strpos( $download_url, 'indianagriexam.com/mobile-app' ) ) {
				$download_url = 'https://github.com/veerta777/IndianAgri-Quiz-Engine-/releases/latest/download/IndianAgriExam.apk';
			}
			wp_redirect( $download_url, 302 );
			exit;
		}
	}
}
