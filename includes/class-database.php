<?php
/**
 * Database installer, schema manager, and migration handler.
 *
 * @package IndianAgri_Quiz_Engine
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class IAQ_Database
 */
class IAQ_Database {

	/**
	 * Get table names.
	 *
	 * @param string $table Short table key.
	 * @return string Full table name with prefix.
	 */
	public static function get_table_name( $table ) {
		global $wpdb;

		$tables = array(
			'subjects'           => $wpdb->prefix . 'iaq_subjects',
			'topics'             => $wpdb->prefix . 'iaq_topics',
			'examinations'       => $wpdb->prefix . 'iaq_examinations',
			'questions'          => $wpdb->prefix . 'iaq_questions',
			'quizzes'            => $wpdb->prefix . 'iaq_quizzes',
			'quiz_questions'     => $wpdb->prefix . 'iaq_quiz_questions',
			'quiz_attempts'      => $wpdb->prefix . 'iaq_quiz_attempts',
			'attempt_answers'    => $wpdb->prefix . 'iaq_attempt_answers',
			'subscription_plans' => $wpdb->prefix . 'iaq_subscription_plans',
			'user_subscriptions' => $wpdb->prefix . 'iaq_user_subscriptions',
			'bookmarks'            => $wpdb->prefix . 'iaq_bookmarks',
			'wrong_notebook'       => $wpdb->prefix . 'iaq_wrong_notebook',
			'study_activity'       => $wpdb->prefix . 'iaq_study_activity',
			'books'                => $wpdb->prefix . 'iaq_books',
			'book_quizzes'         => $wpdb->prefix . 'iaq_book_quizzes',
			'exam_subjects'        => $wpdb->prefix . 'iaq_exam_subjects',
			'exam_subject_titles'  => $wpdb->prefix . 'iaq_exam_subject_titles',
			'exam_subject_quizzes' => $wpdb->prefix . 'iaq_exam_subject_quizzes',
			'mock_categories'          => $wpdb->prefix . 'iaq_mock_categories',
			'mock_series'              => $wpdb->prefix . 'iaq_mock_series',
			'mock_vacancies'           => $wpdb->prefix . 'iaq_mock_vacancies',
			'mock_states_universities' => $wpdb->prefix . 'iaq_mock_states_universities',
			'mock_test_relations'      => $wpdb->prefix . 'iaq_mock_test_relations',
			'courses'                  => $wpdb->prefix . 'iaq_courses',
			'course_semesters'         => $wpdb->prefix . 'iaq_course_semesters',
			'course_subjects'          => $wpdb->prefix . 'iaq_course_subjects',
			'course_units'             => $wpdb->prefix . 'iaq_course_units',
			'course_topics'            => $wpdb->prefix . 'iaq_course_topics',
			'course_topic_quizzes'     => $wpdb->prefix . 'iaq_course_topic_quizzes',
			'course_progress'          => $wpdb->prefix . 'iaq_course_progress',
		);

		return isset( $tables[ $table ] ) ? $tables[ $table ] : '';
	}

	/**
	 * Create or upgrade all custom plugin database tables using dbDelta.
	 */
	public static function create_tables() {
		global $wpdb;

		$charset_collate = $wpdb->get_charset_collate();

		$table_subjects           = self::get_table_name( 'subjects' );
		$table_topics             = self::get_table_name( 'topics' );
		$table_examinations       = self::get_table_name( 'examinations' );
		$table_questions          = self::get_table_name( 'questions' );
		$table_quizzes            = self::get_table_name( 'quizzes' );
		$table_quiz_questions     = self::get_table_name( 'quiz_questions' );
		$table_quiz_attempts      = self::get_table_name( 'quiz_attempts' );
		$table_attempt_answers    = self::get_table_name( 'attempt_answers' );
		$table_subscription_plans = self::get_table_name( 'subscription_plans' );
		$table_user_subscriptions = self::get_table_name( 'user_subscriptions' );
		$table_bookmarks          = self::get_table_name( 'bookmarks' );
		$table_wrong_notebook     = self::get_table_name( 'wrong_notebook' );
		$table_study_activity     = self::get_table_name( 'study_activity' );
		$table_books              = self::get_table_name( 'books' );
		$table_book_quizzes       = self::get_table_name( 'book_quizzes' );
		$table_exam_subjects      = self::get_table_name( 'exam_subjects' );
		$table_exam_subject_titles = self::get_table_name( 'exam_subject_titles' );
		$table_exam_subject_quizzes = self::get_table_name( 'exam_subject_quizzes' );
		$table_mock_categories      = self::get_table_name( 'mock_categories' );
		$table_mock_series          = self::get_table_name( 'mock_series' );
		$table_mock_vacancies       = self::get_table_name( 'mock_vacancies' );
		$table_mock_states_univs    = self::get_table_name( 'mock_states_universities' );
		$table_mock_test_relations  = self::get_table_name( 'mock_test_relations' );
		$table_courses              = self::get_table_name( 'courses' );
		$table_course_semesters     = self::get_table_name( 'course_semesters' );
		$table_course_subjects      = self::get_table_name( 'course_subjects' );
		$table_course_units         = self::get_table_name( 'course_units' );
		$table_course_topics        = self::get_table_name( 'course_topics' );
		$table_course_topic_quizzes = self::get_table_name( 'course_topic_quizzes' );
		$table_course_progress      = self::get_table_name( 'course_progress' );

		// dbDelta requires specific syntax (2 spaces after PRIMARY KEY, lowercase types, uppercase keywords).
		$sql = "
CREATE TABLE {$table_subjects} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  name varchar(191) NOT NULL,
  slug varchar(191) NOT NULL,
  description text DEFAULT NULL,
  created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY  (id),
  UNIQUE KEY uq_slug (slug)
) {$charset_collate};

CREATE TABLE {$table_topics} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  subject_id bigint(20) unsigned NOT NULL,
  name varchar(191) NOT NULL,
  slug varchar(191) NOT NULL,
  description text DEFAULT NULL,
  created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY  (id),
  KEY idx_subject_id (subject_id),
  KEY idx_slug (slug)
) {$charset_collate};

CREATE TABLE {$table_examinations} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  name varchar(191) NOT NULL,
  slug varchar(191) NOT NULL,
  code varchar(50) DEFAULT NULL,
  description text DEFAULT NULL,
  instructions longtext DEFAULT NULL,
  category_id bigint(20) unsigned DEFAULT NULL,
  parent_id bigint(20) unsigned DEFAULT NULL,
  state_id bigint(20) unsigned DEFAULT NULL,
  university_id bigint(20) unsigned DEFAULT NULL,
  display_order int(11) NOT NULL DEFAULT 0,
  status enum('active','inactive','archived') NOT NULL DEFAULT 'active',
  created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY  (id),
  UNIQUE KEY uq_slug (slug),
  KEY idx_category (category_id),
  KEY idx_parent (parent_id),
  KEY idx_status (status)
) {$charset_collate};

CREATE TABLE {$table_questions} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  subject_id bigint(20) unsigned NOT NULL,
  topic_id bigint(20) unsigned DEFAULT NULL,
  exam_category varchar(100) NOT NULL DEFAULT 'General',
  difficulty enum('easy','medium','hard') NOT NULL DEFAULT 'medium',
  question_text longtext NOT NULL,
  option_a longtext NOT NULL,
  option_b longtext NOT NULL,
  option_c longtext NOT NULL,
  option_d longtext NOT NULL,
  correct_option char(1) NOT NULL,
  marks decimal(5,2) NOT NULL DEFAULT 1.00,
  negative_marks decimal(5,2) NOT NULL DEFAULT 0.00,
  explanation longtext DEFAULT NULL,
  status enum('draft','published','archived') NOT NULL DEFAULT 'published',
  created_by bigint(20) unsigned NOT NULL DEFAULT 0,
  created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY  (id),
  KEY idx_subject (subject_id),
  KEY idx_topic (topic_id),
  KEY idx_exam_category (exam_category),
  KEY idx_difficulty (difficulty),
  KEY idx_status (status)
) {$charset_collate};

