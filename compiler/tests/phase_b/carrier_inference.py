"""Private carrier demands follow the binder through calls without granting source operations."""
import json
import os
from pathlib import Path
import subprocess
import sys
from tempfile import TemporaryDirectory

from support import reject_case, run_case


def reject_export(sdk, source, diagnostic):
    with TemporaryDirectory(prefix='carrier-export-') as tmp:
        root = Path(tmp)
        module = root / 'caps'
        module.mkdir()
        (module / 'module.json').write_text(json.dumps(dict(kind='library', name='caps', sources=['ops.phs'])))
        (module / 'ops.phs').write_text('namespace Values; ' + source)
        config = root / 'config.json'
        config.write_text(json.dumps(dict(runtime_provider='runtime_2', cxx='clang', flags=['-O0'])))
        result = subprocess.run(['php', sdk / 'compiler/main.php', 'build', module,
                                 sdk / 'compiler/metadata/linux-x86_64.json', root / 'gen', root / 'bin',
                                 config, '--ir-llvm'], capture_output=True, text=True, timeout=60,
                                env=dict(os.environ, XDEBUG_MODE='off', SCPP_GENERIC_VISIBILITY='shared'))
        if result.returncode != 1 or diagnostic not in result.stderr or 'Fatal error' in result.stderr:
            raise AssertionError((source, diagnostic, result))


def verify(sdk, form, family):
    leaf = f'function wrap<T>(T $x):{form} {{return $x;}}'
    relay = f'function relay<U>(U $x):{form.replace("T", "U")} where U:Element {{return wrap<U>($x);}}'
    local = f'function local<T>(T $x):T {{$r {form}=$x; $v T=$r; return $v;}}'
    outer = 'function outer<U>(U $x):U where U:Element {return local<U>($x);}'
    # Only the body of local contains a carrier. The outer signature provides no hint.
    run_case(sdk, leaf + relay + local + outer +
             '$r=relay<int>(7); $n int=$r; echo $n; echo outer<int>(9);', '79')
    run_case(sdk, leaf + '$a=wrap<int8>(-7); $x int8=$a; $b=wrap<uint32>(4294967295); $y uint32=$b; echo $x,"|",$y;',
             '-7|4294967295')
    permuted = local.replace('local<T>(T $x):T', 'local<A,T>(A $a,T $x):T where A:Element,T:Element')
    permuted += 'function through<U,V>(U $x,V $a):U { return local<V,U>($a,$x); }'
    run_case(sdk, permuted + 'echo through<int,string>(7,"ok");', '7')
    reject_case(sdk, local + outer + 'echo outer<int>(1); echo outer<string>("bad");',
                f'Unavailable shared carrier layout: {family}<string>')
    run_case(sdk, '#[Specialize]\n' + leaf + '$r=wrap<string>("ok"); $s string=$r; echo $s;', 'ok')
    for operation in ('$sum=$x+$x;', '$same=$x==$x;'):
        reject_case(sdk, local.replace('return $v;', operation + 'return $v;'),
                    'Unsupported binary operands or operator')
    reject_case(sdk, local.replace('return $v;', '$a hash<int,T>=[]; return $v;'),
                'Generic record argument must satisfy HashKey: T')
    diagnostic = f'Export requires an explicit {family} payload guarantee for '
    reject_export(sdk, 'export ' + local, diagnostic + 'T')
    reject_export(sdk, local + 'export ' + outer, diagnostic + 'U')
    print(family, 'private inference and public guarantees passed', flush=True)


if __name__ == '__main__':
    sdk = Path(sys.argv[1]).resolve()
    for form, family in [('?T', 'nullable'), ('result<T>', 'result')]:
        verify(sdk, form, family)
