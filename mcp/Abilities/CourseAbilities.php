<?php
/**
 * Tutor MCP course tools.
 *
 * @package Tutor\Mcp
 * @author  Themeum <support@themeum.com>
 * @link    https://themeum.com
 * @since   4.3.0
 */

namespace Tutor\Mcp\Abilities;

defined( 'ABSPATH' ) || exit;

use Tutor\Models\CourseModel;
use Tutor\Mcp\Support\AbilityFactory;
use Tutor\Mcp\Support\Pagination;
use Tutor\Mcp\Support\Permissions;
use Tutor\Mcp\Support\RestBridge;
use TUTOR\Course;
use TUTOR\REST_Course;
use TUTOR\User;

/**
 * Course tool registration and execute handlers.
 *
 * @since 4.3.0
 */
class CourseAbilities {

	/**
	 * Register course abilities.
	 *
	 * @since 4.3.0
	 *
	 * @return void
	 */
	public function register(): void {
		AbilityFactory::tool(
			'tutor-mcp/get-course',
			'tutor-mcp-courses',
			__( 'Get Course', 'tutor' ),
			__( 'Fetch course additional info by ID (same as REST course detail).', 'tutor' ),
			array(
				'type'       => 'object',
				'required'   => array( 'course_id' ),
				'properties' => array(
					'course_id' => array(
						'type'    => 'integer',
						'minimum' => 1,
					),
				),
			),
			static function ( array $input ): bool {
				return Permissions::can_edit_course( absint( $input['course_id'] ?? 0 ) );
			},
			array( $this, 'get_course' )
		);

		AbilityFactory::tool(
			'tutor-mcp/search-courses',
			'tutor-mcp-courses',
			__( 'Search Courses', 'tutor' ),
			__( 'Paginated course list. Supports status, search, author, orderby, and comma-separated category/tag names.', 'tutor' ),
			array(
				'type'       => 'object',
				'properties' => array(
					'page'       => array(
						'type'    => 'integer',
						'minimum' => 1,
						'default' => 1,
					),
					'per_page'   => array(
						'type'    => 'integer',
						'minimum' => 1,
						'maximum' => 50,
						'default' => 20,
					),
					'status'     => array(
						'type' => 'string',
						'enum' => array( 'publish', 'draft', 'pending', 'private', 'trash', 'any' ),
					),
					'search'     => array( 'type' => 'string' ),
					'author'     => array(
						'type'    => 'integer',
						'minimum' => 1,
					),
					'order'      => array(
						'type' => 'string',
						'enum' => array( 'ASC', 'DESC', 'asc', 'desc' ),
					),
					'orderby'    => array(
						'type' => 'string',
						'enum' => array( 'title', 'date', 'modified', 'ID', 'name', 'author', 'menu_order' ),
					),
					'categories' => array(
						'type'        => 'string',
						'description' => __( 'Comma-separated course category names.', 'tutor' ),
					),
					'tags'       => array(
						'type'        => 'string',
						'description' => __( 'Comma-separated course tag names.', 'tutor' ),
					),
				),
			),
			static function (): bool {
				return Permissions::can_manage_courses();
			},
			array( $this, 'search_courses' )
		);

		AbilityFactory::tool(
			'tutor-mcp/get-course-contents',
			'tutor-mcp-courses',
			__( 'Get Course Contents', 'tutor' ),
			__( 'Topics and nested lessons/quizzes/assignments (same as REST course contents).', 'tutor' ),
			array(
				'type'       => 'object',
				'required'   => array( 'course_id' ),
				'properties' => array(
					'course_id' => array(
						'type'    => 'integer',
						'minimum' => 1,
					),
				),
			),
			static function ( array $input ): bool {
				return Permissions::can_edit_course( absint( $input['course_id'] ?? 0 ) );
			},
			array( $this, 'get_course_contents' )
		);

		AbilityFactory::tool(
			'tutor-mcp/create-course',
			'tutor-mcp-courses',
			__( 'Create Course', 'tutor' ),
			__( 'Create a draft/pending course (never publishes). Do not publish unless the user explicitly asks — then use set-course-status with confirm=true. Always tell the user the course is in draft/pending mode.', 'tutor' ),
			array(
				'type'       => 'object',
				'required'   => array( 'title' ),
				'properties' => array(
					'title'   => array( 'type' => 'string' ),
					'content' => array( 'type' => 'string' ),
					'excerpt' => array( 'type' => 'string' ),
				),
			),
			static function (): bool {
				return Permissions::can_manage_courses();
			},
			array( $this, 'create_course' ),
			AbilityFactory::WRITE_HINTS
		);

		AbilityFactory::tool(
			'tutor-mcp/update-course',
			'tutor-mcp-courses',
			__( 'Update Course', 'tutor' ),
			__( 'Update course title/content/excerpt/taxonomies. Does not change publish status.', 'tutor' ),
			array(
				'type'       => 'object',
				'required'   => array( 'course_id' ),
				'properties' => array(
					'course_id'         => array(
						'type'    => 'integer',
						'minimum' => 1,
					),
					'title'             => array( 'type' => 'string' ),
					'content'           => array( 'type' => 'string' ),
					'excerpt'           => array( 'type' => 'string' ),
					'course_categories' => array(
						'type'  => 'array',
						'items' => array( 'type' => 'integer' ),
					),
					'course_tags'       => array(
						'type'  => 'array',
						'items' => array( 'type' => 'integer' ),
					),
					'thumbnail_id'      => array(
						'type'    => 'integer',
						'minimum' => 0,
					),
				),
			),
			static function ( array $input ): bool {
				return Permissions::can_edit_course( absint( $input['course_id'] ?? 0 ) );
			},
			array( $this, 'update_course' ),
			AbilityFactory::WRITE_HINTS
		);

		AbilityFactory::tool(
			'tutor-mcp/set-course-status',
			'tutor-mcp-courses',
			__( 'Set Course Status', 'tutor' ),
			__( 'Set course status. Only publish when the user explicitly asks. Publishing requires confirm=true and publish capability.', 'tutor' ),
			array(
				'type'       => 'object',
				'required'   => array( 'course_id', 'status' ),
				'properties' => array(
					'course_id' => array(
						'type'    => 'integer',
						'minimum' => 1,
					),
					'status'    => array(
						'type' => 'string',
						'enum' => array(
							CourseModel::STATUS_DRAFT,
							CourseModel::STATUS_PENDING,
							CourseModel::STATUS_PRIVATE,
							CourseModel::STATUS_PUBLISH,
						),
					),
					'confirm'   => array(
						'type'    => 'boolean',
						'default' => false,
					),
				),
			),
			static function ( array $input ): bool {
				return Permissions::can_edit_course( absint( $input['course_id'] ?? 0 ) );
			},
			array( $this, 'set_course_status' ),
			AbilityFactory::WRITE_HINTS
		);

		AbilityFactory::tool(
			'tutor-mcp/trash-course',
			'tutor-mcp-courses',
			__( 'Trash Course', 'tutor' ),
			__( 'Move a course to trash. Requires confirm=true. Does NOT permanently delete.', 'tutor' ),
			array(
				'type'       => 'object',
				'required'   => array( 'course_id', 'confirm' ),
				'properties' => array(
					'course_id' => array(
						'type'    => 'integer',
						'minimum' => 1,
					),
					'confirm'   => array(
						'type'    => 'boolean',
						'default' => false,
					),
				),
			),
			static function ( array $input ): bool {
				return Permissions::can_trash_course( absint( $input['course_id'] ?? 0 ) );
			},
			array( $this, 'trash_course' ),
			AbilityFactory::DESTRUCTIVE_HINTS
		);
	}

