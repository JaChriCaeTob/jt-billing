<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class JTB_Documents {

	const DB_VERSION = '5';

	public static function table() {
		global $wpdb;
		return $wpdb->prefix . 'jtb_documents';
	}

	public static function install() {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$charset = $wpdb->get_charset_collate();
		dbDelta(
			'CREATE TABLE ' . self::table() . " (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			doc_type varchar(20) NOT NULL,
			doc_number varchar(40) NOT NULL DEFAULT '',
			doc_date date NOT NULL,
			customer varchar(255) NOT NULL DEFAULT '',
			title varchar(255) NOT NULL DEFAULT '',
			tax_mode varchar(20) NOT NULL DEFAULT '',
			total_cents bigint(20) NOT NULL DEFAULT 0,
			vat_cents bigint(20) NOT NULL DEFAULT 0,
			data longtext NOT NULL,
			pdf_file varchar(255) NOT NULL DEFAULT '',
			drive_id varchar(255) NOT NULL DEFAULT '',
			drive_url text NOT NULL,
			drive_error text NOT NULL,
			sent_at datetime DEFAULT NULL,
			paid_at datetime DEFAULT NULL,
			created_at datetime NOT NULL,
			PRIMARY KEY  (id),
			KEY doc_type (doc_type),
			KEY doc_date (doc_date)
		) $charset;"
		);
		JTB_Customers::install();
		self::backfill_vat();
		update_option( 'jtb_db_version', self::DB_VERSION );
		self::storage_dir();
	}

	/** Private directory for the generated PDFs (blocked from direct web access). */
	public static function storage_dir() {
		$up  = wp_upload_dir();
		$dir = trailingslashit( $up['basedir'] ) . 'jt-billing';
		if ( ! is_dir( $dir ) ) {
			wp_mkdir_p( $dir );
			file_put_contents( $dir . '/.htaccess', "Require all denied\nDeny from all\n" );
			file_put_contents( $dir . '/index.php', "<?php // Silence is golden.\n" );
		}
		if ( ! is_dir( $dir . '/cache' ) ) {
			wp_mkdir_p( $dir . '/cache' );
		}
		return $dir;
	}

	public static function get( $id ) {
		global $wpdb;
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . self::table() . ' WHERE id = %d', $id ), ARRAY_A );
		if ( $row ) {
			$row['data'] = json_decode( $row['data'], true ) ?: array();
		}
		return $row;
	}

	public static function all( $type = '' ) {
		global $wpdb;
		$where = $type ? $wpdb->prepare( 'WHERE doc_type = %s', $type ) : '';
		return $wpdb->get_results( 'SELECT * FROM ' . self::table() . " $where ORDER BY doc_date DESC, id DESC LIMIT 500", ARRAY_A );
	}

	public static function delete( $id ) {
		global $wpdb;
		$row = self::get( $id );
		if ( ! $row ) {
			return;
		}
		if ( $row['pdf_file'] ) {
			wp_delete_file( self::storage_dir() . '/' . basename( $row['pdf_file'] ) );
		}
		$wpdb->delete( self::table(), array( 'id' => $id ), array( '%d' ) );
	}

	/** Fill vat_cents for invoices saved before that column existed (VAT = total - net of the items). */
	private static function backfill_vat() {
		global $wpdb;
		$rows = $wpdb->get_results( 'SELECT id, total_cents, data FROM ' . self::table() . " WHERE doc_type='invoice' AND tax_mode='vat' AND vat_cents=0 AND total_cents>0", ARRAY_A );
		foreach ( (array) $rows as $r ) {
			$data = json_decode( $r['data'], true ) ?: array();
			$net  = jtb_calc_invoice( (array) ( $data['items'] ?? array() ), 'reverse', 0 )['net'];
			$wpdb->update( self::table(), array( 'vat_cents' => max( 0, (int) $r['total_cents'] - $net ) ), array( 'id' => $r['id'] ) );
		}
	}

	/**
	 * Change the payment status of an invoice.
	 *
	 * @param string $to 'sent', 'unsent' (also clears paid), 'paid' (also sets sent if missing) or 'unpaid'.
	 */
	public static function set_status( array $row, $to ) {
		global $wpdb;
		$now = current_time( 'mysql' );
		$upd = array();
		if ( 'sent' === $to ) {
			$upd = array( 'sent_at' => $now );
		} elseif ( 'unsent' === $to ) {
			$upd = array( 'sent_at' => null, 'paid_at' => null );
		} elseif ( 'paid' === $to ) {
			$upd = array( 'paid_at' => $now );
			if ( empty( $row['sent_at'] ) ) {
				$upd['sent_at'] = $now;
			}
		} elseif ( 'unpaid' === $to ) {
			$upd = array( 'paid_at' => null );
		}
		if ( $upd ) {
			$wpdb->update( self::table(), $upd, array( 'id' => (int) $row['id'] ) );
		}
	}

	/** 'unsent', 'sent', 'overdue' (sent, unpaid, past the payment term) or 'paid'. */
	public static function status( array $row ) {
		if ( ! empty( $row['paid_at'] ) ) {
			return 'paid';
		}
		if ( empty( $row['sent_at'] ) ) {
			return 'unsent';
		}
		$days = (int) JTB_Settings::get()['payment_days'];
		$due  = strtotime( $row['sent_at'] ) + $days * DAY_IN_SECONDS;
		return ( $days > 0 && current_time( 'timestamp' ) > $due ) ? 'overdue' : 'sent';
	}

	/** Due date (Y-m-d H:i:s) of a sent invoice. */
	public static function due_date( array $row ) {
		return gmdate( 'Y-m-d H:i:s', strtotime( $row['sent_at'] ) + (int) JTB_Settings::get()['payment_days'] * DAY_IN_SECONDS );
	}

	/**
	 * Sent invoices of one year grouped by month of the invoice date.
	 *
	 * @return array month (1-12) => array( count, net, vat, gross, paid )
	 */
	public static function finance_by_month( $year ) {
		global $wpdb;
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT MONTH(doc_date) AS m, COUNT(*) AS n, SUM(total_cents - vat_cents) AS net, SUM(vat_cents) AS vat, SUM(total_cents) AS gross,
				SUM(CASE WHEN paid_at IS NOT NULL THEN total_cents ELSE 0 END) AS paid
				FROM ' . self::table() . " WHERE doc_type='invoice' AND sent_at IS NOT NULL AND doc_date BETWEEN %s AND %s GROUP BY MONTH(doc_date)",
				$year . '-01-01',
				$year . '-12-31'
			),
			ARRAY_A
		);
		$out = array();
		for ( $m = 1; $m <= 12; $m++ ) {
			$out[ $m ] = array( 'count' => 0, 'net' => 0, 'vat' => 0, 'gross' => 0, 'paid' => 0 );
		}
		foreach ( (array) $rows as $r ) {
			$out[ (int) $r['m'] ] = array(
				'count' => (int) $r['n'],
				'net'   => (int) $r['net'],
				'vat'   => (int) $r['vat'],
				'gross' => (int) $r['gross'],
				'paid'  => (int) $r['paid'],
			);
		}
		return $out;
	}

	/** Invoices of a year that have not been sent yet: array( count, gross ). */
	public static function unsent_in_year( $year ) {
		global $wpdb;
		$r = $wpdb->get_row(
			$wpdb->prepare( 'SELECT COUNT(*) AS n, COALESCE(SUM(total_cents),0) AS gross FROM ' . self::table() . " WHERE doc_type='invoice' AND sent_at IS NULL AND doc_date BETWEEN %s AND %s", $year . '-01-01', $year . '-12-31' ),
			ARRAY_A
		);
		return array( 'count' => (int) $r['n'], 'gross' => (int) $r['gross'] );
	}

	/** Years that have invoices, newest first, always including the current year. */
	public static function invoice_years() {
		global $wpdb;
		$years   = array_map( 'intval', (array) $wpdb->get_col( 'SELECT DISTINCT YEAR(doc_date) FROM ' . self::table() . " WHERE doc_type='invoice'" ) );
		$years[] = (int) wp_date( 'Y' );
		$years   = array_unique( $years );
		rsort( $years );
		return $years;
	}

	public static function invoice_number_taken( $number, $except_id = 0 ) {
		global $wpdb;
		return (bool) $wpdb->get_var(
			$wpdb->prepare( "SELECT id FROM " . self::table() . " WHERE doc_type='invoice' AND doc_number=%s AND id<>%d", $number, $except_id )
		);
	}

	public static function next_invoice_number() {
		$s = JTB_Settings::get();
		return sprintf( '%04d', (int) $s['next_invoice_no'] );
	}

	/* ---------- input normalisation ---------- */

	public static function normalize_invoice( array $raw ) {
		$items = array();
		foreach ( (array) ( $raw['items'] ?? array() ) as $it ) {
			$desc = sanitize_text_field( $it['desc'] ?? '' );
			if ( '' === $desc ) {
				continue;
			}
			$items[] = array(
				'desc'        => $desc,
				'hours'       => sanitize_text_field( $it['hours'] ?? '' ),
				'price_cents' => jtb_parse_money( $it['price'] ?? '' ),
			);
		}
		$date = sanitize_text_field( $raw['date'] ?? '' );
		return array(
			'number'       => sanitize_text_field( $raw['number'] ?? '' ),
			'date'         => preg_match( '/^\d{4}-\d{2}-\d{2}$/', $date ) ? $date : wp_date( 'Y-m-d' ),
			'customer_id'  => absint( $raw['customer_id'] ?? 0 ),
			'recipient'    => sanitize_textarea_field( $raw['recipient'] ?? '' ),
			'tax_mode'     => ( 'reverse' === ( $raw['tax_mode'] ?? '' ) ) ? 'reverse' : 'vat',
			'reverse_text' => sanitize_textarea_field( $raw['reverse_text'] ?? '' ),
			'note'         => sanitize_textarea_field( $raw['note'] ?? '' ),
			'items'        => $items,
		);
	}

	public static function normalize_contract( array $raw ) {
		$sections = array();
		foreach ( (array) ( $raw['sections'] ?? array() ) as $sec ) {
			$h = sanitize_text_field( $sec['heading'] ?? '' );
			$b = sanitize_textarea_field( $sec['body'] ?? '' );
			if ( '' === $h && '' === trim( $b ) ) {
				continue;
			}
			$sections[] = array( 'heading' => $h, 'body' => $b );
		}
		$date = sanitize_text_field( $raw['date'] ?? '' );
		return array(
			'date'        => preg_match( '/^\d{4}-\d{2}-\d{2}$/', $date ) ? $date : wp_date( 'Y-m-d' ),
			'title'       => sanitize_text_field( $raw['title'] ?? '' ),
			'customer'    => sanitize_text_field( $raw['customer'] ?? '' ),
			'customer_id' => absint( $raw['customer_id'] ?? 0 ),
			'salutation'  => sanitize_text_field( $raw['salutation'] ?? '' ),
			'sections'    => $sections,
			'closing'     => sanitize_textarea_field( $raw['closing'] ?? '' ),
		);
	}

	public static function default_contract() {
		return array(
			'date'        => wp_date( 'Y-m-d' ),
			'title'       => '',
			'customer'    => '',
			'customer_id' => 0,
			'salutation'  => '',
			'sections'    => array(
				array(
					'heading' => '',
					'body'    => '',
				),
			),
			'closing'     => '',
		);
	}

	/* ---------- save / generate ---------- */

	/**
	 * Create or update a document, render the PDF and upload it to Drive.
	 *
	 * @return array|WP_Error array( 'id' => int, 'drive_error' => string )
	 */
	public static function save( $type, array $data, $id = 0 ) {
		global $wpdb;
		$settings = JTB_Settings::get();

		if ( 'invoice' === $type ) {
			if ( empty( $data['items'] ) ) {
				return new WP_Error( 'jtb_items', 'Please add at least one line item.' );
			}
			if ( '' === trim( $data['recipient'] ) ) {
				return new WP_Error( 'jtb_recipient', 'Please enter the invoice recipient.' );
			}
			if ( '' === $data['number'] ) {
				$data['number'] = self::next_invoice_number();
			}
			if ( self::invoice_number_taken( $data['number'], $id ) ) {
				return new WP_Error( 'jtb_dupe', 'Invoice number ' . $data['number'] . ' already exists.' );
			}
			$calc     = jtb_calc_invoice( $data['items'], $data['tax_mode'], $settings['vat_rate'] );
			$customer = trim( strtok( $data['recipient'], "\n" ) );
			$number   = $data['number'];
			$title    = $data['items'][0]['desc'];
			$total    = $calc['total'];
			$vat      = $calc['vat'];
			$mode     = $data['tax_mode'];
		} else {
			if ( '' === $data['title'] ) {
				return new WP_Error( 'jtb_title', 'Please enter a contract title.' );
			}
			$customer = $data['customer'];
			$number   = '';
			$title    = $data['title'];
			$total    = 0;
			$vat      = 0;
			$mode     = '';
		}

		$row = array(
			'doc_type'    => $type,
			'doc_number'  => $number,
			'doc_date'    => $data['date'],
			'customer'    => mb_substr( $customer, 0, 250 ),
			'title'       => mb_substr( $title, 0, 250 ),
			'tax_mode'    => $mode,
			'total_cents' => $total,
			'vat_cents'   => $vat,
			'data'        => wp_json_encode( $data, JSON_UNESCAPED_UNICODE ),
		);
		if ( $id ) {
			$wpdb->update( self::table(), $row, array( 'id' => $id ) );
		} else {
			$row['created_at']  = current_time( 'mysql', true );
			$row['drive_url']   = '';
			$row['drive_error'] = '';
			$wpdb->insert( self::table(), $row );
			$id = (int) $wpdb->insert_id;
			// Advance the invoice counter past the number just used.
			if ( 'invoice' === $type && ctype_digit( $number ) && (int) $number >= (int) $settings['next_invoice_no'] ) {
				JTB_Settings::update( array( 'next_invoice_no' => (int) $number + 1 ) );
			}
		}
		if ( ! $id ) {
			return new WP_Error( 'jtb_db', 'Could not save the document.' );
		}

		$gen = self::generate( $id );
		return is_wp_error( $gen ) ? $gen : array( 'id' => $id, 'drive_error' => $gen );
	}

	public static function file_name( array $row ) {
		if ( 'invoice' === $row['doc_type'] ) {
			$base = 'Rechnung_' . $row['doc_number'] . '_' . $row['customer'];
		} else {
			$base = 'Vertrag_' . $row['title'] . '_' . $row['customer'];
		}
		$base = trim( preg_replace( '/[^A-Za-z0-9._-]+/', '_', remove_accents( $base ) ), '_' );
		return $base . '.pdf';
	}

	/**
	 * (Re)build the PDF for a stored document and upload to Drive.
	 *
	 * @return string|WP_Error Drive error message ('' on success or when Drive is not connected).
	 */
	public static function generate( $id ) {
		global $wpdb;
		$row = self::get( $id );
		if ( ! $row ) {
			return new WP_Error( 'jtb_missing', 'Document not found.' );
		}
		$settings = JTB_Settings::for_render();
		$html     = jtb_render_document( $row['doc_type'], $settings, $row['data'] );
		$pdf      = self::html_to_pdf( $html );
		if ( is_wp_error( $pdf ) ) {
			return $pdf;
		}
		$dir  = self::storage_dir();
		$name = self::file_name( $row );
		if ( $row['pdf_file'] && $row['pdf_file'] !== $name ) {
			wp_delete_file( $dir . '/' . basename( $row['pdf_file'] ) );
		}
		if ( false === file_put_contents( $dir . '/' . $name, $pdf ) ) {
			return new WP_Error( 'jtb_write', 'Could not write the PDF to ' . $dir );
		}
		$update = array( 'pdf_file' => $name );

		$drive_error = '';
		if ( JTB_Drive::is_connected() ) {
			$year = substr( $row['doc_date'], 0, 4 );
			$res  = JTB_Drive::upload(
				$dir . '/' . $name,
				$name,
				array( $settings['drive_root'], 'invoice' === $row['doc_type'] ? 'Rechnungen' : 'Verträge', $year ),
				$row['drive_id']
			);
			if ( is_wp_error( $res ) ) {
				$drive_error           = $res->get_error_message();
				$update['drive_error'] = $drive_error;
			} else {
				$update['drive_id']    = $res['id'];
				$update['drive_url']   = $res['url'];
				$update['drive_error'] = '';
			}
		}
		$wpdb->update( self::table(), $update, array( 'id' => $id ) );
		return $drive_error;
	}

	public static function html_to_pdf( $html ) {
		if ( ! extension_loaded( 'mbstring' ) || ! extension_loaded( 'dom' ) ) {
			return new WP_Error( 'jtb_ext', 'PDF generation needs the PHP extensions "mbstring" and "dom".' );
		}
		require_once JTB_DIR . 'lib/dompdf/autoload.inc.php';
		$cache   = self::storage_dir() . '/cache';
		$options = new Dompdf\Options();
		$options->set( 'chroot', array( JTB_DIR, dirname( self::storage_dir() ) ) );
		$options->set( 'fontDir', $cache );
		$options->set( 'fontCache', $cache );
		$options->set( 'tempDir', $cache );
		$options->set( 'isRemoteEnabled', false );
		try {
			$pdf = new Dompdf\Dompdf( $options );
			$pdf->loadHtml( $html, 'UTF-8' );
			$pdf->setPaper( 'A4' );
			$pdf->render();
			return $pdf->output();
		} catch ( \Throwable $e ) {
			return new WP_Error( 'jtb_pdf', 'PDF error: ' . $e->getMessage() );
		}
	}
}
