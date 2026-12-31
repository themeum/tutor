<?php
/**
 * MCP resource existence helpers.
 *
 * @package Tutor\Mcp
 * @author  Themeum <support@themeum.com>
 * @link    https://themeum.com
 * @since   4.3.0
 */

namespace Tutor\Mcp\Support;

defined( 'ABSPATH' ) || exit;

/**
 * Shared existence checks for MCP execute handlers.
 *
 * @since 4.3.0
 */
class Resources {

	/**
	 * Confirm a post ID is a Tutor course.
	 *
	 * @since 4.3.0
	 *
	 * @param int $course_id Course ID.
	 * @return true|\WP_Error True when the post is a course, WP_Error otherwise.
	 */
	public static function require_course( int $course_id ) {
		if ( tutor()->course_post_type !== get_post_type( $course_id ) ) {
			return new \WP_Error( 'tutor_mcp_not_found', __( 'Course not found.', 'tutor' ) );
		}

		return true;
	}
}
