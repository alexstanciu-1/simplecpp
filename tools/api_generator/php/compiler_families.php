<?php
declare(strict_types=1);
namespace Scpp\Api;

/** Only the constraint section grants names in a source where clause. */
function compilerCapabilityFlags(object $compiler): array {
    $metadata = at($compiler, 'capability_flags');
    fields($metadata, ['constraints', 'observations', 'implications']);
    $public = listValue(at($metadata, 'constraints'));
    $requirements = [];
    foreach ([...$public, ...listValue(at($metadata, 'observations'))] as $name) {
        requireThat(is_string($name) && preg_match('/^[A-Z][a-zA-Z]*$/D', $name) && !isset($requirements[$name]),
            'Invalid or duplicate generic capability');
        $requirements[$name] = [];
    }
    foreach (fields(at($metadata, 'implications'), array_keys($requirements)) as $name => $dependencies) {
        $requirements[$name] = names($dependencies, 'Duplicate generic implication');
    }
    [$flags, $implications] = compilerGenericPromises($requirements);
    return [array_slice($flags, 0, count($public), true), $flags, $implications];
}

/** Bind requested delivery to active scalar and carrier providers after checking the frame's physical limits. */
function compilerCooperativeDelivery(object $catalog, array $definitions, array $carriers, string $wordProvider, bool $enabled): array {
    $policy = at($catalog, 'cooperative-delivery-v1');
    $modes = ['direct', 'split_scalar'];
    fields($policy, $modes);
    $selected = [];
    foreach ($modes as $mode) {
        foreach (names(at($policy, $mode), 'Duplicate cooperative delivery') as $identity) {
            $split = $mode === 'split_scalar';
            if ($identity === 'void') {
                requireThat(!$split, 'Void has no split delivery');
                $class = 'void';
            } elseif (isset($definitions[$identity])) {
                $definition = $definitions[$identity];
                requireThat(!$split && ($identity === $wordProvider
                    || in_array($definition['strategy'], ['boolean', 'floating', 'string'], true)),
                    "Unsupported cooperative scalar: $identity");
                $class = $definition['class'];
            } else {
                requireThat(preg_match('/^(nullable|result|result_or_false|result_or_bool)<([a-z][a-z0-9_]*)>$/D', $identity, $parts)
                    && isset($definitions[$parts[2]]), "Unknown cooperative delivery: $identity");
                $payload = $definitions[$parts[2]];
                $word = $parts[2] === $wordProvider;
                $text = $payload['strategy'] === 'string';
                $compatible = $split ? $word && $parts[1] !== 'result'
                    : ($parts[1] === 'result' && ($word || $text)) || ($parts[1] === 'nullable' && $text);
                requireThat($compatible, "Unsupported cooperative carrier: $identity");
                // A reduced target can omit the checked result service or the reserved text layout.
                if (!isset($carriers[$identity])) continue;
                $class = $carriers[$identity];
            }
            requireThat(!isset($selected[$class]), "Duplicate cooperative provider: $identity");
            $selected[$class] = $mode;
        }
    }
    return $enabled ? $selected : [];
}

/** Validate finite transport qualifications without granting type admission by spelling. */
function compilerCollectionTransport(object $catalog, array $definitions, array $types): array {
    $available = [];
    foreach ($definitions as $definition) foreach ($definition['aliases'] as $name) {
        $available[$name] = $definition;
    }
    $groups = at($catalog, 'collection-transport-v1');
    $schema = [
        'generator' => ['pinned_positions' => ['value'], 'pinned_entries' => ['value', 'key'], 'reads' => ['value']],
        'sparse_cursor' => ['common' => ['value', 'key'], 'source' => ['value', 'key']],
        'nullable_reserved' => ['positions' => ['value'], 'entries' => ['value', 'key']],
        'reset' => ['shared_value_keys' => ['key'], 'shared_key_values' => ['value'], 'weak_value_keys' => ['key'],
            'nested_shared_keys' => ['key', 'key'], 'callback_free_keys' => ['key'], 'nested_vector_elements' => ['value']],
        'result' => ['positions' => ['value'], 'entries' => ['value', 'key'], 'compound_keys' => ['key'],
            'nullable_text_keys' => ['key'], 'identity_values' => ['value'], 'nested_positions' => ['value'], 'nested_entries' => ['value']],
        'snapshot' => ['positions' => ['value'], 'entries' => ['value', 'key'], 'record_fields' => ['value', 'value'],
            'shared_result_keys' => ['key']],
        'callback' => ['positions' => ['value'], 'entries' => ['value', 'key'], 'writable_positions' => ['value'],
            'readonly_positions' => ['value'], 'readonly_entries' => ['value', 'key']],
        'dispatch' => ['ref_entries' => ['value', 'key'], 'ref_scalars' => ['value']],
        'transform' => ['record_fields' => ['value', 'value'], 'identity_values' => ['value'], 'shared_value_keys' => ['key']],
        'cooperative' => ['parameter_scalars' => ['value'], 'parameter_nullable' => ['value'], 'parameter_enums' => ['key'],
            'parameter_positions' => ['value'], 'parameter_entries' => ['value', 'key'],
            'positions' => ['value'], 'entries' => ['value', 'key']],
        'counter' => ['keys' => ['key']],
    ];
    fields($groups, array_keys($schema));
    $result = [];
    foreach ($schema as $operation => $roles) {
        $group = at($groups, $operation);
        fields($group, array_keys($roles));
        foreach ($roles as $role => $slots) {
            $rows = listValue(at($group, $role));
            $seen = $selected = [];
            foreach ($rows as $row) {
                $names = count($slots) === 1 ? [$row] : listValue($row);
                requireThat(count($names) === count($slots), "Invalid collection transport arity: $operation/$role");
                $classes = [];
                $active = true;
                foreach ($names as $i => $name) {
                    requireThat(is_string($name) && (isset($available[$name]) || isset($types[$name])),
                        "Unknown collection transport type: $operation/$role");
                    // Reduced publications omit optional integer providers. Validate the entire tuple even then.
                    if (!isset($available[$name])) {
                        $active = false;
                        $classes[] = $name;
                        continue;
                    }
                    $definition = $available[$name];
                    $classes[] = $definition['class'];
                    $strategy = $definition['strategy'];
                    // The scheduler has separate storage for a direct byte and a nullable signed halfword.
                    if ($operation === 'cooperative' && isset($types[$definition['class']])
                        && in_array($role, ['parameter_scalars', 'parameter_nullable', 'parameter_enums'], true)) {
                        $lane = $types[$definition['class']];
                        requireThat(($lane['signed'] && $lane['bits'] === 64)
                            || ($role === 'parameter_scalars' && !$lane['signed'] && $lane['bits'] === 8)
                            || ($role === 'parameter_nullable' && $lane['signed'] && $lane['bits'] === 16),
                            "Unsupported cooperative parameter lane: $role");
                    }
                    requireThat(in_array($strategy, ['integer', 'string'], true)
                        || ($strategy === 'transport' && isset($types[$definition['class']]))
                        || ($slots[$i] === 'value' && in_array($strategy, ['boolean', 'floating'], true)),
                        "Invalid collection transport {$slots[$i]}: $operation/$role");
                }
                $id = implode(',', $classes);
                requireThat(!isset($seen[$id]), "Duplicate collection transport: $operation/$role");
                $seen[$id] = true;
                if ($active) $selected[] = $row;
            }
            $result[$operation][$role] = $selected;
        }
    }
    return $result;
}

