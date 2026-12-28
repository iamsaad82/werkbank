<?php
/** Gestaltung: Vorschau ohne Anmeldung, Design lesen, Vorlagen, Seiten-CSS, Hochladen, Menüs. */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Werkbank_Design {
	const IMAGES = array( 'jpg|jpeg|jpe' => 'image/jpeg', 'png' => 'image/png', 'gif' => 'image/gif', 'webp' => 'image/webp', 'avif' => 'image/avif' );

	public static function init() {
		add_action( 'init', array( __CLASS__, 'preview' ) );
		add_action( 'rest_api_init', function () {
			register_rest_route( 'werkbank/v1', '/upload/(?P<ticket>[a-f0-9]{48})', array( 'methods' => 'POST', 'callback' => array( __CLASS__, 'upload' ), 'permission_callback' => array( __CLASS__, 'upload_allowed' ) ) );
		} );
	}

	/* ---------- Vorschau ---------- */

	private static function sign( $id, $exp ) {
		$access = Werkbank_Access::info();
		// An den Zugang gebunden: Sperren macht auch alle Vorschau-Links ungültig.
		return $access ? substr( hash_hmac( 'sha256', $id . '|' . $exp, $access['hash'] . wp_salt( 'auth' ) ), 0, 32 ) : '';
	}

	public static function preview_link( $id ) {
		$exp = time() + HOUR_IN_SECONDS;
		return add_query_arg( array( 'page_id' => (int) $id, 'wb_preview' => $exp . '.' . self::sign( (int) $id, $exp ) ), home_url( '/' ) );
	}

	public static function preview() {
		if ( empty( $_GET['wb_preview'] ) || empty( $_GET['page_id'] ) ) {
			return;
		}
		$id    = (int) $_GET['page_id'];
		$parts = explode( '.', sanitize_text_field( wp_unslash( $_GET['wb_preview'] ) ) );
		if ( 2 !== count( $parts ) || time() > (int) $parts[0] || ! Werkbank_Access::info() || ! hash_equals( self::sign( $id, (int) $parts[0] ), $parts[1] ) ) {
			return;
		}
		if ( ! defined( 'DONOTCACHEPAGE' ) ) {
			define( 'DONOTCACHEPAGE', true );
		}
		nocache_headers();
		header( 'X-Robots-Tag: noindex, nofollow' );
		add_filter( 'show_admin_bar', '__return_false' );
		add_filter( 'redirect_canonical', '__return_false' );
		add_action( 'pre_get_posts', function ( $q ) {
			if ( $q->is_main_query() ) {
				$q->set( 'post_type', 'any' );
			}
		} );
		add_filter( 'posts_results', function ( $posts, $q ) use ( $id ) {
			if ( $q->is_main_query() && 1 === count( $posts ) && $posts[0]->ID === $id ) {
				$posts[0]->post_status = 'publish';
			}
			return $posts;
		}, 10, 2 );
	}

	/* ---------- Design und Vorlagen ---------- */

	public static function design() {
		$theme = wp_get_theme();
		$block = wp_is_block_theme();
		$out   = array(
			'theme'       => $theme->get( 'Name' ),
			'block_theme' => $block,
			'settings'    => array_intersect_key( (array) wp_get_global_settings(), array_flip( array( 'color', 'typography', 'spacing', 'layout' ) ) ),
			'styles'      => wp_get_global_styles(),
			'custom_css'  => wp_get_custom_css(),
			'patterns'    => array(),
			'page_templates' => $theme->get_page_templates(),
		);
		foreach ( array_slice( WP_Block_Patterns_Registry::get_instance()->get_all_registered(), 0, 150 ) as $p ) {
			$out['patterns'][] = array( 'name' => $p['name'], 'title' => $p['title'] );
		}
		if ( $block ) {
			foreach ( get_block_templates( array(), 'wp_template' ) as $t ) {
				$out['page_templates'][ $t->slug ] = $t->title;
			}
		}
		return $out;
	}

	public static function pattern( $name ) {
		$p = WP_Block_Patterns_Registry::get_instance()->get_registered( $name );
		if ( ! $p ) {
			throw new Exception( 'Block-Vorlage nicht gefunden.' );
		}
		return array( 'name' => $name, 'content' => $p['content'] );
	}

	private static function kind( $kind ) {
		return 'part' === $kind ? 'wp_template_part' : 'wp_template';
	}

	public static function templates( $kind ) {
		return array_map( function ( $t ) {
			return array( 'id' => $t->id, 'slug' => $t->slug, 'title' => $t->title, 'area' => isset( $t->area ) ? $t->area : null, 'changed' => 'custom' === $t->source );
		}, get_block_templates( array(), self::kind( $kind ) ) );
	}

	public static function template( $id, $kind ) {
		$t = get_block_template( $id, self::kind( $kind ) );
		if ( ! $t ) {
			throw new Exception( 'Vorlage nicht gefunden.' );
		}
		return $t;
	}

	public static function set_template( $id, $kind, $content ) {
		$type = self::kind( $kind );
		$t    = self::template( $id, $kind );
		if ( $t->wp_id ) {
			$before = array( 'wp_id' => $t->wp_id, 'content' => get_post( $t->wp_id )->post_content );
			$res    = wp_update_post( wp_slash( array( 'ID' => $t->wp_id, 'post_content' => $content ) ), true );
			if ( is_wp_error( $res ) ) {
				throw new Exception( $res->get_error_message() );
			}
		} else {
			// Die REST-Route legt die angepasste Vorlage so an wie der Website-Editor.
			$req = new WP_REST_Request( 'POST', '/wp/v2/' . ( 'wp_template_part' === $type ? 'template-parts' : 'templates' ) . '/' . $t->id );
			$req->set_body_params( array( 'content' => $content ) );
			$res = rest_do_request( $req );
			if ( $res->is_error() ) {
				throw new Exception( $res->as_error()->get_error_message() );
			}
			$before = array( 'wp_id' => self::template( $id, $kind )->wp_id, 'content' => null );
		}
		return Werkbank_Journal::add( 'template', $t->id, $before, 'Vorlage ' . $t->slug );
	}

	public static function set_global_styles( $styles, $settings ) {
		if ( ! wp_is_block_theme() ) {
			throw new Exception( 'Nur bei Block-Themes. Sonst set_theme_mod oder set_css.' );
		}
		$id     = WP_Theme_JSON_Resolver::get_user_global_styles_post_id();
		$before = get_post( $id )->post_content;
		$data   = json_decode( $before, true );
		$data   = is_array( $data ) ? $data : array();
		foreach ( array( 'styles' => $styles, 'settings' => $settings ) as $key => $new ) {
			if ( $new ) {
				$data[ $key ] = array_replace_recursive( isset( $data[ $key ] ) ? $data[ $key ] : array(), json_decode( wp_json_encode( $new ), true ) );
			}
		}
		$data['version']                     = WP_Theme_JSON::LATEST_SCHEMA;
		$data['isGlobalStylesUserThemeJSON'] = true;
		$res = wp_update_post( wp_slash( array( 'ID' => $id, 'post_content' => wp_json_encode( $data ) ) ), true );
		if ( is_wp_error( $res ) ) {
			throw new Exception( $res->get_error_message() );
		}
		wp_clean_theme_json_cache();
		return Werkbank_Journal::add( 'template', 'global-styles', array( 'wp_id' => $id, 'content' => $before ), 'Globale Stile' );
	}

	/** CSS als markierter Block im Seiteninhalt: gilt nur dort und bleibt, wenn die Werkbank gelöscht wird. */
	public static function with_page_css( $content, $css ) {
		if ( false !== stripos( $css, '</style' ) ) {
			throw new Exception( 'CSS darf kein </style enthalten.' );
		}
		$content = preg_replace( '#<!-- wp:html -->\s*<style data-werkbank>.*?</style>\s*<!-- /wp:html -->\s*#s', '', $content );
		return '' === trim( $css ) ? $content : "<!-- wp:html -->\n<style data-werkbank>\n" . $css . "\n</style>\n<!-- /wp:html -->\n\n" . $content;
	}

	/* ---------- Hochladen ---------- */

	public static function upload_ticket() {
		$ticket = bin2hex( random_bytes( 24 ) );
		set_transient( 'werkbank_up_' . hash( 'sha256', $ticket ), get_current_user_id(), 10 * MINUTE_IN_SECONDS );
		$url = rest_url( 'werkbank/v1/upload/' . $ticket );
		return array( 'upload_url' => $url, 'example' => "curl -s -F file=@/pfad/zum/bild.jpg '" . $url . "'", 'note' => 'Einmalig, 10 Minuten gültig, nur JPG, PNG, GIF, WebP, AVIF.' );
	}

	public static function upload_allowed( WP_REST_Request $req ) {
		$key  = 'werkbank_up_' . hash( 'sha256', $req['ticket'] );
		$user = (int) get_transient( $key );
		if ( ! $user || ! Werkbank_Access::info() || ! user_can( $user, 'upload_files' ) ) {
			return new WP_Error( 'werkbank_ticket', 'Upload-Link ungültig oder abgelaufen.', array( 'status' => 401 ) );
		}
		delete_transient( $key );
		wp_set_current_user( $user );
		return true;
	}

	public static function upload() {
		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/media.php';
		require_once ABSPATH . 'wp-admin/includes/image.php';
		$id = media_handle_upload( 'file', 0, array(), array( 'test_form' => false, 'mimes' => self::IMAGES ) );
		if ( is_wp_error( $id ) ) {
			return $id;
		}
		return array( 'id' => $id, 'url' => wp_get_attachment_url( $id ), 'change' => Werkbank_Journal::add( 'created', $id, null, 'Bild hochgeladen' ) );
	}

	/* ---------- Menüs ---------- */

	public static function create_menu( $name, $items, $location ) {
		$menu = wp_create_nav_menu( sanitize_text_field( $name ) );
		if ( is_wp_error( $menu ) ) {
			throw new Exception( $menu->get_error_message() );
		}
		foreach ( array_values( $items ) as $n => $item ) {
			$item = (array) $item;
			$data = array( 'menu-item-title' => isset( $item['title'] ) ? $item['title'] : '', 'menu-item-status' => 'publish', 'menu-item-position' => $n + 1 );
			if ( ! empty( $item['page_id'] ) ) {
				$data += array( 'menu-item-type' => 'post_type', 'menu-item-object' => get_post_type( (int) $item['page_id'] ), 'menu-item-object-id' => (int) $item['page_id'] );
			} else {
				$data += array( 'menu-item-type' => 'custom', 'menu-item-url' => esc_url_raw( isset( $item['url'] ) ? $item['url'] : '#' ) );
			}
			wp_update_nav_menu_item( $menu, 0, wp_slash( $data ) );
		}
		$before = null;
		if ( $location ) {
			$before              = get_nav_menu_locations();
			$locations           = $before;
			$locations[ $location ] = $menu;
			set_theme_mod( 'nav_menu_locations', $locations );
		}
		return array( 'id' => $menu, 'change' => Werkbank_Journal::add( 'menu', $menu, $before, 'Menü ' . $name . ' angelegt' ) );
	}
}
