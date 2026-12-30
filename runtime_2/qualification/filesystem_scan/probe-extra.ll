@depth = private global i64 0
@opens = private global i64 0
@closes = private global i64 0
@phase = private global i64 0
@failure.phase = private global i64 0
@next.calls = private global i64 0
@late = private constant [15 x i8] c"SCAN_FORCE_EIO\00"
declare ptr @opendir(ptr)
declare ptr @readdir(ptr)
declare i32 @closedir(ptr)
declare ptr @getenv(ptr)
declare ptr @__errno_location()

define void @witness_begin() {
  %before = load i64, ptr @depth
  %after = add i64 %before, 1
  store i64 %after, ptr @depth
  ret void
}

define void @witness_end() {
  %before = load i64, ptr @depth
  %after = sub i64 %before, 1
  store i64 %after, ptr @depth
  ret void
}

define ptr @probe_opendir(ptr %path) {
  %dir = call ptr @opendir(ptr %path)
  %ready = icmp ne ptr %dir, null
  %count = zext i1 %ready to i64
  store i64 %count, ptr @opens
  store i64 %count, ptr @phase
  ret ptr %dir
}

define ptr @probe_readdir(ptr %dir) {
  %prior = load i64, ptr @next.calls
  %nth = add i64 %prior, 1
  store i64 %nth, ptr @next.calls
  %late = icmp eq i64 %nth, 5
  %setting = call ptr @getenv(ptr @late)
  %enabled = icmp ne ptr %setting, null
  %deny = and i1 %late, %enabled
  br i1 %deny, label %error, label %read
read:
  %record = call ptr @readdir(ptr %dir)
  ret ptr %record
error:
  %errno = call ptr @__errno_location()
  store i32 5, ptr %errno, align 4
  ret ptr null
}

define i32 @probe_closedir(ptr %dir) {
  %prior = load i64, ptr @closes
  %after = add i64 %prior, 1
  store i64 %after, ptr @closes
  store i64 2, ptr @phase
  %result = call i32 @closedir(ptr %dir)
  ret i32 %result
}

@attempts.open = private global i64 0
@attempts.closed = private global i64 0
@provider.bytes = private global i64 0
@provider.peak = private global i64 0
@provider.blocks = private global [4096 x {ptr,i64}] zeroinitializer

declare void @llvm.trap()

; Unmeasured allocations still use the real pointer and are tracked by the general leak count.
define internal void @witness_acquire(ptr %pointer, i64 %bytes) {
entry:
  %depth = load i64, ptr @depth
  %inside = icmp ne i64 %depth, 0
  br i1 %inside, label %record.phase, label %done
record.phase:
  %phase = load i64, ptr @phase
  %is.open = icmp eq i64 %phase, 1
  %counter = select i1 %is.open, ptr @attempts.open, ptr @attempts.closed
  %previous = load i64, ptr %counter
  %next = add i64 %previous, 1
  store i64 %next, ptr %counter
  br label %search
search:
  %i = phi i64 [0, %record.phase], [%j, %occupied]
  %valid = icmp ult i64 %i, 4096
  br i1 %valid, label %check, label %full
check:
  %slot = getelementptr [4096 x {ptr,i64}], ptr @provider.blocks, i64 0, i64 %i
  %recorded = load ptr, ptr %slot
  %vacant = icmp eq ptr %recorded, null
  br i1 %vacant, label %record, label %occupied
occupied:
  %j = add i64 %i, 1
  br label %search
record:
  %width = getelementptr {ptr,i64}, ptr %slot, i32 0, i32 1
  store ptr %pointer, ptr %slot
  store i64 %bytes, ptr %width
  %prior = load i64, ptr @provider.bytes
  %total = add i64 %prior, %bytes
  store i64 %total, ptr @provider.bytes
  %peak = load i64, ptr @provider.peak
  %higher = icmp ugt i64 %total, %peak
  %maximum = select i1 %higher, i64 %total, i64 %peak
  store i64 %maximum, ptr @provider.peak
  br label %done
full:
  call void @llvm.trap()
  unreachable
done:
  ret void
}

define internal void @witness_release(ptr %pointer) {
entry:
  br label %search
search:
  %i = phi i64 [0, %entry], [%j, %different]
  %valid = icmp ult i64 %i, 4096
  br i1 %valid, label %check, label %done
check:
  %slot = getelementptr [4096 x {ptr,i64}], ptr @provider.blocks, i64 0, i64 %i
  %recorded = load ptr, ptr %slot
  %same = icmp eq ptr %recorded, %pointer
  br i1 %same, label %drop, label %different
different:
  %j = add i64 %i, 1
  br label %search
drop:
  %width = getelementptr {ptr,i64}, ptr %slot, i32 0, i32 1
  %bytes = load i64, ptr %width
  %prior = load i64, ptr @provider.bytes
  %total = sub i64 %prior, %bytes
  store i64 %total, ptr @provider.bytes
  store ptr null, ptr %slot
  br label %done
done:
  ret void
}
