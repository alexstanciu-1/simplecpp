<?php

declare(strict_types=1);
namespace scpp\compiler;

/**
 * Physical positions for transparent data records and independent collection arguments. No AST objects survive in the convention.
 * Stage 3. Publish field and binder demands separately from physical record positions.
 */
#[Stage(Stage::LOWERING)]
#[Subject(Subject::GENERICS)]
#[Responsibilities(Responsibility::REPRESENTATIONS, Responsibility::PROVIDERS)]
#[MigrationPending('M04')]
final class record_projection
{
	/** PROPERTIES */
	/** @var list<array{int|string,?string}> Parameter, receiver or result and optional member. */
	public private(set) array $places = [];
	/** @var array<int|string,array<string,int>> Source and member path to input position. The empty path denotes a whole place. */
	private array $positions = [];
	/** @var array<int,string> Physical inputs borrowing a closed owner or fixed scalar place. */
	public private(set) array $fixed_references = [];
	/** @var array<string,physical_projection> */
	public private(set) array $providers = [];
	/** @var array<string,true> */
	private array $reads = [];
	/** @var array<int,true> Struct fields forwarded as exact references, including through sibling methods. */
	private array $exact = [];
	/** @var array<int,true> Legacy installed map reads that relied on a key hit to prove payload presence. */
	private array $present_values = [];
	/** @var array<int|string,string> Source parameter or receiver field to its physical table policy. */
	public private(set) array $tables = [];
	/** @var array<int|string,int|string> Map declared vector parameters and receiver fields to their element binders. */
	private array $vectors = [];
	/** @var array<string,array<int|string,array{?string,int|string}>> Receiver layout to demanded field ordinal, name and type position. */
	private array $sparse = [];
	/** @var array<string,array<string,array{int,int|string,bool}>> Field ordinal, leaf binder and indexed write requirement by row slot and name. */
	private array $members = [];
	/** @var array<int|string,true> Physical element positions reachable through a private owner. */
	private array $owned_slots = [];
	/** @var array<int|string,int> Copies reserved in this activation only. */
	private array $snapshots = [];
	/** @var array<int|string,int> Reservations paired with actual row or field backing.
	 * Other snapshots can describe a provider shared with lexical or staged operations. */
	private array $backings = [];
	/** @var array<int|string,int> Copies whose producer reserves storage before acquiring a guarded value. */
	private array $acquisitions = [];
	/** @var array<int|string,int> Fully staged descriptors use the invocation frame. */
	private array $staged = [];
	/** @var array<int|string,int> Layouts known even before substitution, checked again at binding. */
	private array $widths = [];
	/** @var array<int|string,int> Local backing multiplicities checked as one frame at binding. */
	public private(set) array $joint = [];
	/** Portion of the local activation checked by the joint binding proof. */
	public private(set) int $joint_bytes = 0;
	/** @var list<array{int,array<int|string,int>}> Independent frame obligations, including callees. */
	public private(set) array $frames = [];
	/** @var array<int|string,int> Fixed local widths independent of downstream snapshot limits. */
	private array $fixed_widths = [];
	/** @var array<int|string,int> Tightest stride accepted across all forwarding paths. */
	public private(set) array $limits = [];
	/** Local reservations for the visibility cost model. Transitive demands have separate frames. */
	public private(set) int $scratch_places = 0;
	/** Owned row results and the sink call's two private by-value copies. */
	public private(set) bool $staged_iteration = false;
	/** @var array<string,record_type_definition> Canonical open owners requested inside this body. */
	public private(set) array $temporaries = [];
	public private(set) bool $mutates_receiver = false;

	/** METHODS */
	/** Publish the ordered physical inputs and their source lookup together, including installed conventions. */
	private function add_place(int|string $source, ?string $field, ?string $fixed = null): void
	{
		$path = $field ?? '';
		if (isset($this->positions[$source][$path])) throw new \LogicException('Repeated projected source path');
		$position = count($this->places);
		$this->positions[$source][$path] = $position;
		$this->places[] = [$source, $field];
		if ($fixed !== null) $this->fixed_references[$position] = $fixed;
	}

	/** A whole place can be absent even when some of the source's fields are live. */
	public function ordinary_input(int $parameter /** uint32 */): bool
	{
		$position = $this->positions[$parameter][''] ?? null;
		return $position !== null && ($this->fixed_references[$position] ?? null) === 'ordinary';
	}

	public function storage_slot(string $field): int|string
	{
		return $this->vectors[$field];
	}

	/** Only the result owner adds an initialization projection to the call convention. */
	public function initializes_owner(): bool
	{
		return isset($this->providers['init']);
	}

	public function has_sparse(): bool
	{
		return $this->sparse !== [];
	}

	public function is_sparse(int|string $slot): bool
	{
		return isset($this->sparse[$slot]);
	}

	/** Record only the selected entry operands. The importer checks them against the ordered product.
	 * @param array<int|string,type_definition> $binders */
	public function sparse_access(ast_probe_word $operation, array $binders): bool
	{
		$base = $operation->args[0];
		$slot = $this->storage_slot($base->field);
		$type = $base->type_def();
		if ($operation->whole) {
			$position = Physical_Storage::binding_position($type->element_type, $binders);
			if (!is_int($position) && $position !== 'word') return false;
			$this->sparse[$slot]['whole'] = [null, $position];
		} elseif ($operation->member !== null || $operation->op === '__runtime_sparse_insert') {
			$names = array_keys($type->element_type->declaration->fields);
			foreach ($type->components() as $i => $child) {
				if ($operation->member !== null && $operation->member !== $i) continue;
				$position = Physical_Storage::binding_position($child, $binders);
				if (!is_int($position) && $position !== 'word') return false;
				$this->sparse[$slot][$i] = [$names[$i], $position];
			}
		}
		return true;
	}

	/** @param array<int|string,type_definition> $binders */
	public function require_member(ast_field_expression $field, array $binders, bool $write): bool
	{
		$slot = Physical_Storage::binding_position($field->receiver->type_def(), $binders);
		$leaf = Physical_Storage::binding_position($field->type_def(), $binders);
		$ordinal = self::member_ordinal($field);
		if (!is_string($slot) || $ordinal === null || $leaf === null || !$this->require_type($field->type_def(), $binders)) return false;
		$indexed_write = $write && $field->receiver instanceof ast_index_expression;
		$this->providers[self::member_name($slot, $ordinal)] = new physical_projection($slot, generic_projection::member, member: $ordinal);
		$this->members[$slot][$field->field] = [$ordinal, $leaf, $indexed_write || ($this->members[$slot][$field->field][2] ?? false)];
		$this->field_use($field, $binders);
		return true;
	}

