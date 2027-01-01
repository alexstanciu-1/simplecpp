"""Compact whole vector ownership with the staged authored provider."""
import json
import os
from pathlib import Path
import re
import shutil
import subprocess


def metadata(root, work):
    install = work/'nullable_vector_catalog'
    metadata_dir = install/'compiler/metadata'
    shutil.copytree(root/'compiler/metadata', metadata_dir)
    shutil.copytree(root/'compiler/host', metadata_dir.parent/'host')
    (install/'tools').symlink_to(root/'tools', target_is_directory=True)
    target = metadata_dir/'linux-x86_64.json'
    facts = json.loads(target.read_text())
    original = facts['nullable_storage']['nullable_vector']
    for key, value in [('offset', 8), ('size', 24), ('alignment', 4), ('counter_bits', 64),
                       ('member', 'other'), ('null', [None, 0, 0])]:
        facts['nullable_storage']['nullable_vector'] = dict(original, **{key: value})
        target.write_text(json.dumps(facts))
        run = subprocess.run([os.getenv('PHP', 'php'), metadata_dir/'publish.php', install/'compiler/generated'],
                             capture_output=True, text=True)
        assert (run.returncode, run.stderr) == (1, 'Invalid reserved nullable layout nullable_vector\n'), run
    assert not (install/'compiler/generated').exists()

    # A reduced target can withdraw a result protocol independently of owner storage.
    shutil.copytree(root/'compiler', install/'compiler', dirs_exist_ok=True,
                    ignore=shutil.ignore_patterns('generated', 'metadata', 'tests'))
    facts['nullable_storage']['nullable_vector'] = original
    probe = r"""require 'compiler/boot.php';
require_once 'compiler/05_backend/lowering/scalars.php';
require_once 'compiler/05_backend/emit_llvm_2/target.php';
echo json_encode([\scpp\compiler\type_registry::AUTHORED_AGGREGATE_RESULTS,
                  \scpp\compiler\Llvm2_Target::services()], JSON_THROW_ON_ERROR);"""
    php = os.getenv('PHP', 'php')
    for enabled in (True, False, True):
        selected = dict(facts)
        if not enabled:
            selected['services'] = [s for s in facts['services'] if s != 'authored-sentinel-vector-string']
        target.write_text(json.dumps(selected))
        subprocess.run([php, metadata_dir/'publish.php', install/'compiler/generated'], check=True, cwd=install)
        bindings, services = json.loads(subprocess.check_output([php, '-r', probe], cwd=install))
        assert bindings['result<vector<string>>'] == 'authored-result-vector-string'
        assert 'authored-result-vector-string' in services
        for payload, suffix in [('vector<string>', 'vector-string'), ('hash<string,string>', 'hash-string'),
                                ('hash<string,int64>', 'hash-int-string'), ('vector<vector<string>>', 'vector-string-rows'),
                                ('vector<hash<string,string>>', 'vector-named-rows'),
                                ('vector<regex_offset_capture>', 'vector-regex-offset')]:
            service = 'authored-sentinel-' + suffix
            assert bindings.get(f'result_or_false<{payload}>') == (service if enabled else None)
            assert (service in services) == enabled


