<?php
declare(strict_types=1);
namespace scpp\compiler;
require_once __DIR__ . "/../../compiler/05_backend/emit_cpp/generics.php";

/** Bind the installed map methods from the verified collection header, in provider order.
 * The native library never implements allocation, lookup, key ordering or bucket repair.
 */
function sdk_map_operations(array $map): string
{
    [$v, $k] = array_keys($map['binders']);
    check(array_values($map['fields']) === [$k, $v, 'int', 'int'], 'map output fields');
    $fields = array_flip(array_keys($map['fields']));
    $code = "#include \"map_io.hpp\"\n";
    foreach (['put'=>['void', [$k, $v]], 'has'=>['bool', [$k]]] as $name => [$result, $parameters]) {
        $method = $map['methods'][$name];
        check($method['result'] === $result && array_values($method['parameters']) ===
            array_map(static fn(string $p) => [$p, 'value'], $parameters), "map method $name");
        $projection = record_projection::installed($method['projection']);
        $symbol = $method['symbol'];
        $code .= Cpp_Generics::import_declaration($symbol, $projection->providers, count($projection->places));
        $args = [];
        foreach ($projection->providers as $provider) {
            [$slot, $kind] = $provider->tuple();
            $type = match ($slot) {0=>'Value', 1=>'Key', 'word'=>'scpp::int64'};
            $args[] = match ($kind) {
                generic_projection::element, generic_projection::stride => "&map_element<$type>",
                generic_projection::buffer => "&scpp_ir::buffer_owner<$type>::layout",
                generic_projection::hashing => "&map_hash<$type>",
                generic_projection::equality => "&map_equal<$type>",
                default => throw new \RuntimeException("Unknown map provider $kind->name"),
            };
        }
        foreach ($projection->places as [$source, $field]) {
            $args[] = $source === 'this' ? '&' . ['keys','values','hashes','buckets'][$fields[$field]] : ['&key','&value'][$source];
        }
        $args[] = $result === 'void' ? 'nullptr' : '&out';
        $code .= "namespace scpp::sdk_detail {\ntemplate<class Value, class Key>\n";
        $code .= $result === 'void' ? 'void staged_map<Value,Key>::put(const Key& key, const Value& value) {' :
            "bool staged_map<Value,Key>::has(const Key& key) const {\n    scpp::int64 out{};";
        $code .= "\n    $symbol(" . implode(', ', $args) . ");\n";
        if ($result !== 'void') $code .= "    return out != 0;\n";
        $code .= "}\n}\n";
    }
    return $code;
}

/** One shared reader and writer, bound to the exact key ABI selected at publication. */
function sdk_keyed_rewrite(string $symbol, bool $keep, string $key): string
{
    $policy = $keep ? 'true' : 'false';
    return <<<CPP

extern "C" void $symbol(void* present, void* k, void* v, void* h, void* b, const void* pattern, const void* replacement,
    const void* keys, const void* items, scpp::int64 limit, void* count) {
    rewrite_map<$policy, scpp::$key>(present, k, v, h, b, pattern, replacement, keys, items, limit, count);
}

CPP;
}