	/** A split local can supply a value argument through a private, fully initialized row.
	 * Require every destination offset and leaf descriptor before accepting the copy.
	 * @param array<int|string,type_definition> $binders */
	public function materialize_row(record_type_definition $row, array $binders): bool
	{
		$slot = Physical_Storage::binding_position($row, $binders);
		if (!is_string($slot) || !$row->application || !$row->declaration->is_data || $row->base()
			|| !Element_Provider::writable_product($row)) return false;
		$ordinal = 0;
		foreach ($row->declaration->fields as $name => $field) {
			$leaf = Physical_Storage::binding_position($field->type_def(), $binders);
			if ($leaf === null || !$this->require_type($field->type_def(), $binders)) return false;
			$this->providers[self::member_name($slot, $ordinal)] = new physical_projection($slot, generic_projection::member, member: $ordinal);
			$this->members[$slot][$name] = [$ordinal, $leaf, $this->members[$slot][$name][2] ?? false];
			++$ordinal;
		}
		return $ordinal > 0;
	}

	/** Lowering uses the ordinal of the member qualified during preparation. */
	public function member_provider(string $slot, string $field): string
	{
		return self::member_name($slot, $this->members[$slot][$field][0]);
	}

	public function has_members(int|string|null $slot = null): bool
	{
		return $slot === null ? $this->members !== [] : isset($this->members[$slot]);
	}

	public function write_receiver(): void
	{
		$this->mutates_receiver = true;
	}

	/** @return array<string,mixed> Only physical evidence, never expressions or source objects. */
	public function interface_data(): array
	{
		$providers = [];
		foreach ($this->providers as $name => $projection) {
			$providers[$name] = [$projection->slot, $projection->kind->name];
			if ($projection->member !== null) $providers[$name][] = $projection->member;
		}
		return ['mutates_receiver'=>$this->mutates_receiver, 'places'=>$this->places, 'providers'=>$providers, 'vectors'=>$this->vectors, 'exact'=>$this->exact]
			+ ($this->fixed_references ? ['fixed_references'=>$this->fixed_references] : [])
			+ ($this->members ? ['members'=>$this->members] : [])
			+ ($this->sparse ? ['sparse'=>$this->sparse] : []) + ($this->present_values ? ['present_values'=>$this->present_values] : []);
	}

	/** Select only the receiver and input fields actually read by the prepared operations. */
	public function read(ast_expression $base, ?string $field = null): void
	{
		$id = $base instanceof ast_this_expression ? 'this' : spl_object_id($base->local_binding());
		$this->reads["$id/$field"] = true;
	}

	/** A split row exposes live field addresses. Never adapt them through a temporary.
	 * @param array<int|string,type_definition> $binders */
	public function split_row(record_type_definition $type, array $binders): bool
	{
		if (!$type->application || !$type->declaration->is_data || $type->base()
			|| !Element_Provider::writable_product($type) || !$type->declaration->fields) return false;
		foreach ($type->declaration->fields as $field) {
			if (Physical_Storage::binding_position($field->type_def(), $binders) === null) return false;
		}
		return true;
	}

	/** A receiver passes a field address directly. The binding must preserve the declared slot.
	 * @param list<type_definition> $binders */
	public function writable_receiver_field(ast_field_expression $field, array $binders /** list<type_definition> */): bool
	{
		$slot = Physical_Storage::binding_position($field->type_def(), $binders);
		if (!$this->require_type($field->type_def(), $binders)) return false;
		if (is_int($slot)) $this->exact[$slot] = true;
		elseif (!Element_Provider::writable_leaf($field->type_def()) || !Physical_Storage::exact_field_address($field->type_def())) return false;
		$this->read($field->receiver, $field->field);
		if ($field->receiver instanceof ast_this_expression) $this->write_receiver();
		return true;
	}

	/** A struct field can admit absence even when the substituted value requires presence.
	 * @param list<type_definition> $binders */
	public function field_use(ast_expression $value, array $binders): void
	{
		if (!$value instanceof ast_field_expression) return;
		$binder = Physical_Storage::symbolic($value->type_def(), $binders);
		if (!$binder || !is_int($binder->slot)) return;
		if ($value->call_borrow) $this->exact[$binder->slot] = true;
		elseif (!$binder->integer()) $this->providers['read' . $binder->slot] = $binder->projection(generic_projection::delivery);
	}

	/** @param array<int|string,type_definition> $binders */
	public function require_presence(type_definition $type, array $binders): bool
	{
		$slot = Physical_Storage::binding_position($type, $binders);
		if (!is_int($slot)) return false;
		$this->providers["present$slot"] = new physical_projection($slot, generic_projection::presence);
		return true;
	}

	/** A captured owner is already an applied input. Its descriptor is supplied by
	 * the caller, even for a concrete declaration without a temporary binding.
	 * @param array<int|string,type_definition> $binders */
	public function capture_input(ast_parameter_declaration $input, array &$binders, bool $snapshot): bool
	{
		$type = $input->type_def();
		$binders["arg$input->id"] = $type;
		if (!$this->owner($type, $binders) || ($snapshot && !$this->snapshot_value($type, $binders))) return false;
		$this->read_owner($input);
		return true;
	}

	/** A single descriptor can serve multiple same-typed captures. Each borrowed
	 * input still needs its own complete address, independent of the projected fields. */
	public function borrows_owner(int $input /** uint32 */): bool
	{
		$place = $this->positions[$input][''] ?? null;
		return $place !== null && !isset($this->fixed_references[$place]);
	}

	/** An input may share its descriptor with another borrowed position. */
	public function owner_descriptor(int $input /** uint32 */): bool
	{
		return physical_projection::name_in($this->providers, "arg$input", generic_projection::element) !== null;
	}

	/** The child snapshots the owner in its own frame. Keep the original address
	 * without charging a second local snapshot.
	 * @param array<int|string,type_definition> $binders */
	public function forward_owner(ast_parameter_declaration $input, array &$binders, bool $descriptor): bool
	{
		if ($descriptor) {
			$type = $input->type_def();
			$binders["arg$input->id"] = $type;
			if (!$this->owner($type, $binders)) return false;
		}
		if (!isset($this->positions[$input->id][''])) $this->add_place($input->id, null);
		return true;
	}

	public function read_owner(ast_parameter_declaration $input): void
	{
		$this->reads[spl_object_id($input) . '/@owner'] = true;
	}

	/** An owned key or row needs its own descriptor and storage budget.
	 * @param array<int|string,type_definition> $binders */
	public function snapshot_value(type_definition $type, array $binders): bool
	{
		$slot = Physical_Storage::binding_position($type, $binders);
		if ($slot === null || !$this->require_type($type, $binders)) return false;
		if ($type instanceof record_type_definition && ($layout = Physical_Storage::projection_geometry($type)))
			$this->widths[$slot] = ($layout['size'] + 7) & -8;
		$this->snapshot($slot);
		return true;
	}

	public function snapshot(int|string $slot): void
	{
		$this->snapshots[$slot] = ($this->snapshots[$slot] ?? 0) + 1;
	}

	/** Count a physical destination separately from a descriptor-only demand.
	 * @param array<int|string,type_definition> $binders */
	public function backing(type_definition $type, array $binders, bool $acquired = false): void
	{
		$slot = Physical_Storage::binding_position($type, $binders);
		if ($slot === null || !isset($this->snapshots[$slot])) return;
		$this->backings[$slot] = ($this->backings[$slot] ?? 0) + 1;
		if ($acquired) $this->acquisitions[$slot] = ($this->acquisitions[$slot] ?? 0) + 1;
	}

