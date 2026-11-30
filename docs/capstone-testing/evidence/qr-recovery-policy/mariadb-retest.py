from concurrent.futures import ThreadPoolExecutor
from pathlib import Path
import base64, os, secrets, socket, subprocess, tempfile, time

out = Path(__file__).resolve().parent
mysql = Path("C:/xampp/mysql/bin")
port = 13317
with socket.socket() as probe:
    probe.bind(("127.0.0.1", port))
directory = Path(tempfile.mkdtemp(prefix="iqams-qr-recovery-"))
data = directory / "data"
password = secrets.token_hex(24)
env = dict(os.environ, APP_ENV="testing", APP_CONFIG_CACHE=str(directory/"unused.php"),
           APP_KEY="base64:"+base64.b64encode(secrets.token_bytes(32)).decode(),
           DB_CONNECTION="mysql", DB_HOST="127.0.0.1", DB_PORT=str(port), DB_URL="", DB_SOCKET="",
           DB_USERNAME="root", DB_PASSWORD=password, MYSQL_PWD=password, DB_DATABASE="iqams_qr_recovery_race",
           MAIL_MAILER="array", CACHE_STORE="array", SESSION_DRIVER="array", QUEUE_CONNECTION="sync")
subprocess.run([mysql/"mysql_install_db.exe","--datadir="+str(data),"--password="+password,"--port="+str(port),"--silent"],check=True,stdout=subprocess.DEVNULL)
server=subprocess.Popen([mysql/"mysqld.exe","--no-defaults","--basedir="+str(mysql.parent),"--datadir="+str(data),"--port="+str(port),"--bind-address=127.0.0.1","--console"],stdout=subprocess.DEVNULL,stderr=subprocess.DEVNULL)
client=[mysql/"mysql.exe","--no-defaults","--protocol=tcp","--host=127.0.0.1","--port="+str(port),"--user=root","--batch","--skip-column-names"]
def run(args, **kwargs):
    return subprocess.run(args,env=env,check=True,**kwargs)
try:
    for _ in range(60):
        if server.poll() is not None: raise RuntimeError("Disposable server stopped")
        try:
            actual=run(client+["-e","SELECT @@datadir"],capture_output=True,text=True).stdout.strip()
            if Path(actual).resolve()!=data.resolve(): raise RuntimeError("Unexpected datadir")
            break
        except subprocess.CalledProcessError:
            time.sleep(.3)
    else: raise RuntimeError("Disposable server unavailable")
    run(client+["-e","CREATE DATABASE iqams_qr_recovery_race"])
    run(["php","artisan","migrate","--force"],stdout=subprocess.DEVNULL)
    worker=["php",str(out/"concurrent-recovery.php")]
    run(worker+["seed"])
    names=["North","South"]
    with ThreadPoolExecutor(2) as pool:
        jobs=[pool.submit(run,worker+["recover",n,str(directory/n),str(directory/"start")]) for n in names]
        for _ in range(200):
            if all((directory/n).exists() for n in names): break
            if any(j.done() for j in jobs): raise RuntimeError("Worker stopped before release")
            time.sleep(.05)
        else: raise RuntimeError("Workers failed to reach barrier")
        (directory/"start").touch()
        for job in jobs: job.result()
    (out/"concurrent-recovery.json").write_bytes(run(worker+["verify",str(directory/"North.id"),str(directory/"South.id")],capture_output=True).stdout)
    run(client+["-e","CREATE DATABASE iqams_enrollment_test"])
    env["DB_DATABASE"]="iqams_enrollment_test"
    with (out/"enrollment-race.txt").open("wb") as log:
        run(["php","vendor/bin/phpunit","--do-not-cache-result","--log-junit",str(out/"enrollment-race.xml"),"tests/Integration/EnrollmentApprovalConcurrencyTest.php"],stdout=log)
finally:
    server.terminate()
    server.wait(timeout=20)
