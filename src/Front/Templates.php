<?php
/**
 * Finds and renders the template files, which a theme can override (SPEC F16).
 *
 * @package Performant\DealerLocator
 */

namespace Performant\DealerLocator\Front;

use Performant\DealerLocator\Core\Events;

/**
 * A template gets only the public entry (`$dealer`) and the labels (`$labels`), never the post.
 */
final class Templates {

	public const NAMES = array( 'result.php', 'dealer-page.php' );

	/**
	 * Paths found so far in this request.
	 *
	 * @var array<string,string>
	 */
	private static array $found = array();

	/**
	 * Whether a failure was already logged in this request.
	 *
	 * @var bool
	 */
	private static bool $logged = false;

	/**
	 * Forget what this request found (the theme changed, or a test ran).
	 */
	public static function reset(): void {
		self::$found  = array();
		self::$logged = false;
	}

	/**
	 * The file to use: the child theme's, the parent's, else ours; then the filter.
	 *
	 * @param string $name One of NAMES.
	 * @return string Absolute path, or '' for an unknown name.
	 */
	public static function locate( string $name ): string {
		if ( ! in_array( $name, self::NAMES, true ) ) {
			return '';
		}
		if ( isset( self::$found[ $name ] ) ) {
			return self::$found[ $name ];
		}
		$ours  = PERFDEALER_DIR . '/templates/' . $name;
		$theme = locate_template( 'performant-dealer-locator/' . $name );
		$path  = '' !== $theme ? $theme : $ours;
		/**
		 * Filters the template file.
		 *
		 * @param string $path The file.
		 * @param string $name The template's name, such as result.php.
		 */
		$path = (string) apply_filters( 'perfdealer_template_path', $path, $name );
		if ( '.php' !== substr( $path, -4 ) || ! is_readable( $path ) ) {
			$path = $ours;
		}
		self::$found[ $name ] = $path;
		return $path;
	}

	/**
	 * Template files found in the child or parent theme, by name.
	 *
	 * @return array<string,string> Name => "child theme" or "parent theme".
	 */
	public static function overrides(): array {
		$out = array();
		foreach ( self::NAMES as $name ) {
			$file = 'performant-dealer-locator/' . $name;
			if ( file_exists( get_stylesheet_directory() . '/' . $file ) ) {
				$out[ $name ] = is_child_theme() ? 'child theme' : 'theme';
			} elseif ( file_exists( get_template_directory() . '/' . $file ) ) {
				$out[ $name ] = 'parent theme';
			}
		}
		return $out;
	}

	/**
	 * Render a template; if the file fails, render ours and log it once.
	 *
	 * @param string               $name   One of NAMES.
	 * @param array<string,mixed>  $dealer The public entry, plus country_name.
	 * @param array<string,string> $labels Front-end labels.
	 */
	public static function render( string $name, array $dealer, array $labels ): string {
		$path = self::locate( $name );
		if ( '' === $path ) {
			return '';
		}
		$ours = PERFDEALER_DIR . '/templates/' . $name;
		try {
			return self::include_file( $path, $dealer, $labels );
		} catch ( \Throwable $e ) {
			if ( ! self::$logged ) {
				self::$logged = true;
				Events::failure( 'template', sprintf( '%s from the theme failed: %s', $name, $e->getMessage() ) );
			}
			self::$found[ $name ] = $ours;
			return self::include_file( $ours, $dealer, $labels );
		}
	}

	/**
	 * Include a file where only $dealer and $labels exist; the output is discarded if it throws.
	 *
	 * @param string               $file   Path.
	 * @param array<string,mixed>  $dealer Entry.
	 * @param array<string,string> $labels Labels.
	 * @throws \Throwable What the file throws.
	 */
	private static function include_file( string $file, array $dealer, array $labels ): string {
		$level = ob_get_level();
		ob_start();
		try {
			( static function ( $__file, $dealer, $labels ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter -- The included file reads them.
				include $__file;
			} )( $file, $dealer, $labels );
			return (string) ob_get_clean();
		} catch ( \Throwable $e ) {
			while ( ob_get_level() > $level ) {
				ob_end_clean();
			}
			throw $e;
		}
	}
}