	/** Only snapshots with a proven independent backing have a staged acquisition. */
	public function staged_snapshot(string $descriptor): bool
	{
		$slot = $this->providers[$descriptor]->slot ?? null;
		return $slot !== null && isset($this->staged[$slot]);
	}

	/** Divide the remaining frame budget between independent copies. A child has its own frame. */
	public function reserve_snapshots(int $places /** uint32 */, bool $staged_iteration = false): void
	{
		$this->scratch_places = $places;
		$this->staged_iteration = $staged_iteration;
		if (!$this->snapshots || $staged_iteration) return;
		if (!Generic_Policy::projected_locals()) {
			if ($this->initializes_owner()) $this->limits = array_fill_keys(array_keys($this->snapshots), Generic_Capabilities::SLOT_BYTES);
			return;
		}
		$dynamic = array_filter($this->snapshots, fn(int|string $slot): bool => !$this->fixed_equality_slot($slot), ARRAY_FILTER_USE_KEY);
		if (!$dynamic) return;
		$count = array_sum($dynamic);
		$fixed = max(0, $places - $count) * Generic_Capabilities::SLOT_BYTES;
		// An independent slot retains its fixed stride even when the frame already needs heap storage.
		$limit = max(Generic_Capabilities::SLOT_BYTES, intdiv(Generic_Capabilities::FRAME_BYTES - $fixed, $count) & -8);
		// Independent descriptor maxima need not occur at the same binding. Keep the
		// sum as a requirement instead of partitioning it into equal per-slot quotas.
		$paired = array_intersect_assoc($dynamic, $this->backings);
		// Reserve a static allowance for every producer without a dominating acquisition.
		// Only complete descriptor cohorts may lose the per-copy restriction.
		$this->staged = array_intersect_assoc(array_diff_key($paired, $this->widths), $this->acquisitions);
		$paired = array_diff_key($paired, $this->staged);
		$copies = array_sum($paired);
		if ($copies > 1 && (array_diff_key($paired, $this->widths) || max($this->widths) > $limit)) {
			// Preserve the independent allowance of any operation without an exact backing count.
			$fixed += ($count - $copies) * $limit;
			$this->joint = $paired;
			$this->joint_bytes = Generic_Capabilities::FRAME_BYTES - $fixed;
			$this->frame($fixed, $paired);
		}
		foreach ($dynamic as $slot => $_) {
			if (isset($this->staged[$slot])) {
				if (is_string($slot)) $this->limits[$slot] = Generic_Capabilities::INLINE_OWNER_BYTES;
				continue;
			}
			$bound = isset($this->joint[$slot]) ? Generic_Capabilities::FRAME_BYTES : $limit;
			$this->limits[$slot] = min($bound, $this->widths[$slot] ?? $bound);
		}
	}

	/** Repeated edges and recursive relays must converge on the same obligations.
	 * @param array<int|string,int> $copies */
	private function frame(int $fixed, array $copies): void
	{
		ksort($copies, SORT_STRING);
		$frame = [$fixed, $copies];
		if (!in_array($frame, $this->frames, true)) $this->frames[] = $frame;
	}

	/** Concrete equality projections verify the size and alignment of a fixed snapshot in supplies(). */
	private function fixed_equality_slot(int|string $slot): bool
	{
		return isset($this->providers["eq$slot"]);
	}

	public function local_limit(int|string $slot): int
	{
		if (Physical_Storage::fixed_provider($slot) || $this->fixed_equality_slot($slot)) return Generic_Capabilities::SLOT_BYTES;
		return $this->fixed_widths[$slot] ?? $this->limits[$slot] ?? Generic_Capabilities::SLOT_BYTES;
	}

	/** Forwarding a write can strengthen an existing read without adding any provider. */
	public function demand_count(): int
	{
		$count = count($this->providers) + array_sum($this->limits) + count($this->exact) + count($this->present_values) + (int)$this->mutates_receiver;
		foreach ($this->sparse as $demands) $count += count($demands);
		foreach ($this->members as $demands) {
			foreach ($demands as [, , $write]) $count += 1 + (int)$write;
		}
		return $count;
	}

	/** Loop bodies may be prepared before their enclosing traversal is observed. */
	public function reads_binding(int $id): bool
	{
		return isset($this->reads["$id/"]);
	}

	/** A receiver forwarded as a whole can expose collection slots only to a downstream method.
	 * @param list<type_definition> $binders */
	public function collection(int|string $source, type_definition $type, array $binders): bool
	{
		if (native_index_layout::of($type) === native_index_layout::table) {
			$this->tables[$source] = '';
			return true;
		}
		if ($type instanceof sparse_buffer_type_definition) {
			$slot = Physical_Storage::binding_position($type, $binders);
			if (!is_string($slot)) return false;
			$this->vectors[$source] = $slot;
			$this->sparse[$slot] ??= [];
			$this->providers["layout$slot"] = new physical_projection($slot, generic_projection::buffer);
			return true;
		}
		if (!$type instanceof dense_storage_type) return false;
		$slot = Physical_Storage::binding_position($type->element_type, $binders);
		if ($slot === null) return false;
		$this->vectors[$source] = $slot;
		return true;
	}

	/**
	 * Stage 3. Publish field and binder demands separately from physical record positions.
	 * @param list<type_definition> $binders
	 */
	#[Migrated('M04')]
	#[Action('record_requirements')]
	#[Consumes(Contract::SEMANTIC_TYPE)]
	#[Produces(Contract::PHYSICAL_TYPE)]
	public function require_type(type_definition $type, array $binders, bool $equal = false): bool
	{
		$index = Physical_Storage::binding_position($type, $binders);
		if ($index === null) return false;
		$this->providers["d$index"] = new physical_projection($index, generic_projection::element);
		if ($equal) $this->providers["eq$index"] = new physical_projection($index, generic_projection::equality);
		return true;
	}

	/** Hashing and key equivalence bind the same physical key independently. @param list<type_definition> $binders */
	public function require_hash(type_definition $type, array $binders): bool
	{
		$slot = Physical_Storage::binding_position($type, $binders);
		if (!is_int($slot) || !$this->require_type($type, $binders)) return false;
		$this->providers["hash$slot"] = new physical_projection($slot, generic_projection::hashing);
		return true;
	}

	/**
	 * Request optional private delivery separately from ordinary range movement.
	 *
	 * @param type_definition[] $binders
	 */
	public function request_transfer(type_definition $element, array $binders): ?string
	{
		$slot = Physical_Storage::binding_position($element, $binders);
		if (!is_int($slot) || !isset($this->providers["layout$slot"])) return null;
		$this->providers["transfer$slot"] = new physical_projection($slot, generic_projection::transfer);
		return "transfer$slot";
	}

	/** Growth and destruction need the layout even without a T operand. @param list<type_definition> $binders */
	public function require_buffer(type_definition $element, array $binders, bool $inline = false): bool
	{
		$index = Physical_Storage::binding_position($element, $binders);
		if ($index === null) return false;
		$prefix = $inline ? "inline_layout" : "layout";
		$this->providers[$prefix . $index] = new physical_projection($index, $inline ? generic_projection::inline_buffer : generic_projection::buffer);
		if ($inline) $this->providers["inline_codec$index"] = new physical_projection($index, generic_projection::inline_codec);
		return true;
	}

