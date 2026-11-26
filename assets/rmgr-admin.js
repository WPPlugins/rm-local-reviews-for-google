/* RM Local Reviews for Google – wybór wizytówki (K02 / U01): wyszukiwanie, zaznaczenie, zatwierdzenie. */
(function () {
	'use strict';
	if (!window.RMGR) return;
	var I = RMGR.i18n;
	function post(action, extra) {
		var body = new FormData();
		body.append('action', action);
		body.append('_ajax_nonce', RMGR.nonce);
		Object.keys(extra || {}).forEach(function (k) { body.append(k, extra[k]); });
		return fetch(RMGR.ajax, { method: 'POST', credentials: 'same-origin', body: body }).then(function (r) { return r.json(); });
	}
	document.querySelectorAll('.rmgr-picker').forEach(function (root) {
		var load = root.querySelector('.rmgr-picker__load');
		var panel = root.querySelector('.rmgr-picker__panel');
		var list = root.querySelector('.rmgr-picker__list');
		var q = root.querySelector('.rmgr-picker__q');
		var ok = root.querySelector('.rmgr-picker__ok');
		var sum = root.querySelector('.rmgr-picker__sum');
		var msg = root.querySelector('.rmgr-picker__msg');
		var current = root.getAttribute('data-current');
		var items = [], chosen = null, loaded = false;
		function say(t) { msg.textContent = t || ''; }
		function render() {
			var term = (q.value || '').toLowerCase().trim();
			list.innerHTML = '';
			var shown = 0;
			items.forEach(function (l, i) {
				var hay = (l.title + ' ' + l.address + ' ' + l.account).toLowerCase();
				if (term && hay.indexOf(term) === -1) return;
				shown++;
				var lab = document.createElement('label');
				lab.className = 'rmgr-pick' + (l.name === current ? ' is-current' : '');
				var r = document.createElement('input');
				r.type = 'radio'; r.name = 'rmgr_pick_' + (root.dataset.uid || 'x'); r.value = i;
				r.checked = chosen === l;
				r.addEventListener('change', function () { chosen = l; update(); });
				var t = document.createElement('span');
				t.className = 'rmgr-pick__txt';
				var b = document.createElement('strong'); b.textContent = l.title;
				var a = document.createElement('span'); a.textContent = [l.address, l.account].filter(Boolean).join(' · ');
				t.appendChild(b); t.appendChild(a);
				if (l.name === current) { var c = document.createElement('em'); c.textContent = I.current || 'obecna'; t.appendChild(c); }
				lab.appendChild(r); lab.appendChild(t); list.appendChild(lab);
			});
			if (!shown) { var p = document.createElement('p'); p.className = 'rmgr-muted'; p.textContent = items.length ? I.noresults : I.noloc; list.appendChild(p); }
		}
		function update() {
			ok.disabled = !chosen || chosen.name === current;
			sum.textContent = chosen ? (I.selected + ' ' + chosen.title + (chosen.address ? ' – ' + chosen.address : '')) : '';
		}
		function open() {
			panel.hidden = false;
			if (loaded) { q.focus(); return; }
			load.disabled = true; say(I.loading);
			post('rmgr_connect_locations').then(function (res) {
				load.disabled = false; say('');
				if (!res.success) { say(res.data || I.error); return; }
				items = res.data; loaded = true;
				items.forEach(function (l) { if (l.name === current) chosen = l; });
				render(); update(); q.focus();
			}, function () { load.disabled = false; say(I.error); });
		}
		function commit() {
			ok.disabled = true; load.disabled = true; say(I.saving);
			post('rmgr_connect_select', { location: chosen.name }).then(function (r) {
				if (!r.success) { say(r.data || I.error); ok.disabled = false; load.disabled = false; return; }
				window.location.href = root.getAttribute('data-after');
			}, function () { say(I.error); ok.disabled = false; load.disabled = false; });
		}
		root.dataset.uid = Math.random().toString(36).slice(2, 8);
		load.addEventListener('click', open);
		q.addEventListener('input', render);
		ok.addEventListener('click', function () {
			if (!chosen) return;
			if (current && chosen.name !== current && window.RMGRModal) {
				window.RMGRModal({
					title: I.changeT,
					text: I.changeQ.replace('%1$s', root.getAttribute('data-current-title') || current).replace('%2$s', chosen.title),
					buttons: [{ label: I.cancel }, { label: I.changeOk, primary: true, action: commit }]
				});
				return;
			}
			commit();
		});
		if (root.getAttribute('data-autoload') === '1') open();
	});
})();

