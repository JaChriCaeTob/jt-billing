<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class JTB_Customers {

	public static function table() {
		global $wpdb;
		return $wpdb->prefix . 'jtb_customers';
	}

	/** Called from JTB_Documents::install() so both tables share one DB version. */
	public static function install() {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$charset = $wpdb->get_charset_collate();
		dbDelta(
			'CREATE TABLE ' . self::table() . " (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			name varchar(255) NOT NULL DEFAULT '',
			address text NOT NULL,
			vat_id varchar(40) NOT NULL DEFAULT '',
			tax_mode varchar(20) NOT NULL DEFAULT 'vat',
			reverse_text text NOT NULL,
			created_at datetime NOT NULL,
			PRIMARY KEY  (id),
			KEY name (name(191))
		) $charset;"
		);
	}

	public static function get( $id ) {
		global $wpdb;
		return $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . self::table() . ' WHERE id = %d', $id ), ARRAY_A );
	}

	public static function all() {
		global $wpdb;
		return $wpdb->get_results( 'SELECT * FROM ' . self::table() . ' ORDER BY name ASC, id ASC', ARRAY_A ) ?: array();
	}

	public static function normalize( array $raw ) {
		return array(
			'name'     => sanitize_text_field( $raw['name'] ?? '' ),
			'address'  => sanitize_textarea_field( $raw['address'] ?? '' ),
			'vat_id'   => strtoupper( preg_replace( '/\s+/', '', sanitize_text_field( $raw['vat_id'] ?? '' ) ) ),
			'tax_mode'     => ( 'reverse' === ( $raw['tax_mode'] ?? '' ) ) ? 'reverse' : 'vat',
			'reverse_text' => sanitize_textarea_field( $raw['reverse_text'] ?? '' ),
		);
	}

	/**
	 * @return int|WP_Error Customer ID.
	 */
	public static function save( array $data, $id = 0 ) {
		global $wpdb;
		if ( '' === $data['name'] ) {
			return new WP_Error( 'jtb_customer_name', 'Please enter the customer name.' );
		}
		$row = array(
			'name'     => mb_substr( $data['name'], 0, 250 ),
			'address'  => $data['address'],
			'vat_id'   => mb_substr( $data['vat_id'], 0, 40 ),
			'tax_mode'     => $data['tax_mode'],
			'reverse_text' => $data['reverse_text'],
		);
		if ( $id ) {
			$wpdb->update( self::table(), $row, array( 'id' => $id ) );
			return (int) $id;
		}
		$row['created_at'] = current_time( 'mysql', true );
		$wpdb->insert( self::table(), $row );
		return (int) $wpdb->insert_id ?: new WP_Error( 'jtb_db', 'Could not save the customer.' );
	}

	public static function delete( $id ) {
		global $wpdb;
		$wpdb->delete( self::table(), array( 'id' => $id ), array( '%d' ) );
	}

	/** Recipient block for an invoice: name, address lines, VAT ID. */
	public static function recipient_text( array $c ) {
		$lines = array( $c['name'] );
		if ( '' !== trim( $c['address'] ) ) {
			$lines[] = trim( $c['address'] );
		}
		if ( '' !== $c['vat_id'] ) {
			$lines[] = 'USt-IdNr: ' . $c['vat_id'];
		}
		return implode( "\n", $lines );
	}
}
