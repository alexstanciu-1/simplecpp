use provider::{Guard, replace_owner};
use std::rc::Rc;

pub fn invalid(owner: &mut Option<Rc<Guard>>) -> i64 {
    let selected = owner.as_ref().unwrap();
    let extra = replace_owner(owner, false).unwrap();
    selected.0 + extra
}
