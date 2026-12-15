<?php
/**
 * Class Student
 *
 * @package Tutor\Student
 * @author Themeum <support@themeum.com>
 * @link https://themeum.com
 * @since 1.0.0
 */

namespace TUTOR;

defined( 'ABSPATH' ) || exit;

use Tutor\Core\Input;
use Tutor\GDPR\Controllers\LegalConsent;

/**
 * Manage students
 *
 * @since 1.0.0
 */
class Student {

	/**
	 * Bagged error messages
	 *
	 * @since 1.0.0
	 *
	 * @var string|string[]
	 */
	protected $error_msgs = '';

	/**
	 * Handle Hooks
	 *
	 * @since 1.0.0
	 */
	public function __construct() {
		add_action( 'template_redirect', array( $this, 'register_student' ) );
		add_filter( 'get_avatar_url', array( $this, 'filter_avatar' ), 10, 3 );
		add_action( 'wp_ajax_tutor_social_profile', array( $this, 'tutor_social_profile' ) );
		add_action( 'wp_ajax_tutor_profile_password_reset', array( $this, 'tutor_reset_password' ) );
		add_action( 'wp_ajax_tutor_update_profile', array( $this, 'update_profile' ) );
	}

	/**
	 * Register new user and mark him as student
	 *
	 * @since 1.0.0
	 *
	 * @return void
	 */
	public function register_student() {
		if ( 'tutor_register_student' !== Input::post( 'tutor_action', '' ) || ! get_option( 'users_can_register', false ) ) {
			// Action must be register, and registration must be enabled in dashboard.
			return;
		}

		// Checking nonce.
		tutor_utils()->checking_nonce();
		$required_fields = apply_filters(
			'tutor_student_registration_required_fields',
			array(
				'first_name'            => __( 'First name field is required', 'tutor' ),
				'last_name'             => __( 'Last name field is required', 'tutor' ),
				'email'                 => __( 'E-Mail field is required', 'tutor' ),
				'user_login'            => __( 'User Name field is required', 'tutor' ),
				'password'              => __( 'Password field is required', 'tutor' ),
				'password_confirmation' => __( 'Password Confirmation field is required', 'tutor' ),
			)
		);

		$validation_errors = array();

		// Registration error push into validation_errors.
		$errors = apply_filters( 'registration_errors', new \WP_Error(), '', '' );
		foreach ( $errors->errors as $key => $value ) {
			$validation_errors[ $key ] = $value[0];
		}

		foreach ( $required_fields as $required_key => $required_value ) {
			if ( empty( Input::post( $required_key, '' ) ) ) {
				$validation_errors[ $required_key ] = $required_value;
			}
		}

		// @since 4.0.0 legal consent added.
		$validate_consent = LegalConsent::validate_consent( LegalConsent::DISPLAY_ON_STD_REG, $_POST );
		if ( is_wp_error( $validate_consent ) ) {
			$validation_errors[ $validate_consent->get_error_code() ] = $validate_consent->get_error_message();
		}

		if ( ! filter_var( tutor_utils()->input_old( 'email' ), FILTER_VALIDATE_EMAIL ) ) {
			$validation_errors['email'] = __( 'Valid E-Mail is required', 'tutor' );
		}

		// phpcs:disable -- Password is unslashed and not sanitized, as sanitization may alter valid password characters. Ex: ab<c%41 to ab&lt;c
		$password              = wp_unslash( $_POST['password'] ?? '' );
		$password_confirmation = wp_unslash( $_POST['password_confirmation'] ?? '' );
		// phpcs:enable

		if ( $password !== $password_confirmation ) {
			$validation_errors['password_confirmation'] = __( 'Your passwords should match each other. Please recheck.', 'tutor' );
		}

		if ( count( $validation_errors ) ) {
			$this->error_msgs = $validation_errors;
			add_filter( 'tutor_student_register_validation_errors', array( $this, 'tutor_student_form_validation_errors' ) );
			return;
		}

		$first_name = sanitize_text_field( tutor_utils()->input_old( 'first_name' ) );
		$last_name  = sanitize_text_field( tutor_utils()->input_old( 'last_name' ) );
		$email      = sanitize_text_field( tutor_utils()->input_old( 'email' ) );
		$user_login = sanitize_text_field( tutor_utils()->input_old( 'user_login' ) );

		$userdata = array(
			'user_login' => $user_login,
			'user_email' => $email,
			'first_name' => $first_name,
			'last_name'  => $last_name,
			'user_pass'  => $password,
		);

		global $wpdb;
		$wpdb->query( 'START TRANSACTION' );
		$user_id        = wp_insert_user( $userdata );
		$enroll_attempt = Input::post( 'tutor_course_enroll_attempt', '' );
		if ( is_wp_error( $user_id ) ) {
			$this->error_msgs = $user_id->get_error_messages();
			add_filter( 'tutor_student_register_validation_errors', array( $this, 'tutor_student_form_validation_errors' ) );
			return;
		}

		$user = get_user_by( 'id', $user_id );

		$redirect_url = '';

		$is_req_email_verification = apply_filters( 'tutor_require_email_verification', false );
		if ( $is_req_email_verification ) {
			$redirect_url = tutor_utils()->student_register_url();

			do_action( 'tutor_send_verification_mail', $user, $enroll_attempt );
			$reg_done = apply_filters( 'tutor_registration_done', true );
			if ( ! $reg_done ) {
				$wpdb->query( 'ROLLBACK' );
				return;
			} else {
				$wpdb->query( 'COMMIT' );

			}
		} else {
			/**
			 * Tutor Free - reqular student reg process.
			 */
			$wpdb->query( 'COMMIT' );

			wp_set_current_user( $user_id, $user->user_login );
			wp_set_auth_cookie( $user_id );
			do_action( 'tutor_after_student_signup', $user_id );

			// since 1.9.8 do enroll if guest attempt to enroll.
			if ( ! empty( $enroll_attempt ) ) {
				do_action( 'tutor_do_enroll_after_login_if_attempt', $enroll_attempt, $user_id );
			}

			// Redirect page.
            $redirect_url = tutor_utils()->array_get( 'redirect_to', $_REQUEST ); //phpcs:ignore
			if ( ! $redirect_url ) {
				$redirect_url = tutor_utils()->tutor_dashboard_url();
			}
		}

		do_action( 'tutor_new_user_registered', $user, $validate_consent );
		wp_safe_redirect( apply_filters( 'tutor_student_register_redirect_url', tutor_utils()->get_nocache_url( $redirect_url ), $user ) );
		die();
	}

