<?php
declare(strict_types=1);
namespace Scpp\Api;
require_once __DIR__ . '/concrete_type.php';

/** Instantiate a generator-owned recipe from already resolved native types, without interpreting C++ templates. */
function concreteTemplate(string $name, array $types, array $values, string $namespace = '', bool $application = false): array {
    $recipe = concreteRecipe($name);
    $parameters = object(at($recipe, 'parameters'));
    requireThat(array_diff_key($types, $parameters) === [] && array_diff_key($parameters, $types) === [], "Concrete type arguments differ from $name parameters");
    $contracts = '';
    $aliases = [];
    foreach ($parameters as $parameter => $contract) {
        fields($contract, ['alias', 'requires']);
        $alias = textValue(at($contract, 'alias'));
        requireThat(!isset($aliases[$alias]), 'Duplicate concrete type alias');
        $aliases[$alias] = true;
        requireThat((bool)preg_match('/^[A-Za-z_][A-Za-z_0-9]*$/D', $alias), 'Invalid concrete type alias');
        $type = $types[$parameter];
        requireThat($type instanceof ConcreteType, 'Concrete type must implement ConcreteType');
        $spelling = $type->cppType($namespace);
        requireThat($type->identity() !== '' && $spelling !== '', 'Concrete type must have an identity and resolved C++ spelling');
        requireThat(!array_key_exists($parameter, $values), 'Concrete type argument shadows a value argument');
        $values[$parameter] = $spelling;
        $contracts .= "using $alias = $spelling;\n";
        foreach (names(at($contract, 'requires')) as $requirement) {
            requireThat($type->supports($requirement) !== false, "Concrete type {$type->identity()} does not support $requirement");
            if ($requirement === 'nothrow_destructible') $contracts .= "static $alias& {$alias}_contract_value() noexcept;\n";
            $expression = match ($requirement) {
                'copy_constructible' => "__is_constructible($alias, const $alias&)",
                'nothrow_move_constructible' => "__is_nothrow_constructible($alias, $alias&&)",
                'nothrow_move_assignable' => "__is_nothrow_assignable($alias&, $alias&&)",
                'nothrow_destructible' => "noexcept({$alias}_contract_value().~$alias())",
                default => throw new \RuntimeException("Unknown concrete requirement: $requirement"),
            };
            $contracts .= "static_assert($expression, \"$name requires $parameter.$requirement\");\n";
        }
    }
    if (isset($recipe->hash_key)) {
        $key = $types[textValue($recipe->hash_key)] ?? null;
        requireThat($key instanceof ConcreteHashKey, 'Concrete hash requires a key contract');
        $hash = $key->hashExpression('key');
        $equal = $key->equalityExpression('left', 'right');
        requireThat($hash !== null && $equal !== null, 'Concrete type is not hashable');
        requireThat(!array_key_exists('hash', $values) && !array_key_exists('equal', $values), 'Key operations belong to the type contract');
        $values += compact('hash', 'equal');
    }
    requireThat(!array_key_exists('type_contracts', $values), 'Concrete type contracts are generated');
    if (isset($recipe->indexed_store->stable_key_member)) $values['stable_store'] = $recipe->indexed_store->stable_key_member;
    if (isset($recipe->fill_factory)) $values['fill_member'] = $recipe->fill_factory->member;
    if (isset($recipe->shared_lookup)) $values['shared_lookup_member'] = $recipe->shared_lookup->member;
    if (isset($recipe->coalescing_lookup)) $values['coalescing_lookup'] = $recipe->coalescing_lookup->member;
    if (isset($recipe->checked_slot)) $values['checked_slot'] = checkedSlotMethod($recipe);
    if (isset($recipe->entry_presence->owner_probe)) $values['owner_probe'] = $recipe->entry_presence->owner_probe;
    $values['type_contracts'] = $contracts;
    if (isset($recipe->hash_key)) $values['storage_name'] = $application ? $values['n'] . '_storage' : $values['n'] . '::storage';
    if (($recipe->application_base ?? '') === 'vector') {
        $values['iteration_item'] = $application ? 'scpp_escape_read_slot(position)' : $values['access'] . '::read(*this)[static_cast<std::size_t>(position)]';
    }
    $result = [];
    $sharedVector = $application && ($recipe->application_base ?? '') === 'vector';
    $sharedTraversal = $sharedVector && $values['limit_method'] === 'iteration_limit' && $values['next_method'] === 'iteration_next';
    foreach (object(at($recipe, 'fragments')) as $section => $fragments) {
        $result[$section] = '';
        foreach (listValue($fragments) as $fragment) {
            if (is_object($fragment)) {
                fields($fragment, ['template', 'when']);
                $condition = textValue(at($fragment, 'when'));
                requireThat(array_key_exists($condition, $values), 'Unknown concrete fragment condition');
                requireThat(in_array($values[$condition], ['', '1'], true), 'Concrete fragment condition must be empty or 1');
                if ($values[$condition] === '') continue;
                $fragment = at($fragment, 'template');
            }
            if ($application && in_array($fragment, $recipe->inherited_fragments ?? [], true)) continue;
            if ($sharedVector) {
                $shared = match ($fragment) {
                    'collections/vector_capacity_declaration' => ['capacity', 'resize', 'compact'],
                    'collections/vector_reserve_declaration' => ['reserve'],
                    'collections/vector_capacity_definition', 'collections/vector_reserve_definition' => [],
                    'collections/vector_traversal_declaration' => $sharedTraversal ? ['iteration_limit', 'iteration_next'] : null,
                    'collections/vector_iteration', 'collections/vector_output_declaration', 'collections/vector_output_iteration' =>
                        $sharedTraversal ? [] : null,
                    default => null,
                };
                if ($shared !== null) {
                    foreach ($shared as $method) $result[$section] .= "    using application_vector::$method;\n";
                    continue;
                }
            }
            if ($application && $fragment === 'core/iteration_output') continue;
            if ($application && in_array($fragment, ['collections/vector_iteration_output','collections/hash_iteration_output'], true)) {
                $slot = $values[$recipe->application_base === 'vector' ? 'e' : 'v'];
                $result[$section] .= "using iteration_output = ::scpp::detail::iteration_output<$slot>;\n";
                continue;
            }
            $result[$section] .= template(textValue($fragment), $values);
        }
    }
    return $result;
}

