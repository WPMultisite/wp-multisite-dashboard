(function () {
	'use strict';

	var cfg = window.wpmudDashboardConfig || {};
	var i18n = cfg.i18n || {};

	function esc(str) {
		return String(str || '').replace(/[&<>"']/g, function (c) {
			return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
		});
	}

	var toastTimer = null;
	function showFeedback(message, level) {
		if (!message) {
			return;
		}
		if (typeof window.wenpaiToast === 'function') {
			window.wenpaiToast(message, level || 'info');
			return;
		}
		var el = document.getElementById('wpmud-live-toast');
		if (!el) {
			el = document.createElement('div');
			el.id = 'wpmud-live-toast';
			el.className = 'wpmud-toast wenpai-native';
			el.setAttribute('role', 'status');
			el.setAttribute('aria-live', 'polite');
			document.body.appendChild(el);
		}
		el.className = 'wpmud-toast wenpai-native' + (level === 'bad' ? ' is-bad' : (level === 'ok' ? ' is-ok' : ''));
		el.textContent = message;
		el.removeAttribute('hidden');
		clearTimeout(toastTimer);
		toastTimer = setTimeout(function () {
			el.setAttribute('hidden', '');
		}, 3200);
	}

	function closeIconSvg() {
		return '<svg class="wpmud-gb-icon" width="16" height="16" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true" focusable="false"><path d="M12 13.06l3.712 3.713 1.061-1.06L13.061 12l3.712-3.712-1.06-1.06L12 10.938 8.288 7.227l-1.061 1.06L10.939 12l-3.712 3.712 1.06 1.061L12 13.061z" /></svg>';
	}

	function renderTodoList(listEl, todos) {
		if (!listEl) {
			return;
		}
		if (!Array.isArray(todos) || !todos.length) {
			listEl.innerHTML = '<li class="wpmud-todo-empty">' + esc(i18n.todoEmpty || '还没有运维待办，可随时记录版本升级、证书续期或子站核查事项。') + '</li>';
			return;
		}
		var delLabel = i18n.todoDelete || '删除';
		listEl.innerHTML = todos.slice(0, 12).map(function (item) {
			var tid = String(item.id || '');
			var done = Boolean(item.done);
			var text = String(item.text || '');
			return '<li class="wpmud-todo-item' + (done ? ' is-done' : '') + '" data-todo-id="' + esc(tid) + '">' +
				'<label class="wpmud-todo-label"><input type="checkbox" data-wpmud-todo-toggle="' + esc(tid) + '"' + (done ? ' checked' : '') + ' /><span>' + esc(text) + '</span></label>' +
				'<button type="button" class="wpmud-todo-del" data-wpmud-todo-delete="' + esc(tid) + '" aria-label="' + esc(delLabel) + '">' + closeIconSvg() + '</button></li>';
		}).join('');
	}

	// 1. SVG Spline hover crosshair & tooltip
	document.querySelectorAll('[data-wpmud-chart="spline"]').forEach(function (wrap) {
		var crosshair = wrap.querySelector('.wpmud-crosshair');
		var tooltip = wrap.querySelector('.wpmud-chart-tooltip');
		var unit = wrap.getAttribute('data-unit') || '';
		if (!crosshair || !tooltip) {
			return;
		}
		wrap.querySelectorAll('.wpmud-hit-col').forEach(function (col) {
			col.addEventListener('mouseenter', function () {
				var x = col.getAttribute('data-x');
				var label = col.getAttribute('data-label') || '';
				var val = col.getAttribute('data-value') || '0';
				crosshair.setAttribute('x1', x);
				crosshair.setAttribute('x2', x);
				crosshair.removeAttribute('hidden');
				tooltip.textContent = label + ' · ' + val + (unit ? ' ' + unit : '');
				tooltip.removeAttribute('hidden');
			});
		});
		wrap.addEventListener('mouseleave', function () {
			crosshair.setAttribute('hidden', '');
			tooltip.setAttribute('hidden', '');
		});
	});

	// 2. Quick Site Inspector 420px drawer (100% real local assets, zero dashed placeholders)
	var drawer = document.getElementById('wpmud-site-inspector');
	var drawerBackdrop = document.querySelector('[data-wpmud-drawer-backdrop]');
	var drawerBody = document.querySelector('[data-wpmud-drawer-body]');
	var drawerTitle = document.getElementById('wpmud-drawer-title');

	function openDrawer(blogId) {
		if (!drawer || !drawerBody || !cfg.restUrl) {
			return;
		}
		drawer.removeAttribute('hidden');
		if (drawerBackdrop) {
			drawerBackdrop.removeAttribute('hidden');
		}
		drawerBody.innerHTML = '<p class="wpmud-calm-empty">' + esc(i18n.loading || '正在加载站点信息...') + '</p>';

		fetch(cfg.restUrl + '/sites/' + encodeURIComponent(blogId) + '/inspect', {
			method: 'GET',
			credentials: 'same-origin',
			headers: { 'X-WP-Nonce': cfg.nonce || '' }
		})
			.then(function (r) {
				if (!r.ok) {
					throw new Error('HTTP ' + r.status);
				}
				return r.json();
			})
			.then(function (site) {
				var siteName = site.title || site.name || ('#' + blogId);
				var frontUrl = site.site_url || site.home_url || '';
				var local = site.local || {};
				var ws = site.workspace || {};
				var wsConnected = Boolean(ws.connected);
				var hideWl = Boolean(ws.hide_vendor_links);
				if (drawerTitle) {
					drawerTitle.textContent = siteName;
				}
				var host = (site.domain || '') + ((site.path && site.path !== '/') ? site.path : '');
				var primaryDomain = local.primary_domain || host || frontUrl;
				var statusTone = (site.status === 'active' || site.status === 'public') ? 'is-ok' : (site.status === 'archived' ? 'is-warn' : 'is-bad');
				var sslActive = local.ssl_active !== false && String(frontUrl).indexOf('http://') !== 0;
				var sslLabel = local.ssl_label || (sslActive ? (i18n.sslEnabled || 'HTTPS 已启用') : (i18n.sslDisabled || 'HTTP 访问'));
				var srNewTab = esc(i18n.newTab || '（在新标签页打开）');

				// 1. Live screenshot ONLY when Cloud Workspace is connected and provides a real screenshot
				var liveShotHtml = '';
				if (wsConnected && ws.screenshot_url) {
					liveShotHtml =
						'<div class="wpmud-ins-preview is-live">' +
						'<img class="wpmud-ins-shot" src="' + esc(ws.screenshot_url) + '" alt="' + esc(siteName) + '" />' +
						(ws.screenshot_at ? '<span class="wpmud-ins-shot-ts">' + esc(ws.screenshot_at) + '</span>' : '') +
						'</div>';
				}

				// 2. Crisp 100% Real Local Multisite Asset Profile Card
				var initial = String(siteName || 'S').trim().charAt(0).toUpperCase() || 'S';
				var avatarHtml = local.site_icon_url
					? '<img class="wpmud-ins-avatar-img" src="' + esc(local.site_icon_url) + '" width="40" height="40" alt="" />'
					: '<span class="wpmud-ins-avatar-mono" aria-hidden="true">' + esc(initial) + '</span>';
				var tagBadges = Array.isArray(local.managed_tags)
					? local.managed_tags.slice(0, 3).map(function (t) {
						return '<span class="wpmud-pill is-mute">' + esc(t) + '</span>';
					}).join('')
					: '';
				var profileHtml =
					'<div class="wpmud-ins-profile">' +
					'<div class="wpmud-ins-profile-head">' +
					'<span class="wpmud-ins-avatar">' + avatarHtml + '</span>' +
					'<div class="wpmud-ins-ident">' +
					'<div class="wpmud-ins-title">' + esc(siteName) + '</div>' +
					'<div class="wpmud-ins-domain">' + esc(primaryDomain || '-') + '</div>' +
					'</div></div>' +
					'<div class="wpmud-ins-badges">' +
					'<span class="wpmud-pill ' + statusTone + '">' + esc(site.status_label || i18n.statusNormal || '正常运行') + '</span>' +
					'<span class="wpmud-pill ' + (sslActive ? 'is-ok' : 'is-warn') + '">' + esc(sslLabel) + '</span>' +
					tagBadges +
					'</div>' +
					'<div class="wpmud-ins-stats">' +
					'<div class="wpmud-ins-stat"><span class="wpmud-ins-stat-val">' + esc(String((local.posts_count || 0) + (local.pages_count || 0))) + '</span><span class="wpmud-ins-stat-lbl">' + esc(i18n.contentCount || '内容数量') + '</span></div>' +
					'<div class="wpmud-ins-stat"><span class="wpmud-ins-stat-val">' + esc(String(local.users_count || 0)) + '</span><span class="wpmud-ins-stat-lbl">' + esc(i18n.usersCount || '站点用户') + '</span></div>' +
					'<div class="wpmud-ins-stat"><span class="wpmud-ins-stat-val">' + esc(String(local.active_plugins || 0)) + '</span><span class="wpmud-ins-stat-lbl">' + esc(i18n.activePlugins || '启用插件') + '</span></div>' +
					'</div></div>';

				// 3. One-click subsite action grid (Dashboard / Frontend / Edit Site / Users)
				var actionsHtml =
					'<div class="wpmud-ins-actions">' +
					(site.admin_url ? '<a class="wpmud-btn is-primary" href="' + esc(site.admin_url) + '">' + esc(i18n.enterAdmin || '进入后台') + '</a>' : '') +
					(frontUrl ? '<a class="wpmud-btn is-ghost" href="' + esc(frontUrl) + '" target="_blank" rel="noopener noreferrer">' + esc(i18n.visitFront || '访问前台') + '<span aria-hidden="true"> ↗</span><span class="screen-reader-text">' + srNewTab + '</span></a>' : '') +
					(site.edit_url ? '<a class="wpmud-btn is-ghost" href="' + esc(site.edit_url) + '">' + esc(i18n.editSiteInfo || '站点设置') + '</a>' : '') +
					(site.users_url ? '<a class="wpmud-btn is-ghost" href="' + esc(site.users_url) + '">' + esc(i18n.usersManage || '用户管理') + '</a>' : '') +
					'</div>';

				// 4. Real local WordPress site asset details
				var idxText = local.search_visible === false
					? '<span class="wpmud-ins-val-warn">' + esc(i18n.indexOff || '禁止收录') + '</span>'
					: '<span class="wpmud-ins-val-ok">' + esc(i18n.indexOn || '允许收录') + '</span>';
				var contentVal = String(local.posts_count || 0) + ' ' + (i18n.postsUnit || '篇文章') + ' · ' + String(local.pages_count || 0) + ' ' + (i18n.pagesUnit || '个页面');
				var factsHtml =
					'<section class="wpmud-ins-section">' +
					'<div class="wpmud-ins-sec-head"><span class="wpmud-ins-sec-title">' + esc(i18n.siteInfo || '本地资产画像') + '</span><span class="wpmud-micro-label">#' + esc(site.blog_id || blogId) + '</span></div>' +
					'<dl class="wpmud-ins-grid">' +
					'<div class="wpmud-ins-kv"><dt>' + esc(i18n.primaryDomain || '主访问域名') + '</dt><dd title="' + esc(primaryDomain) + '">' + esc(primaryDomain || '-') + '</dd></div>' +
					'<div class="wpmud-ins-kv"><dt>' + esc(i18n.currentTheme || '当前主题') + '</dt><dd>' + esc(local.theme_name || '-') + '</dd></div>' +
					'<div class="wpmud-ins-kv"><dt>' + esc(i18n.contentCount || '内容数量') + '</dt><dd>' + esc(contentVal) + '</dd></div>' +
					'<div class="wpmud-ins-kv"><dt>' + esc(i18n.syncManaged || '托管与同步') + '</dt><dd>' + esc(local.sync_status || i18n.syncStandalone || '独立维护') + '</dd></div>' +
					'<div class="wpmud-ins-kv"><dt>' + esc(i18n.searchIndex || '搜索引擎收录') + '</dt><dd>' + idxText + '</dd></div>' +
					'<div class="wpmud-ins-kv"><dt>' + esc(i18n.siteLocale || '站点语言') + '</dt><dd>' + esc(local.locale_label || local.locale || '-') + '</dd></div>' +
					'<div class="wpmud-ins-kv"><dt>' + esc(i18n.registered || '创建时间') + '</dt><dd>' + esc(site.registered || '-') + '</dd></div>' +
					'<div class="wpmud-ins-kv"><dt>' + esc(i18n.lastUpdated || '最近更新') + '</dt><dd>' + esc(site.last_updated || site.registered || '-') + '</dd></div>' +
					'</dl></section>';

				// 5. Cloud monitoring overlay ONLY when connected; subtle single-line footer hint when disconnected (hidden under white-label)
				var cloudHtml = '';
				if (wsConnected) {
					var insightsTitle = hideWl ? (i18n.externalInsights || '站外巡检与 SEO / GEO') : (i18n.wxdWorkspace || '薇晓朵工作空间');
					var metrics = [
						{ k: i18n.metricUptime || '运行监测', v: ws.uptime_pct || '-', sub: i18n.metricUptimeOn || '24 小时可用率' },
						{ k: i18n.metricSeo || 'SEO 收录', v: ws.seo_summary || '-', sub: i18n.metricSeoOn || '搜索引擎收录状态' },
						{ k: i18n.metricGeo || 'GEO 引用', v: ws.geo_summary || '-', sub: i18n.metricGeoOn || 'AI 搜索引用表现' },
						{ k: i18n.metricPatrol || '巡检记录', v: ws.patrol_summary || '-', sub: i18n.metricPatrolOn || '最近一次巡检快照' }
					];
					var metricCells = metrics.map(function (m) {
						var emptyCls = m.v === '-' ? ' is-empty' : '';
						return '<div class="wpmud-ins-metric"><span class="wpmud-ins-mk">' + esc(m.k) + '</span><span class="wpmud-ins-mv' + emptyCls + '">' + esc(m.v) + '</span><span class="wpmud-ins-ms">' + esc(m.sub) + '</span></div>';
					}).join('');
					var wsFootHtml = (!hideWl && ws.workspace_url)
						? '<div class="wpmud-ins-ws-foot"><span></span><a class="wpmud-mini-link" href="' + esc(ws.workspace_url) + '" target="_blank" rel="noopener noreferrer">' + esc(i18n.fullReport || '查看完整报告') + '<span aria-hidden="true"> ↗</span><span class="screen-reader-text">' + srNewTab + '</span></a></div>'
						: '';
					cloudHtml =
						'<section class="wpmud-ins-section">' +
						'<div class="wpmud-ins-sec-head"><span class="wpmud-ins-sec-title">' + esc(insightsTitle) + '</span><span class="wpmud-pill is-ok">' + esc(i18n.connected || '已连接') + '</span></div>' +
						'<div class="wpmud-ins-metrics">' + metricCells + '</div>' +
						wsFootHtml +
						'</section>';
				} else if (!hideWl && ws.connect_settings) {
					cloudHtml =
						'<div class="wpmud-ins-cloud-hint">' +
						'<span>' + esc(i18n.cloudHint || '可选：连接工作空间以启用云端实景截图与 7×24 巡检。') + '</span>' +
						'<a class="wpmud-mini-link" href="' + esc(ws.connect_settings) + '">' + esc(i18n.cloudHintAction || '连接配置') + '</a>' +
						'</div>';
				}

				drawerBody.innerHTML = liveShotHtml + profileHtml + actionsHtml + factsHtml + cloudHtml;
			})
			.catch(function () {
				drawerBody.innerHTML = '<p class="wpmud-calm-empty">' + esc(i18n.error || '加载失败，请稍后重试。') + '</p>';
			});
	}

	function closeDrawer() {
		if (drawer) {
			drawer.setAttribute('hidden', '');
		}
		if (drawerBackdrop) {
			drawerBackdrop.setAttribute('hidden', '');
		}
	}

	// 3. Policy modal
	var policyModal = document.getElementById('wpmud-policy-modal');
	var policyBackdrop = document.querySelector('[data-wpmud-policy-backdrop]');

	function closePolicy() {
		if (policyModal) {
			policyModal.setAttribute('hidden', '');
		}
		if (policyBackdrop) {
			policyBackdrop.setAttribute('hidden', '');
		}
	}

	document.addEventListener('click', function (ev) {
		var inspectBtn = ev.target.closest('[data-wpmud-inspect]');
		if (inspectBtn) {
			ev.preventDefault();
			openDrawer(inspectBtn.getAttribute('data-wpmud-inspect'));
			return;
		}
		if (ev.target.closest('[data-wpmud-drawer-close]') || ev.target === drawerBackdrop) {
			closeDrawer();
			return;
		}
		if (ev.target.closest('[data-wpmud-open-policy]') && policyModal) {
			policyModal.removeAttribute('hidden');
			if (policyBackdrop) {
				policyBackdrop.removeAttribute('hidden');
			}
			return;
		}
		if (ev.target.closest('[data-wpmud-close-policy]') || ev.target === policyBackdrop) {
			closePolicy();
			return;
		}

		// Star site toggle with explicit error feedback
		var starBtn = ev.target.closest('[data-wpmud-star]');
		if (starBtn && cfg.restUrl) {
			var bid = starBtn.getAttribute('data-wpmud-star');
			starBtn.disabled = true;
			fetch(cfg.restUrl + '/sites/' + encodeURIComponent(bid) + '/star', {
				method: 'POST',
				credentials: 'same-origin',
				headers: { 'X-WP-Nonce': cfg.nonce || '' }
			})
				.then(function (r) {
					if (!r.ok) { throw new Error('HTTP ' + r.status); }
					return r.json();
				})
				.then(function (res) {
					starBtn.disabled = false;
					var starred = Boolean(res && res.starred);
					starBtn.classList.toggle('is-starred', starred);
					starBtn.setAttribute('aria-pressed', starred ? 'true' : 'false');
				})
				.catch(function () {
					starBtn.disabled = false;
					showFeedback(i18n.starError || '星标状态更新失败，请稍后重试。', 'bad');
				});
			return;
		}

		// Snapshot refresh button
		var refreshBtn = ev.target.closest('[data-wpmud-refresh-snapshot]');
		if (refreshBtn && cfg.restUrl) {
			var origHtml = refreshBtn.innerHTML;
			refreshBtn.disabled = true;
			refreshBtn.textContent = i18n.refreshing || '正在刷新快照...';
			fetch(cfg.restUrl + '/snapshot/refresh', {
				method: 'POST',
				credentials: 'same-origin',
				headers: { 'X-WP-Nonce': cfg.nonce || '' }
			})
				.then(function (r) {
					if (!r.ok) { throw new Error('HTTP ' + r.status); }
					refreshBtn.textContent = i18n.refreshed || '快照已更新';
					window.location.reload();
				})
				.catch(function () {
					refreshBtn.disabled = false;
					refreshBtn.innerHTML = origHtml;
					showFeedback(i18n.refreshFailed || '快照刷新失败，请稍后重试。', 'bad');
				});
			return;
		}

		// Upgrade banner dismiss hook
		var dismissBtn = ev.target.closest('.wpmud-upgrade-banner .notice-dismiss');
		if (dismissBtn && cfg.restUrl) {
			fetch(cfg.restUrl + '/settings/banner-dismiss', {
				method: 'POST',
				credentials: 'same-origin',
				headers: { 'X-WP-Nonce': cfg.nonce || '' }
			}).catch(function () {});
			return;
		}

		// Todo delete (smooth in-place DOM update, zero page reload)
		var delTodo = ev.target.closest('[data-wpmud-todo-delete]');
		if (delTodo && cfg.restUrl) {
			var tid = delTodo.getAttribute('data-wpmud-todo-delete');
			var todoList = delTodo.closest('[data-wpmud-todo-list]');
			delTodo.disabled = true;
			fetch(cfg.restUrl + '/todos', {
				method: 'POST',
				credentials: 'same-origin',
				headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': cfg.nonce || '' },
				body: JSON.stringify({ op: 'delete', id: tid })
			}).then(function (r) {
				if (!r.ok) { throw new Error('HTTP ' + r.status); }
				return r.json();
			}).then(function (data) {
				if (data && Array.isArray(data.todos)) {
					renderTodoList(todoList, data.todos);
				} else {
					var li = delTodo.closest('.wpmud-todo-item');
					if (li && li.parentElement) {
						li.parentElement.removeChild(li);
					}
					if (todoList && !todoList.querySelector('.wpmud-todo-item')) {
						renderTodoList(todoList, []);
					}
				}
			}).catch(function () {
				delTodo.disabled = false;
				showFeedback(i18n.todoError || '待办操作失败，请稍后重试。', 'bad');
			});
		}
	});

	document.addEventListener('change', function (ev) {
		var chk = ev.target.closest('[data-wpmud-todo-toggle]');
		if (chk && cfg.restUrl) {
			var tid = chk.getAttribute('data-wpmud-todo-toggle');
			fetch(cfg.restUrl + '/todos', {
				method: 'POST',
				credentials: 'same-origin',
				headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': cfg.nonce || '' },
				body: JSON.stringify({ op: 'toggle', id: tid, done: Boolean(chk.checked) })
			}).then(function (r) {
				if (!r.ok) { throw new Error('HTTP ' + r.status); }
				var li = chk.closest('.wpmud-todo-item');
				if (li) { li.classList.toggle('is-done', Boolean(chk.checked)); }
			}).catch(function () {
				chk.checked = !chk.checked;
				showFeedback(i18n.todoError || '待办操作失败，请稍后重试。', 'bad');
			});
		}
	});

	document.addEventListener('submit', function (ev) {
		var form = ev.target.closest('[data-wpmud-todo-form]');
		if (!form || !cfg.restUrl) {
			return;
		}
		ev.preventDefault();
		var inp = form.querySelector('.wpmud-todo-input');
		var text = inp ? inp.value.trim() : '';
		if (!text) {
			return;
		}
		var submitBtn = form.querySelector('button[type="submit"]');
		var listEl = form.parentElement ? form.parentElement.querySelector('[data-wpmud-todo-list]') : document.querySelector('[data-wpmud-todo-list]');
		if (submitBtn) { submitBtn.disabled = true; }
		fetch(cfg.restUrl + '/todos', {
			method: 'POST',
			credentials: 'same-origin',
			headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': cfg.nonce || '' },
			body: JSON.stringify({ op: 'add', text: text })
		}).then(function (r) {
			if (!r.ok) { throw new Error('HTTP ' + r.status); }
			return r.json();
		}).then(function (data) {
			if (submitBtn) { submitBtn.disabled = false; }
			if (inp) { inp.value = ''; }
			if (data && Array.isArray(data.todos)) {
				renderTodoList(listEl, data.todos);
			}
		}).catch(function () {
			if (submitBtn) { submitBtn.disabled = false; }
			showFeedback(i18n.todoError || '待办操作失败，请稍后重试。', 'bad');
		});
	});

	document.addEventListener('keydown', function (ev) {
		if (ev.key === 'Escape') {
			closeDrawer();
			closePolicy();
		}
	});
})();