	/**
	 * Get validation error messages
	 *
	 * @since 1.0.0
	 *
	 * @return mixed error messages
	 */
	public function tutor_student_form_validation_errors() {
		return $this->error_msgs;
	}

	/**
	 * Update profile
	 *
	 * @since 1.0.0
	 *
	 * @return void send wp_json response
	 */
	public function update_profile() {
		// Checking nonce.
		tutor_utils()->checking_nonce();

		$user_id = get_current_user_id();
		do_action( 'tutor_profile_update_before', $user_id );

		$first_name              = Input::post( 'first_name', '', Input::TYPE_HTML_DECODE );
		$last_name               = Input::post( 'last_name', '', Input::TYPE_HTML_DECODE );
		$phone_number            = Input::post( 'phone_number', '', Input::TYPE_HTML_DECODE );
		$tutor_profile_job_title = Input::post( 'tutor_profile_job_title', '', Input::TYPE_HTML_DECODE );
		$timezone                = Input::post( 'timezone', '', Input::TYPE_HTML_DECODE );
		$display_name            = Input::post( 'display_name', '', Input::TYPE_HTML_DECODE );
		$tutor_profile_bio       = wp_kses( Input::post( 'tutor_profile_bio', '', Input::TYPE_KSES_POST ), tutor_utils()->allowed_profile_bio_tags() );

		$userdata = array(
			'ID'           => $user_id,
			'first_name'   => $first_name,
			'last_name'    => $last_name,
			'display_name' => $display_name,
		);

		$user_id = wp_update_user( $userdata );

		if ( ! is_wp_error( $user_id ) ) {
			update_user_meta( $user_id, User::PHONE_NUMBER_META, $phone_number );
			update_user_meta( $user_id, User::PROFILE_BIO_META, $tutor_profile_bio );
			update_user_meta( $user_id, User::PROFILE_JOB_TITLE_META, $tutor_profile_job_title );
			update_user_meta( $user_id, User::TIMEZONE_META, $timezone );
		}

		do_action( 'tutor_profile_update_after', $user_id );

		wp_send_json_success( array( 'message' => __( 'Profile Updated', 'tutor' ) ) );
	}

