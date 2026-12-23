/*
 * City pages (1.64.0): the quick filters over the day list
 * (All, This weekend, Next 7 days, Regular nights). Worked out from each
 * day's data-date in the visitor's own browser, so a cached page never
 * filters by a stale "today". Without this script the buttons stay hidden
 * and every event shows.
 *
 * Only the first OPEN_DAYS days (from today, in the visitor's browser) show
 * their events; each later day folds into a row with its date and how many
 * events it has, opened with a tap (owner, 2026-12-23: "list out 2-3 days
 * from the current date and the rest are collapsed"). Picking a quick
 * filter other than All opens every matching day.
 *
 * Also turns the page's own questions block (<section class="colb-city-faq">,
 * h3 question + answer paragraphs) into tap-to-open questions (owner,
 * 2026-12-23: "this section should an accordion menu rather than a full
 * list"). The answers stay in the page's HTML, so search engines and
 * screen readers keep them; without this script they simply show.
 */
(function () {
	'use strict';

	function ymd(d) {
		var m = d.getMonth() + 1, day = d.getDate();
		return d.getFullYear() + '-' + (m < 10 ? '0' : '') + m + '-' + (day < 10 ? '0' : '') + day;
	}
	function addDays(d, n) {
		var c = new Date(d.getFullYear(), d.getMonth(), d.getDate());
		c.setDate(c.getDate() + n);
		return c;
	}

	/* [from, to] as YYYY-MM-DD for a filter, or null for "all". */
	function range(filter) {
		var today = new Date();
		if ('week' === filter) {
			return [ymd(today), ymd(addDays(today, 6))];
		}
		if ('weekend' === filter) {
			var dow = today.getDay(); /* 0 Sun .. 6 Sat */
			if (0 === dow) {
				return [ymd(today), ymd(today)];
			}
			var fri = addDays(today, 5 - dow); /* this week's Friday */
			var from = dow >= 5 ? today : fri;
			return [ymd(from), ymd(addDays(fri, 2))];
		}
		return null;
	}

	var OPEN_DAYS = 3;

	/* Adds a tap-to-open row to each day; returns a function that folds or
	 * opens every day for the current filter. */
	function folding(days) {
		Array.prototype.forEach.call(days, function (day, i) {
			var list = day.querySelector('.cec-city-events');
			if (!list) { return; }
			var n = day.querySelectorAll('.cec-city-event').length;
			var label = day.querySelector('.screen-reader-text');
			var btn = document.createElement('button');
			btn.type = 'button';
			btn.className = 'cec-city-day-toggle';
			btn.setAttribute('aria-expanded', 'true');
			list.id = list.id || 'cec-city-day-' + i;
			btn.setAttribute('aria-controls', list.id);
			btn.innerHTML = '<span class="cec-city-day-toggle-text"><span class="cec-city-day-toggle-count"></span><span class="cec-city-day-toggle-names"></span></span><span class="cec-city-day-toggle-icon" aria-hidden="true"></span>';
			var count = n + (1 === n ? ' event' : ' events');
			var names = Array.prototype.map.call(day.querySelectorAll('.cec-city-event-title'), function (t) { return t.textContent; });
			btn.querySelector('.cec-city-day-toggle-count').textContent = count;
			btn.querySelector('.cec-city-day-toggle-names').textContent = names.join(' · ');
			btn.setAttribute('aria-label', (label ? label.textContent + ', ' : '') + count);
			btn.addEventListener('click', function () {
				var open = 'true' !== btn.getAttribute('aria-expanded');
				btn.setAttribute('aria-expanded', open ? 'true' : 'false');
				list.hidden = !open;
				day.classList.toggle('is-folded', !open);
			});
			list.parentNode.insertBefore(btn, list);
		});
		return function (filter) {
			var today = ymd(new Date());
			var shown = 0;
			Array.prototype.forEach.call(days, function (day) {
				var list = day.querySelector('.cec-city-events');
				var btn = day.querySelector('.cec-city-day-toggle');
				if (!list || !btn) { return; }
				var upcoming = !day.hidden && (day.getAttribute('data-date') || '') >= today;
				var later = upcoming && shown >= OPEN_DAYS;
				if (upcoming) { shown++; }
				var fold = !filter && later;
				btn.setAttribute('aria-expanded', fold ? 'false' : 'true');
				list.hidden = fold;
				day.classList.toggle('is-folded', fold);
				/* The first days have no row: only later days can be folded. */
				day.classList.toggle('can-fold', !filter && later);
			});
		};
	}

	function setup(root) {
		var bar = root.querySelector('.cec-city-filters');
		if (!bar) { return; }
		var buttons = bar.querySelectorAll('.cec-city-filter');
		var days = root.querySelectorAll('.cec-city-day');
		var none = root.querySelector('.cec-city-filter-none');
		var fold = folding(days);

		function apply(filter) {
			var r = range(filter);
			var shown = 0;
			Array.prototype.forEach.call(days, function (day) {
				var date = day.getAttribute('data-date') || '';
				var dayOk = !r || (date >= r[0] && date <= r[1]);
				var any = false;
				Array.prototype.forEach.call(day.querySelectorAll('.cec-city-event'), function (ev) {
					var ok = dayOk && ('repeats' !== filter || '1' === ev.getAttribute('data-repeats'));
					ev.hidden = !ok;
					any = any || ok;
				});
				day.hidden = !any;
				shown += any ? 1 : 0;
			});
			if (none) { none.hidden = shown > 0; }
			fold(filter);
		}

		Array.prototype.forEach.call(buttons, function (btn) {
			btn.addEventListener('click', function () {
				Array.prototype.forEach.call(buttons, function (b) {
					b.setAttribute('aria-pressed', b === btn ? 'true' : 'false');
				});
				apply(btn.getAttribute('data-filter') || '');
			});
		});
		bar.hidden = false;
		apply('');
	}

	/* Same markup as the bar guide's questions (CEC_Guide_Faq), so the
	 * guide's .cec-faq styles give both pages one look:
	 * <details class="cec-faq-item"><summary><h3 class="cec-faq-q">…</h3></summary><div class="cec-faq-a">…</div></details> */
	function accordion(section) {
		Array.prototype.forEach.call(section.querySelectorAll('h3'), function (h) {
			var parts = [];
			var el = h.nextElementSibling;
			while (el && 'H3' !== el.tagName && 'H2' !== el.tagName) {
				/* The closing "Checked <date>." line belongs to the block, not an answer. */
				var note = 'P' === el.tagName && 1 === el.children.length && 'EM' === el.children[0].tagName && el.textContent.trim() === el.children[0].textContent.trim();
				if (note && !el.nextElementSibling) { break; }
				parts.push(el);
				el = el.nextElementSibling;
			}
			if (!parts.length) { return; }
			var item = document.createElement('details');
			item.className = 'cec-faq-item';
			var summary = document.createElement('summary');
			var answer = document.createElement('div');
			answer.className = 'cec-faq-a';
			h.parentNode.insertBefore(item, h);
			h.classList.add('cec-faq-q');
			summary.appendChild(h);
			item.appendChild(summary);
			parts.forEach(function (p) { answer.appendChild(p); });
			item.appendChild(answer);
		});
		section.classList.add('cec-faq', 'is-accordion');
	}

	function init() {
		Array.prototype.forEach.call(document.querySelectorAll('[data-cec-city]'), setup);
		Array.prototype.forEach.call(document.querySelectorAll('.colb-city-faq'), accordion);
	}
	if ('loading' === document.readyState) {
		document.addEventListener('DOMContentLoaded', init);
	} else {
		init();
	}
}());
