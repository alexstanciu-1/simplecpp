    if (arg2 < 0 || arg2 > arg0.size()) throw ValueError("string_byte_find_if offset outside subject");
    if (!arg1) throw ValueError("string_byte_find_if requires a predicate");
    const char* begin = arg0.data();
    const char* end = begin + arg0.size();
    const char* hit = std::find_if(begin + arg2, end, [arg1](unsigned char byte) { return arg1(byte); });
    if (hit == end) return result_or_false_int64::from_false();
    return result_or_false_int64{static_cast<int64>(hit - begin)};
