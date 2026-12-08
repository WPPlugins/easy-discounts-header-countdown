/**
 * Campaign and rule editors: tabs, conditional fields, repeaters, colour
 * pickers, copy buttons and the live Appearance preview.
 *
 * jQuery is used only because wpColorPicker and WooCommerce's enhanced selects
 * are jQuery plugins; everything else is plain DOM.
 */
(function ($) {
	'use strict';

	var data = window.UBWC_ADMIN || {};

	/* ------------------------------------------------------------------
	 * Field values and show-if conditions
	 * ------------------------------------------------------------------ */

	/*
	 * Inputs are looked up once and cached. On stores whose other plugins add a lot
	 * of admin markup and CSS, repeating these queries (and restyling) on every
	 * keystroke made the editor visibly sluggish.
	 */
	var inputCache = {};

	function clearInputCache() {
		inputCache = {};
	}

	function fieldValue(form, key) {
		if (!inputCache[key]) {
			inputCache[key] = form.querySelectorAll('[name="ubwc[' + key + ']"]');
		}
		var inputs = inputCache[key];
		if (!inputs.length) {
			return null;
		}
		var first = inputs[0];
		if (first.type === 'radio') {
			for (var i = 0; i < inputs.length; i++) {
				if (inputs[i].checked) {
					return inputs[i].value;
				}
			}
			return '';
		}
		if (first.type === 'checkbox') {
			return first.checked ? 'yes' : '';
		}
		return first.value;
	}

	/**
	 * "a=1|2;b=yes||c=x" → (a in [1,2] AND b=yes) OR c=x.
	 */
	function conditionMet(form, expression) {
		var groups = expression.split('||');
		for (var g = 0; g < groups.length; g++) {
			var ok = true;
			var parts = groups[g].split(';');
			for (var p = 0; p < parts.length; p++) {
				var pair = parts[p].split('=');
				if (pair.length !== 2) {
					continue;
				}
				var value = fieldValue(form, pair[0].trim());
				if (value === null || pair[1].split('|').indexOf(value) === -1) {
					ok = false;
					break;
				}
			}
			if (ok) {
				return true;
			}
		}
		return false;
	}

	var conditionRows = null;

	function applyConditions(form) {
		if (!conditionRows) {
			conditionRows = form.querySelectorAll('[data-ubwc-show-if]');
		}
		for (var i = 0; i < conditionRows.length; i++) {
			var hide = !conditionMet(form, conditionRows[i].getAttribute('data-ubwc-show-if'));
			if (conditionRows[i].hidden !== hide) {
				conditionRows[i].hidden = hide;
			}
		}
	}

	/** Write only when something actually changes: every write restyles the page. */
	function setHidden(el, hide) {
		if (el && el.hidden !== hide) {
			el.hidden = hide;
		}
	}

	function setText(el, text) {
		if (el && el.textContent !== text) {
			el.textContent = text;
		}
	}

	function setClass(el, name, on) {
		if (el && el.classList.contains(name) !== on) {
			el.classList.toggle(name, on);
		}
	}

	function setVar(el, name, value) {
		if (el.style.getPropertyValue(name) === value) {
			return;
		}
		if (value) {
			el.style.setProperty(name, value);
		} else {
			el.style.removeProperty(name);
		}
	}

	/* ------------------------------------------------------------------
	 * Tabs
	 * ------------------------------------------------------------------ */

	function initPanel(panel) {
		var id = panel.getAttribute('data-ubwc-panel');
		var tabs = panel.querySelectorAll('[data-ubwc-tab]');
		var sections = panel.querySelectorAll('[data-ubwc-section]');
		var storageKey = 'ubwc_tab_' + id;

		function activate(slug, focus) {
			var found = false;
			for (var i = 0; i < tabs.length; i++) {
				var on = tabs[i].getAttribute('data-ubwc-tab') === slug;
				found = found || on;
				tabs[i].classList.toggle('is-active', on);
				tabs[i].setAttribute('aria-selected', on ? 'true' : 'false');
				tabs[i].tabIndex = on ? 0 : -1;
				if (on && focus) {
					tabs[i].focus();
				}
			}
			if (!found) {
				return false;
			}
			for (var j = 0; j < sections.length; j++) {
				setHidden(sections[j], sections[j].getAttribute('data-ubwc-section') !== slug);
			}
			panel.dispatchEvent(new CustomEvent('ubwc:tab', { detail: slug }));
			try {
				window.sessionStorage.setItem(storageKey, slug);
			} catch (e) {}
			return true;
		}

		for (var i = 0; i < tabs.length; i++) {
			tabs[i].addEventListener('click', function () {
				activate(this.getAttribute('data-ubwc-tab'));
			});
			tabs[i].addEventListener('keydown', function (event) {
				if (event.key !== 'ArrowDown' && event.key !== 'ArrowUp') {
					return;
				}
				event.preventDefault();
				var list = Array.prototype.slice.call(tabs);
				var index = list.indexOf(this) + (event.key === 'ArrowDown' ? 1 : -1);
				index = (index + list.length) % list.length;
				activate(list[index].getAttribute('data-ubwc-tab'), true);
			});
		}

		var remembered = null;
		try {
			remembered = window.sessionStorage.getItem(storageKey);
		} catch (e) {}
		if (!remembered || !activate(remembered)) {
			activate(tabs.length ? tabs[0].getAttribute('data-ubwc-tab') : '');
		}
	}

	/* ------------------------------------------------------------------
	 * Repeaters (expiry actions, quantity tiers)
	 * ------------------------------------------------------------------ */

	function syncActionRow(row) {
		var select = row.querySelector('[data-ubwc-action-type]');
		if (!select) {
			return;
		}
		// A field belongs to the action type it is named after.
		var fields = row.querySelectorAll('[data-ubwc-action-field]');
		for (var i = 0; i < fields.length; i++) {
			fields[i].hidden = fields[i].getAttribute('data-ubwc-action-field') !== select.value;
		}
	}

	function initRepeaters(form) {
		form.addEventListener('click', function (event) {
			var add = event.target.closest('[data-ubwc-add]');
			if (add) {
				event.preventDefault();
				var name = add.getAttribute('data-ubwc-add');
				var template = form.querySelector('template[data-ubwc-template="' + name + '"]');
				var target = form.querySelector('[data-ubwc-repeater="' + name + '"]');
				if (!template || !target) {
					return;
				}
				var html = template.innerHTML.replace(/__i__/g, String(Date.now()));
				if (target.tagName === 'TBODY') {
					var holder = document.createElement('tbody');
					holder.innerHTML = html.trim();
					while (holder.firstChild) {
						target.appendChild(holder.firstChild);
					}
				} else {
					target.insertAdjacentHTML('beforeend', html);
				}
				clearInputCache();
				var rows = target.querySelectorAll('[data-ubwc-row]');
				if (rows.length) {
					syncActionRow(rows[rows.length - 1]);
				}
				return;
			}

			var remove = event.target.closest('[data-ubwc-remove]');
			if (remove) {
				event.preventDefault();
				var row = remove.closest('[data-ubwc-row]');
				if (row) {
					row.parentNode.removeChild(row);
					clearInputCache();
				}
			}
		});

		form.addEventListener('change', function (event) {
			if (event.target.matches('[data-ubwc-action-type]')) {
				syncActionRow(event.target.closest('[data-ubwc-row]'));
			}
		});

		var rows = form.querySelectorAll('.ubwc-action[data-ubwc-row]');
		for (var i = 0; i < rows.length; i++) {
			syncActionRow(rows[i]);
		}
	}

	/* ------------------------------------------------------------------
	 * Copy to clipboard
	 * ------------------------------------------------------------------ */

	function copyText(text, button) {
		function done() {
			if (!button) {
				return;
			}
			var original = button.getAttribute('data-ubwc-label') || button.innerHTML;
			button.setAttribute('data-ubwc-label', original);
			button.classList.add('is-copied');
			if (button.classList.contains('ubwc-copy__btn')) {
				button.textContent = data.copied || 'Copied!';
			}
			window.setTimeout(function () {
				button.classList.remove('is-copied');
				button.innerHTML = original;
			}, 1400);
		}

		if (navigator.clipboard && window.isSecureContext) {
			navigator.clipboard.writeText(text).then(done, function () {});
			return;
		}
		var area = document.createElement('textarea');
		area.value = text;
		area.setAttribute('readonly', '');
		area.style.position = 'absolute';
		area.style.left = '-9999px';
		document.body.appendChild(area);
		area.select();
		try {
			document.execCommand('copy');
			done();
		} catch (e) {}
		document.body.removeChild(area);
	}

	document.addEventListener('click', function (event) {
		var trigger = event.target.closest('[data-ubwc-copy]');
		if (trigger) {
			event.preventDefault();
			copyText(trigger.getAttribute('data-ubwc-copy'), trigger);
		}
	});

	/* ------------------------------------------------------------------
	 * Live Appearance preview
	 * ------------------------------------------------------------------ */

	var VARS = {
		text_color: '--ubwc-ink',
		background_color: '--ubwc-surface',
		digit_color: '--ubwc-digit-color',
		label_color: '--ubwc-label-color',
		headline_color: '--ubwc-headline-color',
		cta_bg: '--ubwc-cta-bg',
		cta_color: '--ubwc-cta-color'
	};
	var SIZES = {
		digit_size: '--ubwc-digit-size',
		label_size: '--ubwc-label-size',
		headline_size: '--ubwc-headline-size'
	};

	// An add-on that adds appearance fields describes how they show in the
	// preview through the `ubwc_admin_script_data` filter:
	//   vars    { field: '--css-variable' }           colour fields
	//   sizes   { field: '--css-variable' }           pixel fields
	//   toggles { field: 'class-when-on' }            yes/no fields
	//   choices { field: { value: 'class' } }         select fields
	var EXTRA = (window.UBWC_ADMIN && window.UBWC_ADMIN.preview) || {};
	var TOGGLES = EXTRA.toggles || {};
	var CHOICES = EXTRA.choices || {};
	function extend(target, source) {
		for (var name in source) {
			if (Object.prototype.hasOwnProperty.call(source, name)) {
				target[name] = source[name];
			}
		}
	}
	extend(VARS, EXTRA.vars || {});
	extend(SIZES, EXTRA.sizes || {});

	function updatePreview(form) {
		var timer = form.querySelector('[data-ubwc-preview] .ubwc-timer');
		if (!timer) {
			return;
		}
		// Nothing to show while the Appearance tab is closed; it catches up on open.
		var section = timer.closest('[data-ubwc-section]');
		if (section && section.hidden) {
			return;
		}
		var key;

		for (key in VARS) {
			if (Object.prototype.hasOwnProperty.call(VARS, key)) {
				var color = fieldValue(form, key);
				setVar(timer, VARS[key], color && /^#[0-9a-f]{3,8}$/i.test(color) ? color : '');
			}
		}
		for (key in SIZES) {
			if (Object.prototype.hasOwnProperty.call(SIZES, key)) {
				var size = parseInt(fieldValue(form, key), 10);
				setVar(timer, SIZES[key], size > 0 ? size + 'px' : '');
			}
		}

		['left', 'center', 'right'].forEach(function (align) {
			setClass(timer, 'ubwc-timer--align-' + align, fieldValue(form, 'align') === align);
		});
		setClass(timer, 'ubwc-timer--no-labels', fieldValue(form, 'show_labels') !== 'yes');
		setClass(timer, 'ubwc-timer--headline-below', fieldValue(form, 'headline_position') === 'below');
		for (key in TOGGLES) {
			if (Object.prototype.hasOwnProperty.call(TOGGLES, key)) {
				setClass(timer, TOGGLES[key], fieldValue(form, key) === 'yes');
			}
		}
		for (key in CHOICES) {
			if (Object.prototype.hasOwnProperty.call(CHOICES, key)) {
				var chosen = fieldValue(form, key);
				for (var option in CHOICES[key]) {
					if (Object.prototype.hasOwnProperty.call(CHOICES[key], option)) {
						setClass(timer, CHOICES[key][option], chosen === option);
					}
				}
			}
		}

		// Units: hide groups, and any separator not sitting between two visible groups.
		var units = form.querySelectorAll('[name="ubwc[units][]"]');
		for (var u = 0; u < units.length; u++) {
			setHidden(timer.querySelector('[data-ubwc-group="' + units[u].value + '"]'), !units[u].checked);
		}
		var digits = timer.querySelector('.ubwc-timer__digits');
		if (digits) {
			var seenVisible = false;
			var children = digits.children;
			for (var c = 0; c < children.length; c++) {
				if (children[c].classList.contains('ubwc-timer__sep')) {
					var next = children[c + 1];
					setHidden(children[c], !seenVisible || !next || next.hidden);
				} else if (!children[c].hidden) {
					seenVisible = true;
				}
			}
		}

		// Labels.
		var labels = timer.querySelectorAll('[data-ubwc-group]');
		for (var l = 0; l < labels.length; l++) {
			var labelEl = labels[l].querySelector('.ubwc-timer__label');
			if (!labelEl) {
				continue;
			}
			if (!labelEl.hasAttribute('data-default')) {
				labelEl.setAttribute('data-default', labelEl.textContent);
			}
			var own = fieldValue(form, 'label_' + labels[l].getAttribute('data-ubwc-group'));
			setText(labelEl, own ? own : labelEl.getAttribute('data-default'));
		}

		// Headline.
		var headline = timer.querySelector('.ubwc-timer__headline');
		if (headline) {
			var text = fieldValue(form, 'headline') || '';
			setText(headline.querySelector('.ubwc-timer__headline-text'), text);
			setHidden(headline, text === '');
		}

		// Call to action.
		var ctaWrap = timer.querySelector('.ubwc-timer__cta-wrap');
		if (ctaWrap) {
			setText(ctaWrap.querySelector('.ubwc-timer__cta'), fieldValue(form, 'cta_text') || 'Shop now');
			setHidden(ctaWrap, fieldValue(form, 'cta_enabled') !== 'yes');
		}
	}

	/* ------------------------------------------------------------------
	 * Boot
	 * ------------------------------------------------------------------ */

	$(function () {
		var form = document.getElementById('post') || document.querySelector('.ubwc-settings__form');
		var panels = document.querySelectorAll('[data-ubwc-panel]');
		if (!form) {
			for (var p = 0; p < panels.length; p++) {
				initPanel(panels[p]);
			}
			return;
		}

		// Coalesce bursts of input (typing, dragging a colour) into one update. A
		// timeout rather than requestAnimationFrame, which never fires in a
		// background tab and would leave the form's conditions stale there.
		var queued = false;
		var later = function (fn) {
			window.setTimeout(fn, 16);
		};
		var refresh = function () {
			if (queued) {
				return;
			}
			queued = true;
			later(function () {
				queued = false;
				applyConditions(form);
				updatePreview(form);
			});
		};

		/*
		 * Colour pickers are built only when their controls first become visible.
		 * A campaign has more than a dozen of them, and building them all on load
		 * made the editor slow to open on busy admin screens.
		 */
		var initPickers = function (scope) {
			if (!$.fn.wpColorPicker || !scope) {
				return;
			}
			$(scope)
				.find('input.ubwc-color')
				.not(':disabled')
				.filter(function () {
					return !$(this).closest('.wp-picker-container').length && null !== this.offsetParent;
				})
				.wpColorPicker({
					change: function (event, ui) {
						event.target.value = ui.color.toString();
						refresh();
					},
					clear: refresh
				});
		};

		for (var i = 0; i < panels.length; i++) {
			panels[i].addEventListener('ubwc:tab', function (event) {
				var section = this.querySelector('[data-ubwc-section="' + event.detail + '"]');
				refresh();
				later(function () {
					initPickers(section);
				});
			});
			initPanel(panels[i]);
		}

		form.addEventListener(
			'toggle',
			function (event) {
				if (event.target.matches && event.target.matches('details.ubwc-group') && event.target.open) {
					initPickers(event.target);
				}
			},
			true
		);

		initRepeaters(form);
		form.addEventListener('change', function (event) {
			refresh();
			// A field that just appeared may hold a colour picker.
			later(function () {
				initPickers(event.target.closest('[data-ubwc-section]'));
			});
		});
		form.addEventListener('input', refresh);
		refresh();
	});
})(jQuery);
