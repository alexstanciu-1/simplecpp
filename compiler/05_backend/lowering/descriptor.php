<?php

declare(strict_types=1);
namespace scpp\compiler;

require_once __DIR__ . '/buffer_transfer.php';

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

/** Delivery is selected for each call position, independently of the provider's source role. */
#[Stage(Stage::LOWERING)]
#[Subject(Subject::OPERATIONS)]
#[Responsibilities(Responsibility::DESCRIPTORS, Responsibility::PROVIDERS)]
#[MigrationPending('M03')]
enum descriptor_delivery
{
	case copy;
	case required;
	case transfer;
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
	public private(set) ?descriptor_delivery $delivery = null;
	public private(set) ?int $scratch /** uint32 */ = null;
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
	/** A provider may be used at different positions with different scratch limits. */
	public function projected(?descriptor_delivery $delivery, ?int $scratch /** uint32 */ = null): self
	{
		if ($delivery === null && $scratch === null) return $this;
		$operand = clone $this;
		$operand->delivery = $delivery;
		$operand->scratch = $scratch;
		return $operand;
	}

	/** Retain the sparse service requirement while sharing the ordinary comparison symbol. */
	public function sparse_equality(): self
	{
		if ($this->role !== descriptor_role::key_equal || $this->slot !== 'word') {
			throw new \LogicException("Unqualified sparse equality $this->slot");
		}
		$key = clone $this;
		$key->name = 'equal_word';
		return $key;
	}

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
	#[Migrated('M03')]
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
	/** Owned ordinary operand, including the fallback used by forwarded range operations. */
	public private(set) lowered_descriptor $descriptor;
	/** Owned child operand for an erased dense owner. */
	public private(set) ?lowered_descriptor $child;
	/** @var lowered_descriptor[] Owned field operands in physical layout order. */
	public private(set) array $members /** array<string,lowered_descriptor> */;
	public private(set) string $slot;
	public private(set) ?lowered_layout $record;
	public private(set) physical_element_kind $kind;
	public private(set) ?string $owner;
	public private(set) bool $integer;
	public private(set) bool $private_discard;
	public private(set) string $service;
	public private(set) string $leaf_service;
	/** Managed elements may observe the destination during retirement, after its replacement is live. */
	public private(set) physical_transfer_action $owner_move;
	public private(set) bool $trivial;
	public private(set) bool $composed;
	public private(set) ?string $forward_service;
	public private(set) ?int $storage_limit /** uint32 */;

	/** A nested owner requires composition in addition to the leaf's own service. */
	public function __construct(string $slot, ?lowered_layout $record, physical_element_kind $kind, ?string $owner, bool $private_discard,
		bool $authored_forward = false)
	{
		$this->slot = $slot;
		$this->descriptor = new lowered_descriptor(descriptor_role::element, $slot);
		$this->record = $record;
		$this->kind = $kind;
		$this->owner = $owner;
		$this->integer = $slot === 'i64' || in_array($slot, lowered_layout::NARROW_WORDS, true);
		$this->private_discard = $private_discard;
		$this->forward_service = match (true) {
			$kind === physical_element_kind::nullable && $private_discard => Runtime_Requirements::NULLABLE_HASH_RANGE_DISCARD,
			$authored_forward => Runtime_Requirements::AUTHORED_HASH_RANGE,
			default => null,
		};
		// Record strides are limited by the individual caller's scratch obligations.
		$this->storage_limit = $record ? null : ($owner === null ? Generic_Capabilities::SLOT_BYTES : Generic_Capabilities::INLINE_OWNER_BYTES);
		$this->leaf_service = $record || $kind === physical_element_kind::boxed ? 'composed-elements' : "buffer-element:$slot";
		$this->service = $owner === null ? $this->leaf_service : 'composed-elements';
		$this->trivial = $kind === physical_element_kind::trivial;
		$this->owner_move = $this->trivial ? physical_transfer_action::move : physical_transfer_action::commit;
		$this->composed = match ($kind) {
			physical_element_kind::compound, physical_element_kind::strong, physical_element_kind::weak => true,
			physical_element_kind::dense_owner => compact_buffer::erased_owner($this->owner),
			default => false,
		};
		$this->child = ($owner !== null) && $this->composed
			? new lowered_descriptor(descriptor_role::element, compact_buffer::child($owner)) : null;
		$this->members = match ($kind) {
			physical_element_kind::compound, physical_element_kind::tagged => iterator_to_array($record->descriptor_fields()),
			default => [],
		};
	}
}

