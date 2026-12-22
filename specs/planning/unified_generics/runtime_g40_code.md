# G4.0 optimized scan evidence

Doc Status: planning

[Measurements and methodology](runtime_g40.md). Clang 18 on dev002. The extracts below are the count_commas function in each application object at -O2.

## cpp

```llvm
define dso_local noundef i64 @_ZN11scpp_scalar15fn_count_commasERKN4scpp6stringE(ptr noundef nonnull align 8 dereferenceable(24) %0) local_unnamed_addr #1 {
  %2 = tail call noundef i64 @sdk_text_size(ptr noundef nonnull %0)
  %3 = icmp sgt i64 %2, 0
  br i1 %3, label %4, label %14

4:                                                ; preds = %1, %4
  %5 = phi i64 [ %10, %4 ], [ 0, %1 ]
  %6 = phi i64 [ %11, %4 ], [ 0, %1 ]
  %7 = tail call noundef i64 @sdk_text_read(ptr noundef nonnull %0, i64 noundef %6)
  %8 = icmp eq i64 %7, 44
  %9 = zext i1 %8 to i64
  %10 = add nuw nsw i64 %5, %9
  %11 = add nuw nsw i64 %6, 1
  %12 = tail call noundef i64 @sdk_text_size(ptr noundef nonnull %0)
  %13 = icmp slt i64 %11, %12
  br i1 %13, label %4, label %14

14:                                               ; preds = %4, %1
  %15 = phi i64 [ 0, %1 ], [ %10, %4 ]
  ret i64 %15
}
```

```asm
0000000000000010 <scpp_scalar::fn_count_commas(scpp::string const&)>:
  10:	41 57                	push   %r15
  12:	41 56                	push   %r14
  14:	53                   	push   %rbx
  15:	48 89 fb             	mov    %rdi,%rbx
  18:	e8 00 00 00 00       	call   1d <scpp_scalar::fn_count_commas(scpp::string const&)+0xd>
			19: R_X86_64_PLT32	sdk_text_size-0x4
  1d:	45 31 f6             	xor    %r14d,%r14d
  20:	48 85 c0             	test   %rax,%rax
  23:	7e 32                	jle    57 <scpp_scalar::fn_count_commas(scpp::string const&)+0x47>
  25:	45 31 ff             	xor    %r15d,%r15d
  28:	0f 1f 84 00 00 00 00 	nopl   0x0(%rax,%rax,1)
  2f:	00
  30:	48 89 df             	mov    %rbx,%rdi
  33:	4c 89 fe             	mov    %r15,%rsi
  36:	e8 00 00 00 00       	call   3b <scpp_scalar::fn_count_commas(scpp::string const&)+0x2b>
			37: R_X86_64_PLT32	sdk_text_read-0x4
  3b:	31 c9                	xor    %ecx,%ecx
  3d:	48 83 f8 2c          	cmp    $0x2c,%rax
  41:	0f 94 c1             	sete   %cl
  44:	49 01 ce             	add    %rcx,%r14
  47:	49 ff c7             	inc    %r15
  4a:	48 89 df             	mov    %rbx,%rdi
  4d:	e8 00 00 00 00       	call   52 <scpp_scalar::fn_count_commas(scpp::string const&)+0x42>
			4e: R_X86_64_PLT32	sdk_text_size-0x4
  52:	49 39 c7             	cmp    %rax,%r15
  55:	7c d9                	jl     30 <scpp_scalar::fn_count_commas(scpp::string const&)+0x20>
  57:	4c 89 f0             	mov    %r14,%rax
  5a:	5b                   	pop    %rbx
  5b:	41 5e                	pop    %r14
  5d:	41 5f                	pop    %r15
  5f:	c3                   	ret
```

## ll