/** Resolve the compiler-owned role contracts once for source and installed providers. */
function compilerCollectionRoles(object $catalog, array $constraints, array $flags): array {
    $roles = $standard = [];
    $declarations = object(at($catalog, 'collection-roles-v1'));
    foreach ($declarations as $role => $contract) {
        requireThat(isset($flags[$role]) && !isset($constraints[$role]) && is_array($contract) && count($contract) === 2
            && !in_array($role, ['Countable', 'Iterable', 'KeyIterable', 'ElementAccess', 'WritableIteration'], true),
            "Invalid collection role: $role");
        [$arity, $methods] = $contract;
        // The first missing method determines the diagnostic, so keep declaration order.
        requireThat($methods instanceof \stdClass && in_array($arity, [1, 2], true), "Invalid collection role signature: $role");
        $methods = get_object_vars($methods);
        requireThat($methods !== [], "Empty collection role: $role");
        foreach ($methods as $method => $signature) {
            requireThat(recordIdentifier($method) && listValue($signature), "Invalid collection method: $method");
            foreach ($signature as $i => $slot) {
                requireThat((is_int($slot) && $slot >= 0 && $slot < $arity) || in_array($slot, ['bool', 'int'], true)
                    || ($i === 0 && $slot === 'void'), "Invalid collection method slot: $role::$method");
            }
        }
        $roles[$role] = [$arity, $methods];
    }
    $families = at($catalog, 'standard-collections-v1');
    fields($families, ['vector', 'hash']);
    // Preserve the installed SDK binding order independently of JSON object ordering.
    foreach (['vector', 'hash'] as $family) {
        $row = at($families, $family);
        fields($row, ['constraints', 'roles']);
        $binders = listValue(at($row, 'constraints'));
        $adoptions = at($row, 'roles');
        requireThat($adoptions instanceof \stdClass, "Invalid standard collection roles: $family");
        $required = get_object_vars($adoptions);
        $map = $family === 'hash';
        requireThat(count($binders) === ($map ? 2 : 1) && count($required) === 3
            && isset($required[$map ? 'Map' : 'List'], $required[$map ? 'IndexInsertable' : 'Appendable'],
                $required['IndexReplaceable'], $roles['IndexReplaceable'][1]['replace']), "Invalid standard collection: $family");
        foreach ($binders as $constraint) requireThat(is_string($constraint) && isset($constraints[$constraint]),
            "Invalid standard collection constraint: $family");
        foreach ($required as $role => $arguments) {
            requireThat(isset($roles[$role]) && count(listValue($arguments)) === $roles[$role][0],
                "Unknown or incomplete standard collection role: $family/$role");
            foreach ($arguments as $i => $slot) requireThat($slot === (isset($binders[$i]) ? $i : 'int'),
                "Invalid standard collection slot: $family/$role");
        }
        $standard[$family] = ['constraints' => $binders, 'roles' => $required];
    }
    return [$roles, $standard];
}

