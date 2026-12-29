<?php
declare(strict_types=1);
namespace Scpp\Api;
require_once __DIR__ . '/submodules.php';

require_once __DIR__ . '/compiler_families.php';
require_once __DIR__ . '/compiler_plans.php';
require_once __DIR__ . '/render_compiler_vectors.php';
require_once __DIR__ . '/render_compiler_carriers.php';
require_once __DIR__ . '/render_compiler_hashes.php';
require_once __DIR__ . '/boxed_dispatch.php';
require_once __DIR__ . '/inline_boxes.php';
require_once __DIR__ . '/json_handles.php';

/** Key-preserving subsets retain the source type or specialize a family with the traversed value and key. */
function compilerSubsetResult(object $result): string {
    if (isset($result->family)) {
        fields($result, ['family']);
        $family = textValue($result->family);
        requireThat(recordIdentifier($family), 'Invalid subset result family');
        $type = 'Type_Resolution::collection(' . var_export($family, true) . ', $this->iteration_value_type(), $this->iteration_key_type())';
    } else {
        fields($result, ['source']);
        requireThat(at($result, 'source') === true, 'Invalid subset result source');
        $type = '$this';
    }
    return "\n\tpublic function subset_result_type(): ?type_definition\n\t{\n\t\treturn $type;\n\t}\n";
}

/** Grant each published borrow independently over the same observable segment shape. */
function compilerSegmentBindings(object $provider, bool $published): array {
    $interfaces = '';
    $methods = '';
    if ($published && isset($provider->segment)) {
        $grant = $provider->segment;
        fields($grant, ['element', 'key', 'read', 'write']);
        requireThat(at($grant, 'element') === 'iteration_value', 'Unknown segment element source');
        $key = match (at($grant, 'key')) {
            'none' => 'null',
            'iteration' => '$this->iteration_key_type()',
            default => throw new \RuntimeException('Unknown segment key source'),
        };
        foreach (['read', 'write'] as $mode) {
            if (!property_exists($grant, $mode)) continue;
            $borrow = textValue(at($grant, $mode));
            requireThat(preg_match('/^(?:::[A-Za-z_][A-Za-z0-9_]*)+$/D', $borrow) === 1, "Invalid $mode segment borrow symbol");
            $interfaces .= ", {$mode}_segment_source";
            $methods .= "\tpublic function {$mode}_segment_borrow(): string { return " . var_export($borrow, true) . "; }\n";
        }
        if ($interfaces !== '') $methods .= "\tpublic function segment_key_type(): ?type_definition { return $key; }\n";
    }
    return ['@segment_interfaces@' => $interfaces, '@segment_methods@' => $methods];
}

/** Bind associated result types independently of how this provider builds an output. */
function compilerCollectionBuilders(object $recipe): array {
    $result = at($recipe, 'map_result');
    fields($result, ['family', 'key']);
    $family = textValue(at($result, 'family'));
    requireThat(recordIdentifier($family), 'Invalid mapped result family');
    $key = match (at($result, 'key')) {
        'none' => 'null',
        'source' => '$this->iteration_key_type()',
        default => throw new \RuntimeException('Invalid mapped result key policy'),
    };
    [$builder, $insert] = match (at($recipe, 'entry_insertion')) {
        'append' => ['entry_result_builder', 'append_entry_insert'],
        'keyed_store' => ['keyed_result_builder', 'keyed_entry_insert'],
        default => throw new \RuntimeException('Invalid collection entry insertion protocol'),
    };
    return ['@subset_result@' => compilerSubsetResult(at($recipe, 'subset_result')), '@entry_builder@' => $builder, '@entry_insert@' => $insert,
        '@map_result@' => "\n\tpublic function mapped_result_type(type_definition \$element): ?type_definition\n\t{\n"
            . "\t\treturn Type_Resolution::collection(" . var_export($family, true) . ", \$element, $key);\n\t}\n"];
}

/** Resolve the checked value-copy member for both ordinary indexing and native-key readers. */
function compilerIndexedRead(object $provider, array $methods, string $key, string $value): array {
    $read = at($provider, 'indexed_read');
    fields($read, ['member', 'protocol']);
    $member = textValue(at($read, 'member'));
    requireThat(recordIdentifier($member), 'Invalid indexed read member');
    $position = match (at($read, 'protocol')) {
        'checked_position' => true,
        'checked_key' => false,
        default => throw new \RuntimeException('Unknown indexed read protocol'),
    };
    $argument = $position ? $key : "const $key&";
    foreach ($methods as $method) {
        if ($method['name'] !== $member || $method['arguments'] !== [$argument]) continue;
        $checked = $position
            ? ($method['receiver'] ?? null) === 'const_reference' && ($method['result_category'] ?? null) === 'value'
                && ($method['adaptation'] ?? null) === 'checked_index_copy'
            : ($method['mutates'] ?? true) === false && ($method['missing'] ?? null) === 'throw_out_of_range';
        requireThat($checked && $method['result'] === $value, 'Invalid indexed read signature: ' . $member);
        return [$member, strtr(readFile(__DIR__ . '/../templates/collections/compiler_indexed_read.php.tpl'), [
            '@receiver@' => $position ? "'(' . \$receiver . ')'" : '$receiver', '@member@' => $member,
        ])];
    }
    throw new \RuntimeException('Missing indexed read overload: ' . $member);
}

/** Generate one method contract for both prepublished and application concrete collection identities. */
function compilerCollectionMethods(object $contracts, array $collection, array $definitions, ?string $keyExpression = null, bool $borrowValue = false): string {
    $bindings = [];
    foreach ($collection['methods'] as $method) {
        $name = $method['name'];
        $contract = $contracts->$name ?? null;
        if ($contract === null) continue;
        $key = $collection['key'] ?? $collection['count_type'];
        $roles = listValue(at($contract, 'parameters'));
        $argumentTypes = array_map(static fn($role) => match ($role) {
            'count' => $collection['count_type'],
            'key' => $key,
            'value' => $collection['element'] ?? $collection['value'],
            default => throw new \RuntimeException('Unknown collection method parameter'),
        }, $roles);
        $writtenTypes = array_map(static fn($type) => str_replace(['const ', '&'], '', $type), $method['arguments']);
        $result = $contract->result === 'count' ? $collection['count_type'] : $contract->result;
        $mutates = ($method['receiver'] ?? null) === 'mutable_reference' || ($method['mutates'] ?? false);
        requireThat($writtenTypes === $argumentTypes && $method['result'] === $result && $mutates === at($contract, 'mutates')
            && (!isset($contract->adaptation) || $contract->adaptation === ($method['adaptation'] ?? null)),
            "Compiler $name requires its canonical method signature");
        $referenceMask = $mutates ? 1 : 0;
        $constMask = $mutates ? 0 : 1;
        foreach ($method['arguments'] as $index => $argument) {
            if (str_starts_with($argument, 'const ') && str_ends_with($argument, '&')) $constMask |= 1 << ($index + 1);
        }
        $parameters = ['$this'];
        foreach ($argumentTypes as $index => $type) {
            requireThat(isset($definitions[$type]), 'Collection method argument type is unavailable');
            if ($roles[$index] === 'value') {
                $parameters[] = '$this->write_type()';
                if ($borrowValue) $constMask |= 1 << ($index + 1);
            } else {
                $parameters[] = ($roles[$index] === 'key' ? $keyExpression : null) ?? 'type_' . $definitions[$type]['class'] . '::instance()';
            }
        }
        $arity = ($method['adaptation'] ?? '') === 'optional_capacity' ? ', required_parameters: 1' : '';
        $class = $result === 'void' ? 'void' : $definitions[$result]['class'];
        $bindings[] = "\t\t\t'$name' => \$this->runtime_methods[\$name] ??= new runtime_function('$name', [" . implode(', ', $parameters)
            . "], type_$class::instance(), '$name', \$this->cpp_headers()[0], reference_mask: $referenceMask, const_reference_mask: $constMask$arity, receiver_method: true, retains_receiver: false),";
    }
    return strtr(readFile(__DIR__ . '/../templates/collections/compiler_methods.php.tpl'), ['@bindings@' => implode("\n", $bindings)]);
}

function compilerIndexedStoreInterfaces(object $provider): string {
    $interfaces = at(at($provider, 'indexed_store'), 'missing') === 'insert' ? ', inserting_index_store_type' : '';
    foreach (names($provider->index_paths ?? []) as $path) {
        [$binding, $interface] = match ($path) {
            'nested_store' => ['checked_slot', 'nested_index_storage_type'],
            'conditional_store' => ['entry_presence', 'conditional_index_store_type'],
            default => throw new \RuntimeException('Unknown indexed store path'),
        };
        requireThat(isset($provider->$binding), "Missing $path binding");
        $interfaces .= ', ' . $interface;
    }
    return $interfaces;
}

/** Select the ordinary store overload for the provider's exact key and value types. */
function compilerIndexedStore(object $provider, array $methods, string $key, string $value): string {
    $store = at($provider, 'indexed_store');
    fields($store, ['member', 'missing', 'stable_key_member']);
    $member = textValue(at($store, 'member'));
    requireThat(recordIdentifier($member), 'Invalid indexed store member');
    foreach ($methods as $method) {
        if ($method['name'] !== $member || $method['arguments'] !== [$key, $value]) continue;
        $mutable = match (at($store, 'missing')) {
            'reject' => ($method['receiver'] ?? null) === 'mutable_reference'
                && ($method['adaptation'] ?? null) === 'checked_index_move_value',
            'insert' => ($method['mutates'] ?? false) === true,
            default => throw new \RuntimeException('Unknown indexed store missing-key policy'),
        };
        requireThat($mutable && $method['result'] === 'void', 'Invalid indexed store signature: ' . $member);
        $template = readFile(__DIR__ . '/../templates/collections/compiler_indexed_store.php.tpl');
        $binding = str_replace('@member@', $member, $template);
        if (isset($store->stable_key_member)) {
            $stable = textValue($store->stable_key_member);
            requireThat(recordIdentifier($stable), 'Invalid stable key store member');
            $binding .= strtr($template, ['lower_cpp_write(' => 'lower_cpp_stable_write(', '@member@' => $stable]);
        }
        return $binding;
    }
    throw new \RuntimeException('Missing indexed store overload: ' . $member);
}

/** Bind published and application types to the same concrete member. */
function compilerCheckedSlot(string $recipe): string {
    return str_replace('@method@', checkedSlotMethod(concreteRecipe($recipe)),
        readFile(__DIR__ . '/../templates/collections/compiler_checked_slot.php.tpl'));
}

/** Publish one presence binding for the concrete recipe and reuse it across its specializations. */
function compilerEntryPresence(string $recipeName, ?string $read, array &$traits, string &$code): string {
    $presence = at(concreteRecipe($recipeName), 'entry_presence');
    $protocol = $presence->protocol;
    requireThat(($read !== null) === ($protocol === 'key_lookup'), 'Entry presence requires its declared lookup binding');
    $trait = 'entry_presence_' . $protocol;
    if (!isset($traits[$trait])) {
        $template = readFile(__DIR__ . '/../templates/collections/compiler_' . $trait . '.php.tpl');
        $code .= $read === null ? $template : strtr($template, ['@owner_probe@' => $presence->owner_probe, '@read@' => $read]);
        $traits[$trait] = true;
    }
    return $trait;
}

/** A protocol binds traversal, value-copy read, immediate replacement and scoped borrow as one grant. */
function compilerWritableIteration(string $recipeName, array $traversal, array &$traits, string &$code): string {
    $recipe = concreteRecipe($recipeName);
    if (!isset($recipe->writable_iteration)) return '';
    $protocol = textValue($recipe->writable_iteration);
    $cursor = match ($protocol) {
        'live_key_cursor' => true,
        'dense_index' => false,
        default => throw new \RuntimeException("Unknown writable traversal protocol: $protocol"),
    };
    requireThat(isset($traversal['next_key_method']) === $cursor && isset($traversal['current_value_method']) === $cursor,
        'Writable selection disagrees with traversal');
    $trait = 'writable_iteration_' . $protocol;
    if (isset($traits[$trait])) return $trait;
    $traits[$trait] = true;
    $open = $cursor ? <<<'PHP'
		$prefix = 'loop_' . $loop_start . '_';
		$lines[] = '{ scpp::int64 ' . $prefix . 'iteration_position{}, ' . $prefix . 'iteration_limit{};';
		$lines[] = $this->lower_cpp_iteration_initialize($receiver, $prefix);
		$lines[] = $this->iteration_key_type()->cpp_type() . ' ' . $index . '{};';
		$lines[] = 'while (' . $this->lower_cpp_iteration_next_key($receiver, $index, $prefix) . ') {';
PHP
    : <<<'PHP'
		$limit = 'iteration_limit_' . $loop_start;
		$count = $this->lower_cpp_cardinality(collection_cardinality::count, $receiver);
		$lines[] = "for (scpp::int64 $index = 0, $limit = $count; $index < $limit; ++$index) {";
PHP;
    $code .= strtr(readFile(__DIR__ . '/../templates/collections/compiler_writable_iteration.php.tpl'), [
        '@trait@' => $trait, '@open@' => $open, '@close@' => $cursor ? '} }' : '}',
        '@read@' => $cursor ? 'lower_cpp_iteration_current_value' : 'lower_cpp_element_read',
        '@selection@' => $cursor ? 'loop_{$loop_start}_iteration_position' : 'iteration_index_{$loop_start}',
    ]);
    return $trait;
}

/** Bind the two source observations to checked, nullary runtime member signatures. */
function compilerCardinalityMethods(object $contract, array $methods, string $count, array $definitions): string {
    fields($contract, ['count', 'empty']);
    $countMember = textValue(at($contract, 'count'));
    $emptyMember = textValue(at($contract, 'empty'));
    requireThat(recordIdentifier($countMember) && recordIdentifier($emptyMember) && $countMember !== $emptyMember,
        'Invalid collection cardinality members');
    $bindings = [];
    foreach ($methods as $method) {
        $name = $method['name'];
        if (!in_array($name, [$countMember, $emptyMember], true) || $method['arguments'] !== []) continue;
        $result = $name === $countMember ? $count : 'bool_t';
        $readOnly = isset($method['receiver'])
            ? $method['receiver'] === 'const_reference' && $method['result_category'] === 'value'
            : $method['mutates'] === false;
        requireThat($readOnly && $method['result'] === $result && isset($definitions[$result]),
            'Invalid collection cardinality binding: ' . $name);
        $slot = $name === $countMember ? '@size@' : '@empty@';
        requireThat(!isset($bindings[$slot]), 'Duplicate collection cardinality binding');
        $bindings[$slot] = $name;
        $bindings[$name === $countMember ? '@count_type@' : '@empty_type@'] = 'type_' . $definitions[$result]['class'];
    }
    requireThat(isset($bindings['@size@'], $bindings['@empty@']), 'Missing collection cardinality binding');
    return strtr(readFile(__DIR__ . '/../templates/collections/collection_cardinality.php.tpl'), $bindings);
}

