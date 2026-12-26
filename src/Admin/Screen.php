<?php
/**
 * Tools → Dealer Locator: the screen shell, its Dealers and Display tabs and the foot (SPEC F8).
 *
 * @package Performant\DealerLocator
 */

namespace Performant\DealerLocator\Admin;

use Performant\DealerLocator\Core\Diagnostics;
use Performant\DealerLocator\Core\Settings;
use Performant\DealerLocator\Countries;
use Performant\DealerLocator\DealerType;
use Performant\DealerLocator\Jobs\LookupJob;
use Performant\DealerLocator\Lifecycle;
use Performant\DealerLocator\Plugin;
use Performant\DealerLocator\Status;

/**
 * The one screen, rendered by the server; a small script saves through the routes.
 */
final class Screen {

	public const SLUG = 'performant-dealer-locator';

	/**
	 * The hook suffix WordPress gives the page.
	 *
	 * @var string
	 */
	private static string $hook = '';

	/**
	 * Hook up (admin only).
	 */
	public static function init(): void {
		add_action( 'admin_menu', array( self::class, 'add_menu' ) );
		add_action( 'admin_enqueue_scripts', array( self::class, 'enqueue' ) );
		add_filter( 'parent_file', array( self::class, 'parent_file' ) );
		add_filter( 'submenu_file', array( self::class, 'submenu_file' ) );
	}

	/**
	 * The one menu entry, under Tools.
	 */
	public static function add_menu(): void {
		self::$hook = (string) add_management_page(
			__( 'Dealer Locator', 'performant-dealer-locator' ),
			__( 'Dealer Locator', 'performant-dealer-locator' ),
			Plugin::capability(),
			self::SLUG,
			array( self::class, 'render' )
		);
	}

	/**
	 * Whether the current screen is one of our dealer or category screens.
	 */
	private static function on_dealer_screen(): bool {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		return $screen && DealerType::POST_TYPE === $screen->post_type && in_array( $screen->base, array( 'edit', 'post', 'edit-tags', 'term' ), true );
	}

	/**
	 * Highlight Tools on the dealer and category screens.
	 *
	 * @param string $parent_file Parent menu file.
	 */
	public static function parent_file( $parent_file ): string {
		return self::on_dealer_screen() ? 'tools.php' : (string) $parent_file;
	}

	/**
	 * Highlight Dealer Locator on the dealer and category screens.
	 *
	 * @param string|null $submenu_file Submenu file.
	 * @return string|null
	 */
	public static function submenu_file( $submenu_file ): ?string {
		return self::on_dealer_screen() ? self::SLUG : ( null === $submenu_file ? null : (string) $submenu_file );
	}

	/**
	 * Load the script on this screen only.
	 *
	 * @param string $hook Hook suffix of the current page.
	 */
	public static function enqueue( $hook ): void {
		if ( '' === self::$hook || self::$hook !== $hook ) {
			return;
		}
		wp_enqueue_script( 'perfdealer-admin', plugins_url( 'assets/admin.js', PERFDEALER_FILE ), array(), PERFDEALER_VERSION, true );
		wp_add_inline_script(
			'perfdealer-admin',
			'window.perfdealerAdmin = ' . wp_json_encode(
				array(
					'root'  => esc_url_raw( rest_url( 'performant-dealers/v1' ) ),
					'nonce' => wp_create_nonce( 'wp_rest' ),
					'i18n'  => array(
						'saved'   => __( 'Settings saved.', 'performant-dealer-locator' ),
						'copied'  => __( 'Copied.', 'performant-dealer-locator' ),
						'saved_s' => __( 'Saved.', 'performant-dealer-locator' ),
						'network' => __( 'Could not save. Check your connection and try again.', 'performant-dealer-locator' ),
						'import'  => ImportTab::strings(),
						'lookup'  => self::lookup_strings(),
					),
				)
			) . ';',
			'before'
		);
		if ( isset( $_GET['tab'] ) && 'display' === $_GET['tab'] ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read only, compared with a word.
			SettingsTransferBox::enqueue();
		}
		if ( isset( $_GET['tab'] ) && 'fields' === $_GET['tab'] ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read only, compared with a word.
			FieldsTab::enqueue();
		}
	}

