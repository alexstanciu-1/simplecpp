<?php
declare(strict_types=1);
namespace Scpp\Api;
require_once __DIR__ . '/../php/input.php';
require_once __DIR__ . '/../php/target.php';
require_once __DIR__ . '/../php/scalars.php';
require_once __DIR__ . '/../php/publication.php';
require_once __DIR__ . '/../php/render_compiler.php';
require_once __DIR__ . '/../php/families.php';
require_once __DIR__ . '/../php/render.php';
require_once __DIR__ . '/../php/render_sequences.php';
require_once __DIR__ . '/../php/render_modules.php';

/** Locate a normalized test row by canonical identity, independent of family expansion order. */
function conversion_row(object $metadata, string $from, string $to): object {
    foreach ($metadata->compiler->conversions as $row) if ($row->from === $from && $row->to === $to) return $row;
    throw new \LogicException('Missing test conversion');
}

/** A generated result arm may cover several operators with the same result. */
function direct_result(string $source, string $op, string $result): bool {
    return (bool)preg_match('/binary_operator::' . $op . '(?:, binary_operator::\w+)* => type_' . $result . '::instance\(\)/', $source);
}

$root = dirname(__DIR__, 3);
$facts = targetFacts(decode(readFile($argv[1]), 'facts'), decode(readFile($argv[2]), 'context'));
$metadata = decode(readFile($root . '/runtime/metadata/runtime.json'), 'metadata');
// A newly published value uses a common profile. Missing or contradictory proof fails before emission.
$profiles = clone $metadata->capabilities->native_storage[0];
$profiles->types = ['probe_value'];
foreach ([[], [$profiles, $profiles], [(object)(['fallible_default' => true] + (array)$profiles)], [(object)(['size' => 3] + (array)$profiles)], [$profiles]] as $groups) {
    $publication = ['resource_types' => ['probe_value' => []]];
    $source = (object)['capabilities' => (object)['native_storage' => $groups]];
    try {
        prepareNativeStorage($source, $publication);
        requireThat($groups === [$profiles] && $publication['native_storage']['probe_value']['size'] === $profiles->size,
            'Invalid field profile accepted');
    } catch (\RuntimeException $error) {
        if ($groups === [$profiles] || !str_contains($error->getMessage(), 'native storage')) throw $error;
    }
}
foreach (['text_builder' => ['text_builders' => ['text_builder' => []]],
          'string_parts_builder' => ['text_builders' => ['string_parts_builder' => []]],
          'exception' => ['exception' => []]] as $kind => $publication) {
    try {
        prepareNativeStorage((object)[], $publication);
        throw new \LogicException("Accepted missing profile for $kind");
    } catch (\RuntimeException $error) {
        if ($error->getMessage() !== "Missing native storage: $kind") throw $error;
    }
}
// Distinct transport rows grant independent operations. Optional widths require an active scalar provider.
$catalogBytes = readFile("$root/compiler/types/sdk_roles.json");
$catalog = decode($catalogBytes, 'SDK roles');
$transportTypes = registry($metadata, $facts);
$transportDefinitions = compilerTypePlan(compilerProviderMetadata($metadata), $facts, $transportTypes);
$transportDefinitions['uint64'] = ['class' => 'uint64', 'strategy' => 'transport', 'aliases' => ['uint64']];
$fullTransport = compilerCollectionTransport($catalog, $transportDefinitions, $transportTypes);
$reducedDefinitions = array_diff_key($transportDefinitions, array_flip(['int16', 'uint32', 'uint64']));
$reducedTransport = compilerCollectionTransport($catalog, $reducedDefinitions, $transportTypes);
requireThat(in_array(['string', 'int16'], $fullTransport['result']['entries'], true)
    && !in_array(['string', 'int16'], $reducedTransport['result']['entries'], true)
    && in_array(['string', 'uint64'], $fullTransport['reset']['nested_shared_keys'], true)
    && $reducedTransport['reset']['nested_shared_keys'] === [['string', 'string']]
    && $reducedTransport['reset']['weak_value_keys'] === [], 'Unavailable collection provider granted transport');
$catalog->{'collection-transport-v1'}->callback->writable_positions = [];
$restricted = compilerCollectionTransport($catalog, $transportDefinitions, $transportTypes);
$expected = $fullTransport;
$expected['callback']['writable_positions'] = [];
requireThat($restricted === $expected && $fullTransport['callback']['writable_positions'] === ['int'],
    'Withdrawing writable transport changed an independent grant');
foreach (['missing', 'extra', 'arity', 'unknown', 'alias', 'inactive', 'nested', 'key', 'null'] as $fault) {
    $catalog = decode($catalogBytes, 'SDK roles');
    $groups = $catalog->{'collection-transport-v1'};
    switch ($fault) {
        case 'missing': unset($groups->callback->readonly_positions); break;
        case 'extra': $groups->snapshot->writable_positions = ['int']; break;
        case 'arity': $groups->result->entries[] = ['int']; break;
        case 'unknown': $groups->result->positions[] = 'integer_lookalike'; break;
        case 'alias': $groups->snapshot->positions[] = 'uint8'; break;
        case 'inactive': $groups->reset->weak_value_keys[] = 'uint32'; break;
        case 'nested': $groups->reset->nested_shared_keys[] = ['uint32', 'float']; break;
        case 'key': $groups->callback->entries[] = ['int', 'bool']; break;
        case 'null': $groups->dispatch->ref_scalars[] = 'null'; break;
    }
    try {
        compilerCollectionTransport($catalog, $reducedDefinitions, $transportTypes);
        throw new \LogicException("Accepted invalid collection transport: $fault");
    } catch (\RuntimeException $error) {
        if (!str_contains($error->getMessage(), match ($fault) {
            'missing' => 'Missing metadata field', 'extra' => 'Unknown field', default => 'collection transport',
        })) throw $error;
    }
}
require_once __DIR__ . '/integer_guarantees.php';
checkIntegerGuarantees($metadata, $facts);
// Keep the legacy core matrix fixture deliberately core-only; optional activation has its own proofs.
$optionalWidths = $metadata->compiler->modules->{'runtime-numeric'}->types;
foreach ($optionalWidths as $identity) {
    unset($metadata->compiler->value_types->$identity, $metadata->compiler->three_way->types->$identity);
    $metadata->compiler->strict_identity->types = array_values(array_diff($metadata->compiler->strict_identity->types, [$identity]));
}
unset($metadata->compiler->modules->{'runtime-numeric'}, $metadata->compiler->published_transport_types);
$metadata->compiler->integer_operators->compounds->types = ['int64', 'uint8'];
[$flags, $all, $extra] = compilerCapabilityFlags($metadata->compiler);
[$roles, $standard] = compilerCollectionRoles(decode($catalogBytes, 'SDK roles'), $flags, $all);
// Source preparation and the SDK validator share one catalog. Pin v1 independently so a change
// to either side's method order, binder constraints or operand slots requires an explicit ABI review.
$rolesV1 = [
    'Appendable' => [1, ['append' => ['void', 0]]],
    'Collection' => [1, ['size' => ['int'], 'value_at' => [0, 'int']]],
    'IndexInsertable' => [2, ['put' => ['void', 1, 0]]],
    'IndexReplaceable' => [2, ['replace' => ['void', 1, 0]]],
    'List' => [1, ['size' => ['int'], 'at' => [0, 'int']]],
    'Map' => [2, ['size' => ['int'], 'at' => [0, 1], 'has' => ['bool', 1], 'key_at' => [1, 'int'], 'value_at' => [0, 'int']]],
];
$standardV1 = [
    'vector' => [
        'constraints' => ['Element'],
        'roles' => ['List' => [0], 'Appendable' => [0], 'IndexReplaceable' => [0, 'int']],
    ],
    'hash' => [
        'constraints' => ['Element', 'HashKey'],
        'roles' => ['Map' => [0, 1], 'IndexInsertable' => [0, 1], 'IndexReplaceable' => [0, 1]],
    ],
];
requireThat($roles === $rolesV1 && $standard === $standardV1, 'Collection v1 role or adoption ABI changed');
foreach (['access', 'method', 'arity', 'missing', 'reversed'] as $fault) {
    $catalog = decode($catalogBytes, 'SDK roles');
    $declarations = $catalog->{'collection-roles-v1'};
    $family = $catalog->{'standard-collections-v1'}->hash;
    switch ($fault) {
        case 'access': $declarations->ElementAccess = $declarations->List; break;
        case 'method': $declarations->List[1]->at = [1, 'int']; break;
        case 'arity': $family->roles->IndexInsertable = [0]; break;
        case 'missing': unset($family->roles->IndexReplaceable); break;
        case 'reversed': $family->roles->Map = [1, 0]; break;
    }
    try {
        compilerCollectionRoles($catalog, $flags, $all);
        throw new \LogicException("Accepted invalid collection metadata: $fault");
    } catch (\RuntimeException $error) {
        if (!str_contains($error->getMessage(), 'collection')) throw $error;
    }
}
requireThat(!isset($flags['Map']) && count($flags) === 7, 'Internal capability became a source constraint');
foreach (['List', 'Map'] as $name) {
    requireThat($extra[$all[$name]] === ($all['Collection'] | $all['Countable'] | $all['Iterable'] | $all['KeyIterable']),
        'Missing collection implications or unexpected mutation');
}
[$top] = compilerGenericPromises(array_fill_keys(array_map(fn($n) => "Bit$n", range(0, 31)), []));
requireThat($top['Bit31'] === (1 << 31), 'Lost high capability bit');
requireThat($extra[$flags['HashKey']] === ($flags['Element'] | $flags['Copyable']), 'Missing HashKey storage promises');
requireThat($extra[$flags['Integer']] === ($flags['HashKey'] | $flags['Element'] | $flags['Copyable'] | $flags['Movable']
    | $flags['Equatable'] | $flags['DefaultConstructible']), 'Missing transitive Integer promise');
foreach ([['A' => ['B']], ['A' => ['B'], 'B' => ['A']], array_fill(0, 33, [])] as $invalid) {
    try {
        compilerGenericPromises($invalid);
        throw new \LogicException('Invalid generic implications accepted');
    } catch (\RuntimeException $error) {
        requireThat(str_contains($error->getMessage(), 'generic') || str_contains($error->getMessage(), 'Generic'), 'Unexpected capability error');
    }
}
$missingIdentity = unserialize(serialize($metadata));
$missingIdentity->compiler->strict_identity->types = array_values(array_diff($metadata->compiler->strict_identity->types, ['uint8']));
try {
    renderCompiler($missingIdentity, $facts);
    throw new \LogicException('Integer admitted without strict comparison');
} catch (\RuntimeException $error) {
    requireThat($error->getMessage() === 'Invalid generic Integer provider: uint8', $error->getMessage());
}

$originalExportMetadata = serialize($metadata);
$files = renderCompiler($metadata, $facts);
requireThat(str_contains($files['types/int64.php'], 'use hash_key_policy;')
    && str_contains($files['types/uint8.php'], 'use hash_key_policy;'), 'Missing Integer promise without native hash publication');
requireThat(str_contains($files['types/registry.php'], '$candidates = $minimum < 0 ? [] : [type_uint8::class];'),
    'Compact enum candidates must follow the generated integer inventory');
$peerCarriers = unserialize($originalExportMetadata)->carriers;
unset($peerCarriers->peer_equality->operators->equal);
$strictPeers = compilerPeerEquality($peerCarriers, [], []);
requireThat(!str_contains($strictPeers, 'binary_operator::equal') && str_contains($strictPeers, 'binary_operator::identical'),
    'Removing ordinary equality must preserve only the strict peer binding');
$peerCarriers->operand_participation->families = ['nullable', 'result_or_false'];
$restrictedPeers = compilerPeerEquality($peerCarriers, [], []);
requireThat(str_contains($strictPeers, 'return $type->operand_payload();') && !str_contains($strictPeers, '$type->family, ['),
    'Full participation should project the canonical operand without filtering families');
requireThat(str_contains($restrictedPeers, "!in_array(\$type->family, ['nullable', 'result_or_false'], true)")
    && !str_contains($restrictedPeers, "'result_or_bool'") && !str_contains($restrictedPeers, '.is_false()'),
    'Removing a participating family must also remove its shared alternate comparison');
$invalidMetadata = unserialize($originalExportMetadata);
$invalidMetadata->carriers->error->peer_equality->identical->fields[] = 'address';
try {
    $plan = [];
    prepareCarriers($invalidMetadata, (object)[], $plan);
    throw new \LogicException('Accepted a non-field in error identity');
} catch (\RuntimeException $error) {
    requireThat(str_contains($error->getMessage(), 'Invalid error identity fields'), 'Unexpected peer state validation error');
}
// A type opts into dispatch independently of its ordinary equality and literal operations.
$dispatch = unserialize($originalExportMetadata);
unset($dispatch->compiler->value_types->string->constant_dispatch);
$removed = renderCompiler($dispatch, $facts);
requireThat(str_contains($files['types/string.php'], 'constant_dispatch::byte_equality')
    && !str_contains($removed['types/string.php'], 'function constant_dispatch(')
    && $removed['types/int64.php'] === $files['types/int64.php'], 'Dispatch capability removal leaked across types');
$dispatch->compiler->value_types->string->constant_dispatch = 'integer_switch';
try {
    renderCompiler($dispatch, $facts);
    throw new \LogicException('Accepted native integer switch for a byte string');
} catch (\RuntimeException $error) {
    requireThat(str_contains($error->getMessage(), 'Invalid constant dispatch strategy'), 'Unexpected dispatch validation error');
}
// The target, rather than the PHP host or ordinary LL carrier, selects exact overload literals.
foreach (['long' => 'L', 'long long' => 'LL'] as $native => $suffix) {
    $target = $facts;
    $target['fixed_integers']['int64']['native_name'] = $native;
    $integer = renderCompiler($metadata, $target)['types/int64.php'];
    requireThat(str_contains($integer, "'(-9223372036854775807$suffix - 1$suffix)' : \$value . '$suffix'"),
        'Exact argument literals ignored target native identity');
}
// A runtime function must follow the published source spelling and binding in both outputs.
$functionMetadata = unserialize($originalExportMetadata);
$declaration = $functionMetadata->string->functions->strlen;
$functionMetadata->compiler->php_builtin_admission->count_bytes = $functionMetadata->compiler->php_builtin_admission->strlen;
unset($functionMetadata->compiler->php_builtin_admission->strlen, $functionMetadata->string->functions->strlen);
$functionMetadata->string->functions->count_bytes = $declaration;
$declaration->symbol = 'scpp::str::measured_bytes';
$demand = decode(readFile($root . '/runtime/metadata/publication.json'), 'publication');
$demand->string->functions = ['count_bytes'];
unset($demand->boxed->php_operations, $demand->boxed->query_builder); // This publication omits the URL component codecs used by both query helpers.
$lineOnly = unserialize(serialize($functionMetadata));
$lineOnly->carriers->error->peer_equality->identical->fields = ['line'];
$lineOnlyRuntime = render(prepareRuntime($lineOnly, $demand, $facts))['src/runtime.cpp'];
requireThat(str_contains($lineOnlyRuntime, '(view && other.view && view->get_line() == other.view->get_line())'),
    'Native error identity must use exactly the catalog fields');
