# Observe the private PHP loader with no user profile, developer prompt or PHP configuration.
$ErrorActionPreference = 'Stop'
$start = [Diagnostics.ProcessStartInfo]::new()
$start.FileName = Join-Path $pwd 'php.exe'
$start.WorkingDirectory = $env:TEMP
$start.Arguments = '-n -r "echo 1; fgets(STDIN);"'
$start.UseShellExecute = $false
$start.RedirectStandardInput = $start.RedirectStandardOutput = $true
$child = [Diagnostics.Process]::Start($start)
try {
    if ($child.StandardOutput.Read() -ne 49) { throw 'PHP handshake failed' }
    $child.Refresh()
    $loaded = @($child.Modules | ForEach-Object FileName)
    $local = @('php.exe','php8ts.dll','vcruntime140.dll' | ForEach-Object {Join-Path $pwd $_})
    foreach ($path in $local) {
        if ($path -notin $loaded) { throw "Expected package-local PHP image $path" }
    }
    foreach ($path in $loaded) {
        if ($path -notin $local -and (!$path.StartsWith("$env:SystemRoot\", [StringComparison]::OrdinalIgnoreCase) -or
                (Split-Path -Leaf $path) -match '^(msvcp14|vcruntime14)')) { throw "Unexpected PHP dependency $path" }
    }
    $child.StandardInput.Close()
    if (!$child.WaitForExit(5000) -or $child.ExitCode -ne 0) { throw 'PHP failed to exit' }
    "PASS PHP loaded app-local php8ts.dll and vcruntime140.dll, $($loaded.Count - $local.Count) Windows images"
} finally {
    if (!$child.HasExited) { $child.Kill(); $child.WaitForExit() }
    $child.Dispose()
}
