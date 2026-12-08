"""Exercise the mirrored provider interface and readonly registry field in native code."""
from pathlib import Path
import sys
from tempfile import TemporaryDirectory

repo = Path(__file__).resolve().parents[5]
sys.path.insert(0, str(repo / 'compiler/tests'))
from collection_goal_native import revisions

mirror = (repo / 'compiler-scpp/01_prepare_inputs/expression_provider.phs').read_text()
contracts = mirror[mirror.index('interface expression_provider'):mirror.index('/** Module-local')]
field = next(line for line in mirror.splitlines() if line.strip().endswith(' $providers;'))
source = contracts + """
class source_file {}
class scope {}
class ast_call_expression {}
class Registry {
""" + field + """
    public function __construct(set:$providers) {}
}
class CountingProvider implements expression_provider {
    public int $calls = 0;
    public override function parse(source_file $source, int $opening_brace):provider_syntax {
        ++$this->calls;
        return new provider_syntax($opening_brace, [], null);
    }
    public override function bind(provider_syntax $syntax, scope $symbols, ast_call_expression $site):string {
        return "counting";
    }
}
$original = new CountingProvider();
$other = new CountingProvider();
$map hash<expression_provider,string> = [];
$map["query"] = $original;
$map["alias"] = $original;
$map["other"] = $other;
$registry = new Registry($map);
$selected = $registry->providers["query"];
$alias = $registry->providers["alias"];
$different = $registry->providers["other"];
if ($selected !== $alias || $selected === $different) {return 1;}
$syntax = $selected->parse(new source_file(), 37);
echo $alias->bind($syntax, new scope(), new ast_call_expression()), ":", $syntax->end, ":", $original->calls;
return 8;
"""
with TemporaryDirectory() as work:
    modules = {'module.json': '{"entry":"main.phs","dependencies":{"runtime":{"modules":["numeric"]}}}'}
    revisions(Path(work), 'php', dict(main=source), [(None, None, b'counting:37:1')], support_sources=modules)
