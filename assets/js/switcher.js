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
	var commands = Array.isArray(cfg.commands) ? cfg.commands : [];
	var debounceTimer = null;
	var reqSeq = 0;
	var activeIndex = -1;

	function esc(str) {
		return String(str || '').replace(/[&<>"']/g, function (c) {
			return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
		});
	}

	function matchCommands(rawQuery) {
		if (!commands.length) {
			return [];
		}
		var q = String(rawQuery || '').trim();
		var cmdOnly = q.charAt(0) === '>';
		var term = (cmdOnly ? q.slice(1) : q).trim().toLowerCase();
		if (!cmdOnly && currentTab !== 'commands' && term === '') {
			return [];
		}
		return commands.filter(function (cmd) {
			if (!term) {
				return true;
			}
			var hay = String(cmd.label || '') + ' ' + String(cmd.group || '') + ' ' +
				(Array.isArray(cmd.keywords) ? cmd.keywords.join(' ') : '');
			return hay.toLowerCase().indexOf(term) !== -1;
		});
	}

	function syncActiveOption(nextIdx) {
		var options = listEl.querySelectorAll('[role="option"]');
		if (!options.length) {
			activeIndex = -1;
			input.removeAttribute('aria-activedescendant');
			return;
		}
		if (nextIdx < 0) {
			nextIdx = options.length - 1;
		} else if (nextIdx >= options.length) {
			nextIdx = 0;
		}
		activeIndex = nextIdx;
		options.forEach(function (opt, idx) {
			var isAct = idx === activeIndex;
			opt.classList.toggle('is-active', isAct);
			opt.setAttribute('aria-selected', isAct ? 'true' : 'false');
			if (isAct) {
				input.setAttribute('aria-activedescendant', opt.id);
				if (typeof opt.scrollIntoView === 'function') {
					opt.scrollIntoView({ block: 'nearest' });
				}
			}
		});
	}

	function activateOption(opt, openFrontend) {
		if (!opt) {
			return;
		}
		var href = (openFrontend && opt.getAttribute('data-wpmud-front')) || opt.getAttribute('data-wpmud-href') || '';
		if (!href) {
			return;
		}
		closeSwitcher();
		if (openFrontend && opt.getAttribute('data-wpmud-front')) {
			window.open(href, '_blank', 'noopener,noreferrer');
		} else {
			window.location.href = href;
		}
	}

	function openSwitcher() {
		panel.removeAttribute('hidden');
		if (backdrop) {
			backdrop.removeAttribute('hidden');
		}
		input.focus();
		input.select();
		handleQueryChange(input.value || '');
	}

	function closeSwitcher() {
		panel.setAttribute('hidden', '');
		if (backdrop) {
			backdrop.setAttribute('hidden', '');
		}
		activeIndex = -1;
		input.removeAttribute('aria-activedescendant');
	}

	function renderList() {
		var rawQuery = String(input.value || '');
		var cmdMode = rawQuery.trim().charAt(0) === '>' || currentTab === 'commands';
		var matchedCmds = matchCommands(rawQuery);
		var sitesToShow = cmdMode ? [] : cachedSites;
		var i18n = cfg.i18n || {};

		if (!matchedCmds.length && !sitesToShow.length) {
			var emptyMsg = cmdMode
				? (i18n.emptyCmd || '未找到匹配的快捷命令')
				: (i18n.empty || '未找到匹配的站点或命令');
			listEl.innerHTML = '<p class="wpmud-calm-empty">' + esc(emptyMsg) + '</p>';
			syncActiveOption(-1);
			return;
		}

		var optIdx = 0;
		var html = '';
		var cmdIcon = '<svg class="wpmud-gb-icon wpmud-sw-cmd-ico" width="16" height="16" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="m14.5 6.5-1 1 3.7 3.7H4v1.6h13.2l-3.7 3.7 1 1 5.6-5.5z" /></svg>';
		var runLbl = i18n.runCmd || '打开';

		if (matchedCmds.length) {
			html += '<div class="wpmud-sw-group-label">' + esc(i18n.groupCmds || '快捷命令') + '</div>';
			html += matchedCmds.map(function (cmd) {
				var oid = 'wpmud-sw-opt-' + (optIdx++);
				return '<div class="wpmud-sw-row is-cmd" id="' + oid + '" role="option" aria-selected="false" data-wpmud-href="' + esc(cmd.url || '#') + '">' +
					cmdIcon +
					'<div class="wpmud-sw-meta">' +
					'<a class="wpmud-sw-title" href="' + esc(cmd.url || '#') + '" tabindex="-1">' + esc(cmd.label || '') + '</a>' +
					(cmd.group ? '<span class="wpmud-sw-host">' + esc(cmd.group) + '</span>' : '') +
					'</div>' +
					'<div class="wpmud-sw-acts"><span class="wpmud-sw-cmd-badge">' + esc(runLbl) + '</span></div></div>';
			}).join('');
		}

		if (sitesToShow.length) {
			if (matchedCmds.length) {
				html += '<div class="wpmud-sw-group-label">' + esc(i18n.groupSites || '站点列表') + '</div>';
			}
			var enterLbl = i18n.enterAdmin || '后台';
			var frontLbl = i18n.visitFront || '前台';
			var globeSvg = '<svg class="wpmud-gb-icon wpmud-site-ico %TONE%" width="18" height="18" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M12 4c-4.4 0-8 3.6-8 8s3.6 8 8 8 8-3.6 8-8-3.6-8-8-8Zm6.5 8c0 .6 0 1.2-.2 1.8h-2.7c0-.6.2-1.1.2-1.8s0-1.2-.2-1.8h2.7c.2.6.2 1.1.2 1.8Zm-.9-3.2h-2.4c-.3-.9-.7-1.8-1.1-2.4-.1-.2-.2-.4-.3-.5 1.6.5 3 1.6 3.8 3ZM12.8 17c-.3.5-.6 1-.8 1.3-.2-.3-.5-.8-.8-1.3-.3-.5-.6-1.1-.8-1.7h3.3c-.2.6-.5 1.2-.8 1.7Zm-2.9-3.2c-.1-.6-.2-1.1-.2-1.8s0-1.2.2-1.8H14c.1.6.2 1.1.2 1.8s0 1.2-.2 1.8H9.9ZM11.2 7c.3-.5.6-1 .8-1.3.2.3.5.8.8 1.3.3.5.6 1.1.8 1.7h-3.3c.2-.6.5-1.2.8-1.7Zm-1-1.2c-.1.2-.2.3-.3.5-.4.7-.8 1.5-1.1 2.4H6.4c.8-1.4 2.2-2.5 3.8-3Zm-1.8 8H5.7c-.2-.6-.2-1.1-.2-1.8s0-1.2.2-1.8h2.7c0 .6-.2 1.1-.2 1.8s0 1.2.2 1.8Zm-2 1.4h2.4c.3.9.7 1.8 1.1 2.4.1.2.2.4.3.5-1.6-.5-3-1.6-3.8-3Zm7.4 3c.1-.2.2-.3.3-.5.4-.7.8-1.5 1.1-2.4h2.4c-.8 1.4-2.2 2.5-3.8 3Z" /></svg>';
			html += sitesToShow.map(function (s) {
				var oid = 'wpmud-sw-opt-' + (optIdx++);
				var toneCls = (s.status === 'active' || s.status === 'public') ? 'is-muted' : (s.status === 'archived' ? 'is-warn' : 'is-bad');
				var host = (s.domain || '') + (s.path || '/');
				var title = s.title || s.name || ('#' + s.blog_id);
				var front = s.site_url || s.home_url || '';
				var iconHtml = s.site_icon_url
					? '<img class="wpmud-site-avatar" src="' + esc(s.site_icon_url) + '" width="22" height="22" alt="" />'
					: globeSvg.replace('%TONE%', toneCls);
				return '<div class="wpmud-sw-row" id="' + oid + '" role="option" aria-selected="false" data-wpmud-href="' + esc(s.admin_url || '#') + '"' + (front ? ' data-wpmud-front="' + esc(front) + '"' : '') + '>' +
					iconHtml +
					'<div class="wpmud-sw-meta">' +
					'<a class="wpmud-sw-title" href="' + esc(s.admin_url || '#') + '" tabindex="-1">' + esc(title) + '</a>' +
					'<span class="wpmud-sw-host">' + esc(host) + '</span>' +
					'</div>' +
					'<div class="wpmud-sw-acts">' +
					'<a class="wpmud-cell-act" href="' + esc(s.admin_url || '#') + '" tabindex="-1">' + esc(enterLbl) + '</a>' +
					(front ? '<a class="wpmud-cell-act" href="' + esc(front) + '" target="_blank" rel="noopener noreferrer" tabindex="-1">' + esc(frontLbl) + '<span aria-hidden="true">↗</span><span class="screen-reader-text">' + esc(i18n.newTab || '（在新标签页打开）') + '</span></a>' : '') +
					'</div></div>';
			}).join('');
		}

		listEl.innerHTML = html;
		syncActiveOption(0);
	}

	function fetchSites(query) {
		if (!cfg.restUrl) {
			renderList();
			return;
		}
		var scope = (currentTab === 'starred' || currentTab === 'recent') ? currentTab : 'all';
		var mySeq = ++reqSeq;
		listEl.innerHTML = '<p class="wpmud-calm-empty">' + esc((cfg.i18n && cfg.i18n.loading) || '正在检索站点...') + '</p>';
		var url = cfg.restUrl + '/sites/search?per_page=20&scope=' + encodeURIComponent(scope) + '&search=' + encodeURIComponent(query);
		fetch(url, {
			method: 'GET',
			credentials: 'same-origin',
			headers: { 'X-WP-Nonce': cfg.nonce || '' }
		})
			.then(function (r) { return r.ok ? r.json() : { sites: [] }; })
			.then(function (data) {
				if (mySeq !== reqSeq) {
					return;
				}
				cachedSites = Array.isArray(data.sites) ? data.sites : [];
				renderList();
			})
			.catch(function () {
				if (mySeq !== reqSeq) {
					return;
				}
				cachedSites = [];
				renderList();
			});
	}

	function handleQueryChange(val) {
		var trimmed = String(val || '').trim();
		if (trimmed.charAt(0) === '>' || currentTab === 'commands') {
			++reqSeq;
			renderList();
			return;
		}
		fetchSites(trimmed);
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
			handleQueryChange(input.value || '');
			input.focus();
			return;
		}
		var row = ev.target.closest('.wpmud-sw-row[role="option"]');
		if (row && !ev.target.closest('a')) {
			activateOption(row, false);
		}
	});

	listEl.addEventListener('mousemove', function (ev) {
		var row = ev.target.closest('.wpmud-sw-row[role="option"]');
		if (!row) {
			return;
		}
		var options = Array.prototype.slice.call(listEl.querySelectorAll('[role="option"]'));
		var idx = options.indexOf(row);
		if (idx !== -1 && idx !== activeIndex) {
			syncActiveOption(idx);
		}
	});

	input.addEventListener('input', function () {
		clearTimeout(debounceTimer);
		var val = input.value || '';
		if (val.trim().charAt(0) === '>' || currentTab === 'commands') {
			renderList();
			return;
		}
		debounceTimer = setTimeout(function () {
			handleQueryChange(val);
		}, 180);
	});

	input.addEventListener('keydown', function (ev) {
		if (panel.hasAttribute('hidden')) {
			return;
		}
		if (ev.key === 'ArrowDown') {
			ev.preventDefault();
			syncActiveOption(activeIndex + 1);
		} else if (ev.key === 'ArrowUp') {
			ev.preventDefault();
			syncActiveOption(activeIndex - 1);
		} else if (ev.key === 'Enter') {
			var options = listEl.querySelectorAll('[role="option"]');
			var target = (activeIndex >= 0 && options[activeIndex]) ? options[activeIndex] : options[0];
			if (target) {
				ev.preventDefault();
				activateOption(target, Boolean(ev.shiftKey));
			}
		} else if (ev.key === 'Escape') {
			ev.preventDefault();
			closeSwitcher();
		}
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
