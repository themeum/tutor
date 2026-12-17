<?php
/**
 * Manage Course List
 *
 * @package Tutor
 * @author Themeum <support@themeum.com>
 * @link https://themeum.com
 * @since 2.0.0
 */

namespace TUTOR;

defined( 'ABSPATH' ) || exit;

use Tutor\Core\Input;
use Tutor\Helpers\QueryHelper;
use Tutor\Models\CourseModel;

/**
 * Course List class
 *
 * @since 2.0.0
 */
class Course_List {

	/**
	 * Admin page slug.
	 *
	 * @since 4.3.0
	 *
	 * @var string
	 */
	const COURSE_LIST_PAGE = 'tutor';

	/**
	 * Trait for utilities
	 */

	use Backend_Page_Trait;

	/**
	 * Bulk Action
	 *
	 * @var bool
	 */
	public $bulk_action = true;

	/**
	 * Constructor
	 *
	 * @return void
	 *
	 * @since 2.0.0
	 */
	public function __construct() {
		/**
		 * Handle bulk action
		 *
		 * @since 2.0.0
		 */
		add_action( 'wp_ajax_tutor_course_list_bulk_action', array( $this, 'course_list_bulk_action' ) );
		/**
		 * Handle ajax request for updating course status
		 *
		 * @since 2.0.0
		 */
		add_action( 'wp_ajax_tutor_change_course_status', array( $this, 'tutor_change_course_status' ) );
		/**
		 * Handle ajax request for delete course
		 *
		 * @since 2.0.0
		 */
		add_action( 'wp_ajax_tutor_course_delete', array( $this, 'tutor_course_delete' ) );
	}

	/**
	 * Page title fallback
	 *
	 * @since 3.5.0
	 *
	 * @param string $name Property name.
	 *
	 * @return string
	 */
	public function __get( $name ) {
		if ( 'page_title' === $name ) {
			return esc_html__( 'Courses', 'tutor' );
		}

		return '';
	}

	/**
	 * Prepare bulk actions that will show on dropdown options
	 *
	 * @since 2.0.0
	 *
	 * @return array
	 */
	public function prepare_bulk_actions(): array {
		$actions = array(
			$this->bulk_action_default(),
			$this->bulk_action_publish(),
			$this->bulk_action_pending(),
			$this->bulk_action_draft(),
		);

		$active_tab = Input::get( 'data', '' );

		if ( CourseModel::STATUS_TRASH === $active_tab ) {
			array_push( $actions, $this->bulk_action_delete() );
		}
		if ( CourseModel::STATUS_TRASH !== $active_tab ) {
			array_push( $actions, $this->bulk_action_trash() );
		}

		if ( ! User::is_admin() ) {
			$can_trash_post = tutor_utils()->get_option( 'instructor_can_delete_course' ) && current_user_can( 'edit_tutor_courses' );
			if ( ! $can_trash_post ) {
				$actions = array_filter( $actions, fn ( $val ) => CourseModel::STATUS_TRASH !== $val['value'] );
			}
		}
		return apply_filters( 'tutor_course_bulk_actions', $actions );
	}

