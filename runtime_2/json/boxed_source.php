<?php

declare(strict_types=1);
namespace scpp\compiler;

/** Prepare one authored JSON codec for each boxed family's access rules. */
final class Boxed_Json_Source
{
	public static function prepare(string $destination, string $clang, bool $qualification = false): void
	{
		if (!inline_box_type_definition::has_private_json_probe()) throw new \LogicException('Expected an opt-in boxed JSON SDK');
		if (!is_dir($destination) && !mkdir($destination, recursive: true)) throw new \RuntimeException("Cannot prepare $destination");
		$target = Llvm2_Target::facts()['triple'];
		$locale = Llvm2_Target::json_locale();
		$free = match ($locale['free_result']) {
			'void' => 'void',
			'i32' => 'int',
			default => throw new \LogicException('Unqualified JSON locale disposal'),
		};
		$headers = Sdk_Target::driver_flags(true);
		if (Sdk_Target::descriptor()['object']['format'] === 'coff') $headers[] = '-ffreestanding';
		$abi = Native_Build::execute([$clang, ...$headers, "--target=$target",
			'-std=c17', '-Wall', '-Wextra', '-Werror', '-DSCPP_JSON_NUMERIC_MASK=' . $locale['numeric_mask'],
			'-DSCPP_JSON_FREE_RESULT=' . $free, '-fsyntax-only', __DIR__ . '/boxed_number_abi.c'], $destination);
		if ($abi->exit_code !== 0) throw new \RuntimeException("Incompatible JSON decimal ABI\n" . $abi->stderr);

		$files = ['document_number.phs', 'document_string.phs', 'document_lexical.phs'];
		if (!$qualification) array_push($files, 'writer.phs', 'publication_text.phs');
		foreach ($files as $file) Library_Build::write("$destination/$file", file_get_contents(__DIR__ . "/$file"));

		$reader = file_get_contents(__DIR__ . '/boxed_reader.phs.in');
		foreach (['mixed' => 'json_boxed_probe', 'dynamic' => 'json_dynamic_probe'] as $family => $probe) {
			$namespace = $qualification ? $probe : "json_boxed_$family";
			$suffix = $family === 'mixed' ? '' : '_dynamic';
			$inspect = $qualification ? <<<PHS
export function inspect($family \$value, bool \$bits): int {
    return \\json_boxed_inspect$suffix(\$value,\$bits);
}
PHS : '';
			$file = "boxed_reader_$family.phs";
			Library_Build::write("$destination/$file", strtr($reader, [
				'@NAMESPACE@'=>$namespace, '@BOXED_FAMILY@'=>$family, '@BOXED_SUFFIX@'=>$suffix, '@INSPECT@'=>$inspect,
			]));
			$files[] = $file;
			if (!$qualification) {
				$writer = "boxed_writer_$family.phs";
				Library_Build::write("$destination/$writer", strtr(file_get_contents(__DIR__ . '/boxed_writer.phs.in'),
					['@NAMESPACE@'=>$namespace, '@FAMILY@'=>$family, '@SUFFIX@'=>$suffix,
						'@PUBLICATION@'=>$family === 'mixed' ? self::publication_export() : '']));
				$files[] = $writer;
			}
		}
		$name = $qualification ? 'boxed-json-proof' : 'runtime-json';
		Library_Build::write("$destination/module.json", json_encode([
			'name'=>$name, 'kind'=>'library', 'general_api'=>true, 'sources'=>$files,
		], JSON_THROW_ON_ERROR));
	}
	/** Publish the formatted mode only for the existing mixed entry point. */
	private static function publication_export(): string
	{
		return <<<'PHS'
export function encode_publication(mixed $value): result<string> {
    return encode_box($value, true);
}
PHS;
	}

}
