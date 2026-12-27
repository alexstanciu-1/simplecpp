"""Generate LLVM-only calling convention probes. Run in an empty build directory."""
import csv, ctypes, json, os, random, statistics, subprocess, sys, time
from pathlib import Path

compare_tags = '--tags' in sys.argv
arms = ('pair', 'tagged', 'zero') if compare_tags else ('pair', 'register', 'pointer')
modes = ('split','visible')
cases = ('scalar','result','nullable','six','eight','managed','generic','cleanup','deep')
pair = '{i64,i64}'
header = 'target triple = "x86_64-pc-linux-gnu"\n'
N = 4096
mask = (1 << 64)-1
timings = []

def emit(case, arm, mode):
    swift = arm == 'register'
    packed = arm in ('pair','tagged','zero')
    low = arm in ('tagged','zero')
    tag = '23' if low else '-9223372036854775807'
    managed = case in ('managed','generic')
    carrier = case in ('result','nullable')
    error = '' if packed else (', ptr swifterror %err' if swift else ', ptr %err')
    ret = ('i64' if packed else 'void') if managed else (pair if packed or carrier else 'i64')
    args = ['i64 %x']
    setup = []
    before = []
    if case in ('six','eight'):
        for i in range(1,6 if case=='six' else 8):
            args.append(f'i64 %a{i}')
            before.append(f'%a{i} = lshr i64 %x, {i}')
    if managed:
        setup.append('%out = alloca [3 x i64], align 8')
        args.insert(0,'ptr %out')
    if case=='generic':
        # Two independent width descriptors, three word addresses and one destination.
        args = ['ptr %d0','ptr %d1','ptr %p','ptr %q','ptr %r','ptr %out']
    if case in ('managed','cleanup'):
        setup.extend(['%rc = alloca i64','store i64 1, ptr %rc'])
        if managed: args.append('ptr %rc')
    if not packed:
        setup.extend(['%err = alloca swifterror ptr' if swift else '%err = alloca ptr','store ptr null, ptr %err'])
    params = ', '.join(args)+error
    def failure():
        if packed:
            return [f'ret i64 {tag}' if managed else f'ret {pair} {{i64 0,i64 {tag}}}']
        return ['store ptr inttoptr (i64 1 to ptr), ptr %err',
                'ret void' if managed else f'ret {ret} zeroinitializer']
    def success(value,state='0'):
        if managed: return ['ret i64 0' if packed else 'ret void']
        if ret=='i64': return ['ret i64 '+value]
        return [f'%v0 = insertvalue {pair} poison, i64 {value}, 0',
                f'%v1 = insertvalue {pair} %v0, i64 {state}, 1', f'ret {pair} %v1']
    def call(name):
        lines = [("" if ret=='void' else '%raw = ')+f'call {ret} @{name}({params})']
        if ret == pair:
            lines += [f'%v = extractvalue {pair} %raw, 0',f'%state = extractvalue {pair} %raw, 1']
        if packed:
            state = '%raw' if managed else '%state'
            if arm=='zero' and not carrier:
                lines.append(f'%failed = icmp ne i64 {state}, 0')
            else:
                lines.append(f'%failed = trunc i64 {state} to i1' if low else f'%failed = icmp slt i64 {state}, 0')
        else:
            lines += ['%e = load ptr, ptr %err','%failed = icmp ne ptr %e, null']
        return lines
    def count(label,delta,addr='%rc'):
        return [f'%{label} = load volatile i64, ptr {addr}', f'%{label}2 = add i64 %{label}, {delta}',
                f'store volatile i64 %{label}2, ptr {addr}']
    name = case+'_leaf'
    # Diagnostic variant: same ABI, merge scalar SSA components before packing once.
    def merge(lines, value, state, fail_value, fail_state, good):
        first=lines.index('fail:')
        second=lines.index(good+':')
        return [*lines[:first+1],'br label %publish',*lines[second:-3],'br label %publish','publish:',
                f'%word = phi i64 [{value},%{good}],[{fail_value},%fail]',
                f'%status = phi i64 [{state},%{good}],[{fail_state},%fail]',*success('%word','%status')]
    join_words = '--merge' in sys.argv and packed and not managed
    def definition(name, lines):
        return f'define hidden {ret} @{name}({params}) {{\n'+'\n'.join(lines)+'\n}\n'
    def declaration(name):
        return f'declare hidden {ret} @{name}({params})\n'
    leaf = []
    if case=='generic':
        leaf += ['%x = load i64, ptr %p']
    leaf += ['%bit = and i64 %x, 1','%bad = icmp ne i64 %bit, 0',
             'br i1 %bad, label %fail, label %good','fail:',*failure(),'good:',
             '%y0 = mul i64 %x, 3']
    value = '%y0'
    if case in ('six','eight'):
        for i in range(1,len(args)):
            leaf.append(f'%y{i} = xor i64 {value}, %a{i}')
            value = f'%y{i}'
    if carrier:
        leaf += ['%s = lshr i64 %x, 1','%k = and i64 %s, '+('3' if case=='nullable' else '1'),
                 '%k2 = urem i64 %k, 3','%valid = icmp eq i64 %k2, 0',
                 '%payload = select i1 %valid, i64 %y0, i64 0']
        if low: leaf.append('%encoded = shl i64 %k2, 2')
        leaf += success('%payload','%encoded' if low else '%k2')
    elif managed:
        if case=='managed':
            leaf += count('retain',1)+['store ptr %rc, ptr %out','%y1 = add i64 %x, 7']
        else:
            leaf += ['%u = load i64, ptr %q','%w = load i64, ptr %r',
                     '%m = load i64, ptr %d0','%n = load i64, ptr %d1',
                     '%a = and i64 %u, %m','%b = and i64 %w, %n','%y1 = add i64 %a, %b',
                     'store i64 %x, ptr %out']
        leaf += ['%o1 = getelementptr i64, ptr %out, i64 1','%o2 = getelementptr i64, ptr %out, i64 2',
                 'store i64 %y0, ptr %o1','store i64 %y1, ptr %o2',*success('')]
    else: leaf += success(value)
    if join_words:
        leaf=merge(leaf,'%payload' if carrier else value,('%encoded' if low else '%k2') if carrier else '0','0',tag,'good')
    units = [('',definition(name,leaf))]
    if case=='deep':
        for i in range(7):
            parent = 'deep_'+str(i)
            val = '%v' if packed else '%raw'
            # Propagate original error unchanged. All successful frames have work after the call.
            lines = [*call(name),'br i1 %failed, label %fail, label %ok','fail:',
                     f'ret {ret} %raw','ok:',f'%next = add i64 {val}, {i+1}',*success('%next')]
            if join_words: lines=merge(lines,'%next','0','%v','%state','ok')
            units.append((declaration(name),definition(parent,lines)))
            name=parent
    if case=='cleanup': before += count('acquire',1)
    if case=='generic':
        before += ['%q = getelementptr i64, ptr %p, i64 1','%r = getelementptr i64, ptr %p, i64 2']
    loop = [f'define i64 @run_{case}(ptr %data, i64 %size, ptr %d0, ptr %d1) {{','entry:',*setup,
            'br label %body','body:', '%i = phi i64 [0,%entry],[%next,%join]',
            '%sum = phi i64 [0,%entry],[%total,%join]','%j = and i64 %i, 4095',
            '%p = getelementptr i64, ptr %data, i64 %j','%x = load i64, ptr %p',*before,
            *call(name),'br i1 %failed, label %failure, label %success','failure:']
    if not packed: loop.append('store ptr null, ptr %err')
    if case=='cleanup': loop += count('rollback',-1)
    loop += ['br label %join','success:']
    if managed:
        loop += ['%o1 = getelementptr i64, ptr %out, i64 1','%o2 = getelementptr i64, ptr %out, i64 2',
                 '%b = load i64, ptr %o1','%c = load i64, ptr %o2','%bc = add i64 %b, %c']
        if case=='managed':
            loop += ['%owner = load ptr, ptr %out',*count('release',-1,'%owner')]
            val = '%bc'
        else:
            loop += ['%a = load i64, ptr %out','%abc = add i64 %a, %bc']
            val = '%abc'
    elif carrier:
        if low: loop.append('%decoded = lshr i64 %state, 2')
        loop += ['%combined = add i64 %v, '+('%decoded' if low else '%state')]
        val = '%combined'
    else: val = '%v' if packed else '%raw'
    if case=='cleanup': loop += count('release',-1)
    loop += ['br label %join','join:',f'%answer = phi i64 [17,%failure],[{val},%success]',
             '%total = add i64 %sum, %answer','%next = add i64 %i, 1',
             '%done = icmp eq i64 %next, %size','br i1 %done, label %end, label %body','end:']
    if case in ('managed','cleanup'):
        loop += ['%last = load volatile i64, ptr %rc','%balanced = icmp eq i64 %last, 1',
                 '%verified = select i1 %balanced, i64 %total, i64 -1','ret i64 %verified']
    else: loop += ['ret i64 %total']
    loop += ['}']
    units.append((declaration(name),'\n'.join(loop)+'\n'))
    return [decl+body for decl,body in units] if mode=='split' else [''.join(body for _,body in units)]