$mtDemand = clone $demand;
foreach ([false, true] as $enabled) {
    $mtDemand->mt_segments = $enabled;
    $mtPlan = prepareRuntime($functionMetadata, $mtDemand, $facts);
    $runtimeFiles = render($mtPlan);
    $registry = renderCompiler($functionMetadata, $facts, $mtPlan)['types/registry.php'];
    requireThat(str_contains($registry, 'HAS_MT_SEGMENTS = ' . ($enabled ? 'true;' : 'false;'))
        && str_contains($registry, 'function mt_join_result()') === $enabled
        && str_contains($registry, 'const string MT_JOIN_COLLECT') === $enabled
        && isset($runtimeFiles['public/scpp/mt_segment.hpp']) === $enabled
        && isset($runtimeFiles['public/scpp/mt_segments.hpp']) === $enabled
        && str_contains($runtimeFiles['public/' . $mtPlan['vectors_header']], 'mt_data()') === $enabled,
        'Compiler and runtime disagree on exclusive segment availability');
}
$resultProvider = (object)['default_construction' => 'empty', 'append_value' => (object)['member' => 'push_item', 'result' => 'void']];
$resultMethods = [['name' => 'push_item', 'result' => 'void', 'arguments' => ['int64'], 'mutates' => true]];
$resultPlan = $mtPlan;
$resultPlan['mt_join_result'] = mtJoinResultBinding($resultProvider, $mtPlan['mt_join_result']['type'], 'int64', $resultMethods);
requireThat(str_contains(renderCompiler($functionMetadata, $facts, $resultPlan)['types/registry.php'], 'results.push_item('),
    'MT result builder ignored the selected append member');
unset($resultProvider->default_construction);
try {
    mtJoinResultBinding($resultProvider, 'test_result', 'int64', $resultMethods);
    throw new \LogicException('Accepted an MT result builder without empty construction');
} catch (\RuntimeException $expected) {
    requireThat(str_contains($expected->getMessage(), 'empty construction'), 'Unexpected MT result rejection');
}
$asyncDemand = clone $demand;
foreach ([false, true] as $enabled) {
    $asyncDemand->async_frames = $enabled;
    $asyncPlan = prepareRuntime($functionMetadata, $asyncDemand, $facts);
    $asyncRuntime = render($asyncPlan);
    $registry = renderCompiler($functionMetadata, $facts, $asyncPlan)['types/registry.php'];
    requireThat(str_contains($registry, 'HAS_ASYNC_FRAMES = ' . ($enabled ? 'true;' : 'false;'))
        && isset($asyncRuntime['public/scpp/async/frame.hpp']) === $enabled
        && !isset($asyncRuntime['public/scpp/async_int64.hpp']), 'Frame selection emitted a concrete runtime task');
}
$functionPlan = prepareRuntime($functionMetadata, $demand, $facts);
$coreFiles = renderCompiler($functionMetadata, $facts, $functionPlan);
$registry = $coreFiles['types/registry.php'];
$carrierSource = $coreFiles['types/carriers.php'];
requireThat(substr_count($carrierSource, 'type_registry::numeric_promotion(') === 1
    && !str_contains($carrierSource, 'if ($left === type_')
    && str_contains($carrierSource, 'type_registry::strict_scalar_identity_peer($left)')
    && !str_contains($carrierSource, 'in_array($left->name')
    && substr_count($carrierSource, 'use writable_nullable_payload;') === 4,
    'Complete peer groups must reuse numeric and identity capabilities');
$narrow = unserialize(serialize($functionMetadata));
$narrow->carriers->payload_writes->strategies = ['string'];
$narrow->carriers->homogeneous_coalescing->payloads = ['int64'];
$narrowSource = renderCompiler($narrow, $facts, prepareRuntime($narrow, $demand, $facts))['types/carriers.php'];
foreach (['int64', 'uint8', 'string', 'float64'] as $name) {
    $body = explode("\n}", explode("final class type_nullable_$name ", $narrowSource, 2)[1], 2)[0];
    requireThat(str_contains($body, 'implements ordinary_presence_type')
        && str_contains($body, 'use writable_nullable_payload;') === ($name === 'string')
        && str_contains($body, 'use homogeneous_coalescing;') === ($name === 'int64'),
        'Narrow publication coupled presence, update and coalescing for ' . $name);
}
$narrow->carriers->payload_writes->strategies = ['boolean'];
try {
    renderCompiler($narrow, $facts, $functionPlan);
    throw new \LogicException('Published unsupported boolean writes');
} catch (\RuntimeException $error) {
    requireThat(str_contains($error->getMessage(), 'Unsupported nullable write strategy'), $error->getMessage());
}
unset($narrow->carriers->payload_writes);
requireThat(!str_contains(renderCompiler($narrow, $facts, $functionPlan)['types/carriers.php'], 'use writable_nullable_payload;'),
    'Removing writes must deny every nullable update');
requireThat(str_contains($registry, "'func:count_bytes'") && str_contains($registry, "'scpp::str::measured_bytes'")
    && !str_contains($registry, "'func:strlen'"), 'Source function registration ignored runtime metadata');
requireThat(isset($functionPlan['text_helpers']['stable_hash_string_u64'])
    && !str_contains($registry, "'general:func:stable_hash_string_u64'"),
    'A native-only uint64 helper acquired a compiler binding in the core fixture');
$admissionMeta = unserialize(serialize($functionMetadata));
$admissionMeta->compiler->php_builtin_admission->count_bytes = [['text', 'typed']];
$registry = renderCompiler($admissionMeta, $facts, $functionPlan)['types/registry.php'];
requireThat(str_contains($registry, "php_argument_labels: ['text'], php_exact_inputs: 0"), 'Missing published PHP input policy');
$admissionMeta->compiler->php_builtin_admission->count_bytes = [['text', 'writable']];
try {
    renderCompiler($admissionMeta, $facts, $functionPlan);
    throw new \LogicException('Writable admission on a value slot');
} catch (\RuntimeException $error) {
    requireThat(str_contains($error->getMessage(), 'Invalid PHP argument mode'), $error->getMessage());
}
requireThat(str_contains(render($functionPlan)['public/scpp/string.hpp'], 'measured_bytes(const string&'), 'String binding ignored runtime metadata');
$demand->string->functions = ['string_byte_from_int'];
$bytePlan = prepareRuntime($functionMetadata, $demand, $facts);
$registry = renderCompiler($functionMetadata, $facts, $bytePlan)['types/registry.php'];
requireThat(str_contains($registry, "'func:string_byte_from_int'") && !str_contains($registry, "'func:count_bytes'")
    && str_contains(render($bytePlan)['public/scpp/string.hpp'], 'string byte_from_int(int64 value)'), 'Checked byte function publication mismatch');
// A direct predicate uses its published symbol and provider across all source spellings.
$demand->string->functions = ['str_starts_with'];
$prefixMetadata = unserialize(serialize($functionMetadata));
$prefixMetadata->submodules->{'str.prefix'}->header = 'scpp/proof/prefix.hpp';
$prefixMetadata->string->functions->str_starts_with->symbol = 'scpp::str::prefix_probe';
$prefixPlan = prepareRuntime($prefixMetadata, $demand, $facts);
$registry = renderCompiler($prefixMetadata, $facts, $prefixPlan)['types/registry.php'];
foreach (['php:func:str_starts_with', 'cpp:string:starts_with', 'js:string:startsWith'] as $key) {
    requireThat(str_contains($registry, "'$key' =>")
        && preg_match("~'" . preg_quote($key, '~') . "' => [^\n]*'::scpp::str::prefix_probe', 'scpp/proof/prefix.hpp', const_reference_mask: 3~", $registry) === 1,
        'Direct prefix binding lost its provider or parameter contract');
}
$header = render($prefixPlan)['public/scpp/proof/prefix.hpp'];
requireThat(str_contains($header, 'class string;') && str_contains($header, 'bool_t prefix_probe(')
    && !str_contains($header, 'class string final'), 'Prefix declaration requires a complete string');
// Published argument labels belong to a single source spelling and follow metadata edits.
$demand->string->functions = ['str_repeat'];
$repeatSignature = $functionMetadata->string->functions->str_repeat->signatures->php;
$repeatSignature->parameter_names = ['fragment', 'copies'];
$repeatPlan = prepareRuntime($functionMetadata, $demand, $facts);
$registry = renderCompiler($functionMetadata, $facts, $repeatPlan)['types/registry.php'];
requireThat(substr_count($registry, "parameter_names: ['fragment', 'copies']") === 1
    && isset($repeatPlan['string_functions']['str_repeat']['adapters']['php']['parameter_names']),
    'Runtime free function lost its published parameter names');
foreach ([['same', 'same'], ['only_one'], ['invalid-name', 'copies']] as $invalidNames) {
    $repeatSignature->parameter_names = $invalidNames;
    try {
        prepareRuntime($functionMetadata, $demand, $facts);
        throw new \LogicException('Accepted invalid runtime parameter names');
    } catch (\RuntimeException $error) {
        requireThat(str_contains(strtolower($error->getMessage()), 'parameter name'), 'Unexpected runtime parameter-name error');
    }
}
$repeatSignature->parameter_names = ['string', 'times'];
$demand->string->functions = ['str_contains'];
$functionMetadata->string->functions->str_contains->members->js = 'hasBytes';
$predicatePlan = prepareRuntime($functionMetadata, $demand, $facts);
$registry = renderCompiler($functionMetadata, $facts, $predicatePlan)['types/registry.php'];
requireThat(str_contains($registry, "'js:string:hasBytes'") && str_contains($registry, "'php:func:str_contains'")
    && !str_contains($registry, "'js:string:includes'") && !str_contains($registry, "'cpp:string:starts_with'"),
    'String member lookup ignored flavor metadata or publication selection');
// Adding receiver spellings in metadata reuses the same folded search with ordinary JS/C++ integer results.
$demand->string->functions = ['stripos'];
$functionMetadata->string->functions->stripos->members = (object)['js' => 'probeIndex', 'cpp' => 'probe_find'];
$probe = prepareRuntime($functionMetadata, $demand, $facts);
$registry = renderCompiler($functionMetadata, $facts, $probe)['types/registry.php'];
$adapters = $probe['string_functions']['stripos']['adapters'];
requireThat(str_contains($registry, "'js:string:probeIndex'") && str_contains($registry, "'cpp:string:probe_find'")
    && $adapters['js']['search_offset'] === 'clamp' && $adapters['cpp']['search_offset'] === 'nonnegative'
    && !isset($adapters['js']['body']) && !isset($adapters['cpp']['body']) && $adapters['php']['body'] === 'search_offset_or_false',
    'Folded byte search failed to reuse flavor bindings');
// Each comparison adapter can be published independently.
foreach (['strcmp' => 'compare_bytes(arg0, arg1, false)', 'strcasecmp' => 'compare_bytes(arg0, arg1, true)',
    'strncmp' => 'compare_prefix(arg0, arg1, arg2, false)', 'strncasecmp' => 'compare_prefix(arg0, arg1, arg2, true)'] as $name => $call) {
    $demand->string->functions = [$name];
    $comparison = prepareRuntime($functionMetadata, $demand, $facts);
    $comparisonFiles = $groups = [];
    $definitions = '';
    renderSequences($comparison, $comparisonFiles, $definitions, $groups);
    $header = $comparisonFiles['public/scpp/php/string.hpp'];
    requireThat(str_contains($header, " $name(") && str_contains($header, $call)
        && !str_contains($header, 'substr_compare(') && substr_count($definitions, 'static int64 compare_byte_views(') === 1,
        'Isolated byte comparison publication mismatch');
}
// Every carrier in a public signature must be available in this publication.
foreach (['strpos' => ['result_or_false', 'int64'], 'hex2bin' => ['result_or_false', 'string'],
    'strstr' => ['result_or_false', 'string'], 'strpbrk' => ['result_or_false', 'string'],
    'strspn' => ['nullable', 'int64'], 'strcspn' => ['nullable', 'int64']] as $name => [$family, $payload]) {
    $restricted = unserialize(serialize($demand));
    $restricted->string->functions = [$name];
    $restricted->carriers->specializations = array_values(array_filter($restricted->carriers->specializations,
        static fn($row) => $row->family !== $family || $row->payload !== $payload));
    try {
        prepareRuntime($functionMetadata, $restricted, $facts);
        throw new \LogicException('Missing carrier was accepted for ' . $name);
    } catch (\RuntimeException $error) {
        requireThat(str_contains($error->getMessage(), "$name requires published $family<$payload>"), $error->getMessage());
    }
}
$demand->string->functions = [];
requireThat(!isset(prepareRuntime($functionMetadata, $demand, $facts)['string_functions']), 'Deselected string function remains published');
// A published formatter supplies the runtime and compiler binding together.
$functionMetadata->string->explicit_formatters->int64->symbol = 'format_integer_probe';
$formatPlan = prepareRuntime($functionMetadata, $demand, $facts);
requireThat(str_contains(render($formatPlan)['public/scpp/string.hpp'], 'format_integer_probe(int64 value)')
    && str_contains(renderCompiler($functionMetadata, $facts, $formatPlan)['types/string.php'], 'scpp::str::format_integer_probe'),
    'Text cast binding ignored formatter metadata');
$demand->string->explicit_formatters = [];
$formatPlan = prepareRuntime($functionMetadata, $demand, $facts);
requireThat(!isset($formatPlan['explicit_formatters'])
    && !str_contains(renderCompiler($functionMetadata, $facts, $formatPlan)['types/string.php'], 'value_conversion::format_int64'),
    'Deselected formatter remains available to the compiler');
// A publication may rename or omit the checked string read independently of other string operations.
$functionMetadata->string->index_read->method = 'read_byte_probe';
$indexPlan = prepareRuntime($functionMetadata, $demand, $facts);
$indexedType = renderCompiler($functionMetadata, $facts, $indexPlan)['types/string.php'];
$indexHeader = render($indexPlan)['public/scpp/string/type.hpp'];
requireThat(str_contains($indexHeader, 'uint8 read_byte_probe(int64 index) const')
    && str_contains($indexHeader, '#define SCPP_STRING_INDEX_READ_MEMBER read_byte_probe')
    && str_contains($indexedType, '.read_byte_probe(')
    && str_contains($indexedType, 'settle_element(type_uint8::instance(), byte_index_access::native_member)'),
    'String index lowering ignored its published binding');