	/**
	 * Print the screen.
	 */
	public static function render(): void {
		if ( ! current_user_can( Plugin::capability() ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to access this page.', 'performant-dealer-locator' ), '', array( 'response' => 403 ) );
		}
		Status::prime_options();
		Lifecycle::ensure_table();
		$tab = isset( $_GET['tab'] ) && is_string( $_GET['tab'] ) && in_array( wp_unslash( $_GET['tab'] ), array( 'import', 'display', 'fields' ), true ) ? wp_unslash( $_GET['tab'] ) : 'dealers'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Read only, compared with a list.

		echo '<div class="wrap"><h1>' . esc_html__( 'Dealer Locator', 'performant-dealer-locator' ) . '</h1>';
		echo Status::render(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped inside.
		echo '<nav class="nav-tab-wrapper">';
		foreach ( array(
			'dealers' => __( 'Dealers', 'performant-dealer-locator' ),
			'import'  => __( 'Import and export', 'performant-dealer-locator' ),
			'display' => __( 'Display', 'performant-dealer-locator' ),
			'fields'  => __( 'Fields', 'performant-dealer-locator' ),
		) as $key => $label ) {
			$url = add_query_arg(
				array(
					'page' => self::SLUG,
					'tab'  => $key,
				),
				admin_url( 'tools.php' )
			);
			echo '<a class="nav-tab' . ( $key === $tab ? ' nav-tab-active' : '' ) . '" href="' . esc_url( $url ) . '"' . ( $key === $tab ? ' aria-current="page"' : '' ) . '>' . esc_html( $label ) . '</a>';
		}
		echo '</nav>';
		if ( 'import' === $tab ) {
			ImportTab::render();
		} elseif ( 'display' === $tab ) {
			self::display_tab();
		} elseif ( 'fields' === $tab ) {
			FieldsTab::render();
		} else {
			self::dealers_tab();
		}
		self::foot();
		echo '</div>';
	}

	/**
	 * The Dealers tab: counts and buttons.
	 */
	private static function dealers_tab(): void {
		$published = DealerType::published_count();
		$missing   = $published > 0 ? Status::missing() : 0;
		$terms     = get_terms(
			array(
				'taxonomy'   => DealerType::TAXONOMY,
				'hide_empty' => false,
				'orderby'    => 'name',
				'order'      => 'ASC',
			)
		);

		echo '<table class="widefat striped" style="max-width:40em;margin-top:1em"><tbody>';
		echo '<tr><th scope="row">' . esc_html__( 'Published dealers', 'performant-dealer-locator' ) . '</th><td>' . esc_html( number_format_i18n( $published ) ) . '</td></tr>';
		echo '<tr><th scope="row">' . esc_html__( 'Without a location', 'performant-dealer-locator' ) . '</th><td>' . esc_html( number_format_i18n( $missing ) ) . '</td></tr>';
		foreach ( is_array( $terms ) ? $terms : array() as $term ) {
			echo '<tr><th scope="row">' . esc_html( $term->name ) . '</th><td>' . esc_html( number_format_i18n( (int) $term->count ) ) . '</td></tr>';
		}
		echo '</tbody></table>';
		$buttons = array(
			__( 'All dealers', 'performant-dealer-locator' ) => 'edit.php?post_type=' . DealerType::POST_TYPE,
			__( 'Add dealer', 'performant-dealer-locator' )  => 'post-new.php?post_type=' . DealerType::POST_TYPE,
			__( 'Categories', 'performant-dealer-locator' )  => 'edit-tags.php?taxonomy=' . DealerType::TAXONOMY . '&post_type=' . DealerType::POST_TYPE,
		);
		echo '<div id="perfdealer-lookup"><p>';
		foreach ( $buttons as $label => $path ) {
			echo '<a class="button" href="' . esc_url( admin_url( $path ) ) . '">' . esc_html( $label ) . '</a> ';
		}
		if ( $missing > 0 && LookupJob::waiting_count() > 0 ) {
			echo '<button type="button" class="button" data-perfdealer-lookup="1">' . esc_html__( 'Look up missing locations', 'performant-dealer-locator' ) . '</button>';
		}
		echo '</p><div role="status"></div></div>';
	}

	/**
	 * The texts of "Look up missing locations" (F5 use 2), for assets/admin.js.
	 *
	 * @return array<string,string>
	 */
	private static function lookup_strings(): array {
		return array(
			'button'    => __( 'Look up missing locations', 'performant-dealer-locator' ),
			/* translators: 1: dealers done, 2: dealers in this run. */
			'progress'  => __( 'Looking up locations… %1$s of %2$s', 'performant-dealer-locator' ),
			'cancel'    => __( 'Cancel', 'performant-dealer-locator' ),
			/* translators: 1: dealers found, 2: dealers not found. */
			'result'    => __( '%1$s found, %2$s not found.', 'performant-dealer-locator' ),
			/* translators: %1$s: dealers still without a location. */
			'remain'    => __( '%1$s still have no location: press the button again to look up the next 100.', 'performant-dealer-locator' ),
			'blocked'   => __( 'The map service refused this site. See the status header.', 'performant-dealer-locator' ),
			'busy'      => __( 'The map service is busy. Try again in a minute.', 'performant-dealer-locator' ),
			'conflict'  => __( 'Another import, export or lookup is running. Wait for it to finish, or cancel it.', 'performant-dealer-locator' ),
			'errors'    => __( "The map service didn't answer. Try again later.", 'performant-dealer-locator' ),
			'cancelled' => __( 'Cancelled.', 'performant-dealer-locator' ),
			'network'   => __( 'Could not save. Check your connection and try again.', 'performant-dealer-locator' ),
		);
	}

	/**
	 * The Display tab: the one settings form.
	 */
	private static function display_tab(): void {
		$v = Settings::all();
		echo '<form id="perfdealer-display" method="post" action="" novalidate><table class="form-table" role="presentation"><tbody>';

		$units = array(
			'km' => __( 'Kilometres', 'performant-dealer-locator' ),
			'mi' => __( 'Miles', 'performant-dealer-locator' ),
		);
		$html  = '<fieldset>';
		foreach ( $units as $code => $label ) {
			$html .= '<label><input type="radio" name="unit" value="' . esc_attr( $code ) . '"' . checked( $v['unit'], $code, false ) . '> ' . esc_html( $label ) . '</label> ';
		}
		self::row( __( 'Distance unit', 'performant-dealer-locator' ), $html . '</fieldset>' );

		$html = '<select id="perfdealer-radius" name="radius">';
		foreach ( array( 10, 25, 50, 100, 250 ) as $r ) {
			$html .= '<option value="' . (int) $r . '"' . selected( (int) $v['radius'], $r, false ) . '>' . esc_html( $r . ' ' . ( 'mi' === $v['unit'] ? 'mi' : 'km' ) ) . '</option>';
		}
		self::row( __( 'Default radius', 'performant-dealer-locator' ), $html . '</select>', 'perfdealer-radius' );

		self::row( __( 'Results shown', 'performant-dealer-locator' ), '<input type="number" id="perfdealer-results" name="results" min="10" max="100" value="' . (int) $v['results'] . '" class="small-text">', 'perfdealer-results' );
		$html = '<fieldset>';
		foreach ( array(
			'any' => __( 'Any of them (a dealer in at least one)', 'performant-dealer-locator' ),
			'all' => __( 'All of them (a dealer in every one)', 'performant-dealer-locator' ),
		) as $code => $label ) {
			$html .= '<label><input type="radio" name="category_match" value="' . esc_attr( $code ) . '"' . checked( $v['category_match'], $code, false ) . '> ' . esc_html( $label ) . '</label><br>';
		}
		self::row( __( 'Ticked categories', 'performant-dealer-locator' ), $html . '</fieldset>' );
		self::row(
			__( 'Show the map with the page', 'performant-dealer-locator' ),
			'<label><input type="checkbox" id="perfdealer-map_with_page" name="map_with_page" value="1"' . checked( $v['map_with_page'], true, false ) . '> ' . esc_html__( 'Show the map with the page', 'performant-dealer-locator' ) . '</label><p class="description">' . esc_html__( 'Off: the map loads only when a visitor presses Show map, so nothing is sent to the map provider before then.', 'performant-dealer-locator' ) . '</p>'
		);
		self::row(
			__( 'Group nearby markers', 'performant-dealer-locator' ),
			'<label><input type="checkbox" id="perfdealer-clusters" name="clusters" value="1"' . checked( $v['clusters'], true, false ) . '> ' . esc_html__( 'Group nearby markers', 'performant-dealer-locator' ) . '</label><p class="description">' . esc_html__( 'When more than 50 dealers are on the map, markers close together are shown as one numbered circle.', 'performant-dealer-locator' ) . '</p>'
		);
		self::row( __( 'Tile address', 'performant-dealer-locator' ), self::text_input( 'tile_url', (string) $v['tile_url'] ), 'perfdealer-tile_url' );
		self::row( __( 'Attribution text', 'performant-dealer-locator' ), self::text_input( 'tile_attribution', (string) $v['tile_attribution'] ), 'perfdealer-tile_attribution' );
		self::row(
			__( 'Attribution link', 'performant-dealer-locator' ),
			self::text_input( 'tile_attribution_url', (string) $v['tile_attribution_url'] ) . '<p class="description">' . esc_html__( 'The default map tiles come from OpenStreetMap: free, shared and not guaranteed. A busy site should use its own tile provider.', 'performant-dealer-locator' ) . ' <a href="https://operations.osmfoundation.org/policies/tiles/" target="_blank" rel="noopener">' . esc_html__( 'Tile usage policy', 'performant-dealer-locator' ) . '</a></p>',
			'perfdealer-tile_attribution_url'
		);
		self::row(
			__( 'Let visitors search by address', 'performant-dealer-locator' ),
			'<label><input type="checkbox" id="perfdealer-address_search" name="address_search" value="1"' . checked( $v['address_search'], true, false ) . '> ' . esc_html__( 'Let visitors search by address', 'performant-dealer-locator' ) . '</label>'
		);

		$html = '<select id="perfdealer-countries" name="countries" multiple size="6">';
		foreach ( Countries::all() as $code => $name ) {
			$html .= '<option value="' . esc_attr( $code ) . '"' . selected( in_array( $code, (array) $v['countries'], true ), true, false ) . '>' . esc_html( $name ) . '</option>';
		}
		self::row( __( 'Limit address search to these countries', 'performant-dealer-locator' ), $html . '</select><p class="description">' . esc_html__( 'Choose up to 10.', 'performant-dealer-locator' ) . '</p>', 'perfdealer-countries' );

		self::row(
			__( 'Geocoder address', 'performant-dealer-locator' ),
			self::text_input( 'geocoder_url', (string) $v['geocoder_url'] ) . '<p class="description">' . esc_html__( "The default geocoder is OpenStreetMap's Nominatim: free, shared and not guaranteed. A busy site should use its own provider.", 'performant-dealer-locator' ) . ' <a href="https://operations.osmfoundation.org/policies/nominatim/" target="_blank" rel="noopener">' . esc_html__( 'Geocoding policy', 'performant-dealer-locator' ) . '</a></p>',
			'perfdealer-geocoder_url'
		);
		self::pages_rows( $v );
		echo '</tbody></table><p><button type="submit" class="button button-primary">' . esc_html__( 'Save changes', 'performant-dealer-locator' ) . '</button></p>';
		echo '<div id="perfdealer-result" class="notice notice-success inline" role="status" hidden></div></form>';
		SettingsTransferBox::render();
	}

	/**
	 * The dealer pages rows (F14).
	 *
	 * @param array<string,mixed> $v Settings.
	 */
	private static function pages_rows( array $v ): void {
		self::row(
			__( 'Dealer pages', 'performant-dealer-locator' ),
			'<label><input type="checkbox" id="perfdealer-dealer_pages" name="dealer_pages" value="1"' . checked( $v['dealer_pages'], true, false ) . '> ' . esc_html__( 'Give each published dealer its own page', 'performant-dealer-locator' ) . '</label><p class="description">' . esc_html__( 'Dealer pages are public, and search engines and your sitemap list them.', 'performant-dealer-locator' ) . '</p>'
		);
		self::row(
			__( 'Address of dealer pages', 'performant-dealer-locator' ),
			'<code>' . esc_html( home_url( '/' ) ) . '</code><input type="text" class="regular-text" id="perfdealer-pages_base" name="pages_base" maxlength="50" value="' . esc_attr( (string) $v['pages_base'] ) . '">',
			'perfdealer-pages_base'
		);
		$html = wp_dropdown_pages(
			array(
				'name'              => 'locator_page',
				'id'                => 'perfdealer-locator_page',
				'selected'          => (int) $v['locator_page'],
				'show_option_none'  => esc_html__( 'None', 'performant-dealer-locator' ),
				'option_none_value' => '0',
				'echo'              => 0,
			)
		);
		if ( '' === $html ) {
			$html = '<select id="perfdealer-locator_page" name="locator_page"><option value="0">' . esc_html__( 'None', 'performant-dealer-locator' ) . '</option></select>';
		}
		self::row( __( 'Locator page', 'performant-dealer-locator' ), $html, 'perfdealer-locator_page' );
	}

	/**
	 * A wide text input.
	 *
	 * @param string $name  Field.
	 * @param string $value Value.
	 */
	private static function text_input( string $name, string $value ): string {
		return '<input type="text" class="large-text" id="perfdealer-' . esc_attr( $name ) . '" name="' . esc_attr( $name ) . '" value="' . esc_attr( $value ) . '">';
	}

	/**
	 * One form-table row; $html is already escaped.
	 *
	 * @param string $label Label.
	 * @param string $html  Escaped control.
	 * @param string $control The control's id, for the label.
	 */
	private static function row( string $label, string $html, string $control = '' ): void {
		$th = '' !== $control ? '<label for="' . esc_attr( $control ) . '">' . esc_html( $label ) . '</label>' : esc_html( $label );
		echo '<tr><th scope="row">' . $th . '</th><td>' . $html . '</td></tr>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped by the callers.
	}

	/**
	 * The foot of every tab.
	 */
	private static function foot(): void {
		echo '<hr><p><label><input type="checkbox" id="perfdealer-keep_data" data-perfdealer-keep="1"' . checked( Settings::get( 'keep_data' ), true, false ) . '> ' . esc_html__( 'Keep data when the plugin is deleted', 'performant-dealer-locator' ) . '</label></p>';
		echo '<p class="description">' . esc_html__( 'When this is off, deleting the plugin deletes every dealer and category.', 'performant-dealer-locator' ) . '</p>';
		echo '<div id="perfdealer-keep-result" class="screen-reader-text" role="status"></div>';
		echo Diagnostics::box( Status::diagnostics_text( Status::shown() ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped inside.
	}
}