/** Generate the transitive closure once, including compiler-only observations. */
function compilerGenericPromises(array $requirements): array {
    requireThat(count($requirements) <= 32, 'Generic capability mask overflow');
    $bits = $pending = $resolved = [];
    foreach ($requirements as $name => $_) $bits[$name] = 1 << count($bits);
    $visit = function (string $name) use (&$visit, &$pending, &$resolved, $requirements, $bits): int {
        requireThat(isset($bits[$name]), "Unknown generic implication: $name");
        requireThat(!isset($pending[$name]), "Cyclic generic implication: $name");
        if (isset($resolved[$name])) return $resolved[$name];
        $pending[$name] = true;
        $mask = $bits[$name];
        foreach ($requirements[$name] as $dependency) $mask |= $visit($dependency);
        unset($pending[$name]);
        return $resolved[$name] = $mask;
    };
    $implied = [];
    foreach ($bits as $name => $bit) {
        $extra = $visit($name) ^ $bit;
        if ($extra) $implied[$bit] = $extra;
    }
    return [$bits, $implied];
}

/** Expand mixed numeric families before conversions derive their operator permissions. */
function compilerMixedNumericOperations(object $compiler, array $definitions): object {
    if (!isset($compiler->mixed_numeric_operators)) return $compiler;
    requireThat(!isset($compiler->promotions), 'Duplicate promotion policy owner');
    $group = $compiler->mixed_numeric_operators;
    fields($group, ['promotion', 'arithmetic', 'comparisons', 'compound_operators']);
    literals($group, ['promotion' => 'floating_operand']);
    $arithmetic = names(at($group, 'arithmetic'));
    $comparisons = names(at($group, 'comparisons'));
    $compounds = names(at($group, 'compound_operators'));
    requireThat(array_diff($arithmetic, ['add', 'subtract', 'multiply', 'divide', 'remainder']) === [], 'Unsupported mixed arithmetic operator');
    requireThat(array_diff($comparisons, COMPARISONS) === [], 'Unsupported mixed comparison operator');
    requireThat(array_diff($compounds, $arithmetic) === [], 'Compound requires an admitted mixed arithmetic operator');
    if (isset($compiler->division->float64->floor_remainder)) $arithmetic[] = 'floor_remainder';
    $compiler->promotions = [];
    foreach ($definitions as $integer => $i) foreach ($definitions as $floating => $f) {
        if ($i['strategy'] !== 'integer' || $f['strategy'] !== 'floating') continue;
        foreach ([$arithmetic, $comparisons] as $index => $operators) {
            if ($operators === []) continue;
            $result = $index === 0 ? $floating : at(at($compiler->comparisons, $floating), 'result');
            foreach ([[$integer, $floating], [$floating, $integer]] as [$left, $right]) {
                $row = (object)['left' => $left, 'right' => $right, 'operators' => $operators,
                    'execution_type' => $floating, 'result' => $result];
                if ($index === 0 && $left === $floating) $row->compound_operators = $compounds;
                $compiler->promotions[] = $row;
            }
        }
    }
    if (isset($compiler->division->float64->true_divide, $definitions['int64'], $definitions['float64'])) {
        foreach ([['int64', 'float64'], ['float64', 'int64']] as [$left, $right]) {
            $row = (object)['left' => $left, 'right' => $right, 'operators' => ['true_divide'],
                'execution_type' => 'float64', 'result' => 'float64'];
            $compiler->promotions[] = $row;
        }
    }
    unset($compiler->mixed_numeric_operators);
    return $compiler;
}

/** Expand family permission into concrete generation-time rows; no pair table is retained by the compiler. */
function compilerConversionFamilies(object $compiler, array $definitions, array $types): object {
    if (!isset($compiler->conversion_families)) return $compiler;
    requireThat(!isset($compiler->conversions), 'Duplicate conversion policy owner');
    $rules = object($compiler->conversion_families);
    foreach ($rules as $pair => $rule) {
        $families = explode(':', $pair);
        requireThat(count($families) === 2 && array_diff($families, ['integer', 'floating', 'boolean']) === [], 'Unsupported conversion family');
        fields($rule, ['operation', 'contexts']);
        textValue(at($rule, 'operation'));
        names(at($rule, 'contexts'));
    }
    $compiler->conversions = [];
    foreach ($definitions as $from => $source) foreach ($definitions as $to => $target) {
        if ($from === $to) continue;
        $rule = $rules[$source['strategy'] . ':' . $target['strategy']] ?? null;
        if ($rule === null) continue;
        $operation = textValue(at($rule, 'operation'));
        if ($operation === 'integer_range') {
            requireThat(isset($types[$from], $types[$to]), 'Integer range conversion needs integer representations');
            $operation = fits($types[$to], $types[$from]['signed'], digits($types[$from])) ? 'integer_widen' : 'checked_integer';
        }
        $row = (object)['from' => $from, 'to' => $to, 'contexts' => names(at($rule, 'contexts')),
            'operation' => $operation, 'promotion_operators' => []];
        if (isset($compiler->power) && $source['strategy'] === 'integer'
            && in_array($to, ['int64', 'float64'], true)) $row->promotion_operators[] = 'power';
        $compiler->conversions[] = $row;
    }
    unset($compiler->conversion_families);
    return $compiler;
}