	/**
	 * Get course.
	 *
	 * @since 4.3.0
	 *
	 * @param array $input Input.
	 * @return array|\WP_Error
	 */
	public function get_course( array $input ) {
		$course_id = absint( $input['course_id'] ?? 0 );
		$request   = new \WP_REST_Request( 'GET' );
		$request->set_param( 'id', $course_id );

		$data = RestBridge::unwrap_call(
			static function () use ( $request ) {
				return ( new REST_Course() )->course_detail( $request );
			}
		);
		if ( is_wp_error( $data ) ) {
			return new \WP_Error( 'tutor_mcp_not_found', __( 'Course not found.', 'tutor' ) );
		}

		$post = get_post( $course_id );
		if ( $post instanceof \WP_Post ) {
			$data = array_merge(
				array(
					'ID'           => (int) $post->ID,
					'post_title'   => $post->post_title,
					'post_content' => $post->post_content,
					'post_status'  => $post->post_status,
					'post_name'    => $post->post_name,
					'post_excerpt' => $post->post_excerpt,
					'post_author'  => (int) $post->post_author,
				),
				$data
			);
		}

		return $data;
	}

	/**
	 * Search courses with status/search/author/taxonomy support via REST_Course.
	 *
	 * Admins: all courses. Instructors: own/co-instructed courses only (scope=mine).
	 *
	 * @since 4.3.0
	 *
	 * @param array $input Input.
	 * @return array
	 */
	public function search_courses( array $input ): array {
		$bounds  = Pagination::bounds( $input );
		$request = new \WP_REST_Request( 'GET' );
		$request->set_param( 'paged', $bounds['page'] );
		$request->set_param( 'per_page', $bounds['per_page'] );
		$request->set_param( 'status', sanitize_text_field( (string) ( $input['status'] ?? 'any' ) ) );
		$request->set_param( 'order', sanitize_text_field( (string) ( $input['order'] ?? 'DESC' ) ) );
		$request->set_param( 'orderby', sanitize_text_field( (string) ( $input['orderby'] ?? 'date' ) ) );

		if ( ! empty( $input['search'] ) ) {
			$request->set_param( 'search', sanitize_text_field( (string) $input['search'] ) );
		}
		if ( ! empty( $input['author'] ) ) {
			$request->set_param( 'author', absint( $input['author'] ) );
		}
		if ( ! empty( $input['categories'] ) ) {
			$request->set_param( 'categories', sanitize_text_field( (string) $input['categories'] ) );
		}
		if ( ! empty( $input['tags'] ) ) {
			$request->set_param( 'tags', sanitize_text_field( (string) $input['tags'] ) );
		}
		if ( ! User::is_admin() ) {
			$request->set_param( 'scope', 'mine' );
		}

		$data = RestBridge::unwrap_call(
			static function () use ( $request ) {
				return ( new REST_Course() )->course( $request );
			}
		);

		$posts = array();
		foreach ( (array) ( $data['posts'] ?? array() ) as $post ) {
			if ( ! is_array( $post ) ) {
				continue;
			}

			$author  = $post['post_author'] ?? 0;
			$posts[] = array(
				'ID'          => (int) ( $post['ID'] ?? 0 ),
				'post_title'  => (string) ( $post['post_title'] ?? '' ),
				'post_status' => (string) ( $post['post_status'] ?? '' ),
				'post_date'   => (string) ( $post['post_date'] ?? '' ),
				'post_author' => is_array( $author ) ? (int) ( $author['ID'] ?? 0 ) : (int) $author,
			);
		}

		return array(
			'posts'        => $posts,
			'total_course' => (int) ( $data['total_course'] ?? 0 ),
			'total_page'   => (int) ( $data['total_page'] ?? 0 ),
		);
	}