$demand->string->index_read = false;
$indexPlan = prepareRuntime($functionMetadata, $demand, $facts);
$indexHeader = render($indexPlan)['public/scpp/string/type.hpp'];
requireThat(!str_contains($indexHeader, 'read_byte_probe')
    && !str_contains($indexHeader, 'SCPP_STRING_INDEX_READ_MEMBER')
    && str_contains($indexHeader, 'SCPP_STRING_INDEX_WRITE_MEMBER')
    && !str_contains(renderCompiler($functionMetadata, $facts, $indexPlan)['types/string.php'], 'byte_index_access::native_member'),
    'Deselected string read is still published');
// Byte replacement can be published without a read and has its own runtime binding.
$functionMetadata->string->index_write->method = 'replace_byte_probe';
$writePlan = prepareRuntime($functionMetadata, $demand, $facts);
$indexedType = renderCompiler($functionMetadata, $facts, $writePlan)['types/string.php'];
$indexHeader = render($writePlan)['public/scpp/string/type.hpp'];
requireThat(str_contains($indexHeader, 'void replace_byte_probe(int64 index, uint8 value)')
    && str_contains($indexHeader, '#define SCPP_STRING_INDEX_WRITE_MEMBER replace_byte_probe')
    && str_contains($indexedType, '.replace_byte_probe(')
    && str_contains($indexedType, 'return byte_index_access::native_member;'),
    'String store ignored its published binding');
$demand->string->index_write = false;
$writePlan = prepareRuntime($functionMetadata, $demand, $facts);
$indexHeader = render($writePlan)['public/scpp/string/type.hpp'];
requireThat(!str_contains($indexHeader, 'replace_byte_probe')
    && !str_contains($indexHeader, 'SCPP_STRING_INDEX_WRITE_MEMBER')
    && !str_contains(renderCompiler($functionMetadata, $facts, $writePlan)['types/string.php'], 'function byte_replace_access'),
    'Disabled string store is still published');
// Export planning is pure and order independent; public names do not select storage strategy.
$reorderedExports = unserialize($originalExportMetadata);
$reorderedExports->type_exports = array_reverse($reorderedExports->type_exports);
$reorderedExports->submodules->{'core.string'}->requires_exports = array_reverse($reorderedExports->submodules->{'core.string'}->requires_exports);
requireThat(renderCompiler($reorderedExports, $facts) === $files, 'Export order changed compiler artifacts');
requireThat(serialize($metadata) === $originalExportMetadata, 'Export resolution mutated metadata');
// Integer domains are selected from representation facts, independently of source-name aliases.
$integerTypes = registry($metadata, $facts);
$integerPolicy = integerPromotionPolicy($metadata, $integerTypes);
foreach ([['uint8', 'uint8', 'uint8'], ['int8', 'int16', 'int64'], ['uint8', 'uint16', 'uint64'],
    ['int64', 'uint8', 'int64'], ['uint32', 'int8', 'int64'], ['int64', 'uint64', null],
    ['uint64', 'int8', null]] as [$left, $right, $execution]) {
    requireThat(integerExecution($integerTypes[$left], $integerTypes[$right], $integerPolicy) === $execution, 'Incorrect integer domain selection');
}
$rawMetadata = unserialize(serialize($metadata));
$limitedGroup = unserialize(serialize($metadata));
$limitedGroup->compiler->integer_operators->arithmetic = ['subtract'];
$limitedGroup->compiler->integer_operators->comparisons = ['equal'];
$limitedGroup->compiler->mixed_numeric_operators->arithmetic = [];
$limitedGroup->compiler->mixed_numeric_operators->comparisons = [];
$limitedGroup->compiler->mixed_numeric_operators->compound_operators = [];
$limitedFiles = renderCompiler($limitedGroup, $facts);
requireThat(str_contains($limitedFiles['types/registry.php'], 'binary_operator::subtract')
    && !str_contains($limitedFiles['types/registry.php'], 'binary_operator::add'), 'Family promotion retained a removed arithmetic operator');
requireThat(!str_contains($limitedFiles['types/carriers.php'], 'value_conversion::numeric_floating')
    && str_contains($limitedFiles['types/carriers.php'], 'new prepared_peer_equality($comparator, null)'),
    'Removing scalar promotion must preserve only mixed strict peer equality');
// Word lowering is wider than the common source-level Integer promise.
$baselineRegistry = $files['types/registry.php'];
$integerRegistry = $limitedFiles['types/registry.php'];
requireThat(str_contains($integerRegistry, 'binary_operator::subtract => integer_strategy::arithmetic')
    && str_contains($integerRegistry, '=> integer_strategy::bitwise')
    && str_contains($integerRegistry, '=> integer_strategy::shift')
    && !str_contains($integerRegistry, '=> integer_strategy::quotient')
    && str_contains($files['types/registry.php'], 'binary_operator::divide, binary_operator::remainder => integer_strategy::quotient'),
    'Integer promise and concrete word strategies did not follow reduced operator families');
foreach (['int64', 'uint8'] as $identity) {
    $generated = $limitedFiles['types/' . $identity . '.php'];
    $strategy = $identity === 'int64' ? 'integer_word' : 'native_word';
    requireThat(!str_contains($generated, 'binary_operator::add')
        && !str_contains($generated, 'binary_operator::less')
        && preg_match("/binary_operator::subtract(?:, binary_operator::[a-z_]+)* => numeric_execution::$strategy\b/", $generated) === 1,
        'Integer group removal ignored');
}
foreach (['duplicate_owner', 'unknown_operator', 'bad_policy', 'bad_binding'] as $change) {
    $invalidGroup = unserialize(serialize($rawMetadata));
    match ($change) {
        'duplicate_owner' => $invalidGroup->compiler->arithmetic->uint8 = (object)[],
        'unknown_operator' => $invalidGroup->compiler->integer_operators->arithmetic[] = 'power',
        'bad_policy' => $invalidGroup->promotion_policies->integer_domain_maximum->different_unsigned = 'int64',
        'bad_binding' => $invalidGroup->compiler->integer_operators->bindings->uint8->divide = 'missing',
    };
    try {
        renderCompiler($invalidGroup, $facts);
        throw new \LogicException('Invalid integer group accepted: ' . $change);
    } catch (\RuntimeException $expected) {
    }
}
// Compound admission is independent of binary admission and checked conversion availability.
$disabledCompounds = unserialize(serialize($rawMetadata));
$disabledCompounds->compiler->integer_operators->compounds->types = [];
$disabledCompounds->compiler->power->compound = false;
$disabledFiles = renderCompiler($disabledCompounds, $facts);
$disabledCode = $disabledFiles['types/uint8.php'];
requireThat(!str_contains(strstr(strstr($disabledCode, 'public function supports_compound'), 'public function binary_result', true), 'binary_operator::add')
    && str_contains($disabledCode, 'binary_operator::add'), 'Compound removal changed binary admission');
foreach (['policy', 'permission'] as $change) {
    $invalid = unserialize(serialize($rawMetadata));
    if ($change === 'policy') $invalid->compiler->integer_operators->compounds->write_back = 'unchecked';
    else $invalid->compiler->conversion_families->{'integer:integer'}->contexts = ['explicit_cast', 'typed_destination'];
    try {
        renderCompiler($invalid, $facts);
        throw new \LogicException('Invalid compound write-back accepted');
    } catch (\RuntimeException $expected) {
    }
}
// Family permissions affect every active representation; removing a rule cannot leave pair-specific remnants.
$familySubset = unserialize(serialize($rawMetadata));
unset($familySubset->compiler->conversion_families->{'boolean:integer'});
$familyCode = renderCompiler($familySubset, $facts);
foreach (['int64', 'uint8'] as $identity) requireThat(!str_contains($familyCode['types/' . $identity . '.php'], '$value->value_type() === type_bool::instance()'), 'Removed family retained a conversion');
foreach (['unknown', 'algorithm', 'implicit', 'duplicate_owner', 'binding'] as $change) {
    $invalid = unserialize(serialize($rawMetadata));
    match ($change) {
        'unknown' => $invalid->compiler->conversion_families->{'imaginary:integer'} = (object)['operation' => 'boolean_integer', 'contexts' => []],
        'algorithm' => $invalid->compiler->conversion_families->{'floating:integer'}->operation = 'integer_widen',
        'implicit' => $invalid->compiler->conversion_families->{'boolean:integer'}->contexts = ['assignment'],
        'duplicate_owner' => $invalid->compiler->conversions = [],
        'binding' => $invalid->compiler->value_types->uint8->conversion_binding = 'missing',
    };
    try {
        renderCompiler($invalid, $facts);
        throw new \LogicException('Invalid family conversion metadata accepted: ' . $change);
    } catch (\RuntimeException $expected) {
    }
}
// Mixed operators expand from active families, with independently removable compound permission.
$definitions = compilerTypePlan(compilerProviderMetadata($rawMetadata), $facts, $integerTypes);
$asymmetric = clone $limitedGroup;
$asymmetric->compiler = compilerFamilyPlan($limitedGroup, $definitions, $integerTypes);
unset($asymmetric->compiler->three_way);
foreach ($asymmetric->compiler->promotions as $row) {
    $removed = $row->left === 'int64' && $row->right === 'uint8' ? ['compare', 'subtract', 'equal'] : ['compare'];
    $row->operators = array_values(array_diff($row->operators, $removed));
    $row->compound_operators = array_values(array_diff($row->compound_operators ?? [], $removed));
}
$asymmetricFiles = renderCompiler($asymmetric, $facts);
// A conversion permission can disappear in only one direction. Promotions use their own proof.
$oneWay = clone $limitedGroup;
$oneWay->compiler = compilerFamilyPlan($limitedGroup, $definitions, $integerTypes);
unset($oneWay->compiler->three_way);
foreach ($oneWay->compiler->promotions as $row) {
    $row->operators = array_values(array_diff($row->operators, ['compare']));
    if ($row->left === 'int64' && $row->right === 'uint8') $row->compound_operators = [];
}
conversion_row($oneWay, 'int64', 'uint8')->contexts = ['typed_destination', 'compound_write_back'];
conversion_row($oneWay, 'uint8', 'int64')->contexts = ['explicit_cast', 'compound_write_back'];
$oneWayRegistry = renderCompiler($oneWay, $facts)['types/registry.php'];
requireThat(str_contains($oneWayRegistry, 'conversion_context::explicit_cast => $to_binder ? null : value_conversion::integer_widen')
    && str_contains($oneWayRegistry, 'conversion_context::typed_destination => $to_binder ? value_conversion::integer_checked : null'),
    'Integer cast permissions must be independent in each direction');
// A missing write-back for one operator cannot take unrelated compound operators with it.
$splitWrites = clone $rawMetadata;
$splitWrites->compiler = compilerFamilyPlan($rawMetadata, $definitions, $integerTypes);
unset($splitWrites->compiler->three_way);
foreach ($splitWrites->compiler->promotions as $row) {
    $row->operators = array_values(array_diff($row->operators, ['compare']));
    if ($row->left === 'uint8' && $row->right === 'int64') {
        $row->compound_operators = array_values(array_diff($row->compound_operators ?? [], ['add']));
    }
}
$splitRegistry = renderCompiler($splitWrites, $facts)['types/registry.php'];
// Exact fallback rows live beside the common family resolver, including those used by peers.
$promotionBody = static function (array $files): string {
    $source = $files['types/registry.php'];
    $start = strpos($source, 'private static function numeric_promotion_execution');
    $end = strpos($source, 'public static function numeric_promotion(', $start);
    return substr($source, $start, strpos($source, "\n\t}", $end) - $start);
};
$partial = $promotionBody($asymmetricFiles);
foreach (['subtract', 'equal'] as $op) {
    $pattern = '/if \(!\$compound && match [^\n]*binary_operator::' . $op . '\\b[^\n]*\n\s*&& \$left === type_(\w+)::instance\(\) && \$right === type_(\w+)::instance/';
    requireThat(preg_match_all($pattern, $partial, $pairs) === 1 && $pairs[1] === ['uint8'] && $pairs[2] === ['int64'],
        "Incomplete promotion changed direction for $op");
}
requireThat(str_contains($asymmetricFiles['types/carriers.php'], 'type_registry::numeric_promotion(')
    && !str_contains($asymmetricFiles['types/carriers.php'], 'if ($left === type_'), 'Peers must use the same partial rules');
$expanded = compilerMixedNumericOperations(clone $rawMetadata->compiler, $definitions);
requireThat(count(array_filter($expanded->promotions, static fn($row) => $row->operators !== ['true_divide'])) === 8, 'Expected both integer representations in mixed groups');
$subset = unserialize(serialize($rawMetadata));
unset($subset->compiler->division->float64->floor_remainder);
$subset->compiler->mixed_numeric_operators->arithmetic = [];
$subset->compiler->mixed_numeric_operators->compound_operators = [];
$rows = array_filter(compilerMixedNumericOperations($subset->compiler, $definitions)->promotions,
    static fn($row) => $row->operators !== ['true_divide']);
requireThat(count($rows) === 4, 'Arithmetic removal changed mixed comparisons');
foreach ($rows as $row) requireThat($row->result === 'bool_t' && !isset($row->compound_operators), 'Comparison admitted arithmetic writes');
foreach (['duplicate', 'arithmetic', 'comparison', 'compound', 'policy', 'conversion'] as $change) {
    $bad = unserialize(serialize($rawMetadata));
    match ($change) {
        'duplicate' => $bad->compiler->promotions = [],
        'arithmetic' => $bad->compiler->mixed_numeric_operators->arithmetic[] = 'bit_and',
        'comparison' => $bad->compiler->mixed_numeric_operators->comparisons[] = 'add',
        'compound' => $bad->compiler->mixed_numeric_operators->compound_operators[] = 'bit_and',
        'policy' => $bad->compiler->mixed_numeric_operators->promotion = 'integer_operand',
        'conversion' => $bad->compiler->conversion_families->{'integer:floating'}->operation = 'integer_widen',
    };
    try {
        renderCompiler($bad, $facts);
        throw new \LogicException('Invalid mixed numeric family admitted: ' . $change);
    } catch (\RuntimeException $expected) {
    }
}
// Alternative division operations can be removed without altering the default bindings.
$withoutDivision = unserialize(serialize($rawMetadata));
unset($withoutDivision->compiler->division);
$defaultMath = renderCompiler($withoutDivision, $facts);
requireThat(str_contains($defaultMath['types/int64.php'], 'scpp::int64_divide(')
    && str_contains($defaultMath['types/float64.php'], 'scpp::float64_divide(')
    && !str_contains($defaultMath['types/int64.php'], 'binary_operator::floor_divide')
    && !str_contains($defaultMath['types/float64.php'], 'binary_operator::true_divide'),
    'Removing the division exception changed default math or retained its bindings');
