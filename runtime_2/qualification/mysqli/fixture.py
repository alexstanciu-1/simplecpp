"""Private Unix-socket MariaDB fixture for installed provider qualification."""

from contextlib import contextmanager
import os
import subprocess
import time


@contextmanager
def database(work, env):
    sock = work/'fixture.sock'
    data = work/'data'
    install = subprocess.run(['mariadb-install-db', '--no-defaults', '--datadir='+str(data),
                              '--auth-root-authentication-method=normal'], env=env | {'TMPDIR':str(work)},
                             capture_output=True, timeout=15)
    assert install.returncode == 0, install
    options = ['--user=root'] if os.getuid() == 0 else []
    with (work/'server.log').open('w') as log:
        proc = subprocess.Popen(['mariadbd', '--no-defaults', '--datadir='+str(data), '--skip-networking',
                                 '--general-log', '--general-log-file='+str(work/'commands.log'),
                                 '--socket='+str(sock), '--pid-file='+str(work/'db.pid'), *options], stdout=log, stderr=log)
        try:
            for _ in range(120):
                assert proc.poll() is None, (work/'server.log').read_text()
                if sock.exists():
                    probe = subprocess.run(['mariadb-admin','--no-defaults','--socket='+str(sock),'-uroot','ping'],
                                           capture_output=True, timeout=2)
                    if probe.returncode == 0:
                        break
                time.sleep(.05)
            else:
                raise RuntimeError('Private MariaDB did not start')
            yield sock
        finally:
            proc.terminate()
            proc.wait(timeout=8)
