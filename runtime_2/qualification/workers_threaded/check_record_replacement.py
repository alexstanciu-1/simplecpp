"""Check whole-record replacement in existing writable vector segment slots."""

import argparse
from pathlib import Path
import shutil

from check import run
from check_record_parity import PROFILES, installed_build, native_build, transcript, write_fixture


MAIN = '''
$one Row;
$one->mark->code = (int8)-1;
$one->mark->id = 10;
$two Row;
$two->mark->code = (int8)19;
$two->mark->id = 20;
$two->ready = true;
$rows vector<Row> = [$one, $two];
$alias = &$rows;
$snapshot vector<Row> = $rows;
$trace vector<int> = [0];
$prior vector<int> = [99];
$mode = cli_argc();
$left = $mode === 2 ? 1 : 0;
$right = $mode === 3 ? 1 : 0;
$source = $mode === 4 ? 0 : 1;
try {
    if ($mode === 5) { $prior = parallel { self_copy(segment($rows, 0, 1)); }; }
    else {
        $prior = parallel (workers: 3) {
            job (write: $a = segment($rows, 0, 1), read: $b = segment($alias, $source, 1), write: $effects = segment($trace, 0, 1),
                 value: $i = $left, value: $j = $right) {
                return clone_row($a, $b, $effects, $i, $j);
            }
        };
    }
} finally {
    echo $trace[0], "|", (int)$rows[0]->mark->code, ":", $rows[0]->mark->id, ":", $rows[0]->ready,
         "|", (int)$rows[1]->mark->code, ":", $rows[1]->mark->id, ":", $rows[1]->ready,
         "|", $snapshot[0]->mark->id, "|", $prior[0];
}
'''
WORKER = '''
data struct Mark { public int8 $code; public int $id; }
data struct Row { public Mark $mark; public bool $ready = false; }
function mark_index(segment<int> $trace, int $digit, int $index): int {
    $trace[0] = $trace[0] * 10 + $digit;
    return $index;
}
function clone_row(segment<Row> $out, read_segment<Row> $in, segment<int> $trace, int $left, int $right): int {
    $out[mark_index($trace, 1, $left)] = $in[mark_index($trace, 2, $right)];
    return $out[0]->mark->id;
}
function self_copy(segment<Row> $rows): int {
    $rows[0] = $rows[0];
    return $rows[0]->mark->id;
}
'''
ORACLE = WORKER.replace('    $out[mark_index($trace, 1, $left)] = $in[mark_index($trace, 2, $right)];', '''
    $destination = mark_index($trace, 1, $left);
    if ($destination >= count($out)) { return $out[$destination]->mark->id; }
    $source = mark_index($trace, 2, $right);
    $code = $in[$source]->mark->code;
    $id = $in[$source]->mark->id;
    $ready = $in[$source]->ready;
    $out[$destination]->mark->code = $code;
    $out[$destination]->mark->id = $id;
    $out[$destination]->ready = $ready;
'''.strip('\n')).replace('    $rows[0] = $rows[0];', '')
CASES = (
    (0, b'12|19:20:true|19:20:true|10|20', b''),
    (1, b'1|-1:10:false|19:20:true|10|99', b'Segment index\n'),
    (1, b'12|-1:10:false|19:20:true|10|99', b'Segment index\n'),
    (1, b'0|-1:10:false|19:20:true|10|99', b'Overlapping read and write segments\n'),
    (0, b'0|-1:10:false|19:20:true|10|10', b''),
)


def qualify(stage, work, checkout, oracle_checkout, archive, clang):
    work.mkdir(parents=True)
    sdk = Path(shutil.copytree(stage, work / 'sdk', symlinks=True))
    run(['php8.5', sdk / 'publish_text.php'])
    pin = run(['php8.5', sdk / 'publish_worker_probe.php', '--activate']).stdout.decode().strip()
    (sdk / 'workers').rename(work / 'detached workers')
    project = work / 'record_slot_copy'
    manifest = write_fixture(project, {'main.phs': MAIN, 'worker.phs': WORKER})
    native = native_build(checkout, archive, clang, manifest, work / 'native')
    reference = write_fixture(work / 'reference', {'main.phs': MAIN, 'worker.phs': ORACLE})
    oracle = native_build(oracle_checkout, archive, clang, reference, work / 'oracle')
    for mode, flags in PROFILES:
        installed = installed_build(sdk, project, pin, mode, flags)
        generated = project / '.scpp' / mode / 'compiler' / 'generated'
        ir = '\n'.join(unit.read_text() for unit in generated.glob('llvm-*.ll'))
        copy = ir.split('define { i64, i64 } @fn_clone_row(', 1)[1].split('\n}', 1)[0]
        assert 'load %r_Row' in copy and 'store %r_Row' in copy and 'getelementptr %r_Row' in copy
        for wait in ('active', 'sleep'):
            for count, expected in enumerate(CASES):
                arguments = ['arg'] * count
                for program in (native, oracle, installed):
                    result = transcript(program, arguments, wait)
                    assert result == expected, (program, mode, wait, count, result)
        print(f'{mode} record replacement, bounds, alias rollback and self-copy verified', flush=True)

    denied = write_fixture(work / 'readonly_slot', {'main.phs': MAIN, 'worker.phs': WORKER.replace(
        'function clone_row(segment<Row> $out,', 'function clone_row(read_segment<Row> $out,')})
    result = run([sdk / 'scpp', 'check', denied.parent], check=False)
    assert result.returncode == 1 and b'read-only' in result.stderr, result


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('stage', type=Path)
    parser.add_argument('work', type=Path)
    parser.add_argument('--native-checkout', type=Path, required=True)
    parser.add_argument('--oracle-checkout', type=Path, required=True)
    parser.add_argument('--native-archive', type=Path, required=True)
    parser.add_argument('--clang', default='clang++')
    args = parser.parse_args()
    qualify(args.stage.resolve(), args.work.resolve(), args.native_checkout.resolve(), args.oracle_checkout.resolve(),
            args.native_archive.resolve(), args.clang)
