<?php
/**
 * Q&A read endpoint security tests.
 *
 * @package TutorTest
 * @since 4.3.0
 */

namespace TutorTest;

use WP_UnitTestCase;
use TUTOR\Course;
use TUTOR\Q_And_A;

/**
 * Regression tests for Q&A access on the load more and load replies endpoints.
 */
class QnaSecurityTest extends WP_UnitTestCase {

	/**
	 * Course instructor user ID.
	 *
	 * @var int
	 */
	protected $instructor_id;

	/**
	 * Enrolled student user ID.
	 *
	 * @var int
	 */
	protected $student_id;

	/**
	 * Subscriber who is not enrolled.
	 *
	 * @var int
	 */
	protected $outsider_id;

	/**
	 * Q&A instance.
	 *
	 * @var Q_And_A
	 */
	protected $qna;

	/**
	 * Set up fixtures.
	 *
	 * @return void
	 */
	public function setUp(): void {
		parent::setUp();

		$this->qna           = new Q_And_A( false );
		$this->instructor_id = $this->factory()->user->create( array( 'role' => tutor()->instructor_role ) );
		$this->student_id    = $this->factory()->user->create( array( 'role' => 'subscriber' ) );
		$this->outsider_id   = $this->factory()->user->create( array( 'role' => 'subscriber' ) );

		$options                             = (array) maybe_unserialize( get_option( 'tutor_option' ) );
		$options['enable_q_and_a_on_course'] = 'on';
		update_option( 'tutor_option', $options );
	}

	/**
	 * Tear down fixtures.
	 *
	 * @return void
	 */
	public function tearDown(): void {
		$_POST = array();
		wp_set_current_user( 0 );
		parent::tearDown();
	}

	/**
	 * Create a course with Q&A settings.
	 *
	 * @param string $status    post status.
	 * @param bool   $is_public whether the course is marked public.
	 * @param bool   $qa_on     whether Q&A is enabled for the course.
	 *
	 * @return int
	 */
	private function create_course( string $status, bool $is_public, bool $qa_on = true ): int {
		$course_id = $this->factory()->post->create(
			array(
				'post_type'   => tutor()->course_post_type,
				'post_author' => $this->instructor_id,
				'post_status' => $status,
			)
		);
		update_post_meta( $course_id, '_tutor_is_public_course', $is_public ? 'yes' : 'no' );
		update_post_meta( $course_id, Course::COURSE_ENABLE_QA_META, $qa_on ? 'yes' : 'no' );
		update_post_meta( $course_id, '_tutor_course_price_type', $is_public ? 'free' : 'paid' );

		return $course_id;
	}

	/**
	 * Enroll a user in a course.
	 *
	 * @param int $course_id course id.
	 * @param int $user_id   user id.
	 *
	 * @return void
	 */
	private function enroll( int $course_id, int $user_id ) {
		$this->factory()->post->create(
			array(
				'post_type'   => 'tutor_enrolled',
				'post_parent' => $course_id,
				'post_author' => $user_id,
				'post_status' => 'completed',
			)
		);
	}

	/**
	 * Create a question with one answer and return the question ID.
	 *
	 * @param int    $course_id    course id.
	 * @param string $comment_type comment type.
	 *
	 * @return int
	 */
	private function create_question( int $course_id, string $comment_type = Q_And_A::COMMENT_TYPE ): int {
		$question_id = wp_insert_comment(
			array(
				'comment_post_ID'  => $course_id,
				'comment_content'  => 'QNA-MARKER-QUESTION',
				'comment_type'     => $comment_type,
				'comment_approved' => 'approved',
				'user_id'          => $this->student_id,
			)
		);
		wp_insert_comment(
			array(
				'comment_post_ID'  => $course_id,
				'comment_content'  => 'QNA-MARKER-ANSWER',
				'comment_type'     => $comment_type,
				'comment_approved' => 'approved',
				'comment_parent'   => $question_id,
				'user_id'          => $this->instructor_id,
			)
		);

		return (int) $question_id;
	}

	/**
	 * Call an AJAX handler and capture the JSON response.
	 *
	 * @param callable $callback handler.
	 * @param array    $post     POST data.
	 *
	 * @return array|null
	 */
	private function call_ajax( callable $callback, array $post ) {
		$_SERVER['REQUEST_METHOD'] = 'POST';
		$_POST                     = $post;
		$_POST[ tutor()->nonce ]   = wp_create_nonce( tutor()->nonce_action );

		add_filter( 'wp_doing_ajax', '__return_true' );
		$die_handler = function () {
			throw new \WPDieException( 'ajax_die' );
		};
		$handler_cb  = function () use ( $die_handler ) {
			return $die_handler;
		};
		add_filter( 'wp_die_ajax_handler', $handler_cb );

		ob_start();
		try {
			$callback();
		} catch ( \WPDieException $e ) {
			unset( $e );
		}
		$output = ob_get_clean();

		remove_filter( 'wp_die_ajax_handler', $handler_cb );
		remove_filter( 'wp_doing_ajax', '__return_true' );

		return json_decode( $output, true );
	}

