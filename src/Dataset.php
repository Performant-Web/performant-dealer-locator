<?php
/**
 * The public dealer data: build pieces, store, read and the triggers that rebuild it (SPEC F1).
 *
 * @package Performant\DealerLocator
 */

namespace Performant\DealerLocator;

use Performant\DealerLocator\Core\Jobs;
use Performant\DealerLocator\Jobs\DatasetJob;

/**
 * Builds one JSON object from public, non-empty fields only. The build itself runs in DatasetJob.
 */
final class Dataset {

	public const OPTION         = 'perfdealer_dataset';
	public const VERSION_OPTION = 'perfdealer_dataset_version';

	/**
	 * The only keys a dealer may have besides id and name (SPEC F1).
	 */
	private const PUBLIC_FIELDS = array( 'address1', 'address2', 'city', 'region', 'postcode', 'country', 'lat', 'lng', 'phone', 'email', 'website', 'hours', 'fax', 'description', 'image', 'image_alt', 'custom', 'categories', 'hours_week', 'hours_special', 'tz', 'closed' );

	private const TEXT_FIELDS = array( 'address1', 'address2', 'city', 'region', 'postcode', 'country', 'website', 'hours', 'description' );

	/**
	 * Whether this request already started a build that no batch has begun yet.
	 *
	 * @var bool
	 */
	private static bool $started = false;

	/**
	 * Hook the triggers. Called from Plugin::boot().
	 */
	public static function init(): void {
		DatasetJob::init();
		add_action( 'save_post_' . DealerType::POST_TYPE, array( self::class, 'on_save' ), 10, 1 );
		add_action( 'trashed_post', array( self::class, 'on_post_change' ), 10, 1 );
		add_action( 'untrashed_post', array( self::class, 'on_post_change' ), 10, 1 );
		add_action( 'delete_attachment', array( self::class, 'on_attachment_deleted' ), 10, 1 );
		add_action( 'deleted_post', array( self::class, 'on_post_change' ), 10, 2 );
		add_action( 'set_object_terms', array( self::class, 'on_post_change' ), 10, 1 );
		add_action( 'update_option_timezone_string', array( self::class, 'changed' ) );
		add_action( 'update_option_gmt_offset', array( self::class, 'changed' ) );
		foreach ( array( 'created', 'edited', 'delete' ) as $event ) {
			add_action( $event . '_' . DealerType::TAXONOMY, array( self::class, 'changed' ) );
		}
	}

	/**
	 * A dealer was saved (not an autosave or a revision).
	 *
	 * @param int $post_id Post.
	 */
	public static function on_save( $post_id ): void {
		if ( wp_is_post_autosave( (int) $post_id ) || wp_is_post_revision( (int) $post_id ) ) {
			return;
		}
		self::changed();
	}

	/**
	 * An attachment is going: rebuild when a dealer uses it as its image (SPEC F9).
	 *
	 * @param int $post_id Attachment.
	 */
	public static function on_attachment_deleted( $post_id ): void {
		$used = get_posts(
			array(
				'post_type'      => DealerType::POST_TYPE,
				'post_status'    => 'any',
				'meta_key'       => '_perfdealer_image', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- One bounded lookup, only when an attachment is deleted.
				'meta_value'     => (string) (int) $post_id, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value
				'posts_per_page' => 1,
				'fields'         => 'ids',
				'no_found_rows'  => true,
			)
		);
		if ( array() !== $used ) {
			self::changed();
		}
	}

	/**
	 * A post changed state or terms: only dealers matter.
	 *
	 * @param int           $post_id Post or object id.
	 * @param \WP_Post|null $post    Post, when the hook passes it.
	 */
	public static function on_post_change( $post_id, $post = null ): void {
		$type = $post instanceof \WP_Post ? $post->post_type : get_post_type( (int) $post_id );
		if ( DealerType::POST_TYPE === $type ) {
			self::changed();
		}
	}

	/**
	 * Dealers or categories changed: start a build, or note that one more is needed.
	 */
	public static function changed(): void {
		if ( self::$started && Jobs::is_running( DatasetJob::NAME ) ) {
			return; // The queued build has not begun, so it will see this change.
		}
		if ( self::is_paused() || Jobs::is_running( DatasetJob::NAME ) ) {
			self::set_state( 'dataset_dirty', true );
			return;
		}
		self::start();
	}

	/**
	 * Start a build. False when one is running.
	 */
	public static function start(): bool {
		DatasetJob::register();
		$ok            = Jobs::start( DatasetJob::NAME );
		self::$started = $ok;
		return $ok;
	}

	/**
	 * A batch has begun: later changes need another build.
	 */
	public static function batch_began(): void {
		self::$started = false;
	}

	/**
	 * Hold builds back while bulk work runs.
	 */
	public static function pause(): void {
		self::set_state( 'dataset_paused', true );
	}

