from pathlib import Path
import base64, datetime, hashlib, json, os, secrets, socket, subprocess, tempfile, time

root=Path.cwd()
run=Path(__file__).resolve().parent
mysql=Path('C:/xampp/mysql/bin')
port=13317
database='iqams_enrollment_test'
evidence=root/'docs/capstone-testing/reconciliation-2026-11-29/TC-14-retest-2026-11-29.json'
if evidence.exists(): raise RuntimeError(f'Refusing to overwrite evidence: {evidence}')
for name in ('mysql_install_db.exe','mysqld.exe','mysql.exe','mysqldump.exe'):
    if not (mysql/name).is_file(): raise FileNotFoundError(mysql/name)
with socket.socket() as probe:
    probe.bind(('127.0.0.1',port))
directory=Path(tempfile.mkdtemp(prefix='iqams-tc14-retest-20261129-'))
data=directory/'data'
pwd=secrets.token_hex(24)
env=dict(os.environ,APP_ENV='testing',OPENSSL_CONF='C:/xampp/php/extras/ssl/openssl.cnf',
    APP_KEY='base64:'+base64.b64encode(secrets.token_bytes(32)).decode(),
    APP_CONFIG_CACHE=str(directory/'unused-config.php'),DB_CONNECTION='mysql',DB_HOST='127.0.0.1',
    DB_PORT=str(port),DB_USERNAME='root',DB_PASSWORD=pwd,MYSQL_PWD=pwd,DB_URL='',DB_SOCKET='',
    DB_DATABASE=database,MAIL_MAILER='array',CACHE_STORE='array',QUEUE_CONNECTION='sync',SESSION_DRIVER='array')
subprocess.run([mysql/'mysql_install_db.exe','--datadir='+str(data),'--password='+pwd,'--port='+str(port),'--silent'],check=True,stdout=subprocess.DEVNULL)
client=[mysql/'mysql.exe','--no-defaults','--protocol=tcp','--host=127.0.0.1','--port='+str(port),'--user=root','--batch','--skip-column-names']
def query(sql,db=None):
    return subprocess.check_output(client+([db] if db else [])+['-e',sql],env=env,stderr=subprocess.DEVNULL).decode().strip()
dump=[mysql/'mysqldump.exe','--no-defaults','--protocol=tcp','--host=127.0.0.1','--port='+str(port),'--user=root','--single-transaction','--skip-comments','--skip-dump-date','--order-by-primary','--hex-blob','--skip-extended-insert']
serverlog=(directory/'server.log').open('wb')
server=subprocess.Popen([mysql/'mysqld.exe','--no-defaults','--basedir='+str(mysql.parent),'--datadir='+str(data),'--bind-address=127.0.0.1','--port='+str(port),'--console'],stdout=serverlog,stderr=serverlog)
try:
    for _ in range(90):
        if server.poll() is not None: raise RuntimeError('Disposable MariaDB exited; see '+str(directory/'server.log'))
        try:
            actual=Path(query('SELECT @@datadir')).resolve()
            if actual!=data.resolve(): raise RuntimeError(f'Data directory mismatch: {actual} != {data.resolve()}')
            break
        except subprocess.CalledProcessError:
            time.sleep(.25)
    else: raise RuntimeError('Disposable MariaDB did not become ready')
    query('CREATE DATABASE '+database)
    testxml=run/'EnrollmentApprovalConcurrencyTest.xml'
    testlog=run/'EnrollmentApprovalConcurrencyTest.txt'
    with testlog.open('wb') as out:
        result=subprocess.run(['php','-d','memory_limit=2G','vendor/bin/phpunit','--do-not-cache-result','--colors=never','--log-junit',str(testxml),'tests/Integration/EnrollmentApprovalConcurrencyTest.php'],env=env,stdout=out,stderr=out)
    if result.returncode: raise RuntimeError(f'Focused synthetic data setup test failed ({result.returncode}); see {testlog}')
    before=subprocess.check_output(dump+[database],env=env)
    (directory/'source.sql').write_bytes(before)
    dest='iqams_capstone_restore'
    query('CREATE DATABASE '+dest)
    subprocess.run(client+[dest],input=before,env=env,stdout=subprocess.DEVNULL,check=True)
    after=subprocess.check_output(dump+[dest],env=env)
    (directory/'restored.sql').write_bytes(after)
    tables=query('SHOW TABLES',dest).splitlines()
    counts={table:int(query('SELECT COUNT(*) FROM `'+table+'`',dest)) for table in tables}
    record={'evidence_type':'NEW TC-14 retest evidence; not a recovery of the overwritten historical file',
      'executed_at':datetime.datetime.now().astimezone().isoformat(),'server':query('SELECT VERSION()'),
      'scope':'new loopback MariaDB data directory; synthetic data; mysqldump, restore into separate schema, deterministic re-export',
      'data_directory_verified':str(data.resolve()),'source_schema':database,'restored_schema':dest,
      'table_count':len(tables),'restored_rows':counts,'row_total':sum(counts.values()),
      'backup_sha256':hashlib.sha256(before).hexdigest(),'restored_dump_sha256':hashlib.sha256(after).hexdigest(),
      'identical':before==after,'source_dump_bytes':len(before),'restored_dump_bytes':len(after),
      'synthetic_seed_test':'EnrollmentApprovalConcurrencyTest.php','synthetic_seed_test_exit_code':result.returncode,
      'isolated_datadir':str(directory)}
    evidence.write_text(json.dumps(record,indent=2),encoding='utf-8')
    print(json.dumps({k:v for k,v in record.items() if k not in ('restored_rows',)},indent=2))
    if before!=after: raise RuntimeError('Source and restored deterministic dumps differ')
finally:
    server.terminate()
    try: server.wait(timeout=20)
    except subprocess.TimeoutExpired: server.kill(); server.wait(timeout=10)
    serverlog.close()