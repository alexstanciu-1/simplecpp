@literal.0 = private unnamed_addr constant [2 x i8] c"O\00"
@literal.1 = private unnamed_addr constant [2 x i8] c"I\00"
@literal.2 = private unnamed_addr constant [2 x i8] c"L\00"
@literal.3 = private unnamed_addr constant [2 x i8] c"C\00"
@literal.4 = private unnamed_addr constant [15 x i8] c"callee failure\00"
@literal.5 = private unnamed_addr constant [58 x i8] c"compiler/tests/fixtures/lowered_ir/structured/cleanup.phs\00"
@literal.6 = private unnamed_addr constant [12 x i8] c"before last\00"
@literal.7 = private unnamed_addr constant [58 x i8] c"compiler/tests/fixtures/lowered_ir/structured/cleanup.phs\00"
@literal.8 = private unnamed_addr constant [4 x i8] c"A\00B\00"
@literal.9 = private unnamed_addr constant [4 x i8] c"A\00B\00"
@literal.10 = private unnamed_addr constant [4 x i8] c"A\00B\00"
@literal.11 = private unnamed_addr constant [14 x i8] c"inner failure\00"
@literal.12 = private unnamed_addr constant [58 x i8] c"compiler/tests/fixtures/lowered_ir/structured/cleanup.phs\00"
declare void @scpp_cleanup_echo(ptr, i64) nounwind
declare i64 @scpp_string_size(ptr) nounwind
declare i64 @scpp_string_compare(ptr, ptr) nounwind
declare void @scpp_string_format_int64(ptr, i64)
declare void @scpp_string_format_uint8(ptr, i64)
declare void @scpp_string_format_bool(ptr, i64)
declare void @scpp_string_copy(ptr, ptr)
declare void @scpp_string_move(ptr, ptr) nounwind
declare void @scpp_string_replace(ptr, ptr)
declare void @scpp_string_append(ptr, ptr)
declare void @scpp_string_bytes(ptr, ptr, i64)
declare void @scpp_string_echo(ptr)
declare void @scpp_output_bytes(ptr, i64)
declare void @scpp_string_drop(ptr) nounwind
declare void @scpp_runtime_function_call_string_string_int_736370703a3a7068703a3a7374725f726570656174(ptr, ptr, i64)
declare void @scpp_cleanup_throw(ptr, i64, i64, ptr) noreturn
declare i32 @__gxx_personality_v0(...)
declare i64 @scpp_scalar_argc()
declare i32 @scpp_scalar_exit(i64)
define i32 @scpp_scalar_entry() {
  %v0 = call i64 @scpp_scalar_argc()
  %v1 = sub nsw i64 %v0, 2
  %v2 = call i64 @fn_exercise(i64 %v1)
  %exit = call i32 @scpp_scalar_exit(i64 %v2)
  ret i32 %exit
}
define internal void @drop_r_Outer() nounwind {
  call void @scpp_cleanup_echo(ptr @literal.0, i64 1)
  ret void
}
define internal void @drop_r_Inner() nounwind {
  call void @scpp_cleanup_echo(ptr @literal.1, i64 1)
  ret void
}
define internal void @drop_r_Last() nounwind {
  call void @scpp_cleanup_echo(ptr @literal.2, i64 1)
  ret void
}
define internal void @drop_r_Callee() nounwind {
  call void @scpp_cleanup_echo(ptr @literal.3, i64 1)
  ret void
}
define internal void @fn_fail_inside() personality ptr @__gxx_personality_v0 {
  invoke void @scpp_cleanup_throw(ptr @literal.4, i64 14, i64 9, ptr @literal.5) to label %unwind.0.ok unwind label %unwind.0
unwind.0:
  %unwind.0.ex = landingpad { ptr, i32 } cleanup
  call void @drop_r_Callee()
  resume { ptr, i32 } %unwind.0.ex
unwind.0.ok:
  unreachable
}
define internal i64 @fn_fail_predicate() {
  call void @fn_fail_inside()
  ret i64 0
}
define internal i64 @fn_exercise(i64 %p0) personality ptr @__gxx_personality_v0 {
  %s0 = alloca i64
  %s1 = alloca i64
  %s2 = alloca i64
  %s3 = alloca [3 x i64], align 8
  %s4 = alloca [3 x i64], align 8
  %s5 = alloca i64
  %s6 = alloca [3 x i64], align 8
  %s7 = alloca [3 x i64], align 8
  store i64 %p0, ptr %s0
  store i64 0, ptr %s1
  br label %advance0.test
advance0.test:
  %advance0.i = load i64, ptr %s1
  %cond.0 = icmp slt i64 %advance0.i, 2
  br i1 %cond.0, label %advance0.body, label %advance0.end
advance0.body:
  store i64 0, ptr %s2
  br label %advance1.test
advance1.test:
  %advance1.i = load i64, ptr %s2
  %cond.1 = icmp slt i64 %advance1.i, 2
  br i1 %cond.1, label %advance1.body, label %advance1.end
advance1.body:
  %v0 = load i64, ptr %s0
  %cond.2 = icmp eq i64 %v0, 2
  br i1 %cond.2, label %then2, label %join3
then2:
  invoke void @scpp_cleanup_throw(ptr @literal.6, i64 11, i64 18, ptr @literal.7) to label %unwind.3.ok unwind label %unwind.3
unwind.3:
  %unwind.3.ex = landingpad { ptr, i32 } cleanup
  call void @drop_r_Inner()
  call void @drop_r_Outer()
  resume { ptr, i32 } %unwind.3.ex
unwind.3.ok:
  unreachable
join3:
  %v1 = load i64, ptr %s0
  %cond.4 = icmp eq i64 %v1, 3
  br i1 %cond.4, label %then4, label %join5
then4:
  invoke void @fn_fail_inside() to label %unwind.5.ok unwind label %unwind.5
unwind.5:
  %unwind.5.ex = landingpad { ptr, i32 } cleanup
  call void @drop_r_Last()
  call void @drop_r_Inner()
  call void @drop_r_Outer()
  resume { ptr, i32 } %unwind.5.ex
unwind.5.ok:
  br label %join5
join5:
  %v2 = load i64, ptr %s0
  %cond.6 = icmp eq i64 %v2, 5
  br i1 %cond.6, label %then6, label %join7
then6:
  invoke void @scpp_output_bytes(ptr @literal.8, i64 3) to label %unwind.7.ok unwind label %unwind.5
unwind.7.ok:
  call void @drop_r_Last()
  call void @drop_r_Inner()
  call void @drop_r_Outer()
  ret i64 74
join7:
  %v3 = load i64, ptr %s0
  %cond.9 = icmp eq i64 %v3, 6
  br i1 %cond.9, label %then8, label %join9
then8:
  invoke void @scpp_string_bytes(ptr %s4, ptr @literal.9, i64 3) to label %unwind.10.ok unwind label %unwind.5
unwind.10.ok:
  invoke void @scpp_runtime_function_call_string_string_int_736370703a3a7068703a3a7374725f726570656174(ptr %s3, ptr %s4, i64 64) to label %unwind.11.ok unwind label %unwind.11
unwind.11:
  %unwind.11.ex = landingpad { ptr, i32 } cleanup
  call void @scpp_string_drop(ptr %s4)
  call void @drop_r_Last()
  call void @drop_r_Inner()
  call void @drop_r_Outer()
  resume { ptr, i32 } %unwind.11.ex
unwind.11.ok:
  invoke void @scpp_string_echo(ptr %s3) to label %unwind.12.ok unwind label %unwind.12
unwind.12:
  %unwind.12.ex = landingpad { ptr, i32 } cleanup
  call void @scpp_string_drop(ptr %s3)
  call void @scpp_string_drop(ptr %s4)
  call void @drop_r_Last()
  call void @drop_r_Inner()
  call void @drop_r_Outer()
  resume { ptr, i32 } %unwind.12.ex
unwind.12.ok:
  call void @scpp_string_drop(ptr %s3)
  call void @scpp_string_drop(ptr %s4)
  call void @drop_r_Last()
  call void @drop_r_Inner()
  call void @drop_r_Outer()
  ret i64 75
join9:
  %v4 = load i64, ptr %s0
  %cond.14 = icmp eq i64 %v4, 7
  br i1 %cond.14, label %then10, label %join11
then10:
  %v5 = load i64, ptr %s0
  %v6 = sub nsw i64 6, %v5
  store i64 %v6, ptr %s5
  invoke void @scpp_string_bytes(ptr %s7, ptr @literal.10, i64 3) to label %unwind.15.ok unwind label %unwind.5
unwind.15.ok:
  %v7 = load i64, ptr %s5
  invoke void @scpp_runtime_function_call_string_string_int_736370703a3a7068703a3a7374725f726570656174(ptr %s6, ptr %s7, i64 %v7) to label %unwind.16.ok unwind label %unwind.16
unwind.16:
  %unwind.16.ex = landingpad { ptr, i32 } cleanup
  call void @scpp_string_drop(ptr %s7)
  call void @drop_r_Last()
  call void @drop_r_Inner()
  call void @drop_r_Outer()
  resume { ptr, i32 } %unwind.16.ex
unwind.16.ok:
  invoke void @scpp_string_echo(ptr %s6) to label %unwind.17.ok unwind label %unwind.17
unwind.17:
  %unwind.17.ex = landingpad { ptr, i32 } cleanup
  call void @scpp_string_drop(ptr %s6)
  call void @scpp_string_drop(ptr %s7)
  call void @drop_r_Last()
  call void @drop_r_Inner()
  call void @drop_r_Outer()
  resume { ptr, i32 } %unwind.17.ex
unwind.17.ok:
  call void @scpp_string_drop(ptr %s6)
  call void @scpp_string_drop(ptr %s7)
  call void @drop_r_Last()
  call void @drop_r_Inner()
  call void @drop_r_Outer()
  ret i64 76
join11:
  %v8 = load i64, ptr %s0
  %cond.19 = icmp eq i64 %v8, 8
  br i1 %cond.19, label %rhs14, label %join13
rhs14:
  %v9 = invoke i64 @fn_fail_predicate() to label %unwind.20.ok unwind label %unwind.5
unwind.20.ok:
  %cond.21 = icmp sgt i64 %v9, 0
  br i1 %cond.21, label %then12, label %join13
then12:
  call void @drop_r_Last()
  call void @drop_r_Inner()
  call void @drop_r_Outer()
  ret i64 80
join13:
  %v10 = load i64, ptr %s0
  %cond.23 = icmp eq i64 %v10, 4
  br i1 %cond.23, label %then15, label %join16
then15:
  call void @drop_r_Last()
  call void @drop_r_Inner()
  call void @drop_r_Outer()
  ret i64 73
join16:
  %v11 = load i64, ptr %s2
  %cond.25 = icmp eq i64 %v11, 1
  br i1 %cond.25, label %then17, label %join18
then17:
  %v12 = load i64, ptr %s1
  %v13 = load i64, ptr %s0
  %cond.26 = icmp eq i64 %v12, %v13
  br i1 %cond.26, label %then19, label %join20
then19:
  invoke void @scpp_cleanup_throw(ptr @literal.11, i64 13, i64 27, ptr @literal.12) to label %unwind.27.ok unwind label %unwind.5
unwind.27.ok:
  unreachable
join20:
  call void @drop_r_Last()
  call void @drop_r_Inner()
  call void @drop_r_Outer()
  br label %advance0
join18:
  call void @drop_r_Last()
  call void @drop_r_Inner()
  br label %advance1
advance1:
  %advance1.old = load i64, ptr %s2
  %advance1.next = add nsw i64 %advance1.old, 1
  store i64 %advance1.next, ptr %s2
  br label %advance1.test
advance1.end:
  call void @drop_r_Outer()
  ret i64 99
advance0:
  %advance0.old = load i64, ptr %s1
  %advance0.next = add nsw i64 %advance0.old, 1
  store i64 %advance0.next, ptr %s1
  br label %advance0.test
advance0.end:
  ret i64 17
}
