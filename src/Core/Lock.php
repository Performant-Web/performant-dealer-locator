<?php
/**
 * A named lock across requests, held in an option (add_option is atomic on its unique name).
 *
 * @package Performant\DealerLocator
 */

namespace Performant\DealerLocator\Core;

/**
 * Lock::acquire( 'perfdealer_geocoder', 5.0 ) ... Lock::release( 'perfdealer_geocoder' ).
 * A lock left by a request that died expires after its time to live.
 */
final class Lock {

	private const STEP = 0.1;

	/**
	 * Take the lock, waiting for it up to $wait seconds.
	 *
	 * @param string $name Lock name, with the plugin prefix.
	 * @param float  $wait Seconds to wait for it.
	 * @param int    $ttl  Seconds after which a held lock counts as abandoned.
	 */
	public static function acquire( string $name, float $wait, int $ttl = 60 ): bool {
		$until = Clock::now() + $wait;
		while ( true ) {
			if ( self::take( $name, $ttl ) ) {
				return true;
			}
			if ( Clock::now() >= $until ) {
				return false;
			}
			Clock::sleep( self::STEP );
		}
	}

	/**
	 * Give the lock back.
	 *
	 * @param string $name Lock name.
	 */
	public static function release( string $name ): void {
		delete_option( self::option( $name ) );
	}

	/**
	 * One try: add the option, or replace it when it has expired.
	 *
	 * @param string $name Lock name.
	 * @param int    $ttl  Time to live.
	 */
	private static function take( string $name, int $ttl ): bool {
		$option = self::option( $name );
		$now    = Clock::now();
		if ( add_option( $option, (string) ( $now + $ttl ), '', false ) ) {
			return true;
		}
		wp_cache_delete( $option, 'options' );
		wp_cache_delete( 'notoptions', 'options' );
		$expires = (float) get_option( $option, 0 );
		if ( $expires > $now ) {
			return false;
		}
		delete_option( $option );
		return add_option( $option, (string) ( $now + $ttl ), '', false );
	}

	/**
	 * The option holding the lock.
	 *
	 * @param string $name Lock name.
	 */
	private static function option( string $name ): string {
		return $name . '_lock';
	}
}
