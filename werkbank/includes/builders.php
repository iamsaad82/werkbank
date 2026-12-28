<?php
/**
 * Baukästen: eine gemeinsame Sicht auf Elemente (Elementor, Bricks, Blöcke inkl. Divi 5,
 * Shortcodes von Divi 4 und WPBakery). Geschrieben wird über update_content, also mit undo.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Werkbank_Builders {
	const TAG = '/\[(\/?)((?:et_pb|vc)_[a-z0-9_]+)((?:[^\]"\']|"[^"]*"|\'[^\']*\')*?)(\/?)\]/';

	public static function detect( WP_Post $p ) {
		if ( 'builder' === get_post_meta( $p->ID, '_elementor_edit_mode', true ) && get_post_meta( $p->ID, '_elementor_data', true ) ) {
			return 'elementor';
		}
		if ( get_post_meta( $p->ID, '_bricks_page_content_2', true ) ) {
			return 'bricks';
		}
		if ( get_post_meta( $p->ID, '_fl_builder_enabled', true ) ) {
			return 'beaver';
		}
		if ( false !== strpos( $p->post_content, '<!-- wp:divi/' ) ) {
			return 'divi5';
		}
		if ( false !== strpos( $p->post_content, '[et_pb_' ) ) {
			return 'divi4';
		}
		if ( false !== strpos( $p->post_content, '[vc_row' ) ) {
			return 'wpbakery';
		}
		if ( preg_match( '/<!--\s*\{"type":"layout"/', $p->post_content ) ) {
			return 'yootheme';
		}
		return has_blocks( $p->post_content ) ? 'blocks' : 'classic';
	}

	/** Liefert die Elemente mit einer Kennung, die update/copy/remove verstehen. */
	public static function outline( WP_Post $p ) {
		$kind = self::detect( $p );
		$out  = array();
		switch ( $kind ) {
			case 'elementor':
				self::walk_elementor( self::elementor( $p ), 0, $out );
				break;
			case 'bricks':
				foreach ( (array) get_post_meta( $p->ID, '_bricks_page_content_2', true ) as $e ) {
					$out[] = array( 'element' => $e['id'], 'type' => $e['name'], 'parent' => $e['parent'], 'settings' => isset( $e['settings'] ) ? $e['settings'] : array() );
				}
				break;
			case 'blocks':
			case 'divi5':
				self::walk_blocks( parse_blocks( $p->post_content ), '', $out );
				break;
			case 'divi4':
			case 'wpbakery':
				foreach ( self::shortcodes( $p->post_content ) as $n => $s ) {
					$inner = null === $s['end'] ? '' : substr( $p->post_content, $s['open_end'], $s['close'] - $s['open_end'] );
					$out[] = array( 'element' => (string) $n, 'type' => $s['tag'], 'depth' => $s['depth'], 'settings' => (array) shortcode_parse_atts( trim( $s['atts'] ) ), 'html' => false === strpos( $inner, '[' ) ? $inner : null );
				}
				break;
			default:
				return array( 'builder' => $kind, 'note' => 'Für diesen Aufbau gibt es noch keine Elementsicht. get_content und update_content (replace) verwenden.' );
		}
		return array( 'builder' => $kind, 'elements' => $out );
	}

	/** Gibt array( Argumente für update_content ) zurück. */
	public static function change( WP_Post $p, $action, $element, $settings, $html ) {
		$kind = self::detect( $p );
		switch ( $kind ) {
			case 'elementor':
				$tree = self::elementor( $p );
				if ( ! self::edit_tree( $tree, $action, $element, $settings ) ) {
					break;
				}
				return array( 'meta' => array( '_elementor_data' => wp_json_encode( $tree ) ) );
			case 'bricks':
				if ( 'update' !== $action ) {
					throw new Exception( 'Bei Bricks geht bisher nur update.' );
				}
				$list = get_post_meta( $p->ID, '_bricks_page_content_2', true );
				foreach ( $list as &$e ) {
					if ( $e['id'] === $element ) {
						$e['settings'] = array_replace_recursive( isset( $e['settings'] ) ? $e['settings'] : array(), $settings );
						return array( 'meta' => array( '_bricks_page_content_2' => $list ) );
					}
				}
				break;
			case 'blocks':
			case 'divi5':
				$blocks = parse_blocks( $p->post_content );
				if ( ! self::edit_blocks( $blocks, explode( '.', $element ), $action, $settings, $html ) ) {
					break;
				}
				return array( 'content' => serialize_blocks( $blocks ) );
			case 'divi4':
			case 'wpbakery':
				$all = self::shortcodes( $p->post_content );
				if ( ! isset( $all[ (int) $element ] ) ) {
					break;
				}
				return array( 'content' => self::edit_shortcode( $p->post_content, $all[ (int) $element ], $action, $settings, $html ) );
			default:
				throw new Exception( 'Für diesen Aufbau gibt es noch keine Elementbearbeitung.' );
		}
		throw new Exception( 'Element nicht gefunden.' );
	}

	/** Zwischengespeicherte Ausgabe verwerfen, sonst zeigt Elementor den alten Stand. */
	public static function flush( $id ) {
		delete_post_meta( $id, '_elementor_css' );
		delete_post_meta( $id, '_elementor_element_cache' );
		if ( did_action( 'elementor/loaded' ) && isset( \Elementor\Plugin::$instance->files_manager ) ) {
			\Elementor\Plugin::$instance->files_manager->clear_cache();
		}
	}

	private static function elementor( WP_Post $p ) {
		$data = get_post_meta( $p->ID, '_elementor_data', true );
		$tree = is_array( $data ) ? $data : json_decode( (string) $data, true );
		if ( ! is_array( $tree ) ) {
			throw new Exception( 'Elementor-Daten nicht lesbar.' );
		}
		return $tree;
	}

	private static function walk_elementor( $tree, $depth, &$out ) {
		foreach ( $tree as $e ) {
			$out[] = array( 'element' => $e['id'], 'type' => isset( $e['widgetType'] ) ? $e['widgetType'] : $e['elType'], 'depth' => $depth, 'settings' => isset( $e['settings'] ) ? $e['settings'] : array() );
			self::walk_elementor( isset( $e['elements'] ) ? $e['elements'] : array(), $depth + 1, $out );
		}
	}

	private static function new_ids( array $e ) {
		$e['id'] = substr( md5( wp_generate_uuid4() ), 0, 7 );
		if ( ! empty( $e['elements'] ) ) {
			$e['elements'] = array_map( array( __CLASS__, 'new_ids' ), $e['elements'] );
		}
		return $e;
	}

	private static function edit_tree( array &$tree, $action, $id, $settings ) {
		foreach ( $tree as $n => &$e ) {
			if ( $e['id'] === $id ) {
				if ( 'remove' === $action ) {
					array_splice( $tree, $n, 1 );
				} elseif ( 'copy' === $action ) {
					array_splice( $tree, $n + 1, 0, array( self::new_ids( $e ) ) );
				} else {
					$e['settings'] = array_replace( isset( $e['settings'] ) ? (array) $e['settings'] : array(), $settings );
				}
				return true;
			}
			if ( ! empty( $e['elements'] ) && self::edit_tree( $e['elements'], $action, $id, $settings ) ) {
				return true;
			}
		}
		return false;
	}

	private static function walk_blocks( $blocks, $prefix, &$out ) {
		foreach ( $blocks as $n => $b ) {
			if ( null === $b['blockName'] ) {
				continue;
			}
			$path  = '' === $prefix ? (string) $n : $prefix . '.' . $n;
			$out[] = array( 'element' => $path, 'type' => $b['blockName'], 'settings' => $b['attrs'], 'html' => $b['innerBlocks'] ? null : trim( $b['innerHTML'] ) );
			self::walk_blocks( $b['innerBlocks'], $path, $out );
		}
	}

	private static function edit_blocks( array &$blocks, array $path, $action, $settings, $html ) {
		$n = (int) array_shift( $path );
		if ( ! isset( $blocks[ $n ] ) || null === $blocks[ $n ]['blockName'] ) {
			return false;
		}
		if ( $path ) {
			// Kinder ändern; die Platzhalter in innerContent müssen zur Zahl der Kinder passen.
			$block = &$blocks[ $n ];
			$child = (int) $path[0];
			if ( 1 === count( $path ) && 'update' !== $action ) {
				if ( ! isset( $block['innerBlocks'][ $child ] ) ) {
					return false;
				}
				$seen = -1;
				foreach ( $block['innerContent'] as $i => $part ) {
					if ( null === $part && ++$seen === $child ) {
						if ( 'remove' === $action ) {
							array_splice( $block['innerContent'], $i, 1 );
							array_splice( $block['innerBlocks'], $child, 1 );
						} else {
							array_splice( $block['innerContent'], $i + 1, 0, array( "\n\n", null ) );
							array_splice( $block['innerBlocks'], $child + 1, 0, array( $block['innerBlocks'][ $child ] ) );
						}
						return true;
					}
				}
				return false;
			}
			return self::edit_blocks( $block['innerBlocks'], $path, $action, $settings, $html );
		}
		if ( 'remove' === $action ) {
			array_splice( $blocks, $n, 1 );
		} elseif ( 'copy' === $action ) {
			array_splice( $blocks, $n + 1, 0, array( $blocks[ $n ] ) );
		} else {
			$blocks[ $n ]['attrs'] = array_replace_recursive( $blocks[ $n ]['attrs'], $settings );
			if ( null !== $html ) {
				if ( $blocks[ $n ]['innerBlocks'] ) {
					throw new Exception( 'html geht nur bei Blöcken ohne Unterblöcke.' );
				}
				$blocks[ $n ]['innerHTML']    = $html;
				$blocks[ $n ]['innerContent'] = array( $html );
			}
		}
		return true;
	}

	private static function shortcodes( $content ) {
		preg_match_all( self::TAG, $content, $m, PREG_SET_ORDER | PREG_OFFSET_CAPTURE );
		$list  = array();
		$stack = array();
		foreach ( $m as $t ) {
			list( $full, $pos ) = $t[0];
			if ( '/' === $t[1][0] ) {
				for ( $i = count( $stack ) - 1; $i >= 0; $i-- ) {
					if ( $list[ $stack[ $i ] ]['tag'] === $t[2][0] ) {
						$list[ $stack[ $i ] ]['close'] = $pos;
						$list[ $stack[ $i ] ]['end']   = $pos + strlen( $full );
						array_splice( $stack, $i );
						break;
					}
				}
				continue;
			}
			$list[] = array( 'tag' => $t[2][0], 'atts' => $t[3][0], 'start' => $pos, 'open_end' => $pos + strlen( $full ), 'close' => null, 'end' => null, 'depth' => count( $stack ), 'self' => '/' === $t[4][0] );
			if ( '/' !== $t[4][0] ) {
				$stack[] = count( $list ) - 1;
			}
		}
		return $list;
	}

	private static function edit_shortcode( $content, $s, $action, $settings, $html ) {
		$end = null === $s['end'] ? $s['open_end'] : $s['end'];
		if ( 'remove' === $action ) {
			return substr( $content, 0, $s['start'] ) . substr( $content, $end );
		}
		if ( 'copy' === $action ) {
			return substr( $content, 0, $end ) . substr( $content, $s['start'], $end - $s['start'] ) . substr( $content, $end );
		}
		$atts = (array) shortcode_parse_atts( trim( $s['atts'] ) );
		foreach ( $settings as $k => $v ) {
			if ( ! preg_match( '/^[a-z0-9_-]+$/i', $k ) || ! is_scalar( $v ) || preg_match( '/["\[\]]/', (string) $v ) ) {
				throw new Exception( 'Attributwerte dürfen keine " [ ] enthalten (typografische Anführungszeichen verwenden).' );
			}
			$atts[ $k ] = (string) $v;
		}
		$open = '[' . $s['tag'];
		foreach ( $atts as $k => $v ) {
			$open .= is_int( $k ) ? ' ' . $v : ' ' . $k . '="' . $v . '"';
		}
		$open .= $s['self'] ? ' /]' : ']';
		if ( null !== $html ) {
			if ( null === $s['close'] || preg_match( self::TAG, substr( $content, $s['open_end'], $s['close'] - $s['open_end'] ) ) ) {
				throw new Exception( 'html geht nur bei Elementen mit reinem Inhalt.' );
			}
			return substr( $content, 0, $s['start'] ) . $open . $html . substr( $content, $s['close'] );
		}
		return substr( $content, 0, $s['start'] ) . $open . substr( $content, $s['open_end'] );
	}
}
