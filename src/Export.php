<?php
/**
 * CSV export: the protected uploads folder, starting a run, and finding the finished file (SPEC F3).
 *
 * @package Performant\DealerLocator
 */

namespace Performant\DealerLocator;

use Performant\DealerLocator\Core\Jobs;
use Performant\DealerLocator\Import\Runner;
use Performant\DealerLocator\Jobs\ExportJob;
use WP_Error;

/**
 * The callers check capabilities (SPEC §8); this class does not. The rows are written by Jobs\ExportJob.
 */
final class Export {

	public const OPTION  = 'perfdealer_export';
	public const MAX_AGE = DAY_IN_SECONDS;

	/**
	 * The folder for import and export files, created with its guard files when missing.
	 *
	 * @return string|WP_Error The path without a trailing slash.
	 */
	public static function folder() {
		$uploads = wp_upload_dir( null, false );
		$path    = $uploads['basedir'] . '/performant-dealer-locator';
		$guards  = array(
			'index.php' => "<?php\n// Silence is golden.\n",
			'.htaccess' => "Require all denied\nDeny from all\n",
		);
		if ( ! is_dir( $path ) ) {
			wp_mkdir_p( $path );
		}
		$ok = is_dir( $path ) && is_writable( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		foreach ( $guards as $name => $content ) {
			if ( $ok && ! file_exists( "$path/$name" ) ) {
				$ok = false !== file_put_contents( "$path/$name", $content ); // phpcs:ignore WordPress.WP.AlternativeFunctions
			}
		}
		if ( ! $ok ) {
			return new WP_Error(
				'perfdealer_folder',
				/* translators: %s: folder path */
				sprintf( __( "The uploads folder isn't writable, so the file couldn't be saved: %s", 'performant-dealer-locator' ), $path ),
				array( 'status' => 500 )
			);
		}
		return $path;
	}

	/**
	 * Start an export.
	 *
	 * @return true|WP_Error
	 */
	public static function start() {
		if ( Runner::busy() ) {
			return new WP_Error( 'perfdealer_busy', __( 'Another import, export or lookup is running. Wait for it to finish, or cancel it.', 'performant-dealer-locator' ), array( 'status' => 409 ) );
		}
		$folder = self::folder();
		if ( is_wp_error( $folder ) ) {
			return $folder;
		}
		ExportJob::register();
		Dataset::pause();
		if ( ! Jobs::start( ExportJob::NAME, ExportJob::initial_state() ) ) {
			Dataset::resume();
			return new WP_Error( 'perfdealer_busy', __( 'Another import, export or lookup is running. Wait for it to finish, or cancel it.', 'performant-dealer-locator' ), array( 'status' => 409 ) );
		}
		return true;
	}

	/**
	 * The last finished export: file (a basename), created (UTC timestamp) and rows.
	 *
	 * @return array<string,mixed>|null
	 */
	public static function last(): ?array {
		$last = get_option( self::OPTION );
		return is_array( $last ) && ! empty( $last['file'] ) ? $last : null;
	}

	/**
	 * The path of the file to offer: null when none, it is gone, or it is older than 24 hours.
	 */
	public static function downloadable(): ?string {
		$last = self::last();
		if ( null === $last || time() - (int) $last['created'] > self::MAX_AGE ) {
			return null;
		}
		$folder = self::folder();
		$path   = is_wp_error( $folder ) ? '' : $folder . '/' . basename( (string) $last['file'] );
		return '' !== $path && is_file( $path ) ? $path : null;
	}

	/**
	 * Delete an export file by its basename.
	 *
	 * @param string $file Basename.
	 */
	public static function delete_file( string $file ): void {
		$folder = self::folder();
		if ( '' !== $file && ! is_wp_error( $folder ) && is_file( $folder . '/' . basename( $file ) ) ) {
			wp_delete_file( $folder . '/' . basename( $file ) );
		}
	}

	/**
	 * Guard a cell against spreadsheet formulas: an apostrophe in front of = + - @, unless it is a plain number.
	 *
	 * @param string $cell Cell text.
	 */
	public static function guard( string $cell ): string {
		if ( '' === $cell || ! in_array( $cell[0], array( '=', '+', '-', '@' ), true ) ) {
			return $cell;
		}
		return 1 === preg_match( '/^[+-]?[0-9]+(\.[0-9]+)?$/', $cell ) ? $cell : "'" . $cell;
	}
}
