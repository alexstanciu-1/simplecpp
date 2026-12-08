<?php
declare(strict_types=1);

// Emit every named source declaration slot. Use PHP's AST to handle promoted properties,
// grouped constants and multiline signatures. Keep namespaces in the join key.
require __DIR__ . '/inventory.php';

function spelling(?ast\Node $type): string
{
    if ($type === null) return '';
    if ($type->kind === ast\AST_NULLABLE_TYPE) return '?' . spelling($type->children['type']);
    if ($type->kind === ast\AST_TYPE_UNION || $type->kind === ast\AST_TYPE_INTERSECTION) {
        return implode($type->kind === ast\AST_TYPE_UNION ? '|' : '&', array_map('spelling', $type->children));
    }
    if ($type->kind === ast\AST_NAME) {
        $name = $type->children['name'];
        while (preg_match('/NativeGeneric_([a-f0-9]+)/', $name)) {
            $name = preg_replace_callback('/NativeGeneric_([a-f0-9]+)/', static fn($m) => hex2bin($m[1]), $name);
        }
        return ($type->flags === ast\flags\NAME_FQ ? '\\' : '') . str_replace('Readonly_', 'const ', $name);
    }
    if ($type->kind !== ast\AST_TYPE) throw new LogicException(ast\get_kind_name($type->kind));
    return match ($type->flags) {
        ast\flags\TYPE_LONG => 'int', ast\flags\TYPE_DOUBLE => 'float',
        default => strtolower(substr(array_search($type->flags, array_filter(get_defined_constants(true)['ast'],
            static fn($k) => str_starts_with($k, 'ast\\flags\\TYPE_'), ARRAY_FILTER_USE_KEY), true), 15)),
    };
}

function slot_hint(array $lines, int $line, string $pattern, ?string $doc, string $tag): string
{
    if (preg_match('~' . $pattern . '\s*/\*\*\s*([^*\n]+?)\s*\*/~', $lines[$line - 1] ?? '', $m)) return trim($m[1]);
    return preg_match('~@' . $tag . '~', $doc ?? '', $m) ? trim($m[1]) : '';
}

function extract_sites(ast\Node $list, string $ns, string $owner, array $lines, array &$out, array &$nominals): void
{
    $put = static function(string $id, string $kind, string $type, int $line, string $hint = '', string $mode = '', string $doc = '') use (&$out): void {
        $key = "$kind $id";
        if (isset($out[$key])) throw new LogicException("Duplicate site $key");
        $out[$key] = [$type, $line, $hint, $mode, $doc];
    };
    foreach ($list->children as $n) {
        if (!$n instanceof ast\Node) continue;
        $c = $n->children;
        if ($n->kind === ast\AST_NAMESPACE) {
            $ns = $c['name'] ?? '';
            if ($c['stmts']) extract_sites($c['stmts'], $ns, '', $lines, $out, $nominals);
        } elseif ($n->kind === ast\AST_CLASS) {
            $nominals[] = $c['name'];
            extract_sites($c['stmts'], $ns, ltrim($ns.'\\'.$c['name'], '\\'), $lines, $out, $nominals);
        } elseif (in_array($n->kind, [ast\AST_FUNC_DECL, ast\AST_METHOD], true)) {
            $fn = $owner ? "$owner::".$c['name'] : ltrim($ns.'\\'.$c['name'], '\\');
            $line = $c['returnType']->lineno ?? $n->lineno;
            $hint = slot_hint($lines, $line, '\)\s*:\s*[?\\\\\w|&()]+', $c['docComment'], 'return\s+(\S+)');
            $put($fn, 'return', spelling($c['returnType']), $line, $hint, ($n->flags & ast\flags\FUNC_RETURNS_REF) ? '&' : '');
            foreach ($c['params']->children as $p) {
                $name = $p->children['name'];
                $hint = slot_hint($lines, $p->lineno, '\$'.$name.'\b', $c['docComment'], 'param\s+([^@\n*]+?)\s+&?\$'.$name.'\b');
                $type = spelling($p->children['type']);
                if ($type === '' && str_contains($lines[$p->lineno-1] ?? '', 'set:$'.$name)) $type = 'set:';
                $put("$fn(\$$name)", 'parameter', $type, $p->lineno, $hint, (($p->flags & ast\flags\PARAM_REF) ? '&' : '').(($p->flags & ast\flags\PARAM_VARIADIC) ? '...' : ''));
                if ($p->flags & (ast\flags\MODIFIER_PUBLIC | ast\flags\MODIFIER_PRIVATE | ast\flags\MODIFIER_PROTECTED)) {
                    $put("$owner::\$$name", 'field', $type, $p->lineno, $hint);
                }
            }
        } elseif ($n->kind === ast\AST_PROP_GROUP) {
            foreach ($c['props']->children as $p) {
                $name = $p->children['name'];
                $hint = slot_hint($lines, $p->lineno, '\$'.$name.'\b', $p->children['docComment'], 'var\s+(\S+)');
                $put("$owner::\$$name", 'field', spelling($c['type']), $p->lineno, $hint, '', preg_replace('/\s+/', ' ', $p->children['docComment'] ?? ''));
            }
        } elseif (in_array($n->kind, [ast\AST_CLASS_CONST_GROUP, ast\AST_CONST_DECL], true)) {
            foreach ($c['const']->children ?? $c as $p) {
                $name = $p->children['name'];
                $type = spelling($c['type'] ?? null);
                if ($type === '') $type = match (get_debug_type($p->children['value'])) {
                    'int', 'float', 'string', 'bool' => get_debug_type($p->children['value']), default => 'inferred',
                };
                $put(($owner ? "$owner::" : ($ns ? "$ns\\" : '')).$name, 'constant', $type, $p->lineno,
                    slot_hint($lines, $p->lineno, '\b'.$name.'\b', $p->children['docComment'], 'var\s+(\S+)'));
            }
        } elseif ($n->kind === ast\AST_ENUM_CASE) {
            $put("$owner::".$c['name'], 'enum case', $owner, $n->lineno);
        }
    }
}

$result = [];
foreach (['php'=>'compiler', 'phs'=>'compiler-scpp'] as $ext=>$root) {
    $files = sources($root, $ext);
    ksort($files);
    foreach ($files as $path=>$file) {
        $src = file_get_contents($file);
        if (!str_starts_with($src, '<?php')) $src = '<?php '.$src;
        $ast = ast\parse_code($ext === 'php' ? $src : skeleton($src), 120, $file);
        $sites = $nominals = [];
        extract_sites($ast, '', '', explode("\n", $src), $sites, $nominals);
        $result['nominals'][$ext][$path] = $nominals;
        $result[$ext][$path] = $sites;
    }
}
echo json_encode($result, JSON_THROW_ON_ERROR);
