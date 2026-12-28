<?php
/**
 * Kopie und Freigabe: Über den Zugang lassen sich Live-Inhalte nicht ändern.
 * Gearbeitet wird an Kopien; live stellt sie nur ein Mensch unter Werkzeuge → Werkbank.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Werkbank_Review {
	/** An, solange ein Werkzeug läuft. */
	private static $on = false;

	const SKIP    = '/^(_edit_|_werkbank_|_wp_old_|_wp_trash_|_elementor_css|_elementor_element_cache|_elementor_page_assets|_elementor_controls_usage|_pingme|_encloseme)/';
	const CONTENT = '/^(_elementor_(data|page_settings|edit_mode)|_bricks_|_fl_builder_|_wp_page_template|_thumbnail_id|_yoast_wpseo_|rank_math_)/';
	const HINT    = 'Diese Seite ist live. Erst mit create_draft_copy eine Kopie anlegen, dort arbeiten und request_approval aufrufen.';

	public static function init() {
		add_filter( 'wp_insert_post_empty_content', array( __CLASS__, 'block_update' ), 10, 2 );
		add_filter( 'wp_insert_post_data', array( __CLASS__, 'keep_draft' ), 10, 2 );
		add_filter( 'pre_trash_post', array( __CLASS__, 'block_delete' ), 10, 2 );
		add_filter( 'pre_delete_post', array( __CLASS__, 'block_delete' ), 10, 2 );
		foreach ( array( 'add', 'update', 'delete' ) as $op ) {
			add_filter( $op . '_post_metadata', array( __CLASS__, 'block_meta' ), 10, 3 );
		}
	}

	public static function guarded( callable $work ) {
		$was      = self::$on;
		self::$on = 'review' === Werkbank_Access::mode();
		try {
			return $work();
		} finally {
			self::$on = $was;
		}
	}

	public static function active() {
		return self::$on;
	}

	private static function viewable( $type ) {
		return 'attachment' !== $type && is_post_type_viewable( $type );
	}

	private static function is_live( $id ) {
		$p = $id ? get_post( $id ) : null;
		return $p && self::viewable( $p->post_type ) && in_array( $p->post_status, array( 'publish', 'future', 'private' ), true );
	}

	public static function block_update( $empty, $postarr ) {
		if ( self::$on && ! empty( $postarr['ID'] ) && self::is_live( (int) $postarr['ID'] ) ) {
			throw new Exception( self::HINT );
		}
		return $empty;
	}

	public static function keep_draft( $data, $postarr ) {
		if ( self::$on && self::viewable( $data['post_type'] ) && in_array( $data['post_status'], array( 'publish', 'future', 'private' ), true ) ) {
			throw new Exception( 'Veröffentlichen geht nur über die Freigabe: request_approval.' );
		}
		return $data;
	}

	public static function block_delete( $result, $post ) {
		if ( self::$on && $post && self::is_live( $post->ID ) ) {
			throw new Exception( self::HINT );
		}
		return $result;
	}

	public static function block_meta( $result, $id, $key ) {
		if ( self::$on && preg_match( self::CONTENT, $key ) && self::is_live( $id ) ) {
			throw new Exception( self::HINT );
		}
		return $result;
	}

	/* ---------- Kopie ---------- */

	private static function meta( $id ) {
		$out = array();
		foreach ( get_post_meta( $id ) as $k => $v ) {
			if ( ! preg_match( self::SKIP, $k ) ) {
				$out[ $k ] = maybe_unserialize( $v[0] );
			}
		}
		return $out;
	}

	private static function fingerprint( $id ) {
		$p = get_post( $id );
		return md5( serialize( array( $p->post_title, $p->post_content, $p->post_excerpt, get_post_meta( $id, '_elementor_data', true ), get_post_meta( $id, '_bricks_page_content_2', true ) ) ) );
	}

	/** Merkt an der Kopie, woher sie kommt und wie das Original dabei aussah. */
	public static function remember( $copy, $source ) {
		update_post_meta( $copy, '_werkbank_source', $source );
		update_post_meta( $copy, '_werkbank_base', self::fingerprint( $source ) );
		update_post_meta( $copy, '_werkbank_keys', array_map( function ( $v ) {
			return md5( serialize( $v ) );
		}, self::meta( $source ) ) );
		update_post_meta( $copy, '_werkbank_terms', self::terms( $source ) );
	}

	private static function terms( $id ) {
		$out = array();
		foreach ( get_object_taxonomies( get_post_type( $id ) ) as $tax ) {
			$ids = wp_get_object_terms( $id, $tax, array( 'fields' => 'ids' ) );
			sort( $ids );
			$out[ $tax ] = $ids;
		}
		return $out;
	}

	public static function request( WP_Post $p, $note ) {
		if ( 'draft' !== $p->post_status && 'pending' !== $p->post_status ) {
			throw new Exception( 'Zur Freigabe geht nur ein Entwurf.' );
		}
		update_post_meta( $p->ID, '_werkbank_review', wp_slash( array( 'note' => sanitize_textarea_field( $note ), 'at' => time() ) ) );
		return array( 'waiting' => true, 'approve_here' => admin_url( 'tools.php?page=werkbank' ), 'preview' => Werkbank_Design::preview_link( $p->ID ), 'note' => 'Freigeben kann nur ein Mensch in WordPress.' );
	}

	public static function waiting() {
		return get_posts( array( 'post_type' => 'any', 'post_status' => array( 'draft', 'pending' ), 'meta_key' => '_werkbank_review', 'posts_per_page' => 100 ) );
	}

	/** Direkter Zugang: Kopie ohne Umweg auf die Live-Seite übernehmen, mit undo. */
	public static function go_live( WP_Post $p, $force ) {
		if ( 'review' === Werkbank_Access::mode() ) {
			throw new Exception( 'Dieser Zugang arbeitet mit Freigabe: request_approval.' );
		}
		if ( 'draft' !== $p->post_status && 'pending' !== $p->post_status ) {
			throw new Exception( 'Live stellen geht nur mit einem Entwurf.' );
		}
		update_post_meta( $p->ID, '_werkbank_review', array( 'note' => '', 'at' => time() ) );
		try {
			self::approve( $p->ID, $force );
		} catch ( Exception $e ) {
			delete_post_meta( $p->ID, '_werkbank_review' );
			throw new Exception( str_replace( 'das Häkchen setzen', 'force=true setzen', $e->getMessage() ) );
		}
		$id      = (int) get_post_meta( $p->ID, '_werkbank_source', true );
		$id      = $id ? $id : $p->ID;
		$entries = Werkbank_Journal::all();
		return array( 'id' => $id, 'url' => get_permalink( $id ), 'change' => end( $entries )['id'] );
	}

	/* ---------- Freigabe (aus der Verwaltung) ---------- */

	public static function approve( $id, $force ) {
		$draft = get_post( $id );
		if ( ! $draft || ! get_post_meta( $id, '_werkbank_review', true ) || ! in_array( $draft->post_status, array( 'draft', 'pending' ), true ) ) {
			throw new Exception( 'Dieser Entwurf wartet nicht auf Freigabe.' );
		}
		$source = (int) get_post_meta( $id, '_werkbank_source', true );
		if ( ! $source ) {
			delete_post_meta( $id, '_werkbank_review' );
			wp_update_post( array( 'ID' => $id, 'post_status' => 'publish' ) );
			Werkbank_Journal::add( 'approved', $id, array( 'new' => true ), 'Freigegeben: ' . $draft->post_title );
			return;
		}
		$target = get_post( $source );
		if ( ! $target ) {
			throw new Exception( 'Die ursprüngliche Seite gibt es nicht mehr.' );
		}
		if ( ! $force && self::fingerprint( $source ) !== get_post_meta( $id, '_werkbank_base', true ) ) {
			throw new Exception( 'Die Live-Seite wurde seit der Kopie geändert. Zum Überschreiben das Häkchen setzen.' );
		}
		$base   = (array) get_post_meta( $id, '_werkbank_keys', true );
		$new    = self::meta( $id );
		$before = array( 'post' => array( 'post_title' => $target->post_title, 'post_content' => $target->post_content, 'post_excerpt' => $target->post_excerpt ), 'meta' => array(), 'draft' => $id );
		$title  = preg_replace( '/ \(Werkbank-Entwurf\)$/', '', $draft->post_title );

		// Nur Metadaten übernehmen, die sich in der Kopie geändert haben.
		$changed = array();
		foreach ( $new as $k => $v ) {
			if ( ! isset( $base[ $k ] ) || md5( serialize( $v ) ) !== $base[ $k ] ) {
				$changed[ $k ] = $v;
			}
		}
		foreach ( array_diff_key( $base, $new ) as $k => $unused ) {
			$changed[ $k ] = null;
		}
		foreach ( $changed as $k => $v ) {
			$before['meta'][ $k ] = metadata_exists( 'post', $source, $k ) ? array( get_post_meta( $source, $k, true ) ) : null;
		}
		$done = wp_update_post( wp_slash( array( 'ID' => $source, 'post_title' => $title, 'post_content' => $draft->post_content, 'post_excerpt' => $draft->post_excerpt ) ), true );
		if ( is_wp_error( $done ) ) {
			throw new Exception( $done->get_error_message() );
		}
		foreach ( $changed as $k => $v ) {
			null === $v ? delete_post_meta( $source, $k ) : update_post_meta( $source, $k, wp_slash( $v ) );
		}
		$base_terms = (array) get_post_meta( $id, '_werkbank_terms', true );
		foreach ( self::terms( $id ) as $tax => $ids ) {
			if ( isset( $base_terms[ $tax ] ) && $base_terms[ $tax ] !== $ids ) {
				$before['terms'][ $tax ] = self::terms( $source )[ $tax ];
				wp_set_object_terms( $source, $ids, $tax );
			}
		}
		Werkbank_Builders::flush( $source );
		delete_post_meta( $id, '_werkbank_review' );
		wp_trash_post( $id );
		Werkbank_Journal::add( 'approved', $source, $before, 'Freigegeben: ' . $title );
	}

	/** Gegenstück zu approve(), aufgerufen über das Protokoll. */
	public static function revert( $target, $before ) {
		if ( ! empty( $before['new'] ) ) {
			wp_update_post( array( 'ID' => $target, 'post_status' => 'draft' ) );
			return;
		}
		wp_update_post( wp_slash( array( 'ID' => $target ) + $before['post'] ) );
		foreach ( $before['meta'] as $k => $v ) {
			null === $v ? delete_post_meta( $target, $k ) : update_post_meta( $target, $k, wp_slash( $v[0] ) );
		}
		foreach ( isset( $before['terms'] ) ? $before['terms'] : array() as $tax => $ids ) {
			wp_set_object_terms( $target, $ids, $tax );
		}
		Werkbank_Builders::flush( $target );
		wp_untrash_post( $before['draft'] );
	}

	public static function conflict( $draft, $source ) {
		return $source && get_post( $source ) && self::fingerprint( $source ) !== get_post_meta( $draft, '_werkbank_base', true );
	}

	public static function text( $id ) {
		$p = get_post( $id );
		if ( 'elementor' === Werkbank_Builders::detect( $p ) ) {
			$lines = array();
			foreach ( Werkbank_Builders::outline( $p )['elements'] as $e ) {
				foreach ( array( 'title', 'editor', 'text', 'description_text' ) as $k ) {
					if ( ! empty( $e['settings'][ $k ] ) && is_string( $e['settings'][ $k ] ) ) {
						$lines[] = $e['settings'][ $k ];
					}
				}
			}
			$html = implode( "\n", $lines );
		} else {
			$html = preg_replace( '#<(style|script)\b.*?</\1>#s', '', $p->post_content );
		}
		return trim( preg_replace( '/\n\s*\n+/', "\n", wp_strip_all_tags( preg_replace( '#</(p|h\d|li|div)>#', "\n", $html ) ) ) );
	}
}
