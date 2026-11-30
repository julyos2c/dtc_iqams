import { spawn } from 'node:child_process';
import { mkdirSync,readFileSync } from 'node:fs';
import { join } from 'node:path';
import { tmpdir } from 'node:os';
import { once } from 'node:events';
import { setTimeout as delay } from 'node:timers/promises';
const profile=join(tmpdir(),'iqams-tc19-isolated-20261129-session-pagefirst'); mkdirSync(profile,{recursive:true});
const chrome=spawn('C:/Program Files/Google/Chrome/Application/chrome.exe',['--headless=new','--disable-gpu','--disable-background-networking','--no-first-run','--no-default-browser-check','--disable-default-apps','--disable-crash-reporter','--disable-breakpad','--disable-features=Crashpad','--disable-gpu-sandbox','--in-process-gpu','--crash-dumps-dir='+profile,'--remote-debugging-port=0','--user-data-dir='+profile,'about:blank'],{windowsHide:true,stdio:['ignore','ignore','pipe']});
chrome.stderr.on('data',d=>process.stdout.write(d.toString()));
let socket;
try {
 let port; for(let i=0;i<60;i++){if(chrome.exitCode!==null)throw Error('Chrome exited');try{port=Number(readFileSync(join(profile,'DevToolsActivePort'),'utf8').split(/\r?\n/)[0]);}catch{} if(port)break; await delay(100);}
 const list=await (await fetch('http://127.0.0.1:'+port+'/json/list')).json(); const tab=list.find(x=>x.type==='page'); const info=readFileSync(join(profile,'DevToolsActivePort'),'utf8').split(/\r?\n/); const browserUrl='ws://127.0.0.1:'+port+info[1];
 console.log('target',tab.id,'browser socket',browserUrl);
 socket=new WebSocket(browserUrl); await once(socket,'open'); let n=0; const pending=new Map();
 socket.onmessage=({data})=>{const m=JSON.parse(data); if(m.id&&pending.has(m.id)){const p=pending.get(m.id);pending.delete(m.id);m.error?p.reject(new Error(m.error.message)):p.resolve(m.result);}};
 const send=(method,params={},sessionId)=>new Promise((resolve,reject)=>{const id=++n;const timer=setTimeout(()=>{pending.delete(id);reject(new Error(method+' timed out'));},5000);pending.set(id,{resolve:v=>{clearTimeout(timer);resolve(v)},reject:e=>{clearTimeout(timer);reject(e)}});socket.send(JSON.stringify({id,method,params,...(sessionId?{sessionId}:{})}));});
 const attached=await send('Target.attachToTarget',{targetId:tab.id,flatten:true}); console.log('attached',JSON.stringify(attached)); const s=attached.sessionId;
 console.log('PageEnable',JSON.stringify(await send('Page.enable',{},s)));
 console.log('RuntimeEnable',JSON.stringify(await send('Runtime.enable',{},s)));
 console.log('PageEnable',JSON.stringify(await send('Page.enable',{},s)));
 console.log('Navigate',JSON.stringify(await send('Page.navigate',{url:'about:blank'},s)));
 console.log('Evaluate',JSON.stringify(await send('Runtime.evaluate',{expression:'1+1',returnByValue:true},s)));
} catch(e) { console.log('DIAG',e.stack||e); } finally { if(socket) socket.close(); chrome.kill(); }