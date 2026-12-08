"""Compare the CLI inspection wire format with a separately staged compiler checkout."""
from pathlib import Path
import subprocess
import sys
import tempfile

ROOT = Path(__file__).resolve().parents[2]
FACTS = ROOT / 'build/clang/native-layout/facts.json'


def verify(baseline, work):
    cases = [
        ('empty', 'php', '', (0, 0, 0)),
        ('calls', 'php', 'function sum2(int $a, int $b): int { return $a + $b; } '
         '$v = sum2(b: 2, a: 1); return $v ?: 9;', (0, 0, 0)),
        ('declarations', 'php', 'enum Color: int { case red = 1; } '
         'final class Item { public int $id; } const int LIMIT = 9; return LIMIT;', (0, 0, 0)),
        ('scalars', 'php', 'global $x float = -0.0; global $b bool = false; '
         '$s = "café"; echo $s; $maximum int = 9223372036854775807; return 7;', (0, 0, 0)),
        ('cpp', 'cpp', 'int v = 7; return v;', (0, 0, 0)),
        ('js', 'js', 'let v:int = 7; return v;', (0, 0, 0)),
        ('python', 'py', 'return 7\n', (0, 0, 0)),
        ('syntax_error', 'php', '$v = ;', (1, 1, 1)),
        ('unresolved', 'php', 'return absent();', (0, 0, 1)),
        ('duplicate', 'php', 'function f():int { return 1; } function f():int { return 2; }', (1, 1, 1)),
    ]
    comparisons = 0
    for case, flavor, text, statuses in cases:
        source = work / case
        source.write_text(text)
        for stage, status in zip(('parse', 'collect', 'prepare'), statuses):
            for flags in ([], ['--diagnostics=json']) if 1 in statuses else ([],):
                args = [stage, flavor, source] + ([FACTS] if stage == 'prepare' else []) + flags
                def run(root):
                    result = subprocess.run(['php', root / 'compiler/main.php', *args], capture_output=True, timeout=30)
                    return result.returncode, result.stdout, result.stderr
                expected = run(baseline)
                actual = run(ROOT)
                assert expected[0] == status, (case, stage, expected)
                assert actual == expected, (case, stage, flags, expected, actual)
                comparisons += 1
    # Observe the ordinary CLI without adding instrumentation to the compiler.
    probe = work / 'loaded.php'
    probe.write_text("""<?php register_shutdown_function(static function (): void {
        if (class_exists('scpp\\\\compiler\\\\inspection_writer', false)) fwrite(STDERR, 'inspection writer loaded');
    });""")
    source = work / 'ordinary.phs'
    source.write_text('return 0;')
    args = ['php', '-d', f'auto_prepend_file={probe}', ROOT / 'compiler/main.php', 'cpp', 'php',
            source, FACTS, work / 'ordinary.cpp']
    inspected = subprocess.run([*args[:4], 'parse', 'php', source], capture_output=True, check=True, timeout=30)
    assert inspected.stderr == b'inspection writer loaded', inspected
    compiled = subprocess.run(args, capture_output=True, check=True, timeout=30)
    assert compiled.stderr == b'' and (work / 'ordinary.cpp').is_file(), compiled
    print(f'{comparisons} raw CLI comparisons passed. Ordinary C++ emission did not load the writer.')


if __name__ == '__main__':
    with tempfile.TemporaryDirectory(prefix='scpp-inspection-parity-') as tmp:
        verify(Path(sys.argv[1]).resolve(), Path(tmp))
