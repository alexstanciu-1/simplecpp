<?php

declare(strict_types=1);
namespace scpp\compiler;

/** Assemble C++ fragments in their assigned native namespaces. */
final class Cpp_Namespace
{
	/** Join adjacent namespace fragments in publication order. @param list<cpp_scoped_declaration> $fragments */
	public static function join(array $fragments /** list<cpp_scoped_declaration> */): cpp_scoped_declaration
	{
		$chunks = [];
		$only_scope = '';
		$previous = '';
		foreach ($fragments as $entry) {
			$fragment = $entry->declaration;
			if ($fragment === '') continue;
			$scope = $entry->scope;
			// A forward declaration is a single emitter-owned statement with no nested body.
			if ($scope === '' && str_starts_with($fragment, 'namespace ')
				&& preg_match('/^namespace ([\w:]+) \{\n(?:enum class|struct|class) [^{};\n]+;\n\}\s*$/D', $fragment, $match)) $scope = $match[1];
			if ($chunks === []) $only_scope = $scope;
			elseif ($scope !== $previous) $only_scope = '';
			if ($scope !== $previous && $previous !== '') $chunks[] = "}\n";
			if ($chunks !== [] && ($scope === '' || $scope !== $previous)) $chunks[] = "\n";
			if ($scope !== '') {
				$opening = "namespace $scope {\n";
				if ($scope !== $previous) $chunks[] = $opening;
				$fragment = substr(rtrim($fragment), strlen($opening), -1);
			}
			$chunks[] = str_ends_with($fragment, "\n") ? $fragment : $fragment . "\n";
			$previous = $scope;
		}
		if ($previous !== '') $chunks[] = "}\n";
		return new cpp_scoped_declaration($only_scope, implode('', $chunks));
	}

	public static function body(string $root, string $body): string
	{
		if ($body === '' || $body === "\n") return '';
		return $root === '' ? $body : "namespace $root {\n" . $body . "}\n";
	}
}
