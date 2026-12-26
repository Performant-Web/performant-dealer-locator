<?php
/**
 * CustomFields: keys, types, saving and sanitising (SPEC F11).
 *
 * @package Performant\DealerLocator
 */

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals

// phpcs:disable WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound

// phpcs:disable WordPress.NamingConventions.ValidHookName.UseUnderscores -- core's load-post.php hook names

namespace Performant\DealerLocator\Tests;

use Performant\DealerLocator\Admin\Screen;
use Performant\DealerLocator\Cli;
use Performant\DealerLocator\CustomFields;
use WP_UnitTestCase;

/**
 * Covers CustomFields.
 */
class CustomFieldsTest extends WP_UnitTestCase {

	/** The hooks that register the value meta, see CustomFields::init(). */
	private const HOOKS = array( 'init', 'admin_init', 'rest_api_init', 'load-post.php', 'load-post-new.php' );

	public function set_up(): void {
		parent::set_up();
		delete_option( CustomFields::OPTION );
	}

	public function tear_down(): void {
		foreach ( array_merge( self::HOOKS, array( 'load-tools_page_' . Screen::SLUG ) ) as $hook ) {
			remove_action( $hook, array( CustomFields::class, 'register_meta' ) );
			remove_action( $hook, array( CustomFields::class, 'register_for_dealer_editor' ) );
		}
		foreach ( array_keys( get_registered_meta_keys( 'post', 'perfdealer' ) ) as $key ) {
			if ( str_starts_with( $key, CustomFields::META_PREFIX ) ) {
				unregister_meta_key( 'post', $key, 'perfdealer' );
			}
		}
		unset( $_GET['post'], $_GET['post_type'], $_POST['post_ID'] );
		parent::tear_down();
	}

	/**
	 * How many times the definitions option is read while $run executes.
	 *
	 * @param callable $run The code to run.
	 */
	private function option_reads_during( callable $run ): int {
		$reads = 0;
		$count = static function ( $pre ) use ( &$reads ) {
			++$reads;
			return $pre;
		};
		add_filter( 'pre_option_' . CustomFields::OPTION, $count );
		try {
			$run();
		} finally {
			remove_filter( 'pre_option_' . CustomFields::OPTION, $count );
		}
		return $reads;
	}

	private function registers_brands(): bool {
		return registered_meta_key_exists( 'post', CustomFields::META_PREFIX . 'brands', 'perfdealer' );
	}

	private function row( string $label, string $key = '', string $type = 'text' ): array {
		return array( 'key' => $key, 'label' => $label, 'type' => $type );
	}

	private function keys(): array {
		return array_column( CustomFields::all(), 'key' );
	}

	public function test_keys_come_from_labels(): void {
		$this->assertSame( 'brands', CustomFields::key_for( 'Brands', array(), 1 ) );
		$this->assertSame( 'opening_times', CustomFields::key_for( 'Opening Times!', array(), 1 ) );
		$this->assertSame( 'brands_2', CustomFields::key_for( 'Brands', array( 'brands' ), 2 ) );
		$this->assertSame( 'field_3', CustomFields::key_for( '品牌', array(), 3 ) );
		$this->assertSame( 30, strlen( CustomFields::key_for( str_repeat( 'a', 40 ), array(), 1 ) ) );
		$long = str_repeat( 'a', 30 );
		$this->assertSame( 30, strlen( CustomFields::key_for( $long, array( $long ), 1 ) ) );
	}

	public function test_save_keeps_keys_through_a_rename_and_a_removal(): void {
		$this->assertTrue( CustomFields::save( array( $this->row( 'Brands' ), $this->row( 'Brands' ) ) ) );
		$this->assertSame( array( 'brands', 'brands_2' ), $this->keys() );
		$this->assertTrue( CustomFields::save( array( $this->row( 'Makes', 'brands' ) ) ) );
		$this->assertSame( array( 'brands' ), $this->keys() );
		$this->assertTrue( CustomFields::save( array() ) );
		$this->assertTrue( CustomFields::save( array( $this->row( 'Brands' ) ) ) );
		$this->assertSame( array( 'brands' ), $this->keys() );
	}

