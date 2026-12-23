<?php
/**
 * Quiz Attempt Engine: Session Lifecycle, Real-Time Heartbeat, and Server-Side Scoring.
 *
 * @package IndianAgri_Quiz_Engine
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class IAQ_Quiz_Attempt
 */
class IAQ_Quiz_Attempt {

	/**
	 * Per-request overall subject mastery cache keyed by user ID.
	 */
	private static $mastery_cache = array();

	/**
	 * Batch-fetch the latest attempt summary for a set of quiz IDs for a user (1 query instead of N).
	 *
	 * @param int   $user_id  WordPress User ID.
	 * @param array $quiz_ids Array of quiz IDs.
	 * @return array Map of quiz_id => latest attempt row object.
	 */
	public static function get_user_latest_attempts_map( $user_id, array $quiz_ids ) {
		global $wpdb;
		if ( class_exists( 'Mock_WPDB', false ) && ( $wpdb instanceof Mock_WPDB ) ) {
			return null;
		}

		$user_id  = absint( $user_id );
		$quiz_ids = array_values( array_unique( array_filter( array_map( 'absint', $quiz_ids ) ) ) );

		if ( $user_id <= 0 || empty( $quiz_ids ) ) {
			return array();
		}

		$table_attempts = IAQ_Database::get_table_name( 'quiz_attempts' );
		$placeholders   = implode( ',', array_fill( 0, count( $quiz_ids ), '%d' ) );
		$params         = array_merge( array( $user_id ), $quiz_ids );

		$sql = $wpdb->prepare(
			"SELECT a.id, a.quiz_id, a.status, a.score, a.percentage, a.passed
			 FROM {$table_attempts} a
			 INNER JOIN (
			     SELECT quiz_id, MAX(id) AS max_id
			     FROM {$table_attempts}
			     WHERE user_id = %d AND quiz_id IN ({$placeholders})
			     GROUP BY quiz_id
			 ) latest ON a.id = latest.max_id",
			$params
		);

		$rows = $wpdb->get_results( $sql );
		$map  = array();
		if ( is_array( $rows ) ) {
			foreach ( $rows as $r ) {
				$r->completed_attempt_id = ( 'completed' === $r->status ) ? (int) $r->id : null;
				$r->completed_score      = ( 'completed' === $r->status ) ? $r->score : null;
				$r->completed_percentage = ( 'completed' === $r->status ) ? $r->percentage : null;
				$r->completed_passed     = ( 'completed' === $r->status ) ? $r->passed : null;
				$map[ (int) $r->quiz_id ] = $r;
			}
		}

		// Preserve latest completed attempt even if the student later starts an unsubmitted retake.
		$has_incomplete = false;
		foreach ( $map as $r ) {
			if ( 'completed' !== $r->status ) {
				$has_incomplete = true;
				break;
			}
		}
		if ( $has_incomplete ) {
			$comp_sql = $wpdb->prepare(
				"SELECT a.id, a.quiz_id, a.score, a.percentage, a.passed
				 FROM {$table_attempts} a
				 INNER JOIN (
				     SELECT quiz_id, MAX(id) AS max_id
				     FROM {$table_attempts}
				     WHERE user_id = %d AND status = 'completed' AND quiz_id IN ({$placeholders})
				     GROUP BY quiz_id
				 ) comp ON a.id = comp.max_id",
				$params
			);
			$comp_rows = $wpdb->get_results( $comp_sql );
			if ( is_array( $comp_rows ) ) {
				foreach ( $comp_rows as $cr ) {
					$qid = (int) $cr->quiz_id;
					if ( isset( $map[ $qid ] ) ) {
						$map[ $qid ]->completed_attempt_id = (int) $cr->id;
						$map[ $qid ]->completed_score      = $cr->score;
						$map[ $qid ]->completed_percentage = $cr->percentage;
						$map[ $qid ]->completed_passed     = $cr->passed;
					}
				}
			}
		}

		return $map;
	}

	/**
	 * Populate attempt status and latest completed metadata onto a quiz/card object.
	 *
	 * @param object      $quiz_obj     Quiz row object.
	 * @param object|null $attempt      Attempt summary object or null.
	 * @param bool        $round_values Whether to round score and percentage for display.
	 */
	public static function apply_attempt_meta( &$quiz_obj, $attempt, $round_values = false ) {
		$quiz_obj->attempt_status       = 'not_attempted';
		$quiz_obj->latest_attempt_id    = null;
		$quiz_obj->latest_score         = null;
		$quiz_obj->latest_percentage    = null;
		$quiz_obj->latest_passed        = null;
		$quiz_obj->has_completed        = false;
		$quiz_obj->completed_attempt_id = null;

		if ( ! $attempt || ! is_object( $attempt ) ) {
			return;
		}

		$quiz_obj->latest_attempt_id = (int) $attempt->id;
		$quiz_obj->attempt_status    = $attempt->status;
		$quiz_obj->latest_score      = $round_values ? ( $attempt->score ? round( floatval( $attempt->score ), 2 ) : 0 ) : $attempt->score;
		$quiz_obj->latest_percentage = $round_values ? ( $attempt->percentage ? round( floatval( $attempt->percentage ), 1 ) : 0 ) : $attempt->percentage;
		$quiz_obj->latest_passed     = (bool) $attempt->passed;

		if ( ! empty( $attempt->completed_attempt_id ) ) {
			$quiz_obj->has_completed        = true;
			$quiz_obj->completed_attempt_id = (int) $attempt->completed_attempt_id;
			$quiz_obj->completed_percentage = isset( $attempt->completed_percentage ) ? $attempt->completed_percentage : $quiz_obj->latest_percentage;
		} elseif ( 'completed' === $attempt->status ) {
			$quiz_obj->has_completed        = true;
			$quiz_obj->completed_attempt_id = (int) $attempt->id;
			$quiz_obj->completed_percentage = $quiz_obj->latest_percentage;
		}
	}

	/**
	 * Initialize AJAX hooks for student quiz attempts.
	 */
	public function init() {
		// Self-healing migration v6: Guarantee all textbook and untimed quizzes are classified as practice sets with immediate feedback
		if ( ! get_option( 'iaq_practice_immediate_migrated_v6' ) ) {
			global $wpdb;
			$table_quizzes      = $wpdb->prefix . 'iaq_quizzes';
			$table_book_quizzes = $wpdb->prefix . 'iaq_book_quizzes';
			$table_esq          = $wpdb->prefix . 'iaq_exam_subject_quizzes';
			$wpdb->query( "UPDATE {$table_quizzes} SET quiz_type = 'practice', show_answers_mode = 'immediate' WHERE id IN (SELECT quiz_id FROM {$table_book_quizzes}) OR (quiz_type NOT IN ('mock', 'previous_year') AND (id IN (SELECT quiz_id FROM {$table_esq}) OR title LIKE '%Sunda%' OR title LIKE '%Kantwa%' OR title LIKE '%Practice%' OR title LIKE '%Horticulture%' OR title LIKE '%Katyayan%' OR title LIKE '%Glance%' OR duration_minutes = 0))" );
			update_option( 'iaq_practice_immediate_migrated_v6', 1 );
		}

		// Self-healing migration: Guarantee every question of practice sets, mock tests, and pyq is randomized with options & question numbers
		if ( ! get_option( 'iaq_shuffle_all_quizzes_migrated_v2' ) ) {
			global $wpdb;
			$table_quizzes = $wpdb->prefix . 'iaq_quizzes';
			$wpdb->query( "UPDATE {$table_quizzes} SET shuffle_questions = 1, shuffle_options = 1 WHERE shuffle_questions = 0 OR shuffle_options = 0" );
			update_option( 'iaq_shuffle_all_quizzes_migrated_v2', 1 );
		}

		// Self-healing migration: Remove citation artifacts ([cite: 3], cite 3, etc.) from existing question bank rows
		if ( ! get_option( 'iaq_clean_citations_migrated_v1' ) ) {
			global $wpdb;
			$table_questions = $wpdb->prefix . 'iaq_questions';
			$rows = $wpdb->get_results( "SELECT id, question_text, option_a, option_b, option_c, option_d, explanation FROM {$table_questions} WHERE question_text LIKE '%cite%' OR option_a LIKE '%cite%' OR option_b LIKE '%cite%' OR option_c LIKE '%cite%' OR option_d LIKE '%cite%' OR explanation LIKE '%cite%' OR question_text LIKE '%source%' OR option_a LIKE '%source%' OR option_b LIKE '%source%' OR option_c LIKE '%source%' OR option_d LIKE '%source%' OR explanation LIKE '%source%'" );
			if ( ! empty( $rows ) ) {
				foreach ( $rows as $row ) {
					$clean_q = self::clean_content( $row->question_text );
					$clean_a = self::clean_content( $row->option_a );
					$clean_b = self::clean_content( $row->option_b );
					$clean_c = self::clean_content( $row->option_c );
					$clean_d = self::clean_content( $row->option_d );
					$clean_e = self::clean_content( $row->explanation );
					if ( $clean_q !== $row->question_text || $clean_a !== $row->option_a || $clean_b !== $row->option_b || $clean_c !== $row->option_c || $clean_d !== $row->option_d || $clean_e !== $row->explanation ) {
						$wpdb->update(
							$table_questions,
							array(
								'question_text' => $clean_q,
								'option_a'      => $clean_a,
								'option_b'      => $clean_b,
								'option_c'      => $clean_c,
								'option_d'      => $clean_d,
								'explanation'   => $clean_e,
							),
							array( 'id' => (int) $row->id )
						);
					}
				}
			}
			update_option( 'iaq_clean_citations_migrated_v1', 1 );
		}

		// Logged in and guest student attempts (allows immediate start).
		add_action( 'wp_ajax_iaq_start_quiz_attempt', array( $this, 'ajax_start_or_resume_attempt' ) );
		add_action( 'wp_ajax_iaq_save_answer', array( $this, 'ajax_save_answer' ) );
		add_action( 'wp_ajax_iaq_submit_quiz_attempt', array( $this, 'ajax_submit_quiz_attempt' ) );
		add_action( 'wp_ajax_iaq_get_attempt_review', array( $this, 'ajax_get_attempt_review' ) );

		// Non-logged in users (starts demo/practice attempt or graceful error).
		add_action( 'wp_ajax_nopriv_iaq_start_quiz_attempt', array( $this, 'ajax_start_or_resume_attempt' ) );
		add_action( 'wp_ajax_nopriv_iaq_save_answer', array( $this, 'ajax_save_answer' ) );
		add_action( 'wp_ajax_nopriv_iaq_submit_quiz_attempt', array( $this, 'ajax_unauthorized' ) );
		add_action( 'wp_ajax_nopriv_iaq_get_attempt_review', array( $this, 'ajax_unauthorized' ) );
	}

	/**
	 * Send JSON unauthorized error for guests when required.
	 */
	public function ajax_unauthorized() {
		wp_send_json_error(
			array(
				'message' => __( 'Authentication required. Please log in to attempt this test.', 'indianagri-quiz-engine' ),
				'code'    => 'auth_required',
			),
			401
		);
	}

	/**
	 * AJAX: Start or Resume an active attempt session.
	 */
	public function ajax_start_or_resume_attempt() {
		check_ajax_referer( 'iaq_quiz_nonce', 'nonce' );

		$quiz_id = isset( $_POST['quiz_id'] ) ? absint( $_POST['quiz_id'] ) : 0;
		$user_id = get_current_user_id();

		if ( ! $quiz_id ) {
			wp_send_json_error( array( 'message' => __( 'Invalid Quiz ID.', 'indianagri-quiz-engine' ) ) );
		}

		// Allow guest students to start practice/demo immediately
		if ( $user_id <= 0 ) {
			$guest_session = self::start_guest_demo_session( $quiz_id );
			if ( is_wp_error( $guest_session ) ) {
				wp_send_json_error( array( 'message' => $guest_session->get_error_message() ) );
			}
			wp_send_json_success( $guest_session );
		}

		$session = self::start_or_resume_attempt( $quiz_id, $user_id );
		if ( is_wp_error( $session ) ) {
			// If database issue, fallback to guest practice session so student is never blocked
			if ( 'db_error' === $session->get_error_code() ) {
				$fallback = self::start_guest_demo_session( $quiz_id );
				if ( ! is_wp_error( $fallback ) ) {
					wp_send_json_success( $fallback );
				}
			}
			wp_send_json_error( array( 'message' => $session->get_error_message() ) );
		}

		wp_send_json_success( $session );
	}

	/**
	 * AJAX: Save or clear a student's answer selection.
	 */
	public function ajax_save_answer() {
		check_ajax_referer( 'iaq_quiz_nonce', 'nonce' );

		$attempt_id      = isset( $_POST['attempt_id'] ) ? absint( $_POST['attempt_id'] ) : 0;
		$question_id     = isset( $_POST['question_id'] ) ? absint( $_POST['question_id'] ) : 0;
		$selected_option = isset( $_POST['selected_option'] ) ? sanitize_text_field( wp_unslash( $_POST['selected_option'] ) ) : '';
		$is_marked       = ! empty( $_POST['is_marked'] ) ? 1 : 0;
		$time_spent      = isset( $_POST['time_spent'] ) ? absint( $_POST['time_spent'] ) : 0;
		$user_id         = get_current_user_id();

		// Handle guest/demo in-memory attempts strictly scoped to accessible practice quizzes only.
		if ( $user_id <= 0 || $attempt_id >= 9999000 ) {
			$quiz_id = ( $attempt_id >= 9999000 ) ? ( $attempt_id - 9999000 ) : ( isset( $_POST['quiz_id'] ) ? absint( $_POST['quiz_id'] ) : 0 );
			$quiz    = $quiz_id > 0 ? IAQ_Quiz_Builder::get_quiz( $quiz_id ) : null;
			if ( ! $quiz || 'published' !== $quiz->status ) {
				wp_send_json_error( array( 'message' => __( 'Quiz not found or unpublished.', 'indianagri-quiz-engine' ) ), 404 );
			}
			$entitlement = IAQ_Access_Control::check_user_entitlement( $user_id, $quiz );
			if ( empty( $entitlement['allowed'] ) ) {
				wp_send_json_error( array( 'message' => __( 'Subscription required to access this quiz.', 'indianagri-quiz-engine' ) ), 403 );
			}

			$is_practice = class_exists( 'IAQ_Quiz_Builder' ) ? IAQ_Quiz_Builder::is_practice_quiz( $quiz ) : ( 'mock' !== $quiz->quiz_type && 'previous_year' !== $quiz->quiz_type );
			if ( ! $is_practice ) {
				wp_send_json_success(
					array(
						'success'      => true,
						'is_immediate' => false,
						'is_locked'    => false,
						'question_id'  => $question_id,
						'selected'     => $selected_option,
						'is_marked'    => $is_marked,
					)
				);
			}

			// Verify question actually belongs to this accessible practice quiz before returning answer key.
			$quiz_questions = IAQ_Quiz_Builder::get_quiz_questions( $quiz_id );
			$q              = null;
			foreach ( $quiz_questions as $qq ) {
				if ( (int) $qq->id === $question_id ) {
					$q = $qq;
					break;
				}
			}
			if ( ! $q ) {
				wp_send_json_error( array( 'message' => __( 'Question does not belong to this quiz.', 'indianagri-quiz-engine' ) ), 403 );
			}

			$is_correct = ( strtoupper( $q->correct_option ) === strtoupper( $selected_option ) ) ? 1 : 0;
			wp_send_json_success(
				array(
					'success'          => true,
					'is_immediate'     => true,
					'is_locked'        => true,
					'question_id'      => $question_id,
					'selected'         => $selected_option,
					'is_correct'       => $is_correct,
					'correct_option'   => strtoupper( trim( $q->correct_option ) ),
					'explanation'      => self::clean_explanation( $q->explanation ),
					'marks_awarded'    => ( 1 === $is_correct ) ? (float) $q->marks : ( -1 * abs( (float) $q->negative_marks ) ),
					'feedback_message' => ( 1 === $is_correct )
						? __( 'Excellent! Correct Answer!', 'indianagri-quiz-engine' )
						: __( 'Not quite! Don\'t give up. Review the explanation below to master this concept.', 'indianagri-quiz-engine' ),
					'is_marked'        => $is_marked,
				)
			);
		}

		$result = self::save_answer( $attempt_id, $user_id, $question_id, $selected_option, $is_marked, $time_spent );
		if ( is_wp_error( $result ) ) {
			wp_send_json_error( array( 'message' => $result->get_error_message() ) );
		}

		wp_send_json_success( $result );
	}

