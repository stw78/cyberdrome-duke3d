<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * "Duke Nukem 3D" section on the user's own profile page: upload DUKE3D.GRP, choose game,
 * manage saved games. Files are only ever visible to their owner.
 */
class CyberDuke_Profile {

	public static function init() {
		add_action( 'show_user_profile', array( __CLASS__, 'section' ) );
		add_action( 'personal_options_update', array( __CLASS__, 'save' ) );
		add_action( 'user_edit_form_tag', array( __CLASS__, 'form_tag' ) );
		add_action( 'admin_notices', array( __CLASS__, 'notices' ) );
		add_action( 'delete_user', array( __CLASS__, 'delete_user_files' ) );
	}

	public static function form_tag() {
		echo ' enctype="multipart/form-data"';
	}

	private static $errors = array();

	public static function section( $user ) {
		$uid      = $user->ID;
		$s        = CyberDuke_Settings::all();
		$grps     = CyberDuke_Grps::user_grps( $uid );
		$avail    = CyberDuke_Grps::available_for( $uid );
		$selected = CyberDuke_Grps::selected_for( $uid );
		$saves    = CyberDuke_Storage::list_saves( $uid );
		wp_nonce_field( 'cyberduke_profile', 'cyberduke_nonce' );
		?>
		<h2 id="cyberduke">Duke Nukem 3D</h2>
		<table class="form-table" role="presentation">
			<?php if ( $avail ) : ?>
			<tr>
				<th><label for="cyberduke_selected">Spela med</label></th>
				<td><select name="cyberduke_selected" id="cyberduke_selected">
					<?php foreach ( $avail as $row ) : ?>
						<option value="<?php echo esc_attr( $row['key'] ); ?>" <?php selected( $row['key'], $selected ); ?>><?php echo esc_html( $row['label'] ); ?></option>
					<?php endforeach; ?>
				</select>
				<p class="description">Det här spelet startar när du öppnar Duke Nukem 3D.</p></td>
			</tr>
			<?php endif; ?>

			<?php if ( $s['uploads_enabled'] ) : ?>
			<tr>
				<th>Dina spelfiler</th>
				<td>
					<?php if ( ! $grps ) : ?>
						<p>Du har inte laddat upp någon egen spelfil ännu.</p>
					<?php else : ?>
						<table class="widefat striped" style="max-width:760px">
							<thead><tr><th>Namn</th><th>Version</th><th>Storlek</th><th>Extrafiler</th><th>Ta bort</th></tr></thead>
							<tbody>
							<?php foreach ( $grps as $id => $g ) :
								$dir    = CyberDuke_Grps::user_grp_dir( $uid, $id );
								$extras = array();
								foreach ( CyberDuke_Grps::EXTRAS as $x ) {
									if ( file_exists( $dir . '/' . $x ) ) {
										$extras[] = $x;
									}
								}
								?>
								<tr>
									<td><?php echo esc_html( $g['name'] ); ?><br><small><?php echo esc_html( $g['original'] ); ?></small></td>
									<td><?php echo esc_html( $g['version'] ); ?> (<?php echo (int) $g['maps']; ?> banor)
										<?php if ( empty( $g['has_con'] ) && ! in_array( 'GAME.CON', $extras, true ) ) : ?>
											<br><strong style="color:#b32d2e">GAME.CON saknas: ladda upp GAME.CON, DEFS.CON och USER.CON från din spelmapp.</strong>
										<?php endif; ?></td>
									<td><?php echo esc_html( size_format( $g['size'] ) ); ?></td>
									<td><?php echo $extras ? esc_html( implode( ', ', $extras ) ) : '–'; ?><br>
										<input type="file" name="cyberduke_extra_<?php echo esc_attr( $id ); ?>[]" multiple accept=".con,.rts,.CON,.RTS"></td>
									<td><label><input type="checkbox" name="cyberduke_delete[]" value="<?php echo esc_attr( $id ); ?>"> Ta bort</label></td>
								</tr>
							<?php endforeach; ?>
							</tbody>
						</table>
					<?php endif; ?>
					<?php if ( count( $grps ) < (int) $s['max_grps_per_user'] ) : ?>
						<p style="margin-top:1em"><label for="cyberduke_upload"><strong>Ladda upp DUKE3D.GRP</strong> (fullversion 1.3D eller Atomic Edition, högst <?php echo (int) $s['max_upload_mb']; ?> MB)</label><br>
						<input type="file" name="cyberduke_upload" id="cyberduke_upload" accept=".grp,.GRP"></p>
						<p><label for="cyberduke_label">Namn (valfritt)</label><br>
						<input type="text" class="regular-text" name="cyberduke_label" id="cyberduke_label" placeholder="Duke Nukem 3D Atomic"></p>
						<p><label for="cyberduke_upload_extras">CON-filer (bara om din GRP saknar dem)</label><br>
						<input type="file" name="cyberduke_upload_extras[]" id="cyberduke_upload_extras" multiple accept=".con,.rts,.CON,.RTS"></p>
					<?php endif; ?>
					<p class="description">Filerna sparas privat på servern. Bara du kan spela dem, ingen annan kan ladda ner dem.</p>
				</td>
			</tr>
			<?php endif; ?>

			<?php if ( $s['saves_enabled'] ) : ?>
			<tr>
				<th>Sparade spel</th>
				<td>
					<?php if ( ! $saves ) : ?>
						<p>Inga sparade spel ännu. Tryck F2 i spelet för att spara.</p>
					<?php else : ?>
						<table class="widefat striped" style="max-width:560px">
							<thead><tr><th>Spel</th><th>Fil</th><th>Sparad</th><th>Ta bort</th></tr></thead>
							<tbody>
							<?php foreach ( $saves as $sv ) : ?>
								<tr>
									<td><?php echo esc_html( self::grp_label( $uid, $sv['grp'] ) ); ?></td>
									<td><?php echo esc_html( self::save_label( $sv['name'] ) ); ?></td>
									<td><?php echo esc_html( wp_date( 'Y-m-d H:i', $sv['modified'] ) ); ?></td>
									<td><label><input type="checkbox" name="cyberduke_delete_save[]" value="<?php echo esc_attr( $sv['grp'] . '/' . $sv['name'] ); ?>"> Ta bort</label></td>
								</tr>
							<?php endforeach; ?>
							</tbody>
						</table>
					<?php endif; ?>
				</td>
			</tr>
			<?php endif; ?>
		</table>
		<?php
	}

