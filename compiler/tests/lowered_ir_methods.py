"""Compile a multi-unit Category 7 case with each backend and compare exact results."""
from concurrent.futures import ThreadPoolExecutor
from pathlib import Path
import argparse
import os
import subprocess
import tempfile

root = Path(__file__).resolve().parents[2]
parser = argparse.ArgumentParser(description=__doc__)
parser.add_argument('case', choices=['methods', 'dispatch', 'callables', 'inherited_cleanup', 'weak_upcasts', 'unique_upcasts', 'owner_ternaries', 'unique_fallbacks', 'local_variadic_closures', 'openm3_callable_lifetimes', 'method_reference_return', 'boxed_defaults'])
# The isolated three-path callable fixture took 4.9 s even at -O0 on WSL.
# Keep the LLVM execution and unwind check in default CTest. The full comparison is on demand.
backend = parser.add_mutually_exclusive_group()
backend.add_argument('--llvm-only', action='store_true')
backend.add_argument('--cpp-only', action='store_true')
parser.add_argument('--php', default='php')
parser.add_argument('--clang', default='clang++-18')
parser.add_argument('--optimize', action='store_true', help='Exercise optimizer-visible ownership fast paths at -O2')
parser.add_argument('--archive', type=Path, default=root / 'build/clang/libscpp_runtime.a')
args = parser.parse_args()
fixtures = root / 'compiler/tests/fixtures/lowered_ir'

