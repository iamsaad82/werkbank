<?php
/**
 * Solange die Werkbank nicht auf wordpress.org liegt: WordPress erfährt neue Versionen
 * aus den GitHub-Releases und bietet sie unter „Plugins“ wie jedes Update an.
 * Für wordpress.org muss diese Datei samt „Update URI“ raus, dort sind eigene Updater verboten.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Werkbank_Updater {

	const REPO  = 'https://github.com/iamsaad82/werkbank';
	const API   = 'https://api.github.com/repos/iamsaad82/werkbank/releases/latest';
	const CACHE = 'werkbank_release';
	/** Bis zu dieser WordPress-Version ausprobiert; vor einem Release nachziehen. */
	const TESTED = '7.2';

	public static function init() {
		add_filter( 'update_plugins_github.com', array( __CLASS__, 'update' ), 10, 3 );
		add_filter( 'plugins_api', array( __CLASS__, 'details' ), 10, 3 );
		// „Erneut suchen“ unter Aktualisierungen soll wirklich neu nachsehen. Priorität 9, weil
		// WordPress selbst auf 10 sucht und dabei sonst noch den alten Stand bekommt.
		add_action( 'load-update-core.php', function () {
			if ( ! empty( $_GET['force-check'] ) ) { // phpcs:ignore -- nur Zwischenspeicher leeren.
				delete_site_transient( self::CACHE );
			}
		}, 9 );
	}

	private static function file() {
		return plugin_basename( dirname( __DIR__ ) . '/werkbank.php' );
	}

	private static function asset( $name ) {
		return plugins_url( 'assets/' . $name, dirname( __DIR__ ) . '/werkbank.php' ) . '?ver=' . WERKBANK_VERSION;
	}

	/** Die Release-Texte sind Markdown; hier reichen Absätze, Fett und Kursiv. */
	private static function notes( $text ) {
		$text = preg_replace( array( '/\*\*(.+?)\*\*/s', '/\*(.+?)\*/s', '/`(.+?)`/' ), array( '<strong>$1</strong>', '<em>$1</em>', '<code>$1</code>' ), esc_html( $text ) );
		return wpautop( $text );
	}

	/** Neuestes Release oder leer. Auch Fehlschläge werden gemerkt, sonst bremst jeder Aufruf. */
	private static function release() {
		$r = get_site_transient( self::CACHE );
		if ( is_array( $r ) ) {
			return $r;
		}
		$r    = array();
		$res  = wp_remote_get( self::API, array( 'timeout' => 10, 'headers' => array( 'Accept' => 'application/vnd.github+json' ) ) );
		$data = 200 === wp_remote_retrieve_response_code( $res ) ? json_decode( wp_remote_retrieve_body( $res ), true ) : null;
		foreach ( isset( $data['assets'] ) ? $data['assets'] : array() as $asset ) {
			// Nur das Zip aus den Releases genau dieses Repositorys annehmen.
			if ( 'werkbank.zip' === $asset['name'] && 0 === strpos( $asset['browser_download_url'], self::REPO . '/releases/download/' ) ) {
				$r = array( 'version' => ltrim( $data['tag_name'], 'v' ), 'package' => $asset['browser_download_url'], 'url' => $data['html_url'], 'notes' => (string) $data['body'] );
			}
		}
		set_site_transient( self::CACHE, $r, $r ? 6 * HOUR_IN_SECONDS : HOUR_IN_SECONDS );
		return $r;
	}

	public static function update( $update, $plugin, $file ) {
		$r = self::file() === $file ? self::release() : array();
		return $r ? array( 'slug' => 'werkbank', 'version' => $r['version'], 'package' => $r['package'], 'url' => $r['url'], 'requires' => '6.2', 'requires_php' => '7.4', 'tested' => self::TESTED, 'icons' => array( 'svg' => self::asset( 'icon.svg' ), 'default' => self::asset( 'icon.svg' ) ) ) : $update;
	}

	/** „Details ansehen“ fragt sonst bei wordpress.org, wo es die Werkbank nicht gibt. */
	public static function details( $result, $action, $args ) {
		if ( 'plugin_information' !== $action || empty( $args->slug ) || 'werkbank' !== $args->slug ) {
			return $result;
		}
		$r = self::release();
		if ( ! $r ) {
			return $result;
		}
		$about = Werkbank_Admin::t(
			'Claude baut diese WordPress-Seite um: Zugang auf Zeit, Vorschau vor dem Veröffentlichen, Änderungen zum Zurücknehmen.',
			'Claude rebuilds this WordPress site: temporary access, preview before publishing, changes you can undo.'
		);
		return (object) array(
			'name'          => 'Werkbank',
			'slug'          => 'werkbank',
			'version'       => $r['version'],
			'author'        => '<a href="https://pxl.systems">pxl.systems</a>',
			'homepage'      => self::REPO,
			'download_link' => $r['package'],
			'requires'      => '6.2',
			'requires_php'  => '7.4',
			'tested'        => self::TESTED,
			'banners'       => array( 'low' => self::asset( 'banner.svg' ), 'high' => self::asset( 'banner.svg' ) ),
			'sections'      => array( 'description' => '<p>' . esc_html( $about ) . '</p>', 'changelog' => self::notes( $r['notes'] ) ),
		);
	}
}
