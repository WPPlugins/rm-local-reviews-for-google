/* RM Local Reviews for Google – ręczna prośba o opinię: SMS / WhatsApp z gotowym tekstem. */
(function () {
	var form = document.getElementById('rmgr-req-form');
	if (!form) { return; }
	var vars = {};
	try { vars = JSON.parse(form.getAttribute('data-vars') || '{}'); } catch (e) {}
	var name = document.getElementById('rmgr-req-name');
	var phone = document.getElementById('rmgr-req-phone');
	var sms = document.getElementById('rmgr-req-sms');
	var wa = document.getElementById('rmgr-req-wa');
	var txt = document.getElementById('rmgr-req-smstext');

	function clean(s) { return (s || '').replace(/<[^>]*>/g, '').replace(/[^\p{L}\p{M}\s'’-]/gu, '').replace(/\s+/g, ' ').trim().slice(0, 30); }
	function text() {
		var t = (vars.sms || '').split('{imie}').join(clean(name.value)).split('{sklep}').join(vars.site || '').split('{link}').join(vars.link || '');
		t = t.replace(/ +([,!.])/g, '$1');
		if (vars.link && t.indexOf(vars.link) === -1) { t += ' ' + vars.link; }
		return t;
	}
	function digits() {
		var p = (phone.value || '').replace(/[^\d+]/g, '');
		if (p.indexOf('+') !== 0 && p.replace(/\D/g, '').length === 9) { p = '+48' + p; } // Polski numer bez kierunkowego.
		return p;
	}
	function update() {
		var p = digits(), ok = p.replace(/\D/g, '').length >= 9, t = text();
		txt.value = t;
		[sms, wa].forEach(function (a) { a.setAttribute('aria-disabled', ok ? 'false' : 'true'); a.classList.toggle('is-disabled', !ok); });
		sms.href = ok ? 'sms:' + p + '?body=' + encodeURIComponent(t) : '#';
		wa.href = ok ? 'https://wa.me/' + p.replace(/\D/g, '') + '?text=' + encodeURIComponent(t) : '#';
	}
	function log(ch) {
		var fd = new FormData();
		fd.append('action', 'rmgr_request_log'); fd.append('nonce', form.getAttribute('data-log-nonce'));
		fd.append('ch', ch); fd.append('phone', digits()); fd.append('name', name.value);
		if (navigator.sendBeacon) { navigator.sendBeacon(window.ajaxurl || '/wp-admin/admin-ajax.php', fd); }
	}
	function guard(ch) {
		return function (e) {
			if (this.getAttribute('aria-disabled') === 'true') { e.preventDefault(); phone.focus(); return; }
			if (!document.getElementById('rmgr-req-consent').checked) { e.preventDefault(); document.getElementById('rmgr-req-consent').focus(); document.getElementById('rmgr-req-consent').closest('p').classList.add('rmgr-field--error'); return; }
			log(ch);
		};
	}
	sms.addEventListener('click', guard('sms'));
	wa.addEventListener('click', guard('wa'));
	[name, phone].forEach(function (el) { el.addEventListener('input', update); });
	form.querySelector('[data-copy-text]').addEventListener('click', function () {
		update();
		var done = function () { this.textContent = this.getAttribute('data-done') || this.textContent; }.bind(this);
		if (navigator.clipboard) { navigator.clipboard.writeText(txt.value).then(done); } else { txt.select(); document.execCommand('copy'); done(); }
	});
	form.addEventListener('submit', function (e) {
		var em = document.getElementById('rmgr-req-email'), c = document.getElementById('rmgr-req-consent');
		if (!em.value || !em.checkValidity()) { e.preventDefault(); em.focus(); em.setAttribute('aria-invalid', 'true'); return; }
		if (!c.checked) { e.preventDefault(); c.focus(); c.closest('p').classList.add('rmgr-field--error'); }
	});
	update();
})();
