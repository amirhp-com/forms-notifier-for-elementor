<?php
/**
 * Gravity Forms to Elementor.
 *
 * @package FormsNotifier
 */

namespace AmirhpCom\FormsNotifier\Elementor;

defined( 'ABSPATH' ) || exit;

/**
 * Turns the definition of a Gravity Forms form into the settings of the Form widget of Elementor Pro and saves them as a
 * new Elementor template. The Gravity form, its entries and the pages that show it are never changed.
 */
final class GravityConverter {

	/** Fields with the same meaning on both sides. */
	private const TYPES = [
		'text'         => 'text',
		'email'        => 'email',
		'phone'        => 'tel',
		'textarea'     => 'textarea',
		'number'       => 'number',
		'select'       => 'select',
		'multiselect'  => 'select',
		'radio'        => 'radio',
		'checkbox'     => 'checkbox',
		'multi_choice' => 'checkbox',
		'website'      => 'url',
		'date'         => 'date',
		'time'         => 'time',
		'fileupload'   => 'upload',
		'consent'      => 'acceptance',
		'hidden'       => 'hidden',
		'html'         => 'html',
		'section'      => 'html',
		'page'         => 'step',
		'post_title'   => 'text',
		'post_excerpt' => 'textarea',
		'post_content' => 'textarea',
	];

	/** Fields made of several inputs that become one field each. */
	private const PARTS = [ 'name', 'address' ];

	/** Column widths Elementor offers. */
	private const WIDTHS = [ 100, 80, 75, 70, 66, 60, 50, 40, 33, 30, 25, 20 ];

	/** @var array<int,array{field:string,text:string}> what needs a look */
	private $notes = [];

	/** @var array<string,true> ids in use */
	private $ids = [];

	/** Both plugins are active. */
	public static function is_available(): bool {
		return class_exists( '\GFAPI' ) && defined( 'ELEMENTOR_PRO_VERSION' ) && class_exists( '\Elementor\Plugin' );
	}

	/**
	 * Forms that can be converted.
	 *
	 * @return array[] id, title, fields
	 */
	public static function forms(): array {
		$out = [];
		foreach ( self::is_available() ? (array) \GFAPI::get_forms( null, false, 'title' ) : [] as $form ) {
			$out[] = [
				'id'     => (int) ( $form['id'] ?? 0 ),
				'title'  => wp_strip_all_tags( (string) ( $form['title'] ?? '' ) ),
				'active' => ! empty( $form['is_active'] ),
				'fields' => count( (array) ( $form['fields'] ?? [] ) ),
			];
		}
		return $out;
	}

	/**
	 * Save a form as a new template in the Elementor library.
	 *
	 * @param int $form_id Gravity Forms id.
	 * @return array{post_id:int,element_id:string,title:string,notes:array}|\WP_Error
	 */
	public static function create( int $form_id ) {
		$form = self::is_available() ? \GFAPI::get_form( $form_id ) : false;
		if ( ! is_array( $form ) ) {
			return new \WP_Error( 'fnfe_not_found', __( 'This form does not exist any more.', 'blackswan-forms-notifier-for-elementor' ), [ 'status' => 404 ] );
		}
		$result = ( new self() )->convert( $form );
		if ( ! $result['settings']['form_fields'] ) {
			return new \WP_Error( 'fnfe_nothing_to_convert', __( 'This form has no field that Elementor knows.', 'blackswan-forms-notifier-for-elementor' ), [ 'status' => 400 ] );
		}

		$elementor  = \Elementor\Plugin::$instance;
		$element_id = self::element_id();
		$widget     = [
			'id'         => $element_id,
			'elType'     => 'widget',
			'widgetType' => 'form',
			'settings'   => $result['settings'],
			'elements'   => [],
		];
		$container  = isset( $elementor->experiments ) && $elementor->experiments->is_feature_active( 'container' );
		$elements   = [
			[
				'id'       => self::element_id(),
				'elType'   => $container ? 'container' : 'section',
				'settings' => [],
				'elements' => $container ? [ $widget ] : [
					[
						'id'       => self::element_id(),
						'elType'   => 'column',
						'settings' => [ '_column_size' => 100 ],
						'elements' => [ $widget ],
					],
				],
			],
		];
		$document   = $elementor->documents->create(
			$container ? 'container' : 'section',
			[
				'post_title'  => $result['settings']['form_name'],
				'post_status' => 'publish',
			]
		);
		if ( is_wp_error( $document ) ) {
			return $document;
		}
		$post_id = (int) $document->get_main_id();
		if ( ! $document->save( [ 'elements' => $elements ] ) ) {
			wp_delete_post( $post_id, true );
			return new \WP_Error( 'fnfe_not_saved', __( 'Elementor did not save the template.', 'blackswan-forms-notifier-for-elementor' ), [ 'status' => 500 ] );
		}
		return [
			'post_id'    => $post_id,
			'element_id' => $element_id,
			'title'      => $result['settings']['form_name'],
			'notes'      => $result['notes'],
		];
	}

