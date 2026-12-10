<?php
/**
 * Course filter security tests.
 *
 * @package TutorTest
 * @since 4.3.0
 */

namespace TutorTest;

use WP_UnitTestCase;
use TUTOR\Course_Filter;

/**
 * Regression tests for the public course filter AJAX endpoint.
 */
class CourseFilterSecurityTest extends WP_UnitTestCase {

	/**
	 * Course filter instance.
	 *
	 * @var Course_Filter
	 */
	protected $course_filter;

	/**
	 * Set up fixtures.
	 *
	 * @return void
	 */
	public function setUp(): void {
		parent::setUp();
		$this->course_filter = new Course_Filter( false );

		$options                     = (array) maybe_unserialize( get_option( 'tutor_option' ) );
		$options['courses_per_page'] = 12;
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
		wp_reset_query(); // phpcs:ignore WordPress.WP.DiscouragedFunctions.wp_reset_query_wp_reset_query -- load_listing() replaces the main query with query_posts().
		parent::tearDown();
	}

	/**
	 * Run the public AJAX listing and capture its JSON response.
	 *
	 * @param array $post POST data.
	 *
	 * @return array|null
	 */
	private function call_listing( array $post ) {
		$_SERVER['REQUEST_METHOD'] = 'POST';
		$_POST                     = $post;
		$_POST[ tutor()->nonce ]   = wp_create_nonce( tutor()->nonce_action );
		$_POST['action']           = 'tutor_course_filter_ajax';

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
			$this->course_filter->load_listing();
		} catch ( \WPDieException $e ) {
			unset( $e );
		}
		$output = ob_get_clean();

		remove_filter( 'wp_die_ajax_handler', $handler_cb );
		remove_filter( 'wp_doing_ajax', '__return_true' );

		return json_decode( $output, true );
	}

	/**
	 * Per page value is bounded.
	 *
	 * @return void
	 */
	public function test_courses_per_page_is_bounded() {
		$this->assertSame( 12, Course_Filter::get_courses_per_page( -1, 12 ) );
		$this->assertSame( 12, Course_Filter::get_courses_per_page( 0, 12 ) );
		$this->assertSame( 12, Course_Filter::get_courses_per_page( 'abc', 12 ) );
		$this->assertSame( 8, Course_Filter::get_courses_per_page( '8', 12 ) );
		$this->assertSame( Course_Filter::MAX_COURSES_PER_PAGE, Course_Filter::get_courses_per_page( 999999, 12 ) );

		// A larger admin default is still honoured.
		$this->assertSame( 150, Course_Filter::get_courses_per_page( 150, 150 ) );

		// Limit is filterable.
		$limit = function () {
			return 20;
		};
		add_filter( 'tutor_course_filter_max_per_page', $limit );
		$this->assertSame( 20, Course_Filter::get_courses_per_page( 50, 12 ) );
		remove_filter( 'tutor_course_filter_max_per_page', $limit );
	}

	/**
	 * Query args never get an unbounded posts_per_page.
	 *
	 * @return void
	 */
	public function test_listing_query_args_bound_posts_per_page() {
		$args = $this->course_filter->load_listing( array( 'course_per_page' => '-1' ), true );
		$this->assertSame( 12, $args['posts_per_page'] );

		$args = $this->course_filter->load_listing( array( 'course_per_page' => '999999' ), true );
		$this->assertSame( Course_Filter::MAX_COURSES_PER_PAGE, $args['posts_per_page'] );

		$args = $this->course_filter->load_listing( array( 'course_per_page' => '6' ), true );
		$this->assertSame( 6, $args['posts_per_page'] );
	}

	/**
	 * Scalar id lists do not cause a fatal error.
	 *
	 * @return void
	 */
	public function test_scalar_id_filters_do_not_fatal() {
		$args = $this->course_filter->load_listing(
			array(
				'tutor-course-filter-post-ids'    => '5',
				'tutor-course-filter-exclude-ids' => '7',
			),
			true
		);

		$this->assertSame( array( 5 ), array_values( $args['post__in'] ) );
		$this->assertSame( array( 7 ), array_values( $args['post__not_in'] ) );
	}

	/**
	 * Template args are allow-listed and typed.
	 *
	 * @return void
	 */
	public function test_prepare_template_args_allow_list() {
		$args = Course_Filter::prepare_template_args(
			array(
				'the_query'         => 'injected',
				'loop_content_only' => '0',
				'template'          => 'x',
				'course_filter'     => 'false',
				'show_pagination'   => 'true',
				'column_per_row'    => '"><script>alert(1)</script>',
				'course_per_page'   => '-1',
				'current_page'      => '-3',
				'supported_filters' => array( 'category' => 'on' ),
			)
		);

		$this->assertArrayNotHasKey( 'the_query', $args );
		$this->assertArrayNotHasKey( 'loop_content_only', $args );
		$this->assertArrayNotHasKey( 'template', $args );
		$this->assertArrayNotHasKey( 'column_per_row', $args, 'Non numeric column value must be dropped' );
		$this->assertFalse( $args['course_filter'] );
		$this->assertTrue( $args['show_pagination'] );
		$this->assertSame( 12, $args['course_per_page'] );
		$this->assertSame( 1, $args['current_page'] );
		$this->assertSame( array( 'category' => 'on' ), $args['supported_filters'] );

		$args = Course_Filter::prepare_template_args( array( 'column_per_row' => '40' ) );
		$this->assertSame( Course_Filter::MAX_COLUMN_PER_ROW, $args['column_per_row'] );

		$args = Course_Filter::prepare_template_args( array( 'column_per_row' => '3' ) );
		$this->assertSame( 3, $args['column_per_row'] );
	}

	/**
	 * Public AJAX listing works and ignores injected template variables.
	 *
	 * @return void
	 */
	public function test_ajax_listing_ignores_injected_template_vars() {
		$course_id = $this->factory()->post->create(
			array(
				'post_type'   => tutor()->course_post_type,
				'post_status' => 'publish',
				'post_title'  => 'Filter Regression Course',
				'post_author' => $this->factory()->user->create( array( 'role' => 'administrator' ) ),
			)
		);

		$response = $this->call_listing(
			array(
				'the_query'                    => 'injected',
				'column_per_row'               => '"><script>alert(1)</script>',
				'course_per_page'              => '-1',
				'tutor-course-filter-post-ids' => (string) $course_id,
			)
		);

		$this->assertTrue( $response['success'] );
		$this->assertStringContainsString( 'Filter Regression Course', $response['data']['html'] );
		$this->assertStringNotContainsString( '<script>alert(1)</script>', $response['data']['html'] );
	}

	/**
	 * Invalid nonce is still rejected.
	 *
	 * @return void
	 */
	public function test_ajax_listing_requires_nonce() {
		$_SERVER['REQUEST_METHOD'] = 'POST';
		$_POST                     = array( tutor()->nonce => 'invalid' );

		add_filter( 'wp_doing_ajax', '__return_true' );
		$handler_cb = function () {
			return function () {
				throw new \WPDieException( 'ajax_die' );
			};
		};
		add_filter( 'wp_die_ajax_handler', $handler_cb );

		ob_start();
		try {
			$this->course_filter->load_listing();
		} catch ( \WPDieException $e ) {
			unset( $e );
		}
		$response = json_decode( ob_get_clean(), true );

		remove_filter( 'wp_die_ajax_handler', $handler_cb );
		remove_filter( 'wp_doing_ajax', '__return_true' );

		$this->assertFalse( $response['success'] );
	}
}
