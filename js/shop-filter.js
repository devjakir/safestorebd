(function () {
	'use strict';

	function dedupeBars() {
		var bars = document.querySelectorAll('.sft-shop-filter');
		for (var i = 1; i < bars.length; i++) {
			if (bars[i].parentNode) {
				bars[i].parentNode.removeChild(bars[i]);
			}
		}
	}

	function bindToggle() {
		var bar = document.querySelector('.sft-shop-filter');
		if (!bar) {
			return;
		}

		var toggle = bar.querySelector('.sft-shop-filter__toggle');
		if (!toggle || toggle.dataset.sftBound) {
			return;
		}
		toggle.dataset.sftBound = '1';

		toggle.addEventListener('click', function () {
			var open = bar.classList.toggle('is-open');
			toggle.setAttribute('aria-expanded', open ? 'true' : 'false');
		});
	}

	// Archive intro: clamp long descriptions behind a Read more / Show less toggle (text stays in the DOM for SEO).
	function bindDescToggle() {
		var desc = document.querySelector('.sft-shop-desc');
		var text = desc && desc.querySelector('.sft-shop-desc__text');
		if (!text || desc.dataset.sftBound) {
			return;
		}
		desc.dataset.sftBound = '1';

		desc.classList.add('is-clamped');
		if (text.scrollHeight <= text.clientHeight + 2) {
			desc.classList.remove('is-clamped');
			return;
		}

		var btn = document.createElement('button');
		btn.type = 'button';
		btn.className = 'sft-shop-desc__more';
		btn.setAttribute('aria-controls', text.id);
		btn.setAttribute('aria-expanded', 'false');
		btn.textContent = 'Read more';
		desc.appendChild(btn);

		btn.addEventListener('click', function () {
			var clamped = desc.classList.toggle('is-clamped');
			btn.setAttribute('aria-expanded', clamped ? 'false' : 'true');
			btn.textContent = clamped ? 'Read more' : 'Show less';
		});
	}

	// Collapsible sidebar sections (StarTech style). Price stays open; Availability also folds the On sale card beneath it.
	var SECTIONS = {
		woof_container_product_cat: 'Product categories',
		woof_container_product_brand: 'Product brands',
		woof_checkbox_instock_container: 'Availability'
	};
	var collapsed = {};

	function bindSections() {
		var bar = document.querySelector('.sft-shop-filter');
		if (!bar) {
			return;
		}

		Object.keys(SECTIONS).forEach(function (key) {
			var sec = bar.querySelector('.' + key);
			if (!sec) {
				return;
			}
			sec.classList.toggle('is-collapsed', !!collapsed[key]);
			if (sec.querySelector(':scope > .sft-fsec-toggle')) {
				return;
			}

			var btn = document.createElement('button');
			btn.type = 'button';
			btn.className = 'sft-fsec-toggle';
			btn.setAttribute('aria-label', SECTIONS[key]);
			btn.setAttribute('aria-expanded', collapsed[key] ? 'false' : 'true');
			sec.insertBefore(btn, sec.firstChild);

			btn.addEventListener('click', function () {
				collapsed[key] = sec.classList.toggle('is-collapsed');
				btn.setAttribute('aria-expanded', collapsed[key] ? 'false' : 'true');
			});
		});
	}

	// Pagination as plain page loads, not HUSKY AJAX. Real /page/N/ URLs are
	// cache-friendly, never depend on the (cached, expiring) HUSKY nonce, and use
	// the shop's own per-page count (HUSKY's AJAX pages used a different one, so
	// products were skipped or repeated between pages). Filters/sort stay AJAX;
	// HUSKY pushState()s their URL, so the current location carries the state.
	var PAGER = '.woocommerce-pagination a.page-numbers';

	function pageNumber(href) {
		var m = /\/page\/(\d+)\/?(?:[?#]|$)/.exec(href) || /[?&](?:paged|product-page)=(\d+)/.exec(href);
		return m ? parseInt(m[1], 10) : 1;
	}

	function pageUrl(n) {
		var url = new URL(window.location.href);
		var path = url.pathname.replace(/\/page\/\d+\/?$/, '/');
		if (path.slice(-1) !== '/') {
			path += '/';
		}
		url.pathname = n > 1 ? path + 'page/' + n + '/' : path;
		url.searchParams.delete('paged');
		url.searchParams.delete('product-page');
		url.hash = '';
		return url.href;
	}

	function huskyAjaxShop() {
		return !!document.getElementById('woof_results_by_ajax');
	}

	function fixPagerLinks() {
		if (!huskyAjaxShop()) {
			return;
		}
		var links = document.querySelectorAll(PAGER);
		for (var i = 0; i < links.length; i++) {
			var target = pageUrl(pageNumber(links[i].getAttribute('href') || ''));
			if (links[i].href !== target) {
				links[i].setAttribute('href', target);
			}
		}
	}

	// Capture phase on document: runs before HUSKY's delegated jQuery handler on
	// body and stops it; the browser then follows the (rewritten) href itself.
	function bindPager() {
		document.addEventListener('click', function (e) {
			var a = e.target && e.target.closest ? e.target.closest(PAGER) : null;
			if (!a || !huskyAjaxShop()) {
				return;
			}
			e.stopPropagation();
			a.setAttribute('href', pageUrl(pageNumber(a.getAttribute('href') || '')));
		}, true);
	}

	function init() {
		dedupeBars();
		bindToggle();
		bindSections();
		fixPagerLinks();
	}

	// HUSKY fires no event after AJAX redraws, so watch the filter and results for replaced nodes.
	function observe() {
		if (!window.MutationObserver) {
			return;
		}
		var pending = false;
		var mo = new MutationObserver(function () {
			if (pending) {
				return;
			}
			pending = true;
			window.requestAnimationFrame(function () {
				pending = false;
				init();
			});
		});
		var layout = document.querySelector('.sft-shop-layout') || document.querySelector('.sft-shop');
		if (layout) {
			mo.observe(layout, { childList: true, subtree: true });
		}
	}

	// HUSKY's AJAX (pagination, filters, sort) has no error path: its success
	// callback JSON.parses whatever comes back and only then hides "Loading ...".
	// LiteSpeed serves cached HTML whose woof_front_nonce expires after ~12-24 h,
	// so admin-ajax answers "nonce error" (plain text), the parse throws, and the
	// popup stays up with every later click locked. Same for a 5xx or a hung
	// request. Catch those and load the same URL as a normal page instead.
	var huskyGuarded = false;

	function huskyFallbackUrl(link) {
		var here = window.location.href;
		var url;
		try {
			url = new URL(link || here, here);
		} catch (e) {
			return here;
		}
		if (url.origin !== window.location.origin || /admin-ajax\.php$/.test(url.pathname)) {
			return here;
		}
		return url.href;
	}

	function guardHuskyAjax() {
		var $ = window.jQuery;
		if (huskyGuarded || !$ || !$.ajaxPrefilter) {
			return;
		}
		huskyGuarded = true;

		$.ajaxPrefilter(function (options, original, jqXHR) {
			if (typeof options.data !== 'string' || options.data.indexOf('woof_draw_products') === -1) {
				return;
			}
			var params = new URLSearchParams(options.data);
			if (params.get('action') !== 'woof_draw_products') {
				return;
			}

			var done = false;
			function fallback() {
				if (done) {
					return;
				}
				done = true;
				window.location.assign(huskyFallbackUrl(params.get('link')));
			}

			if (!options.timeout) {
				options.timeout = 20000;
			}

			// jQuery.post() passes HUSKY's callback as options.success; it is attached after prefilters run.
			var success = options.success;
			if (typeof success === 'function') {
				options.success = function (content) {
					if (typeof content === 'string') {
						try {
							JSON.parse(content);
						} catch (e) {
							fallback();
							return;
						}
					}
					return success.apply(this, arguments);
				};
			}

			jqXHR.fail(function (xhr, status) {
				if (status !== 'abort') {
					fallback();
				}
			});
		});
	}

	function boot() {
		init();
		bindDescToggle();
		bindPager();
		observe();
		// jQuery may load after this file (both deferred); HUSKY only fires AJAX on user input, so 'load' is early enough.
		guardHuskyAjax();
		if (!huskyGuarded) {
			window.addEventListener('load', guardHuskyAjax);
		}
	}

	if (document.readyState === 'loading') {
		document.addEventListener('DOMContentLoaded', boot);
	} else {
		boot();
	}
})();
