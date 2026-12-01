/* Výsledky do pořadí: načtení, sloupce, kontrola, uložení. */
(function () {
	'use strict';
	var C = window.bpRes;
	if (!C || !+C.zavod) { return; }
	var $ = function (s, el) { return (el || document).querySelector(s); };
	var tables = [], records = [], trate = {};

	function msg(t, bad) {
		var el = $('#bp-res-msg');
		el.textContent = t || '';
		el.className = 'bp-res-msg' + (bad ? ' bp-err' : '');
	}
	function esc(s) {
		return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) {
			return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
		});
	}
	function post(action, data) {
		var fd = new FormData();
		fd.append('action', action); fd.append('nonce', C.nonce); fd.append('zavod', C.zavod);
		Object.keys(data).forEach(function (k) { fd.append(k, data[k]); });
		return fetch(C.ajax, { method: 'POST', body: fd, credentials: 'same-origin' })
			.then(function (r) { return r.json(); })
			.then(function (j) { if (!j.success) { throw new Error(j.data || 'Chyba serveru'); } return j.data; });
	}

	/* ---------- 1. Zdroje ---------- */

	function load(src, value) {
		msg('Načítám…');
		return post('bp_res_source', { src: src, value: value }).then(function (d) {
			if (d.pdf) { return pdfFromBase64(d.pdf); }
			addTables(d.tables);
		}).catch(function (e) { msg(e.message, true); });
	}

	function addTables(list) {
		list.forEach(function (t) { tables.push(t); });
		var n = list.filter(function (t) { return t.pouzit; }).length;
		msg('Načteno: ' + list.length + ' ' + (list.length === 1 ? 'tabulka' : 'tabulek') + (n ? ', s výsledky ' + n : '') + '. Můžete přidat další (třeba jinou trať).');
		renderTables();
	}

	/* PDF: text se vytáhne v prohlížeči, řádky se poskládají podle výšky na stránce. */
	function pdfFromBase64(b64) {
		var raw = atob(b64), bytes = new Uint8Array(raw.length);
		for (var i = 0; i < raw.length; i++) { bytes[i] = raw.charCodeAt(i); }
		return pdfText(bytes);
	}
	function pdfText(bytes) {
		if (!window.pdfjsLib) { msg('Čtečka PDF se nenačetla (zkontrolujte připojení).', true); return; }
		pdfjsLib.GlobalWorkerOptions.workerSrc = C.worker;
		msg('Čtu PDF…');
		return pdfjsLib.getDocument({ data: bytes }).promise.then(function (pdf) {
			var pages = [];
			for (var p = 1; p <= pdf.numPages; p++) { pages.push(pdf.getPage(p).then(function (pg) { return pg.getTextContent(); })); }
			return Promise.all(pages);
		}).then(function (contents) {
			var lines = [];
			contents.forEach(function (c) {
				var items = c.items.filter(function (it) { return it.str && it.str.trim(); }).map(function (it) {
					return { s: it.str, x: it.transform[4], y: it.transform[5], w: it.width || 0 };
				});
				items.sort(function (a, b) { return Math.abs(b.y - a.y) > 2 ? b.y - a.y : a.x - b.x; });
				var cur = null;
				items.forEach(function (it) {
					if (!cur || Math.abs(cur.y - it.y) > 2) { cur = { y: it.y, parts: [], end: -1 }; lines.push(cur); }
					cur.parts.push((cur.end >= 0 && it.x - cur.end < 1 ? '' : ' ') + it.s);
					cur.end = it.x + it.w;
				});
			});
			var text = lines.map(function (l) { return l.parts.join('').trim(); }).join('\n');
			if (text.replace(/\s/g, '').length < 50) { throw new Error('V PDF není text (je to sken). Výsledky přepište do Excelu a vložte.'); }
			return post('bp_res_source', { src: 'text', value: text }).then(function (d) { addTables(d.tables); });
		}).catch(function (e) { msg(e.message, true); });
	}

	document.addEventListener('click', function (e) {
		var b = e.target.closest('[data-src]');
		if (b) { load(b.dataset.src, b.dataset.value); }
	});
	$('#bp-res-url-go').addEventListener('click', function () { var v = $('#bp-res-url').value.trim(); if (v) { load('url', v); } });
	$('#bp-res-text-go').addEventListener('click', function () { var v = $('#bp-res-text').value; if (v.trim()) { load('text', v); } });
	$('#bp-res-pdf').addEventListener('change', function () {
		var f = this.files[0];
		if (!f) { return; }
		f.arrayBuffer().then(function (buf) { pdfText(new Uint8Array(buf)); });
	});

	/* ---------- 2. Tabulky a sloupce ---------- */

	function roleSelect(ti, ci, val) {
		var h = '<select data-t="' + ti + '" data-c="' + ci + '" class="bp-role">';
		Object.keys(C.roles).forEach(function (k) { h += '<option value="' + k + '"' + (k === (val || '') ? ' selected' : '') + '>' + esc(C.roles[k]) + '</option>'; });
		return h + '</select>';
	}
	function renderTables() {
		var box = $('#bp-res-tables'), list = $('#bp-res-tables-list'), h = '';
		box.hidden = !tables.length;
		tables.forEach(function (t, ti) {
			var ncols = 0;
			t.radky.forEach(function (r) { ncols = Math.max(ncols, r.length); });
			var head = t.hlavicka >= 0 ? t.radky[t.hlavicka] : [];
			var sample = t.radky.slice(t.hlavicka + 1, t.hlavicka + 6);
			h += '<div class="bp-res-table' + (t.pouzit ? '' : ' bp-dim') + '"><p><label><input type="checkbox" class="bp-use" data-t="' + ti + '"' + (t.pouzit ? ' checked' : '') + '> <strong>' + esc(t.nazev) + '</strong></label> <span class="description">' + (t.radky.length - t.hlavicka - 1) + ' řádků</span> &nbsp; <label>Trať: <input type="text" class="bp-trat" data-t="' + ti + '" value="' + esc(t.trat != null ? t.trat : t.nazev) + '"></label> <button type="button" class="button-link bp-res-drop" data-t="' + ti + '">odebrat</button></p>';
			h += '<div class="bp-res-scroll"><table class="widefat"><thead><tr>';
			for (var c = 0; c < ncols; c++) { h += '<th>' + roleSelect(ti, c, t.sloupce[c]) + (head[c] ? '<br><span class="description">' + esc(head[c]) + '</span>' : '') + '</th>'; }
			h += '</tr></thead><tbody>';
			sample.forEach(function (r) {
				h += '<tr>';
				for (var c = 0; c < ncols; c++) { h += '<td>' + esc(r[c]) + '</td>'; }
				h += '</tr>';
			});
			h += '</tbody></table></div></div>';
		});
		list.innerHTML = h;
	}
	$('#bp-res-tables-list').addEventListener('change', function (e) {
		var t = e.target, ti = +t.dataset.t;
		if (t.classList.contains('bp-role')) { tables[ti].sloupce[t.dataset.c] = t.value; }
		if (t.classList.contains('bp-use')) { tables[ti].pouzit = t.checked; t.closest('.bp-res-table').classList.toggle('bp-dim', !t.checked); }
		if (t.classList.contains('bp-trat')) { tables[ti].trat = t.value; }
	});
	$('#bp-res-tables-list').addEventListener('click', function (e) {
		var b = e.target.closest(".bp-res-drop");
		if (b) { tables.splice(+b.dataset.t, 1); renderTables(); }
	});
	$('#bp-res-prepare').addEventListener('click', function () {
		var use = tables.filter(function (t) { return t.pouzit; }).map(function (t) {
			return { nazev: t.nazev, trat: t.trat != null ? t.trat : t.nazev, radky: t.radky, hlavicka: t.hlavicka, sloupce: t.sloupce };
		});
		if (!use.length) { msg('Zaškrtněte aspoň jednu tabulku.', true); return; }
		if (use.length === 1) { use[0].trat = use[0].trat || ''; }
		msg('Řadím běžce do kategorií…');
		post('bp_res_prepare', { tables: JSON.stringify(use) }).then(function (d) {
			msg('');
			records = d.records; trate = d.trate || {};
			renderReview();
			$('#bp-res-review').scrollIntoView({ behavior: 'smooth' });
		}).catch(function (e) { msg(e.message, true); });
	});

	/* ---------- 3. Kontrola ---------- */

	function needsCheck(r) { return !r.vyrazen && (r.kontrola || (!r.kat && !r.mimo)); }

	function courses() {
		var seen = {};
		records.forEach(function (r) { seen[r.trat] = (seen[r.trat] || 0) + 1; });
		return seen;
	}
	var NONE = '-';
	function renderCourses() {
		var all = courses(), names = Object.keys(all), box = $('#bp-res-courses');
		var per = {};
		records.forEach(function (r) { if (r.kat && !r.vyrazen) { var k = r.kat + '\u0000' + r.trat; per[k] = (per[k] || 0) + 1; } });
		var h = '<p><strong>Která kategorie se počítá na které trati</strong> <span class="description">(číslo = kolik běžců kategorie tu trať běželo; kdo běžel trať, která se pro jeho kategorii nepočítá, body nedostane)</span></p>';
		h += '<div class="bp-res-scroll"><table class="widefat bp-res-cmap"><thead><tr><th>Trať</th>';
		C.kat.forEach(function (k) { h += '<th>' + esc(k.kod) + '</th>'; });
		h += '</tr></thead><tbody>';
		names.concat([NONE]).forEach(function (n) {
			h += '<tr><th>' + (n === NONE ? '<em>nepočítá se</em>' : esc(n || '(bez názvu)') + ' <span class="description">(' + all[n] + ')</span>') + '</th>';
			C.kat.forEach(function (k, ki) {
				var c = n === NONE ? '' : (per[k.kod + '\u0000' + n] || '');
				h += '<td><label><input type="radio" name="bp-cm-' + ki + '" data-kat="' + esc(k.kod) + '" value="' + esc(n) + '"' + (trate[k.kod] === n ? ' checked' : '') + '> ' + c + '</label></td>';
			});
			h += '</tr>';
		});
		box.innerHTML = h + '</tbody></table></div>';
	}
	$('#bp-res-courses').addEventListener('change', function (e) {
		if (e.target.dataset.kat) { trate[e.target.dataset.kat] = e.target.value; renderReview(); }
	});

	function offCourse(r) { return r.kat && trate[r.kat] != null && trate[r.kat] !== r.trat; }

	function katSelect(i, val) {
		var h = '<select data-f="kat" data-i="' + i + '"><option value="">—</option>';
		C.kat.forEach(function (k) { h += '<option value="' + esc(k.kod) + '"' + (k.kod === val ? ' selected' : '') + ' title="' + esc(k.popis) + '">' + esc(k.kod) + '</option>'; });
		return h + '</select>';
	}
	function runnerCell(i, r) {
		if (r.kandidati && r.kandidati.length) {
			var h = '<select data-f="bezec_id" data-i="' + i + '"><option value="0">nový běžec</option>';
			r.kandidati.forEach(function (c) {
				h += '<option value="' + c.id + '"' + (+c.id === +r.bezec_id ? ' selected' : '') + '>' + esc(c.prijmeni + ' ' + c.jmeno + (+c.rok ? ', ' + c.rok : '') + (c.oddil ? ', ' + c.oddil : '')) + '</option>';
			});
			return h + '</select>';
		}
		return r.bezec_id ? '<span title="Už známý běžec z jiného závodu">✓ známý</span>' : '<span class="description">nový</span>';
	}
	function rowHtml(r, i) {
		var bad = needsCheck(r);
		return '<tr data-i="' + i + '" class="' + (bad ? 'bp-check' : '') + (r.vyrazen ? ' bp-dim' : '') + '">' +
			'<td>' + esc(r.trat) + '</td><td>' + esc(r.poradi) + '</td>' +
			'<td><input data-f="prijmeni" data-i="' + i + '" value="' + esc(r.prijmeni) + '"></td>' +
			'<td><input data-f="jmeno" data-i="' + i + '" value="' + esc(r.jmeno) + '"></td>' +
			'<td><input data-f="rok" data-i="' + i + '" value="' + (r.rok || '') + '" size="4" inputmode="numeric"' + (r.rok_odkud ? ' title="Ročník ' + esc(r.rok_odkud) + '"' : '') + '>' + (r.rok_odkud ? '*' : '') + '</td>' +
			'<td><select data-f="pohlavi" data-i="' + i + '"><option value=""></option><option' + (r.pohlavi === 'M' ? ' selected' : '') + '>M</option><option value="Z"' + (r.pohlavi === 'Z' ? ' selected' : '') + '>Ž</option></select></td>' +
			'<td>' + esc(r.kategorie) + '</td>' +
			'<td>' + katSelect(i, r.kat) + (r.kat_zdroj === 'poradatel' ? ' <span class="description" title="Podle kategorie pořadatele">(kat.)</span>' : '') + '</td>' +
			'<td>' + runnerCell(i, r) + '</td>' +
			'<td><input type="checkbox" data-f="vyrazen" data-i="' + i + '"' + (r.vyrazen ? ' checked' : '') + '></td>' +
			'<td class="bp-note">' + esc(r.kontrola) + (r.mimo ? '<span class="description">' + esc(r.mimo) + '</span>' : '') + (offCourse(r) ? '<span class="description">kategorie se na této trati nepočítá</span>' : '') + '</td></tr>';
	}
	function renderReview() {
		$('#bp-res-review').hidden = !records.length;
		renderCourses();
		var only = $('#bp-res-only').checked, h = '', bad = 0;
		records.forEach(function (r, i) {
			if (needsCheck(r)) { bad++; }
			if (!only || needsCheck(r)) { h += rowHtml(r, i); }
		});
		$('#bp-res-review .bp-res-grid tbody').innerHTML = h || '<tr><td colspan="11">Vše je v pořádku, nic ke kontrole.</td></tr>';
		$('#bp-res-count').textContent = 'Celkem ' + records.length + ' běžců, ke kontrole ' + bad + '.';
	}
	$('#bp-res-only').addEventListener('change', renderReview);

	var tbody = $('#bp-res-review .bp-res-grid tbody');
	tbody.addEventListener('change', function (e) {
		var t = e.target, i = +t.dataset.i, f = t.dataset.f, r = records[i];
		if (!f || !r) { return; }
		if (f === 'vyrazen') { r.vyrazen = t.checked ? 1 : 0; renderReview(); return; }
		if (f === 'kat') { r.kat = t.value; r.kat_rucne = t.value ? 1 : 0; r.kontrola = ''; t.closest('tr').classList.toggle('bp-check', !t.value); updateCount(); return; }
		if (f === 'bezec_id') { r.bezec_id = +t.value; }
		else { r[f] = f === 'rok' ? (+t.value || 0) : t.value; }
		if (f === 'rok' || f === 'pohlavi' || f === 'prijmeni' || f === 'jmeno') { r.kat_rucne = 0; r.rok_odkud = ''; if (f !== 'pohlavi' && f !== 'rok') { r.bezec_id = 0; } }
		// Znovu zařadit tento řádek.
		post('bp_res_recheck', { records: JSON.stringify([r]) }).then(function (d) {
			records[i] = d.records[0];
			var tr = tbody.querySelector('tr[data-i="' + i + '"]');
			if (tr) { tr.outerHTML = rowHtml(records[i], i); }
			updateCount();
		}).catch(function (er) { $('#bp-res-save-msg').textContent = er.message; });
	});
	function updateCount() {
		var bad = records.filter(needsCheck).length;
		$('#bp-res-count').textContent = 'Celkem ' + records.length + ' běžců, ke kontrole ' + bad + '.';
	}

	$('#bp-res-save').addEventListener('click', function () {
		var b = this, out = $('#bp-res-save-msg'), bad = records.filter(needsCheck).length;
		if (bad && !window.confirm('Ke kontrole zbývá ' + bad + ' řádků. Kdo nemá kategorii, body nedostane, dokud ho neopravíte. Uložit i tak?')) { return; }
		b.disabled = true; out.textContent = 'Ukládám…';
		var clean = records.map(function (r) {
			return { poradi: r.poradi, prijmeni: r.prijmeni, jmeno: r.jmeno, rok: r.rok, pohlavi: r.pohlavi, kategorie: r.kategorie, oddil: r.oddil, cas: r.cas, trat: r.trat, kat: r.kat, kat_rucne: r.kat_rucne || 0, bezec_id: r.bezec_id, vyrazen: r.vyrazen };
		});
		post('bp_res_save', { records: JSON.stringify(clean), trate: JSON.stringify(trate) }).then(function (d) {
			out.innerHTML = esc(d.msg) + ' <a href="' + esc(C.back) + '">Zpět na přehled</a>';
			b.disabled = false;
		}).catch(function (e) { out.textContent = e.message; b.disabled = false; });
	});

	// Už uložené výsledky rovnou ke kontrole.
	try {
		var saved = JSON.parse($('#bp-res-saved').textContent);
		if (saved && saved.records) { records = saved.records; trate = saved.trate || {}; renderReview(); }
	} catch (e) { /* nic */ }
})();
