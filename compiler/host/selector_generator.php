<?php

declare(strict_types=1);
namespace scpp\compiler;

require_once __DIR__ . '/../boot.php';
require_once __DIR__ . '/../04_analyze/prepare/selector.php';
require_once __DIR__ . '/../04_analyze/prepare/reflection.php';
require_once __DIR__ . '/../05_backend/emit_llvm_2/target.php';
require_once __DIR__ . '/library.php';
require_once __DIR__ . '/native_build.php';
require_once __DIR__ . '/selector_projection_source.php';

/** Read declared project inputs and prepare the schema with the installed compiler. */
final class Selector_Generator
{
	/** @param string[] $arguments Installed generator protocol: inventory and empty staging directory. */
	public static function run(array $arguments): int
	{
		try {
			if (count($arguments) !== 3) throw new \RuntimeException('Expected an inventory and output staging directory');
			[,$inventory,$output] = $arguments;
			$paths = json_decode((string)file_get_contents($inventory), true, flags: \JSON_THROW_ON_ERROR);
			if (!is_array($paths) || !array_is_list($paths) || !array_all($paths, static fn(mixed $path): bool => is_string($path))) {
				throw new \RuntimeException('Invalid declared input inventory');
			}
			self::generate(array_fill_keys($paths, true), $output);
			return 0;
		} catch (\RuntimeException|\JsonException $error) {
			fwrite(\STDERR, 'scpp.selector: ' . $error->getMessage() . "\n");
			return 1;
		}
	}

	/** @param array<string,true> $inputs */
	private static function generate(array $inputs, string $output): void
	{
		$configuration = self::object(self::input($inputs, 'selector.json'));
		$required = ['model','selector','decode','encode','names'];
		if (array_diff($required, array_keys($configuration)) || array_diff(array_keys($configuration), $required)
			|| !is_string($configuration['model']) || !is_string($configuration['selector'])
			|| !$configuration['names'] instanceof \stdClass) throw new \RuntimeException('Invalid selector.json configuration');
		$model = $configuration['model'];
		$selector_path = $configuration['selector'];
		if (!str_ends_with($selector_path, '.phs')) throw new \RuntimeException('Expected a PHP-flavor selector source');
		$selector_source = new source_file($selector_path, self::input($inputs, $selector_path), flavor::php);
		$syntax = (new Source_Frontend())->parse($selector_source);
		$statements = $syntax->main()?->body()->statements ?? [];
		$statement = $statements[0] ?? null;
		if (count($statements) !== 1 || !$statement instanceof ast_return_statement || !$statement->value instanceof ast_field_selector) {
			throw new \RuntimeException('Expected one return of a field selector');
		}

		$scratch = dirname($output) . '/selector-preparation';
		$schema = "$scratch/schema";
		if (!mkdir($schema, 0700, true)) throw new \RuntimeException('Cannot stage the selector schema');
		try {
			self::copy_model($inputs, $model, $schema);
			$facts = dirname(__DIR__) . '/metadata/linux-x86_64.json';
			$config = native_toolchain_configuration::scalar_target(['cxx'=>'clang', 'flags'=>['-O1']], default_collections: true);
			$config->bind_sdk($facts, "$scratch/sdk");
			$config->with_storage(static function () use ($config, $facts, $schema, $scratch, $output, $statement, $configuration): void {
				$build = new Library_Build($config, $facts, "$scratch/dependencies", true, true);
				$target = Native_Target::load($facts);
				$program = (new Program_Frontend())->prepare($build->session($schema, "$scratch/schema-output"), $target);
				$selector = $statement->value;
				$key = $selector->root()->type_key($selector->name);
				$file = array_find($program->files, static fn(ast_file_node $file): bool => isset($file->declarations[$key]));
				if ($file === null) throw new \RuntimeException('Selector root is not declared in the model');
				$nodes = selected_fields($file, $selector, projected_vectors: true);
				$source = new Selector_Projection_Source($nodes, (array)$configuration['names'], $configuration['decode'], $configuration['encode']);
				$projection = $source->render();
				self::verify_source($build, $target, $scratch, $projection);
				Library_Build::write("$output/projection.phs", $projection);
				Library_Build::write("$output/plan.json", json_encode($source->plan(), \JSON_PRETTY_PRINT | \JSON_THROW_ON_ERROR) . "\n");
			});
		} finally {
			self::discard($scratch);
		}
	}

