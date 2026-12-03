<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Admin page: status, engines and settings for the game, in the plugin's own dark look.
 */
class CyberDuke_Admin {

	const HOOK = 'toplevel_page_cyberduke';

	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_init', array( __CLASS__, 'register' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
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

	public static function assets( $hook ) {
		if ( self::HOOK !== $hook ) {
			return;
		}
		wp_enqueue_style( 'cyberduke-admin-fonts', 'https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=Space+Grotesk:wght@500;700&family=JetBrains+Mono:wght@500&display=swap', array(), null );
		wp_enqueue_style( 'cyberduke-admin', CYBERDUKE_URL . 'assets/admin.css', array(), CYBERDUKE_VERSION );
		wp_enqueue_script( 'cyberduke-admin', CYBERDUKE_URL . 'assets/admin.js', array(), CYBERDUKE_VERSION, true );
	}

	private static function name( $field ) {
		return CyberDuke_Settings::OPTION . '[' . $field . ']';
	}

	/** A setting shown as a row with a switch. */
	private static function toggle( $field, $label, $help, $s ) {
		$id = 'cdk-' . $field;
		?>
		<div class="cdk-row">
			<div class="cdk-row-text">
				<label for="<?php echo esc_attr( $id ); ?>" class="cdk-row-label"><?php echo esc_html( $label ); ?></label>
				<div class="cdk-muted"><?php echo esc_html( $help ); ?></div>
			</div>
			<input type="checkbox" role="switch" class="cdk-switch" id="<?php echo esc_attr( $id ); ?>" name="<?php echo esc_attr( self::name( $field ) ); ?>" value="1" <?php checked( ! empty( $s[ $field ] ) ); ?>>
		</div>
		<?php
	}

	private static function number( $field, $label, $unit, $min, $max, $s ) {
		?>
		<label class="cdk-field"><?php echo esc_html( $label ); ?>
			<input type="number" class="cdk-input" min="<?php echo (int) $min; ?>" max="<?php echo (int) $max; ?>" name="<?php echo esc_attr( self::name( $field ) ); ?>" value="<?php echo esc_attr( $s[ $field ] ); ?>">
			<span class="cdk-muted"><?php echo esc_html( $unit ); ?></span>
		</label>
		<?php
	}

	/** What the HD texture pack on the server holds: bundle count and size. */
	private static function hrp_info() {
		$dir   = CyberDuke_Storage::hrp_dir() . '/bundles';
		$files = is_dir( $dir ) ? glob( $dir . '/*.bin' ) : array();
		$size  = 0;
		foreach ( (array) $files as $f ) {
			$size += (int) filesize( $f );
		}
		return array( 'ok' => CyberDuke_Storage::hrp_available(), 'count' => count( (array) $files ), 'size' => $size );
	}

	private static function engine_info( $key, $e ) {
		$info = array(
			'eduke32'         => array( 'EDuke32 klassisk', 'Originalgrafiken i 8-bit, snabbast', 'SOFTWARE 640×480', 'Alla datorer', 'classic' ),
			'eduke32-hd'      => array( 'EDuke32 HD', 'Polymost med HD-texturer och 3D-modeller', 'WEBGL · HRP', 'Grafikkort, 2 GB minne', 'hd' ),
			'eduke32-polymer' => array( 'EDuke32 Polymer', 'Dynamiskt ljus, utan skuggor i webbläsaren', 'WEBGL 2 · LJUS', 'Snabbt grafikkort', 'polymer' ),
			'chocolate'       => array( 'Chocolate Duke3D', 'Nära DOS-originalet från 1996', 'DOS-TROGEN', 'Alla datorer', 'choc' ),
		);
		$i    = isset( $info[ $key ] ) ? $info[ $key ] : array( $e['label'], '', strtoupper( $key ), '', 'classic' );
		$wasm = CYBERDUKE_DIR . $e['wasm'];
		return array(
			'name'    => $i[0],
			'desc'    => $i[1],
			'tag'     => $i[2],
			'req'     => $i[3],
			'look'    => $i[4],
			'size'    => file_exists( $wasm ) ? size_format( filesize( $wasm ), 1 ) : '',
			'missing' => ! file_exists( $wasm ),
			'nohd'    => ! empty( $e['hd'] ) && ! CyberDuke_Storage::hrp_available(),
		);
	}

