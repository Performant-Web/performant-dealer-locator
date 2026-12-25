<?php
/**
 * Test fixture: a child theme's result template, without the phone.
 *
 * @package Performant\DealerLocator
 */

echo '<strong class="child-result" data-perfdealer="name">' . esc_html( $dealer['name'] ) . '</strong>';
echo '<br data-perfdealer-if="place"><span data-perfdealer="place">' . esc_html( trim( ( $dealer['city'] ?? '' ) . ' ' . ( $dealer['postcode'] ?? '' ) ) ) . '</span>';
