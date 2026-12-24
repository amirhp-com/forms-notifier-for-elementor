<?php
/**
 * Archive checks.
 *
 * @package FormsNotifier
 */

namespace AmirhpCom\FormsNotifier\Attachments;

defined( 'ABSPATH' ) || exit;

/** Keeps archives with code in them, and archives nobody can look into, out of the storage folder. */
final class ArchiveGuard {

	/** Archive types whose content is not read here. */
	private const CLOSED = [ 'rar', '7z', 'tar', 'gz', 'tgz', 'bz', 'bz2', 'tbz', 'tbz2', 'xz', 'txz', 'lz', 'lzma', 'z', 'zst', 'cab', 'arj', 'ace', 'iso', 'dmg', 'pkg', 'deb', 'rpm', 'apk', 'ipa' ];

	/** First bytes of such archives, whatever the extension says. */
	private const SIGNATURES = [ "Rar!\x1A\x07", "7z\xBC\xAF\x27\x1C", "\x1F\x8B", 'BZh', "\xFD7zXZ\x00", "\x28\xB5\x2F\xFD", 'MSCF' ];

	/**
	 * The file is no archive, or a ZIP (also DOCX, XLSX and the like) without code and without other archives.
	 *
	 * @param string $path File on disk.
	 * @param string $ext  Extension without dot.
	 */
	public static function is_clean( string $path, string $ext ): bool {
		if ( in_array( strtolower( $ext ), self::CLOSED, true ) ) {
			return false;
		}
		$start = (string) file_get_contents( $path, false, null, 0, 262 ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- First bytes of a local file.
		foreach ( self::SIGNATURES as $signature ) {
			if ( strncmp( $start, $signature, strlen( $signature ) ) === 0 ) {
				return false;
			}
		}
		if ( substr( $start, 257, 5 ) === 'ustar' ) {
			return false;
		}
		if ( strtolower( $ext ) !== 'zip' && strncmp( $start, 'PK', 2 ) !== 0 ) {
			return true;
		}
		$names = self::names( $path );
		if ( $names === null ) {
			return false;
		}
		foreach ( $names as $name ) {
			// Every part counts: Apache may run "a.php.jpg".
			foreach ( array_slice( explode( '.', strtolower( wp_basename( $name ) ) ), 1 ) as $part ) {
				if ( $part === 'zip' || in_array( $part, self::CLOSED, true ) || PathGuard::is_denied_ext( $part ) ) {
					return false;
				}
			}
		}
		return true;
	}

	/**
	 * File names inside a ZIP, null when it cannot be read.
	 *
	 * @param string $path File on disk.
	 * @return string[]|null
	 */
	private static function names( string $path ): ?array {
		$names = [];
		if ( class_exists( 'ZipArchive' ) ) {
			$zip = new \ZipArchive();
			if ( $zip->open( $path ) !== true ) {
				return null;
			}
			$count = $zip->count();
			for ( $i = 0; $i < $count; $i++ ) {
				$names[] = (string) $zip->getNameIndex( $i );
			}
			$zip->close();
			return $names;
		}
		require_once ABSPATH . 'wp-admin/includes/class-pclzip.php';
		$list = ( new \PclZip( $path ) )->listContent();
		return is_array( $list ) ? array_map( 'strval', array_column( $list, 'filename' ) ) : null;
	}
}