	public static function page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$s       = CyberDuke_Settings::all();
		$engines = CyberDuke_Settings::engines();
		$icons   = CyberDuke_Settings::icon_engines();
		$sw      = file_exists( CYBERDUKE_DIR . 'shareware/DUKE3D.GRP' );
		$music   = CyberDuke_Frontend::music_config();
		$users   = count( get_users( array( 'meta_key' => CyberDuke_Grps::META_LIST, 'fields' => 'ID' ) ) ); // phpcs:ignore
		$os      = function_exists( 'is_plugin_active' ) && is_plugin_active( 'cyberdrome-os/cyberdrome-os.php' );
		$hrp     = self::hrp_info();
		$def     = isset( $engines[ $s['engine'] ] ) ? $engines[ $s['engine'] ] : $engines['eduke32'];
		$play    = $os ? home_url( '/?cdos_app=cyberdrome-duke3d' ) : '';
		$saved   = isset( $_GET['settings-updated'] ); // phpcs:ignore WordPress.Security.NonceVerification
		$all_ok  = ! file_exists( CYBERDUKE_DIR . $def['wasm'] ) ? false : true;
		?>
		<div class="cdk-admin">
		<form method="post" action="options.php">
			<?php settings_fields( 'cyberduke' ); ?>

			<header class="cdk-top">
				<div class="cdk-top-in">
					<div class="cdk-brand">
						<div class="cdk-logo" aria-hidden="true"><svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="9"/><path d="M12 3v6M12 15v6M3 12h6M15 12h6"/></svg></div>
						<div>
							<h1 class="cdk-h1">Duke Nukem 3D</h1>
							<div class="cdk-muted">Cyberdrome · plugin <?php echo esc_html( CYBERDUKE_VERSION ); ?></div>
						</div>
					</div>
					<nav class="cdk-nav" aria-label="Avsnitt">
						<a href="#cdk-overview">Översikt</a>
						<a href="#cdk-engines">Motorer</a>
						<a href="#cdk-settings">Inställningar</a>
						<a href="#cdk-status">Status</a>
						<a href="#cdk-licenses">Licenser</a>
					</nav>
					<div class="cdk-actions">
						<?php if ( $play ) : ?>
							<a class="cdk-btn cdk-btn-ghost" href="<?php echo esc_url( $play ); ?>" target="_blank" rel="noopener"><svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linejoin="round" aria-hidden="true"><path d="M5 3l14 9-14 9V3z"/></svg>Testa spelet</a>
						<?php endif; ?>
						<button type="submit" class="cdk-btn cdk-btn-primary">Spara ändringar</button>
					</div>
				</div>
			</header>

			<main class="cdk-main">
				<?php if ( $saved ) : ?>
					<div class="cdk-notice" role="status">Inställningarna är sparade.</div>
				<?php endif; ?>

				<section id="cdk-overview" class="cdk-stats" aria-label="Översikt">
					<div class="cdk-card cdk-stat">
						<div class="cdk-eyebrow">Standardmotor</div>
						<div class="cdk-stat-val"><?php echo esc_html( $def['short'] ); ?></div>
						<div class="<?php echo $all_ok ? 'cdk-ok' : 'cdk-bad'; ?>"><?php echo $all_ok ? '● Installerad' : '● Motorfilen saknas'; ?></div>
					</div>
					<div class="cdk-card cdk-stat">
						<div class="cdk-eyebrow">HD-texturpaket</div>
						<div class="cdk-stat-val"><?php echo $hrp['ok'] ? esc_html( size_format( $hrp['size'], 0 ) ) : 'Saknas'; ?></div>
						<div class="cdk-muted"><?php echo $hrp['ok'] ? esc_html( $hrp['count'] . ' paket · episod 1' ) : 'HD-motorerna är dolda'; ?></div>
					</div>
					<div class="cdk-card cdk-stat">
						<div class="cdk-eyebrow">Egna fullversioner</div>
						<div class="cdk-stat-val"><?php echo (int) $users; ?></div>
						<div class="cdk-muted">användare med egen DUKE3D.GRP</div>
					</div>
					<div class="cdk-card cdk-stat">
						<div class="cdk-eyebrow">Musik</div>
						<div class="cdk-stat-val"><?php echo $music['available'] ? 'Roland GS' : 'AdLib'; ?></div>
						<div class="cdk-muted"><?php echo $music['available'] ? 'GeneralUser GS-ljudbanken' : ( $s['music'] ? 'Ljudbanken från Cyberdrome Doom saknas' : 'Roland GS-musiken är avstängd' ); ?></div>
					</div>
				</section>

