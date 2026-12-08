/**
 * Countdown timer driver.
 *
 * Each `.ubwc-timer` element carries:
 *   data-ubwc-timer    : campaign id
 *   data-ubwc-deadline : UTC unix timestamp (seconds) when the countdown ends
 *   data-ubwc-start    : UTC unix timestamp when the window opened (optional)
 *   data-ubwc-actions  : JSON list of expiry actions to run live
 *   data-ubwc-message  : text for the "display a message" action
 *   data-ubwc-eg       : evergreen start, so the browser can keep it in a cookie
 *                        when the server could not (a page-builder render)
 *   data-ubwc-restart  : evergreen duration, when it restarts immediately
 *
 * The server/client clock offset is measured once per page load so a visitor's
 * wrong system clock doesn't misalign the countdown.
 *
 * Accessibility: the digits are aria-hidden and a separate status line updates
 * at most once a minute. A per-second live region makes a page unusable with a
 * screen reader.
 *
 * ES5-safe on purpose: no build step, no polyfills, no jQuery.
 */
(function () {
	'use strict';

	var URGENT_FRACTION = 0.15; // Last 15% of the window.
	var URGENT_SECONDS = 300; // ...or the last 5 minutes, whichever hits first.
	var UNIT_SECONDS = { days: 86400, hours: 3600, minutes: 60, seconds: 1 };
	var UNIT_ORDER = ['days', 'hours', 'minutes', 'seconds'];

	var config = window.UBWC_PUBLIC || {};
	var serverOffsetMs = 0;
	if (typeof config.serverTime !== 'undefined') {
		var serverMs = parseInt(config.serverTime, 10) * 1000;
		if (!isNaN(serverMs) && serverMs > 0) {
			serverOffsetMs = serverMs - Date.now();
		}
	}

	var strings = config.i18n || {};

	function t(key, fallback) {
		return typeof strings[key] === 'string' ? strings[key] : fallback;
	}

	function pad2(n) {
		n = Math.max(0, parseInt(n, 10) || 0);
		return n < 10 ? '0' + n : String(n);
	}

	function nowMs() {
		return Date.now() + serverOffsetMs;
	}

	function unit(count, key) {
		// Singular and plural are separate strings so translators can supply both.
		var singular = t(key + 'One', key.replace(/s$/, ''));
		var plural = t(key, key);
		return count + ' ' + (1 === count ? singular : plural);
	}

	function describe(totalSeconds) {
		var days = Math.floor(totalSeconds / 86400);
		var hours = Math.floor((totalSeconds % 86400) / 3600);
		var minutes = Math.floor((totalSeconds % 3600) / 60);
		var chunks = [];
		if (days > 0) {
			chunks.push(unit(days, 'days'));
		}
		if (days > 0 || hours > 0) {
			chunks.push(unit(hours, 'hours'));
		}
		chunks.push(unit(minutes, 'minutes'));
		return t('remaining', '%s remaining').replace('%s', chunks.join(', '));
	}

	function setCookie(name, value, maxAgeSeconds) {
		var parts = [name + '=' + encodeURIComponent(value), 'path=' + (config.cookiePath || '/'), 'SameSite=Lax'];
		if (maxAgeSeconds) {
			parts.push('max-age=' + maxAgeSeconds);
		}
		if (config.cookieDomain) {
			parts.push('domain=' + config.cookieDomain);
		}
		if (config.secure) {
			parts.push('Secure');
		}
		document.cookie = parts.join('; ');
	}

	function getCookie(name) {
		var match = document.cookie.match(new RegExp('(?:^|; )' + name.replace(/[.$?*|{}()[\]\\/+^]/g, '\\$&') + '=([^;]*)'));
		return match ? decodeURIComponent(match[1]) : null;
	}

	function parseActions(el) {
		try {
			var list = JSON.parse(el.getAttribute('data-ubwc-actions') || '[]');
			return Array.isArray(list) ? list : [];
		} catch (e) {
			return [];
		}
	}

	/* ------------------------------------------------------------------
	 * Expiry
	 * ------------------------------------------------------------------ */

	function runActions(el) {
		var actions = parseActions(el);
		for (var i = 0; i < actions.length; i++) {
			var action = actions[i] || {};
			switch (action.type) {
				case 'hide':
					hideTimer(el);
					break;

				case 'message':
					showMessage(el, action.message || el.getAttribute('data-ubwc-message') || t('ended', 'This offer has ended.'));
					break;

				case 'hide_add_to_cart':
					hideAddToCart();
					break;

				case 'redirect':
					if (action.url && action.url !== window.location.href) {
						window.location.assign(action.url);
						return;
					}
					break;

				case 'reload':
					reloadOnce(el);
					break;
			}
		}
	}

	function showMessage(el, message) {
		if (!message || el.querySelector('.ubwc-timer__expired-message')) {
			return;
		}
		var p = document.createElement('p');
		p.className = 'ubwc-timer__expired-message';
		p.textContent = message;
		var inner = el.querySelector('.ubwc-timer__inner') || el;
		inner.appendChild(p);
		el.classList.add('has-message');
	}

	function hideAddToCart() {
		var forms = document.querySelectorAll('form.cart, .single_add_to_cart_button');
		for (var i = 0; i < forms.length; i++) {
			forms[i].style.display = 'none';
		}
	}

	/**
	 * Some changes happen on the server; show the result once.
	 */
	function reloadOnce(el) {
		var key = 'ubwc_reloaded_' + el.getAttribute('data-ubwc-timer') + '_' + el.getAttribute('data-ubwc-deadline');
		try {
			if (window.sessionStorage.getItem(key)) {
				return;
			}
			window.sessionStorage.setItem(key, '1');
		} catch (e) {
			return; // Without storage we cannot guarantee a single reload.
		}
		window.setTimeout(function () {
			window.location.reload();
		}, 1500);
	}

	/**
	 * Hide a timer, taking its bar wrapper (and the space it reserves) with it.
	 */
	function hideTimer(el) {
		var bar = el.closest ? el.closest('.ubwc-sticky-bar-wrap') : null;
		(bar || el).hidden = true;
		if (bar) {
			reserveBarSpace();
		}
	}

	/**
	 * Evergreen "restart immediately": begin a fresh countdown in place.
	 */
	function restart(el) {
		var duration = parseInt(el.getAttribute('data-ubwc-restart'), 10);
		if (!duration || duration <= 0) {
			return false;
		}
		var start = Math.floor(nowMs() / 1000);
		el.setAttribute('data-ubwc-start', String(start));
		el.setAttribute('data-ubwc-deadline', String(start + duration));
		el.classList.remove('is-expired', 'is-urgent', 'has-message');
		var msg = el.querySelector('.ubwc-timer__expired-message');
		if (msg) {
			msg.parentNode.removeChild(msg);
		}
		setCookie('ubwc_eg_' + el.getAttribute('data-ubwc-timer'), String(start), 31536000);
		return true;
	}

	/* ------------------------------------------------------------------
	 * Tick
	 * ------------------------------------------------------------------ */

	function updateTimer(el) {
		var deadline = parseInt(el.getAttribute('data-ubwc-deadline'), 10);
		if (!deadline || isNaN(deadline)) {
			return;
		}

		var remainingMs = deadline * 1000 - nowMs();
		var expired = remainingMs <= 0;
		if (expired) {
			remainingMs = 0;
		}
		var totalSeconds = Math.floor(remainingMs / 1000);

		// Roll hidden units into the next visible one, so no time disappears.
		var groups = el.querySelectorAll('[data-ubwc-group]');
		var visible = {};
		for (var v = 0; v < groups.length; v++) {
			if (!groups[v].hidden) {
				visible[groups[v].getAttribute('data-ubwc-group')] = groups[v];
			}
		}
		var rest = totalSeconds;
		var firstShown = true;
		for (var u = 0; u < UNIT_ORDER.length; u++) {
			var name = UNIT_ORDER[u];
			var group = visible[name];
			if (!group) {
				continue;
			}
			var amount = Math.floor(rest / UNIT_SECONDS[name]);
			rest -= amount * UNIT_SECONDS[name];
			var valueEl = group.querySelector('.ubwc-timer__value');
			if (!valueEl) {
				continue;
			}
			var next = name === 'days' && firstShown ? String(amount) : pad2(amount);
			firstShown = false;
			if (valueEl.textContent !== next) {
				valueEl.textContent = next;
				// Re-trigger the tick animation only on the digits that changed, by
				// alternating between two identical animations. (Removing and re-adding
				// one class needs a forced layout, which is costly on heavy pages.)
				var odd = group.classList.contains('is-tick-a');
				group.classList.toggle('is-tick-a', !odd);
				group.classList.toggle('is-tick-b', odd);
			}
		}

		// Progress + urgency, only when we know how wide the window was.
		var start = parseInt(el.getAttribute('data-ubwc-start'), 10);
		var fraction = null;
		if (start && !isNaN(start) && deadline > start) {
			fraction = Math.min(1, Math.max(0, remainingMs / ((deadline - start) * 1000)));
			// Scaled rather than resized, and set on the bar itself: a transform is
			// composited, so the once-a-second update never restyles or re-lays-out
			// the page around the timer.
			var fill = el.querySelector('.ubwc-timer__fill');
			if (fill) {
				fill.style.transform = 'scaleX(' + fraction.toFixed(4) + ')';
			}
		}

		el.classList.toggle('is-urgent', !expired && (totalSeconds <= URGENT_SECONDS || (fraction !== null && fraction <= URGENT_FRACTION)));

		// Accessible text, refreshed when the minute changes rather than every tick.
		var a11y = el.querySelector('[data-ubwc-a11y]');
		if (a11y) {
			var stamp = expired ? 'expired' : String(Math.floor(totalSeconds / 60));
			if (a11y.getAttribute('data-ubwc-stamp') !== stamp) {
				a11y.setAttribute('data-ubwc-stamp', stamp);
				a11y.textContent = expired ? el.getAttribute('data-ubwc-message') || t('ended', 'This offer has ended.') : describe(totalSeconds);
			}
		}

		if (expired && !el.classList.contains('is-expired')) {
			if (el.hasAttribute('data-ubwc-restart') && restart(el)) {
				return;
			}
			el.classList.add('is-expired');
			// Timers that were already over when the page loaded were settled by the server.
			if (el.getAttribute('data-ubwc-live') === '1') {
				runActions(el);
			}
		}
		if (!expired) {
			el.setAttribute('data-ubwc-live', '1');
		}
	}

	/* ------------------------------------------------------------------
	 * Announcement bars
	 * ------------------------------------------------------------------ */

	function reserveBarSpace() {
		var bars = document.querySelectorAll('.ubwc-sticky-bar-wrap--bottom:not([hidden])');
		var total = 0;
		for (var i = 0; i < bars.length; i++) {
			total += bars[i].offsetHeight;
		}
		document.documentElement.style.setProperty('--ubwc-bar-space', total + 'px');
		document.body.classList.toggle('ubwc-has-sticky-bar', total > 0);
	}

	function dismissedKey(id) {
		return 'ubwc_bar_dismissed_' + id;
	}

	function isDismissed(id) {
		try {
			return !!window.sessionStorage.getItem(dismissedKey(id));
		} catch (e) {
			return false;
		}
	}

	function rememberDismissal(id) {
		try {
			window.sessionStorage.setItem(dismissedKey(id), '1');
		} catch (e) {
			// The bar simply returns on the next page load.
		}
	}

	function initBars() {
		var bars = document.querySelectorAll('.ubwc-sticky-bar-wrap');
		var topAnchor = null;
		for (var i = 0; i < bars.length; i++) {
			(function (bar) {
				var id = bar.getAttribute('data-ubwc-bar');

				// Header bars printed in the footer (themes without wp_body_open) move to the top.
				if (bar.classList.contains('ubwc-sticky-bar-wrap--top') && bar.parentNode === document.body) {
					var reference = topAnchor ? topAnchor.nextSibling : document.body.firstChild;
					if (bar !== reference) {
						document.body.insertBefore(bar, reference);
					}
					topAnchor = bar;
				}

				if (id && isDismissed(id)) {
					bar.hidden = true;
					return;
				}

				var button = bar.querySelector('[data-ubwc-dismiss]');
				if (button) {
					button.addEventListener('click', function () {
						bar.hidden = true;
						reserveBarSpace();
						if (id) {
							rememberDismissal(id);
						}
					});
				}

				// Slide in once laid out, so it doesn't flash on first paint.
				window.setTimeout(function () {
					bar.classList.add('is-visible');
				}, 60);
			})(bars[i]);
		}
		reserveBarSpace();
	}

	/* ------------------------------------------------------------------
	 * Boot
	 * ------------------------------------------------------------------ */

	/**
	 * Evergreen timers on cached pages.
	 *
	 * A full-page cache serves every visitor the HTML — and therefore the start
	 * time — of whoever primed it. The browser's own cookie is the truth for this
	 * visitor, so the page's value is only used when there is no cookie yet and
	 * the page was generated just now; otherwise the countdown starts from the
	 * cookie, or from this moment for a first visit.
	 */
	function syncEvergreenStarts() {
		var nowSec = Math.floor(nowMs() / 1000);
		var timers = document.querySelectorAll('.ubwc-timer[data-ubwc-eg]');
		for (var i = 0; i < timers.length; i++) {
			var el = timers[i];
			var name = 'ubwc_eg_' + el.getAttribute('data-ubwc-timer');
			var pageStart = parseInt(el.getAttribute('data-ubwc-eg'), 10) || 0;
			var duration = parseInt(el.getAttribute('data-ubwc-duration'), 10) || 0;
			var cookie = parseInt(getCookie(name), 10) || 0;
			var start;

			if (cookie > 0 && cookie <= nowSec) {
				start = cookie;
			} else if (pageStart > 0 && Math.abs(nowSec - pageStart) < 120) {
				start = pageStart; // Freshly generated page: the server's start is this visitor's.
				setCookie(name, String(start), 31536000);
			} else {
				start = nowSec; // A cached page and no cookie: this is the visitor's first view.
				setCookie(name, String(start), 31536000);
			}

			if (start !== pageStart && duration > 0) {
				el.setAttribute('data-ubwc-eg', String(start));
				el.setAttribute('data-ubwc-start', String(start));
				el.setAttribute('data-ubwc-deadline', String(start + duration));
				el.classList.remove('is-expired', 'has-message');
			}
		}
	}

	function tick() {
		var timers = document.querySelectorAll('.ubwc-timer[data-ubwc-deadline]');
		for (var i = 0; i < timers.length; i++) {
			updateTimer(timers[i]);
		}
	}

	function start() {
		syncEvergreenStarts();
		tick();
		initBars();
		window.setInterval(tick, 1000);
		window.addEventListener('resize', reserveBarSpace);

		// A backgrounded tab throttles timers; resync the moment it comes back.
		document.addEventListener('visibilitychange', function () {
			if (!document.hidden) {
				tick();
			}
		});
	}

	if (document.readyState === 'loading') {
		document.addEventListener('DOMContentLoaded', start);
	} else {
		start();
	}
})();
