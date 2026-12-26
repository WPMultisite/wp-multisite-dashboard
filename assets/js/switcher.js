(function () {
	'use strict';

	var cfg = window.wpmudSwitcherConfig || {};
	var panel = document.getElementById('wpmud-switcher-panel');
	var backdrop = document.querySelector('[data-wpmud-switcher-backdrop]');
	var input = document.getElementById('wpmud-switcher-input');
	var listEl = document.querySelector('[data-wpmud-switcher-list]');
	if (!panel || !input || !listEl) {
		return;
	}

	var currentTab = 'all';
	var cachedSites = [];
	var debounceTimer = null;

	function esc(str) {
		return String(str || '').replace(/[&<>"']/g, function (c) {
			return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
		});
	}

	function openSwitcher() {
		panel.removeAttribute('hidden');
		if (backdrop) {
			backdrop.removeAttribute('hidden');
		}
		input.focus();
		input.select();
		fetchSites(input.value || '');
	}

	function closeSwitcher() {
		panel.setAttribute('hidden', '');
		if (backdrop) {
			backdrop.setAttribute('hidden', '');
		}
	}

	function renderList() {
		var filtered = cachedSites.filter(function (s) {
			if (currentTab === 'starred') {
				return Boolean(s.starred);
			}
			if (currentTab === 'recent') {
				return Boolean(s.recent);
			}
			return true;
		});

		if (!filtered.length) {
			listEl.innerHTML = '<p class="wpmud-calm-empty">' + esc((cfg.i18n && cfg.i18n.empty) || '未找到匹配的站点') + '</p>';
			return;
		}

		var enterLbl = (cfg.i18n && cfg.i18n.enterAdmin) || '后台';
		var frontLbl = (cfg.i18n && cfg.i18n.visitFront) || '前台';
		var globeSvg = '<svg class="wpmud-gb-icon wpmud-site-ico %TONE%" width="18" height="18" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M12 4c-4.4 0-8 3.6-8 8s3.6 8 8 8 8-3.6 8-8-3.6-8-8-8Zm6.5 8c0 .6 0 1.2-.2 1.8h-2.7c0-.6.2-1.1.2-1.8s0-1.2-.2-1.8h2.7c.2.6.2 1.1.2 1.8Zm-.9-3.2h-2.4c-.3-.9-.7-1.8-1.1-2.4-.1-.2-.2-.4-.3-.5 1.6.5 3 1.6 3.8 3ZM12.8 17c-.3.5-.6 1-.8 1.3-.2-.3-.5-.8-.8-1.3-.3-.5-.6-1.1-.8-1.7h3.3c-.2.6-.5 1.2-.8 1.7Zm-2.9-3.2c-.1-.6-.2-1.1-.2-1.8s0-1.2.2-1.8H14c.1.6.2 1.1.2 1.8s0 1.2-.2 1.8H9.9ZM11.2 7c.3-.5.6-1 .8-1.3.2.3.5.8.8 1.3.3.5.6 1.1.8 1.7h-3.3c.2-.6.5-1.2.8-1.7Zm-1-1.2c-.1.2-.2.3-.3.5-.4.7-.8 1.5-1.1 2.4H6.4c.8-1.4 2.2-2.5 3.8-3Zm-1.8 8H5.7c-.2-.6-.2-1.1-.2-1.8s0-1.2.2-1.8h2.7c0 .6-.2 1.1-.2 1.8s0 1.2.2 1.8Zm-2 1.4h2.4c.3.9.7 1.8 1.1 2.4.1.2.2.4.3.5-1.6-.5-3-1.6-3.8-3Zm7.4 3c.1-.2.2-.3.3-.5.4-.7.8-1.5 1.1-2.4h2.4c-.8 1.4-2.2 2.5-3.8 3Z" /></svg>';
		listEl.innerHTML = filtered.map(function (s) {
			var toneCls = (s.status === 'active' || s.status === 'public') ? 'is-muted' : (s.status === 'archived' ? 'is-warn' : 'is-bad');
			var host = (s.domain || '') + (s.path || '/');
			var title = s.title || s.name || ('#' + s.blog_id);
			var front = s.site_url || s.home_url || '';
			var iconHtml = s.site_icon_url
				? '<img class="wpmud-site-avatar" src="' + esc(s.site_icon_url) + '" width="22" height="22" alt="" />'
				: globeSvg.replace('%TONE%', toneCls);
			return '<div class="wpmud-sw-row" role="option">' +
				iconHtml +
				'<div class="wpmud-sw-meta">' +
				'<a class="wpmud-sw-title" href="' + esc(s.admin_url || '#') + '">' + esc(title) + '</a>' +
				'<span class="wpmud-sw-host">' + esc(host) + '</span>' +
				'</div>' +
				'<div class="wpmud-sw-acts">' +
				'<a class="wpmud-cell-act" href="' + esc(s.admin_url || '#') + '">' + esc(enterLbl) + '</a>' +
				(front ? '<a class="wpmud-cell-act" href="' + esc(front) + '" target="_blank" rel="noopener noreferrer">' + esc(frontLbl) + '<span aria-hidden="true">↗</span><span class="screen-reader-text">' + esc((cfg.i18n && cfg.i18n.newTab) || '（在新标签页打开）') + '</span></a>' : '') +
				'</div></div>';
		}).join('');
	}

	function fetchSites(query) {
		if (!cfg.restUrl) {
			return;
		}
		listEl.innerHTML = '<p class="wpmud-calm-empty">' + esc((cfg.i18n && cfg.i18n.loading) || '正在检索站点...') + '</p>';
		var url = cfg.restUrl + '/sites/search?per_page=20&search=' + encodeURIComponent(query);
		fetch(url, {
			method: 'GET',
			credentials: 'same-origin',
			headers: { 'X-WP-Nonce': cfg.nonce || '' }
		})
			.then(function (r) { return r.ok ? r.json() : { sites: [] }; })
			.then(function (data) {
				cachedSites = Array.isArray(data.sites) ? data.sites : [];
				renderList();
			})
			.catch(function () {
				cachedSites = [];
				renderList();
			});
	}

	document.addEventListener('click', function (ev) {
		var barTrigger = ev.target.closest('#wp-admin-bar-wpmud-site-switcher a, [data-wpmud-open-switcher]');
		if (barTrigger) {
			ev.preventDefault();
			openSwitcher();
			return;
		}
		if (ev.target.closest('[data-wpmud-switcher-close]') || ev.target === backdrop) {
			closeSwitcher();
			return;
		}
		var tabBtn = ev.target.closest('[data-wpmud-sw-tab]');
		if (tabBtn) {
			currentTab = tabBtn.getAttribute('data-wpmud-sw-tab') || 'all';
			panel.querySelectorAll('[data-wpmud-sw-tab]').forEach(function (b) {
				var active = b === tabBtn;
				b.classList.toggle('is-active', active);
				b.setAttribute('aria-selected', active ? 'true' : 'false');
			});
			renderList();
		}
	});

	input.addEventListener('input', function () {
		clearTimeout(debounceTimer);
		debounceTimer = setTimeout(function () {
			fetchSites(input.value || '');
		}, 180);
	});

	document.addEventListener('keydown', function (ev) {
		if ((ev.metaKey || ev.ctrlKey) && ev.key.toLowerCase() === 'k') {
			var isHidden = panel.hasAttribute('hidden');
			if (isHidden) {
				var tgt = ev.target;
				var tag = tgt && tgt.tagName ? tgt.tagName.toUpperCase() : '';
				if (
					(document.body && document.body.classList.contains('block-editor-page')) ||
					tag === 'INPUT' || tag === 'TEXTAREA' || tag === 'SELECT' ||
					(tgt && tgt.isContentEditable)
				) {
					return;
				}
			}
			ev.preventDefault();
			if (isHidden) {
				openSwitcher();
			} else {
				closeSwitcher();
			}
		} else if (ev.key === 'Escape' && !panel.hasAttribute('hidden')) {
			closeSwitcher();
		}
	});

	// Optional WP 6.8–7.2 Command Palette integration when wp.data & core/commands exist.
	if (window.wp && window.wp.data && typeof window.wp.data.dispatch === 'function') {
		try {
			var cmdStore = window.wp.data.dispatch('core/commands');
			if (cmdStore && typeof cmdStore.registerCommand === 'function') {
				cmdStore.registerCommand({
					name: 'wpmud/switch-site',
					label: (cfg.i18n && cfg.i18n.cmdSwitch) || '切换多站点',
					callback: function (ctx) {
						if (ctx && typeof ctx.close === 'function') {
							ctx.close();
						}
						openSwitcher();
					}
				});
				if (cfg.isSuperAdmin && cfg.networkAdminUrl) {
					cmdStore.registerCommand({
						name: 'wpmud/network-dashboard',
						label: (cfg.i18n && cfg.i18n.cmdNetwork) || '打开网络仪表盘',
						callback: function () {
							window.location.href = cfg.networkAdminUrl;
						}
					});
				}
			}
		} catch (e) {
			// Ignore when command palette store is not active on this screen.
		}
	}
})();
