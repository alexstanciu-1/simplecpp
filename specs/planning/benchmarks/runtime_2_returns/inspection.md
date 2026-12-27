# Selected dev002 IR and object instructions

Doc Status: planning

LLVM 18.1.3. Extracts from opt -O2 and objdump -drw. Offsets refer to relocatable objects. See [method and results](README.md).

## split run_generic

### pair

```llvm
define i64 @run_generic(ptr %data, i64 %size, ptr %d0, ptr %d1) local_unnamed_addr {
entry:
  %out = alloca [3 x i64], align 8
  %o1 = getelementptr inbounds i64, ptr %out, i64 1
  %o2 = getelementptr inbounds i64, ptr %out, i64 2
  br label %body

body:                                             ; preds = %join, %entry
  %i = phi i64 [ 0, %entry ], [ %next, %join ]
  %sum = phi i64 [ 0, %entry ], [ %total, %join ]
  %j = and i64 %i, 4095
  %p = getelementptr i64, ptr %data, i64 %j
  %q = getelementptr i64, ptr %p, i64 1
  %r = getelementptr i64, ptr %p, i64 2
  %raw = call i64 @generic_leaf(ptr %d0, ptr %d1, ptr %p, ptr %q, ptr %r, ptr nonnull %out)
  %failed = icmp slt i64 %raw, 0
  br i1 %failed, label %join, label %success

success:                                          ; preds = %body
  %b = load i64, ptr %o1, align 8
  %c = load i64, ptr %o2, align 8
  %bc = add i64 %c, %b
  %a = load i64, ptr %out, align 8
  %abc = add i64 %bc, %a
  br label %join

join:                                             ; preds = %body, %success
  %answer = phi i64 [ %abc, %success ], [ 17, %body ]
  %total = add i64 %answer, %sum
  %next = add i64 %i, 1
  %done = icmp eq i64 %next, %size
  br i1 %done, label %end, label %body

end:                                              ; preds = %join
  ret i64 %total
}
```

```asm
 307:	74 33                	je     33c <run_generic+0x7c>
 309:	44 89 e8             	mov    %r13d,%eax
 30c:	25 ff 0f 00 00       	and    $0xfff,%eax
 311:	49 8d 14 c4          	lea    (%r12,%rax,8),%rdx
 315:	49 8d 0c c4          	lea    (%r12,%rax,8),%rcx
 319:	48 83 c1 08          	add    $0x8,%rcx
 31d:	4d 8d 44 c4 10       	lea    0x10(%r12,%rax,8),%r8
 322:	4c 89 f7             	mov    %r14,%rdi
 325:	48 89 de             	mov    %rbx,%rsi
 328:	49 89 e1             	mov    %rsp,%r9
 32b:	e8 00 00 00 00       	call   330 <run_generic+0x70>	32c: R_X86_64_PLT32	generic_leaf-0x4
 330:	48 85 c0             	test   %rax,%rax
 333:	79 bb                	jns    2f0 <run_generic+0x30>
 335:	b8 11 00 00 00       	mov    $0x11,%eax
 33a:	eb c2                	jmp    2fe <run_generic+0x3e>
```

### register

```llvm
define i64 @run_generic(ptr %data, i64 %size, ptr %d0, ptr %d1) local_unnamed_addr {
entry:
  %out = alloca [3 x i64], align 8
  %err = alloca swifterror ptr, align 8
  store ptr null, ptr %err, align 8
  %o1 = getelementptr inbounds i64, ptr %out, i64 1
  %o2 = getelementptr inbounds i64, ptr %out, i64 2
  br label %body

body:                                             ; preds = %join, %entry
  %i = phi i64 [ 0, %entry ], [ %next, %join ]
  %sum = phi i64 [ 0, %entry ], [ %total, %join ]
  %j = and i64 %i, 4095
  %p = getelementptr i64, ptr %data, i64 %j
  %q = getelementptr i64, ptr %p, i64 1
  %r = getelementptr i64, ptr %p, i64 2
  call void @generic_leaf(ptr %d0, ptr %d1, ptr %p, ptr %q, ptr %r, ptr nonnull %out, ptr nonnull swifterror %err)
  %e = load ptr, ptr %err, align 8
  %failed.not = icmp eq ptr %e, null
  br i1 %failed.not, label %success, label %failure

failure:                                          ; preds = %body
  store ptr null, ptr %err, align 8
  br label %join

success:                                          ; preds = %body
  %b = load i64, ptr %o1, align 8
  %c = load i64, ptr %o2, align 8
  %bc = add i64 %c, %b
  %a = load i64, ptr %out, align 8
  %abc = add i64 %bc, %a
  br label %join

join:                                             ; preds = %success, %failure
  %answer = phi i64 [ 17, %failure ], [ %abc, %success ]
  %total = add i64 %answer, %sum
  %next = add i64 %i, 1
  %done = icmp eq i64 %next, %size
  br i1 %done, label %end, label %body

end:                                              ; preds = %join
  ret i64 %total
}
```

