%r_Counter = type { i64 }
@g_base = global i64 2
declare ptr @llvm.stacksave()
declare void @llvm.stackrestore(ptr)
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
define internal i64 @fn_nested(i64 %p0) {
  %s0 = alloca %r_Counter
  %s1 = alloca i64
  %s2 = alloca i64
  %s3 = alloca i64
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
  %stack.1 = call ptr @llvm.stacksave()
  %v1 = load i64, ptr %s2
  %v2.data = alloca i64, i64 2
  %v2.0 = getelementptr i64, ptr %v2.data, i64 0
  store i64 %v1, ptr %v2.0
  %v2.1 = getelementptr i64, ptr %v2.data, i64 1
  store i64 1, ptr %v2.1
  %v2.base = insertvalue %pack poison, ptr %v2.data, 0
  %v2 = insertvalue %pack %v2.base, i64 2, 1
  store i64 0, ptr %s3
  br label %advance1.test
advance1.test:
  %advance1.i = load i64, ptr %s3
  %cond.2 = icmp slt i64 %advance1.i, 2
  br i1 %cond.2, label %advance1.body, label %advance1.end
advance1.body:
  %stack.3 = call ptr @llvm.stacksave()
  %v3 = load i64, ptr %s3
  %v4.data = alloca i64, i64 2
  %v4.0 = getelementptr i64, ptr %v4.data, i64 0
  store i64 %v3, ptr %v4.0
  %v4.1 = getelementptr i64, ptr %v4.data, i64 1
  store i64 2, ptr %v4.1
  %v4.base = insertvalue %pack poison, ptr %v4.data, 0
  %v4 = insertvalue %pack %v4.base, i64 2, 1
  %v5 = getelementptr %r_Counter, ptr %s0, i32 0, i32 0
  %v6 = getelementptr %r_Counter, ptr %s0, i32 0, i32 0
  %v7 = load i64, ptr %v6
  %access0.data = extractvalue %pack %v2, 0
  %access0.size = extractvalue %pack %v2, 1
  %access0.ptr = call ptr @scpp_scalar_element(ptr %access0.data, i64 %access0.size, i64 1)
  %v8 = load i64, ptr %access0.ptr
  %v9 = add nsw i64 %v7, %v8
  %access1.data = extractvalue %pack %v4, 0
  %access1.size = extractvalue %pack %v4, 1
  %access1.ptr = call ptr @scpp_scalar_element(ptr %access1.data, i64 %access1.size, i64 1)
  %v10 = load i64, ptr %access1.ptr
  %v11 = add nsw i64 %v9, %v10
  store i64 %v11, ptr %v5
  %v12 = load i64, ptr %s3
  %cond.4 = icmp eq i64 %v12, 1
  br i1 %cond.4, label %then2, label %join3
then2:
  call void @llvm.stackrestore(ptr %stack.1)
  br label %advance0
join3:
  call void @llvm.stackrestore(ptr %stack.3)
  br label %advance1
advance1:
  %advance1.old = load i64, ptr %s3
  %advance1.next = add nsw i64 %advance1.old, 1
  store i64 %advance1.next, ptr %s3
  br label %advance1.test
advance1.end:
  %v13 = getelementptr %r_Counter, ptr %s0, i32 0, i32 0
  %v14 = getelementptr %r_Counter, ptr %s0, i32 0, i32 0
  %v15 = load i64, ptr %v14
  %v16 = add nsw i64 %v15, 100
  store i64 %v16, ptr %v13
  call void @llvm.stackrestore(ptr %stack.1)
  br label %advance0
advance0:
  %advance0.old = load i64, ptr %s2
  %advance0.next = add nsw i64 %advance0.old, 1
  store i64 %advance0.next, ptr %s2
  br label %advance0.test
advance0.end:
  %v17 = getelementptr %r_Counter, ptr %s0, i32 0, i32 0
  %v18 = load i64, ptr %v17
  ret i64 %v18
}
