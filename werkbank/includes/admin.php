<?php
/** Die Seite unter Werkzeuge → Werkbank: Zugang, Freigaben, Änderungen, neuer Schlüssel. */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Werkbank_Admin {
	public static function init() {
		add_action( 'admin_menu', function () {
			$hook = add_management_page( 'Werkbank', 'Werkbank', 'manage_options', 'werkbank', array( __CLASS__, 'page' ) );
			add_action( 'load-' . $hook, function () {
				add_action( 'admin_enqueue_scripts', function () {
					wp_enqueue_style( 'werkbank', plugins_url( 'assets/admin.css', __DIR__ ), array(), WERKBANK_VERSION );
				} );
			} );
		} );
	}

	/** Führt ein abgeschicktes Formular aus. Liefert neuen Schlüssel und Meldung. */
	private static function handle() {
		$out = array( 'token' => '', 'ok' => '', 'error' => '' );
		if ( ! isset( $_POST['werkbank_action'] ) || ! check_admin_referer( 'werkbank' ) ) {
			return $out;
		}
		$do = sanitize_key( $_POST['werkbank_action'] );
		$id = isset( $_POST['item'] ) ? (int) $_POST['item'] : 0;
		try {
			if ( 'create' === $do ) {
				$out['token'] = Werkbank_Access::create( get_current_user_id(), isset( $_POST['days'] ) ? (int) $_POST['days'] : 3, isset( $_POST['mode'] ) ? sanitize_key( $_POST['mode'] ) : 'direct', ! empty( $_POST['install'] ) );
			} elseif ( 'revoke' === $do ) {
				Werkbank_Access::revoke();
				$out['ok'] = 'Zugang gesperrt.';
			} elseif ( 'approve' === $do && current_user_can( 'publish_pages' ) ) {
				Werkbank_Review::approve( $id, ! empty( $_POST['force'] ) );
				$out['ok'] = 'Freigegeben und live.';
			} elseif ( 'discard' === $do && get_post_meta( $id, '_werkbank_review', true ) ) {
				wp_trash_post( $id );
				$out['ok'] = 'Entwurf verworfen.';
			} elseif ( 'undo' === $do ) {
				require_once ABSPATH . 'wp-admin/includes/plugin.php';
				$out['ok'] = 'Zurückgenommen: ' . Werkbank_Journal::undo( $id );
			}
		} catch ( Exception $e ) {
			$out['error'] = $e->getMessage();
		}
		return $out;
	}

	private static function button( $do, $label, $item = 0, $class = '', $extra = '' ) {
		echo '<form method="post">';
		wp_nonce_field( 'werkbank' );
		echo '<input type="hidden" name="item" value="' . (int) $item . '">' . $extra . '<button class="wbk-knopf ' . esc_attr( $class ) . '" name="werkbank_action" value="' . esc_attr( $do ) . '">' . esc_html( $label ) . '</button></form>'; // phpcs:ignore -- $extra ist fest.
	}

	private static function chips( $name, array $options, $checked ) {
		echo '<div class="wbk-chips">';
		foreach ( $options as $value => $label ) {
			echo '<label><input type="radio" name="' . esc_attr( $name ) . '" value="' . esc_attr( $value ) . '"' . checked( $value, $checked, false ) . '><span>' . esc_html( $label ) . '</span></label>';
		}
		echo '</div>';
	}

	public static function page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$result = self::handle();
		echo '<div class="wrap wbk"><header><div class="wbk-marke"><b>Werkbank</b><a href="https://pxl.systems" target="_blank" rel="noopener">powered by pxl.systems</a></div>';
		echo '<nav><a href="#wbk-zugang">Zugang</a><a href="#wbk-aenderungen">Änderungen</a></nav></header><div class="wbk-spalte">';
		// Meldungen anderer Plugins setzt WordPress hinter diese Marke.
		echo '<hr class="wp-header-end">';
		foreach ( array( 'ok' => 'status', 'error' => 'alert' ) as $key => $role ) {
			if ( $result[ $key ] ) {
				echo '<p class="wbk-meldung wbk-' . esc_attr( $key ) . '" role="' . esc_attr( $role ) . '">' . esc_html( $result[ $key ] ) . '</p>';
			}
		}
		self::status();
		if ( $result['token'] ) {
			self::token( $result['token'] );
		}
		self::waiting();
		self::changes();
		self::form();
		echo '<section>';
		echo '<details><summary>Was der Zugang darf</summary><p>Inhalte, Design, Menüs, Einstellungen und vorhandene Plugins ändern. Er wirkt wie ein Administrator.</p></details>';
		echo '<details><summary>Wofür es kein Werkzeug gibt</summary><p>Bestellungen und Formulareinträge lesen, Benutzer und Passwörter ändern.</p></details>';
		echo '</section></div><footer><span>Nach der Arbeit sperren und das Plugin löschen.</span><span>powered by <a href="https://pxl.systems" target="_blank" rel="noopener">pxl.systems</a></span></footer></div>';
	}

	private static function status() {
		$a = Werkbank_Access::info();
		echo '<section id="wbk-zugang" class="wbk-start">';
		if ( ! $a ) {
			echo '<h1>Geschlossen. <span>Kein Schlüssel ist gültig.</span></h1></section>';
			return;
		}
		$days = (int) ceil( ( $a['expires'] - time() ) / DAY_IN_SECONDS );
		$left = $days > 1 ? 'Offen für ' . $days . ' Tage.' : 'Offen, weniger als 1 Tag.';
		echo '<h1>' . esc_html( $left ) . ' <span>Bis ' . esc_html( wp_date( 'j. F, H:i', $a['expires'] ) ) . ' Uhr.</span></h1>';
		echo '<p class="wbk-intro">' . ( 'review' === Werkbank_Access::mode() ? 'Live geht nur, was du freigibst.' : 'Änderungen gehen direkt live.' ) . ' ';
		echo Werkbank_Access::may_install() ? 'Neue Plugins sind erlaubt.' : 'Neue Plugins sind gesperrt.';
		echo ' ' . esc_html( empty( $a['used'] ) ? 'Noch nicht genutzt.' : 'Zuletzt genutzt vor ' . human_time_diff( $a['used'] ) . '.' ) . '</p>';
		self::button( 'revoke', 'Zugang sperren', 0, 'wbk-gefahr' );
		echo '</section>';
	}

	private static function token( $token ) {
		$url = rest_url( 'werkbank/v1/mcp' );
		echo '<section class="wbk-karte"><h2>Dein Schlüssel.</h2><p>Er wird nur jetzt angezeigt. Erst den Befehl im Terminal starten, dann den Schlüssel einfügen.</p>';
		self::copy( 'werkbank add ' . home_url() );
		self::copy( $token );
		echo '<details><summary>Ohne Zentrale, nur diese Seite</summary>';
		self::copy( 'claude mcp add --transport http werkbank-' . sanitize_title( wp_parse_url( home_url(), PHP_URL_HOST ) ) . ' ' . $url . ' --header "Authorization: Bearer ' . $token . '"' );
		echo '</details></section>';
	}

	private static function copy( $text ) {
		echo '<div class="wbk-kopie"><code>' . esc_html( $text ) . '</code><button type="button" class="wbk-knopf" onclick="var b=this;navigator.clipboard&amp;&amp;navigator.clipboard.writeText(b.previousElementSibling.textContent).then(function(){b.textContent=\'Kopiert\'})">Kopieren</button></div>';
	}

	private static function waiting() {
		foreach ( Werkbank_Review::waiting() as $p ) {
			$review = (array) get_post_meta( $p->ID, '_werkbank_review', true );
			$source = (int) get_post_meta( $p->ID, '_werkbank_source', true );
			echo '<section class="wbk-karte"><h2>Ein Entwurf wartet auf dich.</h2>';
			echo '<p><b>' . esc_html( $source ? get_the_title( $source ) : $p->post_title . ' (neue Seite)' ) . '</b></p>';
			if ( ! empty( $review['note'] ) ) {
				echo '<p>' . nl2br( esc_html( $review['note'] ) ) . '</p>';
			}
			echo '<p><a target="_blank" href="' . esc_url( get_preview_post_link( $p->ID ) ) . '">Entwurf ansehen</a>';
			if ( $source ) {
				echo ' · <a target="_blank" href="' . esc_url( get_permalink( $source ) ) . '">Live-Seite ansehen</a>';
			}
			echo '</p>';
			if ( $source && get_post( $source ) ) {
				$diff = wp_text_diff( Werkbank_Review::text( $source ), Werkbank_Review::text( $p->ID ), array( 'title_left' => 'Live', 'title_right' => 'Entwurf', 'show_split_view' => true ) );
				echo '<details><summary>Textänderungen</summary>' . ( $diff ? $diff : '<p>Keine Textänderung, nur Gestaltung.</p>' ) . '</details>'; // phpcs:ignore -- wp_text_diff liefert fertiges HTML.
			}
			echo '<div class="wbk-reihe">';
			self::button( 'approve', 'Freigeben', $p->ID, 'wbk-haupt', Werkbank_Review::conflict( $p->ID, $source ) ? '<label class="wbk-haken"><input type="checkbox" name="force" value="1" required> Live-Seite wurde inzwischen geändert, trotzdem überschreiben</label>' : '' );
			self::button( 'discard', 'Verwerfen', $p->ID );
			echo '</div></section>';
		}
	}

	private static function changes() {
		$all = array_reverse( Werkbank_Journal::all() );
		echo '<section id="wbk-aenderungen"><h2>' . esc_html( $all ? 'Was geändert wurde.' : 'Noch nichts geändert.' ) . '</h2>';
		if ( $all ) {
			echo '<ul>';
			foreach ( $all as $n => $e ) {
				if ( 10 === $n ) {
					echo '</ul><details><summary>Ältere Änderungen</summary><ul>';
				}
				if ( 50 === $n ) {
					break;
				}
				echo '<li><div>' . esc_html( $e['note'] ) . '<small>' . esc_html( wp_date( 'd.m. H:i', $e['at'] ) ) . '</small></div>';
				if ( $e['undone'] ) {
					echo '<small>zurückgenommen</small>';
				} elseif ( 'external' === $e['type'] ) {
					echo '<small>bleibt so</small>';
				} else {
					self::button( 'undo', 'Zurücknehmen', $e['id'] );
				}
				echo '</li>';
			}
			echo count( $all ) > 10 ? '</ul></details>' : '</ul>';
		}
		echo '</section>';
	}

	private static function form() {
		echo '<section><h2>Neuer Schlüssel.</h2><form method="post" class="wbk-neu">';
		wp_nonce_field( 'werkbank' );
		echo '<fieldset><legend>Gültig für</legend>';
		self::chips( 'days', array( 3 => '3 Tage', 7 => '7 Tage', 14 => '14 Tage' ), 3 );
		echo '</fieldset><fieldset><legend>Änderungen</legend>';
		self::chips( 'mode', array( 'direct' => 'direkt live', 'review' => 'erst nach Freigabe' ), 'direct' );
		echo '</fieldset><label class="wbk-haken"><input type="checkbox" name="install" value="1"> Neue Plugins erlauben</label>';
		echo '<button class="wbk-knopf wbk-haupt" name="werkbank_action" value="create">Schlüssel erzeugen</button>';
		echo '<small>Der bisherige Schlüssel wird damit ungültig.</small></form></section>';
	}
}
