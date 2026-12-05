/**
 * PingLoop for WooCommerce - order screen.
 * Plain JavaScript, no build step.
 *
 * - Opens a popup (courier + tracking number/link) when staff move an order
 *   to the configured status and no details are saved yet.
 * - "Edit courier details" opens the same popup any time.
 * - "Resend dispatch message" calls the server through admin-ajax.
 *
 * The four hidden inputs inside the order form (pingloop_courier, _method,
 * _cn, _url) are the single source of truth; the popup only edits them.
 */
(function () {
	'use strict';

	var cfg = window.pingloopWC;
	if (!cfg) { return; }

	var form = document.querySelector('form#post, form#order');
	if (!form) { return; }

	var fields = {
		courier: form.querySelector('[name="pingloop_courier"]'),
		method: form.querySelector('[name="pingloop_method"]'),
		cn: form.querySelector('[name="pingloop_cn"]'),
		url: form.querySelector('[name="pingloop_url"]'),
		sendAt: form.querySelector('[name="pingloop_send_at"]')
	};
	if (!fields.courier) { return; } // our box is hidden/missing: do nothing

	var t = cfg.i18n;
	var statusSelect = document.getElementById('order_status');
	var originalStatus = statusSelect ? statusSelect.value : '';
	var submitOk = false;
	var pendingSubmitter = null;
	var overlay = null;

	function el(tag, attrs, text) {
		var n = document.createElement(tag);
		if (attrs) { Object.keys(attrs).forEach(function (k) { n.setAttribute(k, attrs[k]); }); }
		if (text) { n.textContent = text; }
		return n;
	}

	function courierByName(name) {
		for (var i = 0; i < cfg.couriers.length; i++) {
			if (cfg.couriers[i].name === name) { return cfg.couriers[i]; }
		}
		return null;
	}

	function hasDetails() {
		return !!(fields.courier.value && (fields.cn.value || fields.url.value));
	}

	function updateSummary() {
		var c = document.getElementById('pl-sum-courier');
		var tr = document.getElementById('pl-sum-tracking');
		var courier = courierByName(fields.courier.value);
		if (c) { c.textContent = fields.courier.value || '–'; }
		if (tr) {
			var v = '–';
			if (fields.method.value === 'cn' && fields.cn.value) { v = fields.cn.value; }
			else if (fields.method.value === 'link') {
				v = (courier && courier.base && fields.cn.value) ? courier.base + encodeURIComponent(fields.cn.value) : (fields.url.value || '–');
			}
			tr.textContent = v;
		}
	}

	/* ---------- popup ---------- */

	function buildDialog() {
		overlay = el('div', { 'class': 'pl-overlay', hidden: 'hidden' });
		var dlg = el('div', { 'class': 'pl-dialog', role: 'dialog', 'aria-modal': 'true', 'aria-labelledby': 'pl-title' });
		dlg.appendChild(el('h2', { id: 'pl-title' }, t.title));

		var courierRow = el('p');
		courierRow.appendChild(el('label', { 'for': 'pl-courier' }, t.courier));
		var sel = el('select', { id: 'pl-courier' });
		sel.appendChild(el('option', { value: '' }, t.choose));
		cfg.couriers.forEach(function (c) { sel.appendChild(el('option', { value: c.name }, c.name)); });
		courierRow.appendChild(sel);
		dlg.appendChild(courierRow);

		var methodRow = el('p', { id: 'pl-method-row', 'class': 'pl-methods' });
		['cn', 'link'].forEach(function (m) {
			var lab = el('label');
			var r = el('input', { type: 'radio', name: 'pl-method', value: m });
			lab.appendChild(r);
			lab.appendChild(document.createTextNode(' ' + (m === 'cn' ? t.viaCn : t.viaLink)));
			methodRow.appendChild(lab);
		});
		dlg.appendChild(methodRow);

		var prefix = el('p', { id: 'pl-prefix', 'class': 'pl-prefix' });
		dlg.appendChild(prefix);

		var cnRow = el('p', { id: 'pl-cn-row' });
		cnRow.appendChild(el('label', { 'for': 'pl-cn' }, t.cnLabel));
		cnRow.appendChild(el('input', { type: 'text', id: 'pl-cn', autocomplete: 'off', inputmode: 'text' }));
		dlg.appendChild(cnRow);

		var urlRow = el('p', { id: 'pl-url-row' });
		urlRow.appendChild(el('label', { 'for': 'pl-url' }, t.urlLabel));
		urlRow.appendChild(el('input', { type: 'url', id: 'pl-url', autocomplete: 'off', placeholder: 'https://' }));
		dlg.appendChild(urlRow);

		var when = el('div', { id: 'pl-when', 'class': 'pl-when' });
		when.appendChild(el('strong', null, t.sendShort));
		var opts = [['keep', ''], ['now', t.sendNow]];
		[4, 8].forEach(function (h) { opts.push([String(h), t.inHours.replace('%d', h)]); });
		opts.push(['custom', t.chooseTime]);
		opts.forEach(function (o) {
			var lab = el('label', { 'class': 'pl-when-opt', 'data-when': o[0] });
			lab.appendChild(el('input', { type: 'radio', name: 'pl-when', value: o[0] }));
			lab.appendChild(el('span', null, ' ' + o[1]));
			when.appendChild(lab);
		});
		when.appendChild(el('input', { type: 'datetime-local', id: 'pl-when-custom', 'class': 'pl-when-custom' }));
		dlg.appendChild(when);

		dlg.appendChild(el('p', { id: 'pl-error', 'class': 'pl-error', role: 'alert' }));

		var actions = el('p', { 'class': 'pl-actions' });
		actions.appendChild(el('button', { type: 'button', 'class': 'button', id: 'pl-cancel' }, t.cancel));
		actions.appendChild(el('button', { type: 'button', 'class': 'button button-primary', id: 'pl-ok' }, t.save));
		dlg.appendChild(actions);

		overlay.appendChild(dlg);
		document.body.appendChild(overlay);

		sel.addEventListener('change', refresh);
		document.getElementById('pl-cn').addEventListener('input', refresh);
		overlay.querySelectorAll('input[name="pl-method"]').forEach(function (r) { r.addEventListener('change', refresh); });
		overlay.querySelectorAll('input[name="pl-when"]').forEach(function (r) { r.addEventListener('change', refreshWhen); });
		document.getElementById('pl-cancel').addEventListener('click', closeDialog);
		document.getElementById('pl-ok').addEventListener('click', confirmDialog);
		overlay.addEventListener('keydown', function (e) {
			if (e.key === 'Escape') { closeDialog(); }
			if (e.key === 'Enter' && e.target.tagName === 'INPUT' && e.target.type !== 'radio') { e.preventDefault(); confirmDialog(); }
		});
	}

	function currentMethod() {
		if (cfg.methodMode === 'cn') { return 'cn'; }
		if (cfg.methodMode === 'link') { return 'link'; }
		var r = overlay.querySelector('input[name="pl-method"]:checked');
		return r ? r.value : 'cn';
	}

	// Show only the inputs that apply to the current courier + method.
	function refresh() {
		var courier = courierByName(document.getElementById('pl-courier').value);
		var method = currentMethod();
		var base = courier ? courier.base : '';
		document.getElementById('pl-method-row').style.display = cfg.methodMode === 'both' ? '' : 'none';

		var needCn = (method === 'cn') || (method === 'link' && base);
		var needUrl = (method === 'link' && !base);
		document.getElementById('pl-cn-row').style.display = needCn ? '' : 'none';
		document.getElementById('pl-url-row').style.display = needUrl ? '' : 'none';

		var prefix = document.getElementById('pl-prefix');
		if (method === 'link' && base) {
			prefix.textContent = t.linkPrefix + ' ' + base + (document.getElementById('pl-cn').value || '…');
			prefix.style.display = '';
		} else {
			prefix.style.display = 'none';
		}
	}

	/* ---------- when to send ---------- */

	function futureSendAt() {
		var v = fields.sendAt ? fields.sendAt.value : '';
		var ts = v ? Date.parse(v) : NaN;
		return (!isNaN(ts) && ts > Date.now() + 60000) ? ts : 0;
	}

	function refreshWhen() {
		var r = overlay.querySelector('input[name="pl-when"]:checked');
		document.getElementById('pl-when-custom').style.display = (r && r.value === 'custom') ? '' : 'none';
	}

	function setupWhen() {
		var keep = overlay.querySelector('.pl-when-opt[data-when="keep"]');
		var ts = futureSendAt();
		keep.style.display = ts ? '' : 'none';
		if (ts) { keep.querySelector('span').textContent = ' ' + t.keepTime.replace('%s', new Date(ts).toLocaleString()); }
		var want = ts ? 'keep' : '8';
		var radio = overlay.querySelector('input[name="pl-when"][value="' + want + '"]') || overlay.querySelector('input[name="pl-when"][value="now"]');
		radio.checked = true;
		var inp = document.getElementById('pl-when-custom');
		var d = new Date(Date.now() + 3600000); d.setMinutes(0, 0, 0);
		var pad = function (n) { return (n < 10 ? '0' : '') + n; };
		inp.value = d.getFullYear() + '-' + pad(d.getMonth() + 1) + '-' + pad(d.getDate()) + 'T' + pad(d.getHours()) + ':' + pad(d.getMinutes());
		refreshWhen();
	}

	// Returns the chosen send time as an ISO string, or null (with an error shown) if invalid.
	function readWhen(err) {
		var r = overlay.querySelector('input[name="pl-when"]:checked');
		var v = r ? r.value : 'now';
		if (v === 'keep') { return fields.sendAt.value; }
		if (v === 'now') { return new Date().toISOString(); }
		if (v === 'custom') {
			var ts = Date.parse(document.getElementById('pl-when-custom').value);
			if (isNaN(ts) || ts < Date.now() + 60000 || ts > Date.now() + 7 * 86400000) { err.textContent = t.errTime; return null; }
			return new Date(ts).toISOString();
		}
		return new Date(Date.now() + parseInt(v, 10) * 3600000).toISOString();
	}

	function openDialog(forSubmit) {
		if (!overlay) { buildDialog(); }
		document.getElementById('pl-courier').value = fields.courier.value;
		document.getElementById('pl-cn').value = fields.cn.value;
		document.getElementById('pl-url').value = fields.url.value;
		var m = fields.method.value || (cfg.methodMode === 'link' ? 'link' : 'cn');
		overlay.querySelectorAll('input[name="pl-method"]').forEach(function (r) { r.checked = (r.value === m); });
		document.getElementById('pl-error').textContent = '';
		setupWhen();
		document.getElementById('pl-ok').textContent = forSubmit ? t.saveGo : t.save;
		overlay.dataset.forSubmit = forSubmit ? '1' : '';
		overlay.hidden = false;
		refresh();
		document.getElementById('pl-courier').focus();
	}

	function closeDialog() {
		if (overlay) { overlay.hidden = true; }
		pendingSubmitter = null;
	}

	function confirmDialog() {
		var courierName = document.getElementById('pl-courier').value;
		var courier = courierByName(courierName);
		var method = currentMethod();
		var cn = document.getElementById('pl-cn').value.trim();
		var url = document.getElementById('pl-url').value.trim();
		var err = document.getElementById('pl-error');

		if (!courier) { err.textContent = t.errCourier; return; }
		var cnOk = /^[A-Za-z0-9\-]{4,40}$/.test(cn);
		if (method === 'cn' && !cnOk) { err.textContent = t.errCn; return; }
		if (method === 'link' && courier.base && !cnOk) { err.textContent = t.errCn; return; }
		if (method === 'link' && !courier.base && !/^https?:\/\/\S+$/i.test(url)) { err.textContent = t.errUrl; return; }

		var sendIso = fields.sendAt ? readWhen(err) : '';
		if (sendIso === null) { return; }
		if (fields.sendAt) { fields.sendAt.value = sendIso; }

		fields.courier.value = courierName;
		fields.method.value = method;
		fields.cn.value = (method === 'cn' || courier.base) ? cn : '';
		fields.url.value = (method === 'link' && !courier.base) ? url : '';
		updateSummary();

		var submitting = overlay.dataset.forSubmit === '1';
		var submitter = pendingSubmitter;
		overlay.hidden = true;
		pendingSubmitter = null;

		if (submitting) {
			submitOk = true;
			if (form.requestSubmit) {
				form.requestSubmit(submitter || undefined);
			} else {
				// Very old browsers: WooCommerce needs the "save" field.
				var h = document.createElement('input');
				h.type = 'hidden'; h.name = 'save'; h.value = 'Update';
				form.appendChild(h);
				form.submit();
			}
		}
	}

	/* ---------- intercept the status change ---------- */

	form.addEventListener('submit', function (e) {
		if (submitOk) { return; }
		if (!cfg.requireDetails || !cfg.captureStatus || !statusSelect) { return; }
		if (statusSelect.value !== cfg.captureStatus) { return; }
		if (originalStatus === cfg.captureStatus) { return; } // not a change to this status
		e.preventDefault();
		pendingSubmitter = e.submitter || form.querySelector('button.save_order') || null;
		openDialog(true);
	});

	var editBtn = document.getElementById('pl-edit');
	if (editBtn) { editBtn.addEventListener('click', function () { openDialog(false); }); }

	/* ---------- resend ---------- */

	var resendBtn = document.getElementById('pl-resend');
	if (resendBtn) {
		resendBtn.addEventListener('click', function () {
			var out = document.getElementById('pl-resend-result');
			var wasSent = resendBtn.getAttribute('data-sent') === '1';
			if (!window.confirm(wasSent ? t.confirm : t.confirmNow)) { return; }
			out.className = '';
			out.textContent = t.sending;
			resendBtn.disabled = true;

			var body = new FormData();
			body.append('action', 'pingloop_wc_resend');
			body.append('nonce', cfg.resendNonce);
			body.append('order_id', resendBtn.getAttribute('data-order'));

			fetch(cfg.ajaxUrl, { method: 'POST', credentials: 'same-origin', body: body })
				.then(function (r) { return r.json(); })
				.then(function (j) {
					out.textContent = (j && j.data && j.data.message) || t.netError;
					out.className = (j && j.success) ? 'pl-ok-text' : 'pl-error';
				})
				.catch(function () { out.textContent = t.netError; out.className = 'pl-error'; })
				.then(function () { resendBtn.disabled = false; });
		});
	}
}());
