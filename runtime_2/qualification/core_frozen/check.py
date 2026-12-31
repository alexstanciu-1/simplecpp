"""Replay the unchanged published Core/filesystem fixture through an ordinary packed SDK."""

import argparse
import json
import os
from pathlib import Path
import re
import shutil
import subprocess
import tempfile


FIXTURE = Path(__file__).resolve().parents[3] / 'compiler/tests/fixtures/lowered_ir/runtime_module'
MEMBER_PREFIX = (b'|trim:Ab:Ab : Ab|case:abab:ABAB:AbAbAbAb|match:1:1:1|replace:xx:xAb'
                 b'|pad:  AbAb:xyAbAb:AbAb  :AbAbxy|pos:0:2:2:0')
MEMBER_SUFFIX = b'|count:2:1:0|split:A/A/:A/A'
DEFAULT = (
    b'bookings:invoice.csv:receipt.csv:dir:file:3:90:bytes=3:fs_size: cannot determine file size:'
    b'wrote=3:other.bin|Z\0ZbZ/3/A<br>\nB/ab.c./a\r\n|A\0B|A\0B|receipt.csv|A\0B|A\0B|'
    + b'A\0B' * 64
    + b'|A<br>\nB|A\nB|keep||A\0B|A\0B|abin|ac|A.txt:z.txt|z.txt|b\0c:d|second,field|a/b\0c:d|a+b+c|X:Y'
    b'|415c3042:410042|aBCAbcTwo WordsyX|abcd|a%20b%2B:a b+:a+b%2B:a b+|AA:Z:cba:nop'
    b'|A=B:A=3DB|a..:abZf:cd|XbYd:one/two|1,234.00:a&lt;b:ZBZ|truetruetrue|000000|11223|2220|00:xyxy:!b:ff'
    b'|trimset:abcd|chunk:41420d0a:a<br />\nb|html:&lt;:&amp;:&amp;amp;|csv:y:y;z:y;z|replace:XBX:2:xBx'
    b'|pad:a  :.a..|span:2121|offset:3311:a:abcA|sub:bc:aXbc:00|count:10|words:One-Two:one two:one\ntwo:abc/def|xyxa:axyx'
    + MEMBER_PREFIX + b'|past:-1|slice:bAb:bA' + MEMBER_SUFFIX
    + MEMBER_PREFIX + b'|past:4|slice:bAb:b' + MEMBER_SUFFIX
)
CASES = (
    ((), (0, DEFAULT, b'')),
    (('bad-index',), (1, DEFAULT + b'|a', b'sequence_index_out_of_range\n')),
    (('negative', 'position'), (1, b'2|done', b'Search position must be nonnegative\n')),
    (('unsupported', 'double', 'encode'), (1, b'original', b'htmlspecialchars(): double_encode must be true\n')),
    (('cli', 'two words', '', 'é'), (0, 'ok:é'.encode(), b'')),
    (('replace', 'byte', 'with', 'larger', 'integer'), (1, b'5=255', b'integer_cast_out_of_range\n')),
    (('reserve',) * 6, (1, b'A\0B42', b'negative string parts reserve\n')),
    (('reserve',) * 7, (1, b'A\0B42', b'negative text builder reserve\n')),
    (('absent',) * 8, (1, b'1:19', b'empty_owner\n')),
    (('missing',) * 9, (1, b'1:3', b'carrier_no_value\n')),
)


def verify(program, work, reference=False):
    env = dict(os.environ, SCPP_CATEGORY11_EMPTY='', SCPP_CATEGORY11_VALUE='ok:é')
    env.pop('SCPP_CATEGORY11_ABSENT', None)
    for args, expected in CASES:
        with tempfile.TemporaryDirectory(dir=work) as directory:
            data = Path(directory)
            (data / 'receipt.csv').write_bytes(b'A\0B')
            (data / 'large.bin').write_bytes(b'A\0B' * 64)
            (data / 'receipt.link').symlink_to('receipt.csv')
            (data / 'listing').mkdir()
            for entry in ('z.txt', 'A.txt'):
                (data / 'listing' / entry).touch()
            (data / 'empty-listing').mkdir()
            if reference and len(args) == 8:
                expected = (1, b'1:19', b'std::exception\n')
            result = subprocess.run([program, *args], cwd=data, env=env, capture_output=True, timeout=5)
            assert (result.returncode, result.stdout, result.stderr) == expected, (args, result)
            if not args:
                assert (data / 'moved.bin').read_bytes() == (data / 'receipt.csv').read_bytes() == b'A\0B'
                assert (data / 'new.csv').read_bytes() == b''
                for name in ('original.bin', 'duplicate.bin', 'other.bin', 'bookings'):
                    assert not (data / name).exists(), name


def qualify(sdk, work, reference):
    work.mkdir()
    app = work / 'core_fixture'
    shutil.copytree(FIXTURE, app)
    if reference is not None:
        verify(reference, work, reference=True)
    expected_links = set()
    for package in ('fields', 'filesystem', 'form', 'query'):
        root = sdk / 'runtime_2' / package
        pin = json.loads((root / 'module.json').read_text())['publication']
        interface = json.loads((root / pin / 'interface.json').read_text())
        expected_links.update(str(root / pin / (digest + '.a')) for digest in interface['archives'])
    for mode, flags in (('debug', ()), ('release', ('--release',))):
        built = subprocess.run([sdk / 'scpp', 'build', *flags, app], capture_output=True, timeout=90)
        assert built.returncode == 0, built
        executable = Path(os.fsdecode(built.stdout.strip()))
        generated = app / '.scpp' / mode / 'compiler/generated'
        manifest = json.loads((generated / 'llvm-manifest.json').read_text())
        assert not any(manifest[key] for key in ('bindings', 'helper_calls', 'native_sources', 'support_sources')), manifest
        assert not any(manifest['adapters'].values()), manifest
        assert expected_links <= set(manifest['link_inputs']), manifest['link_inputs']
        dependencies = subprocess.check_output(['readelf', '-d', executable], timeout=5)
        assert re.findall(rb'\(NEEDED\).*\[(.*?)\]', dependencies) == [b'libc.so.6'], dependencies
        verify(executable, work)
        print(f'{mode} matched all {len(CASES)} unchanged Core outcomes', flush=True)

    # The fields member belongs to the exact published receiver, not every vector.
    wrong = work / 'wrong_receiver'
    wrong.mkdir()
    (wrong / 'module.json').write_text(json.dumps(dict(name='example', entry='main.js', sources=['main.js'])))
    (wrong / 'main.js').write_text('function bad(values: vector<int>): string { return values.join(";"); }\nreturn 0;\n')
    rejected = subprocess.run([sdk / 'scpp', 'build', wrong], capture_output=True, timeout=90)
    assert rejected.returncode == 1 and b'Unknown method vector<int64>::join' in rejected.stderr, rejected


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('sdk', type=Path)
    parser.add_argument('work', type=Path)
    parser.add_argument('--reference', type=Path)
    args = parser.parse_args()
    qualify(args.sdk.resolve(), args.work.resolve(), args.reference and args.reference.resolve())