	/**
	 * Filter Avatar, Change avatar URL with Tutor User Photo
	 *
	 * @since 1.0.0
	 *
	 * @param string $url url.
	 * @param mixed  $id_or_email id or email.
	 * @param array  $args extra args.
	 *
	 * @return false|string
	 */
	public function filter_avatar( $url, $id_or_email, $args ) {

		$finder = false;
		$is_id  = is_numeric( $id_or_email );

		if ( $is_id ) {
			$finder = absint( $id_or_email );
		} elseif ( is_string( $id_or_email ) ) {
			$finder = $id_or_email;
		} elseif ( $id_or_email instanceof \WP_User ) {
			// User Object.
			$finder = $id_or_email->ID;
		} elseif ( $id_or_email instanceof \WP_Post ) {
			// Post Object.
			$finder = (int) $id_or_email->post_author;
		} elseif ( $id_or_email instanceof \WP_Comment ) {
			return $url;
		}

		if ( ! $finder ) {
			return $url;
		}

		$user = get_user_by( $is_id ? 'ID' : 'email', $finder );

		if ( $user ) {
			$profile_photo = get_user_meta( $user->ID, '_tutor_profile_photo', true );
			if ( $profile_photo ) {
				$size = isset( $args['size'] ) ? $args['size'] : 'thumbnail';
				$url  = wp_get_attachment_image_url( $profile_photo, $size );
			}
		}
		return $url;
	}

	/**
	 * Password Rest
	 *
	 * @since 1.0.0
	 *
	 * @return void send wp_json response
	 */
	public function tutor_reset_password() {
		// Checking nonce.
		tutor_utils()->checking_nonce();

		$user = wp_get_current_user();

		// phpcs:disable -- Password is unslashed and not sanitized, as sanitization may alter valid password characters. Ex: foo%123 to foo&lt;123, foo
		$previous_password    = wp_unslash( $_POST['previous_password'] ?? '' );
		$new_password         = wp_unslash( $_POST['new_password'] ?? '' );
		$confirm_new_password = wp_unslash( $_POST['confirm_new_password'] ?? '' );
		// phpcs:enable

		$previous_password_checked = wp_check_password( $previous_password, $user->user_pass, $user->ID );

		$validation_errors = array();
		if ( ! $previous_password_checked ) {
			$validation_errors['incorrect_previous_password'] = __( 'Incorrect Previous Password', 'tutor' );
		}
		if ( empty( $new_password ) ) {
			$validation_errors['new_password_required'] = __( 'New Password Required', 'tutor' );
		}
		if ( empty( $confirm_new_password ) ) {
			$validation_errors['confirm_password_required'] = __( 'Confirm Password Required', 'tutor' );
		}
		if ( $new_password !== $confirm_new_password ) {
			$validation_errors['password_not_matched'] = __( 'New password and confirm password does not matched', 'tutor' );
		}

		if ( $previous_password_checked && ! empty( $new_password ) && $new_password === $confirm_new_password ) {
			wp_set_password( $new_password, $user->ID );
			wp_send_json_success( array( 'message' => __( 'Password Changed', 'tutor' ) ) );
		}

		$first_message = count( $validation_errors ) ? $validation_errors[ array_keys( $validation_errors )[0] ] : __( 'Something went wrong!', 'tutor' );
		wp_send_json_error( array( 'message' => $first_message ) );
	}

	/**
	 * Handle social links
	 *
	 * @since 2.0.0
	 * @since 4.2.5 Social links are validated as http(s) URLs matching the field pattern before saving.
	 *
	 * @return void
	 */
	public function tutor_social_profile() {
		tutor_utils()->checking_nonce();

		$user_id           = get_current_user_id();
		$tutor_user_social = tutor_utils()->tutor_user_social_icons();
		$social_links      = array();

		foreach ( $tutor_user_social as $key => $social ) {
			$raw_value = Input::post( $key, '', Input::TYPE_HTML_DECODE );
			$url       = '' === $raw_value ? '' : esc_url_raw( $raw_value, array( 'http', 'https' ) );

			if ( '' !== $url && ! self::matches_social_pattern( $url, (string) ( $social['pattern'] ?? '' ), $key ) ) {
				$url = '';
			}

			if ( '' !== $raw_value && '' === $url ) {
				wp_send_json_error(
					array(
						/* translators: %s: social network label */
						'message' => sprintf( __( 'Please enter a valid %s URL.', 'tutor' ), $social['label'] ?? $key ),
					)
				);
			}

			$social_links[ $key ] = $url;
		}

		foreach ( $social_links as $key => $url ) {
			if ( '' !== $url ) {
				update_user_meta( $user_id, $key, $url );
			} else {
				delete_user_meta( $user_id, $key );
			}
		}

		wp_send_json_success( array( 'message' => __( 'Social Profile Updated', 'tutor' ) ) );
		die();
	}

