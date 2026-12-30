# Private, disposable packaging proof. No redistribution artifact is produced.
param([Parameter(Mandatory)][string]$StageArchive, [string]$Source = $PSScriptRoot)
$ErrorActionPreference = 'Stop'
function Invoke-Checked {
    param($tool)
    & $tool @args
    if ($LASTEXITCODE -ne 0) { throw "$tool failed ($LASTEXITCODE)" }
}
$root = Join-Path ([IO.Path]::GetTempPath()) ("scpp tools " + [guid]::NewGuid())
$oldPath, $oldLib, $oldInclude = $env:PATH, $env:LIB, $env:INCLUDE
$stage = Join-Path $root 'stage'
$tools = Join-Path $stage 'tools\win64'
$records = Join-Path $stage 'notices\php'
New-Item -ItemType Directory -Path $tools, $records | Out-Null
Push-Location $root
try {
    Copy-Item -LiteralPath $StageArchive -Destination 'sdk.tar'
    Invoke-Checked tar.exe -xf sdk.tar -C $stage
    $php = Split-Path (Get-Command php.exe).Source
    $vswhere = "${env:ProgramFiles(x86)}\Microsoft Visual Studio\Installer\vswhere.exe"
    $vs = Invoke-Checked $vswhere -latest -products '*' -requires Microsoft.VisualStudio.Component.VC.Tools.x86.x64 -property installationPath
    $runtime = Get-ChildItem "$vs\VC\Redist\MSVC\*\x64\Microsoft.VC*.CRT\vcruntime140.dll" |
        Sort-Object { [version]$_.VersionInfo.FileVersion } -Descending | Select-Object -First 1
    if (!$runtime) { throw 'Missing local Visual C++ x64 redist' }
    Copy-Item -LiteralPath $runtime.FullName -Destination $tools
    foreach ($name in 'php.exe', 'php8ts.dll') { Copy-Item -LiteralPath "$php\$name" -Destination $tools }
    foreach ($name in 'license.txt', 'readme-redist-bins.txt') { Copy-Item -LiteralPath "$php\$name" -Destination $records }
    foreach ($name in 'clang.exe', 'lld-link.exe', 'llvm-ar.exe', 'ninja.exe') {
        Copy-Item -LiteralPath (Get-Command $name).Source -Destination $tools
    }
    Copy-Item -LiteralPath "$Source\scpp.cmd" -Destination $stage
    $readobj = (Get-Command llvm-readobj.exe).Source
    foreach ($file in Get-ChildItem $tools -File) {
        $imports = (Invoke-Checked $readobj --coff-imports $file.FullName | Select-String '^  Name: ' |
            ForEach-Object { $_.Line.Substring(8) } | Where-Object { $_ -notmatch '^api-ms-' }) -join ' '
        "$($file.Name) $($file.Length) $((Get-FileHash $file.FullName).Hash) $imports"
    }
    $env:PATH = "$env:SystemRoot\System32"
    $env:LIB = $null
    $env:INCLUDE = $null
    $env:PATH = "$tools;$env:PATH"
    Invoke-Checked "$tools\php.exe" -n -r 'echo PHP_VERSION, PHP_EOL, implode(chr(32), get_loaded_extensions()), PHP_EOL;'
    Invoke-Checked "$tools\php.exe" -n "$stage\compiler\metadata\publish.php" "$stage\compiler\generated"
    Invoke-Checked "$tools\php.exe" -n "$stage\publish_text.php"
    Invoke-Checked "$tools\php.exe" -n "$stage\publish_text_archive.php" "$root\archive" -O2
    $env:PATH = "$env:SystemRoot\System32"
    $sdk = Join-Path $root 'relocated sdk'
    Move-Item -LiteralPath $stage -Destination $sdk
    $scpp = "$sdk\scpp.cmd"
    $app = "$root\fresh app"
    Invoke-Checked $scpp doctor
    Invoke-Checked $scpp new $app
    [IO.File]::WriteAllText("$app\main.phs", 'echo "relocated"; return 0;')
    Invoke-Checked $scpp build $app
    if ((Invoke-Checked $scpp run $app) -cne 'relocated') { throw 'Unexpected SDK result' }
    Invoke-Checked $scpp test $app
    $program = "$app\build\debug\fresh app.exe"
    $imports = Invoke-Checked $readobj --coff-imports $program | Select-String '^  Name: '
    if (($imports -join '') -ine '  Name: KERNEL32.dll') { throw "Unexpected application imports $imports" }
    Move-Item -LiteralPath $sdk -Destination "$root\retired"
    if ((Invoke-Checked $program) -cne 'relocated') { throw 'Application needs the SDK' }
    'PASS relocated SDK, PHP -n, no third-party PATH tools, System32-only standalone program'
} finally {
    $env:PATH, $env:LIB, $env:INCLUDE = $oldPath, $oldLib, $oldInclude
    Pop-Location
    Remove-Item -LiteralPath $root -Recurse -Force
}