```llvm
define i64 @fn_count_commas(ptr %p0) local_unnamed_addr {
  %v14 = tail call i64 @scpp_string_size(ptr %p0)
  %cond.05 = icmp sgt i64 %v14, 0
  br i1 %cond.05, label %body2, label %done0

body2:                                            ; preds = %0, %body2
  %s0.07 = phi i64 [ %spec.select, %body2 ], [ 0, %0 ]
  %s1.06 = phi i64 [ %v8, %body2 ], [ 0, %0 ]
  %v4 = tail call i64 @scpp_string_at(ptr %p0, i64 %s1.06)
  %cond.1 = icmp eq i64 %v4, 44
  %v6 = zext i1 %cond.1 to i64
  %spec.select = add nuw nsw i64 %s0.07, %v6
  %v8 = add nuw nsw i64 %s1.06, 1
  %v1 = tail call i64 @scpp_string_size(ptr %p0)
  %cond.0 = icmp slt i64 %v8, %v1
  br i1 %cond.0, label %body2, label %done0

done0:                                            ; preds = %body2, %0
  %s0.0.lcssa = phi i64 [ 0, %0 ], [ %spec.select, %body2 ]
  ret i64 %s0.0.lcssa
}
```

```asm
0000000000000010 <fn_count_commas>:
  10:	41 57                	push   %r15
  12:	41 56                	push   %r14
  14:	53                   	push   %rbx
  15:	48 89 fb             	mov    %rdi,%rbx
  18:	e8 00 00 00 00       	call   1d <fn_count_commas+0xd>
			19: R_X86_64_PLT32	scpp_string_size-0x4
  1d:	45 31 f6             	xor    %r14d,%r14d
  20:	48 85 c0             	test   %rax,%rax
  23:	7e 32                	jle    57 <fn_count_commas+0x47>
  25:	45 31 ff             	xor    %r15d,%r15d
  28:	0f 1f 84 00 00 00 00 	nopl   0x0(%rax,%rax,1)
  2f:	00
  30:	48 89 df             	mov    %rbx,%rdi
  33:	4c 89 fe             	mov    %r15,%rsi
  36:	e8 00 00 00 00       	call   3b <fn_count_commas+0x2b>
			37: R_X86_64_PLT32	scpp_string_at-0x4
  3b:	31 c9                	xor    %ecx,%ecx
  3d:	48 83 f8 2c          	cmp    $0x2c,%rax
  41:	0f 94 c1             	sete   %cl
  44:	49 01 ce             	add    %rcx,%r14
  47:	49 ff c7             	inc    %r15
  4a:	48 89 df             	mov    %rbx,%rdi
  4d:	e8 00 00 00 00       	call   52 <fn_count_commas+0x42>
			4e: R_X86_64_PLT32	scpp_string_size-0x4
  52:	49 39 c7             	cmp    %rax,%r15
  55:	7c d9                	jl     30 <fn_count_commas+0x20>
  57:	4c 89 f0             	mov    %r14,%rax
  5a:	5b                   	pop    %rbx
  5b:	41 5e                	pop    %r14
  5d:	41 5f                	pop    %r15
  5f:	c3                   	ret
```

## cpp-visible

