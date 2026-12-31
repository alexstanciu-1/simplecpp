<?php

declare(strict_types=1);
namespace scpp\compiler;

/** Qualified Clang invocation. Keep linker selection out of the IR and C++ compile contexts. */
final class llvm_toolchain
{
	/** PROPERTIES */
	public private(set) string $driver;
	public private(set) string $qualification;
	public private(set) bool $cached;
	public private(set) string $codegen;
	public private(set) string $support;
	public private(set) ?llvm_threaded $threaded = null;
	/** @var string[] */
	public private(set) array $flags;
	/** @var string[] */
	public private(set) array $link;
	/** @var string[] */
	private array $link_files = [];

	/** CONSTRUCTOR */
	/** Resolve relative options in the native directory. The SDK and project must agree on layout. */
	public function __construct(native_toolchain_configuration $config, string $facts, ?string $sdk, bool $gc_sections = false)
	{
		if ($config->runtime_2) {
			$this->support = '';
			$layout = Llvm2_Target::facts($facts);
		} else {
			$this->support = $sdk . '/libscpp_llvm_support.a';
			if (!is_file($this->support)) throw new \RuntimeException('Build the scpp_llvm_support SDK target first');
			$layout = self::layout($sdk . '/native-layout/facts.json');
			if (self::layout($facts) != $layout) throw new \RuntimeException('LLVM project and SDK ABI mismatch');
		}
		$this->driver = Native_Build::executable($config->cxx);
		$this->flags = $config->flags;
		$this->link = $config->link_flags;
		$format = $config->runtime_2 ? Sdk_Target::descriptor()['object']['format'] : 'elf';
		if ($format !== 'elf') {
			$this->native_driver($format, $config, $gc_sections);
			return;
		}
		if ($config->runtime_2 && $config->llvm_executor !== 'threaded') {
			array_push($this->flags, ...Sdk_Target::driver_flags());
		}
		if ($gc_sections) $this->link[] = '-Wl,--gc-sections';
		$linker = null;
		foreach ($this->link as $i => $option) {
			if (str_starts_with($option, '--ld-path=')) $name = substr($option, 10);
			elseif (str_starts_with($option, '-fuse-ld=')) {
				$name = substr($option, 9);
				if (!str_contains($name, '/')) $name = 'ld.' . $name;
			} elseif (str_ends_with($option, '.a') || str_ends_with($option, '.so')) {
				$this->link_files[] = $option;
				continue;
			} elseif (in_array($option, ['-s', '-pthread', '-pie', '-no-pie'], true)
				|| preg_match('/^\-Wl,(?:--(?:no-)?gc-sections|--build-id(?:=[\w-]+)?|-z,(?:now|lazy|relro|norelro)|--as-needed|--no-as-needed)$/D', $option)) continue;
			else throw new \RuntimeException('Unsupported LLVM link option: ' . $option);
			if ($linker !== null) throw new \RuntimeException('Duplicate LLVM linker selection');
			$linker = Native_Build::executable($name);
			$this->link[$i] = '--ld-path=' . $linker;
		}
		if ($linker === null) {
			$linker = Native_Build::executable($config->runtime_2 && !Sdk_Target::native()
				? Sdk_Target::descriptor()['cross']['linker'] : 'ld');
			$this->link[] = '--ld-path=' . $linker;
		}
		$this->link_files[] = $linker;
		if (!$config->runtime_2) $this->validate_flags();
		$cache = $config->cache ?? 'qualification';
		if ($config->llvm_independent)
		{
			require_once __DIR__ . '/llvm_qualification.php';
			require_once __DIR__ . '/llvm_store.php';
			array_unshift($this->flags, '--no-default-config');
			$abi = $config->runtime_2 ? Llvm2_Target::abi() : self::key([$layout, $config->bootstrap ? Installed_Sdk::value_abi($config->sdk) : Installed_Sdk::fingerprint()]);
			[$this->qualification, $this->cached, $this->codegen, $context] =
				Llvm_Qualification::qualify($this, $cache, $abi, $linker, $config->jobs);
		}
		else
		{
			$context = $this->qualify($config, $cache);
			if (!str_contains($context['version'], 'clang version') || ($config->runtime_2
				? $context['target'] !== $layout['triple'] : !preg_match('/^x86_64-.*linux-gnu$/D', $context['target']))) {
				throw new \RuntimeException('LLVM builds require a qualified Clang driver for the selected target');
			}
			$this->codegen = self::key(['llvm-text-v1', $this->driver, $context['components'], $context['target'],
				$context['version'], $layout, $this->flags, getcwd()]);
		}
		if ($config->llvm_executor === 'threaded') {
			require_once __DIR__ . '/llvm_threaded.php';
			$this->threaded = new llvm_threaded($sdk, $context, $this->flags, $config->llvm_imports, $config->llvm_executor_path);
			$this->codegen = self::key([$this->codegen, $this->threaded->identity]);
		}
	}

