"""BP02.1 exercise every active concrete Integer provider in the staged SDK."""
import json
import os
from pathlib import Path
import subprocess
import sys

from support import reject_case, run_case


def providers(sdk):
    # Enumerate independently of carrier publication. A missing carrier must fail its probe.
    query = r"""
namespace scpp\compiler;
require $argv[1] . '/compiler/boot.php';
$catalog = json_decode(file_get_contents($argv[1] . '/compiler/metadata/fundamental.json'), true, flags: JSON_THROW_ON_ERROR);
foreach ($catalog['types'] as $name => $facts) {
    $type = type_registry::resolve($name);
    if ($type && type_registry::is_integer_provider($type)) $providers[$name] = $facts;
}
echo json_encode($providers, JSON_THROW_ON_ERROR);
"""
    result = subprocess.run(['php', '-r', query, sdk], check=True, capture_output=True,
                            env=dict(os.environ, XDEBUG_MODE='off'), timeout=15)
    return json.loads(result.stdout)


def probe(word, edge):
    return f"""
function opt_{word}({word} $x, bool $ok): ?{word} {{
    if (!$ok) return null;
    return $x;
}}
function value_{word}({word} $x, bool $ok): result<{word}> {{
    if (!$ok) return new Exception("bad");
    return $x;
}}
function relay_{word}({word} $x, bool $ok): result<{word}> {{
    return value_{word}($x, $ok);
}}
function test_{word}(): void {{
    $some = opt_{word}(0, true);
    $none = opt_{word}(0, false);
    if (!isset($some) || isset($none)) throw new Exception("presence");
    $zero {word} = $some;
    $ok = relay_{word}(0, true);
    if (!is_success($ok)) throw new Exception("zero");
    $payload {word} = $ok;
    $kept {word} = 7;
    take($kept, $error, $success) = relay_{word}(0, false);
    if ($success || !$error) throw new Exception("failure");
    echo $zero, $payload, $kept, $error->get_message(), "|";
    $local result<{word}> = relay_{word}({edge}, true);
    $value {word} = $local;
    echo $value, "|";
}}
test_{word}();
"""


def main(sdk):
    words = providers(sdk)
    if 'int16' not in words:
        raise AssertionError('Expected the numeric SDK to expose int16')
    cases = []
    expected = []
    for word, facts in words.items():
        edge = -(1 << (facts['bits'] - 1)) + 1 if facts['signed'] else (1 << facts['bits']) - 1
        cases.append(probe(word, edge))
        expected.append(f'007bad|{edge}|')
    ir = run_case(sdk, ''.join(cases), ''.join(expected))
    for word in words:
        if f'define {{ i64, i64 }} @fn_value_{word}(' not in ir:
            raise AssertionError(f'Expected a tagged word result for {word}')
    for word in ('int', 'int16'):
        reject_case(sdk, f'function invalid(result<{word}> $x): void {{}}',
                    'Result parameters are unavailable; pass the extracted payload')
    reject_case(sdk, '$x result<uint64> = 0;', 'Unavailable runtime specialization: result<uint64>')
    print('Qualified nullable and checked returns for', ', '.join(words))


if __name__ == '__main__':
    main(Path(sys.argv[1]).resolve())
