param()
$ErrorActionPreference = 'Stop'
$historyRoot = (Resolve-Path -LiteralPath (Join-Path $PSScriptRoot '..')).Path
$historyName = 'berlicrm-home-history-fileupdate-1.0-20261212-r5'
$historyStage = Join-Path $PSScriptRoot $historyName
$historyArchive = $historyStage + '.zip'
if ((Test-Path -LiteralPath $historyStage) -or (Test-Path -LiteralPath $historyArchive)) { throw 'Build exists; choose a fresh revision.' }
& (Join-Path $PSScriptRoot 'package-home-history-module.ps1')
$historyFiles = @(
    'db_update.php','schema/DatabaseSchema.sql',
    'pkg/vtiger/modules/ModTracker/manifest.xml','pkg/vtiger/modules/ModTracker/modules/ModTracker/schema.xml',
    'packages/vtiger/mandatory/ModTracker.zip',
    'include/utils/HomeHistory.php','tools/update-home-history.php',
    'modules/Home/models/ActivityHistory.php','modules/Home/actions/ActivityHistory.php',
    'modules/Home/views/ActivityHistory.php','modules/Home/views/ShowWidget.php',
    'modules/Home/dashboards/History.php','modules/Home/views/DashBoard.php',
    'languages/de_de/Home.php','languages/en_us/Home.php',
    'layouts/vlayout/modules/Home/ActivityHistory.tpl','layouts/vlayout/modules/Home/dashboards/RecentChanges.tpl',
    'layouts/vlayout/modules/Home/resources/ActivityHistory.css','layouts/vlayout/modules/Home/resources/ActivityHistory.js',
    'berliCRM-Handbuch.html','berliCRM-Handbook-en.html'
)
$historyUtf8 = New-Object Text.UTF8Encoding($false)
$historyEntries = @{}
foreach ($historyFile in $historyFiles) {
    $historySource = Join-Path $historyRoot $historyFile
    if (!(Test-Path -LiteralPath $historySource -PathType Leaf)) { throw ('Missing payload: ' + $historyFile) }
    if ($historyFile.EndsWith('.php')) { $historyLint = & php -l $historySource 2>&1; if ($LASTEXITCODE -ne 0) { throw ($historyLint -join "`n") } }
    if ($historyFile.EndsWith('.js')) { & node --check $historySource; if ($LASTEXITCODE -ne 0) { throw ('Invalid JS: ' + $historyFile) } }
    $historyDestination = Join-Path $historyStage $historyFile
    [void][IO.Directory]::CreateDirectory((Split-Path $historyDestination -Parent))
    [IO.File]::Copy($historySource,$historyDestination)
    $historyEntries[$historyFile] = $historyDestination
}
[IO.File]::Copy((Join-Path $PSScriptRoot 'README-home-history-1.0-20261212.txt'),(Join-Path $historyStage 'README.txt'))
[IO.File]::WriteAllText((Join-Path $historyStage 'FILES.txt'),($historyFiles -join "`n")+"`n",$historyUtf8)
foreach ($historyFile in @('README.txt','FILES.txt')) { $historyEntries[$historyFile] = Join-Path $historyStage $historyFile }
$historyHashes = @{}
foreach ($historyFile in $historyEntries.Keys) { $historyHashes[$historyFile] = (Get-FileHash -LiteralPath $historyEntries[$historyFile] -Algorithm SHA256).Hash.ToLowerInvariant() }
$historySums = @($historyHashes.Keys | Sort-Object | ForEach-Object { $historyHashes[$_] + '  ' + $_ })
[IO.File]::WriteAllText((Join-Path $historyStage 'SHA256SUMS.txt'),($historySums -join "`n")+"`n",$historyUtf8)
$historyEntries['SHA256SUMS.txt'] = Join-Path $historyStage 'SHA256SUMS.txt'
Add-Type -AssemblyName System.IO.Compression.FileSystem
Add-Type -AssemblyName System.IO.Compression
$historyZip = [IO.Compression.ZipFile]::Open($historyArchive,[IO.Compression.ZipArchiveMode]::Create)
try { foreach ($historyFile in @($historyEntries.Keys | Sort-Object)) { [void][IO.Compression.ZipFileExtensions]::CreateEntryFromFile($historyZip,$historyEntries[$historyFile],$historyFile,[IO.Compression.CompressionLevel]::Optimal) } } finally { $historyZip.Dispose() }
$historyZip = [IO.Compression.ZipFile]::OpenRead($historyArchive)
try {
    if ($historyZip.Entries.Count -ne $historyEntries.Count) { throw 'Unexpected ZIP entry count.' }
    foreach ($historyEntry in $historyZip.Entries) {
        if ($historyEntry.FullName -eq 'SHA256SUMS.txt') { continue }
        if (!$historyHashes.ContainsKey($historyEntry.FullName)) { throw 'Unexpected ZIP entry.' }
        $historyStream = $historyEntry.Open(); $historyHash = [Security.Cryptography.SHA256]::Create()
        try { $historyValue = [BitConverter]::ToString($historyHash.ComputeHash($historyStream)).Replace('-','').ToLowerInvariant() } finally { $historyStream.Dispose(); $historyHash.Dispose() }
        if ($historyValue -ne $historyHashes[$historyEntry.FullName]) { throw ('ZIP hash mismatch: ' + $historyEntry.FullName) }
    }
} finally { $historyZip.Dispose() }
foreach ($historyFile in $historyFiles) { if ((Get-FileHash -LiteralPath (Join-Path $historyRoot $historyFile) -Algorithm SHA256).Hash.ToLowerInvariant() -ne $historyHashes[$historyFile]) { throw ('Source changed while packaging: ' + $historyFile) } }
[IO.File]::WriteAllText(($historyArchive+'.sha256'),(Get-FileHash -LiteralPath $historyArchive -Algorithm SHA256).Hash.ToLowerInvariant()+'  '+$historyName+".zip`n",$historyUtf8)
$historyGitFiles = $historyFiles + @(
    'tests/HomeHistory/HistoryTest.php','tests/HomeHistory/InstallationTest.php','tests/HomeHistory/Benchmark.php','tests/HomeHistory/browser.cjs','tests/HomeHistory/README.txt',
    'build/package-home-history.ps1','build/package-home-history-module.ps1','build/README-home-history-1.0-20261212.txt'
)
[IO.File]::WriteAllText((Join-Path $PSScriptRoot 'home-history-git-files.txt'),($historyGitFiles -join "`n")+"`n",$historyUtf8)
Write-Output ('Verified archive: ' + $historyArchive)
Write-Output ($historyFiles.Count.ToString() + ' runtime/documentation files; ' + $historyGitFiles.Count.ToString() + ' Git source/test files.')
