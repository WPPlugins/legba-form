/* Legba Form – admin screens: settings tabs, color pickers, copy, confirm, print, check all. */
(function ($) {
	'use strict';

	var t = window.lgfAdmin || {};

	function copy(text, btn) {
		var done = function () {
			var old = btn.textContent;
			btn.textContent = t.copied || '✓';
			setTimeout(function () { btn.textContent = old; }, 1500);
		};
		if (navigator.clipboard && window.isSecureContext) {
			navigator.clipboard.writeText(text).then(done);
			return;
		}
		var area = document.createElement('textarea');
		area.value = text;
		area.setAttribute('readonly', '');
		area.style.position = 'fixed';
		area.style.opacity = '0';
		document.body.appendChild(area);
		area.select();
		try { document.execCommand('copy'); done(); } catch (e) { /* ignore */ }
		document.body.removeChild(area);
	}

	$(function () {
		// Settings tabs (remembered in the address).
		var $items = $('.lgf-nav__item');
		function show(key) {
			if (!$('#lgf-tab-' + key).length) { return; }
			$items.removeClass('is-active').attr('aria-selected', 'false');
			$items.filter('[data-lgf-tab="' + key + '"]').addClass('is-active').attr('aria-selected', 'true');
			$('.lgf-tab').attr('hidden', true);
			$('#lgf-tab-' + key).removeAttr('hidden');
			var ref = $('input[name="_wp_http_referer"]');
			if (ref.length) { ref.val(ref.val().replace(/#.*$/, '') + '#' + key); }
		}
		$items.on('click', function (e) {
			e.preventDefault();
			var key = $(this).data('lgf-tab');
			show(key);
			if (window.history && history.replaceState) { history.replaceState(null, '', '#' + key); }
		});
		if (window.location.hash) { show(window.location.hash.slice(1)); }

		if ($.fn.wpColorPicker) { $('.lgf-color').wpColorPicker(); }

		$(document).on('click', '[data-lgf-copy]', function (e) {
			e.preventDefault();
			copy($(this).attr('data-lgf-copy'), this);
		});
		$(document).on('click', '[data-lgf-confirm]', function (e) {
			// eslint-disable-next-line no-alert
			if (!window.confirm(t.confirm || 'Delete?')) { e.preventDefault(); }
		});
		$(document).on('click', '[data-lgf-print]', function (e) {
			e.preventDefault();
			window.print();
		});
		$(document).on('change', '.lgf-check-all', function () {
			$(this).closest('table').find('tbody input[type=checkbox]').prop('checked', this.checked);
		});
		// Close the "more" menus when clicking elsewhere.
		$(document).on('click', function (e) {
			$('.lgf-more[open], .lgf-import[open]').each(function () {
				if (!this.contains(e.target)) { this.removeAttribute('open'); }
			});
		});
		// Bulk delete asks first.
		$('.lgf-entries-form').on('submit', function (e) {
			// eslint-disable-next-line no-alert
			if ($(this).find('select[name=do]').val() === 'delete' && !window.confirm(t.confirm || 'Delete?')) { e.preventDefault(); }
		});
	});
}(jQuery));
