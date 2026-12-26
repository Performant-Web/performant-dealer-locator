<?php
/**
 * A dealer's own page: the default markup (SPEC F14, F16). The theme supplies the title and layout.
 *
 * Copy this file to `performant-dealer-locator/dealer-page.php` in your theme to change it. Only `$dealer` (the
 * public entry, plus `country_name`, `category_names`, `directions` and `locator_url` when set) and `$labels`
 * exist here.
 *
 * @package Performant\DealerLocator
 */

use Performant\DealerLocator\Front\ResultLines;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable WordPress.Security.EscapeOutput.OutputNotEscaped -- Each value is escaped where it is built.

$perfdealer_value = static fn( string $key ): string => is_scalar( $dealer[ $key ] ?? null ) ? (string) $dealer[ $key ] : '';
$perfdealer_place = trim( implode( ' ', array_filter( array( $perfdealer_value( 'city' ), $perfdealer_value( 'region' ), $perfdealer_value( 'postcode' ) ) ) ) );
$perfdealer_lines = array_filter( array( $perfdealer_value( 'address1' ), $perfdealer_value( 'address2' ), $perfdealer_place, $perfdealer_value( 'country_name' ) ) );

echo '<div class="perfdealer-page">';
if ( '' !== $perfdealer_value( 'image' ) ) {
	echo '<p><img class="perfdealer-image" src="' . esc_url( $perfdealer_value( 'image' ), array( 'http', 'https' ) ) . '" alt="' . esc_attr( $perfdealer_value( 'image_alt' ) ) . '"></p>';
}
if ( array() !== $perfdealer_lines ) {
	echo '<p class="perfdealer-address">' . implode( '<br>', array_map( 'esc_html', $perfdealer_lines ) ) . '</p>';
}
echo '<p>';
if ( '' !== $perfdealer_value( 'phone' ) ) {
	echo '<a href="' . esc_url( 'tel:' . preg_replace( '/[^0-9+]/', '', $perfdealer_value( 'phone' ) ) ) . '">' . esc_html( $perfdealer_value( 'phone' ) ) . '</a><br>';
}
if ( '' !== $perfdealer_value( 'fax' ) ) {
	echo esc_html( sprintf( $labels['fax'], $perfdealer_value( 'fax' ) ) ) . '<br>';
}
if ( '' !== $perfdealer_value( 'email' ) ) {
	echo '<a href="' . esc_url( 'mailto:' . $perfdealer_value( 'email' ), array( 'mailto' ) ) . '">' . esc_html( $perfdealer_value( 'email' ) ) . '</a><br>';
}
if ( '' !== $perfdealer_value( 'website' ) ) {
	echo '<a href="' . esc_url( $perfdealer_value( 'website' ), array( 'http', 'https' ) ) . '">' . esc_html( $perfdealer_value( 'website' ) ) . '</a>';
}
echo '</p>';
if ( isset( $dealer['hours_week'] ) ) {
	$perfdealer_hours = array(
		'dealer' => $dealer,
		'labels' => $labels,
	);
	echo '<p data-perfdealer-hours="' . esc_attr( (string) wp_json_encode( $perfdealer_hours ) ) . '" hidden></p>';
	echo ResultLines::week_table( (array) $dealer['hours_week'], $labels );
}
if ( '' !== $perfdealer_value( 'hours' ) ) {
	echo '<p>' . nl2br( esc_html( $perfdealer_value( 'hours' ) ) ) . '</p>';
}
if ( '' !== $perfdealer_value( 'description' ) ) {
	echo '<p class="perfdealer-description">' . nl2br( esc_html( $perfdealer_value( 'description' ) ) ) . '</p>';
}
$perfdealer_custom = ResultLines::custom_lines( $dealer );
if ( '' !== $perfdealer_custom ) {
	echo '<p>' . preg_replace( '/^<br>/', '', $perfdealer_custom ) . '</p>';
}
if ( ! empty( $dealer['category_names'] ) ) {
	echo '<p class="perfdealer-categories">' . esc_html( $labels['categories'] . ': ' . implode( ', ', (array) $dealer['category_names'] ) ) . '</p>';
}
$perfdealer_links = array();
if ( '' !== $perfdealer_value( 'directions' ) ) {
	$perfdealer_links[] = '<a href="' . esc_url( $perfdealer_value( 'directions' ), array( 'http', 'https' ) ) . '">' . esc_html( $labels['directions'] ) . '</a>';
}
if ( '' !== $perfdealer_value( 'locator_url' ) ) {
	$perfdealer_links[] = '<a href="' . esc_url( $perfdealer_value( 'locator_url' ) ) . '">' . esc_html( $labels['find_others'] ) . '</a>';
}
if ( array() !== $perfdealer_links ) {
	echo '<p>' . implode( ' · ', $perfdealer_links ) . '</p>';
}
echo '</div>';
