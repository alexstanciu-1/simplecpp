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

	/** The sparse provider owns its transfer. The parts builder moves its trailing count with the header. */
	public function needs_element(bool $move): bool
	{
		return $move && $this !== self::sparse && $this !== self::parts;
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
	public private(set) string $key;
	public private(set) physical_transfer_action $action;
	public private(set) int $bytes /** uint64 */;
	public private(set) bool $parts;

	/** Combine the selected layout and move action with the supplied physical owner key. */
	public function __construct(physical_transfer_layout $layout, string $key, bool $move, ?physical_element_binding $element)
	{
		if ($layout->needs_element($move) !== ($element !== null) || ($element && $element->slot !== compact_buffer::child($key))) {
			throw new \LogicException('Inconsistent buffer transfer element');
		}
		$this->key = $key;
		$this->parts = $layout === physical_transfer_layout::parts;
		$this->action = match (true) {
			$layout === physical_transfer_layout::sparse => $move ? physical_transfer_action::sparse_move : physical_transfer_action::sparse_copy,
			!$move => physical_transfer_action::copy,
			$this->parts => physical_transfer_action::move,
			default => $element->owner_move,
		};
		// The parts builder carries one trailing int64 length. Reset it along with the source header.
		$this->bytes = $this->action === physical_transfer_action::move ? compact_buffer::bytes($key) + ($this->parts ? 8 : 0) : 0;
	}
}
