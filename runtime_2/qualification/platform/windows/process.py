"""Replay Windows child, duplex, fragment and shell behavior against a staged SDK."""

from pathlib import Path
import json
import os
import shutil
import subprocess
import sys
import tempfile


HERE = Path(__file__).resolve().parent
CASES = HERE.parents[1]


def run(command, work, expected=None, stderr=b''):
    result = subprocess.run(command, cwd=work, capture_output=True, timeout=60)
    assert result.returncode == 0 and result.stderr == stderr, (command, result)
    if expected is not None:
        assert result.stdout == expected, (command, result)
    return result.stdout.strip()


def check(sdk, work):
    php = Path(shutil.which('php.exe'))
    run([php, '-n', sdk / 'publish_process_peak_rss.php', '--activate'], work)
    worker = work / 'child worker.exe'
    bootstrap = r"""
namespace scpp\compiler;
$root = $argv[1] . '/compiler';
require_once "$root/boot.php";
require_once "$root/host/native_build.php";
require_once "$root/metadata/sdk_target.php";
require_once "$root/host/llvm_coff.php";
echo json_encode([...Llvm_Coff::header_flags(), ...Llvm_Coff::link_flags()], JSON_THROW_ON_ERROR);
"""
    flags = json.loads(run([php, '-n', '-r', bootstrap, sdk], work))
    run(['clang', '--target=x86_64-pc-windows-msvc19.33.0', '-march=x86-64-v2', '-Werror',
         '-Wall', '-Wextra', '-std=c17', '-O2', *flags, HERE / 'process_worker.c', '-o', worker], work)
    for name in ['child', 'channel', 'fragment', 'shell']:
        app = work / name
        app.mkdir()
        (app / 'module.json').write_text(json.dumps({
            'name': name, 'sources': ['main.phs'], 'general_api': True,
            'dependencies': {'runtime': {'modules': ['process']}},
        }))
        if name == 'shell':
            source = r'''$args = cli_arguments();
$value string = shell_exec("worker.exe shell");
echo $value;
$literal vector<string> = ["quote", "trailing \\", "a\\\"b", "é😀"];
$child process_handle = process_start($args[1], $literal, "", 2000);
$done bool = process_wait($child);
$result process_output = process_result($child);
if (!$done || $result->exit_code !== 0) return 90;
return 0;'''
        else:
            filename = 'failures.phs' if name == 'fragment' else 'main.phs'
            source = (CASES / ('process_' + name) / filename).read_text(encoding='utf-8')
            if name == 'child':
                source = source.replace('SystemErrorDomain::Posix', 'SystemErrorDomain::Win32')
            source = source.replace('"/bin/sleep"', '$exe' if name == 'child' else '$worker')
        (app / 'main.phs').write_text(source, encoding='utf-8')
    shutil.copyfile(worker, work / 'worker.exe')
    for scenario in ['valid_split', 'version', 'write_tail']:
        shutil.copyfile(CASES / 'process_fragment/worker.php', work / (scenario + '.php'))
    for profile, flags in [('debug', []), ('release', ['--release'])]:
        def build(name):
            exe = run([php, '-n', sdk / 'scpp', 'build', *flags, work / name], work)
            return Path(os.fsdecode(exe))
        run([build('child'), worker, work], work,
            b'process_start/exec: No such file or directory|127|snapshot|timeout|stop')
        print(profile, 'child capture and stop passed', flush=True)
        channel = build('channel')
        run([channel, 'duplex', worker, work], work, b'duplex|closed', b'inherited\n')
        run([channel, 'replace', worker, work], work, b'prior|closed')
        print(profile, 'duplex and replacement passed', flush=True)
        run([build('shell'), worker], work, b'A\0B\r\n' * 2049, b'inherited\n')
        print(profile, 'binary shell and literal quoting passed', flush=True)
        fragment = build('fragment')
        for scenario, expected in [('valid_split', b'valid'), ('version', b'process_fragment: unexpected worker version')]:
            run([fragment, php, work / (scenario + '.php'), scenario], work, expected)
        tail = run([fragment, php, work / 'write_tail.php', 'write_tail'], work)
        assert tail.endswith(b'tail\0marker|closed') and tail.count(b'x') >= 4085, tail
        print(profile, 'fragment protocol, bad version and tail passed', flush=True)


if __name__ == '__main__':
    if sys.platform != 'win32' or not __debug__ or len(sys.argv) != 2:
        raise SystemExit('Use Windows Python with an isolated staged SDK after text publication')
    with tempfile.TemporaryDirectory(prefix='scpp process ') as root:
        check(Path(sys.argv[1]).resolve(), Path(root))
