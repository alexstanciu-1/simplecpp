"""Probe dense position repair with keys displaced across full control groups."""
import argparse
from pathlib import Path
import shutil
import sys

HERE = Path(__file__).resolve().parent
sys.path.insert(0, str(HERE.parent / 'standard_collections'))
from physical import instrument
from r01 import install
from run import Client, TARGETS, execute


def collide():
    # Match the word policy only to steer coverage. The result oracle is a Python dict.
    keys = []
    mask = (1 << 64) - 1
    for key in range(500000):
        h = ((key ^ (key >> 16)) * 0x85ebca6b) & mask
        h = ((h ^ (h >> 13)) * 0xc2b2ae35) & mask
        h ^= h >> 16
        if h & 7 == 7 and (h >> 48) & 255 in (0, 1):
            keys.append(key)
            if len(keys) == 96:
                return keys
    raise AssertionError('Insufficient collisions')


def specimen():
    keys = collide()
    rows = dict.fromkeys(keys, 1)
    source = ['$keys vector<int> = [' + ','.join(map(str, keys)) + '];',
              '$m hash<int,int> = []; $m->reserve(96); foreach ($keys as $k) { $m[$k]=1; }',
              '$snapshot=$m;']
    expected = []

    def observe():
        source.append('foreach ($m as $k=>$v) {echo $k,"=",$v,";";} '
                      'foreach ($keys as $k) {echo $m[$k] ?? 0;} echo "|";')
        expected.append(''.join(f'{k}={v};' for k, v in rows.items())
                        + ''.join(str(rows.get(k, 0)) for k in keys) + '|')

    observe()
    for i in (0, 31, 32, 63, 94, 95, 16, 77):
        key = keys[i]
        source.append(f'if (!$m->remove({key}) || $m->remove({key})) {{return 2;}}')
        del rows[key]
    observe()
    for i in (95, 88, 31, 0, 17, 16, 77):
        key = keys[i]
        source.append(f'$m[{key}]={i+2};')
        rows[key] = i+2
    observe()
    source.append('$m->reserve(512);')
    observe()
    source.append('$m->clear(); $m=$snapshot;')
    rows = dict.fromkeys(keys, 1)
    observe()
    source.append('return 0;')
    return '\n'.join(source), ''.join(expected)


def check(work, previous):
    work.mkdir(parents=True)
    consumer = work / 'client'
    package = install(consumer)
    (consumer / 'app').mkdir()
    source, expected = specimen()
    packages = [package]
    if previous:
        old = package.parent / previous.name
        assert old != package
        shutil.copytree(previous, old)
        packages = [old, package, old, package]
    for target in TARGETS:
        for i, sdk in enumerate(packages):
            client = Client(work, consumer, sdk, target)
            out, report, paths = client.check('collision', source, expected)
            if target == 'llvm':
                assert not report['native']['cpp_objects']
            if i == len(packages) - 1:
                execute(instrument(out, [], paths, sdk, target), expected)
                client.build('private', 'echo __runtime_first64(1);', error='Unknown function')
            print(target, sdk.name, 'collision, repair and order passed', flush=True)


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('work', type=Path)
    parser.add_argument('--previous', type=Path)
    args = parser.parse_args()
    if not __debug__:
        parser.error('Assertions required')
    check(args.work.resolve(), args.previous)