	/** METHODS */
	/** Qualify the SDK-selected object format before accepting any reusable native inputs. */
	private function native_driver(string $format, native_toolchain_configuration $config, bool $gc_sections): void
	{
		require_once __DIR__ . '/llvm_store.php';
		if (!$config->llvm_independent || $config->llvm_executor === 'threaded' || $this->link) {
			throw new \RuntimeException('Expected an independent SDK driver with its installed linker');
		}
		$cache = $config->cache ?? 'qualification';
		if ($format === 'macho') {
			require_once __DIR__ . '/llvm_macho.php';
			$plan = Llvm_Macho::plan();
			$linker = $plan['linker'];
			$this->flags = ['--no-default-config', ...$plan['flags'], ...$this->flags];
			$this->link = $plan['link'];
			if ($gc_sections) $this->link[] = '-Wl,-dead_strip';
			$qualifier = Llvm_Macho::class;
		} else {
			require_once __DIR__ . '/llvm_coff.php';
			$linker = Native_Build::executable('lld-link');
			$this->flags = ['--no-default-config', '--target=' . Sdk_Target::descriptor()['triple'],
				...Sdk_Target::driver_flags(), ...$this->flags];
			$this->link = Llvm_Coff::link_flags();
			$this->link_files[] = Llvm_Coff::manifest();
			$qualifier = Llvm_Coff::class;
		}
		$this->link_files[] = $linker;
		[$this->qualification, $this->cached, $this->codegen, $context] = $qualifier::qualify(
			$this->driver, $this->flags, $this->link, $cache, Llvm2_Target::abi(), $linker);
		if ($context['target'] !== Llvm2_Target::facts()['triple']) throw new \RuntimeException('Incompatible SDK driver target');
	}

	/** Explicitly bound supported driver inputs. Response files and plugins can hide undeclared dependencies. */
	private function validate_flags(): void
	{
		$includes = false;
		foreach ($this->flags as $flag) {
			if ($includes) {
				if (str_starts_with($flag, '-') || str_starts_with($flag, '@')) throw new \RuntimeException('Expected include directory');
				$includes = false;
				continue;
			}
			if (in_array($flag, ['-march=native', '-mtune=native'], true)) throw new \RuntimeException('Specify an explicit LLVM CPU');
			if ($flag === '-I') $includes = true;
			elseif (!preg_match('/^-(?:std=c\+\+23|stdlib=libc\+\+|O[0-3sz]|g0?|DNDEBUG|W(?:all|extra|pedantic|error)|I.+|f(?:PIC|PIE|function-sections|data-sections)|pthread|m(?:arch|tune)=[A-Za-z0-9_-]+)$/D', $flag)) {
				throw new \RuntimeException('Unsupported LLVM compile option: ' . $flag);
			}
		}
		if ($includes || !in_array('-stdlib=libc++', $this->flags, true) || !in_array('-std=c++23', $this->flags, true)) {
			throw new \RuntimeException('LLVM builds require -std=c++23, -stdlib=libc++ and complete options');
		}
	}

	/** Reuse the normal argument-order qualification before accepting a new compilation context.
	 * @return array<string,mixed>
	 */
	private function qualify(native_toolchain_configuration $config, string $cache): array
	{
		$key = Qualification_Cache::lookup($this->driver, $this->flags, [], $cache);
		$this->cached = $key !== null;
		if ($key === null) {
			$probe = [$config->python, dirname(__DIR__, 2) . '/tools/layout_probe/qualification.py',
				'--cxx', $this->driver, '--cache', $cache];
			foreach ($this->flags as $flag) $probe[] = '--flag=' . $flag;
			$result = Native_Build::execute($probe, getcwd());
			if ($result->exit_code !== 0 || !preg_match('/probe \w+: ([a-f0-9]{64}) /', $result->stdout, $match)) {
				throw new \RuntimeException('LLVM toolchain qualification failed: ' . $result->stderr);
			}
			$key = $match[1];
		}
		$this->qualification = $key;
		return json_decode(file_get_contents($cache . '/' . $key . '.json'), true, 512, \JSON_THROW_ON_ERROR)['context'];
	}

	/** Include every ordered object and explicit archive. Link-only edits do not invalidate object receipts.
	 * @param list<array{string,string}> $objects
	 * @param string[] $libraries
	 * @param string[] $group Ordered linker arguments for these archives.
	 * @return array<string,mixed>
	 */
	public function link_plan(array $objects, array $libraries, array $group): array /** array<string,mixed> */
	{
		$inputs = [];
		foreach ([...$libraries, ...$this->link_files] as $path) $inputs[] = [$path, self::digest($path)];
		$plan = ['qualification' => $this->qualification, 'objects' => $objects, 'inputs' => $inputs, 'options' => $this->link];
		if ($group !== $libraries) $plan['group'] = $group;
		return $plan;
	}

	/** STATIC METHODS */
	/** @param mixed[] $data */
	public static function key(array $data): string
	{
		return hash('sha256', json_encode($data, \JSON_THROW_ON_ERROR));
	}

	/** Read bytes even when an archive was replaced without changing its size or timestamp. */
	public static function digest(string $path): string
	{
		$digest = is_file($path) ? @hash_file('sha256', $path) : false;
		if ($digest === false) throw new \RuntimeException('Missing native input: ' . $path);
		return $digest;
	}

	/** Compare layout facts independently of the probe's invocation identity.
	 * @return array<string,mixed>
	 */
	private static function layout(string $path): array
	{
		$layout = json_decode(file_get_contents($path), true, 512, \JSON_THROW_ON_ERROR);
		if (($layout['schema'] ?? null) !== 1 || ($layout['char_bits'] ?? null) !== 8
			|| ($layout['pointer_bytes'] ?? null) !== 8 || ($layout['native_integers']['int']['digits'] ?? null) !== 31
			|| !str_starts_with($layout['standard_library'] ?? '', 'libc++:')) {
			throw new \RuntimeException('LLVM SDK requires 64-bit libc++ layout facts');
		}
		unset($layout['context_id']);
		return $layout;
	}
}
