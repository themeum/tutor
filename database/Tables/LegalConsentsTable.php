<?php
/**
 * Legal Consents Table.
 *
 * @package Tutor\Database\Tables
 * @author Themeum <support@themeum.com>
 * @link https://themeum.com
 * @since 4.3.0
 */

namespace Tutor\Database\Tables;

defined( 'ABSPATH' ) || exit;

/**
 * Class LegalConsentsTable
 *
 * @since 4.3.0
 */
class LegalConsentsTable extends Table {

	/**
	 * Base table name.
	 *
	 * @since 4.3.0
	 *
	 * @var string
	 */
	protected static $table = 'tutor_legal_consents';

	/**
	 * Get CREATE TABLE SQL DDL schema.
	 *
	 * @since 4.3.0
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
			consent_title VARCHAR(255) NOT NULL,
			display_on TEXT NOT NULL,
			consent_message TEXT NOT NULL,
			consent_map JSON,
			version VARCHAR(20) NOT NULL,
			consent_method VARCHAR(255) NOT NULL,
			is_active TINYINT(1) DEFAULT 1,
			settings JSON,
			created_at_gmt DATETIME NOT NULL,
			updated_at_gmt DATETIME,
			PRIMARY KEY  (id),
			KEY consent_title (consent_title),
			KEY is_active (is_active)
		) {$collate};";
	}
}
