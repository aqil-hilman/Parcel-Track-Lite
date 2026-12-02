param([string]$LaragonRoot = 'C:\laragon')
$ErrorActionPreference = 'Stop'
$taskProject = (Resolve-Path -LiteralPath (Join-Path $PSScriptRoot '..')).Path
$taskPublic = Join-Path $taskProject 'public'
$taskWebLink = Join-Path $LaragonRoot 'www\parceltrack'
if (!(Test-Path -LiteralPath $taskWebLink)) {
    New-Item -ItemType Junction -Path $taskWebLink -Target $taskPublic | Out-Null
} else {
    $taskExisting = Get-Item -LiteralPath $taskWebLink
    if (!$taskExisting.LinkType -or $taskExisting.Target -notcontains $taskPublic) {
        throw 'Laragon www\parceltrack already contains another project. No files were overwritten.'
    }
}
$taskApache = Join-Path $LaragonRoot 'bin\apache\httpd-2.4.54-win64-VS16\bin\httpd.exe'
$taskApacheConfig = Join-Path $LaragonRoot 'bin\apache\httpd-2.4.54-win64-VS16\conf\httpd.conf'
$taskMysql = Join-Path $LaragonRoot 'bin\mysql\mysql-8.0.30-winx64\bin\mysqld.exe'
$taskMysqlConfig = Join-Path $LaragonRoot 'bin\mysql\mysql-8.0.30-winx64\my.ini'
$taskAlias = Join-Path $LaragonRoot 'etc\apache2\alias\parceltrack-project.conf'
if (!(Test-Path -LiteralPath $taskApache) -or !(Test-Path -LiteralPath $taskMysql)) { throw 'This helper expects the Laragon versions detected on this computer. Use Laragon Start All for other installations.' }
$taskPublicApache = $taskPublic.Replace('\','/')
$taskAliasText = @"
# ParcelTrack Lite project alias. Source stays in the VS Code workspace.
RedirectMatch ^/parceltrack$ /parceltrack/
Alias /parceltrack/ "$taskPublicApache/"
<Directory "$taskPublicApache">
    Options -Indexes
    AllowOverride All
    Require local
    php_value upload_max_filesize 5M
    php_value post_max_size 6M
    php_value memory_limit 256M
</Directory>
"@
$taskAliasChanged = !(Test-Path -LiteralPath $taskAlias) -or (Get-Content -LiteralPath $taskAlias -Raw) -ne $taskAliasText
if ($taskAliasChanged) { Set-Content -LiteralPath $taskAlias -Value $taskAliasText -Encoding ascii }
if (!(Get-Process mysqld -ErrorAction SilentlyContinue)) {
    Start-Process -FilePath $taskMysql -ArgumentList ('--defaults-file="' + $taskMysqlConfig + '"'), '--bind-address=127.0.0.1' -WorkingDirectory (Split-Path $taskMysql) -WindowStyle Hidden
}
& $taskApache -t -f $taskApacheConfig
if ($LASTEXITCODE -ne 0) { throw 'Apache configuration check failed.' }
if (!(Get-Process httpd -ErrorAction SilentlyContinue)) {
    Start-Process -FilePath $taskApache -ArgumentList '-f', ('"' + $taskApacheConfig + '"') -WorkingDirectory (Split-Path $taskApache) -WindowStyle Hidden
} elseif ($taskAliasChanged) {
    Write-Output 'Alias saved. Reload Apache in Laragon to load it; existing server was left running.'
}
Write-Output 'Local URL: http://localhost/parceltrack/'
Write-Output 'Database: Laragon MySQL on 127.0.0.1:3306. Other databases are preserved.'
