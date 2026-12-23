<?php
/**
 * MCP permission helpers and AbilityFactory permission gate factories.
 *
 * Holds MCP-specific gates (allow_write, can_connect) plus Course::check_access
 * equivalents, attachment reuse (can_use_attachment), and reusable permission
 * callbacks (admin, course_editor, content_editor, can_manage,
 * quiz_question_editor, course_list). Course trash uses CourseModel::can_user_delete().
 *
 * @package Tutor\Mcp
 * @author  Themeum <support@themeum.com>
 * @link    https://themeum.com
 * @since   4.3.0
 */

namespace Tutor\Mcp\Support;

defined( 'ABSPATH' ) || exit;

use Tutor\Models\QuizModel;
use Tutor\Mcp\Registrar;
use TUTOR\User;

/**
 * MCP permission helpers.
 *
 * @since 4.3.0
 */
class Permissions {

	/**
	 * Single write gate for Tools → MCP read-only mode.
	 *
	 * Call from execute handlers only. Do not also check is_read_only() in
	 * permission callbacks — those return bool and hide this WP_Error message.
	 *
	 * @since 4.3.0
	 *
	 * @return true|\WP_Error
	 */
	public static function allow_write() {
		if ( Registrar::is_read_only() ) {
			return new \WP_Error( 'tutor_mcp_read_only', __( 'MCP is in read-only mode.', 'tutor' ) );
		}

		return true;
	}

	/**
	 * Whether a user may connect to Tutor MCP (bool only for the adapter).
	 *
	 * Site admins always can. Instructors / co-instructors can when an admin
	 * enables Tools → MCP → Allow instructors. Individual tools still enforce
	 * each user's Tutor capabilities.
	 *
	 * @since 4.3.0
	 *
	 * @param int $user_id User ID (0 = current).
	 * @return bool
	 */
	public static function can_connect( int $user_id = 0 ): bool {
		$user_id = $user_id ? $user_id : get_current_user_id();
		if ( ! $user_id ) {
			return false;
		}

		if ( User::is_admin( $user_id ) ) {
			return true;
		}

		if ( ! Registrar::is_instructor_access_enabled() ) {
			return false;
		}

		return (bool) User::is_instructor( $user_id, true );
	}

	/**
	 * Course edit ownership — same as Course::check_access( $course_id ).
	 *
	 * Rejects empty course_id so admins do not pass on missing IDs
	 * (can_user_edit_course short-circuits true for admins).
	 *
	 * @since 4.3.0
	 *
	 * @param int $course_id Course ID.
	 * @return bool
	 */
	public static function can_edit_course( int $course_id ): bool {
		if ( ! $course_id ) {
			return false;
		}

		return (bool) tutor_utils()->can_user_edit_course( get_current_user_id(), $course_id );
	}

	/**
	 * Whether the current user may use an existing Media Library attachment.
	 *
	 * Uses User::is_admin() (same as other MCP gates), edit_post on the
	 * attachment, or attachment authorship — not manage_options alone.
	 *
	 * @since 4.3.0
	 *
	 * @param int $attachment_id Attachment post ID.
	 * @return bool
	 */
	public static function can_use_attachment( int $attachment_id ): bool {
		if ( ! $attachment_id ) {
			return false;
		}

		if ( User::is_admin() ) {
			return true;
		}

		if ( current_user_can( 'edit_post', $attachment_id ) ) {
			return true;
		}

		return (int) get_post_field( 'post_author', $attachment_id ) === get_current_user_id();
	}

	/**
	 * Instructor-level entry gate — same as Course::check_access() without a course_id.
	 *
	 * List handlers must still scope to owned courses.
	 *
	 * @since 4.3.0
	 *
	 * @return bool
	 */
	public static function can_manage_courses(): bool {
		return User::is_admin() || User::is_instructor();
	}

	/**
	 * Admin-only permission callback for AbilityFactory::tool().
	 *
	 * @since 4.3.0
	 *
	 * @return callable
	 */
	public static function admin(): callable {
		return static function (): bool {
			return User::is_admin();
		};
	}

