; A cleanup edge in a shared body. The caller supplies an empty, initialized slot.
declare i32 @__gxx_personality_v0(...)
declare void @append(ptr, ptr, ptr)
declare void @release(ptr, ptr) nounwind

define void @pair_or_clear(ptr %descriptor, ptr %slot, ptr %x, ptr %y) personality ptr @__gxx_personality_v0 {
entry:
  invoke void @append(ptr %descriptor, ptr %slot, ptr %x) to label %second unwind label %cleanup
second:
  invoke void @append(ptr %descriptor, ptr %slot, ptr %y) to label %success unwind label %cleanup
success:
  ret void
cleanup:
  %failure = landingpad {ptr, i32} cleanup
  call void @release(ptr %descriptor, ptr %slot)
  resume {ptr, i32} %failure
}