	/**
	 * Check a social link against its field pattern.
	 *
	 * The patterns come from tutor_user_social_icons() and are written for the
	 * HTML/JS form, with slashes already escaped, so a `~` delimiter is used.
	 * The check is skipped when a filter removes the pattern or supplies an
	 * invalid one, so a broken filter does not block every save. An invalid
	 * pattern is logged instead of raising a PHP warning.
	 *
	 * @since 4.2.5
	 *
	 * @param string $url     Sanitized URL.
	 * @param string $pattern Field pattern without delimiters.
	 * @param string $key     Social meta key, used for logging.
	 *
	 * @return bool
	 */
	private static function matches_social_pattern( string $url, string $pattern, string $key ): bool {
		if ( '' === $pattern ) {
			return true;
		}

		// Catch the compile warning of an invalid pattern only for this call.
		$has_regex_error = false;
		set_error_handler( // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_set_error_handler -- scoped to one preg_match call and restored below.
			static function () use ( &$has_regex_error ) {
				$has_regex_error = true;
				return true;
			},
			E_WARNING
		);

		try {
			$matched = preg_match( '~' . str_replace( '~', '\~', $pattern ) . '~i', $url );
		} finally {
			restore_error_handler();
		}

		if ( false === $matched || $has_regex_error ) {
			tutor_log( "Invalid social link pattern for {$key}, pattern check skipped." );
			return true;
		}

		return 1 === $matched;
	}

	/**
	 * Get courses tab configuration for student dashboard
	 *
	 * Generates the tab structure for displaying student courses with dropdown options
	 * for enrolled, active, and completed courses including counts and navigation URLs.
	 *
	 * @since 4.0.0
	 *
	 * @param string $active_tab              The currently active tab identifier.
	 * @param array  $post_type_args          Query arguments for post type filtering.
	 * @param int    $enrolled_course_count   Number of enrolled courses.
	 * @param int    $active_course_count     Number of active courses.
	 * @param int    $completed_course_count  Number of completed courses.
	 *
	 * @return array Array containing tab configuration with dropdown options
	 */
	public function get_courses_tab( $active_tab, $post_type_args, $enrolled_course_count, $active_course_count, $completed_course_count ) {
		$courses_tab = array(
			array(
				'type'    => 'dropdown',
				'active'  => ( ( 'courses' === $active_tab ) || ( 'courses/active-courses' === $active_tab ) || ( 'courses/completed-courses' === $active_tab ) ) ? true : false,
				'options' => array(
					array(
						'label'  => __( 'Enrolled', 'tutor' ),
						'icon'   => Icon::ENROLLED,
						'url'    => esc_url( add_query_arg( $post_type_args, tutor_utils()->get_tutor_dashboard_page_permalink( 'courses' ) ) ),
						'active' => 'courses' === $active_tab ? true : false,
						'count'  => $enrolled_course_count,
					),
					array(
						'label'  => __( 'Active', 'tutor' ),
						'icon'   => Icon::PLAY_LINE_2,
						'url'    => esc_url( add_query_arg( $post_type_args, tutor_utils()->get_tutor_dashboard_page_permalink( 'courses/active-courses' ) ) ),
						'active' => 'courses/active-courses' === $active_tab ? true : false,
						'count'  => $active_course_count,
					),
					array(
						'label'  => __( 'Complete', 'tutor' ),
						'icon'   => Icon::COMPLETED_CIRCLE,
						'url'    => esc_url( add_query_arg( $post_type_args, tutor_utils()->get_tutor_dashboard_page_permalink( 'courses/completed-courses' ) ) ),
						'active' => 'courses/completed-courses' === $active_tab ? true : false,
						'count'  => $completed_course_count,
					),
				),
			),
			array(
				'type'   => 'link',
				'label'  => __( 'Wishlist', 'tutor' ),
				'icon'   => Icon::WISHLIST,
				'url'    => esc_url( tutor_utils()->tutor_dashboard_url( 'courses/wishlist' ) ),
				'active' => 'courses/wishlist' === $active_tab ? true : false,
			),
			array(
				'type'   => 'link',
				'label'  => __( 'Quiz Attempts', 'tutor' ),
				'icon'   => Icon::QUIZ_2,
				'url'    => esc_url( tutor_utils()->tutor_dashboard_url( 'courses/my-quiz-attempts' ) ),
				'active' => 'courses/my-quiz-attempts' === $active_tab ? true : false,
			),
		);

		return apply_filters( 'tutor_dashboard_courses_tab', $courses_tab, $active_tab );
	}
}
