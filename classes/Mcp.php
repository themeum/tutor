<?php //phpcs:ignore WordPress.Files.FileName.NotHyphenatedLowercase
/**
 * MCP bootstrap (Tools → MCP).
 *
 * @package Tutor\API
 * @author  Themeum <support@themeum.com>
 * @link    https://themeum.com
 * @since   4.3.0
 */

namespace TUTOR;

use Tutor\Core\Input;
use Tutor\Helpers\HttpHelper;
use Tutor\Mcp\Registrar;
use Tutor\Traits\JsonResponse;

defined( 'ABSPATH' ) || exit;

/**
 * Thin MCP entry: hooks + Tools form save.
 *
 * @since 4.3.0
 */
class Mcp {

	use JsonResponse;

	/**
	 * Constructor.
	 *
	 * @since 4.3.0
	 */
	public function __construct() {
		( new Registrar() )->hooks();
		add_action( 'wp_ajax_tutor_mcp_save_settings', array( $this, 'ajax_save_settings' ) );
		add_action( 'admin_init', array( $this, 'guard_tools_page' ) );
		// Outermost tools filter, late — keep MCP hidden even if other filters re-add it.
		add_filter( 'tutor/tools/extend/attr', array( $this, 'filter_tools_pages' ), 999 );
	}

	/**
	 * Hide the MCP tools tab from non-admins.
	 *
	 * @since 4.3.0
	 *
	 * @param array $pages Tools pages.
	 * @return array
	 */
	public function filter_tools_pages( $pages ) {
		if ( ! is_array( $pages ) ) {
			return $pages;
		}

		if ( ! current_user_can( 'manage_options' ) ) {
			unset( $pages['tutor_mcp'] );
		}

		return $pages;
	}

	/**
	 * Block direct access to Tools → MCP for non-admins.
	 *
	 * @since 4.3.0
	 *
	 * @return void
	 */
	public function guard_tools_page() {
		if ( ! is_admin() ) {
			return;
		}

		$page     = Input::get( 'page', '' );
		$sub_page = Input::get( 'sub_page', '' );

		if ( 'tutor-tools' !== $page || 'tutor_mcp' !== $sub_page ) {
			return;
		}

		if ( current_user_can( 'manage_options' ) ) {
			return;
		}

		wp_die( esc_html__( 'You do not have permission to access this page.', 'tutor' ), 403 );
	}

	/**
	 * AJAX: save Tools → MCP settings without a full page reload.
	 *
	 * @since 4.3.0
	 *
	 * @return void
	 */
	public function ajax_save_settings() {
		tutor_utils()->checking_nonce();

		if ( ! current_user_can( 'manage_options' ) ) {
			$this->json_response(
				tutor_utils()->error_message( 'forbidden' ),
				null,
				HttpHelper::STATUS_FORBIDDEN
			);
		}

		$enabled           = (bool) Input::post( 'tutor_mcp_enabled', false, Input::TYPE_BOOL );
		$read_only         = (bool) Input::post( 'tutor_mcp_read_only', false, Input::TYPE_BOOL );
		$instructor_access = (bool) Input::post( 'tutor_mcp_instructor_access', false, Input::TYPE_BOOL );
		$tools_raw         = Input::post( 'tutor_mcp_enabled_tools', array(), Input::TYPE_ARRAY );
		if ( ! is_array( $tools_raw ) ) {
			$tools_raw = array();
		}

		$tools = array_values(
			array_intersect(
				Registrar::known_tools(),
				array_map( 'sanitize_text_field', $tools_raw )
			)
		);

		// MCP requires the external WordPress MCP Adapter plugin.
		if ( $enabled && ! Registrar::has_adapter() ) {
			update_option( Registrar::OPTION_ENABLED, 0, false );
			update_option( Registrar::OPTION_READ_ONLY, $read_only ? 1 : 0, false );
			update_option( Registrar::OPTION_INSTRUCTOR_ACCESS, $instructor_access ? 1 : 0, false );
			update_option( Registrar::OPTION_ENABLED_TOOLS, $tools, false );

			$this->json_response(
				__( 'Install and activate the WordPress MCP Adapter to enable MCP.', 'tutor' ),
				array(
					'enabled'           => false,
					'read_only'         => $read_only,
					'instructor_access' => $instructor_access,
					'tools'             => $tools,
					'requires_adapter'  => true,
				),
				HttpHelper::STATUS_UNPROCESSABLE_ENTITY
			);
		}

		update_option( Registrar::OPTION_ENABLED, $enabled ? 1 : 0, false );
		update_option( Registrar::OPTION_READ_ONLY, $read_only ? 1 : 0, false );
		update_option( Registrar::OPTION_INSTRUCTOR_ACCESS, $instructor_access ? 1 : 0, false );
		update_option( Registrar::OPTION_ENABLED_TOOLS, $tools, false );

		$this->json_response(
			__( 'MCP settings saved.', 'tutor' ),
			array(
				'enabled'           => $enabled,
				'read_only'         => $read_only,
				'instructor_access' => $instructor_access,
				'tools'             => $tools,
			)
		);
	}
}
