<?php
/**
 * Stand-ins for the few Polylang functions Multilingual calls (loaded in a separate process only).
 *
 * @package Performant\DealerLocator
 */

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals, Squiz.Commenting.FunctionComment.MissingParamTag, Generic.CodeAnalysis.UnusedFunctionParameter

/** The languages, from $GLOBALS['perfdealer_pll_languages']. */
function pll_languages_list( $args = array() ) {
	return $GLOBALS['perfdealer_pll_languages'] ?? array( 'en', 'fr' );
}

/** Current language. */
function pll_current_language( $field = 'slug' ) {
	return $GLOBALS['perfdealer_pll_current'] ?? 'en';
}

/** Default language. */
function pll_default_language( $field = 'slug' ) {
	return 'en';
}

/** A post's language. */
function pll_get_post_language( $post_id, $field = 'slug' ) {
	return $GLOBALS['perfdealer_pll_post_languages'][ $post_id ] ?? $GLOBALS['perfdealer_pll_post_language'] ?? 'en';
}

/** Record the registration. */
function pll_register_string( $name, $text, $context = 'Polylang', $multiline = false ) {
	$GLOBALS['perfdealer_pll_registered'][] = array( $name, $text, $context );
}

/** Translate for the current language from $GLOBALS['perfdealer_pll_translations']. */
function pll__( $text ) {
	return $GLOBALS['perfdealer_pll_translations'][ $GLOBALS['perfdealer_pll_current'] ?? 'en' ][ $text ] ?? $text;
}

/** Translate for a named language. */
function pll_translate_string( $text, $lang ) {
	return $GLOBALS['perfdealer_pll_translations'][ $lang ][ $text ] ?? $text;
}

/** A post's translation, from $GLOBALS['perfdealer_pll_post_translations'][ $post_id ][ $lang ]. */
function pll_get_post( $post_id, $lang = '' ) {
	return $GLOBALS['perfdealer_pll_post_translations'][ $post_id ][ $lang ] ?? false;
}