def command(stage,*args):
    start=time.monotonic_ns()
    subprocess.run(args,check=True)
    timings.append([stage,args[-1],(time.monotonic_ns()-start)/1e6])

def build(mode,arm):
    prefix=mode+'_'+arm
    parts={}
    for case in cases:
        for i,ir in enumerate(reversed(emit(case,arm,mode))):
            parts[i]=parts.get(i,'')+ir
    objs=[]
    for i,ir in parts.items():
        f=prefix+str(i)
        Path(f+'.ll').write_text(header+ir)
        command('opt','opt-18','-verify-each','-passes=default<O2>','-S',f+'.ll','-o',f+'.opt.ll')
        command('codegen','clang','-O2','-fPIC','-c',f+'.ll','-o',f+'.o')
        with open(f+'.asm','w') as stream:
            subprocess.run(['objdump','-drw',f+'.o'],stdout=stream,check=True)
        objs.append(f+'.o')
    command('link','clang','-shared','-Wl,-z,defs',*objs,'-o',prefix+'.so')

def inputs(failures):
    rng=random.Random(222)
    failed=set(rng.sample(range(N),failures))
    data=[(rng.getrandbits(52)<<1) | (i in failed) for i in range(N)]
    return data+data[:2]

def oracle(case,data):
    def one(i):
        x=data[i]
        if x&1: return 17
        y=x*3
        if case in ('six','eight'):
            for j in range(1,6 if case=='six' else 8): y ^= x>>j
        if case=='result': return ((x>>1)&1) or y
        if case=='nullable': return (((x>>1)&3)%3) or y
        if case=='generic': return x+y+(data[i+1]&255)+(data[i+2]&65535)
        if case=='managed': return y+x+7
        if case=='deep': return y+28
        return y
    return sum(map(one,range(N)))&mask

