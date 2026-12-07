"""Check exact suspension, resumption and cleanup traces against the current C++ backend."""
from concurrent.futures import ThreadPoolExecutor
from pathlib import Path
import argparse
import os
import subprocess
import tempfile

root = Path(__file__).resolve().parents[2]
fixtures = root / 'compiler/tests/fixtures/lowered_ir/suspension'
parser = argparse.ArgumentParser(description=__doc__)
parser.add_argument('case', choices=['generator', 'receiver', 'await'])
parser.add_argument('--php', default='php')
parser.add_argument('--clang', default='clang++-18')
parser.add_argument('--archive', type=Path, default=root / 'build/clang/libscpp_runtime.a')
parser.add_argument('--check-leaks', action='store_true')
args = parser.parse_args()
env = {**os.environ, 'XDEBUG_MODE': 'off'}

def check(mode, work):
    source = fixtures / (args.case + '.phs')
    code = work / (mode + ('.ll' if mode == 'llvm' else '.cpp'))
    exe = work / mode
    subprocess.run([args.php, 'compiler/tools/lowered_ir.php', mode, source, code], cwd=root,
                   env=env, check=True, stdout=subprocess.DEVNULL)
    units = [code]
    if mode == 'llvm':
        subprocess.run(['opt-18', '-passes=verify', '-disable-output', code], check=True)
        if args.case == 'await':
            for pipeline in ['default<O0>,verify', 'default<O2>,verify']:
                subprocess.run(['opt-18', '-passes=' + pipeline, '-disable-output', code], check=True)
        native = root / 'compiler/05_backend/emit_llvm/native'
        units += [native / n for n in ('entry.cpp', 'owners.cpp', 'cleanup.cpp')]
        if args.case == 'await':
            units.append(native / 'tasks.cpp')
    flags = ['-fsanitize=leak'] if args.check_leaks else []
    if args.case == 'await':
        # Observe the real scheduler edge separately from the language-visible trace.
        symbols = subprocess.check_output(['nm', '-g', '--defined-only', args.archive], text=True)
        timer, = [line.split()[-1] for line in symbols.splitlines() if 'timer13await_suspend' in line]
        probe = work / (mode + '-timer.cpp')
        probe.write_text('#include <scpp/async_timer.hpp>\n#include <cstdio>\n'
                         f'extern "C" void real_timer(const scpp::async::timer*, std::coroutine_handle<>) asm("__real_{timer}");\n'
                         f'extern "C" void wrap_timer(const scpp::async::timer*, std::coroutine_handle<>) asm("__wrap_{timer}");\n'
                         'void wrap_timer(const scpp::async::timer* t, std::coroutine_handle<> h) { '
                         'std::fputs("timer suspended\\n", stderr); real_timer(t, h); }\n')
        units.append(probe)
        flags.append('-Wl,--wrap=' + timer)
    subprocess.run([args.clang, *flags, '-O2', '-std=c++23', '-stdlib=libc++', '-I', root / 'runtime/generated/public',
                    *units, args.archive, '-o', exe], check=True)
    cases = ([(0, b'AC', b''), (0, b'AS11BLC', b''), (0, b'AS11BR22ELCX', b'')]
             if args.case == 'generator' else [(10, b'SRMDD', b''), (1, b'SRDD', b'child failed\n')])
    if args.case == 'await':
        cases = [(10, b'SRMDD', b'timer suspended\n'), (1, b'SRDD', b'timer suspended\nchild failed\n'),
                 (10, b'SRMDD', b''), (1, b'', b'ownership_empty_access\n')]
    for n, expected in enumerate(cases):
        proc = subprocess.run([exe, *(['x'] * n)], capture_output=True, timeout=5)
        assert (proc.returncode, proc.stdout, proc.stderr) == expected, (mode, proc)

with tempfile.TemporaryDirectory() as tmp, ThreadPoolExecutor(max_workers=3) as pool:
    if args.case in ('generator', 'await'):
        dump = Path(tmp) / (args.case + '.ir')
        subprocess.run([args.php, 'compiler/tools/lowered_ir.php', 'dump', fixtures / (args.case + '.phs'), dump],
                       cwd=root, env=env, check=True, stdout=subprocess.DEVNULL)
        assert dump.read_bytes() == (fixtures / (args.case + '.ir')).read_bytes()
    modes = ['current-cpp', 'cpp', 'llvm']
    jobs = [pool.submit(check, mode, Path(tmp)) for mode in modes]
    for job in jobs:
        job.result()
