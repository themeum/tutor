<?php
/**
 * Quiz Model
 *
 * @package Tutor\Models
 * @author Themeum <support@themeum.com>
 * @link https://themeum.com
 * @since 2.0.10
 */

namespace Tutor\Models;

use Tutor\Cache\TutorCache;
use Tutor\Components\Badge;
use TUTOR\Course_List;
use Tutor\Helpers\DateTimeHelper;
use Tutor\Helpers\QueryHelper;
use TUTOR\Quiz;

/**
 * Class QuizModel
 *
 * @since 2.0.10
 */
class QuizModel {

	const ATTEMPT_STARTED = 'attempt_started';
	const ATTEMPT_ENDED   = 'attempt_ended';
	const REVIEW_REQUIRED = 'review_required';
	const ATTEMPT_TIMEOUT = 'attempt_timeout';

	const RESULT_PASS    = 'pass';
	const RESULT_FAIL    = 'fail';
	const RESULT_PENDING = 'pending';

	const ATTEMPTS_TABLE = 'tutor_quiz_attempts';

	/**
	 * Attempt-answer correctness values.
	 *
	 * These values are only for tutor_quiz_attempt_answers rows. Question-answer
	 * option rows remain binary and must continue to use 0 or 1.
	 */
	const ATTEMPT_ANSWER_INCORRECT = 0;
	const ATTEMPT_ANSWER_CORRECT   = 1;

	/**
	 * Attempt-answer status for manually graded questions.
	 *
	 * @since 4.1.0
	 */
	const ATTEMPT_ANSWER_MANUAL_GRADED = 3;

	/**
	 * Question type constants
	 *
	 * @since 4.0.0
	 *
	 * @var string
	 */
	const QUESTION_TYPE_TRUE_FALSE        = 'true_false';
	const QUESTION_TYPE_SINGLE_CHOICE     = 'single_choice';
	const QUESTION_TYPE_MULTIPLE_CHOICE   = 'multiple_choice';
	const QUESTION_TYPE_OPEN_ENDED        = 'open_ended';
	const QUESTION_TYPE_FILL_IN_THE_BLANK = 'fill_in_the_blank';
	const QUESTION_TYPE_SHORT_ANSWER      = 'short_answer';
	const QUESTION_TYPE_MATCHING          = 'matching';
	const QUESTION_TYPE_IMAGE_MATCHING    = 'image_matching';
	const QUESTION_TYPE_IMAGE_ANSWERING   = 'image_answering';
	const QUESTION_TYPE_ORDERING          = 'ordering';

	/**
	 * Newly added question types.
	 * These questions types are not supported in legacy learning mode.
	 *
	 * @since 4.0.0
	 */
	const QUESTION_TYPE_DRAW_IMAGE  = 'draw_image';
	const QUESTION_TYPE_SCALE       = 'scale';
	const QUESTION_TYPE_PIN_IMAGE   = 'pin_image';
	const QUESTION_TYPE_COORDINATES = 'coordinates';
	const QUESTION_TYPE_PUZZLE      = 'puzzle';

	/**
	 * Get quiz table name
	 *
	 * @since 2.1.0
	 *
	 * @return string
	 */
	public function get_table(): string {
		return QueryHelper::prepare_table_name( self::ATTEMPTS_TABLE );
	}


	/**
	 * Get all quiz types which are only available in modern learning mode.
	 *
	 * @since 4.0.0
	 *
	 * @return array
	 */
	public static function get_modern_mode_quiz_types() {
		return array(
			self::QUESTION_TYPE_DRAW_IMAGE  => array(
				'name'   => __( 'Image Marking', 'tutor' ),
				'icon'   => '<span class="tooltip-btn"><i class="tutor-quiz-type-icon tutor-quiz-type-draw-image tutor-icon-image"></i></span>',
				'is_pro' => true,
			),
			self::QUESTION_TYPE_SCALE       => array(
				'name'   => __( 'Range', 'tutor' ),
				'icon'   => '<span class="tooltip-btn"><i class="tutor-quiz-type-icon tutor-quiz-type-scale tutor-icon-slider-horizontal"></i></span>',
				'is_pro' => true,
			),
			self::QUESTION_TYPE_PIN_IMAGE   => array(
				'name'   => __( 'Pin', 'tutor' ),
				'icon'   => '<span class="tooltip-btn"><i class="tutor-quiz-type-icon tutor-quiz-type-pin-image tutor-icon-image"></i></span>',
				'is_pro' => true,
			),
			self::QUESTION_TYPE_COORDINATES => array(
				'name'   => __( 'Graph', 'tutor' ),
				'icon'   => '<span class="tooltip-btn"><i class="tutor-quiz-type-icon tutor-quiz-type-coordinates tutor-icon-grid"></i></span>',
				'is_pro' => true,
			),
			self::QUESTION_TYPE_PUZZLE      => array(
				'name'   => __( 'Puzzle', 'tutor' ),
				'icon'   => '<span class="tooltip-btn"><i class="tutor-quiz-type-icon tutor-quiz-type-puzzle tutor-icon-images"></i></span>',
				'is_pro' => true,
			),
		);
	}

	/**
	 * Get all question types
	 *
	 * @since 1.0.0
	 *
	 * @param mixed $type type.
	 *
	 * @return array|mixed
	 */
	public static function get_question_types( $type = '' ) {
		$types = array(
			self::QUESTION_TYPE_TRUE_FALSE        => array(
				'name'   => __( 'True/False', 'tutor' ),
				'icon'   => '<span class="tooltip-btn" ><i class="tutor-quiz-type-icon tutor-quiz-type-boolean tutor-icon-circle-half"></i></span>',
				'is_pro' => false,
			),
			self::QUESTION_TYPE_SINGLE_CHOICE     => array(
				'name'   => __( 'Single Choice', 'tutor' ),
				'icon'   => '<span class="tooltip-btn"><i class="tutor-quiz-type-icon tutor-quiz-type-single-choice tutor-icon-mark"></i></span>',
				'is_pro' => false,
			),
			self::QUESTION_TYPE_MULTIPLE_CHOICE   => array(
				'name'   => __( 'Multiple Choice', 'tutor' ),
				'icon'   => '<span class="tooltip-btn"><i class="tutor-quiz-type-icon tutor-quiz-type-multiple-choices tutor-icon-double-mark"></i></span>',
				'is_pro' => false,
			),
			self::QUESTION_TYPE_OPEN_ENDED        => array(
				'name'   => __( 'Open Ended', 'tutor' ),
				'icon'   => '<span class="tooltip-btn"><i class="tutor-quiz-type-icon tutor-quiz-type-open-ended tutor-icon-text-width"></i></span>',
				'is_pro' => false,
			),
			self::QUESTION_TYPE_FILL_IN_THE_BLANK => array(
				'name'   => __( 'Fill In The Blanks', 'tutor' ),
				'icon'   => '<span class="tooltip-btn" ><i class="tutor-quiz-type-icon tutor-quiz-type-fill-blanks tutor-icon-hourglass"></i></span>',
				'is_pro' => false,
			),
			self::QUESTION_TYPE_SHORT_ANSWER      => array(
				'name'   => __( 'Short Answer', 'tutor' ),
				'icon'   => '<span class="tooltip-btn"><i class="tutor-quiz-type-icon tutor-quiz-type-short-answer tutor-icon-minimize"></i></span>',
				'is_pro' => true,
			),
			self::QUESTION_TYPE_MATCHING          => array(
				'name'   => __( 'Matching', 'tutor' ),
				'icon'   => '<span class="tooltip-btn"><i class="tutor-quiz-type-icon tutor-quiz-type-matching tutor-icon-arrow-right-left"></i></span>',
				'is_pro' => true,
			),
			self::QUESTION_TYPE_IMAGE_MATCHING    => array(
				'name'   => __( 'Image Matching', 'tutor' ),
				'icon'   => '<span class="tooltip-btn"><i class="tutor-quiz-type-icon tutor-quiz-type-image-matching tutor-icon-images"></i></span>',
				'is_pro' => true,
			),
			self::QUESTION_TYPE_IMAGE_ANSWERING   => array(
				'name'   => __( 'Image Answering', 'tutor' ),
				'icon'   => '<span class="tooltip-btn"><i class="tutor-quiz-type-icon tutor-quiz-type-image-answering tutor-icon-camera"></i></span>',
				'is_pro' => true,
			),
			self::QUESTION_TYPE_ORDERING          => array(
				'name'   => __( 'Ordering', 'tutor' ),
				'icon'   => '<span class="tooltip-btn"><i class="tutor-quiz-type-icon tutor-quiz-type-ordering tutor-icon-ordering-z-a"></i></span>',
				'is_pro' => true,
			),
		);

		$types = $types + self::get_modern_mode_quiz_types();
		$types = apply_filters( 'tutor_get_question_types', $types );

		if ( isset( $types[ $type ] ) ) {
			return $types[ $type ];
		}

		return $types;
	}

