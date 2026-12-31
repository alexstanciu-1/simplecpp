# Native consumer replay. Run in Windows PowerShell with a private pack and
# the three x64 library directories. No source tree or test interpreter needed.
param(
    [Parameter(Mandatory,ParameterSetName='Explicit')][string]$Sdk,
    [Parameter(Mandatory,ParameterSetName='Explicit')][string]$VCLib,
    [Parameter(Mandatory,ParameterSetName='Explicit')][string]$UCRTLib,
    [Parameter(Mandatory,ParameterSetName='Explicit')][string]$UMLib,
    [Parameter(Mandatory,ParameterSetName='Kit')][string]$Kit,
    [Parameter(ParameterSetName='Kit')][switch]$RequireCleanGuest,
    [switch]$WithoutBrowser
)
$ErrorActionPreference = 'Stop'
if ($Kit) {
    $Kit = (Resolve-Path -LiteralPath $Kit).Path
    $trial = Get-Content -LiteralPath "$Kit\trial.json" -Raw | ConvertFrom-Json
    $Sdk = Join-Path $Kit 'SDK'
    $VCLib = $UCRTLib = $UMLib = Join-Path $Kit 'libs'
    if ($trial.format -ne 'scpp-private-consumer-v1' -or
        (Get-FileHash -LiteralPath "$Sdk\host-tools\manifest.json").Hash -ne $trial.manifest) {
        throw 'Mismatched private host trial'
    }
}
$tools = @('php.exe','clang.exe','lld-link.exe','llvm-ar.exe','ninja.exe','vswhere.exe','cl.exe','link.exe','rc.exe','python.exe')
if ($RequireCleanGuest) {
    if (![Environment]::Is64BitProcess -or $env:PROCESSOR_ARCHITECTURE -ne 'AMD64') {
        throw 'Expected native x64 Windows PowerShell'
    }
    $os = Get-CimInstance -ClassName Win32_OperatingSystem
    if ($os.ProductType -ne 1 -or [int]$os.BuildNumber -lt 22000) {
        throw 'Expected a Windows 11 desktop guest'
    }
    $vcRuntime = Test-Path -LiteralPath "$env:SystemRoot\System32\vcruntime140.dll"
    "Guest $($os.Caption) $($os.Version), Windows PowerShell $($PSVersionTable.PSVersion), system VC runtime present=$vcRuntime"

    if ((Test-Path "${env:ProgramFiles(x86)}\Microsoft Visual Studio\Installer\vswhere.exe") -or
        (Test-Path "${env:ProgramFiles(x86)}\Windows Kits\10\Lib") -or $env:LIB -or $env:INCLUDE) {
        throw 'Expected a guest without a developer installation'
    }
    foreach ($name in $tools) {
        if (Get-Command $name -CommandType Application -ErrorAction SilentlyContinue) { throw "Guest exposes $name" }
    }
    if (Get-NetAdapter | Where-Object Status -eq 'Up') { throw 'Expected offline guest networking' }
    "Guest Windows build $([Environment]::OSVersion.Version), no active network adapters or developer tools"
}
$Sdk = (Resolve-Path -LiteralPath $Sdk).Path
$launcher = Join-Path $Sdk 'scpp.cmd'
$manifest = Get-Content -LiteralPath "$Sdk\host-tools\manifest.json" -Raw | ConvertFrom-Json
if ($manifest.format -ne 'scpp-windows-host-tools-v1' -or $manifest.target -ne 'windows-x86_64') {
    throw 'Expected a private Windows x64 host pack'
}
$wide = $manifest.profile -eq 'wide'
$work = Join-Path ([IO.Path]::GetTempPath()) ('scpp consumer ' + [guid]::NewGuid().ToString('N').Substring(0,8))
$overrides = @('PATH','LIB','LIBPATH','INCLUDE','VCToolsInstallDir','VSINSTALLDIR','VCINSTALLDIR',
    'WindowsSdkDir','WindowsSDKVersion','ProgramFiles(x86)','TEMP','TMP','WEBVIEW2_BROWSER_EXECUTABLE_FOLDER',
    'WEBVIEW2_USER_DATA_FOLDER','WEBVIEW2_ADDITIONAL_BROWSER_ARGUMENTS')
$prior = @{}
foreach ($name in $overrides) { $prior[$name] = [Environment]::GetEnvironmentVariable($name, 'Process') }

