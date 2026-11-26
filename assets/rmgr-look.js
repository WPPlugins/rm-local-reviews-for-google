/* RM Local Reviews for Google – zakładka „Wygląd”: podgląd na żywo (bez zapisu), szerokość podglądu, kontrast koloru. */
(function () {
	'use strict';
	var form = document.getElementById('rmgr-look-form');
	var stage = document.getElementById('rmgr-look-stage');
	if (!form || !stage || !window.RMGR_LOOK) return;
	var T = RMGR_LOOK.i18n || {};
	var state = document.getElementById('rmgr-prev-state');
	var initial = new URLSearchParams(new FormData(form)).toString();
	var timer = null, seq = 0;

	function refresh() {
		var fd = new FormData(form);
		fd.delete('option_page'); fd.delete('_wpnonce'); fd.delete('action');
		fd.append('action', 'rmgr_preview');
		fd.append('_ajax_nonce', form.getAttribute('data-preview-nonce'));
		var my = ++seq;
		stage.setAttribute('aria-busy', 'true');
		stage.classList.add('is-loading');
		fetch(RMGR_LOOK.ajax, { method: 'POST', body: fd, credentials: 'same-origin' })
			.then(function (r) { return r.json(); })
			.then(function (j) {
				if (my !== seq) return; // Nowsza zmiana już w drodze.
				if (!j || !j.success) throw new Error('preview');
				stage.innerHTML = j.data.html;
				stage.classList.toggle('is-dark', j.data.theme === 'dark');
				if (window.RMGRFront) window.RMGRFront.init();
			})
			.catch(function () { if (my === seq) { stage.innerHTML = '<p class="rmgr-alert rmgr-alert--error">' + (T.error || '') + '</p>'; } })
			.then(function () {
				if (my !== seq) return;
				stage.setAttribute('aria-busy', 'false');
				stage.classList.remove('is-loading');
				if (state) state.hidden = new URLSearchParams(new FormData(form)).toString() === initial;
			});
	}
	function later(ms) { clearTimeout(timer); timer = setTimeout(refresh, ms); }
	form.addEventListener('change', function () { later(50); contrast(); });
	form.addEventListener('input', function (e) { if (e.target.type === 'text' || e.target.type === 'number') later(500); if (e.target.type === 'color') { later(250); contrast(); } });
	form.addEventListener('reset', function () { setTimeout(function () { refresh(); contrast(); }, 0); });

	/* Komputer / telefon */
	document.querySelectorAll('.rmgr-look__preview [data-prev-w]').forEach(function (b) {
		b.addEventListener('click', function () {
			document.querySelectorAll('.rmgr-look__preview [data-prev-w]').forEach(function (x) {
				var on = x === b; x.classList.toggle('is-active', on); x.setAttribute('aria-pressed', on ? 'true' : 'false');
			});
			var w = b.getAttribute('data-prev-w');
			stage.style.maxWidth = w ? w + 'px' : '';
			stage.classList.toggle('is-mobile', !!w);
		});
	});

	/* Kontrast białego tekstu na kolorze akcentu (WCAG). */
	function lum(hex) {
		var m = /^#?([0-9a-f]{6})$/i.exec(hex || ''); if (!m) return 1;
		var n = parseInt(m[1], 16), c = [(n >> 16) & 255, (n >> 8) & 255, n & 255].map(function (v) { v /= 255; return v <= 0.03928 ? v / 12.92 : Math.pow((v + 0.055) / 1.055, 2.4); });
		return 0.2126 * c[0] + 0.7152 * c[1] + 0.0722 * c[2];
	}
	function contrast() {
		var out = document.getElementById('rmgr-contrast');
		var inp = form.querySelector('input[type=color][name$="[accent]"]');
		if (!out || !inp) return;
		var r = (1.05 / (lum(inp.value) + 0.05));
		var txt = (r < 4.5 ? T.low : T.ok) || '';
		out.textContent = txt.replace('%s', r.toFixed(1));
		out.classList.toggle('rmgr-warn', r < 4.5);
	}
	contrast();
})();
