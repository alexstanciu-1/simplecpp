<?php
declare(strict_types=1);
namespace scpp\compiler;

// Capture positive evidence even when another declaration prevents whole-project success.
require 'compiler/boot.php';
$dir = $argv[1];
$frontend = new Source_Frontend();
$files = [];
$manifest = json_decode(file_get_contents("$dir/module/module.json"), true);
$availability = new type_availability(array_map(static fn(string $name): string => 'runtime-' . $name,
    $manifest['dependencies']['runtime']['modules']));
foreach ($manifest['sources'] as $path) {
    $files[$path] = $frontend->collect(File_Loader::load("$dir/module/$path", flavor::php), availability: $availability);
}
$files = array_replace($files, Trait_Composition::replacements($files));
$scope = Symbol_Publication::completed($files);
$deps = new Dependency_Watches();
Source_Frontend::prepare_core_interfaces($scope, $files);
Literal_Declaration_Preparation::declarations($scope, $deps);
$observed = [];
try {
    Program_Preparation::declaration_contracts($files, $scope, $deps);
} catch (diagnostic|diagnostic_group $e) {
    foreach ($e instanceof diagnostic_group ? $e->diagnostics : [$e] as $error) {
        $site = $error->structured();
        $observed[] = [substr($site['path'], strlen("$dir/module/")), $site['start'], $site['end'], $site['message']];
    }
}

$expected = [];
foreach (json_decode(file_get_contents("$dir/compiler.stderr"), true)['diagnostics'] ?? [] as $site) {
    $expected[] = [substr($site['path'], strlen('module/')), $site['start'], $site['end'], $site['message']];
}
sort($expected);
sort($observed);
if ($expected !== $observed) throw new \LogicException('Fact collection and grouped preparation disagree');

function record_fact(array &$facts, string $key, callable $settled, ?callable $resolve = null): void
{
    try {
        $type = $settled();
        if ($type !== null) {
            $facts[$key] = 'prepared';
            return;
        }
    } catch (\LogicException) {
        // Unsettled accessor. Independently resolve this one slot below when possible.
    }
    if ($resolve === null) return;
    try {
        if ($resolve() !== null) $facts[$key] = 'type resolved independently';
    } catch (diagnostic|diagnostic_group|\LogicException) {
        // The inventory reports this slot without claiming positive evidence.
    }
}

function inspect_function(array &$facts, ast_function_declaration $fn, string $id, scope $scope): void
{
    $result = $fn->return_type_reference;
    record_fact($facts, "return $id", $fn->return_type_def(...),
        $result ? fn() => Type_Resolution::signature($result, $scope, $fn, null, true) : null);
    foreach ($fn->parameters as $p) {
        $ref = $p->type_reference;
        $fetch = $ref === null ? null : fn() => $ref->name === 'callback'
            ? Type_Resolution::callback($p, $scope, $fn, $fn, null)
            : Type_Resolution::signature($ref, $scope, $fn, null);
        if ($p instanceof ast_field_parameter) {
            $field = $p->field();
            $owner = $fn->parent;
            $fetch = $field && $owner instanceof ast_record_declaration
                ? fn() => Type_Resolution::storage($field->type_reference, $scope, $owner->namespace, $owner->definition, null)
                : null;
        }
        record_fact($facts, "parameter $id(\$$p->short_name)", $p->type_def(...), $fetch);
    }
}

$out = [];
$traitFields = [];
foreach ($files as $path=>$file) {
    $facts = [];
    foreach ($file->declaration_nodes as $n) {
        if ($n instanceof ast_function_declaration && !$n->is_implicit_entry && !($n->parent instanceof ast_method_owner)) {
            inspect_function($facts, $n, $n->name(), $scope);
        }
        if ($n instanceof ast_constant_declaration && $n->parent instanceof ast_file_node) record_fact($facts, 'constant '.$n->name(), $n->type_def(...));
        if (!$n instanceof ast_method_owner) continue;
        $name = $n->name();
        foreach ($n->methods as $method) inspect_function($facts, $method, "$name::".$method->short_name, $scope);
        if ($n instanceof ast_record_declaration) {
            foreach ($n->fields as $f) {
                $key = "field $name::\$$f->short_name";
                record_fact($facts, $key, $f->type_def(...),
                    fn() => Type_Resolution::storage($f->type_reference, $scope, $n->namespace, $n->definition, null));
                if ($f->trait_origin) {
                    $traitKey = 'field '.$f->trait_origin->name().'::$'.$f->short_name;
                    $traitFields[$traitKey][] = $facts[$key] ?? null;
                }
            }
            foreach ($n->static_properties as $f) record_fact($facts, "field $name::\$$f->short_name", $f->type_def(...));
            foreach ($n->constants as $c) record_fact($facts, "constant $name::$c->short_name", $c->type_def(...));
        } elseif ($n instanceof ast_enum_declaration) {
            foreach ($n->cases as $c) record_fact($facts, "enum case $name::$c->short_name", $n->definition->backing(...));
        }
    }
    foreach ($file->trait_context?->origins ?? [] as $trait) {
        $name = $trait->name();
        foreach ($trait->members as $member) {
            if ($member instanceof ast_function_declaration) inspect_function($facts, $member, "$name::".$member->short_name, $scope);
        }
    }
    $out[substr($path, 0, -4)] = $facts;
}
foreach ($files as $path=>$file) {
    foreach ($file->trait_context?->origins ?? [] as $trait) {
        foreach ($trait->fields as $f) {
            $key = 'field '.$trait->name().'::$'.$f->short_name;
            $uses = $traitFields[$key] ?? [];
            if ($uses && !in_array(null, $uses, true)) {
                $out[substr($path, 0, -4)][$key] = 'type resolved independently';
            }
        }
    }
}
echo json_encode($out, JSON_THROW_ON_ERROR);
