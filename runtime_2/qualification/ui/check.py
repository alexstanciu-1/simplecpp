"""Qualify ordinary UI publication using real GTK windows in a disposable Xvfb display."""

import argparse
import hashlib
import json
import os
from pathlib import Path
import re
import shutil
import subprocess as sp

here = Path(__file__).resolve().parent
parser = argparse.ArgumentParser(description=__doc__)
parser.add_argument('stage', type=Path)
parser.add_argument('work', type=Path)
parser.add_argument('--native', type=Path)
parser.add_argument('--final-release', action='store_true', help='verify the managed GTK owner-thread guard')
args = parser.parse_args()
stage, work = args.stage.resolve(), args.work.resolve()
work.mkdir()
launcher = stage/'scpp'
runner = shutil.which('xvfb-run')
assert runner is not None, 'Expected xvfb-run for the installed GTK test'
catalog = stage/'runtime_2/module.json'
package = stage/'runtime_2/ui'


def run(*command, code=0, diagnostic=b'', env=None):
    seen = sp.run(command, cwd=work, env=env, capture_output=True, timeout=15)
    assert seen.returncode == code, (command, seen)
    assert diagnostic in seen.stderr if diagnostic else not seen.stderr, (command, seen)
    return seen.stdout


def app(name, units, **config):
    project = work/name
    project.mkdir()
    options = {'name': name.replace('-', '_'), 'general_api': True,
               'sources': list(units), 'dependencies': {'runtime': {'modules': ['ui']}}}
    (project/'module.json').write_text(json.dumps(options | config))
    for filename, code in units.items():
        (project/filename).write_bytes(code)
    return project


def build(project, mode, archive):
    options = ['--release'] if mode == 'release' else []
    exe = Path(os.fsdecode(run(launcher, 'build', *options, project).strip()))
    generated = project/'.scpp'/mode/'compiler'/'generated'/'llvm-manifest.json'
    manifest = json.loads(generated.read_bytes())
    assert manifest['link_inputs'] == ([] if archive is None else [str(archive)]), manifest
    assert not any(manifest.get(field) for field in ('native_sources', 'support_sources', 'helper_calls', 'bindings')), manifest
    for library in ('gtk', 'gobject', 'glib'):
        assert bool(manifest.get('runtime_ui_' + library)) == (archive is not None), manifest
    linked = set(re.findall(rb'\(NEEDED\).*?\[(.*?)\]', run('readelf', '-d', exe)))
    assert b'libc.so.6' in linked and not any(b'libstdc++' in lib or b'libwebkit' in lib for lib in linked), linked
    assert (b'libgtk-3.so.0' in linked) == (archive is not None), linked
    return exe


main = app('ui-public', {'main.phs': (here/'main.phs').read_bytes(), 'events.phs': (here/'events.phs').read_bytes()})
window = here.parents[2]/'compiler/tests/fixtures/resource_modules/window.phs'
stock = app('preview-window', {'main.phs': window.read_bytes()})
original = json.loads(catalog.read_bytes())
select = package/'module.json'
if args.final_release and original['modules'].get('ui') == 'ui':
    pin = json.loads(select.read_bytes())['publication']
else:
    assert 'ui' not in original['modules']
    run(launcher, 'check', main, code=1, diagnostic=b'Unknown submodule: runtime::ui')
    pin = run('php8.5', stage/'publish_ui.php', '--activate').decode().strip()
    assert json.loads(catalog.read_bytes()) == original | {'modules': original['modules'] | {'ui': 'ui'}}
selected = select.read_bytes()
assert json.loads(selected)['publication'] == pin
interface = package/pin/'interface.json'
assert hashlib.sha256(interface.read_bytes()).hexdigest() == pin
meta = json.loads(interface.read_bytes())
assert set(meta['records']) == {'ui_app', 'ui_event', 'ui_window'} and len(meta['functions']) == 12, meta
archive = package/pin/(meta['archives'][0] + '.a')
assert hashlib.sha256(archive.read_bytes()).hexdigest() == archive.stem
without_display = {k: v for k, v in os.environ.items() if k not in ('DISPLAY', 'WAYLAND_DISPLAY')}

if args.native:
    assert run(runner, '-a', args.native.resolve()) == b''

source = stage/'ui'
detached = work/'detached-ui-source'
source.rename(detached)
try:
    if args.final_release:
        from final_release import verify
        denied = app('ui-worker-denial', {'main.phs': (here / 'worker_denial.phs').read_bytes()})
        run(launcher, 'check', denied, code=1, diagnostic=b'Segment requires isolated inline elements')
        verify(here, work, app, build, archive, run)
        raise SystemExit(0)
    for mode in ('debug', 'release'):
        witness = build(main, mode, archive)
        assert run(witness, code=40, env=without_display) == b'GTK display unavailable or called outside UI thread'
        assert run(runner, '-a', witness) == b'verified'
        assert run(runner, '-a', build(stock, mode, archive)) == b''
finally:
    detached.rename(source)

plain = app('plain', {'main.phs': b'echo "independent";'}, dependencies={})
assert run(build(plain, 'debug', None)) == b'independent'
for name, text, failure, options in (
        ('private-host', b'ui_host_initialize();', b'Unknown function: ui_host_initialize', {}),
        ('no-general', b'ui_app_create();', b'Unknown function: ui_app_create', {'general_api': False}),
):
    run(launcher, 'check', app(name, {'main.phs': text}, **options), code=1, diagnostic=failure)

bad = json.loads(interface.read_bytes())
bad['functions']['ui_app_next_event']['result'] = 'nullable<ui_window>'
encoded = json.dumps(bad).encode()
bad_pin = hashlib.sha256(encoded).hexdigest()
folder = package/bad_pin
folder.mkdir(exist_ok=True)
(folder/'interface.json').write_bytes(encoded)
shutil.copyfile(archive, folder/archive.name)
try:
    select.write_text(json.dumps(json.loads(selected) | {'publication': bad_pin}))
    run(launcher, 'check', main, code=1, diagnostic=b'Invalid exported signature')
finally:
    select.write_bytes(selected)
assert run(runner, '-a', build(main, 'debug', archive)) == b'verified'
print('Installed GTK UI publication, window and event ownership, denial and archive recovery verified')
