"""Check installed canonical vector grants using the published segment_range."""
import argparse
import json
from pathlib import Path
import shutil
import tempfile

from check import run


SOURCE = """$mode = cli_argc() - 1;
$items vector<int> = [4,8,12,16,20,24];
$calls = 0;
$parts = 5;
if ($mode === 3) {$parts = 0;}
$from = window_for(6,6,5);
$named segment_range = $from;
$prior vector<int> = [99];
try {
    $prior = parallel (workers: 4) {
        job (each: $i in 0 ..< $parts, workers: 2,
             write: $a = segment($items, balanced_range(
                 part: mark($calls,1,pick($i,$mode)),
                 length: mark($calls,2,width($i,$mode)),
                 parts: mark($calls,3,6)))) {
            $a[0] = $a[0] + $i;
            return $a[0];
        }
        increment(segment($items,$named));
    };
} finally {
    echo $calls,"|",$items[0],":",$items[1],":",$items[2],":",$items[3],":",$items[4],":",$items[5],
         "|",count($prior),":",$prior[0],"|",range_end($named);
}
"""

WORKER = """function window_for(int $size, int $parts, int $part): segment_range {
    return balanced_range(part: $part, length: $size, parts: $parts);
}
function range_end(segment_range $window): int {
    return $window->offset + $window->length;
}
function increment(segment<int> $cell): int {$cell[0] = $cell[0] + 1; return $cell[0];}
function mark(int &$calls, int $tag, int $value): int {
    $calls += 1;
    echo $tag;
    return $value;
}
function pick(int $i, int $mode): int {
    if ($i === 4 && $mode === 1) {return 6;}
    return $i;
}
function width(int $i, int $mode): int {
    if ($i === 4 && $mode === 2) {return 60;}
    return 6;
}
"""

LATE_BACKING = """function grow(vector<int> &$items,int &$calls): segment_range {
    $calls += 1;
    $items[]=12;
    return balanced_range(count($items),3,2);
}
function observe(read_segment<int> $a): int {return $a[0];}
$items vector<int> = [4,8];
$calls = 0;
$first = balanced_range(3,3,0);
$out = mt_join(increment(segment($items,$first)),observe(segment($items,grow($items,$calls))));
echo $calls,":",$out[0],":",$out[1],":",$items[2];
"""

GEOMETRY = """function observe_empty(read_segment<int> $a): int {return count($a);}
$first = balanced_range(10,3,0);
$mid = balanced_range(10,3,1);
$last = balanced_range(10,3,2);
$total = 9223372036854775807;
$large = balanced_range($total,$total,$total-1);
$zero = balanced_range(1,3,2);
$items vector<int> = [1];
$out = mt_join(observe_empty(segment($items,$zero)));
echo $first->offset,":",$first->length,"|",$mid->offset,":",$mid->length,"|",$last->offset,":",$last->length,
     "|",$large->offset,":",$large->length,"|",$zero->offset,":",$zero->length,":",$out[0];
"""

DIAGNOSTIC = b'balanced_range requires length >= 0, parts > 0 and 0 <= part < parts\n'


def check(stage, work):
    stage = Path(shutil.copytree(stage, work / 'installation', symlinks=True))
    run(['php8.5', stage / 'publish_text.php'])
    app = work / 'consumer'
    app.mkdir()
    module = app / 'module.json'
    module.write_text(json.dumps(dict(name='consumer', general_api=True, entry='main.phs',
                                      sources=['main.phs', 'worker.phs'])))
    source = app / 'main.phs'
    source.write_text(SOURCE)
    (app / 'worker.phs').write_text(WORKER)
    build = ['php8.5', stage / 'scpp', 'build', app]
    denied = run(build, check=False)
    assert denied.returncode and b'Unknown' in denied.stderr and b'segment_range' in denied.stderr, denied
    run(['php8.5', stage / 'publish_worker_probe.php', '--activate'])
    (stage / 'workers').rename(work / 'removed-sources')
    run(build)

    product = app / '.scpp/debug/compiler/native/program'
    observations = [
        (0, b'12312312312312315|4:9:14:19:24:25|6:4|6', b''),
        (1, b'12312312312312315|4:8:12:16:20:24|1:99|6', DIAGNOSTIC),
        (1, b'12312312312312315|4:8:12:16:20:24|1:99|6', b'Segment bounds\n'),
        (0, b'0|4:8:12:16:20:25|1:25|6', b''),
    ]
    for mode in ('sleep', 'active'):
        for count, desired in enumerate(observations):
            result = run([product, *['arg'] * count], check=False, env={'SCPP_MT_WAIT': mode})
            assert (result.returncode, result.stdout, result.stderr) == desired, (mode, count, result)
        print(f'{mode}: repeated range grants, ordered named operands, late validation and preserved destination',
              flush=True)
    generated = app / '.scpp/debug/compiler/generated'
    manifest = json.loads((generated / 'llvm-manifest.json').read_text())
    assert len(manifest['link_inputs']) == 1
    assert not any(manifest[key] for key in ('support_sources', 'native_sources', 'helper_calls', 'bindings'))
    libraries = run(['readelf', '-d', product]).stdout
    assert libraries.count(b'(NEEDED)') == 1 and b'[libc.so.6]' in libraries

    launch = ['php8.5', stage / 'scpp', 'run', app]
    source.write_text(LATE_BACKING)
    result = run(launch, env={'SCPP_MT_WAIT': 'sleep'})
    assert result.stdout == b'1:5:12:12' and not result.stderr, result
    source.write_text(GEOMETRY)
    result = run(launch)
    assert result.stdout == b'0:4|4:3|7:3|9223372036854775806:1|1:0:0' and not result.stderr, result
    for args in ('-1,2,0', '1,0,0', '1,-2,0', '1,2,-1', '1,2,2'):
        source.write_text(f'$range=balanced_range({args}); echo $range->offset;')
        result = run(launch, check=False)
        assert (result.returncode, result.stdout, result.stderr) == (1, b'', DIAGNOSTIC), result
    source.write_text('$range=balanced_range(4,2,0); $range->length=3;')
    readonly = run(build, check=False)
    assert readonly.returncode and b'Cannot modify a segment_range field' in readonly.stderr, readonly
    source.write_text('$items vector<int> = [1]; parallel (workers: 1) {increment(segment($items,0));};')
    invalid = run(build, check=False)
    assert invalid.returncode and b'Expected a segment_range value' in invalid.stderr, invalid
    print('late backing growth, boundaries through INT64_MAX, trailing empties and range denials', flush=True)


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('stage', type=Path)
    args = parser.parse_args()
    with tempfile.TemporaryDirectory(prefix='scpp-installed-worker-range-') as name:
        check(args.stage.resolve(), Path(name))
