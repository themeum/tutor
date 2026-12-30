<?php
/**
 * Test Course class methods.
 * Run test by: vendor/bin/phpunit --filter=CourseTest
 *
 * @package Tutor\Test
 * @author Themeum <support@themeum.com>
 * @link https://themeum.com
 * @since 4.0.8
 */

namespace TutorTest;

use Exception;
use InvalidArgumentException;
use ReflectionMethod;
use TUTOR\Course;

/**
 * CourseTest class
 */
class CourseTest extends \WP_UnitTestCase {

	/**
	 * Course ID fixture
	 *
	 * @var int
	 */
	private $course_id;

	/**
	 * Topic ID 1 fixture
	 *
	 * @var int
	 */
	private $topic_id_1;

	/**
	 * Topic ID 2 fixture
	 *
	 * @var int
	 */
	private $topic_id_2;

	/**
	 * Lesson ID 1 fixture
	 *
	 * @var int
	 */
	private $lesson_id_1;

	/**
	 * Quiz ID 1 fixture
	 *
	 * @var int
	 */
	private $quiz_id_1;

	/**
	 * Lesson ID 2 fixture
	 *
	 * @var int
	 */
	private $lesson_id_2;

	/**
	 * Other course ID fixture (for cross-course / isolation testing)
	 *
	 * @var int
	 */
	private $other_course_id;

	/**
	 * Other topic ID fixture
	 *
	 * @var int
	 */
	private $other_topic_id;

	/**
	 * Other lesson ID fixture
	 *
	 * @var int
	 */
	private $other_lesson_id;

	/**
	 * Set up test fixtures before each test
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();

		// Create primary course.
		$this->course_id = self::factory()->post->create(
			array(
				'post_type'   => tutor()->course_post_type,
				'post_title'  => 'Test Course',
				'post_status' => 'publish',
			)
		);

		// Create topics under primary course.
		$this->topic_id_1 = self::factory()->post->create(
			array(
				'post_type'   => tutor()->topics_post_type,
				'post_parent' => $this->course_id,
				'post_title'  => 'Test Topic 1',
				'post_status' => 'publish',
			)
		);

		$this->topic_id_2 = self::factory()->post->create(
			array(
				'post_type'   => tutor()->topics_post_type,
				'post_parent' => $this->course_id,
				'post_title'  => 'Test Topic 2',
				'post_status' => 'publish',
			)
		);

		// Create lesson and quiz under Topic 1.
		$this->lesson_id_1 = self::factory()->post->create(
			array(
				'post_type'   => tutor()->lesson_post_type,
				'post_parent' => $this->topic_id_1,
				'post_title'  => 'Test Lesson 1',
				'post_status' => 'publish',
			)
		);

		$this->quiz_id_1 = self::factory()->post->create(
			array(
				'post_type'   => tutor()->quiz_post_type,
				'post_parent' => $this->topic_id_1,
				'post_title'  => 'Test Quiz 1',
				'post_status' => 'publish',
			)
		);

		// Create lesson under Topic 2.
		$this->lesson_id_2 = self::factory()->post->create(
			array(
				'post_type'   => tutor()->lesson_post_type,
				'post_parent' => $this->topic_id_2,
				'post_title'  => 'Test Lesson 2',
				'post_status' => 'publish',
			)
		);

		// Create fixtures for an isolated second course.
		$this->other_course_id = self::factory()->post->create(
			array(
				'post_type'   => tutor()->course_post_type,
				'post_title'  => 'Other Course',
				'post_status' => 'publish',
			)
		);

		$this->other_topic_id = self::factory()->post->create(
			array(
				'post_type'   => tutor()->topics_post_type,
				'post_parent' => $this->other_course_id,
				'post_title'  => 'Other Topic',
				'post_status' => 'publish',
			)
		);

		$this->other_lesson_id = self::factory()->post->create(
			array(
				'post_type'   => tutor()->lesson_post_type,
				'post_parent' => $this->other_topic_id,
				'post_title'  => 'Other Lesson',
				'post_status' => 'publish',
			)
		);
	}

	/**
	 * Helper method to invoke the private validate_course_content_order method via Reflection.
	 *
	 * @param int   $course_id      Course ID.
	 * @param array $sorting_order  Sorting order structure.
	 * @param array $content_parent Optional content parent array.
	 *
	 * @return void
	 */
	private function validate_course_content_order( int $course_id, array $sorting_order, array $content_parent = array() ): void {
		$course = new Course( false );
		$method = new ReflectionMethod( Course::class, 'validate_course_content_order' );
		if ( PHP_VERSION_ID < 80100 ) {
			$method->setAccessible( true );
		}
		$method->invoke( $course, $course_id, $sorting_order, $content_parent );
	}