```asm
 328:	74 3c                	je     366 <run_generic+0x86>
 32a:	89 d8                	mov    %ebx,%eax
 32c:	25 ff 0f 00 00       	and    $0xfff,%eax
 331:	48 8d 14 c5 00 00 00 00 	lea    0x0(,%rax,8),%rdx
 339:	4c 01 ea             	add    %r13,%rdx
 33c:	49 8d 4c c5 08       	lea    0x8(%r13,%rax,8),%rcx
 341:	4d 8d 44 c5 10       	lea    0x10(%r13,%rax,8),%r8
 346:	4c 89 f7             	mov    %r14,%rdi
 349:	48 8b 34 24          	mov    (%rsp),%rsi
 34d:	4c 8d 4c 24 08       	lea    0x8(%rsp),%r9
 352:	e8 00 00 00 00       	call   357 <run_generic+0x77>	353: R_X86_64_PLT32	generic_leaf-0x4
 357:	4d 85 e4             	test   %r12,%r12
 35a:	74 b4                	je     310 <run_generic+0x30>
 35c:	b8 11 00 00 00       	mov    $0x11,%eax
 361:	45 31 e4             	xor    %r12d,%r12d
```

### pointer

```llvm
define i64 @run_generic(ptr %data, i64 %size, ptr %d0, ptr %d1) local_unnamed_addr {
entry:
  %out = alloca [3 x i64], align 8
  %err = alloca ptr, align 8
  store ptr null, ptr %err, align 8
  %o1 = getelementptr inbounds i64, ptr %out, i64 1
  %o2 = getelementptr inbounds i64, ptr %out, i64 2
  br label %body

body:                                             ; preds = %join, %entry
  %i = phi i64 [ 0, %entry ], [ %next, %join ]
  %sum = phi i64 [ 0, %entry ], [ %total, %join ]
  %j = and i64 %i, 4095
  %p = getelementptr i64, ptr %data, i64 %j
  %q = getelementptr i64, ptr %p, i64 1
  %r = getelementptr i64, ptr %p, i64 2
  call void @generic_leaf(ptr %d0, ptr %d1, ptr %p, ptr %q, ptr %r, ptr nonnull %out, ptr nonnull %err)
  %e = load ptr, ptr %err, align 8
  %failed.not = icmp eq ptr %e, null
  br i1 %failed.not, label %success, label %failure

failure:                                          ; preds = %body
  store ptr null, ptr %err, align 8
  br label %join

success:                                          ; preds = %body
  %b = load i64, ptr %o1, align 8
  %c = load i64, ptr %o2, align 8
  %bc = add i64 %c, %b
  %a = load i64, ptr %out, align 8
  %abc = add i64 %bc, %a
  br label %join

join:                                             ; preds = %success, %failure
  %answer = phi i64 [ 17, %failure ], [ %abc, %success ]
  %total = add i64 %answer, %sum
  %next = add i64 %i, 1
  %done = icmp eq i64 %next, %size
  br i1 %done, label %end, label %body

end:                                              ; preds = %join
  ret i64 %total
}
```

