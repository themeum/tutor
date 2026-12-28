<?php
/**
 * Private Course Access Security Tests
 *
 * @package TutorTest
 */

namespace TutorTest;

use TUTOR\Private_Course_Access;
use WP_Query;
use WP_UnitTestCase;

/**
 * Class PrivateCourseAccessTest
 */
class PrivateCourseAccessTest extends WP_UnitTestCase {

	/**
	 * Student A ID.
	 *
	 * @var int
	 */
	protected $student_a;

	/**
	 * Instructor A ID.
	 *
	 * @var int
	 */
	protected $instructor_a;

	/**
	 * Instructor B ID.
	 *
	 * @var int
	 */
	protected $instructor_b;

	/**
	 * Private Course A ID.
	 *
	 * @var int
	 */
	protected $private_course_a;

	/**
	 * Private Course B ID.
	 *
	 * @var int
	 */
	protected $private_course_b;

	/**
	 * Published Course ID.
	 *
	 * @var int
	 */
	protected $published_course;

	/**
	 * Private blog post ID.
	 *
	 * @var int
	 */
	protected $private_post;

	/**
	 * Private_Course_Access instance.
	 *
	 * @var Private_Course_Access
	 */
	protected $private_access;

	/**
	 * Set up test fixtures.
	 *
	 * @return void
	 */
	public function setUp(): void {
		parent::setUp();

		$this->instructor_a = $this->factory()->user->create( array( 'role' => 'subscriber' ) );
		$this->instructor_b = $this->factory()->user->create( array( 'role' => 'subscriber' ) );
		$this->student_a    = $this->factory()->user->create( array( 'role' => 'subscriber' ) );

		$this->private_course_a = $this->factory()->post->create(
			array(
				'post_type'   => tutor()->course_post_type,
				'post_status' => 'private',
				'post_name'   => 'sec-private-course-a',
				'post_author' => $this->instructor_a,
			)
		);

		$this->private_course_b = $this->factory()->post->create(
			array(
				'post_type'   => tutor()->course_post_type,
				'post_status' => 'private',
				'post_name'   => 'sec-private-course-b',
				'post_author' => $this->instructor_b,
			)
		);

		$this->published_course = $this->factory()->post->create(
			array(
				'post_type'   => tutor()->course_post_type,
				'post_status' => 'publish',
				'post_name'   => 'sec-published-course',
				'post_author' => $this->instructor_b,
			)
		);

		$this->private_post = $this->factory()->post->create(
			array(
				'post_type'   => 'post',
				'post_status' => 'private',
				'post_author' => $this->instructor_b,
			)
		);

		// Enroll Student A in Private Course A only.
		$this->factory()->post->create(
			array(
				'post_type'   => tutor()->enrollment_post_type,
				'post_status' => 'completed',
				'post_author' => $this->student_a,
				'post_parent' => $this->private_course_a,
			)
		);

		$this->private_access = new Private_Course_Access();
		wp_set_current_user( $this->student_a );
	}

	/**
	 * Clean up hooks after each test.
	 *
	 * @return void
	 */
	public function tearDown(): void {
		remove_action( 'pre_get_posts', array( $this->private_access, 'enable_private_access' ) );
		parent::tearDown();
	}

	/**
	 * Test enrolled student can query their private course by slug, and subsequent secondary WP_Query does not leak unauthorized private courses or posts.
	 *
	 * @return void
	 */
	public function test_secondary_wp_query_does_not_leak_unauthorized_private_courses() {
		// 1. Primary query for enrolled Private Course A by slug.
		$primary_query = new WP_Query(
			array(
				'post_type' => tutor()->course_post_type,
				'name'      => 'sec-private-course-a',
			)
		);

		$primary_ids = wp_list_pluck( $primary_query->posts, 'ID' );
		$this->assertContains( $this->private_course_a, $primary_ids );

		// 2. Secondary WP_Query for courses with empty name (e.g. Courses block / Query Loop).
		$secondary_course_query = new WP_Query(
			array(
				'post_type'      => tutor()->course_post_type,
				'posts_per_page' => -1,
			)
		);

		$secondary_course_ids = wp_list_pluck( $secondary_course_query->posts, 'ID' );
		$this->assertContains( $this->published_course, $secondary_course_ids );
		$this->assertNotContains( $this->private_course_b, $secondary_course_ids );

		// 3. Secondary WP_Query for regular posts (e.g. Recent Posts widget).
		$secondary_post_query = new WP_Query(
			array(
				'post_type'      => 'post',
				'posts_per_page' => -1,
			)
		);

		$secondary_post_ids = wp_list_pluck( $secondary_post_query->posts, 'ID' );
		$this->assertNotContains( $this->private_post, $secondary_post_ids );
	}

	/**
	 * Test enrolled student can query their private course by ID, while unenrolled private course by ID is denied.
	 *
	 * @return void
	 */
	public function test_private_course_access_by_id_requires_enrollment() {
		$enrolled_query = new WP_Query(
			array(
				'post_type' => tutor()->course_post_type,
				'p'         => $this->private_course_a,
			)
		);
		$this->assertSame( array( $this->private_course_a ), wp_list_pluck( $enrolled_query->posts, 'ID' ) );

		$unenrolled_query = new WP_Query(
			array(
				'post_type' => tutor()->course_post_type,
				'p'         => $this->private_course_b,
			)
		);
		$this->assertEmpty( $unenrolled_query->posts );
	}
}
