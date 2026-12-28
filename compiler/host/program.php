<?php

declare(strict_types=1);
namespace scpp\compiler;

/** Project and build flags in command-line order. */
final class program_options
{
	public private(set) bool $force;
	public private(set) bool $llvm;
	/** @var string[] */
	public private(set) array $functions /** list<string> */;

	/** @param string[] $functions @param string[] $models */
	public function __construct(bool $force, array $functions /** list<string> */, public private(set) array $models /** list<string> */ = [], bool $llvm = true, public private(set) bool $reference = false)
	{
		$this->force = $force;
		$this->llvm = $llvm;
		$this->functions = $functions;
	}
}

/** Adapts the program CLI arguments into source inventory, preparation, emission and bundle publication. */
final class Program_Command
{
	/**
	 * Emit and build in this PHP process; source-only project/program commands retain their existing contract.
	 * @param string[] $arguments
	 */
	public static function build(array $arguments /** list<string> */): int /** int32 */
	{
		$options = self::options(array_slice($arguments, 7));
		if (count($arguments) < 7 || $options === null || $options->force || ($options->llvm && $options->models)) {
			fwrite(\STDERR, "Usage: php main.php build <module> <facts.json> <generated-dir> <native-dir> <toolchain.json> [--ir-cpp|--ir-llvm] [--native-model=NAME ...] [--optimize-function=NAME ...]\n");
			return 2;
		}
		require_once __DIR__ . '/native_build.php';
		$config = Native_Build::configuration($arguments[6], $options->llvm);
		$result = self::compile($arguments[2], $arguments[3], $arguments[4], $arguments[5], $options, $config);
		if ($result instanceof project_build_report) {
			self::report($result);
			return $result->native->process->exit_code === 0 ? 0 : 1;
		}
		fwrite(\STDOUT, json_encode($result, \JSON_THROW_ON_ERROR | (isset($result['native']) ? \JSON_PRETTY_PRINT : 0)) . "\n");
		return 0;
	}

	/** One SDK binding and dependency session for internal and public consumers.
	 * @return array<string,mixed>|project_build_report|null
	 */
	public static function compile(string $path, string $facts, string $generated, string $native, program_options $options,
		native_toolchain_configuration $config, bool $check = false, bool $installed_library_fields = false): array|project_build_report|null
	{
		require_once __DIR__ . '/library.php';
		$config->bind_sdk($facts, $native);
		return $config->with_storage(static function () use ($path, $facts, $generated, $native, $options, $config, $check, $installed_library_fields) {
			$libraries = new Library_Build($config, $facts, $generated . '/dependencies', $options->llvm, $installed_library_fields);
			$session = $libraries->session($path, $generated);
			if ($check) {
				(new Program_Frontend())->prepare($session, Native_Target::load($facts));
				return null;
			}
			if ($session->type_availability->library !== null) {
				if ($options->models || $options->functions) throw new \RuntimeException('Library builds do not accept application optimizations');
				return $libraries->publish($session, $generated, $native);
			}
			if ($options->llvm) {
				require_once __DIR__ . '/llvm_build.php';
				$report = Project_Compiler::llvm_report($path, $facts, $generated, false, $options->functions, $session,
					$config->runtime_text_archive);
				$fields = $report->fields(json_changes: true);
				$fields['native'] = Llvm_Build::run($generated, $native, $config, $facts, $report->llvm_identity, $config->sdk);
				return $fields;
			}
			Native_Build::check_dependencies($session);
			$report = (new Project_Compiler(native_models: $options->models))->project_report($session, $facts, $generated, false, $options->functions);
			return $report->with_native(Native_Build::report($generated, $native, $config));
		});
	}