	/**
	 * Course contents tree.
	 *
	 * @since 4.3.0
	 *
	 * @param array $input Input.
	 * @return array|\WP_Error
	 */
	public function get_course_contents( array $input ) {
		$course_id = absint( $input['course_id'] ?? 0 );
		if ( tutor()->course_post_type !== get_post_type( $course_id ) ) {
			return new \WP_Error( 'tutor_mcp_not_found', __( 'Course not found.', 'tutor' ) );
		}

		$request = new \WP_REST_Request( 'GET' );
		$request->set_param( 'id', $course_id );

		$topics = RestBridge::unwrap_call(
			static function () use ( $request ) {
				return ( new REST_Course() )->course_contents( $request );
			}
		);
		// REST returns 404 when a course has no topics; empty outline is a valid MCP result.
		if ( is_wp_error( $topics ) ) {
			return array(
				'course_id' => $course_id,
				'topics'    => array(),
			);
		}

		return array(
			'course_id' => $course_id,
			'topics'    => is_array( $topics ) ? $topics : array(),
		);
	}

	/**
	 * Create draft/pending course via Course::create_draft_course().
	 *
	 * @since 4.3.0
	 *
	 * @param array $input Input.
	 * @return array|\WP_Error
	 */
	public function create_course( array $input ) {
		$deny = Permissions::allow_write();
		if ( is_wp_error( $deny ) ) {
			return $deny;
		}

		// Match Course create flow: admins get draft; instructors pending unless they can publish.
		$status = CourseModel::STATUS_DRAFT;
		if ( ! User::is_admin() && ! tutor_utils()->get_option( 'instructor_can_publish_course', false ) ) {
			$status = CourseModel::STATUS_PENDING;
		}

		$course_id = Course::create_draft_course(
			array(
				'post_title'   => (string) ( $input['title'] ?? '' ),
				'post_content' => (string) ( $input['content'] ?? '' ),
				'post_excerpt' => (string) ( $input['excerpt'] ?? '' ),
				'post_status'  => $status,
				'post_author'  => get_current_user_id(),
			)
		);
		if ( is_wp_error( $course_id ) ) {
			return $course_id;
		}

		$status_label = CourseModel::STATUS_PENDING === $status
			? __( 'pending review', 'tutor' )
			: __( 'draft', 'tutor' );

		return array(
			'id'          => (int) $course_id,
			'post_status' => $status,
			'message'     => sprintf(
				/* translators: %s: draft or pending review */
				__( 'Course created in %s mode (not published). Tell the user it is unpublished. Only call set-course-status to publish if they explicitly asked.', 'tutor' ),
				$status_label
			),
		);
	}

