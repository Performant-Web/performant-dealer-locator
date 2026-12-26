<?php
/**
 * Settings export and import (SPEC F17): the Display settings and the custom field definitions as a JSON file.
 *
 * @package Performant\DealerLocator
 */

namespace Performant\DealerLocator;

use Performant\DealerLocator\Core\Rest as Base;
use Performant\DealerLocator\Core\Settings;
use WP_Error;

/**
 * Builds the file, reads one back, compares it with the site and applies it through the same rules as POST /settings.
 * It never holds a dealer or a private field.
 */
final class SettingsTransfer {

	public const PLUGIN    = 'performant-dealer-locator';
	public const FORMAT    = 1;
	public const MAX_BYTES = 102400;
	public const FILENAME  = 'performant-dealer-locator-settings.json';

	/**
	 * Settings kept on this site: the geocoder address may hold a key (SPEC §13), "Keep data" is the site's own choice.
	 */
	private const KEPT = array( 'geocoder_url', 'keep_data' );

	/**
	 * The file's content.
	 *
	 * @return array{plugin:string,format:int,settings:array<string,mixed>,fields:array<int,array{key:string,label:string,type:string}>}
	 */
	public static function build(): array {
		return array(
			'plugin'   => self::PLUGIN,
			'format'   => self::FORMAT,
			'settings' => array_diff_key( Settings::all(), array_flip( self::KEPT ) ),
			'fields'   => array_map(
				static fn( array $field ) => array(
					'key'   => $field['key'],
					'label' => $field['label'],
					'type'  => $field['type'],
				),
				CustomFields::all()
			),
		);
	}

