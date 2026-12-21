<?php
/**
 * Tutor MCP curriculum tools (topic + lesson + quiz).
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
use Tutor\Mcp\Support\Permissions;
use Tutor\Helpers\QueryHelper;
use TUTOR\Course;
use TUTOR\Lesson;
use TUTOR\Quiz;
use TUTOR\QuizBuilder;
use TUTOR\REST_Lesson;

/**
 * Topic, lesson, and quiz tool registration and execute handlers.
 *
 * @since 4.3.0
 */
class CurriculumAbilities {

	/**
	 * Free (core) quiz question types allowed via MCP.
	 *
	 * Pro types are appended by Tutor Pro through
	 * {@see 'tutor_mcp_allowed_quiz_question_types'}.
	 *
	 * @since 4.3.0
	 *
	 * @var array<int, string>
	 */
	private const QUIZ_QUESTION_TYPES_FREE = array(
		QuizModel::QUESTION_TYPE_TRUE_FALSE,
		QuizModel::QUESTION_TYPE_SINGLE_CHOICE,
		QuizModel::QUESTION_TYPE_MULTIPLE_CHOICE,
		QuizModel::QUESTION_TYPE_OPEN_ENDED,
		QuizModel::QUESTION_TYPE_FILL_IN_THE_BLANK,
	);

	/**
	 * Allowed quiz question types for MCP (Free + Pro filter).
	 *
	 * @since 4.3.0
	 *
	 * @return array<int, string>
	 */
	public static function allowed_quiz_question_types(): array {
		$types = apply_filters( 'tutor_mcp_allowed_quiz_question_types', self::QUIZ_QUESTION_TYPES_FREE );
		if ( ! is_array( $types ) ) {
			return self::QUIZ_QUESTION_TYPES_FREE;
		}

		$types = array_values(
			array_unique(
				array_filter(
					array_map( 'strval', $types )
				)
			)
		);

		return $types ? $types : self::QUIZ_QUESTION_TYPES_FREE;
	}

