<?php
/**
 * Multisite aware user meta.
 *
 * Hooks WordPress' user meta filters so that every plain get/add/update/delete
 * _user_meta() call on a Tutor-owned key is transparently redirected to the
 * current site's blog-prefixed key on multisite. This covers Tutor, Tutor Pro,
 * addons and third-party code without touching each call site.
 *
 * Which keys are per-site is decided by TUTOR_USER_METAS below (extendable with
 * the `tutor_user_metas` filter). The prefix itself is added by the reusable
 * Tutor\Helpers\UserMetaHelper::key().
 *
 * On a single site nothing is hooked and key() returns the key unchanged, so no
 * migration is needed there.
 *
 * Not covered by the filters (use UserMeta::key() instead):
 * - Raw SQL on the `usermeta` table.
 * - get_user_meta( $user_id ) called without a key (returns all meta).
 *
 * @package Tutor
 * @author Themeum <support@themeum.com>
 * @link https://themeum.com
 * @since 4.3.0
 */

namespace TUTOR;

use Tutor\Helpers\UserMetaHelper;

defined( 'ABSPATH' ) || exit;

/**
 * UserMeta class
 *
 * @since 4.3.0
 */
class UserMeta {

	/**
	 * Every user meta key Tutor owns, stored per site on multisite.
	 *
	 * Each entry is matched as a PREFIX of the meta key, so one entry covers a
	 * key and its dynamic variants: `_tutor_completed_lesson_id_` matches
	 * `_tutor_completed_lesson_id_123`, and `_is_tutor_instructor` also matches
	 * `_is_tutor_instructor_rejected`.
	 *
	 * Deliberately NOT listed (they stay network-global):
	 * - `description`: WordPress core profile field, read un-prefixed by core.
	 * - `RestAuth::KEYS_USER_META_KEY` / `REFRESH_META_KEY`: API credentials that
	 *   RestAuth looks up with raw SQL; add them via the `tutor_user_metas` filter
	 *   only after those queries use key().
	 *
	 * @since 4.3.0
	 */
	const TUTOR_USER_METAS = array(
		// Instructor / student role state.
		'_tutor_instructor_status',
		'_is_tutor_instructor', // Also covers `_is_tutor_instructor_rejected`.
		'_tutor_instructor_approved',
		'tutor_instructor_show_rejection_message',
		User::INSTRUCTOR_APPROVAL_NOTICE_META,
		User::APPLICATION_SOURCE_META,
		User::TUTOR_STUDENT_META,
		'_tutor_instructor_course_id',
		'_tutor_instructor_home_sections_order',
		'_tutor_instructor_home_sections_visibility',

		// Profile.
		'_tutor_profile_', // Photo, bio, job title and social links.
		User::COVER_PHOTO_META,
		User::PHONE_NUMBER_META,
		User::TIMEZONE_META,

		// Dashboard / UI state.
		User::VIEW_MODE_USER_META,
		User::LAST_LOGIN_META,
		User::REVIEW_POPUP_META,
		User::TOUR_COMPLETED_META,
		UserPreference::META_KEY,
		'tutor_inactive_reminded', // Tutor\Ecommerce\EmailController::INACTIVE_REMINDED_META.
		'tutor_zoom_api',

		// Learning data (values are per-site post IDs).
		'_lesson_reading_info',
		'_tutor_course_wishlist',
		'_tutor_completed_lesson_id_',

		// Withdraw settings (the withdraw tables are per-site).
		'_tutor_withdraw_selected_method',
		'_tutor_withdraw_method_data',
	);

