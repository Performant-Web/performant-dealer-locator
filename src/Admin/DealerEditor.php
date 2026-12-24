<?php
/**
 * The dealer edit screen: meta box, saving, errors, the cap and the list columns (SPEC F1).
 *
 * @package Performant\DealerLocator
 */

namespace Performant\DealerLocator\Admin;

use Performant\DealerLocator\Core\Settings;
use Performant\DealerLocator\Countries;
use Performant\DealerLocator\DealerType;
use Performant\DealerLocator\Plugin;

/**
 * Everything on WordPress's own dealer screens. Rules live in DealerType::validate().
 */
final class DealerEditor {

	private const NONCE   = 'perfdealer_dealer_save';
	private const FIELD   = 'perfdealer';
	private const ADDRESS = array( 'address1', 'address2', 'city', 'region', 'postcode', 'country' );

	/**
	 * Hook everything up (admin only).
	 */
	public static function init(): void {
		add_action( 'add_meta_boxes_perfdealer', array( self::class, 'add_meta_box' ) );
		add_action( 'save_post_perfdealer', array( self::class, 'save' ), 10, 1 );
		add_filter( 'wp_insert_post_data', array( self::class, 'guard_status' ), 10, 2 );
		add_filter( 'redirect_post_location', array( self::class, 'drop_message' ) );
		add_action( 'untrashed_post', array( self::class, 'check_restored_key' ) );
		add_filter( 'pre_untrash_post', array( self::class, 'guard_untrash' ), 10, 2 );
		add_action( 'load-post-new.php', array( self::class, 'guard_new' ) );
		add_action( 'admin_notices', array( self::class, 'notices' ) );
		add_action( 'pre_get_posts', array( self::class, 'filter_unlocated' ) );
		add_filter( 'manage_perfdealer_posts_columns', array( self::class, 'columns' ) );
		add_action( 'manage_perfdealer_posts_custom_column', array( self::class, 'column' ), 10, 2 );
		add_action( 'admin_enqueue_scripts', array( self::class, 'enqueue' ) );
	}

