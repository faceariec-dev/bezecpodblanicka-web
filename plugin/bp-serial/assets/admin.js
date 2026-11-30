/* Výběr souborů z knihovny médií a kopie z minulého ročníku. */
(function ($) {
	$(document).on('click', '.bp-file-pick', function (e) {
		e.preventDefault();
		var box = $(this).closest('.bp-file'), multi = box.data('multiple') == 1;
		var frame = wp.media({ title: 'Vyberte soubor', button: { text: 'Použít' }, multiple: multi ? 'add' : false });
		frame.on('select', function () {
			var files = frame.state().get('selection').toJSON();
			var input = box.find('input[type=hidden]'), list = box.find('.bp-file-list');
			var ids = multi && input.val() ? input.val().split(',') : [];
			if (!multi) { list.empty(); }
			files.forEach(function (f) {
				if (ids.indexOf(String(f.id)) === -1) { ids.push(String(f.id)); }
				list.append($('<a target="_blank">').attr('href', f.url).text(f.filename)).append(' ');
			});
			input.val(multi ? ids.join(',') : (files[0] ? files[0].id : ''));
			box.find('.bp-file-clear').prop('hidden', false);
		});
		frame.open();
	});
	$(document).on('click', '.bp-file-clear', function (e) {
		e.preventDefault();
		var box = $(this).closest('.bp-file');
		box.find('input[type=hidden]').val('');
		box.find('.bp-file-list').empty();
		$(this).prop('hidden', true);
	});
	$(document).on('click', '#bp-copy-go', function () {
		var url = $('#bp-copy-from').val();
		if (url) { window.location.href = url; }
	});
	// Bodovaný nemá smysl u vyhodnocení.
	function typ() {
		var ev = $('#bp-typ').val() === 'vyhodnoceni';
		$('#bp-bodovany, #bp-trate, #bp-kategorie_trate').closest('.bp-field').toggle(!ev);
	}
	$(document).on('change', '#bp-typ', typ);
	$(typ);
})(jQuery);
