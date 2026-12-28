<?php
/**
 * Plugin Name: Inhaltstypen (mit der Werkbank angelegt)
 * Description: Registriert eigene Inhaltstypen, Taxonomien und Felder. Bleibt aktiv, auch wenn die Werkbank gelöscht ist.
 * Version:     1.0.0
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

function wbt_types() {
	$o = get_option( 'wbt_types' );
	return array(
		'post_types' => isset( $o['post_types'] ) ? (array) $o['post_types'] : array(),
		'taxonomies' => isset( $o['taxonomies'] ) ? (array) $o['taxonomies'] : array(),
	);
}

add_action( 'init', function () {
	$all = wbt_types();
	foreach ( $all['post_types'] as $slug => $t ) {
		register_post_type( $slug, array(
			'labels'       => array( 'name' => $t['plural'], 'singular_name' => $t['singular'], 'add_new_item' => $t['singular'] . ' hinzufügen', 'edit_item' => $t['singular'] . ' bearbeiten' ),
			'public'       => (bool) $t['public'],
			'show_ui'      => true,
			'show_in_rest' => true,
			'has_archive'  => (bool) $t['has_archive'],
			'hierarchical' => (bool) $t['hierarchical'],
			'supports'     => $t['supports'],
			'menu_icon'    => $t['icon'],
			'rewrite'      => array( 'slug' => $t['url'], 'with_front' => false ),
		) );
	}
	foreach ( $all['taxonomies'] as $slug => $t ) {
		register_taxonomy( $slug, $t['post_types'], array(
			'labels'            => array( 'name' => $t['plural'], 'singular_name' => $t['singular'] ),
			'public'            => true,
			'show_in_rest'      => true,
			'show_admin_column' => true,
			'hierarchical'      => (bool) $t['hierarchical'],
			'rewrite'           => array( 'slug' => $t['url'], 'with_front' => false ),
		) );
	}
	if ( get_option( 'wbt_flush' ) ) {
		delete_option( 'wbt_flush' );
		flush_rewrite_rules( false );
	}
}, 9 );

/* Felder: einfache Eingaben unter dem Editor. */
add_action( 'add_meta_boxes', function ( $type ) {
	$all = wbt_types();
	if ( empty( $all['post_types'][ $type ]['fields'] ) ) {
		return;
	}
	add_meta_box( 'wbt_fields', 'Angaben', function ( $post ) use ( $all, $type ) {
		wp_nonce_field( 'wbt_fields', 'wbt_nonce' );
		foreach ( $all['post_types'][ $type ]['fields'] as $f ) {
			$v = (string) get_post_meta( $post->ID, $f['key'], true );
			echo '<p><label><strong>' . esc_html( $f['label'] ) . '</strong><br>';
			if ( 'textarea' === $f['type'] ) {
				echo '<textarea class="widefat" rows="4" name="wbt[' . esc_attr( $f['key'] ) . ']">' . esc_textarea( $v ) . '</textarea>';
			} else {
				echo '<input class="widefat" type="' . esc_attr( $f['type'] ) . '" name="wbt[' . esc_attr( $f['key'] ) . ']" value="' . esc_attr( $v ) . '">';
			}
			echo '</label></p>';
		}
	}, $type );
} );

add_action( 'save_post', function ( $id, $post ) {
	if ( ! isset( $_POST['wbt_nonce'] ) || ! wp_verify_nonce( sanitize_key( $_POST['wbt_nonce'] ), 'wbt_fields' ) || ! current_user_can( 'edit_post', $id ) ) {
		return;
	}
	$all = wbt_types();
	foreach ( isset( $all['post_types'][ $post->post_type ]['fields'] ) ? $all['post_types'][ $post->post_type ]['fields'] : array() as $f ) {
		if ( isset( $_POST['wbt'][ $f['key'] ] ) ) {
			$v = wp_unslash( $_POST['wbt'][ $f['key'] ] );
			update_post_meta( $id, $f['key'], wp_slash( 'textarea' === $f['type'] ? sanitize_textarea_field( $v ) : sanitize_text_field( $v ) ) );
		}
	}
}, 10, 2 );

/* Ausgabe im Inhalt oder in Vorlagen: [feld name="preis"] */
add_shortcode( 'feld', function ( $atts ) {
	$key = isset( $atts['name'] ) ? sanitize_key( $atts['name'] ) : '';
	$all = wbt_types();
	$id  = get_the_ID();
	foreach ( isset( $all['post_types'][ get_post_type( $id ) ]['fields'] ) ? $all['post_types'][ get_post_type( $id ) ]['fields'] : array() as $f ) {
		if ( $f['key'] === $key ) {
			return nl2br( esc_html( (string) get_post_meta( $id, $key, true ) ) );
		}
	}
	return '';
} );
