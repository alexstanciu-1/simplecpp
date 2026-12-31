"""Rebuild the installed Invoice selector and relink a detached Windows client."""

from hashlib import sha256
import json
import os
from pathlib import Path
import subprocess
import sys
import tempfile

from process import CASES, run

sys.path.insert(0, str(CASES / 'selector_customer'))
import installed_selector_check as invoice


def selected(root):
    target = (root / 'generated/.scpp-current').read_text()
    directory = root / target
    assert directory.parent.parent == root / '.scpp-generations'
    state = json.loads((directory.parent / 'state.json').read_bytes())
    for name in ['projection.phs', 'plan.json']:
        assert sha256((directory / name).read_bytes()).hexdigest() == state['outputs'][name]
    return directory, state


def diagnostics(launcher, work):
    generator = work / 'generator'
    invoice.manifest(generator, name='generator', general_api=True, sources=['main.phs'],
                     dependencies={'runtime': {'modules': ['filesystem']}})
    (generator / 'main.phs').write_text('''$args = cli_arguments();
$text string = fs_get("body.txt");
$written int = fs_put($args[2] . "/helper.phs", $text);
if ($written !== strlen($text)) return 1;''')
    exe = Path(os.fsdecode(run([*launcher, 'build', generator], work)))
    app = work / 'report'
    invoice.manifest(app, name='report', sources=['main.phs'], generator={
        'executable': 'tool', 'inputs': ['body.txt'], 'output_dir': 'generated', 'outputs': ['helper.phs']})
    (app / 'main.phs').write_text('echo value();')
    body = app / 'body.txt'
    body.write_text('function value(): int { return unknown_symbol(); }')
    os.environ['SCPP_SOURCE_GENERATORS'] = json.dumps({'tool': str(exe)})
    failed = subprocess.run([*launcher, 'build', app, '--diagnostics=json'], cwd=work, capture_output=True, timeout=60)
    assert failed.returncode == 1 and json.loads(failed.stderr)['diagnostics'][0]['path'] == 'report/generated/helper.phs', failed
    body.write_text('function value(): int { return 7; }')
    run([*launcher, 'run', app], work, b'7')
    print('Generated diagnostics used stable logical paths and recovered')


def check(sdk, work):
    launcher = [sdk / 'scpp.cmd'] if (sdk / 'scpp.cmd').exists() else ['php.exe', '-n', sdk / 'scpp']
    diagnostics(launcher, work)
    for mode, flags in [('debug', []), ('release', ['--release'])]:
        directory = work / mode
        directory.mkdir()
        invoice_client(sdk, directory, launcher, flags)


def invoice_client(sdk, work, launcher, flags):
    root = work / 'provider'
    invoice.provider(root)
    os.environ['SCPP_SOURCE_GENERATORS'] = '{"scpp.selector":"invalid"}'
    build = [*launcher, 'build', root, *flags]
    occupied = root / 'generated'
    occupied.mkdir()
    (occupied / 'owned.txt').write_bytes(b'prior')
    denied = subprocess.run(build, cwd=work, capture_output=True, timeout=60)
    assert denied.returncode and b'Generator output directory is already occupied' in denied.stderr, denied
    assert (occupied / 'owned.txt').read_bytes() == b'prior'
    occupied.rename(root / 'unrelated')
    package = Path(os.fsdecode(run(build, work)))
    print('published', package, flush=True)
    first, state = selected(root)
    assert Path(state['provenance']['executable']) == sdk / 'scpp-selector'
    assert Path(os.fsdecode(run(build, work))) == package and selected(root) == (first, state)
    initial = (package / 'module.json').read_bytes()
    baseline, _ = invoice.archive.receipt(package)
    app = work / 'consumer'
    invoice.manifest(app, name='consumer', general_api=True, sources=['main.phs'],
                     dependencies={'runtime': invoice.RUNTIME_JSON, invoice.PROJECT: {'path': str(package)}})
    (app / 'main.phs').write_text('''$args = cli_arguments();
$wire string = $args[2];
$json string = encode_invoice_selected_wire($wire);
echo "ok|", $json;''')
    source = root / 'selection.phs'
    original = source.read_bytes()
    wire = '{"Number":"A","CustomerName":"Ada","Items":[]}'

    def consume(expected):
        exe = Path(os.fsdecode(run([*launcher, 'build', app, *flags], work)))
        run([exe, 'encode', wire], work, b'ok|' + expected)

    consume(wire.encode())
    print('initial client passed', flush=True)
    sentinel = root / 'generated/keep.txt'
    sentinel.write_bytes(b'keep')
    edited = original.replace(b', CustomerName', b'')
    assert edited != original
    source.write_bytes(edited)
    assert Path(os.fsdecode(run(build, work))) == package
    second, updated = selected(root)
    changed = (package / 'module.json').read_bytes()
    assert first != second and changed != initial
    consume(b'{"Number":"A","Items":[]}')
    source.write_bytes(edited.replace(b'Number', b'Missing'))
    failure = subprocess.run(build, cwd=work, capture_output=True, timeout=60)
    assert failure.returncode and b'No selectable public field Missing' in failure.stderr, failure
    assert selected(root) == (second, updated) and (package / 'module.json').read_bytes() == changed
    source.write_bytes(original)
    run(build, work)
    after, _ = invoice.archive.receipt(package)
    assert after == baseline and (package / 'module.json').read_bytes() == initial
    restored, prior = selected(root)
    assert restored != second and prior == state
    assert sentinel.read_bytes() == b'keep' and (first / 'projection.phs').is_file()
    app = invoice.detached_app(work, package)
    source.rename(root / 'retired selection')
    (root / 'model').rename(root / 'retired model')
    (root / '.scpp-generations').rename(root / 'retired inputs')
    consume(wire.encode())
    print('Selector reuse, relink, failed regeneration, recovery and detached client passed')


if __name__ == '__main__':
    if sys.platform != 'win32' or not __debug__:
        raise RuntimeError('Expected native Python with assertions')
    with tempfile.TemporaryDirectory() as work:
        check(Path(sys.argv[1]).resolve(), Path(work))
