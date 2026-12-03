[CmdletBinding()]
param(
    [Parameter(Mandatory = $true)]
    [string] $RepositoryRoot,

    [Parameter(Mandatory = $true)]
    [string] $WordPressContent,

    [Parameter(Mandatory = $true)]
    [ValidatePattern('^[A-Za-z0-9_.-]+$')]
    [string] $BuildSuffix
)

$ErrorActionPreference = 'Stop'

$repository = [IO.Path]::GetFullPath($RepositoryRoot)
$dist = Join-Path $repository 'dist'
$wpContent = [IO.Path]::GetFullPath($WordPressContent)
$plugins = Join-Path $wpContent 'plugins'
$themes = Join-Path $wpContent 'themes'
$genesisPlugin = Join-Path $plugins 'genesis'

if ([IO.Path]::GetFileName($wpContent.TrimEnd('\', '/')) -ne 'wp-content') {
    throw "The deployment target must be a wp-content directory: $wpContent"
}

foreach ($directory in @($dist, $plugins, $themes)) {
    if (-not (Test-Path -LiteralPath $directory -PathType Container)) {
        throw "Required directory does not exist: $directory"
    }
}

$pluginArchives = @(
    Get-ChildItem -LiteralPath $dist -File -Filter "wordpress-pkg_genesis_${BuildSuffix}.zip"
)
$themeArchives = @(
    Get-ChildItem -LiteralPath $dist -File -Filter "wordpress-tpl_*_${BuildSuffix}.zip" |
        Sort-Object Name
)

if ($pluginArchives.Count -ne 1) {
    throw "Expected exactly one Genesis plugin archive for '$BuildSuffix'; found $($pluginArchives.Count)."
}

if ($themeArchives.Count -eq 0) {
    throw "No Genesis theme archives were found for '$BuildSuffix'."
}

$resolvedWpContent = (Resolve-Path -LiteralPath $wpContent).Path.TrimEnd('\', '/')
$resolvedPlugins = (Resolve-Path -LiteralPath $plugins).Path.TrimEnd('\', '/')
$resolvedThemes = (Resolve-Path -LiteralPath $themes).Path.TrimEnd('\', '/')

if (
    -not $resolvedPlugins.StartsWith("$resolvedWpContent\", [StringComparison]::OrdinalIgnoreCase) -or
    -not $resolvedThemes.StartsWith("$resolvedWpContent\", [StringComparison]::OrdinalIgnoreCase)
) {
    throw 'Resolved plugin or theme directory is outside the requested wp-content directory.'
}

# WordPress maintenance mode while the plugin and themes are replaced: a request served while the
# active theme's folder is missing makes WordPress switch the site to a default theme. With a
# .maintenance file in the WordPress root, requests stop before the theme is checked.
$wordpressRoot = Split-Path -Parent $resolvedWpContent
$maintenance = Join-Path $wordpressRoot '.maintenance'
$ownMaintenance = $false
if (-not (Test-Path -LiteralPath $maintenance)) {
    Set-Content -LiteralPath $maintenance -Value '<?php $upgrading = time();' -Encoding ascii -NoNewline
    $ownMaintenance = $true
}

try {
    Write-Host "Removing old Genesis plugin: $genesisPlugin"
    if (Test-Path -LiteralPath $genesisPlugin) {
        Remove-Item -LiteralPath $genesisPlugin -Recurse -Force
    }

    $oldThemes = @(
        Get-ChildItem -LiteralPath $themes -Directory |
            Where-Object { $_.Name -like 'wp_*' -or $_.Name -like 'genesis_*' }
    )

    # The site's own settings (outlines, compiled CSS) are in each theme's custom folder: they are
    # moved aside while the theme is replaced and put back afterwards.
    $savedCustom = Join-Path $resolvedWpContent ('genesis-deploy-custom-' + [Guid]::NewGuid().ToString('N'))
    New-Item -ItemType Directory -Path $savedCustom | Out-Null

    Write-Host "Removing $($oldThemes.Count) old Genesis themes..."
    foreach ($theme in $oldThemes) {
        if (-not $theme.FullName.StartsWith("$resolvedThemes\", [StringComparison]::OrdinalIgnoreCase)) {
            throw "Refusing to remove a theme outside the theme directory: $($theme.FullName)"
        }

        $custom = Join-Path $theme.FullName 'custom'
        if (Test-Path -LiteralPath $custom -PathType Container) {
            Move-Item -LiteralPath $custom -Destination (Join-Path $savedCustom $theme.Name)
        }

        Remove-Item -LiteralPath $theme.FullName -Recurse -Force
    }

    Write-Host "Installing plugin package: $($pluginArchives[0].Name)"
    Expand-Archive -LiteralPath $pluginArchives[0].FullName -DestinationPath $plugins -Force

    Write-Host "Installing $($themeArchives.Count) theme packages..."
    foreach ($archive in $themeArchives) {
        Write-Host "  $($archive.Name)"
        Expand-Archive -LiteralPath $archive.FullName -DestinationPath $themes -Force
    }

    foreach ($saved in @(Get-ChildItem -LiteralPath $savedCustom -Directory)) {
        $target = Join-Path $themes $saved.Name
        if (-not (Test-Path -LiteralPath $target -PathType Container)) {
            Write-Warning "Theme $($saved.Name) is no longer installed; its custom folder is kept in $savedCustom"
            continue
        }
        $targetCustom = Join-Path $target 'custom'
        if (Test-Path -LiteralPath $targetCustom) {
            Remove-Item -LiteralPath $targetCustom -Recurse -Force
        }
        Move-Item -LiteralPath $saved.FullName -Destination $targetCustom
        Write-Host "  Kept the custom folder of $($saved.Name)"
    }
    if (-not (Get-ChildItem -LiteralPath $savedCustom -Force)) {
        Remove-Item -LiteralPath $savedCustom -Force
    }
} finally {
    if ($ownMaintenance) {
        Remove-Item -LiteralPath $maintenance -Force -ErrorAction SilentlyContinue
    }
}

$installedThemes = @(
    Get-ChildItem -LiteralPath $themes -Directory -Filter 'wp_*'
)

if (-not (Test-Path -LiteralPath (Join-Path $genesisPlugin 'genesis.php') -PathType Leaf)) {
    throw 'The deployed Genesis plugin is missing genesis.php.'
}

if ($installedThemes.Count -ne $themeArchives.Count) {
    throw "Expected $($themeArchives.Count) installed Genesis themes; found $($installedThemes.Count)."
}

Write-Host ''
Write-Host 'Deployment verification passed:'
Write-Host "  Plugin: $genesisPlugin"
Write-Host "  Themes: $($installedThemes.Count)"
