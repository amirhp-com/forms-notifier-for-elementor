<?php
/**
 * Stored files.
 *
 * @package FormsNotifier
 */

namespace AmirhpCom\FormsNotifier\Attachments;

use AmirhpCom\FormsNotifier\Core\Crypto;
use AmirhpCom\FormsNotifier\Core\Logger;
use AmirhpCom\FormsNotifier\Core\Urls;
use AmirhpCom\FormsNotifier\Model\Attachment;
use AmirhpCom\FormsNotifier\Repository\FileRepository;

defined( 'ABSPATH' ) || exit;

/**
 * Copies of uploaded files. They are encrypted on disk, so a copy is worthless when a web server hands it out by its
 * direct address; downloads go through FilesController, and a channel gets a decrypted copy only while it sends.
 */
final class Storage {

	/** Folder inside the uploads directory. */
	public const FOLDER = 'fnfe-files';

	/** Option with the random key of the stored files (base64). */
	public const KEY_OPTION = 'fnfe_files_key';

	/** First bytes of an encrypted copy. */
	private const MAGIC = 'FNFEBOX1';

	/** Clear bytes of one encrypted block. */
	private const BLOCK = 65536;

	/** @var array<string,bool> decrypted copies handed out in this request */
	private static $open = [];

	/** The folder uploads/fnfe-files, without trailing slash. */
	public static function base(): string {
		$uploads = wp_upload_dir( null, false );
		return untrailingslashit( wp_normalize_path( trailingslashit( (string) $uploads['basedir'] ) . self::FOLDER ) );
	}

	/** Absolute, trailing slash; created with index.php and .htaccess. */
	public static function dir(): string {
		$dir = trailingslashit( self::base() );
		if ( ! is_dir( $dir ) ) {
			wp_mkdir_p( $dir );
		}
		self::write( $dir . 'index.php', "<?php\n// Silence is golden.\n" );
		self::write(
			$dir . '.htaccess',
			"<IfModule mod_authz_core.c>\n\tRequire all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\n\tOrder allow,deny\n\tDeny from all\n</IfModule>\n"
		);
		return $dir;
	}

	/**
	 * Keep an encrypted copy of a file under an unguessable name.
	 *
	 * @param Attachment $file File.
	 * @return Attachment|null stored copy, null when the file may not be stored or could not be encrypted
	 */
	public static function keep( Attachment $file ): ?Attachment {
		if ( ! PathGuard::is_safe( $file->path ) ) {
			return null;
		}
		$ext = self::extension( $file );
		if ( PathGuard::is_denied_ext( $ext ) || ! ArchiveGuard::is_clean( $file->path, $ext ) ) {
			return null;
		}

		$dir = self::dir() . gmdate( 'Y/m', (int) apply_filters( 'fnfe_now', time() ) ) . '/';
		if ( ! is_dir( $dir ) && ! wp_mkdir_p( $dir ) ) {
			Logger::warning( 'files', __( 'The storage folder could not be created.', 'blackswan-forms-notifier-for-elementor' ) );
			return null;
		}
		self::write( $dir . 'index.php', "<?php\n// Silence is golden.\n" );
		self::write( dirname( $dir ) . '/index.php', "<?php\n// Silence is golden.\n" );

		$target = $dir . Crypto::token( 16 ) . '.bin';
		if ( ! self::seal( $file->path, $target ) ) {
			wp_delete_file( $target );
			Logger::warning( 'files', __( 'An uploaded file could not be saved in the storage folder.', 'blackswan-forms-notifier-for-elementor' ) );
			return null;
		}

		$copy         = Attachment::from_array( $file->to_array() );
		$copy->id     = 0;
		$copy->path   = $target;
		$copy->ext    = $ext;
		$copy->size   = (int) filesize( $file->path );
		$copy->mime   = self::mime( $file->path, $file->name );
		$copy->stored = true;
		return $copy;
	}