/* Wybór zdjęcia autora ręcznej opinii z biblioteki mediów. */
(function () {
	'use strict';
	var btn = document.getElementById('rmgr-m-photo-btn');
	var input = document.getElementById('rmgr-m-photo');
	if (!btn || !input) return;
	if (!window.wp || !window.wp.media) { btn.style.display = 'none'; return; }
	var frame;
	btn.addEventListener('click', function () {
		if (!frame) {
			frame = window.wp.media({
				title: (window.RMGR && RMGR.i18n.photo) || 'Photo',
				library: { type: 'image' },
				multiple: false
			});
			frame.on('select', function () {
				var a = frame.state().get('selection').first().toJSON();
				var src = (a.sizes && a.sizes.thumbnail) ? a.sizes.thumbnail.url : a.url;
				input.value = src;
			});
		}
		frame.open();
	});
})();


/* Lista opinii: zaznacz wszystkie na stronie, licznik zaznaczenia. */
(function () {
	'use strict';
	var all = document.querySelector('[data-rmgr-checkall]');
	if (!all) return;
	var boxes = Array.prototype.slice.call(document.querySelectorAll('.rmgr-rtable input[name="ids[]"]'));
	var info = document.querySelector('.rmgr-bulk__info');
	function upd() {
		var n = boxes.filter(function (b) { return b.checked; }).length;
		all.checked = n === boxes.length && n > 0;
		all.indeterminate = n > 0 && n < boxes.length;
		if (info) { info.textContent = n ? (n + ' ✓') : ''; }
	}
	all.addEventListener('change', function () { boxes.forEach(function (b) { b.checked = all.checked; }); upd(); });
	boxes.forEach(function (b) { b.addEventListener('change', upd); });
})();

/* Formularz opinii ręcznej: pole „Nazwa źródła” dla „Inne” i podgląd na żywo. */
(function () {
	'use strict';
	var form = document.querySelector('.rmgr-manualform');
	if (!form) return;
	var src = form.querySelector('[name=source]');
	var other = form.querySelector('.rmgr-m-other');
	var prev = document.getElementById('rmgr-mprev');
	function val(n) { var el = form.querySelector('[name=' + n + ']'); return el ? el.value : ''; }
	function upd() {
		if (other) { other.hidden = src.value !== 'other'; }
		if (!prev) return;
		var r = parseInt(val('rating'), 10) || 0;
		prev.querySelector('.rmgr-mprev__stars').textContent = r ? '★★★★★'.slice(0, r) + '☆☆☆☆☆'.slice(0, 5 - r) : '';
		var label = src.value === 'other' ? (val('source_name') || src.options[src.selectedIndex].text) : src.options[src.selectedIndex].text;
		prev.querySelector('.rmgr-mprev__src').textContent = label;
		prev.querySelector('.rmgr-mprev__text').textContent = val('text') || '…';
		var a = val('author');
		prev.querySelector('.rmgr-mprev__author').textContent = a || '…';
		prev.querySelector('.rmgr-mprev__av').textContent = a ? a.charAt(0).toUpperCase() : '?';
		var d = val('date');
		prev.querySelector('.rmgr-mprev__date').textContent = d ? d.split('-').reverse().join('.') : '';
	}
	form.addEventListener('input', upd);
	form.addEventListener('change', upd);
	upd();
})();
