<?php
/**
 * Plugin Name:       Cyberdrome Duke Nukem 3D
 * Description:       Spela Duke Nukem 3D direkt på sajten med shortcoden [cyberduke]. Sharewareversionen ingår, inloggade användare kan ladda upp sin egen DUKE3D.GRP (fullversionen) som bara de själva kan spela, och sparade spel lagras på servern.
 * Version:           1.2.2
 * Requires at least: 6.4
 * Requires PHP:      7.4
 * Author:            Cyberdrome
 * License:           GPL-2.0-or-later
 * Text Domain:       cyberdrome-duke3d
 * Cyberdrome OS Shortcode: [cyberduke]
 * Cyberdrome OS Title:     Duke Nukem 3D
 * Cyberdrome OS Icon:      game
 * Cyberdrome OS Access:    all
 * Cyberdrome OS Exit:      none
 *
 * Spelmotorerna är EDuke32 och Chocolate Duke3D (GPL-2.0, baserade på 3D Realms källkod och Ken Silvermans Build-motor),
 * byggd för webbläsaren med Emscripten. Duke Nukem 3D shareware (episod 1) © 3D Realms, fri att sprida
 * utan kostnad enligt LICENSE.TXT i mappen shareware/.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'CYBERDUKE_VERSION', '1.2.2' );
define( 'CYBERDUKE_FILE', __FILE__ );
define( 'CYBERDUKE_DIR', plugin_dir_path( __FILE__ ) );
define( 'CYBERDUKE_URL', plugin_dir_url( __FILE__ ) );

require_once CYBERDUKE_DIR . 'includes/class-settings.php';
require_once CYBERDUKE_DIR . 'includes/class-storage.php';
require_once CYBERDUKE_DIR . 'includes/class-grps.php';
require_once CYBERDUKE_DIR . 'includes/class-rest.php';
require_once CYBERDUKE_DIR . 'includes/class-frontend.php';
require_once CYBERDUKE_DIR . 'includes/class-profile.php';
require_once CYBERDUKE_DIR . 'includes/class-admin.php';
require_once CYBERDUKE_DIR . 'includes/class-os.php';

register_activation_hook( __FILE__, array( 'CyberDuke_Storage', 'ensure_base' ) );

add_action( 'plugins_loaded', function () {
	CyberDuke_REST::init();
	CyberDuke_Frontend::init();
	CyberDuke_Profile::init();
	CyberDuke_Admin::init();
	CyberDuke_OS::init();
} );

add_filter( 'plugin_action_links_' . plugin_basename( __FILE__ ), function ( $links ) {
	array_unshift( $links, '<a href="' . esc_url( admin_url( 'admin.php?page=cyberduke' ) ) . '">Inställningar</a>' );
	return $links;
} );
