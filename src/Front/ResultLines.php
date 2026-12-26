<?php
/**
 * The no-JavaScript result's line builders: custom fields and the weekly hours table (SPEC F10, F11).
 *
 * @package Performant\DealerLocator
 */

namespace Performant\DealerLocator\Front;

use Performant\DealerLocator\CustomFields;

/**
 * Line builders for a dealer's result and page: custom fields and the weekly hours table.
 */
class ResultLines {
	/**
	 * The weekly hours table without JavaScript (F10): stored HH:MM, from Monday, no badge.
	 *
	 * @param array<string,mixed>  $week   Day key => intervals.
	 * @param array<string,string> $labels Labels.
	 */
	public static function week_table( array $week, array $labels ): string {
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
	 * "Label: value" lines for the dealer's custom fields, in definition order; a link shows the label as its text (F11).
	 *
	 * @param array<string,mixed> $dealer Public record.
	 */
	public static function custom_lines( array $dealer ): string {
		$html = '';
		foreach ( CustomFields::all() as $def ) {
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
}