	/**
	 * Register curriculum abilities.
	 *
	 * @since 4.3.0
	 *
	 * @return void
	 */
	public function register(): void {
		AbilityFactory::tool(
			'tutor-mcp/create-topic',
			'tutor-mcp-curriculum',
			__( 'Create Topic', 'tutor' ),
			__( 'Create a course topic (same as course builder save topic).', 'tutor' ),
			array(
				'type'       => 'object',
				'required'   => array( 'course_id', 'title' ),
				'properties' => array(
					'course_id' => array(
						'type'    => 'integer',
						'minimum' => 1,
					),
					'title'     => array( 'type' => 'string' ),
					'summary'   => array( 'type' => 'string' ),
				),
			),
			Permissions::course_editor(),
			array( $this, 'create_topic' ),
			AbilityFactory::WRITE_HINTS
		);

		AbilityFactory::tool(
			'tutor-mcp/update-topic',
			'tutor-mcp-curriculum',
			__( 'Update Topic', 'tutor' ),
			__( 'Update a course topic title/summary (same as course builder save topic).', 'tutor' ),
			array(
				'type'       => 'object',
				'required'   => array( 'topic_id' ),
				'properties' => array(
					'topic_id' => array(
						'type'    => 'integer',
						'minimum' => 1,
					),
					'title'    => array( 'type' => 'string' ),
					'summary'  => array( 'type' => 'string' ),
				),
			),
			Permissions::content_editor( 'topic', 'topic_id' ),
			array( $this, 'update_topic' ),
			AbilityFactory::WRITE_HINTS
		);

		AbilityFactory::tool(
			'tutor-mcp/get-lesson',
			'tutor-mcp-curriculum',
			__( 'Get Lesson', 'tutor' ),
			__( 'Fetch a published lesson by ID (same as REST topic lessons).', 'tutor' ),
			array(
				'type'       => 'object',
				'required'   => array( 'lesson_id' ),
				'properties' => array(
					'lesson_id' => array(
						'type'    => 'integer',
						'minimum' => 1,
					),
				),
			),
			Permissions::content_editor( 'lesson', 'lesson_id' ),
			array( $this, 'get_lesson' )
		);

		AbilityFactory::tool(
			'tutor-mcp/create-lesson',
			'tutor-mcp-curriculum',
			__( 'Create Lesson', 'tutor' ),
			__( 'Create a lesson under a topic (same path as course builder tutor_save_lesson).', 'tutor' ),
			array(
				'type'       => 'object',
				'required'   => array( 'topic_id', 'title' ),
				'properties' => array(
					'topic_id' => array(
						'type'    => 'integer',
						'minimum' => 1,
					),
					'title'    => array( 'type' => 'string' ),
					'content'  => array( 'type' => 'string' ),
				),
			),
			Permissions::content_editor( 'topic', 'topic_id' ),
			array( $this, 'create_lesson' ),
			AbilityFactory::WRITE_HINTS
		);

		AbilityFactory::tool(
			'tutor-mcp/update-lesson',
			'tutor-mcp-curriculum',
			__( 'Update Lesson', 'tutor' ),
			__( 'Update a lesson title/content (same path as course builder tutor_save_lesson).', 'tutor' ),
			array(
				'type'       => 'object',
				'required'   => array( 'lesson_id' ),
				'properties' => array(
					'lesson_id' => array(
						'type'    => 'integer',
						'minimum' => 1,
					),
					'topic_id'  => array(
						'type'    => 'integer',
						'minimum' => 1,
					),
					'title'     => array( 'type' => 'string' ),
					'content'   => array( 'type' => 'string' ),
				),
			),
			Permissions::content_editor( 'lesson', 'lesson_id' ),
			array( $this, 'update_lesson' ),
			AbilityFactory::WRITE_HINTS
		);

		AbilityFactory::tool(
			'tutor-mcp/get-quiz',
			'tutor-mcp-curriculum',
			__( 'Get Quiz', 'tutor' ),
			__( 'Fetch a published quiz by ID, including saved question answers.', 'tutor' ),
			array(
				'type'       => 'object',
				'required'   => array( 'quiz_id' ),
				'properties' => array(
					'quiz_id' => array(
						'type'    => 'integer',
						'minimum' => 1,
					),
				),
			),
			Permissions::content_editor( 'quiz', 'quiz_id' ),
			array( $this, 'get_quiz' )
		);

		AbilityFactory::tool(
			'tutor-mcp/create-quiz',
			'tutor-mcp-curriculum',
			__( 'Create Quiz', 'tutor' ),
			__( 'Create a quiz under a topic. Optional quiz_option + questions (answers need is_correct).', 'tutor' ),
			array(
				'type'       => 'object',
				'required'   => array( 'topic_id', 'title' ),
				'properties' => array(
					'topic_id'    => array(
						'type'    => 'integer',
						'minimum' => 1,
					),
					'title'       => array( 'type' => 'string' ),
					'content'     => array( 'type' => 'string' ),
					'quiz_option' => array( 'type' => 'object' ),
					'questions'   => array( 'type' => 'array' ),
				),
			),
			Permissions::content_editor( 'topic', 'topic_id' ),
			array( $this, 'create_quiz' ),
			AbilityFactory::WRITE_HINTS
		);

		AbilityFactory::tool(
			'tutor-mcp/update-quiz',
			'tutor-mcp-curriculum',
			__( 'Update Quiz', 'tutor' ),
			__( 'Update a quiz. Optional quiz_option + questions (answers need is_correct).', 'tutor' ),
			array(
				'type'       => 'object',
				'required'   => array( 'quiz_id' ),
				'properties' => array(
					'quiz_id'     => array(
						'type'    => 'integer',
						'minimum' => 1,
					),
					'topic_id'    => array(
						'type'    => 'integer',
						'minimum' => 1,
					),
					'title'       => array( 'type' => 'string' ),
					'content'     => array( 'type' => 'string' ),
					'quiz_option' => array( 'type' => 'object' ),
					'questions'   => array( 'type' => 'array' ),
				),
			),
			Permissions::content_editor( 'quiz', 'quiz_id' ),
			array( $this, 'update_quiz' ),
			AbilityFactory::WRITE_HINTS
		);

		AbilityFactory::tool(
			'tutor-mcp/attach-lesson-video',
			'tutor-mcp-curriculum',
			__( 'Attach Lesson Video', 'tutor' ),
			__( 'Attach a video source to a lesson. No media upload—reference by URL/ID.', 'tutor' ),
			array(
				'type'       => 'object',
				'required'   => array( 'lesson_id', 'source' ),
				'properties' => array(
					'lesson_id'           => array(
						'type'    => 'integer',
						'minimum' => 1,
					),
					'source'              => array(
						'type' => 'string',
						'enum' => array( 'youtube', 'vimeo', 'html5', 'external_url', 'embedded', 'shortcode' ),
					),
					'source_youtube'      => array( 'type' => 'string' ),
					'source_vimeo'        => array( 'type' => 'string' ),
					'source_html5'        => array(
						'type'    => 'integer',
						'minimum' => 1,
					),
					'source_external_url' => array( 'type' => 'string' ),
					'source_embedded'     => array( 'type' => 'string' ),
					'source_shortcode'    => array( 'type' => 'string' ),
				),
			),
			Permissions::content_editor( 'lesson', 'lesson_id' ),
			array( $this, 'attach_lesson_video' ),
			AbilityFactory::WRITE_HINTS
		);

		AbilityFactory::tool(
			'tutor-mcp/delete-topic',
			'tutor-mcp-curriculum',
			__( 'Delete Topic', 'tutor' ),
			__( 'Delete a topic (orphans children). Requires confirm=true.', 'tutor' ),
			array(
				'type'       => 'object',
				'required'   => array( 'topic_id', 'confirm' ),
				'properties' => array(
					'topic_id' => array(
						'type'    => 'integer',
						'minimum' => 1,
					),
					'confirm'  => array(
						'type'    => 'boolean',
						'default' => false,
					),
				),
			),
			Permissions::content_editor( 'topic', 'topic_id' ),
			array( $this, 'delete_topic' ),
			AbilityFactory::DESTRUCTIVE_HINTS,
			array(
				'require_confirm' => true,
				'confirm_message' => __( 'Deleting requires confirm=true.', 'tutor' ),
			)
		);

		AbilityFactory::tool(
			'tutor-mcp/delete-lesson',
			'tutor-mcp-curriculum',
			__( 'Delete Lesson', 'tutor' ),
			__( 'Permanently delete a lesson. Requires confirm=true.', 'tutor' ),
			array(
				'type'       => 'object',
				'required'   => array( 'lesson_id', 'confirm' ),
				'properties' => array(
					'lesson_id' => array(
						'type'    => 'integer',
						'minimum' => 1,
					),
					'confirm'   => array(
						'type'    => 'boolean',
						'default' => false,
					),
				),
			),
			Permissions::content_editor( 'lesson', 'lesson_id' ),
			array( $this, 'delete_lesson' ),
			AbilityFactory::DESTRUCTIVE_HINTS,
			array(
				'require_confirm' => true,
				'confirm_message' => __( 'Deleting requires confirm=true.', 'tutor' ),
			)
		);

		AbilityFactory::tool(
			'tutor-mcp/list-quizzes',
			'tutor-mcp-curriculum',
			__( 'List Quizzes', 'tutor' ),
			__( 'List quizzes for a course.', 'tutor' ),
			array(
				'type'       => 'object',
				'required'   => array( 'course_id' ),
				'properties' => array(
					'course_id' => array(
						'type'    => 'integer',
						'minimum' => 1,
					),
				),
			),
			Permissions::course_editor(),
			array( $this, 'list_quizzes' )
		);

		AbilityFactory::tool(
			'tutor-mcp/add-quiz-question',
			'tutor-mcp-curriculum',
			__( 'Add Quiz Question', 'tutor' ),
			__( 'Add a question to an existing quiz. Free types always; Pro types when Tutor Pro is active. Image Marking, Range, Pin, Graph, and Puzzle are not supported.', 'tutor' ),
			array(
				'type'       => 'object',
				'required'   => array( 'quiz_id', 'question_title', 'question_type' ),
				'properties' => array(
					'quiz_id'          => array(
						'type'    => 'integer',
						'minimum' => 1,
					),
					'question_title'   => array(
						'type'      => 'string',
						'minLength' => 1,
					),
					'question_type'    => array(
						'type' => 'string',
						'enum' => self::allowed_quiz_question_types(),
					),
					'question_mark'    => array(
						'type'    => 'number',
						'minimum' => 0,
						'default' => 1,
					),
					'question_answers' => array( 'type' => 'array' ),
				),
			),
			Permissions::content_editor( 'quiz', 'quiz_id' ),
			array( $this, 'add_quiz_question' ),
			AbilityFactory::WRITE_HINTS
		);

		AbilityFactory::tool(
			'tutor-mcp/update-quiz-question',
			'tutor-mcp-curriculum',
			__( 'Update Quiz Question', 'tutor' ),
			__( 'Update an existing quiz question (title, type, mark, answers). Same allowlist as add-quiz-question. Passing question_answers replaces all answers.', 'tutor' ),
			array(
				'type'       => 'object',
				'required'   => array( 'question_id' ),
				'properties' => array(
					'question_id'      => array(
						'type'    => 'integer',
						'minimum' => 1,
					),
					'question_title'   => array( 'type' => 'string' ),
					'question_type'    => array(
						'type' => 'string',
						'enum' => self::allowed_quiz_question_types(),
					),
					'question_mark'    => array(
						'type'    => 'number',
						'minimum' => 0,
					),
					'question_answers' => array( 'type' => 'array' ),
				),
			),
			Permissions::quiz_question_editor(),
			array( $this, 'update_quiz_question' ),
			AbilityFactory::WRITE_HINTS
		);

		AbilityFactory::tool(
			'tutor-mcp/delete-quiz-question',
			'tutor-mcp-curriculum',
			__( 'Delete Quiz Question', 'tutor' ),
			__( 'Delete one quiz question and its answers (same as course builder). Requires confirm=true.', 'tutor' ),
			array(
				'type'       => 'object',
				'required'   => array( 'question_id', 'confirm' ),
				'properties' => array(
					'question_id' => array(
						'type'    => 'integer',
						'minimum' => 1,
					),
					'confirm'     => array(
						'type'    => 'boolean',
						'default' => false,
					),
				),
			),
			Permissions::quiz_question_editor(),
			array( $this, 'delete_quiz_question' ),
			AbilityFactory::DESTRUCTIVE_HINTS,
			array(
				'require_confirm' => true,
				'confirm_message' => __( 'Deleting requires confirm=true.', 'tutor' ),
			)
		);

		AbilityFactory::tool(
			'tutor-mcp/delete-quiz',
			'tutor-mcp-curriculum',
			__( 'Delete Quiz', 'tutor' ),
			__( 'Delete a quiz and its questions/attempts. Requires confirm=true.', 'tutor' ),
			array(
				'type'       => 'object',
				'required'   => array( 'quiz_id', 'confirm' ),
				'properties' => array(
					'quiz_id' => array(
						'type'    => 'integer',
						'minimum' => 1,
					),
					'confirm' => array(
						'type'    => 'boolean',
						'default' => false,
					),
				),
			),
			Permissions::content_editor( 'quiz', 'quiz_id' ),
			array( $this, 'delete_quiz' ),
			AbilityFactory::DESTRUCTIVE_HINTS,
			array(
				'require_confirm' => true,
				'confirm_message' => __( 'Deleting requires confirm=true.', 'tutor' ),
			)
		);
	}

