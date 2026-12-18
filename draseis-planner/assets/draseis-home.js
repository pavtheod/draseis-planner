/* Πρόγραμμα Δράσεων – λωρίδα στην αρχική: ελέγχει στον διακομιστή αν άλλαξαν οι δράσεις και, μόνο τότε, τις αλλάζει */
(function () {
	'use strict';
	var last = 0;

	function load(box) {
		var src = box.getAttribute('data-src');
		if (!src || !window.fetch) {
			return;
		}
		last = Date.now();
		var url = src + (src.indexOf('?') === -1 ? '?' : '&') + 't=' + last;
		fetch(url, { credentials: 'omit', cache: 'no-store' })
			.then(function (r) { return r.ok ? r.json() : null; })
			.then(function (d) {
				if (!d || typeof d.html !== 'string' || d.hash === box.getAttribute('data-hash')) {
					return;
				}
				box.innerHTML = d.html;
				box.setAttribute('data-hash', d.hash);
				box.hidden = d.html === '';
			})
			.catch(function () {});
	}

	function all() {
		Array.prototype.forEach.call(document.querySelectorAll('.g5d-home[data-src]'), load);
	}

	if (document.readyState === 'loading') {
		document.addEventListener('DOMContentLoaded', all);
	} else {
		all();
	}
	// Όταν ο γονιός ξαναγυρίζει στην εφαρμογή μετά από ώρα, οι δράσεις ανανεώνονται.
	document.addEventListener('visibilitychange', function () {
		if (document.visibilityState === 'visible' && Date.now() - last > 10 * 60 * 1000) {
			all();
		}
	});
})();