```asm
 3ed:	25 ff 0f 00 00       	and    $0xfff,%eax
 3f2:	49 8d 14 c4          	lea    (%r12,%rax,8),%rdx
 3f6:	49 8d 0c c4          	lea    (%r12,%rax,8),%rcx
 3fa:	48 83 c1 08          	add    $0x8,%rcx
 3fe:	4d 8d 44 c4 10       	lea    0x10(%r12,%rax,8),%r8
 403:	48 8d 44 24 08       	lea    0x8(%rsp),%rax
 408:	48 89 04 24          	mov    %rax,(%rsp)
 40c:	4c 89 f7             	mov    %r14,%rdi
 40f:	48 89 de             	mov    %rbx,%rsi
 412:	4c 8d 4c 24 10       	lea    0x10(%rsp),%r9
 417:	e8 00 00 00 00       	call   41c <run_generic+0x7c>	418: R_X86_64_PLT32	generic_leaf-0x4
 41c:	48 83 7c 24 08 00    	cmpq   $0x0,0x8(%rsp)
 422:	74 ac                	je     3d0 <run_generic+0x30>
 424:	48 c7 44 24 08 00 00 00 00 	movq   $0x0,0x8(%rsp)
 42d:	b8 11 00 00 00       	mov    $0x11,%eax
```

## split deep_6

### pair

```llvm
define hidden { i64, i64 } @deep_6(i64 %x) local_unnamed_addr {
publish:
  %raw = tail call { i64, i64 } @deep_5(i64 %x)
  %v = extractvalue { i64, i64 } %raw, 0
  %state = extractvalue { i64, i64 } %raw, 1
  %failed = icmp slt i64 %state, 0
  %next = add i64 %v, 7
  %word = select i1 %failed, i64 %v, i64 %next
  %status = tail call i64 @llvm.smin.i64(i64 %state, i64 0)
  %v0 = insertvalue { i64, i64 } poison, i64 %word, 0
  %v1 = insertvalue { i64, i64 } %v0, i64 %status, 1
  ret { i64, i64 } %v1
}
```

```asm
180:	50                   	push   %rax
 181:	e8 00 00 00 00       	call   186 <deep_6+0x6>	182: R_X86_64_PLT32	deep_5-0x4
 186:	48 8d 48 07          	lea    0x7(%rax),%rcx
 18a:	31 f6                	xor    %esi,%esi
 18c:	48 85 d2             	test   %rdx,%rdx
 18f:	48 0f 49 c1          	cmovns %rcx,%rax
 193:	48 0f 49 d6          	cmovns %rsi,%rdx
 197:	59                   	pop    %rcx
 198:	c3                   	ret
```

### register

```llvm
define hidden i64 @deep_6(i64 %x, ptr swifterror %err) local_unnamed_addr {
common.ret:
  %raw = tail call i64 @deep_5(i64 %x, ptr swifterror %err)
  %e = load ptr, ptr %err, align 8
  %failed.not = icmp eq ptr %e, null
  %next = add i64 %raw, 7
  %common.ret.op = select i1 %failed.not, i64 %next, i64 %raw
  ret i64 %common.ret.op
}
```

```asm
170:	50                   	push   %rax
 171:	e8 00 00 00 00       	call   176 <deep_6+0x6>	172: R_X86_64_PLT32	deep_5-0x4
 176:	48 8d 48 07          	lea    0x7(%rax),%rcx
 17a:	4d 85 e4             	test   %r12,%r12
 17d:	48 0f 44 c1          	cmove  %rcx,%rax
 181:	59                   	pop    %rcx
 182:	c3                   	ret
```

### pointer

```llvm
define hidden i64 @deep_6(i64 %x, ptr %err) local_unnamed_addr {
common.ret:
  %raw = tail call i64 @deep_5(i64 %x, ptr %err)
  %e = load ptr, ptr %err, align 8
  %failed.not = icmp eq ptr %e, null
  %next = add i64 %raw, 7
  %common.ret.op = select i1 %failed.not, i64 %next, i64 %raw
  ret i64 %common.ret.op
}
```

