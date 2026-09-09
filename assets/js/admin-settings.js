/**
 * AI Markdown Generator Admin Settings JavaScript
 *
 * Handles vertical tab navigation, hash preservation, aria accessibility, and UI interactions.
 *
 * @package AI_Markdown_Generator
 */

document.addEventListener('DOMContentLoaded', function () {
	var tabs = document.querySelectorAll('.ai-md-nav-item, .nav-tab');
	var panels = document.querySelectorAll('.ai-md-tab-panel');
	var activeTabInput = document.getElementById('ai_md_active_tab');

	if (!tabs.length || !panels.length) {
		return;
	}

	function switchTab(targetId) {
		tabs.forEach(function (tab) {
			var isTarget = tab.getAttribute('data-tab') === targetId;
			if (isTarget) {
				tab.classList.add('active', 'nav-tab-active');
				tab.setAttribute('aria-selected', 'true');
				tab.setAttribute('aria-current', 'page');
			} else {
				tab.classList.remove('active', 'nav-tab-active');
				tab.setAttribute('aria-selected', 'false');
				tab.removeAttribute('aria-current');
			}
		});

		panels.forEach(function (panel) {
			var isTarget = panel.getAttribute('id') === targetId;
			if (isTarget) {
				panel.classList.add('active');
			} else {
				panel.classList.remove('active');
			}
		});

		if (activeTabInput) {
			activeTabInput.value = targetId;
		}

		if (history.replaceState) {
			history.replaceState(null, null, '#' + targetId);
		}
	}

	tabs.forEach(function (tab) {
		tab.addEventListener('click', function (e) {
			e.preventDefault();
			var targetId = this.getAttribute('data-tab');
			if (targetId) {
				switchTab(targetId);
			}
		});
	});

	// Check hash from URL on page load
	var initialHash = window.location.hash ? window.location.hash.substring(1) : '';
	if (initialHash && document.getElementById(initialHash)) {
		switchTab(initialHash);
	}
});