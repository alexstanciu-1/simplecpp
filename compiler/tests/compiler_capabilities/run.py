"""Compile grouped capability fixtures on the C++ and LLVM backends."""

import argparse
from concurrent.futures import ThreadPoolExecutor
import json
import os
from pathlib import Path
import shutil
import subprocess
import tempfile


ROOT = Path(__file__).resolve().parents[3]
FIXTURES = Path(__file__).resolve().parent
NATIVE = ROOT / 'compiler/05_backend/emit_llvm/native'
ENV = {**os.environ, 'XDEBUG_MODE': 'off'}
SUCCESS_OUTPUT = {
    'carrier_value_arguments': b'RRCDNEEHWWUTMVBBBM',
    'managed_field_writes': b'SRnew:replacementOP',
    'record_field_reads': b'UDUDW!',
    'null_presence': b'null',
    'owned_strings': b'N:null:true:false:nan:inf:-inf:-0:null|' * 2
                     + b'true:false:nan:inf:-inf:-0:null|-32768:4294967295|N:null|owned namespace global: \0\xc3\xa9',
}
RUNTIME_FAILURES = {
    'carrier_value_arguments': [
        (1, b'', b'ownership_empty_access\n'), (2, b'FDS', b'later argument failed\n'),
        (3, b'UTS', b'return finalizer failed\n'), (4, b'A', b'ownership_empty_access\n'),
        (5, b'41', b'ownership_empty_access\n'), (6, b'', b'ownership_empty_access\n'),
        (7, b'42', b'ownership_empty_access\n'),
    ],
    'managed_field_writes': [(1, b'SRoriginal:replacement', b'managed RHS failed\n'),
                             (2, b'SRnew:replacementO21:22', b'ownership_empty_access\n')],
    'scalar_field_writes': [(1, b'S', b'ownership_empty_access\n'), (2, b'R', b'ownership_empty_access\n'),
                            (3, b'R', b'ownership_empty_access\n'), (4, b'', b'ownership_empty_access\n'),
                            (5, b'Z8', b'division_by_zero\n'), (6, b'changed', b'text RHS failed\n')],
    'record_field_reads': [(1, b'E', b'ownership_empty_access\n'), (2, b'X', b'ownership_empty_access\n')],
    'numeric_payloads': [(1, b'L', b'carrier_no_value\n'), (2, b'L', b'carrier_no_value\n'),
                         (3, b'L', b'carrier_no_value\n'), (4, b'L', b'carrier_no_value\n')],
    'floating_boolean': [(1, b'', b'integer_cast_out_of_range\n'), (2, b'', b'division_by_zero\n')],
    'integer_enums': [
        (1, b'3:High', b'Invalid value for enum helper\n'),
        (2, b'Last', b'Invalid value for enum helper\n'),
    ],
    'scalar_payload_enums': [(1, b'12:12', b'integer_cast_out_of_range\n')],
    'inline_structs': [
        (1, b'7:99', b'integer_cast_out_of_range\n'),
        (2, b'12:213:256', b'integer_cast_out_of_range\n'),
        (3, b'11:214', b'integer_cast_out_of_range\n'),
    ],
    'scalar_local_writes': [(1, b'9', b'integer_cast_out_of_range\n'), (2, b'unchanged', b'division_by_zero\n'),
                            (3, b'-8', b'integer_cast_out_of_range\n')],
    'owned_strings': [(1, b'17:1', b'invalid_decimal_text\n'), (2, b'17:1', b'text_number_out_of_range\n'),
                      (3, b'[]:12', b'sequence_index_out_of_range\n'), (4, b'[]:12', b'integer_cast_out_of_range\n')],
}
REJECTED_SOURCE = {
    'carrier_value_arguments': [
        ('consume_owner(owner: move($owned), later: 2)', 'consume_owner(owner: $owned, later: 2)',
         'Transferring a named unique owner requires move'),
        ('try { return move($selected); }', 'try { return $selected; }',
         'Transferring a named unique owner requires move'),
        ('$target = move($source);', '$target = $source;',
         'Transferring a named unique owner requires move'),
    ],
    'scalar_field_writes': [
        ('$unique->n += delta();', '$unique->n += replace_unique($unique);', 'Compound RHS may invalidate'),
        ('$value->n /= zero_rhs();', '$value->n /= consume_unique(move($value));', 'Compound RHS may invalidate'),
        ('$unique_text->label .= text_suffix();', '$unique_text->label .= replace_unique_text($unique_text);',
         'Compound RHS may invalidate'),
    ],
    'record_field_reads': [('lock($watch)->reading', '$watch->reading', 'Member reads are not supported')],
    'integer_control': [
        ('case UNSIGNED_ZERO:', 'case 0:', 'Switch label type must equal subject type'),
        ('SIGNED_ZERO =>', '0 =>', 'Match label type must equal subject type'),
    ],
    'floating_boolean': [
        ('$value += $delta;', '$value %= $delta;', 'Unsupported compound operands'),
        ('++$calls;\n    return $value;', '++$calls;\n    return $value + true;', 'Unsupported binary operands'),
    ],
    'integer_enums': [
        ('Compact::High => Compact::Zero', 'Peer::High => Compact::Zero',
         'Match label type must equal subject type'),
        ('function require_compact(Compact $value): Compact {\n    return $value;',
         'function require_compact(Compact $value): Compact {\n    return enum_value($value);', 'conversion'),
        ('return $value === Compact::Zero;', 'return $value === Peer::Zero;', 'Unsupported binary operands'),
    ],
    'scalar_payload_enums': [
        ('Reading::Idle, Reading::Discarded => 0', 'PeerReading::Idle, Reading::Discarded => 0',
         'Match case must belong to Reading'),
        ('$sample = Reading::Idle;', '$sample = Reading::Sample(1);', 'Incorrect payload arguments for Reading::Sample'),
    ],
    'null_presence': [
        ('return (null)$value;', 'return (null)1;', 'conversion'),
        ('return $value == null;', 'return $value == false;', 'Unsupported binary operands'),
        ('    if ($present) { return false; }', '    $inferred = null;\n    if ($present) { return false; }', 'infer'),
    ],
    'void_never': [
        ('return step_void($value);', '$bad = step_void($value); return;', 'Void call cannot be used as a value'),
        ('$value += 3;\n    return;', '$value += 3;\n    return null;', 'Void function cannot return a value'),
        ('function require_stop(): int {\n    stop_now();', 'function require_stop(): int {\n    return stop_now();',
         'Use a never call as a standalone statement'),
    ],
    'owned_strings': [
        ('$target .= $target;', '$target .= 1;', 'Unsupported compound operands'),
    ],
}
REJECTED_CONSTANTS = [
    ('1 / 0', 'Division by zero in integer constant'),
    ('9223372036854775807 + 1', 'Integer constant out of range'),
    ('(-9223372036854775807 - 1) % -1', 'Integer constant out of range'),
    ('1 << 2', 'Unsupported integer constant expression'),
]
LLVM_SUPPORT = {
    'carrier_value_arguments': ('owners.cpp', 'errors.cpp', 'boxed.cpp'),
    'managed_field_writes': ('owners.cpp', 'errors.cpp', 'tasks.cpp'),
    'scalar_field_writes': ('owners.cpp', 'errors.cpp', 'packs.cpp'),
    'record_field_reads': ('owners.cpp',),
    'numeric_payloads': ('errors.cpp', 'boxed.cpp'),
    'floating_boolean': ('owners.cpp',),
    'integer_enums': ('errors.cpp',),
    'scalar_payload_enums': ('errors.cpp',),
    'inline_structs': ('errors.cpp',),
    'scalar_local_writes': ('errors.cpp',),
    'void_never': ('errors.cpp', 'owners.cpp'),
    'owned_strings': ('errors.cpp', 'boxed.cpp'),
}