/** Expand active integer families at generation time; runtime and compiler share the domain resolver. */
function compilerIntegerOperations(mixed $metadata, object $compiler, array $definitions, array $types, array &$requirements): object {
    if (!isset($compiler->integer_operators)) return $compiler;
    $group = $compiler->integer_operators;
    fields($group, ['promotion', 'arithmetic', 'comparisons', 'compounds', 'bindings', 'unary', 'updates', 'condition', 'bitwise', 'shifts']);
    literals($group, ['promotion' => 'integer_domain_maximum']);
    $policy = integerPromotionPolicy($metadata, $types);
    $bitwise = names(at($group, 'bitwise'));
    requireThat(array_diff($bitwise, ['bit_and', 'bit_or', 'bit_xor']) === [], 'Unsupported integer bitwise group');
    $arithmetic = array_merge(names(at($group, 'arithmetic')), $bitwise);
    $shift = at($group, 'shifts');
    fields($shift, ['operators', 'count_type', 'bindings']);
    $shiftOperators = names(at($shift, 'operators'));
    requireThat(array_diff($shiftOperators, ['shift_left', 'shift_right']) === [], 'Unsupported integer shift group');
    $countType = textValue(at($shift, 'count_type'));
    requireThat(isset($types[$countType], $definitions[$countType]), 'Inactive shift count representation');
    requireThat(!isset($compiler->shifts), 'Duplicate shift policy owner');
    $compiler->shifts = (object)[];
    $comparisons = names(at($group, 'comparisons'));
    $compoundPolicy = at($group, 'compounds');
    fields($compoundPolicy, ['types', 'write_back']);
    literals($compoundPolicy, ['write_back' => 'checked']);
    $compound = names(at($compoundPolicy, 'types'));
    $bindings = object(at($group, 'bindings'));
    $runtime = object(at($metadata, 'operations'));
    $unary = names(at($group, 'unary'));
    $updates = names(at($group, 'updates'));
    requireThat(array_diff($unary, ['positive', 'negative', 'bit_not']) === [], 'Unsupported integer unary operator');
    requireThat(array_diff($updates, ['increment', 'decrement']) === [], 'Unsupported integer update operator');
    requireThat(at($group, 'condition') === 'nonzero_integer', 'Unsupported integer condition policy');
    foreach ($unary as $operator) {
        requireThat(at($runtime[$operator === 'negative' ? 'negate' : $operator] ?? null, 'promotion') === 'preserve_operand', 'Integer unary must preserve operand');
    }
    foreach ($updates as $operator) foreach (['prefix', 'postfix'] as $form) {
        requireThat(at($runtime[$form . '_' . $operator] ?? null, 'promotion') === 'preserve_operand', 'Integer update must preserve operand');
    }
    $integers = array_intersect_key($types, $definitions);
    foreach ($compound as $identity) requireThat(isset($integers[$identity]), 'Inactive integer compound identity');
    foreach ($integers as $identity => $type) {
        requireThat(!isset($compiler->arithmetic->$identity) && !isset($compiler->comparisons->$identity), 'Duplicate integer operation owner');
        requireThat(!isset($compiler->unary->$identity) && !isset($compiler->updates->$identity) && !isset($compiler->conditions->$identity), 'Duplicate integer unary/update/condition owner');
        $compiler->unary->$identity = (object)['operators' => $unary, 'result' => $identity, 'overflow' => 'native', 'lowering' => 'native'];
        $compiler->updates->$identity = (object)['operators' => $updates, 'overflow' => 'native', 'lowering' => 'native'];
        $compiler->conditions->$identity = $group->condition;
        requireThat(fits($types[$countType], $type['signed'], digits($type)), 'Shift count transport must preserve the complete source domain');
        foreach ($shiftOperators as $op) requireThat(($runtime[$op]->promotion ?? null) === 'left_with_checked_count', 'Shift policy mismatch');
        $compiler->shifts->$identity = (object)['operators' => $shiftOperators, 'counts' => array_keys($integers),
            'count_type' => $countType, 'bindings' => at(at($shift, 'bindings'), $identity)];
        $operators = [];
        foreach ($arithmetic as $op) {
            requireThat(isset($runtime[$op]) && in_array($op, ['add', 'subtract', 'multiply', 'divide', 'remainder', 'bit_and', 'bit_or', 'bit_xor'], true), 'Unsupported integer arithmetic group');
            requireThat($runtime[$op]->promotion === $group->promotion, 'Integer arithmetic policy mismatch');
            $operators[$op] = match ($op) { 'divide' => 'zero_checked_divide', 'remainder' => 'zero_checked_remainder', default => 'native' };
        }
        foreach ($comparisons as $op) requireThat(isset($runtime[$op]) && in_array($op, COMPARISONS, true) && $runtime[$op]->promotion === 'exact_integer_comparison', 'Unsupported integer comparison group');
        if ($arithmetic !== []) $compiler->arithmetic->$identity = (object)['operand' => 'same_type', 'result' => $identity, 'overflow' => 'native', 'compound' => in_array($identity, $compound, true), 'operators' => (object)$operators, 'bindings' => $bindings[$identity] ?? (object)[]];
        if ($comparisons !== []) $compiler->comparisons->$identity = (object)['operand' => 'same_type', 'result' => 'bool_t', 'lowering' => 'native', 'operators' => $comparisons];
    }
    foreach ($integers as $left => $l) foreach ($integers as $right => $r) {
        if ($left === $right) continue;
        // Different unsigned widths require uint64, deliberately unavailable in this bootstrap slice.
        if (!$l['signed'] && !$r['signed'] && !isset($integers[$policy->different_unsigned])) continue;
        $execution = integerExecution($l, $r, $policy);
        if (isset($compiler->strict_identity) && ($left === 'int64' || $right === 'int64')) {
            requireThat($execution === 'int64',
                "Integer requires int64 promotion: $left, $right");
        }
        // All currently active pairs have a lossless common domain. Wider exact comparisons need their own lowering.
        requireThat($execution !== null || $comparisons === [], 'Active integer comparison pair needs exact mixed-domain lowering');
        if ($execution === null) continue;
        requireThat(isset($integers[$execution]) && fits($types[$execution], $l['signed'], digits($l)) && fits($types[$execution], $r['signed'], digits($r)), 'Integer execution domain is unavailable or lossy');
        foreach ([$arithmetic, $comparisons] as $index => $operators) {
            if ($operators === []) continue;
            $row = (object)['left' => $left, 'right' => $right, 'operators' => $operators, 'execution_type' => $execution, 'result' => $index === 0 ? $execution : 'bool_t'];
            if ($index === 0 && in_array($left, $compound, true)) $row->compound_operators = $operators;
            $compiler->promotions[] = $row;
            $requirements[] = ['promotion' => $row, 'policy' => 'integer'];
        }
    }
    unset($compiler->integer_operators);
    return $compiler;
}