function Invoke-Checked {
    param([string]$Program)
    $out = & $Program @args
    if ($LASTEXITCODE -ne 0) { throw "$Program $args failed ($LASTEXITCODE)" }
    return $out
}
function Require-Output {
    param([string]$Expected, [string]$Program)
    $actual = Invoke-Checked $Program @args
    if ($actual -cne $Expected) { throw "Expected '$Expected', received '$actual'" }
}
function Write-Source {
    param([string]$Name, [string]$Text)
    [IO.File]::WriteAllText((Join-Path $work $Name), $Text, [Text.UTF8Encoding]::new($false))
}
function Copy-Library {
    param([string]$From, [string]$Name)
    if ($Name -notmatch '^[A-Za-z0-9_]+\.lib$') { throw "Invalid library name $Name" }
    $source = Join-Path $From $Name
    $dest = Join-Path $libs $Name
    Copy-Item -LiteralPath $source -Destination $dest
    $digest = (Get-FileHash -LiteralPath $source).Hash
    if ((Get-FileHash -LiteralPath $dest).Hash -ne $digest) { throw "Copy failed for $Name" }
    if ($Kit -and $trial.libraries.$Name -ne $digest) { throw "Mismatched private trial library $Name" }
    $pins[$Name] = $digest
}

$libs = Join-Path $work 'explicit libs'
$cache = Join-Path $work 'browser data'
$pins = [ordered]@{}
New-Item -ItemType Directory -Path $work, $libs, $cache | Out-Null
Push-Location $work
try {
    foreach ($name in 'libcmt.lib','oldnames.lib','libvcruntime.lib') { Copy-Library $VCLib $name }
    Copy-Library $UCRTLib 'libucrt.lib'
    $imports = @('kernel32.lib','uuid.lib')
    if ($wide) {
        foreach ($service in $manifest.external.provider_imports.PSObject.Properties) { $imports += $service.Value }
    }
    foreach ($name in ($imports | Sort-Object -Unique)) { Copy-Library $UMLib $name }
    foreach ($name in $overrides) { [Environment]::SetEnvironmentVariable($name, $null, 'Process') }
    $env:PATH = "$env:SystemRoot\System32"
    $env:LIB = $libs
    ${env:ProgramFiles(x86)} = Join-Path $work 'no installer'
    $env:TMP = $env:TEMP = $cache
    $env:WEBVIEW2_ADDITIONAL_BROWSER_ARGUMENTS = '--disable-background-networking --no-first-run'
    foreach ($name in $tools) {
        if (Get-Command $name -CommandType Application -ErrorAction SilentlyContinue) { throw "Unexpected ambient $name" }
    }
    if ($Kit -and ($trial.profile -ne $manifest.profile -or
        @($trial.libraries.PSObject.Properties).Count -ne $pins.Count)) { throw 'Unexpected trial library selection' }
    $targets = Invoke-Checked $launcher targets
    if ($targets -notmatch '^windows-x86_64 ') { throw "Unexpected desktop target list $targets" }
    $doctor = Invoke-Checked $launcher doctor
    if (($doctor -join ' ').Replace('/', '\') -notlike "*$Sdk\host-tools\bin\clang.exe*") { throw "Unexpected toolchain $doctor" }
    Invoke-Checked $launcher new app | Out-Null
    Write-Source 'app\main.phs' @'
$path string = "";
take($path, $found) = getenv("PATH");
if (!$found) return 1;
echo $path;
'@
    foreach ($name in 'libcmt.lib','libucrt.lib','kernel32.lib') {
        $path = Join-Path $libs $name
        Move-Item -LiteralPath $path -Destination "$path.saved"
        try {
            $ErrorActionPreference = 'Continue'
            $diagnostic = & $launcher build app 2>&1
            if ($LASTEXITCODE -eq 0 -or ($diagnostic -join ' ') -notlike "*Missing x64 MSVC or Windows SDK startup library: $name*") {
                throw "Unexpected startup failure $diagnostic"
            }
        } finally {
            $ErrorActionPreference = 'Stop'
            Move-Item -LiteralPath "$path.saved" -Destination $path
        }
    }
    'PASS refused missing VC, UCRT and Windows SDK libraries without ambient fallback'
    Require-Output $env:PATH $launcher run app
    Invoke-Checked $launcher test app | Out-Null
    $control = Invoke-Checked $launcher build app --release
    Require-Output $env:PATH $control
    "PASS $($manifest.profile) System32-only PATH, no vswhere, $($pins.Count) explicit libraries, Debug and Release"
    $pins | ConvertTo-Json -Compress

    New-Item -ItemType Directory -Path 'capability' | Out-Null
    Write-Source 'capability\module.json' '{"name":"capability","general_api":true,"sources":["main.phs"],"dependencies":{"runtime":{"modules":["platform"]}}}'
    $state = if ($wide) { 'NeedsHost' } else { 'NotInSdk' }
    Write-Source 'capability\main.phs' ('if (capability_status(RuntimeCapability::WebView) !== RuntimeCapabilityStatus::' + $state + ') return 1; echo "ok";')
    $unlinked = Invoke-Checked $launcher build capability
    Require-Output 'ok' $unlinked
    "PASS unlinked $state"
    if ($wide) {
        New-Item -ItemType Directory -Path 'view','empty runtime','custom profile' | Out-Null
        Write-Source 'view\module.json' '{"name":"view","general_api":true,"sources":["main.phs"],"dependencies":{"runtime":{"modules":["platform","numeric","datetime","json","regex","filesystem","io","process","curl","mysqli","ui","webview","fcgi"]}}}'
        Write-Source 'view\main.phs' @'
$app ui_app = ui_app_create();
$window ui_window = ui_window_create($app, "Offline", 120, 80);
if (capability_status(RuntimeCapability::WebView) === RuntimeCapabilityStatus::Unavailable) {
    if (is_success(webview_create($window))) return 1;
    if (capability_status(RuntimeCapability::WebView) !== RuntimeCapabilityStatus::Unavailable) return 2;
    ui_app_exit($app);
    echo "unavailable";
    return 0;
}
if (capability_status(RuntimeCapability::WebView) !== RuntimeCapabilityStatus::NeedsHost) return 3;
$view webview = webview_create($window);
if (capability_status(RuntimeCapability::WebView) !== RuntimeCapabilityStatus::Available) return 4;
webview_close($view);
if (capability_status(RuntimeCapability::WebView) !== RuntimeCapabilityStatus::NeedsHost) return 5;
ui_app_exit($app);
echo "detached";
'@
        $import = Join-Path $libs 'normaliz.lib'
        $saved = Join-Path $libs 'normaliz.saved'
        Move-Item -LiteralPath $import -Destination $saved
        try {
            $ErrorActionPreference = 'Continue'
            $diagnostic = & $launcher build view --release 2>&1
            if ($LASTEXITCODE -eq 0 -or ($diagnostic -join ' ') -notmatch 'Missing SDK import library: normaliz.lib') {
                throw "Unexpected missing provider library result $diagnostic"
            }
        } finally {
            $ErrorActionPreference = 'Stop'
            Move-Item -LiteralPath $saved -Destination $import
        }
        $view = Invoke-Checked $launcher build view --release
        if (!(Test-Path -LiteralPath (Join-Path (Split-Path $view) 'libmariadb.dll'))) { throw 'Missing packaged Connector/C' }
        'PASS all Wide modules, refused missing local provider import and recovered'
        $env:WEBVIEW2_BROWSER_EXECUTABLE_FOLDER = Join-Path $work 'empty runtime'
        Require-Output 'ok' $unlinked
        Require-Output 'unavailable' $view
        $env:WEBVIEW2_BROWSER_EXECUTABLE_FOLDER = $null
        if ($WithoutBrowser) {
            Require-Output 'unavailable' $view
            'PASS linked provider without installed engine'
        } else {
            New-Item -ItemType Directory -Path "$cache\SimpleCpp-WebView2-existing" | Out-Null
            $id = 'scpp-cache-' + [guid]::NewGuid().ToString('N')
            $watch = [IO.FileSystemWatcher]::new($cache, 'SimpleCpp-WebView2-*')
            $watch.NotifyFilter = [IO.NotifyFilters]::DirectoryName
            Register-ObjectEvent -InputObject $watch -EventName Created -SourceIdentifier $id | Out-Null
            $watch.EnableRaisingEvents = $true
            $previous = ''
            try {
                foreach ($run in 1,2) {
                    Require-Output 'detached' $view
                    $event = Wait-Event -SourceIdentifier $id -Timeout 3
                    $name = $event.SourceEventArgs.Name
                    if (!$name -or $previous -eq $name) { throw 'Expected a new private browser cache' }
                    Remove-Event -EventIdentifier $event.EventIdentifier
                    $previous = $name
                    $left = @(Get-ChildItem -LiteralPath $cache -Directory -Filter 'SimpleCpp-WebView2-*')
                    if ($left.Count -ne 1 -or $left[0].Name -ne 'SimpleCpp-WebView2-existing') { throw "Browser cache ownership failure $left" }
                }
            } finally {
                Unregister-Event -SourceIdentifier $id
                $watch.Dispose()
            }
            $env:WEBVIEW2_USER_DATA_FOLDER = Join-Path $work 'custom profile'
            Write-Source 'custom profile\preserve.txt' 'untouched'
            Require-Output 'detached' $view
            if ((Get-Content 'custom profile\preserve.txt' -Raw) -cne 'untouched') { throw 'Profile override changed' }
            'PASS missing fixed runtime, normal attach, repeated cache retirement, preserved override'
        }
    }
} finally {
    Pop-Location
    foreach ($name in $overrides) { [Environment]::SetEnvironmentVariable($name, $prior[$name], 'Process') }
    for ($i = 0; $i -lt 50; ++$i) {
        try {
            Remove-Item -LiteralPath $work -Recurse -Force -ErrorAction Stop
            break
        } catch {
            if ($i -eq 49) { throw }
            Start-Sleep -Milliseconds 100
        }
    }
}