	/**
	 * Course-editor permission callback for AbilityFactory::tool().
	 *
	 * Reads `$input[ $key ]` and delegates to can_edit_course().
	 *
	 * @since 4.3.0
	 *
	 * @param string $key Input key for the course ID. Default 'course_id'.
	 * @return callable
	 */
	public static function course_editor( string $key = 'course_id' ): callable {
		return static function ( $input = null ) use ( $key ): bool {
			$input = is_array( $input ) ? $input : array();
			return self::can_edit_course( absint( $input[ $key ] ?? 0 ) );
		};
	}

	/**
	 * Content-editor permission callback for AbilityFactory::tool().
	 *
	 * Resolves the parent course from a content post ID, then checks edit access.
	 *
	 * @since 4.3.0
	 *
	 * @param string $type Content type passed to tutor_utils()->get_course_id_by().
	 * @param string $key  Input key for the content ID.
	 * @return callable
	 */
	public static function content_editor( string $type, string $key ): callable {
		return static function ( $input = null ) use ( $type, $key ): bool {
			$input      = is_array( $input ) ? $input : array();
			$content_id = absint( $input[ $key ] ?? 0 );
			if ( ! $content_id ) {
				return false;
			}

			$course_id = (int) tutor_utils()->get_course_id_by( $type, $content_id );
			return self::can_edit_course( $course_id );
		};
	}

	/**
	 * Object-manager permission callback for AbilityFactory::tool().
	 *
	 * Reads `$input[ $key ]` and delegates to tutor_utils()->can_user_manage().
	 * Rejects empty IDs.
	 *
	 * @since 4.3.0
	 *
	 * @param string $type Object type passed to can_user_manage() (e.g. 'attempt', 'qa_question').
	 * @param string $key  Input key for the object ID.
	 * @return callable
	 */
	public static function can_manage( string $type, string $key ): callable {
		return static function ( $input = null ) use ( $type, $key ): bool {
			$input     = is_array( $input ) ? $input : array();
			$object_id = absint( $input[ $key ] ?? 0 );
			return $object_id && tutor_utils()->can_user_manage( $type, $object_id );
		};
	}

	/**
	 * Quiz-question editor permission callback for AbilityFactory::tool().
	 *
	 * Resolves question → quiz → parent course, then checks edit access
	 * (same path as content_editor for quiz).
	 *
	 * @since 4.3.0
	 *
	 * @param string $key Input key for the question ID. Default 'question_id'.
	 * @return callable
	 */
	public static function quiz_question_editor( string $key = 'question_id' ): callable {
		return static function ( $input = null ) use ( $key ): bool {
			$input       = is_array( $input ) ? $input : array();
			$question_id = absint( $input[ $key ] ?? 0 );
			if ( ! $question_id ) {
				return false;
			}

			$question = QuizModel::get_question( $question_id );
			if ( ! $question || empty( $question->quiz_id ) ) {
				return false;
			}

			$course_id = (int) tutor_utils()->get_course_id_by( 'quiz', (int) $question->quiz_id );
			return self::can_edit_course( $course_id );
		};
	}

	/**
	 * Course-list / instructor entry gate for AbilityFactory::tool().
	 *
	 * Requires can_manage_courses(). When `$input[ $key ]` is a non-zero course
	 * ID, also requires can_edit_course() for that course.
	 *
	 * @since 4.3.0
	 *
	 * @param string $key Optional input key for a course ID filter. Default 'course_id'.
	 * @return callable
	 */
	public static function course_list( string $key = 'course_id' ): callable {
		return static function ( $input = null ) use ( $key ): bool {
			if ( ! self::can_manage_courses() ) {
				return false;
			}

			$input     = is_array( $input ) ? $input : array();
			$course_id = absint( $input[ $key ] ?? 0 );
			if ( $course_id ) {
				return self::can_edit_course( $course_id );
			}

			return true;
		};
	}
}
