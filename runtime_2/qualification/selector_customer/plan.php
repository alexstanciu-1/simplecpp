<?php
declare(strict_types=1);

namespace scpp\compiler;

[, $compiler, $facts, $model, $selection, $mode] = $argv;
require_once $compiler . '/boot.php';
require_once $compiler . '/04_analyze/prepare/selector.php';
require_once $compiler . '/04_analyze/prepare/reflection.php';

$prepare = static function (compilation_session $session) use ($facts, $selection, $mode): void {
    $projected = $mode === 'projected';
    $program = (new Program_Frontend())->prepare($session, Native_Target::load($facts));
    $file = (new Source_Frontend())->parse(File_Loader::load($selection, flavor::php));
    $selector = $file->main()->body()->statements[0]->value;
    $key = $selector->root()->type_key($selector->name);
    $schema = array_find($program->files, static fn($file): bool => isset($file->declarations[$key]));
    $nodes = $projected ? selected_fields($schema, $selector, projected_vectors: true) : selected_fields($schema, $selector);

    $plan = [];
    foreach ($nodes as $node) {
        $known = [];
        if ($node->type instanceof record_type_definition) {
            foreach (selector_fields_in_order($node->type) as $name => $field) {
                if (!$field->is_private && !$field->is_protected) $known[$name] = $field->required_data_input();
            }
        }
        $plan[] = [
            'path' => $node->path,
            'type' => $node->type->name,
            'sequence' => $node->storage_type instanceof native_sequence_type
                || ($projected && $node->field !== null && selector_sequence_element($node->field, true) !== null),
            'nullable_owner' => $node->shared_handle !== null && !$node->shared_handle->required,
            'children' => $node->children ?: (object)[],
            'known' => $known ?: (object)[],
        ];
    }
    echo json_encode($plan, \JSON_THROW_ON_ERROR | \JSON_PRETTY_PRINT), "\n";
};

if ($mode === 'native') {
    $prepare((new Module_Loader())->load($model . '/module.json'));
    return;
}

require_once $compiler . '/host/library.php';
require_once $compiler . '/host/native_build.php';
require_once $compiler . '/05_backend/emit_llvm_2/target.php';
$work = $model . '/prepared';
mkdir($work);
$config = native_toolchain_configuration::scalar_target(['cxx'=>'clang', 'flags'=>['-O1']], default_collections: true);
$config->bind_sdk($facts, $work);
$config->with_storage(static function () use ($config, $facts, $model, $work, $prepare): void {
    $build = new Library_Build($config, $facts, $work . '/dependencies', true, true);
    $prepare($build->session($model, $work));
});
