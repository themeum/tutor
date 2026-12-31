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
	 * Indexed tool metadata from AbilityFactory::tool() (label + risk).
	 *
	 * Source of truth for admin catalog hydration — avoids duplicating IDs/labels
	 * in Registrar::tool_catalog().
	 *
	 * @since 4.3.0
	 *
	 * @var array<string, array{label:string,risk:string}>
	 */
	private static $tool_index = array();

	/**
	 * Tool IDs already passed to wp_register_ability in this request.
	 *
	 * @since 4.3.0
	 *
	 * @var array<string, true>
	 */
	private static $wp_registered = array();

	/**
	 * Whether tool() may call wp_register_ability (abilities init / explicit allow).
	 *
	 * Catalog hydration indexes tools without registering them with WordPress.
	 *
	 * @since 4.3.0
	 *
	 * @var bool
	 */
	private static $allow_wp_registration = false;

	/**
	 * Allow or deny wp_register_ability inside tool().
	 *
	 * @since 4.3.0
	 *
	 * @param bool $allow Whether registration is allowed.
	 * @return void
	 */
	public static function allow_wp_registration( bool $allow ): void {
		self::$allow_wp_registration = $allow;
	}

	/**
	 * Map MCP annotations to a catalog risk level.
	 *
	 * @since 4.3.0
	 *
	 * @param array<string, bool> $annotations Tool annotations.
	 * @return string read|write|destructive
	 */
	public static function risk_from_annotations( array $annotations ): string {
		if ( ! empty( $annotations['destructiveHint'] ) ) {
			return 'destructive';
		}

		if ( empty( $annotations['readOnlyHint'] ) ) {
			return 'write';
		}

		return 'read';
	}

	/**
	 * Store tool label/risk for catalog hydration.
	 *
	 * @since 4.3.0
	 *
	 * @param string                   $id          Ability ID.
	 * @param string                   $label       Label.
	 * @param array<string, bool>|null $annotations Optional annotation overrides.
	 * @return array<string, bool> Merged annotations used for risk.
	 */
	public static function index_tool( string $id, string $label, $annotations = null ): array {
		$merged = self::with_read_hints( $annotations );

		self::$tool_index[ $id ] = array(
			'label' => $label,
			'risk'  => self::risk_from_annotations( $merged ),
		);

		return $merged;
	}

	/**
	 * Indexed metadata for a tool ability ID.
	 *
	 * @since 4.3.0
	 *
	 * @param string $id Ability ID.
	 * @return array{label:string,risk:string}|null
	 */
	public static function tool_meta( string $id ): ?array {
		return isset( self::$tool_index[ $id ] ) ? self::$tool_index[ $id ] : null;
	}

	/**
	 * Register a tool ability.
	 *
	 * Always indexes id/label/risk for the admin catalog. Calls wp_register_ability
	 * only when MCP is enabled and the Abilities API is present.
	 *
	 * Write tools (readOnlyHint === false) automatically enforce
	 * Permissions::allow_write(). Pass 'require_confirm' => true in $options
	 * to reject execute calls without confirm=true. That flag also injects
	 * the confirm input property, required key, and default error message.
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
		$default_annotations = self::index_tool( $id, $label, $annotations );

		if ( ! self::claim_wp_registration( $id ) ) {
			return;
		}

		$is_write        = empty( $default_annotations['readOnlyHint'] );
		$require_confirm = ! empty( $options['require_confirm'] );
		$confirm_message = isset( $options['confirm_message'] ) && is_string( $options['confirm_message'] )
			? $options['confirm_message']
			: __( 'This action requires confirm=true.', 'tutor' );

		if ( $require_confirm ) {
			$schema = self::with_confirm_input( $schema );
		}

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
		if ( ! self::claim_wp_registration( $id ) ) {
			return;
		}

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
					'mcp' => array(
						'public' => false,
						'type'   => 'resource',
						'uri'    => $uri,
					),
				),
			)
		);
	}

	/**
	 * Add the shared confirm property and required key to a tool schema.
	 *
	 * Caller-defined confirm properties are preserved so tools can keep a
	 * custom description. confirm is always appended to required when missing.
	 *
	 * @since 4.3.0
	 *
	 * @param array $schema Input schema.
	 * @return array Schema with confirm property and required key.
	 */
	private static function with_confirm_input( array $schema ): array {
		if ( ! isset( $schema['properties'] ) || $schema['properties'] instanceof \stdClass ) {
			$schema['properties'] = array();
		}

		if ( is_array( $schema['properties'] ) && ! isset( $schema['properties']['confirm'] ) ) {
			$schema['properties']['confirm'] = array(
				'type'    => 'boolean',
				'default' => false,
			);
		}

		$required = isset( $schema['required'] ) && is_array( $schema['required'] ) ? $schema['required'] : array();
		if ( ! in_array( 'confirm', $required, true ) ) {
			$required[] = 'confirm';
		}
		$schema['required'] = $required;

		return $schema;
	}

	/**
	 * Merge caller annotations onto the default read-only hints.
	 *
	 * @since 4.3.0
	 *
	 * @param array<string, bool>|null $annotations Optional annotation overrides.
	 * @return array<string, bool>
	 */
	private static function with_read_hints( $annotations ): array {
		if ( ! is_array( $annotations ) ) {
			return self::READ_HINTS;
		}

		return array_merge( self::READ_HINTS, $annotations );
	}

	/**
	 * Claim WordPress ability registration for this ID in the current request.
	 *
	 * Returns false when registration is not allowed, the Abilities API is missing,
	 * MCP is disabled, or the ID was already registered.
	 *
	 * @since 4.3.0
	 *
	 * @param string $id Ability ID.
	 * @return bool True when the caller should call wp_register_ability().
	 */
	private static function claim_wp_registration( string $id ): bool {
		if ( ! self::$allow_wp_registration || ! function_exists( 'wp_register_ability' ) || ! Registrar::is_enabled() ) {
			return false;
		}

		if ( isset( self::$wp_registered[ $id ] ) ) {
			return false;
		}

		self::$wp_registered[ $id ] = true;

		return true;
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
	 * Shared integer ID input-schema fragment (minimum 1).
	 *
	 * @since 4.3.0
	 *
	 * @param string $description Optional property description.
	 * @return array{type: string, minimum: int, description?: string}
	 */
	public static function id_schema( string $description = '' ): array {
		$schema = array(
			'type'    => 'integer',
			'minimum' => 1,
		);

		if ( '' !== $description ) {
			$schema['description'] = $description;
		}

		return $schema;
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
