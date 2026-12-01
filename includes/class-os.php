<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Cyberdrome OS integration. The plugin header lines already make the game an app on the
 * desktop; this filter adds the window size, a pixel icon and a description.
 */
class CyberDuke_OS {

	public static function init() {
		add_filter( 'cyberdrome_os_apps', array( __CLASS__, 'app' ) );
	}

	public static function app( $apps ) {
		$app = array(
			'id'        => 'cyberdrome-duke3d',
			'title'     => 'Duke Nukem 3D',
			'icon'      => CYBERDUKE_URL . 'assets/duke-icon.svg?ver=' . CYBERDUKE_VERSION,
			'type'      => 'shortcode',
			'shortcode' => '[cyberduke]',
			'access'    => 'all',
			'exit'      => 'none',
			'width'     => 680,
			'height'    => 540,
			'desc'      => 'Spela Duke Nukem 3D. Inloggade kan spara spel på servern och spela sin egen fullversion.',
			'source'    => plugin_basename( CYBERDUKE_FILE ),
		);
		$apps['cyberdrome-duke3d'] = isset( $apps['cyberdrome-duke3d'] ) ? array_merge( $apps['cyberdrome-duke3d'], $app ) : $app;
		return $apps;
	}
}
