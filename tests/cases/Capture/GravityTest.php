<?php
/**
 * Gravity Forms converter.
 *
 * @package FormsNotifier
 */

// phpcs:disable

namespace AmirhpCom\FormsNotifier\Tests\Capture;

use AmirhpCom\FormsNotifier\Elementor\GravityConverter;
use AmirhpCom\FormsNotifier\Tests\TestCase;

final class GravityTest extends TestCase {

	private function convert( array $fields, array $form = [] ): array {
		return ( new GravityConverter() )->convert( array_merge( [ 'title' => 'Order', 'fields' => $fields, 'button' => [ 'text' => 'Send it' ] ], $form ) );
	}

	private function one( array $field ): array {
		return $this->convert( [ array_merge( [ 'id' => 4, 'label' => 'Label' ], $field ) ] )['settings']['form_fields'][0] ?? [];
	}

	public function test_types(): void {
		foreach ( [ 'text' => 'text', 'email' => 'email', 'phone' => 'tel', 'textarea' => 'textarea', 'number' => 'number', 'website' => 'url', 'date' => 'date', 'time' => 'time', 'fileupload' => 'upload', 'consent' => 'acceptance', 'hidden' => 'hidden', 'html' => 'html', 'section' => 'html', 'page' => 'step', 'select' => 'select', 'multiselect' => 'select', 'radio' => 'radio', 'checkbox' => 'checkbox' ] as $gravity => $elementor ) {
			$row = $this->one( [ 'type' => $gravity ] );
			$this->assertSame( $elementor, $row['field_type'], $gravity );
			$this->assertSame( 'f_4', $row['custom_id'], $gravity );
			$this->assertMatches( '/^[0-9a-f]{7}$/', $row['_id'] );
		}
	}

	public function test_details(): void {
		$row = $this->one( [ 'type' => 'text', 'isRequired' => true, 'placeholder' => 'Your name', 'defaultValue' => 'Sara', 'layoutGridColumnSpan' => 6 ] );
		$this->assertSame( [ 'true', 'Your name', 'Sara', '50', '100' ], [ $row['required'], $row['placeholder'], $row['field_value'], $row['width'], $row['width_mobile'] ] );
		foreach ( [ 12 => '100', 9 => '75', 8 => '66', 4 => '33', 3 => '25', 1 => '20', 0 => '100', 99 => '100' ] as $span => $width ) {
			$this->assertSame( $width, $this->one( [ 'type' => 'text', 'layoutGridColumnSpan' => $span ] )['width'], "span $span" );
		}
		$row = $this->one( [ 'type' => 'number', 'rangeMin' => 1, 'rangeMax' => 9 ] );
		$this->assertSame( [ '1', '9' ], [ $row['field_min'], $row['field_max'] ] );
		$row = $this->one( [ 'type' => 'fileupload', 'maxFileSize' => 5, 'allowedExtensions' => '.jpg, pdf', 'multipleFiles' => true, 'maxFiles' => 3 ] );
		$this->assertSame( [ '5', 'jpg,pdf', 'yes', '3' ], [ $row['file_sizes'], $row['file_types'], $row['allow_multiple_upload'], $row['max_files'] ] );
		$html = $this->one( [ 'type' => 'html', 'content' => '<b>x</b><script>1</script>' ] )['field_html'];
		$this->assertContains( '<b>x</b>', $html );
		$this->assertNotContains( '<script', $html );
	}

	public function test_choices(): void {
		$row = $this->one( [ 'type' => 'multiselect', 'choices' => [ [ 'text' => 'Red', 'value' => 'Red' ], [ 'text' => 'Blue | dark', 'value' => 'b', 'isSelected' => true ], [ 'text' => '' ] ] ] );
		$this->assertSame( "Red\nBlue / dark|b", $row['field_options'] );
		$this->assertSame( 'b', $row['field_value'] );
		$this->assertSame( 'true', $row['allow_multiple'] );
		$out = $this->convert( [ [ 'id' => 1, 'type' => 'checkbox', 'label' => 'Topics', 'isRequired' => true, 'choices' => [ [ 'text' => 'A' ] ] ] ] );
		$this->assertFalse( isset( $out['settings']['form_fields'][0]['required'] ) );
		$this->assertSame( 'Topics', $out['notes'][0]['field'] );
	}

	public function test_names_and_addresses(): void {
		$out  = $this->convert( [ [ 'id' => 1, 'type' => 'name', 'label' => 'Name', 'isRequired' => true, 'inputs' => [ [ 'id' => '1.2', 'label' => 'Prefix', 'isHidden' => true ], [ 'id' => '1.3', 'label' => 'First' ], [ 'id' => '1.6', 'label' => 'Last', 'customLabel' => 'Family name' ] ] ], [ 'id' => 2, 'type' => 'name', 'label' => 'Old name' ] ] );
		$rows = $out['settings']['form_fields'];
		$this->assertSame( [ 'f_1_3', 'f_1_6', 'f_2' ], array_column( $rows, 'custom_id' ) );
		$this->assertSame( [ 'First', 'Family name', 'Old name' ], array_column( $rows, 'field_label' ) );
		$this->assertSame( [ '50', '50', '100' ], array_column( $rows, 'width' ) );
	}

