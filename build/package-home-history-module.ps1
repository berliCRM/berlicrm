param()
$ErrorActionPreference = 'Stop'
$historyModuleRoot = (Resolve-Path -LiteralPath (Join-Path $PSScriptRoot '..')).Path
$historyModuleSource = Join-Path $historyModuleRoot 'pkg/vtiger/modules/ModTracker'
$historyModuleTarget = Join-Path $historyModuleRoot 'packages/vtiger/mandatory/ModTracker.zip'
[xml]$historyModuleManifest = Get-Content -LiteralPath (Join-Path $historyModuleSource 'manifest.xml') -Raw -Encoding UTF8
if ($historyModuleManifest.module.name -ne 'ModTracker' -or $historyModuleManifest.module.version -ne '1.7') { throw 'Expected ModTracker 1.7 sources.' }
$historyModuleArchive = Join-Path $PSScriptRoot ('ModTracker-1.7-' + [guid]::NewGuid().ToString('N') + '.zip')
$historyModuleBackup = Join-Path $PSScriptRoot 'ModTracker-before-home-history-20261212.zip'
if (!(Test-Path -LiteralPath $historyModuleBackup)) { [IO.File]::Copy($historyModuleTarget,$historyModuleBackup) }
Add-Type -AssemblyName System.IO.Compression.FileSystem
Add-Type -AssemblyName System.IO.Compression
$historyModuleFiles = @(Get-ChildItem -LiteralPath $historyModuleSource -Recurse -File)
$historyModuleZip = [IO.Compression.ZipFile]::Open($historyModuleArchive,[IO.Compression.ZipArchiveMode]::Create)
try {
    foreach ($historyModuleFile in $historyModuleFiles) {
        $historyModuleRelative = $historyModuleFile.FullName.Substring($historyModuleSource.Length + 1).Replace('\','/')
        [void][IO.Compression.ZipFileExtensions]::CreateEntryFromFile($historyModuleZip,$historyModuleFile.FullName,$historyModuleRelative,[IO.Compression.CompressionLevel]::Optimal)
    }
} finally { $historyModuleZip.Dispose() }
$historyModuleZip = [IO.Compression.ZipFile]::OpenRead($historyModuleArchive)
try {
    if ($historyModuleZip.Entries.Count -ne $historyModuleFiles.Count) { throw 'Module ZIP entry count mismatch.' }
    foreach ($historyModuleEntry in $historyModuleZip.Entries) {
        $historyModuleStream = $historyModuleEntry.Open()
        $historyModuleHasher = [Security.Cryptography.SHA256]::Create()
        try { $historyModuleHash = [BitConverter]::ToString($historyModuleHasher.ComputeHash($historyModuleStream)).Replace('-','') } finally { $historyModuleStream.Dispose(); $historyModuleHasher.Dispose() }
        if ($historyModuleHash -ne (Get-FileHash -LiteralPath (Join-Path $historyModuleSource $historyModuleEntry.FullName) -Algorithm SHA256).Hash) { throw ('Module ZIP content mismatch: ' + $historyModuleEntry.FullName) }
    }
} finally { $historyModuleZip.Dispose() }
[IO.File]::Copy($historyModuleArchive,$historyModuleTarget,$true)
Write-Output ('Verified ModTracker 1.7 package: ' + $historyModuleTarget + ' (' + $historyModuleFiles.Count + ' files)')
