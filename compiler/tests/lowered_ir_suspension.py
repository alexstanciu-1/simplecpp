"""Check exact suspension, resumption and cleanup traces through both IR emitters."""
from concurrent.futures import ThreadPoolExecutor
from pathlib import Path
import argparse
import os
import subprocess
import tempfile

root = Path(__file__).resolve().parents[2]
fixtures = root / 'compiler/tests/fixtures/lowered_ir/suspension'
parser = argparse.ArgumentParser(description=__doc__)
parser.add_argument('case', choices=['generator', 'cursor_parameters', 'composite_cleanup', 'generator_calls', 'generator_nested_foreach', 'receiver', 'await', 'finally', 'finally_transfer', 'handler', 'keyed', 'keyed_text'])
parser.add_argument('--php', default='php')
parser.add_argument('--clang', default='clang++-18')
parser.add_argument('--archive', type=Path, default=root / 'build/clang/libscpp_runtime.a')
parser.add_argument('--check-leaks', action='store_true')
args = parser.parse_args()
env = {**os.environ, 'XDEBUG_MODE': 'off'}

def check(mode, work):
    source = fixtures / (args.case + '.phs')
    code = work / (mode + ('.ll' if mode == 'llvm' else '.cpp'))
    cross_file = args.case in ('cursor_parameters', 'composite_cleanup')
    if cross_file:
        source = fixtures / args.case
        code = work / (mode + '-project')
    exe = work / mode
    subprocess.run([args.php, 'compiler/tools/lowered_ir.php', mode, source, code], cwd=root,
                   env=env, check=True, stdout=subprocess.DEVNULL)
    units = sorted(code.iterdir()) if cross_file else [code]
    if mode == 'llvm':
        for unit in units:
            subprocess.run(['opt-18', '-passes=verify', '-disable-output', unit], check=True)
        if args.case in ('await', 'finally', 'finally_transfer', 'handler'):
            for pipeline in ['default<O0>,verify', 'default<O2>,verify']:
                subprocess.run(['opt-18', '-passes=' + pipeline, '-disable-output', code], check=True)
        native = root / 'compiler/05_backend/emit_llvm/native'
        units += [native / n for n in ('entry.cpp', 'owners.cpp', 'cleanup.cpp')]
        units.extend(work.glob(code.name + '.bindings.cpp'))
        if args.case in ('await', 'finally', 'finally_transfer', 'handler'):
            units.append(native / 'tasks.cpp')
        if args.case in ('cursor_parameters', 'composite_cleanup', 'generator_calls', 'generator_nested_foreach', 'finally', 'finally_transfer', 'handler'):
            units.append(native / 'errors.cpp')
        if args.case == 'generator_nested_foreach':
            units.append(native / 'packs.cpp')
    flags = ['-fsanitize=leak'] if args.check_leaks else []
    if args.case in ('await', 'finally', 'finally_transfer', 'handler'):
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
    clang = [args.clang, '-O2', '-std=c++23', '-stdlib=libc++', '-I', root / 'runtime/generated/public']
    if cross_file:
        # Compile independent source units concurrently for the default cross-file check.
        objects = [code / f'unit{i}.o' for i in range(len(units))]
        with ThreadPoolExecutor(max_workers=3) as pool:
            commands = ([*clang, '-c', unit, '-o', obj] for unit, obj in zip(units, objects))
            list(pool.map(lambda cmd: subprocess.run(cmd, check=True), commands))
        units = objects
    subprocess.run([*clang, *flags, *units, args.archive, '-o', exe], check=True)
    cases = ([(0, b'AC', b''), (0, b'AS11BLC', b''), (0, b'AS11BR22ELCX', b'')]
             if args.case == 'generator' else [(10, b'SRMDD', b''), (1, b'SRDD', b'child failed\n')])
    if args.case in ('await', 'finally', 'finally_transfer', 'handler'):
        cases = [(10, b'SRMDD', b'timer suspended\n'), (1, b'SRDD', b'timer suspended\nchild failed\n'),
                 (10, b'SRMDD', b''), (1, b'', b'ownership_empty_access\n')]
    if args.case == 'finally':
        success = b'DIRO' + b'A\0B' * 24
        cases = [(0, success, b''), (0, success, b'timer suspended\n'),
                 (0, b'DIROinstead', b'timer suspended\n')]
    if args.case == 'finally_transfer':
        trace = b'B1D1F1R1D11B2D2F2R2D12'
        timers = b'timer suspended\n' * 2
        cases = [(2, trace + b'E2', b''), (2, trace + b'E2', timers),
                 (1, trace, timers + b'cleanup failed\n'),
                 (1, b'B1D1F1R1D11', b'timer suspended\ncleanup failed\n')]
    if args.case == 'keyed':
        cases = [(0, b'AC', b''), (0, b'AS7:11BLC', b''), (0, b'AS7:11BR4:22ELCX', b'')]
    if args.case == 'keyed_text':
        cases = [(0, b'AC', b''), (0, b'ASA\0B:11BLC', b''), (0, b'ASA\0B:11BRsecond:22ELCXS11LC|', b'')]
    if args.case == 'handler':
        cases = [(0, b'R17DsameF', b''), (0, b'R17DsameF', b'timer suspended\n'),
                 (1, b'RDF', b'timer suspended\ninstead\n')]
    if args.case == 'cursor_parameters':
        cases = [(0, b'start;7;resume;42;drained;drop;capture;after;', b''),
                 (0, b'start;7;resume;42;drop;capture;relay done;after;', b''),
                 (0, b'start;7;resume;42;drop;capture;helper failed;after;', b''),
                 (0, b'start;7;drop;capture;argument failed;after;', b''),
                 (0, b'start;7;returned;resume;42;drained;drop;capture;after;', b''),
                 (0, b'start;7;drop;capture;return failed;after;', b''),
                 (0, b'start;7;drop;capture;discarded;after;', b'')]
        check_rejected_cursor_calls(mode, work, source)
    if args.case == 'composite_cleanup':
        prefix = b'start;7;resume;42;cursor-local;'
        drop = b'child;second;first;base;base-member;'
        cases = [(0, prefix + drop + b'returned;after;', b''),
                 (0, prefix + drop + b'caught:helper failed;after;', b''),
                 (0, prefix + b'returned;alias-alive;' + drop + b'after;', b'')]
    if args.case == 'generator_calls':
        cases = [(0, b'AC', b''), (0, b'1BGC', b''), (0, b'1B23T32N611EGC', b''),
                 (1, b'1B23T32GC', b'producer call failed\n')]
    if args.case == 'generator_nested_foreach':
        cases = [(0, b'23RI127RIEO1053RI1157RIEOCZ', b''),
                 (0, b'23BRI127RIEO1053RI1157RIEOCZ', b''),
                 (0, b'23BIOC', b''),
                 (1, b'23RIOC', b'inner failed\n'),
                 (0, b'23RIEO1053RIEOCZ', b''),
                 (0, b'23RIOCZ', b''),
                 (0, b'23RI127RSIEO1053RI1157RSIEOCZ', b'')]
    for n, expected in enumerate(cases):
        proc = subprocess.run([exe, *(['x'] * n)], capture_output=True, timeout=5)
        assert (proc.returncode, proc.stdout, proc.stderr) == expected, (mode, proc)


