<?php
/**
 * Isolated Frontend Shortcode & AJAX Handler for Student Course Learning Portal ([iaq_courses]).
 * Strictly separate from existing Practice Sets, Mock Tests, Dashboard, Quiz Engine, and Subscriptions.
 *
 * @package IndianAgri_Quiz_Engine
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class IAQ_Courses_Frontend {

	/**
	 * Register isolated shortcode and course progress AJAX action.
	 */
	public static function init() {
		add_shortcode( 'iaq_courses', array( __CLASS__, 'render_courses_shortcode' ) );
		add_action( 'wp_ajax_iaq_toggle_course_topic_complete', array( __CLASS__, 'ajax_toggle_topic_complete' ) );
		add_action( 'wp_ajax_iaq_toggle_chapter_bookmark', array( __CLASS__, 'ajax_toggle_chapter_bookmark' ) );
		if ( class_exists( 'IAQ_Courses_Admin' ) ) {
			add_filter( 'safe_style_css', array( 'IAQ_Courses_Admin', 'allow_rich_course_styles' ) );
		}
	}

	/**
	 * Enqueue isolated Course portal CSS/JS strictly when [iaq_courses] renders.
	 */
	public static function enqueue_assets() {
		$css_ver = file_exists( IAQ_PLUGIN_DIR . 'assets/css/courses-frontend.css' )
			? IAQ_VERSION . '.' . filemtime( IAQ_PLUGIN_DIR . 'assets/css/courses-frontend.css' )
			: IAQ_VERSION;
		$js_ver  = file_exists( IAQ_PLUGIN_DIR . 'assets/js/courses-frontend.js' )
			? IAQ_VERSION . '.' . filemtime( IAQ_PLUGIN_DIR . 'assets/js/courses-frontend.js' )
			: IAQ_VERSION;

		if ( function_exists( 'wp_enqueue_style' ) ) {
			// Reuse the plugin's shared Google Fonts handle (Poppins + Devanagari) to avoid duplicate font downloads.
			if ( ! function_exists( 'wp_style_is' ) || ! wp_style_is( 'iaq-google-fonts', 'enqueued' ) ) {
				wp_enqueue_style( 'iaq-poppins-font', 'https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700&display=swap', array(), null );
			}
			wp_enqueue_style( 'iaq-courses-frontend', IAQ_PLUGIN_URL . 'assets/css/courses-frontend.css', array(), $css_ver );
		}
		if ( function_exists( 'wp_enqueue_script' ) ) {
			wp_enqueue_script( 'iaq-courses-frontend', IAQ_PLUGIN_URL . 'assets/js/courses-frontend.js', array( 'jquery' ), $js_ver, true );
			if ( function_exists( 'wp_localize_script' ) ) {
				wp_localize_script(
					'iaq-courses-frontend',
					'iaqCoursesFront',
					array(
						'ajaxUrl' => admin_url( 'admin-ajax.php' ),
						'nonce'   => function_exists( 'wp_create_nonce' ) ? wp_create_nonce( 'iaq_courses_progress_nonce' ) : '',
					)
				);
			}
		}
	}

	/**
	 * Render the [iaq_courses] shortcode.
	 *
	 * @param array $atts Shortcode attributes.
	 * @return string HTML output.
	 */
	public static function render_courses_shortcode( $atts = array() ) {
		self::enqueue_assets();

		// Delegate cleanly to existing quiz shortcode when a student launches a Topic MCQ set or Topic Test.
		if ( isset( $_GET['iaq_quiz_id'] ) && absint( $_GET['iaq_quiz_id'] ) > 0 ) {
			$quiz_id   = absint( $_GET['iaq_quiz_id'] );
			$course_id = isset( $_GET['course_id'] ) ? absint( $_GET['course_id'] ) : 0;
			$topic_id  = isset( $_GET['topic_id'] ) ? absint( $_GET['topic_id'] ) : 0;
			$back_args = array();
			if ( $course_id > 0 && $topic_id > 0 ) {
				$back_args = array(
					'iaq_course_view' => 'topic',
					'course_id'       => $course_id,
					'topic_id'        => $topic_id,
				);
			} elseif ( $course_id > 0 ) {
				$back_args = array(
					'iaq_course_view' => 'course',
					'course_id'       => $course_id,
				);
			}
			$back_url = IAQ_Courses::get_url( ! empty( $back_args['iaq_course_view'] ) ? $back_args['iaq_course_view'] : 'catalog', $back_args );
			$frontend = new IAQ_Frontend();
			$quiz_out = $frontend->render_quiz_shortcode( array( 'id' => $quiz_id ) );

			return '<div class="iaq-crs-quiz-wrapper"><div class="iaq-crs-return-bar"><a href="' . esc_url( $back_url ) . '" class="iaq-crs-btn iaq-crs-btn-outline">&larr; ' . esc_html__( 'Back to Course Topic', 'indianagri-quiz-engine' ) . '</a></div>' . $quiz_out . '</div>';
		}

		$atts = shortcode_atts(
			array(
				'course_id' => 0,
				'view'      => 'catalog',
			),
			$atts,
			'iaq_courses'
		);

		$user_id   = get_current_user_id();
		$view      = isset( $_GET['iaq_course_view'] ) ? sanitize_key( $_GET['iaq_course_view'] ) : sanitize_key( $atts['view'] );
		$course_id = isset( $_GET['course_id'] ) ? absint( $_GET['course_id'] ) : absint( $atts['course_id'] );
		$topic_id  = isset( $_GET['topic_id'] ) ? absint( $_GET['topic_id'] ) : 0;

		if ( $topic_id > 0 ) {
			$view = 'topic';
		} elseif ( $course_id > 0 && 'topic' !== $view ) {
			$view = 'course';
		}

		// Handle non-AJAX POST fallback for toggling completion.
		if ( isset( $_POST['iaq_mark_topic_toggle'] ) && $user_id > 0 && isset( $_POST['topic_id'] ) ) {
			check_admin_referer( 'iaq_course_topic_complete_nonce' );
			$t_id       = absint( $_POST['topic_id'] );
			$mark_state = ! empty( $_POST['completed_state'] );
			IAQ_Courses::mark_topic_completed( $user_id, $t_id, $mark_state );
		}

		$courses    = array();
		$course     = null;
		$curriculum = array( 'semesters' => array(), 'stats' => array() );
		$topic      = null;
		$access     = array( 'allowed' => true, 'code' => 'open', 'reason' => '' );

		if ( 'topic' === $view && $topic_id > 0 ) {
			$topic      = IAQ_Courses::get_topic( $topic_id );
			$course     = $topic ? IAQ_Courses::get_course( (int) $topic->course_id ) : null;
			$curriculum = $course ? IAQ_Courses::get_course_curriculum( (int) $course->id, $user_id, true ) : array( 'semesters' => array(), 'stats' => array() );
			$access     = IAQ_Courses::check_course_access( $user_id, $course, $topic );
			if ( $course && $topic && ! empty( $access['allowed'] ) && $user_id > 0 ) {
				IAQ_Courses::record_topic_access( $user_id, $topic_id );
			}
		} elseif ( 'course' === $view && $course_id > 0 ) {
			$course = IAQ_Courses::get_course( $course_id );
			if ( $course && 'published' === $course->status ) {
				$curriculum = IAQ_Courses::get_course_curriculum( (int) $course->id, $user_id, true );
				$access     = IAQ_Courses::check_course_access( $user_id, $course, null );
			} else {
				$view = 'catalog';
			}
		}

		if ( 'catalog' === $view || empty( $course ) ) {
			$view    = 'catalog';
			$search  = isset( $_GET['crs_search'] ) ? sanitize_text_field( wp_unslash( $_GET['crs_search'] ) ) : '';
			$courses = IAQ_Courses::get_courses( array( 'status' => 'published', 'search' => $search ) );
		}

		ob_start();
		include IAQ_PLUGIN_DIR . 'templates/frontend/courses.php';
		$html = ob_get_clean();

		return class_exists( 'IAQ_Frontend' ) ? IAQ_Frontend::clean_shortcode_html( $html ) : $html;
	}

	/**
	 * AJAX endpoint for toggling student topic completion inside the Course Reader.
	 */
	public static function ajax_toggle_topic_complete() {
		check_ajax_referer( 'iaq_courses_progress_nonce', 'nonce' );

		$user_id = get_current_user_id();
		if ( ! $user_id ) {
			wp_send_json_error( array( 'message' => __( 'Please sign in to save your course progress.', 'indianagri-quiz-engine' ) ), 401 );
		}

		$topic_id  = isset( $_POST['topic_id'] ) ? absint( $_POST['topic_id'] ) : 0;
		$completed = ! empty( $_POST['completed'] );
		$topic     = IAQ_Courses::get_topic( $topic_id );
		$course    = $topic ? IAQ_Courses::get_course( (int) $topic->course_id ) : null;
		$access    = IAQ_Courses::check_course_access( $user_id, $course, $topic );

		if ( empty( $access['allowed'] ) ) {
			wp_send_json_error( array( 'message' => $access['reason'] ), 403 );
		}

		IAQ_Courses::mark_topic_completed( $user_id, $topic_id, $completed );
		$curriculum = IAQ_Courses::get_course_curriculum( (int) $course->id, $user_id, true );

		wp_send_json_success(
			array(
				'is_completed' => $completed,
				'stats'        => $curriculum['stats'],
			)
		);
	}

	/**
	 * AJAX endpoint for toggling student bookmark on a chapter.
	 */
	public static function ajax_toggle_chapter_bookmark() {
		check_ajax_referer( 'iaq_courses_progress_nonce', 'nonce' );

		$user_id = get_current_user_id();
		if ( ! $user_id ) {
			wp_send_json_error( array( 'message' => __( 'Please sign in to bookmark chapters.', 'indianagri-quiz-engine' ) ), 401 );
		}

		$topic_id = isset( $_POST['topic_id'] ) ? absint( $_POST['topic_id'] ) : 0;
		if ( ! $topic_id ) {
			wp_send_json_error( array( 'message' => __( 'Invalid chapter ID.', 'indianagri-quiz-engine' ) ), 400 );
		}

		$is_bm = IAQ_Courses::toggle_chapter_bookmark( $user_id, $topic_id );
		wp_send_json_success( array( 'is_bookmarked' => $is_bm ) );
	}
}
