"""Qualify materialized boxed instance fields through ordinary installed sources."""
import argparse
import json
from pathlib import Path
import tempfile

import check
from positional_check import attach
from public_check import app, denies, install_profile, observe, package_at
from removal_check import EARLIER, PROFILE, native_program


ROOT = Path(__file__).resolve().parents[3]
FIXTURE = Path(__file__).with_name('instance_fields')
PEER = (FIXTURE/'peer.phs').read_text()
MAIN = (FIXTURE/'main.phs').read_text()
PREFIX = (b'truetrue|initial mixed text retained after detachment|new mixed text|'
          b'initial mixed text retained after detachment|34true|replacement heap text|new mixed text|')
SUCCESS = PREFIX + b'initial heap text for the record snapshot|drop:7|a heap text that outlives its enclosing class|drop:9|'


def client(work, name, source=MAIN, peer=PEER):
    project = app(work, name, source, {}, general=True)
    attach(project, 'peer.phs', peer)
    return project


def audit(sdk, work, name, source, peer, expected, sanitize):
    project = client(work, name, source, peer)
    observe(sdk, project, expected)
    probe = work/('audit-'+name)
    probe.mkdir()
    (probe/'gen').symlink_to(project/'.scpp/debug/compiler/generated')
    test = check.rollback.compile_probe(probe, probe, sanitize)
    count, output = check.rollback.run(test, 0)
    assert output == expected
    return [check.rollback.run(test, ordinal)[1] for ordinal in range(1, count+1)]


def allocations(sdk, work, sanitize):
    replace = r'''
$row=make_row("prior owned text stored in a mixed field",5,"old record label beyond inline storage");
$new=make_row("replacement owned text waiting for publication",9,"new record label beyond inline storage");
$ok=false;
echo "replace|";
try { replace_row($row,$new); $ok=true; }
finally { if (!$ok) echo (string)$row->value,"|",(int)$row->shared,"|",$row->label,"|"; }
echo (string)$row->value,"|",(int)$row->shared,"|",$row->label,"|";
'''
    outcomes = audit(sdk, work, 'record-replace', replace, PEER,
                     b'replace|replacement owned text waiting for publication|9|new record label beyond inline storage|',
                     sanitize)
    preserved = b'replace|prior owned text stored in a mixed field|5|old record label beyond inline storage|'
    assert preserved in outcomes, outcomes

    heap_peer = r'''
class RollbackBox {
    public mixed $value;
    public dynamic $shared;
    public string $label;
    public int $id;
    public function __construct(mixed $value,dynamic $shared,int $id) {
        $this->id=$id;
        $this->value=$value;
        $this->shared=$shared;
        if ($id===1) $this->label="old";
        else $this->label="a heap record label copied after both boxed fields are live";
    }
    public function __destruct() { echo "drop:",$this->id,"|"; }
}
function create(mixed $value,dynamic $shared,int $id):RollbackBox {
    return new RollbackBox($value,$shared,$id);
}
'''
    heap = r'''
$payload mixed="a heap text held by a mixed field during constructor rollback";
$alias dynamic=[];
$alias["some key"]=3;
$owner=create(17,19,1);
$ok=false;
echo "construct|";
try { $owner=create($payload,$alias,2); $ok=true; }
finally { if (!$ok) echo (int)$owner->value,(int)$owner->shared,$owner->label,"|"; }
echo is_string($owner->value),"|",(int)$owner->shared["some key"],"|",$owner->label,"|";
'''
    created = audit(sdk, work, 'constructor-replace', heap, heap_peer,
                    b'construct|drop:1|true|3|'
                    b'a heap record label copied after both boxed fields are live|drop:2|', sanitize)
    old_owner = b'construct|1719old|drop:1|'
    assert created[-2:] == [old_owner,old_owner] and not any(b'drop:2' in output for output in created), created
    print(f'{len(outcomes)} record and {len(created)} constructor acquisition denials leave zero live blocks. '
          f'{outcomes.count(preserved)} record failures preserve the old fields. '
          'Allocation and late initialization failures preserve the previous heap owner.', flush=True)


def qualify(preview, work, sanitize):
    stage, previous = work/'stage', work/'prior-v4'
    for sdk, profile in ((stage, PROFILE), (previous, EARLIER)):
        check.run(['bash', ROOT/'runtime_2/stage.sh', sdk])
        install_profile(sdk, profile)
    for sdk, pin in (
        (stage, 'e25ae53db7d2ac7f36809e8afe9ef3997fe0c5b39dd38dec9b14f91ace3e7aba'),
        (previous, '6f2b932688f39ccbc91439624c5c281e529a320a2b966e10fc8aa0028680d2fc'),
    ):
        manifest, _, archive = package_at(sdk/'runtime_2/json')
        assert manifest['publication'] == pin and archive.is_file(), manifest
    sdk = work/'relocated sdk'
    stage.rename(sdk)
    project = client(work, 'instance-field-client')
    oracle = native_program(preview, project, work)
    for args, expected in (([], (0,SUCCESS,b'')), (['x'], (1,PREFIX+b'drop:9|',b'boxed_scalar_kind\n'))):
        native = check.run([oracle,*args], check=False)
        assert (native.returncode,native.stdout,native.stderr) == expected, native
        for options in ([], ['--release']):
            result = check.run([sdk/'scpp','run',project,*options,'--',*args], check=False)
            assert (result.returncode,result.stdout,result.stderr) == expected, (options,result)
    for mode in ('debug','release'):
        bundle = json.loads((project/f'.scpp/{mode}/compiler/generated/llvm-manifest.json').read_text())
        assert not any(bundle[key] for key in ('link_inputs','native_sources','helper_calls','support_sources','bindings')), bundle
    print('Detached installed Debug and Release match native success and checked failure.', flush=True)

    denies(previous, project, b'Unsupported instance field type: mixed')
    denies(sdk, app(work, 'static-denial', 'class NoStatic { public static mixed $value=null; }', {}),
           b'Unsupported static property type: mixed')
    edit = project/'peer.phs'
    edit.write_text(PEER.replace('    public mixed $value;', '    public int $unrelated;\n    public mixed $value;', 1))
    observe(sdk, project, SUCCESS)
    edit.unlink()
    denies(sdk, project, b'peer.phs')
    edit.write_text(PEER)
    observe(sdk, project, SUCCESS)
    observe(sdk, client(work, 'fresh-instance-fields'), SUCCESS)
    print('Prior pins and field-layout edit, deletion and fresh recovery verified.', flush=True)
    allocations(sdk, work, sanitize)


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('preview', type=Path)
    parser.add_argument('--work', type=Path)
    parser.add_argument('--sanitize', action='store_true')
    args = parser.parse_args()
    if args.work:
        args.work.mkdir()
        qualify(args.preview.resolve(), args.work.resolve(), args.sanitize)
    else:
        with tempfile.TemporaryDirectory(prefix='scpp-boxed-instance-field-') as name:
            qualify(args.preview.resolve(), Path(name), args.sanitize)
