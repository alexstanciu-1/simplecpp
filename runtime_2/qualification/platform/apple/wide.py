"""Inventory independent Wide publishers in a disposable copy of the qualified Core SDK."""
import json
import os
from pathlib import Path
import shutil
import subprocess
import sys


def inventory(source, core, work):
    work.mkdir()
    sdk = work / 'sdk'
    shutil.copytree(core, sdk, symlinks=True)
    records = {}

    def record(name, command, expected=None, env=None, timeout=90):
        log = work / (name + '.log')
        with log.open('wb') as out:
            try:
                status = subprocess.run(command, cwd=work, stdout=out, stderr=subprocess.STDOUT, env=env, timeout=timeout).returncode
            except subprocess.TimeoutExpired:
                status = 'timeout'
        if status == 0 and expected is not None and log.read_bytes() != expected:
            status = 'mismatched output'
        records[name] = status
        print(name, status, log.read_text(errors='replace')[:1024], flush=True)
        (work / 'inventory.json').write_text(json.dumps(records, indent=2) + '\n')
        return status == 0

    def publish(name, *args, script=None):
        return record(name, ['php', sdk / ('publish_' + (script or name) + '.php'), *args])

    runtime = source / 'runtime_2'
    fixtures = runtime / 'qualification'
    (work / 'revision.txt').write_bytes(subprocess.check_output(['git', '-C', source, 'rev-parse', 'HEAD']))
    power = work / 'power'
    power.mkdir()
    shutil.copyfile(fixtures / 'numeric_transport/power.phs', power / 'main.phs')
    (power / 'module.json').write_text(json.dumps({
        'name': 'power', 'general_api': True, 'sources': ['main.phs'],
        'dependencies': {'runtime': {'modules': ['numeric']}},
    }))
    record('numeric', [sdk / 'scpp', 'run', power, '--release'], b'2|0.0625|3|LI-1|1|-1|-0|nan|-inf|W9')

    def client(name, fixture, args=(), expected=b'verified'):
        app = work / name
        app.mkdir()
        metadata = json.loads((fixture / 'module.json').read_text())
        for file in ['module.json', *metadata['sources']]:
            shutil.copyfile(fixture / file, app / file)
        record(name + '_run', [sdk / 'scpp', 'run', app, '--release', '--', *args], expected)

    if publish('json_document'):
        app = work / 'document'
        app.mkdir()
        for file in ('main', 'owner'):
            shutil.copyfile(fixtures / f'json_document/document_public_{file}.phs', app / (file + '.phs'))
        (app / 'module.json').write_text(json.dumps({
            'name': 'document', 'general_api': True, 'sources': ['main.phs', 'owner.phs'],
            'dependencies': {'runtime': {'modules': ['json']}},
        }))
        record('document_run', [sdk / 'scpp', 'run', app, '--release'], b'verified')
    publish('json_reader', '--pull-reader', script='json_document')
    for family in ('utc', 'clock', 'date', 'strtotime'):
        publish('datetime_' + family, '--activate')
    if records['datetime_clock'] == 0:
        record('clock_errors', [sys.executable, '-B', Path(__file__).with_name('clock_errors.py').resolve(),
                                sdk, work / 'clock-tests'], timeout=150)
    if records['datetime_utc'] == 0:
        calendar = work / 'calendar'
        calendar.mkdir()
        (calendar / 'module.json').write_text(json.dumps({
            'name': 'calendar', 'general_api': True, 'sources': ['main.phs'],
            'dependencies': {'runtime': {'modules': ['datetime']}},
        }))
        (calendar / 'main.phs').write_text('''$epoch int = dt_parse_iso_utc("2000-02-29T12:34:56Z");
if (is_success(dt_parse_iso_utc("2001-02-29T12:34:56Z"))) { return 1; }
echo dt_format_iso_utc($epoch);
''')
        record('calendar_run', [sdk / 'scpp', 'run', calendar, '--release'], b'2000-02-29T12:34:56Z')
    if all(records['datetime_' + key] == 0 for key in ('utc', 'clock', 'date', 'strtotime')):
        client('datetime', source / 'compiler/tests/fixtures/lowered_ir/datetime_module',
               expected=b'86400:x:0:1:86400')
    pcre2 = Path(__file__).with_name('pcre2.py').resolve()
    engine = work / 'pcre2'
    if record('pcre2_input', [sys.executable, '-B', pcre2, engine]):
        shutil.copyfile(engine / 'input.json', work / 'pcre2-input.json')
        if record('regex', ['php', sdk / 'publish_regex.php', '--pcre2-input=' + str(engine / 'input.json')],
                  env=os.environ | {'C_INCLUDE_PATH': str(engine)}):
            record('pcre2_notice', [sys.executable, '-B', pcre2, sdk, engine])
            client('callbacks', fixtures / 'regex/general_callback_table', expected=None)
    if publish('io'):
        client('unix', fixtures / 'io_unix_endpoint', ['peer.sock'])
    if publish('process_peak_rss', '--activate'):
        record('process_run', [sys.executable, '-B', Path(__file__).with_name('process.py').resolve(),
                               sdk, fixtures, work / 'process-tests'])
    xcode = ['xcrun', '--sdk', 'macosx', 'clang', '-target', 'arm64-apple-macosx15.0.0',
             '-std=c17', '-Wall', '-Wextra', '-Werror']
    if record('child_link', [*xcode, runtime / 'process/child.c', Path(__file__).with_name('process_group.c').resolve(),
                             '-o', work / 'child-host']):
        record('child_host', [work / 'child-host'])
    failure = Path(__file__).with_name('child_failure.c').resolve()
    if record('child_failure_link', [*xcode, '-I', runtime / 'process', failure, '-o', work / 'child-failure']):
        scratch = work / 'private child files'
        scratch.mkdir()
        record('child_failure', [work / 'child-failure', scratch / 'missing-program'],
               env=os.environ | {'TMPDIR': str(scratch)})
        if any(scratch.iterdir()):
            raise RuntimeError('A failed child launch retained private files')
    if record('unix_link', [*xcode, runtime / 'io/unix_endpoint.c', Path(__file__).with_name('unix.c').resolve(),
                            '-o', work / 'unix-host']):
        record('unix_host', [work / 'unix-host'], b'Darwin Unix endpoint lifecycle verified\n')
    curl = runtime / 'curl'
    if record('curl_link', [*xcode, curl / 'lifecycle.c', curl / 'capture.c', curl / 'link_probe.c',
                            '-lcurl', '-o', work / 'curl-host']):
        record('curl_dependencies', ['xcrun', 'otool', '-L', work / 'curl-host'])
        record('curl_host', [work / 'curl-host'], b'')
    if publish('curl', '--activate'):
        client('lifecycle', fixtures / 'curl', ['witness'],
               expected=b'curl text option contains NUL|invalid or closed curl handle|verified')
        (work / 'payload').write_bytes(b'capture\0binary\0with heap payload across detached sources')
        (work / 'empty').touch()
        urls = [(work / file).as_uri() for file in ('payload', 'absent', 'empty')]
        client('transfer', fixtures / 'curl/transfer', urls, expected=None)
    if publish('mysqli', '--activate'):
        mysql = work / 'offline-mysql'
        mysql.mkdir()
        shutil.copyfile(fixtures / 'mysqli/module.json', mysql / 'module.json')
        (mysql / 'main.phs').write_text(r'''$db = new mysqli("invalid\0host", "", "", "", 0, "");
if ($db->connect_errno === 0 || $db->connect_error !== "invalid connection arguments") { return 1; }
echo "verified";
''')
        record('mysqli_run', [sdk / 'scpp', 'run', mysql, '--release'], b'verified')
    desktop = Path(__file__).with_name('desktop_client.py').resolve()
    for module, option in [('ui', '--activate'), ('webview', '--activate-webview')]:
        if publish(module, option, script='ui'):
            record(module + '_run', [sys.executable, '-B', desktop, sdk, fixtures / module, work / (module + '-client')])
    if publish('fcgi', '--activate'):
        fcgi = Path(__file__).with_name('fcgi.py').resolve()
        record('fcgi_run', [sys.executable, '-B', fcgi, sdk, fixtures / 'fcgi', work / 'fcgi-client',
                            '/opt/homebrew/opt/fcgi/bin/cgi-fcgi'])
    publishers = ('json_document', 'json_reader', 'datetime_utc', 'datetime_clock', 'datetime_date',
                  'datetime_strtotime', 'regex', 'io', 'process_peak_rss', 'curl', 'mysqli', 'ui', 'webview', 'fcgi')
    if all(records.get(key) == 0 for key in publishers):
        client('selection', fixtures / 'wide_selection', expected=b'wide selection verified')
        installed = work / 'Wide SDK'
        command = ['bash', runtime / 'stage.sh', installed, '--target=macos-arm64', '--boxed-sdk', '--wide',
                   '--cooperative-async', '--pcre2-input=' + str(engine / 'input.json'), '--threaded-workers']
        if record('ordinary_install', command, env=os.environ | {'C_INCLUDE_PATH': str(engine)}, timeout=240):
            record('ordinary_system_error', [sys.executable, '-B', fixtures / 'platform/check_system_error.py', installed])
            record('ordinary_platform', [sys.executable, '-B', fixtures / 'platform/check_observation.py', installed])
            record('ordinary_capability', [sys.executable, '-B', fixtures / 'platform/check_webview.py', installed])
            record('ordinary_notice', [sys.executable, '-B', pcre2, installed, engine])
            record('ordinary_selection', [sys.executable, '-B', fixtures / 'wide_selection/check.py',
                                          installed, work / 'wide-selection'])
    shutil.copyfile(sdk / 'runtime_2/module.json', work / 'catalog.json')
    if any(records.values()):
        print('Wide publication incomplete', flush=True)
        return 1
    return 0


if __name__ == '__main__':
    os.environ.update(SCPP_PHP_EXECUTABLE='php', XDEBUG_MODE='off', TZ='UTC')
    sys.exit(inventory(*(Path(arg).resolve() for arg in sys.argv[1:])))
