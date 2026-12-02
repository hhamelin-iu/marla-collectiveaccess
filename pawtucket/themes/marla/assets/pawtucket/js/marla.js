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

	document.addEventListener('DOMContentLoaded', function () {
		setUpFilterPanel();
	});
})();
