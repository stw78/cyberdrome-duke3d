<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Settings page: Inställningar for the game, status of engine and game files.
 */
class CyberDuke_Admin {

	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_init', array( __CLASS__, 'register' ) );
	}

	public static function menu() {
		add_menu_page( 'Duke Nukem 3D', 'Duke Nukem 3D', 'manage_options', 'cyberduke', array( __CLASS__, 'page' ), 'dashicons-games', 59 );
	}

	public static function register() {
		register_setting( 'cyberduke', CyberDuke_Settings::OPTION, array(
			'type'              => 'array',
			'sanitize_callback' => array( 'CyberDuke_Settings', 'sanitize' ),
			'default'           => CyberDuke_Settings::defaults(),
		) );
	}

	private static function check( $field, $label, $s ) {
		echo '<label><input type="checkbox" name="' . esc_attr( CyberDuke_Settings::OPTION . '[' . $field . ']' ) . '" value="1" ' . checked( ! empty( $s[ $field ] ), true, false ) . '> ' . esc_html( $label ) . '</label><br>';
	}

	private static function num( $field, $s, $min, $max, $suffix = '' ) {
		echo '<input type="number" class="small-text" min="' . (int) $min . '" max="' . (int) $max . '" name="' . esc_attr( CyberDuke_Settings::OPTION . '[' . $field . ']' ) . '" value="' . esc_attr( $s[ $field ] ) . '"> ' . esc_html( $suffix );
	}

	public static function page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$s       = CyberDuke_Settings::all();
		$sw      = file_exists( CYBERDUKE_DIR . 'shareware/DUKE3D.GRP' );
		$music   = CyberDuke_Frontend::music_config();
		$users   = count( get_users( array( 'meta_key' => CyberDuke_Grps::META_LIST, 'fields' => 'ID' ) ) ); // phpcs:ignore
		$os      = is_plugin_active( 'cyberdrome-os/cyberdrome-os.php' );
		?>
		<div class="wrap">
			<h1>Duke Nukem 3D</h1>
			<p>Lägg shortcoden <code>[cyberduke]</code> på en sida, eller öppna spelet från skrivbordet i Cyberdrome OS.</p>

			<h2>Status</h2>
			<table class="widefat striped" style="max-width:760px">
				<tbody>
				<?php foreach ( CyberDuke_Settings::engines() as $ek => $e ) : ?>
				<tr><td>Spelmotor: <?php echo esc_html( $e['label'] ); ?></td><td><?php
					if ( ! file_exists( CYBERDUKE_DIR . $e['wasm'] ) ) {
						echo '❌ Saknas: ' . esc_html( $e['wasm'] );
					} elseif ( ! empty( $e['hd'] ) && ! CyberDuke_Storage::hrp_available() ) {
						echo '⚠️ HD-texturpaketet saknas i uploads/cyberduke-hrp/';
					} else {
						echo '✅ Installerad';
					}
				?></td></tr>
				<?php endforeach; ?>
				<tr><td>Sharewareversionen (episod 1)</td><td><?php echo $sw ? '✅ Ingår' : '❌ Saknas: shareware/DUKE3D.GRP'; ?></td></tr>
				<tr><td>Musik (General MIDI via Cyberdrome Doom)</td><td><?php echo $music['available'] ? '✅ Används' : ( $s['music'] ? '⚠️ Cyberdrome Doom med ljudbank saknas, spelet går tyst utan musik' : 'Avstängd' ); ?></td></tr>
				<tr><td>Cyberdrome OS</td><td><?php echo $os ? '✅ Spelet finns som app på skrivbordet' : 'Inte aktivt'; ?></td></tr>
				<tr><td>Användare med egna GRP-filer</td><td><?php echo (int) $users; ?></td></tr>
				</tbody>
			</table>

			<form method="post" action="options.php">
				<?php settings_fields( 'cyberduke' ); ?>
				<h2>Inställningar</h2>
				<table class="form-table" role="presentation">
					<tr><th>Spelmotor</th><td>
						<?php foreach ( CyberDuke_Settings::engines() as $ek => $e ) : ?>
							<label><input type="radio" name="<?php echo esc_attr( CyberDuke_Settings::OPTION ); ?>[engine]" value="<?php echo esc_attr( $ek ); ?>" <?php checked( $s['engine'], $ek ); ?>> <?php echo esc_html( $e['label'] ); ?></label><br>
						<?php endforeach; ?>
						<p class="description">Motorn som shortcoden <code>[cyberduke]</code> och skrivbordsikonen använder. En sida kan välja själv med <code>[cyberduke engine="eduke32"]</code> eller <code>[cyberduke engine="chocolate"]</code>.
						HD-motorerna använder Duke Nukem 3D High Resolution Pack (bantat till sharewareepisoden, ca 220 MB). Texturerna laddas ner först när spelet behöver dem, så första starten av en bana tar längre tid. Polymer ger dynamiskt ljus men kräver ett snabbt grafikkort; skuggor är avstängda i webbläsaren.</p>
						<?php self::check( 'os_icons', 'Visa varje motor som en egen ikon på skrivbordet i Cyberdrome OS', $s ); ?>
					</td></tr>
					<tr><th>Spelfiler</th><td>
						<?php self::check( 'shareware_enabled', 'Erbjud sharewareversionen till alla besökare', $s ); ?>
						<?php self::check( 'uploads_enabled', 'Inloggade får ladda upp sin egen DUKE3D.GRP (bara de själva kan spela den)', $s ); ?>
						<p>Största fil: <?php self::num( 'max_upload_mb', $s, 1, 256, 'MB' ); ?> &nbsp; Högst <?php self::num( 'max_grps_per_user', $s, 1, 20, 'filer per användare' ); ?></p>
						<p class="description">Servern tillåter uppladdningar på upp till <?php echo esc_html( size_format( wp_max_upload_size() ) ); ?>. Atomic Edition är ungefär 44 MB.</p>
					</td></tr>
					<tr><th>Sparade spel</th><td><?php self::check( 'saves_enabled', 'Spara inloggade användares spel och inställningar på servern', $s ); ?></td></tr>
					<tr><th>Ljud</th><td>
						<?php self::check( 'music', 'Spela musiken med Cyberdrome Doom:s General MIDI-ljudbank när den finns', $s ); ?>
						<?php self::check( 'start_muted', 'Starta med ljudet avstängt', $s ); ?>
					</td></tr>
					<tr><th>Mus</th><td>Känslighet <?php self::num( 'mouse_speed', $s, 10, 400, '%' ); ?></td></tr>
					<tr><th>Spelrutan</th><td>
						<p>Rubrik på startskärmen <input type="text" class="regular-text" name="<?php echo esc_attr( CyberDuke_Settings::OPTION ); ?>[player_title]" value="<?php echo esc_attr( $s['player_title'] ); ?>"></p>
						<p>Största bredd <?php self::num( 'player_max_width', $s, 320, 3840, 'px' ); ?></p>
					</td></tr>
				</table>
				<?php submit_button(); ?>
			</form>

			<h2>Licenser</h2>
			<p>Spelmotorerna är <a href="https://voidpoint.io/terminx/eduke32" target="_blank" rel="noopener">EDuke32</a> och <a href="https://github.com/fabiensanglard/chocolate_duke3D" target="_blank" rel="noopener">Chocolate Duke3D</a> (båda GPL-2.0), byggda från 3D Realms källkodsrelease av Duke Nukem 3D och Ken Silvermans Build-motor. Ändringarna för webbläsaren finns i <code>engine/eduke32-web.patch</code> och <code>engine/chocolate-duke3d-web.patch</code>. HD-motorn översätter OpenGL till WebGL med <a href="https://github.com/ptitSeb/gl4es" target="_blank" rel="noopener">gl4es</a> (MIT).
			HD-texturerna kommer från <a href="https://hrp.duke4.net/" target="_blank" rel="noopener">Duke Nukem 3D High Resolution Pack</a>, fritt att sprida för icke-kommersiellt bruk enligt dess licens (hrp_art_license.txt i uploads/cyberduke-hrp/).
			Duke Nukem 3D shareware © 3D Realms får spridas gratis enligt <code>shareware/LICENSE.TXT</code>. Fullversionen ingår inte: användarna laddar upp sin egen.</p>
		</div>
		<?php
	}
}
