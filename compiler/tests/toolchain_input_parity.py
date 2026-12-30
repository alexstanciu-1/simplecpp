"""Run from a configured checkout with the baseline checkout as the sole argument."""
import json
from pathlib import Path
import subprocess
import sys
import tempfile

ROOT = Path(__file__).resolve().parents[2]
FACTS = ROOT/'build/clang/native-layout/facts.json'
PHP = r'''
require $argv[1].'/compiler/boot.php';
require $argv[1].'/compiler/host/native_build.php';
use scpp\compiler\Native_Build;
try {
    $config = Native_Build::configuration($argv[2], false);
    $view = Native_Build::run($argv[3], $argv[4], $config, true);
    echo serialize($view);
} catch (RuntimeException $error) {
    fwrite(STDERR,$error->getMessage());
    exit(1);
}
'''


def verify(old, work):
    app = work/'app'
    app.mkdir()
    (app/'module.json').write_text('{}')
    (app/'main.phs').write_text('return 0;')
    bundle, native, config = work/'bundle', work/'native', work/'toolchain.json'
    subprocess.run(['php', ROOT/'compiler/main.php', 'project', app, FACTS, bundle, '--ir-cpp'],
                   check=True, capture_output=True)
    required = dict(cxx='clang++', flags=['-std=c++23'])
    cases = [
        (required, None),
        ({**required, **dict.fromkeys(['jobs', 'python', 'cache', 'link_flags', 'ninja'])}, None),
        ({**required, 'flags': ['-DFOO=1', '-DFOO=2', '-DFOO=1'], 'link_flags': ['-pthread', '-pthread'],
          'jobs': 1024, 'cache': 'local cache'}, None),
        ({**required, 'jobs': 1}, None),
        (None, 'Expected native toolchain configuration object'),
        ({}, 'Expected string list: flags'),
        ({'flags': []}, 'Expected nonempty single-line string: cxx'),
        ({**required, 'cxx': None}, 'Expected nonempty single-line string: cxx'),
        ({**required, 'flags': None}, 'Expected string list: flags'),
        ({**required, 'unknown': True}, 'Unknown native toolchain configuration field'),
        ({**required, 'jobs': 0}, 'Native jobs must be in 1..1024'),
        ({**required, 'jobs': 1025}, 'Native jobs must be in 1..1024'),
        ({**required, 'jobs': '4'}, 'Native jobs must be in 1..1024'),
        ({**required, 'cache': ''}, 'Expected nonempty single-line string: cache'),
        ({**required, 'flags': {'key': 'value'}}, 'Expected string list: flags'),
        ({**required, 'link_flags': [None]}, 'Expected nonempty single-line string: link_flags'),
        ({**required, 'python': 'one\ntwo'}, 'Expected nonempty single-line string: python'),
    ]
    for flag in ('-include-pch', '-include-pch=file', '-fpch-preprocess'):
        cases.append(({**required, 'flags': [flag]}, 'Remove explicit PCH flags when using compiler-managed private headers'))
    for fields, error in cases:
        config.write_text(json.dumps(fields))
        results = []
        for root in (old, ROOT):
            p = subprocess.run(['php', '-r', PHP, root, config, bundle, native], capture_output=True, timeout=15)
            assert p.returncode == int(error is not None), (fields, p.stderr)
            assert p.stderr.decode() == (error or ''), (fields, p.stderr)
            # The graph embeds the checkout's qualification script path.
            graph = None if error else (native/'build.ninja').read_bytes().replace(
                str(root/'tools/layout_probe/qualification.py').encode(), b'QUALIFICATION_SCRIPT')
            results.append((p.returncode, p.stdout, p.stderr, graph))
        assert results[0] == results[1], fields
    for raw, message in [(None, f'Cannot read native toolchain configuration: {config}'),
                         ('{bad', 'Invalid native toolchain configuration: Syntax error')]:
        if raw is None:
            config.unlink()
        else:
            config.write_text(raw)
        for root in (old, ROOT):
            p = subprocess.run(['php', '-r', PHP, root, config, bundle, native], capture_output=True, timeout=15)
            assert (p.returncode, p.stdout, p.stderr) == (1, b'', message.encode()), p

    # A bad toolchain file is now rejected before project preparation publishes any output.
    config.write_text(json.dumps({**required, 'jobs': 0}))
    rejected = work/'rejected'
    p = subprocess.run(['php', ROOT/'compiler/main.php', 'build', app, FACTS, rejected, native, config],
                       capture_output=True, timeout=15)
    assert (p.returncode, p.stdout, p.stderr) == (1, b'', b'Native jobs must be in 1..1024\n'), p
    assert not rejected.exists()
    retained = r'''
    require $argv[1].'/compiler/boot.php';
    require $argv[1].'/compiler/host/native_build.php';
    $flag = '-DONE'; $raw = ['cxx'=>'clang++','flags'=>[&$flag]];
    $config = scpp\compiler\native_toolchain_configuration::from_fields($raw);
    $flag = '-include-pch';
    if ($config->flags !== ['-DONE'] || $config->jobs !== 4 || $config->cache !== null ||
        $config->link_flags !== [] || $config->python !== 'python3' || $config->ninja !== 'ninja') exit(1);
    for ($i=0; $i<2; ++$i) {
        scpp\compiler\Native_Build::report($argv[2], $argv[3], $config, true);
        if (!str_contains(file_get_contents($argv[3].'/build.ninja'), '-DONE')) exit(2);
    }
    '''
    subprocess.run(['php', '-r', retained, ROOT, bundle, native], check=True, timeout=15)
    print(f'{len(cases) + 2} baseline comparisons passed, including graph bytes and error text. Retained configuration passed twice.')


if __name__ == '__main__':
    with tempfile.TemporaryDirectory() as tmp:
        verify(Path(sys.argv[1]).resolve(), Path(tmp))
