"""Verify the explicitly installed Runtime 2 regex roles."""
from contextlib import contextmanager
import hashlib
import json
import os
from pathlib import Path
import re
import subprocess
import sys

HERE = Path(__file__).parent


def invoke(*arguments):
    return subprocess.run(arguments, capture_output=True, timeout=10, env=dict(os.environ, XDEBUG_MODE='off'))


@contextmanager
def replaced(path, contents):
    saved = path.read_bytes()
    path.write_bytes(contents)
    try:
        yield
    finally:
        path.write_bytes(saved)


def check_archives(stage, pin, link_inputs):
    runtime = stage / 'runtime_2'
    expected = verified_archives(runtime / 'regex', pin)
    assert len(expected) == 2, expected
    catalog = json.loads((runtime / 'module.json').read_bytes())
    ambient = set()
    for name in catalog.get('defaults', []):
        assert name == 'fields', name
        root = runtime / catalog['modules'][name]
        selection = json.loads((root / 'module.json').read_bytes())
        ambient.update(verified_archives(root, selection['publication']))
    linked = set(map(Path, link_inputs))
    assert expected <= linked <= expected | ambient, linked


def verified_archives(root, pin):
    generation = root / pin
    interface = (generation / 'interface.json').read_bytes()
    assert hashlib.sha256(interface).hexdigest() == pin
    archives = {generation / (digest + '.a') for digest in json.loads(interface)['archives']}
    for archive in archives:
        assert hashlib.sha256(archive.read_bytes()).hexdigest() == archive.stem
    return archives


def build(stage, app, profile, pin, exports):
    flags = ['--release'] if profile == 'release' else []
    result = invoke(stage / 'scpp', 'build', app, *flags)
    assert result.returncode == 0, result.stderr
    program = Path(result.stdout.decode().strip())
    generated = app / '.scpp' / profile / 'compiler/generated'
    manifest = generated / 'llvm-manifest.json'
    data = json.loads(manifest.read_bytes())
    assert data['format'] == 'scpp-llvm-text-v1', data
    assert not any(data[key] for key in ('support_sources', 'native_sources', 'bindings', 'helper_calls')), data
    check_archives(stage, pin, data['link_inputs'])
    ir = '\n'.join((generated / path).read_text() for path in data['sources'].values())
    for symbol in exports:
        assert '@' + symbol + '(' in ir, symbol
    assert 'pcre2_compile_8' not in ir
    dynamic = invoke('readelf', '-d', program)
    assert dynamic.returncode == 0, dynamic
    assert re.findall(rb'\(NEEDED\).*?\[(.*?)\]', dynamic.stdout) == [b'libc.so.6'], dynamic
    run = invoke(program)
    assert (run.returncode, run.stdout, run.stderr) == (0, b'verified', b''), run
    return manifest, program


def ordered_callback_matrix(table=False, shape_slice=slice(None)):
    """Exercise all selections of the published row shape and ordered subject family."""
    shapes = [
        ('', 'vector<string>', '0'),
        ('named_', 'hash<string,string>', '0'),
        ('nullable_', 'vector<?string>', 'PREG_UNMATCHED_AS_NULL'),
        ('nullable_named_', 'hash<?string,string>', 'PREG_UNMATCHED_AS_NULL'),
        ('offset_', 'vector<regex_offset_capture>', 'PREG_OFFSET_CAPTURE'),
        ('offset_named_', 'hash<regex_offset_capture,string>', 'PREG_OFFSET_CAPTURE'),
        ('nullable_offset_', 'vector<regex_nullable_offset_capture>', 'PREG_OFFSET_CAPTURE | PREG_UNMATCHED_AS_NULL'),
        ('nullable_offset_named_', 'hash<regex_nullable_offset_capture,string>', 'PREG_OFFSET_CAPTURE | PREG_UNMATCHED_AS_NULL'),
    ]
    text = [
        '$patterns vector<string> = ["/(a)/", "/(x)/"];',
        '$v vector<string> = ["a", "y"]; $list vector<string> = [];',
        '$i hash<string,int> = [-3 => "a", 9 => "y"]; $indexed hash<string,int> = [];',
        '$s hash<string,string> = ["z" => "a", "a" => "y"]; $keyed hash<string,string> = [];',
        '$scalar = "prior"; $count = 0;',
    ]
    operations = []
    subjects = [
        ('scalar', '$scalar', '"a"', '$scalar !== "x"'),
        ('vector', '$list', '$v', 'count($list) !== 2 || $list[0] !== "x" || $list[1] !== "y"'),
        ('int_keys', '$indexed', '$i', 'count($indexed) !== 2 || $indexed[-3] !== "x" || $indexed[9] !== "y"'),
        ('string_keys', '$keyed', '$s', 'count($keyed) !== 2 || $keyed["z"] !== "x" || $keyed["a"] !== "y"'),
    ]
    for index, (prefix, row, flags) in enumerate(shapes[shape_slice]):
        render = f'render_{index}'
        text.insert(0, f'function {render}({row} $row): string {{return "x";}}')
        if table:
            text.append(f'$table{index} hash<function<string({row})>,string> = ["/(a)/" => {render}(...), "/(x)/" => {render}(...)];')
        for family, result, subject, wrong in subjects:
            operations.append(('callback_table_' if table else 'callback_rules_') + prefix + family)
            if table:
                text.append(f'take({result}, $ok) = preg_replace_callback_array($table{index}, {subject}, 1, $count, {flags});')
            else:
                text.append(f'take({result}, $ok) = preg_replace_callback($patterns, {render}(...), {subject}, 1, $count, {flags});')
            text.append(f'if (!$ok || $count !== 2 || {wrong}) {{return {len(operations)};}}')
    return ('\n'.join(text) + '\necho "verified"; return 0;\n').encode(), operations


def verify_offset_matches(stage, work, pin, metadata, config, nullable=False):
    role_prefix = 'preg_nullable_offset' if nullable else 'preg_offset'
    capture_type = 'regex_nullable_offset_capture' if nullable else 'regex_offset_capture'
    app = work / role_prefix
    app.mkdir()
    (app / 'module.json').write_text(json.dumps(config))
    (app / 'main.phs').write_bytes((HERE / f'{role_prefix}.phs').read_bytes())

    exports = {}
    for family, shape in (('numbered', f'vector<{capture_type}>'), ('named', f'hash<{capture_type},string>')):
        for suffix in ('', '_flags', '_from'):
            row = metadata['functions']['regex\\' + role_prefix + '_' + family + suffix]
            assert row['result'] == 'result_or_false<int64>' and row['abi'] == 'ordinary-v2', row
            assert row['parameters'][2] == {'name':'matches', 'mode':'reference', 'type':shape}, row
            exports[family + suffix] = row['symbol']

    failure = work / f'{role_prefix}_flags_failure'
    failure.mkdir()
    (failure / 'module.json').write_text(json.dumps(config))
    guard_source = (HERE / 'preg_offset_flags_failure.phs').read_bytes()
    allocation = work / f'{role_prefix}_allocation'
    allocation.mkdir()
    (allocation / 'module.json').write_text(json.dumps(config))
    fault_source = (HERE / 'preg_offset_allocation.phs').read_bytes()
    exact_flags = b'PREG_OFFSET_CAPTURE'
    if nullable:
        exact_flags += b' | PREG_UNMATCHED_AS_NULL'
        guard_source = guard_source.replace(b', PREG_OFFSET_CAPTURE)', b', ' + exact_flags + b')')
        fault_source = fault_source.replace(b'= PREG_OFFSET_CAPTURE;', b'= ' + exact_flags + b';')
        guard_source = guard_source.replace(b'regex_offset_capture', capture_type.encode())
        fault_source = fault_source.replace(b'regex_offset_capture', capture_type.encode())
    (allocation / 'main.phs').write_bytes(fault_source)

    modifier_error = b'capture flags do not match the output type\n'
    failures = [
        (guard_source, modifier_error),
        (guard_source.replace(b', PREG_UNMATCHED_AS_NULL', b''), modifier_error),
        (guard_source.replace(b', PREG_UNMATCHED_AS_NULL)', b', ' + exact_flags + b' | PREG_SET_ORDER)'),
         b'unsupported match flags\n'),
    ]
    if nullable:
        failures.append((guard_source.replace(b', PREG_UNMATCHED_AS_NULL)', b', PREG_OFFSET_CAPTURE)'), modifier_error))

    with replaced(stage / f'regex/{role_prefix}.phs', b'# Detached archive'):
        for profile in ('debug', 'release'):
            build(stage, app, profile, pin, [exports[role] for role in (
                'numbered_flags', 'numbered_from', 'named_flags', 'named_from',
            )])
            flags = ['--release'] if profile == 'release' else []
            for source, error in failures:
                (failure / 'main.phs').write_bytes(source)
                built = invoke(stage / 'scpp', 'build', failure, *flags)
                assert built.returncode == 0, built.stderr
                result = invoke(Path(built.stdout.decode().strip()))
                assert (result.returncode, result.stdout, result.stderr) == (1, b'old@1:3:77', error), result

            built = invoke(stage / 'scpp', 'build', allocation, *flags)
            assert built.returncode == 0, built.stderr
            verify_offset_allocations(allocation, profile, [exports['numbered_flags'], exports['named_flags']])


