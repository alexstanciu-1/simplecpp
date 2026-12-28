declare ptr @llvm.coro.promise(ptr, i32, i1)
declare void @llvm.coro.resume(ptr)
declare void @llvm.coro.destroy(ptr)

define hidden ptr @scpp_r2_word_promise(ptr %frame) {
  %promise = call ptr @llvm.coro.promise(ptr %frame, i32 8, i1 false)
  ret ptr %promise
}
define hidden void @scpp_r2_word_resume(ptr %frame) {
  call void @llvm.coro.resume(ptr %frame)
  ret void
}
define hidden void @scpp_r2_word_destroy(ptr %frame) {
  call void @llvm.coro.destroy(ptr %frame)
  ret void
}