	/**
	 * Update course fields (no status change) via Course::update_course_data().
	 *
	 * @since 4.3.0
	 *
	 * @param array $input Input.
	 * @return array|\WP_Error
	 */
	public function update_course( array $input ) {
		$deny = Permissions::allow_write();
		if ( is_wp_error( $deny ) ) {
			return $deny;
		}

		$course_id = absint( $input['course_id'] ?? 0 );
		if ( tutor()->course_post_type !== get_post_type( $course_id ) ) {
			return new \WP_Error( 'tutor_mcp_not_found', __( 'Course not found.', 'tutor' ) );
		}
		if ( 'trash' === get_post_status( $course_id ) ) {
			return new \WP_Error( 'tutor_mcp_invalid', __( 'Cannot update a trashed course.', 'tutor' ) );
		}

		$params = array();
		if ( isset( $input['title'] ) ) {
			$params['post_title'] = sanitize_text_field( (string) $input['title'] );
		}
		if ( isset( $input['content'] ) ) {
			$params['post_content'] = wp_kses_post( (string) $input['content'] );
		}
		if ( isset( $input['excerpt'] ) ) {
			$params['post_excerpt'] = sanitize_textarea_field( (string) $input['excerpt'] );
		}
		if ( isset( $input['course_categories'] ) && is_array( $input['course_categories'] ) ) {
			$params['course_categories'] = array_map( 'absint', $input['course_categories'] );
		}
		if ( isset( $input['course_tags'] ) && is_array( $input['course_tags'] ) ) {
			$params['course_tags'] = array_map( 'absint', $input['course_tags'] );
		}
		if ( array_key_exists( 'thumbnail_id', $input ) ) {
			$thumbnail_id = absint( $input['thumbnail_id'] );
			if ( $thumbnail_id > 0 ) {
				if ( 'attachment' !== get_post_type( $thumbnail_id ) || ! wp_attachment_is_image( $thumbnail_id ) ) {
					return new \WP_Error( 'tutor_mcp_invalid', __( 'Invalid thumbnail attachment ID.', 'tutor' ) );
				}
				$is_owner = (int) get_post_field( 'post_author', $thumbnail_id ) === get_current_user_id();
				if ( ! User::is_admin() && ! current_user_can( 'edit_post', $thumbnail_id ) && ! $is_owner ) {
					return new \WP_Error( 'tutor_mcp_forbidden', __( 'You do not have permission to use this attachment.', 'tutor' ) );
				}
			}
			$params['thumbnail_id'] = $thumbnail_id;
		}

		$updated = ( new Course( false ) )->update_course_data( $course_id, $params, false );
		if ( is_wp_error( $updated ) ) {
			return $updated;
		}

		return array( 'id' => (int) $updated );
	}

