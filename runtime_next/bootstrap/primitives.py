"""Publish typed compiler-only roles and selective LLVM bodies from one provider."""
import json
from pathlib import Path
import subprocess
import sys

driver, visibility, stage = sys.argv[1:]
root = Path(__file__).resolve().parents[2]
stage = Path(stage)
out = stage / 'primitives'
out.mkdir(exist_ok=True)
native = root / 'compiler/05_backend'
llvm = root / 'compiler/06_native/llvm'
roles = json.loads((root / 'runtime_next/metadata/ownership.json').read_text())
names = {'scpp_owner_' + key: spec for key, spec in roles.items()}
visible = [name for name, spec in names.items() if spec['visible']]
# Have Clang check callback types, slot depth and exception specifications against the definitions.
header = ['#pragma once', 'namespace scpp { struct application_control; }',
          'namespace scpp_ir { struct dynamic_descriptor; struct method_entry; }',
          'namespace scpp_ir::exact {', 'struct header;', 'using control = scpp::application_control;',
          'using finalize = void (*)() noexcept;',
          'using size_type = __SIZE_TYPE__;', 'using destroy = void (*)(void*) noexcept;',
          'using construct = void (*)(void*, const void*);']
for name, spec in names.items():
    header.append('extern "C" ' + spec['result'] + ' ' + name + '(' + ', '.join(spec['parameters'])
                  + ')' + ('' if spec['throws'] else ' noexcept') + ';')
header.append('}')
(out / 'ownership.hpp').write_text('\n'.join(header) + '\n')
(out / 'policy.json').write_text(json.dumps({'exports': list(names), 'groups': {'replace': visible}}))
subprocess.run([driver, '-std=c++23', '-stdlib=libc++', '-O2', '-fPIC', '-S', '-emit-llvm',
                '-I', out, '-I', native / 'native', '-I', native / 'emit_llvm/native',
                '-include', out / 'ownership.hpp', root / 'runtime_next/bootstrap/ownership.cpp',
                '-o', out / 'ownership.ll'], check=True)
subprocess.run([visibility, out / 'ownership.ll', out / 'policy.json', out / 'index'], check=True)
subprocess.run([sys.executable, llvm / 'index.py', out / 'index'], check=True)
index = json.loads((out / 'index.json').read_text())
if {n for n in index if n.startswith('scpp_owner_')} != set(names) or {n for n in index if 'body' in index[n]} != set(visible):
    raise ValueError('Mismatch between ownership roles and published bodies')
(out / 'primitives.json').write_text(json.dumps(dict(roles=roles, index=index), indent=2) + '\n')