/** Expand three-way numeric pairs using the existing domain policy and conversion permissions. */
function compilerThreeWayPromotions(mixed $metadata, object $compiler, array $definitions, array $types, array &$requirements): object {
    if (!isset($compiler->three_way)) return $compiler;
    $group = $compiler->three_way;
    fields($group, ['result', 'integer_promotion', 'mixed_promotion', 'types']);
    literals($group, ['result' => 'int64', 'integer_promotion' => 'integer_domain_maximum', 'mixed_promotion' => 'floating_operand']);
    $members = object(at($group, 'types'));
    $policy = integerPromotionPolicy($metadata, $types);
    foreach ($members as $name => $_) requireThat(isset($definitions[$name]), 'Inactive three-way type');
    foreach ($members as $left => $_) foreach ($members as $right => $_) {
        if ($left === $right) continue;
        $lk = $definitions[$left]['strategy'];
        $rk = $definitions[$right]['strategy'];
        if (!in_array($lk, ['integer', 'floating'], true) || !in_array($rk, ['integer', 'floating'], true)) continue;
        if ($lk === 'integer' && $rk === 'integer' && !$types[$left]['signed'] && !$types[$right]['signed']
            && !isset($definitions[$policy->different_unsigned])) continue;
        $execution = $lk === 'floating' ? $left : ($rk === 'floating' ? $right : integerExecution($types[$left], $types[$right], $policy));
        requireThat($execution !== null && isset($members[$execution]), 'Three-way execution domain unavailable');
        if ($lk === 'integer' && $rk === 'integer') {
            foreach ([$left, $right] as $source) requireThat(fits($types[$execution], $types[$source]['signed'], digits($types[$source])), 'Three-way integer promotion must be lossless');
        }
        $row = (object)['left' => $left, 'right' => $right, 'operators' => ['compare'],
            'execution_type' => $execution, 'result' => textValue(at($group, 'result'))];
        $compiler->promotions[] = $row;
        $requirements[] = ['promotion' => $row, 'policy' => 'three_way'];
    }
    return $compiler;
}

/** Expand families in explicit dependency order on a private metadata copy. */
function compilerFamilyPlan(mixed $metadata, array $definitions, array $types): object {
    $compiler = unserialize(serialize(at($metadata, 'compiler')));
    $familyConversions = isset($compiler->conversion_families);
    $compiler = compilerConversionFamilies($compiler, $definitions, $types);
    $compiler = compilerMixedNumericOperations($compiler, $definitions);
    $requirements = [];
    if ($familyConversions) {
        foreach (listValue(at($compiler, 'promotions')) as $row) {
            $requirements[] = ['promotion' => $row, 'policy' => 'family'];
        }
    }
    $compiler = compilerIntegerOperations($metadata, $compiler, $definitions, $types, $requirements);
    $compiler = compilerThreeWayPromotions($metadata, $compiler, $definitions, $types, $requirements);
    compilerPromotionPermissions($compiler, $requirements);
    return $compiler;
}

/** Finalize only expansion-owned permissions; explicit promotion rows never grant themselves permission. */
function compilerPromotionPermissions(object $compiler, array $requirements): void {
    $conversions = [];
    foreach (listValue(at($compiler, 'conversions')) as $row) {
        $key = textValue(at($row, 'from')) . ':' . textValue(at($row, 'to'));
        requireThat(!isset($conversions[$key]), 'Duplicate compiler conversion');
        $conversions[$key] = $row;
    }
    foreach ($requirements as $requirement) {
        $promotion = $requirement['promotion'];
        $policy = $requirement['policy'];
        foreach ([$promotion->left, $promotion->right] as $source) {
            if ($source === $promotion->execution_type) continue;
            $conversion = $conversions[$source . ':' . $promotion->execution_type] ?? null;
            // Family expansion may omit a conversion; the promotion validator owns that rejection.
            if ($policy === 'family' && $conversion === null) continue;
            requireThat($conversion !== null, $policy === 'integer' ? 'Integer promotion conversion missing' : 'Missing three-way conversion');
            if ($policy === 'integer') {
                requireThat($conversion->operation === 'integer_widen', 'Integer promotion needs a lossless conversion');
            } elseif ($policy === 'three_way') {
                requireThat(in_array($conversion->operation, ['integer_widen', 'numeric_floating'], true), 'Invalid three-way promotion conversion');
            }
            $conversion->promotion_operators = array_values(array_unique(array_merge(
                $conversion->promotion_operators, names($promotion->operators))));
        }
    }
}

/** Select physical operations from validated integer rows. Source admission still belongs to the operand pair. */
function compilerIntegerStrategy(array $row, string $operator, string $wordProvider): ?string {
    if ($row['result'] !== $wordProvider) return null;
    return match ($row['lowering']) {
        'zero_checked_divide', 'zero_checked_remainder' => 'quotient',
        'checked_shift' => 'shift',
        'native' => in_array($operator, ['bit_and', 'bit_or', 'bit_xor'], true) ? 'bitwise' : 'arithmetic',
        default => null,
    };
}

