"""Put each compiler-emitted probe expression inside the common timed query loop."""
from pathlib import Path
import re
import subprocess
import sys

repo, out = map(Path, sys.argv[1:])
header = ['#include <scpp/numeric/scalars.hpp>']
for key in ('int64', 'int32', 'uint32'):
    source = out/'probe.phs'
    source.write_text(f'$ids vector<{key}> = []; $idx = index_positions($ids, index_strategy::hash); '
                      f'$key {key} = 0; return $idx->find($key) ?? -1;')
    unit = subprocess.check_output(['php', repo/'tests/vector_storage/emit.php', repo/'compiler', source, '--numeric'], text=True)
    index_name, = re.findall(r'position_index<[^<>]+> (\w+) =', unit)
    key_name, = re.findall(r'scpp::' + key + r' (\w+) = 0;', unit)
    expression, = re.findall(r'return scpp::entry_exit_checked\((.*)\);', unit)
    assert expression.count('.find_position(') == 1
    header.append(f'inline scpp::int64 generated_coalesce(const scpp::position_index<scpp::{key}>& {index_name}, '
                  f'scpp::{key} {key_name}) {{ return {expression}; }}')
(out/'generated_coalesce.hpp').write_text('\n'.join(header) + '\n')
