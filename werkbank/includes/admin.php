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
				Werkbank_Connect::answer();
				add_action( 'admin_enqueue_scripts', function () {
					wp_enqueue_style( 'werkbank', plugins_url( 'assets/admin.css', __DIR__ ), array(), WERKBANK_VERSION );
				} );
			} );
		} );
	}

	/** Deutsch für deutsche Benutzer, sonst Englisch. */
	public static function t( $de, $en ) {
		return 0 === strpos( determine_locale(), 'de' ) ? $de : $en;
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
				$out['ok'] = self::t( 'Zugang gesperrt.', 'Access locked.' );
			} elseif ( 'approve' === $do && current_user_can( 'publish_pages' ) ) {
				Werkbank_Review::approve( $id, ! empty( $_POST['force'] ) );
				$out['ok'] = self::t( 'Freigegeben und live.', 'Approved and live.' );
			} elseif ( 'discard' === $do && get_post_meta( $id, '_werkbank_review', true ) ) {
				wp_trash_post( $id );
				$out['ok'] = self::t( 'Entwurf verworfen.', 'Draft discarded.' );
			} elseif ( 'undo' === $do ) {
				require_once ABSPATH . 'wp-admin/includes/plugin.php';
				$out['ok'] = self::t( 'Zurückgenommen: ', 'Undone: ' ) . self::readable( Werkbank_Journal::undo( $id ) );
			}
		} catch ( Exception $e ) {
			$out['error'] = $e->getMessage();
		}
		return $out;
	}

	/** Feld- und Einstellungsnamen im Protokoll für Menschen; wirkt auch auf alte Einträge. */
	public static function readable( $note ) {
		$fields = array(
			'post_title' => self::t( 'Titel', 'title' ), 'post_content' => 'Text', 'post_excerpt' => self::t( 'Kurztext', 'excerpt' ), 'post_status' => 'Status', 'post_name' => self::t( 'Adresse', 'address' ),
			'_wp_page_template' => self::t( 'Seitenvorlage', 'page template' ), '_thumbnail_id' => self::t( 'Beitragsbild', 'featured image' ), '_wp_attachment_image_alt' => self::t( 'Alternativtext', 'alt text' ),
			'_elementor_data' => 'Elementor-Layout', '_bricks_page_content_2' => 'Bricks-Layout',
		);
		$options = array(
			'blogname' => self::t( 'Name der Website', 'site title' ), 'blogdescription' => self::t( 'Untertitel', 'tagline' ), 'posts_per_page' => self::t( 'Beiträge je Seite', 'posts per page' ),
			'date_format' => self::t( 'Datumsformat', 'date format' ), 'time_format' => self::t( 'Zeitformat', 'time format' ), 'timezone_string' => self::t( 'Zeitzone', 'time zone' ), 'permalink_structure' => self::t( 'Adressformat', 'permalinks' ),
		);
		if ( preg_match( '/^(Geändert: .*) \(([^()]*)\)$/s', $note, $m ) ) {
			$names = array();
			foreach ( explode( ', ', $m[2] ) as $key ) {
				$names[] = isset( $fields[ $key ] ) ? $fields[ $key ] : self::t( 'weiteres Feld', 'another field' );
			}
			return self::english( $m[1] ) . ' (' . implode( ', ', array_unique( $names ) ) . ')';
		}
		if ( preg_match( '/^Einstellung (\S+)$/', $note, $m ) && isset( $options[ $m[1] ] ) ) {
			return self::t( 'Einstellung: ', 'Setting: ' ) . $options[ $m[1] ];
		}
		return self::english( strtr( $note, array( 'Begriff in category' => self::t( 'Kategorie', 'Category' ), 'Begriff in post_tag' => self::t( 'Schlagwort', 'Tag' ), ' (ohne undo)' => self::t( ' (nicht rücknehmbar)', ' (cannot be undone)' ) ) ) );
	}

	/** Protokolltexte sind deutsch gespeichert; für andere Sprachen den Anfang übersetzen. */
	private static function english( $note ) {
		if ( '' === self::t( 'de', '' ) ) {
			$note = strtr( $note, array(
				'Geändert: ' => 'Changed: ', 'Entwurf angelegt: ' => 'Draft created: ', 'Freigegeben: ' => 'Approved: ', 'Aktiviert: ' => 'Activated: ', 'Deaktiviert: ' => 'Deactivated: ',
				'Zusätzliches CSS' => 'Additional CSS', 'Ability ausgeführt: ' => 'Ability run: ', 'Bild hochgeladen' => 'Image uploaded', 'Bild importiert' => 'Image imported', 'Globale Stile' => 'Global styles',
				'Theme-Einstellung ' => 'Theme setting ', 'Einstellung ' => 'Setting ', 'Alternativtext für Bild ' => 'Alt text for image ', 'Menüeintrag ' => 'Menu item ', 'Startseite: ' => 'Front page: ', 'Weiterleitung entfernt: ' => 'Redirect removed: ', 'Weiterleitung: ' => 'Redirect: ', 'Vorlage ' => 'Template ', 'Begriffe: ' => 'Terms: ',
			) );
		}
		return $note;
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
		$connect = Werkbank_Connect::request();
		$result  = self::handle();
		echo '<div class="wrap wbk"><header><div class="wbk-marke"><b>Werkbank</b><a href="https://pxl.systems" target="_blank" rel="noopener">powered by pxl.systems</a></div>';
		echo '<nav><a href="#wbk-zugang">' . esc_html( self::t( 'Zugang', 'Access' ) ) . '</a><a href="#wbk-aenderungen">' . esc_html( self::t( 'Änderungen', 'Changes' ) ) . '</a></nav></header><div class="wbk-spalte">';
		// Meldungen anderer Plugins setzt WordPress hinter diese Marke.
		echo '<hr class="wp-header-end">';
		foreach ( array( 'ok' => 'status', 'error' => 'alert' ) as $key => $role ) {
			if ( $result[ $key ] ) {
				echo '<p class="wbk-meldung wbk-' . esc_attr( $key ) . '" role="' . esc_attr( $role ) . '">' . esc_html( $result[ $key ] ) . '</p>';
			}
		}
		if ( $connect ) {
			self::connect( $connect );
			echo '</div></div>';
			return;
		}
		self::status();
		if ( $result['token'] ) {
			self::token( $result['token'] );
		}
		self::waiting();
		self::changes();
		self::form();
		echo '<section>';
		echo '<details><summary>' . esc_html( self::t( 'Was der Zugang darf', 'What the access can do' ) ) . '</summary><p>' . esc_html( self::t( 'Inhalte, Design, Menüs, Einstellungen und vorhandene Plugins ändern. Er wirkt wie ein Administrator.', 'Change content, design, menus, settings and installed plugins. It works like an administrator.' ) ) . '</p></details>';
		echo '<details><summary>' . esc_html( self::t( 'Wofür es kein Werkzeug gibt', 'What there is no tool for' ) ) . '</summary><p>' . esc_html( self::t( 'Bestellungen und Formulareinträge lesen, Benutzer und Passwörter ändern.', 'Reading orders and form entries, changing users and passwords.' ) ) . '</p></details>';
		echo '</section></div><footer><span>' . esc_html( self::t( 'Nach der Arbeit sperren und das Plugin löschen.', 'Lock and delete the plugin when done.' ) ) . '</span><span>powered by <a href="https://pxl.systems" target="_blank" rel="noopener">pxl.systems</a></span></footer></div>';
	}

	private static function connect( array $request ) {
		echo '<section class="wbk-start"><h1>' . esc_html( self::t( 'Claude verbinden?', 'Connect Claude?' ) ) . ' <span>' . esc_html( wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ) ) . '</span></h1>';
		echo '<p class="wbk-intro">' . esc_html( self::t( 'Die Werkbank auf deinem Computer möchte diese Website bearbeiten. Sie darf dann Inhalte, Design, Menüs, Einstellungen und Plugins ändern, wie ein Administrator. Erlaube das nur, wenn du das Verbinden gerade selbst gestartet hast.', 'Werkbank on your computer wants to edit this website. It can then change content, design, menus, settings and plugins, like an administrator. Allow this only if you started the connection yourself just now.' ) ) . '</p>';
		echo '<form method="post" class="wbk-neu">';
		wp_nonce_field( 'werkbank_connect' );
		foreach ( $request as $key => $value ) {
			echo '<input type="hidden" name="' . esc_attr( $key ) . '" value="' . esc_attr( $value ) . '">';
		}
		self::choices();
		echo '<div class="wbk-reihe"><button class="wbk-knopf wbk-haupt" name="werkbank_connect" value="allow">' . esc_html( self::t( 'Erlauben', 'Allow' ) ) . '</button>';
		echo '<button class="wbk-knopf" name="werkbank_connect" value="deny">' . esc_html( self::t( 'Abbrechen', 'Cancel' ) ) . '</button></div>';
		if ( Werkbank_Access::info() ) {
			echo '<small>' . esc_html( self::t( 'Der bisherige Schlüssel wird damit ungültig.', 'This invalidates the previous key.' ) ) . '</small>';
		}
		echo '</form></section>';
	}

	private static function status() {
		$a = Werkbank_Access::info();
		echo '<section id="wbk-zugang" class="wbk-start">';
		if ( ! $a ) {
			echo '<h1>' . esc_html( self::t( 'Geschlossen.', 'Closed.' ) ) . ' <span>' . esc_html( self::t( 'Kein Schlüssel ist gültig.', 'No key is valid.' ) ) . '</span></h1>';
			echo '<p class="wbk-intro">' . esc_html( self::t( 'Zum Verbinden in Claude schreiben:', 'To connect, tell Claude:' ) ) . '</p>';
			self::copy( sprintf( self::t( 'Verbinde %s mit der Werkbank', 'Connect %s to Werkbank' ), home_url() ) );
			echo '</section>';
			return;
		}
		$days = (int) ceil( ( $a['expires'] - time() ) / DAY_IN_SECONDS );
		$left = $days > 1 ? sprintf( self::t( 'Offen für %d Tage.', 'Open for %d days.' ), $days ) : self::t( 'Offen, weniger als 1 Tag.', 'Open, less than a day.' );
		echo '<h1>' . esc_html( $left ) . ' <span>' . esc_html( sprintf( self::t( 'Bis %s Uhr.', 'Until %s.' ), wp_date( self::t( 'j. F, H:i', 'F j, H:i' ), $a['expires'] ) ) ) . '</span></h1>';
		echo '<p class="wbk-intro">' . esc_html( 'review' === Werkbank_Access::mode() ? self::t( 'Live geht nur, was du freigibst.', 'Only what you approve goes live.' ) : self::t( 'Änderungen gehen direkt live.', 'Changes go live directly.' ) ) . ' ';
		echo esc_html( Werkbank_Access::may_install() ? self::t( 'Neue Plugins sind erlaubt.', 'New plugins are allowed.' ) : self::t( 'Neue Plugins sind gesperrt.', 'New plugins are blocked.' ) );
		echo ' ' . esc_html( empty( $a['used'] ) ? self::t( 'Noch nicht genutzt.', 'Not used yet.' ) : sprintf( self::t( 'Zuletzt genutzt vor %s.', 'Last used %s ago.' ), human_time_diff( $a['used'] ) ) ) . '</p>';
		self::button( 'revoke', self::t( 'Zugang sperren', 'Lock access' ), 0, 'wbk-gefahr' );
		echo '</section>';
	}

	private static function token( $token ) {
		$url = rest_url( 'werkbank/v1/mcp' );
		echo '<section class="wbk-karte"><h2>' . esc_html( self::t( 'Dein Schlüssel.', 'Your key.' ) ) . '</h2><p>' . esc_html( self::t( 'Er wird nur jetzt angezeigt. Erst den Befehl im Terminal starten, dann den Schlüssel einfügen.', 'It is shown only now. Run the command in your terminal first, then paste the key.' ) ) . '</p>';
		self::copy( 'werkbank add ' . home_url() );
		self::copy( $token );
		echo '<details><summary>' . esc_html( self::t( 'Ohne Zentrale, nur diese Seite', 'Without the hub, this site only' ) ) . '</summary>';
		self::copy( 'claude mcp add --transport http werkbank-' . sanitize_title( wp_parse_url( home_url(), PHP_URL_HOST ) ) . ' ' . $url . ' --header "Authorization: Bearer ' . $token . '"' );
		echo '</details></section>';
	}

	private static function copy( $text ) {
		echo '<div class="wbk-kopie"><code>' . esc_html( $text ) . '</code><button type="button" class="wbk-knopf" onclick="var b=this;navigator.clipboard&amp;&amp;navigator.clipboard.writeText(b.previousElementSibling.textContent).then(function(){b.textContent=\'' . esc_js( self::t( 'Kopiert', 'Copied' ) ) . '\'})">' . esc_html( self::t( 'Kopieren', 'Copy' ) ) . '</button></div>';
	}

	private static function waiting() {
		foreach ( Werkbank_Review::waiting() as $p ) {
			$review = (array) get_post_meta( $p->ID, '_werkbank_review', true );
			$source = (int) get_post_meta( $p->ID, '_werkbank_source', true );
			echo '<section class="wbk-karte"><h2>' . esc_html( self::t( 'Ein Entwurf wartet auf dich.', 'A draft is waiting for you.' ) ) . '</h2>';
			echo '<p><b>' . esc_html( $source ? get_the_title( $source ) : $p->post_title . self::t( ' (neue Seite)', ' (new page)' ) ) . '</b></p>';
			if ( ! empty( $review['note'] ) ) {
				echo '<p>' . nl2br( esc_html( $review['note'] ) ) . '</p>';
			}
			echo '<p><a target="_blank" href="' . esc_url( get_preview_post_link( $p->ID ) ) . '">' . esc_html( self::t( 'Entwurf ansehen', 'View draft' ) ) . '</a>';
			if ( $source ) {
				echo ' · <a target="_blank" href="' . esc_url( get_permalink( $source ) ) . '">' . esc_html( self::t( 'Live-Seite ansehen', 'View live page' ) ) . '</a>';
			}
			echo '</p>';
			if ( $source && get_post( $source ) ) {
				$diff = wp_text_diff( Werkbank_Review::text( $source ), Werkbank_Review::text( $p->ID ), array( 'title_left' => 'Live', 'title_right' => self::t( 'Entwurf', 'Draft' ), 'show_split_view' => true ) );
				echo '<details><summary>' . esc_html( self::t( 'Textänderungen', 'Text changes' ) ) . '</summary>' . ( $diff ? $diff : '<p>' . esc_html( self::t( 'Keine Textänderung, nur Gestaltung.', 'No text changes, design only.' ) ) . '</p>' ) . '</details>'; // phpcs:ignore -- wp_text_diff liefert fertiges HTML.
			}
			echo '<div class="wbk-reihe">';
			self::button( 'approve', self::t( 'Freigeben', 'Approve' ), $p->ID, 'wbk-haupt', Werkbank_Review::conflict( $p->ID, $source ) ? '<label class="wbk-haken"><input type="checkbox" name="force" value="1" required> ' . esc_html( self::t( 'Live-Seite wurde inzwischen geändert, trotzdem überschreiben', 'The live page has changed since, overwrite anyway' ) ) . '</label>' : '' );
			self::button( 'discard', self::t( 'Verwerfen', 'Discard' ), $p->ID );
			echo '</div></section>';
		}
	}

	private static function changes() {
		$all = array_reverse( Werkbank_Journal::all() );
		echo '<section id="wbk-aenderungen"><h2>' . esc_html( $all ? self::t( 'Was geändert wurde.', 'What has changed.' ) : self::t( 'Noch nichts geändert.', 'Nothing changed yet.' ) ) . '</h2>';
		if ( $all ) {
			echo '<ul>';
			foreach ( $all as $n => $e ) {
				if ( 10 === $n ) {
					echo '</ul><details><summary>' . esc_html( self::t( 'Ältere Änderungen', 'Older changes' ) ) . '</summary><ul>';
				}
				if ( 50 === $n ) {
					break;
				}
				echo '<li><div>' . esc_html( self::readable( $e['note'] ) ) . '<small>' . esc_html( wp_date( self::t( 'd.m. H:i', 'M j, H:i' ), $e['at'] ) ) . '</small></div>';
				if ( $e['undone'] ) {
					echo '<small>' . esc_html( self::t( 'zurückgenommen', 'undone' ) ) . '</small>';
				} elseif ( 'external' === $e['type'] ) {
					echo '<small>' . esc_html( self::t( 'bleibt so', 'permanent' ) ) . '</small>';
				} else {
					self::button( 'undo', self::t( 'Zurücknehmen', 'Undo' ), $e['id'] );
				}
				echo '</li>';
			}
			echo count( $all ) > 10 ? '</ul></details>' : '</ul>';
			echo '<div class="wbk-reihe"><a class="wbk-knopf" target="_blank" href="' . esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=werkbank_report' ), 'werkbank_report' ) ) . '">' . esc_html( self::t( 'Übergabebericht öffnen', 'Open handover report' ) ) . '</a></div>';
		}
		echo '</section>';
	}

	private static function choices() {
		echo '<fieldset><legend>' . esc_html( self::t( 'Gültig für', 'Valid for' ) ) . '</legend>';
		self::chips( 'days', array( 3 => self::t( '3 Tage', '3 days' ), 7 => self::t( '7 Tage', '7 days' ), 14 => self::t( '14 Tage', '14 days' ) ), 3 );
		echo '</fieldset><fieldset><legend>' . esc_html( self::t( 'Änderungen', 'Changes' ) ) . '</legend>';
		self::chips( 'mode', array( 'direct' => self::t( 'direkt live', 'live directly' ), 'review' => self::t( 'erst nach Freigabe', 'after approval' ) ), 'direct' );
		echo '</fieldset><label class="wbk-haken"><input type="checkbox" name="install" value="1"> ' . esc_html( self::t( 'Neue Plugins erlauben', 'Allow new plugins' ) ) . '</label>';
	}

	private static function form() {
		echo '<section><h2>' . esc_html( self::t( 'Neuer Schlüssel.', 'New key.' ) ) . '</h2><form method="post" class="wbk-neu">';
		wp_nonce_field( 'werkbank' );
		self::choices();
		echo '<button class="wbk-knopf wbk-haupt" name="werkbank_action" value="create">' . esc_html( self::t( 'Schlüssel erzeugen', 'Create key' ) ) . '</button>';
		echo '<small>' . esc_html( self::t( 'Der bisherige Schlüssel wird damit ungültig.', 'This invalidates the previous key.' ) ) . '</small></form></section>';
	}
}
