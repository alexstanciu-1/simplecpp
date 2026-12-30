# Run from a native x64 VS developer prompt with clang and lld-link on PATH.
$ErrorActionPreference = 'Stop'
$root = Join-Path ([IO.Path]::GetTempPath()) ("scpp wide " + [guid]::NewGuid())
New-Item -ItemType Directory -Path $root | Out-Null
function Invoke-Checked {
    param($tool)
    & $tool @args
    if ($LASTEXITCODE -ne 0) { throw "$tool failed ($LASTEXITCODE)" }
}
Push-Location $root
try {
    $windows = Join-Path $PSScriptRoot '..\..\..\platform\windows'
    $flags = @('--target=x86_64-pc-windows-msvc19.33.0', '-march=x86-64-v2', '-O2', '-std=c17', '-Wall', '-Wextra', '-Werror', '-fuse-ld=lld')
    $sources = @("$windows\rss.c")
    if ($env:SCPP_PROBE_RSS_OBJECT) { $sources += $env:SCPP_PROBE_RSS_OBJECT }
    foreach ($source in $sources) {
        Invoke-Checked clang @flags "$PSScriptRoot\rss_check.c" $source -o rss.exe
        Invoke-Checked .\rss.exe
    }
} finally {
    Pop-Location
    Remove-Item -LiteralPath $root -Recurse -Force
}
