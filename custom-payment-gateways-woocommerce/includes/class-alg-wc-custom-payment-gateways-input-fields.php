<?php
/**
 * Custom Payment Gateways for WooCommerce - Input Fields Class
 *
 * @version 1.6.1
 * @since   1.3.0
 * @author  Imaginate Solutions
 * @package cpgw
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

use Automattic\WooCommerce\Utilities\OrderUtil;
use Automattic\WooCommerce\Internal\DataStores\Orders\CustomOrdersTableController;

if ( ! class_exists( 'Alg_WC_Custom_Payment_Gateways_Input_Fields' ) ) :

	/**
	 * Input Fields Class.
	 */
	class Alg_WC_Custom_Payment_Gateways_Input_Fields {

		/**
		 * Constructor.
		 *
		 * @version 1.6.1
		 * @since   1.3.0
		 * @todo    [dev] add option to pre-fill input fields on checkout with previous customer values (i.e. save it in customer meta)
		 */
		public function __construct() {
			add_action( 'woocommerce_after_checkout_validation', array( $this, 'check_required_input_fields' ), PHP_INT_MAX, 2 );
			add_action( 'woocommerce_checkout_update_order_meta', array( $this, 'add_input_fields_to_order_meta' ), PHP_INT_MAX, 2 );
			add_action( 'add_meta_boxes', array( $this, 'add_input_fields_meta_box' ), 10, 2 );
			add_action( 'woocommerce_order_details_after_order_table', array( $this, 'add_input_fields_to_order_details' ) );
			add_action( 'woocommerce_email_after_order_table', array( $this, 'add_input_fields_to_emails' ), 10, 4 );
			if ( 'yes' === get_option( 'alg_wc_cpg_input_fields_woe_enabled', 'no' ) ) {
				add_filter( 'woe_get_order_value__alg_wc_cpg_input_fields', array( $this, 'woe_process_input_fields' ), 10, 3 );
			}
		}

		/**
		 * Process input fields.
		 *
		 * @param mixed    $value Value.
		 * @param WC_Order $order Order Object.
		 * @param string   $field Field.
		 * @return mixed
		 * @version 1.6.1
		 * @since   1.6.1
		 */
		// phpcs:ignore
		public function woe_process_input_fields( $value, $order, $field ) {
			$order_id = $order->get_id();

			if ( ! $order_id ) {
				return $value;
			}

			$input_fields = $order->get_meta( '_alg_wc_cpg_input_fields', true );

			if ( ! is_array( $input_fields ) ) {
				return is_scalar( $input_fields ) ? esc_html( (string) $input_fields ) : '';
			}

			$template = get_option( 'alg_wc_cpg_input_fields_woe_template', '%title%: %value%' );
			$glue     = get_option( 'alg_wc_cpg_input_fields_woe_glue', ' | ' );
			$output   = array();

			foreach ( $input_fields as $field_title => $field_value ) {
				if ( ! is_scalar( $field_value ) ) {
					continue;
				}
				$output[] = strtr(
					$template,
					array(
						'%title%' => esc_html( $field_title ),
						'%value%' => esc_html( (string) $field_value ),
					)
				);
			}

			return implode( $glue, $output );
		}

		/**
		 * Get input fields output.
		 *
		 * @param array $fields    Saved field titles and values.
		 * @param array $templates Field templates and the optional plain-text flag.
		 * @return string
		 * @version 1.4.2
		 * @since   1.4.0
		 * @todo    [dev] (optionally) do not output on empty value
		 */
		public function get_input_fields_output( $fields, $templates ) {
			if ( ! is_array( $fields ) ) {
				return '';
			}

			$fields_html = '';
			$plain_text  = ! empty( $templates['plain_text'] );
			foreach ( $fields as $title => $value ) {
				if ( ! is_scalar( $value ) ) {
					continue;
				}

				$display_title = $plain_text ? alg_wc_custom_payment_gateways_sanitize_input_field( $title ) : esc_html( $title );
				$display_value = $plain_text
					? alg_wc_custom_payment_gateways_sanitize_input_field( $value, true )
					: wpautop( esc_html( (string) $value ) );

				$fields_html .= strtr(
					$templates['item'],
					array(
						'%title%' => $display_title,
						'%value%' => $display_value,
					)
				);
			}
			return $templates['start'] . $fields_html . $templates['end'];
		}

		/**
		 * Add input fields to emails.
		 *
		 * @param WC_Order $order Order Object.
		 * @param bool     $sent_to_admin Is sent to admin.
		 * @param bool     $plain_text Is plain text.
		 * @param WC_Email $email Email Object.
		 * @version 1.4.0
		 * @since   1.4.0
		 * @todo    [dev] customizable position (same in `add_input_fields_to_order_details()`)
		 * @todo    [dev] enable/disable per input field or per payment gateway (same in `add_input_fields_to_order_details()`)
		 * @todo    [dev] enable/disable per `$email`
		 */
		// phpcs:ignore
		public function add_input_fields_to_emails( $order, $sent_to_admin, $plain_text, $email ) {
			if ( 'no' === get_option( 'alg_wc_cpg_input_fields_add_to_emails', 'no' ) ) {
				return;
			}
			if (
				(
					'customer' === get_option( 'alg_wc_cpg_input_fields_add_to_emails_sent_to', 'all' )
					&& $sent_to_admin
				)
				||
				(
					'admin' === get_option( 'alg_wc_cpg_input_fields_add_to_emails_sent_to', 'all' )
					&& ! $sent_to_admin
				)
			) {
				return;
			}

			$input_fields_meta = $order->get_meta( '_alg_wc_cpg_input_fields', true );
			// phpcs:ignore
			// $input_fields_meta = get_post_meta( $order->get_id(), '_alg_wc_cpg_input_fields', true );
			if ( ! empty( $input_fields_meta ) ) {
				$templates = ( $plain_text ?
				get_option( 'alg_wc_cpg_input_fields_add_to_emails_template_plain', array() ) :
				get_option( 'alg_wc_cpg_input_fields_add_to_emails_template', array() ) );
				$start     = ( isset( $templates['header'] ) ? $templates['header'] : '' );
				$item      = ( isset( $templates['field'] ) ? $templates['field'] : ( $plain_text ? '%title%: %value%' . "\n" : '<p>%title%: %value%</p>' ) );
				$end       = ( isset( $templates['footer'] ) ? $templates['footer'] : '' );
				echo wp_kses_post(
					$this->get_input_fields_output(
						$input_fields_meta,
						array(
							'start'      => $start,
							'item'       => $item,
							'end'        => $end,
							'plain_text' => $plain_text,
						)
					)
				);
			}
		}

		/**
		 * Add input fields to order details.
		 *
		 * @param WC_Order $order Order Object.
		 * @version 1.4.0
		 * @since   1.4.0
		 */
		public function add_input_fields_to_order_details( $order ) {
			if ( 'no' === get_option( 'alg_wc_cpg_input_fields_add_to_order_details', 'no' ) ) {
				return;
			}
			$input_fields_meta = $order->get_meta( '_alg_wc_cpg_input_fields', true );
			// phpcs:ignore
			// $input_fields_meta = get_post_meta( $order->get_id(), '_alg_wc_cpg_input_fields', true );
			if ( ! empty( $input_fields_meta ) ) {
				$templates = get_option( 'alg_wc_cpg_input_fields_add_to_order_details_template', array() );
				$start     = ( isset( $templates['header'] ) ? $templates['header'] : '<table class="widefat striped"><tbody>' );
				$item      = ( isset( $templates['field'] ) ? $templates['field'] : '<tr><th>%title%</th><td>%value%</td></tr>' );
				$end       = ( isset( $templates['footer'] ) ? $templates['footer'] : '</tbody></table>' );
				echo wp_kses_post(
					$this->get_input_fields_output(
						$input_fields_meta,
						array(
							'start' => $start,
							'item'  => $item,
							'end'   => $end,
						)
					)
				);
			}
		}

		/**
		 * Check required input fields.
		 *
		 * @param array $data Data.
		 * @param array $errors Errors.
		 * @version 1.3.0
		 * @since   1.3.0
		 * @todo    [dev] customizable error message
		 */
		public function check_required_input_fields( $data, $errors ) {
			foreach ( $this->get_checkout_input_fields( $data['payment_method'] ?? '' ) as $field ) {
				if ( $field['required'] && ( null === $field['value'] || '' === $field['value'] ) ) {
					$errors->add(
						'alg_wc_custom_payment_gateways',
						// translators: %s Required field name.
						sprintf( esc_html__( '%s is a required field.', 'custom-payment-gateways-woocommerce' ), '<strong>' . esc_html( $field['title'] ) . '</strong>' )
					);
				}
			}
		}

		/**
		 * Read submitted classic checkout values for the selected gateway's configured fields.
		 *
		 * @param string $payment_method The selected payment gateway ID.
		 * @return array
		 */
		private function get_checkout_input_fields( $payment_method ) {
			if ( ! is_string( $payment_method ) || '' === $payment_method ) {
				return array();
			}

			$gateways = WC()->payment_gateways()->payment_gateways();
			$gateway  = $gateways[ $payment_method ] ?? null;
			if ( ! $gateway instanceof WC_Gateway_Alg_Custom_Template ) {
				return array();
			}

			// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- WooCommerce verifies the checkout nonce and the field values are sanitized below.
			$submitted_fields = $_POST['alg_wc_cpg_input_fields'][ $payment_method ] ?? array();
			$submitted_fields = is_array( $submitted_fields ) ? $submitted_fields : array();
			$fields           = array();

			foreach ( $gateway->get_configured_input_fields() as $field ) {
				$title = alg_wc_custom_payment_gateways_sanitize_input_field( $field['title'] );
				if ( '' === $title ) {
					continue;
				}

				// Browsers decode entities in the checkout form's field names.
				$input_name = html_entity_decode( $field['title'], ENT_QUOTES | ENT_HTML5, 'UTF-8' );
				$value      = $submitted_fields[ $input_name ] ?? $submitted_fields[ $field['title'] ] ?? null;
				$fields[]   = array(
					'title'    => $title,
					'required' => $field['required'],
					'value'    => is_string( $value ) ? alg_wc_custom_payment_gateways_sanitize_input_field( wp_unslash( $value ), true ) : null,
				);
			}

			return $fields;
		}

		/**
		 * Add input fields meta box.
		 *
		 * @param string $post_type Post type.
		 * @param WP_Post $post Post Object.
		 *
		 * @version 1.3.0
		 * @since   1.3.0
		 * @todo    [dev] customizable context (i.e. `side`, `normal`, `advanced`) and priority (i.e. `default`, `low`, `high`)
		 */
		// phpcs:ignore
		public function add_input_fields_meta_box( $post_type, $post ) {
			if ( 'woocommerce_page_wc-orders' === $post_type || 'shop_order' === $post_type ) {
				if ( OrderUtil::custom_orders_table_usage_is_enabled() ) {
					// HPOS usage is enabled.
					global $theorder;
					if ( ! $theorder ) {
						return;
					}
					$input_fields_meta = $theorder->get_meta( '_alg_wc_cpg_input_fields', true );
				} else {
					// Traditional CPT-based orders are in use.
					$input_fields_meta = get_post_meta( get_the_ID(), '_alg_wc_cpg_input_fields', true );
				}

				if ( ! empty( $input_fields_meta ) ) {
					$screen = wc_get_container()->get( CustomOrdersTableController::class )->custom_orders_table_usage_is_enabled()
							? wc_get_page_screen_id( 'shop-order' )
							: 'shop_order';

					add_meta_box(
						'alg-wc-cpg-input-fields',
						__( 'Payment gateway input fields', 'custom-payment-gateways-woocommerce' ),
						array( $this, 'display_input_fields_meta_box' ),
						$screen,
						'side'
					);
				}
			}
		}

		/**
		 * Display input fields meta box.
		 *
		 * @param mixed $post_or_order_object Post object.
		 * @version 1.3.0
		 * @since   1.3.0
		 * @todo    [dev] add "Delete data" button
		 */
		public function display_input_fields_meta_box( $post_or_order_object ) {
			$order = ( $post_or_order_object instanceof WP_Post ) ? wc_get_order( $post_or_order_object->ID ) : $post_or_order_object;

			$input_fields_meta = $order->get_meta( '_alg_wc_cpg_input_fields', true );

			echo wp_kses_post(
				$this->get_input_fields_output(
					$input_fields_meta,
					array(
						'start' => '<table class="widefat striped"><tbody>',
						'item'  => '<tr><th>%title%</th><td>%value%</td></tr>',
						'end'   => '</tbody></table>',
					)
				)
			);
		}

		/**
		 * Add input fields to order meta.
		 *
		 * @param int   $order_id Order ID.
		 * @param array $posted   WooCommerce checkout data.
		 * @version 1.5.0
		 * @since   1.3.0
		 */
		// phpcs:ignore
		public function add_input_fields_to_order_meta( $order_id, $posted ) {
			$payment_method = $posted['payment_method'] ?? '';
			$values         = array();
			foreach ( $this->get_checkout_input_fields( $payment_method ) as $field ) {
				if ( null !== $field['value'] ) {
					$values[ $field['title'] ] = $field['value'];
				}
			}

			if ( ! empty( $values ) ) {
				$order = wc_get_order( $order_id );
				if ( ! $order || $payment_method !== $order->get_payment_method() ) {
					return;
				}

				$order->update_meta_data( '_alg_wc_cpg_input_fields', $values );
				$order->save();

				if ( 'yes' === get_option( 'alg_wc_cpg_input_fields_add_order_note', 'no' ) ) {
					$note   = array();
					$note[] = __( 'Payment gateway input fields', 'custom-payment-gateways-woocommerce' ) . ':';

					foreach ( $values as $title => $value ) {
						$note[] = sprintf( '%s: %s', $title, $value );
					}

					$order->add_order_note( implode( PHP_EOL, $note ) );
				}
			}
			if ( 'alg_custom_gateway_1' === $payment_method ) {
				$total_orders = (int) get_option( 'img_cpg_orders', 0 );
				++$total_orders;
				update_option( 'img_cpg_orders', $total_orders );
			}
		}
	}

endif;

return new Alg_WC_Custom_Payment_Gateways_Input_Fields();
