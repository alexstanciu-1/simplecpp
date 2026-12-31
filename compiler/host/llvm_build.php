<?php

declare(strict_types=1);
namespace scpp\compiler;

require_once __DIR__ . '/native_build.php';
require_once __DIR__ . '/../05_backend/emit_llvm/bundle.php';
require_once __DIR__ . '/llvm_toolchain.php';
require_once __DIR__ . '/llvm_store.php';
require_once __DIR__ . '/llvm_objects.php';

/** Consume one published LLVM bundle. Native failure never changes semantic or emission work. */
final class Llvm_Build
{
	/** Hold the bundle reader before the native lock. Resolve toolchain paths from the native directory.
	 * @return array<string,mixed>
	 */
	public static function run(string $bundle, string $directory, native_toolchain_configuration $config,
		string $facts, string $identity, ?string $sdk = null): array /** array<string,mixed> */
	{
		$start = hrtime(true);
		$reader = new Llvm_Bundle($bundle, false, $config->llvm_independent);
		if ($reader->identity !== $identity) throw new \RuntimeException('LLVM publication changed before native build, retry');
		$manifest = $reader->inputs();
		$bundle = realpath($bundle);
		$facts = realpath($facts);
		if ($config->llvm_independent) {
			$sdk = $config->sdk;
		}
		$sdk = $config->runtime_2 ? null : realpath($sdk ?? dirname(__DIR__, 2) . '/build/clang');
		$cwd = getcwd();
		if (!$bundle || (!$config->runtime_2 && !$sdk) || !$facts || !$cwd || is_link($directory)
			|| (!is_dir($directory) && !@mkdir($directory, 0777, true) && !is_dir($directory))
			|| realpath($directory) === $bundle || !chdir($directory)) {
			throw new \RuntimeException('Expected layout facts, SDK and separate LLVM build directory');
		}
		try {
			$lock = Llvm_Store::acquire();
			$store = new Llvm_Store($config->llvm_independent);
			$text = $manifest['runtime_text_archive'] ?? null;
			$archive = null;
			if ($text !== null) {
				if ($config->runtime_text_archive === null) throw new \RuntimeException('Unexpected canonical text archive for this build profile');
				$archive = Llvm2_Text_Archive::path($text, $config->runtime_text_archive);
				unset($manifest['sources']['@runtime_2/text']);
			}
			$tools = new llvm_toolchain($config, $facts, $sdk, gc_sections: $archive !== null);
			$qualified = hrtime(true);

			$success = false;
			try {
				$native = $manifest['native_sources'];
				if ($manifest['bindings'] !== null) $native[] = $bundle . '/' . $manifest['bindings'];
				// /proc/self/exe resolves the program symlink to the immutable generation directory.
				$generation = 'llvm-generations/' . bin2hex(random_bytes(16));
				$displacement = isset($manifest['source_root'])
					? Program_Loader::displacement(getcwd() . '/' . $generation, $manifest['source_root']) : null;
				$plan = new Llvm_Objects($store, $tools, $bundle, $manifest);
				if ($config->llvm_independent && ($displacement !== null)) {
					$plan->source_root($store, $tools, $displacement);
				}
				$timers = $plan->compile($store, $tools, $config->jobs);
				$compiled = hrtime(true);
				$cpp = $config->llvm_independent ? [] : Llvm_Objects::cpp($store, $tools, $config, $native, $displacement);
				$objects = [...array_values($plan->planned), ...$cpp];
				$libraries = $config->runtime_2 ? Sdk_Target::adapters() : [$tools->support];
				if ($config->llvm_independent && !$config->runtime_2) {
					$libraries[] = $sdk . '/independent.a';
				}
				array_push($libraries, ...$manifest['link_inputs']);
				if ($archive !== null) $libraries[] = $archive;
				$ordered = array_map(static fn(string $path): array => [$path, $store->objects[$path]], $objects);
				$text_index = count($libraries) - 1;
				$group = $config->link_group($libraries);
				if (isset($manifest['runtime_import_services'])) {
					$roles = $manifest['runtime_import_services'];
					if (!$config->runtime_2 || Sdk_Target::descriptor()['object']['format'] !== 'coff'
						|| !is_array($roles) || !array_is_list($roles) || !$roles) throw new \RuntimeException('Invalid SDK import selection');
					$imports = Llvm_Coff::imports($roles);
					array_push($libraries, ...$imports);
					array_push($group, ...$imports);
				}
				$dlls = [];
				if (isset($manifest['runtime_dll_services'])) {
					$roles = $manifest['runtime_dll_services'];
					if (!$config->runtime_2 || Sdk_Target::descriptor()['object']['format'] !== 'coff'
						|| !is_array($roles) || !array_is_list($roles) || !$roles) throw new \RuntimeException('Invalid SDK DLL selection');
					foreach ($roles as $role) {
						foreach (Llvm_Coff::runtime_files($role, $manifest['link_inputs']) as $name => [$file, $digest]) {
							if (isset($dlls[$name]) && $dlls[$name][1] !== $digest) throw new \RuntimeException('Conflicting runtime DLLs');
							$dlls[$name] = [$file, $digest];
							$libraries[] = $file;
							$libraries[] = dirname($file) . '/runtime-dlls.json';
						}
					}
				}
				$frameworks = $runtime_inputs = [];
				foreach (Llvm2_Target::SYSTEM_COMPANIONS as $marker => [$service]) {
					if (!isset($manifest[$marker])) continue;
					if (!$config->runtime_2) throw new \RuntimeException('Expected Runtime 2 system companion link selection');
					if (isset(Llvm2_Target::facts()['framework_plans'][$service])) {
						$frameworks[$service] = true;
						continue;
					}
					$companion = Llvm2_Target::system_companion($marker, $tools->driver, getcwd());
					if (Sdk_Target::descriptor()['object']['format'] === 'macho' && str_ends_with($companion, '.dylib')) {
						$files = Sdk_Target::packaged_libraries($service, basename($companion));
						foreach ($files as $file) $runtime_inputs[$file] = true;
					}
					if (isset(Llvm2_Target::facts()['startup_libraries'][$service])) continue;
					if (Sdk_Target::descriptor()['object']['format'] !== 'elf' && in_array($companion, $libraries, true)) continue;
					$libraries[] = $companion;
					if (Sdk_Target::descriptor()['object']['format'] !== 'elf') {
						$group[] = $companion;
						continue;
					}
					array_push($group, '-Wl,--push-state,--as-needed', $companion, '-Wl,--pop-state');
				}
				if ($runtime_inputs) {
					$directory = dirname(array_key_first($runtime_inputs));
					array_push($libraries, ...array_diff(array_keys($runtime_inputs), $libraries));
					foreach (['@executable_path/lib', $directory] as $path) array_push($group, '-Xlinker', '-rpath', '-Xlinker', $path);
				}
				if ($frameworks) {
					$framework_plan = Sdk_Target::framework_plan(...array_keys($frameworks));
					array_push($libraries, ...$framework_plan['inputs']);
					array_push($group, ...$framework_plan['arguments']);
				}
				$inputs = $tools->link_plan($ordered, $libraries, $group);
				if ($text !== null && $inputs['inputs'][$text_index][1] !== $text['sha256']) {
					throw new \RuntimeException('Canonical text archive changed before link');
				}
				if (isset($manifest['private_cooperative_pin']) && !in_array(
					Llvm2_Cooperative_Archive::archive($manifest['private_cooperative_pin']), $inputs['inputs'], true)) {
					throw new \RuntimeException('Private Runtime 2 cooperative archive changed before link, retry');
				}
				if (isset($manifest['private_worker_pin']) && !in_array(
					Llvm2_Worker_Archive::archive($manifest['private_worker_pin']), $inputs['inputs'], true)) {
					throw new \RuntimeException('Private Runtime 2 worker archive changed before link, retry');
				}
				$key = llvm_toolchain::key($inputs);
				$link = !$store->runnable($key);
				if (!$link && $dlls) {
					$active = Windows_Publication::current();
					foreach ($dlls as $name => [, $digest]) {
						if (is_link("$active/$name") || @hash_file('sha256', "$active/$name") !== $digest) $link = true;
					}
				}
				$planned = hrtime(true);
				if ($link) {
					if (!mkdir($generation)) throw new \RuntimeException('Cannot stage executable');
					$result = Native_Build::execute([$tools->driver, ...$tools->flags, ...$objects, ...$group,
						...$tools->link, '-o', $generation . '/' . Llvm_Store::product_name()], getcwd());
					if ($result->exit_code !== 0) throw new \RuntimeException('LLVM link failed: ' . $result->stdout . $result->stderr);
					if ($tools->link_plan($ordered, $libraries, $group) !== $inputs) {
						throw new \RuntimeException('Native inputs changed during link, retry');
					}
					foreach ($dlls as $name => [$file, $digest]) {
						if (!copy($file, "$generation/$name") || hash_file('sha256', "$generation/$name") !== $digest) {
							throw new \RuntimeException("Cannot stage Windows runtime DLL: $name");
						}
					}
					$store->publish($generation, $key, $inputs, array_map(static fn(array $row): string => $row[1], $dlls));
				} else {
					$store->expose();
				}
				$success = true;
			}
			finally {
				$store->retire($success);
			}
			$end = hrtime(true);
			return ['exit_code' => 0, 'executable' => DIRECTORY_SEPARATOR === '\\' ? Windows_Publication::executable() : getcwd() . '/program', 'qualification_key' => $tools->qualification,
				'imported' => $tools->threaded?->imported ?? 0, 'executor' => $config->llvm_executor, 'worker_ms' => (object)$timers,
				'qualification_cached' => $tools->cached, 'compiled' => array_keys($plan->dirty),
				'reused' => count($plan->planned) - count($plan->dirty), 'cpp_objects' => count($cpp),
				'linked' => $link, 'link_key' => $key, 'qualification_ms' => ($qualified - $start) / 1e6,
				'objects_ms' => ($compiled - $qualified) / 1e6, 'cpp_and_plan_ms' => ($planned - $compiled) / 1e6,
				'link_and_publish_ms' => ($end - $planned) / 1e6, 'native_ms' => ($end - $start) / 1e6];
		}
		finally {
			if (isset($lock)) fclose($lock);
			chdir($cwd);
		}
	}
}
