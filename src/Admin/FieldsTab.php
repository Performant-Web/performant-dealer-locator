<?php
/**
 * The Fields tab: the custom field definitions form (SPEC F11).
 *
 * @package Performant\DealerLocator
 */

namespace Performant\DealerLocator\Admin;

use Performant\DealerLocator\CustomFields;

/**
 * The server renders the rows; assets/fields-tab.js adds, moves and removes them and saves through POST /fields.
 */
final class FieldsTab {

	/**
	 * Load the tab's script.
	 */
	public static function enqueue(): void {
		wp_enqueue_script( 'perfdealer-fields', plugins_url( 'assets/fields-tab.js', PERFDEALER_FILE ), array( 'perfdealer-admin' ), PERFDEALER_VERSION, true );
	}

	/**
	 * Print the tab.
	 */
	public static function render(): void {
		$fields = CustomFields::all();
		echo '<form id="perfdealer-fields" method="post" action="" novalidate data-max="' . (int) CustomFields::MAX . '">';
		echo '<p id="perfdealer-fields-empty"' . ( array() === $fields ? '' : ' hidden' ) . '>' . esc_html__( 'No extra fields. Add one to show more about each dealer.', 'performant-dealer-locator' ) . '</p>';
		echo '<table class="widefat striped" style="max-width:60em"><tbody id="perfdealer-fields-rows">';
		foreach ( $fields as $field ) {
			self::row( $field );
		}
		echo '</tbody></table>';
		echo '<template id="perfdealer-fields-template">';
		self::row( array() );
		echo '</template>';
		echo '<p><button type="button" class="button" id="perfdealer-fields-add">' . esc_html__( 'Add field', 'performant-dealer-locator' ) . '</button> ';
		echo '<span id="perfdealer-fields-limit" class="description"' . ( count( $fields ) >= CustomFields::MAX ? '' : ' hidden' ) . '>' . esc_html__( '10 fields is the limit', 'performant-dealer-locator' ) . '</span></p>';
		echo '<p class="description">' . esc_html__( 'Removing a field hides it everywhere; the values stay with each dealer and come back if you add the field again.', 'performant-dealer-locator' ) . '</p>';
		echo '<p><button type="submit" class="button button-primary">' . esc_html__( 'Save fields', 'performant-dealer-locator' ) . '</button></p>';
		echo '<div id="perfdealer-fields-result" class="notice notice-success inline" role="status" hidden></div></form>';
		echo '<script type="application/json" id="perfdealer-fields-i18n">' . wp_json_encode( self::strings(), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT ) . '</script>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- JSON with the tag characters escaped.
	}

	/**
	 * The texts the script shows.
	 *
	 * @return array<string,string>
	 */
	private static function strings(): array {
		return array(
			'saved'   => __( 'Fields saved.', 'performant-dealer-locator' ),
			'network' => __( 'Could not save. Check your connection and try again.', 'performant-dealer-locator' ),
		);
	}

	/**
	 * One row; an empty $field prints the blank row of the template.
	 *
	 * @param array<string,string> $field Definition.
	 */
	private static function row( array $field ): void {
		$type = $field['type'] ?? 'text';
		echo '<tr data-key="' . esc_attr( $field['key'] ?? '' ) . '"><td>';
		echo '<label>' . esc_html__( 'Label', 'performant-dealer-locator' ) . ' <input type="text" name="label" maxlength="50" value="' . esc_attr( $field['label'] ?? '' ) . '"></label>';
		if ( ! empty( $field['key'] ) ) {
			echo '<br><code>custom_' . esc_html( $field['key'] ) . '</code>';
		}
		echo '</td><td><label>' . esc_html__( 'Type', 'performant-dealer-locator' ) . ' <select name="type">';
		$labels = array(
			'text' => __( 'Text', 'performant-dealer-locator' ),
			'link' => __( 'Link', 'performant-dealer-locator' ),
		);
		foreach ( CustomFields::types() as $name ) {
			echo '<option value="' . esc_attr( $name ) . '"' . selected( $type, $name, false ) . '>' . esc_html( $labels[ $name ] ) . '</option>';
		}
		echo '</select></label></td><td>';
		echo '<button type="button" class="button" data-perfdealer-move="-1">' . esc_html__( 'Move up', 'performant-dealer-locator' ) . '</button> ';
		echo '<button type="button" class="button" data-perfdealer-move="1">' . esc_html__( 'Move down', 'performant-dealer-locator' ) . '</button> ';
		echo '<button type="button" class="button" data-perfdealer-remove="1">' . esc_html__( 'Remove', 'performant-dealer-locator' ) . '</button>';
		echo '</td></tr>';
	}
}
