# Application guest. All build products must already have been staged.
param([string]$TrialRoot = $PSScriptRoot)
$ErrorActionPreference = 'Stop'
if (![Environment]::Is64BitProcess) { throw 'Expected x64 Windows PowerShell' }
$trial = Get-Content -Raw -LiteralPath "$TrialRoot\trial.json" | ConvertFrom-Json
if ($trial.profile -notin 'core','wide') { throw 'Unexpected application trial' }
$wide = $trial.profile -eq 'wide'
$files = @('program.exe')
$expected = 'symbol=A+B' + [char]0 + '{"symbol":"A B"}'
if ($wide) {
    $files += 'libmariadb.dll'
    $expected += 'offline|checkedwide selection verified'
}
$base = Join-Path ([IO.Path]::GetTempPath()) ('standalone ' + [guid]::NewGuid().ToString('N'))
$cache = Join-Path $base 'temp'
New-Item -ItemType Directory -Path $cache | Out-Null
try {
    foreach ($mode in 'debug','release') {
        $app = Join-Path $base "blank application $mode"
        New-Item -ItemType Directory -Path $app | Out-Null
        foreach ($name in $files) {
            Copy-Item -LiteralPath "$TrialRoot\$mode\$name" -Destination $app
            if ((Get-FileHash -LiteralPath "$app\$name").Hash -ne $trial.files.$mode.$name) { throw "Changed $name" }
        }
        $info = [Diagnostics.ProcessStartInfo]::new()
        $info.UseShellExecute = $false
        $info.WorkingDirectory = $app
        $info.FileName = "$app\program.exe"
        $info.Arguments = 'scpp-absent-' + [guid]::NewGuid().ToString('N')
        $info.RedirectStandardOutput = $info.RedirectStandardError = $true
        $envs = $info.EnvironmentVariables
        $envs.Clear()
        $envs['SystemRoot'] = $envs['windir'] = $env:SystemRoot
        $envs['PATH'] = "$env:SystemRoot\System32"
        $envs['TEMP'] = $envs['TMP'] = $cache
        $envs['WEBVIEW2_ADDITIONAL_BROWSER_ARGUMENTS'] = '--disable-background-networking --no-first-run'
        $child = [Diagnostics.Process]::Start($info)
        try {
            $stdout = $child.StandardOutput.ReadToEndAsync()
            $stderr = $child.StandardError.ReadToEndAsync()
            $clock = [Diagnostics.Stopwatch]::StartNew()
            while (!(Test-Path -LiteralPath "$app\ready")) {
                if ($child.HasExited) { throw "Early exit $($child.ExitCode) $($stderr.Result)" }
                if ($clock.Elapsed.TotalSeconds -gt 30) { throw 'No application handshake' }
                Start-Sleep -Milliseconds 10
            }
            $child.Refresh()
            $images = @($child.Modules | ForEach-Object FileName)
            foreach ($name in $files) {
                if ($images -notcontains "$app\$name") { throw "Expected loaded application image $name" }
            }
            $roots = foreach ($folder in 'ProgramFilesX86','ProgramFiles','LocalApplicationData') {
                $edge = Join-Path ([Environment]::GetFolderPath($folder)) 'Microsoft\EdgeWebView\Application'
                [regex]::Escape($edge)
            }
            $engine = '^(?:' + ($roots -join '|') + ')\\\d+\.\d+\.\d+\.\d+\\EBWebView\\x64\\EmbeddedBrowserWebView\.dll$'
            $browser = 0
            foreach ($image in $images) {
                if ($wide -and $image -match $engine) {
                    ++$browser
                    continue
                }
                if (!$image.StartsWith("$env:SystemRoot\", [StringComparison]::OrdinalIgnoreCase) -and
                    $image -notin @($files | ForEach-Object { "$app\$_" })) { throw "Unexpected loaded image $image" }
            }
            if ($wide -and $browser -ne 1) { throw 'Expected the installed WebView2 runtime' }
            [IO.File]::WriteAllText("$app\resume", 'ok')
            if (!$child.WaitForExit(5000) -or $child.ExitCode -ne 0 -or ![string]::Equals($stdout.Result, $expected, [StringComparison]::Ordinal) -or $stderr.Result) {
                throw "Unexpected application result $($child.ExitCode) $($stdout.Result) $($stderr.Result)"
            }
            if (Test-Path -LiteralPath "$app\sample.bin") { throw 'Application left sample data' }
            "PASS $($trial.profile) $mode, application=$($files.Count) Windows=$($images.Count - $files.Count - $browser) browser=$browser"
        } finally {
            if (!$child.HasExited) { $child.Kill(); $child.WaitForExit() }
            $child.Dispose()
        }
    }
} finally {
    for ($retry = 0; $retry -lt 50; ++$retry) {
        try {
            Remove-Item -LiteralPath $base -Recurse -Force
            break
        } catch {
            if ($retry -eq 49) { throw }
            Start-Sleep -Milliseconds 100
        }
    }
}
