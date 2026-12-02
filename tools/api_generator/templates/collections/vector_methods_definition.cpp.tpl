@inline@@n@::~@n@() = default;
@inline@@n@::@n@(const @n@&) = default;
@inline@@n@::@n@(@n@&&) noexcept = default;
@inline@@n@& @n@::operator=(const @n@&) = default;
@inline@@n@& @n@::operator=(@n@&&) noexcept = default;
@inline@@count@ @n@::size() const { return static_cast<@count@>(storage_.size()); }
@inline@bool_t @n@::empty() const noexcept { return storage_.size() == 0; }
@inline@void @n@::clear() noexcept { storage_.clear(); }
@inline@void @n@::append(@e@ value) {
    ::new (storage_.fresh_slot(sizeof(@e@))) @e@(static_cast<@e@&&>(value));
    storage_.finish_append();
}
@inline@@e@ @n@::at(@count@ index) const {
    return *reinterpret_cast<const @e@*>(storage_.slot(static_cast<unsigned long long>(index), sizeof(@e@)));
}
@inline@@e@& @n@::iteration_reference(@count@ index) {
    return *reinterpret_cast<@e@*>(storage_.slot(static_cast<unsigned long long>(index), sizeof(@e@)));
}
@inline@void @n@::set(@count@ index, @e@ value) { iteration_reference(index) = static_cast<@e@&&>(value); }
@inline@bool_t @n@::remove(@count@ index) { return index >= 0 && storage_.remove(static_cast<unsigned long long>(index)); }
@inline@bool_t @n@::has(@count@ index) const noexcept {
    return index >= 0 && static_cast<unsigned long long>(index) < storage_.size();
}
