<?php
/**
 * Pure helper functions (no WordPress dependency, so they can be unit-tested).
 */

if ( ! defined( 'ABSPATH' ) && ! defined( 'JTB_TESTING' ) ) {
	exit;
}

function jtb_e( $s ) {
	return htmlspecialchars( (string) $s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8' );
}

/** Parse "1.234,50", "240,-", "240.5" or "240" into integer cents. */
function jtb_parse_money( $s ) {
	$s = trim( str_replace( array( '€', ' ', "\xc2\xa0" ), '', (string) $s ) );
	$s = preg_replace( '/,-+$/', '', $s );
	if ( '' === $s ) {
		return 0;
	}
	if ( false !== strpos( $s, ',' ) ) {
		$s = str_replace( '.', '', $s );
		$s = str_replace( ',', '.', $s );
	}
	$s = preg_replace( '/[^0-9.\-]/', '', $s );
	return (int) round( (float) $s * 100 );
}

/** 24000 => "240,-" (short) or "240,00"; 28560 => "285,60". */
function jtb_fmt_cents( $cents, $short = false ) {
	$cents = (int) $cents;
	if ( $short && 0 === $cents % 100 ) {
		return number_format( $cents / 100, 0, ',', '.' ) . ',-';
	}
	return number_format( $cents / 100, 2, ',', '.' );
}

/** "2026-10-29" => "29.10.2026". */
function jtb_date_de( $ymd ) {
	$t = strtotime( (string) $ymd );
	return $t ? gmdate( 'd.m.Y', $t ) : (string) $ymd;
}

/**
 * Invoice maths in integer cents.
 *
 * @param array  $items Each item has a 'price_cents' key.
 * @param string $mode  'vat' or 'reverse'.
 * @param float  $rate  VAT rate in percent.
 */
function jtb_calc_invoice( array $items, $mode, $rate ) {
	$net = 0;
	foreach ( $items as $it ) {
		$net += (int) ( $it['price_cents'] ?? 0 );
	}
	$vat = ( 'vat' === $mode ) ? (int) round( $net * (float) $rate / 100 ) : 0;
	return array(
		'net'   => $net,
		'vat'   => $vat,
		'total' => $net + $vat,
	);
}

/** Minimal markup for contract text: **bold**, lines starting with "- " become hanging bullets. */
function jtb_markup( $text ) {
	$out    = '';
	$lines  = preg_split( '/\r\n|\r|\n/', (string) $text );
	$para   = array();
	$bullet = false;
	$flush  = function () use ( &$para, &$out, &$bullet ) {
		if ( $para ) {
			$out .= '<p>' . implode( '<br>', $para ) . '</p>';
			$para = array();
		}
		if ( $bullet ) {
			$out   .= '</div>';
			$bullet = false;
		}
	};
	foreach ( $lines as $line ) {
		$line = trim( $line );
		if ( '' === $line ) {
			$flush();
			continue;
		}
		$html = preg_replace( '/\*\*(.+?)\*\*/s', '<strong>$1</strong>', jtb_e( $line ) );
		if ( 0 === strpos( $line, '- ' ) ) {
			if ( $para ) {
				$flush();
			}
			if ( ! $bullet ) {
				$out   .= '<div class="bl">';
				$bullet = true;
			}
			$out .= '<div class="bullet">' . $html . '</div>';
		} else {
			if ( $bullet ) {
				$flush();
			}
			$para[] = $html;
		}
	}
	$flush();
	return $out;
}

function jtb_default_settings() {
	return array(
		'sender_name'      => '',
		'sender_street'    => '',
		'sender_city'      => '',
		'sender_phone'     => '',
		'sender_email'     => '',
		'vat_id'           => '',
		'tax_no'           => '',
		'iban'             => '',
		'bic'              => '',
		'wordmark'         => "YOUR\nNAME",
		'logo_id'          => 0,
		'signature_id'     => 0,
		'vat_rate'         => '19',
		'next_invoice_no'  => 1,
		'payment_days'     => 14,
		'invoice_closing'  => '',
		'reverse_text'     => 'Steuerschuldnerschaft des Leistungsempfängers gemäß § 13b UStG (Reverse-Charge).',
		'accent_color'     => '#009fe3',
		'google_client_id' => '',
		'google_secret'    => '',
		'drive_root'       => 'JT Billing',
	);
}