/** Empty representation to restore after a private buffer parameter has moved. */
#[Stage(Stage::LOWERING)]
#[Subject(Subject::COLLECTIONS)]
#[Responsibilities(Responsibility::STORAGE, Responsibility::LIFETIME)]
#[MigrationPending('M12')]
enum physical_buffer_reset
{
	case unavailable;
	case unchanged;
	case text;
	case handle;
	case product;
}

/** Bind each physical slot once for the publishing unit and its private body drop entries. */
#[Stage(Stage::LOWERING)]
#[Subject(Subject::OPERATIONS)]
#[Responsibilities(Responsibility::DESCRIPTORS, Responsibility::PROVIDERS)]
#[MigrationPending('M03')]
final class Physical_Elements
{
	/** PROPERTIES */
	/** @var physical_element_binding[] Indexed by canonical physical slot within this generation. */
	public private(set) array $slots /** array<string,physical_element_binding> */ = [];

	/** @var physical_range_binding[] Owned providers indexed independently of header geometry. */
	public private(set) array $ranges /** array<string,physical_range_binding> */ = [];

	/** @var physical_owner_transfers[] Owned plans for dense and sparse concrete owners. */
	private array $owners /** array<string,physical_owner_transfers> */ = [];

	/** Owned intrinsic plans also serve erased text projections, captures and cursor staging. */
	public private(set) physical_owner_transfers $text;
	/** The same intrinsic text equality serves direct text and boxed table operations. */
	public private(set) lowered_descriptor $text_equality;
	private physical_owner_transfers $builder;
	private physical_owner_transfers $parts;

	/** @var physical_buffer_reset[] Selected once for each transferred slot and inline member. */
	public private(set) array $resets /** array<string,physical_buffer_reset> */ = [];

	/** @var array[] Settled operands per shared call in this consuming unit. */
	public private(set) array $arguments /** array<int,list<?lowered_descriptor>> */ = [];

	/** CONSTRUCTOR */
	public function __construct()
	{
		$this->text = new physical_owner_transfers(physical_transfer_layout::text, null);
		$this->text_equality = new lowered_descriptor(descriptor_role::equality, 'text');
		$this->builder = new physical_owner_transfers(physical_transfer_layout::builder, library_value::bytes_builder->fields()['bytes']);
		$this->parts = new physical_owner_transfers(physical_transfer_layout::parts, library_value::parts_builder->fields()['parts']);
	}

	/** METHODS */
	/** Read a plan already published for the source representation. */
	public function transfers(scalar_place $source): physical_owner_transfers
	{
		return match ($source->transfer_layout) {
			physical_transfer_layout::text => $this->text,
			physical_transfer_layout::builder => $this->builder,
			physical_transfer_layout::parts => $this->parts,
			default => $this->owners[$source->transfer_layout->name . ':' . $source->buffer]
				?? throw new \LogicException("Unbound owner transfer $source->name"),
		};
	}

	/** Bind field projections as well as local and signature owners. @param lowered_layout[] $records */
	public function owner(string $key, bool $sparse, array $records /** array<string,lowered_layout> */): void
	{
		$slot = compact_buffer::child($key);
		$this->bind($slot, $records);
		$layout = $sparse ? physical_transfer_layout::sparse : physical_transfer_layout::buffer;
		$this->owners[$layout->name . ':' . $key] ??= new physical_owner_transfers($layout, $key, $sparse ? null : $this->slots[$slot]);
	}

	/** Bind the already verified projection to its caller, including a forwarded delivery companion. */
	public function argument(scalar_signature $call, int $position /** uint32 */, physical_projection $demand, ?lowered_descriptor $input,
		?physical_projection $source, ?lowered_slot_layout $layout): void
	{
		$id = spl_object_id($call);
		$this->arguments[$id][$position] = $input ? $this->project($call->shared, $demand, $input, $source, $layout) : null;
	}

