<?php
/**
 * Facts about the submitting request.
 *
 * @package FormsNotifier
 */

namespace AmirhpCom\FormsNotifier\Elementor;

use AmirhpCom\FormsNotifier\Core\Request;

defined( 'ABSPATH' ) || exit;

/** Meta every adapter adds to a draft. */
final class RequestMeta {

	private const UTM = [ 'source', 'medium', 'campaign', 'term', 'content' ];

	/**
	 * Meta of a form record. Elementor read and cleaned the request already: this takes the page from the record and
	 * the post from the global post Elementor set, and looks at no request data itself.
	 *
	 * @param object $record Form_Record.
	 */
	public static function from_record( $record ): array {
		$meta  = is_callable( [ $record, 'get_form_meta' ] ) ? (array) $record->get_form_meta( [ 'page_url', 'page_title' ] ) : [];
		$url   = $meta['page_url']['value'] ?? '';
		$title = $meta['page_title']['value'] ?? '';
		return self::build( is_string( $url ) ? $url : '', is_string( $title ) ? $title : '', absint( get_the_ID() ) );
	}

	/**
	 * Meta from known values.
	 *
	 * @param string $referrer   Page address.
	 * @param string $title      Page title.
	 * @param int    $queried_id Post the visitor was on.
	 */
	public static function build( string $referrer, string $title, int $queried_id ): array {
		$url  = esc_url_raw( $referrer, [ 'http', 'https' ] );
		$url  = strpos( $url, 'preview' ) === false ? $url : remove_query_arg( [ 'preview_id', 'preview_nonce', 'preview' ], $url );
		$user = wp_get_current_user();
		if ( ! self::is_public( $queried_id ) ) {
			// The browser names the post. Nothing of a post the public cannot read may reach a message or an auto-reply.
			$queried_id = 0;
		}
		if ( $title === '' && $queried_id > 0 ) {
			$title = get_the_title( $queried_id );
		}
		return [
			'page_url'   => $url,
			'page_title' => FieldNormalizer::label( $title, '', '' ),
			'referrer'   => $url,
			'queried_id' => $queried_id,
			'user_id'    => (int) $user->ID,
			'user_login' => $user->ID ? (string) $user->user_login : '',
			'user_email' => $user->ID ? (string) $user->user_email : '',
			'user_ip'    => Request::ip(),
			'user_agent' => Request::user_agent(),
			'locale'     => determine_locale(),
			'utm'        => self::utm( $url ),
		];
	}

	/**
	 * Everybody can read the post: published, of a public type, without a password.
	 *
	 * @param int $post_id Post.
	 */
	private static function is_public( int $post_id ): bool {
		$post = $post_id > 0 ? get_post( $post_id ) : null;
		return $post && $post->post_password === '' && is_post_publicly_viewable( $post );
	}

	/**
	 * Campaign parameters of an address.
	 *
	 * @param string $url URL.
	 * @return array<string,string>
	 */
	private static function utm( string $url ): array {
		$query = [];
		wp_parse_str( (string) wp_parse_url( $url, PHP_URL_QUERY ), $query );
		$out = [];
		foreach ( self::UTM as $key ) {
			$value = $query[ 'utm_' . $key ] ?? '';
			if ( is_string( $value ) && $value !== '' ) {
				$out[ $key ] = mb_substr( sanitize_text_field( $value ), 0, 200 );
			}
		}
		return $out;
	}
}
