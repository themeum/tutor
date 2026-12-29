<?php
/**
 * Tests for typed quiz answers with special characters.
 *
 * @package TutorTest
 */

namespace TutorTest;

use Tutor\Database\Tables\QuizAttemptAnswersTable;
use Tutor\Database\Tables\QuizAttemptsTable;
use Tutor\Database\Tables\QuizQuestionAnswersTable;
use Tutor\Database\Tables\QuizQuestionsTable;
use Tutor\Models\QuizModel;
use TUTOR\Quiz;
use TUTOR\QuizBuilder;

defined( 'ABSPATH' ) || exit;

/**
 * Quiz text answer tests.
 *
 * @since 4.3.0
 */
class QuizTextAnswerTest extends \WP_UnitTestCase {

	/**
	 * Typed and stored answers that must match, or must not.
	 *
	 * @since 4.3.0
	 *
	 * @return array
	 */
	public function text_answer_cases(): array {
		return array(
			'apostrophe'        => array( "it's", "it's", true ),
			'curly apostrophe'  => array( "it's", "it\u{2019}s", true ),
			'curly stored'      => array( "it\u{2019}s", "it's", true ),
			'double quotes'     => array( 'say "hi"', "say \u{201C}hi\u{201D}", true ),
			'backslash'         => array( 'C:\\dir', 'c:\\dir', true ),
			'accented capital'  => array( "\u{C9}cole", "\u{E9}cole", true ),
			'non-breaking'      => array( "New\u{A0}York", 'New York', true ),
			'missing quote'     => array( "it's", 'its', false ),
			'missing backslash' => array( '\\n', 'n', false ),
		);
	}

	/**
	 * Typed answers are graded the same for both text question types.
	 *
	 * @dataProvider text_answer_cases
	 *
	 * @since 4.3.0
	 *
	 * @param string $stored     Correct answer entered in the quiz builder.
	 * @param string $typed      Answer typed by the student.
	 * @param bool   $is_correct Expected grade.
	 *
	 * @return void
	 */
	public function test_typed_answers_are_graded( string $stored, string $typed, bool $is_correct ) {
		global $wpdb;

		foreach ( array( QuizAttemptAnswersTable::class, QuizAttemptsTable::class, QuizQuestionAnswersTable::class, QuizQuestionsTable::class ) as $table ) {
			$wpdb->query( str_replace( 'CREATE TABLE', 'CREATE TABLE IF NOT EXISTS', $table::get_schema( false ) ) ); //phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- static schema.
		}
		remove_all_actions( 'tutor_quiz/attempt_ended' );

		$user_id = self::factory()->user->create();
		$builder = new QuizBuilder( false );
		wp_set_current_user( $user_id );

		foreach ( array( QuizModel::QUESTION_TYPE_IMAGE_ANSWERING, QuizModel::QUESTION_TYPE_FILL_IN_THE_BLANK ) as $type ) {
			$is_image = QuizModel::QUESTION_TYPE_IMAGE_ANSWERING === $type;
			$quiz_id  = self::factory()->post->create( array( 'post_type' => 'tutor_quiz' ) );

			$wpdb->insert(
				$wpdb->prefix . 'tutor_quiz_questions',
				array(
					'quiz_id'       => $quiz_id,
					'question_type' => $type,
					'question_mark' => 1,
				)
			);
			$question_id = $wpdb->insert_id;

			$answer = array(
				'answer_title'         => $is_image ? $stored : 'Text {dash}',
				'answer_two_gap_match' => $is_image ? '' : $stored,
			);
			$wpdb->insert( $wpdb->prefix . 'tutor_quiz_question_answers', $builder->prepare_answer_data( $question_id, $type, wp_slash( $answer ) ) );
			$given = $is_image ? array( 'answer_id' => array( $wpdb->insert_id => $typed ) ) : array( $typed );

			$wpdb->insert(
				$wpdb->prefix . 'tutor_quiz_attempts',
				array(
					'quiz_id'        => $quiz_id,
					'user_id'        => $user_id,
					'attempt_status' => QuizModel::ATTEMPT_STARTED,
					'attempt_info'   => maybe_serialize( array( 'passing_grade' => 50 ) ),
				)
			);
			$attempt_id = $wpdb->insert_id;
			$attempt    = (object) array(
				'quiz_id'        => $quiz_id,
				'user_id'        => $user_id,
				'attempt_status' => QuizModel::ATTEMPT_STARTED,
			);

			$posted = tutor_sanitize_data( wp_slash( array( $attempt_id => array( 'quiz_question' => array( $question_id => $given ) ) ) ) );
			Quiz::manage_attempt_answers( $posted, $attempt, $attempt_id, 0, $user_id );

			$graded = $wpdb->get_var( $wpdb->prepare( "SELECT is_correct FROM {$wpdb->prefix}tutor_quiz_attempt_answers WHERE quiz_attempt_id = %d", $attempt_id ) );
			$this->assertSame( $is_correct ? QuizModel::ATTEMPT_ANSWER_CORRECT : QuizModel::ATTEMPT_ANSWER_INCORRECT, (int) $graded, $type );
		}
	}

