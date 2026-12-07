<?php

declare(strict_types=1);
namespace scpp\compiler;

/** Concrete class dispatch slots follow the single base chain. Overrides reuse the inherited position. */
final class Llvm_Virtual
{
	/** @return array<string,ast_function_declaration> Implementations in ABI slot order. */
	private static function methods(record_type_definition $type): array
	{
		$base = $type->base();
		$methods = $base === null ? [] : self::methods($base);
		foreach ($type->declaration->methods as $name => $method) {
			if ($method->has_virtual_dispatch()) $methods[$name] = $method;
		}
		return $methods;
	}

	public static function table(record_type_definition $type): string
	{
		return 'virtual_' . bin2hex($type->declaration->symbol_key());
	}

	/** Publish the active implementations in the concrete type's defining unit. */
	public static function publish(record_type_definition $type, Llvm_Contracts $contracts, Llvm_Writer $writer, ?string $directory): string
	{
		$entries = [];
		foreach (self::methods($type) as $method) {
			if ($method->is_abstract) {
				$entries[] = 'ptr null';
				continue;
			}
			$abi = $contracts->signature($method);
			$writer->imports[$abi->name] = $abi->declaration;
			$entries[] = 'ptr @' . $abi->name;
		}
		$name = self::table($type);
		$views = $directory === null ? 'null' : '@' . $directory;
		return "@$name = constant { ptr, ptr } { ptr @{$name}_methods, ptr $views }\n" . "@{$name}_methods = private constant [" . count($entries) . ' x ptr] [' . implode(', ', $entries) . "]\n";
	}

	/** Pin an explicitly owned class receiver through argument evaluation and the indirect call. */
	public static function invoke(Function_Plan $plan, Llvm_Expressions $expr, Llvm_Contracts $contracts, ast_call_expression $site,
		ast_function_declaration $method, bool $initialize, bool $borrow): Plan_Value
	{
		$source = $site->receiver;
		if (!$source?->type_def() instanceof shared_record_type_definition || !$expr->layout($source->type_def()) instanceof Owner_Layout
			|| $source->type_def()->payload->exception_descendant()) Function_Plan::unsupported($site);
		$index = array_search($method->short_name, array_keys(self::methods($method->parent->definition)), true);
		if ($index === false) Function_Plan::unsupported($site);
		$owner = $expr->operand($source);
		Llvm_Owners::stage($plan, $owner);
		$self = $plan->temporary(Plan_Kind::address, $contracts->layout($method->parent->definition));
		$plan->life->invoke($plan, new Plan_Native('require', [$owner], $self));
		$target = $plan->temporary(Plan_Kind::address);
		$plan->steps[] = new Plan_Native('virtual_method', [$owner, new Plan_Value(Plan_Kind::integer, (string)$index)], $target);
		return Llvm_Calls::plan($plan, $expr, $contracts->signature($method), $site, $initialize, $self, $target, borrow: $borrow);
	}
}
