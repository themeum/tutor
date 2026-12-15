<?php
/**
 * Manage Instructor List
 *
 * @package Tutor
 * @author Themeum <support@themeum.com>
 * @link https://themeum.com
 * @since 1.0.0
 */

namespace TUTOR;

defined( 'ABSPATH' ) || exit;

use TUTOR\Students_List;
use TUTOR\Backend_Page_Trait;
use Tutor\Cache\TutorCache;
use Tutor\Core\Input;
use Tutor\Helpers\QueryHelper;
use Tutor\Helpers\UserMetaHelper;

/**
 * Instructors_List class
 *
 * @since 1.0.0
 */
class Instructors_List {

	const INSTRUCTOR_LIST_PAGE       = 'tutor-instructors';
	const INSTRUCTOR_LIST_CACHE_KEY  = 'tutor-instructors-list';
	const INSTRUCTOR_COUNT_CACHE_KEY = 'tutor-instructors-count';

	/**
	 * Base user meta key that stores the instructor status.
	 *
	 * On multisite the key is prefixed with the blog prefix so that the
	 * status is stored per site (see get_status_meta_key()).
	 *
	 * @since 4.3.0
	 */
	const INSTRUCTOR_STATUS_META_KEY = '_tutor_instructor_status';

	const STATUS_APPROVED = 'approved';
	const STATUS_PENDING  = 'pending';
	const STATUS_BLOCKED  = 'blocked';

	/**
	 * Trait for utilities
	 *
	 * @var $page_title
	 */

	use Backend_Page_Trait;

	/**
	 * Bulk Action
	 *
	 * @var $bulk_action
	 */
	public $bulk_action = true;

