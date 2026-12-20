<?php

declare(strict_types=1);
namespace scpp\compiler;

/** Independent field addresses in otherwise ordinary functions and lexical scopes. */
trait Lowered_Field_Places
{
	/** @var array<int|string,array<string,scalar_place>> */
	private array $field_places = [];
	/** @var list<type_definition> */
	private array $binders = [];
	/** @var array<string,ast_function_declaration> Current publication, independent of cached call syntax. */
	private array $shared_owners = [];

	/** Attach the private signature to ordinary local and field bindings. */
	private function bind_places(ast_function_declaration $fn, record_projection $projection): void
	{
		$this->binders = record_projection::binders($fn);
		foreach ($projection->places as $i => [$source, $field]) {
			$id = is_int($source) ? spl_object_id($fn->parameters[$source]) : $source;
			$place = new scalar_place("p$i", $source === 'this' && ($fn->parent->fields[$field]->type_def() instanceof hash_type_definition) ? 'table' : 'element');
			if ($field === null) $this->locals[$id] = $place;
			else $this->field_places[$id][$field] = $place;
		}
	}

	private function descriptor_for(type_definition $type): string
	{
		return 'd' . (record_projection::position($type, $this->binders) ?? throw new \LogicException("Unbound descriptor $type->name"));
	}

	/** @return array<string,scalar_place> */
	private function field_source(ast_expression $base): array
	{
		if ($base instanceof ast_call_expression || isset($base->record_call)) return $this->acquire_fields($base);
		return $this->field_places[$base instanceof ast_this_expression ? 'this' : spl_object_id($base->local_binding())] ?? [];
	}

	/** Construct an inactive destination once from the prepared source operation. */
	private function construct_leaf(scalar_place $to, ast_expression $value): void
	{
		if ($value instanceof ast_index_expression) {
			$this->collection_access($value, $to);
			return;
		}
		if ($value instanceof ast_call_expression) {
			$this->scoped(fn() => $this->forward_places($value, [], $to));
			return;
		}
		if ($value instanceof ast_string_expression) $from = $this->snapshot_payload_string($value, value_conversion::identity);
		elseif ($value instanceof ast_integer_expression) {
			$from = $this->function->place();
			$this->function->store($from, $this->value($value));
		} else $from = $this->reference($value);
		$this->function->instructions[] = new lowered_element(element_action::copy, $to, $from, $this->descriptor_for($value->type_def()), address_of_source: $value instanceof ast_key_literal);
	}

	/** Start the copied field lifetime and register its cleanup after success. */
	private function copy_leaf(scalar_place $from, type_definition $type): scalar_place
	{
		$to = $this->function->place('element');
		$d = $this->descriptor_for($type);
		$this->function->instructions[] = new lowered_element(element_action::copy, $to, $from, $d);
		$this->function->instructions[] = new lowered_cleanup_local(new lowered_descriptor_drop($d), $to);
		++$this->next_guard;
		return $to;
	}

	/** Acquire in written order and bind each successful acquisition to its canonical field. @return array<string,scalar_place> */
	private function acquire_fields(ast_expression $source): array
	{
		$fields = $source->type_def()->declaration->fields;
		$result = [];
		if ($source instanceof ast_call_expression) {
			foreach ($fields as $name => $field) $result[$name] = $this->function->place('element');
			$this->scoped(fn() => $this->forward_places($source, $result, null));
			foreach ($fields as $name => $field) {
				$this->function->instructions[] = new lowered_cleanup_local(new lowered_descriptor_drop($this->descriptor_for($field->type_def())), $result[$name]);
				++$this->next_guard;
			}
		} elseif ($call = $source->record_call ?? null) {
			$names = array_keys($fields);
			foreach ($call->arguments as $i => $arg) $result[$names[$call->named->slots[$i] ?? $i]] = $this->element_acquire($arg);
		} else {
			foreach ($this->field_source($source) as $name => $place) $result[$name] = $this->copy_leaf($place, $fields[$name]->type_def());
		}
		return $result;
	}

	/** No live field changes until acquisition of the entire replacement succeeds. @param array<string,scalar_place> $target */
	private function replace_fields(array $target, ast_expression $source): void
	{
		$fresh = [];
		foreach ($target as $name => $place) $fresh[$name] = $this->function->place('element');
		$this->scoped(fn() => $this->deliver_fields($source, $fresh));
		foreach ($fresh as $name => $place) {
			$type = $source->type_def()->declaration->fields[$name]->type_def();
			$this->function->instructions[] = new lowered_element(element_action::commit, $target[$name], $place, $this->descriptor_for($type));
		}
	}

	/** Publish all result fields together after successful acquisition. @param array<string,scalar_place> $out */
	private function deliver_fields(ast_expression $value, array $out): void
	{
		if ($value instanceof ast_call_expression) {
			$this->forward_places($value, $out, null);
			return;
		}
		$fields = $value->type_def()->declaration->fields;
		$source = isset($value->record_call) ? $this->acquire_fields($value) : $this->field_source($value);
		// A partially delivered result is private until all fields have been acquired.
		$result = new scalar_place('out', 'element');
		$this->scoped(function () use ($out, $fields, $source, $result) {
			foreach ($out as $name => $target) {
				$d = $this->descriptor_for($fields[$name]->type_def());
				$slot = new scalar_place($target->name, 'element', aggregate: $result);
				$this->function->instructions[] = new lowered_element(element_action::copy, $slot, $source[$name], $d, destination_parameter: true);
				$this->function->instructions[] = new lowered_cleanup_local(new lowered_descriptor_drop($d), $slot);
				++$this->next_guard;
			}
		}, $result);
	}

	/** Rebind the existing prepared call in declaration order after evaluation in written order. @param array<string,scalar_place> $out */
	private function forward_places(ast_call_expression $site, array $out, ?scalar_place $to): void
	{
		$fn = $site->implementation();
		$name = $fn instanceof generic_call_binding ? $fn->name() : ($fn->generic_method_origin ?? $fn->generic_origin)->name();
		$owner = $this->shared_owners[$name];
		$plan = $owner->shared_plan;
		$types = $fn instanceof generic_call_binding ? $fn->generic_arguments : record_projection::binders($fn);
		$providers = [];
		foreach ($plan->projections() as [$slot, $kind]) $providers[] = is_int($slot) ? $this->descriptor_for($types[$slot]) : "d$slot";
		$ordered = [];
		if ($site->receiver) $ordered['this'] = $this->field_source($site->receiver);
		foreach ($site->arguments as $i => $argument) {
			$slot = $site->named->slots[$i] ?? $i;
			$borrow = $owner->parameters[$slot]->mode !== passing_mode::value;
			if ($argument->type_def() instanceof record_type_definition) $ordered[$slot] = $borrow ? $this->field_source($argument) : $this->acquire_fields($argument);
			else $ordered[$slot] = $borrow ? $this->reference($argument) : $this->element_acquire($argument);
		}
		if ($plan->record) {
			$ordered['out'] = $out;
			$inputs = [];
			foreach ($plan->record->places as [$index, $name]) $inputs[] = $name === null ? $ordered[$index] : $ordered[$index][$name];
		} else {
			ksort($ordered);
			$inputs = array_values($ordered);
		}
		$signature = new scalar_signature($plan->name, array_fill(0, count($inputs), 'view'), null, $to === null, output: $to ? 'element' : 'i64');
		$signature->forward_providers($plan, $providers);
		$this->function->define(scalar_opcode::call, $inputs, $signature, $to);
	}
}