	/**
	 * Create a course topic (same path as course builder tutor_save_topic).
	 *
	 * @since 4.3.0
	 *
	 * @param array $input Input.
	 * @return array|\WP_Error
	 */
	public function create_topic( array $input ) {
		return $this->save_topic( $input );
	}

	/**
	 * Update a course topic.
	 *
	 * @since 4.3.0
	 *
	 * @param array $input Input.
	 * @return array|\WP_Error
	 */
	public function update_topic( array $input ) {
		return $this->save_topic( $input );
	}

	/**
	 * Create or update topic via Course::save_topic().
	 *
	 * @since 4.3.0
	 *
	 * @param array $input Input.
	 * @return array|\WP_Error
	 */
	private function save_topic( array $input ) {
		$saved_id = Course::save_topic(
			absint( $input['course_id'] ?? 0 ),
			array_key_exists( 'title', $input ) ? (string) $input['title'] : null,
			array_key_exists( 'summary', $input ) ? (string) $input['summary'] : null,
			absint( $input['topic_id'] ?? 0 )
		);
		if ( is_wp_error( $saved_id ) ) {
			return $saved_id;
		}

		return array(
			'id'        => $saved_id,
			'course_id' => (int) wp_get_post_parent_id( $saved_id ),
		);
	}

	/**
	 * Create lesson under a topic.
	 *
	 * @since 4.3.0
	 *
	 * @param array $input Input.
	 * @return array|\WP_Error
	 */
	public function create_lesson( array $input ) {
		return $this->save_lesson( $input );
	}

	/**
	 * Update lesson.
	 *
	 * @since 4.3.0
	 *
	 * @param array $input Input.
	 * @return array|\WP_Error
	 */
	public function update_lesson( array $input ) {
		return $this->save_lesson( $input );
	}

	/**
	 * Create or update lesson via Lesson::save_lesson().
	 *
	 * @since 4.3.0
	 *
	 * @param array $input Input.
	 * @return array|\WP_Error
	 */
	private function save_lesson( array $input ) {
		$saved_id = Lesson::save_lesson(
			absint( $input['topic_id'] ?? 0 ),
			array_key_exists( 'title', $input ) ? (string) $input['title'] : null,
			array_key_exists( 'content', $input ) ? (string) $input['content'] : null,
			absint( $input['lesson_id'] ?? 0 )
		);
		if ( is_wp_error( $saved_id ) ) {
			return $saved_id;
		}

		return array(
			'id'       => $saved_id,
			'topic_id' => (int) wp_get_post_parent_id( $saved_id ),
		);
	}

	/**
	 * Create quiz via QuizBuilder::save_quiz().
	 *
	 * @since 4.3.0
	 *
	 * @param array $input Input.
	 * @return array|\WP_Error
	 */
	public function create_quiz( array $input ) {
		return $this->save_quiz( $input );
	}

