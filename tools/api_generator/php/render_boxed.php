<?php
declare(strict_types=1);
namespace Scpp\Api;
function renderBoxed(array $plan, array &$files, array &$groups): void {
    if (!isset($plan['boxed'])) return;
    $box = $plan['boxed'];
    $kindEnum = 'enum class boxed_kind { ' . implode(', ', array_keys(valueKinds())) . ' };';
    $h = BANNER . "#pragma once\n" . scalarProviderIncludes($plan) . includeHeader($plan['string']['header']);
    $h .= "namespace scpp {\nnamespace detail { struct ownership_access; }\n$kindEnum\n";
    foreach ($box['families'] as $family) $h .= "class {$family['name']};\n";
    $split = isset($plan['boxed_dispatch']);
    if ($split) {
        $files['public/scpp/boxed_kind.hpp'] = BANNER . "#pragma once\nnamespace scpp { $kindEnum }\n";
        $files['public/scpp/boxed_key.hpp'] = BANNER . "#pragma once\n" . includeHeader($plan['string']['header'])
            . scalarProviderIncludes($plan) . "namespace scpp {\nstruct boxed_text_key { int64 index; string text; };\n"
            . "int64 boxed_key(int64 key);\nboxed_text_key boxed_key(string key);\n}\n";
        $h = BANNER . "#pragma once\n";
    }
    $unionIncludes = '';
    $d = includeHeader($box['header']) . includeHeader('boxed_conversion.hpp') . includeHeader('ownership_semantics.hpp') . includeHeader('scalar_semantics.hpp') . includeHeader('packed_key.hpp') . "namespace scpp {\n";
    if ($split) {
        $d = "#include <cstdint>\n#include <new>\n#include <stdexcept>\n" . str_replace("namespace scpp {\n", includeHeader('source_key.hpp') . implode('', array_map(__NAMESPACE__ . '\\includeHeader', $plan['boxed_dispatch']['headers'])) . "namespace scpp {\n", $d);
        $d .= "int64 boxed_key(int64 key) { return detail::packed_key::integer(key); }\n"
            . "boxed_text_key boxed_key(string key) {\n"
            . "    const auto index = detail::source_key_index({key.data(), static_cast<std::size_t>(key.size())});\n"
            . "    if (index >= 0) return {boxed_key(static_cast<int64>(index)), std::move(key)};\n"
            . "    return {-1, std::move(key)};\n}\n";
    }
    if (isset($plan['error'])) $d = includeHeader('scpp/exception.hpp') . $d;
    $recordExport = $split && isset($plan['structural_encoder']);
    if ($recordExport) {
        $d = "#include <vector>\n" . includeHeader('scpp/encoder.hpp') . $d;
        $methods = '';
        foreach ($plan['structural_encoder'] as $type => $parameter) {
            $kind = $plan['boxed_dispatch']['kinds'][$type] ?? null;
            $methods .= $kind === null
                ? "    void write($parameter) override { throw std::logic_error(\"unsupported boxed record leaf\"); }\n"
                : "    void write($parameter value) override { put(Box::from_$kind(value)); }\n";
        }
        $d .= template('structure/boxed_record_writer', compact('methods'));
    }
    $recordImport = $split && isset($plan['structural_decoder']);
    if ($recordImport) {
        $d = "#include <stdexcept>\n#include <string>\n#include <vector>\n" . includeHeader('scpp/decoder.hpp') . $d;
        $methods = '';
        foreach ($plan['structural_decoder'] as $type => $method) {
            $kind = $plan['boxed_dispatch']['kinds'][$type] ?? null;
            $body = $kind === null ? 'reject("unsupported boxed record leaf");'
                : "take(boxed_kind::$kind, \"expected $kind\"); return selected.get_$kind();";
            $methods .= "    $type $method() override { $body }\n";
        }
        $d .= template('structure/boxed_record_reader', compact('methods'));
    }
    foreach ($box['families'] as $family) {
        $n = $family['name']; $native = $family['native'];
        $get = fn(string $value): string => "detail::ownership_access::get<$native>($value)";
        $peer = $n === 'mixed' ? 'dynamic' : 'mixed';
        $vars = $family + $family['traversal'] + ['count' => $plan['string']['count_representation'], 'n' => $n, 'conversion' => $box['scalar_conversions'] ? "    static $n from_{$peer}_scalar(const $peer& value);\n" : '',
            'self' => $get('*this'), 'other' => $get('other'), 'result' => $get('result'), 'value' => $get('value')];
        $fences = '';
        foreach (['from_boolean' => 'bool_t', 'from_integer' => 'int64', 'from_floating' => 'float64'] as $method => $input) {
            $fences .= preg_replace('/^void /m', 'static void ', scalarInputFences($plan, $method, [[$input]]));
        }
        foreach (['read', 'has', 'remove'] as $method) $fences .= scalarInputFences($plan, $method, [['const int64&'], ['const string&']], false, $method === 'remove' ? '' : ' const');
        $fences .= scalarInputFences($plan, 'set', [['int64', $n], ['const string&', $n]]);
        $sourceMembers = $split ? "    $n source_read(int64 key) const { return read(key); }\n"
            . "    $n source_read(const boxed_text_key& key) const;\n"
            . "    void source_check_container() const;\n"
            . "    $n source_require(int64 key) const;\n"
            . "    $n source_require(const boxed_text_key& key) const;\n"
            . "    void source_set(int64 key, const $n& value) { set(key, value); }\n"
            . "    void source_set(const boxed_text_key& key, const $n& value);\n" : '';
        if ($split) foreach ($family['source_collection']['methods'] as $operation => $binding) {
            if ($operation === 'clear') continue;
            $const = $operation === 'has' ? ' const' : '';
            $textKey = $operation === 'remove' ? 'if (is_json_array()) return remove(key); ' : '';
            $sourceMembers .= "    bool_t $binding(int64 key)$const { return $operation(boxed_key(key)); }\n"
                . "    bool_t $binding(const string& key)$const { {$textKey}auto normalized = boxed_key(key); return normalized.index < 0 ? $operation(normalized.text) : $operation(normalized.index); }\n";
        }
        if ($recordExport) {
            $sourceMembers .= "    static $n from_record(const void* source, void (*visit)(const void*, Encoder&));\n";
            $d .= "$n $n::from_record(const void* source, void (*visit)(const void*, Encoder&)) {\n"
                . "    boxed_record_writer<$n> out;\n    visit(source, out);\n    return out.finish();\n}\n";
        }
        if ($recordImport) {
            $sourceMembers .= "    void with_decoder(void* output, void (*consume)(void*, Decoder&)) const;\n";
            $d .= "void $n::with_decoder(void* output, void (*consume)(void*, Decoder&)) const {\n"
                . "    boxed_record_reader<$n> reader(*this);\n    consume(output, reader);\n    reader.finish();\n}\n";
        }
        $literalEntry = '';
        if ($split && $box['initialization'] === 'ordered_family_literals') {
            $sourceMembers .= "    struct keyed_entry;\n";
            foreach (['keyed_input' => 'keyed_entry', 'list_input' => $n] as $input => $element) {
                $transport = ['input' => $input, 'e' => $element, 'n' => $n, 'inline' => ''];
                $sourceMembers .= template('collections/initialization_input_guard', $transport);
                $d .= template('collections/initialization_input_definition', $transport);
            }
            $sourceMembers .= "    static $n from_entries(keyed_entry* entries, int64 count);\n"
                . "    static $n from_list($n* values, int64 count);\n";
            $literalEntry = "struct $n::keyed_entry { boxed_text_key key; $n value; };\n";
            $d .= template('boxed/literal_factories', $vars);
        }
        $decl = template('boxed/boxed_declaration', $vars + ['fences' => $sourceMembers . $fences]);
        $predicates = '';
        if ($n === 'mixed') {
            foreach ($plan['mixed_predicates'] ?? [] as $name => $kind) {
                $signature = "bool_t $name(const mixed& value) noexcept";
                $predicates .= "$signature;\n";
                $d .= "$signature { return value.kind() == boxed_kind::$kind; }\n";
            }
        }
        if ($split) {
            $provider = typeExport($plan['submodules'], $n)['provider'];
            $h .= includeHeader(providerHeader($plan['submodules'], $provider));
            [$api, $impl] = renderBoxedDispatch($plan['boxed_dispatch'], $n);
            $forward = $box['scalar_conversions'] ? "class $peer; " : '';
            if ($recordImport) $forward .= 'class Decoder; ';
            if ($recordExport) $forward .= 'class Encoder; ';
            $groups[] = ['provider' => $provider, 'system' => [], 'declarations' =>
                includeHeader('scpp/boxed_key.hpp') . includeHeader('scpp/boxed_kind.hpp') . "namespace scpp { namespace detail { struct ownership_access; } $forward\n" . $decl . $literalEntry . $api . $predicates . "}\n"];
            $d .= $impl . "void $n::source_check_container() const { if (kind() != boxed_kind::container) throw std::runtime_error(\"boxed_expected_container\"); }\n"
                . "$n $n::source_read(const boxed_text_key& key) const { return key.index < 0 ? read(key.text) : read(key.index); }\n"
                . "void $n::source_set(const boxed_text_key& key, const $n& value) { if (key.index < 0 || (key.text.size() != 0 && is_json_array())) set(key.text, value); else set(key.index, value); }\n";
        } else {
            $h .= $decl . $predicates;
        }
        $d .= template('boxed/boxed_definition', $vars) . template('boxed/boxed_iteration', $vars);
        foreach (['int64' => 'key', 'string' => 'std::string_view{key.data(), static_cast<std::size_t>(key.size())}'] as $key => $expression) {
            $self = $get('*this'); $result = $get('result'); $value = $get('value');
            $d .= "$n $n::read(const $key& key) const { $n result; $result = $self.read($expression); return result; }\n";
            $param = $key === 'int64' ? 'int64' : 'const string&';
            $d .= "$n $n::python_read($param key) const { $n result; $result = $self.python_read($expression); return result; }\n";
            $d .= "void $n::python_set($param key, $n value) { $self.python_set($expression, std::move($value)); }\n";
            if ($split && $key === 'int64') {
                $d .= "$n $n::source_require(int64 key) const { $n result; $result = $self.require(key); return result; }\n";
                $d .= "$n $n::source_require(const boxed_text_key& key) const { $n result; $result = key.index < 0 ? $self.require(std::string_view{key.text.data(), static_cast<std::size_t>(key.text.size())}) : $self.require(key.index); return result; }\n";
            }
            $d .= "bool_t $n::has(const $key& key) const { return bool_t{{$self}.contains($expression)}; }\n";
            $store = "$self.set($expression, std::move($value));";
            $remove = "return bool_t{{$self}.remove($expression)};";
            if (isset($plan['error'])) {
                $failure = 'catch (const detail::json_array_key_error& e) { throw_exception(exception{string{e.what()}}); }';
                if ($key === 'string') $remove = "try { $remove } $failure";
                $store = "try { $store } $failure";
            }
            $d .= "void $n::set($param key, $n value) { $store }\n";
            $d .= "bool_t $n::remove(const $key& key) { $remove }\n";
        }
        foreach ($plan['string_functions'] ?? [] as $name => $binding) {
            if (empty($binding['project_selector'])) continue;
            $adapter = $binding['adapters']['php'];
            $path = "scpp/php/{$name}_$n.hpp";
            $header = BANNER . "#pragma once\n" . scalarProviderIncludes($plan) . "namespace scpp { class string; class $n; namespace php {\n";
            $unionIncludes .= includeHeader($path) . includeHeader($adapter['header']);
            foreach ($binding['overloads'] as $variants) {
                $types = reset($variants);
                $params = ["const $n& value"];
                $args = [];
                foreach (array_slice($types, 1) as $i => $type) {
                    $params[] = ($type === 'string' ? 'const string&' : $type) . " arg$i";
                    $args[] = "arg$i";
                }
                $signature = $binding['result'] . " {$name}_$n(" . implode(', ', $params) . ')';
                $header .= "$signature;\n";
                $d .= "namespace php { $signature {\n    switch (value.kind()) {\n";
                foreach (array_keys($variants) as $input) {
                    $kind = ['int64' => 'integer', 'float64' => 'floating'][$input];
                    $call = implode(', ', ["value.get_$kind()", ...$args]);
                    $d .= "    case boxed_kind::$kind: return ::{$adapter['symbol']}($call);\n";
                }
                $d .= "    default: throw std::runtime_error(\"boxed_scalar_kind\");\n    }\n} }\n";
            }
            $files['public/' . $path] = $header . "} }\n";
        }
        if ($box['scalar_conversions']) {
            $d .= "$n $n::from_{$peer}_scalar(const $peer& value) { $n result; {$vars['result']} = detail::{$n}_from_{$peer}_scalar(detail::ownership_access::get<detail::{$peer}_value>(value)); return result; }\n";
        }
    }
    $files['public/'.$box['header']] = $h . ($split ? '' : "}\n");
    $files['src/boxed.cpp'] = BANNER . $unionIncludes . $d . "}\n";
}
