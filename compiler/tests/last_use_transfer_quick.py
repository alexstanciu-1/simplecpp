"""Edit the scanner's final uses and verify both native output and transfer selection."""
from pathlib import Path
import re
import tempfile

from collection_goal_native import revisions


if __name__ == '__main__':
    root = Path(__file__).resolve().parents[2]
    source = (root / 'specs/planning/benchmarks/tokenizer/scanner.phs').read_text()
    records, scanner = source.split('function scan(', 1)
    scanner = 'function scan(' + scanner
    field_store = '$out->tokens=$items;'
    also_read = scanner.replace(field_store, field_store + 'echo count($items), $text;')
    entry = '$r=scan("if",0); echo count($r->tokens), $r->error; return 8;'
    with tempfile.TemporaryDirectory(prefix='scpp-last-use-') as tmp:
        work = Path(tmp)
        sources = dict(main=entry, records=records, scanner=scanner)
        edits = [
            (None, None, b'1-1'),
            ('scanner', also_read, b'1if1-1'),
            ('scanner', scanner, b'1-1'),
        ]
        revisions(work, 'php', sources, edits, unaffected_source='main.phs')
        for revision, moved in enumerate([True, False, True]):
            body = (work / f'php-fresh-{revision}/units/php/scanner.cpp').read_text()
            sequence_copy = re.search(r'scpp_ir::sequence s\d+\(s2\);', body)
            move = re.search(r'= static_cast<scpp_ir::sequence&&>\(s2\);', body)
            assert bool(move) == moved and bool(sequence_copy) != moved, body
