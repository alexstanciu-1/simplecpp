"""Qualify stable live-cache ordinals through the installed Runtime 2 path."""

import argparse
from pathlib import Path
import re
import shutil
import sys

HERE = Path(__file__).resolve().parent
sys.path.insert(0, str(HERE.parent))
from owned_text_startup.check import built, observe, process

CAPACITY = r'^  (%[^ ]+) = icmp eq i64 (%[^,]+), 4294967295$'


def reach_capacity(match):
    result, ordinal = match.groups()
    return (f'  %at.capacity = icmp eq i64 {ordinal}, 1\n'
            f'  %simulated.last = select i1 %at.capacity, i64 4294967295, i64 {ordinal}\n'
            f'  {result} = icmp eq i64 %simulated.last, 4294967295')


def verify_retirement(stderr):
    allocated = re.findall(rb'\+(\d\d)\|', stderr)
    retired = re.findall(rb'-(\d\d)\|', stderr)
    assert allocated and sorted(allocated) == sorted(retired), stderr


def verify(sdk, work):
    for fixture in ('aliases', 'growth', 'exhaustion', 'numeric'):
        shutil.copytree(HERE / fixture, work / fixture)
    for mode in ('debug', 'release'):
        app, _, _ = built(sdk, work / 'aliases', mode)
        assert process([app]) == (0, b'first:1|1|second:2|\n', b'')
        app, _, _ = built(sdk, work / 'numeric', mode)
        assert process([app]) == (0, b'uint32 keys\n', b'')

        app, generated, receipt = built(sdk, work / 'growth', mode)
        trace = b'growth and isolation\n'
        assert process([app]) == (0, trace, b'')
        observed, env = observe(generated, receipt, work / (mode + '_allocation'))
        status, stdout, stderr = process([observed], env=env)
        assert (status, stdout) == (0, trace), (status, stdout, stderr)
        verify_retirement(stderr)
        # One-shot failures during the 17th insert grow the key, value and ordinal/hash buffers
        # and acquire the heap key. The pending builtin error exits after finally retries.
        for ordinal in (9, 10, 11, 12):
            denied = env | {'SCPP_STARTUP_DENY': str(ordinal)}
            status, stdout, stderr = process([observed], env=denied)
            assert (status, stdout) == (1, b'retained|retried|'), (ordinal, status, stdout, stderr)
            assert f'!{ordinal:02}|'.encode() in stderr and stderr.endswith(b'allocation_failed\n'), stderr
            verify_retirement(stderr)

        app, generated, receipt = built(sdk, work / 'exhaustion', mode)
        assert process([app]) == (0, b'room\n', b'')
        scratch = work / (mode + '_capacity_units')
        scratch.mkdir()
        changes = 0
        for unit in receipt['sources'].values():
            ir = (generated / unit).read_text()
            if '@fn_g.Q_11_RuntimeHash_member_11_put_storage(' in ir:
                ir, count = re.subn(CAPACITY, reach_capacity, ir, flags=re.M)
                changes += count
            (scratch / unit).write_text(ir)
        assert changes == 1
        observed, env = observe(scratch, receipt, work / (mode + '_capacity'))
        status, stdout, stderr = process([observed], env=env)
        assert (status, stdout) == (1, b'exhaustion preserved cache\n')
        assert b'hash_reserve_size_limit\n' in stderr, stderr
        verify_retirement(stderr)
        print(f'{mode}: alias mutation, uint32 keys, growth and copy, allocation denial/retry, and ordinal exhaustion passed.')


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('sdk', type=Path)
    parser.add_argument('work', type=Path)
    args = parser.parse_args()
    verify(args.sdk.resolve(), args.work.resolve())
