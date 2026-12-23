declare void @llvm.memcpy.p0.p0.i64(ptr, ptr, i64, i1 immarg)
define internal void @study.append(ptr %layout, ptr %buf, ptr %src) alwaysinline {
  %live = getelementptr {ptr,i32,i32}, ptr %buf, i32 0, i32 1
  %cap = getelementptr {ptr,i32,i32}, ptr %buf, i32 0, i32 2
  %n = load i32, ptr %live
  %limit = load i32, ptr %cap
  %ok = icmp ult i32 %n, %limit
  br i1 %ok, label %fresh, label %fail
fail:
  call void @scpp_buffer_failure(i32 0)
  unreachable
fresh:
  %width = load i64, ptr %layout
  %slot = getelementptr {i64,i64,ptr}, ptr %layout, i32 0, i32 2
  %copy = load ptr, ptr %slot
  %data = load ptr, ptr %buf
  %i = zext i32 %n to i64
  %offset = mul i64 %i, %width
  %dest = getelementptr i8, ptr %data, i64 %offset
  %raw = icmp eq ptr %copy, null
  br i1 %raw, label %plain, label %managed
plain:
  %fixed = icmp eq i64 %width, 8
  br i1 %fixed, label %word, label %bytes
word:
  %value = load i64, ptr %src, align 1
  store i64 %value, ptr %dest, align 1
  br label %publish
bytes:
  call void @llvm.memcpy.p0.p0.i64(ptr %dest, ptr %src, i64 %width, i1 false)
  br label %publish
managed:
  call void %copy(ptr %layout, ptr %dest, ptr %src, i64 1)
  br label %publish
publish:
  %prior = load i32, ptr %live
  %next = add i32 %prior, 1
  store i32 %next, ptr %live
  ret void
}
