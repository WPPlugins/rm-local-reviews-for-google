/* RM Local Reviews for Google – powłoka panelu: okna potwierdzeń, pasek niezapisanych zmian, stany operacji. */
(function () {
	'use strict';
	var T = (window.RMGR_APP && RMGR_APP.i18n) || {};

	/* Reviewer photo that fails to load: remove it, the initial stays visible. */
	document.addEventListener('error', function (e) {
		var t = e.target;
		if (t && t.tagName === 'IMG' && t.parentNode && t.parentNode.classList && t.parentNode.classList.contains('rmgr-av')) { t.parentNode.removeChild(t); }
	}, true);

	/* ---------- okno dialogowe (fokus w oknie, Escape = anuluj, powrót fokusu) ---------- */
	function modal(opts) {
		var opener = document.activeElement;
		var back = document.createElement('div');
		back.className = 'rmgr-modal-backdrop';
		var box = document.createElement('div');
		box.className = 'rmgr-modal';
		box.setAttribute('role', 'dialog');
		box.setAttribute('aria-modal', 'true');
		var id = 'rmgr-m-' + Date.now();
		box.setAttribute('aria-labelledby', id);
		var h = document.createElement('h2');
		h.id = id;
		h.textContent = opts.title || '';
		var p = document.createElement('p');
		p.textContent = opts.text || '';
		var btns = document.createElement('div');
		btns.className = 'rmgr-modal__btns';
		box.appendChild(h);
		if (opts.text) { box.appendChild(p); }
		box.appendChild(btns);
		back.appendChild(box);
		function close(cb) {
			document.removeEventListener('keydown', onKey, true);
			back.remove();
			if (opener && opener.focus) { opener.focus(); }
			if (cb) { cb(); }
		}
		(opts.buttons || []).forEach(function (b) {
			var el = document.createElement('button');
			el.type = 'button';
			el.className = 'button' + (b.primary ? ' button-primary' : '') + (b.danger ? ' button-danger' : '');
			el.textContent = b.label;
			el.addEventListener('click', function () { close(b.action); });
			btns.appendChild(el);
		});
		function onKey(e) {
			if (e.key === 'Escape') { e.preventDefault(); close(opts.onCancel); }
			if (e.key === 'Tab') {
				var f = box.querySelectorAll('button');
				if (!f.length) { return; }
				var first = f[0], last = f[f.length - 1];
				if (e.shiftKey && document.activeElement === first) { e.preventDefault(); last.focus(); }
				else if (!e.shiftKey && document.activeElement === last) { e.preventDefault(); first.focus(); }
			}
		}
		back.addEventListener('click', function (e) { if (e.target === back) { close(opts.onCancel); } });
		document.addEventListener('keydown', onKey, true);
		document.body.appendChild(back);
		var main = box.querySelector('.button-primary, .button-danger') || box.querySelector('button');
		if (main) { main.focus(); }
	}
	window.RMGRModal = modal;

	/* ---------- potwierdzenia zamiast window.confirm: data-rmgr-confirm ---------- */
	document.addEventListener('click', function (e) {
		var el = e.target.closest('[data-rmgr-confirm]');
		if (!el || el.dataset.rmgrConfirmed) { return; }
		e.preventDefault();
		modal({
			title: el.getAttribute('data-rmgr-confirm-title') || el.getAttribute('data-rmgr-confirm'),
			text: el.getAttribute('data-rmgr-confirm-title') ? el.getAttribute('data-rmgr-confirm') : '',
			buttons: [
				{ label: T.cancel || 'Anuluj' },
				{
					label: el.getAttribute('data-rmgr-confirm-ok') || el.textContent.trim(),
					primary: !el.hasAttribute('data-rmgr-danger'),
					danger: el.hasAttribute('data-rmgr-danger'),
					action: function () {
						el.dataset.rmgrConfirmed = '1';
						window.rmgrLeaving = true; // Potwierdzona akcja – bez pytania o niezapisane zmiany.
						if (el.tagName === 'A') { window.location.href = el.href; return; }
						if (el.form) {
							if (el.name) {
								var h = document.createElement('input');
								h.type = 'hidden'; h.name = el.name; h.value = el.value;
								el.form.appendChild(h);
							}
							busy(el.form);
							HTMLFormElement.prototype.submit.call(el.form);
						}
					}
				}
			]
		});
	});

	/* ---------- stan operacji natychmiastowych: blokada podwójnego kliknięcia ---------- */
	function busy(form) {
		form.querySelectorAll('button[type=submit], input[type=submit]').forEach(function (b) {
			b.disabled = true;
			var l = b.getAttribute('data-busy-label') || T.working || '…';
			if (b.tagName === 'BUTTON') { b.textContent = l; } else { b.value = l; }
		});
	}
	document.querySelectorAll('form[data-rmgr-busy-form]').forEach(function (f) {
		f.addEventListener('submit', function () { setTimeout(function () { busy(f); }, 0); });
	});

	/* ---------- zakładki (role=tab, strzałki) ---------- */
	document.querySelectorAll('[data-rmgr-tabs]').forEach(function (box) {
		var tabs = Array.prototype.slice.call(box.querySelectorAll('[role=tab]'));
		function sel(t) {
			tabs.forEach(function (x) {
				var on = x === t;
				x.setAttribute('aria-selected', on ? 'true' : 'false');
				x.tabIndex = on ? 0 : -1;
				var p = document.getElementById(x.getAttribute('aria-controls'));
				if (p) { p.hidden = !on; }
			});
		}
		tabs.forEach(function (t, i) {
			t.addEventListener('click', function () { sel(t); });
			t.addEventListener('keydown', function (e) {
				var n = e.key === 'ArrowRight' ? i + 1 : e.key === 'ArrowLeft' ? i - 1 : -9;
				if (n === -9) { return; }
				e.preventDefault();
				var x = tabs[(n + tabs.length) % tabs.length]; sel(x); x.focus();
			});
		});
	});

	/* ---------- kopiowanie (bez przesuwania układu; brak schowka = zaznaczenie) ---------- */
	document.querySelectorAll('.rmgr-app [data-copy]').forEach(function (btn) {
		btn.addEventListener('click', function () {
			var input = document.querySelector(btn.getAttribute('data-copy'));
			if (!input) { return; }
			input.focus(); input.select();
			var t = btn.textContent;
			btn.style.minWidth = btn.offsetWidth + 'px';
			var done = function () { btn.textContent = (window.RMGR && RMGR.i18n.copied) || 'OK'; setTimeout(function () { btn.textContent = t; }, 1500); };
			if (navigator.clipboard && window.isSecureContext) { navigator.clipboard.writeText(input.value).then(done, function () { try { document.execCommand('copy'); done(); } catch (e) {} }); }
			else { try { if (document.execCommand('copy')) { done(); } } catch (e) {} }
		});
	});

	/* ---------- wyszukiwarka pomocy (H01): filtruje tematy i pytania ---------- */
	var hq = document.querySelector('[data-rmgr-help-search]');
	if (hq) {
		var sections = Array.prototype.slice.call(document.querySelectorAll('.rmgr-help > section'));
		var toc = document.querySelector('.rmgr-help__toc');
		var out = document.getElementById('rmgr-help-count');
		var norm = function (t) { return (t || '').toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g, '').replace(/ł/g, 'l'); };
		var run = function () {
			var words = norm(hq.value).split(/\s+/).filter(Boolean), found = 0;
			sections.forEach(function (sec) {
				var hit = !words.length || words.every(function (w) { return norm(sec.textContent).indexOf(w) !== -1; });
				sec.hidden = !hit; if (hit) found++;
				sec.querySelectorAll('details').forEach(function (d) {
					var dh = !words.length || words.every(function (w) { return norm(d.textContent).indexOf(w) !== -1; });
					d.hidden = words.length && !dh; d.open = !!(words.length && dh);
				});
			});
			if (toc) toc.hidden = !!words.length;
			if (out) out.textContent = !words.length ? '' : (found ? (out.getAttribute('data-some') || '%d').replace('%d', found) : out.getAttribute('data-none'));
		};
		hq.addEventListener('input', run);
		hq.addEventListener('keydown', function (e) { if (e.key === 'Escape') { hq.value = ''; run(); } });
	}

	/* ---------- zamykanie komunikatów ---------- */
	document.querySelectorAll('.rmgr-notice__x').forEach(function (b) {
		b.addEventListener('click', function () { b.closest('.rmgr-notice').remove(); });
	});
	// Komunikat z adresu nie wraca po odświeżeniu strony.
	if (window.history && history.replaceState && /[?&]rmgr_msg=/.test(location.search)) {
		var u = new URL(location.href);
		u.searchParams.delete('rmgr_msg');
		history.replaceState(null, '', u.toString());
	}

	/* ---------- niezapisane zmiany (rozdz. 4) ---------- */
	var forms = Array.prototype.slice.call(document.querySelectorAll('form[data-rmgr-track]'));
	if (!forms.length) { return; }
	function snap(f) {
		var out = [];
		Array.prototype.forEach.call(f.elements, function (el) {
			if (!el.name || el.type === 'submit' || el.type === 'button') { return; }
			if (el.type === 'checkbox' || el.type === 'radio') { out.push(el.name + '=' + (el.checked ? el.value : '')); }
			else { out.push(el.name + '=' + el.value); }
		});
		return out.join('&');
	}
	var initial = forms.map(snap);
	var submitting = false;
	var bar = document.createElement('div');
	bar.className = 'rmgr-dirtybar';
	bar.hidden = true;
	bar.setAttribute('role', 'region');
	bar.setAttribute('aria-label', T.unsaved || '');
	bar.innerHTML = '<p aria-live="polite"></p><div><button type="button" class="button rmgr-db-discard"></button><button type="button" class="button button-primary rmgr-db-save"></button></div>';
	bar.querySelector('p').textContent = T.unsaved || 'Masz niezapisane zmiany.';
	bar.querySelector('.rmgr-db-discard').textContent = T.discard || 'Discard changes';
	bar.querySelector('.rmgr-db-save').textContent = T.save || 'Zapisz';
	document.body.appendChild(bar);

	function dirtyForm() {
		for (var i = 0; i < forms.length; i++) { if (snap(forms[i]) !== initial[i]) { return forms[i]; } }
		return null;
	}
	function update() {
		var d = !!dirtyForm();
		bar.hidden = !d;
		document.body.classList.toggle('rmgr-is-dirty', d);
	}
	forms.forEach(function (f) {
		f.addEventListener('input', update);
		f.addEventListener('change', update);
		f.addEventListener('submit', function () { submitting = true; setTimeout(function () { busy(f); }, 0); }); // Po zebraniu danych formularza (wartość klikniętego przycisku).
	});
	bar.querySelector('.rmgr-db-save').addEventListener('click', function () {
		var f = dirtyForm();
		if (f) { submitting = true; busy(f); HTMLFormElement.prototype.submit.call(f); }
	});
	bar.querySelector('.rmgr-db-discard').addEventListener('click', function () {
		forms.forEach(function (f) { f.reset(); });
		update();
	});
	// Wyjście linkiem wewnątrz panelu: Zapisz i wyjdź / Odrzuć zmiany / Zostań.
	document.addEventListener('click', function (e) {
		var a = e.target.closest('a[href]');
		var f = dirtyForm();
		if (!a || !f || a.target === '_blank' || a.getAttribute('href').charAt(0) === '#' || a.closest('.rmgr-modal') || e.defaultPrevented) { return; }
		e.preventDefault();
		modal({
			title: T.leaveT || 'Niezapisane zmiany',
			text: T.leaveQ || '',
			buttons: [
				{ label: T.stay || 'Stay' },
				{ label: T.discard || 'Discard changes', action: function () { submitting = true; window.location.href = a.href; } },
				{ label: T.saveExit || 'Save and exit', primary: true, action: function () {
					var ref = f.querySelector('input[name=_wp_http_referer]');
					if (ref) { f.querySelectorAll('input[name=_wp_http_referer]').forEach(function (r) { r.value = a.href.replace(location.origin, ''); }); }
					submitting = true; busy(f); HTMLFormElement.prototype.submit.call(f);
				} }
			]
		});
	});
	window.addEventListener('beforeunload', function (e) {
		if (!submitting && !window.rmgrLeaving && dirtyForm()) { e.preventDefault(); e.returnValue = ''; }
	});
})();
