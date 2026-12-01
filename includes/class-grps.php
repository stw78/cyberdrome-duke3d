<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Game data: the bundled shareware episode and GRP files that users upload themselves.
 *
 * A user's files are stored privately in uploads/cyberduke/u<ID>/grp/<id>/ and described in
 * the user meta `cyberduke_grps` (id => meta). Only the owner can download them, through REST.
 * The chosen game lives in `cyberduke_selected`.
 */
class CyberDuke_Grps {

	const META_LIST     = 'cyberduke_grps';
	const META_SELECTED = 'cyberduke_selected';

	/** Extra files that may sit next to DUKE3D.GRP. */
	const EXTRAS = array( 'GAME.CON', 'DEFS.CON', 'USER.CON', 'DUKE.RTS' );

	/** The shareware files shipped in the plugin's shareware/ folder. */
	public static function shareware_files() {
		$out = array();
		foreach ( array( 'DUKE3D.GRP', 'GAME.CON', 'DEFS.CON', 'USER.CON', 'DUKE.RTS' ) as $name ) {
			$path = CYBERDUKE_DIR . 'shareware/' . $name;
			if ( file_exists( $path ) ) {
				$out[] = array(
					'name' => $name,
					'url'  => CYBERDUKE_URL . 'shareware/' . $name . '?ver=' . CYBERDUKE_VERSION,
					'size' => filesize( $path ),
				);
			}
		}
		return $out;
	}

	public static function shareware_available() {
		return CyberDuke_Settings::get( 'shareware_enabled' ) && file_exists( CYBERDUKE_DIR . 'shareware/DUKE3D.GRP' );
	}

	public static function user_grps( $user_id ) {
		$list = get_user_meta( $user_id, self::META_LIST, true );
		return is_array( $list ) ? $list : array();
	}

	public static function user_grp( $user_id, $id ) {
		$list = self::user_grps( $user_id );
		return isset( $list[ $id ] ) ? $list[ $id ] : null;
	}

	public static function user_grp_dir( $user_id, $id ) {
		return CyberDuke_Storage::user_dir( $user_id, 'grp/' . preg_replace( '/[^a-f0-9]/', '', $id ) );
	}

	/** Key used in the browser, the REST API and the save folders. */
	public static function user_key( $id ) {
		return 'u' . $id;
	}

	/** All games a visitor may play, as JS-ready rows. */
	public static function available_for( $user_id ) {
		$rows = array();
		if ( self::shareware_available() ) {
			$rows[] = array(
				'key'   => 'shareware',
				'label' => 'Duke Nukem 3D (shareware, episod 1)',
				'files' => self::shareware_files(),
			);
		}
		if ( $user_id && CyberDuke_Settings::get( 'uploads_enabled' ) ) {
			foreach ( self::user_grps( $user_id ) as $id => $g ) {
				$dir = self::user_grp_dir( $user_id, $id );
				if ( ! file_exists( $dir . '/DUKE3D.GRP' ) ) {
					continue;
				}
				$files = array();
				foreach ( array_merge( array( 'DUKE3D.GRP' ), self::EXTRAS ) as $name ) {
					if ( file_exists( $dir . '/' . $name ) ) {
						$files[] = array(
							'name'    => $name,
							'url'     => rest_url( CyberDuke_REST::NS . '/grp/' . $id . '/' . strtolower( $name ) ),
							'size'    => filesize( $dir . '/' . $name ),
							'private' => true,
						);
					}
				}
				$rows[] = array(
					'key'   => self::user_key( $id ),
					'label' => $g['name'],
					'files' => $files,
					'own'   => true,
				);
			}
		}
		return $rows;
	}

	public static function selected_for( $user_id ) {
		$avail = wp_list_pluck( self::available_for( $user_id ), 'key' );
		if ( $user_id ) {
			$sel = get_user_meta( $user_id, self::META_SELECTED, true );
			if ( $sel && in_array( $sel, $avail, true ) ) {
				return $sel;
			}
		}
		return $avail ? $avail[0] : '';
	}

