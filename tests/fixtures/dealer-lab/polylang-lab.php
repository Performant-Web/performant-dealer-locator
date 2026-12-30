<?php
/**
 * The lab's Polylang (SPEC §12 v0.3), test-only: a stand-in with only the functions `Multilingual` calls, with Polylang's signatures.
 * Languages `en` (default) and `fr`; the current one is the `lang` query argument, else `en`. A post's language and
 * translation group are post meta `_pllab_lang` and `_pllab_group`. Copied into mu-plugins by tests/e2e/utils/lab.ts; tests/ never ships.
 *
 * @package Performant\DealerLocator
 */

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals -- pll_ names are Polylang's; pllab_ is this file's prefix.

if ( ! function_exists( 'pll_languages_list' ) ) {
	/**
	 * The language codes.
	 *
	 * @return string[]
	 */
	function pll_languages_list(): array {
		return array( 'en', 'fr' );
	}

	/**
	 * The default language.
	 */
	function pll_default_language(): string {
		return 'en';
	}

	/**
	 * The current language: `?lang=fr`, else English.
	 */
	function pll_current_language(): string {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- a read-only test stand-in.
		$lang = isset( $_GET['lang'] ) ? sanitize_key( wp_unslash( $_GET['lang'] ) ) : 'en';
		return in_array( $lang, pll_languages_list(), true ) ? $lang : 'en';
	}

	/**
	 * A post's language; English when it has none.
	 *
	 * @param int $post_id Post ID.
	 */
	function pll_get_post_language( $post_id ): string {
		$lang = (string) get_post_meta( (int) $post_id, '_pllab_lang', true );
		return '' === $lang ? 'en' : $lang;
	}

	/**
	 * A post's translation in a language, or 0.
	 *
	 * @param int    $post_id Post ID.
	 * @param string $lang    Language code.
	 */
	function pll_get_post( $post_id, $lang = '' ): int {
		$group = (int) get_post_meta( (int) $post_id, '_pllab_group', true );
		$group = $group > 0 ? $group : (int) $post_id;
		$ids   = get_posts(
			array(
				'post_type'      => 'any',
				'post_status'    => 'any',
				'posts_per_page' => -1,
				'fields'         => 'ids',
				'meta_key'       => '_pllab_group', // phpcs:ignore WordPress.DB.SlowDBQuery -- test-only.
				'meta_value'     => $group, // phpcs:ignore WordPress.DB.SlowDBQuery -- test-only.
			)
		);
		foreach ( array_merge( array( $group ), $ids ) as $id ) {
			if ( pll_get_post_language( (int) $id ) === $lang ) {
				return (int) $id;
			}
		}
		return 0;
	}

	/**
	 * Register a string: nothing to store, the stand-in translates nothing.
	 */
	function pll_register_string(): void {}

	/**
	 * A string in a language: unchanged.
	 *
	 * @param string $text Text.
	 */
	function pll_translate_string( $text ): string {
		return (string) $text;
	}

	/**
	 * A string in the current language: unchanged.
	 *
	 * @param string $text Text.
	 */
	function pll__( $text ): string {
		return (string) $text;
	}
}