/** Bind the mutating value overload. A provider may restrict append to a particular key type. */
function collectionAppendMember(object $provider, array $methods, string $value, ?string $key = null): string {
    $append = at($provider, 'append_value');
    fields($append, ['member', 'key', 'result']);
    $member = textValue(at($append, 'member'));
    requireThat(recordIdentifier($member), 'Invalid collection append member');
    if (isset($append->key) && textValue($append->key) !== $key) return '';
    $result = match (at($append, 'result')) {
        'void' => 'void',
        'key' => $key,
        default => throw new \RuntimeException('Unknown collection append result'),
    };
    foreach ($methods as $method) {
        if ($method['name'] !== $member || $method['arguments'] !== [$value]) continue;
        $mutable = ($method['mutates'] ?? false) || ($method['receiver'] ?? null) === 'mutable_reference';
        requireThat($mutable && $result !== null && $method['result'] === $result, 'Invalid collection append signature');
        return $member;
    }
    throw new \RuntimeException('Missing collection append overload: ' . $member);
}

/** Read immutable generator-owned recipe data once; callers supply only settled type contracts. */
function concreteRecipe(string $name): mixed {
    static $recipes = [];
    if (isset($recipes[$name])) return $recipes[$name];
    $recipe = decode(readFile(__DIR__ . '/../templates/' . $name . '.concrete.json'), 'concrete template');
    fields($recipe, ['key_presence', 'copied_lookup', 'shared_lookup', 'index_paths', 'cardinality', 'source_methods', 'position_index_keys', 'borrowed_append_cursor', 'parameters', 'fragments', 'application_base', 'inherited_fragments', 'application', 'includes', 'hash_key', 'destination_append', 'checked_slot', 'writable_iteration', 'entry_presence', 'indexed_probes', 'fill_factory', 'map_result', 'subset_result', 'entry_insertion', 'indexed_entry_types', 'indexed_read', 'indexed_store', 'append_value', 'declarations', 'default_construction', 'segment', 'private_copy_allocation_only', 'coalescing_lookup', 'application_scalar_values', 'application_scalar_elements']);
    if (isset($recipe->hash_key)) {
        $lookupRoles = [];
        foreach (['key_presence', 'copied_lookup', 'shared_lookup'] as $role) {
            $binding = at($recipe, $role);
            fields($binding, ['source', 'member']);
            $source = textValue(at($binding, 'source'));
            requireThat(recordIdentifier($source) && recordIdentifier(textValue(at($binding, 'member')))
                && !isset($lookupRoles[$source]), "Invalid collection lookup binding: $role");
            $lookupRoles[$source] = $role;
        }
        $recipe->lookup_roles = $lookupRoles;
    }
    if (property_exists($recipe, 'source_methods')) {
        foreach (object($recipe->source_methods) as $member => $contract) {
            fields($contract, ['parameters', 'result', 'mutates', 'adaptation']);
            requireThat(recordIdentifier($member) && textValue(at($contract, 'result')) !== ''
                && is_bool(at($contract, 'mutates')), 'Invalid collection method contract');
            foreach (listValue(at($contract, 'parameters')) as $role) {
                requireThat(in_array($role, ['key', 'value', 'count'], true), 'Unknown collection method parameter');
            }
        }
    }
    if (property_exists($recipe, 'indexed_entry_types')) {
        fields($recipe->indexed_entry_types, ['protocol', 'key_diagnostic']);
    }
    if (isset($recipe->fill_factory)) {
        fields($recipe->fill_factory, ['source', 'member']);
        foreach (['source', 'member'] as $field) {
            requireThat(recordIdentifier(textValue(at($recipe->fill_factory, $field))), 'Invalid collection fill factory identifier');
        }
    }
    if (isset($recipe->coalescing_lookup)) {
        $lookup = $recipe->coalescing_lookup;
        fields($lookup, ['member', 'source_index']);
        requireThat(recordIdentifier(textValue(at($lookup, 'member'))) && is_bool(at($lookup, 'source_index')),
            'Invalid coalescing lookup binding');
    }
    if (isset($recipe->indexed_probes)) {
        $probes = $recipe->indexed_probes;
        fields($probes, ['source_index', 'ordinary', 'regex']);
        requireThat(is_bool(at($probes, 'source_index')), 'Invalid indexed probe grant');
        foreach (['ordinary', 'regex'] as $kind) {
            $probe = at($probes, $kind);
            fields($probe, ['header', 'payloads']);
            headerPath(at($probe, 'header'));
            if ($kind !== 'regex' || at($probe, 'payloads') !== 'all') names(at($probe, 'payloads'));
        }
        requireThat($probes->ordinary->header !== $probes->regex->header, 'Duplicate indexed probe header');
    }
    if (isset($recipe->entry_presence)) {
        $presence = $recipe->entry_presence;
        switch (at($presence, 'protocol')) {
            case 'checked_slot':
                fields($presence, ['protocol']);
                checkedSlotMethod($recipe);
                break;
            case 'key_lookup':
                fields($presence, ['protocol', 'owner_probe']);
                requireThat(recordIdentifier(textValue(at($presence, 'owner_probe'))), 'Invalid entry owner probe');
                break;
            default:
                throw new \RuntimeException('Invalid entry presence protocol');
        }
    }
    return $recipes[$name] = $recipe;
}