def check(mode, work, case):
    source = fixtures / case
    if case == 'openm3_callable_lifetimes' and args.cpp_only:
        # Keep the default check in one translation unit. The on-demand comparison retains the source boundaries.
        source = work / 'openm3-combined'
        source.mkdir()
        (source / 'main.phs').write_text('\n'.join(
            (fixtures / case / name).read_text() for name in ('completion.phs', 'projection.phs', 'main.phs')))
    out = work / case / mode
    subprocess.run([args.php, 'compiler/tools/lowered_ir.php', mode, source, out], cwd=root,
                   env={**os.environ, 'XDEBUG_MODE': 'off'}, check=True, stdout=subprocess.DEVNULL)
    units = sorted(out.rglob('*.cpp'))
    if mode == 'llvm':
        units = sorted(out.glob('*.ll'))
        for unit in units:
            subprocess.run(['opt-18', '-passes=verify', '-disable-output', unit], check=True)
        units += [root / 'compiler/05_backend/emit_llvm/native' / n for n in ('entry.cpp', 'owners.cpp', 'cleanup.cpp')]
        if case in ('dispatch', 'inherited_cleanup', 'unique_upcasts', 'owner_ternaries', 'unique_fallbacks', 'local_variadic_closures', 'openm3_callable_lifetimes'):
            units.append(root / 'compiler/05_backend/emit_llvm/native/errors.cpp')
        if case in ('inherited_cleanup', 'local_variadic_closures', 'openm3_callable_lifetimes', 'method_reference_return'):
            units.append(root / 'compiler/05_backend/emit_llvm/native/packs.cpp')
        if case == 'boxed_defaults':
            units += [root / 'compiler/05_backend/emit_llvm/native/boxed.cpp', out / 'runtime_bindings.cpp']
    exe = out / 'app'
    subprocess.run([args.clang, '-O2' if args.optimize else '-O0', '-std=c++23', '-stdlib=libc++', '-I', root / 'runtime/generated/public',
                    *units, args.archive, '-o', exe], check=True)
    cases = [([], (77, b'BCBC', b'')), (['fail'], (1, b'', b'negative charge\n')),
                           (['base', 'fail'], (1, b'B', b'base failed\n')),
                           (['empty', 'base', 'view'], (1, b'BC', b'ownership_empty_access\n'))]
    if case == 'boxed_defaults':
        cases = [([], (0, b'1:0:1.25:A\0B|0\n', b''))]
    if case == 'methods':
        cases.extend([(['ok'] * 4, (0, b'D21', b'')), (['throw'] * 5, (1, b'21', b'incomplete reading\n'))])
    if case == 'dispatch':
        cases = [([], (0, b'5:15:16:R17:5S', b'')),
                 (['empty'], (1, b'5:15:16', b'ownership_empty_access\n')),
                 (['fail', 'audit'], (1, b'5:15:16:R17:5BW', b'weekend audit\n')),
                 (['wrong', 'type', 'cast'], (1, b'5:15:16:R17:5', b'invalid_object_cast\n')),
                 (['empty', 'source', 'type', 'cast'], (1, b'5:15:16:R17:5', b'invalid_object_cast\n')),
                 (['empty', 'interface', 'before', 'argument', 'effects'], (1, b'5:15:16:R17:5', b'ownership_empty_access\n')),
                 (['interface', 'view', 'with', 'wrong', 'concrete', 'type'], (1, b'5:15:16:R17:5', b'invalid_object_cast\n'))]
    if case == 'callables':
        cases = [([], (0, b'16:11:10:5:12:12:12:12:15:11:19DE', b'')),
                 (['empty'], (1, b'16:11:10:5:12:12:12:12:15:11A', b'std::exception\n')),
                 (['capture', 'failure'], (1, b'16:11:10:5:12:12:12:12:15:11:19D', b'rate failed\n'))]
    if case == 'method_reference_return':
        cases = [([], (0, b'select;drop1;select;drop1;7:42;select;drop1;51;drop1;73', b''))]
        check_rejected_conversions(mode, work, source, [
            ('temporary_field_reference', """
                class TemporaryHelper {
                    public int $field = 17;
                    public final function &select(int &$slot): int { return $this->field; }
                }
                function &escape(int &$slot): int {
                    $helper TemporaryHelper = new TemporaryHelper();
                    return $helper->select($slot);
                }
                $value int = 7;
                $alias =& escape($value);
                $alias = 42;
            """, 'Reference return must originate in its writable parameter'),
        ])
    if case == 'openm3_callable_lifetimes':
        cases = [([], (0, b'indexed-commit;indexed-rollback;first-commit;second-commit;Inactive ORM transaction;'
                         b'first-rollback;observer;Inactive ORM transaction;same;7;drop;done;', b''))]
    if case == 'inherited_cleanup':
        cases = [([], (0, b'bcSTC241B3Z', b'')),
                 (['child'], (1, b'bc241B3', b'child failed\n')),
                 (['base', 'failure'], (1, b'b3', b'base failed\n')),
                 (['member', 'construction', 'failure'], (1, b'b1B3', b'member failed\n'))]
    if case == 'weak_upcasts':
        cases = [([], (0, b'42D:empty', b''))]
        check_rejected_weak_conversions(mode, work, source)
    if case == 'unique_upcasts':
        cases = [([], (0, b'ED7M3B1', b'')),
                 (['init'], (0, b'ID4M3B6', b'')),
                 (['replace'] * 2, (0, b'PB5RD6M3B1', b'')),
                 (['return'] * 3, (0, b'TD8M3B9D5M3B1', b'')),
                 (['argument'] * 4, (19, b'C1D9M3B1S', b'')),
                 (['throw'] * 5, (1, b'FD9M3B1Z', b'later argument\n')),
                 (['constructor'] * 6, (0, b'cSD7B1', b'')),
                 (['constructor'] * 7, (1, b'cB1', b'incomplete child\n'))]
        # These diagnostics precede emission. Run them once while LLVM builds.
        if mode == 'cpp':
            check_rejected_unique_conversions(mode, work, source)
    if case == 'owner_ternaries':
        cases = [([], (0, b'QW4EW9', b'')),
                 (['weak-right'], (0, b'QW9EW4', b'')),
                 (['unique-left'] * 2, (0, b'QS4D4D9', b'')),
                 (['unique-right'] * 3, (0, b'QS9D9D4', b'')),
                 (['replace'] * 4, (0, b'QQF8D1V8D8', b'')),
                 (['throw'] * 5, (1, b'QV1D1', b'selected failure\n'))]
        if mode == 'cpp':
            check_rejected_conversions(mode, work, source, [
                ('unselected_named_owner', '$a = make_ticket(1); $b = make_ticket(2); '
                 '$selected = true ? move($a) : $b;',
                 'Transferring a named unique owner requires move'),
                ('weak_elvis', '$a weak<Observed>; $b weak<Observed>; $selected = $a ?: $b;',
                 'Unsupported condition type: weak<Observed>'),
                ('weak_coalesce', '$a weak<Observed>; $b weak<Observed>; $selected = $a ?? $b;',
                 'Coalescing requires a published nullable carrier or a shared class handle'),
            ])
    if case == 'unique_fallbacks':
        cases = [([], (0, b'LSD2D3', b'')),
                 (['elvis-empty'], (0, b'LRSD3', b'')),
                 (['coalesce-present'] * 2, (0, b'LSD2D3', b'')),
                 (['coalesce-empty'] * 3, (0, b'LRSD3', b'')),
                 (['elvis-failure'] * 4, (1, b'LFV1D1', b'fallback failed\n')),
                 (['coalesce-failure'] * 5, (1, b'LFV1D1', b'fallback failed\n')),
                 (['throw-expression'] * 6, (1, b'LV1D1', b'fallback failed\n')),
                 (['elvis-base-first'] * 7, (0, b'V7CB9', b'')),
                 (['coalesce-base-first'] * 8, (0, b'V7CB9', b'')),
                 (['elvis-child-first'] * 9, (0, b'V7CB9', b'')),
                 (['coalesce-child-first'] * 10, (0, b'V7CB9', b'')),
                 (['coalesce-base-fallback'] * 11, (0, b'V8B9', b'')),
                 (['full-ternary-base-join'] * 12, (0, b'CB6', b'')),
                 (['empty-fallback'] * 13, (0, b'LRLR', b''))]
        if mode == 'cpp':
            check_rejected_conversions(mode, work, source, [
                ('named_elvis_left', '$a = make_ticket(1); $picked = $a ?: make_ticket(2);',
                 'Transferring a named unique owner requires move'),
                ('named_coalesce_right', '$a = make_ticket(1); $b = make_ticket(2); $picked = move($a) ?? $b;',
                 'Transferring a named unique owner requires move'),
                ('nonvirtual_fallback_join', 'struct Plain {} struct Leaf extends Plain {} '
                 '$a unique<Leaf>; $b unique<Plain>; $picked = move($a) ?? move($b);',
                 'conversion from unique<Leaf> to unique<Plain>'),
                ('unsupplied_base', 'struct OtherChild extends ChoiceBase {} '
                 '$a unique<ChoiceChild>; $b unique<OtherChild>; $picked unique<ChoiceBase> = move($a) ?: move($b);',
                 'Unique selection requires matching handles or a supplied base type'),
            ])
    if case == 'local_variadic_closures':
        cases = [([], (0, b'13:123239:45:8:2:0:2:3', b'')),
                 (['fail'], (1, b'13:123239::8:2', b'closure failed\n'))]
        if mode == 'cpp':
            check_rejected_conversions(mode, work, source, [
                ('readonly_pack_write', '$closure = function(int &...$items): int { '
                 '$items[0] = 4; return count($items); }; echo $closure(1);',
                 'read-only variadic pack'),
            ])
    for argv, expected in cases:
        result = subprocess.run([exe, *argv], capture_output=True, timeout=5)
        assert (result.returncode, result.stdout, result.stderr) == expected, (mode, result)


