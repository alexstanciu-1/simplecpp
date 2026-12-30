"""Verify installed static PCRE2 and the ordinary Windows JSON clients."""

import json
import os
from pathlib import Path
import shutil
import subprocess
import sys
import tempfile

from process import CASES, run


CALLBACK = (b'xBa:aA:2\nxyxy:aaABAB:6\n$1' + b'!' * 23 + b'a\n4[a]\n'
            + b'invalid:' + b'retained' * 5 + b':aa:2\nengine:' + b'retained' * 5
            + b':za:2\nthrow:' + b'retained' * 5 + b':aAB:3\n')


def check(sdk, work, receipt):
    php = [Path(shutil.which('php.exe')), '-n']
    engine = work / 'engine'
    engine.mkdir()
    data = json.loads(receipt.read_bytes())
    for key in ['archive', 'header', 'notice']:
        name = data[key]['path']
        assert name == Path(name).name
        shutil.copyfile(receipt.parent / name, engine / name)
    shutil.copyfile(receipt, engine / 'input.json')
    publish = [*php, sdk / 'publish_regex.php', f'--pcre2-input={engine / "input.json"}']
    run(publish, work)
    verify = [sys.executable, '-B', CASES / 'platform/apple/pcre2.py', sdk, engine]
    run(verify, work)
    manifest = sdk / 'runtime_2/regex/module.json'
    original = manifest.read_bytes()
    with (engine / data['header']['path']).open('ab') as header:
        header.write(b'\n')
    rejected = subprocess.run(publish, cwd=work, capture_output=True, timeout=60)
    assert rejected.returncode and b'header does not match' in rejected.stderr, rejected
    assert manifest.read_bytes() == original
    run(verify, work)
    print('Archive, notice, origin and header mismatch rollback passed', flush=True)
    for name in ['sparse_cursor', 'query', 'form', 'json', 'json_structural', 'json_document']:
        run([*php, sdk / f'publish_{name}.php'], work)
    run([*php, sdk / 'publish_json_document.php', '--pull-reader'], work)
    shutil.copytree(CASES / 'regex/general_callback_table', work / 'callback')
    for name, sources in {
        'document': ['json_document/document_public_main.phs', 'json_document/document_public_owner.phs'],
        'reader': ['json_reader/composition.phs'],
        'structural': ['json_reader/record_decode/coexist.phs'],
    }.items():
        app = work / name
        app.mkdir()
        files = ['main.phs', 'owner.phs'][:len(sources)]
        for source, file in zip(sources, files, strict=True):
            shutil.copyfile(CASES / source, app / file)
        modules = ['json', 'json-structural'] if name == 'structural' else ['json']
        (app / 'module.json').write_text(json.dumps({
            'name': name, 'sources': files, 'general_api': True,
            'dependencies': {'runtime': {'modules': modules}},
        }))
    for profile, flags in [('debug', []), ('release', ['--release'])]:
        for name in ['callback', 'document', 'reader', 'structural']:
            path = run([*php, sdk / 'scpp', 'build', *flags, work / name], work)
            exe = Path(os.fsdecode(path))
            run([exe], work, CALLBACK if name == 'callback' else b'verified')
            imports = run(['llvm-readobj', '--coff-imports', exe], work)
            assert b'pcre2' not in imports.lower(), imports
            print(profile, name, 'passed', flush=True)


if __name__ == '__main__':
    if sys.platform != 'win32' or not __debug__ or len(sys.argv) != 3:
        raise SystemExit('Use Windows Python with an isolated staged SDK and a pinned PCRE2 receipt')
    with tempfile.TemporaryDirectory(prefix='scpp regex ') as root:
        check(Path(sys.argv[1]).resolve(), Path(root), Path(sys.argv[2]).resolve())
