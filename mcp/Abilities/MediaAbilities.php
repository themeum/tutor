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

		if ( '' !== $base64 && '' === $filename ) {
			return new \WP_Error(
				'tutor_mcp_media_missing_filename',
				__( 'filename is required when importing base64 image data.', 'tutor' )
			);
		}

		if ( '' === $filename && '' !== $url ) {
			$path     = (string) wp_parse_url( $url, PHP_URL_PATH );
			$filename = sanitize_file_name( wp_basename( $path ) );
		}

		try {
			$uploaded = tutor_utils()->upload_base64_image(
				'' !== $url ? $url : $base64,
				'' !== $filename ? $filename : null
			);
		} catch ( \Exception $e ) {
			return new \WP_Error(
				'tutor_mcp_media_import_failed',
				$e->getMessage()
			);
		}

		$attachment_id = isset( $uploaded->id ) ? (int) $uploaded->id : 0;
		if ( ! $attachment_id ) {
			return new \WP_Error(
				'tutor_mcp_media_import_failed',
				__( 'Could not save the image to the media library.', 'tutor' )
			);
		}

		$update = array( 'ID' => $attachment_id );
		if ( '' !== $title ) {
			$update['post_title'] = $title;
		}
		if ( $post_id ) {
			$update['post_parent'] = $post_id;
		}
		if ( count( $update ) > 1 ) {
			wp_update_post( $update );
		}

		if ( '' !== $alt_text ) {
			update_post_meta( $attachment_id, '_wp_attachment_image_alt', $alt_text );
		}

		return array(
			'attachment_id' => $attachment_id,
			'url'           => (string) wp_get_attachment_url( $attachment_id ),
			'title'         => (string) get_the_title( $attachment_id ),
			'alt_text'      => (string) get_post_meta( $attachment_id, '_wp_attachment_image_alt', true ),
			'mime_type'     => (string) get_post_mime_type( $attachment_id ),
		);
	}
}