	public function test_save_refuses_a_bad_row_and_stores_nothing(): void {
		$this->assertTrue( CustomFields::save( array( $this->row( 'Keep' ) ) ) );
		$bad = CustomFields::save( array( $this->row( 'Fine' ), $this->row( '' ) ) );
		$this->assertWPError( $bad );
		$this->assertSame( 1, $bad->get_error_data()['field'] );
		$this->assertSame( array( 'keep' ), $this->keys() );
		$this->assertWPError( CustomFields::save( array( $this->row( 'X', '', 'date' ) ) ) );
		$this->assertWPError( CustomFields::save( array( $this->row( str_repeat( 'a', 51 ) ) ) ) );
	}

	public function test_the_types_filter_can_only_remove_link(): void {
		$only_text = static fn() => array( 'text' );
		add_filter( 'perfdealer_custom_field_types', $only_text );
		$this->assertSame( array( 'text' ), CustomFields::types() );
		remove_filter( 'perfdealer_custom_field_types', $only_text );
		$more = static fn() => array( 'text', 'link', 'date' );
		add_filter( 'perfdealer_custom_field_types', $more );
		$this->assertSame( array( 'text', 'link' ), CustomFields::types() );
		remove_filter( 'perfdealer_custom_field_types', $more );
	}

	public function test_sanitize(): void {
		$this->assertWPError( CustomFields::sanitize( 'link', 'javascript:alert(1)' ) );
		$this->assertSame( 'https://example.com/a', CustomFields::sanitize( 'link', 'https://example.com/a' ) );
		$this->assertSame( 200, strlen( CustomFields::sanitize( 'text', str_repeat( 'a', 300 ) ) ) );
	}

	public function test_a_removed_then_added_field_gets_its_values_back_in_the_data(): void {
		$this->assertTrue( CustomFields::save( array( $this->row( 'Brands' ) ) ) );
		$id = self::factory()->post->create( array( 'post_type' => 'perfdealer', 'post_title' => 'Dealer' ) );
		$this->assertTrue( CustomFields::save_value( $id, 'brands', 'Acme, Bolt' ) );
		$this->assertTrue( CustomFields::save( array() ) );
		$this->assertSame( array(), CustomFields::public_values( $id ) );
		$this->assertTrue( CustomFields::save( array( $this->row( 'Brands' ) ) ) );
		$this->assertSame( array( 'brands' => 'Acme, Bolt' ), CustomFields::public_values( $id ) );
		\Performant\DealerLocator\Dataset::store( array( \Performant\DealerLocator\Dataset::dealer( get_post( $id ) ) ) );
		$data = json_decode( \Performant\DealerLocator\Dataset::get(), true );
		$this->assertSame( 'Acme, Bolt', $data['dealers'][0]['custom']['brands'] );
	}

	public function test_save_value_deletes_when_empty_and_rejects_a_bad_link(): void {
		$this->assertTrue( CustomFields::save( array( $this->row( 'Catalogue', '', 'link' ) ) ) );
		$id = self::factory()->post->create( array( 'post_type' => 'perfdealer' ) );
		$this->assertTrue( CustomFields::save_value( $id, 'catalogue', 'https://example.com/c' ) );
		$this->assertWPError( CustomFields::save_value( $id, 'catalogue', 'javascript:alert(1)' ) );
		$this->assertSame( 'https://example.com/c', CustomFields::value( $id, 'catalogue' ) );
		$this->assertTrue( CustomFields::save_value( $id, 'catalogue', '' ) );
		$this->assertFalse( metadata_exists( 'post', $id, '_perfdealer_cf_catalogue' ) );
	}

	public function test_front_end_requests_do_not_read_the_definitions_or_register_meta(): void {
		$this->assertTrue( CustomFields::save( array( $this->row( 'Brands' ) ) ) );
		$this->assertSame( 0, $this->option_reads_during( static fn() => CustomFields::init() ) );
		$this->assertFalse( has_action( 'init', array( CustomFields::class, 'register_meta' ) ) );
		$this->assertFalse( has_action( 'admin_init', array( CustomFields::class, 'register_meta' ) ) );
		$this->assertFalse( $this->registers_brands() );
	}