CREATE TABLE {$table_quizzes} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  title varchar(255) NOT NULL,
  slug varchar(191) NOT NULL,
  description longtext DEFAULT NULL,
  quiz_type enum('practice','mock','previous_year') NOT NULL DEFAULT 'practice',
  subject_id bigint(20) unsigned DEFAULT NULL,
  topic_id bigint(20) unsigned DEFAULT NULL,
  subject_main_title_id bigint(20) unsigned NOT NULL DEFAULT 0,
  exam_category varchar(100) NOT NULL DEFAULT 'General',
  total_questions int(11) NOT NULL DEFAULT 0,
  total_marks decimal(7,2) NOT NULL DEFAULT 0.00,
  duration_minutes int(11) NOT NULL DEFAULT 0,
  correct_marks decimal(5,2) NOT NULL DEFAULT 1.00,
  negative_marks decimal(5,2) NOT NULL DEFAULT 0.25,
  pass_percentage decimal(5,2) NOT NULL DEFAULT 40.00,
  shuffle_questions tinyint(1) NOT NULL DEFAULT 1,
  shuffle_options tinyint(1) NOT NULL DEFAULT 1,
  max_attempts int(11) NOT NULL DEFAULT 0,
  access_type enum('free','paid') NOT NULL DEFAULT 'free',
  wc_product_id bigint(20) unsigned DEFAULT NULL,
  instructions longtext DEFAULT NULL,
  show_answers_mode enum('immediate','after_submission','never') NOT NULL DEFAULT 'after_submission',
  pyq_year int(4) DEFAULT NULL,
  pyq_session varchar(50) DEFAULT NULL,
  pdf_attachment_url varchar(255) DEFAULT NULL,
  start_date datetime DEFAULT NULL,
  end_date datetime DEFAULT NULL,
  is_custom tinyint(1) NOT NULL DEFAULT 0,
  display_order int(11) NOT NULL DEFAULT 0,
  status enum('draft','published','archived') NOT NULL DEFAULT 'draft',
  created_by bigint(20) unsigned NOT NULL DEFAULT 0,
  created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY  (id),
  UNIQUE KEY uq_slug (slug),
  KEY idx_quiz_type (quiz_type),
  KEY idx_access_type (access_type),
  KEY idx_wc_product (wc_product_id),
  KEY idx_status (status),
  KEY idx_exam_cat (exam_category),
  KEY idx_subject_id (subject_id),
  KEY idx_subj_main_title (subject_main_title_id),
  KEY idx_status_type (status, quiz_type)
) {$charset_collate};

CREATE TABLE {$table_quiz_questions} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  quiz_id bigint(20) unsigned NOT NULL,
  question_id bigint(20) unsigned NOT NULL,
  question_order int(11) NOT NULL DEFAULT 0,
  custom_marks decimal(5,2) DEFAULT NULL,
  custom_negative_marks decimal(5,2) DEFAULT NULL,
  PRIMARY KEY  (id),
  UNIQUE KEY uq_quiz_question (quiz_id,question_id),
  KEY idx_quiz_id (quiz_id),
  KEY idx_question_id (question_id)
) {$charset_collate};

CREATE TABLE {$table_quiz_attempts} (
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
  KEY idx_user_quiz_id (user_id,quiz_id,id),
  KEY idx_quiz_status_rank (quiz_id,status,score,percentage,time_spent_seconds),
  KEY idx_status (status),
  KEY idx_user_id (user_id),
  UNIQUE KEY uq_attempt_token (attempt_token)
) {$charset_collate};

CREATE TABLE {$table_attempt_answers} (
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
) {$charset_collate};

CREATE TABLE {$table_subscription_plans} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  name varchar(191) NOT NULL,
  slug varchar(191) NOT NULL,
  description text DEFAULT NULL,
  price decimal(7,2) NOT NULL DEFAULT 0.00,
  currency varchar(10) NOT NULL DEFAULT 'INR',
  duration_value int(11) NOT NULL DEFAULT 1,
  duration_unit enum('days','months','years') NOT NULL DEFAULT 'months',
  access_type enum('all_access','exam_specific') NOT NULL DEFAULT 'all_access',
  max_devices tinyint(3) unsigned NOT NULL DEFAULT 1,
  included_exam_ids text DEFAULT NULL,
  wc_product_id bigint(20) unsigned DEFAULT NULL,
  is_featured tinyint(1) NOT NULL DEFAULT 0,
  display_order int(11) NOT NULL DEFAULT 0,
  features text DEFAULT NULL,
  status enum('active','inactive','archived') NOT NULL DEFAULT 'active',
  created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY  (id),
  UNIQUE KEY uq_slug (slug),
  KEY idx_access_type (access_type),
  KEY idx_wc_product (wc_product_id),
  KEY idx_status (status)
) {$charset_collate};

CREATE TABLE {$table_user_subscriptions} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  user_id bigint(20) unsigned NOT NULL,
  plan_id bigint(20) unsigned NOT NULL,
  plan_name_snapshot varchar(191) NOT NULL,
  price_snapshot decimal(7,2) NOT NULL DEFAULT 0.00,
  currency_snapshot varchar(10) NOT NULL DEFAULT 'INR',
  access_type_snapshot enum('all_access','exam_specific') NOT NULL DEFAULT 'all_access',
  max_devices_snapshot tinyint(3) unsigned NOT NULL DEFAULT 1,
  included_exam_ids_snapshot text DEFAULT NULL,
  start_date datetime NOT NULL,
  expiry_date datetime NOT NULL,
  wc_order_id bigint(20) unsigned DEFAULT NULL,
  payment_status varchar(50) NOT NULL DEFAULT 'completed',
  status enum('active','expired','cancelled','refunded') NOT NULL DEFAULT 'active',
  notes text DEFAULT NULL,
  created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY  (id),
  KEY idx_user_id (user_id),
  KEY idx_plan_id (plan_id),
  KEY idx_wc_order (wc_order_id),
  KEY idx_status (status),
  KEY idx_expiry (expiry_date),
  KEY idx_status_expiry (status, expiry_date),
  KEY idx_user_status_exp (user_id, status, expiry_date)
) {$charset_collate};

CREATE TABLE {$table_bookmarks} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  user_id bigint(20) unsigned NOT NULL,
  question_id bigint(20) unsigned NOT NULL,
  notes text DEFAULT NULL,
  created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY  (id),
  UNIQUE KEY uq_user_question (user_id,question_id),
  KEY idx_user_id (user_id),
  KEY idx_question_id (question_id)
) {$charset_collate};

CREATE TABLE {$table_wrong_notebook} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  user_id bigint(20) unsigned NOT NULL,
  question_id bigint(20) unsigned NOT NULL,
  last_attempt_id bigint(20) unsigned NOT NULL DEFAULT 0,
  times_incorrect int(11) NOT NULL DEFAULT 1,
  status enum('active','resolved','dismissed') NOT NULL DEFAULT 'active',
  notes text DEFAULT NULL,
  created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY  (id),
  UNIQUE KEY uq_user_question (user_id,question_id),
  KEY idx_user_status (user_id,status),
  KEY idx_question_id (question_id)
) {$charset_collate};

CREATE TABLE {$table_study_activity} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  user_id bigint(20) unsigned NOT NULL,
  activity_date date NOT NULL,
  activity_type varchar(50) NOT NULL DEFAULT 'quiz_completed',
  reference_id bigint(20) unsigned NOT NULL DEFAULT 0,
  questions_solved int(11) NOT NULL DEFAULT 0,
  time_spent_seconds int(11) NOT NULL DEFAULT 0,
  created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY  (id),
  UNIQUE KEY uq_user_date_ref (user_id,activity_date,reference_id),
  KEY idx_user_date (user_id,activity_date)
) {$charset_collate};

CREATE TABLE {$table_books} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  title varchar(255) NOT NULL,
  slug varchar(191) NOT NULL,
  author varchar(191) DEFAULT NULL,
  description text DEFAULT NULL,
  cover_image_url varchar(255) DEFAULT NULL,
  subject_id bigint(20) unsigned DEFAULT NULL,
  examination_id bigint(20) unsigned DEFAULT NULL,
  access_type enum('free','paid') NOT NULL DEFAULT 'free',
  display_order int(11) NOT NULL DEFAULT 0,
  status enum('draft','published','archived') NOT NULL DEFAULT 'published',
  created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY  (id),
  UNIQUE KEY uq_slug (slug),
  KEY idx_status (status),
  KEY idx_subject (subject_id),
  KEY idx_exam (examination_id)
) {$charset_collate};

CREATE TABLE {$table_book_quizzes} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  book_id bigint(20) unsigned NOT NULL,
  main_title_id bigint(20) unsigned NOT NULL DEFAULT 0,
  quiz_id bigint(20) unsigned NOT NULL,
  sort_order int(11) NOT NULL DEFAULT 0,
  created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY  (id),
  UNIQUE KEY uq_book_quiz (book_id,quiz_id),
  KEY idx_book_id (book_id),
  KEY idx_main_title (main_title_id),
  KEY idx_quiz_id (quiz_id),
  KEY idx_sort_order (sort_order)
) {$charset_collate};

CREATE TABLE {$table_exam_subjects} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  exam_id bigint(20) unsigned NOT NULL,
  subject_id bigint(20) unsigned NOT NULL,
  display_order int(11) NOT NULL DEFAULT 0,
  created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY  (id),
  UNIQUE KEY uq_exam_subject (exam_id,subject_id),
  KEY idx_exam_id (exam_id),
  KEY idx_subject_id (subject_id),
  KEY idx_display_order (display_order)
) {$charset_collate};

CREATE TABLE {$table_exam_subject_titles} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  exam_id bigint(20) unsigned NOT NULL DEFAULT 0,
  subject_id bigint(20) unsigned NOT NULL DEFAULT 0,
  book_id bigint(20) unsigned NOT NULL DEFAULT 0,
  title varchar(255) NOT NULL,
  slug varchar(191) DEFAULT NULL,
  description text DEFAULT NULL,
  display_order int(11) NOT NULL DEFAULT 0,
  status enum('active','inactive') NOT NULL DEFAULT 'active',
  created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY  (id),
  KEY idx_exam_subj (exam_id,subject_id),
  KEY idx_book_id (book_id),
  KEY idx_display_order (display_order),
  KEY idx_status (status)
) {$charset_collate};

