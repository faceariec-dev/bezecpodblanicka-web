/* Střídání fotek na úvodu, fotka přes celou obrazovku, živé hledání v pořadí. */
(function () {
	// Hamburger menu na mobilu.
	var head = document.querySelector('header.site'), tog = head && head.querySelector('.menu-toggle');
	if (tog) {
		var setMenu = function (open) { head.classList.toggle('open', open); tog.setAttribute('aria-expanded', open); };
		tog.addEventListener('click', function () { setMenu(!head.classList.contains('open')); });
		document.addEventListener('keydown', function (e) {
			if (e.key === 'Escape' && head.classList.contains('open')) { setMenu(false); tog.focus(); }
		});
		document.addEventListener('click', function (e) { if (!head.contains(e.target)) { setMenu(false); } });
		head.querySelector('nav.main').addEventListener('click', function (e) { if (e.target.closest('a')) { setMenu(false); } });
		window.matchMedia('(min-width: 901px)').addEventListener('change', function (m) { if (m.matches) { setMenu(false); } });
	}

	var reduce = window.matchMedia('(prefers-reduced-motion: reduce)').matches;

	// Pásek sponzorů: loga pomalu jedou dokola (najetím myší se zastaví).
	function sponsorsRun() {
		document.querySelectorAll('.sp-strip ul').forEach(function (ul) {
			var items = [].slice.call(ul.children);
			if (!items.length || ul.classList.contains('run')) { return; }
			var gap = parseFloat(getComputedStyle(ul).columnGap) || 0;
			var vp = document.createElement('div');
			vp.className = 'sp-vp';
			ul.parentNode.insertBefore(vp, ul);
			vp.appendChild(ul);
			var setW = items.reduce(function (w, li) { return w + li.getBoundingClientRect().width + gap; }, 0);
			var reps = Math.max(1, Math.ceil(vp.clientWidth / setW));
			for (var r = 1; r < reps * 2; r++) {
				items.forEach(function (li) {
					var c = li.cloneNode(true);
					c.setAttribute('aria-hidden', 'true');
					c.querySelectorAll('a').forEach(function (a) { a.tabIndex = -1; });
					ul.appendChild(c);
				});
			}
			ul.style.setProperty('--sp-gap', gap + 'px');
			ul.style.setProperty('--sp-dur', Math.round(setW * reps / 30) + 's'); // asi 30 px za sekundu
			ul.classList.add('run');
		});
	}
	if (!reduce) {
		if (document.readyState === 'complete') { sponsorsRun(); } else { window.addEventListener('load', sponsorsRun); }
	}

	// Fotky na pozadí úvodu.
	var slides = [].slice.call(document.querySelectorAll('#slides div')), dots = document.getElementById('dots'), si = 0, timer;
	if (slides.length > 1) {
		function go(i) {
			si = i;
			slides.forEach(function (s, k) { s.classList.toggle('on', k === i); });
			if (dots) { [].forEach.call(dots.children, function (b, k) { b.setAttribute('aria-pressed', k === i); }); }
		}
		if (dots) {
			dots.innerHTML = slides.map(function (_, i) { return '<button type="button" aria-label="Fotka ' + (i + 1) + '" aria-pressed="' + !i + '"></button>'; }).join('');
			dots.addEventListener('click', function (e) {
				var i = [].indexOf.call(dots.children, e.target);
				if (i > -1) { clearInterval(timer); go(i); }
			});
		}
		if (!reduce) { timer = setInterval(function () { go((si + 1) % slides.length); }, 6000); }
	}

	// Galerie.
	var lb = document.getElementById('lb');
	document.querySelectorAll('[data-gallery]').forEach(function (gal) {
		var links = [].slice.call(gal.querySelectorAll('a')), cur = 0, img = lb.querySelector('img'), cap = lb.querySelector('p'), opener;
		function show(i) {
			cur = (i + links.length) % links.length;
			img.src = links[cur].href;
			cap.textContent = (cur + 1) + ' / ' + links.length + (links[cur].dataset.by ? ' · Foto: ' + links[cur].dataset.by : '');
		}
		function close() { lb.hidden = true; document.body.style.overflow = ''; if (opener) { opener.focus(); } }
		gal.addEventListener('click', function (e) {
			var a = e.target.closest('a');
			if (!a) { return; }
			e.preventDefault(); opener = a;
			lb.hidden = false; document.body.style.overflow = 'hidden';
			show(links.indexOf(a)); lb.querySelector('.x').focus();
		});
		lb.querySelector('.x').onclick = close;
		lb.querySelector('.pv').onclick = function () { show(cur - 1); };
		lb.querySelector('.nx').onclick = function () { show(cur + 1); };
		lb.onclick = function (e) { if (e.target === lb) { close(); } };
		document.addEventListener('keydown', function (e) {
			if (lb.hidden) { return; }
			if (e.key === 'Escape') { close(); }
			if (e.key === 'ArrowLeft') { show(cur - 1); }
			if (e.key === 'ArrowRight') { show(cur + 1); }
		});
		var x0 = null;
		lb.addEventListener('touchstart', function (e) { x0 = e.touches[0].clientX; }, { passive: true });
		lb.addEventListener('touchend', function (e) {
			if (x0 === null) { return; }
			var dx = e.changedTouches[0].clientX - x0; x0 = null;
			if (Math.abs(dx) > 50) { show(cur + (dx < 0 ? 1 : -1)); }
		});
	});

	// Pořadí: hledá se už při psaní.
	var form = document.querySelector('[data-standings]');
	if (form && window.BPT && window.fetch) {
		var input = form.querySelector('input'), out = document.getElementById('results'), year = form.dataset.standings, t, last = '';
		function esc(s) { return String(s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); }
		function render(r) {
			if (!r.rows.length) { out.innerHTML = '<p class="muted">Nikoho takového jsme nenašli. Zkuste zadat jen příjmení, diakritiku psát nemusíte.</p>'; return; }
			var h = '<div class="tbl stack"><table><thead><tr>' + r.headers.map(function (x) { return '<th>' + esc(x) + '</th>'; }).join('') + '</tr></thead><tbody>';
			r.rows.forEach(function (row) {
				h += '<tr>' + r.headers.map(function (x) {
					var v = row[x] == null ? '' : row[x];
					return '<td data-l="' + esc(x) + '"' + (v !== '' && /^[\d\s.,]+$/.test(v) ? ' class="n"' : '') + '>' + esc(v) + '</td>';
				}).join('') + '</tr>';
			});
			h += '</tbody></table></div>';
			if (r.total > r.rows.length) { h += '<p class="muted small">Zobrazeno prvních ' + r.rows.length + ' shod. Upřesněte hledání.</p>'; }
			out.innerHTML = h;
		}
		function search() {
			var q = input.value.trim();
			if (q === last) { return; }
			last = q;
			var url = new URL(location.href); url.searchParams.set('hledat', q); history.replaceState(null, '', q ? url : location.pathname);
			if (q.length < 2) { out.innerHTML = ''; return; }
			fetch(BPT.rest + (BPT.rest.indexOf('?') > -1 ? '&' : '?') + 'rok=' + year + '&q=' + encodeURIComponent(q))
				.then(function (r) { return r.json(); })
				.then(function (r) { if (input.value.trim() === q) { render(r); } });
		}
		input.addEventListener('input', function () { clearTimeout(t); t = setTimeout(search, 250); });
		form.addEventListener('submit', function (e) { e.preventDefault(); clearTimeout(t); last = null; search(); });
	}
})();
