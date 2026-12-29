"""Check owned segment range replacement before ordinary joined worker admission."""

import argparse
from pathlib import Path
import shutil

from check import run
from check_record_parity import PROFILES, installed_build, native_build, transcript, write_fixture


MAIN = '''
$items vector<int> = [10, 20, 30, 40, 50, 60];
$range = partition(0);
$snapshot segment_range = $range;
$mode = cli_argc();
try {
    if ($mode === 2) { $range = partition(3); }
    if ($mode === 3) { replace_range($range, 3); }
    $range = partition(1);
    $copy = replace_value($range, 0);
    if ($range->offset !== 2 || $range->length !== 2) { return 7; }
    replace_range($range, 2);
    $empty = balanced_range(6, 8, 7);
    $results = parallel (workers: 3) {
        observe(segment($items, $snapshot));
        observe(segment($items, $copy));
        observe(segment($items, $range));
        observe(segment($items, $empty));
    };
    echo "|", $results[0], ":", $results[1], ":", $results[2], ":", $results[3];
} finally {
    echo "|", $range->offset, ":", $range->length, "|", $snapshot->offset, ":", $snapshot->length;
}
'''
WORKER = '''
function partition(int $part): segment_range {
    echo "R", $part;
    return balanced_range(6, 3, $part);
}
function replace_value(segment_range $range, int $part): segment_range {
    $range = partition($part);
    return $range;
}
function replace_range(segment_range &$range, int $part): void {
    $range = partition($part);
}
function observe(read_segment<int> $items): int {
    if (count($items) === 0) { return 0; }
    return $items[0];
}
'''
BAD_RANGE = b'balanced_range requires length >= 0, parts > 0 and 0 <= part < parts\n'
CASES = ((0, b'R0R1R0R2|10:10:50:0|4:2|0:2', b''),
         (1, b'R0R3|0:2|0:2', BAD_RANGE), (1, b'R0R3|0:2|0:2', BAD_RANGE))


def qualify(stage, work, checkout, archive, clang):
    work.mkdir(parents=True)
    sdk = Path(shutil.copytree(stage, work / 'sdk', symlinks=True))
    run(['php8.5', sdk / 'publish_text.php'])
    pin = run(['php8.5', sdk / 'publish_worker_probe.php', '--activate']).stdout.decode().strip()
    (sdk / 'workers').rename(work / 'detached workers')
    project = work / 'range_replacement'
    manifest = write_fixture(project, {'main.phs': MAIN, 'worker.phs': WORKER})
    native = native_build(checkout, archive, clang, manifest, work / 'native')
    for mode, flags in PROFILES:
        installed = installed_build(sdk, project, pin, mode, flags)
        for wait in ('active', 'sleep'):
            for count, expected in enumerate(CASES):
                arguments = ['arg'] * count
                assert transcript(native, arguments, wait) == expected, (wait, count)
                assert transcript(installed, arguments, wait) == expected, (mode, wait, count)
        print(f'{mode} range replacement, snapshot and failure preservation verified', flush=True)


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('stage', type=Path)
    parser.add_argument('work', type=Path)
    parser.add_argument('--native-checkout', type=Path, required=True)
    parser.add_argument('--native-archive', type=Path, required=True)
    parser.add_argument('--clang', default='clang++')
    args = parser.parse_args()
    qualify(args.stage.resolve(), args.work.resolve(), args.native_checkout.resolve(), args.native_archive.resolve(), args.clang)
