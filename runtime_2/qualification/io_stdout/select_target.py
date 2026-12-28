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
if sys.argv[2:] == ['--file-stream-proof']:
    facts['services'].append('io-stream-owner-proof')
    facts['diagnostics']['unsupported stream mode'] = max(facts['diagnostics'].values()) + 1
    facts['diagnostics']['stream is closed'] = max(facts['diagnostics'].values()) + 1
    facts['diagnostics']['stream is not writable'] = max(facts['diagnostics'].values()) + 1
    for message in ('stream is not readable', 'invalid byte count', 'line width must be positive'):
        facts['diagnostics'][message] = max(facts['diagnostics'].values()) + 1
else:
    assert not sys.argv[2:], sys.argv[2:]
path.write_text(json.dumps(facts, indent=2) + '\n')
