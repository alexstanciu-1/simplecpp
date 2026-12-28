"""Check private document lexical operations in a relocated ordinary archive."""

import json
import os
from pathlib import Path
import random
import re
import shutil
import subprocess
import sys

repo = Path(__file__).resolve().parents[3]
stage = Path.cwd()
work = Path(sys.argv[1]).resolve()
work.mkdir()
command = [os.getenv('PHP', 'php8.5'), stage/'scpp']


def run(args):
    result = subprocess.run(args, cwd=work, capture_output=True, timeout=30)
    assert result.returncode == 0 and not result.stderr, result
    return result.stdout


provider = work/'source'
provider.mkdir()
(provider/'module.json').write_text(json.dumps({
    'name': 'json-validator-proof', 'kind': 'library', 'sources': ['validate.phs', 'number.phs', 'quoted.phs'],
}))
source = (repo/'runtime_2/json/document_utf8.phs').read_text()
(provider/'validate.phs').write_text(source + '''
export function checked_offset(const string &$input): int {
    return invalid_utf8_offset($input);
}
''')
source = (repo/'runtime_2/json/document_number.phs').read_text()
(provider/'number.phs').write_text(source + '''
export function number_witness(const string &$input): string {
    $end = -10;
    $error = -20;
    $start = 2;
    $status = scan_number($input, $start, $end, $error);
    $spelling = $status === 0 ? substr($input, $start, $end - $start) : "";
    return (string)$status . "|" . (string)$end . "|" . (string)$error . "|" . $spelling;
}
''')
source = (repo/'runtime_2/json/document_string.phs').read_text()
(provider/'quoted.phs').write_text(source + '''
export function quoted_witness(const string &$input): string {
    $end = -10;
    $error = -20;
    $reason = -30;
    $value string = scan_quoted($input, 2, $end, $error, $reason);
    return (string)$reason . "|" . (string)$end . "|" . (string)$error . "|" . (string)strlen($value) . ":" . $value;
}
''')
published = Path(os.fsdecode(run([*command, 'build', provider]).strip()))
archive = work/'relocated archive'
shutil.copytree(published, archive, ignore=shutil.ignore_patterns('.*'))
shutil.rmtree(provider)
assert {path.suffix for path in archive.rglob('*') if path.is_file()} == {'.a', '.json'}

app = work/'consumer'
app.mkdir()
(app/'module.json').write_text(json.dumps({
    'name': 'json-validator-consumer', 'sources': ['main.phs'], 'general_api': True,
    'dependencies': {'json-validator-proof': {'path': '../relocated archive'}},
}))
(app/'main.phs').write_text(r'''
$args = cli_arguments();
if (count($args) === 1) {
    $valid = "before\0after";
    $invalid = "\0" . chr(0xe2) . chr(0x82) . "\0";
    echo json_document_internal\checked_offset($valid), "|",
         json_document_internal\checked_offset($invalid);
    return 0;
}
if ($args[1] === "quoted-nul") {
    $raw = "v=\"a\0b\"";
    echo json_document_internal\quoted_witness($raw);
    return 0;
}
for ($i = 2; $i < count($args); ++$i) {
    $value string = $args[$i];
    if ($args[1] === "number") { echo json_document_internal\number_witness($value), "\n"; }
    else if ($args[1] === "quoted") { echo json_document_internal\quoted_witness($value); }
    else { echo json_document_internal\checked_offset($value), "\n"; }
}
''')
exe = Path(os.fsdecode(run([*command, 'build', app]).strip()))
manifest = json.loads((app/'.scpp/debug/compiler/generated/llvm-manifest.json').read_text())
link, = manifest['link_inputs']
assert Path(link).is_relative_to(archive)
assert not any(manifest[key] for key in ('support_sources', 'native_sources', 'helper_calls', 'bindings'))
dynamic = run(['readelf', '-d', exe]).decode().splitlines()
assert [line.split('[')[-1].split(']')[0] for line in dynamic if 'NEEDED' in line] == ['libc.so.6']

cases = [b'', b'plain ASCII', bytes(range(1, 128)), b'a'*4096 + b'\xf4\x8f\xbf\xbf', b'a'*4096 + b'\xff']
cases.extend(bytes([lead]) for lead in range(1, 256))
for scalar in (0x80, 0x7ff, 0x800, 0xd7ff, 0xe000, 0xffff, 0x10000, 0x10ffff):
    encoded = chr(scalar).encode()
    cases.append(b'ok '+encoded+encoded)
    cases.extend(b'ok '+encoded[:size] for size in range(1, len(encoded)))