```llvm
define dso_local noundef i64 @_ZN11scpp_scalar15fn_count_commasERKN4scpp6stringE(ptr nocapture noundef nonnull readonly align 8 dereferenceable(24) %0) local_unnamed_addr #1 {
  %2 = getelementptr inbounds i8, ptr %0, i64 23
  %3 = load i8, ptr %2, align 1, !tbaa !5
  %4 = getelementptr inbounds i8, ptr %0, i64 8
  %5 = load i64, ptr %4, align 8
  %6 = and i8 %3, 127
  %7 = zext nneg i8 %6 to i64
  %8 = icmp slt i8 %3, 0
  %9 = select i1 %8, i64 %7, i64 %5
  %10 = tail call noundef i64 @llvm.usub.sat.i64(i64 %9, i64 1)
  %11 = icmp sgt i64 %10, 0
  br i1 %11, label %.preheader, label %.loopexit

.preheader:                                       ; preds = %1
  %12 = icmp sgt i8 %3, -1
  %13 = load ptr, ptr %0, align 8
  br label %14

14:                                               ; preds = %sdk_text_read.exit, %.preheader
  %15 = phi i64 [ %27, %sdk_text_read.exit ], [ 0, %.preheader ]
  %16 = phi i64 [ %28, %sdk_text_read.exit ], [ 0, %.preheader ]
  br i1 %12, label %17, label %19

17:                                               ; preds = %14
  %18 = icmp ugt i64 %5, %16
  br i1 %18, label %sdk_text_read.exit, label %21

19:                                               ; preds = %14
  %20 = icmp ult i64 %16, %7
  br i1 %20, label %sdk_text_read.exit, label %21

21:                                               ; preds = %19, %17
  tail call fastcc void @_ZN7scpp_ir14buffer_failureEi() #17
  unreachable

sdk_text_read.exit:                               ; preds = %17, %19
  %22 = phi ptr [ %0, %19 ], [ %13, %17 ]
  %23 = getelementptr inbounds i8, ptr %22, i64 %16
  %24 = load i8, ptr %23, align 1, !tbaa !5
  %25 = icmp eq i8 %24, 44
  %26 = zext i1 %25 to i64
  %27 = add nuw nsw i64 %15, %26
  %28 = add nuw nsw i64 %16, 1
  %29 = icmp slt i64 %28, %10
  br i1 %29, label %14, label %.loopexit

.loopexit:                                        ; preds = %sdk_text_read.exit, %1
  %30 = phi i64 [ 0, %1 ], [ %27, %sdk_text_read.exit ]
  ret i64 %30
}
```

```asm
0000000000000010 <scpp_scalar::fn_count_commas(scpp::string const&)>:
      10:	53                   	push   %rbx
      11:	0f b6 4f 17          	movzbl 0x17(%rdi),%ecx
      15:	48 8b 57 08          	mov    0x8(%rdi),%rdx
      19:	89 ce                	mov    %ecx,%esi
      1b:	83 e6 7f             	and    $0x7f,%esi
      1e:	84 c9                	test   %cl,%cl
      20:	49 89 d0             	mov    %rdx,%r8
      23:	4c 0f 48 c6          	cmovs  %rsi,%r8
      27:	31 c0                	xor    %eax,%eax
      29:	49 83 e8 01          	sub    $0x1,%r8
      2d:	4c 0f 42 c0          	cmovb  %rax,%r8
      31:	4d 85 c0             	test   %r8,%r8
      34:	7e 38                	jle    6e <scpp_scalar::fn_count_commas(scpp::string const&)+0x5e>
      36:	4c 8b 0f             	mov    (%rdi),%r9
      39:	31 c0                	xor    %eax,%eax
      3b:	45 31 d2             	xor    %r10d,%r10d
      3e:	eb 1d                	jmp    5d <scpp_scalar::fn_count_commas(scpp::string const&)+0x4d>
      40:	49 89 fb             	mov    %rdi,%r11
      43:	49 39 f2             	cmp    %rsi,%r10
      46:	73 21                	jae    69 <scpp_scalar::fn_count_commas(scpp::string const&)+0x59>
      48:	31 db                	xor    %ebx,%ebx
      4a:	43 80 3c 13 2c       	cmpb   $0x2c,(%r11,%r10,1)
      4f:	0f 94 c3             	sete   %bl
      52:	48 01 d8             	add    %rbx,%rax
      55:	49 ff c2             	inc    %r10
      58:	4d 39 c2             	cmp    %r8,%r10
      5b:	7d 11                	jge    6e <scpp_scalar::fn_count_commas(scpp::string const&)+0x5e>
      5d:	84 c9                	test   %cl,%cl
      5f:	78 df                	js     40 <scpp_scalar::fn_count_commas(scpp::string const&)+0x30>
      61:	4d 89 cb             	mov    %r9,%r11
      64:	4c 39 d2             	cmp    %r10,%rdx
      67:	77 df                	ja     48 <scpp_scalar::fn_count_commas(scpp::string const&)+0x38>
      69:	e8 b2 12 00 00       	call   1320 <scpp_ir::buffer_failure(int)>
      6e:	5b                   	pop    %rbx
      6f:	c3                   	ret
```

