"""Language controls for the same prebuilt inputs and map-only memory boundary."""
from pathlib import Path
import json
import os
import statistics
import subprocess as sp
import tempfile

NATIVE=Path(__file__).resolve().parent/'native'
rust=os.environ.get('RUSTC','rustc')
php=['php','-d','opcache.enable_cli=0']
for width in (1,8):
    with tempfile.TemporaryDirectory() as tmp:
        work=Path(tmp)
        (work/'width.rs').write_text(str(width))
        def compile_rs(source,name):
            path=work/(name+'.rs')
            path.write_text(source)
            sp.run([rust,'-C','opt-level=3',path,'-o',work/name],check=True)
            return [work/name]
        bench=(NATIVE/'bench.rs').read_text()
        runs={'php':[*php,NATIVE/'bench.php',str(width)], 'rust':compile_rs(bench,'natural'),
              'rust_reserved':compile_rs(bench.replace('let start=Instant::now();','let start=Instant::now(); table.reserve(n);'),'reserved')}
        samples={name:[] for name in runs}
        order=list(samples)
        for rep in range(12):
            for name in order[rep%3:]+order[:rep%3]:
                samples[name].append(list(map(float,sp.check_output(runs[name],text=True).split())))
        meter=compile_rs((NATIVE/'heap.rs').read_text(),'meter')
        memory={name:list(map(int,sp.check_output(cmd,text=True).split())) for name,cmd in
                [('php',[*php,NATIVE/'heap.php',str(width)]),('rust',meter),('rust_reserved',meter+['reserved'])]}
        print(json.dumps(dict(width=width,samples=samples,memory=memory,
                              median={k:list(map(statistics.median,zip(*v))) for k,v in samples.items()})),flush=True)
