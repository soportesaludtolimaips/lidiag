<#
.SYNOPSIS
    Envoltorio Windows PowerShell 5.1 para ejecutar la migracion automatizada de
    LIDiag y LIDiag Reportes hacia Linux (Ubuntu/Debian).

.DESCRIPTION
    - Phase 'export': ejecuta 01_exportar_windows.ps1 para lidiag y/o reportes y
      genera sedes_mpls_patch.json con la nueva IP MPLS para distribuir a las sedes.
    - Resto de fases ('preflight', 'provision', 'presync', 'cutover', 'verify', 'all'):
      localiza Git Bash o WSL, convierte las rutas y delega a migrar_ecosistema.sh.

.EXAMPLE
    .\migrar_ecosistema.ps1 -ConfigFile .\migracion.conf -Phase export
    .\migrar_ecosistema.ps1 -ConfigFile .\migracion.conf -Phase preflight -DryRun
    .\migrar_ecosistema.ps1 -ConfigFile .\migracion.conf -Phase provision
    .\migrar_ecosistema.ps1 -ConfigFile .\migracion.conf -Phase presync
    .\migrar_ecosistema.ps1 -ConfigFile .\migracion.conf -Phase cutover
    .\migrar_ecosistema.ps1 -ConfigFile .\migracion.conf -Phase verify
#>

[CmdletBinding()]
param(
    [Parameter(Mandatory = $true)]
    [string]$ConfigFile,

    [Parameter(Mandatory = $true)]
    [ValidateSet("export", "preflight", "provision", "presync", "cutover", "verify", "all")]
    [string]$Phase,

    [ValidateSet("both", "lidiag", "reportes")]
    [string]$Target = "both",

    [switch]$DryRun
)

Set-StrictMode -Version Latest
$ErrorActionPreference = "Stop"

$scriptDir = Split-Path -Parent $MyInvocation.MyCommand.Path

if (-not (Test-Path -LiteralPath $ConfigFile)) {
    throw "No existe el archivo de configuracion: $ConfigFile"
}
$ConfigFile = (Resolve-Path -LiteralPath $ConfigFile).Path

function Read-SimpleConf {
    param([string]$Path)
    $map = @{}
    foreach ($line in (Get-Content -LiteralPath $Path -Encoding UTF8)) {
        $t = $line.Trim()
        if ($t -eq "" -or $t.StartsWith("#")) { continue }
        $idx = $t.IndexOf("=")
        if ($idx -lt 1) { continue }
        $k = $t.Substring(0, $idx).Trim()
        $v = $t.Substring($idx + 1).Trim()
        if (($v.StartsWith('"') -and $v.EndsWith('"')) -or ($v.StartsWith("'") -and $v.EndsWith("'"))) {
            if ($v.Length -ge 2) {
                $v = $v.Substring(1, $v.Length - 2)
            }
        }
        $map[$k] = $v
    }
    return $map
}

