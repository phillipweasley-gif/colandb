/*
 * Bar guide banner (1.60.0): city buttons, the side-scrolling card row
 * with arrows, and the details card that opens when a place is picked.
 * Without this script the cards are plain links to each venue page.
 */
(function () {
	'use strict';

	function setup(root) {
		var track = root.querySelector('.cec-gb-track');
		var prev = root.querySelector('.cec-gb-prev');
		var next = root.querySelector('.cec-gb-next');
		var panel = root.querySelector('.cec-gb-panel');
		if (!track) { return; }

		function arrows() {
			var max = track.scrollWidth - track.clientWidth - 2;
			if (prev) { prev.hidden = track.scrollLeft <= 2; }
			if (next) { next.hidden = track.scrollLeft >= max; }
			root.classList.toggle('cec-gb-at-start', track.scrollLeft <= 2);
			root.classList.toggle('cec-gb-at-end', track.scrollLeft >= max);
		}
		function step(dir) {
			var card = track.querySelector('.cec-gb-card:not([hidden])');
			var w = card ? card.getBoundingClientRect().width + 20 : 260;
			var by = Math.max(w, Math.floor(track.clientWidth / w) * w);
			track.scrollBy({ left: dir * by, behavior: 'smooth' });
		}
		if (prev) { prev.addEventListener('click', function () { step(-1); }); }
		if (next) { next.addEventListener('click', function () { step(1); }); }
		track.addEventListener('scroll', arrows, { passive: true });
		window.addEventListener('resize', arrows);

		/* City buttons. */
		var cityButtons = root.querySelectorAll('.cec-gb-city');
		Array.prototype.forEach.call(cityButtons, function (btn) {
			btn.addEventListener('click', function () {
				var city = btn.getAttribute('data-city');
				Array.prototype.forEach.call(cityButtons, function (b) {
					b.setAttribute('aria-pressed', b === btn ? 'true' : 'false');
				});
				Array.prototype.forEach.call(track.querySelectorAll('.cec-gb-card'), function (c) {
					c.hidden = !!city && c.getAttribute('data-city') !== city;
				});
				track.scrollLeft = 0;
				close();
				arrows();
			});
		});

		/* Details card. */
		var open = null;
		function links(id) {
			return track.querySelectorAll('.cec-gb-card-link[data-detail="' + id + '"]');
		}
		function close() {
			if (!open) { return; }
			open.hidden = true;
			Array.prototype.forEach.call(links(open.id), function (a) {
				a.setAttribute('aria-expanded', 'false');
				a.parentNode.classList.remove('is-open');
			});
			open = null;
			panel.classList.remove('is-open');
		}
		function show(id, focus) {
			var d = document.getElementById(id);
			if (!d || !panel.contains(d)) { return false; }
			if (open === d) { close(); return true; }
			close();
			d.hidden = false;
			open = d;
			panel.classList.add('is-open');
			Array.prototype.forEach.call(links(id), function (a) {
				a.setAttribute('aria-expanded', 'true');
				a.parentNode.classList.add('is-open');
			});
			if (history.replaceState) { history.replaceState(null, '', '#' + id); }
			if (focus) {
				d.focus({ preventScroll: true });
				var r = d.getBoundingClientRect();
				if (r.top < 0 || r.bottom > window.innerHeight) {
					d.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
				}
			}
			document.dispatchEvent(new CustomEvent('cec-guide-open', { detail: { el: d, venue: d.getAttribute('data-venue') } }));
			return true;
		}
		track.addEventListener('click', function (e) {
			var a = e.target.closest ? e.target.closest('.cec-gb-card-link') : null;
			if (!a || e.metaKey || e.ctrlKey || e.shiftKey || e.button > 0) { return; }
			if (show(a.getAttribute('data-detail'), true)) { e.preventDefault(); }
		});
		panel.addEventListener('click', function (e) {
			if (e.target.closest && e.target.closest('.cec-gb-close')) {
				var id = open ? open.id : '';
				close();
				if (history.replaceState) { history.replaceState(null, '', location.pathname + location.search); }
				var a = id ? links(id)[0] : null;
				if (a) { a.focus(); }
			}
		});
		root.addEventListener('keydown', function (e) {
			if (e.key === 'Escape' && open) { close(); }
		});

		/* Deep link: #bar-<slug>-<id>. */
		if (location.hash && /^#bar-/.test(location.hash)) {
			var id = decodeURIComponent(location.hash.slice(1));
			var a = links(id)[0];
			if (a && show(id, false)) {
				a.parentNode.scrollIntoView({ block: 'nearest', inline: 'center' });
				document.getElementById(id).scrollIntoView({ block: 'start' });
			}
		}
		arrows();
	}

	function init() {
		Array.prototype.forEach.call(document.querySelectorAll('[data-cec-guide]'), setup);
	}
	if (document.readyState === 'loading') {
		document.addEventListener('DOMContentLoaded', init);
	} else {
		init();
	}
})();

