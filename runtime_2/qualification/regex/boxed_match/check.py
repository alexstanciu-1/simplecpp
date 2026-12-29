"""Qualify boxed PHP single-match through the installed packed-history SDK."""

import hashlib
import importlib.util
import json
import os
import re
from pathlib import Path
import shutil
import sys

HERE = Path(__file__).parent
spec = importlib.util.spec_from_file_location('regex_check', HERE.parent / 'check.py')
check = importlib.util.module_from_spec(spec)
spec.loader.exec_module(check)


def package(stage):
    root = stage / 'runtime_2/regex'
    stamp = json.loads((root / 'module.json').read_bytes())
    pin = stamp['publication']
    interface = (root / pin / 'interface.json').read_bytes()
    assert hashlib.sha256(interface).hexdigest() == pin
    return root, pin, json.loads(interface)


def app(work, name, source):
    directory = work / name
    directory.mkdir()
    (directory / 'module.json').write_bytes((HERE / 'module.json').read_bytes())
    (directory / 'main.phs').write_bytes((HERE / source).read_bytes())
    return directory


def verify(stage, prior, stock, work, oracle):
    work.mkdir(parents=True)
    package_root, pin, metadata = package(stage)
    prior_root, prior_pin, prior_metadata = package(prior)
    _, stock_pin, stock_metadata = package(stock)
    assert metadata['value_abis'] == prior_metadata['value_abis'] != stock_metadata['value_abis']
    assert metadata['target'] == prior_metadata['target'] == stock_metadata['target']
    assert metadata['records'] == prior_metadata['records'] == stock_metadata['records']
    assert {'boxed-table-archive-v1', 'storage:mixed'} == set(metadata['services']) - set(prior_metadata['services'])
    variants = [
        ('regex\\preg_boxed', []),
        ('regex\\preg_boxed_flags', [{'name':'flags', 'mode':'value', 'type':'int64'}]),
        ('regex\\preg_boxed_from', [{'name':'flags', 'mode':'value', 'type':'int64'},
                                     {'name':'offset', 'mode':'value', 'type':'int64'}]),
    ]
    assert {key: row for key, row in metadata['functions'].items() if key not in dict(variants)} == prior_metadata['functions']
    assert prior_metadata['functions'] == stock_metadata['functions']
    assert pin != prior_pin and pin != stock_pin
    expected = check.invoke(oracle)
    assert expected.returncode == 0 and not expected.stderr and expected.stdout, expected
    program = app(work, 'boxed', 'main.phs')
    failure = app(work, 'flags_failure', 'flags_failure.phs')

    exports = []
    for role, options in variants:
        row = metadata['functions'][role]
        assert row['result'] == 'result_or_false<int64>' and row['abi'] == 'ordinary-v2', row
        assert row['parameters'] == [
            {'name':'pattern', 'mode':'readonly_reference', 'type':'string'},
            {'name':'subject', 'mode':'readonly_reference', 'type':'string'},
            {'name':'matches', 'mode':'reference', 'type':'mixed'},
            *options,
        ], row
        exports.append(row['symbol'])
    with check.replaced(stage / 'regex/preg_boxed.phs', b'# Detached archive'):
        for profile in ('debug', 'release'):
            build_boxed(stage, program, profile, package_root, pin, exports, expected.stdout)
            flags = ['--release'] if profile == 'release' else []
            built = check.invoke(stage / 'scpp', 'build', failure, *flags)
            assert built.returncode == 0, built.stderr
            result = check.invoke(Path(built.stdout.decode().strip()))
            assert (result.returncode, result.stdout, result.stderr) == (
                1, b'kept' * 24 + b':1:77:1', b'unsupported match flags\n',
            ), result

    # These typed calls use both the previously selected package and the new one.
    fixed = app(work, 'typed', 'main.phs')
    (fixed / 'main.phs').write_text(check.fixed_order_source('regex_offset_capture', False, True))
    for compatible, compatible_pin in ((stage, pin), (prior, prior_pin), (stock, stock_pin)):
        for mode in ('debug', 'release'):
            check.build(compatible, fixed, mode, compatible_pin, [])
    old = check.invoke(prior / 'scpp', 'build', program)
    assert old.returncode == 1 and b'Reference argument requires exact storage type' in old.stderr, old

    # A packed-history package must still describe the boxed output as writable storage.
    functions = dict(metadata['functions'])
    role = variants[-1][0]
    row = functions[role]
    parameters = list(row['parameters'])
    parameters[2] = dict(parameters[2], mode='value')
    functions[role] = dict(row, parameters=parameters)
    corrupt = json.dumps(dict(metadata, functions=functions)).encode()
    corrupt_pin = hashlib.sha256(corrupt).hexdigest()
    corrupt_directory = package_root / corrupt_pin
    corrupt_directory.mkdir()
    try:
        (corrupt_directory / 'interface.json').write_bytes(corrupt)
        for archive in (package_root / pin).glob('*.a'):
            os.link(archive, corrupt_directory / archive.name)
        executable = build_boxed(stage, program, 'debug', package_root, pin, exports, expected.stdout)
        prior_executable = executable.read_bytes()
        manifest_path = program / '.scpp/debug/compiler/generated/llvm-manifest.json'
        prior_manifest = manifest_path.read_bytes()
        stamp = json.loads((package_root / 'module.json').read_bytes())
        with check.replaced(package_root / 'module.json', json.dumps(dict(stamp, publication=corrupt_pin)).encode()):
            rejected = check.invoke(stage / 'scpp', 'build', program)
            assert rejected.returncode == 1 and b'Incompatible Runtime 2 regex exports' in rejected.stderr, rejected
            assert manifest_path.read_bytes() == prior_manifest and executable.read_bytes() == prior_executable
    finally:
        shutil.rmtree(corrupt_directory)
    build_boxed(stage, program, 'debug', package_root, pin, exports, expected.stdout)

    # A packed-history archive cannot supply the boxed ABI in a stock SDK.
    stock_root = stock / 'runtime_2/regex'
    destination = stock_root / pin
    shutil.copytree(package_root / pin, destination)
    try:
        selected = json.dumps({'name':'runtime-regex', 'kind':'archive', 'publication':pin}).encode()
        with check.replaced(stock_root / 'module.json', selected):
            rejected = check.invoke(stock / 'scpp', 'build', fixed)
            assert rejected.returncode == 1 and b'Incompatible canonical value ABI' in rejected.stderr, rejected
    finally:
        shutil.rmtree(destination)
    check.build(stock, fixed, 'debug', stock_pin, [])


