"""On-demand GTK provider checks using the isolated SDK layout from fields.py.

    python3 -B compiler/tests/compiler_capabilities/standard_collections/ui.py WORK --sanitize

Build with SCPP_ENABLE_UI=ON, or use --disabled for an ordinary SDK without UI.
Headless checks force GTK initialization failure. Add --display to also run
the ordinary window fixture under a configured graphical session.
"""
from hashlib import sha256
import json
from pathlib import Path
import sys
import tempfile

from fields import clients
from modules import generated
from run import ENV, ROOT, execute, run

MODULES = ('ui',)
DEPS = ['ui-deps/libgtk-3.so', 'ui-deps/libgobject-2.0.so', 'ui-deps/libglib-2.0.so']
WINDOW = (ROOT / 'compiler/tests/fixtures/resource_modules/window.phs').read_text()
HEADLESS = '''
take($app, $error, $ok) = ui_app_create();
if ($ok) {
    ui_app_exit($app);
    return 1;
}
echo $error->get_message(), "!";
'''
MESSAGE = 'GTK display unavailable or called outside UI thread'


def headless(program, suffix):
    result = run(program, env=dict(ENV, GDK_BACKEND='scpp-unavailable', DISPLAY='', WAYLAND_DISPLAY=''))
    assert result.stdout == MESSAGE + suffix and not result.stderr, result


def check(client, sanitized):
    sdk = client.pkg
    api = json.loads((sdk / 'interface.json').read_text())
    manifest = sdk / 'ui.module.json'
    deps = [sdk / name for name in DEPS]
    if '--disabled' in sys.argv:
        assert 'ui' not in api['modules'] and not manifest.exists() and not any(p.exists() for p in deps)
        client.build('disabled', HEADLESS, modules=MODULES, error='Unknown submodule: runtime::ui')
        print(client.name, 'UI absent', flush=True)
        return
    assert json.loads(manifest.read_text())['artifacts'] == ['modules/ui/provider.a', *DEPS]
    assert len(api['modules']['ui']) == 15
    for path in deps:
        assert not path.is_symlink() and sha256(path.read_bytes()).hexdigest() == api['files'][path.relative_to(sdk).as_posix()]
    for path in (sdk / 'scpp/ui').glob('*.hpp'):
        assert 'gtk/' not in path.read_text(), path
    client.build('ui', HEADLESS, error='requires module runtime-ui')
    out, _, links = client.build('ui', HEADLESS, modules=MODULES)
    assert all(p in links for p in [sdk / 'modules/ui/provider.a', *deps])
    headless(out / 'bin/program', '!')
    _, report, _ = client.build('ui', HEADLESS, modules=MODULES)
    assert not report['rebuilt'] and not report['native'].get('linked'), report
    changed = HEADLESS.replace('"!"', '"?"')
    client.build('ui', changed, modules=MODULES)
    headless(out / 'bin/program', '?')
    client.build('ui', changed, error='requires module runtime-ui')
    out, _, links = client.build('ui', changed, modules=MODULES)
    fresh, _, _ = client.build('fresh', changed, modules=MODULES)
    assert generated(fresh) and generated(fresh) == generated(out)
    headless(out / 'bin/program', '?')
    if sanitized:
        headless(client.instrument(out, links, sanitized), '?')
    window, _, _ = client.build('window', WINDOW, modules=MODULES)
    if '--display' in sys.argv:
        execute(window / 'bin/program', '')
    for dep in deps:
        original = dep.read_bytes()
        try:
            dep.unlink()
            client.build('ui', changed, modules=MODULES, error='Incompatible string SDK artifact')
            dep.write_bytes(original + b' ')
            client.build('ui', changed, modules=MODULES, error='Incompatible string SDK artifact')
        finally:
            dep.write_bytes(original)
    _, _, links = client.build('ui', 'echo "ordinary";')
    assert all(p not in links for p in [sdk / 'modules/ui/provider.a', *deps])
    execute(out / 'bin/program', 'ordinary')
    print(client.name, 'GTK initialization failure, window link, pinned dependencies and incremental edits passed', flush=True)


def main():
    work = Path(sys.argv[1]).resolve()
    trial = Path(tempfile.mkdtemp(prefix='ui-', dir=work))
    for client, sanitized in clients(work, trial):
        check(client, sanitized)


if __name__ == '__main__':
    main()
