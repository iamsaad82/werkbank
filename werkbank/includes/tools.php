<?php
/**
 * Die Werkzeuge. Bewusst ohne beliebigen PHP-Code und ohne Dateischreiben:
 * beides wäre bei einem gestohlenen Schlüssel eine Hintertür.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Werkbank_Tools {

	/** Einstellungen, die niemand über den Schlüssel ändern darf. */
	const LOCKED = '/^(siteurl|home|admin_email|new_admin_email|default_role|users_can_register|active_plugins|template|stylesheet|cron|rewrite_rules|upload_path|upload_url_path|werkbank_.*|wbt_.*|.*user_roles|.*(_key|_salt|_secret|_token|_pass|_pwd|password|passwd|apikey|api_?auth|licen[cs]e|secret|token).*|_(site_)?transient_.*)$/i';

	/** Nicht öffentliche Inhaltstypen, die zum Gestalten gebraucht werden. */
	const DESIGN_TYPES = array( 'attachment', 'nav_menu_item', 'wp_block', 'wp_navigation', 'wp_template', 'wp_template_part', 'elementor_library', 'bricks_template', 'et_pb_layout', 'et_template', 'et_header_layout', 'et_body_layout', 'et_footer_layout', 'fl-builder-template' );

	/** Legen nur Neues an und ändern nichts Vorhandenes. */
	const HARMLESS = array( 'create_draft_copy', 'create_content', 'import_media', 'upload_ticket', 'request_approval' );

	/**
	 * Nur öffentliche, Gestaltungs- und eigene Typen. Bestellungen, Formulareinträge
	 * und Code-Schnipsel anderer Plugins sind nicht öffentlich und bleiben zu.
	 */
	private static function type_allowed( $type ) {
		$own = \get_option( 'wbt_types' );
		return in_array( $type, self::DESIGN_TYPES, true ) || isset( $own['post_types'][ $type ] ) || ( post_type_exists( $type ) && is_post_type_viewable( $type ) );
	}

	private static function require_type( $type ) {
		if ( ! self::type_allowed( $type ) ) {
			throw new Exception( 'Dieser Inhaltstyp ist über die Werkbank gesperrt (nicht öffentlich).' );
		}
	}

	public static function definitions() {
		$s = array( 'type' => 'string' );
		$i = array( 'type' => 'integer' );
		$o = array( 'type' => 'object' );
		$t = function ( $name, $desc, $props = array(), $required = array(), $read = false ) {
			$schema = array( 'type' => 'object', 'properties' => $props ? $props : new stdClass() );
			if ( $required ) {
				$schema['required'] = $required;
			}
			$hints = array( 'readOnlyHint' => $read );
			if ( ! $read ) {
				// Ohne Angabe gilt nach MCP jedes schreibende Werkzeug als zerstörend.
				$hints['destructiveHint'] = ! in_array( $name, self::HARMLESS, true );
			}
			return array( 'name' => $name, 'description' => $desc, 'inputSchema' => $schema, 'annotations' => $hints );
		};
		return array(
			$t( 'site_info', 'WordPress, PHP, Theme, Plugins, Startseite, Menüorte.', array(), array(), true ),
			$t( 'update_check', 'Vor Updates: was dagegen spricht (Voraussetzungen, fehlende Lizenz, Versionssprünge, zusammengehörige Plugins, Plugins ohne Auskunft). Führt nichts aus.', array(), array(), true ),
			$t( 'list_content', 'Seiten, Beiträge oder anderer Inhaltstyp.', array( 'type' => $s, 'search' => $s, 'page' => $i ), array(), true ),
			$t( 'find_text', 'Wo steht ein Text? Durchsucht Seiten, Beiträge, Baukasten-Layouts, Vorlagen, Menüs, Widgets, Theme-Einstellungen und CSS, mit Fundstelle. Bei Bitten wie „ändere die Öffnungszeiten“ zuerst aufrufen.', array( 'text' => $s ), array( 'text' ), true ),
			$t( 'get_content', 'Ein Inhalt mit Rohtext (samt Baukasten-Layout) und Metadaten.', array( 'id' => $i ), array( 'id' ), true ),
			$t( 'create_draft_copy', 'Kopie als Entwurf mit Layout und Metadaten, der Weg zum Ändern von Live-Seiten. Liefert Vorschau-Link.', array( 'id' => $i, 'title' => $s ), array( 'id' ) ),
			$t( 'create_content', 'Neuen Entwurf anlegen.', array( 'type' => $s, 'title' => $s, 'content' => $s ), array( 'title' ) ),
			$t( 'update_content', 'Titel, Inhalt, Auszug, Status, Slug oder Metadaten ändern. replace ersetzt eine genau einmal vorkommende Stelle im Inhalt.', array( 'id' => $i, 'title' => $s, 'content' => $s, 'excerpt' => $s, 'status' => $s, 'slug' => $s, 'meta' => $o, 'replace' => array( 'type' => 'object', 'properties' => array( 'old' => $s, 'new' => $s ) ) ), array( 'id' ) ),
			$t( 'set_front_page', 'Startseite festlegen.', array( 'id' => $i ), array( 'id' ) ),
			$t( 'list_options', 'Namen der Einstellungen, die zu search passen.', array( 'search' => $s ), array( 'search' ), true ),
			$t( 'get_option', 'Eine Einstellung lesen.', array( 'name' => $s ), array( 'name' ), true ),
			$t( 'set_option', 'Eine Einstellung setzen. value darf beliebiges JSON sein.', array( 'name' => $s, 'value' => new stdClass() ), array( 'name', 'value' ) ),
			$t( 'get_theme_mods', 'Theme-Einstellungen (bei YOOtheme: config).', array(), array(), true ),
			$t( 'set_theme_mod', 'Eine Theme-Einstellung setzen.', array( 'name' => $s, 'value' => new stdClass() ), array( 'name', 'value' ) ),
			$t( 'get_css', 'Zusätzliches CSS lesen.', array(), array(), true ),
			$t( 'set_css', 'Zusätzliches CSS vollständig ersetzen.', array( 'css' => $s ), array( 'css' ) ),
			$t( 'list_menus', 'Menüs mit Einträgen.', array(), array(), true ),
			$t( 'update_menu_item', 'Titel, Adresse oder Reihenfolge eines Menüeintrags ändern.', array( 'id' => $i, 'title' => $s, 'url' => $s, 'order' => $i ), array( 'id' ) ),
			$t( 'list_media', 'Medien suchen.', array( 'search' => $s, 'page' => $i ), array(), true ),
			$t( 'import_media', 'Bild von einer Adresse in die Mediathek holen.', array( 'url' => $s, 'alt' => $s ), array( 'url' ) ),
			$t( 'set_alt_text', 'Alternativtext eines Bildes setzen.', array( 'id' => $i, 'alt' => $s ), array( 'id', 'alt' ) ),
			$t( 'plugin_action', 'Plugin installieren (slug von wordpress.org), aktivieren, deaktivieren oder aktualisieren (Datei wie in site_info).', array( 'action' => array( 'type' => 'string', 'enum' => array( 'install', 'activate', 'deactivate', 'update' ) ), 'plugin' => $s ), array( 'action', 'plugin' ) ),
			$t( 'preview_link', 'Adresse, unter der eine Seite oder ein Entwurf 1 Stunde lang ohne Anmeldung zu sehen ist. Im Browser öffnen und Screenshots in Desktop- und Handybreite machen.', array( 'id' => $i ), array( 'id' ), true ),
			$t( 'get_design', 'Farben, Schriften, Abstände, Inhaltsbreite, Stile, Block-Vorlagen und Seitenvorlagen des Themes.', array(), array(), true ),
			$t( 'get_pattern', 'Inhalt einer Block-Vorlage.', array( 'name' => $s ), array( 'name' ), true ),
			$t( 'list_templates', 'Vorlagen (kind: template) oder Kopf- und Fußteile (kind: part) eines Block-Themes. Seitenvorlage wählen: update_content mit meta _wp_page_template.', array( 'kind' => $s ), array(), true ),
			$t( 'get_template', 'Inhalt einer Vorlage.', array( 'id' => $s, 'kind' => $s ), array( 'id' ), true ),
			$t( 'set_template', 'Vorlage ersetzen. Wirkt sofort auf der ganzen Website, nur mit Zustimmung.', array( 'id' => $s, 'kind' => $s, 'content' => $s ), array( 'id', 'content' ) ),
			$t( 'set_global_styles', 'Globale Stile eines Block-Themes ergänzen (wie theme.json: styles, settings). Wirkt sofort auf der ganzen Website, nur mit Zustimmung.', array( 'styles' => $o, 'settings' => $o ) ),
			$t( 'set_page_css', 'CSS, das nur auf dieser Seite gilt (ersetzt das bisherige Seiten-CSS). Bei Baukasten-Seiten ohne Wirkung.', array( 'id' => $i, 'css' => $s ), array( 'id', 'css' ) ),
			$t( 'upload_ticket', 'Einmal-Adresse, um eine Bilddatei vom eigenen Rechner mit curl hochzuladen.' ),
			$t( 'create_menu', 'Menü anlegen (items: title und url oder page_id). Block-Themes nutzen stattdessen create_content mit type wp_navigation.', array( 'name' => $s, 'items' => array( 'type' => 'array', 'items' => $o ), 'location' => $s ), array( 'name', 'items' ) ),
			$t( 'page_outline', 'Erkennt den Baukasten (Elementor, Divi 4 und 5, WPBakery, Bricks, Blöcke) und listet die Elemente mit Kennung und Einstellungen.', array( 'id' => $i ), array( 'id' ), true ),
			$t( 'element_change', 'Ein Element ändern (settings zusammenführen, html ersetzt den Inhalt), kopieren oder entfernen. Danach page_outline neu lesen, Kennungen können sich verschieben.', array( 'id' => $i, 'action' => array( 'type' => 'string', 'enum' => array( 'update', 'copy', 'remove' ) ), 'element' => $s, 'settings' => $o, 'html' => $s ), array( 'id', 'action', 'element' ) ),
			$t( 'list_abilities', 'Werkzeuge, die WordPress und Plugins selbst anbieten (Abilities).', array( 'search' => $s ), array(), true ),
			$t( 'run_ability', 'Eine Ability ausführen. Kein undo; bei Schreibendem vorher an einem Entwurf arbeiten.', array( 'name' => $s, 'input' => new stdClass() ), array( 'name' ) ),
			$t( 'rest_get', 'REST-Route lesend aufrufen, auch die von Plugins. Ohne route: Namensräume.', array( 'route' => $s, 'params' => $o ), array(), true ),
			$t( 'request_approval', 'Entwurf zur Freigabe vorlegen. note: was sich ändert, in Sätzen für den Kunden.', array( 'id' => $i, 'note' => $s ), array( 'id', 'note' ) ),
			$t( 'go_live', 'Entwurf oder Kopie live stellen (nur bei direktem Zugang). Eine Kopie ersetzt die ursprüngliche Seite, mit undo.', array( 'id' => $i, 'force' => array( 'type' => 'boolean' ) ), array( 'id' ) ),
			$t( 'list_types', 'Alle Inhaltstypen (auch eigene CPTs) mit Anzahl, Feldern und Taxonomien. Inhalte: list_content, create_content mit type.', array(), array(), true ),
			$t( 'save_post_type', 'Eigenen Inhaltstyp anlegen oder ändern (fields: key, label, type). Bleibt auch ohne Werkbank bestehen.', array( 'slug' => $s, 'singular' => $s, 'plural' => $s, 'public' => array( 'type' => 'boolean' ), 'has_archive' => array( 'type' => 'boolean' ), 'hierarchical' => array( 'type' => 'boolean' ), 'supports' => array( 'type' => 'array', 'items' => $s ), 'icon' => $s, 'url' => $s, 'fields' => array( 'type' => 'array', 'items' => $o ) ), array( 'slug' ) ),
			$t( 'save_taxonomy', 'Taxonomie anlegen oder ändern.', array( 'slug' => $s, 'singular' => $s, 'plural' => $s, 'post_types' => array( 'type' => 'array', 'items' => $s ), 'hierarchical' => array( 'type' => 'boolean' ), 'url' => $s ), array( 'slug' ) ),
			$t( 'remove_type', 'Selbst angelegten Inhaltstyp (kind: post_type) oder Taxonomie (kind: taxonomy) abmelden. Inhalte bleiben gespeichert.', array( 'kind' => $s, 'slug' => $s ), array( 'kind', 'slug' ) ),
			$t( 'list_terms', 'Begriffe einer Taxonomie.', array( 'taxonomy' => $s ), array( 'taxonomy' ), true ),
			$t( 'save_term', 'Begriff anlegen, mit id ändern.', array( 'taxonomy' => $s, 'id' => $i, 'name' => $s, 'slug' => $s, 'parent' => $i, 'description' => $s ), array( 'taxonomy' ) ),
			$t( 'set_terms', 'Begriffe eines Inhalts ersetzen (Namen oder Kennungen; neue Namen werden angelegt).', array( 'id' => $i, 'taxonomy' => $s, 'terms' => array( 'type' => 'array', 'items' => new stdClass() ) ), array( 'id', 'taxonomy', 'terms' ) ),
			$t( 'seo_snapshot', 'Vor einem Umbau festhalten, was Suchmaschinen sehen (Adressen, Titel, Beschreibung, H1, noindex). In Paketen: mit next_offset weiter, bis es null ist.', array( 'offset' => $i, 'replace' => array( 'type' => 'boolean' ) ) ),
			$t( 'seo_compare', 'Nach dem Umbau mit dem Stand vergleichen: verschwundene Adressen, geänderte Titel und Überschriften, neues noindex, neue Adressen. In Paketen über next_offset.', array( 'offset' => $i ), array(), true ),
			$t( 'redirects', 'Dauerhafte Weiterleitungen für verschwundene Adressen auflisten, anlegen (from: /alter-pfad, to: /neuer-pfad) oder entfernen. Wirkt sofort, nur mit Zustimmung.', array( 'action' => array( 'type' => 'string', 'enum' => array( 'list', 'add', 'remove' ) ), 'from' => $s, 'to' => $s ), array( 'action' ) ),
			$t( 'report_summary', 'Zum Abschluss: in einfachen Sätzen für die Kundschaft festhalten, was gemacht wurde (ohne Fachbegriffe, nur Tatsachen). Erscheint im Übergabebericht. Vorher seo_compare laufen lassen.', array( 'text' => $s ), array( 'text' ) ),
			$t( 'list_changes', 'Protokoll der Änderungen.', array(), array(), true ),
			$t( 'undo', 'Eine Änderung aus dem Protokoll zurücknehmen.', array( 'change' => $i ), array( 'change' ) ),
		);
	}

	public static function call( $name, $a ) {
		$known = wp_list_pluck( self::definitions(), 'name' );
		if ( ! in_array( $name, $known, true ) ) {
			throw new Exception( 'Unbekanntes Werkzeug.' );
		}
		require_once ABSPATH . 'wp-admin/includes/plugin.php';
		foreach ( self::definitions() as $def ) {
			foreach ( $def['name'] === $name && isset( $def['inputSchema']['required'] ) ? $def['inputSchema']['required'] : array() as $key ) {
				if ( ! isset( $a[ $key ] ) ) {
					throw new Exception( 'Angabe fehlt: ' . $key );
				}
			}
		}
		return Werkbank_Review::guarded( function () use ( $name, $a ) {
			return self::$name( $a );
		} );
	}

	private static function post( $id ) {
		$p = get_post( (int) $id );
		if ( ! $p || ! current_user_can( 'edit_post', $p->ID ) ) {
			throw new Exception( 'Inhalt nicht gefunden.' );
		}
		self::require_type( $p->post_type );
		return $p;
	}

	private static function ok( $p ) {
		if ( is_wp_error( $p ) ) {
			throw new Exception( $p->get_error_message() );
		}
		return $p;
	}

	private static function meta_of( $id ) {
		$out = array();
		foreach ( get_post_meta( $id ) as $k => $v ) {
			if ( ! in_array( $k, array( '_edit_lock', '_edit_last' ), true ) ) {
				$out[ $k ] = maybe_unserialize( $v[0] );
			}
		}
		return $out;
	}

	private static function update_check() {
		return Werkbank_Updates::check();
	}

	private static function site_info() {
		$theme   = wp_get_theme();
		$plugins = array();
		$updates = get_site_transient( 'update_plugins' );
		foreach ( get_plugins() as $file => $p ) {
			$plugins[] = array( 'file' => $file, 'name' => $p['Name'], 'version' => $p['Version'], 'active' => is_plugin_active( $file ), 'update' => isset( $updates->response[ $file ] ) );
		}
		return array(
			'url'            => home_url(),
			'mode'           => Werkbank_Access::mode(),
			'access_expires' => ( $a = Werkbank_Access::info() ) ? wp_date( 'c', $a['expires'] ) : null,
			'wordpress'      => get_bloginfo( 'version' ),
			'php'            => PHP_VERSION,
			'theme'          => $theme->get( 'Name' ) . ' ' . $theme->get( 'Version' ),
			'parent_theme'   => $theme->parent() ? $theme->parent()->get( 'Name' ) : null,
			'front_page'     => (int) get_option( 'page_on_front' ),
			'menu_locations' => get_nav_menu_locations(),
			'plugins'        => $plugins,
		);
	}

	private static function list_content( $a ) {
		$type = isset( $a['type'] ) ? sanitize_key( $a['type'] ) : 'page';
		self::require_type( $type );
		$q = new WP_Query( array( 'post_type' => $type, 'post_status' => array( 'publish', 'draft', 'private', 'pending', 'future' ), 's' => isset( $a['search'] ) ? $a['search'] : '', 'posts_per_page' => 50, 'paged' => isset( $a['page'] ) ? (int) $a['page'] : 1, 'orderby' => 'menu_order title', 'order' => 'ASC' ) );
		return array( 'total' => (int) $q->found_posts, 'items' => array_map( function ( $p ) {
			return array( 'id' => $p->ID, 'title' => $p->post_title, 'status' => $p->post_status, 'url' => get_permalink( $p ) );
		}, $q->posts ) );
	}

	private static function get_content( $a ) {
		$p = self::post( $a['id'] );
		return array( 'id' => $p->ID, 'type' => $p->post_type, 'status' => $p->post_status, 'title' => $p->post_title, 'slug' => $p->post_name, 'url' => get_permalink( $p ), 'content' => $p->post_content, 'excerpt' => $p->post_excerpt, 'meta' => self::mask( array_filter( self::meta_of( $p->ID ), function ( $k ) {
			// Zwischenspeicher des Baukastens: groß und ohne Nutzen.
			return ! preg_match( '/^_elementor_(css|element_cache|page_assets|controls_usage)/', $k );
		}, ARRAY_FILTER_USE_KEY ) ) );
	}

	/** Sucht den Text in Zeichenketten, Feldern und JSON; liefert den Ausschnitt um die erste Fundstelle. */
	private static function hit( $value, $text ) {
		if ( is_string( $value ) && '' !== $value && ( '[' === $value[0] || '{' === $value[0] ) ) {
			$json = json_decode( $value, true );
			$value = is_array( $json ) ? $json : $value;
		}
		if ( is_array( $value ) || is_object( $value ) ) {
			foreach ( (array) $value as $v ) {
				$found = self::hit( $v, $text );
				if ( null !== $found ) {
					return $found;
				}
			}
			return null;
		}
		$value = (string) $value;
		$pos   = mb_stripos( $value, $text );
		if ( false === $pos ) {
			return null;
		}
		return trim( preg_replace( '/\s+/u', ' ', mb_substr( $value, max( 0, $pos - 60 ), mb_strlen( $text ) + 120 ) ) );
	}

	private static function find_text( $a ) {
		global $wpdb;
		$text = trim( (string) $a['text'] );
		if ( mb_strlen( $text ) < 3 ) {
			throw new Exception( 'Mindestens 3 Zeichen.' );
		}
		$out   = array();
		$types = array_values( array_filter( array_unique( array_merge( get_post_types(), self::DESIGN_TYPES ) ), array( __CLASS__, 'type_allowed_public' ) ) );
		$like  = '%' . $wpdb->esc_like( $text ) . '%';
		// Elementor speichert JSON: Umlaute stehen dort als \u00f6, Schrägstriche als \/.
		$json  = '%' . $wpdb->esc_like( substr( wp_json_encode( $text ), 1, -1 ) ) . '%';
		$in    = implode( ',', array_fill( 0, count( $types ), '%s' ) );
		$ids   = $wpdb->get_col( $wpdb->prepare( // phpcs:ignore -- $in enthält nur Platzhalter.
			"SELECT ID FROM {$wpdb->posts} p WHERE post_type IN ($in) AND post_status IN ('publish','draft','private','pending','future','inherit')
			AND ( post_title LIKE %s OR post_content LIKE %s OR post_excerpt LIKE %s OR EXISTS ( SELECT 1 FROM {$wpdb->postmeta} m WHERE m.post_id = p.ID
			AND m.meta_key IN ('_elementor_data','_bricks_page_content_2','_menu_item_url') AND ( m.meta_value LIKE %s OR m.meta_value LIKE %s ) ) )
			ORDER BY post_status = 'publish' DESC, post_modified DESC LIMIT 50",
			array_merge( $types, array( $like, $like, $like, $like, $json ) )
		) );
		foreach ( $ids as $id ) {
			$p      = get_post( $id );
			$fields = array( 'title' => $p->post_title, 'content' => $p->post_content, 'excerpt' => $p->post_excerpt );
			foreach ( array( '_elementor_data', '_bricks_page_content_2', '_menu_item_url' ) as $key ) {
				$fields[ $key ] = get_post_meta( $p->ID, $key, true );
			}
			foreach ( $fields as $field => $value ) {
				$found = self::hit( self::mask( $value ), $text );
				if ( null !== $found ) {
					$out[] = array( 'id' => $p->ID, 'type' => $p->post_type, 'status' => $p->post_status, 'title' => $p->post_title, 'field' => $field, 'snippet' => $found );
					break;
				}
			}
		}
		// Vorlagen, die noch in den Theme-Dateien liegen, stehen nicht in der Datenbank.
		if ( wp_is_block_theme() ) {
			foreach ( array( 'wp_template', 'wp_template_part' ) as $type ) {
				foreach ( get_block_templates( array(), $type ) as $x ) {
					$found = $x->wp_id ? null : self::hit( $x->content, $text );
					if ( null !== $found ) {
						$out[] = array( 'template' => $x->id, 'kind' => 'wp_template' === $type ? 'template' : 'part', 'snippet' => $found );
					}
				}
			}
		}
		$options = array_merge( array( 'blogname', 'blogdescription' ), $wpdb->get_col( $wpdb->prepare( "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s", $wpdb->esc_like( 'widget_' ) . '%' ) ) );
		foreach ( $options as $name ) {
			$found = self::hit( self::mask( \get_option( $name ) ), $text );
			if ( null !== $found ) {
				$out[] = array( 'option' => $name, 'snippet' => $found );
			}
		}
		foreach ( (array) get_theme_mods() as $name => $value ) {
			$found = self::hit( self::mask( array( $name => $value ) ), $text );
			if ( null !== $found ) {
				$out[] = array( 'theme_mod' => $name, 'snippet' => $found );
			}
		}
		$found = self::hit( wp_get_custom_css(), $text );
		if ( null !== $found ) {
			$out[] = array( 'css' => 'Zusätzliches CSS', 'snippet' => $found );
		}
		return array( 'total' => count( $out ), 'hits' => $out, 'note' => $out ? 'Höchstens 50 Seiten und Beiträge.' : 'Nichts gefunden. Texte aus Theme-Dateien oder Plugins stehen nicht in der Datenbank.' );
	}

	public static function type_allowed_public( $type ) {
		return self::type_allowed( $type );
	}

	private static function seo_snapshot( $a ) {
		return Werkbank_SEO::snapshot( isset( $a['offset'] ) ? max( 0, (int) $a['offset'] ) : 0, ! empty( $a['replace'] ) );
	}

	private static function seo_compare( $a ) {
		return Werkbank_SEO::compare( isset( $a['offset'] ) ? max( 0, (int) $a['offset'] ) : 0 );
	}

	private static function redirects( $a ) {
		return Werkbank_SEO::redirects( (string) $a['action'], isset( $a['from'] ) ? $a['from'] : '', isset( $a['to'] ) ? $a['to'] : '' );
	}

	private static function report_summary( $a ) {
		return Werkbank_Report::save_summary( $a['text'] );
	}

	private static function create_content( $a ) {
		$type = isset( $a['type'] ) ? sanitize_key( $a['type'] ) : 'page';
		self::require_type( $type );
		$id   = self::ok( wp_insert_post( wp_slash( array( 'post_type' => $type, 'post_status' => 'draft', 'post_title' => $a['title'], 'post_content' => isset( $a['content'] ) ? $a['content'] : '' ) ), true ) );
		$change = Werkbank_Journal::add( 'created', $id, null, 'Entwurf angelegt: ' . $a['title'] );
		return array( 'id' => $id, 'preview' => Werkbank_Design::preview_link( $id ), 'change' => $change );
	}

	private static function create_draft_copy( $a ) {
		$p     = self::post( $a['id'] );
		$title = isset( $a['title'] ) ? $a['title'] : $p->post_title . ' (Werkbank-Entwurf)';
		$id    = self::ok( wp_insert_post( wp_slash( array( 'post_type' => $p->post_type, 'post_status' => 'draft', 'post_title' => $title, 'post_content' => $p->post_content, 'post_excerpt' => $p->post_excerpt, 'post_parent' => $p->post_parent, 'menu_order' => $p->menu_order ) ), true ) );
		foreach ( self::meta_of( $p->ID ) as $k => $v ) {
			if ( 0 !== strpos( $k, '_werkbank_' ) ) {
				update_post_meta( $id, $k, wp_slash( $v ) );
			}
		}
		// Kopie einer Kopie zeigt weiter auf die ursprüngliche Seite.
		$source = (int) get_post_meta( $p->ID, '_werkbank_source', true );
		if ( $source || 'draft' !== $p->post_status ) {
			Werkbank_Review::remember( $id, $source ? $source : $p->ID );
		}
		Werkbank_Types::copy_terms( $p->ID, $id );
		Werkbank_Builders::flush( $id );
		$change = Werkbank_Journal::add( 'created', $id, null, 'Kopie von „' . $p->post_title . '“ angelegt' );
		return array( 'id' => $id, 'preview' => Werkbank_Design::preview_link( $id ), 'change' => $change );
	}

	private static function update_content( $a ) {
		$p    = self::post( $a['id'] );
		$data = array( 'ID' => $p->ID );
		$map  = array( 'title' => 'post_title', 'content' => 'post_content', 'excerpt' => 'post_excerpt', 'status' => 'post_status', 'slug' => 'post_name' );
		foreach ( $map as $arg => $field ) {
			if ( isset( $a[ $arg ] ) ) {
				$data[ $field ] = (string) $a[ $arg ];
			}
		}
		if ( isset( $a['replace'] ) ) {
			$r = (array) $a['replace'];
			if ( empty( $r['old'] ) || 1 !== substr_count( $p->post_content, $r['old'] ) ) {
				throw new Exception( 'replace.old muss genau einmal vorkommen.' );
			}
			$data['post_content'] = str_replace( $r['old'], isset( $r['new'] ) ? $r['new'] : '', $p->post_content );
		}
		$before = array( 'post' => array_intersect_key( $p->to_array(), array_flip( array_keys( $data ) ) ), 'meta' => array() );
		$meta   = isset( $a['meta'] ) ? (array) $a['meta'] : array();
		self::reject_placeholder( $meta );
		foreach ( array_keys( $meta ) as $k ) {
			$before['meta'][ $k ] = metadata_exists( 'post', $p->ID, $k ) ? array( get_post_meta( $p->ID, $k, true ) ) : null;
		}
		if ( count( $data ) > 1 ) {
			self::ok( wp_update_post( wp_slash( $data ), true ) );
		}
		foreach ( $meta as $k => $v ) {
			null === $v ? delete_post_meta( $p->ID, $k ) : update_post_meta( $p->ID, $k, wp_slash( $v ) );
		}
		if ( isset( $meta['_elementor_data'] ) ) {
			Werkbank_Builders::flush( $p->ID );
		}
		$change = Werkbank_Journal::add( 'post', $p->ID, $before, 'Geändert: ' . $p->post_title . ' (' . implode( ', ', array_merge( array_diff( array_keys( $data ), array( 'ID' ) ), array_keys( $meta ) ) ) . ')' );
		return array( 'id' => $p->ID, 'url' => get_permalink( $p->ID ), 'change' => $change );
	}

	private static function set_front_page( $a ) {
		$p = self::post( $a['id'] );
		if ( 'publish' !== $p->post_status ) {
			throw new Exception( 'Die Seite ist noch nicht veröffentlicht.' );
		}
		$before = array( 'show_on_front' => get_option( 'show_on_front' ), 'page_on_front' => get_option( 'page_on_front' ) );
		update_option( 'show_on_front', 'page' );
		update_option( 'page_on_front', $p->ID );
		return array( 'change' => Werkbank_Journal::add( 'options', 'front', $before, 'Startseite: ' . $p->post_title ) );
	}

	private static function list_options( $a ) {
		global $wpdb;
		$names = $wpdb->get_col( $wpdb->prepare( "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s AND option_name NOT LIKE %s ORDER BY option_name LIMIT 100", '%' . $wpdb->esc_like( $a['search'] ) . '%', '%transient%' ) );
		return array_values( array_filter( $names, function ( $n ) {
			return ! preg_match( self::LOCKED, $n );
		} ) );
	}

	public static function mask( $v ) {
		if ( is_array( $v ) || is_object( $v ) ) {
			$out = array();
			foreach ( (array) $v as $k => $x ) {
				$out[ $k ] = preg_match( '/(key|secret|token|pass|pwd|password|passwd|salt|auth|licen[cs]e)$/i', (string) $k ) && $x ? '[verborgen]' : self::mask( $x );
			}
			return $out;
		}
		// Schlüssel stecken auch in Adressen, z. B. ?license=… in Download-Links.
		if ( is_string( $v ) ) {
			return preg_replace( '/([?&](?:amp;)?[\w-]*(?:key|token|secret|password|passwd|pwd|auth|licen[cs]e|signature)=)[^&#\s"\'<>\\\\]+/i', '$1[verborgen]', $v );
		}
		return $v;
	}

	private static function reject_placeholder( $value ) {
		if ( false !== strpos( (string) wp_json_encode( $value ), '[verborgen]' ) ) {
			throw new Exception( 'Der Wert enthält einen verborgenen Platzhalter und würde ein Geheimnis überschreiben.' );
		}
	}

	private static function guard( $name ) {
		// WordPress trimmt Namen und MySQL vergleicht ohne Akzente: nur schlichte Zeichen zulassen.
		if ( ! is_string( $name ) || ! preg_match( '/\A[A-Za-z0-9_.:-]+\z/', $name ) ) {
			throw new Exception( 'Ungültiger Name einer Einstellung.' );
		}
		if ( preg_match( self::LOCKED, $name ) ) {
			throw new Exception( 'Diese Einstellung ist gesperrt.' );
		}
	}

	private static function get_option( $a ) {
		self::guard( $a['name'] );
		return array( 'name' => $a['name'], 'value' => self::mask( \get_option( $a['name'], null ) ) );
	}

	private static function set_option( $a ) {
		self::guard( $a['name'] );
		self::reject_placeholder( $a['value'] );
		$old    = \get_option( $a['name'], null );
		$before = array( $a['name'] => $old );
		update_option( $a['name'], $a['value'] );
		return array( 'change' => Werkbank_Journal::add( 'options', $a['name'], $before, 'Einstellung ' . $a['name'] ) );
	}

	private static function get_theme_mods() {
		return self::mask( (array) \get_theme_mods() );
	}

	private static function set_theme_mod( $a ) {
		$mods   = (array) \get_theme_mods();
		$before = array_key_exists( $a['name'], $mods ) ? array( $mods[ $a['name'] ] ) : null;
		\set_theme_mod( $a['name'], $a['value'] );
		return array( 'change' => Werkbank_Journal::add( 'theme_mod', $a['name'], $before, 'Theme-Einstellung ' . $a['name'] ) );
	}

	private static function get_css() {
		return array( 'css' => wp_get_custom_css() );
	}

	private static function set_css( $a ) {
		$before = wp_get_custom_css();
		self::ok( wp_update_custom_css_post( (string) $a['css'] ) );
		return array( 'change' => Werkbank_Journal::add( 'css', 'custom', $before, 'Zusätzliches CSS' ) );
	}

	private static function list_menus() {
		return array_map( function ( $m ) {
			return array( 'id' => $m->term_id, 'name' => $m->name, 'items' => array_map( function ( $i ) {
				return array( 'id' => $i->ID, 'title' => $i->title, 'url' => $i->url, 'parent' => (int) $i->menu_item_parent, 'order' => $i->menu_order );
			}, (array) wp_get_nav_menu_items( $m->term_id ) ) );
		}, wp_get_nav_menus() );
	}

	private static function update_menu_item( $a ) {
		$p = self::post( $a['id'] );
		if ( 'nav_menu_item' !== $p->post_type ) {
			throw new Exception( 'Kein Menüeintrag.' );
		}
		$before = array( 'post' => array( 'post_title' => $p->post_title, 'menu_order' => $p->menu_order ), 'meta' => array( '_menu_item_url' => array( get_post_meta( $p->ID, '_menu_item_url', true ) ) ) );
		$data   = array( 'ID' => $p->ID );
		if ( isset( $a['title'] ) ) {
			$data['post_title'] = $a['title'];
		}
		if ( isset( $a['order'] ) ) {
			$data['menu_order'] = (int) $a['order'];
		}
		self::ok( wp_update_post( wp_slash( $data ), true ) );
		if ( isset( $a['url'] ) ) {
			update_post_meta( $p->ID, '_menu_item_url', esc_url_raw( $a['url'] ) );
		}
		return array( 'change' => Werkbank_Journal::add( 'post', $p->ID, $before, 'Menüeintrag ' . $p->ID ) );
	}

	private static function list_media( $a ) {
		$q = new WP_Query( array( 'post_type' => 'attachment', 'post_status' => 'inherit', 's' => isset( $a['search'] ) ? $a['search'] : '', 'posts_per_page' => 50, 'paged' => isset( $a['page'] ) ? (int) $a['page'] : 1 ) );
		return array( 'total' => (int) $q->found_posts, 'items' => array_map( function ( $p ) {
			return array( 'id' => $p->ID, 'url' => wp_get_attachment_url( $p->ID ), 'alt' => get_post_meta( $p->ID, '_wp_attachment_image_alt', true ) );
		}, $q->posts ) );
	}

	private static function import_media( $a ) {
		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/media.php';
		require_once ABSPATH . 'wp-admin/includes/image.php';
		// media_sideload_image lässt nur Bildendungen zu und nutzt die sichere HTTP-Funktion von WordPress.
		$id = self::ok( media_sideload_image( esc_url_raw( $a['url'] ), 0, null, 'id' ) );
		if ( isset( $a['alt'] ) ) {
			update_post_meta( $id, '_wp_attachment_image_alt', wp_slash( $a['alt'] ) );
		}
		return array( 'id' => $id, 'url' => wp_get_attachment_url( $id ), 'change' => Werkbank_Journal::add( 'created', $id, null, 'Bild importiert' ) );
	}

	private static function set_alt_text( $a ) {
		$p      = self::post( $a['id'] );
		$before = array( 'post' => array(), 'meta' => array( '_wp_attachment_image_alt' => array( get_post_meta( $p->ID, '_wp_attachment_image_alt', true ) ) ) );
		update_post_meta( $p->ID, '_wp_attachment_image_alt', wp_slash( $a['alt'] ) );
		return array( 'change' => Werkbank_Journal::add( 'post', $p->ID, $before, 'Alternativtext für Bild ' . $p->ID ) );
	}

	private static function plugin_action( $a ) {
		$plugin = (string) $a['plugin'];
		$action = (string) $a['action'];
		if ( false !== strpos( $plugin, 'werkbank' ) ) {
			throw new Exception( 'Die Werkbank ändert sich nicht selbst.' );
		}
		if ( 'deactivate' === $action || 'activate' === $action ) {
			if ( ! array_key_exists( $plugin, get_plugins() ) ) {
				throw new Exception( 'Plugin nicht installiert.' );
			}
			$before = is_plugin_active( $plugin );
			'activate' === $action ? self::ok( activate_plugin( $plugin ) ) : deactivate_plugins( $plugin );
			return array( 'change' => Werkbank_Journal::add( 'plugin', $plugin, $before, ( 'activate' === $action ? 'Aktiviert: ' : 'Deaktiviert: ' ) . $plugin ) );
		}
		if ( ! wp_is_file_mod_allowed( 'werkbank' ) ) {
			throw new Exception( 'Dateiänderungen sind auf dieser Website abgeschaltet.' );
		}
		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/class-wp-upgrader.php';
		require_once ABSPATH . 'wp-admin/includes/plugin-install.php';
		$upgrader = new Plugin_Upgrader( new Automatic_Upgrader_Skin() );
		if ( 'install' === $action ) {
			if ( ! Werkbank_Access::may_install() ) {
				throw new Exception( 'Installieren ist für diesen Schlüssel aus. Ein Mensch kann es beim Erzeugen unter Werkzeuge → Werkbank erlauben.' );
			}
			$info = self::ok( plugins_api( 'plugin_information', array( 'slug' => sanitize_key( $plugin ) ) ) );
			$ok   = self::ok( $upgrader->install( $info->download_link ) );
		} elseif ( 'update' === $action ) {
			wp_update_plugins();
			$was = is_plugin_active( $plugin );
			$ok  = self::ok( $upgrader->upgrade( $plugin ) );
			if ( $was && ! is_plugin_active( $plugin ) ) {
				activate_plugin( $plugin );
			}
		} else {
			throw new Exception( 'Unbekannte Aktion.' );
		}
		if ( ! $ok ) {
			throw new Exception( 'Hat nicht geklappt. Der Server erlaubt vielleicht kein Schreiben.' );
		}
		return array( 'done' => $action, 'plugin' => $plugin, 'file' => 'install' === $action ? $upgrader->plugin_info() : $plugin, 'note' => 'Installieren und Aktualisieren lassen sich nicht über undo zurücknehmen.' );
	}

	private static function preview_link( $a ) {
		return array( 'url' => Werkbank_Design::preview_link( self::post( $a['id'] )->ID ), 'valid' => '1 Stunde' );
	}

	private static function get_design() {
		return Werkbank_Design::design();
	}

	private static function get_pattern( $a ) {
		return Werkbank_Design::pattern( $a['name'] );
	}

	private static function list_templates( $a ) {
		return Werkbank_Design::templates( isset( $a['kind'] ) ? $a['kind'] : 'template' );
	}

	private static function get_template( $a ) {
		$x = Werkbank_Design::template( $a['id'], isset( $a['kind'] ) ? $a['kind'] : 'template' );
		return array( 'id' => $x->id, 'title' => $x->title, 'content' => $x->content );
	}

	private static function set_template( $a ) {
		return array( 'change' => Werkbank_Design::set_template( $a['id'], isset( $a['kind'] ) ? $a['kind'] : 'template', (string) $a['content'] ) );
	}

	private static function set_global_styles( $a ) {
		return array( 'change' => Werkbank_Design::set_global_styles( isset( $a['styles'] ) ? $a['styles'] : null, isset( $a['settings'] ) ? $a['settings'] : null ) );
	}

	private static function set_page_css( $a ) {
		$p = self::post( $a['id'] );
		return self::update_content( array( 'id' => $p->ID, 'content' => Werkbank_Design::with_page_css( $p->post_content, (string) $a['css'] ) ) );
	}

	private static function upload_ticket() {
		return Werkbank_Design::upload_ticket();
	}

	private static function create_menu( $a ) {
		return Werkbank_Design::create_menu( $a['name'], (array) $a['items'], isset( $a['location'] ) ? sanitize_key( $a['location'] ) : '' );
	}

	private static function page_outline( $a ) {
		return Werkbank_Builders::outline( self::post( $a['id'] ) );
	}

	private static function element_change( $a ) {
		$p    = self::post( $a['id'] );
		$args = Werkbank_Builders::change( $p, (string) $a['action'], (string) $a['element'], isset( $a['settings'] ) ? (array) $a['settings'] : array(), isset( $a['html'] ) ? (string) $a['html'] : null );
		return self::update_content( array( 'id' => $p->ID ) + $args );
	}

	private static function list_abilities( $a ) {
		return Werkbank_Bridge::abilities( isset( $a['search'] ) ? $a['search'] : '' );
	}

	private static function run_ability( $a ) {
		return Werkbank_Bridge::run( $a['name'], isset( $a['input'] ) ? $a['input'] : null );
	}

	private static function rest_get( $a ) {
		return Werkbank_Bridge::rest_get( isset( $a['route'] ) ? (string) $a['route'] : '', isset( $a['params'] ) ? (array) $a['params'] : array() );
	}

	private static function request_approval( $a ) {
		return Werkbank_Review::request( self::post( $a['id'] ), (string) $a['note'] );
	}

	private static function go_live( $a ) {
		return Werkbank_Review::go_live( self::post( $a['id'] ), ! empty( $a['force'] ) );
	}

	private static function list_types() {
		return Werkbank_Types::overview();
	}

	private static function save_post_type( $a ) {
		return Werkbank_Types::save_post_type( $a );
	}

	private static function save_taxonomy( $a ) {
		return Werkbank_Types::save_taxonomy( $a );
	}

	private static function remove_type( $a ) {
		return Werkbank_Types::remove( (string) $a['kind'], sanitize_key( $a['slug'] ) );
	}

	private static function list_terms( $a ) {
		return Werkbank_Types::terms( $a['taxonomy'] );
	}

	private static function save_term( $a ) {
		return Werkbank_Types::save_term( $a );
	}

	private static function set_terms( $a ) {
		return Werkbank_Types::set_terms( self::post( $a['id'] ), $a['taxonomy'], (array) $a['terms'] );
	}

	private static function list_changes() {
		return array_map( function ( $e ) {
			return array( 'change' => $e['id'], 'at' => gmdate( 'c', $e['at'] ), 'note' => $e['note'], 'undone' => $e['undone'] );
		}, array_slice( array_reverse( Werkbank_Journal::all() ), 0, 50 ) );
	}

	private static function undo( $a ) {
		return array( 'undone' => Werkbank_Journal::undo( $a['change'] ) );
	}

	public static function restore( $type, $target, $before ) {
		require_once ABSPATH . 'wp-admin/includes/plugin.php';
		switch ( $type ) {
			case 'created':
				self::ok( wp_trash_post( (int) $target ) ? true : new WP_Error( 'x', 'Papierkorb fehlgeschlagen.' ) );
				break;
			case 'post':
				if ( count( $before['post'] ) > 1 || ( $before['post'] && ! isset( $before['post']['ID'] ) ) ) {
					self::ok( wp_update_post( wp_slash( array( 'ID' => (int) $target ) + $before['post'] ), true ) );
				}
				foreach ( $before['meta'] as $k => $v ) {
					null === $v ? delete_post_meta( (int) $target, $k ) : update_post_meta( (int) $target, $k, wp_slash( $v[0] ) );
				}
				if ( isset( $before['meta']['_elementor_data'] ) ) {
					Werkbank_Builders::flush( (int) $target );
				}
				break;
			case 'options':
				foreach ( $before as $k => $v ) {
					null === $v ? delete_option( $k ) : update_option( $k, $v );
				}
				break;
			case 'theme_mod':
				null === $before ? remove_theme_mod( $target ) : \set_theme_mod( $target, $before[0] );
				break;
			case 'template':
				// Neu angelegte Anpassung: löschen, dann gilt wieder die Datei des Themes.
				null === $before['content'] ? wp_delete_post( $before['wp_id'], true ) : self::ok( wp_update_post( wp_slash( array( 'ID' => $before['wp_id'], 'post_content' => $before['content'] ) ), true ) );
				wp_clean_theme_json_cache();
				break;
			case 'menu':
				self::ok( wp_delete_nav_menu( (int) $target ) );
				if ( null !== $before ) {
					\set_theme_mod( 'nav_menu_locations', $before );
				}
				break;
			case 'external':
				throw new Exception( 'Aktionen über Abilities lassen sich nicht zurücknehmen.' );
			case 'approved':
				if ( Werkbank_Review::active() ) {
					throw new Exception( 'Freigaben nimmt nur ein Mensch unter Werkzeuge → Werkbank zurück.' );
				}
				Werkbank_Review::revert( (int) $target, $before );
				break;
			case 'types':
			case 'terms':
			case 'term':
			case 'term_created':
				Werkbank_Types::restore( $type, $target, $before );
				break;
			case 'css':
				wp_update_custom_css_post( $before );
				break;
			case 'plugin':
				$before ? activate_plugin( $target ) : deactivate_plugins( $target );
				break;
		}
	}
}
