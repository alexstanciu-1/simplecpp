<?php

declare(strict_types=1);
namespace scpp\compiler;

require_once __DIR__ . '/path.php';

/** Qualify native Win64 Clang IR jobs and the static MSVC C startup selected by LLD. */
final class Llvm_Coff
{
	private const TRIPLE = 'x86_64-pc-windows-msvc19.33.0';
	private const LAYOUT = 'e-m:w-p270:32:32-p271:32:32-p272:64:64-i64:64-i128:128-f80:128-n8:16:32:64-S128';
	private const PROBE = "define i32 @main() { ret i32 0 }\n";
	private const STARTUP = ['libcmt.lib', 'oldnames.lib', 'libvcruntime.lib', 'libucrt.lib', 'kernel32.lib', 'uuid.lib'];

	/** Check the COFF header and section table, including the PE32+ wrapper for an executable. */
	public static function binary(string $path, bool $object, bool $dll = false): bool
	{
		if (!is_file($path) || is_link($path)) return false;
		$file = @fopen($path, 'rb');
		if ($file === false) return false;
		try {
			$offset = 0;
			if (!$object) {
				$dos = fread($file, 64);
				if ($dos === false || strlen($dos) !== 64 || !str_starts_with($dos, 'MZ')) return false;
				$offset = unpack('V', $dos, 60)[1];
				if ($offset < 64 || fseek($file, $offset) !== 0 || fread($file, 4) !== "PE\0\0") return false;
				$offset += 4;
			}
			$header = fread($file, 20);
			if ($header === false || strlen($header) !== 20) return false;
			$info = unpack('vmachine/vsections/x12/voptional/vflags', $header);
			if ($info['machine'] !== 0x8664 || !$info['sections'] || (bool)($info['flags'] & 0x2000) !== $dll
				|| $offset + 20 + $info['optional'] + 40 * $info['sections'] > fstat($file)['size']) return false;
			if ($object) return $info['optional'] === 0 && !($info['flags'] & 2);
			return ($info['flags'] & 2) !== 0 && $info['optional'] >= 112 && fread($file, 2) === "\x0b\x02";
		}
		finally {
			fclose($file);
		}
	}

	/** Resolve only the DLLs of a selected, installed provider and bind its import archive.
	 * @param list<string> $archives
	 * @return array<string,array{string,string}>
	 */
	public static function runtime_files(string $role, array $archives): array
	{
		$target = Sdk_Target::descriptor();
		$names = $target['runtime_dlls'][$role] ?? throw new \RuntimeException('Unknown Windows DLL service');
		$module = substr($target['static_companions'][$role], strlen('runtime-'));
		$root = dirname(__DIR__, 2) . '/runtime_2/' . $module;
		$pin = json_decode(file_get_contents("$root/module.json"), true, flags: JSON_THROW_ON_ERROR)['publication'] ?? null;
		if (!is_string($pin) || !preg_match('/^[a-f0-9]{64}$/D', $pin)) throw new \RuntimeException('Invalid Windows DLL generation');
		$directory = "$root/$pin";
		$receipt = "$directory/runtime-dlls.json";
		if (!Host_Path::is_canonical($receipt)) throw new \RuntimeException('Missing Windows DLL receipt');
		$data = json_decode(file_get_contents($receipt), true, flags: JSON_THROW_ON_ERROR);
		$hash = $data['archive_sha256'] ?? null;
		$rows = $data['files'] ?? null;
		if (($data['format'] ?? null) !== 'runtime-2-dlls-v1' || !is_string($hash) || !preg_match('/^[a-f0-9]{64}$/D', $hash)
			|| !is_array($rows) || !array_is_list($rows) || count($rows) !== count($names) || array_column($rows, 'name') !== $names) {
			throw new \RuntimeException('Invalid Windows DLL receipt');
		}
		$archive = "$directory/$hash.a";
		if (!Host_Path::is_canonical($archive) || !in_array(realpath($archive), array_map('realpath', $archives), true)
			|| hash_file('sha256', $archive) !== $hash) throw new \RuntimeException('Mismatched Windows import archive');
		$files = [];
		foreach ($rows as $item) {
			$name = $item['name'];
			$file = "$directory/$name";
			if (!Host_Path::is_canonical($file) || !self::binary($file, false, true)
				|| hash_file('sha256', $file) !== ($item['sha256'] ?? null)) throw new \RuntimeException("Invalid Windows runtime DLL: $name");
			$files[$name] = [$file, $item['sha256']];
		}
		return $files;
	}

