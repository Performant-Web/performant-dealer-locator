<?php
/**
 * WP-CLI: import, export, list, rebuild and geocode (SPEC F8). A person at the shell counts as the owner.
 *
 * @package Performant\DealerLocator
 */

namespace Performant\DealerLocator;

use Performant\DealerLocator\Core\Jobs;
use Performant\DealerLocator\Import\Mapper;
use Performant\DealerLocator\Import\Parser;
use Performant\DealerLocator\Import\Runner;
use Performant\DealerLocator\Jobs\DatasetJob;
use Performant\DealerLocator\Jobs\ExportJob;
use Performant\DealerLocator\Jobs\ImportJob;
use Performant\DealerLocator\Jobs\LookupJob;

/**
 * Each command is a thin wrapper over a static method that returns code, out and err, so PHPUnit can test it.
 */
final class Cli {

	public const COLUMNS = array( 'id', 'key', 'name', 'city', 'region', 'postcode', 'country', 'latitude', 'longitude', 'geo' );

	/**
	 * Import dealers from a CSV file.
	 *
	 * ## OPTIONS
	 *
	 * <file>
	 * : The CSV file.
	 *
	 * [--dry-run]
	 * : Count and report only; change nothing.
	 *
	 * [--delete-missing]
	 * : Move dealers whose key is not in the file to the trash.
	 *
	 * @param array<int,string>   $args       Positional arguments.
	 * @param array<string,mixed> $assoc_args Flags.
	 */
	public function import( $args, $assoc_args ): void {
		$result = self::import_file( (string) $args[0], ! empty( $assoc_args['dry-run'] ), ! empty( $assoc_args['delete-missing'] ) );
		self::finish( $result );
	}

	/**
	 * Export all dealers to a CSV file.
	 *
	 * ## OPTIONS
	 *
	 * <file>
	 * : Where to write the file.
	 *
	 * @param array<int,string>   $args       Positional arguments.
	 * @param array<string,mixed> $assoc_args Flags.
	 */
	public function export( $args, $assoc_args ): void {
		unset( $assoc_args );
		self::finish( self::export_file( (string) $args[0] ) );
	}

	/**
	 * List dealers.
	 *
	 * ## OPTIONS
	 *
	 * [--missing-location]
	 * : Only published dealers without coordinates.
	 *
	 * [--format=<format>]
	 * : table, json or csv. Default table.
	 *
	 * @param array<int,string>   $args       Positional arguments.
	 * @param array<string,mixed> $assoc_args Flags.
	 */
	public function list( $args, $assoc_args ): void {
		unset( $args );
		$format = (string) ( $assoc_args['format'] ?? 'table' );
		$result = self::list_dealers( ! empty( $assoc_args['missing-location'] ), $format );
		if ( 0 === $result['code'] && ( 'table' !== $format || array() !== $result['rows'] ) ) {
			\WP_CLI\Utils\format_items( $format, $result['rows'], self::COLUMNS );
		}
		self::finish( $result );
	}

	/**
	 * Rebuild the public dealer data.
	 *
	 * @param array<int,string>   $args       Positional arguments.
	 * @param array<string,mixed> $assoc_args Flags.
	 */
	public function rebuild( $args, $assoc_args ): void {
		unset( $args, $assoc_args );
		self::finish( self::rebuild_data() );
	}

	/**
	 * Look up missing locations: up to 100 published dealers without one, one call every 1.5 seconds.
	 *
	 * ## OPTIONS
	 *
	 * [--limit=<n>]
	 * : How many dealers to look up, 1 to 100. Default 100.
	 *
	 * @param array<int,string>   $args       Positional arguments.
	 * @param array<string,mixed> $assoc_args Flags.
	 */
	public function geocode( $args, $assoc_args ): void {
		unset( $args );
		self::finish( self::lookup_missing( isset( $assoc_args['limit'] ) ? (string) $assoc_args['limit'] : null ) );
	}

	/**
	 * Print a result and end with its code.
	 *
	 * @param array{code:int,out:string[],err:string[]} $result Result.
	 */
	private static function finish( array $result ): void {
		foreach ( $result['out'] as $line ) {
			\WP_CLI::log( $line );
		}
		foreach ( $result['err'] as $line ) {
			\WP_CLI::error( $line, false );
		}
		\WP_CLI::halt( $result['code'] );
	}

