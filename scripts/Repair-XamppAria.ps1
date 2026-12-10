[CmdletBinding()]
param([switch]$Apply)

Set-StrictMode -Version Latest
$ErrorActionPreference = 'Stop'
$xamppRoot = 'C:\xampp82'
$dataRoot = (Resolve-Path -LiteralPath (Join-Path $xamppRoot 'mysql\data')).Path.TrimEnd('\')
$checker = Join-Path $xamppRoot 'mysql\bin\aria_chk.exe'
if (-not (Test-Path -LiteralPath $checker -PathType Leaf)) { throw 'aria_chk.exe is missing.' }
if ($dataRoot -ne 'C:\xampp82\mysql\data') { throw 'Unexpected data directory. Nothing was changed.' }

function Assert-DatabaseStopped {
    if (Get-Process -Name mysqld,mariadbd -ErrorAction SilentlyContinue) {
        throw 'Stop MySQL/MariaDB in XAMPP before running this script. Nothing will be repaired while a database process is running.'
    }
}

Assert-DatabaseStopped
$tables = @(Get-ChildItem -LiteralPath $dataRoot -Recurse -File -Filter '*.MAI')
if ($tables.Count -eq 0) { throw 'No Aria tables found; this repair does not apply.' }
$dataFiles = @(Get-ChildItem -LiteralPath $dataRoot -Recurse -File)
$totalBytes = ($dataFiles | Measure-Object -Property Length -Sum).Sum
Write-Host ('Target: {0}; Aria tables: {1}; data backup: {2:N2} GiB' -f $dataRoot,$tables.Count,($totalBytes / 1GB))
if (-not $Apply) {
    Write-Host 'Preview only. Re-run with -Apply to back up, verify, repair Aria tables and quarantine numeric Aria logs.'
    Write-Host 'InnoDB files and aria_log_control are preserved. No database directories are deleted.'
    return
}

$stamp = Get-Date -Format 'yyyyMMdd-HHmmss-fff'
$backupRoot = Join-Path $xamppRoot ('mysql\recovery-backups\aria-' + $stamp)
$backupData = Join-Path $backupRoot 'data'
New-Item -ItemType Directory -Path $backupData | Out-Null
Copy-Item -LiteralPath (Join-Path $xamppRoot 'mysql\bin\my.ini') -Destination (Join-Path $backupRoot 'my.ini')
Write-Host ('Backing up all data to ' + $backupData)
$manifest = @()
foreach ($source in $dataFiles) {
    $relative = $source.FullName.Substring($dataRoot.Length + 1)
    $destination = Join-Path $backupData $relative
    New-Item -ItemType Directory -Path (Split-Path $destination) -Force | Out-Null
    Copy-Item -LiteralPath $source.FullName -Destination $destination
    $sourceHash = (Get-FileHash -LiteralPath $source.FullName -Algorithm SHA256).Hash
    $copyHash = (Get-FileHash -LiteralPath $destination -Algorithm SHA256).Hash
    if ($sourceHash -ne $copyHash) { throw ('Backup verification failed: ' + $relative + '. No repair has started.') }
    $manifest += [pscustomobject]@{ File=$relative; Bytes=$source.Length; SHA256=$sourceHash }
}
$manifest | ConvertTo-Json | Set-Content -LiteralPath (Join-Path $backupRoot 'manifest.json') -Encoding UTF8
Assert-DatabaseStopped
Write-Host ('Verified backup of ' + $manifest.Count + ' files. Starting offline Aria repair.')
$repairLog = Join-Path $backupRoot 'repair.log'

function Invoke-AriaCheck([string]$Action,[string]$Table) {
    Assert-DatabaseStopped
    $previousPreference = $ErrorActionPreference
    try {
        # Native stderr can contain warnings even on success in Windows PowerShell.
        $ErrorActionPreference = 'Continue'
        $output = & $checker --no-defaults --ignore-control-file $Action "--tmpdir=$backupRoot" $Table 2>&1
        $nativeExit = $LASTEXITCODE
    } finally { $ErrorActionPreference = $previousPreference }
    $output | Out-File -LiteralPath $repairLog -Append -Encoding UTF8
    return $nativeExit
}

foreach ($table in $tables) {
    Write-Host ('Repairing ' + $table.FullName.Substring($dataRoot.Length + 1))
    $result = Invoke-AriaCheck '--recover' $table.FullName
    if ($result -ne 0) { $result = Invoke-AriaCheck '--safe-recover' $table.FullName }
    if ($result -ne 0) {
        throw ('Repair stopped at ' + $table.Name + '. Do not start MySQL yet. Original backup: ' + $backupData + '; details: ' + $repairLog)
    }
}

foreach ($table in $tables) {
    $previousPreference = $ErrorActionPreference
    try {
        $ErrorActionPreference = 'Continue'
        $output = & $checker --no-defaults --ignore-control-file --check --read-only $table.FullName 2>&1
        $nativeExit = $LASTEXITCODE
    } finally { $ErrorActionPreference = $previousPreference }
    $output | Out-File -LiteralPath $repairLog -Append -Encoding UTF8
    if ($nativeExit -ne 0) { throw ('Post-repair check failed for ' + $table.Name + '. Logs were not moved. See ' + $repairLog) }
}

Assert-DatabaseStopped
$quarantine = Join-Path $backupRoot 'quarantined-aria-logs'
New-Item -ItemType Directory -Path $quarantine | Out-Null
foreach ($log in (Get-ChildItem -LiteralPath $dataRoot -File | Where-Object { $_.Name -match '^aria_log\.[0-9]+$' })) {
    $resolvedLog = (Resolve-Path -LiteralPath $log.FullName).Path
    if ((Split-Path $resolvedLog) -ne $dataRoot) { throw 'Unexpected log location; stopping.' }
    Move-Item -LiteralPath $resolvedLog -Destination (Join-Path $quarantine $log.Name)
}
Write-Host ('Aria tables passed offline checks. Backup retained: ' + $backupRoot)
Write-Host 'Now click Start beside MySQL in XAMPP. Keep the backup until startup, database checks and exports have been verified.'
Write-Host 'This repairs Aria startup; earlier InnoDB errors still need separate verification after the server starts.'
