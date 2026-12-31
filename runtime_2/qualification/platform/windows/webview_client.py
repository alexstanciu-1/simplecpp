"""Replay Windows desktop providers using isolated browser profiles and a loopback-only website."""

from hashlib import sha256
from http.server import BaseHTTPRequestHandler, HTTPServer
import json
import os
from pathlib import Path
import shutil
import subprocess
import sys
import tempfile
import threading
import time

from process import CASES, run
from ui_client import build, project


class Website(BaseHTTPRequestHandler):
    def log_message(self, *_):
        pass

    def do_GET(self):
        self.send_response(200)
        if self.path == '/':
            self.send_header('Content-Type', 'text/html')
            self.end_headers()
            self.wfile.write(b'''<script>document.write('<script src="/role-'+typeof window.scpp+'"><\\/script>')</script>''')
        else:
            if self.path.startswith('/role-'):
                self.server.role = self.path
            self.send_header('Content-Type', 'text/javascript')
            self.end_headers()


def check(sdk, work, receipt):
    php = [Path(shutil.which('php.exe')), '-n']
    scpp = [*php, sdk / 'scpp']
    data = json.loads(receipt.read_bytes())
    os.environ['WEBVIEW2_USER_DATA_FOLDER'] = str(work / 'profile')
    os.environ['WEBVIEW2_ADDITIONAL_BROWSER_ARGUMENTS'] = '--disable-background-networking --no-first-run'
    run([*php, sdk / 'publish_ui.php', '--activate'], work)
    run([*php, sdk / 'publish_ui.php', '--activate-webview', f'--webview2-input={receipt}'], work)
    pkg = sdk / 'runtime_2/webview'
    generation = pkg / json.loads((pkg / 'module.json').read_bytes())['publication']
    archive = data['archive']['sha256']
    for name, key in [(archive + '.a', 'archive'), ('LICENSE.webview2.txt', 'notice'), ('NOTICE.webview2.txt', 'attribution')]:
        assert sha256((generation / name).read_bytes()).hexdigest() == data[key]['sha256']
    assert json.loads((generation / 'webview2-notice.json').read_bytes()) == {
        'format': 'runtime-2-webview2-notice-v1', 'origin': data['origin'], 'archive_sha256': archive,
        'notice_sha256': data['notice']['sha256'], 'attribution_sha256': data['attribution']['sha256'],
    }
    print('WebView2 publication, archive, license and notice verified', flush=True)
    idle = work / 'idle'
    idle.mkdir()
    (idle / 'module.json').write_text(json.dumps({'name': 'idle', 'sources': ['main.phs'],
        'dependencies': {'runtime': {'modules': ['platform']}}}))
    (idle / 'main.phs').write_text('if (capability_status(RuntimeCapability::WebView) !== RuntimeCapabilityStatus::NeedsHost) return 1; echo "ok";')
    close = work / 'close'
    shutil.copytree(CASES / 'platform/webview', close)
    (close / 'main.phs').write_text('''$app ui_app = ui_app_create();
$window ui_window = ui_window_create($app, "Window close", 210, 140);
$view webview = webview_create($window);
if (!is_success(webview_load_html($view, "<script>window.scpp.invoke('pending',1)</script>"))) return 1;
if (!is_success(ui_window_close($window))) return 2;
if (capability_status(RuntimeCapability::WebView) !== RuntimeCapabilityStatus::NeedsHost) return 3;
if (is_success(webview_eval($view, "0"))) return 4;
webview_close($view);
ui_app_exit($app);
echo "detached";''')
    view = CASES / 'webview'
    ready = project(work, 'ready', {'main.phs': view / 'ready_release.phs'}, ['webview'])
    app = project(work, 'webview_test', {'main.phs': view / 'main.phs', 'events.phs': view / 'events.phs'}, ['ui', 'webview'])
    files = work / 'assets'
    files.mkdir()
    (files / 'index.html').write_text('<script src="asset.js"></script>')
    external = work / 'outside'
    external.mkdir()
    (external / 'private.txt').write_text('outside')
    junction = files / 'junction'
    subprocess.run(['cmd.exe', '/d', '/c', 'mklink', '/J', junction, external], capture_output=True, check=True)
    (files / 'asset.js').write_text("fetch('/junction/private.txt').then(r=>window.scpp.invoke(r.status===404?'folder':'escaped',['ready']));")
    services = {'ui-gtk3-v1', 'webview-host-v1'}
    for profile in ['debug', 'release']:
        flags = ['--release'] if profile == 'release' else []
        run([*scpp, 'run', idle, *flags], work, b'ok')
        run([build(scpp, work, close, profile, services)], work, b'detached')
        exe = build(scpp, work, ready, profile, services)
        dlls = run(['llvm-readobj', '--coff-imports', exe], work).lower()
        assert not any(name in dlls for name in [b'msvcp', b'vcruntime', b'webview2loader.dll', b'libc++']), dlls
        run([exe], work, b'ready retained')
        print(profile, 'WebView2 ready retention passed', flush=True)
        client = build(scpp, work, app, profile, services)
        with HTTPServer(('127.0.0.1', 0), Website) as server:
            thread = threading.Thread(target=server.serve_forever)
            thread.start()
            try:
                run([client, files, f'http://127.0.0.1:{server.server_port}/'], work, b'')
                assert getattr(server, 'role', '') == '/role-undefined', getattr(server, 'role', '')
            finally:
                server.shutdown()
                thread.join(3)
        print(profile, 'WebView2 HTML, reply, evaluation, folder, isolated website and close passed', flush=True)
    print(run([sys.executable, '-B', CASES / 'platform/check_webview.py', sdk], work).decode(), flush=True)


if __name__ == '__main__':
    if sys.platform != 'win32' or not __debug__ or len(sys.argv) != 3:
        raise SystemExit('Use Windows Python with an isolated staged SDK and pinned WebView2 receipt')
    root = Path(tempfile.mkdtemp(prefix='scpp webview '))
    try:
        check(Path(sys.argv[1]).resolve(), root, Path(sys.argv[2]).resolve())
    finally:
        # The browser can finish writing its profile shortly after controller close.
        for attempt in range(100):
            try:
                shutil.rmtree(root)
                break
            except OSError:
                if attempt == 99:
                    raise
                time.sleep(.1)
