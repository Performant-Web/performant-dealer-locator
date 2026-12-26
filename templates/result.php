<?php
/**
 * One result: the default markup (SPEC F4, F9 to F11, F16).
 *
 * Copy this file to `performant-dealer-locator/result.php` in your theme to change it. Only `$dealer` (the
 * public entry, plus `country_name`) and `$labels` exist here. In the browser, locator.js fills every element
 * that has `data-perfdealer="<key>"` (text), `data-perfdealer-link="<kind>"` (its href) and hides one with
 * `data-perfdealer-if="<key>"` when that field is empty. Leave an element out to omit it.
 *
 * @package Performant\DealerLocator
 */

use Performant\DealerLocator\Front\DealerPage;
use Performant\DealerLocator\Front\ResultLines;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable WordPress.Security.EscapeOutput.OutputNotEscaped -- Each value is escaped where it is built.

// A real dealer prints only what it has; the <template> copy (id 0) prints every element, hidden.
$perfdealer_blank = 0 === (int) ( $dealer['id'] ?? 0 );
$perfdealer_place = trim( implode( ' ', array_filter( array( $dealer['city'] ?? '', $dealer['region'] ?? '', $dealer['postcode'] ?? '' ) ) ) );
$perfdealer_text  = array(
	'place'        => $perfdealer_place,
	'fax_line'     => isset( $dealer['fax'] ) ? sprintf( $labels['fax'], (string) $dealer['fax'] ) : '',
	'hours_state'  => '',
	'distance'     => '',
	'directions'   => '',
	'page'         => DealerPage::url( (int) ( $dealer['id'] ?? 0 ) ),
	'hours_table'  => isset( $dealer['hours_week'] ) ? 'yes' : '',
	'custom'       => ResultLines::custom_lines( $dealer ),
	'image'        => isset( $dealer['image'] ) ? esc_url( (string) $dealer['image'], array( 'http', 'https' ) ) : '',
);
$perfdealer_has   = static function ( string $key ) use ( $dealer, $perfdealer_text ): bool {
	return '' !== (string) ( $perfdealer_text[ $key ] ?? ( is_scalar( $dealer[ $key ] ?? null ) ? $dealer[ $key ] : '' ) );
};
// The attributes of a line: its key, and `hidden` when the field is empty.
$perfdealer_if    = static function ( string $key ) use ( $perfdealer_has ): string {
	return ' data-perfdealer-if="' . esc_attr( $key ) . '"' . ( $perfdealer_has( $key ) ? '' : ' hidden' );
};
$perfdealer_line  = static function ( string $key ) use ( $perfdealer_has, $perfdealer_blank ): bool {
	return $perfdealer_blank || $perfdealer_has( $key );
};
$perfdealer_word  = static function ( string $key ) use ( $dealer, $perfdealer_text ): string {
	return esc_html( (string) ( $perfdealer_text[ $key ] ?? $dealer[ $key ] ?? '' ) );
};