	/*
	|--------------------------------------------------------------------------
	| 1. Parameter Validation (course_id)
	|--------------------------------------------------------------------------
	*/

	/**
	 * Test that an InvalidArgumentException is thrown when course_id is 0.
	 *
	 * @return void
	 */
	public function test_validate_throws_exception_when_course_id_is_zero(): void {
		$this->expectException( InvalidArgumentException::class );
		$this->expectExceptionMessage( 'Invalid course or topic ID' );

		$sorting_order = array(
			array(
				'topic_id'   => $this->topic_id_1,
				'lesson_ids' => array( $this->lesson_id_1 ),
			),
		);

		$this->validate_course_content_order( 0, $sorting_order );
	}

	/*
	|--------------------------------------------------------------------------
	| 2. Provided Topics Validation
	|--------------------------------------------------------------------------
	*/

	/**
	 * Test that an InvalidArgumentException is thrown when no topics are provided.
	 *
	 * @return void
	 */
	public function test_validate_throws_exception_when_no_topics_provided(): void {
		$this->expectException( InvalidArgumentException::class );
		$this->expectExceptionMessage( 'No topics provided' );

		$this->validate_course_content_order( $this->course_id, array(), array() );
	}

	/**
	 * Test that an InvalidArgumentException is thrown when sorting_order has only 0 or empty topic IDs.
	 *
	 * @return void
	 */
	public function test_validate_throws_exception_when_sorting_order_has_only_empty_topic_ids(): void {
		$this->expectException( InvalidArgumentException::class );
		$this->expectExceptionMessage( 'No topics provided' );

		$sorting_order = array(
			array(
				'topic_id'   => 0,
				'lesson_ids' => array(),
			),
		);

		$this->validate_course_content_order( $this->course_id, $sorting_order );
	}

	/*
	|--------------------------------------------------------------------------
	| 3. Topic Ownership / Existence Validation ($topic_id_diff)
	|--------------------------------------------------------------------------
	*/

	/**
	 * Test that an Exception is thrown when a provided topic ID does not exist in the database.
	 *
	 * @return void
	 */
	public function test_validate_throws_exception_when_topic_does_not_exist(): void {
		$this->expectException( Exception::class );
		$this->expectExceptionMessage( 'Invalid topic id provided' );

		$non_existent_topic_id = 99999999;
		$sorting_order         = array(
			array(
				'topic_id'   => $non_existent_topic_id,
				'lesson_ids' => array(),
			),
		);

		$this->validate_course_content_order( $this->course_id, $sorting_order );
	}

	/**
	 * Test that an Exception is thrown when a topic belongs to a different course (IDOR prevention).
	 *
	 * @return void
	 */
	public function test_validate_throws_exception_when_topic_belongs_to_different_course(): void {
		$this->expectException( Exception::class );
		$this->expectExceptionMessage( 'Invalid topic id provided' );

		$sorting_order = array(
			array(
				'topic_id'   => $this->other_topic_id,
				'lesson_ids' => array(),
			),
		);

		$this->validate_course_content_order( $this->course_id, $sorting_order );
	}

	/**
	 * Test that an Exception is thrown when a topic ID in content_parent belongs to a different course.
	 *
	 * @return void
	 */
	public function test_validate_throws_exception_when_content_parent_topic_belongs_to_different_course(): void {
		$this->expectException( Exception::class );
		$this->expectExceptionMessage( 'Invalid topic id provided' );

		$sorting_order  = array(
			array(
				'topic_id'   => $this->topic_id_1,
				'lesson_ids' => array( $this->lesson_id_1 ),
			),
		);
		$content_parent = array(
			array(
				'parent_topic_id' => $this->other_topic_id,
				'content_id'      => $this->lesson_id_1,
			),
		);

		$this->validate_course_content_order( $this->course_id, $sorting_order, $content_parent );
	}

	/**
	 * Test that an Exception is thrown when a topic is not published (e.g. draft).
	 *
	 * @return void
	 */
	public function test_validate_throws_exception_when_topic_is_not_published(): void {
		$this->expectException( Exception::class );
		$this->expectExceptionMessage( 'Invalid topic id provided' );

		$draft_topic_id = self::factory()->post->create(
			array(
				'post_type'   => tutor()->topics_post_type,
				'post_parent' => $this->course_id,
				'post_title'  => 'Draft Topic',
				'post_status' => 'draft',
			)
		);

		$sorting_order = array(
			array(
				'topic_id'   => $draft_topic_id,
				'lesson_ids' => array(),
			),
		);

		$this->validate_course_content_order( $this->course_id, $sorting_order );
	}

