<?php
/**
 * Tutor MCP media tools (list and import images into WordPress Media Library).
 *
 * @package Tutor\Mcp
 * @author  Themeum <support@themeum.com>
 * @link    https://themeum.com
 * @since   4.3.0
 */

namespace Tutor\Mcp\Abilities;

defined( 'ABSPATH' ) || exit;

use Tutor\Mcp\Support\AbilityFactory;
use Tutor\Mcp\Support\Pagination;
use Tutor\Mcp\Support\Permissions;
use TUTOR\User;

/**
 * Media tool registration and execute handlers.
 *
 * @since 4.3.0
 */
class MediaAbilities {

	/**
	 * Allowed image MIME types (SVG intentionally excluded to prevent stored XSS).
	 *
	 * @since 4.3.0
	 *
	 * @var array<string, string>
	 */
	private const ALLOWED_MIMES = array(
		'jpg|jpeg|jpe' => 'image/jpeg',
		'png'          => 'image/png',
		'gif'          => 'image/gif',
		'webp'         => 'image/webp',
	);

	/**
	 * Default extension per allowed MIME type.
	 *
	 * @since 4.3.0
	 *
	 * @var array<string, string>
	 */
	private const MIME_EXTENSIONS = array(
		'image/jpeg' => 'jpg',
		'image/png'  => 'png',
		'image/gif'  => 'gif',
		'image/webp' => 'webp',
	);

	/**
	 * Maximum import size in bytes (5 MB).
	 *
	 * @since 4.3.0
	 *
	 * @var int
	 */
	private const MAX_BYTES = 5242880;

	/**
	 * Register media abilities.
	 *
	 * @since 4.3.0
	 *
	 * @return void
	 */
	public function register(): void {
		AbilityFactory::tool(
			'tutor-mcp/list-media',
			'tutor-mcp-media',
			__( 'List Media', 'tutor' ),
			__( 'Paginated list of WordPress Media Library attachments (defaults to images). Instructors see their own uploads.', 'tutor' ),
			array(
				'type'       => 'object',
				'properties' => array_merge(
					array(
						'search'    => array(
							'type'        => 'string',
							'description' => 'Optional search keyword matching attachment title or filename.',
						),
						'mime_type' => array(
							'type'        => 'string',
							'default'     => 'image',
							'description' => 'MIME type or prefix filter (e.g. image, image/png).',
						),
					),
					Pagination::schema_properties()
				),
			),
			Permissions::course_list(),
			array( $this, 'list_media' )
		);

		AbilityFactory::tool(
			'tutor-mcp/import-media',
			'tutor-mcp-media',
			__( 'Import Media', 'tutor' ),
			__( 'Import an image into the WordPress Media Library from an HTTPS URL (preferred) or base64 payload. Returns attachment_id for courses, lessons, and quiz questions.', 'tutor' ),
			array(
				'type'       => 'object',
				'properties' => array(
					'url'      => array(
						'type'        => 'string',
						'description' => 'Public HTTP(S) image URL to sideload. Provide either url or base64, not both.',
					),
					'base64'   => array(
						'type'        => 'string',
						'description' => 'Base64-encoded image bytes (optional data URI prefix allowed). Requires filename.',
					),
					'filename' => array(
						'type'        => 'string',
						'description' => 'Target filename with extension (required for base64, optional override for url).',
					),
					'title'    => array(
						'type'        => 'string',
						'description' => 'Optional attachment title.',
					),
					'alt_text' => array(
						'type'        => 'string',
						'description' => 'Optional image alt text.',
					),
					'post_id'  => array(
						'type'        => 'integer',
						'minimum'     => 1,
						'description' => 'Optional parent post/course ID to attach the media to.',
					),
				),
			),
			array( $this, 'can_import_media' ),
			array( $this, 'import_media' ),
			AbilityFactory::WRITE_HINTS
		);
	}