	/**
	 * The public flag grants access only while the course is published.
	 *
	 * @return void
	 */
	public function test_public_flag_ignored_for_unpublished_courses() {
		$published = $this->create_course( 'publish', true );
		$this->assertTrue( Q_And_A::has_qna_access( $this->outsider_id, $published ) );

		foreach ( array( 'draft', 'private', 'pending' ) as $status ) {
			$course_id = $this->create_course( $status, true );
			$this->assertFalse(
				Q_And_A::has_qna_access( $this->outsider_id, $course_id ),
				"Public flag must not grant access to a {$status} course"
			);
		}
	}

	/**
	 * Enrolled students and the instructor keep access to an unpublished course.
	 *
	 * @return void
	 */
	public function test_members_keep_access_to_unpublished_public_course() {
		$course_id = $this->create_course( 'private', true );
		$this->enroll( $course_id, $this->student_id );

		$this->assertTrue( Q_And_A::has_qna_access( $this->student_id, $course_id ) );
		update_user_meta( $this->instructor_id, '_tutor_instructor_course_id', $course_id );
		$this->assertTrue( Q_And_A::has_qna_access( $this->instructor_id, $course_id ) );
	}

	/**
	 * A subscriber who is not enrolled can not load Q&A of a paid or unpublished course.
	 *
	 * @return void
	 */
	public function test_load_more_denies_outsider() {
		wp_set_current_user( $this->outsider_id );

		$courses = array(
			$this->create_course( 'publish', false ),
			$this->create_course( 'draft', true ),
			$this->create_course( 'private', true ),
		);

		foreach ( $courses as $course_id ) {
			$this->create_question( $course_id );
			$response = $this->call_ajax(
				array( Q_And_A::class, 'load_more' ),
				array(
					'action'    => 'tutor_q_and_a_load_more',
					'course_id' => $course_id,
				)
			);
			$this->assertFalse( $response['success'], 'load_more must deny course ' . get_post_status( $course_id ) );
			$this->assertStringNotContainsString( 'QNA-MARKER', wp_json_encode( $response ) );
		}
	}

	/**
	 * Load replies denies outsiders, disabled Q&A, and non Q&A comments.
	 *
	 * @return void
	 */
	public function test_load_replies_denies_unauthorized_reads() {
		$paid        = $this->create_course( 'publish', false );
		$unpublished = $this->create_course( 'draft', true );
		$qa_off      = $this->create_course( 'publish', false, false );
		$this->enroll( $qa_off, $this->student_id );

		$cases = array(
			array( $this->outsider_id, $this->create_question( $paid ), 'learning-area' ),
			array( $this->outsider_id, $this->create_question( $paid ), 'dashboard' ),
			array( $this->outsider_id, $this->create_question( $unpublished ), 'learning-area' ),
			array( $this->student_id, $this->create_question( $qa_off ), 'learning-area' ),
			array( $this->outsider_id, $this->create_question( $paid, 'comment' ), 'learning-area' ),
		);

		foreach ( $cases as $index => $case ) {
			wp_set_current_user( $case[0] );
			$response = $this->call_ajax(
				array( $this->qna, 'load_replies' ),
				array(
					'comment_id' => $case[1],
					'context'    => $case[2],
				)
			);
			$this->assertSame( 400, $response['status_code'], "load_replies case {$index} must be denied" );
			$this->assertStringNotContainsString( 'QNA-MARKER', wp_json_encode( $response ) );
		}
	}

	/**
	 * Enrolled student can still load replies when Q&A is enabled.
	 *
	 * @return void
	 */
	public function test_load_replies_allows_enrolled_student() {
		$course_id = $this->create_course( 'publish', false );
		$this->enroll( $course_id, $this->student_id );
		$question_id = $this->create_question( $course_id );

		wp_set_current_user( $this->student_id );
		$response = $this->call_ajax(
			array( $this->qna, 'load_replies' ),
			array(
				'comment_id' => $question_id,
				'context'    => 'learning-area',
			)
		);

		$this->assertSame( 200, $response['status_code'] );
		$this->assertStringContainsString( 'QNA-MARKER-ANSWER', $response['data']['html'] );
	}
}
