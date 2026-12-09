"""Compile the mirrored provider syntax and exercise checked capture-offset storage."""
from pathlib import Path
import sys
from tempfile import TemporaryDirectory

repo = Path(__file__).resolve().parents[5]
sys.path.insert(0, str(repo / 'compiler/tests'))
from collection_goal_native import revisions, guard

mirror = (repo / 'compiler-scpp/01_prepare_inputs/expression_provider.phs').read_text()
record = mirror[mirror.index('interface provider_parse_result'):mirror.index('/** Module-local')]
pipe = (repo / 'compiler-scpp/01_prepare_inputs/pipe_provider.phs').read_text()
record += pipe[pipe.index('final class pipe_syntax'):pipe.index('/** Synchronous JSON-lines')]
program = record + """
function collect(int $raw):void {
    $offsets vector<uint32> = [0, 257];
    $offsets[] = $raw;
    $site = new provider_syntax(42, $offsets);
    echo $site->captures[0], ",", $site->captures[1], ",", $site->captures[2];
}
collect(4294967295);
function check_subtype(provider_syntax $syntax, bool $absent, string $expected): bool {
    if (!($syntax instanceof pipe_syntax)) {return false;}
    $child = object_cast($syntax, pipe_syntax::class);
    return ($child->handle === null) === $absent && ($child->handle ?? "") === $expected;
}
function check_forward(?string $handle, string $expected, bool $absent): bool {
    $offsets vector<uint32> = [17, 0];
    $child = new pipe_syntax(29, $offsets, $handle, "Invoice", null, 3);
    $parent provider_syntax = $child;
    if (!check_subtype($parent, $absent, $expected)) {return false;}
    return $parent->end === 29 && (int)$parent->captures[0] === 17 && (int)$parent->captures[1] === 0
        && $child->root_type === "Invoice";
}
if (!check_forward("site-1", "site-1", false) || !check_forward("", "", false) || !check_forward(null, "", true)) {return 1;}
return 8;
"""
with TemporaryDirectory() as directory:
    modules = {'module.json': '{"entry":"main.phs","dependencies":{"runtime":{"modules":["numeric"]}}}'}
    work = Path(directory)
    revisions(work, 'php', dict(main=program), [(None, None, b'0,257,4294967295')], support_sources=modules)
    for name, value in [('negative', '-1'), ('overflow', '4294967296')]:
        guard(work, 'php', name, program.replace('collect(4294967295)', f'collect({value})'),
              'integer_cast_out_of_range', support_sources=modules)
