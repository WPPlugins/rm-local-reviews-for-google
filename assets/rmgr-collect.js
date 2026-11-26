/* RM Local Reviews for Google – zbieranie opinii: kod QR, pobieranie PNG/SVG, podgląd przycisku i wiadomości. */
(function () {
	'use strict';
	var cfg = window.RMGR_COLLECT || {};
	var box = document.getElementById('rmgr-qr');

	function makeQr(url) { var q = window.qrcode(0, 'M'); q.addData(url); q.make(); return q; }
	function download(name, href) {
		var a = document.createElement('a'); a.href = href; a.download = name;
		document.body.appendChild(a); a.click(); a.remove();
		// Zapamiętaj, dla której wizytówki pobrano kod (ostrzeżenie po zmianie wizytówki).
		if (cfg.ajax) {
			var fd = new FormData(); fd.append('action', 'rmgr_qr_mark'); fd.append('_ajax_nonce', cfg.nonce);
			fetch(cfg.ajax, { method: 'POST', body: fd, credentials: 'same-origin' }).catch(function () {});
		}
	}

	if (box && window.qrcode) {
		var q = makeQr(box.getAttribute('data-url'));
		box.innerHTML = q.createSvgTag({ cellSize: 6, margin: 2, scalable: true });
		var png = document.getElementById('rmgr-qr-png');
		if (png) png.addEventListener('click', function () {
			var count = q.getModuleCount(), cell = Math.max(4, Math.floor(1024 / (count + 8))), size = (count + 8) * cell;
			var c = document.createElement('canvas'); c.width = c.height = size;
			var ctx = c.getContext('2d'); ctx.fillStyle = '#fff'; ctx.fillRect(0, 0, size, size); ctx.fillStyle = '#000';
			for (var r = 0; r < count; r++) for (var col = 0; col < count; col++) if (q.isDark(r, col)) ctx.fillRect((col + 4) * cell, (r + 4) * cell, cell, cell);
			download((cfg.file || 'qr') + '.png', c.toDataURL('image/png'));
		});
		var svg = document.getElementById('rmgr-qr-svg');
		if (svg) svg.addEventListener('click', function () {
			var data = '<?xml version="1.0" encoding="UTF-8"?>' + q.createSvgTag({ cellSize: 10, margin: 4, scalable: false });
			download((cfg.file || 'qr') + '.svg', 'data:image/svg+xml;charset=utf-8,' + encodeURIComponent(data));
		});
	}

	/* Podgląd przycisku */
	var prev = document.getElementById('rmgr-btn-prev');
	if (prev) {
		var form = prev.closest('form');
		var qrHtml = null;
		var upd = function () {
			var cta = prev.querySelector('.rmgr-cta'); if (!cta) return;
			var a = cta.querySelector('a');
			var t = form.querySelector('[name=button_text]').value.trim();
			a.textContent = t || (cfg.defaults && cfg.defaults.button) || '';
			var st = form.querySelector('[name=button_style]:checked');
			cta.className = cta.className.replace(/rmgr-cta--\w+/g, '').trim() + ' rmgr-cta--' + (st ? st.value : 'accent');
			var want = form.querySelector('[name=button_qr]').checked, qr = cta.querySelector('.rmgr-cta__qr');
			if (want && !qr && window.qrcode) {
				qr = document.createElement('div'); qr.className = 'rmgr-cta__qr'; qr.setAttribute('aria-hidden', 'true');
				qr.innerHTML = qrHtml || (qrHtml = makeQr(a.href).createSvgTag({ cellSize: 4, margin: 0, scalable: true }));
				cta.appendChild(qr);
			} else if (!want && qr) { qr.remove(); }
		};
		form.addEventListener('input', upd); form.addEventListener('change', upd); form.addEventListener('reset', function () { setTimeout(upd, 0); });
		var q0 = prev.querySelector('.rmgr-cta__qr[data-url]');
		if (q0 && window.qrcode && !q0.firstChild) { q0.innerHTML = makeQr(q0.getAttribute('data-url')).createSvgTag({ cellSize: 4, margin: 0, scalable: true }); }
	}

	/* Podgląd wiadomości z przykładowymi danymi */
	var subj = document.getElementById('rmgr-subj'), body = document.getElementById('rmgr-body');
	if (subj && body) {
		var fill = function (t) { var v = cfg.vars || {}; Object.keys(v).forEach(function (k) { t = t.split(k).join(v[k]); }); return t; };
		var mail = function () {
			var s = subj.value.trim() || (cfg.defaults && cfg.defaults.subject) || '';
			var b = body.value.trim() || (cfg.defaults && cfg.defaults.body) || '';
			document.getElementById('rmgr-mail-subj').textContent = fill(s);
			document.getElementById('rmgr-mail-body').textContent = fill(b);
			var warn = document.getElementById('rmgr-nolink'); if (warn) warn.hidden = b.indexOf('{link}') !== -1;
		};
		subj.addEventListener('input', mail); body.addEventListener('input', mail);
		subj.form.addEventListener('reset', function () { setTimeout(mail, 0); });
		mail();
	}
})();