	/** A projected temporary must retain the complete owner until its last operation.
	 * @param array<int|string,type_definition> $binders */
	public function owner(type_definition $type, array $binders): bool
	{
		if ($type instanceof buffer_type_definition && $type->supports_value_copy()) {
			// Inline storage depends on the concrete element stride. Charge each copy to the shared frame.
			if ($type->inline) return $this->snapshot_value($type, $binders);
			if (!$this->require_type($type, $binders)) return false;
			$this->fixed_widths[Physical_Storage::binding_position($type, $binders)] = Physical_Storage::owner($type);
			return true;
		}
		if (!Physical_Storage::owner_offsets($type, $width) || !$this->require_type($type, $binders)) return false;
		$this->fixed_widths[Physical_Storage::binding_position($type, $binders)] = $width;
		foreach ($type->declaration->fields as $field) {
			$slot = Physical_Storage::binding_position($field->type_def()->element_type, $binders);
			if ($slot === null) return false;
			$this->owned_slots[$slot] = true;
		}
		return true;
	}

	/** A locally constructed data product can cross a whole Element boundary
	 * even when its application has no position in the enclosing signature.
	 * @param array<int|string,type_definition> $binders */
	public function bind_product(type_definition $type, array &$binders): void
	{
		if ($type instanceof record_type_definition && $type->application && $type->declaration->is_data
			&& !Collection_Roles::mask($type) && Element_Provider::writable_product($type))
			$this->temporary($type, $binders);
	}

	/** Register an applied owner independently of the function result.
	 * @param array<int|string,type_definition> $binders */
	public function temporary(record_type_definition $type, array &$binders): void
	{
		if (Physical_Storage::binding_position($type, $binders) !== null) return;
		$key = 'temp' . count($this->temporaries);
		$this->temporaries[$key] = $binders[$key] = $type;
		self::children($type, $key, $binders);
	}

	/** An owner can use a signature field descriptor for private storage without borrowing its address. */
	private function private_owner(int|string|null $slot): bool
	{
		return isset($this->temporaries[$slot]) || (is_string($slot)
			&& (str_starts_with($slot, 'result_') || str_starts_with($slot, 'field_')));
	}

	/** The concrete caller supplies the same physical constructor for empty and transferred storage.
	 * @param array<int|string,type_definition> $binders */
	public function construct_owner(type_definition $type, array $binders): bool
	{
		// The output can share a type with an earlier field but still needs its own constructor.
		$slot = ($binders['result'] ?? null) === $type ? 'result' : Physical_Storage::binding_position($type, $binders);
		if ($slot !== 'result' && !$this->private_owner($slot)) return false;
		if (!$this->owner($type, $binders)) return false;
		if ($slot !== 'result') return true;
		$this->providers['init'] = new physical_projection('result', generic_projection::initialize);
		return true;
	}

	/** Demand stride independently from copying, only when an operation addresses a slot. @param list<type_definition> $binders */
	public function require_slot(type_definition $element, array $binders): bool
	{
		$index = Physical_Storage::binding_position($element, $binders);
		if ($index === null) return false;
		$this->providers["stride$index"] = new physical_projection($index, generic_projection::stride);
		return $this->require_type($element, $binders);
	}

	/** @param list<type_definition> $binders @param array<int,true> $entries */
	public function finish(ast_function_declaration $fn, array $binders, array $entries, bool $ordinary_result): bool
	{
		foreach ($fn->parameters as $i => $p) {
			$type = $p->type_def();
			$fixed = self::fixed_reference($p);
			if ($fixed === 'closed' || $fixed === 'ordinary') {
				$this->add_place($i, null, $fixed);
				continue;
			}
			if ($type instanceof callback_type_definition) {
				// The adapter carries one exact symbolic input and writes a scalar result.
				if ($p->mode !== passing_mode::value || !Generic_Requirements::callback_provider($type)
					|| !$type->inputs[0] instanceof generic_parameter_type || !$type->result->signed_word_scalar()) return false;
				$this->add_place($i, null, 'adapter');
				continue;
			}
			if ($p->mode === passing_mode::reference && !$fixed && !$type instanceof generic_parameter_type
				&& native_index_layout::of($type) !== native_index_layout::table && !$type instanceof dense_storage_type && !Collection_Roles::mask($type)
				&& !($type instanceof record_type_definition && $this->split_row($type, $binders))) return false;
			if ($type instanceof record_type_definition) {
				if (isset($this->reads[spl_object_id($p) . '/@owner'])) $this->add_place($i, null);
				if (!$this->fields($type, $i, spl_object_id($p), $binders)) return false;
			} else {
				if (native_index_layout::of($type) === native_index_layout::table || $type instanceof dense_storage_type) {
					if ($p->mode === passing_mode::value || !$this->collection($i, $type, $binders)) return false;
				} elseif (!$this->require_type($type, $binders)) return false;
				$this->add_place($i, null, $fixed);
			}
		}
		if ($fn->has_receiver() && !$this->fields($fn->parent->definition, 'this', 'this', $binders)) return false;
		$result = $fn->return_type_def();
		if (!$ordinary_result && $result instanceof record_type_definition) {
			// A caller needs the declared result convention even when every path throws.
			if (($binders['result'] ?? null) === $result) {
				if (!$this->construct_owner($result, $binders)) return false;
			} elseif (!$this->fields($result, 'out', 'out', $binders)) return false;
		} elseif (!$ordinary_result && $result->return_behavior() !== return_behavior::no_value && !Physical_Storage::direct_field_word($result) && !$this->require_type($result, $binders)) return false;
		// Share a policy only for identical symbolic types, independent of concrete substitutions.
		$policies = [];
		foreach ($this->tables as $source => $_) {
			$id = spl_object_id(self::provider_type($fn, $source, generic_projection::table));
			$name = $policies[$id] ??= 'table' . count($policies);
			$this->tables[$source] = $name;
			$this->providers[$name] ??= new physical_projection($source, generic_projection::table);
		}
		$this->reads = [];
		ksort($this->providers);
		foreach ($policies as $id => $name) {
			if (isset($entries[$id])) $this->providers["entry_$name"] = new physical_projection($this->providers[$name]->slot, generic_projection::entry);
		}
		return true;
	}