/** Share the destination's direct write permission with the concrete type renderer. */
function compilerDirectCompound(object $compiler, string $identity, array $operation): bool {
    return $operation['result'] === $identity
        && ($operation['compound'] ?? $compiler->arithmetic->$identity->compound ?? false);
}

/** Intersect the actual calculations for T/T, T/word and word/T independently.
 * The compound result describes the calculation before conversion back to the destination.
 * The two T operands always denote the same binder. */
function compilerIntegerGuarantees(object $compiler, array $definitions, array $binary, array $promotions,
    array $unary, array $updates, array $conditions, string $wordProvider): array {
    $members = array_keys(array_filter($definitions, static fn(array $d): bool => $d['strategy'] === 'integer'));
    $result = ['unary' => $unary[$wordProvider] ?? [], 'updates' => $updates[$wordProvider] ?? [], 'condition' => true];
    $mixed = [];
    foreach ($promotions as $left => $rows) foreach ($rows as $row) {
        $right = $row['right'];
        if ($row['execution'] !== $wordProvider || ($left !== $wordProvider && $right !== $wordProvider)
            || ($row['result'] !== $wordProvider && ($definitions[$row['result']]['strategy'] ?? null) !== 'boolean')) continue;
        if ($row[$left === $wordProvider ? 'right_conversion' : 'left_conversion'] !== 'integer_widen') continue;
        foreach ($row['operators'] as $op) {
            $mixed[$left][$right][0][$op] = $row['result'] === $wordProvider ? 'word' : 'boolean';
        }
        if ($row['write_back'] === ($right === $wordProvider ? 'integer_checked' : 'identity')) {
            foreach ($row['compound_operators'] as $op) {
                if (isset($binary[$left][$op]) && compilerDirectCompound($compiler, $left, $binary[$left][$op])) {
                    $mixed[$left][$right][1][$op] = 'word';
                }
            }
        }
    }
    foreach ($members as $name) {
        $result['unary'] = array_values(array_intersect($result['unary'], $unary[$name] ?? []));
        $result['updates'] = array_values(array_intersect($result['updates'], $updates[$name] ?? []));
        $result['condition'] = $result['condition'] && ($conditions[$name]['strategy'] ?? null) === 'nonzero_integer';
        foreach (['same' => [$name, $name], 'left' => [$name, $wordProvider], 'right' => [$wordProvider, $name]] as $shape => [$left, $right]) {
            $plain = $mixed[$left][$right][0] ?? [];
            $writes = $mixed[$left][$right][1] ?? [];
            foreach ($binary[$left] ?? [] as $op => $row) {
                $peers = $row['counts'] ?? $row['identity_peers'] ?? null;
                if ($peers !== null ? !in_array($right, $peers, true) : $left !== $right) continue;
                if (($definitions[$row['result']]['strategy'] ?? null) === 'boolean') $kind = 'boolean';
                elseif ($row['lowering'] === 'native_three_way') $kind = 'word';
                elseif ($row['result'] === $left && compilerIntegerStrategy($row, $op, $left) !== null) {
                    $kind = $shape === 'same' || ($shape === 'left' && isset($row['counts'])) ? 'binder' : 'word';
                } else continue;
                $plain[$op] = $kind;
                if (compilerDirectCompound($compiler, $left, $row)) $writes[$op] = $kind;
            }
            // compilerNumericPromotions validates power separately, including narrowing on write-back.
            if (isset($binary[$wordProvider]['power'])) {
                $plain['power'] = 'word';
                if ($binary[$wordProvider]['power']['compound']) $writes['power'] = 'word';
            }
            foreach ([$plain, $writes] as $compound => $operations) {
                $result[$shape][$compound] = isset($result[$shape][$compound])
                    ? array_intersect_assoc($result[$shape][$compound], $operations) : $operations;
            }
        }
    }
    return $result;
}

/** Group operators with identical results and independent compound permissions. */
function compilerIntegerGuaranteeCases(array $guarantees): string {
    $cases = '';
    foreach (['same' => '$left_binder && $right_binder', 'left' => '$left_binder', 'right' => '$right_binder'] as $shape => $test) {
        [$plain, $writes] = $guarantees[$shape];
        $groups = [];
        foreach ($plain as $op => $kind) {
            $expression = (isset($writes[$op]) ? '' : '$compound ? null : ') . "'$kind'";
            $groups[$expression][] = "binary_operator::$op";
        }
        $cases .= "\t\t\t$test => match (\$operator) {\n";
        foreach ($groups as $expression => $ops) $cases .= "\t\t\t\t" . implode(', ', $ops) . " => $expression,\n";
        $cases .= "\t\t\t\tdefault => null,\n\t\t\t},\n";
    }
    return $cases;
}