def verify_all_capture_matches(stage, work, pin, metadata, config, variant):
    role_prefix = 'preg_all_' + variant
    app = work / role_prefix
    app.mkdir()
    (app / 'module.json').write_text(json.dumps(config))
    (app / 'main.phs').write_bytes((HERE / f'{role_prefix}.phs').read_bytes())

    element, source_type, exact_flags, wrong, other = {
        'offset': ('regex_offset_capture', 'regex_offset_capture', b'PREG_OFFSET_CAPTURE',
                   b'PREG_OFFSET_CAPTURE | PREG_UNMATCHED_AS_NULL', b'PREG_UNMATCHED_AS_NULL'),
        'nullable': ('nullable<string>', '?string', b'PREG_UNMATCHED_AS_NULL',
                     b'PREG_OFFSET_CAPTURE | PREG_UNMATCHED_AS_NULL', b'PREG_OFFSET_CAPTURE'),
        'nullable_offset': ('regex_nullable_offset_capture', 'regex_nullable_offset_capture',
                            b'PREG_OFFSET_CAPTURE | PREG_UNMATCHED_AS_NULL',
                            b'PREG_UNMATCHED_AS_NULL', b'PREG_OFFSET_CAPTURE'),
    }[variant]
    with_offsets = variant != 'nullable'
    exports = {}
    for family, shape in (
        ('numbered', f'vector<vector<{element}>>'),
        ('named_rows', f'vector<hash<{element},string>>'),
        ('named_columns', f'hash<vector<{element}>,string>'),
    ):
        for suffix in ('', '_flags', '_from'):
            row = metadata['functions']['regex\\' + role_prefix + '_' + family + suffix]
            assert row['result'] == 'result_or_false<int64>' and row['abi'] == 'ordinary-v2', row
            assert row['parameters'][2] == {'name':'matches', 'mode':'reference', 'type':shape}, row
            exports[family + suffix] = row['symbol']

    failure = work / f'{role_prefix}_flags_failure'
    allocation = work / f'{role_prefix}_allocation'
    for fixture, case in (
        ('preg_all_offset_flags_failure', failure),
        ('preg_all_offset_allocation', allocation),
    ):
        case.mkdir()
        (case / 'module.json').write_text(json.dumps(config))
        source = (HERE / f'{fixture}.phs').read_bytes()
        source = source.replace(b'regex_offset_capture', source_type.encode())
        source = source.replace(b'CaptureMode = PREG_OFFSET_CAPTURE;', b'CaptureMode = ' + exact_flags + b';', 1)
        source = source.replace(b'WrongCaptureMode = PREG_OFFSET_CAPTURE | PREG_UNMATCHED_AS_NULL;',
                                b'WrongCaptureMode = ' + wrong + b';', 1)
        source = source.replace(b'OtherWrongCaptureMode = PREG_UNMATCHED_AS_NULL;',
                                b'OtherWrongCaptureMode = ' + other + b';', 1)
        if not with_offsets:
            source = source.replace(b'(string)$cell->text . "@" . (string)$cell->byte_offset', b'(string)$cell')
        (case / 'main.phs').write_bytes(source)

    with replaced(stage / f'regex/{role_prefix}.phs', b'# Detached archive'):
        for profile in ('debug', 'release'):
            build(stage, app, profile, pin, [exports[role] for role in (
                'numbered_flags', 'numbered_from', 'named_rows_flags', 'named_rows_from',
                'named_columns_flags', 'named_columns_from',
            )])
            flags = ['--release'] if profile == 'release' else []
            built = invoke(stage / 'scpp', 'build', failure, *flags)
            assert built.returncode == 0, built.stderr
            program = Path(built.stdout.decode().strip())
            for count, cells, error in (
                (0, 2, b'capture flags do not match the output type\n'),
                (1, 2, b'capture flags do not match the output type\n'),
                (2, 2, b'unsupported match flags\n'),
                (3, 1, b'capture rows require PREG_SET_ORDER\n'),
                (4, 3, b'capture columns require PREG_PATTERN_ORDER\n'),
                (5, 2, b'capture flags do not match the output type\n'),
            ):
                result = invoke(program, *['arg'] * count)
                prior = f'old{"@1" if with_offsets else ""}:{cells}:77'.encode()
                assert (result.returncode, result.stdout, result.stderr) == (1, prior, error), result

            built = invoke(stage / 'scpp', 'build', allocation, *flags)
            assert built.returncode == 0, built.stderr
            verify_offset_allocations(allocation, profile, [exports[role] for role in (
                'numbered_flags', 'named_rows_flags', 'named_columns_flags',
            )], repeated=True, with_offsets=with_offsets)


def verify_offset_allocations(app, profile, exports, repeated=False, with_offsets=True):
    generated = app / '.scpp' / profile / 'compiler/generated'
    manifest = json.loads((generated / 'llvm-manifest.json').read_bytes())
    # Restrict fault injection to the selected archive call. The finally
    # observation and its own allocations run without injection.
    call = re.compile(r'^  (%[^\n]*? = call [^\n]*? @(' + '|'.join(exports) + r')\([^\n]*\))$', re.MULTILINE)
    inputs = []
    call_count = 0
    for name in manifest['sources'].values():
        text, count = call.subn(r'  call void @scpp_regex_allocation_window(i32 1)\n  \1\n'
                                r'  call void @scpp_regex_allocation_window(i32 0)', (generated / name).read_text())
        if count:
            call_count += count
            instrumented = app / (profile + '-' + name)
            instrumented.write_text(text + '\ndeclare void @scpp_regex_allocation_window(i32)\n')
            inputs.append(instrumented)
        else:
            inputs.append(generated / name)
    assert call_count == (6 if repeated else 4), call_count

    wrap = ['pcre2_match_8', 'pcre2_code_free_8', 'pcre2_match_data_free_8', 'malloc', 'free']
    program = app / (profile + '-instrumented')
    linked = invoke('clang', '-O2' if profile == 'release' else '-O0', '-Wall', '-Wextra', '-Werror',
                    *inputs, HERE / 'preg_offset_allocation.c', *manifest['link_inputs'],
                    *(f'-Wl,--wrap={symbol}' for symbol in wrap), '-o', program)
    assert linked.returncode == 0, linked.stderr

    cases = ((0, 2, 3), (1, 1, 2), (2, 1, 2), (3, 3, 5)) if repeated else ((0, 2, 5), (1, 3, 9))
    environment = dict(os.environ)
    environment.pop('SCPP_REGEX_REPEAT_ALLOCATION', None)
    if repeated:
        environment['SCPP_REGEX_REPEAT_ALLOCATION'] = '1'
    for argument_count, old_cells, new_cells in cases:
        args = ['arg'] * argument_count
        result_count = 2 if repeated else 1
        success = (0, ('é' * 70 + f'{"@0" if with_offsets else ""}:{new_cells}:{result_count}').encode(), b'')
        failed = (1, ('old' * 24 + f'{"@1" if with_offsets else ""}:{old_cells}:77').encode(), b'allocation_failed\n')
        for index in range(1, 129):
            result = subprocess.run([program, *args], capture_output=True, timeout=5,
                                    env=dict(environment, SCPP_REGEX_FAIL_ALLOCATION=str(index)))
            observed = result.returncode, result.stdout, result.stderr
            if observed == success:
                assert index >= 4
                break
            assert observed == failed, (profile, args, index, result)
        else:
            raise AssertionError((profile, args, 'Allocation sweep did not reach success'))


def fixed_order_source(cell_type, nullable, offsets):
    def cell(text, start=-1):
        content = '<null>' if text is None and nullable else '[' + (text or '') + ']'
        return content + (f'@{start}' if offsets else '') + ';'

    absent, a, b, empty = cell(None), cell('a', 1), cell('b', 2), cell('', 3)
    numbered_columns = [a + b, a + absent, absent + b, absent + empty, absent * 2]
    first_named = f'0:{a}x:{a}1:{a}'
    second_named = f'0:{b}x:{b}1:{absent}2:{b}empty:{empty}3:{empty}'
    if nullable:
        first_named += f'2:{absent}empty:{absent}3:{absent}tail:{absent}4:{absent}'
        second_named += f'tail:{absent}4:{absent}'
    alias_order = [('0', 0), ('x', 2), ('1', 1), ('2', 2), ('empty', 3), ('3', 3), ('tail', 4), ('4', 4)]
    unicode = cell('é', 2)
    if offsets:
        text = '$cell->text'
        location = ' . "@" . (string)$cell->byte_offset . ";"'
    else:
        text = '$cell'
        location = ' . ";"'
    present = '"[" . (string)' + text + ' . "]"'
    if nullable:
        present = f'(isset({text}) ? {present} : "<null>")'

    tokens = {
        'CAPTURE_CELL': cell_type,
        'CAPTURE_TEXT': present + location,
        'NUMBERED_FIRST_ROW': json.dumps(a * 2 + (absent * 3 if nullable else '')),
        'NUMBERED_SECOND_ROW': json.dumps(b + absent + b + empty + (absent if nullable else '')),
        'NUMBERED_FIRST_GROUP': json.dumps(numbered_columns[1]),
        'NUMBERED_EMPTY_GROUP': json.dumps(numbered_columns[3]),
        'NUMBERED_TRAILING_GROUP': json.dumps(numbered_columns[4]),
        'NAMED_FIRST_ROW': json.dumps(first_named),
        'NAMED_SECOND_ROW': json.dumps(second_named),
        'NAMED_COLUMNS': json.dumps(''.join(f'{key}:{{{numbered_columns[index]}}};' for key, index in alias_order)),
        'UNICODE_COLUMNS': json.dumps(f'0:{{{unicode}}};point:{{{unicode}}};1:{{{unicode}}};', ensure_ascii=False),
    }
    source = (HERE / 'preg_fixed_order.phs.in').read_text()
    for token, value in tokens.items():
        source = source.replace(token, value)
    return source


def verify_fixed_order_matches(stage, work, pin, metadata, config):
    profiles = (
        ('', 'string', 'string', False, False),
        ('offset_', 'regex_offset_capture', 'regex_offset_capture', False, True),
        ('nullable_', '?string', 'nullable<string>', True, False),
        ('nullable_offset_', 'regex_nullable_offset_capture', 'regex_nullable_offset_capture', True, True),
    )
    with replaced(stage / 'regex/preg_fixed_order.phs', b'# Detached archive'):
        for prefix, cell_type, archive_type, nullable, offsets in profiles:
            app = work / ('preg_fixed_' + (prefix.rstrip('_') or 'plain'))
            app.mkdir()
            (app / 'module.json').write_text(json.dumps(config))
            (app / 'main.phs').write_text(fixed_order_source(cell_type, nullable, offsets))
            exports = []
            for order, shape, keys in (
                ('set', f'vector<vector<{archive_type}>>', 'numbered'),
                ('pattern', f'vector<vector<{archive_type}>>', 'numbered'),
                ('set', f'vector<hash<{archive_type},string>>', 'named'),
                ('pattern', f'hash<vector<{archive_type}>,string>', 'named'),
            ):
                parameters = [
                    {'name': 'pattern', 'mode': 'readonly_reference', 'type': 'string'},
                    {'name': 'subject', 'mode': 'readonly_reference', 'type': 'string'},
                    {'name': 'matches', 'mode': 'reference', 'type': shape},
                ]
                stem = 'regex\\preg_fixed_' + order + '_' + prefix + keys
                for role, expected in ((stem, parameters), (stem + '_from', [*parameters, {
                    'name': 'offset', 'mode': 'value', 'type': 'int64',
                }])):
                    row = metadata['functions'][role]
                    assert row['result'] == 'result_or_false<int64>' and row['abi'] == 'ordinary-v2', row
                    assert row['parameters'] == expected, row
                    exports.append(row['symbol'])
            for profile in ('debug', 'release'):
                build(stage, app, profile, pin, exports)

    for operation in ('preg_without_output', 'preg_all_without_output'):
        verify_match_status(stage, work, pin, metadata, config, operation)


def verify_match_status(stage, work, pin, metadata, config, operation):
    name = 'preg_match_all_status' if operation == 'preg_all_without_output' else 'preg_match_status'
    status = work / name
    status.mkdir()
    (status / 'module.json').write_text(json.dumps(config))
    (status / 'main.phs').write_bytes((HERE / (name + '.phs')).read_bytes())
    row = metadata['functions']['regex\\' + operation]
    assert row['result'] == 'result_or_false<int64>' and row['abi'] == 'ordinary-v2', row
    assert row['parameters'] == [{'name': name, 'mode': 'readonly_reference', 'type': 'string'}
                                 for name in ('pattern', 'subject')], row
    for profile in ('debug', 'release'):
        build(stage, status, profile, pin, [row['symbol']])