/** Emit the same checked append binding for positional and keyed providers. */
function compilerAppendValue(object $provider, array $methods, string $value, ?string $key = null): string {
    $member = collectionAppendMember($provider, $methods, $value, $key);
    return $member === '' ? '' : str_replace('@append@', $member, readFile(__DIR__ . '/../templates/collections/compiler_append.php.tpl'));
}

/** Compile PHP source admission independently of native argument representation. */
function compilerPhpAdmission(array $policies, string $name, int $arity, array $references = [], bool $allowPrefix = false): string {
    if (!isset($policies[$name])) return '';
    $slots = listValue($policies[$name]);
    if ($allowPrefix) $slots = array_slice($slots, 0, $arity);
    requireThat(count($slots) === $arity, "Wrong PHP admission arity for $name");
    $labels = [];
    $exact = 0;
    foreach ($slots as $i => $slot) {
        requireThat(is_array($slot) && count($slot) === 2, "Invalid PHP admission slot for $name");
        [$label, $mode] = $slot;
        requireThat(is_string($label) && preg_match('/^[a-z_][a-z0-9_]*$/D', $label)
            && !isset($labels[$label]), "Invalid PHP argument label for $name");
        requireThat(in_array($mode, ['typed', 'exact', 'writable'], true)
            && ($mode === 'writable') === in_array($i, $references, true), "Invalid PHP argument mode for $name");
        $labels[$label] = var_export($label, true);
        if ($mode === 'exact') $exact |= 1 << $i;
    }
    return ', php_argument_labels: [' . implode(', ', $labels) . "], php_exact_inputs: $exact";
}

/** A provider explicitly permits whole-slot assignment of the native default by clean(). */
function compilerDefaultResetInterface(?object $provider, string $prefix = ', '): string {
    return boolean($provider->default_reset ?? false) ? $prefix . 'default_reset_type' : '';
}

