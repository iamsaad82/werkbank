<?php
/**
 * Verbinden per Klick: die Zentrale öffnet diese Seite, ein Administrator erlaubt, die Zentrale holt
 * den Schlüssel selbst ab. Er erscheint nie im Browser, in der Adresse oder im Gespräch.
 * Ablauf wie OAuth mit PKCE: Einmal-Code an 127.0.0.1, Tausch nur mit dem Geheimnis der Zentrale.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Werkbank_Connect {
	public static function init() {
		add_action( 'rest_api_init', function () {
			register_rest_route( 'werkbank/v1', '/connect', array( 'methods' => 'POST', 'callback' => array( __CLASS__, 'exchange' ), 'permission_callback' => '__return_true' ) );
		} );
	}

	/** Angaben aus der Adresse, oder null wenn es keine gültige Anfrage ist. */
	public static function request() {
		// phpcs:disable WordPress.Security.NonceVerification -- nur Lesen; erlaubt wird per Formular mit Nonce.
		$port      = isset( $_REQUEST['connect'] ) ? (int) $_REQUEST['connect'] : 0;
		$challenge = isset( $_REQUEST['challenge'] ) ? sanitize_text_field( wp_unslash( $_REQUEST['challenge'] ) ) : '';
		$state     = isset( $_REQUEST['state'] ) ? sanitize_text_field( wp_unslash( $_REQUEST['state'] ) ) : '';
		// phpcs:enable
		if ( $port < 1024 || $port > 65535 || ! preg_match( '/^[0-9a-f]{64}$/', $challenge ) || ! preg_match( '/^[0-9a-f]{32}$/', $state ) ) {
			return null;
		}
		return array( 'connect' => $port, 'challenge' => $challenge, 'state' => $state );
	}

	/** Nach dem Klick auf Erlauben oder Abbrechen: zurück an die Zentrale auf diesem Computer. */
	public static function answer() {
		$r = self::request();
		if ( ! $r || empty( $_POST['werkbank_connect'] ) || ! current_user_can( 'manage_options' ) ) {
			return;
		}
		check_admin_referer( 'werkbank_connect' );
		$back = array( 'state' => $r['state'] );
		if ( 'allow' === $_POST['werkbank_connect'] ) {
			$code = bin2hex( random_bytes( 24 ) );
			set_transient( 'werkbank_code_' . hash( 'sha256', $code ), array(
				'challenge' => $r['challenge'],
				'user'      => get_current_user_id(),
				'days'      => isset( $_POST['days'] ) ? (int) $_POST['days'] : 3,
				'mode'      => isset( $_POST['mode'] ) ? sanitize_key( $_POST['mode'] ) : 'direct',
				'install'   => ! empty( $_POST['install'] ),
			), 5 * MINUTE_IN_SECONDS );
			$back['code'] = $code;
		} else {
			$back['error'] = 'denied';
		}
		// Ziel ist fest der eigene Computer des angemeldeten Menschen, nur der Port ist wählbar.
		wp_redirect( add_query_arg( $back, 'http://127.0.0.1:' . $r['connect'] . '/' ) ); // phpcs:ignore WordPress.Security.SafeRedirect
		exit;
	}

	public static function exchange( WP_REST_Request $req ) {
		$key  = 'werkbank_code_' . hash( 'sha256', (string) $req->get_param( 'code' ) );
		$data = get_transient( $key );
		// Einmal gültig: auch ein falscher Versuch verbraucht den Code.
		if ( ! $data || ! delete_transient( $key ) || ! hash_equals( $data['challenge'], hash( 'sha256', (string) $req->get_param( 'verifier' ) ) ) || ! user_can( $data['user'], 'manage_options' ) ) {
			return new WP_Error( 'werkbank_connect', 'Code ungültig oder abgelaufen.', array( 'status' => 403 ) );
		}
		$res = new WP_REST_Response( array( 'key' => Werkbank_Access::create( $data['user'], $data['days'], $data['mode'], $data['install'] ) ) );
		$res->header( 'Cache-Control', 'no-store' );
		return $res;
	}
}
