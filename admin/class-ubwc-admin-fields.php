<?php
/**
 * Form controls for the campaign and rule editors, and the schema-driven saver.
 *
 * Every control is named `ubwc[key]` after a key of the model's schema(), so the
 * editor, the save handler and the model cannot drift apart.
 *
 * Every control this class draws is a working control. An add-on can add
 * fields of its own through the `ubwc_timer_schema` and `ubwc_rule_schema`
 * filters and the `ubwc_*_metabox_*` actions, and controls of its own through
 * `ubwc_admin_field_control_{type}`.
 *
 * @package UrgencyBoostForWooCommerce
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class UBWC_Admin_Fields {

	/**
	 * Open a tabbed settings panel.
	 *
	 * @param string $id   Panel id (remembers the active tab per screen).
	 * @param array  $tabs slug => array( label, icon (dashicon) ).
	 */
	public static function panel_open( $id, $tabs ) {
		echo '<div class="ubwc-panel" data-ubwc-panel="' . esc_attr( $id ) . '">';
		echo '<ul class="ubwc-panel__nav" role="tablist">';
		$first = true;
		foreach ( $tabs as $slug => $tab ) {
			printf(
				'<li role="presentation"><button type="button" role="tab" class="ubwc-panel__tab%1$s" data-ubwc-tab="%2$s" aria-selected="%3$s"><span class="dashicons %4$s" aria-hidden="true"></span><span class="ubwc-panel__tab-label">%5$s</span></button></li>',
				$first ? ' is-active' : '',
				esc_attr( $slug ),
				$first ? 'true' : 'false',
				esc_attr( isset( $tab['icon'] ) ? $tab['icon'] : 'dashicons-admin-generic' ),
				esc_html( $tab['label'] )
			);
			$first = false;
		}
		echo '</ul><div class="ubwc-panel__body">';
	}

	public static function panel_close() {
		echo '</div></div>';
	}

	/**
	 * @param string $slug
	 * @param string $title
	 * @param string $intro Optional one-line explanation.
	 */
	public static function section_open( $slug, $title, $intro = '' ) {
		printf( '<section class="ubwc-panel__section" data-ubwc-section="%s" role="tabpanel">', esc_attr( $slug ) );
		printf( '<header class="ubwc-panel__head"><h3>%s</h3>', esc_html( $title ) );
		if ( '' !== $intro ) {
			printf( '<p>%s</p>', esc_html( $intro ) );
		}
		echo '</header>';
	}

	public static function section_close() {
		echo '</section>';
	}

	/**
	 * A collapsible group inside a section (Appearance uses these).
	 *
	 * @param string $title
	 * @param bool   $open
	 */
	public static function group_open( $title, $open = false ) {
		printf(
			'<details class="ubwc-group"%s><summary class="ubwc-group__title">%s</summary><div class="ubwc-group__body">',
			$open ? ' open' : '',
			esc_html( $title )
		);
	}

	public static function group_close() {
		echo '</div></details>';
	}

	/**
	 * Render one labelled control row.
	 *
	 * Keys: key, label, type, value, options, desc, show_if, attrs, suffix,
	 * placeholder, class.
	 *
	 * @param array $f
	 */
	public static function row( $f ) {
		$f = wp_parse_args(
			$f,
			array(
				'key'         => '',
				'label'       => '',
				'type'        => 'text',
				'value'       => '',
				'options'     => array(),
				'desc'        => '',
				'show_if'     => '',
				'attrs'       => array(),
				'suffix'      => '',
				'placeholder' => '',
				'class'       => '',
				'group'       => false,
			)
		);

		/**
		 * Filter: adjust a settings row before it is rendered.
		 *
		 * An add-on uses this to extend a control it does not own, for instance to
		 * add an option to a `select`, `radio` or `segmented` row. `$f['key']`
		 * identifies the row.
		 *
		 * @param array $f The row definition.
		 */
		$f = (array) apply_filters( 'ubwc_admin_field_row', $f );

		$id = 'ubwc_' . $f['key'];

		printf(
			'<div class="ubwc-field ubwc-field--%1$s%2$s"%3$s>',
			esc_attr( $f['type'] ),
			'' !== $f['class'] ? ' ' . esc_attr( $f['class'] ) : '',
			'' !== $f['show_if'] ? ' data-ubwc-show-if="' . esc_attr( $f['show_if'] ) . '"' : ''
		);

		echo '<div class="ubwc-field__label">';
		if ( '' !== $f['label'] ) {
			$is_group = ! empty( $f['group'] ) || in_array( $f['type'], array( 'radio', 'segmented', 'duration', 'checkboxes' ), true );
			printf(
				$is_group ? '<span class="ubwc-field__name">%1$s</span>' : '<label class="ubwc-field__name" for="%2$s">%1$s</label>',
				esc_html( $f['label'] ),
				esc_attr( $id )
			);
		}
		echo '</div><div class="ubwc-field__control">';

		self::control( $f, $id );

		if ( '' !== $f['desc'] ) {
			printf( '<p class="ubwc-field__desc">%s</p>', wp_kses( $f['desc'], array( 'code' => array(), 'strong' => array(), 'em' => array(), 'a' => array( 'href' => array(), 'target' => array(), 'rel' => array() ) ) ) );
		}

		echo '</div></div>';
	}

	/**
	 * The input element(s) for a row.
	 *
	 * @param array  $f
	 * @param string $id
	 */
	private static function control( $f, $id ) {
		$name = 'ubwc[' . $f['key'] . ']';

		switch ( $f['type'] ) {
			case 'toggle':
				printf(
					'<label class="ubwc-toggle"><input type="checkbox" id="%1$s" name="%2$s" value="yes"%3$s /><span class="ubwc-toggle__track" aria-hidden="true"></span><span class="ubwc-toggle__text">%4$s</span></label>',
					esc_attr( $id ),
					esc_attr( $name ),
					checked( (bool) $f['value'], true, false ),
					esc_html( '' !== $f['placeholder'] ? $f['placeholder'] : '' )
				);
				break;

			case 'segmented':
			case 'radio':
				echo '<div class="ubwc-' . esc_attr( $f['type'] ) . '" role="radiogroup">';
				foreach ( $f['options'] as $value => $label ) {
					printf(
						'<label class="ubwc-%1$s__option"><input type="radio" name="%2$s" value="%3$s"%4$s /><span>%5$s</span></label>',
						esc_attr( $f['type'] ),
						esc_attr( $name ),
						esc_attr( $value ),
						checked( (string) $f['value'], (string) $value, false ),
						esc_html( $label )
					);
				}
				echo '</div>';
				break;

			case 'select':
				printf( '<select id="%1$s" name="%2$s"', esc_attr( $id ), esc_attr( $name ) );
				self::print_attrs( $f['attrs'] );
				echo '>';
				foreach ( $f['options'] as $value => $label ) {
					printf(
						'<option value="%1$s"%2$s>%3$s</option>',
						esc_attr( (string) $value ),
						selected( (string) $f['value'], (string) $value, false ),
						esc_html( $label )
					);
				}
				echo '</select>';
				break;

			case 'number':
				printf(
					'<span class="ubwc-input-wrap"><input type="number" id="%1$s" name="%2$s" value="%3$s" class="small-text"',
					esc_attr( $id ),
					esc_attr( $name ),
					esc_attr( (string) $f['value'] )
				);
				self::print_attrs( $f['attrs'] );
				echo ' />';
				if ( '' !== $f['suffix'] ) {
					printf( '<span class="ubwc-input-suffix">%s</span>', esc_html( $f['suffix'] ) );
				}
				echo '</span>';
				break;

			case 'datetime':
				printf(
					'<input type="datetime-local" id="%1$s" name="%2$s" value="%3$s" />',
					esc_attr( $id ),
					esc_attr( $name ),
					esc_attr( str_replace( ' ', 'T', (string) $f['value'] ) )
				);
				break;

			case 'color':
				printf(
					'<input type="text" id="%1$s" name="%2$s" value="%3$s" class="ubwc-color" data-default-color="" />',
					esc_attr( $id ),
					esc_attr( $name ),
					esc_attr( (string) $f['value'] )
				);
				break;

			case 'products':
				printf(
					'<select id="%1$s" name="%2$s[]" class="wc-product-search" multiple="multiple" style="width:100%%" data-placeholder="%3$s" data-action="woocommerce_json_search_products_and_variations">',
					esc_attr( $id ),
					esc_attr( $name ),
					esc_attr__( 'Search for a product…', 'easy-discounts-header-countdown' )
				);
				foreach ( (array) $f['value'] as $product_id ) {
					$product = wc_get_product( (int) $product_id );
					if ( $product ) {
						printf( '<option value="%1$d" selected="selected">%2$s</option>', (int) $product_id, esc_html( html_entity_decode( wp_strip_all_tags( $product->get_formatted_name() ), ENT_QUOTES, 'UTF-8' ) ) );
					}
				}
				echo '</select>';
				break;

			case 'categories':
				$choices = self::category_choices();
				printf(
					'<select id="%1$s" name="%2$s[]" class="wc-enhanced-select" multiple="multiple" style="width:100%%" data-placeholder="%3$s">',
					esc_attr( $id ),
					esc_attr( $name ),
					esc_attr( '' !== $f['placeholder'] ? $f['placeholder'] : __( 'Choose…', 'easy-discounts-header-countdown' ) )
				);
				$selected = array_map( 'intval', (array) $f['value'] );
				foreach ( $choices as $choice_id => $label ) {
					printf( '<option value="%1$d"%2$s>%3$s</option>', (int) $choice_id, selected( in_array( (int) $choice_id, $selected, true ), true, false ), esc_html( $label ) );
				}
				echo '</select>';
				break;

			case 'checkboxes':
				echo '<div class="ubwc-checkboxes">';
				foreach ( $f['options'] as $value => $label ) {
					printf(
						'<label><input type="checkbox" name="%1$s[]" value="%2$s"%3$s /> %4$s</label>',
						esc_attr( $name ),
						esc_attr( (string) $value ),
						checked( in_array( (string) $value, array_map( 'strval', (array) $f['value'] ), true ), true, false ),
						esc_html( $label )
					);
				}
				echo '</div>';
				break;

			case 'duration':
				// $f['value'] is prefix => array( unit => value ); $f['key'] is the key prefix.
				echo '<div class="ubwc-duration">';
				$units = array(
					'days'    => __( 'Days', 'easy-discounts-header-countdown' ),
					'hours'   => __( 'Hours', 'easy-discounts-header-countdown' ),
					'minutes' => __( 'Minutes', 'easy-discounts-header-countdown' ),
					'seconds' => __( 'Seconds', 'easy-discounts-header-countdown' ),
				);
				foreach ( (array) $f['value'] as $unit => $unit_value ) {
					printf(
						'<label class="ubwc-duration__unit"><input type="number" min="0" max="%1$d" name="ubwc[%2$s_%3$s]" value="%4$d" /><span>%5$s</span></label>',
						'days' === $unit ? 365 : ( 'hours' === $unit ? 23 : 59 ),
						esc_attr( $f['key'] ),
						esc_attr( $unit ),
						(int) $unit_value,
						esc_html( isset( $units[ $unit ] ) ? $units[ $unit ] : $unit )
					);
				}
				echo '</div>';
				break;

			default:
				if ( ! in_array( $f['type'], array( 'text', 'url' ), true ) && has_action( 'ubwc_admin_field_control_' . $f['type'] ) ) {
					/**
					 * Action: draw a control of a type added by an add-on.
					 *
					 * @param array  $f    The row definition.
					 * @param string $id   Element id for the control.
					 * @param string $name Form field name.
					 */
					do_action( 'ubwc_admin_field_control_' . $f['type'], $f, $id, $name );
					break;
				}
				printf(
					'<input type="%1$s" id="%2$s" name="%3$s" value="%4$s" class="regular-text" placeholder="%5$s"',
					'url' === $f['type'] ? 'url' : 'text',
					esc_attr( $id ),
					esc_attr( $name ),
					esc_attr( (string) $f['value'] ),
					esc_attr( $f['placeholder'] )
				);
				self::print_attrs( $f['attrs'] );
				echo ' />';
				break;
		}
	}

	/**
	 * Print extra HTML attributes (min, max, step…), each escaped as it is printed.
	 *
	 * @param array $attrs name => value.
	 */
	private static function print_attrs( $attrs ) {
		foreach ( (array) $attrs as $name => $value ) {
			printf( ' %1$s="%2$s"', esc_attr( sanitize_key( $name ) ), esc_attr( (string) $value ) );
		}
	}

	/**
	 * @return array<int,string>
	 */
	public static function category_choices() {
		$terms = get_terms(
			array(
				'taxonomy'   => 'product_cat',
				'hide_empty' => false,
				'number'     => 500,
			)
		);
		$out = array();
		if ( ! is_wp_error( $terms ) ) {
			foreach ( $terms as $term ) {
				$out[ (int) $term->term_id ] = $term->name;
			}
		}
		return $out;
	}

	/* ---------------------------------------------------------------------
	 * Saving
	 * ------------------------------------------------------------------ */

	/**
	 * Validate and store every schema field present in the submitted form.
	 *
	 * @param int   $post_id
	 * @param array $schema
	 * @param array $input   Unslashed form values.
	 */
	public static function save_schema( $post_id, $schema, $input ) {
		foreach ( $schema as $key => $field ) {
			if ( in_array( $field['type'], array( 'actions', 'tiers' ), true ) ) {
				continue; // Structured fields are saved by their owners.
			}

			$present = array_key_exists( $key, $input );
			$raw     = $present ? $input[ $key ] : null;

			switch ( $field['type'] ) {
				case 'bool':
					$value = ! empty( $raw ) ? 'yes' : 'no';
					break;

				case 'int':
					if ( ! $present ) {
						continue 2;
					}
					$value = UBWC_Helpers::clamp_int( $raw, isset( $field['min'] ) ? $field['min'] : PHP_INT_MIN, isset( $field['max'] ) ? $field['max'] : PHP_INT_MAX );
					break;

				case 'float':
					if ( ! $present ) {
						continue 2;
					}
					$value = (float) wc_format_decimal( $raw );
					if ( isset( $field['min'] ) ) {
						$value = max( (float) $field['min'], $value );
					}
					if ( isset( $field['max'] ) ) {
						$value = min( (float) $field['max'], $value );
					}
					break;

				case 'enum':
					if ( ! $present ) {
						continue 2;
					}
					$value = sanitize_key( (string) $raw );
					if ( ! in_array( $value, $field['options'], true ) ) {
						continue 2;
					}
					break;

				case 'datetime':
					if ( ! $present ) {
						continue 2;
					}
					$value = UBWC_Helpers::sanitize_datetime_local( $raw );
					break;

				case 'color':
					if ( ! $present ) {
						continue 2;
					}
					$value = UBWC_Helpers::sanitize_hex_color( $raw );
					break;

				case 'url':
					if ( ! $present ) {
						continue 2;
					}
					$value = esc_url_raw( trim( (string) $raw ) );
					break;

				case 'ids':
					$value = UBWC_Helpers::id_list( $present ? $raw : array() );
					break;

				case 'roles':
					$available   = array_keys( wp_roles()->get_names() );
					$available[] = 'guest';
					$value       = array_values( array_intersect( array_map( 'sanitize_key', (array) ( $present ? $raw : array() ) ), $available ) );
					break;

				case 'text':
					if ( ! $present ) {
						continue 2;
					}
					$value = sanitize_textarea_field( (string) $raw );
					break;

				case 'string':
					if ( ! $present ) {
						continue 2;
					}
					$value = sanitize_text_field( (string) $raw );
					break;

				default:
					/**
					 * Filter: sanitise a field of a type added by an add-on.
					 *
					 * Return the clean value, or null to leave the stored value as it is.
					 *
					 * @param mixed  $value   Default null.
					 * @param mixed  $raw     The submitted value, or null when the form did not send the field.
					 * @param array  $field   The schema entry.
					 * @param string $key     The field key.
					 * @param bool   $present Whether the form sent the field.
					 */
					$value = apply_filters( 'ubwc_sanitize_field', null, $raw, $field, $key, $present );
					if ( null === $value ) {
						continue 2;
					}
					break;
			}

			update_post_meta( $post_id, '_ubwc_' . $key, $value );
		}
	}

	/**
	 * Common guards for a metabox save.
	 *
	 * @param int     $post_id
	 * @param WP_Post $post
	 * @param string  $post_type
	 * @param string  $nonce_field
	 * @param string  $nonce_action
	 * @return array|null The unslashed `ubwc` input, or null to abort.
	 */
	public static function verified_input( $post_id, $post, $post_type, $nonce_field, $nonce_action ) {
		if ( ! isset( $_POST[ $nonce_field ] ) ) {
			return null;
		}
		if ( ! wp_verify_nonce( sanitize_key( wp_unslash( $_POST[ $nonce_field ] ) ), $nonce_action ) ) {
			return null;
		}
		if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
			return null;
		}
		if ( wp_is_post_revision( $post_id ) || ! current_user_can( 'manage_woocommerce' ) || ! current_user_can( 'edit_post', $post_id ) ) {
			return null;
		}
		if ( ! $post instanceof WP_Post || $post_type !== $post->post_type ) {
			return null;
		}
		if ( ! isset( $_POST['ubwc'] ) || ! is_array( $_POST['ubwc'] ) ) {
			return null;
		}
		// Shallow sanitize here (textarea-safe, so multi-line values keep their line
		// breaks); every field is re-validated against its declared type in save_schema().
		return map_deep( wp_unslash( $_POST['ubwc'] ), 'sanitize_textarea_field' );
	}
}
