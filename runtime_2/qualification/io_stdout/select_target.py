"""Select the private stdout target in a disposable stage before metadata publication."""

import json
from pathlib import Path
import sys

stage = Path(sys.argv[1]).resolve()
compiler = stage/'compiler'
assert (stage/'scpp').is_file() and (stage/'publish_text.php').is_file(), stage
assert not (compiler/'generated').exists(), 'Select stdout before publishing compiler metadata'
path = compiler/'metadata/linux-x86_64.json'
facts = json.loads(path.read_text())
assert 'io_stdout' not in facts, 'Stdout is already selected'
facts['io_stdout'] = ['stdout', 'ptr', 8]
facts['services'].append('io-stdout-byte-sink')
facts['diagnostics']['echo: stdout write failed'] = facts['diagnostics'].pop('output_failed')
facts['external']['stdout_flush'] = ['fflush', 'i32', ['ptr']]
facts['external']['stdout_format_word'] = ['snprintf', 'i32', ['ptr', 'i64', 'ptr', '...']]
path.write_text(json.dumps(facts, indent=2) + '\n')
