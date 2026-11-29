/* Atelier de Medios · Herramientas: importar la estructura de carpetas por tandas. */
(function ($) {
	'use strict';
	if (typeof CDMT === 'undefined') { return; }
	var T = CDMT.i18n, data = null, BATCH = 300;

	function fmt(str) {
		var a = Array.prototype.slice.call(arguments, 1), i = 0;
		return String(str).replace(/%(\d)\$d|%d/g, function (m, n) { return a[n ? n - 1 : i++]; });
	}
	function post(step, items, extra) {
		return $.post(CDMT.ajaxUrl, $.extend({ action: 'cdm_tools_import', nonce: CDMT.nonce, step: step, items: JSON.stringify(items) }, extra || {}));
	}
	function show(msg, bad) { $('#cdm-t-out').text(msg).toggleClass('is-error', !!bad).show(); }

	// Archivos huérfanos: entradas de la biblioteca cuyo archivo ya no existe.
	$('#cdm-t-scan').on('click', function () {
		var $b = $(this).prop('disabled', true), $o = $('#cdm-t-scan-out').removeClass('is-error').empty().show(), found = [], seen = 0;
		function step(offset) {
			$.post(CDMT.ajaxUrl, { action: 'cdm_tools_orphans', nonce: CDMT.nonce, offset: offset }).done(function (r) {
				if (!r || !r.success) { $o.addClass('is-error').text(T.error); $b.prop('disabled', false); return; }
				found = found.concat(r.data.missing); seen += 300;
				if (r.data.next) { $o.text(fmt(T.scanning, Math.min(seen, r.data.total), r.data.total)); step(r.data.next); return; }
				$b.prop('disabled', false);
				if (!found.length) { $o.text(T.none); return; }
				$o.empty().append($('<p>').text(fmt(T.foundN, found.length)));
				var $ul = $('<ul style="max-height:240px;overflow:auto;margin:0">').appendTo($o);
				found.slice(0, 200).forEach(function (f) {
					var $li = $('<li>').appendTo($ul);
					$('<a>').attr('href', f.url).text((f.title || '#' + f.id) + ' — ' + f.file).appendTo($li);
				});
			}).fail(function () { $o.addClass('is-error').text(T.error); $b.prop('disabled', false); });
		}
		step(0);
	});

	$('#cdm-t-file').on('change', function () {
		data = null;
		$('#cdm-t-go').prop('disabled', true);
		var f = this.files && this.files[0];
		if (!f) { return; }
		var r = new FileReader();
		r.onload = function () {
			try {
				var j = JSON.parse(r.result);
				if (!j || j.format !== 'atelier-de-medios-structure' || !$.isArray(j.folders)) { throw new Error('x'); }
				data = j;
				$('#cdm-t-go').prop('disabled', false);
				show(fmt('%d / %d', j.folders.length, (j.files || []).length) + ' (carpetas / archivos)');
			} catch (e) { show(T.badFile, true); }
		};
		r.readAsText(f);
	});

	$('#cdm-t-go').on('click', function () {
		if (!data) { return; }
		var $b = $(this).prop('disabled', true), created = 0, matched = 0, missing = 0;
		var keep = $('#cdm-t-order').is(':checked') ? 1 : 0;
		var folders = data.folders, files = data.files || [], total = folders.length + files.length, done = 0;
		var chain = $.Deferred().resolve();
		show(T.reading);

		for (var i = 0; i < folders.length; i += BATCH) {
			(function (chunk) {
				chain = chain.then(function () {
					return post('folders', chunk, { cats: JSON.stringify(data.categories || []), keep_order: keep }).then(function (r) {
						if (!r.success) { return $.Deferred().reject(r); }
						created += r.data.created; done += chunk.length;
						show(fmt(T.progress, done, total));
					});
				});
			})(folders.slice(i, i + BATCH));
		}
		for (var k = 0; k < files.length; k += BATCH) {
			(function (chunk) {
				chain = chain.then(function () {
					return post('files', chunk).then(function (r) {
						if (!r.success) { return $.Deferred().reject(r); }
						matched += r.data.matched; missing += r.data.missing; done += chunk.length;
						show(fmt(T.progress, done, total));
					});
				});
			})(files.slice(k, k + BATCH));
		}
		chain.done(function () { show(fmt(T.done, created, matched, missing)); })
			.fail(function (r) { show((r && r.data && r.data.message) || (r && r.responseJSON && r.responseJSON.data && r.responseJSON.data.message) || T.error, true); })
			.always(function () { $b.prop('disabled', false); });
	});
})(jQuery);
