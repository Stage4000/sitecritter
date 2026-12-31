"""One private, socket-only MariaDB per rehearsal. No configured database fallback."""

from contextlib import contextmanager
import os
from pathlib import Path
import pwd
import subprocess
import tempfile
import time


class Fixture:
    def __init__(self, root):
        self.root = root
        self.user = pwd.getpwuid(os.getuid()).pw_name
        self.socket = root / "mysql.sock"
        self.client = ["--no-defaults", "--protocol=socket", f"--socket={self.socket}", f"--user={self.user}"]
        self.env = {"PATH": os.environ["PATH"], "HOME": str(root), "TMPDIR": str(root)}

    def sql(self, query, database=None):
        args = ["mariadb", *self.client, "--batch", "--skip-column-names"]
        if database:
            args.append(database)
        data = query.encode() if isinstance(query, str) else query
        return subprocess.run(args, env=self.env, input=data, stdout=subprocess.PIPE,
                              timeout=60, check=True).stdout.decode().rstrip("\n")

    def dump(self, database):
        return subprocess.check_output(["mariadb-dump", *self.client, "--single-transaction", "--hex-blob",
                                        "--skip-dump-date", "--routines", "--events", "--triggers", database],
                                       env=self.env, timeout=60)

    def environment(self, database):
        return dict(self.env, DB_USER=self.user, DB_PASS="",
                    DB_DSN=f"mysql:unix_socket={self.socket};dbname={database};charset=utf8mb4")


@contextmanager
def disposable_mariadb():
    if os.geteuid() == 0:
        raise RuntimeError("Run as an unprivileged user.")
    with tempfile.TemporaryDirectory(prefix="sc-db-", dir="/tmp") as tmp:
        fixture = Fixture(Path(tmp))
        data = f"--datadir={tmp}/data"
        subprocess.run(["mariadb-install-db", "--no-defaults", data, "--skip-test-db",
                        "--auth-root-authentication-method=socket", f"--auth-root-socket-user={fixture.user}"],
                       env=fixture.env, stdout=subprocess.DEVNULL, check=True, timeout=60)
        process = subprocess.Popen(["mariadbd", "--no-defaults", data, "--skip-networking",
                                    f"--socket={fixture.socket}", f"--pid-file={tmp}/pid",
                                    "--innodb-buffer-pool-size=32M", "--innodb-log-file-size=12M",
                                    f"--log-error={tmp}/server.log"], env=fixture.env)
        try:
            for _ in range(200):
                if process.poll() is not None:
                    raise RuntimeError("Disposable MariaDB exited during startup.")
                if fixture.socket.exists() and subprocess.run(
                    ["mariadb", *fixture.client, "-e", "SELECT 1"], env=fixture.env,
                    stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL, timeout=3,
                ).returncode == 0:
                    break
                time.sleep(0.1)
            else:
                raise RuntimeError("Disposable MariaDB failed to start.")
            yield fixture
        finally:
            process.terminate()
            try:
                process.wait(timeout=15)
            except subprocess.TimeoutExpired:
                process.kill()
                process.wait()
