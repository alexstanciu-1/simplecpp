<?php
declare(strict_types=1);
namespace Scpp\Api;
require_once __DIR__ . '/compiler_families.php';
require_once __DIR__ . '/compiler_plans.php';
require_once __DIR__ . '/submodules.php';

/** The public family must agree with the storage protocol of its native implementation. */
function validateBoxStorage(string $family, object $policy): void {
    $qualified = ['mixed' => ['cow', 'bootstrap'], 'dynamic' => ['shared_container_identity', 'reject']];
    requireThat(isset($qualified[$family]) && [at($policy, 'copy'), at($policy, 'null_write')] === $qualified[$family],
        "Unqualified box storage for $family");
}

/** Project the existing scalar plans onto the published box tags and the supported boxed operator groups. */
function boxedScalarPlan(object $metadata, array $facts, array $providers, array $formatters): array {
    $metadata = compilerProviderMetadata($metadata, $providers);
    $types = registry($metadata, $facts);
    $defs = compilerTypePlan($metadata, $facts, $types, $providers);
    $metadata = clone $metadata;
    $compiler = $metadata->compiler = compilerFamilyPlan($metadata, $defs, $types);
    $conversions = compilerConversionPlan($metadata, $defs, $types, $facts, $formatters);
    $strings = names($metadata->string->operations);
    $binary = compilerBinaryPlan($compiler, $defs, compilerComparisonPlan($compiler, $defs, $strings), $types, $strings);
    $promotions = compilerPromotionPlan($compiler, $conversions, $defs, $binary);
    $kinds = [];
    foreach (names($metadata->boxed->scalar_kinds) as $id) {
        requireThat(isset($defs[$id]), 'Inactive boxed scalar kind');
        $tag = $defs[$id]['strategy'];
        requireThat(!in_array($tag, $kinds, true), 'Duplicate boxed scalar kind');
        $kinds[$id] = $tag;
    }
    requireThat(isset($kinds['int64']) && $kinds['int64'] === 'integer', 'Boxed integers require canonical int64');
    $cpp = [];
    foreach ($defs as $id => $def) {
        // The runtime ABI uses the canonical integer name regardless of compiler export spelling.
        $cpp[$id] = $def['strategy'] === 'integer' ? 'scpp::' . $id : $def['cpp'];
    }
    $headers = [];
    $casts = [];
    $widen = [];
    foreach ($conversions as $row) {
        if ($row['operation'] === 'integer_widen' && $row['to'] === 'int64') $widen[$row['from']] = $row['to'];
        if (!isset($kinds[$row['from']])) continue;
        $binding = $row['binding'];
        if ($binding !== null) $headers[$binding['header']] = true;
        $casts[$row['to']][$row['from']] = ['contexts' => $row['contexts'], 'function' => $binding['symbol'] ?? null];
    }
    $integerOnly = names(at($metadata->boxed, 'integer_only_operators'));
    requireThat(array_diff($integerOnly, ['remainder', 'power']) === [], 'Unsupported boxed integer restriction');
    $pairs = [];
    foreach (['add', 'subtract', 'multiply', 'divide', 'remainder', 'power', 'bit_and', 'bit_or', 'bit_xor', 'shift_left', 'shift_right', 'concatenate', 'equal', 'less', 'less_equal', 'greater', 'greater_equal'] as $op) {
        foreach ($defs as $l => $_) foreach ($defs as $r => $_right) {
            if ($op === 'equal' && !isset($kinds[$l], $kinds[$r])) continue;
            $decision = boxedScalarPair($op, $l, $r, $promotions, $binary, $kinds);
            if ($decision === null) continue;
            if (isset($decision['constant'])) {
                $pairs[$op][$l][$r] = $decision;
                continue;
            }
            $execution = $decision['execution'];
            // Boxed arithmetic still publishes only integer remainder and power.
            if (in_array($op, $integerOnly, true) && $defs[$execution]['strategy'] !== 'integer') continue;
            requireThat(in_array($decision['lowering'], ['native', 'runtime_compare', 'runtime_concat',
                'zero_checked_divide', 'zero_checked_remainder', 'checked_shift', 'checked_power'], true), 'Unsupported boxed scalar execution strategy');
            if (isset($decision['binding']['header'])) $headers[$decision['binding']['header']] = true;
            $pairs[$op][$l][$r] = ['execution' => $execution, 'compound' => $decision['compound'] ?? ($compiler->arithmetic->$execution->compound ?? false)] + $decision;
        }
    }
    $updates = compilerUpdatePlan($compiler, $defs);
    $classes = array_map(static fn(array $definition): string => $definition['class'], array_intersect_key($defs, $kinds + $casts));
    return compact('kinds', 'cpp', 'casts', 'pairs', 'updates', 'widen', 'classes') + ['headers' => array_keys($headers)];
}