	/**
	 * Get manual review types.
	 *
	 * @since 3.8.0
	 *
	 * @return array
	 */
	public static function get_manual_review_types() {
		return array(
			self::QUESTION_TYPE_OPEN_ENDED,
			self::QUESTION_TYPE_SHORT_ANSWER,
		);
	}


	/**
	 * Format the quiz attempts result obtained from query.
	 *
	 * @since 4.0.0
	 *
	 * @param array  $quiz_attempts the quiz_attempts result obtained from query.
	 * @param string $result attempt result type.
	 *
	 * @return array
	 */
	public static function format_quiz_attempts( array $quiz_attempts, string $result = '' ): array {
		$formatted_attempts = array();

		if ( ! count( $quiz_attempts ) ) {
			return $quiz_attempts;
		}

		foreach ( $quiz_attempts as $quiz_attempt ) {
			$course_title = $quiz_attempt->course_title ?? '';
			$quiz_title   = $quiz_attempt->post_title ?? '';

			$quiz_attempt_result = $quiz_attempt->result ?? 'fail';
			$result_types        = array( self::RESULT_FAIL, self::RESULT_PASS, self::RESULT_PENDING );

			if ( ! empty( $result ) && in_array( $result, $result_types, true ) && $quiz_attempt_result !== $result ) {
				continue;
			}

			$attempt_time = strtotime( $quiz_attempt->attempt_ended_at ?? '' ) - strtotime( $quiz_attempt->attempt_started_at ?? '' );
			$attempt_time = tutor_utils()->playtime_string( $attempt_time );

			$earned_percent = self::calculate_attempt_earned_percentage( $quiz_attempt );

			$answers           = self::get_quiz_answers_by_attempt_id( $quiz_attempt->attempt_id );
			$answer_counts     = self::get_attempt_answer_counts( $answers, (int) ( $quiz_attempt->total_questions ?? 0 ) );
			$correct_answers   = $answer_counts['correct'];
			$incorrect_answers = $answer_counts['incorrect'];

			$formatted_attempt = array(
				'attempt_id'        => $quiz_attempt->attempt_id ?? 0,
				'result'            => $quiz_attempt_result,
				'marks_percent'     => $earned_percent ?? 0,
				'correct_answers'   => $correct_answers,
				'incorrect_answers' => $incorrect_answers,
				'answer_counts'     => $answer_counts,
				'time_taken'        => $attempt_time ?? '',
				'date'              => self::get_attempt_date( $quiz_attempt ),
				'quiz_title'        => $quiz_title,
				'course_title'      => $course_title,
				'quiz_id'           => $quiz_attempt->quiz_id ?? 0,
				'course_id'         => $quiz_attempt->course_id ?? 0,
				'student'           => $quiz_attempt->display_name ?? '',
				'attempt_info'      => maybe_unserialize( $quiz_attempt->attempt_info ) ?? array(),
			);

			$formatted_attempts[] = $formatted_attempt;
		}

		return $formatted_attempts;
	}

	/**
	 * Get formatted quiz attempt list by quiz data.
	 *
	 * @since 4.0.0
	 *
	 * @param array  $quizzes list of quiz data.
	 * @param string $result attempt result type.
	 *
	 * @return array
	 */
	public function get_formatted_quiz_attempt_list_by_quiz_id( $quizzes, $result = '' ) {
		$quiz_attempts_list = array();

		if ( ! tutor_utils()->count( $quizzes ) ) {
			return $quiz_attempts_list;
		}

		foreach ( $quizzes as $quiz_info ) {
			$quiz_id   = $quiz_info['quiz_id'] ?? 0;
			$course_id = $quiz_info['course_id'] ?? 0;

			$quiz_attempts           = $this->quiz_attempts( $quiz_id, get_current_user_id() );
			$formatted_quiz_attempts = self::format_quiz_attempts( $quiz_attempts, $result );

			if ( ! tutor_utils()->count( $formatted_quiz_attempts ) ) {
				continue;
			}

			$quiz_attempts_list[ $quiz_id ] = array(
				'quiz_id'      => $quiz_id,
				'quiz_title'   => get_the_title( $quiz_id ),
				'course_title' => get_the_title( $course_id ),
				'course_id'    => $course_id,
				'attempts'     => array(),
			);

			foreach ( $formatted_quiz_attempts as $attempt ) {
				$quiz_attempts_list[ $quiz_id ]['attempts'][] = $attempt;
			}
		}

		return $quiz_attempts_list;
	}

	/**
	 * Get total number of quiz
	 *
	 * @since 2.0.2
	 *
	 * @since 3.7.1 Course ids param added
	 *
	 * @param array $course_ids Array of course ids.
	 *
	 * @return int
	 */
	public static function get_total_quiz( array $course_ids = array() ) {
		global $wpdb;

		$course_in_clause = '';
		if ( count( $course_ids ) ) {
			$prepare_ids      = QueryHelper::prepare_in_clause( $course_ids );
			$course_in_clause = "AND course.ID IN ({$prepare_ids})";
		}

		$sql = "SELECT COUNT(DISTINCT quiz.ID) 
			FROM {$wpdb->posts} quiz
				INNER JOIN {$wpdb->posts} topic ON quiz.post_parent=topic.ID 
				INNER JOIN {$wpdb->posts} course ON topic.post_parent=course.ID 
			WHERE 1 = 1
				{$course_in_clause}
				AND course.post_type=%s
				AND course.post_status = 'publish'
				AND quiz.post_type='tutor_quiz'";

		//phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		return $wpdb->get_var( $wpdb->prepare( $sql, tutor()->course_post_type ) );
	}

	/**
	 * Get Attempt row by grade method settings
	 *
	 * @since 1.4.2
	 *
	 * @param int $quiz_id quiz id.
	 * @param int $user_id user id.
	 *
	 * @return array|bool|null|object
	 */
	public function get_quiz_attempt( $quiz_id = 0, $user_id = 0 ) {
		global $wpdb;

		$quiz_id = tutils()->get_post_id( $quiz_id );
		$user_id = tutils()->get_user_id( $user_id );

		$attempt = false;

		$quiz_grade_method = get_tutor_option( 'quiz_grade_method', 'highest_grade' );
		$from_string       = "FROM {$wpdb->tutor_quiz_attempts} WHERE quiz_id = %d AND user_id = %d AND attempt_status != 'attempt_started' ";

		//phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		if ( 'highest_grade' === $quiz_grade_method ) {
			$attempt = $wpdb->get_row( $wpdb->prepare( "SELECT * {$from_string} ORDER BY earned_marks DESC LIMIT 1; ", $quiz_id, $user_id ) );
		} elseif ( 'average_grade' === $quiz_grade_method ) {

			$attempt = $wpdb->get_row(
				$wpdb->prepare(
					"SELECT {$wpdb->tutor_quiz_attempts}.*,
						COUNT(attempt_id) AS attempt_count,
						AVG(total_marks) AS total_marks,
						AVG(earned_marks) AS earned_marks {$from_string}
				",
					$quiz_id,
					$user_id
				)
			);
		} elseif ( 'first_attempt' === $quiz_grade_method ) {

			$attempt = $wpdb->get_row( $wpdb->prepare( "SELECT * {$from_string} ORDER BY attempt_id ASC LIMIT 1; ", $quiz_id, $user_id ) );
		} elseif ( 'last_attempt' === $quiz_grade_method ) {

			$attempt = $wpdb->get_row( $wpdb->prepare( "SELECT * {$from_string} ORDER BY attempt_id DESC LIMIT 1; ", $quiz_id, $user_id ) );
		}
		//phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared

