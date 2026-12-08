<?php

declare(strict_types=1);
namespace scpp\compiler;

require_once __DIR__ . '/../../../tools/api_generator/php/input.php';
require_once __DIR__ . '/../../../tools/api_generator/php/render.php';

/** Transient adapter over a settled type; the recipe sees no AST or symbol table. */
final readonly class cpp_concrete_type implements \Scpp\Api\ConcreteType, \Scpp\Api\ConcreteHashKey
{
	/** PROPERTIES */
	/** Native non-owning prepared type; lifetime is bounded by private lowering. */
	private type_definition $type;
	private string $root;

	/** CONSTRUCTOR */
	public function __construct(type_definition $type, string $root)
	{
		$this->type = $type;
		$this->root = $root;
	}

	/** METHODS */
	public function identity(): string
	{
		return $this->type->concrete_identity();
	}

	/** Application declarations are emitted inside the same root namespace as the concrete recipe. */
	public function cppType(string $namespace): string
	{
		if (str_starts_with($this->type->cpp_type(), 'scpp::')) return '::' . $this->type->cpp_type();
		$name = $this->type->cpp_type();
		if ($namespace === $this->root) return $name;
		$parts = Cpp_Identifier::split($name);
		$prefix = $this->root === '' ? '' : $this->root . '::';
		if ($parts->scope !== '' && $namespace === $prefix . $parts->scope) return $parts->local_name;
		return '::' . $prefix . $name;
	}

	/** @return string[] Runtime declaration dependencies; application dependencies use the existing declaration planner. */
	public function headers(): array /** list<string> */
	{
		return $this->type->cpp_headers();
	}

	public function hashExpression(string $key): ?string
	{
		return $this->type->lower_cpp_hash_key($key);
	}

	public function equalityExpression(string $left, string $right): ?string
	{
		return $this->type->lower_cpp_key_equal($left, $right);
	}

	public function supports(string $requirement): ?bool
	{
		return $this->type->concrete_storage_support($requirement);
	}
}

/** Source-private concrete demand, merged and retired through the existing adapter artifact lifecycle. */
final class Cpp_Concrete_Collections
{
	/** PROPERTIES */
	/** @var application_collection_type[] Native non-owning, only specializations used by this source emission. */
	private array $types /** array<string,application_collection_type> */ = [];
	/** @var string[] Private helper headers requested by this source. */
	private array $operation_headers /** array<string,string> */ = [];
	private readonly string $root;

	/** CONSTRUCTOR */
	public function __construct(string $root, private readonly bool $project = false)
	{
		$this->root = $root;
	}

	/** METHODS */
	public function request(application_collection_type $type): void
	{
		if (isset($this->types[$type->cpp_type()])) return;
		foreach ($type->concrete_types() as $argument) {
			if ($argument instanceof application_collection_type) $this->request($argument);
		}
		$this->types[$type->cpp_type()] = $type;
	}

	/** Request the provider-owned definition once per concrete type in this unit.
	 * @param ast_field_assignment[] $writes @param string[] $inputs
	 */
	public function destination_append(destination_append_type $type, array $writes /** list<ast_field_assignment> */, string $receiver, array $inputs /** list<string> */): string
	{
		$this->request($type);
		$name = $type->cpp_type();
		$parts = Cpp_Identifier::split($name);
		$helper = 'destination_' . $parts->local_name;
		$key = Cpp_Identifier::artifact_key($name);
		$path = 'units/' . 'destination_' . $key . '.hpp';
		if (!isset($this->operation_headers[$path])) {
			$params = [];
			$names = [];
			foreach ($writes as $i => $write) {
				$names[] = 'f' . $i;
				$params[] = $write->target->type_def()->cpp_type() . ' f' . $i;
			}
			$text = $type->destination_append_definition(['@helper@' => $helper, '@vector@' => $name,
				'@element@' => $type->write_type()->cpp_type(), '@parameters@' => implode(', ', $params), '@inputs@' => implode(', ', $names)]);
			$this->operation_headers[$path] = "#pragma once\n#include \"" . $key . ".hpp\"\n"
				. Cpp_Emitter::namespace_body($this->root, Cpp_Emitter::namespace_body($parts->scope, $text));
		}
		return ($parts->scope === '' ? '' : $parts->scope . '::') . $helper . '::append(' . implode(', ', [$receiver, ...$inputs]) . ')';
	}

