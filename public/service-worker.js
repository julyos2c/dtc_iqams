if (self.location?.search === '?scanner-preview') {
    importScripts('./scanner-preview-worker.js');
} else {
    // Offline core: IndexedDB queue + synchronization shared with pages.
    if (typeof importScripts === 'function') {
        try { importScripts('./offline/iqams-offline-core.js'); } catch (error) { /* sync stays page-driven */ }
    }

    const CACHE = 'iqams-offline-v4';
    const ASSETS = 'iqams-assets-v1';
    const PAGES = 'iqams-pages-v1';
    const SYNC_TAG = 'iqams-offline-sync';
    const ACCOUNT_PARAM = '__iqams_account';
    const scope = new URL(self.registration.scope);
    const FALLBACK = new URL('offline.html', scope).href;
    const CORE = new URL('offline/iqams-offline-core.js', scope).href;

    const relativePath = url => (url.pathname.startsWith(scope.pathname) ? url.pathname.slice(scope.pathname.length) : null);
    const pageKey = (url, account) => {
        const key = new URL(url);
        key.hash = '';
        key.searchParams.set(ACCOUNT_PARAM, String(account));
        return key.href;
    };
    const activeAccount = async () => {
        try { return self.IqamsOffline ? await self.IqamsOffline.getMeta('activeUser') : null; } catch (error) { return null; }
    };

    self.addEventListener('install', event => {
        self.skipWaiting?.();
        event.waitUntil(caches.open(CACHE).then(cache => Promise.all([
            cache.add(new Request(FALLBACK, { cache: 'reload' })),
            cache.add(new Request(CORE, { cache: 'reload' })).catch(() => {}),
        ])));
    });

    // Only superseded fallback caches are removed. Pending offline transactions live in
    // IndexedDB and are never touched by a worker update.
    self.addEventListener('activate', event => {
        event.waitUntil(caches.keys().then(keys => Promise.all(keys.filter(key => key.startsWith('iqams-offline-') && key !== CACHE).map(key => caches.delete(key)))).then(() => self.clients.claim()));
    });

    async function navigation(request) {
        try {
            const response = await fetch(request);
            // Only pages that opt in (X-IQAMS-Offline-Page) are kept, per account.
            const account = response.headers?.get?.('X-IQAMS-Offline-Page');
            if (account && response.ok && request.url) {
                (await caches.open(PAGES)).put(pageKey(request.url, account), response.clone()).catch(() => {});
            }
            return response;
        } catch (error) {
            const account = await activeAccount();
            if (account && request.url) {
                const cached = await (await caches.open(PAGES)).match(pageKey(request.url, account));
                if (cached) return cached;
            }
            return (await caches.open(CACHE)).match(FALLBACK) || Response.error();
        }
    }

    async function cacheFirst(request) {
        const cache = await caches.open(ASSETS);
        const cached = await cache.match(request);
        if (cached) return cached;
        const response = await fetch(request);
        if (response.ok) cache.put(request, response.clone()).catch(() => {});
        return response;
    }

    async function networkFirst(request, cacheName) {
        const cache = await caches.open(cacheName);
        try {
            const response = await fetch(request);
            if (response.ok) cache.put(request, response.clone()).catch(() => {});
            return response;
        } catch (error) {
            return (await cache.match(request, { ignoreSearch: true })) || Response.error();
        }
    }

    self.addEventListener('fetch', event => {
        const request = event.request;
        if (request.method !== 'GET') return;
        if (request.mode === 'navigate') {
            event.respondWith(navigation(request));
            return;
        }
        if (!request.url) return;
        const url = new URL(request.url);
        if (url.origin !== scope.origin) return;
        const path = relativePath(url);
        if (path === null) return;
        // Hashed build assets, fonts and images are immutable: serve them offline.
        if (/^(build\/assets|fonts|images)\//.test(path)) event.respondWith(cacheFirst(request));
        else if (path.startsWith('offline/')) event.respondWith(networkFirst(request, CACHE));
    });

    // Background Sync: deliver pending transactions even when no IQAMS tab is open.
    self.addEventListener('sync', event => {
        if (event.tag !== SYNC_TAG) return;
        event.waitUntil((async () => {
            if (!self.IqamsOffline) return;
            const account = await activeAccount();
            if (!account) return;
            const result = await self.IqamsOffline.syncUser(account, { base: scope.href });
            const windows = await self.clients.matchAll({ type: 'window', includeUncontrolled: true });
            windows.forEach(client => client.postMessage({ type: 'iqams-sync-finished', result }));
            // Rejecting asks the browser to retry the sync later.
            if (result.stopped && !['busy', 'wrong-user', 'session-expired'].includes(result.stopped)) {
                throw new Error('Synchronization will be retried.');
            }
        })());
    });

    self.addEventListener('message', event => {
        if (event.data?.type !== 'iqams-forget-account-pages') return;
        const account = String(event.data.userId);
        event.waitUntil?.(caches.open(PAGES).then(async cache => {
            const keys = await cache.keys();
            await Promise.all(keys.filter(key => new URL(key.url).searchParams.get(ACCOUNT_PARAM) === account).map(key => cache.delete(key)));
        }));
    });
}
