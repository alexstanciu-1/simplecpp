"""Run with the installed JSON SDKs in the work directory used by fields.py."""
import json
from pathlib import Path
import sys
import tempfile

from fields import clients
from run import execute

SOURCE = Path(__file__).with_suffix('.phs').read_text()
EXPECTED = '''object(Link)(1) {
  ["next"]=>
  *RECURSION*
}
array(2) {
  ["id"]=>
  int(42)
  ["name"]=>
  string(5) "hotel"
}
object(dynamic)(2) {
  ["id"]=>
  int(42)
  ["name"]=>
  string(5) "hotel"
}
object(result)(1) {
  ["success"]=>
  string(68) "{"left":{"id":23,"name":"shared"},"right":{"id":23,"name":"shared"}}"
}
'''


def check(client, label, source, expected):
    out, report, _ = client.build(label, source, modules=('json',))
    manifest = json.loads(Path(report['manifest']).read_text())
    assert not manifest.get('bindings'), manifest.get('adapters')
    text = ''.join(path.read_text() for path in (out / 'gen').rglob('*.ll'))
    for op in ('json', 'mixed', 'dynamic', 'dump', 'owner', 'result_string'):
        assert '@scpp_structural_' + op + '(' in text, op
    execute(out / 'bin/program', expected)
    return report


if __name__ == '__main__':
    work = Path(sys.argv[1]).resolve()
    with tempfile.TemporaryDirectory(prefix='writer-', dir=work) as folder:
        for client, _ in clients(work, Path(folder)):
            if client.target != 'llvm':
                continue
            check(client, 'writer', SOURCE, EXPECTED)
            assert not check(client, 'writer', SOURCE, EXPECTED)['rebuilt']
            edited = SOURCE.replace('hotel', 'suite')
            expected = EXPECTED.replace('hotel', 'suite')
            check(client, 'writer', edited, expected)
            client.build('writer', edited.replace('public string $name;', ''), modules=('json',), error='name')
            check(client, 'writer', edited, expected)
            check(client, 'fresh', edited, expected)