	/**
	 * Update quiz via QuizBuilder::save_quiz().
	 *
	 * @since 4.3.0
	 *
	 * @param array $input Input.
	 * @return array|\WP_Error
	 */
	public function update_quiz( array $input ) {
		return $this->save_quiz( $input );
	}

	/**
	 * Shared quiz save using QuizBuilder::save_quiz().
	 *
	 * Normalizes MCP-friendly input into the builder payload shape
	 * (`quiz_option` defaults, `_data_status` on questions/answers).
	 *
	 * @since 4.3.0
	 *
	 * @param array $input Input.
	 * @return array|\WP_Error
	 */
	private function save_quiz( array $input ) {
		$quiz_id  = absint( $input['quiz_id'] ?? 0 );
		$topic_id = absint( $input['topic_id'] ?? 0 );
		if ( $quiz_id && ! $topic_id ) {
			$topic_id = (int) wp_get_post_parent_id( $quiz_id );
		}

		$raw_existing    = $quiz_id ? get_post_meta( $quiz_id, Quiz::META_QUIZ_OPTION, true ) : array();
		$existing_option = is_array( $raw_existing ) ? $raw_existing : array();
		$submitted_opt   = isset( $input['quiz_option'] ) && is_array( $input['quiz_option'] )
			? $input['quiz_option']
			: array();

		$grading_error = $this->validate_quiz_grading_options( $submitted_opt, $existing_option );
		if ( is_wp_error( $grading_error ) ) {
			return $grading_error;
		}

		$quiz_option = count( $submitted_opt )
			? array_replace_recursive( $existing_option, $submitted_opt )
			: $existing_option;

		$questions        = $this->normalize_quiz_questions(
			isset( $input['questions'] ) && is_array( $input['questions'] ) ? $input['questions'] : array()
		);
		$attachment_error = $this->validate_quiz_answer_attachments(
			$questions,
			$this->get_quiz_answer_image_ids( $quiz_id )
		);
		if ( is_wp_error( $attachment_error ) ) {
			return $attachment_error;
		}

		$payload = array(
			'post_title'   => array_key_exists( 'title', $input )
				? (string) $input['title']
				: ( $quiz_id ? (string) get_the_title( $quiz_id ) : '' ),
			'post_content' => array_key_exists( 'content', $input )
				? (string) $input['content']
				: ( $quiz_id ? (string) get_post_field( 'post_content', $quiz_id ) : '' ),
			'quiz_option'  => Quiz::normalize_quiz_settings( $quiz_option ),
			'questions'    => $questions,
		);
		if ( $quiz_id ) {
			$payload['ID'] = $quiz_id;
		}

		$builder = new QuizBuilder( false );
		$result  = $builder->save_quiz( $topic_id, $payload );
		if ( ! $result->success ) {
			$message = __( 'Quiz save failed.', 'tutor' );
			if ( ! empty( $result->errors ) ) {
				$encoded = wp_json_encode( $result->errors );
				if ( is_string( $encoded ) && '' !== $encoded ) {
					$message .= ' ' . $encoded;
				}
			}
			return new \WP_Error( 'tutor_mcp_quiz_failed', $message, $result->errors );
		}

		return array(
			'id'       => (int) $result->data,
			'topic_id' => $topic_id,
		);
	}

	/**
	 * Validate and normalize per-quiz partial/negative marking options.
	 *
	 * Prevents silent dropping when global Tutor LMS settings are disabled and
	 * validates values when enabled.
	 *
	 * @since 4.3.0
	 *
	 * @param array $submitted_opt   Submitted quiz_option array (normalized in place).
	 * @param array $existing_option Existing stored quiz_option array.
	 * @return true|\WP_Error
	 */
	private function validate_quiz_grading_options( array &$submitted_opt, array $existing_option ) {
		if ( array_key_exists( 'enable_partial_marking', $submitted_opt ) ) {
			$val = $this->normalize_quiz_enable_flag( $submitted_opt['enable_partial_marking'], 'enable_partial_marking' );
			if ( is_wp_error( $val ) ) {
				return $val;
			}
			$submitted_opt['enable_partial_marking'] = $val;

			$stored_partial = (string) ( $existing_option['enable_partial_marking'] ?? '0' );
			if ( $val !== $stored_partial && 'on' !== tutor_utils()->get_option( 'enable_quiz_partial_marking' ) ) {
				return new \WP_Error(
					'tutor_mcp_feature_disabled',
					__( 'Partial marking is disabled globally. Enable "Partial Marking" in Tutor LMS Settings > Course > Quiz to configure it per quiz.', 'tutor' )
				);
			}
		}

		$has_negative_keys = array_key_exists( 'enable_negative_marking', $submitted_opt )
			|| array_key_exists( 'negative_mark_type', $submitted_opt )
			|| array_key_exists( 'negative_mark_value', $submitted_opt );

		if ( ! $has_negative_keys ) {
			return true;
		}

		if ( array_key_exists( 'enable_negative_marking', $submitted_opt ) ) {
			$val = $this->normalize_quiz_enable_flag( $submitted_opt['enable_negative_marking'], 'enable_negative_marking' );
			if ( is_wp_error( $val ) ) {
				return $val;
			}
			$submitted_opt['enable_negative_marking'] = $val;
		}

		if ( array_key_exists( 'negative_mark_type', $submitted_opt ) ) {
			$type = (string) $submitted_opt['negative_mark_type'];
			if ( ! in_array( $type, array( 'percent', 'fixed' ), true ) ) {
				return new \WP_Error( 'tutor_mcp_invalid', __( 'Invalid negative_mark_type value. Expected "percent" or "fixed".', 'tutor' ) );
			}
			$submitted_opt['negative_mark_type'] = $type;
		}

		$effective_type = (string) ( $submitted_opt['negative_mark_type'] ?? $existing_option['negative_mark_type'] ?? 'percent' );

		if ( array_key_exists( 'negative_mark_value', $submitted_opt ) ) {
			$raw_val = $submitted_opt['negative_mark_value'];
			if ( ! is_numeric( $raw_val ) || (float) $raw_val < 0 ) {
				return new \WP_Error( 'tutor_mcp_invalid', __( 'negative_mark_value must be a non-negative number.', 'tutor' ) );
			}
			if ( 'percent' === $effective_type && (float) $raw_val > 100 ) {
				return new \WP_Error( 'tutor_mcp_invalid', __( 'negative_mark_value percentage must not exceed 100.', 'tutor' ) );
			}
			$submitted_opt['negative_mark_value'] = (float) $raw_val;
		}

		$stored_neg_enabled = (string) ( $existing_option['enable_negative_marking'] ?? '0' );
		$stored_neg_type    = (string) ( $existing_option['negative_mark_type'] ?? 'percent' );
		$stored_neg_value   = (float) ( $existing_option['negative_mark_value'] ?? 0 );

		$neg_changed = ( array_key_exists( 'enable_negative_marking', $submitted_opt ) && $submitted_opt['enable_negative_marking'] !== $stored_neg_enabled )
			|| ( array_key_exists( 'negative_mark_type', $submitted_opt ) && $submitted_opt['negative_mark_type'] !== $stored_neg_type )
			|| ( array_key_exists( 'negative_mark_value', $submitted_opt ) && (float) $submitted_opt['negative_mark_value'] !== $stored_neg_value );

		if ( $neg_changed && 'on' !== tutor_utils()->get_option( 'enable_quiz_negative_marking' ) ) {
			return new \WP_Error(
				'tutor_mcp_feature_disabled',
				__( 'Negative marking is disabled globally. Enable "Negative Marking" in Tutor LMS Settings > Course > Quiz to configure it per quiz.', 'tutor' )
			);
		}

		return true;
	}

