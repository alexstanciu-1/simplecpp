"""Replay the installed Win32 UI provider and inspect the selected import services."""

import json
import os
from pathlib import Path
import re
import shutil
import subprocess
import sys
import tempfile

from process import CASES, run


def project(work, name, files, modules):
    app = work / name
    app.mkdir()
    for filename, source in files.items():
        shutil.copyfile(source, app / filename)
    (app / 'module.json').write_text(json.dumps({
        'name': name, 'sources': list(files), 'general_api': True,
        'dependencies': {'runtime': {'modules': modules}},
    }))
    return app


def build(scpp, work, app, profile, services):
    flags = ['--release'] if profile == 'release' else []
    exe = Path(os.fsdecode(run([*scpp, 'build', *flags, app], work)))
    manifest = app / '.scpp' / profile / 'compiler/generated/llvm-manifest.json'
    plan = json.loads(manifest.read_bytes())
    assert set(plan.get('runtime_import_services', [])) == services, plan
    assert not any(key.startswith(('runtime_ui_', 'runtime_webview_')) for key in plan), plan
    imports = run(['llvm-readobj', '--coff-imports', exe], work).lower()
    dlls = set(re.findall(rb'\bname: (\S+)', imports))
    assert b'user32.dll' in dlls and not any(b'gtk' in name or b'webkit' in name for name in dlls), dlls
    if 'webview-host-v1' not in services:
        assert dlls == {b'user32.dll', b'kernel32.dll'}, dlls
    return exe


def check(sdk, work):
    php = [Path(shutil.which('php.exe')), '-n']
    scpp = [*php, sdk / 'scpp']
    run([*php, sdk / 'publish_ui.php', '--activate'], work)
    ui = CASES / 'ui'
    app = project(work, 'ui_public', {'main.phs': ui / 'main.phs', 'events.phs': ui / 'events.phs'}, ['ui'])
    final = project(work, 'ui_final', {'main.phs': ui / 'final_release.phs'}, ['ui'])
    denied = project(work, 'ui_denied', {'main.phs': ui / 'worker_denial.phs'}, ['ui'])
    result = subprocess.run([*scpp, 'check', denied], cwd=work, capture_output=True, timeout=30)
    assert result.returncode and b'Segment requires isolated inline elements' in result.stderr, result
    for profile in ['debug', 'release']:
        services = {'ui-gtk3-v1'}
        run([build(scpp, work, app, profile, services)], work, b'verified')
        exe = build(scpp, work, final, profile, services)
        for mode, expected in [('window', b'WINDOW|released|'), ('event', b'retained|EVENT|released|'),
                               ('app', b'retained|APP|preserved|released|')]:
            run([exe, mode], work, expected)
        print(profile, 'Win32 aliases, title rejection, events, exit, final releases and selected imports passed', flush=True)


if __name__ == '__main__':
    if sys.platform != 'win32' or not __debug__ or len(sys.argv) != 2:
        raise SystemExit('Use Windows Python with an isolated staged SDK')
    with tempfile.TemporaryDirectory(prefix='scpp ui ') as root:
        check(Path(sys.argv[1]).resolve(), Path(root))
