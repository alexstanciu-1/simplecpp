; Native layout assertions live with the corresponding entry points in native/owners.cpp.
%scpp.lifecycle = type { ptr, ptr }
%scpp.control = type { i32, i32, ptr }
%scpp.allocation = type { %scpp.control, ptr, ptr, ptr, ptr, ptr }
%scpp.method = type { ptr, ptr }

declare void @llvm.trap() cold noreturn nounwind
declare void @scpp_owner_destroy_last(ptr) cold nounwind
declare void @scpp_owner_throw_empty() cold noreturn
declare void @scpp_owner_throw_empty_callable() cold noreturn
declare void @scpp_owner_throw_invalid_cast() cold noreturn

define available_externally ptr @scpp_owner_retain_shared(ptr returned %owner) nounwind {
entry:
  %empty = icmp eq ptr %owner, null
  br i1 %empty, label %done, label %check
check:
  %count = load i32, ptr %owner
  %full = icmp eq i32 %count, -1
  br i1 %full, label %overflow, label %retain
overflow:
  call void @llvm.trap()
  unreachable
retain:
  %next = add nuw i32 %count, 1
  store i32 %next, ptr %owner
  br label %done
done:
  ret ptr %owner
}

; Application controls are thread-confined. Zero strong references also covers
; observers acquired before the constructor chain has committed.
define available_externally ptr @scpp_owner_lock(ptr %owner) nounwind {
entry:
  %empty = icmp eq ptr %owner, null
  br i1 %empty, label %expired, label %check
check:
  %count = load i32, ptr %owner
  %live = icmp ne i32 %count, 0
  br i1 %live, label %acquire, label %expired
acquire:
  %held = call ptr @scpp_owner_retain_shared(ptr %owner)
  ret ptr %held
expired:
  ret ptr null
}

define available_externally ptr @scpp_owner_retain_weak(ptr returned %owner) nounwind {
entry:
  %empty = icmp eq ptr %owner, null
  br i1 %empty, label %done, label %check
check:
  %weak = getelementptr inbounds %scpp.control, ptr %owner, i32 0, i32 1
  %count = load i32, ptr %weak
  %full = icmp eq i32 %count, -1
  br i1 %full, label %overflow, label %retain
overflow:
  call void @llvm.trap()
  unreachable
retain:
  %next = add nuw i32 %count, 1
  store i32 %next, ptr %weak
  br label %done
done:
  ret ptr %owner
}

; The implicit weak hold survives through payload destruction. Only the final
; weak release calls the allocation's native lifecycle::dispose callback.
define available_externally void @scpp_owner_drop_weak(ptr %slot) nounwind {
entry:
  %owner = load ptr, ptr %slot
  %empty = icmp eq ptr %owner, null
  br i1 %empty, label %done, label %release
release:
  %weak = getelementptr inbounds %scpp.control, ptr %owner, i32 0, i32 1
  %count = load i32, ptr %weak
  %next = sub i32 %count, 1
  store i32 %next, ptr %weak
  %last = icmp eq i32 %next, 0
  br i1 %last, label %dispose, label %done
dispose:
  %ops = getelementptr inbounds %scpp.control, ptr %owner, i32 0, i32 2
  %table = load ptr, ptr %ops
  %field = getelementptr inbounds %scpp.lifecycle, ptr %table, i32 0, i32 1
  %callback = load ptr, ptr %field
  call void %callback(ptr %owner) nounwind
  br label %done
done:
  ret void
}

define available_externally void @scpp_owner_drop_shared(ptr %slot) nounwind {
entry:
  %owner = load ptr, ptr %slot
  %empty = icmp eq ptr %owner, null
  br i1 %empty, label %done, label %release
release:
  %count = load i32, ptr %owner
  %next = sub i32 %count, 1
  store i32 %next, ptr %owner
  %last = icmp eq i32 %next, 0
  br i1 %last, label %destroy, label %done
destroy:
  call void @scpp_owner_destroy_last(ptr %owner)
  br label %done
done:
  ret void
}

define available_externally ptr @scpp_owner_require(ptr %slot) {
entry:
  %owner = load ptr, ptr %slot
  %empty = icmp eq ptr %owner, null
  br i1 %empty, label %fail, label %read
fail:
  call void @scpp_owner_throw_empty()
  unreachable
read:
  %field = getelementptr inbounds %scpp.allocation, ptr %owner, i32 0, i32 3
  %payload = load ptr, ptr %field
  ret ptr %payload
}

define available_externally ptr @scpp_owner_require_callable(ptr %slot) {
entry:
  %owner = load ptr, ptr %slot
  %empty = icmp eq ptr %owner, null
  br i1 %empty, label %fail, label %read
fail:
  call void @scpp_owner_throw_empty_callable()
  unreachable
read:
  %field = getelementptr inbounds %scpp.allocation, ptr %owner, i32 0, i32 3
  %payload = load ptr, ptr %field
  ret ptr %payload
}

; The receiver has already passed require before method lookup.
define available_externally ptr @scpp_owner_method(ptr %slot, ptr %id) {
entry:
  %owner = load ptr, ptr %slot
  %field = getelementptr inbounds %scpp.allocation, ptr %owner, i32 0, i32 5
  %first = load ptr, ptr %field
  %empty = icmp eq ptr %first, null
  br i1 %empty, label %fail, label %probe
probe:
  %item = phi ptr [ %first, %entry ], [ %next, %advance ]
  %key = load ptr, ptr %item
  %end = icmp eq ptr %key, null
  br i1 %end, label %fail, label %compare
compare:
  %match = icmp eq ptr %key, %id
  br i1 %match, label %found, label %advance
advance:
  %next = getelementptr inbounds %scpp.method, ptr %item, i32 1
  br label %probe
found:
  %method = getelementptr inbounds %scpp.method, ptr %item, i32 0, i32 1
  ret ptr %method
fail:
  call void @scpp_owner_throw_invalid_cast()
  unreachable
}

; The incoming hold was acquired before replacement. Publish it before releasing
; the old hold, since destruction can observe the destination. The temporary
; gives the existing drop operation a slot that cannot alias the destination.
define available_externally void @scpp_owner_replace_shared(ptr %slot, ptr %acquired) nounwind {
entry:
  %prior = alloca ptr
  %old = load ptr, ptr %slot
  store ptr %acquired, ptr %slot
  store ptr %old, ptr %prior
  call void @scpp_owner_drop_shared(ptr %prior)
  ret void
}

define available_externally void @scpp_owner_replace_weak(ptr %slot, ptr %acquired) nounwind {
entry:
  %prior = alloca ptr
  %old = load ptr, ptr %slot
  store ptr %acquired, ptr %slot
  store ptr %old, ptr %prior
  call void @scpp_owner_drop_weak(ptr %prior)
  ret void
}

define available_externally ptr @scpp_owner_take(ptr %slot) nounwind {
entry:
  %old = load ptr, ptr %slot
  store ptr null, ptr %slot
  ret ptr %old
}
