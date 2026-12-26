param(
    [ValidateSet('auto', 'bump', 'publish')]
    [string]$Mode = 'auto',
    [ValidateSet('patch', 'minor', 'major', 'custom', 'none')]
    [string]$Bump = 'patch',
    [string]$Version = '',
    [string]$CommitSuffix = 'Release',
    [switch]$Yes
)

$ErrorActionPreference = 'Stop'

$repoRoot = Split-Path -Parent $PSScriptRoot
$pluginFileRelative = 'language-learner-tools.php'
$pluginFile = Join-Path $repoRoot $pluginFileRelative
$pluginSlug = 'language-learner-tools'
$gitHubApiBase = 'https://api.github.com'
$requiredRuntimeAssetsFile = Join-Path $PSScriptRoot 'required-runtime-assets.txt'

function Enable-GitLongPaths {
    & git -C $repoRoot config core.longpaths true *> $null
}

Enable-GitLongPaths

function Invoke-Git {
    param(
        [Parameter(Mandatory = $true)]
        [string[]]$Arguments
    )

    $previousErrorActionPreference = $ErrorActionPreference
    try {
        # git reports normal push/fetch progress on stderr, so capture it without
        # letting PowerShell treat those lines as terminating errors.
        $ErrorActionPreference = 'Continue'
        $output = & git -C $repoRoot @Arguments 2>&1
        $exitCode = $LASTEXITCODE
    }
    finally {
        $ErrorActionPreference = $previousErrorActionPreference
    }

    $outputLines = @($output | ForEach-Object {
        if ($_ -is [System.Management.Automation.ErrorRecord]) {
            $_.ToString()
        } else {
            [string]$_
        }
    })

    if ($exitCode -ne 0) {
        if ($outputLines) {
            throw ($outputLines -join [Environment]::NewLine)
        }

        throw "git $($Arguments -join ' ') failed."
    }

    return $outputLines
}

function Get-CurrentBranch {
    return (Invoke-Git -Arguments @('branch', '--show-current') | Select-Object -First 1).Trim()
}

function Get-ValidatedReleaseVersion {
    param(
        [Parameter(Mandatory = $true)]
        [string]$VersionToValidate,
        [string]$Context = 'Release version'
    )

    $normalizedVersion = $VersionToValidate.Trim()
    if ($normalizedVersion -notmatch '^(0|[1-9][0-9]*)\.(0|[1-9][0-9]*)\.(0|[1-9][0-9]*)$') {
        throw "$Context must be a three-part numeric version like 6.7.0. Received: $VersionToValidate"
    }

    return $normalizedVersion
}

function Get-CurrentVersionData {
    $content = [System.IO.File]::ReadAllText($pluginFile)
    $headerMatch = [regex]::Match($content, '(?m)^Version:\s*([0-9]+(?:\.[0-9]+){2})\s*$')
    if (-not $headerMatch.Success) {
        throw "Could not find a Version header in $pluginFile."
    }

    $constantMatch = [regex]::Match($content, "(?m)^define\('LL_TOOLS_VERSION',\s*'([0-9]+(?:\.[0-9]+){2})'\);\s*$")
    if (-not $constantMatch.Success) {
        throw "Could not find an LL_TOOLS_VERSION constant in $pluginFile."
    }

    $headerVersion = Get-ValidatedReleaseVersion -VersionToValidate $headerMatch.Groups[1].Value -Context 'Plugin Version header'
    $internalVersion = Get-ValidatedReleaseVersion -VersionToValidate $constantMatch.Groups[1].Value -Context 'LL_TOOLS_VERSION'

    return @{
        Content        = $content
        Version        = $headerVersion
        InternalVersion = $internalVersion
        VersionsMatch  = ($headerVersion -eq $internalVersion)
    }
}

function Get-RequiredRuntimeAssets {
    if (-not (Test-Path -LiteralPath $requiredRuntimeAssetsFile)) {
        throw "Required runtime asset manifest not found: $requiredRuntimeAssetsFile"
    }

    $assets = @()
    Get-Content -LiteralPath $requiredRuntimeAssetsFile | ForEach-Object {
        $line = ([string]$_ -replace '#.*$', '').Trim()
        if ($line -ne '') {
            $assets += $line
        }
    }

    if ($assets.Count -eq 0) {
        throw "Required runtime asset manifest is empty: $requiredRuntimeAssetsFile"
    }

    return $assets
}

