"""Use an installed SDK, including the compiler's ordinary LLVM adapter."""
from pathlib import Path
import json
import subprocess
import sys

sdk, work = (Path(s).resolve() for s in sys.argv[1:])
pin = (sdk/'current').read_text().strip()
app = work/'app'
app.mkdir(parents=True)
(app/'module.json').write_text(json.dumps(dict(name='app', general_api=True, sources=['main.phs'])))
cfg = work/'compiler.json'
cfg.write_text(json.dumps(dict(cxx='clang++', flags=['-std=c++23','-stdlib=libc++','-O2'],
                               sdk=dict(root=str(sdk), sha256=pin))))


def build(target, label, expected):
    out = work/(target+label)
    args = ['php','compiler/main.php','build',app,sdk/pin/'native-layout/facts.json',
            out/'gen',out/'bin',cfg]
    if target == 'llvm':
        args.append('--ir-llvm')
    proc = subprocess.run(args,capture_output=True)
    if expected is None:
        assert proc.returncode and b'Unknown function' in proc.stderr, proc.stderr
        return
    assert not proc.returncode, proc.stderr
    assert subprocess.check_output([out/'bin/program']) == expected
    return json.loads(proc.stdout)['native']


for target in ['cpp','llvm']:
    source = app/'main.phs'
    source.write_text('$s="abcdef"; echo string_byte_slice($s,2,100); return 0;')
    build(target, 'edit', b'cdef')
    noop = build(target, 'edit', b'cdef')
    assert (not noop['linked']) if target == 'llvm' else 'no work to do' in noop['stdout']
    source.write_text('$s="abcdef"; $v=__scpp_bytes($s); return 0;')
    build(target, 'edit', None)
    source.write_text(r'$s="a\0b"; echo string_byte_slice($s,1,100),string_byte_slice($s,-1,2); return 0;')
    for label in ['edit','clean']:
        build(target, label, b'\0b')
    print(target,'slice, no-op, denied application grant and recovery passed')
