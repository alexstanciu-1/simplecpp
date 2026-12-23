"""Installed IR-only release gate. Run on demand as independent.py WORK [--sanitize]
[--libcxxabi-workaround] with the same SDK layout as fields.py. Sanitizer
instrumentation is a separate test pass outside the traced application build.
"""
import json
from pathlib import Path
import shutil
import sys
import tempfile

import authored_lifetime
import json_records
import library_clients
import structural_writer
from fields import observe
from run import Client, ROOT, TESTS, execute


class Independent(Client):
    def __init__(self, base, consumer, pkg):
        super().__init__(base, consumer, pkg, 'llvm')
        config = json.loads(self.config.read_text())
        self.config.write_text(json.dumps(dict(config, llvm_independent=True)))

    def build(self, *args, **kwargs):
        result = super().build(*args, **kwargs)
        if result is None:
            return
        out, report, paths = result
        data = json.loads(Path(report['manifest']).read_text())
        assert not any(data['adapters'].values()) and not data['bindings']
        assert not data['support_sources'] and not data['native_sources']
        assert not list(out.rglob('*.cpp'))
        return out, report, paths

    def instrument(self, out, paths, sanitized):
        return super().instrument(out, [*paths, self.pkg / 'independent.a'], sanitized)


def pinned(root):
    return root.resolve() / (root / 'current').read_text().strip()


def check(work, trial, mode):
    consumer = trial / 'client'
    shutil.copytree(ROOT / 'compiler', consumer / 'compiler',
                    ignore=shutil.ignore_patterns('emit_cpp', 'tests', 'docs', 'examples', '*.hpp', '*.cpp'))
    shutil.copytree(ROOT / "tools/api_generator/php", consumer / "tools/api_generator/php")
    (consumer / 'app').mkdir()
    sdk = pinned(work / ('sdk-' + mode))
    client = Independent(trial, consumer, sdk)
    san = pinned(work / 'san' / sdk.parent.name) if '--sanitize' in sys.argv else None
    for name, trace in (authored_lifetime.SHARED | authored_lifetime.INSTALLED).items():
        source = (TESTS / (name + '.phs')).read_text()
        out, _, paths = client.check(name, source, trace)
        if san:
            client.sanitize(out, paths, san, trace)
        assert not client.check(name, source, trace)[1]['rebuilt']
    print(mode, 'lifetime and reuse passed', flush=True)
    json_records.installed(client, san)
    out, _, paths = client.build('reader', (TESTS / 'json_record_reader.phs').read_text(), modules=('json',))
    execute(out / 'bin/program', '')
    if san:
        assert observe(client.instrument(out, paths, san), host_exception=True) == (0, b'', b'')
    structural_writer.exercise(client)
    client.check('enum', (TESTS / 'enum_cases.phs').read_text(), 'ok')
    library_clients.check(client, ('llvm',))
    print(mode, 'reader and writer passed', flush=True)


if __name__ == '__main__':
    work = Path(sys.argv[1]).resolve()
    for mode in ('llvm', 'cpp'):
        with tempfile.TemporaryDirectory(prefix='independent-', dir=work) as folder:
            check(work, Path(folder), mode)
