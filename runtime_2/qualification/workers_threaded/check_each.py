"""Run bounded installed Runtime 2 each-batch qualification without native support."""
import argparse
import json
from pathlib import Path
import shutil
import tempfile

from check import run


SOURCE = """function step(segment<int> $cell): int {$cell[0] = $cell[0] + 1; return $cell[0];}
function mark(int &$calls, int $tag, int $value): int {
    $calls += 1;
    echo $tag, ";";
    return $value;
}
function route(int &$offset, vector<int> &$backing, int $i, int $mode): int {
    $offset = $i;
    if ($i === 2) {
        if ($mode === 2) { $offset = 0; }
        if ($mode === 6) { $offset = 3; }
        if ($mode === 7) { $backing = [40,80,120]; }
        if ($mode === 8) { throw new Exception("snapshot stopped"); }
    }
    return $mode;
}
$mode = cli_argc() - 1;
$items vector<int> = [4,8,12];
$alias = &$items;
$bonus vector<int> = [2];
$out vector<int> = [99];
$calls = 0;
$offset = 0;
$parts = 3;
if ($mode === 1 || $mode === 5 || $mode === 9) { $parts = 0; }
if ($mode === 4) { $parts = -1; }
$limit = $mode === 5 ? 0 : 2;
try {
    $out = parallel (workers: CAP) {
        SIBLING
        job (each: $i in 0 ..< mark($calls, 1, $parts), workers: mark($calls, 2, $limit),
             value: $scenario = route($offset, $items, $i, $mode),
             write: $cell = segment($alias, $offset, 1),
             value: $delta = mark($calls, 20 + $i, 1)) {
            $cell[0] = $cell[0] + $delta;
            if ($scenario === 3 && $i < 2) {return $cell[1];}
            return $cell[0] + $i * 100;
        }
    };
    foreach ($out as $value) {echo $value, ",";}
} finally {
    echo "|", $items[0], ",", $items[1], ",", $items[2], ":", $bonus[0],
         ":", count($out), ":", $calls;
}
"""

EXPECTED = [
    (0, b'1;2;20;21;22;3,5,109,213,|5,9,13:3:4:5', b''),
    (0, b'1;2;3,|4,8,12:3:1:2', b''),
    (1, b'1;2;20;21;22;|4,8,12:2:1:5', b'Overlapping exclusive segments\n'),
    (1, b'1;2;20;21;22;|5,9,13:3:1:5', b'Segment index\n'),
    (1, b'1;|4,8,12:2:1:1', b'each bound must be nonnegative\n'),
    (1, b'1;2;|4,8,12:2:1:2', b'Job workers must be positive\n'),
    (1, b'1;2;20;21;22;|4,8,12:2:1:5', b'Segment bounds\n'),
    (0, b'1;2;20;21;22;3,41,181,321,|41,81,121:3:4:5', b''),
    (1, b'1;2;20;21;|4,8,12:2:1:4', b'snapshot stopped\n'),
]


def check(stage, work):
    stage = Path(shutil.copytree(stage, work / 'installation', symlinks=True))
    run(['php8.5', stage / 'publish_text.php'])
    run(['php8.5', stage / 'publish_worker_probe.php', '--activate'])
    (stage / 'workers').rename(work / 'removed-sources')
    app = work / 'consumer'
    app.mkdir()
    (app / 'module.json').write_text(json.dumps(
        dict(name='consumer', general_api=True, entry='main.phs', sources=['main.phs'])))
    source = app / 'main.phs'
    build = ['php8.5', stage / 'scpp', 'build', app]
    product = app / '.scpp/debug/compiler/native/program'
    for cap, waits in ((1, ['invalid']), (4, ['sleep', 'active'])):
        source.write_text(SOURCE.replace('CAP', str(cap)).replace('SIBLING', 'step(segment($bonus,0,1));'))
        run(build)
        for wait in waits:
            for mode, expected in enumerate(EXPECTED):
                result = run([product, *['arg'] * mode], check=False, env={'SCPP_MT_WAIT': wait})
                assert (result.returncode, result.stdout, result.stderr) == expected, (cap, wait, mode, result)
            print(f'cap {cap}, {wait}: {len(EXPECTED)} cases', flush=True)
    uncapped = SOURCE.replace(' (workers: CAP)', '').replace('workers: mark($calls, 2, $limit),', '')
    source.write_text(uncapped.replace('SIBLING', 'step(segment($bonus,0,1));'))
    run(build)
    result = run([product], env={'SCPP_MT_WAIT': 'sleep'})
    assert result.stdout == b'1;20;21;22;3,5,109,213,|5,9,13:3:4:4' and not result.stderr, result

    source.write_text(SOURCE.replace('CAP', '4').replace('SIBLING', ''))
    run(build)
    empty = run([product, *['arg'] * 9], env={'SCPP_MT_WAIT': 'invalid'})
    assert empty.stdout == b'1;2;|4,8,12:2:0:2' and not empty.stderr, empty
    generated = app / '.scpp/debug/compiler/generated'
    manifest = json.loads((generated / 'llvm-manifest.json').read_text())
    assert not any(manifest[key] for key in ('support_sources', 'native_sources', 'bindings', 'helper_calls'))
    assert len(manifest['link_inputs']) == 1
    print('zero-job group skips dispatch and wait lookup', flush=True)

    huge = SOURCE.replace('CAP', '4').replace('SIBLING', '')
    source.write_text(huge.replace('$parts = 3;', '$parts = 9223372036854775807;'))
    run(build)
    overflow = run([product], check=False, env={'SCPP_MT_WAIT': 'invalid'})
    assert (overflow.returncode, overflow.stdout, overflow.stderr) == (
        1, b'1;2;20;|4,8,12:2:1:3', b'allocation_failed\n'), overflow
    print('oversized typed snapshot fails before any worker dispatch', flush=True)


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('stage', type=Path)
    args = parser.parse_args()
    with tempfile.TemporaryDirectory(prefix='scpp-installed-worker-each-') as name:
        check(args.stage.resolve(), Path(name))
