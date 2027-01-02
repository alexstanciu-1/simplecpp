<?php

declare(strict_types=1);
namespace scpp\compiler;

/**
 * Stored-value write checks stop at reference-identity boundaries, never at inline value fields.
 * Stage 3. Trace readonly writes through inline fields and stop at reference-identity boundaries.
 */
#[Stage(Stage::PREPARATION)]
#[Subject(Subject::ASSIGNMENTS)]
#[Responsibilities(Responsibility::OWNERSHIP, Responsibility::DIAGNOSTICS)]
#[MigrationPending('M07')]
final class Readonly_Access
{
	public static function field(ast_field_expression $site): ast_instance_field
	{
		$type = $site->receiver->member_type();
		if ($type instanceof runtime_field_type || $site->archive_read !== null) throw new diagnostic($site->source(), $site->byte_start(), 'Runtime properties are read-only');
		if ($type instanceof type_segment_range) throw new diagnostic($site->source(), $site->byte_start(), 'Cannot modify a segment_range field');
		return $site->field_record?->field($site->field) ?? throw new \LogicException('Unresolved field');
	}

	/** Borrowed capture chains preserve the owning binding's access mode. */
	public static function readonly_origin(?ast_local_binding $binding): ?ast_local_binding
	{
		while ($binding instanceof ast_closure_capture && $binding->by_reference) {
			$binding = $binding->initializer->local_def();
		}
		if ($binding instanceof ast_produced_binding && $binding->parent instanceof ast_foreach_statement) {
			$loop = $binding->parent;
			$type = $loop->source_value->type_def();
			if ($type instanceof segment_type && ($type->read_only || $loop->keys_only || $loop->key === $binding)) return $binding;
		}
		if (($binding instanceof ast_produced_binding && $binding->parent instanceof ast_inline_job)
			|| ($binding instanceof ast_parameter_declaration && $binding->parent instanceof ast_lambda_expression
				&& $binding->parent->parent instanceof ast_inline_job && $binding->parent->parent->iteration !== null && $binding->id === 0)) return $binding;
		return $binding instanceof ast_closure_capture
			|| ($binding instanceof ast_parameter_declaration && ($binding->mode === passing_mode::readonly_reference || $binding->is_readonly_pack())) ? $binding : null;
	}

	/**
	 * Diagnose writes at the source binding that supplies the read-only storage.
	 * Stage 3. Diagnose the originating readonly binding for ordinary and substituted writes.
	 */
	#[Migrated('M07')]
	#[Action('require_writable')]
	#[Consumes(Contract::SOURCE)]
	#[Produces(Contract::SEMANTIC_DESTINATION)]
	public static function require_writable(ast_node $site, ?ast_local_binding $binding): void
	{
		$origin = self::readonly_origin($binding);
		if ($origin !== null) {
			if ($origin instanceof ast_produced_binding && $origin->parent instanceof ast_foreach_statement)
				throw new diagnostic($site->source(), $site->byte_start(), 'Cannot write to a read-only hash segment binding: ' . $origin->short_name);
			if ($origin instanceof ast_parameter_declaration && $origin->is_readonly_pack())
				throw new diagnostic($site->source(), $site->byte_start(), 'Cannot write to read-only variadic pack: ' . $origin->short_name);
			if ($origin instanceof ast_produced_binding || ($origin instanceof ast_parameter_declaration && $origin->mode === passing_mode::value))
				throw new diagnostic($site->source(), $site->byte_start(), 'The each index is read-only');
			$message = $origin instanceof ast_closure_capture ? 'Cannot write to by-value capture: ' : 'Cannot write through read-only reference: ';
			throw new diagnostic($site->source(), $site->byte_start(), $message . $origin->short_name);
		}
	}

