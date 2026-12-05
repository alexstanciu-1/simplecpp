use provider::*;
use std::alloc::{GlobalAlloc, Layout, System};
use std::sync::atomic::{AtomicUsize, Ordering};

struct Counter;
static REQUESTS: AtomicUsize = AtomicUsize::new(0);

#[global_allocator]
static ALLOCATOR: Counter = Counter;

unsafe impl GlobalAlloc for Counter {
    unsafe fn alloc(&self, layout: Layout) -> *mut u8 {
        REQUESTS.fetch_add(1, Ordering::Relaxed);
        System.alloc(layout)
    }

    unsafe fn dealloc(&self, p: *mut u8, layout: Layout) {
        System.dealloc(p, layout)
    }
}

fn main() {
    for (name, update) in [("clone", apply_quantity_change as fn(&mut Vec<Item>, InvoiceQuantityChange) -> i64),
                           ("borrow", edit_in_place)] {
        let mut items = vec![Item { description: "a".repeat(80), quantity: 2, price: 99 }];
        for (case, row, expected) in [("invalid", -1, 2), ("stale", 0, 1), ("success", 0, 2)] {
            let change = InvoiceQuantityChange { row, expected, replacement: 3 };
            let before = REQUESTS.load(Ordering::Relaxed);
            let result = std::hint::black_box(update)(&mut items, change);
            let count = REQUESTS.load(Ordering::Relaxed) - before;
            assert_eq!(result, (case == "success") as i64);
            println!("{name} {case} {count}");
        }
    }
}