	/** Publish the concrete PHP probe only for a caller that uses this application collection. */
	public function request_indexed_isset(application_indexed_presence_type $provider): void
	{
		$this->request($provider);
		$key = Cpp_Identifier::artifact_key($provider->cpp_type());
		$path = 'units/' . 'isset_' . $key . '.hpp';
		if (isset($this->operation_headers[$path])) return;
		$body = \Scpp\Api\template('collections/php_hash_isset', [
			'hash' => (new cpp_concrete_type($provider, $this->root))->cppType('scpp::php'),
			'key' => (new cpp_concrete_type($provider->entry_probe_key_type(), $this->root))->cppType('scpp::php'),
			'method' => $provider->entry_presence_method(),
		]);
		$this->operation_headers[$path] = "#pragma once\n#include \"" . $key . ".hpp\"\n" . $body;
	}

	/** @return string[] Individually scoped declarations for the unit preamble. */
	public function forwards(): array /** list<string> */
	{
		$names = array_keys($this->types);
		sort($names, \SORT_STRING);
		return array_map(static fn(string $name): string => Cpp_Identifier::forward('class', $name), $names);
	}

	/** Requested collections in dependency-first order. @return application_collection_type[] */
	public function requested_types(): array /** array<string,application_collection_type> */
	{
		return $this->types;
	}

	/** Guarded concrete definitions follow complete dependencies, just like existing inline adapters. @return string[] */
	public function files(): array /** array<string,string> */
	{
		$files = [];
		foreach ($this->types as $name => $type) {
			$parts = Cpp_Identifier::split($name);
			$key = Cpp_Identifier::artifact_key($name);
			$guard = 'SCPP_CONCRETE_' . Cpp_Emitter::qualified_path($this->root) . '_' . $key;
			$arguments = [];
			$includes = $type->cpp_headers();
			$forwards = [];
			foreach ($type->concrete_types() as $parameter => $argument) {
				if ($argument instanceof owned_callable_type) $forwards += Cpp_Emitter::callable_forwards($argument);
				$arguments[$parameter] = new cpp_concrete_type($argument, $this->root);
				$includes = array_merge($includes, $argument->cpp_headers());
			}
			$values = ['n' => $parts->local_name, 'inline' => 'inline '] + $type->recipe_arguments();
			$body = \Scpp\Api\concreteApplication($type::concrete_recipe(), $arguments, $values, implode('::', array_filter([$this->root, $parts->scope], 'strlen')));
			$header = "// Concrete application collection; include after complete element declarations.\n#ifndef $guard\n#define $guard\n";
			foreach (array_unique($includes) as $include) $header .= '#include <' . $include . ">\n";
			if (($values['mt_segments'] ?? '') === '1') $header .= "namespace scpp::mt { struct job; }\n";
			$recipe = $type::concrete_recipe();
			if (isset(\Scpp\Api\concreteRecipe($recipe)->application_base)) {
				$support = 'support_' . basename($recipe) . '.hpp';
				$files['units/' . $support] ??= "#pragma once\n" . \Scpp\Api\concreteSupport($recipe);
				$header .= '#include "' . $support . "\"\n";
			} else {
				$header .= \Scpp\Api\concreteSupport($recipe);
			}
			foreach ($type->concrete_types() as $argument) {
				if ($this->project && $argument instanceof record_handle_definition && $argument->payload->declaration->kind === record_kind::class_type) {
					$header .= '#include "' . Cpp_Emitter::handle_header_name($argument->payload) . "\"\n";
				}
				if ($argument instanceof application_collection_type) {
					$dependency = Cpp_Identifier::artifact_key($argument->cpp_type());
					$header .= '#include "' . $dependency . '.hpp"' . "\n";
				}
			}
			$pieces = [];
			foreach ($forwards as $forward) $pieces[] = new cpp_scoped_declaration('', $forward);
			$pieces[] = new cpp_scoped_declaration($parts->scope, Cpp_Emitter::namespace_body($parts->scope, $body));
			$files['units/' . $key . '.hpp'] = $header . Cpp_Emitter::namespace_body($this->root, Cpp_Emitter::join_scoped($pieces)->declaration) . "\n#endif\n";
		}
		return $files + $this->operation_headers;
	}
}
