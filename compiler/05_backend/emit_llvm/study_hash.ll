declare i64 @g_key_hash_word(ptr) nounwind
define internal i64 @study.hash(ptr %fn, ptr %key) alwaysinline nounwind {
  %word = icmp eq ptr %fn, @g_key_hash_word
  br i1 %word, label %mix, label %callback
callback:
  %r = call i64 %fn(ptr %key) nounwind
  ret i64 %r
mix:
  %x = load i64, ptr %key, align 1
  %s0 = lshr i64 %x, 16
  %a = xor i64 %x, %s0
  %b = mul i64 %a, 2246822507
  %s1 = lshr i64 %b, 13
  %c = xor i64 %b, %s1
  %d = mul i64 %c, 3266489909
  %s2 = lshr i64 %d, 16
  %e = xor i64 %d, %s2
  %result = and i64 %e, 9223372036854775807
  ret i64 %result
}
