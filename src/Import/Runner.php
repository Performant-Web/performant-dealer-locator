<?php
/**
 * Starts a CSV dry run or import and reports on it (SPEC F2). The work is in Jobs\ImportJob.
 *
 * @package Performant\DealerLocator
 */

namespace Performant\DealerLocator\Import;

use Performant\DealerLocator\Core\Jobs;
use Performant\DealerLocator\Dataset;
use Performant\DealerLocator\DealerType;
use Performant\DealerLocator\Export;
use Performant\DealerLocator\Jobs\ImportJob;
use WP_Error;

/**
 * The callers check capabilities (SPEC §8); this class does not.
 */
final class Runner {

	private const REPORT_KEYS = array( 'mode', 'path', 'md5', 'mapping', 'has_key_column', 'delete_missing', 'added', 'updated', 'unchanged', 'skipped', 'duplicates', 'warnings', 'skipped_rows', 'warning_rows', 'not_in_file', 'trashed', 'unlocated', 'rows_done' );

	/**
	 * Check an uploaded file and keep it in the protected folder under a random name.
	 *
	 * @param string $tmp_path The uploaded temporary file.
	 * @return array{file:string,columns:list<array{index:int,header:string,field:?string}>}|WP_Error
	 */
	public static function store_upload( string $tmp_path ) {
		$ok = Parser::check( $tmp_path );
		if ( true !== $ok ) {
			return $ok;
		}
		$folder = Export::folder();
		if ( is_wp_error( $folder ) ) {
			return $folder;
		}
		$name  = strtolower( wp_generate_password( 32, false ) ) . '.csv';
		$path  = $folder . '/' . $name;
		$moved = rename( $tmp_path, $path ) || copy( $tmp_path, $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		if ( ! $moved ) {
			return new WP_Error( 'perfdealer_upload_failed', __( "The file didn't arrive. Try uploading it again.", 'performant-dealer-locator' ), array( 'status' => 400 ) );
		}
		if ( file_exists( $tmp_path ) ) {
			wp_delete_file( $tmp_path );
		}
		$header  = Parser::read( $path, array( 'offset' => 0, 'line' => 1 ), 0 )['header']; // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing
		$columns = array();
		foreach ( Mapper::detect( $header ) as $index => $field ) {
			$columns[] = array(
				'index'  => (int) $index,
				'header' => (string) $header[ $index ],
				'field'  => $field,
			);
		}
		return array(
			'file'    => $name,
			'columns' => $columns,
		);
	}

	/**
	 * The path of a stored upload by its basename, or null when the name is wrong or the file is gone.
	 *
	 * @param string $file Basename from store_upload().
	 */
	public static function stored_path( string $file ): ?string {
		$folder = Export::folder();
		if ( 1 !== preg_match( '/^[a-z0-9]{32}\.csv$/', $file ) || is_wp_error( $folder ) || ! is_file( $folder . '/' . $file ) ) {
			return null;
		}
		return $folder . '/' . $file;
	}

	/**
	 * Delete an import file, only when it is one of the stored uploads.
	 *
	 * @param string $path Absolute path.
	 */
	public static function delete_stored( string $path ): void {
		if ( '' !== $path && self::stored_path( basename( $path ) ) === $path ) {
			wp_delete_file( $path );
		}
	}

	/**
	 * Start a dry run: nothing is written.
	 *
	 * @param string             $path    Absolute path of the uploaded file.
	 * @param array<int,?string> $mapping Column index => field or null.
	 * @return true|WP_Error
	 */
	public static function start_dry_run( string $path, array $mapping ) {
		$ok = Parser::check( $path );
		if ( true === $ok ) {
			$ok = Mapper::validate_mapping( $mapping );
		}
		if ( true !== $ok ) {
			return $ok;
		}
		if ( self::busy() ) {
			return self::busy_error();
		}
		$state = self::initial_state( 'dry', $path, $mapping, false, array() );
		foreach ( self::ignored_columns( $path, $mapping ) as $message ) {
			++$state['warnings'];
			$state['warning_rows'][] = array(
				'line'    => 1,
				'message' => $message,
			);
		}
		return self::launch( $state );
	}

	/**
	 * The dry run's notes for `custom_<key>` columns whose key no field has (SPEC F11).
	 *
	 * @param string             $path    File.
	 * @param array<int,?string> $mapping Mapping.
	 * @return string[]
	 */
	private static function ignored_columns( string $path, array $mapping ): array {
		$header = Parser::read( $path, array( 'offset' => 0, 'line' => 1 ), 0 )['header']; // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing
		$notes  = array();
		foreach ( Mapper::unknown_custom( $header ) as $index => $column ) {
			if ( empty( $mapping[ $index ] ) ) {
				/* translators: 1: the column header, 2: the key */
				$notes[] = sprintf( __( "Column '%1\$s' was ignored: no custom field has the key '%2\$s'.", 'performant-dealer-locator' ), $column['header'], $column['key'] );
			}
		}
		return $notes;
	}

	/**
	 * Start the import the last dry run described.
	 *
	 * @param string $path           Absolute path of the file.
	 * @param bool   $delete_missing Trash dealers whose key is not in the file.
	 * @return true|WP_Error
	 */
	public static function start_run( string $path, bool $delete_missing ) {
		if ( self::busy() ) {
			return self::busy_error();
		}
		$dry = self::last_dry_run( $path );
		if ( null === $dry ) {
			return new WP_Error( 'perfdealer_no_dry_run', __( 'Run the dry run for this file first.', 'performant-dealer-locator' ), array( 'status' => 400 ) );
		}
		$state                 = self::initial_state( 'run', $path, (array) $dry['mapping'], $delete_missing && $dry['has_key_column'], (array) $dry['duplicates'] );
		$state['total']        = (int) $dry['rows_done'];
		$state['duplicate_of'] = (array) ( $dry['duplicate_of'] ?? array() );
		$started               = self::launch( $state );
		if ( true === $started ) {
			Dataset::pause();
		}
		return $started;
	}

	/**
	 * Whether an import, export or lookup is running (one at a time, SPEC §9).
	 */
	public static function busy(): bool {
		foreach ( array( 'import', 'export', 'lookup' ) as $name ) {
			if ( Jobs::is_running( $name ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Whether the import job that is running (or ran last) is a dry run or a run: 'dry', 'run' or null.
	 */
	public static function mode(): ?string {
		$record = get_option( Jobs::OPTION_PREFIX . ImportJob::NAME, array() );
		$mode   = is_array( $record ) && is_array( $record['state'] ?? null ) ? ( $record['state']['mode'] ?? null ) : null;
		return in_array( $mode, array( 'dry', 'run' ), true ) ? $mode : null;
	}

	/**
	 * The last finished dry run's or run's report.
	 *
	 * @return array<string,mixed>|null
	 */
	public static function report(): ?array {
		$status = Jobs::status( ImportJob::NAME );
		$result = $status['result'];
		if ( empty( $result['mode'] ) ) {
			return null;
		}
		$report              = array_intersect_key( $result, array_flip( self::REPORT_KEYS ) );
		$report['cancelled'] = (bool) $status['cancelled'];
		return $report;
	}

	/**
	 * The dry run's report when it can be run for this file.
	 *
	 * @param string $path File path.
	 * @return array<string,mixed>|null
	 */
	private static function last_dry_run( string $path ): ?array {
		$status = Jobs::status( ImportJob::NAME );
		$result = $status['result'];
		if ( 'dry' !== ( $result['mode'] ?? '' ) || empty( $result['complete'] ) || $status['cancelled'] ) {
			return null;
		}
		if ( $result['path'] !== $path || ! is_readable( $path ) || md5_file( $path ) !== $result['md5'] ) {
			return null;
		}
		return $result;
	}

	/**
	 * Start the job.
	 *
	 * @param array<string,mixed> $state Initial state.
	 * @return true|WP_Error
	 */
	private static function launch( array $state ) {
		ImportJob::register();
		return Jobs::start( ImportJob::NAME, $state ) ? true : self::busy_error();
	}

	/**
	 * The error for a second job.
	 */
	private static function busy_error(): WP_Error {
		return new WP_Error( 'perfdealer_busy', __( 'Another import, export or lookup is running. Wait for it to finish, or cancel it.', 'performant-dealer-locator' ), array( 'status' => 409 ) );
	}

	/**
	 * The job's first state.
	 *
	 * @param string             $mode           dry or run.
	 * @param string             $path           File.
	 * @param array<int,?string> $mapping        Mapping.
	 * @param bool               $delete_missing Trash dealers not in the file.
	 * @param int[]              $duplicates     Lines the dry run listed as duplicates.
	 * @return array<string,mixed>
	 */
	private static function initial_state( string $mode, string $path, array $mapping, bool $delete_missing, array $duplicates ): array {
		return array(
			'mode'           => $mode,
			'phase'          => 'rows',
			'path'           => $path,
			'md5'            => (string) md5_file( $path ),
			'mapping'        => $mapping,
			'has_key_column' => in_array( 'key', $mapping, true ),
			'delete_missing' => $delete_missing,
			'next'           => array(
				'offset' => 0,
				'line'   => 1,
			),
			'base'           => DealerType::published_count(),
			'rows_done'      => 0,
			'total'          => 0,
			'added'          => 0,
			'updated'        => 0,
			'unchanged'      => 0,
			'skipped'        => 0,
			'duplicates'     => $duplicates,
			'duplicate_of'   => array(),
			'warnings'       => 0,
			'skipped_rows'   => array(),
			'warning_rows'   => array(),
			'not_in_file'    => null,
			'trashed'        => 0,
			'unlocated'      => 0,
			'keys'           => array(),
			'last'           => array(),
			'complete'       => false,
		);
	}

	/**
	 * Published and draft dealers with a key that the file does not have, in id order.
	 *
	 * @param array<string,int> $keys  Lower-cased keys in the file.
	 * @param int               $limit Most to return, 0 for all.
	 * @return int[]
	 */
	public static function missing_ids( array $keys, int $limit ): array {
		global $wpdb;
		$rows = $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->prepare(
				"SELECT p.ID, k.meta_value AS dkey FROM {$wpdb->posts} p
				INNER JOIN {$wpdb->postmeta} k ON k.post_id = p.ID AND k.meta_key = '_perfdealer_key' AND k.meta_value <> ''
				WHERE p.post_type = %s AND p.post_status IN ('publish','draft') ORDER BY p.ID ASC",
				DealerType::POST_TYPE
			)
		);
		$ids  = array();
		foreach ( (array) $rows as $row ) {
			if ( isset( $keys[ mb_strtolower( (string) $row->dkey ) ] ) ) {
				continue;
			}
			$ids[] = (int) $row->ID;
			if ( $limit > 0 && count( $ids ) >= $limit ) {
				break;
			}
		}
		return $ids;
	}

	/**
	 * Published dealers without both coordinates.
	 */
	public static function unlocated(): int {
		global $wpdb;
		return (int) $wpdb->get_var( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->prepare(
				"SELECT COUNT(*) FROM {$wpdb->posts} p
				LEFT JOIN {$wpdb->postmeta} a ON a.post_id = p.ID AND a.meta_key = '_perfdealer_lat' AND a.meta_value <> ''
				LEFT JOIN {$wpdb->postmeta} b ON b.post_id = p.ID AND b.meta_key = '_perfdealer_lng' AND b.meta_value <> ''
				WHERE p.post_type = %s AND p.post_status = 'publish' AND ( a.meta_id IS NULL OR b.meta_id IS NULL )",
				DealerType::POST_TYPE
			)
		);
	}
}
