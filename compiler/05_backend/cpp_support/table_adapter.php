<?php

declare(strict_types=1);
namespace scpp\compiler;

/** Both targets use the published native table ABI. */
final class Table_Adapter
{
	/** Native application tables and published wrappers have distinct cursor contracts. */
	public static function body(table_provider $provider, string $symbol): string
	{
		$application = $provider->kind === 'hash_vector';
		$type = $application ? 'scpp_ir::vector_hash' : "scpp::$provider->kind";
		$next = $application ? 't.select(pos, index, static_cast<Key*>(nullptr))' : 't.iteration_next_key(pos, index, ignored)';
		$current = $application ? 't.current(pos)' : 't.iteration_reference(pos)';
		$advance = $application ? 't.advance(pos, index, static_cast<Key*>(nullptr), &value)' : 't.iteration_next(pos, index, value)';
		$ops = implode(', ', table_provider::OPS);
		$key = $application ? 'int64_t' : "decltype($type::keyed_entry::key)";
		$value = $application ? 'scpp::vector_int64' : "decltype($type::keyed_entry::value)";
		return <<<CPP
void* $symbol(int64_t op, const void* raw, int64_t index, const void* k, const void* input, void* output) {
    enum { $ops };
    auto& t = *static_cast<$type*>(const_cast<void*>(raw));
    using Key = $key;
    using Value = $value;
    auto* key = static_cast<const Key*>(k);
    auto* word = static_cast<int64_t*>(output);
    switch (op) {
    case count: *word = t.size(); break;
    case empty: *word = t.size() == 0; break;
    case has: *word = t.has(*key); break;
    case read: ::new (output) Value(t.at(*key)); break;
    case put: t.set(*key, *static_cast<const Value*>(input)); break;
    case remove: *word = t.remove(*key); break;
    case limit: *word = t.iteration_limit(); break;
    case snapshot: {
        auto& pos = *static_cast<int64_t*>(const_cast<void*>(k));
        auto& ready = *static_cast<int64_t*>(const_cast<void*>(input));
        Value value{};
        ready = $advance;
        if (ready) ::new (output) Value(static_cast<Value&&>(value));
        break;
    }
    case next: {
        auto& pos = *static_cast<int64_t*>(const_cast<void*>(k));
        [[maybe_unused]] Key ignored{};
        *word = $next;
        return *word ? &$current : nullptr;
    }
    default: __builtin_trap();
    }
    return nullptr;
}

CPP;
	}
}
