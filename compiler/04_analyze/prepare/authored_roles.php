<?php

declare(strict_types=1);
namespace scpp\compiler;

/** Trusted language roles select ordinary exports without defining their signatures. */
final class Authored_Roles
{
	/** @return array<string,list<string>> */
	public static function catalog(): array
	{
		static $roles;
		return $roles ??= json_decode(file_get_contents(__DIR__ . '/../../types/sdk_roles.json'), true, flags: JSON_THROW_ON_ERROR);
	}

	/**
	 * Validate every enabled alias against generated source facts and ordinary package declarations.
	 * @param array<string,list<string>> $enabled Export names in increasing supplied arity.
	 * @param array<string,library_function|library_generic> $exports
	 * @param string[] $native
	 * @return array<string,array<int,string>>
	 */
	public static function bind(array $enabled /** array<string,list<string>> */, array $exports /** array<string,library_function|library_generic> */,
		array $native /** array<string,string> */): array /** array<string,array<uint32,string>> */
	{
		$aliases = [];
		$roles = self::catalog();
		foreach ($enabled as $key => $names) {
			if (($roles[$key] ?? null) !== $names || !is_array($names)) throw new \RuntimeException('Unknown SDK field alias');
			$source = str_starts_with($key, 'overload:') ? runtime_overloads::published_variant($key)[0] : runtime_functions::resolve($key);
			if (!$source instanceof runtime_function || $source->required_module !== null || isset($native[$source->symbol]) || isset($aliases[$source->symbol])
				|| count($names) !== count($source->parameters) - $source->required_parameters + 1) {
				throw new \RuntimeException("Incompatible SDK field alias: $key");
			}
			foreach ($names as $offset => $name) {
				if (!is_string($name)) throw new \RuntimeException('Expected SDK field export name');
				$arity = $source->required_parameters + $offset;
				$export = 'func:fields\\' . $name;
				$fn = $exports[$export] ?? null;
				if (!$fn instanceof library_function || $source->return_type_def() !== $fn->return_type_def()
					|| array_slice($source->parameters, 0, $arity) !== $fn->parameters) {
					throw new \RuntimeException("Incompatible SDK field export: $name");
				}
				foreach ($fn->parameters as $slot => $type) {
					if ($source->is_reference($slot) || $source->is_const_reference($slot) !== $fn->is_const_reference($slot)) {
						throw new \RuntimeException("Incompatible SDK field parameter: $name");
					}
				}
				$aliases[$source->symbol][$arity] = $export;
			}
		}
		return $aliases;
	}
}
