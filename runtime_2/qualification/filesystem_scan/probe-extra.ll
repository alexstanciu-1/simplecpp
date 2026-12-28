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
