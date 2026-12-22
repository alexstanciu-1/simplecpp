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
SCALARS = (TESTS/'json_scalars.phs').read_text()
UNPUBLISHED_ENCODERS = [
    'data struct Row { public int $n; } $r Row={n:42}; $s string=json_encode($r); echo $s;',
    '$v mixed=42; $s string=json_encode($v); echo $s;',
    '$v dynamic=42; $s string=json_encode($v); echo $s;',
]
INDEXED = '''
function key_once(int &$calls):int { ++$calls; return 0; }
function remove_all(vector<json_node> &$nodes):int { $nodes->clear(); return 0; }
$err ?json_parse_error = null;
$doc json_document = json_document_parse("[42]", $err);
$root json_node = json_document_root($doc);
$items vector<json_node> = [$root];
$map hash<json_node,int> = [0 => $root];
$calls int = 0;
$value json_node = json_node_at($items[key_once($calls)], remove_all($items));
$other json_node = json_node_at($map[key_once($calls)], 0);
$a int = json_node_int($value);
$b int = json_node_int($other);
echo $a, "|", $b, "|", $calls, "|", count($items);
'''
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
        out, _, paths = client.build('indexed', INDEXED, modules=JSON)
        execute(out/'bin/program', '42|42|2|0')
        if sanitized:
            client.sanitize(out, paths, sanitized, '42|42|2|0')
        client.build('disabled', '$s string=json_encode(42);', error='runtime-json')
        for case in UNPUBLISHED_ENCODERS:
            client.build('unpublished', case, modules=JSON, error='json_encode is not published')
        out, _, paths = client.build('encoders', SCALARS, modules=JSON)
        execute(out/'bin/program', '-42|true|-0.5')
        if sanitized:
            client.sanitize(out, paths, sanitized, '-42|true|-0.5')
        for case in ERRORS:
            out, _, _ = client.build('failure', case, modules=JSON)
            execute(out/'bin/program', 'carrier_no_value', failure=True)
        print(client.name, 'document traversal, scalar encoders, errors, lifetime and module checks passed', flush=True)


if __name__ == '__main__':
    main()