	/**
	 * Widget settings of a form.
	 *
	 * @param array $form Form of Gravity Forms.
	 * @return array{settings:array,notes:array}
	 */
	public function convert( array $form ): array {
		$this->notes = [];
		$this->ids   = [];

		$rows = [];
		foreach ( (array) ( $form['fields'] ?? [] ) as $field ) {
			$rows = array_merge( $rows, $this->field( $field ) );
		}
		if ( $rows && ! empty( $form['enableHoneypot'] ) ) {
			$rows[] = $this->row( 'website_check', 'honeypot', '' );
		}

		$title    = trim( wp_strip_all_tags( (string) ( $form['title'] ?? '' ) ) );
		$settings = [
			'form_name'      => $title === '' ? 'Form' : $title,
			'form_fields'    => $rows,
			'button_text'    => $this->button( $form['button'] ?? [] ),
			'button_width'   => '100',
			'show_labels'    => 'true',
			'mark_required'  => 'yes',
			'submit_actions' => [ 'save-to-database' ],
		];
		$settings = $this->confirmation( (array) ( $form['confirmations'] ?? [] ), $settings );
		$settings = $this->notifications( (array) ( $form['notifications'] ?? [] ), $settings, $title );
		return [
			'settings' => $settings,
			'notes'    => $this->notes,
		];
	}

	/**
	 * Rows of one field.
	 *
	 * @param array|\ArrayAccess $f Field.
	 * @return array[]
	 */
	private function field( $f ): array {
		$type  = (string) ( $f['type'] ?? '' );
		$label = trim( wp_strip_all_tags( (string) ( $f['label'] ?? '' ) ) );
		if ( $type === 'captcha' ) {
			$this->note( $label, __( 'Captcha is not copied. Add the reCAPTCHA field of Elementor if you need it.', 'blackswan-forms-notifier-for-elementor' ) );
			return [];
		}
		if ( $type === 'password' ) {
			// Gravity Forms does not keep passwords; Elementor would store and email them as text.
			$this->note( $label, __( 'Password fields are left out: Elementor would store and email the password as plain text.', 'blackswan-forms-notifier-for-elementor' ) );
			return [];
		}
		if ( in_array( (string) ( $f['visibility'] ?? '' ), [ 'administrative' ], true ) ) {
			$this->note( $label, __( 'Visitors never saw this field, so it is left out.', 'blackswan-forms-notifier-for-elementor' ) );
			return [];
		}
		if ( ! empty( $f['conditionalLogic'] ) ) {
			$this->note( $label, __( 'Elementor has no conditional logic: this field is always shown.', 'blackswan-forms-notifier-for-elementor' ) );
		}
		if ( in_array( $type, self::PARTS, true ) ) {
			return $this->parts( $f );
		}
		if ( ! isset( self::TYPES[ $type ] ) ) {
			/* translators: %s: field type of Gravity Forms */
			$this->note( $label, sprintf( __( 'Elementor has no field like "%s", so it is left out.', 'blackswan-forms-notifier-for-elementor' ), $type ) );
			return [];
		}

		$row                 = $this->row( 'f_' . (int) ( $f['id'] ?? 0 ), self::TYPES[ $type ], $label );
		$row['width']        = $this->width( $f );
		$row['width_mobile'] = '100';
		$row['placeholder']  = (string) ( $f['placeholder'] ?? '' );
		if ( ! empty( $f['isRequired'] ) ) {
			$row['required'] = 'true';
		}
		$row = $this->value( $row, (string) ( $f['defaultValue'] ?? '' ), $label );
		if ( trim( (string) ( $f['description'] ?? '' ) ) !== '' && ! in_array( $type, [ 'section', 'consent' ], true ) ) {
			$this->note( $label, __( 'Elementor fields have no help text. Add it to the label or the placeholder.', 'blackswan-forms-notifier-for-elementor' ) );
		}

		switch ( $type ) {
			case 'textarea':
			case 'post_content':
			case 'post_excerpt':
				$row['rows'] = [
					'small' => 3,
					'large' => 8,
				][ $f['size'] ?? '' ] ?? 5;
				break;
			case 'number':
				$row['field_min'] = (string) ( $f['rangeMin'] ?? '' );
				$row['field_max'] = (string) ( $f['rangeMax'] ?? '' );
				break;
			case 'select':
			case 'multiselect':
			case 'radio':
			case 'checkbox':
			case 'multi_choice':
				$row = $this->choices( $row, $f, $label );
				break;
			case 'fileupload':
				$row['file_sizes'] = (string) max( 0, (int) ( $f['maxFileSize'] ?? 0 ) );
				if ( $row['file_sizes'] === '0' ) {
					unset( $row['file_sizes'] );
				}
				$row['file_types'] = implode( ',', array_filter( array_map( 'trim', explode( ',', str_replace( '.', '', (string) ( $f['allowedExtensions'] ?? '' ) ) ) ) ) );
				if ( ! empty( $f['multipleFiles'] ) ) {
					$row['allow_multiple_upload'] = 'yes';
					$row['max_files']             = (string) ( $f['maxFiles'] ?? '' );
				}
				break;
			case 'consent':
				$row['acceptance_text'] = wp_kses_post( (string) ( $f['checkboxLabel'] ?? '' ) );
				break;
			case 'html':
				$row['field_html'] = wp_kses_post( (string) ( $f['content'] ?? '' ) );
				break;
			case 'section':
				$text              = trim( (string) ( $f['description'] ?? '' ) );
				$row['field_html'] = '<h3>' . esc_html( $label ) . '</h3>' . ( $text === '' ? '' : '<p>' . wp_kses_post( $text ) . '</p>' );
				break;
		}
		return [ $row ];
	}