	/** Bind required data members in declaration order. @param list<type_definition> $binders */
	private function fields(record_type_definition $type, int|string $source, int|string $id, array $binders): bool
	{
		$record = $type->declaration;
		if (!$record->is_data || !$record->generic_origin || $record->method('__destruct') || $record->base_reference || $record->is_restricted_union) return false;
		foreach ($record->fields as $name => $field) {
			if ($source !== 'out' && !isset($this->reads["$id/"]) && !isset($this->reads["$id/$name"])) continue;
			$member = $field->type_def();
			// Preserve a compact owner address across calls. Its header places are derived locally.
			if ($source !== 'out' && Collection_Roles::mask($member)) {
				$compact = is_int($source) && Physical_Storage::owner_offsets($member);
				foreach ($member->declaration->fields as $child => $part) {
					$storage = $part->type_def();
					$path = "$name/$child";
					if (!$storage instanceof buffer_type_definition || !$this->collection("$source/$path", $storage, $binders))
						return false;
					if (!$compact) $this->add_place($source, $path);
				}
				if ($compact) $this->add_place($source, $name);
				continue;
			}
			// A borrowed receiver passes its collection header directly, including to a sibling method.
			$collection = $source === 'this' && (isset($this->tables[$name]) || isset($this->vectors[$name])
				|| (isset($this->reads["$id/"]) && $this->collection($name, $member, $binders)));
			if (is_int($source) && $member instanceof buffer_type_definition) {
				$collection = $this->collection("$source/$name", $member, $binders);
			}
			if ($source === 'out' && Physical_Storage::owner_offsets($member) && !$this->owner($member, $binders)) return false;
			if (!$collection && !($source !== 'out' && $member instanceof enum_type_definition)
				&& !$this->require_type($member, $binders)) return false;
			$this->add_place($source, $name);
		}
		return true;
	}

	/** Bind closed value operations at this call. Only unresolved demands enter the caller's convention. */
	public function forwards(shared_generic_plan $child, generic_call_edge $edge): bool
	{
		if ($edge->same_receiver && $child->record?->mutates_receiver) $this->write_receiver();
		foreach ($child->record?->limits ?? [] as $slot => $limit) {
			if (isset($edge->unbound[$slot])) {
				$integer = $edge->integers[$slot] ?? null;
				if (!$integer || !Physical_Storage::narrow_integer_input($integer) || !Physical_Storage::fits_snapshot($integer, $limit)) return false;
				continue;
			}
			$parent = $edge->arguments[$slot] ?? (is_string($slot) && Physical_Storage::fixed_provider($slot) ? $slot : null);
			if ($parent === null) return false;
			if ($fixed = Physical_Storage::fixed_provider($parent)) {
				if (!Physical_Storage::fits_snapshot($fixed, $limit)) return false;
				continue;
			}
			$this->limits[$parent] = min($this->limits[$parent] ?? $limit, $limit);
		}
		foreach ($child->record?->frames ?? [] as [$fixed, $copies]) {
			$mapped = [];
			foreach ($copies as $slot => $count) {
				$parent = $edge->arguments[$slot] ?? $slot;
				$type = $edge->integers[$slot] ?? Physical_Storage::fixed_provider($parent);
				if ($type) {
					if (!Physical_Storage::fits_snapshot($type, Generic_Capabilities::FRAME_BYTES, $stride)) return false;
					$fixed += $count * self::charge($stride);
				} else $mapped[$parent] = ($mapped[$parent] ?? 0) + $count;
			}
			if ($fixed > Generic_Capabilities::FRAME_BYTES) return false;
			if ($mapped) $this->frame($fixed, $mapped);
		}
		foreach ($child->record?->members ?? [] as $slot => $fields) {
			$row = $edge->arguments[$slot] ?? null;
			if (!is_string($row) || isset($edge->unbound[$slot])) return false;
			foreach ($fields as $name => [$ordinal, $leaf, $write]) {
				$parent = is_int($leaf) ? ($edge->arguments[$leaf] ?? null) : $leaf;
				if ($parent === null || isset($edge->unbound[$leaf])) return false;
				$this->providers[self::member_name($row, $ordinal)] = new physical_projection($row, generic_projection::member, member: $ordinal);
				$this->members[$row][$name] = [$ordinal, $parent, $write || ($this->members[$row][$name][2] ?? false)];
			}
		}
		foreach ($child->record?->present_values ?? [] as $slot => $_) {
			$parent = $edge->arguments[$slot] ?? null;
			if (is_int($parent)) $this->present_values[$parent] = true;
			elseif ($parent === null || !($fixed = Physical_Storage::fixed_provider($parent)) || Resolved_Value::allows_absence($fixed)) return false;
		}
		foreach ($child->record?->exact ?? [] as $slot => $_) {
			$parent = $edge->arguments[$slot] ?? null;
			if (is_int($parent)) $this->exact[$parent] = true;
		}
		foreach ($child->projections() as $projection) {
			$slot = $projection->slot;
			$kind = $projection->kind;
			if ($kind === generic_projection::member) continue;
			if ($projection->table_input()) {
				// Only the single-receiver convention fixes the table at position zero.
				$source = $child->record && is_string($slot) ? ($edge->same_receiver ? $slot : null)
					: ($edge->tables[$child->record ? $slot : 0] ?? null);
				if ($source === null || !isset($this->tables[$source])) return false;
				$name = $this->tables[$source];
				if ($kind === generic_projection::entry) $this->providers["entry_$name"] ??= new physical_projection($source, $kind);
				continue;
			}
			if ($kind === generic_projection::initialize) {
				$parent = $edge->arguments[$slot] ?? null;
				if ($parent === 'result' ? !$this->initializes_owner() : !$this->private_owner($parent)) return false;
				continue;
			}
			if (!in_array($kind, [generic_projection::element, generic_projection::delivery, generic_projection::storage, generic_projection::stride, generic_projection::buffer, generic_projection::inline_buffer, generic_projection::inline_codec, generic_projection::transfer, generic_projection::hashing, generic_projection::presence, generic_projection::equality], true)) return false;
			if ($child->collection === generic_collection_projection::table && !$child->record) $slot = $edge->inputs[$slot] ?? null;
			elseif (isset($edge->unbound[$slot])) {
				// Call-local integers have no outer position or fixed reference convention.
				$fixed = self::closed_provider($projection, null, $edge->integers[$slot] ?? null);
				if (!$fixed || !Element_Provider::projection($fixed)) return false;
				continue;
			} elseif (is_int($slot) || isset($edge->arguments[$slot])) $slot = $edge->arguments[$slot] ?? null;
			if ($slot === null) return false;
			if ($fixed = self::closed_provider($projection, $slot)) {
				if (!$this->supplies_projection($fixed, new physical_projection($slot, $kind))) return false;
				continue;
			}
			if ($kind === generic_projection::delivery && is_int($slot)) $this->providers["read$slot"] = new physical_projection($slot, $kind);
			if ($kind === generic_projection::presence) {
				$this->providers["present$slot"] = new physical_projection($slot, $kind);
				continue;
			}
			if ($kind === generic_projection::transfer) {
				$this->providers["transfer$slot"] = new physical_projection($slot, $kind);
				continue;
			}
			if ($kind === generic_projection::inline_codec) {
				$this->providers["inline_codec$slot"] = new physical_projection($slot, $kind);
				continue;
			}
			if ($kind === generic_projection::buffer || $kind === generic_projection::inline_buffer) {
				if ($kind === generic_projection::buffer && $child->record?->is_sparse($slot)) {
					if (!$edge->same_receiver || !$this->is_sparse($slot)) return false;
					$this->sparse[$slot] += $child->record->sparse[$slot];
				}
				$prefix = $kind === generic_projection::inline_buffer ? "inline_layout" : "layout";
				$this->providers[$prefix . $slot] = new physical_projection($slot, $kind);
				continue;
			}
			if ($kind === generic_projection::stride) {
				if (!isset($this->owned_slots[$slot]) && !in_array($slot, $this->vectors, true)) return false;
				$this->providers["stride$slot"] = new physical_projection($slot, $kind);
				// A fixed word still forwards its collection stride even when the element is bound locally.
				if (($fixed = Physical_Storage::fixed_provider($slot)) && Physical_Storage::direct_field_word($fixed)) continue;
			}
			// A helper may be the only operation materializing the value of a borrowed collection.
			if ($kind === generic_projection::element) $this->providers["d$slot"] = new physical_projection($slot, $kind);
			if (!isset($this->providers["d$slot"])) return false;
			if ($kind === generic_projection::hashing) $this->providers["hash$slot"] = new physical_projection($slot, $kind);
			if ($kind === generic_projection::equality) $this->providers["eq$slot"] = new physical_projection($slot, $kind);
		}
		return true;
	}