	public function test_default_values(): void {
		$row = $this->one( [ 'type' => 'hidden', 'defaultValue' => '{embed_post:post_title}' ] );
		$this->assertMatches( '/^\[elementor-tag id="[0-9a-f]{7}" name="post-title" settings="%7B%7D"\]$/', $row['__dynamic__']['field_value'] );
		$this->assertContains( 'post-url', $this->one( [ 'type' => 'hidden', 'defaultValue' => '{embed_url}' ] )['__dynamic__']['field_value'] );
		$out = $this->convert( [ [ 'id' => 1, 'type' => 'hidden', 'label' => 'IP', 'defaultValue' => '{ip}' ] ] );
		$this->assertFalse( isset( $out['settings']['form_fields'][0]['field_value'] ) );
		$this->assertContains( '{ip}', $out['notes'][0]['text'] );
	}

	public function test_what_is_left_out_is_named(): void {
		$out = $this->convert( [ [ 'id' => 1, 'type' => 'captcha', 'label' => 'Captcha' ], [ 'id' => 2, 'type' => 'product', 'label' => 'Price' ], [ 'id' => 3, 'type' => 'text', 'label' => 'Note', 'visibility' => 'administrative' ], [ 'id' => 4, 'type' => 'text', 'label' => 'More', 'conditionalLogic' => [ 'rules' => [] , 'x' => 1 ] ] ], [ 'enableHoneypot' => true ] );
		$this->assertSame( [ 'text', 'honeypot' ], array_column( $out['settings']['form_fields'], 'field_type' ) );
		$this->assertSame( [ 'Captcha', 'Price', 'Note', 'More' ], array_column( $out['notes'], 'field' ) );
	}

	public function test_confirmation_and_emails(): void {
		$field = [ [ 'id' => 1, 'type' => 'email', 'label' => 'Email' ] ];
		$out   = $this->convert( $field, [
			'confirmations' => [ 'a' => [ 'isDefault' => true, 'type' => 'message', 'message' => '<p>Thank   you</p>' ] ],
			'notifications' => [
				'n1' => [ 'name' => 'Off', 'isActive' => false, 'toType' => 'email', 'to' => 'x@example.com' ],
				'n2' => [ 'name' => 'Admin', 'toType' => 'email', 'to' => '{admin_email}', 'subject' => 'New: {form_title} {Email:1}', 'message' => '{all_fields} {ip}' ],
				'n3' => [ 'name' => 'Visitor', 'toType' => 'field', 'to' => '1', 'subject' => 'Hi', 'message' => 'Thanks {Name (First):2.3}' ],
				'n4' => [ 'name' => 'Third', 'toType' => 'email', 'to' => 'y@example.com' ],
			],
		] )['settings'];
		$this->assertSame( 'Thank you', $out['success_message'] );
		$this->assertSame( [ 'save-to-database', 'email', 'email2' ], $out['submit_actions'] );
		$this->assertSame( get_option( 'admin_email' ), $out['email_to'] );
		$this->assertSame( 'New: Order [field id="f_1"]', $out['email_subject'] );
		$this->assertSame( '[all-fields]', $out['email_content'] );
		$this->assertSame( '[field id="f_1"]', $out['email_to_2'] );
		$this->assertSame( 'Thanks [field id="f_2_3"]', $out['email_content_2'] );
		$this->assertSame( 'Send it', $out['button_text'] );

		$out = $this->convert( $field, [ 'confirmations' => [ [ 'type' => 'redirect', 'url' => 'https://example.com/thanks' ] ] ] )['settings'];
		$this->assertSame( 'https://example.com/thanks', $out['redirect_to'] );
		$out = $this->convert( $field, [ 'confirmations' => [ [ 'type' => 'redirect', 'url' => 'javascript:alert(1)' ] ] ] )['settings'];
		$this->assertFalse( isset( $out['redirect_to'] ) );
	}

	public function test_nothing_leaks(): void {
		$out = $this->convert( [ [ 'id' => 1, 'type' => 'password', 'label' => 'Password' ], [ 'id' => 2, 'type' => 'text', 'label' => 'Name' ] ], [
			'notifications' => [ [ 'name' => 'Legal', 'toType' => 'email', 'to' => 'legal@example.com', 'message' => '{all_fields}', 'conditionalLogic' => [ 'rules' => [ [ 'fieldId' => 2 ] ] ] ] ],
		] );
		$this->assertSame( [ 'f_2' ], array_column( $out['settings']['form_fields'], 'custom_id' ) );
		$this->assertSame( [ 'save-to-database' ], $out['settings']['submit_actions'] );
		$this->assertNotContains( 'legal@example.com', wp_json_encode( $out ) );
		$this->assertSame( 2, count( $out['notes'] ) );
	}

	public function test_routes_need_rights(): void {
		foreach ( [ [ 'GET', '/gravity' ], [ 'POST', '/gravity/1/convert' ] ] as $route ) {
			wp_set_current_user( 0 );
			$this->assertSame( 401, rest_do_request( new \WP_REST_Request( $route[0], '/fnfe/v1' . $route[1] ) )->get_status(), $route[1] );
		}
	}
}