def run(command, **options):
    return subprocess.run(command, cwd=ROOT, env=ENV, timeout=30, **options)


def lower(php, mode, manifest, output, **options):
    return run([php, 'compiler/tools/lowered_ir.php', mode, manifest, output], **options)


def verify_return_contract(mode, units):
    authored = '\n'.join(unit.read_text() for unit in units if unit.name in (
        'main.cpp', 'provider.cpp', 'main.ll', 'provider.ll'))
    if mode == 'cpp':
        assert '[[noreturn]] void fn_stop_now();' in authored
        assert '[[noreturn]] void fn_stop_now() {' in authored
        assert '[[noreturn]] void fn_step_void' not in authored
    else:
        assert 'declare void @fn_stop_now() noreturn' in authored
        assert 'define void @fn_stop_now() noreturn' in authored
        assert 'call void @fn_stop_now()\n  unreachable' in authored
        assert 'define void @fn_step_void(ptr %p0) {' in authored


def execute_backend(args, mode, output, clang):
    if mode == 'cpp':
        units = sorted(output.rglob('*.cpp'))
    else:
        units = sorted(output.rglob('*.ll'))
        for unit in units:
            run([args.opt, '-passes=verify', '-disable-output', unit], check=True)
        units += sorted(output.rglob('*.cpp')) + [NATIVE / 'entry.cpp', NATIVE / 'cleanup.cpp']
        units += [NATIVE / helper for helper in LLVM_SUPPORT.get(args.fixture, ())]
    if args.fixture == 'void_never':
        verify_return_contract(mode, units)
    if args.fixture == 'owned_strings' and mode == 'llvm':
        slot = 'g_owned_banner'
        owner = next(unit for unit in units if unit.name == 'provider.ll').read_text()
        reader = next(unit for unit in units if unit.name == 'main.ll').read_text()
        assert f'@{slot} = global [3 x i64]' in owner and f'@{slot} = external global [3 x i64]' in reader
        assert f'call void @scpp_string_bytes(ptr @{slot},' in owner and '@llvm.global_ctors' in owner
        assert f'call void @scpp_string_drop(ptr @{slot})' in owner and '@llvm.global_dtors' in owner
        result = owner.split('define void @fn_combine_call_text(', 1)[1].split('\n}', 1)[0]
        borrowed = owner.split('define void @fn_copy_borrowed_text(', 1)[1].split('\n}', 1)[0]
        assert 'call void @scpp_string_move_construct(ptr %result,' in result
        assert '@scpp_string_copy(ptr %result,' not in result
        assert '@scpp_string_copy(ptr %result, ptr %p0)' in borrowed
    if args.fixture == 'integer_enums':
        # Membership and name lookup each use one body per C++ unit, or one LLVM adapter across the bundle.
        switches = {unit.name: sum('switch (value)' in line and 'case 4294967295LL:' in line
                                   for line in unit.read_text().splitlines())
                    for unit in units if unit.suffix == '.cpp'}
        if mode == 'cpp':
            assert switches['main.cpp'] == switches['provider.cpp'] == 2, switches
        else:
            assert sum(switches.values()) == 2, switches
    executable = output / 'app'
    run([*clang, *units, args.archive, '-o', executable], check=True)
    result = run([executable], capture_output=True)
    assert (result.returncode, result.stdout, result.stderr) == (0, SUCCESS_OUTPUT.get(args.fixture, b''), b''), (mode, result)
    for argc, stdout, message in RUNTIME_FAILURES.get(args.fixture, ()):
        failure = run([executable, *(['arg'] * argc)], capture_output=True)
        assert (failure.returncode, failure.stdout, failure.stderr) == (1, stdout, message), (mode, failure)