	/**
	 * Normalize a quiz enable flag to the stored "0"/"1" string.
	 *
	 * Accepts booleans and string/int 0|1. Other values are rejected.
	 *
	 * @since 4.3.0
	 *
	 * @param mixed  $value Submitted flag value.
	 * @param string $field Quiz option key used in the invalid-value error.
	 * @return string|\WP_Error Normalized "0" or "1", or error if invalid.
	 */
	private function normalize_quiz_enable_flag( $value, string $field ) {
		if ( is_bool( $value ) ) {
			$normalized = $value ? '1' : '0';
		} else {
			$normalized = (string) $value;
		}

		if ( ! in_array( $normalized, array( '0', '1' ), true ) ) {
			return new \WP_Error(
				'tutor_mcp_invalid',
				sprintf(
					/* translators: %s: quiz option key. */
					__( 'Invalid %s value. Expected "0" or "1".', 'tutor' ),
					$field
				)
			);
		}

		return $normalized;
	}

	/**
	 * Normalize questions/answers for QuizBuilder (_data_status + settings).
	 *
	 * @since 4.3.0
	 *
	 * @param array $questions Raw questions.
	 * @return array
	 */
	private function normalize_quiz_questions( array $questions ): array {
		$normalized = array();

		foreach ( $questions as $question ) {
			if ( ! is_array( $question ) ) {
				continue;
			}

			$question_id = absint( $question['question_id'] ?? 0 );
			$type        = sanitize_text_field( (string) ( $question['question_type'] ?? QuizModel::QUESTION_TYPE_TRUE_FALSE ) );
			if ( ! in_array( $type, self::allowed_quiz_question_types(), true ) ) {
				continue;
			}

			if ( empty( $question[ QuizBuilder::TRACKING_KEY ] ) ) {
				$question[ QuizBuilder::TRACKING_KEY ] = $question_id
					? QuizBuilder::FLAG_UPDATE
					: QuizBuilder::FLAG_NEW;
			}

			$question['question_type']        = $type;
			$question['question_mark']        = isset( $question['question_mark'] ) ? (float) $question['question_mark'] : 1;
			$question['question_description'] = isset( $question['question_description'] ) ? (string) $question['question_description'] : '';

			if ( empty( $question['question_settings'] ) || ! is_array( $question['question_settings'] ) ) {
				$question['question_settings'] = Quiz::get_default_question_settings( $type );
			}
			$question['question_settings']['question_mark'] = $question['question_mark'];

			$answers = isset( $question['question_answers'] ) && is_array( $question['question_answers'] )
				? $question['question_answers']
				: array();
			foreach ( $answers as $index => $answer ) {
				if ( ! is_array( $answer ) ) {
					unset( $answers[ $index ] );
					continue;
				}
				$answer_id = absint( $answer['answer_id'] ?? 0 );
				if ( empty( $answer[ QuizBuilder::TRACKING_KEY ] ) ) {
					$answer[ QuizBuilder::TRACKING_KEY ] = $answer_id
						? QuizBuilder::FLAG_UPDATE
						: QuizBuilder::FLAG_NEW;
				}
				$answers[ $index ] = $answer;
			}
			$question['question_answers'] = array_values( $answers );

			$normalized[] = $question;
		}

		return $normalized;
	}

	/**
	 * Reject quiz answers that reuse attachments the caller cannot access.
	 *
	 * Image IDs already stored on the quiz stay allowed so co-instructors can
	 * resave dashboard-equivalent payloads. Newly added IDs still require
	 * {@see Permissions::can_use_attachment()}.
	 *
	 * @since 4.3.0
	 *
	 * @param array $questions        Questions with question_answers.
	 * @param array $already_attached Image IDs already saved on the quiz.
	 * @return true|\WP_Error
	 */
	private function validate_quiz_answer_attachments( array $questions, array $already_attached = array() ) {
		$already_attached = array_map( 'absint', $already_attached );

		foreach ( $questions as $question ) {
			if ( ! is_array( $question ) ) {
				continue;
			}

			$answers = isset( $question['question_answers'] ) && is_array( $question['question_answers'] )
				? $question['question_answers']
				: array();

			foreach ( $answers as $answer ) {
				if ( ! is_array( $answer ) ) {
					continue;
				}

				$image_id = absint( $answer['image_id'] ?? 0 );
				if ( ! $image_id ) {
					continue;
				}

				if ( 'attachment' !== get_post_type( $image_id ) || ! wp_attachment_is_image( $image_id ) ) {
					return new \WP_Error( 'tutor_mcp_invalid', __( 'Invalid quiz answer image attachment ID.', 'tutor' ) );
				}

				if ( in_array( $image_id, $already_attached, true ) ) {
					continue;
				}

				if ( ! Permissions::can_use_attachment( $image_id ) ) {
					return new \WP_Error( 'tutor_mcp_forbidden', __( 'You do not have permission to use this attachment.', 'tutor' ) );
				}
			}
		}

		return true;
	}

