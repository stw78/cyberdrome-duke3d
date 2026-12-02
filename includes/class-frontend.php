<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Shortcode [cyberduke]: the game.
 *
 * Attributes: grp="shareware|u<id>" (start with this game), engine="eduke32|chocolate" (default: the admin's choice),
 * lock="1" (hide the game picker),
 * title="…" (text on the start screen), width="960" (max width in pixels).
 */
class CyberDuke_Frontend {

	private static $config_printed = false;

	public static function init() {
		add_shortcode( 'cyberduke', array( __CLASS__, 'game' ) );
		add_shortcode( 'cyberdrome_duke3d', array( __CLASS__, 'game' ) );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'register' ) );
	}

	public static function register() {
		wp_register_style( 'cyberduke', CYBERDUKE_URL . 'assets/cyberduke.css', array(), CYBERDUKE_VERSION );
		wp_register_script( 'cyberduke', CYBERDUKE_URL . 'assets/cyberduke.js', array(), CYBERDUKE_VERSION, true );
	}

	/** General MIDI music: uses the SoundFont synth that ships with Cyberdrome Doom, when it is installed. */
	public static function music_config() {
		$on = (bool) CyberDuke_Settings::get( 'music' );
		if ( $on && class_exists( 'CyberDoom_Assets' ) && defined( 'CYBERDOOM_URL' ) && CyberDoom_Assets::bank_exists() ) {
			return array(
				'available'   => true,
				'gsJs'        => CYBERDOOM_URL . 'assets/cyberdoom-gs.js?ver=' . CYBERDOOM_VERSION,
				'processorJs' => CYBERDOOM_URL . 'assets/spessasynth_processor.min.js?ver=' . CYBERDOOM_VERSION,
				'bankUrl'     => CyberDoom_Assets::bank_url(),
			);
		}
		return array( 'available' => false );
	}

	public static function client_config() {
		$user_id = get_current_user_id();
		$s       = CyberDuke_Settings::all();
		$note    = '';
		if ( ! $user_id ) {
			$note = '<a href="' . esc_url( wp_login_url( get_permalink() ) ) . '" target="_top">Logga in</a> för att spara spel på servern och spela din egen fullversion.';
		} elseif ( $s['uploads_enabled'] && ! CyberDuke_Grps::user_grps( $user_id ) ) {
			$note = 'Har du fullversionen? <a href="' . esc_url( admin_url( 'profile.php#cyberduke' ) ) . '" target="_top">Ladda upp din DUKE3D.GRP i profilen.</a>';
		}
		$engines = array();
		foreach ( CyberDuke_Settings::usable_engines() as $key => $e ) {
			$engines[ $key ] = array(
				'js'      => CYBERDUKE_URL . $e['js'] . '?ver=' . CYBERDUKE_VERSION,
				'wasm'    => CYBERDUKE_URL . $e['wasm'] . '?ver=' . CYBERDUKE_VERSION,
				'factory' => $e['factory'],
				'hd'      => ! empty( $e['hd'] ),
				'polymer' => ! empty( $e['polymer'] ),
			);
		}
		$hrp = null;
		if ( CyberDuke_Storage::hrp_available() ) { // manifest.json + bundles/bundles.json
			$hrp = array(
				'base'     => CyberDuke_Storage::hrp_url(),
				'manifest' => CyberDuke_Storage::hrp_url() . 'manifest.json?ver=' . filemtime( CyberDuke_Storage::hrp_dir() . '/manifest.json' ),
				'bundles'  => CyberDuke_Storage::hrp_url() . 'bundles/bundles.json?ver=' . ( file_exists( CyberDuke_Storage::hrp_dir() . '/bundles/bundles.json' ) ? filemtime( CyberDuke_Storage::hrp_dir() . '/bundles/bundles.json' ) : 0 ),
			);
		}
		return array(
			'engines'     => $engines,
			'engine'      => CyberDuke_Settings::engine(),
			'hrp'         => $hrp,
			'restUrl'     => esc_url_raw( rest_url( CyberDuke_REST::NS . '/' ) ),
			'nonce'       => $user_id ? wp_create_nonce( 'wp_rest' ) : '',
			'loggedIn'    => (bool) $user_id,
			'grps'        => CyberDuke_Grps::available_for( $user_id ),
			'selectedGrp' => CyberDuke_Grps::selected_for( $user_id ),
			'profileUrl'  => $user_id ? admin_url( 'profile.php#cyberduke' ) : wp_login_url( get_permalink() ),
			'note'        => $note,
			'settings'    => array(
				'saves'      => (bool) $s['saves_enabled'],
				'startMuted' => (bool) $s['start_muted'],
				'mouseSpeed' => (int) $s['mouse_speed'],
			),
			'music'       => self::music_config(),
		);
	}

	public static function game( $atts ) {
		$atts = shortcode_atts( array(
			'grp'    => '',
			'engine' => '',
			'lock'   => '0',
			'title' => CyberDuke_Settings::get( 'player_title' ),
			'width' => CyberDuke_Settings::get( 'player_max_width' ),
		), $atts, 'cyberduke' );

		wp_enqueue_style( 'cyberduke' );
		wp_enqueue_script( 'cyberduke' );
		if ( ! self::$config_printed ) {
			wp_add_inline_script( 'cyberduke', 'window.CyberDuke = ' . wp_json_encode( self::client_config() ) . ';', 'before' );
			self::$config_printed = true;
		}

		$opts  = array(
			'grp'    => sanitize_key( $atts['grp'] ),
			'engine' => CyberDuke_Settings::engine( $atts['engine'] ),
			'lock'  => in_array( strtolower( (string) $atts['lock'] ), array( '1', 'true', 'yes', 'ja' ), true ),
			'title' => sanitize_text_field( $atts['title'] ),
		);
		$width = max( 320, absint( $atts['width'] ) );

		return '<div class="cyberduke-wrap" style="max-width:' . (int) $width . 'px">'
			. '<div class="cyberduke" data-cyberduke="' . esc_attr( wp_json_encode( $opts ) ) . '">'
			. '<noscript>Duke Nukem 3D kräver JavaScript.</noscript>'
			. '<div class="cyberduke-screen"><div class="cyberduke-overlay"><div class="cyberduke-title">' . esc_html( $opts['title'] ) . '</div><div class="cyberduke-message">Laddar…</div></div></div>'
			. '</div>'
			. '<details class="cyberduke-help"><summary>Kontroller</summary>'
			. '<p>Klicka i bilden för att styra med musen (Esc släpper musen). W/A/S/D: gå och sidsteg, musen: sikta och titta upp/ner. '
			. 'Vänster musknapp: skjut. Höger musknapp eller Q: spark. E: öppna/använd. Mellanslag: hoppa, C: ducka. '
			. 'Mushjul eller 1–0: byt vapen. Piltangenterna fungerar också. F2: spara, F3: ladda, Esc: meny. '
			. 'Tangenterna kan ändras under Options i spelets meny.</p></details>'
			. '</div>';
	}
}
