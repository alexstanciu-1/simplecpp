"""Measure last-use transfers at the two successful scan exits in disposable generated C++."""
import argparse
import json
import os
import random
import re
import statistics
import subprocess
import tempfile
from pathlib import Path

from ir_cpp import BUILD, DRIVER, ROOT, prepare_scanner


def replace_once(text, old, new):
    assert text.count(old) == 1, old
    return text.replace(old, new)


def variant(scan, publish, returned, view):
    # Scope the return rewrite to success. The earlier error exit copies an empty vector.
    body, success = scan.split('done2: ;')
    if publish:
        success = replace_once(success, 'scpp_ir::sequence s21(s2);',
                               'scpp_ir::sequence s21(static_cast<scpp_ir::sequence&&>(s2));')
    if returned:
        success = replace_once(success, 'v124 = scpp_ir::sequence(v125);',
                               'v124 = static_cast<scpp_ir::sequence&&>(v125);')
    if view:
        body = '#include <scpp/str/checked_byte_view.hpp>\n' + body
        body = replace_once(body, 'scpp_ir::sequence s2(scpp::detail::vector_element_layout<r_Token>);',
                            'const auto bytes = s1.f_source.checked_bytes();\n'
                            '    scpp_ir::sequence s2(scpp::detail::vector_element_layout<r_Token>);')
        # All byte-read receivers in this scanner are projections of the same stable field.
        for receiver in re.findall(r'(v\d+)\.byte_at\(', body):
            assert f'auto& {receiver} = s1.f_source;' in body
        body, reads = re.subn(r'v\d+\.byte_at\(', 'bytes.read(', body)
        assert reads == 11
        body = replace_once(body, 'v6.size()', 'bytes.size()')
    return body + 'done2: ;' + success


# Count nonempty runtime vector copies in a separate executable. The timer never links these probes.
COUNTERS = '''
#include <scpp/detail/vector_application_storage.hpp>
using Storage = scpp::detail::vector_storage;
static size_t copies, elements;
'''
for symbol in ('_ZN4scpp6detail14vector_storageC1ERKS1_', '_ZN4scpp6detail14vector_storageC2ERKS1_'):
    COUNTERS += f'''
extern "C" void __real_{symbol}(void*, const Storage&);
extern "C" void __wrap_{symbol}(void* dst, const Storage& src) {{
    if (src.size()) {{ ++copies; elements += src.size(); }}
    __real_{symbol}(dst,src);
}}
'''

OBSERVER = '''
#include <cstdio>
#include <cstdlib>
#include <string>
int main(int argc, char** argv) {
    if (argc != 2) return 1;
    const int hint = std::atoi(argv[1]);
    std::string input;
    for (int i=0; i<512; ++i) input += "if === while xyz ";
    scpp::string text(input.data(),input.size());
#ifdef IR_CPP
    scpp_scalar::r_Scan r{};
    scpp_scalar::fn_scan(r,text,hint);
    auto& tokens = r.f_tokens;
#else
    auto r = App::scan_(text,hint);
    auto& tokens = r.tokens;
#endif
    if(tokens.size()!=2048) return 2;
    constexpr int offset[]={0,3,7,13}, length[]={2,3,5,3}, kind[]={62,11,62,1};
    for(int i=0;i<2048;++i) {
#ifdef IR_CPP
        const auto& t=scpp_ir::sequence_slot<scpp_scalar::r_Token>(tokens,i);
        auto o=t.f_offset,l=t.f_length,k=t.f_kind;
#else
        auto t=tokens.at(i);
        auto o=t.offset,l=t.length,k=t.kind;
#endif
        if(o!=17*(i/4)+offset[i%4] || l!=length[i%4] || k!=kind[i%4]) return 3;
    }
    std::printf("%zu %zu\\n",copies,elements);
}
'''


