"""Compile the mirrored provider syntax and exercise checked capture-offset storage."""
from pathlib import Path
import sys
from tempfile import TemporaryDirectory

repo = Path(__file__).resolve().parents[5]
sys.path.insert(0, str(repo / 'compiler/tests'))
from collection_goal_native import revisions, guard

mirror = (repo / 'compiler-scpp/01_prepare_inputs/expression_provider.phs').read_text()
record = mirror[mirror.index('readonly class provider_syntax'):mirror.index('/** Module-local')]
program = record + """
function collect(int $raw):void {
    $offsets vector<uint32> = [0, 257];
    $offsets[] = $raw;
    $site = new provider_syntax(42, $offsets, null);
    echo $site->captures[0], ",", $site->captures[1], ",", $site->captures[2];
}
collect(4294967295);
return 8;
"""
with TemporaryDirectory() as directory:
    modules = {'module.json': '{"entry":"main.phs","dependencies":{"runtime":{"modules":["numeric"]}}}'}
    work = Path(directory)
    revisions(work, 'php', dict(main=program), [(None, None, b'0,257,4294967295')], support_sources=modules)
    for name, value in [('negative', '-1'), ('overflow', '4294967296')]:
        guard(work, 'php', name, program.replace('collect(4294967295)', f'collect({value})'),
              'integer_cast_out_of_range', support_sources=modules)