// Equal signatures do not make floor and truncating remainder interchangeable.
foreach (['floor', 'default'] as $operation) {
    $swapped = unserialize(serialize($rawMetadata));
    if ($operation === 'floor') $swapped->compiler->division->int64->floor_remainder = 'int64_remainder';
    else $swapped->compiler->integer_operators->bindings->int64->remainder = 'int64_floor_remainder';
    try {
        renderCompiler($swapped, $facts);
        throw new \LogicException('Swapped remainder binding accepted: ' . $operation);
    } catch (\RuntimeException $error) {
        requireThat(str_contains($error->getMessage(), 'strategy'), 'Expected remainder strategy mismatch');
    }
}
// A unary operator must consult its own runtime provider even when its sibling is absent.
foreach (['positive' => 'bit_not', 'bit_not' => 'positive'] as $active => $inactive) {
    $single = unserialize(serialize($rawMetadata));
    $single->compiler->integer_operators->unary = [$active];
    $single->operations->$inactive->promotion = 'integer_domain_maximum';
    $registry = renderCompiler($single, $facts)['types/registry.php'];
    requireThat(str_contains($registry, "INTEGER_UNARY = [unary_operator::$active]"), "Missing isolated $active guarantee");
    $single->operations->$active->promotion = 'integer_domain_maximum';
    try {
        renderCompiler($single, $facts);
        throw new \LogicException("Accepted invalid $active provider");
    } catch (\RuntimeException $error) {
        requireThat(str_contains($error->getMessage(), 'Integer unary'), "Unexpected $active provider diagnostic");
    }
}
// Integer single-operand capabilities share one family owner and remain independently removable.
$subset = unserialize(serialize($rawMetadata));
$subset->compiler->integer_operators->unary = [];
$subset->compiler->integer_operators->updates = [];
$generated = renderCompiler($subset, $facts);
foreach (['int64', 'uint8'] as $name) {
    requireThat(!str_contains($generated['types/' . $name . '.php'], 'public function unary_result')
        && !str_contains($generated['types/' . $name . '.php'], 'public function supports_update')
        && str_contains($generated['types/' . $name . '.php'], 'public function supports_scalar_condition'), 'Integer capability removal ignored');
}
foreach (['unary', 'updates', 'condition', 'duplicate', 'runtime'] as $change) {
    $bad = unserialize(serialize($rawMetadata));
    match ($change) {
        'unary' => $bad->compiler->integer_operators->unary[] = 'invert',
        'updates' => $bad->compiler->integer_operators->updates[] = 'double',
        'condition' => $bad->compiler->integer_operators->condition = 'identity',
        'duplicate' => $bad->compiler->conditions->uint8 = 'nonzero_integer',
        'runtime' => $bad->operations->negate->promotion = 'integer_domain_maximum',
    };
    try {
        renderCompiler($bad, $facts);
        throw new \LogicException('Invalid integer single-operand family admitted');
    } catch (\RuntimeException $expected) {
    }
}
// Shift counts have their own domain; they never use arithmetic promotion to the left type.
$subset = unserialize(serialize($rawMetadata));
$subset->compiler->integer_operators->bitwise = [];
$subset->compiler->integer_operators->shifts->operators = [];
$generated = renderCompiler($subset, $facts);
foreach (['int64', 'uint8'] as $name) {
    requireThat(!str_contains($generated['types/' . $name . '.php'], 'binary_operator::shift_left')
        && !str_contains($generated['types/' . $name . '.php'], 'binary_operator::bit_and'), 'Removed group remained');
}
foreach (['count', 'operator', 'binding', 'safety'] as $change) {
    $bad = unserialize(serialize($rawMetadata));
    match ($change) {
        'count' => $bad->compiler->integer_operators->shifts->count_type = 'uint8',
        'operator' => $bad->compiler->integer_operators->bitwise[] = 'divide',
        'binding' => $bad->compiler->runtime_bindings->uint8_shift_left->count = 'uint8',
        'safety' => $bad->compiler->lowering_strategies->checked_shift->reorderable = true,
    };
    try {
        renderCompiler($bad, $facts);
        throw new \LogicException('Invalid bitwise/shift metadata accepted');
    } catch (\RuntimeException $expected) {
    }
}
// Expansion owns a private copy; repeated generation must not consume the caller's family policies.
$originalMetadata = serialize($metadata);
$registry = registry($metadata, $facts);
$definitions = compilerTypePlan(compilerProviderMetadata($metadata), $facts, $registry);
$familyPlan = compilerFamilyPlan($metadata, $definitions, $registry);
requireThat(serialize($metadata) === $originalMetadata, 'Family planning mutated input metadata');
requireThat(serialize(compilerFamilyPlan($metadata, $definitions, $registry)) === serialize($familyPlan), 'Family planning is not repeatable');

// Test grouped metadata expansion separately, then exercise the existing normalized handler validators.
$registry = registry($metadata, $facts);
$definitions = compilerTypePlan(compilerProviderMetadata($metadata), $facts, $registry);
$normalized = compilerConversionFamilies(unserialize(serialize($metadata->compiler)), $definitions, $registry);
$normalized = compilerMixedNumericOperations($normalized, $definitions);
$requirements = array_map(static fn($row) => ['promotion' => $row, 'policy' => 'family'], $normalized->promotions);
$normalized = compilerIntegerOperations($metadata, $normalized, $definitions, $registry, $requirements);
compilerPromotionPermissions($normalized, $requirements);
$metadata->compiler = $normalized;
requireThat(renderCompiler($metadata, $facts) === $files, 'Integer group expansion changed normalized emission');
$metadata->compiler->promotions = array_values(array_filter($metadata->compiler->promotions,
    static fn($row) => $row->left === 'float64' || $row->right === 'float64'));
$files = renderCompiler($metadata, $facts);
requireThat(!isset($files['cpp/native_values.php']), 'Retired emitter trait still generated');
requireThat(str_contains($files['types/string.php'], 'String_Literals::decode'), 'Missing generated string preparation');
requireThat(str_contains($files['types/string.php'], 'scpp/string/type.hpp'), 'Missing generated string storage header');
$badString = unserialize(serialize($metadata));
$badString->string->count_type = 'int32';
try {
    renderCompiler($badString, $facts);
    throw new \LogicException('Unsupported string count accepted');
} catch (\RuntimeException $error) {
    requireThat(str_contains($error->getMessage(), 'count_type'), 'Unexpected string rejection');
}
requireThat(str_contains($files['types/int64.php'], "return 'scpp::int64'"), 'Missing metadata-derived representation');
$bad = clone $metadata;
$bad->types = clone $metadata->types;
unset($bad->types->int64);
try {
    renderCompiler($bad, $facts);
    throw new \LogicException('Missing int64 was accepted');
} catch (\RuntimeException $error) {
    requireThat(str_contains($error->getMessage(), 'Unknown type export: int64'), $error->getMessage());
}
requireThat(decimalPowerOfTwo(7) === '128' && decimalPredecessor('128') === '127', 'Integer boundary algorithm');
requireThat(decimalPowerOfTwo(63) === '9223372036854775808', 'Exact signed-width magnitude');
foreach ([
    ['inactive', 'default runtime'], ['overflow', 'overflow policy'], ['radix', 'radix'],
    ['suffix', 'suffix'], ['source', 'int64 metadata'], ['alias', 'no source name'],
] as [$change, $message]) {
    $bad = unserialize(serialize($metadata));
    match ($change) {
        'inactive' => $bad->compiler->modules->{'default-runtime'}->always_available = false,
        'overflow' => $bad->compiler->integer_literals->overflow = 'wrap',
        'radix' => $bad->compiler->integer_literals->radix = 16,
        'suffix' => $bad->compiler->integer_literals->cpp_suffix = 'ULL',
        'source' => $bad->source_types->int = 'int32',
        'alias' => $bad->source_types->bool = 'int64',
    };
    try {
        renderCompiler($bad, $facts);
        throw new \LogicException('Unsupported compiler metadata accepted');
    } catch (\RuntimeException $error) {
        requireThat(str_contains($error->getMessage(), $message), $error->getMessage());
    }
}
// Registration uses shared source spellings plus compiler-only aliases, without an independent whitelist.
$reordered = unserialize(serialize($metadata));
$reordered->compiler->modules->{'default-runtime'}->types = array_reverse($reordered->compiler->modules->{'default-runtime'}->types);
requireThat(renderCompiler($reordered, $facts) === $files, 'Module order changed generated output');
$aliasMetadata = unserialize(serialize($metadata));
$aliasMetadata->compiler->value_types->float64->source_names = ['real'];
$aliasMetadata->compiler->value_types->int64->source_names = [];
$aliasPlan = compilerTypePlan(compilerProviderMetadata($aliasMetadata), $facts, registry($aliasMetadata, $facts));
requireThat($aliasPlan['float64']['aliases'] === ['float', 'real'], 'Shared/extra floating aliases ignored');
requireThat($aliasPlan['int64']['aliases'] === ['int'], 'Removed compiler-only integer alias retained');
$aliasFiles = renderCompiler($aliasMetadata, $facts);
requireThat(str_contains($aliasFiles['types/float64.php'], "(\$name === 'real')"), 'Class ignored added alias');
requireThat(str_contains($aliasFiles['types/registry.php'], "'real'"), 'Registry ignored added alias');
foreach (['collision', 'duplicate_member', 'duplicate_owner', 'missing_definition', 'missing_member', 'inactive_definition', 'strategy'] as $change) {
    $bad = unserialize(serialize($metadata));
    switch ($change) {
        case 'collision': $bad->compiler->value_types->float64->source_names[] = 'int'; break;
        case 'duplicate_member': $bad->compiler->modules->{'default-runtime'}->types[] = 'int64'; break;
        case 'duplicate_owner': $bad->compiler->modules->optional = (object)['always_available' => false, 'types' => ['int64']]; break;
        case 'missing_definition': unset($bad->compiler->value_types->uint8); break;
        case 'missing_member':
            $bad->compiler->modules->{'default-runtime'}->types = array_values(array_diff($bad->compiler->modules->{'default-runtime'}->types, ['uint8']));
            break;
        case 'inactive_definition': $bad->compiler->value_types->extra = clone $bad->compiler->value_types->uint8; break;
        case 'strategy':
            $bad->compiler->modules->{'default-runtime'}->types[] = 'extra';
            $bad->compiler->value_types->extra = (object)['class' => 'extra', 'source_names' => ['extra']];
            break;
    }
    try {
        renderCompiler($bad, $facts);
        throw new \LogicException('Invalid registration accepted: ' . $change);
    } catch (\RuntimeException $expected) {
    }
}
// Unsupported metadata is rejected before publication; conversion emission follows the metadata rows.
foreach (['byte_width', 'byte_implicit', 'conversion_kind', 'duplicate_conversion', 'literal', 'inactive_target'] as $change) {
    $bad = unserialize(serialize($metadata));
    match ($change) {
        'byte_width' => $bad->types->uint8->bits = 16,
        'byte_implicit' => conversion_row($bad, 'int64', 'uint8')->contexts = ['assignment'],
        'conversion_kind' => conversion_row($bad, 'bool_t', 'int64')->operation = 'truncate',
        'duplicate_conversion' => $bad->compiler->conversions[] = clone conversion_row($bad, 'bool_t', 'int64'),
        'literal' => $bad->compiler->value_types->bool_t->literals->true = 1,
        'inactive_target' => conversion_row($bad, 'bool_t', 'int64')->to = 'vector',
    };
    try {
        renderCompiler($bad, $facts);
        throw new \LogicException('Invalid scalar metadata accepted: ' . $change);
    } catch (\RuntimeException $expected) {
    }
}
foreach (['overflow' => 'allow', 'underflow' => 'reject', 'rounding' => 'toward_zero', 'radix' => 16] as $field => $value) {
    $bad = unserialize(serialize($metadata));
    $bad->compiler->floating_literals->$field = $value;
    try {
        renderCompiler($bad, $facts);
        throw new \LogicException('Invalid float policy accepted: ' . $field);
    } catch (\RuntimeException $expected) {
    }
}
$bad = unserialize(serialize($metadata));
$bad->scalar_casts = array_values(array_diff($bad->scalar_casts, ['floating_to_integer_truncate_checked']));
try {
    renderCompiler($bad, $facts);
    throw new \LogicException('Compiler float conversion ignored missing runtime policy');
} catch (\RuntimeException $expected) {
    requireThat(str_contains($expected->getMessage(), 'runtime scalar policy'), $expected->getMessage());
}
$without = unserialize(serialize($metadata));
unset($without->compiler->three_way);
$without->compiler->conversions = [];
unset($without->compiler->power);
$without->compiler->promotions = [];
$withoutFiles = renderCompiler($without, $facts);
requireThat(!str_contains($withoutFiles['types/uint8.php'], 'scpp::uint8{'), 'Conversion ignored metadata removal');
requireThat(str_contains($files['types/uint8.php'], 'MAXIMUM /** uint8 */ = 255'), 'Missing generated byte limit');
requireThat(str_contains($files['types/bool.php'], 'value_conversion::integer_boolean'), 'Bool conversion missing');
requireThat(str_contains($files['types/int64.php'], 'value_conversion::boolean_integer'), 'Integer conversion missing');
$work = sys_get_temp_dir() . '/scpp-compiler-generation-' . bin2hex(random_bytes(8));
mkdir($work);
try {
    publish($files, $work, false, ['php', 'json']);
    publish($files, $work, true, ['php', 'json']);
    file_put_contents($work . '/retired.php', '<?php // obsolete');
    file_put_contents($work . '/keep.txt', 'retained');
    try {
        publish($files, $work, true, ['php', 'json']);
        throw new \LogicException('Freshness ignored obsolete PHP');
    } catch (\RuntimeException $error) {
        requireThat(str_contains($error->getMessage(), 'Obsolete generated file'), 'Unexpected freshness rejection');
    }
    publish($files, $work, false, ['php', 'json']);
    requireThat(!file_exists($work . '/retired.php') && file_exists($work . '/keep.txt'), 'Extension-scoped cleanup failed');
    // Exercise freshly generated definitions without depending on compiler build output.
    require $root . '/compiler/types/conversion.php';
    require $root . '/compiler/types/definition.php';
    require $work . '/types/registry.php';
    require_once $root . '/compiler/compiler/dependencies.php';
    require $root . '/compiler/03_parse/structures/abstract.php';
    require $root . '/compiler/03_parse/structures/common.php';
    require $root . '/compiler/03_parse/structures/expressions.php';
    // Execute each generated registry in isolation, using the same operator enum.
    $variants = ['baseline' => $baselineRegistry, 'limited' => $integerRegistry, 'disabled' => $disabledFiles['types/registry.php'],
        'oneWay' => $oneWayRegistry, 'asymmetric' => $asymmetricFiles['types/registry.php'], 'split' => $splitRegistry];
    foreach ($variants as $variant => $registry) {
        $path = "$work/types/$variant.php";
        file_put_contents($path, str_replace('namespace scpp\compiler;',
            "namespace $variant; " . 'use scpp\compiler\binary_operator;', $registry));
        try {
            require $path;
        } finally {
            unlink($path);
        }
    }
    $add = \scpp\compiler\binary_operator::add;
    $subtract = \scpp\compiler\binary_operator::subtract;
    foreach ([[true, true], [true, false], [false, true]] as [$left, $right]) {
        $role = $left && $right ? 'binder' : 'word';
        foreach ([false, true] as $compound) {
            $result = static fn(string $variant, \scpp\compiler\binary_operator $op): ?string =>
                ("$variant\\type_registry")::integer_guarantee($op, $left, $right, $compound);
            requireThat($result('oneWay', $subtract) === ($compound && !$left ? null : $role),
                'A missing word destination write-back changed another direction or ordinary subtraction');
            requireThat($result('asymmetric', $subtract) === ($left ? $role : null)
                && $result('asymmetric', \scpp\compiler\binary_operator::equal) === ($left && !$compound ? 'boolean' : null),
                'A missing reverse promotion changed a different operand pair');
            requireThat($result('split', $add) === ($compound && !$right ? null : $role)
                && $result('split', $subtract) === $role, 'Partial compound write-back leaked across operations');
            foreach ([$add, $subtract, \scpp\compiler\binary_operator::multiply, \scpp\compiler\binary_operator::divide,
                \scpp\compiler\binary_operator::remainder] as $op) {
                requireThat($result('limited', $op) === ($op === $subtract ? $role : null),
                    "Reduced arithmetic changed the wrong permission for $op->name");
                requireThat($result('baseline', $op) === $role && $result('disabled', $op) === ($compound ? null : $role),
                    "Disabling compounds changed the wrong permission for $op->name");
            }
        }
    }
    $type = \scpp\compiler\type_int64::instance();
    requireThat($type instanceof \scpp\compiler\default_reset_type, 'Integer literal provider omitted its default reset grant');
    requireThat(\scpp\compiler\type_registry::resolve('int') === $type && \scpp\compiler\type_registry::resolve('int64') === $type, 'Registration identity differs');
    requireThat(\scpp\compiler\type_registry::resolve('vector') === null, 'Out-of-scope type registered');
    requireThat(\scpp\compiler\type_registry::COLLECTION_ROLES === $rolesV1
        && \scpp\compiler\type_registry::STANDARD_COLLECTIONS === $standardV1, 'Generated collection v1 ABI changed');
    $matches = \scpp\compiler\Collection_Transport::matches(...);
    $byte = \scpp\compiler\type_uint8::instance();
    $text = \scpp\compiler\type_string::instance();
    requireThat(\scpp\compiler\type_registry::COLLECTION_TRANSPORT === $reducedTransport,
        'Generated collection transport differs from the active provider selection');
    requireThat($matches('snapshot', 'positions', $byte) && !$matches('callback', 'writable_positions', $byte)
        && $matches('callback', 'readonly_positions', $byte) && $matches('callback', 'writable_positions', $type)
        && $matches('callback', 'entries', $type, $text) && !$matches('callback', 'entries', $text, $type)
        && !$matches('callback', 'entries', $type) && !$matches('reset', 'weak_value_keys', $type),
        'Generated lookup confused transport permission, argument order or arity');
    requireThat($type::MINIMUM === PHP_INT_MIN && $type::MAXIMUM === PHP_INT_MAX, 'Generated bounds differ');
    requireThat($type->cpp_type() === 'scpp::int64', 'Wrong native type');
    requireThat($type->integer_is_signed() && !\scpp\compiler\type_uint8::instance()->integer_is_signed(), 'Wrong generated integer signedness');
    requireThat($type->accepts_name('int') && $type->accepts_name('int64'), 'Missing canonical source aliases');
    foreach ([0, 8, PHP_INT_MAX, PHP_INT_MIN] as $value) {
        $expected = $value === PHP_INT_MIN ? '(-9223372036854775807LL - 1LL)' : $value . 'LL';
        $literal = new \scpp\compiler\ast_integer_expression(0, 1);
        $literal->settle_integer($value);
        requireThat($type->lower_cpp_literal($literal) === $expected, 'Incorrect literal lowering');
    }
} finally {
    foreach ([...array_keys($files), 'retired.php', 'keep.txt'] as $path) {
        if (file_exists($work . '/' . $path)) unlink($work . '/' . $path);
    }
    rmdir($work . '/types');
    rmdir($work . '/bindings');
    rmdir($work);
}
echo "Generated native lowering, metadata admission, freshness and cleanup passed\n";

