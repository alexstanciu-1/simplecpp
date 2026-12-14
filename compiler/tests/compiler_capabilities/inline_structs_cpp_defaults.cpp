struct CppScalarDefaults {
    float literal = 1.25;
    float integer = 2;
    float rounded = 9007199254740993;
    int whole = 3.75;
    bool ready = 1;
};

bool cpp_scalar_defaults() {
    CppScalarDefaults value;
    return value->literal == 1.25 && value->integer == 2.0 && value->rounded == 9007199254740992.0
        && value->whole == 3 && value->ready;
}
