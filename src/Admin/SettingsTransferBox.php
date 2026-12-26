<?php
/**
 * The "Settings file" box on the Display tab: export and import (SPEC F17).
 *
 * @package Performant\DealerLocator
 */

namespace Performant\DealerLocator\Admin;

/**
 * Prints the box and holds the texts and addresses its script uses.
 */
class SettingsTransferBox {

	/**
	 * Print the box.
	 */
	public static function render(): void {
		$export = add_query_arg( '_wpnonce', wp_create_nonce( 'wp_rest' ), rest_url( 'performant-dealers/v1/settings/export' ) );
		echo '<div id="perfdealer-transfer"><h2>' . esc_html__( 'Settings file', 'performant-dealer-locator' ) . '</h2>';
		echo '<p class="description">' . esc_html__( 'Moves the Display settings and the custom fields to another site. Dealers, category colours and the geocoder address are not included.', 'performant-dealer-locator' ) . '</p>';
		echo '<p><a class="button button-secondary" href="' . esc_url( $export ) . '">' . esc_html__( 'Export settings', 'performant-dealer-locator' ) . '</a></p>';
		echo '<p><label for="perfdealer-transfer-file">' . esc_html__( 'Import settings', 'performant-dealer-locator' ) . '</label><br>';
		echo '<input type="file" id="perfdealer-transfer-file" accept=".json,application/json"></p>';
		echo '<div id="perfdealer-transfer-result" role="status"></div></div>';
	}

	/**
	 * Load the script, with its addresses and texts.
	 */
	public static function enqueue(): void {
		wp_enqueue_script( 'perfdealer-settings-transfer', plugins_url( 'assets/settings-transfer.js', PERFDEALER_FILE ), array( 'perfdealer-admin' ), PERFDEALER_VERSION, true );
		wp_add_inline_script(
			'perfdealer-settings-transfer',
			'window.perfdealerTransfer = ' . wp_json_encode(
				array(
					'import' => esc_url_raw( rest_url( 'performant-dealers/v1/settings/import' ) ),
					'nonce'  => wp_create_nonce( 'wp_rest' ),
					'max'    => 102400,
					'i18n'   => array(
						'too_big' => __( 'The settings file is larger than 100 KB.', 'performant-dealer-locator' ),
						'apply'   => __( 'Apply', 'performant-dealer-locator' ),
						'cancel'  => __( 'Cancel', 'performant-dealer-locator' ),
						'done'    => __( 'Settings imported.', 'performant-dealer-locator' ),
						'network' => __( 'Could not reach the site. Check your connection and try again.', 'performant-dealer-locator' ),
						'read'    => __( "That file couldn't be read.", 'performant-dealer-locator' ),
					),
				)
			) . ';',
			'before'
		);
	}
}