	public function test_cron_registers_on_init(): void {
		add_filter( 'wp_doing_cron', '__return_true' );
		CustomFields::init();
		remove_filter( 'wp_doing_cron', '__return_true' );
		$this->assertNotFalse( has_action( 'init', array( CustomFields::class, 'register_meta' ) ) );
		$this->assertFalse( has_action( 'admin_init', array( CustomFields::class, 'register_meta' ) ) );
	}

	public function test_ajax_registers_on_admin_init_and_then_registers_each_key(): void {
		$this->assertTrue( CustomFields::save( array( $this->row( 'Brands' ) ) ) );
		add_filter( 'wp_doing_ajax', '__return_true' );
		CustomFields::init();
		remove_filter( 'wp_doing_ajax', '__return_true' );
		$this->assertFalse( has_action( 'init', array( CustomFields::class, 'register_meta' ) ) );
		$this->assertNotFalse( has_action( 'admin_init', array( CustomFields::class, 'register_meta' ) ) );
		// Not do_action( 'admin_init' ): core's own callbacks there make HTTP calls. The hook is attached above.
		CustomFields::register_meta();
		$this->assertTrue( $this->registers_brands() );
	}

	public function test_a_plain_admin_request_does_not_read_the_definitions_or_register_meta(): void {
		$this->assertTrue( CustomFields::save( array( $this->row( 'Brands' ) ) ) );
		$this->assertSame( 0, $this->option_reads_during( static fn() => CustomFields::init() ) );
		$this->assertFalse( has_action( 'admin_init', array( CustomFields::class, 'register_meta' ) ) );
		$this->assertFalse( $this->registers_brands() );
	}

	public function test_the_dealer_editor_for_a_new_dealer_registers_each_key(): void {
		$this->assertTrue( CustomFields::save( array( $this->row( 'Brands' ) ) ) );
		CustomFields::init();
		$_GET['post_type'] = 'perfdealer';
		do_action( 'load-post-new.php' );
		$this->assertTrue( $this->registers_brands() );
	}

	public function test_the_dealer_editor_for_an_existing_dealer_registers_each_key(): void {
		$this->assertTrue( CustomFields::save( array( $this->row( 'Brands' ) ) ) );
		$id = self::factory()->post->create( array( 'post_type' => 'perfdealer' ) );
		CustomFields::init();
		$_GET['post'] = (string) $id;
		do_action( 'load-post.php' );
		$this->assertTrue( $this->registers_brands() );
	}

	public function test_other_post_types_in_the_editor_do_not_read_the_definitions(): void {
		$this->assertTrue( CustomFields::save( array( $this->row( 'Brands' ) ) ) );
		$post_id = self::factory()->post->create( array( 'post_type' => 'post' ) );
		CustomFields::init();
		$_GET['post_type'] = 'post';
		$new_reads         = $this->option_reads_during( static fn() => do_action( 'load-post-new.php' ) );
		$_GET['post']      = (string) $post_id;
		$edit_reads        = $this->option_reads_during( static fn() => do_action( 'load-post.php' ) );
		$this->assertSame( 0, $new_reads );
		$this->assertSame( 0, $edit_reads );
		$this->assertFalse( $this->registers_brands() );
	}

	public function test_the_tools_screen_registers_each_key(): void {
		$this->assertTrue( CustomFields::save( array( $this->row( 'Brands' ) ) ) );
		CustomFields::init();
		do_action( 'load-tools_page_' . Screen::SLUG );
		$this->assertTrue( $this->registers_brands() );
	}

	public function test_a_wp_cli_import_registers_each_key_before_it_writes(): void {
		$this->assertTrue( CustomFields::save( array( $this->row( 'Brands' ) ) ) );
		$this->assertFalse( $this->registers_brands() );
		Cli::import_file( __DIR__ . '/../fixtures/csv/template.csv', true, false );
		$this->assertTrue( $this->registers_brands() );
	}
}
