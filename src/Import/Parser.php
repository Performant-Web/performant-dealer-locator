<?php
/**
 * CSV file to rows (SPEC F2).
 *
 * @package Performant\DealerLocator
 */

namespace Performant\DealerLocator\Import;

use WP_Error;

// phpcs:disable WordPress.WP.AlternativeFunctions.file_system_operations_fread -- Reads a bounded upload in pieces; WP_Filesystem has no streaming read.

/**
 * Checks an uploaded file and reads it in resumable chunks. Never writes to the database.
 */
final class Parser {

	public const MAX_BYTES = 5242880;

	private const BOM = "\xEF\xBB\xBF";

	/**
	 * Check the file by its content (size, text, UTF-8, a header line).
	 *
	 * @param string $path Absolute path.
	 * @return true|WP_Error
	 */
	public static function check( string $path ) {
		$size = is_readable( $path ) ? filesize( $path ) : false;
		if ( false === $size ) {
			return self::not_csv();
		}
		if ( $size > self::MAX_BYTES ) {
			return new WP_Error( 'perfdealer_file_too_large', __( 'The file is larger than 5 MB.', 'performant-dealer-locator' ), array( 'status' => 400 ) );
		}
		$handle = fopen( $path, 'rb' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen
		if ( false === $handle ) {
			return self::not_csv();
		}
		$ok = self::is_text( $handle ) && self::is_utf8( $handle ) && self::has_header( $handle );
		fclose( $handle ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
		return $ok ? true : self::not_csv();
	}

	/**
	 * Read up to $max_rows rows from a position.
	 *
	 * @param string            $path     Absolute path of a file that passed check().
	 * @param array<string,int> $from     Start { offset, line }: { 0, 1 } or a previous `next`.
	 * @param int               $max_rows Most rows to return.
	 * @return array{header:list<string>,delimiter:string,rows:list<array{line:int,cells:list<string>}>,next:?array{offset:int,line:int}}
	 */
	public static function read( string $path, array $from, int $max_rows ): array {
		$result = array(
			'header'    => array(),
			'delimiter' => ',',
			'rows'      => array(),
			'next'      => null,
		);
		$handle = fopen( $path, 'rb' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen
		if ( false === $handle ) {
			return $result;
		}
		$offset = (int) ( $from['offset'] ?? 0 );
		$line   = (int) ( $from['line'] ?? 1 );

		self::skip_bom( $handle );
		$result['delimiter'] = self::detect_delimiter( $handle );
		$header              = fgetcsv( $handle, 0, $result['delimiter'], '"', '' );
		$result['header']    = is_array( $header ) ? array_map( 'strval', $header ) : array();
		if ( $offset > 0 ) {
			fseek( $handle, $offset );
		} else {
			$line = 1 + self::lines( $result['header'] );
		}

		$count = count( $result['header'] );
		$taken = 0;
		while ( $taken < $max_rows ) {
			$cells = fgetcsv( $handle, 0, $result['delimiter'], '"', '' );
			if ( false === $cells ) {
				break;
			}
			$row_line = $line;
			$line    += self::lines( $cells );
			$cells    = array_map( 'strval', $cells );
			if ( '' === implode( '', $cells ) ) {
				continue;
			}
			$cells = array_slice( array_pad( $cells, $count, '' ), 0, $count );

			++$taken;
			$result['rows'][] = array(
				'line'  => $row_line,
				'cells' => $cells,
			);
		}
		if ( false !== fgetc( $handle ) ) {
			$result['next'] = array(
				'offset' => (int) ftell( $handle ) - 1,
				'line'   => $line,
			);
		}
		fclose( $handle ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
		return $result;
	}

	/**
	 * Physical lines a record took: its own plus any line break inside quoted cells.
	 *
	 * @param array<int,mixed> $cells Cells from fgetcsv.
	 */
	private static function lines( array $cells ): int {
		return 1 + substr_count( implode( '', array_map( 'strval', $cells ) ), "\n" );
	}

	/**
	 * Move past a byte-order mark if the file starts with one.
	 *
	 * @param resource $handle Open file.
	 */
	private static function skip_bom( $handle ): void {
		rewind( $handle );
		if ( fread( $handle, 3 ) !== self::BOM ) {
			rewind( $handle );
		}
	}

	/**
	 * The more frequent of , and ; outside quotes in the first line; comma on a tie.
	 *
	 * @param resource $handle Open file, after any byte-order mark.
	 */
	private static function detect_delimiter( $handle ): string {
		$pos    = (int) ftell( $handle );
		$line   = (string) fgets( $handle, 65536 );
		$commas = 0;
		$semis  = 0;
		$quoted = false;
		foreach ( str_split( $line ) as $char ) {
			if ( '"' === $char ) {
				$quoted = ! $quoted;
			} elseif ( ! $quoted && ',' === $char ) {
				++$commas;
			} elseif ( ! $quoted && ';' === $char ) {
				++$semis;
			}
		}
		fseek( $handle, $pos );
		return $semis > $commas ? ';' : ',';
	}

	/**
	 * No NUL byte in the first 8,192 bytes.
	 *
	 * @param resource $handle Open file.
	 */
	private static function is_text( $handle ): bool {
		rewind( $handle );
		return ! str_contains( (string) fread( $handle, 8192 ), "\0" );
	}

	/**
	 * Valid UTF-8 throughout, read in 1 MB pieces.
	 *
	 * @param resource $handle Open file.
	 */
	private static function is_utf8( $handle ): bool {
		rewind( $handle );
		$carry = '';
		while ( true ) {
			$piece = fread( $handle, 1048576 );
			$eof   = false === $piece || '' === $piece;
			$buf   = $carry . ( $eof ? '' : $piece );
			$carry = '';
			if ( '' === $buf ) {
				return true;
			}
			$valid = false;
			// A multibyte character may be cut by the piece's end: hold back up to 3 bytes.
			for ( $cut = 0; $cut <= ( $eof ? 0 : 3 ); $cut++ ) {
				$head = substr( $buf, 0, strlen( $buf ) - $cut );
				if ( mb_check_encoding( $head, 'UTF-8' ) ) {
					$carry = $cut ? substr( $buf, -$cut ) : '';
					$valid = true;
					break;
				}
			}
			if ( ! $valid ) {
				return false;
			}
			if ( $eof ) {
				return true;
			}
		}
	}

	/**
	 * The file has a first line with something in it.
	 *
	 * @param resource $handle Open file.
	 */
	private static function has_header( $handle ): bool {
		self::skip_bom( $handle );
		$delimiter = self::detect_delimiter( $handle );
		$header    = fgetcsv( $handle, 0, $delimiter, '"', '' );
		return is_array( $header ) && '' !== trim( implode( '', array_map( 'strval', $header ) ) );
	}

	/**
	 * The one refusal for "not CSV" and "not UTF-8".
	 */
	private static function not_csv(): WP_Error {
		return new WP_Error(
			'perfdealer_not_csv',
			__( "This isn't a CSV file in UTF-8. In your spreadsheet, save it as CSV UTF-8 and upload that.", 'performant-dealer-locator' ),
			array( 'status' => 400 )
		);
	}
}
