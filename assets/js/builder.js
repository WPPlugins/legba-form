/* Legba Form – visual form builder (vanilla JS, no build step).
 * State lives in `S.form`; the canvas, panel and tabs are redrawn from it. The server
 * cleans everything again when saving (Forms::clean). */
(function () {
	'use strict';

	var B = window.lgfBuilder;
	var root = document.getElementById('lgf-builder');
	if (!B || !root) { return; }
	var t = B.i18n;
	var TYPES = {};
	B.types.forEach(function (ty) { TYPES[ty.type] = ty; });

	var S = {
		form: JSON.parse(JSON.stringify(B.form)),
		selected: null,
		tab: 'build',
		panelTab: 'general',
		section: Object.keys(B.settings)[0],
		openNotif: 0,
		dirty: false,
		saving: false,
		past: [],
		future: [],
		ui: {}
	};

	/* ---------- Helpers ---------- */

	function esc(s) {
		return String(s === undefined || s === null ? '' : s).replace(/[&<>"']/g, function (c) {
			return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
		});
	}
	function $(sel, ctx) { return (ctx || document).querySelector(sel); }
	function $$(sel, ctx) { return Array.prototype.slice.call((ctx || document).querySelectorAll(sel)); }
	function uid() { return 'f' + Math.random().toString(36).slice(2, 10); }
	function icon(name) { return '<span class="dashicons dashicons-' + esc(name) + '" aria-hidden="true"></span>'; }
	function clone(o) { return JSON.parse(JSON.stringify(o)); }
	function isInput(type) { return TYPES[type] ? !!TYPES[type].input : true; }
	function hasOptions(type) { return TYPES[type] ? !!TYPES[type].options : false; }
	function fieldIndex(id) { for (var i = 0; i < S.form.fields.length; i++) { if (S.form.fields[i].id === id) { return i; } } return -1; }
	function field(id) { var i = fieldIndex(id); return i > -1 ? S.form.fields[i] : null; }
	function get(obj, path) { return path.split('.').reduce(function (o, k) { return o && o[k] !== undefined ? o[k] : undefined; }, obj); }
	function set(obj, path, v) {
		var keys = path.split('.'), last = keys.pop();
		var o = keys.reduce(function (acc, k) { if (typeof acc[k] !== 'object' || acc[k] === null) { acc[k] = {}; } return acc[k]; }, obj);
		o[last] = v;
	}
	function slug(label) {
		var s = String(label || '').normalize ? String(label || '').normalize('NFD').replace(/[̀-ͯ]/g, '') : String(label || '');
		return s.toLowerCase().replace(/\s+/g, '_').replace(/[^a-z0-9_\-]/g, '').slice(0, 40);
	}
	function uniqueKey(base, selfId) {
		base = base || 'field';
		var used = {};
		S.form.fields.forEach(function (f) { if (f.id !== selfId && f.key) { used[f.key] = true; } });
		var key = base, n = 2;
		while (used[key]) { key = base + '_' + n++; }
		return key;
	}
	function safeHtml(html) {
		var tpl = document.createElement('template');
		tpl.innerHTML = String(html || '');
		$$('script,style,iframe,object,embed,form', tpl.content).forEach(function (n) { n.remove(); });
		$$('*', tpl.content).forEach(function (n) {
			Array.prototype.slice.call(n.attributes).forEach(function (a) {
				if (/^on/i.test(a.name) || /^\s*javascript:/i.test(a.value)) { n.removeAttribute(a.name); }
			});
		});
		return tpl.innerHTML;
	}
	function choicesOf(extra) {
		var c = extra && extra.choices ? extra.choices : {};
		return Array.isArray(c) ? c.map(function (x) { return [x.value, x.label]; }) : Object.keys(c).map(function (k) { return [k, c[k]]; });
	}
	function inputFields(exceptId) {
		return S.form.fields.filter(function (f) { return isInput(f.type) && f.id !== exceptId && f.type !== 'file'; });
	}
	function toast(msg, kind, html) {
		var el = $('.lgfb-toast');
		el.className = 'lgfb-toast is-' + (kind || 'ok') + ' is-on';
		el[html ? 'innerHTML' : 'textContent'] = msg;
		clearTimeout(toast.timer);
		toast.timer = setTimeout(function () { el.classList.remove('is-on'); }, kind === 'error' ? 6000 : 2600);
	}

	/* ---------- History ---------- */

	var commitTimer = null;
	function snapshot() { return JSON.stringify({ form: S.form, selected: S.selected }); }
	var lastSnap = snapshot();
	function commit(now) {
		S.dirty = true;
		updateStatus();
		clearTimeout(commitTimer);
		var push = function () {
			var snap = snapshot();
			if (snap === lastSnap) { return; }
			S.past.push(lastSnap);
			if (S.past.length > 80) { S.past.shift(); }
			S.future = [];
			lastSnap = snap;
			updateHistoryButtons();
		};
		if (now) { push(); } else { commitTimer = setTimeout(push, 500); }
	}
	function restore(snap) {
		var o = JSON.parse(snap);
		S.form = o.form;
		S.selected = o.selected && field(o.selected) ? o.selected : null;
		lastSnap = snap;
		S.dirty = true;
		renderAll();
	}
	function undo() {
		clearTimeout(commitTimer);
		var cur = snapshot();
		if (cur !== lastSnap) { S.past.push(lastSnap); lastSnap = cur; }
		if (!S.past.length) { return; }
		S.future.push(lastSnap);
		restore(S.past.pop());
	}
	function redo() {
		if (!S.future.length) { return; }
		S.past.push(lastSnap);
		restore(S.future.pop());
	}
	function updateHistoryButtons() {
		var u = $('[data-act=undo]'), r = $('[data-act=redo]');
		if (u) { u.disabled = !S.past.length && snapshot() === lastSnap; }
		if (r) { r.disabled = !S.future.length; }
	}

	/* ---------- Field operations ---------- */

	function newField(type) {
		var ty = TYPES[type];
		var f = {
			id: uid(), type: type, key: '', label: ty ? ty.label : type, placeholder: '', help: '', required: false,
			'default': '', width: 'full', css: '', hide_label: false, error: '', admin_label: '',
			logic: { enabled: false, action: 'show', match: 'all', rules: [] }, _autokey: true
		};
		var d = B.defaults[type];
		if (d) { Object.keys(d).forEach(function (k) { f[k] = clone(d[k]); }); }
		if (isInput(type)) { f.key = uniqueKey(slug(f.label) || type, f.id); }
		return f;
	}
	function addField(type, index) {
		var f = newField(type);
		if (index === undefined || index < 0) {
			var sel = fieldIndex(S.selected);
			index = sel > -1 ? sel + 1 : S.form.fields.length;
		}
		S.form.fields.splice(index, 0, f);
		S.selected = f.id;
		S.panelTab = 'general';
		commit(true);
		renderCanvas();
		renderPanel();
		var el = $('.lgfb-item[data-id="' + f.id + '"]');
		if (el) { el.scrollIntoView({ behavior: 'smooth', block: 'nearest' }); el.classList.add('is-new'); }
	}
	function duplicate(id) {
		var i = fieldIndex(id);
		if (i < 0) { return; }
		var f = clone(S.form.fields[i]);
		f.id = uid();
		if (f.key) { f.key = uniqueKey(f.key, f.id); }
		S.form.fields.splice(i + 1, 0, f);
		S.selected = f.id;
		commit(true);
		renderCanvas();
		renderPanel();
	}
	function removeField(id) {
		var i = fieldIndex(id);
		if (i < 0) { return; }
		S.form.fields.splice(i, 1);
		S.selected = S.form.fields[i] ? S.form.fields[i].id : (S.form.fields[i - 1] ? S.form.fields[i - 1].id : null);
		commit(true);
		renderCanvas();
		renderPanel();
	}
	function move(id, delta) {
		var i = fieldIndex(id), j = i + delta;
		if (i < 0 || j < 0 || j >= S.form.fields.length) { return; }
		var f = S.form.fields.splice(i, 1)[0];
		S.form.fields.splice(j, 0, f);
		commit(true);
		renderCanvas();
		var el = $('.lgfb-item[data-id="' + id + '"] [data-act="' + (delta < 0 ? 'up' : 'down') + '"]');
		if (el) { el.focus(); }
	}
	function moveTo(id, index) {
		var i = fieldIndex(id);
		if (i < 0) { return; }
		var f = S.form.fields.splice(i, 1)[0];
		if (index > i) { index--; }
		S.form.fields.splice(index, 0, f);
		commit(true);
		renderCanvas();
	}

	/* ---------- Field preview ---------- */

	function label(f) {
		return '<label class="lgf-label' + (f.hide_label ? ' lgfb-faded' : '') + '">' + esc(f.label) + (f.required ? '<span class="lgf-req">*</span>' : '') + '</label>';
	}
	function sub(parts) {
		return '<div class="lgf-subfields lgf-cols-' + parts.length + '">' + parts.map(function (p) {
			return '<span class="lgf-sub' + (p[1] ? ' lgf-w-half' : '') + '"><input type="text" tabindex="-1"><span class="lgf-sub__label">' + esc(p[0]) + '</span></span>';
		}).join('') + '</div>';
	}
	function preview(f) {
		var hook = window.lgfBuilderPreview && window.lgfBuilderPreview[f.type];
		if (typeof hook === 'function') { return hook(f, { esc: esc, label: label }); }
		var ph = esc(f.placeholder || ''), html = '', opts = f.options || [];
		switch (f.type) {
			case 'heading':
				var lv = /^h[2-4]$/.test(f.level) ? f.level : 'h3';
				return '<' + lv + ' class="lgf-heading">' + esc(f.label) + '</' + lv + '>' + (f.content ? '<p class="lgf-heading__sub">' + esc(f.content) + '</p>' : '');
			case 'html':
				return '<div class="lgfb-html">' + safeHtml(f.content || '') + '</div>';
			case 'divider':
				return '<hr class="lgf-divider">';
			case 'page':
				return '<div class="lgfb-page"><span>' + icon('media-default') + esc(t.step) + ' · ' + esc(f.label || '') + '</span></div>';
			case 'hidden':
				return '<div class="lgfb-hidden">' + icon('hidden') + '<span><strong>' + esc(f.label || f.key) + '</strong> ' + esc(t.hiddenField) + (f['default'] ? ' = <code>' + esc(f['default']) + '</code>' : '') + '</span></div>';
			case 'textarea':
				html = '<textarea rows="' + esc(Math.min(f.rows || 4, 8)) + '" placeholder="' + ph + '" tabindex="-1"></textarea>';
				break;
			case 'select':
				html = '<div class="lgf-select"><select tabindex="-1"' + (f.multiple ? ' multiple' : '') + '>' + (f.multiple ? '' : '<option>' + esc(f.placeholder || t.choose) + '</option>') + opts.map(function (o) { return '<option' + (o.selected ? ' selected' : '') + '>' + esc(o.label) + '</option>'; }).join('') + '</select></div>';
				break;
			case 'radio':
			case 'checkbox':
				html = '<div class="lgf-choices lgf-layout-' + esc(f.layout || 'stack') + '">' + opts.map(function (o) {
					return '<label class="lgf-choice"><input type="' + f.type + '" tabindex="-1"' + (o.selected ? ' checked' : '') + '><span class="lgf-choice__mark"></span>' + (o.image ? '<img class="lgf-choice__img" src="' + esc(o.image) + '" alt="">' : '') + '<span class="lgf-choice__label">' + esc(o.label) + (o.price ? ' <span class="lgf-price">' + esc(o.price) + '</span>' : '') + '</span></label>';
				}).join('') + (f.other ? '<label class="lgf-choice"><input type="' + f.type + '" tabindex="-1"><span class="lgf-choice__mark"></span><span class="lgf-choice__label">' + esc(t.other) + '</span></label>' : '') + '</div>';
				break;
			case 'name':
				html = sub(f.format === 'full' ? [[t.fullName]] : (f.format === 'first_middle_last' ? [[t.firstName], [t.middleName], [t.lastName]] : [[t.firstName], [t.lastName]]));
				break;
			case 'address':
				html = '<div class="lgf-subfields"><span class="lgf-sub"><input type="text" tabindex="-1"><span class="lgf-sub__label">' + esc(t.street) + '</span></span><span class="lgf-sub lgf-w-half"><input type="text" tabindex="-1"><span class="lgf-sub__label">' + esc(t.city) + '</span></span><span class="lgf-sub lgf-w-half"><input type="text" tabindex="-1"><span class="lgf-sub__label">' + esc(t.postal) + '</span></span></div>';
				break;
			case 'file':
				html = '<div class="lgf-drop"><span class="lgf-drop__icon"></span><span class="lgf-drop__text">' + esc(t.chooseFile) + '</span><span class="lgf-drop__limits">' + esc(String(f.accept || '').toUpperCase().replace(/,/g, ', ')) + ' · ' + esc(f.max_size || 5) + ' MB</span></div>';
				break;
			case 'rating':
				html = '<div class="lgf-rating">';
				for (var s = 0; s < (parseInt(f.stars, 10) || 5); s++) { html += '<label></label>'; }
				html += '</div>';
				break;
			case 'scale':
				html = '<div class="lgf-scale">';
				for (var n = 0; n <= 10; n++) { html += '<label class="lgf-scale__opt"><span>' + n + '</span></label>'; }
				html += '</div>' + (f.low_label || f.high_label ? '<div class="lgf-scale__labels"><span>' + esc(f.low_label) + '</span><span>' + esc(f.high_label) + '</span></div>' : '');
				break;
			case 'range':
				var mid = ((parseFloat(f.min) || 0) + (parseFloat(f.max === '' || f.max === undefined ? 100 : f.max))) / 2;
				html = '<div class="lgf-range"><input type="range" tabindex="-1" min="' + esc(f.min) + '" max="' + esc(f.max) + '" value="' + esc(f['default'] || mid) + '"><output>' + esc((f.prefix || '') + (f['default'] || mid) + (f.suffix || '')) + '</output></div>';
				break;
			case 'consent':
				html = '<label class="lgf-choice lgf-consent"><input type="checkbox" tabindex="-1"><span class="lgf-choice__mark"></span><span class="lgf-choice__label">' + safeHtml(f.text || f.label) + (f.required ? '<span class="lgf-req">*</span>' : '') + '</span></label>';
				return html + (f.help ? '<p class="lgf-help">' + esc(f.help) + '</p>' : '');
			case 'date':
			case 'time':
				html = '<input type="' + f.type + '" tabindex="-1">';
				break;
			case 'number':
				html = '<input type="text" placeholder="' + ph + '" tabindex="-1">';
				if (f.prefix || f.suffix) { html = '<div class="lgf-affix">' + (f.prefix ? '<span class="lgf-affix__pre">' + esc(f.prefix) + '</span>' : '') + html + (f.suffix ? '<span class="lgf-affix__suf">' + esc(f.suffix) + '</span>' : '') + '</div>'; }
				break;
			case 'text':
			case 'email':
			case 'phone':
			case 'url':
				html = '<input type="text" placeholder="' + ph + '" tabindex="-1" value="' + esc(f['default'] && f['default'].indexOf('{') < 0 ? f['default'] : '') + '">';
				break;
			default:
				var ty = TYPES[f.type];
				html = '<div class="lgfb-generic">' + icon(ty ? ty.icon : 'admin-generic') + esc(ty ? ty.label : f.type) + '</div>';
		}
		var counter = (f.type === 'text' || f.type === 'textarea') && f.counter && f.maxlength ? '<span class="lgf-counter">0 / ' + esc(f.maxlength) + '</span>' : '';
		return label(f) + html + counter + (f.help ? '<p class="lgf-help">' + esc(f.help) + '</p>' : '');
	}

	/* ---------- Layout ---------- */

	function shell() {
		var tabs = [['build', t.build, 'hammer'], ['settings', t.settings, 'admin-generic'], ['notifications', t.notifications, 'email-alt'], ['share', t.share, 'share']];
		root.removeAttribute('aria-busy');
		root.innerHTML =
			'<header class="lgfb-top">' +
				'<a class="lgfb-back" href="' + esc(B.formsUrl) + '" title="' + esc(t.back) + '" aria-label="' + esc(t.back) + '">' + icon('arrow-left-alt2') + '</a>' +
				'<span class="lgfb-logo" aria-hidden="true"></span>' +
				'<input class="lgfb-title" type="text" aria-label="' + esc(t.formTitle) + '" value="' + esc(S.form.title) + '" placeholder="' + esc(t.untitled) + '">' +
				'<nav class="lgfb-tabs" role="tablist">' + tabs.map(function (x) {
					return '<button type="button" role="tab" class="lgfb-tab" data-tab="' + x[0] + '">' + icon(x[2]) + '<span>' + esc(x[1]) + '</span></button>';
				}).join('') + '</nav>' +
				'<div class="lgfb-actions">' +
					'<button type="button" class="lgfb-icon" data-act="undo" title="' + esc(t.undo) + ' (Ctrl+Z)" aria-label="' + esc(t.undo) + '">' + icon('undo') + '</button>' +
					'<button type="button" class="lgfb-icon" data-act="redo" title="' + esc(t.redo) + ' (Ctrl+Shift+Z)" aria-label="' + esc(t.redo) + '">' + icon('redo') + '</button>' +
					'<label class="lgf-toggle lgfb-active" title="' + esc(t.active) + '"><input type="checkbox" data-act="status"' + (S.form.status === 'publish' ? ' checked' : '') + '><span>' + esc(t.active) + '</span></label>' +
					'<span class="lgfb-status" aria-live="polite"></span>' +
					'<button type="button" class="button lgfb-preview" data-act="preview">' + icon('visibility') + esc(t.preview) + '</button>' +
					'<button type="button" class="button button-primary lgfb-save" data-act="save">' + esc(t.save) + '</button>' +
				'</div>' +
			'</header>' +
			'<div class="lgfb-body"></div>' +
			'<div class="lgfb-toast" role="status" aria-live="polite"></div>';
		updateStatus();
		updateHistoryButtons();
	}

	function updateStatus() {
		var el = $('.lgfb-status'), btn = $('.lgfb-save');
		if (!el) { return; }
		el.textContent = S.saving ? t.saving : (S.dirty ? t.unsaved : t.saved);
		el.className = 'lgfb-status' + (S.dirty ? ' is-dirty' : ' is-saved');
		if (btn) { btn.disabled = S.saving; btn.classList.toggle('is-dirty', S.dirty); }
		updateHistoryButtons();
	}

	function renderAll() {
		$$('.lgfb-tab').forEach(function (b) { var on = b.getAttribute('data-tab') === S.tab; b.classList.toggle('is-active', on); b.setAttribute('aria-selected', on ? 'true' : 'false'); });
		var title = $('.lgfb-title');
		if (title && title.value !== S.form.title) { title.value = S.form.title; }
		var st = $('[data-act=status]');
		if (st) { st.checked = S.form.status === 'publish'; }
		var body = $('.lgfb-body');
		body.setAttribute('data-tab', S.tab);
		if (S.tab === 'build') {
			body.innerHTML = '<aside class="lgfb-palette" aria-label="' + esc(t.build) + '"></aside><main class="lgfb-stage"><div class="lgfb-canvas-wrap"></div></main><aside class="lgfb-panel"></aside>';
			renderPalette();
			renderCanvas();
			renderPanel();
		} else if (S.tab === 'settings') {
			renderSettings(body);
		} else if (S.tab === 'notifications') {
			renderNotifications(body);
		} else {
			renderShare(body);
		}
		updateStatus();
	}

	/* ---------- Palette ---------- */

	function renderPalette(filter) {
		var box = $('.lgfb-palette');
		if (!box) { return; }
		var q = (filter || '').toLowerCase();
		var groups = {};
		B.types.forEach(function (ty) {
			if (q && ty.label.toLowerCase().indexOf(q) < 0 && ty.type.indexOf(q) < 0) { return; }
			(groups[ty.group] = groups[ty.group] || []).push(ty);
		});
		var html = '<div class="lgfb-search"><input type="search" placeholder="' + esc(t.search) + '" aria-label="' + esc(t.search) + '" value="' + esc(filter || '') + '"></div>';
		Object.keys(t.groups).concat(Object.keys(groups).filter(function (g) { return !t.groups[g]; })).forEach(function (g) {
			var list = groups[g] || [];
			if (g === 'pro' && B.teasers.length && !q) {
				list = B.teasers.map(function (x) { return { type: x[0], label: x[1], icon: x[2], locked: true }; });
			}
			if (!list.length) { return; }
			html += '<h3 class="lgfb-group">' + esc(t.groups[g] || g) + '</h3><div class="lgfb-types">' + list.map(function (ty) {
				var off = (B.disabledTypes || {})[ty.type];
				if (off) {
					return '<div role="button" tabindex="0" class="lgfb-type is-locked is-off" data-off="' + esc(off) + '" title="' + esc(off) + '">' + icon(ty.icon) + '<span>' + esc(ty.label) + '</span><em>Off</em></div>';
				}
				return '<div role="button" tabindex="0" class="lgfb-type' + (ty.locked ? ' is-locked' : '') + '" ' + (ty.locked ? 'data-locked="1"' : 'draggable="true" data-type="' + esc(ty.type) + '"') + '>' + icon(ty.icon) + '<span>' + esc(ty.label) + '</span>' + (ty.locked ? '<em>Pro</em>' : '') + '</div>';
			}).join('') + '</div>';
		});
		box.innerHTML = html;
		if (filter !== undefined) { var s = $('.lgfb-search input', box); s.focus(); s.setSelectionRange(s.value.length, s.value.length); }
	}

	/* ---------- Canvas ---------- */

	function renderCanvas() {
		var wrap = $('.lgfb-canvas-wrap');
		if (!wrap) { return; }
		var s = S.form.settings;
		var g = B.globals || {};
		var theme = s.theme || g.theme || 'modern';
		var html = '<div class="lgf lgf-theme-' + esc(theme) + ' lgf-btn-' + esc(g.button_style || 'gradient') + ' lgf-labels-' + esc(s.label_position === 'left' ? 'left' : 'top') + ' lgfb-canvas" style="--lgf-max:' + (parseInt(s.max_width, 10) > 0 ? parseInt(s.max_width, 10) : 900) + 'px">';
		html += '<div class="lgf-form">';
		if (s.show_title) { html += '<h2 class="lgf-title">' + esc(S.form.title) + '</h2>'; }
		if (s.description) { html += '<div class="lgf-desc">' + safeHtml(s.description) + '</div>'; }
		html += '<div class="lgf-grid lgfb-grid">';
		if (!S.form.fields.length) {
			html += '<div class="lgfb-empty">' + icon('plus-alt2') + '<strong>' + esc(t.emptyTitle) + '</strong><span>' + esc(t.emptyText) + '</span></div>';
		}
		var step = 1;
		S.form.fields.forEach(function (f, i) {
			if (f.type === 'page' && i > 0) { step++; }
			var badges = '';
			if (f.required) { badges += '<span class="lgfb-badge is-req" title="' + esc(t.required) + '">*</span>'; }
			if (f.logic && f.logic.enabled) { badges += '<span class="lgfb-badge is-logic" title="' + esc(t.conditional) + '">' + icon('randomize') + '</span>'; }
			var ty = TYPES[f.type];
			var width = f.type === 'page' || f.type === 'hidden' ? 'full' : (f.width || 'full');
			html += '<div class="lgfb-item lgf-field lgf-w-' + esc(width) + ' lgfb-type-' + esc(f.type) + (S.selected === f.id ? ' is-selected' : '') + '" data-id="' + esc(f.id) + '" draggable="true" tabindex="0" role="button" aria-label="' + esc((ty ? ty.label : f.type) + ': ' + (f.label || '')) + '">' +
				'<div class="lgfb-item__bar"><span class="lgfb-item__type">' + icon(ty ? ty.icon : 'admin-generic') + esc(f.type === 'page' ? t.step + ' ' + step : (ty ? ty.label : f.type)) + '</span>' + badges +
				'<span class="lgfb-item__tools">' +
					'<button type="button" data-act="up" title="' + esc(t.moveUp) + '" aria-label="' + esc(t.moveUp) + '"' + (i === 0 ? ' disabled' : '') + '>' + icon('arrow-up-alt2') + '</button>' +
					'<button type="button" data-act="down" title="' + esc(t.moveDown) + '" aria-label="' + esc(t.moveDown) + '"' + (i === S.form.fields.length - 1 ? ' disabled' : '') + '>' + icon('arrow-down-alt2') + '</button>' +
					'<button type="button" data-act="dup" title="' + esc(t.duplicate) + ' (Ctrl+D)" aria-label="' + esc(t.duplicate) + '">' + icon('admin-page') + '</button>' +
					'<button type="button" data-act="del" class="is-danger" title="' + esc(t['delete']) + '" aria-label="' + esc(t['delete']) + '">' + icon('trash') + '</button>' +
				'</span></div>' +
				'<div class="lgfb-item__preview">' + preview(f) + '</div></div>';
		});
		html += '</div>';
		if (S.form.fields.length) {
			html += '<div class="lgf-nav lgfb-submit"><span class="lgf-btn lgf-btn--primary">' + esc(s.submit_label || '') + '</span></div>';
		}
		html += '</div></div>';
		wrap.innerHTML = html;
	}

	/* ---------- Drag and drop ---------- */

	var drag = null;
	var marker = document.createElement('div');
	marker.className = 'lgfb-marker';
	marker.innerHTML = '<span>' + esc(t.dropHere) + '</span>';

	function dropIndex(e) {
		var items = $$('.lgfb-item');
		for (var i = 0; i < items.length; i++) {
			var r = items[i].getBoundingClientRect();
			if (e.clientY < r.top) { return i; }
			if (e.clientY <= r.bottom) {
				var full = r.width > items[i].parentNode.getBoundingClientRect().width * 0.8;
				var before = full ? e.clientY < r.top + r.height / 2 : e.clientX < r.left + r.width / 2;
				return before ? i : i + 1;
			}
		}
		return items.length;
	}
	function showMarker(index) {
		var grid = $('.lgfb-grid');
		if (!grid) { return; }
		var items = $$('.lgfb-item');
		var ref = items[index] || null;
		if (marker.parentNode !== grid || marker.nextSibling !== ref) { grid.insertBefore(marker, ref); }
	}
	function hideMarker() { if (marker.parentNode) { marker.parentNode.removeChild(marker); } }

	/* ---------- Panel (field properties) ---------- */

	function control(p, value, opts) {
		opts = opts || {};
		var id = 'lgfb-' + (opts.prefix || 'p') + '-' + p.key.replace(/\./g, '-');
		var data = (opts.attr || 'data-prop') + '="' + esc(p.key) + '"';
		var help = p.help ? '<p class="lgfb-help">' + esc(p.help) + '</p>' : '';
		var merge = opts.merge ? '<button type="button" class="lgfb-merge-btn" data-merge-for="' + id + '" title="' + esc(t.mergeTags) + '" aria-label="' + esc(t.mergeTags) + '">{ }</button>' : '';
		var v = value === undefined || value === null ? '' : value;
		switch (p.control) {
			case 'toggle':
				return '<div class="lgfb-row lgfb-row--toggle"><label class="lgf-toggle" for="' + id + '"><input type="checkbox" id="' + id + '" ' + data + (v ? ' checked' : '') + '><span>' + esc(p.label) + '</span></label>' + help + '</div>';
			case 'select':
				return '<div class="lgfb-row"><label for="' + id + '">' + esc(p.label) + '</label><select id="' + id + '" ' + data + '>' + choicesOf(p.extra).map(function (c) {
					return '<option value="' + esc(c[0]) + '"' + (String(c[0]) === String(v) ? ' selected' : '') + '>' + esc(c[1]) + '</option>';
				}).join('') + '</select>' + help + '</div>';
			case 'cards':
				return '<div class="lgfb-row"><span class="lgfb-row__label">' + esc(p.label) + '</span><div class="lgfb-cards" role="radiogroup">' + choicesOf(p.extra).map(function (c) {
					return '<label class="lgfb-card-opt lgfb-card-opt--' + esc(c[0] || 'default') + (String(c[0]) === String(v) ? ' is-on' : '') + '"><input type="radio" name="' + id + '" value="' + esc(c[0]) + '" ' + data + (String(c[0]) === String(v) ? ' checked' : '') + '><span class="lgfb-card-opt__art" aria-hidden="true"><i></i><i></i><b></b></span><span>' + esc(c[1]) + '</span></label>';
				}).join('') + '</div>' + help + '</div>';
			case 'width':
				return '<div class="lgfb-row"><span class="lgfb-row__label">' + esc(p.label) + '</span><div class="lgfb-seg" role="radiogroup">' + Object.keys(t.widths).map(function (w) {
					return '<label class="' + (w === (v || 'full') ? 'is-on' : '') + '"><input type="radio" name="' + id + '" value="' + w + '" ' + data + (w === (v || 'full') ? ' checked' : '') + '><span>' + esc(t.widths[w]) + '</span></label>';
				}).join('') + '</div>' + help + '</div>';
			case 'textarea':
			case 'html':
			case 'merge':
				return '<div class="lgfb-row"><label for="' + id + '">' + esc(p.label) + '</label><div class="lgfb-with-merge"><textarea id="' + id + '" ' + data + ' rows="' + (p.control === 'merge' ? 6 : 3) + '">' + esc(v) + '</textarea>' + (p.control === 'merge' ? '<button type="button" class="lgfb-merge-btn" data-merge-for="' + id + '" title="' + esc(t.mergeTags) + '" aria-label="' + esc(t.mergeTags) + '">{ }</button>' : '') + '</div>' + help + '</div>';
			case 'number':
				return '<div class="lgfb-row lgfb-row--half"><label for="' + id + '">' + esc(p.label) + '</label><input type="number" step="any" id="' + id + '" ' + data + ' value="' + esc(v) + '">' + help + '</div>';
			case 'time':
				return '<div class="lgfb-row lgfb-row--half"><label for="' + id + '">' + esc(p.label) + '</label><input type="time" id="' + id + '" ' + data + ' value="' + esc(v) + '">' + help + '</div>';
			case 'datetime':
				return '<div class="lgfb-row lgfb-row--half"><label for="' + id + '">' + esc(p.label) + '</label><input type="datetime-local" id="' + id + '" ' + data + ' value="' + esc(v) + '">' + help + '</div>';
			case 'key':
				return '<div class="lgfb-row"><label for="' + id + '">' + esc(p.label) + '</label><div class="lgfb-key"><code>{field:</code><input type="text" id="' + id + '" ' + data + ' value="' + esc(v) + '" spellcheck="false" pattern="[a-z0-9_\\-]+"><code>}</code></div>' + help + '</div>';
			default:
				return '<div class="lgfb-row"><label for="' + id + '">' + esc(p.label) + '</label><div class="lgfb-with-merge"><input type="text" id="' + id + '" ' + data + ' value="' + esc(v) + '">' + merge + '</div>' + help + '</div>';
		}
	}

	function optionsEditor(f, p) {
		var ui = S.ui[f.id] = S.ui[f.id] || {};
		var opts = f.options || [];
		if (ui.values === undefined) { ui.values = opts.some(function (o) { return o.value !== o.label; }); }
		if (ui.prices === undefined) { ui.prices = opts.some(function (o) { return o.price; }); }
		if (ui.images === undefined) { ui.images = opts.some(function (o) { return o.image; }); }
		var multi = f.type === 'checkbox' || (f.type === 'select' && f.multiple);
		var html = '<div class="lgfb-row"><span class="lgfb-row__label">' + esc(p ? p.label : '') + '</span><div class="lgfb-opts' + (ui.values ? ' show-values' : '') + (ui.prices ? ' show-prices' : '') + (ui.images ? ' show-images' : '') + '">';
		var extraCols = (B.optionColumns || []).filter(function (c) { return !c.types || c.types.indexOf(f.type) > -1; });
		html += '<div class="lgfb-opts__head"><span></span><span>' + esc(t.choiceLabel) + '</span><span class="lgfb-col-value">' + esc(t.choiceValue) + '</span><span class="lgfb-col-price">' + esc(t.choicePrice) + '</span><span></span></div>';
		opts.forEach(function (o, i) {
			html += '<div class="lgfb-opt" data-opt="' + i + '">' +
				'<input type="' + (multi ? 'checkbox' : 'radio') + '" name="lgfb-def-' + esc(f.id) + '" class="lgfb-opt__def" data-opt-def title="' + esc(t.defaultChoice) + '" aria-label="' + esc(t.defaultChoice) + '"' + (o.selected ? ' checked' : '') + '>' +
				'<input type="text" data-opt-field="label" value="' + esc(o.label) + '" aria-label="' + esc(t.choiceLabel) + '">' +
				'<input type="text" class="lgfb-col-value" data-opt-field="value" value="' + esc(o.value) + '" aria-label="' + esc(t.choiceValue) + '">' +
				'<input type="number" step="0.01" class="lgfb-col-price" data-opt-field="price" value="' + esc(o.price === undefined ? '' : o.price) + '" aria-label="' + esc(t.choicePrice) + '">' +
				'<span class="lgfb-opt__tools"><button type="button" data-opt-act="up" aria-label="' + esc(t.moveUp) + '"' + (i === 0 ? ' disabled' : '') + '>' + icon('arrow-up-alt2') + '</button><button type="button" data-opt-act="del" aria-label="' + esc(t.remove) + '">' + icon('no-alt') + '</button></span>' +
				'<input type="url" class="lgfb-col-image" data-opt-field="image" value="' + esc(o.image || '') + '" placeholder="' + esc(t.choiceImage) + ' (https://…)" aria-label="' + esc(t.choiceImage) + '">' +
				extraCols.map(function (c) {
					return '<label class="lgfb-col-extra"><span>' + esc(c.label) + '</span><input type="' + (c.type === 'number' ? 'number' : 'text') + '" data-opt-field="' + esc(c.key) + '" value="' + esc(o[c.key] === undefined ? '' : o[c.key]) + '"' + (c.placeholder ? ' placeholder="' + esc(c.placeholder) + '"' : '') + '></label>';
				}).join('') +
				'</div>';
		});
		html += '</div><div class="lgfb-opts__actions"><button type="button" class="button" data-opt-act="add">' + icon('plus-alt2') + esc(t.addChoice) + '</button><button type="button" class="button-link" data-opt-act="bulk">' + esc(t.bulkChoices) + '</button></div>';
		html += '<div class="lgfb-opts__flags"><label><input type="checkbox" data-opt-flag="values"' + (ui.values ? ' checked' : '') + '> ' + esc(t.showValues) + '</label><label><input type="checkbox" data-opt-flag="prices"' + (ui.prices ? ' checked' : '') + '> ' + esc(t.showPrices) + '</label>' + (f.type !== 'select' ? '<label><input type="checkbox" data-opt-flag="images"' + (ui.images ? ' checked' : '') + '> ' + esc(t.showImages) + '</label>' : '') + '</div>';
		if (ui.bulk) {
			html += '<div class="lgfb-bulk"><p class="lgfb-help">' + esc(t.bulkHelp) + '</p><textarea rows="7" data-opt-bulk>' + esc(opts.map(function (o) { return o.label + (o.value !== o.label || o.price ? '|' + o.value : '') + (o.price ? '|' + o.price : ''); }).join('\n')) + '</textarea><div><button type="button" class="button button-primary" data-opt-act="bulk-apply">' + esc(t.apply) + '</button> <button type="button" class="button" data-opt-act="bulk">' + esc(t.cancel) + '</button></div></div>';
		}
		return html + '</div>';
	}

	function logicEditor(logic, selfId, kind) {
		logic = logic || { enabled: false, action: 'show', match: 'all', rules: [] };
		var fields = inputFields(selfId);
		var html = '<div class="lgfb-logic" data-logic-kind="' + esc(kind) + '">';
		html += '<label class="lgf-toggle"><input type="checkbox" data-logic="enabled"' + (logic.enabled ? ' checked' : '') + '><span>' + esc(t.logicEnable) + '</span></label>';
		if (logic.enabled) {
			if (!fields.length) { return html + '<p class="lgfb-help">' + esc(t.logicNoFields) + '</p></div>'; }
			html += '<p class="lgfb-logic__sentence">';
			if (kind === 'notification') {
				html += esc(t.logicSend) + ' ';
			} else {
				html += '<select data-logic="action"><option value="show"' + (logic.action !== 'hide' ? ' selected' : '') + '>' + esc(t.logicShow) + '</option><option value="hide"' + (logic.action === 'hide' ? ' selected' : '') + '>' + esc(t.logicHide) + '</option></select> ' + esc(kind === 'page' ? t.logicThisStep : t.logicThis) + ' ';
			}
			html += '<select data-logic="match"><option value="all"' + (logic.match !== 'any' ? ' selected' : '') + '>' + esc(t.logicAll) + '</option><option value="any"' + (logic.match === 'any' ? ' selected' : '') + '>' + esc(t.logicAny) + '</option></select> ' + esc(t.logicOf) + '</p>';
			(logic.rules.length ? logic.rules : []).forEach(function (r, i) {
				var target = field(r.field);
				var noValue = r.op === 'empty' || r.op === 'not_empty';
				var valueHtml = '';
				if (!noValue) {
					if (target && target.options && target.options.length && (r.op === 'is' || r.op === 'is_not')) {
						valueHtml = '<select data-rule="value" data-rule-i="' + i + '"><option value="">—</option>' + target.options.map(function (o) { return '<option value="' + esc(o.value) + '"' + (o.value === r.value ? ' selected' : '') + '>' + esc(o.label) + '</option>'; }).join('') + '</select>';
					} else if (target && target.type === 'consent') {
						valueHtml = '<select data-rule="value" data-rule-i="' + i + '"><option value="1"' + (r.value === '1' ? ' selected' : '') + '>✓</option></select>';
					} else {
						valueHtml = '<input type="text" data-rule="value" data-rule-i="' + i + '" value="' + esc(r.value) + '" placeholder="' + esc(t.logicValue) + '">';
					}
				}
				html += '<div class="lgfb-rule"><select data-rule="field" data-rule-i="' + i + '">' + fields.map(function (f) {
					return '<option value="' + esc(f.id) + '"' + (f.id === r.field ? ' selected' : '') + '>' + esc(f.label || f.key || f.type) + '</option>';
				}).join('') + '</select><select data-rule="op" data-rule-i="' + i + '">' + B.operators.map(function (op) {
					return '<option value="' + op + '"' + (op === r.op ? ' selected' : '') + '>' + esc(t.ops[op] || op) + '</option>';
				}).join('') + '</select>' + valueHtml + '<button type="button" class="lgfb-rule__del" data-rule-del="' + i + '" aria-label="' + esc(t.remove) + '">' + icon('no-alt') + '</button></div>';
			});
			html += '<button type="button" class="button" data-rule-add>' + icon('plus-alt2') + esc(t.logicAdd) + '</button>';
		}
		return html + '</div>';
	}

	function propsFor(f, tab) {
		return B.props.filter(function (p) {
			if (p.tab !== tab) { return false; }
			if (p.types !== '*' && p.types.indexOf(f.type) < 0) { return false; }
			if (p.key === 'mask_custom' && f.mask !== 'custom') { return false; }
			if (p.key === 'counter' && !f.maxlength) { return false; }
			if ((p.key === 'min_choices' || p.key === 'max_choices') && f.type !== 'checkbox') { return false; }
			return true;
		});
	}

	function renderPanel() {
		var panel = $('.lgfb-panel');
		if (!panel) { return; }
		var f = field(S.selected);
		if (!f) {
			var st = B.stats;
			panel.innerHTML = '<div class="lgfb-panel__empty">' + icon('welcome-write-blog') + '<p><strong>' + esc(t.noSelection) + '</strong></p><p class="lgfb-help">' + esc(t.noSelectionTip) + '</p>' +
				'<div class="lgfb-mini-stats"><span class="lgfb-row__label">' + esc(t.stats) + '</span><div><span><strong>' + esc(st.views) + '</strong>' + esc(t.views) + '</span><span><strong>' + esc(st.submits) + '</strong>' + esc(t.entries) + '</span><span><strong>' + esc(st.rate) + ' %</strong>' + esc(t.conversion) + '</span></div><a href="' + esc(B.entriesUrl) + '">' + esc(t.openEntries) + ' →</a></div></div>';
			return;
		}
		var ty = TYPES[f.type];
		var tabs = [['general', t.general], ['advanced', t.advanced]];
		if (f.type !== 'hidden') { tabs.push(['logic', t.logic]); }
		if (!tabs.some(function (x) { return x[0] === S.panelTab; })) { S.panelTab = 'general'; }
		var html = '<div class="lgfb-panel__head">' + icon(ty ? ty.icon : 'admin-generic') + '<div><strong>' + esc(ty ? ty.label : f.type) + '</strong><span>' + esc(f.key ? '{field:' + f.key + '}' : '') + '</span></div>' +
			'<button type="button" class="lgfb-icon" data-act="dup-sel" title="' + esc(t.duplicate) + '" aria-label="' + esc(t.duplicate) + '">' + icon('admin-page') + '</button><button type="button" class="lgfb-icon is-danger" data-act="del-sel" title="' + esc(t['delete']) + '" aria-label="' + esc(t['delete']) + '">' + icon('trash') + '</button></div>';
		html += '<div class="lgfb-subtabs" role="tablist">' + tabs.map(function (x) {
			return '<button type="button" role="tab" data-ptab="' + x[0] + '" class="' + (S.panelTab === x[0] ? 'is-active' : '') + '" aria-selected="' + (S.panelTab === x[0]) + '">' + esc(x[1]) + (x[0] === 'logic' && f.logic && f.logic.enabled ? ' <i class="lgfb-dot"></i>' : '') + '</button>';
		}).join('') + '</div><div class="lgfb-panel__body" data-field="' + esc(f.id) + '">';
		if (S.panelTab === 'logic') {
			html += logicEditor(f.logic, f.id, f.type === 'page' ? 'page' : 'field');
		} else {
			propsFor(f, S.panelTab).forEach(function (p) {
				html += p.control === 'options' ? optionsEditor(f, p) : control(p, f[p.key]);
			});
		}
		panel.innerHTML = html + '</div>';
	}

	/* ---------- Settings tab ---------- */

	function showIf(rule, obj) {
		if (!rule) { return true; }
		var parts = String(rule).split('=');
		return String(get(obj, parts[0])) === parts[1];
	}

	function renderSettings(body) {
		var keys = Object.keys(B.settings);
		if (keys.indexOf(S.section) < 0) { S.section = keys[0]; }
		var sec = B.settings[S.section];
		var html = '<div class="lgfb-settings"><nav class="lgf-sidenav lgfb-settings__nav">' + keys.map(function (k) {
			return '<a href="#" class="lgf-nav__item' + (k === S.section ? ' is-active' : '') + '" data-section="' + esc(k) + '">' + icon(B.settings[k].icon || 'admin-generic') + '<span>' + esc(B.settings[k].title) + '</span></a>';
		}).join('') + '</nav><section class="lgf-box lgfb-settings__box"><h2 class="lgf-box__h">' + esc(sec.title) + '</h2><div class="lgfb-settings__fields" data-scope="settings">';
		sec.fields.forEach(function (p) {
			if (!showIf(p.extra && p.extra.show, S.form.settings)) { return; }
			html += control(p, get(S.form.settings, p.key), { attr: 'data-setting', prefix: 's', merge: p.control === 'merge' });
		});
		body.innerHTML = html + '</div></section></div>';
	}

	/* ---------- Notifications tab ---------- */

	function notifProps() {
		return [
			{ key: 'name', label: t.notifName, control: 'text' },
			{ key: 'to', label: t.notifTo, control: 'text', help: t.notifToHelp, merge: true },
			{ key: 'subject', label: t.notifSubject, control: 'text', merge: true },
			{ key: 'message', label: t.notifMessage, control: 'merge' },
			{ key: 'reply_to', label: t.notifReply, control: 'text', merge: true },
			{ key: 'from_name', label: t.notifFromName, control: 'text' },
			{ key: 'files', label: t.notifFiles, control: 'toggle' }
		];
	}

	function renderNotifications(body) {
		var list = S.form.settings.notifications = S.form.settings.notifications || [];
		var html = '<div class="lgfb-notifs"><p class="lgfb-intro">' + icon('info-outline') + esc(t.notifIntro) + '</p>';
		list.forEach(function (n, i) {
			var open = S.openNotif === i;
			html += '<section class="lgf-box lgfb-notif' + (open ? ' is-open' : '') + (n.enabled ? '' : ' is-off') + '" data-notif="' + i + '">' +
				'<header class="lgfb-notif__head"><label class="lgf-toggle" title="' + esc(t.notifEnabled) + '"><input type="checkbox" data-nprop="enabled"' + (n.enabled ? ' checked' : '') + ' aria-label="' + esc(t.notifEnabled) + '"></label>' +
				'<button type="button" class="lgfb-notif__title" data-notif-toggle aria-expanded="' + open + '"><strong>' + esc(n.name || t.notification) + '</strong><span>' + esc(n.to) + (n.logic && n.logic.enabled ? ' · ' + esc(t.conditional) : '') + '</span>' + icon(open ? 'arrow-up-alt2' : 'arrow-down-alt2') + '</button>' +
				'<button type="button" class="lgfb-icon" data-notif-dup title="' + esc(t.duplicate) + '" aria-label="' + esc(t.duplicate) + '">' + icon('admin-page') + '</button><button type="button" class="lgfb-icon is-danger" data-notif-del title="' + esc(t['delete']) + '" aria-label="' + esc(t['delete']) + '">' + icon('trash') + '</button></header>';
			if (open) {
				html += '<div class="lgfb-notif__body">';
				notifProps().forEach(function (p) {
					html += control(p, n[p.key], { attr: 'data-nprop', prefix: 'n' + i, merge: p.merge });
				});
				html += '<div class="lgfb-row"><span class="lgfb-row__label">' + esc(t.logic) + '</span>' + logicEditor(n.logic, null, 'notification') + '</div></div>';
			}
			html += '</section>';
		});
		html += '<div class="lgfb-notifs__add"><button type="button" class="button button-primary" data-notif-add="team">' + icon('plus-alt2') + esc(t.addNotif) + '</button><button type="button" class="button" data-notif-add="copy">' + icon('email') + esc(t.notifCopy) + '</button></div></div>';
		body.innerHTML = html;
	}

	function addNotification(kind) {
		var list = S.form.settings.notifications;
		var email = S.form.fields.filter(function (f) { return f.type === 'email'; })[0];
		var n = { enabled: true, name: t.notification, to: '{admin_email}', subject: '{form_title}', message: '{all_fields}', reply_to: email && email.key ? '{field:' + email.key + '}' : '', from_name: '', files: true, logic: { enabled: false, action: 'show', match: 'all', rules: [] } };
		if (kind === 'copy') {
			n.name = t.notifCopy;
			n.to = email && email.key ? '{field:' + email.key + '}' : '';
			n.subject = t.notifCopySubj;
			n.message = t.notifHello + '\n\n' + t.notifThanks + '\n\n{all_fields}\n\n{site_name}';
			n.reply_to = '{admin_email}';
			n.files = false;
		}
		list.push(n);
		S.openNotif = list.length - 1;
		commit(true);
		renderAll();
	}

	/* ---------- Share tab ---------- */

	function renderShare(body) {
		var code = '[legba_form id="' + S.form.id + '"]';
		var php = "<?php echo do_shortcode( '" + code + "' ); ?>";
		var card = function (ic, title, help, value) {
			return '<section class="lgf-box lgfb-share__card"><h2 class="lgf-box__h">' + icon(ic) + esc(title) + '</h2><p class="lgfb-help">' + esc(help) + '</p>' + (value ? '<div class="lgf-copy"><code>' + esc(value) + '</code><button type="button" class="button-link" data-copy="' + esc(value) + '">' + esc(t.copy) + '</button></div>' : '') + '</section>';
		};
		var st = B.stats;
		body.innerHTML = '<div class="lgfb-share">' +
			card('shortcode', t.shortcode, t.shortcodeHelp, code) +
			card('block-default', t.block, t.blockHelp, '') +
			card('editor-code', t.php, '', php) +
			card('visibility', t.preview, t.previewLink, B.preview) +
			'<section class="lgf-box lgfb-share__card lgfb-share__stats"><h2 class="lgf-box__h">' + icon('chart-area') + esc(t.stats) + '</h2><div class="lgfb-mini-stats"><div><span><strong>' + esc(st.views) + '</strong>' + esc(t.views) + '</span><span><strong>' + esc(st.submits) + '</strong>' + esc(t.entries) + '</span><span><strong>' + esc(st.rate) + ' %</strong>' + esc(t.conversion) + '</span></div><a class="button" href="' + esc(B.entriesUrl) + '">' + esc(t.openEntries) + '</a></div></section>' +
			'</div>';
	}

	/* ---------- Merge tags popover ---------- */

	function mergeMenu(btn) {
		closeMenus();
		var target = document.getElementById(btn.getAttribute('data-merge-for'));
		if (!target) { return; }
		var html = '<div class="lgfb-menu" role="menu"><p>' + esc(t.fieldsGroup) + '</p>';
		S.form.fields.forEach(function (f) {
			if (isInput(f.type) && f.key) { html += '<button type="button" role="menuitem" data-tag="{field:' + esc(f.key) + '}"><span>' + esc(f.label || f.key) + '</span><code>{field:' + esc(f.key) + '}</code></button>'; }
		});
		html += '<p>' + esc(t.otherGroup) + '</p>';
		Object.keys(B.mergeTags).forEach(function (tag) { html += '<button type="button" role="menuitem" data-tag="' + esc(tag) + '"><span>' + esc(B.mergeTags[tag]) + '</span><code>' + esc(tag) + '</code></button>'; });
		html += '</div>';
		btn.insertAdjacentHTML('afterend', html);
		var menu = btn.nextElementSibling;
		menu.addEventListener('click', function (e) {
			var b = e.target.closest('[data-tag]');
			if (!b) { return; }
			var tag = b.getAttribute('data-tag');
			var s = target.selectionStart !== undefined && target.selectionStart !== null ? target.selectionStart : target.value.length;
			var en = target.selectionEnd !== undefined && target.selectionEnd !== null ? target.selectionEnd : s;
			target.value = target.value.slice(0, s) + tag + target.value.slice(en);
			target.focus();
			target.setSelectionRange(s + tag.length, s + tag.length);
			target.dispatchEvent(new Event('input', { bubbles: true }));
			closeMenus();
		});
		var first = menu.querySelector('button');
		if (first) { first.focus(); }
	}
	function closeMenus() { $$('.lgfb-menu').forEach(function (m) { m.remove(); }); }

	/* ---------- Save ---------- */

	function payload() {
		var f = clone(S.form);
		f.fields.forEach(function (x) { delete x._autokey; });
		return f;
	}

	function save(then) {
		if (S.saving) { return; }
		clearTimeout(commitTimer);
		S.saving = true;
		updateStatus();
		fetch(B.save, {
			method: 'POST',
			credentials: 'same-origin',
			headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': B.nonce },
			body: JSON.stringify(payload())
		}).then(function (r) { return r.json().then(function (j) { return { status: r.status, body: j }; }); })
			.then(function (res) {
				S.saving = false;
				if (!res.body || !res.body.ok) { throw new Error(res.body && res.body.message ? res.body.message : t.saveError); }
				var sel = S.selected;
				S.form = res.body.form;
				S.selected = sel && field(sel) ? sel : null;
				S.dirty = false;
				lastSnap = snapshot();
				renderAll();
				toast('✓ ' + t.saved);
				if (then) { then(); }
			})
			.catch(function (err) {
				S.saving = false;
				updateStatus();
				toast(err && err.message ? err.message : t.saveError, 'error');
			});
	}

	/* ---------- Events ---------- */

	function onPropInput(el, live) {
		var body = el.closest('[data-field]');
		var f = body ? field(body.getAttribute('data-field')) : null;
		if (!f) { return; }
		var key = el.getAttribute('data-prop');
		var v = el.type === 'checkbox' ? el.checked : el.value;
		if (el.type === 'number' && v !== '') { v = parseFloat(v); }
		if (key === 'key') {
			v = slug(v);
			delete f._autokey;
			if (!live) { v = uniqueKey(v || slug(f.label) || f.type, f.id); el.value = v; }
		}
		f[key] = v;
		if (key === 'label' && f._autokey && isInput(f.type)) {
			f.key = uniqueKey(slug(v) || f.type, f.id);
			var keyInput = $('[data-prop="key"]');
			if (keyInput) { keyInput.value = f.key; }
			var head = $('.lgfb-panel__head span');
			if (head) { head.textContent = '{field:' + f.key + '}'; }
		}
		commit(!live);
		renderCanvas();
		var rerender = ['required', 'mask', 'maxlength', 'multiple', 'type'].indexOf(key) > -1 || el.tagName === 'SELECT' || el.type === 'radio' || el.type === 'checkbox';
		if (rerender && !live) { renderPanel(); }
	}

	function logicTarget(el) {
		var notif = el.closest('[data-notif]');
		if (notif) {
			var n = S.form.settings.notifications[parseInt(notif.getAttribute('data-notif'), 10)];
			n.logic = n.logic || { enabled: false, action: 'show', match: 'all', rules: [] };
			return { logic: n.logic, self: null, redraw: renderAll };
		}
		var body = el.closest('[data-field]');
		var f = body ? field(body.getAttribute('data-field')) : null;
		if (!f) { return null; }
		f.logic = f.logic || { enabled: false, action: 'show', match: 'all', rules: [] };
		return { logic: f.logic, self: f.id, redraw: function () { renderPanel(); renderCanvas(); } };
	}

	function addRule(L, self) {
		var first = inputFields(self)[0];
		if (!first) { return; }
		L.rules.push({ field: first.id, op: 'is', value: '' });
	}

	root.addEventListener('click', function (e) {
		var el = e.target.closest('button, a, [data-id], [data-type], [data-locked], [data-off], [data-section], [data-tab], [data-ptab]');
		if (!el) { if (!e.target.closest('.lgfb-menu')) { closeMenus(); } return; }
		if (!el.closest('.lgfb-menu') && !el.hasAttribute('data-merge-for')) { closeMenus(); }
		var act = el.getAttribute('data-act');
		var item = el.closest('.lgfb-item');

		if (el.hasAttribute('data-tab') && el.classList.contains('lgfb-tab')) { S.tab = el.getAttribute('data-tab'); closeMenus(); renderAll(); return; }
		if (el.hasAttribute('data-ptab')) { S.panelTab = el.getAttribute('data-ptab'); renderPanel(); return; }
		if (el.hasAttribute('data-section')) { e.preventDefault(); S.section = el.getAttribute('data-section'); renderAll(); return; }
		if (el.hasAttribute('data-merge-for')) { e.preventDefault(); mergeMenu(el); return; }
		if (el.hasAttribute('data-copy')) {
			var txt = el.getAttribute('data-copy');
			if (navigator.clipboard && window.isSecureContext) { navigator.clipboard.writeText(txt); }
			else { var ta = document.createElement('textarea'); ta.value = txt; document.body.appendChild(ta); ta.select(); try { document.execCommand('copy'); } catch (x) { /* ignore */ } ta.remove(); }
			el.textContent = t.copied;
			setTimeout(function () { el.textContent = t.copy; }, 1500);
			return;
		}
		if (el.hasAttribute('data-off')) { toast(el.getAttribute('data-off'), 'info'); return; }
		if (el.hasAttribute('data-locked')) {
			toast(esc(t.proOnly) + ' <a href="' + esc(B.upgradeUrl) + '" target="_blank" rel="noopener">Legba Form Pro →</a>', 'info', true);
			return;
		}
		if (el.classList.contains('lgfb-type') && el.hasAttribute('data-type')) { addField(el.getAttribute('data-type')); return; }

		switch (act) {
			case 'undo': undo(); return;
			case 'redo': redo(); return;
			case 'save': save(); return;
			case 'preview':
				var win = window.open('about:blank', '_blank');
				var go = function () { if (win) { win.location.href = B.preview; } else { window.open(B.preview, '_blank'); } };
				if (S.dirty) { save(go); } else { go(); }
				return;
			case 'up': move(item.getAttribute('data-id'), -1); return;
			case 'down': move(item.getAttribute('data-id'), 1); return;
			case 'dup': duplicate(item.getAttribute('data-id')); return;
			case 'del':
				// eslint-disable-next-line no-alert
				if (window.confirm(t.confirmDelete)) { removeField(item.getAttribute('data-id')); }
				return;
			case 'dup-sel': duplicate(S.selected); return;
			case 'del-sel':
				// eslint-disable-next-line no-alert
				if (window.confirm(t.confirmDelete)) { removeField(S.selected); }
				return;
		}

		// Choices editor.
		var oact = el.getAttribute('data-opt-act');
		if (oact) {
			var f = field(S.selected);
			if (!f) { return; }
			f.options = f.options || [];
			var row = el.closest('[data-opt]');
			var i = row ? parseInt(row.getAttribute('data-opt'), 10) : -1;
			var ui = S.ui[f.id] = S.ui[f.id] || {};
			if (oact === 'add') {
				var n = f.options.length + 1;
				var lbl = (t.choiceLabel || 'Choice') + ' ' + n;
				f.options.push({ label: lbl, value: lbl });
			} else if (oact === 'del') {
				f.options.splice(i, 1);
			} else if (oact === 'up' && i > 0) {
				f.options.splice(i - 1, 0, f.options.splice(i, 1)[0]);
			} else if (oact === 'bulk') {
				ui.bulk = !ui.bulk;
				renderPanel();
				return;
			} else if (oact === 'bulk-apply') {
				var lines = ($('[data-opt-bulk]').value || '').split('\n').map(function (l) { return l.trim(); }).filter(Boolean);
				f.options = lines.map(function (l) {
					var p = l.split('|');
					var o = { label: p[0].trim(), value: (p[1] || p[0]).trim() };
					if (p[2] && !isNaN(parseFloat(p[2]))) { o.price = parseFloat(p[2]); ui.prices = true; }
					if (o.value !== o.label) { ui.values = true; }
					return o;
				});
				ui.bulk = false;
			}
			commit(true);
			renderPanel();
			renderCanvas();
			if (oact === 'add') { var inputs = $$('.lgfb-opt [data-opt-field=label]'); if (inputs.length) { inputs[inputs.length - 1].select(); } }
			return;
		}

		// Logic editor.
		if (el.hasAttribute('data-rule-add') || el.hasAttribute('data-rule-del')) {
			var T = logicTarget(el);
			if (!T) { return; }
			if (el.hasAttribute('data-rule-add')) { addRule(T.logic, T.self); } else { T.logic.rules.splice(parseInt(el.getAttribute('data-rule-del'), 10), 1); }
			if (!T.logic.rules.length) { T.logic.enabled = false; }
			commit(true);
			T.redraw();
			return;
		}

		// Notifications.
		var nbox = el.closest('[data-notif]');
		if (el.hasAttribute('data-notif-add')) { addNotification(el.getAttribute('data-notif-add')); return; }
		if (nbox) {
			var ni = parseInt(nbox.getAttribute('data-notif'), 10);
			var list = S.form.settings.notifications;
			if (el.hasAttribute('data-notif-toggle')) { S.openNotif = S.openNotif === ni ? -1 : ni; renderAll(); return; }
			if (el.hasAttribute('data-notif-dup')) { var copyN = clone(list[ni]); copyN.name += ' (2)'; list.splice(ni + 1, 0, copyN); S.openNotif = ni + 1; commit(true); renderAll(); return; }
			if (el.hasAttribute('data-notif-del')) {
				// eslint-disable-next-line no-alert
				if (window.confirm(t.confirmDelete.split('?')[0] + '?')) { list.splice(ni, 1); S.openNotif = -1; commit(true); renderAll(); }
				return;
			}
		}

		// Select a field on the canvas.
		if (item && !el.closest('.lgfb-item__tools')) {
			if (S.selected !== item.getAttribute('data-id')) {
				S.selected = item.getAttribute('data-id');
				$$('.lgfb-item.is-selected').forEach(function (x) { x.classList.remove('is-selected'); });
				item.classList.add('is-selected');
				renderPanel();
			}
		}
	});

	root.addEventListener('input', function (e) {
		var el = e.target;
		if (el.classList.contains('lgfb-title')) { S.form.title = el.value; commit(); return; }
		if (el.closest('.lgfb-search')) { renderPalette(el.value); return; }
		if (el.hasAttribute('data-prop') && el.type !== 'checkbox' && el.type !== 'radio' && el.tagName !== 'SELECT') { onPropInput(el, true); return; }
		if (el.hasAttribute('data-opt-field')) {
			var f = field(S.selected), i = parseInt(el.closest('[data-opt]').getAttribute('data-opt'), 10);
			var o = f.options[i], k = el.getAttribute('data-opt-field');
			var ui = S.ui[f.id] || {};
			if (k === 'price' || el.type === 'number') { if (el.value === '') { delete o[k]; } else { o[k] = parseFloat(el.value); } }
			else if (k === 'image' || (k !== 'label' && k !== 'value')) { if (el.value === '') { delete o[k]; } else { o[k] = el.value; } }
			else {
				if (k === 'label' && !ui.values) { o.value = el.value; }
				o[k] = el.value;
			}
			commit();
			renderCanvas();
			return;
		}
		if (el.hasAttribute('data-setting') && el.type !== 'checkbox' && el.type !== 'radio' && el.tagName !== 'SELECT') {
			var v = el.type === 'number' && el.value !== '' ? parseFloat(el.value) : el.value;
			set(S.form.settings, el.getAttribute('data-setting'), v);
			commit();
			return;
		}
		if (el.hasAttribute('data-nprop') && el.type !== 'checkbox') {
			var n = S.form.settings.notifications[parseInt(el.closest('[data-notif]').getAttribute('data-notif'), 10)];
			n[el.getAttribute('data-nprop')] = el.value;
			commit();
			var headTitle = el.closest('[data-notif]').querySelector('.lgfb-notif__title strong');
			if (headTitle && el.getAttribute('data-nprop') === 'name') { headTitle.textContent = el.value || t.notification; }
			return;
		}
		if (el.getAttribute('data-rule') === 'value' && el.tagName === 'INPUT') {
			var T = logicTarget(el);
			T.logic.rules[parseInt(el.getAttribute('data-rule-i'), 10)].value = el.value;
			commit();
		}
	});

	root.addEventListener('change', function (e) {
		var el = e.target;
		if (el.getAttribute('data-act') === 'status') { S.form.status = el.checked ? 'publish' : 'draft'; commit(true); return; }
		if (el.hasAttribute('data-prop')) {
			if (el.type === 'checkbox' || el.type === 'radio' || el.tagName === 'SELECT' || el.getAttribute('data-prop') === 'key') { onPropInput(el, false); }
			else { commit(true); }
			return;
		}
		if (el.hasAttribute('data-opt-def')) {
			var f = field(S.selected);
			var i = parseInt(el.closest('[data-opt]').getAttribute('data-opt'), 10);
			var multi = el.type === 'checkbox';
			f.options.forEach(function (o, j) {
				if (j === i) { if (el.checked) { o.selected = true; } else { delete o.selected; } }
				else if (!multi) { delete o.selected; }
			});
			commit(true);
			renderCanvas();
			return;
		}
		if (el.hasAttribute('data-opt-flag')) {
			var ff = field(S.selected);
			S.ui[ff.id][el.getAttribute('data-opt-flag')] = el.checked;
			renderPanel();
			return;
		}
		if (el.hasAttribute('data-setting')) {
			var key = el.getAttribute('data-setting');
			var v = el.type === 'checkbox' ? el.checked : el.value;
			if (key === 'confirmation.page') { v = parseInt(v, 10) || 0; }
			set(S.form.settings, key, v);
			commit(true);
			if (el.type === 'checkbox' || el.type === 'radio' || el.tagName === 'SELECT') { renderAll(); }
			return;
		}
		if (el.hasAttribute('data-nprop') && el.type === 'checkbox') {
			var box = el.closest('[data-notif]');
			S.form.settings.notifications[parseInt(box.getAttribute('data-notif'), 10)][el.getAttribute('data-nprop')] = el.checked;
			box.classList.toggle('is-off', el.getAttribute('data-nprop') === 'enabled' && !el.checked);
			commit(true);
			return;
		}
		var L = el.getAttribute('data-logic');
		var R = el.getAttribute('data-rule');
		if (L || (R && el.tagName === 'SELECT')) {
			var T = logicTarget(el);
			if (!T) { return; }
			if (L === 'enabled') {
				T.logic.enabled = el.checked;
				if (el.checked && !T.logic.rules.length) { addRule(T.logic, T.self); }
			} else if (L) {
				T.logic[L] = el.value;
			} else {
				var rule = T.logic.rules[parseInt(el.getAttribute('data-rule-i'), 10)];
				rule[R] = el.value;
				if (R === 'field') { rule.value = ''; }
			}
			commit(true);
			T.redraw();
		}
	});

	// Drag from the palette and reorder on the canvas.
	root.addEventListener('dragstart', function (e) {
		var type = e.target.closest && e.target.closest('.lgfb-type[data-type]');
		var item = e.target.closest && e.target.closest('.lgfb-item');
		if (type) { drag = { type: type.getAttribute('data-type') }; }
		else if (item) { drag = { id: item.getAttribute('data-id') }; item.classList.add('is-dragging'); }
		else { return; }
		e.dataTransfer.effectAllowed = 'copyMove';
		try { e.dataTransfer.setData('text/plain', drag.type || drag.id); } catch (x) { /* IE */ }
		root.classList.add('is-dragging');
	});
	root.addEventListener('dragover', function (e) {
		if (!drag || !e.target.closest('.lgfb-stage')) { return; }
		e.preventDefault();
		e.dataTransfer.dropEffect = drag.type ? 'copy' : 'move';
		if (!$('.lgfb-item')) { $('.lgfb-grid').classList.add('is-over'); return; }
		showMarker(dropIndex(e));
	});
	root.addEventListener('drop', function (e) {
		if (!drag || !e.target.closest('.lgfb-stage')) { return; }
		e.preventDefault();
		var index = $('.lgfb-item') ? dropIndex(e) : 0;
		hideMarker();
		if (drag.type) { addField(drag.type, index); } else { moveTo(drag.id, index); }
		drag = null;
		root.classList.remove('is-dragging');
	});
	root.addEventListener('dragend', function () {
		drag = null;
		hideMarker();
		root.classList.remove('is-dragging');
		$$('.is-dragging').forEach(function (x) { x.classList.remove('is-dragging'); });
		var g = $('.lgfb-grid');
		if (g) { g.classList.remove('is-over'); }
	});

	// Keyboard shortcuts.
	document.addEventListener('keydown', function (e) {
		var mod = e.ctrlKey || e.metaKey;
		var typing = /^(INPUT|TEXTAREA|SELECT)$/.test((e.target.tagName || '')) || e.target.isContentEditable;
		if ((e.key === 'Enter' || e.key === ' ') && e.target.classList && e.target.classList.contains('lgfb-type')) {
			e.preventDefault();
			e.target.click();
			return;
		}
		if (mod && e.key.toLowerCase() === 's') { e.preventDefault(); save(); return; }
		if (e.key === 'Escape') { closeMenus(); return; }
		if (typing) { return; }
		if (mod && e.key.toLowerCase() === 'z') { e.preventDefault(); if (e.shiftKey) { redo(); } else { undo(); } return; }
		if (mod && e.key.toLowerCase() === 'y') { e.preventDefault(); redo(); return; }
		if (S.tab !== 'build' || !S.selected) {
			return;
		}
		if (mod && e.key.toLowerCase() === 'd') { e.preventDefault(); duplicate(S.selected); return; }
		if (e.key === 'Delete' || e.key === 'Backspace') {
			e.preventDefault();
			// eslint-disable-next-line no-alert
			if (window.confirm(t.confirmDelete)) { removeField(S.selected); }
			return;
		}
		if (e.altKey && (e.key === 'ArrowUp' || e.key === 'ArrowDown')) { e.preventDefault(); move(S.selected, e.key === 'ArrowUp' ? -1 : 1); return; }
		if (e.key === 'Enter' && e.target.classList && e.target.classList.contains('lgfb-item')) {
			S.selected = e.target.getAttribute('data-id');
			renderCanvas();
			renderPanel();
			var first = $('.lgfb-panel__body input, .lgfb-panel__body textarea, .lgfb-panel__body select');
			if (first) { first.focus(); }
		}
	});

	window.addEventListener('beforeunload', function (e) {
		if (S.dirty) { e.preventDefault(); e.returnValue = t.leave; return t.leave; }
	});

	shell();
	renderAll();
}());