		return $attempt;
	}

	/**
	 * Get all of the attempts by an user of a quiz
	 *
	 * @since 1.0.0
	 *
	 * @param int $quiz_id quiz ID.
	 * @param int $user_id user ID.
	 *
	 * @return array|bool|null|object
	 */
	public function quiz_attempts( $quiz_id = 0, $user_id = 0 ) {
		global $wpdb;

		$quiz_id = tutor_utils()->get_post_id( $quiz_id );
		$user_id = tutor_utils()->get_user_id( $user_id );

		$cache_key = "tutor_quiz_attempts_for_{$user_id}_{$quiz_id}";
		$attempts  = TutorCache::get( $cache_key );

		if ( false === $attempts ) {
			$attempts = $wpdb->get_results(
				$wpdb->prepare(
					"SELECT *
				FROM 	{$wpdb->prefix}tutor_quiz_attempts
				WHERE 	quiz_id = %d
						AND user_id = %d
						ORDER BY attempt_id  DESC
				",
					$quiz_id,
					$user_id
				)
			);
			TutorCache::set( $cache_key, $attempts );
		}

		if ( is_array( $attempts ) && count( $attempts ) ) {
			return $attempts;
		}

		return false;
	}

	/**
	 * Get Quiz question by question id
	 *
	 * @since 1.0.0
	 *
	 * @param int $question_id question ID.
	 *
	 * @return array|bool|object|void|null
	 */
	public static function get_quiz_question_by_id( $question_id = 0 ) {
		global $wpdb;

		if ( $question_id ) {
			$question = $wpdb->get_row(
				$wpdb->prepare(
					"SELECT *
				FROM 	{$wpdb->prefix}tutor_quiz_questions
				WHERE 	question_id = %d
				LIMIT 0, 1;
				",
					$question_id
				)
			);

			return $question;
		}

		return false;
	}

	/**
	 * Get all ended attempts by an user of a quiz
	 *
	 * @since 1.4.1
	 *
	 * @param int $quiz_id quiz ID.
	 * @param int $user_id user ID.
	 *
	 * @return array|bool|null|object
	 */
	public function quiz_ended_attempts( $quiz_id = 0, $user_id = 0 ) {
		global $wpdb;

		$quiz_id = tutor_utils()->get_post_id( $quiz_id );
		$user_id = tutor_utils()->get_user_id( $user_id );

		$attempts = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT *
			FROM 	{$wpdb->prefix}tutor_quiz_attempts
			WHERE 	quiz_id = %d
					AND user_id = %d
					AND attempt_status != %s
			",
				$quiz_id,
				$user_id,
				'attempt_started'
			)
		);

		if ( is_array( $attempts ) && count( $attempts ) ) {
			return $attempts;
		}

		return false;
	}

	/**
	 * Get the next question order ID
	 *
	 * @since 1.0.0
	 *
	 * @param integer $quiz_id quiz ID.
	 *
	 * @return int
	 */
	public static function quiz_next_question_order_id( $quiz_id ) {
		global $wpdb;

		$last_order = (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT MAX(question_order)
			FROM 	{$wpdb->prefix}tutor_quiz_questions
			WHERE 	quiz_id = %d ;
			",
				$quiz_id
			)
		);

		return $last_order + 1;
	}

	/**
	 * Get next quiz question ID
	 *
	 * @since 1.0.0
	 *
	 * @return int
	 */
	public static function quiz_next_question_id() {
		global $wpdb;

		$last_order = (int) $wpdb->get_var( "SELECT MAX(question_id) FROM {$wpdb->prefix}tutor_quiz_questions;" );
		return $last_order + 1;
	}

	/**
	 * Total number of quiz attempts
	 *
	 * @since 1.0.0
	 *
	 * @param string  $search_term search term.
	 * @param integer $course_id course ID.
	 * @param string  $tab tab.
	 * @param string  $date_filter date filter.
	 *
	 * @return int
	 */
	public static function get_total_quiz_attempts( $search_term = '', int $course_id = 0, string $tab = '', $date_filter = '' ) {
		global $wpdb;

		// Prepare search term.
		$search_term = empty( $search_term ) ? '' : '%' . $wpdb->esc_like( $search_term ) . '%';

		// Prepare course filter.
		$course_filter = $course_id ? $wpdb->prepare( ' AND quiz_attempts.course_id = %d', $course_id ) : '';

		// Prepare date filter.
		$date_filter = empty( $date_filter ) ? '' : tutor_get_formated_date( 'Y-m-d', $date_filter );
		$date_filter = empty( $date_filter ) ? '' : $wpdb->prepare( ' AND DATE(quiz_attempts.attempt_started_at) = %s ', $date_filter );

		// Prepare user join and clause.
		$user_join   = '';
		$user_clause = '';
		if ( '' !== $search_term ) {
			$user_join   = "INNER JOIN {$wpdb->users} ON quiz_attempts.user_id = {$wpdb->users}.ID";
			$user_clause = $wpdb->prepare(
				" AND ( {$wpdb->users}.user_email LIKE %s OR {$wpdb->users}.display_name LIKE %s )",
				$search_term,
				$search_term
			);
		}

		// Prepare tab filter.
		$tab_clause = '';
		if ( in_array( $tab, array( self::RESULT_PASS, self::RESULT_FAIL, self::RESULT_PENDING ), true ) ) {
			$tab_clause = $wpdb->prepare( ' AND quiz_attempts.result = %s', $tab );
		}

		//phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$count = $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(DISTINCT quiz_attempts.attempt_id) AS total
            FROM {$wpdb->prefix}tutor_quiz_attempts quiz_attempts
            	INNER JOIN {$wpdb->posts} quiz ON quiz_attempts.quiz_id = quiz.ID
            	INNER JOIN {$wpdb->posts} AS course ON course.ID = quiz_attempts.course_id
            	{$user_join}
            WHERE attempt_status != %s AND quiz_attempts.result IS NOT NULL
				{$user_clause}
				{$course_filter}
				{$tab_clause}
				{$date_filter}",
				'attempt_started'
			)
		);
		//phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared

		return (int) $count;
	}

	/**
	 * Get the all quiz attempts
	 *
	 * @since 1.0.0
	 * @since 1.9.5 sorting params added.
	 * @since 3.8.0 refactor and query optimize.
	 * @since 4.0.0 date-range filtering added via $start_date / $end_date.
	 *
	 * @param integer $start              Query offset.
	 * @param integer $limit              Number of rows to return (0 = no limit).
	 * @param string  $search_filter      Search keyword matched against user email, display name, quiz title, and course title.
	 * @param string  $course_filter      Course ID (or array of IDs) to restrict results to.
	 * @param string  $start_date         Range start date (Y-m-d).
	 * @param string  $end_date           Range end date (Y-m-d).
	 * @param string  $order_filter       SQL ORDER BY direction – 'ASC' or 'DESC'.
	 * @param mixed   $result_state       Attempt result to filter by (pass|fail|pending). Null returns all results.
	 * @param boolean $count_only         When true, returns an integer count instead of rows.
	 * @param boolean $instructor_id_check When true, restricts results to courses the current user instructs.
	 *
	 * @return mixed Integer count when $count_only is true, array of row objects otherwise.
	 */
	public static function get_quiz_attempts( $start = 0, $limit = 10, $search_filter = '', $course_filter = array(), $start_date = '', $end_date = '', $order_filter = 'DESC', $result_state = null, $count_only = false, $instructor_id_check = false ) {
		global $wpdb;

		$start         = (int) $start;
		$limit         = (int) $limit;
		$search_filter = sanitize_text_field( $search_filter );
		$course_filter = sanitize_text_field( $course_filter );
		$order_filter  = sanitize_sql_orderby( $order_filter );

		$search_term_raw = $search_filter;
		$search_filter   = '%' . $wpdb->esc_like( $search_filter ) . '%';

		// Filter by course.
		if ( '' !== $course_filter ) {
			if ( ! is_array( $course_filter ) ) {
				$course_filter = array( $course_filter );
			}

			$course_ids    = QueryHelper::prepare_in_clause( array_map( 'intval', $course_filter ) );
			$course_filter = " AND quiz_attempts.course_id IN ($course_ids) ";
		}

		// Filter by date (single) or date range.
		$date_filter = '';
		if ( '' !== $start_date && '' !== $end_date ) {
			$start_date  = tutor_get_formated_date( 'Y-m-d', $start_date );
			$end_date    = tutor_get_formated_date( 'Y-m-d', $end_date );
			$date_filter = $wpdb->prepare( ' AND DATE(quiz_attempts.attempt_started_at) BETWEEN %s AND %s ', $start_date, $end_date );
		}

		$result_clause  = '';
		$select_columns = $count_only ? 'COUNT(DISTINCT quiz_attempts.attempt_id)' : 'DISTINCT quiz_attempts.*, quiz.post_title, users.user_email, users.user_login, users.display_name, course.post_title as course_title';
		$limit_offset   = $count_only || ( 0 === $limit && 0 === $start ) ? '' : $wpdb->prepare( ' LIMIT %d OFFSET %d', $limit, $start );

		// Get attempts by instructor ID.
		$instructor_clause = '';
		if ( $instructor_id_check ) {
			$current_user_id = get_current_user_id();
			$instructor_id   = tutor_utils()->has_user_role( 'administrator', $current_user_id ) ? null : $current_user_id;

			if ( $instructor_id ) {
				$instructor_clause = " INNER JOIN {$wpdb->usermeta} AS instructor_meta ON course.ID = instructor_meta.meta_value AND (instructor_meta.meta_key='_tutor_instructor_course_id' AND instructor_meta.user_id=$instructor_id) ";
			}
		}

		$result_clause = '';
		if ( in_array( $result_state, array( self::RESULT_PASS, self::RESULT_FAIL, self::RESULT_PENDING ), true ) ) {
			$result_clause = $wpdb->prepare( ' AND quiz_attempts.result = %s', $result_state );
		}

		//phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$query = $wpdb->prepare(
			"SELECT {$select_columns}
		 	FROM {$wpdb->prefix}tutor_quiz_attempts quiz_attempts
					INNER JOIN {$wpdb->posts} quiz ON quiz_attempts.quiz_id = quiz.ID
					INNER JOIN {$wpdb->users} AS users ON quiz_attempts.user_id = users.ID
					INNER JOIN {$wpdb->posts} AS course ON course.ID = quiz_attempts.course_id
					{$instructor_clause}
			WHERE 	quiz_attempts.attempt_ended_at IS NOT NULL
					AND (
							users.user_email = %s
							OR users.display_name LIKE %s
							OR quiz.post_title LIKE %s
							OR course.post_title LIKE %s
						)
					AND quiz_attempts.attempt_ended_at IS NOT NULL
					{$result_clause}
					{$course_filter}
					{$date_filter}
			ORDER 	BY quiz_attempts.attempt_ended_at {$order_filter} {$limit_offset}",
			$search_term_raw,
			$search_filter,
			$search_filter,
			$search_filter
		);
		//phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared

		//phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		return $count_only ? $wpdb->get_var( $query ) : $wpdb->get_results( $query );
	}

	/**
	 * Delete quiz attempt for user
	 *
	 * @since 1.9.5
	 *
	 * @param mixed $attempt_ids attempt ids.
	 *
	 * @return void
	 */
	public static function delete_quiz_attempt( $attempt_ids ) {
		// Singlular to array.
		global $wpdb;

		// Singular to array.
		! is_array( $attempt_ids ) ? $attempt_ids = array( $attempt_ids ) : 0;
		$attempt_ids                              = array_map( 'absint', array_filter( $attempt_ids ) );

		if ( count( $attempt_ids ) ) {
			// Collect file paths from all question types that store files (e.g. draw_image). Files deleted after DB for safety.
			$attempt_file_paths = apply_filters( 'tutor_quiz/attempt_file_paths_for_deletion', array(), $attempt_ids );
			$attempt_file_paths = is_array( $attempt_file_paths ) ? array_values( array_filter( array_unique( $attempt_file_paths ) ) ) : array();

			$attempt_ids = QueryHelper::prepare_in_clause( $attempt_ids );

			// Deleting attempt (comment), child attempt and attempt meta (comment meta).
			$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->prefix}tutor_quiz_attempts WHERE attempt_id IN({$attempt_ids})" ) ); //phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->prefix}tutor_quiz_attempt_answers WHERE quiz_attempt_id IN({$attempt_ids})" ) ); //phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared

			self::delete_files_by_paths( $attempt_file_paths );

			do_action( 'tutor_quiz/attempt_deleted', $attempt_ids );
		}
	}

	/**
	 * Delete files by absolute path (e.g. after DB rows have been removed).
	 *
	 * @since 4.0.0
	 *
	 * @param string[] $paths Array of absolute file paths.
	 *
	 * @return void
	 */
	public static function delete_files_by_paths( array $paths ) {
		foreach ( $paths as $path ) {
			if ( is_string( $path ) && '' !== $path && is_file( $path ) && is_readable( $path ) ) {
				wp_delete_file( $path );
			}
		}
	}

	/**
	 * Sorting params added on quiz attempt
	 *
	 * @since 1.9.5
	 *
	 * @param integer $start start.
	 * @param integer $limit limit.
	 * @param array   $course_ids course ids.
	 * @param string  $search_filter search filter.
	 * @param string  $course_filter course filter.
	 * @param string  $date_filter date filter.
	 * @param string  $order_filter order filter.
	 * @param mixed   $user_id user id.
	 * @param boolean $count_only is only count or not.
	 * @param boolean $all_attempt need all atempt or not.
	 *
	 * @return mixed
	 */
	public static function get_quiz_attempts_by_course_ids( $start = 0, $limit = 10, $course_ids = array(), $search_filter = '', $course_filter = '', $date_filter = '', $order_filter = '', $user_id = null, $count_only = false, $all_attempt = false ) {
		global $wpdb;
		$search_filter = sanitize_text_field( $search_filter );
		$course_filter = absint( $course_filter );
		$date_filter   = sanitize_text_field( $date_filter );
		$start         = absint( $start );
		$limit         = absint( $limit );

		$order_direction = QueryHelper::get_valid_sort_order( $order_filter );

		$course_ids    = array_filter( array_map( 'absint', (array) $course_ids ) );
		$course_ids_in = count( $course_ids ) ? ' AND quiz_attempts.course_id IN (' . QueryHelper::prepare_in_clause( $course_ids ) . ') ' : '';

		$search_filter   = $search_filter ? '%' . $wpdb->esc_like( $search_filter ) . '%' : '';
		$search_term_raw = $search_filter;
		$search_filter   = $search_filter ? $wpdb->prepare( 'AND ( users.user_email = %s OR users.display_name LIKE %s OR quiz.post_title LIKE %s OR course.post_title LIKE %s )', $search_term_raw, $search_filter, $search_filter, $search_filter ) : '';

		$course_filter = 0 !== $course_filter ? " AND quiz_attempts.course_id = {$course_filter} " : '';
		if ( '' !== $date_filter ) {
			$formatted_date = tutor_get_formated_date( 'Y-m-d', $date_filter );
			$date_filter    = '' !== $formatted_date ? $wpdb->prepare( ' AND DATE(quiz_attempts.attempt_started_at) = CAST(%s AS DATE) ', $formatted_date ) : '';
		} else {
			$date_filter = '';
		}
		$user_filter = $user_id ? ' AND user_id = ' . absint( $user_id ) . ' ' : '';

		$limit_offset = $count_only || ( 0 === $limit && 0 === $start ) ? '' : " LIMIT {$start}, {$limit} ";
		$select_col   = $count_only ? ' COUNT(DISTINCT quiz_attempts.attempt_id) ' : ' quiz_attempts.*, quiz.* ';

		$attempt_type = $all_attempt ? '' : " AND quiz_attempts.attempt_status != 'attempt_started' ";

		$query = "SELECT {$select_col}
			FROM	{$wpdb->prefix}tutor_quiz_attempts AS quiz_attempts
					INNER JOIN {$wpdb->posts} AS quiz
							ON quiz_attempts.quiz_id = quiz.ID
					INNER JOIN {$wpdb->users} AS users
							ON quiz_attempts.user_id = users.ID
					INNER JOIN {$wpdb->posts} AS course
							ON course.ID = quiz_attempts.course_id
			WHERE 	1=1
					{$attempt_type}
					{$course_ids_in}
					{$search_filter}
					{$course_filter}
					{$date_filter}
					{$user_filter}
			ORDER 	BY quiz_attempts.attempt_id {$order_direction} {$limit_offset};";

		//phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		return $count_only ? $wpdb->get_var( $query ) : $wpdb->get_results( $query );
	}

	/**
	 * Obtain quiz data based on student quiz attempts.
	 *
	 * @since 4.0.0
	 *
	 * @param integer $user_id the user id.
	 * @param integer $course_id the course id.
	 * @param integer $start the query offset.
	 * @param integer $limit the query limit.
	 * @param string  $order_filter filter for ASC or DESC order.
	 * @param array   $args list of filters to apply.
	 *
	 * @return array
	 */
	public static function get_attempted_quizzes( $user_id = 0, $course_id = 0, $start = 0, $limit = 0, $order_filter = 'DESC', $args = array() ) {
		$quiz_table    = 'posts as quiz';
		$user_table    = 'users as users';
		$courses_table = 'posts as course';

		$join_conditions = array(
			array(
				'type'  => 'INNER',
				'table' => $quiz_table,
				'on'    => 'quiz_attempts.quiz_id = quiz.ID',
			),
			array(
				'type'  => 'INNER',
				'table' => $user_table,
				'on'    => 'quiz_attempts.user_id = users.ID',
			),
			array(
				'type'  => 'INNER',
				'table' => $courses_table,
				'on'    => 'course.ID = quiz_attempts.course_id',
			),
		);

		$where_conditions = array(
			'quiz_attempts.attempt_status' => array( '!=', 'attempt_started' ),
			'user_id'                      => $user_id,
		);

		if ( $course_id ) {
			$where_conditions['quiz_attempts.course_id'] = $course_id;
		}

		if ( isset( $args['status'] ) && ! empty( $args['status'] ) ) {
			$where_conditions['quiz_attempts.result'] = $args['status'];
		}

		$quiz_ids = QueryHelper::get_joined_data(
			self::ATTEMPTS_TABLE . ' as quiz_attempts',
			$join_conditions,
			array( 'DISTINCT quiz_attempts.quiz_id,quiz_attempts.course_id' ),
			$where_conditions,
			array(),
			'quiz_attempts.quiz_id',
			$limit,
			$start,
			$order_filter,
			'ARRAY_A',
		);

		return $quiz_ids;
	}

	/**
	 * Get answers list by quiz question
	 *
	 * @since 1.0.0
	 *
	 * @param int  $question_id question ID.
	 * @param bool $rand rand.
	 *
	 * @return array|bool|null|object
	 */
	public static function get_answers_by_quiz_question( $question_id, $rand = false ) {
		global $wpdb;

		$question = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT *
			FROM	{$wpdb->prefix}tutor_quiz_questions
			WHERE	question_id = %d;
			",
				$question_id
			)
		);

		if ( ! $question ) {
			return false;
		}

		$order = ' answer_order ASC ';

		if ( $rand ) {
			$order = ' RAND() ';
		}

		//phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$answers = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT *
			FROM 	{$wpdb->prefix}tutor_quiz_question_answers
			WHERE 	belongs_question_id = %d
					AND belongs_question_type = %s
			ORDER BY {$order}
			",
				$question_id,
				$question->question_type
			)
		);
		//phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared

		return $answers;
	}

	/**
	 * Get quiz answers by attempt id
	 *
	 * @since 1.0.0
	 *
	 * @param mixed $attempt_id attempt ID.
	 * @param bool  $add_index need index or not.
	 *
	 * @return array|null|object
	 */
	public static function get_quiz_answers_by_attempt_id( $attempt_id, $add_index = false ) {
		global $wpdb;

		$ids    = is_array( $attempt_id ) ? $attempt_id : array( $attempt_id );
		$ids_in = implode( ',', $ids );

		if ( empty( $ids_in ) ) {
			// Prevent empty.
			return array();
		}

		//phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$results = $wpdb->get_results(
			"SELECT answers.*,
					question.*
			FROM 	{$wpdb->prefix}tutor_quiz_attempt_answers answers
					LEFT JOIN {$wpdb->prefix}tutor_quiz_questions question
						   ON answers.question_id = question.question_id
			WHERE 	answers.quiz_attempt_id IN ({$ids_in})
			ORDER BY attempt_answer_id ASC;"
		);
		//phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared

		if ( $add_index ) {
			$new_array = array();

			foreach ( $results as $result ) {
				! isset( $new_array[ $result->quiz_attempt_id ] ) ? $new_array[ $result->quiz_attempt_id ] = array() : 0;
				$new_array[ $result->quiz_attempt_id ][] = $result;
			}

			return $new_array;
		}

		return $results;
	}

	/**
	 * Get committed attempt answers keyed by question ID.
	 *
	 * @since 4.2.0
	 *
	 * @param int $attempt_id Attempt ID.
	 *
	 * @return array<int, object>
	 */
	public static function get_committed_answers_by_attempt( int $attempt_id ): array {
		global $wpdb;

		if ( empty( $attempt_id ) ) {
			return array();
		}

		$results = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT question_id, given_answer, is_correct, achieved_mark
				   FROM {$wpdb->prefix}tutor_quiz_attempt_answers
				  WHERE quiz_attempt_id = %d",
				$attempt_id
			),
			OBJECT_K
		);

		return is_array( $results ) ? $results : array();
	}

	/**
	 * Get attempt answers aggregated statistics (earned marks, answered count).
	 *
	 * @since 4.2.0
	 *
	 * @param int $attempt_id Attempt ID.
	 *
	 * @return object{total_earned_marks: float, total_answered_count: int}
	 */
	public static function get_attempt_answers_stats( int $attempt_id ): object {
		$default = (object) array(
			'total_earned_marks'   => 0.0,
			'total_answered_count' => 0,
		);

		if ( $attempt_id <= 0 ) {
			return $default;
		}

		global $wpdb;

		$stats = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT COALESCE(SUM(achieved_mark), 0) AS total_earned_marks,
						COUNT(*) AS total_answered_count
				   FROM {$wpdb->prefix}tutor_quiz_attempt_answers
				  WHERE quiz_attempt_id = %d",
				$attempt_id
			)
		);

		if ( ! $stats ) {
			return $default;
		}

		return (object) array(
			'total_earned_marks'   => (float) $stats->total_earned_marks,
			'total_answered_count' => (int) $stats->total_answered_count,
		);
	}

	/**
	 * Check whether an attempt answer should be treated as skipped.
	 *
	 * @since 4.0.0
	 *
	 * @param object|null $attempt_answer Attempt answer object.
	 *
	 * @return bool
	 */
	public static function is_attempt_answer_skipped( $attempt_answer ): bool {
		if ( ! is_object( $attempt_answer ) ) {
			return true;
		}

		$given_answer = tutor_unserialize( $attempt_answer->given_answer ?? '' );

		if ( is_array( $given_answer ) ) {
			$given_answer = array_filter(
				array_map(
					static function ( $item ) {
						return trim( wp_strip_all_tags( (string) $item ) );
					},
					$given_answer
				),
				static function ( string $item ) {
					return '' !== $item;
				}
			);

			return empty( $given_answer );
		}

		return apply_filters( 'tutor_is_attempt_answer_skipped', '' === trim( wp_strip_all_tags( (string) $given_answer ) ), $attempt_answer );
	}

	/**
	 * Filter attempt answers for attempt-details views.
	 *
	 * @since 4.0.0
	 *
	 * @param array $attempt_answers Attempt answer rows.
	 * @param bool  $is_instructor_review Whether the current view is instructor review.
	 *
	 * @return array
	 */
	public static function filter_attempt_answers_for_details( $attempt_answers, bool $is_instructor_review = false ): array {
		if ( ! is_array( $attempt_answers ) ) {
			return array();
		}

		return array_values(
			array_filter(
				$attempt_answers,
				static function ( $attempt_answer ) use ( $is_instructor_review ) {
					if ( ! is_object( $attempt_answer ) ) {
						return false;
					}

					if ( $is_instructor_review ) {
						return true;
					}

					return ! self::is_attempt_answer_skipped( $attempt_answer );
				}
			)
		);
	}

	/**
	 * Normalize a text answer so typed and stored answers can be compared.
	 *
	 * Ignores letter case, surrounding space, WordPress slashes (typed and stored
	 * answers can have a different slash level) and the curly quotes and
	 * non-breaking spaces that phone keyboards and copy-paste add.
	 *
	 * @since 4.3.0
	 *
	 * @param mixed $answer Typed or stored answer text.
	 *
	 * @return string
	 */
	public static function normalize_text_answer( $answer ): string {
		$answer = preg_replace( array( '/\\\\+(?=["\'])/', '/\\\\+/' ), array( '', '\\\\' ), (string) $answer );
		$answer = strtr(
			$answer,
			array(
				"\u{2018}" => "'",
				"\u{2019}" => "'",
				"\u{201C}" => '"',
				"\u{201D}" => '"',
				"\u{00A0}" => ' ',
			)
		);
		$answer = trim( $answer );

		return function_exists( 'mb_strtolower' ) ? mb_strtolower( $answer, 'UTF-8' ) : strtolower( $answer );
	}

	/**
	 * Get normalized attempt-answer status.
	 *
	 * Manually graded questions have a separate lifecycle: pending until reviewed,
	 * then graded. Auto-graded questions use the attempt-answer correctness constants.
	 *
	 * Status rules follow legacy attempt-details logic:
	 * - correct: is_correct is truthy.
	 * - pending: is_correct is null for manually reviewed question types.
	 * - incorrect: all other cases.
	 * - graded: is_correct set after an instructor reviews a manually reviewed question.
	 * - skipped: question has no given answer.
	 *
	 * @since 4.0.0
	 * @since 4.1.0 Added manual graded questions and filter hook.
	 *
	 * @param object $attempt_answer Attempt answer object.
	 *
	 * @return string One of: pending, correct, incorrect, graded, skipped (or one from the filter).
	 */
	public static function get_attempt_answer_status( $attempt_answer ): string {
		$question_type = (string) ( $attempt_answer->question_type ?? '' );
		$is_correct    = $attempt_answer->is_correct ?? null;

		if ( 'image_matching' === $question_type ) {
			$question_type = 'matching';
		}

		if ( 'single_choice' === $question_type ) {
			$question_type = 'multiple_choice';
		}

		if ( self::is_attempt_answer_skipped( $attempt_answer ) ) {
			$status = 'skipped';
		} elseif ( null === $is_correct ) {
			$status = 'pending';
		} elseif ( in_array( $question_type, self::get_manual_review_types(), true ) ) {
			$status = 'graded';
		} elseif ( self::ATTEMPT_ANSWER_CORRECT === (int) $is_correct ) {
			$status = 'correct';
		} else {
			$status = 'incorrect';
		}

		return apply_filters( 'tutor_quiz_attempt_answer_status', $status, $attempt_answer );
	}

	/**
	 * Get attempt answer status badge metadata.
	 *
	 * @since 4.1.0
	 *
	 * @param object|null $attempt_answer Attempt answer object.
	 *
	 * @return array Associative array with status, label, variant, label_map, and variant_map.
	 */
	public static function get_attempt_answer_badge( $attempt_answer ): array {
		$status = $attempt_answer ? self::get_attempt_answer_status( $attempt_answer ) : 'skipped';

		$label_map = array(
			'pending'   => __( 'Pending', 'tutor' ),
			'correct'   => __( 'Correct', 'tutor' ),
			'incorrect' => __( 'Incorrect', 'tutor' ),
			'graded'    => __( 'Graded', 'tutor' ),
			'skipped'   => __( 'Skipped', 'tutor' ),
		);

		$variant_map = array(
			'pending'   => Badge::WARNING,
			'correct'   => Badge::SUCCESS,
			'incorrect' => Badge::ERROR,
			'graded'    => Badge::HIGHLIGHT,
			'skipped'   => Badge::INFO,
		);

		// Legacy class map: old `label-*` CSS classes used by the admin attempt-details
		// badge rendering. The new Badge component variant map is used instead where available.
		$class_map = array(
			'pending'   => 'label-warning',
			'correct'   => 'label-success',
			'incorrect' => 'label-danger',
			'graded'    => 'label-primary',
			'skipped'   => 'label-default',
		);

		$badge = array(
			'status'      => $status,
			'label'       => $label_map[ $status ] ?? '',
			'variant'     => $variant_map[ $status ] ?? Badge::INFO,
			'class'       => $class_map[ $status ] ?? 'label-default',
			'label_map'   => $label_map,
			'variant_map' => $variant_map,
			'class_map'   => $class_map,
		);

		return apply_filters( 'tutor_quiz_attempt_answer_badge', $badge, $attempt_answer );
	}

	/**
	 * Render attempt answer status badge.
	 *
	 * @since 4.1.0
	 *
	 * @param object|null $attempt_answer Attempt answer object.
	 * @param array       $options Optional rendering options (is_instructor_review, review_field_name).
	 *
	 * @return void
	 */
	public static function render_attempt_answer_badge( $attempt_answer, array $options = array() ): void {
		$badge                = self::get_attempt_answer_badge( $attempt_answer );
		$is_instructor_review = ! empty( $options['is_instructor_review'] );
		$review_field_name    = (string) ( $options['review_field_name'] ?? '' );
		$is_skipped           = self::is_attempt_answer_skipped( $attempt_answer );

		if ( $is_instructor_review && ! $is_skipped && $review_field_name ) {
			$label_map   = tutor_json_encode( $badge['label_map'] );
			$variant_map = tutor_json_encode( $badge['variant_map'] );

			// Whitelist-sanitize: only alphanumerics, underscores, and brackets are safe
			// inside a JS single-quoted string literal (esc_attr does not escape ').
			$field = preg_replace( '/[^a-zA-Z0-9_\[\]]/', '', $review_field_name );

			Badge::make()
				->rounded()
				->attr( 'x-text', "({$label_map})[watch('{$field}')] ?? ''" )
				->attr( ':class', "'tutor-badge tutor-badge-rounded tutor-badge-' + (({$variant_map})[watch('{$field}')] ?? 'info')" )
				->render();
		} else {
			if ( empty( $badge['label'] ) ) {
				return;
			}

			Badge::make()
				->label( $badge['label'] )
				->variant( $badge['variant'] )
				->rounded()
				->render();
		}
	}

	/**
	 * Get attempt answer counts categorized by status.
	 *
	 * Fully correct answers are counted under 'correct', incorrect answers under 'incorrect',
	 * and skipped answers under 'skipped'. When total quiz questions is provided and exceeds
	 * non-skipped answer rows (e.g. when skipped rows were filtered out or not inserted),
	 * remaining questions are counted as 'skipped'. Pending and graded answers are excluded
	 * unless extended via the `tutor_quiz_attempt_answer_counts` filter.
	 *
	 * @since 4.1.0
	 * @since 4.3.0 Added skipped count and optional `$total_questions` parameter.
	 *
	 * @param array|null $answers         List of answer objects.
	 * @param int        $total_questions Optional total questions in the quiz attempt.
	 *
	 * @return array Associative array with answer status counts.
	 */
	public static function get_attempt_answer_counts( $answers, int $total_questions = 0 ): array {
		$counts = array(
			'correct'   => 0,
			'incorrect' => 0,
			'skipped'   => 0,
		);

		$answered_count = 0;

		if ( is_array( $answers ) ) {
			foreach ( $answers as $answer ) {
				$status = self::get_attempt_answer_status( $answer );
				if ( 'skipped' !== $status ) {
					++$answered_count;
				}
				if ( isset( $counts[ $status ] ) ) {
					++$counts[ $status ];
				}
			}
		}

		if ( $total_questions > $answered_count ) {
			$counts['skipped'] = max( $counts['skipped'], $total_questions - $answered_count );
		}

		return apply_filters( 'tutor_quiz_attempt_answer_counts', $counts, $answers );
	}

	/**
	 * Get single answer by answer_id
	 *
	 * @since 1.0.0
	 *
	 * @param array|init $answer_id answer id.
	 *
	 * @return array|null|object
	 */
	public static function get_answer_by_id( $answer_id ) {
		global $wpdb;

		! is_array( $answer_id ) ? $answer_id = array( $answer_id ) : 0;

		$answer_id = array_filter( (array) $answer_id );
		if ( empty( $answer_id ) ) {
			return array();
		}

		$answer_id = array_map(
			function ( $id ) {
				return "'" . esc_sql( $id ) . "'";
			},
			$answer_id
		);

		$in_ids_string = implode( ', ', $answer_id );

		//phpcs:disable WordPress.DB.PreparedSQL.NotPrepared
		$answer = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT answer.*,
					question.question_title,
					question.question_type
			FROM 	{$wpdb->prefix}tutor_quiz_question_answers answer
					LEFT JOIN {$wpdb->prefix}tutor_quiz_questions question
						   ON answer.belongs_question_id = question.question_id
			WHERE 	answer.answer_id IN (" . $in_ids_string . ')
					AND 1 = %d;
			',
				1
			)
		);
		//phpcs:enable WordPress.DB.PreparedSQL.NotPrepared

		return $answer;
	}

	/**
	 * Get formatted quiz attempt date.
	 *
	 * Uses attempt end date if available; falls back to start date.
	 *
	 * @since 4.2.2
	 *
	 * @param object|array $attempt_data Attempt data object or array.
	 * @param string       $format       Optional date format.
	 *
	 * @return string Formatted date or empty string.
	 */
	public static function get_attempt_date( $attempt_data, string $format = '' ): string {
		$attempt_data = (object) $attempt_data;
		$date         = ! empty( $attempt_data->attempt_ended_at )
			? $attempt_data->attempt_ended_at
			: ( ! empty( $attempt_data->attempt_started_at ) ? $attempt_data->attempt_started_at : '' );

		if ( empty( $date ) ) {
			return '';
		}

		return tutor_i18n_get_formated_date( $date, $format );
	}

	/**
	 * Get quiz attempt timing
	 *
	 * @since 1.0.0
	 *
	 * @param mixed $attempt_data attempt data.
	 * @return array
	 */
	public static function get_quiz_attempt_timing( $attempt_data ) {
		$attempt_duration       = '';
		$attempt_duration_taken = '';
		$attempt_info           = @unserialize( $attempt_data->attempt_info );
		if ( is_array( $attempt_info ) ) {
			// Allowed duration.
			if ( isset( $attempt_info['time_limit'] ) ) {
				//phpcs:ignore WordPress.WP.I18n.NonSingularStringLiteralText
				$time_type        = __( ucwords( tutor_utils()->array_get( 'time_limit.time_type', $attempt_info, 'minutes' ) ), 'tutor' );
				$time_value       = tutor_utils()->array_get( 'time_limit.time_value', $attempt_info, 0 );
				$attempt_duration = $time_value . ' ' . $time_type;
			}

			// Taken duration.
			$seconds                = strtotime( $attempt_data->attempt_ended_at ) - strtotime( $attempt_data->attempt_started_at );
			$attempt_duration_taken = tutor_utils()->seconds_to_time( $seconds );
		}

		return compact( 'attempt_duration', 'attempt_duration_taken' );
	}

	/**
	 * Check student is passed in a quiz or not.
	 * Quiz retry mode: student required at least one quiz passed in attempts
	 *
	 * @since 2.1.0
	 *
	 * @param int $quiz_id quiz ID.
	 * @param int $user_id user ID.
	 *
	 * @return boolean
	 */
	public static function is_quiz_passed( $quiz_id, $user_id = 0 ) {
		global $wpdb;

		$user_id             = tutor_utils()->get_user_id( $user_id );
		$attempts            = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$wpdb->prefix}tutor_quiz_attempts WHERE user_id=%d AND quiz_id=%d", $user_id, $quiz_id ) );
		$required_percentage = tutor_utils()->get_quiz_option( $quiz_id, 'passing_grade', 0 );

		foreach ( $attempts as $attempt ) {
			$earned_percentage = self::calculate_attempt_earned_percentage( $attempt );
			if ( $earned_percentage >= $required_percentage ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Get all question type for a quiz
	 *
	 * @since 2.1.0
	 *
	 * @param integer $quiz_id quiz ID.
	 *
	 * @return array
	 */
	public static function get_quiz_question_types( int $quiz_id ) {
		global $wpdb;
		$types = $wpdb->get_col(
			$wpdb->prepare( "SELECT DISTINCT question_type FROM {$wpdb->prefix}tutor_quiz_questions WHERE quiz_id=%d", $quiz_id )
		);

		return $types;
	}

	/**
	 * Check a quiz attempt need manual review or not
	 *
	 * @since 2.1.0
	 *
	 * @param int $quiz_id quiz ID.
	 *
	 * @return boolean
	 */
	public static function is_manual_review_required( $quiz_id ) {
		$required              = false;
		$review_question_types = self::get_manual_review_types();
		$question_types        = self::get_quiz_question_types( $quiz_id );

		foreach ( $review_question_types as $type ) {
			if ( in_array( $type, $question_types, true ) ) {
				$required = true;
				break;
			}
		}

		return $required;
	}

	/**
	 * Get last or first quiz attempt
	 *
	 * @since 2.1.0
	 * @since 2.1.3   user_id param added.
	 *
	 * @param integer $quiz_id  quiz id to get attempt of.
	 * @param integer $user_id  user ID who attempt the quiz.
	 * @param string  $order  ASC or DESC, default is DESC
	 *                pass ASC to get first attempt.
	 *
	 * @return mixed  object on success, null on failure
	 */
	public function get_first_or_last_attempt( int $quiz_id, int $user_id = 0, string $order = 'DESC' ) {
		$attempt = QueryHelper::get_row(
			$this->get_table(),
			array(
				'quiz_id' => $quiz_id,
				'user_id' => tutor_utils()->get_user_id( $user_id ),
			),
			'attempt_id',
			$order
		);
		return $attempt;
	}

	/**
	 * Get total number of quizzes by course id
	 *
	 * @since 2.2.0
	 *
	 * @param int|array $course_id Course id or array of course ids.
	 *
	 * @return int
	 */
	public static function get_quiz_count_by_course( $course_id ) {
		global $wpdb;

		$and_clause = is_array( $course_id ) && count( $course_id ) ? ' AND post_parent IN (' . QueryHelper::prepare_in_clause( $course_id ) . ')' : "AND post_parent = $course_id";

		//phpcs:disable
		$count = $wpdb->get_var(
			$wpdb->prepare(
				"SELECT
					COUNT(ID) 
				FROM {$wpdb->posts}
				WHERE post_parent IN 
					(SELECT
						ID 
					FROM {$wpdb->posts} 
						WHERE post_type = %s
						{$and_clause}
						AND post_status = %s
					)
					AND post_type = %s 
					AND post_status = %s",
				'topics',
				'publish',
				'tutor_quiz',
				'publish'
			)
		);
		//phpcs:enable
		return $count ? $count : 0;
	}

	/**
	 * Get final quiz result depending on all attempts.
	 *
	 * @since 2.4.0
	 *
	 * @param int $quiz_id quiz id.
	 * @param int $user_id user id.
	 *
	 * @return string pass, fail, pending
	 */
	public static function get_quiz_result( $quiz_id, $user_id = 0 ) {
		global $wpdb;

		$all_pending = true;
		$result      = self::RESULT_PENDING;

		$user_id      = tutor_utils()->get_user_id( $user_id );
		$attempt_list = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$wpdb->prefix}tutor_quiz_attempts WHERE user_id=%d AND quiz_id=%d", $user_id, $quiz_id ) );

		$total_pending_attempt = (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(attempt_id) total
				FROM {$wpdb->prefix}tutor_quiz_attempts
				WHERE result=%s AND quiz_id = %d AND user_id = %d
				",
				self::RESULT_PENDING,
				$quiz_id,
				$user_id
			)
		);

		if ( count( $attempt_list ) !== $total_pending_attempt ) {
			$all_pending = false;
		}

		if ( false === $all_pending ) {
			$required_percentage = tutor_utils()->get_quiz_option( $quiz_id, 'passing_grade', 0 );
			foreach ( $attempt_list as $attempt ) {
				$earned_percentage = self::calculate_attempt_earned_percentage( $attempt );
				if ( $earned_percentage >= $required_percentage ) {
					// If at least one attempt passed then quiz passed.
					$result = self::RESULT_PASS;
					break;
				} else {
					$result = self::RESULT_FAIL;
				}
			}
		}

		return $result;
	}

	/**
	 * Get quiz attempt details
	 *
	 * @since 2.6.1
	 *
	 * @param integer $attempt_id attempt id.
	 *
	 * @return mixed
	 */
	public static function quiz_attempt_details( int $attempt_id ) {
		global $wpdb;

		$table_quiz_attempt_answers  = $wpdb->prefix . 'tutor_quiz_attempt_answers';
		$table_quiz_questions        = $wpdb->prefix . 'tutor_quiz_questions';
		$table_quiz_attempts         = $wpdb->prefix . 'tutor_quiz_attempts';
		$table_quiz_question_answers = $wpdb->prefix . 'tutor_quiz_question_answers';

		$query = "SELECT 
				ques.question_id, 
				ques.question_title, 
				ques.question_type, 
				(
				SELECT 
					GROUP_CONCAT(answer_title) 
				FROM 
					{$table_quiz_question_answers} 
				WHERE 
					belongs_question_id = ques.question_id 
					AND is_correct = 1
				) AS correct_answers,
				
				(
			
				SELECT
			
				CASE
					WHEN CHAR_LENGTH(att_ans.given_answer) = 1 AND att_ans.given_answer REGEXP '^[0-9]$' THEN
					-- If given_answer is a single digit integer
					(
						SELECT
						answer_title
						FROM
						{$table_quiz_question_answers}
						WHERE
						answer_id = CAST(att_ans.given_answer AS UNSIGNED)
					)
					WHEN CHAR_LENGTH(att_ans.given_answer) > 1 AND SUBSTRING(att_ans.given_answer, 1, 2) = 'a:' THEN
					-- If given_answer is serialized array
					(
						att_ans.given_answer
					)
					ELSE
					-- If given_answer is a serialized string
					att_ans.given_answer
				END
				) AS given_answer, 
				att_ans.question_mark, 
				att_ans.achieved_mark, 
				att_ans.is_correct,
				(
					SELECT 
						attempt_info
					FROM {$table_quiz_attempts}
					WHERE attempt_id = {$attempt_id}
					LIMIT 1
				) AS attempt_info
			FROM 
				{$table_quiz_attempt_answers} AS att_ans 
				JOIN {$table_quiz_questions} AS ques ON ques.question_id = att_ans.question_id 
				JOIN {$table_quiz_question_answers} AS ans ON ans.answer_id = att_ans.attempt_answer_id 
			WHERE 
				quiz_attempt_id = %d
			LIMIT 
				50		
		";

		//phpcs:ignore
		$result = $wpdb->get_results( $wpdb->prepare( $query, $attempt_id ) );

		// If array and count result then loop with each result and prepare given answer.
		if ( is_array( $result ) && count( $result ) ) {
			foreach ( $result as $key => $value ) {
				// Check if given answer is a serialized string.
				if ( is_serialized( $value->given_answer ) ) {
					$given_answers                = tutor_utils()->get_answer_by_id( maybe_unserialize( $value->given_answer ) );
					$result[ $key ]->given_answer = array_column( $given_answers, 'answer_title' );
				} elseif ( is_numeric( $value->given_answer ) ) {
					$given_answers                = tutor_utils()->get_answer_by_id( maybe_unserialize( $value->given_answer ) );
					$result[ $key ]->given_answer = array_column( $given_answers, 'answer_title' );
				}
			}
		}

		return $result;
	}

	/**
	 * Get a question record.
	 *
	 * @since 3.0.0
	 *
	 * @param int $question_id quiz question id.
	 *
	 * @return array|object|null|void
	 */
	public static function get_question( $question_id ) {
		global $wpdb;
		return $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$wpdb->prefix}tutor_quiz_questions WHERE question_id = %d", $question_id ) );
	}

	/**
	 * Get all answer's of a quiz question.
	 *
	 * @since 3.0.0
	 *
	 * @param int    $question_id question id.
	 * @param string $question_type question type.
	 *
	 * @return array
	 */
	public static function get_question_answers( $question_id, $question_type = null ) {
		global $wpdb;

		$query = "SELECT * FROM {$wpdb->prefix}tutor_quiz_question_answers WHERE belongs_question_id = %d";

		if ( $question_type ) {
			$query .= ' AND belongs_question_type = %s ORDER BY answer_order ASC';
			//phpcs:ignore
			$answers = $wpdb->get_results( $wpdb->prepare( $query, $question_id, $question_type ) );
		} else {
			$query .= ' ORDER BY answer_order ASC';
			//phpcs:ignore
			$answers = $wpdb->get_results( $wpdb->prepare( $query, $question_id ) );
		}

		foreach ( $answers as $answer ) {
			$answer->answer_title = stripslashes( $answer->answer_title );
			if ( self::QUESTION_TYPE_MATCHING === $answer->belongs_question_type ) {
				$answer->answer_two_gap_match = stripslashes( (string) $answer->answer_two_gap_match );
			}
			if ( $answer->image_id ) {
				$answer->image_url = wp_get_attachment_url( $answer->image_id );
			}
		}

		/**
		 * Filter question answers after loading (e.g. expand stored mask paths for REST/API).
		 *
		 * @param array       $answers        Answer rows.
		 * @param int         $question_id    Question id.
		 * @param string|null $question_type  Question type when known.
		 */
		return apply_filters( 'tutor_quiz_question_answers', $answers, $question_id, $question_type );
	}

	/**
	 * Get full image URL for a quiz answer.
	 *
	 * Uses attachment ID if present; falls back to stored image URL.
	 *
	 * @since 4.0.0
	 *
	 * @param object $answer Quiz answer object.
	 * @param string $size   Image size to retrieve. Default full.
	 *
	 * @return string
	 */
	public static function get_answer_image_url( $answer, $size = 'full' ) {
		if ( empty( $answer ) ) {
			return '';
		}

		if ( ! empty( $answer->image_id ) ) {
			$url = wp_get_attachment_image_url( $answer->image_id, $size );
			if ( $url ) {
				return $url;
			}
		}

		if ( ! empty( $answer->image_url ) ) {
			return $answer->image_url;
		}

		return '';
	}

	/**
	 * Get next answer order SL no
	 *
	 * @since 3.0.0
	 *
	 * @param int $question_id question id.
	 * @param int $question_type question type.
	 *
	 * @return int
	 */
	public static function get_next_answer_order( $question_id, $question_type ) {
		global $wpdb;
		$max_id = (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT MAX(answer_order) FROM {$wpdb->prefix}tutor_quiz_question_answers WHERE belongs_question_id = %d AND belongs_question_type = %s",//phpcs:ignore
				$question_id,
				$question_type
			)
		);

		return $max_id + 1;
	}

	/**
	 * Get quiz details by quiz id.
	 *
	 * @since 3.0.0
	 *
	 * @param int $quiz_id quiz id.
	 *
	 * @return object
	 */
	public static function get_quiz_details( $quiz_id ) {
		$quiz              = get_post( $quiz_id );
		$quiz->quiz_option = get_post_meta( $quiz_id, Quiz::META_QUIZ_OPTION, true );
		$quiz->questions   = tutor_utils()->get_questions_by_quiz( $quiz_id );

		if ( ! is_array( $quiz->questions ) ) {
			$quiz->questions = array();
		}

		foreach ( $quiz->questions as $question ) {
			$question->question_answers = self::get_question_answers( $question->question_id, $question->question_type );
			if ( isset( $question->question_settings ) ) {
				$question->question_settings = maybe_unserialize( $question->question_settings );
			}
		}

		return $quiz;
	}

	/**
	 * Calculate attempt earned percentage
	 *
	 * @since 3.7.1
	 *
	 * @param int|object $attempt attempt id or attempt object.
	 *
	 * @return float
	 */
	public static function calculate_attempt_earned_percentage( $attempt ) {
		if ( is_numeric( $attempt ) ) {
			$attempt = tutor_utils()->get_attempt( $attempt );
		}

		if ( ! $attempt ) {
			return 0;
		}

		$total_marks  = (float) $attempt->total_marks;
		$earned_marks = (float) $attempt->earned_marks;

		$earned_percentage = ( $earned_marks > 0 && $total_marks > 0 )
				? number_format( ( $earned_marks * 100 ) / $total_marks )
				: 0;

		return $earned_percentage;
	}


	/**
	 * Prepare attempt result from attempt data.
	 *
	 * @since 3.7.1
	 *
	 * @param int|object $attempt attempt id or object.
	 *
	 * @return string pass, fail, pending
	 */
	public static function prepare_attempt_result( $attempt ) {
		if ( is_numeric( $attempt ) ) {
			$attempt = tutor_utils()->get_attempt( $attempt );
		}

		if ( ! $attempt ) {
			return false;
		}

		$attempt_info = maybe_unserialize( $attempt->attempt_info );
		$answers_map  = self::get_quiz_answers_by_attempt_id( $attempt->attempt_id, true );

		$earned_percentage = self::calculate_attempt_earned_percentage( $attempt );
		$passing_grade     = (int) $attempt_info['passing_grade'] ?? 0;

		$answers = $answers_map[ $attempt->attempt_id ] ?? array();
		$answers = is_array( $answers ) ? $answers : array();

		$has_pending = (bool) count(
			array_filter(
				$answers,
				fn( $answer ) => null === $answer->is_correct && ! self::is_attempt_answer_skipped( $answer )
			)
		);

		if ( $has_pending ) {
			$result = self::RESULT_PENDING;
		} else {
			$result = ( $earned_percentage >= $passing_grade ) ? self::RESULT_PASS : self::RESULT_FAIL;
		}

		return $result;
	}

	/**
	 * Get a quiz attempt result
	 *
	 * @since 3.7.1
	 *
	 * @param int $attempt_id attempt id.
	 *
	 * @return string pass, fail, pending
	 */
	public static function get_attempt_result( $attempt_id ) {
		$attempt = tutor_utils()->get_attempt( $attempt_id );
		if ( ! $attempt ) {
			return false;
		}

		/**
		 * If result is processed then return it
		 *
		 * @since 3.7.1
		 */
		if ( isset( $attempt->result ) && ! empty( $attempt->result ) ) {
			return $attempt->result;
		}

		/**
		 * Backward compatibility for getting a attempt result
		 *
		 * @since 3.7.1
		 */
		$result = self::prepare_attempt_result( $attempt );

		return $result;
	}

	/**
	 * Update attempt result.
	 *
	 * @param int $attempt_id attempt id.
	 *
	 * @return bool
	 */
	public static function update_attempt_result( $attempt_id ) {
		$attempt_result = self::prepare_attempt_result( $attempt_id );
		if ( $attempt_result ) {
			QueryHelper::update(
				QueryHelper::prepare_table_name( 'tutor_quiz_attempts' ),
				array( 'result' => $attempt_result ),
				array( 'attempt_id' => $attempt_id )
			);

			return true;
		}

		return false;
	}

	/**
	 * Kill the current execution if user don't have access to this quiz
	 *
	 * @since 4.0.2
	 *
	 * @param int  $quiz_id Quiz id to check the access.
	 * @param int  $course_id Quiz's course id.
	 * @param bool $wp_die Whether to die the execution or not.
	 *
	 * @return mixed If wp_die is true then this method will kill the execution if
	 * user don't have access to the provided quiz. Otherwise returns bool.
	 */
	public static function has_quiz_access( $quiz_id, $course_id = 0, $wp_die = true ) {
		$message    = __( 'Something went wrong', 'tutor' );
		$has_access = true;

		$course_id = $course_id ? $course_id : tutor_utils()->get_course_id_by( 'quiz', $quiz_id );
		if ( Course_List::is_public( $course_id ) ) {
			return true;
		}

		if ( ! $quiz_id ) {
			$message    = __( 'Invalid quiz ID', 'tutor' );
			$has_access = false;
		} elseif ( ! tutor_utils()->has_enrolled_content_access( 'quiz', $quiz_id ) ) {
			$message    = __( 'You don\'t have access to this course', 'tutor' );
			$has_access = false;
		}

		if ( ! $has_access && $wp_die ) {
			wp_die( esc_html( $message ) );
		}

		return $has_access;
	}

	/**
	 * Get the question feedback map from attempt info.
	 *
	 * Consistent extraction for the question_feedback map stored inside
	 * attempt_info, keyed by attempt answer ID with a question ID fallback.
	 *
	 * @since 4.1.0
	 *
	 * @param array|string $attempt_info Attempt info snapshot array or serialized string.
	 *
	 * @return array
	 */
	public static function get_attempt_feedback_map( $attempt_info ): array {
		$attempt_info = is_array( $attempt_info ) ? $attempt_info : ( is_string( $attempt_info ) ? maybe_unserialize( $attempt_info ) : array() );

		if ( ! is_array( $attempt_info ) ) {
			return array();
		}

		$feedback_map = $attempt_info['question_feedback'] ?? array();

		return is_array( $feedback_map ) ? $feedback_map : array();
	}

	/**
	 * Get the manual overrides map from attempt info.
	 *
	 * Consistent extraction for the manual_overrides map stored inside
	 * attempt_info, keyed by question ID.
	 *
	 * @since 4.1.0
	 *
	 * @param array|string $attempt_info Attempt info snapshot array or serialized string.
	 *
	 * @return array
	 */
	public static function get_manual_overrides_map( $attempt_info ): array {
		$attempt_info = is_array( $attempt_info ) ? $attempt_info : ( is_string( $attempt_info ) ? maybe_unserialize( $attempt_info ) : array() );

		if ( ! is_array( $attempt_info ) ) {
			return array();
		}

		$overrides_map = $attempt_info['manual_overrides'] ?? array();

		return is_array( $overrides_map ) ? $overrides_map : array();
	}
}