/** Render the provider strategies, operation guarantees and common conversion permissions. */
function compilerIntegerFamily(array $definitions, array $types, array $binary,
    array $conversions, string $wordProvider, array $guarantees): array {
    $groups = $identities = [];
    foreach ($binary[$wordProvider] ?? [] as $op => $row) {
        if (isset($row['identity_peers'])) $identities[] = "binary_operator::$op";
        $strategy = compilerIntegerStrategy($row, $op, $wordProvider);
        if ($strategy === null) continue;
        $groups[$strategy][] = "binary_operator::$op";
    }
    $contexts = ['explicit_cast', 'typed_destination', 'compound_write_back'];
    $toBinder = $fromBinder = $contexts;
    $commonMax = PHP_INT_MAX;
    foreach ($definitions as $name => $definition) {
        if ($definition['strategy'] !== 'integer') continue;
        $commonMax = min($commonMax, PHP_INT_MAX >> (63 - digits($types[$name])));
        if ($name === $wordProvider) continue;
        $in = $conversions[$wordProvider . ':' . $name] ?? null;
        $out = $conversions[$name . ':' . $wordProvider] ?? null;
        $toBinder = array_intersect($toBinder, ($in['operation'] ?? null) === 'checked_integer' ? $in['contexts'] : []);
        $fromBinder = array_intersect($fromBinder, ($out['operation'] ?? null) === 'integer_widen' ? $out['contexts'] : []);
    }
    $strategies = $casts = '';
    foreach ($groups as $strategy => $cases) {
        $strategies .= "\t\t\t" . implode(', ', $cases) . " => integer_strategy::$strategy,\n";
    }
    foreach ($contexts as $context) {
        $in = in_array($context, $toBinder, true) ? 'value_conversion::integer_checked' : 'null';
        $out = in_array($context, $fromBinder, true) ? 'value_conversion::integer_widen' : 'null';
        if ($in !== $out) $casts .= "\t\t\tconversion_context::$context => \$to_binder ? $in : $out,\n";
    }
    return [
        '@integer_identity_peers@' => implode(', ', $identities),
        '@integer_guarantees@' => compilerIntegerGuaranteeCases($guarantees),
        '@integer_unary@' => implode(', ', array_map(static fn(string $op): string => "unary_operator::$op", $guarantees['unary'])),
        '@integer_updates@' => implode(', ', array_map(static fn(string $op): string => "update_operator::$op", $guarantees['updates'])),
        '@integer_condition@' => var_export($guarantees['condition'], true),
        '@integer_common_max@' => (string)$commonMax,
        '@integer_strategies@' => $strategies,
        '@integer_conversions@' => $casts,
    ];
}

