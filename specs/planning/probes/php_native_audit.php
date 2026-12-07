<?php
/** Read-only inventory. Run from the repository root with PHP 8.5 and ext-ast (schema 120). */
declare(strict_types=1);

use ast\Node;

function name_of(mixed $node): string
{
    return $node instanceof Node && $node->kind === ast\AST_NAME ? ltrim($node->children['name'], '\\') : '';
}

/** Classify the immediate native-intent comment. A missing inline hint can still have a precise PHPDoc. */
function inline_array_hints(string $source, string $file, array &$sites): void
{
    $tokens = array_values(array_filter(PhpToken::tokenize($source), static fn(PhpToken $t): bool => $t->id !== T_WHITESPACE));
    foreach ($tokens as $i => $token) {
        if ($token->id !== T_ARRAY) continue;
        $j = $i + 1;
        if (($tokens[$j]->text ?? '') === '(') continue;
        if (($tokens[$j]->text ?? '') === '&') ++$j;
        if (($tokens[$j]->id ?? 0) === T_VARIABLE) ++$j;
        $hint = ($tokens[$j]->id ?? 0) === T_DOC_COMMENT ? trim(substr($tokens[$j]->text, 3, -2)) : '';
        $kind = match (true) {
            str_starts_with($hint, 'list<') => 'list',
            str_starts_with($hint, 'array<') => 'map_or_array',
            str_contains($hint, '[]') => 'element_only',
            default => 'other_or_no_inline',
        };
        $sites['hint/' . $kind][] = "$file:$token->line";
        if (in_array($kind, ['list','map_or_array'], true) && preg_match('/\b(?:mixed|object)\b/', $hint)) $sites['hint/open_payload'][] = "$file:$token->line";
    }
}

function readonly_members(Node $n, array &$members, array &$parents): void
{
    if ($n->kind === ast\AST_CLASS && is_string($n->children['name'])) {
        $class = $n->children['name'];
        $parents[$class] = name_of($n->children['extends']);
        $members[$class] = [];
        foreach ($n->children['stmts']->children as $member) {
            if ($member->kind === ast\AST_PROP_GROUP && (($member->flags & ast\flags\MODIFIER_READONLY) || ($n->flags & ast\flags\CLASS_READONLY))) {
                foreach ($member->children['props']->children as $prop) $members[$class][$prop->children['name']] = true;
            }
        }
    }
    foreach ($n->children as $child) if ($child instanceof Node) readonly_members($child, $members, $parents);
}

