; Frame operations dispatch through the entries installed by the direct producer.
%task.header = type { i64, i64, i64, i64, ptr, ptr, i32, i32 }

define hidden ptr @scpp_r2_word_promise(ptr %frame) {
  ret ptr %frame
}

define hidden void @scpp_r2_word_resume(ptr %frame) {
  %entry = getelementptr %task.header, ptr %frame, i32 0, i32 4
  %resume = load ptr, ptr %entry
  call void %resume(ptr %frame)
  ret void
}

define hidden void @scpp_r2_word_destroy(ptr %frame) {
  %entry = getelementptr %task.header, ptr %frame, i32 0, i32 5
  %destroy = load ptr, ptr %entry
  call void %destroy(ptr %frame)
  ret void
}