def verify_append_presence(case, verify_ir, inject, work, check, build):
    def ir(name):
        return [item.read_bytes() for item in sorted((work/name/'gen').glob('llvm-*.ll'))]

    def presence_calls(name):
        app = b'\n'.join(ir(name)).decode()
        body, = re.findall(r'define [^\n]+ @fn_append_range\([^\n]+\{\n(.*?)\n\}', app, re.S)
        return len(re.findall(r'call i1 @nullable\.[\w.]+\.present\(', body))

    name = 'nullable_vector_append_presence'
    source = '''
        function argument(int $value):int {return $value;}
        function append_range(int $limit):int {
            $items vector<int>; $value ?vector<int> = move($items);
            if (!isset($value)) return -1;
            $value->reserve($limit);
            for ($element=0; $element<$limit; $element++) {$value[]=$element;}
            return $value->size();
        }
        echo append_range(0),"|",append_range(3);
    '''
    check(source, out='0|3', name=name)
    # The source guard and the reserve and size checks still observe presence.
    assert presence_calls(name) == 3
    checked = source.replace('$value[]=$element;', '$value[]=argument($element);')
    assert check(checked, out='0|3', name=name)['linked']
    assert presence_calls(name) == 4
    build(checked.replace('argument($element)', '$missing'), name=name, reject='missing')
    recovered = check(checked, out='0|3', name=name)
    clean_name = name + '_clean'
    clean = check(checked, out='0|3', name=clean_name)
    assert ir(name) == ir(clean_name)
    assert Path(recovered['executable']).read_bytes() == Path(clean['executable']).read_bytes()
    assert check(source, out='0|3', name=name)['linked']
    assert presence_calls(name) == 3

    reserve_only = source.replace('if (!isset($value)) return -1;', '')
    check(reserve_only, out='0|3', name=name)
    # Reserve's checked fallthrough is the sole proof in this variant.
    assert presence_calls(name) == 2
    absent = reserve_only.replace('move($items);', 'null;')
    check(absent,1,'','carrier_no_value\n',name=name)
    cleared = reserve_only.replace('$element=0;', '$element=0, $value=null;')
    check(cleared,1,'','carrier_no_value\n',name=name)
    assert presence_calls(name) == 3

    case('nullable_vector_append_presence_failure', '''
        $items vector<int>; $value ?vector<int> = move($items);
        try {
            if (!isset($value)) return 0;
            for ($element=0; $element<1; $element++) {$value[]=$element;}
        } finally {echo isset($value),"|",$value->size();}
    ''', out='true|1')
    # Optimized callers may inline their visibility copy of the append body.
    verify_ir('nullable_vector_append_presence_failure',1,'true|0','allocation_failed\n',lambda text:inject(text,1),provider=None)

    case('nullable_vector_append_reset_by_rhs', '''
        class Box{public ?vector<int> $slot;}
        function clear_slot(Box $alias):int {echo "R"; $alias->slot=null; return 3;}
        $box=new Box(); $items vector<int> =[2]; $box->slot=move($items);
        try {
            if (!isset($box->slot)) return 0;
            for ($i=0; $i<2; $i++) {$box->slot[]=clear_slot($box);}
        } finally {echo "F|",isset($box->slot);}
    ''',1,'RF|false','carrier_no_value\n')
    case('nullable_vector_append_reset_on_backedge', '''
        $items vector<int>; $value ?vector<int> = move($items);
        try {
            if (!isset($value)) return 0;
            for ($i=0; $i<3; $i++) {
                echo $i; $value[]=$i;
                if ($i===1) {$value=null; continue;}
            }
        } finally {echo "F";}
    ''',1,'012F','carrier_no_value\n')
    case('nullable_vector_append_absent_zero_trip', '''
        $value ?vector<int> = null;
        for ($i=0; $i<0; $i++) {$value[]=$i;}
        echo "done";
    ''', out='done')


def verify_authored_inline(case, verify_rollback):
    record = '''
        struct Point {
            public int $id = 0;
            public string $label = "";
            public function __destruct() { echo "D",$this->id,"|"; }
        }
        $first Point;
        $first->id = 1;
        $first->label = str_repeat("first", 12);
        $next Point;
        $next->id = 2;
        $next->label = str_repeat("second", 12);
    '''
    transitions = '''
        $rows vector<?Point> = [null];
        $rows[0] = null;
        if ($rows[0]) { return 61; }
        echo "absent|";
        $rows[0] = $first;
        echo "present|";
        $rows[0] = $next;
        echo "replaced|";
        $rows[0] = null;
        echo "cleared|";
        $rows[0] = $first;
        $rows->clear();
        echo "end|";
    '''
    retired = 'absent|present|D1|replaced|D2|cleared|D1|end|D2|D1|'
    case('nullable_inline_authored_text', record + transitions, out=retired)
    words = '\n'.join(line for line in record.splitlines() if '$label' not in line and '->label' not in line)
    case('nullable_inline_authored_words', words + transitions, out=retired)

    name = 'nullable_inline_authored_replace'
    replacement = 'armed|D1|saved:2:' + 'second'*12 + '|retire|D2|D2|D1|'
    case(name, record + '''
        $rows vector<?Point> = [null];
        $rows[0] = $first;
        echo "armed|";
        try {
            $rows[0] = $next;
        } finally {
            echo "saved:",$rows[0]->id,":",$rows[0]->label,"|";
        }
        echo "retire|";
    ''', out=replacement)
    previous = 'armed|saved:1:' + 'first'*12 + '|D1|D2|D1|'
    # The scratch and text acquisitions may be in different emitted units from setup.
    verify_rollback(name, (6, 7), previous, replacement)

    name = 'nullable_inline_authored_range_copy'
    replacement = 'armed|saved:3:true:1:2|retire|D2|D1|D2|D1|D2|D1|'
    case(name, record + '''
        $rows vector<?Point>;
        $rows->reserve(3);
        $rows[] = $first;
        $rows[] = null;
        $rows[] = $next;
        $target vector<?Point> = [null];
        echo "armed|";
        try {
            $target = $rows;
        } finally {
            echo "saved:",count($target),":",isset($target[0]),":",$rows[0]->id,":",$rows[2]->id,"|";
        }
        echo "retire|";
    ''', out=replacement)
    # The last failure discards the first completed copy without authored
    # retirement. The absent row and the partially acquired row never retire.
    previous = 'armed|saved:1:false:1:2|D2|D1|D2|D1|'
    verify_rollback(name, (9, 10, 11), previous, replacement)


