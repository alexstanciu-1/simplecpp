define internal void @study.truncate(ptr %l, ptr %b, i64 %count) alwaysinline {
  %slot = getelementptr {ptr,i32,i32}, ptr %b, i32 0, i32 1
  %n = load i32, ptr %slot
  %n64 = zext i32 %n to i64
  %same = icmp eq i64 %count, %n64
  br i1 %same, label %exit, label %slow
slow:
  call void @scpp_buffer_truncate(ptr %l, ptr %b, i64 %count)
  br label %exit
exit:
  ret void
}
