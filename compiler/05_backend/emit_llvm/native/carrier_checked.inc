extern "C" int64_t scpp_coalesce_checked(int64_t present, int64_t value) {
    if (!present) throw std::domain_error("coalesce_selected_branch_has_no_usable_value_domain");
    return value;
}

extern "C" int64_t scpp_carrier_checked(int64_t present, int64_t value) {
    if (!present) return scpp::nullable_int64{}.value();
    return value;
}
