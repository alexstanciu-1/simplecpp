"""Qualify reusing the prebuilt archive with the prototype's matching class definition."""
from pathlib import Path
import shlex
import shutil
import subprocess as sp
import tempfile

from replace import ROOT, index_header

build=ROOT/'build/clang'
target='CMakeFiles/scpp_runtime.dir/runtime/generated/src/hash.cpp.o'
cmd=sp.check_output(['ninja','-t','commands',target],cwd=build,text=True).splitlines()[-1]
args=shlex.split(cmd)
with tempfile.TemporaryDirectory() as work:
    dest=Path(work)
    inputs=ROOT/'runtime/src/hash'
    (dest/'concrete_index.hpp').write_text(index_header((inputs/'concrete_index.hpp').read_text()))
    shutil.copy(inputs/'concrete_index_impl.hpp',dest)
    args.insert(1,'-I'+work)
    for opt, filename in [('-o','hash.cpp.o'),('-MF','hash.d')]:
        args[args.index(opt)+1]=str(dest/filename)
    sp.run(args,cwd=build,check=True)
    archived=sp.check_output(['ar','p',build/'libscpp_runtime.a','hash.cpp.o'])
    if archived!=(dest/'hash.cpp.o').read_bytes():
        raise SystemExit('Recompiled index object differs. Use a private archive rebuilt with the trial header.')
    print('Matching index header reproduced the archived hash.cpp.o byte for byte.')
