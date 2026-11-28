# Windows twin of scripts/verity-evidence.sh: finds Git Bash, PHP and Python,
# sets the tools folder and runs the bash script with the same arguments.
#   .\scripts\verity-evidence.ps1 [--quick] [stage ...]
# VERITY_TOOLS defaults to %TEMP%\claude\rng-tools (outside git).
$ErrorActionPreference = 'Stop'
$repo = Split-Path -Parent $PSScriptRoot

$bash = @("$env:ProgramFiles\Git\bin\bash.exe", "${env:ProgramFiles(x86)}\Git\bin\bash.exe") |
    Where-Object { Test-Path $_ } | Select-Object -First 1
if (-not $bash) { throw 'Git Bash not found (install Git for Windows).' }

if (-not $env:VERITY_TOOLS) { $env:VERITY_TOOLS = Join-Path $env:TEMP 'claude\rng-tools' }

if (-not $env:PHP) {
    $php = Get-Command php -ErrorAction SilentlyContinue
    if ($php) {
        $path = $php.Source
        # Herd's php.bat wraps a php.exe; bash needs the exe itself.
        if ($path -like '*.bat') {
            $line = Get-Content $path | Where-Object { $_ -match '"([^"]+php\.exe)"' } | Select-Object -First 1
            if ($line -and ($line -match '"([^"]+php\.exe)"')) { $path = $Matches[1] }
        }
        $env:PHP = $path
    }
}
if (-not $env:PYTHON) {
    $py = Get-Command python -ErrorAction SilentlyContinue
    if ($py) { $env:PYTHON = $py.Source }
}

# The script logs progress on stderr; under 'Stop' PowerShell 5.1 would treat that as an error.
$ErrorActionPreference = 'Continue'
& $bash (Join-Path $repo 'scripts/verity-evidence.sh') @args 2>&1 | ForEach-Object { "$_" }
exit $LASTEXITCODE
