<?php
/**
 * The opening-hours rows in the dealer editor (SPEC F10). Rules live in Hours.
 *
 * @package Performant\DealerLocator
 */

namespace Performant\DealerLocator\Admin;

use Performant\DealerLocator\Hours;

/**
 * Prints and saves the weekly rows, special dates, time zone and "Temporarily closed".
 */
final class HoursEditor {

	/**
	 * Print the rows inside the editor's table.
	 *
	 * @param \WP_Post $post Dealer.
	 */
	public static function render( \WP_Post $post ): void {
		$week    = Hours::decode( get_post_meta( $post->ID, '_perfdealer_hours_week', true ) );
		$special = Hours::decode( get_post_meta( $post->ID, '_perfdealer_hours_special', true ) );
		$tz      = (string) get_post_meta( $post->ID, '_perfdealer_tz', true );
		$base    = DealerEditor::FIELD;

		DealerEditorLocation::heading( __( 'Opening hours', 'performant-dealer-locator' ) );
		foreach ( Hours::day_names() as $day => $label ) {
			$list = isset( $week[ $day ] ) && is_array( $week[ $day ] ) ? $week[ $day ] : array();
			echo '<tr class="perfdealer-hours-day"><th scope="row">' . esc_html( $label ) . '</th><td>';
			self::day_cell( $base . '[hours_week][' . $day . ']', $list, array() === $list );
			echo '</td></tr>';
		}
		echo '<tr><th scope="row">' . esc_html__( 'Special dates', 'performant-dealer-locator' ) . '</th><td><div id="perfdealer-special-dates" data-max="' . (int) Hours::MAX_SPECIAL . '">';
		foreach ( array_values( $special ) as $i => $entry ) {
			self::special_row( (string) $i, is_array( $entry ) ? $entry : array() );
		}
		echo '</div><button type="button" class="button" id="perfdealer-add-date">' . esc_html__( 'Add date', 'performant-dealer-locator' ) . '</button>';
		echo '<template id="perfdealer-special-template">';
		self::special_row( '__d__', array() );
		echo '</template><template id="perfdealer-interval-template">';
		self::interval_row( $base . '[hours_week][__day__][__i__]', array( '', '' ) );
		echo '</template></td></tr>';

		echo '<tr><th scope="row"><label for="perfdealer_tz">' . esc_html__( 'Time zone', 'performant-dealer-locator' ) . '</label></th><td><select id="perfdealer_tz" name="' . esc_attr( $base ) . '[tz]">';
		/* translators: %s: the site's time zone. */
		$site = sprintf( __( 'Site time zone (%s)', 'performant-dealer-locator' ), wp_timezone_string() );
		echo '<option value="">' . esc_html( $site ) . '</option>';
		foreach ( timezone_identifiers_list() as $id ) {
			echo '<option value="' . esc_attr( $id ) . '"' . selected( $tz, $id, false ) . '>' . esc_html( $id ) . '</option>';
		}
		echo '</select></td></tr>';
		$closed = 1 === (int) get_post_meta( $post->ID, '_perfdealer_closed', true );
		echo '<tr><th scope="row">' . esc_html__( 'Temporarily closed', 'performant-dealer-locator' ) . '</th><td><label><input type="checkbox" name="' . esc_attr( $base ) . '[closed]" value="1"' . checked( $closed, true, false ) . '> ' . esc_html__( 'Temporarily closed', 'performant-dealer-locator' ) . '</label></td></tr>';
	}

	/**
	 * One day: a Closed box and its interval rows.
	 *
	 * @param string           $name   Field name prefix.
	 * @param array<int,mixed> $items  Intervals.
	 * @param bool             $closed Whether the day is closed.
	 */
	private static function day_cell( string $name, array $items, bool $closed ): void {
		echo '<div class="perfdealer-hours-intervals" data-name="' . esc_attr( $name ) . '" data-max="' . (int) Hours::MAX_INTERVALS . '">';
		echo '<label><input type="checkbox" class="perfdealer-hours-closed" name="' . esc_attr( $name ) . '[closed]" value="1"' . checked( $closed, true, false ) . '> ' . esc_html__( 'Closed', 'performant-dealer-locator' ) . '</label> ';
		foreach ( array_values( $items ) as $i => $pair ) {
			self::interval_row( $name . '[' . $i . ']', is_array( $pair ) ? $pair : array( '', '' ) );
		}
		echo '<button type="button" class="button perfdealer-add-interval">' . esc_html__( 'Add interval', 'performant-dealer-locator' ) . '</button></div>';
	}

