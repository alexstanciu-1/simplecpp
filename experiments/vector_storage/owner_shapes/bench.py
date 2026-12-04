"""Generate and benchmark small cross-unit C++ lowering alternatives (Clang/Ninja)."""
import argparse
import itertools
import json
import random
import shlex
import shutil
import subprocess
import time
from pathlib import Path


def write(folder, name, body):
    (folder / name).write_text(body.strip() + "\n")


def generate(folder, shape, owner):
    write(folder, "payload.hpp", "#pragma once\nstruct Product { long price; long fields[15]{}; };")
    common = owner in ("common", "common-slot")
    core = "Strong" if common else "Owner"
    view_type = "void" if common else "Product"
    handle = """
#pragma once
#include "control.hpp"
struct Product;
struct HANDLE {
    scpp::application_control* control{};
    VIEW* view{};
    HANDLE() = default;
    HANDLE(const HANDLE& other) noexcept;
    HANDLE(HANDLE&& other) noexcept : control(other.control), view(other.view) {
        other.control = nullptr;
        other.view = nullptr;
    }
    HANDLE& operator=(HANDLE other) noexcept {
        auto* previous_control = control;
        auto* previous_view = view;
        control = other.control;
        view = other.view;
        other.control = previous_control;
        other.view = previous_view;
        return *this;
    }
    ~HANDLE();
};
""".replace("HANDLE", core).replace("VIEW", view_type)
    if common:
        handle += "struct Owner : Strong {};\n"
    handle += "Owner make_product();\nlong price(const Owner&);\nlong layout_size();\nextern int live;\n"
    lifetime = """
HANDLE::HANDLE(const HANDLE& other) noexcept : control(other.control), view(other.view) {
    if (control) control->retain_strong();
}
HANDLE::~HANDLE() { if (control) control->release_strong(); }
""".replace("HANDLE", core)
    if owner == "exposed":
        handle += '\n#include "payload.hpp"\n'
    if owner != "external":
        handle += lifetime.replace(core + "::", "inline " + core + "::")
    write(folder, "owner.hpp", handle)
    write(folder, "owner.cpp", """
#include "owner.hpp"
#include "payload.hpp"
int live;
struct Allocation : scpp::application_control {
    union { Product item; };
    static void destroy(application_control* c) noexcept {
        static_cast<Allocation*>(c)->item.~Product(); --live;
    }
    static void dispose(application_control* c) noexcept { delete static_cast<Allocation*>(c); }
    static inline constexpr lifecycle ops_table{destroy, dispose};
    Allocation() : application_control(ops_table), item{} { item.price=7; ++live; }
    ~Allocation() {}
};
Owner make_product() { Owner o; auto* p=new Allocation; o.control=p; o.view=&p->item; return o; }
long price(const Owner& o) { return o.view->price; }
long layout_size() { return sizeof(Product); }
""".replace("o.view->price","static_cast<Product*>(o.view)->price") + (lifetime if owner == "external" else ""))
    header = """
#pragma once
#include "owner.hpp"
#include "shared_vector_storage.hpp"
using scpp::detail::vector_storage;
const scpp::detail::element_layout& slots();
"""
    inherited = shape in ("private-base", "public-base")
    if inherited:
        access = "private" if shape == "private-base" else "public"
        header += f"struct Products : {access} vector_storage {{\n"
        header += "Products() : vector_storage(slots()) {}\nusing vector_storage::size;\n"
        storage = "(*this)"
    else:
        header += "struct Products {\nvector_storage storage{slots()};\n"
        if shape not in ("direct","direct-inline"):
            header += "auto size() const { return storage.size(); }\n"
        storage = "storage"
    if shape in ("direct","direct-inline"):
        header += "};\nvoid append(Products&, Owner);\nOwner at(const Products&, unsigned);\n"
        append = "void append(Products& v, Owner o)"
        at = "Owner at(const Products& v, unsigned i)"
        storage = "v.storage"
        append_call, at_call, size_call = "append(v, ARG)", "at(v, INDEX)", "v.storage.size()"
    else:
        header += "void append(Owner);\nOwner at(unsigned) const;\n};\n"
        append = "void Products::append(Owner o)"
        at = "Owner Products::at(unsigned i) const"
        append_call, at_call, size_call = "v.append(ARG)", "v.at(INDEX)", "v.size()"
    slot_type = "Strong" if owner == "common-slot" else "Owner"
    read = f"*reinterpret_cast<const {slot_type}*>({storage}.slot(i, sizeof({slot_type})))"
    result = f"return {read};"
    if owner == "common-slot":
        result = f"Owner result; static_cast<Strong&>(result) = {read}; return result;"
    methods = f"""
{append} {{
    ::new ({storage}.fresh_slot(sizeof({slot_type}))) {slot_type}(static_cast<Owner&&>(o));
    {storage}.finish_append();
}}
{at} {{ {result} }}
"""
    impl = '#include "vec.hpp"\n#include "vector_element_layout.hpp"\n'
    impl += f"const scpp::detail::element_layout& slots() {{ return scpp::detail::vector_element_layout<{slot_type}>; }}\n"
    if shape in ("inline","direct-inline"):
        header += '#include <new>\n' + methods.replace(append, "inline " + append).replace(at, "inline " + at)
    else:
        impl += methods
    if shape == "scpp-template":
        header = """#pragma once
#include "owner.hpp"
#include "vector_element_layout.hpp"
namespace scpp {
template<class T>
class vector {
    detail::vector_storage storage_{detail::vector_element_layout<T>};
public:
    auto size() const { return storage_.size(); }
    void append(T value) {
        ::new (storage_.fresh_slot(sizeof(T))) T(static_cast<T&&>(value));
        storage_.finish_append();
    }
    const T& checked_slot(unsigned i) const {
        return *reinterpret_cast<const T*>(storage_.slot(i, sizeof(T)));
    }
};
}
"""
        header += f"using Products = scpp::vector<{slot_type}>;\n"
        header += "inline Owner at(const Products& v, unsigned i) { "
        if owner == "common-slot":
            header += "Owner result; static_cast<Strong&>(result) = v.checked_slot(i); return result;"
        else:
            header += "return v.checked_slot(i);"
        header += " }\n"
        impl = '#include "vec.hpp"'
        append_call, at_call, size_call = "v.append(ARG)", "at(v, INDEX)", "v.size()"
    if shape in ("libcpp", "legacy"):
        container = "std::vector" if shape == "libcpp" else "scpp::vector_t"
        include = "<vector>" if shape == "libcpp" else "<scpp/vector_t.hpp>"
        header = f'''#pragma once
#include "owner.hpp"
#include {include}
using Products = {container}<{slot_type}>;
inline Owner at(const Products& v, unsigned i) {{
    {('Owner result; static_cast<Strong&>(result) = v.at(i); return result;' if owner == 'common-slot' else 'return v.at(i);')}
}}
'''
        impl = '#include "vec.hpp"'
        append_call, at_call, size_call = "v.push_back(ARG)", "at(v, INDEX)", "v.size()"
    write(folder, "vec.hpp", header)
    write(folder, "vec.cpp", impl)
    declarations = []
    calls = []
    for i in range(8):
        signature = f"long visit{i}(const Products& v)"
        declarations.append(signature + ";")
        calls.append(f"visit{i}(v)")
        write(folder, f"visit{i}.cpp", '#include "vec.hpp"\n' + signature + " { return price("
              + at_call.replace("INDEX", str(i % 4)) + ") + " + size_call + "; }")
    app = append_call.replace("ARG", "p") + ";"
    alias = append_call.replace("ARG", at_call.replace("INDEX", "0")) + ";"
    write(folder, "main.cpp", """
#include "vec.hpp"
#include <chrono>
#include <cstdio>
#include <cstdlib>
""" + "\n".join(declarations) + """
int main() {
    long sum=0;
    auto start=std::chrono::steady_clock::now();
    for(int i=0;i<100000;++i) {
        auto p=make_product();
        Products v;
        for(int j=0;j<4;++j) { APPEND }
        ALIAS
        Products copy=v;
        APPEND
        if (SIZE_COPY!=5 || SIZE_V!=6 || p.control->count!=12) std::abort();
        sum+= CALLS;
    }
    auto ns=std::chrono::duration_cast<std::chrono::nanoseconds>(
        std::chrono::steady_clock::now()-start).count();
    if(live || sum!=EXPECTED) std::abort();
    std::printf("%ld %ld %lld\\n",sum,layout_size(),static_cast<long long>(ns));
}
""".replace("APPEND",app).replace("ALIAS",alias).replace("SIZE_COPY",size_call.replace("v.","copy."))
          .replace("SIZE_V",size_call).replace("CALLS","+".join(calls)).replace("EXPECTED","10400000"))