	/**
	 * One row per visible input of a name or an address.
	 *
	 * @param array|\ArrayAccess $f Field.
	 * @return array[]
	 */
	private function parts( $f ): array {
		$inputs = [];
		foreach ( (array) ( $f['inputs'] ?? [] ) as $input ) {
			if ( empty( $input['isHidden'] ) ) {
				$inputs[] = $input;
			}
		}
		$label = trim( wp_strip_all_tags( (string) ( $f['label'] ?? '' ) ) );
		if ( ! $inputs ) {
			// The simple format of old forms has no inputs.
			$inputs = [
				[
					'id'    => (string) ( $f['id'] ?? 0 ),
					'label' => $label,
				],
			];
		}
		$out = [];
		foreach ( $inputs as $input ) {
			$own = trim( wp_strip_all_tags( (string) ( $input['customLabel'] ?? '' ) ) );
			$own = $own === '' ? trim( wp_strip_all_tags( (string) ( $input['label'] ?? '' ) ) ) : $own;
			$row = $this->row( 'f_' . str_replace( '.', '_', (string) ( $input['id'] ?? '' ) ), 'text', $own === '' ? $label : $own );

			$row['width']        = count( $inputs ) > 1 ? '50' : $this->width( $f );
			$row['width_mobile'] = '100';
			$row['placeholder']  = (string) ( $input['placeholder'] ?? '' );
			if ( ! empty( $f['isRequired'] ) ) {
				$row['required'] = 'true';
			}
			if ( ! empty( $input['choices'] ) ) {
				$row['field_type'] = 'select';
				$row               = $this->choices( $row, $input, $label );
			}
			$out[] = $this->value( $row, (string) ( $input['defaultValue'] ?? '' ), $label );
		}
		return $out;
	}