/** Replace complete validated family groups, preserving the writable side of compound promotion. */
function compilerNumericPromotions(array $promotions, array $definitions, array $types, array $binary, array $conversions,
    string $wordProvider, ?string $floatProvider): string {
    $families = [];
    $members = [];
    foreach ($definitions as $name => $definition) {
        $family = match ($definition['strategy']) {
            'integer' => $types[$name]['signed'] ? 1 : 2,
            'floating' => 4,
            default => 0,
        };
        if ($family === 0) continue;
        $families[$name] = $family;
        $members[$family][] = 'type_' . $definition['class'] . '::instance()';
    }
    $sizes = array_map('count', $members);
    $expected = $expectedCompound = [];
    foreach ($sizes as $left => $l) foreach ($sizes as $right => $r) {
        $expected[$left | $right] = $left === $right ? $l * ($l - 1) : 2 * $l * $r;
        $expectedCompound[($left << 3) | $right] = $left === $right ? $l * ($l - 1) : $l * $r;
    }
    $cells = $compoundCells = [];
    foreach ($promotions as $left => $rows) foreach ($rows as $index => $row) {
        $right = $row['right'];
        $execution = $row['execution'];
        if (!isset($families[$left], $families[$right], $families[$execution])) continue;
        $conversion = $families[$execution] === 4 ? 'numeric_floating' : 'integer_widen';
        if ($row['left_conversion'] !== ($left === $execution ? 'identity' : $conversion)
            || $row['right_conversion'] !== ($right === $execution ? 'identity' : $conversion)) continue;
        foreach ($row['operators'] as $operator) {
            $operation = $binary[$execution][$operator];
            if (isset($operation['identity_peers']) || isset($operation['counts']) || isset($operation['flavors'])) continue;
            $cells[$operator][$families[$left] | $families[$right]][$execution][] = [$left, $index];
        }
        if ($row['write_back'] === ($left === $execution ? 'identity' : 'integer_checked')) {
            foreach ($row['compound_operators'] as $operator) {
                $compoundCells[$operator][($families[$left] << 3) | $families[$right]][$execution][] = [$left, $index];
            }
        }
    }
    [$binaryDispatch, $binaryRows] = compilerNumericPromotionCases($cells, $expected, $definitions, "\t\t\t");
    [$compoundDispatch, $compoundRows] = compilerNumericPromotionCases($compoundCells, $expectedCompound, $definitions, "\t\t\t\t");
    $power = '';
    if (isset($binary[$wordProvider]['power'])) {
        requireThat($floatProvider !== null && isset($definitions[$floatProvider]), 'Power requires a floating provider');
        foreach ($families as $name => $family) {
            if ($family !== 4) {
                requireThat($types[$name]['bits'] - (int)$types[$name]['signed'] <= 63, 'Unsupported power integer domain');
                foreach ([$wordProvider, $floatProvider] as $execution) {
                    $conversion = compilerPromotionConversion($conversions, $name, $execution);
                    requireThat($conversion === null || in_array('power', $conversion['promotion_operators'], true),
                        'Power requires authorized numeric promotion');
                }
                if ($name !== $wordProvider && $binary[$wordProvider]['power']['compound']) {
                    $back = $conversions[$wordProvider . ':' . $name] ?? null;
                    requireThat(($back['operation'] ?? null) === 'checked_integer'
                        && in_array('compound_write_back', $back['contexts'], true), 'Power requires checked write-back');
                }
            }
            $binaryRows[$name]['power'] = ['power'];
            if ($binary[$wordProvider]['power']['compound']) $compoundRows[$name]['power'] = ['power'];
        }
        $power = strtr(<<<'PHP'
		if ($operator === binary_operator::power) {
			if ($right_family === 4 && $compound && $left_family !== 4) return null;
			return (($left_family | $right_family) & 4) ? @float@::instance() : @integer@::instance();
		}

PHP, ['@float@' => 'type_' . $definitions[$floatProvider]['class'], '@integer@' => 'type_' . $definitions[$wordProvider]['class']]);
    }
    // A partial group retains its exact direction, conversions and independent write-back.
    $specific = '';
    foreach ($promotions as $left => $rows) foreach ($rows as $index => $row) {
        foreach ([false, true] as $compound) {
            $covered = $compound ? $compoundRows : $binaryRows;
            $ops = array_diff($row[$compound ? 'compound_operators' : 'operators'], $covered[$left][$index] ?? []);
            if (!$ops) continue;
            $test = implode(', ', array_map(static fn(string $op): string => "binary_operator::$op", $ops));
            $direction = $compound ? '$compound' : '!$compound';
            $l = $definitions[$left]['class'];
            $r = $definitions[$row['right']]['class'];
            $execution = $definitions[$row['execution']]['class'];
            $specific .= "\t\tif ($direction && match (\$operator) { $test => true, default => false }\n"
                . "\t\t\t&& \$left === type_$l::instance() && \$right === type_$r::instance()) {\n"
                . "\t\t\t\$left_conversion = value_conversion::{$row['left_conversion']};\n"
                . "\t\t\t\$right_conversion = value_conversion::{$row['right_conversion']};\n"
                . ($compound ? "\t\t\t\$write_back = value_conversion::{$row['write_back']};\n" : '')
                . "\t\t\treturn type_$execution::instance();\n\t\t}\n";
        }
    }
    $familyCases = '';
    foreach ($members as $family => $types) $familyCases .= "\t\t\t" . implode(', ', $types) . " => $family,\n";
    $method = <<<'PHP'
	/** Group active numeric identities by signed integer, unsigned integer or floating domain. */
	private static function numeric_promotion_family(type_definition $type): int
	{
		return match ($type) {
@families@			default => 0,
		};
	}

	/** Choose execution from a complete family group validated during generation. */
	private static function numeric_promotion_execution(type_definition $left, type_definition $right, binary_operator $operator, bool $compound): ?type_definition
	{
		$left_family = self::numeric_promotion_family($left);
		$right_family = self::numeric_promotion_family($right);
		if ($left_family === 0 || $right_family === 0) return null;
@power@		if ($compound) {
			$mask = ($left_family << 3) | $right_family;
			return match ($operator) {
@compounds@				default => null,
			};
		}
		$mask = $left_family | $right_family;
		return match ($operator) {
@binary@			default => null,
		};
	}

	/** Resolve a validated family without requiring an AST or a particular operand wrapper. */
	public static function numeric_promotion(type_definition $left, type_definition $right, binary_operator $operator,
		bool $compound, ?int &$left_conversion, ?int &$right_conversion, ?int &$write_back = null): ?type_definition
	{
		if ($left === $right@same_domain_promotion@) return null;
@specific@		$execution = self::numeric_promotion_execution($left, $right, $operator, $compound);
		if ($execution === null) return null;
		$conversion = $execution->scalar_kind() === value_kind::floating ? value_conversion::numeric_floating : value_conversion::integer_widen;
		$left_conversion = $left === $execution ? value_conversion::identity : $conversion;
		$right_conversion = $right === $execution@integral_exponent@ ? value_conversion::identity : $conversion;
		if ($compound) $write_back = $left === $execution ? value_conversion::identity : value_conversion::integer_checked;
		return $execution;
	}

PHP;
    return strtr($method, [
        '@specific@' => $specific, '@power@' => $power,
        '@same_domain_promotion@' => $power === '' ? '' : ' && $operator !== binary_operator::power',
        '@integral_exponent@' => $power === '' ? '' : ' || ($operator === binary_operator::power && $conversion === value_conversion::numeric_floating)',
        '@families@' => $familyCases, '@binary@' => $binaryDispatch, '@compounds@' => $compoundDispatch,
    ]);
}

/** Emit one group only when every admitted family combination has the same execution. */
function compilerNumericPromotionCases(array $cells, array $expected, array $definitions, string $indent): array {
    $replaced = $rules = [];
    foreach ($cells as $operator => $byFamily) {
        $masks = [];
        foreach ($byFamily as $mask => $choices) foreach ($choices as $execution => $rows) {
            if (count($rows) !== $expected[$mask]) continue;
            $masks[$execution][] = $mask;
            foreach ($rows as [$left, $index]) $replaced[$left][$index][] = $operator;
        }
        if ($masks === []) continue;
        $arms = [];
        foreach ($masks as $execution => $mask) {
            sort($mask);
            $class = $definitions[$execution]['class'];
            $arms[] = implode(', ', $mask) . " => type_$class::instance()";
        }
        sort($arms);
        $rules[implode(', ', $arms)][] = "binary_operator::$operator";
    }
    $dispatch = '';
    foreach ($rules as $arms => $operators) {
        $dispatch .= $indent . implode(', ', $operators) . " => match (\$mask) { $arms, default => null },\n";
    }
    return [$dispatch, $replaced];
}