/** Generate the supported core scalar definitions; module membership determines availability. */
function renderCompiler(mixed $metadata, array $facts, ?array $runtime = null, ?array $kinds = null, array $intrinsics = []): array {
    $kinds ??= valueKinds();
    $textBindings = $runtime ?? $intrinsics;
    $textBuilders = $textBindings['text_builders'] ?? [];
    $nativeStorage = $textBindings['native_storage'] ?? [];
    $copyable = $textBindings['copyable'] ?? [];
    // A null plan publishes fundamental compiler types without installing runtime functions or collections.
    $providers = $runtime['submodules'] ?? submodulePlan($metadata);
    $metadata = compilerProviderMetadata($metadata, $providers);
    $types = registry($metadata, $facts);
    $compiler = at($metadata, 'compiler');
    fields($compiler, ['capability_flags', 'positional_subset_family', 'php_builtin_admission', 'php_kind_predicates', 'published_transport_types', 'optional_collection_abi', 'generic_syntax', 'interfaces', 'modules', 'integer_literals', 'value_types', 'conversions', 'floating_literals', 'conditions', 'comparisons', 'arithmetic', 'updates', 'unary', 'promotions', 'runtime_bindings', 'lowering_strategies', 'output', 'php_scalar_output', 'from_string', 'entry', 'integer_operators', 'conversion_families', 'mixed_numeric_operators', 'shifts', 'concatenation', 'strict_identity', 'three_way', 'power', 'exception', 'division']);
    $phpAdmission = object($compiler->php_builtin_admission ?? new \stdClass());
    if (isset($metadata->string->functions, $compiler->php_kind_predicates)) {
        foreach ($phpAdmission as $name => $_) {
            requireThat(isset($metadata->string->functions->$name) || isset($compiler->php_kind_predicates->$name),
                "Unknown PHP admission target: $name");
        }
    }
    $extentFamilies = [];
    foreach (object($compiler->generic_syntax ?? new \stdClass()) as $family => $arguments) {
        requireThat(preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/D', $family) && $arguments === ['type', 'integer_extent'], 'Unsupported generic syntax: ' . $family);
        $extentFamilies[] = var_export($family, true);
    }
    $definitions = compilerTypePlan($metadata, $facts, $types, $providers);
    $valueTypeRequires = '';
    foreach ($definitions as $definition) $valueTypeRequires .= "require_once __DIR__ . '/{$definition['class']}.php';\n";
    if ($runtime !== null) {
        $nullIdentity = $metadata->source_types->null;
        requireThat(hasValue($runtime, $nullIdentity), "Compiler null requires published $nullIdentity");
    }
    $metadata = clone $metadata;
    $integerMembers = array_keys(array_filter($definitions, static fn(array $d): bool => $d['strategy'] === 'integer'));
    $compiler = compilerFamilyPlan($metadata, $definitions, $types);
    // Derive only universal promises from normalized rows, including reduced publications.
    $integerOps = ['add', 'subtract', 'multiply', 'divide', 'remainder'];
    $integerCompounds = true;
    $commonMax = PHP_INT_MAX;
    $wordPairs = [];
    foreach ($compiler->promotions ?? [] as $row) {
        if ($row->execution_type === 'int64' && $row->result === 'int64' && array_intersect($row->operators, $integerOps)) {
            $wordPairs[$row->left][$row->right] = $row;
        }
    }
    foreach ($integerMembers as $member) {
        $commonMax = min($commonMax, PHP_INT_MAX >> (63 - digits($types[$member])));
        $same = $compiler->arithmetic->$member ?? null;
        $integerOps = array_intersect($integerOps, array_keys((array) ($same->operators ?? [])));
        $integerCompounds = $integerCompounds && ($same->compound ?? false);
        if ($member === 'int64') continue;
        $forward = $wordPairs[$member]['int64'] ?? null;
        $reverse = $wordPairs['int64'][$member] ?? null;
        $integerOps = array_intersect($integerOps, $forward->operators ?? [], $reverse->operators ?? []);
        $integerCompounds = $integerCompounds && !array_diff($integerOps, $forward->compound_operators ?? []);
    }
    $metadata->compiler = $compiler;
    $families = compilerLiteralFamilies($definitions);
    $files = [];
    $interface = $metadata->compiler->interfaces->iterator ?? null;
    if ($interface !== null) {
        fields($metadata->compiler->interfaces, ['iterator']);
        fields($interface, ['name', 'type_parameters', 'method', 'result', 'parameter', 'optional_key_parameter', 'visibility', 'receiver']);
        fields($interface->parameter, ['type_argument', 'mode']);
        fields($interface->optional_key_parameter, ['type_argument', 'mode']);
        requireThat($interface->type_parameters === 1 && $interface->result === 'bool_t'
            && $interface->parameter->type_argument === 0 && $interface->parameter->mode === 'reference'
            && $interface->optional_key_parameter->type_argument === 1 && $interface->optional_key_parameter->mode === 'reference'
            && $interface->visibility === 'public' && $interface->receiver === 'mutable_reference', 'Unsupported Iterator contract');
        requireThat(preg_match('/^[A-Za-z_][A-Za-z_0-9]*$/D', $interface->name) === 1
            && preg_match('/^[A-Za-z_][A-Za-z_0-9]*$/D', $interface->method) === 1, 'Invalid interface identifier');
    }
    $files['types/interfaces.php'] = strtr(readFile(__DIR__ . '/../templates/collections/iterator_contract.php.tpl'), [
        '@name@' => var_export($interface?->name, true), '@method@' => var_export($interface?->method, true),
    ]);
    $contract = $textBindings['to_string'] ?? null;
    if ($contract !== null && $runtime === null) {
        requireThat($contract['integers'] === 'decimal', 'Unsupported integer formatter');
        $contract['integers'] = [];
        foreach ($types as $key => $type) {
            if (!isset($textBindings['explicit_formatters'][$key]) && ($type['signed'] || digits($type) < 64)) {
                $contract['integers'][$key] = $textBindings['explicit_formatters']['int64']['symbol'];
            }
        }
    }
    $files['types/interfaces.php'] .= strtr(readFile(__DIR__ . '/../templates/core/stringable_contract.php.tpl'), [
        '@name@' => var_export($contract['interface'] ?? null, true),
        '@method@' => var_export($contract['method'] ?? null, true),
        '@source@' => var_export($contract === null ? null : "interface {$contract['interface']} { {$contract['result']} {$contract['method']}(); };", true),
    ]);
    $conversions = compilerConversionPlan($metadata, $definitions, $types, $facts, $textBindings['explicit_formatters'] ?? []);
    $conditions = compilerConditionPlan($compiler, $definitions);
    $comparisons = compilerComparisonPlan($compiler, $definitions, names(at(at($metadata, 'string'), 'operations')));
    $binary = compilerBinaryPlan($compiler, $definitions, $comparisons, $types, names(at(at($metadata, 'string'), 'operations')));
    foreach ($definitions as $identity => $definition) {
        // Integer providers use native scalar storage, value copy, move and zero initialization.
        // A catalog without strict identity cannot publish the Integer promise.
        if ($definition['strategy'] === 'integer' && isset($compiler->strict_identity)) {
            requireThat(isset($binary[$identity]['identical'], $binary[$identity]['not_identical'])
                && digits($types[$identity]) <= 63, "Invalid generic Integer provider: $identity");
        }
    }
    $output = compilerOutputPlan($compiler, $definitions);
    $fromString = compilerFromStringPlan($compiler, $definitions);
    $phpOutputTransport = [
        'echo_int' => 'integer', 'echo_uint' => 'unsigned_integer', 'echo_float' => 'floating',
        'echo_php_bool' => 'boolean', 'echo_null' => 'null_value', 'discard' => 'discard',
    ];
    $updates = compilerUpdatePlan($compiler, $definitions);
    $unary = compilerUnaryPlan($compiler, $definitions);
    validateCompilerLoweringSafety($compiler, $binary, $unary);
    $promotions = compilerPromotionPlan($compiler, $conversions, $definitions, $binary);
    $numericPromotion = compilerNumericPromotions($promotions, $definitions, $types, $binary, $conversions);
    // The transport domain preserves all bits without exposing arithmetic or literal conversion.
    // A selected key policy can still observe the original bits in opaque storage.
    $optionalRequires = '';
    foreach (object($compiler->published_transport_types ?? new \stdClass()) as $identity => $module) {
        requireThat(is_string($module) && isset($types[$identity], $compiler->modules->$module) && !isset($definitions[$identity]),
            'Invalid published transport type: ' . $identity);
        $standaloneWord = $runtime === null && $identity === 'uint64' && ($intrinsics['numeric_word_fingerprint'] ?? false);
        if (!$standaloneWord && ($runtime === null || !hasType($runtime, $identity))) continue;
        $export = $standaloneWord ? null : typeExport($providers, $identity);
        $declarations = ['inferred_local' => true, 'global_storage' => !$standaloneWord, 'instance_field' => true];
        // Detached uint64 fields use the existing typed word; process-lifetime storage stays gated.
        if ($standaloneWord) $declarations['static_property'] = false;
        $definitions[$identity] = ['class' => $identity, 'cpp' => $export['symbol'] ?? '::scpp::uint64',
            'aliases' => [$identity], 'strategy' => 'transport', 'literal_family' => null, 'literals' => [],
            'copy_semantics' => 'trivial', 'required_module' => $module, 'declarations' => $declarations];
        if ($export !== null) $definitions[$identity]['cpp_header'] = providerHeader($providers, $export['provider']);
        $optionalRequires .= "require_once __DIR__ . '/$identity.php';\n";
    }
    $moduleTypes = ($runtime['regex_records'] ?? []) + ($runtime['json_handles'] ?? []) + ($runtime['resource_types'] ?? []);
    foreach ($textBuilders + $moduleTypes as $identity => $builder) {
        $definitions[$identity] = ['class' => $identity, 'cpp' => "::scpp::$identity",
            'cpp_header' => $builder['header'], 'aliases' => [$identity], 'strategy' => $builder['strategy'] ?? 'builder',
            'literal_family' => null, 'literals' => [], 'copy_semantics' => 'owning', 'required_module' => $builder['module'] ?? null,
            'declarations' => ['inferred_local' => true, 'global_storage' => true, 'instance_field' => true]];
        $optionalRequires .= "require_once __DIR__ . '/$identity.php';\n";
    }
    $signedEnumStorage = $unsignedEnumStorage = [];
    foreach ($definitions as $identity => $definition) {
        if ($definition['strategy'] === 'integer' && $types[$identity]['bits'] < 64) {
            $width = $types[$identity]['bits'];
            $class = 'type_' . $definition['class'] . '::class';
            if ($types[$identity]['signed']) $signedEnumStorage[$width] = $class;
            else $unsignedEnumStorage[$width] = $class;
        }
        $keyContract = $runtime['hashes']['key_contracts'][$identity] ?? null;
        $typeTraits = $keyContract === null ? '' : "\tuse hash_key_specializations;\n";
        if ($keyContract === null && in_array($intrinsics['key_policies'][$identity] ?? null, ['bytes', 'word'], true)) {
            $typeTraits .= "\tuse hash_key_policy;\n";
        }
        if ($keyContract === null && $definition['strategy'] === 'integer') {
            // Semantic key eligibility is independent of native collection publication.
            $policy = isset($runtime['hashes']['key_contracts']['int64']) ? 'integer_hash_policy' : 'hash_key_policy';
            $typeTraits .= "\tuse $policy;\n";
        }
        $sequence = in_array($identity, positionIndexKeys($runtime), true)
            || (isset($runtime['vectors']) && in_array($identity, concreteRecipe('collections/vector')->application_scalar_elements, true));
        if ($keyContract !== null || $sequence
            || (isset($runtime['hashes']) && in_array($identity, concreteRecipe('collections/hash')->application_scalar_values, true))) {
            $typeTraits .= "\tuse published_scalar_collection;\n\n";
        }
        if (isset($updates[$identity])) $typeTraits .= "\tuse scalar_update_spelling;\n";
        if ($sequence) $typeTraits .= "\tuse collection_specializations;\n";
        if (isset($copyable[$identity])) $typeTraits .= "\tuse copyable_value_type;\n";
        if (isset($nativeStorage[$identity])) $typeTraits .= "\tuse managed_value_storage;\n\n";
        $phpOutput = $compiler->php_scalar_output->$identity ?? null;
        if ($phpOutput !== null && isset($output['int64'])) {
            requireThat(isset($phpOutputTransport[$phpOutput]), 'Unknown PHP scalar output');
            $output[$identity] = ['header' => $output['int64']['header'], 'php' => true,
                'symbol' => $phpOutput === 'discard' ? 'static_cast<void>' : "scpp::$phpOutput",
                'transport' => $phpOutputTransport[$phpOutput]];
        }
        $methods = compilerDeclarations($definition['declarations']) . compilerOutput($output[$identity] ?? null) . compilerConversions($conversions, $definitions, $identity, $fromString[$identity] ?? null) . compilerConditions($conditions, $identity) . compilerBinary($compiler, $definitions, $identity, $binary, $types) . compilerUpdates($updates[$identity] ?? []) . compilerUnary($unary[$identity] ?? [], $identity, $definitions, $types);
        if ($contract !== null && (isset($textBindings['explicit_formatters'][$identity]) || $identity === 'string'
            || isset($contract['integers'][$identity]) || isset($contract['builders'][$identity]))) {
            $builder = isset($contract['builders'][$identity]);
            $header = $builder ? $contract['builders'][$identity] : 'scpp/to_string.hpp';
            if (isset($contract['integers'][$identity])) $header = 'scpp/numeric/to_string.hpp';
            $symbol = $builder ? $contract['method'] : '::scpp::to_string';
            if ($runtime === null) {
                $symbol = $textBindings['explicit_formatters'][$identity]['symbol'] ?? $contract['integers'][$identity] ?? $contract['identity'];
                $header = '';
            }
            $mode = $builder ? 'receiver_method: true' : 'free_receiver: true';
            $service = '';
            if ($builder && $runtime === null) {
                $symbol = $identity . '_to_string';
                $service = ", service_name: '$symbol'";
            }
            $borrow = $builder || $identity === 'string' ? 1 : 0;
            // Existing scalar conversions retain their constant facts and direct lowering.
            $existing = isset($textBindings['explicit_formatters'][$identity]) || $identity === 'string';
            $methods .= "\n\tpublic function native_string_formatter(bool \$fallback = false): ?runtime_function\n\t{\n"
                . ($existing ? "\t\tif (\$fallback) return null;\n" : '')
                . "\t\tstatic \$binding = null;\n\t\treturn \$binding ??= new runtime_function('{$contract['method']}', [\$this], type_string::instance(), '$symbol', '$header', "
                . "const_reference_mask: $borrow, $mode, retains_receiver: false, exact_arguments: true$service);\n\t}\n";
        }
        $kind = isset($types[$identity]) ? 'integer' : $definition['strategy'];
        if (($kinds[$kind] ?? null) === 'scalar') {
            $methods .= "\n\tpublic function scalar_kind(): ?value_kind { return value_kind::$kind; }\n";
        }
        if (isset($types[$identity])) {
            $bits = digits($types[$identity]);
            $methods .= "\n\tpublic function integer_value_bits(): ?int /** ?uint8 */ { return $bits; }\n";
            if ($types[$identity]['signed']) $methods .= "\n\tpublic function integer_is_signed(): bool { return true; }\n";
        }
        if (isset($runtime['structural_encoder']) || ($intrinsics['authored_result_diagnostics'] ?? false)) {
            $encoding = match (true) {
                isset($types[$identity]) => $types[$identity]['signed'] ? 'signed_integer' : 'unsigned_integer',
                $kind === 'null' => 'null_value',
                isset($runtime['structural_encoder'][$identity]),
                ($intrinsics['authored_result_diagnostics'] ?? false) && in_array($identity, ['bool_t', 'float64', 'string'], true) => 'leaf',
                default => null,
            };
            if ($encoding !== null) $methods .= "\n\tpublic function structural_encoding(): ?encoding_shape { return encoding_shape::$encoding; }\n";
        }
        if (isset($runtime['structural_decoder'][$identity])) {
            $reader = $runtime['structural_decoder'][$identity];
            $methods .= "\n\tpublic function structural_reader(): ?string { return '$reader'; }\n";
        }
        if (isset($definition['constant_dispatch'])) {
            $methods .= "\n\tpublic function constant_dispatch(): constant_dispatch { return constant_dispatch::" . $definition['constant_dispatch'] . "; }\n";
        }
        if (($definition['cpp_header'] ?? '') !== '') {
            $header = var_export($definition['cpp_header'], true);
            $methods .= "\n\t/** @return string[] */\n\tpublic function cpp_headers(): array /** list<string> */\n\t{\n\t\treturn [$header];\n\t}\n";
        }
        if ($keyContract !== null) {
            foreach (['hash' => ['lower_cpp_hash_key', ['key']], 'equal' => ['lower_cpp_key_equal', ['left', 'right']]] as $operation => [$method, $arguments]) {
                $expression = var_export($keyContract[$operation], true);
                $parameters = [];
                foreach ($arguments as $argument) {
                    $parameters[] = 'string $' . $argument;
                    $expression = str_replace('@' . $argument . '@', "' . \$" . $argument . " . '", $expression);
                }
                $methods .= "\n\tpublic function $method(" . implode(', ', $parameters) . "): ?string\n\t{\n\t\treturn $expression;\n\t}\n";
            }
        }
        if ($definition['copy_semantics'] === 'trivial') {
            $methods .= "
\t/** Native scalar storage has no observable copy operation. */
\tpublic function cpp_trivial_value(): bool
\t{
\t\treturn true;
\t}
";
        }
        if (isset($compiler->value_types->$identity) && $definition['copy_semantics'] === 'trivial') {
            $methods .= "\n\tpublic function copy_has_no_observable_effects(): bool { return true; }\n";
        }
        if ($definition['literal_family'] === 'integer') {
            $accept = implode(' || ', array_map(static fn(string $alias): string => '($name === ' . var_export($alias, true) . ')', $definition['aliases']));
            $nativeSuffix = match ($types[$identity]['native_name']) {
                'int' => '', 'long' => 'L', 'long long' => 'LL',
                default => throw new \RuntimeException('Unsupported native signed integer literal type'),
            };
            $files['types/' . $definition['class'] . '.php'] = strtr(readFile(__DIR__ . '/../templates/scalars/signed_integer.php.tpl'), [
                '@reset_interface@' => compilerDefaultResetInterface($compiler->value_types->$identity, ' implements '),
                '@radix_cases@' => implode(', ', array_map(static fn(string $prefix, int $radix): string => var_export($prefix, true) . ' => ' . $radix, array_keys(object($compiler->integer_literals->prefixes)), array_values(object($compiler->integer_literals->prefixes)))),
                '@native_suffix@' => var_export($nativeSuffix, true),
                '@native_minimum@' => var_export('(-' . $definition['maximum'] . $nativeSuffix . ' - 1' . $nativeSuffix . ')', true),
                '@name@' => $identity, '@maximum@' => $definition['maximum'], '@magnitude@' => $definition['magnitude'],
                '@accept_names@' => $accept, '@representation@' => var_export($definition['cpp'], true),
                '@cpp_minimum@' => var_export($definition['minimum_cpp'], true), '@cpp_suffix@' => var_export($definition['suffix'], true),
                '@type_traits@' => $typeTraits, '@conversion_methods@' => $methods,
            ]);
            continue;
        }
        $limits = '';
        if ($definition['strategy'] === 'integer') {
            $type = $types[$identity];
            requireThat($type['signed'] || $type['bits'] < 64, 'Unsigned 64-bit compiler facts remain deferred');
            $maximum = decimalPredecessor(decimalPowerOfTwo(digits($type)));
            $minimum = $type['signed'] ? '(-' . $maximum . ' - 1)' : '0';
            $limits = "\t/** CONSTANTS */\n\tpublic const int MINIMUM /** $identity */ = $minimum;\n\tpublic const int MAXIMUM /** $identity */ = $maximum;\n\n";
        }
        $accept = implode(' || ', array_map(static fn(string $alias): string => '($name === ' . var_export($alias, true) . ')', $definition['aliases']));
        $literalMethods = $definition['literal_family'] === 'floating'
            ? strtr(readFile(__DIR__ . '/../templates/scalars/floating_literal_methods.php.tpl'), [
                '@minimum_exponent@' => (string)(2 - $facts['double']['max_exponent']),
                '@exponent_bias@' => (string)($facts['double']['max_exponent'] - 1),
            ]) : compilerLiteralMethods($definition);
        if ($definition['literal_family'] === 'string') $literalMethods = strtr(readFile(__DIR__ . '/../templates/strings/string_literal_methods.php.tpl'), ['@storage_header@' => var_export($definition['storage']['header'], true)]);
        $indexInterface = $definition['strategy'] === 'builder' ? ' implements text_builder_type' : '';
        $handle = isset($runtime['resource_types'][$identity]) && !isset($moduleTypes[$identity]['fields']);
        if ($handle) $indexInterface = isset($moduleTypes[$identity]['affinity']) ? ' implements ui_thread_handle' : ' implements runtime_handle_type';
        if (isset($moduleTypes[$identity]['fields']) || isset($moduleTypes[$identity]['properties'])) {
            $indexInterface = $handle ? ' implements runtime_handle_type, runtime_field_type' : ' implements runtime_field_type';
            if (isset($runtime['regex_records'][$identity])) $indexInterface = ' implements runtime_field_getters';
            $fields = [];
            foreach (($moduleTypes[$identity]['fields'] ?? $moduleTypes[$identity]['properties']) as $field => $type) {
                $class = $definitions[$type]['class'] ?? $type;
                $fields[] = "'$field' => type_{$class}::instance()";
            }
            $methods .= "\n\tpublic function runtime_field(string \$name): ?type_definition { return match (\$name) { "
                . implode(', ', $fields) . ", default => null }; }\n";
        }
        if ($identity === 'string' && isset($textBindings['string_index_read'])) {
            $read = $textBindings['string_index_read'];
            requireThat(isset($definitions[$read['key']], $definitions[$read['result']]), 'Compiler string index requires key and result types');
            $indexInterface = ' implements index_read_type';
            foreach ($textBindings['string_functions'] ?? [] as $binding) {
                if ($binding['implementation'] !== 'byte_length') continue;
                $indexInterface = ' implements scoped_byte_read_type';
                $viewHeader = var_export($textBindings['string_view']['header'], true);
                $methods .= "\n\tpublic function byte_view_header(): string { return $viewHeader; }\n";
                $methods .= "\n\tpublic function is_byte_length(runtime_function \$function): bool\n\t{\n"
                    . "\t\treturn \$function->symbol === " . var_export($binding['symbol'], true) . ";\n\t}\n";
                break;
            }
            $methods .= "\n" . compilerIndexRead('String', 'type_' . $definitions[$read['key']]['class'],
                'type_' . $definitions[$read['result']]['class'], $read['name']);
        }
        if ($identity === 'string' && isset($textBindings['string_index_write'])) {
            $write = $textBindings['string_index_write'];
            requireThat(isset($definitions[$write['key']], $definitions[$write['value']]), 'Compiler string store requires key and byte types');
            $indexInterface .= $indexInterface === '' ? ' implements index_replace_type' : ', index_replace_type';
            $methods .= "\n" . strtr(readFile(__DIR__ . '/../templates/strings/string_index_write.php.tpl'), [
                '@key@' => 'type_' . $definitions[$write['key']]['class'], '@value@' => 'type_' . $definitions[$write['value']]['class'],
                '@method@' => $write['name'],
                '@access@' => $write['name'] === 'set_byte' ? 'direct' : 'native_member',
            ]);
        }
        if ($identity === 'string' && (isset($runtime['string']) || ($intrinsics['authored_string_cardinality'] ?? false))) {
            $indexInterface .= $indexInterface === '' ? ' implements counted_collection_type' : ', counted_collection_type';
            if (isset($runtime['string'])) $indexInterface .= compilerAccessInterfaces($metadata->string, isset($textBindings['string_index_read']));
            $methods .= "\n" . readFile(__DIR__ . '/../templates/strings/string_cardinality.php.tpl');
        }
        if ($identity === 'string' && ($runtime['string']['private_observation'] ?? false)) {
            $methods .= "\n\tpublic function private_copy_allocation_only(): bool { return true; }\n";
        }
        if ($identity === 'string' && ($runtime['string']['transfer_assignment'] ?? false)) {
            $indexInterface .= $indexInterface === '' ? ' implements private_value_transfer_type' : ', private_value_transfer_type';
        }
        if (isset($moduleTypes[$identity])) {
            $indexInterface .= $indexInterface === '' ? ' implements native_module_value' : ', native_module_value';
        }
        $indexInterface .= compilerDefaultResetInterface($compiler->value_types->$identity ?? null, $indexInterface === '' ? ' implements ' : ', ');
        $hostChecks = $identity === 'float64' ? "\t\tif ((PHP_FLOAT_DIG !== 15) || (PHP_FLOAT_EPSILON !== 2.0 ** (1 - " . $facts['double']['digits'] . "))\n"
            . "\t\t\t|| (PHP_FLOAT_MIN !== 2.0 ** (2 - " . $facts['double']['max_exponent'] . "))) {\n"
            . "\t\t\tthrow new \\RuntimeException('Compiler host requires IEEE binary64');\n\t\t}\n" : '';
        $files['types/' . $definition['class'] . '.php'] = strtr(readFile(__DIR__ . '/../templates/scalars/scalar_type.php.tpl'), [
            '@name@' => $identity, '@class@' => $definition['class'], '@limits@' => $limits, '@index_interface@' => $indexInterface,
            '@accept_names@' => $accept, '@representation@' => var_export($definition['cpp'], true),
            '@constructor_checks@' => $hostChecks, '@literal_methods@' => $literalMethods, '@type_traits@' => $typeTraits, '@conversion_methods@' => $methods,
        ]);
    }
    $cases = [];
    $literalCases = [];
    $sourceSpellings = [];
    foreach ($definitions as $identity => $definition) {
        if (!in_array($identity, $definition['aliases'], true)) {
            $sourceSpellings[] = "\t\t\t" . var_export($identity, true) . ' => ' . var_export($definition['aliases'][0], true) . ',';
        }
        $aliases = implode(', ', array_map(static fn(string $alias): string => var_export($alias, true), $definition['aliases']));
        $cases[] = "\t\t\t" . $aliases . ' => type_' . $definition['class'] . '::instance(),';
        foreach ($definition['literals'] ?? [] as $word => $value) {
            $literalCases[] = "\t\t\t" . var_export($word, true) . ' => type_' . $definition['class'] . '::instance(),';
        }
    }
    [$vectorCode, $vectorCases, $vectorFamily, $applicationVectors, $fillFactories] = compilerVectorTypes($metadata, $runtime, $definitions);
    $files['types/vectors.php'] = $vectorCode;
    $carrierPolicy = $metadata->carriers ?? $metadata->split_carriers ?? null;
    [$carrierCode, $carrierCases, $carrierLiterals, $carrierTypes, $collectionHeaders] = compilerCarrierTypes($runtime ?? $intrinsics, $definitions, $carrierPolicy->payload_writes ?? null);
    // Bind only helpers supplied by this publication. A reduced SDK may omit the entire family.
    $precompiled = [];
    $tableValue = null;
    if (isset($compiler->optional_collection_abi)) {
        $abi = $compiler->optional_collection_abi;
        fields($abi, ['table_value', 'precompiled']);
        $tablePayload = at($abi, 'table_value');
        requireThat(is_string($tablePayload), 'Expected optional table payload');
        $provided = names(at($abi, 'precompiled'));
        foreach ($runtime['carriers'] ?? [] as $carrier) {
            $storage = $carrier['name'];
            if (!isset($collectionHeaders[$storage])) continue;
            if ($carrier['payload'] === $tablePayload) $tableValue = $storage;
            if (in_array($carrier['payload'], $provided, true)) $precompiled[$storage] = true;
        }
    }
    $files['types/carriers.php'] = $carrierCode . compilerPeerEquality(
        $carrierPolicy, $promotions, $binary, in_array(true, array_column($intrinsics['carriers'] ?? [], 'checked_payload_operators'), true));
    $literalCases = array_merge($literalCases, $carrierLiterals);
    $genericCases = [];
    if ($vectorFamily !== null) $genericCases[$vectorFamily] = $vectorCases;
    foreach (($runtime ?? $intrinsics)['carrier_families'] ?? [] as $family => $policy) {
        $genericCases[$family] = implode("\n", $carrierCases[$family] ?? []);
    }
    $arity = [];
    $specializations = '';
    foreach ($genericCases as $family => $matches) {
        $name = var_export($family, true);
        $matches = str_replace("\t\t\t", "\t\t\t\t", $matches);
        $arity[] = "\t\t\t$name => 1,";
        $specializations .= "\t\tif (\$family === $name) {\n\t\t\treturn match (\$element) {\n$matches\n\t\t\t\tdefault => null,\n\t\t\t};\n\t\t}\n";
    }
    [$hashCode, $hashCases, $hashFamily, $applicationHashes] = compilerHashTypes($metadata, $runtime, $definitions);
    $files['types/hashes.php'] = $hashCode;
    if ($hashFamily !== null) {
        $name = var_export($hashFamily, true);
        $arity[] = "\t\t\t$name => 2,";
        $specializations .= "\t\tif (\$family === $name) {\n$hashCases\n\t\t\treturn null;\n\t\t}\n";
    }
    // Alternate source families share the provider's canonical storage and key policy.
    $storageFamilies = [];
    $ownedCallableElements = [];
    if (isset($metadata->buffer)) {
        fields($metadata->buffer, ['source_type', 'source_families']);
        literals($metadata->buffer, ['source_type' => 'buffer']);
        fields(at($metadata->buffer, 'source_families'), ['buffer']);
    }
    $reserved = array_fill_keys(array_merge(array_keys($genericCases), array_keys($definitions),
        $metadata->boxed->families ?? [], array_keys((array) ($compiler->generic_syntax ?? [])),
        ['function', 'callback', 'shared', 'weak', 'void', 'segment', 'segment_range', 'buffer']), true);
    if ($hashFamily !== null) $reserved[$hashFamily] = true;
    foreach ($definitions as $definition) {
        foreach ($definition['aliases'] as $alias) $reserved[$alias] = true;
    }
    foreach (object($metadata) as $provider) {
        if (!isset($provider->source_families)) continue;
        $storage = textValue(at($provider, 'source_type'));
        foreach (object($provider->source_families) as $family => $grants) {
            requireThat(recordIdentifier($family), "Invalid collection family: $family");
            if ($family !== $storage) {
                requireThat(!isset($reserved[$family]), "Duplicate collection family: $family");
                $reserved[$family] = true;
                $storageFamilies[] = var_export($family, true) . ' => ' . var_export($storage, true);
            }
            $contracts = names($grants);
            requireThat(!array_diff($contracts, ['owned_callable_element']), "Unknown element contract for $family");
            if (in_array('owned_callable_element', $contracts, true)) $ownedCallableElements[] = var_export($family, true) . ' => true';
        }
    }
    if (isset($runtime['boxed_dispatch'])) {
        $files['types/boxed.php'] = compilerBoxedDefinitions($runtime, $cases, $metadata->boxed);
    }
    $inlineBoxes = null;
    if (isset($intrinsics['inline_boxed_scalars'])) {
        requireThat($runtime === null, 'Inline box profile requires a standalone compiler publication');
        $inlineBoxes = inlineBoxProfile($intrinsics['inline_boxed_scalars'], $definitions, $conversions, $kinds, $intrinsics['private_boxed_text'] ?? false);
        if ($intrinsics['private_boxed_tables'] ?? false) $inlineBoxes['private_tables'] = true;
        if ($intrinsics['private_boxed_string_keys'] ?? false) $inlineBoxes['private_string_keys'] = true;
        if ($intrinsics['private_boxed_materialized'] ?? false) $inlineBoxes['private_materialized'] = true;
        if ($intrinsics['private_boxed_packed_history'] ?? false) {
            $inlineBoxes['private_packed_history'] = true;
            foreach (['equal', 'less', 'less_equal', 'greater', 'greater_equal'] as $operator) {
                $inlineBoxes['comparisons'][$operator] = inlineBoxComparison($operator,
                    $inlineBoxes['tags'], $definitions, $promotions, $binary, $kinds);
            }
            $inlineBoxes['arithmetic'] = inlineBoxArithmetic($inlineBoxes['tags'], $definitions, $promotions, $binary, $kinds);
        }
        if ($intrinsics['private_boxed_json_probe'] ?? false) $inlineBoxes['private_json_probe'] = true;
        $files['types/boxed.php'] = renderInlineBoxTypes($inlineBoxes['families'], $cases, $inlineBoxes['private_tables'] ?? false,
            $inlineBoxes['owned_text'] ?? false, $inlineBoxes['private_materialized'] ?? false,
            sourceKeys: $inlineBoxes['private_packed_history'] ?? false);
    }
    $runtimeTypes = [];
    foreach ($definitions as $identity => $definition) $runtimeTypes[$identity] = $definition['class'];
    foreach ($runtime['vectors'] ?? [] as $vector) {
        if (isset($definitions[$vector['element']])) {
            $runtimeTypes[$vector['name']] = $runtimeTypes[$vector['source_type']] = $vector['name'];
        }
    }
    foreach ($runtime['regex_vectors'] ?? [] as $vector) $runtimeTypes[$vector['name']] = $vector['name'];
    foreach (array_keys($runtime['regex_shapes'] ?? []) as $shape) $runtimeTypes[$shape] = $shape;
    $runtimeTypes += $carrierTypes;
    foreach ($runtime['hashes']['specializations'] ?? [] as $hash) {
        if (isset($runtimeTypes[$hash['key']], $runtimeTypes[$hash['value']])) $runtimeTypes[$hash['name']] = $hash['name'];
    }
    if (isset($runtime['boxed_dispatch'])) {
        foreach ($runtime['boxed']['families'] as $box) $runtimeTypes[$box['name']] = $box['name'];
    }
    $runtimeCases = array_merge(compilerJsonCases($runtime, $runtimeTypes), compilerResourceCases($runtime, $runtimeTypes));
    if ($inlineBoxes['owned_text'] ?? false) {
        $allPredicates = $inlineBoxes['private_materialized'] ?? false;
        foreach (object(at($compiler, 'php_kind_predicates')) as $name => $kind) {
            requireThat(preg_match('/^is_[a-z]+$/D', $name) === 1 && is_string($kind) && isset($kinds[$kind]),
                "Invalid PHP kind predicate $name");
            if (!$allPredicates && !in_array($name, ['is_int', 'is_string'], true)) continue;
            $runtimeCases[] = "\t\t\t'php:func:$name' => \$bindings[\$key] ??= new php_kind_predicate(value_kind::$kind),";
            if ($allPredicates) {
                $function = "new prepared_kind_predicate('$name', type_mixed::instance(), value_kind::$kind, null)";
                $runtimeCases[] = "\t\t\t'general:func:$name' => \$bindings['mixed:$name'] ??= new runtime_overloads([1 => [type_mixed::class => $function]]),";
            }
        }
    }
    if (isset($runtime['structural_encoder'])) {
        $context = isset($runtimeTypes['mixed']) ? 'type_mixed::instance()' : 'null';
        $runtimeCases[] = "\t\t\t'php:func:var_dump' => \$bindings[\$key] ??= new dump_contract([], list_context: $context),";
    }
    if ($intrinsics['authored_result_diagnostics'] ?? false) {
        $context = ($inlineBoxes['private_packed_history'] ?? false) ? 'type_mixed::instance()' : 'null';
        $runtimeCases[] = "\t\t\t'php:func:var_dump' => \$bindings[\$key] ??= new dump_contract([], list_context: $context, portable: true),";
    }
    if (isset($runtime['query_builder'])) $runtimeCases[] = compilerQueryBuilder($runtime['query_builder'], $runtimeTypes);
    foreach ($runtime['regex']['callbacks'] ?? [] as $name => $binding) {
        $key = $binding['callbackSurface'] . ':func:' . $name;
        $input = 'type_' . $runtimeTypes[$binding['input']] . '::instance()';
        $table = $binding['table'] ? 'true' : 'false';
        $countOutput = $binding['countOutput'] ? 'true' : 'false';
        if (isset($binding['rows'])) {
            $allowed = $runtime['regex']['php_constants']['PREG_OFFSET_CAPTURE'] | $runtime['regex']['php_constants']['PREG_UNMATCHED_AS_NULL'];
            $rows = [];
            foreach ($binding['rows'] as $row => $header) {
                $type = $runtimeTypes[$row];
                $flags = $runtime['regex']['callback_rows'][$row]['flags'];
                $headers = [];
                foreach ($binding['subjects'] as $subject => $_) {
                    $provider = $runtime['regex']['callback_rows'][$row]['subjects'][$subject];
                    $headers[] = "type_{$runtimeTypes[$subject]}::class => '$provider'";
                }
                $rows[] = "type_$type::instance()->name => new regex_callback_overload_row(type_$type::instance(), [" . implode(', ', $headers) . "], $flags)";
            }
            $subjects = [];
            foreach ($binding['subjects'] as $subject => $result) {
                $type = $runtimeTypes[$subject];
                $subjects[] = "type_$type::class => type_{$runtimeTypes[$result]}::instance()";
            }
            $patterns = [];
            foreach ($binding['pattern_inputs'] ?? [] as $pattern) {
                $type = $runtimeTypes[$pattern];
                $patterns[] = "type_$type::class => type_$type::instance()";
            }
            $runtimeCases[] = "\t\t\t'$key' => \$bindings[\$key] ??= new regex_callback_overloads('$name', $table, $allowed, [" . implode(', ', $rows) . "], [" . implode(', ', $subjects) . "], [" . implode(', ', $patterns) . "]),";
            continue;
        }
        $runtimeCases[] = "\t\t\t'$key' => \$bindings[\$key] ??= new regex_callback_function('$name', $input, $table, '{$binding['callbackHeader']}', $countOutput),";
    }
    foreach (($runtime ?? $intrinsics)['collection_transforms'] ?? [] as $name) {
        $surface = in_array($name, ['array_map', 'array_filter', 'in_array'], true) ? 'php' : 'general';
        $runtimeCases[] = "\t\t\t'$surface:func:$name' => runtime_factory::$name,";
    }
    foreach ($fillFactories as $source => $resultFamily) {
        $family = var_export($resultFamily, true);
        $runtimeCases[] = "\t\t\t'general:func:$source' => \$bindings[\$key] ??= new collection_fill_factory('$source', $family),";
    }
    // Published aliases delegate to the same canonical type-owned signatures as application concrete types.
    foreach (array_merge($runtime['vectors'] ?? [], $runtime['hashes']['specializations'] ?? []) as $collection) {
        $elements = isset($collection['element']) ? [$collection['element']] : [$collection['value'], $collection['key']];
        foreach ($elements as $element) if (!isset($runtimeTypes[$element])) continue 2;
        $source = $collection['source_type'] ?? ($collection['source_family'] . '<' . implode(',', $elements) . '>');
        $recipe = isset($collection['element']) ? vectorConcreteRecipe($collection) : hashConcreteRecipe($collection);
        $visible = concreteRecipe($recipe)->source_methods ?? null;
        foreach ($collection['methods'] as $method) {
            $name = $method['name'];
            if (!isset($visible->$name)) continue;
            $keys = array_map(static fn($flavor) => var_export("$flavor:$source:$name", true), ['php', 'cpp', 'js']);
            $runtimeCases[] = "\t\t\t" . implode(', ', $keys) . " => type_{$collection['name']}::instance()->runtime_method('$name'),";
        }
    }

    if ($inlineBoxes['private_tables'] ?? false) {
        foreach (array_keys($inlineBoxes['families']) as $family) {
            $clearFlavors = ($inlineBoxes['private_materialized'] ?? false) ? ['php', 'cpp', 'js'] : ['php'];
            $clearKeys = array_map(static fn($flavor) => var_export("$flavor:$family:clear", true), $clearFlavors);
            $runtimeCases[] = "\t\t\t" . implode(', ', $clearKeys) . " => \$bindings[\$key] ??= new runtime_function('clear', [type_$family::instance()], type_void::instance(), 'clear', '', reference_mask: 1, receiver_method: true),";
            if ($inlineBoxes['private_materialized'] ?? false) foreach (['has', 'remove'] as $name) {
                $keys = array_map(static fn($flavor) => var_export("$flavor:$family:$name", true), ['php', 'cpp', 'js']);
                $receiverReference = (int)($name === 'remove');
                $variants = [];
                foreach (['int64', 'string'] as $keyType) {
                    $borrow = (1 - $receiverReference) | ($keyType === 'string' ? 2 : 0);
                    $variants[] = "type_$keyType::class => new runtime_function('$name', [type_$family::instance(), type_$keyType::instance()], type_bool::instance(), 'boxed.$name', '', reference_mask: $receiverReference, const_reference_mask: $borrow, receiver_method: true, php_exact_inputs: 2, service_name: library_value::BOXED_SERVICE)";
                }
                $runtimeCases[] = "\t\t\t" . implode(', ', $keys) . " => \$bindings['$family:$name'] ??= new runtime_overloads([2 => [" . implode(', ', $variants) . "]], argument_index: 1, receiver_method: true),";
            }
        }
    }

    foreach ($runtime['boxed']['families'] ?? [] as $family) {
        if (!isset($runtime['boxed_dispatch'])) continue;
        $source = $family['name'];
        $header = providerHeader($runtime['submodules'], typeExport($runtime['submodules'], $source)['provider']);
        if ($source === 'mixed') {
            foreach ($runtime['mixed_predicates'] ?? [] as $name => $kind) {
                $runtimeCases[] = "\t\t\t'php:func:$name' => \$bindings[\$key] ??= new php_kind_predicate(value_kind::$kind),";
                $function = "new runtime_function('$name', [type_mixed::instance()], type_bool::instance(), '::scpp::$name', '$header', const_reference_mask: 1";
                $runtimeCases[] = "\t\t\t'general:func:$name' => \$bindings['mixed:$name'] ??= new runtime_overloads([1 => [type_mixed::class => $function, php_exact_inputs: 1)]]),";
            }
        }
        foreach ($family['source_collection']['methods'] as $name => $binding) {
            if ($name === 'clear') {
                $keys = array_map(static fn($flavor) => var_export("$flavor:$source:$name", true), ['php', 'cpp', 'js']);
                $runtimeCases[] = "\t\t\t" . implode(', ', $keys) . " => \$bindings['$source:$name'] ??= new runtime_function('$name', [type_$source::instance()], type_void::instance(), '$binding', '$header', reference_mask: 1, receiver_method: true),";
                continue;
            }
            $variants = [];
            foreach ($family['source_collection']['key_types'] as $keyType) {
                $keyClass = $definitions[$keyType]['class'];
                $referenceMask = $name === 'remove' ? 1 : 0;
                $constMask = $name === 'has' ? 1 : 0;
                if ($keyType === 'string') $constMask |= 2;
                $variants[] = "type_$keyClass::class => new runtime_function('$name', [type_$source::instance(), type_$keyClass::instance()], type_bool::instance(), '$binding', '$header', reference_mask: $referenceMask, const_reference_mask: $constMask, receiver_method: true, php_exact_inputs: 2)";
            }
            $keys = array_map(static fn($flavor) => var_export("$flavor:$source:$name", true), ['php', 'cpp', 'js']);
            $runtimeCases[] = "\t\t\t" . implode(', ', $keys) . " => \$bindings['$source:$name'] ??= new runtime_overloads([2 => [" . implode(', ', $variants) . "]], argument_index: 1, receiver_method: true),";
        }
    }

    foreach ($textBindings['string_functions'] ?? [] as $name => $binding) {
        if (!isset($runtimeTypes[$binding['result']])) continue;
        $parameters = [];
        foreach ($binding['parameters'] as $type) {
            if (!isset($runtimeTypes[$type])) continue 2;
            $parameters[] = 'type_' . $runtimeTypes[$type] . '::instance()';
        }
        $result = $runtimeTypes[$binding['result']];
        if (isset($binding['adapters'])) {
            foreach ($binding['adapters'] as $flavor => $adapter) {
                $scope = $flavor === 'php' || isset($adapter['free']) ? 'func' : $binding['parameters'][0];
                $key = "$flavor:$scope:" . $adapter['name'];
                if (isset($binding['overloads'])) {
                    $rows = [];
                    $project = $binding['project_selector'] ?? false;
                    if ($project) requireThat(count($phpAdmission[$name] ?? []) === max(array_keys($binding['overloads'])),
                        "Incomplete PHP union argument policy for $name");
                    foreach ($binding['overloads'] as $argumentCount => $variants) {
                        $byType = [];
                        $boxes = $project ? array_column($runtime['boxed']['families'] ?? [], 'name') : [];
                        foreach ($boxes as $box) {
                            $types = reset($variants);
                            $types[0] = $box;
                            $variants[$box] = $types;
                        }
                        foreach ($variants as $input => $types) {
                            if (!isset($runtimeTypes[$input])) continue;
                            $params = array_map(static fn($type) => 'type_' . $runtimeTypes[$type] . '::instance()', $types);
                            $constRefs = stringAdapterConstReferenceMask($types);
                            $boxed = in_array($input, $boxes, true);
                            $header = $boxed ? "scpp/php/{$name}_$input.hpp" : $adapter['header'];
                            $symbol = $boxed ? $adapter['symbol'] . '_' . $input : $adapter['symbol'];
                            if ($boxed) $constRefs |= 1;
                            $overload = $boxed ? 'false' : 'true';
                            $policy = $project ? compilerPhpAdmission($phpAdmission, $name, $argumentCount, allowPrefix: true) : '';
                            if (isset($binding['roles'])) {
                                $role = $binding['roles'][$argumentCount][$input] ?? '';
                                requireThat(preg_match('/^[a-z][a-z0-9_]*$/D', $role) === 1, "Invalid role for $name/$argumentCount/$input");
                                $symbol .= '.' . $role;
                                $policy .= ', service_name: ' . var_export($symbol, true);
                            }
                            $byType[] = 'type_' . $runtimeTypes[$input] . "::class => new runtime_function('$name', ["
                                . implode(', ', $params) . "], type_$result::instance(), '$symbol', '$header', '$flavor', overloaded_first: $overload, const_reference_mask: $constRefs$policy)";
                        }
                        $rows[] = "$argumentCount => [" . implode(', ', $byType) . ']';
                    }
                    $runtimeCases[] = "\t\t\t'$key' => \$bindings[\$key] ??= new runtime_overloads([" . implode(', ', $rows) . ']' . ($project ? ', project_selector: true' : '') . '),';
                    continue;
                }
                $types = stringAdapterOrder($adapter['parameters'] ?? $binding['parameters'], $adapter);
                $arguments = array_map(static fn($type) => 'type_' . $runtimeTypes[$type] . '::instance()', $types);
                $adapterResult = $adapter['result'] ?? $result;
                $requiredCount = $adapter['required_parameters'] ?? $binding['required_parameters'] ?? null;
                $required = $requiredCount === null ? '' : ', required_parameters: ' . $requiredCount;
                if (isset($adapter['reference_parameters'])) {
                    $required .= ', reference_mask: ' . array_sum(array_map(static fn($i) => 1 << $i, $adapter['reference_parameters']));
                }
                $constRefs = stringAdapterConstReferenceMask($types);
                if ($constRefs) $required .= ', const_reference_mask: ' . $constRefs;
                if ($flavor === 'php') $required .= compilerPhpAdmission($phpAdmission, $name, count($types), $adapter['reference_parameters'] ?? []);
                $symbol = $adapter['symbol'];
                $header = $adapter['header'];
                if (isset($binding['roles'])) $required .= ', service_name: ' . var_export($symbol, true);
                $adapterFlavor = ", '$flavor'";
                if (isset($binding['direct_header'])) {
                    if (isset($adapter['search_offset']) && !isset($adapter['body'])) {
                        $policy = '::scpp::str::search_policy::' . $adapter['search_offset'];
                        $required .= ", full_arity_argument: '$policy', policy_name: '{$adapter['search_offset']}'";
                    }
                    $symbol = '::' . (isset($adapter['body']) ? $adapter['symbol'] : $binding['symbol']);
                    $header = isset($adapter['body']) ? $adapter['header'] : $binding['direct_header'];
                    $adapterFlavor = '';
                }
                if (isset($adapter['parameter_names'])) {
                    $names = array_map(static fn(string $label): string => var_export($label, true), $adapter['parameter_names']);
                    $required .= ', parameter_names: [' . implode(', ', $names) . ']';
                }
                $call = "new runtime_function('$name', [" . implode(', ', $arguments)
                    . "], type_$adapterResult::instance(), '$symbol', '$header'$adapterFlavor$required)";
                if ($key === 'php:func:implode' && ($hashes = stringJoinHashes($runtime)) !== []) {
                    $vector = $runtimeTypes[$types[1]];
                    $variants = ["type_$vector::class => $call"];
                    foreach ($hashes as $hash) {
                        $type = 'type_' . $hash['name'];
                        $variants[] = "$type::class => new runtime_function('implode', [type_string::instance(), $type::instance()], type_string::instance(), '::scpp::php::implode', 'scpp/php/implode_hash.hpp', const_reference_mask: 3)";
                    }
                    $call = 'new runtime_overloads([2 => [' . implode(', ', $variants)
                        . "]], argument_index: 1, list_context: type_$vector::instance())";
                }
                $keys = [$key];
                if ($flavor === 'php') foreach ($binding['php_aliases'] ?? [] as $alias) $keys[] = "php:func:$alias";
                $bindingKeys = implode(', ', array_map(static fn($k) => var_export($k, true), $keys));
                $runtimeCases[] = "\t\t\t$bindingKeys => \$bindings[\$key] ??= $call,";
            }
            continue;
        }
        $keys = [$binding['members'] ? "php:func:$name" : "func:$name"];
        foreach ($binding['members'] as $flavor => $member) $keys[] = "$flavor:string:$member";
        $policy = compilerPhpAdmission($phpAdmission, $name, count($parameters));
        if (isset($binding['roles'])) $policy .= ', service_name: ' . var_export($binding['symbol'], true);
        $labels = implode(', ', array_map(static fn($key) => var_export($key, true), $keys));
        $runtimeCases[] = "\t\t\t$labels => \$bindings['$name'] ??= new runtime_function('$name', ["
            . implode(', ', $parameters) . "], type_$result::instance(), '{$binding['symbol']}', '{$binding['header']}'$policy),";
    }
    if ($runtime === null && ($intrinsics['numeric_word_fingerprint'] ?? false)) {
        $runtimeCases[] = "\t\t\t'general:func:stable_hash_string_u64' => \$bindings[\$key] ??= new runtime_function("
            . "'stable_hash_string_u64', [type_string::instance()], type_uint64::instance(), 'numeric.word_fingerprint', '', "
            . "const_reference_mask: 1, required_module: 'runtime-numeric', service_name: 'numeric.word_fingerprint'),";
    }
    foreach (compilerBuilderCases($textBuilders, $runtimeTypes) as $case) $runtimeCases[] = $case;
    foreach (compilerCliCases($runtime ?? $intrinsics, $runtimeTypes) as $case) $runtimeCases[] = $case;
    foreach ($runtime['text_helpers'] ?? [] as $name => $binding) {
        $resultModule = $definitions[$binding['result']]['required_module'] ?? null;
        $call = compilerTextBinding($name, $binding, $runtimeTypes, $resultModule);
        if ($call === null) continue;
        $runtimeCases[] = "\t\t\t'general:func:$name' => \$bindings[\$key] ??= $call,";
    }
    foreach ($runtime['datetime']['operations'] ?? [] as $op) {
        $sourceNames = array_filter(['general' => $op['source_name'], 'php' => $op['php_name']]);
        if ($sourceNames === []) continue;
        foreach ([...$op['parameters'], $op['result']] as $type) {
            requireThat($type === 'void' || isset($runtimeTypes[$type]), 'Datetime binding requires a compiler type: ' . $type);
        }
        $arguments = array_map(static fn(string $type): string => 'type_' . $runtimeTypes[$type] . '::instance()', $op['parameters']);
        $result = $op['result'] === 'void' ? 'void' : $runtimeTypes[$op['result']];
        $symbol = '::' . $runtime['datetime']['namespace'] . '::' . $op['name'];
        $mask = (1 << count($arguments)) - 1;
        $admission = $op['required'] < count($arguments) ? "required_parameters: {$op['required']}" : 'exact_arguments: true';
        foreach ($sourceNames as $surface => $name) {
            $runtimeCases[] = "\t\t\t'$surface:func:$name' => \$bindings[\$key] ??= new runtime_function('$name', ["
                . implode(', ', $arguments) . "], type_$result::instance(), '$symbol', '{$op['header']}', const_reference_mask: $mask, required_module: 'runtime-datetime', service_name: 'datetime:{$op['name']}', $admission),";
        }
    }
    array_push($runtimeCases, ...compilerModuleFunctionCases($runtime, $runtimeTypes));
    $mtResultBinding = '';
    if ($runtime['mt_segments'] ?? false) {
        $result = $runtime['mt_join_result'];
        $type = $runtimeTypes[$result['type']] ?? throw new \RuntimeException('MT join result has no compiler type');
        $collect = trim(template('collections/mt_join_result', [
            'type' => typeExport($runtime['submodules'], $result['type'])['symbol'], 'append' => $result['append'],
        ]));
        $mtResultBinding = "\tpublic static function mt_join_result(): type_definition { return type_$type::instance(); }\n"
            . "\tpublic const string MT_JOIN_COLLECT = " . var_export($collect, true) . ";\n";
        $cases[] = "\t\t\t'segment_range' => type_segment_range::instance(),";
        $runtimeCases[] = "\t\t\t'func:balanced_range' => \$bindings[\$key] ??= new runtime_function('balanced_range', "
            . "[type_int64::instance(), type_int64::instance(), type_int64::instance()], type_segment_range::instance(), "
            . "'::scpp::mt::balanced_range', 'scpp/mt_segment.hpp', parameter_names: ['length', 'parts', 'part']),";
    }
    $exportedNames = array_column(array_merge($runtime['types'] ?? [], $runtime['values'] ?? []), 'name');
    if (isset($runtime['string'])) $exportedNames[] = $runtime['string']['name'];
    $exportedNames = array_merge($exportedNames, array_keys((array) ($runtime['aliases'] ?? [])));
    $shortTypes = implode(', ', array_map(static fn($name) => var_export($name, true), $exportedNames));
    $constantCases = [];
    foreach ($runtime['resource_modules'] ?? [] as $module => $catalog) {
        foreach ($catalog['constants'] as $name => $value) {
            $constantCases[] = "\t\t\t'general:const:$name' => \$constants[\$key] ??= new runtime_integer_constant(\$key, $value, 'runtime-$module'),";
            $constantCases[] = "\t\t\t'const:$name' => \$constants[\$key] ??= new runtime_integer_constant(\$key, $value, 'runtime-$module'),";
        }
    }
    foreach (FUNCTION_MODULES as $family) {
        foreach ($runtime[$family]['php_constants'] ?? [] as $name => $value) {
            $module = $runtime[$family]['module'];
            $constantCases[] = "\t\t\t'const:$name' => \$constants[\$key] ??= new runtime_integer_constant(\$key, $value, '$module'),";
        }
    }
    foreach ($textBindings['php_integer_constants'] ?? [] as $name => $value) {
        $constantCases[] = "\t\t\t'const:$name' => \$constants[\$key] ??= new runtime_integer_constant(\$key, $value),";
    }
    $moduleCases = [];
    foreach ($definitions as $definition) {
        if ($definition['required_module'] === null) continue;
        $aliases = implode(', ', array_map(static fn(string $name): string => var_export($name, true), $definition['aliases']));
        $moduleCases[] = "\t\t\t$aliases => " . var_export($definition['required_module'], true) . ',';
    }
    if ($runtime !== null && isset($metadata->json)) {
        foreach (array_merge(...array_values(JSON_HANDLE_GROUPS)) as $name) {
            if (!isset($definitions[$name])) $moduleCases[] = "\t\t\t'$name' => " . var_export(JSON_HANDLE_MODULE, true) . ',';
        }
    }
    $exception = $runtime === null ? coreExceptionBinding($metadata) : ($runtime['exception'] ?? null);
    $asyncTypes = array_map(static fn(string $name): string => 'type_' . $name . '::class', array_unique($runtimeTypes));
    if ($collectionHeaders) {
        $asyncTypes = array_diff($asyncTypes, array_map(static fn(string $name): string => "type_$name::class", array_keys($collectionHeaders)));
        $asyncTypes[] = 'published_collection_optional::class';
    }
    [$genericFlags, $capabilities, $implications] = compilerCapabilityFlags($compiler);
    $numericScalars = [];
    foreach ($definitions as $definition) {
        if ($definition['strategy'] === 'integer' || $definition['strategy'] === 'floating') {
            $numericScalars[] = 'type_' . $definition['class'] . '::instance()';
        }
    }
    ksort($signedEnumStorage, SORT_NUMERIC);
    ksort($unsignedEnumStorage, SORT_NUMERIC);
    $subsetFamily = $compiler->positional_subset_family ?? null;
    requireThat($subsetFamily === null || (is_string($subsetFamily) && preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/D', $subsetFamily)), 'Invalid positional subset family');
    $nativeDestructors = [];
    foreach (($runtime['native_destructors'] ?? []) as $storage => $drop) {
        $nativeDestructors[] = "\t\t\t" . var_export($storage, true) . ' => new native_destructor(' . var_export($drop, true) . '),';
    }
    // Mirror resources/handle storage independently of source copy permission.
    $handleHeaders = [];
    foreach ($runtime['resource_types'] ?? [] as $name => $record) {
        if (isset($record['fields'])) continue;
        $handleHeaders[$name] = $record['header'];
        $optional = 'nullable_' . $name;
        if (isset($runtime['resource_carriers'][$optional])) {
            $handleHeaders[$optional] = $runtime['resource_carriers'][$optional]['header'];
        }
    }
    $files['types/registry.php'] = strtr(readFile(__DIR__ . '/../templates/core/type_registry.php.tpl'), [
        '@precompiled_optionals@' => var_export($precompiled, true),
        '@optional_table_value@' => var_export($tableValue, true),
        '@collection_headers@' => var_export($collectionHeaders, true),
        '@integer_common_max@' => (string)$commonMax,
        '@integer_compounds@' => var_export($integerCompounds, true),
        '@integer_arithmetic@' => implode(', ', array_map(static fn(string $op): string => "binary_operator::$op", $integerOps)),
        '@constraint_mask@' => (string)array_sum($genericFlags),
        '@capability_flags@' => var_export($capabilities, true),
        '@generic_flags@' => var_export($genericFlags, true),
        '@generic_implications@' => var_export($implications, true),
        '@native_destructors@' => implode("\n", $nativeDestructors),
        '@value_kinds@' => implode("\n\t", array_map(static fn(string $kind, int $index): string =>
            "case $kind = " . (1 << $index) . ";", array_keys($kinds), array_keys(array_keys($kinds)))),
        '@all_kinds@' => (1 << count($kinds)) - 1,
        '@nullable_storage@' => var_export($intrinsics['nullable_storage'] ?? [], true),
        '@aggregate_results@' => var_export(!isset($metadata->split_carriers), true),
        '@authored_aggregate_results@' => var_export($intrinsics['authored_aggregate_results'] ?? [], true),
        '@authored_enum_results@' => var_export($intrinsics['authored_enum_results'] ?? false, true),
        '@authored_record_results@' => var_export($intrinsics['authored_record_results'] ?? false, true),
        '@authored_compact_record_sentinels@' => var_export($intrinsics['authored_compact_record_sentinels'] ?? false, true),
        '@authored_nullable_record_sentinels@' => var_export($intrinsics['authored_nullable_record_sentinels'] ?? false, true),
        '@authored_false_inline_records@' => var_export($intrinsics['authored_false_inline_records'] ?? false, true),
        '@authored_scalar_vector_reset@' => var_export($intrinsics['authored_scalar_vector_reset'] ?? false, true),
        '@authored_scalar_hash_reset@' => var_export($intrinsics['authored_scalar_hash_reset'] ?? false, true),
        '@authored_text_record_reset@' => var_export($intrinsics['authored_text_record_reset'] ?? false, true),
        '@authored_shared_collection_reset@' => var_export($intrinsics['authored_shared_collection_reset'] ?? false, true),
        '@authored_composed_collection_reset@' => var_export($intrinsics['authored_composed_collection_reset'] ?? false, true),
        '@authored_owner_results@' => var_export($intrinsics['authored_owner_results'] ?? false, true),
        '@authored_unique_results@' => var_export($intrinsics['authored_unique_results'] ?? false, true),
        '@record_result_header@' => isset($runtime['structural_decoder'])
            ? 'public const ?string RECORD_RESULT_HEADER = ' . var_export($runtime['carriers_header'] ?? null, true) . ";\n\t" : '',
        '@mt_result_binding@' => $mtResultBinding,
        '@position_keys@' => var_export(array_fill_keys(positionIndexKeys($runtime), true), true),
        '@string_provider@' => var_export($providers['value_abi']['string'], true),
        '@boxed_storage@' => var_export(array_map(static fn(array $family): array =>
            ['size'=>$family['size'], 'alignment'=>$family['alignment']],
            array_column($runtime['boxed']['families'] ?? [], null, 'name')) + ($inlineBoxes === null ? []
                : array_fill_keys(array_keys($inlineBoxes['families']), $inlineBoxes['geometry'])), true),
        '@inline_boxed_scalars@' => var_export($inlineBoxes, true),
        '@native_storage@' => var_export($nativeStorage, true),
        '@builder_operations@' => var_export(array_map(static fn(array $record): array => array_keys($record['operations']), $textBuilders), true),
        '@builder_headers@' => var_export(array_map(static fn(array $record): string => $record['header'], $textBuilders), true),
        '@module_value_headers@' => var_export(array_map(static fn(array $record): string => $record['header'], $moduleTypes), true),
        '@module_carrier_headers@' => var_export(array_column(array_merge(
            $runtime['resource_carriers'] ?? [], $runtime['json_carriers'] ?? []
        ), 'header', 'name'), true),
        '@resource_handle_headers@' => var_export($handleHeaders, true),
        '@mt_available@' => ($runtime['mt_segments'] ?? false) ? 'true' : 'false',
        '@async_available@' => ($runtime['async_frames'] ?? false) ? 'true' : 'false',
        '@cooperative_word_frames@' => var_export($intrinsics['cooperative_word_frames'] ?? false, true),
        '@async_value_types@' => implode(', ', [...$asyncTypes, 'type_void::class']),
        '@exception@' => $exception === null ? 'null' : "type_exception::instance("
            . implode(', ', array_map(static fn($value) => var_export($value, true), $exception)) . ')',
        '@scalar_source_spellings@' => implode("\n", $sourceSpellings),
        '@numeric_scalar_cases@' => $numericScalars === [] ? '' : "\t\t\t" . implode(', ', $numericScalars) . ' => true,',
        '@signed_enum_storage@' => implode(', ', $signedEnumStorage),
        '@unsigned_enum_storage@' => implode(', ', $unsignedEnumStorage),
        '@numeric_promotion@' => $numericPromotion,
        '@identity_peers@' => !isset($compiler->strict_identity->types) || $compiler->strict_identity->types === [] ? ''
            : "\t\t\t" . implode(', ', array_map(static fn(string $identity): string => 'type_' . $definitions[$identity]['class'] . '::instance()',
                $compiler->strict_identity->types)) . " => true,\n",
        '@module_cases@' => implode("\n", $moduleCases),
        '@cpp_type_aliases@' => $shortTypes === '' ? '' : "\t\t\t$shortTypes => true,",
        '@integer_constants@' => implode("\n", $constantCases), '@runtime_cases@' => implode("\n", $runtimeCases), '@family_cases@' => $families['cases'], '@family_accessors@' => $families['accessors'],
        '@optional_requires@' => $optionalRequires . (isset($files['types/boxed.php']) ? "require_once __DIR__ . '/boxed.php';\n" : ''),
        '@lookup_roles@' => var_export(concreteRecipe('collections/hash')->lookup_roles, true),
        '@storage_families@' => implode(', ', $storageFamilies),
        '@owned_callable_elements@' => implode(', ', $ownedCallableElements),
        '@extent_families@' => implode(', ', $extentFamilies),
        '@mapped_sequence@' => $vectorFamily === null ? 'null' : 'Type_Resolution::collection(' . var_export($vectorFamily, true) . ', $element, null)',
        '@positional_subset@' => $subsetFamily === null ? 'null' : 'Type_Resolution::collection(' . var_export($subsetFamily, true) . ', $element, self::integer())',
        '@generic_arity@' => implode("\n", $arity), '@specializations@' => $specializations, '@application_specializations@' => $applicationVectors . $applicationHashes,
        '@cases@' => implode("\n", $cases), '@literal_cases@' => implode("\n", $literalCases),
        '@value_type_requires@' => $valueTypeRequires,
    ]);
    $files['bindings/entry.php'] = compilerEntryBinding($compiler, cliStartup($runtime ?? []));
    $files['inventory.json'] = encode(['generator' => 'scpp-compiler-lowering', 'version' => 59,
        'files' => array_keys($files)]) . "\n";
    return $files;
}

/** Resolve the native entry ABI without treating native int as a source-language type. */
function compilerEntryBinding(mixed $compiler, bool $arguments): string {
    $entry = at($compiler, 'entry');
    fields($entry, ['checked_binding']);
    $binding = at(at($compiler, 'runtime_bindings'), textValue(at($entry, 'checked_binding')));
    fields($binding, ['operand', 'result', 'symbol', 'header']);
    literals($binding, ['operand' => 'int64', 'result' => 'native_int']);
    $symbol = textValue(at($binding, 'symbol'));
    $header = textValue(at($binding, 'header'));
    requireThat(preg_match('/^scpp::[A-Za-z_][A-Za-z0-9_]*$/D', $symbol) === 1, 'Invalid entry binding symbol');
    requireThat(preg_match('~^scpp/[a-zA-Z0-9_]+(?:/[a-zA-Z0-9_]+)*\.hpp$~D', $header) === 1, 'Invalid entry binding header');
    return strtr(readFile(__DIR__ . '/../templates/core/entry_binding.php.tpl'), [
        '@arguments@' => $arguments ? 'true' : 'false', '@symbol@' => var_export($symbol, true), '@header@' => var_export($header, true),
    ]);
}

/** Generate literal handling from a closed, validated scalar vocabulary. */
function compilerLiteralMethods(array $definition): string {
    if ($definition['literals'] === []) return '';
    $invalid = "throw new diagnostic(\$syntax->source(), \$syntax->byte_start(), 'Invalid scalar literal')";
    if ($definition['strategy'] === 'boolean') {
        $cases = [];
        foreach ($definition['literals'] as $word => $value) {
            $cases[] = "\t\t\t" . var_export($word, true) . ' => ' . var_export($value, true) . ',';
        }
        $prepare = "\$syntax->settle_boolean(\$this, match (\$syntax->word) {\n" . implode("\n", $cases)
            . "\n\t\t\tdefault => $invalid,\n\t\t});";
        $lower = "\$syntax->constant() ? 'true' : 'false'";
    } else {
        $word = var_export(array_key_first($definition['literals']), true);
        $prepare = "if (\$syntax->word !== $word) $invalid;\n\t\t\$syntax->settle_keyword(\$this);";
        $lower = "'nullptr'";
    }
    return <<<PHP_CODE
	/** Validate only this type's literal spelling, then attach occurrence facts. */
	public function prepare_literal(ast_expression \$syntax): void
	{
		if (!(\$syntax instanceof ast_keyword_expression)) {
			parent::prepare_literal(\$syntax);
			return;
		}
		$prepare
	}

	public function lower_cpp_literal(ast_expression \$syntax): string
	{
		if (!(\$syntax instanceof ast_keyword_expression) || (\$syntax->type_def() !== \$this) || !\$syntax->constant_known()) {
			throw new \LogicException('Expected a prepared scalar literal');
		}
		return $lower;
	}
PHP_CODE;
}

/** Resolve structural-family ownership and keyword spellings before emitting direct registry dispatch. */
function compilerLiteralFamilies(array $definitions): array {
    $owners = [];
    $words = [];
    foreach ($definitions as $identity => $definition) {
        $family = $definition['literal_family'];
        if ($family === 'keyword') {
            requireThat(in_array($definition['strategy'], ['boolean', 'null'], true), 'Incompatible keyword literal strategy');
            requireThat($definition['literals'] !== [], 'Keyword family needs literal spellings');
            foreach ($definition['literals'] as $word => $_) {
                requireThat(!isset($words[$word]), 'Duplicate literal spelling: ' . $word);
                $words[$word] = $identity;
            }
        } elseif ($family !== null) {
            requireThat(!isset($owners[$family]), 'Duplicate literal family owner: ' . $family);
            requireThat($definition['strategy'] === $family, 'Incompatible literal preparation strategy');
            $owners[$family] = $definition['class'];
        } else {
            requireThat($definition['literals'] === [], 'Literal spellings require keyword family');
        }
    }
    $cases = [];
    $accessors = [];
    // AST vocabulary is compiler-owned; metadata chooses each family's canonical type.
    foreach (['integer' => 'ast_integer_expression', 'floating' => 'ast_float_expression', 'string' => 'ast_string_expression'] as $family => $node) {
        requireThat(isset($owners[$family]), 'Missing literal family owner: ' . $family);
        $class = $owners[$family];
        $cases[] = "\t\t\t\$value instanceof $node => self::$family(),";
        $accessors[] = "\t/** Canonical $family literal identity selected by metadata. */
\tpublic static function $family(): type_$class
\t{
\t\treturn type_$class::instance();
\t}";
    }
    if ($words !== []) $cases[] = "\t\t\t" . '$value instanceof ast_keyword_expression => self::literal($value->word),';
    return ['cases' => implode("\n", $cases), 'accessors' => implode("\n\n", $accessors)];
}

/** A private backing allocation may be elided only if every stored component has inert copy and destruction. */
function compilerPrivateCopyEffect(object $provider, array $componentTypes): string {
    if (!property_exists($provider, 'private_copy_allocation_only')) return '';
    $components = names($provider->private_copy_allocation_only);
    requireThat($components !== [] && $components === array_keys(object(at($provider, 'parameters'))),
        'Private copy effects must account for all concrete type parameters');
    $checks = [];
    foreach ($components as $component) {
        requireThat(isset($componentTypes[$component]), 'Missing compiler binding for copy component: ' . $component);
        $checks[] = $componentTypes[$component] . '->copy_has_no_observable_effects()';
    }
    return "\n\tpublic function private_copy_allocation_only(): bool\n\t{\n\t\treturn " . implode(' && ', $checks) . ";\n\t}\n";
}

/** Omitted provider grants inherit the type definition's conservative defaults. */
function compilerCollectionDeclarations(object $provider): string {
    if (!property_exists($provider, 'declarations')) return '';
    $grants = fields($provider->declarations, ['inferred_local', 'instance_field']);
    foreach ($grants as $name => $grant) $grants[$name] = boolean($grant);
    return compilerDeclarations($grants);
}

/** Emit declaration-policy queries, separate from representation and conversion permissions. */
function compilerDeclarations(array $declarations): string {
    $methods = '';
    foreach ($declarations as $capability => $supported) {
        $result = $supported ? 'true' : 'false';
        $methods .= "
\t/** Current compiler declaration capability; does not grant conversions. */
\tpublic function supports_$capability(): bool
\t{
\t\treturn $result;
\t}
";
    }
    return $methods;
}

/** Emit type-owned output dispatch; formatting/lifetime algorithms stay in the backend. */
function compilerOutput(?array $selected): string {
    if ($selected === null) return '';
    $transport = 'text_output_transport::' . $selected['transport'];
    $result = isset($selected['php']) ? '$flavor === flavor::php ? ' . $transport . ' : null' : $transport;
    $header = var_export($selected['header'], true);
    $symbol = var_export($selected['symbol'], true);
    $expression = isset($selected['literal_symbol'])
        ? 'Cpp_Output::string($value, $operand, ' . $symbol . ', ' . var_export($selected['literal_symbol'], true) . ')'
        : $symbol . " . '(' . \$operand . ');'";
    return "
\t/** Generated direct writer transport for the requested flavor. */
\tpublic function text_output(flavor \$flavor): ?text_output_transport
\t{
\t\treturn $result;
\t}

\t/** @return string[] */
\tpublic function output_headers(): array /** list<string> */
\t{
\t\treturn [$header];
\t}

\t/** Consume an approved output operand using the selected binding. */
\tpublic function lower_cpp_output(ast_expression \$value, ?string \$operand): string
\t{
\t\treturn $expression;
\t}
";
}

/** Emit one admission branch per equivalent rule, keeping the exact native bindings. */
function compilerConversions(array $conversions, array $definitions, string $target, ?array $fromString = null): string {
    $prepare = [];
    $admission = [];
    $booleanCast = '';
    $integers = array_keys(array_filter($definitions, static fn(array $definition): bool => $definition['strategy'] === 'integer'));
    $lower = [];
    $checkedLower = [];
    $constants = [];
    $headerCases = [];
    foreach ($conversions as $row) {
        $from = $row['from'];
        $to = $row['to'];
        $contexts = $row['contexts'];
        $operation = $row['operation'];
        if ($to !== $target) continue;
        if ($from === 'bool_t' && in_array('explicit_cast', $contexts, true)) {
            $cast = $operation === 'format_text' ? 'format_bool_t' : $operation;
            $booleanCast = "\tpublic function explicit_boolean_conversion(): ?int /** ?uint16 */\n\t{\n\t\treturn value_conversion::$cast;\n\t}\n\n";
        }
        if ($operation === 'format_text') {
            $condition = '$context === conversion_context::explicit_cast && $value->value_type() === type_' . $definitions[$from]['class'] . '::instance()';
            $code = 'value_conversion::format_' . $from;
            $prepare[] = "\t\tif ($condition) {\n\t\t\treturn $code;\n\t\t}";
            $binding = $row['binding'];
            $lower[] = "\t\t\t$code => '{$binding['symbol']}(static_cast<{$binding['source_cpp']}>(' . \$value . '))',";
            $constants[] = "\t\t\t$code => constant_evaluation::unavailable,";
            $headerCases[] = "\t\t\t$code => [" . var_export($binding['header'], true) . '],';
            continue;
        }
        if ($row['binding'] !== null) {
            $symbol = $row['binding']['symbol'];
            // C++ intermediates (for example LL literals) must match the helper's exact prepared-source ABI.
            $sourceCpp = $row['binding']['source_cpp'];
            $checked = $operation === 'floating_integer' ? 'floating_integer_checked' : 'integer_checked';
            $headerCases[] = "\t\t\tvalue_conversion::$checked => [" . var_export($row['binding']['header'], true) . '],';
        }
        sort($contexts);
        $permission = array_map(static fn(string $context): string => '$context === conversion_context::' . $context, $contexts);
        $permission = $permission === [] ? 'false' : implode(' || ', $permission);
        $constantOperation = match ($operation) {
            'boolean_integer' => '$value === null ? null : (int) $value', 'integer_boolean' => '$value === null ? null : $value !== 0',
            'numeric_floating' => '$value === null ? null : (float) $value',
            'floating_boolean' => '$value === null ? null : $value != 0.0',
            'floating_integer' => '$value === null ? null : (int) $value',
            default => '$value',
        };
        $constantCases = match ($operation) {
            'checked_integer' => 'value_conversion::integer_proven, value_conversion::integer_checked',
            'floating_integer' => 'value_conversion::floating_integer_proven, value_conversion::floating_integer_checked',
            default => 'value_conversion::' . $operation,
        };
        $constants[] = "\t\t\t" . $constantCases . ' => ' . $constantOperation . ',';
        if ($operation === 'floating_integer') {
            $bound = $row['floating_bound'] . '.0';
            $lowerBound = $row['integer_signed'] ? '-' . $bound : '0.0';
            $decision = strtr(<<<'CODE'
			if ($value->constant_known()) {
				$constant = $value->constant();
				$truncated = $constant < 0.0 ? ceil($constant) : floor($constant);
				if (!is_finite($constant) || ($truncated < @lower@) || ($truncated >= @upper@)) {
					throw new diagnostic($value->source(), $value->byte_start(), 'Floating conversion is outside ' . $this->name . ' range');
				}
				return value_conversion::floating_integer_proven;
			}
			return value_conversion::floating_integer_checked;
CODE, ['@lower@' => $lowerBound, '@upper@' => $bound]);
            $lower[] = "\t\t\tvalue_conversion::floating_integer_proven => 'static_cast<' . \$this->cpp_type() . '>(' . \$value . ')',";
            $checkedLower['floating_integer_checked'][$from] = "'{$symbol}(' . \$value . ')'";
        } elseif ($operation === 'checked_integer') {
            $decision = <<<'CODE'
			if ($value->constant_known()) {
				$constant = $value->constant();
				if (($constant < self::MINIMUM) || ($constant > self::MAXIMUM)) {
					throw new diagnostic($value->source(), $value->byte_start(), 'Conversion is outside ' . $this->name . ' range');
				}
				return value_conversion::integer_proven;
			}
			return value_conversion::integer_checked;
CODE;
            $lower[] = "\t\t\tvalue_conversion::integer_proven => 'static_cast<' . \$this->cpp_type() . '>(' . \$value . ')',";
            $checkedLower['integer_checked'][$from] = "'{$symbol}(' . self::checked_integer_operand(\$syntax, \$value, '{$sourceCpp}') . ')'";
        } else {
            $decision = "\t\t\treturn value_conversion::$operation;";
            $expression = in_array($operation, ['integer_boolean', 'floating_boolean'], true) ? "'(' . \$value . ' != 0)'" : "'static_cast<' . \$this->cpp_type() . '>(' . \$value . ')'";
            $lower[] = "\t\t\tvalue_conversion::$operation => $expression,";
            if ($operation === 'integer_widen') {
                $headerCases[] = "\t\t\tvalue_conversion::$operation => \$this->cpp_headers(),";
            }
        }
        $admission[$permission][$decision][] = $from;
    }
    foreach ($admission as $permission => $decisions) foreach ($decisions as $decision => $sources) {
        $members = array_map(static fn(string $source): string => 'type_' . $definitions[$source]['class'] . '::instance()', $sources);
        if (count($members) === 1) {
            $test = '$value->value_type() === ' . $members[0];
        } elseif (count($sources) === count($integers) && array_diff($sources, $integers) === []) {
            // The compiler's numeric family excludes compatibility-only transport.
            $test = 'type_registry::is_numeric_scalar($value->value_type()) && $value->value_type()->scalar_kind() === value_kind::integer';
        } else {
            $test = 'match ($value->value_type()) { ' . implode(', ', $members) . ' => true, default => false }';
        }
        $prepare[] = "\t\tif (($permission) && ($test)) {\n$decision\n\t\t}";
    }
    $textPolicy = '';
    if ($fromString !== null) {
        $flavors = implode(', ', array_map(static fn(string $flavor): string => 'flavor::' . $flavor, $fromString['flavors']));
        $contexts = implode(', ', array_map(static fn(string $context): string => 'conversion_context::' . $context, $fromString['contexts']));
        $strategy = $fromString['strategy'];
        $symbol = var_export($fromString['symbol'], true);
        $header = var_export($fromString['header'], true);
        $textPolicy = <<<PHP_CODE

	/** The checked text parser policy for the requested source boundary. */
	protected function from_string_policy(flavor \$flavor, conversion_context \$context): ?from_string_policy
	{
		return in_array(\$flavor, [$flavors], true) && in_array(\$context, [$contexts], true)
			? from_string_policy::$strategy : null;
	}
PHP_CODE;
        $lower[] = "\t\t\tvalue_conversion::decimal_text => $symbol . '(' . \$value . ')',";
        $headerCases[] = "\t\t\tvalue_conversion::decimal_text => [$header],";
    }
    if ($prepare === [] && $textPolicy === '') return '';
    foreach ($checkedLower as $operation => $sources) {
        $arms = [];
        foreach ($sources as $source => $expression) {
            $class = $definitions[$source]['class'];
            $arms[] = "\t\t\t\ttype_$class::instance() => $expression,";
        }
        $lower[] = "\t\t\tvalue_conversion::$operation => match (\$source_type ?? \$syntax?->value_type()) {\n"
            . implode("\n", $arms) . "\n\t\t\t\tdefault => throw new \\LogicException('Checked conversion requires its prepared source type'),\n\t\t\t},";
    }
    $prepare = implode("\n", $prepare);
    $lower = implode("\n", array_unique($lower));
    $constants = implode("\n", array_unique($constants));
    $headers = '';
    if ($headerCases !== []) {
        $cases = implode("\n", array_unique($headerCases));
        $headers = <<<PHP_CODE

	/** @return string[] Public runtime includes required by the selected conversion only. */
	public function scalar_conversion_headers(int \$conversion /** uint16 */): array /** list<string> */
	{
		return match (\$conversion) {
$cases
			default => [],
		};
	}
PHP_CODE;
    }
    return <<<PHP_CODE
{$booleanCast}	/** Select the conversion once; the caller marks written destinations or explicit cast boundaries. */
	public function prepare_scalar_conversion(ast_expression \$value, conversion_context \$context): int /** uint16 */
	{
$prepare
		return parent::prepare_scalar_conversion(\$value, \$context);
	}

	/** Render an approved boundary without repeating source-type resolution or changing facts. */
	public function lower_scalar_conversion(int \$conversion /** uint16 */, string \$value, ?ast_expression \$syntax = null, ?type_definition \$source_type = null): string
	{
		return match (\$conversion) {
$lower
			default => parent::lower_scalar_conversion(\$conversion, \$value, \$syntax, \$source_type),
		};
	}

	/** Preserve unknown values; convert known payloads using the selected operation only. */
	public function convert_scalar_constant(int \$conversion /** uint16 */, ast_expression \$source): int|float|bool|null|constant_evaluation /** int64|float64|bool|null|constant_evaluation */
	{
		\$value = \$source->constant();
		return match (\$conversion) {
$constants
			default => parent::convert_scalar_constant(\$conversion, \$source),
		};
	}
$headers$textPolicy
PHP_CODE;
}

/** Emit direct condition handlers; missing rows retain base rejection without per-expression metadata lookup. */
function compilerConditions(array $conditions, string $identity): string {
    if (!isset($conditions[$identity])) return '';
    $condition = $conditions[$identity];
    $storage = $condition['storage'];
    $expression = match ($condition['strategy']) {
        'identity' => '$value',
        'nonzero_integer' => "\$negated ? '(' . \$value . ' != 0)' : \$value . ' != 0'",
        'nonzero_float' => "\$negated ? '(' . \$value . ' != 0.0)' : \$value . ' != 0.0'",
        'nonempty_except_zero' => var_export("([](const " . $storage['symbol'] . "& condition_value) -> bool { return condition_value.size() != 0 && (condition_value.size() != 1 || condition_value.data()[0] != '0'); })(", true) . " . \$value . ')'",
    };
    $headers = $storage === null ? '[]' : '[' . var_export($storage['header'], true) . ']';
    $select = $condition['strategy'] !== 'nonempty_except_zero' ? '' : "
\tpublic function prepare_condition(ast_expression \$value): void
\t{
\t\tparent::prepare_condition(\$value);
\t\t\$value->settle_byte_truth(\$this);
\t}
";
    return "
\tpublic function supports_scalar_condition(): bool { return true; }
$select
\tpublic function lower_cpp_condition(string \$value, bool \$negated = false): string
\t{
\t\treturn $expression;
\t}

\t/** @return string[] */
\tpublic function condition_headers(): array /** list<string> */
\t{
\t\treturn $headers;
\t}
";
}

/** Generate direct binary handlers from the validated execution plan. */
function compilerBinary(mixed $compiler, array $definitions, string $identity, array $binary, array $types): string {
    $operations = $binary[$identity] ?? [];
    if ($operations === []) return '';
    $resultGroups = [];
    $rightCases = [];
    $flavorCases = '';
    $compoundEnabled = isset($compiler->arithmetic->$identity) && $compiler->arithmetic->$identity->compound;
    $compoundOperators = [];
    $exactResults = [];
    $cases = '';
    $headers = [];
    $numericOperators = [];
    $byteComparisons = [];
    $appendOperators = [];
    $family = $definitions[$identity]['strategy'];
    if ($family === 'integer' && !isset($operations['power']) && ($binary['int64']['power']['compound'] ?? false)) {
        $compoundOperators[] = 'binary_operator::power';
    }
    $integerTypes = array_keys(array_filter($definitions, static fn(array $definition): bool => $definition['strategy'] === 'integer'));
    foreach ($operations as $op => $operation) {
        $result = 'type_' . $definitions[$operation['result']]['class'];
        if (in_array($operation['lowering'], ['runtime_compare', 'string_three_way'], true)) {
            $byteComparisons[] = "binary_operator::$op";
        }
        if (in_array($family, ['integer', 'floating'], true) && !isset($operation['identity_peers'])) {
            $strategy = match (true) {
                $definitions[$operation['result']]['strategy'] === 'floating' => 'native_floating',
                in_array($op, COMPARISONS, true) => 'predicate',
                // All values of this family fit the normalized signed word, including uint32.
                $family === 'integer' && $op === 'compare'
                    && ($types[$identity]['bits'] < 64 || $types[$identity]['signed']) => 'integer_order',
                $family === 'integer' && $types[$identity]['signed'] && $types[$identity]['bits'] === 64
                    && in_array($op, ['add', 'subtract', 'multiply', 'bit_and', 'bit_or', 'bit_xor'], true) => 'integer_word',
                default => 'native_word',
            };
            $numericOperators[$strategy][] = "binary_operator::$op";
        }
        if (($operation['compound'] ?? $compoundEnabled) && $operation['result'] === $identity) {
            $compoundOperators[] = "binary_operator::$op";
        }
        if (isset($operation['flavors'])) {
            $allowed = implode(', ', array_map(static fn(string $flavor): string => 'flavor::' . $flavor, $operation['flavors']));
            $flavorCases .= "\t\t\tbinary_operator::$op => match (\$flavor) { $allowed => true, default => false },\n";
        }
        $rightTypes = $operation['counts'] ?? $operation['identity_peers'] ?? null;
        if ($rightTypes !== null) {
            $admission = match (true) {
                isset($operation['identity_peers']) => 'type_registry::strict_scalar_identity_peer($right)',
                array_diff($rightTypes, $integerTypes) === [] && array_diff($integerTypes, $rightTypes) === []
                    => 'type_registry::is_numeric_scalar($right) && $right->integer_value_bits() !== null',
                $rightTypes === [] => 'false',
                default => implode(' || ', array_map(static fn(string $name): string => '$right === type_' . $definitions[$name]['class'] . '::instance()', $rightTypes)),
            };
            $rightCases["($admission) ? $result::instance() : null"][] = "binary_operator::$op";
        } else {
            $resultGroups[$result][] = "binary_operator::$op";
        }
        if ($operation['lowering'] === 'native') {
            $expression = "'(' . \$left . ' " . $operation['spelling'] . " ' . \$right . ')'";
            // Narrow unsigned multiplication must not overflow C++'s promoted signed int.
            if ($op === 'multiply' && $definitions[$identity]['strategy'] === 'integer'
                && !$types[$identity]['signed'] && $types[$identity]['bits'] < 32) {
                $expression = "'(static_cast<__UINT64_TYPE__>(' . \$left . ') * ' . \$right . ')'";
            }
            if ($definitions[$identity]['strategy'] === 'integer' && $types[$identity]['bits'] < 64 && $operation['result'] === $identity) {
                $expression = "'static_cast<" . $definitions[$identity]['cpp'] . ">(' . " . $expression . " . ')'";
            }
        } elseif (in_array($operation['lowering'], ['native_three_way', 'string_three_way'], true)) {
            $resultCpp = $definitions[$operation['result']]['cpp'];
            $exactResults[] = "binary_operator::$op => $result::instance()";
            $extract = '';
            if ($operation['lowering'] === 'string_three_way') {
                $extract = $operation['result_binding']['extract'] === null ? '' : '.' . $operation['result_binding']['extract'] . '()';
                $headers[$operation['storage']['header']][] = "binary_operator::$op";
                $headers[$operation['result_binding']['header']][] = "binary_operator::$op";
            }
            // The native integer comparison difference is int and can only be -1, 0 or 1.
            $cast = $operation['lowering'] === 'native_three_way'
                ? "(\$typed_initializer ? '' : 'static_cast<$resultCpp>')" : "'static_cast<$resultCpp>'";
            $expression = "$cast . '(((' . \$left . ' > ' . \$right . ')$extract) - ((' . \$left . ' < ' . \$right . ')$extract))'";
        } elseif ($operation['lowering'] === 'runtime_concat') {
            $appendOperators[] = "binary_operator::$op";
            $expression = "'(' . \$left . ' + ' . \$right . ')'";
            $headers[$operation['storage']['header']][] = "binary_operator::$op";
        } elseif ($operation['lowering'] === 'runtime_compare') {
            $extract = $operation['result_binding']['extract'] === null ? '' : '.' . $operation['result_binding']['extract'] . '()';
            $expression = "'((' . \$left . ' " . $operation['spelling'] . " ' . \$right . ')$extract)'";
            $headers[$operation['storage']['header']][] = "binary_operator::$op";
            $headers[$operation['result_binding']['header']][] = "binary_operator::$op";
        } else {
            $symbol = $operation['binding']['symbol'];
            $expression = "'{$symbol}(' . \$left . ', ' . \$right . ')'";
            $headers[$operation['binding']['header']][] = "binary_operator::$op";
            if (isset($operation['integer_exponent'])) {
                $exponent = $operation['integer_exponent'];
                requireThat($exponent['header'] === $operation['binding']['header'], 'Power bindings must share a header');
                $expression = "(\$right_type === \$this ? '$symbol' : '{$exponent['symbol']}') . '(' . \$left . ', ' . \$right . ')'";
            }
            // compilerArithmeticBinding validates the helper's declared result against the operation.
            $exactResults[] = "binary_operator::$op => $result::instance()";
        }
        if (isset($operation['identity_peers'])) {
            $different = $operation['different_result'] ? 'true' : 'false';
            $expression = "(\$right_type === \$this) ? $expression : "
                . "'(static_cast<void>(' . \$left . '), static_cast<void>(' . \$right . '), $different)'";
        }
        $cases .= "\t\t\tbinary_operator::$op => $expression,\n";
    }
    $compound = $compoundOperators === [] ? 'false' : "match (\$operator) { " . implode(', ', $compoundOperators) . " => true, default => false }";
    $results = '';
    foreach ($resultGroups as $result => $ops) $results .= "\t\t\t" . implode(', ', $ops) . " => $result::instance(),\n";
    $syntaxMethod = $flavorCases === '' ? '' : "\n\t/** Flavor spelling admission generated from operation metadata. */\n\tpublic function binary_syntax_allowed(binary_operator \$operator, flavor \$flavor): bool\n\t{\n\t\treturn match (\$operator) {\n$flavorCases\t\t\tdefault => true,\n\t\t};\n\t}\n";
    $headerMethods = '';
    if ($headers !== []) {
        $headerCases = '';
        $perOperator = [];
        foreach ($headers as $header => $operators) {
            foreach ($operators as $operator) $perOperator[$operator][$header] = true;
        }
        $headerGroups = [];
        foreach ($perOperator as $operator => $required) {
            $list = implode(', ', array_map(static fn(string $header): string => var_export($header, true), array_keys($required)));
            $headerGroups[$list][] = $operator;
        }
        foreach ($headerGroups as $list => $operators) {
            $headerCases .= "\t\t\t" . implode(', ', $operators) . " => [$list],\n";
        }
        $headerMethods = "
\t/** @return string[] */
\tpublic function binary_headers(binary_operator \$operator): array /** list<string> */
\t{
\t\treturn match (\$operator) {
$headerCases\t\t\tdefault => [],
\t\t};
\t}
";
    }
    $exactMethod = '';
    if ($exactResults !== []) {
        $arms = implode(",\n\t\t\t", $exactResults);
        $exactMethod = "
\tpublic function cpp_exact_binary_result(binary_operator \$operator): ?type_definition
\t{
\t\treturn match (\$operator) {
\t\t\t$arms,
\t\t\tdefault => null,
\t\t};
\t}
";
    }
    $numericMethod = '';
    if ($numericOperators !== []) {
        $arms = '';
        foreach ($numericOperators as $strategy => $operators) {
            $arms .= "\t\t\t" . implode(', ', $operators) . " => numeric_execution::$strategy,\n";
        }
        $numericMethod = "
\tpublic function numeric_execution_strategy(binary_operator \$operator): ?numeric_execution
\t{
\t\treturn match (\$operator) {
$arms\t\t\tdefault => null,
\t\t};
\t}
";
    }
    $operationMethods = '';
    foreach (['uses_byte_comparison' => $byteComparisons, 'uses_string_append' => $appendOperators] as $method => $casesForOperation) {
        if ($casesForOperation === []) continue;
        $operators = implode(', ', $casesForOperation);
        $operationMethods .= "
\tpublic function $method(binary_operator \$operator): bool
\t{
\t\treturn match (\$operator) {
\t\t\t$operators => true,
\t\t\tdefault => false,
\t\t};
\t}
";
    }
    $rightAdmission = '';
    foreach ($rightCases as $admission => $operators) {
        $rightAdmission .= "\t\tif (match (\$operator) { " . implode(', ', $operators) . " => true, default => false }) return $admission;\n";
    }
    return "$syntaxMethod$exactMethod$numericMethod$operationMethods
\t/** Compound syntax admission is separate from ordinary arithmetic capability. */
\tpublic function supports_compound(binary_operator \$operator): bool
\t{
\t\treturn $compound;
\t}

\t/** Generated same-type admission; result identity follows the selected metadata operation. */
\tpublic function binary_result(binary_operator \$operator, type_definition \$right): ?type_definition
\t{
$rightAdmission\t\tif (\$right !== \$this) {
\t\t\treturn null;
\t\t}
\t\treturn match (\$operator) {
$results\t\t\tdefault => null,
\t\t};
\t}

\t/** Lower an approved operator on already sequenced operand snapshots. */
\tpublic function lower_cpp_binary(binary_operator \$operator, string \$left, string \$right, type_definition \$right_type, bool \$typed_initializer = false): string
\t{
\t\treturn match (\$operator) {
$cases\t\t\tdefault => throw new \\LogicException('Binary operation was not approved'),
\t\t};
\t}
$headerMethods";
}

/** Emit direct update handlers from the validated operator list for one type. */
function compilerUpdates(array $selected): string {
    if ($selected === []) return '';
    $cases = implode(', ', array_map(static fn(string $op): string => "update_operator::$op", $selected));
    return "
\tpublic function supports_update(update_operator \$operator): bool
\t{
\t\treturn match (\$operator) { $cases => true, default => false };
\t}
";
}

/** Emit direct unary handlers from the validated operator list for one type. */
function compilerUnary(array $selected, string $identity, array $definitions, array $types): string {
    if ($selected === []) return '';
    $admission = [];
    $lowering = '';
    foreach ($selected as $operator) {
        $admission[] = 'unary_operator::' . $operator;
        $sign = match ($operator) { 'positive' => '+', 'negative' => '-', 'bit_not' => '~' };
        // C++ promotes narrow operands; restore their identity before any enclosing expression uses the result.
        $restore = isset($types[$identity]) && $types[$identity]['bits'] < 64;
        $expression = $restore ? 'static_cast<' . $definitions[$identity]['cpp'] . '>(' . $sign . '(' : '(' . $sign . '(';
        $lowering .= "\t\t\tunary_operator::$operator => '$expression' . \$operand . '))',\n";
    }
    $cases = implode(', ', $admission);
    return "
\tpublic function unary_result(unary_operator \$operator): ?type_definition
\t{
\t\treturn match (\$operator) { $cases => \$this, default => null };
\t}

\tpublic function lower_cpp_unary(unary_operator \$operator, string \$operand): string
\t{
\t\treturn match (\$operator) {
$lowering\t\t\tdefault => throw new \\LogicException('Unary operation was not approved'),
\t\t};
\t}
";
}