/** Use the scalar plan for a reached boxed pair, including the boxed null equality rule. */
function boxedScalarPair(string $op, string $left, string $right, array $promotions, array $binary, array $kinds): ?array {
    if ($op === 'equal' && ($kinds[$left] === 'null' || $kinds[$right] === 'null')) {
        return ['constant' => $left === $right, 'compound' => false];
    }
    $execution = $left === $right ? $left : null;
    foreach ($promotions[$left] ?? [] as $row) {
        if ($row['right'] === $right && in_array($op, $row['operators'], true)) $execution = $row['execution'];
    }
    if (in_array($right, $binary[$left][$op]['counts'] ?? [], true)) $execution = $left;
    if ($execution === null) return null;
    $decision = $binary[$execution][$op] ?? null;
    return $decision !== null && isset($kinds[$decision['result']]) ? ['execution' => $execution] + $decision : null;
}

/** Flavor masks are a generated ABI detail; source admission continues to use the normal flavor enum. */
function boxedFlavorMask(array $flavors): int {
    $mask = 0;
    foreach ($flavors as $flavor) $mask |= ['php' => 1, 'cpp' => 2, 'js' => 4][$flavor];
    return $mask;
}

/** Generate a total runtime kind guard; every rejected kind exits before the receiving assignment. */
function boxedSwitch(string $operand, array $branches): string {
    $body = "switch ($operand.kind()) {\n";
    foreach ($branches as $tag => $code) $body .= "case boxed_kind::$tag: $code\n";
    return $body . "default: throw std::runtime_error(\"boxed_scalar_kind\");\n}";
}

function boxedPayload(string $operand, string $tag): string {
    return $tag === 'null' ? 'nullptr' : "$operand.get_$tag()";
}

/** One signature decision drives runtime declarations/definitions and compiler admission/lowering. */
function boxedBinaryBindings(array $plan, string $family): array {
    $bindings = [];
    $operands = array_keys($plan['cpp']);
    $operands[] = $family;
    foreach ($plan['pairs'] as $op => $rows) {
        foreach ($operands as $left) foreach ($operands as $right) {
            if ($left !== $family && $right !== $family) continue;
            if ($op === 'equal' && ($left !== $family || $right !== $family)) continue;
            $lhs = $plan['widen'][$left] ?? $left;
            $rhs = $plan['widen'][$right] ?? $right;
            $canonical = $left === $lhs && $right === $rhs;
            $output = match ($op) {
                'equal', 'less', 'less_equal', 'greater', 'greater_equal' => 'bool',
                'bit_and', 'bit_or', 'bit_xor', 'shift_left', 'shift_right' => $canonical ? 'int64' : $family,
                'concatenate' => 'string',
                default => $family,
            };
            $ls = $left === $family ? $plan['kinds'] : [$left => null];
            $rs = $right === $family ? $plan['kinds'] : [$right => null];
            if (!$canonical) {
                // Forward only when all observed payloads (including missing cases) use the same scalar plan.
                $present = false;
                $compatible = true;
                foreach ($plan['kinds'] as $id => $_) {
                    $decision = $left === $family ? ($rows[$id][$right] ?? null) : ($rows[$left][$id] ?? null);
                    $normalized = $left === $family ? ($rows[$id][$rhs] ?? null) : ($rows[$lhs][$id] ?? null);
                    if ($decision !== null) $present = true;
                    if ($decision !== $normalized) $compatible = false;
                }
                if (!$present) continue;
                requireThat($compatible, "Boxed $op peer has different checked execution after widening");
                $a = $left === $lhs ? 'a' : "static_cast<$lhs>(a)";
                $b = $right === $rhs ? 'b' : "static_cast<$rhs>(b)";
                $bindings[] = ['op' => $op, 'left' => $left, 'right' => $right, 'canonical' => false,
                    'name' => "boxed_{$op}_{$left}_$right", 'result' => $output,
                    'body' => "return boxed_{$op}_{$lhs}_$rhs($a, $b, flavor_mask);"];
                continue;
            }
            $outer = [];
            foreach ($ls as $l => $ltag) {
                $inner = [];
                foreach ($rs as $r => $rtag) {
                    if (!isset($rows[$l][$r])) continue;
                    $decision = $rows[$l][$r];
                    if (isset($decision['constant'])) {
                        $inner[$rtag] = $decision['constant'] ? 'return true;' : 'return false;';
                        continue;
                    }
                    $execution = $decision['execution'];
                    $result = $decision['result'];
                    $spelling = $decision['spelling'] ?? '';
                    $a = $ltag === null ? 'a' : boxedPayload('a', $ltag);
                    $b = $rtag === null ? 'b' : boxedPayload('b', $rtag);
                    $cpp = $plan['cpp'][$execution];
                    if ($l !== $execution) $a = "static_cast<$cpp>($a)";
                    if ($r !== $execution && !isset($decision['counts'])) $b = "static_cast<$cpp>($b)";
                    $expr = isset($decision['binding']['symbol'])
                        ? $decision['binding']['symbol'] . "($a, $b)" : "($a $spelling $b)";
                    if ($output === $family) {
                        $expr = $family . '::from_' . $plan['kinds'][$result] . "($expr)";
                    } else {
                        requireThat($result === ($output === 'bool' ? 'bool_t' : $output), 'Inconsistent boxed scalar result');
                    }
                    $guard = isset($decision['flavors'])
                        ? 'if (!(flavor_mask & ' . boxedFlavorMask($decision['flavors']) . ')) throw std::runtime_error("boxed_scalar_kind"); ' : '';
                    $inner[$rtag ?? 'plain'] = $guard . "return $expr;";
                }
                if ($inner) $outer[$ltag ?? 'plain'] = $right === $family ? boxedSwitch('b', $inner) : $inner['plain'];
            }
            if (!$outer) continue;
            $bindings[] = ['op' => $op, 'left' => $left, 'right' => $right,
                'name' => "boxed_{$op}_{$left}_$right", 'result' => $output, 'canonical' => $canonical,
                'body' => $left === $family ? boxedSwitch('a', $outer) : $outer['plain']];
        }
    }
    return $bindings;
}