def verify(stage, work):
    app = work / 'app'
    app.mkdir(parents=True)
    manifest = app / 'module.json'
    config = {
        'name': 'regex_probe', 'entry': 'main.phs', 'sources': ['main.phs'], 'general_api': True,
        'dependencies': {'runtime': {'modules': ['regex']}},
    }
    manifest.write_text(json.dumps(config))
    main = app / 'main.phs'
    main.write_bytes((HERE / 'scalar.phs').read_bytes())

    def reject(expected):
        run = invoke(stage / 'scpp', 'build', app)
        assert run.returncode == 1 and expected in run.stderr, run

    package = stage / 'runtime_2/regex'
    assert not (package / 'module.json').exists(), 'Expected a stage without the regex provider'
    reject(b'Unknown submodule: runtime::regex')
    published = invoke('php', stage / 'publish_regex.php')
    assert published.returncode == 0, published.stderr
    pin = published.stdout.decode().strip()
    product = package / pin
    metadata = json.loads((product / 'interface.json').read_bytes())
    assert 'regex-pcre2' in metadata['services'], metadata
    assert 'regex-preg-numbered-v1' in metadata['services'], metadata
    assert 'authored-sentinel-vector-string' in metadata['services'], metadata
    assert 'authored-sentinel-hash-string' in metadata['services'], metadata
    assert 'authored-sentinel-vector-string-rows' in metadata['services'], metadata
    assert 'authored-sentinel-vector-named-rows' in metadata['services'], metadata
    assert re.fullmatch('[a-f0-9]{64}', metadata['requires']['collections']), metadata
    selected = invoke('php', HERE / 'collection_selection.php', stage)
    assert selected.returncode == 0, selected.stderr
    assert len(metadata['archives']) == 2
    implementation, engine = [product / f'{digest}.a' for digest in metadata['archives']]
    for path in (implementation, engine):
        assert hashlib.sha256(path.read_bytes()).hexdigest() == path.stem
    imports = invoke('nm', '-u', implementation)
    assert imports.returncode == 0
    for symbol in (b'pcre2_compile_8', b'pcre2_match_8', b'pcre2_match_data_create_from_pattern_8'):
        assert b'U ' + symbol in imports.stdout, symbol
    for symbol in (b'pcre2_pattern_info_8', b'pcre2_config_8', b'pcre2_jit_compile_8'):
        assert b'U ' + symbol in imports.stdout, symbol
    exports = [metadata['functions']['regex\\' + name]['symbol'] for name in ('test', 'find_span')]
    debug, program = build(stage, app, 'debug', pin, exports)
    build(stage, app, 'release', pin, exports)
    prior = debug.read_bytes()

    numbered = work / 'numbered'
    numbered.mkdir()
    (numbered / 'module.json').write_bytes(manifest.read_bytes())
    (numbered / 'main.phs').write_bytes((HERE / 'numbered.phs').read_bytes())
    capture_exports = [metadata['functions']['regex\\' + name]['symbol'] for name in ('numbered', 'numbered_from')]
    build(stage, numbered, 'debug', pin, capture_exports)
    build(stage, numbered, 'release', pin, capture_exports)

    named = work / 'named'
    named.mkdir()
    (named / 'module.json').write_bytes(manifest.read_bytes())
    (named / 'main.phs').write_bytes((HERE / 'named.phs').read_bytes())
    named_exports = []
    for name in ('named', 'named_from'):
        row = metadata['functions']['regex\\' + name]
        assert row['result'] == 'result_or_false<hash<string,string>>' and row['abi'] == 'ordinary-v2', row
        named_exports.append(row['symbol'])
    named_debug, named_program = build(stage, named, 'debug', pin, named_exports)
    build(stage, named, 'release', pin, named_exports)
    prior_named = named_debug.read_bytes()

    repeated = work / 'repeated'
    repeated.mkdir()
    (repeated / 'module.json').write_bytes(manifest.read_bytes())
    (repeated / 'main.phs').write_bytes((HERE / 'repeated.phs').read_bytes())
    repeat_exports = []
    for name in ('repeated', 'repeated_from'):
        row = metadata['functions']['regex\\' + name]
        assert row['result'] == 'result_or_false<vector<vector<string>>>' and row['abi'] == 'ordinary-v2', row
        repeat_exports.append(row['symbol'])
    build(stage, repeated, 'debug', pin, repeat_exports)
    build(stage, repeated, 'release', pin, repeat_exports)

    repeated_named = work / 'repeated_named'
    repeated_named.mkdir()
    (repeated_named / 'module.json').write_bytes(manifest.read_bytes())
    (repeated_named / 'main.phs').write_bytes((HERE / 'repeated_named.phs').read_bytes())
    repeated_named_exports = []
    for name in ('repeated_named', 'repeated_named_from'):
        row = metadata['functions']['regex\\' + name]
        assert row['result'] == 'result_or_false<vector<hash<string,string>>>' and row['abi'] == 'ordinary-v2', row
        repeated_named_exports.append(row['symbol'])
    repeated_named_debug, repeated_named_program = build(stage, repeated_named, 'debug', pin, repeated_named_exports)
    prior_repeated_named = repeated_named_debug.read_bytes()
    build(stage, repeated_named, 'release', pin, repeated_named_exports)

    pattern_order = work / 'pattern_order'
    pattern_order.mkdir()
    (pattern_order / 'module.json').write_bytes(manifest.read_bytes())
    (pattern_order / 'main.phs').write_bytes((HERE / 'pattern_order.phs').read_bytes())
    column_exports = []
    for name in ('pattern_order', 'pattern_order_from'):
        row = metadata['functions']['regex\\' + name]
        assert row['result'] == 'result_or_false<vector<vector<string>>>' and row['abi'] == 'ordinary-v2', row
        column_exports.append(row['symbol'])
    column_debug, column_program = build(stage, pattern_order, 'debug', pin, column_exports)
    prior_columns = column_debug.read_bytes()
    build(stage, pattern_order, 'release', pin, column_exports)

    preg = work / 'preg'
    preg.mkdir()
    preg_config = dict(config, general_api=False)
    (preg / 'module.json').write_text(json.dumps(preg_config))
    (preg / 'main.phs').write_bytes((HERE / 'preg_numbered.phs').read_bytes())
    preg_exports = []
    for name in ('preg_numbered', 'preg_numbered_flags', 'preg_numbered_from'):
        row = metadata['functions']['regex\\' + name]
        assert row['result'] == 'result_or_false<int64>' and row['abi'] == 'ordinary-v2', row
        assert row['parameters'][2] == {'name':'matches', 'mode':'reference', 'type':'vector<string>'}, row
        preg_exports.append(row['symbol'])
    build(stage, preg, 'debug', pin, preg_exports)
    build(stage, preg, 'release', pin, preg_exports)

    preg_all = work / 'preg_all'
    preg_all.mkdir()
    (preg_all / 'module.json').write_text(json.dumps(preg_config))
    (preg_all / 'main.phs').write_bytes((HERE / 'preg_all_numbered.phs').read_bytes())
    preg_all_exports = []
    for name in ('preg_all_numbered', 'preg_all_numbered_flags', 'preg_all_numbered_from'):
        row = metadata['functions']['regex\\' + name]
        assert row['result'] == 'result_or_false<int64>' and row['abi'] == 'ordinary-v2', row
        assert row['parameters'][2] == {'name':'matches', 'mode':'reference', 'type':'vector<vector<string>>'}, row
        preg_all_exports.append(row['symbol'])
    preg_all_debug, preg_all_program = build(stage, preg_all, 'debug', pin, preg_all_exports)
    prior_preg_all = preg_all_debug.read_bytes()
    build(stage, preg_all, 'release', pin, preg_all_exports)

    preg_named = work / 'preg_named'
    preg_named.mkdir()
    (preg_named / 'module.json').write_text(json.dumps(preg_config))
    (preg_named / 'main.phs').write_bytes((HERE / 'preg_named.phs').read_bytes())
    preg_named_exports = []
    for name in ('preg_named', 'preg_named_flags', 'preg_named_from'):
        row = metadata['functions']['regex\\' + name]
        assert row['result'] == 'result_or_false<int64>' and row['abi'] == 'ordinary-v2', row
        assert row['parameters'][2] == {'name':'matches', 'mode':'reference', 'type':'hash<string,string>'}, row
        preg_named_exports.append(row['symbol'])
    preg_named_debug, preg_named_program = build(stage, preg_named, 'debug', pin, preg_named_exports)
    prior_preg_named = preg_named_debug.read_bytes()
    build(stage, preg_named, 'release', pin, preg_named_exports)

    preg_nullable = work / 'preg_nullable'
    preg_nullable.mkdir()
    (preg_nullable / 'module.json').write_text(json.dumps(preg_config))
    (preg_nullable / 'main.phs').write_bytes((HERE / 'preg_nullable.phs').read_bytes())
    nullable_match_exports = []
    for family, shape in (('numbered', 'vector<nullable<string>>'), ('named', 'hash<nullable<string>,string>')):
        for suffix in ('', '_flags', '_from'):
            row = metadata['functions']['regex\\preg_nullable_' + family + suffix]
            assert row['result'] == 'result_or_false<int64>' and row['abi'] == 'ordinary-v2', row
            assert row['parameters'][2] == {'name':'matches', 'mode':'reference', 'type':shape}, row
            if suffix:
                nullable_match_exports.append(row['symbol'])
    with replaced(stage / 'regex/preg_nullable.phs', b'# Detached archive build'):
        for profile in ('debug', 'release'):
            nullable_match_manifest, nullable_match_program = build(stage, preg_nullable, profile, pin, nullable_match_exports)
    nullable_match_prior = nullable_match_manifest.read_bytes()

    verify_offset_matches(stage, work, pin, metadata, preg_config)
    verify_offset_matches(stage, work, pin, metadata, preg_config, nullable=True)
    for variant in ('offset', 'nullable', 'nullable_offset'):
        verify_all_capture_matches(stage, work, pin, metadata, preg_config, variant)
    verify_fixed_order_matches(stage, work, pin, metadata, preg_config)

    preg_rows = work / 'preg_rows'
    preg_rows.mkdir()
    (preg_rows / 'module.json').write_text(json.dumps(preg_config))
    (preg_rows / 'main.phs').write_bytes((HERE / 'preg_named_rows.phs').read_bytes())
    preg_rows_exports = []
    for name in ('preg_all_named_rows', 'preg_all_named_rows_flags', 'preg_all_named_rows_from'):
        row = metadata['functions']['regex\\' + name]
        assert row['result'] == 'result_or_false<int64>' and row['abi'] == 'ordinary-v2', row
        assert row['parameters'][2] == {'name':'matches', 'mode':'reference', 'type':'vector<hash<string,string>>'}, row
        preg_rows_exports.append(row['symbol'])
    preg_rows_debug, preg_rows_program = build(stage, preg_rows, 'debug', pin, preg_rows_exports[1:])
    prior_preg_rows = preg_rows_debug.read_bytes()
    build(stage, preg_rows, 'release', pin, preg_rows_exports[1:])

    preg_columns = work / 'preg_columns'
    preg_columns.mkdir()
    (preg_columns / 'module.json').write_text(json.dumps(preg_config))
    (preg_columns / 'main.phs').write_bytes((HERE / 'preg_named_columns.phs').read_bytes())
    preg_columns_exports = []
    for name in ('preg_all_named_columns', 'preg_all_named_columns_flags', 'preg_all_named_columns_from'):
        row = metadata['functions']['regex\\' + name]
        assert row['result'] == 'result_or_false<int64>' and row['abi'] == 'ordinary-v2', row
        assert row['parameters'][2] == {'name':'matches', 'mode':'reference', 'type':'hash<vector<string>,string>'}, row
        preg_columns_exports.append(row['symbol'])
    preg_columns_debug, preg_columns_program = build(stage, preg_columns, 'debug', pin, preg_columns_exports)
    prior_preg_columns = preg_columns_debug.read_bytes()
    build(stage, preg_columns, 'release', pin, preg_columns_exports)

    utilities_exports = []
    for name in ('quote', 'quote_with_delimiter', 'jit_available'):
        row = metadata['functions']['regex\\' + name]
        assert row['result'] == ('bool' if name == 'jit_available' else 'string'), row
        utilities_exports.append(row['symbol'])
    utility_source = (HERE / 'utilities.phs').read_bytes()
    with replaced(stage / 'regex/utilities.phs', b'# Detached archive build'):
        for name, general, source in (
            ('utilities', True, utility_source),
            ('php_utilities', False, utility_source.replace(b'regex_quote(', b'preg_quote(')
                 .replace(b'regex_jit_available(', b'preg_jit_available(')),
        ):
            utility_app = work / name
            utility_app.mkdir()
            (utility_app / 'module.json').write_text(json.dumps(dict(config, general_api=general)))
            (utility_app / 'main.phs').write_bytes(source)
            build(stage, utility_app, 'debug', pin, utilities_exports)
            build(stage, utility_app, 'release', pin, utilities_exports)

    split_exports = []
    for name in ('split', 'split_limit', 'split_flags'):
        row = metadata['functions']['regex\\' + name]
        assert row['result'] == 'result_or_false<vector<string>>' and row['abi'] == 'ordinary-v2', row
        split_exports.append(row['symbol'])
    split_source = (HERE / 'split.phs').read_bytes()
    split_checks = []
    with replaced(stage / 'regex/split.phs', b'# Detached archive build'):
        for name, general, source in (
            ('split', True, split_source), ('php_split', False, split_source.replace(b'regex_split(', b'preg_split(')),
        ):
            split_app = work / name
            split_app.mkdir()
            (split_app / 'module.json').write_text(json.dumps(dict(config, general_api=general)))
            (split_app / 'main.phs').write_bytes(source)
            split_debug, split_program = build(stage, split_app, 'debug', pin, split_exports)
            split_checks.append((split_app, split_debug, split_program, split_debug.read_bytes()))
            build(stage, split_app, 'release', pin, split_exports)

    offset_result = 'result_or_false<vector<regex_offset_capture>>'
    offset_record = {
        'storage': 'inline-readonly-managed-v1',
        'fields': [['text', 'string'], ['byte_offset', 'int64']],
    }
    nullable_offset_record = {
        'storage': 'inline-readonly-managed-v1',
        'fields': [['text', 'nullable<string>'], ['byte_offset', 'int64']],
    }
    assert metadata['records'] == {
        'regex_offset_capture': offset_record, 'regex_nullable_offset_capture': nullable_offset_record,
    }, metadata
    offset_exports = []
    for name in ('split_offsets', 'split_offsets_limit', 'split_offsets_flags'):
        row = metadata['functions']['regex\\' + name]
        assert row['result'] == offset_result and row['abi'] == 'ordinary-v2', row
        offset_exports.append(row['symbol'])
    offsets = work / 'split_offsets'
    offsets.mkdir()
    (offsets / 'module.json').write_text(json.dumps(preg_config))
    (offsets / 'main.phs').write_bytes((HERE / 'split_offsets.phs').read_bytes())
    with replaced(stage / 'regex/offset_capture.phs', b'# Detached archive declaration'):
        offset_debug, offset_program = build(stage, offsets, 'debug', pin, offset_exports)
        offset_prior = offset_debug.read_bytes()
        build(stage, offsets, 'release', pin, offset_exports)
    split_checks.append((offsets, offset_debug, offset_program, offset_prior))

    assert 'authored-sentinel-hash-int-string' in metadata['services'], metadata
    with replaced(stage / 'regex/grep.phs', b'# Detached archive build'):
        for name, result_type, general in (
            ('grep', 'result_or_false<vector<string>>', True),
            ('preg_grep', 'result_or_false<hash<string,int64>>', False),
        ):
            row = metadata['functions']['regex\\' + name]
            assert row['result'] == result_type and row['abi'] == 'ordinary-v2', row
            grep_app = work / name
            grep_app.mkdir()
            (grep_app / 'module.json').write_text(json.dumps(dict(config, general_api=general)))
            (grep_app / 'main.phs').write_bytes((HERE / f'{name}.phs').read_bytes())
            for profile in ('debug', 'release'):
                build(stage, grep_app, profile, pin, [row['symbol']])

    with replaced(stage / 'regex/filter.phs', b'# Detached archive build'):
        for name, general, roles in (
            ('filter', True, {'filter': 'vector<string>', 'filter_limit': 'vector<string>'}),
            ('preg_filter', False, {
                'filter_indexed': 'hash<string,int64>', 'filter_int_keys': 'hash<string,int64>',
                'filter_string_keys': 'hash<string,string>',
            }),
        ):
            filter_exports = []
            for base, payload in roles.items():
                operations = (base,) if general else (base, base + '_limit', base + '_count')
                for operation in operations:
                    row = metadata['functions']['regex\\' + operation]
                    assert row['result'] == f'result_or_false<{payload}>' and row['abi'] == 'ordinary-v2', row
                    filter_exports.append(row['symbol'])
            filter_app = work / name
            filter_app.mkdir()
            (filter_app / 'module.json').write_text(json.dumps(dict(config, general_api=general)))
            (filter_app / 'main.phs').write_bytes((HERE / f'{name}.phs').read_bytes())
            for profile in ('debug', 'release'):
                build(stage, filter_app, profile, pin, filter_exports)

    with replaced(stage / 'regex/replacement.phs', b'# Detached archive build'):
        for name, general, roles in (
            ('filter_scalar', False, {
                'filter_scalar': 'nullable<string>', 'filter_scalar_limit': 'nullable<string>',
                'filter_scalar_count': 'nullable<string>',
            }),
            ('replace', True, {
                'replace_scalar': 'result_or_false<string>', 'replace_scalar_limit': 'result_or_false<string>',
            }),
            ('preg_replace', False, {
                base + suffix: f'result_or_false<{payload}>'
                for base, payload in (
                    ('replace_scalar', 'string'), ('replace_vector', 'vector<string>'),
                    ('replace_int_keys', 'hash<string,int64>'), ('replace_string_keys', 'hash<string,string>'),
                )
                for suffix in ('', '_limit', '_count')
            }),
        ):
            rewrite_exports = []
            for operation, result_type in roles.items():
                row = metadata['functions']['regex\\' + operation]
                assert row['result'] == result_type and row['abi'] == 'ordinary-v2', row
                rewrite_exports.append(row['symbol'])
            rewrite_app = work / name
            rewrite_app.mkdir()
            (rewrite_app / 'module.json').write_text(json.dumps(dict(config, general_api=general)))
            (rewrite_app / 'main.phs').write_bytes((HERE / f'{name}.phs').read_bytes())
            for profile in ('debug', 'release'):
                build(stage, rewrite_app, profile, pin, rewrite_exports)

        failure_source = (HERE / 'filter_scalar_failure.phs').read_bytes()
        valid_pattern = b'/(*LIMIT_MATCH=100)(a|(?:b+)+$)/'
        for name, source, expected_output, expected_error in (
            ('filter_scalar_engine_error', failure_source, b'prior:1', b'preg_filter: matching failed\n'),
            ('filter_scalar_pattern_error', failure_source.replace(valid_pattern, b'/[/'), b'prior:0',
             b'preg_filter: invalid pattern\n'),
            ('filter_scalar_limit_error', failure_source.replace(valid_pattern, b'/[/').replace(b', -1, $count', b', -2, $count'),
             b'prior:97', b'regex limit must be -1 or nonnegative\n'),
            ('replace_scalar_limit_error', failure_source.replace(valid_pattern, b'/[/')
             .replace(b', -1, $count', b', -2, $count').replace(b'$out = preg_filter(', b'take($out, $ok) = preg_replace(')
             .replace(b'$out ?string', b'$out string').replace(b'isset($out) && (string)$out', b'$out'),
             b'prior:97', b'regex limit must be -1 or nonnegative\n'),
        ):
            failure_app = work / name
            failure_app.mkdir()
            (failure_app / 'module.json').write_text(json.dumps(preg_config))
            (failure_app / 'main.phs').write_bytes(source)
            for failure_flags in ([], ['--release']):
                result = invoke(stage / 'scpp', 'build', failure_app, *failure_flags)
                assert result.returncode == 0, result.stderr
                failure = invoke(Path(result.stdout.decode().strip()))
                assert (failure.returncode, failure.stdout, failure.stderr) == (1, expected_output, expected_error), failure

    rule_exports = []
    for mode in ('filter', 'replace'):
        for family in ('scalar', 'vector', 'int_keys', 'string_keys'):
            for kind in ('literal', 'list'):
                row = metadata['functions'][f'regex\\{mode}_{family}_rule_{kind}']
                assert row['abi'] == 'ordinary-v2' and len(row['parameters']) == 5, row
                rule_exports.append(row['symbol'])
    for family in ('int', 'string'):
        row = metadata['functions'][f'regex\\rule_values_{family}']
        assert row['abi'] == 'ordinary-v2' and row['result'] == 'vector<string>', row
        rule_exports.append(row['symbol'])
    with replaced(stage / 'regex/rules.phs', b'# Detached archive build'):
        rules_app = work / 'ordered_rules'
        rules_app.mkdir()
        (rules_app / 'module.json').write_text(json.dumps(preg_config))
        (rules_app / 'main.phs').write_bytes((HERE / 'ordered_rules.phs').read_bytes())
        for profile in ('debug', 'release'):
            build(stage, rules_app, profile, pin, rule_exports)

        failure_source = (HERE / 'ordered_rules_error.phs').read_bytes()
        valid_pattern = b'/(*LIMIT_MATCH=100)(a|(?:b+)+$)/'
        for name, source, expected_output, expected_error in (
            ('rules_engine_error', failure_source, b'prior:2', b'preg_filter: matching failed\n'),
            ('rules_pattern_error', failure_source.replace(valid_pattern, b'/[/'), b'prior:1',
             b'preg_filter: invalid pattern\n'),
            ('rules_limit_error', failure_source.replace(valid_pattern, b'/[/').replace(b', -1, $count', b', -2, $count'),
             b'prior:97', b'regex limit must be -1 or nonnegative\n'),
        ):
            rule_error = work / name
            rule_error.mkdir()
            (rule_error / 'module.json').write_text(json.dumps(preg_config))
            (rule_error / 'main.phs').write_bytes(source)
            for failure_flags in ([], ['--release']):
                result = invoke(stage / 'scpp', 'build', rule_error, *failure_flags)
                assert result.returncode == 0, result.stderr
                failure = invoke(Path(result.stdout.decode().strip()))
                assert (failure.returncode, failure.stdout, failure.stderr) == (1, expected_output, expected_error), failure

    callback_rows = {}
    for family, result_type in (
        ('scalar', 'result_or_false<string>'), ('vector', 'result_or_false<vector<string>>'),
        ('int_keys', 'result_or_false<hash<string,int64>>'), ('string_keys', 'result_or_false<hash<string,string>>'),
    ):
        row = metadata['functions']['regex\\callback_' + family]
        assert row['abi'] == 'ordinary-v2' and row['result'] == result_type, row
        assert row['parameters'][1] == {
            'name': 'callback', 'mode': 'readonly_reference', 'type': 'function<string(vector<string>)>',
        }, row
        callback_rows[family] = row['symbol']
    named_callback_rows = []
    for family, result_type in (
        ('scalar', 'result_or_false<string>'), ('vector', 'result_or_false<vector<string>>'),
        ('int_keys', 'result_or_false<hash<string,int64>>'), ('string_keys', 'result_or_false<hash<string,string>>'),
    ):
        row = metadata['functions']['regex\\callback_named_' + family]
        assert row['abi'] == 'ordinary-v2' and row['result'] == result_type, row
        assert row['parameters'][1] == {
            'name': 'callback', 'mode': 'readonly_reference', 'type': 'function<string(hash<string,string>)>',
        }, row
        named_callback_rows.append(row['symbol'])
    typed_callback_rows = {}
    for shape, callback_type in (
        ('nullable', 'function<string(vector<nullable<string>>)>'),
        ('nullable_named', 'function<string(hash<nullable<string>,string>)>'),
        ('offset', 'function<string(vector<regex_offset_capture>)>'),
        ('offset_named', 'function<string(hash<regex_offset_capture,string>)>'),
        ('nullable_offset', 'function<string(vector<regex_nullable_offset_capture>)>'),
        ('nullable_offset_named', 'function<string(hash<regex_nullable_offset_capture,string>)>'),
    ):
        typed_callback_rows[shape] = []
        for family, result_type in (
            ('scalar', 'result_or_false<string>'), ('vector', 'result_or_false<vector<string>>'),
            ('int_keys', 'result_or_false<hash<string,int64>>'), ('string_keys', 'result_or_false<hash<string,string>>'),
        ):
            row = metadata['functions'][f'regex\\callback_{shape}_{family}']
            assert row['abi'] == 'ordinary-v2' and row['result'] == result_type, row
            assert row['parameters'][1] == {'name': 'callback', 'mode': 'readonly_reference', 'type': callback_type}, row
            typed_callback_rows[shape].append(row['symbol'])
    with (replaced(stage / 'regex/callbacks.phs', b'# Detached archive build'),
          replaced(stage / 'regex/callback_rules.phs', b'# Detached ordered archive build'),
          replaced(stage / 'regex/callback_table.phs', b'# Detached callback table archive build'),
          replaced(stage / 'regex/offset_capture.phs', b'# Detached archive declaration')):
        for name, general, symbols in (
            ('callback_numbered', True, [callback_rows['scalar']]),
            ('preg_callback_numbered', False, list(callback_rows.values())),
            ('preg_callback_named', False, named_callback_rows),
            ('preg_callback_nullable', False, typed_callback_rows['nullable'] + typed_callback_rows['nullable_named']),
            ('preg_callback_offset', False, typed_callback_rows['offset']),
            ('preg_callback_offset_named', False, typed_callback_rows['offset_named']),
            ('preg_callback_nullable_offset', False, typed_callback_rows['nullable_offset'] + typed_callback_rows['nullable_offset_named']),
        ):
            callback_app = work / name
            callback_app.mkdir()
            (callback_app / 'module.json').write_text(json.dumps(dict(config, general_api=general)))
            (callback_app / 'main.phs').write_bytes((HERE / f'{name}.phs').read_bytes())
            for profile in ('debug', 'release'):
                build(stage, callback_app, profile, pin, symbols)

        ordered_app = work / 'preg_callback_ordered'
        ordered_app.mkdir()
        (ordered_app / 'module.json').write_text(json.dumps(preg_config))
        (ordered_app / 'main.phs').write_bytes((HERE / 'preg_callback_ordered.phs').read_bytes())
        matrix = work / 'preg_callback_ordered_matrix'
        matrix.mkdir()
        (matrix / 'module.json').write_text(json.dumps(preg_config))
        matrix_source, ordered_rows = ordered_callback_matrix()
        (matrix / 'main.phs').write_bytes(matrix_source)
        ordered_exports = []
        for operation in ordered_rows:
            row = metadata['functions']['regex\\' + operation]
            single = metadata['functions']['regex\\' + operation.replace('callback_rules_', 'callback_', 1)]
            assert row['parameters'][0] == {'name': 'pattern', 'mode': 'readonly_reference', 'type': 'vector<string>'}, row
            assert row['parameters'][1:] == single['parameters'][1:] and row['result'] == single['result'], row
            assert row['abi'] == single['abi'] == 'ordinary-v2', row
            ordered_exports.append(row['symbol'])
        for profile in ('debug', 'release'):
            build(stage, ordered_app, profile, pin, [metadata['functions']['regex\\callback_rules_scalar']['symbol']])
            build(stage, matrix, profile, pin, ordered_exports)

        table_app = work / 'preg_callback_table'
        table_app.mkdir()
        (table_app / 'module.json').write_text(json.dumps(preg_config))
        (table_app / 'main.phs').write_bytes((HERE / 'preg_callback_table.phs').read_bytes())
        captured = work / 'preg_callback_captures'
        captured.mkdir()
        (captured / 'module.json').write_text(json.dumps(preg_config))
        (captured / 'main.phs').write_bytes((HERE / 'preg_callback_captures.phs').read_bytes())
        capture_exports = [metadata['functions']['regex\\' + name]['symbol'] for name in (
            'callback_scalar', 'callback_rules_nullable_offset_named_scalar', 'callback_table_vector', 'callback_rules_scalar',
        )]
        for profile in ('debug', 'release'):
            build(stage, captured, profile, pin, capture_exports)

        stored = work / 'preg_callback_stored'
        stored.mkdir()
        (stored / 'module.json').write_text(json.dumps(dict(preg_config, sources=['main.phs', 'factory.phs'])))
        (stored / 'main.phs').write_bytes((HERE / 'preg_callback_stored.phs').read_bytes())
        (stored / 'factory.phs').write_bytes((HERE / 'preg_callback_stored_factory.phs').read_bytes())
        stored_exports = [metadata['functions']['regex\\' + name]['symbol'] for name in (
            'callback_scalar', 'callback_nullable_offset_named_scalar', 'callback_table_scalar', 'callback_table_vector',
        )]
        for profile in ('debug', 'release'):
            build(stage, stored, profile, pin, stored_exports)

        table_scalar = metadata['functions']['regex\\callback_table_scalar']['symbol']
        for profile in ('debug', 'release'):
            build(stage, table_app, profile, pin, [table_scalar])
        for batch in range(4):
            table_matrix = work / f'preg_callback_table_matrix_{batch}'
            table_matrix.mkdir()
            (table_matrix / 'module.json').write_text(json.dumps(preg_config))
            matrix_source, table_rows = ordered_callback_matrix(table=True, shape_slice=slice(batch * 2, batch * 2 + 2))
            (table_matrix / 'main.phs').write_bytes(matrix_source)
            table_exports = []
            for operation in table_rows:
                row = metadata['functions']['regex\\' + operation]
                single = metadata['functions']['regex\\' + operation.replace('callback_table_', 'callback_', 1)]
                expected_type = 'hash<' + single['parameters'][1]['type'] + ',string>'
                assert row['parameters'][0] == {'name': 'pattern', 'mode': 'readonly_reference', 'type': expected_type}, row
                assert row['parameters'][1:] == single['parameters'][2:] and row['result'] == single['result'], row
                assert row['abi'] == single['abi'] == 'ordinary-v2', row
                table_exports.append(row['symbol'])
            for profile in ('debug', 'release'):
                build(stage, table_matrix, profile, pin, table_exports)

        for name, flag, error in (
            ('table_bad_flags', 'PREG_OFFSET_CAPTURE', b'capture flags do not match callback row\n'),
            ('table_bad_limit', '0', b'regex limit must be -1 or nonnegative\n'),
        ):
            case = work / name
            case.mkdir()
            (case / 'module.json').write_text(json.dumps(preg_config))
            (case / 'main.phs').write_text(
                '$table hash<function<string(vector<string>)>,string> = []; $count = 97; $out = "prior";\n'
                f'try {{take($out, $ok) = preg_replace_callback_array($table, "a", -2, $count, {flag});}}\n'
                'finally {echo $out, ":", $count;} return 0;')
            for profile in ([], ['--release']):
                compiled = invoke(stage / 'scpp', 'build', case, *profile)
                assert compiled.returncode == 0, compiled.stderr
                result = invoke(Path(compiled.stdout.decode().strip()))
                assert (result.returncode, result.stdout, result.stderr) == (1, b'prior:97', error), result

        ordered_failure = (HERE / 'callback_numbered_failure.phs').read_bytes().replace(b'"/[/"', b'["x" => "/[/"]')
        for name, source, error in (
            ('ordered_bad_flags', ordered_failure, b'capture flags do not match callback row\n'),
            ('ordered_bad_limit', ordered_failure.replace(b'$count, 256)', b'$count, 0)'), b'regex limit must be -1 or nonnegative\n'),
        ):
            case = work / name
            case.mkdir()
            (case / 'module.json').write_text(json.dumps(preg_config))
            (case / 'main.phs').write_bytes(source)
            for profile in ([], ['--release']):
                compiled = invoke(stage / 'scpp', 'build', case, *profile)
                assert compiled.returncode == 0, compiled.stderr
                result = invoke(Path(compiled.stdout.decode().strip()))
                assert (result.returncode, result.stdout, result.stderr) == (1, b'prior:97', error), result

        nullable_offsets = work / 'preg_callback_nullable_offset'
        nullable_offsets_debug = nullable_offsets / '.scpp/debug/compiler/generated/llvm-manifest.json'
        nullable_offsets_prior = nullable_offsets_debug.read_bytes()
        manifest_ir = json.loads(nullable_offsets_prior)
        ir = '\n'.join((nullable_offsets_debug.parent / source).read_text() for source in manifest_ir['sources'].values())
        assert '%r_regex_nullable_offset_capture = type { [3 x i64], i64 }' in ir
        assert '@physical.r_regex_nullable_offset_capture = private constant %physical {i64 32, i64 8,' in ir
        assert 'ptr @physical.nullable_string' in ir

        callback_source = (HERE / 'callback_numbered_failure.phs').read_bytes()
        nullable_source = callback_source.replace(b'vector<string>', b'vector<?string>')
        offset_source = callback_source.replace(b'vector<string>', b'vector<regex_offset_capture>')
        named_offset_source = callback_source.replace(b'vector<string>', b'hash<regex_offset_capture,string>')
        for shape, payload in [('numbered', b'vector<regex_nullable_offset_capture>'),
                               ('named', b'hash<regex_nullable_offset_capture,string>')]:
            source = callback_source.replace(b'vector<string>', payload)
            for label, flags in [('missing', b''), ('offset_only', b', 256'), ('nullable_only', b', 512'),
                                 ('unknown', b', 769'), ('exact', b', PREG_OFFSET_CAPTURE | PREG_UNMATCHED_AS_NULL')]:
                error = b'regex limit must be -1 or nonnegative\n' if label == 'exact' else b'capture flags do not match callback row\n'
                case = work / f'nullable_offset_{shape}_{label}'
                case.mkdir()
                (case / 'module.json').write_text(json.dumps(preg_config))
                (case / 'main.phs').write_bytes(source.replace(b', 256)', flags + b')'))
                for profile in ([], ['--release']):
                    compiled = invoke(stage / 'scpp', 'build', case, *profile)
                    assert compiled.returncode == 0, compiled.stderr
                    result = invoke(Path(compiled.stdout.decode().strip()))
                    assert (result.returncode, result.stdout, result.stderr) == (1, b'prior:97', error), result

        for name, source, error in (
            ('callback_bad_flags', callback_source, b'capture flags do not match callback row\n'),
            ('offset_callback_wrong_flags', offset_source.replace(b', $count, 256)', b', $count, 768)'),
             b'capture flags do not match callback row\n'),
            ('offset_callback_default_flags', offset_source.replace(b', $count, 256)', b', $count)'),
             b'capture flags do not match callback row\n'),
            ('offset_callback_bad_limit', offset_source.replace(b', $count, 256)', b', $count, PREG_OFFSET_CAPTURE)'),
             b'regex limit must be -1 or nonnegative\n'),
            ('named_offset_callback_unknown_flag', named_offset_source.replace(b', $count, 256)', b', $count, 257)'),
             b'capture flags do not match callback row\n'),
            ('named_offset_callback_nullable_flag', named_offset_source.replace(b', $count, 256)', b', $count, 512)'),
             b'capture flags do not match callback row\n'),
            ('named_offset_callback_combined_flags', named_offset_source.replace(b', $count, 256)', b', $count, 768)'),
             b'capture flags do not match callback row\n'),
            ('named_offset_callback_default_flags', named_offset_source.replace(b', $count, 256)', b', $count)'),
             b'capture flags do not match callback row\n'),
            ('named_offset_callback_bad_limit', named_offset_source.replace(b', $count, 256)', b', $count, PREG_OFFSET_CAPTURE)'),
             b'regex limit must be -1 or nonnegative\n'),
            ('nullable_callback_wrong_flags', nullable_source.replace(b', $count, 256)', b', $count, 768)'),
             b'capture flags do not match callback row\n'),
            ('nullable_callback_default_flags', nullable_source.replace(b', $count, 256)', b', $count)'),
             b'capture flags do not match callback row\n'),
            ('nullable_callback_bad_limit', nullable_source.replace(b', $count, 256)', b', $count, PREG_UNMATCHED_AS_NULL)'),
             b'regex limit must be -1 or nonnegative\n'),
            ('named_callback_bad_flags', callback_source.replace(b'vector<string>', b'hash<string,string>'),
             b'capture flags do not match callback row\n'),
            ('callback_bad_limit', callback_source.replace(b', $count, 256)', b', $count, 0)'),
             b'regex limit must be -1 or nonnegative\n'),
        ):
            callback_error = work / name
            callback_error.mkdir()
            (callback_error / 'module.json').write_text(json.dumps(preg_config))
            (callback_error / 'main.phs').write_bytes(source)
            for failure_flags in ([], ['--release']):
                result = invoke(stage / 'scpp', 'build', callback_error, *failure_flags)
                assert result.returncode == 0, result.stderr
                failure = invoke(Path(result.stdout.decode().strip()))
                assert (failure.returncode, failure.stdout, failure.stderr) == (1, b'prior:97', error), failure

    unqualified = work / 'unqualified_optional_text'
    unqualified.mkdir()
    (unqualified / 'main.phs').write_text('namespace regex; export function filter_scalar(): ?string {return null;}\n')
    for owner in ('unqualified_optional_text', 'runtime-regex'):
        (unqualified / 'module.json').write_text(json.dumps({
            'name': owner, 'kind': 'library', 'sources': ['main.phs'],
        }))
        denied = invoke(stage / 'scpp', 'build', unqualified)
        assert denied.returncode == 1 and b'Unsupported export' in denied.stderr, denied

    (unqualified / 'main.phs').write_text(
        'namespace regex; export function callback_scalar(const string &$pattern, '
        'const function<string(vector<string>)> &$callback): string {return ""; }\n')
    denied = invoke(stage / 'scpp', 'build', unqualified)
    assert denied.returncode == 1 and b'Unsupported export parameter' in denied.stderr, denied

    cell_library = work / 'unqualified_capture_collection'
    cell_library.mkdir()
    (cell_library / 'module.json').write_text(json.dumps({
        'name': 'unqualified_capture_collection', 'kind': 'library', 'sources': ['main.phs'],
        'dependencies': {'runtime': {'modules': ['regex']}},
    }))
    for shape in ('vector<?string>', 'hash<?string,string>', 'hash<regex_offset_capture,string>',
                  'vector<regex_nullable_offset_capture>', 'hash<regex_nullable_offset_capture,string>',
                  'hash<function<string(vector<string>)>,string>'):
        (cell_library / 'main.phs').write_text(f'export function cells(const {shape} &$row): int {{return count($row);}}')
        denied = invoke(stage / 'scpp', 'build', cell_library)
        assert denied.returncode == 1 and b'Unsupported export parameter' in denied.stderr, denied

    for source, error in (
        ('export function reader(const function<string(vector<string>)> &$callback): int {return 1;}',
         b'Unsupported export parameter'),
        ('export function retained(string $suffix): function<string(vector<string>)> {return fn($row) => $suffix;}',
         b'Unsupported export: retained'),
    ):
        (cell_library / 'main.phs').write_text(source)
        denied = invoke(stage / 'scpp', 'build', cell_library)
        assert denied.returncode == 1 and error in denied.stderr, denied

    option_source = (HERE / 'split_option_failure.phs').read_bytes()
    for name, source, error in (
        ('split_bad_limit', option_source, b'regex limit must be -1 or nonnegative\n'),
        ('split_bad_flags', option_source.replace(b'option($trace, 1, -2)', b'option($trace, 1, -1)'),
            b'regex_split offset captures are unsupported\n'),
    ):
        option_app = work / name
        option_app.mkdir()
        (option_app / 'module.json').write_text(json.dumps(preg_config))
        (option_app / 'main.phs').write_bytes(source)
        for option_flags in ([], ['--release']):
            result = invoke(stage / 'scpp', 'build', option_app, *option_flags)
            assert result.returncode == 0, result.stderr
            failure = invoke(Path(result.stdout.decode().strip()))
            assert (failure.returncode, failure.stdout, failure.stderr) == (1, b'prior:12', error), failure

    filter_limit_app = work / 'filter_bad_limit'
    filter_limit_app.mkdir()
    (filter_limit_app / 'module.json').write_text(json.dumps(preg_config))
    (filter_limit_app / 'main.phs').write_bytes((HERE / 'filter_limit_failure.phs').read_bytes())
    for filter_flags in ([], ['--release']):
        result = invoke(stage / 'scpp', 'build', filter_limit_app, *filter_flags)
        assert result.returncode == 0, result.stderr
        failure = invoke(Path(result.stdout.decode().strip()))
        assert (failure.returncode, failure.stdout, failure.stderr) == (
            1, b'prior:97', b'regex limit must be -1 or nonnegative\n'), failure

    plain_flags_error = b'unsupported match flags\n'
    for fixture, output, error in (
        ('preg_flags_failure', b'prior:77:1', plain_flags_error),
        ('preg_all_flags_failure', b'prior:kept:77:1', plain_flags_error),
        ('preg_named_flags_failure', b'held:77:1', plain_flags_error),
        ('preg_named_rows_order_failure', b'value:77:1', b'preg_match_all named rows require PREG_SET_ORDER\n'),
        ('preg_named_rows_default_order', b'value:77', b'preg_match_all named rows require PREG_SET_ORDER\n'),
        ('preg_named_columns_order_failure', b'value:77:1', b'preg_match_all named columns require PREG_PATTERN_ORDER\n'),
    ):
        flags_failure = work / fixture
        flags_failure.mkdir()
        (flags_failure / 'module.json').write_text(json.dumps(preg_config))
        (flags_failure / 'main.phs').write_bytes((HERE / f'{fixture}.phs').read_bytes())
        for profile in ('debug', 'release'):
            flags = ['--release'] if profile == 'release' else []
            result = invoke(stage / 'scpp', 'build', flags_failure, *flags)
            assert result.returncode == 0, result.stderr
            failure = invoke(Path(result.stdout.decode().strip()))
            assert (failure.returncode, failure.stdout, failure.stderr) == (1, output, error), failure
            if fixture == 'preg_named_rows_default_order':
                generated = flags_failure / '.scpp' / profile / 'compiler/generated'
                data = json.loads((generated / 'llvm-manifest.json').read_bytes())
                ir = '\n'.join((generated / path).read_text() for path in data['sources'].values())
                assert '@' + preg_rows_exports[0] + '(' in ir, preg_rows_exports[0]

    nullable_flags_failure = (HERE / 'preg_nullable_flags_failure.phs').read_bytes()
    for fixture, source, output, error, role in (
        ('preg_nullable_modifier_failure', nullable_flags_failure, b'held:77:1',
         b'capture flags do not match the output type\n', 'preg_nullable_named_from'),
        ('preg_nullable_order_failure', nullable_flags_failure.replace(b'PREG_OFFSET_CAPTURE',
         b'PREG_UNMATCHED_AS_NULL | PREG_SET_ORDER'), b'held:77:1', plain_flags_error, 'preg_nullable_named_from'),
        ('preg_nullable_default_failure', nullable_flags_failure.replace(b', invalid_capture_flags($trace), 7', b''),
         b'held:77:0', b'capture flags do not match the output type\n', 'preg_nullable_named'),
    ):
        failure_app = work / fixture
        failure_app.mkdir()
        (failure_app / 'module.json').write_text(json.dumps(preg_config))
        (failure_app / 'main.phs').write_bytes(source)
        for profile in ('debug', 'release'):
            flags = ['--release'] if profile == 'release' else []
            result = invoke(stage / 'scpp', 'build', failure_app, *flags)
            assert result.returncode == 0, result.stderr
            failure = invoke(Path(result.stdout.decode().strip()))
            assert (failure.returncode, failure.stdout, failure.stderr) == (1, output, error), failure
            generated = failure_app / '.scpp' / profile / 'compiler/generated'
            failure_manifest = json.loads((generated / 'llvm-manifest.json').read_bytes())
            ir = '\n'.join((generated / path).read_text() for path in failure_manifest['sources'].values())
            assert '@' + metadata['functions']['regex\\' + role]['symbol'] + '(' in ir

    lookalike = work / 'writable_lookalike'
    lookalike.mkdir()
    (lookalike / 'module.json').write_text(json.dumps({
        'name':'runtime-regex', 'kind':'library', 'sources':['provider.phs'],
    }))
    for name, output in (
        ('preg_numbered', 'vector<string>'),
        ('preg_all_numbered', 'vector<vector<string>>'),
        ('preg_named', 'hash<string,string>'),
        ('preg_all_named_rows', 'vector<hash<string,string>>'),
        ('preg_all_named_columns', 'hash<vector<string>,string>'),
        ('preg_nullable_numbered', 'vector<?string>'),
        ('preg_nullable_named', 'hash<?string,string>'),
    ):
        (lookalike / 'provider.phs').write_text(
            f'namespace regex;\nexport function {name}(const string &$pattern, const string &$subject, '
            f'{output} &$matches): result_or_false<int> {{$matches = []; return 0;}}\n'
        )
        denied = invoke(stage / 'scpp', 'build', lookalike)
        assert denied.returncode == 1 and b'Unsupported export parameter' in denied.stderr, denied

    without_regex = dict(config, dependencies={'runtime': {'modules': ['numeric']}})
    with replaced(manifest, json.dumps(without_regex).encode()):
        reject(b'regex_test')
    with replaced(manifest, json.dumps(dict(config, general_api=False)).encode()):
        reject(b'regex_test')
    with replaced(main, b'$start = 0; $end = 0; regex_pcre2_search("/a/", "a", 1, 0, 0, $start, $end); return 0;\n'):
        reject(b'regex_pcre2_search')
    with replaced(main, b'$status = 0; regex_pcre2_numbered("/a/", "a", 1, 0, 0, $status); return 0;\n'):
        reject(b'regex_pcre2_numbered')
    with replaced(main, b'$status = 0; $bytes = 0; $stride = 0; regex_pcre2_named("/a/", "a", 1, 0, 0, $status, $bytes, $stride); return 0;\n'):
        reject(b'regex_pcre2_named')
    with replaced(main, b'$row result_or_false<hash<int,int>>; return 0;\n'):
        reject(b'Local type requires an initializer')
    with replaced(main, b'$row result_or_false<vector<vector<int>>>; return 0;\n'):
        reject(b'Local type requires an initializer')
    with replaced(main, b'$code = 0; $data = 0; regex_pcre2_repeat_open("/a/", 1, 0, $code, $data); return 0;\n'):
        reject(b'regex_pcre2_repeat_open')
    with replaced(main, b'$row result_or_false<vector<hash<string,int>>>; return 0;\n'):
        reject(b'Unavailable runtime specialization')
    with replaced(main, b'$stride = 0; $status = 0; regex_pcre2_repeat_names(0, $stride, $status); return 0;\n'):
        reject(b'regex_pcre2_repeat_names')
    with replaced(main, b'$captures hash<string,int>; preg_match("/a/", "a", $captures); return 0;\n'):
        reject(b'Reference argument requires exact storage type')
    with replaced(main, b'$captures hash<?string,int>; preg_match("/a/", "a", $captures); return 0;\n'):
        reject(b'Reference argument requires exact storage type')
    with replaced(main, b'$captures hash<vector<regex_nullable_offset_capture>,int>; preg_match_all("/a/", "a", $captures); return 0;\n'):
        reject(b'Reference argument requires exact storage type')
    with replaced(main, b'$captures hash<string,string>; preg_match_named("/a/", "a", $captures); return 0;\n'):
        reject(b'preg_match_named')
    with replaced(main, b'$captures vector<int>; preg_match("/a/", "a", $captures); return 0;\n'):
        reject(b'Reference argument requires exact storage type')
    with replaced(main, b'preg_match("/a/"); return 0;\n'):
        reject(b'Argument count mismatch')
    with replaced(main, b'$rows vector<hash<?string,string>>; preg_match_all_pattern_order("/a/", "a", $rows); return 0;\n'):
        reject(b'Reference argument requires exact storage type')
    with replaced(main, b'$columns hash<vector<?string>,string>; preg_match_all_set_order("/a/", "a", $columns); return 0;\n'):
        reject(b'Reference argument requires exact storage type')
    with replaced(main, b'$rows vector<vector<string>>; preg_fixed_set_numbered("/a/", "a", $rows); return 0;\n'):
        reject(b'preg_fixed_set_numbered')
    with replaced(main, b'$rows vector<hash<?string,string>>; preg_match_all_set_order_nullable_named("/a/", "a", $rows); return 0;\n'):
        reject(b'preg_match_all_set_order_nullable_named')
    with replaced(main, b'$rows vector<vector<string>>; preg_match_all_set_order(pattern: "/a/", subject: "a", matches: $rows, flags: 1); return 0;\n'):
        reject(b'flags')
    with replaced(main, b'$captures vector<hash<string,int>>; preg_match_all("/a/", "a", $captures); return 0;\n'):
        reject(b'Reference argument requires exact storage type')
    with replaced(main, b'$captures hash<string,string>; preg_match_all("/a/", "a", $captures); return 0;\n'):
        reject(b'Reference argument requires exact storage type')
    with replaced(main, b'$captures vector<vector<?int>>; preg_match_all("/a/", "a", $captures); return 0;\n'):
        reject(b'Reference argument requires exact storage type')
    with replaced(main, b'$captures hash<vector<string>,string>; preg_match_all_named_columns("/a/", "a", $captures); return 0;\n'):
        reject(b'preg_match_all_named_columns')
    with replaced(main, b'$captures vector<string>; preg_match_all("/a/", "a", $captures); return 0;\n'):
        reject(b'Reference argument requires exact storage type')
    with replaced(main, b'preg_match_all("/a/"); return 0;\n'):
        reject(b'Argument count mismatch for function: preg_match_all')
    for source, expected in (
        (b'$input hash<string,int>; preg_grep("/a/", $input); return 0;', b'preg_grep'),
        (b'preg_grep("/a/", ["a"]); return 0;', b'preg_grep'),
        (b'regex_pcre2_repeat_test("a", 0, 0); return 0;', b'regex_pcre2_repeat_test'),
        (b'preg_filter("/a/", "b", ["a"]); return 0;', b'preg_filter'),
        (b'$input vector<string>; $rules vector<int>; preg_filter($rules, "b", $input); return 0;', b'preg_filter'),
        (b'$input vector<string>; preg_filter("/a/", "b", $input, 1, 0); return 0;', b'Reference argument'),
        (b'$input vector<string>; preg_filter_indexed("/a/", "b", $input); return 0;', b'preg_filter_indexed'),
        (b'regex_require_filter_pattern(true); return 0;', b'regex_require_filter_pattern'),
        (b'preg_filter(["/a/"], "b", ["a"]); return 0;', b'preg_filter'),
        (b'$rules vector<string>; preg_replace("/a/", $rules, "a"); return 0;', b'A replacement collection requires a pattern collection'),
        (b'preg_replace("/a/", "b", "a", 1, 0); return 0;', b'Reference argument'),
        (b'preg_replace_scalar("/a/", "b", "a"); return 0;', b'preg_replace_scalar'),
        (b'$rules vector<string>; $count = 0; filter_scalar_rule_literal($rules, "b", "a", -1, $count); return 0;',
         b'filter_scalar_rule_literal'),
        (b'$rules hash<string,int>; rule_values_int($rules, -1, -1); return 0;', b'rule_values_int'),
        (b'preg_replace_callback("/a/", fn($row) => "x", "a"); return 0;', b'Mixed regex callback rows are unavailable'),
        (b'$row function<string(hash<regex_offset_capture,int>)>; return 0;',
         b'Unsupported callback signature component'),
        (b'$row function<string(hash<regex_nullable_offset_capture,int>)>; return 0;',
         b'Unsupported callback signature component'),
        (b'regex_replace_callback("/a/", fn(hash<string,string> $row) => "x", "a"); return 0;', b'callback'),
        (b'$patterns vector<int> = [1]; preg_replace_callback($patterns, fn(vector<string> $row) => "x", "a"); return 0;',
         b'preg_replace_callback'),
        (b'preg_replace_callback("/a/", fn(vector<string> $row) => "x", "a", -1, 0); return 0;', b'Reference argument'),
        (b'$suffix = "x"; $saved function<string(int)> = fn($n) => $suffix; return 0;',
         b'Unavailable runtime service: closures'),
        (b'$suffix = "x"; $saved function<string(vector<string>)> = function($row) use (&$suffix) {return $suffix;}; return 0;',
         b'Owned callable cannot erase a borrowed environment'),
        (b'function saved():function<string(vector<string>)> {$suffix = "x"; return function($row) use (&$suffix) {return $suffix;};} return 0;',
         b'Owned callable cannot erase a borrowed environment'),
        (b'$extra float = 2.5; preg_replace_callback("/a/", fn(vector<string> $row): string => (string)$extra, "a"); return 0;',
         b'Unavailable runtime service: closures'),
        (b'$suffix = "x"; preg_replace_callback("/a/", function(vector<string> $row) use (&$suffix): string {return $suffix;}, "a"); return 0;',
         b'preg_replace_callback requires function'),
        (b'preg_replace_callback_array(["/a/" => fn($row) => "x"], "a"); return 0;', b'Unsupported typed regex callback table'),
        (b'function signed(int $value):int { return $value; } '
         b'$table hash<function<int(int)>,string> = ["/a/" => signed(...)]; '
         b'preg_replace_callback_array($table, "a"); return 0;', b'Unsupported typed regex callback table'),
        (b'$table hash<function<string(vector<string>)>,int>; return 0;', b'Unsupported typed regex callback table'),
        (b'regex_require_callback_flags(true); return 0;', b'regex_require_callback_flags'),
    ):
        with replaced(main, source):
            reject(expected)
    with replaced(main, b'regex_pcre2_repeat_capture_count(0); return 0;\n'):
        reject(b'regex_pcre2_repeat_capture_count')
    with replaced(main, b'$order = PREG_SET_ORDER; return $order;\n'):
        with replaced(manifest, json.dumps(without_regex).encode()):
            reject(b'PREG_SET_ORDER')
    with replaced(main, b'regex_require_plain_match_flags(true); return 0;\n'):
        reject(b'regex_require_plain_match_flags')
    with replaced(main, b'regex_pcre2_jit_available(); return 0;\n'):
        reject(b'regex_pcre2_jit_available')
    with replaced(main, b'regex_require_limit(true); return 0;\n'):
        reject(b'regex_require_limit')
    with replaced(main, b'regex_split_offsets("/,/", "a,b"); return 0;\n'):
        reject(b'regex_split_offsets')
    with replaced(main, b'$forged regex_offset_capture = ["text" => "x", "byte_offset" => 0]; return 0;\n'):
        reject(b'Archived field projection requires a provider value')
    with replaced(manifest, json.dumps(without_regex).encode()):
        with replaced(main, b'data struct regex_offset_capture {public readonly string $text; public readonly int $byte_offset;}\n'
                            b'function fake(): result_or_false<vector<regex_offset_capture>> {return false_sentinel;} return 0;\n'):
            reject(b'Unavailable runtime specialization')
    with replaced(manifest, json.dumps(without_regex).encode()):
        with replaced(main, b'$renderer function<string(hash<string,string>)> = fn($row) => $row["x"]; '
                            b'preg_replace_callback("/(?<x>a)/", $renderer, "a"); return 0;'):
            reject(b'preg_replace_callback')
        with replaced(main, b'$table hash<function<string(hash<string,string>)>,string>; return 0;'):
            reject(b'Type does not accept arguments: function')
    with replaced(main, b'$renderer function<int(hash<string,string>)> = fn($row) => count($row); '
                        b'preg_replace_callback("/(?<x>a)/", $renderer, "a"); return 0;'):
        reject(b'preg_replace_callback requires function')
    with replaced(main, b'$renderer function<string(vector<?string>)>; return 0;'):
        with replaced(manifest, json.dumps(without_regex).encode()):
            reject(b'Unsupported callback signature component')
    with replaced(main, b'$flags = PREG_OFFSET_CAPTURE; return 0;'):
        with replaced(manifest, json.dumps(without_regex).encode()):
            reject(b'PREG_OFFSET_CAPTURE')
    with replaced(main, b'$flags = PREG_UNMATCHED_AS_NULL; return 0;'):
        with replaced(manifest, json.dumps(without_regex).encode()):
            reject(b'PREG_UNMATCHED_AS_NULL')
    with replaced(main, b'preg_split("/,/", "a,b"); return 0;\n'):
        with replaced(manifest, json.dumps(without_regex).encode()):
            reject(b'preg_split')
    with replaced(main, b'regex_quote("a"); return 0;\n'):
        with replaced(manifest, json.dumps(dict(config, general_api=False)).encode()):
            reject(b'regex_quote')
    with replaced(main, b'preg_quote("a"); return 0;\n'):
        with replaced(manifest, json.dumps(without_regex).encode()):
            reject(b'preg_quote')
    with replaced(main, b'$captures vector<string>; preg_match("/a/", "a", $captures); return 0;\n'):
        with replaced(manifest, json.dumps(without_regex).encode()):
            reject(b'preg_match')
    capture_facts = stage / 'compiler/metadata/regex_pcre2_captures.json'
    package_stamp = (package / 'module.json').read_bytes()
    incompatible = dict(json.loads(capture_facts.read_bytes()), offset_bytes=4)
    with replaced(capture_facts, json.dumps(incompatible).encode()):
        refused = invoke('php', stage / 'publish_regex.php')
        assert refused.returncode == 1 and b'Incompatible Runtime 2 PCRE2 capture facts' in refused.stderr, refused
        assert (package / 'module.json').read_bytes() == package_stamp
    name_facts = stage / 'compiler/metadata/regex_pcre2_names.json'
    incompatible = dict(json.loads(name_facts.read_bytes()), group_bytes=4)
    with replaced(name_facts, json.dumps(incompatible).encode()):
        refused = invoke('php', stage / 'publish_regex.php')
        assert refused.returncode == 1 and b'Incompatible Runtime 2 PCRE2 name table facts' in refused.stderr, refused
        assert (package / 'module.json').read_bytes() == package_stamp

    repeat_facts = stage / 'compiler/metadata/regex_pcre2_repeat.json'
    for field, value in (('not_empty_at_start', 1), ('capture_count', 19)):
        incompatible = dict(json.loads(repeat_facts.read_bytes()), **{field:value})
        with replaced(repeat_facts, json.dumps(incompatible).encode()):
            refused = invoke('php', stage / 'publish_regex.php')
            assert refused.returncode == 1 and b'Incompatible Runtime 2 PCRE2 repeated match facts' in refused.stderr, refused
            assert (package / 'module.json').read_bytes() == package_stamp

    jit_facts = stage / 'compiler/metadata/regex_pcre2_jit.json'
    incompatible = dict(json.loads(jit_facts.read_bytes()), config_jit=2)
    with replaced(jit_facts, json.dumps(incompatible).encode()):
        refused = invoke('php', stage / 'publish_regex.php')
        assert refused.returncode == 1 and b'Incompatible Runtime 2 PCRE2 JIT facts' in refused.stderr, refused
        assert (package / 'module.json').read_bytes() == package_stamp

    published_interface = product / 'interface.json'
    with replaced(published_interface, published_interface.read_bytes() + b' '):
        rejected = invoke(stage / 'scpp', 'build', offsets)
        assert rejected.returncode == 1 and b'Stale library interface' in rejected.stderr, rejected
        assert offset_debug.read_bytes() == offset_prior
    for fields, error in (
        ([['byte_offset', 'int64'], ['text', 'string']], b'Incompatible Runtime 2 regex offset record'),
        ([['text', 'int64'], ['byte_offset', 'int64']], b'Incompatible Runtime 2 regex offset record'),
        (None, b'Invalid parameter in regex\\callback_offset_int_keys'),
    ):
        records = dict(metadata['records'])
        if fields is None:
            del records['regex_offset_capture']
        else:
            records['regex_offset_capture'] = dict(offset_record, fields=fields)
        malformed = json.dumps(dict(metadata, records=records)).encode()
        malformed_pin = hashlib.sha256(malformed).hexdigest()
        candidate = package / malformed_pin
        candidate.mkdir()
        (candidate / 'interface.json').write_bytes(malformed)
        for artifact in (implementation, engine):
            os.link(artifact, candidate / artifact.name)
        with replaced(package / 'module.json', json.dumps(dict(json.loads(package_stamp), publication=malformed_pin)).encode()):
            rejected = invoke(stage / 'scpp', 'build', offsets)
            assert rejected.returncode == 1 and error in rejected.stderr, rejected
            assert offset_debug.read_bytes() == offset_prior

    for fields, error in (
        ([['text', 'string'], ['byte_offset', 'int64']], b'Incompatible Runtime 2 regex offset record'),
        ([['byte_offset', 'int64'], ['text', 'nullable<string>']], b'Incompatible Runtime 2 regex offset record'),
        (None, b'Invalid parameter in regex\\callback_nullable_offset_int_keys'),
    ):
        records = dict(metadata['records'])
        if fields is None:
            del records['regex_nullable_offset_capture']
        else:
            records['regex_nullable_offset_capture'] = dict(nullable_offset_record, fields=fields)
        corrupt = json.dumps(dict(metadata, records=records)).encode()
        corrupt_pin = hashlib.sha256(corrupt).hexdigest()
        candidate = package / corrupt_pin
        candidate.mkdir()
        (candidate / 'interface.json').write_bytes(corrupt)
        for artifact in (implementation, engine):
            os.link(artifact, candidate / artifact.name)
        with replaced(package / 'module.json', json.dumps(dict(json.loads(package_stamp), publication=corrupt_pin)).encode()):
            rejected = invoke(stage / 'scpp', 'build', nullable_offsets)
            assert rejected.returncode == 1 and error in rejected.stderr, rejected
            assert nullable_offsets_debug.read_bytes() == nullable_offsets_prior

    table_debug = table_app / '.scpp/debug/compiler/generated/llvm-manifest.json'
    table_prior = table_debug.read_bytes()
    functions = dict(metadata['functions'])
    operation = 'regex\\callback_table_scalar'
    table_row = functions[operation]
    first = dict(table_row['parameters'][0], type='hash<function<string(hash<string,string>)>,string>')
    functions[operation] = dict(table_row, parameters=[first, *table_row['parameters'][1:]])
    wrong_table = json.dumps(dict(metadata, functions=functions)).encode()
    wrong_table_pin = hashlib.sha256(wrong_table).hexdigest()
    candidate = package / wrong_table_pin
    candidate.mkdir()
    (candidate / 'interface.json').write_bytes(wrong_table)
    for artifact in (implementation, engine):
        os.link(artifact, candidate / artifact.name)
    with replaced(package / 'module.json', json.dumps(dict(json.loads(package_stamp), publication=wrong_table_pin)).encode()):
        rejected = invoke(stage / 'scpp', 'build', table_app)
        assert rejected.returncode == 1 and b'Invalid parameter in regex\\callback_table_scalar' in rejected.stderr, rejected
        assert table_debug.read_bytes() == table_prior

    functions = dict(metadata['functions'])
    operation = 'regex\\preg_nullable_named_from'
    nullable_slot = functions[operation]
    parameters = list(nullable_slot['parameters'])
    parameters[2] = dict(parameters[2], type='hash<string,string>')
    functions[operation] = dict(nullable_slot, parameters=parameters)
    wrong_slot = json.dumps(dict(metadata, functions=functions)).encode()
    wrong_slot_pin = hashlib.sha256(wrong_slot).hexdigest()
    candidate = package / wrong_slot_pin
    candidate.mkdir()
    (candidate / 'interface.json').write_bytes(wrong_slot)
    for artifact in (implementation, engine):
        os.link(artifact, candidate / artifact.name)
    with replaced(package / 'module.json', json.dumps(dict(json.loads(package_stamp), publication=wrong_slot_pin)).encode()):
        rejected = invoke(stage / 'scpp', 'build', preg_nullable, '--release')
        assert rejected.returncode == 1 and b'Invalid parameter in regex\\preg_nullable_named_from' in rejected.stderr, rejected
        assert nullable_match_manifest.read_bytes() == nullable_match_prior
        previous = invoke(nullable_match_program)
        assert (previous.returncode, previous.stdout, previous.stderr) == (0, b'verified', b''), previous

    wrong = dict(metadata, requires={'collections': '0' * 64})
    wrong_interface = json.dumps(wrong).encode()
    wrong_pin = hashlib.sha256(wrong_interface).hexdigest()
    wrong_product = package / wrong_pin
    wrong_product.mkdir()
    (wrong_product / 'interface.json').write_bytes(wrong_interface)
    for artifact in (implementation, engine):
        os.link(artifact, wrong_product / artifact.name)
    with replaced(package / 'module.json', json.dumps(dict(json.loads(package_stamp), publication=wrong_pin)).encode()):
        rejected = invoke(stage / 'scpp', 'build', named)
        assert rejected.returncode == 1 and b'collections' in rejected.stderr, rejected
        assert named_debug.read_bytes() == prior_named
        previous = invoke(named_program)
        assert (previous.returncode, previous.stdout, previous.stderr) == (0, b'verified', b'')
        rejected = invoke(stage / 'scpp', 'build', repeated_named)
        assert rejected.returncode == 1 and b'collections' in rejected.stderr, rejected
        assert repeated_named_debug.read_bytes() == prior_repeated_named
        previous = invoke(repeated_named_program)
        assert (previous.returncode, previous.stdout, previous.stderr) == (0, b'verified', b'')
        rejected = invoke(stage / 'scpp', 'build', pattern_order)
        assert rejected.returncode == 1 and b'collections' in rejected.stderr, rejected
        assert column_debug.read_bytes() == prior_columns
        previous = invoke(column_program)
        assert (previous.returncode, previous.stdout, previous.stderr) == (0, b'verified', b'')
        rejected = invoke(stage / 'scpp', 'build', preg_all)
        assert rejected.returncode == 1 and b'collections' in rejected.stderr, rejected
        assert preg_all_debug.read_bytes() == prior_preg_all
        previous = invoke(preg_all_program)
        assert (previous.returncode, previous.stdout, previous.stderr) == (0, b'verified', b'')
        rejected = invoke(stage / 'scpp', 'build', preg_named)
        assert rejected.returncode == 1 and b'collections' in rejected.stderr, rejected
        assert preg_named_debug.read_bytes() == prior_preg_named
        previous = invoke(preg_named_program)
        assert (previous.returncode, previous.stdout, previous.stderr) == (0, b'verified', b'')
        for case_app, case_debug, case_program, manifest_before in (
            (preg_rows, preg_rows_debug, preg_rows_program, prior_preg_rows),
            (preg_columns, preg_columns_debug, preg_columns_program, prior_preg_columns),
            *split_checks,
        ):
            rejected = invoke(stage / 'scpp', 'build', case_app)
            assert rejected.returncode == 1 and b'collections' in rejected.stderr, rejected
            assert case_debug.read_bytes() == manifest_before
            previous = invoke(case_program)
            assert (previous.returncode, previous.stdout, previous.stderr) == (0, b'verified', b'')
    with replaced(engine, engine.read_bytes() + b' '):
        reject(b'Missing or stale archive for runtime-regex')
        assert debug.read_bytes() == prior
        previous = invoke(program)
        assert (previous.returncode, previous.stdout, previous.stderr) == (0, b'verified', b''), previous
    restored, _ = build(stage, app, 'debug', pin, exports)
    assert json.loads(restored.read_bytes())['artifacts'] == json.loads(prior)['artifacts']
    print('Installed regex roles passed, including archive restoration')


if __name__ == '__main__':
    verify(Path(sys.argv[1]).resolve(), Path(sys.argv[2]).resolve())
