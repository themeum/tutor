<?php
/**
 * Manage Announcements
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
use Tutor\Helpers\UrlHelper;

/**
 * Announcements class
 *
 * @since 2.0.0
 */
class Announcements {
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
	 *
	 * @return void
	 */
	public function __construct() {
		/**
		 * Handle bulk action
		 *
		 * @since 2.0.0
		 */
		add_action( 'wp_ajax_tutor_announcement_bulk_action', array( $this, 'announcement_bulk_action' ) );

		add_filter( 'tutor_learning_area_sub_page_nav_item', array( $this, 'add_subpage_nav_item' ), 10, 2 );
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
			return esc_html__( 'Announcements', 'tutor' );
		}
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
			$this->bulk_action_delete(),
		);
		return $actions;
	}

	/**
	 * Handle bulk action for enrollment cancel | delete
	 *
	 * @since 2.0.0
	 *
	 * @return string JSON response.
	 */
	public function announcement_bulk_action() {
		tutor_utils()->checking_nonce();

		// Check if user is privileged.
		if ( ! User::has_any_role( array( User::ADMIN, User::INSTRUCTOR ) ) ) {
			wp_send_json_error( tutor_utils()->error_message() );
		}

		$action   = Input::post( 'bulk-action', '' );
		$bulk_ids = Input::post( 'bulk-ids', '' );

		if ( 'delete' !== $action || empty( $bulk_ids ) ) {
			wp_send_json_error( tutor_utils()->error_message() );
		}

		// prevent instructor to delete admin announcement.
		$bulk_ids = array_filter(
			array_map( 'absint', explode( ',', $bulk_ids ) ),
			function ( $announcement_id ) {
				return $this->can_manage_announcement( $announcement_id );
			}
		);

		if ( empty( $bulk_ids ) ) {
			wp_send_json_error( tutor_utils()->error_message( 'invalid_req' ) );
		}

		$update = self::delete_announcements( $action, implode( ',', $bulk_ids ) );
		return true === $update ? wp_send_json_success() : wp_send_json_error();
	}

	/**
	 * Execute bulk action for announcements deletion
	 *
	 * @since 2.0.0
	 *
	 * @param string       $action hold action.
	 * @param string|array $bulk_ids comma separated ids or array of ids.
	 *
	 * @return bool
	 */
	public static function delete_announcements( $action, $bulk_ids ): bool {
		$ids       = array_map( 'intval', explode( ',', $bulk_ids ) );
		$in_clause = QueryHelper::prepare_in_clause( $ids );

		if ( 'delete' === $action ) {
			global $wpdb;
			$post_table = $wpdb->posts;
			$delete     = $wpdb->query(
				$wpdb->prepare(
					"DELETE FROM {$post_table} WHERE ID IN ($in_clause)" //phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				)
			);
			return false === $delete ? false : true;
		}

		return false;
	}

	/**
	 * Get announcements based on passed arguments.
	 *
	 * @since 4.0.0
	 *
	 * @param array $args Array of query arguments for retrieving announcements.
	 *
	 * @return \WP_Query
	 */
	public static function get_announcements( array $args = array() ): \WP_Query {
		$default_args = array(
			'post_type'      => tutor()->announcement_post_type,
			'post_status'    => 'publish',
			'posts_per_page' => 10,
			'orderBy'        => 'ID',
			'order'          => 'DESC',
		);

		$args = wp_parse_args( $args, $default_args );

		return new \WP_Query( $args );
	}

	/**
	 * Add Nav Item to tutor subpage.
	 *
	 * @since 4.0.0
	 *
	 * @param array  $nav_items the array of nav items.
	 * @param string $base_url the base url.
	 *
	 * @return array
	 */
	public function add_subpage_nav_item( $nav_items, $base_url ): array {

		$nav_items['announcements'] = array(
			'title'    => __( 'Announcements', 'tutor' ),
			'icon'     => Icon::ANNOUNCEMENT,
			'url'      => UrlHelper::add_query_params( $base_url, array( 'subpage' => 'announcements' ) ),
			'template' => tutor()->path . 'templates/learning-area/subpages/announcements.php',
		);

		return $nav_items;
	}

	/**
	 * Check if the user can manage announcement
	 *
	 * @since 4.2.1
	 * @since 4.3.0 Added optional $course_id to verify the announcement belongs to that course.
	 *
	 * @param int $post_id   Announcement id.
	 * @param int $user_id   Optional user id, default is current user id.
	 * @param int $course_id Optional course id. When provided, the announcement must belong to this course.
	 *
	 * @return bool
	 */
	public static function can_manage_announcement( int $post_id, int $user_id = 0, int $course_id = 0 ): bool {
		if ( ! $post_id ) {
			return false;
		}

		$post = get_post( $post_id );
		if ( ! $post || tutor()->announcement_post_type !== $post->post_type ) {
			return false;
		}

		if ( $course_id && (int) $post->post_parent !== $course_id ) {
			return false;
		}

		return tutor_utils()->can_user_manage( 'announcement', $post_id, $user_id );
	}

	/**
	 * Create or update a course announcement.
	 *
	 * @since 4.3.0
	 *
	 * @param int         $course_id       Course post ID (resolved from $announcement_id when 0 on update).
	 * @param string|null $title           Announcement title (null keeps existing title on update).
	 * @param string|null $content         Announcement content/summary (null keeps existing on update).
	 * @param int         $announcement_id Optional. Announcement post ID for updates. Default 0.
	 * @param bool        $notify          Optional. Whether to fire `tutor_announcements/after/save`. Default true.
	 * @param string      $action_type     Optional. Action type passed to the hook ('create'|'update'). Defaults based on $announcement_id.
	 * @param int         $user_id         Optional. User ID performing the action (defaults to current user).
	 * @return int|\WP_Error Saved announcement post ID on success, WP_Error on failure.
	 */
	public static function save_announcement(
		int $course_id,
		?string $title = null,
		?string $content = null,
		int $announcement_id = 0,
		bool $notify = true,
		?string $action_type = '',
		int $user_id = 0
	) {
		$user_id           = tutor_utils()->get_user_id( $user_id );
		$announcement_post = null;

		if ( $announcement_id > 0 ) {
			if ( ! self::can_manage_announcement( $announcement_id, $user_id, $course_id ) ) {
				return new \WP_Error( 'forbidden', tutor_utils()->error_message() );
			}

			$announcement_post = get_post( $announcement_id );
			if ( ! $course_id ) {
				$course_id = (int) $announcement_post->post_parent;
			}
		}

		if ( ! tutor_utils()->can_user_manage( 'course', $course_id, $user_id ) ) {
			return new \WP_Error( 'forbidden', __( 'Access Denied', 'tutor' ) );
		}

		if ( $course_id > 0 && tutor()->course_post_type !== get_post_type( $course_id ) ) {
			return new \WP_Error( 'not_found', __( 'Course not found.', 'tutor' ) );
		}

		$title   = null !== $title ? sanitize_text_field( $title ) : ( $announcement_post ? (string) $announcement_post->post_title : '' );
		$content = null !== $content ? wp_kses_post( $content ) : ( $announcement_post ? (string) $announcement_post->post_content : '' );

		$errors = array();
		if ( empty( $course_id ) ) {
			$errors['post_parent'] = __( 'Course name required', 'tutor' );
		}
		if ( '' === $title ) {
			$errors['post_title'] = __( 'Announcement title required', 'tutor' );
		}
		if ( '' === $content ) {
			$errors['post_content'] = __( 'Announcement summary required', 'tutor' );
		}

		if ( count( $errors ) > 0 ) {
			return new \WP_Error(
				'validation_failed',
				__( 'All fields required!', 'tutor' ),
				array( 'fields' => $errors )
			);
		}

		$form_data = array(
			'post_type'    => tutor()->announcement_post_type,
			'post_title'   => $title,
			'post_content' => $content,
			'post_parent'  => $course_id,
			'post_status'  => 'publish',
		);

		if ( $announcement_id ) {
			$form_data['ID'] = $announcement_id;
		} else {
			$form_data['post_author'] = $user_id;
		}

		$post_id = wp_insert_post( $form_data, true );
		if ( is_wp_error( $post_id ) ) {
			return $post_id;
		}
		if ( ! $post_id ) {
			return new \WP_Error( 'save_failed', __( 'Something Went Wrong!', 'tutor' ) );
		}

		if ( $notify ) {
			$announcement = get_post( $post_id );
			$hook_action  = '' !== (string) $action_type ? (string) $action_type : ( $announcement_id ? 'update' : 'create' );

			/**
			 * Fires after an announcement is created or updated.
			 *
			 * @since 1.7.9
			 *
			 * @param int      $post_id      Announcement post ID.
			 * @param \WP_Post $announcement Announcement post object.
			 * @param string   $hook_action  create|update.
			 */
			do_action( 'tutor_announcements/after/save', $post_id, $announcement, $hook_action ); // phpcs:ignore WordPress.NamingConventions.ValidHookName.UseUnderscores
		}

		return (int) $post_id;
	}
}