	/**
	 * Options of a choice field.
	 *
	 * @param array              $row   Row.
	 * @param array|\ArrayAccess $f     Field or input.
	 * @param string             $label Label for notes.
	 */
	private function choices( array $row, $f, string $label ): array {
		$lines    = [];
		$selected = [];
		foreach ( (array) ( $f['choices'] ?? [] ) as $choice ) {
			$text  = trim( str_replace( [ '|', "\r", "\n" ], [ '/', '', ' ' ], wp_strip_all_tags( (string) ( $choice['text'] ?? '' ) ) ) );
			$value = trim( str_replace( [ '|', "\r", "\n" ], [ '/', '', ' ' ], (string) ( $choice['value'] ?? '' ) ) );
			if ( $text === '' ) {
				continue;
			}
			$lines[] = $value === '' || $value === $text ? $text : $text . '|' . $value;
			if ( ! empty( $choice['isSelected'] ) ) {
				$selected[] = $value === '' ? $text : $value;
			}
		}
		$row['field_options'] = implode( "\n", $lines );
		if ( $selected ) {
			$row['field_value'] = implode( ',', $selected );
		}
		if ( ( $f['type'] ?? '' ) === 'multiselect' ) {
			$row['allow_multiple'] = 'true';
		}
		if ( ! empty( $f['enableOtherChoice'] ) ) {
			$this->note( $label, __( 'The choice "Other" with its own text is not copied.', 'blackswan-forms-notifier-for-elementor' ) );
		}
		if ( $row['field_type'] === 'checkbox' && isset( $row['required'] ) ) {
			unset( $row['required'] );
			$this->note( $label, __( 'Elementor cannot make checkboxes required.', 'blackswan-forms-notifier-for-elementor' ) );
		}
		return $row;
	}

	/**
	 * Default value; two merge tags have a dynamic tag in Elementor.
	 *
	 * @param array  $row   Row.
	 * @param string $value Default value of Gravity Forms.
	 * @param string $label Label for notes.
	 */
	private function value( array $row, string $value, string $label ): array {
		$value = trim( $value );
		$tags  = [
			'{embed_post:post_title}' => 'post-title',
			'{embed_url}'             => 'post-url',
		];
		if ( isset( $tags[ $value ] ) ) {
			$row['__dynamic__'] = [ 'field_value' => sprintf( '[elementor-tag id="%1$s" name="%2$s" settings="%3$s"]', self::element_id(), $tags[ $value ], rawurlencode( '{}' ) ) ];
			return $row;
		}
		if ( preg_match( '/\{[^{}]+\}/', $value ) ) {
			/* translators: %s: default value with a merge tag of Gravity Forms */
			$this->note( $label, sprintf( __( 'The default value %s has no counterpart. Choose a dynamic tag in Elementor.', 'blackswan-forms-notifier-for-elementor' ), $value ) );
			return $row;
		}
		if ( $value !== '' ) {
			$row['field_value'] = $value;
		}
		return $row;
	}

	/**
	 * Default confirmation: a message or a redirect.
	 *
	 * @param array $all      Confirmations.
	 * @param array $settings Widget settings.
	 */
	private function confirmation( array $all, array $settings ): array {
		$chosen = null;
		foreach ( $all as $item ) {
			if ( is_array( $item ) && ( ! empty( $item['isDefault'] ) || $chosen === null ) ) {
				$chosen = $item;
			}
		}
		if ( count( $all ) > 1 ) {
			$this->note( '', __( 'Only the default confirmation is copied.', 'blackswan-forms-notifier-for-elementor' ) );
		}
		$type = (string) ( $chosen['type'] ?? '' );
		$url  = $type === 'page' ? (string) get_permalink( (int) ( $chosen['pageId'] ?? 0 ) ) : ( $type === 'redirect' ? (string) ( $chosen['url'] ?? '' ) : '' );
		$url  = esc_url_raw( $url, [ 'http', 'https' ] );
		if ( $url !== '' ) {
			$settings['submit_actions'][] = 'redirect';
			$settings['redirect_to']      = $url;
		} elseif ( $type === 'message' ) {
			$text = trim( (string) preg_replace( '/\s+/', ' ', wp_strip_all_tags( (string) ( $chosen['message'] ?? '' ) ) ) );
			if ( $text !== '' && strpos( $text, '{' ) === false ) {
				$settings['custom_messages'] = 'yes';
				$settings['success_message'] = $text;
			}
		}
		return $settings;
	}

