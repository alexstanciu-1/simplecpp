<?php

declare(strict_types=1);
namespace scpp\compiler;

/** PHP result extraction writes its payload on success and publishes the selected diagnostic and status. */
trait Llvm_Take
{
	/** Allocate fresh outputs in their lexical block even if the first take is skipped. */
	private function take_locals(?ast_node $block): void
	{
		if (!$block instanceof ast_statement_block) return;
		foreach ($block->scope->declarations as $local) {
			if (!$local instanceof ast_produced_binding || !$local->parent instanceof ast_take_expression) continue;
			if ($local->is_take_payload()) $slot = $this->call('scpp_llvm_take_slot_' . Llvm_Records::storage($local->type_def()), 'ptr', ['ptr %frame']);
			elseif ($local->type_def() === type_bool::instance()) $slot = $this->call('scpp_llvm_literal_bool', 'ptr', ['ptr %frame', 'i32 0']);
			else $slot = $this->call('scpp_llvm_empty_' . Llvm_Records::storage($local->type_def()), 'ptr', ['ptr %frame']);
			$this->locals[spl_object_id($local)] = $slot;
		}
	}

	private function local_address(ast_local_binding $local): string
	{
		$address = $this->locals[spl_object_id($local)];
		if ($local instanceof ast_produced_binding && $local->is_take_payload()) return $this->call('scpp_llvm_take_address', 'ptr', ["ptr $address"]);
		return $address;
	}

	/** Preserve an existing destination on a miss, including the last successful loop value. */
	private function take_result(ast_take_expression $take): string
	{
		$type = $take->input->type_def();
		$id = $this->next++;
		$storage = Llvm_Records::storage($type);
		$source = $this->value($take->input);
		$args = ['ptr %frame', "ptr $source"];
		$ok = $this->call("scpp_llvm_has_payload_$storage", 'ptr', $args);
		$test = $this->slot_truth(type_bool::instance(), $ok);
		$this->body .= "  br i1 $test, label %take.$id, label %status.$id\ntake.$id:\n";
		$payload = $take->slots[0];
		$extract = "scpp_llvm_extract_$storage";
		if ($payload instanceof ast_produced_binding && $payload->is_take_payload()) {
			$slot = $this->locals[spl_object_id($payload)];
			$this->call("scpp_llvm_take_emplace_$storage", 'void', ["ptr $slot", "ptr $source"]);
		} else {
			$value = $this->call($extract, 'ptr', $args);
			$this->call('scpp_llvm_store_' . Llvm_Records::storage($payload->type_def()), 'void', ['ptr ' . $this->local_address($payload), "ptr $value"]);
		}
		$this->body .= "  br label %status.$id\nstatus.$id:\n";
		foreach (array_slice($take->slots, 1) as $output) {
			$value = $output->type_def() === type_bool::instance() ? $ok : $this->call("scpp_llvm_error_$storage", 'ptr', [...$args, "ptr $ok"]);
			$this->call('scpp_llvm_store_' . Llvm_Records::storage($output->type_def()), 'void', ['ptr ' . $this->local_address($output), "ptr $value"]);
		}
		return $ok;
	}
}