	/**
	 * Test that an Exception is thrown when one valid and one invalid topic are provided.
	 *
	 * @return void
	 */
	public function test_validate_throws_exception_when_one_of_multiple_topics_is_invalid(): void {
		$this->expectException( Exception::class );
		$this->expectExceptionMessage( 'Invalid topic id provided' );

		$sorting_order = array(
			array(
				'topic_id'   => $this->topic_id_1,
				'lesson_ids' => array(),
			),
			array(
				'topic_id'   => $this->other_topic_id,
				'lesson_ids' => array(),
			),
		);

		$this->validate_course_content_order( $this->course_id, $sorting_order );
	}

	/*
	|--------------------------------------------------------------------------
	| 4. Content ID Validation ($content_id_diff)
	|--------------------------------------------------------------------------
	*/

	/**
	 * Test that an Exception is thrown when a content ID does not exist in the database.
	 *
	 * @return void
	 */
	public function test_validate_throws_exception_when_content_id_does_not_exist(): void {
		$this->expectException( Exception::class );
		$this->expectExceptionMessage( 'Invalid content id provided' );

		$non_existent_lesson_id = 99999999;
		$sorting_order          = array(
			array(
				'topic_id'   => $this->topic_id_1,
				'lesson_ids' => array( $non_existent_lesson_id ),
			),
		);

		$this->validate_course_content_order( $this->course_id, $sorting_order );
	}

	/**
	 * Test that an Exception is thrown when a content ID belongs to another course's topic.
	 *
	 * @return void
	 */
	public function test_validate_throws_exception_when_content_belongs_to_different_course(): void {
		$this->expectException( Exception::class );
		$this->expectExceptionMessage( 'Invalid content id provided' );

		$sorting_order = array(
			array(
				'topic_id'   => $this->topic_id_1,
				'lesson_ids' => array( $this->other_lesson_id ),
			),
		);

		$this->validate_course_content_order( $this->course_id, $sorting_order );
	}

	/**
	 * Test that an Exception is thrown when content_parent content_id does not belong to the course.
	 *
	 * @return void
	 */
	public function test_validate_throws_exception_when_content_parent_content_belongs_to_different_course(): void {
		$this->expectException( Exception::class );
		$this->expectExceptionMessage( 'Invalid content id provided' );

		$sorting_order  = array(
			array(
				'topic_id'   => $this->topic_id_1,
				'lesson_ids' => array( $this->lesson_id_1 ),
			),
		);
		$content_parent = array(
			array(
				'parent_topic_id' => $this->topic_id_1,
				'content_id'      => $this->other_lesson_id,
			),
		);

		$this->validate_course_content_order( $this->course_id, $sorting_order, $content_parent );
	}

	/**
	 * Test that an Exception is thrown when a content item is not published (e.g. draft).
	 *
	 * @return void
	 */
	public function test_validate_throws_exception_when_content_is_not_published(): void {
		$this->expectException( Exception::class );
		$this->expectExceptionMessage( 'Invalid content id provided' );

		$draft_lesson_id = self::factory()->post->create(
			array(
				'post_type'   => tutor()->lesson_post_type,
				'post_parent' => $this->topic_id_1,
				'post_title'  => 'Draft Lesson',
				'post_status' => 'draft',
			)
		);

		$sorting_order = array(
			array(
				'topic_id'   => $this->topic_id_1,
				'lesson_ids' => array( $draft_lesson_id ),
			),
		);

		$this->validate_course_content_order( $this->course_id, $sorting_order );
	}

	/**
	 * Test that an Exception is thrown when content ID is of an unsupported post type (e.g. standard page).
	 *
	 * @return void
	 */
	public function test_validate_throws_exception_when_content_has_unsupported_post_type(): void {
		$this->expectException( Exception::class );
		$this->expectExceptionMessage( 'Invalid content id provided' );

		$page_id = self::factory()->post->create(
			array(
				'post_type'   => 'page',
				'post_parent' => $this->topic_id_1,
				'post_title'  => 'Standard WP Page',
				'post_status' => 'publish',
			)
		);

		$sorting_order = array(
			array(
				'topic_id'   => $this->topic_id_1,
				'lesson_ids' => array( $page_id ),
			),
		);

		$this->validate_course_content_order( $this->course_id, $sorting_order );
	}

