<?php

declare(strict_types=1);
namespace scpp\compiler;

require_once __DIR__ . '/llvm_toolchain.php';

/** Own the installed library's IR-only graph and validate its mutable Ninja outputs under the library writer lock. */
final class Llvm_Archive
{
	/**
	 * Use the same qualification and driver options as an installed application, including source dependencies.
	 * @param array<string,string> $objects
	 */
	public static function build(string $dir, array $objects /** array<string,string> */,
		native_toolchain_configuration $config, string $facts): bool
	{
		$cwd = getcwd();
		$facts = realpath($facts);
		if (!$cwd || !$facts || !chdir($dir)) {
			throw new \RuntimeException('Expected LLVM library directory and layout facts');
		}
		try {
			$tools = new llvm_toolchain($config, $facts, $config->sdk);
			return self::archive($objects, $config, $tools);
		}
		finally {
			chdir($cwd);
		}
	}

	/**
	 * A Ninja timestamp alone cannot establish that an object came from this IR under the qualified driver.
	 * @param array<string,string> $objects
	 */
	private static function archive(array $objects /** array<string,string> */,
		native_toolchain_configuration $config, llvm_toolchain $tools): bool
	{
		$windows = DIRECTORY_SEPARATOR === '\\';
		if ($windows) require_once __DIR__ . '/windows_publication.php';
		$quote = $windows ? Windows_Publication::ninja_command(...) : Native_Build::shell(...);
		$lines = [];
		if ($tools->threaded === null) {
			$command = $quote([$tools->driver, ...$tools->flags, '-Qunused-arguments', '-Wno-override-module', '-x', 'ir']);
			$lines = ['rule ir', '  command = ' . $command . ' -c $in -o $out'];
		}
		$keys = [];
		foreach ($objects as $object => $source)
		{
			if (!preg_match('/^[a-f0-9]{64}\.ll$/D', $source) || ($object !== substr($source, 0, -3) . '.o')
				|| is_link($source)) {
				throw new \RuntimeException('Expected generated LLVM library IR');
			}
			$keys[$object] = llvm_toolchain::key([$tools->codegen, $source, llvm_toolchain::digest($source)]);
			if ($tools->threaded === null) {
				$lines[] = "build $object: ir $source";
			}
		}
		$ar = Native_Build::executable(Sdk_Target::descriptor()['object']['format'] === 'elf' ? 'ar' : 'llvm-ar');
		$keys['provider.a'] = llvm_toolchain::key([$keys, $ar, llvm_toolchain::digest($ar)]);
		foreach ($keys as $path => $key)
		{
			if (is_link($path) || is_link("$path.sha256")) {
				throw new \RuntimeException('Unsafe LLVM library output');
			}
			if (is_file($path) && (@file_get_contents("$path.sha256") !== $key . llvm_toolchain::digest($path))) {
				if (!unlink($path)) {
					throw new \RuntimeException('Cannot retire stale LLVM library output');
				}
			}
		}
		$dirty = [];
		if ($tools->threaded !== null)
		{
			foreach ($objects as $object => $source) {
				if (!is_file($object)) {
					$dirty[$source] = $object;
				}
			}
			if ($dirty)
			{
				// Preserve completed siblings under the library lock even if another unit fails.
				$accept = static function(string $temporary, string $object) use ($keys): void
				{
					if (!Llvm_Store::binary($temporary, true)) {
						throw new \RuntimeException('Invalid LLVM library object');
					}
					Cpp_Publication::replace($temporary, $object);
					Cpp_Publication::write("$object.sha256", $keys[$object] . llvm_toolchain::digest($object));
				};
				$tools->threaded->batch($accept, $dirty, $config->jobs);
			}
		}
		$lines[] = 'rule archive';
		$lines[] = $windows ? '  command = ' . $quote([$ar]) . ' rcs $out $in'
			: '  command = rm -f $out.tmp && ' . $quote([$ar]) . ' rcs $out.tmp $in && mv $out.tmp $out';
		$lines[] = 'build provider.a: archive ' . implode(' ', array_keys($objects));
		Cpp_Publication::write('build.ninja', implode("\n", $lines) . "\n");
		$result = Native_Build::execute([$config->ninja, '-j', (string)$config->jobs, 'provider.a'], getcwd());
		if ($result->exit_code !== 0) {
			throw new \RuntimeException($result->stdout . $result->stderr);
		}
		foreach ($keys as $path => $key) {
			if (($path !== 'provider.a') && !Llvm_Store::binary($path, true)) {
				throw new \RuntimeException('Invalid LLVM library object');
			}
			if (($tools->threaded === null) || ($path === 'provider.a')) {
				Cpp_Publication::write("$path.sha256", $key . llvm_toolchain::digest($path));
			}
		}
		return ($dirty !== []) || !str_contains($result->stdout, 'no work to do');
	}
}
