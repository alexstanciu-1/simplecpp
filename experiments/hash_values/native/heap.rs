use std::alloc::{GlobalAlloc, Layout, System};
use std::collections::HashMap;
use std::sync::atomic::{AtomicBool,AtomicUsize,Ordering::Relaxed};

extern "C" { fn malloc_usable_size(ptr:*mut u8)->usize; }
struct Meter;
static ACTIVE:AtomicBool=AtomicBool::new(false);
static LIVE:AtomicUsize=AtomicUsize::new(0);
static PEAK:AtomicUsize=AtomicUsize::new(0);
static CALLS:AtomicUsize=AtomicUsize::new(0);
static TOTAL:AtomicUsize=AtomicUsize::new(0);
unsafe impl GlobalAlloc for Meter {
    unsafe fn alloc(&self,layout:Layout)->*mut u8 {
        let p=System.alloc(layout);
        if ACTIVE.load(Relaxed) && !p.is_null() {
            let bytes=malloc_usable_size(p);
            let live=LIVE.fetch_add(bytes,Relaxed)+bytes;
            PEAK.fetch_max(live,Relaxed);
            TOTAL.fetch_add(bytes,Relaxed);
            CALLS.fetch_add(1,Relaxed);
        }
        p
    }
    unsafe fn dealloc(&self,p:*mut u8,layout:Layout){
        if ACTIVE.load(Relaxed) {LIVE.fetch_sub(malloc_usable_size(p),Relaxed);}
        System.dealloc(p,layout);
    }
}
#[global_allocator]
static HEAP:Meter=Meter;
const WIDTH:usize=include!("width.rs");
fn main(){
    let keys:Vec<String>=(0..1024).map(|i|format!("field_{i}")).collect();
    let values:Vec<[i64;WIDTH]>=(0..1024).map(|i|std::array::from_fn(|j|(i+j) as i64)).collect();
    let reserved=std::env::args().nth(1).as_deref()==Some("reserved");
    ACTIVE.store(true,Relaxed);
    let mut table=HashMap::new();
    if reserved {table.reserve(1024);}
    for i in 0..1024 {table.insert(keys[i].clone(),values[i]);}
    for i in 0..1024 {assert_eq!(table[&keys[i]],values[i]);}
    let retained=LIVE.load(Relaxed);
    drop(table);
    ACTIVE.store(false,Relaxed);
    assert_eq!(LIVE.load(Relaxed),0);
    println!("{} {} {} {}",retained,PEAK.load(Relaxed),TOTAL.load(Relaxed),CALLS.load(Relaxed));
}
