"""Exercise authored generics through native lowering and retained preparation."""
import argparse
import os
from pathlib import Path
import re
import shutil
import subprocess
from tempfile import TemporaryDirectory

from app_namespace_native import artifacts, invoke
from extends_native import source_edit

ROOT = Path(__file__).resolve().parents[2]
FIXTURES = ROOT / 'compiler/tests/fixtures/lowered_ir'
NATIVE = ROOT / 'compiler/05_backend/emit_llvm/native'


def verify_native(work, app, mode, php, clang, archive, expected):
    out = work / mode
    subprocess.run([php, 'compiler/tools/lowered_ir.php', mode, app / 'module.json', out],
                   check=True, cwd=ROOT, env={**os.environ, 'XDEBUG_MODE': 'off'},
                   stdout=subprocess.DEVNULL)
    units = sorted(out.rglob('*.cpp'))
    if mode == 'llvm':
        llvm = sorted(out.rglob('*.ll'))
        for unit in llvm:
            subprocess.run(['opt-18', '-passes=verify', '-disable-output', unit], check=True)
        units += llvm + [NATIVE / (name + '.cpp') for name in ('entry', 'owners', 'cleanup', 'packs')]
    executable = work / 'app-native'
    subprocess.run([clang, '-O0', '-std=c++23', '-stdlib=libc++', '-I', ROOT / 'runtime/generated/public',
                    *units, archive, '-o', executable], check=True)
    assert subprocess.check_output([executable]) == expected


def service(php, app, output):
    return subprocess.Popen([php, ROOT / 'compiler/tests/incremental_executable.php', app, output],
                            stdin=subprocess.PIPE, stdout=subprocess.PIPE, text=True,
                            env={**os.environ, 'XDEBUG_MODE': 'off'})


def verify_retained(work, app, php):
    generic = app / 'generic.phs'
    main = app / 'main.phs'
    template = generic.read_text()
    caller = main.read_text()
    no_handler = '\n'.join(line for line in caller.splitlines() if '$handlers' not in line)
    output = work / 'retained'
    resident = service(php, app, output)
    revisions = [
        ('initial', None, None, None),
        ('no-op', None, None, None),
        ('body edit', generic, template.replace(' - 1', ' - 2'), None),
        ('bad abstract operation', generic, template.replace('[$index]', '[$index] + 1'), 'Unsupported binary operands'),
        ('body restored', generic, template, None),
        ('missing equality capability', generic, template.replace(', Equatable', ''), 'Unsupported binary operands'),
        ('equality capability restored', generic, template, None),
        ('bad explicit argument', main, caller.replace('last_element<CatchClause>', 'last_element<StatementNode>'), 'Explicit type argument must match'),
        ('caller restored', main, caller, None),
        ('last handler call removed', main, no_handler, None),
        ('handler call restored', main, caller, None),
        ('family removed', generic, '', 'Unknown function: last_element'),
        ('family restored', generic, template, None),
    ]
    try:
        for index, (label, file, source, error) in enumerate(revisions):
            if file is not None:
                source_edit(file, source)
            before = artifacts(output)
            actual = invoke(resident)
            fresh_output = work / f'fresh-{index}'
            fresh = service(php, app, fresh_output)
            try:
                expected = invoke(fresh)
            finally:
                fresh.stdin.close()
                fresh.wait()
            if error is not None:
                assert error in actual.get('error', '') and actual['error'] == expected.get('error'), (label, actual, expected)
                assert artifacts(output) == before, label
                continue
            assert 'error' not in actual and 'error' not in expected, (label, actual, expected)
            assert artifacts(output) == artifacts(fresh_output), label
            if label == 'no-op':
                assert actual['preparation']['prepared'] == 0 and not actual['emitted_sources'], actual
            if label == 'body edit':
                assert actual['preparation']['reused'] > 0, actual
                route = os.getenv('SCPP_SHARED_GENERICS', 'unified')
                visible = route in ('', '1', 'unified') and (os.getenv('SCPP_GENERIC_VISIBILITY') or 'visible') in ('visible', 'inline')
                owners = ['generic.phs', 'main.phs', 'nodes.phs'] if visible else ['generic.phs']
                assert sorted(Path(unit).name for unit in actual['emitted_sources']) == owners, actual
                assert artifacts(output) != before, label
            if label == 'last handler call removed':
                emitted = [data for path, data in artifacts(output).items() if path.name == 'generic.cpp']
                assert len(emitted) == 1 and b'CatchClause' not in emitted[0], emitted
    finally:
        resident.stdin.close()
        resident.wait()


