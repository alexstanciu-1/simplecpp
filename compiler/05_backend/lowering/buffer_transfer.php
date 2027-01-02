<?php

declare(strict_types=1);
namespace scpp\compiler;

/** The source place selects its owner representation, including synthetic text temporaries. */
#[Stage(Stage::LOWERING)]
#[Subject(Subject::COLLECTIONS)]
#[Responsibilities(Responsibility::STORAGE, Responsibility::LIFETIME)]
#[MigrationPending('M12')]
enum physical_transfer_layout
{
	case buffer;
	case sparse;
	case text;
	case builder;
	case parts;

	/** Both builder layouts transfer their backing through the bound owner plan. */
	public function builder_owner(): bool
	{
		return $this === self::builder || $this === self::parts;
	}
}

/** A commit publishes the incoming owner before retiring potentially observable elements. */
#[Stage(Stage::LOWERING)]
#[Subject(Subject::COLLECTIONS)]
#[Responsibilities(Responsibility::STORAGE, Responsibility::LIFETIME)]
#[MigrationPending('M12')]
enum physical_transfer_action
{
	case sparse_copy;
	case sparse_move;
	case copy;
	case commit;
	case move;
}

/** One owner transfer with the selected element lifetime and the full relocation width. */
#[Stage(Stage::LOWERING)]
#[Subject(Subject::COLLECTIONS)]
#[Responsibilities(Responsibility::STORAGE, Responsibility::LIFETIME)]
#[MigrationPending('M12')]
final class physical_buffer_transfer
{
	public private(set) physical_transfer_layout $layout;
	/** The canonical byte owner is supplied by the sealed target module. */
	public private(set) ?string $key;
	public private(set) physical_transfer_action $action;
	public private(set) ?int $bytes /** ?uint64 */;
	public private(set) bool $parts;

	/** Select the complete owner action before any destination address is encoded. */
	public function __construct(physical_transfer_layout $layout, ?string $key, bool $move, ?physical_element_binding $element)
	{
		if (($layout === physical_transfer_layout::text) !== ($key === null)
			|| (($layout === physical_transfer_layout::buffer) !== ($element !== null))
			|| ($element && ($element->slot !== compact_buffer::child($key)))) {
			throw new \LogicException('Inconsistent buffer transfer element');
		}
		$this->layout = $layout;
		$this->key = $key;
		$this->parts = $layout === physical_transfer_layout::parts;
		$this->action = match (true) {
			$layout === physical_transfer_layout::sparse => $move ? physical_transfer_action::sparse_move : physical_transfer_action::sparse_copy,
			!$move => physical_transfer_action::copy,
			default => $element?->owner_move ?? physical_transfer_action::move,
		};
		// The parts builder moves its trailing count together with its owner.
		$this->bytes = match (true) {
			$this->action !== physical_transfer_action::move => 0,
			$key === null => null,
			default => compact_buffer::bytes($key) + ($this->parts ? 8 : 0),
		};
	}
}

/** The two legal transfers of a concrete owner share one source representation. */
#[Stage(Stage::LOWERING)]
#[Subject(Subject::COLLECTIONS)]
#[Responsibilities(Responsibility::STORAGE, Responsibility::LIFETIME)]
#[MigrationPending('M12')]
final class physical_owner_transfers
{
	/** Owned replacement and relocation plans. */
	public private(set) physical_buffer_transfer $copy;
	public private(set) physical_buffer_transfer $move;

	public function __construct(physical_transfer_layout $layout, ?string $key, ?physical_element_binding $element = null)
	{
		$this->copy = new physical_buffer_transfer($layout, $key, false, $element);
		$this->move = new physical_buffer_transfer($layout, $key, true, $element);
	}

	/** Consume the operation already selected for the destination or return edge. */
	public function for_operation(sequence_assignment|string_transfer|scalar_return|scalar_opcode|field_lifetime $op): physical_buffer_transfer
	{
		return match ($op) {
			sequence_assignment::copy, string_transfer::copy, string_transfer::replace, scalar_return::string,
			scalar_return::result, scalar_opcode::error_assign, scalar_opcode::collection_assign,
			field_lifetime::copy, field_lifetime::copy_new => $this->copy,
			sequence_assignment::move, string_transfer::move, scalar_return::string_transfer,
			scalar_return::sequence_transfer, scalar_opcode::collection_move_replace,
			field_lifetime::move, field_lifetime::move_new => $this->move,
			default => throw new \LogicException('Unqualified owner transfer'),
		};
	}
}

/** Select the range acquisition independently of the order in which published rows retire. */
#[Stage(Stage::LOWERING)]
#[Subject(Subject::COLLECTIONS)]
#[Responsibilities(Responsibility::STORAGE, Responsibility::LIFETIME)]
#[MigrationPending('M12')]
enum physical_range_acquisition
{
	case bytes;
	case bound;
	case forwarded;
}

/** One range provider shared by all header widths and inline extents of the owner. */
#[Stage(Stage::LOWERING)]
#[Subject(Subject::COLLECTIONS)]
#[Responsibilities(Responsibility::DESCRIPTORS, Responsibility::LIFETIME)]
#[MigrationPending('M12')]
final class physical_range_binding
{
	/** Owned physical range operand. */
	public private(set) lowered_descriptor $descriptor;
	public private(set) physical_range_acquisition $acquisition;

	/** Forwarded nullable rows keep the guarded payload's ordinary acquisition. */
	public function __construct(string $provider, physical_element_binding $element)
	{
		$this->descriptor = lowered_descriptor::range($provider);
		if ($this->descriptor->slot !== $element->slot) {
			throw new \LogicException('Mismatched range provider');
		}
		$this->acquisition = match (true) {
			$element->trivial => physical_range_acquisition::bytes,
			($this->descriptor->role === descriptor_role::forward_buffer)
				&& !$element->record?->nullable_inline_element => physical_range_acquisition::forwarded,
			default => physical_range_acquisition::bound,
		};
	}
}