	/** The plan's frame bound and the binder's own reservation both constrain a concrete slot. */
	private function project(shared_generic_plan $plan, physical_projection $demand, lowered_descriptor $input,
		?physical_projection $source, ?lowered_slot_layout $layout): ?lowered_descriptor
	{
		$role = $input->role;
		$slot = $input->slot;
		if ($demand->kind === generic_projection::delivery) {
			if ($source?->kind === generic_projection::delivery) return $input;
			return $input->projected($role === descriptor_role::required ? descriptor_delivery::required : descriptor_delivery::copy);
		}
		if ($role === descriptor_role::parameter) return $input;
		if ($role === descriptor_role::key_equal) return $input->sparse_equality();
		if ($demand->kind === generic_projection::transfer) {
			$reset = $this->reset($slot);
			if ($reset === physical_buffer_reset::unavailable || $reset === physical_buffer_reset::unchanged) return null;
			return $input->projected(descriptor_delivery::transfer);
		}
		if ($role === descriptor_role::initialize) {
			$record = $this->slots[$slot]->record ?? throw new \RuntimeException("Unsupported compact owner $slot");
			foreach ($record->physical_fields() as [, $mode, $extent]) {
				if ($mode !== 32 || $extent) throw new \RuntimeException("Unsupported compact owner $slot");
			}
			// Its prepared local offsets have already charged the entire owner.
			return $input;
		}
		if (!in_array($role, [descriptor_role::element, descriptor_role::buffer, descriptor_role::forward_buffer], true)) return $input;
		$limit = $plan->frame->descriptor_limit();
		$local = $plan->record?->limits[$demand->slot] ?? null;
		if ($local && $demand->kind === generic_projection::element) $limit = $limit === null ? $local : min($local, $limit);
		$element = $this->slots[$slot];
		if ($element->kind === physical_element_kind::unavailable) {
			throw new \RuntimeException("runtime_2 unsupported physical projection $input->name");
		}
		// Record padding without selected geometry can only be verified against the emitted layout.
		$geometry = $element->record ? $element->record->physical?->geometry : ($layout ?? new lowered_element_layout($slot))->geometry;
		if ($geometry && (!$geometry->fits_shared_storage($limit) || !$geometry->fits_shared_storage($element->storage_limit))) {
			throw new \RuntimeException("runtime_2 unsupported scratch $input->name");
		}
		return $input->projected(null, $limit);
	}

	/** @param lowered_layout[] $records Layouts already selected by the consuming body. */
	public function bind(string $slot, array $records /** array<string,lowered_layout> */): void
	{
		$bound = $this->slots[$slot] ?? null;
		$child = compact_buffer::dense_child($slot);
		if ($child !== null) $this->bind($child, $records);
		// An earlier body can mention an owner before a later body publishes its leaf layout.
		if ($bound && ($bound->record !== null || !isset($records[$slot]))) {
			if ($bound->private_discard || !$records) return;
			if ($child === null && !($bound->record?->nullable_inline_element && isset($records[$slot]))) return;
		}
		if ($slot === 'string_parts_builder' && !isset($records[$slot])) {
			$owner = library_value::parts_builder->fields()['parts'];
			$records[$slot] = new lowered_layout($slot, ['parts'=>'sequence', 'length'=>'i64'],
				sequence_elements: ['parts'=>new compact_buffer($owner)], managed_value: true, composed_range: true);
		}
		$element = $this->slots[$slot] = Physical_Resolver::element($slot, $records, []);
		// An opaque element may acquire a trivial overlay in a later consuming body.
		if ($bound && $bound->owner_move !== $element->owner_move) {
			foreach ($this->owners as $id => $plans) {
				$key = $plans->move->key;
				if ($plans->move->layout === physical_transfer_layout::buffer && compact_buffer::child($key) === $slot) {
					$this->owners[$id] = new physical_owner_transfers(physical_transfer_layout::buffer, $key, $element);
				}
			}
		}
		$this->ranges[$slot] = new physical_range_binding($slot, $element);
		if ($element->record) {
			$this->ranges["forward_$slot"] = new physical_range_binding("forward_$slot", $element);
		}
	}