def check_rejected_weak_conversions(mode, work, source):
    check_rejected_conversions(mode, work, source, [
        ('downcast', '$source weak<ObservationBase>; $other weak<ObservationChild> = $source;',
         'conversion from weak<ObservationBase> to weak<ObservationChild>'),
        ('interface_downcast', '$source weak<Readable>; $other weak<Detailed> = $source;',
         'conversion from weak<Readable> to weak<Detailed>'),
        ('writable_reference', 'function borrow(weak<ObservationBase> &$slot): void {} '
         '$source weak<ObservationChild>; borrow($source);',
         'Reference argument requires exact storage type weak<ObservationBase>'),
        ('readonly_reference', 'function borrow(const weak<Readable> &$slot): void {} '
         '$source weak<ObservationChild>; borrow($source);',
         'Reference argument requires exact storage type weak<Readable>'),
        ('reference_return', 'function &borrow(weak<ObservationChild> &$slot): weak<ObservationBase> '
         '{ return $slot; }',
         'Reference return requires exactly one writable parameter of the return type'),
    ])


def check_rejected_unique_conversions(mode, work, source):
    check_rejected_conversions(mode, work, source, [
        ('nonvirtual_base', 'struct Plain {} struct Leaf extends Plain {} '
         '$source unique<Leaf>; $base unique<Plain> = move($source);',
         'conversion from unique<Leaf> to unique<Plain>'),
        ('downcast', '$source unique<OwnerBase>; $child unique<OwnerChild> = move($source);',
         'conversion from unique<OwnerBase> to unique<OwnerChild>'),
        ('missing_move', '$source = make_child(1); $base unique<OwnerBase> = $source;',
         'Transferring a named unique owner requires move'),
        ('direct_new', '$base unique<OwnerBase> = new OwnerChild();',
         'unique<OwnerBase>'),
        ('writable_reference', 'function borrow(unique<OwnerBase> &$slot): void {} '
         '$source unique<OwnerChild>; borrow($source);',
         'Reference argument requires exact storage type unique<OwnerBase>'),
        ('readonly_reference', 'function borrow(const unique<OwnerBase> &$slot): void {} '
         '$source unique<OwnerChild>; borrow($source);',
         'Reference argument requires exact storage type unique<OwnerBase>'),
    ])


def check_rejected_conversions(mode, work, source, probes):
    for name, body, diagnostic in probes:
        project = work / (mode + '-' + name)
        project.mkdir()
        model = source / 'model.phs'
        if model.exists():
            (project / 'model.phs').write_text(model.read_text())
        (project / 'main.phs').write_text(body + ' return 0;')
        result = subprocess.run([args.php, 'compiler/tools/lowered_ir.php', mode, project, project / 'out'],
                                cwd=root, env={**os.environ, 'XDEBUG_MODE': 'off'}, capture_output=True, text=True)
        assert result.returncode == 1 and diagnostic in result.stderr, (mode, name, result.stderr)


with tempfile.TemporaryDirectory() as work, ThreadPoolExecutor(max_workers=3) as pool:
    modes = ['cpp', 'llvm']
    if args.llvm_only:
        modes = ['llvm']
    elif args.cpp_only:
        modes = ['cpp']
    jobs = [pool.submit(check, mode, Path(work), args.case) for mode in modes]
    for job in jobs:
        job.result()
