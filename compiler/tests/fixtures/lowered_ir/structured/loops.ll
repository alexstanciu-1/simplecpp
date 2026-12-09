%r_Counter = type { i64 }
@g_base = global i64 2
declare void @scpp_vec_init(ptr)
declare void @scpp_vec_drop(ptr) nounwind
declare void @scpp_vec_append(ptr, i64)
declare i64 @scpp_vec_at(ptr, i64)
declare i32 @__gxx_personality_v0(...)
%pack = type { ptr, i64 }
declare ptr @scpp_scalar_element(ptr, i64, i64)
declare void @llvm.memcpy.p0.p0.i64(ptr, ptr, i64, i1 immarg)
declare i64 @scpp_scalar_argc()
declare i32 @scpp_scalar_exit(i64)
define i32 @scpp_scalar_entry() {
  %v0 = call i64 @scpp_scalar_argc()
  %v1 = sub nsw i64 %v0, 1
  %v2 = call i64 @fn_total(i64 %v1)
  %v3 = call i64 @fn_nested(i64 %v1)
  %v4 = add nsw i64 %v2, %v3
  %exit = call i32 @scpp_scalar_exit(i64 %v4)
  ret i32 %exit
}
define internal i64 @fn_total(i64 %p0) {
  %s0 = alloca i64
  %s1 = alloca i64
  %s2 = alloca i64
  %v0 = load i64, ptr @g_base
  store i64 %p0, ptr %s0
  store i64 %v0, ptr %s1
  store i64 0, ptr %s2
  br label %advance0.test
advance0.test:
  %advance0.i = load i64, ptr %s2
  %advance0.limit = load i64, ptr %s0
  %cond.0 = icmp slt i64 %advance0.i, %advance0.limit
  br i1 %cond.0, label %advance0.body, label %advance0.end
advance0.body:
  %v1 = load i64, ptr %s1
  %v2 = load i64, ptr %s2
  %v3 = add nsw i64 %v1, %v2
  store i64 %v3, ptr %s1
  br label %advance0
advance0:
  %advance0.old = load i64, ptr %s2
  %advance0.next = add nsw i64 %advance0.old, 1
  store i64 %advance0.next, ptr %s2
  br label %advance0.test
advance0.end:
  %v4 = load i64, ptr %s1
  ret i64 %v4
}
define internal i64 @fn_nested(i64 %p0) personality ptr @__gxx_personality_v0 {
  %s0 = alloca %r_Counter
  %s1 = alloca i64
  %s2 = alloca i64
  %s3 = alloca [4 x i64], align 8
  %s4 = alloca i64
  %s5 = alloca [4 x i64], align 8
  %v0 = getelementptr %r_Counter, ptr %s0, i32 0, i32 0
  store i64 0, ptr %v0
  store i64 %p0, ptr %s1
  store i64 0, ptr %s2
  br label %advance0.test
advance0.test:
  %advance0.i = load i64, ptr %s2
  %advance0.limit = load i64, ptr %s1
  %cond.0 = icmp slt i64 %advance0.i, %advance0.limit
  br i1 %cond.0, label %advance0.body, label %advance0.end
advance0.body:
  call void @scpp_vec_init(ptr %s3)
  %v1 = load i64, ptr %s2
  invoke void @scpp_vec_append(ptr %s3, i64 %v1) to label %unwind.1.ok unwind label %unwind.1
unwind.1:
  %unwind.1.ex = landingpad { ptr, i32 } cleanup
  call void @scpp_vec_drop(ptr %s3)
  resume { ptr, i32 } %unwind.1.ex
unwind.1.ok:
  invoke void @scpp_vec_append(ptr %s3, i64 1) to label %unwind.2.ok unwind label %unwind.2
unwind.2:
  %unwind.2.ex = landingpad { ptr, i32 } cleanup
  call void @scpp_vec_drop(ptr %s3)
  resume { ptr, i32 } %unwind.2.ex
unwind.2.ok:
  store i64 0, ptr %s4
  br label %advance1.test
advance1.test:
  %advance1.i = load i64, ptr %s4
  %cond.3 = icmp slt i64 %advance1.i, 2
  br i1 %cond.3, label %advance1.body, label %advance1.end
advance1.body:
  call void @scpp_vec_init(ptr %s5)
  %v2 = load i64, ptr %s4
  invoke void @scpp_vec_append(ptr %s5, i64 %v2) to label %unwind.4.ok unwind label %unwind.4
unwind.4:
  %unwind.4.ex = landingpad { ptr, i32 } cleanup
  call void @scpp_vec_drop(ptr %s5)
  call void @scpp_vec_drop(ptr %s3)
  resume { ptr, i32 } %unwind.4.ex
unwind.4.ok:
  invoke void @scpp_vec_append(ptr %s5, i64 2) to label %unwind.5.ok unwind label %unwind.5
unwind.5:
  %unwind.5.ex = landingpad { ptr, i32 } cleanup
  call void @scpp_vec_drop(ptr %s5)
  call void @scpp_vec_drop(ptr %s3)
  resume { ptr, i32 } %unwind.5.ex
unwind.5.ok:
  %v3 = getelementptr %r_Counter, ptr %s0, i32 0, i32 0
  %v4 = getelementptr %r_Counter, ptr %s0, i32 0, i32 0
  %v5 = load i64, ptr %v4
  %v6 = invoke i64 @scpp_vec_at(ptr %s3, i64 1) to label %unwind.6.ok unwind label %unwind.6
unwind.6:
  %unwind.6.ex = landingpad { ptr, i32 } cleanup
  call void @scpp_vec_drop(ptr %s5)
  call void @scpp_vec_drop(ptr %s3)
  resume { ptr, i32 } %unwind.6.ex
unwind.6.ok:
  %v7 = add nsw i64 %v5, %v6
  %v8 = invoke i64 @scpp_vec_at(ptr %s5, i64 1) to label %unwind.7.ok unwind label %unwind.7
unwind.7:
  %unwind.7.ex = landingpad { ptr, i32 } cleanup
  call void @scpp_vec_drop(ptr %s5)
  call void @scpp_vec_drop(ptr %s3)
  resume { ptr, i32 } %unwind.7.ex
unwind.7.ok:
  %v9 = add nsw i64 %v7, %v8
  store i64 %v9, ptr %v3
  %v10 = load i64, ptr %s4
  %cond.8 = icmp eq i64 %v10, 1
  br i1 %cond.8, label %then2, label %join3
then2:
  call void @scpp_vec_drop(ptr %s5)
  call void @scpp_vec_drop(ptr %s3)
  br label %advance0
join3:
  call void @scpp_vec_drop(ptr %s5)
  br label %advance1
advance1:
  %advance1.old = load i64, ptr %s4
  %advance1.next = add nsw i64 %advance1.old, 1
  store i64 %advance1.next, ptr %s4
  br label %advance1.test
advance1.end:
  %v11 = getelementptr %r_Counter, ptr %s0, i32 0, i32 0
  %v12 = getelementptr %r_Counter, ptr %s0, i32 0, i32 0
  %v13 = load i64, ptr %v12
  %v14 = add nsw i64 %v13, 100
  store i64 %v14, ptr %v11
  call void @scpp_vec_drop(ptr %s3)
  br label %advance0
advance0:
  %advance0.old = load i64, ptr %s2
  %advance0.next = add nsw i64 %advance0.old, 1
  store i64 %advance0.next, ptr %s2
  br label %advance0.test
advance0.end:
  %v15 = getelementptr %r_Counter, ptr %s0, i32 0, i32 0
  %v16 = load i64, ptr %v15
  ret i64 %v16
}