	/**
	 * Image attachment IDs currently stored on a quiz's answers.
	 *
	 * @since 4.3.0
	 *
	 * @param int $quiz_id Quiz ID.
	 * @return int[]
	 */
	private function get_quiz_answer_image_ids( int $quiz_id ): array {
		if ( ! $quiz_id ) {
			return array();
		}

		$questions = QueryHelper::get_all(
			'tutor_quiz_questions',
			array( 'quiz_id' => $quiz_id ),
			'question_id',
			-1,
			'ASC'
		);
		$image_ids = array();

		foreach ( (array) $questions as $question ) {
			$answers = QuizModel::get_question_answers( (int) $question->question_id, $question->question_type );
			foreach ( (array) $answers as $answer ) {
				$image_id = absint( $answer->image_id ?? 0 );
				if ( $image_id ) {
					$image_ids[] = $image_id;
				}
			}
		}

		return array_values( array_unique( $image_ids ) );
	}

	/**
	 * Attach a video source to a lesson.
	 *
	 * @since 4.3.0
	 *
	 * @param array $input Input.
	 * @return array|\WP_Error
	 */
	public function attach_lesson_video( array $input ) {
		$lesson_id = absint( $input['lesson_id'] ?? 0 );
		if ( tutor()->lesson_post_type !== get_post_type( $lesson_id ) ) {
			return new \WP_Error( 'tutor_mcp_not_found', __( 'Lesson not found.', 'tutor' ) );
		}

		$source     = sanitize_text_field( (string) ( $input['source'] ?? '' ) );
		$source_key = 'source_' . $source;
		$video_data = array( 'source' => $source );

		if ( 'html5' === $source ) {
			$attachment_id = absint( $input['source_html5'] ?? 0 );
			if ( ! $attachment_id || 'attachment' !== get_post_type( $attachment_id ) ) {
				return new \WP_Error( 'tutor_mcp_invalid', __( 'Invalid attachment ID for html5 video.', 'tutor' ) );
			}
			$mime_type = (string) get_post_mime_type( $attachment_id );
			if ( 0 !== strpos( $mime_type, 'video/' ) ) {
				return new \WP_Error( 'tutor_mcp_invalid', __( 'Attachment must be a video file.', 'tutor' ) );
			}
			if ( ! Permissions::can_use_attachment( $attachment_id ) ) {
				return new \WP_Error( 'tutor_mcp_forbidden', __( 'You do not have permission to use this attachment.', 'tutor' ) );
			}
			$video_data['source_html5'] = $attachment_id;
		} elseif ( 'external_url' === $source ) {
			$url    = esc_url_raw( (string) ( $input['source_external_url'] ?? '' ), array( 'http', 'https' ) );
			$scheme = wp_parse_url( $url, PHP_URL_SCHEME );
			if ( '' === $url || ! in_array( $scheme, array( 'http', 'https' ), true ) ) {
				return new \WP_Error( 'tutor_mcp_invalid', __( 'Invalid external video URL. Only http and https URLs are allowed.', 'tutor' ) );
			}
			$video_data['source_external_url'] = $url;
		} elseif ( isset( $input[ $source_key ] ) ) {
			$video_data[ $source_key ] = (string) $input[ $source_key ];
		}

		$video = Lesson::save_video_meta( $lesson_id, $video_data );

		return array(
			'lesson_id' => $lesson_id,
			'video'     => $video,
		);
	}

	/**
	 * Delete a topic (mirrors Course::tutor_delete_topic logic).
	 *
	 * @since 4.3.0
	 *
	 * @param array $input Input.
	 * @return array|\WP_Error
	 */
	public function delete_topic( array $input ) {
		$topic_id = absint( $input['topic_id'] ?? 0 );
		$result   = Course::delete_topic( $topic_id );
		if ( is_wp_error( $result ) ) {
			return $result;
		}

		return array(
			'topic_id' => $topic_id,
			'deleted'  => true,
		);
	}

	/**
	 * Delete a lesson.
	 *
	 * @since 4.3.0
	 *
	 * @param array $input Input.
	 * @return array|\WP_Error
	 */
	public function delete_lesson( array $input ) {
		$lesson_id = absint( $input['lesson_id'] ?? 0 );
		if ( ! $lesson_id || tutor()->lesson_post_type !== get_post_type( $lesson_id ) ) {
			return new \WP_Error( 'tutor_mcp_not_found', __( 'Lesson not found.', 'tutor' ) );
		}

		$result = Lesson::delete_lesson( $lesson_id );
		if ( is_wp_error( $result ) ) {
			return $result;
		}

		return array(
			'lesson_id' => $lesson_id,
			'deleted'   => true,
		);
	}

	/**
	 * List quizzes for a course.
	 *
	 * @since 4.3.0
	 *
	 * @param array $input Input.
	 * @return array|\WP_Error
	 */
	public function list_quizzes( array $input ) {
		$course_id = absint( $input['course_id'] ?? 0 );
		if ( tutor()->course_post_type !== get_post_type( $course_id ) ) {
			return new \WP_Error( 'tutor_mcp_not_found', __( 'Course not found.', 'tutor' ) );
		}

		$contents = tutor_utils()->get_course_contents_by_id( $course_id );
		$quizzes  = array();

		foreach ( $contents as $item ) {
			if ( tutor()->quiz_post_type !== $item->post_type ) {
				continue;
			}
			$quizzes[] = array(
				'id'       => (int) $item->ID,
				'title'    => $item->post_title,
				'topic_id' => (int) $item->post_parent,
			);
		}

		return array(
			'course_id' => $course_id,
			'quizzes'   => $quizzes,
		);
	}

