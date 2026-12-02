"""Generate 320 distinct trivial record types sharing ten physical layouts."""
from pathlib import Path
import argparse
import os
import random
import statistics
import subprocess
import tempfile
import time

here = Path(__file__).resolve().parent
layouts = [(1,1),(2,2),(3,1),(4,4),(5,1),(6,2),(7,1),(8,8),(8,1),(16,8)]
flags = ["clang++", "-std=c++20", "-O2", "-ffunction-sections", "-fdata-sections", "-I", str(here)]
prelude = '''
#include "carriers.hpp"
#include <bit>
#include <chrono>
#include <cstdio>
using namespace trial;
'''
code = '''
struct alignas(ALIGNMENT) RowID { unsigned char data[WIDTH]; };
[[gnu::noinline]] unsigned modelID(unsigned n) {
    using T = RowID;
    DECLARE
    T seed{};
    for (unsigned j=0; j<sizeof(T); ++j) seed.data[j] = static_cast<unsigned char>(ID+j);
    SEED
    for (unsigned i=1; i<n; ++i) {
        const auto* src = READ(i-1);
        APPEND
    }
    const auto* got = READ(n-1);
    if (std::memcmp(got,&seed,sizeof(T))) std::abort();
    return got->data[sizeof(T)-1];
}
'''
modes = {
    "std": "v.push_back(*src);",
    "address": "v.append_copy(src);",
    "typed": "T copy = *src; ::new (v.fresh_slot(sizeof(T))) T(copy); v.finish_append();",
    "carrier": "append(v,std::bit_cast<bytes<sizeof(T),alignof(T)>>(*src));",
}
parser = argparse.ArgumentParser(description=__doc__)
parser.add_argument("--diagnose", action="store_true", help="compare growth and append call boundaries")
parser.add_argument("--inline-spare", action="store_true", help="compare carrier append with only the spare-capacity path inlined")
parser.add_argument("--residual", action="store_true", help="isolate cursor publication, allocator and growth")
parser.add_argument("--winner", action="store_true", help="probe the accepted cursor and ordinary-allocation design")
parser.add_argument("--writer", type=Path, metavar="NATIVE_SEQUENCE_DIR",
                    help="compare the compact 24-byte writer with the explicit cursor winner")
parser.add_argument("--reserve", action="store_true", help="pre-reserve the final item count for every variant")
parser.add_argument("--vary-index", action="store_true", help="use a varying checked source position")
args = parser.parse_args()
if args.inline_spare or args.residual:
    modes = {key: modes[key] for key in ("std", "carrier", "typed")}
    modes["inline_spare"] = """const auto snapshot = std::bit_cast<bytes<sizeof(T),alignof(T)>>(*src);
        if (!v.try_append_spare(&snapshot, sizeof(T))) append(v, snapshot);"""
if args.residual:
    split = modes["inline_spare"]
    modes = dict(std=modes["std"], inline_spare=split, split_ordinary=split,
                 cursor=split, cursor_ordinary=split, std_reserved=modes["std"],
                 split_reserved=split, cursor_reserved=split)
if args.diagnose:
    modes = {key: modes[key] for key in ("std", "carrier")}
    modes.update(std_call="push(v,*src);", ordinary=modes["carrier"], limits=modes["carrier"],
                 loop="append(v,std::bit_cast<bytes<sizeof(T),alignof(T)>>(*src));")
if args.winner:
    modes = dict.fromkeys(("std", "cursor_ordinary", "cursor_seed_ordinary",
                           "cursor_known_ordinary", "cursor_resume_ordinary", "cursor_known_resume_ordinary",
                           "cursor_inline_growth_ordinary"), "")
    modes["std"] = "v.push_back(*src);"
if args.writer:
    modes = dict(std=modes["std"], cursor_ordinary="", writer24="")