	public static function key_exists_for( $user_id, $key ) {
		return in_array( $key, wp_list_pluck( self::available_for( $user_id ), 'key' ), true );
	}

	/**
	 * Read and check a GRP file: "KenSilverman", file count, directory, total size.
	 *
	 * @return array|WP_Error { files: [NAME => size], maps: [...], version: label, has_con: bool }
	 */
	public static function inspect( $path ) {
		$size = filesize( $path );
		if ( $size < 16 ) {
			return new WP_Error( 'cyberduke_grp', 'Filen är för liten för att vara en GRP-fil.' );
		}
		$fh = fopen( $path, 'rb' ); // phpcs:ignore
		if ( ! $fh ) {
			return new WP_Error( 'cyberduke_grp', 'Kunde inte läsa filen.' );
		}
		$head = fread( $fh, 16 ); // phpcs:ignore
		if ( 'KenSilverman' !== substr( $head, 0, 12 ) ) {
			fclose( $fh ); // phpcs:ignore
			return new WP_Error( 'cyberduke_grp', 'Filen är inte en Duke Nukem 3D GRP-fil (saknar KenSilverman-huvud).' );
		}
		$count = unpack( 'V', substr( $head, 12, 4 ) )[1];
		if ( $count < 1 || $count > 8192 || 16 + $count * 16 > $size ) {
			fclose( $fh ); // phpcs:ignore
			return new WP_Error( 'cyberduke_grp', 'GRP-filens innehållsförteckning är trasig.' );
		}
		$dir = fread( $fh, $count * 16 ); // phpcs:ignore
		fclose( $fh ); // phpcs:ignore
		$total = 16 + $count * 16;
		$files = array();
		$maps  = array();
		for ( $i = 0; $i < $count; $i++ ) {
			$name = strtoupper( rtrim( substr( $dir, $i * 16, 12 ), "\0 " ) );
			$len  = unpack( 'V', substr( $dir, $i * 16 + 12, 4 ) )[1];
			$total += $len;
			$files[ $name ] = $len;
			if ( preg_match( '/^E(\d)L(\d+)\.MAP$/', $name ) ) {
				$maps[] = $name;
			}
		}
		if ( $total > $size ) {
			return new WP_Error( 'cyberduke_grp', 'GRP-filen är avkortad eller skadad.' );
		}
		if ( ! $maps ) {
			return new WP_Error( 'cyberduke_grp', 'GRP-filen innehåller inga Duke Nukem 3D-banor.' );
		}
		$episodes = array();
		foreach ( $maps as $m ) {
			$episodes[ (int) substr( $m, 1, 1 ) ] = true;
		}
		ksort( $episodes );
		if ( isset( $episodes[4] ) ) {
			$version = 'Atomic Edition';
		} elseif ( isset( $episodes[3] ) ) {
			$version = 'fullversion 1.3D';
		} elseif ( count( $episodes ) === 1 ) {
			$version = 'shareware';
		} else {
			$version = 'okänd version';
		}
		return array(
			'files'    => $files,
			'maps'     => $maps,
			'episodes' => array_keys( $episodes ),
			'version'  => $version,
			'has_con'  => isset( $files['GAME.CON'] ),
		);
	}