	/**
	 * Add a question to an existing quiz.
	 *
	 * @since 4.3.0
	 *
	 * @param array $input Input.
	 * @return array|\WP_Error
	 */
	public function add_quiz_question( array $input ) {
		$quiz_id = absint( $input['quiz_id'] ?? 0 );
		if ( ! $quiz_id || tutor()->quiz_post_type !== get_post_type( $quiz_id ) ) {
			return new \WP_Error( 'tutor_mcp_not_found', __( 'Quiz not found.', 'tutor' ) );
		}

		$question_title = trim( sanitize_text_field( (string) ( $input['question_title'] ?? '' ) ) );
		if ( '' === $question_title ) {
			return new \WP_Error( 'tutor_mcp_invalid', __( 'Question title is required.', 'tutor' ) );
		}

		if ( array_key_exists( 'question_mark', $input ) && (float) $input['question_mark'] < 0 ) {
			return new \WP_Error( 'tutor_mcp_invalid', __( 'Question mark must be 0 or greater.', 'tutor' ) );
		}

		$normalized = $this->normalize_quiz_questions(
			array(
				array_merge(
					$input,
					array(
						'question_id'             => 0,
						'question_title'          => $question_title,
						QuizBuilder::TRACKING_KEY => QuizBuilder::FLAG_NEW,
					)
				),
			)
		);
		if ( empty( $normalized ) ) {
			return new \WP_Error( 'tutor_mcp_invalid', __( 'Invalid or unsupported question type for MCP.', 'tutor' ) );
		}

		$attachment_error = $this->validate_quiz_answer_attachments(
			$normalized,
			$this->get_quiz_answer_image_ids( $quiz_id )
		);
		if ( is_wp_error( $attachment_error ) ) {
			return $attachment_error;
		}

		$types_requiring_answers = array(
			QuizModel::QUESTION_TYPE_TRUE_FALSE,
			QuizModel::QUESTION_TYPE_SINGLE_CHOICE,
			QuizModel::QUESTION_TYPE_MULTIPLE_CHOICE,
		);
		if (
			in_array( $normalized[0]['question_type'], $types_requiring_answers, true )
			&& empty( $normalized[0]['question_answers'] )
		) {
			return new \WP_Error(
				'tutor_mcp_invalid',
				__( 'Question answers are required for true/false and choice question types.', 'tutor' )
			);
		}

		$builder = new QuizBuilder( false );
		try {
			$builder->save_questions( $quiz_id, $normalized );
		} catch ( \Throwable $th ) {
			return new \WP_Error( 'tutor_mcp_quiz_failed', $th->getMessage() );
		}

		return array(
			'quiz_id' => $quiz_id,
			'added'   => true,
		);
	}

	/**
	 * Update an existing quiz question via QuizBuilder::save_questions().
	 *
	 * When question_answers is provided, existing answers are replaced
	 * (same idea as Pro REST QuizQuestionController::update).
	 *
	 * @since 4.3.0
	 *
	 * @param array $input Input.
	 * @return array|\WP_Error
	 */
	public function update_quiz_question( array $input ) {
		$question_id = absint( $input['question_id'] ?? 0 );
		$existing    = QuizModel::get_question( $question_id );
		if ( ! $existing || empty( $existing->quiz_id ) ) {
			return new \WP_Error( 'tutor_mcp_not_found', __( 'Question not found.', 'tutor' ) );
		}

		$quiz_id = (int) $existing->quiz_id;

		$type = array_key_exists( 'question_type', $input )
			? sanitize_text_field( (string) $input['question_type'] )
			: sanitize_text_field( (string) ( $existing->question_type ?? QuizModel::QUESTION_TYPE_TRUE_FALSE ) );
		if ( ! in_array( $type, self::allowed_quiz_question_types(), true ) ) {
			return new \WP_Error( 'tutor_mcp_invalid', __( 'Invalid or unsupported question type for MCP.', 'tutor' ) );
		}

		if ( array_key_exists( 'question_mark', $input ) && (float) $input['question_mark'] < 0 ) {
			return new \WP_Error( 'tutor_mcp_invalid', __( 'Question mark must be 0 or greater.', 'tutor' ) );
		}

		$question_mark = array_key_exists( 'question_mark', $input )
			? (float) $input['question_mark']
			: (float) ( $existing->question_mark ?? 1 );

		$existing_settings = maybe_unserialize( $existing->question_settings ?? '' );
		if ( ! is_array( $existing_settings ) ) {
			$existing_settings = Quiz::get_default_question_settings( $type );
		}
		$existing_settings['question_mark'] = $question_mark;

		$question = array(
			'question_id'             => $question_id,
			'question_title'          => array_key_exists( 'question_title', $input )
				? (string) $input['question_title']
				: (string) ( $existing->question_title ?? '' ),
			'question_description'    => (string) ( $existing->question_description ?? '' ),
			'question_type'           => $type,
			'question_mark'           => $question_mark,
			'question_settings'       => $existing_settings,
			QuizBuilder::TRACKING_KEY => QuizBuilder::FLAG_UPDATE,
			'question_answers'        => array(),
		);

		$builder            = new QuizBuilder( false );
		$replace_answers    = array_key_exists( 'question_answers', $input ) && is_array( $input['question_answers'] );
		$deleted_answer_ids = array();

		if ( $replace_answers ) {
			$deleted_answer_ids = $this->get_question_answer_ids( $question_id, (string) ( $existing->question_type ?? '' ) );

			$answers = $input['question_answers'];
			foreach ( $answers as $index => $answer ) {
				if ( ! is_array( $answer ) ) {
					unset( $answers[ $index ] );
					continue;
				}
				$answer[ QuizBuilder::TRACKING_KEY ] = QuizBuilder::FLAG_NEW;
				unset( $answer['answer_id'] );
				$answers[ $index ] = $answer;
			}
			$question['question_answers'] = array_values( $answers );

			$attachment_error = $this->validate_quiz_answer_attachments(
				array( $question ),
				$this->get_quiz_answer_image_ids( $quiz_id )
			);
			if ( is_wp_error( $attachment_error ) ) {
				return $attachment_error;
			}
		}

		try {
			if ( $deleted_answer_ids ) {
				$builder->handle_delete( array(), $deleted_answer_ids );
			}
			$builder->save_questions( $quiz_id, array( $question ) );
		} catch ( \Throwable $th ) {
			return new \WP_Error( 'tutor_mcp_quiz_failed', $th->getMessage() );
		}

		return array(
			'question_id' => $question_id,
			'quiz_id'     => $quiz_id,
			'updated'     => true,
		);
	}

