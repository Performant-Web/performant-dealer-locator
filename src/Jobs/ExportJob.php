<?php
/**
 * The job that writes the CSV export in batches (SPEC F3).
 *
 * @package Performant\DealerLocator
 */

namespace Performant\DealerLocator\Jobs;

use Performant\DealerLocator\Core\Jobs;
use Performant\DealerLocator\CustomFields;
use Performant\DealerLocator\Dataset;
use Performant\DealerLocator\DealerType;
use Performant\DealerLocator\Hours;
use Performant\DealerLocator\Export;
use Performant\DealerLocator\Import\Mapper;

/**
 * Phase one gives every dealer a key; phase two appends rows. 500 dealers or the deadline per batch.
 */
final class ExportJob {

	public const NAME       = 'export';
	public const BATCH_SIZE = 500;
	public const TIME_LIMIT = 20;

	/**
	 * Register the job and watch for the end of a run.
	 */
	public static function init(): void {
		self::register();
		add_action( 'perfdealer_job_finished', array( self::class, 'on_finished' ), 10, 2 );
	}

	/**
	 * Register the job on the runner.
	 */
	public static function register(): void {
		Jobs::register(
			self::NAME,
			array(
				'callback'   => array( self::class, 'batch' ),
				'time_limit' => self::TIME_LIMIT,
			)
		);
	}

	/**
	 * The job's first state.
	 *
	 * @return array<string,mixed>
	 */
	public static function initial_state(): array {
		return array(
			'phase' => 'keys',
			'after' => 0,
			'file'  => '',
			'rows'  => 0,
			'done'  => false,
		);
	}

	/**
	 * One batch.
	 *
	 * @param array<string,mixed> $state    The job state.
	 * @param float               $deadline microtime() to stop at.
	 * @return array<string,mixed>
	 */
	public static function batch( array $state, float $deadline ): array {
		Dataset::batch_began();
		$state += self::initial_state();
		if ( 'keys' === $state['phase'] ) {
			return self::keys_batch( $state, $deadline );
		}
		return self::rows_batch( $state, $deadline );
	}

	/**
	 * Save `d<id>` on dealers without a key.
	 *
	 * @param array<string,mixed> $state    State.
	 * @param float               $deadline Deadline.
	 * @return array<string,mixed>
	 * @throws \RuntimeException When the folder can't be written.
	 */
	private static function keys_batch( array $state, float $deadline ): array {
		$ids = self::ids_after( (int) $state['after'] );
		foreach ( $ids as $id ) {
			if ( '' === (string) get_post_meta( $id, '_perfdealer_key', true ) ) {
				update_post_meta( $id, '_perfdealer_key', 'd' . $id );
			}
			$state['after'] = $id;
			if ( microtime( true ) >= $deadline ) {
				break;
			}
		}
		if ( count( $ids ) >= self::BATCH_SIZE || ( array() !== $ids && microtime( true ) >= $deadline && $state['after'] < max( $ids ) ) ) {
			return self::more( $state );
		}
		$folder = Export::folder();
		if ( is_wp_error( $folder ) ) {
			throw new \RuntimeException( esc_html( $folder->get_error_message() ) );
		}
		$state['file']  = strtolower( wp_generate_password( 32, false ) ) . '.csv';
		$state['phase'] = 'rows';
		$state['after'] = 0;
		Dataset::resume();
		self::append( $folder . '/' . $state['file'], array( "\xEF\xBB\xBF" ), self::columns() );
		return self::more( $state );
	}

