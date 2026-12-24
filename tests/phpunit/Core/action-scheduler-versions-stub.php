<?php
/**
 * A stand-in for Action Scheduler's version registry, shaped like the real one (loaded in a separate process only).
 *
 * @package Performant\DealerLocator
 */

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals, Generic.Files.OneObjectStructurePerFile

if ( ! class_exists( 'ActionScheduler_Versions' ) ) {
	/**
	 * Like the real class: instance() is static, latest_version() is not.
	 */
	class ActionScheduler_Versions {

		/**
		 * The single registry.
		 *
		 * @return self
		 */
		public static function instance() {
			return new self();
		}

		/**
		 * The newest version registered.
		 *
		 * @return string
		 */
		public function latest_version() {
			return '3.9.9';
		}
	}
}
