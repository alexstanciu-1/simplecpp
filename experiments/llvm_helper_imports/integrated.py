#!/usr/bin/env python3
"""Goal IV controls. Run in scratch after benchmark.py emit, with root set as in benchmark.py."""
from benchmark import P, root, order, run, sp, os, sys, json, statistics, build, now, archive
from diagnose import declarations, probe
import re

sdk = root/'build/clang'
worker = sdk/'scpp_llvm_executor'
policy = json.loads((sdk/'scpp_llvm_helpers.json').read_text())
arms = ['clang', 'plain', 'owners3', 'owners4', 'owners-native', 'decl', 'thin', 'full']


class Batch:
    def compile(self, mode, src, dest):
        src, dest = P(src).absolute(), P(dest).absolute()
        if mode in ('decl', 'native'):
            reduced = src.with_suffix('.decl.ll')
            reduced.write_text(declarations(src.read_text()))
            src = reduced
            mode = 'owners-native'
        dest.write_bytes(b'')
        pair = [str(src),str(dest)]
        request = dict(version=1,lanes=1,level=3,pie=src.suffix == ".bc",functions=True,data=True,units=[pair])
        if mode != 'plain':
            # Exercise all published candidates present in the test input, including otherwise unused declarations.
            names = set(re.findall(r'^(?:define available_externally|declare) .*?@(\w+)\(',src.read_text(),re.M))
            selection = {n:g == 'replace' for g in policy['profiles'][mode] for n in policy['groups'][g] if n in names}
            if selection:
                pair.append(selection)
                request.update(version=2,bundle=dict(path=str(sdk/'scpp_llvm_helpers.bc'),digest=policy['bitcode']))
        p = sp.run([worker],input=json.dumps(request),text=True,capture_output=True)
        assert not p.returncode, (src,mode,p.stdout,p.stderr)
        row, = json.loads(p.stdout)
        return [row[k] for k in ('imported','parse','import','optimize','codegen')]


def measure():
    results = {m:[] for m in arms}
    b = Batch()
    for i in range(-1,6):
        for m in order(arms,i):
            row = build(b,m,'llvm/input/current.ll',m)
            if i>=0:
                results[m].append(row)
    for m in ['cpp',*arms]:
        run('llvm-strip-18','-o',m+'.small',m+'.exe')
        asm = run('llvm-objdump-18','-dC','--no-show-raw-insn',m+'.exe')
        P(m+'.asm').write_text(asm)
        if m not in ('cpp','full','thin'):
            assert ' scpp_owner_' not in run('llvm-nm-18','--extern-only','--defined-only',m+'.o')
        print('build',m,P(m+'.small').stat().st_size,*[round(statistics.median(col),3) for col in zip(*results.get(m,[]))])
    values = {}
    for i in range(20):
        for m in order(['cpp',*arms],i):
            for line in run('./'+m+'.exe','192').splitlines():
                name,val = line.split(',')
                values.setdefault(name,{}).setdefault(m,[]).append(float(val))
    print('op','cpp',*arms)
    for name,row in values.items():
        print(name,*[round(statistics.median(row[m]),3) for m in ['cpp',*arms]])
    probe(b)


def fixtures():
    for mode in ('owners3','owners4','decl'):
        for name in ('owner_formation','owner_capture_lifetime','owner_construction',
                     'managed_field_writes','generalized_results','record_references'):
            sp.run(['python3','-B',root/'compiler/tests/compiler_capabilities/run.py',name,
                    '--clang',P(__file__).absolute()],env=dict(os.environ,SCPP_FIXTURE_PROFILE=mode),check=True)
            print('PASS',mode,name,flush=True)


if __name__ == '__main__':
    if 'SCPP_FIXTURE_PROFILE' in os.environ:
        args = sys.argv[1:]
        for i,src in enumerate(args):
            if src.endswith('.ll'):
                dest = src+'.o'
                Batch().compile(os.environ['SCPP_FIXTURE_PROFILE'],src,dest)
                args[i] = dest
        os.execvp('clang++-18',['clang++-18',*args])
    elif sys.argv[1:] == ['fixtures']:
        fixtures()
    else:
        measure()