	/**
	 * Delete one quiz question via QuizBuilder::handle_delete().
	 *
	 * @since 4.3.0
	 *
	 * @param array $input Input.
	 * @return array|\WP_Error
	 */
	public function delete_quiz_question( array $input ) {
		$question_id = absint( $input['question_id'] ?? 0 );
		$existing    = QuizModel::get_question( $question_id );
		if ( ! $existing || empty( $existing->quiz_id ) ) {
			return new \WP_Error( 'tutor_mcp_not_found', __( 'Question not found.', 'tutor' ) );
		}

		$quiz_id    = (int) $existing->quiz_id;
		$answer_ids = $this->get_question_answer_ids( $question_id, (string) ( $existing->question_type ?? '' ) );

		$builder = new QuizBuilder( false );
		$builder->handle_delete( array( $question_id ), $answer_ids );

		$still_exists = QuizModel::get_question( $question_id );
		if ( $still_exists ) {
			/*
			 * Content-bank linked rows keep content_id set; builder only deletes
			 * content_id IS NULL. Fall back to Pro REST-style hard delete.
			 */
			QueryHelper::delete( 'tutor_quiz_question_answers', array( 'belongs_question_id' => $question_id ) );
			QueryHelper::delete( 'tutor_quiz_questions', array( 'question_id' => $question_id ) );
			do_action( 'tutor_deleted_quiz_question_ids', array( $question_id ) );
		}

		return array(
			'question_id' => $question_id,
			'quiz_id'     => $quiz_id,
			'deleted'     => true,
		);
	}

	/**
	 * Fetch non-empty answer IDs belonging to a quiz question.
	 *
	 * @since 4.3.0
	 *
	 * @param int    $question_id   Question ID.
	 * @param string $question_type Question type.
	 * @return int[]
	 */
	private function get_question_answer_ids( int $question_id, string $question_type ): array {
		$answers = QuizModel::get_question_answers( $question_id, $question_type );
		$ids     = array();
		foreach ( $answers as $answer_row ) {
			$ids[] = (int) ( $answer_row->answer_id ?? 0 );
		}

		return array_values( array_filter( $ids ) );
	}

	/**
	 * Delete a quiz and its data (mirrors Quiz::ajax_quiz_delete).
	 *
	 * @since 4.3.0
	 *
	 * @param array $input Input.
	 * @return array|\WP_Error
	 */
	public function delete_quiz( array $input ) {
		$quiz_id = absint( $input['quiz_id'] ?? 0 );
		$result  = Quiz::delete_quiz( $quiz_id );
		if ( is_wp_error( $result ) ) {
			return $result;
		}

		return array(
			'quiz_id' => $quiz_id,
			'deleted' => true,
		);
	}

	/**
	 * Get lesson.
	 *
	 * @since 4.3.0
	 *
	 * @param array $input Input.
	 * @return array|\WP_Error
	 */
	public function get_lesson( array $input ) {
		$lesson_id = absint( $input['lesson_id'] ?? 0 );
		$post      = get_post( $lesson_id );
		if ( ! $post instanceof \WP_Post || tutor()->lesson_post_type !== $post->post_type || 'publish' !== $post->post_status ) {
			return new \WP_Error( 'tutor_mcp_not_found', __( 'Lesson not found.', 'tutor' ) );
		}

		$topic_id              = (int) $post->post_parent;
		$lesson                = (array) REST_Lesson::to_full_lesson_dto( $post, $topic_id );
		$lesson['post_parent'] = $topic_id;

		return $lesson;
	}

	/**
	 * Get quiz for a course editor, including saved question answers.
	 *
	 * MCP get-quiz is an editor tool: permission is already limited to users
	 * who can edit the parent course. Those callers need the stored answer
	 * rows to inspect fill-in-the-blank, matching, and ordering questions.
	 *
	 * REST GET /quizzes/{id} is a learner endpoint. It redacts answer keys
	 * unless RestAuth::can_reveal_quiz_answers() allows them, which for
	 * instructors and admins depends on Course Content Access
	 * (course_content_access_for_ia). Reusing that REST handler here hid
	 * saved answers from MCP editors whenever that setting was off, and
	 * emptied question_answers for non-choice types. This method loads the
	 * quiz payload directly so REST redaction stays unchanged.
	 *
	 * @since 4.3.0
	 *
	 * @param array $input Input.
	 * @return array|\WP_Error
	 */
	public function get_quiz( array $input ) {
		$quiz_id = absint( $input['quiz_id'] ?? 0 );
		$post    = get_post( $quiz_id );

		if ( ! $post instanceof \WP_Post || tutor()->quiz_post_type !== $post->post_type || 'publish' !== $post->post_status ) {
			return new \WP_Error( 'tutor_mcp_not_found', __( 'Quiz not found.', 'tutor' ) );
		}

		$questions = QueryHelper::get_all(
			'tutor_quiz_questions',
			array( 'quiz_id' => $quiz_id ),
			'question_id',
			-1,
			'ASC'
		);

		$quiz_questions = array();
		foreach ( (array) $questions as $question ) {
			$answers          = QuizModel::get_question_answers( (int) $question->question_id, $question->question_type );
			$quiz_questions[] = array(
				'question_id'          => (int) $question->question_id,
				'question_title'       => (string) $question->question_title,
				'question_description' => (string) $question->question_description,
				'question_type'        => (string) $question->question_type,
				'question_mark'        => $question->question_mark,
				'question_settings'    => $question->question_settings,
				'question_answers'     => json_decode( wp_json_encode( $answers ), true ),
			);
		}

		return array(
			'ID'             => (int) $post->ID,
			'post_title'     => $post->post_title,
			'post_content'   => $post->post_content,
			'post_name'      => $post->post_name,
			'quiz_settings'  => get_post_meta( $post->ID, 'tutor_quiz_option', false ),
			'quiz_questions' => $quiz_questions,
		);
	}
}