	/**
	 * Test that an Exception is thrown when one of multiple content IDs is invalid.
	 *
	 * @return void
	 */
	public function test_validate_throws_exception_when_one_of_multiple_content_ids_is_invalid(): void {
		$this->expectException( Exception::class );
		$this->expectExceptionMessage( 'Invalid content id provided' );

		$sorting_order = array(
			array(
				'topic_id'   => $this->topic_id_1,
				'lesson_ids' => array( $this->lesson_id_1, $this->other_lesson_id ),
			),
		);

		$this->validate_course_content_order( $this->course_id, $sorting_order );
	}

	/*
	|--------------------------------------------------------------------------
	| 5. Happy Path / Success Scenarios
	|--------------------------------------------------------------------------
	*/

	/**
	 * Test that validation succeeds with a single valid topic and a single valid lesson.
	 *
	 * @return void
	 */
	public function test_validate_succeeds_with_single_topic_and_lesson(): void {
		$sorting_order = array(
			array(
				'topic_id'   => $this->topic_id_1,
				'lesson_ids' => array( $this->lesson_id_1 ),
			),
		);

		$this->validate_course_content_order( $this->course_id, $sorting_order );
		$this->addToAssertionCount( 1 );
	}

	/**
	 * Test that validation succeeds with multiple topics and mixed content types (lessons and quizzes).
	 *
	 * @return void
	 */
	public function test_validate_succeeds_with_multiple_topics_and_mixed_contents(): void {
		$sorting_order = array(
			array(
				'topic_id'   => $this->topic_id_1,
				'lesson_ids' => array( $this->lesson_id_1, $this->quiz_id_1 ),
			),
			array(
				'topic_id'   => $this->topic_id_2,
				'lesson_ids' => array( $this->lesson_id_2 ),
			),
		);

		$this->validate_course_content_order( $this->course_id, $sorting_order );
		$this->addToAssertionCount( 1 );
	}

	/**
	 * Test that validation succeeds when a topic has an empty lesson_ids array.
	 *
	 * @return void
	 */
	public function test_validate_succeeds_with_topic_having_empty_lesson_ids(): void {
		$sorting_order = array(
			array(
				'topic_id'   => $this->topic_id_1,
				'lesson_ids' => array(),
			),
		);

		$this->validate_course_content_order( $this->course_id, $sorting_order );
		$this->addToAssertionCount( 1 );
	}

	/**
	 * Test that validation succeeds when a topic array omits the lesson_ids key altogether.
	 *
	 * @return void
	 */
	public function test_validate_succeeds_with_topic_omitting_lesson_ids_key(): void {
		$sorting_order = array(
			array(
				'topic_id' => $this->topic_id_1,
			),
		);

		$this->validate_course_content_order( $this->course_id, $sorting_order );
		$this->addToAssertionCount( 1 );
	}

	/**
	 * Test that validation succeeds when valid content_parent is provided.
	 *
	 * @return void
	 */
	public function test_validate_succeeds_with_valid_content_parent(): void {
		$sorting_order  = array(
			array(
				'topic_id'   => $this->topic_id_2,
				'lesson_ids' => array( $this->lesson_id_2 ),
			),
		);
		$content_parent = array(
			array(
				'parent_topic_id' => $this->topic_id_1,
				'content_id'      => $this->lesson_id_1,
			),
		);

		$this->validate_course_content_order( $this->course_id, $sorting_order, $content_parent );
		$this->addToAssertionCount( 1 );
	}

	/**
	 * Test that duplicate topic IDs and duplicate content IDs in the input are deduplicated without error.
	 *
	 * @return void
	 */
	public function test_validate_succeeds_with_duplicate_ids_in_payload(): void {
		$sorting_order = array(
			array(
				'topic_id'   => $this->topic_id_1,
				'lesson_ids' => array( $this->lesson_id_1, $this->lesson_id_1 ),
			),
			array(
				'topic_id'   => $this->topic_id_1,
				'lesson_ids' => array( $this->lesson_id_1 ),
			),
		);

		$this->validate_course_content_order( $this->course_id, $sorting_order );
		$this->addToAssertionCount( 1 );
	}