## ll-visible

```llvm
define i64 @fn_count_commas(ptr nocapture readonly %p0) local_unnamed_addr personality ptr @__gxx_personality_v0 {
  %collection.0.tag.i.i.i.i = getelementptr i8, ptr %p0, i64 23
  %collection.0.mode.i.i.i.i = load i8, ptr %collection.0.tag.i.i.i.i, align 1
  %collection.0.inline.i.i.i.i = icmp slt i8 %collection.0.mode.i.i.i.i, 0
  %collection.0.length.ptr.i.i.i.i = getelementptr i8, ptr %p0, i64 8
  %collection.0.small.i.i.i.i = and i8 %collection.0.mode.i.i.i.i, 127
  %collection.0.used.i.i.i.i = zext nneg i8 %collection.0.small.i.i.i.i to i64
  %common.ret.op.i.i.i.i.i = tail call i64 @llvm.usub.sat.i64(i64 %collection.0.used.i.i.i.i, i64 1)
  br label %test1

test1:                                            ; preds = %scpp_string_at.exit, %0
  %s1.0 = phi i64 [ 0, %0 ], [ %v8, %scpp_string_at.exit ]
  %s0.0 = phi i64 [ 0, %0 ], [ %spec.select, %scpp_string_at.exit ]
  br i1 %collection.0.inline.i.i.i.i, label %scpp_string_size.exit, label %scpp_string_size.exit.thread

scpp_string_size.exit:                            ; preds = %test1
  %cond.0 = icmp ult i64 %s1.0, %common.ret.op.i.i.i.i.i
  br i1 %cond.0, label %collection.2.join.i.i.i.i, label %done0

scpp_string_size.exit.thread:                     ; preds = %test1
  %collection.0.length.i.i.i.i = load i64, ptr %collection.0.length.ptr.i.i.i.i, align 4
  %common.ret.op.i.i.i.i.i5 = tail call noundef i64 @llvm.usub.sat.i64(i64 %collection.0.length.i.i.i.i, i64 1)
  %cond.06 = icmp slt i64 %s1.0, %common.ret.op.i.i.i.i.i5
  br i1 %cond.06, label %collection.2.join.thread.i.i.i.i, label %done0

collection.2.join.i.i.i.i:                        ; preds = %scpp_string_size.exit
  %collection.2.valid.i.i.i.i = icmp ult i64 %s1.0, %collection.0.used.i.i.i.i
  br i1 %collection.2.valid.i.i.i.i, label %scpp_string_at.exit, label %collection.2.failure.i.i.i.i

collection.2.join.thread.i.i.i.i:                 ; preds = %scpp_string_size.exit.thread
  %collection.2.valid7.i.i.i.i = icmp ugt i64 %collection.0.length.i.i.i.i, %s1.0
  br i1 %collection.2.valid7.i.i.i.i, label %buffer.slot.3.heap.i.i.i.i, label %collection.2.failure.i.i.i.i

collection.2.failure.i.i.i.i:                     ; preds = %collection.2.join.thread.i.i.i.i, %collection.2.join.i.i.i.i
  tail call void @scpp_buffer_failure(i32 1)
  unreachable

buffer.slot.3.heap.i.i.i.i:                       ; preds = %collection.2.join.thread.i.i.i.i
  %buffer.slot.3.external.i.i.i.i = load ptr, ptr %p0, align 8
  br label %scpp_string_at.exit

scpp_string_at.exit:                              ; preds = %collection.2.join.i.i.i.i, %buffer.slot.3.heap.i.i.i.i
  %buffer.slot.3.data.i.i.i.i = phi ptr [ %buffer.slot.3.external.i.i.i.i, %buffer.slot.3.heap.i.i.i.i ], [ %p0, %collection.2.join.i.i.i.i ]
  %v5.i.i.i.i = getelementptr i8, ptr %buffer.slot.3.data.i.i.i.i, i64 %s1.0
  %v6.raw.i.i.i.i = load i8, ptr %v5.i.i.i.i, align 1
  %cond.1 = icmp eq i8 %v6.raw.i.i.i.i, 44
  %v6 = zext i1 %cond.1 to i64
  %spec.select = add nuw nsw i64 %s0.0, %v6
  %v8 = add nuw nsw i64 %s1.0, 1
  br label %test1

done0:                                            ; preds = %scpp_string_size.exit.thread, %scpp_string_size.exit
  ret i64 %s0.0
}
```

