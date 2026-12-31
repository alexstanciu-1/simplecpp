<?php
declare(strict_types=1);
namespace Scpp\Api;

/** Project the target's inline transport from the validated ordinary conversion and type plans. */
function inlineBoxProfile(array $profile, array $definitions, array $conversions, array $kinds, bool $ownedText = false): array {
    fields((object)$profile, ['version', 'geometry', 'tags', 'families', 'extraction']);
    requireThat($profile['version'] === 1 && $profile['geometry'] === ['size' => 24, 'alignment' => 8],
        'Unqualified inline box geometry');
    $tags = $profile['tags'];
    requireThat(array_keys($tags) === ['null_t', 'bool_t', 'int64', 'float64']
        && $tags['null_t'] === 0 && count(array_unique($tags)) === count($tags)
        && array_all($tags, static fn($tag): bool => is_int($tag) && $tag >= 0 && $tag <= 255),
        'Unqualified inline box tag domain');
    $domain = 0;
    $kindBits = array_flip(array_keys($kinds));
    foreach (array_keys($tags) as $identity) {
        $kind = $definitions[$identity]['strategy'] ?? null;
        requireThat(is_string($kind) && isset($kindBits[$kind]) && $kinds[$kind] === 'scalar', "Inactive boxed scalar kind $identity");
        $domain |= 1 << $kindBits[$kind];
    }
    $families = $profile['families'];
    requireThat(array_keys($families) === ['mixed', 'dynamic'], 'Unqualified inline box families');
    foreach ($families as $name => $policy) {
        $row = (object)$policy;
        fields($row, ['echo', 'interpolation', 'copy', 'null_write', 'move', 'null_static', 'empty_object', 'access_contracts']);
        validateBoxStorage($name, $row);
        boolean(at($row, 'null_static'));
        boolean(at($row, 'empty_object'));
        requireThat(in_array(at($row, 'move'), ['none', 'scalar', 'packed'], true), "Unqualified inline box transfer for $name");
        requireThat(!array_diff(names(at($row, 'access_contracts')), ['literal_key_interpolation', 'named_key_access']),
            "Unqualified inline box access for $name");
        foreach (['echo', 'interpolation'] as $output) {
            requireThat(!array_diff(names(at($row, $output)), ['php']), "Unqualified inline box output policy for $name");
        }
    }
    $extraction = $profile['extraction'];
    requireThat($extraction === ['explicit_cast' => ['int64', 'string']], 'Unqualified inline box extraction contexts');
    $casts = ['int64' => 'identity'];
    $text = [];
    foreach ($conversions as $row) {
        if (!isset($tags[$row['from']]) || !in_array('explicit_cast', $row['contexts'], true)) continue;
        if ($row['to'] === 'int64') $casts[$row['from']] = $row['operation'];
        if ($row['to'] === 'string' && $row['operation'] === 'format_text') $text[$row['from']] = true;
    }
    requireThat($casts === ['int64' => 'identity', 'bool_t' => 'boolean_integer', 'float64' => 'floating_integer']
        && array_diff_key($tags, $text) === [], 'Missing qualified inline box scalar conversion action');
    if ($ownedText) {
        requireThat(($definitions['string']['strategy'] ?? null) === 'string' && ($kinds['string'] ?? null) === 'scalar'
            && !in_array(5, $tags, true), 'Unqualified owned box text descriptor');
        $profile['owned_text'] = true;
        $profile['tags']['string'] = 5;
        $domain |= 1 << $kindBits['string'];
        $text['string'] = true;
    }
    return $profile + ['domain' => $domain, 'casts' => $casts, 'text' => $text];
}

