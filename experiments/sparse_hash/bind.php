<?php
declare(strict_types=1);
namespace scpp\compiler;

require_once dirname(__DIR__, 2) . '/compiler/boot.php';
define('SCPP_SPARSE_STUDY', true);
require_once dirname(__DIR__, 2) . '/compiler/types/library_record.php';

// The native fixture borrows all arguments. Only the test profiles name concrete keys.
[, $interface, $out] = $argv;
$methods = json_decode(file_get_contents($interface), true, flags: JSON_THROW_ON_ERROR)['records']['SparseProbe'];
$record = $methods;
$methods = $record['methods'];
$header = "extern \"C\" int64_t g_key_equal_word(const void*, const void*) noexcept;\n";
$bindings = <<<'CPP'
#include "contexts.inc"
template<class K> struct key_policy;
CPP;
foreach (array_slice($argv, 3) as $name) {
    $type = type_registry::resolve($name);
    if (!$type?->has_hash_policy() || !($policy = generic_call_binding::equality_provider($type))) {
        throw new \LogicException("No key policy for $name");
    }
    $cpp = $type->cpp_type();
    if ($type->integer_value_bits() !== null) {
        $signed = $type->integer_is_signed();
        $cpp = 'std::' . ($signed ? '' : 'u') . 'int' . (8 * Physical_Storage::integer_stride($type)) . '_t';
    }
    $hash = "g_key_hash_$policy";
    $equal = $policy === 'word' ? 'g_key_equal_word' : "map_equal<$cpp>";
    $bindings .= "\nextern \"C\" int64_t $hash(const void*) noexcept;\n";
    $bindings .= "template<> struct key_policy<$cpp> {\n";
    if ($policy !== 'text') {
        $bits = $policy === 'word' ? 64 : (int)$policy;
        $bindings .= "    static_assert(sizeof($cpp) * 8 == $bits);\n";
    }
    $bindings .= "    static constexpr auto hash = &$hash;\n    static constexpr auto equal = &$equal;\n};\n";
}
$body = "template<class K, class V> struct Auth {\n"
    . Library_Record::sparse_binding($record, 'slots', 'row')
    . "    scpp_ir::buffer_owner<I> plan;\n";
$exports = ['position', 'put', 'reserve', 'remove', 'replace', 'clear', 'reset', 'masks', 'at', 'key_at', 'value_at', 'next_live'];
if (getenv('SPARSE_CHECK_SLOT') === '1') $exports[] = 'candidate';
if (isset($methods['matches'])) array_push($exports,'matches','survives_clear');
foreach ($exports as $name) {
    $method = $methods[$name];
    $symbol = $method['symbol'];
    $context = 'ctx_' . substr($symbol, 7);
    $header .= "namespace scpp_scalar {\nstruct $context {\n";
    $providers = [];
    foreach ($method['projection']['providers'] as $field => [$slot, $kind]) {
        if ($slot === 'sparse_slots') {
            $header .= "    const scpp::detail::element_layout* $field;\n";
            $providers[] = '&row.layout.range';
            continue;
        }
        $t = $slot === 'word' ? 'I' : array_keys($record['binders'])[$slot];
        [$native, $provider] = match ($kind) {
            'element', 'stride' => ['const scpp_generic::descriptor*', "&map_element<$t>"],
            'transfer' => ['const scpp::detail::element_layout*', 'nullptr'],
            'buffer' => ['const scpp::detail::element_layout*', "&scpp_ir::buffer_owner<$t>::layout"],
            'hashing' => ['scpp_generic::hash_fn', "key_policy<$t>::hash"],
            'equality' => ['scpp_generic::equal_fn', "key_policy<$t>::equal"],
        };
        $header .= "    $native $field;\n";
        $providers[] = $provider;
    }
    $header .= "};\n}\nusing scpp_scalar::$context;\n";
    if ($name === 'matches') $header .= "using VisitContext = $context;\n";
    $args = [];
    foreach ($method['projection']['places'] as [$index, $field]) {
        $args[] = '&' . ($index === 'this' ? $field : ['k','v'][$index]);
    }
    $bindings .= "extern \"C\" void $symbol(const $context*, " . str_repeat('const void*, ', count($args)) . "void*);\n";
    if ($name === 'position' && getenv('SPARSE_DISPATCH') === '1') {
        $roles = [];
        foreach ($method['projection']['providers'] as $field => [, $kind]) {
            $roles[$kind] = $field;
        }
        if (count($args) !== 2 || !isset($roles['equality'], $roles['hashing'])) {
            throw new \LogicException('Expected read-only position projection');
        }
        $bindings .= "using ProbeContext = $context;\n"
            . "extern \"C\" void candidate_dispatch(const ProbeContext*,const void*,const void*,void*);\n"
            . "#define PROBE_EQUAL {$roles['equality']}\n#define PROBE_HASH {$roles['hashing']}\n"
            . "#define PROBE_CALL $symbol\n";
        $symbol = 'candidate_dispatch';
    }
    $args[] = $method['result'] === 'void' ? 'nullptr' : '&out';
    $parameters = match ($name) {'survives_clear'=>'I k, const V& v', 'candidate'=>'I k, const K& v', 'clear','reset'=>'', 'masks'=>'I k, I v', 'next_live', 'key_at', 'value_at', 'reserve' => 'I k', 'matches', 'put', 'replace' => 'const K& k, const V& v', default => 'const K& k'};
    $body .= "    inline static const $context meta_$name{" . implode(', ', $providers) . "};\n";
    $body .= "    static constexpr auto call_$name = &$symbol;\n";
    if (isset($record['binders'][$method['result']])) {
        $type = $method['result'];
        $body .= "    NI $type $name($parameters) {
        alignas($type) unsigned char storage[sizeof($type)];
        auto* out = reinterpret_cast<$type*>(storage);
        $symbol(&meta_$name, " . implode(',',array_slice($args,0,-1)) . ",out);
        std::unique_ptr<$type,decltype([]($type* p){std::destroy_at(p);})> guard(out);
        return std::move(*out);
    }\n";
        continue;
    }
    $body .= "    NI I $name($parameters) { I out=0; $symbol(&meta_$name, " . implode(', ', $args) . "); return out; }\n";
}
file_put_contents("$out/contexts.inc", $header);
file_put_contents("$out/calls.inc", $bindings . $body . "};\n");
