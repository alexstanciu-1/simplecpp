use std::{collections::HashMap, time::Instant};
const WIDTH: usize = include!("width.rs");
fn main() {
    let n: usize=1024;
    let reps=256;
    let keys: Vec<String>=(0..n).map(|i|format!("field_{i}")).collect();
    let values: Vec<[i64;WIDTH]>=(0..n).map(|i|std::array::from_fn(|j|(i+j) as i64)).collect();
    let mut sums=[0u128;3];
    let mut checksum=0i64;
    for pass in 0..reps {
        let mut table=HashMap::new();
        let start=Instant::now();
        for i in 0..n {table.insert(keys[i].clone(),values[i]);}
        let built=Instant::now();
        for i in 0..n {checksum+=table[&keys[(i*73+pass)&1023]][0];}
        let read=Instant::now();
        for i in 0..n {
            table.insert(keys[(i*73+pass)&1023].clone(),values[(i+1)&1023]);
        }
        let replaced=Instant::now();
        for i in 0..n {assert_eq!(table[&keys[(i*73+pass)&1023]][0],((i+1)&1023) as i64);}
        sums[0]+=(built-start).as_nanos();
        sums[1]+=(read-built).as_nanos();
        sums[2]+=(replaced-read).as_nanos();
    }
    assert_eq!(checksum,(reps*n*(n-1)/2) as i64);
    for t in sums {print!("{:.4} ", t as f64/(n*reps) as f64);}
}