/** Project native scalar comparison to preparation masks and physical case labels. */
function inlineBoxComparison(string $operator, array $tags, array $definitions, array $promotions, array $binary, array $kinds): array {
    $boxed = [];
    foreach ($tags as $identity => $_) $boxed[$identity] = $definitions[$identity]['strategy'];
    $bits = array_flip(array_keys($kinds));
    $rows = $cases = [];
    foreach ($tags as $left => $a) foreach ($tags as $right => $b) {
        $decision = boxedScalarPair($operator, $left, $right, $promotions, $binary, $boxed);
        if ($decision === null) continue;
        $leftBit = 1 << $bits[$boxed[$left]];
        $rightBit = 1 << $bits[$boxed[$right]];
        $rows[$leftBit] = ($rows[$leftBit] ?? 0) | $rightBit;
        if (isset($decision['constant'])) {
            $action = $decision['constant'] ? 'equal' : 'different';
        } else {
            requireThat(!isset($decision['flavors']) && $decision['result'] === 'bool_t',
                'Unqualified inline box comparison result');
            $action = $boxed[$decision['execution']];
            requireThat(in_array($action, ['boolean', 'integer', 'floating', 'string'], true)
                && $decision['lowering'] === ($action === 'string' ? 'runtime_compare' : 'native'),
                'Unqualified inline box comparison execution');
        }
        // Each stored tag has an eight-bit domain, including table tags not present here.
        $cases[($a << 8) | $b] = $action === 'boolean' || $action === 'integer' ? 'word' : $action;
    }
    return ['rows' => $rows, 'cases' => $cases];
}

/** Project the native scalar arithmetic pairs onto reachable inline payload kinds. */
function inlineBoxArithmetic(array $tags, array $definitions, array $promotions, array $binary, array $kinds): array {
    $scalar = [];
    foreach ($tags as $identity => $_) $scalar[$identity] = $definitions[$identity]['strategy'];
    $bits = array_flip(array_keys($kinds));
    $table = [];
    foreach (['add', 'subtract', 'multiply', 'divide', 'remainder', 'power', 'concatenate'] as $operator) {
        foreach ($scalar as $left => $leftKind) foreach ($scalar as $right => $rightKind) {
            $pair = boxedScalarPair($operator, $left, $right, $promotions, $binary, $scalar);
            if ($pair === null) continue;
            $result = $scalar[$pair['result']];
            if (in_array($operator, ['remainder', 'power'], true) && $result !== 'integer') continue;
            requireThat(in_array($result, ['integer', 'floating', 'string'], true), 'Unqualified inline boxed arithmetic result');
            $leftBit = 1 << $bits[$leftKind];
            foreach ($pair['flavors'] ?? ['php', 'cpp', 'js'] as $flavor) {
                $rows = &$table[$operator][$flavor][1 << $bits[$result]];
                $rows[$leftBit] = ($rows[$leftBit] ?? 0) | 1 << $bits[$rightKind];
                unset($rows);
            }
        }
    }
    return $table;
}

/** Register the canonical identities only in a catalog that selected the inline scalar profile. */
function renderInlineBoxTypes(array $families, array &$cases, bool $tables = false, bool $ownedText = false, bool $cardinality = false, bool $sourceKeys = false): string {
    $code = "<?php\ndeclare(strict_types=1);\nnamespace scpp\\compiler;\n";
    foreach ($families as $name => $policy) {
        $cases[] = "\t\t\t'$name' => type_{$name}::instance(),";
        $interfaces = $tables ? ' implements default_reset_type, iterable_type' : '';
        if ($ownedText) $interfaces .= ', runtime_kind_type';
        if ($cardinality) $interfaces .= ', counted_collection_type';
        if ($sourceKeys) $interfaces .= compilerAccessInterfaces((object)[], runtimeKind: true, familyContracts: $policy['access_contracts']);
        $traversal = $tables ? compilerTraversalMethods([
            'mode' => 'borrow_live_wrapper_physical', 'visibility' => 'compiler_internal',
            'limit_method' => 'iteration_limit', 'next_method' => 'iteration_next',
        ], 'self::instance()', 'type_mixed::instance()', true) : '';
        $code .= <<<PHP_CODE

/** Canonical $name family in the inline scalar profile. */
final class type_$name extends inline_box_type_definition$interfaces
{
$traversal
	private static ?self \$instance = null;

	public static function instance(): self
	{
		return self::\$instance ??= new self('$name');
	}
}

PHP_CODE;
    }
    return $code;
}
