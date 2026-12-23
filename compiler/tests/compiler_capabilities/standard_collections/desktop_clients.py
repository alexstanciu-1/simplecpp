"""Exercise the window and WebKit fixtures on a configured GTK display.

Run desktop_clients.py WORK --jobs 1 with UI and WebView enabled.
The WebView verification uses the local fixture assets and a temporary
loopback HTTP server. The default headless checks remain independent.
"""
import json
import shutil
import subprocess
import sys

from compatibility import FIXTURES, main

sys.path.insert(0, str(FIXTURES.parents[1]))
from database_desktop_native import fixtures, verify_website


def stage(name, app):
    app.mkdir()
    manifest = {'general_api': True, 'dependencies': {'runtime': {'modules': [name]}}}
    (app / 'module.json').write_text(json.dumps(manifest))
    source = 'desktop.phs' if name == 'webview' else 'window.phs'
    shutil.copyfile(fixtures / source, app / 'main.phs')


def verify(name, program, work):
    work.mkdir()
    if name == 'webview':
        shutil.copytree(fixtures / 'assets', work / 'assets')
        verify_website(work, [program])
    else:
        subprocess.run([program], cwd=work, timeout=40, check=True)
    return name


if __name__ == '__main__':
    main(('ui', 'webview'), stage, verify, __doc__)