	/** Check concrete provider availability before publishing any part of the call graph. @param array<string,true> $uses */
	public function supplies(ast_function_declaration|generic_call_binding $header, array $uses, ?string &$context = null): bool
	{
		$context = null;
		// Staging removes the stack quota. The payload must still have a legal inline layout and alignment.
		foreach ($this->staged as $slot => $_) {
			$type = self::provider_type($header, $slot, generic_projection::element);
			if (!Physical_Storage::describe($type, physical_position::value)?->geometry->fits_shared_storage(null)) return false;
		}
		$widths = [];
		foreach ($this->limits as $slot => $limit) {
			$type = self::provider_type($header, $slot, generic_projection::element);
			if (Physical_Storage::fits_snapshot($type, $limit, $stride, $oversized)) {
				$widths[$slot] = self::charge($stride);
				continue;
			}
			// A saturated layout proves overflow without providing an exact byte count.
			if ($oversized || ($stride !== null && $stride > $limit)) {
				$frame = Generic_Capabilities::FRAME_BYTES;
				$bytes = $oversized ? "more than $frame" : $stride;
				$context = "a snapshot of {$type->diagnostic_name()} requires $bytes bytes, exceeding the $limit-byte limit per copy in the $frame-byte shared frame";
			}
			return false;
		}
		foreach ($this->frames as [$fixed, $copies]) {
			$total = $fixed;
			foreach ($copies as $slot => $count) $total += $count * $widths[$slot];
			$frame = Generic_Capabilities::FRAME_BYTES;
			if ($total > $frame) {
				$context = array_sum($copies) . " reserved snapshots plus $fixed fixed bytes require $total bytes, exceeding the $frame-byte shared frame";
				return false;
			}
		}
		foreach ($this->members as $slot => $fields) {
			$row = self::provider_type($header, $slot, generic_projection::element);
			if (Resolved_Value::record_layout($row) !== $row || !Element_Provider::writable_product($row)
				|| !Generic_Capabilities::supports_element($row)) return false;
			foreach ($fields as $name => [$ordinal, $leaf, $write]) {
				$part = self::provider_type($header, $leaf, generic_projection::element);
				if (($write && !Element_Provider::writable_leaf($part))
					|| (array_keys($row->declaration->fields)[$ordinal] ?? null) !== $name || !self::member_layout($row, $ordinal)
					|| $row->declaration->fields[$name]->type_def() !== $part) return false;
			}
		}
		foreach ($this->present_values as $slot => $_) {
			if (Resolved_Value::allows_absence(self::binders($header)[$slot])) return false;
		}
		foreach ($this->exact as $slot => $_) {
			$type = self::binders($header)[$slot];
			if (record_type_definition::struct_field_type($type) !== $type) return false;
		}
		foreach ($this->providers as $projection) {
			$type = self::provider_type($header, $projection->slot, $projection->kind);
			if (!$this->supplies_projection($type, $projection)) return false;
		}
		foreach ($this->vectors as $i => $slot) {
			if (is_string($i) && str_contains($i, '/')) {
				$path = explode('/', $i);
				$source = array_shift($path);
				$type = $source === 'this'
					? ($header instanceof generic_call_binding ? $header->receiver : $header->parent->definition)
					: self::input($header, (int)$source);
				foreach ($path as $field) $type = $type->declaration->fields[$field]->type_def();
			} else $type = self::input($header, $i);
			if ($this->is_sparse($slot)) {
				if (!$type instanceof sparse_buffer_type_definition || !Element_Provider::range($type->element_type)) return false;
				foreach ($this->sparse[$slot] as $index => [, $position]) {
					if ($index === 'whole') continue;
					$part = self::provider_type($header, $position, generic_projection::element);
					if (!Physical_Storage::exact_member($part) || ($type->components()[$index] ?? null) !== $part) return false;
				}
				continue;
			}
			if (!Generic_Requirements::vector_operations($type, $uses, isset($this->providers["stride$slot"]))) return false;
		}
		return true;
	}

	/** Delivery uses the slot's range provider when one is requested. Optional codecs and transfers
	 * may use the ordinary range implementation without a separate optimized entry. */
	private function supplies_projection(type_definition $type, physical_projection $projection): bool
	{
		$slot = $projection->slot;
		if ($projection->kind === generic_projection::element && $type instanceof buffer_type_definition
			&& (Physical_Storage::compact_header($type) || (is_string($slot)
				&& ($type->inline ? isset($this->limits[$slot]) : isset($this->fixed_widths[$slot])))))
			return $type->supports_value_copy() && Element_Provider::range($type->element_type);
		if (isset($this->members[$slot]) && ($projection->kind === generic_projection::stride || $projection->kind === generic_projection::element)
			&& vector_storage_kind::plain_slot($type, true)) return true;
		return match ($projection->kind) {
			generic_projection::member => isset($this->members[$slot]) && $projection->member !== null,
			generic_projection::initialize => Element_Provider::initialize($type),
			generic_projection::table, generic_projection::entry => Generic_Requirements::table_policy($type) !== null,
			generic_projection::hashing => exact_equality::of($type) !== null,
			generic_projection::presence => Generic_Requirements::presence($type) !== null,
			generic_projection::equality => exact_equality::of($type) !== null && Physical_Storage::fits_snapshot($type),
			generic_projection::buffer, generic_projection::inline_buffer, generic_projection::inline_codec,
			generic_projection::transfer => Element_Provider::range($type),
			generic_projection::delivery, generic_projection::element, generic_projection::storage, generic_projection::stride =>
				isset($this->providers["layout$slot"]) || isset($this->providers["inline_layout$slot"])
					? Element_Provider::range($type) : Element_Provider::projection($type),
		};
	}

	/** STATIC METHODS */
	/** Publish a relay only when its places and all simultaneous snapshots fit.
	 * @param array<int|string,type_definition> $binders @param list<int> $slots */
	public static function relay(ast_function_declaration $fn, array $binders, array $slots, bool $ordinary): ?self
	{
		$projection = new self();
		if (!$projection->finish($fn, $binders, [], $ordinary)) return null;
		foreach ($slots as $slot) $projection->snapshot($slot);
		if (!shared_scratch::fits(count($slots))) return null;
		$projection->reserve_snapshots(count($slots));
		return $projection;
	}