	/**
	 * Test that custom content post types registered via tutor_course_contents_post_types filter are accepted.
	 *
	 * @return void
	 */
	public function test_validate_succeeds_with_custom_content_post_type_via_filter(): void {
		$custom_post_type = 'tutor_assignments';

		// Create dummy content of custom post type under Topic 1.
		$custom_content_id = self::factory()->post->create(
			array(
				'post_type'   => $custom_post_type,
				'post_parent' => $this->topic_id_1,
				'post_title'  => 'Test Assignment',
				'post_status' => 'publish',
			)
		);

		// Hook into tutor_course_contents_post_types filter.
		$filter_callback = function ( array $types ) use ( $custom_post_type ): array {
			$types[] = $custom_post_type;
			return $types;
		};
		add_filter( 'tutor_course_contents_post_types', $filter_callback );

		try {
			$sorting_order = array(
				array(
					'topic_id'   => $this->topic_id_1,
					'lesson_ids' => array( $custom_content_id ),
				),
			);

			$this->validate_course_content_order( $this->course_id, $sorting_order );
			$this->addToAssertionCount( 1 );
		} finally {
			remove_filter( 'tutor_course_contents_post_types', $filter_callback );
		}
	}

	/**
	 * Test that the course author query only returns administrators and approved instructors.
	 *
	 * @return void
	 */
	public function test_course_author_query_excludes_ineligible_instructors(): void {
		$admin_id    = $this->create_role_user( 'administrator' );
		$approved_id = $this->create_role_user( tutor()->instructor_role, 'approved' );
		$pending_id  = $this->create_role_user( tutor()->instructor_role, 'pending' );
		$blocked_id  = $this->create_role_user( tutor()->instructor_role, 'blocked' );

		$_POST['filter'] = wp_json_encode(
			array(
				'role' => array( 'administrator', tutor()->instructor_role ),
			)
		);

		try {
			$course = new Course( false );
			$query  = new \WP_User_Query(
				array_merge(
					$course->user_list_args_for_instructor( array() ),
					array( 'number' => -1 )
				)
			);
			$ids    = array_map( 'intval', wp_list_pluck( $query->get_results(), 'ID' ) );

			$this->assertContains( $admin_id, $ids );
			$this->assertContains( $approved_id, $ids );
			$this->assertNotContains( $pending_id, $ids );
			$this->assertNotContains( $blocked_id, $ids );
		} finally {
			unset( $_POST['filter'] );
		}
	}

	/**
	 * Test who may reassign a course author and which authors are allowed.
	 *
	 * @return void
	 */
	public function test_course_save_restricts_author_to_eligible_users(): void {
		$admin_id   = $this->create_role_user( 'administrator' );
		$author_id  = $this->create_role_user( tutor()->instructor_role, 'approved' );
		$other_id   = $this->create_role_user( tutor()->instructor_role, 'approved' );
		$pending_id = $this->create_role_user( tutor()->instructor_role, 'pending' );
		$blocked_id = $this->create_role_user( tutor()->instructor_role, 'blocked' );

		wp_set_current_user( $admin_id );

		// A new course cannot be created under an ineligible author.
		$course_id = wp_insert_post(
			array(
				'post_type'   => tutor()->course_post_type,
				'post_title'  => 'Author eligibility test',
				'post_status' => 'draft',
				'post_author' => $pending_id,
			)
		);
		$this->assertSame( $admin_id, (int) get_post_field( 'post_author', $course_id ) );

		// An ineligible author cannot be assigned on update.
		wp_update_post(
			array(
				'ID'          => $course_id,
				'post_author' => $blocked_id,
			)
		);
		$this->assertSame( $admin_id, (int) get_post_field( 'post_author', $course_id ) );

		// An administrator can assign an approved instructor.
		wp_update_post(
			array(
				'ID'          => $course_id,
				'post_author' => $author_id,
			)
		);
		$this->assertSame( $author_id, (int) get_post_field( 'post_author', $course_id ) );

		// The course author cannot hand the course to an ineligible user.
		wp_set_current_user( $author_id );
		wp_update_post(
			array(
				'ID'          => $course_id,
				'post_author' => $blocked_id,
			)
		);
		$this->assertSame( $author_id, (int) get_post_field( 'post_author', $course_id ) );

		// The course author can hand the course to another approved instructor.
		wp_update_post(
			array(
				'ID'          => $course_id,
				'post_author' => $other_id,
			)
		);
		$this->assertSame( $other_id, (int) get_post_field( 'post_author', $course_id ) );

		// Former author cannot take the course back.
		wp_set_current_user( $author_id );
		wp_update_post(
			array(
				'ID'          => $course_id,
				'post_author' => $author_id,
			)
		);
		$this->assertSame( $other_id, (int) get_post_field( 'post_author', $course_id ) );

		// Non-admin creating a new course cannot spoof another author.
		wp_set_current_user( $author_id );
		$spoofed_course_id = wp_insert_post(
			array(
				'post_type'   => tutor()->course_post_type,
				'post_title'  => 'Non-admin spoof test',
				'post_status' => 'draft',
				'post_author' => $other_id,
			)
		);
		$this->assertSame( $author_id, (int) get_post_field( 'post_author', $spoofed_course_id ) );

		// Logged-out save (cron, CLI, imports) leaves post_author untouched.
		wp_set_current_user( 0 );
		$cli_course_id = wp_insert_post(
			array(
				'post_type'   => tutor()->course_post_type,
				'post_title'  => 'Logged out save test',
				'post_status' => 'publish',
				'post_author' => $author_id,
			)
		);
		$this->assertSame( $author_id, (int) get_post_field( 'post_author', $cli_course_id ) );

		// Non-course post types are left alone.
		wp_set_current_user( $author_id );
		$post_id = wp_insert_post(
			array(
				'post_type'   => 'post',
				'post_title'  => 'Regular post test',
				'post_status' => 'draft',
				'post_author' => $blocked_id,
			)
		);
		$this->assertSame( $blocked_id, (int) get_post_field( 'post_author', $post_id ) );
	}