def verify_record_retained(work, app, php, quick):
    unified = os.getenv('SCPP_SHARED_GENERICS', 'unified') in ('', '1', 'unified')

    def check_route_change(report, owner, *consumers, visible=()):
        # A visible implementation adds dependencies even when its calling convention stays stable.
        expected = [owner, *consumers] if unified else [owner]
        if unified and os.getenv('SCPP_GENERIC_VISIBILITY', 'visible') in ('visible', 'inline'):
            expected.extend(visible)
        assert sorted(Path(unit).name for unit in report['emitted_sources']) == sorted(expected), report

    layout = app / 'located.phs'
    original = layout.read_text()
    main = app / 'main.phs'
    caller = main.read_text()
    method_calls = re.compile(r'\$(?:updated|token_copy|word|label|kind|inferred_payload|forwarded_payload)\b')
    no_methods = '\n'.join(line for line in caller.splitlines() if not method_calls.search(line))
    selection = app / 'selection.phs'
    selection_source = selection.read_text()
    binding = app / 'binding.phs'
    binding_source = binding.read_text()
    generic_calls = app / 'generic_calls.phs'
    generic_source = generic_calls.read_text()
    binding_end = generic_source.index('\nfunction swap_binding')
    make_binding = generic_source[generic_source.index('function make_binding'):binding_end]
    narrowed_binding = (make_binding.replace('make_binding<K, V>', 'make_binding<K>')
                        .replace('V $value', 'int $value').replace('PendingBinding<K, V>', 'PendingBinding<K, int>')
                        .replace(', V: Copyable', ''))
    callback_targets = app / 'callback_targets.phs'
    callback_source = callback_targets.read_text()
    extended = original.replace('    public T $value;', '    public int $source_id = 7;\n    public T $value;')
    output = work / 'retained'
    resident = service(php, app, output)
    revisions = [
        ('initial', None, None, None),
        ('no-op', None, None, None),
        ('method body edit', layout, original.replace('start: $this->start', 'start: $this->start + 1'), None),
        ('invalid method body', layout, original.replace('value: $value', 'value: $value + 1'), 'Unsupported binary operands'),
        ('method body recovered', layout, original, None),
        ('method calls removed', main, no_methods, None),
        ('method calls restored', main, caller, None),
        ('switch explicit method call to inference', main, caller.replace('with_payload<string>', 'with_payload', 1), None),
        ('method inference needs a value type', main, caller.replace('with_payload(read_payload())', 'with_payload(null)'),
         'A null argument requires an explicit type argument'),
        ('method inference needs a typed collection', main, caller.replace('with_payload(read_payload())', 'with_payload([])'),
         'A collection literal requires an explicit type argument'),
        ('explicit method type argument restored', main, caller, None),
        ('explicit function body edit', selection, selection_source.replace('start: $start', 'start: $start + 1'), None),
        ('explicit function body restored', selection, selection_source, None),
        ('switch explicit call to inference', main, caller.replace('locate<LocatedTokenKind>', 'locate'), None),
        ('inference needs a value type', main, caller.replace('locate(read_kind()', 'locate(null'),
         'A null argument requires an explicit type argument'),
        ('collection needs a written type', main, caller.replace('locate(read_kind()', 'locate([]'),
         'A collection literal requires an explicit type argument'),
        ('mismatched second generic argument', main,
         caller.replace('same_payload($inferred_token->value, LocatedTokenKind::Identifier)',
                        'same_payload($inferred_token->value, "wrong")'),
         'conversion from string to LocatedTokenKind'),
        ('unknown function type argument', main, caller.replace('locate<LocatedTokenKind>', 'locate<MissingKind>'),
         'Unknown or unsupported type: MissingKind'),
        ('incompatible value for function type argument', main,
         caller.replace('locate<LocatedTokenKind>(LocatedTokenKind::Identifier,', 'locate<LocatedTokenKind>("wrong",'),
         'conversion from string to LocatedTokenKind'),
        ('second generic argument must match before conversion', main, caller + '''
class PayloadBase {}
class PayloadDerived extends PayloadBase {}
$base PayloadBase = new PayloadBase();
$derived PayloadDerived = new PayloadDerived();
echo same_payload($base, $derived);
''', 'Generic argument must have the type inferred from the first argument, PayloadBase'),
        ('explicit function type argument restored', main, caller, None),
        ('two-parameter method body edit', binding, binding_source.replace('return $copy;', 'return $this;'), None),
        ('two-parameter method body restored', binding, binding_source, None),
        ('two-parameter arity error', main, caller.replace('PendingBinding<int, LocatedTokenKind>', 'PendingBinding<int>', 1),
         'Type requires exactly two arguments: PendingBinding'),
        ('different key gives a different specialization', main, caller + '\n$enum_binding = $indexed_copy;',
         'conversion from PendingBinding<int64, LocatedTokenKind> to PendingBinding<string, LocatedTokenKind>'),
        ('different value gives a different specialization', main, caller + '\necho binding_value($enum_binding);',
         'conversion from PendingBinding<string, LocatedTokenKind> to PendingBinding<string, string>'),
        ('second argument must be copyable', main, caller + '''
struct BindingOwner { public int $id; }
$bad PendingBinding<string, unique<BindingOwner>>;
''', 'Generic record argument must satisfy Copyable: unique<BindingOwner>'),
        ('two-parameter use restored', main, caller, None),
        ('two-parameter fields changed', binding, binding_source.replace('    public V $value;', '    public V $value;\n    public int $source_id = 7;'), None),
        ('two-parameter fields restored', binding, binding_source, None),
        ('two-binder body edit', generic_calls, generic_source.replace('return $binding;', '$copy = $binding; return $copy;', 1), None),
        ('two-binder arity changed', generic_calls, generic_source.replace(make_binding, narrowed_binding),
         'Incorrect type argument count for generic function: make_binding'),
        ('two-binder function restored', generic_calls, generic_source, None),
        ('one type pair loses its last caller', main, '\n'.join(line for line in caller.splitlines() if '$binding_b' not in line), None),
        ('type pair demand restored', main, caller, None),
        ('noncopyable second binder', main, caller + '''
struct GenericOwner { public int $id; }
make_binding<int, unique<GenericOwner>>(1, 2);
''', 'Generic argument must satisfy Copyable: unique<GenericOwner>'),
        ('noncopyable first binder', main, caller + '''
struct GenericOwner { public int $id; }
make_binding<unique<GenericOwner>, int>(1, 2);
''', 'Generic argument must satisfy Copyable: unique<GenericOwner>'),
        ('two-binder call restored', main, caller, None),
        ('generic callback target body edit', callback_targets, callback_source.replace('return $span->start;', 'return $span->start + 1;'), None),
        ('generic callback target signature edit', callback_targets,
         callback_source.replace('function first_is_42(const vector<int> &$items): bool', 'function first_is_42(const vector<int> &$items): int')
         .replace('return $items[0] === 42;', 'return $items[0];'),
         'Callback target signature mismatch: first_is_42'),
        ('generic callback target restored', callback_targets, callback_source, None),
        ('layout extended', layout, extended, None),
        ('payload field renamed', layout, original.replace('$value', '$payload'), 'value'),
        ('layout restored', layout, original, None),
    ]
    # The full sequence starts a fresh compiler for every edit to prove equivalence.
    # It took about 15 seconds in isolation, so the default checks reuse, failure,
    # recovery and an affecting layout edit. The remaining revisions run on demand.
    if quick:
        default_checks = {
            'initial', 'no-op', 'two-parameter arity error', 'two-parameter use restored',
            'generic callback target signature edit', 'generic callback target restored',
            'two-parameter fields changed', 'two-parameter fields restored',
        }
        revisions = [revision for revision in revisions if revision[0] in default_checks]
    try:
        for index, (label, path, text, error) in enumerate(revisions):
            if path is not None:
                source_edit(path, text)
            before = artifacts(output)
            actual = invoke(resident)
            fresh_output = work / f'record-fresh-{index}'
            fresh = service(php, app, fresh_output)
            try:
                expected = invoke(fresh)
            finally:
                fresh.stdin.close()
                fresh.wait()
            if error is not None:
                assert error in actual.get('error', '') and actual['error'] == expected.get('error'), (label, actual, expected)
                assert artifacts(output) == before, label
                continue
            assert 'error' not in actual and 'error' not in expected, (label, actual, expected)
            generated = artifacts(output)
            assert generated == artifacts(fresh_output), label
            if label == 'no-op':
                assert actual['preparation']['prepared'] == 0 and not actual['emitted_sources'], actual
            if label == 'method body edit':
                # The calculation keeps its shared route. Only main embeds the edited methods.
                check_route_change(actual, 'located.phs', visible=('main.phs',))
                assert generated != before, label
            if label == 'switch explicit method call to inference':
                assert not any(path.endswith('/located.phs') for path in actual['emitted_sources']), actual
            if label == 'switch explicit call to inference':
                assert not any(path.endswith('/selection.phs') for path in actual['emitted_sources']), actual
            if label == 'explicit function body edit':
                check_route_change(actual, 'selection.phs', visible=('main.phs', 'inferred_caller.phs'))
                assert generated != before, label
            if label == 'two-parameter method body edit':
                check_route_change(actual, 'binding.phs', visible=('main.phs',))
                assert generated != before, label
            if label == 'two-binder body edit':
                check_route_change(actual, 'generic_calls.phs', visible=('main.phs',))
                assert generated != before, label
            if label == 'one type pair loses its last caller':
                definitions = re.compile(rb'^\w+ (fn_\w*make_binding\w*)\(', re.MULTILINE)
                previous = next(value for path, value in before.items() if path.name == 'generic_calls.cpp')
                current = next(value for path, value in generated.items() if path.name == 'generic_calls.cpp')
                old_instances, new_instances = set(definitions.findall(previous)), set(definitions.findall(current))
                if unified:
                    assert not old_instances and not new_instances
                    shared = re.compile(rb'void scpp_g_make_binding\([^)]*\) {')
                    assert len(shared.findall(previous)) == len(shared.findall(current)) == 1
                else:
                    assert new_instances < old_instances and len(old_instances - new_instances) == 1, (old_instances, new_instances)
            if label == 'generic callback target body edit':
                assert any(path.endswith('/callback_targets.phs') for path in actual['emitted_sources']), actual
                assert generated != before, label
            if label == 'two-parameter fields changed':
                emitted = next(value for path, value in generated.items() if path.name == 'main.cpp')
                updated_layouts = emitted.count(b' f_source_id;')
                assert updated_layouts == 6, updated_layouts
                assert any(path.endswith('/selection.phs') for path in actual['emitted_sources']), actual
            if label == 'layout extended':
                emitted = next(value for path, value in generated.items() if path.name == 'main.cpp')
                # The caller materializes the enum, string, float, and optional record layouts.
                updated_layouts = emitted.count(b' f_source_id;')
                assert updated_layouts == 4, updated_layouts
                assert any(path.endswith('/selection.phs') for path in actual['emitted_sources']), actual
                assert any(path.endswith('/main.phs') for path in actual['emitted_sources']), actual
                assert any(path.endswith('/inferred_caller.phs') for path in actual['emitted_sources']), actual
    finally:
        resident.stdin.close()
        resident.wait()