	/** @param lowered_layout[] $records The transitive closure includes recursive buffer members. */
	public function layouts(array $records /** array<string,lowered_layout> */): void
	{
		foreach ($records as $name => $record) {
			$this->bind($name, $records);
			foreach ($record->fields as $field => $kind) {
				$owner = $record->buffer_slot($field);
				if ($owner === null) {
					$this->bind($kind, $records);
					continue;
				}
				$this->owner($owner, $record->sparse_field($field), $records);
				$this->bind("compact_$owner", $records);
			}
		}
	}

	/** A partially qualified record must use ordinary acquisition instead of moving a private parameter. */
	public function reset(string $slot): physical_buffer_reset
	{
		if (isset($this->resets[$slot])) return $this->resets[$slot];
		$element = $this->slots[$slot];
		$record = $element->record;
		if ($element->kind === physical_element_kind::text) return $this->resets[$slot] = physical_buffer_reset::text;
		if ($element->kind === physical_element_kind::strong || $element->kind === physical_element_kind::weak) {
			return $this->resets[$slot] = physical_buffer_reset::handle;
		}
		if ($element->trivial && !$record) return $this->resets[$slot] = physical_buffer_reset::unchanged;
		$this->resets[$slot] = physical_buffer_reset::unavailable;
		if (!$record || $record->active_cases || $record->optional_payload !== null || $record->scalar_union_slot !== null
			|| $record->union_words || $record->provider || $record->owned_base || $record->has_heap_only_subobjects()) {
			return physical_buffer_reset::unavailable;
		}
		$reset = physical_buffer_reset::unchanged;
		foreach ($record->physical_fields() as $field => [$kind, , $guard]) {
			if ($guard || $record->sparse_field($field)) return physical_buffer_reset::unavailable;
			$child = $record->buffer_slot($field) === null ? $this->reset($kind) : physical_buffer_reset::product;
			if ($child === physical_buffer_reset::unavailable) return $child;
			if ($child !== physical_buffer_reset::unchanged) $reset = physical_buffer_reset::product;
		}
		return $this->resets[$slot] = $reset;
	}

	/** Check each product once, including back edges through erased owners. @param array<string,true> $seen */
	public function supports_authored_forward_fields(lowered_layout $record, scalar_function $body, array &$seen = []): bool
	{
		if (isset($seen[$record->name])) return true;
		$seen[$record->name] = true;
		foreach ($record->physical_fields() as $field => [$child, $mode, $guard]) {
			if ($mode !== lowered_layout::DIRECT_FIELD) {
				// Only erased dense owners can use the compound rollback loop.
				$owner = $record->buffer_slot($field);
				if ($mode === lowered_layout::SPARSE_FIELD || !$owner || !compact_buffer::erased_owner($owner)
					|| lowered_descriptor::forward_slot($child) !== null) return false;
			}
			$binding = $this->slots[$child] ?? null;
			if (!$binding) return false;
			if ($binding->trivial || $binding->kind === physical_element_kind::text
				|| $binding->kind === physical_element_kind::strong || $binding->kind === physical_element_kind::weak
				|| ($binding->kind === physical_element_kind::nullable && !$binding->record)) continue;
			$member = $binding->record;
			if ($binding->kind !== physical_element_kind::compound || !$member?->composed_range || $guard
				|| ($member->range_source !== null && !isset($body->destructors[$child]))
				|| !$this->supports_authored_forward_fields($member, $body, $seen)) return false;
		}
		return true;
	}

	/** A private nullable copy may have a body-specific destructor unavailable to other consumers. */
	public function body(scalar_function $body): void
	{
		$this->layouts($body->layouts);
		foreach ($body->places as $place) {
			if ($place->buffer !== null) $this->owner($place->buffer, $place->sparse, $body->layouts);
		}
		foreach ($body->signature->buffers as $owner) $this->owner($owner, false, $body->layouts);
		foreach ($body->signatures as $signature) {
			foreach ($signature->buffers as $owner) $this->owner($owner, false, $body->layouts);
		}
		$body->bind_private_elements($this);
	}
}
