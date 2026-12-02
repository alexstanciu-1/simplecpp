"""Re-publish into a retained native build and check dependent object and archive replacement."""
import json
from pathlib import Path
import shlex
import subprocess
import tempfile

ROOT = Path(__file__).resolve().parents[2]


def prove(work):
    publication = work / 'publication'
    metadata = json.loads((ROOT / 'runtime/metadata/runtime.json').read_text())
    facts = ROOT / 'build/clang/native-layout'
    (work / 'model.hpp').write_text("""#pragma once
#include <scpp/vectors.hpp>
struct model { scpp::vector_int64 ids; scpp::int64 trailer; };
model make();
""")
    (work / 'writer.cpp').write_text("""#include "model.hpp"
model make() { model m; m.ids.append(scpp::int64{7}); m.trailer=31; return m; }
""")
    (work / 'reader.cpp').write_text("""#include "model.hpp"
#include <cstdio>
int quiet();
int main() {
    auto m = make();
    std::printf("%zu %ld\\n", sizeof(m.ids), static_cast<long>(m.trailer));
    return quiet() + (m.ids.at(0) != 7);
}
""")
    (work / 'quiet.cpp').write_text('int quiet() { return 0; }\n')
    flags = ['-Ipublication/public', '-Ipublication/private']
    flags += ['-I'+str(ROOT / 'runtime/src' / name) for name in ('numeric', 'sequence', 'hash')]
    (work / 'build.ninja').write_text(f"""rule compile
  command = clang++ -std=c++23 -ffunction-sections -fdata-sections {' '.join(flags)} -MD -MF $out.d -c $in -o $out
  depfile = $out.d
  deps = gcc
rule archive
  command = ar rcs $out $in
rule link
  command = clang++ -fuse-ld=mold -Wl,--gc-sections $in -o $out
build runtime.o: compile publication/src/runtime.cpp
build libscpp.a: archive runtime.o
build writer.o: compile writer.cpp
build reader.o: compile reader.cpp
build quiet.o: compile quiet.cpp
build app: link writer.o reader.o quiet.o libscpp.a
default app
""")
    artifacts = ['runtime.o', 'libscpp.a', 'writer.o', 'reader.o', 'quiet.o', 'app']
    launcher = work / 'generate'
    cli = shlex.join(['php', str(ROOT / 'tools/api_generator/generate.php'), 'emit-runtime'])
    context = shlex.join([str(facts / 'facts.json'), str(facts / 'context.json')])
    launcher.write_text(f'#!/bin/bash\nexec {cli} "$1" "$2" {context} "$3" "${{@:4}}"\n')
    launcher.chmod(0o755)
    stamps = {}
    for phase, changed in [('clean', artifacts), ('model_layout', ['writer.o', 'reader.o', 'app']), ('unchanged', [])]:
        if phase == 'model_layout':
            model = work / 'model.hpp'
            model.write_text(model.read_text().replace('scpp::vector_int64 ids;', 'int prefix{}; scpp::vector_int64 ids;'))
        size = 24
        request = work / 'metadata.json'
        request.write_text(json.dumps(metadata))
        subprocess.run(['cmake', f'-DGENERATOR={launcher}', f'-DMETADATA={request}',
                        f"-DPUBLICATION={ROOT / 'runtime/metadata/publication.json'}", f'-DOUTPUT={publication}',
                        '-P', ROOT / 'cmake/PublishRuntime.cmake'], check=True)
        subprocess.run(['ninja', '-j4'], cwd=work, check=True)
        new = {name: (work / name).stat().st_mtime_ns for name in artifacts}
        actual = [name for name in artifacts if stamps.get(name) != new[name]]
        if actual != changed: raise RuntimeError(f'{phase} rebuilt {actual}, expected {changed}')
        result = subprocess.check_output([work / 'app'], text=True).strip()
        if result != f'{size} 31': raise RuntimeError(f'{phase} {result}')
        stamps = new
        print(phase, result, 'rebuilt', actual, flush=True)


if __name__ == '__main__':
    with tempfile.TemporaryDirectory(prefix='scpp-vector-native-abi-') as tmp:
        prove(Path(tmp))
