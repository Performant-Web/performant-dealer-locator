<?php
/**
 * The plugin's settings as data (CORE C2): key => rule. SPEC F8 and §9.
 *
 * Types: enum (choices), int (min, max), bool, text (max, required), url (max, schemes, template, site),
 * countries (max). `option` puts the value in its own option (autoload off) instead of perfdealer_settings.
 *
 * @package Performant\DealerLocator
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

return array(
	'unit'                 => array(
		'type'    => 'enum',
		'default' => 'km',
		'choices' => array( 'km', 'mi' ),
		'message' => __( 'Choose km or mi.', 'performant-dealer-locator' ),
	),
	'radius'               => array(
		'type'    => 'enum',
		'default' => 50,
		'choices' => array( 10, 25, 50, 100, 250 ),
		'message' => __( 'Choose a radius from the list.', 'performant-dealer-locator' ),
	),
	'results'              => array(
		'type'    => 'int',
		'default' => 25,
		'min'     => 10,
		'max'     => 100,
		'message' => __( 'Results shown must be between 10 and 100.', 'performant-dealer-locator' ),
	),
	'category_match'       => array(
		'type'    => 'enum',
		'default' => 'any',
		'choices' => array( 'any', 'all' ),
		'message' => __( 'Choose any or all.', 'performant-dealer-locator' ),
	),
	'map_with_page'        => array(
		'type'    => 'bool',
		'default' => false,
	),
	'tile_url'             => array(
		'type'     => 'url',
		'default'  => 'https://tile.openstreetmap.org/{z}/{x}/{y}.png',
		'max'      => 300,
		'schemes'  => 'https-or-site',
		'template' => true,
		'message'  => __( 'The tile address must start with https:// or be on this site.', 'performant-dealer-locator' ),
	),
	'tile_attribution'     => array(
		'type'    => 'text',
		'default' => '© OpenStreetMap contributors',
		'max'     => 200,
		'message' => __( 'Enter the attribution text.', 'performant-dealer-locator' ),
	),
	'tile_attribution_url' => array(
		'type'    => 'url',
		'default' => 'https://www.openstreetmap.org/copyright',
		'max'     => 300,
		'schemes' => 'http',
		'message' => __( 'The attribution link must start with http:// or https://.', 'performant-dealer-locator' ),
	),
	'address_search'       => array(
		'type'    => 'bool',
		'default' => false,
	),
	'countries'            => array(
		'type'    => 'countries',
		'default' => array(),
		'max'     => 10,
	),
	'geocoder_url'         => array(
		'type'    => 'url',
		'default' => 'https://nominatim.openstreetmap.org/search',
		'max'     => 300,
		'schemes' => 'https-or-site',
		'option'  => 'perfdealer_geocoder_url',
		'message' => __( 'The geocoder address must start with https:// or be on this site.', 'performant-dealer-locator' ),
	),
	'keep_data'            => array(
		'type'    => 'bool',
		'default' => false,
		'option'  => 'perfdealer_keep_data',
	),
);
