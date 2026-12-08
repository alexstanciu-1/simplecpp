<?php

declare(strict_types=1);
namespace scpp\compiler;

require_once __DIR__ . '/../04_analyze/prepare/selector.php';
require_once __DIR__ . '/../04_analyze/prepare/reflection.php';
require_once __DIR__ . '/../05_backend/cpp/selector_writer.php';

/** Build a native selector catalog against the target used to compile its model. */
final class Selector_Command
{
	/** Return a versioned syntax tree for each catalog file, preserving occurrences and byte spans. @param list<string> $paths */
	public static function trees(array $paths /** list<string> */): int
	{
		if ($paths === []) {
			fwrite(\STDERR, "Expected selector files\n");
			return 2;
		}
		$frontend = new Source_Frontend();
		$files = [];
		$status = 0;
		foreach ($paths as $path) {
			$row = ['path'=>$path, 'tree'=>null, 'diagnostics'=>[]];
			try {
				$file = $frontend->parse_file($path, flavor::php);
				if ($file->diagnostics !== []) throw new diagnostic_group($file->diagnostics);
				$statements = $file->main()?->body()->statements ?? [];
				$expr = count($statements) === 1 && $statements[0] instanceof ast_return_statement ? $statements[0]->value : null;
				if (!$expr instanceof ast_field_selector || count($file->declaration_nodes) > 1) {
					throw new diagnostic($file->tokens->source, 0, 'Expected return Type::{fields};');
				}
				$nodes = [];
				foreach ($expr->fields as $occurrence) {
					$token = $file->tokens->tokens[$occurrence->token];
					$nodes[] = ['name'=>$file->tokens->text_at($occurrence->token), 'parent'=>$occurrence->parent,
						'start'=>$token->offset, 'end'=>$token->offset + $token->length];
				}
				$row['tree'] = ['root'=>$expr->name, 'start'=>$expr->byte_start(), 'end'=>$expr->byte_end(), 'nodes'=>$nodes];
			} catch (\RuntimeException $error) {
				$status = 1;
				foreach ($error instanceof diagnostic_group ? $error->diagnostics : [$error] as $item) {
					$row['diagnostics'][] = $item instanceof diagnostic ? $item->structured()
						: ['path'=>$path, 'start'=>null, 'end'=>null, 'severity'=>'error', 'message'=>$item->getMessage()];
				}
			}
			$files[] = $row;
		}
		fwrite(\STDOUT, json_encode(['version'=>1,'files'=>$files], \JSON_THROW_ON_ERROR | \JSON_INVALID_UTF8_SUBSTITUTE) . "\n");
		return $status;
	}

	/** Publish only after all catalog entries pass preparation.
	 * @param string[] $args
	 */
	public static function run(array $args /** list<string> */): int
	{
		$flavor = flavor::tryFrom($args[2] ?? '');
		$reflection_only = $args[1] === 'reflection';
		$bundle = null;
		if (!$reflection_only && str_starts_with(end($args), '--bundle=')) {
			$bundle = substr(array_pop($args), strlen('--bundle='));
			if ($bundle === '') throw new \RuntimeException('Expected selector model bundle directory');
		}
		$attribute = null;
		$option = '--require-one=';
		if ($reflection_only && str_starts_with(end($args), $option)) {
			$attribute = substr(array_pop($args), strlen($option));
		}
		if (($attribute !== null && !isset($args[5])) || ($reflection_only ? (count($args) < 5 || count($args) > 7) : count($args) < 7) || ($flavor === null && $args[2] !== 'project')) {
			if ($reflection_only) fwrite(\STDERR, "Usage: php main.php reflection <flavor|project> <model|module> <facts.json> [module [group] [--require-one=attribute.name]]\n");
			else fwrite(\STDERR, "Usage: php main.php selector-writer <flavor|project> <model|module> <facts.json> <catalog> <selection.phs> [...] [--bundle=<generated-dir>]\n");
			return 2;
		}
		$frontend = new Source_Frontend();
		$target = Native_Target::load($args[4]);
		$namespace = 'App';
		if ($args[2] === 'project') {
			$session = (new Module_Loader())->load($args[3]);
			$schemas = (new Program_Frontend())->prepare($session, $target)->files;
			$namespace = $session->cpp_namespace;
		} else {
			$schemas = [$frontend->prepare(File_Loader::load($args[3], $flavor), $target)->file];
		}
		if (!($session->reflection ?? false)) Reflection_Preparation::bind($schemas);
		if ($reflection_only) {
			$header = Model_Reflection::support();
			$prefix = $namespace === '' ? '::' : '::' . $namespace . '::';
			$models = [];
			foreach ($schemas as $schema) foreach ($schema->declarations as $decl) {
				if ($decl instanceof ast_record_declaration && $decl->is_data) $models[$decl->definition->name] = $decl->definition;
			}
			ksort($models, SORT_STRING);
			foreach ($models as $model) $header .= Model_Reflection::emit($model,$prefix);
			if (isset($args[5])) {
				require_once __DIR__ . '/../05_backend/cpp/metadata_visit.php';
				$entry = $attribute === null ? null : Reflection_Preparation::require_one($models,$args[5],$attribute);
				$header .= Metadata_Visit::emit($models,$prefix,$args[5],$args[6] ?? null,$entry);
			}
			fwrite(\STDOUT,$header);
			return 0;
		}
		$name = $args[5];
		if (!preg_match('/^[A-Za-z][A-Za-z0-9_]*$/D', $name)) throw new \RuntimeException('Invalid selector catalog name');
		$selections = [];
		foreach (array_slice($args, 6) as $path) {
			$alias = pathinfo($path, PATHINFO_FILENAME);
			if (isset($selections[$alias])) throw new \RuntimeException('Duplicate selector name: ' . $alias);
			$file = $frontend->parse(File_Loader::load($path, flavor::php));
			$statements = $file->main()->body()->statements;
			$expression = count($statements) === 1 && $statements[0] instanceof ast_return_statement ? $statements[0]->value : null;
			if (!($expression instanceof ast_field_selector)) throw new \RuntimeException($path . ': expected return Type::{fields};');
			$key = $expression->root()->type_key($expression->name);
			foreach ($schemas as $schema) {
				if (!isset($schema->declarations[$key])) continue;
				$selections[$alias] = selected_fields($schema, $expression);
				continue 2;
			}
			throw new diagnostic($expression->source(), $expression->byte_start(), 'Expected a record selector root');
		}
		ksort($selections, SORT_STRING);
		$headers = [];
		if ($bundle !== null) {
			$manifest = Cpp_Bundle::with_reader($bundle, static fn(bool $present): ?cpp_manifest_contents => $present ? Cpp_Bundle::read($bundle) : null);
			if (!isset($manifest->document['artifact_names'])) throw new \RuntimeException('Expected a published model bundle with artifact names: ' . $bundle);
			$headers = array_intersect($manifest->document['artifact_names'], $manifest->headers);
		}
		fwrite(\STDOUT, Selector_Writer::emit($selections, $name, $namespace, $headers));
		return 0;
	}
}
