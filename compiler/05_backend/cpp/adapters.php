<?php

declare(strict_types=1);
namespace scpp\compiler;

/** Native adapter parameter contract, independent of source-language borrowing admission. Native uint8. */
enum cpp_adapter_mode: int
{
	case value = 0;
	case const_reference = 1;
	case reference = 2;
	case move = 3;
}

/** One concrete native parameter; no source semantic decisions are retained here. */
final readonly class cpp_adapter_parameter
{
	public type_definition $type;
	public string $name;
	public cpp_adapter_mode $mode;

	public function __construct(type_definition $type, string $name, cpp_adapter_mode $mode)
	{
		$this->type = $type;
		$this->name = $name;
		$this->mode = $mode;
	}

	/** Spell the concrete native parameter mode without admitting a source borrow feature. */
	public function declaration(): string
	{
		$type = $this->type->cpp_type();
		return match ($this->mode) {
			cpp_adapter_mode::value => $type,
			cpp_adapter_mode::const_reference => 'const ' . $type . '&',
			cpp_adapter_mode::reference => $type . '&',
			cpp_adapter_mode::move => $type . '&&',
		} . ' ' . $this->name;
	}
}

/** Private lowering request supplied by a pattern owner; native signature and body types determine specialization identity. */
final readonly class cpp_inline_adapter
{
	/** PROPERTIES */
	public string $pattern;
	/** @var cpp_adapter_parameter[] */
	public array $parameters /** list<cpp_adapter_parameter> */;
	public type_definition $result;
	/** @var type_definition[] Native non-owning concrete types used only by the body; also part of specialization identity. */
	public array $body_types /** list<type_definition> */;
	public bool $requires_rtti;
	/** The result borrows an adjusted pointer from the input owner. */
	public bool $pointer_result;
	public string $body;
	public bool $noexcept;
	/** @var string[] Explicit runtime provider headers needed by the pattern body. */
	public array $headers /** list<string> */;
	/** Occurrence-specific remaining prepared conversion; excluded from native adapter identity. */
	public int $continuation /** uint16 */;

	/** CONSTRUCTOR */
	/** Retain a concrete pattern expansion; this is not a general C++ template parser. @param cpp_adapter_parameter[] $parameters
	 * @param type_definition[] $body_types
	 * @param string[] $headers
	 */
	public function __construct(string $pattern, array $parameters /** list<cpp_adapter_parameter> */, type_definition $result,
		string $body, bool $noexcept, int $continuation /** uint16 */ = value_conversion::identity, array $headers /** list<string> */ = [],
		array $body_types /** list<type_definition> */ = [], bool $requires_rtti = false, bool $pointer_result = false)
	{
		$this->pattern = $pattern;
		$this->body_types = $body_types;
		$this->requires_rtti = $requires_rtti;
		$this->pointer_result = $pointer_result;
		$this->parameters = $parameters;
		$this->result = $result;
		$this->body = $body;
		$this->noexcept = $noexcept;
		$this->continuation = $continuation;
		$this->headers = $headers;
	}

	/** METHODS */
	/** Native spelling intentionally merges required/optional identities with identical storage. */
	public function key(): string
	{
		$parts = [$this->pattern, $this->result->cpp_type(), $this->noexcept ? 'noexcept' : 'throwing'];
		foreach ($this->parameters as $parameter) {
			$parts[] = $parameter->type->cpp_type();
			$parts[] = $parameter->mode->name;
		}
		foreach ($this->body_types as $type) $parts[] = 'body:' . $type->cpp_type();
		if ($this->pointer_result) $parts[] = 'pointer_result';
		if ($this->requires_rtti) $parts[] = 'requires_rtti';
		return implode("\0", $parts);
	}
}

/** Shared-view pattern consumes an already-admitted conversion; ownership transfer is explicit in concrete C++. */
final class Cpp_Shared_View
{
	/** Check before adopting the source owner. A borrowed present owner acquires one reference. */
	public static function implicit(type_definition $source, type_definition $target, bool $required, View_Result $result): cpp_inline_adapter
	{
		$borrow = $result === View_Result::acquire;
		$body = $required ? "\tif (!source.ptr) ::scpp::throw_empty_owner();\n" : '';
		$body .= "\t" . $target->cpp_type() . " result;\n\tresult.view = source.view;\n\tresult.ptr = source.ptr;\n";
		$body .= $borrow ? "\tif (source.ptr) source.ptr->retain_strong();\n" : "\tsource.ptr = nullptr;\n\tsource.view = nullptr;\n";
		return new cpp_inline_adapter($required ? 'required_implicit_view' : 'implicit_view',
			[new cpp_adapter_parameter($source, 'source', $borrow ? cpp_adapter_mode::const_reference : cpp_adapter_mode::value)],
			$target, $body . "\treturn result;\n", !$required, headers: ['scpp/owner_access.hpp']);
	}

