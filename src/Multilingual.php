<?php
/**
 * WPML and Polylang: registration and language answers (SPEC F18).
 *
 * @package Performant\DealerLocator
 */

namespace Performant\DealerLocator;

/**
 * Detects the active multilingual plugin, registers our post type, taxonomy and strings with it,
 * and answers language questions for the rest of F18. With no such plugin, or one language, it does nothing.
 */
final class Multilingual {

	private const GROUP = 'Performant Dealer Locator';

	/**
	 * True while we read the untranslated labels to register them.
	 *
	 * @var bool
	 */
	private static bool $registering = false;

	/**
	 * Whether the strings were registered in this request.
	 *
	 * @var bool
	 */
	private static bool $registered = false;

	/**
	 * Hook the registration. Detection happens when the hooks run, never when the file loads.
	 */
	public static function init(): void {
		add_action( 'init', array( self::class, 'register' ), 20 );
		add_action( 'activated_plugin', array( self::class, 'on_plugin_change' ) );
		add_action( 'deactivated_plugin', array( self::class, 'on_plugin_change' ) );
		foreach ( array( 'pll_add_language', 'pll_update_language', 'pll_delete_language', 'update_option_icl_sitepress_settings' ) as $hook ) {
			add_action( $hook, array( Dataset::class, 'changed' ) );
		}
	}

	/**
	 * Polylang or WPML was switched on or off: the data needs one store per language, or one again.
	 *
	 * @param string $plugin Plugin file, relative to the plugins directory.
	 */
	public static function on_plugin_change( $plugin ): void {
		if ( in_array( (string) $plugin, array( 'polylang/polylang.php', 'polylang-pro/polylang.php', 'sitepress-multilingual-cms/sitepress.php' ), true ) ) {
			Dataset::changed();
		}
	}

	/**
	 * Register with the active plugin, if any. Safe to call again: filters are not added twice.
	 */
	public static function register(): void {
		if ( ! self::active() ) {
			return;
		}
		if ( 'polylang' === self::plugin() ) {
			self::add_filter_once( 'pll_get_post_types', array( self::class, 'add_post_type' ) );
			self::add_filter_once( 'pll_get_taxonomies', array( self::class, 'add_taxonomy' ) );
			self::add_filter_once( 'pll_copy_post_metas', array( self::class, 'drop_key_meta' ) );
			self::register_strings();
			self::add_filter_once( 'perfdealer_labels', array( self::class, 'translate_labels' ), 20 );
		} else {
			self::register_strings();
			self::add_filter_once( 'perfdealer_labels', array( self::class, 'translate_labels' ), 20 );
		}
	}

	/**
	 * Which plugin answers: 'polylang', 'wpml' or ''. Polylang wins when both are active.
	 */
	public static function plugin(): string {
		if ( function_exists( 'pll_languages_list' ) ) {
			return 'polylang';
		}
		if ( defined( 'ICL_SITEPRESS_VERSION' ) ) {
			return 'wpml';
		}
		return '';
	}

	/**
	 * Whether a multilingual plugin with two or more languages is active.
	 */
	public static function active(): bool {
		return '' !== self::plugin() && count( self::plugin_languages() ) > 1;
	}

	/**
	 * The language codes, default first; one entry when nothing multilingual is active.
	 *
	 * @return string[]
	 */
	public static function languages(): array {
		if ( ! self::active() ) {
			return array( self::default() );
		}
		$codes   = self::plugin_languages();
		$default = self::default();
		return array_values( array_unique( array_merge( array( $default ), $codes ) ) );
	}