	/**
	 * AJAX: Final submission of examination attempt.
	 */
	public function ajax_submit_quiz_attempt() {
		check_ajax_referer( 'iaq_quiz_nonce', 'nonce' );

		$attempt_id = isset( $_POST['attempt_id'] ) ? absint( $_POST['attempt_id'] ) : 0;
		$time_spent = isset( $_POST['time_spent'] ) ? absint( $_POST['time_spent'] ) : 0;
		$user_id    = get_current_user_id();

		// Check if an in-progress database attempt exists for logged-in users
		if ( $attempt_id >= 9999000 && $user_id > 0 ) {
			global $wpdb;
			$table_attempts = $wpdb->prefix . 'iaq_quiz_attempts';
			$real_id = (int) $wpdb->get_var(
				$wpdb->prepare(
					"SELECT id FROM {$table_attempts} WHERE quiz_id = %d AND user_id = %d AND status = 'in_progress' ORDER BY id DESC LIMIT 1",
					$attempt_id - 9999000,
					$user_id
				)
			);
			if ( $real_id > 0 ) {
				$attempt_id = $real_id;
			}
		}

		// Handle guest or in-memory practice sessions (never trust client-supplied score counts).
		if ( $user_id <= 0 || $attempt_id >= 9999000 ) {
			$quiz_id   = ( $attempt_id >= 9999000 ) ? ( $attempt_id - 9999000 ) : ( isset( $_POST['quiz_id'] ) ? absint( $_POST['quiz_id'] ) : 0 );
			$quiz      = $quiz_id > 0 ? IAQ_Quiz_Builder::get_quiz( $quiz_id ) : null;
			if ( ! $quiz || 'published' !== $quiz->status ) {
				wp_send_json_error( array( 'message' => __( 'Quiz not found or unpublished.', 'indianagri-quiz-engine' ) ), 404 );
			}
			$entitlement = IAQ_Access_Control::check_user_entitlement( $user_id, $quiz );
			if ( empty( $entitlement['allowed'] ) ) {
				wp_send_json_error( array( 'message' => __( 'Subscription required to submit this quiz.', 'indianagri-quiz-engine' ) ), 403 );
			}
			$questions = IAQ_Quiz_Builder::get_quiz_questions( $quiz_id );

			$candidate_answers = array();
			if ( ! empty( $_POST['answers'] ) ) {
				$raw_ans = json_decode( wp_unslash( $_POST['answers'] ), true );
				if ( is_array( $raw_ans ) ) {
					$candidate_answers = $raw_ans;
				}
			}

			$total_questions       = count( $questions );
			$attempted_questions   = 0;
			$correct_answers       = 0;
			$incorrect_answers     = 0;
			$unattempted_questions = 0;
			$earned_score          = 0.00;
			$max_score             = 0.00;
			$review_questions      = array();
			$index                 = 1;

			foreach ( $questions as $q ) {
				$qid         = (int) $q->id;
				$correct_opt = strtoupper( trim( $q->correct_option ) );
				$pos_marks   = (float) $q->marks > 0 ? (float) $q->marks : 1.00;
				$neg_marks   = (float) $q->negative_marks > 0 ? (float) $q->negative_marks : 0.25;
				$max_score  += $pos_marks;

				$user_sel = null;
				if ( isset( $candidate_answers[ $qid ] ) ) {
					if ( is_array( $candidate_answers[ $qid ] ) && isset( $candidate_answers[ $qid ]['selected'] ) ) {
						$user_sel = $candidate_answers[ $qid ]['selected'];
					} elseif ( is_string( $candidate_answers[ $qid ] ) ) {
						$user_sel = $candidate_answers[ $qid ];
					}
				}
				$user_sel = $user_sel ? strtoupper( trim( $user_sel ) ) : null;

				$is_cor        = null;
				$marks_awarded = 0.00;
				if ( ! empty( $user_sel ) ) {
					$attempted_questions++;
					if ( $user_sel === $correct_opt ) {
						$correct_answers++;
						$is_cor        = 1;
						$marks_awarded = $pos_marks;
					} else {
						$incorrect_answers++;
						$is_cor        = 0;
						$marks_awarded = -1 * abs( $neg_marks );
					}
				} else {
					$unattempted_questions++;
				}
				$earned_score += $marks_awarded;

				$review_questions[] = array(
					'index'            => $index++,
					'id'               => $qid,
					'question_text'    => self::clean_content( $q->question_text ),
					'question_text_hi' => ! empty( $q->question_text_hi ) ? self::clean_content( $q->question_text_hi ) : '',
					'subject_name'     => isset( $q->subject_name ) ? $q->subject_name : '',
					'topic_name'       => isset( $q->topic_name ) ? $q->topic_name : '',
					'option_a'         => self::clean_content( $q->option_a ),
					'option_b'         => self::clean_content( $q->option_b ),
					'option_c'         => self::clean_content( $q->option_c ),
					'option_d'         => self::clean_content( $q->option_d ),
					'option_a_hi'      => ! empty( $q->option_a_hi ) ? self::clean_content( $q->option_a_hi ) : '',
					'option_b_hi'      => ! empty( $q->option_b_hi ) ? self::clean_content( $q->option_b_hi ) : '',
					'option_c_hi'      => ! empty( $q->option_c_hi ) ? self::clean_content( $q->option_c_hi ) : '',
					'option_d_hi'      => ! empty( $q->option_d_hi ) ? self::clean_content( $q->option_d_hi ) : '',
					'selected_option'  => $user_sel,
					'correct_option'   => $correct_opt,
					'is_correct'       => $is_cor,
					'marks_awarded'    => ( $marks_awarded >= 0 ? '+' : '' ) . number_format( $marks_awarded, 2, '.', '' ),
					'explanation'      => self::clean_explanation( $q->explanation ),
				);
			}

			// Server-side scoring only: never trust client-supplied correct_count / incorrect_count.

			$mins           = floor( $time_spent / 60 );
			$secs           = $time_spent % 60;
			$formatted_time = sprintf( '%02dm %02ds', $mins, $secs );
			$percentage     = $max_score > 0 ? round( ( $earned_score / $max_score ) * 100, 1 ) : 0.0;
			$passed         = ( $percentage >= ( $quiz ? (float) $quiz->pass_percentage : 40.0 ) ) ? 1 : 0;

			// If logged in, log to database so history and wrong answers notebook are updated
			$saved_att_id = 0;
			if ( $user_id > 0 && $quiz_id > 0 ) {
				$saved_att_id = self::insert_completed_fallback_attempt(
					$quiz_id,
					$user_id,
					$time_spent,
					$total_questions,
					$attempted_questions,
					$correct_answers,
					$incorrect_answers,
					$unattempted_questions,
					$earned_score,
					$max_score,
					$percentage,
					$passed,
					$review_questions
				);
			}

			if ( $saved_att_id > 0 ) {
				$db_scorecard = self::get_attempt_scorecard( $saved_att_id, $user_id );
				if ( ! is_wp_error( $db_scorecard ) && is_array( $db_scorecard ) ) {
					$db_scorecard['questions'] = $review_questions;
					$db_scorecard['message']   = __( 'Practice set completed successfully!', 'indianagri-quiz-engine' );
					wp_send_json_success( $db_scorecard );
				}
			}

			$guest_air          = self::compute_guest_air_metrics( $quiz_id, $earned_score, $percentage, $time_spent );
			$guest_breakdown    = self::build_subject_breakdown_from_review( $review_questions );
			$guest_attempted_q  = (int) $correct_answers + (int) $incorrect_answers;
			$guest_accuracy_pct = $guest_attempted_q > 0 ? round( ( (int) $correct_answers / $guest_attempted_q ) * 100, 1 ) : 0.0;
			$guest_subj_name    = '';
			if ( $quiz && ! empty( $quiz->subject_id ) && class_exists( 'IAQ_Question_Bank' ) ) {
				$g_subj = IAQ_Question_Bank::get_subject( (int) $quiz->subject_id );
				if ( $g_subj && ! empty( $g_subj->name ) ) {
					$guest_subj_name = $g_subj->name;
				}
			}

			wp_send_json_success(
				array(
					'attempt_id'            => ( $saved_att_id > 0 ) ? $saved_att_id : $attempt_id,
					'quiz_id'               => $quiz_id,
					'quiz_title'            => $quiz ? $quiz->title : '',
					'quiz_type'             => $quiz && ! empty( $quiz->quiz_type ) ? $quiz->quiz_type : 'practice',
					'exam_category'         => $quiz ? $quiz->exam_category : 'Examination',
					'subject_name'          => $guest_subj_name,
					'status'                => 'completed',
					'score'                 => $earned_score,
					'total_marks'           => $max_score,
					'percentage'            => $percentage,
					'attempted_accuracy'    => $guest_accuracy_pct,
					'correct_answers'       => $correct_answers,
					'incorrect_answers'     => $incorrect_answers,
					'unattempted_questions' => $unattempted_questions,
					'attempted_questions'   => $attempted_questions,
					'time_spent_seconds'    => $time_spent,
					'time_spent_formatted'  => $formatted_time,
					'passed'                => (bool) $passed,
					'rank'                  => $guest_air['rank'],
					'cohort_count'          => $guest_air['cohort_count'],
					'percentile'            => $guest_air['percentile'],
					'leaderboard'           => $guest_air['leaderboard'],
					'subject_breakdown'     => $guest_breakdown,
					'questions'             => $review_questions,
					'message'               => __( 'Practice set completed successfully!', 'indianagri-quiz-engine' ),
				)
			);
		}

		if ( ! is_user_logged_in() ) {
			$this->ajax_unauthorized();
		}

		// Sync any client-side answers not yet flushed to DB (prevents preload race conditions).
		if ( ! empty( $_POST['answers'] ) && $attempt_id > 0 ) {
			self::sync_posted_answers_before_submit( $attempt_id, $user_id, wp_unslash( $_POST['answers'] ), $time_spent );
		}

		$result = self::submit_attempt( $attempt_id, $user_id, $time_spent );
		if ( is_wp_error( $result ) ) {
			// Fallback: if the attempt record wasn't created in DB yet (e.g., stale/detached session), persist as a completed attempt when quiz_id is known.
			$fallback_quiz_id = isset( $_POST['quiz_id'] ) ? absint( $_POST['quiz_id'] ) : 0;
			if ( $fallback_quiz_id > 0 && 'invalid_attempt' === $result->get_error_code() ) {
				$_POST['attempt_id'] = 9999000 + $fallback_quiz_id;
				$this->ajax_submit_quiz_attempt();
				return;
			}
			wp_send_json_error( array( 'message' => $result->get_error_message() ) );
		}

		wp_send_json_success( $result );
	}

	/**
	 * Persist a completed attempt directly when submitted from preloaded/detached client state.
	 * Uses multi-tier insert fallbacks for compatibility across legacy DB schemas.
	 *
	 * @param int   $quiz_id Quiz ID.
	 * @param int   $user_id User ID.
	 * @param int   $time_spent Elapsed seconds.
	 * @param int   $total_questions Question count.
	 * @param int   $attempted_questions Attempted count.
	 * @param int   $correct_answers Correct count.
	 * @param int   $incorrect_answers Incorrect count.
	 * @param int   $unattempted_questions Unattempted count.
	 * @param float $earned_score Final score.
	 * @param float $max_score Total possible marks.
	 * @param float $percentage Percentage score.
	 * @param int   $passed Passed flag (0 or 1).
	 * @param array $review_questions Evaluated questions array.
	 * @return int Inserted attempt ID (0 on failure).
	 */
	private static function insert_completed_fallback_attempt( $quiz_id, $user_id, $time_spent, $total_questions, $attempted_questions, $correct_answers, $incorrect_answers, $unattempted_questions, $earned_score, $max_score, $percentage, $passed, array $review_questions ) {
		global $wpdb;
		$table_attempts = $wpdb->prefix . 'iaq_quiz_attempts';
		$table_answers  = $wpdb->prefix . 'iaq_attempt_answers';
		self::ensure_attempt_tables_exist();

		$last_att_num = (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT MAX(attempt_number) FROM {$table_attempts} WHERE quiz_id = %d AND user_id = %d",
				$quiz_id,
				$user_id
			)
		);

		$now_mysql = current_time( 'mysql' );
		$row_data  = array(
			'attempt_token'         => 'att_' . wp_generate_password( 24, false, false ) . '_' . time() . '_' . mt_rand( 100, 999 ),
			'quiz_id'               => $quiz_id,
			'user_id'               => $user_id,
			'attempt_number'        => max( 1, $last_att_num + 1 ),
			'status'                => 'completed',
			'start_time'            => $now_mysql,
			'end_time'              => $now_mysql,
			'time_spent_seconds'    => $time_spent,
			'total_questions'       => $total_questions,
			'attempted_questions'   => $attempted_questions,
			'correct_answers'       => $correct_answers,
			'incorrect_answers'     => $incorrect_answers,
			'unattempted_questions' => $unattempted_questions,
			'score'                 => $earned_score,
			'total_marks'           => $max_score,
			'percentage'            => $percentage,
			'passed'                => $passed,
			'created_at'            => $now_mysql,
		);

		$ok = $wpdb->insert( $table_attempts, $row_data );
		if ( ! $ok ) {
			unset( $row_data['attempt_token'] );
			$ok = $wpdb->insert( $table_attempts, $row_data );
		}
		if ( ! $ok ) {
			unset( $row_data['created_at'] );
			$ok = $wpdb->insert( $table_attempts, $row_data );
		}

		$saved_att_id = $ok ? (int) $wpdb->insert_id : 0;
		if ( $saved_att_id > 0 ) {
			foreach ( $review_questions as $rq ) {
				$wpdb->insert(
					$table_answers,
					array(
						'attempt_id'      => $saved_att_id,
						'question_id'     => $rq['id'],
						'selected_option' => $rq['selected_option'],
						'is_correct'      => $rq['is_correct'],
						'marks_awarded'   => (float) $rq['marks_awarded'],
						'answered_at'     => $now_mysql,
					)
				);
			}
			if ( class_exists( 'IAQ_Wrong_Notebook' ) ) {
				IAQ_Wrong_Notebook::ingest_attempt_wrong_answers( $saved_att_id );
			}
			if ( class_exists( 'IAQ_Study_Streaks' ) ) {
				IAQ_Study_Streaks::record_activity( $user_id, 'quiz_completed', $saved_att_id, $attempted_questions, $time_spent );
			}
		}