	/**
	 * The first two active emails.
	 *
	 * @param array  $all      Notifications.
	 * @param array  $settings Widget settings.
	 * @param string $title    Form title.
	 */
	private function notifications( array $all, array $settings, string $title ): array {
		$slots = [ '', '_2' ];
		foreach ( $all as $item ) {
			if ( ! is_array( $item ) || ( isset( $item['isActive'] ) && ! $item['isActive'] ) || ! in_array( $item['event'] ?? 'form_submission', [ '', 'form_submission' ], true ) ) {
				continue;
			}
			$name = trim( wp_strip_all_tags( (string) ( $item['name'] ?? '' ) ) );
			if ( ! empty( $item['conditionalLogic'] ) ) {
				// Without its condition the email would reach people who must not get every entry.
				/* translators: %s: name of a notification */
				$this->note( '', sprintf( __( 'The email "%s" has a condition, so it is not copied: Elementor would send it every time.', 'blackswan-forms-notifier-for-elementor' ), $name ) );
				continue;
			}
			$type = (string) ( $item['toType'] ?? 'email' );
			$to   = $type === 'field' ? '[field id="f_' . (int) ( $item['to'] ?? 0 ) . '"]' : $this->merge( (string) ( $item['to'] ?? '' ), $title );
			if ( ! in_array( $type, [ 'email', 'field' ], true ) || $to === '' || ! $slots ) {
				/* translators: %s: name of a notification */
				$this->note( '', sprintf( __( 'The email "%s" is not copied.', 'blackswan-forms-notifier-for-elementor' ), $name ) );
				continue;
			}
			$slot                                     = array_shift( $slots );
			$settings['submit_actions'][]             = $slot === '' ? 'email' : 'email2';
			$settings[ 'email_to' . $slot ]           = $to;
			$settings[ 'email_subject' . $slot ]      = $this->merge( (string) ( $item['subject'] ?? '' ), $title );
			$settings[ 'email_content' . $slot ]      = $this->merge( wp_kses_post( (string) ( $item['message'] ?? '' ) ), $title );
			$settings[ 'email_from_name' . $slot ]    = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
			$settings[ 'email_content_type' . $slot ] = 'html';
		}
		return $settings;
	}

	/**
	 * Merge tags as shortcodes of Elementor.
	 *
	 * @param string $text  Text.
	 * @param string $title Form title.
	 */
	private function merge( string $text, string $title ): string {
		$text = str_replace( [ '{all_fields}', '{form_title}', '{admin_email}' ], [ '[all-fields]', $title, (string) get_option( 'admin_email' ) ], $text );
		$text = (string) preg_replace_callback(
			'/\{[^{}]*:(\d+(?:\.\d+)?)(?::[^{}]*)?\}/',
			static function ( array $m ): string {
				return '[field id="f_' . str_replace( '.', '_', $m[1] ) . '"]';
			},
			$text
		);
		return trim( (string) preg_replace( '/\{[a-z_]+(?::[^{}]*)?\}/i', '', $text ) );
	}

	/**
	 * Text of the submit button.
	 *
	 * @param mixed $button Button.
	 */
	private function button( $button ): string {
		$text = is_array( $button ) ? trim( wp_strip_all_tags( (string) ( $button['text'] ?? '' ) ) ) : '';
		return $text === '' ? __( 'Send', 'blackswan-forms-notifier-for-elementor' ) : $text;
	}

	/**
	 * A repeater row.
	 *
	 * @param string $id    Wanted field id.
	 * @param string $type  Type of Elementor.
	 * @param string $label Label.
	 */
	private function row( string $id, string $type, string $label ): array {
		$base = $id;
		for ( $i = 2; isset( $this->ids[ $id ] ); $i++ ) {
			$id = $base . '_' . $i;
		}
		$this->ids[ $id ] = true;
		return [
			'_id'         => self::element_id(),
			'custom_id'   => $id,
			'field_type'  => $type,
			'field_label' => $label,
		];
	}

	/**
	 * Column width, from the 12 columns of Gravity Forms.
	 *
	 * @param array|\ArrayAccess $f Field.
	 */
	private function width( $f ): string {
		$span = (int) ( $f['layoutGridColumnSpan'] ?? 0 );
		if ( $span < 1 || $span > 12 ) {
			return '100';
		}
		$want = $span / 12 * 100;
		foreach ( self::WIDTHS as $width ) {
			if ( $width <= $want + 0.5 ) {
				return (string) $width;
			}
		}
		return '20';
	}

	/**
	 * Remember something the user should look at.
	 *
	 * @param string $field Label of the field, '' = the whole form.
	 * @param string $text  Text.
	 */
	private function note( string $field, string $text ): void {
		$this->notes[] = [
			'field' => $field,
			'text'  => $text,
		];
	}

	/** Id as Elementor writes it: seven hex characters. */
	private static function element_id(): string {
		return substr( bin2hex( random_bytes( 4 ) ), 0, 7 );
	}
}
