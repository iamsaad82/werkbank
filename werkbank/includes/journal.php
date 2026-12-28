<?php
/** Protokoll: vor jeder Änderung den alten Stand merken, damit sie sich zurücknehmen lässt. */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Werkbank_Journal {
	const OPT = 'werkbank_journal';
	const MAX = 200;

	public static function all() {
		$j = get_option( self::OPT );
		return is_array( $j ) ? $j : array();
	}

	public static function add( $type, $target, $before, $note ) {
		$j   = self::all();
		$id  = $j ? end( $j )['id'] + 1 : 1;
		$j[] = array( 'id' => $id, 'at' => time(), 'type' => $type, 'target' => $target, 'before' => base64_encode( serialize( $before ) ), 'note' => $note, 'undone' => false );
		update_option( self::OPT, array_slice( $j, -self::MAX ), false );
		return $id;
	}

	public static function undo( $id ) {
		$j = self::all();
		foreach ( $j as $k => $e ) {
			if ( (int) $e['id'] !== (int) $id ) {
				continue;
			}
			if ( $e['undone'] ) {
				throw new Exception( 'Schon zurückgenommen.' );
			}
			// Nur eigene, selbst geschriebene Daten; keine Objekte zulassen.
			$before = unserialize( base64_decode( $e['before'] ), array( 'allowed_classes' => array( 'stdClass' ) ) );
			Werkbank_Tools::restore( $e['type'], $e['target'], $before );
			$j[ $k ]['undone'] = true;
			update_option( self::OPT, $j, false );
			return $e['note'];
		}
		throw new Exception( 'Eintrag nicht gefunden.' );
	}
}
