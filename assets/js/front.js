/* Legba Form – front end: conditional logic, steps, live validation, masks, file drop,
 * AJAX submission. No dependency. The server repeats every check. */
(function () {
	'use strict';

	var cfg = window.lgfFront || { rest: '', nonce: '', i18n: {} };
	var t = cfg.i18n || {};

	function each(list, fn) { Array.prototype.forEach.call(list || [], fn); }
	function closest(el, sel) { return el && el.closest ? el.closest(sel) : null; }
	function fmt(s) { var a = arguments, i = 0; return String(s || '').replace(/%(\d\$)?[sd]/g, function () { i++; return a[i] !== undefined ? a[i] : ''; }); }
	function emit(el, name, detail) {
		var ev;
		try { ev = new CustomEvent(name, { bubbles: true, detail: detail }); } catch (e) { ev = document.createEvent('CustomEvent'); ev.initCustomEvent(name, true, false, detail); }
		el.dispatchEvent(ev);
	}

	/* ---------- Conditional logic (mirror of LegbaForm\Logic) ---------- */

	function norm(s) { return String(s).trim().toLowerCase(); }
	function num(s) { s = String(s).replace(',', '.'); return s !== '' && !isNaN(s) ? parseFloat(s) : null; }

	function ruleMatches(rule, actual) {
		var items = (Array.isArray(actual) ? actual : (actual === '' || actual === null || actual === undefined ? [] : [actual]))
			.filter(function (x) { return x !== '' && x !== null && typeof x !== 'object'; }).map(norm);
		var want = norm(rule.value || '');
		var some = function (fn) { return items.some(fn); };
		switch (rule.op) {
			case 'empty': return !items.length;
			case 'not_empty': return items.length > 0;
			case 'is': return items.indexOf(want) > -1;
			case 'is_not': return items.indexOf(want) === -1;
			case 'contains': return want !== '' && some(function (i) { return i.indexOf(want) > -1; });
			case 'not_contains': return !(want !== '' && some(function (i) { return i.indexOf(want) > -1; }));
			case 'starts': return want !== '' && some(function (i) { return i.indexOf(want) === 0; });
			case 'ends': return want !== '' && some(function (i) { return i.slice(-want.length) === want; });
			case 'gt':
			case 'lt':
				var a = items.length ? num(items[0]) : null, b = num(want);
				if (a === null || b === null) { return false; }
				return rule.op === 'gt' ? a > b : a < b;
		}
		return false;
	}

	function conditionsMet(logic, values) {
		if (!logic || !logic.enabled) { return true; }
		var any = logic.match === 'any';
		for (var i = 0; i < logic.rules.length; i++) {
			var r = logic.rules[i];
			var ok = ruleMatches(r, values.hasOwnProperty(r.field) ? values[r.field] : '');
			if (any && ok) { return true; }
			if (!any && !ok) { return false; }
		}
		return !any;
	}

	function visible(logic, values) {
		if (!logic || !logic.enabled) { return true; }
		var met = conditionsMet(logic, values);
		return logic.action === 'hide' ? !met : met;
	}

	// Add-ons register validators and value readers for their own field types.
	var validators = {};
	window.LegbaForm = { ruleMatches: ruleMatches, conditionsMet: conditionsMet, visible: visible, validators: validators, i18n: t };

	/* ---------- Values ---------- */

	function fieldValue(wrap) {
		var type = wrap.getAttribute('data-type');
		var inputs = wrap.querySelectorAll('input, select, textarea');
		var out = [];
		if (type === 'hidden' && wrap.tagName === 'INPUT') { return wrap.value; }
		each(inputs, function (el) {
			if (el.classList.contains('lgf-other-input')) { return; }
			if (el.type === 'radio' || el.type === 'checkbox') {
				if (el.checked) { out.push(el.value === '__other' ? otherText(wrap) : el.value); }
			} else if (el.type === 'file') {
				each(el.files, function (f) { out.push(f.name); });
			} else if (el.tagName === 'SELECT' && el.multiple) {
				each(el.selectedOptions, function (o) { out.push(o.value); });
			} else if (el.value !== '') {
				out.push(el.value);
			}
		});
		if (wrap.hasAttribute('data-multi') || type === 'checkbox' || type === 'name' || type === 'address' || type === 'file' || (type === 'select' && out.length > 1)) { return out; }
		return out.length ? out[0] : '';
	}

	function otherText(wrap) {
		var o = wrap.querySelector('.lgf-other-input');
		return o && o.value.trim() !== '' ? o.value : 'other';
	}

	/* ---------- Masks ---------- */

	var masks = {
		postal_ca: function (v) { v = v.toUpperCase().replace(/[^A-Z0-9]/g, '').slice(0, 6); return v.length > 3 ? v.slice(0, 3) + ' ' + v.slice(3) : v; },
		zip_us: function (v) { v = v.replace(/\D/g, '').slice(0, 9); return v.length > 5 ? v.slice(0, 5) + '-' + v.slice(5) : v; },
		nas: function (v) { v = v.replace(/\D/g, '').slice(0, 9); return v.replace(/^(\d{3})(\d{1,3})?(\d{1,3})?$/, function (m, a, b, c) { return [a, b, c].filter(Boolean).join(' '); }); },
		phone_na: function (v) {
			var d = v.replace(/\D/g, '');
			if (d.length === 11 && d[0] === '1') { d = d.slice(1); }
			d = d.slice(0, 10);
			if (d.length < 4) { return d; }
			if (d.length < 7) { return '(' + d.slice(0, 3) + ') ' + d.slice(3); }
			return '(' + d.slice(0, 3) + ') ' + d.slice(3, 6) + '-' + d.slice(6);
		},
		phone_intl: function (v) { return v.replace(/[^\d+ ()-]/g, '').replace(/(?!^)\+/g, '').slice(0, 20); }
	};

	function customMask(pattern, v) {
		var raw = v.replace(/[^A-Za-z0-9]/g, ''), out = '', j = 0;
		for (var i = 0; i < pattern.length && j < raw.length; i++) {
			var p = pattern[i], c = raw[j];
			if (p === '9') { if (/\d/.test(c)) { out += c; j++; } else { j++; i--; } }
			else if (p === 'A') { if (/[A-Za-z]/.test(c)) { out += c.toUpperCase(); j++; } else { j++; i--; } }
			else if (p === '*') { out += c; j++; }
			else { out += p; }
		}
		return out;
	}

	function applyMask(el) {
		var m = el.getAttribute('data-mask');
		if (!m || el.value === '') { return; }
		var before = el.value;
		var after = m === 'custom' ? customMask(el.getAttribute('data-mask-pattern') || '', before) : (masks[m] ? masks[m](before) : before);
		if (after !== before) { el.value = after; }
	}

	/* ---------- Validation ---------- */

	var reEmail = /^[^\s@]+@[^\s@]+\.[^\s@]{2,}$/;
	var reUrl = /^https?:\/\/[^\s.]+\.[^\s]{2,}/i;

	function isHidden(wrap) {
		var step = closest(wrap, '.lgf-step');
		return wrap.classList.contains('lgf-is-hidden') || !!(step && step.classList.contains('lgf-step--skipped'));
	}

	function validateField(wrap) {
		var type = wrap.getAttribute('data-type');
		var custom = wrap.getAttribute('data-error');
		var required = wrap.classList.contains('is-required');
		var v = fieldValue(wrap);
		var empty = Array.isArray(v) ? !v.length : String(v).trim() === '';
		var input = wrap.querySelector('input:not([type=hidden]), select, textarea');
		if (type === 'consent') { empty = !wrap.querySelector('input').checked; }
		if (validators[type]) {
			var own = validators[type](wrap, v, empty, required);
			if (own !== undefined && own !== null) { return own === '' ? '' : (custom && empty ? custom : own); }
		}
		if (empty) { return required ? (custom || t.required) : ''; }
		switch (type) {
			case 'email': return reEmail.test(String(v).trim()) ? '' : t.email;
			case 'url': return reUrl.test(String(v).trim()) ? '' : t.url;
			case 'phone':
				var d = String(v).replace(/\D/g, '');
				return d.length >= 7 && d.length <= 15 ? '' : t.phone;
			case 'number':
			case 'range':
				var n = num(v);
				if (n === null) { return t.number; }
				if (input.min !== '' && n < parseFloat(input.min)) { return fmt(t.min, input.min); }
				if (input.max !== '' && n > parseFloat(input.max)) { return fmt(t.max, input.max); }
				return '';
			case 'text':
			case 'textarea':
				var min = parseInt(wrap.getAttribute('data-minlength') || '0', 10);
				if (min && String(v).length < min) { return t.short; }
				if (input.pattern) {
					try { if (!new RegExp('^(?:' + input.pattern + ')$', 'u').test(v)) { return custom || t.pattern; } } catch (e) { /* invalid user pattern: the server decides */ }
				}
				var mk = input.getAttribute('data-mask');
				var checks = { postal_ca: /^[A-Za-z]\d[A-Za-z][ -]?\d[A-Za-z]\d$/, zip_us: /^\d{5}(-\d{4})?$/, nas: /^\d{3}[ -]?\d{3}[ -]?\d{3}$/ };
				if (checks[mk] && !checks[mk].test(v)) { return t.pattern; }
				return '';
			case 'checkbox':
				var lo = parseInt(wrap.getAttribute('data-min-choices') || '0', 10), hi = parseInt(wrap.getAttribute('data-max-choices') || '0', 10);
				if (lo && v.length < lo) { return t.few; }
				if (hi && v.length > hi) { return t.many; }
				return '';
			case 'date':
				if (input.min && v < input.min) { return t.early; }
				if (input.max && v > input.max) { return t.late; }
				if (input.getAttribute('data-no-weekends')) {
					var day = new Date(v + 'T12:00:00Z').getUTCDay();
					if (day === 0 || day === 6) { return t.weekday; }
				}
				return '';
			case 'name':
				var first = wrap.querySelector('[name$="[first]"]'), last = wrap.querySelector('[name$="[last]"]');
				if (required && first && last && (first.value.trim() === '' || last.value.trim() === '')) { return t.name; }
				return '';
			case 'address':
				var miss = false;
				each(wrap.querySelectorAll('[required]'), function (el) { if (el.value.trim() === '') { miss = true; } });
				return miss ? (custom || t.required) : '';
			case 'file':
				return fileError(wrap);
		}
		return '';
	}

	function fileError(wrap) {
		var drop = wrap.querySelector('.lgf-drop'), input = wrap.querySelector('input[type=file]');
		if (!drop || !input) { return ''; }
		var max = parseFloat(drop.getAttribute('data-max-size') || '5') * 1048576;
		var count = parseInt(drop.getAttribute('data-max-files') || '1', 10);
		var accept = (input.getAttribute('accept') || '').toLowerCase().split(',').filter(Boolean);
		if (input.files.length > count) { return t.tooMany; }
		for (var i = 0; i < input.files.length; i++) {
			var f = input.files[i];
			if (f.size > max) { return t.tooBig; }
			var ext = '.' + f.name.split('.').pop().toLowerCase();
			if (accept.length && accept.indexOf(ext) === -1) { return t.type; }
		}
		return '';
	}

	function showError(wrap, msg) {
		var box = wrap.querySelector('.lgf-error');
		var inputs = wrap.querySelectorAll('input:not([type=hidden]), select, textarea');
		wrap.classList.toggle('is-invalid', !!msg);
		var v = fieldValue(wrap);
		wrap.classList.toggle('is-valid', !msg && wrap.classList.contains('is-touched') && (Array.isArray(v) ? v.length > 0 : String(v).trim() !== ''));
		each(inputs, function (el) { if (msg) { el.setAttribute('aria-invalid', 'true'); } else { el.removeAttribute('aria-invalid'); } });
		if (box) { box.textContent = msg || ''; box.hidden = !msg; }
	}

	function checkField(wrap) {
		if (isHidden(wrap)) { showError(wrap, ''); return true; }
		var msg = validateField(wrap);
		showError(wrap, msg);
		return !msg;
	}

	/* ---------- Files ---------- */

	function setupDrop(drop) {
		var input = drop.querySelector('input[type=file]');
		var list = drop.querySelector('.lgf-drop__list');
		var canEdit = typeof DataTransfer !== 'undefined';
		function render() {
			list.innerHTML = '';
			each(input.files, function (f, i) {
				var li = document.createElement('li');
				var size = f.size > 1048576 ? (f.size / 1048576).toFixed(1) + ' MB' : Math.max(1, Math.round(f.size / 1024)) + ' KB';
				li.innerHTML = '<span class="lgf-drop__name"></span><span class="lgf-drop__size"></span>';
				li.firstChild.textContent = f.name;
				li.children[1].textContent = size;
				if (canEdit) {
					var b = document.createElement('button');
					b.type = 'button'; b.className = 'lgf-drop__remove'; b.textContent = '×';
					b.setAttribute('aria-label', (t.remove || 'Remove') + ' ' + f.name);
					b.addEventListener('click', function (e) {
						e.preventDefault(); e.stopPropagation();
						var dt = new DataTransfer();
						each(input.files, function (g, j) { if (j !== i) { dt.items.add(g); } });
						input.files = dt.files;
						render();
						input.dispatchEvent(new Event('change', { bubbles: true }));
					});
					li.appendChild(b);
				}
				list.appendChild(li);
			});
			drop.classList.toggle('has-files', input.files.length > 0);
		}
		['dragenter', 'dragover'].forEach(function (n) { drop.addEventListener(n, function (e) { e.preventDefault(); drop.classList.add('is-over'); }); });
		['dragleave', 'drop'].forEach(function (n) { drop.addEventListener(n, function () { drop.classList.remove('is-over'); }); });
		drop.addEventListener('drop', function (e) {
			e.preventDefault();
			if (!e.dataTransfer || !e.dataTransfer.files.length) { return; }
			if (canEdit && input.multiple) {
				var dt = new DataTransfer();
				each(input.files, function (f) { dt.items.add(f); });
				each(e.dataTransfer.files, function (f) { dt.items.add(f); });
				input.files = dt.files;
			} else {
				input.files = e.dataTransfer.files;
			}
			render();
			input.dispatchEvent(new Event('change', { bubbles: true }));
		});
		input.addEventListener('change', render);
	}

	/* ---------- Form ---------- */

	function Form(form) {
		this.form = form;
		this.root = closest(form, '.lgf');
		this.conf = {};
		try { this.conf = JSON.parse(form.getAttribute('data-lgf') || '{}'); } catch (e) { this.conf = {}; }
		this.steps = Array.prototype.slice.call(form.querySelectorAll('.lgf-step'));
		this.current = 0;
		this.started = false;
		this.busy = false;
		this.init();
	}

	Form.prototype.fields = function (scope) {
		return Array.prototype.slice.call((scope || this.form).querySelectorAll('[data-id][data-type]'));
	};

	Form.prototype.values = function () {
		var vals = {};
		this.fields().forEach(function (w) { vals[w.getAttribute('data-id')] = fieldValue(w); });
		return vals;
	};

	Form.prototype.applyLogic = function () {
		var vals = this.values();
		var self = this;
		// Steps first: a hidden step hides its fields (and they count as empty).
		this.steps.forEach(function (step) {
			var logic = null;
			try { logic = JSON.parse(step.getAttribute('data-logic') || 'null'); } catch (e) { logic = null; }
			var on = visible(logic, vals);
			step.classList.toggle('lgf-step--skipped', !on);
			if (!on) { self.fields(step).forEach(function (w) { vals[w.getAttribute('data-id')] = ''; }); }
		});
		this.fields().forEach(function (w) {
			var raw = w.getAttribute('data-logic');
			var step = closest(w, '.lgf-step');
			var on = !(step && step.classList.contains('lgf-step--skipped'));
			if (raw) {
				var logic = null;
				try { logic = JSON.parse(raw); } catch (e) { logic = null; }
				on = on && visible(logic, vals);
			}
			if (!on) { vals[w.getAttribute('data-id')] = ''; }
			if (raw) {
				var was = !w.classList.contains('lgf-is-hidden');
				w.classList.toggle('lgf-is-hidden', !on);
				if (w.tagName !== 'INPUT') { w.hidden = !on; }
				if (on && !was) { w.classList.add('lgf-appear'); setTimeout(function () { w.classList.remove('lgf-appear'); }, 400); }
				if (!on) { showError(w, ''); }
			}
		});
		this.updateProgress();
		emit(this.form, 'lgf:change', { values: vals });
	};

	Form.prototype.activeSteps = function () {
		return this.steps.filter(function (s) { return !s.classList.contains('lgf-step--skipped'); });
	};

	Form.prototype.updateProgress = function () {
		var box = this.root ? this.root.querySelector('[data-lgf-progress]') : null;
		var active = this.activeSteps();
		var pos = active.indexOf(this.steps[this.current]) + 1;
		var total = active.length;
		var self = this;
		this.steps.forEach(function (s, i) {
			var isLast = active.indexOf(s) === total - 1;
			var next = s.querySelector('[data-lgf-next]');
			var submit = s.querySelector('.lgf-submit');
			// When the following steps are all skipped, this step sends the form.
			if (next && isLast && i === self.current) { s.classList.add('lgf-step--final'); } else { s.classList.remove('lgf-step--final'); }
			if (submit) { submit.hidden = false; }
		});
		if (!box || total < 1) { return; }
		var pct = Math.round(pos / total * 100);
		var bar = box.querySelector('.lgf-progress__track span');
		if (bar) {
			bar.style.width = pct + '%';
			box.querySelector('.lgf-progress__track').setAttribute('aria-valuenow', pct);
			var txt = box.querySelector('[data-lgf-progress-text]');
			if (txt) { txt.textContent = fmt(t.step, pos, total); }
			var p = box.querySelector('[data-lgf-progress-pct]');
			if (p) { p.textContent = pct + ' %'; }
		}
		each(box.querySelectorAll('li[data-step]'), function (li) {
			var idx = parseInt(li.getAttribute('data-step'), 10);
			var step = self.steps[idx];
			li.hidden = step.classList.contains('lgf-step--skipped');
			li.classList.toggle('is-active', idx === self.current);
			li.classList.toggle('is-done', idx < self.current);
		});
	};

	Form.prototype.validateStep = function (step) {
		var ok = true, first = null;
		this.fields(step).forEach(function (w) {
			if (w.tagName === 'INPUT') { return; }
			w.classList.add('is-touched');
			if (!checkField(w)) { ok = false; first = first || w; }
		});
		if (first) {
			var el = first.querySelector('input:not([type=hidden]), select, textarea');
			first.scrollIntoView({ behavior: 'smooth', block: 'center' });
			if (el) { setTimeout(function () { el.focus({ preventScroll: true }); }, 300); }
		}
		return ok;
	};

	Form.prototype.go = function (index, back) {
		var step = this.steps[index];
		if (!step) { return; }
		var old = this.steps[this.current];
		old.hidden = true; old.classList.remove('is-active');
		step.hidden = false; step.classList.add('is-active');
		step.classList.remove('lgf-from-left', 'lgf-from-right');
		void step.offsetWidth;
		step.classList.add(back ? 'lgf-from-left' : 'lgf-from-right');
		this.current = index;
		this.updateProgress();
		if (this.conf.scroll !== false && this.root) {
			var top = this.root.getBoundingClientRect().top + window.pageYOffset - 90;
			if (top < window.pageYOffset) { window.scrollTo({ top: top, behavior: 'smooth' }); }
		}
		var focus = step.querySelector('input:not([type=hidden]), select, textarea');
		if (focus) { setTimeout(function () { focus.focus({ preventScroll: true }); }, 250); }
		emit(this.form, 'lgf:step', { step: index });
	};

	Form.prototype.next = function () {
		if (!this.validateStep(this.steps[this.current])) { return; }
		for (var i = this.current + 1; i < this.steps.length; i++) {
			if (!this.steps[i].classList.contains('lgf-step--skipped')) { this.go(i, false); return; }
		}
		this.submit();
	};

	Form.prototype.prev = function () {
		for (var i = this.current - 1; i >= 0; i--) {
			if (!this.steps[i].classList.contains('lgf-step--skipped')) { this.go(i, true); return; }
		}
	};

	Form.prototype.beacon = function (kind) {
		if (!cfg.rest || !this.conf.id) { return; }
		var body = new FormData();
		body.append('form', this.conf.id);
		body.append('kind', kind);
		try {
			if (navigator.sendBeacon) { navigator.sendBeacon(cfg.rest + 'view', body); return; }
		} catch (e) { /* fall back to fetch */ }
		fetch(cfg.rest + 'view', { method: 'POST', body: body, credentials: 'same-origin', keepalive: true }).catch(function () {});
	};

	Form.prototype.message = function (text, kind) {
		var box = this.form.querySelector('.lgf-message');
		if (!box) { return; }
		box.className = 'lgf-message lgf-notice lgf-notice--' + (kind || 'error');
		box.textContent = text || '';
		box.hidden = !text;
	};

	Form.prototype.submit = function () {
		var self = this;
		if (this.busy) { return; }
		var all = true, firstStep = -1;
		this.steps.forEach(function (s, i) {
			if (s.classList.contains('lgf-step--skipped')) { return; }
			self.fields(s).forEach(function (w) {
				if (w.tagName === 'INPUT') { return; }
				w.classList.add('is-touched');
				if (!checkField(w)) { all = false; if (firstStep < 0) { firstStep = i; } }
			});
		});
		if (!all) {
			if (firstStep !== this.current) { this.go(firstStep, firstStep < this.current); }
			this.validateStep(this.steps[firstStep]);
			this.message(t.fix);
			return;
		}
		if (!window.fetch || !window.FormData) { this.form.submit(); return; }
		this.busy = true;
		this.form.classList.add('is-sending');
		var btn = this.form.querySelector('.lgf-step.is-active .lgf-submit') || this.form.querySelector('.lgf-submit');
		if (btn) { btn.disabled = true; btn.setAttribute('aria-busy', 'true'); }
		this.message('');
		var data = new FormData(this.form);
		// Answers of hidden fields are not sent (the server ignores them anyway).
		this.fields().forEach(function (w) {
			if (w.classList.contains('lgf-is-hidden') || isHidden(w)) {
				var key = w.getAttribute('data-key');
				['lgf[' + key + ']', 'lgf[' + key + '][]', 'legba_form_file_' + key + '[]'].forEach(function (n) { data.delete(n); });
			}
		});
		emit(this.form, 'lgf:beforesend', { data: data });
		var headers = {};
		if (cfg.nonce) { headers['X-WP-Nonce'] = cfg.nonce; }
		var send = function () {
			return fetch(cfg.rest + 'submit', { method: 'POST', body: data, credentials: 'same-origin', headers: headers })
				.then(function (r) { return r.json().catch(function () { return { ok: false, message: t.network, errors: {} }; }); });
		};
		send()
			.then(function (res) {
				// Page served from a cache with a nonce that is too old: get a fresh one and send again, once.
				if (!res || res.ok || res.code !== 'nonce') { return res; }
				return fetch(cfg.rest + 'nonce', { credentials: 'same-origin', headers: headers, cache: 'no-store' })
					.then(function (r) { return r.json(); })
					.then(function (n) {
						if (!n || !n.nonce) { return res; }
						data.set('legba_form_nonce', n.nonce);
						var input = self.form.querySelector('input[name="legba_form_nonce"]');
						if (input) { input.value = n.nonce; }
						return send();
					})
					.catch(function () { return res; });
			})
			.then(function (res) { self.done(res); })
			.catch(function () { self.done({ ok: false, message: t.network, errors: {} }); });
	};

	Form.prototype.done = function (res) {
		var self = this;
		this.busy = false;
		this.form.classList.remove('is-sending');
		each(this.form.querySelectorAll('.lgf-submit'), function (b) { b.disabled = false; b.removeAttribute('aria-busy'); });
		if (res && res.ok) {
			emit(this.form, 'lgf:success', res);
			if (res.redirect) { window.location.href = res.redirect; return; }
			var box = document.createElement('div');
			box.className = 'lgf-confirmation';
			box.setAttribute('role', 'status');
			box.setAttribute('tabindex', '-1');
			box.innerHTML = res.html || '';
			if (res.hide !== false) {
				var prog = this.root.querySelector('[data-lgf-progress]');
				if (prog) { prog.remove(); }
				this.form.replaceWith(box);
			} else {
				this.form.parentNode.insertBefore(box, this.form);
				this.form.reset();
				this.go(0, true);
				this.applyLogic();
				each(this.form.querySelectorAll('.lgf-drop__list'), function (l) { l.innerHTML = ''; });
			}
			box.focus({ preventScroll: true });
			var top = box.getBoundingClientRect().top + window.pageYOffset - 100;
			if (top < window.pageYOffset) { window.scrollTo({ top: top, behavior: 'smooth' }); }
			return;
		}
		if (window.turnstile && this.form.querySelector('.cf-turnstile')) { try { window.turnstile.reset(this.form.querySelector('.cf-turnstile')); } catch (e) { /* ignore */ } }
		var errors = (res && res.errors) || {};
		var firstStep = -1;
		Object.keys(errors).forEach(function (key) {
			var w = self.form.querySelector('[data-key="' + key.replace(/"/g, '') + '"]');
			if (!w) { return; }
			showError(w, errors[key]);
			var s = self.steps.indexOf(closest(w, '.lgf-step'));
			if (firstStep < 0 || (s > -1 && s < firstStep)) { firstStep = s; }
		});
		if (firstStep > -1 && firstStep !== this.current) { this.go(firstStep, true); }
		this.message((res && res.message) || t.network);
	};

	/* Campaign of the visit (first page of the session), sent with the answers. */
	Form.prototype.utm = function () {
		var data = null;
		try { data = JSON.parse(sessionStorage.getItem('lgf_utm') || 'null'); } catch (e) { data = null; }
		if (!data) {
			data = {};
			var q = new URLSearchParams(window.location.search);
			['source', 'medium', 'campaign', 'term', 'content'].forEach(function (k) { if (q.get('utm_' + k)) { data[k] = q.get('utm_' + k).slice(0, 120); } });
			try {
				var ref = document.referrer ? new URL(document.referrer).hostname : '';
				if (ref && ref !== window.location.hostname) { data.referrer_host = ref; }
			} catch (e) { /* ignore */ }
			try { sessionStorage.setItem('lgf_utm', JSON.stringify(data)); } catch (e) { /* private mode */ }
		}
		var form = this.form;
		Object.keys(data).forEach(function (k) {
			var i = document.createElement('input');
			i.type = 'hidden';
			i.name = 'lgf[_utm][' + k + ']';
			i.value = data[k];
			form.appendChild(i);
		});
	};

	Form.prototype.init = function () {
		var self = this, form = this.form;
		form.classList.add('lgf-js');
		this.utm();

		form.addEventListener('submit', function (e) { e.preventDefault(); self.submit(); });
		form.addEventListener('click', function (e) {
			if (closest(e.target, '[data-lgf-next]')) { e.preventDefault(); self.next(); }
			if (closest(e.target, '[data-lgf-prev]')) { e.preventDefault(); self.prev(); }
		});
		form.addEventListener('keydown', function (e) {
			if (e.key !== 'Enter' || e.target.tagName === 'TEXTAREA' || e.target.tagName === 'BUTTON') { return; }
			var step = self.steps[self.current];
			if (step && step.querySelector('[data-lgf-next]') && !step.classList.contains('lgf-step--final')) { e.preventDefault(); self.next(); }
		});

		var onChange = function (e) {
			var el = e.target;
			if (!self.started) { self.started = true; self.beacon('start'); }
			if (el.hasAttribute && el.hasAttribute('data-mask') && e.type === 'input') { applyMask(el); }
			var wrap = closest(el, '[data-type]');
			if (el.matches && el.matches('[data-lgf-other], input[type=radio], input[type=checkbox]') && wrap) {
				var other = wrap.querySelector('.lgf-other-input');
				var on = wrap.querySelector('[data-lgf-other]');
				if (other && on) { other.hidden = !on.checked; if (on.checked && el === on) { other.focus(); } }
			}
			if (el.type === 'range') {
				var out = closest(el, '.lgf-range').querySelector('output');
				if (out) { out.textContent = (out.getAttribute('data-prefix') || '') + el.value + (out.getAttribute('data-suffix') || ''); }
			}
			if (wrap) {
				var counter = wrap.querySelector('.lgf-counter');
				if (counter && (el.tagName === 'TEXTAREA' || el.type === 'text')) { counter.textContent = el.value.length + ' / ' + counter.getAttribute('data-max'); counter.classList.toggle('is-near', el.value.length > 0.9 * parseInt(counter.getAttribute('data-max'), 10)); }
				if (wrap.classList.contains('is-invalid') || (e.type === 'change' && wrap.classList.contains('is-touched'))) { checkField(wrap); }
			}
			self.applyLogic();
		};
		form.addEventListener('input', onChange);
		form.addEventListener('change', onChange);
		form.addEventListener('focusout', function (e) {
			var wrap = closest(e.target, '[data-type]');
			if (!wrap || wrap.tagName === 'INPUT') { return; }
			setTimeout(function () {
				if (wrap.contains(document.activeElement)) { return; }
				var v = fieldValue(wrap);
				if ((Array.isArray(v) ? v.length : String(v) !== '') || wrap.classList.contains('is-touched')) { wrap.classList.add('is-touched'); checkField(wrap); }
			}, 0);
		});

		each(form.querySelectorAll('.lgf-drop'), setupDrop);
		each(form.querySelectorAll('[data-mask]'), applyMask);
		each(form.querySelectorAll('input[type=range]'), function (r) { r.dispatchEvent(new Event('input', { bubbles: true })); });
		this.started = false;
		this.applyLogic();

		if ('IntersectionObserver' in window) {
			var io = new IntersectionObserver(function (entries) {
				if (entries[0].isIntersecting) { self.beacon('view'); io.disconnect(); }
			}, { threshold: 0.3 });
			io.observe(form);
		} else {
			this.beacon('view');
		}
	};

	function boot() {
		each(document.querySelectorAll('.lgf-form[data-lgf]'), function (f) {
			if (!f.lgf) { f.lgf = new Form(f); }
		});
	}
	if (document.readyState === 'loading') { document.addEventListener('DOMContentLoaded', boot); } else { boot(); }
	window.LegbaForm.boot = boot;
	window.LegbaForm.value = fieldValue;
	window.LegbaForm.check = checkField;
	window.LegbaForm.showError = showError;
	window.LegbaForm.isHidden = isHidden;
	window.LegbaForm.emit = emit;
}());
