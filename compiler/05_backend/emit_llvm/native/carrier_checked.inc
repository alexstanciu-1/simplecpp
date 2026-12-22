extern "C" int64_t scpp_carrier_checked(int64_t present, int64_t value) {
    if (!present) return scpp::nullable_int64{}.value();
    return value;
}
