@inline@@v@ @n@::@shared_lookup_member@(const @k@& key) const {
    const auto* value = storage_ ? storage_->find(key) : nullptr;
    return value ? *value : @v@{};
}
