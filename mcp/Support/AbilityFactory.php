<?php
/**
 * Register MCP tool and resource abilities.
 *
 * @package Tutor\Mcp
 * @author  Themeum <support@themeum.com>
 * @link    https://themeum.com
 * @since   4.3.0
 */

namespace Tutor\Mcp\Support;

defined( 'ABSPATH' ) || exit;

use Tutor\Mcp\Registrar;

/**
 * Shared wp_register_ability helpers for Tutor MCP.
 *
 * @since 4.3.0
 */
class AbilityFactory {

	/**
	 * Default read-only tool annotations.
	 *
	 * @since 4.3.0
	 *
	 * @var array<string, bool>
	 */
	public const READ_HINTS = array(
		'readOnlyHint'    => true,
		'destructiveHint' => false,
	);

	/**
	 * Shared write-tool annotations (non-destructive mutation).
	 *
	 * @since 4.3.0
	 *
	 * @var array<string, bool>
	 */
	public const WRITE_HINTS = array(
		'readOnlyHint'    => false,
		'destructiveHint' => false,
	);

	/**
	 * Shared destructive-tool annotations.
	 *
	 * @since 4.3.0
	 *
	 * @var array<string, bool>
	 */
	public const DESTRUCTIVE_HINTS = array(
		'readOnlyHint'    => false,
		'destructiveHint' => true,
	);

	/**
	 * Register a tool ability.
	 *
	 * Write tools (readOnlyHint === false) automatically enforce
	 * Permissions::allow_write(). Pass 'require_confirm' => true in $options
	 * to reject execute calls without confirm=true.
	 *
	 * Every tool requires Permissions::can_connect() before $perm runs.
	 * mcp.public stays false so the MCP Adapter default server cannot list or
	 * execute these tools. That server only requires a logged-in user with the
	 * read capability and never calls can_connect(). Enabled tools are already
	 * registered on the Tutor MCP server, which does.
	 *
	 * @since 4.3.0
	 *
	 * @param string                   $id          Ability ID.
	 * @param string                   $category    Category.
	 * @param string                   $label       Label.
	 * @param string                   $desc        Description.
	 * @param array                    $schema      Input schema.
	 * @param callable|null            $perm        Extra permission callback. Null allows any user who passes can_connect().
	 * @param callable                 $exec        Execute callback.
	 * @param array<string, bool>|null $annotations Optional MCP annotation overrides.
	 * @param array                    $options     Optional gates: require_confirm (bool), confirm_message (string).
	 * @return void
	 */
	public static function tool( string $id, string $category, string $label, string $desc, array $schema, $perm, $exec, $annotations = null, array $options = array() ): void {
		$default_annotations = self::READ_HINTS;
		if ( is_array( $annotations ) ) {
			$default_annotations = array_merge( $default_annotations, $annotations );
		}

		$is_write        = empty( $default_annotations['readOnlyHint'] );
		$require_confirm = ! empty( $options['require_confirm'] );
		$confirm_message = isset( $options['confirm_message'] ) && is_string( $options['confirm_message'] )
			? $options['confirm_message']
			: __( 'This action requires confirm=true.', 'tutor' );

		wp_register_ability(
			$id,
			array(
				'label'               => $label,
				'description'         => $desc,
				'category'            => $category,
				'input_schema'        => self::normalize_input_schema( $schema ),
				'permission_callback' => static function ( $input = null ) use ( $id, $perm ) {
					if ( ! Registrar::is_tool_enabled( $id ) || ! Permissions::can_connect() ) {
						return false;
					}

					if ( null === $perm ) {
						return true;
					}

					return call_user_func( $perm, $input );
				},
				'execute_callback'    => static function ( $input = array() ) use ( $id, $exec, $is_write, $require_confirm, $confirm_message ) {
					if ( ! Registrar::is_tool_enabled( $id ) ) {
						return new \WP_Error(
							'tutor_mcp_tool_disabled',
							__( 'This MCP tool is disabled.', 'tutor' )
						);
					}

					$input = is_array( $input ) ? $input : array();

					if ( $is_write ) {
						$deny = Permissions::allow_write();
						if ( is_wp_error( $deny ) ) {
							return $deny;
						}
					}

					if ( $require_confirm && empty( $input['confirm'] ) ) {
						return new \WP_Error( 'tutor_mcp_confirm_required', $confirm_message );
					}

					return call_user_func( $exec, $input );
				},
				'meta'                => array(
					'mcp'         => array(
						'public' => false,
						'type'   => 'tool',
					),
					'annotations' => $default_annotations,
				),
			)
		);
	}

	/**
	 * Register a resource ability.
	 *
	 * Requires Permissions::can_connect() before $perm runs. mcp.public stays
	 * false for the same reason as tools: a public resource is auto-registered
	 * on the MCP Adapter default server, which does not call can_connect().
	 *
	 * @since 4.3.0
	 *
	 * @param string        $id     Ability ID.
	 * @param string        $uri    Resource URI.
	 * @param string        $label  Label.
	 * @param callable      $exec   Execute.
	 * @param callable|null $perm   Extra permission callback. Null uses Permissions::course_list().
	 * @param array|null    $schema Input schema.
	 * @return void
	 */
	public static function resource( string $id, string $uri, string $label, $exec, $perm = null, $schema = null ): void {
		wp_register_ability(
			$id,
			array(
				'label'               => $label,
				'description'         => $label,
				'category'            => 'tutor-mcp-schema',
				'input_schema'        => self::normalize_input_schema(
					$schema ? $schema : array(
						'type'       => 'object',
						'properties' => self::empty_object_schema(),
					)
				),
				'permission_callback' => static function ( $input = null ) use ( $perm ) {
					if ( ! Permissions::can_connect() ) {
						return false;
					}

					$callback = $perm ? $perm : Permissions::course_list();
					return call_user_func( $callback, $input );
				},
				'execute_callback'    => static function ( $input = array() ) use ( $exec ) {
					$input = is_array( $input ) ? $input : array();
					return call_user_func( $exec, $input );
				},
				'meta'                => array(
					'uri' => $uri,
					'mcp' => array(
						'public' => false,
						'type'   => 'resource',
					),
				),
			)
		);
	}

	/**
	 * Empty JSON-object schema fragment.
	 *
	 * PHP empty arrays encode as JSON `[]`; MCP clients (e.g. Cursor) require
	 * `inputSchema.properties` to be a JSON object `{}`.
	 *
	 * @since 4.3.0
	 *
	 * @return \stdClass
	 */
	public static function empty_object_schema(): \stdClass {
		return new \stdClass();
	}

	/**
	 * Ensure object-schema maps encode as JSON objects, not arrays.
	 *
	 * @since 4.3.0
	 *
	 * @param array $schema Input schema.
	 * @return array
	 */
	public static function normalize_input_schema( array $schema ): array {
		if ( array_key_exists( 'properties', $schema ) && is_array( $schema['properties'] ) && array() === $schema['properties'] ) {
			$schema['properties'] = self::empty_object_schema();
		}

		return $schema;
	}
}
