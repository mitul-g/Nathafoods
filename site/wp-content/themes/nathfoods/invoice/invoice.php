<?php
/**
 * Natha Foods invoice, laid out like the client's own invoice (Rechnung NF-2026-0001).
 * Shop and bank details live in nf_invoice_company() in inc/invoice.php.
 */
if ( ! defined( 'ABSPATH' ) ) exit; // Exit if accessed directly

$order   = $this->order;
$company = nf_invoice_company();
$lines   = nf_invoice_lines( $this, $order );
$taxes   = nf_invoice_tax_rows( $order );
$money   = function ( $amount ) use ( $order ) {
	return wc_price( $amount, array( 'currency' => $order->get_currency() ) );
};

$invoice_date  = $this->get_date( $this->get_type() );
$delivery_date = $order->get_date_completed() ? $order->get_date_completed() : ( $invoice_date ? $invoice_date : $order->get_date_created() );
$net_total     = (float) $order->get_total() - (float) $order->get_total_tax();
?>

<?php do_action( 'wpo_wcpdf_before_document', $this->get_type(), $order ); ?>

<table class="nf-head">
	<tr>
		<td class="nf-sender">
			<?php echo esc_html( $company['sender_line'] ); ?>
		</td>
		<td class="nf-logo" rowspan="2">
			<img src="<?php echo esc_attr( nf_invoice_logo_src() ); ?>" alt="<?php echo esc_attr( $company['name'] ); ?>">
		</td>
	</tr>
</table>

<table class="nf-addresses">
	<tr>
		<td class="nf-recipient">
			<div class="nf-doc-title">Rechnung</div>
			<div class="nf-red nf-bold">Empfänger / Customer</div>
			<div class="nf-bold">Kundenname / Firma</div>
			<?php do_action( 'wpo_wcpdf_before_billing_address', $this->get_type(), $order ); ?>
			<div class="nf-address"><?php $this->billing_address(); ?></div>
			<?php do_action( 'wpo_wcpdf_after_billing_address', $this->get_type(), $order ); ?>
		</td>
		<td class="nf-meta">
			<table>
				<tr>
					<th>Datum</th>
					<td><?php echo esc_html( $invoice_date ? $invoice_date->date_i18n( 'd-m-Y' ) : '' ); ?></td>
				</tr>
				<tr>
					<th>Rechnungs-Nr</th>
					<td class="nf-bold"><?php $this->number( $this->get_type() ); ?></td>
				</tr>
				<tr>
					<th>Bestell-Nr</th>
					<td><?php $this->order_number(); ?></td>
				</tr>
				<tr>
					<th>Lieferdatum</th>
					<td><?php echo esc_html( $delivery_date ? $delivery_date->date_i18n( 'd-m-Y' ) : '' ); ?></td>
				</tr>
				<tr>
					<th>Bearbeiter</th>
					<td><?php echo esc_html( $company['clerk'] ); ?></td>
				</tr>
			</table>
		</td>
	</tr>
</table>

<?php do_action( 'wpo_wcpdf_before_order_details', $this->get_type(), $order ); ?>

<table class="nf-items">
	<thead>
		<tr>
			<th class="nf-pos">Position</th>
			<th class="nf-desc">Bezeichnung</th>
			<th class="nf-qty">Menge ME / Quantity</th>
			<th class="nf-tax">TAX/St.</th>
			<th class="nf-unit">Einzel / Unit Price</th>
			<th class="nf-total">Gesamt/Total Price</th>
		</tr>
	</thead>
	<tbody>
		<?php foreach ( $lines as $i => $line ) : ?>
			<tr>
				<td class="nf-pos"><?php echo esc_html( $i + 1 ); ?></td>
				<td class="nf-desc">
					<?php echo esc_html( $line['name'] ); ?>
					<?php if ( ! empty( $line['meta'] ) ) : ?>
						<div class="nf-item-meta"><?php echo wp_kses_post( $line['meta'] ); ?></div>
					<?php endif; ?>
				</td>
				<td class="nf-qty"><?php echo esc_html( $line['qty'] ); ?></td>
				<td class="nf-tax"><?php echo esc_html( null === $line['rate'] ? '' : nf_invoice_percent( $line['rate'] ) ); ?></td>
				<td class="nf-unit"><?php echo null === $line['unit'] ? '' : $money( $line['unit'] ); // phpcs:ignore ?></td>
				<td class="nf-total"><?php echo $money( $line['total'] ); // phpcs:ignore ?></td>
			</tr>
		<?php endforeach; ?>
	</tbody>
</table>

<table class="nf-totals">
	<tr>
		<th class="nf-bold">Zwischensumme Netto:</th>
		<td class="nf-bold"><?php echo $money( $net_total ); // phpcs:ignore ?></td>
	</tr>
	<?php foreach ( $taxes as $tax ) : ?>
		<tr>
			<th><?php echo esc_html( $tax['label'] ); ?>:</th>
			<td><?php echo $money( $tax['amount'] ); // phpcs:ignore ?></td>
		</tr>
	<?php endforeach; ?>
	<tr class="nf-grand">
		<th>Gesamtbetrag Brutto:</th>
		<td><?php echo $money( $order->get_total() ); // phpcs:ignore ?></td>
	</tr>
	<?php if ( $order->get_total_refunded() > 0 ) : ?>
		<tr>
			<th>Erstattet:</th>
			<td>-<?php echo $money( $order->get_total_refunded() ); // phpcs:ignore ?></td>
		</tr>
	<?php endif; ?>
</table>

<?php if ( $this->get_payment_method() ) : ?>
	<p class="nf-payment">Zahlungsart: <?php $this->payment_method(); ?></p>
<?php endif; ?>

<?php do_action( 'wpo_wcpdf_after_order_details', $this->get_type(), $order ); ?>

<htmlpagefooter name="docFooter"><!-- required for mPDF engine -->
	<div id="footer" class="nf-footer">
		<table>
			<tr>
				<th><?php echo esc_html( $company['name'] ); ?></th>
				<th>Kontakt</th>
				<th>Steuer &amp; Bankverbindung</th>
			</tr>
			<tr>
				<td>
					<?php foreach ( $company['address'] as $row ) : ?>
						<?php echo esc_html( $row ); ?><br>
					<?php endforeach; ?>
				</td>
				<td>
					Telefon: <?php echo esc_html( $company['phone'] ); ?><br>
					Mail: <?php echo esc_html( $company['email'] ); ?><br>
					Web: <?php echo esc_html( $company['web'] ); ?>
				</td>
				<td>
					<?php echo esc_html( $company['tax_label'] ); ?>: <?php echo esc_html( $company['tax_id'] ); ?><br>
					<?php echo esc_html( $company['bank'] ); ?><br>
					IBAN: <?php echo esc_html( $company['iban'] ); ?><br>
					BIC: <?php echo esc_html( $company['bic'] ); ?>
				</td>
			</tr>
		</table>
	</div>
</htmlpagefooter><!-- required for mPDF engine -->

<?php do_action( 'wpo_wcpdf_after_document', $this->get_type(), $order ); ?>