	/**
	 * Build a result.
	 *
	 * @param int      $code Exit code.
	 * @param string[] $out  Lines for stdout.
	 * @param string[] $err  Lines for stderr.
	 * @return array{code:int,out:string[],err:string[]}
	 */
	private static function result( int $code, array $out = array(), array $err = array() ): array {
		return array(
			'code' => $code,
			'out'  => $out,
			'err'  => $err,
		);
	}

	/**
	 * Run a job's batches until it ends.
	 *
	 * @param string $name Job name.
	 */
	public static function drain( string $name ): void {
		while ( Jobs::is_running( $name ) ) {
			Jobs::run( $name );
		}
	}

	/**
	 * Import (or dry-run) a file.
	 *
	 * @param string $file           Path.
	 * @param bool   $dry_only       Stop after the dry run.
	 * @param bool   $delete_missing Trash dealers not in the file.
	 * @return array{code:int,out:string[],err:string[]}
	 */
	public static function import_file( string $file, bool $dry_only, bool $delete_missing ): array {
		Lifecycle::maybe_upgrade();
		CustomFields::register_meta(); // Not hooked on WP-CLI loads, so a plain front-end load costs no query (SPEC §10).
		if ( ! is_file( $file ) ) {
			/* translators: %s: file path */
			return self::result( 2, array(), array( sprintf( __( 'File not found: %s', 'performant-dealer-locator' ), $file ) ) );
		}
		$ok = Parser::check( $file );
		if ( true !== $ok ) {
			return self::result( 1, array(), array( $ok->get_error_message() ) );
		}
		$header  = Parser::read( $file, array( 'offset' => 0, 'line' => 1 ), 0 )['header']; // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing
		$mapping = Mapper::detect( $header );
		$ok      = Mapper::validate_mapping( $mapping );
		if ( true !== $ok ) {
			return self::result( 1, array(), array( $ok->get_error_message() ) );
		}
		$out = array();
		if ( $delete_missing && ! in_array( 'key', $mapping, true ) ) {
			$out[] = __( 'The file has no key column, so --delete-missing is ignored.', 'performant-dealer-locator' );
		}
		$started = Runner::start_dry_run( $file, $mapping );
		if ( true !== $started ) {
			return self::result( 1, array(), array( $started->get_error_message() ) );
		}
		self::drain( ImportJob::NAME );
		$report = self::import_report( $dry_only );
		if ( null === $report ) {
			return self::result( 1, array(), array( (string) ( Jobs::status( ImportJob::NAME )['last_error'] ?? __( 'The import stopped.', 'performant-dealer-locator' ) ) ) );
		}
		if ( $dry_only ) {
			return self::result( 0, array_merge( $out, $report, array( __( 'Dry run finished. Nothing was changed.', 'performant-dealer-locator' ) ) ) );
		}
		$started = Runner::start_run( $file, $delete_missing );
		if ( true !== $started ) {
			return self::result( 1, array(), array( $started->get_error_message() ) );
		}
		self::drain( ImportJob::NAME );
		$report = self::import_report( false );
		if ( null === $report ) {
			return self::result( 1, array(), array( (string) ( Jobs::status( ImportJob::NAME )['last_error'] ?? __( 'The import stopped.', 'performant-dealer-locator' ) ) ) );
		}
		Dataset::resume();
		Dataset::start();
		self::drain( DatasetJob::NAME );
		return self::result( 0, array_merge( $out, $report, array( __( 'Import finished.', 'performant-dealer-locator' ) ) ) );
	}

