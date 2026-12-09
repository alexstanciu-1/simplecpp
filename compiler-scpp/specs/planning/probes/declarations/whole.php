<?php
declare(strict_types=1);

// Stage the complete authored declaration tree without touching working implementations.
// From the checkout root: php whole.php NEW_DIRECTORY [PREVIOUS_PARSE_JSON].
// Supplying a report retries only its failed parses and skips the combined project build.
require 'compiler/boot.php';
$work = $argv[1];
if (!mkdir($work)) exit(1);
$files = [];
foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator('compiler-scpp')) as $file) {
    $path = substr($file->getPathname(), strlen('compiler-scpp/'));
    if (!str_starts_with($path, 'specs/') && str_ends_with($path, '.phs')) $files[] = $path;
}
$focused = isset($argv[2]);
if ($focused) {
    $previous = json_decode(file_get_contents($argv[2]), true, flags: JSON_THROW_ON_ERROR);
    $files = array_filter($files, static fn(string $path): bool => isset($previous[$path]) && $previous[$path] !== 'OK');
}
$reports = [];
sort($files);
$frontend = new scpp\compiler\Source_Frontend();
foreach ($files as $path) {
    $src = file_get_contents('compiler-scpp/'.$path);
    $src = preg_replace('/^<\?php|^declare\(strict_types=1\);/m', '', $src);
    $src = "<?php ".$src;
    $tokens = PhpToken::tokenize($src);
    $result = '';
    $signature = null;
    $depth = 0;
    foreach (array_slice($tokens, 1) as $t) {
        if ($depth) {
            if ($t->is(['{', T_CURLY_OPEN, T_DOLLAR_OPEN_CURLY_BRACES])) ++$depth;
            if ($t->is('}') && --$depth === 0) {
                $body = substr($src, $body_start, $t->pos - $body_start);
                // Preserve constructor initialization and authored nonreturning paths.
                $result .= ($preserve_body ? $body : $literal.str_repeat("\n", substr_count($body, "\n"))).'}';
            }
            continue;
        }
        if ($t->is(T_FUNCTION)) $signature = '';
        if ($signature !== null && $t->is('{')) {
            preg_match('/\)\s*:\s*([^:]+)$/', $signature, $match);
            $type = trim($match[1] ?? '');
            $literal = match(true) {
                $type === '' || $type === 'void' => '',
                str_starts_with($type, '?') || $type === 'mixed' || $type === 'null' => 'return null;',
                $type === 'bool' => 'return false;',
                preg_match('/^(?:u?int\d*|byte)$/', $type) === 1 => 'return 0;',
                str_starts_with($type, 'float') => 'return 0.0;',
                $type === 'string' => 'return "";',
                $type === 'array' || preg_match('/^(vector|hash)</', $type) === 1 => 'return [];',
                default => 'throw new Exception("Declaration stub");',
            };
            $preserve_body = $type === 'never' || preg_match('/^function\s+__construct\s*\(/i', $signature) === 1;
            $body_start = $t->pos + 1;
            $result .= '{';
            $signature = null;
            $depth = 1;
            continue;
        }
        if ($t->is(';')) $signature = null;
        elseif ($signature !== null && !$t->is([T_DOC_COMMENT, T_COMMENT])) $signature .= $t->text;
        $result .= $t->text;
    }
    $result = preg_replace('/^throw new \\\\Exception\("Unported script"\);/m', '', $result);
    $result = preg_replace('/^(\s*namespace [\w\\\\]+);/m', '$1 {', $result, 1, $opened);
    if ($opened) $result .= "\n}\n";
    // The declaration mirror has no executable compiler body yet. Supply its smoke entry.
    if ($path === 'main.phs') $result .= "\nreturn 0;\n";
    $dest = "$work/module/$path";
    if (!is_dir(dirname($dest))) mkdir(dirname($dest), 0777, true);
    file_put_contents($dest, $result);
    try {
        $frontend->parse_file($dest, scpp\compiler\flavor::php);
        $reports[$path] = 'OK';
    } catch (Throwable $e) {
        $reports[$path] = $e->getMessage();
    }
}
file_put_contents("$work/parse.json", json_encode($reports, JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES));
if ($focused) {
    $failed = array_filter($reports, static fn(string $result): bool => $result !== 'OK');
    echo count($files)." files retried, ".count($failed)." still fail parsing\n";
    exit($failed ? 1 : 0);
}
file_put_contents("$work/module/module.json", json_encode([
    'entry' => 'main.phs', 'sources' => $files, 'general_api' => true, 'dependencies' => ['runtime' => ['modules' => ['numeric', 'process', 'filesystem', 'io']]],
], JSON_THROW_ON_ERROR));
echo count($files)." files staged\n";
// Keep the full diagnostics in machine-readable form, grouped by the compiler's exact wording.
// Stubs preserve source line counts. Byte offsets belong to the staged file.
$process = proc_open([
    PHP_BINARY, 'compiler/main.php', 'project', "$work/module",
    'build/clang/native-layout/facts.json', "$work/out", '--force', '--diagnostics=json',
], [2 => ['file', "$work/compiler.stderr", 'w']], $pipes);
$status = proc_close($process);
$raw = file_get_contents("$work/compiler.stderr");
$items = json_decode($raw, true)['diagnostics'] ?? null;
if ($status !== 0 && !is_array($items)) {
    fwrite(STDERR, $raw);
    exit($status);
}
$groups = [];
foreach ($items ?? [] as $item) {
    $path = $item['path'];
    $line = null;
    if ($path !== null && isset($item['start']) && str_starts_with($path, 'module/')) {
        if ($path !== ($last_path ?? null)) {
            $last_path = $path;
            $source = new scpp\compiler\source_file($path, file_get_contents("$work/$path"), scpp\compiler\flavor::php);
        }
        $line = $source->location($item['start'])->line;
        $path = 'compiler-scpp/' . substr($path, strlen('module/'));
    }
    $groups[$item['message']][] = ['path' => $path, 'line' => $line];
}
uasort($groups, static fn(array $a, array $b): int => count($b) <=> count($a));
file_put_contents("$work/preparation.json", json_encode($groups, JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR));
foreach ($groups as $message => $locations) echo count($locations), "  ", $message, "\n";
exit($status);
