"""Transform only the eight known acyclic definitions in this experiment."""
import re

NAMES = {'relay', 'ignored', 'second', 'outer', 'twice', 'reverse_pair', 'third', 'fourth'}


def transform(source, llvm, mode):
    if mode in ('spec', 'shared'):
        return source
    force = mode in ('force', 'both')
    fixed = mode in ('fixed', 'both')
    prefix = 'define void @' if llvm else 'extern "C" void '

    def rewrite(match):
        full, name, args, suffix, body = match.group(0, 1, 2, 3, 4)
        assert name in NAMES
        symbol = 'scpp_g_' + name
        header = prefix + symbol + '(' + args + ')'
        if force:
            if llvm:
                header += ' alwaysinline'
            else:
                header = header.replace('void ', '__attribute__((always_inline)) void ', 1)
        header += suffix + ' {\n'
        if not fixed or 'alloca' not in body:
            return header + body + '}'
        slow = symbol + '_slow'
        cold = full.replace(symbol + '(', slow + '(', 1)
        if llvm:
            cold = cold.replace('define void', 'define internal void', 1).replace(')', ') noinline cold', 1)
            slots = re.findall(r'%size(\d+) = load i64, ptr %d(\d+)', body)
            # Static LLVM allocas must be in the entry block, before branching.
            guard = ''.join(f'  %a{j} = alloca [32 x i8], align 16\n' for j, _ in slots)
            previous = 'true'
            for j, d in slots:
                guard += f'''  %size{j} = load i64, ptr %d{d}
  %alignp{j} = getelementptr %g.desc, ptr %d{d}, i32 0, i32 1
  %align{j} = load i64, ptr %alignp{j}
  %small{j} = icmp ule i64 %size{j}, 32
  %aligned{j} = icmp ule i64 %align{j}, 16
  %fits{j} = and i1 %small{j}, %aligned{j}
  %all{j} = and i1 {previous}, %fits{j}
'''
                previous = '%all' + j
                body, count = re.subn(fr'  %size{j} = .*?  %a{j} = inttoptr [^\n]+',
                                      '', body, flags=re.S)
                assert count == 1
            guard += f'''  br i1 {previous}, label %fast, label %slow
slow:
  call void @{slow}({args})
  ret void
fast:
'''
        else:
            cold = cold.replace('extern "C" void', 'static __attribute__((noinline,cold)) void', 1)
            slots = re.findall(r'void\* a(\d+) = scpp_generic::aligned\(__builtin_alloca\(d(\d+)->', body)
            cond = ' || '.join(f'd{d}->stride > 32 || d{d}->alignment > 16' for d in sorted({d for _, d in slots}))
            values = ', '.join(re.findall(r'\b(?:[pd]\d+|out)\b', args))
            guard = f'    if ({cond}) return {slow}({values});\n'
            for j, _ in slots:
                body, count = re.subn(fr'void\* a{j} = scpp_generic::aligned[^\n]+',
                                      f'alignas(16) unsigned char a{j}[32];', body)
                assert count == 1
        assert 1 <= len(slots) <= 2 and 'alloca i8,' not in body and '__builtin_alloca' not in body
        return cold + '\n' + header + guard + body + '}'

    pattern = '^' + re.escape(prefix) + r'scpp_g_(\w+)\(([^\n)]*)\)([^\n;{]*) \{\n(.*?)^\}'
    return re.sub(pattern, rewrite, source, flags=re.M | re.S)
