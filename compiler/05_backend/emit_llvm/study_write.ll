define internal void @study.write(ptr %layout, ptr %buf, i64 %i, ptr %src, ptr %delivery) alwaysinline {
  %live = getelementptr {ptr,i32,i32}, ptr %buf, i32 0, i32 1
  %count = load i32, ptr %live
  %limit = zext i32 %count to i64
  %inside = icmp ult i64 %i, %limit
  br i1 %inside, label %classify, label %fail
fail:
  call void @scpp_buffer_failure(i32 1)
  unreachable
classify:
  %width = load i64, ptr %layout
  %slot = getelementptr {i64,i64,ptr}, ptr %layout, i32 0, i32 2
  %copy = load ptr, ptr %slot
  %raw = icmp eq ptr %copy, null
  %word = icmp eq i64 %width, 8
  %simple = and i1 %raw, %word
  %borrowed = icmp ne ptr %delivery, %layout
  %direct = and i1 %simple, %borrowed
  br i1 %direct, label %plain, label %managed
plain:
  %data = load ptr, ptr %buf
  %offset = shl i64 %i, 3
  %dest = getelementptr i8, ptr %data, i64 %offset
  %value = load i64, ptr %src, align 1
  store i64 %value, ptr %dest, align 1
  ret void
managed:
  call void @scpp_buffer_write_deliver(ptr %layout, ptr %buf, i64 %i, ptr %src, ptr %delivery)
  ret void
}
