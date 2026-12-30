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
		add_filter( 'tutor_allow_course_enrollment', array( $this, 'allow_enrollment_on_paid_order' ), 12, 2 );
	}

	/**
	 * Allow enrollment when an order is paid and the user is an admin.
	 *
	 * @since 4.3.0
	 *
	 * @param bool $can_enroll Whether the user can enroll in the course.
	 * @param int  $course_id  The course id.
	 *
	 * @return bool
	 */
	public function allow_enrollment_on_paid_order( $can_enroll, $course_id ) {
		return User::is_admin() ? true : $can_enroll;
	}
}