```asm
0000000000000010 <fn_count_commas>:
      10:	50                   	push   %rax
      11:	0f b6 4f 17          	movzbl 0x17(%rdi),%ecx
      15:	89 ca                	mov    %ecx,%edx
      17:	83 e2 7f             	and    $0x7f,%edx
      1a:	31 f6                	xor    %esi,%esi
      1c:	49 89 d0             	mov    %rdx,%r8
      1f:	49 83 e8 01          	sub    $0x1,%r8
      23:	4c 0f 42 c6          	cmovb  %rsi,%r8
      27:	31 c0                	xor    %eax,%eax
      29:	eb 17                	jmp    42 <fn_count_commas+0x32>
      2b:	0f 1f 44 00 00       	nopl   0x0(%rax,%rax,1)
      30:	45 31 d2             	xor    %r10d,%r10d
      33:	41 80 3c 31 2c       	cmpb   $0x2c,(%r9,%rsi,1)
      38:	41 0f 94 c2          	sete   %r10b
      3c:	4c 01 d0             	add    %r10,%rax
      3f:	48 ff c6             	inc    %rsi
      42:	84 c9                	test   %cl,%cl
      44:	78 2a                	js     70 <fn_count_commas+0x60>
      46:	4c 8b 4f 08          	mov    0x8(%rdi),%r9
      4a:	4d 89 ca             	mov    %r9,%r10
      4d:	49 83 ea 01          	sub    $0x1,%r10
      51:	41 bb 00 00 00 00    	mov    $0x0,%r11d
      57:	4d 0f 43 da          	cmovae %r10,%r11
      5b:	4c 39 de             	cmp    %r11,%rsi
      5e:	7d 27                	jge    87 <fn_count_commas+0x77>
      60:	49 39 f1             	cmp    %rsi,%r9
      63:	76 18                	jbe    7d <fn_count_commas+0x6d>
      65:	4c 8b 0f             	mov    (%rdi),%r9
      68:	eb c6                	jmp    30 <fn_count_commas+0x20>
      6a:	66 0f 1f 44 00 00    	nopw   0x0(%rax,%rax,1)
      70:	4c 39 c6             	cmp    %r8,%rsi
      73:	73 12                	jae    87 <fn_count_commas+0x77>
      75:	49 89 f9             	mov    %rdi,%r9
      78:	48 39 d6             	cmp    %rdx,%rsi
      7b:	72 b3                	jb     30 <fn_count_commas+0x20>
      7d:	bf 01 00 00 00       	mov    $0x1,%edi
      82:	e8 00 00 00 00       	call   87 <fn_count_commas+0x77>
			83: R_X86_64_PLT32	scpp_buffer_failure-0x4
      87:	59                   	pop    %rcx
      88:	c3                   	ret
      89:	0f 1f 80 00 00 00 00 	nopl   0x0(%rax)
```
