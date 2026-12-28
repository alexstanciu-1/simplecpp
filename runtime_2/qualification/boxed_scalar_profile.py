"""Focused native observations for a staged Runtime 2 compiler with the opt-in box catalog."""
import json
import os
import re
from pathlib import Path
import subprocess
import sys
import tempfile


def fixture(work, name, main, peers=None):
    project = work / name
    project.mkdir()
    sources = {'main.phs': main, **(peers or {})}
    (project / 'module.json').write_text(json.dumps({
        'name': 'app', 'entry': 'main.phs', 'sources': list(sources), 'general_api': True,
    }))
    for path, source in sources.items():
        (project / path).write_text(source)
    return project


def run(stage, project, operation='run'):
    result = subprocess.run([stage / 'scpp', operation, project], capture_output=True, timeout=5,
                            env=os.environ | {'XDEBUG_MODE': 'off'})
    return result.returncode, result.stdout, result.stderr


def verify(stage, work):
    for family in ('mixed', 'dynamic'):
        cast = fixture(work, family, f'$x {family} = 3; echo (int)$x;')
        assert run(stage, cast) == (0, b'3', b'')
        nonnumeric = fixture(work, family + '_null_failure', f'''
            $x int = 77;
            $attempts int = 0;
            try {{$x = (int)fail_box($attempts);}}
            catch (Exception $failure) {{echo "caught";}}
            finally {{echo $attempts,"|",$x;}}
        ''', {'failure.phs': f'function fail_box(int &$calls):{family} {{++$calls; return null;}}'})
        assert run(stage, nonnumeric) == (1, b'1|77', b'boxed_scalar_kind\n')
        range_error = fixture(work, family + '_range_failure', f'''
            $x {family} = 9223372036854775808.0;
            try {{echo (int)$x;}}
            finally {{echo "range";}}
        ''')
        assert run(stage, range_error) == (1, b'range', b'integer_cast_out_of_range\n')

    values = fixture(work, 'values', '''
        $m mixed = -9223372036854775807-1;
        $d dynamic = true;
        echo (int)$m,"|",(int)$d;
        $m = -17.9;
        $snapshot mixed = relay($m);
        $m = false;
        echo "|",(int)$snapshot,"|",(int)$m,"|", (string)$snapshot;
        $empty mixed = null;
        $d = null;
        echo "|<",$empty,">|<",(string)$empty,">|<","$empty",">|<",$d,">|<",(string)$d,">";
    ''', {'peer.phs': 'function relay(mixed $value):mixed {return $value;}'})
    expected = b'-9223372036854775808|1|-17|0|-17.9|<null>|<null>|<null>|<null>|<null>'
    assert run(stage, values) == (0, expected, b'')
    emitted = list((values / '.scpp/debug/compiler/generated').glob('llvm-*.ll'))
    units = [item.read_text() for item in emitted]
    app = next(unit for unit in units if 'define i32 @main(' in unit)
    peer = next(unit for unit in units if 'define i64 @fn_relay(' in unit)
    for family in ('mixed', 'dynamic'):
        assert f'%r2.box.{family} = type {{ i64, i64, i64 }}' in app
        assert f'alloca %r2.box.{family}, align 8' in app
    assert 'define i64 @fn_relay(ptr %out, ptr %p0)' in peer
    assert 'store %r2.box.mixed' in peer and 'call ' not in peer

    places = fixture(work, 'places', '''
        $d dynamic = false;
        replace_in_peer($d);
        echo (int)$d,"|",(int)largest();
    ''', {'peer.phs': '''
        function replace_in_peer(dynamic &$value):void {$value=-17.5;}
        function largest():mixed {return 9223372036854775807;}
    '''})
    assert run(stage, places) == (0, b'-17|9223372036854775807', b'')

    verify_preparation_boundary(stage, work)
    verify_mixed_move(stage, work)

    # Every peer uses the Simple C++ frontend for its syntax and the same LLVM 2 backend.
    for flavor, peer_source in [
        ('phs', 'function make_box():mixed { $x mixed=VALUE; return $x; }'),
        ('cpp', 'mixed make_box() { mixed x=VALUE; return x; }'),
        ('js', 'function make_box():mixed { let x:mixed=VALUE; return x; }'),
        ('py', 'def make_box() -> mixed:\n    x: mixed = VALUE\n    return x\n'),
    ]:
        main = 'echo (int)make_box();'
        filename = 'peer.' + flavor
        project = fixture(work, 'edit_' + flavor, main, {filename: peer_source.replace('VALUE', '17')})
        assert run(stage, project) == (0, b'17', b''), flavor
        peer = project / filename
        peer.write_text(peer_source.replace('VALUE', '18'))
        assert run(stage, project) == (0, b'18', b''), flavor
        peer.write_text(peer_source.replace('VALUE', '"text"'))
        status, stdout, stderr = run(stage, project)
        assert (status, stdout) == (1, b'') and b'Unsupported boxing into mixed' in stderr, (flavor, stderr)
        recovered_source = peer_source.replace('VALUE', '19')
        peer.write_text(recovered_source)
        recovered = run(stage, project)
        fresh = fixture(work, 'fresh_' + flavor, main, {filename: recovered_source})
        assert recovered == run(stage, fresh) == (0, b'19', b''), flavor

    print('Inline boxed scalar profile passed both families, four syntax flavors, and preparation boundaries.')


