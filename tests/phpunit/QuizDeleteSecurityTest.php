<?php
/**
 * Quiz builder delete security tests.
 *
 * @package TutorTest
 */

namespace TutorTest;

use TUTOR\QuizBuilder;
use WP_UnitTestCase;

/**
 * Ensure QuizBuilder::handle_delete only touches rows of the quiz being saved.
 */
class QuizDeleteSecurityTest extends WP_UnitTestCase {

	/**
	 * Quiz builder.
	 *
	 * @var QuizBuilder
	 */
	protected $builder;

	/**
	 * Set up.
	 */
	public function set_up() {
		parent::set_up();
		\TUTOR\Tutor::create_database();

		// Column added by Upgrader (3.7.0), not by create_database().
		global $wpdb;
		if ( ! $wpdb->get_var( "SHOW COLUMNS FROM {$wpdb->prefix}tutor_quiz_questions LIKE 'content_id'" ) ) {
			$wpdb->query( "ALTER TABLE {$wpdb->prefix}tutor_quiz_questions ADD COLUMN content_id BIGINT UNSIGNED DEFAULT NULL AFTER question_id" );
		}
		$this->builder = new QuizBuilder( false );
	}

	/**
	 * Create a quiz post.
	 *
	 * @return int
	 */
	private function create_quiz() {
		return self::factory()->post->create( array( 'post_type' => tutor()->quiz_post_type ) );
	}

	/**
	 * Insert a question with one answer.
	 *
	 * @param int $quiz_id quiz id.
	 *
	 * @return array question id, answer id.
	 */
	private function create_question( $quiz_id ) {
		global $wpdb;
		$wpdb->insert(
			"{$wpdb->prefix}tutor_quiz_questions",
			array(
				'quiz_id'        => $quiz_id,
				'question_title' => 'Q',
				'question_type'  => 'single_choice',
			)
		);
		$question_id = (int) $wpdb->insert_id;

		$wpdb->insert(
			"{$wpdb->prefix}tutor_quiz_question_answers",
			array(
				'belongs_question_id'   => $question_id,
				'belongs_question_type' => 'single_choice',
				'answer_title'          => 'A',
			)
		);

		return array( $question_id, (int) $wpdb->insert_id );
	}