def verify_nested_inline(case, verify_rollback):
    case('nested_nullable_text_range', r'''
        struct Field {public string $text;}
        struct Inner {public Field $leaf;}
        struct Row {public Inner $left; public Inner $right;}
        $row Row;
        $left = "a long first heap\0backed text";
        $right = "a long second heap\0backed text";
        $row->left->leaf->text = $left;
        $row->right->leaf->text = $right;
        $rows vector<?Row> = [null, $row];
        $saved = $rows;
        $rows->reserve(12);
        if (isset($rows[0]) || $rows[1]->right->leaf->text !== $right) {return 1;}
        $rows[0] = $row;
        $rows[1] = null;
        $row->left->leaf->text = "changed";
        if ($rows[0]->left->leaf->text !== $left || isset($rows[1])) {return 2;}
        $rows->remove(0);
        if (count($rows) !== 1 || isset($rows[0]) || isset($saved[0]) || $saved[1]->right->leaf->text !== $right) {return 3;}
        $buffer buffer<?Row>;
        $buffer->grow_to(1);
        $buffer->construct_next($saved[1]);
        $extracted = $buffer->read_initialized(0);
        echo $extracted->right->leaf->text;
    ''', out='a long second heap\0backed text')

    name = 'nested_nullable_authored_range_copy'
    success = 'armed|saved:3:true:1:2|retire|D2|D1|D2|D1|D2|D1|'
    case(name, r'''
        struct Field {public string $text;}
        struct Ticket {
            public int $id;
            public Field $left;
            public Field $right;
            public function __destruct(){echo "D",$this->id,"|";}
        }
        $first Ticket;
        $first->id = 1;
        $first->left->text = "one long first heap\0backed text";
        $first->right->text = "one long second heap\0backed text";
        $next Ticket;
        $next->id = 2;
        $next->left->text = "two long first heap\0backed text";
        $next->right->text = "two long second heap\0backed text";
        $rows vector<?Ticket>;
        $rows->reserve(3);
        $rows[] = $first;
        $rows[] = null;
        $rows[] = $next;
        $target vector<?Ticket> = [null];
        echo "armed|";
        try {
            $target = $rows;
        } finally {
            echo "saved:",count($target),":",isset($target[0]),":",$rows[0]->id,":",$rows[2]->id,"|";
        }
        echo "retire|";
    ''', out=success)
    previous = 'armed|saved:1:false:1:2|D2|D1|D2|D1|'
    # Reject the range allocation and each nested text acquisition. The second row's
    # failures unwind the fully acquired first row without calling its authored destructor.
    verify_rollback(name, (15, 16, 17, 18, 19), previous, success)


    name = 'nullable_authored_children_rollback'
    success = ('D2|D1|D4|D3|ARM|FIN|2:1D2|D1||end|'
               'D4|D3|D2|D1|D4|D3|D2|D1|D4|D3|D2|D1|D4|D3|D2|D1|')
    source = r'''
        struct Child {
            public int $id;
            public string $text;
            public function __destruct(){echo "D",$this->id,"|";}
        }
        struct Row {public Child $left; public Child $right;}
        $first Row;
        $first->left->id = 1;
        $first->left->text = "first long left heap\0backed text";
        $first->right->id = 2;
        $first->right->text = "first long right heap\0backed text";
        $next Row;
        $next->left->id = 3;
        $next->left->text = "second long left heap\0backed text";
        $next->right->id = 4;
        $next->right->text = "second long right heap\0backed text";
        struct Holder {public ?Row $value; public string $tail;}
        $one Holder;
        $one->value = $first;
        $one->tail = "often a third allocated string in same row";
        $two Holder;
        $two->value = $next;
        $two->tail = "often a third allocated string in second row";
        $rows vector<Holder> = [$one,$two];
        $target vector<Holder>;
        echo "ARM|";
        try {
            $target = $rows;
        } finally {
            echo "FIN|", count($target), ":", $rows[0]->value->left->id, "|";
        }
        echo "end|";
    '''
    case(name, source, out=success)
    previous = ('D2|D1|D4|D3|ARM|FIN|0:1D2|D1||'
                'D4|D3|D2|D1|D4|D3|D2|D1|D4|D3|D2|D1|')
    # One descriptor-managed copy contains a guarded row followed by fallible text.
    verify_rollback(name, (25, 26, 27, 28, 29, 30, 31), previous, success)

    owner = (source.replace('public ?Row $value', 'public buffer<?Row> $value')
             .replace('$one->value = $first;', '$one->value->grow_to(1); $one->value->construct_next($first);')
             .replace('$two->value = $next;', '$two->value->grow_to(1); $two->value->construct_next($next);')
             .replace('$rows[0]->value->left->id', '$rows[0]->value->read_initialized(0)->left->id'))

    def dense_trace(trace):
        # Constructing the dense slots adds no temporary drops. Reading one in
        # finally materializes a second owned pair of children for cleanup.
        return trace.replace('1D2|D1||', '1D2|D1|D2|D1||')

    name = 'nullable_authored_children_dense_rollback'
    case(name, owner, out=dense_trace(success))
    # A completed dense field still owns a private prefix when its enclosing record fails.
    verify_rollback(name, tuple(range(27, 36)), dense_trace(previous), dense_trace(success))


