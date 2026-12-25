<?php
/**
 * The locator's server markup: the form, the empty state and the no-JavaScript list (SPEC F4).
 *
 * @package Performant\DealerLocator
 */

namespace Performant\DealerLocator\Front;

use Performant\DealerLocator\Core\Settings;
use Performant\DealerLocator\Countries;
use Performant\DealerLocator\Dataset;

/**
 * Prints one locator. The search itself is assets/locator.js; this class never reads a private field,
 * because it reads only the public data.
 */
final class Locator {

	private const MAX_LIST = 100;
	private const STYLE    = 'perfdealer-locator';
	private const SCRIPT   = 'perfdealer-locator';

	/**
	 * Locators printed so far in this request.
	 *
	 * @var int
	 */
	private static int $count = 0;

	/**
	 * Every front-end string, translatable and filterable.
	 *
	 * @return array<string,string>
	 */
	public static function labels(): array {
		// phpcs:disable WordPress.Arrays.MultipleStatementAlignment -- Translator comments split the groups.
		$labels = array(
			'search_label' => __( 'Postcode, city or dealer name', 'performant-dealer-locator' ),
			'radius_label' => __( 'Distance', 'performant-dealer-locator' ),
			'categories' => __( 'Categories', 'performant-dealer-locator' ),
			'search' => __( 'Search', 'performant-dealer-locator' ),
			'locate' => __( 'Use my location', 'performant-dealer-locator' ),
			'show_map' => __( 'Show map', 'performant-dealer-locator' ),
			'directions' => __( 'Directions', 'performant-dealer-locator' ),
			/* translators: %s: the dealer's fax number. */
			'fax' => __( 'Fax: %s', 'performant-dealer-locator' ),
			'loading' => __( 'Loading dealers…', 'performant-dealer-locator' ),
			'load_failed' => __( 'The dealer list could not be loaded. Try again.', 'performant-dealer-locator' ),
			'retry' => __( 'Retry', 'performant-dealer-locator' ),
			/* translators: %s: the search the visitor typed. */
			'not_found' => __( "No dealer found for '%s'. Try a postcode or a city, or use your location.", 'performant-dealer-locator' ),
			'no_location' => __( "Your browser didn't share a location. Type a postcode or city instead.", 'performant-dealer-locator' ),
			'none' => __( 'No dealers are listed yet.', 'performant-dealer-locator' ),
			/* translators: 1: results shown, 2: results found. */
			'showing' => __( 'Showing %1$d of %2$d', 'performant-dealer-locator' ),
			'none_all' => __( 'No dealer is in all of the ticked categories.', 'performant-dealer-locator' ),
			/* translators: %s: the radius with its unit, such as "50 km". */
			'none_within' => __( 'No dealer within %s. The nearest are:', 'performant-dealer-locator' ),
			'map' => __( 'Map of dealers', 'performant-dealer-locator' ),
			'showOnMap' => __( 'Show on map', 'performant-dealer-locator' ),
			'mapError' => __( 'The map could not be loaded.', 'performant-dealer-locator' ),
			'no_js' => __( 'Our dealers', 'performant-dealer-locator' ),
			'open_now' => __( 'Open now', 'performant-dealer-locator' ),
			/* translators: %s: closing time, such as 17:00. */
			'until' => __( 'until %s', 'performant-dealer-locator' ),
			'closed_now' => __( 'Closed now', 'performant-dealer-locator' ),
			/* translators: %s: opening time, such as 09:00. */
			'opens_at' => __( 'opens at %s', 'performant-dealer-locator' ),
			/* translators: 1: short day name, such as Mon, 2: opening time, such as 09:00. */
			'opens_day' => __( 'opens %1$s %2$s', 'performant-dealer-locator' ),
			'closed' => __( 'Closed', 'performant-dealer-locator' ),
			'temp_closed' => __( 'Temporarily closed', 'performant-dealer-locator' ),
			'hours_title' => __( 'Opening hours', 'performant-dealer-locator' ),
			'open_24' => __( 'Open 24 hours', 'performant-dealer-locator' ),
			'today' => __( 'Today', 'performant-dealer-locator' ),
		);
		// phpcs:enable WordPress.Arrays.MultipleStatementAlignment
		/**
		 * Filters the locator's labels.
		 *
		 * @param array<string,string> $labels Key => text.
		 */
		$filtered = apply_filters( 'perfdealer_labels', $labels );
		return array_map( 'strval', array_merge( $labels, (array) $filtered ) );
	}

