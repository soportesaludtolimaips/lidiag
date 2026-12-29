<?php

namespace App\Helpers;

use Illuminate\Support\Facades\Log;

class PdfConverterHelper
{
    /**
     * Resuelve la ruta al ejecutable de LibreOffice (soffice) compatible con Windows y Linux.
     *
     * Flujo del proceso:
     * 1. Prioriza la ruta explícita configurada en `app.libreoffice_path` (env `LIBREOFFICE_PATH`).
     * 2. En Windows busca el binario portable del repositorio y luego en el PATH (`where soffice`).
     * 3. En Linux/Unix comprueba rutas estándar (`/usr/bin/soffice`, `/usr/bin/libreoffice`, `/usr/local/bin/*`)
     *    y finalmente usa `command -v`.
     * 4. Retorna null si no encuentra ningún binario utilizable.
     *
     * @return string|null Ruta absoluta al ejecutable de LibreOffice o null si no existe.
     *
     * @author Jhon Javer Lozano Arce
     *
     * @date 2026-12-23
     */
    public static function resolveSofficeBinary(): ?string
    {
        $configured = trim((string) config("app.libreoffice_path", ""));
        if ($configured !== "" && is_file($configured)) {
            return $configured;
        }

        if (PHP_OS_FAMILY === "Windows") {
            $portable = str_replace(["/", "\\"], DIRECTORY_SEPARATOR, base_path("storage/app_lidiag/LibreOfficePortable/App/libreoffice/program/soffice.com"));
            if (is_file($portable)) {
                return $portable;
            }

            $whereOut = shell_exec("where soffice 2>nul");
            if (is_string($whereOut) && trim($whereOut) !== "") {
                $lines = array_values(array_filter(array_map("trim", explode("\n", $whereOut))));
                if (! empty($lines) && is_file($lines[0])) {
                    return $lines[0];
                }
            }

            return null;
        }

        $candidates = [
            "/usr/bin/soffice",
            "/usr/bin/libreoffice",
            "/usr/local/bin/soffice",
            "/usr/local/bin/libreoffice",
        ];

        foreach ($candidates as $candidate) {
            if (is_file($candidate) && is_executable($candidate)) {
                return $candidate;
            }
        }

        $found = shell_exec("command -v soffice 2>/dev/null || command -v libreoffice 2>/dev/null");
        if (is_string($found) && trim($found) !== "") {
            $lines = array_values(array_filter(array_map("trim", explode("\n", $found))));
            if (! empty($lines) && is_executable($lines[0])) {
                return $lines[0];
            }
        }

        return null;
    }

    /**
     * Convierte un archivo DOCX a PDF utilizando LibreOffice en modo headless.
     *
     * Flujo del proceso:
     * 1. Normaliza rutas de entrada/salida y valida la existencia del DOCX origen.
     * 2. Asegura el directorio de salida y elimina cualquier PDF previo en destino.
     * 3. Resuelve el binario `soffice` multiplataforma mediante `resolveSofficeBinary()`.
     * 4. Prepara el perfil de usuario aislado (`lo_profile`) con URI válida (`file:///...`)
     *    y define `HOME` en Linux para evitar fallos bajo `www-data`.
     * 5. Ejecuta LibreOffice en modo headless y espera la generación del PDF no vacío.
     *
     * @param  string  $sourcePath  - La ruta del archivo DOCX a convertir.
     * @param  string  $destinationPath  - La ruta donde se guardará el archivo PDF resultante.
     * @return bool - true si la conversión es exitosa, false en caso contrario.
     *
     * @author Jhon Javer Lozano Arce
     *
     * @date 2026-12-23
     */
    public static function convert(string $sourcePath, string $destinationPath): bool
    {
        $sourcePath = str_replace(['/', '\\'], DIRECTORY_SEPARATOR, $sourcePath);
        $destinationPath = str_replace(['/', '\\'], DIRECTORY_SEPARATOR, $destinationPath);

        if (! file_exists($sourcePath)) {
            Log::error("DOCX no encontrado: {$sourcePath}");

            return false;
        }

        $outDir = dirname($destinationPath);
        if (! is_dir($outDir)) {
            @mkdir($outDir, 0775, true);
        }

        if (file_exists($destinationPath)) {
            @unlink($destinationPath);
            clearstatcache(true, $destinationPath);
        }

        $soffice = self::resolveSofficeBinary();
        if ($soffice === null) {
            Log::error('No se encontró el ejecutable de LibreOffice. Configure LIBREOFFICE_PATH en .env o instale libreoffice en el servidor.');

            return false;
        }

        $profileDir = str_replace(['/', '\\'], DIRECTORY_SEPARATOR, storage_path('app_lidiag/lo_profile'));
        if (! is_dir($profileDir)) {
            @mkdir($profileDir, 0775, true);
        }

        $normalizedProfile = str_replace(['\\', ' '], ['/', '%20'], $profileDir);
        $profileUri = 'file:///'.ltrim($normalizedProfile, '/');

        $command = '';
        $output = '';

        try {
            $envPrefix = PHP_OS_FAMILY !== 'Windows' ? 'HOME='.escapeshellarg($profileDir).' ' : '';
            $command = $envPrefix.escapeshellarg($soffice)." \"-env:UserInstallation={$profileUri}\" --headless --norestore --convert-to pdf --outdir ".escapeshellarg($outDir).' '.escapeshellarg($sourcePath);

            $output = shell_exec($command.' 2>&1');
        } catch (\Throwable $e) {
            Log::error('Error ejecutando comando de conversión: '.$e->getMessage());

            return false;
        }

        for ($attempt = 0; $attempt < 80; $attempt++) {
            clearstatcache(true, $destinationPath);
            if (file_exists($destinationPath) && filesize($destinationPath) > 0) {
                return true;
            }
            usleep(250000); // Esperar 250ms
        }

        Log::error("Error convirtiendo DOCX a PDF (archivo no generado). Comando: {$command}. Salida: {$output}");

        return false;
    }
}
