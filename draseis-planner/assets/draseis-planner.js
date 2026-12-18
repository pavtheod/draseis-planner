/* Πρόγραμμα Δράσεων – φίλτρο τάξης και εμφάνιση παλαιότερων */
(function () {
	'use strict';

	function countLabel(n) {
		return n === 1 ? '1 δράση' : n + ' δράσεις';
	}

	function init(root) {
		var state = {
			grade: 'all',
			past: root.classList.contains('g5d-show-past')
		};
		var filters = root.querySelectorAll('.g5d-filter');
		var pastBtn = root.querySelector('.g5d-toggle-past');

		function apply() {
			var nextDay = null;
			var any = false;

			root.classList.toggle('g5d-show-past', state.past);

			Array.prototype.forEach.call(root.querySelectorAll('.g5d-month'), function (month) {
				var n = 0;
				Array.prototype.forEach.call(month.querySelectorAll('.g5d-row'), function (row) {
					var grades = row.getAttribute('data-grades') || '';
					var isPast = row.getAttribute('data-past') === '1';
					var gradeOk = state.grade === 'all' || grades === '' ||
						grades.split(' ').indexOf(state.grade) !== -1;
					var show = gradeOk && (state.past || !isPast);

					row.hidden = !show;
					if (show) {
						n++;
						if (!isPast && nextDay === null) {
								nextDay = row.getAttribute('data-day');
						}
					}
				});
				month.hidden = n === 0;
				if (n > 0) {
					any = true;
				}
				var count = month.querySelector('.g5d-count');
				if (count) {
					count.textContent = countLabel(n);
				}
			});

			// Όλες οι ορατές, μη παρελθούσες δράσεις της πρώτης επερχόμενης ημέρας είναι «επόμενες».
			Array.prototype.forEach.call(root.querySelectorAll('.g5d-row'), function (row) {
				var isNext = !row.hidden && row.getAttribute('data-past') !== '1' && nextDay !== null && row.getAttribute('data-day') === nextDay;
				row.classList.toggle('is-next', isNext);
			});

			var empty = root.querySelector('.g5d-empty');
			if (empty) {
				empty.hidden = any;
			}

			Array.prototype.forEach.call(filters, function (btn) {
				btn.setAttribute('aria-pressed', btn.getAttribute('data-grade') === state.grade ? 'true' : 'false');
			});
			if (pastBtn) {
				pastBtn.setAttribute('aria-pressed', state.past ? 'true' : 'false');
				pastBtn.textContent = state.past ? 'Απόκρυψη παλαιότερων' : 'Εμφάνιση παλαιότερων';
			}
		}

		Array.prototype.forEach.call(filters, function (btn) {
			btn.addEventListener('click', function () {
				state.grade = btn.getAttribute('data-grade');
				apply();
			});
		});
		if (pastBtn) {
			pastBtn.addEventListener('click', function () {
				state.past = !state.past;
				apply();
			});
		}
		apply();
	}

	// Πόσο ύψος πιάνει στην κορυφή μια σταθερή μπάρα του θέματος (ή η μπάρα διαχείρισης), σε οποιοδήποτε θέμα.
	function topBarHeight() {
		var h = 0;
		if (!document.elementsFromPoint) {
			return 0;
		}
		[0.25, 0.5, 0.75].forEach(function (fx) {
			Array.prototype.forEach.call(document.elementsFromPoint(window.innerWidth * fx, 2), function (el) {
				for (var n = el; n && n !== document.body && n !== document.documentElement; n = n.parentElement) {
					var pos = window.getComputedStyle(n).position;
					if (pos === 'fixed' || pos === 'sticky') {
						var r = n.getBoundingClientRect();
						if (r.top <= 2 && r.bottom > h && r.bottom < window.innerHeight / 2) {
							h = r.bottom;
						}
						break;
					}
				}
			});
		});
		return h;
	}

	// Άνοιγμα από τη λωρίδα της αρχικής: #g5d-drasi-123 → η δράση στο κέντρο της προσοχής.
	function focusTarget() {
		var m = /^#g5d-drasi-(\d+)$/.exec(window.location.hash || '');
		if (!m) {
			return;
		}
		var row = document.getElementById('g5d-drasi-' + m[1]);
		if (!row) {
			return;
		}
		if (row.hidden) {
			var pastBtn = row.closest('.g5d') ? row.closest('.g5d').querySelector('.g5d-toggle-past') : null;
			if (pastBtn && row.getAttribute('data-past') === '1') {
				pastBtn.click();
			}
		}
		function go() {
			var y = row.getBoundingClientRect().top + window.pageYOffset;
			window.scrollTo(0, Math.max(0, y - topBarHeight() - 12));
		}
		go();
		window.setTimeout(go, 400);
		row.classList.remove('is-target');
		void row.offsetWidth;
		row.classList.add('is-target');
	}

	function start() {
		Array.prototype.forEach.call(document.querySelectorAll('.g5d'), init);
		if (document.readyState === 'complete') {
			focusTarget();
		} else {
			window.addEventListener('load', focusTarget);
		}
		window.addEventListener('hashchange', focusTarget);
	}

	if (document.readyState === 'loading') {
		document.addEventListener('DOMContentLoaded', start);
	} else {
		start();
	}
})();
