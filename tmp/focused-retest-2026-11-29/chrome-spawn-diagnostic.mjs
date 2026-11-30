import { spawn } from 'node:child_process';
import { mkdirSync } from 'node:fs';
import { setTimeout as delay } from 'node:timers/promises';
const profile='tmp/focused-retest-2026-11-29/chrome-direct-debug'; mkdirSync(profile,{recursive:true});
const p=spawn('C:/Program Files/Google/Chrome/Application/chrome.exe',['--headless','--disable-gpu','--disable-background-networking','--no-first-run','--disable-default-apps','--remote-debugging-port=0','--user-data-dir='+profile,'about:blank'],{windowsHide:true,stdio:['ignore','ignore','pipe']});
p.stderr.on('data',b=>process.stdout.write(b.toString())); p.on('error',e=>console.log('spawn error',e.message)); p.on('exit',(code,signal)=>console.log('exit',code,signal));
await delay(3000); console.log('exitCode after 3s',p.exitCode); if(p.exitCode===null)p.kill();