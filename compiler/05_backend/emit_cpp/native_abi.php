<?php
declare(strict_types=1);
namespace scpp\compiler;

/** Emit a qualified call using the original C declarations. Source operands are already captured. */
trait Cpp_Native_Abi
{
	/** Materialize each native projection from one completed source operand. */
	private function native_abi(lowered_runtime_call $step): string
	{
		$plan = $step->abi;
		foreach ($plan['headers'] as $header) $this->module_headers[$header] = "#include <$header>\n";
		$text = "    {\n";
		$values = [];
		foreach ($step->arguments as $i => $argument) {
			if ($argument->kind === 'static_bytes') {
				$values["data:$i"] = self::literal($argument->value);
				$values["length:$i"] = strlen($argument->value);
				continue;
			}
			$value = $this->value($argument->value);
			if ($argument->kind === 'string') {
				$values["data:$i"] = "$value.data()";
				$values["length:$i"] = "static_cast<size_t>($value.size())";
			} else $values[$i] = $value;
		}
		if ($record = $plan['record']) {
			$text .= "        ::{$record['name']} native_record{};\n";
			foreach ($plan['write'] as $field => $input) $text .= "        native_record.$field = {$values[$input]};\n";
		}
		$values['record'] = '&native_record';
		$values['null'] = 'nullptr';
		$args = [];
		foreach ($plan['args'] as [, $from]) $args[] = is_array($from) ? $from['constant'] : $values[$from];
		$text .= "        [[maybe_unused]] auto native_result = ::$step->operation(" . implode(', ', $args) . ");\n";
		$result = 'native_result';
		if ($field = $plan['read']) $result = "(native_result == 0 ? native_record.$field : -1)";
		if ($drop = $plan['release']) {
			$text .= "        const bool acquired = native_result != nullptr;\n        if (acquired) ::$drop(native_result);\n";
			$result = 'acquired';
		}
		if ($step->result) $text .= "        {$step->result->name} = static_cast<int64_t>($result);\n";
		return $text . "    }\n";
	}
}