function visit(Node $n, string $file, array &$sites, array $members, array $parents, array $readonly = [], string $method = ''): void
{
    $c = $n->children;
    $hit = static function (string $category) use (&$sites, $file, $n): void {
        $sites[$category][] = "$file:$n->lineno";
    };
    if ($n->kind === ast\AST_CLASS) {
        $readonly = [];
        for ($class = $c['name']; isset($members[$class]); $class = $parents[$class]) $readonly += $members[$class];
        if (($n->flags & ast\flags\CLASS_ENUM) && $c['implements'] !== null) $hit('enum_interface');
    }
    if ($n->kind === ast\AST_METHOD) $method = $c['name'];
    if ($n->kind === ast\AST_ASSIGN && $method !== '__construct') {
        $v = $c['var'];
        if ($v->kind === ast\AST_PROP && is_string($v->children['prop']) && isset($readonly[$v->children['prop']])
            && $v->children['expr'] instanceof Node && $v->children['expr']->kind === ast\AST_VAR
            && $v->children['expr']->children['name'] === 'this') $hit('late_readonly');
    }
    if ($n->kind === ast\AST_PARAM) {
        if ($c['type'] === null) $hit('inferred_param');
        if ($c['default'] instanceof Node && $c['default']->kind === ast\AST_NEW) $hit('new_default');
    }
    if ($n->kind === ast\AST_TYPE) {
        $category = match ($n->flags) {
            ast\flags\TYPE_ARRAY => 'array_types', ast\flags\TYPE_MIXED, ast\flags\TYPE_OBJECT => 'open_types',
            default => null,
        };
        if ($category !== null) $hit($category);
    }
    if ($n->kind === ast\AST_CALL) {
        $f = strtolower(name_of($c['expr']));
        if ($f !== '' && function_exists($f) && (new ReflectionFunction($f))->isInternal()) $hit('builtin/' . $f);
        $category = match (true) {
            $f === 'clone' => 'clone',
            $f === 'spl_object_id' => 'identity',
            in_array($f, ['serialize','unserialize'], true) => 'serialization',
            in_array($f, ['get_object_vars','property_exists','json_encode','json_decode'], true) => 'wire',
            str_starts_with($f, 'preg_') => 'regex',
            str_starts_with($f, 'proc_'), str_starts_with($f, 'stream_socket_'), in_array($f, ['flock','stream_select','stream_set_blocking','stream_set_timeout'], true) => 'host',
            in_array($f, ['fopen','fclose','file_get_contents','file_put_contents','fread','fwrite','rename','unlink','symlink','readlink','realpath','stat','fstat','glob','scandir','mkdir','rmdir'], true) => 'filesystem',
            in_array($f, ['array_replace','array_merge','array_diff_key','array_intersect_key','array_flip','array_column','array_combine','array_unique'], true) => 'key_ops',
            in_array($f, ['array_filter','array_reduce','array_map','array_all','array_any','usort','uasort','uksort'], true) => 'higher_order',
            $f === 'gc_collect_cycles' => 'gc',
            default => null,
        };
        if ($category !== null) $hit($category);
    }
    if ($n->kind === ast\AST_NEW && in_array(strtolower(name_of($c['class'])), ['weakmap','splobjectstorage','arrayobject'], true)) $hit('identity_stores');
    if ($n->kind === ast\AST_STATIC_CALL && strtolower(name_of($c['class'])) === 'weakreference' && $c['method'] === 'create') $hit('weak_ref');
    if ($n->kind === ast\AST_ASSIGN && $c['expr'] instanceof Node && $c['expr']->kind === ast\AST_VAR && $c['var']->kind === ast\AST_VAR) $hit('copy_review');
    if ($n->kind === ast\AST_ARRAY && array_any($c,static fn($e) => $e instanceof Node && $e->kind === ast\AST_ARRAY_ELEM && is_string($e->children['key']))) $hit('record_literals');
    if ($n->kind === ast\AST_ARRAY && $c === []) $hit('empty_literal');
    if ($n->kind === ast\AST_UNPACK) $hit('unpack');
    if ($n->kind === ast\AST_RETURN && $c['expr'] instanceof Node && $c['expr']->kind === ast\AST_CLOSURE) {
        foreach ($c['expr']->children['uses']?->children ?? [] as $use) {
            if ($use->flags & ast\flags\CLOSURE_USE_REF) {
                $hit('returned_borrow');
                break;
            }
        }
    }
    if ($n->kind === ast\AST_INCLUDE_OR_EVAL && $c['expr'] instanceof Node && $c['expr']->kind === ast\AST_VAR) $hit('runtime_load');
    if ($n->kind === ast\AST_FOREACH && $c['value']->kind === ast\AST_REF) $hit('foreach_ref');
    if ($n->kind === ast\AST_UNARY_OP && $n->flags === ast\flags\UNARY_SILENCE) $hit('suppression');
    if ($n->kind === ast\AST_CATCH && count($c['class']->children) > 1) $hit('multicatch');
    if ($n->kind === ast\AST_FOREACH && $c['value']->kind === ast\AST_ARRAY) $hit('foreach_tuple');
    if ($n->kind === ast\AST_CLOSURE_VAR && $n->flags & ast\flags\CLOSURE_USE_REF) $hit('capture_ref');
    if ($n->kind === ast\AST_PARAM && $n->flags & ast\flags\PARAM_REF) $hit('param_ref');
    if ($n->kind === ast\AST_BINARY_OP && $n->flags === ast\flags\BINARY_ADD
        && array_any($c, static fn($v) => $v instanceof Node && $v->kind === ast\AST_ARRAY)) $hit('literal_union');
    if ($n->kind === ast\AST_ARRAY_ELEM && $n->flags & ast\flags\ARRAY_ELEM_REF) $hit('entry_ref');
    if (in_array($n->kind,[ast\AST_METHOD_CALL,ast\AST_STATIC_CALL,ast\AST_NULLSAFE_METHOD_CALL],true) && $c['method'] instanceof Node) $hit('computed_dispatch');
    if (in_array($n->kind,[ast\AST_PROP,ast\AST_NULLSAFE_PROP],true) && $c['prop'] instanceof Node) $hit('computed_property');
    if ($n->kind === ast\AST_PARAM && ($n->flags & (ast\flags\MODIFIER_PUBLIC|ast\flags\MODIFIER_PRIVATE|ast\flags\MODIFIER_PROTECTED))) $hit('promoted');
    $category = match ($n->kind) {
        ast\AST_TYPE_UNION, ast\AST_TYPE_INTERSECTION => 'type_alternatives',
        ast\AST_YIELD_FROM => 'delegate', ast\AST_YIELD => 'yield',
        ast\AST_STATIC => 'static_local', ast\AST_CLONE => 'clone',
        ast\AST_CLOSURE, ast\AST_ARROW_FUNC => 'closures',
        ast\AST_INCLUDE_OR_EVAL => 'load', ast\AST_ASSIGN_REF => 'assign_ref',
        default => null,
    };
    if ($category !== null) $hit($category);
    foreach ($c as $v) if ($v instanceof Node) visit($v, $file, $sites, $members, $parents, $readonly, $method);
}

