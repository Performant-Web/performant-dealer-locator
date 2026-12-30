<?php
/**
 * The plugin's REST routes (SPEC §9).
 *
 * @package Performant\DealerLocator
 */

namespace Performant\DealerLocator;

use Performant\DealerLocator\Core\Rest as Base;
use Performant\DealerLocator\Core\Jobs;
use Performant\DealerLocator\Core\Settings;
use Performant\DealerLocator\Import\Mapper;
use Performant\DealerLocator\Import\Runner;
use Performant\DealerLocator\Jobs\LookupJob;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

/**
 * GET /dealers (public, cached by ETag), GET /geocode (public while address search is on) and the admin routes.
 */
final class Rest {

	private const EMPTY = '{"version":"","dealers":[],"categories":[],"countries":{}}';

	/**
	 * Hook up. Called from Plugin::boot().
	 */
	public static function init(): void {
		add_action( 'rest_api_init', array( self::class, 'register' ) );
		add_filter( 'rest_pre_serve_request', array( self::class, 'serve_raw' ), 10, 3 );
	}

	/**
	 * Register the routes.
	 */
	public static function register(): void {
		Base::open( '/dealers', WP_REST_Server::READABLE, array( self::class, 'dealers' ) );
		Base::open( '/geocode', WP_REST_Server::READABLE, array( self::class, 'geocode' ) );
		Base::admin( '/dataset/rebuild', WP_REST_Server::CREATABLE, array( self::class, 'rebuild' ) );
		Base::admin( '/export', WP_REST_Server::CREATABLE, array( self::class, 'start_export' ) );
		Base::admin( '/export/file', WP_REST_Server::READABLE, array( self::class, 'export_file' ) );
		Base::admin( '/import', WP_REST_Server::CREATABLE, array( self::class, 'upload' ) );
		Base::admin( '/import/dry-run', WP_REST_Server::CREATABLE, array( self::class, 'dry_run' ) );
		Base::admin( '/import/run', WP_REST_Server::CREATABLE, array( self::class, 'run_import' ) );
		Base::admin( '/jobs/cancel', WP_REST_Server::CREATABLE, array( self::class, 'cancel' ) );
		Base::admin( '/status', WP_REST_Server::READABLE, array( self::class, 'status' ) );
		Base::admin( '/settings', WP_REST_Server::CREATABLE, array( self::class, 'save_settings' ) );
		Base::admin( '/settings/export', WP_REST_Server::READABLE, array( self::class, 'export_settings' ) );
		Base::admin( '/settings/import', WP_REST_Server::CREATABLE, array( self::class, 'import_settings' ) );
		Base::admin( '/fields', WP_REST_Server::CREATABLE, array( self::class, 'save_fields' ) );
		Base::admin( '/geocode-dealer', WP_REST_Server::CREATABLE, array( self::class, 'geocode_dealer' ) );
		Base::admin( '/lookup', WP_REST_Server::CREATABLE, array( self::class, 'lookup' ) );
	}