	/**
	 * Load an on-disk module graph and emit compiler units plus external native inputs.
	 *
	 * Return: process exit status.
	 *
	 * @param string[] $arguments
	 */
	public static function project(array $arguments /** list<string> */): int /** int32 */
	{
		$options = self::options(array_slice($arguments, 5), true);
		if (count($arguments) < 5 || $options === null || ($options->llvm && $options->models)) {
			fwrite(\STDERR,
				"Usage: php main.php project <module-dir|module.json> <facts.json> <output-dir> [--native-reference] [--force] [--ir-cpp|--ir-llvm] [--native-model=NAME ...] [--optimize-function=NAME ...]\n");
			return 2;
		}
		require_once __DIR__ . '/library.php';
		return Library_Build::with_project($arguments[2], $arguments[4], $arguments[3], $options->llvm,
			static function (compilation_session $session) use ($arguments, $options): int {
				if ($options->llvm) {
					return self::report(Project_Compiler::llvm_report($arguments[2], $arguments[3], $arguments[4], $options->force, $options->functions, $session));
				}
				return self::report((new Project_Compiler(native_models: $options->models))->project_report($session, $arguments[3],
					$arguments[4], $options->force, $options->functions));
			}, $options->reference);
	}

	/** Parse optional body selections shared by both project entry points.
	 * @param string[] $flags
	 */
	private static function options(array $flags /** list<string> */, bool $project = false): ?program_options
	{
		$force = $reference = false;
		$functions = $models = [];
		$llvm = null;
		foreach ($flags as $flag) {
			if ($flag === '--force' && !$force) $force = true;
			elseif ($flag === '--native-reference' && !$reference && $project) $reference = true;
			elseif ($flag === '--ir-llvm' && $llvm === null) $llvm = true;
			elseif ($flag === '--ir-cpp' && $llvm === null) $llvm = false;
			elseif (str_starts_with($flag, '--native-model=') && ($name = substr($flag, strlen('--native-model='))) !== '') $models[] = $name;
			elseif (str_starts_with($flag, '--optimize-function=') && ($name = substr($flag, strlen('--optimize-function='))) !== '') $functions[] = $name;
			else return null;
		}
		return new program_options($force, $functions, $models, $llvm ?? true, $reference);
	}

	/**
	 * Explicit CLI inventory is a bounded input adapter, not a project-config or discovery system.
	 *
	 * Return: process exit status.
	 *
	 * @param string[] $arguments
	 */
	public static function run(array $arguments /** list<string> */): int /** int32 */
	{
		if (count($arguments) % 2 === 1 && end($arguments) === '--ir-cpp') {
			array_pop($arguments);
		}
		if ((count($arguments) < 8) || (((count($arguments) - 6) % 2) !== 0)) {
			fwrite(\STDERR,
				"Usage: php main.php program <root> <entry-relative> <facts.json> <output-dir> <flavor> <source-relative> [...] [--ir-cpp]\n");
			return 2;
		}
		$requests = [];
		for ($index = 6; $index < count($arguments); $index += 2)
		{
			$flavor = flavor::tryFrom($arguments[$index]);
			if ($flavor === null) {
				throw new \RuntimeException('Flavor must be cpp, php, js or py');
			}
			$path = $arguments[$index + 1];
			Program_Loader::require_relative($path);
			if (isset($requests[$path])) {
				throw new \RuntimeException('Duplicate source inventory entry: ' . $path);
			}
			$requests[$path] = $flavor;
		}
		$session = Program_Loader::inventory($arguments[2], $arguments[3], $requests);
		return self::report((new Project_Compiler())->compile_report($session, $arguments[4], $arguments[5]));
	}

	/**
	 * Host presentation is separate from compilation and remains compatible with existing CLI
	 * consumers.
	 *
	 * $result: compilation report.
	 * Return: process exit status.
	 */
	private static function report(project_build_report $result): int /** int32 */
	{
		fwrite(\STDOUT, json_encode($result->fields(json_changes: true), \JSON_THROW_ON_ERROR | \JSON_PRETTY_PRINT) . "\n");
		return 0;
	}
}
