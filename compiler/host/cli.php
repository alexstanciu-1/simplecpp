<?php

declare(strict_types=1);
namespace scpp\compiler;

/** Dispatches compiler commands and presents results or diagnostics at the host command-line boundary. */
final class Compiler_Cli
{
	/**
	 * Inspect complete token or syntax generations; duplicate errors retain complete syntax JSON;
	 * syntax failures produce no partial stdout.
	 *
	 * Return: process exit status 0..2.
	 *
	 * @param string[] $arguments
	 */
	public static function run(array $arguments /** list<string> */): int /** int32 */
	{
		if ((count($arguments) <= 1) || (($arguments[1] ?? null) === '--help')) {
			fwrite(\STDOUT, self::usage());
			return 0;
		}
		$structured = end($arguments) === '--diagnostics=json';
		if ($structured) array_pop($arguments);
		$command = $arguments[1] ?? '';
		if ($command === 'selector-tree') {
			require_once __DIR__ . '/selector.php';
			return Selector_Command::trees(array_slice($arguments,2));
		}
		if (in_array($command, ['program', 'project', 'build', 'selector-writer', 'reflection'], true))
		{
			try {
				if ($command === 'reflection') throw new \RuntimeException(compilation_session::REFLECTION_DISABLED);
				if ($command === 'selector-writer') {
					require_once __DIR__ . '/selector.php';
					return Selector_Command::run($arguments);
				}
				return match ($command) {
					'build' => Program_Command::build($arguments),
					'project' => Program_Command::project($arguments),
					default => Program_Command::run($arguments),
				};
			}
			catch (\RuntimeException $error) {
				self::report_failure($error, $structured);
				return 1;
			}
		}
		if ($command === 'frontend')
		{
			if ((count($arguments) < 3) || (count($arguments) > 4)) {
				fwrite(\STDERR, self::usage());
				return 2;
			}
			try {
				$result = Frontend_Service::request($arguments[2], $arguments[3] ?? 'frontend');
				fwrite(\STDOUT, json_encode($result, \JSON_THROW_ON_ERROR | \JSON_PRETTY_PRINT) . "\n");
				return 0;
			}
			catch (\RuntimeException $error) {
				self::report_failure($error, $structured);
				return 1;
			}
		}
		$required = match ($command) {
			'tokens', 'parse', 'collect' => 4,
				'prepare' => 5,
				'cpp' => 6,
				default => 0,
		};
		if (count($arguments) !== $required) {
			fwrite(\STDERR, self::usage());
			return 2;
		}
		$flavor = flavor::tryFrom($arguments[2]);
		if ($flavor === null) {
			fwrite(\STDERR, "Flavor must be cpp, php, js or py\n");
			return 2;
		}
		try
		{
			if (in_array($command, ['collect', 'prepare', 'cpp'], true)) {
				return self::compile($arguments, $flavor);
			}
			if ($arguments[1] === 'parse')
			{
				require_once __DIR__ . '/syntax.php';
				$file = (new Source_Frontend())->parse_file($arguments[3], $flavor);
				fwrite(\STDOUT, json_encode(Syntax_Inspection::file($file), \JSON_THROW_ON_ERROR | \JSON_PRETTY_PRINT)
					. "\n");
				if ($file->diagnostics !== []) {
					throw new diagnostic_group($file->diagnostics);
				}
				return 0;
			}
			$list = (new Source_Frontend())->scan_file($arguments[3], $flavor);
			$rows = [];
			foreach ($list->tokens as $index => $token) {
				// Hex is lossless even when quoted source contains non-UTF-8 bytes.
				$rows[] = ['kind' => $token->kind->label(), 'offset' => $token->offset, 'length' => $token->length,
					'text_hex' => bin2hex($list->text_at($index))];
			}
			fwrite(\STDOUT, json_encode(['flavor' => $flavor->value, 'tokens' => $rows],
					\JSON_THROW_ON_ERROR | \JSON_PRETTY_PRINT)
				. "\n");
			return 0;
		}
		catch (\RuntimeException $error) {
			self::report_failure($error, $structured);
			return 1;
		}
	}