	/**
	 * Test that a legacy course keeps its ineligible author when saved.
	 *
	 * @return void
	 */
	public function test_legacy_course_author_is_kept_on_save(): void {
		global $wpdb;

		$admin_id   = $this->create_role_user( 'administrator' );
		$blocked_id = $this->create_role_user( tutor()->instructor_role, 'blocked' );

		wp_set_current_user( $admin_id );

		$course_id = wp_insert_post(
			array(
				'post_type'   => tutor()->course_post_type,
				'post_title'  => 'Legacy author test',
				'post_status' => 'publish',
				'post_author' => $admin_id,
			)
		);

		// Simulate a course saved before the author rule existed.
		$wpdb->update( $wpdb->posts, array( 'post_author' => $blocked_id ), array( 'ID' => $course_id ) );
		clean_post_cache( $course_id );

		wp_update_post(
			array(
				'ID'          => $course_id,
				'post_title'  => 'Legacy author test updated',
				'post_author' => $blocked_id,
			)
		);

		$this->assertSame( $blocked_id, (int) get_post_field( 'post_author', $course_id ) );
	}

	/**
	 * Test access is denied when the ID is not a course.
	 *
	 * @return void
	 */
	public function test_content_access_denied_for_invalid_course(): void {
		wp_set_current_user( $this->create_role_user( 'administrator' ) );

		$this->assertFalse( Course::can_access_course_content( 0 ) );
		$this->assertFalse( Course::can_access_course_content( 99999999 ) );
		$this->assertFalse( Course::can_access_course_content( $this->lesson_id_1 ) );
	}

	/**
	 * Test guest access for each course status, visibility and price type.
	 *
	 * @dataProvider guest_content_access_provider
	 *
	 * @param string $status     Course status.
	 * @param string $is_public  Public course meta value.
	 * @param string $price_type Course price type.
	 * @param bool   $expected   Expected access.
	 *
	 * @return void
	 */
	public function test_guest_content_access( $status, $is_public, $price_type, $expected ): void {
		$course_id = $this->create_access_course( $status, $is_public, $price_type );
		wp_set_current_user( 0 );

		$this->assertSame( $expected, Course::can_access_course_content( $course_id ) );
	}

	/**
	 * Data provider for guest access.
	 *
	 * @return array
	 */
	public function guest_content_access_provider(): array {
		return array(
			'public free course'      => array( 'publish', 'yes', Course::PRICE_TYPE_FREE, true ),
			'public paid course'      => array( 'publish', 'yes', Course::PRICE_TYPE_PAID, false ),
			'non-public free course'  => array( 'publish', 'no', Course::PRICE_TYPE_FREE, false ),
			'public private course'   => array( 'private', 'yes', Course::PRICE_TYPE_FREE, false ),
			'public draft course'     => array( 'draft', 'yes', Course::PRICE_TYPE_FREE, false ),
			'public pending course'   => array( 'pending', 'yes', Course::PRICE_TYPE_FREE, false ),
			'public scheduled course' => array( 'future', 'yes', Course::PRICE_TYPE_FREE, false ),
			'public trashed course'   => array( 'trash', 'yes', Course::PRICE_TYPE_FREE, false ),
		);
	}

