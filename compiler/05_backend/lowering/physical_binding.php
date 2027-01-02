<?php

declare(strict_types=1);
namespace scpp\compiler;

require_once __DIR__ . '/descriptor.php';

/**
 * Replacement may alias the source. Commit consumes an independent stage. Relocation starts fresh storage.
 * Stage 3: bind the same approved operation for direct and descriptor operands.
 */
#[Stage(Stage::LOWERING)]
#[Subject(Subject::OPERATIONS)]
#[Responsibilities(Responsibility::PHYSICAL_RESOLUTION, Responsibility::PROVIDERS)]
#[MigrationPending('M03')]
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

/**
 * Role of the physical operand within the selected calling convention.
 * Stage 3: bind the same approved operation for direct and descriptor operands.
 */
#[Stage(Stage::LOWERING)]
#[Subject(Subject::OPERATIONS)]
#[Responsibilities(Responsibility::PHYSICAL_RESOLUTION, Responsibility::PROVIDERS)]
#[MigrationPending('M03')]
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

/**
 * A primitive can be invoked directly, through a published provider or through a caller parameter.
 * Stage 3: bind the same approved operation for direct and descriptor operands.
 */
#[Stage(Stage::LOWERING)]
#[Subject(Subject::OPERATIONS)]
#[Responsibilities(Responsibility::PHYSICAL_RESOLUTION, Responsibility::PROVIDERS)]
#[MigrationPending('M03')]
enum physical_route
{
	case direct;
	case intrinsic;
	case provider;
	case composed;
	case descriptor;
	case supplied;
}

/**
 * Operations without an existing instruction opcode.
 * Stage 3: bind the same approved operation for direct and descriptor operands.
 */
#[Stage(Stage::LOWERING)]
#[Subject(Subject::OPERATIONS)]
#[Responsibilities(Responsibility::PHYSICAL_RESOLUTION, Responsibility::PROVIDERS)]
#[MigrationPending('M03')]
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

/**
 * A resolved implementation owns no places, expressions or pending cleanup actions.
 * Stage 3: bind the same approved operation for direct and descriptor operands.
 */
#[Stage(Stage::LOWERING)]
#[Subject(Subject::OPERATIONS)]
#[Responsibilities(Responsibility::PHYSICAL_RESOLUTION, Responsibility::PROVIDERS)]
#[MigrationPending('M03')]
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

/**
 * An integer calculation has either a fixed execution width or one identified caller projection.
 * Stage 3: bind the same approved operation for direct and descriptor operands.
 */
#[Stage(Stage::LOWERING)]
#[Subject(Subject::OPERATIONS)]
#[Responsibilities(Responsibility::PHYSICAL_RESOLUTION, Responsibility::PROVIDERS)]
#[MigrationPending('M03')]
final class physical_integer_binding
{
	public private(set) scalar_opcode|binary_operator|element_action $primitive;
	public private(set) ?lowered_descriptor $descriptor;
	public private(set) ?int $bits /** ?uint8 */;
	public private(set) ?bool $signed;
	public private(set) scalar_opcode|element_action|null $restore;

	/** A quotient retains its operator because both variants share a checked IR instruction. */
	public function __construct(scalar_opcode|binary_operator|element_action $primitive, type_definition $type,
		?lowered_descriptor $descriptor, scalar_opcode|element_action|null $restore = null)
	{
		$this->primitive = $primitive;
		$this->descriptor = $descriptor;
		$this->signed = $descriptor ? null : $type->integer_is_signed();
		$this->bits = $descriptor ? null : $type->integer_value_bits() + (int)$this->signed;
		$this->restore = $restore;
	}
}

/** One typed entry, supplied by a caller or resolved at a closed substitution. */
#[Stage(Stage::LOWERING)]
#[Subject(Subject::CALLS)]
#[Responsibilities(Responsibility::PHYSICAL_RESOLUTION, Responsibility::PROVIDERS)]
#[MigrationPending('M04')]
final class physical_call_binding
{
	public private(set) physical_route $route;

	public function __construct(public private(set) typed_adapter_requirement $requirement,
		public private(set) string $entry, ?int $input /** uint32 */)
	{
		$this->route = $input === null ? physical_route::direct : physical_route::supplied;
		if ($entry === '' || ($input !== null && ($input < 0 || $entry !== "adapter$input")))
			throw new \LogicException('Invalid physical call entry');
	}

	public function operand(): scalar_place
	{
		return new scalar_place($this->entry, $this->route === physical_route::direct ? 'function' : 'callback');
	}
}
