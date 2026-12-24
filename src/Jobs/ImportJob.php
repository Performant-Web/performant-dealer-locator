<?php
/**
 * The job that runs a CSV import or its dry run in batches (SPEC F2).
 *
 * @package Performant\DealerLocator
 */

namespace Performant\DealerLocator\Jobs;

use Performant\DealerLocator\Core\Events;
use Performant\DealerLocator\Core\Jobs;
use Performant\DealerLocator\Dataset;
use Performant\DealerLocator\DealerType;
use Performant\DealerLocator\Import\Mapper;
use Performant\DealerLocator\Import\Parser;
use Performant\DealerLocator\Import\Runner;
use Performant\DealerLocator\Import\RowWriter;

/**
 * 200 rows or the deadline per batch. Neither class checks capabilities; the callers do.
 */
final class ImportJob {

	public const NAME       = 'import';
	public const BATCH_SIZE = 200;
	public const TIME_LIMIT = 20;
	private const TRASH_MAX = 500;
	private const LIST_MAX  = 100;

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
	 * One batch.
	 *
	 * @param array<string,mixed> $state    The job state (see Runner::initial_state()).
	 * @param float               $deadline microtime() to stop at.
	 * @return array<string,mixed>
	 * @throws \RuntimeException When the file is gone.
	 */
	public static function batch( array $state, float $deadline ): array {
		Dataset::batch_began();
		if ( 'trash' === $state['phase'] ) {
			return self::trash_batch( $state );
		}
		$path = (string) $state['path'];
		if ( ! is_readable( $path ) ) {
			throw new \RuntimeException( 'The import file is no longer available. Upload it again.' );
		}
		$from = (array) $state['next'];
		$read = Parser::read( $path, $from, self::BATCH_SIZE );
		if ( array() === $read['header'] ) {
			throw new \RuntimeException( 'The import file is no longer available. Upload it again.' );
		}
		$writer = new RowWriter();
		$taken  = 0;
		foreach ( $read['rows'] as $row ) {
			self::row( $state, $writer, $row );
			++$taken;
			if ( microtime( true ) >= $deadline ) {
				break;
			}
		}
		$state['rows_done'] += $taken;
		if ( $taken < count( $read['rows'] ) ) {
			$again         = Parser::read( $path, $from, $taken );
			$state['next'] = $again['next'];
		} else {
			$state['next'] = $read['next'];
		}
		if ( null !== $state['next'] ) {
			return self::more( $state );
		}
		return self::finish_rows( $state );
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
				'done'  => $state['rows_done'],
				'total' => $state['total'],
			),
		);
	}

	/**
	 * Process one row.
	 *
	 * @param array<string,mixed>                $state  State, changed.
	 * @param RowWriter                          $writer Index and writer.
	 * @param array{line:int,cells:list<string>} $row    Row.
	 */
	private static function row( array &$state, RowWriter $writer, array $row ): void {
		$line   = $row['line'];
		$result = Mapper::row( $row['cells'], $state['mapping'] );
		$fields = $result['fields'];
		if ( isset( $fields['key'] ) && is_string( $fields['key'] ) ) {
			$state['keys'][ mb_strtolower( $fields['key'] ) ] = 1;
		}
		if ( 'run' === $state['mode'] && in_array( $line, $state['duplicates'], true ) ) {
			self::skip( $state, $line, self::duplicate_reason( (int) ( $state['duplicate_of'][ $line ] ?? 0 ) ) );
			return;
		}
		if ( null !== $result['error'] ) {
			self::skip( $state, $line, $result['error'] );
			return;
		}
		$id = $writer->match( $fields );
		if ( 0 === $id && $state['base'] + $state['added'] >= DealerType::max() ) {
			/* translators: %s: the dealer limit */
			self::skip( $state, $line, sprintf( __( 'The limit of %s dealers is reached. A developer can raise it with the perfdealer_max_dealers filter.', 'performant-dealer-locator' ), DealerType::max() ) );
			return;
		}
		$checked = $writer->values( $fields, $id );
		foreach ( array_merge( $result['warnings'], $checked['warnings'] ) as $message ) {
			++$state['warnings'];
			if ( count( $state['warning_rows'] ) < self::LIST_MAX ) {
				$state['warning_rows'][] = array(
					'line'    => $line,
					'message' => $message,
				);
			}
		}
		$outcome = self::apply( $state, $writer, $id, $checked['values'], $line );
		if ( 'dry' === $state['mode'] && null !== $outcome ) {
			self::track_duplicate( $state, $line, $outcome, self::token( $id, $fields, $line ) );
		}
	}

	/**
	 * Count the outcome and, in a run, write it.
	 *
	 * @param array<string,mixed> $state  State, changed.
	 * @param RowWriter           $writer Writer.
	 * @param int                 $id     Matched dealer or 0.
	 * @param array<string,mixed> $values Checked values.
	 * @param int                 $line   Line.
	 * @return string|null added, updated or unchanged; null when skipped.
	 */
	private static function apply( array &$state, RowWriter $writer, int $id, array $values, int $line ): ?string {
		$run = 'run' === $state['mode'];
		if ( 0 === $id ) {
			if ( $run && 0 === $writer->create( $values ) ) {
				self::skip( $state, $line, __( 'WordPress could not save this dealer.', 'performant-dealer-locator' ) );
				return null;
			}
			++$state['added'];
			return 'added';
		}
		$changes = $writer->changes( $id, $values );
		if ( array() === $changes ) {
			++$state['unchanged'];
			return 'unchanged';
		}
		if ( $run ) {
			$writer->write( $id, $changes );
		}
		++$state['updated'];
		return 'updated';
	}

	/**
	 * What identifies the dealer a row is about, for the duplicate check.
	 *
	 * @param int                 $id     Matched dealer or 0.
	 * @param array<string,mixed> $fields Fields.
	 * @param int                 $line   Line.
	 */
	private static function token( int $id, array $fields, int $line ): string {
		if ( $id > 0 ) {
			return 'd' . $id;
		}
		if ( isset( $fields['key'] ) && is_string( $fields['key'] ) ) {
			return 'k' . mb_strtolower( $fields['key'] );
		}
		$code = RowWriter::norm_postcode( (string) ( $fields['postcode'] ?? '' ) );
		return '' === $code ? 'l' . $line : 'n' . RowWriter::norm_name( (string) $fields['name'] ) . '|' . $code;
	}

	/**
	 * The later row wins: the earlier one for the same dealer becomes a skipped duplicate.
	 *
	 * The reason is provisional until finish_rows() knows the last line for the dealer.
	 *
	 * @param array<string,mixed> $state   State, changed.
	 * @param int                 $line    Line.
	 * @param string              $outcome Outcome of this line.
	 * @param string              $token   Dealer token.
	 */
	private static function track_duplicate( array &$state, int $line, string $outcome, string $token ): void {
		$displaced = array();
		if ( isset( $state['last'][ $token ] ) ) {
			list( $old_line, $old_outcome, $displaced ) = $state['last'][ $token ];
			if ( 'added' === $old_outcome ) {
				--$state['added'];
			} elseif ( 'updated' === $old_outcome ) {
				--$state['updated'];
			} else {
				--$state['unchanged'];
			}
			$state['duplicates'][] = $old_line;
			$displaced[]           = $old_line;
			self::skip( $state, $old_line, self::duplicate_reason( $line ) );
		}
		$state['last'][ $token ] = array( $line, $outcome, $displaced );
	}

	/**
	 * Each earlier line of a dealer points to the last line for that dealer, the one that is used.
	 *
	 * @param array<string,array{0:int,1:string,2:int[]}> $last Per dealer: last line, its outcome, earlier lines.
	 * @return array<int,int> Earlier line => last line.
	 */
	private static function winners( array $last ): array {
		$winner = array();
		foreach ( $last as $entry ) {
			foreach ( $entry[2] as $line ) {
				$winner[ $line ] = $entry[0];
			}
		}
		return $winner;
	}

	/**
	 * Name the line that is used in the reason of each skipped duplicate.
	 *
	 * @param array<int,array{line:int,reason:string}> $rows   Skipped rows.
	 * @param array<int,int>                           $winner Earlier line => last line.
	 * @return array<int,array{line:int,reason:string}>
	 */
	private static function with_winners( array $rows, array $winner ): array {
		foreach ( $rows as $i => $row ) {
			if ( isset( $winner[ $row['line'] ] ) ) {
				$rows[ $i ]['reason'] = self::duplicate_reason( $winner[ $row['line'] ] );
			}
		}
		return $rows;
	}

	/**
	 * The reason for a duplicate line, naming the line that is used.
	 *
	 * @param int $winner The last line for the dealer.
	 */
	private static function duplicate_reason( int $winner ): string {
		/* translators: %d: line number in the file. */
		return sprintf( __( 'Line %d of this file updates the same dealer; that later line is used.', 'performant-dealer-locator' ), $winner );
	}

	/**
	 * Record a skipped row (the first 100 by line are kept).
	 *
	 * @param array<string,mixed> $state  State, changed.
	 * @param int                 $line   Line.
	 * @param string              $reason Reason.
	 */
	private static function skip( array &$state, int $line, string $reason ): void {
		++$state['skipped'];
		$state['skipped_rows'][] = array(
			'line'   => $line,
			'reason' => $reason,
		);
		usort( $state['skipped_rows'], static fn( $a, $b ) => $a['line'] <=> $b['line'] );
		$state['skipped_rows'] = array_slice( $state['skipped_rows'], 0, self::LIST_MAX );
	}

	/**
	 * All rows are read: close the dry run, or go on to trash dealers that are not in the file.
	 *
	 * @param array<string,mixed> $state State.
	 * @return array<string,mixed>
	 */
	private static function finish_rows( array $state ): array {
		$state['total'] = $state['rows_done'];
		sort( $state['duplicates'] );
		if ( 'dry' === $state['mode'] ) {
			$state['duplicate_of'] = self::winners( $state['last'] );
			$state['skipped_rows'] = self::with_winners( $state['skipped_rows'], $state['duplicate_of'] );
		}
		if ( $state['has_key_column'] ) {
			$state['not_in_file'] = count( Runner::missing_ids( $state['keys'], 0 ) );
		}
		if ( 'run' === $state['mode'] && $state['delete_missing'] ) {
			$state['phase'] = 'trash';
			return self::more( $state );
		}
		return self::done( $state );
	}

	/**
	 * Trash up to 500 dealers whose key is not in the file.
	 *
	 * @param array<string,mixed> $state State.
	 * @return array<string,mixed>
	 */
	private static function trash_batch( array $state ): array {
		$ids = Runner::missing_ids( $state['keys'], self::TRASH_MAX );
		foreach ( $ids as $id ) {
			if ( wp_trash_post( $id ) ) {
				++$state['trashed'];
			}
		}
		if ( count( $ids ) >= self::TRASH_MAX ) {
			return self::more( $state );
		}
		return self::done( $state );
	}

	/**
	 * The last batch: clean the state into the report.
	 *
	 * @param array<string,mixed> $state State.
	 * @return array<string,mixed>
	 */
	private static function done( array $state ): array {
		if ( 'run' === $state['mode'] ) {
			$state['unlocated'] = Runner::unlocated();
		}
		$state['complete'] = true;
		unset( $state['keys'], $state['last'], $state['next'] );
		return array(
			'state'    => $state,
			'done'     => true,
			'progress' => array(
				'done'  => $state['rows_done'],
				'total' => $state['rows_done'],
			),
		);
	}

	/**
	 * A run ended (finished or cancelled): let the public data build again.
	 *
	 * @param string              $name   Job name.
	 * @param array<string,mixed> $status Job status.
	 */
	public static function on_finished( $name, $status ): void {
		if ( self::NAME === $name && 'run' === ( $status['result']['mode'] ?? '' ) ) {
			self::log_summary( (array) $status['result'], (bool) ( $status['cancelled'] ?? false ) );
			Dataset::resume();
			Runner::delete_stored( (string) ( $status['result']['path'] ?? '' ) );
		}
	}

	/**
	 * One summary entry in the event log: counts only, no dealer details or file names.
	 *
	 * @param array<string,mixed> $result    The run's result.
	 * @param bool                $cancelled Whether it was cancelled.
	 */
	private static function log_summary( array $result, bool $cancelled ): void {
		$keys = array( 'added', 'updated', 'unchanged', 'skipped', 'trashed', 'unlocated' );
		$data = array();
		foreach ( $keys as $key ) {
			$data[ $key ] = (int) ( $result[ $key ] ?? 0 );
		}
		$data['cancelled'] = $cancelled;
		$message           = $cancelled
			? sprintf( 'Import cancelled after %d of %d rows.', (int) ( $result['rows_done'] ?? 0 ), (int) ( $result['total'] ?? 0 ) )
			: sprintf( 'Import finished: %d added, %d updated, %d unchanged, %d skipped, %d moved to the trash.', $data['added'], $data['updated'], $data['unchanged'], $data['skipped'], $data['trashed'] );
		Events::record( 'import', $data, 'info', $message );
	}
}
