"""Check the exact UTF-8 payloads returned by the authored Runtime 2 probe."""

import json
from pathlib import Path
import sys


def require(condition, message):
    if not condition:
        raise ValueError(message)


def verify(work):
    host = json.loads((work / "report.json").read_bytes())
    require(host.get("complete") is True, f"Activity failed: {host.get('error', host)}")
    phases = [
        ("initial", 0, "NeedsHost"),
        ("attached", 1, "Available"),
        ("detached", 0, "NeedsHost"),
    ]
    expected = [
        {"phase": phase, "host_ready": ready, "status": 0, "artifact": f"{phase}.json"}
        for phase, ready, _ in phases
    ]
    require(host.get("observations") == expected, f"Unexpected host observations: {host}")
    reports = {}
    for phase, _, expected_status in phases:
        result = json.loads((work / f"{phase}.json").read_bytes())
        platform = result.get("platform_info")
        require(isinstance(platform, dict) and platform.get("os") == "Android"
                and platform.get("architecture") == "X86_64",
                f"{phase}: wrong target: {platform}")
        require(result.get("webview_status") == expected_status,
                f"{phase}: unexpected WebView capability: {result}")
        for key in ("text_ok", "vector_ok", "checked_failure_preserved", "retry_ok"):
            require(result.get(key) is True, f"{phase}: missing authored evidence {key}: {result}")
        cleaned = result.get("cleaned")
        require(type(cleaned) is int and cleaned == 1, f"{phase}: expected exactly one retirement: {result}")
        reports[phase] = result
    (work / "verification.json").write_text(json.dumps(reports, indent=2) + "\n", encoding="utf-8")
    print("Android x86_64 emulator: authored probe passed before attach, attached, and after detach")


if __name__ == "__main__":
    try:
        verify(Path(sys.argv[1]))
    except (OSError, ValueError, UnicodeError) as error:
        sys.exit(str(error))