	public static function manifest(): string
	{
		return dirname(__DIR__, 2) . '/runtime_2/platform/windows/utf8.manifest';
	}

	/** Prefer a configured x64 developer prompt. Otherwise locate the installed VS and Windows Kits.
	 * @return string[]
	 */
	private static function library_paths(): array /** list<string> */
	{
		$paths = [];
		$lib = (string)getenv('LIB');
		if ($lib !== '') {
			foreach (explode(';', $lib) as $path) {
				if ($path !== '' && is_dir($path)) $paths[] = $path;
			}
		} else {
			$programs = (string)getenv('ProgramFiles(x86)');
			$where = "$programs/Microsoft Visual Studio/Installer/vswhere.exe";
			if (!is_file($where)) throw new \RuntimeException('Expected VS C++ x64 tools or a configured LIB');
			$installation = trim(self::invoke([$where, '-latest', '-products', '*', '-requires',
				'Microsoft.VisualStudio.Component.VC.Tools.x86.x64', '-property', 'installationPath', '-utf8'])->stdout);
			$version = trim((string)@file_get_contents("$installation/VC/Auxiliary/Build/Microsoft.VCToolsVersion.default.txt"));
			if (!$installation || !preg_match('/^\d+\.\d+\.\d+$/D', $version)) throw new \RuntimeException('Missing MSVC x64 tools');
			$paths[] = "$installation/VC/Tools/MSVC/$version/lib/x64";
			$kits = glob("$programs/Windows Kits/10/Lib/10.*", \GLOB_ONLYDIR) ?: [];
			rsort($kits, \SORT_NATURAL);
			foreach ($kits as $kit) {
				if (is_file("$kit/ucrt/x64/libucrt.lib") && is_file("$kit/um/x64/kernel32.lib")) {
					$paths[] = "$kit/ucrt/x64";
					$paths[] = "$kit/um/x64";
					break;
				}
			}
		}
		return $paths;
	}

	/** Locate headers from the installed startup library versions when running outside a VS prompt.
	 * @return string[]
	 */
	public static function header_flags(): array /** list<string> */
	{
		// Cap the SDK declarations even in a developer prompt with a newer Kit.
		$versions = Sdk_Target::descriptor()['header_versions'] ?? [];
		$flags = [];
		foreach (['WINVER' => 4, '_WIN32_WINNT' => 4, 'NTDDI_VERSION' => 8] as $macro => $digits) {
			$value = $versions[$macro] ?? null;
			if (!is_string($value) || !preg_match('/^0x[0-9A-F]{' . $digits . '}$/D', $value)) {
				throw new \RuntimeException("Invalid Windows SDK header version for $macro");
			}
			$flags[] = "-D$macro=$value";
		}
		if ((string)getenv('INCLUDE') !== '') return $flags;
		$startup = self::startup(self::library_paths());
		$vc = dirname($startup['libcmt.lib'], 3) . '/include';
		$kit = dirname($startup['libucrt.lib'], 5) . '/Include/' . basename(dirname($startup['libucrt.lib'], 3));
		foreach ([$vc, "$kit/ucrt", "$kit/shared", "$kit/um"] as $path) {
			if (!is_dir($path)) throw new \RuntimeException("Missing Windows C headers at $path");
			array_push($flags, '-isystem', $path);
		}
		if (is_dir("$kit/winrt")) array_push($flags, '-isystem', "$kit/winrt");
		return $flags;
	}

	/** @return string[] */
	public static function link_flags(): array /** list<string> */
	{
		$paths = self::library_paths();
		$flags = ['-fuse-ld=lld', '-Xlinker', '/manifest:embed', '-Xlinker', '/manifestinput:' . self::manifest()];
		foreach (array_unique(array_map('dirname', self::startup($paths))) as $dir) $flags[] = '-L' . $dir;
		return $flags;
	}