	/**
	 * The report's lines, or null when the job did not complete.
	 *
	 * @param bool $dry Whether this is the dry run.
	 * @return string[]|null
	 */
	private static function import_report( bool $dry ): ?array {
		$report = Runner::report();
		if ( null === $report || empty( Jobs::status( ImportJob::NAME )['result']['complete'] ) || ! empty( $report['cancelled'] ) ) {
			return null;
		}
		/* translators: 1: added, 2: updated, 3: unchanged, 4: skipped */
		$lines = array( sprintf( __( 'Added: %1$d. Updated: %2$d. Unchanged: %3$d. Skipped: %4$d.', 'performant-dealer-locator' ), $report['added'], $report['updated'], $report['unchanged'], $report['skipped'] ) );
		foreach ( array_slice( (array) $report['skipped_rows'], 0, 100 ) as $row ) {
			/* translators: 1: line number, 2: reason */
			$lines[] = sprintf( __( 'Line %1$d: %2$s', 'performant-dealer-locator' ), (int) $row['line'], (string) $row['reason'] );
		}
		if ( ! $dry && (int) $report['unlocated'] > 0 ) {
			/* translators: %d: number of dealers */
			$lines[] = sprintf( _n( '%d dealer has no location.', '%d dealers have no location.', (int) $report['unlocated'], 'performant-dealer-locator' ), (int) $report['unlocated'] );
		}
		if ( ! $dry && (int) $report['trashed'] > 0 ) {
			/* translators: %d: number of dealers */
			$lines[] = sprintf( __( 'Moved to the trash: %d.', 'performant-dealer-locator' ), (int) $report['trashed'] );
		}
		return $lines;
	}

