<?php
/**
 * Fixture: a child theme's dealer page, which prints what it was given.
 *
 * @package Performant\DealerLocator
 */

echo 'child-dealer-page:' . esc_html( $dealer['name'] . ':' . $dealer['address1'] );
