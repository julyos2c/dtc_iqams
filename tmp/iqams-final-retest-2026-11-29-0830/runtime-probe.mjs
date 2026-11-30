import { mkdirSync } from 'node:fs';
import { join } from 'node:path';
import { tmpdir } from 'node:os';
import { setTimeout as delay } from 'node:timers/promises';
import { launch } from './chrome-isolated.mjs';
const profile=join(tmpdir(),'iqams-tc19-isolated-20261129-runtime-probe'); mkdirSync(profile,{recursive:true});
const page=await launch(profile);
try {
 console.log('Chrome DevTools connected');
 const result=await Promise.race([page.send('Runtime.enable'),delay(5000).then(()=>{throw new Error('Runtime.enable timed out')})]);
 console.log('Runtime enable result',JSON.stringify(result));
} finally { await page.close(); }