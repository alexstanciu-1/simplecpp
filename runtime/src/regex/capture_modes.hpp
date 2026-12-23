// Boxed overloads are supplied only by the native boxed module.
template<int Flags>
result_or_false_int64 boxed_captures(const string& pattern, const string& subject, mixed& matches, int64 flags, int64 offset, bool all) {
    if (all) return collect_flagged<capture_order::both, true, Flags, mixed, mixed, mixed>(pattern, subject, matches, flags, offset);
    return collect_flagged<capture_order::single, true, Flags, mixed, mixed, mixed>(pattern, subject, matches, flags, offset);
}

result_or_false_int64 flagged_mixed_matches(const string& pattern, const string& subject, mixed& matches, int64 flags, int64 offset, bool all) {
    switch (flags & capture_modifiers) {
        case capture_offsets: return boxed_captures<capture_offsets>(pattern, subject, matches, flags, offset, all);
        case unmatched_as_null: return boxed_captures<unmatched_as_null>(pattern, subject, matches, flags, offset, all);
        default: return boxed_captures<capture_modifiers>(pattern, subject, matches, flags, offset, all);
    }
}
