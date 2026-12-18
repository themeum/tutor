<?php
/**
 * Legal Consent Logs Table.
 *
 * @package Tutor\Database\Tables
 * @author Themeum <support@themeum.com>
 * @link https://themeum.com
 * @since 4.2.5
 */

namespace Tutor\Database\Tables;

defined( 'ABSPATH' ) || exit;

/**
 * Class LegalConsentLogsTable
 *
 * @since 4.2.5
 */
class LegalConsentLogsTable extends Table {

	/**
	 * Base table name.
	 *
	 * @since 4.2.5
	 *
	 * @var string
	 */
	protected static $table = 'tutor_legal_consent_logs';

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
			legal_consent_id BIGINT UNSIGNED NOT NULL,
			action VARCHAR(50),
			old_data JSON NULL,
			new_data JSON NULL,
			created_at_gmt DATETIME NOT NULL,
			PRIMARY KEY  (id)
		) {$collate};";
	}
}