	/**
	 * The current language code.
	 */
	public static function current(): string {
		if ( self::active() ) {
			$code = 'polylang' === self::plugin()
				? pll_current_language()
				: apply_filters( 'wpml_current_language', null ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WPML's hook.
			if ( is_string( $code ) && '' !== $code ) {
				return $code;
			}
		}
		return self::default();
	}

	/**
	 * The default language code.
	 */
	public static function default(): string {
		if ( self::active() ) {
			$code = 'polylang' === self::plugin()
				? pll_default_language()
				: apply_filters( 'wpml_default_language', null ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WPML's hook.
			if ( is_string( $code ) && '' !== $code ) {
				return $code;
			}
		}
		$parts = explode( '_', (string) determine_locale() );
		return strtolower( $parts[0] );
	}

	/**
	 * A post's language code, or the default when unknown or nothing multilingual is active.
	 *
	 * @param int $post_id Post ID.
	 */
	public static function post_language( int $post_id ): string {
		if ( self::active() ) {
			if ( 'polylang' === self::plugin() ) {
				$code = pll_get_post_language( $post_id );
			} else {
				$details = apply_filters( 'wpml_post_language_details', null, $post_id ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WPML's hook.
				$code    = is_array( $details ) ? ( $details['language_code'] ?? '' ) : '';
			}
			if ( is_string( $code ) && '' !== $code ) {
				return $code;
			}
		}
		return self::default();
	}

	/**
	 * A page's published translation in the current language, else the page itself (SPEC F18).
	 * The lookup is the multilingual plugin's own; nothing is asked when none is active.
	 *
	 * @param int $page_id Page ID.
	 */
	public static function translated_page( int $page_id ): int {
		if ( $page_id <= 0 || ! self::active() ) {
			return $page_id;
		}
		$lang = self::current();
		if ( 'polylang' === self::plugin() ) {
			$id = function_exists( 'pll_get_post' ) ? pll_get_post( $page_id, $lang ) : 0;
		} else {
			$id = apply_filters( 'wpml_object_id', $page_id, 'page', false, $lang ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WPML's hook.
		}
		$id = is_numeric( $id ) ? (int) $id : 0;
		return $id > 0 && 'publish' === get_post_status( $id ) ? $id : $page_id;
	}

	/**
	 * A language code as a safe part of an option name: lower case, a-z0-9 and "_", 20 characters at most (`fr-CA` is `fr_ca`).
	 *
	 * @param string $code Language code.
	 */
	public static function slug( string $code ): string {
		return substr( (string) preg_replace( '/[^a-z0-9]/', '_', strtolower( $code ) ), 0, 20 );
	}

	/**
	 * The option that holds a language's data: the base name alone when nothing multilingual is active.
	 *
	 * @param string $base Base option name.
	 * @param string $lang Language code; '' is the current language.
	 */
	public static function option( string $base, string $lang = '' ): string {
		if ( ! self::active() ) {
			return $base;
		}
		return $base . '_' . self::slug( '' === $lang ? self::current() : $lang );
	}

	/**
	 * A registered string in a language (used by the per-language data build).
	 *
	 * @param string $text     The original text.
	 * @param string $language Language code.
	 */
	public static function string( string $text, string $language ): string {
		if ( ! self::active() ) {
			return $text;
		}
		if ( 'polylang' === self::plugin() ) {
			return (string) pll_translate_string( $text, $language );
		}
		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WPML's hook.
		return (string) apply_filters( 'wpml_translate_single_string', $text, self::GROUP, self::name( $text ), $language );
	}

	/**
	 * Filter: add the dealer post type to Polylang's translatable types.
	 *
	 * @param array<string,string> $types Types.
	 * @return array<string,string>
	 */
	public static function add_post_type( $types ): array {
		$types                          = (array) $types;
		$types[ DealerType::POST_TYPE ] = DealerType::POST_TYPE;
		return $types;
	}

	/**
	 * Filter: add the category taxonomy to Polylang's translatable taxonomies.
	 *
	 * @param array<string,string> $taxonomies Taxonomies.
	 * @return array<string,string>
	 */
	public static function add_taxonomy( $taxonomies ): array {
		$taxonomies                         = (array) $taxonomies;
		$taxonomies[ DealerType::TAXONOMY ] = DealerType::TAXONOMY;
		return $taxonomies;
	}

	/**
	 * Filter: a new translation must never get another dealer's import key (SPEC F1).
	 *
	 * @param string[] $keys Meta keys.
	 * @return string[]
	 */
	public static function drop_key_meta( $keys ): array {
		return array_values( array_diff( (array) $keys, array( '_perfdealer_key' ) ) );
	}

	/**
	 * Filter: pass each label through the plugin's translation for the current language.
	 *
	 * @param array<string,string> $labels Labels.
	 * @return array<string,string>
	 */
	public static function translate_labels( $labels ): array {
		$labels = (array) $labels;
		if ( self::$registering || ! self::active() ) {
			return $labels;
		}
		foreach ( $labels as $key => $text ) {
			$labels[ $key ] = self::translate_now( (string) $text );
		}
		return $labels;
	}

	/**
	 * Translate one string for the current language.
	 *
	 * @param string $text Original.
	 */
	private static function translate_now( string $text ): string {
		if ( 'polylang' === self::plugin() ) {
			return (string) pll__( $text );
		}
		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WPML's hook.
		return (string) apply_filters( 'wpml_translate_single_string', $text, self::GROUP, self::name( $text ) );
	}

	/**
	 * Register every label and custom field label once.
	 */
	private static function register_strings(): void {
		if ( self::$registered ) {
			return;
		}
		self::$registered  = true;
		self::$registering = true;
		$strings           = Front\Locator::labels();
		self::$registering = false;
		foreach ( CustomFields::all() as $field ) {
			$strings[ 'field_' . $field['key'] ] = (string) $field['label'];
		}
		foreach ( array_unique( $strings ) as $text ) {
			if ( '' === $text ) {
				continue;
			}
			if ( 'polylang' === self::plugin() ) {
				pll_register_string( self::name( $text ), $text, self::GROUP, strlen( $text ) > 80 );
			} else {
				// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WPML's hook.
				do_action( 'wpml_register_single_string', self::GROUP, self::name( $text ), $text );
			}
		}
	}

	/**
	 * A short stable name for a string.
	 *
	 * @param string $text Original.
	 */
	private static function name( string $text ): string {
		return substr( $text, 0, 40 ) . ' ' . substr( md5( $text ), 0, 8 );
	}

	/**
	 * The plugin's language codes.
	 *
	 * @return string[]
	 */
	private static function plugin_languages(): array {
		if ( 'polylang' === self::plugin() ) {
			return array_map( 'strval', (array) pll_languages_list() );
		}
		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WPML's hook.
		$active = apply_filters( 'wpml_active_languages', null, array( 'skip_missing' => 0 ) );
		return is_array( $active ) ? array_map( 'strval', array_keys( $active ) ) : array();
	}

	/**
	 * Add a filter unless already added.
	 *
	 * @param string   $hook     Hook.
	 * @param callable $callback Callback.
	 * @param int      $priority Priority.
	 */
	private static function add_filter_once( string $hook, callable $callback, int $priority = 10 ): void {
		if ( false === has_filter( $hook, $callback ) ) {
			add_filter( $hook, $callback, $priority );
		}
	}
}