	/**
	 * Available tabs that will visible on the right side of page navbar
	 *
	 * @since 2.0.0
	 *
	 * @param string  $category_slug category slug.
	 * @param integer $course_id course ID.
	 * @param string  $date selected date | optional.
	 * @param string  $search search by user name or email | optional.
	 *
	 * @return array
	 */
	public function tabs_key_value( $category_slug, $course_id, $date, $search ): array {
		$url = apply_filters( 'tutor_data_tab_base_url', get_pagenum_link() );

		$all       = self::count_course( 'all', $category_slug, $course_id, $date, $search );
		$mine      = self::count_course( 'mine', $category_slug, $course_id, $date, $search );
		$published = self::count_course( 'publish', $category_slug, $course_id, $date, $search );
		$draft     = self::count_course( 'draft', $category_slug, $course_id, $date, $search );
		$pending   = self::count_course( 'pending', $category_slug, $course_id, $date, $search );
		$trash     = self::count_course( 'trash', $category_slug, $course_id, $date, $search );
		$private   = self::count_course( 'private', $category_slug, $course_id, $date, $search );
		$future    = self::count_course( 'future', $category_slug, $course_id, $date, $search );

		$tabs = array(
			array(
				'key'   => '',
				'title' => __( 'All', 'tutor' ),
				'value' => $all,
				'url'   => $url . '&data=all',
			),
			array(
				'key'   => 'mine',
				'title' => __( 'Mine', 'tutor' ),
				'value' => $mine,
				'url'   => $url . '&data=mine',
			),
			array(
				'key'   => 'published',
				'title' => __( 'Published', 'tutor' ),
				'value' => $published,
				'url'   => $url . '&data=published',
			),
			array(
				'key'   => 'draft',
				'title' => __( 'Draft', 'tutor' ),
				'value' => $draft,
				'url'   => $url . '&data=draft',
			),
			array(
				'key'   => 'pending',
				'title' => __( 'Pending', 'tutor' ),
				'value' => $pending,
				'url'   => $url . '&data=pending',
			),
			array(
				'key'   => 'future',
				'title' => __( 'Scheduled', 'tutor' ),
				'value' => $future,
				'url'   => $url . '&data=future',
			),
			array(
				'key'   => 'private',
				'title' => __( 'Private', 'tutor' ),
				'value' => $private,
				'url'   => $url . '&data=private',
			),
			array(
				'key'   => 'trash',
				'title' => __( 'Trash', 'tutor' ),
				'value' => $trash,
				'url'   => $url . '&data=trash',
			),
		);
		if ( ! tutor_utils()->get_option( 'instructor_can_delete_course' ) && ! User::is_admin() ) {
			unset( $tabs[7] );
		}
		return apply_filters( 'tutor_course_tabs', $tabs );
	}

	/**
	 * Count courses by status & filters
	 * Count all | min | published | pending | draft
	 *
	 * @since 2.0.0
	 *
	 * @param string $status | required.
	 * @param string $category_slug course category | optional.
	 * @param string $course_id selected course id | optional.
	 * @param string $date selected date | optional.
	 * @param string $search_term search by user name or email | optional.
	 *
	 * @return int
	 */
	protected static function count_course( string $status, $category_slug = '', $course_id = '', $date = '', $search_term = '' ): int {
		$user_id       = get_current_user_id();
		$status        = sanitize_text_field( $status );
		$course_id     = sanitize_text_field( $course_id );
		$date          = sanitize_text_field( $date );
		$search_term   = sanitize_text_field( $search_term );
		$category_slug = sanitize_text_field( $category_slug );

		$args = array(
			'post_type' => tutor()->course_post_type,
		);

		if ( 'all' === $status || 'mine' === $status ) {
			$args['post_status'] = array( 'publish', 'pending', 'draft', 'private', 'future' );
		} else {
			$args['post_status'] = array( $status );
		}

		// Author query.
		if ( 'mine' === $status || ! User::is_admin() ) {
			$args['author'] = $user_id;
		}

		$date_filter = sanitize_text_field( $date );

		$year  = gmdate( 'Y', strtotime( $date_filter ) );
		$month = gmdate( 'm', strtotime( $date_filter ) );
		$day   = gmdate( 'd', strtotime( $date_filter ) );

		// Add date query.
		if ( '' !== $date_filter ) {
			$args['date_query'] = array(
				array(
					'year'  => $year,
					'month' => $month,
					'day'   => $day,
				),
			);
		}

		if ( '' !== $course_id ) {
			$args['p'] = $course_id;
		}

		// Search filter.
		if ( '' !== $search_term ) {
			$args['s'] = $search_term;
		}

		// Category filter.
		if ( '' !== $category_slug ) {
			$args['tax_query'] = array(
				array(
					'taxonomy' => CourseModel::COURSE_CATEGORY,
					'field'    => 'slug',
					'terms'    => $category_slug,
				),
			);
		}

		$the_query = self::course_list_query( $args, $user_id, $status );

		return ! is_null( $the_query ) && isset( $the_query->found_posts ) ? $the_query->found_posts : $the_query;
	}

