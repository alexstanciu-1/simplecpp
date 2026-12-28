# Complete private managed task fixture

Doc Status: planning

The [unchanged two-unit fixture](../../runtime_2/qualification/authored_scheduler/full)
runs on the private direct task path once the profile admits void result
producers. A void frame completes without filling a caller payload slot.
It uses the same scheduler, terminal failure word and producer-specific
retirement entries that were qualified for [managed owners](runtime_2_direct_managed_task_frame.md)
and [ordinary failed results](runtime_2_direct_task_word_result.md).

All eight source modes match the native C++ and reference LLVM preview
traces. Both direct LLVM 2 builds use the original source bytes under
`-O1` and `-O2`. The two top-level void consumers each get two frame
acquisitions, reads and retirements. The blocking variants each get one.
The focused void-frame allocation denials end before entering either
producer, with no acquired frame and the existing allocation diagnostic.
LLVM verification checks every application and adapter unit. No coroutine
intrinsic or presplit attribute occurs in the emitted units.

The qualifier verifies each of the three imported fixture files by SHA-256
before compiling. The scheduler grant remains available only through the
private qualification route. Installed activation and public host wait
failure delivery remain separate decisions.