	/**
	 * Permission callback for importing media.
	 *
	 * Instructors may import into their library. When `post_id` is set, the
	 * parent must resolve to a course the current user can edit.
	 *
	 * @since 4.3.0
	 *
	 * @param array $input Tool input.
	 * @return bool
	 */
	public function can_import_media( array $input ): bool {
		if ( ! Permissions::can_manage_courses() || ! current_user_can( 'upload_files' ) ) {
			return false;
		}

		$post_id = absint( $input['post_id'] ?? 0 );
		if ( ! $post_id ) {
			return true;
		}

		return Permissions::can_edit_course( $this->course_id_from_parent_post( $post_id ) );
	}

	/**
	 * Resolve a Tutor course ID from a course or content post ID.
	 *
	 * @since 4.3.0
	 *
	 * @param int $post_id Course or content post ID.
	 * @return int Course ID, or 0 when the post is not course content.
	 */
	private function course_id_from_parent_post( int $post_id ): int {
		$post_type = get_post_type( $post_id );
		if ( ! $post_type ) {
			return 0;
		}

		if ( tutor()->course_post_type === $post_type ) {
			return $post_id;
		}

		$content_types = array(
			tutor()->lesson_post_type,
			tutor()->quiz_post_type,
			tutor()->topics_post_type,
			tutor()->assignment_post_type,
		);

		if ( ! in_array( $post_type, $content_types, true ) ) {
			return 0;
		}

		return (int) tutor_utils()->get_course_id_by_content( $post_id );
	}

	/**
	 * List Media Library attachments.
	 *
	 * @since 4.3.0
	 *
	 * @param array $input Tool input.
	 * @return array
	 */
	public function list_media( array $input ): array {
		$bounds    = Pagination::bounds( $input );
		$mime_type = sanitize_text_field( (string) ( $input['mime_type'] ?? 'image' ) );
		$search    = sanitize_text_field( (string) ( $input['search'] ?? '' ) );

		$args = array(
			'post_type'      => 'attachment',
			'post_status'    => 'inherit',
			'orderby'        => 'date',
			'order'          => 'DESC',
			'paged'          => $bounds['page'],
			'posts_per_page' => $bounds['per_page'],
		);

		if ( '' !== $mime_type ) {
			$args['post_mime_type'] = $mime_type;
		}

		if ( '' !== $search ) {
			$args['s'] = $search;
		}

		if ( ! User::is_admin() ) {
			$args['author'] = get_current_user_id();
		}

		$query = new \WP_Query( $args );
		$items = array();

		foreach ( $query->posts as $post ) {
			$items[] = array(
				'id'        => (int) $post->ID,
				'title'     => (string) $post->post_title,
				'url'       => (string) wp_get_attachment_url( $post->ID ),
				'alt_text'  => (string) get_post_meta( $post->ID, '_wp_attachment_image_alt', true ),
				'mime_type' => (string) $post->post_mime_type,
				'date'      => (string) $post->post_date_gmt,
			);
		}

		return array(
			'items'    => $items,
			'total'    => (int) $query->found_posts,
			'page'     => $bounds['page'],
			'per_page' => $bounds['per_page'],
		);
	}

