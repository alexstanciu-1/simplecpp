use std::ffi::c_void;

#[repr(C)]
struct Hidden {
    #[cfg(add_field)]
    revision: i64,
    quantity: i64,
}

static SAMPLE: Hidden = Hidden {
    #[cfg(add_field)]
    revision: 17,
    quantity: 6,
};

#[no_mangle]
pub extern "C" fn sample_hidden() -> *const c_void {
    (&SAMPLE as *const Hidden).cast()
}

/// The pointer must come from this provider and remain live through the read.
#[no_mangle]
pub unsafe extern "C" fn read_hidden(pointer: *const c_void) -> i64 {
    (*pointer.cast::<Hidden>()).quantity
}
