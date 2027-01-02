<?php

declare(strict_types=1);
namespace scpp\compiler;

/**
 * Concrete provider roles are distinct from the ordered demands in a generic declaration.
 * Stage 3: retain descriptor roles when sharing concrete provider selection.
 */
#[Stage(Stage::LOWERING)]
#[Subject(Subject::OPERATIONS)]
#[Responsibilities(Responsibility::DESCRIPTORS, Responsibility::PROVIDERS)]
#[MigrationPending('M03')]
enum descriptor_role
{
	case element;
	case member;
	case buffer;
	case forward_buffer;
	case initialize;
	case key_hash;
	case presence;
	case key_equal;
	case equality;
	case policy;
	case inline_codec;
	case storage;
	case parameter;
	case required;
}

/**
 * One physical argument. ABI spellings are produced here and never used to infer a binder.
 * Stage 3: retain descriptor roles when sharing concrete provider selection.
 */
#[Stage(Stage::LOWERING)]
#[Subject(Subject::OPERATIONS)]
#[Responsibilities(Responsibility::DESCRIPTORS, Responsibility::PROVIDERS)]
#[MigrationPending('M03')]
final class lowered_descriptor
{
	/** PROPERTIES */
	public private(set) descriptor_role $role;
	public private(set) string $slot;
	public private(set) string $name;

	/** CONSTRUCTOR */
	/** The required-delivery adapter depends on the ordinary shared element provider. */
	public function __construct(descriptor_role $role, string $slot, public private(set) ?table_provider $table = null,
		public private(set) ?physical_member_layout $member = null)
	{
		if ($slot === '' || ($role === descriptor_role::required && $slot !== 'shared')) {
			throw new \LogicException("Invalid $role->name descriptor slot");
		}
		$this->role = $role;
		$this->slot = $slot;
		$this->name = match ($role) {
			descriptor_role::element => "element_$slot",
			descriptor_role::member => "member_$slot",
			descriptor_role::buffer => "buffer_$slot",
			descriptor_role::forward_buffer => "buffer_forward_$slot",
			descriptor_role::initialize => "init_$slot",
			descriptor_role::key_hash => "key_hash_$slot",
			descriptor_role::presence => "presence_$slot",
			descriptor_role::key_equal => "key_equal_$slot",
			descriptor_role::equality => "equal_$slot",
			descriptor_role::policy => "policy_$slot",
			descriptor_role::inline_codec => "inline_codec_$slot",
			descriptor_role::storage, descriptor_role::parameter => $slot,
			descriptor_role::required => 'element_required',
		};
	}

	/** METHODS */
	public function range_provider(): ?string
	{
		return match ($this->role) {
			descriptor_role::buffer => $this->slot,
			descriptor_role::forward_buffer => "forward_$this->slot",
			default => null,
		};
	}

	/** STATIC METHODS */
	/** A forward range changes retirement order while preserving its underlying element slot. */
	public static function forward_slot(string $provider): ?string
	{
		return str_starts_with($provider, 'forward_') ? substr($provider, 8) : null;
	}

	public static function range(string $provider): self
	{
		$slot = self::forward_slot($provider);
		return $slot === null ? new self(descriptor_role::buffer, $provider)
			: new self(descriptor_role::forward_buffer, $slot);
	}

	/**
	 * Plain operands are names in the enclosing function. A concrete provider is always explicit.
	 * Stage 3: normalize forwarded slots and concrete bindings at the operand boundary.
	 */
	#[Action('descriptor_operand')]
	#[Consumes(Contract::SEMANTIC_OPERATION)]
	#[Produces(Contract::PHYSICAL_OPERATION)]
	public static function operand(self|string $operand): self
	{
		return is_string($operand) ? new self(descriptor_role::parameter, $operand) : $operand;
	}
}

/**
 * Leaf and composition strategies for the dense physical descriptor ABI.
 * Stage 3: retain descriptor roles when sharing concrete provider selection.
 */
#[Stage(Stage::LOWERING)]
#[Subject(Subject::OPERATIONS)]
#[Responsibilities(Responsibility::DESCRIPTORS, Responsibility::PROVIDERS)]
#[MigrationPending('M03')]
enum physical_element_kind
{
	case trivial;
	case boxed;
	case nullable;
	case tagged_text;
	case tagged;
	case compound;
	case strong;
	case weak;
	case text;
	case builder;
	case dense_owner;
	case unavailable;
}

/**
 * Guarded values and non-erased owners can need a separate operation for private copies.
 * Stage 3: retain descriptor roles when sharing concrete provider selection.
 */
#[Stage(Stage::LOWERING)]
#[Subject(Subject::OPERATIONS)]
#[Responsibilities(Responsibility::DESCRIPTORS, Responsibility::PROVIDERS)]
#[MigrationPending('M03')]
final class physical_element_binding
{
	/** PROPERTIES */
	public private(set) string $slot;
	public private(set) ?lowered_layout $record;
	public private(set) physical_element_kind $kind;
	public private(set) ?string $owner;
	public private(set) bool $integer;
	public private(set) bool $private_discard;
	public private(set) string $service;
	public private(set) string $leaf_service;
	public private(set) bool $trivial;

	/** CONSTRUCTOR */
	/** A nested owner requires composition in addition to the leaf's own service. */
	public function __construct(string $slot, ?lowered_layout $record, physical_element_kind $kind, ?string $owner, bool $private_discard)
	{
		$this->slot = $slot;
		$this->record = $record;
		$this->kind = $kind;
		$this->owner = $owner;
		$this->integer = $slot === 'i64' || in_array($slot, lowered_layout::NARROW_WORDS, true);
		$this->private_discard = $private_discard;
		$this->leaf_service = $record || $kind === physical_element_kind::boxed ? 'composed-elements' : "buffer-element:$slot";
		$this->service = $owner === null ? $this->leaf_service : 'composed-elements';
		$this->trivial = $kind === physical_element_kind::trivial;
	}

	/** METHODS */
	public function composed(): bool
	{
		return match ($this->kind) {
			physical_element_kind::compound, physical_element_kind::strong, physical_element_kind::weak => true,
			physical_element_kind::dense_owner => compact_buffer::erased_owner($this->owner),
			default => false,
		};
	}
}
