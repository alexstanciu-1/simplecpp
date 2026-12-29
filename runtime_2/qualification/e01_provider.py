"""Installed equivalents of the original E01 provider observations."""

from collections import Counter
import hashlib
import json
import os
from pathlib import Path
import re
import shutil
import subprocess

from support_replay import ROOT, VARIANTS, artifact_record, digest, member
from switch_rehearsal import snapshot, tree, tree_identity

COLLECTIONS = 'runtime_2/collections'
SHARED_COLLECTION = r'fn_g\.Q_(?:13_RuntimeVector|11_RuntimeHash)_member_\w+'
LOCAL_BODIES = {'budget': 1, 'documents': 5, 'exceptions': 3, 'callable': 1, 'enums': 1}
OWNER_BYTES = (2048, 2048, 2048, 1024, 2048, 2024, 1032, 128, 144, 2048)
ENV = os.environ | {'XDEBUG_MODE': 'off', 'LC_ALL': 'C'}


def source_pins(sdk, revision):
    pins = {}
    for family in ('vector', 'hash'):
        relative = f'{COLLECTIONS}/{family}.phs'
        contents = subprocess.check_output(['git', '-C', ROOT, 'show', f'{revision}:{relative}'])
        path = member(sdk, relative)
        if path.read_bytes() != contents:
            raise ValueError(f'Installed {family} provider does not match the candidate source')
        pins[family] = digest(path)
    return pins


def code_shape(app, mode, group):
    generated = app / '.scpp' / mode / 'compiler/generated'
    manifest = json.loads((generated / 'llvm-manifest.json').read_bytes())
    units = {source: member(generated, name).read_text() for source, name in manifest['sources'].items()}
    main = units[manifest['entry']]
    calls = Counter(re.findall(rf'\bcall i64 @({SHARED_COLLECTION})\(', main))
    owners = {}
    for source, text in units.items():
        for symbol in re.findall(rf'^define i64 @({SHARED_COLLECTION})\(', text, re.M):
            family = 'vector' if 'RuntimeVector' in symbol else 'hash'
            if symbol in owners or source != f'r2_collections/{family}.phs':
                raise ValueError(f'Unexpected owner for E01 collection body {symbol}: {source}')
            owners[symbol] = source
    if not calls or not calls.keys() <= owners.keys():
        raise ValueError(f'E01 {group} does not call an owned shared collection body')
    concrete = re.findall(r'^define [^\n@]*@(fn_\w+_internal_7_generic_internal_\w+)\(', main, re.M)
    collection_fallbacks = [name for name in concrete if 'RuntimeVector' in name or 'RuntimeHash' in name]
    if collection_fallbacks or (group in LOCAL_BODIES and concrete):
        raise ValueError(f'E01 {group} used a concrete generic fallback: {concrete}')
    body_names = re.findall(r'^define i64 @(fn_g\.[\w.]+)\(', main, re.M)
    if group in LOCAL_BODIES and (len(body_names) != LOCAL_BODIES[group]
                                  or len(set(body_names)) != len(body_names)):
        raise ValueError(f'E01 {group} shared generic body count differs: {body_names}')
    evidence = dict(shared_calls=calls, owned_shared_bodies=owners, local_shared_bodies=body_names)
    if group == 'budget':
        entry = main.split('define i32 @main(', 1)[1].split('\n}', 1)[0]
        sizes = [8 * int(width) for width in re.findall(r'alloca \[(\d+) x i64\]', entry)]
        if Counter(OWNER_BYTES) - Counter(sizes):
            raise ValueError(f'E01 buffer owner widths differ: {sizes}')
        evidence.update(expected_owner_bytes=OWNER_BYTES, observed_alloca_bytes=sizes)
    if group == 'exceptions':
        count = len(re.findall(r'\bcall i64 @fn_g\.first\(', main))
        if count != 3:
            raise ValueError(f'E01 exception buffer first must have three shared call sites: {count}')
        evidence['exception_first_calls'] = count
    return evidence


def provider_recovery(sdk, work, mode, source):
    work.mkdir(parents=True)
    copy = work / 'sdk'
    original = tree(sdk)
    shutil.copytree(sdk, copy, symlinks=True)
    initial = tree_identity(tree(copy))
    app = work / 'app'
    app.mkdir()
    (app / 'main.phs').write_bytes(source.read_bytes())
    (app / 'module.json').write_text(json.dumps(dict(name='app', entry='main.phs', general_api=True, sources=['main.phs'])))
    program = app / 'build' / mode / 'app'

    def build():
        return subprocess.run([copy/'scpp', 'build', *VARIANTS[mode], app], env=ENV, capture_output=True, timeout=30)

    def verify():
        result = build()
        trace = subprocess.run([program], env=ENV, capture_output=True, timeout=10)
        if (result.returncode or result.stderr or Path(os.fsdecode(result.stdout.strip())) != program
                or (trace.returncode, trace.stdout, trace.stderr) != (0, b'fixed', b'')):
            raise ValueError('The installed E01 fixed fixture did not build and run normally')
        return artifact_record(app, program, mode)

    accepted = verify()
    warm = snapshot(app, mode)
    denials = {}
    text = 'compiler/generated/text.json'
    seal = text + '.sha256'
    original_text = (copy/text).read_bytes()
    wrong_abi = json.loads(original_text)
    wrong_abi['abi'] = 'mismatched-canonical-text'
    incompatible = json.dumps(wrong_abi).encode()
    repinned = hashlib.sha256(incompatible).hexdigest().encode()
    damaged = b'Missing or damaged canonical-string provider'
    faults = (
        ('damaged-text', {text: original_text + b' '}, damaged),
        ('missing-text', {text: None}, damaged),
        ('stale-text-receipt', {seal: b'0' * 64}, damaged),
        ('repinned-incompatible-text', {text: incompatible, seal: repinned}, b'Incompatible canonical-string provider'),
        ('missing-vector-source', {f'{COLLECTIONS}/vector.phs': None}, b'Missing Runtime 2 collections provider: vector'),
    )
    for label, changes, message in faults:
        backups = {}
        try:
            for relative, replacement in changes.items():
                path = member(copy, relative)
                if path != copy / relative or not path.is_file():
                    raise ValueError(f'Expected a regular installed provider input: {relative}')
                saved = path.with_suffix(path.suffix + '.e01-original')
                path.rename(saved)
                backups[path] = saved
                if replacement is not None:
                    path.write_bytes(replacement)
            result = build()
            if result.returncode != 1 or result.stdout or message not in result.stderr or snapshot(app, mode) != warm:
                raise ValueError(f'E01 provider denial failed: {label}: {result.returncode}, {result.stdout!r}, {result.stderr!r}')
            denials[label] = result.stderr.decode()
        finally:
            for path, saved in backups.items():
                saved.replace(path)
        if verify() != accepted:
            raise ValueError(f'Restored E01 provider did not recover exact artifacts: {label}')
        warm = snapshot(app, mode)
    if original != tree(sdk) or initial != tree_identity(tree(copy)):
        raise ValueError('The Core SDK or its restored provider copy changed')
    return dict(state='observed', denials=denials, artifact=accepted,
                text_publication=digest(copy/text), sdk_unchanged=True)