	/**
	 * Handle bulk action for course status update | trash | delete
	 *
	 * @since 2.0.0
	 * @since 4.3.0 Capability gate, action allow-list and per-course permission filter
	 *              applied before any hook fires. Permanent delete only for trashed courses.
	 *
	 * @return void
	 */
	public function course_list_bulk_action() {
		tutor_utils()->checking_nonce();
		tutor_utils()->check_current_user_capability( 'edit_tutor_courses' );

		$action   = Input::post( 'bulk-action', '' );
		$bulk_ids = Input::post( 'bulk-ids', '' );

		if ( '' === $action || '' === $bulk_ids ) {
			wp_send_json_error( array( 'message' => __( 'Please select appropriate action', 'tutor' ) ) );
			exit;
		}

		if ( ! self::is_valid_bulk_action( $action ) ) {
			wp_send_json_error( array( 'message' => __( 'Invalid action', 'tutor' ) ) );
			exit;
		}

		$course_ids = self::get_permitted_course_ids( $bulk_ids, $action );
		if ( empty( $course_ids ) ) {
			wp_send_json_error( array( 'message' => tutor_utils()->error_message() ) );
			exit;
		}

		// Hooks receive only the ids the current user is allowed to act on.
		$bulk_ids = implode( ',', $course_ids );

		if ( 'delete' === $action ) {
			// Do action before delete.
			do_action( 'before_tutor_course_bulk_action_delete', $bulk_ids );

			$delete_courses = self::bulk_delete_course( $course_ids );

			do_action( 'after_tutor_course_bulk_action_delete', $bulk_ids );
			$delete_courses ? wp_send_json_success() : wp_send_json_error( array( 'message' => __( 'Could not delete selected courses', 'tutor' ) ) );
			exit;
		}

		/**
		 * Do action before course update
		 *
		 * @param string $action (publish | pending | draft | trash).
		 * @param string $bulk_ids, comma separated permitted course ids.
		 */
		do_action( 'before_tutor_course_bulk_action_update', $action, $bulk_ids );

		$update_status = CourseModel::bulk_update_course_status( $course_ids, $action );

		do_action( 'after_tutor_course_bulk_action_update', $action, $bulk_ids );

		$update_status ? wp_send_json_success() : wp_send_json_error( array( 'message' => __( 'Could not update course status', 'tutor' ) ) );

		exit;
	}

	/**
	 * Handle ajax request for updating course status
	 *
	 * @since 2.0.0
	 * @since 4.3.0 Capability gate, status allow-list and private status rule added.
	 *
	 * @return void
	 */
	public static function tutor_change_course_status() {
		tutor_utils()->checking_nonce();
		tutor_utils()->check_current_user_capability( 'edit_tutor_courses' );

		$status = Input::post( 'status', '' );
		$id     = Input::post( 'id', 0, Input::TYPE_INT );

		if ( ! $id || ! in_array( $status, Course::course_status_list(), true ) || ! self::can_set_status( $status ) ) {
			wp_send_json_error( tutor_utils()->error_message() );
		}

		$updated = CourseModel::update_course_status( $id, $status );

		if ( $updated ) {
			if ( CourseModel::STATUS_TRASH === $status ) {
				wp_send_json_success( __( 'Course trashed successfully', 'tutor' ) );
			}
			wp_send_json_success();
		} else {
			wp_send_json_error( tutor_utils()->error_message() );
		}

		exit;
	}

	/**
	 * Handle ajax request for deleting course
	 *
	 * @since 2.0.0
	 * @since 4.3.0 Capability gate added.
	 *
	 * @return void JSON response
	 */
	public static function tutor_course_delete() {
		tutor_utils()->checking_nonce();
		tutor_utils()->check_current_user_capability( 'edit_tutor_courses' );

		$course_id = Input::post( 'id', 0, Input::TYPE_INT );
		if ( ! $course_id ) {
			wp_send_json_error( __( 'Course delete failed ', 'tutor' ) );
		}

		$delete = CourseModel::delete_course( $course_id, self::should_force_delete( $course_id ) );

		if ( $delete ) {
			wp_send_json_success( __( 'Course has been deleted ', 'tutor' ) );
		} else {
			wp_send_json_error( __( 'Course delete failed ', 'tutor' ) );
		}

		exit;
	}

	/**
	 * Execute bulk delete action
	 *
	 * Admins permanently delete courses that are already in trash,
	 * every other course is moved to trash.
	 *
	 * @since 2.0.0
	 * @since 4.3.0 Permanent delete only applies to trashed courses.
	 *
	 * @param string|array $bulk_ids comma separated ids or array of ids.
	 *
	 * @return bool
	 */
	public static function bulk_delete_course( $bulk_ids ): bool {
		$success_count = 0;
		foreach ( self::parse_course_ids( $bulk_ids ) as $course_id ) {
			if ( CourseModel::delete_course( $course_id, self::should_force_delete( $course_id ) ) ) {
				++$success_count;
			}
		}

		return $success_count > 0;
	}

