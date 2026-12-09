<?php
/**
 * Quiz Security Tests
 *
 * @since 3.4.0
 *
 * @package TutorTest
 */

namespace TutorTest;

use TUTOR\Quiz;
use Tutor\Models\QuizModel;
use WP_UnitTestCase;

/**
 * Class QuizSecurityTest
 */
class QuizSecurityTest extends WP_UnitTestCase {

	/**
	 * Student user ID.
	 *
	 * @var int
	 */
	protected $student_id;

	/**
	 * Course ID.
	 *
	 * @var int
	 */
	protected $course_id;

	/**
	 * Topic ID.
	 *
	 * @var int
	 */
	protected $topic_id;

	/**
	 * Quiz ID.
	 *
	 * @var int
	 */
	protected $quiz_id;

	/**
	 * Set up test fixtures.
	 *
	 * @return void
	 */
	public function setUp(): void {
		parent::setUp();

		$this->student_id = $this->factory()->user->create( array( 'role' => 'subscriber' ) );
		wp_set_current_user( $this->student_id );

		$this->course_id = $this->factory()->post->create(
			array(
				'post_type'   => tutor()->course_post_type,
				'post_status' => 'publish',
			)
		);
		update_post_meta( $this->course_id, '_tutor_is_public_course', 'yes' );

		$this->topic_id = $this->factory()->post->create(
			array(
				'post_type'   => tutor()->topics_post_type,
				'post_status' => 'publish',
				'post_parent' => $this->course_id,
			)
		);

		$this->quiz_id = $this->factory()->post->create(
			array(
				'post_type'   => tutor()->quiz_post_type,
				'post_status' => 'publish',
				'post_parent' => $this->topic_id,
			)
		);
	}

	/**
	 * Test quiz_attempt returns existing active attempt instead of creating duplicates.
	 *
	 * @return void
	 */
	public function test_quiz_attempt_returns_existing_started_attempt() {
		$first_attempt_id  = Quiz::quiz_attempt( $this->course_id, $this->quiz_id, $this->student_id );
		$second_attempt_id = Quiz::quiz_attempt( $this->course_id, $this->quiz_id, $this->student_id );

		$this->assertGreaterThan( 0, $first_attempt_id );
		$this->assertSame( $first_attempt_id, $second_attempt_id );

		$attempts = ( new QuizModel() )->quiz_attempts( $this->quiz_id, $this->student_id );
		$this->assertCount( 1, $attempts );
	}

	/**
	 * Test quiz_attempt enforces single attempt when limit_attempts_allowed is disabled.
	 *
	 * @return void
	 */
	public function test_quiz_attempt_enforces_single_attempt_when_limit_disabled() {
		global $wpdb;

		update_post_meta(
			$this->quiz_id,
			'tutor_quiz_option',
			array(
				'limit_attempts_allowed' => '0',
				'attempts_allowed'       => 5,
			)
		);

		$first_attempt_id = Quiz::quiz_attempt( $this->course_id, $this->quiz_id, $this->student_id );
		$this->assertGreaterThan( 0, $first_attempt_id );

		$wpdb->update(
			$wpdb->prefix . 'tutor_quiz_attempts',
			array( 'attempt_status' => QuizModel::ATTEMPT_ENDED ),
			array( 'attempt_id' => $first_attempt_id )
		);
		\Tutor\Cache\TutorCache::set( "tutor_quiz_attempts_for_{$this->student_id}_{$this->quiz_id}", false );

		$second_attempt_id = Quiz::quiz_attempt( $this->course_id, $this->quiz_id, $this->student_id );
		$this->assertSame( 0, $second_attempt_id );
	}

	/**
	 * Test quiz_attempt enforces attempts_allowed when limit_attempts_allowed is enabled.
	 *
	 * @return void
	 */
	public function test_quiz_attempt_enforces_attempts_allowed_when_limit_enabled() {
		global $wpdb;

		update_post_meta(
			$this->quiz_id,
			'tutor_quiz_option',
			array(
				'limit_attempts_allowed' => '1',
				'attempts_allowed'       => 2,
			)
		);

		$first_attempt_id = Quiz::quiz_attempt( $this->course_id, $this->quiz_id, $this->student_id );
		$this->assertGreaterThan( 0, $first_attempt_id );
		$wpdb->update(
			$wpdb->prefix . 'tutor_quiz_attempts',
			array( 'attempt_status' => QuizModel::ATTEMPT_ENDED ),
			array( 'attempt_id' => $first_attempt_id )
		);

		\Tutor\Cache\TutorCache::set( "tutor_quiz_attempts_for_{$this->student_id}_{$this->quiz_id}", false );

		$second_attempt_id = Quiz::quiz_attempt( $this->course_id, $this->quiz_id, $this->student_id );
		$this->assertGreaterThan( 0, $second_attempt_id );
		$wpdb->update(
			$wpdb->prefix . 'tutor_quiz_attempts',
			array( 'attempt_status' => QuizModel::ATTEMPT_ENDED ),
			array( 'attempt_id' => $second_attempt_id )
		);

		\Tutor\Cache\TutorCache::set( "tutor_quiz_attempts_for_{$this->student_id}_{$this->quiz_id}", false );

		$third_attempt_id = Quiz::quiz_attempt( $this->course_id, $this->quiz_id, $this->student_id );
		$this->assertSame( 0, $third_attempt_id );
	}