	/**
	 * The file as text, as it is downloaded.
	 */
	public static function json(): string {
		return (string) wp_json_encode( self::build(), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
	}

	/**
	 * Check a file's text and, with $apply, store it.
	 *
	 * @param mixed $json  The file's text.
	 * @param bool  $apply Store what passes.
	 * @return array<string,mixed>|WP_Error The answer: applied, changes, ignored, fields, summary.
	 */
	public static function import( $json, bool $apply ) {
		$file = self::read( $json );
		if ( is_wp_error( $file ) ) {
			return $file;
		}
		$plan = self::compare( $file );
		if ( $apply ) {
			$done = self::apply( $plan );
			if ( is_wp_error( $done ) ) {
				return $done;
			}
		}
		return array(
			'applied' => $apply,
			'changes' => $plan['changes'],
			'ignored' => $plan['ignored'],
			'fields'  => array(
				'changed' => $plan['fields_changed'],
				'count'   => is_array( $plan['fields'] ) ? count( $plan['fields'] ) : count( CustomFields::all() ),
			),
			'summary' => self::summary( $plan['changes'], $plan['ignored'] ),
		);
	}

	/**
	 * The decoded file, or the refusal.
	 *
	 * @param mixed $json The file's text.
	 * @return array<string,mixed>|WP_Error
	 */
	private static function read( $json ) {
		if ( is_string( $json ) && strlen( $json ) > self::MAX_BYTES ) {
			return Base::error( 'settings_too_large', __( 'The settings file is larger than 100 KB.', 'performant-dealer-locator' ), 400, 'json' );
		}
		// Decoded once as objects to tell {} from [], then as arrays; json_decode keeps the last of a repeated key.
		if ( ! is_string( $json ) || ! is_object( json_decode( $json ) ) ) {
			return Base::error( 'settings_not_a_file', __( "That isn't a settings file.", 'performant-dealer-locator' ), 400, 'json' );
		}
		$file = (array) json_decode( $json, true );
		if ( self::PLUGIN !== ( $file['plugin'] ?? null ) ) {
			return Base::error( 'settings_other_plugin', __( 'This settings file is from another plugin.', 'performant-dealer-locator' ), 400, 'json' );
		}
		if ( self::FORMAT !== ( $file['format'] ?? null ) ) {
			return Base::error( 'settings_format', __( 'This settings file was made by a newer version of Performant Dealer Locator.', 'performant-dealer-locator' ), 400, 'json' );
		}
		return $file;
	}

	/**
	 * What the file would change, and what it leaves out.
	 *
	 * @param array<string,mixed> $file The decoded file.
	 * @return array{clean:array<string,mixed>,changes:array<int,array<string,mixed>>,ignored:array<int,array{key:string,reason:string}>,fields:array<int,array<string,string>>|null,fields_changed:bool}
	 */
	private static function compare( array $file ): array {
		$input   = isset( $file['settings'] ) && is_array( $file['settings'] ) ? $file['settings'] : array();
		$known   = Settings::defaults();
		$ignored = array();
		foreach ( $input as $key => $value ) {
			if ( ! array_key_exists( $key, $known ) ) {
				$ignored[] = self::ignored( (string) $key, __( 'Unknown setting.', 'performant-dealer-locator' ) );
				unset( $input[ $key ] );
			} elseif ( in_array( $key, self::KEPT, true ) ) {
				$ignored[] = self::ignored( (string) $key, __( 'Not imported: kept on this site.', 'performant-dealer-locator' ) );
				unset( $input[ $key ] );
			}
		}
		$checked = Settings::check( $input );
		foreach ( $checked['errors'] as $key => $reason ) {
			$ignored[] = self::ignored( $key, $reason );
		}
		$changes = array();
		foreach ( $checked['clean'] as $key => $value ) {
			$from = Settings::get( $key );
			if ( $from !== $value ) {
				$changes[] = array(
					'key'  => $key,
					'from' => $from,
					'to'   => $value,
				);
			}
		}
		$fields = null;
		if ( isset( $file['fields'] ) && is_array( $file['fields'] ) ) {
			$fields = CustomFields::check( $file['fields'] );
			if ( is_wp_error( $fields ) ) {
				$ignored[] = self::ignored( 'fields', $fields->get_error_message() );
				$fields    = null;
			}
		}
		return array(
			'clean'          => $checked['clean'],
			'changes'        => $changes,
			'ignored'        => $ignored,
			'fields'         => $fields,
			'fields_changed' => null !== $fields && CustomFields::all() !== $fields,
		);
	}

	/**
	 * Store the checked values, then tell Pro and others which keys changed.
	 *
	 * @param array<string,mixed> $plan From compare().
	 * @return true|WP_Error
	 */
	private static function apply( array $plan ) {
		$saved = Settings::save( $plan['clean'] );
		if ( is_wp_error( $saved ) ) {
			return $saved;
		}
		$changed = array_column( $plan['changes'], 'key' );
		if ( $plan['fields_changed'] ) {
			$saved = CustomFields::save( $plan['fields'] );
			if ( is_wp_error( $saved ) ) {
				return $saved;
			}
			$changed[] = 'fields';
		}
		/**
		 * Fires after a settings file was applied (SPEC F17).
		 *
		 * @param string[] $changed The setting keys that changed, and 'fields' when the custom field definitions did.
		 */
		do_action( 'perfdealer_settings_imported', $changed );
		return true;
	}

	/**
	 * One ignored entry.
	 *
	 * @param string $key    Key.
	 * @param string $reason Why.
	 * @return array{key:string,reason:string}
	 */
	private static function ignored( string $key, string $reason ): array {
		return array(
			'key'    => $key,
			'reason' => $reason,
		);
	}

	/**
	 * "9 settings change, 1 is ignored: <reason>".
	 *
	 * @param array<int,array<string,mixed>>             $changes Changes.
	 * @param array<int,array{key:string,reason:string}> $ignored Ignored.
	 */
	private static function summary( array $changes, array $ignored ): string {
		$count = count( $changes );
		/* translators: %d: number of settings the file changes */
		$text  = sprintf( _n( '%d setting changes', '%d settings change', $count, 'performant-dealer-locator' ), $count );
		$count = count( $ignored );
		if ( 0 === $count ) {
			return $text;
		}
		/* translators: %d: number of settings in the file that are not imported */
		$text .= ', ' . sprintf( _n( '%d is ignored', '%d are ignored', $count, 'performant-dealer-locator' ), $count );
		// With one, its reason fits on the line; with more, the list below the summary carries them.
		return 1 === $count ? $text . ': ' . $ignored[0]['reason'] : $text;
	}
}
