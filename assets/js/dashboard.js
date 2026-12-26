(function () {
	'use strict';

	var cfg = window.wpmudDashboardConfig || {};
	var i18n = cfg.i18n || {};

	function esc(str) {
		return String(str || '').replace(/[&<>"']/g, function (c) {
			return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
		});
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

	// 2. Quick Site Inspector 420px drawer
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
				var host = (site.domain || '') + (site.path || '/');
				var statusTone = (site.status === 'active' || site.status === 'public') ? 'is-ok' : (site.status === 'archived' ? 'is-warn' : 'is-bad');

				// 1. 16:10 Visual Screenshot / Watermarked Placeholder Canvas
				var previewHtml = '';
				if (ws.screenshot_url) {
					previewHtml =
						'<div class="wpmud-ins-preview is-live">' +
						'<img class="wpmud-ins-shot" src="' + esc(ws.screenshot_url) + '" alt="' + esc(siteName) + '" />' +
						(ws.screenshot_at ? '<span class="wpmud-ins-shot-ts">' + esc(ws.screenshot_at) + '</span>' : '') +
						'</div>';
				} else {
					var wmHtml = ws.placeholder_logo
						? '<img class="wpmud-ins-wm-logo" src="' + esc(ws.placeholder_logo) + '" alt="" aria-hidden="true" />'
						: '<span class="wpmud-ins-wm-text">' + esc(siteName) + '</span>';
					var newTabSr = esc(i18n.newTab || '（在新标签页打开）');
					var capLink = (!hideWl && ws.workspace_url)
						? '<a class="wpmud-mini-link" href="' + esc(ws.workspace_url) + '" target="_blank" rel="noopener noreferrer">' + esc(i18n.syncShot || '同步截图') + '<span aria-hidden="true"> ↗</span><span class="screen-reader-text">' + newTabSr + '</span></a>'
						: '';
					previewHtml =
						'<div class="wpmud-ins-preview is-placeholder">' +
						'<div class="wpmud-ins-chrome" aria-hidden="true"><span></span><span></span><span></span><span class="wpmud-ins-chrome-url">' + esc(host) + '</span></div>' +
						'<div class="wpmud-ins-canvas">' +
						'<div class="wpmud-ins-skel" aria-hidden="true">' +
						'<div class="wpmud-ins-skel-nav"><i></i><i></i><i></i></div>' +
						'<div class="wpmud-ins-skel-hero"></div>' +
						'<div class="wpmud-ins-skel-row"><i></i><i></i><i></i></div>' +
						'</div>' +
						'<div class="wpmud-ins-wm">' + wmHtml + '</div>' +
						'</div>' +
						'<div class="wpmud-ins-cap"><span>' + esc(hideWl ? (i18n.noLiveShot || '暂未接入实景快照') : (i18n.connectShot || '连接工作空间后自动同步首屏快照')) + '</span>' + capLink + '</div>' +
						'</div>';
				}

				// 2. Uniform 3-column quick action strip
				var srNewTab = esc(i18n.newTab || '（在新标签页打开）');
				var actionsHtml =
					'<div class="wpmud-ins-actions">' +
					(site.admin_url ? '<a class="wpmud-btn is-primary" href="' + esc(site.admin_url) + '">' + esc(i18n.enterAdmin || '进入后台') + '</a>' : '') +
					(frontUrl ? '<a class="wpmud-btn is-ghost" href="' + esc(frontUrl) + '" target="_blank" rel="noopener noreferrer">' + esc(i18n.visitFront || '访问前台') + '<span aria-hidden="true"> ↗</span><span class="screen-reader-text">' + srNewTab + '</span></a>' : '') +
					(site.edit_url ? '<a class="wpmud-btn is-ghost" href="' + esc(site.edit_url) + '">' + esc(i18n.editSiteInfo || '站点设置') + '</a>' : '') +
					'</div>';

				// 3. Real local WordPress site info
				var idxText = local.search_visible === false
					? '<span class="wpmud-ins-val-warn">' + esc(i18n.indexOff || '禁止收录') + '</span>'
					: '<span class="wpmud-ins-val-ok">' + esc(i18n.indexOn || '允许收录') + '</span>';
				var contentVal = String(local.posts_count || 0) + ' ' + (i18n.postsUnit || '篇文章') + ' · ' + String(local.pages_count || 0) + ' ' + (i18n.pagesUnit || '个页面');
				var factsHtml =
					'<section class="wpmud-ins-section">' +
					'<div class="wpmud-ins-sec-head"><span class="wpmud-ins-sec-title">' + esc(i18n.siteInfo || '站点信息') + '</span><span class="wpmud-pill ' + statusTone + '">' + esc(site.status_label || i18n.statusNormal || '正常运行') + '</span></div>' +
					'<dl class="wpmud-ins-grid">' +
					'<div class="wpmud-ins-kv"><dt>' + esc(i18n.blogId || '站点编号') + '</dt><dd>#' + esc(site.blog_id || blogId) + '</dd></div>' +
					'<div class="wpmud-ins-kv"><dt>' + esc(i18n.currentTheme || '当前主题') + '</dt><dd>' + esc(local.theme_name || '-') + '</dd></div>' +
					'<div class="wpmud-ins-kv"><dt>' + esc(i18n.contentCount || '内容数量') + '</dt><dd>' + esc(contentVal) + '</dd></div>' +
					'<div class="wpmud-ins-kv"><dt>' + esc(i18n.activePlugins || '已启用插件') + '</dt><dd>' + esc(String(local.active_plugins || 0)) + ' ' + esc(i18n.pluginsUnit || '款') + '</dd></div>' +
					'<div class="wpmud-ins-kv"><dt>' + esc(i18n.searchIndex || '搜索引擎收录') + '</dt><dd>' + idxText + '</dd></div>' +
					'<div class="wpmud-ins-kv"><dt>' + esc(i18n.siteLocale || '站点语言') + '</dt><dd>' + esc(local.locale_label || local.locale || '-') + '</dd></div>' +
					'<div class="wpmud-ins-kv"><dt>' + esc(i18n.registered || '创建时间') + '</dt><dd>' + esc(site.registered || '-') + '</dd></div>' +
					'<div class="wpmud-ins-kv"><dt>' + esc(i18n.lastUpdated || '最近更新') + '</dt><dd>' + esc(site.last_updated || site.registered || '-') + '</dd></div>' +
					'</dl></section>';

				// 4. Weixiaoduo Workspace: Uptime, SEO, GEO & Patrol status (honest placeholders when disconnected)
				var insightsTitle = hideWl ? (i18n.externalInsights || '站外巡检与 SEO / GEO') : (i18n.wxdWorkspace || '薇晓朵工作空间');
				var insightsPill = wsConnected
					? '<span class="wpmud-pill is-ok">' + esc(i18n.connected || '已连接') + '</span>'
					: '<span class="wpmud-pill is-mute">' + esc(i18n.disconnected || '未连接') + '</span>';
				var metrics = [
					{ k: i18n.metricUptime || '运行监测', v: ws.uptime_pct || '—', sub: wsConnected ? (i18n.metricUptimeOn || '24 小时可用率') : (i18n.metricUptimeOff || '连接后同步可用性') },
					{ k: i18n.metricSeo || 'SEO 收录', v: ws.seo_summary || '—', sub: wsConnected ? (i18n.metricSeoOn || '搜索引擎收录状态') : (i18n.metricSeoOff || '连接后查看收录数据') },
					{ k: i18n.metricGeo || 'GEO 引用', v: ws.geo_summary || '—', sub: wsConnected ? (i18n.metricGeoOn || 'AI 搜索引用表现') : (i18n.metricGeoOff || '连接后查看 AI 引用') },
					{ k: i18n.metricPatrol || '巡检记录', v: ws.patrol_summary || '—', sub: wsConnected ? (i18n.metricPatrolOn || '最近一次巡检快照') : (i18n.metricPatrolOff || '连接后保留健康记录') }
				];
				var metricCells = metrics.map(function (m) {
					var emptyCls = m.v === '—' ? ' is-empty' : '';
					return '<div class="wpmud-ins-metric"><span class="wpmud-ins-mk">' + esc(m.k) + '</span><span class="wpmud-ins-mv' + emptyCls + '">' + esc(m.v) + '</span><span class="wpmud-ins-ms">' + esc(m.sub) + '</span></div>';
				}).join('');
				var wsFootHtml = '';
				if (!hideWl) {
					wsFootHtml =
						'<div class="wpmud-ins-ws-foot">' +
						(!wsConnected && ws.connect_settings ? '<a class="wpmud-btn is-ghost" href="' + esc(ws.connect_settings) + '">' + esc(i18n.connectAuth || '连接授权') + '</a>' : '<span></span>') +
						(ws.workspace_url ? '<a class="wpmud-mini-link" href="' + esc(ws.workspace_url) + '" target="_blank" rel="noopener noreferrer">' + esc(wsConnected ? (i18n.fullReport || '查看完整报告') : (i18n.openWorkspace || '打开工作空间')) + '<span aria-hidden="true"> ↗</span><span class="screen-reader-text">' + srNewTab + '</span></a>' : '') +
						'</div>';
				}
				var insightsHtml =
					'<section class="wpmud-ins-section">' +
					'<div class="wpmud-ins-sec-head"><span class="wpmud-ins-sec-title">' + esc(insightsTitle) + '</span>' + insightsPill + '</div>' +
					'<div class="wpmud-ins-metrics">' + metricCells + '</div>' +
					wsFootHtml +
					'</section>';

				drawerBody.innerHTML = previewHtml + actionsHtml + factsHtml + insightsHtml;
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

		// Star site toggle
		var starBtn = ev.target.closest('[data-wpmud-star]');
		if (starBtn && cfg.restUrl) {
			var bid = starBtn.getAttribute('data-wpmud-star');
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
					var starred = Boolean(res && res.starred);
					starBtn.classList.toggle('is-starred', starred);
					starBtn.setAttribute('aria-pressed', starred ? 'true' : 'false');
				})
				.catch(function () {});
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
					if (window.wenpaiToast) { window.wenpaiToast(i18n.refreshFailed || '快照刷新失败，请稍后重试。', 'bad'); }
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

		// Todo delete
		var delTodo = ev.target.closest('[data-wpmud-todo-delete]');
		if (delTodo && cfg.restUrl) {
			var tid = delTodo.getAttribute('data-wpmud-todo-delete');
			delTodo.disabled = true;
			fetch(cfg.restUrl + '/todos', {
				method: 'POST',
				credentials: 'same-origin',
				headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': cfg.nonce || '' },
				body: JSON.stringify({ op: 'delete', id: tid })
			}).then(function (r) {
				if (!r.ok) { throw new Error('HTTP ' + r.status); }
				window.location.reload();
			}).catch(function () {
				delTodo.disabled = false;
				if (window.wenpaiToast) { window.wenpaiToast(i18n.todoError || '待办操作失败，请稍后重试。', 'bad'); }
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
				if (window.wenpaiToast) { window.wenpaiToast(i18n.todoError || '待办操作失败，请稍后重试。', 'bad'); }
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
		if (submitBtn) { submitBtn.disabled = true; }
		fetch(cfg.restUrl + '/todos', {
			method: 'POST',
			credentials: 'same-origin',
			headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': cfg.nonce || '' },
			body: JSON.stringify({ op: 'add', text: text })
		}).then(function (r) {
			if (!r.ok) { throw new Error('HTTP ' + r.status); }
			window.location.reload();
		}).catch(function () {
			if (submitBtn) { submitBtn.disabled = false; }
			if (window.wenpaiToast) { window.wenpaiToast(i18n.todoError || '待办操作失败，请稍后重试。', 'bad'); }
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
