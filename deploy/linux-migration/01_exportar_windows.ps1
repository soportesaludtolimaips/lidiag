<#
.SYNOPSIS
    Exporta base de datos MySQL, sanea DEFINER, calcula SHA-256 y genera inventario de storage
    para migrar LIDiag o LIDiag Reportes desde Windows/Laragon hacia Linux (Ubuntu/Debian).

.DESCRIPTION
    Compatible con Windows PowerShell 5.1.
    Lee credenciales desde el archivo .env del proyecto si no se pasan por parametro.
    No expone la contrasena de MySQL en la linea de comandos (usa $env:MYSQL_PWD).

.EXAMPLE
    .\01_exportar_windows.ps1 -AppRole lidiag -ProjectPath "C:\laragon\www\lidiag" -OutputDir "C:\Migracion_Linux\lidiag"
    .\01_exportar_windows.ps1 -AppRole reportes -ProjectPath "C:\laragon\www\lidiag-reportes" -OutputDir "C:\Migracion_Linux\reportes"
#>

[CmdletBinding()]
param(
    [Parameter(Mandatory = $true)]
    [ValidateSet("lidiag", "reportes")]
    [string]$AppRole,

    [Parameter(Mandatory = $true)]
    [string]$ProjectPath,

    [Parameter(Mandatory = $true)]
    [string]$OutputDir,

    [string]$DbHost = "",
    [string]$DbPort = "",
    [string]$DbName = "",
    [string]$DbUser = "",
    [string]$DbPassword = "",
    [string]$MysqldumpPath = "",
    [string]$MysqlClientPath = "",
    [string]$LinuxTargetUserHost = "root@<NEW_IP_LINUX>",
    [string]$LinuxTargetDir = "/tmp/migracion_lidiag"
)

Set-StrictMode -Version Latest
$ErrorActionPreference = "Stop"

function Write-Log {
    param([string]$Level, [string]$Message)
    $ts = Get-Date -Format "yyyy-MM-dd HH:mm:ss"
    Write-Host "[$ts] [$Level] $Message"
}

function Read-DotEnvFile {
    param([string]$EnvPath)
    $values = @{}
    if (-not (Test-Path -LiteralPath $EnvPath)) {
        return $values
    }
    foreach ($line in (Get-Content -LiteralPath $EnvPath -Encoding UTF8)) {
        $trimmed = $line.Trim()
        if ($trimmed -eq "" -or $trimmed.StartsWith("#")) {
            continue
        }
        $idx = $trimmed.IndexOf("=")
        if ($idx -lt 1) {
            continue
        }
        $key = $trimmed.Substring(0, $idx).Trim()
        $val = $trimmed.Substring($idx + 1).Trim()
        if (($val.StartsWith('"') -and $val.EndsWith('"')) -or ($val.StartsWith("'") -and $val.EndsWith("'"))) {
            if ($val.Length -ge 2) {
                $val = $val.Substring(1, $val.Length - 2)
            }
        }
        # Mantener la primera o ultima ocurrencia valida (como Laravel DotEnv, la ultima prevalece)
        $values[$key] = $val
    }
    return $values
}

function Resolve-MysqlBinary {
    param(
        [string]$ExplicitPath,
        [string]$BinaryName
    )
    if ($ExplicitPath -ne "" -and (Test-Path -LiteralPath $ExplicitPath)) {
        return (Resolve-Path -LiteralPath $ExplicitPath).Path
    }
    $laragonMatches = @(Get-ChildItem -Path "C:\laragon\bin\mysql\*\bin\$BinaryName" -ErrorAction SilentlyContinue | Sort-Object FullName -Descending)
    if ($laragonMatches.Count -gt 0) {
        return $laragonMatches[0].FullName
    }
    $cmd = Get-Command $BinaryName -ErrorAction SilentlyContinue
    if ($null -ne $cmd) {
        return $cmd.Source
    }
    throw "No se encontro el binario $BinaryName en Laragon ni en el PATH. Indicalo mediante parametro."
}

function Get-DirectoryStats {
    param([string]$DirPath)
    if (-not (Test-Path -LiteralPath $DirPath)) {
        return [ordered]@{
            exists     = $false
            file_count = 0
            size_bytes = 0
            size_mb    = 0
        }
    }
    $files = @(Get-ChildItem -LiteralPath $DirPath -Recurse -File -Force -ErrorAction SilentlyContinue)
    $totalBytes = [int64]0
    foreach ($f in $files) {
        $totalBytes += [int64]$f.Length
    }
    return [ordered]@{
        exists     = $true
        file_count = $files.Count
        size_bytes = $totalBytes
        size_mb    = [math]::Round($totalBytes / 1MB, 2)
    }
}