	/** Keep human-readable diagnostics by default and serialize each collected error separately on request. */
	private static function report_failure(\RuntimeException $error /** Exception */, bool $structured): void
	{
		if (!$structured) {
			fwrite(\STDERR, ($error instanceof compiler_diagnostic ? $error->diagnostic_text() : $error->getMessage()) . "\n");
			return;
		}
		$items = $error instanceof diagnostic_group ? $error->diagnostics : [$error];
		$records = array_map(static fn($item): array => $item instanceof diagnostic ? $item->structured()
			: ['path'=>null, 'start'=>null, 'end'=>null, 'severity'=>'error', 'message'=>$item->getMessage()], $items);
		fwrite(\STDERR, json_encode(['diagnostics'=>$records], \JSON_THROW_ON_ERROR | \JSON_INVALID_UTF8_SUBSTITUTE) . "\n");
	}

	/** Provide the command synopsis used by help and usage-error responses. */
	private static function usage(): string
	{
		return "Append --diagnostics=json for structured compiler errors on stderr.\n"
			. "Usage: php main.php <tokens|parse|collect> <cpp|php|js|py> <file>\n"
			. "       php main.php selector-tree <selection.phs> [...]\n"
			. "       php main.php selector-writer <flavor|project> <model|module> <facts.json> <catalog> <selection.phs> [...] [--bundle=<generated-dir>]\n"
			. "       php main.php frontend <app-dir> [status|stop]\n"
			. "       php main.php prepare <flavor> <file> <native-facts.json>\n"
			. "       php main.php cpp <flavor> <file> <native-facts.json> <output.cpp>\n"
			. "       php main.php build <module> <facts.json> <generated-dir> <native-dir> <toolchain.json> [--ir-cpp|--ir-llvm] [--native-model=NAME ...] [--optimize-function=NAME ...]\n"
			. "       php main.php project <module-dir|module.json> <facts.json> <output-dir> [--native-reference] [--force] [--ir-cpp|--ir-llvm] [--native-model=NAME ...] [--optimize-function=NAME ...]\n"
			. "       php main.php program <root> <entry-relative> <facts.json> <output-dir> <flavor> <source-relative> [...] [--ir-cpp]\n";
	}

	/**
	 * Keep stage inspection separate from the final, complete C++ file publication.
	 *
	 * Return: exit status.
	 *
	 * @param string[] $arguments
	 */
	private static function compile(array $arguments /** list<string> */, flavor $flavor): int /** int32 */
	{
		$source = File_Loader::load($arguments[3], $flavor);
		$collection = (new Source_Frontend())->collect($source);
		if ($arguments[1] === 'collect') {
			require_once __DIR__ . '/compilation.php';
			$data = Compilation_Inspection::collection($collection);
		}
		else
		{
			$target = Native_Target::load($arguments[4]);
			$program = (new Preparation())->prepare($collection, $target);
			if ($arguments[1] === 'prepare') {
				require_once __DIR__ . '/compilation.php';
				$data = Compilation_Inspection::program($program);
			}
			else
			{
				$output = $arguments[5];
				if ((realpath($output) === realpath($arguments[3]))
					|| (realpath($output) === realpath($arguments[4]))) {
					throw new \RuntimeException('Output must not replace an input file');
				}
				require_once __DIR__ . '/../05_backend/emit_cpp/program.php';
				$text = Lowered_Cpp_Program::standalone($program);
				Cpp_Publication::write($output, $text);
				$data = ['output' => $output];
			}
		}
		fwrite(\STDOUT, json_encode($data, \JSON_THROW_ON_ERROR | \JSON_PRETTY_PRINT) . "\n");
		if ($collection->diagnostics !== []) {
			throw new diagnostic_group($collection->diagnostics);
		}
		return 0;
	}

}
