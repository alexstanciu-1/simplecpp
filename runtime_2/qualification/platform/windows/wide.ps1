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
    Invoke-Checked clang @flags -Wno-unused-command-line-argument -fsyntax-only "$windows\io_abi.c"
    $inputBytes = [byte[]](65, 0, 13, 10, 26, 10, 195, 169, 0)
    [IO.File]::WriteAllBytes("$root\input.bin", $inputBytes)
    $pairs = @(@{file="$windows\file.c"; stdio="$windows\stdio.c"})
    if ($env:SCPP_PROBE_FILE_OBJECT -and $env:SCPP_PROBE_STDIO_OBJECT) {
        $pairs += @{file=$env:SCPP_PROBE_FILE_OBJECT; stdio=$env:SCPP_PROBE_STDIO_OBJECT}
    }
    foreach ($pair in $pairs) {
        Invoke-Checked clang @flags "$PSScriptRoot\io_check.c" $pair.file $pair.stdio -o io.exe
        & cmd.exe /d /c 'io.exe <input.bin >output.bin 2>error.bin'
        if ($LASTEXITCODE -ne 0) { throw "Stream check failed ($LASTEXITCODE) $(Get-Content error.bin)" }
        foreach ($file in 'output.bin', 'error.bin') {
            if (([IO.File]::ReadAllBytes("$root\$file") -join ',') -ne ($inputBytes -join ',')) {
                throw "Changed bytes in $file"
            }
        }
        'PASS borrowed binary stdin/out/err, 15 modes, sparse offsets, EOF, aliases and cleanup'
    }
    $endpoint = "$windows\unix_endpoint.c"
    Invoke-Checked clang @flags -Wno-unused-command-line-argument -O1 -fvisibility=hidden -S -emit-llvm $endpoint -o endpoint.ll
    foreach ($source in $endpoint, 'endpoint.ll') {
        Invoke-Checked clang @flags "$PSScriptRoot\unix_check.c" $source -lws2_32 -ladvapi32 -o endpoint.exe
        Invoke-Checked .\endpoint.exe
    }
    Invoke-Checked clang @flags "-I$windows" "$PSScriptRoot\unix_failure.c" -lws2_32 -ladvapi32 -o unix-failure.exe
    Invoke-Checked .\unix-failure.exe
    Invoke-Checked clang @flags "$PSScriptRoot\child_check.c" "$windows\child.c" -o child-check.exe
    Invoke-Checked .\child-check.exe
    Invoke-Checked clang @flags "-I$windows" "$PSScriptRoot\child_failure_check.c" -o child-failure.exe
    Invoke-Checked .\child-failure.exe
} finally {
    Pop-Location
    Remove-Item -LiteralPath $root -Recurse -Force
}
