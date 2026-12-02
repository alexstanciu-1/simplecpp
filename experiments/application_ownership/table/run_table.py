"""Compare production control blocks against an older configured checkout and libc++."""
import argparse
import json
from pathlib import Path
import random
import statistics
import subprocess as sp
import tempfile

HERE = Path(__file__).resolve().parent
ROOT = HERE.parents[2]
MODES = ('previous', 'production', 'stdlib')
FLAGS = ['clang++', '-std=c++23', '-stdlib=libc++', '-O2', '-ffunction-sections', '-fdata-sections']


def emit(root, source):
    text = sp.check_output(['php', ROOT/'tests/vector_storage/emit.php', root/'compiler', source], text=True)
    return text[:text.index('int main(int argc, char** argv)')]


def lifetimes(work):
    model = emit(ROOT, HERE/'lifetime.phs')
    for aligned in (False, True):
        # Exercise the generated new/delete pair with an extended-alignment native payload.
        declaration = 'struct Leaf {'
        assert model.count(declaration) == 1
        text = model.replace(declaration, 'struct alignas(128) Leaf {') if aligned else model
        proof = work/'lifetime.cpp'
        proof.write_text(text+(HERE/'lifetime.cpp').read_text())
        flags = ['-DCHECK_EXTENDED_ALIGNMENT'] if aligned else []
        sp.run([*FLAGS, *flags, '-I', ROOT/'runtime/generated/public', '-fsanitize=address,undefined',
                proof, ROOT/'runtime/src/ownership/owner_access.cpp', '-Wl,--gc-sections',
                '-o', work/'proof'], check=True)
        sp.run([work/'proof'], check=True)


def main(work, previous):
    lifetimes(work)
    rng = random.Random(1601)
    for width in (1, 2, 8):
        fields = ' '.join('public int $'+name+';' for name in ['id',*[f'x{i}' for i in range(1,width)]])
        source = work/'model.phs'
        source.write_text(f'data class Model {{ {fields} }} function make(): Model {{ return new Model(); }} return 0;')
        results, executables = {}, {}
        for mode in MODES:
            root = previous if mode == 'previous' else ROOT
            includes = ['-I', root/'runtime/generated/public']
            if mode == 'stdlib':
                model = '#include <memory>\nstruct Model { std::int64_t id'+ ''.join(f', x{i}' for i in range(1,width))+'; };\n'
                owner, weak, make = 'std::shared_ptr<Model>', 'std::weak_ptr<Model>', 'std::make_shared<Model>()'
            else:
                model = emit(root, source)
                owner, weak, make = 'App::owner_Model','App::weak_Model','Owner::make()'
                assert ('constexpr lifecycle ops_table' in model) == (mode == 'production')
            header = '#include <cstdint>\n'+model+f'\nusing Owner={owner}; using Weak={weak};\n'
            cpp = work/(mode+'.cpp')
            cpp.write_text(header+f'Owner make() {{ return {make}; }}\n'+
                           (HERE.parent/'loops.cpp').read_text().replace('Owner::make()',make)+(HERE/'probe.cpp').read_text())
            for heap in (True,False):
                exe = work/(mode+('-heap' if heap else '-time'))
                flags = ['-DHEAP_PROBE'] if heap else []
                sp.run([FLAGS[0],*includes,*FLAGS[1:],*flags,cpp, root/'runtime/src/ownership/owner_access.cpp',
                        '-fuse-ld=mold','-Wl,--gc-sections','-o',exe],check=True)
                if heap:
                    results[mode]={'heap_bytes':list(map(int,sp.check_output([exe],text=True).split())), 'samples':[]}
                else:
                    executables[mode]=exe
        for rep in range(12):
            order=list(MODES)
            rng.shuffle(order)
            for mode in order:
                row=list(map(float,sp.check_output([executables[mode]],text=True).split()))
                if rep:
                    results[mode]['samples'].append(row)
        for data in results.values():
            data['median_ns']=list(map(statistics.median,zip(*data['samples'])))
        print(json.dumps({'payload':width*8,**results}),flush=True)


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('previous', type=Path, help='Configured checkout with the two-callback control block')
    args = parser.parse_args()
    with tempfile.TemporaryDirectory() as tmp:
        main(Path(tmp), args.previous.resolve())
