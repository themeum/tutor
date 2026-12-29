<?php
/**
 * Common filter hooks of the plugin.
 *
 * @package Tutor\Filters
 * @author Themeum <support@themeum.com>
 * @link https://themeum.com
 * @since 4.3.0
 */

namespace TUTOR;

defined( 'ABSPATH' ) || exit;

/**
 * Register plugin wide filter hooks.
 *
 * @since 4.3.0
 */
class Filters {

	/**
	 * Register hooks.
	 *
	 * @since 4.3.0
	 */
	public function __construct() {
		add_filter( 'tutor_allow_course_enrollment', array( $this, 'allow_order_enrollment' ), 20, 4 );
	}

	/**
	 * Allow enrollment when an order is paid.
	 *
	 * @since 4.3.0
	 *
	 * @param bool|\WP_Error $can_enroll whether the user can enroll in the course.
	 * @param int            $course_id  the course id.
	 * @param int            $order_id   the order id, 0 when enrollment is not order based.
	 * @param int            $user_id    the current user id.
	 *
	 * @return bool|\WP_Error
	 */
	public function allow_order_enrollment( $can_enroll, $course_id, $order_id = 0, $user_id = 0 ) {
		return $order_id && User::is_admin( $user_id ) ? true : $can_enroll;
	}
}
