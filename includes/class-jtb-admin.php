<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class JTB_Admin {

	const CAP = 'manage_options';

	public function __construct() {
		add_action( 'admin_menu', array( $this, 'menu' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'assets' ) );
		add_action( 'admin_post_jtb_save_document', array( $this, 'save_document' ) );
		add_action( 'admin_post_jtb_download', array( $this, 'download' ) );
		add_action( 'admin_post_jtb_delete', array( $this, 'delete' ) );
		add_action( 'admin_post_jtb_status', array( $this, 'change_status' ) );
		add_action( 'admin_post_jtb_resync', array( $this, 'resync' ) );
		add_action( 'admin_post_jtb_save_customer', array( $this, 'save_customer' ) );
		add_action( 'admin_post_jtb_delete_customer', array( $this, 'delete_customer' ) );
		add_action( 'admin_post_jtb_save_settings', array( $this, 'save_settings' ) );
		add_action( 'admin_post_jtb_oauth_cb', array( $this, 'oauth_callback' ) );
		add_action( 'admin_post_jtb_disconnect', array( $this, 'disconnect' ) );
	}

	public function menu() {
		add_menu_page( 'JT Billing', 'JT Billing', self::CAP, 'jt-billing', array( $this, 'page_dashboard' ), 'dashicons-media-spreadsheet', 58 );
		add_submenu_page( 'jt-billing', 'Documents', 'Documents', self::CAP, 'jt-billing', array( $this, 'page_dashboard' ) );
		add_submenu_page( 'jt-billing', 'New invoice', 'New invoice', self::CAP, 'jt-billing-invoice', array( $this, 'page_invoice' ) );
		add_submenu_page( 'jt-billing', 'New contract', 'New contract', self::CAP, 'jt-billing-contract', array( $this, 'page_contract' ) );
		add_submenu_page( 'jt-billing', 'Finances', 'Finances', self::CAP, 'jt-billing-finances', array( $this, 'page_finances' ) );
		add_submenu_page( 'jt-billing', 'Customers', 'Customers', self::CAP, 'jt-billing-customers', array( $this, 'page_customers' ) );
		add_submenu_page( 'jt-billing', 'Settings', 'Settings', self::CAP, 'jt-billing-settings', array( $this, 'page_settings' ) );
	}

	public function assets( $hook ) {
		if ( false === strpos( $hook, 'jt-billing' ) ) {
			return;
		}
		wp_enqueue_style( 'jtb-admin', JTB_URL . 'assets/admin.css', array(), JTB_VERSION );
		wp_enqueue_script( 'jtb-admin', JTB_URL . 'assets/admin.js', array(), JTB_VERSION, true );
		wp_enqueue_media();
	}

	private function guard() {
		if ( ! current_user_can( self::CAP ) ) {
			wp_die( 'Not allowed.', 403 );
		}
	}

	private function back( $page, $args = array() ) {
		wp_safe_redirect( add_query_arg( $args, admin_url( 'admin.php?page=' . $page ) ) );
		exit;
	}

	/* ---------- pages ---------- */

	private function notices() {
		$m = isset( $_GET['jtb_msg'] ) ? sanitize_text_field( wp_unslash( $_GET['jtb_msg'] ) ) : '';
		$e = isset( $_GET['jtb_err'] ) ? sanitize_text_field( wp_unslash( $_GET['jtb_err'] ) ) : '';
		$w = isset( $_GET['jtb_warn'] ) ? sanitize_text_field( wp_unslash( $_GET['jtb_warn'] ) ) : '';
		if ( $m ) {
			echo '<div class="notice notice-success is-dismissible"><p>' . esc_html( $m ) . '</p></div>';
		}
		if ( $w ) {
			echo '<div class="notice notice-warning is-dismissible"><p>' . esc_html( $w ) . '</p></div>';
		}
		if ( $e ) {
			echo '<div class="notice notice-error is-dismissible"><p>' . esc_html( $e ) . '</p></div>';
		}
	}

	public function page_dashboard() {
		$this->guard();
		$docs = JTB_Documents::all();
		echo '<div class="wrap jtb"><h1 class="wp-heading-inline">JT Billing</h1> ';
		echo '<a class="page-title-action" href="' . esc_url( admin_url( 'admin.php?page=jt-billing-invoice' ) ) . '">New invoice</a> ';
		echo '<a class="page-title-action" href="' . esc_url( admin_url( 'admin.php?page=jt-billing-contract' ) ) . '">New contract</a><hr class="wp-header-end">';
		$this->notices();
		if ( ! JTB_Drive::is_connected() ) {
			echo '<div class="notice notice-info"><p>Google Drive is not connected, PDFs are only stored on this server. <a href="' . esc_url( admin_url( 'admin.php?page=jt-billing-settings' ) ) . '">Connect Google Drive</a></p></div>';
		}
		echo '<table class="widefat striped"><thead><tr><th>Date</th><th>Type</th><th>No.</th><th>Customer / Title</th><th>Total</th><th>Status</th><th>Drive</th><th></th></tr></thead><tbody>';
		if ( ! $docs ) {
			echo '<tr><td colspan="8">No documents yet.</td></tr>';
		}
		foreach ( $docs as $d ) {
			$inv   = 'invoice' === $d['doc_type'];
			$edit  = admin_url( 'admin.php?page=' . ( $inv ? 'jt-billing-invoice' : 'jt-billing-contract' ) . '&id=' . (int) $d['id'] );
			$dl    = wp_nonce_url( admin_url( 'admin-post.php?action=jtb_download&id=' . (int) $d['id'] ), 'jtb_doc_' . $d['id'] );
			$sync  = wp_nonce_url( admin_url( 'admin-post.php?action=jtb_resync&id=' . (int) $d['id'] ), 'jtb_doc_' . $d['id'] );
			$del   = wp_nonce_url( admin_url( 'admin-post.php?action=jtb_delete&id=' . (int) $d['id'] ), 'jtb_doc_' . $d['id'] );
			$st    = $inv ? JTB_Documents::status( $d ) : '';
			echo '<tr class="' . ( $st ? 'jtb-st-' . esc_attr( $st ) : '' ) . '"><td>' . esc_html( jtb_date_de( $d['doc_date'] ) ) . '</td>';
			echo '<td>' . ( $inv ? 'Invoice' : 'Contract' ) . ( $inv ? ( 'reverse' === $d['tax_mode'] ? ' <small>(no VAT)</small>' : ' <small>(+ VAT)</small>' ) : '' ) . '</td>';
			echo '<td>' . esc_html( $d['doc_number'] ) . '</td>';
			echo '<td><strong>' . esc_html( $d['customer'] ) . '</strong><br><small>' . esc_html( $d['title'] ) . '</small></td>';
			echo '<td>' . ( $inv ? esc_html( jtb_fmt_cents( $d['total_cents'] ) ) . ' €' : '–' ) . '</td><td>';
			if ( $inv ) {
				$this->status_cell( $d, $st );
			} else {
				echo '–';
			}
			echo '</td><td>';
			if ( $d['drive_url'] ) {
				echo '<a href="' . esc_url( $d['drive_url'] ) . '" target="_blank" rel="noopener">Open in Drive</a>';
			} elseif ( $d['drive_error'] ) {
				echo '<span style="color:#b32d2e" title="' . esc_attr( $d['drive_error'] ) . '">Upload failed</span>';
			} else {
				echo '–';
			}
			echo '</td><td><a href="' . esc_url( $dl ) . '">PDF</a> | <a href="' . esc_url( $edit ) . '">Edit</a>';
			if ( JTB_Drive::is_connected() ) {
				echo ' | <a href="' . esc_url( $sync ) . '">' . ( $d['drive_url'] ? 'Re-upload' : 'Upload' ) . '</a>';
			}
			echo ' | <a href="' . esc_url( $del ) . '" onclick="return confirm(\'Delete this document? The copy in Google Drive is kept.\')" style="color:#b32d2e">Delete</a></td></tr>';
		}
		echo '</tbody></table></div>';
	}

	private function status_link( array $d, $to ) {
		return wp_nonce_url( admin_url( 'admin-post.php?action=jtb_status&to=' . $to . '&id=' . (int) $d['id'] ), 'jtb_doc_' . $d['id'] );
	}

	private function status_cell( array $d, $st ) {
		$labels = array( 'unsent' => 'Not sent', 'sent' => 'Sent', 'overdue' => 'Overdue', 'paid' => 'Paid' );
		echo '<span class="jtb-badge jtb-badge-' . esc_attr( $st ) . '">' . esc_html( $labels[ $st ] ) . '</span><br>';
		if ( 'unsent' === $st ) {
			echo '<a class="button button-small" href="' . esc_url( $this->status_link( $d, 'sent' ) ) . '">Mark as sent</a>';
			return;
		}
		if ( 'paid' === $st ) {
			echo '<small>Paid ' . esc_html( jtb_date_de( $d['paid_at'] ) ) . '</small><br><a href="' . esc_url( $this->status_link( $d, 'unpaid' ) ) . '"><small>Mark as unpaid</small></a>';
			return;
		}
		echo '<small>Sent ' . esc_html( jtb_date_de( $d['sent_at'] ) ) . ' · due ' . esc_html( jtb_date_de( JTB_Documents::due_date( $d ) ) ) . '</small><br>';
		echo '<a class="button button-small" href="' . esc_url( $this->status_link( $d, 'paid' ) ) . '">Mark as paid</a> ';
		echo '<a href="' . esc_url( $this->status_link( $d, 'unsent' ) ) . '"><small>Not sent</small></a>';
	}

	public function page_finances() {
		$this->guard();
		$years = JTB_Documents::invoice_years();
		$year  = isset( $_GET['y'] ) ? absint( $_GET['y'] ) : (int) wp_date( 'Y' );
		$month = isset( $_GET['m'] ) ? absint( $_GET['m'] ) : (int) wp_date( 'n' );
		if ( ! in_array( $year, $years, true ) ) {
			$year = $years[0];
		}
		$month  = max( 1, min( 12, $month ) );
		$months = JTB_Documents::finance_by_month( $year );
		$sum    = array( 'count' => 0, 'net' => 0, 'vat' => 0, 'gross' => 0, 'paid' => 0 );
		foreach ( $months as $row ) {
			foreach ( $sum as $k => $v ) {
				$sum[ $k ] += $row[ $k ];
			}
		}
		$mname  = function ( $m ) {
			return date_i18n( 'F', mktime( 0, 0, 0, $m, 1, 2000 ) );
		};
		$unsent = JTB_Documents::unsent_in_year( $year );

		echo '<div class="wrap jtb"><h1>Finances</h1>';
		echo '<form method="get" class="jtb-fin-filter"><input type="hidden" name="page" value="jt-billing-finances">';
		echo '<select name="m">';
		for ( $m = 1; $m <= 12; $m++ ) {
			echo '<option value="' . (int) $m . '"' . selected( $month, $m, false ) . '>' . esc_html( $mname( $m ) ) . '</option>';
		}
		echo '</select> <select name="y">';
		foreach ( $years as $y ) {
			echo '<option value="' . (int) $y . '"' . selected( $year, $y, false ) . '>' . (int) $y . '</option>';
		}
		echo '</select> <button class="button">Show</button></form>';

		echo '<div class="jtb-fin-cards">';
		$this->finance_card( $mname( $month ) . ' ' . $year, $months[ $month ] );
		$this->finance_card( 'Year ' . $year, $sum );
		echo '</div>';

		if ( $unsent['count'] ) {
			echo '<p class="description">' . (int) $unsent['count'] . ' invoice' . ( 1 === $unsent['count'] ? '' : 's' ) . ' from ' . (int) $year . ' not sent yet (' . esc_html( jtb_fmt_cents( $unsent['gross'] ) ) . ' € gross) – not included above.</p>';
		}

		echo '<h2>By month</h2><table class="widefat striped jtb-fin-table"><thead><tr><th>Month</th><th>Invoices</th><th>Net</th><th>VAT</th><th>Gross</th><th>Paid</th><th>Outstanding</th></tr></thead><tbody>';
		foreach ( $months as $m => $row ) {
			echo '<tr' . ( $m === $month ? ' class="jtb-fin-current"' : '' ) . '><td><a href="' . esc_url( admin_url( 'admin.php?page=jt-billing-finances&y=' . $year . '&m=' . $m ) ) . '">' . esc_html( $mname( $m ) ) . '</a></td>';
			$this->finance_cells( $row );
			echo '</tr>';
		}
		echo '</tbody><tfoot><tr><th>Total ' . (int) $year . '</th>';
		$this->finance_cells( $sum, 'th' );
		echo '</tr></tfoot></table>';
		echo '<p class="description">Counts invoices marked as sent or paid, grouped by invoice date. Reverse-charge invoices add to net and gross but not to VAT.</p></div>';
	}

	private function finance_cells( array $r, $tag = 'td' ) {
		$cells = array( (string) $r['count'], jtb_fmt_cents( $r['net'] ) . ' €', jtb_fmt_cents( $r['vat'] ) . ' €', jtb_fmt_cents( $r['gross'] ) . ' €', jtb_fmt_cents( $r['paid'] ) . ' €', jtb_fmt_cents( $r['gross'] - $r['paid'] ) . ' €' );
		foreach ( $cells as $c ) {
			echo '<' . $tag . '>' . esc_html( $c ) . '</' . $tag . '>';
		}
	}

	private function finance_card( $title, array $r ) {
		echo '<div class="jtb-fin-card"><h3>' . esc_html( $title ) . '</h3>';
		echo '<div class="jtb-fin-big">' . esc_html( jtb_fmt_cents( $r['gross'] ) ) . ' €<small>gross billed · ' . (int) $r['count'] . ' invoice' . ( 1 === $r['count'] ? '' : 's' ) . '</small></div>';
		echo '<dl><dt>Net</dt><dd>' . esc_html( jtb_fmt_cents( $r['net'] ) ) . ' €</dd>';
		echo '<dt>VAT</dt><dd><strong>' . esc_html( jtb_fmt_cents( $r['vat'] ) ) . ' €</strong></dd>';
		echo '<dt>Paid</dt><dd>' . esc_html( jtb_fmt_cents( $r['paid'] ) ) . ' €</dd>';
		echo '<dt>Outstanding</dt><dd>' . esc_html( jtb_fmt_cents( $r['gross'] - $r['paid'] ) ) . ' €</dd></dl></div>';
	}

	public function page_invoice() {
		$this->guard();
		$s    = JTB_Settings::get();
		$id   = isset( $_GET['id'] ) ? absint( $_GET['id'] ) : 0;
		$row  = $id ? JTB_Documents::get( $id ) : null;
		$d    = ( $row && 'invoice' === $row['doc_type'] ) ? $row['data'] : array(
			'number'       => JTB_Documents::next_invoice_number(),
			'date'         => wp_date( 'Y-m-d' ),
			'customer_id'  => 0,
			'recipient'    => '',
			'tax_mode'     => 'vat',
			'reverse_text' => $s['reverse_text'],
			'note'         => '',
			'items'        => array( array( 'desc' => '', 'hours' => '', 'price_cents' => 0 ) ),
		);
		if ( ! $row ) {
			$id = 0;
		}
		echo '<div class="wrap jtb"><h1>' . ( $id ? 'Edit invoice ' . esc_html( $d['number'] ) : 'New invoice' ) . '</h1>';
		$this->notices();
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="jtb-form" data-vat-rate="' . esc_attr( $s['vat_rate'] ) . '">';
		wp_nonce_field( 'jtb_save_document' );
		echo '<input type="hidden" name="action" value="jtb_save_document"><input type="hidden" name="doc_type" value="invoice"><input type="hidden" name="id" value="' . (int) $id . '">';
		echo '<table class="form-table"><tr><th>Invoice no.</th><td><input name="jtb[number]" value="' . esc_attr( $d['number'] ) . '" class="small-text" required></td></tr>';
		echo '<tr><th>Date</th><td><input type="date" name="jtb[date]" value="' . esc_attr( $d['date'] ) . '" required></td></tr>';
		$this->customer_row( $d['customer_id'] ?? 0, 'recipient' );
		echo '<tr><th>Invoice to</th><td><textarea name="jtb[recipient]" id="jtb-recipient" rows="5" class="large-text" placeholder="Company / name&#10;Street&#10;ZIP City&#10;VAT ID (if any)" required>' . esc_textarea( $d['recipient'] ) . '</textarea></td></tr>';
		echo '<tr><th>Taxation</th><td><label><input type="radio" name="jtb[tax_mode]" value="vat"' . checked( $d['tax_mode'], 'vat', false ) . '> With VAT (' . esc_html( $s['vat_rate'] ) . ' % added to the total)</label><br>';
		echo '<label><input type="radio" name="jtb[tax_mode]" value="reverse"' . checked( $d['tax_mode'], 'reverse', false ) . '> Without VAT (a note is printed below the table)</label></td></tr>';
		$note = '' !== trim( $d['reverse_text'] ?? '' ) ? $d['reverse_text'] : $s['reverse_text'];
		echo '<tr class="jtb-reverse-row"><th><label for="jtb-reverse-text">No-VAT note</label></th><td><textarea name="jtb[reverse_text]" id="jtb-reverse-text" rows="2" class="large-text" data-default="' . esc_attr( $s['reverse_text'] ) . '">' . esc_textarea( $note ) . '</textarea>';
		echo '<p class="description">Printed on this invoice instead of VAT. Filled from the customer or the default in Settings; edit it for this invoice if needed. <a href="#" class="jtb-reverse-reset">Reset to default</a></p></td></tr>';
		echo '<tr><th>Line items</th><td><table class="widefat jtb-items"><thead><tr><th>Description</th><th style="width:120px">Hours</th><th style="width:140px">Price (net, €)</th><th style="width:30px"></th></tr></thead><tbody>';
		foreach ( $d['items'] as $i => $it ) {
			$this->item_row( $i, $it );
		}
		echo '</tbody></table><p><button type="button" class="button" id="jtb-add-item">+ Add line</button></p>';
		echo '<template id="jtb-item-tpl">';
		$this->item_row( '__i__', array( 'desc' => '', 'hours' => '', 'price_cents' => 0 ) );
		echo '</template>';
		echo '<div class="jtb-totals"><div>Net: <strong id="jtb-net">0,00</strong> €</div><div class="jtb-vatline">VAT: <strong id="jtb-vat">0,00</strong> €</div><div>Total: <strong id="jtb-total">0,00</strong> €</div></div></td></tr>';
		echo '<tr><th>Extra note</th><td><textarea name="jtb[note]" rows="2" class="large-text" placeholder="Optional text printed above the closing line">' . esc_textarea( $d['note'] ) . '</textarea></td></tr></table>';
		submit_button( $id ? 'Save & regenerate PDF' : 'Create invoice & save to Drive' );
		echo '</form></div>';
	}

	private function item_row( $i, $it ) {
		$price = $it['price_cents'] ? jtb_fmt_cents( $it['price_cents'] ) : '';
		echo '<tr class="jtb-item"><td><input class="widefat" name="jtb[items][' . esc_attr( $i ) . '][desc]" value="' . esc_attr( $it['desc'] ) . '"></td>';
		echo '<td><input class="widefat" name="jtb[items][' . esc_attr( $i ) . '][hours]" value="' . esc_attr( $it['hours'] ) . '"></td>';
		echo '<td><input class="widefat jtb-price" name="jtb[items][' . esc_attr( $i ) . '][price]" value="' . esc_attr( $price ) . '" inputmode="decimal"></td>';
		echo '<td><button type="button" class="button-link jtb-rm" aria-label="Remove">&times;</button></td></tr>';
	}

	public function page_contract() {
		$this->guard();
		$id  = isset( $_GET['id'] ) ? absint( $_GET['id'] ) : 0;
		$row = $id ? JTB_Documents::get( $id ) : null;
		$d   = ( $row && 'contract' === $row['doc_type'] ) ? $row['data'] : JTB_Documents::default_contract();
		if ( ! $row ) {
			$id = 0;
		}
		echo '<div class="wrap jtb"><h1>' . ( $id ? 'Edit contract' : 'New contract' ) . '</h1>';
		$this->notices();
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="jtb-form">';
		wp_nonce_field( 'jtb_save_document' );
		echo '<input type="hidden" name="action" value="jtb_save_document"><input type="hidden" name="doc_type" value="contract"><input type="hidden" name="id" value="' . (int) $id . '">';
		echo '<table class="form-table"><tr><th>Date</th><td><input type="date" name="jtb[date]" value="' . esc_attr( $d['date'] ) . '" required> <span class="description">Also used as signature date.</span></td></tr>';
		$this->customer_row( $d['customer_id'] ?? 0, 'customer' );
		echo '<tr><th>Customer</th><td><input name="jtb[customer]" id="jtb-customer" value="' . esc_attr( $d['customer'] ) . '" class="regular-text" placeholder="Used in the file name" required></td></tr>';
		echo '<tr><th>Title</th><td><input name="jtb[title]" value="' . esc_attr( $d['title'] ) . '" class="regular-text" required></td></tr>';
		echo '<tr><th>Salutation</th><td><input name="jtb[salutation]" value="' . esc_attr( $d['salutation'] ) . '" class="large-text"></td></tr>';
		echo '<tr><th>Sections</th><td><div id="jtb-sections">';
		foreach ( $d['sections'] as $i => $sec ) {
			$this->section_block( $i, $sec );
		}
		echo '</div><p><button type="button" class="button" id="jtb-add-section">+ Add section</button></p>';
		echo '<template id="jtb-section-tpl">';
		$this->section_block( '__i__', array( 'heading' => '', 'body' => '' ) );
		echo '</template><p class="description">In the text: <code>**bold**</code>, and lines starting with <code>- </code> become bullet points. Long texts flow onto a second page automatically; the signature lines always sit at the end of the last page.</p></td></tr>';
		echo '<tr><th>Closing</th><td><textarea name="jtb[closing]" rows="4" class="large-text">' . esc_textarea( $d['closing'] ) . '</textarea></td></tr></table>';
		submit_button( $id ? 'Save & regenerate PDF' : 'Create contract & save to Drive' );
		echo '</form></div>';
	}

	private function section_block( $i, $sec ) {
		echo '<div class="jtb-section"><input class="widefat" name="jtb[sections][' . esc_attr( $i ) . '][heading]" value="' . esc_attr( $sec['heading'] ) . '" placeholder="Heading (optional)">';
		echo '<textarea class="widefat" rows="6" name="jtb[sections][' . esc_attr( $i ) . '][body]">' . esc_textarea( $sec['body'] ) . '</textarea>';
		echo '<button type="button" class="button-link jtb-rm-section">Remove section</button></div>';
	}

	/**
	 * Dropdown of saved customers. Picking one fills the linked field via admin.js.
	 *
	 * @param int    $selected Customer ID stored on the document.
	 * @param string $target   'recipient' (invoice textarea) or 'customer' (contract name field).
	 */
	private function customer_row( $selected, $target ) {
		$customers = JTB_Customers::all();
		$manage    = admin_url( 'admin.php?page=jt-billing-customers' );
		echo '<tr><th><label for="jtb-customer-select">Saved customer</label></th><td>';
		if ( ! $customers ) {
			echo '<input type="hidden" name="jtb[customer_id]" value="0"><span class="description">No customers saved yet. <a href="' . esc_url( $manage ) . '">Add customers</a> to fill this form with one click.</span></td></tr>';
			return;
		}
		echo '<select id="jtb-customer-select" name="jtb[customer_id]" data-target="' . esc_attr( $target ) . '"><option value="0">– Enter manually –</option>';
		foreach ( $customers as $c ) {
			echo '<option value="' . (int) $c['id'] . '"' . selected( (int) $selected, (int) $c['id'], false )
				. ' data-name="' . esc_attr( $c['name'] ) . '" data-tax="' . esc_attr( $c['tax_mode'] ) . '" data-note="' . esc_attr( $c['reverse_text'] ) . '" data-recipient="' . esc_attr( JTB_Customers::recipient_text( $c ) ) . '">'
				. esc_html( $c['name'] ) . ( $c['vat_id'] ? ' (' . esc_html( $c['vat_id'] ) . ')' : '' ) . '</option>';
		}
		echo '</select> <a href="' . esc_url( $manage ) . '">Manage customers</a>';
		echo '<p class="description">Fills the ' . ( 'recipient' === $target ? 'recipient address and taxation' : 'customer name' ) . ' below; you can still edit it afterwards.</p></td></tr>';
	}

	public function page_customers() {
		$this->guard();
		$id   = isset( $_GET['id'] ) ? absint( $_GET['id'] ) : 0;
		$c    = $id ? JTB_Customers::get( $id ) : null;
		$id   = $c ? (int) $c['id'] : 0;
		$c    = $c ?: array( 'name' => '', 'address' => '', 'vat_id' => '', 'tax_mode' => 'vat', 'reverse_text' => '' );
		$list = JTB_Customers::all();

		echo '<div class="wrap jtb"><h1 class="wp-heading-inline">Customers</h1>';
		if ( $id ) {
			echo ' <a class="page-title-action" href="' . esc_url( admin_url( 'admin.php?page=jt-billing-customers' ) ) . '">Add new</a>';
		}
		echo '<hr class="wp-header-end">';
		$this->notices();

		echo '<h2>' . ( $id ? 'Edit customer' : 'Add customer' ) . '</h2>';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="jtb-form">';
		wp_nonce_field( 'jtb_save_customer' );
		echo '<input type="hidden" name="action" value="jtb_save_customer"><input type="hidden" name="id" value="' . (int) $id . '">';
		echo '<table class="form-table">';
		echo '<tr><th><label for="jtb-c-name">Name</label></th><td><input id="jtb-c-name" name="c[name]" value="' . esc_attr( $c['name'] ) . '" class="regular-text" placeholder="Company / name" required></td></tr>';
		echo '<tr><th><label for="jtb-c-address">Address</label></th><td><textarea id="jtb-c-address" name="c[address]" rows="4" class="large-text" placeholder="Street&#10;ZIP City&#10;Country (optional)">' . esc_textarea( $c['address'] ) . '</textarea></td></tr>';
		echo '<tr><th><label for="jtb-c-vat">USt-IdNr</label></th><td><input id="jtb-c-vat" name="c[vat_id]" value="' . esc_attr( $c['vat_id'] ) . '" class="regular-text" placeholder="Optional, e.g. ATU12345678"></td></tr>';
		$tax = $c['tax_mode'] ?? 'vat';
		echo '<tr><th>Taxation</th><td><label><input type="radio" name="c[tax_mode]" value="vat"' . checked( $tax, 'vat', false ) . '> With VAT</label><br>';
		echo '<label><input type="radio" name="c[tax_mode]" value="reverse"' . checked( $tax, 'reverse', false ) . '> Without VAT</label>';
		echo '<p class="description">Preselected on new invoices for this customer.</p></td></tr>';
		echo '<tr class="jtb-reverse-row"><th><label for="jtb-c-reverse">No-VAT note</label></th><td><textarea id="jtb-c-reverse" name="c[reverse_text]" rows="2" class="large-text" placeholder="' . esc_attr( JTB_Settings::get()['reverse_text'] ) . '">' . esc_textarea( $c['reverse_text'] ) . '</textarea>';
		echo '<p class="description">Printed on this customer\'s invoices instead of VAT. Leave empty to use the default from Settings.</p></td></tr>';
		echo '</table>';
		submit_button( $id ? 'Save customer' : 'Add customer' );
		echo '</form>';

		echo '<h2>Saved customers</h2><table class="widefat striped"><thead><tr><th>Name</th><th>Address</th><th>USt-IdNr</th><th>Taxation</th><th></th></tr></thead><tbody>';
		if ( ! $list ) {
			echo '<tr><td colspan="5">No customers yet.</td></tr>';
		}
		foreach ( $list as $row ) {
			$edit = admin_url( 'admin.php?page=jt-billing-customers&id=' . (int) $row['id'] );
			$del  = wp_nonce_url( admin_url( 'admin-post.php?action=jtb_delete_customer&id=' . (int) $row['id'] ), 'jtb_customer_' . $row['id'] );
			echo '<tr><td><strong>' . esc_html( $row['name'] ) . '</strong></td>';
			echo '<td>' . nl2br( esc_html( $row['address'] ) ) . '</td>';
			echo '<td>' . ( $row['vat_id'] ? esc_html( $row['vat_id'] ) : '–' ) . '</td>';
			echo '<td>' . ( 'reverse' === $row['tax_mode'] ? 'Without VAT' . ( '' !== trim( $row['reverse_text'] ) ? '<br><small>' . esc_html( $row['reverse_text'] ) . '</small>' : '' ) : 'With VAT' ) . '</td>';
			echo '<td><a href="' . esc_url( $edit ) . '">Edit</a> | <a href="' . esc_url( $del ) . '" onclick="return confirm(\'Delete this customer? Existing documents are not changed.\')" style="color:#b32d2e">Delete</a></td></tr>';
		}
		echo '</tbody></table></div>';
	}

	public function page_settings() {
		$this->guard();
		$s = JTB_Settings::get();
		echo '<div class="wrap jtb"><h1>JT Billing – Settings</h1>';
		$this->notices();

		echo '<h2>Google Drive</h2>';
		if ( JTB_Drive::is_connected() ) {
			echo '<p>✅ Connected. Files go to <strong>' . esc_html( $s['drive_root'] ) . ' / Rechnungen|Verträge / year</strong> in your Drive.</p>';
			echo '<p><a class="button" href="' . esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=jtb_disconnect' ), 'jtb_disconnect' ) ) . '">Disconnect</a></p>';
		} elseif ( JTB_Drive::is_configured() ) {
			echo '<p><a class="button button-primary" href="' . esc_url( JTB_Drive::auth_url() ) . '">Connect Google Drive</a></p>';
		} else {
			echo '<p>Enter the Google OAuth credentials below, save, then connect.</p>';
		}
		echo '<details><summary>How to get the credentials</summary><ol>'
			. '<li>Open <a href="https://console.cloud.google.com/" target="_blank" rel="noopener">Google Cloud Console</a>, create a project and enable the <em>Google Drive API</em>.</li>'
			. '<li>Configure the OAuth consent screen (External; add your Google account as test user, or publish the app).</li>'
			. '<li>Create credentials → <em>OAuth client ID</em> → type <em>Web application</em>.</li>'
			. '<li>Add this <strong>Authorized redirect URI</strong>: <code>' . esc_html( JTB_Drive::redirect_uri() ) . '</code></li>'
			. '<li>Paste Client ID and Client secret below.</li></ol></details>';

		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		wp_nonce_field( 'jtb_save_settings' );
		echo '<input type="hidden" name="action" value="jtb_save_settings"><table class="form-table">';
		$fields = array(
			'google_client_id' => 'Google Client ID',
			'google_secret'    => 'Google Client secret',
			'drive_root'       => 'Drive root folder',
			'sender_name'      => 'Your name',
			'sender_street'    => 'Street',
			'sender_city'      => 'ZIP + city',
			'sender_phone'     => 'Phone',
			'sender_email'     => 'E-mail',
			'vat_id'           => 'USt-IdNr',
			'tax_no'           => 'Steuernummer',
			'iban'             => 'IBAN',
			'bic'              => 'BIC',
			'vat_rate'         => 'VAT rate (%)',
			'next_invoice_no'  => 'Next invoice number',
			'payment_days'     => 'Payment term (days, 0 = never overdue)',
			'invoice_closing'  => 'Invoice closing line',
			'reverse_text'     => 'Default no-VAT note',
			'accent_color'     => 'Accent colour',
		);
		foreach ( $fields as $k => $label ) {
			$type = 'google_secret' === $k ? 'password' : 'text';
			echo '<tr><th><label for="jtb_' . esc_attr( $k ) . '">' . esc_html( $label ) . '</label></th><td><input id="jtb_' . esc_attr( $k ) . '" type="' . $type . '" class="large-text" name="s[' . esc_attr( $k ) . ']" value="' . esc_attr( $s[ $k ] ) . '" autocomplete="off"></td></tr>';
		}
		echo '<tr><th>Wordmark (top right)</th><td><textarea name="s[wordmark]" rows="4" class="regular-text">' . esc_textarea( $s['wordmark'] ) . '</textarea><p class="description">One line each. Ignored if a logo image is set.</p></td></tr>';
		$this->media_field( 'logo_id', 'Logo image (optional)', $s['logo_id'] );
		$this->media_field( 'signature_id', 'Signature image (optional)', $s['signature_id'], 'Shown above your name on contracts. Leave empty for no signature.' );
		echo '</table>';
		submit_button( 'Save settings' );
		echo '</form></div>';
	}

	private function media_field( $key, $label, $val, $hint = '' ) {
		$url = $val ? wp_get_attachment_url( $val ) : '';
		echo '<tr><th>' . esc_html( $label ) . '</th><td><input type="hidden" name="s[' . esc_attr( $key ) . ']" value="' . (int) $val . '" class="jtb-media-id">';
		echo '<img src="' . esc_url( $url ) . '" class="jtb-media-prev" style="max-height:60px;' . ( $url ? '' : 'display:none' ) . '"> ';
		echo '<button type="button" class="button jtb-media-pick">Choose image</button> <button type="button" class="button-link jtb-media-clear">Remove</button>';
		if ( $hint ) {
			echo '<p class="description">' . esc_html( $hint ) . '</p>';
		}
		echo '</td></tr>';
	}

	/* ---------- actions ---------- */

	public function save_document() {
		$this->guard();
		check_admin_referer( 'jtb_save_document' );
		$type = ( isset( $_POST['doc_type'] ) && 'contract' === $_POST['doc_type'] ) ? 'contract' : 'invoice';
		$id   = isset( $_POST['id'] ) ? absint( $_POST['id'] ) : 0;
		$raw  = isset( $_POST['jtb'] ) ? wp_unslash( (array) $_POST['jtb'] ) : array();
		$data = 'invoice' === $type ? JTB_Documents::normalize_invoice( $raw ) : JTB_Documents::normalize_contract( $raw );
		$res  = JTB_Documents::save( $type, $data, $id );
		if ( is_wp_error( $res ) ) {
			$this->back( 'jt-billing-' . $type, array( 'id' => $id ?: false, 'jtb_err' => $res->get_error_message() ) );
		}
		$args = array( 'jtb_msg' => 'Saved.' . ( JTB_Drive::is_connected() && ! $res['drive_error'] ? ' PDF uploaded to Google Drive.' : '' ) );
		if ( $res['drive_error'] ) {
			$args['jtb_warn'] = 'PDF created, but the Google Drive upload failed: ' . $res['drive_error'];
		}
		$this->back( 'jt-billing', $args );
	}

	private function doc_from_request() {
		$this->guard();
		$id = isset( $_GET['id'] ) ? absint( $_GET['id'] ) : 0;
		check_admin_referer( 'jtb_doc_' . $id );
		$row = JTB_Documents::get( $id );
		if ( ! $row ) {
			wp_die( 'Document not found.', 404 );
		}
		return $row;
	}

	public function download() {
		$row  = $this->doc_from_request();
		$path = JTB_Documents::storage_dir() . '/' . basename( $row['pdf_file'] );
		if ( ! $row['pdf_file'] || ! is_readable( $path ) ) {
			wp_die( 'PDF file not found. Open the document and save it again to regenerate it.' );
		}
		nocache_headers();
		header( 'Content-Type: application/pdf' );
		header( 'Content-Disposition: attachment; filename="' . basename( $path ) . '"' );
		header( 'Content-Length: ' . filesize( $path ) );
		readfile( $path );
		exit;
	}

	public function delete() {
		$row = $this->doc_from_request();
		JTB_Documents::delete( (int) $row['id'] );
		$this->back( 'jt-billing', array( 'jtb_msg' => 'Document deleted.' ) );
	}

	public function change_status() {
		$row  = $this->doc_from_request();
		$to   = isset( $_GET['to'] ) ? sanitize_key( $_GET['to'] ) : '';
		$msgs = array( 'sent' => 'marked as sent.', 'unsent' => 'marked as not sent.', 'paid' => 'marked as paid.', 'unpaid' => 'marked as unpaid.' );
		if ( 'invoice' !== $row['doc_type'] || ! isset( $msgs[ $to ] ) ) {
			$this->back( 'jt-billing' );
		}
		JTB_Documents::set_status( $row, $to );
		$this->back( 'jt-billing', array( 'jtb_msg' => 'Invoice ' . $row['doc_number'] . ' ' . $msgs[ $to ] ) );
	}

	public function resync() {
		$row = $this->doc_from_request();
		$res = JTB_Documents::generate( (int) $row['id'] );
		if ( is_wp_error( $res ) ) {
			$this->back( 'jt-billing', array( 'jtb_err' => $res->get_error_message() ) );
		}
		$this->back( 'jt-billing', $res ? array( 'jtb_err' => $res ) : array( 'jtb_msg' => 'Uploaded to Google Drive.' ) );
	}

	public function save_customer() {
		$this->guard();
		check_admin_referer( 'jtb_save_customer' );
		$id  = isset( $_POST['id'] ) ? absint( $_POST['id'] ) : 0;
		$raw = isset( $_POST['c'] ) ? wp_unslash( (array) $_POST['c'] ) : array();
		$res = JTB_Customers::save( JTB_Customers::normalize( $raw ), $id );
		if ( is_wp_error( $res ) ) {
			$this->back( 'jt-billing-customers', array( 'id' => $id ?: false, 'jtb_err' => $res->get_error_message() ) );
		}
		$this->back( 'jt-billing-customers', array( 'jtb_msg' => $id ? 'Customer saved.' : 'Customer added.' ) );
	}

	public function delete_customer() {
		$this->guard();
		$id = isset( $_GET['id'] ) ? absint( $_GET['id'] ) : 0;
		check_admin_referer( 'jtb_customer_' . $id );
		JTB_Customers::delete( $id );
		$this->back( 'jt-billing-customers', array( 'jtb_msg' => 'Customer deleted.' ) );
	}

	public function save_settings() {
		$this->guard();
		check_admin_referer( 'jtb_save_settings' );
		$in  = isset( $_POST['s'] ) ? wp_unslash( (array) $_POST['s'] ) : array();
		$old = JTB_Settings::get();
		JTB_Settings::update( JTB_Settings::sanitize( $in ) );
		$new = JTB_Settings::get();
		if ( $old['google_client_id'] !== $new['google_client_id'] || $old['google_secret'] !== $new['google_secret'] ) {
			JTB_Drive::disconnect();
		}
		$this->back( 'jt-billing-settings', array( 'jtb_msg' => 'Settings saved.' ) );
	}

	public function oauth_callback() {
		$this->guard();
		if ( isset( $_GET['error'] ) ) {
			$this->back( 'jt-billing-settings', array( 'jtb_err' => 'Google: ' . sanitize_text_field( wp_unslash( $_GET['error'] ) ) ) );
		}
		$res = JTB_Drive::handle_callback(
			isset( $_GET['code'] ) ? sanitize_text_field( wp_unslash( $_GET['code'] ) ) : '',
			isset( $_GET['state'] ) ? sanitize_text_field( wp_unslash( $_GET['state'] ) ) : ''
		);
		if ( is_wp_error( $res ) ) {
			$this->back( 'jt-billing-settings', array( 'jtb_err' => $res->get_error_message() ) );
		}
		$this->back( 'jt-billing-settings', array( 'jtb_msg' => 'Google Drive connected.' ) );
	}

	public function disconnect() {
		$this->guard();
		check_admin_referer( 'jtb_disconnect' );
		JTB_Drive::disconnect();
		$this->back( 'jt-billing-settings', array( 'jtb_msg' => 'Google Drive disconnected.' ) );
	}
}
