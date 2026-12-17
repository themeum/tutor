<?php
/**
 * Multisite aware user meta helper.
 *
 * On multisite `wp_usermeta` is shared by the whole network, so a plain
 * `get_user_meta( $id, '_tutor_instructor_status' )` returns the same value on
 * every site. Data that belongs to a single site (instructor status, course
 * IDs, lesson progress ...) must therefore be stored under a blog-prefixed key,
 * the same way WordPress stores `wp_2_capabilities`.
 *
 * This class only adds the prefix; it does NOT decide which keys are per-site.
 * Pass it per-site keys only. When unsure, use TUTOR\UserMeta::key(), which
 * checks the key against TUTOR_USER_METAS first and then calls this helper.
 *
 * Single-site installs are never touched: every method uses the legacy,
 * un-prefixed key, so no migration is needed there.
 *
 * @package Tutor\Helper
 * @since 4.3.0
 */

namespace Tutor\Helpers;

defined( 'ABSPATH' ) || exit;

/**
 * Class UserMetaHelper
 *
 * @since 4.3.0
 */
class UserMetaHelper {

	/**
	 * Resolve the real user meta key to store or query.
	 *
	 * Use this anywhere a per-site meta key is needed as a string: SQL joins
	 * (pass it as a `%s` placeholder), `delete_metadata()` etc.
	 *
	 * - Single site: returned unchanged.
	 * - Multisite: `{blog_prefix}{meta_key}`, e.g. `wp_2__tutor_instructor_status`.
	 *
	 * Not idempotent: do not pass an already-prefixed key, and do not pass a
	 * network-global key (e.g. `description`).
	 *
	 * @since 4.3.0
	 *
	 * @param string   $meta_key Un-prefixed meta key.
	 * @param int|null $blog_id  Blog ID. Defaults to the current blog.
	 *
	 * @return string
	 */
	public static function key( string $meta_key, ?int $blog_id = null ): string {
		if ( ! is_multisite() ) {
			return $meta_key;
		}

		global $wpdb;
		return $wpdb->get_blog_prefix( $blog_id ) . $meta_key;
	}

	/**
	 * Multisite aware get_user_meta().
	 *
	 * @since 4.3.0
	 *
	 * @param int    $user_id  User ID.
	 * @param string $meta_key Un-prefixed per-site meta key.
	 * @param bool   $single   Return a single value.
	 *
	 * @return mixed
	 */
	public static function get( int $user_id, string $meta_key, bool $single = true ) {
		return get_user_meta( $user_id, self::key( $meta_key ), $single );
	}

	/**
	 * Multisite aware update_user_meta().
	 *
	 * @since 4.3.0
	 *
	 * @param int    $user_id    User ID.
	 * @param string $meta_key   Un-prefixed per-site meta key.
	 * @param mixed  $meta_value Value to store.
	 * @param mixed  $prev_value Optional previous value to replace.
	 *
	 * @return int|bool
	 */
	public static function update( int $user_id, string $meta_key, $meta_value, $prev_value = '' ) {
		return update_user_meta( $user_id, self::key( $meta_key ), $meta_value, $prev_value );
	}

	/**
	 * Multisite aware add_user_meta().
	 *
	 * @since 4.3.0
	 *
	 * @param int    $user_id    User ID.
	 * @param string $meta_key   Un-prefixed per-site meta key.
	 * @param mixed  $meta_value Value to store.
	 * @param bool   $unique     Whether the key must be unique for the user.
	 *
	 * @return int|false
	 */
	public static function add( int $user_id, string $meta_key, $meta_value, bool $unique = false ) {
		return add_user_meta( $user_id, self::key( $meta_key ), $meta_value, $unique );
	}

	/**
	 * Multisite aware delete_user_meta().
	 *
	 * @since 4.3.0
	 *
	 * @param int    $user_id    User ID.
	 * @param string $meta_key   Un-prefixed per-site meta key.
	 * @param mixed  $meta_value Optional value to match.
	 *
	 * @return bool
	 */
	public static function delete( int $user_id, string $meta_key, $meta_value = '' ): bool {
		return delete_user_meta( $user_id, self::key( $meta_key ), $meta_value );
	}
}