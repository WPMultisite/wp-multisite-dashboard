(function () {
	'use strict';

	var cfg = window.wpmudSettingsConfig || {};
	var i18n = cfg.i18n || {};

	// 1. Live Mini-Admin Previewer (Appearance Tab)
	var mini = document.querySelector('[data-wpmud-mini-admin]');
	var miniBrand = document.querySelector('[data-wpmud-preview-brand]');
	if (mini) {
		document.querySelectorAll('[data-wpmud-preview]').forEach(function (el) {
			var kind = el.getAttribute('data-wpmud-preview');
			el.addEventListener('input', function () {
				if (kind === 'brand' && miniBrand) {
					miniBrand.textContent = el.value.trim() || '文派多站点';
				}
				if (kind === 'accent') {
					var val = el.value.trim();
					if (/^#[0-9a-fA-F]{6}$/.test(val)) {
						mini.style.setProperty('--wenpai-accent', val);
					}
				}
			});
			el.addEventListener('change', function () {
				if (kind === 'skin') {
					mini.setAttribute('data-skin', el.checked ? 'on' : 'off');
				}
			});
		});
	}

	// 2. Composable Widgets & Presets (Widgets Tab)
	var presetInput = document.getElementById('wpmud-active-preset-input');
	var recipePre = document.getElementById('wpmud-recipe-json');

	function syncRecipePreview() {
		if (!recipePre) {
			return;
		}
		var collect = function (scope) {
			var ids = [];
			document.querySelectorAll('[data-wpmud-sortable="' + scope + '"] input[type="checkbox"]:checked').forEach(function (cb) {
				ids.push(cb.value);
			});
			return ids;
		};
		var payload = {
			preset: presetInput ? presetInput.value : (cfg.activePreset || 'standard'),
			network: collect('network'),
			subsite: collect('subsite')
		};
		recipePre.textContent = JSON.stringify(payload, null, 2);
	}

	function applyPresetToLists(presetId) {
		var presets = cfg.presets || {};
		var preset = presets[presetId];
		if (!preset) {
			return;
		}
		['network', 'subsite'].forEach(function (scope) {
			var list = document.querySelector('[data-wpmud-sortable="' + scope + '"]');
			if (!list) {
				return;
			}
			var wanted = scope === 'network' ? (preset.network_widgets || []) : (preset.subsite_widgets || []);
			wanted.forEach(function (wid) {
				var item = list.querySelector('[data-widget-id="' + wid + '"]');
				if (item) {
					list.appendChild(item);
				}
			});
			list.querySelectorAll('.wpmud-widget-item').forEach(function (item) {
				var wid = item.getAttribute('data-widget-id');
				var cb = item.querySelector('input[type="checkbox"]');
				if (cb) {
					cb.checked = wanted.indexOf(wid) !== -1;
				}
			});
		});
		syncRecipePreview();
	}

	document.addEventListener('click', function (ev) {
		var card = ev.target.closest('[data-wpmud-preset]');
		if (card) {
			var unlocked = card.getAttribute('data-unlocked') === '1';
			if (!unlocked) {
				window.alert(i18n.lockedAlert || '薇晓朵站群商业预设需先连接 weixiaoduo.com 账号后才可启用。');
				return;
			}
			var pid = card.getAttribute('data-wpmud-preset');
			if (presetInput) {
				presetInput.value = pid;
			}
			document.querySelectorAll('[data-wpmud-preset]').forEach(function (b) {
				b.classList.toggle('is-selected', b === card);
			});
			applyPresetToLists(pid);
			return;
		}

		var moveBtn = ev.target.closest('[data-wpmud-move]');
		if (moveBtn) {
			var dir = moveBtn.getAttribute('data-wpmud-move');
			var item = moveBtn.closest('.wpmud-widget-item');
			if (!item || !item.parentElement) {
				return;
			}
			if (dir === 'up' && item.previousElementSibling) {
				item.parentElement.insertBefore(item, item.previousElementSibling);
			} else if (dir === 'down' && item.nextElementSibling) {
				item.parentElement.insertBefore(item.nextElementSibling, item);
			}
			syncRecipePreview();
			return;
		}

		var copyBtn = ev.target.closest('[data-wpmud-copy-recipe]');
		if (copyBtn && recipePre && navigator.clipboard) {
			navigator.clipboard.writeText(recipePre.textContent || '').then(function () {
				var old = copyBtn.textContent;
				copyBtn.textContent = i18n.copied || '已复制挂件组合配置 JSON。';
				setTimeout(function () { copyBtn.textContent = old; }, 1800);
			}).catch(function () {});
		}
	});

	document.addEventListener('change', function (ev) {
		if (ev.target.closest('[data-wpmud-sortable]')) {
			syncRecipePreview();
		}
	});
})();