def build_boxed(stage, app, profile, root, pin, exports, expected):
    flags = ['--release'] if profile == 'release' else []
    result = check.invoke(stage / 'scpp', 'build', app, *flags)
    assert result.returncode == 0, result.stderr
    program = Path(result.stdout.decode().strip())
    generated = app / '.scpp' / profile / 'compiler/generated'
    manifest = json.loads((generated / 'llvm-manifest.json').read_bytes())
    assert manifest['format'] == 'scpp-llvm-text-v1', manifest
    assert not any(manifest[key] for key in ('support_sources', 'native_sources', 'bindings', 'helper_calls')), manifest
    archives = [Path(path) for path in manifest['link_inputs']]
    assert len(archives) == 2 and all(path.parent == root / pin for path in archives), archives
    ir = '\n'.join((generated / path).read_text() for path in manifest['sources'].values())
    assert all('@' + symbol + '(' in ir for symbol in exports)
    link = check.invoke('readelf', '-d', program)
    assert link.returncode == 0 and re.findall(rb'\(NEEDED\).*?\[(.*?)\]', link.stdout) == [b'libc.so.6'], link
    run = check.invoke(program)
    assert (run.returncode, run.stdout, run.stderr) == (0, expected, b''), run
    return program


if __name__ == '__main__':
    verify(*(Path(argument).resolve() for argument in sys.argv[1:]))
    print('Packed-history boxed preg_match passed, including typed and stock compatibility checks')
