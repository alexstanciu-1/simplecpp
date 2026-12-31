# Run from native Windows PowerShell with LLVM, VS C++ tools and Windows SDK installed.
$ErrorActionPreference = 'Stop'
$root = Join-Path ([IO.Path]::GetTempPath()) ("scpp windows " + [guid]::NewGuid())
New-Item -ItemType Directory -Path $root | Out-Null
function Invoke-Checked {
    param($tool)
    & $tool @args
    if ($LASTEXITCODE -ne 0) { throw "$tool failed ($LASTEXITCODE)" }
}
$oldInclude, $oldLib = $env:INCLUDE, $env:LIB
Push-Location $root
try {
    $vswhere = "${env:ProgramFiles(x86)}\Microsoft Visual Studio\Installer\vswhere.exe"
    $vs = Invoke-Checked $vswhere -latest -products '*' -requires Microsoft.VisualStudio.Component.VC.Tools.x86.x64 -property installationPath
    $dev = Join-Path $vs 'Common7\Tools\VsDevCmd.bat'
    $settings = Invoke-Checked cmd.exe /d /c "call `"$dev`" -no_logo -arch=x64 -host_arch=x64 && set"
    foreach ($line in $settings) {
        if ($line -match '^(INCLUDE|LIB)=(.*)$') { Set-Item "Env:$($Matches[1])" $Matches[2] }
        if ($line -match '^(VCToolsVersion|WindowsSDKVersion)=') { $line }
    }
    foreach ($file in 'provider.c', 'caller.ll', 'filesystem.c', 'stamp_check.c', 'file_check.c', 'status_check.c', 'mutation_check.c') {
        Copy-Item -LiteralPath (Join-Path $PSScriptRoot $file) -Destination $root
    }
    $windows = Join-Path $PSScriptRoot '..\..\..\platform\windows'
    foreach ($file in 'path.h', 'file_handle.h', 'stamp.c', 'file.c', 'mutation.c') {
        Copy-Item -LiteralPath (Join-Path $windows $file) -Destination $root
    }
    Get-CimInstance Win32_OperatingSystem | Select-Object Caption, Version, BuildNumber | Format-List
    Invoke-Checked clang --version
    Invoke-Checked lld-link --version
    $flags = @('--target=x86_64-pc-windows-msvc19.33.0', '-march=x86-64-v2', '-O2', '-Werror')
    Invoke-Checked clang @flags -S -emit-llvm provider.c -o provider.ll
    $ir = Get-Content provider.ll
    $ir | Select-String '^target |"target-cpu"'
    if (!($ir -match '"target-cpu"="x86-64-v2"')) { throw 'Incorrect CPU baseline' }
    $target = $ir -match "^target (triple|datalayout) ="
    if (!($target -match "x86_64-pc-windows-msvc") -or !($target -match "e-m:w-")) { throw "Incorrect ABI" }
    (Get-Content caller.ll) -replace "^; TARGET$", ($target -join "`n") | Set-Content caller.ll -Encoding Ascii
    Invoke-Checked clang @flags -c provider.c filesystem.c caller.ll
    Invoke-Checked llvm-ar rcs provider.lib provider.o filesystem.o
    Invoke-Checked clang @flags -fuse-ld=lld caller.o provider.lib -o check.exe
    $pe = Invoke-Checked llvm-readobj --file-headers --coff-imports check.exe
    $pe | Select-String 'Machine:|^  Name:|SubsystemVersion:'
    if (!($pe -match 'IMAGE_FILE_MACHINE_AMD64')) { throw 'Incorrect target' }
    Invoke-Checked .\check.exe
    Invoke-Checked clang @flags -std=c17 -Wall -Wextra -c stamp.c -o stamp.o
    $stamps = @('stamp.o')
    if ($env:SCPP_PROBE_STAMP_OBJECT) {
        Copy-Item -LiteralPath $env:SCPP_PROBE_STAMP_OBJECT -Destination "$root\stamp-cross.o"
        $stamps += 'stamp-cross.o'
    }
    foreach ($object in $stamps) {
        Invoke-Checked clang @flags -fuse-ld=lld stamp_check.c $object -o stamp.exe
        Invoke-Checked .\stamp.exe
        Invoke-Checked clang @flags -Wall -Wextra -fuse-ld=lld status_check.c $object -o status.exe
        Invoke-Checked cmd.exe /d /c 'mklink /J junction status-dir'
        Invoke-Checked .\status.exe
    }
    Invoke-Checked clang @flags -std=c17 -Wall -Wextra -c file.c -o file.o
    $files = @('file.o')
    if ($env:SCPP_PROBE_FILE_OBJECT) {
        Copy-Item -LiteralPath $env:SCPP_PROBE_FILE_OBJECT -Destination "$root\file-cross.o"
        $files += 'file-cross.o'
    }
    foreach ($object in $files) {
        Invoke-Checked clang @flags -fuse-ld=lld file_check.c $object -o file.exe
        Invoke-Checked .\file.exe
    }
    Invoke-Checked clang @flags -std=c17 -Wall -Wextra -c mutation.c -o mutation.o
    $mutations = @('mutation.o')
    if ($env:SCPP_PROBE_MUTATION_OBJECT) {
        Copy-Item -LiteralPath $env:SCPP_PROBE_MUTATION_OBJECT -Destination "$root\mutation-cross.o"
        $mutations += 'mutation-cross.o'
    }
    foreach ($object in $mutations) {
        Invoke-Checked clang @flags -fuse-ld=lld mutation_check.c $object -o mutation.exe
        Invoke-Checked .\mutation.exe
    }
    foreach ($unit in 'scan', 'stage', 'realpath') {
        Copy-Item -LiteralPath (Join-Path $windows "$unit.c") -Destination $root
        Invoke-Checked clang @flags -std=c17 -Wall -Wextra -c "$unit.c" -o "$unit.o"
    }
    Copy-Item -LiteralPath (Join-Path $PSScriptRoot 'directory_check.c') -Destination $root
    $directories = @('native')
    if ($env:SCPP_PROBE_DIRECTORY_OBJECTS) { $directories += 'cross' }
    foreach ($variant in $directories) {
        $inputs = @()
        foreach ($unit in 'scan', 'stage', 'realpath', 'mutation') {
            if ($variant -eq 'cross') {
                Copy-Item -LiteralPath (Join-Path $env:SCPP_PROBE_DIRECTORY_OBJECTS "$unit.o") -Destination "$root\$unit-wsl.o"
                $inputs += "$unit-wsl.o"
            } else { $inputs += "$unit.o" }
        }
        Invoke-Checked clang @flags -std=c17 -Wall -Wextra -fuse-ld=lld directory_check.c @inputs -o directory.exe
        Invoke-Checked cmd.exe /d /c 'mklink /J view names'
        Invoke-Checked .\directory.exe
    }
    Copy-Item -LiteralPath (Join-Path $PSScriptRoot 'scan_failure.c') -Destination $root
    Invoke-Checked clang @flags -std=c17 -Wall -Wextra -fuse-ld=lld scan_failure.c -o scan-failure.exe
    Invoke-Checked .\scan-failure.exe
    Copy-Item -LiteralPath (Join-Path $PSScriptRoot 'stage_collision.c') -Destination $root
    Invoke-Checked clang @flags -std=c17 -Wall -Wextra -fuse-ld=lld stage_collision.c -o collision.exe
    Invoke-Checked .\collision.exe
    Copy-Item -LiteralPath (Join-Path $windows 'snapshot.c') -Destination $root
    foreach ($file in 'snapshot_check.c', 'snapshot_failure.c', 'lock_check.c', 'lock_failure.c') {
        Copy-Item -LiteralPath (Join-Path $PSScriptRoot $file) -Destination $root
    }
    Invoke-Checked clang @flags -std=c17 -Wall -Wextra -c snapshot.c -o snapshot.o
    $snapshots = @('snapshot.o')
    if ($env:SCPP_PROBE_SNAPSHOT_OBJECT) {
        Copy-Item -LiteralPath $env:SCPP_PROBE_SNAPSHOT_OBJECT -Destination "$root\snapshot-cross.o"
        $snapshots += 'snapshot-cross.o'
    }
    foreach ($object in $snapshots) {
        Invoke-Checked clang @flags -std=c17 -Wall -Wextra -fuse-ld=lld snapshot_check.c $object -o snapshot.exe
        Invoke-Checked .\snapshot.exe
        Invoke-Checked clang @flags -std=c17 -Wall -Wextra -fuse-ld=lld lock_check.c $object -o lock-check.exe
        Invoke-Checked .\lock-check.exe
    }
    Invoke-Checked clang @flags -std=c17 -Wall -Wextra -fuse-ld=lld snapshot_failure.c -o fail-transfer.exe
    Invoke-Checked .\fail-transfer.exe
    Invoke-Checked clang @flags -std=c17 -Wall -Wextra -fuse-ld=lld lock_failure.c -o fail-unlock.exe
    Invoke-Checked .\fail-unlock.exe
    $provider = Join-Path $PSScriptRoot '..\..\..\platform\windows\output.c'
    Copy-Item -LiteralPath $provider -Destination $root
    Copy-Item -LiteralPath (Join-Path $PSScriptRoot 'output_check.c') -Destination $root
    Invoke-Checked clang @flags -include windows.h -include stdlib.h -c output.c -o output.o
    $variants = @('output.o')
    if ($env:SCPP_PROBE_OUTPUT_OBJECT) {
        Copy-Item -LiteralPath $env:SCPP_PROBE_OUTPUT_OBJECT -Destination "$root\cross.o"
        $variants += 'cross.o'
    }
    foreach ($object in $variants) {
        Invoke-Checked clang @flags -fuse-ld=lld output_check.c $object -o output.exe
        Invoke-Checked cmd.exe /d /c 'output.exe > stdout.bin 2> stderr.bin'
        $prefix = [byte[]](65, 0, 10, 13, 10, 206, 187)
        $expected = @{'stdout.bin' = '-9223372036854775808'; 'stderr.bin' = '18446744073709551615'}
        foreach ($file in $expected.Keys) {
            $bytes = [IO.File]::ReadAllBytes((Join-Path $root $file))
            $want = $prefix + [Text.Encoding]::ASCII.GetBytes($expected[$file])
            if ([BitConverter]::ToString($bytes) -cne [BitConverter]::ToString($want)) {
                throw "Incorrect redirected bytes from $object in $file"
            }
        }
        "PASS $object redirected bytes, failed handles, retry, signed and unsigned 64-bit decimal"
    }
    foreach ($unit in 'clock', 'workers') {
        Copy-Item -LiteralPath (Join-Path $windows "$unit.c") -Destination $root
        Copy-Item -LiteralPath (Join-Path $PSScriptRoot ("${unit}_check.c")) -Destination $root
        Invoke-Checked clang @flags -std=c17 -Wall -Wextra -c "$unit.c" -o "$unit.o"
        $objects = @("$unit.o")
        if ($env:SCPP_PROBE_CORE_OBJECTS) {
            Copy-Item -LiteralPath (Join-Path $env:SCPP_PROBE_CORE_OBJECTS "$unit.o") -Destination "$root\$unit-cross.o"
            $objects += "$unit-cross.o"
        }
        foreach ($object in $objects) {
            Invoke-Checked clang @flags -std=c17 -Wall -Wextra -fuse-ld=lld "${unit}_check.c" $object -o "$unit.exe"
            $start = [Diagnostics.ProcessStartInfo]::new("$root\$unit.exe")
            $start.UseShellExecute = $false
            $child = [Diagnostics.Process]::Start($start)
            if (!$child.WaitForExit(5000)) {
                $child.Kill()
                $child.WaitForExit()
                throw "$object timed out"
            }
            $status = $child.ExitCode
            $child.Dispose()
            if ($status -ne 0) { throw "$object failed ($status)" }
        }
    }
    Copy-Item -LiteralPath (Join-Path $PSScriptRoot 'core_failure_check.c') -Destination $root
    Invoke-Checked clang @flags -std=c17 -Wall -Wextra -fuse-ld=lld core_failure_check.c -o failure.exe
    Invoke-Checked .\failure.exe
    Copy-Item -LiteralPath (Join-Path $windows 'boxed_number_abi.c') -Destination $root
    Copy-Item -LiteralPath (Join-Path $PSScriptRoot 'number_check.c') -Destination $root
    Copy-Item -LiteralPath (Join-Path $PSScriptRoot 'number.ll') -Destination $root
    $locale = Get-Content -Raw (Join-Path $windows 'json_locale.json') | ConvertFrom-Json
    $binding = $locale.targets.'x86_64-pc-windows-msvc19.33.0'
    $declarations = Get-Content number.ll
    if ($locale.revision -ne 1 -or $binding.numeric_category -ne 4 -or $binding.locale_bytes -ne 8) {
        throw 'Incorrect JSON locale layout'
    }
    foreach ($role in 'json_locale_create', 'json_locale_free', 'json_strtod_l') {
        $symbol, $result, $parameters = $binding.external.$role
        $expected = "declare $result @$symbol($($parameters -join ', '))"
        if ($declarations -cnotcontains $expected) { throw "Missing $expected" }
    }
    Invoke-Checked clang @flags -std=c17 -Wall -Wextra -fsyntax-only boxed_number_abi.c
    Invoke-Checked clang @flags -c number.ll -o number.o
    $decimals = @('number.o')
    if ($env:SCPP_PROBE_NUMBER_OBJECT) {
        Copy-Item -LiteralPath $env:SCPP_PROBE_NUMBER_OBJECT -Destination "$root\number-cross.o"
        $decimals += 'number-cross.o'
    }
    foreach ($object in $decimals) {
        Invoke-Checked clang @flags -std=c17 -Wall -Wextra -fuse-ld=lld number_check.c $object -o number.exe
        Invoke-Checked .\number.exe
    }
    if ($env:SCPP_PROBE_ARCHIVE) {
        $package = $env:SCPP_PROBE_ARCHIVE
        $archive = 'libscpp_embedded_smoke_v1.a'
        foreach ($file in 'manifest.json', 'embedded_smoke.h', $archive) {
            Copy-Item -LiteralPath (Join-Path $package $file) -Destination $root
        }
        $manifest = Get-Content -Raw manifest.json | ConvertFrom-Json
        $hash = (Get-FileHash -Algorithm SHA256 $archive).Hash.ToLowerInvariant()
        if ($manifest.target -cne 'windows-x86_64' -or
            $manifest.triple -cne 'x86_64-pc-windows-msvc19.33.0' -or
            $manifest.object_format -cne 'coff' -or $manifest.archive -cne $archive -or
            $manifest.abi -cnotmatch '^runtime_2-[0-9a-f]{64}$' -or $manifest.sha256 -cne $hash) {
            throw 'Windows Runtime 2 archive manifest mismatch'
        }
        "Archive SHA256 $hash ABI $($manifest.abi)"
        $caller = Join-Path $PSScriptRoot '..\..\mobile\check_host.c'
        Copy-Item -LiteralPath $caller -Destination $root
        Invoke-Checked clang @flags -UNDEBUG -fuse-ld=lld check_host.c $archive -o runtime.exe
        Invoke-Checked .\runtime.exe
    }
    if ($env:SCPP_PROBE_WEBVIEW2) {
        $native = Join-Path $env:SCPP_PROBE_WEBVIEW2 'build\native'
        Copy-Item -LiteralPath (Join-Path $PSScriptRoot 'desktop.c') -Destination $root
        Invoke-Checked clang @flags -fuse-ld=lld -isystem "$native\include" desktop.c "$native\x64\WebView2LoaderStatic.lib" -luser32 -lole32 -ladvapi32 -lshell32 -lversion -o desktop.exe
        Invoke-Checked .\desktop.exe
    }
} finally {
    $env:INCLUDE, $env:LIB = $oldInclude, $oldLib
    Pop-Location
    Remove-Item -LiteralPath $root -Recurse -Force
}
