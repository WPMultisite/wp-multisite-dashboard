/**
 * WP Multisite Dashboard v2.0.0: Settings console interactions.
 * Handles preset selection, widget list reordering, segmented scope switcher,
 * and progressive disclosure for conditional field groups.
 */
(function () {
	'use strict';

	var cfg = window.wpmudSettingsConfig || {};

	function applyPreset(presetId) {
		var presets = cfg.presets || {};
		var p = presets[presetId];
		if (!p) { return; }
		if (!p.unlocked) {
			if (window.wenpaiToast) { window.wenpaiToast((cfg.i18n && cfg.i18n.lockedAlert) || '需先连接薇晓朵账号', 'warn'); }
			return;
		}
		var hidden = document.getElementById('wpmud-active-preset-input');
		if (hidden) { hidden.value = presetId; }
		document.querySelectorAll('[data-wpmud-preset]').forEach(function (el) {
			var match = el.getAttribute('data-wpmud-preset') === presetId;
			var card = el.closest('.choice') || el;
			card.classList.toggle('is-on', match);
			card.classList.toggle('is-selected', match);
		});
		syncScope('network', p.network_widgets || p.network || []);
		syncScope('subsite', p.subsite_widgets || p.subsite || []);
	}

	function syncScope(scope, enabledIds) {
		var list = document.querySelector('[data-wpmud-sortable="' + scope + '"]');
		if (!list) { return; }
		var map = {};
		Array.prototype.forEach.call(list.children, function (li) {
			var id = li.getAttribute('data-widget-id');
			if (id) { map[id] = li; }
			var cb = li.querySelector('input[type="checkbox"]');
			if (cb) { cb.checked = enabledIds.indexOf(id) !== -1; }
		});
		enabledIds.forEach(function (id) {
			if (map[id]) { list.appendChild(map[id]); }
		});
		Object.keys(map).forEach(function (id) {
			if (enabledIds.indexOf(id) === -1) { list.appendChild(map[id]); }
		});
	}

	document.addEventListener('click', function (ev) {
		var panelBtn = ev.target.closest('[data-wpmud-toggle-panel]');
		if (panelBtn) {
			var pid = panelBtn.getAttribute('data-wpmud-toggle-panel') || '';
			var box = pid ? document.getElementById(pid) : null;
			if (box) {
				var willOpen = box.hidden;
				box.hidden = !willOpen;
				panelBtn.setAttribute('aria-expanded', willOpen ? 'true' : 'false');
			}
			return;
		}
		var scopeBtn = ev.target.closest('[data-wpmud-scope-tab]');
		if (scopeBtn) {
			var targetScope = scopeBtn.getAttribute('data-wpmud-scope-tab') || 'network';
			document.querySelectorAll('[data-wpmud-scope-tab]').forEach(function (btn) {
				var active = btn.getAttribute('data-wpmud-scope-tab') === targetScope;
				btn.classList.toggle('on', active);
				btn.setAttribute('aria-selected', active ? 'true' : 'false');
			});
			document.querySelectorAll('[data-wpmud-scope-panel]').forEach(function (panel) {
				panel.hidden = panel.getAttribute('data-wpmud-scope-panel') !== targetScope;
			});
			return;
		}
		var moveBtn = ev.target.closest('[data-wpmud-move]');
		if (moveBtn) {
			var dir = moveBtn.getAttribute('data-wpmud-move');
			var row = moveBtn.closest('.wpmud-kit-list-item');
			var parent = row && row.parentElement;
			if (!row || !parent) { return; }
			if ('up' === dir && row.previousElementSibling) {
				parent.insertBefore(row, row.previousElementSibling);
			} else if ('down' === dir && row.nextElementSibling) {
				parent.insertBefore(row.nextElementSibling, row);
			}
		}
	});

	document.addEventListener('change', function (ev) {
		var presetRadio = ev.target && ev.target.matches && ev.target.matches('input[data-wpmud-preset]') ? ev.target : null;
		if (presetRadio) {
			applyPreset(presetRadio.getAttribute('data-wpmud-preset') || '');
			return;
		}
		var toggle = ev.target && ev.target.matches && ev.target.matches('[data-wpmud-toggle-target]') ? ev.target : null;
		if (!toggle) { return; }
		var panelId = toggle.getAttribute('data-wpmud-toggle-target') || '';
		var panel = panelId ? document.getElementById(panelId) : null;
		if (panel) {
			panel.hidden = !toggle.checked;
		}
	});
})();
