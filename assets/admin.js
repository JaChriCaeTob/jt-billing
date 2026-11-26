(function () {
	'use strict';
	var $ = function (s, c) { return (c || document).querySelector(s); };
	var $$ = function (s, c) { return Array.prototype.slice.call((c || document).querySelectorAll(s)); };

	function parseMoney(v) {
		v = String(v || '').replace(/[€\s]/g, '').replace(/,-+$/, '');
		if (v.indexOf(',') > -1) { v = v.replace(/\./g, '').replace(',', '.'); }
		var n = parseFloat(v);
		return isNaN(n) ? 0 : Math.round(n * 100);
	}
	function fmt(c) {
		return (c / 100).toLocaleString('de-DE', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
	}

	/* ----- invoice form ----- */
	var form = $('.jtb-form[data-vat-rate]');
	if (form) {
		var rate = parseFloat(form.getAttribute('data-vat-rate')) || 0;
		var body = $('.jtb-items tbody');
		var next = $$('.jtb-item', body).length;
		var calc = function () {
			var net = 0;
			$$('.jtb-price', form).forEach(function (i) { net += parseMoney(i.value); });
			var reverse = ($('input[name="jtb[tax_mode]"]:checked', form) || {}).value === 'reverse';
			var vat = reverse ? 0 : Math.round(net * rate / 100);
			$('#jtb-net').textContent = fmt(net);
			$('#jtb-vat').textContent = fmt(vat);
			$('#jtb-total').textContent = fmt(net + vat);
			$('.jtb-vatline').style.display = reverse ? 'none' : '';
		};
		$('#jtb-add-item').addEventListener('click', function () {
			var html = $('#jtb-item-tpl').innerHTML.replace(/__i__/g, next++);
			body.insertAdjacentHTML('beforeend', html);
		});
		form.addEventListener('click', function (e) {
			if (e.target.classList.contains('jtb-rm')) {
				if ($$('.jtb-item', body).length > 1) { e.target.closest('tr').remove(); calc(); }
			}
		});
		form.addEventListener('input', calc);
		form.addEventListener('change', calc);
		calc();
	}

	/* ----- saved customer dropdown (invoice + contract) ----- */
	var pick = $('#jtb-customer-select');
	if (pick) {
		var isInvoice = pick.getAttribute('data-target') === 'recipient';
		var field = isInvoice ? $('#jtb-recipient') : $('#jtb-customer');
		pick.addEventListener('change', function () {
			var opt = pick.options[pick.selectedIndex];
			if (!field || !opt || opt.value === '0') { return; }
			var val = opt.getAttribute(isInvoice ? 'data-recipient' : 'data-name') || '';
			var prev = field.getAttribute('data-filled');
			// Ask before replacing something typed by hand.
			if (field.value.trim() && field.value !== prev && !window.confirm('Replace the current text with this customer?')) {
				return;
			}
			field.value = val;
			field.setAttribute('data-filled', val);
			if (isInvoice) {
				var radio = $('input[name="jtb[tax_mode]"][value="' + (opt.getAttribute('data-tax') === 'reverse' ? 'reverse' : 'vat') + '"]');
				if (radio) { radio.checked = true; radio.dispatchEvent(new Event('change', { bubbles: true })); }
				var note = $('#jtb-reverse-text');
				if (note) { note.value = opt.getAttribute('data-note') || note.getAttribute('data-default') || ''; }
			}
			field.dispatchEvent(new Event('input', { bubbles: true }));
		});
	}

	/* ----- no-VAT note: only shown while "without VAT" is selected (invoice + customer form) ----- */
	$$('.jtb-reverse-row').forEach(function (row) {
		var f = row.closest('form');
		var sync = function () {
			var r = $('input[name$="[tax_mode]"]:checked', f);
			row.style.display = (r && r.value === 'reverse') ? '' : 'none';
		};
		$$('input[name$="[tax_mode]"]', f).forEach(function (r) { r.addEventListener('change', sync); });
		var reset = $('.jtb-reverse-reset', row);
		if (reset) {
			reset.addEventListener('click', function (e) {
				e.preventDefault();
				var t = $('textarea', row);
				t.value = t.getAttribute('data-default') || '';
			});
		}
		sync();
	});

	/* ----- contract sections ----- */
	var secs = $('#jtb-sections');
	if (secs) {
		var n = $$('.jtb-section', secs).length;
		$('#jtb-add-section').addEventListener('click', function () {
			secs.insertAdjacentHTML('beforeend', $('#jtb-section-tpl').innerHTML.replace(/__i__/g, n++));
		});
		secs.addEventListener('click', function (e) {
			if (e.target.classList.contains('jtb-rm-section')) { e.target.closest('.jtb-section').remove(); }
		});
	}

	/* ----- media pickers (settings) ----- */
	$$('.jtb-media-pick').forEach(function (btn) {
		var cell = btn.parentNode;
		btn.addEventListener('click', function () {
			var frame = wp.media({ title: 'Choose image', multiple: false, library: { type: 'image' } });
			frame.on('select', function () {
				var a = frame.state().get('selection').first().toJSON();
				$('.jtb-media-id', cell).value = a.id;
				var p = $('.jtb-media-prev', cell);
				p.src = a.url; p.style.display = '';
			});
			frame.open();
		});
		$('.jtb-media-clear', cell).addEventListener('click', function () {
			$('.jtb-media-id', cell).value = 0;
			$('.jtb-media-prev', cell).style.display = 'none';
		});
	});
})();