	/**
	 * Register the filters. Does nothing on single-site installs.
	 *
	 * There is intentionally no off-switch: SQL that uses key() reads the
	 * prefixed keys, so plain meta calls must be remapped to the same keys.
	 *
	 * @since 4.3.0
	 */
	public function __construct() {
		if ( ! is_multisite() ) {
			return;
		}

		add_filter( 'get_user_metadata', array( __CLASS__, 'compat_get' ), 10, 4 );
		add_filter( 'add_user_metadata', array( __CLASS__, 'compat_add' ), 10, 5 );
		add_filter( 'update_user_metadata', array( __CLASS__, 'compat_update' ), 10, 5 );
		add_filter( 'delete_user_metadata', array( __CLASS__, 'compat_delete' ), 10, 5 );

		// WP_User_Query meta_key / meta_query are built as SQL by core, so remap them up front.
		add_action( 'pre_get_users', array( __CLASS__, 'compat_user_query' ) );
	}

	/**
	 * Get the per-site user meta keys / key prefixes.
	 *
	 * @since 4.3.0
	 *
	 * @return string[]
	 */
	public static function get_metas(): array {
		/**
		 * Filter the user meta keys (matched as prefixes) stored per site on multisite.
		 *
		 * @since 4.3.0
		 *
		 * @param string[] $metas Meta keys / prefixes.
		 */
		return (array) apply_filters( 'tutor_user_metas', self::TUTOR_USER_METAS );
	}