```asm
190:	53                   	push   %rbx
 191:	48 89 f3             	mov    %rsi,%rbx
 194:	e8 00 00 00 00       	call   199 <deep_6+0x9>	195: R_X86_64_PLT32	deep_5-0x4
 199:	48 83 3b 00          	cmpq   $0x0,(%rbx)
 19d:	48 8d 48 07          	lea    0x7(%rax),%rcx
 1a1:	48 0f 44 c1          	cmove  %rcx,%rax
 1a5:	5b                   	pop    %rbx
 1a6:	c3                   	ret
```

## visible run_deep

### baseline_pair

```llvm
define i64 @run_deep(ptr nocapture readonly %data, i64 %size, ptr nocapture readnone %d0, ptr nocapture readnone %d1) local_unnamed_addr #1 {
entry:
  br label %body

body:                                             ; preds = %body, %entry
  %i = phi i64 [ 0, %entry ], [ %next, %body ]
  %sum = phi i64 [ 0, %entry ], [ %total, %body ]
  %j = and i64 %i, 4095
  %p = getelementptr i64, ptr %data, i64 %j
  %x = load i64, ptr %p, align 8
  %bit.i.i.i.i.i.i.i.i = and i64 %x, 1
  %bad.not.i.i.i.i.i.i.i.i = icmp eq i64 %bit.i.i.i.i.i.i.i.i, 0
  %y0.i.i.i.i.i.i.i.i = mul i64 %x, 3
  %v0.i.i.i.i.i.i.i.i = insertvalue { i64, i64 } poison, i64 %y0.i.i.i.i.i.i.i.i, 0
  %v1.i.i.i.i.i.i.i.i = insertvalue { i64, i64 } %v0.i.i.i.i.i.i.i.i, i64 0, 1
  %common.ret.op.i.i.i.i.i.i.i.i = select i1 %bad.not.i.i.i.i.i.i.i.i, { i64, i64 } %v1.i.i.i.i.i.i.i.i, { i64, i64 } { i64 0, i64 -9223372036854775807 }
  %v.i.i.i.i.i.i.i = extractvalue { i64, i64 } %common.ret.op.i.i.i.i.i.i.i.i, 0
  %state.i.i.i.i.i.i.i = extractvalue { i64, i64 } %common.ret.op.i.i.i.i.i.i.i.i, 1
  %failed.i.i.i.i.i.i.i = icmp slt i64 %state.i.i.i.i.i.i.i, 0
  %next.i.i.i.i.i.i.i = add i64 %v.i.i.i.i.i.i.i, 1
  %v0.i.i.i.i.i.i.i = insertvalue { i64, i64 } poison, i64 %next.i.i.i.i.i.i.i, 0
  %v1.i.i.i.i.i.i.i = insertvalue { i64, i64 } %v0.i.i.i.i.i.i.i, i64 0, 1
  %common.ret.op.i.i.i.i.i.i.i = select i1 %failed.i.i.i.i.i.i.i, { i64, i64 } %common.ret.op.i.i.i.i.i.i.i.i, { i64, i64 } %v1.i.i.i.i.i.i.i
  %v.i.i.i.i.i.i = extractvalue { i64, i64 } %common.ret.op.i.i.i.i.i.i.i, 0
  %state.i.i.i.i.i.i = extractvalue { i64, i64 } %common.ret.op.i.i.i.i.i.i.i, 1
  %failed.i.i.i.i.i.i = icmp slt i64 %state.i.i.i.i.i.i, 0
```

