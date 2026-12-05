<?php

declare(strict_types=1);
namespace scpp\compiler;

/** Emit the schema and construction callback only in units that decode a prepared data record. */
trait Llvm_Decoding
{
	private array $decode_walks /** array<string,string> */ = [];

	/** Nested record cleanup can invoke source code and mutate the text while its parent is reading. */
	private function decode_record_call(ast_call_expression $call, record_decode_function $binding): string
	{
		$input = $this->value($call->arguments[0]);
		$record = $binding->target;
		$walk = $this->decode_walk($record);
		$args = ['ptr %frame', "ptr $input", "ptr @$walk"];
		if ($binding->name() === 'decode') return $this->call('scpp_llvm_decode_cursor', 'ptr', $args);
		$borrow = true;
		foreach ($record->declaration->data_constructor->parameters as $field) {
			$type = $field->storage_type();
			$leaf = $type instanceof native_sequence_type ? $type->write_type() : $type;
			if (Llvm_Records::payload($leaf) !== null) $borrow = false;
		}
		$args[] = 'i32 ' . (int)($record->default_type() instanceof record_type_definition);
		$args[] = 'i32 ' . (int)$borrow;
		return $this->call('scpp_llvm_decode_text', 'ptr', $args);
	}

	/** Reserve recursive schemas before descending into their fields. */
	private function decode_walk(type_definition $type): string
	{
		$record = Llvm_Records::payload($type);
		if ($record !== null) $type = $record;
		if (isset($this->decode_walks[$type->name])) return $this->decode_walks[$type->name];
		$walk = 'decode.' . bin2hex($type->name);
		$this->decode_walks[$type->name] = $walk;
		$outer = $this->body;
		$this->body = '';
		if ($record !== null) $value = $this->decode_schema($record, $walk);
		elseif ($type instanceof native_sequence_type && isset(runtime_functions::resolve('php:func:json_decode_as')->sequences[$type::class])) {
			$value = $this->call('scpp_llvm_decode_leaf_' . Llvm_String_Abi::type_id($type), 'ptr', ['ptr %frame', 'ptr %decoder']);
		} elseif ($type instanceof native_sequence_type) {
			$read = $this->decode_walk($type->write_type());
			$id = Llvm_Records::storage($type);
			$this->declarations["scpp_llvm_empty_$id"] = "declare ptr @scpp_llvm_empty_$id(ptr)\n";
			$this->declarations["scpp_llvm_push_$id"] = "declare void @scpp_llvm_push_$id(ptr, ptr)\n";
			$value = $this->call('scpp_llvm_decode_sequence', 'ptr', ['ptr %frame', 'ptr %decoder', "ptr @$read", "ptr @scpp_llvm_empty_$id", "ptr @scpp_llvm_push_$id"]);
		} else $value = $this->call('scpp_llvm_decode_leaf_' . Llvm_String_Abi::type_id($type), 'ptr', ['ptr %frame', 'ptr %decoder']);
		$this->globals .= "define internal ptr @$walk(ptr %frame, ptr %decoder) {\n$this->body  ret ptr $value\n}\n";
		$this->body = $outer;
		return $walk;
	}

	/** Field storage is populated in input order and submitted to the data factory in declaration order. */
	private function decode_schema(record_type_definition $record, string $walk): string
	{
		$fields = $record->declaration->data_constructor->parameters;
		$shape = '{ ptr, i64, ptr, ptr }';
		$entries = [];
		$args = ['ptr %frame'];
		foreach ($fields as $i => $field) {
			$read = $this->decode_walk($field->storage_type());
			$default = 'null';
			if (!$field->required_data_input()) {
				$outer = $this->body;
				$this->body = '';
				$value = $this->data_field_default($field);
				$default = "@$walk.default.$i";
				$this->globals .= "define internal ptr $default(ptr %frame) {\n$this->body  ret ptr $value\n}\n";
				$this->body = $outer;
			}
			$label = implode(', ', $this->encoding_label($field->short_name));
			$entries[] = "$shape { $label, ptr @$read, ptr $default }";
			$this->body .= "  %slot$i = getelementptr ptr, ptr %slots, i64 $i\n  %field$i = load ptr, ptr %slot$i\n";
			$args[] = "ptr %field$i";
		}
		$value = $this->call(Llvm_Records::symbol($record) . '_data', 'ptr', $args);
		$this->globals .= "define internal ptr @$walk.make(ptr %frame, ptr %slots) {\n$this->body  ret ptr $value\n}\n";
		$this->body = '';
		$count = count($entries);
		$this->globals .= "@$walk.fields = internal constant [$count x $shape] [" . implode(', ', $entries) . "]\n";
		return $this->call('scpp_llvm_decode_fields', 'ptr', ['ptr %frame', 'ptr %decoder', "ptr @$walk.fields", "i64 $count", "ptr @$walk.make"]);
	}
}
