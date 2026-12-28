<?php
/** Zugang: ein Schlüssel, nur als Hash gespeichert, mit Ablaufdatum. */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Werkbank_Access {
	const OPT = 'werkbank_access';

	public static function create( $user_id, $days, $mode = 'direct', $install = false ) {
		$days  = max( 1, min( 14, (int) $days ) );
		$token = 'wb_' . bin2hex( random_bytes( 24 ) );
		update_option( self::OPT, array( 'hash' => hash( 'sha256', $token ), 'user' => (int) $user_id, 'expires' => time() + $days * DAY_IN_SECONDS, 'mode' => 'review' === $mode ? 'review' : 'direct', 'install' => (bool) $install ), false );
		return $token;
	}

	public static function revoke() {
		delete_option( self::OPT );
	}

	/** direct: alles bis live. review: live erst nach Freigabe durch einen Menschen. */
	public static function mode() {
		$a = get_option( self::OPT );
		return is_array( $a ) && isset( $a['mode'] ) && 'review' === $a['mode'] ? 'review' : 'direct';
	}

	/** Neue Plugins sind fremder Code, deshalb nur mit ausdrücklicher Erlaubnis. */
	public static function may_install() {
		$a = get_option( self::OPT );
		return is_array( $a ) && ! empty( $a['install'] );
	}

	/** Benutzer-ID bei gültigem Schlüssel, sonst 0. */
	public static function check( $token ) {
		$a = get_option( self::OPT );
		if ( ! is_array( $a ) || time() > $a['expires'] || ! hash_equals( $a['hash'], hash( 'sha256', (string) $token ) ) ) {
			return 0;
		}
		if ( ! user_can( $a['user'], 'manage_options' ) ) {
			return 0;
		}
		// Zuletzt genutzt, höchstens einmal je Minute geschrieben.
		if ( empty( $a['used'] ) || time() - $a['used'] >= MINUTE_IN_SECONDS ) {
			$a['used'] = time();
			update_option( self::OPT, $a, false );
		}
		return (int) $a['user'];
	}

	public static function info() {
		$a = get_option( self::OPT );
		return is_array( $a ) && time() <= $a['expires'] ? $a : null;
	}
}