def main():
    smoke='--smoke' in sys.argv
    if '--reuse' not in sys.argv:
        for mode in modes:
            for arm in arms: build(mode,arm)
        with open('compile.csv','w') as f: csv.writer(f).writerows(timings)
    libs={(m,a):ctypes.CDLL(str(Path(m+'_'+a+'.so').resolve())) for m in modes for a in arms}
    word=ctypes.c_uint64
    d0,d1=word(255),word(65535)
    runs={}
    for key,lib in libs.items():
        for case in cases:
            fn=getattr(lib,'run_'+case)
            fn.argtypes=[ctypes.POINTER(word),word,ctypes.POINTER(word),ctypes.POINTER(word)]
            fn.restype=word
            runs[key+(case,)]=fn
    groups=[]
    for failures in [0,4,512,4096]:
        data=inputs(failures)
        buf=(word*len(data))(*data)
        for case in cases:
            ref=oracle(case,data)
            for mode in modes:
                for arm in arms:
                    got=runs[mode,arm,case](buf,N,d0,d1)
                    assert got==ref,(mode,arm,case,failures,got,ref)
                if failures!=4096: groups.append((mode,case,failures,buf,ref))
    print('validated',len(runs)*4,'checksums',flush=True)
    if smoke: return
    rng=random.Random(int(os.environ.get('SEED',42)))
    repeats=256
    with open('samples.csv','w') as f:
        out=csv.writer(f)
        out.writerow(['round','mode','case','errors','arm','ns'])
        for trial in range(-2,15):
            rng.shuffle(groups)
            for mode,case,failures,buf,ref in groups:
                order=list(arms)
                rng.shuffle(order)
                for arm in order:
                    fn=runs[mode,arm,case]
                    t=time.perf_counter_ns()
                    got=fn(buf,N*repeats,d0,d1)
                    ns=(time.perf_counter_ns()-t)/(N*repeats)
                    assert got==ref*repeats&mask
                    if trial>=0: out.writerow([trial,mode,case,failures,arm,ns])
            f.flush()
    print('timed',15*len(groups)*len(arms),'samples')
if __name__=='__main__': main()