	/**
	 * Constructor
	 *
	 * @since 1.0.0
	 * @return void
	 */
	public function __construct() {
		/**
		 * Handle bulk action
		 *
		 * @since 2.0.0
		 */
		add_action( 'wp_ajax_tutor_instructor_bulk_action', array( $this, 'instructor_bulk_action' ) );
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
			return esc_html__( 'Instructor', 'tutor' );
		}
	}

	/**
	 * Get the user meta key used to store instructor status.
	 *
	 * Thin wrapper around UserMetaHelper::key(): the legacy key on a single
	 * site, `{blog_prefix}_tutor_instructor_status` on multisite.
	 *
	 * @since 4.3.0
	 *
	 * @param int|null $blog_id Optional blog ID. Defaults to the current blog.
	 *
	 * @return string
	 */
	public static function get_status_meta_key( $blog_id = null ): string {
		return UserMetaHelper::key( self::INSTRUCTOR_STATUS_META_KEY, $blog_id );
	}

	/**
	 * Available tabs that will visible on the right side of page navbar
	 *
	 * @since 2.0.0
	 *
	 * @param string $search instructor search | optional.
	 * @param string $course_id course id that belong to instructor | optional.
	 * @param string $date user registered date | optional.
	 *
	 * @return array
	 */
	public function tabs_key_value( $search = '', $course_id = '', $date = '' ): array {
		$url     = apply_filters( 'tutor_data_tab_base_url', get_pagenum_link() );
		$approve = self::count_total_instructors( array( 'approved' ), $search, $course_id, $date, 'approved' );
		$pending = self::count_total_instructors( array( 'pending' ), $search, $course_id, $date, 'pending' );
		$blocked = self::count_total_instructors( array( 'blocked' ), $search, $course_id, $date, 'blocked' );

		$tabs = array(
			array(
				'key'   => '',
				'title' => __( 'All', 'tutor' ),
				'value' => $approve + $pending + $blocked,
				'url'   => $url . '&data=all',
			),
			array(
				'key'   => 'approved',
				'title' => __( 'Approve', 'tutor' ),
				'value' => $approve,
				'url'   => $url . '&data=approved',
			),
			array(
				'key'   => 'pending',
				'title' => __( 'Pending', 'tutor' ),
				'value' => $pending,
				'url'   => $url . '&data=pending',
			),
			array(
				'key'   => 'blocked',
				'title' => __( 'Block', 'tutor' ),
				'value' => $blocked,
				'url'   => $url . '&data=blocked',
			),
		);
		return $tabs;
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
			$this->bulk_action_approved(),
			$this->bulk_action_pending(),
			$this->bulk_action_blocked(),
		);
		return $actions;
	}

	/**
	 * Handle bulk action for instructor delete
	 *
	 * @since 2.0.0
	 * @since 4.3.0 On multisite, "delete" removes the user from the current
	 *              site only instead of deleting the account network-wide.
	 *
	 * @return string JSON response.
	 */
	public function instructor_bulk_action() {
		tutor_utils()->checking_nonce();

		// Check if user is privileged.
		if ( ! current_user_can( 'administrator' ) ) {
			wp_send_json_error( tutor_utils()->error_message() );
		}

		$action   = Input::post( 'bulk-action', '' );
		$bulk_ids = Input::post( 'bulk-ids', '' );

		Input::has( 'bulkIds' ) ? $bulk_ids = Input::post( 'bulkIds' ) : 0;

		if ( '' === $action || '' === $bulk_ids ) {
			return wp_send_json_error();
		}
		if ( 'delete' === $action ) {
			$ids = self::filter_ids_for_current_blog( array_map( 'intval', explode( ',', $bulk_ids ) ) );
			if ( empty( $ids ) ) {
				return wp_send_json_error();
			}

			$filtered_bulk_ids = implode( ',', $ids );
			do_action( 'tutor_before_instructor_delete', $filtered_bulk_ids );
			if ( is_multisite() ) {
				// Do not delete a network-wide account, only detach it from this site.
				$response = self::remove_instructors_from_current_blog( $ids );
			} else {
				// Delete user from student_list class.
				$response = Students_List::delete_students( $filtered_bulk_ids );
			}
			do_action( 'tutor_after_instructor_delete', $filtered_bulk_ids );
		} else {
			do_action( 'tutor_before_instructor_update', $bulk_ids );
			$response = self::update_instructors( $action, $bulk_ids );
			do_action( 'tutor_after_instructor_update', $bulk_ids );
		}

		$message = __( 'Instructor status updated', 'tutor' );

		return true === $response ? wp_send_json_success( array( 'message' => $message ) ) : wp_send_json_error();
	}

	/**
	 * Remove instructors from the current site (multisite only).
	 *
	 * The user account stays on the network and on any other sites it belongs
	 * to. The site-specific instructor status is cleaned up.
	 *
	 * @since 4.3.0
	 *
	 * @param int[] $user_ids User IDs.
	 *
	 * @return bool True if at least one user was removed and none failed.
	 */
	private static function remove_instructors_from_current_blog( array $user_ids ): bool {
		$blog_id    = get_current_blog_id();
		$current_id = get_current_user_id();
		$removed    = 0;
		$failed     = 0;

		foreach ( $user_ids as $user_id ) {
			$user_id = (int) $user_id;

			// Never let an admin remove themselves through bulk action.
			if ( $user_id === $current_id ) {
				continue;
			}

			$result = remove_user_from_blog( $user_id, $blog_id );
			if ( is_wp_error( $result ) ) {
				++$failed;
				continue;
			}

			// Clean up this site's instructor data only; other sites keep theirs.
			foreach ( array( self::INSTRUCTOR_STATUS_META_KEY, '_is_tutor_instructor', '_tutor_instructor_approved' ) as $meta_key ) {
				UserMetaHelper::delete( $user_id, UserMetaHelper::key( $meta_key, $blog_id ) );
			}
			++$removed;
		}

		return $removed > 0 && 0 === $failed;
	}

	/**
	 * Filter user IDs to members of the current blog on multisite.
	 *
	 * @since 4.3.0
	 *
	 * @param int[] $user_ids User IDs.
	 *
	 * @return int[]
	 */
	private static function filter_ids_for_current_blog( array $user_ids ): array {
		$user_ids = array_values( array_filter( array_map( 'intval', $user_ids ) ) );
		if ( ! is_multisite() || empty( $user_ids ) ) {
			return $user_ids;
		}

		$blog_id = get_current_blog_id();
		return array_values(
			array_filter(
				$user_ids,
				static function ( int $user_id ) use ( $blog_id ): bool {
					return is_user_member_of_blog( $user_id, $blog_id );
				}
			)
		);
	}

	/**
	 * Build a multisite capabilities JOIN clause and append its prepared parameter.
	 *
	 * @since 4.3.0
	 *
	 * @param array $params Prepared query parameters (modified in place).
	 *
	 * @return string SQL JOIN clause or empty string on single-site.
	 */
	private static function get_multisite_blog_join( array &$params ): string {
		if ( ! is_multisite() ) {
			return '';
		}

		global $wpdb;
		$params[] = $wpdb->get_blog_prefix() . 'capabilities';
		return "INNER JOIN {$wpdb->usermeta} AS blog_caps
						ON ( user.ID = blog_caps.user_id )
						AND blog_caps.meta_key = %s";
	}

	/**
	 * Execute bulk action for enrollment list ex: complete | cancel
	 *
	 * @since 2.0.0
	 * @since 4.3.0 Uses blog-specific status meta key on multisite.
	 *
	 * @param string $status hold status for updating.
	 * @param string $user_ids comma seperated user ids.
	 *
	 * @return bool
	 */
	public static function update_instructors( $status, $user_ids ): bool {
		global $wpdb;
		$status           = sanitize_text_field( $status );
		$instructor_table = $wpdb->usermeta;

		$ids = self::filter_ids_for_current_blog( array_map( 'intval', explode( ',', $user_ids ) ) );
		if ( empty( $ids ) ) {
			return false;
		}

		$in_clause = QueryHelper::prepare_in_clause( $ids );

		//phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$update = $wpdb->query(
			$wpdb->prepare(
				"UPDATE {$instructor_table} SET meta_value = %s 
				WHERE user_id IN ($in_clause) 
				AND meta_key = %s",
				$status,
				self::get_status_meta_key()
			)
		);
		//phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared

		// Remove role.
		if ( 'pending' === $status || 'blocked' === $status ) {
			foreach ( $ids as $instructor_id ) {
				if ( 'pending' === $status ) {
					self::remove_instructor_role( $instructor_id, $status );
				} else {
					self::instructor_blockage( $instructor_id );
				}
			}
		}
		if ( 'reject' === $status ) {
			foreach ( $ids as $instructor_id ) {
				self::instructor_rejection( $instructor_id );
			}
		}

		if ( 'approved' === $status ) {
			foreach ( $ids as $instructor_id ) {
				self::add_instructor_role( $instructor_id, $status );
			}
		}
		return false === $update ? false : true;
	}

	/**
	 * Get total course.
	 *
	 * @since 1.0.0
	 *
	 * @param object $item item.
	 * @return void
	 */
	public function column_total_course( $item ) {
		global $wpdb;
		$course_post_type = tutor()->course_post_type;

		$total_course = (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT count(ID) from {$wpdb->posts}
			WHERE post_author=%d AND post_type=%s ",
				$item->ID,
				$course_post_type
			)
		);

		echo esc_html( $total_course );
	}

	/**
	 * Initialize instructor_role to a user
	 *
	 * @since 1.0.0
	 * @since 4.3.0 Uses blog-specific status meta key on multisite.
	 *
	 * @param integer $instructor_id | user id that need to add role.
	 * @param string  $status | status that will added with role (approved).
	 *
	 * @return void
	 */
	protected static function add_instructor_role( int $instructor_id, string $status ) {
		$instructor_id = sanitize_text_field( $instructor_id );
		$status        = sanitize_text_field( $status );

		do_action( 'tutor_before_approved_instructor', $instructor_id );

		UserMetaHelper::update( $instructor_id, self::INSTRUCTOR_STATUS_META_KEY, $status );
		UserMetaHelper::update( $instructor_id, '_tutor_instructor_approved', tutor_time() );
		UserMetaHelper::update( $instructor_id, User::INSTRUCTOR_APPROVAL_NOTICE_META, true );

		$instructor = new \WP_User( $instructor_id );
		$instructor->add_role( tutor()->instructor_role );

		// TODO: send E-Mail to this user about instructor approval, should via hook.
		do_action( 'tutor_after_approved_instructor', $instructor_id );
	}

	/**
	 * Initialize instructor_role to a user
	 *
	 * @since 1.0.0
	 * @since 4.3.0 Uses blog-specific status meta key on multisite.
	 *
	 * @param int    $instructor_id | user id that need to add role.
	 * @param string $status | status that will added with role (approved).
	 *
	 * @return void
	 */
	protected static function remove_instructor_role( int $instructor_id, string $status ) {
		$instructor_id = sanitize_text_field( $instructor_id );
		$status        = sanitize_text_field( $status );
		UserMetaHelper::update( $instructor_id, self::INSTRUCTOR_STATUS_META_KEY, $status );
		// Set view as student for blocked and pending instructor.
		UserMetaHelper::update( $instructor_id, User::VIEW_MODE_USER_META, User::VIEW_AS_STUDENT );
		$instructor = new \WP_User( $instructor_id );
		$instructor->remove_role( tutor()->instructor_role );
	}
	/**
	 * Instructor blocking function
	 *
	 * @since 2.5.0
	 *
	 * @param int $instructor_id | user id that need to add role.
	 * @return void
	 */
	protected static function instructor_blockage( int $instructor_id ) {
		$instructor_id = sanitize_text_field( $instructor_id );
		do_action( 'tutor_before_blocked_instructor', $instructor_id );
		self::remove_instructor_role( $instructor_id, 'blocked' );
		do_action( 'tutor_after_blocked_instructor', $instructor_id );
	}
	/**
	 * Instructor rejection function
	 *
	 * @since 2.5.0
	 *
	 * @param int $instructor_id | user id that need to add role.
	 * @return void
	 */
	protected static function instructor_rejection( int $instructor_id ) {
		$instructor_id = sanitize_text_field( $instructor_id );
		do_action( 'tutor_before_rejected_instructor', $instructor_id );

		/**
		 * Removed tutor_instructor role and set `try_again` status
		 * for apply again as instructor with show message to applier in frontend.
		 */
		self::remove_instructor_role( $instructor_id, 'try_again' );
		UserMetaHelper::delete( $instructor_id, '_is_tutor_instructor' );

		do_action( 'tutor_after_rejected_instructor', $instructor_id );
	}

	/**
	 * Get instructors list
	 *
	 * @since 2.1.7
	 * @since 4.3.0 Uses blog-specific status meta key on multisite and the
	 *              cache key now depends on the query arguments.
	 *
	 * @param array  $status instructor status: approved, pending, block.
	 * @param int    $offset offset for pagination.
	 * @param int    $per_page per page limit.
	 * @param string $search search keyword.
	 * @param string $course_id course id.
	 * @param string $date instructor registration date.
	 * @param string $order sorting order.
	 *
	 * @return wpdb::results
	 */
	public static function get_instructors( array $status, $offset, $per_page, $search = '', $course_id = '', $date = '', $order = 'DESC' ) {
		global $wpdb;

		$params        = array( self::get_status_meta_key() );
		$blog_join     = self::get_multisite_blog_join( $params );
		$params[]      = UserMetaHelper::key( '_tutor_instructor_course_id' );
		$search_clause = '%' . $wpdb->esc_like( $search ) . '%';

		$params[] = $search_clause;
		$params[] = $search_clause;

		$course_clause = '';
		if ( '' !== $course_id && 0 !== (int) $course_id ) {
			$course_clause = 'AND umeta.meta_value = %d';
			$params[]      = absint( $course_id );
		}

		$date_clause = '';
		if ( '' !== $date ) {
			$formatted_date = tutor_get_formated_date( 'Y-m-d', $date );
			if ( '' !== $formatted_date ) {
				$date_clause = 'AND DATE(user.user_registered) = CAST(%s AS DATE)';
				$params[]    = $formatted_date;
			}
		}

		$order        = QueryHelper::get_valid_sort_order( $order );
		$order_clause = "ORDER BY user.ID {$order}";

		$status    = array_values( array_filter( array_map( 'sanitize_key', $status ) ) );
		$in_clause = QueryHelper::prepare_in_clause( $status );
		if ( empty( $in_clause ) ) {
			$in_clause = "''";
		}

		$offset   = absint( $offset );
		$per_page = absint( $per_page );
		$params[] = $offset;
		$params[] = $per_page;

		$query = "SELECT
					DISTINCT user.*,
					ins_status.meta_value AS status,
					(
						SELECT
							COUNT(*)
							FROM {$wpdb->posts}
							WHERE post_author = user.ID
								AND post_type = 'courses'
					) total_courses
					FROM {$wpdb->users} AS user
						
					INNER JOIN {$wpdb->usermeta} AS ins_status
						ON ( user.ID = ins_status.user_id )
						AND ins_status.meta_key = %s
					{$blog_join}
					LEFT JOIN {$wpdb->usermeta} AS umeta
						ON umeta.user_id = user.ID
						AND umeta.meta_key = %s
					WHERE ins_status.meta_value IN ($in_clause)
						AND (user.user_email LIKE %s OR user.display_name LIKE %s)
						{$course_clause}
						{$date_clause}
					{$order_clause}
					LIMIT %d, %d;
				";

		$cache_key = self::INSTRUCTOR_LIST_CACHE_KEY . '_' . md5( $query . wp_json_encode( $params ) );
		$result    = TutorCache::get( $cache_key );
		if ( false === $result ) {
			$sql    = $wpdb->prepare( $query, $params );
			$result = $wpdb->get_results( $sql );
			TutorCache::set( $cache_key, $result );
		}

		return $result;
	}

	/**
	 * Count total instructors
	 *
	 * @since 2.1.7
	 * @since 4.3.0 Multisite support added.
	 *
	 * @param array  $status instructor status: approved, pending, block.
	 * @param string $search search keyword.
	 * @param string $course_id course id.
	 * @param string $date instructor registration date.
	 * @param string $unique_cache_key unique key will be append with
	 * self::INSTRUCTOR_COUNT_CACHE_KEY so that multiple count value could be
	 * stored as unique data.
	 *
	 * @return int count value of instructors
	 */
	public static function count_total_instructors( array $status, $search = '', $course_id = '', $date = '', $unique_cache_key = '' ) {
		global $wpdb;

		// Placeholder order must match the order of %s/%d in the SQL below:
		// status meta key -> (multisite join) -> course meta key -> search x2 -> course -> date.
		$params        = array( self::get_status_meta_key() );
		$blog_join     = self::get_multisite_blog_join( $params );
		$params[]      = UserMetaHelper::key( '_tutor_instructor_course_id' );
		$search_clause = '%' . $wpdb->esc_like( $search ) . '%';

		$params[] = $search_clause;
		$params[] = $search_clause;

		$course_clause = '';
		if ( '' !== $course_id && 0 !== (int) $course_id ) {
			$course_clause = 'AND umeta.meta_value = %d';
			$params[]      = absint( $course_id );
		}

		$date_clause = '';
		if ( '' !== $date ) {
			$formatted_date = tutor_get_formated_date( 'Y-m-d', $date );
			if ( '' !== $formatted_date ) {
				$date_clause = 'AND DATE(user.user_registered) = CAST(%s AS DATE)';
				$params[]    = $formatted_date;
			}
		}

		$status    = array_values( array_filter( array_map( 'sanitize_key', $status ) ) );
		$in_clause = QueryHelper::prepare_in_clause( $status );
		if ( empty( $in_clause ) ) {
			$in_clause = "''";
		}

		$query = "SELECT
					COUNT(DISTINCT user.ID)
					FROM {$wpdb->users} AS user
					INNER JOIN {$wpdb->usermeta} AS ins_status
						ON ( user.ID = ins_status.user_id )
						AND ins_status.meta_key = %s
					{$blog_join}
					LEFT JOIN {$wpdb->usermeta} AS umeta
						ON umeta.user_id = user.ID
						AND umeta.meta_key = %s
					WHERE ins_status.meta_value IN ($in_clause)
						AND (user.user_email LIKE %s OR user.display_name LIKE %s)
						{$course_clause}
						{$date_clause}
				";

		$cache_key = self::INSTRUCTOR_COUNT_CACHE_KEY
			. $unique_cache_key
			. '_' . md5( $query . wp_json_encode( $params ) );
		$result    = TutorCache::get( $cache_key );
		if ( false === $result ) {
			TutorCache::set(
				$cache_key,
				//phpcs:disable
				$result = $wpdb->get_var(
					$wpdb->prepare(
						$query,
						$params
					)
				)
				//phpcs:enable
			);
		}
		return $result;
	}
}