function Write-Utf8NoBom {
    param([string]$Path, [string]$Content)
    $utf8NoBom = New-Object System.Text.UTF8Encoding($false)
    [System.IO.File]::WriteAllText($Path, $Content, $utf8NoBom)
}

# 1. Validaciones iniciales
if (-not (Test-Path -LiteralPath $ProjectPath)) {
    throw "No existe ProjectPath: $ProjectPath"
}
$ProjectPath = (Resolve-Path -LiteralPath $ProjectPath).Path

if (-not (Test-Path -LiteralPath $OutputDir)) {
    New-Item -ItemType Directory -Path $OutputDir -Force | Out-Null
}
$OutputDir = (Resolve-Path -LiteralPath $OutputDir).Path

$envPath = Join-Path $ProjectPath ".env"
$envMap = Read-DotEnvFile -EnvPath $envPath

if ($DbHost -eq "") { $DbHost = if ($envMap.ContainsKey("DB_HOST") -and $envMap["DB_HOST"] -ne "") { $envMap["DB_HOST"] } else { "127.0.0.1" } }
if ($DbPort -eq "") { $DbPort = if ($envMap.ContainsKey("DB_PORT") -and $envMap["DB_PORT"] -ne "") { $envMap["DB_PORT"] } else { "3306" } }
if ($DbName -eq "") {
    if ($AppRole -eq "reportes" -and $envMap.ContainsKey("DB_DATABASE_REPORTES") -and $envMap["DB_DATABASE_REPORTES"] -ne "") {
        $DbName = $envMap["DB_DATABASE_REPORTES"]
    } elseif ($envMap.ContainsKey("DB_DATABASE") -and $envMap["DB_DATABASE"] -ne "") {
        $DbName = $envMap["DB_DATABASE"]
    } else {
        throw "No se pudo determinar DB_DATABASE desde .env ni por parametro -DbName."
    }
}
if ($DbUser -eq "") { $DbUser = if ($envMap.ContainsKey("DB_USERNAME") -and $envMap["DB_USERNAME"] -ne "") { $envMap["DB_USERNAME"] } else { "root" } }
if (-not $PSBoundParameters.ContainsKey("DbPassword")) {
    if ($envMap.ContainsKey("DB_PASSWORD")) {
        $DbPassword = $envMap["DB_PASSWORD"]
    }
}

$mysqldump = Resolve-MysqlBinary -ExplicitPath $MysqldumpPath -BinaryName "mysqldump.exe"
$mysqlBin = Resolve-MysqlBinary -ExplicitPath $MysqlClientPath -BinaryName "mysql.exe"

Write-Log "INFO" "Rol: $AppRole | Proyecto: $ProjectPath"
Write-Log "INFO" "BD origen: $DbUser@$DbHost`:$DbPort/$DbName"
Write-Log "INFO" "mysqldump: $mysqldump"
Write-Log "INFO" "mysql:     $mysqlBin"

$timestamp = Get-Date -Format "yyyy-MM-dd_HHmmss"
$rawDumpName = "dump_${AppRole}_${DbName}_${timestamp}.sql"
$cleanDumpName = "dump_${AppRole}_${DbName}_${timestamp}_clean.sql"
$rawDumpPath = Join-Path $OutputDir $rawDumpName
$cleanDumpPath = Join-Path $OutputDir $cleanDumpName
$shaPath = "$cleanDumpPath.sha256"
$manifestPath = Join-Path $OutputDir "manifest_inventario_${AppRole}_${timestamp}.json"

