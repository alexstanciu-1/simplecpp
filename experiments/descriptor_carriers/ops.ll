target triple = "x86_64-pc-linux-gnu"
%D = type {i64,i64,ptr,ptr,ptr}
declare void @llvm.memcpy.p0.p0.i64(ptr,ptr,i64,i1 immarg)

define void @put(ptr %d, ptr %dst, ptr %state, i8 zeroext %tag, ptr %src) {
  %p = getelementptr %D, ptr %d, i64 0, i32 2
  %fn = load ptr, ptr %p
  %simple = icmp eq ptr %fn, null
  br i1 %simple, label %bytes, label %hook
bytes:
  %n = load i64, ptr %d
  call void @llvm.memcpy.p0.p0.i64(ptr %dst, ptr %src, i64 %n, i1 false)
  br label %commit
hook:
  call void %fn(ptr %dst, ptr %src)
  br label %commit
commit:
  store i8 %tag, ptr %state
  ret void
}

define void @transfer(ptr %d, ptr %dst, ptr %state, ptr %src, ptr %old) nounwind {
  %p = getelementptr %D, ptr %d, i64 0, i32 3
  %fn = load ptr, ptr %p
  %simple = icmp eq ptr %fn, null
  br i1 %simple, label %bytes, label %hook
bytes:
  %n = load i64, ptr %d
  call void @llvm.memcpy.p0.p0.i64(ptr %dst, ptr %src, i64 %n, i1 false)
  br label %commit
hook:
  call void %fn(ptr %dst, ptr %src)
  br label %commit
commit:
  %tag = load i8, ptr %old
  store i8 %tag, ptr %state
  store i8 0, ptr %old
  ret void
}

define void @clear(ptr %d, ptr %dst, ptr %state) nounwind {
  %tag = load i8, ptr %state
  %live = icmp ne i8 %tag, 0
  br i1 %live, label %check, label %done
check:
  store i8 0, ptr %state
  %p = getelementptr %D, ptr %d, i64 0, i32 4
  %fn = load ptr, ptr %p
  %has = icmp ne ptr %fn, null
  br i1 %has, label %hook, label %done
hook:
  call void %fn(ptr %dst)
  br label %done
done:
  ret void
}