/** Describe source spelling without confusing an intersection with a stored alternative. */
function declared_type(Node $node): string
{
    if ($node->kind === ast\AST_NAME) return $node->children['name'];
    if ($node->kind === ast\AST_TYPE) {
        return match ($node->flags) {
            ast\flags\TYPE_LONG => 'int', ast\flags\TYPE_DOUBLE => 'float',
            ast\flags\TYPE_BOOL => 'bool', ast\flags\TYPE_NULL => 'null',
            ast\flags\TYPE_STRING => 'string', ast\flags\TYPE_ARRAY => 'array',
            ast\flags\TYPE_FALSE => 'false', default => throw new UnexpectedValueException("Unhandled scalar type flag $node->flags"),
        };
    }
    $intersection = $node->kind === ast\AST_TYPE_INTERSECTION;
    $parts = array_map('declared_type', $node->children);
    return $intersection ? '(' . implode('&', $parts) . ')' : implode('|', $parts);
}

function union_sites(Node $node, string $path, string $context = ''): void
{
    if ($node->kind === ast\AST_CLASS) $context = $node->children['name'] ?? 'anonymous';
    if ($node->kind === ast\AST_METHOD) $context .= '::' . $node->children['name'];
    foreach ($node->children as $field => $child) {
        if (!($child instanceof Node)) continue;
        if ($child->kind === ast\AST_TYPE_UNION) {
            $role = match ($node->kind) {
                ast\AST_PROP_GROUP => 'property',
                ast\AST_PARAM => ($node->flags & (ast\flags\MODIFIER_PUBLIC | ast\flags\MODIFIER_PRIVATE | ast\flags\MODIFIER_PROTECTED)) ? 'promoted parameter' : 'parameter',
                default => $field,
            };
            echo "$path:$child->lineno\t$context\t$role\t", declared_type($child), "\n";
        } else union_sites($child, $path, $context);
    }
}

if (!is_file('compiler/boot.php')) throw new RuntimeException('Run the audit from the repository root.');
$tracked = shell_exec('git ls-files -z -- compiler');
if ($tracked === null || $tracked === '') throw new RuntimeException('No tracked compiler sources were found.');
$paths = explode("\0", rtrim($tracked, "\0"));
$sites = [];
$files = $lines = 0;
$members = $parents = $trees = [];
foreach ($paths as $path) {
    if (!str_ends_with($path, '.php') || preg_match('~^compiler/(?:tests/|tools/|examples/|generated/|05_backend/llvm[^/]*/)~', $path)) continue;
    $source = file_get_contents($path);
    inline_array_hints($source, $path, $sites);
    $trees[$path] = ast\parse_code($source, 120, $path);
    readonly_members($trees[$path], $members, $parents);
    $lines += substr_count($source, "\n");
    ++$files;
}
if (in_array('--union-sites', $argv, true)) {
    foreach ($trees as $path => $tree) union_sites($tree, $path);
    exit;
}
foreach ($trees as $path => $tree) visit($tree, $path, $sites, $members, $parents);
ksort($sites);
if (in_array('--sites', $argv, true)) {
    foreach ($sites as $category => $matches) foreach ($matches as $location) echo "$category\t$location\n";
} else {
    echo "$files files, $lines lines\n";
    foreach ($sites as $category => $matches) if (!str_starts_with($category, 'builtin/')) echo "$category\t", count($matches), "\t", $matches[0], "\n";
}
