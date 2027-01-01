"""Verify nullable and checked vector lifetimes across shared input and result boundaries."""

from shared_cases import Probe, comparisons
from shared_comparisons import main
from shared_owner_returns import BUILD, ITEM


NULLABLE = '$a=probe<int>(2);$b=probe<int>(0);echo $a[0],"|",($b===null);'
CHECKED = '$a vector<int>=probe<int>(2);$b=probe<int>(0);echo $a[0],"|",$b->error()->get_message();'
TAKE = '''
    if (take($a)=probe<int>(2)) {echo $a[0];}
    echo "|";
    if (take($b)=probe<int>(0)) {echo "T";} else {echo "F";}
'''


def returns(element, value, group):
    build = f'$v vector<{element}>=[{value}];'
    optional = f'?vector<{element}>'
    checked = f'result<vector<{element}>>'
    absent = 'if ($z<1) return null;' + build + 'return $v;'
    error = 'if ($z<1) return new Exception("bad");' + build + 'return $v;'
    yield from comparisons(group, '', [
        Probe(group + '_nullable', absent, '2|true'),
    ], result=optional, main=NULLABLE)
    yield from comparisons(group, '', [
        Probe(group + '_checked', error, '2|bad'),
    ], result=checked, main=CHECKED)
    yield from comparisons(group, '', [
        Probe(group + '_take', error, '2|F'),
    ], result=checked, main=TAKE)
    # Mutating the local in finally must not alter a pending return.
    for name, result in (('optional', optional), ('result', checked)):
        yield from comparisons(group, '', [
            Probe(group + '_' + name + '_pending',
                  build + 'try{return $v;}finally{echo "F";$v[0]=(T)9;}', 'F2'),
        ], result=result, main='$x vector<int>=probe<int>(2);echo $x[0];')


def forwarded():
    for name, template, failure, entry, output in (
        ('nullable', '?vector<{}>', 'null', NULLABLE, '2|true'),
        ('checked', 'result<vector<{}>>', 'new Exception("bad")', CHECKED, '2|bad'),
    ):
        result = template.format('int')
        helper = f'''
            function make(int $z):{result} {{
                if ($z<1) return {failure};
                $v vector<int>=[$z];return $v;
            }}
        '''
        yield from comparisons('forward', helper, [
            Probe(name + '_call', 'return make((int)$z);', output),
            Probe(name + '_saved', '$a=make((int)$z);return $a;', output),
        ], result=result, main=entry)
        open_result = template.format('T')
        leaf = f'''
            function leaf<U>(U $z):{template.format('U')} where U:Integer {{
                if ($z<1) return {failure};
                $v vector<U>=[$z];return $v;
            }}
        '''
        yield from comparisons('relay', leaf, [
            Probe('relay_' + name, 'return leaf<T>($z);', output),
            Probe('saved_relay_' + name, '$x=leaf<T>($z);return $x;', output),
        ], result=open_result, main=entry)
        yield from comparisons('borrow', '', [
            Probe('borrow_' + name, 'return $v;', '2|8'),
        ], parameters='const vector<T> &$v', result=open_result, main='''
            $v vector<int>=[2];$a vector<int>=probe<int>($v);$v[0]=8;echo $a[0],"|",$v[0];
        ''')


