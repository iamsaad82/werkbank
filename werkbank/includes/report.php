<?php
/** Übergabebericht: ein druckbares Blatt für die Kundschaft (Browser: Drucken, als PDF sichern). */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Werkbank_Report {
	const SUMMARY = 'werkbank_summary';

	public static function init() {
		add_action( 'admin_post_werkbank_report', function () {
			if ( ! current_user_can( 'manage_options' ) ) {
				wp_die( '', '', 403 );
			}
			check_admin_referer( 'werkbank_report' );
			nocache_headers();
			header( 'Content-Type: text/html; charset=utf-8' );
			self::render();
			exit;
		} );
	}

	public static function save_summary( $text ) {
		$text = trim( sanitize_textarea_field( (string) $text ) );
		if ( '' === $text || mb_strlen( $text ) > 3000 ) {
			throw new Exception( 'text: 1 bis 3000 Zeichen.' );
		}
		update_option( self::SUMMARY, $text, false );
		return array( 'saved' => true, 'report' => 'In WordPress unter Werkzeuge → Werkbank → Übergabebericht öffnen.' );
	}

	private static function t( $de, $en ) {
		return Werkbank_Admin::t( $de, $en );
	}

	private static function date( $at ) {
		return wp_date( self::t( 'j. F Y, H:i', 'F j, Y, H:i' ), $at );
	}

	/** Änderungen, die noch gelten. Nicht veröffentlichte Entwürfe interessieren die Kundschaft nicht. */
	private static function changes() {
		return array_filter( Werkbank_Journal::all(), function ( $e ) {
			return ! $e['undone'] && ( 'created' !== $e['type'] || 'publish' === get_post_status( (int) $e['target'] ) );
		} );
	}

	private static function rankings( array $changes ) {
		$s = get_option( Werkbank_SEO::OPT );
		echo '<h2>' . esc_html( self::t( 'Auffindbarkeit in Suchmaschinen', 'Search engine visibility' ) ) . '</h2>';
		if ( empty( $s['done'] ) || empty( $s['result']['complete'] ) ) {
			echo '<p>' . esc_html( self::t( 'Es liegt kein vollständiger Vorher-Nachher-Vergleich vor.', 'There is no complete before and after comparison.' ) ) . '</p>';
			return;
		}
		$r       = $s['result'];
		$checked = count( array_filter( $s['pages'], function ( $p ) {
			return 200 === $p['status'];
		} ) );
		$moved   = array();
		$gone    = array();
		$changed = array();
		foreach ( $r['findings'] as $f ) {
			if ( isset( $f['changed'] ) ) {
				$changed[] = $f;
			} elseif ( $f['to'] ) {
				$moved[] = $f;
			} else {
				$gone[] = $f;
			}
		}
		echo '<p>' . esc_html( sprintf( self::t( 'Verglichen am %1$s mit dem Stand vom %2$s.', 'Compared on %1$s with the state of %2$s.' ), self::date( $r['at'] ), self::date( $s['at'] ) ) ) . '</p>';
		foreach ( $changes as $e ) {
			if ( $e['at'] > $r['at'] ) {
				echo '<p class="warn">' . esc_html( self::t( 'Nach diesem Vergleich wurde noch etwas geändert.', 'Something was changed after this comparison.' ) ) . '</p>';
				break;
			}
		}
		echo '<table>';
		foreach ( array(
			array( self::t( 'Adressen vorher', 'Addresses before' ), $checked ),
			array( self::t( 'davon unverändert', 'unchanged' ), $checked - count( $r['findings'] ) ),
			array( self::t( 'mit geänderten Angaben', 'with changed details' ), count( $changed ) ),
			array( self::t( 'weitergeleitet', 'redirected' ), count( $moved ) ),
			array( self::t( 'nicht mehr erreichbar', 'no longer reachable' ), count( $gone ) ),
			array( self::t( 'neue Adressen', 'new addresses' ), count( $r['new_paths'] ) ),
		) as $row ) {
			echo '<tr><td>' . esc_html( $row[0] ) . '</td><td>' . (int) $row[1] . '</td></tr>';
		}
		echo '</table>';
		$names = array( 'title' => self::t( 'Seitentitel', 'page title' ), 'description' => self::t( 'Beschreibung', 'description' ), 'canonical' => 'Canonical', 'h1' => self::t( 'Überschrift', 'headline' ), 'noindex' => self::t( 'Sichtbarkeit für Suchmaschinen', 'visibility to search engines' ) );
		if ( $gone || $moved || $changed ) {
			echo '<ul>';
			foreach ( $gone as $f ) {
				echo '<li><code>' . esc_html( rawurldecode( $f['path'] ) ) . '</code> ' . esc_html( self::t( 'ist nicht mehr erreichbar', 'is no longer reachable' ) ) . '</li>';
			}
			foreach ( $moved as $f ) {
				echo '<li><code>' . esc_html( rawurldecode( $f['path'] ) ) . '</code> → <code>' . esc_html( rawurldecode( $f['to'] ) ) . '</code></li>';
			}
			foreach ( $changed as $f ) {
				echo '<li><code>' . esc_html( rawurldecode( $f['path'] ) ) . '</code> ' . esc_html( self::t( 'geändert: ', 'changed: ' ) . implode( ', ', array_intersect_key( $names, $f['changed'] ) ) ) . '</li>';
			}
			echo '</ul>';
		}
	}

	public static function render() {
		$changes = self::changes();
		$summary = (string) get_option( self::SUMMARY );
		$font    = plugins_url( 'assets/', __DIR__ );
		echo '<!DOCTYPE html><html lang="' . esc_attr( substr( determine_locale(), 0, 2 ) ) . '"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex">';
		echo '<title>' . esc_html( self::t( 'Übergabebericht', 'Handover report' ) . ' – ' . wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ) ) . '</title><style>';
		echo '@font-face{font-family:t;src:url(' . esc_url( $font . 'outfit.woff2' ) . ')}@font-face{font-family:x;src:url(' . esc_url( $font . 'instrument-sans.woff2' ) . ')}';
		echo 'body{font:15px/1.55 x,system-ui,sans-serif;color:#121416;max-width:42rem;margin:0 auto;padding:2.5rem 1.5rem}h1,h2{font-family:t,system-ui,sans-serif;letter-spacing:-.022em;line-height:1.1;text-wrap:balance}h1{font-size:2.5rem;margin:0}h1 span{display:block;color:#50565c}h2{font-size:1.4rem;margin:2.25rem 0 .75rem;padding-top:1.25rem;border-top:1px solid #dadde1;break-after:avoid}';
		echo 'table{border-collapse:collapse;width:100%}td{padding:.35rem 0;border-bottom:1px solid #dadde1}td+td{text-align:right}ul{padding-left:1.1rem}li{margin:.3rem 0;break-inside:avoid;overflow-wrap:anywhere}small{color:#50565c}.warn{color:#7a4300}footer{margin-top:3rem;color:#50565c;font-size:.8rem}button{font:inherit;border:0;border-radius:99px;background:#121416;color:#fff;padding:.6rem 1.25rem;cursor:pointer;margin-bottom:2rem}@media print{button{display:none}body{padding:0}}@page{margin:18mm}';
		echo '</style></head><body><button type="button" onclick="print()">' . esc_html( self::t( 'Drucken oder als PDF sichern', 'Print or save as PDF' ) ) . '</button>';
		echo '<h1>' . esc_html( self::t( 'Übergabebericht.', 'Handover report.' ) ) . '<span>' . esc_html( wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ) ) . '</span></h1>';
		echo '<p><small>' . esc_html( home_url() . ' · ' . self::date( time() ) ) . '</small></p>';
		if ( '' !== $summary ) {
			echo '<h2>' . esc_html( self::t( 'Was gemacht wurde', 'What was done' ) ) . '</h2><p>' . nl2br( esc_html( $summary ) ) . '</p>';
		}
		self::rankings( $changes );
		echo '<h2>' . esc_html( self::t( 'Änderungen im Einzelnen', 'Changes in detail' ) ) . '</h2>';
		if ( $changes ) {
			echo '<ul>';
			foreach ( $changes as $e ) {
				echo '<li>' . esc_html( Werkbank_Admin::readable( $e['note'] ) ) . ' <small>' . esc_html( self::date( $e['at'] ) ) . '</small></li>';
			}
			echo '</ul>';
			if ( count( Werkbank_Journal::all() ) >= Werkbank_Journal::MAX ) {
				echo '<p><small>' . esc_html( sprintf( self::t( 'Das Protokoll hält die letzten %d Einträge.', 'The journal keeps the last %d entries.' ), Werkbank_Journal::MAX ) ) . '</small></p>';
			}
		} else {
			echo '<p>' . esc_html( self::t( 'Keine Änderungen protokolliert.', 'No changes recorded.' ) ) . '</p>';
		}
		echo '<h2>' . esc_html( self::t( 'Zugang', 'Access' ) ) . '</h2>';
		$a = Werkbank_Access::info();
		echo $a
			? '<p class="warn">' . esc_html( sprintf( self::t( 'Der befristete Zugang ist noch offen, bis %s.', 'The temporary access is still open, until %s.' ), self::date( $a['expires'] ) ) ) . '</p>'
			: '<p>' . esc_html( self::t( 'Der befristete Zugang ist gesperrt. Kein Schlüssel ist gültig.', 'The temporary access is locked. No key is valid.' ) ) . '</p>';
		require_once ABSPATH . 'wp-admin/includes/plugin.php';
		$stay = array();
		if ( is_plugin_active( Werkbank_Types::PLUGIN ) ) {
			$stay[] = self::t( 'Inhaltstypen (eigene Bereiche und Felder)', 'Inhaltstypen (custom content types and fields)' );
		}
		if ( is_plugin_active( Werkbank_SEO::REDIRECT ) ) {
			$stay[] = self::t( 'Weiterleitungen (alte Adressen führen auf neue)', 'Weiterleitungen (old addresses lead to new ones)' );
		}
		if ( $stay ) {
			echo '<p>' . esc_html( self::t( 'Diese kleinen Plugins bleiben auf der Website und werden gebraucht:', 'These small plugins stay on the website and are needed:' ) ) . '</p><ul><li>' . implode( '</li><li>', array_map( 'esc_html', $stay ) ) . '</li></ul>';
		}
		echo '<footer>Werkbank · powered by pxl.systems</footer></body></html>';
	}
}