function Assert-ReleaseZipContainsRequiredAssets {
    param(
        [Parameter(Mandatory = $true)]
        [string]$ZipPath
    )

    Add-Type -AssemblyName System.IO.Compression.FileSystem

    $requiredAssets = Get-RequiredRuntimeAssets
    $zip = [System.IO.Compression.ZipFile]::OpenRead($ZipPath)
    try {
        $entryNames = [System.Collections.Generic.HashSet[string]]::new([StringComparer]::Ordinal)
        $forbiddenPrefixes = @(
            '.git/',
            '.github/',
            '.agents/',
            '.codex/',
            '.codex-attachments/',
            '.codex-remote-attachments/',
            '_codex_temp/',
            '.vscode/',
            'bin/',
            'dist/',
            'docs/',
            'node_modules/',
            'offline-app-builder/',
            'scripts/',
            'test-results/',
            'tests/'
        )
        $forbiddenFiles = [System.Collections.Generic.HashSet[string]]::new([StringComparer]::Ordinal)
        @(
            '.gitattributes',
            '.gitignore',
            'AGENTS.md',
            'build-offline-app-apk.bat',
            'CODEBASE_ARCHITECTURE.md',
            'debug.log',
            'MAINTENANCE_BACKLOG.md',
            'RELEASING.md',
            'release-plugin.bat',
            'xampp-lltools.code-workspace'
        ) | ForEach-Object { [void]$forbiddenFiles.Add($_) }
        $invalidEntries = @()

        foreach ($entry in $zip.Entries) {
            $entryName = $entry.FullName
            [void]$entryNames.Add($entryName)

            if ($entryName -ne "$pluginSlug/" -and -not $entryName.StartsWith("$pluginSlug/", [StringComparison]::Ordinal)) {
                $invalidEntries += $entryName
                continue
            }

            $relativeName = $entryName.Substring("$pluginSlug/".Length)
            if ($relativeName -eq '') {
                continue
            }

            $isForbidden = $relativeName.Contains('\') -or
                $relativeName.StartsWith('/', [StringComparison]::Ordinal) -or
                $relativeName -match '(^|/)\.\.(/|$)' -or
                $forbiddenFiles.Contains($relativeName) -or
                ($relativeName.StartsWith('languages/', [StringComparison]::Ordinal) -and $relativeName.EndsWith('.po~', [StringComparison]::Ordinal))

            if (-not $isForbidden) {
                foreach ($prefix in $forbiddenPrefixes) {
                    if ($relativeName.StartsWith($prefix, [StringComparison]::Ordinal)) {
                        $isForbidden = $true
                        break
                    }
                }
            }

            if ($isForbidden) {
                $invalidEntries += $entryName
            }
        }

        if ($invalidEntries.Count -gt 0) {
            $formattedInvalid = ($invalidEntries | Sort-Object -Unique | ForEach-Object { "  $_" }) -join [Environment]::NewLine
            throw "Release archive contains an invalid root or repository-only path:$([Environment]::NewLine)$formattedInvalid"
        }

        $missing = @()
        foreach ($asset in $requiredAssets) {
            $entryName = "$pluginSlug/$asset"
            if (-not $entryNames.Contains($entryName)) {
                $missing += $asset
            }
        }

        if ($missing.Count -gt 0) {
            $formattedMissing = ($missing | ForEach-Object { "  $_" }) -join [Environment]::NewLine
            throw "Release archive is missing required runtime assets:$([Environment]::NewLine)$formattedMissing"
        }
    }
    finally {
        $zip.Dispose()
    }
}

function Test-ReleaseArchiveFromRef {
    param(
        [Parameter(Mandatory = $true)]
        [string]$RefName
    )

    $tempDir = Join-Path ([System.IO.Path]::GetTempPath()) ("ll-tools-release-check-" + [guid]::NewGuid().ToString('N'))
    [System.IO.Directory]::CreateDirectory($tempDir) | Out-Null
    $zipPath = Join-Path $tempDir "$pluginSlug-check.zip"

    try {
        Invoke-Git -Arguments @(
            '-c',
            'core.autocrlf=false',
            'archive',
            '--format=zip',
            "--prefix=$pluginSlug/",
            "--output=$zipPath",
            $RefName
        ) | Out-Null

        Assert-ReleaseZipContainsRequiredAssets -ZipPath $zipPath
    }
    finally {
        if (Test-Path -LiteralPath $tempDir) {
            Remove-Item -LiteralPath $tempDir -Recurse -Force
        }
    }
}

function Get-NextVersion {
    param(
        [Parameter(Mandatory = $true)]
        [string]$CurrentVersion,
        [Parameter(Mandatory = $true)]
        [string]$RequestedBump,
        [string]$RequestedVersion = ''
    )

    $validatedCurrentVersion = Get-ValidatedReleaseVersion -VersionToValidate $CurrentVersion -Context 'Current version'

    if ($RequestedVersion -ne '') {
        return (Get-ValidatedReleaseVersion -VersionToValidate $RequestedVersion -Context 'Custom version')
    }

    if ($RequestedBump -eq 'custom') {
        throw 'A custom version is required when the custom bump type is selected.'
    }

    if ($RequestedBump -eq 'none') {
        return $validatedCurrentVersion
    }

    $parts = $validatedCurrentVersion.Split('.')

    $major = [int]$parts[0]
    $minor = [int]$parts[1]
    $patch = [int]$parts[2]

    switch ($RequestedBump) {
        'major' {
            $major += 1
            $minor = 0
            $patch = 0
        }
        'minor' {
            $minor += 1
            $patch = 0
        }
        default {
            $patch += 1
        }
    }

    return "$major.$minor.$patch"
}

function Prompt-ForBumpPlan {
    param(
        [Parameter(Mandatory = $true)]
        [string]$CurrentVersion
    )

    Write-Host "Current plugin version: $CurrentVersion"
    $choice = Read-Host 'Bump version [patch/minor/major/custom/none] (default: patch)'
    if ([string]::IsNullOrWhiteSpace($choice)) {
        $choice = 'patch'
    }

    $choice = $choice.Trim().ToLowerInvariant()
    switch ($choice) {
        'patch' {
            return @{
                Bump = 'patch'
                Version = ''
            }
        }
        'minor' {
            return @{
                Bump = 'minor'
                Version = ''
            }
        }
        'major' {
            return @{
                Bump = 'major'
                Version = ''
            }
        }
        'custom' {
            $customVersion = Read-Host 'Enter the new version'
            if ([string]::IsNullOrWhiteSpace($customVersion)) {
                throw 'A custom version is required when you choose custom.'
            }

            return @{
                Bump = 'custom'
                Version = $customVersion.Trim()
            }
        }
        'none' {
            return @{
                Bump = 'none'
                Version = ''
            }
        }
        default {
            throw "Unsupported bump choice: $choice"
        }
    }
}

function Get-EffectiveMode {
    param(
        [Parameter(Mandatory = $true)]
        [string]$RequestedMode,
        [Parameter(Mandatory = $true)]
        [string]$BranchName
    )

    if ($RequestedMode -ne 'auto') {
        return $RequestedMode
    }

    if ($BranchName -eq 'main') {
        return 'publish'
    }

    if ($BranchName -eq 'dev') {
        return 'bump'
    }

    throw "Auto release mode only supports the dev and main branches. Current branch: $BranchName. Check out dev to push a dev-channel release, or main to publish a stable release."
}

function Assert-BumpBranch {
    param(
        [Parameter(Mandatory = $true)]
        [string]$BranchName
    )

    if ($BranchName -ne 'dev') {
        throw "Bump mode is intended for the dev branch. Current branch: $BranchName. Check out dev before running the release batch."
    }
}

function Get-GitStatusLines {
    return @(Invoke-Git -Arguments @('status', '--short'))
}

function Get-GitStagedStatusLines {
    return @(Invoke-Git -Arguments @('diff', '--cached', '--name-status', '--'))
}

function Assert-BumpWorkingTreeIsScoped {
    $unmerged = @(Invoke-Git -Arguments @('diff', '--name-only', '--diff-filter=U', '--'))
    if ($unmerged.Count -gt 0) {
        throw "Release mode cannot continue with unmerged paths. Resolve them before releasing.`n$($unmerged -join [Environment]::NewLine)"
    }

    $unstaged = @(Invoke-Git -Arguments @('diff', '--name-status', '--'))
    if ($unstaged.Count -gt 0) {
        throw "Release mode commits only pre-staged changes. Stage the intended changes or restore the unstaged paths before releasing.`n$($unstaged -join [Environment]::NewLine)"
    }

    $untracked = @(Invoke-Git -Arguments @('ls-files', '--others', '--exclude-standard', '--'))
    if ($untracked.Count -gt 0) {
        throw "Release mode cannot continue with untracked paths. Stage intended new files or add local-only paths to .gitignore before releasing.`n$($untracked -join [Environment]::NewLine)"
    }
}

function Assert-BumpHasStagedChanges {
    $staged = Get-GitStagedStatusLines
    if ($staged.Count -eq 0) {
        throw 'Nothing is staged for release. Stage the intended changes first or choose a version bump.'
    }
}

function Write-UpdatedVersion {
    param(
        [Parameter(Mandatory = $true)]
        [string]$OriginalContent,
        [Parameter(Mandatory = $true)]
        [string]$NewVersion
    )

    $updatedContent = [regex]::Replace(
        $OriginalContent,
        '(?m)^Version:\s*([0-9]+(?:\.[0-9]+){2,})\s*$',
        "Version: $NewVersion",
        1
    )
    $updatedContent = [regex]::Replace(
        $updatedContent,
        "(?m)^define\('LL_TOOLS_VERSION',\s*'([0-9]+(?:\.[0-9]+){2,})'\);\s*$",
        "define('LL_TOOLS_VERSION', '$NewVersion');",
        1
    )

    $utf8NoBom = New-Object System.Text.UTF8Encoding($false)
    [System.IO.File]::WriteAllText($pluginFile, $updatedContent, $utf8NoBom)
}

function Restore-OriginalVersion {
    param(
        [Parameter(Mandatory = $true)]
        [string]$OriginalContent
    )

    $utf8NoBom = New-Object System.Text.UTF8Encoding($false)
    [System.IO.File]::WriteAllText($pluginFile, $OriginalContent, $utf8NoBom)
    Invoke-Git -Arguments @('add', '--', $pluginFileRelative) | Out-Null
}

function Confirm-Bump {
    param(
        [Parameter(Mandatory = $true)]
        [string]$BranchName,
        [Parameter(Mandatory = $true)]
        [string]$ReleaseVersion,
        [Parameter(Mandatory = $true)]
        [bool]$VersionChanged
    )

    $status = Get-GitStagedStatusLines
    if ($status.Count -gt 0) {
        Write-Host ''
        Write-Host 'Pre-staged files that will be committed:'
        $status | ForEach-Object { Write-Host $_ }
    }

    Write-Host ''
    Write-Host "Branch: $BranchName"
    if ($VersionChanged) {
        Write-Host "New plugin version: $ReleaseVersion"
    } else {
        Write-Host "Plugin version: $ReleaseVersion (unchanged)"
    }
    Write-Host "Commit message: $(Get-ReleaseCommitMessage -ReleaseVersion $ReleaseVersion)"
    Write-Host ''

    $confirmationPrompt = if ($VersionChanged) {
        'Proceed with version bump, commit, and push? [Y/n]'
    } else {
        'Proceed with commit and push without a version bump? [Y/n]'
    }

    $confirmation = Read-Host $confirmationPrompt
    if (-not [string]::IsNullOrWhiteSpace($confirmation) -and $confirmation.Trim().ToLowerInvariant() -notin @('y', 'yes')) {
        throw 'Release cancelled.'
    }
}

function Get-ReleaseCommitMessage {
    param(
        [Parameter(Mandatory = $true)]
        [string]$ReleaseVersion
    )

    if ([string]::IsNullOrWhiteSpace($CommitSuffix)) {
        return $ReleaseVersion
    }

    return "$ReleaseVersion - $CommitSuffix"
}

function Confirm-Publish {
    param(
        [Parameter(Mandatory = $true)]
        [string]$VersionToPublish
    )

    Write-Host ''
    Write-Host 'Stable publish plan:'
    Write-Host "Branch: main"
    Write-Host "Version: $VersionToPublish"
    Write-Host "Tag: v$VersionToPublish"
    Write-Host "Release asset: dist/$pluginSlug-$VersionToPublish.zip"
    Write-Host ''

    $confirmation = Read-Host 'Proceed with stable publish, tag push, GitHub release update, and asset upload? [Y/n]'
    if (-not [string]::IsNullOrWhiteSpace($confirmation) -and $confirmation.Trim().ToLowerInvariant() -notin @('y', 'yes')) {
        throw 'Stable publish cancelled.'
    }
}

function Get-OriginRepoSlug {
    $remoteUrl = (Invoke-Git -Arguments @('remote', 'get-url', 'origin') | Select-Object -First 1).Trim()
    $match = [regex]::Match($remoteUrl, 'github\.com[:/](?<slug>[^/]+/[^/]+?)(?:\.git)?$')
    if (-not $match.Success) {
        throw "Could not parse a GitHub owner/repo slug from origin URL: $remoteUrl"
    }

    return $match.Groups['slug'].Value
}

function Get-GitHubToken {
    $token = $env:LL_TOOLS_GITHUB_TOKEN
    if ([string]::IsNullOrWhiteSpace($token)) {
        $token = $env:GITHUB_TOKEN
    }

    if ([string]::IsNullOrWhiteSpace($token)) {
        throw 'Stable publish requires LL_TOOLS_GITHUB_TOKEN or GITHUB_TOKEN in the Windows environment.'
    }

    return $token.Trim()
}

function New-GitHubHeaders {
    param(
        [Parameter(Mandatory = $true)]
        [string]$Token
    )

    return @{
        Accept                 = 'application/vnd.github+json'
        Authorization          = "Bearer $Token"
        'X-GitHub-Api-Version' = '2022-11-28'
        'User-Agent'           = 'll-tools-release-script'
    }
}

function Get-WebStatusCode {
    param($ErrorRecord)

    if ($null -eq $ErrorRecord.Exception.Response) {
        return $null
    }

    return [int]$ErrorRecord.Exception.Response.StatusCode
}

function Invoke-GitHubJson {
    param(
        [Parameter(Mandatory = $true)]
        [string]$Method,
        [Parameter(Mandatory = $true)]
        [string]$Uri,
        [Parameter(Mandatory = $true)]
        [hashtable]$Headers,
        [object]$Body = $null
    )

    $params = @{
        Method  = $Method
        Uri     = $Uri
        Headers = $Headers
    }

    if ($null -ne $Body) {
        $params.Body = ($Body | ConvertTo-Json -Depth 10)
        $params.ContentType = 'application/json'
    }

    return Invoke-RestMethod @params
}

function Get-OrCreateRelease {
    param(
        [Parameter(Mandatory = $true)]
        [string]$RepoSlug,
        [Parameter(Mandatory = $true)]
        [string]$TagName,
        [Parameter(Mandatory = $true)]
        [string]$VersionToPublish,
        [Parameter(Mandatory = $true)]
        [hashtable]$Headers
    )

    $tagUrl = "$gitHubApiBase/repos/$RepoSlug/releases/tags/$TagName"
    try {
        return Invoke-GitHubJson -Method 'GET' -Uri $tagUrl -Headers $Headers
    }
    catch {
        if ((Get-WebStatusCode $_) -ne 404) {
            throw
        }
    }

    return Invoke-GitHubJson -Method 'POST' -Uri "$gitHubApiBase/repos/$RepoSlug/releases" -Headers $Headers -Body @{
        tag_name         = $TagName
        target_commitish = 'main'
        name             = $TagName
        body             = "Language Learner Tools $VersionToPublish"
        draft            = $false
        prerelease       = $false
    }
}

function Get-ReleaseAssetByName {
    param(
        [Parameter(Mandatory = $true)]
        [object]$Release,
        [Parameter(Mandatory = $true)]
        [string]$AssetName
    )

    $assets = @($Release.assets | Where-Object { $_.name -eq $AssetName } | Select-Object -First 1)
    if ($assets.Count -eq 0) {
        return $null
    }

    return $assets[0]
}

function Remove-ReleaseAssetById {
    param(
        [Parameter(Mandatory = $true)]
        [string]$RepoSlug,
        [Parameter(Mandatory = $true)]
        [hashtable]$Headers,
        [Parameter(Mandatory = $true)]
        [object]$AssetId
    )

    Invoke-GitHubJson -Method 'DELETE' -Uri "$gitHubApiBase/repos/$RepoSlug/releases/assets/$AssetId" -Headers $Headers | Out-Null
}

function Upload-ReleaseAsset {
    param(
        [Parameter(Mandatory = $true)]
        [object]$Release,
        [Parameter(Mandatory = $true)]
        [string]$ZipPath,
        [Parameter(Mandatory = $true)]
        [hashtable]$Headers,
        [string]$AssetName = ''
    )

    if ([string]::IsNullOrWhiteSpace($AssetName)) {
        $AssetName = [System.IO.Path]::GetFileName($ZipPath)
    }
    $uploadUrl = ($Release.upload_url -replace '\{.*$', '') + '?name=' + [System.Uri]::EscapeDataString($AssetName)

    return Invoke-RestMethod -Method 'POST' -Uri $uploadUrl -Headers $Headers -InFile $ZipPath -ContentType 'application/zip'
}

function Rename-ReleaseAsset {
    param(
        [Parameter(Mandatory = $true)]
        [string]$RepoSlug,
        [Parameter(Mandatory = $true)]
        [hashtable]$Headers,
        [Parameter(Mandatory = $true)]
        [object]$AssetId,
        [Parameter(Mandatory = $true)]
        [string]$AssetName
    )

    return Invoke-GitHubJson -Method 'PATCH' -Uri "$gitHubApiBase/repos/$RepoSlug/releases/assets/$AssetId" -Headers $Headers -Body @{
        name = $AssetName
    }
}

function Assert-UploadedReleaseAssetMatchesArchive {
    param(
        [Parameter(Mandatory = $true)]
        [object]$Asset,
        [Parameter(Mandatory = $true)]
        [string]$ExpectedName,
        [Parameter(Mandatory = $true)]
        [string]$ZipPath
    )

    if ($null -eq $Asset) {
        throw "GitHub did not return release asset details for $ExpectedName."
    }

    if (([string]$Asset.name) -ne $ExpectedName) {
        throw "Uploaded release asset has unexpected name '$($Asset.name)'. Expected '$ExpectedName'."
    }

    $expectedSize = (Get-Item -LiteralPath $ZipPath).Length
    if (([int64]$Asset.size) -ne $expectedSize) {
        throw "Uploaded release asset $ExpectedName has size $($Asset.size), expected $expectedSize."
    }
}

function Publish-ReleaseAsset {
    param(
        [Parameter(Mandatory = $true)]
        [object]$Release,
        [Parameter(Mandatory = $true)]
        [string]$ZipPath,
        [Parameter(Mandatory = $true)]
        [string]$RepoSlug,
        [Parameter(Mandatory = $true)]
        [hashtable]$Headers
    )

    $assetName = [System.IO.Path]::GetFileName($ZipPath)
    $existingAsset = Get-ReleaseAssetByName -Release $Release -AssetName $assetName
    if ($null -eq $existingAsset) {
        $uploadedAsset = Upload-ReleaseAsset -Release $Release -ZipPath $ZipPath -Headers $Headers -AssetName $assetName
        Assert-UploadedReleaseAssetMatchesArchive -Asset $uploadedAsset -ExpectedName $assetName -ZipPath $ZipPath
        return $uploadedAsset
    }

    $temporaryAssetName = "$assetName.replacement-$([guid]::NewGuid().ToString('N'))"
    $temporaryAsset = Upload-ReleaseAsset -Release $Release -ZipPath $ZipPath -Headers $Headers -AssetName $temporaryAssetName
    Assert-UploadedReleaseAssetMatchesArchive -Asset $temporaryAsset -ExpectedName $temporaryAssetName -ZipPath $ZipPath

    try {
        Remove-ReleaseAssetById -RepoSlug $RepoSlug -Headers $Headers -AssetId $existingAsset.id
        $renamedAsset = Rename-ReleaseAsset -RepoSlug $RepoSlug -Headers $Headers -AssetId $temporaryAsset.id -AssetName $assetName
        Assert-UploadedReleaseAssetMatchesArchive -Asset $renamedAsset -ExpectedName $assetName -ZipPath $ZipPath
        return $renamedAsset
    }
    catch {
        throw "Replacement asset $temporaryAssetName was uploaded, but final replacement failed after verification. Check the GitHub release before retrying. $($_.Exception.Message)"
    }
}

function Test-LocalTagExists {
    param(
        [Parameter(Mandatory = $true)]
        [string]$TagName
    )

    & git -C $repoRoot rev-parse -q --verify "refs/tags/$TagName" *> $null
    return ($LASTEXITCODE -eq 0)
}

function Get-CommitForRef {
    param(
        [Parameter(Mandatory = $true)]
        [string]$RefName
    )

    return (Invoke-Git -Arguments @('rev-list', '-n', '1', $RefName) | Select-Object -First 1).Trim()
}

function Build-ReleaseZipFromRef {
    param(
        [Parameter(Mandatory = $true)]
        [string]$RefName,
        [Parameter(Mandatory = $true)]
        [string]$VersionToPublish
    )

    $distDir = Join-Path $repoRoot 'dist'
    if (-not (Test-Path -LiteralPath $distDir)) {
        [System.IO.Directory]::CreateDirectory($distDir) | Out-Null
    }

    $zipPath = Join-Path $distDir "$pluginSlug-$VersionToPublish.zip"
    $candidate = Join-Path $distDir ('.ll-tools-release-' + [guid]::NewGuid().ToString('N') + '.zip')

    try {
        Invoke-Git -Arguments @(
            '-c',
            'core.autocrlf=false',
            'archive',
            '--format=zip',
            "--prefix=$pluginSlug/",
            "--output=$candidate",
            $RefName
        ) | Out-Null

        Assert-ReleaseZipContainsRequiredAssets -ZipPath $candidate
        if ([System.IO.File]::Exists($zipPath)) {
            [System.IO.File]::Replace($candidate, $zipPath, [System.Management.Automation.Language.NullString]::Value)
        } else {
            [System.IO.File]::Move($candidate, $zipPath)
        }
    }
    finally {
        [System.IO.File]::Delete($candidate)
    }

    return $zipPath
}

function Invoke-BumpWorkflow {
    param(
        [Parameter(Mandatory = $true)]
        [string]$BranchName
    )

    Assert-BumpBranch -BranchName $BranchName

    $versionData = Get-CurrentVersionData
    $currentVersion = $versionData.Version
    $currentContent = $versionData.Content
    $releaseVersion = Get-NextVersion -CurrentVersion $currentVersion -RequestedBump $Bump -RequestedVersion $Version
    $versionChanged = ($releaseVersion -ne $currentVersion)
    $needsVersionWrite = $versionChanged -or -not $versionData.VersionsMatch

    $commitCreated = $false
    $versionWriteApplied = $false
    try {
        Assert-BumpWorkingTreeIsScoped

        if ($needsVersionWrite) {
            Write-UpdatedVersion -OriginalContent $currentContent -NewVersion $releaseVersion
            $versionWriteApplied = $true
            Invoke-Git -Arguments @('add', '--', $pluginFileRelative) | Out-Null
        }

        Assert-BumpHasStagedChanges

        if (-not $Yes) {
            Confirm-Bump -BranchName $BranchName -ReleaseVersion $releaseVersion -VersionChanged $versionChanged
        }

        $commitMessage = Get-ReleaseCommitMessage -ReleaseVersion $releaseVersion

        Invoke-Git -Arguments @('commit', '-m', $commitMessage) | Out-Null
        $commitCreated = $true
        Test-ReleaseArchiveFromRef -RefName 'HEAD'
        Invoke-Git -Arguments @('push', 'origin', $BranchName) | Out-Null

        Write-Host ''
        if ($versionChanged) {
            Write-Host "Version bump pushed successfully on $BranchName."
            Write-Host "New version: $releaseVersion"
        } else {
            Write-Host "Release pushed successfully on $BranchName without a version bump."
            Write-Host "Version unchanged: $releaseVersion"
        }
    }
    catch {
        if (-not $commitCreated -and $versionWriteApplied) {
            Restore-OriginalVersion -OriginalContent $currentContent
        }

        throw
    }
}

function Assert-PublishTreeMatchesOriginDev {
    Invoke-Git -Arguments @(
        'fetch',
        'origin',
        '+refs/heads/dev:refs/remotes/origin/dev'
    ) | Out-Null

    $devCommit = Get-CommitForRef -RefName 'origin/dev'
    $differences = @(Invoke-Git -Arguments @('diff', '--name-status', "$devCommit..HEAD", '--'))
    if ($differences.Count -gt 0) {
        throw "Stable publish requires HEAD to match the freshly fetched origin/dev tracked tree.`n$($differences -join [Environment]::NewLine)"
    }
}

function Invoke-PublishWorkflow {
    param(
        [Parameter(Mandatory = $true)]
        [string]$BranchName
    )

    if ($BranchName -ne 'main') {
        throw "Publish mode is intended for the main branch. Current branch: $BranchName"
    }

    $status = Get-GitStatusLines
    if ($status.Count -gt 0) {
        throw "Publish mode requires a clean working tree on main. Commit or stash changes first.`n$($status -join [Environment]::NewLine)"
    }

    $versionData = Get-CurrentVersionData
    if (-not $versionData.VersionsMatch) {
        throw "Publish mode requires the Version header and LL_TOOLS_VERSION to match. Run the bump workflow first to synchronize them."
    }
    Assert-PublishTreeMatchesOriginDev
    $versionToPublish = $versionData.Version
    $tagName = "v$versionToPublish"
    $repoSlug = Get-OriginRepoSlug
    $token = Get-GitHubToken
    $headers = New-GitHubHeaders -Token $token

    if (-not $Yes) {
        Confirm-Publish -VersionToPublish $versionToPublish
    }

    $headCommit = Get-CommitForRef -RefName 'HEAD'
    $localTagExists = Test-LocalTagExists -TagName $tagName
    if ($localTagExists) {
        $tagCommit = Get-CommitForRef -RefName $tagName
        if ($tagCommit -ne $headCommit) {
            throw "Local tag $tagName already exists but does not point at HEAD."
        }
    }

    $zipPath = Build-ReleaseZipFromRef -RefName 'HEAD' -VersionToPublish $versionToPublish
    $tagCreated = $false
    if (-not $localTagExists) {
        Invoke-Git -Arguments @('tag', '-a', $tagName, '-m', $tagName) | Out-Null
        $tagCreated = $true
    }

    try {
        Invoke-Git -Arguments @('push', '--atomic', 'origin', $BranchName, $tagName) | Out-Null
    }
    catch {
        $pushError = $_
        if ($tagCreated) {
            try {
                Invoke-Git -Arguments @('tag', '-d', $tagName) | Out-Null
            }
            catch {
                Write-Warning "Atomic publish failed, and the newly created local tag $tagName could not be removed. Remove it before retrying."
            }
        }

        throw $pushError
    }

    $release = Get-OrCreateRelease -RepoSlug $repoSlug -TagName $tagName -VersionToPublish $versionToPublish -Headers $headers
    Publish-ReleaseAsset -Release $release -ZipPath $zipPath -RepoSlug $repoSlug -Headers $headers | Out-Null

    Write-Host ''
    Write-Host 'Stable publish completed successfully.'
    Write-Host "Version: $versionToPublish"
    Write-Host "Tag: $tagName"
    Write-Host "Zip: $zipPath"
    Write-Host "GitHub release: https://github.com/$repoSlug/releases/tag/$tagName"
}

$currentBranch = Get-CurrentBranch
$effectiveMode = Get-EffectiveMode -RequestedMode $Mode -BranchName $currentBranch

if ($effectiveMode -eq 'bump' -and -not $PSBoundParameters.ContainsKey('Bump') -and -not $PSBoundParameters.ContainsKey('Version')) {
    $versionData = Get-CurrentVersionData
    $bumpPlan = Prompt-ForBumpPlan -CurrentVersion $versionData.Version
    $Bump = $bumpPlan.Bump
    $Version = $bumpPlan.Version
}

switch ($effectiveMode) {
    'publish' {
        Invoke-PublishWorkflow -BranchName $currentBranch
    }
    default {
        Invoke-BumpWorkflow -BranchName $currentBranch
    }
}