def build(work, app, name, publish=False, returned=False, view=False):
    ir = name != 'current'
    directory = work / name
    subprocess.run(['php', ROOT/'compiler/main.php', 'project', app, BUILD/'native-layout/facts.json',
                    directory, '--optimize-function=scan', *(['--ir-cpp'] if ir else [])],
                   check=True, stdout=subprocess.DEVNULL)
    units = directory/'units/app'
    scan = units/'scan.cpp'
    if ir:
        scan.write_text(variant(scan.read_text(), publish, returned, view))
    flags = ['clang++','-std=c++23','-O2','-g0','-stdlib=libc++','-I',ROOT/'runtime/generated/public']
    if ir:
        flags.append('-DIR_CPP')
    archive = BUILD/'libscpp_runtime.a'
    subprocess.run([*flags,scan,units/'check.cpp',work/'driver.cpp',archive,'-o',directory/'run'],check=True)
    source = directory/'observe.cpp'
    source.write_text(f'#include "{scan}"\n' + COUNTERS + OBSERVER)
    wraps = ['-Wl,--wrap='+s for s in re.findall(r'void __real_(\w+)\(',COUNTERS)]
    subprocess.run([*flags,source,archive,*wraps,'-o',directory/'observe'],check=True)
    observed = {}
    for hint in ('0','2048'):
        count, elements = map(int, subprocess.check_output([directory/'observe',hint]).split())
        expected = 2-int(publish)-int(returned) if ir else 0
        assert (count,elements) == (expected,expected*2048), (name,count,elements)
        observed[hint] = [count,elements]
    return observed


def allocator_probe(work, cases):
    # Disable ordinary top-of-heap trimming in a separate process as a diagnostic.
    observations = []
    rng = random.Random(331)
    for _ in range(8):
        jobs = [(name, hint, trim) for name in cases for hint in ('0','2048') for trim in ('default','1GiB')]
        rng.shuffle(jobs)
        for name, hint, trim in jobs:
            env = dict(os.environ)
            if trim != 'default':
                env['MALLOC_TRIM_THRESHOLD_'] = '1073741824'
            us, faults = subprocess.check_output([work/name/'run',hint],env=env,text=True).split()
            observations.append(dict(variant=name,hint=hint,trim=trim,us=float(us),minor_faults_per_scan=int(faults)/128))
    print(json.dumps(observations,indent=2))


def run(work, allocator=False):
    app = prepare_scanner(work)
    driver = DRIVER
    if allocator:
        driver = '#include <sys/resource.h>\n' + driver
        driver = replace_once(driver, 'auto start =', 'rusage before{}, after{}; getrusage(RUSAGE_SELF,&before); auto start =')
        driver = replace_once(driver, '/ 128);', '/ 128); getrusage(RUSAGE_SELF,&after); std::printf("%ld",after.ru_minflt-before.ru_minflt);')
    (work/'driver.cpp').write_text(driver)
    cases = {'current': (), 'baseline': (), 'publish': (True,), 'return': (False,True),
             'both': (True,True), 'both_view': (True,True,True)}
    observed = {name:build(work,app,name,*args) for name,args in cases.items()}
    if allocator:
        allocator_probe(work, cases)
        return
    samples = {h:{name:[] for name in cases} for h in ('0','2048')}
    rng = random.Random(731)
    for block in range(6):
        order = list(cases)
        rng.shuffle(order)
        for i in range(len(order)):
            for name in order[i:]+order[:i]:
                for hint in (('0','2048') if (block+i)%2 == 0 else ('2048','0')):
                    samples[hint][name].append(float(subprocess.check_output([work/name/'run',hint])))
    print(json.dumps({'cpu_affinity':sorted(os.sched_getaffinity(0)), 'unit':'microseconds/scan',
                      'scans_per_sample':128,'nonempty_copies_and_elements':observed,'samples':samples,
                      'medians':{h:{k:statistics.median(v) for k,v in s.items()} for h,s in samples.items()}},indent=2))


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--allocator', action='store_true')
    args = parser.parse_args()
    with tempfile.TemporaryDirectory() as directory:
        run(Path(directory),args.allocator)