	/**
	 * A from/to pair.
	 *
	 * @param string                  $name Field name prefix.
	 * @param array<int|string,mixed> $pair From, to.
	 */
	private static function interval_row( string $name, array $pair ): void {
		echo '<span class="perfdealer-interval"><input type="time" name="' . esc_attr( $name ) . '[from]" value="' . esc_attr( (string) ( $pair[0] ?? '' ) ) . '" aria-label="' . esc_attr__( 'Opens', 'performant-dealer-locator' ) . '"> – <input type="time" name="' . esc_attr( $name ) . '[to]" value="' . esc_attr( (string) ( $pair[1] ?? '' ) ) . '" aria-label="' . esc_attr__( 'Closes', 'performant-dealer-locator' ) . '"> <button type="button" class="button-link perfdealer-remove">' . esc_html__( 'Remove', 'performant-dealer-locator' ) . '</button></span> ';
	}

	/**
	 * One special-date row.
	 *
	 * @param string              $index Row index.
	 * @param array<string,mixed> $entry Stored entry.
	 */
	private static function special_row( string $index, array $entry ): void {
		$name = DealerEditor::FIELD . '[hours_special][' . $index . ']';
		echo '<div class="perfdealer-special-row"><input type="date" name="' . esc_attr( $name ) . '[date]" value="' . esc_attr( (string) ( $entry['date'] ?? '' ) ) . '"> ';
		self::day_cell( $name . '[intervals]', is_array( $entry['intervals'] ?? null ) ? $entry['intervals'] : array(), ! empty( $entry['closed'] ) );
		echo ' <button type="button" class="button-link perfdealer-remove-date">' . esc_html__( 'Remove', 'performant-dealer-locator' ) . '</button></div>';
	}

	/**
	 * Save what was posted (the nonce was checked by DealerEditor::save). A field that breaks a rule keeps its old value.
	 *
	 * @param int $post_id Dealer.
	 * @return string[] Error messages.
	 */
	public static function save( int $post_id ): array {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Verified by the caller; Hours validates every value.
		$posted = isset( $_POST[ DealerEditor::FIELD ] ) && is_array( $_POST[ DealerEditor::FIELD ] ) ? wp_unslash( $_POST[ DealerEditor::FIELD ] ) : array();
		$errors = array();
		$checks = array(
			'hours_week'    => 'validate_week',
			'hours_special' => 'validate_special',
		);
		foreach ( $checks as $name => $validate ) {
			if ( ! isset( $posted[ $name ] ) ) {
				continue;
			}
			$value = Hours::$validate( $posted[ $name ] );
			if ( is_wp_error( $value ) ) {
				$errors[] = $value->get_error_message();
			} else {
				self::store( $post_id, $name, array() === $value ? '' : (string) wp_json_encode( $value ) );
			}
		}
		if ( isset( $posted['tz'] ) ) {
			$tz = Hours::validate_tz( is_scalar( $posted['tz'] ) ? (string) $posted['tz'] : '' );
			if ( is_wp_error( $tz ) ) {
				$errors[] = $tz->get_error_message();
			} else {
				self::store( $post_id, 'tz', $tz );
			}
		}
		self::store( $post_id, 'closed', empty( $posted['closed'] ) ? '' : 1 );
		return $errors;
	}

	/**
	 * Save a value, or delete the meta when empty.
	 *
	 * @param int        $post_id Dealer.
	 * @param string     $name    Meta name without the prefix.
	 * @param string|int $value   Value.
	 */
	private static function store( int $post_id, string $name, $value ): void {
		if ( $post_id < 1 ) {
			return;
		}
		if ( '' === $value ) {
			delete_post_meta( $post_id, '_perfdealer_' . $name );
		} else {
			update_post_meta( $post_id, '_perfdealer_' . $name, $value );
		}
	}
}
