# Side-chat handoff

Doc Status: planning

You own the independent Simple C++ v0.2 optimization track in WSL.
Work only in /home/alexv/__AI/simple_cpp/simple_cpp_04_opt on
`codex/runtime-optimizations`. Confirm the working directory, branch, status
and baseline commit before editing. The coordinator works in simple_cpp_04
on codex/r04-reliability. Keep your work local for review.

Read AGENTS.md, the applicable compiler instructions, the [optimization backlog](README.md),
the [runtime roadmap](../unified_generics/runtime_roadmap.md) and the
[RT2 results](../v0.2_release/rt2_results.md). Follow the repository contracts.

Start with an **O1 audit only**. Trace the existing sparse table benchmark,
its controls and the production ordered hash. The RT2 LLVM string-key insertion
control measured 78.749 ns and both optimizations together measured 88.797 ns,
repeated at 88.550 ns. Determine whether the regression reproduces on this
checkout and which paths are actually shared with production. Compare C++ and
LLVM, inspect optimized IR and assembly, and distinguish allocation, fallback
and code-layout effects. Keep integer hits and replacements as controls.

Use an independent disposable directory under alex-ai@dev002.travelfuse.ro:/home/alex-ai/tmp/
for remote verification. Arrange an isolated benchmark window with the main
track before authoritative measurements. Run focused local checks only.
Report reproducible evidence, ownership of affected files, proposed changes,
risks and acceptance criteria. Discuss before implementation. Do not change
contracts, ABI, production defaults, layouts or the main worktree. Do not
merge or push. Return the commit IDs of any agreed follow-up work for review.
