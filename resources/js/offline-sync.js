/*
 * Offline-first synchronization UI and form handling for supported IQAMS forms.
 *
 * Supported forms declare data-offline-sync="profile.update|student.contact|profile.avatar".
 * A submission is first committed to IndexedDB (window.IqamsOffline core), then sent to
 * the server. "Synchronized" is shown only after the server confirms the transaction.
 */

export const STATUS = {
    checking: ['Checking connection', 'slate'],
    online: ['Online', 'emerald'],
    offline: ['Offline', 'slate'],
    'server-unavailable': ['Server unavailable', 'amber'],
    'session-expired': ['Sign in to synchronize', 'amber'],
    'wrong-user': ['Signed in as another account', 'amber'],
    unsupported: ['Offline saving unavailable', 'slate'],
    syncing: ['Synchronizing', 'sky'],
    synced: ['Synced', 'emerald'],
    pending: ['Pending Synchronization', 'amber'],
    error: ['Synchronization Error', 'red'],
};

export const MESSAGES = {
    lost: 'Internet connection lost. Your changes are being saved locally.',
    saved: 'Your data is saved on this device and waiting for synchronization.',
    restored: 'Internet connection restored. Synchronizing your pending records.',
    done: 'All pending changes have been synchronized successfully.',
};

const TYPE_LABELS = { 'profile.update': 'Profile details', 'student.contact': 'Contact details', 'profile.avatar': 'Profile photo' };
const AVATAR_TYPES = ['image/jpeg', 'image/png', 'image/webp'];
const MAX_AVATAR_BYTES = 2 * 1024 * 1024;
const FLASH_KEY = 'iqams-offline-flash';

/** Pure: derives the indicator state from connection, activity and counts. */
export function indicatorState({ connection, syncing, counts, recentlySynced }) {
    if (connection === 'unsupported') return 'unsupported';
    if (syncing) return 'syncing';
    if (['offline', 'server-unavailable', 'session-expired', 'wrong-user', 'checking'].includes(connection)) return connection;
    if (counts.failed > 0 || counts.rejected > 0 || counts.conflicts > 0) return 'error';
    if (counts.pending > 0) return 'pending';
    if (recentlySynced) return 'synced';
    return 'online';
}

/** Pure: counts records by display category. */
export function countRecords(rows) {
    const counts = { pending: 0, failed: 0, synced: 0, conflicts: 0, rejected: 0 };
    for (const row of rows) {
        if (row.status === 'pending' || row.status === 'syncing') {
            counts.pending++;
            if (row.attempts > 0 && row.lastError) counts.failed++;
        } else if (row.status === 'synced') counts.synced++;
        else if (row.status === 'conflict') counts.conflicts++;
        else if (row.status === 'rejected') counts.rejected++;
    }
    return counts;
}

/**
 * Pure: the server values a new change is based on. Unsynchronized earlier changes of
 * the same kind are applied first on the server, so they become the new baseline.
 */
export function chainOriginals(serverOriginal, earlierPendingFields) {
    const base = { ...serverOriginal };
    for (const fields of earlierPendingFields) Object.assign(base, fields);
    return base;
}

/** Pure: only fields that differ from the baseline are sent. */
export function changedFields(values, baseline) {
    const changed = {};
    for (const [field, value] of Object.entries(values)) {
        if (String(value ?? '').trim() !== String(baseline[field] ?? '').trim()) changed[field] = value;
    }
    return changed;
}

function core() {
    return window.IqamsOffline;
}

function fileToBase64(file) {
    return file.arrayBuffer().then(buffer => core().toBase64(new Uint8Array(buffer)));
}

function message(form, text, tone = 'info') {
    const target = form.dataset.offlineMessage ? document.querySelector(form.dataset.offlineMessage) : null;
    let node = (target || form.parentElement).querySelector(':scope > [data-offline-form-message]');
    if (!node) {
        node = document.createElement('p');
        node.setAttribute('data-offline-form-message', '');
        node.setAttribute('role', tone === 'error' ? 'alert' : 'status');
        (target || form.parentElement).insertBefore(node, target ? null : form.nextSibling);
    }
    node.className = `mt-2 rounded-lg px-3 py-2 text-sm ${tone === 'error' ? 'bg-red-50 text-red-700' : tone === 'success' ? 'bg-emerald-50 text-emerald-800' : 'bg-amber-50 text-amber-900'}`;
    node.textContent = text;
}