for lead in (0xdf, 0xe0, 0xed, 0xef, 0xf0, 0xf4, 0xf5):
    for second in (0x7f, 0x80, 0x8f, 0x90, 0x9f, 0xa0, 0xbf, 0xc0):
        cases.append('é'.encode() + bytes((lead, second, 0x80, 0x80)))
rng = random.Random(261)
for _ in range(64):
    cases.append('é'.encode() + bytes(rng.randrange(1, 256) for _ in range(rng.randrange(1, 20))))

observations = run([exe, 'utf8', *cases]).splitlines()
assert len(observations) == len(cases)
for value, observed in zip(cases, observations, strict=True):
    try:
        value.decode('utf-8', errors='strict')
        expected = -1
    except UnicodeDecodeError as error:
        expected = error.start
    assert observed == str(expected).encode(), (value, observed, expected)
assert run([exe]) == b'-1|1'
print(f'{len(cases)} strict UTF-8 byte cases and embedded NUL positions passed through the relocated archive')

tokens = [b'0', b'-0', b'1e0', b'-100.003E-00002', b'9223372036854775808', b'1e9999']
for _ in range(90):
    token = str(rng.randint(-10**30, 10**30))
    if rng.randrange(2):
        token += f'.{rng.randrange(100_000):05d}'
    if rng.randrange(2):
        token += rng.choice('eE') + rng.choice(('', '+', '-')) + str(rng.randrange(900))
    tokens.append(token.encode())
pattern = re.compile(rb'-?(?:0|[1-9][0-9]*)(?:\.[0-9]+)?(?:[eE][+-]?[0-9]+)?')
number_cases = []
expected = []
for token in tokens:
    assert pattern.fullmatch(token)
    number_cases.append(b'v=' + token + rng.choice((b'', b' ', b',', b'}', b']', b'x')))
    expected.append(b'0|%d|-20|%s' % (2 + len(token), token))

# Offsets are relative to the complete input, including the two-byte prefix.
for malformed, status, offset in (
    (b'', 1, 2), (b'-', 1, 2), (b'?', 1, 2), (b'-?', 1, 3), (b'+1', 1, 2),
    (b'00', 2, 3), (b'-012', 2, 4), (b'1.', 3, 4), (b'1.e0', 3, 4),
    (b'1e', 4, 4), (b'1E-', 4, 5), (b'1e+x', 4, 5), (b'1.2e-', 4, 7),
):
    number_cases.append(b'v=' + malformed)
    expected.append(b'%d|-10|%d|' % (status, offset))

observations = run([exe, 'number', *number_cases]).splitlines()
assert len(observations) == len(expected)
for value, observed, wanted in zip(number_cases, observations, expected, strict=True):
    assert observed == wanted, (value, observed, wanted)
print(f'{len(number_cases)} raw number spellings and syntax offsets passed through the relocated archive')

quoted_cases = []
expected = []
samples = ['', 'plain', '\x00\x01\x08\x0c\n\r\t', '"\\/', 'é\u0800\U0010ffff', 'span '*1025 + '\x00tail']
for _ in range(72):
    choices = (0, 7, 9, 10, 31, 32, 34, 47, 92, 0x7f, 0x7ff, 0xfffe, 0x1f642, 0x10ffff)
    samples.append(''.join(chr(rng.choice(choices)) for _ in range(rng.randrange(1, 25))))
for value in samples:
    token = json.dumps(value, ensure_ascii=bool(rng.randrange(2))).encode()
    output = value.encode()
    quoted_cases.append(b'v=' + token + b',')
    expected.append(b'0|%d|-20|%d:' % (2 + len(token), len(output)) + output)
quoted_cases.append(br'v="\/"')
expected.append(b'0|6|-20|1:/')

for malformed, reason, offset in (
    (b'', 1, 2), (b'?', 2, 2), (b'"\t"', 3, 3), (b'"text\\', 4, 8), (br'"\q"', 5, 4),
    (br'"\u13', 6, 7), (br'"\u12X4"', 7, 7), (br'"\uD800', 8, 9), (br'"\uD800"', 8, 10),
    (br'"\uD800\x"', 8, 11), (br'"\uD800\u0000"', 9, 11), (br'"\uDC00"', 10, 5), (b'"plain', 11, 2),
):
    quoted_cases.append(b'v=' + malformed)
    expected.append(b'%d|-10|%d|0:' % (reason, offset))

observations = run([exe, 'quoted', *quoted_cases])
assert observations == b''.join(expected), observations
assert run([exe, 'quoted-nul']) == b'3|-10|4|0:'
print(f'{len(quoted_cases)} quoted string cases and raw NUL rejection passed through the relocated archive')
