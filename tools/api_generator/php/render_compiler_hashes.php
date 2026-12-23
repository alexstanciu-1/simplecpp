<?php
declare(strict_types=1);
namespace Scpp\Api;

function applicationHashRecipeArguments(array $runtime, array $hash, bool $append): array {
    $recipe = ['mt_segments' => !empty($runtime['mt_segments']) ? '1' : ''] + hashConcreteArguments($hash, $runtime['hashes']['count_type']) + $hash['traversal'];
    unset($recipe['enable_shared_lookup'], $recipe['enable_owner_presence']); // The settled application value supplies this condition.
    if ($hash['initialization'] !== null) {
        $init = (array)$hash['initialization'];
        $mode = isset($init['consume']) ? 'consume' : 'read_only';
        $recipe = array_replace($recipe, [
            'enable_keyed_input' => '1', 'e' => $init['entry'], 'input' => $init['input'],
        ], hashInputFactoryArguments($init, $mode, 'storage::key_type', 'storage::value_type'));
    }
    if (!$append) $recipe = array_replace($recipe, ['enable_append' => '', 'append' => '']);
    return $recipe;
}

/** Emit published hash identities and two-argument dispatch; key/value admission remains runtime metadata-owned. */
function compilerHashTypes(mixed $metadata, ?array $runtime, array $definitions): array {
    $code = "<?php\ndeclare(strict_types=1);\nnamespace scpp\\compiler;\n\n// Generated from validated runtime publication. Do not edit.\n";
    $cases = [];
    $traits = [];
    $applicationCases = [];
    $access = compilerAccessInterfaces($metadata->hash ?? null);
    $family = isset($metadata->hash) ? textValue(at($metadata->hash, 'source_type')) : null;
    $transfer = ($runtime['hashes']['transfer_assignment'] ?? false) ? ', private_value_transfer_type' : '';
    foreach ($runtime['vectors'] ?? [] as $vector) $definitions[$vector['name']] = ['class' => $vector['name']];
    foreach (array_keys($runtime['regex_shapes'] ?? []) as $type) $definitions[$type] = ['class' => $type];
    foreach ($runtime['regex_modes'] ?? [] as $mode) $definitions[$mode['cell']] = ['class' => $mode['cell']];
    foreach ($runtime['resource_types'] ?? [] as $identity => $_) $definitions[$identity] ??= ['class' => $identity];
    foreach ([...($runtime['hashes']['specializations'] ?? []), ...($runtime['regex_mode_hashes'] ?? []), ...($runtime['resource_hashes'] ?? [])] as $hash) {
        if (!isset($definitions[$hash['value']], $definitions[$hash['key']])) continue;
        $value = 'type_' . $definitions[$hash['value']]['class'];
        $key = 'type_' . $definitions[$hash['key']]['class'];
        $class = 'type_' . $hash['name'];
        requireThat($hash['construction'] === 'empty' && $hash['key_policy'] === 'strict'
            && $hash['read'] === 'value_copy', 'Compiler hash requires empty construction, strict keys and copied reads');
        $provider = concreteRecipe(hashConcreteRecipe($hash));
        $has = null;
        $find = null;
        foreach ($hash['methods'] as $method) {
            if ($method['name'] === $provider->copied_lookup->member || ($method['missing'] ?? null) === 'empty_nullable') {
                requireThat($method['name'] === $provider->copied_lookup->member && $method['arguments'] === ['const ' . $hash['key'] . '&'],
                    'Invalid copied collection lookup signature');
                $find = $method;
            }
            if ($method['name'] === $provider->key_presence->member && $method['arguments'] === ['const ' . $hash['key'] . '&']) $has = $method;
        }
        requireThat($has !== null && $has['result'] === 'bool_t' && !$has['mutates'],
            'Compiler hash requires canonical const key-presence binding');
        $presence = "\t\t\$this->presence_binding = new runtime_function('{$provider->key_presence->source}', [\$this, $key::instance()], type_"
            . $definitions[$has['result']]['class'] . "::instance(), " . var_export($has['name'], true)
            . ", \$this->cpp_headers()[0], const_reference_mask: 3, receiver_method: true, php_exact_inputs: 2);\n";
        $carrier = null;
        foreach ($runtime['carriers'] ?? [] as $candidate) {
            if ($candidate['name'] === ($find['result'] ?? null) && $candidate['family'] === 'nullable'
                && $candidate['payload'] === $hash['value']) $carrier = $candidate;
        }
        $lookup = '';
        if ($find !== null) {
            requireThat(!$find['mutates'] && $find['missing'] === 'empty_nullable' && $carrier !== null,
                'Compiler hash requires copied lookup with a published nullable payload');
            $lookup = "\t\t\$this->lookup_binding = new runtime_function('{$provider->copied_lookup->source}', [\$this, $key::instance()], "
                . "type_registry::specialize('nullable', $value::instance()), " . var_export($find['name'], true)
                . ", \$this->cpp_headers()[0], const_reference_mask: 3, receiver_method: true, php_exact_inputs: 2);\n";
        }
        $export = isset($hash['module']) ? ['symbol' => 'scpp::' . $hash['name']] : typeExport($runtime['submodules'], $hash['name']);
        $header = $hash['header'] ?? providerHeader($runtime['submodules'], $export['provider']);
        $initialization = '';
        $initializationSetup = '';
        if ($hash['initialization'] !== null) {
            $init = (array)$hash['initialization'];
            $prefix = $export['symbol'] . '::';
            $entry = var_export($prefix . $init['entry'], true);
            $input = var_export($prefix . $init['input'], true);
            $factory = var_export($prefix . ($init['consume'] ?? $init['read_only']), true);
            $initialization = "\tprivate initialization_transport \$initialization;\n\tpublic function keyed_initialization(): initialization_transport { return \$this->initialization; }\n";
            $initializationSetup = "\t\t\$this->initialization = new initialization_transport($entry, $input, $factory, {$init['inline_entries']});\n";
        }
        $writable = compilerWritableIteration(hashConcreteRecipe($hash), $hash['traversal'], $traits, $code);
        $writableInterface = $writable === '' ? '' : ', writable_iteration_type';
        $probes = $provider->indexed_probes;
        $probe = isset($runtime['regex_mode_hashes'][$hash['name']]) ? $probes->regex : $probes->ordinary;
        $publishedProbe = $probes->source_index && ($probe->payloads === 'all' || in_array($hash['value'], $probe->payloads, true));
        $coalescing = $provider->coalescing_lookup;
        $hash['count_type'] = $metadata->hash->count_type;
        $appendMethod = compilerAppendValue($provider, $hash['methods'], $hash['value'], $hash['key']);
        $sourceMethods = $provider->source_methods ?? new \stdClass();
        $storeInterfaces = compilerIndexedStoreInterfaces($provider);
        $indexedTypes = at($provider, 'indexed_entry_types');
        [$readMember, $indexedRead] = compilerIndexedRead($provider, $hash['methods'], $hash['key'], $hash['value']);
        $bindings = compilerSegmentBindings($provider, !empty($runtime['mt_segments'])) + compilerCollectionBuilders($provider) + [
            '@copy_effect@' => compilerPrivateCopyEffect($provider, ['k' => '$this->key_type', 'v' => '$this->value_type']),
            '@declarations@' => compilerCollectionDeclarations($provider),
            '@indexed_probe@' => $publishedProbe ? "\tpublic function supports_indexed_presence(): bool { return true; }\n"
                . "\tpublic function indexed_presence_header(): ?string { return " . var_export($probe->header, true) . "; }\n" : '',
            '@writable_iteration@' => $writable === '' ? '' : "\tuse $writable;\n",
            '@coalescing_interface@' => $coalescing->source_index ? ', coalescing_index_read_type' : '',
            '@coalescing_lookup@' => $coalescing->source_index ? str_replace('@coalescing_lookup@', $coalescing->member,
                readFile(__DIR__ . '/../templates/collections/compiler_coalescing_lookup.php.tpl')) : '',
            '@indexed_read@' => $indexedRead,
            '@indexed_store@' => compilerIndexedStore($provider, $hash['methods'], $hash['key'], $hash['value']),
            '@entry_presence@' => compilerEntryPresence(hashConcreteRecipe($hash), $readMember, $traits, $code),
            '@checked_slot_binding@' => compilerCheckedSlot(hashConcreteRecipe($hash)),
            '@initialization@' => $initialization,
            '@append_method@' => $appendMethod,
            '@iteration@' => compilerTraversalMethods($hash['traversal'], $value . '::instance()', $key . '::instance()', indexedTypes: $indexedTypes),
            '@methods@' => compilerCollectionMethods($sourceMethods, $hash, $definitions),
            '@cardinality@' => compilerCardinalityMethods($provider->cardinality, $hash['methods'], $runtime['hashes']['count_type'], $definitions),
            '@class@' => $class,
            '@lookup_property@' => $lookup === '' ? '' : "\tprivate runtime_function \$lookup_binding;",
            '@lookup@' => $lookup === '' ? '' : "\tpublic function lookup_function(): runtime_function\n\t{\n\t\treturn \$this->lookup_binding;\n\t}\n",

            '@cpp@' => var_export($export['symbol'], true),
            '@header@' => var_export($header, true),
            '@interfaces@' => ' implements key_iterable_type, key_presence_type' . ($publishedProbe ? ', indexed_presence_type' : '') . $writableInterface . $storeInterfaces . $access . ($lookup === '' ? '' : ', key_lookup_type') . $transfer . ($initialization !== '' ? ', keyed_initializer_type' : '') . ($appendMethod !== '' ? ', appendable_collection_type' : ''),
            '@identity@' => "\tprivate static ?self \$instance = null;\n\n\tprivate function __construct()\n\t{\n\t\tparent::__construct(" . var_export($hash['source_family'], true) . " . '<' . $value::instance()->name . ',' . $key::instance()->name . '>', $value::instance(), $key::instance());\n" . $presence . $lookup . $initializationSetup . "\t}\n",
            '@factory@' => "\tpublic static function instance(): self { return self::\$instance ??= new self(); }",
        ];
        $template = readFile(__DIR__ . '/../templates/collections/hash_type.php.tpl');
        $code .= strtr($template, $bindings);
        foreach (['generic' => false] + ($appendMethod !== '' ? ['append' => true] : []) as $variant => $append) {
            if (isset($applicationCases[$variant])) continue;
            $app = $append ? 'application_appendable_hash_type' : 'application_hash_type';
            $applicationCases[$variant] = $append
                ? "\$second === $key::instance() ? new $app(\$element, \$second) : "
                : "new $app(\$element, \$second)";
            $recipe = applicationHashRecipeArguments($runtime, $hash, $append);
            $appInitialization = '';
            if ($hash['initialization'] !== null) {
                $mode = isset($init['consume']) ? 'consume' : 'read_only';
                // Application layouts have no fixed entry-size bound at PHP preparation time.
                $appInitialization = "\tpublic function keyed_initialization(): initialization_transport { return new initialization_transport("
                    . "\$this->native_name . " . var_export('::' . $init['entry'], true) . ", \$this->native_name . "
                    . var_export('::' . $init['input'], true) . ", \$this->native_name . " . var_export('::' . $init[$mode], true) . ", 0); }\n";
            }
            $applicationProbe = $probes->source_index ? compilerApplicationEntryProbe($probes->ordinary->payloads, $definitions) : '';
            $code .= strtr($template, array_replace($bindings, [
                '@indexed_probe@' => $applicationProbe,
                '@lookup_property@' => "\tprivate ?runtime_function \$shared_lookup;",
                '@lookup@' => "\tpublic function shared_lookup_function(): ?runtime_function { return \$this->shared_lookup; }\n", '@initialization@' => $appInitialization,
                '@append_method@' => $append ? $appendMethod : '',
                '@methods@' => compilerCollectionMethods($sourceMethods, $hash, $definitions, '$this->key_type'),
                '@class@' => $app, '@interfaces@' => ' implements application_collection_type, key_presence_type, shared_value_lookup_type, key_iterable_type' . ($applicationProbe === '' ? '' : ', application_indexed_presence_type') . $writableInterface . $storeInterfaces . $access . ($appInitialization !== '' ? ', keyed_initializer_type' : '') . $transfer . ($append ? ', appendable_collection_type' : ''),
                '@iteration@' => compilerTraversalMethods($hash['traversal'], '$this->value_type', '$this->key_type', constructed: true, indexedTypes: $indexedTypes),
                '@identity@' => strtr(readFile(__DIR__ . '/../templates/collections/application_hash_identity.php.tpl'), [
                    '@shared_lookup_source@' => $provider->shared_lookup->source,
                    '@shared_lookup_member@' => $provider->shared_lookup->member,
                    '@family@' => var_export($family, true),
                    '@presence@' => rtrim(str_replace("$key::instance()", '$key', $presence)),
                ]),
                '@cpp@' => '$this->native_name',
                '@header@' => var_export(providerHeader($runtime['submodules'], typeExport($runtime['submodules'], $runtime['hashes']['count_type'])['provider']), true),
                '@factory@' => "\tpublic static function concrete_recipe(): string { return " . var_export(hashConcreteRecipe($hash), true) . "; }\n\t/** @return type_definition[] */\n\tpublic function concrete_types(): array { return ['k' => \$this->key_type, 'v' => \$this->value_type]; }\n\t/** @return string[] */\n\tpublic function recipe_arguments(): array { return ['enable_shared_lookup' => \$this->shared_lookup !== null ? '1' : '',\n\t\t'enable_owner_presence' => \$this->probes_stored_owner() ? '1' : ''] + " . var_export($recipe, true) . "; }",
            ]));
        }
        $cases[] = "\t\t\tif ((\$element === $value::instance()) && (\$second === $key::instance())) return $class::instance();";
    }
    $dispatch = ($applicationCases['append'] ?? '') . ($applicationCases['generic'] ?? '');
    if ($dispatch !== '') {
        $dispatch = "\t\tif (\$family === " . var_export($family, true) . " && \$second !== null && Generic_Capabilities::hash_application(\$element, \$second)) {\n"
            . "\t\t\treturn $dispatch;\n\t\t}\n";
    }
    return [$code, implode("\n", $cases), $family, $dispatch];
}

/** Application classes are shared across payloads; test the associated type at preparation time. */
function compilerApplicationEntryProbe(array $values, array $definitions): string {
    if ($values === []) return '';
    $tests = [];
    foreach ($values as $value) {
        if ($value === 'shared_owner') $tests[] = '$this->value_type instanceof shared_record_type_definition';
        elseif (isset($definitions[$value])) $tests[] = '$this->value_type === type_' . $definitions[$value]['class'] . '::instance()';
    }
    if ($tests === []) return '';
    return "\tpublic function supports_indexed_presence(): bool { return " . implode(' || ', $tests) . "; }\n"
        . "\tpublic function entry_probe_key_type(): type_definition { return \$this->key_type; }\n";
}