	/** LLVM aligns every backing independently and normalizes small places. */
	private static function charge(int $stride): int
	{
		return max(Generic_Capabilities::SLOT_BYTES, physical_geometry::align($stride, 8));
	}

	/** A fixed scalar can supply its own value operations. Destinations still describe the
	 * selected caller storage, and managed argument snapshots need their cleanup provider. */
	public static function closed_provider(physical_projection $projection, int|string|null $slot, ?type_definition $actual = null): ?type_definition
	{
		if ($projection->destination !== null) return null;
		if ($slot === null && $actual && Physical_Storage::narrow_integer_input($actual))
			return $projection->kind === generic_projection::element ? $actual : null;
		if (!is_string($slot)) return null;
		$type = Physical_Storage::fixed_provider($slot);
		if (!$type || !Physical_Storage::direct_field_word($type)) return null;
		return match ($projection->kind) {
			generic_projection::element, generic_projection::storage, generic_projection::delivery,
			generic_projection::buffer, generic_projection::stride,
			generic_projection::equality, generic_projection::hashing, generic_projection::presence => $type,
			default => null,
		};
	}

	/** A projected word read from an existing address needs no private acquisition. */
	public static function word_address(ast_expression $value): bool
	{
		return $value instanceof ast_name_expression || $value instanceof ast_field_expression;
	}

	/** A complete owner can initialize an inactive slot by acquisition or direct construction. */
	public static function owner_source(?ast_expression $value): bool
	{
		$local = $value instanceof ast_name_expression ? $value->local_binding() : null;
		$fallback = $value instanceof ast_binary_expression && $value->operator === binary_operator::coalesce
			&& operation_requirements::projected_payload($value->left->type_def()) === $value->type_def();
		if (!$fallback && $value?->value_delivery() !== value_delivery::copy && !$value instanceof ast_selection_expression
			&& !($value instanceof ast_call_expression && $value->has_direct_signature())) return false;
		$value->publish_projection($local instanceof ast_local_declaration ? projected_delivery::local_owner : projected_delivery::owner);
		return true;
	}

	/** A result declared as a binder occupies one descriptor slot even when bound to a row. */
	public static function whole_row(ast_expression $source): bool
	{
		$type = $source->type_def();
		if (!$type instanceof record_type_definition || !$type->application || !$type->declaration->is_data
			|| Collection_Roles::mask($type)) return false;
		if ($source->projection !== null) return $source->projection === projected_delivery::whole_row;
		if ($source instanceof ast_index_expression) {
			if (self::row($source->receiver->type_def()) !== $type) return false;
			$source->publish_projection(projected_delivery::whole_row);
			return true;
		}
		if (!$source instanceof ast_call_expression || !$source->has_direct_signature()) return false;
		$target = $source->function_def();
		$origin = $target instanceof generic_call_binding ? $target->generic_family->declaration() : ($target->generic_origin ?? null);
		$whole = $origin?->return_type_def() instanceof generic_parameter_type;
		$source->publish_projection($whole ? projected_delivery::whole_row : projected_delivery::split_row);
		return $whole;
	}

	/** An indexed row uses the collection's canonical element, independently of the key binder. */
	public static function row(type_definition $collection): ?record_type_definition
	{
		$row = native_index_layout::of($collection) !== null ? $collection->collection_element()
			: (Resolved_Value::record_layout($collection) === $collection ? $collection->standard_arguments()?->collection_element() : null);
		return $row && Resolved_Value::record_layout($row) === $row && $row->application && !Collection_Roles::mask($row)
			&& $row->declaration->is_data ? $row : null;
	}

	/** A normalized field occupies one word even when its value is a narrow scalar. */
	public static function member_layout(record_type_definition $row, int $ordinal /** uint32 */): ?physical_member_layout
	{
		$name = array_keys($row->declaration->fields)[$ordinal] ?? null;
		$offset = Physical_Storage::projection_geometry($row)['offsets'][$name] ?? null;
		if ($offset === null) return null;
		$type = $row->declaration->fields[$name]->type_def();
		$normalized = !Physical_Storage::exact_member($type);
		if ($normalized && !Physical_Storage::normalized_word_slot($type)) return null;
		return new physical_member_layout($offset, $normalized);
	}

	public static function member_name(string $slot, int $ordinal /** uint32 */): string
	{
		return "field_{$slot}_$ordinal";
	}

	/** The ordinal is stable under substitution. Only the closed row supplies byte geometry. */
	private static function member_ordinal(ast_field_expression $field): ?int
	{
		$row = $field->receiver->type_def();
		if (Resolved_Value::record_layout($row) !== $row || !$row->application || !$row->declaration->is_data
			|| $row->base() || !Element_Provider::writable_product($row)) return null;
		$ordinal = array_search($field->field, array_keys($row->declaration->fields), true);
		return $ordinal === false ? null : $ordinal;
	}

	/** @param array<string,mixed> $data */
	public static function installed(array $data): self
	{
		$p = new self();
		$p->mutates_receiver = $data['mutates_receiver'];
		foreach ($data['places'] as $i => [$source, $field]) $p->add_place($source, $field, $data['fixed_references'][$i] ?? null);
		$p->vectors = $data['vectors'];
		$p->sparse = $data['sparse'] ?? [];
		$p->members = $data['members'] ?? [];
		$p->exact = $data['exact'];
		$p->present_values = $data['present_values'] ?? [];
		$kinds = array_column(generic_projection::cases(), null, 'name');
		foreach ($data['providers'] as $name => [$slot, $kind]) {
			if ((!is_int($slot) && !is_string($slot)) || !isset($kinds[$kind]) || !preg_match('/^[a-zA-Z_][a-zA-Z_0-9]*$/D', $name))
				throw new \RuntimeException('Invalid member projection');
			$member = $data['providers'][$name][2] ?? null;
			if ($kinds[$kind] === generic_projection::member) {
				if (!is_int($member) || !is_string($slot) || $name !== self::member_name($slot, $member)
					|| !array_any($p->members[$slot] ?? [], static fn($field) => $field[0] === $member))
					throw new \RuntimeException('Invalid member ordinal');
			} elseif ($member !== null) throw new \RuntimeException('Unexpected member ordinal');
			$p->providers[$name] = new physical_projection($slot, $kinds[$kind], member: $member);
		}
		foreach ($p->members as $slot => $fields) {
			foreach ($fields as [$ordinal]) {
				$provider = $p->providers[self::member_name($slot, $ordinal)] ?? null;
				if ($provider?->kind !== generic_projection::member) throw new \RuntimeException('Missing member projection');
			}
		}
		return $p;
	}

	/** An opaque fixed provider owns its local copy. Direct words use their ordinary scalar path. */
	public static function fixed_snapshot_local(ast_local_declaration $local): bool
	{
		$type = $local->type_def();
		return $local->initialization() === value_conversion::identity && Physical_Storage::binding_position($type, []) !== null
			&& Physical_Storage::describe($type, physical_position::value)?->representation === physical_representation::opaque;
	}

