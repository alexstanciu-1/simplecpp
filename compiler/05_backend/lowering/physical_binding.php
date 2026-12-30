<?php

declare(strict_types=1);
namespace scpp\compiler;

require_once __DIR__ . '/descriptor.php';

/** Replacement may alias the source. Commit consumes an independent stage. Relocation starts fresh storage. */
enum physical_operation
{
	case initialize;
	case acquire;
	case replace;
	case relocate;
	case commit;
	case retire;
	case discard;

	public static function write(bool $fresh, bool $consume): self
	{
		if ($consume) return $fresh ? self::relocate : self::commit;
		return $fresh ? self::acquire : self::replace;
	}

	public function fresh(): bool
	{
		return $this === self::initialize || $this === self::acquire || $this === self::relocate;
	}

	public function consumes(): bool
	{
		return $this === self::relocate || $this === self::commit;
	}
}

/** Role of the physical operand within the selected calling convention. */
enum physical_target
{
	case member;
	case snapshot;
	case descriptor;
	case owner;
	case native;
	case record;
	case handle;
	case owned;
}

/** A primitive can be invoked directly, through a published provider or through a caller parameter. */
enum physical_route
{
	case direct;
	case intrinsic;
	case provider;
	case composed;
	case descriptor;
}

/** Operations without an existing instruction opcode. */
enum physical_primitive
{
	case direct;
	case nullable_text;
	case optional_record;
	case product;
	case empty_owner;
	case transfer_owner;
	case release;
	case release_private;
}

/** A resolved implementation owns no places, expressions or pending cleanup actions. */
final class physical_binding
{
	public private(set) physical_operation $operation;
	public private(set) physical_route $route;
	public private(set) string $kind;
	public private(set) physical_primitive|element_action|field_lifetime|owner_opcode|sequence_assignment|string_transfer|scalar_opcode|native_destructor|builtin_drop $primitive;
	public private(set) bool $may_throw;
	public private(set) ?string $private_range;

	/** Only a private snapshot may use an unpublished range release. */
	public function __construct(physical_operation $operation, physical_route $route, string $kind,
		physical_primitive|element_action|field_lifetime|owner_opcode|sequence_assignment|string_transfer|scalar_opcode|native_destructor|builtin_drop $primitive,
		bool $may_throw = false, ?string $private_range = null)
	{
		$this->operation = $operation;
		$this->route = $route;
		$this->kind = $kind;
		$this->primitive = $primitive;
		$this->may_throw = $may_throw;
		$this->private_range = $private_range;
	}
}