/** Checked slots borrow an existing element from a mutable lvalue for one immediate access. */
function checkedSlotMethod(object $recipe): string {
    $slot = at($recipe, 'checked_slot');
    fields($slot, ['method', 'key', 'value', 'missing']);
    $method = textValue(at($slot, 'method'));
    requireThat(recordIdentifier($method), 'Invalid checked slot member');
    $key = $recipe->hash_key ?? 'index';
    $valueParameters = array_diff(array_keys(object($recipe->parameters)), [$key]);
    requireThat(at($slot, 'key') === $key && array_values($valueParameters) === [at($slot, 'value')],
        'Invalid checked slot associated types');
    requireThat(at($slot, 'missing') === ($key === 'index' ? 'sequence_index_out_of_range' : 'hash_missing_key'),
        'Invalid checked slot failure');
    return $method;
}

/** Package a concrete application definition without family-specific compiler assembly. */
function concreteApplication(string $name, array $types, array $values, string $namespace): string {
    $recipe = concreteRecipe($name);
    $parts = concreteTemplate($name, $types, $values, $namespace, true);
    foreach ($types as $parameter => $type) $values[$parameter] = $type->cppType($namespace);
    if (isset($types['k'])) $values['storage_name'] = $values['n'] . '_storage';
    foreach ($parts as $section => $text) $values['section_' . $section] = $text;
    $values['destination_friend'] = isset($recipe->destination_append) ? 'friend struct destination_' . $values['n'] . ';' : '';
    return template(textValue(at($recipe, 'application')), $values);
}

