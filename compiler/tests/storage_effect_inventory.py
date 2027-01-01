"""Audit concrete AST storage observers, including inherited defaults and traits."""
import argparse
from collections import Counter
import difflib
import json
import os
from pathlib import Path
import subprocess


ROOT = Path(__file__).resolve().parents[2]
REPORT = ROOT / 'specs/planning/v02_storage_effects_ng.tsv'
REFLECT = r'''
require "compiler/boot.php";
$rows = [];
$prefix = "scpp\\compiler\\";
$literal = new ReflectionMethod($prefix . 'literal_evaluation', 'observe_storage');
foreach (get_declared_classes() as $name) {
    if (!str_starts_with($name, $prefix . 'ast_')) continue;
    $node = new ReflectionClass($name);
    if ($node->isAbstract() || !$node->hasMethod('observe_storage')) continue;
    $method = $node->getMethod('observe_storage');
    $owner = $method->getDeclaringClass()->getShortName();
    $kind = match (true) {
        in_array($owner, ['ast_expression', 'ast_statement'], true) => 'unknown',
        $literal->getFileName() === $method->getFileName() && $literal->getStartLine() === $method->getStartLine() => 'literal',
        $owner === $node->getShortName() => 'direct',
        default => 'inherited',
    };
    $row = [basename($node->getFileName()), $node->getShortName(), $kind, $kind === 'literal' ? 'literal_evaluation' : $owner];
    foreach (['observe_receiver', 'observe_write', 'observe_selector', 'observe_calculation'] as $hook) {
        $row[] = $node->hasMethod($hook) ? $node->getMethod($hook)->getDeclaringClass()->getShortName() : '-';
    }
    $rows[] = $row;
}
echo json_encode($rows, JSON_THROW_ON_ERROR);
'''


def inventory():
    data = subprocess.run([os.environ.get('PHP_EXECUTABLE', 'php'), '-r', REFLECT], cwd=ROOT,
                          env={**os.environ, 'XDEBUG_MODE': 'off'}, check=True, stdout=subprocess.PIPE)
    rows = sorted(json.loads(data.stdout))
    if not rows:
        raise AssertionError('No concrete storage observers loaded')
    print(len(rows), 'producers', dict(sorted(Counter(row[2] for row in rows).items())))
    header = ['file', 'node', 'kind', 'observe_storage', 'receiver', 'write', 'selector', 'calculation']
    return ''.join('\t'.join(row) + '\n' for row in [header, *rows])


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--write', action='store_true', help='Refresh the planning snapshot after reviewing changes')
    args = parser.parse_args()
    current = inventory()
    if args.write:
        REPORT.write_text(current)
    else:
        expected = REPORT.read_text()
        if current != expected:
            raise SystemExit(''.join(difflib.unified_diff(expected.splitlines(True), current.splitlines(True),
                                                          fromfile=REPORT.name, tofile='compiler')))