	public static function request(type_definition $source, type_definition $target, bool $required): cpp_inline_adapter
	{
		$body = "\t" . $target->cpp_type() . " result;\n\tresult.view = source.view;\n\tresult.ptr = source.ptr;\n"
			. "\tsource.ptr = nullptr;\n\tsource.view = nullptr;\n\treturn result;\n";
		return new cpp_inline_adapter('shared_view', [new cpp_adapter_parameter($source, 'source', cpp_adapter_mode::value)],
			$target, $body, true, $required ? value_conversion::require_owner : value_conversion::identity, ['scpp/owner_access.hpp']);
	}
}

/** Bind or project a prepared intersection while preserving its single strong owner. */
final class Cpp_Intersection_View
{
	/** Select the prepared pointer view and acquire or transfer the same control block. */
	public static function request(type_definition $source, type_definition $target, int $conversion, bool $preserve = false): cpp_inline_adapter
	{
		$owner = $source instanceof intersection_type_definition ? 'source.base' : 'source';
		$view = $conversion === value_conversion::intersection_capability ? 'source.capability' : $owner . '.view';
		$body = "\t" . $target->cpp_type() . " result;\n";
		$destination = 'result';
		if ($target instanceof intersection_type_definition) {
			$body .= "\tresult.capability = $view;\n";
			$view = $owner . '.view';
			$destination .= '.base';
		}
		$body .= "\t$destination.view = $view;\n\t$destination.ptr = $owner.ptr;\n";
		$body .= $preserve ? "\tif ($owner.ptr) $owner.ptr->retain_strong();\n" : "\t$owner.ptr = nullptr;\n";
		$pattern = $target instanceof intersection_type_definition ? 'bind_intersection_' : 'project_intersection_';
		return new cpp_inline_adapter($pattern . $conversion, [new cpp_adapter_parameter($source, 'source', $preserve ? cpp_adapter_mode::const_reference : cpp_adapter_mode::value)],
			$target, $body . "\treturn result;\n", true);
	}
}

/** Source-private adapter demand. Bundle assembly merges text; canonical types and prepared ASTs remain immutable. */
final class Cpp_Adapters
{
	/** PROPERTIES */
	/** @var cpp_inline_adapter[] */
	private array $requests /** array<string,cpp_inline_adapter> */ = [];
	private readonly string $root;

	/** CONSTRUCTOR */
	public function __construct(string $root)
	{
		$this->root = $root;
	}

	/** METHODS */
	/** Request only when lowering an actual use; deterministic keys deduplicate across contexts and units. @param string[] $arguments */
	public function call(cpp_inline_adapter $request, array $arguments /** list<string> */): string
	{
		if (count($arguments) !== count($request->parameters)) throw new \LogicException('Adapter argument count mismatch');
		$key = hash('sha256', $this->root . "\0" . $request->key());
		if (isset($this->requests[$key]) && ($this->definition($key, $this->requests[$key]) !== $this->definition($key, $request)
			|| $this->requests[$key]->headers !== $request->headers)) {
			throw new \LogicException('Conflicting concrete adapter pattern expansion');
		}
		$this->requests[$key] ??= $request;
		return 'scpp_adapter_' . $key . '(' . implode(', ', $arguments) . ')';
	}

	/** Complete dependency identities, consumed by the existing unit declaration planner. @return \Generator<type_definition> */
	public function dependencies(): \Generator
	{
		foreach ($this->requests as $request) {
			yield $request->result;
			yield from $request->body_types;
			foreach ($request->parameters as $parameter) yield $parameter->type;
		}
	}

	/** Emit only this unit's demand; guarded fragments follow complete dependencies in the including unit. @return string[] */
	public function files(): array /** array<string,string> */
	{
		$files = [];
		ksort($this->requests, \SORT_STRING);
		foreach ($this->requests as $key => $request) {
			$guard = 'SCPP_INLINE_ADAPTER_' . strtoupper($key);
			$includes = $request->requires_rtti
				? "#if !defined(__GXX_RTTI) && !defined(_CPPRTTI)\n#error \"Simple C++ checked downcasts require native RTTI\"\n#endif\n" : '';
			foreach ($request->headers as $header) $includes .= '#include <' . $header . ">\n";
			$files['units/' . $key . '.hpp'] = "// Concrete inline adapter; include after its complete type dependencies.\n#ifndef $guard\n#define $guard\n"
				. $includes . Cpp_Emitter::namespace_body($this->root, $this->definition($key, $request)) . "#endif\n";
		}
		return $files;
	}

	/** Render a concrete signature and its owner-supplied body without type inference. */
	private function definition(string $key, cpp_inline_adapter $request): string
	{
		$parameters = array_map(static fn(cpp_adapter_parameter $parameter): string => $parameter->declaration(), $request->parameters);
		return 'inline ' . $request->result->cpp_type() . ($request->pointer_result ? '*' : '') . ' scpp_adapter_' . $key . '(' . implode(', ', $parameters) . ')'
			. ($request->noexcept ? ' noexcept' : '') . " {\n" . $request->body . "}\n";
	}
}
