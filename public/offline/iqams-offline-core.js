/*
 * IQAMS offline core.
 *
 * Shared by pages (classic <script>) and the service worker (importScripts):
 *  - IndexedDB queue of offline transactions (survives refresh, browser restart,
 *    application and service-worker updates: schema changes are additive only);
 *  - per-account AES-GCM encryption with a non-extractable key, so another
 *    account on the same browser cannot read this account's pending records;
 *  - real server reachability checks (not navigator.onLine alone);
 *  - ordered, idempotent synchronization that only marks a record synchronized
 *    after the server confirms it, and never deletes unconfirmed records.
 */
(function (global) {
    'use strict';

    var DB_NAME = 'iqams-offline';
    var DB_VERSION = 1;
    var RECORD_VERSION = 1;
    var TX = 'transactions';
    var KEYS = 'keys';
    var META = 'meta';
    var SYNCED_RETENTION = 30;
    var dbPromise = null;

    function StorageError(message, cause) {
        var error = new Error(message);
        error.name = 'IqamsStorageError';
        error.cause = cause;
        return error;
    }

    function request(req) {
        return new Promise(function (resolve, reject) {
            req.onsuccess = function () { resolve(req.result); };
            req.onerror = function () { reject(req.error); };
        });
    }

    function openDb() {
        if (dbPromise) return dbPromise;
        dbPromise = new Promise(function (resolve, reject) {
            if (!global.indexedDB) {
                reject(StorageError('This browser does not allow IQAMS to store data on this device.'));
                return;
            }
            var req;
            try {
                req = global.indexedDB.open(DB_NAME, DB_VERSION);
            } catch (error) {
                reject(StorageError('Offline storage is blocked in this browser.', error));
                return;
            }
            req.onupgradeneeded = function (event) {
                var db = req.result;
                // Additive migrations only. Never delete stores holding pending work.
                if (event.oldVersion < 1) {
                    var store = db.createObjectStore(TX, { keyPath: 'uuid' });
                    store.createIndex('user', 'userId', { unique: false });
                    db.createObjectStore(KEYS, { keyPath: 'userId' });
                    db.createObjectStore(META, { keyPath: 'key' });
                }
            };
            req.onsuccess = function () {
                var db = req.result;
                db.onversionchange = function () { db.close(); dbPromise = null; };
                resolve(db);
            };
            req.onerror = function () { dbPromise = null; reject(StorageError('Offline storage could not be opened.', req.error)); };
        });
        return dbPromise;
    }

    /* Runs fn inside one IndexedDB transaction and resolves only after it commits. */
    function withStore(names, mode, fn) {
        return openDb().then(function (db) {
            return new Promise(function (resolve, reject) {
                var tx;
                try {
                    tx = db.transaction(names, mode);
                } catch (error) {
                    reject(StorageError('Offline storage is unavailable.', error));
                    return;
                }
                var result;
                tx.oncomplete = function () { resolve(result); };
                tx.onerror = function () { reject(classify(tx.error)); };
                tx.onabort = function () { reject(classify(tx.error || new Error('aborted'))); };
                Promise.resolve()
                    .then(function () { return fn(tx); })
                    .then(function (value) { result = value; }, function (error) {
                        try { tx.abort(); } catch (ignored) { /* already finished */ }
                        reject(error);
                    });
            });
        });
    }

    function classify(error) {
        if (error && (error.name === 'QuotaExceededError' || /quota/i.test(String(error.message)))) {
            return StorageError('This device is out of storage space for offline data. Free some space or synchronize, then try again.', error);
        }
        return error && error.name === 'IqamsStorageError' ? error : StorageError('The change could not be saved on this device.', error);
    }

    /* ---------- encoding and encryption ---------- */

    function toBase64(bytes) {
        bytes = bytes instanceof ArrayBuffer ? new Uint8Array(bytes) : bytes;
        var binary = '';
        for (var i = 0; i < bytes.length; i += 0x8000) {
            binary += String.fromCharCode.apply(null, bytes.subarray(i, i + 0x8000));
        }
        return global.btoa(binary);
    }

    function fromBase64(text) {
        var binary = global.atob(text);
        var bytes = new Uint8Array(binary.length);
        for (var i = 0; i < binary.length; i++) bytes[i] = binary.charCodeAt(i);
        return bytes;
    }

    function getKey(userId) {
        return withStore([KEYS], 'readonly', function (tx) {
            return request(tx.objectStore(KEYS).get(Number(userId)));
        }).then(function (row) { return row ? row.key : null; });
    }

    /* Imports the server-provided raw key as non-extractable and keeps only the CryptoKey. */
    function storeKey(userId, rawBase64) {
        return global.crypto.subtle.importKey('raw', fromBase64(rawBase64), { name: 'AES-GCM' }, false, ['encrypt', 'decrypt'])
            .then(function (key) {
                return withStore([KEYS], 'readwrite', function (tx) {
                    tx.objectStore(KEYS).put({ userId: Number(userId), key: key, storedAt: new Date().toISOString() });
                }).then(function () { return key; });
            });
    }

    /*
     * Shared computers: only the signed-in account's key is kept on the device.
     * Other accounts' pending records stay encrypted (and are still delivered by
     * the server-side key once their owner signs in), but cannot be read here.
     */
    function forgetKeys(exceptUserId) {
        return withStore([KEYS], 'readwrite', function (tx) {
            var store = tx.objectStore(KEYS);
            return request(store.getAllKeys()).then(function (ids) {
                ids.forEach(function (id) {
                    if (exceptUserId === null || exceptUserId === undefined || Number(id) !== Number(exceptUserId)) store.delete(id);
                });
            });
        });
    }

    function encryptJson(key, value) {
        var iv = global.crypto.getRandomValues(new Uint8Array(12));
        var plain = new TextEncoder().encode(JSON.stringify(value));
        return global.crypto.subtle.encrypt({ name: 'AES-GCM', iv: iv }, key, plain).then(function (cipher) {
            return { iv: toBase64(iv), data: toBase64(cipher) };
        });
    }

    function decryptJson(key, iv, data) {
        return global.crypto.subtle.decrypt({ name: 'AES-GCM', iv: fromBase64(iv) }, key, fromBase64(data)).then(function (plain) {
            return JSON.parse(new TextDecoder().decode(plain));
        });
    }

    function uuid() {
        if (global.crypto && typeof global.crypto.randomUUID === 'function') return global.crypto.randomUUID();
        var b = global.crypto.getRandomValues(new Uint8Array(16));
        b[6] = (b[6] & 0x0f) | 0x40;
        b[8] = (b[8] & 0x3f) | 0x80;
        var h = Array.prototype.map.call(b, function (x) { return (x + 0x100).toString(16).slice(1); }).join('');
        return h.slice(0, 8) + '-' + h.slice(8, 12) + '-' + h.slice(12, 16) + '-' + h.slice(16, 20) + '-' + h.slice(20);
    }

    /* ---------- queue ---------- */

    /*
     * Saves a transaction. Resolves only after IndexedDB has committed it, so
     * callers never report "saved on this device" for a failed write.
     */
    function enqueue(userId, type, payload, summary) {
        userId = Number(userId);
        return getKey(userId).then(function (key) {
            if (!key) {
                throw StorageError('Offline saving is not ready on this device yet. Open IQAMS once while connected, then try again.');
            }
            return encryptJson(key, payload);
        }).then(function (sealed) {
            var now = new Date().toISOString();
            var record = {
                uuid: uuid(),
                v: RECORD_VERSION,
                userId: userId,
                type: type,
                status: 'pending',
                createdAt: now,
                updatedAt: now,
                attempts: 0,
                lastError: null,
                iv: sealed.iv,
                data: sealed.data,
                summary: summary || {},
            };
            return withStore([TX], 'readwrite', function (tx) {
                tx.objectStore(TX).add(record);
            }).then(function () { return record; });
        });
    }

    function listForUser(userId) {
        return withStore([TX], 'readonly', function (tx) {
            return request(tx.objectStore(TX).index('user').getAll(Number(userId)));
        }).then(function (rows) {
            return (rows || []).sort(function (a, b) { return a.createdAt < b.createdAt ? -1 : a.createdAt > b.createdAt ? 1 : 0; });
        });
    }

    function update(uuidValue, changes) {
        return withStore([TX], 'readwrite', function (tx) {
            var store = tx.objectStore(TX);
            return request(store.get(uuidValue)).then(function (row) {
                if (!row) return null;
                Object.keys(changes).forEach(function (k) {
                    if (changes[k] === undefined) delete row[k]; else row[k] = changes[k];
                });
                row.updatedAt = new Date().toISOString();
                store.put(row);
                return row;
            });
        });
    }

    /* Removes a record the server has already answered (synchronized, resolved or dismissed). */
    function remove(uuidValue) {
        return withStore([TX], 'readwrite', function (tx) {
            var store = tx.objectStore(TX);
            return request(store.get(uuidValue)).then(function (row) {
                if (row && (row.status === 'pending' || row.status === 'syncing')) {
                    throw StorageError('Unsynchronized changes cannot be removed.');
                }
                if (row) store.delete(uuidValue);
            });
        });
    }

    function decryptRecord(record) {
        if (!record.iv || !record.data) return Promise.resolve(null);
        return getKey(record.userId).then(function (key) {
            return key ? decryptJson(key, record.iv, record.data) : null;
        }).catch(function () { return null; });
    }

    function setMeta(key, value) {
        return withStore([META], 'readwrite', function (tx) {
            if (value === null || value === undefined) tx.objectStore(META).delete(key);
            else tx.objectStore(META).put({ key: key, value: value });
        });
    }

    function getMeta(key) {
        return withStore([META], 'readonly', function (tx) {
            return request(tx.objectStore(META).get(key));
        }).then(function (row) { return row ? row.value : null; });
    }

    function pruneSynced(userId) {
        return listForUser(userId).then(function (rows) {
            var synced = rows.filter(function (r) { return r.status === 'synced'; });
            var excess = synced.slice(0, Math.max(0, synced.length - SYNCED_RETENTION));
            if (!excess.length) return;
            return withStore([TX], 'readwrite', function (tx) {
                excess.forEach(function (r) { tx.objectStore(TX).delete(r.uuid); });
            });
        });
    }

    /* ---------- connectivity ---------- */

    function checkServer(base, timeoutMs) {
        if (global.navigator && global.navigator.onLine === false) {
            return Promise.resolve({ state: 'offline' });
        }
        var controller = typeof AbortController === 'function' ? new AbortController() : null;
        var timer = setTimeout(function () { if (controller) controller.abort(); }, timeoutMs || 6000);
        return global.fetch(new URL('offline-sync/ping', base).href, {
            credentials: 'same-origin',
            cache: 'no-store',
            redirect: 'manual',
            headers: { Accept: 'application/json' },
            signal: controller ? controller.signal : undefined,
        }).then(function (response) {
            clearTimeout(timer);
            if (response.type === 'opaqueredirect' || response.status === 401 || response.status === 419 || response.status === 403) {
                return { state: 'session-expired' };
            }
            if (!response.ok) return { state: 'server-unavailable', status: response.status };
            return response.json().then(function (body) {
                return { state: 'online', userId: body.user_id };
            }, function () { return { state: 'server-unavailable' }; });
        }, function (error) {
            clearTimeout(timer);
            return { state: error && error.name === 'AbortError' ? 'server-unavailable' : 'offline' };
        });
    }

    /* ---------- synchronization ---------- */

    function postTransaction(base, record) {
        return global.fetch(new URL('offline-sync/transactions', base).href, {
            method: 'POST',
            credentials: 'same-origin',
            cache: 'no-store',
            redirect: 'manual',
            headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-IQAMS-Sync': '1' },
            body: JSON.stringify({
                uuid: record.uuid,
                type: record.type,
                user_id: record.userId,
                created_at: record.createdAt,
                iv: record.iv,
                data: record.data,
            }),
        });
    }

    function sealResult(record, body) {
        return getKey(record.userId).then(function (key) {
            return key ? encryptJson(key, body) : null;
        }).catch(function () { return null; });
    }

    function withLock(fn) {
        if (global.navigator && global.navigator.locks && global.navigator.locks.request) {
            return global.navigator.locks.request('iqams-offline-sync', { ifAvailable: true }, function (lock) {
                return lock ? fn() : { stopped: 'busy', applied: 0, conflicts: 0, rejected: 0 };
            });
        }
        return fn();
    }

    /*
     * Sends this account's pending transactions in creation order. A transient
     * failure stops the run so later changes are never applied before earlier
     * ones; the record stays pending for automatic retry.
     */
    function syncUser(userId, options) {
        options = options || {};
        var base = options.base;
        var onProgress = options.onProgress || function () {};
        userId = Number(userId);

        return withLock(function () {
            var summary = { stopped: null, applied: 0, conflicts: 0, rejected: 0, total: 0 };
            return listForUser(userId).then(function (rows) {
                var queue = rows.filter(function (r) { return r.status === 'pending' || r.status === 'syncing'; });
                summary.total = queue.length;
                var index = 0;

                function next() {
                    if (index >= queue.length) return summary;
                    var record = queue[index++];
                    onProgress({ done: index - 1, total: queue.length, uuid: record.uuid });

                    return update(record.uuid, { status: 'syncing', lastAttemptAt: new Date().toISOString() })
                        .then(function () { return postTransaction(base, record); })
                        .then(function (response) { return handleResponse(record, response, summary); },
                            function () {
                                summary.stopped = 'offline';
                                return update(record.uuid, { status: 'pending', attempts: (record.attempts || 0) + 1, lastError: 'No connection to the IQAMS server.' });
                            })
                        .then(function () { return summary.stopped ? summary : next(); });
                }

                return next();
            }).then(function (result) {
                onProgress({ done: result.total, total: result.total, finished: true });
                return pruneSynced(userId).then(function () { return result; }, function () { return result; });
            });
        });
    }

    function handleResponse(record, response, summary) {
        var transient = function (stop, message) {
            summary.stopped = stop;
            return update(record.uuid, { status: 'pending', attempts: (record.attempts || 0) + 1, lastError: message });
        };

        if (response.type === 'opaqueredirect' || response.status === 401 || response.status === 419) {
            return transient('session-expired', 'Sign in again to synchronize this change.');
        }
        if (response.status === 403) {
            return transient('session-expired', 'Your account cannot synchronize right now. Sign in again or complete any required password change.');
        }
        if (response.status === 429 || response.status >= 500) {
            return transient('server-unavailable', 'The IQAMS server is temporarily unavailable (' + response.status + ').');
        }

        return response.json().then(function (body) {
            if (response.status === 409 && body.status === 'wrong_user') {
                return transient('wrong-user', body.message || 'Signed in as a different account.');
            }
            if (body.status === 'applied' || body.status === 'resolved') {
                summary.applied++;
                // Confirmed by the server: keep a non-sensitive history entry only.
                return update(record.uuid, { status: 'synced', confirmedAt: body.confirmed_at || new Date().toISOString(), lastError: null, iv: undefined, data: undefined, appliedFields: body.applied_fields || [] });
            }
            if (body.status === 'conflict') {
                summary.conflicts++;
                return sealResult(record, body).then(function (sealed) {
                    return update(record.uuid, {
                        status: 'conflict', lastError: null, confirmedAt: body.confirmed_at,
                        conflictFields: (body.conflicts || []).map(function (c) { return c.field; }),
                        resultIv: sealed ? sealed.iv : undefined, resultData: sealed ? sealed.data : undefined,
                    });
                });
            }
            if (body.status === 'rejected' || response.status === 422) {
                summary.rejected++;
                var errors = body.errors || {};
                var messages = Object.keys(errors).reduce(function (all, field) { return all.concat(errors[field]); }, []);
                return update(record.uuid, { status: 'rejected', lastError: messages.join(' ') || body.message || 'The server did not accept this change.', errors: errors });
            }
            return transient('server-unavailable', 'Unexpected server response.');
        }, function () {
            return transient('server-unavailable', 'Unexpected server response (' + response.status + ').');
        });
    }

    global.IqamsOffline = {
        version: RECORD_VERSION,
        openDb: openDb,
        enqueue: enqueue,
        listForUser: listForUser,
        update: update,
        remove: remove,
        decryptRecord: decryptRecord,
        decryptJson: decryptJson,
        getKey: getKey,
        storeKey: storeKey,
        forgetKeys: forgetKeys,
        setMeta: setMeta,
        getMeta: getMeta,
        checkServer: checkServer,
        syncUser: syncUser,
        toBase64: toBase64,
        uuid: uuid,
    };
})(typeof self !== 'undefined' ? self : this);
