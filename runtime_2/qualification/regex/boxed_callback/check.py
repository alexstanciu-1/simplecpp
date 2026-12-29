"""Qualify boxed PHP callback capture rows through the detached packed-history archive."""

import importlib.util
from pathlib import Path
import shutil
import sys

HERE = Path(__file__).parent
spec = importlib.util.spec_from_file_location('regex_boxed_match_check', HERE.parent / 'boxed_match/check.py')
single = importlib.util.module_from_spec(spec)
spec.loader.exec_module(single)
check = single.check


def setup(work, name, source):
    directory = work / name
    directory.mkdir()
    (directory / 'module.json').write_bytes((HERE / 'module.json').read_bytes())
    (directory / 'main.phs').write_bytes(source.read_bytes())
    return directory


def verify(stage, prior, stock, work, oracle, all_oracle):
    work.mkdir(parents=True)
    package, pin, metadata = single.package(stage)
    prior_package, prior_pin, prior_metadata = single.package(prior)
    _, stock_pin, stock_metadata = single.package(stock)
    for field in ('value_abis', 'target', 'records', 'services'):
        assert metadata[field] == prior_metadata[field], field
    assert metadata['value_abis'] != stock_metadata['value_abis']
    assert len(metadata['functions']) == 267 and len(prior_metadata['functions']) == 263

    subjects = {
        'regex\\callback_boxed_scalar': 'string',
        'regex\\callback_boxed_vector': 'vector<string>',
        'regex\\callback_boxed_int_keys': 'hash<string,int64>',
        'regex\\callback_boxed_string_keys': 'hash<string,string>',
    }
    assert {name: row for name, row in metadata['functions'].items() if name not in subjects} == prior_metadata['functions']
    exports = []
    for name, subject in subjects.items():
        row = metadata['functions'][name]
        assert row['result'] == f'result_or_false<{subject}>' and row['abi'] == 'ordinary-v2'
        assert row['parameters'] == [
            {'name': 'pattern', 'mode': 'readonly_reference', 'type': 'string'},
            {'name': 'callback', 'mode': 'readonly_reference', 'type': 'function<string(mixed)>'},
            {'name': 'subject', 'mode': 'readonly_reference', 'type': subject},
            {'name': 'limit', 'mode': 'value', 'type': 'int64'},
            {'name': 'count', 'mode': 'reference', 'type': 'int64'},
            {'name': 'flags', 'mode': 'value', 'type': 'int64'},
        ]
        exports.append(row['symbol'])

    source = setup(work, 'boxed_callbacks', HERE / 'main.phs')
    failure = setup(work, 'flags_failure', HERE / 'flags_failure.phs')
    expected = check.invoke(oracle)
    assert expected.returncode == 0 and not expected.stderr and expected.stdout, expected
    with check.replaced(stage / 'regex/callback_boxed.phs', b'# Detached archive'):
        for profile in ('debug', 'release'):
            single.build_boxed(stage, source, profile, pin, exports, expected.stdout)
            flags = ['--release'] if profile == 'release' else []
            built = check.invoke(stage / 'scpp', 'build', failure, *flags)
            assert built.returncode == 0, built.stderr
            result = check.invoke(Path(built.stdout.decode().strip()))
            assert (result.returncode, result.stdout, result.stderr) == (
                1, b'prior' * 20 + b':77', b'unsupported regex callback capture flags\n',
            ), result

    previous_app = setup(work, 'boxed_match_all', HERE.parent / 'boxed_all/main.phs')
    previous_result = check.invoke(all_oracle)
    assert previous_result.returncode == 0 and not previous_result.stderr
    previous_exports = [prior_metadata['functions'][name]['symbol'] for name in (
        'regex\\preg_all_boxed', 'regex\\preg_all_boxed_flags', 'regex\\preg_all_boxed_from',
        'regex\\preg_all_without_output',
    )]
    previous_stamp = (prior_package / 'module.json').read_bytes()
    previous_generation = package / prior_pin
    missing = setup(work, 'missing_boxed_callback', HERE / 'main.phs')
    (missing / 'main.phs').write_text('preg_replace_callback("/a/", fn($row) => (string)$row[0], "a");')
    shutil.copytree(prior_package / prior_pin, previous_generation)
    try:
        with check.replaced(package / 'module.json', previous_stamp):
            for profile in ('debug', 'release'):
                single.build_boxed(stage, previous_app, profile, prior_pin, previous_exports,
                                   previous_result.stdout)
            rejected = check.invoke(stage / 'scpp', 'build', missing)
            assert rejected.returncode == 1 and b'Mixed regex callback rows are unavailable' in rejected.stderr, rejected
    finally:
        shutil.rmtree(previous_generation)
    single.build_boxed(stage, source, 'debug', pin, exports, expected.stdout)

    typed = setup(work, 'typed', HERE.parent / 'preg_callback_nullable_offset.phs')
    for compatible, compatible_pin in ((stage, pin), (prior, prior_pin), (stock, stock_pin)):
        for profile in ('debug', 'release'):
            check.build(compatible, typed, profile, compatible_pin, [])
    unavailable = check.invoke(stock / 'scpp', 'build', source)
    assert unavailable.returncode == 1 and b'Unknown or unsupported parameter type: mixed' in unavailable.stderr, unavailable


if __name__ == '__main__':
    verify(*(Path(argument).resolve() for argument in sys.argv[1:]))
    print('Packed-history boxed preg_replace_callback passed in Debug and Release')