				<section id="cdk-engines" class="cdk-section" aria-labelledby="cdk-h-engines">
					<h2 id="cdk-h-engines" class="cdk-h2">Spelmotorer</h2>
					<p class="cdk-muted cdk-lead">Välj vilken motor skrivbordsikonen och <code>[cyberduke]</code> startar. En sida kan välja själv med <code>[cyberduke engine="eduke32-hd"]</code>. Övriga motorer kan få en egen ikon på skrivbordet i Cyberdrome OS.</p>
					<div class="cdk-engines">
						<?php foreach ( $engines as $key => $e ) :
							$i      = self::engine_info( $key, $e );
							$is_def = $s['engine'] === $key;
							?>
							<div class="cdk-card cdk-engine<?php echo $is_def ? ' is-default' : ''; ?>" data-engine="<?php echo esc_attr( $key ); ?>">
								<div class="cdk-engine-art cdk-art-<?php echo esc_attr( $i['look'] ); ?>"><span><?php echo esc_html( $i['tag'] ); ?></span></div>
								<div class="cdk-engine-head">
									<div>
										<div class="cdk-engine-name"><?php echo esc_html( $i['name'] ); ?></div>
										<div class="cdk-muted"><?php echo esc_html( $i['desc'] ); ?></div>
									</div>
									<span class="cdk-badge">Standard</span>
								</div>
								<div class="cdk-pills">
									<?php if ( $i['req'] ) : ?><span class="cdk-pill"><?php echo esc_html( $i['req'] ); ?></span><?php endif; ?>
									<?php if ( $i['size'] ) : ?><span class="cdk-pill"><?php echo esc_html( $i['size'] ); ?></span><?php endif; ?>
									<?php if ( $i['missing'] ) : ?><span class="cdk-pill cdk-pill-bad">Motorfilen saknas</span><?php elseif ( $i['nohd'] ) : ?><span class="cdk-pill cdk-pill-warn">HD-paketet saknas</span><?php endif; ?>
								</div>
								<div class="cdk-engine-btns">
									<label class="cdk-choice">
										<input type="radio" name="<?php echo esc_attr( self::name( 'engine' ) ); ?>" value="<?php echo esc_attr( $key ); ?>" <?php checked( $is_def ); ?>>
										<span class="cdk-choice-on">Vald</span><span class="cdk-choice-off">Gör till standard</span>
									</label>
									<label class="cdk-choice cdk-icon-choice">
										<input type="checkbox" name="<?php echo esc_attr( self::name( 'icon_engines' ) ); ?>[]" value="<?php echo esc_attr( $key ); ?>" <?php checked( in_array( $key, $icons, true ) ); ?>>
										<span class="cdk-choice-on">Egen ikon: på</span><span class="cdk-choice-off">Egen ikon: av</span><span class="cdk-choice-main">Huvudikon</span>
									</label>
								</div>
							</div>
						<?php endforeach; ?>
					</div>
				</section>

				<div class="cdk-split">
					<section id="cdk-settings" class="cdk-card cdk-panel cdk-grow" aria-labelledby="cdk-h-settings">
						<h2 id="cdk-h-settings" class="cdk-h2">Inställningar</h2>
						<?php
						self::toggle( 'shareware_enabled', 'Sharewareversionen för alla', 'Episod 1 är fri att spela för besökare.', $s );
						self::toggle( 'uploads_enabled', 'Egna fullversioner', 'Inloggade laddar upp sin DUKE3D.GRP, och bara de själva kan spela den.', $s );
						self::toggle( 'saves_enabled', 'Spara på servern', 'Inloggades sparade spel och inställningar följer med mellan datorer.', $s );
						self::toggle( 'music', 'Roland GS-musik', 'Musiken spelas med Cyberdrome Doom:s GeneralUser GS-ljudbank. Utan den låter den som ett AdLib-kort.', $s );
						self::toggle( 'start_muted', 'Starta utan ljud', 'Spelet börjar tyst tills spelaren slår på ljudet.', $s );
						?>
						<div class="cdk-fields">
							<label class="cdk-field">Muskänslighet
								<input type="range" class="cdk-range" min="10" max="400" step="5" name="<?php echo esc_attr( self::name( 'mouse_speed' ) ); ?>" value="<?php echo esc_attr( $s['mouse_speed'] ); ?>" data-out="cdk-mouse-out">
								<output id="cdk-mouse-out" class="cdk-muted"><?php echo (int) $s['mouse_speed']; ?> %</output>
							</label>
							<?php
							self::number( 'max_upload_mb', 'Största uppladdning', 'MB per fil (servern tillåter ' . size_format( wp_max_upload_size() ) . ')', 1, 256, $s );
							self::number( 'max_grps_per_user', 'Filer per användare', 'egna GRP-filer', 1, 20, $s );
							self::number( 'player_max_width', 'Spelrutans största bredd', 'px, på vanliga sidor', 320, 3840, $s );
							?>
						</div>
					</section>