	/**
	 * Append up to 500 dealers' rows.
	 *
	 * @param array<string,mixed> $state    State.
	 * @param float               $deadline Deadline.
	 * @return array<string,mixed>
	 * @throws \RuntimeException When the file can't be written.
	 */
	private static function rows_batch( array $state, float $deadline ): array {
		$folder = Export::folder();
		if ( is_wp_error( $folder ) ) {
			throw new \RuntimeException( esc_html( $folder->get_error_message() ) );
		}
		$ids = self::ids_after( (int) $state['after'] );
		$h   = fopen( $folder . '/' . $state['file'], 'ab' ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		if ( false === $h ) {
			throw new \RuntimeException( 'The export file could not be written.' );
		}
		foreach ( $ids as $id ) {
			fputcsv( $h, array_map( array( Export::class, 'guard' ), self::cells( $id ) ), ',', '"', '' );
			$state['after'] = $id;
			++$state['rows'];
			if ( microtime( true ) >= $deadline ) {
				break;
			}
		}
		fclose( $h ); // phpcs:ignore WordPress.WP.AlternativeFunctions

		if ( ( array() !== $ids && $state['after'] < max( $ids ) ) || count( $ids ) >= self::BATCH_SIZE ) {
			return self::more( $state );
		}
		$previous = Export::last();
		update_option(
			Export::OPTION,
			array(
				'file'    => $state['file'],
				'created' => time(),
				'rows'    => $state['rows'],
			),
			false
		);
		if ( null !== $previous && $previous['file'] !== $state['file'] ) {
			Export::delete_file( (string) $previous['file'] );
		}
		$state['done'] = true;
		return array(
			'state'    => $state,
			'done'     => true,
			'progress' => array(
				'done'  => $state['rows'],
				'total' => $state['rows'],
			),
		);
	}

	/**
	 * The export's columns: the CSV fields with `custom_<key>` after description, before private_email (F11).
	 *
	 * @return string[]
	 */
	private static function columns(): array {
		$custom = array();
		foreach ( CustomFields::all() as $field ) {
			$custom[] = 'custom_' . $field['key'];
		}
		$at = (int) array_search( 'private_email', Mapper::FIELDS, true );
		return array_merge( array_slice( Mapper::FIELDS, 0, $at ), $custom, array_slice( Mapper::FIELDS, $at ) );
	}

	/**
	 * One dealer's cells in columns() order.
	 *
	 * @param int $id Dealer.
	 * @return string[]
	 */
	private static function cells( int $id ): array {
		$meta  = static fn( string $name ): string => (string) get_post_meta( $id, '_perfdealer_' . $name, true );
		$coord = static fn( string $name ): string => is_numeric( $meta( $name ) ) ? number_format( (float) $meta( $name ), 6, '.', '' ) : '';
		$terms = wp_get_object_terms( $id, DealerType::TAXONOMY, array( 'fields' => 'names' ) );
		$terms = is_array( $terms ) ? array_map( static fn( $t ) => html_entity_decode( (string) $t, ENT_QUOTES | ENT_HTML5, 'UTF-8' ), $terms ) : array();
		sort( $terms );
		$cells = array();
		$week  = Hours::decode( $meta( 'hours_week' ) );
		foreach ( self::columns() as $field ) {
			if ( 0 === strpos( $field, 'custom_' ) ) {
				$cells[] = CustomFields::value( $id, substr( $field, 7 ) );
				continue;
			}
			if ( 0 === strpos( $field, 'hours_' ) && in_array( substr( $field, 6 ), Hours::DAYS, true ) ) {
				$cells[] = array() === $week ? '' : Hours::day_to_text( (array) ( $week[ substr( $field, 6 ) ] ?? array() ) );
				continue;
			}
			switch ( $field ) {
				case 'name':
					$cells[] = html_entity_decode( (string) get_post_field( 'post_title', $id, 'raw' ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
					break;
				case 'latitude':
					$cells[] = $coord( 'lat' );
					break;
				case 'longitude':
					$cells[] = $coord( 'lng' );
					break;
				case 'categories':
					$cells[] = implode( '|', $terms );
					break;
				case 'show_phone':
				case 'show_email':
				case 'show_fax':
				case 'temporarily_closed':
					$cells[] = (int) get_post_meta( $id, '_perfdealer_' . ( 'temporarily_closed' === $field ? 'closed' : $field ), true ) ? '1' : '0';
					break;
				case 'timezone':
					$cells[] = $meta( 'tz' );
					break;
				case 'hours_special':
					$cells[] = Hours::special_to_text( Hours::decode( $meta( 'hours_special' ) ) );
					break;
				default:
					$cells[] = $meta( $field );
			}
		}
		return $cells;
	}

	/**
	 * The next published and draft dealer ids after one, in id order.
	 *
	 * @param int $after Last id done.
	 * @return int[]
	 */
	private static function ids_after( int $after ): array {
		global $wpdb;
		$ids = $wpdb->get_col( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->prepare(
				"SELECT ID FROM {$wpdb->posts} WHERE post_type = %s AND post_status IN ('publish','draft') AND ID > %d ORDER BY ID ASC LIMIT %d",
				DealerType::POST_TYPE,
				$after,
				self::BATCH_SIZE
			)
		);
		return array_map( 'intval', (array) $ids );
	}

	/**
	 * Keep going.
	 *
	 * @param array<string,mixed> $state State.
	 * @return array<string,mixed>
	 */
	private static function more( array $state ): array {
		return array(
			'state'    => $state,
			'progress' => array(
				'done'  => (int) $state['rows'],
				'total' => 0,
			),
		);
	}

	/**
	 * Write one row to a new file.
	 *
	 * @param string   $path   File.
	 * @param string[] $prefix Raw first bytes.
	 * @param string[] $header Header cells.
	 * @throws \RuntimeException When the file can't be written.
	 */
	private static function append( string $path, array $prefix, array $header ): void {
		$h = fopen( $path, 'ab' ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		if ( false === $h ) {
			throw new \RuntimeException( 'The export file could not be written.' );
		}
		fwrite( $h, implode( '', $prefix ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		fputcsv( $h, $header, ',', '"', '' );
		fclose( $h ); // phpcs:ignore WordPress.WP.AlternativeFunctions
	}

	/**
	 * A run ended: allow builds again, and drop the partial file unless it finished.
	 *
	 * @param string              $name   Job name.
	 * @param array<string,mixed> $status Job status.
	 */
	public static function on_finished( $name, $status ): void {
		if ( self::NAME !== $name ) {
			return;
		}
		$result = (array) $status['result'];
		if ( 'keys' === ( $result['phase'] ?? '' ) ) {
			Dataset::resume();
		}
		if ( empty( $result['done'] ) && ! empty( $result['file'] ) ) {
			Export::delete_file( (string) $result['file'] );
		}
	}
}