def verify(args, work):
    source = work / 'main.phs'
    shutil.copyfile(FIXTURES / f'{args.fixture}.phs', source)
    sources = [source.name]
    provider = FIXTURES / f'{args.fixture}_provider.phs'
    if provider.exists():
        shutil.copyfile(provider, work / 'provider.phs')
        sources.append('provider.phs')
    if args.fixture == 'inline_structs':
        for defaults in ('inline_structs_cpp_defaults.cpp', 'inline_structs_js_defaults.js'):
            shutil.copyfile(FIXTURES / defaults, work / defaults)
            sources.append(defaults)
    if args.fixture == 'owned_strings':
        for append in ('owned_strings_append.cpp', 'owned_strings_js_append.js'):
            shutil.copyfile(FIXTURES / append, work / append)
            sources.append(append)
    manifest = work / 'module.json'
    module = {
        'entry': source.name,
        'sources': sources,
        'dependencies': {'runtime': {'modules': ['numeric']}},
    }
    if args.fixture == 'owned_strings':
        module['general_api'] = True
    manifest.write_text(json.dumps(module))
    clang = [args.clang, '-O0', '-std=c++23', '-stdlib=libc++',
             '-I', ROOT / 'runtime/generated/public']
    modes = ('cpp', 'llvm')
    for mode in modes:
        lower(args.php, mode, manifest, work / mode, check=True, stdout=subprocess.PIPE)
    # Lowering shares the manifest cache. Native builds have independent outputs.
    with ThreadPoolExecutor(max_workers=len(modes)) as pool:
        checks = [pool.submit(execute_backend, args, mode, work / mode, clang) for mode in modes]
        for check in checks:
            check.result()
    if args.fixture in ('integer_enums', 'scalar_payload_enums', 'inline_structs', 'owned_strings'):
        run([args.php, FIXTURES / f'{args.fixture}_incremental.php', work], check=True)
    if cases := REJECTED_SOURCE.get(args.fixture):
        authored = source.read_text()
        groups = [(case,) for case in cases] if args.fixture in ('scalar_field_writes', 'carrier_value_arguments') else [cases]
        for group in groups:
            edited = authored
            for old, new, _ in group:
                assert old in edited, old
                edited = edited.replace(old, new)
            source.write_text(edited)
            rejected = lower(args.php, 'cpp', manifest, work / 'invalid', capture_output=True, text=True)
            assert rejected.returncode == 1, rejected
            for _, _, message in group:
                assert message in rejected.stderr, rejected.stderr
    if args.fixture == 'integer_control':
        for expression, message in REJECTED_CONSTANTS:
            source.write_text(f'const int INVALID = {expression};\nreturn 0;\n')
            rejected = lower(args.php, 'cpp', manifest, work / 'invalid', capture_output=True, text=True)
            assert rejected.returncode == 1 and message in rejected.stderr, (expression, rejected)

if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('fixture', choices=['integer_control', 'integer_enums', 'floating_boolean', 'null_presence', 'void_never',
                                            'scalar_local_writes', 'scalar_payload_enums', 'inline_structs', 'owned_strings',
                                            'numeric_payloads', 'record_field_reads', 'scalar_field_writes', 'managed_field_writes',
                                            'carrier_value_arguments'])
    parser.add_argument('--php', default='php')
    parser.add_argument('--clang', default='clang++-18')
    parser.add_argument('--opt', default='opt-18')
    parser.add_argument('--archive', type=Path, default=ROOT / 'build/clang/libscpp_runtime.a')
    with tempfile.TemporaryDirectory(prefix='scpp-capabilities-') as tmp:
        verify(parser.parse_args(), Path(tmp))