	/**
	 * A decrypted copy in the temporary folder of the server, for a channel that needs a file. Every call has its
	 * counterpart in close(); what is left is removed at the end of the request.
	 *
	 * @param Attachment $file Stored file.
	 * @return Attachment|null null when the copy could not be opened
	 */
	public static function open( Attachment $file ): ?Attachment {
		if ( ! self::owns( $file->path ) ) {
			return null;
		}
		$path = tempnam( get_temp_dir(), 'fnfe' );
		if ( ! is_string( $path ) ) {
			return null;
		}
		if ( ! self::$open ) {
			register_shutdown_function( [ self::class, 'close' ] );
		}
		self::$open[ wp_normalize_path( (string) realpath( $path ) ) ] = true;

		$out  = fopen( $path, 'wb' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- Binary stream to a temporary file; WP_Filesystem would load it into memory.
		$done = is_resource( $out ) && self::stream( $file, $out );
		if ( is_resource( $out ) ) {
			fclose( $out ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- See above.
		}
		if ( ! $done ) {
			self::close( $path );
			return null;
		}
		$copy         = Attachment::from_array( $file->to_array() );
		$copy->path   = $path;
		$copy->stored = $file->stored;
		return $copy;
	}

	/**
	 * Remove decrypted copies.
	 *
	 * @param string $path One of them, '' = all.
	 */
	public static function close( string $path = '' ): void {
		foreach ( $path === '' ? array_keys( self::$open ) : [ wp_normalize_path( (string) realpath( $path ) ) ] as $known ) {
			if ( isset( self::$open[ $known ] ) ) {
				unset( self::$open[ $known ] );
				wp_delete_file( $known );
			}
		}
	}

	/**
	 * The path is a decrypted copy of this request.
	 *
	 * @param string $path Real path, normalised.
	 */
	public static function is_open( string $path ): bool {
		return isset( self::$open[ $path ] );
	}

	/**
	 * Write the clear content of a stored file to a stream.
	 *
	 * @param Attachment $file File.
	 * @param resource   $out  Stream.
	 */
	public static function stream( Attachment $file, $out ): bool {
		// phpcs:disable WordPress.WP.AlternativeFunctions.file_system_operations_fopen, WordPress.WP.AlternativeFunctions.file_system_operations_fclose, WordPress.WP.AlternativeFunctions.file_system_operations_fread, WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- Block by block, a file may be larger than the memory limit.
		$in = self::owns( $file->path ) ? fopen( $file->path, 'rb' ) : false;
		if ( ! $in ) {
			return false;
		}
		try {
			if ( (string) fread( $in, strlen( self::MAGIC ) ) !== self::MAGIC ) {
				// A copy made by version 1.0.0, which did not encrypt.
				return rewind( $in ) && stream_copy_to_stream( $in, $out ) !== false;
			}
			$state = sodium_crypto_secretstream_xchacha20poly1305_init_pull( (string) fread( $in, SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_HEADERBYTES ), self::key() );
			do {
				$block = sodium_crypto_secretstream_xchacha20poly1305_pull( $state, self::read( $in, self::BLOCK + SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_ABYTES ) );
				if ( ! is_array( $block ) || fwrite( $out, $block[0] ) !== strlen( $block[0] ) ) {
					return false;
				}
			} while ( $block[1] !== SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_TAG_FINAL );
			return true;
		} catch ( \Throwable $e ) {
			return false;
		} finally {
			fclose( $in );
		}
		// phpcs:enable
	}

	/**
	 * Delete a stored file; only files inside the storage folder.
	 *
	 * @param Attachment $file File.
	 */
	public static function delete( Attachment $file ): bool {
		return self::owns( $file->path ) && self::delete_path( $file->path );
	}

	/**
	 * The path is a file of the storage folder.
	 *
	 * @param string $path Path.
	 */
	public static function owns( string $path ): bool {
		if ( $path === '' || preg_match( '#^[a-z][a-z0-9+.\-]*://#i', $path ) ) {
			return false;
		}
		$real = realpath( $path );
		if ( ! is_string( $real ) || ! is_file( $real ) ) {
			return false;
		}
		$dir = realpath( self::base() );
		return is_string( $dir ) && PathGuard::is_inside( wp_normalize_path( $real ), untrailingslashit( wp_normalize_path( $dir ) ) );
	}

	/**
	 * Signed, optionally expiring download URL for a stored file.
	 *
	 * @param Attachment $file        File.
	 * @param int        $ttl_days    Days, 0 = never expires.
	 * @param int        $ttl_seconds Seconds instead of days when greater than 0.
	 */
	public static function link( Attachment $file, int $ttl_days = 0, int $ttl_seconds = 0 ): string {
		if ( ! $file->id ) {
			return '';
		}
		$token = FileRepository::token( $file->id );
		if ( $token === '' ) {
			return '';
		}
		$ttl     = $ttl_seconds > 0 ? $ttl_seconds : max( 0, $ttl_days ) * DAY_IN_SECONDS;
		$expires = $ttl > 0 ? (int) apply_filters( 'fnfe_now', time() ) + $ttl : 0;
		return add_query_arg(
			[
				't' => self::sign( $file->id, $expires, $token ),
				'e' => $expires,
			],
			Urls::rest( 'file/' . $file->id )
		);
	}

	/**
	 * Check a download link.
	 *
	 * @param int    $file_id File id.
	 * @param string $token   Token of the link.
	 * @param int    $expires Expiry of the link, 0 = none.
	 */
	public static function verify( int $file_id, string $token, int $expires ): bool {
		if ( $file_id <= 0 || $expires < 0 || $token === '' || ( $expires > 0 && $expires < (int) apply_filters( 'fnfe_now', time() ) ) ) {
			return false;
		}
		$secret = FileRepository::token( $file_id );
		return $secret !== '' && hash_equals( self::sign( $file_id, $expires, $secret ), $token );
	}

	/**
	 * Mime type from content and name, 'application/octet-stream' when they disagree or are unknown.
	 *
	 * @param string $path File on disk.
	 * @param string $name Original name.
	 */
	public static function mime( string $path, string $name ): string {
		$type = wp_check_filetype_and_ext( $path, $name === '' ? basename( $path ) : $name );
		return ! empty( $type['type'] ) && is_string( $type['type'] ) ? $type['type'] : 'application/octet-stream';
	}

	/**
	 * Files of the storage folder older than some seconds.
	 *
	 * @param int $seconds Age.
	 * @param int $limit   Most paths.
	 * @return string[]
	 */
	public static function older_files( int $seconds, int $limit = 500 ): array {
		$before = time() - $seconds;
		$out    = [];
		$dir    = self::base();
		if ( ! is_dir( $dir ) ) {
			return $out;
		}
		$files = new \RecursiveIteratorIterator( new \RecursiveDirectoryIterator( $dir, \FilesystemIterator::SKIP_DOTS ) );
		foreach ( $files as $file ) {
			if ( $file->isFile() && ! $file->isLink() && self::is_stored_name( $file->getFilename() ) && $file->getMTime() < $before ) {
				$out[] = $file->getPathname();
				if ( count( $out ) >= $limit ) {
					return $out;
				}
			}
		}
		return $out;
	}

	/**
	 * A name the storage gives to a copy.
	 *
	 * @param string $name File name.
	 */
	private static function is_stored_name( string $name ): bool {
		return preg_match( '/^[a-f0-9]{32}(\.[a-z0-9]+)?$/', $name ) === 1;
	}

	/**
	 * Remove a file of the storage folder.
	 *
	 * @param string $path Path that owns() accepted.
	 */
	private static function delete_path( string $path ): bool {
		wp_delete_file( $path );
		clearstatcache( true, $path );
		return ! file_exists( $path );
	}

	/**
	 * Encrypt a file (XChaCha20-Poly1305 stream of libsodium).
	 *
	 * @param string $from Source.
	 * @param string $to   Target.
	 */
	private static function seal( string $from, string $to ): bool {
		// phpcs:disable WordPress.WP.AlternativeFunctions.file_system_operations_fopen, WordPress.WP.AlternativeFunctions.file_system_operations_fclose, WordPress.WP.AlternativeFunctions.file_system_operations_fread, WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- Block by block, a file may be larger than the memory limit.
		$in  = fopen( $from, 'rb' );
		$out = $in ? fopen( $to, 'xb' ) : false;
		try {
			if ( ! $in || ! $out ) {
				return false;
			}
			list( $state, $header ) = sodium_crypto_secretstream_xchacha20poly1305_init_push( self::key() );
			if ( fwrite( $out, self::MAGIC . $header ) !== strlen( self::MAGIC . $header ) ) {
				return false;
			}
			$block = self::read( $in, self::BLOCK );
			do {
				$next = self::read( $in, self::BLOCK );
				$box  = sodium_crypto_secretstream_xchacha20poly1305_push( $state, $block, '', $next === '' ? SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_TAG_FINAL : SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_TAG_MESSAGE );
				if ( fwrite( $out, $box ) !== strlen( $box ) ) {
					return false;
				}
				$last  = $next === '';
				$block = $next;
			} while ( ! $last );
			return true;
		} catch ( \Throwable $e ) {
			return false;
		} finally {
			foreach ( [ $in, $out ] as $handle ) {
				if ( $handle ) {
					fclose( $handle );
				}
			}
		}
		// phpcs:enable
	}

	/**
	 * Read a whole block; a stream may return less than asked.
	 *
	 * @param resource $handle Stream.
	 * @param int      $length Bytes.
	 */
	private static function read( $handle, int $length ): string {
		$data = '';
		$left = $length;
		while ( $left > 0 && ! feof( $handle ) ) {
			$part = fread( $handle, $left ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fread -- See seal().
			if ( $part === false ) {
				break;
			}
			$data .= $part;
			$left -= strlen( $part );
		}
		return $data;
	}

	/** Key of the stored files, created once. It does not depend on the salts: changing them must not lose files. */
	private static function key(): string {
		$stored = get_option( self::KEY_OPTION, '' );
		if ( ! is_string( $stored ) || $stored === '' ) {
			// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- Binary key stored in an option.
			add_option( self::KEY_OPTION, base64_encode( sodium_crypto_secretstream_xchacha20poly1305_keygen() ), '', false );
			// Another request may have been faster.
			$stored = (string) get_option( self::KEY_OPTION, '' );
		}
		return (string) base64_decode( $stored, true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- Binary key, never executed.
	}

	/**
	 * Signature of a link.
	 *
	 * @param int    $file_id File id.
	 * @param int    $expires Expiry.
	 * @param string $secret  Random token of the file row.
	 */
	private static function sign( int $file_id, int $expires, string $secret ): string {
		return Crypto::sign( $file_id . '|' . $expires . '|' . $secret, 'file' );
	}

	/**
	 * Lowercase extension that is safe in a file name.
	 *
	 * @param Attachment $file File.
	 */
	private static function extension( Attachment $file ): string {
		$ext = $file->ext === '' ? pathinfo( $file->path, PATHINFO_EXTENSION ) : $file->ext;
		return substr( (string) preg_replace( '/[^a-z0-9]/', '', strtolower( $ext ) ), 0, 20 );
	}

	/**
	 * Create a protection file once.
	 *
	 * @param string $path    Path.
	 * @param string $content Content.
	 */
	private static function write( string $path, string $content ): void {
		if ( ! is_file( $path ) && is_dir( dirname( $path ) ) && wp_is_writable( dirname( $path ) ) ) {
			file_put_contents( $path, $content ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- A constant text in the plugin's own folder; the filesystem API may ask for credentials on the front end.
		}
	}
}
