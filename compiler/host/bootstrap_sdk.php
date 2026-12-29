<?php
declare(strict_types=1);
namespace scpp\compiler;

/** Closed physical service set of the migration SDK, including optional canonical text. */
final class Bootstrap_Sdk
{
	public const array FILES = ['scpp/conversions.hpp', 'module.json', 'native-layout/facts.json', 'provider.a',
		'libscpp_llvm_support.a', 'independent.a', 'scpp/entry.hpp', 'scpp/output.hpp',
		'scpp/detail/qualification_scalar.hpp', 'primitives.json', 'scpp/ownership.hpp', 'scpp/owned_record.hpp',
		'scpp/owner_access.hpp', 'scpp/owner_support.hpp', 'scpp/detail/buffer_boot.hpp',
		'scpp/detail/physical_storage.hpp', 'scpp/detail/element_layout.hpp'];
	public const array SERVICES = ['scpp_generic_integer_error'=>['support'],
		'scpp_scalar_exit'=>['support'], 'scpp_output_int'=>['support']];

	/** @return list<string> */
	public static function files(bool $text): array
	{
		return $text ? [...self::FILES, 'sdk_text.h', 'string.hpp', 'scpp/string.hpp', 'scpp/string/type.hpp'] : self::FILES;
	}

	/**
	 * @param string[] $files File digests indexed by installed path.
	 * @param string[] $symbols Archive names indexed by published symbol.
	 * @return mixed[] Bootstrap interface fields indexed by name.
	 */
	public static function description(array $files, bool $text, array $symbols): array
	{
		$api = ['schema'=>2, 'profile'=>'scalar-bootstrap', 'module'=>'runtime', 'target'=>library_package::target(),
			'storage'=>['core'=>['i64', 'u8'], 'scpp/ownership.hpp'=>['shared', 'unique', 'weak']],
			'elements'=>['shared'=>'g_buffer_shared', 'weak'=>'g_buffer_weak'],
			'supplies'=>['entry', 'integer-output', 'checked-word', 'checked-byte', 'exact-ownership',
				'general-ownership', 'compact-buffers', 'destructor-call', 'llvm-entry'],
			'independent'=>self::SERVICES, 'symbols'=>$symbols, 'files'=>$files];
		if ($text) {
			$api['supplies'][] = 'canonical-string';
			$api['supplies'][] = 'text-output';
			$api['string'] = Installed_Sdk::contract();
		}
		return $api;
	}

	/**
	 * Resolve only the pinned provider's resources. Symbol visibility does not grant source permissions.
	 * @param mixed[] $api Bootstrap interface with its files, symbols and resource roles.
	 * @return string[] Installed resources indexed by role or symbol.
	 */
	public static function services(array $api): array
	{
		$resources = array_fill_keys($api['supplies'], 'provider.a');
		$resources['llvm-entry'] = 'libscpp_llvm_support.a';
		$resources['checked-word'] = 'independent.a';
		foreach ($api['storage'] as $provider => $kinds) {
			foreach ($kinds as $kind) $resources["storage:$kind"] = $provider;
		}
		foreach ($api['files'] as $name => $_) {
			if (str_ends_with($name, '.hpp') || str_ends_with($name, '.h')) $resources["header:$name"] = $name;
		}
		foreach ($api['symbols'] as $symbol => $archive) {
			if (!is_string($symbol) || !preg_match('/^(scpp_|g_buffer_|sdk_text_)\w+$/D', $symbol)
				|| !in_array($archive, ['provider.a', 'independent.a'], true)) {
				throw new \RuntimeException('Incompatible SDK symbol inventory');
			}
			$resources["symbol:$symbol"] = $archive;
		}
		foreach ($api['elements'] as $kind => $symbol) {
			if (($api['symbols'][$symbol] ?? null) === 'provider.a') $resources["element:$kind"] = 'provider.a';
		}
		foreach (self::SERVICES as $name => $_) {
			if (($resources["symbol:$name"] ?? null) !== 'independent.a') throw new \RuntimeException("Missing SDK support symbol $name");
		}
		foreach ($api['string']['operations'] ?? [] as $op) {
			if (($resources['symbol:' . $op['symbol']] ?? null) !== 'provider.a') throw new \RuntimeException('Missing SDK string binding ' . $op['symbol']);
		}
		return $resources;
	}

	/** Check the installed roles against the compiler's input contract. Visibility is a delivery choice.
	 * @return array<string,array>
	 */
	public static function primitives(string $sdk): array
	{
		$api = json_decode(file_get_contents("$sdk/primitives.json"), true, flags: JSON_THROW_ON_ERROR);
		$path = __DIR__ . '/ownership.json';
		$roles = json_decode(file_get_contents(is_file($path) ? $path : dirname(__DIR__, 2) . '/runtime_next/metadata/ownership.json'),
			true, flags: JSON_THROW_ON_ERROR);
		if (!is_array($api['roles'] ?? null) || !is_array($api['index'] ?? null)
			|| array_keys($roles) !== array_keys($api['roles'])) throw new \RuntimeException('Incompatible physical primitive inventory');
		foreach ($roles as $role => $contract) {
			$symbol = 'scpp_owner_' . $role;
			$entry = $api['index'][$symbol] ?? [];
			$contract['visible'] = isset($entry['body']);
			if ($api['roles'][$role] !== $contract || !is_string($entry['abi'] ?? null)
				|| !str_contains($entry['abi'], "@$symbol(")
				|| array_diff($entry['needs'] ?? [], array_keys($api['index']))) {
				throw new \RuntimeException("Incompatible physical primitive $role");
			}
		}
		return $api;
	}
}
