#[cfg(unity)]
mod provider;
use provider::*;
use std::{ffi::c_void, panic, rc::Rc, sync::Arc};

#[cfg(unity)]
mod opaque;
#[cfg(unity)]
use opaque::{read_hidden, sample_hidden};
#[cfg(not(unity))]
extern "C" {
    fn sample_hidden() -> *const c_void;
    fn read_hidden(pointer: *const c_void) -> i64;
}

#[no_mangle]
pub unsafe fn opaque_path(p: *const c_void) -> i64 { read_hidden(p) }

#[no_mangle]
pub fn dynamic_path(x: i64, replacement: i64) -> i64 {
    let p = pair_step(Pair { expected: x, replacement });
    let c = change_step(InvoiceQuantityChange { row: 0, expected: p.expected, replacement: p.replacement });
    let mut row = [x];
    if checked_quantity(&mut row, c) == 1 { row[0] } else { -1 }
}

#[no_mangle]
pub fn scalar_path(x: i64) -> i64 { dynamic_path(x, 7) }

#[no_mangle]
pub fn guard_path(fail: bool) -> i64 {
    let _outer = Guard(3);
    consume_guard(Guard(1), fail).unwrap_or_else(|code| -code)
}

#[no_mangle]
pub fn catch_guard(fail: bool) -> i64 {
    let _outer = Guard(3);
    panic::catch_unwind(|| unwind_guard(Guard(1), fail))
        .unwrap_or_else(|payload| -*payload.downcast::<i64>().unwrap())
}

#[no_mangle]
pub fn owner_path(owner: &mut Option<Rc<Guard>>, fail: bool) -> Result<i64, i64> {
    let saved = owner.clone();
    let extra = replace_owner(owner, fail)?;
    checked_owner(saved, extra)
}

fn main() {
    println!("scalar {}", scalar_path(5));
    println!("dynamic {} {}", dynamic_path(5, 8), dynamic_path(5, 0));
    let pair = c_pair(Pair { expected: 4, replacement: 5 });
    assert_eq!((pair.expected, pair.replacement), (5, 4));
    let c = InvoiceQuantityChange { row: 0, expected: 2, replacement: 3 };
    let swapped = c_change(c);
    assert_eq!((swapped.row, swapped.expected, swapped.replacement), (0, 3, 2));
    let mut items = vec![Item { description: "a".repeat(80), quantity: 2, price: 99 }];
    let mut control = items.clone();
    for (row, expected, replacement) in [(-1,2,3), (1,2,3), (0,2,0), (0,1,3), (0,2,3), (0,2,4)] {
        let change = InvoiceQuantityChange { row, expected, replacement };
        let result = apply_quantity_change(&mut items, change);
        let item = &items[0];
        assert_eq!(edit_in_place(&mut control, change), result);
        assert_eq!((control[0].quantity, control[0].price, &control[0].description),
                   (item.quantity, item.price, &item.description));
        println!("invoice {} {} {} {}", result, item.quantity, item.price,
                 (item.description == "a".repeat(80)) as u8);
    }
    assert_eq!(edit_in_place(&mut Vec::new(), c), 0);
    println!("empty {}", apply_quantity_change(&mut Vec::new(), c));
    let note = make_note(c);
    let size = consume_note(note.clone());
    println!("note {} {}", size, note.reason.chars().next().unwrap());
    let previous_hook = panic::take_hook();
    panic::set_hook(Box::new(|_| {}));
    for fail in [false, true] {
        let result = guard_path(fail);
        let order = trace();
        assert_eq!((catch_guard(fail), trace()), (result, order));
        println!("guard {} {}", result, order);
    }
    panic::set_hook(previous_hook);
    for mode in 0..3 {
        let mut owner = (mode != 2).then(|| Rc::new(Guard(5)));
        if let Some(ref pin) = owner {
            assert_eq!(borrow_owner(pin), 5);
            assert_eq!(Rc::strong_count(pin), 1);
        }
        let result = owner_path(&mut owner, mode == 1);
        let order = trace();
        let mut atomic = (mode != 2).then(|| Arc::new(Guard(5)));
        assert_eq!(arc_path(&mut atomic, mode == 1), result);
        assert_eq!((trace(), atomic.is_some()), (order, owner.is_some()));
        println!("owner {} {} {}", result.unwrap_or_else(|code| -code), order, owner.is_some() as u8);
    }
    // Both calls resolve to the same provider, whose static storage outlives the read.
    println!("opaque {}", unsafe { opaque_path(sample_hidden()) });
}