	/** Look up a companion already covered by the qualified C startup receipt. */
	public static function startup_library(string $name): string
	{
		return self::startup(self::library_paths())[$name] ?? throw new \RuntimeException('Unknown SDK startup library');
	}

	/** Resolve only imports of the selected services beside the SDK startup libraries.
	 * @param string[] $roles
	 * @return string[]
	 */
	public static function imports(array $roles /** list<string> */): array /** list<string> */
	{
		$bindings = Sdk_Target::descriptor()['import_libraries'] ?? [];
		$paths = self::library_paths();
		$files = [];
		foreach ($roles as $role) {
			if (!is_string($role) || !isset($bindings[$role])) throw new \RuntimeException('Unknown SDK import service');
			foreach ($bindings[$role] as $name) {
				foreach ($paths as $path) {
					if (is_file("$path/$name") && ($file = realpath("$path/$name")) !== false) {
						$files[$name] = $file;
						continue 2;
					}
				}
				throw new \RuntimeException("Missing SDK import library: $name");
			}
		}
		return array_values($files);
	}

	/** @param string[] $paths
	 * @return array<string,string>
	 */
	private static function startup(array $paths /** list<string> */): array /** array<string,string> */
	{
		$result = [];
		foreach (self::STARTUP as $name) {
			foreach ($paths as $dir) {
				if (is_file("$dir/$name") && ($path = realpath("$dir/$name")) !== false) {
					$result[$name] = $path;
					continue 2;
				}
			}
			throw new \RuntimeException("Missing x64 MSVC or Windows SDK startup library: $name");
		}
		return $result;
	}

	/** @param string[] $flags
	 * @param string[] $link
	 * @return array{string,bool,string,array<string,mixed>}
	 */
	public static function qualify(string $driver, array $flags /** list<string> */, array $link /** list<string> */,
		string $cache, string $abi, string $linker): array /** array{string,bool,string,array<string,mixed>} */
	{
		clearstatcache(true);
		foreach (['CCC_OVERRIDE_OPTIONS', 'CL', '_CL_', 'LINK', '_LINK_'] as $name) {
			if ((string)getenv($name) !== '') throw new \RuntimeException("Unsupported LLVM driver environment: $name");
		}
		$command = [$driver, ...$flags, '-Qunused-arguments', '-Wno-override-module', '-x', 'ir', '-'];
		$plan = str_replace("\r\n", "\n", self::invoke([...$command, ...$link, '-###'])->stderr);
		preg_match_all('/^ +"([^"]+)" (.*)$/m', $plan, $jobs, \PREG_SET_ORDER);
		if (count($jobs) !== 2 || !str_starts_with($plan, 'clang version ')
			|| !str_contains($plan, "\nTarget: " . self::TRIPLE . "\n")
			|| !str_starts_with($jobs[0][2], '"-cc1" "-triple" "' . self::TRIPLE . '"')
			|| str_contains($jobs[0][2], '"-target-feature"')
			|| !str_contains($jobs[0][2], '"-target-cpu" "x86-64-v2"')
			|| !str_ends_with($jobs[0][2], '"-x" "ir" "-"')
			|| !preg_match('/"-o" "([^"]+\.o)"/', $jobs[0][2], $output)
			|| !str_contains($jobs[1][2], '"' . $output[1] . '"')
			|| !str_contains($jobs[1][2], '"-defaultlib:libcmt"')
			|| !str_contains($jobs[1][2], '"-defaultlib:oldnames"')) {
			throw new \RuntimeException('Expected Win64 Clang IR and static C startup');
		}
		$compiler = self::job_path($jobs[0][1]);
		$selected = self::job_path($jobs[1][1]);
		if ($compiler !== realpath($driver) || $selected !== realpath($linker)
			|| strtolower(basename($selected)) !== 'lld-link.exe') {
			throw new \RuntimeException('Unexpected Win64 compiler or linker');
		}
		$dirs = [];
		foreach ($link as $option) {
			if (str_starts_with($option, '-L')) $dirs[] = substr($option, 2);
		}
		$startup = self::startup($dirs);
		// Check search precedence even on a cache hit. LLD checks its current directory first.
		preg_match_all('/"[-\/]libpath:([^"]+)"/i', $jobs[1][2], $search);
		$paths = [getcwd()];
		foreach ($search[1] as $path) $paths[] = str_replace('\\\\', '\\', $path);
		if ($startup !== self::startup($paths)) throw new \RuntimeException('Shadowed Windows C startup library');
		$components = [$compiler => llvm_toolchain::digest($compiler)];
		$context = ['target'=>self::TRIPLE, 'version'=>strtok($plan, "\n"), 'components'=>$components, 'libraries'=>[]];
		$codegen = llvm_toolchain::key(['installed-coff-v1', $abi, $context, self::LAYOUT, $flags,
			str_replace($output[1], '<object>', $jobs[0][2]), getcwd()]);
		$key = llvm_toolchain::key([$codegen, self::PROBE, str_replace($output[1], '<object>', $plan),
			$selected, llvm_toolchain::digest($selected), llvm_toolchain::digest(self::manifest()),
			$startup, array_map(llvm_toolchain::digest(...), $startup)]);
		if (!is_dir($cache) && !@mkdir($cache, 0777, true) && !is_dir($cache)) {
			throw new \RuntimeException('Cannot create LLVM qualification cache');
		}
		$record = "$cache/llvm-coff-$key";
		$lock = @fopen("$record.lock", 'c');
		if (!$lock) throw new \RuntimeException('Cannot open LLVM qualification lock');
		try {
			if (!flock($lock, \LOCK_EX)) throw new \RuntimeException('Cannot lock LLVM qualification record');
			if (@file_get_contents($record) === $key) return [$key, true, $codegen, $context];
			self::probe($command, $link, $startup, $cache);
			Cpp_Publication::write($record, $key);
		}
		finally {
			fclose($lock);
		}
		return [$key, false, $codegen, $context];
	}

