"""Run service_clients.py WORK --jobs 1 with the twelve-module SDK.

Use a short TMPDIR on dev002. MariaDB is disposable and uses only a private
Unix socket. FastCGI uses a private socket and Curl reads local files.
For instrumented clients use service_clients.py WORK MODULE --sanitize
with --libcxxabi-workaround on dev002 for host exception processes.
"""
from pathlib import Path
import argparse
import json
import shutil
import sys
import tempfile

from compatibility import FIXTURES, main
from fields import clients
from run import ENV

sys.path.insert(0, str(FIXTURES.parents[1]))
from database_desktop_native import private_database
from module_services import check_curl, check_fcgi, check_mysqli


def stage(name, source):
    shutil.copytree(FIXTURES / (name + '_module'), source, ignore=shutil.ignore_patterns('module.sources.json'))


def verify(name, program, folder):
    mode = program.parents[2].name
    # Limit the dev002 libc++abi exception-message workaround to processes
    # ending in a native failure, including the finished FastCGI exchange.
    errors = None
    if program.parent.name == 'instrument' and '--libcxxabi-workaround' in sys.argv:
        errors = dict(ENV, ASAN_OPTIONS=ENV['ASAN_OPTIONS'] + ':alloc_dealloc_mismatch=0')
    with tempfile.TemporaryDirectory(prefix='svc-') as tmp:
        work = Path(tmp)
        if name == 'fcgi':
            check_fcgi(program, work, errors)
        elif name == 'curl':
            check_curl(program, work, mode, errors)
        else:
            with private_database(work) as sock:
                check_mysqli(program, work, mode, sock, error_env=errors)
    return name


def instrument(root, library):
    with tempfile.TemporaryDirectory(prefix='installed-services-', dir=root) as scratch:
        for client, sanitized in clients(root, Path(scratch)):
            fixture = FIXTURES / (library + '_module')
            config = json.loads((fixture / 'module.json').read_text())
            helpers = [(unit, (fixture / unit).read_text()) for unit in config['sources'] if unit != 'main.phs']
            out, _, links = client.build(library, (fixture / 'main.phs').read_text(),
                                         modules=[library], helpers=helpers)
            program = client.instrument(out, links, sanitized)
            verify(library, program, out)
            print(client.name, library, 'instrumented checks passed', flush=True)


if __name__ == '__main__':
    if '--sanitize' in sys.argv:
        parser = argparse.ArgumentParser(description=__doc__)
        parser.add_argument('work', type=Path)
        parser.add_argument('module', choices=('curl', 'fcgi', 'mysqli'))
        parser.add_argument('--sanitize', action='store_true')
        parser.add_argument('--libcxxabi-workaround', action='store_true')
        args = parser.parse_args()
        instrument(args.work.resolve(), args.module)
    else:
        main(('curl', 'fcgi', 'mysqli'), stage, verify, __doc__)
