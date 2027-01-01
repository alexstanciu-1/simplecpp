"""Keep local collection storage independent of a borrowed or captured row."""

from shared_cases import Probe, comparisons
from shared_comparisons import main


ROW = 'data struct Row<T> {public T $value;public string $tag;} '
TEXT = 'managed sibling beyond inline string storage'
ENTRY = f'''
    $r Row<int>={{value:2,tag:"{TEXT}"}};
    echo probe<int>($r),"|",$r->value,"|",$r->tag;
'''


def local_rows(lexical):
    def body(code):
        if not lexical:
            return code
        return '$f=function() use ($r):int {' + code + '};return $f();'

    group = 'lexical' if lexical else 'direct'
    unchanged = '|2|' + TEXT
    read = 'return (int)$a[0]->value;'
    literal = '$a vector<Row<T>>=[$r];'
    append = '$a vector<Row<T>>=[];$a[]=$r;'
    edit = '$a[0]->value++;$a[0]->tag="changed";echo $r->tag,"|",$a[0]->tag,"|";'
    yield from comparisons(group, ROW, [
        Probe(group + '_literal', body(literal + read), '2' + unchanged),
        Probe(group + '_append', body(append + read), '2' + unchanged),
        Probe(group + '_default_append', body('$a vector<Row<T>>;$a[]=$r;' + read), '2' + unchanged),
        Probe(group + '_field', body('$a vector<T>=[$r->value];return (int)$a[0];'), '2' + unchanged),
        Probe(group + '_mutate', body(literal + edit + read), TEXT + '|changed|3' + unchanged),
        Probe(group + '_mutate_append', body(append + edit + read), TEXT + '|changed|3' + unchanged),
    ], parameters='Row<T> &$r', main=ENTRY)


CASES = (
    *local_rows(False),
    *local_rows(True),
    *comparisons('relay', ROW + '''
        function leaf<U>(Row<U> &$row):int where U:Integer {
            $f=function() use ($row):int {
                $items vector<Row<U>>=[$row];$items[0]->value++;
                echo $items[0]->tag,"|";return (int)$items[0]->value;
            };
            return $f();
        }
    ''', [
        Probe('relay_row', 'return leaf<T>($r);', TEXT + '|3|2|' + TEXT),
    ], parameters='Row<T> &$r', main=ENTRY),
    # The row uses the second binder. Updating its byte must wrap without
    # changing either the first binder's word or the caller's row.
    *comparisons('width', ROW, [
        Probe('second', '''
            $items vector<Row<B>>=[$r];$items[0]->value++;
            echo $items[0]->tag,"|";return (int)$items[0]->value+(int)$bias;
        ''', TEXT + '|3|255|' + TEXT),
        Probe('second_lexical', '''
            $f=function() use ($bias,$r):int {
                $items vector<Row<B>>=[$r];$items[0]->value++;
                echo $items[0]->tag,"|";return (int)$items[0]->value+(int)$bias;
            };
            return $f();
        ''', TEXT + '|3|255|' + TEXT),
    ], parameters='A $bias,Row<B> &$r', binders=('A', 'B'), constraints='A:Integer,B:Integer',
       type_arguments=('int', 'byte'), main=f'''
        $r Row<byte>={{value:255,tag:"{TEXT}"}};
        echo probe<int,byte>(3,$r),"|",(int)$r->value,"|",$r->tag;
    '''),
    *comparisons('escape', ROW, [
        Probe('borrow_escape', '''
            return function() use (&$r):int {
                $a vector<Row<T>>=[$r];return (int)$a[0]->value;
            };
        ''', '', source_error='Owned callable cannot erase a borrowed environment'),
    ], parameters='Row<T> &$r', result='function<int()>', main=f'''
        $r Row<int>={{value:2,tag:"{TEXT}"}};$f=probe<int>($r);echo $f();
    '''),
    *comparisons('snapshot', ROW, [
        Probe('saved', '''
            $f=function() use ($r):int {
                $a vector<Row<T>>=[$r];echo $a[0]->tag,"|";return (int)$a[0]->value;
            };
            $r->value++;$r->tag="updated";return $f();
        ''', TEXT + '|2|3|updated'),
    ], parameters='Row<T> &$r', main=ENTRY),
)


if __name__ == '__main__':
    main(CASES, probe_only=True)
