<?php

declare(strict_types=1);
namespace scpp\compiler;

/** Relative C++ namespace and unqualified identifier of an application type. */
final class cpp_name_parts
{
	public private(set) string $scope;
	public private(set) string $local_name;

	public function __construct(string $scope, string $local_name)
	{
		$this->scope = $scope;
		$this->local_name = $local_name;
	}
}

/** Exact source identity rules; e.g. Sub\ping in App resolves to App\Sub\ping, with no fallback search. */
final class Source_Names
{
	/** Canonical paths retain a leading backslash only on rooted references, never on declaration identities. */
	public static function resolve(string $path, ?string $namespace): string
	{
		if (str_starts_with($path, '\\')) {
			return substr($path, 1);
		}
		return $namespace === null ? $path : $namespace . '\\' . $path;
	}
}

/** C++ spelling shared by the manifest and application-defined struct and field names. */
final class Cpp_Identifier
{
	private const string KEYWORDS = ' alignas alignof and and_eq asm auto bitand bitor bool break case catch char char8_t char16_t char32_t'
			. ' class compl concept const consteval constexpr constinit const_cast continue co_await co_return co_yield'
			. ' decltype default delete do double dynamic_cast else enum explicit export extern false float for friend goto'
			. ' if inline int long mutable namespace new noexcept not not_eq nullptr operator or or_eq private protected'
			. ' public register reinterpret_cast requires return short signed sizeof static static_assert static_cast struct'
			. ' switch template this thread_local throw true try typedef typeid typename union unsigned using virtual void'
			. ' volatile wchar_t while xor xor_eq ';

	public static function portable(string $name, bool $allow_local_underscore = false): bool
	{
		$pattern = $allow_local_underscore ? '/^(?:[A-Za-z]|_(?![A-Z]))[A-Za-z0-9_]*$/D' : '/^[A-Za-z][A-Za-z0-9_]*$/D';
		return preg_match($pattern, $name) === 1 && !str_contains($name, '__')
			&& !str_contains(self::KEYWORDS, ' ' . $name . ' ');
	}

	/** Generated families and C++ runtime namespaces keep distinct names even with unusual source input. */
	public static function application_namespace(string $path): string
	{
		$parts = explode('\\', $path);
		foreach ($parts as &$part) {
			$part = self::application_component($part);
		}
		return implode('::', $parts);
	}

	/** A source record can itself be named owner_Product or scpp; isolate that payload from generated names. */
	public static function record_namespace(?string $path, string $record): string
	{
		if ($path === null) return 'scpp_records';
		$scope = self::application_namespace($path);
		return self::source($record) === self::application_component($record) ? $scope : $scope . '::scpp_records';
	}

	public static function application_component(string $name): string
	{
		if (preg_match('/^(?:scpp|std|detail|bool_t)$|^(?:owner|weak|vector|hash|destination|scpp|var|method|fn)_/', $name)) {
			return 'scpp_escape_app_' . bin2hex($name);
		}
		return self::source($name);
	}

	/** The family retains distinct source identities for optional, owned and inline slots. */
	public static function collection_name(string $family, type_definition $value): string
	{
		$record = $value instanceof record_handle_definition ? $value->payload : $value;
		if ($record instanceof record_type_definition && $record->declaration->namespace !== null) {
			$suffix = str_replace($record->name, $record->declaration->short_name, $value->name);
			return self::application_namespace($record->declaration->namespace) . '::' . $family . '_' . Cpp_Emitter::qualified_path($suffix);
		}
		return 'scpp_' . $family . '_' . Cpp_Emitter::qualified_path($value->name);
	}

	/** Split at the final native namespace separator. */
	public static function split(string $name): cpp_name_parts
	{
		$offset = strrpos($name, '::');
		return $offset === false ? new cpp_name_parts('', $name) : new cpp_name_parts(substr($name, 0, $offset), substr($name, $offset + 2));
	}

	/** Keep literal _ns_ in a namespace component distinct from a native scope separator. */
	public static function artifact_key(string $name): string
	{
		$parts = self::split($name);
		if ($parts->scope === '') return $parts->local_name;
		return Cpp_Emitter::qualified_path(str_replace('::', '\\', $parts->scope)) . '_ns_' . $parts->local_name;
	}

	public static function forward(string $kind, string $name): string
	{
		$parts = self::split($name);
		return Cpp_Emitter::namespace_body($parts->scope, "$kind $parts->local_name;\n");
	}

	/** Preserve source spelling unless C++ reserves it or it could collide with an escape or runtime macro. */
	public static function source(string $name): string
	{
		return self::portable($name, true) && !str_starts_with($name, 'scpp_escape_') && !str_starts_with($name, 'SCPP_')
			&& $name !== 'NULL' ? $name : 'scpp_escape_' . bin2hex($name);
	}
}