def verify_reserved_text_range(case, build, verify_rollback):
    source_text = 'prefix\0this value must be copied through heap storage'
    case('nullable_text_vector_range', r'''
        struct Layout {public ?vector<string> $item;}
        $layout Layout;
        echo layout_sizeof(Layout), ":", layout_alignof(Layout), ":", layout_field_sizeof(Layout,item), "|";
        $source vector<string> = ["prefix\0this value must be copied through heap storage"];
        $empty vector<string>;
        $rows vector<?vector<string>> = [null, $empty, $source];
        $copy = $rows;
        echo isset($rows[0]), "|", isset($rows[1]), ":", count($rows[1]), "|";
        $source[0] = "source edited";
        $rows[0] = $source;
        $rows[2][0] = "row edited";
        $rows[2] = null;
        $rows[1][] = "previously empty";
        echo $rows[0][0], "|", $rows[1][0], "|", isset($rows[2]), "|", isset($copy[0]), "|", count($copy[1]), "|", $copy[2][0];
    ''', out='16:8:16|false|true:0|source edited|previously empty|false|false|0|' + source_text)

    range_text = 'long heap-owned source text\0still counted'
    grown = '3:12:false:0:' + range_text
    name = 'nullable_text_vector_range_growth'
    case(name, r'''
        $text vector<string> = ["long heap-owned source text\0still counted"];
        $present ?vector<string> = move($text);
        $empty vector<string>;
        $rows vector<?vector<string>> = [null, $empty, $present];
        $completed = false;
        try {
            $rows->reserve(12);
            $completed = true;
        } finally {
            if (!$completed) {
                echo "saved:", count($rows), ":", $rows->capacity(), ":", isset($rows[0]), ":", count($rows[1]), ":", $rows[2][0], "|";
                $rows->reserve(12);
                echo "retry|";
            }
            echo count($rows), ":", $rows->capacity(), ":", isset($rows[0]), ":", count($rows[1]), ":", $rows[2][0];
        }
    ''', out=grown)
    # The first outer reserve follows construction of the three nullable entries.
    verify_rollback(name, (10,), 'saved:3:3:false:0:' + range_text + '|retry|' + grown, grown)

    # The same element descriptor serves hash values, raw buffers and generic copies.
    shared_text = 'long heap-backed text\0for descriptor consumers'
    case('nullable_text_vector_range_consumers', r'''
        function copyIt<T>(T $value):T {return $value;}
        $source vector<string> = ["long heap-backed text\0for descriptor consumers"];
        $present ?vector<string> = $source;
        $empty ?vector<string> = null;
        $rows hash<?vector<string>,string> = ["absent" => null, "present" => $source];
        $snapshot = $rows;
        $rows["absent"] = $source;
        $rows["present"] = null;
        $source[0] = "changed";
        $storage buffer<?vector<string>>;
        $storage->grow_to(2);
        $storage->construct_next($empty);
        $storage->construct_next($present);
        $storage->replace_initialized(0, $present);
        $storage->replace_initialized(1, $empty);
        $from_buffer ?vector<string> = $storage->read_initialized(0);
        $cleared ?vector<string> = $storage->read_initialized(1);
        $from_generic ?vector<string> = copyIt($present);
        $absent_generic ?vector<string> = copyIt($empty);
        $present = null;
        echo isset($rows["present"]), ":", isset($snapshot["absent"]), ":", $snapshot["present"][0], "|";
        echo isset($cleared), ":", $from_buffer[0], "|", isset($absent_generic), ":", $from_generic[0];
    ''', out=f'false:false:{shared_text}|false:{shared_text}|false:{shared_text}')