```asm
850:	53                   	push   %rbx
 851:	31 c9                	xor    %ecx,%ecx
 853:	48 ba 01 00 00 00 00 00 00 80 	movabs $0x8000000000000001,%rdx
 85d:	41 b8 11 00 00 00    	mov    $0x11,%r8d
 863:	45 31 c9             	xor    %r9d,%r9d
 866:	31 c0                	xor    %eax,%eax
 868:	0f 1f 84 00 00 00 00 00 	nopl   0x0(%rax,%rax,1)
 870:	45 89 ca             	mov    %r9d,%r10d
 873:	41 81 e2 ff 0f 00 00 	and    $0xfff,%r10d
 87a:	4e 8b 14 d7          	mov    (%rdi,%r10,8),%r10
 87e:	4f 8d 1c 52          	lea    (%r10,%r10,2),%r11
 882:	41 83 e2 01          	and    $0x1,%r10d
 886:	49 f7 da             	neg    %r10
 889:	4c 0f 42 d9          	cmovb  %rcx,%r11
 88d:	49 8d 5b 01          	lea    0x1(%r11),%rbx
 891:	49 85 d2             	test   %rdx,%r10
 894:	49 0f 48 db          	cmovs  %r11,%rbx
 898:	4c 8d 5b 02          	lea    0x2(%rbx),%r11
 89c:	49 85 d2             	test   %rdx,%r10
 89f:	4c 0f 48 db          	cmovs  %rbx,%r11
 8a3:	49 8d 5b 03          	lea    0x3(%r11),%rbx
 8a7:	49 85 d2             	test   %rdx,%r10
 8aa:	49 0f 48 db          	cmovs  %r11,%rbx
 8ae:	4c 8d 5b 04          	lea    0x4(%rbx),%r11
 8b2:	49 85 d2             	test   %rdx,%r10
 8b5:	4c 0f 48 db          	cmovs  %rbx,%r11
 8b9:	49 8d 5b 05          	lea    0x5(%r11),%rbx
 8bd:	49 85 d2             	test   %rdx,%r10
 8c0:	49 0f 48 db          	cmovs  %r11,%rbx
 8c4:	4c 8d 5b 06          	lea    0x6(%rbx),%r11
 8c8:	49 85 d2             	test   %rdx,%r10
 8cb:	4c 0f 48 db          	cmovs  %rbx,%r11
 8cf:	49 8d 5b 07          	lea    0x7(%r11),%rbx
 8d3:	49 85 d2             	test   %rdx,%r10
```

### pair

```llvm
define i64 @run_deep(ptr nocapture readonly %data, i64 %size, ptr nocapture readnone %d0, ptr nocapture readnone %d1) local_unnamed_addr #1 {
entry:
  %0 = add i64 %size, -4097
  %or.cond = icmp ult i64 %0, -4093
  br i1 %or.cond, label %body.preheader, label %vector.ph

vector.ph:                                        ; preds = %entry
  %n.vec = and i64 %size, 8188
  br label %vector.body

vector.body:                                      ; preds = %vector.body, %vector.ph
  %index = phi i64 [ 0, %vector.ph ], [ %index.next, %vector.body ]
  %vec.phi = phi <2 x i64> [ zeroinitializer, %vector.ph ], [ %14, %vector.body ]
  %vec.phi1 = phi <2 x i64> [ zeroinitializer, %vector.ph ], [ %15, %vector.body ]
  %1 = and i64 %index, 4092
  %2 = getelementptr i64, ptr %data, i64 %1
  %3 = getelementptr i64, ptr %2, i64 2
  %wide.load = load <2 x i64>, ptr %2, align 8
  %wide.load2 = load <2 x i64>, ptr %3, align 8
  %4 = and <2 x i64> %wide.load, <i64 1, i64 1>
  %5 = and <2 x i64> %wide.load2, <i64 1, i64 1>
  %6 = icmp eq <2 x i64> %4, zeroinitializer
  %7 = icmp eq <2 x i64> %5, zeroinitializer
  %8 = mul <2 x i64> %wide.load, <i64 3, i64 3>
  %9 = mul <2 x i64> %wide.load2, <i64 3, i64 3>
  %10 = add <2 x i64> %8, <i64 28, i64 28>
```