	/**
	 * The "Find on map" script, on dealer edit screens only.
	 */
	public static function enqueue(): void {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen || 'post' !== $screen->base || DealerType::POST_TYPE !== $screen->post_type ) {
			return;
		}
		wp_enqueue_script( 'perfdealer-dealer-editor', plugins_url( 'assets/dealer-editor.js', PERFDEALER_FILE ), array( 'wp-api-fetch' ), PERFDEALER_VERSION, true );
		wp_add_inline_script( 'perfdealer-dealer-editor', 'window.perfdealerEditor = ' . wp_json_encode( self::picker_config() ) . ';', 'before' );
	}

	/**
	 * What the "Place on map" button loads on its press (Leaflet, map.js and the tile address). Nothing loads before.
	 *
	 * @return array<string,mixed>
	 */
	private static function picker_config(): array {
		$asset = static fn( string $path ): string => add_query_arg( 'ver', PERFDEALER_VERSION, plugins_url( $path, PERFDEALER_FILE ) );
		return array(
			'leafletJs'          => $asset( 'assets/vendor/leaflet/leaflet.js' ),
			'leafletCss'         => $asset( 'assets/vendor/leaflet/leaflet.css' ),
			'mapJs'              => $asset( 'assets/map.js' ),
			'tileUrl'            => (string) Settings::get( 'tile_url' ),
			'tileAttribution'    => (string) Settings::get( 'tile_attribution' ),
			'tileAttributionUrl' => (string) Settings::get( 'tile_attribution_url' ),
			'labels'             => array(
				'hint'  => __( 'Click the map to place the dealer', 'performant-dealer-locator' ),
				'error' => __( 'The map could not be loaded.', 'performant-dealer-locator' ),
			),
		);
	}

	/**
	 * Field name => array( label, input type, maxlength ).
	 *
	 * @return array<string,array{0:string,1:string,2:int}>
	 */
	private static function fields(): array {
		return array(
			'address1'      => array( __( 'Address line 1', 'performant-dealer-locator' ), 'text', 200 ),
			'address2'      => array( __( 'Address line 2', 'performant-dealer-locator' ), 'text', 200 ),
			'city'          => array( __( 'City', 'performant-dealer-locator' ), 'text', 100 ),
			'region'        => array( __( 'Region (state, province)', 'performant-dealer-locator' ), 'text', 100 ),
			'postcode'      => array( __( 'Postcode', 'performant-dealer-locator' ), 'text', 20 ),
			'country'       => array( __( 'Country', 'performant-dealer-locator' ), 'country', 0 ),
			'phone'         => array( __( 'Phone', 'performant-dealer-locator' ), 'text', 40 ),
			'email'         => array( __( 'Email', 'performant-dealer-locator' ), 'email', 254 ),
			'website'       => array( __( 'Website', 'performant-dealer-locator' ), 'url', 2000 ),
			'hours'         => array( __( 'Hours', 'performant-dealer-locator' ), 'textarea', 500 ),
			'lat'           => array( __( 'Latitude', 'performant-dealer-locator' ), 'decimal', 20 ),
			'lng'           => array( __( 'Longitude', 'performant-dealer-locator' ), 'decimal', 20 ),
			'private_email' => array( __( 'Private email', 'performant-dealer-locator' ), 'email', 254 ),
			'private_notes' => array( __( 'Private notes', 'performant-dealer-locator' ), 'textarea', 2000 ),
			'key'           => array( __( 'Import key', 'performant-dealer-locator' ), 'text', 100 ),
		);
	}

	/**
	 * Register the meta box.
	 */
	public static function add_meta_box(): void {
		add_meta_box( 'perfdealer_details', __( 'Dealer details', 'performant-dealer-locator' ), array( self::class, 'render' ), DealerType::POST_TYPE, 'normal', 'high' );
	}

	/**
	 * Print the meta box.
	 *
	 * @param \WP_Post $post The dealer.
	 */
	public static function render( \WP_Post $post ): void {
		wp_nonce_field( self::NONCE, self::NONCE );
		$fields = self::fields();
		echo '<table class="form-table" role="presentation"><tbody>';
		foreach ( array( 'address1', 'address2', 'city', 'region', 'postcode', 'country' ) as $name ) {
			self::row( $post, $name, $fields[ $name ] );
		}
		self::row( $post, 'phone', $fields['phone'], 'show_phone', __( 'Show phone on the site', 'performant-dealer-locator' ) );
		self::row( $post, 'email', $fields['email'], 'show_email', __( 'Show email on the site', 'performant-dealer-locator' ) );
		self::row( $post, 'website', $fields['website'] );
		self::row( $post, 'hours', $fields['hours'] );
		self::heading( __( 'Location', 'performant-dealer-locator' ) );
		self::row( $post, 'lat', $fields['lat'] );
		self::row( $post, 'lng', $fields['lng'] );
		self::find_row();
		self::heading( __( 'Private (never shown on the site)', 'performant-dealer-locator' ) );
		foreach ( array( 'private_email', 'private_notes', 'key' ) as $name ) {
			self::row( $post, $name, $fields[ $name ] );
		}
		echo '</tbody></table>';
	}

	/**
	 * The "Find on map" button, its status line and the hidden source field.
	 */
	private static function find_row(): void {
		echo '<tr><th scope="row"></th><td>';
		echo '<button type="button" class="button" id="perfdealer-find-on-map">' . esc_html__( 'Find on map', 'performant-dealer-locator' ) . '</button>';
		echo ' <button type="button" class="button" id="perfdealer-place-on-map">' . esc_html__( 'Place on map', 'performant-dealer-locator' ) . '</button>';
		echo '<input type="hidden" id="perfdealer_geo_source" name="perfdealer_geo_source" value="">';
		echo '<p id="perfdealer-find-status" role="status"></p>';
		echo '<div class="perfdealer-picker" id="perfdealer-picker" style="height:20rem" hidden></div>';
		echo '<p id="perfdealer-picker-status" role="status"></p>';
		echo '</td></tr>';
	}

	/**
	 * A section heading row.
	 *
	 * @param string $title Heading.
	 */
	private static function heading( string $title ): void {
		echo '<tr><th colspan="2"><h3>' . esc_html( $title ) . '</h3></th></tr>';
	}

	/**
	 * One field row, with an optional "show" checkbox.
	 *
	 * @param \WP_Post                       $post  Dealer.
	 * @param string                         $name  Field name.
	 * @param array{0:string,1:string,2:int} $def   Label, type, maxlength.
	 * @param string                         $show  Show-flag meta name, or ''.
	 * @param string                         $show_label Its label.
	 */
	private static function row( \WP_Post $post, string $name, array $def, string $show = '', string $show_label = '' ): void {
		$id    = 'perfdealer_' . $name;
		$field = self::FIELD . '[' . $name . ']';
		$value = (string) get_post_meta( $post->ID, '_perfdealer_' . $name, true );
		echo '<tr><th scope="row"><label for="' . esc_attr( $id ) . '">' . esc_html( $def[0] ) . '</label></th><td>';
		if ( 'country' === $def[1] ) {
			echo '<select id="' . esc_attr( $id ) . '" name="' . esc_attr( $field ) . '"><option value=""></option>';
			foreach ( Countries::all() as $code => $label ) {
				echo '<option value="' . esc_attr( $code ) . '"' . selected( $value, $code, false ) . '>' . esc_html( $label ) . '</option>';
			}
			echo '</select>';
		} elseif ( 'textarea' === $def[1] ) {
			echo '<textarea class="large-text" rows="3" id="' . esc_attr( $id ) . '" name="' . esc_attr( $field ) . '" maxlength="' . (int) $def[2] . '">' . esc_textarea( $value ) . '</textarea>';
		} else {
			$type = 'decimal' === $def[1] ? 'text' : $def[1];
			$mode = 'decimal' === $def[1] ? ' inputmode="decimal"' : '';
			echo '<input class="regular-text" type="' . esc_attr( $type ) . '"' . $mode . ' id="' . esc_attr( $id ) . '" name="' . esc_attr( $field ) . '" value="' . esc_attr( $value ) . '" maxlength="' . (int) $def[2] . '">'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $mode is a literal.
		}
		if ( '' !== $show ) {
			$on = '0' !== (string) get_post_meta( $post->ID, '_perfdealer_' . $show, true ) || ! metadata_exists( 'post', $post->ID, '_perfdealer_' . $show );
			echo ' <label><input type="checkbox" name="' . esc_attr( self::FIELD . '[' . $show . ']' ) . '" value="1"' . checked( $on, true, false ) . '> ' . esc_html( $show_label ) . '</label>';
		}
		echo '</td></tr>';
	}

	/**
	 * Save the fields the validator accepts; keep the old value of the rest and say why.
	 *
	 * @param int $post_id Dealer.
	 */
	public static function save( int $post_id ): void {
		if ( $post_id < 1 ) {
			return;
		}
		if ( ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) || wp_is_post_revision( $post_id ) ) {
			return;
		}
		$nonce = isset( $_POST[ self::NONCE ] ) ? sanitize_text_field( wp_unslash( $_POST[ self::NONCE ] ) ) : '';
		if ( ! wp_verify_nonce( $nonce, self::NONCE ) || ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Verified above; DealerType::validate() sanitises each field.
		$posted = isset( $_POST[ self::FIELD ] ) && is_array( $_POST[ self::FIELD ] ) ? wp_unslash( $_POST[ self::FIELD ] ) : array();
		$input  = array_intersect_key( $posted, self::fields() );
		$result = DealerType::validate( $input, $post_id );

		$source = isset( $_POST['perfdealer_geo_source'] ) ? sanitize_key( wp_unslash( $_POST['perfdealer_geo_source'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Verified above.
		$geo    = self::next_geo( $post_id, $result['clean'], self::coordinates_posted( $input ), 'lookup' === $source );
		foreach ( $result['clean'] as $name => $value ) {
			if ( '' === $value ) {
				delete_post_meta( $post_id, '_perfdealer_' . $name );
			} else {
				update_post_meta( $post_id, '_perfdealer_' . $name, $value );
			}
		}
		foreach ( array( 'show_phone', 'show_email' ) as $flag ) {
			update_post_meta( $post_id, '_perfdealer_' . $flag, empty( $posted[ $flag ] ) ? 0 : 1 );
		}
		update_post_meta( $post_id, '_perfdealer_geo', $geo );

		$fields = self::fields();
		foreach ( $result['errors'] as $name => $message ) {
			self::add_error( $fields[ $name ][0] . ': ' . $message );
		}
	}

	/**
	 * Whether the form carried coordinates.
	 *
	 * @param array<string,mixed> $input Posted fields.
	 */
	private static function coordinates_posted( array $input ): bool {
		return isset( $input['lat'] ) || isset( $input['lng'] );
	}

	/**
	 * The `_perfdealer_geo` value after this save (F1 table, editor rows).
	 *
	 * @param int                 $post_id Dealer.
	 * @param array<string,mixed> $clean   Accepted fields.
	 * @param bool                $posted  Whether coordinates were posted.
	 * @param bool                $found   Whether "Find on map" filled them in.
	 */
	private static function next_geo( int $post_id, array $clean, bool $posted, bool $found = false ): string {
		$geo = metadata_exists( 'post', $post_id, '_perfdealer_geo' ) ? (string) get_post_meta( $post_id, '_perfdealer_geo', true ) : 'none';
		if ( $posted && isset( $clean['lat'], $clean['lng'] ) ) {
			// The form always posts empty coordinates, so empty only means "cleared" when some were stored.
			if ( ( '' === $clean['lat'] || '' === $clean['lng'] ) && DealerType::is_located( $post_id ) ) {
				return 'none';
			}
			if ( '' !== $clean['lat'] && '' !== $clean['lng'] && ! self::same_point( $post_id, (float) $clean['lat'], (float) $clean['lng'] ) ) {
				return $found ? 'lookup' : 'manual';
			}
		}
		if ( 'failed' === $geo ) {
			foreach ( self::ADDRESS as $name ) {
				if ( isset( $clean[ $name ] ) && (string) get_post_meta( $post_id, '_perfdealer_' . $name, true ) !== (string) $clean[ $name ] ) {
					return 'none';
				}
			}
		}
		return $geo;
	}

	/**
	 * Whether the stored coordinates equal these.
	 *
	 * @param int   $post_id Dealer.
	 * @param float $lat     Latitude.
	 * @param float $lng     Longitude.
	 */
	private static function same_point( int $post_id, float $lat, float $lng ): bool {
		return DealerType::is_located( $post_id )
			&& (float) get_post_meta( $post_id, '_perfdealer_lat', true ) === $lat
			&& (float) get_post_meta( $post_id, '_perfdealer_lng', true ) === $lng;
	}

	/**
	 * Name rule and cap: a dealer that can't be published stays a draft.
	 *
	 * @param array<string,mixed> $data    Post data about to be saved.
	 * @param array<string,mixed> $postarr Raw post array.
	 * @return array<string,mixed>
	 */
	public static function guard_status( $data, $postarr ) {
		if ( DealerType::POST_TYPE !== ( $data['post_type'] ?? '' ) || 'publish' !== $data['post_status'] ) {
			return $data;
		}
		if ( '' === trim( (string) $data['post_title'] ) ) {
			$data['post_status'] = 'draft';
			self::add_error( __( 'Enter a name', 'performant-dealer-locator' ) );
			return $data;
		}
		$id = (int) ( $postarr['ID'] ?? 0 );
		if ( ( ! $id || 'publish' !== get_post_status( $id ) ) && DealerType::at_cap() ) {
			$data['post_status'] = 'draft';
			self::add_error( self::cap_message() );
		}
		return $data;
	}

	/**
	 * Don't tell the owner "published" when the dealer was kept as a draft.
	 *
	 * @param string $location Redirect target.
	 */
	public static function drop_message( $location ): string {
		$errors = get_transient( self::errors_key() );
		return empty( $errors ) ? (string) $location : remove_query_arg( 'message', (string) $location );
	}

	/**
	 * Restoring at the cap leaves the dealer in the trash.
	 *
	 * @param bool|null $untrash Short-circuit value.
	 * @param \WP_Post  $post    Dealer being restored.
	 * @return bool|null
	 */
	public static function guard_untrash( $untrash, $post ) {
		if ( DealerType::POST_TYPE === $post->post_type && DealerType::at_cap() ) {
			self::add_error( self::cap_message() );
			return false;
		}
		return $untrash;
	}

	/**
	 * A restored dealer whose import key another dealer now has loses the key.
	 *
	 * @param int $post_id Restored post.
	 */
	public static function check_restored_key( $post_id ): void {
		$post_id = (int) $post_id;
		if ( $post_id < 1 ) {
			return;
		}
		if ( DealerType::POST_TYPE !== get_post_type( $post_id ) ) {
			return;
		}
		$key = (string) get_post_meta( $post_id, '_perfdealer_key', true );
		if ( '' !== $key && isset( DealerType::validate( array( 'key' => $key ), (int) $post_id )['errors']['key'] ) ) {
			delete_post_meta( $post_id, '_perfdealer_key' );
			self::add_error( __( "This dealer's import key now belongs to another dealer, so it was cleared", 'performant-dealer-locator' ) );
		}
	}

	/**
	 * "Add dealer" at the cap shows the message instead of the editor (not an error page).
	 */
	public static function guard_new(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Reading the post type of a screen.
		if ( isset( $_GET['post_type'] ) && is_string( $_GET['post_type'] ) && DealerType::POST_TYPE === sanitize_key( wp_unslash( $_GET['post_type'] ) ) && DealerType::at_cap() ) {
			$args = array(
				'response'  => 200,
				'back_link' => true,
			);
			wp_die( esc_html( self::cap_message() ), esc_html__( 'Dealer limit', 'performant-dealer-locator' ), $args ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- The message and title are escaped; $args holds no output.
		}
	}

	/**
	 * The cap message.
	 */
	private static function cap_message(): string {
		return DealerType::cap_message();
	}

	/**
	 * The transient that carries errors across the post-save redirect.
	 */
	private static function errors_key(): string {
		return 'perfdealer_editor_errors_' . get_current_user_id();
	}

	/**
	 * Keep an error for the next dealer screen.
	 *
	 * @param string $message Message.
	 */
	private static function add_error( string $message ): void {
		$errors   = get_transient( self::errors_key() );
		$errors   = is_array( $errors ) ? $errors : array();
		$errors[] = $message;
		set_transient( self::errors_key(), array_values( array_unique( $errors ) ), 60 );
	}

	/**
	 * Show kept errors on our dealer screens only.
	 */
	public static function notices(): void {
		$screen = get_current_screen();
		if ( ! $screen || DealerType::POST_TYPE !== $screen->post_type ) {
			return;
		}
		$errors = get_transient( self::errors_key() );
		if ( empty( $errors ) || ! is_array( $errors ) ) {
			return;
		}
		delete_transient( self::errors_key() );
		foreach ( $errors as $message ) {
			echo '<div class="notice notice-error"><p>' . esc_html( $message ) . '</p></div>';
		}
	}

	/**
	 * The "without a location" list filter (perfdealer_location=missing), for the capability holder.
	 *
	 * @param \WP_Query $query The query.
	 */
	public static function filter_unlocated( $query ): void {
		global $pagenow;
		if ( ! is_admin() || 'edit.php' !== $pagenow || ! $query->is_main_query() || DealerType::POST_TYPE !== $query->get( 'post_type' ) ) {
			return;
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- A read-only list filter.
		$value = isset( $_GET['perfdealer_location'] ) ? sanitize_key( wp_unslash( $_GET['perfdealer_location'] ) ) : '';
		if ( 'missing' !== $value || ! current_user_can( Plugin::capability() ) ) {
			return;
		}
		$query->set(
			'meta_query', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
			array(
				'relation' => 'OR',
				array(
					'key'     => '_perfdealer_lat',
					'compare' => 'NOT EXISTS',
				),
				array(
					'key'     => '_perfdealer_lng',
					'compare' => 'NOT EXISTS',
				),
			)
		);
	}

	/**
	 * Dealer list columns: City, Country, Location.
	 *
	 * @param array<string,string> $columns Columns.
	 * @return array<string,string>
	 */
	public static function columns( $columns ) {
		$out = array();
		foreach ( $columns as $key => $label ) {
			$out[ $key ] = $label;
			if ( 'title' === $key ) {
				$out['perfdealer_city']     = __( 'City', 'performant-dealer-locator' );
				$out['perfdealer_country']  = __( 'Country', 'performant-dealer-locator' );
				$out['perfdealer_location'] = __( 'Location', 'performant-dealer-locator' );
			}
		}
		return $out;
	}

	/**
	 * Print one of our columns.
	 *
	 * @param string $column  Column.
	 * @param int    $post_id Dealer.
	 */
	public static function column( $column, $post_id ): void {
		if ( 'perfdealer_city' === $column ) {
			echo esc_html( (string) get_post_meta( $post_id, '_perfdealer_city', true ) );
		} elseif ( 'perfdealer_country' === $column ) {
			echo esc_html( Countries::name( (string) get_post_meta( $post_id, '_perfdealer_country', true ) ) );
		} elseif ( 'perfdealer_location' === $column ) {
			if ( 'failed' === get_post_meta( $post_id, '_perfdealer_geo', true ) ) {
				esc_html_e( 'Location not found', 'performant-dealer-locator' );
			} elseif ( DealerType::is_located( $post_id ) ) {
				esc_html_e( 'Located', 'performant-dealer-locator' );
			} else {
				esc_html_e( 'No location', 'performant-dealer-locator' );
			}
		}
	}
}