	/**
	 * Export to a file.
	 *
	 * @param string $file Target path.
	 * @return array{code:int,out:string[],err:string[]}
	 */
	public static function export_file( string $file ): array {
		Lifecycle::maybe_upgrade();
		$dir = dirname( $file );
		if ( ! is_dir( $dir ) || ! is_writable( $dir ) || ( file_exists( $file ) && ! is_writable( $file ) ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions
			/* translators: %s: file path */
			return self::result( 1, array(), array( sprintf( __( "Can't write %s.", 'performant-dealer-locator' ), $file ) ) );
		}
		$started = Export::start();
		if ( true !== $started ) {
			return self::result( 1, array(), array( $started->get_error_message() ) );
		}
		self::drain( ExportJob::NAME );
		$source = Export::downloadable();
		if ( null === $source || ! copy( $source, $file ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions
			$error = (string) ( Jobs::status( ExportJob::NAME )['last_error'] ?? '' );
			/* translators: %s: file path */
			return self::result( 1, array(), array( '' !== $error ? $error : sprintf( __( "Can't write %s.", 'performant-dealer-locator' ), $file ) ) );
		}
		$last = (array) Export::last();
		/* translators: 1: number of dealers, 2: file path */
		return self::result( 0, array( sprintf( __( 'Exported %1$d dealers to %2$s.', 'performant-dealer-locator' ), (int) ( $last['rows'] ?? 0 ), $file ) ) );
	}

	/**
	 * The rows for `list`.
	 *
	 * @param bool   $missing_only Published dealers without coordinates only.
	 * @param string $format       table, json or csv.
	 * @return array{code:int,out:string[],err:string[],rows:array<int,array<string,string>>}
	 */
	public static function list_dealers( bool $missing_only, string $format ): array {
		Lifecycle::maybe_upgrade();
		if ( ! in_array( $format, array( 'table', 'json', 'csv' ), true ) ) {
			/* translators: %s: the format given */
			return self::result( 2, array(), array( sprintf( __( 'Unknown format: %s. Use table, json or csv.', 'performant-dealer-locator' ), $format ) ) ) + array( 'rows' => array() );
		}
		$ids  = get_posts(
			array(
				'post_type'      => DealerType::POST_TYPE,
				'post_status'    => $missing_only ? 'publish' : array( 'publish', 'draft' ),
				'posts_per_page' => -1,
				'orderby'        => 'ID',
				'order'          => 'ASC',
				'fields'         => 'ids',
				'no_found_rows'  => true,
			)
		);
		$rows = array();
		foreach ( $ids as $id ) {
			$id = (int) $id;
			if ( $missing_only && DealerType::is_located( $id ) ) {
				continue;
			}
			$located = DealerType::is_located( $id );
			$geo     = (string) get_post_meta( $id, '_perfdealer_geo', true );
			$rows[]  = array(
				'id'        => (string) $id,
				'key'       => (string) get_post_meta( $id, '_perfdealer_key', true ),
				'name'      => get_the_title( $id ),
				'city'      => (string) get_post_meta( $id, '_perfdealer_city', true ),
				'region'    => (string) get_post_meta( $id, '_perfdealer_region', true ),
				'postcode'  => (string) get_post_meta( $id, '_perfdealer_postcode', true ),
				'country'   => (string) get_post_meta( $id, '_perfdealer_country', true ),
				'latitude'  => $located ? (string) get_post_meta( $id, '_perfdealer_lat', true ) : '',
				'longitude' => $located ? (string) get_post_meta( $id, '_perfdealer_lng', true ) : '',
				'geo'       => '' !== $geo ? $geo : 'none',
			);
		}
		$out = ( array() === $rows && 'table' === $format ) ? array( __( 'No dealers found.', 'performant-dealer-locator' ) ) : array();
		return self::result( 0, $out ) + array( 'rows' => $rows );
	}

	/**
	 * Rebuild the data.
	 *
	 * @return array{code:int,out:string[],err:string[]}
	 */
	public static function rebuild_data(): array {
		Lifecycle::maybe_upgrade();
		Dataset::resume();
		Dataset::start(); // False when a build is already running; that one is run to the end below.
		self::drain( DatasetJob::NAME );
		$build = (array) Dataset::state( 'last_build' );
		if ( 'failed' === ( $build['result'] ?? '' ) ) {
			return self::result( 1, array(), array( (string) ( $build['error'] ?? '' ) ) );
		}
		/* translators: %d: number of dealers */
		return self::result( 0, array( sprintf( __( 'Dealer data rebuilt: %d dealers.', 'performant-dealer-locator' ), (int) ( $build['count'] ?? 0 ) ) ) );
	}

	/**
	 * Run the bulk lookup to the end (F5 use 2). Lines carry counts only, never a dealer's details.
	 *
	 * @param string|null $limit The --limit value, null when absent.
	 * @return array{code:int,out:string[],err:string[]}
	 */
	public static function lookup_missing( ?string $limit ): array {
		Lifecycle::maybe_upgrade();
		if ( null !== $limit && ( 1 !== preg_match( '/^[0-9]{1,3}$/', $limit ) || (int) $limit < 1 || (int) $limit > LookupJob::LIMIT ) ) {
			return self::result( 2, array(), array( __( '--limit must be a whole number from 1 to 100.', 'performant-dealer-locator' ) ) );
		}
		$total = Runner::busy() ? -1 : LookupJob::start( null === $limit ? LookupJob::LIMIT : (int) $limit );
		if ( $total < 0 ) {
			return self::result( 1, array(), array( __( 'Another import, export or lookup is running. Wait for it to finish, or cancel it.', 'performant-dealer-locator' ) ) );
		}
		if ( 0 === $total ) {
			return self::result( 0, array( __( 'No dealers are waiting for a location.', 'performant-dealer-locator' ) ) );
		}
		self::drain( LookupJob::NAME );
		$last = (array) LookupJob::last();
		if ( (int) ( $last['found'] ?? 0 ) + (int) ( $last['failed'] ?? 0 ) > 0 ) {
			self::drain( DatasetJob::NAME ); // The job's end asked for a build; finish it so the public data is current.
		}
		/* translators: 1: dealers found, 2: dealers not found, 3: dealers still without a location */
		$out     = array( sprintf( __( 'Found: %1$d. Not found: %2$d. Still without a location: %3$d.', 'performant-dealer-locator' ), (int) ( $last['found'] ?? 0 ), (int) ( $last['failed'] ?? 0 ), (int) ( $last['remain'] ?? 0 ) ) );
		$stopped = array(
			'blocked' => __( "The map service refused this site's requests. Check its usage policy, or set your own geocoder address.", 'performant-dealer-locator' ),
			'busy'    => __( 'The map service is busy. Try again in a minute.', 'performant-dealer-locator' ),
			'errors'  => __( "The map service didn't answer. Try again later.", 'performant-dealer-locator' ),
		);
		$reason  = (string) ( $last['stopped'] ?? '' );
		if ( '' === $reason ) {
			return self::result( 0, $out );
		}
		return self::result( 1, $out, array( $stopped[ $reason ] ?? __( 'The lookup stopped.', 'performant-dealer-locator' ) ) );
	}
}
