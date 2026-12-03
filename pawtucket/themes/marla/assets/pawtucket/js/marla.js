/*
 * MARLA public catalog: small accessibility enhancements on top of stock Pawtucket markup.
 * No dependencies beyond the jQuery that Pawtucket already loads. Loaded from pageFooter.php.
 */
(function () {
	'use strict';

	/* Mobile filter panel (#bRefine, stock Pawtucket): make it behave like a dialog.
	   Opening moves focus into the panel, Esc or the close button closes it and returns
	   focus to the "Filter" button. */
	function setUpFilterPanel() {
		var button = document.getElementById('bRefineButton');
		var panel = document.getElementById('bRefine');
		if (!button || !panel) { return; }
		var close = document.getElementById('bRefineClose');
		var heading = panel.querySelector('h2');
		if (heading) {
			heading.id = heading.id || 'bRefineTitle';
			heading.setAttribute('tabindex', '-1');
		}
		if (close) {
			close.setAttribute('role', 'button');
			close.setAttribute('aria-label', 'Close filters');
			close.removeAttribute('onclick');
		}
		var isPanelMode = function () { return window.getComputedStyle(button).display !== 'none'; };

		function open() {
			panel.style.display = 'block';
			button.setAttribute('aria-expanded', 'true');
			if (isPanelMode()) {
				panel.setAttribute('role', 'dialog');
				panel.setAttribute('aria-modal', 'true');
				if (heading) { panel.setAttribute('aria-labelledby', heading.id); heading.focus(); }
			}
		}
		function shut() {
			panel.style.display = '';
			panel.removeAttribute('role');
			panel.removeAttribute('aria-modal');
			button.setAttribute('aria-expanded', 'false');
			button.focus();
		}
		button.removeAttribute('onclick');
		button.addEventListener('click', function (e) {
			e.preventDefault();
			(button.getAttribute('aria-expanded') === 'true') ? shut() : open();
		});
		if (close) {
			close.addEventListener('click', function (e) { e.preventDefault(); shut(); });
			close.addEventListener('keydown', function (e) { if (e.key === ' ') { e.preventDefault(); shut(); } });
		}
		document.addEventListener('keydown', function (e) {
			if (e.key === 'Escape' && button.getAttribute('aria-expanded') === 'true' && isPanelMode()) { shut(); }
		});
	}

	/* Facet links read "PC (122)". Move the count into its own element so it can sit
	   right-aligned as a quiet number; the brackets stay for screen readers. */
	function splitFacetCounts(root) {
		if (!root) { return; }
		var links = root.querySelectorAll('a:not(.more):not([data-marla-count])');
		Array.prototype.forEach.call(links, function (a) {
			var last = a.lastChild;
			if (!last || last.nodeType !== 3) { return; }
			var m = last.nodeValue.match(/^(.*?)\s*\((\d[\d,]*)\)\s*$/);
			if (!m) { return; }
			last.nodeValue = m[1];
			var count = document.createElement('span');
			count.className = 'marla-facet-count';
			count.innerHTML = '<span class="sr-only">(</span>' + m[2] + '<span class="sr-only">)</span>';
			a.appendChild(count);
			a.setAttribute('data-marla-count', '');
		});
	}

	/* Tooltips for platform icons ([data-tip]). Shown at once on hover, and on tap for
	   touch screens. WCAG 1.4.13: it stays while the pointer moves onto it, and Esc
	   dismisses it. The icons stay out of the tab order (one tab stop per card);
	   screen readers get the same text from each icon's alt. */
	function setUpTips() {
		var tip = document.createElement('div');
		tip.className = 'marla-tip';
		tip.setAttribute('role', 'tooltip');
		tip.hidden = true;
		document.body.appendChild(tip);
		var current = null, hideTimer = null;

		function show(el) {
			clearTimeout(hideTimer);
			if (current === el && !tip.hidden) { return; }
			current = el;
			tip.textContent = el.getAttribute('data-tip');
			tip.hidden = false;
			var r = el.getBoundingClientRect(), t = tip.getBoundingClientRect(), gap = 8;
			var left = Math.max(4, Math.min(window.innerWidth - t.width - 4, r.left + r.width / 2 - t.width / 2));
			var top = r.top - t.height - gap;
			tip.classList.toggle('marla-tip--below', top < 4);
			if (top < 4) { top = r.bottom + gap; }
			tip.style.setProperty('--arrow-x', (r.left + r.width / 2 - left) + 'px');
			tip.style.left = left + 'px';
			tip.style.top = top + 'px';
		}
		function hide() { clearTimeout(hideTimer); tip.hidden = true; current = null; }
		function hideSoon() { clearTimeout(hideTimer); hideTimer = setTimeout(hide, 150); }

		document.addEventListener('mouseover', function (e) {
			var el = e.target.closest && e.target.closest('[data-tip]');
			if (el) { show(el); }
			else if (e.target === tip) { clearTimeout(hideTimer); }
			else if (current) { hideSoon(); }
		});
		document.addEventListener('click', function (e) {
			var el = e.target.closest && e.target.closest('[data-tip]');
			if (el) { show(el); } else if (e.target !== tip) { hide(); }
		});
		document.addEventListener('keydown', function (e) { if (e.key === 'Escape' && current) { hide(); } });
		window.addEventListener('scroll', function () { if (current) { hide(); } }, { passive: true });
	}

	document.addEventListener('DOMContentLoaded', function () {
		setUpFilterPanel();
		setUpTips();
		splitFacetCounts(document.getElementById('bRefine'));
		var more = document.getElementById('bMorePanel');
		if (more && window.MutationObserver) {
			new MutationObserver(function () { splitFacetCounts(more); }).observe(more, { childList: true, subtree: true });
		}
	});
})();
