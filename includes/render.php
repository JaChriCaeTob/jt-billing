<?php
/**
 * HTML templates for the PDF documents (rendered by Dompdf).
 * No WordPress dependency: everything comes in through $s (settings) and $d (document data).
 *
 * $s may carry the resolved file paths '_logo_path', '_signature_path' and '_font_dir'.
 */

if ( ! defined( 'ABSPATH' ) && ! defined( 'JTB_TESTING' ) ) {
	exit;
}

function jtb_render_css( array $s ) {
	$fonts = rtrim( $s['_font_dir'] ?? '', '/\\' );
	$acc   = preg_match( '/^#[0-9a-f]{6}$/i', $s['accent_color'] ?? '' ) ? $s['accent_color'] : '#009fe3';
	$css   = '';
	if ( $fonts ) {
		$map = array( 'normal' => 'Regular', '500' => 'Medium', 'bold' => 'Bold' );
		foreach ( $map as $weight => $file ) {
			$css .= "@font-face{font-family:'Barlow';font-weight:$weight;font-style:normal;src:url('" . str_replace( '\\', '/', $fonts ) . "/Barlow-$file.ttf') format('truetype');}\n";
		}
	}
	$css .= "
@page{margin:36pt 0 70pt 0;size:A4;}
body{margin:0;font-family:'Barlow',Helvetica,sans-serif;font-size:11.5pt;line-height:1.2;color:#231f20;}
.page{position:relative;padding:8pt 55pt 0 55pt;}
h1{font-size:23pt;font-weight:500;margin:0;letter-spacing:.5pt;}
h2{font-size:20pt;font-weight:500;margin:0 0 14pt 0;}
.sender{margin-top:20pt;}
.mark{position:absolute;top:-10pt;right:40pt;width:122pt;text-align:center;}
.mark .w{line-height:.95;font-weight:normal;letter-spacing:.3pt;}
.mark .meta{border-top:1pt solid #231f20;margin-top:4pt;padding-top:1pt;font-size:11pt;}
.mark .val{color:$acc;margin:3pt 0 5pt 0;font-size:11pt;}
.mark img{width:122pt;}
.to-label{border-bottom:1pt solid #231f20;width:327pt;margin-bottom:2pt;}
table.inv{width:100%;border-collapse:collapse;margin-top:22pt;margin-bottom:10pt;}
table.inv th{background:$acc;color:#fff;font-weight:normal;padding:5pt 4pt;border:1pt solid #231f20;text-align:center;}
table.inv td{border:1pt solid #231f20;text-align:center;padding:2.5pt 6pt;height:14pt;}
table.inv tr.alt td{background:#d4ebf8;}
.pre{white-space:pre-wrap;}
p{margin:0 0 9pt 0;}
.bullet{margin:0 0 3pt 8pt;text-indent:-8pt;}
.bl{margin-bottom:9pt;}
.sig-label{font-size:9.5pt;text-align:center;border-top:1.2pt solid #231f20;padding-top:2pt;}
.footer{position:fixed;left:0;right:0;bottom:-44pt;text-align:center;font-size:8.6pt;}
";
	return $css;
}

function jtb_render_wordmark( array $s ) {
	if ( ! empty( $s['_logo_path'] ) && is_readable( $s['_logo_path'] ) ) {
		$mime = strtolower( pathinfo( $s['_logo_path'], PATHINFO_EXTENSION ) ) === 'jpg' ? 'jpeg' : strtolower( pathinfo( $s['_logo_path'], PATHINFO_EXTENSION ) );
		return '<img src="data:image/' . jtb_e( $mime ) . ';base64,' . base64_encode( file_get_contents( $s['_logo_path'] ) ) . '">';
	}
	$sizes = array( 27, 17, 27, 25 );
	$out   = '';
	foreach ( preg_split( '/\r\n|\r|\n/', trim( (string) $s['wordmark'] ) ) as $i => $line ) {
		$out .= '<div class="w" style="font-size:' . ( $sizes[ $i ] ?? 20 ) . 'pt">' . jtb_e( $line ) . '</div>';
	}
	return $out;
}

function jtb_render_footer( array $s ) {
	$parts = array( 'Bankverbindung', $s['sender_name'], 'IBAN: ' . $s['iban'], 'BIC: ' . $s['bic'] );
	if ( $s['tax_no'] ) {
		$parts[] = 'Steuernr.: ' . $s['tax_no'];
	}
	if ( $s['vat_id'] ) {
		$parts[] = 'USt-IdNr: ' . $s['vat_id'];
	}
	return '<div class="footer">' . jtb_e( implode( ' - ', $parts ) ) . '</div>';
}

function jtb_render_sender( array $s ) {
	$lines = array( $s['sender_name'], $s['sender_street'], $s['sender_city'], $s['sender_phone'], $s['sender_email'] );
	if ( $s['vat_id'] ) {
		$lines[] = 'USt-IdNr: ' . $s['vat_id'];
	}
	return '<div class="sender">' . implode( '<br>', array_map( 'jtb_e', array_filter( $lines ) ) ) . '</div>';
}

function jtb_render_wrap( array $s, $body ) {
	return '<!doctype html><html><head><meta charset="utf-8"><style>' . jtb_render_css( $s ) . '</style></head><body>'
		. '<div class="page">' . $body . '</div>' . jtb_render_footer( $s ) . '</body></html>';
}

function jtb_render_invoice( array $s, array $d ) {
	$calc  = jtb_calc_invoice( $d['items'], $d['tax_mode'], $s['vat_rate'] );
	$vat   = 'vat' === $d['tax_mode'];
	$rows  = array();
	$count = 0;
	foreach ( $d['items'] as $it ) {
		$rows[] = array( jtb_e( $it['desc'] ), jtb_e( $it['hours'] ), jtb_fmt_cents( $it['price_cents'], true ) );
		$count++;
	}
	while ( $count < 5 ) {
		$rows[] = array( '', '', '' );
		$count++;
	}
	if ( $vat && count( $d['items'] ) > 1 ) {
		$rows[] = array( '', 'Zwischensumme netto', jtb_fmt_cents( $calc['net'] ) );
	}
	if ( $vat ) {
		$rate   = rtrim( rtrim( number_format( (float) $s['vat_rate'], 2, ',', '' ), '0' ), ',' );
		$rows[] = array( '', 'zzgl. ' . $rate . '% MwSt', jtb_fmt_cents( $calc['vat'] ) );
	}
	$rows[] = array( '', 'Gesamtbetrag', jtb_fmt_cents( $calc['total'], ! $vat ) );

	$tbl = '<table class="inv"><tr><th style="width:54%">Bezeichnung</th><th style="width:21%">Arbeitszeit (in h)</th><th style="width:25%">Preis in €</th></tr>';
	foreach ( $rows as $i => $r ) {
		$tbl .= '<tr' . ( 0 === $i % 2 ? ' class="alt"' : '' ) . '><td>' . ( $r[0] ?: '&nbsp;' ) . '</td><td>' . ( $r[1] ?: '&nbsp;' ) . '</td><td>' . ( $r[2] ?: '&nbsp;' ) . '</td></tr>';
	}
	$tbl .= '</table>';

	$body  = '<h1>RECHNUNG</h1>' . jtb_render_sender( $s );
	$body .= '<div class="mark">' . jtb_render_wordmark( $s )
		. '<div class="meta">Datum</div><div class="val">' . jtb_e( jtb_date_de( $d['date'] ) ) . '</div>'
		. '<div class="meta">Rechnungs Nr.</div><div class="val">' . jtb_e( $d['number'] ) . '</div></div>';
	$body .= '<div style="margin-top:36pt"><div class="to-label">Rechnung an</div>'
		. '<div>' . nl2br( jtb_e( $d['recipient'] ) ) . '</div></div>';
	$body .= $tbl;
	if ( ! $vat ) {
		$note = trim( (string) ( $d['reverse_text'] ?? '' ) );
		$body .= '<p>' . nl2br( jtb_e( '' !== $note ? $note : $s['reverse_text'] ) ) . '</p>';
	}
	$body .= '<p>Der fällige Betrag ist zu bezahlen an:</p>'
		. '<p>Empfänger: ' . jtb_e( $s['sender_name'] ) . '<br>IBAN: ' . jtb_e( $s['iban'] ) . '<br>BIC: ' . jtb_e( $s['bic'] ) . '</p>'
		. '<p>Als Verwendungszweck bitte die Rechnungsnummer angeben.</p>';
	if ( ! empty( $d['note'] ) ) {
		$body .= '<p class="pre">' . jtb_e( $d['note'] ) . '</p>';
	}
	if ( ! empty( $s['invoice_closing'] ) ) {
		$body .= '<p>' . jtb_e( $s['invoice_closing'] ) . '</p>';
	}
	return jtb_render_wrap( $s, $body );
}

function jtb_render_contract( array $s, array $d ) {
	$body  = '<h1>Vertrag</h1>' . jtb_render_sender( $s );
	$body .= '<div class="mark">' . jtb_render_wordmark( $s )
		. '<div class="meta">Datum</div><div class="val">' . jtb_e( jtb_date_de( $d['date'] ) ) . '</div></div>';
	$body .= '<h2 style="margin-top:30pt">' . jtb_e( $d['title'] ) . '</h2>';
	if ( ! empty( $d['salutation'] ) ) {
		$body .= '<p>' . jtb_e( $d['salutation'] ) . '</p>';
	}
	foreach ( $d['sections'] as $sec ) {
		if ( '' !== $sec['heading'] ) {
			$body .= '<p style="margin-bottom:3pt"><strong>' . jtb_e( $sec['heading'] ) . '</strong></p>';
		}
		$body .= jtb_markup( $sec['body'] );
	}
	$body .= '<p style="margin-top:10pt">' . nl2br( jtb_e( $d['closing'] ) ) . '</p>';

	$sig = '';
	if ( ! empty( $s['_signature_path'] ) && is_readable( $s['_signature_path'] ) ) {
		$ext = strtolower( pathinfo( $s['_signature_path'], PATHINFO_EXTENSION ) );
		$ext = 'jpg' === $ext ? 'jpeg' : $ext;
		$sig = '<img src="data:image/' . jtb_e( $ext ) . ';base64,' . base64_encode( file_get_contents( $s['_signature_path'] ) ) . '" style="height:48pt;">';
	}
	$date_l = jtb_e( jtb_date_de( $d['date'] ) );
	$body  .= '<table style="width:100%;border-collapse:collapse;margin-top:14pt;page-break-inside:avoid"><tr>'
		. '<td style="width:46%;height:56pt;vertical-align:bottom;font-size:14pt">' . $sig . '<br>' . $date_l . '</td>'
		. '<td style="width:8%"></td><td style="width:46%;vertical-align:bottom"></td></tr><tr>'
		. '<td class="sig-label">Datum / Unterschrift (Auftragnehmer)</td><td></td>'
		. '<td class="sig-label">Datum / Unterschrift (Auftraggeber)</td></tr></table>';
	return jtb_render_wrap( $s, $body );
}

function jtb_render_document( $type, array $s, array $d ) {
	return 'contract' === $type ? jtb_render_contract( $s, $d ) : jtb_render_invoice( $s, $d );
}
