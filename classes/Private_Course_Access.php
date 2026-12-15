<?php
/**
 * Private Course Access
 *
 * @package  Tutor\Course
 * @author   Themeum <support@themeum.com>
 * @link https://themeum.com
 * @since 1.0.0
 */

namespace TUTOR;

defined( 'ABSPATH' ) || exit;

use Tutor\Cache\TutorCache;
use Tutor\Models\CourseModel;
use Tutor\Models\EnrollmentModel;

/**
 * Register Tutor's post types
 *
 * @since 1.0.0
 */
class Private_Course_Access extends Tutor_Base {

	/**
	 * Register hooks
	 *
	 * @since 1.0.0
	 */
	public function __construct() {
		parent::__construct();

		add_action( 'pre_get_posts', array( $this, 'enable_private_access' ) );
		add_filter( 'post_type_link', array( $this, 'permalink_for_private_course' ), 10, 2 );
	}

	/**
	 * Enable private course access for enrolled students on targeted course queries.
	 *
	 * @param mixed $query WP_Query instance.
	 *
	 * @return void
	 */
	public function enable_private_access( $query = null ) {
		if ( is_admin() || ! is_user_logged_in() || ! $query instanceof \WP_Query ) {
			return;
		}

		$course_post_type = tutor()->course_post_type;
		$post_type        = $query->get( 'post_type' );
		if ( ! empty( $post_type ) && ! in_array( $course_post_type, (array) $post_type, true ) ) {
			return;
		}

		$p_name = ! empty( $query->query['name'] ) ? sanitize_title( $query->query['name'] ) : '';
		$p_id   = absint( $query->get( 'p' ) );

		if ( empty( $p_name ) && ! $p_id ) {
			return;
		}

		global $wpdb;

		if ( $p_id ) {
			$course            = get_post( $p_id );
			$private_course_id = ( $course && $course_post_type === $course->post_type && CourseModel::STATUS_PRIVATE === $course->post_status )
				? (int) $course->ID
				: 0;
		} else {
			// Get data from cache.
			$cache_key = "tutor_private_query_{$course_post_type}_{$p_name}";
			$result    = TutorCache::get( $cache_key );

			if ( false === $result ) {
				$private_query = $wpdb->prepare(
					"SELECT ID, post_parent
						FROM {$wpdb->posts}
						WHERE post_type = %s
							AND post_name = %s
							AND post_status = %s
					",
					$course_post_type,
					$p_name,
					CourseModel::STATUS_PRIVATE
				);
				$result = $wpdb->get_results( $private_query ); //phpcs:ignore
				// Set cache data.
				TutorCache::set( $cache_key, $result );
			}

			$private_course_id = ( is_array( $result ) && isset( $result[0] ) ) ? (int) $result[0]->ID : 0;
		}

		if ( $private_course_id > 0 && EnrollmentModel::is_enrolled( $private_course_id ) ) {
			$query->set( 'post_status', array( 'private', 'publish' ) );
		}
	}

	/**
	 * Make permalink for private course.
	 *
	 * @since 3.0.0
	 *
	 * @param string  $url permalink.
	 * @param \WP_Post $post post object.
	 *
	 * @return string
	 */
	public function permalink_for_private_course( $url, $post ) {
		if ( CourseModel::STATUS_PRIVATE === $post->post_status && $this->course_post_type === $post->post_type ) {
			$url = home_url( $this->course_base_permalink . '/' . $post->post_name );
		}

		return $url;
	}
}