	/**
	 * Test a password protected public course needs the correct password.
	 *
	 * @return void
	 */
	public function test_content_access_requires_course_password(): void {
		$course_id = $this->create_access_course( 'publish', 'yes', Course::PRICE_TYPE_FREE, 'secret' );
		$cookie    = 'wp-postpass_' . COOKIEHASH;
		wp_set_current_user( 0 );

		require_once ABSPATH . WPINC . '/class-phpass.php';
		$hasher = new \PasswordHash( 8, true );

		$this->assertFalse( Course::can_access_course_content( $course_id ) );

		try {
			$_COOKIE[ $cookie ] = wp_slash( $hasher->HashPassword( 'wrong' ) );
			$this->assertFalse( Course::can_access_course_content( $course_id ) );

			$_COOKIE[ $cookie ] = wp_slash( $hasher->HashPassword( 'secret' ) );
			$this->assertTrue( Course::can_access_course_content( $course_id ) );
		} finally {
			unset( $_COOKIE[ $cookie ] );
		}
	}

	/**
	 * Test a user who is not enrolled only gets access to a public free course.
	 *
	 * @return void
	 */
	public function test_content_access_for_not_enrolled_user(): void {
		wp_set_current_user( $this->create_role_user( 'subscriber' ) );

		$this->assertTrue( Course::can_access_course_content( $this->create_access_course( 'publish', 'yes' ) ) );
		$this->assertFalse( Course::can_access_course_content( $this->create_access_course( 'publish', 'no' ) ) );
		$this->assertFalse( Course::can_access_course_content( $this->create_access_course( 'private', 'yes' ) ) );
		$this->assertFalse( Course::can_access_course_content( $this->create_access_course( 'publish', 'yes', Course::PRICE_TYPE_PAID ) ) );
	}

	/**
	 * Test a public private course is open to a user who can read private courses.
	 *
	 * @return void
	 */
	public function test_content_access_for_private_course_reader(): void {
		$user_id   = $this->create_role_user( 'subscriber' );
		$post_type = get_post_type_object( tutor()->course_post_type );
		get_userdata( $user_id )->add_cap( $post_type->cap->read_private_posts );
		wp_set_current_user( $user_id );

		$this->assertTrue( Course::can_access_course_content( $this->create_access_course( 'private', 'yes' ) ) );
		$this->assertFalse( Course::can_access_course_content( $this->create_access_course( 'private', 'no' ) ) );
	}

	/**
	 * Test enrolled user access for each course status, price type and password.
	 *
	 * @dataProvider enrolled_content_access_provider
	 *
	 * @param string $status     Course status.
	 * @param string $price_type Course price type.
	 * @param string $password   Course password.
	 * @param bool   $expected   Expected access.
	 *
	 * @return void
	 */
	public function test_enrolled_user_content_access( $status, $price_type, $password, $expected ): void {
		$student_id = $this->create_role_user( 'subscriber' );
		$course_id  = $this->create_access_course( $status, 'no', $price_type, $password );
		$this->enroll_user( $student_id, $course_id );
		wp_set_current_user( $student_id );

		$this->assertSame( $expected, Course::can_access_course_content( $course_id ) );
	}

	/**
	 * Data provider for enrolled user access.
	 *
	 * @return array
	 */
	public function enrolled_content_access_provider(): array {
		return array(
			'published course'          => array( 'publish', Course::PRICE_TYPE_FREE, '', true ),
			'paid course'               => array( 'publish', Course::PRICE_TYPE_PAID, '', true ),
			'private course'            => array( 'private', Course::PRICE_TYPE_FREE, '', true ),
			'password protected course' => array( 'publish', Course::PRICE_TYPE_FREE, 'secret', true ),
			'draft course'              => array( 'draft', Course::PRICE_TYPE_FREE, '', false ),
			'trashed course'            => array( 'trash', Course::PRICE_TYPE_FREE, '', false ),
		);
	}

	/**
	 * Test a pending enrollment does not give access.
	 *
	 * @return void
	 */
	public function test_pending_enrollment_does_not_give_content_access(): void {
		$student_id = $this->create_role_user( 'subscriber' );
		$course_id  = $this->create_access_course( 'publish', 'no' );
		$this->enroll_user( $student_id, $course_id, 'pending' );
		wp_set_current_user( $student_id );

		$this->assertFalse( Course::can_access_course_content( $course_id ) );
	}