	/** Clang prints escaped Windows paths and may omit the executable extension. */
	private static function job_path(string $printed): string
	{
		$path = str_replace('\\\\', '\\', $printed);
		if (!str_ends_with(strtolower($path), '.exe')) $path .= '.exe';
		return realpath($path) ?: throw new \RuntimeException("Missing Clang job binary: $path");
	}

	/** @param string[] $command
	 * @param string[] $link
	 * @param array<string,string> $startup
	 */
	private static function probe(array $command /** list<string> */, array $link /** list<string> */,
		array $startup /** array<string,string> */, string $cache): void
	{
		$ir = self::invoke([...$command, '-S', '-emit-llvm', '-o', '-'])->stdout;
		if (!str_contains($ir, 'target datalayout = "' . self::LAYOUT . '"')
			|| !str_contains($ir, 'target triple = "' . self::TRIPLE . '"')) {
			throw new \RuntimeException('Incompatible Win64 LLVM IR layout');
		}
		$base = $cache . '/probe-' . bin2hex(random_bytes(12));
		try {
			self::invoke([...$command, '-c', '-o', "$base.o"]);
			if (!self::binary("$base.o", true)) throw new \RuntimeException('Expected an AMD64 COFF object');
			$result = self::invoke([...$command, ...$link, '-Wl,/verbose', '-o', "$base.exe"]);
			if (!self::binary("$base.exe", false)) throw new \RuntimeException('Expected an AMD64 PE32+ executable');
			preg_match_all('/^lld-link: Reading (.+\.lib)\r?$/mi', $result->stderr . $result->stdout, $matches);
			$observed = array_map('realpath', $matches[1]);
			if (array_diff($startup, $observed) || array_diff($observed, $startup)) {
				throw new \RuntimeException('Unexpected Windows C startup library selection');
			}
		}
		finally {
			foreach (['.o', '.exe', '.pdb'] as $suffix) {
				if (is_file($base . $suffix)) unlink($base . $suffix);
			}
		}
	}

	/** @param string[] $command */
	private static function invoke(array $command /** list<string> */): native_process_result
	{
		$result = Native_Build::execute($command, getcwd(), self::PROBE);
		if ($result->exit_code !== 0) throw new \RuntimeException('Win64 LLVM qualification failed: ' . $result->stderr);
		return $result;
	}
}
