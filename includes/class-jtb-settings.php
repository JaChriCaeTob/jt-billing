<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class JTB_Settings {

	const OPTION = 'jtb_settings';

	public static function get() {
		$saved = get_option( self::OPTION, array() );
		return array_merge( jtb_default_settings(), is_array( $saved ) ? $saved : array() );
	}

	public static function update( array $new ) {
		update_option( self::OPTION, array_merge( self::get(), $new ), false );
	}

	public static function sanitize( array $in ) {
		$text = array( 'sender_name', 'sender_street', 'sender_city', 'sender_phone', 'vat_id', 'tax_no', 'iban', 'bic', 'invoice_closing', 'reverse_text', 'google_client_id', 'google_secret', 'drive_root' );
		$out  = array();
		foreach ( $text as $k ) {
			if ( isset( $in[ $k ] ) ) {
				$out[ $k ] = sanitize_text_field( $in[ $k ] );
			}
		}
		if ( isset( $in['sender_email'] ) ) {
			$out['sender_email'] = sanitize_email( $in['sender_email'] );
		}
		if ( isset( $in['wordmark'] ) ) {
			$out['wordmark'] = sanitize_textarea_field( $in['wordmark'] );
		}
		if ( isset( $in['accent_color'] ) ) {
			$out['accent_color'] = sanitize_hex_color( $in['accent_color'] ) ?: '#009fe3';
		}
		if ( isset( $in['vat_rate'] ) ) {
			$out['vat_rate'] = (string) max( 0, min( 100, (float) str_replace( ',', '.', $in['vat_rate'] ) ) );
		}
		if ( isset( $in['payment_days'] ) ) {
			$out['payment_days'] = max( 0, min( 365, (int) $in['payment_days'] ) );
		}
		if ( isset( $in['next_invoice_no'] ) ) {
			$out['next_invoice_no'] = max( 1, (int) $in['next_invoice_no'] );
		}
		foreach ( array( 'logo_id', 'signature_id' ) as $k ) {
			if ( isset( $in[ $k ] ) ) {
				$out[ $k ] = absint( $in[ $k ] );
			}
		}
		return $out;
	}

	/** Settings plus resolved file paths for the renderer. */
	public static function for_render() {
		$s                    = self::get();
		$s['_font_dir']       = JTB_DIR . 'assets/fonts';
		$s['_logo_path']      = $s['logo_id'] ? get_attached_file( $s['logo_id'] ) : '';
		$custom               = $s['signature_id'] ? get_attached_file( $s['signature_id'] ) : '';
		$s['_signature_path'] = ( $custom && is_readable( $custom ) ) ? $custom : '';
		return $s;
	}
}