```asm
640:	48 8d 86 ff ef ff ff 	lea    -0x1001(%rsi),%rax
 647:	48 3d 03 f0 ff ff    	cmp    $0xfffffffffffff003,%rax
 64d:	73 09                	jae    658 <run_deep+0x18>
 64f:	31 c9                	xor    %ecx,%ecx
 651:	31 c0                	xor    %eax,%eax
 653:	e9 d8 00 00 00       	jmp    730 <run_deep+0xf0>
 658:	89 f1                	mov    %esi,%ecx
 65a:	81 e1 fc 1f 00 00    	and    $0x1ffc,%ecx
 660:	8d 04 f5 00 00 00 00 	lea    0x0(,%rsi,8),%eax
 667:	25 e0 ff 00 00       	and    $0xffe0,%eax
 66c:	66 0f ef c0          	pxor   %xmm0,%xmm0
 670:	31 d2                	xor    %edx,%edx
 672:	66 0f 6f 15 00 00 00 00 	movdqa 0x0(%rip),%xmm2        # 67a <run_deep+0x3a>	676: R_X86_64_PC32	.LCPI24_0-0x4
 67a:	66 0f 6f 1d 00 00 00 00 	movdqa 0x0(%rip),%xmm3        # 682 <run_deep+0x42>	67e: R_X86_64_PC32	.LCPI24_1-0x4
 682:	66 0f ef c9          	pxor   %xmm1,%xmm1
 686:	66 2e 0f 1f 84 00 00 00 00 00 	cs nopw 0x0(%rax,%rax,1)
 690:	f3 0f 6f 24 17       	movdqu (%rdi,%rdx,1),%xmm4
 695:	f3 0f 6f 6c 17 10    	movdqu 0x10(%rdi,%rdx,1),%xmm5
 69b:	66 0f 6f f4          	movdqa %xmm4,%xmm6
 69f:	66 0f d4 f4          	paddq  %xmm4,%xmm6
 6a3:	66 0f 6f fd          	movdqa %xmm5,%xmm7
 6a7:	66 0f d4 fd          	paddq  %xmm5,%xmm7
 6ab:	66 44 0f 70 c4 a0    	pshufd $0xa0,%xmm4,%xmm8
 6b1:	66 0f d4 e2          	paddq  %xmm2,%xmm4
 6b5:	66 0f d4 e6          	paddq  %xmm6,%xmm4
 6b9:	66 0f 70 f5 a0       	pshufd $0xa0,%xmm5,%xmm6
 6be:	66 0f d4 ea          	paddq  %xmm2,%xmm5
 6c2:	66 0f d4 ef          	paddq  %xmm7,%xmm5
 6c6:	66 41 0f 72 f0 1f    	pslld  $0x1f,%xmm8
 6cc:	66 41 0f 72 e0 1f    	psrad  $0x1f,%xmm8
 6d2:	66 41 0f 6f f8       	movdqa %xmm8,%xmm7
 6d7:	66 0f df fc          	pandn  %xmm4,%xmm7
 6db:	66 44 0f db c3       	pand   %xmm3,%xmm8
 6e0:	66 44 0f eb c7       	por    %xmm7,%xmm8
```

### register

```llvm
define i64 @run_deep(ptr nocapture readonly %data, i64 %size, ptr nocapture readnone %d0, ptr nocapture readnone %d1) local_unnamed_addr #1 {
entry:
  %0 = add i64 %size, -4097
  %or.cond = icmp ult i64 %0, -4093
  br i1 %or.cond, label %body.preheader, label %vector.ph

vector.ph:                                        ; preds = %entry
  %n.vec = and i64 %size, 8188
  br label %vector.body

vector.body:                                      ; preds = %vector.body, %vector.ph
  %index = phi i64 [ 0, %vector.ph ], [ %index.next, %vector.body ]
  %vec.phi = phi <2 x i64> [ zeroinitializer, %vector.ph ], [ %14, %vector.body ]
  %vec.phi3 = phi <2 x i64> [ zeroinitializer, %vector.ph ], [ %15, %vector.body ]
  %1 = and i64 %index, 4092
  %2 = getelementptr i64, ptr %data, i64 %1
  %3 = getelementptr i64, ptr %2, i64 2
  %wide.load = load <2 x i64>, ptr %2, align 8
  %wide.load4 = load <2 x i64>, ptr %3, align 8
  %4 = and <2 x i64> %wide.load, <i64 1, i64 1>
  %5 = and <2 x i64> %wide.load4, <i64 1, i64 1>
  %6 = icmp eq <2 x i64> %4, zeroinitializer
  %7 = icmp eq <2 x i64> %5, zeroinitializer
  %8 = mul <2 x i64> %wide.load, <i64 3, i64 3>
  %9 = mul <2 x i64> %wide.load4, <i64 3, i64 3>
  %10 = add <2 x i64> %8, <i64 28, i64 28>
```

