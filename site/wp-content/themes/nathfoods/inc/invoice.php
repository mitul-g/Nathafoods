<?php
/**
 * Invoice PDF in the client's own layout (PDF Invoices & Packing Slips plugin).
 *
 * The plugin keeps its own template for packing slips; only the invoice uses
 * invoice/invoice.php and invoice/style.css from this theme.
 */

defined( 'ABSPATH' ) || exit;

/**
 * Shop, contact and bank details printed on every invoice.
 */
function nf_invoice_company(): array {
	return apply_filters( 'nf_invoice_company', [
		'name'        => 'Natha Foods Leipzig',
		'sender_line' => 'Dong Xuan Center, Maximilianallee 14-16/Raum 44-47, 04129 Leipzig',
		'address'     => [ 'Dong Xuan Center', 'Maximilianallee 14-16/Raum 44-47', '04129 Leipzig' ],
		'phone'       => '0176 84400183',
		'email'       => 'rackwitz2011@gmail.com',
		'web'         => 'www.nathafoods.de',
		'tax_label'   => 'USt-IdNr.',
		'tax_id'      => '232/247/03104',
		'bank'        => 'Sparkasse Leipzig (Herrn Matharu)',
		'iban'        => 'DE92860555921090396020',
		'bic'         => 'WELADE8LXXX',
		'clerk'       => 'Matharu',
	] );
}

// Invoice template files come from the theme; everything else stays with the plugin.
add_filter( 'wpo_wcpdf_template_file', function ( $file_path, $type ) {
	if ( 'invoice' !== $type ) {
		return $file_path;
	}
	$own = get_template_directory() . '/invoice/' . basename( $file_path );
	return in_array( basename( $file_path ), [ 'invoice.php', 'style.css' ], true ) && file_exists( $own ) ? $own : $file_path;
}, 10, 2 );

// Invoice numbers like NF-2026-0001, unless a prefix was set in the plugin settings.
add_filter( 'wpo_wcpdf_document_number_settings', function ( $settings, $document ) {
	if ( is_object( $document ) && 'invoice' === $document->get_type() && empty( $settings['prefix'] ) ) {
		$settings['prefix']  = 'NF-[invoice_year]-';
		$settings['padding'] = 4;
	}
	return $settings;
}, 10, 2 );

/**
 * The logo as a data URI, so the PDF engine never has to fetch a file.
 */
function nf_invoice_logo_src(): string {
	$file = get_template_directory() . '/assets/img/invoice-logo.jpg';
	return is_readable( $file ) ? 'data:image/jpeg;base64,' . base64_encode( file_get_contents( $file ) ) : '';
}

function nf_invoice_percent( $rate ): string {
	return str_replace( '.', ',', (string) round( (float) $rate, 2 ) ) . '%';
}

/**
 * Tax rate percentages of the order, by tax rate id.
 */
function nf_invoice_order_rates( WC_Order $order ): array {
	$rates = [];
	foreach ( $order->get_items( 'tax' ) as $tax ) {
		$percent = $tax->get_rate_percent();
		if ( null === $percent || '' === $percent ) {
			$percent = WC_Tax::get_rate_percent_value( $tax->get_rate_id() );
		}
		$rates[ $tax->get_rate_id() ] = (float) $percent;
	}
	return $rates;
}

/**
 * The tax rate of one line, from the rates it was taxed with.
 */
function nf_invoice_line_rate( WC_Order_Item $item, array $rates, float $net, float $tax ) {
	$taxes = $item->get_taxes();
	$total = 0.0;
	foreach ( (array) ( $taxes['total'] ?? [] ) as $rate_id => $amount ) {
		if ( '' !== $amount && 0.0 !== (float) $amount && isset( $rates[ $rate_id ] ) ) {
			$total += $rates[ $rate_id ];
		}
	}
	if ( $total > 0 ) {
		return $total;
	}
	return 0.0 === $net ? 0.0 : round( $tax / $net * 100, 1 );
}

/**
 * Invoice table rows, all amounts net: products, fees, shipping and a discount row.
 * Their sum is the order total less tax.
 */
function nf_invoice_lines( $document, WC_Order $order ): array {
	$rates = nf_invoice_order_rates( $order );
	$lines = [];

	foreach ( $document->get_order_items() as $data ) {
		$item = $data['item'];
		$qty  = (float) $item->get_quantity();
		$net  = (float) $item->get_subtotal();
		$lines[] = [
			'name'  => $data['name'],
			'meta'  => $data['meta'] ?? '',
			'qty'   => wc_stock_amount( $qty ),
			'rate'  => nf_invoice_line_rate( $item, $rates, $net, (float) $item->get_subtotal_tax() ),
			'unit'  => $qty ? $net / $qty : $net,
			'total' => $net,
		];
	}

	foreach ( $order->get_fees() as $fee ) {
		$net = (float) $fee->get_total();
		$lines[] = [
			'name'  => $fee->get_name(),
			'qty'   => 1,
			'rate'  => nf_invoice_line_rate( $fee, $rates, $net, (float) $fee->get_total_tax() ),
			'unit'  => $net,
			'total' => $net,
		];
	}

	foreach ( $order->get_shipping_methods() as $shipping ) {
		$net = (float) $shipping->get_total();
		if ( 0.0 === $net ) {
			continue;
		}
		$lines[] = [
			'name'  => 'Versand: ' . $shipping->get_name(),
			'qty'   => 1,
			'rate'  => nf_invoice_line_rate( $shipping, $rates, $net, (float) $shipping->get_total_tax() ),
			'unit'  => $net,
			'total' => $net,
		];
	}

	$discount = (float) $order->get_discount_total();
	if ( $discount > 0 ) {
		$codes   = $order->get_coupon_codes();
		$lines[] = [
			'name'  => 'Rabatt' . ( $codes ? ' (' . implode( ', ', $codes ) . ')' : '' ),
			'qty'   => '',
			'rate'  => null,
			'unit'  => null,
			'total' => -$discount,
		];
	}

	return $lines;
}

/**
 * VAT by rate. 7% and 19% always show, like on the client's paper invoices.
 */
function nf_invoice_tax_rows( WC_Order $order ): array {
	$rows = [
		'7'  => [ 'label' => 'MwSt. 7% (Ermäßigt)', 'amount' => 0.0 ],
		'19' => [ 'label' => 'MwSt. 19% (Standard)', 'amount' => 0.0 ],
	];
	$rates = nf_invoice_order_rates( $order );
	foreach ( $order->get_items( 'tax' ) as $tax ) {
		$percent = $rates[ $tax->get_rate_id() ];
		$key     = (string) round( $percent, 2 );
		if ( ! isset( $rows[ $key ] ) ) {
			$rows[ $key ] = [ 'label' => 'MwSt. ' . nf_invoice_percent( $percent ), 'amount' => 0.0 ];
		}
		$rows[ $key ]['amount'] += (float) $tax->get_tax_total() + (float) $tax->get_shipping_tax_total();
	}
	return $rows;
}
