"""Qualify boxed PHP match-all through the detached packed-history archive."""

import importlib.util
import json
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


def verify(stage, prior, stock, work, oracle, single_oracle):
    work.mkdir(parents=True)
    package, pin, metadata = single.package(stage)
    prior_package, prior_pin, prior_metadata = single.package(prior)
    _, stock_pin, stock_metadata = single.package(stock)
    for field in ('value_abis', 'target', 'records', 'services'):
        assert metadata[field] == prior_metadata[field], field
    assert metadata['value_abis'] != stock_metadata['value_abis']
    assert len(metadata['functions']) == 263 and len(prior_metadata['functions']) == 259

    roles = {
        'regex\\preg_all_without_output': 2,
        'regex\\preg_all_boxed': 3,
        'regex\\preg_all_boxed_flags': 4,
        'regex\\preg_all_boxed_from': 5,
    }
    parameters = [
        {'name': 'pattern', 'mode': 'readonly_reference', 'type': 'string'},
        {'name': 'subject', 'mode': 'readonly_reference', 'type': 'string'},
        {'name': 'matches', 'mode': 'reference', 'type': 'mixed'},
        {'name': 'flags', 'mode': 'value', 'type': 'int64'},
        {'name': 'offset', 'mode': 'value', 'type': 'int64'},
    ]
    assert {name: row for name, row in metadata['functions'].items() if name not in roles} == prior_metadata['functions']
    exports = []
    for name, arity in roles.items():
        row = metadata['functions'][name]
        assert row['result'] == 'result_or_false<int64>' and row['abi'] == 'ordinary-v2'
        assert row['parameters'] == parameters[:arity]
        exports.append(row['symbol'])

    program = setup(work, 'boxed_all', HERE / 'main.phs')
    failure = setup(work, 'flags_failure', HERE / 'flags_failure.phs')
    expected = check.invoke(oracle)
    assert expected.returncode == 0 and not expected.stderr and expected.stdout, expected
    with check.replaced(stage / 'regex/preg_all_boxed.phs', b'# Detached archive'):
        for profile in ('debug', 'release'):
            single.build_boxed(stage, program, profile, pin, exports, expected.stdout)
            flags = ['--release'] if profile == 'release' else []
            built = check.invoke(stage / 'scpp', 'build', failure, *flags)
            assert built.returncode == 0, built.stderr
            result = check.invoke(Path(built.stdout.decode().strip()))
            assert (result.returncode, result.stdout, result.stderr) == (
                1, b'kept' * 24 + b':1:77:1', b'unsupported match flags\n',
            ), result

    # Load the exact single-match generation through the new launcher before restoring the candidate.
    previous_app = setup(work, 'boxed_single', HERE.parent / 'boxed_match/main.phs')
    previous_result = check.invoke(single_oracle)
    assert previous_result.returncode == 0 and not previous_result.stderr
    previous_exports = [prior_metadata['functions'][name]['symbol'] for name in (
        'regex\\preg_boxed', 'regex\\preg_boxed_flags', 'regex\\preg_boxed_from',
    )]
    previous_stamp = (prior_package / 'module.json').read_bytes()
    previous_generation = package / prior_pin
    shutil.copytree(prior_package / prior_pin, previous_generation)
    try:
        with check.replaced(package / 'module.json', previous_stamp):
            for profile in ('debug', 'release'):
                single.build_boxed(stage, previous_app, profile, prior_pin, previous_exports,
                                   previous_result.stdout)
            rejected = check.invoke(stage / 'scpp', 'build', program)
            assert rejected.returncode == 1 and b'Reference argument requires exact storage type' in rejected.stderr, rejected
    finally:
        shutil.rmtree(previous_generation)
    single.build_boxed(stage, program, 'debug', pin, exports, expected.stdout)

    fixed = setup(work, 'typed', HERE / 'main.phs')
    (fixed / 'main.phs').write_text(check.fixed_order_source('regex_offset_capture', False, True))
    for compatible, compatible_pin in ((stage, pin), (prior, prior_pin), (stock, stock_pin)):
        for profile in ('debug', 'release'):
            check.build(compatible, fixed, profile, compatible_pin, [])
    rejected = check.invoke(stock / 'scpp', 'build', program)
    assert rejected.returncode == 1 and b'Unknown or unsupported parameter type: mixed' in rejected.stderr, rejected


if __name__ == '__main__':
    verify(*(Path(argument).resolve() for argument in sys.argv[1:]))
    print('Packed-history boxed preg_match_all and exact predecessor passed in Debug and Release')
