(function () {
    'use strict';

    const selector = 'details[data-family-points]';
    const number = new Intl.NumberFormat(document.documentElement.lang || undefined);
    const progressRefreshInterval = 8000;
    let pending = false;
    let refreshAfterRequest = false;
    let progressTimer = 0;
    let lastRead = 0;

    function fitPanel(details) {
        if (!details.open) { return; }
        const panel = details.querySelector('[data-family-points-panel]');
        const width = document.documentElement.clientWidth;
        panel.style.transform = '';
        const box = panel.getBoundingClientRect();
        const left = width <= 480 ? (width - box.width) / 2 :
            Math.max(8, Math.min(box.left, width - 8 - box.width));
        panel.style.transform = 'translateX(' + (left - box.left) + 'px)';
    }

    function updateAvatar(badge, member) {
        badge.dataset.familyPointsBadge = String(member.id);
        const fallback = badge.querySelector('[data-family-points-avatar-fallback]');
        fallback.textContent = member.avatarUrl ? member.initial : (member.avatarSymbol || member.initial);
        let photo = fallback.parentElement.querySelector('img');
        if (!member.avatarUrl) {
            if (photo) { photo.remove(); }
            return;
        }
        if (!photo) {
            photo = document.createElement('img');
            photo.alt = '';
            photo.width = photo.height = 36;
            photo.loading = 'lazy';
            fallback.after(photo);
        }
        const crop = Array.isArray(member.avatarCrop) ? member.avatarCrop : [];
        ['left', 'top', 'size'].forEach(function (key, index) {
            photo.style.setProperty('--ll-family-photo-' + key, crop[index] ?? '');
        });
        if (photo.getAttribute('src') !== member.avatarUrl) {
            photo.hidden = false;
            photo.src = member.avatarUrl;
        }
    }

    function updateWidget(widget, members) {
        const viewer = members.find(member => String(member.id) === widget.dataset.viewer);
        widget.hidden = !viewer;
        if (!viewer) { widget.open = false; }
        widget.querySelector('[data-family-points-total]').textContent = viewer ? number.format(viewer.points) : '–';
        const list = widget.querySelector('[data-family-points-list]');
        const template = widget.querySelector('[data-family-points-row-template]');
        const previous = new Map(Array.from(list.children, row => [row.dataset.familyPointsMember, row]));
        const topScore = Math.max(1, members[0]?.points || 0);
        members.forEach(function (member, index) {
            const id = String(member.id);
            const row = previous.get(id) || template.content.firstElementChild.cloneNode(true);
            previous.delete(id);
            row.dataset.familyPointsMember = id;
            if (id === widget.dataset.viewer) { row.setAttribute('aria-current', 'true'); }
            else { row.removeAttribute('aria-current'); }
            row.querySelector('[data-family-points-rank]').textContent = number.format(member.rank);
            row.querySelector('[data-family-points-name]').textContent = member.name;
            row.querySelector('[data-family-points-score]').textContent = number.format(member.points);
            const meter = row.querySelector('meter');
            if (meter) {
                meter.max = topScore;
                meter.value = member.points;
            }
            updateAvatar(row.querySelector('[data-family-points-badge]'), member);
            const position = list.children[index] || null;
            if (position !== row) { list.insertBefore(row, position); }
        });
        previous.forEach(row => row.remove());
        widget.querySelector('[data-family-points-status]').hidden = true;
        fitPanel(widget);
    }

    function updateStandings(members) {
        document.querySelectorAll(selector).forEach(widget => updateWidget(widget, members));
        const leaders = new Set(members.filter(member => member.leader).map(member => String(member.id)));
        document.querySelectorAll('[data-family-points-badge]').forEach(function (badge) {
            const crown = badge.querySelector('[data-family-points-crown]');
            if (crown) { crown.hidden = !leaders.has(badge.dataset.familyPointsBadge); }
        });
    }

    async function refresh() {
        const widget = document.querySelector(selector);
        if (!widget) { return; }
        if (pending) { refreshAfterRequest = true; return; }
        pending = true;
        lastRead = Date.now();
        try {
            const response = await fetch(widget.dataset.endpoint, {
                method: 'POST',
                credentials: 'same-origin',
                cache: 'no-store',
                body: new URLSearchParams({ action: 'll_tools_family_points', nonce: widget.dataset.nonce })
            });
            if (response.status === 401 || response.status === 403) { updateStandings([]); return; }
            const payload = await response.json();
            if (!response.ok || !payload.success || !Array.isArray(payload.data?.rows)) {
                throw new Error();
            }
            updateStandings(payload.data.rows);
        } catch (_) {
            document.querySelectorAll(selector).forEach(function (menu) {
                menu.querySelector('[data-family-points-status]').hidden = false;
            });
        } finally {
            pending = false;
            if (refreshAfterRequest) { refreshAfterRequest = false; scheduleProgressRefresh(); }
        }
    }

    function scheduleProgressRefresh() {
        if (progressTimer) { return; }
        const delay = Math.max(250, lastRead + progressRefreshInterval - Date.now());
        progressTimer = window.setTimeout(function () {
            progressTimer = 0;
            refresh();
        }, delay);
    }

    document.addEventListener('toggle', function (event) {
        const menu = event.target;
        if (!menu.matches(selector) || !menu.open) { return; }
        fitPanel(menu);
        clearTimeout(progressTimer);
        progressTimer = 0;
        refresh();
    }, true);

    document.addEventListener('click', function (event) {
        if (event.target.closest('[data-family-points-retry]')) { refresh(); }
        document.querySelectorAll(selector + '[open]').forEach(function (menu) {
            if (!menu.contains(event.target)) { menu.open = false; }
        });
    });
    document.addEventListener('keydown', function (event) {
        if (event.key !== 'Escape') { return; }
        const menu = document.querySelector(selector + '[open]');
        if (menu) {
            menu.open = false;
            menu.querySelector('summary').focus();
        }
    });
    document.addEventListener('error', function (event) {
        if (event.target.matches?.('.ll-family-points__avatar img')) { event.target.hidden = true; }
    }, true);
    window.addEventListener('resize', function () {
        document.querySelectorAll(selector + '[open]').forEach(fitPanel);
    });
    if (window.jQuery) { window.jQuery(document).on('lltools:progress-updated', scheduleProgressRefresh); }
    else { document.addEventListener('lltools:progress-updated', scheduleProgressRefresh); }
})();