def verify_reserved_scalar_vector_range(case, build, verify_rollback):
    for scalar, literal, rendered in (
        ('byte', ('(byte)0', '(byte)255'), ('0', '255')),
        ('bool', ('false', 'true'), ('false', 'true')),
        ('float', ('0.0', '7.5'), ('0', '7.5')),
    ):
        def fill(source):
            return source.replace('@type@', scalar).replace('@zero@', literal[0]).replace('@other@', literal[1])

        zero, other = rendered
        case(f'nullable_{scalar}_vector_range_consumers', fill('''
            struct Layout {public ?vector<@type@> $item;}
            function snapshot<T>(T $value):T {return $value;}
            echo layout_sizeof(Layout), ":", layout_alignof(Layout), ":", layout_field_sizeof(Layout,item), "|";

            $source vector<@type@> = [@zero@,@other@];
            $empty vector<@type@>;
            $rows vector<?vector<@type@>> = [null, $empty, $source];
            $copy = $rows;
            $rows[0] = $source;
            $rows[2] = null;
            $source[1] = @zero@;
            echo isset($copy[0]), ":", isset($rows[1]), ":", count($rows[1]), ":",
                $rows[0][1], ":", isset($rows[2]), ":", $copy[2][1], "|";

            $original ?vector<@type@> = $copy[2];
            $none ?vector<@type@> = null;
            $items hash<?vector<@type@>,string> = ["absent"=>$none, "present"=>$original];
            $saved = $items;
            $items["absent"] = $original;
            $items["present"] = null;
            echo isset($saved["absent"]), ":", $saved["present"][1], ":", $items["absent"][0], ":",
                isset($items["present"]), "|";

            $buffer buffer<?vector<@type@>>;
            $buffer->grow_to(2);
            $buffer->construct_next($none);
            $buffer->construct_next($original);
            $buffer->replace_initialized(0,$original);
            $buffer->replace_initialized(1,$none);
            $from_buffer ?vector<@type@> = $buffer->read_initialized(0);
            $cleared ?vector<@type@> = $buffer->read_initialized(1);
            $from_generic ?vector<@type@> = snapshot($original);
            $absent_generic ?vector<@type@> = snapshot($none);
            $original = null;
            echo $from_buffer[0], ":", isset($cleared), ":", $from_generic[1], ":", isset($absent_generic);
        '''), out=f'16:8:16|false:true:0:{other}:false:{other}|false:{other}:{zero}:false|{zero}:false:{other}:false')

        name = f'nullable_{scalar}_vector_range_growth'
        grown = f'3:12:false:0:{other}'
        case(name, fill('''
            $source vector<@type@> = [@zero@,@other@];
            $empty vector<@type@>;
            $rows vector<?vector<@type@>> = [null, $empty, $source];
            $completed = false;
            try {
                $rows->reserve(12);
                $completed = true;
            } finally {
                if (!$completed) {
                    echo "saved:", count($rows), ":", $rows->capacity(), ":", isset($rows[0]), ":",
                        count($rows[1]), ":", $rows[2][1], "|";
                    $rows->reserve(12);
                    echo "retry|";
                }
                echo count($rows), ":", $rows->capacity(), ":", isset($rows[0]), ":",
                    count($rows[1]), ":", $rows[2][1];
            }
        '''), out=grown)
        # The reserve follows the six acquisitions for the inner input and the original range.
        verify_rollback(name, (7,), f'saved:3:3:false:0:{other}|retry|' + grown, grown)

    build('struct Field {public int $value;} $rows vector<?vector<Field>>; echo count($rows);',
          reject='Unavailable experimental buffer layout')


