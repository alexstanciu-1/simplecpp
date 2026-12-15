<?php
declare(strict_types=1);

use scpp\compiler\{Source_Frontend, source_file, flavor, entry_target, Symbol_Publication,
    Program_Preparation, Declaration_Diagnostics, ast_echo_statement, ast_binary_expression, ast_unary_expression,
    ast_not_expression, ast_assignment_statement, ast_cast_expression, value_conversion,
    diagnostic, diagnostic_group, Lowering_Publication, Scalar_Cpp, Scalar_Llvm,
    structured_function_symbol, scalar_function};

$root = $argv[1];
require $root . '/compiler/boot.php';
require $root . '/compiler/05_backend/lowering/scalars.php';
require $root . '/compiler/05_backend/emit_cpp/unit.php';
require $root . '/compiler/05_backend/emit_llvm/unit.php';

function observed_ast(array $statements, string $kind, bool $prepared): array
{
    $last = $statements[array_key_last($statements)] ?? null;
    $node = match ($kind) {
        'echo' => $last instanceof ast_echo_statement ? $last->values[0] : null,
        'compound' => $last instanceof ast_assignment_statement ? $last : null,
        default => null,
    };
    if ($node === null) return [];
    $facts = ['class' => (new ReflectionClass($node))->getShortName()];
    if (isset($node->operator)) $facts['op'] = $node->operator->name;
    if ($node instanceof ast_not_expression) $facts['op'] = 'logical_not';
    if (!$prepared) return $facts;
    if ($node instanceof scpp\compiler\ast_expression) $facts['type'] = $node->type_def()->name;
    if ($node instanceof ast_binary_expression || $node instanceof ast_assignment_statement) {
        $facts['execution'] = $node->execution_type()->name;
        $facts['left_conversion'] = value_conversion::name($node instanceof ast_binary_expression ? $node->left_conversion : $node->left_conversion());
        $facts['right_conversion'] = value_conversion::name($node instanceof ast_binary_expression ? $node->right_conversion : $node->conversion());
        if ($node instanceof ast_assignment_statement) $facts['write_back'] = value_conversion::name($node->write_back());
    }
    if ($node instanceof ast_cast_expression) $facts['conversion'] = value_conversion::name($node->conversion());
    return $facts;
}

function observe_source(array $case): array
{
    $result = ['case_id' => $case['case_id']];
    $stage = 'parse';
    try {
        $file = new source_file('entry.phs', $case['source'], flavor::php);
        $publication = new Symbol_Publication();
        $ast = (new Source_Frontend())->collect($file, $publication);
        $result['parse'] = 'ok';
        $body = $ast->main()?->optional_body();
        if ($body !== null) $result['parsed_facts'] = observed_ast($body->statements, $case['inspect'], false);
        $stage = 'symbols';
        $symbols = $publication->publish(['entry' => $ast]);
        $errors = Declaration_Diagnostics::program(['entry' => $ast], $symbols);
        if ($errors !== []) throw new diagnostic_group($errors);
        $result['symbols'] = 'ok';
        $stage = 'prepare';
        $entry = Program_Preparation::prepare('entry', ['entry' => $ast], new entry_target(31), $symbols)->entry;
        $result['prepare'] = 'ok';
        $result['prepared_facts'] = observed_ast($entry->body()->statements, $case['inspect'], true);
        $stage = 'lower';
        $units = (new Lowering_Publication($entry))->finish();
        $result['lower'] = 'ok';
    } catch (Throwable $failure) {
        $result[$stage] = ($failure instanceof diagnostic || $failure instanceof diagnostic_group)
            ? 'diagnostic' : 'error';
        $result['message'] = $failure->getMessage();
        $result['error_class'] = $failure::class;
        return $result;
    }
    foreach (['cpp' => new Scalar_Cpp(), 'llvm' => new Scalar_Llvm()] as $backend => $emitter) {
        try {
            foreach ($units['']->symbols as $symbol) {
                if ($symbol instanceof structured_function_symbol) {
                    if ($symbol->abstract) continue;
                    $symbol = $symbol->body;
                }
                if ($symbol instanceof scpp\compiler\lowered_generator) $emitter->generator($symbol);
                elseif ($symbol instanceof scpp\compiler\lowered_destructor) $emitter->destructor($symbol);
                elseif ($symbol instanceof scpp\compiler\structured_record_symbol
                    || $symbol instanceof scpp\compiler\lowered_constant
                    || $symbol instanceof scpp\compiler\lowered_constant_table) continue;
                elseif ($symbol instanceof scpp\compiler\lowered_global) $emitter->storage($symbol);
                else $emitter->function($symbol);
            }
            $output = $emitter->finish();
            if ($emitter instanceof Scalar_Llvm) Scalar_Llvm::runtime_adapters($emitter->runtime_calls);
            if ($output === '') throw new LogicException('Empty backend output');
            $result[$backend] = 'emitted';
        } catch (Throwable $failure) {
            $result[$backend] = 'error';
            $result[$backend . '_message'] = $failure->getMessage();
        }
    }
    return $result;
}

foreach (json_decode(stream_get_contents(STDIN), true, flags: JSON_THROW_ON_ERROR) as $case) {
    $result = observe_source($case);
    echo json_encode($result, JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR), "\n";
}
