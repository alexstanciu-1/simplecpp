"""Cross-backend JSON duplicate masks, error precedence, lifetimes and aliases."""

import json
import re

from run import execute

SOURCE = r'''
data class Box { public int $n; }
data struct Leaf { public int $n; }
data struct Outer { public Leaf $inner; }
data struct Guarded { public int $n; public function __destruct() {} }
data struct OwnedText { public string $text; public int $defaulted = 42; }
$wire = '{"text":"a long string that outlives the source buffer"}';
$copy OwnedText = json_decode_as<OwnedText>($wire);
$reader = json_pull_reader_create();
$started bool = $reader->start($wire, "", 128);
$direct OwnedText = OwnedText::decode($reader);
$wire = "replaced";
if (!$started || $direct->text !== $copy->text || $direct->defaulted !== 42) { return 68; }
$scalar = json_pull_reader_create();
$ready bool = $scalar->start('{"n":17}', "", 128);
$leaf Leaf = Leaf::decode($scalar);
if (!$ready || $leaf->n !== 17) { return 69; }
if ($copy->text !== "a long string that outlives the source buffer" || $copy->defaulted !== 42) { return 61; }
$owner = json_pull_reader_create();
$ownerReady bool = $owner->start('{"n":29}', "", 128);
$box Box = Box::decode($owner);
if (!$ownerReady || $box->n !== 29) { return 70; }
$guard Guarded = json_decode_as<Guarded>('{"n":1}');
if ($guard->n !== 1) { return 67; }
$saved Outer = json_decode_as<Outer>('{"inner":{"\u006e":2}}');
take($saved,$error,$ok) = json_decode_as<Outer>('{"inner":{"n":0,"\u006e" 1}}');
if ($ok || !$error) { return 62; }
echo $error->get_message(),"\n";
take($saved,$error,$ok) = json_decode_as<Outer>('{"inner":{"x" 1}}');
if ($ok || !$error) { return 63; }
echo $error->get_message(),"\n";
take($saved,$error,$ok) = json_decode_as<Outer>('{"inner":{"x":1}}');
if ($ok || !$error || $saved->inner->n !== 2) { return 64; }
echo $error->get_message(),"\n";
'''
EXPECTED = r''': byte 16 at $["inner"]["\u006e"]: duplicate object key "\u006e"
: byte 14 at $["inner"]["x"]: expected ':'
: byte 14 at $["inner"]["x"]: unknown field
'''


def wide(count):
    fields = ''.join(f'public int $f{i}=0;' for i in range(count))
    last = count - 1
    return rf'''
data struct Wide{count} {{ {fields} }}
$row{count} Wide{count} = json_decode_as<Wide{count}>('{{"f{last}":2,"f0":1}}');
if ($row{count}->f0 !== 1 || $row{count}->f{last} !== 2 || $row{count}->f1 !== 0) {{ return 65; }}
take($row{count},$error,$ok) = json_decode_as<Wide{count}>('{{"f{last}":1,"\u0066{last}":2}}');
if ($ok || !$error || $row{count}->f{last} !== 2) {{ return 66; }}
echo $error->get_message(),"\n";
'''


def check(client):
    sizes = (63, 64, 65)
    source = SOURCE + ''.join(wide(n) for n in sizes)
    expected = EXPECTED + ''.join(
        rf': byte 9 at $["\u0066{n-1}"]: duplicate object key "\u0066{n-1}"' + '\n' for n in sizes)
    out, _, _ = client.build('indexed', source, modules=('json',))
    execute(out / 'bin/program', expected)
    if json.loads(client.config.read_text()).get('llvm_independent'):
        ir = ''.join(path.read_text() for path in (out / 'gen').glob('*.ll'))
        calls = re.findall(r'(?:invoke|call) void @scpp_input_(leaf_document|document)\(', ir)
        # OwnedText and both reads of each wide scalar schema borrow their input.
        # Guarded has authored cleanup. Outer can construct a child before it finishes reading.
        assert calls.count('leaf_document') == 7 and calls.count('document') == 5, calls
        assert len(re.findall(r'(?:invoke|call) void @scpp_input_cursor\(', ir)) == 3
        assert '%seen = alloca [2 x i64]' in ir and '@scpp_input_indexed_object(' in ir
