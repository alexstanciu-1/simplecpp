<?php

declare(strict_types=1);
namespace scpp\compiler;

require_once __DIR__ . '/target.php';

/**
 * Own the optional native archive published from a sealed canonical text provider.
 * Stage 3 M15 check the selected archive against the published text layout.
 */
#[Stage(Stage::LLVM_2)]
#[Subject(Subject::RUNTIME)]
#[Responsibilities(Responsibility::TARGET, Responsibility::VERIFICATION)]
#[MigrationPending('M15')]
final class Llvm2_Text_Archive
{
	/** @return array<string,string> */
	private static function formats(): array
	{
		$format = Sdk_Target::descriptor()['object']['format'];
		return [
			'-O1' => "runtime2-text-$format-sections-O1-v1",
			'-O2' => "runtime2-text-$format-sections-O2-v1",
		];
	}

	/** Keep Release IR available to tools that rebuild the bundle for instrumentation. */
	public static function retains_ir(mixed $record): bool
	{
		return is_array($record) && ($record['format'] ?? null) === self::formats()['-O2'];
	}

	/** Read only the optional selection. A scalar-only build does not load the provider. */
	public static function selection(string $optimization): ?string
	{
		$generation = @file_get_contents(self::directory() . '/text.json.sha256');
		if ($generation === false || !preg_match('/^[a-f0-9]{64}$/D', $generation)) return null;
		$file = self::index($generation, $optimization);
		if (!file_exists($file) && !is_link($file)) return null;
		$bytes = !is_link($file) && is_file($file) ? file_get_contents($file) : false;
		if ($bytes === false) throw new \RuntimeException('Invalid canonical text archive selection');
		return $bytes;
	}

	/** Bind the selected artifact to the current sealed provider before committing the LLVM bundle.
	 * @return array{format:string,abi:string,provider:string,sha256:string}
	 */
	public static function pin(string $selection): array
	{
		$record = json_decode($selection, true, flags: \JSON_THROW_ON_ERROR);
		self::path($record);
		return $record;
	}

	/** Verify the installed archive without accepting an application-provided native path. */
	public static function path(mixed $record, ?string $optimization = null): string
	{
		if (!is_array($record) || array_keys($record) !== ['format', 'abi', 'provider', 'sha256']
			|| !in_array($record['format'], self::formats(), true)
			|| ($optimization !== null && $record['format'] !== self::formats()[$optimization])
			|| $record['abi'] !== Llvm2_Target::abi()
			|| $record['provider'] !== Llvm2_Target::text_generation()
			|| !is_string($record['sha256']) || !preg_match('/^[a-f0-9]{64}$/D', $record['sha256'])) {
			throw new \RuntimeException('Incompatible canonical text archive');
		}
		$file = self::artifact($record['sha256']);
		if (is_link($file) || !is_file($file) || @hash_file('sha256', $file) !== $record['sha256']
			|| file_get_contents($file, false, null, 0, 8) !== "!<arch>\n") {
			throw new \RuntimeException('Missing or damaged canonical text archive');
		}
		return $file;
	}

	/** Commit the content-addressed archive before selecting it for this provider generation. */
	public static function publish(string $bytes, string $optimization): string
	{
		$generation = Llvm2_Target::text_generation();
		$digest = hash('sha256', $bytes);
		$record = ['format'=>self::formats()[$optimization], 'abi'=>Llvm2_Target::abi(), 'provider'=>$generation, 'sha256'=>$digest];
		$file = self::artifact($digest);
		Cpp_Publication::write($file, $bytes);
		self::path($record);
		Cpp_Publication::write(self::index($generation, $optimization), json_encode($record, \JSON_THROW_ON_ERROR));
		return $file;
	}

	private static function directory(): string
	{
		return dirname(__DIR__, 2) . '/generated';
	}

	private static function index(string $generation, string $optimization): string
	{
		$suffix = $optimization === '-O1' ? '' : '.O2';
		return self::directory() . "/text-$generation$suffix.native.json";
	}

	private static function artifact(string $digest): string
	{
		return self::directory() . "/text-$digest.a";
	}
}
