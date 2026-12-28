<?php
/**
 * @package Daan\Mods
 * @author  Daan van den Bergh
 * @url     https://daan.dev
 * @license MIT
 */

namespace Daan\Mods;

use EDD\Pro\Taxes\VAT\Order as VAT;

/**
 * Shows the customer's VAT number once on the invoice.
 *
 * The invoice has two VAT number fields: "Tax/VAT", which the customer can fill in themselves for the invoice (it
 * doesn't change the order), and EDD Pro's "VAT Details" block with the VAT number from the checkout (the one that's
 * validated and decides the reverse charge). If both hold the same number, it's printed twice. This hides the "Tax/VAT"
 * line in that case. A different number stays visible.
 */
class InvoiceVatNumberOnce {
	/**
	 * The order meta key of the "Tax/VAT" field. @see edd_invoices_get_custom_order_meta()
	 */
	const META_KEY = 'invoices_vat';

	/**
	 * The order the invoice is rendered for.
	 *
	 * @var int
	 */
	private $order_id = 0;

	/**
	 * Build class.
	 */
	public function __construct() {
		// Around the "Invoice From" and "Invoice To" columns, which EDD Pro renders at priority 10.
		add_action( 'edd_invoices_invoice_contacts', [ $this, 'start' ], 1 );
		add_action( 'edd_invoices_invoice_contacts', [ $this, 'stop' ], 999 );
	}

	/**
	 * @param \EDD\Orders\Order $order
	 *
	 * @return void
	 */
	public function start( $order ) {
		if ( ! class_exists( VAT::class ) ) {
			return;
		}

		$this->order_id = (int) $order->id;

		add_filter( 'get_edd_order_metadata', [ $this, 'maybe_hide' ], 10, 3 );
	}

	/**
	 * @return void
	 */
	public function stop() {
		remove_filter( 'get_edd_order_metadata', [ $this, 'maybe_hide' ] );

		$this->order_id = 0;
	}

	/**
	 * Returns an empty "Tax/VAT" field if the "VAT Details" block shows the same number.
	 *
	 * @param mixed  $value
	 * @param int    $order_id
	 * @param string $meta_key
	 *
	 * @return mixed
	 */
	public function maybe_hide( $value, $order_id, $meta_key ) {
		if ( self::META_KEY !== $meta_key || (int) $order_id !== $this->order_id ) {
			return $value;
		}

		// Read the real value without this filter.
		remove_filter( 'get_edd_order_metadata', [ $this, 'maybe_hide' ] );
		$invoice_vat = edd_get_order_meta( $order_id, self::META_KEY, true );
		add_filter( 'get_edd_order_metadata', [ $this, 'maybe_hide' ], 10, 3 );

		$vat = VAT::get( $order_id );

		// EDD Pro only shows "VAT Details" for EU orders with a VAT number. @see \EDD\Pro\Taxes\VAT\Invoices::add_customer_vat()
		if ( ! $vat->is_eu_payment || empty( $vat->vat_number ) ) {
			return $value;
		}

		if ( $this->normalize( $invoice_vat ) !== $this->normalize( $vat->vat_number ) ) {
			return $value;
		}

		return [ '' ];
	}

	/**
	 * "DE 123.456.789", "de123456789" and "123456789" are the same number. The country prefix is left out, because
	 * customers don't always type it (and Greece's is EL or GR).
	 *
	 * @param string $number
	 *
	 * @return string
	 */
	private function normalize( $number ) {
		return preg_replace( '/^[A-Z]{2}/', '', strtoupper( preg_replace( '/[^a-z0-9]/i', '', (string) $number ) ) );
	}
}
