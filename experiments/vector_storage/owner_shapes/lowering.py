"""Save optimized LLVM modules and relocatable disassembly for every prototype."""
import argparse
import concurrent.futures
import json
from pathlib import Path
import re

from bench import run


def inspect(case):
    name = case.name.removeprefix("0-")
    shape = next(shape for shape in shapes if name.startswith(shape + "-") and
                 name[len(shape)+1:] in owners)
    dest = args.output / name
    dest.mkdir()
    flags = ["clang++", "-std=c++20", "-stdlib=libc++", "-O2",
             "-I"+str(case), "-I"+str(case.parent), "-I"+str(sequence)]
    if shape == "legacy":
        flags.append("-I"+str(args.legacy_include.resolve()))
    count = "v.storage.size()" if shape.startswith("direct") else "v.size()"
    read = "at(v,i)" if shape.startswith("direct") or shape in templates else "v.at(i)"
    if shape in ("legacy", "libcpp"):
        append = "v.push_back(x)"
    elif shape.startswith("direct"):
        append = "append(v,x)"
    else:
        append = "v.append(x)"
    source = dest / "operations.cpp"
    source.write_text(f'''#include "vec.hpp"
#include <new>
extern "C" {{
unsigned long count(const Products& v) {{ return {count}; }}
void checked_read(void* out, const Products& v, unsigned i) {{ ::new(out) Owner({read}); }}
void add(Products& v, const Owner& x) {{ {append}; }}
void copy_vector(void* out, const Products& v) {{ ::new(out) Products(v); }}
void drop_vector(Products* v) {{ v->~Products(); }}
void copy_owner(void* out, const Owner& x) {{ ::new(out) Owner(x); }}
void drop_owner(Owner* x) {{ x->~Owner(); }}
}}
''')
    for label, src in [("operations",source),("vec",case/"vec.cpp"),("reader",case/"visit0.cpp"),
                       ("owner",case/"owner.cpp"),("workload",case/"main.cpp")]:
        run(flags+["-S","-emit-llvm",src,"-o",label+".ll"], dest)
        if label == "operations":
            run(flags+["-c",src,"-o","ops.o"], dest)
            obj=dest/"ops.o"
        else:
            obj=src.with_suffix(".o")
        (dest/(label+".asm")).write_text(run(["objdump","-drC",obj],dest))
    ir=(dest/"operations.ll").read_text()
    report={}
    for op in ("count","checked_read","add","copy_vector","drop_vector","copy_owner","drop_owner"):
        match=re.search(r"^define [^\n]*@"+op+r"\([^\n]*\n([\s\S]*?)^\}",ir,re.M)
        body=match.group(1)
        instructions=[line for line in body.splitlines() if re.match(r"^  (?:%[\w.]+ = )?[a-z]+\b",line)]
        callees=re.findall(r"\b(?:call|invoke)\b[^\n]*?([@%][\w.$]+)\(",body)
        report[op]={"instructions":len(instructions),"calls":sorted(set(callees))}
    return name, report


parser=argparse.ArgumentParser(description=__doc__)
parser.add_argument("work",type=Path)
parser.add_argument("archive_work",type=Path)
parser.add_argument("legacy_include",type=Path)
parser.add_argument("output",type=Path)
args=parser.parse_args()
args.output=args.output.resolve()
args.output.mkdir()
sequence=Path(__file__).resolve().parents[3]/"runtime/src/sequence"
templates=("libcpp","legacy","scpp-template")
shapes=("inline","composition","private-base","public-base","direct","direct-inline",*templates)
owners=("exposed","opaque","external","common","common-slot")
cases=sorted(args.work.resolve().glob("0-*"))+sorted(args.archive_work.resolve().glob("0-legacy-*"))
assert len(cases)==len(shapes)*len(owners)
with concurrent.futures.ThreadPoolExecutor(max_workers=8) as pool:
    results=dict(pool.map(inspect,cases))
(args.output/"summary.json").write_text(json.dumps(results,indent=2))

runtime = args.output / "shared-runtime"
runtime.mkdir()
run(["clang++", "-std=c++20", "-stdlib=libc++", "-O2", "-I"+str(sequence),
     "-S", "-emit-llvm", sequence/"shared_vector_storage.cpp", "-o", "storage.ll"], runtime)
(runtime/"storage.asm").write_text(run(["objdump", "-drC", args.work.resolve()/"storage.o"], runtime))