CASES = (
    *returns('int', '(int)$z', 'fixed'),
    *returns('T', '$z', 'symbolic'),
    *forwarded(),
    *comparisons('symbolic', '', [
        Probe('empty_literal', 'return [];', '0'),
        Probe('empty_present', '$a vector<T>=[];return $a;', '0'),
    ], result='?vector<T>', main='$a vector<int>=probe<int>(2);echo count($a);'),
    *comparisons('symbolic', ITEM, [
        Probe('open_owner', '$a vector<T>=[$z];return $a;', '7|trueD7'),
        Probe('move_open_owner', '$a vector<T>=[$z];return move($a);', '7|trueD7'),
    ], constraints='T:Element', type_arguments=('Item',), result='?vector<T>',
       main='$x=probe<Item>(new Item());$y=$x;$x=null;echo $y[0]->id,"|",($x===null);'),
    *comparisons('symbolic', '', [
        Probe('open_text', '$a vector<T>=[$z];return $a;', 'managed text exceeding inline storage'),
        Probe('move_open_text', '$a vector<T>=[$z];return move($a);', 'managed text exceeding inline storage'),
    ], constraints='T:Element', type_arguments=('string',), result='result<vector<T>>',
       main='$x vector<string>=probe<string>("managed text exceeding inline storage");echo $x[0];'),
    *comparisons('cancel', ITEM, [
        Probe('move_cancel', '$a vector<T>=[$z];try{return move($a);}finally{echo "F";throw new Exception("stop");}', 'FD7stop'),
    ], constraints='T:Element', type_arguments=('Item',), result='?vector<T>',
       main='try{$r=probe<Item>(new Item());}catch(Exception $e){echo $e->get_message();}'),
    *comparisons('cancel', '', [
        Probe('checked_move_cancel', '$a vector<T>=[$z];try{return move($a);}finally{echo "F";throw new Exception("stop");}', 'Fstop'),
    ], constraints='T:Element', type_arguments=('string',), result='result<vector<T>>',
       main='try{$r=probe<string>("managed text exceeding inline storage");}catch(Exception $e){echo $e->get_message();}'),
    *comparisons('parameters', '', [
        Probe('supplied', 'return ($x??7)+(int)$z;', '6'),
    ], parameters='T $z,?int $x', arguments='2,4'),
    *comparisons('parameters', '', [
        Probe('omitted', 'return ($x??7)+(int)$z;', '9'),
    ], parameters='T $z,?int $x=null', arguments='2'),
    *comparisons('parameters', '', [
        Probe('given', 'return ($x??7)+(int)$z;', '6'),
    ], parameters='T $z,?int $x=null', arguments='2,4'),
    *comparisons('parameters', '', [
        Probe('optional_input', 'return $x;', '2|true'),
    ], parameters='T $z,?vector<int> $x', result='?vector<int>', main='''
        $v vector<int>=[2];$a vector<int>=probe<int>(2,$v);$b=probe<int>(0,null);
        echo $a[0],"|",($b===null);
    '''),
    *comparisons('copy', '', [
        Probe('nullable_copy', '$v vector<int>=[(int)$z];return $v;', '8|2'),
    ], result='?vector<int>', main='$x=probe<int>(2);$y=$x;$x[0]=8;echo $x[0],"|",$y[0];'),
    *comparisons('copy', '', [
        Probe('payload_copy', '$v vector<int>=[(int)$z];return $v;', '8|2'),
    ], result='result<vector<int>>', main='$x vector<int>=probe<int>(2);$y=$x;$x[0]=8;echo $x[0],"|",$y[0];'),
    *comparisons('copy', '', [
        Probe('result_copy', '$v vector<int>=[(int)$z];return $v;', '',
              source_error='Cannot copy a whole result'),
    ], result='result<vector<int>>', main='$a=probe<int>(2);$b=$a;'),
    *comparisons('lifetime', ITEM, [
        Probe('owner_copy', BUILD + 'return $items;', '2|trueD2'),
        Probe('move_fixed', BUILD + 'return move($items);', '2|trueD2'),
    ], result='?vector<Item>', main='$x=probe<int>(2);$y=$x;$x=null;echo $y[0]->id,"|",($x===null);'),
    *comparisons('lifetime', ITEM, [
        Probe('owner_cancel', BUILD + '''
            try {return $items;} finally {echo "F";throw new Exception("stop");}
        ''', 'FD2stop|7D7'),
    ], result='?vector<Item>', main='''
        $old=new Item();$a ?vector<Item>=[$old];
        try {$a=probe<int>(2);} catch(Exception $e) {echo $e->get_message(),"|",$a[0]->id;}
    '''),
    *comparisons('lifetime', '', [
        Probe('checked_cancel', '''
            $v vector<int>=[(int)$z];
            try {return $v;} finally {echo "F";throw new Exception("stop");}
        ''', 'Fstop|7'),
    ], result='result<vector<int>>', main='''
        $a vector<int>=[7];
        try {$x vector<int>=probe<int>(2);$a=$x;} catch(Exception $e) {echo $e->get_message(),"|",$a[0];}
    '''),
)


if __name__ == '__main__':
    main(CASES, probe_only=True)
