import test from 'node:test';
import assert from 'node:assert/strict';
import { validateReceipts } from '../../public/scanner-preview/queue.js';

const batch = [{event_uuid: 'one'}, {event_uuid: 'two'}];
const receipt = (index) => ({ index, event_uuid: batch[index].event_uuid, receipt_id: 'attendance-' + (index + 1), status: 'confirmed' });
const reply = () => ({ mode: 'operational', session_id: 'lease', receipts: [receipt(0), receipt(1)] });

test('operational batches require distinct durable receipts for every submitted event', () => {
    validateReceipts(reply(), 'operational', 'lease', batch);
    for (const change of [
        r => r.receipts.pop(), r => r.receipts.reverse(), r => r.session_id = 'other',
        r => r.receipts[0].status = 'synchronized', r => r.receipts[0].receipt_id = 'receipt-1',
        r => r.receipts[0].receipt_id = null, r => r.receipts[1].receipt_id = 'attendance-1',
        r => r.receipts[1].event_uuid = 'one', r => r.mode = 'rehearsal',
    ]) {
        const invalid = reply();
        change(invalid);
        assert.throws(() => validateReceipts(invalid, 'operational', 'lease', batch));
    }
});
