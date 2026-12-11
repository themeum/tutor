<?php
/**
 * Tutor MCP quiz attempt tools.
 *
 * @package Tutor\Mcp
 * @author  Themeum <support@themeum.com>
 * @link    https://themeum.com
 * @since   4.3.0
 */

namespace Tutor\Mcp\Abilities;

defined( 'ABSPATH' ) || exit;

use Tutor\Models\QuizModel;
use Tutor\Mcp\Support\AbilityFactory;
use Tutor\Mcp\Support\Pagination;
use Tutor\Mcp\Support\Permissions;
use TUTOR\Quiz;

/**
 * Quiz attempt tool registration and execute handlers.
 *
 * @since 4.3.0
 */
class QuizAttemptAbilities {

	/**
	 * Register quiz attempt abilities.
	 *
	 * @since 4.3.0
	 *
	 * @return void
	 */
	public function register(): void {
		AbilityFactory::tool(
			'tutor-mcp/list-quiz-attempts',
			'tutor-mcp-quiz-attempts',
			__( 'List Quiz Attempts', 'tutor' ),
			__( 'Paginated list of quiz attempts. Filter by course_id or quiz_id.', 'tutor' ),
			array(
				'type'       => 'object',
				'properties' => array(
					'course_id' => array(
						'type'    => 'integer',
						'minimum' => 1,
					),
					'quiz_id'   => array(
						'type'    => 'integer',
						'minimum' => 1,
					),
					'page'      => array(
						'type'    => 'integer',
						'minimum' => 1,
						'default' => 1,
					),
					'per_page'  => array(
						'type'    => 'integer',
						'minimum' => 1,
						'maximum' => 50,
						'default' => 20,
					),
				),
			),
			static function ( array $input ): bool {
				if ( ! Permissions::can_manage_courses() ) {
					return false;
				}
				$course_id = absint( $input['course_id'] ?? 0 );
				if ( $course_id ) {
					return Permissions::can_edit_course( $course_id );
				}
				$quiz_id = absint( $input['quiz_id'] ?? 0 );
				if ( $quiz_id ) {
					$quiz_course = (int) tutor_utils()->get_course_id_by( 'quiz', $quiz_id );
					return $quiz_course && Permissions::can_edit_course( $quiz_course );
				}
				return true;
			},
			array( $this, 'list_quiz_attempts' )
		);

		AbilityFactory::tool(
			'tutor-mcp/get-quiz-attempt',
			'tutor-mcp-quiz-attempts',
			__( 'Get Quiz Attempt', 'tutor' ),
			__( 'Get detailed quiz attempt with answers.', 'tutor' ),
			array(
				'type'       => 'object',
				'required'   => array( 'attempt_id' ),
				'properties' => array(
					'attempt_id' => array(
						'type'    => 'integer',
						'minimum' => 1,
					),
				),
			),
			static function ( array $input ): bool {
				$attempt_id = absint( $input['attempt_id'] ?? 0 );
				return $attempt_id && tutor_utils()->can_user_manage( 'attempt', $attempt_id );
			},
			array( $this, 'get_quiz_attempt' )
		);

		AbilityFactory::tool(
			'tutor-mcp/review-quiz-attempt',
			'tutor-mcp-quiz-attempts',
			__( 'Review Quiz Attempt', 'tutor' ),
			__( 'Mark quiz attempt answers as correct or incorrect (works for any question type) with optional numeric manual_marks, per-question question_feedback, and overall feedback.', 'tutor' ),
			array(
				'type'       => 'object',
				'required'   => array( 'attempt_id', 'review_statuses' ),
				'properties' => array(
					'attempt_id'        => array(
						'type'    => 'integer',
						'minimum' => 1,
					),
					'review_statuses'   => array(
						'type'        => 'object',
						'description' => 'Object keyed by question_id with values "correct" or "incorrect". Works for all question types, including auto-graded ones.',
					),
					'manual_marks'      => array(
						'type'        => 'object',
						'description' => 'Object keyed by question_id with numeric mark values. Supported only for manual-review question types (e.g. open_ended, short_answer).',
					),
					'question_feedback' => array(
						'type'        => 'object',
						'description' => 'Object keyed by question_id (or attempt_answer_id) with per-question instructor feedback strings. Pass an empty string to remove feedback for a question.',
					),
					'feedback'          => array(
						'type'        => 'string',
						'description' => 'Optional overall attempt-level instructor feedback.',
					),
				),
			),
			static function ( array $input ): bool {
				$attempt_id = absint( $input['attempt_id'] ?? 0 );
				return $attempt_id && tutor_utils()->can_user_manage( 'attempt', $attempt_id );
			},
			array( $this, 'review_quiz_attempt' ),
			AbilityFactory::WRITE_HINTS
		);

		AbilityFactory::tool(
			'tutor-mcp/delete-quiz-attempt',
			'tutor-mcp-quiz-attempts',
			__( 'Delete Quiz Attempt', 'tutor' ),
			__( 'Delete a quiz attempt. Requires confirm=true.', 'tutor' ),
			array(
				'type'       => 'object',
				'required'   => array( 'attempt_id', 'confirm' ),
				'properties' => array(
					'attempt_id' => array(
						'type'    => 'integer',
						'minimum' => 1,
					),
					'confirm'    => array(
						'type'    => 'boolean',
						'default' => false,
					),
				),
			),
			static function ( array $input ): bool {
				$attempt_id = absint( $input['attempt_id'] ?? 0 );
				return $attempt_id && tutor_utils()->can_user_manage( 'attempt', $attempt_id );
			},
			array( $this, 'delete_quiz_attempt' ),
			AbilityFactory::DESTRUCTIVE_HINTS
		);
	}

