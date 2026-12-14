struct JsScalarDefaults {
    literal: float = 1.25;
    integer: float = 2;
    rounded: float = 9007199254740993;
    whole: int = 3.75;
    ready: bool = 1;
}

function js_scalar_defaults(): bool {
    let value: JsScalarDefaults;
    return value.literal === 1.25 && value.integer === 2.0 && value.rounded === 9007199254740992.0
        && value.whole === 3 && value.ready;
}
