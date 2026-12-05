<?php

declare(strict_types=1);
namespace scpp\compiler;

/** Demand one private traversal per prepared type visited in this module. */
trait Llvm_Encoding
{
	private array $encoding_walks /** array<string,string> */ = [];

	/** Reserve the symbol before visiting child fields so recursive owners reuse the same walk. */
	private function encoding_walk(type_definition $type): string
	{
		if (isset($this->encoding_walks[$type->name])) return $this->encoding_walks[$type->name];
		$walk = 'encode.' . bin2hex($type->name);
		$this->encoding_walks[$type->name] = $walk;
		$outer = $this->body;
		$this->body = '';
		$this->encoding_value($type, '%input');
		$this->globals .= "define internal void @$walk(ptr %frame, ptr %input, ptr %out) {\n$this->body  ret void\n}\n";
		$this->body = $outer;
		return $walk;
	}

	/** @return string[] Pointer and byte count for a borrowed source identifier. */
	private function encoding_label(string $text): array
	{
		$id = $this->next++;
		$length = strlen($text);
		$escaped = preg_replace('/../', '\\\\$0', bin2hex($text));
		$this->globals .= "@label.$id = private unnamed_addr constant [$length x i8] c\"$escaped\"\n";
		return ["ptr @label.$id", "i64 $length"];
	}

	private function encoding_child(type_definition $type, string $input): void
	{
		$walk = $this->encoding_walk($type);
		$this->body .= "  call void @$walk(ptr %frame, ptr $input, ptr %out)\n";
	}

	/** Emit encoder operations from the structural capability selected during preparation. */
	private function encoding_value(type_definition $type, string $input): void
	{
		$out = 'ptr %out';
		$shape = $type->structural_encoding();
		switch ($shape) {
			case encoding_shape::record:
				$fields = $type->declaration->data_constructor->parameters;
				$this->call('scpp_llvm_encode_record', 'void', [$out, ...$this->encoding_label($type->name), 'i64 ' . count($fields)]);
				foreach ($fields as $field) {
					$this->call('scpp_llvm_encode_field', 'void', [$out, ...$this->encoding_label($field->short_name)]);
					$slot = $this->call(Llvm_Records::field($field->parent->definition, $field->short_name), 'ptr', ["ptr $input"]);
					$this->encoding_child($field->type_def(), $slot);
				}
				$this->call('scpp_llvm_encode_end_object', 'void', [$out]);
				return;
			case encoding_shape::owner:
				$identity = $this->call('scpp_llvm_record_address', 'ptr', ["ptr $input"]);
				$walk = $this->encoding_walk($type->payload);
				$this->call('scpp_llvm_encode_owner', 'void', [$out, "ptr $identity", "ptr $input", "ptr @$walk"]);
				return;
			case encoding_shape::optional:
				$id = $this->next++;
				$storage = Llvm_Records::storage($type);
				$args = ['ptr %frame', "ptr $input"];
				$present = $this->call("scpp_llvm_present_$storage", 'ptr', $args);
				$test = $this->slot_truth(type_bool::instance(), $present);
				$this->body .= "  br i1 $test, label %payload.$id, label %null.$id\npayload.$id:\n";
				$this->encoding_child($type->payload_type, $this->call("scpp_llvm_coalesced_$storage", 'ptr', $args));
				$this->body .= "  br label %done.$id\nnull.$id:\n";
				$this->call('scpp_llvm_encode_null', 'void', [$out]);
				$this->body .= "  br label %done.$id\ndone.$id:\n";
				return;
			case encoding_shape::mapping:
			case encoding_shape::sequence:
				$id = $this->next++;
				$storage = Llvm_Records::storage($type);
				$count = $this->call("scpp_llvm_cardinality_count_$storage", 'ptr', ['ptr %frame', "ptr $input"]);
				$this->body .= "  %size$id = load i64, ptr $count\n";
				$this->call('scpp_llvm_encode_' . $shape->name, 'void', [$out, "i64 %size$id"]);
				[$item, $key, $mark, $cursor] = $this->collection_advance($type, $input, $id);
				if ($shape === encoding_shape::mapping) {
					$key_type = $type->key_type;
					$writer = $key_type === type_string::instance() ? 'string_key' : 'key_' . Llvm_String_Abi::type_id($key_type);
					$this->call('scpp_llvm_encode_' . $writer, 'void', [$out, "ptr $key"]);
				}
				$this->encoding_child($type->write_type(), $item);
				$this->call('scpp_llvm_release', 'void', ['ptr %frame', "i64 $mark", 'i32 0']);
				$this->body .= "  br label %step.$id\n";
				$this->collection_step($type, $cursor, $id);
				$this->call('scpp_llvm_encode_end_' . ($shape === encoding_shape::mapping ? 'object' : 'array'), 'void', [$out]);
				return;
			case encoding_shape::null_value:
				$this->call('scpp_llvm_encode_null', 'void', [$out]);
				return;
			case encoding_shape::leaf:
			case encoding_shape::signed_integer:
			case encoding_shape::unsigned_integer:
				$this->call('scpp_llvm_encode_leaf_' . Llvm_String_Abi::type_id($type), 'void', [$out, "ptr $input"]);
				return;
			default:
				throw new \LogicException('Unprepared LLVM encoding for ' . $type->name);
		}
	}
}
