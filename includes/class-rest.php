<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * REST API: cyberduke/v1
 */
class CyberDuke_REST {

	const NS = 'cyberduke/v1';

	public static function init() {
		add_action( 'rest_api_init', array( __CLASS__, 'routes' ) );
	}

	public static function routes() {
		register_rest_route( self::NS, '/saves', array(
			array(
				'methods'             => 'GET',
				'callback'            => array( __CLASS__, 'get_saves' ),
				'permission_callback' => array( __CLASS__, 'logged_in' ),
			),
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'post_save' ),
				'permission_callback' => array( __CLASS__, 'logged_in' ),
			),
		) );
		register_rest_route( self::NS, '/select', array(
			'methods'             => 'POST',
			'callback'            => array( __CLASS__, 'post_select' ),
			'permission_callback' => array( __CLASS__, 'logged_in' ),
		) );
		register_rest_route( self::NS, '/grp/(?P<id>[a-f0-9]{12})/(?P<file>duke3d\.grp|game\.con|defs\.con|user\.con|duke\.rts)', array(
			'methods'             => 'GET',
			'callback'            => array( __CLASS__, 'get_grp_file' ),
			'permission_callback' => array( __CLASS__, 'logged_in' ),
		) );
	}

	public static function logged_in() {
		return is_user_logged_in();
	}

	public static function get_saves( WP_REST_Request $req ) {
		if ( ! CyberDuke_Settings::get( 'saves_enabled' ) ) {
			return array( 'saves' => array() );
		}
		$grp = sanitize_key( $req->get_param( 'grp' ) );
		if ( ! $grp ) {
			return new WP_Error( 'cyberduke_args', 'Ange grp.', array( 'status' => 400 ) );
		}
		$out = array();
		foreach ( CyberDuke_Storage::list_saves( get_current_user_id(), $grp ) as $s ) {
			$out[] = array(
				'name' => $s['name'],
				'data' => base64_encode( file_get_contents( $s['path'] ) ), // phpcs:ignore
			);
		}
		return array( 'saves' => $out );
	}

	public static function post_save( WP_REST_Request $req ) {
		if ( ! CyberDuke_Settings::get( 'saves_enabled' ) ) {
			return new WP_Error( 'cyberduke_off', 'Sparade spel är avstängda.', array( 'status' => 403 ) );
		}
		$user_id = get_current_user_id();
		$data    = $req->get_json_params();
		$grp     = isset( $data['grp'] ) ? sanitize_key( $data['grp'] ) : '';
		$name    = CyberDuke_Storage::valid_save_name( isset( $data['name'] ) ? $data['name'] : '' );
		if ( ! $grp || ! CyberDuke_Grps::key_exists_for( $user_id, $grp ) ) {
			return new WP_Error( 'cyberduke_args', 'Okänd spelfil.', array( 'status' => 400 ) );
		}
		if ( ! $name ) {
			return new WP_Error( 'cyberduke_args', 'Ogiltigt filnamn.', array( 'status' => 400 ) );
		}
		$bytes = isset( $data['data'] ) ? base64_decode( (string) $data['data'], true ) : false; // phpcs:ignore
		if ( false === $bytes || strlen( $bytes ) < 16 || strlen( $bytes ) > 4 * 1048576 ) {
			return new WP_Error( 'cyberduke_args', 'Ogiltigt sparat spel.', array( 'status' => 400 ) );
		}
		// File names are limited to the engines' own slots (at most ~110 per game), so this cannot grow without limit.
		file_put_contents( CyberDuke_Storage::save_dir( $user_id, $grp ) . '/' . $name, $bytes ); // phpcs:ignore
		return array( 'ok' => true );
	}

	public static function post_select( WP_REST_Request $req ) {
		$user_id = get_current_user_id();
		$data    = $req->get_json_params();
		$grp     = isset( $data['grp'] ) ? sanitize_key( $data['grp'] ) : '';
		if ( ! $grp || ! CyberDuke_Grps::key_exists_for( $user_id, $grp ) ) {
			return new WP_Error( 'cyberduke_args', 'Okänd spelfil.', array( 'status' => 400 ) );
		}
		update_user_meta( $user_id, CyberDuke_Grps::META_SELECTED, $grp );
		return array( 'ok' => true );
	}

	/** Streams one of the current user's own files. Nobody else can reach it. */
	public static function get_grp_file( WP_REST_Request $req ) {
		$user_id = get_current_user_id();
		$id      = $req->get_param( 'id' );
		$file    = strtoupper( $req->get_param( 'file' ) );
		$grp     = CyberDuke_Grps::user_grp( $user_id, $id );
		$path    = CyberDuke_Grps::user_grp_dir( $user_id, $id ) . '/' . $file;
		if ( ! $grp || ! CyberDuke_Settings::get( 'uploads_enabled' ) || ! file_exists( $path ) ) {
			return new WP_Error( 'cyberduke_404', 'Filen finns inte.', array( 'status' => 404 ) );
		}
		while ( ob_get_level() ) {
			ob_end_clean();
		}
		nocache_headers();
		header( 'Content-Type: application/octet-stream' );
		header( 'Content-Length: ' . filesize( $path ) );
		header( 'Content-Disposition: attachment; filename="' . $file . '"' );
		header( 'X-Content-Type-Options: nosniff' );
		readfile( $path ); // phpcs:ignore
		exit;
	}
}
