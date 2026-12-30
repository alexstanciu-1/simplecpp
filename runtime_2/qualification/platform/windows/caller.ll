; Independent caller. Windows passes the fifth argument on the stack.
; TARGET
declare i64 @probe(ptr, i64, double, i32, i64)
declare i32 @filesystem()
define i32 @main() {
  %value = alloca i64, align 8
  store i64 0, ptr %value, align 8
  %result = call i64 @probe(ptr %value, i64 4294967297, double 1.25, i32 -13, i64 8589934595)
  %out = load i64, ptr %value, align 8
  %a = icmp eq i64 %result, 4294967297
  %b = icmp eq i64 %out, 8589934595
  %ok = and i1 %a, %b
  br i1 %ok, label %test, label %bad
test:
  %status = call i32 @filesystem()
  ret i32 %status
bad:
  ret i32 1
}
