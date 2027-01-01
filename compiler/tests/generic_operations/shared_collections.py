"""Exercise concrete collection storage and iteration within ordinary and shared PHS functions."""
import argparse
import os
from pathlib import Path
from tempfile import TemporaryDirectory

from shared_cases import Probe, comparisons
from shared_comparisons import check, definitions, verify_ir
from writable_inline_paths import llvm


SLOT = 'struct Slot {public int $n=1;} '
CASES = (
    *comparisons('collections', '''
        function mark(int $n):int {echo $n; return $n;}
        data struct Lookup<V,K> where K:HashKey {
            public int $tag;
            public function read(int $first,const hash<V,K> &$table,K $key,int $last):V {
                echo $first,$last;
                return $table[$key];
            }
        }
    ''', [
        # The arguments print 21 in written order, then the method prints 12 in parameter order.
        Probe('named_table', 'return $b->read(last:mark(2),key:$k,table:$a,first:mark(1));', '211242'),
    ], parameters='Lookup<V,K> $b,const hash<V,K> &$a,K $k', binders=('V', 'K'),
       constraints='K:HashKey', type_arguments=('int', 'string'), result='V', main='''
        $b Lookup<int,string>={tag:1};
        $a hash<int,string>=["key"=>42];
        echo probe<int,string>($b,$a,"key");
    '''),
    *comparisons('collections', SLOT, [
        Probe('borrowed_map', '$h["entry"]->n+=4;return $h["entry"]->n;', '5|51'),
    ], parameters='hash<Slot,string> &$h,T $z',
       main='$x Slot;$h hash<Slot,string>=[];$h["entry"]=$x;echo probe<int>($h,2),"|",$h["entry"]->n,$x->n;'),
    *comparisons('collections', '', [
        Probe('borrowed_words', '$v[0]+=3;return $v[0];', '5|5'),
    ], parameters='vector<int> &$v,T $z', main='$v vector<int>=[2];echo probe<int>($v,2),"|",$v[0];'),
    *comparisons('collections', SLOT, [
        Probe('localSlot', '$x Slot; $a vector<Slot>=[$x]; $a[0]->n=5; return $a[0]->n;', '5'),
        Probe('append', '$x Slot; $a vector<Slot>=[]; $a[]=$x; $a[0]->n++; return 10*$a[0]->n+$x->n;', '21'),
        Probe('hash', '''
            $x Slot;
            $h hash<Slot,string>=[];
            $h["entry"]=$x;
            $h["entry"]->n=5;
            return 10*$h["entry"]->n+$x->n;
        ''', '51'),
        Probe('keys', '''
            $h hash<Slot,string>=[];
            $x Slot;
            $h["key beyond inline storage length"]=$x;
            foreach ($h as $k => &$item) {
                $k="other";
                $item->n=6;
            }
            return $h["key beyond inline storage length"]->n;
        ''', '6'),
        Probe('ensure', '''
            $x Slot;
            $h hash<Slot,int>=[];
            $i=0;
            ($h[$i++] ??= $x)->n+=4;
            ($h[0] ??= $x)->n++;
            return 100*$i+10*$h[0]->n+$x->n;
        ''', '161'),
        Probe('nested', '''
            $x Slot;
            $x->n=7;
            $row vector<Slot>=[$x];
            $a vector<vector<Slot>>=[$row];
            return $a[0][0]->n;
        ''', '7'),
        Probe('missing', '$h hash<Slot,string>=[]; $h["absent"]->n++; return 9;', ''),
    ]),
    *comparisons('collections', SLOT, [
        Probe('read', '$sum=0; foreach ($a as $item) {$sum+=$item->n;} return $sum;', '2|11:1'),
        Probe('iterate', '''
            $sum=0;
            foreach ($a as $i => &$item) {$item->n+=$i+2; $sum+=$item->n;}
            return $sum;
        ''', '7|34:1'),
        Probe('invalidate', 'foreach ($a as &$item) {$a=[];} return 9;', '',
              source_error='during writable foreach'),
    ], parameters='vector<Slot> &$a,T $z',
       main='$x Slot; $a vector<Slot>=[$x,$x]; echo probe<int>($a,2),"|",$a[0]->n,$a[1]->n,":",$x->n;'),
    *comparisons('collections', SLOT + 'class Key {} ', [
        Probe('weak', '''
            $m weak_key_map<Slot,Key>;
            $k=new Key();
            $v=$m->get($k);
            $v->n=7;
            $m->put($k,$v);
            $v->n=3;
            $read=$m->get($k);
            return 10*$read->n+$v->n;
        ''', '73'),
    ]),
)


def verify(sdk, selected, mode):
    os.environ.update(XDEBUG_MODE='off', SCPP_GENERIC_VISIBILITY='shared')
    for case in CASES:
        if case.mode == 'explicit' or (selected and selected != case.name) or (mode and mode != case.mode):
            continue
        print(case.name, case.mode, flush=True)
        with TemporaryDirectory(prefix='shared-collections-') as tmp:
            folder = Path(tmp)
            if case.name == 'missing':
                llvm(folder, sdk, case.source, (1, b'', b'hash_missing_key\n'))
                verify_ir(folder)
                definitions(folder, case)
            else:
                check(folder, sdk, case)


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--sdk', required=True, type=Path)
    parser.add_argument('--case', choices=sorted({case.name for case in CASES}))
    parser.add_argument('--mode', choices=('ordinary', 'shared'))
    args = parser.parse_args()
    verify(args.sdk.resolve(), args.case, args.mode)
