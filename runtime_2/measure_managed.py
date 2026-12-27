"""Run outside both staged installations. Arguments are R2 root, reference bootstrap-sdk root and new output directory."""
import json
import os
from pathlib import Path
import statistics
import subprocess
import sys
import time

current, reference, output = (Path(arg).resolve() for arg in sys.argv[1:])
output.mkdir()
pin = json.loads((reference/'text-llvm/selection.json').read_text())['sha256']
repeat = 100000
source = '''
function measure(int $n):int {
    $b buffer<string,4,64>;
    $s="PAYLOAD";
    $sum=0;
    for($i=0;$i<$n;$i++) {
        $b->construct_next($s);
        $b->construct_next($s);
        $b->construct_next($s);
        $b->grow_and_copy_from(MINIMUM,1,$b,0,3);
        $copy=$b->read_initialized(3);
        $sum+=strlen($copy);
        $b->reset();
    }
    return $sum;
}
echo measure(100000);
'''
for length, minimum in [(22,4),(23,4),(23,8)]:
    binaries = []
    for label, root in [('r2',current),('reference',reference)]:
        path = output/f'{label}-{length}-{minimum}'
        app = path/'app'
        app.mkdir(parents=True)
        (app/'module.json').write_text(json.dumps(dict(name='app',sources=['main.phs'],general_api=True)))
        (app/'main.phs').write_text(source.replace('PAYLOAD','a'*length).replace('MINIMUM',str(minimum)))
        env = os.environ.copy()
        if root == current:
            config = dict(runtime_provider='runtime_2',cxx='clang',flags=['-O1'])
            target = root/'compiler/metadata/linux-x86_64.json'
            for key in ('CPLUS_INCLUDE_PATH','LIBRARY_PATH','LD_LIBRARY_PATH'):
                env.pop(key,None)
        else:
            config = dict(cxx='clang++',flags=['-std=c++23','-stdlib=libc++','-O1'],
                          sdk=dict(root=str(root/'text-llvm'),sha256=pin))
            target = root/'text-llvm'/pin/'native-layout/facts.json'
        (path/'config.json').write_text(json.dumps(dict(config,cache=str(path/'cache'))))
        timing = []
        for attempt in range(2):
            start = time.monotonic()
            report = json.loads(subprocess.check_output(['php8.5',root/'compiler/main.php','build',app,target,
                   path/'gen',path/'bin',path/'config.json','--ir-llvm'],cwd=path,env=env))['native']
            timing.append(round(1000*(time.monotonic()-start),1))
            assert not report['cpp_objects']
            if attempt:
                assert not report['linked'] and not report['compiled']
        exe = Path(report['executable'])
        print(path.name,timing,exe.stat().st_size,sum(f.stat().st_size for f in (path/'gen').glob('llvm-*.ll')))
        binaries.append((exe,env,[]))
    for sample in range(10):
        for exe,env,results in binaries[::1 if sample%2 else -1]:
            start = time.monotonic_ns()
            answer = subprocess.check_output([exe],env=env)
            elapsed = time.monotonic_ns()-start
            assert answer==str(repeat*length).encode(),answer
            if sample:
                results.append(elapsed/repeat)
    for exe,_,results in binaries:
        print(exe.parent.parent.name, 'ns/loop', *(round(f(results),2) for f in (min,statistics.median,max)))