def verify_mixed_move(stage, work):
    """Check a concrete generic move and both sides of the pending return."""
    generic = """
        function deliver<T>(T $x):T where T: Movable {return move($x);}
    """
    frozen = fixture(work, "mixed_generic_move", """
        $box mixed = 3;
        $new_box mixed = deliver<mixed>(move($box));
        if ((int)$new_box !== 3) return 17;
        echo (int)$new_box;
    """, {"peer.phs": generic})
    assert run(stage, frozen) == (0, b"3", b"")
    compile_with_clear = list((frozen / ".scpp/debug/compiler/generated").glob("llvm-*.ll"))
    ir = "\n".join(unit.read_text() for unit in compile_with_clear)
    match = re.search(r"^define i64 (@[^\s]+_deliver_internal_[^\s]+)\(ptr %out, ptr %p0\)", ir, re.M)
    assert match, ir
    body = ir[match.end():].split("\n}", 1)[0]
    assert re.search(r"(%[\w.]+) = insertvalue %r2.box.mixed \{i64 0, i64 0, i64 0\}, i64 0, 1\n"
                     r"  store %r2.box.mixed \1, ptr %p0\n", body), body
    assert "call " not in body, body

    finally_case = fixture(work, "mixed_generic_pending", """
        $input mixed=7;
        $out mixed=11;
        try {$out=pending<mixed>(move($input),cli_argc()===2);}
        catch (Exception $failure) {echo $failure->get_message(),":";}
        echo (int)$out,"|";
        $input=9;
        echo (int)$input;
    """, {"peer.phs": generic + """
        function pending<T>(T $x, bool $fail):T where T: Movable {
            try {return deliver<T>(move($x));}
            finally {
                echo "F";
                if ($fail) throw new Exception("cancel");
            }
        }
    """})
    assert run(stage, finally_case) == (0, b"F7|9", b"")
    command = [stage / "scpp", "build", finally_case]
    built = subprocess.run(command, capture_output=True, check=True, timeout=5,
                           env=os.environ | {"XDEBUG_MODE": "off"})
    executable = built.stdout.decode().strip()
    canceled = subprocess.run([executable, "cancel"], capture_output=True, timeout=5)
    assert (canceled.returncode, canceled.stdout, canceled.stderr) == (0, b"Fcancel:11|9", b""), canceled

    self_move = fixture(work, "mixed_local_move", """
        $input mixed=4;
        $input=move($input);
        $result mixed=move($input);
        echo (int)$result;
    """)
    assert run(stage, self_move) == (0, b"4", b"")
    for name, source, error in [
        ("moved_box_read", "$box mixed=3; $out mixed=move($box); echo (int)$box;", b"Value may already be moved: box"),
        ("dynamic_generic_move", generic + "$box dynamic=3; echo (int)deliver<dynamic>(move($box));",
         b"Generic argument must satisfy Movable: dynamic"),
        ("boxed_generic_record", "data struct Wrap<T> where T:Movable {public T $value;} $box Wrap<mixed>;",
         b"Generic record argument has no published generic value transport: mixed"),
    ]:
        require_preparation_denial(stage, fixture(work, name, source), error)


