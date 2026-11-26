/* RM Local Reviews for Google – przewijanie opinii, karuzela, pływająca plakietka, „czytaj więcej”, awaryjne inicjały zamiast zdjęć. */
(function () {
	'use strict';

	var reduce = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;

	function initSlider(root) {
		var slider = root.querySelector('.rmgr-slider');
		if (!slider) return;
		var slides = slider.querySelectorAll('.rmgr-slides .rmgr-review');
		var dots = slider.querySelectorAll('.rmgr-dot');
		var counter = slider.querySelector('.rmgr-counter__i');
		if (slides.length < 2) return;

		var current = 0;
		var timer = null;
		var paused = false;
		var interval = parseInt(slider.getAttribute('data-interval'), 10);
		if (isNaN(interval)) { interval = 7000; } // 0 = bez automatycznego przewijania (ustawienie „Zachowanie”).

		function show(i) {
			current = (i + slides.length) % slides.length;
			for (var k = 0; k < slides.length; k++) {
				if (k === current) { slides[k].removeAttribute('hidden'); addReadMore(slides[k]); } else { slides[k].setAttribute('hidden', ''); }
				if (dots[k]) {
					if (k === current) { dots[k].setAttribute('aria-current', 'true'); } else { dots[k].removeAttribute('aria-current'); }
				}
			}
			if (counter) { counter.textContent = String(current + 1); }
		}
		function start() {
			if (reduce || paused || interval <= 0) return;
			stop();
			timer = window.setInterval(function () { show(current + 1); }, interval);
		}
		function stop() { if (timer) { window.clearInterval(timer); timer = null; } }

		slider.addEventListener('click', function (e) {
			var btn = e.target.closest('button');
			if (!btn || !slider.contains(btn)) return;
			if (btn.hasAttribute('data-dir')) { show(current + parseInt(btn.getAttribute('data-dir'), 10)); }
			else if (btn.hasAttribute('data-go')) { show(parseInt(btn.getAttribute('data-go'), 10)); }
			else { return; }
			start();
		});
		slider.addEventListener('mouseenter', function () { paused = true; stop(); });
		slider.addEventListener('mouseleave', function () { paused = false; start(); });
		slider.addEventListener('focusin', function () { paused = true; stop(); });
		slider.addEventListener('focusout', function () { paused = false; start(); });
		document.addEventListener('visibilitychange', function () { if (document.hidden) { stop(); } else { start(); } });

		start();
	}

	function initCarousel(root) {
		var wrap = root.querySelector('.rmgr-carousel');
		if (!wrap) return;
		var track = wrap.querySelector('.rmgr-track');
		if (!track) return;
		function step() {
			var card = track.querySelector('.rmgr-review');
			var gap = parseFloat(window.getComputedStyle(track).columnGap) || 20;
			return card ? card.getBoundingClientRect().width + gap : track.clientWidth;
		}
		function update() {
			var btns = wrap.querySelectorAll('.rmgr-nav__btn');
			var max = track.scrollWidth - track.clientWidth - 2;
			if (btns[0]) btns[0].disabled = track.scrollLeft <= 2;
			if (btns[1]) btns[1].disabled = track.scrollLeft >= max;
			var nav = wrap.querySelector('.rmgr-nav');
			if (nav) nav.hidden = max <= 0;
		}
		wrap.addEventListener('click', function (e) {
			var btn = e.target.closest('.rmgr-nav__btn');
			if (!btn) return;
			var dir = parseInt(btn.getAttribute('data-dir'), 10) || 1;
			track.scrollBy({ left: dir * step(), behavior: reduce ? 'auto' : 'smooth' });
		});
		track.addEventListener('scroll', function () { window.requestAnimationFrame(update); }, { passive: true });
		window.addEventListener('resize', update);
		update();
	}

	function initFloating(root) {
		var fab = root.querySelector('.rmgr-fab');
		var pop = root.querySelector('.rmgr-pop');
		if (!fab || !pop) return;
		function open(state) {
			pop.hidden = !state;
			fab.setAttribute('aria-expanded', state ? 'true' : 'false');
			if (state) { pop.querySelectorAll('.rmgr-review').forEach(addReadMore); var c = pop.querySelector('.rmgr-pop__close'); if (c) c.focus(); }
		}
		fab.addEventListener('click', function () { open(pop.hidden); });
		pop.querySelector('.rmgr-pop__close').addEventListener('click', function () { open(false); fab.focus(); });
		document.addEventListener('keydown', function (e) {
			if (pop.hidden) return;
			if (e.key === 'Escape') { open(false); fab.focus(); return; }
			if (e.key === 'Tab' && pop.contains(document.activeElement)) {
				var f = pop.querySelectorAll('a[href], button:not([disabled])');
				if (!f.length) return;
				var first = f[0], last = f[f.length - 1];
				if (e.shiftKey && document.activeElement === first) { e.preventDefault(); last.focus(); }
				else if (!e.shiftKey && document.activeElement === last) { e.preventDefault(); first.focus(); }
			}
		});
		document.addEventListener('click', function (e) { if (!pop.hidden && !root.contains(e.target)) { open(false); } });
	}

	function txt(card, key, fallback) {
		var root = card.closest('.rmgr');
		return (root && root.getAttribute('data-' + key)) || fallback;
	}

	function addReadMore(card) {
		if (card.getAttribute('data-rm-checked') || card.hasAttribute('hidden')) return;
		var p = card.querySelector('.rmgr-review__text p');
		if (!p) return;
		card.setAttribute('data-rm-checked', '1');
		if (p.scrollHeight <= p.clientHeight + 2) return;
		var btn = document.createElement('button');
		btn.type = 'button';
		btn.className = 'rmgr-readmore';
		var more = txt(card, 'more', 'Read more');
		var less = txt(card, 'less', 'Show less');
		btn.textContent = more;
		btn.setAttribute('aria-expanded', 'false');
		btn.addEventListener('click', function () {
			var open = card.classList.toggle('is-open');
			btn.textContent = open ? less : more;
			btn.setAttribute('aria-expanded', open ? 'true' : 'false');
		});
		p.parentNode.insertAdjacentElement('afterend', btn);
	}

	function initReadMore(root) {
		root.querySelectorAll('.rmgr-grid .rmgr-review, .rmgr-slides .rmgr-review, .rmgr-track .rmgr-review').forEach(addReadMore);
	}

	function initAvatars(root) {
		root.querySelectorAll('.rmgr-avatar img').forEach(function (img) {
			function drop() { img.remove(); }
			if (img.complete && img.naturalWidth === 0) { drop(); } else { img.addEventListener('error', drop); }
		});
	}

	function init() {
		document.querySelectorAll('.rmgr').forEach(function (root) {
			if (root.getAttribute('data-rmgr-ready')) return;
			root.setAttribute('data-rmgr-ready', '1');
			initAvatars(root);
			initSlider(root);
			initCarousel(root);
			initFloating(root);
			initReadMore(root);
		});
	}

	window.RMGRFront = { init: init }; // Podgląd w panelu („Wygląd”) podmienia HTML i inicjuje ponownie.

	if (document.readyState === 'loading') { document.addEventListener('DOMContentLoaded', init); } else { init(); }
	// Podgląd w Elementorze ładuje widżety dynamicznie.
	window.addEventListener('elementor/frontend/init', function () {
		setTimeout(init, 300);
		if (window.elementorFrontend && window.elementorFrontend.hooks) {
			window.elementorFrontend.hooks.addAction('frontend/element_ready/rm-google-reviews.default', function () { init(); });
			window.elementorFrontend.hooks.addAction('frontend/element_ready/shortcode.default', function () { init(); });
		}
	});
})();
