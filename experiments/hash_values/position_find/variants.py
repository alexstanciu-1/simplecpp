"""Generate benchmark-only variants of the production probe with a different result ABI."""
from pathlib import Path
import sys

repo, out = map(Path, sys.argv[1:])
header = (repo/'runtime/generated/public/scpp/position_index.hpp').read_text()
body = (repo/'runtime/src/hash/position_index_impl.hpp').read_text()
# On the fused runtime, reconstruct the original single-call probe for each control.
# This keeps a forwarding call out of the raw baseline and the inline optional trial.
probe_signature = 'std::uint32_t position_index<Key>::find_position(Key key) const noexcept {'
if probe_signature in body:
    probe = body.split(probe_signature, 1)[1].split('    return slot;\n}', 1)[0].strip('\n')
    assert body.count('    const auto slot = find_position(key);') == 1
    body = body.replace('    const auto slot = find_position(key);', probe)
unit = []
for name, result, expr in (
    ('raw', 'std::uint32_t', 'slot'),
    ('inline', 'std::optional<int64>', 'slot == missing ? std::nullopt : std::optional<int64>{slot}'),
):
    def rename(s):
        return s.replace('SCPP_POSITION_INDEX_HPP', f'SCPP_{name.upper()}_INDEX_HPP').replace(
            'position_index', f'{name}_index').replace('index_positions', f'make_{name}_index')
    decl = rename(header)
    # Production and both variants have separate, out-of-line find definitions.
    signature = 'nullable_int64 find(Key key) const;'
    assert decl.count(signature) == 1
    (out/f'{name}.hpp').write_text('#include <optional>\n' + decl.replace(signature, f'{result} find(Key key) const;'))
    original = 'return slot == missing ? nullable_int64{} : nullable_int64{static_cast<int64>(slot)};'
    assert body.count(original) == 1
    unit += [f'#include "{name}.hpp"', rename(body).replace('nullable_int64 ', result+' ').replace(original, f'return {expr};')]
    for key in ('std::int64_t', 'std::int32_t', 'std::uint32_t'):
        unit.append(f'template class scpp::{name}_index<{key}>;')
(out/'variants.cc').write_text('\n'.join(unit))