	/**
	 * Import an image from a URL or base64 payload into WordPress Media Library.
	 *
	 * @since 4.3.0
	 *
	 * @param array $input Tool input.
	 * @return array|\WP_Error
	 */
	public function import_media( array $input ) {
		$url      = isset( $input['url'] ) ? trim( (string) $input['url'] ) : '';
		$base64   = isset( $input['base64'] ) ? trim( (string) $input['base64'] ) : '';
		$filename = isset( $input['filename'] ) ? sanitize_file_name( (string) $input['filename'] ) : '';
		$title    = isset( $input['title'] ) ? sanitize_text_field( (string) $input['title'] ) : '';
		$alt_text = isset( $input['alt_text'] ) ? sanitize_text_field( (string) $input['alt_text'] ) : '';
		$post_id  = absint( $input['post_id'] ?? 0 );

		if ( '' === $url && '' === $base64 ) {
			return new \WP_Error(
				'tutor_mcp_media_missing_source',
				__( 'Provide either url or base64 image data.', 'tutor' )
			);
		}

		if ( '' !== $url && '' !== $base64 ) {
			return new \WP_Error(
				'tutor_mcp_media_ambiguous_source',
				__( 'Provide either url or base64, not both.', 'tutor' )
			);
		}

		$wp_max    = (int) wp_max_upload_size();
		$max_bytes = $wp_max > 0 ? min( $wp_max, self::MAX_BYTES ) : self::MAX_BYTES;

		$binary = '' !== $url
			? $this->fetch_remote_image( $url, $max_bytes )
			: $this->decode_base64_image( $base64, $filename, $max_bytes );

		if ( is_wp_error( $binary ) ) {
			return $binary;
		}

		$this->load_media_includes();

		$tmp_file = wp_tempnam( '' !== $filename ? $filename : 'tutor-mcp-image' );
		if ( ! $tmp_file ) {
			return new \WP_Error(
				'tutor_mcp_media_temp_failed',
				__( 'Could not create temporary file for media import.', 'tutor' )
			);
		}

		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
		$written = file_put_contents( $tmp_file, $binary );
		if ( false === $written ) {
			wp_delete_file( $tmp_file );
			return new \WP_Error(
				'tutor_mcp_media_write_failed',
				__( 'Could not write image data to temporary file.', 'tutor' )
			);
		}

		$real_mime = wp_get_image_mime( $tmp_file );
		if ( ! $real_mime || ! isset( self::MIME_EXTENSIONS[ $real_mime ] ) ) {
			wp_delete_file( $tmp_file );
			return new \WP_Error(
				'tutor_mcp_media_invalid_type',
				__( 'Unsupported image type. Allowed types: JPEG, PNG, GIF, WebP.', 'tutor' )
			);
		}

		$resolved_name = $this->resolve_filename( $filename, $url, $real_mime );
		$checked       = wp_check_filetype_and_ext( $tmp_file, $resolved_name, self::ALLOWED_MIMES );
		if ( empty( $checked['ext'] ) || empty( $checked['type'] ) ) {
			wp_delete_file( $tmp_file );
			return new \WP_Error(
				'tutor_mcp_media_invalid_file',
				__( 'File failed WordPress image validation.', 'tutor' )
			);
		}

		$file_array = array(
			'name'     => $resolved_name,
			'tmp_name' => $tmp_file,
		);

		$post_data = array();
		if ( '' !== $title ) {
			$post_data['post_title'] = $title;
		}

		$attachment_id = media_handle_sideload( $file_array, $post_id, $title, $post_data );
		if ( is_wp_error( $attachment_id ) ) {
			wp_delete_file( $tmp_file );
			return $attachment_id;
		}

		if ( '' !== $alt_text ) {
			update_post_meta( $attachment_id, '_wp_attachment_image_alt', $alt_text );
		}

		return array(
			'attachment_id' => (int) $attachment_id,
			'url'           => (string) wp_get_attachment_url( $attachment_id ),
			'title'         => (string) get_the_title( $attachment_id ),
			'alt_text'      => (string) get_post_meta( $attachment_id, '_wp_attachment_image_alt', true ),
			'mime_type'     => (string) get_post_mime_type( $attachment_id ),
		);
	}

