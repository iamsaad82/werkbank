<?php
/**
 * Was spricht gegen die offenen Updates? Liest nur, was WordPress selbst schon weiß,
 * und führt nichts aus. Download-Adressen (oft mit Lizenzschlüssel) bleiben drin.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Werkbank_Updates {

	/** Kopfzeilen, mit denen Erweiterungen sagen, bis zu welcher Version sie getestet sind. */
	const TESTED_WITH = array( 'elementor/elementor.php' => 'Elementor tested up to', 'woocommerce/woocommerce.php' => 'WC tested up to' );

	private static function branch( $version ) {
		$v = explode( '.', (string) $version . '.0' );
		return (int) $v[0] . '.' . (int) $v[1];
	}

	public static function check() {
		$installed = get_plugins();
		$t         = get_site_transient( 'update_plugins' );
		$pending   = isset( $t->response ) ? (array) $t->response : array();
		$current   = isset( $t->no_update ) ? (array) $t->no_update : array();
		$wp        = get_bloginfo( 'version' );
		$after     = array();
		foreach ( $installed as $file => $p ) {
			$after[ $file ] = isset( $pending[ $file ]->new_version ) ? $pending[ $file ]->new_version : $p['Version'];
		}

		$updates = array();
		foreach ( $pending as $file => $u ) {
			if ( ! isset( $installed[ $file ] ) ) {
				continue;
			}
			$from    = $installed[ $file ]['Version'];
			$to      = isset( $u->new_version ) ? $u->new_version : '';
			$blocker = array();
			$warn    = array();
			if ( empty( $u->package ) ) {
				$blocker[] = 'WordPress hat keinen Download, meist fehlt die Lizenz oder sie ist abgelaufen.';
			}
			if ( ! empty( $u->requires_php ) && version_compare( PHP_VERSION, $u->requires_php, '<' ) ) {
				$blocker[] = 'Braucht PHP ' . $u->requires_php . ', hier läuft ' . PHP_VERSION . '.';
			}
			if ( ! empty( $u->requires ) && version_compare( $wp, $u->requires, '<' ) ) {
				$blocker[] = 'Braucht WordPress ' . $u->requires . ', hier läuft ' . $wp . '.';
			}
			if ( (int) $from !== (int) $to ) {
				$warn[] = 'Sprung der Hauptversion, Änderungen am Verhalten sind wahrscheinlicher.';
			}
			if ( ! empty( $u->tested ) && version_compare( self::branch( $u->tested ), self::branch( $wp ), '<' ) ) {
				$warn[] = 'Laut Hersteller nur bis WordPress ' . $u->tested . ' getestet.';
			}
			$updates[] = array( 'file' => $file, 'name' => $installed[ $file ]['Name'], 'von' => $from, 'auf' => $to, 'aktiv' => is_plugin_active( $file ), 'verhindert' => $blocker, 'warnungen' => $warn );
		}

		$together = array();
		foreach ( $installed as $file => $p ) {
			$dir  = dirname( $file );
			$base = preg_replace( '/-pro$/', '', $dir );
			if ( $base !== $dir ) {
				foreach ( $installed as $other => $o ) {
					if ( dirname( $other ) === $base && ( isset( $pending[ $file ] ) || isset( $pending[ $other ] ) ) ) {
						$gap        = (int) $p['Version'] !== (int) $o['Version'] ? ' Die Versionen liegen jetzt schon auseinander.' : '';
						$names   = array();
						$advice  = ' nur gemeinsam aktualisieren.';
						foreach ( array( $other => $o, $file => $p ) as $f => $part ) {
							if ( isset( $pending[ $f ] ) ) {
								$names[] = $part['Name'] . ' (' . $part['Version'] . ' → ' . $after[ $f ] . ')';
							} elseif ( isset( $current[ $f ] ) ) {
								$names[] = $part['Name'] . ' (' . $part['Version'] . ', aktuell)';
								$advice  = ' gehören zusammen. Vor dem Update prüfen, ob die Versionen zueinander passen.';
							} else {
								$names[] = $part['Name'] . ' (' . $part['Version'] . ', kein Update gemeldet)';
								$advice  = ' gehören zusammen. Vorher klären, ob es für ' . $part['Name'] . ' ein Update gibt.';
							}
						}
						$together[] = implode( ' und ', $names ) . $advice . $gap;
					}
				}
			}
			foreach ( self::TESTED_WITH as $host => $header ) {
				if ( $file === $host || ! isset( $pending[ $host ] ) || ! is_plugin_active( $file ) ) {
					continue;
				}
				$tested = get_file_data( WP_PLUGIN_DIR . '/' . $file, array( 'v' => $header ) )['v'];
				if ( $tested && version_compare( self::branch( $tested ), self::branch( $after[ $host ] ), '<' ) ) {
					$together[] = $p['Name'] . ' ist nur bis ' . $installed[ $host ]['Name'] . ' ' . $tested . ' getestet, das Update bringt ' . $after[ $host ] . '.';
				}
			}
		}

		$unknown = array();
		foreach ( $installed as $file => $p ) {
			if ( ! isset( $pending[ $file ] ) && ! isset( $current[ $file ] ) && 0 !== strpos( $file, 'werkbank' ) && is_plugin_active( $file ) ) {
				$unknown[] = $p['Name'] . ' ' . $p['Version'];
			}
		}

		$themes = array();
		$tt     = get_site_transient( 'update_themes' );
		foreach ( array_unique( array( get_stylesheet(), get_template() ) ) as $slug ) {
			$theme    = wp_get_theme( $slug );
			$themes[] = array( 'name' => $theme->get( 'Name' ), 'version' => $theme->get( 'Version' ), 'update_auf' => isset( $tt->response[ $slug ]['new_version'] ) ? $tt->response[ $slug ]['new_version'] : null );
		}

		$core = get_site_transient( 'update_core' );
		$core = isset( $core->updates[0] ) && 'upgrade' === $core->updates[0]->response ? $core->updates[0]->current : null;

		return array(
			'stand'           => ! empty( $t->last_checked ) ? wp_date( 'c', $t->last_checked ) : null,
			'wordpress'       => array( 'version' => $wp, 'update_auf' => $core ),
			'php'             => PHP_VERSION,
			'updates'         => $updates,
			'zusammen'        => array_values( array_unique( $together ) ),
			'ohne_auskunft'   => $unknown,
			'themes'          => $themes,
			'vorgehen'        => 'Vorher Backup und seo_snapshot, zusammengehörige Plugins zusammen, danach seo_compare und die wichtigen Seiten und Formulare ansehen.',
			'grenzen'         => 'Konflikte lassen sich so nicht sicher vorhersagen. „ohne_auskunft“ heißt: WordPress erfährt hier nicht, ob es Neueres gibt (oft mit dem Theme mitgelieferte oder gekaufte Plugins). Die Werkbank führt keine Updates aus.',
		);
	}
}
