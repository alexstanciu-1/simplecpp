"""Run unmodified desktop clients against installed Mach-O providers."""
import hashlib
from http.server import BaseHTTPRequestHandler, HTTPServer
import json
from pathlib import Path
import shutil
import subprocess
import sys
import threading


class Website(BaseHTTPRequestHandler):
    def log_message(self, *_):
        pass

    def do_GET(self):
        self.send_response(200)
        self.send_header('Content-Type', 'text/html')
        self.end_headers()
        self.wfile.write(b'<title>website</title>')


def check(sdk, fixture, work):
    name = fixture.name
    work.mkdir()
    package = sdk / 'runtime_2' / name
    pin = json.loads((package / 'module.json').read_bytes())['publication']
    interface = (package / pin / 'interface.json').read_bytes()
    assert hashlib.sha256(interface).hexdigest() == pin
    archive = package / pin / (json.loads(interface)['archives'][0] + '.a')
    assert hashlib.sha256(archive.read_bytes()).hexdigest() == archive.stem

    def build(project, modules, units, mode):
        app = work / project
        app.mkdir(exist_ok=True)
        for out, source in units.items():
            shutil.copyfile(fixture / source, app / out)
        (app / 'module.json').write_text(json.dumps({
            'name': project, 'general_api': True, 'sources': list(units),
            'dependencies': {'runtime': {'modules': modules}},
        }))
        flags = ['--release'] if mode == 'release' else []
        binary = subprocess.check_output([sdk / 'scpp', 'build', *flags, app], text=True, timeout=40).strip()
        manifest = json.loads((app / '.scpp' / mode / 'compiler/generated/llvm-manifest.json').read_bytes())
        assert str(archive) in manifest['link_inputs'], manifest['link_inputs']
        assert not any(manifest.get(key) for key in ('support_sources', 'native_sources', 'helper_calls', 'bindings'))
        links = subprocess.check_output(['xcrun', 'otool', '-L', binary], text=True)
        assert all(lib in links for lib in ('AppKit.framework/', 'Foundation.framework/', 'libobjc.')), links
        assert ('WebKit.framework/' in links) == (name == 'webview') and 'libgtk' not in links, links
        print(project, mode, links, flush=True)
        return binary

    def run(binary, *args, expected):
        result = subprocess.run([binary, *args], stdout=subprocess.PIPE, timeout=30)
        assert (result.returncode, result.stdout) == (0, expected), result
        print(binary, 'verified', flush=True)

    units = {'main.phs': 'main.phs', 'events.phs': 'events.phs'}
    if name == 'ui':
        for mode in ('debug', 'release'):
            run(build('ui_public', ['ui'], units, mode), expected=b'verified')
        return
    assets = work / 'assets'
    assets.mkdir()
    (assets / 'index.html').write_text('<script src="asset.js"></script>')
    (assets / 'asset.js').write_text("window.scpp.invoke('folder',['ready']);")
    with HTTPServer(('127.0.0.1', 0), Website) as server:
        thread = threading.Thread(target=server.serve_forever)
        thread.start()
        try:
            for mode in ('debug', 'release'):
                run(build('early_release', ['webview'], {'main.phs': 'ready_release.phs'}, mode), expected=b'ready retained')
                for modules in (['webview'], ['ui', 'webview']):
                    binary = build('_'.join(modules), modules, units, mode)
                    run(binary, assets, f'http://127.0.0.1:{server.server_port}/', expected=b'')
        finally:
            server.shutdown()
            thread.join(timeout=3)


if __name__ == '__main__':
    check(*(Path(arg).resolve() for arg in sys.argv[1:]))