	/**
	 * List quiz attempts.
	 *
	 * Uses QuizModel::get_quiz_attempts with instructor_id_check — same as
	 * dashboard quiz-attempts.php (instructors only see their courses).
	 * quiz_id filters load the full matching set (no page slice) so totals
	 * stay accurate without a custom query.
	 *
	 * @since 4.3.0
	 *
	 * @param array $input Input.
	 * @return array
	 */
	public function list_quiz_attempts( array $input ): array {
		$bounds        = Pagination::bounds( $input );
		$quiz_id       = absint( $input['quiz_id'] ?? 0 );
		$course_filter = '';

		if ( $quiz_id ) {
			$course_id = (int) tutor_utils()->get_course_id_by( 'quiz', $quiz_id );
			if ( $course_id ) {
				$course_filter = (string) $course_id;
			}
		} elseif ( ! empty( $input['course_id'] ) ) {
			$course_filter = (string) absint( $input['course_id'] );
		}

		// quiz_id: fetch all for the course (0,0 = no LIMIT), then filter.
		// Otherwise use normal page bounds.
		$offset   = $quiz_id ? 0 : $bounds['offset'];
		$per_page = $quiz_id ? 0 : $bounds['per_page'];

		$attempts = QuizModel::get_quiz_attempts(
			$offset,
			$per_page,
			'',
			$course_filter,
			'',
			'',
			'DESC',
			null,
			false,
			true
		);

		$rows = array();
		if ( is_array( $attempts ) ) {
			foreach ( $attempts as $attempt ) {
				if ( $quiz_id && $quiz_id !== (int) $attempt->quiz_id ) {
					continue;
				}
				$rows[] = array(
					'attempt_id'         => (int) $attempt->attempt_id,
					'quiz_id'            => (int) $attempt->quiz_id,
					'course_id'          => (int) $attempt->course_id,
					'user_id'            => (int) $attempt->user_id,
					'total_marks'        => (float) $attempt->total_marks,
					'earned_marks'       => (float) $attempt->earned_marks,
					'attempt_status'     => $attempt->attempt_status,
					'attempt_started_at' => $attempt->attempt_started_at,
					'attempt_ended_at'   => $attempt->attempt_ended_at ?? null,
				);
			}
		}

		if ( $quiz_id ) {
			$total    = count( $rows );
			$page     = 1;
			$per_page = $total > 0 ? $total : $bounds['per_page'];
		} else {
			$total    = (int) QuizModel::get_quiz_attempts(
				$bounds['offset'],
				$bounds['per_page'],
				'',
				$course_filter,
				'',
				'',
				'DESC',
				null,
				true,
				true
			);
			$page     = $bounds['page'];
			$per_page = $bounds['per_page'];
		}

		return array(
			'attempts' => $rows,
			'total'    => $total,
			'page'     => $page,
			'per_page' => $per_page,
		);
	}

