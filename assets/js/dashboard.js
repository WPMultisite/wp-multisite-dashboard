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
				if (drawerTitle) {
					drawerTitle.textContent = siteName;
				}
				var host = (site.domain || '') + (site.path || '/');
				drawerBody.innerHTML =
					'<dl class="wpmud-contact-dl">' +
					'<dt>' + esc(i18n.blogId || '站点编号') + '</dt><dd>#' + esc(site.blog_id || blogId) + '</dd>' +
					'<dt>' + esc(i18n.domain || '域名路径') + '</dt><dd>' + esc(host) + '</dd>' +
					'<dt>' + esc(i18n.status || '当前状态') + '</dt><dd>' + esc(site.status_label || site.status || 'active') + '</dd>' +
					'<dt>' + esc(i18n.registered || '创建时间') + '</dt><dd>' + esc(site.registered || '-') + '</dd>' +
					'</dl>' +
					'<div class="wpmud-subhead-actions">' +
					(site.admin_url ? '<a class="wpmud-btn is-primary" href="' + esc(site.admin_url) + '">' + esc(i18n.enterAdmin || '进入站点后台') + '</a>' : '') +
					(frontUrl ? '<a class="wpmud-btn is-ghost" href="' + esc(frontUrl) + '" target="_blank" rel="noopener noreferrer">' + esc(i18n.visitFront || '访问前台') + '</a>' : '') +
					(site.edit_url ? '<a class="wpmud-btn is-ghost" href="' + esc(site.edit_url) + '">' + esc(i18n.editSiteInfo || '站点设置') + '</a>' : '') +
					'</div>';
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
				.then(function (r) { return r.json(); })
				.then(function (res) {
					var starred = Boolean(res && res.starred);
					starBtn.classList.toggle('is-starred', starred);
					starBtn.textContent = starred ? '★' : '☆';
				})
				.catch(function () {});
			return;
		}

		// Snapshot refresh button
		var refreshBtn = ev.target.closest('[data-wpmud-refresh-snapshot]');
		if (refreshBtn && cfg.restUrl) {
			refreshBtn.disabled = true;
			refreshBtn.textContent = i18n.refreshing || '正在刷新快照...';
			fetch(cfg.restUrl + '/snapshot/refresh', {
				method: 'POST',
				credentials: 'same-origin',
				headers: { 'X-WP-Nonce': cfg.nonce || '' }
			})
				.then(function () {
					refreshBtn.textContent = i18n.refreshed || '快照已更新';
					window.location.reload();
				})
				.catch(function () {
					refreshBtn.disabled = false;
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
		}
	});

	document.addEventListener('keydown', function (ev) {
		if (ev.key === 'Escape') {
			closeDrawer();
			closePolicy();
		}
	});
})();