	private static function grp_label( $uid, $key ) {
		if ( 'shareware' === $key ) {
			return 'Shareware';
		}
		$g = CyberDuke_Grps::user_grp( $uid, substr( $key, 1 ) );
		return $g ? $g['name'] : $key;
	}

	/** Files arrive as $_FILES[name] or $_FILES[name][] — return a flat list. */
	private static function files( $field ) {
		if ( empty( $_FILES[ $field ] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
			return array();
		}
		$f = $_FILES[ $field ]; // phpcs:ignore
		if ( ! is_array( $f['name'] ) ) {
			return ( UPLOAD_ERR_NO_FILE === $f['error'] ) ? array() : array( $f );
		}
		$out = array();
		foreach ( $f['name'] as $i => $name ) {
			if ( UPLOAD_ERR_NO_FILE === $f['error'][ $i ] ) {
				continue;
			}
			$out[] = array( 'name' => $name, 'tmp_name' => $f['tmp_name'][ $i ], 'error' => $f['error'][ $i ] );
		}
		return $out;
	}

	private static function upload_ok( $f ) {
		if ( UPLOAD_ERR_OK !== $f['error'] ) {
			self::$errors[] = 'Uppladdningen av ' . sanitize_file_name( $f['name'] ) . ' misslyckades (felkod ' . (int) $f['error'] . ').';
			return false;
		}
		if ( ! is_uploaded_file( $f['tmp_name'] ) ) {
			self::$errors[] = 'Ogiltig uppladdning.';
			return false;
		}
		return true;
	}

	/** Human label for a saved file: Chocolate game0-9.sav, EDuke32 save0000-0099.esv, or a settings file. */
	public static function save_label( $name ) {
		if ( preg_match( '/^game([0-9])\.sav$/', $name, $m ) ) {
			return 'Plats ' . ( (int) $m[1] + 1 );
		}
		if ( preg_match( '/^save([0-9]{4})\.esv$/', $name, $m ) ) {
			return 'Plats ' . ( (int) $m[1] + 1 ) . ' (EDuke32)';
		}
		return 'Inställningar (' . $name . ')';
	}

	public static function save( $user_id ) {
		if ( ! isset( $_POST['cyberduke_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['cyberduke_nonce'] ) ), 'cyberduke_profile' ) ) {
			return;
		}
		if ( get_current_user_id() !== (int) $user_id ) {
			return;
		}
		$msgs = array();

		if ( ! empty( $_POST['cyberduke_delete'] ) && is_array( $_POST['cyberduke_delete'] ) ) {
			foreach ( array_map( 'sanitize_key', wp_unslash( $_POST['cyberduke_delete'] ) ) as $id ) {
				if ( CyberDuke_Grps::delete( $user_id, $id ) ) {
					$msgs[] = 'Spelfilen togs bort.';
				}
			}
		}
		if ( ! empty( $_POST['cyberduke_delete_save'] ) && is_array( $_POST['cyberduke_delete_save'] ) ) {
			foreach ( wp_unslash( $_POST['cyberduke_delete_save'] ) as $v ) {
				$parts = explode( '/', (string) $v );
				if ( 2 !== count( $parts ) ) {
					continue;
				}
				$name = CyberDuke_Storage::valid_save_name( $parts[1] );
				$file = CyberDuke_Storage::save_dir( $user_id, $parts[0] ) . '/' . $name;
				if ( $name && file_exists( $file ) ) {
					unlink( $file );
				}
			}
		}

		if ( CyberDuke_Settings::get( 'uploads_enabled' ) ) {
			// Extra CON files for GRPs already uploaded.
			foreach ( array_keys( CyberDuke_Grps::user_grps( $user_id ) ) as $id ) {
				foreach ( self::files( 'cyberduke_extra_' . $id ) as $f ) {
					if ( self::upload_ok( $f ) ) {
						$r = CyberDuke_Grps::add_extra( $user_id, $id, $f['tmp_name'], $f['name'] );
						if ( is_wp_error( $r ) ) {
							self::$errors[] = $r->get_error_message();
						} else {
							$msgs[] = $r . ' lades till.';
						}
					}
				}
			}
			// A new GRP.
			foreach ( self::files( 'cyberduke_upload' ) as $f ) {
				if ( ! self::upload_ok( $f ) ) {
					continue;
				}
				$label = isset( $_POST['cyberduke_label'] ) ? sanitize_text_field( wp_unslash( $_POST['cyberduke_label'] ) ) : '';
				$row   = CyberDuke_Grps::add_upload( $user_id, $f['tmp_name'], $f['name'], $label );
				if ( is_wp_error( $row ) ) {
					self::$errors[] = $row->get_error_message();
					continue;
				}
				$msgs[] = $row['name'] . ' laddades upp.';
				foreach ( self::files( 'cyberduke_upload_extras' ) as $x ) {
					if ( self::upload_ok( $x ) ) {
						$r = CyberDuke_Grps::add_extra( $user_id, $row['id'], $x['tmp_name'], $x['name'] );
						if ( is_wp_error( $r ) ) {
							self::$errors[] = $r->get_error_message();
						} else {
							$msgs[] = $r . ' lades till.';
						}
					}
				}
				update_user_meta( $user_id, CyberDuke_Grps::META_SELECTED, CyberDuke_Grps::user_key( $row['id'] ) );
				$_POST['cyberduke_selected'] = CyberDuke_Grps::user_key( $row['id'] );
			}
		}

		if ( isset( $_POST['cyberduke_selected'] ) ) {
			$sel = sanitize_key( wp_unslash( $_POST['cyberduke_selected'] ) );
			if ( CyberDuke_Grps::key_exists_for( $user_id, $sel ) ) {
				update_user_meta( $user_id, CyberDuke_Grps::META_SELECTED, $sel );
			}
		}

		if ( $msgs || self::$errors ) {
			set_transient( 'cyberduke_msg_' . $user_id, array( 'ok' => $msgs, 'err' => self::$errors ), 120 );
		}
	}

	public static function notices() {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen || 'profile' !== $screen->id ) {
			return;
		}
		$key = 'cyberduke_msg_' . get_current_user_id();
		$m   = get_transient( $key );
		if ( ! $m ) {
			return;
		}
		delete_transient( $key );
		foreach ( (array) $m['ok'] as $t ) {
			echo '<div class="notice notice-success is-dismissible"><p>Duke Nukem 3D: ' . esc_html( $t ) . '</p></div>';
		}
		foreach ( (array) $m['err'] as $t ) {
			echo '<div class="notice notice-error is-dismissible"><p>Duke Nukem 3D: ' . esc_html( $t ) . '</p></div>';
		}
	}

	public static function delete_user_files( $user_id ) {
		CyberDuke_Storage::delete_tree( CyberDuke_Storage::base_dir() . '/u' . absint( $user_id ) );
	}
}
