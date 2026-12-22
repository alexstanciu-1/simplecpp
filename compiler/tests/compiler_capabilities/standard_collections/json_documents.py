"""On-demand JSON document gate using fields.py's SDK layout built with SCPP_ENABLE_JSON.

    python3 -B compiler/tests/compiler_capabilities/standard_collections/json_documents.py WORK --sanitize

On dev002 use --libcxxabi-workaround for the malformed input process only.
"""
from pathlib import Path
import sys
import tempfile

from fields import clients, observe
from run import ROOT, TESTS, execute

JSON = ('json',)
BODY = (TESTS/'json_documents.phs').read_text()
READER = (ROOT/'compiler/tests/fixtures/lowered_ir/json_module/reader.phs').read_text() + '\nreturn check_pull_reader();'
ERRORS = [
    '$e ?json_parse_error=null; $d json_document=json_document_parse("{",$e);',
    '$e ?json_parse_error=null; $d json_document=json_document_parse("{}",$e); echo $e->category;',
]


def main():
    work = Path(sys.argv[1]).resolve()
    trial = Path(tempfile.mkdtemp(prefix='json-', dir=work))
    print('JSON document trial', trial, flush=True)
    for client, sanitized in clients(work, trial):
        client.build('disabled', '$doc json_document;', error='runtime-json')
        client.build('disabled', 'json_document_root(null);', error='runtime-json')
        client.build('disabled', '$reader = json_pull_reader_create();', error='runtime-json')
        out, _, paths = client.build('reader', READER, modules=JSON)
        expected = '|object|lines|1e9999|row|42'
        execute(out/'bin/program', expected)
        if sanitized:
            probe = client.instrument(out, paths, sanitized)
            assert observe(probe, host_exception=True) == (0, expected.encode(), b'')
        _, report, _ = client.build('reader', READER, modules=JSON)
        assert not report['rebuilt'] and not report['native'].get('linked'), report
        out, _, paths = client.build('document', BODY, modules=JSON)
        assert client.pkg / 'modules/json/provider.a' in paths
        execute(out/'bin/program', '42|duplicate_key')
        if sanitized:
            probe = client.instrument(out, paths, sanitized)
            assert observe(probe, 'valid') == (0, b'42', b'')
            # libc++abi frees the parser's std::range_error message through free.
            assert observe(probe, host_exception=True) == (0, b'42|duplicate_key', b'')
        _, report, _ = client.build('document', BODY, modules=JSON)
        assert not report['rebuilt'] and not report['native'].get('linked'), report
        changed = BODY.replace('42', '43')
        for label in ('document', 'clean'):
            out, _, _ = client.build(label, changed, modules=JSON)
            execute(out/'bin/program', '43|duplicate_key')
        for case in ERRORS:
            out, _, _ = client.build('failure', case, modules=JSON)
            execute(out/'bin/program', 'carrier_no_value', failure=True)
        print(client.name, 'document traversal, errors, lifetime and module checks passed', flush=True)


if __name__ == '__main__':
    main()