/** Internal unwind-compatible LLVM entry. Boxes replace a live output; strings construct a fresh one. */
function boxedBinaryEntry(array $row, string $family, string $callee): string {
    $params = ['void* out'];
    $args = [];
    foreach (['left', 'right'] as $side) {
        $type = $row[$side];
        $abi = match ($type) {
            $family, 'string' => 'const void*',
            'int64' => 'std::int64_t',
            'float64' => 'double',
        };
        $params[] = "$abi $side";
        $args[] = $abi === 'const void*' ? "*static_cast<const $type*>($side)" : $side;
    }
    $params[] = 'unsigned flavor_mask';
    $args[] = 'flavor_mask';
    $call = $callee . '(' . implode(', ', $args) . ')';
    // Bit 3 is the private inequality request. Invert only a successful comparison.
    if ($row['op'] === 'equal') $call = "($call != ((flavor_mask & 8u) != 0))";
    $store = match ($row['result']) {
        $family => "*static_cast<$family*>(out) = $call",
        'string' => "::new (out) string($call)",
        'bool', 'int64' => "*static_cast<std::int64_t*>(out) = $call",
    };
    return 'extern "C" void scpp_' . $row['name'] . '(' . implode(', ', $params) . ") {\n    $store;\n}\n";
}

function renderBoxedDispatch(array $plan, string $family): array {
    $api = '';
    $impl = '';
    $emit = static function (string $signature, string $body) use (&$api, &$impl): void {
        $api .= str_replace("unsigned flavor_mask)", "unsigned flavor_mask = 0)", $signature) . ";\n";
        $impl .= "$signature {\n$body\n}\n";
    };
    foreach ($plan['cpp'] as $id => $cpp) {
        foreach (['typed_destination', 'explicit_cast', 'assignment'] as $context) {
            $branches = [];
            foreach ($plan['kinds'] as $source => $tag) {
                $row = $plan['casts'][$id][$source] ?? null;
                $expr = boxedPayload('v', $tag);
                if ($id !== $source) {
                    if (!in_array($context, $row['contexts'] ?? [], true)) continue;
                    $expr = ($row['function'] ?? "static_cast<$cpp>") . "($expr)";
                }
                $branches[$tag] = "return $expr;";
            }
            if ($branches) $emit("$cpp boxed_{$family}_{$context}_$id(const $family& v)", boxedSwitch('v', $branches));
        }
    }
    foreach (boxedBinaryBindings($plan, $family) as $row) {
        $param = static function (string $id) use ($family, $plan): string {
            return $id === $family || $id === 'string' ? "const $id&" : $plan['cpp'][$id];
        };
        $inputs = '(' . $param($row['left']) . ' a, ' . $param($row['right']) . ' b, unsigned flavor_mask)';
        $callee = $row['name'];
        $result = $row['result'];
        if ($result === 'int64' || $result === 'string') {
            // The original boxed signature remains available for compounds and existing native callers.
            $callee .= '_value';
            $factory = $plan['kinds'][$result];
            $emit("$family {$row['name']}$inputs", "return $family::from_$factory($callee(a, b, flavor_mask));");
        }
        $emit("$result $callee$inputs", ($row['canonical'] ? "(void)flavor_mask;\n" : '') . $row['body']);
        if ($row['canonical']) $impl .= boxedBinaryEntry($row, $family, $callee);
    }
    foreach (['increment' => '++', 'decrement' => '--'] as $op => $spelling) {
        $branches = [];
        foreach ($plan['kinds'] as $id => $tag) {
            if (!in_array($op, $plan['updates'][$id] ?? [], true)) continue;
            $branches[$tag] = "{ auto value = " . boxedPayload('v', $tag) . "; $spelling value; return $family::from_$tag(value); }";
        }
        if ($branches) $emit("$family boxed_{$op}_$family(const $family& v)", boxedSwitch('v', $branches));
    }
    return [$api, $impl];
}

