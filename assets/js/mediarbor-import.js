/**
 * Importación desde FileBird (pestaña de Mediarbor).
 */
(function ($) {
	var C = window.MDARBI, T = C.i18n, $root = $('.cdm-import');
	function call(action, data) { return $.post(C.ajaxUrl, $.extend({ action: action, nonce: C.nonce }, data || {})); }
	function msg(r) { return (r && r.data && r.data.message) || T.error; }
	$('#cdm-scan').on('click', function () {
		var $out = $('#cdm-scan-result').prop('hidden', false).text('…');
		call('mdarb_import_scan').done(function (r) {
			if (!r.success) { $out.text(msg(r)); return; }
			if (!r.data.found) { $out.text(T.none); $('#cdm-run-box').prop('hidden', true); return; }
			$out.text(r.data.folders + ' ' + T.foldersAnd + ' ' + r.data.files + ' ' + T.found);
			$('#cdm-run-box').prop('hidden', !(r.data.folders > 0));
			$root.data('total', r.data.files);
		}).fail(function (x) { $out.text(msg(x.responseJSON)); });
	});
	$('#cdm-run').on('click', function () {
		var $btn = $(this).prop('disabled', true), overwrite = $('#cdm-overwrite').is(':checked') ? 1 : 0;
		var $t = $('#cdm-progress-txt'), $f = $('#cdm-bar-fill');
		$('#cdm-progress').prop('hidden', false);
		var acc = { assigned: 0, skipped: 0, missing: 0 }, info = {};
		function fail(x) { $t.text(msg(x && x.responseJSON ? x.responseJSON : x)); $btn.prop('disabled', false); }
		$t.text(T.creating);
		call('mdarb_import_run', { step: 'folders' }).done(function (r) {
			if (!r.success) { return fail(r); }
			info = r.data;
			var total = Math.max(info.total, 1);
			(function next(offset) {
				call('mdarb_import_run', { step: 'files', offset: offset, overwrite: overwrite }).done(function (s) {
					if (!s.success) { return fail(s); }
					acc.assigned += s.data.assigned; acc.skipped += s.data.skipped; acc.missing += s.data.missing;
					$f.css('width', Math.min(100, Math.round(s.data.next / total * 100)) + '%');
					$t.text(s.data.next + ' / ' + info.total);
					if (!s.data.done) { return next(s.data.next); }
					$f.css('width', '100%');
					var line = ' ' + info.created + ' ' + T.created + ', ' + info.reused + ' ' + T.reused + '; ' + acc.assigned + ' ' + T.assigned + ', ' + acc.skipped + ' ' + T.respected + (info.failed ? ', ' + info.failed + ' ' + T.errors : '') + '. ';
					$('#cdm-import-end').prop('hidden', false).empty()
						.append($('<strong>').text(T.complete)).append(document.createTextNode(line))
						.append($('<a>').attr('href', C.libUrl).text(T.view));
					$btn.prop('disabled', false);
				}).fail(fail);
			})(0);
		}).fail(fail);
	});
})(jQuery);
