struct CppFloatDefaults {
    float literal = 1.25;
    float integer = 2;
    float rounded = 9007199254740993;
};

bool cpp_float_defaults() {
    CppFloatDefaults value;
    return value->literal == 1.25 && value->integer == 2.0 && value->rounded == 9007199254740992.0;
}