	/**
	 * A correct blank with an apostrophe is green and shows no slash.
	 *
	 * @since 4.3.0
	 *
	 * @return void
	 */
	public function test_fill_in_the_blank_with_apostrophe_is_correct() {
		global $wpdb;
		foreach ( array( QuizQuestionsTable::class, QuizQuestionAnswersTable::class ) as $table ) {
			$wpdb->query( str_replace( 'CREATE TABLE', 'CREATE TABLE IF NOT EXISTS', $table::get_schema( false ) ) ); //phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- static schema.
		}

		$wpdb->insert( $wpdb->prefix . 'tutor_quiz_questions', array( 'question_type' => 'fill_in_the_blank' ) );
		$question_id = (int) $wpdb->insert_id;
		$wpdb->insert(
			$wpdb->prefix . 'tutor_quiz_question_answers',
			array(
				'belongs_question_id'   => $question_id,
				'belongs_question_type' => 'fill_in_the_blank',
				'answer_title'          => 'Name {dash}',
				'answer_two_gap_match'  => "O'Brien",
			)
		);

		$question   = (object) array(
			'question_id'   => $question_id,
			'question_type' => 'fill_in_the_blank',
			'given_answer'  => maybe_serialize( array( "O\\'Brien" ) ),
		);
		$is_skipped = false;

		ob_start();
		include tutor()->path . 'templates/shared/components/quiz/attempt-details/questions/fill-in-the-blank.php';
		$html = ob_get_clean();

		$this->assertStringContainsString( 'data-option="correct"', $html );
		$this->assertStringNotContainsString( 'data-option="incorrect"', $html );
		$this->assertStringNotContainsString( '\\', $html );
	}

	/**
	 * Matching text keeps its backslashes, and rows saved slashed by Tutor 2.1 and older show no extra slash.
	 *
	 * @since 4.3.0
	 *
	 * @return void
	 */
	public function test_matching_text_is_shown_as_typed() {
		global $wpdb;
		foreach ( array( QuizQuestionsTable::class, QuizQuestionAnswersTable::class ) as $table ) {
			$wpdb->query( str_replace( 'CREATE TABLE', 'CREATE TABLE IF NOT EXISTS', $table::get_schema( false ) ) ); //phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- static schema.
		}

		$text    = "\\frac{1}{2} O'Brien C:\\dir";
		$builder = new QuizBuilder( false );
		$type    = QuizModel::QUESTION_TYPE_MATCHING;
		$wpdb->insert( $wpdb->prefix . 'tutor_quiz_questions', array( 'question_type' => $type ) );
		$question_id = (int) $wpdb->insert_id;
		$answer      = array(
			'_data_status'         => QuizBuilder::FLAG_NEW,
			'answer_title'         => 'Left',
			'answer_two_gap_match' => $text,
		);

		foreach ( array( 'save', 'save again' ) as $step ) {
			$builder->save_question_answers( $question_id, $type, wp_slash( array( $answer ) ) );
			$answer = (array) QuizModel::get_question_answers( $question_id, $type )[0];
			$this->assertSame( $text, $answer['answer_two_gap_match'], $step );
			$answer['_data_status'] = QuizBuilder::FLAG_UPDATE;
		}
		$this->assert_matching_pages_show( $question_id, $text );

		$wpdb->update( $wpdb->prefix . 'tutor_quiz_question_answers', array( 'answer_two_gap_match' => "O\\'Brien" ), array( 'belongs_question_id' => $question_id ) );
		$this->assertSame( "O'Brien", QuizModel::get_question_answers( $question_id, $type )[0]->answer_two_gap_match, 'old row in the builder' );
		$this->assert_matching_pages_show( $question_id, "O'Brien" );
	}

	/**
	 * Assert the quiz page and the review page show the matching text as typed.
	 *
	 * @since 4.3.0
	 *
	 * @param int    $question_id Question ID.
	 * @param string $text        Text as typed by the instructor.
	 *
	 * @return void
	 */
	private function assert_matching_pages_show( int $question_id, string $text ) {
		$answer   = (array) QuizModel::get_answers_by_quiz_question( $question_id )[0];
		$expected = '>' . esc_html( $text ) . '<';

		$question = array(
			'question_id'      => $question_id,
			'question_answers' => array( $answer ),
		);
		ob_start();
		include tutor()->path . 'templates/learning-area/quiz/questions/matching.php';
		$this->assertStringContainsString( $expected, ob_get_clean(), 'quiz page' );

		$question = (object) array(
			'question_id'       => $question_id,
			'question_type'     => QuizModel::QUESTION_TYPE_MATCHING,
			'question_settings' => '',
			'given_answer'      => maybe_serialize( array( $answer['answer_id'] ) ),
		);
		ob_start();
		include tutor()->path . 'templates/shared/components/quiz/attempt-details/questions/review-answer-dnd.php';
		$this->assertSame( 2, substr_count( ob_get_clean(), $expected ), 'review page' );
	}
}