if ( $perfdealer_line( 'image' ) ) {
	echo '<img class="perfdealer-image" data-perfdealer="image"' . $perfdealer_if( 'image' )
		. ( '' !== $perfdealer_text['image'] ? ' src="' . $perfdealer_text['image'] . '"' : '' )
		. ' alt="' . esc_attr( (string) ( $dealer['image_alt'] ?? '' ) ) . '" loading="lazy">';
}
echo '<strong data-perfdealer="name">' . esc_html( (string) ( $dealer['name'] ?? '' ) ) . '</strong>';
if ( $perfdealer_blank ) {
	echo '<span' . $perfdealer_if( 'hours_state' ) . '> <span data-perfdealer="hours_state"></span></span>';
}
foreach ( array( 'address1', 'address2', 'place', 'country_name' ) as $perfdealer_key ) {
	if ( $perfdealer_line( $perfdealer_key ) ) {
		echo '<br' . $perfdealer_if( $perfdealer_key ) . '><span data-perfdealer="' . $perfdealer_key . '"' . $perfdealer_if( $perfdealer_key ) . '>' . $perfdealer_word( $perfdealer_key ) . '</span>';
	}
}
if ( $perfdealer_blank ) {
	echo '<br' . $perfdealer_if( 'distance' ) . '><span class="perfdealer-distance" data-perfdealer="distance"' . $perfdealer_if( 'distance' ) . '></span>';
}
if ( $perfdealer_line( 'phone' ) ) {
	echo '<br' . $perfdealer_if( 'phone' ) . '><a data-perfdealer="phone" data-perfdealer-link="phone"' . $perfdealer_if( 'phone' )
		. ( $perfdealer_has( 'phone' ) ? ' href="' . esc_url( 'tel:' . preg_replace( '/[^0-9+]/', '', (string) $dealer['phone'] ) ) . '"' : '' )
		. '>' . $perfdealer_word( 'phone' ) . '</a>';
}
if ( $perfdealer_line( 'fax_line' ) ) {
	echo '<br' . $perfdealer_if( 'fax_line' ) . '><span data-perfdealer="fax_line"' . $perfdealer_if( 'fax_line' ) . '>' . $perfdealer_word( 'fax_line' ) . '</span>';
}
if ( $perfdealer_line( 'description' ) ) {
	echo '<br' . $perfdealer_if( 'description' ) . '><span class="perfdealer-description" data-perfdealer="description"' . $perfdealer_if( 'description' ) . '>' . nl2br( $perfdealer_word( 'description' ) ) . '</span>';
}
if ( $perfdealer_blank ) {
	echo '<span data-perfdealer="custom"' . $perfdealer_if( 'custom' ) . '></span>';
} else {
	echo $perfdealer_text['custom'];
}
foreach ( array(
	'email'   => 'mailto:',
	'website' => '',
) as $perfdealer_key => $perfdealer_scheme ) {
	if ( $perfdealer_line( $perfdealer_key ) ) {
		$perfdealer_href = $perfdealer_has( $perfdealer_key ) ? ' href="' . esc_url( $perfdealer_scheme . $dealer[ $perfdealer_key ], array( 'http', 'https', 'mailto' ) ) . '"' : '';
		echo '<br' . $perfdealer_if( $perfdealer_key ) . '><a data-perfdealer="' . $perfdealer_key . '" data-perfdealer-link="' . $perfdealer_key . '"' . $perfdealer_if( $perfdealer_key ) . $perfdealer_href . '>' . $perfdealer_word( $perfdealer_key ) . '</a>';
	}
}
if ( $perfdealer_blank ) {
	echo '<span' . $perfdealer_if( 'hours_table' ) . '><br><span data-perfdealer="hours_table"></span></span>';
} elseif ( isset( $dealer['hours_week'] ) ) {
	echo ResultLines::week_table( (array) $dealer['hours_week'], $labels );
}
if ( $perfdealer_line( 'hours' ) ) {
	echo '<br' . $perfdealer_if( 'hours' ) . '><span data-perfdealer="hours"' . $perfdealer_if( 'hours' ) . '>' . nl2br( $perfdealer_word( 'hours' ) ) . '</span>';
}
if ( $perfdealer_blank ) {
	echo '<br' . $perfdealer_if( 'directions' ) . '><a data-perfdealer-link="directions"' . $perfdealer_if( 'directions' ) . '>' . esc_html( $labels['directions'] ) . '</a>';
}
if ( '' !== $perfdealer_text['page'] ) {
	$perfdealer_href = $perfdealer_blank ? '' : ' href="' . esc_url( $perfdealer_text['page'] ) . '"';
	echo '<br' . $perfdealer_if( 'page' ) . '><a data-perfdealer-link="page"' . $perfdealer_if( 'page' ) . $perfdealer_href . '>' . esc_html( $labels['view_page'] ) . '</a>';
}
