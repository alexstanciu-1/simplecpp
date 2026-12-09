namespace scpp_ir {
// The destination proof admits only trivial all-int records. Inputs are snapshots.
template<class T, class... Fields> inline void append_fields(sequence& dst, Fields... fields) {
    if (dst.size() < dst.capacity()) {
        ::new (scpp::detail::collection_slot{dst.fresh_slot(sizeof(T))}) T{static_cast<scpp::int64>(fields)...};
        dst.finish_append();
        return;
    }
    const T value{static_cast<scpp::int64>(fields)...};
    dst.append_copy(&value);
}
}