	/**
	 * Set course status with publish confirm gate.
	 *
	 * @since 4.3.0
	 *
	 * @param array $input Input.
	 * @return array|\WP_Error
	 */
	public function set_course_status( array $input ) {
		$deny = Permissions::allow_write();
		if ( is_wp_error( $deny ) ) {
			return $deny;
		}

		$course_id = absint( $input['course_id'] ?? 0 );
		$status    = sanitize_text_field( (string) ( $input['status'] ?? '' ) );
		$allowed   = array(
			CourseModel::STATUS_DRAFT,
			CourseModel::STATUS_PENDING,
			CourseModel::STATUS_PRIVATE,
			CourseModel::STATUS_PUBLISH,
		);
		if ( tutor()->course_post_type !== get_post_type( $course_id ) ) {
			return new \WP_Error( 'tutor_mcp_not_found', __( 'Course not found.', 'tutor' ) );
		}
		if ( ! in_array( $status, $allowed, true ) ) {
			return new \WP_Error( 'tutor_mcp_invalid', __( 'Invalid course status.', 'tutor' ) );
		}

		if ( in_array( $status, array( CourseModel::STATUS_PUBLISH, CourseModel::STATUS_PRIVATE ), true ) ) {
			if ( empty( $input['confirm'] ) ) {
				return new \WP_Error( 'tutor_mcp_confirm_required', __( 'Publishing requires confirm=true.', 'tutor' ) );
			}
			if ( ! current_user_can( 'publish_tutor_courses' ) && ! User::is_admin() ) {
				return new \WP_Error( 'tutor_mcp_forbidden', __( 'Access Denied', 'tutor' ) );
			}
			$instructor_can_publish = (bool) tutor_utils()->get_option( 'instructor_can_publish_course', false );
			if ( ! User::is_admin() && ! $instructor_can_publish ) {
				$status = CourseModel::STATUS_PENDING;
			}
		}

		$updated = wp_update_post(
			array(
				'ID'          => $course_id,
				'post_status' => $status,
			),
			true
		);
		if ( is_wp_error( $updated ) ) {
			return $updated;
		}

		return array(
			'id'          => $course_id,
			'post_status' => get_post_status( $course_id ),
		);
	}

	/**
	 * Trash a course (soft delete).
	 *
	 * @since 4.3.0
	 *
	 * @param array $input Input.
	 * @return array|\WP_Error
	 */
	public function trash_course( array $input ) {
		$deny = Permissions::allow_write();
		if ( is_wp_error( $deny ) ) {
			return $deny;
		}

		if ( empty( $input['confirm'] ) ) {
			return new \WP_Error( 'tutor_mcp_confirm_required', __( 'Trashing requires confirm=true.', 'tutor' ) );
		}

		$course_id = absint( $input['course_id'] ?? 0 );
		if ( tutor()->course_post_type !== get_post_type( $course_id ) ) {
			return new \WP_Error( 'tutor_mcp_not_found', __( 'Course not found.', 'tutor' ) );
		}

		$result = CourseModel::delete_course( $course_id, false );
		if ( ! $result ) {
			return new \WP_Error( 'tutor_mcp_trash_failed', __( 'Could not trash course.', 'tutor' ) );
		}

		$status = get_post_status( $course_id );

		return array(
			'id'          => $course_id,
			'post_status' => false === $status ? 'deleted' : (string) $status,
		);
	}
}
