<?php
/**
 * Reviews Security Tests
 *
 * @package TutorTest
 */

namespace TutorTest;

use TUTOR\Reviews;
use WP_UnitTestCase;

/**
 * Class ReviewsSecurityTest
 */
class ReviewsSecurityTest extends WP_UnitTestCase {

	/**
	 * Reviews instance.
	 *
	 * @var Reviews
	 */
	protected $reviews;

	/**
	 * Admin user ID.
	 *
	 * @var int
	 */
	protected $admin_id;

	/**
	 * Regular user ID.
	 *
	 * @var int
	 */
	protected $student_id;

	/**
	 * Set up test fixtures.
	 *
	 * @return void
	 */
	public function setUp(): void {
		parent::setUp();

		$this->reviews    = new Reviews();
		$this->admin_id   = $this->factory()->user->create( array( 'role' => 'administrator' ) );
		$this->student_id = $this->factory()->user->create( array( 'role' => 'subscriber' ) );
	}

	/**
	 * Capture JSON response from AJAX handler.
	 *
	 * @param callable $callback Handler callback.
	 *
	 * @return array
	 */
	private function capture_json_response( callable $callback ): array {
		$_SERVER['REQUEST_METHOD']  = 'POST';
		$nonce                      = wp_create_nonce( tutor()->nonce_action );
		$_REQUEST[ tutor()->nonce ] = $nonce;
		$_POST[ tutor()->nonce ]    = $nonce;

		add_filter( 'wp_doing_ajax', '__return_true' );
		$die_handler = function () {
			throw new \RuntimeException( 'wp_die' );
		};
		add_filter(
			'wp_die_ajax_handler',
			function () use ( $die_handler ) {
				return $die_handler;
			}
		);

		ob_start();
		try {
			$callback();
		} catch ( \RuntimeException $e ) {
			// Expected wp_die from wp_send_json_*.
			unset( $e );
		}
		$output = ob_get_clean();

		remove_all_filters( 'wp_die_ajax_handler' );
		remove_filter( 'wp_doing_ajax', '__return_true' );

		return json_decode( $output, true ) ? json_decode( $output, true ) : array();
	}

	/**
	 * Test guest cannot load reviews of a private course.
	 *
	 * @return void
	 */
	public function test_guest_cannot_load_private_course_reviews() {
		$course_id = $this->factory()->post->create(
			array(
				'post_type'   => tutor()->course_post_type,
				'post_status' => 'private',
				'post_author' => $this->admin_id,
			)
		);

		wp_set_current_user( 0 );
		$_POST['course_id'] = $course_id;

		$response = $this->capture_json_response( array( $this->reviews, 'tutor_single_course_reviews_load_more' ) );
		$this->assertFalse( $response['success'] ?? true );
	}

	/**
	 * Test unenrolled subscriber cannot load reviews of a private course.
	 *
	 * @return void
	 */
	public function test_unenrolled_user_cannot_load_private_course_reviews() {
		$course_id = $this->factory()->post->create(
			array(
				'post_type'   => tutor()->course_post_type,
				'post_status' => 'private',
				'post_author' => $this->admin_id,
			)
		);

		wp_set_current_user( $this->student_id );
		$_POST['course_id'] = $course_id;

		$response = $this->capture_json_response( array( $this->reviews, 'tutor_single_course_reviews_load_more' ) );
		$this->assertFalse( $response['success'] ?? true );
	}

	/**
	 * Test admin can load reviews of a private course.
	 *
	 * @return void
	 */
	public function test_admin_can_load_private_course_reviews() {
		$course_id = $this->factory()->post->create(
			array(
				'post_type'   => tutor()->course_post_type,
				'post_status' => 'private',
				'post_author' => $this->admin_id,
			)
		);

		wp_set_current_user( $this->admin_id );
		$_POST['course_id'] = $course_id;

		$response = $this->capture_json_response( array( $this->reviews, 'tutor_single_course_reviews_load_more' ) );
		$this->assertTrue( $response['success'] ?? false );
	}

	/**
	 * Test guest can load reviews of a published course.
	 *
	 * @return void
	 */
	public function test_guest_can_load_published_course_reviews() {
		$course_id = $this->factory()->post->create(
			array(
				'post_type'   => tutor()->course_post_type,
				'post_status' => 'publish',
				'post_author' => $this->admin_id,
			)
		);

		wp_set_current_user( 0 );
		$_POST['course_id'] = $course_id;

		$response = $this->capture_json_response( array( $this->reviews, 'tutor_single_course_reviews_load_more' ) );
		$this->assertTrue( $response['success'] ?? false );
	}

	/**
	 * Test guest cannot load reviews of a password-protected course.
	 *
	 * @return void
	 */
	public function test_guest_cannot_load_password_protected_course_reviews() {
		$course_id = $this->factory()->post->create(
			array(
				'post_type'     => tutor()->course_post_type,
				'post_status'   => 'publish',
				'post_password' => 'secret123',
				'post_author'   => $this->admin_id,
			)
		);

		wp_set_current_user( 0 );
		$_POST['course_id'] = $course_id;

		$response = $this->capture_json_response( array( $this->reviews, 'tutor_single_course_reviews_load_more' ) );
		$this->assertFalse( $response['success'] ?? true );
	}
}
