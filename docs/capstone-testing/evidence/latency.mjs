import {spawn,execFileSync} from 'node:child_process';
import {randomBytes} from 'node:crypto';
import {mkdtempSync,writeFileSync,mkdirSync} from 'node:fs';
import {tmpdir} from 'node:os';
import {join,resolve} from 'node:path';
import {setTimeout as delay} from 'node:timers/promises';
import {launch,until} from '../../../tests/browser/chrome.mjs';
const dir=mkdtempSync(join(tmpdir(),'iqams-capstone-'));
const out='docs/capstone-testing/evidence';
const base='http://127.0.0.1:19832';
const env={...process.env,APP_ENV:'testing',DB_CONNECTION:'sqlite',DB_DATABASE:':memory:',DB_URL:'',MAIL_MAILER:'array',APP_CONFIG_CACHE:join(dir,'config.php'),CACHE_STORE:'array',QUEUE_CONNECTION:'sync',SESSION_DRIVER:'database',SESSION_EXPIRE_ON_CLOSE:'true',SESSION_SECURE_COOKIE:'false',SESSION_DOMAIN:'127.0.0.1',APP_URL:base,ASSET_URL:base,APP_KEY:'base64:'+randomBytes(32).toString('base64'),CAPSTONE_PASSWORD:randomBytes(20).toString('hex'),SESSION_COOKIE:'capstone_qa',APP_DEBUG:'false',VIEW_COMPILED_PATH:dir,APP_TIMEZONE:'Asia/Manila'};
execFileSync('php',[out+'/fixture.php',dir],{env,stdio:'inherit'});
env.CAPSTONE_RESTORED=env.DB_DATABASE=join(dir,'restored.sqlite');
const server=spawn('php',['-S','127.0.0.1:19832','-t','public',resolve(out,'router.php')],{env,windowsHide:true,stdio:'ignore'});
let page;
try {
    await delay(500);
    if (server.exitCode!==null) throw Error('Dedicated server failed to bind');
    mkdirSync(join(dir,'chrome'));
    console.log('Starting Chrome'); page=await launch(join(dir,'chrome')); console.log('Connected to Chrome');
    await page.send('Emulation.setDeviceMetricsOverride',{width:1440,height:1080,deviceScaleFactor:1,mobile:false});
    await page.send('Network.enable');
    await page.send('Network.setBlockedURLs',{urls:['https://*','*:5173/*']});
    console.log('Opening login'); await page.send('Page.navigate',{url:base+'/login'});
    await until(page,'!!document.querySelector("[name=user_id]")');
    await page.evaluate(`(()=>{let u=document.querySelector('[name=user_id]');u.value='qa-operator';u.form.password.value=${JSON.stringify(env.CAPSTONE_PASSWORD)};return fetch(u.form.action,{method:'POST',body:new FormData(u.form),redirect:'manual'}).then(r=>r.type)})()`);

    console.log('Opening scanner'); await page.send('Page.navigate',{url:base+'/attendance-scanner'});
    await until(page,'!!document.querySelector("[name=scanner_terminal_id]")');
    await page.evaluate("(()=>{let s=document.querySelector('[name=scanner_terminal_id]');s.selectedIndex=1;return fetch(s.form.action,{method:'POST',body:new FormData(s.form),redirect:'manual'}).then(r=>r.type)})()");
    await page.send('Page.navigate',{url:base+'/attendance-scanner'});
    await until(page,'!!document.querySelector("[aria-label=\"QR scanner input\"]")'.replace('label="QR scanner input"','label=\'QR scanner input\''));
    console.log('Terminal selected',await page.evaluate('Array.from(document.scripts,s=>s.src).filter(Boolean)')); await until(page,'!!window.Alpine && !!document.getElementsByTagName("main")[0]._x_dataStack'); const samples=[];
    for(let i=1;i<=10;i++){
        const code='QA-SCAN-'+String(i).padStart(2,'0');
        const elapsed=await page.evaluate(`(async()=>{const input=document.querySelector('input[aria-label]');const app=Alpine.$data(document.querySelector('main'));let start=performance.now();input.value=${JSON.stringify(code)};input.dispatchEvent(new Event('input',{bubbles:true}));input.dispatchEvent(new KeyboardEvent('keydown',{key:'Enter',bubbles:true}));for(let n=0;n<600;n++){await new Promise(requestAnimationFrame);if(app.state==='result' && app.result.code==='recorded' && [...document.querySelectorAll('[x-text="result.title"]')].some(el=>el.getBoundingClientRect().height && el.getBoundingClientRect().top>=0 && el.getBoundingClientRect().bottom<=innerHeight && el.innerText.trim())){await new Promise(requestAnimationFrame);return performance.now()-start;}}throw Error('No visible recorded result: '+document.body.innerText)})()`);
        samples.push(elapsed); console.log(i,elapsed);
        await delay(400);
    }
    const sorted=[...samples].sort((a,b)=>a-b);
    writeFileSync(out+'/TC-19.json',JSON.stringify({environment:'single Chrome client, localhost, PHP development server, SQLite, simulated input plus Enter to visible result and next animation frame',samples_ms:samples,min:sorted[0],max:sorted.at(-1),mean:samples.reduce((a,b)=>a+b)/samples.length,p95:sorted[Math.ceil(.95*sorted.length)-1]},null,2));
    writeFileSync(out+'/TC-19.png',Buffer.from((await page.send('Page.captureScreenshot')).data,'base64'));
    await page.send('Page.navigate',{url:base+'/non-teaching-staff'});
    await until(page,'typeof window.ensureIqamsQrCode==="function"');
    const printResults=[]; for(const count of [1,2]) printResults.push(await page.evaluate(`(async()=>{
        await window.ensureIqamsQrCode();
        const original=window.__capstoneOpen ??= window.open.bind(window);
        let popup;
        window.open=(...args)=>{popup=original(...args);if(!popup) throw Error('Popup blocked');popup.print=()=>{};popup.close=()=>{};return popup};
        const results=[];
        {const count=${count};
            const endpoints=['/admin/id-cards/1','/admin/id-cards/2'];
            if(count===1) await window.printIqamsIdCard(endpoints[0]); else await window.printIqamsIdCards(endpoints);
            const cards=[...popup.document.querySelectorAll('article.card')];
            const identifiers=cards.map(card=>card.querySelector('.identifier').innerText.trim());
            if(cards.length!==count || new Set(identifiers).size!==count || !cards.every(card=>card.querySelector('.qr img').src.startsWith('data:image/png'))) throw Error('Printed card mismatch');
            results.push({count,identifiers,qr_images:cards.length});
        }
        return results[0];
    })()`,true));
    writeFileSync(out+'/TC-12-print.json',JSON.stringify(printResults,null,2));
} finally {if(page) await page.close();server.kill();}








