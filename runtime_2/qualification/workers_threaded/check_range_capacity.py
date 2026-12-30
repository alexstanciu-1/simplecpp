"""Compare available pool capacity for fixed and repeated joined range grants."""

import argparse
from pathlib import Path
import re
import shutil

from check import run
from check_record_parity import PROFILES, installed_build, native_build, write_fixture


HERE = Path(__file__).parent
MAIN = '''
$item Row;
$item->n = 9;
$rows vector<Row> = [$item, $item, $item];
$table hash<Row,string> = ['a'=>$item,'b'=>$item,'c'=>$item];
$alias = &$rows;
$prior vector<int> = [99];
$mode = cli_argc();
$part = $mode === 2 ? 0 : 2;
$extent = $mode === 3 ? 9 : 3;
try {
    if ($mode === 4) {
        $prior = parallel {
            job (each: $i in 0 ..< 2, write: $slice = segment($alias, coordinates("R", 3, $i))) { return update($slice); }
            observe(segment($table, coordinates("Y", 3, 0)));
        };
    } else {
        $prior = parallel {
            update(segment($rows, coordinates("X", 3, 0)));
            job (read: $slice = segment($table, coordinates("Y", 3, 0))) { return observe($slice); }
            update(segment($alias, coordinates("Z", $extent, $part)));
        };
    }
} finally {
    echo "|", count($prior), ":", $prior[0], "|", $rows[0]->n, ":", $rows[1]->n, ":", $rows[2]->n, "|", $table['a']->n;
}
'''
WORKER = '''
data struct Row { public int $n; }
function update(segment<Row> $slice): int {
    $slice[0]->n += 2;
    return $slice[0]->n;
}
function observe(read_hash_segment<Row,string> $slice): int {
    foreach ($slice as $key => $row) {
        if ($key === 'a') { return $row->n; }
    }
    return 0;
}
function coordinates(string $tag, int $slots, int $part): segment_range {
    echo $tag;
    return balanced_range($slots, 3, $part);
}
'''
CASES = (
    (0, b'XYZ|3:11|11:9:11|9', b'', 3),
    (1, b'XYZ|1:99|9:9:9|9', b'Overlapping exclusive segments\n', 0),
    (1, b'XYZ|1:99|9:9:9|9', b'Segment bounds\n', 0),
    (0, b'RRY|3:11|11:11:9|9', b'', 3),
)


def observe(program, observer, wait, online, count, expected):
    code, stdout, diagnostic, jobs = expected
    result = run([program, *['arg'] * count], check=False,
                 env={'SCPP_MT_WAIT': wait, 'LD_PRELOAD': str(observer), 'SCPP_POOL_TEST_ONLINE': str(online)})
    starts = re.findall(rb'^started (\d+)$', result.stderr, re.MULTILINE)
    joins = re.findall(rb'^joined (\d+)$', result.stderr, re.MULTILINE)
    workers = max(0, min(jobs, max(2, online)) - 1)
    assert len(starts) == workers and set(starts) == set(joins) and len(joins) == workers, (program, wait, online, count, result)
    remaining = re.sub(rb'^(?:(?:started|joined) \d+|parked)\n', b'', result.stderr, flags=re.MULTILINE)
    assert (result.returncode, result.stdout, remaining) == (code, stdout, diagnostic), (program, wait, online, count, result)


def qualify(stage, work, checkout, archive, clang):
    work.mkdir(parents=True)
    sdk = Path(shutil.copytree(stage, work / 'sdk', symlinks=True))
    run(['php8.5', sdk / 'publish_text.php'])
    pin = run(['php8.5', sdk / 'publish_worker_probe.php', '--activate']).stdout.decode().strip()
    (sdk / 'workers').rename(work / 'detached workers')
    project = work / 'fixed_range_cap'
    manifest = write_fixture(project, {'main.phs': MAIN, 'worker.phs': WORKER})
    native = native_build(checkout, archive, clang, manifest, work / 'native')
    observer = work / 'observer.so'
    run([clang, '-x', 'c', '-std=c17', '-Wall', '-Wextra', '-Werror', '-fPIC', '-shared',
         HERE / 'availability_observer.c', HERE / 'reuse_observer.c', '-o', observer])
    for mode, flags in PROFILES:
        installed = installed_build(sdk, project, pin, mode, flags)
        for wait in ('active', 'sleep'):
            for online in (4, 1, -1):
                for count, expected in enumerate(CASES):
                    observe(native, observer, wait, online, count, expected)
                    observe(installed, observer, wait, online, count, expected)
        print(f'{mode} fixed and repeated range capacity, fallback and admission rollback verified', flush=True)


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('stage', type=Path)
    parser.add_argument('work', type=Path)
    parser.add_argument('--native-checkout', type=Path, required=True)
    parser.add_argument('--native-archive', type=Path, required=True)
    parser.add_argument('--clang', default='clang++')
    args = parser.parse_args()
    qualify(args.stage.resolve(), args.work.resolve(), args.native_checkout.resolve(), args.native_archive.resolve(), args.clang)