export function offlineSync() {
    return {
        userId: null,
        base: null,
        connection: 'checking',
        syncing: false,
        progress: { done: 0, total: 0 },
        counts: { pending: 0, failed: 0, synced: 0, conflicts: 0, rejected: 0 },
        items: [],
        lastSync: null,
        recentlySynced: false,
        panel: false,
        toasts: [],
        storageWarning: null,
        keyReady: false,
        conflictDetails: {},

        get state() {
            return indicatorState(this);
        },
        get label() {
            const [label] = STATUS[this.state] || STATUS.online;
            return this.state === 'pending' || (this.state === 'offline' && this.counts.pending) ? `${label === 'Offline' ? 'Offline' : label} (${this.counts.pending})` : label;
        },
        get tone() {
            return (STATUS[this.state] || STATUS.online)[1];
        },

        async init() {
            this.userId = Number(this.$el.dataset.userId);
            this.base = this.$el.dataset.base;
            if (!core() || !window.indexedDB || !window.crypto?.subtle) {
                this.connection = 'unsupported';
                this.storageWarning = 'This browser cannot keep IQAMS changes on this device. Changes require an internet connection.';
                return;
            }
            window.IqamsOfflineUi = this;
            try {
                await core().setMeta('activeUser', this.userId);
                await core().forgetKeys(this.userId);
                this.lastSync = await core().getMeta(`lastSync:${this.userId}`);
            } catch (error) {
                this.storageWarning = error.message;
            }

            const flash = sessionStorage.getItem(FLASH_KEY);
            if (flash) {
                sessionStorage.removeItem(FLASH_KEY);
                this.toast(flash, 'success');
            }

            window.addEventListener('online', () => this.check(true));
            window.addEventListener('offline', () => this.setConnection('offline'));
            document.addEventListener('visibilitychange', () => { if (!document.hidden) this.check(true); });
            navigator.serviceWorker?.addEventListener('message', event => {
                if (event.data?.type === 'iqams-sync-finished') this.refresh();
            });
            this.bindLogout();
            await this.refresh();
            await this.restoreForms();
            this.bindForms();
            await this.check(true);
            this.timer = setInterval(() => this.check(true), this.counts.pending ? 15000 : 30000);
        },

        toast(text, tone = 'info') {
            const id = Math.random().toString(36).slice(2);
            this.toasts.push({ id, text, tone });
            setTimeout(() => { this.toasts = this.toasts.filter(t => t.id !== id); }, 7000);
        },

        setConnection(state) {
            if (state === 'offline' && this.connection === 'online') this.toast(MESSAGES.lost, 'warning');
            this.connection = state;
        },

        async check(autoSync = false) {
            const previous = this.connection;
            const result = await core().checkServer(this.base);
            if (result.state === 'online' && Number(result.userId) !== this.userId) {
                this.setConnection('wrong-user');
                return;
            }
            this.setConnection(result.state);
            if (result.state !== 'online') return;
            await this.ensureKey();
            if (autoSync && this.counts.pending > 0 && !this.syncing) {
                if (['offline', 'server-unavailable', 'session-expired'].includes(previous)) this.toast(MESSAGES.restored, 'info');
                await this.syncNow();
            }
        },

        async ensureKey() {
            if (this.keyReady) return true;
            try {
                if (await core().getKey(this.userId)) return (this.keyReady = true);
                const response = await fetch(this.$el.dataset.keyUrl, { credentials: 'same-origin', cache: 'no-store', headers: { Accept: 'application/json' } });
                if (!response.ok) return false;
                const body = await response.json();
                if (Number(body.user_id) !== this.userId) return false;
                await core().storeKey(this.userId, body.key);
                return (this.keyReady = true);
            } catch (error) {
                this.storageWarning = error.message;
                return false;
            }
        },

        async refresh() {
            try {
                const rows = await core().listForUser(this.userId);
                this.counts = countRecords(rows);
                this.items = rows
                    .filter(row => row.status !== 'synced')
                    .concat(rows.filter(row => row.status === 'synced').slice(-5))
                    .map(row => ({
                        uuid: row.uuid,
                        type: row.type,
                        label: TYPE_LABELS[row.type] || row.type,
                        status: row.status,
                        fields: row.summary?.fields || [],
                        createdAt: row.createdAt,
                        attempts: row.attempts || 0,
                        error: row.lastError,
                        conflictFields: row.conflictFields || [],
                    }));
            } catch (error) {
                this.storageWarning = error.message;
            }
        },

        async syncNow() {
            if (this.syncing || !core()) return null;
            if (this.connection !== 'online') {
                await this.check(false);
                if (this.connection !== 'online') return null;
            }
            this.syncing = true;
            this.progress = { done: 0, total: this.counts.pending };
            let result = null;
            try {
                result = await core().syncUser(this.userId, { base: this.base, onProgress: progress => { this.progress = progress; } });
            } catch (error) {
                this.toast(`Synchronization stopped: ${error.message}`, 'error');
            } finally {
                this.syncing = false;
                await this.refresh();
            }
            if (!result) return null;
            if (result.applied || result.conflicts || result.rejected) {
                this.lastSync = new Date().toISOString();
                core().setMeta(`lastSync:${this.userId}`, this.lastSync).catch(() => {});
            }
            if (result.stopped === 'session-expired') this.setConnection('session-expired');
            else if (result.stopped === 'wrong-user') this.setConnection('wrong-user');
            else if (result.stopped) this.setConnection(result.stopped === 'offline' ? 'offline' : 'server-unavailable');
            if (result.applied && !result.stopped && this.counts.pending === 0 && !result.conflicts && !result.rejected) {
                this.recentlySynced = true;
                setTimeout(() => { this.recentlySynced = false; }, 10000);
                this.toast(MESSAGES.done, 'success');
            }
            if (result.conflicts) this.toast('Some changes conflict with newer information on the server. Open the sync panel to choose which version to keep.', 'warning');
            if (result.rejected) this.toast('Some changes were not accepted by the server. Open the sync panel for details.', 'error');
            window.dispatchEvent(new CustomEvent('iqams:offline-synced', { detail: result }));
            return result;
        },

        async retryFailed() {
            const rows = await core().listForUser(this.userId);
            await Promise.all(rows.filter(r => r.status === 'pending' && r.attempts > 0).map(r => core().update(r.uuid, { lastError: null })));
            await this.refresh();
            return this.syncNow();
        },

        async details(item) {
            if (this.conflictDetails[item.uuid]) return;
            const rows = await core().listForUser(this.userId);
            const row = rows.find(r => r.uuid === item.uuid);
            if (!row?.resultIv) return;
            try {
                const key = await core().getKey(this.userId);
                const body = await core().decryptJson(key, row.resultIv, row.resultData);
                this.conflictDetails = { ...this.conflictDetails, [item.uuid]: body.conflicts || [] };
            } catch (error) {
                this.conflictDetails = { ...this.conflictDetails, [item.uuid]: [] };
            }
        },

        async resolve(item, choice) {
            const token = document.querySelector('meta[name="csrf-token"]')?.content;
            try {
                const response = await fetch(`${this.$el.dataset.resolveUrl}/${item.uuid}/resolve`, {
                    method: 'POST',
                    credentials: 'same-origin',
                    headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': token || '' },
                    body: JSON.stringify({ choice }),
                });
                const body = await response.json().catch(() => ({}));
                if (!response.ok) throw new Error(body.message || `The server answered ${response.status}.`);
                await core().update(item.uuid, { status: 'synced', confirmedAt: new Date().toISOString(), iv: undefined, data: undefined, resultIv: undefined, resultData: undefined });
                await this.refresh();
                sessionStorage.setItem(FLASH_KEY, choice === 'client' ? 'Your device version was applied.' : 'The server version was kept.');
                window.location.reload();
            } catch (error) {
                this.toast(`Could not resolve the conflict: ${error.message}`, 'error');
            }
        },

        async dismiss(item) {
            try {
                await core().remove(item.uuid);
                await this.refresh();
            } catch (error) {
                this.toast(error.message, 'error');
            }
        },

        /** Recovery: downloads this account's unsynchronized changes as readable JSON. */
        async exportPending() {
            const rows = (await core().listForUser(this.userId)).filter(r => r.status !== 'synced');
            const entries = [];
            for (const row of rows) {
                entries.push({ id: row.uuid, type: row.type, status: row.status, savedAt: row.createdAt, lastError: row.lastError || null, data: await core().decryptRecord(row) });
            }
            const blob = new Blob([JSON.stringify({ account: this.userId, exportedAt: new Date().toISOString(), changes: entries }, null, 2)], { type: 'application/json' });
            const link = Object.assign(document.createElement('a'), { href: URL.createObjectURL(blob), download: `iqams-unsynced-changes-${new Date().toISOString().slice(0, 10)}.json` });
            document.body.appendChild(link);
            link.click();
            link.remove();
            setTimeout(() => URL.revokeObjectURL(link.href), 1000);
        },

        async requestPersistence() {
            try {
                if (navigator.storage?.persist && !(await navigator.storage.persisted())) await navigator.storage.persist();
                const estimate = await navigator.storage?.estimate?.();
                if (estimate && estimate.quota && estimate.quota - estimate.usage < 5 * 1024 * 1024) {
                    this.storageWarning = 'This device is almost out of storage for offline data. Synchronize soon.';
                }
            } catch (error) { /* best effort */ }
        },

        registerBackgroundSync() {
            navigator.serviceWorker?.ready?.then(registration => registration.sync?.register('iqams-offline-sync')).catch(() => {});
        },

        bindLogout() {
            document.addEventListener('submit', event => {
                const form = event.target;
                if (!(form instanceof HTMLFormElement) || !/\/logout$/.test(new URL(form.action, location.href).pathname)) return;
                // Pending changes stay (encrypted, owned by this account); the key and cached pages are removed.
                core().setMeta('activeUser', null).catch(() => {});
                core().forgetKeys(null).catch(() => {});
                navigator.serviceWorker?.controller?.postMessage({ type: 'iqams-forget-account-pages', userId: this.userId });
            }, true);
        },

        async pendingFor(type) {
            const rows = await core().listForUser(this.userId);
            return rows.filter(r => r.type === type && ['pending', 'syncing'].includes(r.status));
        },

        async restoreForms() {
            for (const form of document.querySelectorAll('form[data-offline-sync]')) {
                for (const type of form.dataset.offlineSync.split(',')) {
                    const pending = await this.pendingFor(type);
                    if (!pending.length) continue;
                    const latest = await core().decryptRecord(pending[pending.length - 1]);
                    if (!latest) continue;
                    if (type === 'profile.avatar' && latest.file) {
                        const preview = form.dataset.offlinePreview && document.querySelector(form.dataset.offlinePreview);
                        if (preview) preview.src = `data:${latest.mime};base64,${latest.file}`;
                    } else if (latest.fields) {
                        for (const [field, value] of Object.entries(latest.fields)) {
                            const input = form.elements.namedItem(field);
                            if (input && 'value' in input && input.type !== 'hidden') input.value = value ?? '';
                        }
                    }
                    message(form, `Unsynchronized ${TYPE_LABELS[type].toLowerCase()} saved on this device ${new Date(pending[pending.length - 1].createdAt).toLocaleString()}. It will be sent automatically.`);
                }
            }
        },

        bindForms() {
            for (const form of document.querySelectorAll('form[data-offline-sync]')) {
                form.addEventListener('submit', event => this.handleSubmit(form, event));
            }
        },

        async handleSubmit(form, event) {
            if (form.dataset.offlineBypass === '1') return;
            const passwordFilled = [...form.querySelectorAll('input[type="password"]')].some(input => input.value);
            if (passwordFilled) {
                // Password changes are never stored on the device and need the server.
                if (this.connection !== 'online') {
                    event.preventDefault();
                    message(form, 'Password changes need an internet connection. Nothing was saved; try again when you are online.', 'error');
                }
                return;
            }
            event.preventDefault();
            if (!form.checkValidity()) {
                form.reportValidity();
                return;
            }

            let transactions;
            try {
                transactions = await this.buildTransactions(form);
            } catch (error) {
                message(form, error.message, 'error');
                return;
            }
            if (!transactions.length) {
                message(form, 'No changes to save.', 'info');
                return;
            }

            try {
                for (const tx of transactions) {
                    if (tx.type === 'profile.avatar') {
                        // A newer photo replaces an older unsent one; the older one is kept but not sent.
                        for (const older of await this.pendingFor('profile.avatar')) await core().update(older.uuid, { status: 'superseded', lastError: null });
                    }
                    tx.uuid = (await core().enqueue(this.userId, tx.type, tx.payload, tx.summary)).uuid;
                }
            } catch (error) {
                if (this.connection === 'online') {
                    // Device storage failed but the server is reachable: submit normally instead.
                    form.dataset.offlineBypass = '1';
                    form.requestSubmit ? form.requestSubmit() : form.submit();
                    return;
                }
                message(form, `${error.message} Your change was NOT saved. Keep this page open and try again when connected.`, 'error');
                return;
            }

            this.requestPersistence();
            this.registerBackgroundSync();
            await this.refresh();

            if (this.connection !== 'online') await this.check(false);
            if (this.connection !== 'online') {
                message(form, 'Saved on this device. It will be sent to IQAMS automatically when the connection returns.');
                this.toast(MESSAGES.saved, 'info');
                const file = transactions.find(t => t.type === 'profile.avatar');
                const preview = form.dataset.offlinePreview && document.querySelector(form.dataset.offlinePreview);
                if (file && preview) preview.src = `data:${file.payload.mime};base64,${file.payload.file}`;
                return;
            }

            message(form, 'Saved on this device. Sending to IQAMS…');
            const result = await this.syncNow();
            const rows = await core().listForUser(this.userId);
            const mine = rows.filter(r => transactions.some(t => t.uuid === r.uuid));
            const rejected = mine.find(r => r.status === 'rejected');
            if (rejected) {
                message(form, rejected.lastError || 'The server did not accept this change.', 'error');
                return;
            }
            if (mine.some(r => r.status === 'conflict')) {
                message(form, 'This change conflicts with newer information on the server. Open the sync panel to choose which version to keep.', 'error');
                this.panel = true;
                return;
            }
            if (mine.length && mine.every(r => r.status === 'synced')) {
                sessionStorage.setItem(FLASH_KEY, 'Saved and confirmed by the IQAMS server.');
                window.location.reload();
                return;
            }
            message(form, result?.stopped === 'session-expired'
                ? 'Saved on this device. Sign in again to send it to IQAMS.'
                : 'Saved on this device. It will be sent to IQAMS automatically.');
        },

        async buildTransactions(form) {
            const transactions = [];
            const types = form.dataset.offlineSync.split(',');

            for (const type of types.filter(t => t !== 'profile.avatar')) {
                const fields = (form.dataset.offlineFields || '').split(',').map(f => f.trim()).filter(Boolean);
                const serverOriginal = JSON.parse(form.dataset.offlineOriginal || '{}');
                const earlier = [];
                for (const record of await this.pendingFor(type)) {
                    const payload = await core().decryptRecord(record);
                    if (payload?.fields) earlier.push(payload.fields);
                }
                const original = chainOriginals(serverOriginal, earlier);
                const values = Object.fromEntries(fields.filter(f => form.elements.namedItem(f)).map(f => [f, form.elements.namedItem(f).value]));
                const changed = changedFields(values, original);
                if (Object.keys(changed).length) {
                    transactions.push({ type, payload: { fields: changed, original: Object.fromEntries(Object.keys(changed).map(f => [f, original[f] ?? null])) }, summary: { fields: Object.keys(changed) } });
                }
            }

            if (types.includes('profile.avatar')) {
                const file = form.querySelector('input[type="file"][name="avatar"]')?.files?.[0];
                if (file) {
                    if (!AVATAR_TYPES.includes(file.type)) throw new Error('The photo must be a JPG, PNG or WebP image.');
                    if (file.size > MAX_AVATAR_BYTES) throw new Error('The photo must not be larger than 2 MB.');
                    transactions.push({
                        type: 'profile.avatar',
                        payload: { file: await fileToBase64(file), mime: file.type, name: file.name, size: file.size, lastModified: file.lastModified, original_avatar_path: form.dataset.offlineAvatarPath || null },
                        summary: { fields: ['avatar'], name: file.name, size: file.size },
                    });
                }
            }

            return transactions;
        },
    };
}
