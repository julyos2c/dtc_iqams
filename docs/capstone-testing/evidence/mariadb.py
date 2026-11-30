"""Run only against new MariaDB data directories on the tests' prescribed loopback ports."""
from pathlib import Path
import datetime, hashlib, json, os, secrets, socket, subprocess, tempfile, time

evidence = Path(__file__).resolve().parent
bin_dir = Path('C:/xampp/mysql/bin')
suite = {
    13317: [('iqams_password_setup_test','PasswordSetupConcurrencyTest'), ('iqams_enrollment_test','EnrollmentApprovalConcurrencyTest')],
    13328: [('iqams_phase3_disposable','ScannerReceiptConcurrencyTest')],
    13329: [('iqams_phase4_verification','OperationalAttendanceRaceTest')],
    13318: [('iqams_audit_privilege_test','AuditDatabasePrivilegesTest')],
}
for port, cases in suite.items():
    if len(__import__('sys').argv)>1 and str(port)!=__import__('sys').argv[1]: continue
    with socket.socket() as probe:
        probe.bind(('127.0.0.1', port))
    directory = Path(tempfile.mkdtemp(prefix='iqams-capstone-maria-'))
    data = directory/'data'
    pwd = secrets.token_hex(24)
    env = dict(os.environ, APP_ENV='testing', OPENSSL_CONF='C:/xampp/php/extras/ssl/openssl.cnf', APP_KEY='base64:'+__import__('base64').b64encode(secrets.token_bytes(32)).decode(), APP_CONFIG_CACHE=str(directory/'unused.php'), DB_CONNECTION='mysql', DB_HOST='127.0.0.1', DB_PORT=str(port), DB_USERNAME='root', DB_PASSWORD=pwd, DB_URL='', DB_SOCKET='', MYSQL_PWD=pwd, MAIL_MAILER='array', CACHE_STORE='array', QUEUE_CONNECTION='sync', SESSION_DRIVER='array')
    subprocess.run([bin_dir/'mysql_install_db.exe','--datadir='+str(data),'--password='+pwd,'--port='+str(port),'--silent'],stdout=subprocess.DEVNULL,check=True)
    with (directory/'server.log').open('wb') as log:
        server=subprocess.Popen([bin_dir/'mysqld.exe','--no-defaults','--basedir='+str(bin_dir.parent),'--datadir='+str(data),'--bind-address=127.0.0.1','--port='+str(port),'--console'],stdout=log,stderr=log)
        client=[bin_dir/'mysql.exe','--no-defaults','--protocol=tcp','--host=127.0.0.1','--port='+str(port),'--user=root','--batch','--skip-column-names']
        def query(sql, database=None):
            return subprocess.check_output(client+([database] if database else []),input=sql.encode(),env=env,stderr=subprocess.DEVNULL).decode().strip()
        try:
            for _ in range(60):
                if server.poll() is not None: raise RuntimeError('Disposable server startup failed')
                try:
                    actual=query('SELECT @@datadir')
                    if Path(actual).resolve()!=data.resolve(): raise RuntimeError('Foreign data directory')
                    break
                except subprocess.CalledProcessError: time.sleep(.3)
            else: raise RuntimeError('No disposable server')
            for db,name in cases:
                query('CREATE DATABASE '+db)
                env['DB_DATABASE']=db
                if port==13318:
                    restricted=secrets.token_hex(24)
                    query("CREATE TABLE audit_logs (id BIGINT PRIMARY KEY, action VARCHAR(255), created_at DATETIME); CREATE USER 'capstone_audit'@'localhost' IDENTIFIED BY '"+restricted+"'; GRANT SELECT,INSERT ON "+db+".audit_logs TO 'capstone_audit'@'localhost'",db)
                    env.update(IQAMS_AUDIT_PRIVILEGE_TEST='1',IQAMS_AUDIT_TEST_USER='capstone_audit',IQAMS_AUDIT_TEST_PASSWORD=restricted)
                elif port!=13317:
                    subprocess.run(['php','artisan','migrate','--force'],env=env,check=True,stdout=subprocess.DEVNULL)
                with (evidence/(name+'.txt')).open('wb') as out:
                    result=subprocess.run(['php','-d','memory_limit=2G','vendor/bin/phpunit','--do-not-cache-result','--colors=never','--log-junit',str(evidence/(name+'.xml')),'tests/Integration/'+name+'.php'],env=env,stdout=out,stderr=out)
                print(name,result.returncode,flush=True)
                if db=='iqams_enrollment_test':
                    dump=[bin_dir/'mysqldump.exe','--no-defaults','--protocol=tcp','--host=127.0.0.1','--port='+str(port),'--user=root','--single-transaction','--skip-comments','--skip-dump-date','--order-by-primary','--hex-blob','--skip-extended-insert']
                    backup=subprocess.check_output(dump+[db],env=env)
                    snapshot=directory/'synthetic.sql'
                    snapshot.write_bytes(backup)
                    dest='iqams_capstone_restore'
                    query('CREATE DATABASE '+dest)
                    subprocess.run(client+[dest],env=env,input=snapshot.read_bytes(),stdout=subprocess.DEVNULL,check=True)
                    restored=subprocess.check_output(dump+[dest],env=env)
                    counts={t:int(query('SELECT COUNT(*) FROM `'+t+'`',dest)) for t in query('SHOW TABLES',dest).splitlines()}
                    record={'executed_at':datetime.datetime.now().astimezone().isoformat(),'server':query('SELECT VERSION()'),'scope':'new loopback datadir; external operator backup log','source':db,'destination':dest,'table_count':len(counts),'restored_rows':counts,'backup_sha256':hashlib.sha256(backup).hexdigest(),'restored_dump_sha256':hashlib.sha256(restored).hexdigest(),'identical':backup==restored}
                    (evidence/'TC-14-mariadb.json').write_text(json.dumps(record,indent=2))
                    if not record['identical']: print('Dump comparison requires review',flush=True)
        finally:
            server.terminate()
            server.wait(timeout=20)