	/**
	 * Update course status
	 *
	 * @since 2.0.0
	 *
	 * @param string $status for updating course status.
	 * @param string $bulk_ids comma separated ids.
	 *
	 * @return bool
	 */
	public static function update_course_status( string $status, $bulk_ids ): bool {
		return CourseModel::bulk_update_course_status( $bulk_ids, $status );
	}

	/**
	 * Check whether a bulk action is allowed.
	 *
	 * @since 4.3.0
	 *
	 * @param string $action bulk action name.
	 *
	 * @return bool
	 */
	public static function is_valid_bulk_action( string $action ): bool {
		return 'delete' === $action || in_array( $action, Course::course_status_list(), true );
	}

	/**
	 * Check whether the current user may set a course status from the course list.
	 *
	 * A private course is visible to privileged users, so non-admins need the
	 * same permission as publishing to set it.
	 *
	 * @since 4.3.0
	 *
	 * @param string $status target course status.
	 *
	 * @return bool
	 */
	public static function can_set_status( string $status ): bool {
		if ( User::is_admin() || CourseModel::STATUS_PRIVATE !== $status ) {
			return true;
		}

		return (bool) tutor_utils()->get_option( 'instructor_can_publish_course', false );
	}

	/**
	 * Whether a course should be permanently deleted.
	 *
	 * Only admins can permanently delete, and only courses already in trash.
	 *
	 * @since 4.3.0
	 *
	 * @param int $course_id course id.
	 *
	 * @return bool
	 */
	public static function should_force_delete( int $course_id ): bool {
		return User::is_admin() && CourseModel::STATUS_TRASH === get_post_status( $course_id );
	}

	/**
	 * Parse comma separated or array course ids into unique positive integers.
	 *
	 * @since 4.3.0
	 *
	 * @param string|array $bulk_ids course ids.
	 *
	 * @return int[]
	 */
	private static function parse_course_ids( $bulk_ids ): array {
		if ( is_string( $bulk_ids ) ) {
			$bulk_ids = explode( ',', $bulk_ids );
		}

		if ( ! is_array( $bulk_ids ) ) {
			return array();
		}

		return array_values( array_unique( array_filter( array_map( 'absint', $bulk_ids ) ) ) );
	}

	/**
	 * Keep only the course ids the current user is allowed to apply an action on.
	 *
	 * @since 4.3.0
	 *
	 * @param string|array $bulk_ids course ids.
	 * @param string       $action   bulk action (delete or a course status).
	 *
	 * @return int[]
	 */
	public static function get_permitted_course_ids( $bulk_ids, string $action ): array {
		$permitted = array();
		foreach ( self::parse_course_ids( $bulk_ids ) as $course_id ) {
			$is_allowed = 'delete' === $action
				? CourseModel::can_user_delete( $course_id, self::should_force_delete( $course_id ) )
				: self::can_set_status( $action ) && CourseModel::can_user_update_status( $course_id, $action );

			if ( $is_allowed ) {
				$permitted[] = $course_id;
			}
		}

		return $permitted;
	}

	/**
	 * Check course is public or not
	 *
	 * @since 1.0.0
	 *
	 * @param integer $course_id  course id to check with.
	 *
	 * @return boolean  true if public otherwise false.
	 */
	public static function is_public( int $course_id ): bool {
		$is_public = get_post_meta( $course_id, '_tutor_is_public_course', true );
		return 'yes' === $is_public ? true : false;
	}

	/**
	 * Query for obtaining course list.
	 *
	 * @since 3.4.0
	 *
	 * @param array  $args the query args.
	 * @param int    $user_id the user id.
	 * @param string $status the post status.
	 * @param bool   $all_post_types should keep all post types.
	 *
	 * @return \WP_Query
	 */
	public static function course_list_query( $args, $user_id, $status, $all_post_types = false ) {

		$course_list_query = new \WP_Query( apply_filters( 'tutor_admin_course_list', $args, $user_id, $status, $all_post_types ) );
		return $course_list_query;
	}
}