# 2. Exportar base de datos (sin exponer password en linea de comandos)
$prevMysqlPwd = $env:MYSQL_PWD
try {
    if ($DbPassword -ne "") {
        $env:MYSQL_PWD = $DbPassword
    } else {
        Remove-Item Env:MYSQL_PWD -ErrorAction SilentlyContinue
    }

    Write-Log "INFO" "Exportando base de datos '$DbName' hacia $rawDumpPath ..."
    $dumpArgs = @(
        "--protocol=tcp",
        "--host=$DbHost",
        "--port=$DbPort",
        "--user=$DbUser",
        "--single-transaction",
        "--quick",
        "--set-gtid-purged=OFF",
        "--routines",
        "--triggers",
        "--hex-blob",
        "--max_allowed_packet=512M",
        "--default-character-set=utf8mb4",
        "--result-file=$rawDumpPath",
        $DbName
    )

    & $mysqldump @dumpArgs
    if ($LASTEXITCODE -ne 0) {
        throw "mysqldump fallo con codigo de salida $LASTEXITCODE"
    }

    if (-not (Test-Path -LiteralPath $rawDumpPath) -or (Get-Item -LiteralPath $rawDumpPath).Length -eq 0) {
        throw "El archivo dump SQL generado no existe o esta vacio: $rawDumpPath"
    }

    $rawSizeMB = [math]::Round((Get-Item -LiteralPath $rawDumpPath).Length / 1MB, 2)
    Write-Log "OK" "Dump bruto generado: $rawDumpName ($rawSizeMB MB)"

    # 3. Generar copia saneada sin clausulas DEFINER ni SQL SECURITY DEFINER
    Write-Log "INFO" "Generando copia saneada (sin DEFINER) en $cleanDumpPath ..."
    $utf8NoBom = New-Object System.Text.UTF8Encoding($false)
    $reader = New-Object System.IO.StreamReader($rawDumpPath, [System.Text.Encoding]::UTF8)
    $writer = New-Object System.IO.StreamWriter($cleanDumpPath, $false, $utf8NoBom)
    $writer.NewLine = "`n"
    $definerReplacements = 0
    try {
        while ($null -ne ($line = $reader.ReadLine())) {
            $updated = $line
            if ($updated -match 'DEFINER=') {
                $newLine = [regex]::Replace($updated, 'DEFINER=`[^`]+`@`[^`]+`\s*', '')
                $newLine = [regex]::Replace($newLine, '/\*!50013\s+DEFINER=`[^`]+`@`[^`]+`\s+SQL SECURITY DEFINER\s*\*/', '')
                $newLine = [regex]::Replace($newLine, 'SQL SECURITY DEFINER', 'SQL SECURITY INVOKER')
                if ($newLine -ne $updated) {
                    $definerReplacements++
                    $updated = $newLine
                }
            }
            $writer.WriteLine($updated)
        }
    } finally {
        $reader.Close()
        $writer.Close()
    }
    Write-Log "OK" "Copia saneada creada: $cleanDumpName ($definerReplacements lineas ajustadas)"

    # 4. Calcular SHA-256
    Write-Log "INFO" "Calculando hash SHA-256..."
    $hashRaw = (Get-FileHash -LiteralPath $rawDumpPath -Algorithm SHA256).Hash.ToLower()
    $hashClean = (Get-FileHash -LiteralPath $cleanDumpPath -Algorithm SHA256).Hash.ToLower()
    Write-Utf8NoBom -Path $shaPath -Content "$hashClean  $cleanDumpName`n"
    Write-Log "OK" "SHA-256 (clean): $hashClean"

    # 5. Inventario de tablas, filas y vistas SQL
    Write-Log "INFO" "Recolectando inventario de tablas y vistas en MySQL..."
    $tablesQuery = "SELECT TABLE_NAME, TABLE_TYPE FROM information_schema.TABLES WHERE TABLE_SCHEMA = '$DbName' ORDER BY TABLE_TYPE, TABLE_NAME;"
    $mysqlBaseArgs = @("--protocol=tcp", "--host=$DbHost", "--port=$DbPort", "--user=$DbUser", "--batch", "--skip-column-names", "--default-character-set=utf8mb4", $DbName)
    $rawTables = @(& $mysqlBin @mysqlBaseArgs -e $tablesQuery)
    if ($LASTEXITCODE -ne 0) {
        throw "No se pudo consultar information_schema.TABLES (exit $LASTEXITCODE)"
    }

    $tableCounts = [ordered]@{}
    $views = New-Object System.Collections.Generic.List[string]
    foreach ($entry in $rawTables) {
        $trimmed = $entry.Trim()
        if ($trimmed -eq "") { continue }
        $parts = $trimmed -split "`t"
        if ($parts.Count -lt 2) { continue }
        $tName = $parts[0]
        $tType = $parts[1]
        if ($tType -eq "VIEW") {
            $views.Add($tName)
            $countOut = & $mysqlBin @mysqlBaseArgs -e "SELECT COUNT(*) FROM ``$tName``;" 2>$null
            if ($LASTEXITCODE -eq 0 -and $null -ne $countOut) {
                $tableCounts["VIEW:$tName"] = [int64]($countOut.Trim())
            } else {
                $tableCounts["VIEW:$tName"] = -1
            }
        } else {
            $countOut = & $mysqlBin @mysqlBaseArgs -e "SELECT COUNT(*) FROM ``$tName``;" 2>$null
            if ($LASTEXITCODE -eq 0 -and $null -ne $countOut) {
                $tableCounts[$tName] = [int64]($countOut.Trim())
            } else {
                $tableCounts[$tName] = -1
            }
        }
    }
    Write-Log "OK" "Inventario DB completado: $($tableCounts.Count) objetos ($($views.Count) vistas)."
} finally {
    if ($null -ne $prevMysqlPwd) {
        $env:MYSQL_PWD = $prevMysqlPwd
    } else {
        Remove-Item Env:MYSQL_PWD -ErrorAction SilentlyContinue
    }
}

