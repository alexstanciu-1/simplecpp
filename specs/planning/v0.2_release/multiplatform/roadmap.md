Doc Status: planning

# Beta SDK platform milestones

The [agreed baselines and service contracts](../README.md#beta-platform-baselines)
govern every lane. The [handoff](handoff.md) records ownership and recovery.
A successful probe qualifies only its stated boundary.

| Step | Evidence required to close |
| --- | --- |
| MP-01 | Inventory host assumptions, all twelve Wide modules, native toolchains and relevant historical implementations for each platform. |
| MP-02 | Validate SDK target facts, logical services and trusted native types. Reject incompatible catalogs and unauthorized application use. |
| MP-03 | Build, link and execute a native application through each desktop toolchain. Inspect its objects and dependencies. |
| MP-04 | Replay installed Core on each desktop target. Include ownership, error delivery, threading and limited async. |
| MP-05 | Match Linux Wide on every desktop. Exercise each module and the combined profile with real providers. |
| MP-06 | Verify host and target pairs separately. Run WebView transitions on iPhone Simulator and Android API 33 and 35. Link device builds. |
| MP-07 | Verify SDK relocation, offline target installation, doctor, target listing, cache isolation, notices and checksums. Track independent clean installs in the Beta checklist. |
| MP-08 | Freeze one joined revision. Replay the matrix and Linux regression suite, reconcile failures and document limitations. Require green CI and the 24-job dev002 regression suite on the combined development revision. |

The [Beta release gates](../checklist.md#beta-platform-release-gates)
cover independent clean installations, redistribution, signing and
notarization. They remain mandatory for the Beta release.

## Qualification rules

Windows 11 is the required native Windows desktop for MP-03 through MP-08.
Windows 10 22H2 is experimental for v0.2. Report its compatibility evidence
separately and exclude its optional execution rows from release gate counts.
A Windows Server run supplements desktop evidence.

Record the source revision, host, target, tool versions, profile, command,
result and evidence location. Keep build, link and execution results separate.
A newer OS run cannot establish the minimum. Use focused local tests, native
platform CI and dev002 at 24 jobs for long Linux tests. Keep the published
Alpha support statement unchanged until qualification.

Desktop Wide includes numeric, datetime, json, regex, filesystem, io,
process, curl, mysqli, ui, webview and fcgi. Preserve the existing limited
async surface. Escalate changes to public semantics, support reductions,
major dependencies and paid infrastructure for review.

## MP-08 hosted replay

Push the candidate commit to `codex/v02-mp-replay` to run the
[joined replay](../../../../.github/workflows/platform-replay.yml).
The caller uses eleven local workflow references at the candidate revision.
The individual development branches retain their focused triggers. Use
the replay run's full head SHA and record each job result, including
runner cancellations and any retry. The receipt checker verifies the jobs inside each workflow
against 30 required jobs, their revision, runner labels and named steps.
A successful aggregate alone cannot establish
the complete release matrix.

Match that revision with native Windows 11 execution, WSL2, the dev002
24-job regression suite. Record any difference
in the source revision of a package or executable and rerun affected checks
before making the go/no-go recommendation.