function compilerBoxedDefinitions(array $runtime, array &$cases, object $provider): string {
    $plan = $runtime['boxed_dispatch'];
    $code = "<?php\ndeclare(strict_types=1);\nnamespace scpp\\compiler;\n// Generated from boxed kinds and validated scalar plans.\n";
    // One compatibility table for both providers. Keep source-specific rows separate.
    $bits = array_flip(array_keys(valueKinds()));
    $groups = [];
    foreach ($plan['pairs'] as $op => $lefts) foreach ($lefts as $l => $rights) foreach ($rights as $r => $decision) {
        if (!isset($plan['kinds'][$l], $plan['kinds'][$r])) continue;
        $left = 1 << $bits[$plan['kinds'][$l]];
        $right = 1 << $bits[$plan['kinds'][$r]];
        $mask = isset($decision['flavors']) ? boxedFlavorMask($decision['flavors']) : 7;
        $result = 1 << $bits[isset($decision['constant']) ? 'boolean' : $plan['kinds'][$decision['result']]];
        $groups[$op][$mask][$result][$left] = ($groups[$op][$mask][$result][$left] ?? 0) | $right;
    }
    $code .= "\nfinal class boxed_operations\n{\n\tpublic const array PAIRS = [\n";
    foreach ($groups as $op => $masks) {
        $parts = [];
        foreach ($masks as $mask => $results) foreach ($results as $result => $rows) {
            $entries = [];
            foreach ($rows as $left => $right) $entries[] = "$left => $right";
            $parts[] = "[$mask, $result, [" . implode(', ', $entries) . "]]";
        }
        $code .= "\t\t'$op' => [" . implode(', ', $parts) . "],\n";
    }
    $code .= "\t];\n\n\t/** Only canonical definitions have a published box binding. */\n"
        . "\tpublic static function scalar_identity(type_definition \$type): ?string\n\t{\n\t\treturn match (\$type) {\n";
    foreach ($plan['classes'] as $id => $class) {
        $code .= "\t\t\ttype_{$class}::instance() => '$id',\n";
    }
    $code .= "\t\t\tdefault => null,\n\t\t};\n\t}\n}\n";
    foreach ($runtime['boxed']['families'] as $family) {
        $name = $family['name'];
        $peer = array_values(array_diff($provider->families, [$name]))[0];
        $access = compilerAccessInterfaces($provider, runtimeKind: true, familyContracts: listValue($provider->family_access_contracts->$name ?? []));
        $cases[] = "\t\t\t'$name' => type_$name::instance(),";
        $header = providerHeader($runtime['submodules'], typeExport($runtime['submodules'], $name)['provider']);
        $input = array_diff($plan['kinds'], ['integer']);
        $factories = '';
        foreach ($input as $source => $tag) {
            if ($tag === 'null') {
                $factory = "'((void)(' . \$value . '), scpp::$name{})'";
            } else {
                $argument = '$source->lower_cpp_exact_argument($syntax, value_conversion::identity, $value)';
                $factory = "'scpp::$name::from_$tag(' . $argument . ')'";
            }
            $factories .= "\t\t\t'$source' => $factory,\n";
        }
        $exportFactories = '';
        foreach (array_intersect_key($plan['kinds'], $runtime['structural_encoder'] ?? []) as $type => $tag) {
            $exportFactories .= "\t\t\t'$type' => 'scpp::$name::from_$tag',\n";
        }
        $destinations = '';
        foreach (['typed_destination', 'explicit_cast', 'assignment'] as $context) {
            $targets = array_keys($plan['kinds']);
            foreach ($plan['casts'] as $to => $rows) foreach ($rows as $row) {
                if (in_array($context, $row['contexts'], true)) $targets[] = $to;
            }
            $allowed = implode(', ', array_map(fn($id) => "'$id'", array_unique($targets)));
            $destinations .= "\t\t\tconversion_context::$context => match (boxed_operations::scalar_identity(\$target)) { $allowed => true, default => false },\n";
        }
        $updateCases = [];
        foreach ($plan['kinds'] as $id => $_) foreach ($plan['updates'][$id] ?? [] as $op) $updateCases[$op] = 'update_operator::' . $op;
        $compounds = [];
        foreach ($plan['pairs'] as $op => $lefts) foreach ($lefts as $l => $rights) foreach ($rights as $r => $decision) {
            if ($decision['compound'] && $plan['kinds'][$decision['result']] !== 'boolean' && isset($plan['kinds'][$l], $plan['kinds'][$r])) $compounds[$op] = 'binary_operator::' . $op;
        }
        $flavorCode = 'flavor::python => 0, ';
        foreach (['php', 'cpp', 'js'] as $flavor) $flavorCode .= "flavor::$flavor => " . boxedFlavorMask([$flavor]) . ', ';
        $code .= strtr(readFile(__DIR__ . '/../templates/boxed/compiler_boxed.php.tpl'), [
            '@scalar_crossing@' => $runtime['boxed']['scalar_conversions']
                ? "\tprotected function scalar_crossing_factory(boxed_type_definition \$source): ?string\n\t{\n"
                    . "\t\treturn \$source instanceof type_$peer ? 'scpp::$name::from_{$peer}_scalar' : null;\n\t}\n\n" : '',
            '@compounds@' => implode(', ', $compounds), '@updates@' => implode(', ', $updateCases), '@flavor_mask@' => $flavorCode,
            '@export_factory@' => $exportFactories === '' ? '' : "\tpublic function supports_record_export(): bool { return true; }\n\n\tprotected function export_factory(type_definition \$element): ?string\n\t{\n"
                . "\t\treturn match (boxed_operations::scalar_identity(\$element)) {\n" . $exportFactories . "\t\t\tdefault => null,\n\t\t};\n\t}\n\n",
            '@literal_methods@' => $runtime['boxed']['initialization'] === 'ordered_family_literals'
                ? readFile(__DIR__ . '/../templates/boxed/compiler_literal_input.php.tpl') : '',
            '@literal_interfaces@' => $runtime['boxed']['initialization'] === 'ordered_family_literals'
                ? ', sequence_initializer_type, keyed_initializer_type' : '',
            '@transfer@' => $runtime['boxed']['transfer_assignment'] ? ', private_value_transfer_type' : '',
            '@scalar_interpolation@' => in_array($name, $provider->scalar_interpolation ?? [], true) ? '$flavor === flavor::php' : 'false',
            '@null_bootstrap@' => $family['null_write'] === 'bootstrap' ? 'true' : 'false',
            '@output_label@' => $family['output_label'],
            '@reference_mutation@' => $family['copy'] === 'shared_container_identity' ? 'true' : 'false',
            '@static_default@' => in_array($name, $family['source_collection']['null_static_properties'], true) ? 'true' : 'false',
            '@field_admission@' => $family['source_collection']['instance_field_default'] === 'null' ? 'true' : 'false',
            '@append_method@' => strtr(readFile(__DIR__ . '/../templates/collections/compiler_append.php.tpl'), ['@append@' => $family['source_collection']['append_method']]),
            '@empty_method@' => $family['source_collection']['empty_method'],
            '@count_method@' => $family['source_collection']['count_method'],
            '@iteration@' => compilerTraversalMethods($family['traversal'], 'self::instance()', isset($runtime['submodules']['type_exports']['mixed']) ? 'type_mixed::instance()' : 'null', true),
            '@access@' => $access, '@name@' => $name, '@header@' => $header, '@factories@' => $factories,
            '@targets@' => $destinations, '@sources@' => implode(', ', array_map(fn($s) => "'$s'", array_keys($input))),
        ]);
    }
    return $code;
}