def verify(case, verify_ir, inject, work, root, module, check, build, *, verify_rollback):
    metadata(root, work)
    case('nullable_vector_ternary_context', '''
        function choose(bool $flag):bool {echo "C"; return $flag;}
        function item():int {echo "V"; return 2;}
        function fail_vector():vector<int> {echo "F"; throw new Exception("selected failure");}
        function alternatives(bool $flag):void {
            $typed vector<int> = [4];
            $slot ?vector<int> = choose($flag) ? $typed : null;
            echo isset($slot) ? $slot[0] : 0, "|";
            $slot = choose(!$flag) ? null : $typed;
            echo isset($slot) ? $slot[0] : 0, "|";
            $slot = choose($flag) ? [item()] : null;
            echo isset($slot) ? $slot[0] : 0, "|";
            $slot = choose(!$flag) ? null : [item()];
            echo isset($slot) ? $slot[0] : 0, "|";
        }
        alternatives(false);
        alternatives(true);
        $prior vector<int> = [7];
        $slot ?vector<int> = $prior;
        $slot = choose(false) ? fail_vector() : null;
        echo isset($slot), "|";
        $slot = $prior;
        try {
            $slot = choose(true) ? fail_vector() : null;
            return 1;
        } catch (Exception $error) {
            echo $error->get_message(), "|", $slot[0];
        }
    ''', out='C0|C0|C0|C0|C4|C4|CV2|CV2|Cfalse|CFselected failure|7')
    verify_append_presence(case, verify_ir, inject, work, check, build)
    verify_authored_inline(case, verify_rollback)
    verify_nested_inline(case, verify_rollback)
    verify_reserved_text_range(case, build, verify_rollback)
    verify_reserved_scalar_vector_range(case, build, verify_rollback)
    case('nullable_vector_zero', '''
        $none ?vector<int> =null;$empty vector<int>;
        $v ?vector<int> =$empty;$copy ?vector<int> =$v;$moved ?vector<int> =move($copy);
        $v=$none;echo isset($moved),"|",isset($v);
    ''',out='true|false')
    # Absence, wrapping plain empty, copying, moving and clearing must all succeed with malloc disabled.
    verify_ir('nullable_vector_zero',0,'true|false','',lambda ir:inject(ir,1))
    case('nullable_vector_geometry', '''
        struct Layout {public ?vector<int> $before;public ?vector<int> $after;public byte $tail;}
        $layout Layout;
        echo layout_sizeof(Layout),"|",layout_alignof(Layout),"|",layout_offsetof(Layout,after),"|",
            layout_offsetof(Layout,tail),"|",layout_field_sizeof(Layout,before),"|",isset($layout->before),isset($layout->after);
    ''',out='40|8|16|32|16|falsefalse')
    case('nullable_vector_lifetime', '''
        $items vector<int>;$items->reserve(9);
        $v ?vector<int> =move($items);
        if(isset($v)) echo $v->capacity(),"|";
        $v[]=12;$copy ?vector<int> =$v;$copy[]=13;$moved ?vector<int> =move($v);
        echo $copy->size(),"|",$moved[0],"|",$moved->capacity(),"|";
        $moved=null;$fallback vector<int> =[17];$items=$moved??$fallback;
        echo isset($moved),"|",$items[0];
    ''',out='9|2|12|9|false|17')
    case('nullable_vector_reserved_empty', '''
        $plain vector<int>=[55];$plain->reserve(12);$v ?vector<int> = move($plain);
        $v->remove(0);echo isset($v),"|",$v->size(),"|",$v->capacity(),"|";
        $v[]=55;$v->clear();echo isset($v),"|",$v->capacity(),"|";
        $v->compact(0);echo isset($v),"|",$v->capacity();
    ''',out='true|0|12|true|12|true|0')
    case('nullable_vector_owned_field', '''
        class Box{public ?vector<string> $slot;}
        $box=new Box();$input vector<string>=["abcdefghijklmnopqrstuvwxyz"];
        echo isset($box->slot),"|";$box->slot=move($input);echo $box->slot[0];
    ''',out='false|abcdefghijklmnopqrstuvwxyz')
    case('nullable_vector_private_unique', '''
        struct PrivateItem {public function __destruct(){echo "U";}}
        function failure():result<string> {return new Exception("owned failure outside the inline text extent");}
        $private unique<PrivateItem> = new PrivateItem();
        $plain vector<int>; $value ?vector<int> = move($plain);
        $value->reserve(2);
        for ($i=0; $i<2; $i++) {$value[]=$i;}
        try {echo $value[1]; $text string = failure();}
        finally {echo isset($value);}
    ''',1,'1trueU','carrier_no_value\n')
    case('nullable_vector_move', '''
        $items vector<int>;$items->reserve(2);$items[]=42;
        $a ?vector<int> =move($items);$b ?vector<int> =move($a);$b=move($b);
        echo $b[0],"|",$b->capacity();
    ''',out='42|2')
    verify_ir('nullable_vector_move',0,'42|2','',lambda ir:inject(ir,2))
    case('nullable_vector_nested', '''
        $child vector<string>;$child[]="abcdefghijklmnopqrstuvwxyz";
        $items vector<vector<string>>;$items[]=$child;
        $from ?vector<vector<string>> =move($items);$copy ?vector<vector<string>> =$from;
        $from=null;echo $copy[0][0];
    ''',out='abcdefghijklmnopqrstuvwxyz')
    case('nested_nullable_vector_collections', '''
        $base vector<int> = [10,11];
        $empty vector<int>;
        $rows vector<?vector<int>> = [$base,null,$empty];
        $map hash<?vector<int>,string> = ["k"=>$base,"empty"=>$empty,"none"=>null];
        $copy_rows = $rows;
        $copy_map = $map;
        $rows[0][0]=90;
        $map["k"][0]=80;
        $rows[1]=$base;
        $map["none"]=$base;
        $rows[2][]=99;
        $map["empty"][]=88;
        $rows[1]=null;
        $map["none"]=null;
        $rows->reserve(9);
        $rows->remove(0);
        $map->remove("k");
        echo $base[0], "|", $copy_rows[0][0], ":", $copy_map["k"][0], "|",
             count($copy_rows[2]),":",count($copy_map["empty"]), "|",
             $rows[1][0],":",$map["empty"][0], "|",
             isset($rows[0][0]),":",isset($map["none"][0]);
    ''',out='10|10:10|0:0|99:88|false:false')
    case('nested_nullable_vector_collection_replace', '''
        $prior vector<int> = [10,11];
        $fresh vector<int> = [90,91,92];
        $rows vector<?vector<int>> = [$prior,null,$prior];
        $map hash<?vector<int>,string> = ["k"=>$prior,"n"=>null,"last"=>$prior];
        $from ?vector<int> = $fresh;
        try {
            $rows[0]=$from;
            $map["k"]=$from;
            $rows=$rows;
            $map=$map;
        } finally {
            echo $rows[0][0],":",$map["k"][0],"|",$rows[2][1],":",$map["last"][1],"|",$from[2];
        }
    ''',out='90:90|11:11|92')
    # The first 23 requests construct both owners and the incoming value.
    # Fail each staged copy, then each map acquisition after the row has committed.
    for acquisitions, preserved in [((24, 25), '10:10|11:11|92'), ((26, 27, 28), '90:10|11:11|92')]:
        verify_rollback('nested_nullable_vector_collection_replace', acquisitions, preserved, '90:90|11:11|92')
    case('nullable_vector_replace', '''
        $old vector<string> =["old allocation abcdefghijklmnopqrstuvwxyz"];
        $keep ?vector<string> =move($old);
        $incoming vector<string> =["incoming one abcdefghijklmnopqrstuvwxyz","incoming two abcdefghijklmnopqrstuvwxyz"];
        $from ?vector<string> =move($incoming);
        try {$keep=$from;} finally {echo $keep[0],"|",$from[1];}
    ''',out='incoming one abcdefghijklmnopqrstuvwxyz|incoming two abcdefghijklmnopqrstuvwxyz')
    for acquisition in (4, 5, 6):
        verify_ir('nullable_vector_replace',1,'old allocation abcdefghijklmnopqrstuvwxyz|incoming two abcdefghijklmnopqrstuvwxyz',
                  'allocation_failed\n',lambda ir:inject(ir,acquisition))
    case('nullable_vector_empty_access', '''
        $v ?vector<int> =null;
        function index():int {echo "index";return 0;}
        echo isset($v[index()]),"|";
        try {echo $v[index()];} finally {echo "F";}
    ''',1,'false|F','carrier_no_value\n')
    build('class Item{} $v ?vector<weak<Item>> =null;',
          reject='Nullable vector element lifetime is outside the compact pilot')
    build('struct R {public int $x;} function clear(?R &$v):void {$v=null;}',
          reject='Nullable records require a synchronous by-value parameter')
    build('function clear(const ?vector<int> &$v):void {$v=null;}',
          reject='Cannot write through read-only')
    build('async function clear(?vector<int> &$v):void {$v=null;}',
          reject='Nullable records require a by-value parameter')
    case('nullable_vector_shared_values', '''
        class Tracked {
            public int $id;
            public function __construct(int $id){$this->id=$id;}
            public function __destruct(){echo "D",$this->id;}
        }
        $item ?Tracked=new Tracked(9);$watch=weak($item);
        $source vector<Tracked>=[$item];
        $a ?vector<Tracked>=$source;
        $b ?vector<Tracked>=$a;
        $item=null;$source=[];$a=null;
        echo "A",lock($watch)!==null,$b[0]->id;
        $b=null;echo "B",lock($watch)===null;
    ''',out='Atrue9D9Btrue')

    saved = module.copy()
    helper = work/'app/nullable_vector_provider.phs'
    provider = '''
        function replace_rows(const ?vector<string> &$view, ?vector<string> &$slot, ?vector<string> $snapshot):int {
            if (count($view) !== 1) return 1;
            $slot = null;
            if (isset($view)) return 2;
            $slot = ["after"];
            if ($view[0] !== "after" || $snapshot[0] !== "original payload larger than inline storage") return 3;
            return 0;
        }
        function replace_map(?hash<int,string> &$slot):void {$slot = ["key" => 37];}
        function relay_map(?hash<int,string> &$slot):void {replace_map($slot);}
        function clear_map(?hash<int,string> &$slot):void {
            $slot = null;
            throw new Exception("cleared");
        }
        function relay(?vector<int> $v):?vector<int> {return $v;}
        function moved(?vector<int> $v):?vector<int> {
            if(isset($v)) $v[]=13;
            try {return move($v);} finally {echo "F";}
        }
        function cancel(int $n):?vector<string> {
            $v vector<string> =["long allocation abcdefghijklmnopqrstuvwxyz"];
            try {return move($v);} finally {echo "F|";echo 12/$n;}
        }
    '''
    source = '''
        $absent ?vector<int> =null;$absent=relay($absent);
        $v vector<int> =[12];$opt ?vector<int> =move($v);$opt=relay($opt);$copied=moved($opt);
        echo isset($absent),"|",$opt->size(),"|",$copied->size(),"|",$copied[1];
    '''
    try:
        module.update(entry='main.phs',sources=['main.phs',helper.name])
        helper.write_text(provider)
        case('nullable_collection_slot_borrows', '''
            class Bucket {public ?hash<int,string> $map;}
            $rows ?vector<string> = ["original payload larger than inline storage"];
            if (replace_rows($rows, $rows, $rows) !== 0 || $rows[0] !== "after") return 4;
            $bucket = new Bucket();
            relay_map($bucket->map);
            if ($bucket->map["key"] !== 37) return 5;
            try {clear_map($bucket->map);return 6;}
            catch (Exception $error) {echo $error->get_message(), "|", isset($bucket->map), "|", $rows[0];}
        ''',out='cleared|false|after')
        case('nullable_vector_delivery',source,out='Ffalse|1|2|13')
        case('nullable_vector_cancel', '''
            $old vector<string> =["old allocation abcdefghijklmnopqrstuvwxyz"];$v ?vector<string> =move($old);
            try {$v=cancel(0);} finally {echo $v[0];}
        ''',1,'F|old allocation abcdefghijklmnopqrstuvwxyz','division_by_zero\n')
        name = 'nullable_vector_delivery'
        changed = provider.replace('$v[]=13','$v[]=18')
        helper.write_text(changed)
        assert check(source,out='Ffalse|1|2|18',name=name)['linked']
        helper.write_text(provider.replace('return $v;','return $missing;'))
        build(source,name=name,reject='missing')
        helper.write_text(changed)
        recovered = check(source,out='Ffalse|1|2|18',name=name)
        clean = check(source,out='Ffalse|1|2|18',name='nullable_vector_clean')
        paths = {label: sorted((work/label/'gen').glob('llvm-*.ll')) for label in (name,'nullable_vector_clean')}
        assert [p.read_bytes() for p in paths[name]] == [p.read_bytes() for p in paths['nullable_vector_clean']]
        assert any('define i64 @fn_relay(ptr %result, ptr %p0)' in item.read_text() for item in paths[name])
        assert Path(recovered['executable']).read_bytes() == Path(clean['executable']).read_bytes()
    finally:
        helper.unlink()
        module.clear()
        module.update(saved)