	/** A fixed input uses a caller snapshot or exact borrow independently of the result convention. */
	public static function fixed_reference(ast_parameter_declaration $parameter): ?string
	{
		$type = $parameter->type_def();
		if ($type instanceof symbolic_nullable_type) return $parameter->mode === passing_mode::value ? 'ordinary' : null;
		if (operation_requirements::ordinary_parameter($type)) return 'ordinary';
		if ($parameter->mode === passing_mode::value && $type instanceof callback_type_definition
			&& !Generic_Capabilities::symbolic($type)) return 'ordinary';
		if ($parameter->mode === passing_mode::value) return null;
		if ((Collection_Roles::mask($type) || native_index_layout::of($type) !== null)
			&& !Generic_Capabilities::symbolic($type)) return 'closed';
		if ($parameter->mode !== passing_mode::reference) return null;
		return Physical_Storage::binding_position($parameter->type_def(), []);
	}

	/** Select independently projected places when a single collection receiver cannot describe the inputs. */
	public static function applies(ast_function_declaration $fn, ?type_definition $receiver): bool
	{
		if ($fn->generic_method_origin || $fn->return_type_def() instanceof record_type_definition
			|| operation_requirements::ordinary_result($fn->return_type_def(), pending: true)) return true;
		foreach ($fn->parameters as $parameter) {
			$type = $parameter->type_def();
			if ($parameter->effective_default() !== null || $type instanceof record_type_definition || self::row($type) || self::fixed_reference($parameter) !== null) return true;
			// A published Integer binder supplies its address and descriptor. Its HashKey implication alone
			// does not introduce a projected receiver into the binder-shaped export.
			if (Generic_Policy::projected_locals() && $type instanceof generic_parameter_type && $type->has_hash_policy()
				&& !($fn->exported && ($fn->generic_parameters[$type->name] ?? null) === Generic_Capabilities::INTEGER)) return true;
			if ($parameter->mode === passing_mode::value) continue;
			// A dense receiver supplies one binder. A different binder can be needed
			// solely by a local or result, even if the buffer is the only input.
			if ($type instanceof dense_storage_type) {
				if ($type !== $receiver || count($fn->generic_arguments) !== 1) return true;
			} elseif ($type !== $receiver && native_index_layout::of($type) === native_index_layout::table) return true;
		}
		return false;
	}

	/** Receiver and method parameters have independent identities, even for coincident substitutions. @return list<type_definition> */
	public static function binders(ast_function_declaration|generic_call_binding $fn): array
	{
		if ($fn instanceof generic_call_binding) return $fn->generic_arguments;
		return [...($fn->generic_method_origin ? array_values($fn->parent->generic_arguments) : []), ...array_values($fn->generic_arguments)];
	}

	/** Index composed children by their path in the canonical signature. Only demanded slots enter the ABI.
	 * @return array<int|string,type_definition> */
	public static function body_binders(ast_function_declaration|generic_call_binding $fn, ?self $projection = null, ?string $requested = null): array
	{
		$types = self::binders($fn);
		$header = $fn instanceof generic_call_binding ? $fn->generic_family->declaration() : $fn;
		foreach ($header->parameters as $i => $parameter) {
			$type = $fn instanceof generic_call_binding ? $fn->parameter_type($i) : $parameter->type_def();
			if ($requested === "arg$i" || isset($projection->fixed_widths["arg$i"])) $types["arg$i"] = $type;
			self::children($type, "arg$i", $types);
			if ($type instanceof record_type_definition && $type->declaration->is_data && !Collection_Roles::mask($type)) {
				// A split input can also supply a whole Element. Only demanded projections enter the ABI.
				if ($type->application) $types["row_$i"] = $type;
				foreach (array_values($type->declaration->fields) as $ordinal => $field) {
					$member = $field->type_def();
					if ($member instanceof buffer_type_definition || Physical_Storage::owner_offsets($member))
						$types["field_{$i}_$ordinal"] = $member;
				}
			}
		}
		if ($header->has_receiver()) {
			$record = $fn instanceof generic_call_binding ? $fn->receiver->declaration : $fn->parent;
			foreach (array_values($record->fields) as $i => $field) {
				$storage = $field->type_def();
				if ($storage instanceof sparse_buffer_type_definition) $types["member$i"] = $storage;
				else self::children($storage, "member$i", $types);
			}
		}
		if ($requested === 'result_payload' || operation_requirements::projected_payload($header->return_type_def())) {
			$carrier = $fn->return_type_def();
			$types['result_payload'] = $carrier->result_protocol()?->payload_type ?? Resolved_Value::implicit_nullable_payload($carrier);
			self::children($types['result_payload'], 'result_payload', $types);
		}
		if (Collection_Roles::mask($fn->return_type_def()) && !operation_requirements::ordinary_result($header->return_type_def())) {
			$types['result'] = $fn->return_type_def();
			self::children($types['result'], 'result', $types);
		}
		// Project each compact result field as a whole owner. Use its declaration
		// ordinal even when distinct field types coincide after substitution.
		$result = $fn->return_type_def();
		if (Resolved_Value::record_layout($result) === $result && $result->declaration->is_data
			&& $result->declaration->generic_origin && !Collection_Roles::mask($result)) {
			foreach (array_values($result->declaration->fields) as $i => $field) {
				$member = $field->type_def();
				if (Physical_Storage::owner_offsets($member)) $types["result_field$i"] = $member;
			}
		}
		$owners = $fn instanceof generic_call_binding ? $fn->temporary_types : ($projection?->temporaries ?? []);
		return $types + self::owner_bindings($owners);
	}

	/** Rebuild child paths from the current applications, preserving the original root names.
	 * @param array<string,record_type_definition> $owners @return array<string,type_definition> */
	public static function owner_bindings(array $owners): array
	{
		$types = $owners;
		foreach ($owners as $key => $type) self::children($type, $key, $types);
		return $types;
	}

	/** Preserve declaration order even when two children have the same concrete type.
	 * @param array<int|string,type_definition> $types */
	private static function children(type_definition $type, string $path, array &$types): void
	{
		if ($row = self::row($type)) $types[$path . '_0'] = $row;
		if (!Collection_Roles::mask($type)) return;
		foreach ($type->application->arguments as $i => $child) {
			// A narrow leaf needs its declared stride even when the enclosing owner is open.
			if (!Collection_Roles::mask($child) && !Physical_Storage::narrow_integer_input($child)) continue;
			$key = $path . '_' . $i;
			$types[$key] = $child;
			self::children($child, $key, $types);
		}
	}

	private static function input(ast_function_declaration|generic_call_binding $header, int|string $slot): type_definition
	{
		if (is_int($slot)) return $header->parameter_type($slot);
		$receiver = $header instanceof generic_call_binding ? $header->receiver->declaration : $header->parent;
		return $receiver->fields[$slot]->type_def();
	}

	/** Recover the concrete provider type at the application boundary. */
	public static function provider_type(ast_function_declaration|generic_call_binding $header, int|string $slot, generic_projection $kind): type_definition
	{
		if ($kind === generic_projection::table || $kind === generic_projection::entry) return self::input($header, $slot);
		$type = Physical_Storage::fixed_provider($slot) ?? (is_int($slot) ? self::binders($header)[$slot] : self::body_binders($header, requested: $slot)[$slot]);
		return $type instanceof sparse_buffer_type_definition ? $type->element_type : $type;
	}
}