// Condition admission follows metadata independently of value conversions.
foreach (['int64', 'uint8', 'float64', 'bool', 'string'] as $type) {
    requireThat(str_contains($files['types/' . $type . '.php'], 'public function supports_scalar_condition'), 'Missing generated condition handler');
}
foreach (['null'] as $type) {
    requireThat(!str_contains($files['types/' . $type . '.php'], 'public function supports_scalar_condition'), 'Deferred condition was generated');
}
$without = unserialize(serialize($metadata));
unset($without->compiler->conditions->string);
requireThat(!str_contains(renderCompiler($without, $facts)['types/string.php'], 'public function supports_scalar_condition'), 'Removed condition admission still generated');
$bad = unserialize(serialize($metadata));
$bad->compiler->conditions->string = 'native_bool_cast';
try {
    renderCompiler($bad, $facts);
    throw new \LogicException('Unspecified string truthiness accepted');
} catch (\RuntimeException $error) {
    requireThat(str_contains($error->getMessage(), 'condition policy'), 'Unexpected condition diagnostic');
}

// Condition generation consumes the resolved storage binding and category, not a second identity table.
$bound = unserialize(serialize($metadata));
// The runtime declaration owns spelling; the scoped export keeps its canonical name.
$bound->submodules->{'core.string'}->header = 'scpp/test_condition_string.hpp';
$boundCode = renderCompiler($bound, $facts)['types/string.php'];
requireThat(str_contains($boundCode, 'const scpp::string& condition_value'), 'Condition storage spelling ignored');
requireThat(str_contains($boundCode, '$value->settle_byte_truth($this);'), 'String condition does not prepare its transport');
$start = strpos($boundCode, 'function condition_headers');
requireThat(str_contains(substr($boundCode, $start, strpos($boundCode, "\n\t}", $start) - $start), 'scpp/test_condition_string.hpp'), 'Condition header ignored');
$conditionDefinitions = compilerTypePlan(compilerProviderMetadata($metadata), $facts, registry($metadata, $facts));
$acceptedConditions = ['uint8' => 'nonzero_integer', 'int64' => 'nonzero_integer', 'float64' => 'nonzero_float', 'bool_t' => 'identity', 'string' => 'nonempty_except_zero'];
foreach (array_keys($conditionDefinitions) as $identity) {
    foreach (array_values($acceptedConditions) as $strategy) {
        $candidate = unserialize(serialize($metadata->compiler));
        $candidate->conditions = (object)[$identity => $strategy];
        $accepted = true;
        try {
            compilerConditionPlan($candidate, $conditionDefinitions);
        } catch (\RuntimeException $expected) {
            $accepted = false;
        }
        requireThat($accepted === (($acceptedConditions[$identity] ?? null) === $strategy), 'Condition admission changed');
    }
}
$renamed = $conditionDefinitions;
$renamed['other_integer'] = $renamed['int64'];
$renamedCompiler = (object)['conditions' => (object)['other_integer' => 'nonzero_integer']];
requireThat(isset(compilerConditionPlan($renamedCompiler, $renamed)['other_integer']), 'Condition strategy still depends on identity spelling');

// The normalized comparison plan retains validated metadata and resolves operator spellings only once.
$comparisonDefinitions = compilerTypePlan(compilerProviderMetadata($metadata), $facts, registry($metadata, $facts));
$comparisonPlan = compilerComparisonPlan(compilerProviderMetadata($metadata)->compiler, $comparisonDefinitions, names($metadata->string->operations));
foreach (object($metadata->compiler->comparisons) as $identity => $row) {
    $normalized = $comparisonPlan[$identity];
    foreach (['operand', 'result', 'lowering'] as $field) {
        requireThat($normalized[$field] === at($row, $field), 'Comparison field not retained: ' . $field);
    }
    requireThat(array_keys($normalized['operators']) === names($row->operators), 'Comparison operators changed');
}
$oneComparison = unserialize(serialize($metadata));
$oneComparison->compiler->comparisons->int64->operators = ['equal'];
$onePlan = compilerComparisonPlan(compilerProviderMetadata($oneComparison)->compiler, $comparisonDefinitions, names($metadata->string->operations));
requireThat($onePlan['int64']['operators'] === ['equal' => '=='], 'Comparison operator removal ignored');
$badComparison = unserialize(serialize($metadata));
$badComparison->compiler->comparisons->int64->operators[] = 'equal';
try {
    compilerComparisonPlan(compilerProviderMetadata($badComparison)->compiler, $comparisonDefinitions, names($metadata->string->operations));
    throw new \LogicException('Duplicate comparison operator accepted');
} catch (\RuntimeException $expected) {
    requireThat(str_contains($expected->getMessage(), 'Duplicate comparison'), 'Comparison diagnostic changed');
}

// Operator capability is generated, rather than inferred from native representation or conversion support.
$without = unserialize(serialize($metadata));
unset($without->compiler->comparisons->int64);
requireThat(!direct_result(renderCompiler($without, $facts)['types/int64.php'], 'equal', 'bool'), 'Removed comparisons still generated');
$without->compiler->comparisons->float64->operators = ['equal'];
unset($without->compiler->three_way);
$without->compiler->promotions = [];
$limited = renderCompiler($without, $facts)['types/float64.php'];
requireThat(str_contains($limited, 'binary_operator::equal') && !str_contains($limited, 'binary_operator::less'), 'Removed operator still generated');
foreach (['type', 'operator', 'operand', 'result', 'lowering', 'ordering'] as $change) {
    $bad = unserialize(serialize($metadata));
    match ($change) {
        'type' => $bad->compiler->comparisons->string = clone $bad->compiler->comparisons->int64,
        'operator' => $bad->compiler->comparisons->int64->operators[] = 'spaceship',
        'operand' => $bad->compiler->comparisons->int64->operand = 'numeric',
        'result' => $bad->compiler->comparisons->int64->result = 'int64',
        'lowering' => $bad->compiler->comparisons->int64->lowering = 'coerce',
        'ordering' => $bad->compiler->comparisons->uint8->operators[] = 'less',
    };
    try {
        renderCompiler($bad, $facts);
        throw new \LogicException('Unsupported comparison metadata accepted: ' . $change);
    } catch (\RuntimeException $error) {
        requireThat($error->getMessage() !== '', 'Missing comparison diagnostic');
    }
}
requireThat(direct_result($files['types/int64.php'], 'equal', 'bool'), 'Wrong generated result identity');

// Arithmetic capabilities disappear with their metadata rows, including required public headers.
$without = unserialize(serialize($metadata));
unset($without->compiler->arithmetic->int64);
$limited = renderCompiler($without, $facts)['types/int64.php'];
requireThat(!direct_result($limited, 'add', 'int64') && !str_contains($limited, 'scpp::int64_divide('), 'Removed arithmetic still generated');
$without = unserialize(serialize($metadata));
unset($without->compiler->arithmetic->int64->operators->divide);
$limited = renderCompiler($without, $facts)['types/int64.php'];
requireThat(!direct_result($limited, 'divide', 'int64') && str_contains($limited, 'binary_operator::remainder'), 'Removed division still generated');
foreach (['type', 'operator', 'overflow', 'lowering', 'result'] as $change) {
    $bad = unserialize(serialize($metadata));
    match ($change) {
        'type' => $bad->compiler->arithmetic->float64 = clone $bad->compiler->arithmetic->int64,
        'operator' => $bad->compiler->arithmetic->int64->operators->power = 'native',
        'overflow' => $bad->compiler->arithmetic->int64->overflow = 'wrapping',
        'lowering' => $bad->compiler->arithmetic->int64->operators->divide = 'native',
        'result' => $bad->compiler->arithmetic->int64->result = 'float64',
    };
    try {
        renderCompiler($bad, $facts);
        throw new \LogicException('Unsupported arithmetic metadata accepted: ' . $change);
    } catch (\RuntimeException $error) {
        requireThat($error->getMessage() !== '', 'Missing arithmetic diagnostic');
    }
}
requireThat(direct_result($files['types/int64.php'], 'add', 'int64'), 'Arithmetic result identity');

