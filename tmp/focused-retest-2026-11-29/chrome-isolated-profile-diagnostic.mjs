import { spawn } from 'node:child_process';
import { mkdirSync, readFileSync, existsSync } from 'node:fs';
import { join } from 'node:path';
import { tmpdir } from 'node:os';
import { setTimeout as delay } from 'node:timers/promises';
const profile=join(tmpdir(),'iqams-tc19-isolated-20261129-b');
mkdirSync(profile,{recursive:true});
const chrome=spawn('C:/Program Files/Google/Chrome/Application/chrome.exe',[
 '--headless=new','--disable-gpu','--disable-background-networking','--no-first-run','--no-default-browser-check','--disable-default-apps',
 '--disable-crash-reporter','--disable-breakpad','--disable-features=Crashpad','--disable-gpu-sandbox','--in-process-gpu','--crash-dumps-dir='+profile,
 '--remote-debugging-port=0','--user-data-dir='+profile,'about:blank'],{windowsHide:true,stdio:['ignore','ignore','pipe']});
chrome.stderr.on('data',d=>process.stdout.write(d.toString())); chrome.on('error',e=>console.log('spawn error',e.message)); chrome.on('exit',(code,signal)=>console.log('exit',code,signal));
await delay(2500);
console.log('profile',profile,'exitCode',chrome.exitCode,'devtoolsFile',existsSync(join(profile,'DevToolsActivePort')));
if(existsSync(join(profile,'DevToolsActivePort'))) console.log('port',readFileSync(join(profile,'DevToolsActivePort'),'utf8').split(/\r?\n/)[0]);
if(chrome.exitCode===null) chrome.kill();