/* Dashboard View Mode Switcher & Auto Free-Drag Detection */
(function () {
	var root = document.querySelector('[data-wpmud-view-switcher]');
	if (!root) return;
	var btn = root.querySelector('[data-wpmud-view-toggle]');
	var menu = root.querySelector('[data-wpmud-view-menu]');
	var labelEl = root.querySelector('[data-wpmud-view-label]');
	if (!btn || !menu) return;

	function closeMenu() {
		menu.hidden = true;
		btn.setAttribute('aria-expanded', 'false');
	}
	function toggleMenu() {
		var open = menu.hidden;
		menu.hidden = !open;
		btn.setAttribute('aria-expanded', open ? 'true' : 'false');
	}

	btn.addEventListener('click', function (e) {
		e.stopPropagation();
		toggleMenu();
	});
	document.addEventListener('click', function (e) {
		if (!root.contains(e.target)) closeMenu();
	});
	document.addEventListener('keydown', function (e) {
		if (e.key === 'Escape') closeMenu();
	});

	menu.addEventListener('click', function (e) {
		var item = e.target.closest('[data-wpmud-apply-preset]');
		if (!item) return;
		var presetId = item.getAttribute('data-wpmud-apply-preset');
		var dashCfg = window.wpmudDashboardConfig || {};
		var restBase = dashCfg.restUrl || '';
		if (!presetId || !restBase) return;
		var dashI18n = dashCfg.i18n || {};
		var prevLabel = labelEl ? labelEl.textContent : '';
		item.disabled = true;
		closeMenu();
		if (labelEl && item.dataset && item.dataset.wpmudPresetLabel) {
			labelEl.textContent = item.dataset.wpmudPresetLabel;
		}
		fetch(restBase.replace(/\/$/, '') + '/settings/preset', {
			method: 'POST',
			credentials: 'same-origin',
			headers: {
				'Content-Type': 'application/json',
				'X-WP-Nonce': dashCfg.nonce || ''
			},
			body: JSON.stringify({ preset_id: presetId })
		})
			.then(function (r) { return r.json(); })
			.then(function (data) {
				if (data && data.ok) {
					window.location.reload();
				} else {
					item.disabled = false;
					if (labelEl) { labelEl.textContent = prevLabel; }
					if (window.wenpaiToast) { window.wenpaiToast((data && data.message) || dashI18n.viewSwitchError || '切换视图失败，请稍后重试。', 'bad'); }
				}
			})
			.catch(function () {
				item.disabled = false;
				if (labelEl) { labelEl.textContent = prevLabel; }
				if (window.wenpaiToast) { window.wenpaiToast(dashI18n.viewSwitchError || '切换视图失败，请稍后重试。', 'bad'); }
			});
	});

	// Detect native WP metabox drag-drop -> switch header indicator to Free Layout immediately
	if (window.jQuery) {
		window.jQuery(document).on('sortstop', '#dashboard-widgets .meta-box-sortables', function () {
			var dashI18n = (window.wpmudDashboardConfig && window.wpmudDashboardConfig.i18n) || {};
			if (labelEl) labelEl.textContent = dashI18n.freeLayout || '自由排版';
		});
	}
})();