	/**
	 * Test admin and the course instructor have access regardless of course status, but other instructors do not.
	 *
	 * @return void
	 */
	public function test_content_access_for_admin_and_course_instructor(): void {
		$admin_id            = $this->create_role_user( 'administrator' );
		$instructor_id       = $this->create_role_user( tutor()->instructor_role, 'approved' );
		$other_instructor_id = $this->create_role_user( tutor()->instructor_role, 'approved' );

		foreach ( array( 'publish', 'private', 'draft' ) as $status ) {
			$course_id = $this->create_access_course( $status, 'no', Course::PRICE_TYPE_PAID );
			add_user_meta( $instructor_id, '_tutor_instructor_course_id', $course_id );

			$this->assertTrue( Course::can_access_course_content( $course_id, $admin_id ), "Admin: {$status}" );
			$this->assertTrue( Course::can_access_course_content( $course_id, $instructor_id ), "Course instructor: {$status}" );
			$this->assertFalse( Course::can_access_course_content( $course_id, $other_instructor_id ), "Other instructor: {$status}" );
		}
	}

	/**
	 * Test admin and the course instructor follow the student rules when $allow_ia is false.
	 *
	 * @return void
	 */
	public function test_content_access_without_admin_and_instructor_bypass(): void {
		$closed_course_id = $this->create_access_course( 'publish', 'no' );
		$public_course_id = $this->create_access_course( 'publish', 'yes' );
		$draft_course_id  = $this->create_access_course( 'draft', 'yes' );
		$admin_id         = $this->create_role_user( 'administrator' );
		$instructor_id    = $this->create_role_user( tutor()->instructor_role, 'approved' );

		foreach ( array( $closed_course_id, $public_course_id, $draft_course_id ) as $course_id ) {
			add_user_meta( $instructor_id, '_tutor_instructor_course_id', $course_id );
		}

		foreach ( array( $admin_id, $instructor_id ) as $user_id ) {
			$this->assertFalse( Course::can_access_course_content( $closed_course_id, $user_id, false ) );
			$this->assertTrue( Course::can_access_course_content( $public_course_id, $user_id, false ) );
			$this->assertFalse( Course::can_access_course_content( $draft_course_id, $user_id, false ) );
		}

		$enrolled_course_id = $this->create_access_course( 'publish', 'no' );
		$this->enroll_user( $admin_id, $enrolled_course_id );
		$this->assertTrue( Course::can_access_course_content( $enrolled_course_id, $admin_id, false ) );
	}

	/**
	 * Create a course for the content access tests.
	 *
	 * @param string $status     Course status.
	 * @param string $is_public  Public course meta value.
	 * @param string $price_type Course price type.
	 * @param string $password   Course password.
	 *
	 * @return int
	 */
	private function create_access_course( $status, $is_public, $price_type = Course::PRICE_TYPE_FREE, $password = '' ) {
		$args = array(
			'post_type'     => tutor()->course_post_type,
			'post_status'   => $status,
			'post_password' => $password,
			'post_author'   => $this->create_role_user( 'administrator' ),
		);

		if ( 'future' === $status ) {
			$args['post_date'] = gmdate( 'Y-m-d H:i:s', time() + WEEK_IN_SECONDS );
		}

		// Tutor makes the logged-in user the author on save, and an author can always read the course.
		$current_user_id = get_current_user_id();
		wp_set_current_user( 0 );
		$course_id = (int) self::factory()->post->create( $args );
		wp_set_current_user( $current_user_id );

		update_post_meta( $course_id, '_tutor_is_public_course', $is_public );
		update_post_meta( $course_id, Course::COURSE_PRICE_TYPE_META, $price_type );

		return $course_id;
	}

	/**
	 * Enroll a user in a course.
	 *
	 * @param int    $user_id   User ID.
	 * @param int    $course_id Course ID.
	 * @param string $status    Enrollment status.
	 *
	 * @return void
	 */
	private function enroll_user( $user_id, $course_id, $status = 'completed' ) {
		self::factory()->post->create(
			array(
				'post_type'   => tutor()->enrollment_post_type,
				'post_status' => $status,
				'post_author' => $user_id,
				'post_parent' => $course_id,
			)
		);
	}

	/**
	 * Create a user with the given role and instructor status.
	 *
	 * @param string      $role   User role.
	 * @param string|null $status Instructor status.
	 *
	 * @return int
	 */
	private function create_role_user( $role, $status = null ) {
		$user_id = (int) self::factory()->user->create( array( 'role' => $role ) );

		if ( null !== $status ) {
			update_user_meta( $user_id, '_tutor_instructor_status', $status );
			update_user_meta( $user_id, '_is_tutor_instructor', time() );
		}

		return $user_id;
	}
}
