<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Private file storage under wp-content/uploads/cyberduke/, closed to direct web access.
 * Files are only served through the REST API after a permission check.
 */
class CyberDuke_Storage {

	public static function base_dir() {
		$up = wp_upload_dir( null, false );
		return trailingslashit( $up['basedir'] ) . 'cyberduke';
	}

	public static function ensure_base() {
		$dir = self::base_dir();
		if ( ! is_dir( $dir ) ) {
			wp_mkdir_p( $dir );
		}
		if ( ! file_exists( $dir . '/.htaccess' ) ) {
			file_put_contents( $dir . '/.htaccess', "# Cyberdrome Duke Nukem 3D: privata filer, levereras endast via REST-API\n<IfModule mod_authz_core.c>\nRequire all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\nOrder allow,deny\nDeny from all\n</IfModule>\n" ); // phpcs:ignore
		}
		if ( ! file_exists( $dir . '/index.php' ) ) {
			file_put_contents( $dir . '/index.php', "<?php\n// Silence is golden.\n" ); // phpcs:ignore
		}
		return $dir;
	}

	public static function user_dir( $user_id, $sub ) {
		$dir = self::ensure_base() . '/u' . absint( $user_id ) . '/' . $sub;
		if ( ! is_dir( $dir ) ) {
			wp_mkdir_p( $dir );
		}
		return $dir;
	}

	public static function delete_tree( $dir ) {
		if ( ! is_dir( $dir ) ) {
			return;
		}
		$items = new RecursiveIteratorIterator(
			new RecursiveDirectoryIterator( $dir, FilesystemIterator::SKIP_DOTS ),
			RecursiveIteratorIterator::CHILD_FIRST
		);
		foreach ( $items as $item ) {
			$item->isDir() ? rmdir( $item->getPathname() ) : unlink( $item->getPathname() );
		}
		rmdir( $dir );
	}

	// ---- saved games and settings ----

	/** Only the engine's own file names are accepted. */
	public static function valid_save_name( $name ) {
		$name = strtolower( (string) $name );
		// Chocolate Duke3D: game0-9.sav + duke3d.cfg. EDuke32: save0000-0099.esv + eduke32.cfg + settings.cfg.
		return preg_match( '/^(game[0-9]\.sav|duke3d\.cfg|save00[0-9]{2}\.esv|eduke32\.cfg|settings\.cfg)$/', $name ) ? $name : '';
	}

	public static function clean_key( $key ) {
		return preg_replace( '/[^a-z0-9_-]/', '', strtolower( (string) $key ) );
	}

	public static function save_dir( $user_id, $grp_key ) {
		return self::user_dir( $user_id, 'saves/' . self::clean_key( $grp_key ) );
	}

	public static function list_saves( $user_id, $grp_key = null ) {
		$root = self::ensure_base() . '/u' . absint( $user_id ) . '/saves';
		$out  = array();
		if ( ! is_dir( $root ) ) {
			return $out;
		}
		$grps = $grp_key ? array( self::clean_key( $grp_key ) ) : array_map( 'basename', (array) glob( $root . '/*', GLOB_ONLYDIR ) );
		foreach ( $grps as $g ) {
			foreach ( (array) glob( $root . '/' . $g . '/*' ) as $file ) {
				$name = self::valid_save_name( basename( $file ) );
				if ( ! $name || ! is_file( $file ) ) {
					continue;
				}
				$out[] = array(
					'grp'      => $g,
					'name'     => $name,
					'path'     => $file,
					'size'     => filesize( $file ),
					'modified' => filemtime( $file ),
				);
			}
		}
		usort( $out, function ( $a, $b ) {
			return strcmp( $a['grp'] . $a['name'], $b['grp'] . $b['name'] );
		} );
		return $out;
	}
}
