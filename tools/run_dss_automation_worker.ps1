$ErrorActionPreference = 'Stop'

$projectRoot = (Resolve-Path (Join-Path $PSScriptRoot '..')).Path
$phpExecutable = 'C:\xampp\php\php.exe'
$workerScript = Join-Path $PSScriptRoot 'dss_automation_worker.php'
$logDirectory = Join-Path $projectRoot 'storage\logs'
$logPath = Join-Path $logDirectory 'dss_automation_worker.log'
$lockPath = Join-Path $logDirectory 'dss_automation_worker.lock'

New-Item -ItemType Directory -Path $logDirectory -Force | Out-Null
function Write-WorkerLog {
    param([string]$Message)

    Add-Content -LiteralPath $logPath -Value "$(Get-Date -Format o) $Message"
}

$lockHandle = $null
try {
    if (-not (Test-Path -LiteralPath $phpExecutable -PathType Leaf)) {
        throw "PHP CLI executable not found: $phpExecutable"
    }
    if (-not (Test-Path -LiteralPath $workerScript -PathType Leaf)) {
        throw "DSS automation worker not found: $workerScript"
    }

    $lockHandle = [System.IO.File]::Open(
        $lockPath,
        [System.IO.FileMode]::OpenOrCreate,
        [System.IO.FileAccess]::ReadWrite,
        [System.IO.FileShare]::None
    )
}
catch [System.IO.IOException] {
    $nativeError = $_.Exception.HResult -band 0xFFFF
    if ($nativeError -eq 32 -or $nativeError -eq 33) {
        Write-WorkerLog 'Worker already active; this invocation was skipped.'
        exit 0
    }

    Write-WorkerLog "ERROR: Unable to acquire worker lock: $($_.Exception.Message)"
    exit 2
}
catch {
    Write-WorkerLog "ERROR: Worker launcher failed: $($_.Exception.Message)"
    exit 2
}

try {
    Set-Location -LiteralPath $projectRoot
    Write-WorkerLog 'Starting DSS automation worker.'
    $workerOutput = & $phpExecutable $workerScript 2>&1
    $workerExitCode = $LASTEXITCODE

    foreach ($line in $workerOutput) {
        Write-WorkerLog ([string]$line)
    }
    Write-WorkerLog "Worker exited with code $workerExitCode."
    exit $workerExitCode
}
catch {
    Write-WorkerLog "ERROR: Worker execution failed: $($_.Exception.Message)"
    exit 2
}
finally {
    if ($null -ne $lockHandle) {
        $lockHandle.Dispose()
    }
}
