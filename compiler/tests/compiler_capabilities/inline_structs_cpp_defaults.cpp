struct CppScalarDefaults {
    float literal = 1.25;
    float integer = 2;
    float rounded = 9007199254740993;
    int whole = 3.75;
    bool ready = 1;
};

bool cpp_scalar_defaults() {
    CppScalarDefaults value;
    if (value->literal != 1.25 || value->integer != 2.0 || value->rounded != 9007199254740992.0
        || value->whole != 3 || !value->ready) return false;
    int post = value->whole++;
    int pre = --value->whole;
    value->whole **= 2;
    int compound = (value->whole += 2);
    return post == 3 && pre == 3 && compound == 11 && value->whole == 11;
}

int cpp_inline_copy(value<InlineCounter> item) {
    item->n += 2;
    return item->n;
}