	/**
	 * The locator for clean attributes (see Embed::clean()).
	 *
	 * @param array<string,mixed> $atts radius, categories (ids), show_map, category_match.
	 */
	public static function render( array $atts ): string {
		$data    = json_decode( Dataset::get(), true );
		$data    = is_array( $data ) ? $data : array();
		$limit   = array_map( 'intval', (array) ( $atts['categories'] ?? array() ) );
		$dealers = self::dealers( (array) ( $data['dealers'] ?? array() ), $limit );
		$labels  = self::labels();

		self::enqueue();
		++self::$count;
		$id = 'perfdealer-locator-' . self::$count;

		if ( array() === $dealers ) {
			return '<div class="perfdealer-locator" id="' . esc_attr( $id ) . '"><p>' . esc_html( $labels['none'] ) . '</p></div>';
		}

		$unit   = (string) Settings::get( 'unit' );
		$config = array(
			'endpoint'           => rest_url( 'performant-dealers/v1/dealers' ),
			'radius'             => (int) ( $atts['radius'] ?? Settings::get( 'radius' ) ),
			'unit'               => $unit,
			'results'            => (int) Settings::get( 'results' ),
			'categories'         => $limit,
			'categoryMatch'      => 'all' === ( $atts['category_match'] ?? '' ) ? 'all' : 'any',
			'showMap'            => (string) ( $atts['show_map'] ?? 'button' ),
			'addressSearch'      => (bool) Settings::get( 'address_search' ),
			'geocodeUrl'         => rest_url( 'performant-dealers/v1/geocode' ),
			'directions'         => self::directions(),
			'map'                => array(
				'leafletJs'  => self::asset( 'assets/vendor/leaflet/leaflet.js' ),
				'leafletCss' => self::asset( 'assets/vendor/leaflet/leaflet.css' ),
				'mapJs'      => self::asset( 'assets/map.js' ),
			),
			'hoursJs'            => self::asset( 'assets/hours.js' ),
			'tileUrl'            => (string) Settings::get( 'tile_url' ),
			'tileAttribution'    => (string) Settings::get( 'tile_attribution' ),
			'tileAttributionUrl' => (string) Settings::get( 'tile_attribution_url' ),
			'labels'             => $labels,
		);

		$html  = '<div class="perfdealer-locator" id="' . esc_attr( $id ) . '" data-perfdealer="' . esc_attr( (string) wp_json_encode( $config ) ) . '">';
		$html .= self::form( $id, $config, $labels, self::categories( (array) ( $data['categories'] ?? array() ), $limit ) );
		$html .= '<div class="perfdealer-map" hidden></div>';
		$html .= '<div class="perfdealer-results" aria-live="polite"></div>';
		$html .= '<noscript>' . self::list( $dealers, (array) ( $data['countries'] ?? array() ), $labels, (array) ( $data['custom_fields'] ?? array() ) ) . '</noscript>';
		return $html . '</div>';
	}

