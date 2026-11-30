export function startLiveNotifications() {
    const bells = [...document.querySelectorAll('[data-live-bell]')];
    if (!bells.length) return;

    const parser = new DOMParser();
    let running = false;
    let clearing = false;
    let generation = 0;
    let lastPanel;
    let lastFlags;

    async function refresh() {
        if (document.hidden || running || clearing) return;
        running = true;
        const version = generation;
        try {
            const response = await fetch(bells[0].dataset.liveBell, {
                headers: { Accept: 'application/json' }, cache: 'no-store',
            });
            if (!response.ok) return;
            const data = await response.json();
            if (version !== generation) return;
            const fresh = parser.parseFromString(data.bell, 'text/html').querySelector('[data-live-bell]');
            if (!fresh) return;
            window.dispatchEvent(new CustomEvent('activity-count', { detail: Number(fresh.dataset.unread) }));
            if (Number.isInteger(data.pendingLeaves)) {
                window.dispatchEvent(new CustomEvent('pending-leaves', { detail: data.pendingLeaves }));
            }
            const panel = fresh.querySelector('[data-bell-panel]').innerHTML;
            if (panel !== lastPanel) {
                bells.forEach(bell => { bell.querySelector('[data-bell-panel]').innerHTML = panel; });
                lastPanel = panel;
            }
            if (data.flags !== null) {
                document.querySelectorAll('[data-security-link]').forEach(link => {
                    link.setAttribute('aria-label', 'Scanner Security, ' + data.flags + ' open security flags');
                    const count = link.querySelector('[data-security-count]');
                    count.textContent = data.flags > 99 ? '99+' : data.flags;
                    count.style.display = data.flags ? '' : 'none';
                    const dot = link.querySelector('[data-security-dot]');
                    if (dot) dot.style.visibility = data.flags ? '' : 'hidden';
                });
            }
            const flags = document.querySelector('[data-live-flags]');
            if (flags && !flags.contains(document.activeElement)) {
                const result = await fetch(location.href, { headers: { 'X-IQAMS-Fragment': 'flags' }, cache: 'no-store' });
                if (!result.ok || result.redirected) return;
                const html = await result.text();
                if (html !== lastFlags && !flags.contains(document.activeElement)) {
                    const updated = parser.parseFromString(html, 'text/html').querySelector('[data-live-flags]');
                    if (updated) {
                        flags.replaceWith(updated);
                        lastFlags = html;
                    }
                }
            }
        } catch {
            // Keep the last successful snapshot while the connection recovers.
        } finally {
            running = false;
            if (version !== generation && !clearing) refresh();
        }
    }

    document.addEventListener('submit', async event => {
        const form = event.target;
        if (!form.matches('[data-clear-bell]')) return;
        event.preventDefault();
        if (clearing) return;
        clearing = true;
        generation++;
        const buttons = document.querySelectorAll('[data-clear-bell] button');
        const setLoading = loading => buttons.forEach(button => {
            button.disabled = loading;
            button.querySelector('[data-clear-spinner]').hidden = !loading;
            button.querySelector('[data-clear-label]').textContent = loading ? 'Clearing…' : 'Clear all';
        });
        setLoading(true);
        try {
            const result = await fetch(form.action, { method: 'POST', body: new FormData(form), headers: { Accept: 'application/json' } });
            if (!result.ok) form.submit();
        } catch {
            form.submit();
        } finally {
            clearing = false;
            await refresh();
            setLoading(false);
        }
    });
    window.setInterval(refresh, 10000);
    document.addEventListener('visibilitychange', refresh);
}
