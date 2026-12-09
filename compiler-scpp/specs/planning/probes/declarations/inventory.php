<?php
declare(strict_types=1);

// Compare declaration syntax without running either compiler. Input directories are compiler/ and compiler-scpp/.
function sources(string $root, string $extension): array
{
    $files = [];
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root)) as $file) {
        $path = substr($file->getPathname(), strlen($root) + 1);
        if ($file->getExtension() !== $extension || preg_match('~^(?:specs|tests|tools|examples|generated)/|^05_backend/llvm~', $path)) continue;
        $files[substr($path, 0, -strlen($extension)-1)] = $file->getPathname();
    }
    return $files;
}

// Adapt native type spellings for ext-ast without equating them with PHP types.
// Discard method bodies first so native local declarations and expressions do not affect parsing.
function without_bodies(string $source): string
{
    if (!str_starts_with($source, '<?php')) $source = "<?php\n" . $source;
    $result = '';
    $signature = false;
    $depth = 0;
    foreach (PhpToken::tokenize($source) as $token) {
        if ($depth > 0) {
            if ($token->is(['{', T_CURLY_OPEN, T_DOLLAR_OPEN_CURLY_BRACES])) ++$depth;
            elseif ($token->is('}') && --$depth === 0) $result .= '}';
            $result .= str_repeat("\n", substr_count($token->text, "\n"));
            continue;
        }
        if ($token->is(T_FUNCTION)) $signature = true;
        if ($signature && $token->is([';', '{'])) {
            $depth = (int)$token->is('{');
            $signature = false;
        }
        $result .= $token->text;
    }
    return $result;
}

function skeleton(string $source): string
{
    $result = without_bodies($source);
    $result = preg_replace('/\b((?:(?:public|private|protected|final|abstract)\s+)*)(override|virtual)\s+(?=function\b)/', '#[Native_$2] $1', $result);
    $result = preg_replace('/^[ \t]*include as \(\): void;/m', '', $result);
    // Explicit trait overrides select the existing method and add no declaration.
    $result = preg_replace('/\boverride\s+[a-zA-Z_]\w*\s*;/', '', $result);
    // Keep field-backed inputs distinct when parsing the native declarations with ext-ast.
    $result = preg_replace('/\bset:\s*(?=\$)/', '#[NativeFieldParameter] ', $result);
    $result = preg_replace('/^struct (\w+)(\s*)\{/m', '#[NativeStruct] class $1$2{', $result);
    // Only the intermediate native files need this adaptation.
    do {
        $result = preg_replace_callback('/\b(callback|vector|hash|weak|weak_hash|weak_key_map|detached|fixed_array|function)<([()?\w,\\\\ ]+)>/',
            static fn($m) => 'NativeGeneric_' . bin2hex(str_replace(' ', '', $m[0])), $result, -1, $changes);
    } while ($changes);
    return preg_replace('/\bconst (NativeGeneric_\w+)\s*&/', 'Readonly_$1 &', $result);
}

// Compare inline native storage hints separately from PHP types (e.g. array → list<uint32>).
function hints(string $path): array
{
    $hints = [];
    foreach (PhpToken::tokenize(without_bodies(file_get_contents($path))) as $token) {
        if ($token->is(T_DOC_COMMENT) && preg_match('~^/\*\*\s*((?:[?a-zA-Z_][\w?|]*)(?:[<{][^\n]*[>}])?(?:\|null)?)\s*\*/$~', $token->text, $match)) {
            $hints[] = $match[1];
        }
    }
    return $hints;
}

function shape($node): mixed
{
    if (!$node instanceof ast\Node) return $node;
    $children = $node->children;
    unset($children['docComment'], $children['__declId']);
    if (in_array($node->kind, [ast\AST_FUNC_DECL, ast\AST_METHOD, ast\AST_CLASS, ast\AST_PROPERTY_HOOK], true)) {
        $children['stmts'] = isset($children['stmts']);
    }
    return [$node->kind, $node->flags, array_map('shape', $children)];
}

