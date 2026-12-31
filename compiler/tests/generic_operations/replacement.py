"""Check Element replacement when retiring an owner writes back into the same slot."""
import argparse
from collections import Counter
import json
import os
from pathlib import Path
import re
import subprocess
from tempfile import TemporaryDirectory

from counts import invoke, measure, service
from semantic import ROUTES


OPERATIONS = {
    'publish': '(T &$slot,const T &$next):void { $slot=$next; }',
    'checked': '(T &$slot,T $next,int $divisor):T { $copy=$next; $n=1/$divisor; return $slot=$copy; }',
    'store': '(T &$slot,T $next):void { $slot=$next; }',
    'save': '(T &$slot,T $next):T { return $slot=$next; }',
    'relay': '(T $next,T &$slot):T { return SAVE($slot,$next); }',
    'local': '(T &$slot,T $next):T { $copy=($slot=$next); return $copy; }',
    'alias': '(T &$slot,const T &$next):T { return $slot=$next; }',
    'prior': '(T &$slot,T $next):T { $old=$slot; $slot=$next; return $old; }',
}
# D records the published owner observed during destruction. X marks the
# last release of the incoming owner, including cleanup of the failing RHS.
TRACE = b'D2X9|D2:2:9X|D2:2:9X|D2:2:9X|D2:2:9X|1:1D2X9|D2:2:9:8X|1:2D2X9|D2:92|' * len(ROUTES)
# Both heap and inline owners must publish the two incoming elements before
# the old element retires. Its replacement of the first element must survive.
TRACE += b'H2I2:11|'


def program():
    source = [Path(__file__).with_suffix('.phs').read_text()]
    calls = []
    for argc, route in enumerate(ROUTES, 2):
        names = {}
        for name, body in OPERATIONS.items():
            target = route + '_' + name
            actual = 'Box' if name == 'publish' else 'Item'
            if route == 'direct':
                body = body.replace('T', actual)
                names[name] = target
            else:
                body = '<T>' + body.replace(' {', ' where T:Element {')
                names[name] = target + f'<{actual}>'
            if route == 'special':
                source.append('#[Specialize]')
            if name == 'relay':
                body = body.replace('SAVE', names['save'].replace('<Item>', '<T>'))
            source.append(f'function {target}{body}')
        source.append(f'function run_{route}():void {{')
        source.append("""
if (cli_argc()==={argc}) {{
    $unchanged=new Item();
    try {{ {save}($unchanged,failing(0)); }} finally {{ echo $unchanged->n; }}
}}
if (cli_argc()==={checked_argc}) {{
    $untouched=new Item();
    try {{ {checked}($untouched,incoming(),0); }} finally {{ echo $untouched->n; }}
}}
if (cli_argc()>1) return;
$h=occupied();
{store}($h->current,incoming());
echo $h->current->n,"|";
$h=occupied();
$saved={save}($h->current,incoming());
echo ":",$saved->n,":",$h->current->n;
$saved=new Item();
echo "|";
$h=occupied();
$via={relay}(incoming(),$h->current);
echo ":",$via->n,":",$h->current->n;
$via=new Item();
echo "|";
$h=occupied();
$local={local}($h->current,incoming());
echo ":",$local->n,":",$h->current->n;
$local=new Item();
echo "|";
$h=occupied();
$valid={checked}($h->current,incoming(),1);
echo ":",$valid->n,":",$h->current->n;
$valid=new Item();
echo "|";
$h=occupied();
$self={alias}($h->current,$h->current);
echo $self->n,":",$h->current->n;
$self=new Item();
{store}($h->current,incoming());
echo $h->current->n,"|";
$h=occupied();
$h->other=incoming();
$borrowed={alias}($h->current,$h->other);
echo ":",$borrowed->n,":",$h->current->n,":",$h->other->n;
$borrowed=new Item();
echo "|";
$h=occupied();
$old={prior}($h->current,incoming());
echo $old->n,":",$h->current->n;
$old=new Item();
echo $h->current->n,"|";
$group=new Group();
$group->current->item->parent=$group;
$next Box;
$next->item->n=2;
{publish}($group->current,$next);
echo ":",$group->current->item->n,$next->item->n,"|";
}}
""".format(argc=argc, checked_argc=argc + len(ROUTES), **names))
        calls.append(f'run_{route}();')
    return '\n'.join(source + calls + ['if (cli_argc()===1) verify_buffers();', 'return 8;'])


def verify(work, sdk, compact=True):
    os.environ.update(SCPP_COMPACT_BUFFER='1' if compact else '0', XDEBUG_MODE='off', SCPP_SHARED_GENERICS='unified', SCPP_GENERIC_VISIBILITY='shared')
    app = work / 'app'
    app.mkdir()
    module = dict(name='app', general_api=True, dependencies={'runtime': {'modules': ['numeric']}})
    (app / 'module.json').write_text(json.dumps(module))
    source = program()
    if not compact:
        source = source[:source.index('class Bucket')] + source[source.index('function direct_publish'):]
        source = source.replace('if (cli_argc()===1) verify_buffers();', '')
    (app / 'main.phs').write_text(source)
    trace = TRACE if compact else TRACE.removesuffix(b'H2I2:11|')
    if sdk:
        exe = subprocess.check_output([sdk / 'scpp', 'build', app], text=True).strip()
        generated = app / '.scpp/debug/compiler/generated'
        manifest = json.loads((generated / 'llvm-manifest.json').read_text())
        for path in manifest['sources'].values():
            subprocess.run(['opt-18', '-passes=verify', '-disable-output', generated / path], check=True)
    else:
        generated = work / 'gen'
        process = service(app, generated)
        try:
            report = invoke(process)
            assert 'error' not in report, report
        finally:
            process.stdin.close()
            process.wait()
        measure(generated, work / 'native', trace)
        exe = work / 'native/program'
        manifest = json.loads((generated / 'manifest.json').read_text())
    failures = [b'FX1'] * len(ROUTES) + [b'X1'] * len(ROUTES)
    for count, trace in enumerate([trace] + failures):
        result = subprocess.run([exe, *(['arg'] * count)], capture_output=True, timeout=5)
        expected = (1, trace, b'division_by_zero\n') if count else (8, trace, b'')
        assert (result.returncode, result.stdout, result.stderr) == expected, (count, result)
    text = (generated / manifest['sources'][manifest['entry']]).read_text()
    shared = re.findall(r'^(?:define i64 @fn_g\.|extern "C" [^\n]*?void scpp_g_)(\w+)\([^\n]*\) \{', text, re.M)
    concrete = re.findall(r'^[^\n;]*?fn_Q_\w+_generic_internal_\d+_(\w+)_internal_64_[a-f0-9]{64}\([^\n]*\) \{', text, re.M)
    assert Counter(shared) == Counter('shared_' + name for name in OPERATIONS), shared
    assert Counter(concrete) == Counter('special_' + name for name in OPERATIONS), concrete
    print('LLVM 2' if sdk else 'C++', 'owner replacement, reentry and failure passed')


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--sdk', type=Path)
    parser.add_argument('--noncompact', action='store_true')
    args = parser.parse_args()
    with TemporaryDirectory(prefix='generic-replacement-') as tmp:
        verify(Path(tmp), args.sdk, not args.noncompact)
