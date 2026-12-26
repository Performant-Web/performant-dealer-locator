<?php
/**
 * Front\Templates: finding and rendering the result template (SPEC F16).
 *
 * @package Performant\DealerLocator
 */

namespace Performant\DealerLocator\Tests;

use Performant\DealerLocator\Core\Events;
use Performant\DealerLocator\Front\Templates;
use WP_UnitTestCase;

/**
 * Covers Templates.
 */
class TemplatesTest extends WP_UnitTestCase {

	/**
	 * The temporary template file of the running test.
	 *
	 * @var string
	 */
	private string $temp = '';

	public function set_up(): void {
		parent::set_up();
		register_theme_directory( dirname( __DIR__ ) . '/fixtures/themes' );
		wp_clean_themes_cache();
		Templates::reset();
		\Performant\DealerLocator\Lifecycle::activate();
	}

	public function tear_down(): void {
		if ( '' !== $this->temp && file_exists( $this->temp ) ) {
			unlink( $this->temp ); // phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink
		}
		Templates::reset();
		parent::tear_down();
	}

	private function ours(): string {
		return PERFDEALER_DIR . '/templates/result.php';
	}

	private function use_theme( string $slug ): void {
		switch_theme( $slug );
		Templates::reset();
	}

	private function temp_file( string $code ): string {
		$this->temp = wp_tempnam( 'perfdealer-template' ) . '.php';
		file_put_contents( $this->temp, $code ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
		return $this->temp;
	}

	public function test_without_an_override_ours_is_used(): void {
		$this->assertSame( $this->ours(), Templates::locate( 'result.php' ) );
		$this->assertSame( array(), Templates::overrides() );
	}

	public function test_the_child_theme_wins(): void {
		$this->use_theme( 'perfdealer-child' );
		$this->assertStringEndsWith( 'perfdealer-child/performant-dealer-locator/result.php', Templates::locate( 'result.php' ) );
		$this->assertSame(
			array(
				'result.php'      => 'child theme',
				'dealer-page.php' => 'child theme',
			),
			Templates::overrides()
		);
	}

	public function test_a_parent_only_file_is_found(): void {
		$this->use_theme( 'perfdealer-bare' );
		$this->assertStringEndsWith( 'perfdealer-parent/performant-dealer-locator/result.php', Templates::locate( 'result.php' ) );
		$this->assertSame( array( 'result.php' => 'parent theme' ), Templates::overrides() );
	}

	public function test_the_filter_changes_the_path_and_a_bad_path_falls_back(): void {
		$file = $this->temp_file( '<?php echo "filtered";' );
		$set  = static fn() => $file;
		add_filter( 'perfdealer_template_path', $set );
		$this->assertSame( $file, Templates::locate( 'result.php' ) );
		remove_filter( 'perfdealer_template_path', $set );

		Templates::reset();
		$bad = static fn() => '/nonexistent/result.php';
		add_filter( 'perfdealer_template_path', $bad );
		$this->assertSame( $this->ours(), Templates::locate( 'result.php' ) );
		remove_filter( 'perfdealer_template_path', $bad );
	}

	public function test_an_unknown_name_is_refused(): void {
		$this->assertSame( '', Templates::locate( '../wp-config.php' ) );
		$this->assertSame( '', Templates::render( 'other.php', array(), array() ) );
	}

	public function test_a_file_with_a_syntax_error_renders_ours_and_logs_once(): void {
		$file = $this->temp_file( '<?php echo "half"; if ( {' );
		$set  = static fn() => $file;
		add_filter( 'perfdealer_template_path', $set );

		$labels = \Performant\DealerLocator\Front\Locator::labels();
		$html   = Templates::render( 'result.php', array( 'id' => 7, 'name' => 'Acme' ), $labels ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
		Templates::render( 'result.php', array( 'id' => 8, 'name' => 'Bolt' ), $labels ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
		remove_filter( 'perfdealer_template_path', $set );
		$this->assertStringContainsString( '<strong data-perfdealer="name">Acme</strong>', $html );
		$this->assertStringNotContainsString( 'half', $html );
		$events = array_filter( Events::latest( 50 ), static fn( $e ) => 'template' === $e['type'] );
		$this->assertCount( 1, $events );
		$this->assertStringContainsString( 'result.php from the theme failed', (string) reset( $events )['message'] );
	}

	public function test_an_override_that_dumps_the_entry_holds_no_private_field_for_any_fixture_dealer(): void {
		$file = $this->temp_file( '<?php var_export( $dealer );' );
		$set  = static fn() => $file;
		add_filter( 'perfdealer_template_path', $set );

		$args = array( 'small' ); // phpcs:ignore VariableAnalysis -- read by the fixture script.
		require dirname( __DIR__ ) . '/fixtures/dealers/dealers.php';
		$rows  = dllab_dealer_rows();
		$posts = get_posts(
			array(
				'post_type'      => 'perfdealer',
				'post_status'    => 'publish',
				'posts_per_page' => -1,
			)
		);
		// Guard against a vacuous pass: every one of the 12 fixture dealers must be checked.
		$this->assertCount( 12, $posts );
		foreach ( $posts as $post ) {
			$entry = \Performant\DealerLocator\Dataset::dealer( $post );
			$html  = Templates::render( 'result.php', $entry, array() );
			$this->assertStringContainsString( $post->post_title, $html );
			$row = current( array_filter( $rows, static fn( $r ) => $r['name'] === $post->post_title ) );
			$this->assertNotFalse( $row, $post->post_title );
			foreach ( array( 'key', 'private_email', 'private_notes' ) as $field ) {
				if ( isset( $row[ $field ] ) ) {
					$this->assertStringNotContainsString( $row[ $field ], $html, $row['name'] . ' ' . $field );
				}
			}
			if ( isset( $row['email'] ) && 0 === (int) ( $row['show_email'] ?? 1 ) ) {
				$this->assertStringNotContainsString( $row['email'], $html, $row['name'] . ' email with show email off' );
			}
		}
		remove_filter( 'perfdealer_template_path', $set );
	}
}