CREATE TABLE {$table_exam_subject_quizzes} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  exam_id bigint(20) unsigned NOT NULL,
  subject_id bigint(20) unsigned NOT NULL,
  main_title_id bigint(20) unsigned NOT NULL DEFAULT 0,
  quiz_id bigint(20) unsigned NOT NULL,
  sort_order int(11) NOT NULL DEFAULT 0,
  created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY  (id),
  UNIQUE KEY uq_exam_subj_quiz (exam_id,subject_id,quiz_id),
  KEY idx_exam_subj (exam_id,subject_id),
  KEY idx_main_title (main_title_id),
  KEY idx_quiz_id (quiz_id),
  KEY idx_sort_order (sort_order)
) {$charset_collate};

CREATE TABLE {$table_mock_categories} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  name varchar(191) NOT NULL,
  slug varchar(191) NOT NULL,
  code varchar(50) DEFAULT NULL,
  description text DEFAULT NULL,
  icon varchar(100) DEFAULT 'dashicons-awards',
  badge_text varchar(50) DEFAULT NULL,
  display_order int(11) NOT NULL DEFAULT 0,
  status enum('active','inactive') NOT NULL DEFAULT 'active',
  created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY  (id),
  UNIQUE KEY uq_slug (slug),
  KEY idx_display_order (display_order),
  KEY idx_status (status)
) {$charset_collate};

CREATE TABLE {$table_mock_series} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  category_id bigint(20) unsigned NOT NULL,
  exam_id bigint(20) unsigned DEFAULT NULL,
  subject_id bigint(20) unsigned DEFAULT NULL,
  title varchar(255) NOT NULL,
  slug varchar(191) NOT NULL,
  description text DEFAULT NULL,
  total_tests int(11) NOT NULL DEFAULT 0,
  access_type enum('free','paid') NOT NULL DEFAULT 'free',
  display_order int(11) NOT NULL DEFAULT 0,
  status enum('draft','published','archived') NOT NULL DEFAULT 'published',
  created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY  (id),
  UNIQUE KEY uq_slug (slug),
  KEY idx_category (category_id),
  KEY idx_exam (exam_id),
  KEY idx_subject (subject_id)
) {$charset_collate};

CREATE TABLE {$table_mock_vacancies} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  exam_id bigint(20) unsigned NOT NULL,
  title varchar(191) NOT NULL,
  slug varchar(191) NOT NULL,
  description text DEFAULT NULL,
  posts_count int(11) NOT NULL DEFAULT 0,
  display_order int(11) NOT NULL DEFAULT 0,
  status enum('active','inactive') NOT NULL DEFAULT 'active',
  created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY  (id),
  UNIQUE KEY uq_slug (slug),
  KEY idx_exam_id (exam_id),
  KEY idx_status (status)
) {$charset_collate};

CREATE TABLE {$table_mock_states_univs} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  entity_type enum('state','university','type') NOT NULL DEFAULT 'state',
  name varchar(191) NOT NULL,
  slug varchar(191) NOT NULL,
  code varchar(50) DEFAULT NULL,
  description text DEFAULT NULL,
  display_order int(11) NOT NULL DEFAULT 0,
  status enum('active','inactive') NOT NULL DEFAULT 'active',
  created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY  (id),
  UNIQUE KEY uq_type_slug (entity_type,slug),
  KEY idx_entity_type (entity_type),
  KEY idx_status (status)
) {$charset_collate};

CREATE TABLE {$table_mock_test_relations} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  quiz_id bigint(20) unsigned NOT NULL,
  category_id bigint(20) unsigned NOT NULL,
  exam_id bigint(20) unsigned DEFAULT NULL,
  sub_exam_id bigint(20) unsigned DEFAULT NULL,
  subject_id bigint(20) unsigned DEFAULT NULL,
  vacancy_id bigint(20) unsigned DEFAULT NULL,
  state_id bigint(20) unsigned DEFAULT NULL,
  university_id bigint(20) unsigned DEFAULT NULL,
  series_id bigint(20) unsigned DEFAULT NULL,
  sort_order int(11) NOT NULL DEFAULT 0,
  created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY  (id),
  KEY idx_quiz_id (quiz_id),
  KEY idx_category_id (category_id),
  KEY idx_cat_quiz (category_id,quiz_id),
  KEY idx_exam_id (exam_id),
  KEY idx_sub_exam_id (sub_exam_id),
  KEY idx_subject_id (subject_id),
  KEY idx_vacancy_id (vacancy_id),
  KEY idx_state_id (state_id),
  KEY idx_series_id (series_id),
  KEY idx_sort_order (sort_order)
) {$charset_collate};

CREATE TABLE {$table_courses} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  title varchar(255) NOT NULL,
  slug varchar(191) NOT NULL,
  code varchar(60) DEFAULT NULL,
  thumbnail_url varchar(500) DEFAULT NULL,
  description longtext DEFAULT NULL,
  category varchar(120) DEFAULT 'Degree Program',
  duration varchar(120) DEFAULT NULL,
  instructor varchar(150) DEFAULT NULL,
  learning_objectives longtext DEFAULT NULL,
  access_type enum('free','membership') NOT NULL DEFAULT 'membership',
  display_order int(11) NOT NULL DEFAULT 0,
  status enum('draft','published','archived') NOT NULL DEFAULT 'draft',
  created_by bigint(20) unsigned NOT NULL DEFAULT 0,
  created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY  (id),
  UNIQUE KEY uq_slug (slug),
  KEY idx_status (status),
  KEY idx_access_type (access_type),
  KEY idx_display_order (display_order)
) {$charset_collate};

CREATE TABLE {$table_course_semesters} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  course_id bigint(20) unsigned NOT NULL,
  title varchar(255) NOT NULL,
  description text DEFAULT NULL,
  sort_order int(11) NOT NULL DEFAULT 0,
  status enum('active','inactive') NOT NULL DEFAULT 'active',
  created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY  (id),
  KEY idx_course_id (course_id),
  KEY idx_sort_order (sort_order)
) {$charset_collate};

CREATE TABLE {$table_course_subjects} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  course_id bigint(20) unsigned NOT NULL,
  semester_id bigint(20) unsigned NOT NULL,
  linked_subject_id bigint(20) unsigned DEFAULT NULL,
  title varchar(255) NOT NULL,
  code varchar(60) DEFAULT NULL,
  description text DEFAULT NULL,
  sort_order int(11) NOT NULL DEFAULT 0,
  status enum('active','inactive') NOT NULL DEFAULT 'active',
  created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY  (id),
  KEY idx_course_id (course_id),
  KEY idx_semester_id (semester_id),
  KEY idx_sort_order (sort_order)
) {$charset_collate};

CREATE TABLE {$table_course_units} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  course_id bigint(20) unsigned NOT NULL,
  semester_id bigint(20) unsigned NOT NULL,
  subject_id bigint(20) unsigned NOT NULL,
  title varchar(255) NOT NULL,
  description text DEFAULT NULL,
  sort_order int(11) NOT NULL DEFAULT 0,
  status enum('active','inactive') NOT NULL DEFAULT 'active',
  created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY  (id),
  KEY idx_course_id (course_id),
  KEY idx_subject_id (subject_id),
  KEY idx_sort_order (sort_order)
) {$charset_collate};

CREATE TABLE {$table_course_topics} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  course_id bigint(20) unsigned NOT NULL,
  semester_id bigint(20) unsigned NOT NULL,
  subject_id bigint(20) unsigned NOT NULL,
  unit_id bigint(20) unsigned NOT NULL,
  title varchar(255) NOT NULL,
  slug varchar(191) NOT NULL,
  study_notes longtext DEFAULT NULL,
  exam_points longtext DEFAULT NULL,
  pdf_url varchar(500) DEFAULT NULL,
  video_url varchar(500) DEFAULT NULL,
  youtube_url varchar(500) DEFAULT NULL,
  diagram_urls longtext DEFAULT NULL,
  quiz_id bigint(20) unsigned DEFAULT NULL,
  is_free_preview tinyint(1) NOT NULL DEFAULT 0,
  estimated_minutes int(11) NOT NULL DEFAULT 15,
  sort_order int(11) NOT NULL DEFAULT 0,
  status enum('draft','published') NOT NULL DEFAULT 'published',
  created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY  (id),
  KEY idx_course_id (course_id),
  KEY idx_unit_id (unit_id),
  KEY idx_quiz_id (quiz_id),
  KEY idx_sort_order (sort_order)
) {$charset_collate};

CREATE TABLE {$table_course_topic_quizzes} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  course_id bigint(20) unsigned NOT NULL,
  topic_id bigint(20) unsigned NOT NULL,
  quiz_id bigint(20) unsigned NOT NULL,
  item_role enum('practice','test') NOT NULL DEFAULT 'practice',
  title_override varchar(255) DEFAULT NULL,
  sort_order int(11) NOT NULL DEFAULT 0,
  created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY  (id),
  UNIQUE KEY uq_topic_quiz (topic_id,quiz_id),
  KEY idx_course_id (course_id),
  KEY idx_topic_id (topic_id),
  KEY idx_quiz_id (quiz_id)
) {$charset_collate};

