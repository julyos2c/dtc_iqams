import { mkdirSync } from 'node:fs';
import { launch } from '../../tests/browser/chrome.mjs';
import { setTimeout as delay } from 'node:timers/promises';
const profile = 'tmp/focused-retest-2026-11-29/chrome-diagnostic-2';
mkdirSync(profile, { recursive: true });
const page = await launch(profile);
try {
  console.log('CDP connected');
  const version = await Promise.race([page.send('Browser.getVersion'), delay(5000).then(() => { throw new Error('CDP command timed out'); })]);
  console.log(JSON.stringify(version));
} finally { await page.close(); }