function collect(ast\Node $list, string $namespace, array &$result): void
{
    foreach ($list->children as $node) {
        if (!$node instanceof ast\Node) continue;
        $c = $node->children;
        if ($node->kind === ast\AST_NAMESPACE) {
            $namespace = $c['name'] ?? '';
            if ($c['stmts'] !== null) collect($c['stmts'], $namespace, $result);
        } elseif ($node->kind === ast\AST_CLASS) {
            $name = $namespace . '\\' . $c['name'];
            $result[$name] = shape($node);
            foreach ($c['stmts']->children as $member) {
                $m = $member->children;
                $label = match ($member->kind) {
                    ast\AST_PROP_GROUP => '$' . $m['props']->children[0]->children['name'],
                    ast\AST_CLASS_CONST_GROUP => $m['const']->children[0]->children['name'],
                    ast\AST_METHOD => $m['name'] . '()',
                    ast\AST_ENUM_CASE => $m['name'],
                    default => ast\get_kind_name($member->kind) . count($result),
                };
                if ($member->kind === ast\AST_METHOD && $m['name'] === '__construct') {
                    foreach ($m['params']->children as $parameter) {
                        $visibility = ast\flags\MODIFIER_PUBLIC | ast\flags\MODIFIER_PROTECTED | ast\flags\MODIFIER_PRIVATE;
                        if ($parameter->flags & $visibility) {
                            $result[$name . '::$' . $parameter->children['name']] = ['promoted', shape($parameter)];
                        }
                    }
                }
                $result[$name . '::' . $label] = shape($member);
            }
        } elseif ($node->kind === ast\AST_FUNC_DECL) {
            $result[$namespace . '\\' . $c['name'] . '()'] = shape($node);
        } elseif (in_array($node->kind, [ast\AST_CONST_DECL, ast\AST_USE, ast\AST_GROUP_USE], true)) {
            $result[$namespace . ':' . ast\get_kind_name($node->kind) . ':' . count($result)] = shape($node);
        }
    }
}

function inventory(string $path): array
{
    $source = file_get_contents($path);
    if (!str_starts_with($source, '<?php')) $source = "<?php\n" . $source;
    try {
        $ast = ast\parse_code($source, 120, $path);
    } catch (ParseError $error) {
        if (!str_ends_with($path, '.phs')) throw $error;
        $ast = ast\parse_code(skeleton($source), 120, $path);
    }
    $result = [];
    collect($ast, '', $result);
    return $result;
}

if (realpath($_SERVER['SCRIPT_FILENAME']) !== __FILE__) return;

if ($argc !== 3 || !is_dir($argv[1]) || !is_dir($argv[2])) {
    fwrite(STDERR, "Usage: php inventory.php <PHP compiler directory> <skeleton directory>\n");
    exit(2);
}
$php = sources(rtrim($argv[1], '/'), 'php');
$port = sources(rtrim($argv[2], '/'), 'phs');
$paths = array_keys($php + $port);
sort($paths, SORT_STRING);
echo "file\tstatus\tmissing\textra\tchanged\torder_changed\tinline_hints_changed\n";
foreach ($paths as $path) {
    if (!isset($php[$path], $port[$path])) {
        $missing = isset($php[$path]);
        $symbols = implode(';', array_keys(inventory($missing ? $php[$path] : $port[$path])));
        echo implode("\t", [$path, $missing ? 'missing file' : 'extra file',
            $missing ? $symbols : '-', $missing ? '-' : $symbols, '-', '-', '-']), "\n";
        continue;
    }
    $a = inventory($php[$path]);
    $b = inventory($port[$path]);
    $missing = array_keys(array_diff_key($a, $b));
    $extra = array_keys(array_diff_key($b, $a));
    $changed = [];
    foreach (array_intersect_key($a, $b) as $key => $value) if ($value !== $b[$key]) $changed[] = $key;
    $order = array_keys(array_intersect_key($a, $b)) !== array_keys(array_intersect_key($b, $a));
    echo implode("\t", [$path, $missing || $extra || $changed || $order ? 'review' : 'match',
        implode(';', $missing) ?: '-', implode(';', $extra) ?: '-', implode(';', $changed) ?: '-', $order ? 'yes' : '-',
        hints($php[$path]) !== hints($port[$path]) ? 'yes' : '-']), "\n";
}
