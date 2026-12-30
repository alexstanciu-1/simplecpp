"""Publish an installed selector, then use its detached Invoice archive on Darwin."""
import json
from pathlib import Path
import shutil
import subprocess
import sys
from time import monotonic


def check(source, sdk, work):
    sys.path.insert(0, str(source / 'runtime_2/qualification/selector_customer'))
    import installed_selector_check as invoice
    from projection_check import MODES, publish, receipt

    work.mkdir()
    provider = work / 'source library'
    invoice.provider(provider)
    launcher = sdk / 'scpp'
    # A cold ARM64 provider build exceeded the shared 30-second test timeout
    # on the macOS 15 runner. Report elapsed time even on timeout or rejection.
    def build_provider(phase):
        start = monotonic()
        try:
            return publish(launcher, provider, None, timeout=120)
        finally:
            print(f'Invoice provider {phase} took {monotonic() - start:.2f}s', flush=True)

    artifact = build_provider('initial')
    generated, state = invoice.generation(sdk, provider)
    baseline = invoice.archive_state(artifact)
    assert build_provider('unchanged') == artifact
    assert invoice.generation(sdk, provider) == (generated, state)
    assert invoice.archive_state(artifact) == baseline
    selection = provider / 'selection.phs'
    original = selection.read_bytes()
    selected = original.replace(b', CustomerName', b'')
    selection.write_bytes(selected)
    assert build_provider('edited') == artifact
    edited, _ = invoice.generation(sdk, provider)
    changed = invoice.archive_state(artifact)
    assert edited != generated and changed != baseline
    selection.write_bytes(selected.replace(b'Number', b'Missing'))
    failure = invoice.archive.command(launcher, 'build', provider)
    assert failure.returncode == 1 and not failure.stdout and b'No selectable public field Missing' in failure.stderr, failure
    assert (provider / 'generated').resolve() == edited and invoice.archive_state(artifact) == changed
    selection.write_bytes(original)
    assert build_provider('restored') == artifact
    assert invoice.archive_state(artifact) == baseline and invoice.generation(sdk, provider)[1] == state
    print('Selector reuse, edit, rejected field, rollback and exact restoration passed', flush=True)
    detached = work / 'detached selector'
    shutil.copytree(artifact, detached)
    provider.rename(work / 'retired provider')
    assert all(path.suffix in ('.a', '.json') for path in detached.rglob('*') if path.is_file())
    interface, archives = receipt(detached)
    assert interface['functions'][invoice.DECODE]['result'] == 'result<InvoiceDeepProjection>'
    assert interface['functions'][invoice.ENCODE]['result'] == 'result<string>'
    for archive in archives:
        assert subprocess.check_output(['/usr/bin/xcrun', 'lipo', '-archs', archive]).strip() == b'arm64'
        symbols = subprocess.check_output(['/usr/bin/xcrun', 'nm', '-gU', archive])
        assert b'_fn_' in symbols, symbols[:500]
        print(archive.name, 'ARM64 exports checked', flush=True)
    app = invoice.detached_app(work, detached)
    invoice.deny_application_generator(sdk, app)
    for mode, flags in MODES:
        executable = Path(invoice.run(launcher, 'build', app, *flags).decode().strip())
        manifest = json.loads((app / '.scpp' / mode / 'compiler/generated/llvm-manifest.json').read_bytes())
        assert set(map(str, archives)) <= set(manifest['link_inputs']), manifest['link_inputs']
        assert not any(manifest.get(key) for key in ('native_sources', 'support_sources', 'helper_calls', 'bindings'))
        dependencies = invoice.run('/usr/bin/xcrun', 'otool', '-L', executable)
        assert b'libSystem.B.dylib' in dependencies and b'libc++' not in dependencies
        wire = '{"Number":"A","Items":[{"Description":"detail"}]}'
        expected = b'ok|' + wire.encode()
        for operation in ('encode', 'local'):
            assert invoice.run(executable, operation, wire) == expected
        assert invoice.run(executable, 'encode', '{"Items":null}').startswith(b'error|')
        print(mode, 'detached installed selector, typed consumer and checked error passed', flush=True)


if __name__ == '__main__':
    check(*(Path(arg).resolve() for arg in sys.argv[1:]))