def verify_recursive_rejection(work, php, records):
    source = work / 'recursive.phs'
    if records:
        program = '''
data struct Located<T> where T: Copyable {
    public T $value;

    public function grow<U>(U $value): void where U: Element {
        $items vector<U> = [$value];
        $this->grow<vector<U>>($items);
    }
}
$item Located<int> = {value: 42};
$item->grow<int>(42);
'''
        error = 'Recursive generic method calls cannot change the specialization'
    else:
        program = '''
function grow<T>(const vector<T> &$items): T where T: Element {
    $nested vector<vector<T>> = [$items];
    return grow($nested)[0];
}
$numbers vector<int> = [2, 42];
echo grow($numbers);
'''
        error = 'Recursive generic calls cannot change the type argument'
    source.write_text(program)
    run = subprocess.run([php, 'compiler/tools/lowered_ir.php', 'dump', source, work / 'recursive'],
                         cwd=ROOT, capture_output=True, text=True, timeout=5,
                         env={**os.environ, 'XDEBUG_MODE': 'off'})
    assert run.returncode != 0 and error in run.stderr, run


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('mode', choices=('cpp', 'llvm', 'incremental'))
    parser.add_argument('--records', action='store_true')
    parser.add_argument('--quick', action='store_true')
    parser.add_argument('--php', default='php')
    parser.add_argument('--clang', default='clang++-18')
    parser.add_argument('--archive', type=Path, default=ROOT / 'build/clang/libscpp_runtime.a')
    options = parser.parse_args()
    with TemporaryDirectory(prefix='scpp-authored-generics-') as name:
        work = Path(name)
        app = work / 'input'
        fixture = 'authored_generic_records' if options.records else 'authored_generics'
        shutil.copytree(FIXTURES / fixture, app)
        (app / 'module.json').write_text('{"entry":"main.phs"}')
        if options.mode == 'incremental':
            if options.records:
                verify_record_retained(work, app, options.php, options.quick)
            else:
                verify_retained(work, app, options.php)
            verify_recursive_rejection(work, options.php, options.records)
        else:
            expected = (b'4:9:identifier|4:9:expected identifier|10:11:identifier|12:14:from the vector|20|12:14:updated:from the vector|10:11:identifier|10:11:from token|12:14:from message|10:11:identifier|15:17:identifier|19:21:expected a token|kind|end|22:24:same|payload|10:11:inferred|10:11:forwarded|identifier:enum|identifier:forwarded value|42:enum|float|0:-1|float-field|0|identifier:42|7:42|42:identifier|key|applied|borrowed|4|8|4:8:2' if options.records
                        else b'41|same|73|two|0|1|missing|1|distinct|0|01')
            verify_native(work, app, options.mode, options.php, options.clang, options.archive, expected)