CREATE TABLE {$table_course_progress} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  user_id bigint(20) unsigned NOT NULL,
  course_id bigint(20) unsigned NOT NULL,
  semester_id bigint(20) unsigned NOT NULL DEFAULT 0,
  subject_id bigint(20) unsigned NOT NULL DEFAULT 0,
  unit_id bigint(20) unsigned NOT NULL DEFAULT 0,
  topic_id bigint(20) unsigned NOT NULL,
  is_completed tinyint(1) NOT NULL DEFAULT 0,
  notes_read tinyint(1) NOT NULL DEFAULT 0,
  completed_at datetime DEFAULT NULL,
  last_accessed_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY  (id),
  UNIQUE KEY uq_user_topic (user_id,topic_id),
  KEY idx_user_course (user_id,course_id),
  KEY idx_topic_id (topic_id)
) {$charset_collate};
";

		if ( ! function_exists( 'dbDelta' ) ) {
			require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		}

		dbDelta( $sql );

		// Ensure main_title_id column exists on exam_subject_quizzes and book_quizzes, book_id on exam_subject_titles, and subject_main_title_id on quizzes
		$table_esq    = self::get_table_name( 'exam_subject_quizzes' );
		$table_bq_col = self::get_table_name( 'book_quizzes' );
		$table_titles = self::get_table_name( 'exam_subject_titles' );
		$table_q_col  = self::get_table_name( 'quizzes' );
		if ( ! empty( $table_esq ) ) {
			$col_check = $wpdb->get_results( $wpdb->prepare( "SHOW COLUMNS FROM {$table_esq} LIKE %s", 'main_title_id' ) );
			if ( empty( $col_check ) ) {
				$wpdb->query( "ALTER TABLE {$table_esq} ADD COLUMN main_title_id bigint(20) unsigned NOT NULL DEFAULT 0 AFTER subject_id, ADD INDEX idx_main_title (main_title_id)" );
			}
		}
		if ( ! empty( $table_bq_col ) ) {
			$col_check = $wpdb->get_results( $wpdb->prepare( "SHOW COLUMNS FROM {$table_bq_col} LIKE %s", 'main_title_id' ) );
			if ( empty( $col_check ) ) {
				$wpdb->query( "ALTER TABLE {$table_bq_col} ADD COLUMN main_title_id bigint(20) unsigned NOT NULL DEFAULT 0 AFTER book_id, ADD INDEX idx_main_title (main_title_id)" );
			}
		}
		if ( ! empty( $table_titles ) ) {
			$col_check = $wpdb->get_results( $wpdb->prepare( "SHOW COLUMNS FROM {$table_titles} LIKE %s", 'book_id' ) );
			if ( empty( $col_check ) ) {
				$wpdb->query( "ALTER TABLE {$table_titles} ADD COLUMN book_id bigint(20) unsigned NOT NULL DEFAULT 0 AFTER subject_id, ADD INDEX idx_book_id (book_id)" );
			}
		}
		if ( ! empty( $table_q_col ) ) {
			$col_check = $wpdb->get_results( $wpdb->prepare( "SHOW COLUMNS FROM {$table_q_col} LIKE %s", 'subject_main_title_id' ) );
			if ( empty( $col_check ) ) {
				$wpdb->query( "ALTER TABLE {$table_q_col} ADD COLUMN subject_main_title_id bigint(20) unsigned NOT NULL DEFAULT 0 AFTER topic_id, ADD INDEX idx_subj_main_title (subject_main_title_id)" );
			}
		}

		// Ensure practice sets are open practice drills with immediate feedback and free access by default
		$table_quizzes = self::get_table_name( 'quizzes' );
		$table_books   = self::get_table_name( 'books' );
		$table_bq      = self::get_table_name( 'book_quizzes' );
		$table_esq     = self::get_table_name( 'exam_subject_quizzes' );
		$wpdb->query( "UPDATE {$table_quizzes} SET quiz_type = 'practice', show_answers_mode = 'immediate' WHERE id IN (SELECT quiz_id FROM {$table_bq}) OR (quiz_type NOT IN ('mock', 'previous_year') AND (id IN (SELECT quiz_id FROM {$table_esq}) OR title LIKE '%Sunda%' OR title LIKE '%Kantwa%' OR title LIKE '%Practice%' OR title LIKE '%Horticulture%' OR title LIKE '%Katyayan%' OR title LIKE '%Glance%' OR duration_minutes <= 0))" );
		$wpdb->query( "UPDATE {$table_quizzes} SET show_answers_mode = 'immediate' WHERE quiz_type = 'practice'" );
		// Enforce access tier policy: All practice sets, mock tests, and pyq papers are paid.
		$wpdb->query( "UPDATE {$table_quizzes} SET access_type = 'paid'" );
		$wpdb->query( "UPDATE {$table_books} SET access_type = 'paid'" );
		// Ensure all practice sets, mock tests, and pyq papers have randomize question order and option order enabled by default.
		$wpdb->query( "UPDATE {$table_quizzes} SET shuffle_questions = 1 WHERE shuffle_questions = 0" );
		$wpdb->query( "UPDATE {$table_quizzes} SET shuffle_options = 1 WHERE shuffle_options = 0" );

		update_option( 'iaq_db_version', IAQ_DB_VERSION );
	}

	/**
	 * Seed initial default subjects, topics, examinations, and subscription plans.
	 */
	public static function seed_default_data() {
		global $wpdb;

		$table_subjects     = self::get_table_name( 'subjects' );
		$table_topics       = self::get_table_name( 'topics' );
		$table_examinations = self::get_table_name( 'examinations' );
		$table_plans        = self::get_table_name( 'subscription_plans' );

		// 1. Seed Subjects and Topics if subjects table is empty.
		$existing_subjects = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$table_subjects}" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		if ( 0 === $existing_subjects ) {
			$seed_data = array(
				'Agronomy' => array(
					'description' => 'Principles of Agronomy, Meteorology, Weed Management, Water Management, and Cropping Systems.',
					'topics'      => array( 'Crop Production & Agro-techniques', 'Weed Science & Management', 'Water Management & Irrigation', 'Dryland Agriculture', 'Farming Systems & Sustainable Agriculture' ),
				),
				'Soil Science & Agricultural Chemistry' => array(
					'description' => 'Soil Genesis, Physical and Chemical Properties, Fertility, and Nutrient Management.',
					'topics'      => array( 'Soil Physics & Mineralogy', 'Soil Fertility & Plant Nutrition', 'Problematic Soils & Reclamation', 'Manures, Fertilizers & Biofertilizers' ),
				),
				'Genetics & Plant Breeding' => array(
					'description' => 'Mendelian Genetics, Plant Breeding Methods, Cytogenetics, and Biotechnology.',
					'topics'      => array( 'Principles of Genetics', 'Breeding Methods of Self & Cross-pollinated Crops', 'Heterosis & Polyploidy', 'Seed Technology & IPR' ),
				),
				'Horticulture' => array(
					'description' => 'Pomology, Olericulture, Floriculture, and Post-Harvest Technology.',
					'topics'      => array( 'Fruit Science (Pomology)', 'Vegetable Science (Olericulture)', 'Floriculture & Landscaping', 'Post-Harvest Management & Processing' ),
				),
				'Plant Pathology' => array(
					'description' => 'Fungal, Bacterial, and Viral diseases of crop plants and integrated disease management.',
					'topics'      => array( 'Mycology & Plant Diseases', 'Bacteriology & Virology', 'Diseases of Field & Horticultural Crops', 'Fungicides & Integrated Disease Management' ),
				),
				'Agricultural Entomology' => array(
					'description' => 'Insect Morphology, Taxonomy, Pests of Crops and Integrated Pest Management (IPM).',
					'topics'      => array( 'Insect Taxonomy & Anatomy', 'Field Crop Pests & Storage Pests', 'Biological Control & IPM', 'Toxicology of Insecticides' ),
				),
				'Agricultural Economics' => array(
					'description' => 'Farm Management, Agricultural Marketing, Farm Finance, and Production Economics.',
					'topics'      => array( 'Principles of Economics & Farm Management', 'Agricultural Finance & Co-operation', 'Agricultural Marketing & Price Analysis', 'Agri-Business Management' ),
				),
				'Agricultural Extension Education' => array(
					'description' => 'Extension Program Planning, Rural Sociology, Communication, and ICT in Agriculture.',
					'topics'      => array( 'Extension Methodologies & Teaching', 'Rural Development Programs in India', 'Communication & Transfer of Technology' ),
				),
				'General Agriculture & Current Affairs' => array(
					'description' => 'Latest agricultural statistics, schemes, ICAR institutes, MSP, and national data.',
					'topics'      => array( 'Government Schemes & Policies', 'Agricultural Statistics & Data', 'ICAR & Allied Research Institutes', 'Recent Developments & Agritech' ),
				),
			);

			foreach ( $seed_data as $subj_name => $subj_info ) {
				$subj_slug = sanitize_title( $subj_name );
				$wpdb->insert(
					$table_subjects,
					array(
						'name'        => $subj_name,
						'slug'        => $subj_slug,
						'description' => $subj_info['description'],
						'created_at'  => current_time( 'mysql' ),
					),
					array( '%s', '%s', '%s', '%s' )
				);

				$subject_id = (int) $wpdb->insert_id;
				if ( $subject_id && ! empty( $subj_info['topics'] ) ) {
					foreach ( $subj_info['topics'] as $topic_name ) {
						$wpdb->insert(
							$table_topics,
							array(
								'subject_id'  => $subject_id,
								'name'        => $topic_name,
								'slug'        => sanitize_title( $topic_name ),
								'description' => '',
								'created_at'  => current_time( 'mysql' ),
							),
							array( '%d', '%s', '%s', '%s', '%s' )
						);
					}
				}
			}
		}

		// 2. Ensure All Default Competitive Examinations & 10 Mock Categories Exist (idempotent across upgrades).
		self::ensure_default_examinations_and_categories();

		// 3. Seed Default Subscription Plans (1-Device & 2-Device Tiers) if not already existing.
		$default_plans = self::get_default_device_tier_plans();

		foreach ( $default_plans as $pl ) {
			$exists = $wpdb->get_var(
				$wpdb->prepare( "SELECT id FROM {$table_plans} WHERE slug = %s", $pl['slug'] )
			);
			if ( ! $exists ) {
				$wpdb->insert(
					$table_plans,
					array(
						'name'           => $pl['name'],
						'slug'           => $pl['slug'],
						'description'    => $pl['description'],
						'price'          => $pl['price'],
						'currency'       => 'INR',
						'duration_value' => $pl['duration_value'],
						'duration_unit'  => $pl['duration_unit'],
						'access_type'    => $pl['access_type'],
						'max_devices'    => ! empty( $pl['max_devices'] ) ? (int) $pl['max_devices'] : 1,
						'is_featured'    => $pl['is_featured'],
						'display_order'  => $pl['display_order'],
						'features'       => $pl['features'],
						'status'         => 'active',
						'created_at'     => current_time( 'mysql' ),
					),
					array( '%s', '%s', '%s', '%f', '%s', '%d', '%s', '%s', '%d', '%d', '%d', '%s', '%s', '%s' )
				);
			}
		}

		// 5. Seed Default Agricultural Books and Exam-Subject links if empty.
		$table_books         = self::get_table_name( 'books' );
		$table_exam_subjects = self::get_table_name( 'exam_subjects' );
		$existing_books      = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$table_books}" );
		if ( 0 === $existing_books ) {
			$default_books = array(
				array(
					'title'           => 'A Competitive Book of Agriculture',
					'slug'            => 'competitive-book-of-agriculture',
					'author'          => 'Nem Raj Sundha',
					'description'     => 'Comprehensive handbook covering General Agriculture, Agronomy, Soil Science, Genetics and allied subjects for ICAR, JRF, and State PSCs.',
					'access_type'     => 'paid',
					'display_order'   => 1,
					'status'          => 'published',
				),
				array(
					'title'           => 'Fundamentals of Agriculture (Vol 1 & 2)',
					'slug'            => 'fundamentals-of-agriculture',
					'author'          => 'Dr. Arun Katyayan',
					'description'     => 'In-depth conceptual study reference for Agronomy, Soil Science, Agricultural Extension, and Crop Physiology.',
					'access_type'     => 'paid',
					'display_order'   => 2,
					'status'          => 'published',
				),
				array(
					'title'           => 'Soil Science at a Glance',
					'slug'            => 'soil-science-at-a-glance',
					'author'          => 'Dr. D.K. Das',
					'description'     => 'Specialized objective review handbook for Soil Physics, Soil Chemistry, Fertility and Nutrient Management.',
					'access_type'     => 'paid',
					'display_order'   => 3,
					'status'          => 'published',
				),
			);

			foreach ( $default_books as $b ) {
				$wpdb->insert(
					$table_books,
					array(
						'title'         => $b['title'],
						'slug'          => $b['slug'],
						'author'        => $b['author'],
						'description'   => $b['description'],
						'access_type'   => $b['access_type'],
						'display_order' => $b['display_order'],
						'status'        => $b['status'],
						'created_at'    => current_time( 'mysql' ),
					),
					array( '%s', '%s', '%s', '%s', '%s', '%d', '%s', '%s' )
				);
			}
		}

		// 6. Seed Default Exam-Subject relationships if empty.
		$existing_es = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$table_exam_subjects}" );
		if ( 0 === $existing_es ) {
			$exams_list    = $wpdb->get_results( "SELECT id, name FROM {$table_examinations}" );
			$subjects_list = $wpdb->get_results( "SELECT id, name FROM {$table_subjects}" );

			if ( ! empty( $exams_list ) && ! empty( $subjects_list ) ) {
				$sub_map = array();
				foreach ( $subjects_list as $s ) {
					$sub_map[ $s->name ] = $s->id;
				}

				foreach ( $exams_list as $ex ) {
					$order = 1;
					foreach ( $subjects_list as $s ) {
						// Assign primary agricultural subjects to top examinations.
						$wpdb->insert(
							$table_exam_subjects,
							array(
								'exam_id'       => $ex->id,
								'subject_id'    => $s->id,
								'display_order' => $order++,
								'created_at'    => current_time( 'mysql' ),
							),
							array( '%d', '%d', '%d', '%s' )
						);
					}
				}
			}
		}

		// 7. Mock Categories are ensured idempotently by ensure_default_examinations_and_categories() above.

		// 8. Seed Default States & Universities.
		$table_states_univs = self::get_table_name( 'mock_states_universities' );
		$existing_su        = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$table_states_univs}" );
		if ( 0 === $existing_su ) {
			$default_su = array(
				array( 'type' => 'state', 'name' => 'Rajasthan', 'slug' => 'rajasthan', 'code' => 'RJ', 'order' => 1 ),
				array( 'type' => 'state', 'name' => 'Madhya Pradesh', 'slug' => 'madhya-pradesh', 'code' => 'MP', 'order' => 2 ),
				array( 'type' => 'state', 'name' => 'Bihar', 'slug' => 'bihar', 'code' => 'BR', 'order' => 3 ),
				array( 'type' => 'state', 'name' => 'Uttar Pradesh', 'slug' => 'uttar-pradesh', 'code' => 'UP', 'order' => 4 ),
				array( 'type' => 'state', 'name' => 'Maharashtra', 'slug' => 'maharashtra', 'code' => 'MH', 'order' => 5 ),
				array( 'type' => 'state', 'name' => 'Other States', 'slug' => 'other-states', 'code' => 'OTH', 'order' => 6 ),
				array( 'type' => 'university', 'name' => 'State Agricultural Universities', 'slug' => 'state-agri-universities', 'code' => 'SAU', 'order' => 1 ),
				array( 'type' => 'university', 'name' => 'PG Entrance', 'slug' => 'pg-entrance', 'code' => 'PGE', 'order' => 2 ),
				array( 'type' => 'university', 'name' => 'Ph.D. Entrance', 'slug' => 'phd-entrance', 'code' => 'PHDE', 'order' => 3 ),
				array( 'type' => 'university', 'name' => 'Other University Examinations', 'slug' => 'other-university-exams', 'code' => 'OUE', 'order' => 4 ),
			);
			foreach ( $default_su as $su ) {
				$wpdb->insert(
					$table_states_univs,
					array(
						'entity_type'   => $su['type'],
						'name'          => $su['name'],
						'slug'          => $su['slug'],
						'code'          => $su['code'],
						'display_order' => $su['order'],
						'status'        => 'active',
						'created_at'    => current_time( 'mysql' ),
					),
					array( '%s', '%s', '%s', '%s', '%d', '%s', '%s' )
				);
			}
		}

		// 9. Seed Default Vacancies (UPSSSC & Posts).
		$table_vacancies = self::get_table_name( 'mock_vacancies' );
		$existing_vac    = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$table_vacancies}" );
		if ( 0 === $existing_vac ) {
			$state_psc_id = (int) $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$table_examinations} WHERE code = %s LIMIT 1", 'STATE-PSC' ) );
			if ( ! $state_psc_id ) {
				$state_psc_id = (int) $wpdb->get_var( "SELECT id FROM {$table_examinations} ORDER BY id ASC LIMIT 1" );
			}
			$default_exam_id = $state_psc_id ? $state_psc_id : 1;
			$default_vacancies = array(
				array( 'exam_id' => $default_exam_id, 'title' => 'Technical Assistant (AGTA)', 'slug' => 'technical-assistant', 'order' => 1 ),
				array( 'exam_id' => $default_exam_id, 'title' => 'Sugarcane Officer (Ganna Paryavekshak)', 'slug' => 'sugarcane-officer', 'order' => 2 ),
				array( 'exam_id' => $default_exam_id, 'title' => 'Other Vacancies', 'slug' => 'other-vacancies', 'order' => 3 ),
			);
			foreach ( $default_vacancies as $vac ) {
				$wpdb->insert(
					$table_vacancies,
					array(
						'exam_id'       => $vac['exam_id'],
						'title'         => $vac['title'],
						'slug'          => $vac['slug'],
						'display_order' => $vac['order'],
						'status'        => 'active',
						'created_at'    => current_time( 'mysql' ),
					),
					array( '%d', '%s', '%s', '%d', '%s', '%s' )
				);
			}
		}

		// 10. Seed Default Mock Test Series.
		$table_mock_series = self::get_table_name( 'mock_series' );
		$existing_ser      = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$table_mock_series}" );
		if ( 0 === $existing_ser ) {
			$default_series = array(
				array(
					'category_id'   => 1,
					'title'         => 'ICAR AIEEA PG 2026 Full Length Mock Series',
					'slug'          => 'icar-aieea-pg-2026-full-length',
					'description'   => 'Comprehensive 120-question full syllabus mock tests as per latest NTA / ICAR examination blueprint.',
					'total_tests'   => 5,
					'access_type'   => 'free',
					'display_order' => 1,
				),
				array(
					'category_id'   => 8,
					'title'         => 'Agronomy Master Drill Series',
					'slug'          => 'agronomy-master-drill-series',
					'description'   => 'Rigorous topic-by-topic and comprehensive agronomy competitive tests.',
					'total_tests'   => 10,
					'access_type'   => 'paid',
					'display_order' => 2,
				),
			);
			foreach ( $default_series as $ser ) {
				$wpdb->insert(
					$table_mock_series,
					array(
						'category_id'   => $ser['category_id'],
						'title'         => $ser['title'],
						'slug'          => $ser['slug'],
						'description'   => $ser['description'],
						'total_tests'   => $ser['total_tests'],
						'access_type'   => $ser['access_type'],
						'display_order' => $ser['display_order'],
						'status'        => 'published',
						'created_at'    => current_time( 'mysql' ),
					),
					array( '%d', '%s', '%s', '%s', '%d', '%s', '%d', '%s', '%s' )
				);
			}
		}
	}

	/**
	 * Canonical list of default 1-Device and 2-Device subscription plans.
	 *
	 * @return array
	 */
	public static function get_default_device_tier_plans() {
		return array(
			// 1. Single Device Access (1 Registered Device — 5-Day Trial, Monthly, Quarterly, Six-Month)
			array(
				'name'           => '5-Day Trial Pass',
				'slug'           => '5-day-trial-pass',
				'description'    => 'Use your subscription on any one registered device.',
				'price'          => 9.00,
				'duration_value' => 5,
				'duration_unit'  => 'days',
				'access_type'    => 'all_access',
				'max_devices'    => 1,
				'is_featured'    => 0,
				'display_order'  => 0,
				'features'       => "5 Days Full Trial Access\n1 Registered Device\nAll Agricultural Examinations\nDetailed Scientific Solutions",
			),
			array(
				'name'           => 'Monthly All Access',
				'slug'           => 'monthly-all-access',
				'description'    => 'Use your subscription on any one registered device.',
				'price'          => 39.00,
				'duration_value' => 1,
				'duration_unit'  => 'months',
				'access_type'    => 'all_access',
				'max_devices'    => 1,
				'is_featured'    => 0,
				'display_order'  => 1,
				'features'       => "1 Month Unlimited Access\n1 Registered Device\nAll Agricultural Examinations\nDetailed Scientific Solutions",
			),
			array(
				'name'           => 'Quarterly All Access',
				'slug'           => 'quarterly-all-access',
				'description'    => 'Use your subscription on any one registered device.',
				'price'          => 129.00,
				'duration_value' => 3,
				'duration_unit'  => 'months',
				'access_type'    => 'all_access',
				'max_devices'    => 1,
				'is_featured'    => 0,
				'display_order'  => 2,
				'features'       => "3 Months Unlimited Access\n1 Registered Device\nAll Agricultural Examinations\nSubject Mastery Analytics",
			),
			array(
				'name'           => 'Six-Month All Access',
				'slug'           => 'six-month-all-access',
				'description'    => 'Use your subscription on any one registered device.',
				'price'          => 249.00,
				'duration_value' => 6,
				'duration_unit'  => 'months',
				'access_type'    => 'all_access',
				'max_devices'    => 1,
				'is_featured'    => 0,
				'display_order'  => 3,
				'features'       => "6 Months Comprehensive Access\n1 Registered Device\nAll Agricultural Examinations\nPrintable Scorecards & Solutions",
			),
			// 2. Two-Device Access (MOST POPULAR — 2 Registered Devices)
			array(
				'name'           => '7-Day Trial Pass (2 Devices)',
				'slug'           => '7-day-trial-pass-2d',
				'description'    => 'Use your subscription on two registered devices.',
				'price'          => 15.00,
				'duration_value' => 7,
				'duration_unit'  => 'days',
				'access_type'    => 'all_access',
				'max_devices'    => 2,
				'is_featured'    => 1,
				'display_order'  => 10,
				'features'       => "7 Days Full Trial Access\n2 Registered Devices\nAll Agricultural Examinations\nDetailed Scientific Solutions",
			),
			array(
				'name'           => 'Monthly All Access (2 Devices)',
				'slug'           => 'monthly-all-access-2d',
				'description'    => 'Use your subscription on two registered devices.',
				'price'          => 49.00,
				'duration_value' => 1,
				'duration_unit'  => 'months',
				'access_type'    => 'all_access',
				'max_devices'    => 2,
				'is_featured'    => 0,
				'display_order'  => 11,
				'features'       => "1 Month Unlimited Access\n2 Registered Devices\nAll Agricultural Examinations\nSynced Progress Across Devices",
			),
			array(
				'name'           => 'Quarterly All Access (2 Devices)',
				'slug'           => 'quarterly-all-access-2d',
				'description'    => 'Use your subscription on two registered devices.',
				'price'          => 149.00,
				'duration_value' => 3,
				'duration_unit'  => 'months',
				'access_type'    => 'all_access',
				'max_devices'    => 2,
				'is_featured'    => 0,
				'display_order'  => 12,
				'features'       => "3 Months Unlimited Access\n2 Registered Devices\nAll Agricultural Examinations\nSubject Mastery Analytics",
			),
			array(
				'name'           => 'Six-Month All Access (2 Devices)',
				'slug'           => 'six-month-all-access-2d',
				'description'    => 'Use your subscription on two registered devices.',
				'price'          => 279.00,
				'duration_value' => 6,
				'duration_unit'  => 'months',
				'access_type'    => 'all_access',
				'max_devices'    => 2,
				'is_featured'    => 0,
				'display_order'  => 13,
				'features'       => "6 Months Comprehensive Access\n2 Registered Devices\nAll Agricultural Examinations\nPrintable Scorecards & Solutions",
			),
		);
	}

	/**
	 * Ensure all 10 Mock Categories and default Competitive Examinations exist cleanly without overwriting customizations.
	 */
	public static function ensure_default_examinations_and_categories() {
		global $wpdb;
		$table_mock_cats     = self::get_table_name( 'mock_categories' );
		$table_examinations  = self::get_table_name( 'examinations' );

		if ( empty( $table_mock_cats ) || empty( $table_examinations ) ) {
			return;
		}

		$default_mc = array(
			array(
				'name'          => '1. ICAR Exams',
				'slug'          => 'icar-exams',
				'code'          => 'ICAR',
				'description'   => 'ICAR AIEEA PG / JRF, ICAR Ph.D. / SRF, and ASRB (ARS & NET) Agricultural Mock Tests.',
				'icon'          => 'dashicons-awards',
				'badge_text'    => 'National Entrance',
				'display_order' => 1,
			),
			array(
				'name'          => '2. CUET',
				'slug'          => 'cuet',
				'code'          => 'CUET',
				'description'   => 'Common University Entrance Test Mock Tests for CUET UG and CUET PG Agricultural Sciences.',
				'icon'          => 'dashicons-welcome-learn-more',
				'badge_text'    => 'UG & PG Entrance',
				'display_order' => 2,
			),
			array(
				'name'          => '3. UP Agriculture Exams',
				'slug'          => 'up-agriculture-exams',
				'code'          => 'UP-AGRI',
				'description'   => 'UPPCS, UPSSSC (AGTA, Sugarcane Officer), UPCATET, and other Uttar Pradesh state agricultural exams.',
				'icon'          => 'dashicons-location-alt',
				'badge_text'    => 'UP State Recruitment',
				'display_order' => 3,
			),
			array(
				'name'          => '4. Teaching Exams',
				'slug'          => 'teaching-exams',
				'code'          => 'TEACHING',
				'description'   => 'TGT, PGT, Assistant Professor, and College Lecturer Competitive Agricultural Mock Tests.',
				'icon'          => 'dashicons-welcome-write-blog',
				'badge_text'    => 'TGT / PGT / Faculty',
				'display_order' => 4,
			),
			array(
				'name'          => '5. Banking & AFO',
				'slug'          => 'banking-afo',
				'code'          => 'BANKING',
				'description'   => 'IBPS AFO (Agricultural Field Officer), NABARD Grade A, and Public Sector Bank Agricultural Specialist Officer exams.',
				'icon'          => 'dashicons-chart-line',
				'badge_text'    => 'IBPS / NABARD',
				'display_order' => 5,
			),
			array(
				'name'          => '6. State Agriculture Exams',
				'slug'          => 'state-agriculture-exams',
				'code'          => 'STATE-EXAMS',
				'description'   => 'State PSC and Agricultural Department recruitments: Rajasthan, MP, Bihar, UP, Maharashtra & more.',
				'icon'          => 'dashicons-admin-site-alt3',
				'badge_text'    => 'State PSC & ADO',
				'display_order' => 6,
			),
			array(
				'name'          => '7. University Entrance',
				'slug'          => 'university-entrance',
				'code'          => 'UNIV-ENTRANCE',
				'description'   => 'State Agricultural Universities (SAUs), PG and Ph.D. Entrance Examination Mock Tests.',
				'icon'          => 'dashicons-building',
				'badge_text'    => 'SAUs / PG / Ph.D',
				'display_order' => 7,
			),
			array(
				'name'          => '8. Subject-Wise Mock Tests',
				'slug'          => 'subject-wise-mocks',
				'code'          => 'SUBJECTS',
				'description'   => 'In-depth Subject-Wise Full Length Tests: Agronomy, Soil Science, Horticulture, Pathology, Entomology & more.',
				'icon'          => 'dashicons-category',
				'badge_text'    => '11+ Core Disciplines',
				'display_order' => 8,
			),
			array(
				'name'          => '9. General Agriculture',
				'slug'          => 'general-agriculture',
				'code'          => 'GEN-AGRI',
				'description'   => 'General Agriculture, Agricultural GK, National Agricultural Current Affairs & Mixed Mock Drills.',
				'icon'          => 'dashicons-book-alt',
				'badge_text'    => 'General Drills',
				'display_order' => 9,
			),
			array(
				'name'          => '10. Other Government Exams',
				'slug'          => 'other-govt-exams',
				'code'          => 'OTHER-GOVT',
				'description'   => 'FCI, CCI, National Seeds Corporation (NSC), IFFCO AGT, KRIBHCO and Central Agri PSUs.',
				'icon'          => 'dashicons-groups',
				'badge_text'    => 'PSU & Boards',
				'display_order' => 10,
			),
		);

		$existing_mc_rows = $wpdb->get_results( "SELECT id, slug, code FROM {$table_mock_cats}" );
		$mc_by_slug       = array();
		if ( is_array( $existing_mc_rows ) ) {
			foreach ( $existing_mc_rows as $mc ) {
				if ( ! empty( $mc->slug ) ) {
					$mc_by_slug[ $mc->slug ] = (int) $mc->id;
				}
			}
		}

		foreach ( $default_mc as $cat ) {
			if ( ! isset( $mc_by_slug[ $cat['slug'] ] ) ) {
				$wpdb->insert(
					$table_mock_cats,
					array(
						'name'          => $cat['name'],
						'slug'          => $cat['slug'],
						'code'          => $cat['code'],
						'description'   => $cat['description'],
						'icon'          => $cat['icon'],
						'badge_text'    => $cat['badge_text'],
						'display_order' => $cat['display_order'],
						'status'        => 'active',
						'created_at'    => current_time( 'mysql' ),
					),
					array( '%s', '%s', '%s', '%s', '%s', '%s', '%d', '%s', '%s' )
				);
				if ( $wpdb->insert_id ) {
					$mc_by_slug[ $cat['slug'] ] = (int) $wpdb->insert_id;
				}
			}
		}

		$default_exams = array(
			array( 'name' => 'ICAR AIEEA (UG / PG)', 'code' => 'ICAR-AIEEA', 'slug' => 'icar-aieea', 'cat_slug' => 'icar-exams', 'order' => 1, 'desc' => 'All India Entrance Examination for Admission in Agriculture' ),
			array( 'name' => 'ICAR JRF / SRF / NET', 'code' => 'ICAR-JRF', 'slug' => 'icar-jrf', 'cat_slug' => 'icar-exams', 'order' => 2, 'desc' => 'Junior & Senior Research Fellowship and National Eligibility Test' ),
			array( 'name' => 'ICAR SRF (Senior Research Fellowship)', 'code' => 'ICAR-SRF', 'slug' => 'icar-srf', 'cat_slug' => 'icar-exams', 'order' => 3, 'desc' => 'ICAR All India Competitive Examination for Ph.D. Admission & Senior Research Fellowship' ),
			array( 'name' => 'ICAR NET / ASRB NET', 'code' => 'ICAR-NET', 'slug' => 'icar-net', 'cat_slug' => 'icar-exams', 'order' => 4, 'desc' => 'Agricultural Scientists Recruitment Board National Eligibility Test' ),
			array( 'name' => 'ASRB NET Agronomy', 'code' => 'ASRB-AGRO', 'slug' => 'asrb-net-agronomy', 'cat_slug' => 'icar-exams', 'order' => 5, 'desc' => 'Agricultural Scientists Recruitment Board NET - Agronomy' ),
			array( 'name' => 'ASRB NET Agricultural Extension', 'code' => 'ASRB-EXT', 'slug' => 'asrb-net-agricultural-extension', 'cat_slug' => 'icar-exams', 'order' => 6, 'desc' => 'Agricultural Scientists Recruitment Board NET - Agricultural Extension' ),
			array( 'name' => 'CUET PG Agriculture', 'code' => 'CUET-PG', 'slug' => 'cuet-pg-agriculture', 'cat_slug' => 'cuet', 'order' => 7, 'desc' => 'Common University Entrance Test PG - Agricultural Sciences' ),
			array( 'name' => 'CUET UG Agriculture', 'code' => 'CUET-UG', 'slug' => 'cuet-ug-agriculture', 'cat_slug' => 'cuet', 'order' => 8, 'desc' => 'Common University Entrance Test UG - B.Sc. Agriculture' ),
			array( 'name' => 'UPCATET PG', 'code' => 'UPCATET-PG', 'slug' => 'upcatet-pg', 'cat_slug' => 'up-agriculture-exams', 'order' => 9, 'desc' => 'Uttar Pradesh Combined Agriculture and Technology Entrance Test' ),
			array( 'name' => 'UP Agriculture Exams (UPPCS / UPSSSC AGTA)', 'code' => 'UP-AGRI', 'slug' => 'up-agriculture-exams', 'cat_slug' => 'up-agriculture-exams', 'order' => 10, 'desc' => 'UPPSC, UPSSSC Technical Assistant (AGTA), and Sugarcane Officer Exams' ),
			array( 'name' => 'State Agriculture PSC (ADO / ADA / AEO)', 'code' => 'STATE-PSC', 'slug' => 'state-agriculture-psc', 'cat_slug' => 'state-agriculture-exams', 'order' => 11, 'desc' => 'State Public Service Commission Agricultural Officer Examinations' ),
			array( 'name' => 'IBPS AFO (Agricultural Field Officer)', 'code' => 'IBPS-AFO', 'slug' => 'ibps-afo', 'cat_slug' => 'banking-afo', 'order' => 12, 'desc' => 'Institute of Banking Personnel Selection - Specialist Officer Agriculture' ),
			array( 'name' => 'NABARD Grade A & B', 'code' => 'NABARD', 'slug' => 'nabard-grade-a-b', 'cat_slug' => 'banking-afo', 'order' => 13, 'desc' => 'National Bank for Agriculture and Rural Development Assistant Manager Exams' ),
			array( 'name' => 'Teaching Exams (TGT / PGT / Assistant Professor)', 'code' => 'TEACHING', 'slug' => 'teaching-agriculture-exams', 'cat_slug' => 'teaching-exams', 'order' => 14, 'desc' => 'TGT, PGT, and Agricultural College Lecturer Recruitment Examinations' ),
			array( 'name' => 'Other Government Exams (FCI / NSC / IFFCO / KRIBHCO)', 'code' => 'OTHER-GOVT', 'slug' => 'other-govt-agri-exams', 'cat_slug' => 'other-govt-exams', 'order' => 15, 'desc' => 'FCI Technical, National Seeds Corporation, IFFCO AGT, and KRIBHCO Exams' ),
			array( 'name' => 'General Agriculture Competitive Examination', 'code' => 'GEN-AGRI', 'slug' => 'general-agriculture-exam', 'cat_slug' => 'general-agriculture', 'order' => 16, 'desc' => 'Comprehensive practice sets and tests across all competitive agricultural examinations' ),
		);

		$existing_exams_rows = $wpdb->get_results( "SELECT id, code, slug, status, category_id FROM {$table_examinations}" );
		$exams_by_code       = array();
		$exams_by_slug       = array();
		if ( is_array( $existing_exams_rows ) ) {
			foreach ( $existing_exams_rows as $exr ) {
				if ( ! empty( $exr->code ) ) {
					$exams_by_code[ strtoupper( trim( $exr->code ) ) ] = $exr;
				}
				if ( ! empty( $exr->slug ) ) {
					$exams_by_slug[ strtolower( trim( $exr->slug ) ) ] = $exr;
				}
			}
		}

		foreach ( $default_exams as $ex ) {
			$code_key = strtoupper( $ex['code'] );
			$slug_key = strtolower( $ex['slug'] );
			$cat_id   = isset( $mc_by_slug[ $ex['cat_slug'] ] ) ? $mc_by_slug[ $ex['cat_slug'] ] : null;

			$matched = isset( $exams_by_code[ $code_key ] ) ? $exams_by_code[ $code_key ] : ( isset( $exams_by_slug[ $slug_key ] ) ? $exams_by_slug[ $slug_key ] : null );

			if ( $matched ) {
				$updates = array();
				if ( empty( $matched->status ) || ! in_array( $matched->status, array( 'active', 'inactive', 'archived' ), true ) ) {
					$updates['status'] = 'active';
				}
				if ( empty( $matched->category_id ) && $cat_id ) {
					$updates['category_id'] = $cat_id;
				}
				if ( ! empty( $updates ) ) {
					$wpdb->update( $table_examinations, $updates, array( 'id' => (int) $matched->id ) );
				}
				continue;
			}

			$insert_slug = $ex['slug'];
			if ( isset( $exams_by_slug[ $insert_slug ] ) ) {
				$insert_slug .= '-' . strtolower( $ex['code'] );
			}

			$wpdb->insert(
				$table_examinations,
				array(
					'name'          => $ex['name'],
					'slug'          => $insert_slug,
					'code'          => $ex['code'],
					'description'   => $ex['desc'],
					'instructions'  => 'Attempt all questions in accordance with examination guidelines. Negative marking applies where specified.',
					'category_id'   => $cat_id,
					'display_order' => $ex['order'],
					'status'        => 'active',
					'created_at'    => current_time( 'mysql' ),
				),
				array( '%s', '%s', '%s', '%s', '%s', '%d', '%d', '%s', '%s' )
			);
			$exams_by_code[ $code_key ]    = (object) array( 'id' => (int) $wpdb->insert_id, 'status' => 'active' );
			$exams_by_slug[ $insert_slug ] = $exams_by_code[ $code_key ];
		}

		if ( class_exists( 'IAQ_Examinations' ) && method_exists( 'IAQ_Examinations', 'clear_cache' ) ) {
			IAQ_Examinations::clear_cache();
		}
		if ( class_exists( 'IAQ_Rest_Api' ) && method_exists( 'IAQ_Rest_Api', 'flush_catalog_transients' ) ) {
			IAQ_Rest_Api::flush_catalog_transients();
		}
	}

	/**
	 * Ensure the 7-Day Trial Pass (1-Device & 2-Device) and 2-Device tiers exist on upgrade.
	 * Preserves any existing wc_product_id mappings linked by administrators.
	 */
	public static function ensure_trial_plan() {
		global $wpdb;
		$table_plans = self::get_table_name( 'subscription_plans' );
		$table_subs  = self::get_table_name( 'user_subscriptions' );
		if ( empty( $table_plans ) ) {
			return;
		}

		$is_mock = ( defined( 'IAQ_TESTING' ) && IAQ_TESTING ) || ( class_exists( 'Mock_WPDB', false ) && $wpdb instanceof Mock_WPDB );
		if ( ! $is_mock ) {
			// Ensure required schema columns exist even if a prior ZIP update skipped dbDelta.
			$has_max_dev_col = $wpdb->get_var( "SHOW COLUMNS FROM {$table_plans} LIKE 'max_devices'" );
			if ( empty( $has_max_dev_col ) ) {
				$wpdb->query( "ALTER TABLE {$table_plans} ADD COLUMN max_devices tinyint(3) unsigned NOT NULL DEFAULT 1 AFTER access_type" );
			}
			if ( ! empty( $table_subs ) ) {
				$has_snap_col = $wpdb->get_var( "SHOW COLUMNS FROM {$table_subs} LIKE 'max_devices_snapshot'" );
				if ( empty( $has_snap_col ) ) {
					$wpdb->query( "ALTER TABLE {$table_subs} ADD COLUMN max_devices_snapshot tinyint(3) unsigned NOT NULL DEFAULT 1 AFTER access_type_snapshot" );
				}
			}
		}

		// Archive removed Single-Device 7-day trial and any Yearly plans cleanly while keeping purchase history intact.
		if ( ! $is_mock ) {
			$wpdb->query(
				"UPDATE {$table_plans}
				 SET status = 'archived'
				 WHERE status != 'archived'
				   AND (
				     slug IN ('7-day-trial-pass', 'yearly-all-access', 'yearly-pass')
				     OR duration_unit = 'years'
				     OR LOWER(slug) LIKE '%yearly%'
				     OR LOWER(name) LIKE '%yearly%'
				   )"
			);
		} else {
			$all_existing_plans = $wpdb->get_results( "SELECT id, slug, name, duration_unit, status FROM {$table_plans}" );
			if ( is_array( $all_existing_plans ) ) {
				foreach ( $all_existing_plans as $ep ) {
					$slug_l = strtolower( (string) $ep->slug );
					$name_l = strtolower( (string) $ep->name );
					if ( in_array( $slug_l, array( '7-day-trial-pass', 'yearly-all-access', 'yearly-pass' ), true )
						|| 'years' === $ep->duration_unit
						|| false !== strpos( $slug_l, 'yearly' )
						|| false !== strpos( $name_l, 'yearly' )
					) {
						$wpdb->update(
							$table_plans,
							array( 'status' => 'archived' ),
							array( 'id' => (int) $ep->id )
						);
					}
				}
			}
		}

		// Previously seeded prices from v1.6.4/v1.6.5 that should cleanly update to current pricing.
		$legacy_default_prices = array(
			'quarterly-all-access'   => array( 99.00 ),
			'six-month-all-access'   => array( 189.00 ),
			'7-day-trial-pass-2d'    => array( 19.00 ),
			'quarterly-all-access-2d'=> array( 129.00 ),
			'six-month-all-access-2d'=> array( 239.00 ),
		);

		$slug_aliases = array(
			'7-day-trial-pass-2d'     => '7-day-trial-pass-2-devices',
			'monthly-all-access-2d'   => 'monthly-all-access-2-devices',
			'quarterly-all-access-2d' => 'quarterly-all-access-2-devices',
			'six-month-all-access-2d' => 'six-month-all-access-2-devices',
		);

		// Ensure all default 1-Device and 2-Device plans exist, reactivate 5-day-trial-pass if archived, and align prior default prices.
		foreach ( self::get_default_device_tier_plans() as $pl ) {
			$existing_row = $wpdb->get_row(
				$wpdb->prepare( "SELECT id, price, max_devices, status FROM {$table_plans} WHERE slug = %s LIMIT 1", $pl['slug'] )
			);
			if ( ! $existing_row && isset( $slug_aliases[ $pl['slug'] ] ) ) {
				$existing_row = $wpdb->get_row(
					$wpdb->prepare( "SELECT id, price, max_devices, status FROM {$table_plans} WHERE slug = %s LIMIT 1", $slug_aliases[ $pl['slug'] ] )
				);
			}
			if ( ! $existing_row ) {
				$wpdb->insert(
					$table_plans,
					array(
						'name'           => $pl['name'],
						'slug'           => $pl['slug'],
						'description'    => $pl['description'],
						'price'          => $pl['price'],
						'currency'       => 'INR',
						'duration_value' => $pl['duration_value'],
						'duration_unit'  => $pl['duration_unit'],
						'access_type'    => $pl['access_type'],
						'max_devices'    => (int) $pl['max_devices'],
						'is_featured'    => $pl['is_featured'],
						'display_order'  => $pl['display_order'],
						'features'       => $pl['features'],
						'status'         => 'active',
						'created_at'     => current_time( 'mysql' ),
					),
					array( '%s', '%s', '%s', '%f', '%s', '%d', '%s', '%s', '%d', '%d', '%d', '%s', '%s', '%s' )
				);
			} elseif ( ( '5-day-trial-pass' === $pl['slug'] && 'active' !== $existing_row->status )
				|| ( isset( $legacy_default_prices[ $pl['slug'] ] ) && in_array( (float) $existing_row->price, $legacy_default_prices[ $pl['slug'] ], true ) )
			) {
				$wpdb->update(
					$table_plans,
					array(
						'name'           => $pl['name'],
						'price'          => $pl['price'],
						'duration_value' => $pl['duration_value'],
						'duration_unit'  => $pl['duration_unit'],
						'description'    => $pl['description'],
						'features'       => $pl['features'],
						'is_featured'    => $pl['is_featured'],
						'max_devices'    => (int) $pl['max_devices'],
						'status'         => 'active',
					),
					array( 'id' => (int) $existing_row->id )
				);
			}
		}

		if ( class_exists( 'IAQ_Access_Control' ) && method_exists( 'IAQ_Access_Control', 'clear_plans_cache' ) ) {
			IAQ_Access_Control::clear_plans_cache();
		}
	}

	/**
	 * Enforce access tier policy: All Practice Sets, Mock Tests, and PYQs are paid.
	 */
	public static function apply_access_tier_policy() {
		global $wpdb;
		$table_quizzes = self::get_table_name( 'quizzes' );
		$table_books   = self::get_table_name( 'books' );
		if ( empty( $table_quizzes ) ) {
			return;
		}

		// 1. All Practice Sets, Mock Tests, and PYQs are paid
		$wpdb->query( "UPDATE {$table_quizzes} SET access_type = 'paid'" );

		// 2. All Books are paid
		if ( ! empty( $table_books ) ) {
			$wpdb->query( "UPDATE {$table_books} SET access_type = 'paid'" );
		}
	}
}