	/**
	 * "Look up missing locations" (F5 use 2): 202 with the run's size, 200 when none wait, 409 when busy.
	 *
	 * @return WP_REST_Response|\WP_Error
	 */
	public static function lookup() {
		$total = Runner::busy() ? -1 : LookupJob::start();
		if ( $total < 0 ) {
			return Base::error( 'busy', __( 'Another import, export or lookup is running. Wait for it to finish, or cancel it.', 'performant-dealer-locator' ), 409 );
		}
		if ( 0 === $total ) {
			return new WP_REST_Response( array( 'started' => false, 'remain' => 0 ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
		}
		return new WP_REST_Response( array( 'started' => true, 'total' => $total ), 202 ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
	}

	/**
	 * Start the CSV export; 409 when busy, 500 when the folder can't be written.
	 *
	 * @return WP_REST_Response|\WP_Error
	 */
	public static function start_export() {
		$started = Export::start();
		return true === $started ? new WP_REST_Response( array( 'started' => true ), 202 ) : $started;
	}

	/**
	 * The last export's download: the headers here, the bytes in serve_raw().
	 *
	 * @return WP_REST_Response|\WP_Error
	 */
	public static function export_file() {
		$path = Export::downloadable();
		if ( null === $path ) {
			return Base::error( 'no_export', __( 'No export file is ready. Export again.', 'performant-dealer-locator' ), 404 );
		}
		$response = new WP_REST_Response( array( 'file' => $path ) );
		$response->header( 'Content-Type', 'text/csv; charset=UTF-8' );
		$response->header( 'Content-Disposition', 'attachment; filename="dealers-' . wp_date( 'Y-m-d' ) . '.csv"' );
		$response->header( 'Cache-Control', 'no-store' );
		$response->header( 'X-Content-Type-Options', 'nosniff' );
		return $response;
	}

	/**
	 * Store the uploaded CSV and answer with its columns.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|\WP_Error
	 */
	public static function upload( WP_REST_Request $request ) {
		/**
		 * The PHP upload entry, or nothing.
		 *
		 * @var array<string,mixed>|null $file
		 */
		$file = $request->get_file_params()['file'] ?? null;
		if ( ! is_array( $file ) || UPLOAD_ERR_NO_FILE === (int) ( $file['error'] ?? UPLOAD_ERR_NO_FILE ) ) {
			return Base::error( 'no_file', __( 'Choose a CSV file to upload.', 'performant-dealer-locator' ), 400, 'file' );
		}
		if ( in_array( (int) $file['error'], array( UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE ), true ) ) {
			return Base::error( 'file_too_large', __( 'The file is larger than 5 MB.', 'performant-dealer-locator' ), 400, 'file' );
		}
		if ( UPLOAD_ERR_OK !== (int) $file['error'] || ! is_string( $file['tmp_name'] ) || '' === $file['tmp_name'] ) {
			return Base::error( 'upload_failed', __( "The file didn't arrive. Try uploading it again.", 'performant-dealer-locator' ), 400, 'file' );
		}
		$stored = Runner::store_upload( $file['tmp_name'] );
		if ( is_wp_error( $stored ) ) {
			return $stored;
		}
		$stored['fields'] = Mapper::FIELDS;
		return new WP_REST_Response( $stored );
	}

	/**
	 * Start a dry run of a stored file with the owner's mapping.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|\WP_Error
	 */
	public static function dry_run( WP_REST_Request $request ) {
		$body = (array) $request->get_json_params();
		$body = array() === $body ? (array) $request->get_body_params() : $body;
		$path = Runner::stored_path( (string) ( $body['file'] ?? '' ) );
		if ( null === $path ) {
			return Base::error( 'no_file', __( 'Upload the file again: it was removed after 24 hours or never arrived.', 'performant-dealer-locator' ), 400, 'file' );
		}
		$mapping = array();
		foreach ( (array) ( $body['mapping'] ?? array() ) as $index => $field ) {
			$mapping[ (int) $index ] = is_string( $field ) && '' !== $field ? $field : null;
		}
		$started = Runner::start_dry_run( $path, $mapping );
		return true === $started ? new WP_REST_Response( array( 'started' => true ), 202 ) : $started;
	}

	/**
	 * Start the import the last dry run described.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|\WP_Error
	 */
	public static function run_import( WP_REST_Request $request ) {
		$body   = (array) $request->get_json_params();
		$report = Runner::report();
		$path   = is_array( $report ) ? (string) $report['path'] : '';
		$result = Runner::start_run( $path, ! empty( $body['delete_missing'] ) );
		return true === $result ? new WP_REST_Response( array( 'started' => true ), 202 ) : $result;
	}

	/**
	 * Ask the running import, export or lookup to stop.
	 */
	public static function cancel(): WP_REST_Response {
		foreach ( array( 'import', 'export', LookupJob::NAME ) as $name ) {
			if ( Jobs::is_running( $name ) ) {
				Jobs::cancel( $name );
				return new WP_REST_Response( array( 'cancelled' => $name ) );
			}
		}
		return new WP_REST_Response( array( 'cancelled' => null ) );
	}

	/**
	 * Job progress, the status line and the reports; nothing private.
	 */
	public static function status(): WP_REST_Response {
		$jobs = array();
		foreach ( array( 'import', 'export', 'dataset', LookupJob::NAME ) as $name ) {
			$jobs[ $name ] = array_diff_key( Jobs::status( $name ), array( 'result' => 1 ) );
		}
		$report = Runner::report();
		if ( is_array( $report ) ) {
			$report['file'] = basename( (string) $report['path'] );
			unset( $report['path'], $report['md5'] );
		}
		$last   = Export::last();
		$export = array(
			'ready'   => null !== Export::downloadable(),
			'created' => $last ? (int) $last['created'] : null,
			'rows'    => $last ? (int) $last['rows'] : null,
			'name'    => $last ? 'dealers-' . wp_date( 'Y-m-d', (int) $last['created'] ) . '.csv' : null,
		);
		return new WP_REST_Response(
			array(
				'header' => Status::line(),
				'jobs'   => $jobs,
				'busy'   => Runner::busy(),
				'import' => $report,
				'mode'   => Runner::mode(),
				'export' => $export,
				'lookup' => LookupJob::last(),
			)
		);
	}

	/**
	 * Save the settings in the JSON body; 400 with the field when one is wrong.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|\WP_Error
	 */
	public static function save_settings( WP_REST_Request $request ) {
		$body = $request->get_json_params();
		$done = Settings::save( is_array( $body ) ? $body : array() );
		return true === $done ? new WP_REST_Response( Settings::all() ) : $done;
	}

	/**
	 * The settings file (F17), sent as built by serve_raw().
	 */
	public static function export_settings(): WP_REST_Response {
		$response = new WP_REST_Response( SettingsTransfer::json() );
		$response->header( 'Content-Disposition', 'attachment; filename="' . SettingsTransfer::FILENAME . '"' );
		$response->header( 'Cache-Control', 'no-store' );
		return $response;
	}

	/**
	 * Check a settings file's text (json) and, with apply, store it (F17); 400 when it isn't ours.
	 *
	 * @param WP_REST_Request $request Request with json and apply.
	 * @return WP_REST_Response|\WP_Error
	 */
	public static function import_settings( WP_REST_Request $request ) {
		$answer = SettingsTransfer::import( $request->get_param( 'json' ), in_array( $request->get_param( 'apply' ), array( true, 1, '1', 'true' ), true ) );
		return is_wp_error( $answer ) ? $answer : new WP_REST_Response( $answer );
	}

	/**
	 * Save the custom field definitions (F11); 400 with the row's index when one is wrong.
	 *
	 * @param WP_REST_Request $request Request with fields.
	 * @return WP_REST_Response|\WP_Error
	 */
	public static function save_fields( WP_REST_Request $request ) {
		$body = $request->get_json_params();
		$rows = is_array( $body ) && isset( $body['fields'] ) && is_array( $body['fields'] ) ? $body['fields'] : array();
		$done = CustomFields::save( $rows );
		return true === $done ? new WP_REST_Response( array( 'fields' => CustomFields::all() ) ) : $done;
	}

	/**
	 * The stored public data: 304 on a matching ETag, otherwise the stored JSON as is.
	 *
	 * @param WP_REST_Request $request Request; the optional lang picks a language when a multilingual plugin is active.
	 * @return WP_REST_Response|\WP_Error
	 */
	public static function dealers( WP_REST_Request $request ) {
		$lang = '';
		if ( Multilingual::active() ) {
			$lang = (string) $request->get_param( 'lang' );
			if ( '' === $lang ) {
				$lang = Multilingual::default();
			} elseif ( ! in_array( $lang, Multilingual::languages(), true ) ) {
				return Base::error( 'bad_lang', __( 'Unknown language.', 'performant-dealer-locator' ), 400, 'lang' );
			}
		}
		$version = Dataset::version( $lang );
		if ( '' === $version ) {
			$response = new WP_REST_Response( self::EMPTY );
			$response->header( 'Cache-Control', 'no-store' );
			return $response;
		}
		$etag = '"' . $version . '"';
		if ( self::matches( (string) $request->get_header( 'if_none_match' ), $etag ) ) {
			$response = new WP_REST_Response( null, 304 );
		} else {
			$response = new WP_REST_Response( Dataset::get( $lang ) );
		}
		$response->header( 'ETag', $etag );
		$response->header( 'Cache-Control', 'public, max-age=300' );
		return $response;
	}

	/**
	 * Start a rebuild, or note that another is needed when one runs.
	 */
	public static function rebuild(): WP_REST_Response {
		Dataset::changed();
		return new WP_REST_Response( array( 'started' => true ), 202 );
	}

	/**
	 * "Find on map" (F5 use 1): one lookup for the editor's address; 409 while the lookup job runs.
	 *
	 * @param WP_REST_Request $request Request with address1, address2, city, region, postcode, country.
	 * @return WP_REST_Response|\WP_Error
	 */
	public static function geocode_dealer( WP_REST_Request $request ) {
		if ( Jobs::is_running( LookupJob::NAME ) ) {
			return Base::error( 'busy', __( 'The location lookup is running. Wait for it to finish, or cancel it.', 'performant-dealer-locator' ), 409 );
		}
		$fields = array();
		foreach ( array_keys( Geocoder::ADDRESS_LIMITS ) as $name ) {
			$value           = $request->get_param( $name );
			$fields[ $name ] = is_scalar( $value ) ? (string) $value : '';
		}
		return new WP_REST_Response( Geocoder::find_dealer( $fields ) );
	}

	/**
	 * Visitor address search (F5 use 3): 404 while it is off, 400 for a bad length, 429 over the limits.
	 * Public and without a nonce, so a cached page still works.
	 *
	 * @param WP_REST_Request $request Request with q.
	 * @return WP_REST_Response|\WP_Error
	 */
	public static function geocode( WP_REST_Request $request ) {
		if ( ! Settings::get( 'address_search' ) ) {
			return Base::error( 'address_search_off', __( 'Address search is off.', 'performant-dealer-locator' ), 404 );
		}
		$query  = $request->get_param( 'q' );
		$result = Geocoder::visitor( is_scalar( $query ) ? (string) $query : '' );
		if ( 'bad_query' === ( $result['refused'] ?? '' ) ) {
			return Base::error( 'bad_query', __( 'Type between 3 and 100 characters.', 'performant-dealer-locator' ), 400, 'q' );
		}
		if ( isset( $result['refused'] ) ) {
			return Base::error( 'busy', __( 'Address search is busy. Try again in a minute.', 'performant-dealer-locator' ), 429 );
		}
		return new WP_REST_Response( $result );
	}

	/**
	 * Send the stored JSON string (and the settings file) as it is, not decoded and encoded again.
	 *
	 * @param bool             $served  Whether already served.
	 * @param WP_REST_Response $result  Result.
	 * @param WP_REST_Request  $request Request.
	 * @return bool
	 */
	public static function serve_raw( $served, $result, $request ) {
		if ( ! $served && '/' . Base::NAMESPACE . '/export/file' === $request->get_route() && 200 === $result->get_status() ) {
			$path = (string) ( (array) $result->get_data() )['file'];
			foreach ( $result->get_headers() as $name => $value ) {
				header( $name . ': ' . $value );
			}
			readfile( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions
			return true;
		}
		$raw = array( '/' . Base::NAMESPACE . '/dealers', '/' . Base::NAMESPACE . '/settings/export' );
		if ( $served || ! in_array( $request->get_route(), $raw, true ) || ! is_string( $result->get_data() ) ) {
			return $served;
		}
		header( 'Content-Type: application/json; charset=UTF-8' );
		echo $result->get_data(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Our own JSON: escaped-on-output public fields, or the owner's own settings file.
		return true;
	}

	/**
	 * Whether an If-None-Match header names this ETag (a weak prefix is accepted).
	 *
	 * @param string $header If-None-Match.
	 * @param string $etag   The quoted ETag.
	 */
	private static function matches( string $header, string $etag ): bool {
		foreach ( explode( ',', $header ) as $candidate ) {
			$candidate = trim( $candidate );
			if ( str_starts_with( $candidate, 'W/' ) ) {
				$candidate = substr( $candidate, 2 );
			}
			if ( $candidate === $etag ) {
				return true;
			}
		}
		return false;
	}
}