def verify_preparation_boundary(stage, work):
    """The ordinary check command settles source only, before LLVM emission."""
    for name, source, diagnostic in [
        ('string_payload', '$x mixed="text";', b'Unsupported boxing into mixed'),
        ('container', '$x dynamic=[];', b'Boxed literal requires a container provider'),
        ('index', '$x mixed=2;echo (int)$x[0];', b'Boxed indexing requires a container provider'),
        ('family_assignment', '$m mixed=3;$d dynamic=$m;', b'Unsupported boxed conversion to dynamic'),
        ('interpolation', '$x dynamic=3;echo "$x";', b'Unsupported explicit conversion from dynamic to string'),
        ('boxed_vector', '$items vector<mixed>=[];', b'must satisfy implicit Element: mixed'),
        ('boxed_hash', '$items hash<dynamic,string>=[];', b'must satisfy implicit Element: dynamic'),
        ('boxed_key', '$items hash<int,mixed>=[];', b'must satisfy HashKey: mixed'),
        ('boxed_buffer', '$items buffer<mixed>;', b'must satisfy Element: mixed'),
        ('boxed_nullable', '$value ?mixed=null;', b'Unavailable runtime specialization: nullable<mixed>'),
        ('boxed_result', 'function make():result<dynamic> {return null;}', b'Unavailable runtime specialization: result<dynamic>'),
        ('carrier_input', '$optional ?int=null;$value mixed=$optional;', b'Boxing a carrier requires a box carrier-input provider'),
        ('typed_extraction', '$value mixed=2;$out int=$value;', b'Unsupported boxed conversion to int64'),
        ('boxed_global', 'global $value mixed=null;', b'Unsupported namespace-global storage type: mixed'),
        ('boxed_field', 'class Payload {public dynamic $value;}', b'Unsupported instance field type: dynamic'),
        ('boxed_static', 'class Payload {public static dynamic $value;}', b'Unsupported static property type'),
        ('boxed_callback', 'function run(callback<mixed,int> $make):void {}', b'Unsupported callback signature component: mixed'),
        ('boxed_yield', 'function values():Iterator<mixed> {yield 3;}', b'no published yield transport'),
        ('boxed_yield_local', 'function values():Iterator<int> {$m mixed=3;yield (int)$m;}', b'requires a synchronous body'),
        ('boxed_yield_cast', 'function values():Iterator<int> {yield (int)(mixed)3;}', b'requires a synchronous body'),
        ('boxed_operator', '$value dynamic=3;echo $value===null;', b'Boxed operators are unavailable'),
    ]:
        require_preparation_denial(stage, fixture(work, name, source), diagnostic)

    fixtures = Path(__file__).resolve().parents[2] / 'compiler/tests/compiler_capabilities/standard_collections'
    for name, diagnostic in [
        ('boxed_elements', b'Generic argument has no published generic value transport: mixed'),
        ('boxed_policies', b'Boxed indexing requires a container provider'),
        ('boxed_elements_buffer', b'Boxed literal requires a container provider'),
        ('boxed_elements_collections', b'Boxed literal requires a container provider'),
        ('boxed_elements_records', b'Unsupported instance field type'),
    ]:
        source = (fixtures / (name + '.phs')).read_text()
        project = fixture(work, name, source)
        assert (project / 'main.phs').read_bytes() == (fixtures / (name + '.phs')).read_bytes()
        require_preparation_denial(stage, project, diagnostic)


def require_preparation_denial(stage, project, diagnostic):
    status, stdout, stderr = run(stage, project, 'check')
    assert (status, stdout) == (1, b'') and diagnostic in stderr, (project.name, status, stdout, stderr)


if __name__ == '__main__':
    with tempfile.TemporaryDirectory(prefix='scpp-inline-box-check-') as workspace:
        verify(Path(sys.argv[1]).resolve(), Path(workspace))