	/**
	 * Fetch image bytes from a validated remote URL using wp_safe_remote_get.
	 *
	 * @since 4.3.0
	 *
	 * @param string $url       Remote image URL.
	 * @param int    $max_bytes Maximum allowed byte length.
	 * @return string|\WP_Error
	 */
	private function fetch_remote_image( string $url, int $max_bytes ) {
		$validated = wp_http_validate_url( $url );
		if ( ! $validated ) {
			return new \WP_Error(
				'tutor_mcp_media_invalid_url',
				__( 'Invalid or disallowed image URL.', 'tutor' )
			);
		}

		/*
		 * `limit_response_size` stops the transfer once the limit is passed,
		 * so an oversized remote file is never loaded into memory in full.
		 * One byte over the ceiling is enough to fail the size check below.
		 */
		$response = wp_safe_remote_get(
			$validated,
			array(
				'timeout'             => 20,
				'redirection'         => 3,
				'limit_response_size' => $max_bytes + 1,
			)
		);

		if ( is_wp_error( $response ) ) {
			return $response;
		}

		$status = (int) wp_remote_retrieve_response_code( $response );
		if ( 200 !== $status ) {
			return new \WP_Error(
				'tutor_mcp_media_fetch_failed',
				sprintf(
					/* translators: %d: HTTP status code. */
					__( 'Failed to download image (HTTP %d).', 'tutor' ),
					$status
				)
			);
		}

		$body = (string) wp_remote_retrieve_body( $response );
		if ( '' === $body ) {
			return new \WP_Error(
				'tutor_mcp_media_empty_body',
				__( 'Downloaded image is empty.', 'tutor' )
			);
		}

		if ( strlen( $body ) > $max_bytes ) {
			return new \WP_Error(
				'tutor_mcp_media_too_large',
				sprintf(
					/* translators: %s: Maximum allowed file size. */
					__( 'Image exceeds maximum allowed size (%s).', 'tutor' ),
					size_format( $max_bytes )
				)
			);
		}

		return $body;
	}

	/**
	 * Decode a base64 image payload into raw bytes.
	 *
	 * @since 4.3.0
	 *
	 * @param string $base64    Base64 string (with or without data URI prefix).
	 * @param string $filename  Sanitized filename.
	 * @param int    $max_bytes Maximum allowed byte length.
	 * @return string|\WP_Error
	 */
	private function decode_base64_image( string $base64, string $filename, int $max_bytes ) {
		if ( '' === $filename ) {
			return new \WP_Error(
				'tutor_mcp_media_missing_filename',
				__( 'filename is required when importing base64 image data.', 'tutor' )
			);
		}

		if ( preg_match( '/^data:image\/[a-zA-Z0-9.+-]+;base64,(.*)$/s', $base64, $matches ) ) {
			$base64 = $matches[1];
		}

		$base64 = preg_replace( '/\s+/', '', $base64 );
		// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode
		$binary = base64_decode( (string) $base64, true );

		if ( false === $binary || '' === $binary ) {
			return new \WP_Error(
				'tutor_mcp_media_invalid_base64',
				__( 'Invalid base64 image data.', 'tutor' )
			);
		}

		if ( strlen( $binary ) > $max_bytes ) {
			return new \WP_Error(
				'tutor_mcp_media_too_large',
				sprintf(
					/* translators: %s: Maximum allowed file size. */
					__( 'Image exceeds maximum allowed size (%s).', 'tutor' ),
					size_format( $max_bytes )
				)
			);
		}

		return $binary;
	}

	/**
	 * Resolve a safe filename with an extension matching the detected MIME type.
	 *
	 * @since 4.3.0
	 *
	 * @param string $filename  Optional user-supplied filename.
	 * @param string $url       Optional source URL.
	 * @param string $real_mime Verified image MIME type.
	 * @return string
	 */
	private function resolve_filename( string $filename, string $url, string $real_mime ): string {
		$ext = self::MIME_EXTENSIONS[ $real_mime ];

		if ( '' === $filename && '' !== $url ) {
			$path     = (string) wp_parse_url( $url, PHP_URL_PATH );
			$filename = sanitize_file_name( wp_basename( $path ) );
		}

		$stem = '' !== $filename ? (string) pathinfo( $filename, PATHINFO_FILENAME ) : '';
		if ( '' === $stem ) {
			$stem = 'tutor-mcp-image-' . wp_generate_password( 8, false, false );
		}

		return sanitize_file_name( $stem . '.' . $ext );
	}

	/**
	 * Load WordPress admin media helpers when running in REST/CLI context.
	 *
	 * @since 4.3.0
	 *
	 * @return void
	 */
	private function load_media_includes(): void {
		if ( ! function_exists( 'media_handle_sideload' ) ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
			require_once ABSPATH . 'wp-admin/includes/media.php';
			require_once ABSPATH . 'wp-admin/includes/image.php';
		}
	}
}
