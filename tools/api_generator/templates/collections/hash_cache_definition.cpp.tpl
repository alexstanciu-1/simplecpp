@inline@bool @n@::live_has(const @k@& key) const {
    const auto* value = storage_ ? storage_->find(key) : nullptr;
    return value && value->ptr && value->ptr->count;
}
@inline@@count@ @n@::live_count() const {
    @count@ count = 0;
    if (storage_) for (::size_t i = 0; i < storage_->used; ++i) {
        if (!storage_->live[i]) continue;
        const auto& value = storage_->at_slot(i).value;
        if (value.ptr && value.ptr->count) ++count;
    }
    return count;
}
@inline@@weak_owner@ @n@::lock_entry(const @k@& key) {
    if (!storage_) return {};
    const auto hit = storage_->locate(key);
    if (hit.position == UINT32_MAX) return {};
    auto owner = storage_->at_slot(hit.position).value.lock();
    if (!owner) storage_->erase(hit);
    return owner;
}
@inline@@count@ @n@::prune_expired() {
    @count@ removed = 0;
    if (storage_) for (::size_t i = 0; i < storage_->used; ++i) {
        if (!storage_->live[i]) continue;
        const auto& item = storage_->at_slot(i);
        if (!item.value.ptr || !item.value.ptr->count) {
            storage_->remove(item.key);
            ++removed;
        }
    }
    return removed;
}
@inline@bool @n@::live_next(@count@& position, @count@ limit, @weak_owner@& value, @k@* key) const {
    while (storage_) {
        const auto* item = storage_->iteration_select(position, limit);
        if (!item) break;
        ++position;
        auto owner = item->value.lock();
        if (!owner) continue;
        if (key) *key = item->key;
        value = static_cast<@weak_owner@&&>(owner);
        return true;
    }
    return false;
}
@inline@bool @n@::live_next_key(@count@& position, @count@ limit, @k@& key) const {
    while (storage_) {
        const auto* item = storage_->iteration_select(position, limit);
        if (!item) break;
        ++position;
        if (!item->value.ptr || !item->value.ptr->count) continue;
        key = item->key;
        return true;
    }
    return false;
}
