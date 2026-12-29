"""Check direct cursor echo and cleanup through both stdout policies."""
import argparse
import json
import os
from pathlib import Path
import subprocess


SOURCE = '''
function producer(int $n): Iterator<int> {
    try {
        echo "broken";
        yield $n;
    } finally { echo "producer|"; }
}
try {
    foreach (producer(9) as $value) { echo $value,"|"; }
} finally { echo "caller|"; }
'''


def verify(sdk, work):
    work.mkdir()
    hook = work/'short-write.so'
    subprocess.run(['clang', '-std=c17', '-Wall', '-Wextra', '-Werror', '-fPIC', '-shared',
                    Path(__file__).with_name('ordering_interpose.c'), '-o', hook], check=True)
    env = dict(os.environ, LD_PRELOAD=str(hook), SCPP_FORCE_SHORT_ECHO='1')
    for profile in ('plain', 'buffered'):
        app = work/profile
        app.mkdir()
        (app/'main.phs').write_text(SOURCE)
        metadata = dict(name='cursor_echo', general_api=True)
        if profile == 'buffered':
            metadata['dependencies'] = {'runtime': {'modules': ['io']}}
        (app/'module.json').write_text(json.dumps(metadata))
        for mode in ('debug', 'release'):
            flags = ['--release'] if mode == 'release' else []
            built = subprocess.run([sdk/'scpp', 'build', *flags, app], check=True, capture_output=True, timeout=15)
            executable = Path(built.stdout.decode().strip())
            result = subprocess.run([executable], capture_output=True, timeout=5)
            assert (result.returncode, result.stdout, result.stderr) == (0, b'broken9|producer|caller|', b''), result
            if profile == 'buffered':
                failure = subprocess.run([executable], capture_output=True, timeout=5, env=env)
                assert (failure.returncode, failure.stdout, failure.stderr) == (
                    1, b'brproducer|caller|', b'echo: stdout write failed\n'), failure
            print(f'{mode} {profile} cursor echo passed', flush=True)


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('sdk', type=Path)
    parser.add_argument('work', type=Path)
    args = parser.parse_args()
    verify(args.sdk.resolve(), args.work.resolve())
