<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Plugin settings, stored in the option `cyberduke_settings`.
 */
class CyberDuke_Settings {

	const OPTION = 'cyberduke_settings';

	public static function defaults() {
		return array(
			'engine'            => 'eduke32',
			'os_icons'          => 0,
			'shareware_enabled' => 1,
			'uploads_enabled'   => 1,
			'max_upload_mb'     => 64,
			'max_grps_per_user' => 3,
			'saves_enabled'     => 1,
			'music'             => 1,
			'start_muted'       => 0,
			'mouse_speed'       => 100,
			'player_title'      => 'DUKE NUKEM 3D',
			'player_max_width'  => 960,
		);
	}

	/**
	 * The game engines the plugin ships. Each one can be the default, or get its own desktop icon.
	 * EDuke32 is a modern port of the original code; Chocolate Duke3D stays close to the 1996 DOS game.
	 */
	public static function engines() {
		return array(
			'eduke32'   => array(
				'label' => 'EDuke32 (klassisk grafik)',
				'short' => 'EDuke32',
				'js'    => 'engine/eduke32.js',
				'wasm'  => 'engine/eduke32.wasm',
			),
			'chocolate' => array(
				'label' => 'Chocolate Duke3D (som DOS-originalet)',
				'short' => 'Original',
				'js'    => 'engine/duke3d-engine.js',
				'wasm'  => 'engine/duke3d-engine.wasm',
			),
		);
	}

	/** A valid engine key; falls back to the admin's choice. */
	public static function engine( $key = '' ) {
		$key = sanitize_key( (string) $key );
		return isset( self::engines()[ $key ] ) ? $key : self::get( 'engine' );
	}

	public static function all() {
		$saved = get_option( self::OPTION, array() );
		return array_merge( self::defaults(), is_array( $saved ) ? $saved : array() );
	}

	public static function get( $key ) {
		$all = self::all();
		return isset( $all[ $key ] ) ? $all[ $key ] : null;
	}

	public static function sanitize( $in ) {
		$d   = self::defaults();
		$out = array();
		$eng           = isset( $in['engine'] ) ? sanitize_key( (string) $in['engine'] ) : '';
		$out['engine'] = isset( self::engines()[ $eng ] ) ? $eng : $d['engine'];
		foreach ( array( 'os_icons', 'shareware_enabled', 'uploads_enabled', 'saves_enabled', 'music', 'start_muted' ) as $k ) {
			$out[ $k ] = empty( $in[ $k ] ) ? 0 : 1;
		}
		$out['max_upload_mb']     = min( 256, max( 1, absint( isset( $in['max_upload_mb'] ) ? $in['max_upload_mb'] : $d['max_upload_mb'] ) ) );
		$out['max_grps_per_user'] = min( 20, max( 1, absint( isset( $in['max_grps_per_user'] ) ? $in['max_grps_per_user'] : $d['max_grps_per_user'] ) ) );
		$out['mouse_speed']       = min( 400, max( 10, absint( isset( $in['mouse_speed'] ) ? $in['mouse_speed'] : $d['mouse_speed'] ) ) );
		$out['player_max_width']  = min( 3840, max( 320, absint( isset( $in['player_max_width'] ) ? $in['player_max_width'] : $d['player_max_width'] ) ) );
		$out['player_title']      = sanitize_text_field( isset( $in['player_title'] ) ? $in['player_title'] : $d['player_title'] );
		return $out;
	}
}
