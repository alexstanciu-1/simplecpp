target triple = "x86_64-pc-windows-msvc19.33.0"
@c = private constant [2 x i8] c"C\00"

declare ptr @_create_locale(i32, ptr)
declare void @_free_locale(ptr)
declare double @_strtod_l(ptr, ptr, ptr)

; The authored scanner owns syntax. Mirror the emitter's complete, finite token gate.
define i32 @convert(ptr %text, i64 %length, ptr %out) {
entry:
  %empty = icmp eq i64 %length, 0
  br i1 %empty, label %reject, label %create
create:
  %locale = call ptr @_create_locale(i32 4, ptr @c)
  %failed = icmp eq ptr %locale, null
  br i1 %failed, label %allocation, label %parse
allocation:
  ret i32 -1
parse:
  %end = alloca ptr, align 8
  %value = call double @_strtod_l(ptr %text, ptr %end, ptr %locale)
  call void @_free_locale(ptr %locale)
  %stop = load ptr, ptr %end, align 8
  %expected = getelementptr i8, ptr %text, i64 %length
  %complete = icmp eq ptr %stop, %expected
  %bits = bitcast double %value to i64
  %exponent = and i64 %bits, 9218868437227405312
  %finite = icmp ne i64 %exponent, 9218868437227405312
  %valid = and i1 %complete, %finite
  br i1 %valid, label %accept, label %reject
accept:
  store i64 %bits, ptr %out, align 8
  ret i32 1
reject:
  ret i32 0
}
