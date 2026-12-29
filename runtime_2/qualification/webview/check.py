"""Exercise ordinary installed Webview through a real host display and loopback page."""

import argparse
import hashlib
from http.server import BaseHTTPRequestHandler, HTTPServer
import json
from pathlib import Path
import shutil
import subprocess as sp
import threading

here = Path(__file__).resolve().parent
parser = argparse.ArgumentParser(description=__doc__)
parser.add_argument('stage', type=Path, help='disposable staged SDK with UI and Webview activated')
parser.add_argument('work', type=Path)
parser.add_argument('--event-rollback', action='store_true', help='qualify ready-event delivery and close allocation denials')
args = parser.parse_args()
stage, work = args.stage.resolve(), args.work.resolve()
work.mkdir()
launcher = stage/'scpp'


class Website(BaseHTTPRequestHandler):
    def log_message(self, *_):
        pass

    def do_GET(self):
        self.send_response(200)
        self.send_header('Content-Type', 'text/html')
        self.end_headers()
        self.wfile.write(b'<title>website</title>')


def run(*command):
    seen = sp.run(command, cwd=work, capture_output=True, timeout=30)
    assert seen.returncode == 0, (command, seen)
    return seen


package = stage/'runtime_2/webview'
pin = json.loads((package/'module.json').read_bytes())['publication']
interface = package/pin/'interface.json'
assert hashlib.sha256(interface.read_bytes()).hexdigest() == pin
meta = json.loads(interface.read_bytes())
assert len(meta['functions']) == 24 and set(meta['records']) == {'ui_app', 'ui_event', 'ui_window', 'webview'}, meta
archive = package/pin/(meta['archives'][0] + '.a')
assert hashlib.sha256(archive.read_bytes()).hexdigest() == archive.stem
expected_links = [str(archive)]
catalog = json.loads((stage/'runtime_2/module.json').read_bytes())
if 'fields' in catalog.get('defaults', []):
    fields = stage/'runtime_2'/catalog['modules']['fields']
    fields_pin = json.loads((fields/'module.json').read_bytes())['publication']
    fields_interface = fields/fields_pin/'interface.json'
    assert hashlib.sha256(fields_interface.read_bytes()).hexdigest() == fields_pin
    for digest in json.loads(fields_interface.read_bytes())['archives']:
        fields_archive = fields_interface.with_name(digest + '.a')
        assert hashlib.sha256(fields_archive.read_bytes()).hexdigest() == digest
        expected_links.append(str(fields_archive))


def build(project, mode):
    options = ['--release'] if mode == 'release' else []
    built = run(launcher, 'build', *options, project)
    assert not built.stderr, built
    exe = Path(built.stdout.decode().strip())
    generated = project/'.scpp'/mode/'compiler/generated/llvm-manifest.json'
    manifest = json.loads(generated.read_bytes())
    assert manifest['link_inputs'] == expected_links, manifest['link_inputs']
    assert not any(manifest.get(k) for k in ('support_sources', 'native_sources', 'helper_calls', 'bindings')), manifest
    assert not any(manifest['adapters'].values()), manifest['adapters']
    assert all(manifest.get('runtime_webview_' + part) for part in ('webkit', 'jsc', 'json', 'gio')), manifest
    linked = run('readelf', '-d', exe).stdout
    assert b'[libwebkit2gtk-4.1.so.0]' in linked and b'libstdc++' not in linked and b'libc++' not in linked, linked
    return exe


early_release = work/'early-release'
early_release.mkdir()
shutil.copyfile(here/'ready_release.phs', early_release/'main.phs')
(early_release/'module.json').write_text(json.dumps({
    'name':'early_release', 'general_api':True, 'sources':['main.phs'],
    'dependencies':{'runtime':{'modules':['webview']}},
}))

detached = work/'detached'
detached.mkdir()
sources = [path for path in (stage/'ui', stage/'webview', stage/'webview-build/source') if path.exists()]
try:
    for source in sources:
        source.rename(detached/source.name)
    if args.event_rollback:
        from event_rollback import verify
        verify(here, work, build, run)
        raise SystemExit(0)
    for mode in ('debug', 'release'):
        assert run(build(early_release, mode)).stdout == b'ready retained'
    for modules in (['webview'], ['ui', 'webview']):
        project = work/'-'.join(modules)
        project.mkdir()
        units = ['main.phs', 'events.phs']
        for unit in units:
            shutil.copyfile(here/unit, project/unit)
        (project/'module.json').write_text(json.dumps({
            'name': '_'.join(modules), 'general_api': True, 'sources': units,
            'dependencies': {'runtime': {'modules': modules}},
        }))
        for mode in ('debug', 'release'):
            exe = build(project, mode)
            assets = project/'assets'
            assets.mkdir(exist_ok=True)
            (assets/'index.html').write_text('<script src="asset.js"></script>')
            (assets/'asset.js').write_text("window.scpp.invoke('folder',['ready']);")
            with HTTPServer(('127.0.0.1', 0), Website) as server:
                thread = threading.Thread(target=server.serve_forever)
                thread.start()
                try:
                    seen = run(exe, assets, f'http://127.0.0.1:{server.server_port}/')
                    assert not seen.stdout and b'GStreamer-CRITICAL' not in seen.stderr, seen
                finally:
                    server.shutdown()
                    thread.join(timeout=3)
            print(','.join(modules), mode, 'verified', flush=True)
finally:
    for source in sources:
        moved = detached/source.name
        if moved.exists():
            moved.rename(source)
