@inline@@count@ @n@::@limit_method@() const { return size(); }
@inline@bool_t @n@::@next_method@(@count@& position, @count@ limit, @e@& value) const {
    @count@ key;
    return @next_method@(position, limit, key, value);
}
@inline@bool_t @n@::@next_method@(@count@& position, @count@ limit, @count@& key, @e@& value) const {
    if (position < 0 || limit < 0) ::scpp::detail::collection_bounds("iteration_bounds");
    const auto* item = position < limit && has(position) ? &@iteration_item@ : nullptr;
    if (!item) return false;
    auto selected = *item;
    const auto selected_key = position;
    ++position;
    key = selected_key;
    value = static_cast<@e@&&>(selected);
    return true;
}
