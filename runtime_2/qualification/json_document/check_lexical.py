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
    'name': 'json-validator-proof', 'kind': 'library', 'general_api': True,
    'sources': ['validate.phs', 'number.phs', 'quoted.phs', 'lexical.phs', 'structure.phs', 'reader.phs'],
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
shutil.copyfile(repo/'runtime_2/json/document_lexical.phs', provider/'lexical.phs')
shutil.copyfile(repo/'runtime_2/json/pull_reader.phs', provider/'reader.phs')
source = (repo/'runtime_2/json/document_structure.phs').read_text()
(provider/'structure.phs').write_text(source + '''
function draft_status(const string &$input, int $depth, int &$offset, ?DocumentDraft &$draft): int {
    $cursor = new Reader();
    if (is_success(read_document_draft($cursor, $input, $depth, $draft))) { return 0; }
    $offset = $cursor->error_offset;
    return $cursor->error_status;
}

export function document_witness(const string &$input, int $depth): string {
    $error = -20;
    $draft ?DocumentDraft = null;
    $status = draft_status($input, $depth, $error, $draft);
    return (string)$status . "|" . (string)$error;
}

export function draft_witness(const string &$input): string {
    $old string = '{"old":7}';
    $draft ?DocumentDraft = null;
    $error = -20;
    draft_status($old, 128, $error, $draft);
    $status = draft_status($input, 128, $error, $draft);
    $output = (string)$status . "|" . (string)$error . "|";
    if ($draft === null) { return $output . "empty"; }
    for ($i = 0; $i < count($draft->kinds); ++$i) {
        $key string = $draft->keys[$i];
        $value string = $draft->values[$i];
        $output .= (string)$draft->parents[$i] . "|" . (string)$draft->kinds[$i] . "|"
            . (string)strlen($key) . ":" . $key . (string)strlen($value) . ":" . $value;
    }
    return move($output);
}

export function diagnostic_witness(const string &$input): string {
    $draft ?DocumentDraft = null;
    $detail ?DocumentParseDetail = null;
    $status = read_document_report($input, 128, $draft, $detail);
    if (is_success($status)) { return "success"; }
    if ($detail === null) { return "missing detail"; }
    return $detail->category . "|" . $status->error()->get_message();
}

export function children_witness(const string &$input): string {
    $draft ?DocumentDraft = null;
    $error = -20;
    if (draft_status($input, 128, $error, $draft) !== 0 || $draft === null) { return "error"; }
    $output string = "";
    for ($i = 0; $i < count($draft->kinds); ++$i) {
        $output .= (string)$i . ":" . (string)document_child($draft, $i, -1) . ":";
        for ($j = 0; $j < $draft->child_counts[$i]; ++$j) {
            $output .= (string)document_child($draft, $i, $j) . ",";
        }
        $output .= (string)document_child($draft, $i, $draft->child_counts[$i]) . "|";
    }
    return move($output);
}

export function retained_view_witness(const string &$input): string {
    if (layout_sizeof(DocumentView) !== 16 || layout_alignof(DocumentView) !== 8
        || layout_offsetof(DocumentView, index) !== 8) { return "view layout error"; }
    $draft ?DocumentDraft = null;
    $error = -20;
    if (draft_status($input, 128, $error, $draft) !== 0 || $draft === null) { return "parse error"; }
    $root DocumentView;
    $root->owner = $draft;
    $items DocumentView;
    $number DocumentView;
    $boolean DocumentView;
    if (!document_view_child($root, 0, $items) || !document_view_child($items, 0, $number)
        || !document_view_child($items, 1, $boolean) || document_view_child($items, -1, $number)) { return "access error"; }
    $root->owner = null;
    $items->owner = null;
    $replacement string = '[77,true]';
    if (draft_status($replacement, 128, $error, $draft) !== 0 || $draft === null) { return "replace error"; }

    $old string = document_view_number($number);
    $flag bool = true;
    $ok = false;
    take($flag, $failure, $ok) = document_view_boolean($boolean);
    if (!$ok || $flag || $failure) { return "boolean error"; }
    take($flag, $failure, $ok) = document_view_boolean($number);
    if ($ok || $flag || !$failure || $failure->get_message() !== "json document: expected boolean") { return "kind error"; }
    $root->owner = $draft;
    if (!document_view_child($root, 0, $items)) { return "replacement access error"; }
    $new string = document_view_number($items);
    return $old . "|" . $new;
}

export function report_witness(const string &$input): string {
    $draft ?DocumentDraft = null;
    $report ?DocumentParseDetail = null;
    $valid string = '[1e+009]';
    if (!is_success(read_document_report($valid, 128, $draft, $report)) || $draft === null || $report !== null) {
        return "initial error";
    }
    $prior = $draft;
    $result = read_document_report($input, 128, $draft, $report);
    if (is_success($result) || $draft !== $prior || $report === null) { return "failure publication error"; }
    $error string = $result->error()->get_message();
    $saved = $report;
    $next string = '[]';
    if (!is_success(read_document_report($next, 128, $draft, $report)) || $report !== null || $draft === $prior) {
        return "reset error";
    }
    return $saved->category . "|" . (string)$saved->byte_offset . "|" . $saved->message . "|" . $error;
}

export function integer_witness(const string &$input): string {
    $draft ?DocumentDraft = null;
    $offset = -20;
    if (draft_status($input, 128, $offset, $draft) !== 0 || $draft === null) { return "parse error"; }
    $view DocumentView;
    $view->owner = $draft;
    $number int = 456;
    take($number, $error, $ok) = document_view_integer($view);
    if ($ok) { return (string)$number; }
    return (string)$number . "|" . $error->get_message();
}

export function kinds_and_members_witness(const string &$input): string {
    $draft ?DocumentDraft = null;
    $offset = -20;
    if (draft_status($input, 128, $offset, $draft) !== 0 || $draft === null) { return "parse error"; }
    $root DocumentView;
    $root->owner = $draft;
    $kind string = document_view_kind($root);
    $count int = document_view_size($root);
    $first string = document_view_key($root, 0);
    $empty string = document_view_key($root, 1);
    $last string = document_view_key($root, 2);
    if ($kind !== "object" || $count !== 4 || $first !== "items" || $empty !== "" || $last !== "last") {
        return "object order error";
    }

    $value DocumentView;
    $null_kind string = "";
    if (!is_success(document_view_member($root, $empty, $value))) { return "empty key error"; }
    take($null_kind) = document_view_kind($value);
    if ($null_kind !== "null") { return "null kind error"; }

    $items DocumentView;
    if (!is_success(document_view_member($root, $first, $items))) { return "items member error"; }
    take($kind) = document_view_kind($items);
    take($count) = document_view_size($items);
    if ($kind !== "array" || $count !== 4 || !document_view_child($items, 2, $value)) { return "array error"; }
    $text string = document_view_string($value);

    $nested DocumentView;
    $nested_key string = "nested";
    $missing string = "missing";
    $zero_key string = "\\0key";
    $found bool = false;
    take($found) = document_view_has($root, $zero_key);
    if ($found || !is_success(document_view_member($root, $nested_key, $nested))) { return "lookup error"; }
    take($found) = document_view_has($nested, $zero_key);
    if (!$found || !is_success(document_view_member($nested, $last, $value))) { return "nested lookup error"; }
    $integer int = document_view_integer($value);
    if ($integer !== 7) { return "scoped key error"; }
    $result = document_view_member($nested, $missing, $value);
    if (is_success($result) || $result->error()->get_message() !== "json document: missing object member") { return "missing key error"; }
    take($integer) = document_view_integer($value);
    if ($integer !== 7) { return "member rollback error"; }
    $bad = document_view_key($root, -1);
    if (is_success($bad) || $bad->error()->get_message() !== "json document: object index out of range") { return "index error"; }
    $small = document_view_size($value);
    if (is_success($small) || $small->error()->get_message() !== "json document: expected array or object") { return "scalar size error"; }
    return $text . "|" . (string)$integer;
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
    else if ($args[1] === "document") { echo json_document_internal\document_witness($value, 128), "\n"; }
    else if ($args[1] === "deep") { echo json_document_internal\document_witness($value, 256), "\n"; }
    else if ($args[1] === "limit") { echo json_document_internal\document_witness($value, 257), "\n"; }
    else if ($args[1] === "draft") { echo json_document_internal\draft_witness($value); }
    else if ($args[1] === "diagnostic") { echo json_document_internal\diagnostic_witness($value), "\n"; }
    else if ($args[1] === "children") { echo json_document_internal\children_witness($value), "\n"; }
    else if ($args[1] === "view") { echo json_document_internal\retained_view_witness($value), "\n"; }
    else if ($args[1] === "report") { echo json_document_internal\report_witness($value), "\n"; }
    else if ($args[1] === "integer") { echo json_document_internal\integer_witness($value), "\n"; }
    else if ($args[1] === "members") { echo json_document_internal\kinds_and_members_witness($value), "\n"; }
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

documents = [b'\ttrue\r\n', b'false', b'null', b'"payload"', b'1e9999', b'[]', b'{}',
             b'['*128 + b'0' + b']'*128, br'{"a\u0000b": 0,"a": 1}', b'[{},[null,false],{"in":[]}]']
for index in range(60):
    document = {str(index): [rng.randint(-10**30, 10**30), True, [None, rng.choice(samples)]],
                'sibling': [{str(index): False}, {str(index): rng.randrange(100)}]}
    documents.append(json.dumps(document, ensure_ascii=bool(index % 2)).encode())
syntax_rows = [
    (b'', 19, 0), (b'\t\n', 19, 2), (b'  x', 19, 2), (b' trux', 20, 1),
    (b'null false', 21, 5), (b'[false 1]', 22, 7), (b'[false,]', 19, 7),
    (b'{"a":0,}', 42, 7), (b'{"a"', 41, 4), (b'{"a"0}', 24, 4),
    (b'["unt', 51, 1), (b'[-]', 31, 2), (b'01', 32, 1), (b'[1.]', 33, 3), (b'1e+', 34, 3),
    (br'{"a":0,"\u0061":1}', 23, 7), (br'{"a\u0000b":0,"a\u0000b":1}', 23, 14),
    ('{"é":0,"é":1}'.encode(), 23, 8), (b'x\xec\x80', 17, 1), (b'['*129 + b']'*129, 18, 128),
]
seen = run([exe, 'document', *documents, *(value for value, _, _ in syntax_rows)]).splitlines()
expected = [b'0|-20']*len(documents) + [b'%d|%d' % (status, offset) for _, status, offset in syntax_rows]
for case, got, wanted in zip([*documents, *(value for value, _, _ in syntax_rows)], seen, expected, strict=True):
    assert got == wanted, (case, got, wanted)
assert run([exe, 'deep', b'['*256 + b'null' + b']'*256, b'['*257 + b']'*257]).splitlines() == [b'0|-20', b'18|256']
assert run([exe, 'limit', b'false\xff']) == b'16|0\n'
print(f'{len(documents) + len(syntax_rows) + 3} document structure, duplicate key and depth checks passed')


def entry(parent, kind, key=b'', value=b''):
    return b'%d|%d|%d:' % (parent, kind, len(key)) + key + b'%d:' % len(value) + value


replacement = br'{"items":[1e+009,false,"A\u0000B",{"empty":[]}],"":null,"last":true}'
expected = b'0|-20|' + b''.join((
    entry(-1, 6), entry(0, 5, b'items'), entry(1, 3, value=b'1e+009'), entry(1, 1),
    entry(1, 4, value=b'A\x00B'), entry(1, 6), entry(5, 5, b'empty'), entry(0, 0), entry(0, 2, b'last'),
))
assert run([exe, 'draft', replacement]) == expected
prior = entry(-1, 6) + entry(0, 3, b'old', b'7')
assert run([exe, 'draft', b'{"a":[1,2],"a":false}']) == b'23|11|' + prior
assert run([exe, 'draft', b'{} trailing']) == b'21|3|' + prior
print('Draft ordering, exact values and failed replacement passed across the archive boundary')

errors = [
    (b'null', b'success'),
    (b'[', b'syntax|<json>: byte 1 at $[0]: unexpected character'),
    (br'{"outer":[0,{"x":0,"\u0078":1}]}',
     br'duplicate_key|<json>: byte 19 at $["outer"][1]["\u0078"]: duplicate object key "\u0078"'),
    (br'{"a\u0000":[true,{"b":"\uD801?"}]}',
     br'unicode_escape|<json>: byte 30 at $["a\u0000"][1]["b"]: expected low surrogate after high surrogate'),
    (b'{"object": {"name" 0}}', b"syntax|<json>: byte 19 at $[\"object\"][\"name\"]: expected ':'"),
    (b'{"outer":[[],1 2]}', b'syntax|<json>: byte 15 at $["outer"]: expected comma or container end'),
    (b'{"outer": [2,]}', b'syntax|<json>: byte 13 at $["outer"][1]: unexpected character'),
    (b'{"outer":{} }x', b'syntax|<json>: byte 13 at $: trailing non-whitespace after JSON value'),
    (b'{"key": [false,\xff]}', b'utf8|<json>: byte 15 at $: invalid UTF-8'),
]
observations = run([exe, 'diagnostic', *(text for text, _ in errors)]).splitlines()
for (text, expected), observed in zip(errors, observations, strict=True):
    assert observed == expected, (text, observed, expected)
print(f'{len(errors)} complete document diagnostic paths and messages passed')

children = b'0:-1:1,7,8,-1|1:-1:2,3,4,5,-1|2:-1:-1|3:-1:-1|4:-1:-1|5:-1:6,-1|6:-1:-1|7:-1:-1|8:-1:-1|'
assert run([exe, 'children', replacement]) == children + b'\n'
assert run([exe, 'children', b'[]', b'{}', b'12e0']).splitlines() == [b'0:-1:-1|']*3
print('Indexed child spans preserve sibling order and reject both out-of-range positions')
assert run([exe, 'view', replacement]) == b'1e+009|77\n'
print('Retained node views preserve the original document after replacement')
text, message = errors[2]
category, full = message.split(b'|', 1)
detail = br'duplicate object key "\u0078"'
assert run([exe, 'report', text]) == b'|'.join((category, b'19', detail, full)) + b'\n'
print('Checked parse failure publishes an owned detail and preserves the previous document')

integer_rows = [
    (b'0', b'0'), (b'-0', b'0'), (b'42', b'42'), (b'-21', b'-21'),
    (b'9223372036854775807', b'9223372036854775807'), (b'-9223372036854775808', b'-9223372036854775808'),
    (b'9223372036854775808', b'456|json document: integer out of range'),
    (b'-9223372036854775809', b'456|json document: integer out of range'),
    (b'10000000000000000000000000000', b'456|json document: integer out of range'),
    (b'1e0', b'456|json document: expected integer spelling'),
    (b'92233720368547758080.0', b'456|json document: expected integer spelling'),
    (b'false', b'456|json document: expected number'),
]
assert run([exe, 'integer', *(value for value, _ in integer_rows)]).splitlines() == [expected for _, expected in integer_rows]
print(f'{len(integer_rows)} lexical int64 extraction and checked-failure cases passed')
scoped = br'{"items":[1e+009,false,"A\u0000B",{"empty":[]}],"":null,"last":true,"nested":{"last":7,"\u0000key":false}}'
assert run([exe, 'members', scoped]) == b'A\0B|7\n'
print('Object order, scoped member lookup, scalar access and failed lookup rollback passed')


if '--sanitize' in sys.argv[2:]:
    sys.path.insert(0, str(Path(__file__).resolve().parents[1]))
    from rollback import compile_probe, run as inject

    def check_rollback(kind, expected, failure_outputs):
        subject = work/f'{kind}-rollback'
        subject.mkdir()
        sources = [f'document_{name}.phs' for name in ('utf8', 'number', 'string', 'lexical', 'structure')] + ['pull_reader.phs']
        for source in sources:
            shutil.copyfile(repo/'runtime_2/json'/source, subject/source)
        shutil.copyfile(Path(__file__).with_name(f'{kind}_rollback.phs'), subject/'main.phs')
        (subject/'module.json').write_text(json.dumps({
            'name': subject.name, 'sources': [*sources, 'main.phs'], 'general_api': True,
        }))
        native = Path(os.fsdecode(run([*command, 'build', subject]).strip()))
        shutil.copytree(subject/'.scpp/debug/compiler/generated', subject/'gen')
        probe_dir = subject/'probe'
        probe_dir.mkdir()
        probe = compile_probe(subject, probe_dir, True)
        total, normal = inject(probe, 0)
        assert normal == run([native]) == expected
        preserved = 0
        observed = set()
        for nth in range(1, total+1):
            _, output = inject(probe, nth)
            if output:
                assert output in failure_outputs, (nth, output)
                observed.add(output)
                preserved += 1
        assert observed == failure_outputs and 0 < preserved < total
        print(f'{total} JSON {kind} allocation failures, {preserved} preserved the old draft, zero live allocations')

    check_rollback('draft', b'0|-20|7', {b'-10|-20|2'})
    # The failure report is published after the cursor has built its checked error.
    check_rollback('report', b'2|9|19', {b'2|9|-1'})
