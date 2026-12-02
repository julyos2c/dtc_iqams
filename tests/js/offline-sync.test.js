import test from 'node:test';
import assert from 'node:assert/strict';
import { indicatorState, countRecords, chainOriginals, changedFields, MESSAGES } from '../../resources/js/offline-sync.js';

const zero = { pending: 0, failed: 0, synced: 0, conflicts: 0, rejected: 0 };

test('indicator reports connectivity before queue state and never claims sync while offline', () => {
    assert.equal(indicatorState({ connection: 'offline', syncing: false, counts: { ...zero, pending: 2 } }), 'offline');
    assert.equal(indicatorState({ connection: 'server-unavailable', syncing: false, counts: zero }), 'server-unavailable');
    assert.equal(indicatorState({ connection: 'session-expired', syncing: false, counts: { ...zero, pending: 1 } }), 'session-expired');
    assert.equal(indicatorState({ connection: 'online', syncing: true, counts: { ...zero, pending: 1 } }), 'syncing');
    assert.equal(indicatorState({ connection: 'online', syncing: false, counts: { ...zero, pending: 1 } }), 'pending');
    assert.equal(indicatorState({ connection: 'online', syncing: false, counts: { ...zero, rejected: 1 } }), 'error');
    assert.equal(indicatorState({ connection: 'online', syncing: false, counts: zero, recentlySynced: true }), 'synced');
    assert.equal(indicatorState({ connection: 'online', syncing: false, counts: zero }), 'online');
    assert.equal(indicatorState({ connection: 'unsupported', syncing: false, counts: zero }), 'unsupported');
});

test('records are counted by synchronization state; failures are pending records with errors', () => {
    const counts = countRecords([
        { status: 'pending', attempts: 0 },
        { status: 'syncing', attempts: 2, lastError: 'No connection' },
        { status: 'synced' },
        { status: 'conflict' },
        { status: 'rejected' },
        { status: 'superseded' },
    ]);
    assert.deepEqual(counts, { pending: 2, failed: 1, synced: 1, conflicts: 1, rejected: 1 });
});

test('a second offline edit is based on the first unsynchronized edit, not stale server values', () => {
    const server = { name: 'Server', email: 'a@example.test' };
    const base = chainOriginals(server, [{ name: 'First offline edit' }]);
    assert.deepEqual(base, { name: 'First offline edit', email: 'a@example.test' });
    assert.deepEqual(changedFields({ name: 'First offline edit', email: 'b@example.test' }, base), { email: 'b@example.test' });
    assert.deepEqual(changedFields({ name: ' Server ' }, server), {}, 'whitespace-only edits are not changes');
});

test('required user-facing messages are present verbatim', () => {
    assert.equal(MESSAGES.lost, 'Internet connection lost. Your changes are being saved locally.');
    assert.equal(MESSAGES.saved, 'Your data is saved on this device and waiting for synchronization.');
    assert.equal(MESSAGES.restored, 'Internet connection restored. Synchronizing your pending records.');
    assert.equal(MESSAGES.done, 'All pending changes have been synchronized successfully.');
});