def check_rejected_cursor_calls(mode, work, source):
    definitions = '\n'.join((source / name).read_text() for name in ('producer.phs', 'helpers.phs'))
    for name, body, diagnostic in [
        ('copy', '$cursor = items(new Capture()); consume($cursor);', 'Generator cursors are move-only'),
        ('move_borrow_alias', 'function steal(cursor<items> &$cursor): void { $a =& $cursor; consume(move($a)); }',
         'Cursor move requires an owned named cursor'),
        ('move_borrow', 'function steal(cursor<items> &$cursor): void { consume(move($cursor)); }',
         'Cursor move requires an owned named cursor'),
        ('wrong_producer', 'function other(): Iterator<int> { yield 11; } $cursor = other(); advance_one($cursor);',
         'Reference argument requires exact storage type'),
        ('return_copy', 'function copy_cursor(cursor<items> $cursor): cursor<items> { return $cursor; }',
         'Generator cursors are move-only'),
        ('return_finally', 'function delay_cursor(cursor<items> $cursor): cursor<items> '
         '{ try { return move($cursor); } finally {} }', 'Cursor returns across finally are deferred'),
    ]:
        invalid = work / f'{mode}-{name}.phs'
        invalid.write_text(definitions + '\n' + body + '\nreturn 0;')
        output = invalid.with_suffix('.cpp' if mode == 'cpp' else '.ll')
        proc = subprocess.run([args.php, 'compiler/tools/lowered_ir.php', mode, invalid, output], cwd=root,
                              env=env, capture_output=True, text=True)
        assert proc.returncode == 1 and diagnostic in proc.stderr and not output.exists(), (mode, name, proc)

with tempfile.TemporaryDirectory() as tmp, ThreadPoolExecutor(max_workers=3) as pool:
    if args.case in ('generator', 'await'):
        dump = Path(tmp) / (args.case + '.ir')
        subprocess.run([args.php, 'compiler/tools/lowered_ir.php', 'dump', fixtures / (args.case + '.phs'), dump],
                       cwd=root, env=env, check=True, stdout=subprocess.DEVNULL)
        assert dump.read_bytes() == (fixtures / (args.case + '.ir')).read_bytes()
    modes = ['cpp', 'llvm']
    jobs = [pool.submit(check, mode, Path(tmp)) for mode in modes]
    for job in jobs:
        job.result()
