/* Nahrávání fotek po jedné (obchází limit velikosti požadavku na hostingu). */
(function () {
	var drop = document.getElementById('bp-drop');
	if (!drop) { return; }
	var fi = document.getElementById('bp-fi'), list = document.getElementById('bp-thumbs'),
		prog = document.getElementById('bp-progress'), count = document.getElementById('bp-count'),
		race = drop.dataset.race, nonce = drop.dataset.nonce, max = +drop.dataset.max, queue = [], busy = false, done = 0, failed = [];

	function status() {
		var left = queue.length + (busy ? 1 : 0);
		prog.textContent = left ? 'Nahrávám… hotovo ' + done + ', zbývá ' + left + '.' :
			(done ? 'Nahráno ' + done + ' fotek.' : '') + (failed.length ? ' Nepodařilo se: ' + failed.join(', ') : '');
	}
	function next() {
		if (busy || !queue.length) { status(); return; }
		busy = true; status();
		var f = queue.shift();
		if (f.size > max) { failed.push(f.name + ' (moc velká)'); busy = false; return next(); }
		var fd = new FormData();
		fd.append('action', 'bp_photo_upload'); fd.append('nonce', nonce); fd.append('race', race); fd.append('file', f);
		fetch(ajaxurl, { method: 'POST', body: fd, credentials: 'same-origin' })
			.then(function (r) { return r.json(); })
			.then(function (j) {
				if (j.success) {
					list.insertAdjacentHTML('afterbegin', j.data.html); done++;
					count.textContent = +count.textContent + 1;
				} else { failed.push(f.name + (j.data ? ' (' + j.data + ')' : '')); }
			})
			.catch(function () { failed.push(f.name); })
			.then(function () { busy = false; next(); });
	}
	function add(files) {
		[].slice.call(files).forEach(function (f) { if (/^image\//.test(f.type)) { queue.push(f); } });
		failed = []; next();
	}
	drop.addEventListener('click', function () { fi.click(); });
	drop.addEventListener('keydown', function (e) { if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); fi.click(); } });
	fi.addEventListener('change', function () { add(fi.files); fi.value = ''; });
	['dragenter', 'dragover'].forEach(function (t) { drop.addEventListener(t, function (e) { e.preventDefault(); drop.classList.add('over'); }); });
	['dragleave', 'drop'].forEach(function (t) { drop.addEventListener(t, function (e) { e.preventDefault(); drop.classList.remove('over'); }); });
	drop.addEventListener('drop', function (e) { add(e.dataTransfer.files); });
	window.addEventListener('beforeunload', function (e) { if (queue.length || busy) { e.preventDefault(); e.returnValue = ''; } });

	list.addEventListener('click', function (e) {
		var b = e.target.closest('.bp-del');
		if (!b || !window.confirm('Smazat tuto fotku?')) { return; }
		var li = b.closest('li'), fd = new FormData();
		fd.append('action', 'bp_photo_delete'); fd.append('nonce', nonce); fd.append('id', li.dataset.id);
		fetch(ajaxurl, { method: 'POST', body: fd, credentials: 'same-origin' }).then(function (r) { return r.json(); }).then(function (j) {
			if (j.success) { li.remove(); count.textContent = +count.textContent - 1; } else { window.alert(j.data || 'Nepodařilo se smazat.'); }
		});
	});
})();