	/** Validate a mutation path; only a direct, approved constructor initialization can bypass its own field. */
	public static function write(ast_expression $site, bool $payload = false, ?ast_instance_field $initializing = null, bool $field_write = false,
		?ast_writable_element $borrow = null): void
	{
		if ($payload && $site->member_type()->mutates_referenced_value()) return;
		while ($site instanceof ast_field_expression) {
			$field_write = $field_write && $site->field_access === record_access::inline;
			$field = self::field($site);
			if ($field->is_private_set) {
				$owner = $site;
				while (!($owner instanceof ast_record_declaration || $owner instanceof ast_file_node)) $owner = $owner->parent;
				if ($owner !== $field->parent) {
					throw new diagnostic($site->source(), $site->byte_start(), 'Cannot modify private(set) property ' . $field->short_name);
				}
			}
			if ($field->is_readonly && $field !== $initializing) {
				throw new diagnostic($site->source(), $site->byte_start(), 'Cannot modify readonly property ' . $field->short_name);
			}
			$site = $site->receiver;
			if ($site->member_type()->mutates_referenced_value()) return;
		}
		$storage = $site instanceof ast_index_expression ? $site->receiver : $site;
		if ($storage->type_def() instanceof segment_type && $storage->type_def()->read_only)
			throw new diagnostic($site->source(), $site->byte_start(), 'Cannot write through a read-only segment');
		if ($storage instanceof ast_name_expression && ast_writable_element::origin($storage->local_binding()) !== null) {
			// The iteration protects the slot for an inline field write. Other borrows need their own proof.
			if ($site === $storage && ($field_write || $borrow === $storage->local_binding())) return;
			throw new diagnostic($site->source(), $site->byte_start(), 'This operation cannot borrow a writable foreach element');
		}
		if ($site instanceof ast_name_expression) self::require_writable($site, $site->local_binding());
	}
}

/**
 * Transient presence and readonly initialization of fields owned by the current constructor.
 * Stage 3. Join field initialization states at reachable constructor exits before reporting missing writes.
 */
#[Stage(Stage::PREPARATION)]
#[Subject(Subject::ASSIGNMENTS)]
#[Responsibilities(Responsibility::EVALUATION, Responsibility::EFFECTS, Responsibility::DIAGNOSTICS)]
#[MigrationPending('M07')]
final class Constructor_Initialization
{
	/** PROPERTIES */
	/** Field states: 0 uninitialized, 1 initialized, 2 path-dependent. @var array<string,int> */
	public array $states /** array<string,uint8> */ = [];
	/** Retain the declaring record while tracking its constructor field states. */
	private ast_record_declaration $record;

	/** CONSTRUCTOR */
	/** Seed the tracked fields from their declaration defaults. */
	public function __construct(ast_record_declaration $record)
	{
		$this->record = $record;
		foreach ($record->fields as $field) {
			$type = $field->type_def();
			if ($field->is_readonly || default_construction::of($type) === default_construction::deferred
				|| ($type instanceof enum_type_definition && $field->initializer === null && ($field->is_private || $field->is_private_set)
					&& $field->source()->flavor === flavor::php)) {
				$this->states[$field->short_name] = $field->initializer === null ? 0 : 1;
			}
		}
	}

	/** METHODS */
	/** Recognize one direct constructor write before preparing its RHS; settlement follows successful conversion. */
	public function assignment(ast_field_expression $site, bool $in_loop): ?ast_instance_field
	{
		$field = Readonly_Access::field($site);
		$state = $this->states[$field->short_name] ?? null;
		if ($state === null || !($site->receiver instanceof ast_this_expression) || $field->parent !== $this->record) return null;
		if ($field->is_readonly && ($in_loop || $state !== 0)) {
			throw new diagnostic($site->source(), $site->byte_start(), 'Readonly property must be initialized exactly once: ' . $field->short_name);
		}
		if ($state === 1) return null;
		if ($in_loop) {
			throw new diagnostic($site->source(), $site->byte_start(), 'Required property must be initialized outside a loop: ' . $field->short_name);
		}
		return $field;
	}

	/** Check direct reads of tracked fields on the current instance. */
	public function read(ast_field_expression $site, ast_instance_field $field): void
	{
		if ($site->receiver instanceof ast_this_expression && $field->parent === $this->record
			&& ($this->states[$field->short_name] ?? 1) !== 1) {
			$this->uninitialized($site, $field);
		}
	}

	public function complete(ast_node $site): void
	{
		foreach ($this->states as $name => $state) {
			if ($state !== 1) $this->uninitialized($site, $this->record->fields[$name]);
		}
	}

	private function uninitialized(ast_node $site, ast_instance_field $field): never
	{
		$contract = $field->is_readonly ? 'Readonly' : 'Required';
		throw new diagnostic($site->source(), $site->byte_start(), $contract . ' property is not initialized: ' . $field->short_name);
	}
}
