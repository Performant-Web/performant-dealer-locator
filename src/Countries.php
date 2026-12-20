<?php
/**
 * The ISO 3166-1 country list.
 *
 * @package Performant\DealerLocator
 */

namespace Performant\DealerLocator;

/**
 * Codes and names from src/data/countries.php (SPEC F1). Serves the editor, the import and the public data.
 */
final class Countries {

	/**
	 * Code => name in the site's language, in English-name order.
	 *
	 * @var array<string,string>|null
	 */
	private static ?array $translated = null;

	/**
	 * Code => English name.
	 *
	 * @var array<string,string>|null
	 */
	private static ?array $english = null;

	/**
	 * Every country, code => name in the site's language.
	 *
	 * @return array<string,string>
	 */
	public static function all(): array {
		if ( null === self::$translated ) {
			self::$translated = self::load();
		}
		return self::$translated;
	}

	/**
	 * The name in the site's language.
	 *
	 * @param string $code Two-letter code.
	 * @return string Empty when unknown.
	 */
	public static function name( string $code ): string {
		return self::all()[ strtoupper( trim( $code ) ) ] ?? '';
	}

	/**
	 * The untranslated English name (the geocoder's address uses it).
	 *
	 * @param string $code Two-letter code.
	 * @return string Empty when unknown.
	 */
	public static function english( string $code ): string {
		return self::english_names()[ strtoupper( trim( $code ) ) ] ?? '';
	}

	/**
	 * Every English name, code => name.
	 *
	 * @return array<string,string>
	 */
	private static function english_names(): array {
		if ( null === self::$english ) {
			$keep          = static fn( $translation, $text, $domain ) => 'performant-dealer-locator' === $domain ? $text : $translation;
			add_filter( 'gettext', $keep, PHP_INT_MAX, 3 );
			self::$english = self::load();
			remove_filter( 'gettext', $keep, PHP_INT_MAX );
		}
		return self::$english;
	}

	/**
	 * Find a code from a code, an English name or a name in the site's language, ignoring case.
	 *
	 * @param string $text Text from an import cell.
	 * @return string Two-letter code, or empty when none matches.
	 */
	public static function code_for( string $text ): string {
		$text = trim( $text );
		if ( '' === $text ) {
			return '';
		}
		$all = self::all();
		if ( 2 === strlen( $text ) && isset( $all[ strtoupper( $text ) ] ) ) {
			return strtoupper( $text );
		}
		$needle = mb_strtolower( $text );
		foreach ( array( self::english_names(), $all ) as $names ) {
			foreach ( $names as $code => $name ) {
				if ( mb_strtolower( $name ) === $needle ) {
					return (string) $code;
				}
			}
		}
		return '';
	}

	/**
	 * Read the data file.
	 *
	 * @return array<string,string>
	 */
	private static function load(): array {
		return require PERFDEALER_DIR . '/src/data/countries.php';
	}
}
