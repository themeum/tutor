<?php
/**
 * Tests for quiz attempt summary statics, retry modal and skipped answer review.
 *
 * @package TutorTest
 */

namespace TutorTest;

use Tutor\Database\Tables\QuizQuestionAnswersTable;
use Tutor\Database\Tables\QuizQuestionsTable;
use TUTOR\Quiz;
use TUTOR\Quiz_Attempts_List;

/**
 * Quiz attempt review tests.
 */
class QuizAttemptReviewTest extends \WP_UnitTestCase {

	/**
	 * Core zero counts are hidden, while zero-count and count-less add-on items are kept.
	 */
	public function test_summary_statics_drop_zero_counts_before_filter() {
		$addon_items = array(
			'addon_zero'     => array(
				'label' => 'zero',
				'count' => 0,
			),
			'addon_no_count' => array( 'label' => 'custom' ),
		);

		$callback = static function ( $items ) use ( $addon_items ) {
			return $items + $addon_items;
		};

		add_filter( 'tutor_quiz_attempt_summary_statics', $callback, 99 );
		$statics = Quiz_Attempts_List::get_quiz_attempt_summary_statics( (object) array( 'total_questions' => 3 ), array() );
		remove_filter( 'tutor_quiz_attempt_summary_statics', $callback, 99 );

		$this->assertSame( array( 'skipped', 'total', 'addon_zero', 'addon_no_count' ), array_keys( $statics ) );
		$this->assertSame( 3, $statics['skipped']['count'] );
	}

	/**
	 * Retry modal tells students that earlier attempts are kept.
	 */
	public function test_retry_modal_message() {
		ob_start();
		Quiz::render_retry_modal( 'retry-modal-test' );
		$html = ob_get_clean();

		$this->assertStringContainsString( 'retry-modal-test', $html );
		$this->assertStringContainsString( 'Your earlier attempts stay on your record.', $html );
	}

	/**
	 * Skipped image answering rows are neutral, wrong ones stay incorrect.
	 */
	public function test_skipped_image_answering_rows_are_neutral() {
		global $wpdb;

		// The WP test case turns these into temporary tables.
		$wpdb->query( QuizQuestionsTable::get_schema( false ) ); //phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- static schema.
		$wpdb->query( QuizQuestionAnswersTable::get_schema( false ) ); //phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- static schema.

		$wpdb->insert( $wpdb->prefix . 'tutor_quiz_questions', array( 'question_type' => 'image_answering' ) );
		$question_id = (int) $wpdb->insert_id;
		$wpdb->insert(
			$wpdb->prefix . 'tutor_quiz_question_answers',
			array(
				'belongs_question_id'   => $question_id,
				'belongs_question_type' => 'image_answering',
				'answer_title'          => 'cat',
			)
		);

		$this->assertStringContainsString( 'tutor-quiz-review-given" data-option="neutral"', $this->render_image_answering( $question_id, true ) );
		$this->assertStringContainsString( 'tutor-quiz-review-given" data-option="incorrect"', $this->render_image_answering( $question_id, false ) );
	}

	/**
	 * Render the review template for an image answering question.
	 *
	 * @param int  $question_id Question ID.
	 * @param bool $is_skipped  Whether the question was skipped.
	 *
	 * @return string
	 */
	private function render_image_answering( int $question_id, bool $is_skipped ): string {
		$question = (object) array(
			'question_id'       => $question_id,
			'question_type'     => 'image_answering',
			'question_settings' => '',
			'given_answer'      => $is_skipped ? '' : maybe_serialize( array( 1 => 'dog' ) ),
			'is_correct'        => '0',
		);

		ob_start();
		include tutor()->path . 'templates/shared/components/quiz/attempt-details/questions/review-answer-dnd.php';
		return ob_get_clean();
	}
}