	/**
	 * Get quiz attempt details.
	 *
	 * @since 4.3.0
	 *
	 * @param array $input Input.
	 * @return array|\WP_Error
	 */
	public function get_quiz_attempt( array $input ) {
		$attempt_id = absint( $input['attempt_id'] ?? 0 );
		$attempt    = tutor_utils()->get_attempt( $attempt_id );
		if ( ! is_object( $attempt ) ) {
			return new \WP_Error( 'tutor_mcp_not_found', __( 'Attempt not found.', 'tutor' ) );
		}

		$details = QuizModel::quiz_attempt_details( $attempt_id );

		return array(
			'attempt_id'         => (int) $attempt->attempt_id,
			'quiz_id'            => (int) $attempt->quiz_id,
			'course_id'          => (int) $attempt->course_id,
			'user_id'            => (int) $attempt->user_id,
			'total_marks'        => (float) $attempt->total_marks,
			'earned_marks'       => (float) $attempt->earned_marks,
			'attempt_status'     => $attempt->attempt_status,
			'attempt_started_at' => $attempt->attempt_started_at,
			'attempt_ended_at'   => $attempt->attempt_ended_at ?? null,
			'details'            => is_array( $details ) ? $details : array(),
		);
	}

	/**
	 * Review quiz attempt answers.
	 *
	 * Mirrors dashboard grading for manual-review question types: sets
	 * achieved_mark, clamps manual marks, fires review/graded hooks, and
	 * updates attempt totals.
	 *
	 * @since 4.3.0
	 *
	 * @param array $input Input.
	 * @return array|\WP_Error
	 */
	public function review_quiz_attempt( array $input ) {
		$deny = Permissions::allow_write();
		if ( is_wp_error( $deny ) ) {
			return $deny;
		}

		$attempt_id            = absint( $input['attempt_id'] ?? 0 );
		$review_statuses       = isset( $input['review_statuses'] ) && is_array( $input['review_statuses'] ) ? $input['review_statuses'] : array();
		$manual_marks          = isset( $input['manual_marks'] ) && is_array( $input['manual_marks'] ) ? $input['manual_marks'] : array();
		$raw_question_feedback = isset( $input['question_feedback'] ) && is_array( $input['question_feedback'] ) ? $input['question_feedback'] : array();
		$question_feedback     = array();

		foreach ( $raw_question_feedback as $key => $text ) {
			$question_feedback[ absint( $key ) ] = is_string( $text ) ? wp_kses_post( $text ) : '';
		}

		if ( ! empty( $manual_marks ) ) {
			$manual_review_types = QuizModel::get_manual_review_types();

			foreach ( $manual_marks as $question_id => $mark ) {
				if ( '' === $mark || null === $mark ) {
					continue;
				}

				$question      = QuizModel::get_quiz_question_by_id( absint( $question_id ) );
				$question_type = is_object( $question ) ? (string) ( $question->question_type ?? '' ) : '';

				if ( '' !== $question_type && ! in_array( $question_type, $manual_review_types, true ) ) {
					return new \WP_Error(
						'tutor_mcp_invalid_question_type',
						sprintf(
							/* translators: 1: question ID, 2: question type */
							__( 'manual_marks is not supported for question %1$d (type "%2$s"). Use review_statuses ("correct" or "incorrect") to override auto-graded questions.', 'tutor' ),
							absint( $question_id ),
							$question_type
						)
					);
				}
			}
		}

		$reviewed = ( new Quiz( false ) )->review_attempt(
			$attempt_id,
			$review_statuses,
			$manual_marks,
			$question_feedback,
			array_key_exists( 'feedback', $input ) ? (string) $input['feedback'] : null
		);

		if ( is_wp_error( $reviewed ) ) {
			return $reviewed;
		}

		return array(
			'attempt_id' => $attempt_id,
			'reviewed'   => $reviewed,
		);
	}

	/**
	 * Delete a quiz attempt.
	 *
	 * @since 4.3.0
	 *
	 * @param array $input Input.
	 * @return array|\WP_Error
	 */
	public function delete_quiz_attempt( array $input ) {
		$deny = Permissions::allow_write();
		if ( is_wp_error( $deny ) ) {
			return $deny;
		}

		if ( empty( $input['confirm'] ) ) {
			return new \WP_Error( 'tutor_mcp_confirm_required', __( 'Deleting requires confirm=true.', 'tutor' ) );
		}

		$attempt_id = absint( $input['attempt_id'] ?? 0 );
		$attempt    = tutor_utils()->get_attempt( $attempt_id );
		if ( ! is_object( $attempt ) ) {
			return new \WP_Error( 'tutor_mcp_not_found', __( 'Attempt not found.', 'tutor' ) );
		}

		QuizModel::delete_quiz_attempt( $attempt_id );

		return array(
			'attempt_id' => $attempt_id,
			'deleted'    => true,
		);
	}
}
