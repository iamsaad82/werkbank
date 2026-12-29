<?php
/** Inhaltstypen (CPT), Taxonomien und Begriffe anlegen und verwalten. */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Werkbank_Types {
	const PLUGIN = 'werkbank-inhaltstypen/werkbank-inhaltstypen.php';
	const TAKEN  = array( 'post', 'page', 'attachment', 'revision', 'type', 'author', 'theme', 'order', 'action', 'category', 'post_tag', 'nav_menu', 'name', 'year', 'month', 'day', 'search' );

	private static function stored() {
		$o = get_option( 'wbt_types' );
		return is_array( $o ) ? $o : array( 'post_types' => array(), 'taxonomies' => array() );
	}

	public static function overview() {
		$own   = self::stored();
		$types = array();
		foreach ( get_post_types( array( 'show_ui' => true ), 'objects' ) as $slug => $t ) {
			if ( 0 === strpos( $slug, 'wp_' ) || 'nav_menu_item' === $slug ) {
				continue;
			}
			$types[] = array(
				'slug'       => $slug,
				'name'       => $t->labels->name,
				'count'      => array_sum( (array) wp_count_posts( $slug ) ),
				'taxonomies' => get_object_taxonomies( $slug ),
				'editable'   => isset( $own['post_types'][ $slug ] ),
				'fields'     => isset( $own['post_types'][ $slug ]['fields'] ) ? $own['post_types'][ $slug ]['fields'] : array(),
			);
		}
		$tax = array();
		foreach ( get_taxonomies( array( 'show_ui' => true ), 'objects' ) as $slug => $t ) {
			$tax[] = array( 'slug' => $slug, 'name' => $t->labels->name, 'post_types' => $t->object_type, 'editable' => isset( $own['taxonomies'][ $slug ] ) );
		}
		return array( 'post_types' => $types, 'taxonomies' => $tax, 'hint' => 'editable: mit der Werkbank angelegt. Felder werden mit update_content meta gefüllt und mit [feld name="..."] ausgegeben.' );
	}

	private static function slug( $slug, $kind, $max ) {
		$slug = (string) $slug;
		if ( ! preg_match( '/^[a-z][a-z0-9_]{1,' . ( $max - 1 ) . '}$/', $slug ) || in_array( $slug, self::TAKEN, true ) || 0 === strpos( $slug, 'wp_' ) ) {
			throw new Exception( 'slug: Kleinbuchstaben, Ziffern, _ (höchstens ' . $max . ' Zeichen), kein reservierter Name.' );
		}
		$own    = self::stored();
		$exists = 'post_types' === $kind ? post_type_exists( $slug ) : taxonomy_exists( $slug );
		if ( $exists && ! isset( $own[ $kind ][ $slug ] ) ) {
			throw new Exception( 'Diesen Typ gibt es schon und er stammt nicht von der Werkbank.' );
		}
		return $slug;
	}

	/** Legt das kleine Plugin an, das die Typen registriert. Der Code ist fest, Eingaben sind nur Daten. */
	public static function companion( $plugin = self::PLUGIN, $name = 'Inhaltstypen-Plugin' ) {
		$target = WP_PLUGIN_DIR . '/' . $plugin;
		// Zwei Ebenen tief: sonst hält WordPress die Vorlage nach dem Hochladen für das Plugin.
		$source = __DIR__ . '/companion/' . basename( $plugin );
		if ( ! file_exists( $target ) || md5_file( $target ) !== md5_file( $source ) ) {
			if ( ! wp_is_file_mod_allowed( 'werkbank' ) || ! wp_mkdir_p( dirname( $target ) ) || ! copy( $source, $target ) ) {
				throw new Exception( 'Das ' . $name . ' lässt sich auf diesem Server nicht anlegen.' );
			}
			wp_clean_plugins_cache( false );
		}
		if ( ! is_plugin_active( $plugin ) ) {
			$r = activate_plugin( $plugin );
			if ( is_wp_error( $r ) ) {
				throw new Exception( $r->get_error_message() );
			}
		}
	}

	private static function write( array $data, $note ) {
		$before = self::stored();
		self::companion();
		update_option( 'wbt_types', $data, true );
		update_option( 'wbt_flush', 1, false );
		return Werkbank_Journal::add( 'types', 'wbt_types', $before, $note );
	}

	private static function label( $v ) {
		$v = sanitize_text_field( (string) $v );
		if ( '' === $v ) {
			throw new Exception( 'singular und plural angeben.' );
		}
		return $v;
	}

	public static function save_post_type( $a ) {
		$slug = self::slug( isset( $a['slug'] ) ? $a['slug'] : '', 'post_types', 20 );
		$data = self::stored();
		// Beim Ändern bleibt alles erhalten, was nicht angegeben ist.
		$old = isset( $data['post_types'][ $slug ] ) ? $data['post_types'][ $slug ] : array( 'public' => true, 'has_archive' => true, 'hierarchical' => false, 'supports' => array( 'title', 'editor', 'thumbnail', 'excerpt', 'custom-fields' ), 'icon' => 'dashicons-admin-post', 'url' => str_replace( '_', '-', $slug ), 'fields' => array() );
		$a  += $old;
		$fields = array();
		foreach ( (array) $a['fields'] as $f ) {
			$f    = (array) $f;
			$key  = sanitize_key( isset( $f['key'] ) ? $f['key'] : '' );
			$type = isset( $f['type'] ) ? $f['type'] : 'text';
			if ( '' === $key || '_' === $key[0] || ! in_array( $type, array( 'text', 'textarea', 'number', 'url', 'date', 'email', 'tel' ), true ) ) {
				throw new Exception( 'Feld: key (ohne _ am Anfang) und type text, textarea, number, url, date, email oder tel.' );
			}
			$fields[] = array( 'key' => $key, 'label' => sanitize_text_field( isset( $f['label'] ) ? $f['label'] : $key ), 'type' => $type );
		}
		$data['post_types'][ $slug ] = array(
			'singular'     => self::label( isset( $a['singular'] ) ? $a['singular'] : '' ),
			'plural'       => self::label( isset( $a['plural'] ) ? $a['plural'] : '' ),
			'public'       => (bool) $a['public'],
			'has_archive'  => (bool) $a['has_archive'],
			'hierarchical' => (bool) $a['hierarchical'],
			'supports'     => array_values( array_intersect( (array) $a['supports'], array( 'title', 'editor', 'thumbnail', 'excerpt', 'custom-fields', 'page-attributes', 'revisions' ) ) ),
			'icon'         => sanitize_html_class( $a['icon'] ),
			'url'          => sanitize_title( $a['url'] ),
			'fields'       => $fields,
		);
		return array( 'slug' => $slug, 'change' => self::write( $data, 'Inhaltstyp ' . $slug ) );
	}

	public static function save_taxonomy( $a ) {
		$slug  = self::slug( isset( $a['slug'] ) ? $a['slug'] : '', 'taxonomies', 32 );
		$data  = self::stored();
		$old   = isset( $data['taxonomies'][ $slug ] ) ? $data['taxonomies'][ $slug ] : array( 'hierarchical' => true, 'url' => str_replace( '_', '-', $slug ), 'post_types' => array() );
		$a    += $old;
		$types = array_values( array_filter( array_map( 'sanitize_key', (array) $a['post_types'] ) ) );
		if ( ! $types ) {
			throw new Exception( 'post_types angeben.' );
		}
		$data['taxonomies'][ $slug ] = array( 'singular' => self::label( isset( $a['singular'] ) ? $a['singular'] : '' ), 'plural' => self::label( isset( $a['plural'] ) ? $a['plural'] : '' ), 'hierarchical' => (bool) $a['hierarchical'], 'url' => sanitize_title( $a['url'] ), 'post_types' => $types );
		return array( 'slug' => $slug, 'change' => self::write( $data, 'Taxonomie ' . $slug ) );
	}

	public static function remove( $kind, $slug ) {
		$key  = 'taxonomy' === $kind ? 'taxonomies' : 'post_types';
		$data = self::stored();
		if ( ! isset( $data[ $key ][ $slug ] ) ) {
			throw new Exception( 'Entfernen geht nur bei Typen, die die Werkbank angelegt hat.' );
		}
		unset( $data[ $key ][ $slug ] );
		return array( 'change' => self::write( $data, 'Entfernt: ' . $slug ), 'note' => 'Die Inhalte bleiben in der Datenbank und erscheinen wieder, wenn der Typ zurückkommt.' );
	}

	/* ---------- Begriffe ---------- */

	private static function taxonomy( $t ) {
		if ( ! taxonomy_exists( $t ) || 'nav_menu' === $t ) {
			throw new Exception( 'Taxonomie nicht gefunden (siehe list_types).' );
		}
		return $t;
	}

	public static function terms( $taxonomy ) {
		return array_map( function ( $t ) {
			return array( 'id' => $t->term_id, 'name' => $t->name, 'slug' => $t->slug, 'parent' => $t->parent, 'count' => $t->count );
		}, get_terms( array( 'taxonomy' => self::taxonomy( $taxonomy ), 'hide_empty' => false, 'number' => 500 ) ) );
	}

	public static function save_term( $a ) {
		$tax  = self::taxonomy( $a['taxonomy'] );
		$args = array();
		foreach ( array( 'name', 'slug', 'parent', 'description' ) as $k ) {
			if ( isset( $a[ $k ] ) ) {
				$args[ $k ] = $a[ $k ];
			}
		}
		if ( ! empty( $a['id'] ) ) {
			$old = get_term( (int) $a['id'], $tax, ARRAY_A );
			$r   = $old ? wp_update_term( (int) $a['id'], $tax, wp_slash( $args ) ) : new WP_Error( 'x', 'Begriff nicht gefunden.' );
			$log = array( 'term', (int) $a['id'], $old ? array( 'taxonomy' => $tax, 'name' => $old['name'], 'slug' => $old['slug'], 'parent' => $old['parent'], 'description' => $old['description'] ) : null );
		} else {
			$r   = wp_insert_term( wp_slash( isset( $a['name'] ) ? $a['name'] : '' ), $tax, $args );
			$log = array( 'term_created', is_wp_error( $r ) ? 0 : $r['term_id'], array( 'taxonomy' => $tax ) );
		}
		if ( is_wp_error( $r ) ) {
			throw new Exception( $r->get_error_message() );
		}
		return array( 'id' => (int) $r['term_id'], 'change' => Werkbank_Journal::add( $log[0], $log[1], $log[2], 'Begriff in ' . $tax ) );
	}

	public static function set_terms( WP_Post $p, $taxonomy, array $terms ) {
		$tax = self::taxonomy( $taxonomy );
		if ( Werkbank_Review::active() && 'draft' !== $p->post_status ) {
			throw new Exception( Werkbank_Review::HINT );
		}
		if ( ! is_object_in_taxonomy( $p->post_type, $tax ) ) {
			throw new Exception( 'Diese Taxonomie gehört nicht zum Inhaltstyp.' );
		}
		$before = wp_get_object_terms( $p->ID, $tax, array( 'fields' => 'ids' ) );
		$ids    = array();
		foreach ( $terms as $t ) {
			// Zahl = Kennung, Text = Name; fehlende Namen werden angelegt.
			$found = is_int( $t ) ? term_exists( $t, $tax ) : term_exists( (string) $t, $tax );
			if ( ! $found && is_int( $t ) ) {
				throw new Exception( 'Begriff ' . $t . ' nicht gefunden.' );
			}
			$found = $found ? $found : wp_insert_term( wp_slash( (string) $t ), $tax );
			if ( is_wp_error( $found ) ) {
				throw new Exception( $found->get_error_message() );
			}
			$ids[] = (int) $found['term_id'];
		}
		wp_set_object_terms( $p->ID, $ids, $tax );
		return array( 'change' => Werkbank_Journal::add( 'terms', $p->ID, array( 'taxonomy' => $tax, 'ids' => $before ), 'Begriffe: ' . $p->post_title ) );
	}

	/** Kopien nehmen die Begriffe mit. */
	public static function copy_terms( $from, $to ) {
		foreach ( get_object_taxonomies( get_post_type( $from ) ) as $tax ) {
			wp_set_object_terms( $to, wp_get_object_terms( $from, $tax, array( 'fields' => 'ids' ) ), $tax );
		}
	}

	public static function restore( $type, $target, $before ) {
		if ( 'types' === $type ) {
			update_option( 'wbt_types', $before, true );
			update_option( 'wbt_flush', 1, false );
		} elseif ( 'terms' === $type ) {
			wp_set_object_terms( (int) $target, array_map( 'intval', $before['ids'] ), $before['taxonomy'] );
		} elseif ( 'term_created' === $type ) {
			wp_delete_term( (int) $target, $before['taxonomy'] );
		} elseif ( 'term' === $type ) {
			wp_update_term( (int) $target, $before['taxonomy'], wp_slash( $before ) );
		}
	}
}
