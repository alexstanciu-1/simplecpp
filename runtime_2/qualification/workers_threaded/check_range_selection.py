"""Check selected segment range delivery before ordinary joined worker admission."""

import argparse
from pathlib import Path
import shutil

from check import run
from check_record_parity import PROFILES, installed_build, native_build, transcript, write_fixture


MAIN = '''
$items vector<int> = [10, 20, 30, 40, 50, 60];
$range = partition("I", 0);
$results vector<int> = [99];
$mode = cli_argc();
try {
    $range = selected_range($mode !== 2, $mode === 3 ? 3 : 1);
    $matched = match (mark_mode($mode)) {
        1 => partition("A", 1),
        2, 4 => partition("B", 2),
        default => throw new Exception("range selection stopped"),
    };
    $results = parallel (workers: 3) {
        increment(segment($items, partition("X", 0)));
        observe(segment($items, choose($mode !== 2)
            ? partition("Y", $mode === 4 ? 3 : 2) : partition("Z", 1)));
        observe(segment($items, $matched));
    };
    echo "|", $results[0], ":", $results[1], ":", $results[2];
} finally {
    echo "|", $range->offset, ":", $range->length, "|", $items[0], ":", $results[0];
}
'''
WORKER = '''
function choose(bool $flag): bool { echo "C"; return $flag; }
function mark_mode(int $mode): int { echo "M"; return $mode; }
function partition(string $tag, int $part): segment_range {
    echo $tag;
    return balanced_range(6, 3, $part);
}
function selected_range(bool $flag, int $part): segment_range {
    return choose($flag) ? partition("T", $part) : partition("F", 2);
}
function increment(segment<int> $slice): int {
    $slice[0] = $slice[0] + 1;
    return $slice[0];
}
function observe(read_segment<int> $slice): int { return $slice[0]; }
'''
BAD_RANGE = b'balanced_range requires length >= 0, parts > 0 and 0 <= part < parts\n'
CASES = (
    (0, b'ICTMAXCY|11:50:30|2:2|11:11', b''),
    (0, b'ICFMBXCZ|11:30:50|4:2|11:11', b''),
    (1, b'ICT|0:2|10:99', BAD_RANGE),
    (1, b'ICTMBXCY|2:2|10:99', BAD_RANGE),
    (1, b'ICTM|2:2|10:99', b'range selection stopped\n'),
)


def qualify(stage, work, checkout, archive, clang):
    work.mkdir(parents=True)
    sdk = Path(shutil.copytree(stage, work / 'sdk', symlinks=True))
    run(['php8.5', sdk / 'publish_text.php'])
    pin = run(['php8.5', sdk / 'publish_worker_probe.php', '--activate']).stdout.decode().strip()
    (sdk / 'workers').rename(work / 'detached workers')
    project = work / 'range_selection'
    manifest = write_fixture(project, {'main.phs': MAIN, 'worker.phs': WORKER})
    native = native_build(checkout, archive, clang, manifest, work / 'native')
    for mode, flags in PROFILES:
        installed = installed_build(sdk, project, pin, mode, flags)
        for wait in ('active', 'sleep'):
            for count, expected in enumerate(CASES):
                arguments = ['arg'] * count
                actual = transcript(native, arguments, wait)
                assert actual == expected, ('native', wait, count, actual)
                actual = transcript(installed, arguments, wait)
                assert actual == expected, (mode, wait, count, actual)
        print(f'{mode} selected ranges, effect order and failure preservation verified', flush=True)


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('stage', type=Path)
    parser.add_argument('work', type=Path)
    parser.add_argument('--native-checkout', type=Path, required=True)
    parser.add_argument('--native-archive', type=Path, required=True)
    parser.add_argument('--clang', default='clang++')
    args = parser.parse_args()
    qualify(args.stage.resolve(), args.work.resolve(), args.native_checkout.resolve(), args.native_archive.resolve(), args.clang)
