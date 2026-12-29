"""Whole-owner reset for qualified text-bearing records."""
ROW = '''
struct Row {
    public int $id;
    public string $text;

    public function __destruct() {
        echo "D", $this->id;
    }
}

function make_row(int $id, string $text):Row {
    $row Row;
    $row->id = $id;
    $row->text = $text;
    return $row;
}
'''

VECTOR = r'''
function reset_rows(vector<Row> &$slot):void {
    clean($slot);
}

$text = "a long heap owned vector string with \0 bytes";
$values vector<Row> = [make_row(1,$text), make_row(2,"")];
$before = $values->capacity();
$copy = $values;
$alias = &$values;
echo "A";
reset_rows($alias);
reset_rows($alias);
echo "B", count($values), ":", $values->capacity(), ":", $before;
$values[] = make_row(3,"replacement");
foreach ($copy as $row) {
    if ($row->id === 1 && $row->text !== $text) { return 1; }
    echo "|", $row->id, ":", strlen($row->text);
}
echo "|", $alias[0]->id, "C";
'''

HASH = r'''
function reset_rows(hash<Row,string> &$slot):void {
    clean($slot);
}

$key = "a\0 long heap owned hash key";
$text = "a long heap owned hash string with \0 bytes";
$values hash<Row,string> = [$key=>make_row(1,$text), "b"=>make_row(2,"")];
$copy = $values;
$alias = &$values;
echo "A";
reset_rows($alias);
reset_rows($alias);
echo "B", count($values), ":", isset($values[$key]);
$values["c"] = make_row(3,"replacement");
foreach ($copy as $name=>$row) {
    if ($row->id === 1 && ($name !== $key || $row->text !== $text)) { return 1; }
    echo "|", strlen($name), ":", $row->id, ":", strlen($row->text);
}
echo "|", $alias["c"]->id, "C";
'''


def verify(case, build):
    vector_output = 'D1D2AD2D1B0:0:3D3|1:44|2:0D2|D33D3CD2D1D3'
    case('text_record_vector_reset', ROW + VECTOR, out=vector_output)
    case('text_record_vector_clear', ROW + VECTOR.replace('clean($slot)', '$slot->clear()'),
         out=vector_output.replace('B0:0:3', 'B0:3:3'))

    hash_output = 'D2D1AD1D2B0:falseD3|27:1:42|1:2:0D2|3D3CD1D2D3'
    case('text_record_hash_reset', ROW + HASH, out=hash_output)
    case('text_record_hash_clear', ROW + HASH.replace('clean($slot)', '$slot->clear()'), out=hash_output)

    build('struct Plain { public int $value; } $values vector<Plain>; clean($values);',
          reject='Cannot clean storage of type vector<Plain>')
    build('struct MaybeText { public ?string $value; } $values vector<MaybeText>; clean($values);',
          reject='Cannot clean storage of type vector<MaybeText>')
    build(ROW + '$values hash<Row,int>; clean($values);',
          reject='Cannot clean storage of type hash<Row, int64>')