	/**
	 * Whether the given (un-prefixed) meta key holds per-site data.
	 *
	 * @since 4.3.0
	 *
	 * @param string $meta_key Un-prefixed meta key.
	 *
	 * @return bool
	 */
	public static function is_site_scoped( string $meta_key ): bool {
		foreach ( self::get_metas() as $meta ) {
			// Skip empty entries: an empty prefix would match every key.
			if ( is_string( $meta ) && '' !== $meta && 0 === strpos( $meta_key, $meta ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Resolve the real user meta key to store or query.
	 *
	 * Use this anywhere a meta key is needed as a string and you are not sure
	 * whether it is per-site: SQL joins (pass it as a `%s` placeholder),
	 * `delete_metadata()` etc.
	 *
	 * - Single site, or a key not in TUTOR_USER_METAS: returned unchanged.
	 * - Multisite + matched key: prefixed by UserMetaHelper::key(),
	 *   e.g. `wp_2__tutor_instructor_status`.
	 *
	 * Passing an already-prefixed key returns it unchanged (it no longer
	 * matches TUTOR_USER_METAS), so it is safe to call twice.
	 *
	 * @since 4.3.0
	 *
	 * @param string   $meta_key Un-prefixed meta key.
	 * @param int|null $blog_id  Blog ID. Defaults to the current blog.
	 *
	 * @return string
	 */
	public static function key( string $meta_key, ?int $blog_id = null ): string {
		// Cheapest check first so single-site installs never run the filter.
		if ( ! is_multisite() || ! self::is_site_scoped( $meta_key ) ) {
			return $meta_key;
		}

		return UserMetaHelper::key( $meta_key, $blog_id );
	}

	/**
	 * Delete a meta key for every user on EVERY site (legacy key + all blog
	 * prefixed copies). For plugin data reset / uninstall only.
	 *
	 * A plain `WHERE meta_key = '_tutor_instructor_status'` would miss the
	 * prefixed rows on multisite.
	 *
	 * @since 4.3.0
	 *
	 * @param string $meta_key  Un-prefixed meta key, or key prefix when $is_prefix is true.
	 * @param bool   $is_prefix Treat $meta_key as a prefix (e.g. `_tutor_completed_lesson_id_`).
	 *
	 * @return int Number of deleted rows.
	 */
	public static function delete_for_all_sites( string $meta_key, bool $is_prefix = false ): int {
		global $wpdb;

		$wild   = $is_prefix ? '%' : '';
		$legacy = $wpdb->esc_like( $meta_key ) . $wild;

		if ( ! is_multisite() ) {
			//phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$deleted = $wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->usermeta} WHERE meta_key LIKE %s", $legacy ) );
			return (int) $deleted;
		}

		// Blog prefixes look like `{base_prefix}{blog_id}_`, so `{base_prefix}%{meta_key}` matches all of them.
		$scoped = $wpdb->esc_like( $wpdb->base_prefix ) . '%' . $wpdb->esc_like( $meta_key ) . $wild;

		//phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$deleted = $wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->usermeta} WHERE meta_key LIKE %s OR meta_key LIKE %s", $legacy, $scoped ) );
		return (int) $deleted;
	}

	/**
	 * Copy legacy network-global values to the blog-prefixed keys of one site.
	 *
	 * Only users who are members of the site (have `{blog_prefix}capabilities`)
	 * receive a copy, and an existing prefixed value is never overwritten, so it
	 * is safe to run more than once. Legacy rows are left in place.
	 *
	 * Tutor\Core\DB cannot express INSERT ... SELECT (it only has insert() and
	 * insert_multiple()), hence the prepared raw query.
	 *
	 * @since 4.3.0
	 *
	 * @param int|null $blog_id Blog ID. Defaults to the current blog.
	 *
	 * @return int Number of meta rows copied.
	 */
	public static function migrate_legacy_to_site( ?int $blog_id = null ): int {
		if ( ! is_multisite() ) {
			return 0;
		}

		global $wpdb;

		// UserMetaHelper::key() with an empty key returns just the blog prefix.
		$blog_prefix = UserMetaHelper::key( '', $blog_id );
		$caps_key    = $blog_prefix . 'capabilities';

		$patterns = array();
		foreach ( self::get_metas() as $meta ) {
			if ( is_string( $meta ) && '' !== $meta ) {
				$patterns[] = $wpdb->esc_like( $meta ) . '%';
			}
		}

		$copied = 0;
		foreach ( $patterns as $pattern ) {
			//phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$rows = $wpdb->query(
				$wpdb->prepare(
					"INSERT INTO {$wpdb->usermeta} (user_id, meta_key, meta_value)
					SELECT legacy.user_id, CONCAT(%s, legacy.meta_key), legacy.meta_value
					FROM {$wpdb->usermeta} AS legacy
					INNER JOIN {$wpdb->usermeta} AS caps
						ON caps.user_id = legacy.user_id AND caps.meta_key = %s
					LEFT JOIN {$wpdb->usermeta} AS existing
						ON existing.user_id = legacy.user_id
						AND existing.meta_key = CONCAT(%s, legacy.meta_key)
					WHERE legacy.meta_key LIKE %s
						AND existing.umeta_id IS NULL",
					$blog_prefix,
					$caps_key,
					$blog_prefix,
					$pattern
				)
			);
			//phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared

			$copied += (int) $rows;
		}

		return $copied;
	}

	/**
	 * Resolve the blog-prefixed key for a plain per-site key.
	 *
	 * Returns null when no remap is needed (empty key, global key, or a key that
	 * is already prefixed). Returning null for prefixed keys also stops the
	 * filters from re-entering themselves when they call the *_metadata()
	 * functions.
	 *
	 * @since 4.3.0
	 *
	 * @param mixed $meta_key Meta key as received by the core filter.
	 *
	 * @return string|null
	 */
	private static function resolve_key( $meta_key ): ?string {
		if ( ! is_string( $meta_key ) || '' === $meta_key ) {
			return null;
		}

		$scoped = self::key( $meta_key );
		return $scoped === $meta_key ? null : $scoped;
	}

	/**
	 * Short-circuit get_user_meta() for per-site keys.
	 *
	 * Core expects an array of values and takes the first item when $single is
	 * true, so a single value is wrapped in an array.
	 *
	 * @since 4.3.0
	 *
	 * @param mixed  $check    Short-circuit value (null to continue).
	 * @param int    $user_id  User ID.
	 * @param string $meta_key Meta key.
	 * @param bool   $single   Whether a single value is requested.
	 *
	 * @return mixed
	 */
	public static function compat_get( $check, $user_id, $meta_key, $single ) {
		$scoped = null === $check ? self::resolve_key( $meta_key ) : null;
		if ( null === $scoped ) {
			return $check;
		}

		$value = get_metadata( 'user', $user_id, $scoped, $single );
		return $single ? array( $value ) : $value;
	}

	/**
	 * Short-circuit add_user_meta() for per-site keys.
	 *
	 * @since 4.3.0
	 *
	 * @param mixed  $check      Short-circuit value (null to continue).
	 * @param int    $user_id    User ID.
	 * @param string $meta_key   Meta key.
	 * @param mixed  $meta_value Value, already unslashed by core.
	 * @param bool   $unique     Whether the key must be unique.
	 *
	 * @return mixed
	 */
	public static function compat_add( $check, $user_id, $meta_key, $meta_value, $unique ) {
		$scoped = null === $check ? self::resolve_key( $meta_key ) : null;
		if ( null === $scoped ) {
			return $check;
		}

		// Core unslashed the value before the filter and add_metadata() unslashes again.
		return add_metadata( 'user', $user_id, $scoped, wp_slash( $meta_value ), $unique );
	}

	/**
	 * Short-circuit update_user_meta() for per-site keys.
	 *
	 * @since 4.3.0
	 *
	 * @param mixed  $check      Short-circuit value (null to continue).
	 * @param int    $user_id    User ID.
	 * @param string $meta_key   Meta key.
	 * @param mixed  $meta_value Value, already unslashed by core.
	 * @param mixed  $prev_value Optional previous value to replace.
	 *
	 * @return mixed
	 */
	public static function compat_update( $check, $user_id, $meta_key, $meta_value, $prev_value ) {
		$scoped = null === $check ? self::resolve_key( $meta_key ) : null;
		if ( null === $scoped ) {
			return $check;
		}

		// Re-slash the value (see compat_add()); $prev_value is passed through as received.
		return update_metadata( 'user', $user_id, $scoped, wp_slash( $meta_value ), $prev_value );
	}

	/**
	 * Short-circuit delete_user_meta() for per-site keys.
	 *
	 * @since 4.3.0
	 *
	 * @param mixed  $check      Short-circuit value (null to continue).
	 * @param int    $user_id    User ID (0 with $delete_all).
	 * @param string $meta_key   Meta key.
	 * @param mixed  $meta_value Optional value to match, already unslashed by core.
	 * @param bool   $delete_all Delete for all users.
	 *
	 * @return mixed
	 */
	public static function compat_delete( $check, $user_id, $meta_key, $meta_value, $delete_all ) {
		$scoped = null === $check ? self::resolve_key( $meta_key ) : null;
		if ( null === $scoped ) {
			return $check;
		}

		return delete_metadata( 'user', $user_id, $scoped, wp_slash( $meta_value ), $delete_all );
	}

	/**
	 * Remap `meta_key` and `meta_query` keys of a WP_User_Query.
	 *
	 * @since 4.3.0
	 *
	 * @param \WP_User_Query $query User query (passed by reference by core).
	 *
	 * @return void
	 */
	public static function compat_user_query( $query ): void {
		if ( ! $query instanceof \WP_User_Query ) {
			return;
		}

		$vars = &$query->query_vars;

		if ( ! empty( $vars['meta_key'] ) && is_string( $vars['meta_key'] ) ) {
			$vars['meta_key'] = self::key( $vars['meta_key'] );
		}

		if ( ! empty( $vars['meta_query'] ) && is_array( $vars['meta_query'] ) ) {
			$vars['meta_query'] = self::remap_meta_query( $vars['meta_query'] );
		}
	}

	/**
	 * Recursively remap the `key` of every clause in a meta query.
	 *
	 * @since 4.3.0
	 *
	 * @param array $meta_query Meta query (clauses, nested groups and `relation`).
	 *
	 * @return array
	 */
	private static function remap_meta_query( array $meta_query ): array {
		foreach ( $meta_query as $index => $clause ) {
			if ( ! is_array( $clause ) ) {
				continue; // e.g. 'relation' => 'AND'.
			}

			if ( isset( $clause['key'] ) && is_string( $clause['key'] ) ) {
				$meta_query[ $index ]['key'] = self::key( $clause['key'] );
			} else {
				$meta_query[ $index ] = self::remap_meta_query( $clause );
			}
		}

		return $meta_query;
	}
}