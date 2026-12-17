#!/usr/bin/env python3
"""Act as the capability harness's compiler driver inside a disposable build."""
from benchmark import *
here=P(__file__).resolve().parent
if __name__=='__main__' and 'IMPORT_MODE' in os.environ:
    args=sys.argv[1:]
    worker=None
    for i,src in enumerate(args):
        if not src.endswith('.ll'):continue
        if not worker:worker=Worker(str(here/'worker'),str(here/'owners.bc'))
        dest=src+'.o'
        if os.environ['IMPORT_MODE']=='native' and 'define available_externally' in P(src).read_text():
            from diagnose import declarations
            reduced=declarations(P(src).read_text())
            src=src+'.decl.ll'
            P(src).write_text(reduced)
        count,*_=worker.compile(os.environ['IMPORT_MODE'],src,dest)
        print(os.environ['IMPORT_MODE'],P(src).name,int(count),flush=True)
        args[i]=dest
    if worker:worker.close()
    os.execvp('clang++-18',['clang++-18',*args])
elif __name__=='__main__':
    for mode in ('selected','native','unique'):
        for name in ('owner_formation','owner_capture_lifetime','owner_construction',
                     'managed_field_writes','generalized_results','record_references'):
            sp.run(['python3',root/'compiler/tests/compiler_capabilities/run.py',name,
                    '--clang',here/'verify.py'],env=dict(os.environ,IMPORT_MODE=mode),check=True)
            print('PASS',mode,name,flush=True)