/*
 * Google reviews in a details card (1.60.0, CEC_Venue_Reviews). Loaded
 * only when the card opens, kept only while the page is open, shown with
 * Google's attribution: Google Maps credit, author photo, name and link,
 * relative date, a link to each review and its report link.
 */
(function () {
	'use strict';
	var loaded = {};

	function el(tag, cls, text) {
		var e = document.createElement(tag);
		if (cls) { e.className = cls; }
		if (text) { e.textContent = text; }
		return e;
	}
	function link(href, text, cls) {
		var a = el('a', cls, text);
		a.href = href;
		a.rel = 'noopener nofollow';
		a.target = '_blank';
		return a;
	}
	function stars(n) {
		var s = el('span', 'cec-gb-stars');
		var r = Math.round(n * 2) / 2;
		s.setAttribute('aria-label', n + ' out of 5 stars');
		s.setAttribute('role', 'img');
		for (var i = 1; i <= 5; i++) {
			s.appendChild(el('span', i <= r ? 'is-on' : (i - 0.5 === r ? 'is-half' : ''), '\u2605'));
		}
		return s;
	}
	function fallback(box, mapsUrl) {
		box.textContent = '';
		if (mapsUrl) {
			box.appendChild(el('p', '')).appendChild(link(mapsUrl, 'See reviews on Google Maps'));
		}
	}
	function render(box, data) {
		box.textContent = '';
		var head = el('p', 'cec-gb-reviews-head');
		if (data.rating) {
			head.appendChild(el('strong', 'cec-gb-reviews-score', String(data.rating)));
			head.appendChild(stars(data.rating));
			head.appendChild(el('span', 'cec-gb-reviews-total', ' ' + data.count + ' reviews on '));
		}
		head.appendChild(link(data.maps_url, 'Google Maps', 'cec-gb-gmaps'));
		box.appendChild(head);
		if (!data.reviews || !data.reviews.length) {
			box.appendChild(el('p', '', 'No written reviews yet.'));
			return;
		}
		box.appendChild(el('p', 'cec-gb-reviews-order', 'Most relevant first, as Google sorts them.'));
		var list = el('ul', 'cec-gb-review-list');
		data.reviews.forEach(function (r) {
			var li = el('li', 'cec-gb-review');
			var who = el('p', 'cec-gb-review-who');
			if (r.photo) {
				var img = el('img', 'cec-gb-review-photo');
				img.src = r.photo;
				img.alt = '';
				img.width = 32;
				img.height = 32;
				img.loading = 'lazy';
				img.referrerPolicy = 'no-referrer';
				who.appendChild(img);
			}
			who.appendChild(r.author_url ? link(r.author_url, r.author || 'Google user', 'cec-gb-review-author') : el('span', 'cec-gb-review-author', r.author || 'Google user'));
			li.appendChild(who);
			var meta = el('p', 'cec-gb-review-meta');
			if (r.rating) { meta.appendChild(stars(r.rating)); }
			if (r.when) { meta.appendChild(el('span', 'cec-gb-review-when', ' ' + r.when)); }
			li.appendChild(meta);
			if (r.text) {
				var t = el('p', 'cec-gb-review-text', r.text);
				if (r.text.length > 320) {
					t.classList.add('is-short');
					var more = el('button', 'cec-gb-review-more', 'Read more');
					more.type = 'button';
					more.addEventListener('click', function () { t.classList.remove('is-short'); more.remove(); });
					li.appendChild(t);
					li.appendChild(more);
				} else {
					li.appendChild(t);
				}
			}
			var foot = el('p', 'cec-gb-review-links');
			if (r.translated) { foot.appendChild(el('span', '', 'Translated by Google · ')); }
			if (r.url) { foot.appendChild(link(r.url, 'View on Google Maps')); }
			if (r.flag_url) {
				foot.appendChild(document.createTextNode(' · '));
				foot.appendChild(link(r.flag_url, 'Report'));
			}
			li.appendChild(foot);
			list.appendChild(li);
		});
		box.appendChild(list);
	}

	document.addEventListener('cec-guide-open', function (e) {
		var sec = e.detail && e.detail.el ? e.detail.el.querySelector('.cec-gb-reviews') : null;
		if (!sec || loaded[e.detail.venue]) { return; }
		loaded[e.detail.venue] = true;
		var box = sec.querySelector('.cec-gb-reviews-body');
		var mapsUrl = sec.getAttribute('data-maps-url');
		if (!window.fetch) { fallback(box, mapsUrl); return; }
		fetch(sec.getAttribute('data-reviews-url'), { credentials: 'omit', cache: 'no-store' })
			.then(function (r) { return r.json().then(function (j) { return { ok: r.ok, j: j }; }); })
			.then(function (res) {
				if (res.ok && res.j && res.j.maps_url) { render(box, res.j); } else { fallback(box, (res.j && res.j.maps_url) || mapsUrl); }
			})
			.catch(function () { fallback(box, mapsUrl); });
	});
})();
