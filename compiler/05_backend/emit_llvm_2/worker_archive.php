<?php

declare(strict_types=1);
namespace scpp\compiler;

/**
 * Resolve the installer-selected worker package only for lowered worker use.
 * Stage 3 M14 qualify the worker package against lowered execution requirements.
 */
#[Stage(Stage::LLVM_2)]
#[Subject(Subject::EXECUTION)]
#[Responsibilities(Responsibility::TARGET, Responsibility::VERIFICATION)]
#[MigrationPending('M14')]
final class Llvm2_Worker_Archive
{
	public const string ALIAS = 'worker-probe';
	public const string MODULE = 'runtime-worker-probe';

	/** Retain a damaged selected package as an error for its consumers. */
	public static function selection(): ?string
	{
		$runtime = dirname(__DIR__, 3) . '/runtime_2';
		$catalog = json_decode(@file_get_contents("$runtime/module.json") ?: '', true);
		$defaults = $catalog['defaults'] ?? null;
		if (!is_array($defaults) || !in_array(self::ALIAS, $defaults, true)) return null;
		if (($catalog['modules'][self::ALIAS] ?? null) !== self::ALIAS) return '';
		$module = json_decode(@file_get_contents("$runtime/" . self::ALIAS . '/module.json') ?: '', true);
		$pin = $module['publication'] ?? null;
		return is_string($pin) && preg_match('/\A[a-f0-9]{64}\z/', $pin) && count($module) === 3
			&& ($module['name'] ?? null) === self::MODULE && ($module['kind'] ?? null) === 'archive' ? $pin : '';
	}

	/** Revalidate the existing ordinary archive and its exact collection dependency.
	 * @return array{string,string} Link input and SHA-256 digest.
	 */
	public static function archive(string $pin): array
	{
		if ($pin === '') throw new \RuntimeException('Missing or damaged private Runtime 2 worker selection');
		if ($pin !== self::selection()) throw new \RuntimeException('Private Runtime 2 worker selection changed, retry');
		$root = dirname(__DIR__, 3) . '/runtime_2/' . self::ALIAS;
		$package = library_package::load($root, self::MODULE, $pin, Llvm2_Target::abi());
		$probe = $package->exports['func:runtime_workers\\worker_word_probe'] ?? null;
		if (count($package->exports) !== 1 || $package->records || count($package->artifacts) !== 1
			|| !in_array(Runtime_Requirements::WORKER_BATCH, $package->services ?? [], true)
			|| !$probe instanceof library_function || $probe->parameters !== [type_registry::integer(), type_registry::boolean()]
			|| $probe->return_type_def() !== type_registry::integer() || $probe->is_reference(0) || $probe->is_const_reference(0)
			|| $probe->is_reference(1) || $probe->is_const_reference(1)) {
			throw new \RuntimeException('Incompatible Runtime 2 worker archive');
		}
		if ($package->providers !== [self::MODULE=>$pin, 'collections'=>compilation_session::runtime_collections_generation(false)]) {
			throw new \RuntimeException('Incompatible Runtime 2 collections generation for ' . self::MODULE);
		}
		$archive = $package->artifacts[0];
		return [$archive, basename($archive, '.a')];
	}
}
