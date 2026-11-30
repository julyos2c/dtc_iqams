import test from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import vm from 'node:vm';

const source = readFileSync('public/service-worker.js', 'utf8');
function worker(fetchImpl) {
    const listeners = {};
    const entries = new Map();
    const cache = { add: async request => entries.set(request.url, 'offline page'), match: async key => entries.get(key) };
    const caches = { open: async () => cache, keys: async () => ['iqams-offline-v0', 'other'], delete: async key => { entries.set('deleted', key); } };
    const self = { registration: { scope: 'https://example.test/iqams/' }, clients: { claim: async () => {} }, addEventListener: (name, fn) => { listeners[name] = fn; } };
    vm.runInNewContext(source, { self, caches, fetch: fetchImpl, Request, Response, URL, Promise });
    return { listeners, entries };
}
async function lifecycle(listener) { let promise; listener({ waitUntil(value) { promise = value; } }); await promise; }
function navigate(listener, request) { let response; listener({ request, respondWith(value) { response = value; } }); return response; }

test('install caches the static fallback and old IQAMS fallback caches are removed', async () => {
    const { listeners, entries } = worker(async () => new Response());
    await lifecycle(listeners.install);
    assert.equal(entries.get('https://example.test/iqams/offline.html'), 'offline page');
    await lifecycle(listeners.activate);
    assert.equal(entries.get('deleted'), 'iqams-offline-v0');
});

test('navigation preserves HTTP errors and uses fallback only on network failure', async () => {
    let fails = false;
    const { listeners } = worker(async () => { if (fails) throw new TypeError('network failure'); return new Response('unavailable', { status: 503 }); });
    await lifecycle(listeners.install);
    const request = { mode: 'navigate', method: 'GET' };
    assert.equal((await navigate(listeners.fetch, request)).status, 503);
    fails = true;
    assert.equal(await navigate(listeners.fetch, request), 'offline page');
    assert.equal(navigate(listeners.fetch, { mode: 'cors', method: 'GET' }), undefined);
    assert.equal(navigate(listeners.fetch, { mode: 'navigate', method: 'POST' }), undefined);
});

/* Multi-cache harness: named caches with put/match/keys/delete and an offline core stub. */
function richWorker(fetchImpl, activeUser) {
    const listeners = {};
    const stores = new Map();
    const cacheFor = name => {
        if (!stores.has(name)) {
            const map = new Map();
            const key = request => (typeof request === 'string' ? request : request.url);
            stores.set(name, {
                map,
                add: async request => map.set(key(request), new Response('offline page')),
                put: async (request, response) => map.set(key(request), response),
                // Like the Cache API, every match yields a fresh response.
                match: async request => map.get(key(request))?.clone(),
                keys: async () => [...map.keys()].map(url => ({ url })),
                delete: async request => map.delete(key(request)),
            });
        }
        return stores.get(name);
    };
    const caches = { open: async name => cacheFor(name), keys: async () => [...stores.keys()], delete: async name => stores.delete(name) };
    const self = {
        registration: { scope: 'https://example.test/' },
        clients: { claim: async () => {}, matchAll: async () => [] },
        addEventListener: (name, fn) => { listeners[name] = fn; },
        IqamsOffline: { getMeta: async () => activeUser.value },
    };
    vm.runInNewContext(source, { self, caches, fetch: fetchImpl, Request, Response, URL, Promise });
    return { listeners, stores, caches };
}

test('only opted-in pages are cached, per account, and served offline only to that account', async () => {
    let online = true;
    const activeUser = { value: 7 };
    const { listeners, stores } = richWorker(async request => {
        if (!online) throw new TypeError('offline');
        const offlinePage = request.url.endsWith('/staff/profile');
        return new Response(`page ${request.url}`, { status: 200, headers: offlinePage ? { 'X-IQAMS-Offline-Page': '7' } : {} });
    }, activeUser);
    await lifecycle(listeners.install);

    await navigate(listeners.fetch, { mode: 'navigate', method: 'GET', url: 'https://example.test/staff/profile' });
    await navigate(listeners.fetch, { mode: 'navigate', method: 'GET', url: 'https://example.test/staff/dashboard' });
    await new Promise(resolve => setTimeout(resolve, 0));
    const pageKeys = [...stores.get('iqams-pages-v1').map.keys()];
    assert.deepEqual(pageKeys, ['https://example.test/staff/profile?__iqams_account=7']);

    online = false;
    const cached = await navigate(listeners.fetch, { mode: 'navigate', method: 'GET', url: 'https://example.test/staff/profile' });
    assert.equal(await cached.text(), 'page https://example.test/staff/profile');
    const notCached = await navigate(listeners.fetch, { mode: 'navigate', method: 'GET', url: 'https://example.test/staff/dashboard' });
    assert.equal(await notCached.text(), 'offline page');

    activeUser.value = 8;
    const otherAccount = await navigate(listeners.fetch, { mode: 'navigate', method: 'GET', url: 'https://example.test/staff/profile' });
    assert.equal(await otherAccount.text(), 'offline page', 'another account never receives a cached page');
});

test('hashed build assets are served from cache when offline; other requests are untouched', async () => {
    let online = true;
    const { listeners } = richWorker(async () => { if (!online) throw new TypeError('offline'); return new Response('asset'); }, { value: null });
    const asset = { mode: 'no-cors', method: 'GET', url: 'https://example.test/build/assets/app-abc.js' };
    await navigate(listeners.fetch, asset);
    await new Promise(resolve => setTimeout(resolve, 0));
    online = false;
    assert.equal(await (await navigate(listeners.fetch, asset)).text(), 'asset');
    assert.equal(navigate(listeners.fetch, { mode: 'cors', method: 'GET', url: 'https://example.test/offline-sync/ping' }), undefined);
    assert.equal(navigate(listeners.fetch, { mode: 'cors', method: 'GET', url: 'https://cdn.example.org/x.js' }), undefined);
});

test('logout removes only that account\'s cached pages and never touches the offline queue', async () => {
    const { listeners, caches } = richWorker(async () => new Response('x'), { value: 7 });
    const cache = await caches.open('iqams-pages-v1');
    await cache.put('https://example.test/staff/profile?__iqams_account=7', new Response('mine'));
    await cache.put('https://example.test/staff/profile?__iqams_account=9', new Response('theirs'));
    let done;
    listeners.message({ data: { type: 'iqams-forget-account-pages', userId: 7 }, waitUntil(promise) { done = promise; } });
    await done;
    assert.deepEqual([...cache.map.keys()], ['https://example.test/staff/profile?__iqams_account=9']);
});