	/** Prepare the generated declarations in an isolated library before publishing generator outputs. */
	private static function verify_source(Library_Build $build, entry_target $target, string $scratch, string $source): void
	{
		$verify = "$scratch/projection";
		if (!mkdir($verify, 0700)) throw new \RuntimeException('Cannot stage the generated projection check');
		Library_Build::write("$verify/projection.phs", $source);
		Library_Build::write("$verify/module.json", json_encode([
			'name'=>'selector-projection-preflight','kind'=>'library','sources'=>['projection.phs'],'general_api'=>true,
			'dependencies'=>['runtime'=>['modules'=>['json']]],
		], \JSON_THROW_ON_ERROR));
		(new Program_Frontend())->prepare($build->session($verify, "$scratch/projection-output"), $target);
	}

	/** Copy only pinned literal schema inputs into the model compiler's discovery root.
	 * @param array<string,true> $inputs
	 */
	private static function copy_model(array $inputs, string $manifest, string $schema): void
	{
		$model = self::object(self::input($inputs, $manifest));
		if (array_diff(array_keys($model), ['name','entry','sources','cpp_namespace'])
			|| !is_string($model['name'] ?? null) || !is_string($model['entry'] ?? null)
			|| !is_array($model['sources'] ?? null) || !array_is_list($model['sources'])
			|| !in_array($model['entry'], $model['sources'], true)
			|| (array_key_exists('cpp_namespace', $model) && !is_string($model['cpp_namespace']))) {
			throw new \RuntimeException('Expected a model manifest with a name, entry and literal PHS sources');
		}
		$directory = dirname($manifest);
		foreach ($model['sources'] as $source) {
			if (!is_string($source) || !self::relative($source) || !str_ends_with($source, '.phs')) {
				throw new \RuntimeException('Expected a literal PHS model source');
			}
			$path = $directory === '.' ? $source : "$directory/$source";
			$contents = self::input($inputs, $path);
			$parent = dirname("$schema/$source");
			if (!is_dir($parent) && !mkdir($parent, 0700, true)) throw new \RuntimeException('Cannot stage the model source');
			Library_Build::write("$schema/$source", $contents);
		}
		Library_Build::write("$schema/module.json", json_encode($model, \JSON_THROW_ON_ERROR));
	}

	/** @param array<string,true> $inputs */
	private static function input(array $inputs, string $path): string
	{
		if (!self::relative($path) || !isset($inputs[$path])) throw new \RuntimeException("Undeclared selector input: $path");
		$real = realpath($path);
		if ($real === false || !str_starts_with($real, getcwd() . '/') || !is_file($real)
			|| ($bytes = @file_get_contents($real)) === false) throw new \RuntimeException("Cannot read declared selector input: $path");
		return $bytes;
	}

	private static function relative(string $path): bool
	{
		return preg_match('~^[A-Za-z0-9_][A-Za-z0-9_.-]*(?:/[A-Za-z0-9_][A-Za-z0-9_.-]*)*$~D', $path) === 1;
	}

	/** @return array<string,mixed> */
	private static function object(string $bytes): array
	{
		$value = json_decode($bytes, flags: \JSON_THROW_ON_ERROR);
		if (!$value instanceof \stdClass) throw new \RuntimeException('Expected a JSON object');
		return (array)$value;
	}

	/** Clean the temporary schema and preflight trees owned by this invocation. */
	private static function discard(string $directory): void
	{
		foreach (new \FilesystemIterator($directory) as $entry) {
			if ($entry->isDir() && !$entry->isLink()) self::discard($entry->getPathname());
			else unlink($entry->getPathname());
		}
		rmdir($directory);
	}
}