def run(cmd, cwd):
    result = subprocess.run(cmd, cwd=cwd, text=True, stdout=subprocess.PIPE, stderr=subprocess.STDOUT)
    if result.returncode:
        raise RuntimeError(result.stdout)
    return result.stdout


def build(folder):
    start = time.perf_counter()
    log = run(["ninja", "-j8"], folder)
    return dict(seconds=time.perf_counter()-start, actions=log.splitlines())


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("work", type=Path)
    parser.add_argument("--rounds", type=int, default=3)
    parser.add_argument("--compare-templates", action="store_true")
    parser.add_argument("--legacy-control", type=Path, help="frozen runtime/include directory")
    args = parser.parse_args()
    root = Path(__file__).resolve().parents[3]
    work = args.work.resolve()
    work.mkdir(parents=True, exist_ok=False)
    seq = root/"runtime/src/sequence"
    shutil.copyfile(root/"tools/api_generator/templates/ownership/application_control.cpp.tpl",work/"control.hpp")
    flags = ["clang++","-std=c++20","-stdlib=libc++","-O2","-I"+str(seq),"-I"+str(work)]
    run(flags + ["-c",str(seq/"shared_vector_storage.cpp"),"-o","storage.o"],work)
    results = []
    shapes = ("inline","composition","private-base","public-base","direct","direct-inline")
    if args.compare_templates:
        shapes += ("scpp-template", "libcpp")
    if args.legacy_control:
        shapes = ("legacy", "direct-inline")
    cases = list(itertools.product(shapes,
                                   ("exposed","opaque","external","common","common-slot")))
    rng = random.Random(37)
    for n in range(args.rounds):
        rng.shuffle(cases)
        for shape,owner in cases:
            folder = work/f"{n}-{shape}-{owner}"
            folder.mkdir()
            generate(folder,shape,owner)
            sources = sorted(folder.glob("*.cpp"))
            includes = ["-I"+str(args.legacy_control.resolve())] if shape == "legacy" else []
            graph = ["rule compile","  command = "+shlex.join(flags + includes)+" -MMD -MF $out.d -c $in -o $out",
                     "  depfile = $out.d","  deps = gcc","rule link",
                     "  command = clang++ -stdlib=libc++ $in -o $out"]
            graph += [f"build {p.stem}.o: compile {p.name}" for p in sources]
            objects = [p.stem+".o" for p in sources]
            if shape not in ("libcpp", "legacy"):
                objects.insert(0, "../storage.o")
            graph += ["build app: link "+" ".join(objects)]
            write(folder,"build.ninja","\n".join(graph))
            cold = build(folder)
            times = []
            for _ in range(3):
                checksum,size,ns = map(int,run(["./app"],folder).split())
                assert (checksum,size)==(10400000,128)
                times.append(ns)
            p=folder/"payload.hpp"
            p.write_text(p.read_text().replace("long price;", "long revision{}; long price;"))
            edit = build(folder)
            checksum,size,_ = map(int,run(["./app"],folder).split())
            assert (checksum,size)==(10400000,136)
            expected = 11 if owner=="exposed" else 1
            assert len(edit["actions"])==expected+1, edit
            results.append(dict(shape=shape,owner=owner,round=n,cold=cold,edit=edit,runtime_ns=times))
            (work/"results.json").write_text(json.dumps(results,indent=2))
    print(len(results),"verified builds and layout edits")


if __name__=="__main__":
    main()
