import { mkdirSync } from 'node:fs';
import { join } from 'node:path';
import { tmpdir } from 'node:os';
import { launch } from './chrome-isolated.mjs';
const profile=join(tmpdir(),'iqams-tc19-isolated-20261129-runtime'); mkdirSync(profile,{recursive:true});
const page=await launch(profile);
try {
 console.log('Chrome DevTools connected');
 console.log('Metrics',JSON.stringify(await page.send('Emulation.setDeviceMetricsOverride',{width:1440,height:1080,deviceScaleFactor:1,mobile:false})));

 console.log('Navigate',JSON.stringify(await page.send('Page.navigate',{url:'about:blank'})));
 console.log('Runtime enable',JSON.stringify(await page.send('Runtime.enable')));
 console.log('Runtime',await page.evaluate('1+1'));
} finally { await page.close(); }