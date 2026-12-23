define internal void @study.drop(ptr %slot) alwaysinline nounwind {
  %flag = getelementptr ptr, ptr %slot, i64 1
  %live = load i1, ptr %flag
  br i1 %live, label %release, label %exit
release:
  call void @scpp_pending_drop(ptr %slot) nounwind
  store i1 false, ptr %flag
  br label %exit
exit:
  ret void
}
define internal void @study.capture(ptr %slot, ptr %object) alwaysinline nounwind {
  %flag = getelementptr ptr, ptr %slot, i64 1
  %live = load i1, ptr %flag
  br i1 %live, label %capture, label %init
init:
  call void @scpp_pending_init(ptr %slot) nounwind
  store i1 true, ptr %flag
  br label %capture
capture:
  call void @scpp_pending_capture(ptr %slot, ptr %object) nounwind
  ret void
}
