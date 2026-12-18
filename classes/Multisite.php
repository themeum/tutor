<?php
/**
 * Handle multisite support for Tutor LMS.
 *
 * @package TUTOR
 * @author Themeum <support@themeum.com>
 * @link https://themeum.com
 * @since 4.2.5
 */

namespace TUTOR;

defined( 'ABSPATH' ) || exit;

use Tutor\Database\TableManager;

/**
 * Class Multisite
 *
 * @since 4.2.5
 */
class Multisite {

	/**
	 * Constructor.
	 *
	 * @since 4.2.5
	 */
	public function __construct() {
		if ( ! is_multisite() ) {
			return;
		}

		add_action( 'wp_initialize_site', array( $this, 'on_initialize_site' ), 10, 2 );
		add_action( 'wp_uninitialize_site', array( $this, 'on_uninitialize_site' ), 5 );
		add_action( 'init', array( $this, 'maybe_provision_current_site' ), 1 );
		add_action( 'init', array( $this, 'ensure_admin_capabilities' ) );
	}

	/**
	 * Initialize Tutor on a newly created subsite.
	 *
	 * @since 4.2.5
	 *
	 * @param \WP_Site $site New site object.
	 * @param array    $args Setup arguments.
	 *
	 * @return void
	 */
	public function on_initialize_site( \WP_Site $site, array $args = array() ): void {
		if ( ! function_exists( 'is_plugin_active_for_network' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}

		if ( ! is_plugin_active_for_network( plugin_basename( TUTOR_FILE ) ) ) {
			return;
		}

		$blog_id = (int) $site->blog_id;

		self::run_in_site(
			$blog_id,
			function () use ( $blog_id, $site ) {
				self::provision_site();

				/**
				 * Action fired after a subsite is initialized with Tutor LMS.
				 *
				 * @param int      $blog_id Blog ID.
				 * @param \WP_Site $site    Site instance.
				 */
				do_action( 'tutor_multisite_subsite_initialized', $blog_id, $site );
			}
		);
	}

	/**
	 * Clean up tables on subsite deletion.
	 *
	 * @since 4.2.5
	 *
	 * @param \WP_Site $site Site being uninitialized.
	 *
	 * @return void
	 */
	public function on_uninitialize_site( \WP_Site $site ): void {
		$blog_id = (int) $site->blog_id;

		/**
		 * Filter whether to drop Tutor tables when a subsite is deleted.
		 *
		 * @param bool $should_drop Whether to drop tables. Default true.
		 * @param int  $blog_id     Blog ID being deleted.
		 */
		if ( apply_filters( 'tutor_multisite_drop_tables_on_delete', true, $blog_id ) ) {
			self::run_in_site( $blog_id, array( TableManager::class, 'drop_tables' ) );
		}

		/**
		 * Action fired after subsite tables have been cleaned up.
		 *
		 * @param int      $blog_id Blog ID.
		 * @param \WP_Site $site    Site instance.
		 */
		do_action( 'tutor_multisite_subsite_deleted', $blog_id, $site );
	}

	/**
	 * Network activation runner.
	 *
	 * Provisions the current site immediately; remaining subsites are lazily
	 * provisioned on their first request via {@see maybe_provision_current_site()}
	 * to avoid timeouts on large networks.
	 *
	 * @since 4.2.5
	 *
	 * @return void
	 */
	public static function activate_network(): void {
		self::provision_site();
	}

	/**
	 * Network uninstall runner to erase Tutor data across all sites in the network.
	 *
	 * @since 4.2.5
	 *
	 * @param bool $should_erase_data Whether to erase all the data related to tutor.
	 *
	 * @return void
	 */
	public static function uninstall_network( bool $should_erase_data = false ): void {
		if ( ! $should_erase_data ) {
			return;
		}

		$site_ids = get_sites(
			array(
				'fields' => 'ids',
				'number' => 0,
			)
		);

		foreach ( $site_ids as $blog_id ) {
			self::run_in_site(
				(int) $blog_id,
				function () use ( $should_erase_data ) {
					Tutor::erase_tutor_data( $should_erase_data );
				}
			);
		}
	}

	/**
	 * Lazily provision the current subsite if Tutor has not been initialized on it yet.
	 *
	 * Covers existing subsites after network activation as well as sites created
	 * while the plugin was inactive.
	 *
	 * @since 4.2.5
	 *
	 * @return void
	 */
	public function maybe_provision_current_site(): void {
		if ( wp_installing() || get_option( 'tutor_version' ) || get_transient( 'tutor_provisioning' ) ) {
			return;
		}

		set_transient( 'tutor_provisioning', 1, MINUTE_IN_SECONDS );
		try {
			self::provision_site();
		} finally {
			delete_transient( 'tutor_provisioning' );
		}
	}

	/**
	 * Ensure administrator users have required Tutor capabilities on the subsite.
	 *
	 * @since 4.2.5
	 *
	 * @return void
	 */
	public function ensure_admin_capabilities(): void {
		if ( User::is_admin() && ! current_user_can( tutor()->instructor_role ) ) {
			$user = wp_get_current_user();
			if ( $user && $user->exists() ) {
				$user->add_cap( 'manage_tutor' );
				$user->add_role( tutor()->instructor_role );
			}
		}
	}

	/**
	 * Create tables and seed defaults for the current site.
	 *
	 * Tables are always created or updated so missing ones are restored.
	 * Default options, roles and pages are seeded only on a fresh install,
	 * so existing settings are never overwritten.
	 *
	 * @since 4.2.5
	 *
	 * @return void
	 */
	private static function provision_site(): void {
		$is_installed = (bool) get_option( 'tutor_version' );

		TableManager::create_core_tables( ! $is_installed );

		if ( $is_installed ) {
			return;
		}

		// Rewrite Flush.
		Permalink::set_permalink_flag();

		// Set scheduler.
		if ( ! wp_next_scheduled( 'tutor_once_in_day_run_schedule' ) ) {
			wp_schedule_event( tutor_time(), 'twicedaily', 'tutor_once_in_day_run_schedule' );
		}

		// Save First activation Time.
		$first_activation_date = get_option( 'tutor_first_activation_time' );
		if ( ! $first_activation_date ) {
			update_option( 'tutor_first_activation_time', tutor_time() );
		}

		update_option( 'tutor_option', Tutor::default_options() );
		Tutor::manage_tutor_roles_and_permissions();
		Tutor::save_data();
		update_option( 'tutor_version', TUTOR_VERSION );
	}

	/**
	 * Run a callback in the context of a given site, always restoring the previous one.
	 *
	 * @since 4.2.5
	 *
	 * @param int      $blog_id  Blog ID.
	 * @param callable $callback Callback to run.
	 *
	 * @return void
	 */
	private static function run_in_site( int $blog_id, callable $callback ): void {
		switch_to_blog( $blog_id );
		try {
			$callback();
		} catch ( \Throwable $e ) {
			error_log(
				sprintf( 'Tutor: site initialization failed for blog ID %d: %s', $blog_id, $e->getMessage() )
			);
		} finally {
			restore_current_blog();
		}
	}

	/**
	 * Get all users of the current blog in multisite.
	 *
	 * @since 4.3.0
	 *
	 * @return array Array of user IDs.
	 */
	public static function get_current_blog_user_ids(): array {
		if ( ! is_multisite() ) {
			return array();
		}

		global $wpdb;
		$capability_key = $wpdb->get_blog_prefix( get_current_blog_id() ) . 'capabilities';
		$user_ids       = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT user_id FROM {$wpdb->usermeta} WHERE meta_key = %s",
				$capability_key
			)
		);

		return array_map( 'intval', $user_ids );
	}

	/**
	 * Get users JOIN SQL for a specific blog.
	 *
	 * @since 4.3.0
	 *
	 * @param int|null $blog_id          Blog ID. Defaults to the current blog.
	 * @param string   $user_table_alias Optional table alias for the users table (e.g. 'u').
	 *
	 * @return string
	 */
	public static function get_blog_users_join_sql( ?int $blog_id = null, string $user_table_alias = '' ): string {
		if ( ! is_multisite() ) {
			return '';
		}

		global $wpdb;

		$blog_id          = $blog_id ?? get_current_blog_id();
		$capability_key   = $wpdb->get_blog_prefix( $blog_id ) . 'capabilities';
		$sanitized_alias  = preg_replace( '/[^a-zA-Z0-9_]/', '', $user_table_alias );
		$user_table       = '' !== $sanitized_alias ? $sanitized_alias : $wpdb->users;

		return $wpdb->prepare(
			"INNER JOIN {$wpdb->usermeta} meta_capability
            ON {$user_table}.ID = meta_capability.user_id
            AND meta_capability.meta_key = %s",
			$capability_key
		);
	}
}
