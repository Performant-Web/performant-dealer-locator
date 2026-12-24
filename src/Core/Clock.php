<?php
/**
 * The clock and the wait, with a test clock that records waits instead of sleeping.
 *
 * @package Performant\DealerLocator
 */

namespace Performant\DealerLocator\Core;

/**
 * Time in seconds (float). Tests freeze it so a pace or a lock never really sleeps.
 */
final class Clock {

	/**
	 * The frozen time, or null for the real one.
	 *
	 * @var float|null
	 */
	private static ?float $now = null;

	/**
	 * Waits the frozen clock recorded, in seconds.
	 *
	 * @var array<int,float>
	 */
	private static array $waits = array();

	/**
	 * The time now, in seconds.
	 */
	public static function now(): float {
		return self::$now ?? microtime( true );
	}

	/**
	 * Wait this long. The frozen clock records the wait and moves on by it.
	 *
	 * @param float $seconds Seconds; nothing happens for 0 or less.
	 */
	public static function sleep( float $seconds ): void {
		if ( $seconds <= 0 ) {
			return;
		}
		if ( null !== self::$now ) {
			self::$waits[] = $seconds;
			self::$now    += $seconds;
			return;
		}
		usleep( (int) round( $seconds * 1000000 ) );
	}

	/**
	 * Freeze the clock at a time (tests), or with null go back to the real one. Forgets recorded waits.
	 *
	 * @param float|null $now Seconds.
	 */
	public static function freeze( ?float $now ): void {
		self::$now   = $now;
		self::$waits = array();
	}

	/**
	 * Move the frozen clock on without recording a wait (tests).
	 *
	 * @param float $seconds Seconds.
	 */
	public static function advance( float $seconds ): void {
		if ( null !== self::$now ) {
			self::$now += $seconds;
		}
	}

	/**
	 * The waits the frozen clock recorded.
	 *
	 * @return array<int,float>
	 */
	public static function waits(): array {
		return self::$waits;
	}
}