	/**
	 * The weekly hours table without JavaScript (F10): stored HH:MM, from Monday, no badge.
	 *
	 * @param array<string,mixed>  $week   Day key => intervals.
	 * @param array<string,string> $labels Labels.
	 */
	private static function week_table( array $week, array $labels ): string {
		global $wp_locale;
		$names = array( 'mon' => 1, 'tue' => 2, 'wed' => 3, 'thu' => 4, 'fri' => 5, 'sat' => 6, 'sun' => 0 ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
		$html  = '<details class="perfdealer-hours"><summary>' . esc_html( $labels['hours_title'] ) . '</summary><table><tbody>';
		foreach ( $names as $day => $index ) {
			$list  = isset( $week[ $day ] ) && is_array( $week[ $day ] ) ? $week[ $day ] : array();
			$text  = array() === $list ? $labels['closed'] : implode( ', ', array_map( static fn( $i ) => $i[0] . '–' . $i[1], $list ) );
			$text  = array( array( '00:00', '24:00' ) ) === $list ? $labels['open_24'] : $text;
			$html .= '<tr><th scope="row">' . esc_html( $wp_locale->get_weekday_abbrev( $wp_locale->get_weekday( $index ) ) ) . '</th><td>' . esc_html( $text ) . '</td></tr>';
		}
		return $html . '</tbody></table></details>';
	}

	/**
	 * The address of a file under the plugin, for the script that loads the map on demand (nothing is enqueued).
	 *
	 * @param string $path Path under the plugin.
	 */
	private static function asset( string $path ): string {
		return add_query_arg( 'ver', PERFDEALER_VERSION, plugins_url( $path, PERFDEALER_FILE ) );
	}

	/**
	 * The Directions address with {lat} and {lng}, which the script fills in per dealer.
	 */
	private static function directions(): string {
		$placeholders = array(
			'lat' => '{lat}',
			'lng' => '{lng}',
		);
		/**
		 * Filters the Directions address.
		 *
		 * @param string               $url    The address.
		 * @param array<string,string> $dealer The placeholders the script replaces.
		 */
		return (string) apply_filters( 'perfdealer_directions_url', 'https://www.openstreetmap.org/directions?to={lat},{lng}', $placeholders );
	}

	/**
	 * Published dealers in the limit's categories, by name (the data is already sorted), 100 at most is applied later.
	 *
	 * @param array<int,array<string,mixed>> $dealers Public records.
	 * @param int[]                          $limit   Category ids; empty for all.
	 * @return array<int,array<string,mixed>>
	 */
	private static function dealers( array $dealers, array $limit ): array {
		if ( array() === $limit ) {
			return $dealers;
		}
		return array_values(
			array_filter(
				$dealers,
				static fn( $dealer ) => array() !== array_intersect( $limit, (array) ( $dealer['categories'] ?? array() ) )
			)
		);
	}

	/**
	 * Categories to offer: the block's own when it sets some.
	 *
	 * @param array<int,array{id:int,name:string}> $all   Categories in the data.
	 * @param int[]                                $limit Block categories.
	 * @return array<int,array{id:int,name:string}>
	 */
	private static function categories( array $all, array $limit ): array {
		if ( array() === $limit ) {
			return $all;
		}
		return array_values( array_filter( $all, static fn( $term ) => in_array( (int) $term['id'], $limit, true ) ) );
	}

	/**
	 * The search form, hidden until the script reveals it.
	 *
	 * @param string                               $id         Container id.
	 * @param array<string,mixed>                  $config     Config.
	 * @param array<string,string>                 $labels     Labels.
	 * @param array<int,array{id:int,name:string}> $categories Checkboxes.
	 */
	private static function form( string $id, array $config, array $labels, array $categories ): string {
		$html  = '<form role="search" hidden>';
		$html .= '<p><label for="' . esc_attr( $id ) . '-q">' . esc_html( $labels['search_label'] ) . '</label> ';
		$html .= '<input type="search" id="' . esc_attr( $id ) . '-q" name="q" autocomplete="off"></p>';
		$html .= '<p><label for="' . esc_attr( $id ) . '-r">' . esc_html( $labels['radius_label'] ) . '</label> <select id="' . esc_attr( $id ) . '-r" name="radius">';
		foreach ( array( 10, 25, 50, 100, 250 ) as $radius ) {
			$html .= '<option value="' . $radius . '"' . selected( $radius, $config['radius'], false ) . '>' . esc_html( $radius . ' ' . $config['unit'] ) . '</option>';
		}
		$html .= '</select></p>';
		if ( array() !== $categories ) {
			$html .= '<fieldset><legend>' . esc_html( $labels['categories'] ) . '</legend>';
			foreach ( $categories as $term ) {
				$box   = $id . '-c' . (int) $term['id'];
				$html .= '<label for="' . esc_attr( $box ) . '"><input type="checkbox" id="' . esc_attr( $box ) . '" name="categories[]" value="' . (int) $term['id'] . '"> ' . esc_html( $term['name'] ) . '</label> ';
			}
			$html .= '</fieldset>';
		}
		$html .= '<p><button type="submit">' . esc_html( $labels['search'] ) . '</button> ';
		$html .= '<button type="button" data-action="locate">' . esc_html( $labels['locate'] ) . '</button> ';
		$html .= '<button type="button" data-action="map">' . esc_html( $labels['show_map'] ) . '</button></p>';
		return $html . '</form>';
	}

	/**
	 * The dealer list for visitors without JavaScript: by name, 100 at most; image first, fax and description after the phone (F9).
	 *
	 * @param array<int,array<string,mixed>>  $dealers   Dealers.
	 * @param array<string,string>            $countries Code => name.
	 * @param array<string,string>            $labels    Labels.
	 * @param array<int,array<string,string>> $defs      The custom field definitions.
	 */
	private static function list( array $dealers, array $countries, array $labels, array $defs = array() ): string {
		$html = '<ul class="perfdealer-list">';
		foreach ( array_slice( $dealers, 0, self::MAX_LIST ) as $dealer ) {
			$html .= '<li>' . self::image( $dealer ) . '<strong>' . esc_html( (string) $dealer['name'] ) . '</strong>';
			foreach ( array( 'address1', 'address2' ) as $key ) {
				$html .= isset( $dealer[ $key ] ) ? '<br>' . esc_html( (string) $dealer[ $key ] ) : '';
			}
			$place = trim( implode( ' ', array_filter( array( $dealer['city'] ?? '', $dealer['region'] ?? '', $dealer['postcode'] ?? '' ) ) ) );
			$html .= '' !== $place ? '<br>' . esc_html( $place ) : '';
			if ( isset( $dealer['country'] ) ) {
				$name  = $countries[ $dealer['country'] ] ?? Countries::name( (string) $dealer['country'] );
				$html .= '<br>' . esc_html( '' !== $name ? $name : (string) $dealer['country'] );
			}
			if ( isset( $dealer['phone'] ) ) {
				$html .= '<br><a href="' . esc_url( 'tel:' . preg_replace( '/[^0-9+]/', '', (string) $dealer['phone'] ) ) . '">' . esc_html( (string) $dealer['phone'] ) . '</a>';
			}
			$html .= isset( $dealer['fax'] ) ? '<br>' . esc_html( sprintf( $labels['fax'], (string) $dealer['fax'] ) ) : '';
			$html .= isset( $dealer['description'] ) ? '<br><span class="perfdealer-description">' . nl2br( esc_html( (string) $dealer['description'] ) ) . '</span>' : '';
			$html .= self::custom_lines( $dealer, $defs );
			if ( isset( $dealer['email'] ) ) {
				$html .= '<br><a href="' . esc_url( 'mailto:' . $dealer['email'] ) . '">' . esc_html( (string) $dealer['email'] ) . '</a>';
			}
			if ( isset( $dealer['website'] ) ) {
				$html .= '<br><a href="' . esc_url( (string) $dealer['website'] ) . '">' . esc_html( (string) $dealer['website'] ) . '</a>';
			}
			$html .= isset( $dealer['hours_week'] ) ? self::week_table( (array) $dealer['hours_week'], $labels ) : '';
			$html .= isset( $dealer['hours'] ) ? '<br>' . nl2br( esc_html( (string) $dealer['hours'] ) ) : '';
			$html .= '</li>';
		}
		return $html . '</ul>';
	}

	/**
	 * "Label: value" lines for the dealer's custom fields, in definition order; a link shows the label as its text (F11).
	 *
	 * @param array<string,mixed>             $dealer Public record.
	 * @param array<int,array<string,string>> $defs   Definitions.
	 */
	private static function custom_lines( array $dealer, array $defs ): string {
		$html = '';
		foreach ( $defs as $def ) {
			$value = $dealer['custom'][ $def['key'] ] ?? '';
			if ( '' === $value ) {
				continue;
			}
			if ( 'link' === $def['type'] ) {
				$url   = esc_url( (string) $value, array( 'http', 'https' ) );
				$html .= '' !== $url ? '<br><a class="perfdealer-custom" href="' . $url . '">' . esc_html( $def['label'] ) . '</a>' : '';
			} else {
				$html .= '<br><span class="perfdealer-custom">' . esc_html( $def['label'] . ': ' . $value ) . '</span>';
			}
		}
		return $html;
	}

	/**
	 * A dealer's image for the list, or nothing (SPEC F9).
	 *
	 * @param array<string,mixed> $dealer Public record.
	 */
	private static function image( array $dealer ): string {
		$url = isset( $dealer['image'] ) ? esc_url( (string) $dealer['image'], array( 'http', 'https' ) ) : '';
		if ( '' === $url ) {
			return '';
		}
		return '<img class="perfdealer-image" src="' . $url . '" alt="' . esc_attr( (string) ( $dealer['image_alt'] ?? '' ) ) . '" loading="lazy">';
	}

	/**
	 * Load the stylesheet and the script, registered once per request; only a render gets here.
	 */
	private static function enqueue(): void {
		if ( ! wp_style_is( self::STYLE, 'registered' ) ) {
			wp_register_style( self::STYLE, plugins_url( 'assets/locator.css', PERFDEALER_FILE ), array(), PERFDEALER_VERSION );
		}
		wp_enqueue_style( self::STYLE );
		if ( ! wp_script_is( self::SCRIPT, 'registered' ) ) {
			/**
			 * The script's URL, passed as the source. A fixed path under the plugin never yields an empty URL.
			 *
			 * @var non-empty-string $src
			 */
			$src = plugins_url( 'assets/locator.js', PERFDEALER_FILE );
			wp_register_script(
				self::SCRIPT,
				$src,
				array(),
				PERFDEALER_VERSION,
				array(
					'in_footer' => true,
					'strategy'  => 'defer',
				)
			);
		}
		wp_enqueue_script( self::SCRIPT );
	}
}
