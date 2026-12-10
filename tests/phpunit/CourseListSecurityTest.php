<?php
/**
 * Course list AJAX security tests.
 *
 * @package TutorTest
 * @since 4.3.0
 */

namespace TutorTest;

use WP_UnitTestCase;
use TUTOR\Course_List;

/**
 * Regression tests for course list bulk action, status change and delete handlers.
 */
class CourseListSecurityTest extends WP_UnitTestCase {

	/**
	 * Admin user ID.
	 *
	 * @var int
	 */
	protected $admin_id;

	/**
	 * Main instructor user ID.
	 *
	 * @var int
	 */
	protected $instructor_a;

	/**
	 * Other instructor user ID.
	 *
	 * @var int
	 */
	protected $instructor_b;

	/**
	 * Student user ID.
	 *
	 * @var int
	 */
	protected $student_id;

	/**
	 * Course list instance.
	 *
	 * @var Course_List
	 */
	protected $course_list;

	/**
	 * Hook call log.
	 *
	 * @var array
	 */
	protected $hook_calls = array();

	/**
	 * Set up fixtures.
	 *
	 * @return void
	 */
	public function setUp(): void {
		parent::setUp();

		$this->course_list  = new Course_List();
		$this->admin_id     = $this->factory()->user->create( array( 'role' => 'administrator' ) );
		$this->instructor_a = $this->create_instructor();
		$this->instructor_b = $this->create_instructor();
		$this->student_id   = $this->factory()->user->create( array( 'role' => 'subscriber' ) );
		$this->hook_calls   = array();

		$this->set_tutor_option( 'instructor_can_publish_course', false );
		$this->set_tutor_option( 'instructor_can_delete_course', false );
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
	 * Create an approved instructor.
	 *
	 * @return int
	 */
	private function create_instructor(): int {
		$user_id = $this->factory()->user->create( array( 'role' => tutor()->instructor_role ) );
		update_user_meta( $user_id, '_is_tutor_instructor', time() );
		update_user_meta( $user_id, '_tutor_instructor_status', 'approved' );
		return $user_id;
	}

	/**
	 * Create a course.
	 *
	 * @param int    $author_id author id.
	 * @param string $status    post status.
	 *
	 * @return int
	 */
	private function create_course( int $author_id, string $status = 'publish' ): int {
		return $this->factory()->post->create(
			array(
				'post_type'   => tutor()->course_post_type,
				'post_author' => $author_id,
				'post_status' => $status,
			)
		);
	}

	/**
	 * Set tutor option.
	 *
	 * @param string $key     option key.
	 * @param bool   $enabled enabled or not.
	 *
	 * @return void
	 */
	private function set_tutor_option( string $key, bool $enabled ) {
		$options         = (array) maybe_unserialize( get_option( 'tutor_option' ) );
		$options[ $key ] = $enabled ? 'on' : 'off';
		update_option( 'tutor_option', $options );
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
	 * Main instructor can not move a course to auto-draft (cron purges it).
	 *
	 * @return void
	 */
	public function test_instructor_cannot_set_auto_draft_status() {
		$course_id = $this->create_course( $this->instructor_a );
		wp_set_current_user( $this->instructor_a );

		$response = $this->call_ajax(
			array( $this->course_list, 'tutor_change_course_status' ),
			array(
				'id'     => $course_id,
				'status' => 'auto-draft',
			)
		);
		$this->assertFalse( $response['success'] );

		$response = $this->call_ajax(
			array( $this->course_list, 'course_list_bulk_action' ),
			array(
				'bulk-action' => 'auto-draft',
				'bulk-ids'    => (string) $course_id,
			)
		);
		$this->assertFalse( $response['success'] );
		$this->assertSame( 'publish', get_post_status( $course_id ) );
	}

	/**
	 * Private status needs the publish permission for instructors.
	 *
	 * @return void
	 */
	public function test_instructor_private_status_follows_publish_setting() {
		$course_id = $this->create_course( $this->instructor_a, 'draft' );
		wp_set_current_user( $this->instructor_a );

		$response = $this->call_ajax(
			array( $this->course_list, 'tutor_change_course_status' ),
			array(
				'id'     => $course_id,
				'status' => 'private',
			)
		);
		$this->assertFalse( $response['success'] );
		$this->assertSame( 'draft', get_post_status( $course_id ) );

		$response = $this->call_ajax(
			array( $this->course_list, 'course_list_bulk_action' ),
			array(
				'bulk-action' => 'private',
				'bulk-ids'    => (string) $course_id,
			)
		);
		$this->assertFalse( $response['success'] );
		$this->assertSame( 'draft', get_post_status( $course_id ) );

		$this->set_tutor_option( 'instructor_can_publish_course', true );
		$response = $this->call_ajax(
			array( $this->course_list, 'tutor_change_course_status' ),
			array(
				'id'     => $course_id,
				'status' => 'private',
			)
		);
		$this->assertTrue( $response['success'] );
		$this->assertSame( 'private', get_post_status( $course_id ) );
	}

	/**
	 * Instructor still can move own course between draft and pending.
	 *
	 * @return void
	 */
	public function test_instructor_can_change_own_course_to_draft_and_pending() {
		$course_id = $this->create_course( $this->instructor_a );
		wp_set_current_user( $this->instructor_a );

		foreach ( array( 'pending', 'draft' ) as $status ) {
			$response = $this->call_ajax(
				array( $this->course_list, 'tutor_change_course_status' ),
				array(
					'id'     => $course_id,
					'status' => $status,
				)
			);
			$this->assertTrue( $response['success'] );
			$this->assertSame( $status, get_post_status( $course_id ) );
		}
	}

	/**
	 * Admin can still set any listed status.
	 *
	 * @return void
	 */
	public function test_admin_can_change_course_status() {
		$course_id = $this->create_course( $this->instructor_a, 'draft' );
		wp_set_current_user( $this->admin_id );

		foreach ( array( 'publish', 'private', 'pending', 'draft' ) as $status ) {
			$response = $this->call_ajax(
				array( $this->course_list, 'tutor_change_course_status' ),
				array(
					'id'     => $course_id,
					'status' => $status,
				)
			);
			$this->assertTrue( $response['success'] );
			$this->assertSame( $status, get_post_status( $course_id ) );
		}
	}

	/**
	 * Users without course capability are rejected before any processing.
	 *
	 * @return void
	 */
	public function test_student_is_rejected_by_capability_gate() {
		$course_id = $this->create_course( $this->instructor_a );
		wp_set_current_user( $this->student_id );

		add_action(
			'before_tutor_course_bulk_action_update',
			function () {
				$this->hook_calls[] = 'update';
			}
		);

		$handlers = array(
			array(
				array( $this->course_list, 'course_list_bulk_action' ),
				array(
					'bulk-action' => 'draft',
					'bulk-ids'    => (string) $course_id,
				),
			),
			array(
				array( $this->course_list, 'tutor_change_course_status' ),
				array(
					'id'     => $course_id,
					'status' => 'draft',
				),
			),
			array(
				array( $this->course_list, 'tutor_course_delete' ),
				array( 'id' => $course_id ),
			),
		);

		foreach ( $handlers as $handler ) {
			$response = $this->call_ajax( $handler[0], $handler[1] );
			$this->assertNotEmpty( $response );
			$this->assertArrayNotHasKey( 'success', $response, 'Request must stop at the capability gate' );
			$this->assertSame( \Tutor\Helpers\HttpHelper::STATUS_UNAUTHORIZED, $response['status_code'] );
		}

		$this->assertSame( 'publish', get_post_status( $course_id ) );
		$this->assertEmpty( $this->hook_calls );
	}

	/**
	 * Unknown bulk action is rejected.
	 *
	 * @return void
	 */
	public function test_bulk_action_rejects_unknown_action() {
		$course_id = $this->create_course( $this->instructor_a );
		wp_set_current_user( $this->admin_id );

		$response = $this->call_ajax(
			array( $this->course_list, 'course_list_bulk_action' ),
			array(
				'bulk-action' => 'inherit',
				'bulk-ids'    => (string) $course_id,
			)
		);

		$this->assertFalse( $response['success'] );
		$this->assertSame( 'publish', get_post_status( $course_id ) );
	}

	/**
	 * Before hooks receive only ids the user is allowed to act on.
	 *
	 * @return void
	 */
	public function test_bulk_hooks_receive_only_permitted_ids() {
		$own_course   = $this->create_course( $this->instructor_a );
		$other_course = $this->create_course( $this->instructor_b );
		wp_set_current_user( $this->instructor_a );

		add_action(
			'before_tutor_course_bulk_action_update',
			function ( $action, $bulk_ids ) {
				$this->hook_calls[] = $bulk_ids;
			},
			10,
			2
		);

		$response = $this->call_ajax(
			array( $this->course_list, 'course_list_bulk_action' ),
			array(
				'bulk-action' => 'draft',
				'bulk-ids'    => $own_course . ',' . $other_course,
			)
		);

		$this->assertTrue( $response['success'] );
		$this->assertSame( array( (string) $own_course ), $this->hook_calls );
		$this->assertSame( 'draft', get_post_status( $own_course ) );
		$this->assertSame( 'publish', get_post_status( $other_course ) );
	}

	/**
	 * Bulk action on only foreign courses fails and fires no hook.
	 *
	 * @return void
	 */
	public function test_bulk_action_on_foreign_courses_fires_no_hook() {
		$other_course = $this->create_course( $this->instructor_b );
		$this->set_tutor_option( 'instructor_can_delete_course', true );
		wp_set_current_user( $this->instructor_a );

		add_action(
			'before_tutor_course_bulk_action_delete',
			function () {
				$this->hook_calls[] = 'delete';
			}
		);

		$response = $this->call_ajax(
			array( $this->course_list, 'course_list_bulk_action' ),
			array(
				'bulk-action' => 'delete',
				'bulk-ids'    => (string) $other_course,
			)
		);

		$this->assertFalse( $response['success'] );
		$this->assertEmpty( $this->hook_calls );
		$this->assertSame( 'publish', get_post_status( $other_course ) );
	}

	/**
	 * Admin bulk delete trashes live courses and only purges trashed ones.
	 *
	 * @return void
	 */
	public function test_admin_bulk_delete_only_purges_trashed_courses() {
		$live_course    = $this->create_course( $this->instructor_a );
		$trashed_course = $this->create_course( $this->instructor_a, 'trash' );
		wp_set_current_user( $this->admin_id );

		$response = $this->call_ajax(
			array( $this->course_list, 'course_list_bulk_action' ),
			array(
				'bulk-action' => 'delete',
				'bulk-ids'    => $live_course . ',' . $trashed_course,
			)
		);

		$this->assertTrue( $response['success'] );
		$this->assertSame( 'trash', get_post_status( $live_course ), 'Live course must be trashed, not purged' );
		$this->assertNull( get_post( $trashed_course ), 'Trashed course must be permanently deleted' );
	}

	/**
	 * Single delete behaviour is unchanged: trash first, then purge.
	 *
	 * @return void
	 */
	public function test_admin_single_delete_trash_then_purge() {
		$course_id = $this->create_course( $this->instructor_a );
		wp_set_current_user( $this->admin_id );

		$response = $this->call_ajax( array( $this->course_list, 'tutor_course_delete' ), array( 'id' => $course_id ) );
		$this->assertTrue( $response['success'] );
		$this->assertSame( 'trash', get_post_status( $course_id ) );

		$response = $this->call_ajax( array( $this->course_list, 'tutor_course_delete' ), array( 'id' => $course_id ) );
		$this->assertTrue( $response['success'] );
		$this->assertNull( get_post( $course_id ) );
	}

	/**
	 * Instructor delete follows the delete setting and ownership.
	 *
	 * @return void
	 */
	public function test_instructor_delete_respects_setting_and_ownership() {
		$own_course   = $this->create_course( $this->instructor_a );
		$other_course = $this->create_course( $this->instructor_b );
		wp_set_current_user( $this->instructor_a );

		$response = $this->call_ajax( array( $this->course_list, 'tutor_course_delete' ), array( 'id' => $own_course ) );
		$this->assertFalse( $response['success'] );
		$this->assertSame( 'publish', get_post_status( $own_course ) );

		$this->set_tutor_option( 'instructor_can_delete_course', true );

		$response = $this->call_ajax( array( $this->course_list, 'tutor_course_delete' ), array( 'id' => $other_course ) );
		$this->assertFalse( $response['success'] );
		$this->assertSame( 'publish', get_post_status( $other_course ) );

		$response = $this->call_ajax( array( $this->course_list, 'tutor_course_delete' ), array( 'id' => $own_course ) );
		$this->assertTrue( $response['success'] );
		$this->assertSame( 'trash', get_post_status( $own_course ) );
	}

	/**
	 * Permitted id helper parses, dedupes and filters ids.
	 *
	 * @return void
	 */
	public function test_get_permitted_course_ids() {
		$own_course   = $this->create_course( $this->instructor_a );
		$other_course = $this->create_course( $this->instructor_b );
		wp_set_current_user( $this->instructor_a );

		$ids = Course_List::get_permitted_course_ids( "{$own_course},{$own_course},abc,0,-5,{$other_course}", 'draft' );
		$this->assertSame( array( $own_course ), $ids );

		$this->assertTrue( Course_List::is_valid_bulk_action( 'delete' ) );
		$this->assertTrue( Course_List::is_valid_bulk_action( 'publish' ) );
		$this->assertFalse( Course_List::is_valid_bulk_action( 'auto-draft' ) );
		$this->assertFalse( Course_List::is_valid_bulk_action( 'inherit' ) );

		$this->assertTrue( Course_List::can_set_status( 'draft' ) );
		$this->assertFalse( Course_List::can_set_status( 'private' ) );
		wp_set_current_user( $this->admin_id );
		$this->assertTrue( Course_List::can_set_status( 'private' ) );
	}
}