// Entry binding owns only the ABI symbol/header, with a bounded native result contract.
$boundEntry = unserialize(serialize($metadata));
$boundEntry->compiler->runtime_bindings->entry_exit_checked->symbol = 'scpp::test_entry';
$boundEntry->compiler->runtime_bindings->entry_exit_checked->header = 'scpp/test_entry.hpp';
$entryCode = renderCompiler($boundEntry, $facts)['bindings/entry.php'];
requireThat(str_contains($entryCode, 'scpp::test_entry') && str_contains($entryCode, 'scpp/test_entry.hpp'), 'Entry binding ignored');
foreach (['missing', 'operand', 'result', 'symbol', 'header'] as $change) {
    $bad = unserialize(serialize($metadata));
    match ($change) {
        'missing' => $bad->compiler->entry->checked_binding = 'missing',
        'operand' => $bad->compiler->runtime_bindings->entry_exit_checked->operand = 'float64',
        'result' => $bad->compiler->runtime_bindings->entry_exit_checked->result = 'int64',
        'symbol' => $bad->compiler->runtime_bindings->entry_exit_checked->symbol = 'bad()',
        'header' => $bad->compiler->runtime_bindings->entry_exit_checked->header = '../private.hpp',
    };
    try {
        renderCompiler($bad, $facts);
        throw new \LogicException('Invalid entry binding accepted');
    } catch (\RuntimeException $expected) {
    }
}
// Family registration owns direct AST dispatch and canonical accessors; keyword owners share one AST family.
$literalDefinitions = compilerTypePlan(compilerProviderMetadata($metadata), $facts, registry($metadata, $facts));
$familyPlan = compilerLiteralFamilies($literalDefinitions);
requireThat(str_contains($familyPlan['cases'], 'ast_string_expression => self::string()'), 'String family dispatch missing');
$renamedDefinitions = $literalDefinitions;
$renamedDefinitions['float64']['class'] = 'test_floating';
requireThat(str_contains(compilerLiteralFamilies($renamedDefinitions)['accessors'], 'floating(): type_test_floating'), 'Family accessor ignored registered class');
foreach (['missing', 'unknown', 'incompatible', 'unregistered_keywords', 'duplicate_family', 'duplicate_word'] as $change) {
    $bad = unserialize(serialize($metadata));
    try {
        switch ($change) {
            case 'missing': $bad->compiler->value_types->int64->literal_family = null; break;
            case 'unknown': $bad->compiler->value_types->uint8->literal_family = 'hex'; break;
            case 'incompatible': $bad->compiler->value_types->uint8->literal_family = 'keyword'; break;
            case 'unregistered_keywords': $bad->compiler->value_types->bool_t->literal_family = null; break;
            case 'duplicate_family':
                $duplicate = $literalDefinitions;
                $duplicate['extra'] = $duplicate['int64'];
                compilerLiteralFamilies($duplicate);
                throw new \LogicException('Duplicate family accepted');
            case 'duplicate_word':
                $duplicate = $literalDefinitions;
                $duplicate['bool_t']['literals']['null'] = null;
                compilerLiteralFamilies($duplicate);
                throw new \LogicException('Duplicate keyword spelling accepted');
        }
        renderCompiler($bad, $facts);
        throw new \LogicException('Invalid literal family accepted: ' . $change);
    } catch (\RuntimeException $expected) {
    }
}
// Ordinary reads require a checked value copy even when a nonthrowing lookup is available.
$readProvider = (object)['indexed_read' => (object)['member' => 'fetch', 'protocol' => 'checked_key']];
$read = ['name' => 'fetch', 'arguments' => ['const string&'], 'result' => 'int64', 'mutates' => false, 'missing' => 'throw_out_of_range'];
$lookup = array_replace($read, ['name' => 'lookup_entry', 'missing' => 'empty_nullable']);
[$member, $binding] = compilerIndexedRead($readProvider, [$lookup, $read], 'string', 'int64');
requireThat($member === 'fetch' && str_contains($binding, "'.fetch('"), 'Indexed read ignored its declared member');
$readProvider->indexed_read->member = 'lookup_entry';
try {
    compilerIndexedRead($readProvider, [$lookup, $read], 'string', 'int64');
    throw new \LogicException('Accepted a nonthrowing lookup as an ordinary read');
} catch (\RuntimeException $error) {
    requireThat(str_contains($error->getMessage(), 'Invalid indexed read signature'), 'Unexpected read validation error');
}
// Indexed writes follow the provider member, even when a different mutable overload exists.
$storeProvider = (object)['indexed_store' => (object)['member' => 'put', 'missing' => 'insert']];
$store = ['name' => 'put', 'arguments' => ['string', 'int64'], 'result' => 'void', 'mutates' => true];
$otherStore = array_replace($store, ['name' => 'set']);
$binding = compilerIndexedStore($storeProvider, [$otherStore, $store], 'string', 'int64');
requireThat(str_contains($binding, "'.put('"), 'Indexed store ignored its declared member');
foreach ([['mutates' => false], ['result' => 'int64'], ['arguments' => ['int64', 'string']]] as $invalid) {
    try {
        compilerIndexedStore($storeProvider, [$otherStore, array_replace($store, $invalid)], 'string', 'int64');
        throw new \LogicException('Accepted incompatible indexed store');
    } catch (\RuntimeException $error) {
        requireThat(str_contains($error->getMessage(), 'indexed store'), 'Unexpected store validation error');
    }
}
// A partial component proof must never enable collection copy elision.
$copyProvider = clone concreteRecipe('collections/hash');
unset($copyProvider->private_copy_allocation_only);
requireThat(compilerPrivateCopyEffect($copyProvider, []) === '', 'Missing copy grant emitted a proof');
foreach (['k', 'v'] as $onlyComponent) {
    $copyProvider->private_copy_allocation_only = [$onlyComponent];
    try {
        compilerPrivateCopyEffect($copyProvider, []);
        throw new \LogicException('Accepted an incomplete copy-effect proof');
    } catch (\RuntimeException $error) {
        requireThat(str_contains($error->getMessage(), 'all concrete type parameters'), 'Unexpected copy-effect validation error');
    }
}
// Declaration flags drive queries; omission and nonboolean policy cannot silently enable a declaration.
$policy = unserialize(serialize($metadata));
$policy->compiler->value_types->int64->declarations->inferred_local = false;
$policy->compiler->value_types->int64->declarations->global_storage = false;
$policy->compiler->value_types->int64->declarations->instance_field = false;
$policyCode = renderCompiler($policy, $facts)['types/int64.php'];
foreach (['inferred_local', 'global_storage', 'instance_field'] as $capability) {
    requireThat(str_contains($policyCode, "function supports_$capability(): bool\n\t{\n\t\treturn false;"), 'Declaration metadata ignored');
    foreach (['missing', 'invalid'] as $change) {
        $bad = unserialize(serialize($metadata));
        if ($change === 'missing') unset($bad->compiler->value_types->int64->declarations->$capability);
        else $bad->compiler->value_types->int64->declarations->$capability = 'yes';
        try {
            renderCompiler($bad, $facts);
            throw new \LogicException('Invalid declaration policy accepted');
        } catch (\RuntimeException $expected) {
        }
    }
}
$payloadPolicy = unserialize(serialize($metadata));
unset($payloadPolicy->compiler->value_types->int64->declarations->enum_payload);
$payloadPolicy->compiler->value_types->null_t->declarations->enum_payload = true;
$payloadFiles = renderCompiler($payloadPolicy, $facts);
requireThat(!str_contains($payloadFiles['types/int64.php'], 'supports_enum_payload'), 'Omitted enum payload grant retained an override');
requireThat(str_contains($payloadFiles['types/null.php'], "function supports_enum_payload(): bool\n\t{\n\t\treturn true;"),
    'Enum payload grant did not reach the generated type');
$payloadPolicy->compiler->value_types->null_t->declarations->enum_payload = null;
try {
    renderCompiler($payloadPolicy, $facts);
    throw new \LogicException('Invalid enum payload grant accepted');
} catch (\RuntimeException $error) {
    requireThat(str_contains($error->getMessage(), 'Expected metadata boolean'), 'Unexpected enum payload grant validation error');
}
// The published text cast rule owns the parser binding and source admission.
$textInputs = unserialize(serialize($metadata));
$textInputs->compiler->runtime_bindings->php_decimal_int64->symbol = 'scpp::php::test_text_parser';
$textInputs->compiler->from_string->int64->contexts = ['explicit_cast'];
$textInput = renderCompiler($textInputs, $facts)['types/int64.php'];
requireThat(str_contains($textInput, 'scpp::php::test_text_parser')
    && str_contains($textInput, '[flavor::php]')
    && !str_contains($textInput, 'conversion_context::written_declaration'), 'Text parser rule did not reach the generated type');
unset($textInputs->compiler->from_string->int64);
requireThat(!str_contains(renderCompiler($textInputs, $facts)['types/int64.php'], 'function from_string_policy'), 'Omitted text parser grant retained an override');

// Output admission and bindings are generated; no implicit to-string conversion is granted.
$noOutput = unserialize(serialize($metadata));
$noOutput->compiler->output = (object)[];
$noOutputFiles = renderCompiler($noOutput, $facts);
requireThat(!str_contains($noOutputFiles['types/int64.php'], 'function text_output'), 'Removed output transport retained');
$boundOutput = unserialize(serialize($metadata));
$boundOutput->compiler->runtime_bindings->echo_int->symbol = 'scpp::test_echo';
$boundOutput->compiler->runtime_bindings->echo_string->symbol = 'scpp::test_string_echo';
$boundOutput->compiler->runtime_bindings->echo_bytes->symbol = 'scpp::test_literal_echo';
$boundOutput->submodules->{'core.output'}->header = 'scpp/test_output.hpp';
$boundOutputFiles = renderCompiler($boundOutput, $facts);
requireThat(str_contains($boundOutputFiles['types/int64.php'], 'scpp::test_echo'), 'Output symbol ignored');
requireThat(str_contains($boundOutputFiles['types/int64.php'], 'return text_output_transport::integer;')
    && str_contains($boundOutputFiles['types/bool.php'], 'return $flavor === flavor::php ? text_output_transport::boolean : null;'),
    'Direct writer transport or flavor admission was not generated');
requireThat(str_contains($boundOutputFiles['types/string.php'], 'scpp/test_output.hpp'), 'Output header ignored');
requireThat(str_contains($boundOutputFiles['types/string.php'], 'scpp::test_string_echo')
    && str_contains($boundOutputFiles['types/string.php'], 'scpp::test_literal_echo'), 'String output symbols ignored');
foreach (['missing', 'literal', 'operand', 'strategy', 'unsupported', 'symbol', 'header'] as $change) {
    $bad = unserialize(serialize($metadata));
    match ($change) {
        'missing' => $bad->compiler->output->int64->binding = 'missing',
        'literal' => $bad->compiler->output->string->literal_binding = 'echo_string',
        'operand' => $bad->compiler->runtime_bindings->echo_int->operand = 'string',
        'strategy' => $bad->compiler->runtime_bindings->echo_bytes->strategy = 'integer',
        'unsupported' => $bad->compiler->output->bool_t = (object)['strategy' => 'integer', 'binding' => 'echo_int'],
        'symbol' => $bad->compiler->runtime_bindings->echo_int->symbol = 'bad()',
        'header' => $bad->submodules->{'core.output'}->header = '../private.hpp',
    };
    try {
        renderCompiler($bad, $facts);
        throw new \LogicException('Invalid output metadata accepted: ' . $change);
    } catch (\RuntimeException $expected) {
    }
}
// Conservative safety declarations preserve the operations selected by shared lowering.
$conservative = unserialize(serialize($metadata));
$conservative->compiler->lowering_strategies->native->reorderable = false;
requireThat(renderCompiler($conservative, $facts) === $files, 'Native safety changed generated operation bodies');
$conservative->compiler->value_types->int64->copy_semantics = 'nontrivial';
$code = renderCompiler($conservative, $facts)['types/int64.php'];
requireThat(!str_contains($code, 'function cpp_trivial_value'), 'Copy metadata ignored');
// Each kind of plan requires its own safety declaration, even in isolation.
foreach ([
    'native' => [[], ['int64' => ['negative']]],
    'canonical_identity' => [['int64' => [['identity_peers' => ['bool_t'], 'lowering' => 'native']]], []],
    'zero_checked_divide' => [['int64' => [['lowering' => 'zero_checked_divide']]], []],
] as $strategy => [$binaryPlan, $unaryPlan]) {
    $policy = clone $metadata->compiler;
    $policy->lowering_strategies = clone $policy->lowering_strategies;
    unset($policy->lowering_strategies->$strategy);
    try {
        validateCompilerLoweringSafety($policy, $binaryPlan, $unaryPlan);
        throw new \LogicException('Missing strategy accepted: ' . $strategy);
    } catch (\RuntimeException $error) {
        requireThat($error->getMessage() === 'Missing lowering safety strategy: ' . $strategy, 'Wrong missing strategy');
    }
}
foreach (['copy_missing', 'copy_invalid', 'strategy_missing', 'strategy_invalid', 'boolean_invalid', 'checked_safe'] as $change) {
    $bad = unserialize(serialize($metadata));
    switch ($change) {
        case 'copy_missing': unset($bad->compiler->value_types->uint8->copy_semantics); break;
        case 'copy_invalid': $bad->compiler->value_types->uint8->copy_semantics = 'unknown'; break;
        case 'strategy_missing': unset($bad->compiler->lowering_strategies->native); break;
        case 'strategy_invalid': $bad->compiler->lowering_strategies->unknown = (object)['reorderable' => false]; break;
        case 'boolean_invalid': $bad->compiler->lowering_strategies->native->reorderable = 'yes'; break;
        case 'checked_safe': $bad->compiler->lowering_strategies->zero_checked_divide->reorderable = true; break;
    }
    try {
        renderCompiler($bad, $facts);
        throw new \LogicException('Invalid safety metadata accepted: ' . $change);
    } catch (\RuntimeException $expected) {
    }
}
// Shared named bindings affect checked branches; storage bindings and proven casts remain independent.
$bound = unserialize(serialize($metadata));
$bound->checked_conversions->symbol_prefix = 'test_checked_';
$bound->submodules->{'core.conversions'}->header = 'scpp/test_conversions.hpp';
foreach ($bound->type_exports as $export) if ($export->identity === 'uint8') $export->name = 'byte';
$bound->submodules->{'core.scalars'}->header = 'scpp/test_byte.hpp';
$bound->submodules->{'core.string'}->header = 'scpp/test_string.hpp';
$boundFiles = renderCompiler($bound, $facts);
requireThat(str_contains($boundFiles['types/uint8.php'], 'scpp::test_checked_int64_to_uint8('), 'Checked binding ignored');
requireThat(str_contains($boundFiles['types/uint8.php'], 'scpp/test_conversions.hpp'), 'Checked header binding ignored');
requireThat(str_contains($boundFiles['types/int64.php'], 'scpp::test_checked_float64_to_int64('), 'Floating checked binding ignored');
requireThat(str_contains($boundFiles['types/string.php'], 'scpp::string') && str_contains($boundFiles['types/string.php'], 'scpp/test_string.hpp'), 'Storage binding ignored');
requireThat(str_contains($boundFiles['types/uint8.php'], 'scpp::byte') && str_contains($boundFiles['types/uint8.php'], 'scpp/test_byte.hpp'), 'Scalar export binding ignored');
foreach (['missing', 'identity', 'kind', 'extract', 'symbol', 'header'] as $change) {
    $bad = unserialize(serialize($metadata));
    match ($change) {
        'missing' => $bad->compiler->value_types->string->storage_binding = 'missing',
        'identity' => $bad->compiler->runtime_bindings->string_storage->identity = 'int64',
        'kind' => $bad->compiler->runtime_bindings->string_storage->kind = 'function',
        'extract' => $bad->compiler->runtime_bindings->scalar_bool->extract = 'value()',
        'symbol' => $bad->compiler->runtime_bindings->string_storage->symbol = 'scpp::type{}',
        'header' => $bad->submodules->{'core.string'}->header = '../private.hpp',
    };
    try {
        renderCompiler($bad, $facts);
        throw new \LogicException('Invalid type binding accepted: ' . $change);
    } catch (\RuntimeException $expected) {
    }
}
// Compiler bindings require named helpers only for the runtime-checked branches.
foreach (['missing', 'prefix', 'header'] as $change) {
    $bad = unserialize(serialize($metadata));
    if ($change === 'missing') unset($bad->checked_conversions);
    elseif ($change === 'prefix') $bad->checked_conversions->symbol_prefix = 'invalid::';
    else $bad->submodules->{'core.conversions'}->header = '../private.hpp';
    try {
        renderCompiler($bad, $facts);
        throw new \LogicException('Invalid named conversion binding accepted: ' . $change);
    } catch (\RuntimeException $expected) {
    }
}
// Named runtime bindings select helper spelling/header; strategies still own checking and safety.
$renamed = unserialize(serialize($metadata));
$renamed->compiler->runtime_bindings->int64_divide->symbol = 'scpp::test_divide';
$renamed->compiler->runtime_bindings->int64_divide->header = 'scpp/test_arithmetic.hpp';
$renamedFiles = renderCompiler($renamed, $facts);
requireThat(str_contains($renamedFiles['types/int64.php'], 'scpp::test_divide('), 'Binding symbol ignored');
requireThat(str_contains($renamedFiles['types/int64.php'], "['scpp/test_arithmetic.hpp']"), 'Binding header ignored');
requireThat(str_contains($renamedFiles['types/int64.php'], 'scpp::int64_remainder('), 'Unrelated helper changed');
foreach (['missing', 'operand', 'result', 'strategy', 'symbol', 'header'] as $change) {
    $bad = unserialize(serialize($metadata));
    match ($change) {
        'missing' => $bad->compiler->arithmetic->int64->bindings->divide = 'missing',
        'operand' => $bad->compiler->runtime_bindings->int64_divide->operand = 'float64',
        'result' => $bad->compiler->runtime_bindings->int64_divide->result = 'bool_t',
        'strategy' => $bad->compiler->runtime_bindings->int64_divide->strategy = 'native',
        'symbol' => $bad->compiler->runtime_bindings->int64_divide->symbol = 'scpp::divide();',
        'header' => $bad->compiler->runtime_bindings->int64_divide->header = 'scpp/../private.hpp',
    };
    try {
        renderCompiler($bad, $facts);
        throw new \LogicException('Invalid arithmetic binding accepted: ' . $change);
    } catch (\RuntimeException $expected) {
    }
}
// Removing an execution domain also requires removing promotions that depend on it.
foreach (['arithmetic', 'unary'] as $section) {
    $without = unserialize(serialize($metadata));
    unset($without->compiler->$section->float64);
    if ($section === 'arithmetic') $without->compiler->promotions = array_values(array_filter($without->compiler->promotions, static fn($row) => $row->result === 'bool_t'));
    $limited = renderCompiler($without, $facts)['types/float64.php'];
    requireThat(!str_contains($limited, $section === 'arithmetic' ? 'binary_operator::divide =>' : 'public function unary_result'), 'Removed float capability still generated');
}
foreach (['remainder', 'unchecked_division', 'compound_policy'] as $change) {
    $bad = unserialize(serialize($metadata));
    match ($change) {
        'remainder' => $bad->compiler->arithmetic->float64->operators->remainder = 'native',
        'unchecked_division' => $bad->compiler->arithmetic->float64->operators->divide = 'native',
        'compound_policy' => $bad->compiler->arithmetic->float64->compound = 'yes',
    };
    try {
        renderCompiler($bad, $facts);
        throw new \LogicException('Invalid float arithmetic policy accepted');
    } catch (\RuntimeException $error) {
        requireThat($error->getMessage() !== '', 'Missing float policy diagnostic');
    }
}
require_once $root . '/compiler/03_parse/structures/expressions.php';
requireThat(\scpp\compiler\type_int64::instance()->supports_compound(\scpp\compiler\binary_operator::add), 'Integer compounds lost');
requireThat(\scpp\compiler\type_float64::instance()->supports_compound(\scpp\compiler\binary_operator::add), 'Float compounds unavailable');
$without = unserialize(serialize($metadata));
$without->compiler->arithmetic->float64->compound = false;
$without->compiler->power->compound = false;
$limited = renderCompiler($without, $facts)['types/float64.php'];
requireThat(str_contains($limited, "public function supports_compound(binary_operator \$operator): bool\n\t{\n\t\treturn false;"), 'Disabled compound capability ignored');

