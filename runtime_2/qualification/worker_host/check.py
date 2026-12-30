"""Focus on the Linux worker ABI bridge separately from an authored pool."""
import argparse
import os
from pathlib import Path
import re
import subprocess
import tempfile

ROOT = Path(__file__).resolve().parent
CLANG = os.environ.get('CLANG', 'clang')
BOUND = set("""
    pthread_create pthread_join pthread_mutex_init pthread_mutex_destroy
    pthread_mutex_lock pthread_mutex_unlock pthread_cond_init pthread_cond_destroy
    pthread_cond_wait pthread_cond_signal pthread_cond_broadcast sysconf
""".split())
WRAPPED = """
    pthread_create pthread_join pthread_mutex_init pthread_cond_init pthread_cond_wait sysconf
""".split()


def run(args):
    result = subprocess.run(args, capture_output=True, timeout=10)
    if result.returncode:
        raise RuntimeError(f'{args} failed with {result.returncode}\n'
                           f'{result.stdout.decode()}\n{result.stderr.decode()}')
    return result.stdout


def check(work, sanitizer):
    ir = run(['php8.5', ROOT / 'emit.php'])
    reference = work / 'worker-host.ll'
    reference.write_bytes(ir)
    object_file = work / 'worker-host.o'
    run([CLANG, '-Wno-override-module', '-O2', '-c', reference, '-o', object_file])
    assert {line.split()[-1].decode() for line in run(['nm', '-u', object_file]).splitlines()} == BOUND

    flags = []
    if sanitizer:
        attribute = b'sanitize_address' if sanitizer == 'address' else b'sanitize_thread'
        marked, count = re.subn(rb'^(define [^\n]+\)) \{', rb'\1 ' + attribute + b' {', ir, flags=re.MULTILINE)
        assert count == len(re.findall(rb'^define ', ir, flags=re.MULTILINE))
        reference.write_bytes(marked)
        flags = [f'-fsanitize={sanitizer}', '-g', '-fno-omit-frame-pointer']
        run([CLANG, '-Wno-override-module', '-O1', *flags, '-c', reference, '-o', object_file])

    exe = work / 'probe'
    direct_sysconf = sanitizer == 'thread'
    # TSan calls sysconf during initialization. Keep its process-wide binding direct.
    wrapped = [symbol for symbol in WRAPPED if not direct_sysconf or symbol != 'sysconf']
    wrappers = [f'-Wl,--wrap={symbol}' for symbol in wrapped]
    defines = ['-DWORKER_HOST_DIRECT_SYSCONF'] if direct_sysconf else []
    run([CLANG, '-std=c17', '-Wall', '-Wextra', '-Werror', '-O1' if flags else '-O2',
         *flags, *defines, ROOT / 'probe.c', object_file, *wrappers, '-o', exe])
    dependencies = re.findall(rb'NEEDED.*?\[(.*?)\]', run(['readelf', '-d', exe]))
    if not flags:
        assert dependencies == [b'libc.so.6'], dependencies
    assert b'r2.worker.' not in run(['readelf', '--dyn-syms', '--wide', exe])
    print(run([exe]).decode().strip())


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--sanitize', choices=('address', 'thread'))
    args = parser.parse_args()
    with tempfile.TemporaryDirectory(prefix='scpp-worker-host-') as work:
        check(Path(work), args.sanitize)
