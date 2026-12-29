<?php
/**
 * Plugin Name: Weiterleitungen (mit der Werkbank angelegt)
 * Description: Leitet alte Adressen dauerhaft auf neue. Bleibt aktiv, auch wenn die Werkbank gelöscht ist.
 * Version:     1.0.0
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_action( 'template_redirect', function () {
	if ( ! is_404() ) {
		return;
	}
	$all  = (array) get_option( 'wbt_redirects' );
	$path = rtrim( rawurldecode( (string) wp_parse_url( isset( $_SERVER['REQUEST_URI'] ) ? wp_unslash( $_SERVER['REQUEST_URI'] ) : '', PHP_URL_PATH ) ), '/' ); // phpcs:ignore -- nur zum Nachschlagen.
	if ( isset( $all[ $path ] ) && wp_safe_redirect( $all[ $path ], 301 ) ) {
		exit;
	}
}, 1 );