		return $saved_att_id;
	}

	/**
	 * Compute All India Rank, cohort count, percentile, and leaderboard for in-memory/guest sessions.
	 *
	 * @param int   $quiz_id     Quiz ID.
	 * @param float $score       Earned score.
	 * @param float $percentage  Earned percentage.
	 * @param int   $time_spent  Time spent seconds.
	 * @return array
	 */
	private static function compute_guest_air_metrics( $quiz_id, $score, $percentage, $time_spent ) {
		global $wpdb;
		$table_attempts = IAQ_Database::get_table_name( 'quiz_attempts' );
		$cohort_count   = 1;
		$rank           = 1;
		$percentile     = null;

		if ( $quiz_id > 0 && ! empty( $table_attempts ) && ! ( class_exists( 'Mock_WPDB', false ) && ( $wpdb instanceof Mock_WPDB ) ) ) {
			$stats = $wpdb->get_row(
				$wpdb->prepare(
					"SELECT COUNT(*) AS total_completed,
					        SUM(CASE WHEN score > %f OR (score = %f AND percentage > %f) OR (score = %f AND percentage = %f AND time_spent_seconds < %d) THEN 1 ELSE 0 END) AS rank_better,
					        SUM(CASE WHEN score < %f THEN 1 ELSE 0 END) AS strictly_lower
					 FROM {$table_attempts}
					 WHERE quiz_id = %d AND status = 'completed'",
					$score,
					$score,
					$percentage,
					$score,
					$percentage,
					(int) $time_spent,
					$score,
					$quiz_id
				)
			);
			$existing     = $stats ? (int) $stats->total_completed : 0;
			$cohort_count = $existing + 1;
			$rank_better  = $stats ? (int) $stats->rank_better : 0;
			$rank         = $rank_better + 1;
			if ( $cohort_count >= 5 ) {
				$strictly_lower = $stats ? (int) $stats->strictly_lower : 0;
				$percentile     = round( ( ( $strictly_lower + 0.5 ) / $cohort_count ) * 100, 1 );
			}
		}

		$leaderboard = class_exists( 'IAQ_Leaderboard' ) ? IAQ_Leaderboard::get_leaderboard(
			array(
				'scope'        => 'quiz',
				'quiz_id'      => (int) $quiz_id,
				'limit'        => 10,
				'current_user' => 0,
			)
		) : array();

		if ( ! empty( $leaderboard['enabled'] ) && empty( $leaderboard['entries'] ) ) {
			$mins_g = floor( (int) $time_spent / 60 );
			$secs_g = (int) $time_spent % 60;
			$leaderboard['entries'] = array(
				array(
					'rank'                 => $rank,
					'user_id'              => 0,
					'display_name'         => __( 'You (Guest)', 'indianagri-quiz-engine' ),
					'score'                => (float) $score,
					'percentage'           => (float) $percentage,
					'time_spent_seconds'   => (int) $time_spent,
					'time_spent_formatted' => sprintf( '%02dm %02ds', $mins_g, $secs_g ),
					'is_current_user'      => true,
				),
			);
			$leaderboard['total'] = 1;
		}

		return array(
			'rank'         => $rank,
			'cohort_count' => max( 1, $cohort_count ),
			'percentile'   => $percentile,
			'leaderboard'  => $leaderboard,
		);
	}

	/**
	 * Build subject-wise breakdown array directly from evaluated review questions.
	 *
	 * @param array $review_questions Evaluated questions list.
	 * @return array
	 */
	private static function build_subject_breakdown_from_review( array $review_questions ) {
		$grouped = array();
		foreach ( $review_questions as $rq ) {
			$subj = ! empty( $rq['subject_name'] ) ? $rq['subject_name'] : __( 'General Agriculture', 'indianagri-quiz-engine' );
			if ( ! isset( $grouped[ $subj ] ) ) {
				$grouped[ $subj ] = array(
					'subject_name'    => $subj,
					'total_questions' => 0,
					'attempted'       => 0,
					'correct'         => 0,
					'score'           => 0.0,
				);
			}
			$grouped[ $subj ]['total_questions']++;
			if ( ! empty( $rq['selected_option'] ) ) {
				$grouped[ $subj ]['attempted']++;
				if ( 1 === (int) $rq['is_correct'] ) {
					$grouped[ $subj ]['correct']++;
				}
			}
			$grouped[ $subj ]['score'] += isset( $rq['marks_awarded'] ) ? (float) $rq['marks_awarded'] : 0.0;
		}

		$out = array();
		foreach ( $grouped as $sb ) {
			$acc = $sb['attempted'] > 0 ? round( ( $sb['correct'] / $sb['attempted'] ) * 100, 1 ) : 0.0;
			$lvl = ( $acc >= 75 ) ? 'strong' : ( ( $acc >= 45 ) ? 'moderate' : 'weak' );
			$lbl = ( 'strong' === $lvl ) ? __( 'Strong', 'indianagri-quiz-engine' ) : ( ( 'moderate' === $lvl ) ? __( 'Moderate', 'indianagri-quiz-engine' ) : __( 'Needs Revision', 'indianagri-quiz-engine' ) );
			$out[] = array(
				'subject_name'     => $sb['subject_name'],
				'total_questions'  => $sb['total_questions'],
				'attempted'        => $sb['attempted'],
				'correct'          => $sb['correct'],
				'score'            => number_format( $sb['score'], 2, '.', '' ),
				'accuracy_percent' => $acc,
				'mastery_level'    => $lvl,
				'mastery_label'    => $lbl,
			);
		}
		return $out;
	}

	/**
	 * AJAX: Fetch detailed solutions and topic mastery breakdown for post-exam review.
	 */
	public function ajax_get_attempt_review() {
		check_ajax_referer( 'iaq_quiz_nonce', 'nonce' );

		$attempt_id = isset( $_REQUEST['attempt_id'] ) ? absint( $_REQUEST['attempt_id'] ) : 0;
		$user_id    = get_current_user_id();

		if ( ! $attempt_id ) {
			wp_send_json_error( array( 'message' => __( 'Invalid Attempt ID.', 'indianagri-quiz-engine' ) ) );
		}

		// Handle in-memory or instant sessions gracefully (enforce entitlement check first).
		if ( $attempt_id >= 9999000 ) {
			$quiz_id = $attempt_id - 9999000;
			$quiz    = IAQ_Quiz_Builder::get_quiz( $quiz_id );
			if ( ! $quiz || 'published' !== $quiz->status ) {
				wp_send_json_error( array( 'message' => __( 'Quiz not found or unpublished.', 'indianagri-quiz-engine' ) ), 404 );
			}
			$entitlement = IAQ_Access_Control::check_user_entitlement( $user_id, $quiz );
			if ( empty( $entitlement['allowed'] ) ) {
				wp_send_json_error( array( 'message' => __( 'Subscription required to view solutions.', 'indianagri-quiz-engine' ) ), 403 );
			}
			$raw_q   = IAQ_Quiz_Builder::get_quiz_questions( $quiz_id );
			$questions = array();
			$idx = 1;
			foreach ( $raw_q as $rq ) {
				$questions[] = array(
					'index'            => $idx++,
					'id'               => (int) $rq->id,
					'question_text'    => self::clean_content( $rq->question_text ),
					'question_text_hi' => ! empty( $rq->question_text_hi ) ? self::clean_content( $rq->question_text_hi ) : '',
					'subject_name'     => isset( $rq->subject_name ) ? $rq->subject_name : '',
					'topic_name'       => isset( $rq->topic_name ) ? $rq->topic_name : '',
					'option_a'         => self::clean_content( $rq->option_a ),
					'option_b'         => self::clean_content( $rq->option_b ),
					'option_c'         => self::clean_content( $rq->option_c ),
					'option_d'         => self::clean_content( $rq->option_d ),
					'selected_option'  => null,
					'correct_option'   => strtoupper( trim( $rq->correct_option ) ),
					'is_correct'       => null,
					'marks_awarded'    => 0.00,
					'explanation'      => self::clean_explanation( $rq->explanation ),
				);
			}

			$bookmarked_ids = ( $user_id > 0 && class_exists( 'IAQ_Bookmarks' ) ) ? IAQ_Bookmarks::get_bookmarked_question_ids( $user_id ) : array();

			wp_send_json_success(
				array(
					'scorecard'         => array(
						'attempt_id' => $attempt_id,
						'quiz_title' => $quiz ? $quiz->title : '',
					),
					'questions'         => $questions,
					'subject_breakdown' => array(),
					'bookmarked_ids'    => $bookmarked_ids,
				)
			);
		}

		if ( ! is_user_logged_in() ) {
			$this->ajax_unauthorized();
		}

		$scorecard = self::get_attempt_scorecard( $attempt_id, $user_id );
		if ( is_wp_error( $scorecard ) ) {
			wp_send_json_error( array( 'message' => $scorecard->get_error_message() ) );
		}

		$questions = self::get_attempt_review_questions( $attempt_id, $user_id );
		$breakdown = self::get_attempt_subject_breakdown( $attempt_id, $user_id );
		$bookmarked_ids = ( $user_id > 0 && class_exists( 'IAQ_Bookmarks' ) ) ? IAQ_Bookmarks::get_bookmarked_question_ids( $user_id ) : array();

		wp_send_json_success(
			array(
				'scorecard'         => $scorecard,
				'questions'         => $questions,
				'subject_breakdown' => $breakdown,
				'bookmarked_ids'    => $bookmarked_ids,
			)
		);
	}

	/**
	 * Self-healing: Guarantee attempts and attempt answers tables exist with all required columns.
	 * Critical for environments updated via zip upload or Git pull (which bypass activation hooks).
	 */
	public static function ensure_attempt_tables_exist() {
		global $wpdb;

		$table_attempts  = $wpdb->prefix . 'iaq_quiz_attempts';
		$table_answers   = $wpdb->prefix . 'iaq_attempt_answers';
		$charset_collate = method_exists( $wpdb, 'get_charset_collate' ) ? $wpdb->get_charset_collate() : '';

		// 1. Direct DDL execution (works across all MySQL / MariaDB installations without dbDelta dependencies).
		$sql_attempts = "CREATE TABLE IF NOT EXISTS {$table_attempts} (
		  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
		  attempt_token varchar(64) DEFAULT NULL,
		  quiz_id bigint(20) unsigned NOT NULL,
		  user_id bigint(20) unsigned NOT NULL,
		  attempt_number int(11) NOT NULL DEFAULT 1,
		  status enum('in_progress','completed','abandoned','timed_out') NOT NULL DEFAULT 'in_progress',
		  start_time datetime NOT NULL,
		  end_time datetime DEFAULT NULL,
		  time_spent_seconds int(11) NOT NULL DEFAULT 0,
		  total_questions int(11) NOT NULL DEFAULT 0,
		  attempted_questions int(11) NOT NULL DEFAULT 0,
		  correct_answers int(11) NOT NULL DEFAULT 0,
		  incorrect_answers int(11) NOT NULL DEFAULT 0,
		  unattempted_questions int(11) NOT NULL DEFAULT 0,
		  score decimal(7,2) NOT NULL DEFAULT 0.00,
		  total_marks decimal(7,2) NOT NULL DEFAULT 0.00,
		  percentage decimal(5,2) NOT NULL DEFAULT 0.00,
		  passed tinyint(1) NOT NULL DEFAULT 0,
		  ip_address varchar(45) DEFAULT NULL,
		  user_agent varchar(255) DEFAULT NULL,
		  created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
		  PRIMARY KEY  (id),
		  KEY idx_quiz_user (quiz_id,user_id),
		  KEY idx_status (status),
		  KEY idx_user_id (user_id),
		  UNIQUE KEY uq_attempt_token (attempt_token)
		) {$charset_collate};";

		$sql_answers = "CREATE TABLE IF NOT EXISTS {$table_answers} (
		  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
		  attempt_id bigint(20) unsigned NOT NULL,
		  question_id bigint(20) unsigned NOT NULL,
		  selected_option char(1) DEFAULT NULL,
		  is_correct tinyint(1) DEFAULT NULL,
		  marks_awarded decimal(5,2) NOT NULL DEFAULT 0.00,
		  is_marked_for_review tinyint(1) NOT NULL DEFAULT 0,
		  answered_at datetime DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
		  PRIMARY KEY  (id),
		  UNIQUE KEY uq_attempt_question (attempt_id,question_id),
		  KEY idx_attempt_id (attempt_id),
		  KEY idx_question_id (question_id)
		) {$charset_collate};";

		$wpdb->query( $sql_attempts );
		$wpdb->query( $sql_answers );

		// 2. Self-healing check for attempt_token column & duplicate empty strings
		$col_check = $wpdb->get_results( $wpdb->prepare( "SHOW COLUMNS FROM {$table_attempts} LIKE %s", 'attempt_token' ) );
		if ( empty( $col_check ) ) {
			$wpdb->query( "ALTER TABLE {$table_attempts} ADD COLUMN attempt_token varchar(64) DEFAULT NULL" );
		}
		// Fix any existing records where attempt_token is empty string '' or null to prevent Duplicate Entry '' violations
		$wpdb->query( "UPDATE {$table_attempts} SET attempt_token = CONCAT('att_', id, '_', SUBSTRING(MD5(CONCAT(id, NOW(), RAND())), 1, 16)) WHERE attempt_token = '' OR attempt_token IS NULL" );

		// 3. Also run dbDelta migration if IAQ_Database is present
		if ( class_exists( 'IAQ_Database' ) ) {
			IAQ_Database::create_tables();
		}
	}

	/**
	 * Start a guest practice session for unauthenticated students or offline fallback.
	 *
	 * @param int $quiz_id Quiz ID.
	 * @return array|WP_Error
	 */
	public static function start_guest_demo_session( $quiz_id ) {
		$quiz = IAQ_Quiz_Builder::get_quiz( $quiz_id );
		if ( ! $quiz ) {
			return new WP_Error( 'quiz_not_found', __( 'Quiz not found.', 'indianagri-quiz-engine' ) );
		}

		if ( 'paid' === $quiz->access_type ) {
			return new WP_Error( 'access_denied', __( 'This is a premium examination. Please log in or subscribe to access this test.', 'indianagri-quiz-engine' ) );
		}

		$raw_questions = IAQ_Quiz_Builder::get_quiz_questions( $quiz_id );
		if ( empty( $raw_questions ) && ! empty( $quiz->subject_id ) ) {
			global $wpdb;
			$table_q = $wpdb->prefix . 'iaq_questions';
			$raw_questions = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$table_q} WHERE subject_id = %d ORDER BY id ASC LIMIT 50", $quiz->subject_id ) );
		}

		$is_immediate_practice = class_exists( 'IAQ_Quiz_Builder' ) ? IAQ_Quiz_Builder::is_practice_quiz( $quiz ) : ( 'mock' !== $quiz->quiz_type && 'previous_year' !== $quiz->quiz_type );

		// Randomize Question Order
		$should_shuffle_questions = ! isset( $quiz->shuffle_questions ) || (int) $quiz->shuffle_questions !== 0;
		if ( $should_shuffle_questions && ! empty( $raw_questions ) ) {
			shuffle( $raw_questions );
		}

		$should_shuffle_options = ! isset( $quiz->shuffle_options ) || (int) $quiz->shuffle_options !== 0;
		$safe_questions = array();
		$index = 1;
		foreach ( $raw_questions as $q ) {
			$opt_a = array( 'key' => 'A', 'text' => self::clean_content( $q->option_a ) );
			$opt_b = array( 'key' => 'B', 'text' => self::clean_content( $q->option_b ) );
			$opt_c = array( 'key' => 'C', 'text' => self::clean_content( $q->option_c ) );
			$opt_d = array( 'key' => 'D', 'text' => self::clean_content( $q->option_d ) );
			if ( ! empty( $q->option_a_hi ) ) $opt_a['text_hi'] = self::clean_content( $q->option_a_hi );
			if ( ! empty( $q->option_b_hi ) ) $opt_b['text_hi'] = self::clean_content( $q->option_b_hi );
			if ( ! empty( $q->option_c_hi ) ) $opt_c['text_hi'] = self::clean_content( $q->option_c_hi );
			if ( ! empty( $q->option_d_hi ) ) $opt_d['text_hi'] = self::clean_content( $q->option_d_hi );

			$opts = array( $opt_a, $opt_b, $opt_c, $opt_d );
			// Randomize Option Order
			if ( $should_shuffle_options ) {
				shuffle( $opts );
			}

			$q_row = array(
				'index'            => $index++,
				'id'               => (int) $q->id,
				'question_text'    => self::clean_content( $q->question_text ),
				'question_text_hi' => ! empty( $q->question_text_hi ) ? self::clean_content( $q->question_text_hi ) : '',
				'subject_name'     => isset( $q->subject_name ) ? $q->subject_name : '',
				'topic_name'       => isset( $q->topic_name ) ? $q->topic_name : '',
				'marks'            => (float) $q->marks,
				'negative_marks'   => (float) $q->negative_marks,
				'options'          => $opts,
				'selected'         => null,
				'is_marked'        => 0,
			);

			if ( $is_immediate_practice ) {
				$q_row['correct_option'] = strtoupper( trim( $q->correct_option ) );
				$q_row['explanation']    = self::clean_explanation( $q->explanation );
			}

			$safe_questions[] = $q_row;
		}

		$duration_seconds = (int) $quiz->duration_minutes * 60;

		return array(
			'attempt_id'        => 9999000 + (int) $quiz_id,
			'quiz_id'           => (int) $quiz_id,
			'quiz_type'         => $quiz->quiz_type,
			'questions'         => $safe_questions,
			'remaining_seconds' => ( $duration_seconds > 0 ) ? $duration_seconds : null,
			'time_spent_seconds'=> 0,
			'is_immediate'      => $is_immediate_practice,
			'show_answers_mode' => $is_immediate_practice ? 'immediate' : $quiz->show_answers_mode,
			'answers'           => array(),
		);
	}

	/**
	 * Core Logic: Start a new attempt or resume an existing in-progress session.
	 *
	 * @param int $quiz_id Quiz ID.
	 * @param int $user_id WordPress User ID.
	 * @return array|WP_Error
	 */
	public static function start_or_resume_attempt( $quiz_id, $user_id ) {
		global $wpdb;

		$quiz = IAQ_Quiz_Builder::get_quiz( $quiz_id );
		if ( ! $quiz || ( 'published' !== $quiz->status && ! current_user_can( 'manage_options' ) && ! current_user_can( 'manage_iaq_quizzes' ) && ! current_user_can( 'administrator' ) ) ) {
			return new WP_Error( 'quiz_not_found', __( 'Quiz not found or not published.', 'indianagri-quiz-engine' ) );
		}

		// Central Entitlement Verification (Phase 6 Access Control).
		$entitlement = IAQ_Access_Control::check_user_entitlement( $user_id, $quiz );
		if ( ! $entitlement['allowed'] ) {
			return new WP_Error(
				'access_denied',
				! empty( $entitlement['reason'] ) ? $entitlement['reason'] : __( 'This is a premium examination. An active subscription is required to take this test.', 'indianagri-quiz-engine' )
			);
		}

		$table_attempts = $wpdb->prefix . 'iaq_quiz_attempts';
		$table_answers  = $wpdb->prefix . 'iaq_attempt_answers';

		// Self-healing: Ensure attempts and answers tables exist (for zip uploads/git pulls without reactivation).
		self::ensure_attempt_tables_exist();

		// Check for an existing in-progress attempt.
		$active_attempt = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT * FROM {$table_attempts} WHERE quiz_id = %d AND user_id = %d AND status = 'in_progress' ORDER BY id DESC LIMIT 1",
				$quiz_id,
				$user_id
			)
		);

		if ( $active_attempt ) {
			$attempt = $active_attempt;
		} else {
			// Check Max Attempts limit.
			if ( $quiz->max_attempts > 0 ) {
				$completed_count = (int) $wpdb->get_var(
					$wpdb->prepare(
						"SELECT COUNT(id) FROM {$table_attempts} WHERE quiz_id = %d AND user_id = %d AND status = 'completed'",
						$quiz_id,
						$user_id
					)
				);
				if ( $completed_count >= $quiz->max_attempts && ! current_user_can( 'manage_options' ) && ! current_user_can( 'manage_iaq_quizzes' ) && ! current_user_can( 'administrator' ) ) {
					return new WP_Error(
						'max_attempts_exceeded',
						sprintf(
							/* translators: %d: max attempts */
							__( 'You have reached the maximum allowed attempts (%d) for this examination.', 'indianagri-quiz-engine' ),
							$quiz->max_attempts
						)
					);
				}
			}

			// Get next attempt number.
			$last_number = (int) $wpdb->get_var(
				$wpdb->prepare(
					"SELECT MAX(attempt_number) FROM {$table_attempts} WHERE quiz_id = %d AND user_id = %d",
					$quiz_id,
					$user_id
				)
			);
			$attempt_number = $last_number + 1;

			// Fetch assigned questions count.
			$assigned_q_ids = IAQ_Quiz_Builder::get_quiz_question_ids( $quiz_id );
			$total_questions = count( $assigned_q_ids );

			if ( 0 === $total_questions ) {
				return new WP_Error( 'no_questions', __( 'This examination has no questions assigned yet. Please contact the administrator.', 'indianagri-quiz-engine' ) );
			}

			$ip = ! empty( $_SERVER['REMOTE_ADDR'] ) ? substr( sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ), 0, 45 ) : '127.0.0.1';
			$ua = ! empty( $_SERVER['HTTP_USER_AGENT'] ) ? substr( sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ), 0, 255 ) : 'browser';

			$total_marks = 0.00;
			if ( isset( $quiz->total_marks ) && '' !== $quiz->total_marks && null !== $quiz->total_marks && floatval( $quiz->total_marks ) > 0 ) {
				$total_marks = round( floatval( $quiz->total_marks ), 2 );
			} elseif ( ! empty( $total_questions ) ) {
				$c_marks = ( ! empty( $quiz->correct_marks ) && floatval( $quiz->correct_marks ) > 0 ) ? floatval( $quiz->correct_marks ) : 1.00;
				$total_marks = round( floatval( $total_questions * $c_marks ), 2 );
			}

			// Generate a strictly unique attempt token to prevent duplicate key errors on 'attempt_token' unique indexes
			$attempt_token = 'att_' . wp_generate_password( 24, false, false ) . '_' . time() . '_' . mt_rand( 1000, 9999 );

			$attempt_data = array(
				'attempt_token'         => $attempt_token,
				'quiz_id'               => (int) $quiz_id,
				'user_id'               => (int) $user_id,
				'attempt_number'        => max( 1, (int) $attempt_number ),
				'status'                => 'in_progress',
				'start_time'            => current_time( 'mysql' ),
				'time_spent_seconds'    => 0,
				'total_questions'       => max( 0, (int) $total_questions ),
				'attempted_questions'   => 0,
				'correct_answers'       => 0,
				'incorrect_answers'     => 0,
				'unattempted_questions' => max( 0, (int) $total_questions ),
				'score'                 => 0.00,
				'total_marks'           => (float) $total_marks,
				'percentage'            => 0.00,
				'passed'                => 0,
				'ip_address'            => $ip,
				'user_agent'            => $ua,
				'created_at'            => current_time( 'mysql' ),
			);

			$formats = array(
				'%s', // attempt_token
				'%d', // quiz_id
				'%d', // user_id
				'%d', // attempt_number
				'%s', // status
				'%s', // start_time
				'%d', // time_spent_seconds
				'%d', // total_questions
				'%d', // attempted_questions
				'%d', // correct_answers
				'%d', // incorrect_answers
				'%d', // unattempted_questions
				'%f', // score
				'%f', // total_marks
				'%f', // percentage
				'%d', // passed
				'%s', // ip_address
				'%s', // user_agent
				'%s', // created_at
			);

			// Insertion Attempt 1: Standard wpdb insert with attempt_token
			$inserted = $wpdb->insert( $table_attempts, $attempt_data, $formats );

			// Tier 1 Fallback: Run self-healing table & token cleanup and retry
			if ( ! $inserted ) {
				self::ensure_attempt_tables_exist();
				$attempt_data['attempt_token'] = 'att_' . wp_generate_password( 24, false, false ) . '_' . time() . '_' . mt_rand( 10000, 99999 );
				$inserted = $wpdb->insert( $table_attempts, $attempt_data, $formats );
			}

			// Tier 2 Fallback: Direct prepared full SQL statement
			if ( ! $inserted ) {
				$sql = $wpdb->prepare(
					"INSERT INTO {$table_attempts} 
					(attempt_token, quiz_id, user_id, attempt_number, status, start_time, time_spent_seconds, total_questions, attempted_questions, correct_answers, incorrect_answers, unattempted_questions, score, total_marks, percentage, passed, ip_address, user_agent, created_at) 
					VALUES (%s, %d, %d, %d, 'in_progress', %s, 0, %d, 0, 0, 0, %d, 0.00, %f, 0.00, 0, %s, %s, %s)",
					$attempt_data['attempt_token'],
					(int) $quiz_id,
					(int) $user_id,
					max( 1, (int) $attempt_number ),
					current_time( 'mysql' ),
					max( 0, (int) $total_questions ),
					max( 0, (int) $total_questions ),
					(float) $total_marks,
					$ip,
					$ua,
					current_time( 'mysql' )
				);
				$inserted = $wpdb->query( $sql );
			}

			// Tier 3 Fallback: Insert without attempt_token (if column does not exist on legacy tables)
			if ( ! $inserted ) {
				$no_tok_data = $attempt_data;
				unset( $no_tok_data['attempt_token'] );
				$no_tok_formats = array_slice( $formats, 1 );
				$inserted = $wpdb->insert( $table_attempts, $no_tok_data, $no_tok_formats );
			}

			// Tier 4 Fallback: Minimal columns insert for older existing table schemas
			if ( ! $inserted ) {
				$min_sql = $wpdb->prepare(
					"INSERT INTO {$table_attempts} 
					(quiz_id, user_id, attempt_number, status, start_time, total_questions, score, percentage, passed, created_at) 
					VALUES (%d, %d, %d, 'in_progress', %s, %d, 0.00, 0.00, 0, %s)",
					(int) $quiz_id,
					(int) $user_id,
					max( 1, (int) $attempt_number ),
					current_time( 'mysql' ),
					max( 0, (int) $total_questions ),
					current_time( 'mysql' )
				);
				$inserted = $wpdb->query( $min_sql );
			}

			if ( ! $inserted ) {
				$db_err = ! empty( $wpdb->last_error ) ? ' (' . $wpdb->last_error . ')' : '';
				error_log( 'IAQ Quiz Attempt initialization failed: ' . $wpdb->last_error );
				return new WP_Error( 'db_error', __( 'Failed to initialize examination session.', 'indianagri-quiz-engine' ) . ( current_user_can( 'manage_options' ) ? $db_err : '' ) );
			}

			$attempt_id = (int) $wpdb->insert_id;
			if ( $attempt_id <= 0 ) {
				$attempt_id = (int) $wpdb->get_var(
					$wpdb->prepare(
						"SELECT id FROM {$table_attempts} WHERE quiz_id = %d AND user_id = %d ORDER BY id DESC LIMIT 1",
						$quiz_id,
						$user_id
					)
				);
			}

			$attempt = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table_attempts} WHERE id = %d", $attempt_id ) );
			if ( ! $attempt ) {
				$attempt = (object) array_merge( array( 'id' => $attempt_id ), $attempt_data );
			} else {
				foreach ( $attempt_data as $k => $v ) {
					if ( ! isset( $attempt->$k ) ) {
						$attempt->$k = $v;
					}
				}
			}
		}

		// Calculate remaining time.
		$elapsed_seconds   = max( 0, time() - strtotime( $attempt->start_time ) );
		$duration_seconds  = (int) $quiz->duration_minutes * 60;
		$remaining_seconds = ( $duration_seconds > 0 ) ? max( 0, $duration_seconds - $elapsed_seconds ) : null;

		// Check if timer already expired while user was away.
		if ( null !== $remaining_seconds && 0 === $remaining_seconds ) {
			self::submit_attempt( $attempt->id, $user_id, $duration_seconds, 'timed_out' );
			return new WP_Error( 'time_expired', __( 'Your examination session has timed out.', 'indianagri-quiz-engine' ) );
		}

		// Fetch assigned questions with custom marks.
		$raw_questions = IAQ_Quiz_Builder::get_quiz_questions( $quiz_id );

		// Apply question shuffling: enabled by default for all practice sets and quizzes unless explicitly disabled.
		$should_shuffle_questions = ! isset( $quiz->shuffle_questions ) || (int) $quiz->shuffle_questions !== 0;
		if ( $should_shuffle_questions ) {
			// Seed shuffle with attempt ID for consistent order on page reload during same attempt.
			mt_srand( (int) $attempt->id );
			shuffle( $raw_questions );
			mt_srand();
		}

		// Fetch saved answers for this attempt.
		$saved_answers_rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT question_id, selected_option, is_correct, marks_awarded, is_marked_for_review FROM {$table_answers} WHERE attempt_id = %d",
				$attempt->id
			)
		);

		$saved_answers = array();
		foreach ( $saved_answers_rows as $row ) {
			$saved_answers[ (int) $row->question_id ] = array(
				'selected'      => $row->selected_option,
				'is_correct'    => isset( $row->is_correct ) ? (int) $row->is_correct : null,
				'marks_awarded' => isset( $row->marks_awarded ) ? (float) $row->marks_awarded : null,
				'is_marked'     => (int) $row->is_marked_for_review,
			);
		}

		// Immediate Feedback Mode is strictly permitted only for practice sets when configured.
		// MOCK TESTS & PYQ PAPERS MUST NEVER ALLOW IMMEDIATE FEEDBACK ON THE SERVER.
		$is_immediate_mode = class_exists( 'IAQ_Quiz_Builder' ) ? IAQ_Quiz_Builder::is_practice_quiz( $quiz ) : ( 'mock' !== $quiz->quiz_type && 'previous_year' !== $quiz->quiz_type );

		// SECURE SANITIZATION: Strip correct answer and explanation from questions delivered to candidate!
		// In immediate feedback mode, reveal answers/explanations ONLY for questions the student ALREADY answered.
		$safe_questions = array();
		$index = 1;

		foreach ( $raw_questions as $q ) {
			$opt_a = array( 'key' => 'A', 'text' => self::clean_content( $q->option_a ) );
			$opt_b = array( 'key' => 'B', 'text' => self::clean_content( $q->option_b ) );
			$opt_c = array( 'key' => 'C', 'text' => self::clean_content( $q->option_c ) );
			$opt_d = array( 'key' => 'D', 'text' => self::clean_content( $q->option_d ) );
			if ( ! empty( $q->option_a_hi ) ) {
				$opt_a['text_hi'] = self::clean_content( $q->option_a_hi );
			}
			if ( ! empty( $q->option_b_hi ) ) {
				$opt_b['text_hi'] = self::clean_content( $q->option_b_hi );
			}
			if ( ! empty( $q->option_c_hi ) ) {
				$opt_c['text_hi'] = self::clean_content( $q->option_c_hi );
			}
			if ( ! empty( $q->option_d_hi ) ) {
				$opt_d['text_hi'] = self::clean_content( $q->option_d_hi );
			}
			$opts = array( $opt_a, $opt_b, $opt_c, $opt_d );

			// Shuffle options: enabled by default for all practice sets and MCQs unless explicitly disabled.
			$should_shuffle_options = ! isset( $quiz->shuffle_options ) || (int) $quiz->shuffle_options !== 0;
			if ( $should_shuffle_options ) {
				mt_srand( (int) ( $attempt->id * 1000 + $q->id ) );
				shuffle( $opts );
				mt_srand();
			}

			$qid = (int) $q->id;
			$user_ans = isset( $saved_answers[ $qid ] ) ? $saved_answers[ $qid ] : array( 'selected' => null, 'is_correct' => null, 'marks_awarded' => null, 'is_marked' => 0 );

			$q_pos_marks = ! is_null( $q->custom_marks ) ? (float) $q->custom_marks : (float) $q->marks;
			$q_neg_marks = ! is_null( $q->custom_negative_marks ) ? (float) $q->custom_negative_marks : (float) $q->negative_marks;

			$q_data = array(
				'index'          => $index++,
				'id'             => $qid,
				'question_text'  => self::clean_content( $q->question_text ),
				'subject_name'   => isset( $q->subject_name ) ? $q->subject_name : '',
				'topic_name'     => isset( $q->topic_name ) ? $q->topic_name : '',
				'marks'          => $q_pos_marks,
				'negative_marks' => $q_neg_marks,
				'options'        => $opts,
				'selected'       => $user_ans['selected'],
				'is_marked'      => $user_ans['is_marked'],
			);
			if ( ! empty( $q->question_text_hi ) ) {
				$q_data['question_text_hi'] = $q->question_text_hi;
			}

			// If this question was already answered in immediate mode, deliver locked feedback state so page reload preserves feedback.
			if ( $is_immediate_mode && ! empty( $user_ans['selected'] ) ) {
				$correct_opt = strtoupper( trim( $q->correct_option ) );
				$is_correct_val = ( $user_ans['selected'] === $correct_opt ) ? 1 : 0;
				$marks_val = ( 1 === $is_correct_val ) ? $q_pos_marks : ( -1 * abs( $q_neg_marks ) );

				$q_data['immediate_feedback'] = array(
					'is_immediate'     => true,
					'is_locked'        => true,
					'selected'         => $user_ans['selected'],
					'is_correct'       => (bool) ( 1 === $is_correct_val ),
					'correct_option'   => $correct_opt,
					'explanation'      => self::clean_explanation( $q->explanation ),
					'marks_awarded'    => ! is_null( $user_ans['marks_awarded'] ) ? (float) $user_ans['marks_awarded'] : $marks_val,
					'feedback_message' => ( 1 === $is_correct_val )
						? __( 'Correct! Excellent work!', 'indianagri-quiz-engine' )
						: __( 'Good try! Keep going. Review the explanation below to master this concept.', 'indianagri-quiz-engine' ),
				);
			}

			$safe_questions[] = $q_data;
		}

		return array(
			'attempt_id'        => (int) $attempt->id,
			'quiz_id'           => (int) $quiz->id,
			'quiz_title'        => $quiz->title,
			'quiz_type'         => $quiz->quiz_type,
			'show_answers_mode' => $quiz->show_answers_mode,
			'is_immediate'      => $is_immediate_mode,
			'exam_category'     => $quiz->exam_category,
			'duration_minutes'  => (int) $quiz->duration_minutes,
			'remaining_seconds' => $remaining_seconds,
			'total_questions'   => count( $safe_questions ),
			'total_marks'       => (float) $quiz->total_marks,
			'pass_percentage'   => (float) $quiz->pass_percentage,
			'questions'         => $safe_questions,
		);
	}

	/**
	 * Core Logic: Save student answer selection live.
	 *
	 * @param int    $attempt_id Attempt ID.
	 * @param int    $user_id WordPress User ID.
	 * @param int    $question_id Question ID.
	 * @param string $selected_option Option chosen ('A','B','C','D' or empty).
	 * @param int    $is_marked Mark for review flag (0 or 1).
	 * @param int    $time_spent Time spent in seconds.
	 * @return array|WP_Error
	 */
	public static function save_answer( $attempt_id, $user_id, $question_id, $selected_option, $is_marked = 0, $time_spent = 0 ) {
		global $wpdb;

		$table_attempts  = $wpdb->prefix . 'iaq_quiz_attempts';
		$table_answers   = $wpdb->prefix . 'iaq_attempt_answers';
		$table_questions = $wpdb->prefix . 'iaq_questions';
		$table_qq        = $wpdb->prefix . 'iaq_quiz_questions';

		$attempt = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT a.*, q.quiz_type, q.duration_minutes, q.show_answers_mode, q.correct_marks as q_correct, q.negative_marks as q_negative
				 FROM {$table_attempts} a
				 JOIN {$wpdb->prefix}iaq_quizzes q ON a.quiz_id = q.id
				 WHERE a.id = %d AND a.user_id = %d",
				$attempt_id,
				$user_id
			)
		);

		if ( ! $attempt || 'in_progress' !== $attempt->status ) {
			return new WP_Error( 'invalid_attempt', __( 'Active attempt not found or already submitted.', 'indianagri-quiz-engine' ) );
		}

		// Validate timer expiry with 30s grace window.
		if ( $attempt->duration_minutes > 0 ) {
			$elapsed = time() - strtotime( $attempt->start_time );
			$allowed = ( $attempt->duration_minutes * 60 ) + 30;
			if ( $elapsed > $allowed ) {
				self::submit_attempt( $attempt_id, $user_id, $elapsed, 'timed_out' );
				return new WP_Error( 'time_expired', __( 'Time has expired. Test submitted automatically.', 'indianagri-quiz-engine' ) );
			}
		}

		$selected_option = strtoupper( trim( $selected_option ) );
		if ( ! in_array( $selected_option, array( 'A', 'B', 'C', 'D' ), true ) ) {
			$selected_option = null;
		}

		$is_marked = $is_marked ? 1 : 0;

		// Check if immediate feedback is authorized. Mock tests and PYQ papers MUST NEVER allow immediate answer keys!
		$quiz_obj     = ( ! empty( $attempt->quiz_id ) && class_exists( 'IAQ_Quiz_Builder' ) ) ? IAQ_Quiz_Builder::get_quiz( $attempt->quiz_id ) : (object) array( 'id' => $attempt->quiz_id, 'quiz_type' => $attempt->quiz_type, 'title' => '', 'duration_minutes' => $attempt->duration_minutes, 'show_answers_mode' => $attempt->show_answers_mode );
		$is_immediate = class_exists( 'IAQ_Quiz_Builder' ) ? IAQ_Quiz_Builder::is_practice_quiz( $quiz_obj ) : ( 'mock' !== $attempt->quiz_type && 'previous_year' !== $attempt->quiz_type );

		// Check if record exists in wp_iaq_attempt_answers.
		$existing_id = (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT id FROM {$table_answers} WHERE attempt_id = %d AND question_id = %d",
				$attempt_id,
				$question_id
			)
		);

		$existing_answer = null;
		if ( $existing_id > 0 ) {
			$existing_answer = $wpdb->get_row(
				$wpdb->prepare(
					"SELECT * FROM {$table_answers} WHERE id = %d",
					$existing_id
				)
			);
		}

		// Fetch question details for scoring and immediate feedback.
		$question = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT q.id, q.correct_option, q.explanation, q.marks, q.negative_marks, qq.custom_marks, qq.custom_negative_marks
				 FROM {$table_questions} q
				 LEFT JOIN {$table_qq} qq ON qq.question_id = q.id AND qq.quiz_id = %d
				 WHERE q.id = %d",
				$attempt->quiz_id,
				$question_id
			)
		);

		$correct_opt        = ( $question && isset( $question->correct_option ) ) ? strtoupper( trim( $question->correct_option ) ) : '';
		$marks_for_correct  = ( $question && isset( $question->custom_marks ) && ! is_null( $question->custom_marks ) ) ? (float) $question->custom_marks : ( ( $question && isset( $question->marks ) ) ? (float) $question->marks : (float) $attempt->q_correct );
		$marks_for_neg      = ( $question && isset( $question->custom_negative_marks ) && ! is_null( $question->custom_negative_marks ) ) ? (float) $question->custom_negative_marks : ( ( $question && isset( $question->negative_marks ) ) ? (float) $question->negative_marks : (float) $attempt->q_negative );

		// Immediate Feedback Mode: Enforce Single-Answer Lock & Calculate Feedback.
		if ( $is_immediate ) {
			// Anti-tamper: If question was already answered in this immediate attempt, freeze response.
			if ( $existing_id > 0 && $existing_answer && ! empty( $existing_answer->selected_option ) ) {
				if ( $time_spent > 0 ) {
					$wpdb->update(
						$table_attempts,
						array( 'time_spent_seconds' => $time_spent ),
						array( 'id' => $attempt_id )
					);
				}
				if ( $is_marked !== (int) $existing_answer->is_marked_for_review ) {
					$wpdb->update(
						$table_answers,
						array( 'is_marked_for_review' => $is_marked ),
						array( 'id' => $existing_id )
					);
				}

				$is_cor = ( 1 === (int) $existing_answer->is_correct );
				$answered_count = (int) $wpdb->get_var(
					$wpdb->prepare(
						"SELECT COUNT(id) FROM {$table_answers} WHERE attempt_id = %d AND selected_option IS NOT NULL AND selected_option != ''",
						$attempt_id
					)
				);
				$marked_count = (int) $wpdb->get_var(
					$wpdb->prepare(
						"SELECT COUNT(id) FROM {$table_answers} WHERE attempt_id = %d AND is_marked_for_review = 1",
						$attempt_id
					)
				);

				return array(
					'success'          => true,
					'is_immediate'     => true,
					'is_locked'        => true,
					'question_id'      => $question_id,
					'selected'         => $existing_answer->selected_option,
					'is_correct'       => $is_cor,
					'correct_option'   => $correct_opt,
					'explanation'      => $question ? self::clean_explanation( $question->explanation ) : '',
					'marks_awarded'    => (float) $existing_answer->marks_awarded,
					'feedback_message' => $is_cor
						? __( 'Correct! Excellent work!', 'indianagri-quiz-engine' )
						: __( 'Good try! Keep going. Review the explanation below to master this concept.', 'indianagri-quiz-engine' ),
					'is_marked'        => $is_marked,
					'answered_count'   => $answered_count,
					'marked_count'     => $marked_count,
				);
			}

			// First answer submission for this question in immediate mode.
			$is_correct_val = null;
			$marks_awarded  = 0.00;

			if ( ! empty( $selected_option ) ) {
				$is_correct_val = ( $selected_option === $correct_opt ) ? 1 : 0;
				$marks_awarded  = ( 1 === $is_correct_val ) ? $marks_for_correct : ( -1 * abs( $marks_for_neg ) );
			}

			if ( $existing_id > 0 ) {
				$wpdb->update(
					$table_answers,
					array(
						'selected_option'      => $selected_option,
						'is_correct'           => $is_correct_val,
						'marks_awarded'        => $marks_awarded,
						'is_marked_for_review' => $is_marked,
						'answered_at'          => current_time( 'mysql' ),
					),
					array( 'id' => $existing_id )
				);
			} else {
				$wpdb->insert(
					$table_answers,
					array(
						'attempt_id'           => $attempt_id,
						'question_id'          => $question_id,
						'selected_option'      => $selected_option,
						'is_correct'           => $is_correct_val,
						'marks_awarded'        => $marks_awarded,
						'is_marked_for_review' => $is_marked,
						'answered_at'          => current_time( 'mysql' ),
					)
				);
			}

			// Update attempt time spent.
			if ( $time_spent > 0 ) {
				$wpdb->update(
					$table_attempts,
					array( 'time_spent_seconds' => $time_spent ),
					array( 'id' => $attempt_id )
				);
			}

			// Automatically register incorrect responses into the Wrong Answer Notebook for immediate review drills.
			if ( 0 === $is_correct_val && class_exists( 'IAQ_Wrong_Notebook' ) ) {
				IAQ_Wrong_Notebook::record_incorrect_answer( $user_id, $question_id, $attempt_id );
			}

			$answered_count = (int) $wpdb->get_var(
				$wpdb->prepare(
					"SELECT COUNT(id) FROM {$table_answers} WHERE attempt_id = %d AND selected_option IS NOT NULL AND selected_option != ''",
					$attempt_id
				)
			);

			$marked_count = (int) $wpdb->get_var(
				$wpdb->prepare(
					"SELECT COUNT(id) FROM {$table_answers} WHERE attempt_id = %d AND is_marked_for_review = 1",
					$attempt_id
				)
			);

			$is_cor = ( 1 === $is_correct_val );

			return array(
				'success'          => true,
				'is_immediate'     => true,
				'is_locked'        => true,
				'question_id'      => $question_id,
				'selected'         => $selected_option,
				'is_correct'       => $is_cor,
				'correct_option'   => $correct_opt,
				'explanation'      => $question ? self::clean_explanation( $question->explanation ) : '',
				'marks_awarded'    => (float) $marks_awarded,
				'feedback_message' => $is_cor
					? __( 'Correct! Excellent work!', 'indianagri-quiz-engine' )
					: __( 'Good try! Keep going. Review the explanation below to master this concept.', 'indianagri-quiz-engine' ),
				'is_marked'        => $is_marked,
				'answered_count'   => $answered_count,
				'marked_count'     => $marked_count,
			);
		}

		// Standard Mode (Mock Tests / After Submission Mode):
		// SECURE: Under NO circumstances return is_correct, correct_option, or explanation here!
		if ( $existing_id > 0 ) {
			$wpdb->update(
				$table_answers,
				array(
					'selected_option'      => $selected_option,
					'is_marked_for_review' => $is_marked,
					'answered_at'          => current_time( 'mysql' ),
				),
				array( 'id' => $existing_id )
			);
		} else {
			$wpdb->insert(
				$table_answers,
				array(
					'attempt_id'           => $attempt_id,
					'question_id'          => $question_id,
					'selected_option'      => $selected_option,
					'marks_awarded'        => 0.00,
					'is_marked_for_review' => $is_marked,
					'answered_at'          => current_time( 'mysql' ),
				)
			);
		}

		// Update attempt time spent.
		if ( $time_spent > 0 ) {
			$wpdb->update(
				$table_attempts,
				array( 'time_spent_seconds' => $time_spent ),
				array( 'id' => $attempt_id )
			);
		}

		// Recalculate answered counts for live client state.
		$answered_count = (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(id) FROM {$table_answers} WHERE attempt_id = %d AND selected_option IS NOT NULL AND selected_option != ''",
				$attempt_id
			)
		);

		$marked_count = (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(id) FROM {$table_answers} WHERE attempt_id = %d AND is_marked_for_review = 1",
				$attempt_id
			)
		);

		return array(
			'success'        => true,
			'is_immediate'   => false,
			'question_id'    => $question_id,
			'selected'       => $selected_option,
			'is_marked'      => $is_marked,
			'answered_count' => $answered_count,
			'marked_count'   => $marked_count,
		);
	}

	/**
	 * Clean scientific explanation text of any raw citation markers or generative artifacts.
	 *
	 * @param string $text Raw explanation text.
	 * @return string Sanitized clean explanation.
	 */
	public static function clean_explanation( $text ) {
		return self::clean_content( $text );
	}

	/**
	 * Clean and normalize text (options, questions, explanations):
	 * Strips [cite: 3], [cite 3], cite 3, (cite 3), 【3†source】, [3], etc.
	 *
	 * @param string $text Raw input text.
	 * @return string Sanitized clean text.
	 */
	public static function clean_content( $text ) {
		if ( empty( $text ) || ! is_string( $text ) ) {
			return $text;
		}
		// Strip [cite: 3], [cite: 1, 2], [cite 3], [cite: ...], [cite...]
		$text = preg_replace( '/\s*\[cite:?\s*[^\]]+\]/i', '', $text );
		// Strip (cite: 3), (cite 3), (cite: ...)
		$text = preg_replace( '/\s*\(cite:?\s*[^\)]+\)/i', '', $text );
		// Strip bare cite 3, cite: 3, cite 1
		$text = preg_replace( '/\s*\bcite:?\s*\d+\b/i', '', $text );
		// Strip ChatGPT 【3†source】
		$text = preg_replace( '/\s*【[^】]+】/u', '', $text );
		// Strip [citation: ...], [ref: ...], [source: ...]
		$text = preg_replace( '/\s*\[(citation|ref|source):?\s*[^\]]+\]/i', '', $text );
		// Strip standalone footnote numbers in brackets e.g. [3]
		$text = preg_replace( '/\s*\[\d{1,2}\](?!\s*[\+\-\*\/=])/', '', $text );
		// Strip <cite> tags
		$text = preg_replace( '/<\/?cite[^>]*>/i', '', $text );

		return trim( $text );
	}

	/**
	 * Backfill any client-side answers into iaq_attempt_answers before grading.
	 * Prevents data loss when a student answers before the async start request returns.
	 *
	 * @param int    $attempt_id Attempt ID.
	 * @param int    $user_id    User ID.
	 * @param string $raw_json   JSON encoded answers map from client.
	 * @param int    $time_spent Total elapsed seconds.
	 */
	private static function sync_posted_answers_before_submit( $attempt_id, $user_id, $raw_json, $time_spent = 0 ) {
		$decoded = json_decode( $raw_json, true );
		if ( ! is_array( $decoded ) || empty( $decoded ) ) {
			return;
		}

		global $wpdb;
		$table_answers = $wpdb->prefix . 'iaq_attempt_answers';
		$saved_rows    = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT question_id, selected_option FROM {$table_answers} WHERE attempt_id = %d",
				$attempt_id
			)
		);
		$already_saved = array();
		if ( is_array( $saved_rows ) ) {
			foreach ( $saved_rows as $sr ) {
				if ( ! empty( $sr->selected_option ) ) {
					$already_saved[ (int) $sr->question_id ] = true;
				}
			}
		}

		foreach ( $decoded as $qid_key => $ans_entry ) {
			$qid = absint( $qid_key );
			if ( ! $qid || isset( $already_saved[ $qid ] ) ) {
				continue;
			}
			$opt = '';
			$mk  = 0;
			if ( is_array( $ans_entry ) ) {
				$opt = isset( $ans_entry['selected'] ) ? strtoupper( trim( (string) $ans_entry['selected'] ) ) : '';
				$mk  = ! empty( $ans_entry['isMarked'] ) ? 1 : 0;
			} elseif ( is_string( $ans_entry ) ) {
				$opt = strtoupper( trim( $ans_entry ) );
			}
			if ( in_array( $opt, array( 'A', 'B', 'C', 'D' ), true ) || $mk ) {
				self::save_answer( $attempt_id, $user_id, $qid, $opt, $mk, $time_spent );
			}
		}
	}

	/**
	 * Core Logic: Grade and finalize test attempt.
	 *
	 * @param int    $attempt_id Attempt ID.
	 * @param int    $user_id WordPress User ID.
	 * @param int    $time_spent Time spent in seconds.
	 * @param string $final_status Completion status ('completed' or 'timed_out').
	 * @return array|WP_Error
	 */
	public static function submit_attempt( $attempt_id, $user_id, $time_spent = 0, $final_status = 'completed' ) {
		global $wpdb;

		$table_attempts  = $wpdb->prefix . 'iaq_quiz_attempts';
		$table_answers   = $wpdb->prefix . 'iaq_attempt_answers';
		$table_questions = $wpdb->prefix . 'iaq_questions';
		$table_qq        = $wpdb->prefix . 'iaq_quiz_questions';
		$table_quizzes   = $wpdb->prefix . 'iaq_quizzes';

		$attempt = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT a.*, q.correct_marks as q_correct, q.negative_marks as q_negative, q.pass_percentage, q.show_answers_mode, q.title as quiz_title
				 FROM {$table_attempts} a
				 JOIN {$table_quizzes} q ON a.quiz_id = q.id
				 WHERE a.id = %d AND a.user_id = %d",
				$attempt_id,
				$user_id
			)
		);

		if ( ! $attempt ) {
			return new WP_Error( 'invalid_attempt', __( 'Attempt record not found.', 'indianagri-quiz-engine' ) );
		}

		if ( 'completed' === $attempt->status || 'timed_out' === $attempt->status ) {
			// Already submitted, return existing scorecard.
			return self::get_attempt_scorecard( $attempt_id, $user_id );
		}

		// Fetch all assigned questions with correct answer keys from DB.
		$assigned_questions = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT q.id, q.correct_option, q.marks, q.negative_marks, qq.custom_marks, qq.custom_negative_marks
				 FROM {$table_qq} qq
				 JOIN {$table_questions} q ON qq.question_id = q.id
				 WHERE qq.quiz_id = %d",
				$attempt->quiz_id
			)
		);

		// Fetch candidate's stored answers.
		$answers_rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT * FROM {$table_answers} WHERE attempt_id = %d",
				$attempt_id
			)
		);

		$candidate_answers = array();
		foreach ( $answers_rows as $row ) {
			$candidate_answers[ (int) $row->question_id ] = $row;
		}

		$total_questions       = count( $assigned_questions );
		$attempted_questions   = 0;
		$correct_answers       = 0;
		$incorrect_answers     = 0;
		$unattempted_questions = 0;
		$earned_score          = 0.00;
		$max_score             = 0.00;

		$now_mysql    = current_time( 'mysql' );
		$is_mock_db   = class_exists( 'Mock_WPDB', false ) && ( $wpdb instanceof Mock_WPDB );
		$batch_tuples = array();
		foreach ( $assigned_questions as $q ) {
			$qid = (int) $q->id;
			$correct_opt = strtoupper( trim( $q->correct_option ) );

			$marks_for_correct = ! is_null( $q->custom_marks ) ? (float) $q->custom_marks : (float) $q->marks;
			$marks_for_neg     = ! is_null( $q->custom_negative_marks ) ? (float) $q->custom_negative_marks : (float) $q->negative_marks;

			$max_score += $marks_for_correct;

			$selected = isset( $candidate_answers[ $qid ] ) ? $candidate_answers[ $qid ]->selected_option : null;
			$selected = $selected ? strtoupper( trim( $selected ) ) : null;

			$is_correct    = null;
			$marks_awarded = 0.00;

			if ( ! empty( $selected ) ) {
				$attempted_questions++;
				if ( $selected === $correct_opt ) {
					$correct_answers++;
					$is_correct    = 1;
					$marks_awarded = $marks_for_correct;
				} else {
					$incorrect_answers++;
					$is_correct    = 0;
					$marks_awarded = -1 * abs( $marks_for_neg );
				}
			} else {
				$unattempted_questions++;
			}

			$earned_score += $marks_awarded;

			if ( $is_mock_db ) {
				if ( isset( $candidate_answers[ $qid ] ) ) {
					$wpdb->update(
						$table_answers,
						array(
							'is_correct'    => $is_correct,
							'marks_awarded' => $marks_awarded,
						),
						array( 'id' => $candidate_answers[ $qid ]->id )
					);
				} else {
					$wpdb->insert(
						$table_answers,
						array(
							'attempt_id'           => $attempt_id,
							'question_id'          => $qid,
							'selected_option'      => null,
							'is_correct'           => null,
							'marks_awarded'        => 0.00,
							'is_marked_for_review' => 0,
							'answered_at'          => $now_mysql,
						)
					);
				}
			} else {
				$is_marked = isset( $candidate_answers[ $qid ] ) ? (int) $candidate_answers[ $qid ]->is_marked_for_review : 0;
				$sel_sql   = is_null( $selected ) ? 'NULL' : $wpdb->prepare( '%s', $selected );
				$cor_sql   = is_null( $is_correct ) ? 'NULL' : (int) $is_correct;
				$batch_tuples[] = sprintf(
					'(%d, %d, %s, %s, %s, %d, %s)',
					(int) $attempt_id,
					$qid,
					$sel_sql,
					$cor_sql,
					$wpdb->prepare( '%f', $marks_awarded ),
					$is_marked,
					$wpdb->prepare( '%s', $now_mysql )
				);
			}
		}

		// Production MySQL: Batch upsert all question verdicts in 1 query (instead of N individual update/insert queries).
		if ( ! $is_mock_db && ! empty( $batch_tuples ) ) {
			foreach ( array_chunk( $batch_tuples, 200 ) as $chunk ) {
				$vals_sql = implode( ', ', $chunk );
				$wpdb->query(
					"INSERT INTO {$table_answers} (attempt_id, question_id, selected_option, is_correct, marks_awarded, is_marked_for_review, answered_at)
					 VALUES {$vals_sql}
					 ON DUPLICATE KEY UPDATE is_correct = VALUES(is_correct), marks_awarded = VALUES(marks_awarded)"
				); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			}
		}

		unset( self::$mastery_cache[ (int) $user_id ] );

		// Calculate percentage and pass status.
		$percentage = $max_score > 0 ? ( (float) $earned_score / (float) $max_score ) * 100 : 0.00;
		$passed     = ( $percentage >= (float) $attempt->pass_percentage ) ? 1 : 0;

		$elapsed_seconds = ( $time_spent > 0 ) ? $time_spent : max( 0, time() - strtotime( $attempt->start_time ) );

		// Update attempt record.
		$wpdb->update(
			$table_attempts,
			array(
				'status'                => $final_status,
				'end_time'              => current_time( 'mysql' ),
				'time_spent_seconds'    => $elapsed_seconds,
				'total_questions'       => $total_questions,
				'attempted_questions'   => $attempted_questions,
				'correct_answers'       => $correct_answers,
				'incorrect_answers'     => $incorrect_answers,
				'unattempted_questions' => $unattempted_questions,
				'score'                 => $earned_score,
				'total_marks'           => $max_score,
				'percentage'            => round( $percentage, 2 ),
				'passed'                => $passed,
			),
			array( 'id' => $attempt_id )
		);

		// Record wrong answers into student's personal Wrong Answer Notebook.
		if ( 'completed' === $final_status && class_exists( 'IAQ_Wrong_Notebook' ) ) {
			IAQ_Wrong_Notebook::ingest_attempt_wrong_answers( $attempt_id );
		}

		// Record qualifying learning activity for Study Streak and Goals.
		if ( 'completed' === $final_status && class_exists( 'IAQ_Study_Streaks' ) ) {
			IAQ_Study_Streaks::record_activity(
				$user_id,
				'quiz_completed',
				$attempt_id,
				$attempted_questions,
				$elapsed_seconds
			);
		}

		return self::get_attempt_scorecard( $attempt_id, $user_id );
	}

	/**
	 * Retrieve detailed scorecard for an attempt.
	 *
	 * @param int $attempt_id Attempt ID.
	 * @param int $user_id WordPress User ID.
	 * @return array|WP_Error
	 */
	public static function get_attempt_scorecard( $attempt_id, $user_id ) {
		global $wpdb;

		if ( $attempt_id >= 9999000 ) {
			$quiz_id = $attempt_id - 9999000;
			$quiz    = IAQ_Quiz_Builder::get_quiz( $quiz_id );
			if ( $quiz ) {
				$questions = IAQ_Quiz_Builder::get_quiz_questions( $quiz_id );
				$total_q   = count( $questions );
				$prev_subj = '';
				if ( ! empty( $quiz->subject_id ) && class_exists( 'IAQ_Question_Bank' ) ) {
					$p_subj = IAQ_Question_Bank::get_subject( (int) $quiz->subject_id );
					if ( $p_subj && ! empty( $p_subj->name ) ) {
						$prev_subj = $p_subj->name;
					}
				}
				return array(
					'attempt_id'            => $attempt_id,
					'quiz_id'               => (int) $quiz->id,
					'quiz_title'            => $quiz->title,
					'quiz_type'             => $quiz->quiz_type,
					'exam_category'         => $quiz->exam_category,
					'subject_name'          => $prev_subj,
					'status'                => 'completed',
					'start_time'            => current_time( 'mysql' ),
					'end_time'              => current_time( 'mysql' ),
					'time_spent_seconds'    => 0,
					'time_spent_formatted'  => '--',
					'total_questions'       => $total_q,
					'attempted_questions'   => 0,
					'correct_answers'       => 0,
					'incorrect_answers'     => 0,
					'unattempted_questions' => $total_q,
					'negative_deductions'   => 0.00,
					'percentile'            => null,
					'rank'                  => 1,
					'cohort_count'          => 1,
					'leaderboard'           => array(),
					'score'                 => 0.00,
					'total_marks'           => (float) $quiz->total_marks,
					'percentage'            => 0.00,
					'attempted_accuracy'    => 0.0,
					'passed'                => false,
					'pass_percentage'       => (float) $quiz->pass_percentage,
					'subject_breakdown'     => array(),
				);
			}
		}

		$table_attempts = $wpdb->prefix . 'iaq_quiz_attempts';
		$table_quizzes  = $wpdb->prefix . 'iaq_quizzes';

		$attempt = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT a.*, q.title as quiz_title, q.quiz_type, q.exam_category, q.show_answers_mode, q.subject_id
				 FROM {$table_attempts} a
				 JOIN {$table_quizzes} q ON a.quiz_id = q.id
				 WHERE a.id = %d AND (a.user_id = %d OR %d = 1)",
				$attempt_id,
				$user_id,
				( current_user_can( 'manage_options' ) || current_user_can( 'manage_iaq_quizzes' ) || current_user_can( 'administrator' ) ) ? 1 : 0
			)
		);

		if ( ! $attempt ) {
			return new WP_Error( 'not_found', __( 'Attempt scorecard not found.', 'indianagri-quiz-engine' ) );
		}

		$mins = floor( $attempt->time_spent_seconds / 60 );
		$secs = $attempt->time_spent_seconds % 60;
		$formatted_time = sprintf( '%02dm %02ds', $mins, $secs );

		// Calculate total negative-marking deductions for the attempt.
		$table_answers = $wpdb->prefix . 'iaq_attempt_answers';
		$negative_deductions = (float) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT ABS(SUM(marks_awarded)) FROM {$table_answers} WHERE attempt_id = %d AND marks_awarded < 0",
				$attempt_id
			)
		);

		if ( class_exists( 'Mock_WPDB', false ) && ( $wpdb instanceof Mock_WPDB ) ) {
			$cohort_count = (int) $wpdb->get_var(
				$wpdb->prepare(
					"SELECT COUNT(*) FROM {$table_attempts} WHERE quiz_id = %d AND status = 'completed'",
					$attempt->quiz_id
				)
			);
			$percentile = null;
			if ( $cohort_count >= 5 ) {
				$strictly_lower = (int) $wpdb->get_var(
					$wpdb->prepare(
						"SELECT COUNT(*) FROM {$table_attempts} WHERE quiz_id = %d AND status = 'completed' AND score < %f",
						$attempt->quiz_id,
						$attempt->score
					)
				);
				$same_score = (int) $wpdb->get_var(
					$wpdb->prepare(
						"SELECT COUNT(*) FROM {$table_attempts} WHERE quiz_id = %d AND status = 'completed' AND score = %f",
						$attempt->quiz_id,
						$attempt->score
					)
				);
				$percentile = round( ( ( $strictly_lower + ( 0.5 * $same_score ) ) / $cohort_count ) * 100, 1 );
			}
			$rank_better = (int) $wpdb->get_var(
				$wpdb->prepare(
					"SELECT COUNT(*) FROM {$table_attempts}
					 WHERE quiz_id = %d AND status = 'completed' AND (
					    score > %f OR
					    (score = %f AND percentage > %f) OR
					    (score = %f AND percentage = %f AND time_spent_seconds < %d) OR
					    (score = %f AND percentage = %f AND time_spent_seconds = %d AND end_time < %s)
					 )",
					$attempt->quiz_id,
					$attempt->score,
					$attempt->score,
					$attempt->percentage,
					$attempt->score,
					$attempt->percentage,
					$attempt->time_spent_seconds,
					$attempt->score,
					$attempt->percentage,
					$attempt->time_spent_seconds,
					$attempt->end_time
				)
			);
			$air_rank = $rank_better + 1;
		} else {
			// Production MySQL: Calculate cohort percentile and All India Rank (AIR) in a single aggregated query.
			$cohort_stats = $wpdb->get_row(
				$wpdb->prepare(
					"SELECT COUNT(*) AS cohort_count,
					        SUM(CASE WHEN score < %f THEN 1 ELSE 0 END) AS strictly_lower,
					        SUM(CASE WHEN score = %f THEN 1 ELSE 0 END) AS same_score,
					        SUM(CASE WHEN score > %f OR
					            (score = %f AND percentage > %f) OR
					            (score = %f AND percentage = %f AND time_spent_seconds < %d) OR
					            (score = %f AND percentage = %f AND time_spent_seconds = %d AND end_time < %s)
					        THEN 1 ELSE 0 END) AS rank_better
					 FROM {$table_attempts}
					 WHERE quiz_id = %d AND status = 'completed'",
					$attempt->score,
					$attempt->score,
					$attempt->score,
					$attempt->score,
					$attempt->percentage,
					$attempt->score,
					$attempt->percentage,
					$attempt->time_spent_seconds,
					$attempt->score,
					$attempt->percentage,
					$attempt->time_spent_seconds,
					$attempt->end_time,
					$attempt->quiz_id
				)
			);

			$cohort_count = $cohort_stats ? (int) $cohort_stats->cohort_count : 0;
			$percentile   = null;
			if ( $cohort_count >= 5 ) {
				$strictly_lower = (int) $cohort_stats->strictly_lower;
				$same_score     = (int) $cohort_stats->same_score;
				$percentile     = round( ( ( $strictly_lower + ( 0.5 * $same_score ) ) / $cohort_count ) * 100, 1 );
			}

			$rank_better = $cohort_stats ? (int) $cohort_stats->rank_better : 0;
			$air_rank    = $rank_better + 1;
		}

		$leaderboard = class_exists( 'IAQ_Leaderboard' ) ? IAQ_Leaderboard::get_leaderboard(
			array(
				'scope'        => 'quiz',
				'quiz_id'      => (int) $attempt->quiz_id,
				'limit'        => 10,
				'current_user' => (int) $user_id,
			)
		) : array();

		$subject_name = '';
		if ( ! empty( $attempt->subject_id ) && class_exists( 'IAQ_Question_Bank' ) ) {
			$subj_obj = IAQ_Question_Bank::get_subject( (int) $attempt->subject_id );
			if ( $subj_obj && ! empty( $subj_obj->name ) ) {
				$subject_name = $subj_obj->name;
			}
		}

		$attempted_for_acc  = (int) $attempt->correct_answers + (int) $attempt->incorrect_answers;
		$attempted_accuracy = $attempted_for_acc > 0 ? round( ( (int) $attempt->correct_answers / $attempted_for_acc ) * 100, 1 ) : 0.0;

		return array(
			'attempt_id'            => (int) $attempt->id,
			'quiz_id'               => (int) $attempt->quiz_id,
			'quiz_title'            => $attempt->quiz_title,
			'quiz_type'             => $attempt->quiz_type,
			'exam_category'         => $attempt->exam_category,
			'subject_name'          => $subject_name,
			'status'                => $attempt->status,
			'start_time'            => $attempt->start_time,
			'end_time'              => $attempt->end_time,
			'time_spent_seconds'    => (int) $attempt->time_spent_seconds,
			'time_spent_formatted'  => $formatted_time,
			'total_questions'       => (int) $attempt->total_questions,
			'attempted_questions'   => (int) $attempt->attempted_questions,
			'correct_answers'       => (int) $attempt->correct_answers,
			'incorrect_answers'     => (int) $attempt->incorrect_answers,
			'unattempted_questions' => (int) $attempt->unattempted_questions,
			'negative_deductions'   => round( $negative_deductions, 2 ),
			'percentile'            => $percentile,
			'rank'                  => $air_rank,
			'cohort_count'          => ! empty( $cohort_count ) ? $cohort_count : 1,
			'leaderboard'           => $leaderboard,
			'score'                 => (float) $attempt->score,
			'total_marks'           => (float) $attempt->total_marks,
			'percentage'            => (float) $attempt->percentage,
			'attempted_accuracy'    => $attempted_accuracy,
			'passed'                => (bool) $attempt->passed,
			'show_answers_mode'     => $attempt->show_answers_mode,
			'subject_breakdown'     => self::get_attempt_subject_breakdown( $attempt_id, $user_id ),
		);
	}

	/**
	 * Retrieve question breakdown for review (if permitted by quiz show_answers_mode).
	 *
	 * @param int $attempt_id Attempt ID.
	 * @param int $user_id WordPress User ID.
	 * @return array|WP_Error
	 */
	public static function get_attempt_review_questions( $attempt_id, $user_id ) {
		global $wpdb;

		if ( $attempt_id >= 9999000 ) {
			$quiz_id = $attempt_id - 9999000;
			$raw_q   = IAQ_Quiz_Builder::get_quiz_questions( $quiz_id );
			$questions = array();
			$index = 1;
			foreach ( $raw_q as $rq ) {
				$questions[] = array(
					'index'            => $index++,
					'id'               => (int) $rq->id,
					'question_text'    => self::clean_content( $rq->question_text ),
					'question_text_hi' => ! empty( $rq->question_text_hi ) ? self::clean_content( $rq->question_text_hi ) : '',
					'subject_name'     => isset( $rq->subject_name ) ? $rq->subject_name : '',
					'topic_name'       => isset( $rq->topic_name ) ? $rq->topic_name : '',
					'option_a'         => self::clean_content( $rq->option_a ),
					'option_b'         => self::clean_content( $rq->option_b ),
					'option_c'         => self::clean_content( $rq->option_c ),
					'option_d'         => self::clean_content( $rq->option_d ),
					'selected_option'  => null,
					'correct_option'   => strtoupper( trim( $rq->correct_option ) ),
					'is_correct'       => null,
					'marks_awarded'    => 0.00,
					'explanation'      => self::clean_explanation( $rq->explanation ),
				);
			}
			return $questions;
		}

		$table_attempts  = $wpdb->prefix . 'iaq_quiz_attempts';
		$table_answers   = $wpdb->prefix . 'iaq_attempt_answers';
		$table_questions = $wpdb->prefix . 'iaq_questions';
		$table_quizzes   = $wpdb->prefix . 'iaq_quizzes';
		$table_subjects  = $wpdb->prefix . 'iaq_subjects';
		$table_topics    = $wpdb->prefix . 'iaq_topics';

		$attempt = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT a.*, q.show_answers_mode
				 FROM {$table_attempts} a
				 JOIN {$table_quizzes} q ON a.quiz_id = q.id
				 WHERE a.id = %d AND (a.user_id = %d OR %d = 1)",
				$attempt_id,
				$user_id,
				( current_user_can( 'manage_options' ) || current_user_can( 'manage_iaq_quizzes' ) || current_user_can( 'administrator' ) ) ? 1 : 0
			)
		);

		if ( ! $attempt || 'never' === $attempt->show_answers_mode ) {
			return array();
		}

		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT ans.*, q.question_text, q.question_text_hi, q.option_a, q.option_b, q.option_c, q.option_d,
				        q.option_a_hi, q.option_b_hi, q.option_c_hi, q.option_d_hi, q.correct_option, q.explanation,
				        s.name AS subject_name, t.name AS topic_name
				 FROM {$table_answers} ans
				 JOIN {$table_questions} q ON ans.question_id = q.id
				 LEFT JOIN {$table_subjects} s ON q.subject_id = s.id
				 LEFT JOIN {$table_topics} t ON q.topic_id = t.id
				 WHERE ans.attempt_id = %d
				 ORDER BY ans.id ASC",
				$attempt_id
			)
		);

		$questions = array();
		$index = 1;
		foreach ( $rows as $r ) {
			$questions[] = array(
				'index'            => $index++,
				'id'               => (int) $r->question_id,
				'question_text'    => self::clean_content( $r->question_text ),
				'question_text_hi' => ! empty( $r->question_text_hi ) ? self::clean_content( $r->question_text_hi ) : '',
				'subject_name'     => isset( $r->subject_name ) ? $r->subject_name : '',
				'topic_name'       => isset( $r->topic_name ) ? $r->topic_name : '',
				'option_a'         => self::clean_content( $r->option_a ),
				'option_b'         => self::clean_content( $r->option_b ),
				'option_c'         => self::clean_content( $r->option_c ),
				'option_d'         => self::clean_content( $r->option_d ),
				'option_a_hi'      => ! empty( $r->option_a_hi ) ? self::clean_content( $r->option_a_hi ) : '',
				'option_b_hi'      => ! empty( $r->option_b_hi ) ? self::clean_content( $r->option_b_hi ) : '',
				'option_c_hi'      => ! empty( $r->option_c_hi ) ? self::clean_content( $r->option_c_hi ) : '',
				'option_d_hi'      => ! empty( $r->option_d_hi ) ? self::clean_content( $r->option_d_hi ) : '',
				'selected_option'  => $r->selected_option,
				'correct_option'   => $r->correct_option,
				'is_correct'       => ! is_null( $r->is_correct ) ? (int) $r->is_correct : null,
				'marks_awarded'    => (float) $r->marks_awarded,
				'explanation'      => self::clean_explanation( $r->explanation ),
			);
		}

		return $questions;
	}

	/**
	 * Retrieve subject-wise and topic-wise performance breakdown for candidate mastery analytics.
	 *
	 * @param int $attempt_id Attempt ID.
	 * @param int $user_id WordPress User ID.
	 * @return array
	 */
	public static function get_attempt_subject_breakdown( $attempt_id, $user_id ) {
		global $wpdb;

		$table_attempts  = $wpdb->prefix . 'iaq_quiz_attempts';
		$table_answers   = $wpdb->prefix . 'iaq_attempt_answers';
		$table_questions = $wpdb->prefix . 'iaq_questions';
		$table_subjects  = $wpdb->prefix . 'iaq_subjects';
		$table_topics    = $wpdb->prefix . 'iaq_topics';

		$attempt = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT a.* FROM {$table_attempts} a WHERE a.id = %d AND (a.user_id = %d OR %d = 1)",
				$attempt_id,
				$user_id,
				( current_user_can( 'manage_options' ) || current_user_can( 'manage_iaq_quizzes' ) || current_user_can( 'administrator' ) ) ? 1 : 0
			)
		);

		if ( ! $attempt ) {
			return array();
		}

		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT ans.*, q.subject_id, q.topic_id, s.name as subject_name, t.name as topic_name
				 FROM {$table_answers} ans
				 JOIN {$table_questions} q ON ans.question_id = q.id
				 LEFT JOIN {$table_subjects} s ON q.subject_id = s.id
				 LEFT JOIN {$table_topics} t ON q.topic_id = t.id
				 WHERE ans.attempt_id = %d",
				$attempt_id
			)
		);

		$breakdown = array();
		foreach ( $rows as $r ) {
			$subj_key  = $r->subject_id ? (int) $r->subject_id : 0;
			$subj_name = ! empty( $r->subject_name ) ? $r->subject_name : __( 'General Agriculture', 'indianagri-quiz-engine' );

			if ( ! isset( $breakdown[ $subj_key ] ) ) {
				$breakdown[ $subj_key ] = array(
					'subject_id'       => $subj_key,
					'subject_name'     => $subj_name,
					'total_questions'  => 0,
					'attempted'        => 0,
					'correct'          => 0,
					'incorrect'        => 0,
					'unattempted'      => 0,
					'score'            => 0.00,
					'accuracy_percent' => 0.00,
					'mastery_level'    => 'weak',
					'mastery_label'    => __( 'Needs Revision', 'indianagri-quiz-engine' ),
				);
			}

			$breakdown[ $subj_key ]['total_questions']++;

			if ( ! empty( $r->selected_option ) ) {
				$breakdown[ $subj_key ]['attempted']++;
				if ( 1 == $r->is_correct ) {
					$breakdown[ $subj_key ]['correct']++;
				} else {
					$breakdown[ $subj_key ]['incorrect']++;
				}
			} else {
				$breakdown[ $subj_key ]['unattempted']++;
			}

			$breakdown[ $subj_key ]['score'] += (float) $r->marks_awarded;
		}

		// Calculate accuracy and mastery tier.
		foreach ( $breakdown as $k => $b ) {
			$acc = $b['total_questions'] > 0 ? ( $b['correct'] / $b['total_questions'] ) * 100 : 0.00;
			$breakdown[ $k ]['accuracy_percent'] = round( $acc, 1 );

			if ( $acc >= 75 ) {
				$breakdown[ $k ]['mastery_level'] = 'strong';
				$breakdown[ $k ]['mastery_label'] = __( 'Strong Mastery', 'indianagri-quiz-engine' );
			} elseif ( $acc >= 50 ) {
				$breakdown[ $k ]['mastery_level'] = 'moderate';
				$breakdown[ $k ]['mastery_label'] = __( 'Moderate Competence', 'indianagri-quiz-engine' );
			} else {
				$breakdown[ $k ]['mastery_level'] = 'weak';
				$breakdown[ $k ]['mastery_label'] = __( 'Needs Revision', 'indianagri-quiz-engine' );
			}
		}

		return array_values( $breakdown );
	}

	/**
	 * Retrieve cumulative examination statistics for student dashboard.
	 *
	 * @param int $user_id WordPress User ID.
	 * @return array
	 */
	public static function get_user_dashboard_stats( $user_id ) {
		global $wpdb;

		if ( ! $user_id || $user_id <= 0 ) {
			return array(
				'total_attempts'            => 0,
				'completed_attempts'        => 0,
				'in_progress_attempts'      => 0,
				'passed_attempts'           => 0,
				'pass_rate_percent'         => 0.0,
				'avg_percentage'            => 0.0,
				'best_percentage'           => 0.0,
				'total_questions_solved'    => 0,
				'total_questions_attempted' => 0,
				'total_correct_solved'      => 0,
			);
		}

		$table_attempts = $wpdb->prefix . 'iaq_quiz_attempts';

		$row = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT 
					COUNT(id) AS total_attempts,
					SUM(CASE WHEN status = 'completed' THEN 1 ELSE 0 END) AS completed_attempts,
					SUM(CASE WHEN status = 'in_progress' THEN 1 ELSE 0 END) AS in_progress_attempts,
					SUM(CASE WHEN status = 'completed' AND passed = 1 THEN 1 ELSE 0 END) AS passed_attempts,
					AVG(CASE WHEN status = 'completed' THEN percentage ELSE NULL END) AS avg_percentage,
					AVG(CASE WHEN status = 'completed' THEN score ELSE NULL END) AS avg_score,
					MAX(CASE WHEN status = 'completed' THEN percentage ELSE 0 END) AS best_percentage,
					SUM(CASE WHEN status = 'completed' THEN total_questions ELSE 0 END) AS total_questions_solved,
					SUM(CASE WHEN status = 'completed' THEN attempted_questions ELSE 0 END) AS total_questions_attempted,
					SUM(CASE WHEN status = 'completed' THEN correct_answers ELSE 0 END) AS total_correct_solved
				 FROM {$table_attempts}
				 WHERE user_id = %d",
				$user_id
			)
		);

		$total        = $row ? (int) $row->total_attempts : 0;
		$completed    = $row ? (int) $row->completed_attempts : 0;
		$in_progress  = $row ? (int) $row->in_progress_attempts : 0;
		$passed       = $row ? (int) $row->passed_attempts : 0;
		$pass_rate    = $completed > 0 ? round( ( $passed / $completed ) * 100, 1 ) : 0.0;
		$avg_pct      = $row && ! is_null( $row->avg_percentage ) ? round( (float) $row->avg_percentage, 1 ) : 0.0;
		$best_pct     = $row && ! is_null( $row->best_percentage ) ? round( (float) $row->best_percentage, 1 ) : 0.0;
		$q_total      = $row ? (int) $row->total_questions_solved : 0;
		$q_attempted  = $row ? (int) $row->total_questions_attempted : 0;
		$q_correct    = $row ? (int) $row->total_correct_solved : 0;

		return array(
			'total_attempts'            => $total,
			'completed_attempts'        => $completed,
			'in_progress_attempts'      => $in_progress,
			'passed_attempts'           => $passed,
			'pass_rate_percent'         => $pass_rate,
			'avg_percentage'            => $avg_pct,
			'best_percentage'           => $best_pct,
			'total_questions_solved'    => $q_total,
			'total_questions_attempted' => $q_attempted,
			'total_correct_solved'      => $q_correct,
		);
	}

	/**
	 * Retrieve paginated student examination history.
	 *
	 * @param int $user_id WordPress User ID.
	 * @param int $limit Max items to return.
	 * @param int $offset Pagination offset.
	 * @return array
	 */
	public static function get_user_attempt_history( $user_id, $limit = 20, $offset = 0 ) {
		global $wpdb;

		$table_attempts = $wpdb->prefix . 'iaq_quiz_attempts';
		$table_quizzes  = $wpdb->prefix . 'iaq_quizzes';

		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT a.*, q.title as quiz_title, q.quiz_type, q.exam_category
				 FROM {$table_attempts} a
				 JOIN {$table_quizzes} q ON a.quiz_id = q.id
				 WHERE a.user_id = %d
				 ORDER BY a.id DESC
				 LIMIT %d OFFSET %d",
				$user_id,
				$limit,
				$offset
			)
		);

		$history = array();
		if ( $rows ) {
			foreach ( $rows as $r ) {
				$mins = floor( $r->time_spent_seconds / 60 );
				$secs = $r->time_spent_seconds % 60;
				$history[] = array(
					'id'                   => (int) $r->id,
					'quiz_id'              => (int) $r->quiz_id,
					'quiz_title'           => $r->quiz_title,
					'quiz_type'            => $r->quiz_type,
					'exam_category'        => $r->exam_category,
					'status'               => $r->status,
					'start_time'           => $r->start_time,
					'end_time'             => isset( $r->end_time ) ? $r->end_time : '',
					'time_spent_formatted' => sprintf( '%02dm %02ds', $mins, $secs ),
					'score'                => (float) $r->score,
					'total_marks'          => (float) $r->total_marks,
					'percentage'           => (float) $r->percentage,
					'passed'               => (bool) $r->passed,
					'total_questions'      => (int) $r->total_questions,
					'correct_answers'      => (int) $r->correct_answers,
				);
			}
		}

		return $history;
	}

	/**
	 * Retrieve chronological performance trend data points for candidate trend charts.
	 * Returns up to $limit recent completed attempt scores ordered chronologically.
	 *
	 * @param int $user_id WordPress User ID.
	 * @param int $limit Number of points to return (default 6).
	 * @return array
	 */
	public static function get_user_performance_trend( $user_id, $limit = 6 ) {
		global $wpdb;

		if ( ! $user_id || $user_id <= 0 ) {
			return array();
		}

		$table_attempts = $wpdb->prefix . 'iaq_quiz_attempts';
		$table_quizzes  = $wpdb->prefix . 'iaq_quizzes';

		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT a.id, a.percentage, a.score, a.total_marks, a.start_time, q.title as quiz_title
				 FROM {$table_attempts} a
				 JOIN {$table_quizzes} q ON a.quiz_id = q.id
				 WHERE a.user_id = %d AND a.status = 'completed'
				 ORDER BY a.id DESC LIMIT %d",
				$user_id,
				max( 2, absint( $limit ) )
			)
		);

		if ( empty( $rows ) ) {
			return array();
		}

		// Reverse so points are in chronological order (oldest to newest)
		$rows = array_reverse( $rows );

		$trend = array();
		foreach ( $rows as $r ) {
			$ts = strtotime( $r->start_time );
			$trend[] = array(
				'attempt_id' => (int) $r->id,
				'percentage' => round( (float) $r->percentage, 1 ),
				'score'      => (float) $r->score,
				'max_score'  => (float) $r->total_marks,
				'label'      => function_exists( 'date_i18n' ) ? date_i18n( 'M d', $ts ) : date( 'M d', $ts ),
				'month'      => function_exists( 'date_i18n' ) ? date_i18n( 'M Y', $ts ) : date( 'M Y', $ts ),
				'quiz_title' => $r->quiz_title,
			);
		}

		return $trend;
	}

	/**
	 * Retrieve student's current active in-progress examination (if any).
	 *
	 * @param int $user_id WordPress User ID.
	 * @return array|null
	 */
	public static function get_user_active_attempt( $user_id ) {
		global $wpdb;

		$table_attempts = $wpdb->prefix . 'iaq_quiz_attempts';
		$table_quizzes  = $wpdb->prefix . 'iaq_quizzes';
		$table_answers  = $wpdb->prefix . 'iaq_attempt_answers';

		$row = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT a.*, q.title as quiz_title, q.duration_minutes, q.exam_category, q.total_questions, q.quiz_type
				 FROM {$table_attempts} a
				 JOIN {$table_quizzes} q ON a.quiz_id = q.id
				 WHERE a.user_id = %d AND a.status = 'in_progress'
				 ORDER BY a.id DESC LIMIT 1",
				$user_id
			)
		);

		if ( ! $row ) {
			return null;
		}

		$attempt_id          = (int) $row->id;
		$attempted_questions = (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(*) FROM {$table_answers} WHERE attempt_id = %d AND selected_option IS NOT NULL AND selected_option != ''",
				$attempt_id
			)
		);

		$total_questions = isset( $row->total_questions ) ? (int) $row->total_questions : 0;
		if ( $total_questions <= 0 && ! empty( $row->quiz_id ) ) {
			$table_qq        = $wpdb->prefix . 'iaq_quiz_questions';
			$total_questions = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$table_qq} WHERE quiz_id = %d", (int) $row->quiz_id ) );
		}

		return array(
			'attempt_id'          => $attempt_id,
			'quiz_id'             => (int) $row->quiz_id,
			'quiz_title'          => $row->quiz_title,
			'quiz_type'           => isset( $row->quiz_type ) ? $row->quiz_type : 'practice',
			'exam_category'       => $row->exam_category,
			'start_time'          => $row->start_time,
			'duration_minutes'    => (int) $row->duration_minutes,
			'time_spent_seconds'  => isset( $row->time_spent_seconds ) ? (int) $row->time_spent_seconds : 0,
			'total_questions'     => $total_questions,
			'attempted_questions' => $attempted_questions,
		);
	}

	/**
	 * Retrieve cumulative subject mastery across all completed examinations of a candidate.
	 *
	 * @param int $user_id WordPress User ID.
	 * @return array
	 */
	public static function get_user_overall_subject_mastery( $user_id ) {
		$user_id = absint( $user_id );
		if ( ! $user_id ) {
			return array();
		}

		if ( isset( self::$mastery_cache[ $user_id ] ) ) {
			return self::$mastery_cache[ $user_id ];
		}

		global $wpdb;

		$table_attempts  = $wpdb->prefix . 'iaq_quiz_attempts';
		$table_answers   = $wpdb->prefix . 'iaq_attempt_answers';
		$table_questions = $wpdb->prefix . 'iaq_questions';
		$table_subjects  = $wpdb->prefix . 'iaq_subjects';
		$table_quizzes   = $wpdb->prefix . 'iaq_quizzes';

		if ( class_exists( 'Mock_WPDB', false ) && ( $wpdb instanceof Mock_WPDB ) ) {
			$rows = $wpdb->get_results(
				$wpdb->prepare(
					"SELECT ans.selected_option, ans.is_correct, ans.marks_awarded,
					        q.subject_id, s.name as subject_name
					 FROM {$table_answers} ans
					 JOIN {$table_attempts} a ON ans.attempt_id = a.id
					 JOIN {$table_questions} q ON ans.question_id = q.id
					 LEFT JOIN {$table_subjects} s ON q.subject_id = s.id
					 WHERE a.user_id = %d AND a.status = 'completed'",
					$user_id
				)
			);

			$mastery = array();
			if ( $rows ) {
				foreach ( $rows as $r ) {
					$subj_id   = $r->subject_id ? (int) $r->subject_id : 0;
					$subj_name = ! empty( $r->subject_name ) ? $r->subject_name : __( 'General Agriculture', 'indianagri-quiz-engine' );

					if ( ! isset( $mastery[ $subj_id ] ) ) {
						$mastery[ $subj_id ] = array(
							'subject_id'       => $subj_id,
							'subject_name'     => $subj_name,
							'total_questions'  => 0,
							'attempted'        => 0,
							'correct'          => 0,
							'incorrect'        => 0,
							'accuracy_percent' => 0.0,
							'mastery_level'    => 'weak',
							'mastery_label'    => __( 'Needs Revision', 'indianagri-quiz-engine' ),
						);
					}

					$mastery[ $subj_id ]['total_questions']++;
					if ( ! empty( $r->selected_option ) ) {
						$mastery[ $subj_id ]['attempted']++;
						if ( 1 == $r->is_correct ) {
							$mastery[ $subj_id ]['correct']++;
						} else {
							$mastery[ $subj_id ]['incorrect']++;
						}
					}
				}

				foreach ( $mastery as $k => $m ) {
					$acc = $m['total_questions'] > 0 ? ( $m['correct'] / $m['total_questions'] ) * 100 : 0.0;
					$mastery[ $k ]['accuracy_percent'] = round( $acc, 1 );
					if ( $acc >= 75 ) {
						$mastery[ $k ]['mastery_level'] = 'strong';
						$mastery[ $k ]['mastery_label'] = __( 'Mastered', 'indianagri-quiz-engine' );
					} elseif ( $acc >= 50 ) {
						$mastery[ $k ]['mastery_level'] = 'moderate';
						$mastery[ $k ]['mastery_label'] = __( 'Proficient', 'indianagri-quiz-engine' );
					} else {
						$mastery[ $k ]['mastery_level'] = 'weak';
						$mastery[ $k ]['mastery_label'] = __( 'Needs Revision', 'indianagri-quiz-engine' );
					}
					$mastery[ $k ]['recommended_quiz'] = self::get_subject_recommended_quiz( (int) $m['subject_id'] );
				}

				uasort( $mastery, function( $a, $b ) {
					return $b['total_questions'] - $a['total_questions'];
				} );
			}

			$result = array_values( $mastery );
			self::$mastery_cache[ $user_id ] = $result;
			return $result;
		}

		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT COALESCE(q.subject_id, 0) AS subj_id,
				        COALESCE(s.name, '') AS subject_name,
				        COUNT(ans.id) AS total_questions,
				        SUM(CASE WHEN ans.selected_option IS NOT NULL AND ans.selected_option != '' THEN 1 ELSE 0 END) AS attempted,
				        SUM(CASE WHEN ans.selected_option IS NOT NULL AND ans.selected_option != '' AND ans.is_correct = 1 THEN 1 ELSE 0 END) AS correct,
				        SUM(CASE WHEN ans.selected_option IS NOT NULL AND ans.selected_option != '' AND (ans.is_correct != 1 OR ans.is_correct IS NULL) THEN 1 ELSE 0 END) AS incorrect
				 FROM {$table_answers} ans
				 JOIN {$table_attempts} a ON ans.attempt_id = a.id
				 JOIN {$table_questions} q ON ans.question_id = q.id
				 LEFT JOIN {$table_subjects} s ON q.subject_id = s.id
				 WHERE a.user_id = %d AND a.status = 'completed'
				 GROUP BY COALESCE(q.subject_id, 0), s.name",
				$user_id
			)
		);

		$mastery = array();
		if ( $rows ) {
			$subject_ids = array();
			foreach ( $rows as $r ) {
				$subj_id   = (int) $r->subj_id;
				$subj_name = ! empty( $r->subject_name ) ? $r->subject_name : __( 'General Agriculture', 'indianagri-quiz-engine' );
				$total_q   = (int) $r->total_questions;
				$attempted = (int) $r->attempted;
				$correct   = (int) $r->correct;
				$incorrect = (int) $r->incorrect;
				$acc       = $total_q > 0 ? ( $correct / $total_q ) * 100 : 0.0;

				if ( $acc >= 75 ) {
					$level = 'strong';
					$label = __( 'Mastered', 'indianagri-quiz-engine' );
				} elseif ( $acc >= 50 ) {
					$level = 'moderate';
					$label = __( 'Proficient', 'indianagri-quiz-engine' );
				} else {
					$level = 'weak';
					$label = __( 'Needs Revision', 'indianagri-quiz-engine' );
				}

				if ( $subj_id > 0 ) {
					$subject_ids[] = $subj_id;
				}

				$mastery[ $subj_id ] = array(
					'subject_id'       => $subj_id,
					'subject_name'     => $subj_name,
					'total_questions'  => $total_q,
					'attempted'        => $attempted,
					'correct'          => $correct,
					'incorrect'        => $incorrect,
					'accuracy_percent' => round( $acc, 1 ),
					'mastery_level'    => $level,
					'mastery_label'    => $label,
					'recommended_quiz' => null,
				);
			}

			// Batch-fetch recommended published quizzes for all subject_ids in 1 SQL query.
			$rec_map = array();
			if ( ! empty( $subject_ids ) ) {
				$ph       = implode( ',', array_fill( 0, count( $subject_ids ), '%d' ) );
				$rec_rows = $wpdb->get_results(
					$wpdb->prepare(
						"SELECT q.subject_id, q.id, q.title, q.quiz_type, q.exam_category, q.duration_minutes, q.total_questions
						 FROM {$table_quizzes} q
						 INNER JOIN (
						     SELECT subject_id, MAX(id) AS max_id
						     FROM {$table_quizzes}
						     WHERE subject_id IN ({$ph}) AND status = 'published'
						     GROUP BY subject_id
						 ) latest ON q.id = latest.max_id",
						$subject_ids
					)
				);
				if ( is_array( $rec_rows ) ) {
					foreach ( $rec_rows as $rr ) {
						$rec_map[ (int) $rr->subject_id ] = $rr;
					}
				}
			}

			foreach ( $mastery as $k => $m ) {
				$sid = (int) $m['subject_id'];
				if ( isset( $rec_map[ $sid ] ) ) {
					$mastery[ $k ]['recommended_quiz'] = $rec_map[ $sid ];
				} elseif ( $sid > 0 ) {
					$mastery[ $k ]['recommended_quiz'] = self::get_subject_recommended_quiz( $sid );
				}
			}

			uasort( $mastery, function( $a, $b ) {
				return $b['total_questions'] - $a['total_questions'];
			} );
		}

		$result = array_values( $mastery );
		self::$mastery_cache[ $user_id ] = $result;
		return $result;
	}

	/**
	 * Find a published practice set or quiz recommended for revising a specific subject.
	 *
	 * @param int $subject_id Agricultural subject ID.
	 * @return object|null
	 */
	public static function get_subject_recommended_quiz( $subject_id ) {
		global $wpdb;

		if ( ! $subject_id ) {
			return null;
		}

		$table_quizzes = $wpdb->prefix . 'iaq_quizzes';

		// Direct match on subject_id.
		$quiz = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT id, title, quiz_type, exam_category, duration_minutes, total_questions 
				 FROM {$table_quizzes}
				 WHERE subject_id = %d AND status = 'published'
				 ORDER BY id DESC LIMIT 1",
				$subject_id
			)
		);

		if ( $quiz ) {
			return $quiz;
		}

		// Match via linked questions.
		$table_qq = $wpdb->prefix . 'iaq_quiz_questions';
		$table_q  = $wpdb->prefix . 'iaq_questions';

		$quiz_row = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT q.id, q.title, q.quiz_type, q.exam_category, q.duration_minutes, q.total_questions
				 FROM {$table_quizzes} q
				 JOIN {$table_qq} qq ON q.id = qq.quiz_id
				 JOIN {$table_q} qu ON qq.question_id = qu.id
				 WHERE qu.subject_id = %d AND q.status = 'published'
				 ORDER BY q.id DESC LIMIT 1",
				$subject_id
			)
		);

		return $quiz_row ? $quiz_row : null;
	}

	/**
	 * Retrieve personalized continue-practising quizzes based on actual database records.
	 * Prioritizes:
	 * 1. Current in-progress attempts (to resume)
	 * 2. Recently taken quizzes (to retake/reinforce)
	 * 3. Fresh recommended published practice sets
	 *
	 * @param int $user_id WordPress User ID.
	 * @param int $limit Max items to return.
	 * @return array
	 */
	public static function get_user_continue_practicing_quizzes( $user_id, $limit = 4 ) {
		global $wpdb;

		$table_quizzes  = $wpdb->prefix . 'iaq_quizzes';
		$table_attempts = $wpdb->prefix . 'iaq_quiz_attempts';

		$continue_items = array();
		$seen_quiz_ids  = array();

		if ( $user_id > 0 ) {
			// 1. In-progress attempts.
			$active_rows = $wpdb->get_results(
				$wpdb->prepare(
					"SELECT a.id as attempt_id, a.quiz_id, a.start_time, a.status as attempt_status,
					        q.title, q.quiz_type, q.exam_category, q.total_questions, q.total_marks, q.duration_minutes, q.access_type
					 FROM {$table_attempts} a
					 JOIN {$table_quizzes} q ON a.quiz_id = q.id
					 WHERE a.user_id = %d AND a.status = 'in_progress' AND q.status = 'published'
					 ORDER BY a.id DESC LIMIT %d",
					$user_id,
					$limit
				)
			);

			if ( $active_rows ) {
				foreach ( $active_rows as $row ) {
					$qid = (int) $row->quiz_id;
					$seen_quiz_ids[ $qid ] = true;
					$continue_items[] = array(
						'quiz_id'          => $qid,
						'attempt_id'       => (int) $row->attempt_id,
						'title'            => $row->title,
						'quiz_type'        => $row->quiz_type,
						'exam_category'    => $row->exam_category,
						'total_questions'  => (int) $row->total_questions,
						'total_marks'      => (float) $row->total_marks,
						'duration_minutes' => (int) $row->duration_minutes,
						'access_type'      => $row->access_type,
						'status'           => 'in_progress',
						'badge_text'       => __( 'In Progress', 'indianagri-quiz-engine' ),
						'action_label'     => __( 'Resume Attempt', 'indianagri-quiz-engine' ),
						'action_type'      => 'resume',
						'last_date'        => $row->start_time,
					);
					if ( count( $continue_items ) >= $limit ) {
						return $continue_items;
					}
				}
			}

			// 2. Recently completed attempts.
			$recent_completed = $wpdb->get_results(
				$wpdb->prepare(
					"SELECT a.id as attempt_id, a.quiz_id, a.score, a.total_marks as scored_out_of, a.percentage, a.passed, a.start_time,
					        q.title, q.quiz_type, q.exam_category, q.total_questions, q.total_marks, q.duration_minutes, q.access_type
					 FROM {$table_attempts} a
					 JOIN {$table_quizzes} q ON a.quiz_id = q.id
					 WHERE a.user_id = %d AND a.status = 'completed' AND q.status = 'published'
					 ORDER BY a.id DESC LIMIT %d",
					$user_id,
					$limit * 2
				)
			);

			if ( $recent_completed ) {
				foreach ( $recent_completed as $row ) {
					$qid = (int) $row->quiz_id;
					if ( isset( $seen_quiz_ids[ $qid ] ) ) {
						continue;
					}
					$seen_quiz_ids[ $qid ] = true;
					$continue_items[] = array(
						'quiz_id'          => $qid,
						'attempt_id'       => (int) $row->attempt_id,
						'title'            => $row->title,
						'quiz_type'        => $row->quiz_type,
						'exam_category'    => $row->exam_category,
						'total_questions'  => (int) $row->total_questions,
						'total_marks'      => (float) $row->total_marks,
						'duration_minutes' => (int) $row->duration_minutes,
						'access_type'      => $row->access_type,
						'status'           => 'completed',
						'percentage'       => (float) $row->percentage,
						'score'            => (float) $row->score,
						'passed'           => (bool) $row->passed,
						'badge_text'       => sprintf( __( 'Last Score: %s%%', 'indianagri-quiz-engine' ), (float) $row->percentage ),
						'action_label'     => __( 'Practice Again', 'indianagri-quiz-engine' ),
						'action_type'      => 'retake',
						'last_date'        => $row->start_time,
					);
					if ( count( $continue_items ) >= $limit ) {
						return $continue_items;
					}
				}
			}
		}

		// 3. Recommended published quizzes based on weak subjects and eligible content.
		$remaining_needed = $limit - count( $continue_items );
		if ( $remaining_needed > 0 ) {
			// Find student's weak subjects to personalize recommendations
			$weak_subject_ids = array();
			if ( $user_id > 0 ) {
				$mastery = self::get_user_overall_subject_mastery( $user_id );
				foreach ( $mastery as $m ) {
					if ( 'weak' === $m['mastery_level'] && ! empty( $m['subject_id'] ) ) {
						$weak_subject_ids[] = (int) $m['subject_id'];
					}
				}
			}

			// First priority: Quizzes matching student's weak subjects
			if ( ! empty( $weak_subject_ids ) ) {
				$placeholders = implode( ',', array_fill( 0, count( $weak_subject_ids ), '%d' ) );
				$weak_quizzes = $wpdb->get_results(
					$wpdb->prepare(
						"SELECT q.id as quiz_id, q.title, q.quiz_type, q.exam_category, q.total_questions, q.total_marks, q.duration_minutes, q.access_type
						 FROM {$table_quizzes} q
						 WHERE q.status = 'published' AND q.is_custom = 0 AND q.subject_id IN ($placeholders)
						 ORDER BY q.id DESC LIMIT %d",
						array_merge( $weak_subject_ids, array( $limit ) )
					)
				);

				if ( $weak_quizzes ) {
					foreach ( $weak_quizzes as $row ) {
						$qid = (int) $row->quiz_id;
						if ( isset( $seen_quiz_ids[ $qid ] ) ) {
							continue;
						}

						// Check accessibility: exclude premium quizzes if inaccessible
						if ( 'premium' === $row->access_type ) {
							$ent = IAQ_Access_Control::check_user_entitlement( $user_id, $qid );
							if ( ! $ent['allowed'] ) {
								continue;
							}
						}

						$seen_quiz_ids[ $qid ] = true;
						$continue_items[] = array(
							'quiz_id'          => $qid,
							'attempt_id'       => 0,
							'title'            => $row->title,
							'quiz_type'        => $row->quiz_type,
							'exam_category'    => $row->exam_category,
							'total_questions'  => (int) $row->total_questions,
							'total_marks'      => (float) $row->total_marks,
							'duration_minutes' => (int) $row->duration_minutes,
							'access_type'      => $row->access_type,
							'status'           => 'not_attempted',
							'badge_text'       => __( 'Weak Area Focus', 'indianagri-quiz-engine' ),
							'action_label'     => __( 'Practice Weak Subject', 'indianagri-quiz-engine' ),
							'action_type'      => 'start',
							'last_date'        => '',
						);
						if ( count( $continue_items ) >= $limit ) {
							return $continue_items;
						}
					}
				}
			}

			// General published quizzes that student has access to
			$all_published = $wpdb->get_results(
				$wpdb->prepare(
					"SELECT q.id as quiz_id, q.title, q.quiz_type, q.exam_category, q.total_questions, q.total_marks, q.duration_minutes, q.access_type
					 FROM {$table_quizzes} q
					 WHERE q.status = 'published' AND q.is_custom = 0
					 ORDER BY q.id DESC LIMIT %d",
					$limit * 4
				)
			);

			if ( $all_published ) {
				foreach ( $all_published as $row ) {
					$qid = (int) $row->quiz_id;
					if ( isset( $seen_quiz_ids[ $qid ] ) ) {
						continue;
					}

					// Check accessibility: exclude premium quizzes if inaccessible
					if ( 'premium' === $row->access_type ) {
						$ent = IAQ_Access_Control::check_user_entitlement( $user_id, $qid );
						if ( ! $ent['allowed'] ) {
							continue;
						}
					}

					$seen_quiz_ids[ $qid ] = true;
					$continue_items[] = array(
						'quiz_id'          => $qid,
						'attempt_id'       => 0,
						'title'            => $row->title,
						'quiz_type'        => $row->quiz_type,
						'exam_category'    => $row->exam_category,
						'total_questions'  => (int) $row->total_questions,
						'total_marks'      => (float) $row->total_marks,
						'duration_minutes' => (int) $row->duration_minutes,
						'access_type'      => $row->access_type,
						'status'           => 'not_attempted',
						'badge_text'       => __( 'Recommended', 'indianagri-quiz-engine' ),
						'action_label'     => __( 'Start Practice', 'indianagri-quiz-engine' ),
						'action_type'      => 'start',
						'last_date'        => '',
					);
					if ( count( $continue_items ) >= $limit ) {
						break;
					}
				}
			}
		}

		return $continue_items;
	}
}

