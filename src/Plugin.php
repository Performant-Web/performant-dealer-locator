<?php
/**
 * Plugin entry point.
 *
 * @package Performant\DealerLocator
 */

namespace Performant\DealerLocator;

/**
 * Wires the components together on plugins_loaded. Components are added as they're built (SPEC §9, ROADMAP).
 */
final class Plugin {

	/**
	 * Whether boot() has run.
	 *
	 * @var bool
	 */
	private static bool $booted = false;

	/**
	 * Hook everything up, once.
	 */
	public static function boot(): void {
		if ( self::$booted ) {
			return;
		}
		self::$booted = true;

		add_action( 'init', array( DealerType::class, 'init' ) );
		if ( is_admin() ) {
			Admin\DealerEditor::init();
			Admin\Screen::init();
			Admin\CategoryMarker::init();
		}

		add_filter( 'debug_information', array( Status::class, 'debug_information' ) );
		Core\Jobs::init();
		Dataset::init();
		CustomFields::init();
		Jobs\ImportJob::init();
		Jobs\ExportJob::init();
		Jobs\CleanupJob::init();
		Jobs\LookupJob::init();
		Rest::init();
		Multilingual::init();
		Front\Embed::init();
		Front\SearchBox::init();
		Front\DealerPage::init();
		Lifecycle::register_hooks();
		if ( defined( 'WP_CLI' ) && WP_CLI ) {
			\WP_CLI::add_command( 'performant-dealers', Cli::class );
		}

		/**
		 * Fires once the plugin has booted.
		 */
		do_action( 'perfdealer_loaded' );
	}

	/**
	 * The capability every admin screen, route and action needs (SPEC §8).
	 */
	public static function capability(): string {
		/**
		 * Filters the capability for the plugin's screens.
		 *
		 * @param string $capability Default manage_options.
		 */
		return (string) apply_filters( 'perfdealer_capability', 'manage_options' );
	}
}