	/**
	 * Test quiz_attempt allows unlimited retries when limit_attempts_allowed is enabled and attempts_allowed is 0.
	 *
	 * @return void
	 */
	public function test_quiz_attempt_allows_unlimited_when_attempts_allowed_is_zero() {
		global $wpdb;

		update_post_meta(
			$this->quiz_id,
			'tutor_quiz_option',
			array(
				'limit_attempts_allowed' => '1',
				'attempts_allowed'       => 0,
			)
		);

		for ( $i = 0; $i < 3; $i++ ) {
			$attempt_id = Quiz::quiz_attempt( $this->course_id, $this->quiz_id, $this->student_id );
			$this->assertGreaterThan( 0, $attempt_id );
			$wpdb->update(
				$wpdb->prefix . 'tutor_quiz_attempts',
				array( 'attempt_status' => QuizModel::ATTEMPT_ENDED ),
				array( 'attempt_id' => $attempt_id )
			);

			\Tutor\Cache\TutorCache::set( "tutor_quiz_attempts_for_{$this->student_id}_{$this->quiz_id}", false );
		}
	}

	/**
	 * Test is_attempt_expired respects time_limit_seconds and grace period.
	 *
	 * @return void
	 */
	public function test_is_attempt_expired() {
		$now = tutor_time();

		$unlimited_attempt = (object) array(
			'attempt_started_at' => gmdate( 'Y-m-d H:i:s', $now - 3600 ),
			'attempt_info'       => maybe_serialize( array( 'time_limit' => array( 'time_limit_seconds' => 0 ) ) ),
		);
		$this->assertFalse( Quiz::is_attempt_expired( $unlimited_attempt ) );

		$within_grace_attempt = (object) array(
			'attempt_started_at' => date( 'Y-m-d H:i:s', $now - 65 ), // phpcs:ignore
			'attempt_info'       => maybe_serialize( array( 'time_limit' => array( 'time_limit_seconds' => 60 ) ) ),
		);
		$this->assertFalse( Quiz::is_attempt_expired( $within_grace_attempt, 10 ) );

		$expired_attempt = (object) array(
			'attempt_started_at' => date( 'Y-m-d H:i:s', $now - 75 ), // phpcs:ignore
			'attempt_info'       => maybe_serialize( array( 'time_limit' => array( 'time_limit_seconds' => 60 ) ) ),
		);
		$this->assertTrue( Quiz::is_attempt_expired( $expired_attempt, 10 ) );
	}

	/**
	 * Test tutor_quiz_attempt_submit rejects expired attempt and marks it as timed out.
	 *
	 * @return void
	 */
	public function test_tutor_quiz_attempt_submit_rejects_expired_attempt() {
		global $wpdb;

		update_post_meta(
			$this->quiz_id,
			'tutor_quiz_option',
			array(
				'time_limit' => array(
					'time_value' => 1,
					'time_type'  => 'minutes',
				),
			)
		);

		$attempt_id = Quiz::quiz_attempt( $this->course_id, $this->quiz_id, $this->student_id );
		$this->assertGreaterThan( 0, $attempt_id );

		// Backdate attempt_started_at past 60s + 10s grace.
		$wpdb->update(
			$wpdb->prefix . 'tutor_quiz_attempts',
			array( 'attempt_started_at' => date( 'Y-m-d H:i:s', tutor_time() - 120 ) ), // phpcs:ignore
			array( 'attempt_id' => $attempt_id )
		);

		$_SERVER['REQUEST_METHOD']  = 'POST';
		$nonce_action               = tutor()->nonce_action;
		$nonce                      = wp_create_nonce( $nonce_action );
		$_REQUEST[ tutor()->nonce ] = $nonce;
		$_POST[ tutor()->nonce ]    = $nonce;
		$_POST['attempt_id']        = $attempt_id;

		$result = Quiz::tutor_quiz_attempt_submit();
		$this->assertFalse( $result );

		$updated_attempt = tutor_utils()->get_attempt( $attempt_id );
		$this->assertSame( QuizModel::ATTEMPT_TIMEOUT, $updated_attempt->attempt_status );
		$this->assertSame( 0.0, (float) $updated_attempt->earned_marks );
	}
}
