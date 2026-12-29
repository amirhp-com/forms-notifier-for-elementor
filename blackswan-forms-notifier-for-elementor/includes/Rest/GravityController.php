<?php
/**
 * Gravity Forms converter.
 *
 * @package FormsNotifier
 */

namespace AmirhpCom\FormsNotifier\Rest;

use AmirhpCom\FormsNotifier\Core\Capabilities;
use AmirhpCom\FormsNotifier\Elementor\FormScanner;
use AmirhpCom\FormsNotifier\Elementor\GravityConverter;
use AmirhpCom\FormsNotifier\Repository\FormRepository;

defined( 'ABSPATH' ) || exit;

/** /gravity: list the forms of Gravity Forms and turn one into an Elementor template. */
final class GravityController extends Controller {

	/** Register the routes. */
	public function register_routes(): void {
		register_rest_route(
			self::NS,
			'/gravity',
			[
				'methods'             => \WP_REST_Server::READABLE,
				'callback'            => static function () {
					return rest_ensure_response( [ 'items' => GravityConverter::forms() ] );
				},
				'permission_callback' => [ $this, 'can_convert' ],
				'args'                => [],
			]
		);
		register_rest_route(
			self::NS,
			'/gravity/(?P<id>\d+)/convert',
			[
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => [ $this, 'convert' ],
				'permission_callback' => [ $this, 'can_convert' ],
				'args'                => [
					'id' => [
						'type'              => 'integer',
						'required'          => true,
						'minimum'           => 1,
						'sanitize_callback' => 'absint',
						'validate_callback' => 'rest_validate_request_arg',
					],
				],
			]
		);
	}

	/**
	 * Manage the plugin, publish templates, and see the forms of Gravity Forms.
	 *
	 * @return true|\WP_Error
	 */
	public function can_convert() {
		$allowed = $this->can( Capabilities::MANAGE )();
		if ( $allowed !== true ) {
			return $allowed;
		}
		$gravity = current_user_can( 'gravityforms_edit_forms' ) || current_user_can( 'gform_full_access' ) || current_user_can( 'manage_options' ); // phpcs:ignore WordPress.WP.Capabilities.Unknown -- capabilities of Gravity Forms.
		return $gravity && current_user_can( 'publish_posts' ) ? true : $this->error( 'forbidden', __( 'You do not have access to this.', 'blackswan-forms-notifier-for-elementor' ), rest_authorization_required_code() );
	}

	/**
	 * Make the template and add its form to the list.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function convert( \WP_REST_Request $request ) {
		$made = GravityConverter::create( (int) $request['id'] );
		if ( is_wp_error( $made ) ) {
			return $made;
		}
		FormScanner::scan_post( $made['post_id'], true );
		$form = FormRepository::find_by_key( $made['post_id'] . ':' . $made['element_id'] );
		return rest_ensure_response(
			[
				'ok'       => true,
				'title'    => $made['title'],
				'form_id'  => $form ? (int) $form['id'] : 0,
				'edit_url' => add_query_arg(
					[
						'post'   => $made['post_id'],
						'action' => 'elementor',
					],
					admin_url( 'post.php' )
				),
				'notes'    => $made['notes'],
			]
		);
	}
}