```asm
620:	48 8d 86 ff ef ff ff 	lea    -0x1001(%rsi),%rax
 627:	48 3d 03 f0 ff ff    	cmp    $0xfffffffffffff003,%rax
 62d:	73 09                	jae    638 <run_deep+0x18>
 62f:	31 c9                	xor    %ecx,%ecx
 631:	31 c0                	xor    %eax,%eax
 633:	e9 d8 00 00 00       	jmp    710 <run_deep+0xf0>
 638:	89 f1                	mov    %esi,%ecx
 63a:	81 e1 fc 1f 00 00    	and    $0x1ffc,%ecx
 640:	8d 04 f5 00 00 00 00 	lea    0x0(,%rsi,8),%eax
 647:	25 e0 ff 00 00       	and    $0xffe0,%eax
 64c:	66 0f ef c0          	pxor   %xmm0,%xmm0
 650:	31 d2                	xor    %edx,%edx
 652:	66 0f 6f 15 00 00 00 00 	movdqa 0x0(%rip),%xmm2        # 65a <run_deep+0x3a>	656: R_X86_64_PC32	.LCPI24_0-0x4
 65a:	66 0f 6f 1d 00 00 00 00 	movdqa 0x0(%rip),%xmm3        # 662 <run_deep+0x42>	65e: R_X86_64_PC32	.LCPI24_1-0x4
 662:	66 0f ef c9          	pxor   %xmm1,%xmm1
 666:	66 2e 0f 1f 84 00 00 00 00 00 	cs nopw 0x0(%rax,%rax,1)
 670:	f3 0f 6f 24 17       	movdqu (%rdi,%rdx,1),%xmm4
 675:	f3 0f 6f 6c 17 10    	movdqu 0x10(%rdi,%rdx,1),%xmm5
 67b:	66 0f 6f f4          	movdqa %xmm4,%xmm6
 67f:	66 0f d4 f4          	paddq  %xmm4,%xmm6
 683:	66 0f 6f fd          	movdqa %xmm5,%xmm7
 687:	66 0f d4 fd          	paddq  %xmm5,%xmm7
 68b:	66 44 0f 70 c4 a0    	pshufd $0xa0,%xmm4,%xmm8
 691:	66 0f d4 e2          	paddq  %xmm2,%xmm4
 695:	66 0f d4 e6          	paddq  %xmm6,%xmm4
 699:	66 0f 70 f5 a0       	pshufd $0xa0,%xmm5,%xmm6
 69e:	66 0f d4 ea          	paddq  %xmm2,%xmm5
 6a2:	66 0f d4 ef          	paddq  %xmm7,%xmm5
 6a6:	66 41 0f 72 f0 1f    	pslld  $0x1f,%xmm8
 6ac:	66 41 0f 72 e0 1f    	psrad  $0x1f,%xmm8
 6b2:	66 41 0f 6f f8       	movdqa %xmm8,%xmm7
 6b7:	66 0f df fc          	pandn  %xmm4,%xmm7
 6bb:	66 44 0f db c3       	pand   %xmm3,%xmm8
 6c0:	66 44 0f eb c7       	por    %xmm7,%xmm8
```

### pointer

