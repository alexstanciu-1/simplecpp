use std::{cell::Cell, rc::Rc, sync::Arc};

#[derive(Clone, Copy)]
#[repr(C)]
pub struct Pair { pub expected: i64, pub replacement: i64 }

#[derive(Clone, Copy)]
#[repr(C)]
pub struct InvoiceQuantityChange { pub row: i64, pub expected: i64, pub replacement: i64 }

#[derive(Clone)]
pub struct Item { pub description: String, pub quantity: i64, pub price: i64 }

#[derive(Clone)]
pub struct Note { pub change: InvoiceQuantityChange, pub reason: String }

#[cfg_attr(not(export_body), no_mangle)]
#[cfg_attr(export_body, inline)]
pub fn pair_step(p: Pair) -> Pair {
    Pair { expected: p.replacement, replacement: p.expected }
}

#[cfg_attr(not(export_body), no_mangle)]
#[cfg_attr(export_body, inline)]
pub fn change_step(c: InvoiceQuantityChange) -> InvoiceQuantityChange {
    InvoiceQuantityChange { expected: c.replacement, replacement: c.expected, ..c }
}

#[no_mangle]
pub extern "C" fn c_pair(p: Pair) -> Pair { pair_step(p) }

#[no_mangle]
pub extern "C" fn c_change(c: InvoiceQuantityChange) -> InvoiceQuantityChange { change_step(c) }

#[cfg_attr(not(export_body), no_mangle)]
#[cfg_attr(export_body, inline)]
pub fn checked_quantity(items: &mut [i64], c: InvoiceQuantityChange) -> i64 {
    if c.row < 0 || c.row as usize >= items.len() || c.replacement < 1 { return 0 }
    let row = &mut items[c.row as usize];
    if *row != c.expected { return 0 }
    *row = c.replacement;
    1
}

#[no_mangle]
pub fn apply_quantity_change(items: &mut Vec<Item>, c: InvoiceQuantityChange) -> i64 {
    if c.row < 0 || c.row as usize >= items.len() || c.replacement < 1 { return 0 }
    let mut item = items[c.row as usize].clone();
    if item.quantity != c.expected { return 0 }
    item.quantity = c.replacement;
    items[c.row as usize] = item;
    1
}

// Control for the application-specific operation when no row snapshot is required.
#[no_mangle]
pub fn edit_in_place(items: &mut Vec<Item>, c: InvoiceQuantityChange) -> i64 {
    if c.row < 0 || c.row as usize >= items.len() || c.replacement < 1 { return 0 }
    let item = &mut items[c.row as usize];
    if item.quantity != c.expected { return 0 }
    item.quantity = c.replacement;
    1
}

#[no_mangle]
pub fn make_note(change: InvoiceQuantityChange) -> Note {
    Note { change, reason: "x".repeat(80) }
}

#[no_mangle]
pub fn consume_note(mut n: Note) -> i64 {
    n.reason.replace_range(..1, "z");
    n.change.expected + n.reason.len() as i64
}

thread_local! { static TRACE: Cell<i64> = const { Cell::new(0) }; }

pub fn trace() -> i64 { TRACE.with(|t| t.replace(0)) }

pub struct Guard(pub i64);
impl Drop for Guard {
    fn drop(&mut self) { TRACE.with(|t| t.set(t.get() * 10 + self.0)); }
}

#[no_mangle]
pub fn consume_guard(g: Guard, fail: bool) -> Result<i64, i64> {
    let _local = Guard(2);
    if fail { Err(7) } else { Ok(g.0) }
}

#[no_mangle]
pub fn unwind_guard(g: Guard, fail: bool) -> i64 {
    let _local = Guard(2);
    if fail { std::panic::panic_any(7i64) }
    g.0
}

#[no_mangle]
pub fn replace_owner(owner: &mut Option<Rc<Guard>>, fail: bool) -> Result<i64, i64> {
    drop(owner.take());
    if fail { Err(9) } else { Ok(4) }
}

#[no_mangle]
pub fn checked_owner(owner: Option<Rc<Guard>>, extra: i64) -> Result<i64, i64> {
    Ok(owner.ok_or(8)?.0 + extra)
}

#[no_mangle]
pub fn borrow_owner(owner: &Rc<Guard>) -> i64 { owner.0 }

#[no_mangle]
pub fn arc_path(owner: &mut Option<Arc<Guard>>, fail: bool) -> Result<i64, i64> {
    let saved = owner.clone();
    drop(owner.take());
    if fail { return Err(9) }
    Ok(saved.ok_or(8)?.0 + 4)
}