					<aside class="cdk-side">
						<section id="cdk-status" class="cdk-card cdk-panel" aria-labelledby="cdk-h-status">
							<h2 id="cdk-h-status" class="cdk-h3">Systemstatus</h2>
							<?php
							$rows = array();
							foreach ( $engines as $key => $e ) {
								$i      = self::engine_info( $key, $e );
								$rows[] = array( $e['short'], $i['missing'] ? array( 'bad', 'Saknas' ) : ( $i['nohd'] ? array( 'warn', 'HD-paket saknas' ) : array( 'ok', 'Installerad' ) ) );
							}
							$rows[] = array( 'HD-texturpaket', $hrp['ok'] ? array( 'ok', $hrp['count'] . ' paket' ) : array( 'warn', 'Saknas' ) );
							$rows[] = array( 'Shareware (episod 1)', $sw ? array( 'ok', 'Ingår' ) : array( 'bad', 'Saknas' ) );
							$rows[] = array( 'Ljudbank', $music['available'] ? array( 'ok', 'Hittad' ) : array( 'warn', $s['music'] ? 'Saknas' : 'Avstängd' ) );
							$rows[] = array( 'Cyberdrome OS', $os ? array( 'ok', 'Aktiv' ) : array( 'muted', 'Inte aktivt' ) );
							foreach ( $rows as $r ) :
								?>
								<div class="cdk-status-row"><span><?php echo esc_html( $r[0] ); ?></span><span class="cdk-<?php echo esc_attr( $r[1][0] ); ?>"><?php echo esc_html( $r[1][1] ); ?></span></div>
							<?php endforeach; ?>
						</section>

						<section class="cdk-card cdk-panel" aria-labelledby="cdk-h-look">
							<h2 id="cdk-h-look" class="cdk-h3">Startskärmen</h2>
							<label class="cdk-field">Rubrik
								<input type="text" class="cdk-input" id="cdk-title" name="<?php echo esc_attr( self::name( 'player_title' ) ); ?>" value="<?php echo esc_attr( $s['player_title'] ); ?>">
							</label>
							<div class="cdk-preview" aria-hidden="true">
								<span class="cdk-preview-title" id="cdk-title-out"><?php echo esc_html( $s['player_title'] ); ?></span>
								<span class="cdk-preview-btn">STARTA SPELET</span>
							</div>
						</section>
					</aside>
				</div>

				<details id="cdk-licenses" class="cdk-card cdk-licenses">
					<summary>Licenser och källkod</summary>
					<p>Spelmotorerna är <a href="https://voidpoint.io/terminx/eduke32" target="_blank" rel="noopener">EDuke32</a> och <a href="https://github.com/fabiensanglard/chocolate_duke3D" target="_blank" rel="noopener">Chocolate Duke3D</a> (båda GPL-2.0), byggda från 3D Realms källkodsrelease av Duke Nukem 3D och Ken Silvermans Build-motor. Ändringarna för webbläsaren finns i <code>engine/eduke32-web.patch</code> och <code>engine/chocolate-duke3d-web.patch</code>. HD-motorn översätter OpenGL till WebGL med <a href="https://github.com/ptitSeb/gl4es" target="_blank" rel="noopener">gl4es</a> (MIT).</p>
					<p>HD-texturerna kommer från <a href="https://hrp.duke4.net/" target="_blank" rel="noopener">Duke Nukem 3D High Resolution Pack</a>, fritt att sprida för icke-kommersiellt bruk enligt dess licens (hrp_art_license.txt i uploads/cyberduke-hrp/). Musiken spelas med ljudbanken GeneralUser GS från Cyberdrome Doom.</p>
					<p>Duke Nukem 3D shareware © 3D Realms får spridas gratis enligt <code>shareware/LICENSE.TXT</code>. Fullversionen ingår inte: användarna laddar upp sin egen.</p>
				</details>
			</main>
		</form>
		</div>
		<?php
	}
}