function Convert-ToPosixPath {
    param([string]$WinPath, [bool]$IsWsl)
    $norm = $WinPath.Replace("\", "/")
    if ($norm -match '^([A-Za-z]):/(.*)$') {
        $drive = $matches[1].ToLower()
        $rest = $matches[2]
        if ($IsWsl) {
            return "/mnt/$drive/$rest"
        }
        return "/$drive/$rest"
    }
    return $norm
}

$conf = Read-SimpleConf -Path $ConfigFile

if ($Phase -eq "export") {
    $exportDir = if ($conf.ContainsKey("LOCAL_EXPORT_DIR") -and $conf["LOCAL_EXPORT_DIR"] -ne "") { $conf["LOCAL_EXPORT_DIR"] } else { "C:\Migracion_Linux" }
    $exportScript = Join-Path $scriptDir "01_exportar_windows.ps1"

    if ($Target -eq "both" -or $Target -eq "lidiag") {
        $proj = if ($conf.ContainsKey("LOCAL_LIDIAG_PROJECT") -and $conf["LOCAL_LIDIAG_PROJECT"] -ne "") { $conf["LOCAL_LIDIAG_PROJECT"] } else { "C:\laragon\www\lidiag" }
        $out = Join-Path $exportDir "lidiag"
        $userHost = "$($conf['LIDIAG_SSH_USER'])@$($conf['NEW_LIDIAG_IP'])"
        Write-Host "[INFO] Exportando LIDiag desde $proj -> $out"
        if ($DryRun) {
            Write-Host "[DRY-RUN] & $exportScript -AppRole lidiag -ProjectPath $proj -OutputDir $out -LinuxTargetUserHost $userHost"
        } else {
            & $exportScript -AppRole "lidiag" -ProjectPath $proj -OutputDir $out -LinuxTargetUserHost $userHost
        }
    }

    if ($Target -eq "both" -or $Target -eq "reportes") {
        $proj = if ($conf.ContainsKey("LOCAL_REPORTES_PROJECT") -and $conf["LOCAL_REPORTES_PROJECT"] -ne "") { $conf["LOCAL_REPORTES_PROJECT"] } else { "C:\laragon\www\lidiag-reportes" }
        $out = Join-Path $exportDir "reportes"
        $userHost = "$($conf['REPORTES_SSH_USER'])@$($conf['NEW_REPORTES_IP'])"
        Write-Host "[INFO] Exportando LIDiag Reportes desde $proj -> $out"
        if ($DryRun) {
            Write-Host "[DRY-RUN] & $exportScript -AppRole reportes -ProjectPath $proj -OutputDir $out -LinuxTargetUserHost $userHost"
        } else {
            & $exportScript -AppRole "reportes" -ProjectPath $proj -OutputDir $out -LinuxTargetUserHost $userHost
        }
    }

    # Generar archivo guia de parcheo para config.json de las sedes PACS
    $newLidiagIp = if ($conf.ContainsKey("NEW_LIDIAG_IP") -and $conf["NEW_LIDIAG_IP"] -ne "") { $conf["NEW_LIDIAG_IP"] } else { "<NEW_LIDIAG_IP>" }
    $patchObj = [ordered]@{
        mpls_host         = $newLidiagIp
        usar_mpls         = $true
        subir_zip_central = $true
        api_url           = "https://$newLidiagIp/api/dosimetria/registros"
        nota              = "Actualizar estas claves en C:\agente_backups_dcm\config.json de cada sede PACS"
    }
    $patchPath = Join-Path $exportDir "sedes_mpls_patch.json"
    if ($DryRun) {
        Write-Host "[DRY-RUN] Escribir $patchPath"
    } else {
        if (-not (Test-Path -LiteralPath $exportDir)) { New-Item -ItemType Directory -Path $exportDir -Force | Out-Null }
        $utf8NoBom = New-Object System.Text.UTF8Encoding($false)
        [System.IO.File]::WriteAllText($patchPath, (($patchObj | ConvertTo-Json -Depth 3) + "`n"), $utf8NoBom)
        Write-Host "[OK] Generado parche de referencia para sedes PACS: $patchPath"
    }
    exit 0
}

# Localizar Git Bash o WSL para ejecutar el orquestador migrar_ecosistema.sh
$gitBash = "C:\Program Files\Git\bin\bash.exe"
$bashBin = ""
$isWsl = $false
if (Test-Path -LiteralPath $gitBash) {
    $bashBin = $gitBash
} else {
    $wslCmd = Get-Command "wsl.exe" -ErrorAction SilentlyContinue
    if ($null -ne $wslCmd) {
        $bashBin = $wslCmd.Source
        $isWsl = $true
    }
}

if ($bashBin -eq "") {
    throw "No se encontro Git Bash ni WSL. Instala Git for Windows o WSL para ejecutar la fase '$Phase'."
}

$shScript = Convert-ToPosixPath -WinPath (Join-Path $scriptDir "migrar_ecosistema.sh") -IsWsl $isWsl
$shConfig = Convert-ToPosixPath -WinPath $ConfigFile -IsWsl $isWsl
$shArgs = @("--config", $shConfig, "--phase", $Phase, "--target", $Target)
if ($DryRun) {
    $shArgs += "--dry-run"
}

if ($isWsl) {
    & $bashBin -- bash $shScript @shArgs
} else {
    & $bashBin $shScript @shArgs
}
exit $LASTEXITCODE