	/**
	 * Check question exists.
	 *
	 * @param int $question_id question id.
	 *
	 * @return bool
	 */
	private function question_exists( $question_id ) {
		global $wpdb;
		return (bool) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->prefix}tutor_quiz_questions WHERE question_id = %d", $question_id ) );
	}

	/**
	 * Check answer exists.
	 *
	 * @param int $answer_id answer id.
	 *
	 * @return bool
	 */
	private function answer_exists( $answer_id ) {
		global $wpdb;
		return (bool) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->prefix}tutor_quiz_question_answers WHERE answer_id = %d", $answer_id ) );
	}

	/**
	 * Questions and answers of another quiz must survive.
	 */
	public function test_delete_ignores_other_quiz_rows() {
		$quiz_a                       = $this->create_quiz();
		$quiz_b                       = $this->create_quiz();
		list( $question_b, $answer_b ) = $this->create_question( $quiz_b );

		$this->builder->handle_delete( array( $question_b ), array( $answer_b ), array(), $quiz_a );

		$this->assertTrue( $this->question_exists( $question_b ) );
		$this->assertTrue( $this->answer_exists( $answer_b ) );
	}

	/**
	 * Own quiz rows are deleted.
	 */
	public function test_delete_removes_own_quiz_rows() {
		$quiz_a                       = $this->create_quiz();
		list( $question_a, $answer_a ) = $this->create_question( $quiz_a );
		list( $question_x, $answer_x ) = $this->create_question( $quiz_a );

		$this->builder->handle_delete( array( $question_a ), array( $answer_x ), array(), $quiz_a );

		$this->assertFalse( $this->question_exists( $question_a ) );
		$this->assertFalse( $this->answer_exists( $answer_x ) );
		$this->assertTrue( $this->question_exists( $question_x ) );
	}

	/**
	 * Without a quiz id nothing is deleted.
	 */
	public function test_delete_without_quiz_id_is_noop() {
		$quiz_a                       = $this->create_quiz();
		list( $question_a, $answer_a ) = $this->create_question( $quiz_a );

		$this->builder->handle_delete( array( $question_a ), array( $answer_a ) );

		$this->assertTrue( $this->question_exists( $question_a ) );
		$this->assertTrue( $this->answer_exists( $answer_a ) );
	}

	/**
	 * Build a quiz A (in a topic the admin manages) and a foreign quiz B.
	 *
	 * @return array
	 */
	private function build_save_fixture() {
		global $wpdb;
		$admin = self::factory()->user->create( array( 'role' => 'administrator' ) );
		wp_set_current_user( $admin );

		$course = self::factory()->post->create( array( 'post_type' => tutor()->course_post_type, 'post_author' => $admin ) );
		$topic  = self::factory()->post->create( array( 'post_type' => tutor()->topics_post_type, 'post_parent' => $course, 'post_author' => $admin ) );
		$quiz_a = self::factory()->post->create( array( 'post_type' => tutor()->quiz_post_type, 'post_parent' => $topic, 'post_author' => $admin ) );

		list( $keep_question, $keep_answer )   = $this->create_question( $quiz_a );
		list( $drop_question, $drop_answer )   = $this->create_question( $quiz_a );
		list( $other_question, $other_answer ) = $this->create_question( $this->create_quiz() );

		$wpdb->insert(
			"{$wpdb->prefix}tutor_quiz_question_answers",
			array(
				'belongs_question_id'   => $keep_question,
				'belongs_question_type' => 'single_choice',
				'answer_title'          => 'B',
			)
		);

		return compact( 'topic', 'quiz_a', 'keep_question', 'keep_answer', 'drop_question', 'other_question', 'other_answer' )
			+ array( 'keep_extra_answer' => (int) $wpdb->insert_id );
	}

	/**
	 * Run QuizBuilder::save_quiz() for quiz A, keeping one question.
	 *
	 * @param array $f fixture.
	 *
	 * @return object
	 */
	private function run_save_quiz( array $f ) {
		$payload = array(
			'ID'          => $f['quiz_a'],
			'post_title'  => 'Quiz A',
			'quiz_option' => array( 'time_limit' => array( 'time_value' => 0 ) ),
			'questions'   => array(
				array(
					'question_id'          => $f['keep_question'],
					'_data_status'         => QuizBuilder::FLAG_NO_CHANGE,
					'question_title'       => 'Q',
					'question_description' => '',
					'question_type'        => 'single_choice',
					'question_mark'        => 1,
					'question_settings'    => array( 'answer_required' => '1' ),
					'question_answers'     => array(
						array(
							'answer_id'    => $f['keep_answer'],
							'_data_status' => QuizBuilder::FLAG_NO_CHANGE,
							'answer_title' => 'A',
						),
					),
				),
			),
		);

		// save_quiz() runs its own transaction, which would commit the test's; keep it inside the test transaction.
		$no_tx = fn( $query ) => in_array( trim( $query ), array( 'START TRANSACTION', 'COMMIT', 'ROLLBACK' ), true ) ? 'SELECT 1' : $query;
		add_filter( 'query', $no_tx );
		$result = $this->builder->save_quiz( $f['topic'], $payload );
		remove_filter( 'query', $no_tx );

		return $result;
	}

	/**
	 * Regression: a normal builder save still deletes the quiz's own questions and answers.
	 */
	public function test_save_quiz_deletes_own_rows() {
		$f     = $this->build_save_fixture();
		$_POST = array(
			'deleted_question_ids' => array( $f['drop_question'] ),
			'deleted_answer_ids'   => array( $f['keep_extra_answer'] ),
		);

		$result = $this->run_save_quiz( $f );

		$this->assertTrue( $result->success, wp_json_encode( $result->errors ?? null ) );
		$this->assertFalse( $this->question_exists( $f['drop_question'] ) );
		$this->assertFalse( $this->answer_exists( $f['keep_extra_answer'] ) );
		$this->assertTrue( $this->question_exists( $f['keep_question'] ) );
		$this->assertTrue( $this->answer_exists( $f['keep_answer'] ) );
	}

	/**
	 * A save naming another quiz's rows is rejected and deletes nothing.
	 */
	public function test_save_quiz_rejects_foreign_rows() {
		$f     = $this->build_save_fixture();
		$_POST = array(
			'deleted_question_ids' => array( $f['drop_question'], $f['other_question'] ),
			'deleted_answer_ids'   => array( $f['other_answer'] ),
		);

		$result = $this->run_save_quiz( $f );

		$this->assertFalse( $result->success );
		$this->assertTrue( $this->question_exists( $f['drop_question'] ) );
		$this->assertTrue( $this->question_exists( $f['other_question'] ) );
		$this->assertTrue( $this->answer_exists( $f['other_answer'] ) );
	}
}
