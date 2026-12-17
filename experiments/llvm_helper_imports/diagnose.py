from benchmark import *

def declarations(source):
    for row in json.loads((native.parent/'owner_fast_paths.json').read_text()).values():
        if 'body' in row:
            source = source.replace(row['body'], row['abi'])
    return source

def probe(w):
    directory=root/'compiler/tests/compiler_capabilities'
    source=json.loads(run('php',directory/'owner_visibility.php'))[1]
    for name in ('lock','retain_weak','take','drop_weak','replace_weak','replace_shared'):
        args='ptr %slot'+(', ptr %next' if name.startswith('replace_') else '')
        ptr=name in ('lock','retain_weak','take')
        typ='ptr' if ptr else 'void'
        source+=f'\ndefine {typ} @probe_{name}({args}) {{\n'
        source+=('  %v = ' if ptr else '  ')+f'call {typ} @scpp_owner_{name}({args})\n'
        source+=('  ret ptr %v' if ptr else '  ret void')+'\n}\n'
    P('abi.ll').write_text(source)
    print('probe',w.compile('native','abi.ll','abi.o'))
    run(*cc,directory/'owner_fast_paths.cpp','abi.o','owners.o',archive,'-o','abi.exe')
    run('./abi.exe')
    for count in (1,2):
        assert sp.run(['./abi.exe',*['overflow']*count]).returncode==86

def diagnostics():
    w=Worker()
    probe(w)
    source=P('llvm/input/current.ll')
    reduced=P('decl.ll')
    reduced.write_text(declarations(source.read_text()))
    assert 'define available_externally' not in reduced.read_text()
    print('bytes',source.stat().st_size,reduced.stat().st_size)
    for mode,src,tag in [('native',reduced,'decl'),('unique',source,'extra')]:
        print(tag,build(w,mode,src,tag))
        run('llvm-strip-18','-o',tag+'.small',tag+'.exe')
        print('size',P(tag+'.small').stat().st_size)
        assert not any(' scpp_owner_' in l for l in run('llvm-nm-18','--extern-only','--defined-only',tag+'.o').splitlines())
    data={}
    for i in range(12):
        for m in order(['selected','native','decl','extra'],i):
            for line in run('./'+m+'.exe','128').splitlines():
                k,v=line.split(',')
                data.setdefault(k,{}).setdefault(m,[]).append(float(v))
    for k in ('strong','observe','expire','exclusive','consume'):
        print(k,*[round(statistics.median(data[k][m]),3) for m in ['selected','native','decl','extra']])
    for mode in ('cpp','llvm'):
        rows=[]
        for i in range(8):
            ms,s=timed('php',root/'compiler/tools/lowered_ir.php',mode,'input/module.json',mode)
            stats=json.loads(s)
            rows.append([ms,*[stats[k]/1e6 for k in ('publication_ns','body_ns','lower_ns','emit_ns')]])
        print('frontend',mode,*[round(statistics.median(c),3) for c in zip(*rows)])
    for mode in ['plain','selected','native']:
        data=[]
        for i in range(10):
            start=now()
            cold=Worker()
            cold.compile(mode,source,'cold.o')
            cold.close()
            data.append((now()-start)/1e6)
        print('cold',mode,statistics.median(data))
    for i in range(101):
        w.compile('native',reduced,'decl.o')
        if i in (0,10,100):
            print(i,[l for l in P(f'/proc/{w.p.pid}/status').read_text().splitlines() if l.startswith(('VmRSS','VmHWM'))])
    w.close()

if __name__=='__main__':diagnostics()
