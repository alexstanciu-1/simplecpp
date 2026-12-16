"""Verify presence, payload type, lazy evaluation and exhaustion for all scalar wrapper pairs."""

import argparse
import os
from pathlib import Path
import subprocess
from tempfile import TemporaryDirectory


ROOT = Path(__file__).resolve().parents[2]
SCALARS = {
    'int': ('0', '7'),
    'float': ('0.0', '7.5'),
    'bool': ('false', 'true'),
    'string': ('""', '"fallback"'),
}
ABSENT = {
    'nullable': 'null',
    'result': 'new Exception("failed")',
    'result_or_false': 'false_sentinel',
}


def sources(project):
    producers = []
    successes = []
    failures = []
    for family, missing in ABSENT.items():
        for scalar, (zero, fallback) in SCALARS.items():
            name = family + '_' + scalar
            wrapper = f'{family}<{scalar}>'
            wrapped_zero = '0' if scalar == 'float' and family != 'nullable' else zero
            producers.append(f"""
function make_{name}(string $label, int $state): {wrapper} {{
    echo $label;
    if ($state === 0) {{ return {missing}; }}
    if ($state === 1) {{ return {wrapped_zero}; }}
    return {fallback};
}}
function select_{name}(int $left, int $right): {scalar} {{
    $first = make_{name}("", $left);
    $second = make_{name}("", $right);
    return $first ?? $second;
}}
""")
            successes.append(f"""
$left_{name} = make_{name}("L", 1) ?? make_{name}("R", 2);
$right_{name} = make_{name}("L", 0) ?? make_{name}("R", 2);
if (!same_{scalar}($left_{name}, {zero}) || !same_{scalar}($right_{name}, {fallback})) {{ return 90; }}
if (select_{name}(0, 2) !== {fallback}) {{ return 91; }}
echo "|";
""")
            if family == 'result':
                producers.append(f"""
function plain_{scalar}(string $label): {scalar} {{
    echo $label;
    return {fallback};
}}
""")
                successes.append(f"""
$plain_hit_{scalar} = make_{name}("P", 1) ?? plain_{scalar}("unexpected");
$plain_miss_{scalar} = make_{name}("P", 0) ?? plain_{scalar}("F");
if (!same_{scalar}($plain_hit_{scalar}, {zero}) || !same_{scalar}($plain_miss_{scalar}, {fallback})) {{ return 93; }}
$throw_hit_{scalar} = make_{name}("T", 1) ?? throw new Exception("unexpected");
if (!same_{scalar}($throw_hit_{scalar}, {zero})) {{ return 94; }}
""")
            failures.append(f"""
if (cli_argc() === {len(failures) + 2}) {{
    $failure_{name} {scalar} = make_{name}("L", 0) ?? make_{name}("R", 0);
    return 92;
}}
""")
    checks = [
        f'function same_{scalar}({scalar} &$value, {scalar} $expected): bool {{ return $value === $expected; }}'
        for scalar in SCALARS
    ]
    (project / 'module.json').write_text('{"entry":"main.phs"}')
    (project / 'producers.phs').write_text(''.join(producers))
    throw_miss = f"""
if (cli_argc() === {len(failures) + 2}) {{
    $value = make_result_int("L", 0) ?? throw new Exception(plain_string("R"));
    return 95;
}}
"""
    (project / 'main.phs').write_text('\n'.join([*checks, *failures, throw_miss, *successes, 'return 0;']))
    return len(failures)


def verify(work, mode, php, clang, archive):
    project = work / 'project'
    project.mkdir()
    cases = sources(project)
    output = work / 'output'
    env = {**os.environ, 'XDEBUG_MODE': 'off'}
    subprocess.run([php, ROOT / 'compiler/tools/lowered_ir.php', mode, project, output],
                   env=env, check=True, stdout=subprocess.DEVNULL)
    units = sorted(output.rglob('*.cpp'))
    if mode == 'llvm':
        units += sorted(output.glob('*.ll'))
        native = ROOT / 'compiler/05_backend/emit_llvm/native'
        units += [native / f'{name}.cpp' for name in ('entry', 'cleanup', 'errors', 'boxed', 'owners')]
    exe = work / 'app'
    subprocess.run([clang, '-O0', '-std=c++23', '-stdlib=libc++', '-I', ROOT / 'runtime/generated/public',
                    *units, archive, '-o', exe], check=True)
    result = subprocess.run([exe], capture_output=True, timeout=5)
    expected_output = b'LLR|' * 4 + b'LLR|PPFT' * 4 + b'LLR|' * 4
    assert (result.returncode, result.stdout, result.stderr) == (0, expected_output, b''), result
    for index in range(1, cases + 1):
        result = subprocess.run([exe, *['arg'] * index], capture_output=True, timeout=5)
        expected = (1, b'LR', b'coalesce_selected_branch_has_no_usable_value_domain\n')
        assert (result.returncode, result.stdout, result.stderr) == expected, (index, result)
    result = subprocess.run([exe, *['arg'] * (cases + 1)], capture_output=True, timeout=5)
    assert (result.returncode, result.stdout, result.stderr) == (1, b'LR', b'fallback\n'), result


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('mode', choices=['cpp', 'llvm'])
    parser.add_argument('--php', default='php')
    parser.add_argument('--clang', default='clang++-18')
    parser.add_argument('--archive', type=Path, default=ROOT / 'build/clang/libscpp_runtime.a')
    args = parser.parse_args()
    with TemporaryDirectory(prefix='scpp-homogeneous-coalesce-') as tmp:
        verify(Path(tmp), args.mode, args.php, args.clang, args.archive)
