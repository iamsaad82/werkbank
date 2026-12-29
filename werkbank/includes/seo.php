<?php
/**
 * Rankingschutz: vor dem Umbau festhalten, was Suchmaschinen sehen, danach vergleichen,
 * verschwundene Adressen weiterleiten. Gelesen wird die fertige Seite, so zählen auch SEO-Plugins.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Werkbank_SEO {
	const OPT      = 'werkbank_seo';
	const BATCH    = 20;
	const MAX      = 500;
	const REDIRECT = 'werkbank-weiterleitungen/werkbank-weiterleitungen.php';

	/** Alle öffentlichen Adressen als Pfad (mit Query bei einfachen Permalinks). */
	private static function paths() {
		$urls  = array( home_url( '/' ) );
		$types = array_diff( get_post_types( array( 'public' => true ) ), array( 'attachment' ) );
		$types = array_filter( $types, 'is_post_type_viewable' );
		foreach ( get_posts( array( 'post_type' => $types, 'post_status' => 'publish', 'numberposts' => self::MAX, 'orderby' => 'ID', 'order' => 'ASC' ) ) as $p ) {
			$urls[] = get_permalink( $p );
		}
		foreach ( $types as $type ) {
			$urls[] = get_post_type_archive_link( $type );
		}
		foreach ( get_terms( array( 'taxonomy' => array_values( get_taxonomies( array( 'public' => true ) ) ), 'hide_empty' => true, 'number' => self::MAX ) ) as $term ) {
			$link   = get_term_link( $term );
			$urls[] = is_wp_error( $link ) ? '' : $link;
		}
		$paths = array();
		foreach ( array_filter( $urls ) as $url ) {
			$paths[] = self::path( $url );
		}
		return array_slice( array_values( array_unique( $paths ) ), 0, self::MAX );
	}

	private static function path( $url ) {
		$u = wp_parse_url( $url );
		return ( empty( $u['path'] ) ? '/' : $u['path'] ) . ( empty( $u['query'] ) ? '' : '?' . $u['query'] );
	}

	private static function origin() {
		$u = wp_parse_url( home_url() );
		return $u['scheme'] . '://' . $u['host'] . ( empty( $u['port'] ) ? '' : ':' . $u['port'] );
	}

	/** Holt nur Seiten der eigenen Website und folgt keiner Weiterleitung. */
	private static function read( $path ) {
		$res = wp_remote_get( self::origin() . $path, array( 'timeout' => 10, 'redirection' => 0, 'headers' => array( 'Cache-Control' => 'no-cache' ) ) );
		if ( is_wp_error( $res ) ) {
			return array( 'status' => 0, 'error' => $res->get_error_message() );
		}
		$status = (int) wp_remote_retrieve_response_code( $res );
		$out    = array( 'status' => $status );
		if ( $status >= 300 && $status < 400 ) {
			$out['location'] = self::path( (string) wp_remote_retrieve_header( $res, 'location' ) );
			return $out;
		}
		if ( 200 !== $status ) {
			return $out;
		}
		$doc  = new DOMDocument();
		$body = wp_remote_retrieve_body( $res );
		$old  = libxml_use_internal_errors( true );
		$doc->loadHTML( '<?xml encoding="utf-8">' . ( '' === $body ? '<html></html>' : $body ) );
		libxml_clear_errors();
		libxml_use_internal_errors( $old );
		$x    = new DOMXPath( $doc );
		$text = function ( $query ) use ( $x ) {
			$found = array();
			foreach ( $x->query( $query ) as $node ) {
				$found[] = trim( preg_replace( '/\s+/u', ' ', $node->textContent ) );
			}
			return implode( ' | ', array_slice( array_filter( $found, 'strlen' ), 0, 3 ) );
		};
		$robots             = $text( '//meta[@name="robots"]/@content' ) . ' ' . implode( ' ', (array) wp_remote_retrieve_header( $res, 'x-robots-tag' ) );
		$out['title']       = $text( '//head/title' );
		$out['description'] = $text( '//meta[@name="description"]/@content' );
		$out['canonical']   = $text( '//link[@rel="canonical"]/@href' );
		$out['h1']          = $text( '//h1' );
		$out['noindex']     = false !== stripos( $robots, 'noindex' );
		return $out;
	}

	public static function snapshot( $offset, $replace ) {
		if ( ! class_exists( 'DOMDocument' ) ) {
			throw new Exception( 'Auf diesem Server fehlt die PHP-Erweiterung DOM.' );
		}
		$s = get_option( self::OPT );
		if ( 0 === $offset ) {
			if ( ! empty( $s['done'] ) && ! $replace ) {
				throw new Exception( 'Es gibt schon einen Stand vom ' . wp_date( 'd.m.Y H:i', $s['at'] ) . '. Nach einem Umbau seo_compare nutzen. Nur mit replace: true überschreiben (der alte Stand ist dann weg).' );
			}
			$s = array( 'at' => time(), 'paths' => self::paths(), 'pages' => array(), 'done' => false );
		}
		if ( empty( $s['paths'] ) || count( $s['pages'] ) !== $offset ) {
			throw new Exception( 'offset passt nicht. Mit 0 neu beginnen.' );
		}
		foreach ( array_slice( $s['paths'], $offset, self::BATCH ) as $path ) {
			$page = self::read( $path );
			if ( 0 === $offset && 0 === $page['status'] ) {
				throw new Exception( 'Die Website kann sich selbst nicht aufrufen: ' . $page['error'] );
			}
			$s['pages'][ $path ] = $page;
		}
		$next      = count( $s['pages'] );
		$s['done'] = $next >= count( $s['paths'] );
		update_option( self::OPT, $s, false );
		return array( 'pages' => $next, 'of' => count( $s['paths'] ), 'next_offset' => $s['done'] ? null : $next );
	}

	public static function compare( $offset ) {
		$s = get_option( self::OPT );
		if ( empty( $s['done'] ) ) {
			throw new Exception( 'Kein vollständiger Stand. Vor dem Umbau seo_snapshot bis zum Ende aufrufen.' );
		}
		$findings = array();
		foreach ( array_slice( $s['pages'], $offset, self::BATCH, true ) as $path => $old ) {
			$now = self::read( $path );
			if ( 200 === $old['status'] && 200 !== $now['status'] ) {
				$to         = isset( $now['location'] ) ? $now['location'] : null;
				$findings[] = array( 'path' => $path, 'problem' => $to ? 'leitet jetzt weiter' : 'nicht mehr erreichbar', 'status' => $now['status'], 'to' => $to );
				continue;
			}
			if ( 200 !== $now['status'] ) {
				continue;
			}
			$changed = array();
			foreach ( array( 'title', 'description', 'canonical', 'h1', 'noindex' ) as $key ) {
				if ( isset( $old[ $key ] ) && $old[ $key ] !== $now[ $key ] ) {
					$changed[ $key ] = array( 'before' => $old[ $key ], 'now' => $now[ $key ] );
				}
			}
			if ( $changed ) {
				$findings[] = array( 'path' => $path, 'changed' => $changed );
			}
		}
		// Ergebnis für den Übergabebericht merken.
		if ( 0 === $offset ) {
			$s['result'] = array( 'findings' => array(), 'new_paths' => array() );
		}
		$next = $offset + self::BATCH;
		$out  = array( 'snapshot' => wp_date( 'c', $s['at'] ), 'of' => count( $s['pages'] ), 'findings' => $findings, 'next_offset' => $next < count( $s['pages'] ) ? $next : null );
		if ( null === $out['next_offset'] ) {
			$out['new_paths'] = array_values( array_diff( self::paths(), array_keys( $s['pages'] ) ) );
		}
		if ( isset( $s['result'] ) ) {
			$s['result']['findings']  = array_merge( $s['result']['findings'], $findings );
			$s['result']['complete']  = null === $out['next_offset'];
			$s['result']['new_paths'] = isset( $out['new_paths'] ) ? $out['new_paths'] : array();
			$s['result']['at']        = time();
			update_option( self::OPT, $s, false );
		}
		return $out;
	}

	/** Weiterleitungen gelten nur für Adressen, die sonst nicht gefunden würden. */
	public static function redirects( $action, $from, $to ) {
		$all = get_option( 'wbt_redirects' );
		$all = is_array( $all ) ? $all : array();
		if ( 'list' === $action ) {
			return array( 'redirects' => $all );
		}
		$from = rtrim( rawurldecode( (string) $from ), '/' );
		if ( ! preg_match( '#^/(?!/)(?!wp-admin|wp-json|wp-login)[^\s?\#]+$#u', $from ) ) {
			throw new Exception( 'from: ein Pfad wie /alte-seite, ohne Domain und Query.' );
		}
		$before = $all;
		if ( 'remove' === $action ) {
			if ( ! isset( $all[ $from ] ) ) {
				throw new Exception( 'Diese Weiterleitung gibt es nicht.' );
			}
			unset( $all[ $from ] );
			$note = 'Weiterleitung entfernt: ' . $from;
		} elseif ( 'add' === $action ) {
			$to = (string) $to;
			if ( preg_match( '#^/(?!/)#', $to ) ) {
				$to = self::origin() . $to;
			}
			// Nur auf die eigene Website, damit ein Schlüssel Besucher nicht woandershin lenkt.
			if ( 0 !== strpos( $to, self::origin() . '/' ) || rtrim( rawurldecode( self::path( $to ) ), '/' ) === $from ) {
				throw new Exception( 'to: eine andere Adresse auf dieser Website.' );
			}
			$all[ $from ] = esc_url_raw( $to );
			$note         = 'Weiterleitung: ' . $from . ' → ' . self::path( $to );
		} else {
			throw new Exception( 'action: list, add oder remove.' );
		}
		Werkbank_Types::companion( self::REDIRECT, 'Weiterleitungs-Plugin' );
		update_option( 'wbt_redirects', $all, true );
		return array( 'change' => Werkbank_Journal::add( 'options', 'wbt_redirects', array( 'wbt_redirects' => $before ), $note ) );
	}
}