	/**
	 * Allow builds again; start one when something changed meanwhile.
	 */
	public static function resume(): void {
		self::set_state( 'dataset_paused', null );
		if ( self::state( 'dataset_dirty' ) ) {
			self::set_state( 'dataset_dirty', null );
			self::start();
		}
	}

	/**
	 * Whether builds are held back.
	 */
	public static function is_paused(): bool {
		return (bool) self::state( 'dataset_paused' );
	}

	/**
	 * Start the follow-up build when something changed during the last one.
	 */
	public static function restart_if_dirty(): void {
		if ( self::state( 'dataset_dirty' ) && ! self::is_paused() ) {
			self::set_state( 'dataset_dirty', null );
			self::start();
		}
	}

	/**
	 * The stored JSON, or '' before any build.
	 *
	 * @param string $lang Language code; '' is the current language (and the single store when not multilingual).
	 */
	public static function get( string $lang = '' ): string {
		return (string) get_option( Multilingual::option( self::OPTION, $lang ), '' );
	}

	/**
	 * The stored version, or ''.
	 *
	 * @param string $lang Language code; '' is the current language.
	 */
	public static function version( string $lang = '' ): string {
		return (string) get_option( Multilingual::option( self::VERSION_OPTION, $lang ), '' );
	}

	/**
	 * Whether any published dealer exists.
	 */
	public static function has_dealers(): bool {
		return DealerType::published_count() > 0;
	}

	/**
	 * The public record of one dealer: id, name and the public, non-empty fields.
	 *
	 * @param \WP_Post $post Dealer.
	 * @return array<string,mixed>
	 */
	public static function dealer( \WP_Post $post ): array {
		$id   = (int) $post->ID;
		$meta = static fn( string $name ) => get_post_meta( $id, '_perfdealer_' . $name, true );
		$out  = array(
			'id'   => $id,
			'name' => self::clean( $post->post_title ),
		);

		$public = array();
		foreach ( self::TEXT_FIELDS as $name ) {
			$value = self::clean( (string) $meta( $name ) );
			if ( '' !== $value ) {
				$public[ $name ] = $value;
			}
		}
		if ( DealerType::is_located( $id ) ) {
			$public['lat'] = round( (float) $meta( 'lat' ), 6 );
			$public['lng'] = round( (float) $meta( 'lng' ), 6 );
		}
		foreach ( array( 'phone', 'email', 'fax' ) as $name ) {
			$value = self::clean( (string) $meta( $name ) );
			if ( '' !== $value && 1 === (int) $meta( 'show_' . $name ) ) {
				$public[ $name ] = $value;
			}
		}
		$image = (int) $meta( 'image' );
		$url   = 0 < $image && wp_attachment_is_image( $image ) ? wp_get_attachment_image_url( $image, 'medium' ) : false;
		if ( $url ) {
			$public['image'] = $url;
			$alt             = self::clean( (string) get_post_meta( $image, '_wp_attachment_image_alt', true ) );
			if ( '' !== $alt ) {
				$public['image_alt'] = $alt;
			}
		}
		$public += Hours::public_fields( $id );

		$custom = CustomFields::public_values( $id );
		if ( array() !== $custom ) {
			$public['custom'] = $custom;
		}
		$terms = wp_get_object_terms( $id, DealerType::TAXONOMY, array( 'fields' => 'ids' ) );
		if ( is_array( $terms ) && array() !== $terms ) {
			$public['categories'] = array_map( 'intval', $terms );
		}

		/**
		 * Filters which public keys a dealer exposes. It can remove keys; it can never add one.
		 *
		 * @param string[] $fields    The public keys this dealer has.
		 * @param int      $dealer_id Dealer.
		 */
		$allowed = (array) apply_filters( 'perfdealer_public_fields', array_keys( $public ), $id );
		foreach ( self::PUBLIC_FIELDS as $name ) {
			if ( isset( $public[ $name ] ) && in_array( $name, $allowed, true ) ) {
				$out[ $name ] = $public[ $name ];
			}
		}
		return $out;
	}

	/**
	 * The final JSON from every dealer record: sorted, with categories and countries, hashed, stored.
	 *
	 * @param array<int,array<string,mixed>> $dealers Dealer records.
	 * @param string                         $lang    Language code of this store; '' when not multilingual.
	 * @return string The version.
	 */
	public static function store( array $dealers, string $lang = '' ): string {
		usort(
			$dealers,
			static function ( array $a, array $b ): int {
				$by_name = strcasecmp( (string) $a['name'], (string) $b['name'] );
				return 0 !== $by_name ? $by_name : $a['id'] <=> $b['id'];
			}
		);
		$flags = JSON_UNESCAPED_UNICODE;
		$rest  = (string) wp_json_encode(
			array(
				'categories'    => self::categories( $dealers ),
				'countries'     => self::countries( $dealers ),
				'custom_fields' => self::custom_fields( $lang ),
			),
			$flags
		);
		// Each dealer is encoded and freed in turn, so the records and their JSON are never both whole in memory.
		// The result is byte for byte what encoding one array of the four parts gives.
		$pieces = array();
		foreach ( array_keys( $dealers ) as $key ) {
			$pieces[] = (string) wp_json_encode( $dealers[ $key ], $flags );
			unset( $dealers[ $key ] );
		}
		$body    = '{"dealers":[' . implode( ',', $pieces ) . '],' . substr( $rest, 1 );
		$version = md5( $body );
		unset( $pieces );
		// The version comes first, as before; built from the one encoding.
		$json = '{"version":"' . $version . '",' . substr( $body, 1 );
		unset( $body );

		update_option( Multilingual::option( self::OPTION, $lang ), $json, false );
		update_option( Multilingual::option( self::VERSION_OPTION, $lang ), $version, false );
		return $version;
	}

