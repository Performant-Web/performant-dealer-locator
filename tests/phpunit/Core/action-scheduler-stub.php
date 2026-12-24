<?php
/**
 * Stand-ins for Action Scheduler's functions that record their calls (loaded in a separate process only).
 *
 * @package Performant\DealerLocator
 */

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals, Squiz.Commenting.FunctionComment.MissingParamTag, Generic.CodeAnalysis.UnusedFunctionParameter

if ( ! function_exists( 'as_schedule_single_action' ) ) {
	/**
	 * Record the call.
	 */
	function as_schedule_single_action( $timestamp, $hook, $args = array(), $group = '' ) {
		$GLOBALS['perfdealer_as_calls'][] = array( $timestamp, $hook, $args, $group );
		return 1;
	}
}

if ( ! function_exists( 'as_unschedule_all_actions' ) ) {
	/**
	 * Record nothing; unscheduling is not what the test checks.
	 */
	function as_unschedule_all_actions( $hook = '', $args = array(), $group = '' ) {
		return null;
	}
}
