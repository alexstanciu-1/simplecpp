struct JsFloatDefaults {
    literal: float = 1.25;
    integer: float = 2;
    rounded: float = 9007199254740993;
}

function js_float_defaults(): bool {
    let value: JsFloatDefaults;
    return value.literal === 1.25 && value.integer === 2.0 && value.rounded === 9007199254740992.0;
}
