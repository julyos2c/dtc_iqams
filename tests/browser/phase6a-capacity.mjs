import assert from 'node:assert/strict';
import { mkdtempSync, readFileSync, readdirSync, rmSync, statSync } from 'node:fs';
import { execFileSync } from 'node:child_process';
import { tmpdir } from 'node:os';
import { join } from 'node:path';
import { setTimeout as delay } from 'node:timers/promises';
import { launch, until } from './chrome.mjs';

const dir = join(tmpdir(),'iqams-phase6a-capacity');
const base = 'http://127.0.0.1:18627';
const account = JSON.parse(readFileSync(join(dir,'operator.json')));
const cards = JSON.parse(readFileSync(join(dir,'automation-cards.json')));
const privacy = process.argv.includes('--privacy');
const profile = privacy ? readdirSync(dir).filter(name=>name.startsWith('chrome-')).map(name=>join(dir,name))
    .sort((a,b)=>statSync(b).birthtimeMs-statSync(a).birthtimeMs)[0] : mkdtempSync(join(dir,'chrome-'));
if (privacy) rmSync(join(profile,'DevToolsActivePort'),{force:true});
const page = await launch(profile);
try {
    await page.send('Network.enable');
    await page.send('Network.setBlockedURLs',{urls:['https://*','*:5173/*']});
    const navigate = path => page.send('Page.navigate',{url:base+path});
    if (privacy) {
        await navigate('/login');
        await until(page,'document.readyState==="complete" && location.origin==='+JSON.stringify(base));
        const status = () => page.evaluate("(async()=> (await fetch('/scanner-security/monitor',{headers:{Accept:'application/json'}})).status)()");
        const login = async () => {
            await navigate('/login');
            await until(page,'!!document.querySelector("[name=user_id]")');
            return page.evaluate(`(async()=>{const form=new FormData(document.querySelector('[name=user_id]').form);
                form.set('user_id','station-operator');form.set('password',${JSON.stringify(account.password)});
                return (await fetch('/login',{method:'POST',redirect:'manual',body:form})).status})()`);
        };
        const stored = await page.evaluate(`(async()=>{const q=await import('/scanner-preview/queue.js');
            const db=await q.openQueue(true); const rows=await new Promise(resolve=>{const req=db.transaction('events').objectStore('events').getAll();req.onsuccess=()=>resolve(req.result)});
            const keys=await q.openQueue(); const pair=await q.context(keys,undefined,'key:1');
            return {total:rows.length,pending:rows.filter(r=>r.sync_status==='pending').length,rawCards:rows.filter(r=>'qr_code' in r).length,extractable:pair.privateKey.extractable};
        })()`);
        assert.deepEqual(stored,{total:370,pending:0,rawCards:0,extractable:false});
        if (await status()===401) await login();
        const logout = await page.evaluate(`(async()=>{
            const cookie=document.cookie.split('; ').find(c=>c.startsWith('XSRF-TOKEN='));
            const response=await fetch('/logout',{method:'POST',headers:{'X-XSRF-TOKEN':decodeURIComponent(cookie.slice(11))},redirect:'manual'});
            return response.type;
        })()`);
        assert.equal(logout,'opaqueredirect');
        assert.equal(await status(),401);
        await login();
        const authenticated = await page.evaluate("(async()=> (await fetch('/my-id-card',{headers:{Accept:'application/json'}})).status)()");
        assert.notEqual(authenticated,401);
        execFileSync(process.execPath,['tests/browser/phase6a-station.mjs','expire','--capacity']);
        assert.equal(await status(),401);
        console.log({...stored,logout:401,expiredSession:401});
    } else {
    await navigate('/login');
    await until(page,'!!document.querySelector("[name=user_id]")');
    await page.evaluate(`(async()=>{const form=new FormData(document.querySelector('[name=user_id]').form);
        form.set('user_id','station-operator');form.set('password',${JSON.stringify(account.password)});
        await fetch('/login',{method:'POST',redirect:'manual',body:form})})()`);
    await navigate('/attendance-scanner');
    await until(page,'!!document.querySelector("[name=scanner_terminal_id]")');
    await page.evaluate("const select=document.querySelector('[name=scanner_terminal_id]');select.selectedIndex=1;select.form.submit()");
    await until(page,"location.pathname.endsWith('/station') && document.querySelector('#transport')?.hidden === false && document.querySelector('#connection')?.textContent==='Authorization required'");
    await page.evaluate(`(async()=>{const c=await (await fetch('station-context')).json();
        await fetch('../confirm-password',{method:'POST',headers:{'Content-Type':'application/json','X-CSRF-TOKEN':c.csrf,Accept:'application/json'},body:JSON.stringify({password:${JSON.stringify(account.password)}})});document.querySelector('#pair').click()})()`);
    await until(page,"document.querySelector('#qr')?.disabled === false");
    const capabilities = await page.evaluate('({secure:isSecureContext,db:!!indexedDB,worker:!!navigator.serviceWorker,crypto:!!crypto.subtle,locks:!!navigator.locks})');
    assert.ok(Object.values(capabilities).every(Boolean));
    console.log(capabilities);
    await page.evaluate(`(async()=>{window.stationDb=await (await import('../scanner-preview/queue.js')).openQueue(true);
        window.outcomes=()=>new Promise(resolve=>{const r=stationDb.transaction('events').objectStore('events').getAll();
            r.onsuccess=()=>resolve(r.result.filter(e=>e.local_sequence>window.before).map(e=>e.sync_status))});
        window.started=[];window.delays=[];window.completed=[];
        const add=IDBObjectStore.prototype.add;
        IDBObjectStore.prototype.add=function(row,...rest){const r=add.call(this,row,...rest);
            if(this.name==='events')this.transaction.addEventListener('complete',()=>{const t=performance.now();delays.push(t-started.shift());completed.push(t)});
            return r};})()`);
    let before = 0;
    for (const offline of [false,true]) for (const n of [10,25,50,100]) {
        const network = offline => page.send('Network.emulateNetworkConditions',{offline,latency:0,downloadThroughput:offline?0:-1,uploadThroughput:offline?0:-1});
        if (offline) await network(true);
        const list = Object.keys(cards).filter(k=>k.startsWith('Student')).slice(0,n).map(k=>cards[k]);
        await page.evaluate(`window.before=${before};window.delays=[];window.completed=[];window.begin=performance.now();
            for(const code of ${JSON.stringify(list)}){const f=document.querySelector('#qr');started.push(performance.now());f.value=code;f.dispatchEvent(new KeyboardEvent('keydown',{key:'Enter'}))}`);
        await until(page,'delays.length === '+n);
        if (offline) {
            assert.ok((await page.evaluate('outcomes()')).every(s=>s==='pending'));
            await network(false);
            await page.evaluate("window.begin=performance.now();window.dispatchEvent(new Event('online'))");
        }
        let rows;
        const deadline = Date.now()+180000;
        do {
            rows=await page.evaluate('outcomes()');
            if(rows.length===n && rows.every(s=>s!=='pending')) break;
            await delay(100);
        } while(Date.now()<deadline);
        assert.equal(rows.length,n);
        assert.ok(rows.every(s=>['confirmed','duplicate'].includes(s)));
        const timing=await page.evaluate('({avg_ms:delays.reduce((a,b)=>a+b,0)/delays.length,max_ms:Math.max(...delays),drain_ms:performance.now()-begin})');
        console.log(JSON.stringify({offline,attempts:n,captured:rows.length,confirmed:rows.filter(s=>s==='confirmed').length,duplicate:rows.filter(s=>s==='duplicate').length,...timing}));
        before+=n;
    }
    }
} finally { await page.close(); }