	/**
	 * Store an uploaded GRP for a user.
	 *
	 * @return array|WP_Error The stored meta row.
	 */
	public static function add_upload( $user_id, $tmp_path, $original_name, $label = '' ) {
		if ( ! CyberDuke_Settings::get( 'uploads_enabled' ) ) {
			return new WP_Error( 'cyberduke_grp', 'Uppladdning av egna spelfiler är avstängd.' );
		}
		$list = self::user_grps( $user_id );
		if ( count( $list ) >= (int) CyberDuke_Settings::get( 'max_grps_per_user' ) ) {
			return new WP_Error( 'cyberduke_grp', 'Du har redan laddat upp det högsta tillåtna antalet GRP-filer. Ta bort någon först.' );
		}
		$max = (int) CyberDuke_Settings::get( 'max_upload_mb' ) * 1048576;
		if ( filesize( $tmp_path ) > $max ) {
			return new WP_Error( 'cyberduke_grp', sprintf( 'Filen är större än %d MB.', (int) CyberDuke_Settings::get( 'max_upload_mb' ) ) );
		}
		$info = self::inspect( $tmp_path );
		if ( is_wp_error( $info ) ) {
			return $info;
		}
		$sha = sha1_file( $tmp_path );
		foreach ( $list as $g ) {
			if ( $g['sha1'] === $sha ) {
				return new WP_Error( 'cyberduke_grp', 'Du har redan laddat upp den här filen.' );
			}
		}
		$id   = substr( $sha, 0, 12 );
		$name = sanitize_text_field( $label );
		if ( '' === $name ) {
			$name = 'Duke Nukem 3D (' . $info['version'] . ')';
		}
		$dir = self::user_grp_dir( $user_id, $id );
		if ( ! @copy( $tmp_path, $dir . '/DUKE3D.GRP' ) ) { // phpcs:ignore
			return new WP_Error( 'cyberduke_grp', 'Kunde inte spara filen på servern.' );
		}
		$row = array(
			'id'       => $id,
			'name'     => $name,
			'original' => sanitize_file_name( wp_basename( $original_name ) ),
			'version'  => $info['version'],
			'episodes' => $info['episodes'],
			'maps'     => count( $info['maps'] ),
			'has_con'  => $info['has_con'],
			'size'     => filesize( $tmp_path ),
			'sha1'     => $sha,
			'added'    => time(),
		);
		$list[ $id ] = $row;
		update_user_meta( $user_id, self::META_LIST, $list );
		return $row;
	}

	/** Add GAME.CON / DEFS.CON / USER.CON / DUKE.RTS next to a user's GRP. */
	public static function add_extra( $user_id, $id, $tmp_path, $original_name ) {
		$g = self::user_grp( $user_id, $id );
		if ( ! $g ) {
			return new WP_Error( 'cyberduke_grp', 'Okänd spelfil.' );
		}
		$name = strtoupper( wp_basename( $original_name ) );
		if ( ! in_array( $name, self::EXTRAS, true ) ) {
			return new WP_Error( 'cyberduke_grp', 'Bara GAME.CON, DEFS.CON, USER.CON och DUKE.RTS kan läggas till.' );
		}
		$size = filesize( $tmp_path );
		if ( $size < 1 || $size > 4 * 1048576 ) {
			return new WP_Error( 'cyberduke_grp', 'Filen har en orimlig storlek.' );
		}
		if ( '.CON' === substr( $name, -4 ) ) {
			$head = file_get_contents( $tmp_path, false, null, 0, 4096 ); // phpcs:ignore
			if ( false === $head || preg_match( '/[\x00-\x08\x0E-\x1A]/', $head ) ) {
				return new WP_Error( 'cyberduke_grp', $name . ' ser inte ut som en CON-textfil.' );
			}
		}
		if ( ! @copy( $tmp_path, self::user_grp_dir( $user_id, $id ) . '/' . $name ) ) { // phpcs:ignore
			return new WP_Error( 'cyberduke_grp', 'Kunde inte spara filen på servern.' );
		}
		return $name;
	}

	public static function delete( $user_id, $id ) {
		$list = self::user_grps( $user_id );
		if ( ! isset( $list[ $id ] ) ) {
			return false;
		}
		CyberDuke_Storage::delete_tree( self::user_grp_dir( $user_id, $id ) );
		unset( $list[ $id ] );
		update_user_meta( $user_id, self::META_LIST, $list );
		if ( get_user_meta( $user_id, self::META_SELECTED, true ) === self::user_key( $id ) ) {
			delete_user_meta( $user_id, self::META_SELECTED );
		}
		return true;
	}
}
