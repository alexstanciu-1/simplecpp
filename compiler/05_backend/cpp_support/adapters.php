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
final class cpp_adapter_parameter
{
	public private(set) type_definition $type;
	public private(set) string $name;
	public private(set) cpp_adapter_mode $mode;

	public function __construct(type_definition $type, string $name, cpp_adapter_mode $mode, private bool $may_fold = false)
	{
		$this->type = $type;
		$this->name = $name;
		$this->mode = $mode;
	}

	/** Spell the concrete native parameter mode without admitting a source borrow feature. */
	public function declaration(): string
	{
		$type = $this->type->cpp_type();
		return ($this->may_fold ? '[[maybe_unused]] ' : '') . match ($this->mode) {
			cpp_adapter_mode::value => $type,
			cpp_adapter_mode::const_reference => 'const ' . $type . '&',
			cpp_adapter_mode::reference => $type . '&',
			cpp_adapter_mode::move => $type . '&&',
		} . ' ' . $this->name;
	}
}

/** Private lowering request supplied by a pattern owner; native signature and body types determine specialization identity. */
final class cpp_inline_adapter
{
	/** PROPERTIES */
	public private(set) string $pattern;
	/** @var cpp_adapter_parameter[] */
	public private(set) array $parameters /** list<cpp_adapter_parameter> */;
	public private(set) type_definition $result;
	/** @var type_definition[] Native non-owning concrete types used only by the body; also part of specialization identity. */
	public private(set) array $body_types /** list<type_definition> */;
	public private(set) bool $requires_rtti;
	/** The result borrows an adjusted pointer from the input owner. */
	public private(set) bool $pointer_result;
	public private(set) string $body;
	public private(set) bool $noexcept;
	/** @var string[] Explicit runtime provider headers needed by the pattern body. */
	public private(set) array $headers /** list<string> */;
	/** Occurrence-specific remaining prepared conversion; excluded from native adapter identity. */
	public private(set) int $continuation /** uint16 */;

	/** CONSTRUCTOR */
	/** Retain a concrete pattern expansion; this is not a general C++ template parser. @param cpp_adapter_parameter[] $parameters
	 * @param type_definition[] $body_types
	 * @param string[] $headers
	 */
	public function __construct(string $pattern, array $parameters /** list<cpp_adapter_parameter> */, type_definition $result,
		string $body, bool $noexcept, int $continuation /** uint16 */ = value_conversion::identity, array $headers /** list<string> */ = [],
		array $body_types /** list<type_definition> */ = [], bool $requires_rtti = false, bool $pointer_result = false,
		public private(set) ?string $variant = null)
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
	/** Include the declaring payload when emitting a direct shared conversion. */
	public static function request(type_definition $source, type_definition $target, bool $required): cpp_inline_adapter
	{
		$body = "\t" . $target->cpp_type() . " result;\n\tresult.view = source.view;\n\tresult.ptr = source.ptr;\n"
			. "\tsource.ptr = nullptr;\n\tsource.view = nullptr;\n\treturn result;\n";
		$payload = Resolved_Value::shared_payload($source);
		return new cpp_inline_adapter('shared_view', [new cpp_adapter_parameter($source, 'source', cpp_adapter_mode::value)],
			$target, $body, true, $required ? value_conversion::require_owner : value_conversion::identity, ['scpp/owner_access.hpp'],
			$payload !== null ? [$payload] : []);
	}
}
