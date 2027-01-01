<?php
/**
 * Elementor description backup.
 *
 * @package Tutor\Test
 * @since 4.3.0
 */

namespace TutorTest;

use TUTOR\Course;

/**
 * Cover the Elementor description copy and unlink restore.
 */
class ElementorContentBackupTest extends \WP_UnitTestCase {

	/**
	 * Original course description.
	 *
	 * @var string
	 */
	private $original = 'Original course description.';

	/**
	 * Text Elementor writes into post_content.
	 *
	 * @var string
	 */
	private $elementor_text = 'Elementor widget text.';

	/**
	 * Create a course and return its ID.
	 *
	 * @param string $content Post content.
	 *
	 * @return int
	 */
	private function create_course( $content ) {
		return (int) self::factory()->post->create(
			array(
				'post_type'    => tutor()->course_post_type,
				'post_title'   => 'Elementor backup course',
				'post_content' => $content,
				'post_status'  => 'publish',
			)
		);
	}

	/**
	 * Document stub for elementor/document/before_save.
	 *
	 * @param int $course_id Course ID.
	 *
	 * @return object
	 */
	private function document_for( $course_id ) {
		return new ElementorDocumentStub( $course_id );
	}

	/**
	 * Replace post_content without going through the course save hooks.
	 *
	 * @param int    $course_id Course ID.
	 * @param string $content   New content.
	 *
	 * @return void
	 */
	private function set_post_content( $course_id, $content ) {
		global $wpdb;

		$wpdb->update(
			$wpdb->posts,
			array( 'post_content' => $content ),
			array( 'ID' => $course_id )
		);
		clean_post_cache( $course_id );
	}

	/**
	 * Call the unlink handler and capture its JSON response.
	 *
	 * @param int $course_id Course ID.
	 *
	 * @return array|null
	 */
	private function unlink_elementor( $course_id ) {
		$admin_id = (int) self::factory()->user->create( array( 'role' => 'administrator' ) );
		wp_set_current_user( $admin_id );

		$_SERVER['REQUEST_METHOD'] = 'POST';
		$_POST                     = array(
			'course_id' => $course_id,
			'builder'   => 'elementor',
		);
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
			( new Course( false ) )->ajax_unlink_page_builder();
		} catch ( \WPDieException $exception ) {
			unset( $exception );
		}
		$output = ob_get_clean();

		remove_filter( 'wp_die_ajax_handler', $handler_cb );
		remove_filter( 'wp_doing_ajax', '__return_true' );
		wp_set_current_user( 0 );

		return json_decode( $output, true );
	}

	/**
	 * The first save stores the description that is already on the course.
	 *
	 * @return void
	 */
	public function test_first_save_copies_the_description() {
		$course_id = $this->create_course( $this->original );
		update_post_meta( $course_id, '_elementor_edit_mode', 'builder' );

		( new Course( false ) )->backup_course_content_for_elementor( $this->document_for( $course_id ) );

		$this->assertSame(
			$this->original,
			get_post_meta( $course_id, Course::ELEMENTOR_OLD_POST_CONTENT_META, true )
		);
	}

	/**
	 * A later Elementor save must not replace the copy with widget text.
	 *
	 * @return void
	 */
	public function test_later_save_keeps_the_existing_copy() {
		$course_id = $this->create_course( $this->original );
		update_post_meta( $course_id, '_elementor_edit_mode', 'builder' );

		$course = new Course( false );
		$course->backup_course_content_for_elementor( $this->document_for( $course_id ) );

		$this->set_post_content( $course_id, $this->elementor_text );
		$course->backup_course_content_for_elementor( $this->document_for( $course_id ) );

		$this->assertSame(
			$this->original,
			get_post_meta( $course_id, Course::ELEMENTOR_OLD_POST_CONTENT_META, true )
		);
		$this->assertSame( $this->elementor_text, get_post_field( 'post_content', $course_id, 'raw' ) );
	}

	/**
	 * Unlink writes the copy back and then removes it.
	 *
	 * @return void
	 */
	public function test_unlink_restores_and_deletes_the_copy() {
		$course_id = $this->create_course( $this->elementor_text );
		update_post_meta( $course_id, '_elementor_edit_mode', 'builder' );
		update_post_meta( $course_id, Course::ELEMENTOR_OLD_POST_CONTENT_META, $this->original );

		$response = $this->unlink_elementor( $course_id );

		$this->assertSame( 200, $response['status_code'] );
		$this->assertSame( $this->original, $response['data']['post_content'] );
		$this->assertSame( $this->original, get_post_field( 'post_content', $course_id, 'raw' ) );
		$this->assertSame( '', get_post_meta( $course_id, Course::ELEMENTOR_OLD_POST_CONTENT_META, true ) );
		$this->assertSame( '', get_post_meta( $course_id, '_elementor_edit_mode', true ) );
	}

	/**
	 * Unlink only restores the description. Other course meta stays.
	 *
	 * @return void
	 */
	public function test_unlink_leaves_other_course_meta() {
		$course_id = $this->create_course( $this->elementor_text );
		update_post_meta( $course_id, '_elementor_edit_mode', 'builder' );
		update_post_meta( $course_id, Course::ELEMENTOR_OLD_POST_CONTENT_META, $this->original );
		update_post_meta( $course_id, '_tutor_course_level', 'intermediate' );
		update_post_meta( $course_id, '_tutor_course_benefits', 'Live projects' );
		update_post_meta( $course_id, '_elementor_data', '[{"id":"widget"}]' );

		$this->unlink_elementor( $course_id );

		$this->assertSame( 'Elementor backup course', get_post_field( 'post_title', $course_id ) );
		$this->assertSame( 'intermediate', get_post_meta( $course_id, '_tutor_course_level', true ) );
		$this->assertSame( 'Live projects', get_post_meta( $course_id, '_tutor_course_benefits', true ) );
		$this->assertSame( '[{"id":"widget"}]', get_post_meta( $course_id, '_elementor_data', true ) );
	}
}

/**
 * Minimal Elementor document passed to the backup callback.
 */
class ElementorDocumentStub {

	/**
	 * Course ID.
	 *
	 * @var int
	 */
	private $course_id;

	/**
	 * Set the course ID.
	 *
	 * @param int $course_id Course ID.
	 */
	public function __construct( $course_id ) {
		$this->course_id = (int) $course_id;
	}

	/**
	 * Post Elementor is saving.
	 *
	 * @return \WP_Post|null
	 */
	public function get_post() {
		return get_post( $this->course_id );
	}
}
