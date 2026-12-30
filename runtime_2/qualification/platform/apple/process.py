"""Check the staged process module against unchanged managed-child and channel clients."""
import json
from pathlib import Path
import shutil
import subprocess
import sys


def check(sdk, fixtures, work):
    work.mkdir()

    def run(app, args, expected, diagnostic=b''):
        result = subprocess.run([sdk / 'scpp', 'run', app, '--release', '--', *args], cwd=work,
                                capture_output=True, timeout=30)
        if (result.returncode, result.stdout, result.stderr) != (0, expected, diagnostic):
            raise SystemExit(f'Unexpected process observation {result}')
        print(app.name, 'verified', flush=True)

    def project(kind):
        source = fixtures / ('process_' + kind)
        app = work / kind
        app.mkdir()
        for file in ('main.phs', 'module.json'):
            shutil.copyfile(source / file, app / file)
        return app

    rss = work / 'rss'
    rss.mkdir()
    (rss / 'module.json').write_text(json.dumps({
        'name': 'memory', 'sources': ['main.phs'], 'dependencies': {'runtime': {'modules': ['process']}},
    }))
    (rss / 'main.phs').write_text('''$current = memory_get_usage();
$peak = memory_get_peak_usage();
if ($current <= 0 || $peak <= 0 || $peak % 1024 !== 0 || $current % 1024 !== 0) { return 1; }
if (memory_get_usage(true) <= 0 || memory_get_peak_usage(false) <= 0) { return 2; }
echo "resident";
''')
    run(rss, [], b'resident')
    run(project('shell'), [], b'arg|literal stdout|A\0B|empty|16386', b'inherited stderr\n')
    driver = ['xcrun', '--sdk', 'macosx', 'clang', '-target', 'arm64-apple-macosx15.0.0'] if sys.platform == 'darwin' else ['clang']
    failures = []
    for kind, file in [('child', 'fixture.c'), ('channel', 'worker.c')]:
        source = fixtures / ('process_' + kind) / file
        helper = work / (kind + '-worker')
        subprocess.run([*driver, '-std=c17', '-Wall', '-Wextra', '-Werror', source, '-o', helper],
                       check=True, timeout=20)
        try:
            if kind == 'child':
                run(project(kind), [helper, work],
                    b'process_start/exec: No such file or directory|127|snapshot|timeout|stop')
            else:
                run(project(kind), ['duplex', helper, work], b'duplex|closed', b'inherited\n')
        except (SystemExit, subprocess.TimeoutExpired) as error:
            print(error, flush=True)
            failures.append(kind)
            if kind == 'child':
                trace = work / 'trace'
                trace.mkdir()
                shutil.copyfile(fixtures / 'process_child/module.json', trace / 'module.json')
                shutil.copyfile(Path(__file__).with_name('child_trace.phs'), trace / 'main.phs')
                result = subprocess.run([sdk / 'scpp', 'run', trace, '--release', '--', helper, work],
                                        cwd=work, capture_output=True, timeout=30)
                print('Managed process trace:', result, flush=True)
    if failures:
        raise SystemExit('Failed installed process checks: ' + ', '.join(failures))


if __name__ == '__main__':
    check(*(Path(arg).resolve() for arg in sys.argv[1:]))
