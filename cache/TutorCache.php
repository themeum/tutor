<?php
/**
 * A run-time cache management for tutor.
 *
 * @package Tutor\Cache
 * @author Themeum <support@themeum.com>
 * @link https://themeum.com
 * @since 2.1.9
 */
namespace Tutor\Cache;

/**
 * TutorCache class
 *
 * On multisite every key is transparently namespaced by the current blog ID, so
 * data cached for one site is never served after `switch_to_blog()` to another.
 * Callers keep using plain keys; single-site installs are unchanged.
 *
 * @since 2.1.9
 */
final class TutorCache {
	/**
	 * Store instance once and provide it for entire lifecycle
	 *
	 * @since 2.1.9
	 *
	 * @var self
	 */
	private static $instance = null;

	/**
	 * Hold all run-time cache data.
	 *
	 * @since 2.1.9
	 *
	 * @var array
	 */
	private $data = array();

	// Prevent to make instance
	private function __construct(){}
	// Prevent to clone instance
	private function __clone(){}

	/**
	 * Get the current class instance.
	 *
	 * @since 2.1.9
	 * @return self
	 */
	public static function getInstance() {
		if ( is_null( self::$instance ) ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Namespace a cache key by the current blog on multisite.
	 *
	 * Resolved on every call (not stored) so it follows switch_to_blog() /
	 * restore_current_blog(). Returns the key unchanged on a single site.
	 *
	 * @since 4.3.0
	 *
	 * @param string|int $key Cache key.
	 *
	 * @return string|int
	 */
	private static function scope_key( $key ) {
		if ( ! is_multisite() ) {
			return $key;
		}

		return 'blog_' . get_current_blog_id() . ':' . $key;
	}

	/**
	 * Check valid cache key.
	 *
	 * @since 2.1.9
	 *
	 * @param string $key cache key.
	 *
	 * @return boolean
	 */
	public function is_valid_key( $key ) {
		if ( is_int( $key ) ) {
			return true;
		}

		if ( is_string( $key ) && trim( $key ) !== '' ) {
			return true;
		}

		return false;
	}

	/**
	 * Get cache data by key.
	 *
	 * @since 2.1.9
	 *
	 * @param string $key cache key.
	 * @param mixed  $default default value if key does not exit.
	 *
	 * @return mixed
	 */
	public static function get( $key, $default = false ) {
		$instance = self::getInstance();
		if ( ! $instance->is_valid_key( $key ) ) {
			return false;
		}

		$key = self::scope_key( $key );

		if ( array_key_exists( $key, $instance->data ) ) {
			return $instance->data[ $key ];
		}

		return $default;
	}

	/**
	 * Set cache data to a cache key.
	 *
	 * @since 2.1.9
	 *
	 * @param string $key cache key.
	 * @param mixed  $value cache value.
	 *
	 * @return void
	 */
	public static function set( $key, $value ) {
		$instance = self::getInstance();
		if ( ! $instance->is_valid_key( $key ) ) {
			return false;
		}

		$instance->data[ self::scope_key( $key ) ] = $value;
	}

	/**
	 * Delete a cache key (current site on multisite).
	 *
	 * @since 4.3.0
	 *
	 * @param string $key cache key.
	 *
	 * @return bool True if the key existed and was removed.
	 */
	public static function delete( $key ): bool {
		$instance = self::getInstance();
		if ( ! $instance->is_valid_key( $key ) ) {
			return false;
		}

		$key = self::scope_key( $key );
		if ( ! array_key_exists( $key, $instance->data ) ) {
			return false;
		}

		unset( $instance->data[ $key ] );
		return true;
	}

	/**
	 * Get all cached data.
	 *
	 * On multisite only the current site's entries are returned, with the
	 * blog namespace stripped, so the result has the same shape as on a
	 * single site.
	 *
	 * @since 2.1.9
	 * @since 4.3.0 Returns the current site's entries on multisite.
	 *
	 * @return array
	 */
	public static function get_all() {
		$data = self::getInstance()->data;
		if ( ! is_multisite() ) {
			return $data;
		}

		$prefix = self::scope_key( '' );
		$length = strlen( $prefix );
		$result = array();
		foreach ( $data as $key => $value ) {
			if ( 0 === strpos( (string) $key, $prefix ) ) {
				$result[ substr( (string) $key, $length ) ] = $value;
			}
		}

		return $result;
	}
}