$without->compiler->arithmetic->int64->compound = false;
$limited = renderCompiler($without, $facts)['types/int64.php'];
$compoundBody = static function (string $code): string {
    $start = strpos($code, 'public function supports_compound(');
    requireThat($start !== false, 'Missing compound capability');
    return substr($code, $start, strpos($code, "\n\t}", $start) - $start);
};
requireThat(str_contains($compoundBody($files['types/int64.php']), 'binary_operator::add')
    && !str_contains($compoundBody($limited), 'binary_operator::add')
    && direct_result($limited, 'add', 'int64'), 'Compound policy changed ordinary addition');

foreach (['type_int64', 'type_bool', 'type_uint8', 'type_float64', 'type_null'] as $class) {
    $class = 'scpp\\compiler\\' . $class;
    requireThat($class::instance()->cpp_trivial_value(), 'Native scalar copying was not classified');
}
requireThat(!\scpp\compiler\type_string::instance()->cpp_trivial_value(), 'String copy incorrectly classified as trivial');
$type = \scpp\compiler\type_int64::instance();
foreach ([\scpp\compiler\binary_operator::divide, \scpp\compiler\binary_operator::remainder] as $operator) {
    $name = $operator->name;
    requireThat($type->lower_cpp_binary($operator, 'left', 'right', $type) === "scpp::int64_{$name}(left, right)",
        'Checked arithmetic lost its helper or repeated an operand');
}

// Expression and compound admission query the same generated decision without constructing syntax.
foreach ([\scpp\compiler\binary_operator::add, \scpp\compiler\binary_operator::subtract,
    \scpp\compiler\binary_operator::multiply, \scpp\compiler\binary_operator::divide,
    \scpp\compiler\binary_operator::remainder] as $operator) {
    requireThat($type->binary_result($operator, $type) === $type, 'Missing shared arithmetic admission');
    requireThat($type->binary_result($operator, \scpp\compiler\type_bool::instance()) === null, 'Mixed arithmetic admitted');
}
requireThat($type->binary_result(\scpp\compiler\binary_operator::equal, $type)
    === \scpp\compiler\type_bool::instance(), 'Comparison result changed');
requireThat(\scpp\compiler\type_null::instance()->binary_result(\scpp\compiler\binary_operator::add,
    \scpp\compiler\type_null::instance()) === null, 'Default operation admission changed');

// Discarded-value updates are explicit metadata capabilities, not inferred from arithmetic availability.
$without = unserialize(serialize($metadata));
unset($without->compiler->updates->int64);
requireThat(!str_contains(renderCompiler($without, $facts)['types/int64.php'], 'public function supports_update'), 'Removed updates still generated');
$limited = unserialize(serialize($metadata));
$limited->compiler->updates->int64->operators = ['decrement'];
$code = renderCompiler($limited, $facts)['types/int64.php'];
requireThat(!str_contains($code, 'update_operator::increment') && str_contains($code, 'update_operator::decrement'), 'Update operator removal ignored');
foreach (['type', 'operator', 'overflow', 'lowering'] as $change) {
    $bad = unserialize(serialize($metadata));
    match ($change) {
        'type' => $bad->compiler->updates->bool_t = clone $bad->compiler->updates->int64,
        'operator' => $bad->compiler->updates->int64->operators[] = 'double',
        'overflow' => $bad->compiler->updates->int64->overflow = 'wrap',
        'lowering' => $bad->compiler->updates->int64->lowering = 'helper',
    };
    try {
        renderCompiler($bad, $facts);
        throw new \LogicException('Invalid update policy accepted');
    } catch (\RuntimeException $error) {
        requireThat(str_contains($error->getMessage(), 'update'), 'Wrong update validation failure');
    }
}
requireThat($type->supports_update(\scpp\compiler\update_operator::increment)
    && $type->supports_update(\scpp\compiler\update_operator::decrement), 'Missing generated update admission');
requireThat(\scpp\compiler\type_float64::instance()->supports_update(\scpp\compiler\update_operator::increment)
    && \scpp\compiler\type_float64::instance()->supports_update(\scpp\compiler\update_operator::decrement), 'Missing float updates');
$without = unserialize(serialize($metadata));
unset($without->compiler->updates->float64);
requireThat(!str_contains(renderCompiler($without, $facts)['types/float64.php'], 'public function supports_update'), 'Removed float updates still generated');
$limited = unserialize(serialize($metadata));
$limited->compiler->updates->float64->operators = ['decrement'];
$code = renderCompiler($limited, $facts)['types/float64.php'];
requireThat(!str_contains($code, 'update_operator::increment') && str_contains($code, 'update_operator::decrement'), 'Float operator removal ignored');

// Unary admission and lowering both disappear when their metadata capability is removed.
$without = unserialize(serialize($metadata));
unset($without->compiler->unary->int64);
requireThat(!str_contains(renderCompiler($without, $facts)['types/int64.php'], 'public function unary_result'), 'Removed unary capability still generated');
$limited = unserialize(serialize($metadata));
$limited->compiler->unary->int64->operators = ['negative'];
$limitedSource = renderCompiler($limited, $facts)['types/int64.php'];
requireThat(str_contains($limitedSource, 'unary_operator::negative') && !str_contains($limitedSource, 'unary_operator::positive'), 'Unary operator subset ignored');
foreach (['type', 'operator', 'overflow', 'lowering', 'result'] as $change) {
    $bad = unserialize(serialize($metadata));
    match ($change) {
        'type' => $bad->compiler->unary->bool_t = clone $bad->compiler->unary->int64,
        'operator' => $bad->compiler->unary->int64->operators[] = 'invert',
        'overflow' => $bad->compiler->unary->int64->overflow = 'wrap',
        'lowering' => $bad->compiler->unary->int64->lowering = 'helper',
        'result' => $bad->compiler->unary->int64->result = 'float64',
    };
    try {
        renderCompiler($bad, $facts);
        throw new \LogicException('Invalid unary metadata accepted: ' . $change);
    } catch (\RuntimeException $expected) {
    }
}

// Promotion permissions are operator-local and depend on existing conversion behavior.
$without = unserialize(serialize($metadata));
unset($without->compiler->three_way);
$without->compiler->promotions = [];
unset($without->compiler->power);
requireThat(!str_contains($promotionBody(renderCompiler($without, $facts)), 'binary_operator::'), 'Removed promotion still generated');
foreach (['missing_conversion', 'duplicate', 'operator', 'execution', 'context'] as $change) {
    $bad = unserialize(serialize($metadata));
    match ($change) {
        'missing_conversion' => $bad->compiler->conversions = [],
        'duplicate' => $bad->compiler->promotions[] = clone $bad->compiler->promotions[0],
        'operator' => $bad->compiler->promotions[0]->operators = ['equal'],
        'execution' => $bad->compiler->promotions[0]->execution_type = 'int64',
        'context' => conversion_row($bad, 'bool_t', 'int64')->contexts = ['anywhere'],
    };
    try {
        renderCompiler($bad, $facts);
        throw new \LogicException('Invalid promotion/context accepted');
    } catch (\RuntimeException $error) {
        requireThat($error->getMessage() !== '', 'Missing promotion/context diagnostic');
    }
}
$limited = unserialize(serialize($metadata));
unset($limited->compiler->three_way);
conversion_row($limited, 'int64', 'float64')->contexts = ['explicit_cast'];
$code = renderCompiler($limited, $facts)['types/float64.php'];
requireThat(str_contains($code, '($context === conversion_context::explicit_cast) && ($value->value_type() === type_int64::instance())'), 'Context subset ignored');

// Family rules expand to the twelve cross-type numeric conversions among active representations.
$expected = ['bool_t:int64' => 'boolean_integer', 'int64:bool_t' => 'integer_boolean',
    'int64:uint8' => 'checked_integer', 'uint8:int64' => 'integer_widen',
    'int64:float64' => 'numeric_floating', 'bool_t:float64' => 'numeric_floating',
    'float64:bool_t' => 'floating_boolean', 'float64:int64' => 'floating_integer',
    'bool_t:uint8' => 'boolean_integer', 'uint8:bool_t' => 'integer_boolean',
    'uint8:float64' => 'numeric_floating', 'float64:uint8' => 'floating_integer'];
$definitions = compilerTypePlan(compilerProviderMetadata($metadata), $facts, registry($metadata, $facts));
$plan = compilerConversionPlan(compilerProviderMetadata($metadata), $definitions, registry($metadata, $facts), $facts);
$actual = array_map(static fn($row) => $row['operation'], $plan);
ksort($expected); ksort($actual);
requireThat($actual === $expected, 'Family expansion changed conversion admission');
requireThat($definitions['uint8']['strategy'] === 'integer', 'Narrow integer still has a separate family');
requireThat(in_array('byte', $definitions['uint8']['aliases'], true), 'Canonical definition lost byte alias');
$bool = compilerConversions($plan, $definitions, 'bool_t');
requireThat(substr_count($bool, 'return value_conversion::integer_boolean;') === 1
    && str_contains($bool, 'type_registry::is_numeric_scalar($value->value_type())'), 'Complete integer admission did not use a family predicate');
$partial = $plan;
unset($partial['uint8:bool_t']);
$bool = compilerConversions($partial, $definitions, 'bool_t');
requireThat(!str_contains($bool, 'type_registry::is_numeric_scalar') && !str_contains($bool, 'type_uint8::instance()')
    && str_contains($bool, 'type_int64::instance()'), 'Partial admission widened the source family');

// Removing the conversion's promotion permission cannot affect explicit casts or silently keep a promotion alive.
$limited = unserialize(serialize($metadata));
unset($limited->compiler->three_way);
conversion_row($limited, 'int64', 'float64')->promotion_operators = [];
try {
    renderCompiler($limited, $facts);
    throw new \LogicException('Promotion ignored removed conversion permission');
} catch (\RuntimeException $error) {
    requireThat($error->getMessage() === 'Conversion does not authorize promotion', 'Wrong promotion permission diagnostic');
}
unset($limited->compiler->power);
$limited->compiler->promotions = [];
$code = renderCompiler($limited, $facts)['types/float64.php'];
requireThat(str_contains($code, 'value_conversion::numeric_floating'), 'Removing promotion removed boundary conversion');
$limited = unserialize(serialize($metadata));
unset($limited->compiler->three_way);
unset($limited->compiler->power);
conversion_row($limited, 'int64', 'float64')->promotion_operators = ['less'];
$limited->compiler->promotions = array_values(array_filter($limited->compiler->promotions, static fn($row) => $row->result === 'bool_t'));
foreach ($limited->compiler->promotions as $promotion) $promotion->operators = ['less'];
$promotionMethod = $promotionBody(renderCompiler($limited, $facts));
requireThat(str_contains($promotionMethod, 'binary_operator::less =>') && !str_contains($promotionMethod, 'binary_operator::greater'), 'Promotion subset ignored');
$bad = unserialize(serialize($metadata));
conversion_row($bad, 'float64', 'int64')->promotion_operators = ['less'];
try {
    renderCompiler($bad, $facts);
    throw new \LogicException('Checked promotion accepted without preparation support');
} catch (\RuntimeException $error) {
    requireThat($error->getMessage() === 'Conversion strategy does not support promotion', 'Wrong checked promotion diagnostic');
}

// Mixed arithmetic resolves the same validated execution operation used by float lowering.
$without = unserialize(serialize($metadata));
unset($without->compiler->arithmetic->float64->operators->divide);
try {
    renderCompiler($without, $facts);
    throw new \LogicException('Promotion accepted a missing arithmetic execution operation');
} catch (\RuntimeException $error) {
    requireThat($error->getMessage() === 'Promotion execution operation unavailable', 'Wrong missing arithmetic diagnostic');
}
$without->compiler->promotions = array_values(array_filter($without->compiler->promotions,
    static fn($row) => $row->result === 'bool_t'));