/** Reuse runtime helper declarations/source without exposing private include paths to applications. */
function concreteSupport(string $name): string {
    $text = '';
    foreach (listValue(concreteRecipe($name)->includes ?? []) as $header) $text .= includeHeader(concreteSupportPath($header));
    if (isset(concreteRecipe($name)->application_base)) $text .= concreteApplicationBase($name);
    return $text;
}

/** Publish the type-dependent core once using the same operation recipes as the runtime bindings. */
function concreteApplicationBase(string $name): string {
    $recipe = concreteRecipe($name);
    $family = $recipe->application_base;
    $params = $family === 'vector' ? 'class Slot, class Count, class bool_t' : 'class Key, class Value, class Storage, class Count, class bool_t';
    $arguments = $family === 'vector' ? 'Slot, Count, bool_t' : 'Key, Value, Storage, Count, bool_t';
    $base = 'application_' . $family;
    $values = ['n' => "$base<$arguments>", 'count' => 'Count', 'e' => 'Slot', 'k' => 'Key', 'v' => 'Value',
        'inline' => "template<$params> inline ", 'checked_slot' => checkedSlotMethod($recipe)];
    if (isset($recipe->coalescing_lookup)) $values += ['coalescing_lookup' => $recipe->coalescing_lookup->member, 'stable_store' => $recipe->indexed_store->stable_key_member];
    $methods = $family === 'vector' ? 'vector_methods' : 'hash_value_methods';
    $values['declarations'] = template("collections/{$methods}_declaration", $values);
    $methods = $family . '_methods_definition';
    $values['definitions'] = template("collections/$methods", $values);
    if ($family === 'vector') {
        $values += ['qual' => 'const ', 'ref' => '&', 'buffer' => '::scpp::detail',
            'next_method' => 'iteration_next', 'limit_method' => 'iteration_limit',
            'iteration_item' => 'scpp_escape_read_slot(position)', 'shared_declarations' => ''];
        foreach (['capacity', 'reserve', 'traversal', 'output'] as $group) {
            $values['shared_declarations'] .= template("collections/vector_{$group}_declaration", $values);
        }
        foreach (['capacity_definition', 'reserve_definition', 'iteration', 'output_iteration'] as $part) {
            $values['definitions'] .= template("collections/vector_$part", $values);
        }
    }
    $guard = 'SCPP_APPLICATION_' . strtoupper($family) . '_BASE';
    $output = "#ifndef SCPP_APPLICATION_ITERATION_OUTPUT\n#define SCPP_APPLICATION_ITERATION_OUTPUT\nnamespace scpp::detail {\n"
        . "template<class Slot> struct iteration_output {\n    using value_type = Slot;\n" . template('core/iteration_output') . "}\n#endif\n";
    return $output . "#ifndef $guard\n#define $guard\nnamespace scpp::detail {\n" . template("collections/{$family}_base", $values + ['params' => $params])
        . "}\n#endif\n";
}

/** Collection recipes may import only installed runtime contracts. */
function concreteSupportPath(mixed $value): string {
    $path = textValue($value);
    requireThat(preg_match('~^scpp/(?:[a-z][a-z0-9_]*/)*[a-z][a-z0-9_]*\.hpp$~D', $path) === 1, 'Invalid concrete support path');
    return $path;
}
