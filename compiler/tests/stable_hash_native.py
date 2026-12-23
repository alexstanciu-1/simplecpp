"""Verify both general string fingerprints through compiled source functions."""
import hashlib
import json
from pathlib import Path
import subprocess
import sys
import tempfile

from app_namespace_native import invoke, service, string_numeric_headers

root = Path(__file__).resolve().parents[2]
cxx, linker, archive = sys.argv[1:]
flags = [cxx, '-std=c++23', '-stdlib=libc++', '-I', root/'runtime/generated/public']

with tempfile.TemporaryDirectory(prefix='stable-string-hash-') as tmp:
    work = Path(tmp)
    for operation, result_type in [('hash_string', 'string'), ('stable_hash_string_u64', 'uint64')]:
        declaration = f'''#include "scpp/str/{operation}.hpp"
#include <type_traits>
static_assert(std::is_same_v<decltype(&scpp::str::{operation}), scpp::{result_type}(*)(const scpp::string&)>);
'''
        subprocess.run([*flags, '-x', 'c++', '-fsyntax-only', '-'], input=declaration, text=True, check=True)

    app, out = work/'app', work/'out'
    app.mkdir()
    manifest = app/'module.json'
    manifest.write_text('{"general_api":true}')
    main = app/'main.phs'
    main.write_text('return hash_string("abc")==="e71fa2190541574b" ? 0 : 1;')
    proc = service(app, out)
    try:
        result = invoke(proc)
        assert 'error' not in result, result
        unit, = (out/'units').rglob('*.cpp')
        deps = subprocess.check_output([*flags, '-MM', unit], text=True)
        assert 'str/hash_string.hpp' in deps
        numeric = {dep.split('/public/')[-1] for dep in deps.split() if '/numeric/' in dep}
        assert numeric == string_numeric_headers(), numeric
        for header in ('stable_hash_string_u64.hpp', 'stable_string_hash.hpp', '/php/'):
            assert header not in deps, deps

        manifest.write_text('{}')
        assert 'Unknown function: hash_string' in invoke(proc).get('error', '')
        manifest.write_text('{"general_api":true}')
        main.write_text('stable_hash_string_u64(""); return 0;')
        assert 'requires module runtime-numeric' in invoke(proc).get('error', '')
        manifest.write_text(json.dumps({'general_api': True, 'dependencies': {'runtime': {'modules': ['numeric']}}}))
        # Feed the digest the same bytes on padding/block boundaries and across embedded NULs.
        checks = ['$bytes = ""; for ($i=0; $i<256; $i+=1) { $bytes .= chr($i); }']
        for n in (0, 3, 55, 56, 63, 64, 65, 256):
            data = bytes(range(n))
            source = f'substr($bytes,0,{n})'
            checks.append(f'if(content_sha256({source})!=="{hashlib.sha256(data).hexdigest()}"){{return 1;}}')
        main.write_text(''.join(checks) + 'bits_value("abc"); return hex_value("abc")==="e71fa2190541574b" ? 0 : 1;')
        (app/'hex.phs').write_text('function hex_value(string $s): string {return hash_string($s);}')
        (app/'bits.phs').write_text('function bits_value(string $s): uint64 {return stable_hash_string_u64($s);}')
        result = invoke(proc)
        assert 'error' not in result, result
    finally:
        proc.stdin.close()
        proc.wait()

    bundle = json.loads((out/'manifest.json').read_text())
    functions = [out / path for name, path in bundle['sources'].items() if Path(name).stem in ('hex', 'bits')]
    assert len(functions) == 2, functions
    observer = work/'observer.cpp'
    observer.write_text(r"""
#include <scpp/string/type.hpp>
#include <cstdint>
namespace scpp_scalar {
scpp::string fn_hex_value(scpp::string&);
std::uint64_t fn_bits_value(scpp::string&);
}
int main() {
    struct sample { const char* data; int size; const char* hex; std::uint64_t bits; };
    const sample cases[] = {
        {"", 0, "cbf29ce484222325", 0xcbf29ce484222325ULL},
        {"abc", 3, "e71fa2190541574b", 0xe71fa2190541574bULL},
        {"a\0b", 3, "e5d29919042666b2", 0xe5d29919042666b2ULL},
        {"\xff\x80", 2, "0a9a2607b6f6e56a", 0x0a9a2607b6f6e56aULL},
        {"bcd", 3, "003f3219133dae62", 0x003f3219133dae62ULL}
    };
    for (const auto& s : cases) {
        scpp::string bytes{s.data, s.size};
        if (scpp_scalar::fn_hex_value(bytes) != scpp::string{s.hex} || scpp_scalar::fn_bits_value(bytes) != s.bits) return 1;
    }
}
""")
    subprocess.run([*flags, f'--ld-path={linker}', observer, *functions,
                    archive, '-o', work/'probe'], check=True)
    subprocess.run([work/'probe'], check=True)

    subprocess.run([*flags, f'--ld-path={linker}', *(out/u for u in bundle['translation_units']), *bundle['link_inputs'], '-o', work/'source-caller'], check=True)
    subprocess.run([work/'source-caller'], check=True)
