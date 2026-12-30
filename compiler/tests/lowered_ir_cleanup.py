"""Check observable scope exit, multi-level continue and exception unwinding on three native paths."""
from concurrent.futures import ThreadPoolExecutor
from pathlib import Path
import argparse
import os
import subprocess
import tempfile

root = Path(__file__).resolve().parents[2]
source = Path('compiler/tests/fixtures/lowered_ir/structured/cleanup.phs')
native = root / 'compiler/05_backend/emit_llvm/native'
parser = argparse.ArgumentParser(description=__doc__)
parser.add_argument('--php', default='php')
parser.add_argument('--owner-lifetime', action='store_true')
parser.add_argument('--string-lifetime', action='store_true')
parser.add_argument('--check-leaks', action='store_true', help='link standalone LeakSanitizer for native lifetime validation')
parser.add_argument('--clang', default='clang++-18')
parser.add_argument('--archive', type=Path, default=root / 'build/clang/libscpp_runtime.a')
args = parser.parse_args()
if args.string_lifetime:
    source = source.with_name('string_lifetime.phs')
if args.owner_lifetime:
    source = source.with_name('owner_lifetime.phs')
env = {**os.environ, 'XDEBUG_MODE': 'off'}


def check(mode, work):
    ext = {'structured-dump': '.ir', 'structured-llvm': '.ll'}.get(mode, '.cpp')
    out = work / (mode + ext)
    subprocess.run([args.php, 'compiler/tools/lowered_ir.php', mode, source, out],
                   check=True, cwd=root, env=env, stdout=subprocess.DEVNULL)
    if mode.startswith('structured-') and (not (args.string_lifetime or args.owner_lifetime) or ext == '.ir'):
        assert out.read_bytes() == (root / source.with_suffix(ext)).read_bytes(), mode
    if ext == '.ir':
        return
    helpers = []
    if ext == '.ll':
        subprocess.run(['opt-18', '-passes=verify', '-disable-output', out], check=True)
        helpers = [native / name for name in ('entry.cpp', 'cleanup.cpp')]
        helpers.extend(work.glob(out.name + '.bindings.cpp'))
        if args.owner_lifetime:
            helpers.append(native / 'owners.cpp')
    exe = work / mode
    subprocess.run([args.clang, '-std=c++23', '-stdlib=libc++', '-O2', '-I', root / 'runtime/generated/public',
                    out, *helpers, *(['-fsanitize=leak'] if args.check_leaks else []), args.archive, '-o', exe], check=True)
    cases = [
        (17, b'LILIOLILIO', b''), (1, b'LILIO', b'inner failure\n'),
        (1, b'LILIOLILIO', b'inner failure\n'), (1, b'IO', b'before last\n'),
        (1, b'CLIO', b'callee failure\n'), (73, b'LIO', b''), (74, b'A\0BLIO', b''),
        (75, b'A\0B' * 64 + b'LIO', b''), (1, b'LIO', b'negative_string_repeat\n'),
        (1, b'CLIO', b'callee failure\n'),
    ]
    if args.string_lifetime:
        first, second = b'A\0B' * 64, b'C\0D' * 64
        cases = [(17, first + second + first + (b'new' + first) * 2, b''),
                 (1, b'', b'negative_string_repeat\n'), (1, b'', b'after initialization\n'),
                 (73, first, b''), (74, b'E\0F' * 64 + first, b'')]
    if args.owner_lifetime:
        cases = [(17, b'LDDE', b''), (1, b'LDD', b'owners live\n'), (1, b'LDDE', b'ownership_empty_access\n')]
    for count, expected in enumerate(cases):
        run = subprocess.run([exe, *['arg'] * count], capture_output=True, timeout=5)
        assert (run.returncode, run.stdout, run.stderr) == expected, (mode, count, run)


with tempfile.TemporaryDirectory() as tmp, ThreadPoolExecutor(max_workers=4) as pool:
    jobs = [pool.submit(check, mode, Path(tmp)) for mode in ('structured-cpp', 'structured-llvm', 'structured-dump')]
    for job in jobs:
        job.result()
