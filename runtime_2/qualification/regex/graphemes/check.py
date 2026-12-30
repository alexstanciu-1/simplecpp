"""Check the pinned Unicode grapheme roles in an ordinary installed regex SDK."""
import argparse
import json
from pathlib import Path
import subprocess

ROOT = Path(__file__).resolve().parents[4]
CORPUS = ROOT/'tests/graphemes/GraphemeBreakTest-14.0.0.txt'
SAMPLE_ROWS = (0, 17, 24, 41, 52, 65, 99, 122, 153, 219, 250, 300, 371, 434, 495, 540, 598, 601)


def samples():
    rows = []
    for line in CORPUS.read_text().splitlines():
        rule = line.partition('#')[0].strip()
        if rule:
            clusters = rule.strip('÷ ').split('÷')
            rows.append([''.join(chr(int(cp, 16)) for cp in cluster.split('×')).encode() for cluster in clusters])
    assert len(rows) == 602
    return [rows[ordinal] for ordinal in SAMPLE_ROWS] + [
        [], [b'A', '🇷🇴'.encode(), b'B'], [b'\0', b'a', b'\0'],
        [b'\xc3', b'\xa9', b'\xff'], [b'e', b'\xcc', b'\x81', b'\xc0', b'\xaf'],
        [b'\xf0', b'\x9f'], [b'\xed', b'\xa0', b'\x80'],
        [b'\xf4', b'\x90', b'\x80', b'\x80'], [b'a', b'\r\n', b'b'], [b'\r', b'\n', b'\xff'],
    ]


def source_bytes(value):
    try:
        text = value.decode()
    except UnicodeDecodeError:
        text = None
    if text is not None and all(ord(ch) >= 32 or ch in '\0\n\r\t' for ch in text):
        return json.dumps(text, ensure_ascii=False).replace(r'\u0000', r'\0')
    return '(' + ' . '.join(f'string_byte_from_int({byte})' for byte in value) + ')'


def witness():
    lines = []
    for ordinal, clusters in enumerate(samples()):
        subject = source_bytes(b''.join(clusters))
        lines.append(f'$subject={subject};')
        lines.append(f'if (string_grapheme_count($subject) !== {len(clusters)}) {{ echo "count {ordinal}"; return 1; }}')
        for start, length in [(-1, 1), (0, 0), (0, 9223372036854775807),
                              (len(clusters), 1), *((index, 1) for index in range(len(clusters)))]:
            answer = b''.join(clusters[start:start + length]) if start >= 0 and length > 0 else b''
            lines.append(f'if (string_grapheme_slice($subject, {start}, {length}) !== {source_bytes(answer)}) '
                         f'{{ echo "slice {ordinal} {start} {length}"; return 1; }}')
    lines.extend([
        '$first="👩" . str_repeat("‍💻", 4096);',
        '$long=$first . "!";',
        'if (string_grapheme_count($long) !== 2 || string_grapheme_slice($long, 0, 1) !== $first'
        ' || string_grapheme_slice($long, 1, 1) !== "!") { echo "long pictographic join"; return 1; }',
    ])
    return '\n'.join(lines) + '\n'


def run(*args, **kwargs):
    return subprocess.run(args, capture_output=True, timeout=15, **kwargs)


def check(sdk, work):
    work.mkdir()
    package = sdk/'runtime_2/regex'
    generation = json.loads((package/'module.json').read_text())['publication']
    interface = json.loads((package/generation/'interface.json').read_text())
    archives = {str(package/generation/(archive + '.a')) for archive in interface['archives']}
    for operation in ('grapheme_count', 'grapheme_slice'):
        assert f'regex\\{operation}' in interface['functions']
    assert (package/generation/'LICENSE.unicode.txt').is_file()
    (work/'main.phs').write_text(witness())
    module = work/'module.json'
    metadata = dict(name='graphemes', general_api=True, dependencies={'runtime':{'modules':['regex']}})
    module.write_text(json.dumps(metadata))
    for mode in ('debug', 'release'):
        flags = ['--release'] if mode == 'release' else []
        built = run(sdk/'scpp', 'build', *flags, work, check=True)
        executable = Path(built.stdout.decode().strip())
        actual = run(executable)
        assert (actual.returncode, actual.stdout, actual.stderr) == (0, b'', b''), (mode, actual)
        bundle = json.loads((work/'.scpp'/mode/'compiler/generated/llvm-manifest.json').read_text())
        assert archives <= set(bundle['link_inputs']), bundle
        assert not any(bundle[key] for key in ('support_sources', 'native_sources', 'bindings', 'helper_calls')), bundle
        assert not any(bundle['adapters'].values()), bundle
        print(f'{mode} passed {len(samples())} focused inputs and the long pictographic join.', flush=True)
    metadata['dependencies'] = {}
    module.write_text(json.dumps(metadata))
    rejected = run(sdk/'scpp', 'check', work)
    assert rejected.returncode == 1 and b'Unknown function: string_grapheme_count' in rejected.stderr, rejected


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('sdk', type=Path)
    parser.add_argument('work', type=Path)
    args = parser.parse_args()
    check(args.sdk.resolve(), args.work.resolve())
