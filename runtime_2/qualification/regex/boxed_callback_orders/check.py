"""Qualify ordered boxed callbacks through the detached packed-history archive."""

import importlib.util
from pathlib import Path
import shutil
import sys

HERE = Path(__file__).parent
spec = importlib.util.spec_from_file_location('regex_boxed_callback_check', HERE.parent / 'boxed_callback/check.py')
callback = importlib.util.module_from_spec(spec)
spec.loader.exec_module(callback)
single = callback.single
check = callback.check


def setup(work, name, source):
    directory = work / name
    directory.mkdir()
    (directory / 'module.json').write_bytes((HERE / 'module.json').read_bytes())
    (directory / 'main.phs').write_bytes(source.read_bytes())
    return directory


def verify(stage, prior, stock, work, oracle, callback_oracle):
    work.mkdir(parents=True)
    package, pin, metadata = single.package(stage)
    prior_package, prior_pin, prior_metadata = single.package(prior)
    _, stock_pin, stock_metadata = single.package(stock)
    for field in ('value_abis', 'target', 'records', 'services'):
        assert metadata[field] == prior_metadata[field], field
    assert metadata['value_abis'] != stock_metadata['value_abis']

    subjects = {
        'scalar': 'string',
        'vector': 'vector<string>',
        'int_keys': 'hash<string,int64>',
        'string_keys': 'hash<string,string>',
    }
    parameters = [
        {'name': 'pattern', 'mode': 'readonly_reference', 'type': 'vector<string>'},
        {'name': 'callback', 'mode': 'readonly_reference', 'type': 'function<string(mixed)>'},
    ]
    tables = [
        {'name': 'pattern', 'mode': 'readonly_reference', 'type': 'hash<function<string(mixed)>,string>'},
    ]
    exports = []
    roles = set()
    for family, subject in subjects.items():
        tail = [
            {'name': 'subject', 'mode': 'readonly_reference', 'type': subject},
            {'name': 'limit', 'mode': 'value', 'type': 'int64'},
            {'name': 'count', 'mode': 'reference', 'type': 'int64'},
            {'name': 'flags', 'mode': 'value', 'type': 'int64'},
        ]
        for kind, prefix in (('rules', parameters), ('table', tables)):
            name = 'regex\\callback_' + kind + '_boxed_' + family
            roles.add(name)
            row = metadata['functions'][name]
            assert row['result'] == f'result_or_false<{subject}>' and row['abi'] == 'ordinary-v2'
            assert row['parameters'] == [*prefix, *tail]
            exports.append(row['symbol'])
    assert {name: row for name, row in metadata['functions'].items() if name not in roles} == prior_metadata['functions']

    source = setup(work, 'boxed_callback_orders', HERE / 'main.phs')
    failure = setup(work, 'flags_failure', HERE / 'flags_failure.phs')
    expected = check.invoke(oracle)
    assert expected.returncode == 0 and not expected.stderr and expected.stdout, expected
    with check.replaced(stage / 'regex/callback_boxed_rules.phs', b'# Detached archive'):
        with check.replaced(stage / 'regex/callback_boxed_table.phs', b'# Detached archive'):
            for profile in ('debug', 'release'):
                single.build_boxed(stage, source, profile, pin, exports, expected.stdout)
                flags = ['--release'] if profile == 'release' else []
                built = check.invoke(stage / 'scpp', 'build', failure, *flags)
                assert built.returncode == 0, built.stderr
                executable = Path(built.stdout.decode().strip())
                for args, diagnostic in (
                    ([], b'capture flags do not match callback row\n'),
                    (['ordered'], b'unsupported regex callback capture flags\n'),
                ):
                    result = check.invoke(executable, *args)
                    assert (result.returncode, result.stdout, result.stderr) == (1, b'prior' * 20 + b':97', diagnostic), result

    previous_app = setup(work, 'single_boxed_callbacks', HERE.parent / 'boxed_callback/main.phs')
    previous_result = check.invoke(callback_oracle)
    assert previous_result.returncode == 0 and not previous_result.stderr
    previous_exports = [prior_metadata['functions']['regex\\callback_boxed_' + family]['symbol'] for family in subjects]
    previous_stamp = (prior_package / 'module.json').read_bytes()
    previous_generation = package / prior_pin
    missing_ordered = setup(work, 'missing_ordered', HERE / 'main.phs')
    (missing_ordered / 'main.phs').write_text(
        '$patterns vector<string> = ["/a/"]; preg_replace_callback($patterns, fn($row) => (string)$row[0], "a");')
    shutil.copytree(prior_package / prior_pin, previous_generation)
    try:
        with check.replaced(package / 'module.json', previous_stamp):
            for profile in ('debug', 'release'):
                single.build_boxed(stage, previous_app, profile, prior_pin, previous_exports, previous_result.stdout)
            rejected = check.invoke(stage / 'scpp', 'build', source)
            assert rejected.returncode == 1 and b'Unsupported typed regex callback table' in rejected.stderr, rejected
            rejected = check.invoke(stage / 'scpp', 'build', missing_ordered)
            assert rejected.returncode == 1 and b'preg_replace_callback requires string, received vector<string>' in rejected.stderr, rejected
    finally:
        shutil.rmtree(previous_generation)
    single.build_boxed(stage, source, 'debug', pin, exports, expected.stdout)

    for operation in ('ordered', 'table'):
        typed = setup(work, 'typed_' + operation, HERE.parent / ('preg_callback_' + operation + '.phs'))
        for compatible, compatible_pin in ((stage, pin), (prior, prior_pin), (stock, stock_pin)):
            for profile in ('debug', 'release'):
                check.build(compatible, typed, profile, compatible_pin, [])


if __name__ == '__main__':
    verify(*(Path(argument).resolve() for argument in sys.argv[1:]))
    print('Packed-history boxed callback order and table passed in Debug and Release')