requireThat(!str_contains(renderCompiler($without, $facts)['types/float64.php'], 'binary_operator::divide =>'), 'Missing default division still lowered');

// Compound permission is explicit, directional and independently removable.
$without = unserialize(serialize($metadata));
$without->compiler->power->compound = false;
foreach ($without->compiler->promotions as $row) unset($row->compound_operators);
requireThat(!preg_match('/if \(\$compound\) \{[^}]*binary_operator::|if \(\$compound && match/', $promotionBody(renderCompiler($without, $facts))), 'Removed compound permission still generated');
foreach (['direction', 'operator', 'duplicate'] as $change) {
    $bad = unserialize(serialize($metadata));
    match ($change) {
        'direction' => $bad->compiler->promotions[0]->compound_operators = ['add'],
        'operator' => $bad->compiler->promotions[1]->compound_operators = ['bit_and'],
        'duplicate' => $bad->compiler->promotions[1]->compound_operators = ['add', 'add'],
    };
    try {
        renderCompiler($bad, $facts);
        throw new \LogicException('Invalid mixed compound metadata accepted: ' . $change);
    } catch (\RuntimeException $expected) {
    }
}

// Equality promotions require the conversion permission and the actual float equality operation.
foreach (['permission', 'execution'] as $change) {
    $bad = unserialize(serialize($metadata));
    if ($change === 'permission') {
        conversion_row($bad, 'int64', 'float64')->promotion_operators = array_values(array_diff(conversion_row($bad, 'int64', 'float64')->promotion_operators, ['equal']));
    } else {
        $bad->compiler->comparisons->float64->operators = array_values(array_diff($bad->compiler->comparisons->float64->operators, ['equal']));
    }
    try {
        renderCompiler($bad, $facts);
        throw new \LogicException('Missing mixed equality permission/operation accepted');
    } catch (\RuntimeException $error) {
        requireThat($error->getMessage() === ($change === 'permission' ? 'Unsupported promotion operator' : 'Promotion execution operation unavailable'), 'Wrong equality metadata diagnostic');
    }
}

// String comparison needs runtime capability and a typed native-bool extraction binding.
foreach (['runtime', 'result', 'ordering', 'safety'] as $change) {
    $bad = unserialize(serialize($metadata));
    match ($change) {
        'runtime' => $bad->string->operations = array_values(array_diff($bad->string->operations, ['equal'])),
        'result' => $bad->compiler->comparisons->string->result_binding = 'string_storage',
        'ordering' => $bad->compiler->comparisons->string->operators[] = 'compare',
        'safety' => $bad->compiler->lowering_strategies->runtime_compare->reorderable = true,
    };
    try {
        renderCompiler($bad, $facts);
        throw new \LogicException('Invalid string comparison metadata accepted: ' . $change);
    } catch (\RuntimeException $expected) {
    }
}
$without = unserialize(serialize($metadata));
unset($without->compiler->comparisons->string);
requireThat(!str_contains(renderCompiler($without, $facts)['types/string.php'], 'binary_operator::equal =>'), 'Removed string comparison still generated');
$renamed = unserialize(serialize($metadata));
$renamed->compiler->runtime_bindings->scalar_bool->extract = 'test_value';
requireThat(str_contains(renderCompiler($renamed, $facts)['types/string.php'], ').test_value()'), 'String result extraction ignores binding');

// Concatenation is independent of comparisons and requires explicit runtime/flavor/safety policy.
foreach (['runtime', 'flavor', 'safety', 'result'] as $change) {
    $bad = unserialize(serialize($metadata));
    match ($change) {
        'runtime' => $bad->string->operations = array_values(array_diff($bad->string->operations, ['add'])),
        'flavor' => $bad->compiler->concatenation->operators->add[] = 'php',
        'safety' => $bad->compiler->lowering_strategies->runtime_concat->reorderable = true,
        'result' => $bad->compiler->concatenation->result = 'bool_t',
    };
    try {
        renderCompiler($bad, $facts);
        throw new \LogicException('Invalid concatenation metadata accepted: ' . $change);
    } catch (\RuntimeException $expected) {
    }
}
$without = unserialize(serialize($metadata));
unset($without->compiler->concatenation);
$rendered = renderCompiler($without, $facts)['types/string.php'];
requireThat(!str_contains($rendered, 'binary_operator::concatenate'), 'Removed concatenation still generated');
requireThat(!str_contains($rendered, 'function uses_string_append'), 'Removed concatenation still prepares an append');
requireThat(str_contains($rendered, 'binary_operator::equal'), 'Removing concatenation removed comparisons');
$without = unserialize(serialize($metadata));
$without->compiler->concatenation->compound = false;
requireThat(str_contains(renderCompiler($without, $facts)['types/string.php'], "function supports_compound(binary_operator \$operator): bool\n\t{\n\t\treturn false;"), 'Compound metadata ignored');

// Null ordinary equality has independent metadata admission; ordering remains invalid.
$without = unserialize(serialize($metadata));
unset($without->compiler->comparisons->null_t);
requireThat(!str_contains(renderCompiler($without, $facts)['types/null.php'], 'binary_operator::equal =>'), 'Removed null equality still generated');
$bad = unserialize(serialize($metadata));
$bad->compiler->comparisons->null_t->operators[] = 'less';
try {
    renderCompiler($bad, $facts);
    throw new \LogicException('Null ordering accepted');
} catch (\RuntimeException $expected) {
}

// Strict identity is independently admitted and rejects unsafe or unknown policies.
$identityOnly = unserialize(serialize($metadata));
unset($identityOnly->compiler->comparisons->string);
$identityOnly->compiler->runtime_bindings->identity_test_bool = clone $identityOnly->compiler->runtime_bindings->scalar_bool;
$identityOnly->compiler->runtime_bindings->identity_test_bool->extract = 'identity_value';
$identityOnly->compiler->strict_identity->result_binding = 'identity_test_bool';
$identitySource = renderCompiler($identityOnly, $facts)['types/string.php'];
requireThat(str_contains($identitySource, 'binary_operator::identical')
    && str_contains($identitySource, ').identity_value()')
    && !str_contains($identitySource, 'binary_operator::equal =>'), 'Identity depends on ordinary comparison admission/binding');
$identityOnly->string->operations = array_values(array_diff($identityOnly->string->operations, ['equal']));
try {
    renderCompiler($identityOnly, $facts);
    throw new \LogicException('Identity accepted missing runtime string equality');
} catch (\RuntimeException $error) {
    requireThat($error->getMessage() === 'Missing runtime string comparison', 'Identity runtime diagnostic changed');
}

$without = unserialize(serialize($metadata));
unset($without->compiler->strict_identity);
// Removing scalar admission alone still permits other payload providers (e.g. enums).
requireThat(!str_contains(renderCompiler($without, $facts)['types/string.php'], 'binary_operator::identical'),
    'A peer rule must not grant identity to its payload');
$withoutStrictPeers = renderCompiler($without, $facts)['types/carriers.php'];
requireThat(!str_contains($withoutStrictPeers, 'new prepared_peer_equality($comparator, null)')
    && str_contains($withoutStrictPeers, 'type_registry::numeric_promotion('),
    'Removing scalar identity must preserve only mixed ordinary peer equality');
unset($without->carriers->peer_equality->operators->identical);
$ordinaryOnly = renderCompiler($without, $facts);
foreach ($ordinaryOnly as $source) {
    requireThat(!str_contains($source, 'binary_operator::identical'), 'Removed identity still generated');
}
requireThat(str_contains($ordinaryOnly['types/string.php'], 'binary_operator::equal =>'), 'Removing identity removed ordinary equality');
foreach (['peer', 'same', 'different', 'safety'] as $change) {
    $bad = unserialize(serialize($metadata));
    match ($change) {
        'peer' => $bad->compiler->strict_identity->types[] = 'unknown',
        'same' => $bad->compiler->strict_identity->same_type = 'storage_identity',
        'different' => $bad->compiler->strict_identity->different_type = 'numeric_promote',
        'safety' => $bad->compiler->lowering_strategies->canonical_identity->reorderable = true,
    };
    try {
        renderCompiler($bad, $facts);
        throw new \LogicException('Invalid strict identity accepted: ' . $change);
    } catch (\RuntimeException $expected) {
    }
}

// Three-way admission and promotion are generated from their family policy.
$without = unserialize(serialize($metadata));
unset($without->compiler->three_way);
foreach (renderCompiler($without, $facts) as $source) {
    requireThat(!str_contains($source, 'binary_operator::compare'), 'Removed spaceship still generated');
}
foreach (['type', 'promotion', 'binding', 'result', 'safety', 'string_runtime'] as $change) {
    $bad = unserialize(serialize($metadata));
    match ($change) {
        'type' => $bad->compiler->three_way->types->bool_t = (object)['lowering' => 'native_three_way'],
        'promotion' => $bad->compiler->three_way->integer_promotion = 'native_cpp',
        'binding' => $bad->compiler->three_way->types->float64->binding = 'float64_divide',
        'result' => $bad->compiler->three_way->result = 'bool_t',
        'safety' => $bad->compiler->lowering_strategies->checked_three_way->reorderable = true,
        'string_runtime' => $bad->string->operations = array_values(array_diff($bad->string->operations, ['less'])),
    };
    try {
        renderCompiler($bad, $facts);
        throw new \LogicException('Invalid spaceship metadata accepted: ' . $change);
    } catch (\RuntimeException $expected) {
    }
}

// Power has its own execution policy and per-operator compound permission.
$without = unserialize(serialize($metadata));
unset($without->compiler->power);
foreach (renderCompiler($without, $facts) as $source) {
    requireThat(!str_contains($source, 'binary_operator::power'), 'Removed power still generated');
}
$without = unserialize(serialize($metadata));
$without->compiler->power->compound = false;
$source = renderCompiler($without, $facts)['types/int64.php'];
$start = strpos($source, 'function supports_compound');
$end = strpos($source, 'function binary_result', $start);
requireThat(!str_contains(substr($source, $start, $end - $start), 'binary_operator::power'), 'Power compound ignored metadata');
requireThat(str_contains($source, 'binary_operator::power =>'), 'Removing compound removed power values');
foreach (['operand', 'result', 'binding', 'safety', 'exponent', 'domain', 'permission'] as $change) {
    $bad = unserialize(serialize($metadata));
    match ($change) {
        'exponent' => $bad->compiler->power->floating->integer_exponent = 'float64_power',
        'domain' => $bad->compiler->power->integer_promotion = 'integer_domain_maximum',
        'permission' => conversion_row($bad, 'uint8', 'int64')->promotion_operators = ['add'],
        'operand' => $bad->compiler->power->operand = 'uint8',
        'result' => $bad->compiler->power->result = 'float64',
        'binding' => $bad->compiler->power->binding = 'int64_divide',
        'safety' => $bad->compiler->lowering_strategies->checked_power->reorderable = true,
    };
    try {
        renderCompiler($bad, $facts);
        throw new \LogicException('Invalid power policy accepted: ' . $change);
    } catch (\RuntimeException $expected) {
    }
}

// An operation may need both its storage and extraction headers; no match arm may hide either.
$headers = \scpp\compiler\type_string::instance()->binary_headers(\scpp\compiler\binary_operator::identical);
requireThat(in_array('scpp/string/type.hpp', $headers, true) && in_array('scpp/core/scalars.hpp', $headers, true), 'Binary header union lost a binding');

// Distinct checked sources share a compact operation code, not a runtime helper.
$checked = $plan['int64:uint8'];
$second = $checked;
$second['from'] = 'uint32';
$second['binding']['symbol'] = 'scpp::checked_uint32_to_uint8';
$second['binding']['source_cpp'] = 'scpp::uint32';
$testDefinitions = $definitions;
$testDefinitions['uint32'] = ['class' => 'uint32', 'strategy' => 'integer'];
$dispatch = compilerConversions([$checked, $second], $testDefinitions, 'uint8');
requireThat(substr_count($dispatch, 'value_conversion::integer_checked => match') === 1,
    'Checked lowering duplicated the operation arm');
foreach (['int64', 'uint32'] as $source) {
    requireThat(str_contains($dispatch, "type_$source::instance() => 'scpp::checked_{$source}_to_uint8("),
        'Checked lowering lost source-specific binding');
}
try {
    \scpp\compiler\type_uint8::instance()->lower_cpp_conversion(
        \scpp\compiler\value_conversion::integer_checked, 'value');
    throw new \RuntimeException('Checked lowering accepted missing source identity');
} catch (\LogicException $expected) {
    requireThat(str_contains($expected->getMessage(), 'source type'), 'Unexpected checked-source error');
}

// An inherited member is visible only through a matching source grant.
$member = ['name' => 'vacant', 'arguments' => [], 'result' => 'bool_t', 'mutates' => false];
$collection = ['methods' => [$member], 'count_type' => 'int64'];
$types = ['bool_t' => ['class' => 'bool']];
$grants = (object)['vacant' => (object)['parameters' => [], 'result' => 'bool_t', 'mutates' => false]];
requireThat(str_contains(compilerCollectionMethods($grants, $collection, $types), "'vacant' =>"), 'Missing declared member');
$grants->vacant->mutates = true;
try {
    compilerCollectionMethods($grants, $collection, $types);
    throw new \LogicException('Accepted incompatible receiver effect');
} catch (\RuntimeException $expected) {
    requireThat(str_contains($expected->getMessage(), 'canonical method signature'), 'Unexpected signature error');
}

// Providers select their native append and cardinality members.
$appendProvider = (object)['append_value' => (object)['member' => 'push_item', 'key' => 'int64', 'result' => 'key']];
$appendMethod = ['name' => 'push_item', 'arguments' => ['string'], 'result' => 'int64', 'mutates' => true];
requireThat(str_contains(compilerAppendValue($appendProvider, [$appendMethod], 'string', 'int64'), '.push_item(')
    && compilerAppendValue($appendProvider, [$appendMethod], 'string', 'string') === '', 'Append ignored its key domain or native member');
try {
    compilerAppendValue($appendProvider, [array_replace($appendMethod, ['mutates' => false])], 'string', 'int64');
    throw new \LogicException('Accepted an immutable append member');
} catch (\RuntimeException $expected) {
    requireThat(str_contains($expected->getMessage(), 'Invalid collection append signature'), 'Unexpected append validation error');
}
$cardinality = (object)['count' => 'length', 'empty' => 'vacant'];
$members = [
    ['name' => 'length', 'arguments' => [], 'result' => 'int64', 'mutates' => false],
    ['name' => 'vacant', 'arguments' => [], 'result' => 'bool_t', 'mutates' => false],
];
$types = ['int64' => ['class' => 'int64'], 'bool_t' => ['class' => 'bool']];
$binding = compilerCardinalityMethods($cardinality, $members, 'int64', $types);
requireThat(str_contains($binding, "'length' : 'vacant'"), 'Cardinality ignored its declared members');
