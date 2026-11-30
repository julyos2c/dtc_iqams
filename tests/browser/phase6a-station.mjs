import { spawn, spawnSync } from 'node:child_process';
import { randomBytes } from 'node:crypto';
import { existsSync, mkdirSync, readFileSync, realpathSync, writeFileSync } from 'node:fs';
import { tmpdir } from 'node:os';
import { join, resolve } from 'node:path';
import QRCode from 'qrcode';

const capacity = process.argv.includes('--capacity');
const dir = join(realpathSync(tmpdir()), capacity ? 'iqams-phase6a-capacity' : 'iqams-phase6a-station');
const port = capacity ? 18627 : 18626;
const base = 'http://127.0.0.1:'+port;
const db = join(dir, 'station.sqlite');
const secret = join(dir, 'operator.json');
const action = process.argv[2];
if (!['prepare','serve','browser','inspect','reconcile',...(capacity ? ['expire'] : ['copy-card'])].includes(action)) throw Error('Unknown station command.');
if (action === 'prepare') {
    mkdirSync(dir); // Exclusive preparation preserves any existing station and offline evidence.
    for (const path of ['framework/cache/data','framework/views','framework/sessions','logs','app/private','app/public']) {
        mkdirSync(join(dir, 'storage', path), {recursive:true});
    }
    writeFileSync(db, '', {flag:'wx'});
    writeFileSync(secret, JSON.stringify({username:'station-operator', password:randomBytes(20).toString('hex'),
        key:'base64:'+randomBytes(32).toString('base64')}), {flag:'wx'});
}
if (realpathSync(dir) !== dir || realpathSync(db) !== db) throw Error('Unexpected disposable station path.');
const account = JSON.parse(readFileSync(secret, 'utf8'));
const env = {...process.env, APP_ENV:'local', APP_DEBUG:'false', APP_URL:base, ASSET_URL:base,
    APP_KEY:account.key, APP_CONFIG_CACHE:join(dir,'unused-config.php'), LARAVEL_STORAGE_PATH:join(dir,'storage'),
    DB_CONNECTION:'sqlite', DB_DATABASE:db, DB_URL:'', SESSION_DRIVER:'database', SESSION_COOKIE:'iqams_phase6a',
    SESSION_DOMAIN:'null', SESSION_SECURE_COOKIE:'false', QUEUE_CONNECTION:'sync', CACHE_STORE:'database',
    MAIL_MAILER:'array', LOG_CHANNEL:'single', SCANNER_QUEUE_PREVIEW:'true', SCANNER_REHEARSAL_SYNC:'true',
    SCANNER_OPERATIONAL_SYNC:'true'};
const fixture = resolve('tests/Support/phase6a-station.php');
const php = (args, input) => spawnSync('php', args, {env,input,encoding:'utf8', windowsHide:true});
if (action === 'prepare') {
    const result = php([fixture,'seed'], account.password);
    if (result.status !== 0) throw Error('Disposable seed failed. '+ (result.stderr || '').slice(0,300));
    const cards = JSON.parse(result.stdout);
    if (capacity) writeFileSync(join(dir,'automation-cards.json'), JSON.stringify(cards), {flag:'wx'});
    const images = await Promise.all(Object.entries(cards).map(async ([label,code]) =>
        '<figure><img src="'+await QRCode.toDataURL(code,{width:170,margin:4})+'"><figcaption>'+label+'</figcaption></figure>'));
    writeFileSync(join(dir,'cards.html'), '<!doctype html><title>Synthetic station cards</title><style>body{display:flex;flex-wrap:wrap;font:16px system-ui}figure{text-align:center;margin:8px;break-inside:avoid}</style>'+images.join(''), {flag:'wx'});
    console.log('Prepared synthetic station at '+dir);
} else if (action === 'copy-card') {
    const result = php([fixture,'card']);
    if (result.status !== 0 || !/^IQAMS-[A-Za-z0-9]{43}$/.test(result.stdout)) throw Error('Unable to read synthetic Student 001 card.');
    const clip = spawnSync('clip.exe',[],{input:result.stdout,windowsHide:true});
    if (clip.status !== 0) throw Error('Clipboard unavailable.');
    console.log('Synthetic Student 001 card copied.');
} else if (['inspect','expire','reconcile'].includes(action)) {
    const result = action === 'reconcile' ? php([resolve('artisan'),'schedule:run']) : php([fixture,action]);
    if (result.status !== 0) throw Error('Isolated command failed.');
    console.log(result.stdout);
} else if (action === 'browser') {
    const chrome = process.env.CHROME_BIN || 'C:/Program Files/Google/Chrome/Application/chrome.exe';
    if (!existsSync(chrome)) throw Error('Set CHROME_BIN to the installed Chrome executable.');
    const child = spawn(chrome,['--user-data-dir='+join(dir,'chrome'),'--no-first-run',base+'/attendance-scanner'],{detached:true,stdio:'ignore'});
    child.unref();
} else {
    const server = spawn('php',['-S','127.0.0.1:'+port,resolve('vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php')],
        {cwd:resolve('public'),env,stdio:'inherit',windowsHide:true});
    process.on('SIGINT',()=>server.kill());
    server.on('exit',code=>process.exitCode=code ?? 1);
}
