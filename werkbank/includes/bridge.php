<?php
/** An Bestehendes andocken: WordPress-Abilities (ab 6.9) und lesende REST-Routen der Plugins. */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Werkbank_Bridge {
	/** Personenbezogenes und Zugänge bleiben außen vor. */
	const PRIVATE_DATA = '#(user|comment|order|customer|subscriber|entries|entry|submission|inbound|application-password|werkbank|/settings)#i';

	private static function flags( $ability ) {
		$meta = $ability->get_meta();
		return isset( $meta['annotations'] ) ? (array) $meta['annotations'] : array();
	}

	public static function abilities( $search ) {
		if ( ! function_exists( 'wp_get_abilities' ) ) {
			throw new Exception( 'Abilities gibt es ab WordPress 6.9.' );
		}
		$out = array();
		foreach ( wp_get_abilities() as $a ) {
			if ( $search && false === stripos( $a->get_name() . ' ' . $a->get_label() . ' ' . $a->get_description(), $search ) ) {
				continue;
			}
			$f     = self::flags( $a );
			$out[] = array( 'name' => $a->get_name(), 'description' => $a->get_description(), 'input_schema' => $a->get_input_schema(), 'readonly' => ! empty( $f['readonly'] ), 'destructive' => ! empty( $f['destructive'] ) );
		}
		return $out;
	}

	public static function run( $name, $input ) {
		$a = function_exists( 'wp_get_ability' ) ? wp_get_ability( $name ) : null;
		if ( ! $a ) {
			throw new Exception( 'Ability nicht gefunden.' );
		}
		$f = self::flags( $a );
		// mcp-adapter/execute-ability würde die Sperren umgehen.
		if ( preg_match( self::PRIVATE_DATA, $name ) || 0 === strpos( $name, 'mcp-adapter/' ) ) {
			throw new Exception( 'Diese Ability ist über die Werkbank gesperrt (personenbezogen oder Umweg).' );
		}
		if ( ! empty( $f['destructive'] ) && 'review' === Werkbank_Access::mode() ) {
			throw new Exception( 'Mit Freigabe sind löschende Abilities gesperrt.' );
		}
		$result = $a->execute( $input );
		if ( is_wp_error( $result ) ) {
			throw new Exception( $result->get_error_message() );
		}
		if ( empty( $f['readonly'] ) ) {
			Werkbank_Journal::add( 'external', $name, null, 'Ability ausgeführt: ' . $name . ' (ohne undo)' );
		}
		return array( 'result' => Werkbank_Tools::mask( $result ) );
	}

	public static function rest_get( $route, $params ) {
		$server = rest_get_server();
		if ( '' === $route ) {
			return array( 'namespaces' => $server->get_namespaces(), 'hint' => 'route angeben, z. B. /elementor/v1; ein Namensraum listet seine Routen.' );
		}
		$route = '/' . trim( $route, '/' );
		if ( preg_match( self::PRIVATE_DATA, $route ) ) {
			throw new Exception( 'Diese Route ist gesperrt.' );
		}
		unset( $params['_embed'], $params['_method'] );
		$req = new WP_REST_Request( 'GET', $route );
		$req->set_query_params( $params );
		$res = rest_do_request( $req );
		if ( $res->is_error() ) {
			throw new Exception( $res->as_error()->get_error_message() );
		}
		$data = $server->response_to_data( $res, false );
		if ( isset( $data['routes'] ) ) {
			return array_keys( $data['routes'] );
		}
		if ( strlen( (string) wp_json_encode( $data ) ) > 200000 ) {
			throw new Exception( 'Antwort zu groß. Mit params eingrenzen (per_page, search).' );
		}
		return Werkbank_Tools::mask( $data );
	}
}
