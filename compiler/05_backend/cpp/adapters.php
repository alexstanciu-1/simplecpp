<?php

declare(strict_types=1);
namespace scpp\compiler;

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
		$key = Cpp_Identifier::qualified_path($request->key());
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
			$guard = 'SCPP_INLINE_ADAPTER_' . Cpp_Identifier::qualified_path($this->root) . '_' . $key;
			$includes = $request->requires_rtti
				? "#if !defined(__GXX_RTTI) && !defined(_CPPRTTI)\n#error \"Simple C++ checked downcasts require native RTTI\"\n#endif\n" : '';
			foreach ($request->headers as $header) $includes .= '#include <' . $header . ">\n";
			$files['units/adapter_' . $key . '.hpp'] = "// Concrete inline adapter; include after its complete type dependencies.\n#ifndef $guard\n#define $guard\n"
				. $includes . Cpp_Namespace::body($this->root, $this->definition($key, $request)) . "#endif\n";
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