	/**
	 * The field definitions the front end needs, in the owner's order.
	 *
	 * @param string $lang Language code for the labels; '' keeps them as written.
	 * @return array<int,array{key:string,label:string,type:string}>
	 */
	private static function custom_fields( string $lang ): array {
		$out = array();
		foreach ( CustomFields::all() as $field ) {
			$out[] = array(
				'key'   => $field['key'],
				'label' => '' === $lang ? $field['label'] : Multilingual::string( (string) $field['label'], $lang ),
				'type'  => $field['type'],
			);
		}
		return $out;
	}

	/**
	 * Categories in use by the given dealers, by name.
	 *
	 * @param array<int,array<string,mixed>> $dealers Dealer records.
	 * @return array<int,array<string,mixed>>
	 */
	private static function categories( array $dealers ): array {
		$used = array();
		foreach ( $dealers as $dealer ) {
			foreach ( $dealer['categories'] ?? array() as $term_id ) {
				$used[ $term_id ] = true;
			}
		}
		if ( array() === $used ) {
			return array();
		}
		$terms = get_terms(
			array(
				'taxonomy'   => DealerType::TAXONOMY,
				'include'    => array_keys( $used ),
				'hide_empty' => false,
				'orderby'    => 'name',
				'order'      => 'ASC',
			)
		);
		$out   = array();
		foreach ( is_array( $terms ) ? $terms : array() as $term ) {
			$out[] = self::category( $term );
		}
		return $out;
	}

	/**
	 * One category's public entry, with its marker colour and image when it has them (SPEC F13).
	 *
	 * @param \WP_Term $term Category.
	 * @return array<string,mixed>
	 */
	private static function category( \WP_Term $term ): array {
		$entry = array(
			'id'   => (int) $term->term_id,
			'name' => self::clean( $term->name ),
		);
		$color = Admin\CategoryMarker::color( (int) $term->term_id );
		if ( '' !== $color ) {
			$entry['color'] = $color;
			$entry['text']  = Admin\CategoryMarker::text_for( $color );
		}
		$icon = Admin\CategoryMarker::icon( (int) $term->term_id );
		$url  = $icon > 0 ? wp_get_attachment_image_url( $icon, 'thumbnail' ) : false;
		if ( is_string( $url ) && '' !== $url ) {
			$entry['icon'] = $url;
		}
		return $entry;
	}

	/**
	 * Countries in use, code => name in the site's language.
	 *
	 * @param array<int,array<string,mixed>> $dealers Dealer records.
	 * @return array<string,string>
	 */
	private static function countries( array $dealers ): array {
		$out = array();
		foreach ( $dealers as $dealer ) {
			$code = (string) ( $dealer['country'] ?? '' );
			if ( '' !== $code && ! isset( $out[ $code ] ) && '' !== Countries::name( $code ) ) {
				$out[ $code ] = Countries::name( $code );
			}
		}
		ksort( $out );
		return $out;
	}

	/**
	 * Decode HTML entities; the browser escapes on output.
	 *
	 * @param string $value Text.
	 */
	private static function clean( string $value ): string {
		return trim( wp_specialchars_decode( $value, ENT_QUOTES ) );
	}

	/**
	 * One value of perfdealer_state.
	 *
	 * @param string $key Key.
	 * @return mixed
	 */
	public static function state( string $key ) {
		$state = get_option( Lifecycle::STATE_OPTION, array() );
		return is_array( $state ) ? ( $state[ $key ] ?? null ) : null;
	}

	/**
	 * Set or (with null) remove one value of perfdealer_state.
	 *
	 * @param string $key   Key.
	 * @param mixed  $value Value.
	 */
	public static function set_state( string $key, $value ): void {
		$state = get_option( Lifecycle::STATE_OPTION, array() );
		$state = is_array( $state ) ? $state : array();
		if ( null === $value ) {
			unset( $state[ $key ] );
		} else {
			$state[ $key ] = $value;
		}
		update_option( Lifecycle::STATE_OPTION, $state, false );
	}
}
