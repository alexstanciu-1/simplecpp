@inline@@e@* @n@::mt_data() noexcept { return reinterpret_cast<@e@*>(const_cast<unsigned char*>(storage_.data())); }
@inline@const @e@* @n@::mt_data() const noexcept { return reinterpret_cast<const @e@*>(storage_.data()); }