```llvm
define i64 @run_deep(ptr nocapture readonly %data, i64 %size, ptr nocapture readnone %d0, ptr nocapture readnone %d1) local_unnamed_addr #1 {
entry:
  %0 = add i64 %size, -4097
  %or.cond = icmp ult i64 %0, -4093
  br i1 %or.cond, label %body.preheader, label %vector.ph

vector.ph:                                        ; preds = %entry
  %n.vec = and i64 %size, 8188
  br label %vector.body

vector.body:                                      ; preds = %vector.body, %vector.ph
  %index = phi i64 [ 0, %vector.ph ], [ %index.next, %vector.body ]
  %vec.phi = phi <2 x i64> [ zeroinitializer, %vector.ph ], [ %14, %vector.body ]
  %vec.phi3 = phi <2 x i64> [ zeroinitializer, %vector.ph ], [ %15, %vector.body ]
  %1 = and i64 %index, 4092
  %2 = getelementptr i64, ptr %data, i64 %1
  %3 = getelementptr i64, ptr %2, i64 2
  %wide.load = load <2 x i64>, ptr %2, align 8
  %wide.load4 = load <2 x i64>, ptr %3, align 8
  %4 = and <2 x i64> %wide.load, <i64 1, i64 1>
  %5 = and <2 x i64> %wide.load4, <i64 1, i64 1>
  %6 = icmp eq <2 x i64> %4, zeroinitializer
  %7 = icmp eq <2 x i64> %5, zeroinitializer
  %8 = mul <2 x i64> %wide.load, <i64 3, i64 3>
  %9 = mul <2 x i64> %wide.load4, <i64 3, i64 3>
  %10 = add <2 x i64> %8, <i64 28, i64 28>
```

```asm
6b0:	48 8d 86 ff ef ff ff 	lea    -0x1001(%rsi),%rax
 6b7:	48 3d 03 f0 ff ff    	cmp    $0xfffffffffffff003,%rax
 6bd:	73 09                	jae    6c8 <run_deep+0x18>
 6bf:	31 c9                	xor    %ecx,%ecx
 6c1:	31 c0                	xor    %eax,%eax
 6c3:	e9 d8 00 00 00       	jmp    7a0 <run_deep+0xf0>
 6c8:	89 f1                	mov    %esi,%ecx
 6ca:	81 e1 fc 1f 00 00    	and    $0x1ffc,%ecx
 6d0:	8d 04 f5 00 00 00 00 	lea    0x0(,%rsi,8),%eax
 6d7:	25 e0 ff 00 00       	and    $0xffe0,%eax
 6dc:	66 0f ef c0          	pxor   %xmm0,%xmm0
 6e0:	31 d2                	xor    %edx,%edx
 6e2:	66 0f 6f 15 00 00 00 00 	movdqa 0x0(%rip),%xmm2        # 6ea <run_deep+0x3a>	6e6: R_X86_64_PC32	.LCPI24_0-0x4
 6ea:	66 0f 6f 1d 00 00 00 00 	movdqa 0x0(%rip),%xmm3        # 6f2 <run_deep+0x42>	6ee: R_X86_64_PC32	.LCPI24_1-0x4
 6f2:	66 0f ef c9          	pxor   %xmm1,%xmm1
 6f6:	66 2e 0f 1f 84 00 00 00 00 00 	cs nopw 0x0(%rax,%rax,1)
 700:	f3 0f 6f 24 17       	movdqu (%rdi,%rdx,1),%xmm4
 705:	f3 0f 6f 6c 17 10    	movdqu 0x10(%rdi,%rdx,1),%xmm5
 70b:	66 0f 6f f4          	movdqa %xmm4,%xmm6
 70f:	66 0f d4 f4          	paddq  %xmm4,%xmm6
 713:	66 0f 6f fd          	movdqa %xmm5,%xmm7
 717:	66 0f d4 fd          	paddq  %xmm5,%xmm7
 71b:	66 44 0f 70 c4 a0    	pshufd $0xa0,%xmm4,%xmm8
 721:	66 0f d4 e2          	paddq  %xmm2,%xmm4
 725:	66 0f d4 e6          	paddq  %xmm6,%xmm4
 729:	66 0f 70 f5 a0       	pshufd $0xa0,%xmm5,%xmm6
 72e:	66 0f d4 ea          	paddq  %xmm2,%xmm5
 732:	66 0f d4 ef          	paddq  %xmm7,%xmm5
 736:	66 41 0f 72 f0 1f    	pslld  $0x1f,%xmm8
 73c:	66 41 0f 72 e0 1f    	psrad  $0x1f,%xmm8
 742:	66 41 0f 6f f8       	movdqa %xmm8,%xmm7
 747:	66 0f df fc          	pandn  %xmm4,%xmm7
 74b:	66 44 0f db c3       	pand   %xmm3,%xmm8
 750:	66 44 0f eb c7       	por    %xmm7,%xmm8
```