# 6. Inventario de carpetas de storage
Write-Log "INFO" "Calculando inventario de archivos en storage..."
$storageFolders = if ($AppRole -eq "lidiag") {
    @(
        "storage\app\audios",
        "storage\app\avatars",
        "storage\app\citas_soportes",
        "storage\app\files_consentimientos",
        "storage\app\files_help_desk",
        "storage\app\firmas_consntimientos",
        "storage\app\firmas_medicos",
        "storage\app\img_dicom",
        "storage\app\lo-debug-profile",
        "storage\app\logos",
        "storage\app\plantillas",
        "storage\app\plantillas_lecturas",
        "storage\app\public",
        "storage\app\reporte_lecturas",
        "storage\app\reporte_lecturas_ecografias",
        "storage\app\soportes_hc",
        "storage\app_lidiag\microdicom"
    )
} else {
    @(
        "storage\app\reporte_lecturas",
        "storage\app\public"
    )
}

$storageInventory = [ordered]@{}
$totalFiles = 0
$totalBytes = [int64]0
foreach ($rel in $storageFolders) {
    $full = Join-Path $ProjectPath $rel
    $stats = Get-DirectoryStats -DirPath $full
    $storageInventory[$rel.Replace("\", "/")] = $stats
    $totalFiles += [int]$stats.file_count
    $totalBytes += [int64]$stats.size_bytes
}

$manifest = [ordered]@{
    generated_at         = (Get-Date -Format "o")
    app_role             = $AppRole
    project_path         = $ProjectPath
    database_name        = $DbName
    raw_dump_file        = $rawDumpName
    raw_dump_sha256      = $hashRaw
    clean_dump_file      = $cleanDumpName
    clean_dump_sha256    = $hashClean
    definer_lines_edited = $definerReplacements
    views                = @($views)
    table_counts         = $tableCounts
    storage_summary      = [ordered]@{
        total_files = $totalFiles
        total_bytes = $totalBytes
        total_mb    = [math]::Round($totalBytes / 1MB, 2)
    }
    storage_folders      = $storageInventory
}

$manifestJson = $manifest | ConvertTo-Json -Depth 6
Write-Utf8NoBom -Path $manifestPath -Content ($manifestJson + "`n")
Write-Log "OK" "Manifest guardado: $manifestPath"

Write-Host ""
Write-Host "========================================================================="
Write-Host " EXPORTACION COMPLETADA ($AppRole)"
Write-Host "========================================================================="
Write-Host " Dump limpio : $cleanDumpPath"
Write-Host " SHA-256     : $shaPath"
Write-Host " Inventario  : $manifestPath"
Write-Host " Storage     : $totalFiles archivos ($([math]::Round($totalBytes / 1MB, 2)) MB)"
Write-Host ""
Write-Host " Siguiente paso (transferencia hacia Linux):"
Write-Host "   scp `"$cleanDumpPath`" `"$shaPath`" `"$manifestPath`" ${LinuxTargetUserHost}:${LinuxTargetDir}/"
Write-Host "   # Para storage (recomendado rsync desde WSL/Git Bash o tar + scp):"
Write-Host "   rsync -avz --progress `"$($ProjectPath.Replace('\','/'))/storage/app/`" ${LinuxTargetUserHost}:/var/www/$(if($AppRole -eq 'lidiag'){'lidiag'}else{'lidiag-reportes'})/storage/app/"
if ($AppRole -eq "lidiag") {
    Write-Host "   rsync -avz --progress `"$($ProjectPath.Replace('\','/'))/storage/app_lidiag/microdicom/`" ${LinuxTargetUserHost}:/var/www/lidiag/storage/app_lidiag/microdicom/"
}
Write-Host "========================================================================="
