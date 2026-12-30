"""Verify module admission, archive identity and retry using a disposable Windows SDK copy."""

from hashlib import sha256
import json
import os
from pathlib import Path
import shutil
import subprocess
import sys
import tempfile

from process import run
from selection import inspect


def check(sdk, work):
    app = work / 'app'
    app.mkdir()
    module = app / 'module.json'
    body = app / 'main.phs'
    build = [sdk / 'scpp.cmd', 'build', app]

    def project(provider):
        module.write_text(json.dumps(dict(name='app', sources=['main.phs'], general_api=True,
                                        dependencies={'runtime': {'modules': [provider]}})))

    def reject(expected):
        failed = subprocess.run(build, cwd=work, capture_output=True, timeout=60)
        assert failed.returncode and expected in failed.stderr, failed

    def compile_app(provider, output):
        product = Path(os.fsdecode(run(build, work)))
        inspect(sdk, app, 'debug', product, provider)
        run([product], work, output)
        return product

    project('filesystem')
    body.write_text('echo preg_quote("a.b");')
    reject(b'Unknown function: preg_quote')
    project('regex')
    product = compile_app('regex', rb'a\.b')
    initial = sha256(product.read_bytes()).digest()
    package = sdk / 'runtime_2/regex'
    generation = package / json.loads((package / 'module.json').read_bytes())['publication']
    companion = json.loads((generation / 'pcre2-notice.json').read_bytes())['archive_sha256']
    archive = generation / (companion + '.a')
    saved = archive.with_suffix('.saved')
    archive.rename(saved)
    try:
        reject(b'archive')
        assert sha256(product.read_bytes()).digest() == initial
        run([product], work, rb'a\.b')
        project('filesystem')
        body.write_text('echo fs_basename("abc/def");')
        compile_app('filesystem', b'def')
        project('regex')
        body.write_text('echo preg_quote("a.b");')
        archive.write_bytes(saved.read_bytes() + b'changed')
        reject(b'archive')
    finally:
        saved.replace(archive)
    assert sha256(archive.read_bytes()).hexdigest() == companion
    compile_app('regex', rb'a\.b')
    print('Module admission, missing and corrupt PCRE2, retained executable, unrelated build and retry passed')


if __name__ == '__main__':
    if sys.platform != 'win32' or not __debug__:
        raise RuntimeError('Expected native Python with assertions')
    with tempfile.TemporaryDirectory(prefix='scpp-isolate-') as name:
        work = Path(name)
        sdk = work / 'SDK'
        shutil.copytree(Path(sys.argv[1]).resolve(), sdk)
        os.environ['PATH'] = str(Path(os.environ['SystemRoot']) / 'System32')
        check(sdk, work)
