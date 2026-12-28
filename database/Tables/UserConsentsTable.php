<?php
/**
 * User Consents Table.
 *
 * @package Tutor\Database\Tables
 * @author Themeum <support@themeum.com>
 * @link https://themeum.com
 * @since 4.2.5
 */

namespace Tutor\Database\Tables;

defined( 'ABSPATH' ) || exit;

/**
 * Class UserConsentsTable
 *
 * @since 4.2.5
 */
class UserConsentsTable extends Table {

	/**
	 * Base table name.
	 *
	 * @since 4.2.5
	 *
	 * @var string
	 */
	protected static $table = 'tutor_user_consents';

	/**
	 * Get CREATE TABLE SQL DDL schema.
	 *
	 * @since 4.2.5
	 *
	 * @param bool $include_constraints Whether to include foreign key constraints.
	 *
	 * @return string
	 */
	public static function get_schema( bool $include_constraints = true ): string {
		$table   = static::get_name();
		$collate = static::get_charset_collate();

		return "CREATE TABLE {$table} (
			id BIGINT UNSIGNED AUTO_INCREMENT,
			user_id BIGINT UNSIGNED NULL,
			user_email VARCHAR(190) NOT NULL,
			consent_title VARCHAR(100) NOT NULL,
			label_snapshot TEXT NOT NULL,
			links_snapshot JSON,
			version VARCHAR(20) NOT NULL,
			consent_method VARCHAR(255) NOT NULL,
			ip_address VARCHAR(45),
			user_agent TEXT,
			source VARCHAR(50),
			created_at_gmt DATETIME NOT NULL,
			PRIMARY KEY  (id),
			KEY user_id (user_id),
			KEY consent_title (consent_title),
			KEY created_at_gmt (created_at_gmt)
		) {$collate};";
	}
}