with tempfile.TemporaryDirectory() as temp:
    path = Path(temp)
    objects = []
    for source in (here / "carriers.cpp", here.parent / "vector_storage.cpp"):
        obj = path / (source.stem + ".o")
        subprocess.run([*flags, "-c", source, "-o", obj], check=True)
        objects.append(obj)
    if args.writer:
        flags.extend(["-I", str(args.writer.resolve())])
        subprocess.run([*flags, "-c", args.writer / "shared_vector_storage.cpp", "-o", path/"shared24.o"], check=True)
    if args.diagnose or args.residual or args.winner or args.writer:
        storage = (here.parent / "vector_storage.cpp").read_text()
        storage = storage.replace("    return static_cast<std::byte*>(::operator new", """
    if (layout_->alignment <= __STDCPP_DEFAULT_NEW_ALIGNMENT__)
        return static_cast<std::byte*>(::operator new(count * layout_->width));
    return static_cast<std::byte*>(::operator new""").replace(
            "    ::operator delete(buffer,", """    if (layout_->alignment <= __STDCPP_DEFAULT_NEW_ALIGNMENT__) {
        ::operator delete(buffer);
        return;
    }
    ::operator delete(buffer,""")
        (path/"ordinary.cpp").write_text(storage)
        subprocess.run([*flags,"-I",here.parent,"-c",path/"ordinary.cpp","-o",path/"ordinary.o"],check=True)
        # Hoist the capacity-limit division for widths in this fixture; retain
        # the general computation for every other width.
        expr = "std::numeric_limits<std::ptrdiff_t>::max() / layout_->width"
        original = (here.parent / "vector_storage.cpp").read_text()
        assert original.count(expr) == 2
        table = ", ".join(["0"] + [f"PTRDIFF_MAX / {i}" for i in range(1,17)])
        limit_fn = ("static std::size_t limit_for(std::size_t w) {\n"
                    f"    static constexpr std::size_t limits[] = {{{table}}};\n"
                    "    return w <= 16 ? limits[w] : PTRDIFF_MAX / w;\n}")
        (path/"limits.cpp").write_text("#include <cstdint>\n" + original.replace(expr,"limit_for(layout_->width)").replace(
            "namespace scpp::experiment {","namespace scpp::experiment {\n" + limit_fn))
        subprocess.run([*flags,"-I",here.parent,"-c",path/"limits.cpp","-o",path/"limits.o"],check=True)
    for mode, append in modes.items():
        cpp = prelude
        std_mode = mode.startswith("std")
        if std_mode:
            cpp = cpp.replace('#include "carriers.hpp"', '#include <vector>\n#include <cstring>\n#include <cstdlib>').replace('using namespace trial;', '')
            if mode == "std_call":
                cpp += 'template<class T> [[gnu::noinline]] void push(std::vector<T>& v,const T& x) { v.push_back(x); }\n'
            declare = 'std::vector<T> v;'
            seed = 'v.push_back(seed);'
            read = '&v.at(INDEX)'
        else:
            declare = 'static constexpr scpp::experiment::element_layout layout{sizeof(T),alignof(T),nullptr,nullptr,nullptr,nullptr}; vector_storage v(layout);'
            seed = 'v.append_copy(&seed);'
            read = 'reinterpret_cast<const T*>(v.slot(INDEX,sizeof(T)))'
        model = code.replace('DECLARE',declare).replace('SEED',seed)
        for index in ("i-1", "n-1"):
            model = model.replace(f'READ({index})',read.replace('INDEX',index))
        if args.reserve or mode.endswith("_reserved"):
            model = model.replace(seed, "v.reserve(n); " + seed)
        if mode.startswith("cursor"):
            start = model.index("    for (unsigned i=1")
            end = model.index("    const auto* got", start)
            # Only for a private vector of trivial records with unobservable
            # intermediate sizes. Keep the same checked source and growth helper.
            model = model[:start] + """
    auto used = v.size();
    auto* base = v.slot(0, sizeof(T));
    auto* write = base + used*sizeof(T);
    auto* limit = base + v.capacity()*sizeof(T);
    for (unsigned i=1; i<n; ++i) {
        if (i-1 >= used) throw std::out_of_range("sequence_index_out_of_range");
        bytes<sizeof(T),alignof(T)> value;
        std::memcpy(&value,base+(i-1)*sizeof(T),sizeof(T));
        if (write == limit) {
            v.publish_trivial_count(used);
            append(v,value);
            base = v.slot(0,sizeof(T));
            write = base + v.size()*sizeof(T);
            limit = base + v.capacity()*sizeof(T);
        } else {
            std::memcpy(write,&value,sizeof(T));
            write += sizeof(T);
        }
        ++used;
    }
    v.publish_trivial_count(used);
""" + model[end:]
        if mode == "cursor_seed_ordinary":
            model = model.replace(seed, "append(v,std::bit_cast<bytes<sizeof(T),alignof(T)>>(seed));")
        if mode in ("cursor_known_ordinary", "cursor_known_resume_ordinary"):
            # The fixture has just successfully appended one item to an empty vector.
            model = model.replace("auto used = v.size();", "std::size_t used = 1;")
        if mode in ("cursor_resume_ordinary", "cursor_known_resume_ordinary"):
            # A successful slow append preserves old size + 1 and a nonempty buffer.
            model = model.replace("base = v.slot(0,sizeof(T));", "base = const_cast<std::byte*>(v.data());")
            model = model.replace("write = base + v.size()*sizeof(T);", "write = base + (used+1)*sizeof(T);")
        if mode == "cursor_inline_growth_ordinary":
            model = model.replace("append(v,value);",
                                  "std::memcpy(v.fresh_slot(sizeof(T)),&value,sizeof(T)); v.finish_append();")
        if mode.startswith("writer24"):
            cpp = prelude.replace('#include "carriers.hpp"', '#include "trivial_append_cursor.hpp"').replace(
                'using namespace trial;', 'using namespace scpp::detail;')
            model = model.replace('scpp::experiment::element_layout', 'element_layout')
            start = model.index("    for (unsigned i=1")
            end = model.index("    const auto* got", start)
            model = model[:start] + """
    {
        trivial_append_cursor<sizeof(T)> writer(v);
        for (unsigned i=1; i<n; ++i) writer.append_from_index(i-1);
    }
""" + model[end:]
        if mode == "loop":
            # Share the loop once per physical layout and inline the trivial payload store.
            cpp += """
template<class B> [[gnu::noinline]] void duplicate_range(vector_storage& v, unsigned n) {
    for (unsigned i=1; i<n; ++i) {
        B value;
        std::memcpy(&value,v.slot(i-1,sizeof(B)),sizeof(B));
        std::memcpy(v.fresh_slot(sizeof(B)),&value,sizeof(B));
        v.finish_append();
    }
}
"""
            start = model.index("    for (unsigned i=1")
            end = model.index("    const auto* got",start)
            model = model[:start] + "    duplicate_range<bytes<sizeof(T),alignof(T)>>(v,n);\n" + model[end:]
        if args.vary_index:
            model = model.replace('i-1', '((i-1) & (i*37u))')
        checksum = 0
        for i in range(320):
            width, alignment = layouts[i % len(layouts)]
            cpp += model.replace('ALIGNMENT',str(alignment)).replace('WIDTH',str(width)).replace('ID',str(i)).replace('APPEND',append)
            checksum += (i+width-1) % 256
        calls = '+'.join(f'model{i}(n)' for i in range(320))
        cpp += '''
int main() {
    unsigned n = 512, sum = 0;
    auto start = std::chrono::steady_clock::now();
    for (int rep=0; rep<32; ++rep) {
        asm volatile("" : "+r"(n) : : "memory");
        sum += CALLS;
    }
    auto elapsed = std::chrono::steady_clock::now()-start;
    if (sum != EXPECTED) return 1;
    std::printf("%.4f",std::chrono::duration<double,std::nano>(elapsed).count()/(320*32*511));
}
'''.replace('CALLS',calls).replace('EXPECTED',str(32*checksum))
        (path/'models.cpp').write_text(cpp)
        start = time.perf_counter()
        subprocess.run([*flags, path/'models.cpp','-c','-o',path/'models.o'],check=True)
        elapsed = time.perf_counter()-start
        exe = path/mode
        linked = [] if std_mode else objects
        if mode.startswith("writer24"):
            linked = [path/"shared24.o"]
        if mode.endswith("_ordinary"):
            linked = [objects[0], path/"ordinary.o"]
        if mode in ("ordinary", "limits"):
            linked = [objects[0], path/(mode+".o")]
        link = ['clang++','-Wl,--gc-sections',path/'models.o',*linked]
        link_start = time.perf_counter()
        subprocess.run([*link,'-o',exe],check=True)
        link_seconds = time.perf_counter() - link_start
        if args.diagnose:
            subprocess.run([*link,here/'alloc_counts.cpp','-Wl,--wrap=_Znwm,--wrap=_ZnwmSt11align_val_t','-o',path/'count'],check=True)
            result = subprocess.run([path/'count'],capture_output=True,text=True,check=True)
            print(mode,result.stderr.strip(),flush=True)
        if (args.diagnose or args.inline_spare or args.residual or args.winner) and (folder := os.environ.get('SCPP_DISASM_DIR')):
            Path(folder,mode+'.asm').write_bytes(subprocess.check_output(['objdump','-dC','--no-show-raw-insn',exe]))

        symbols = subprocess.check_output(['nm','-C','--defined-only',exe],text=True).splitlines()
        helpers = sum(' T trial::append(' in line for line in symbols)
        assert helpers == (len(layouts) if mode != 'cursor_inline_growth_ordinary' and (mode in ('carrier','ordinary','limits','inline_spare') or mode.startswith(('cursor','split_'))) else 0)
        text = next(line.split()[1] for line in subprocess.check_output(['size','-A',exe],text=True).splitlines() if line.startswith('.text '))
        print(mode,'compile_s',round(elapsed,2),'text_bytes',text,'generated_bytes', len(cpp.encode()), 'link_s',round(link_seconds,3),'linked_append_helpers',helpers,flush=True)
    samples = {mode:[] for mode in modes}
    order = list(modes)
    rng = random.Random(19)
    for rep in range(10):
        rng.shuffle(order)
        for mode in order:
            ns = float(subprocess.check_output([path/mode],text=True))
            if rep:
                samples[mode].append(ns)
    for mode in modes:
        print(mode, 'ns/append including setup, validation and teardown',statistics.median(samples[mode]), 'range', min(samples[mode]), max(samples[mode]))
