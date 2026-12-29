# Runbook de Migración a Linux (Ubuntu/Debian) — LIDiag y LIDiag Reportes

**Fecha:** 2026-12-23  
**Alcance:** Migración completa de **LIDiag Central** y **LIDiag Reportes** desde Windows/Laragon (`10.35.47.4` / `10.35.47.5`) hacia dos servidores **Linux (Ubuntu/Debian)** con **cambio de direccionamiento IP**.  
**Artefactos:** [`deploy/linux-migration/`](../deploy/linux-migration/)

---

## 1. Resumen de Arquitectura y Matriz de Direccionamiento IP

Complete los valores reales de destino antes de iniciar la ventana de corte.

| Componente | IP / Host Actual | Nueva IP / Host Destino | Puerto(s) | Notas |
| :--- | :--- | :--- | :--- | :--- |
| **LIDiag Central** | `10.35.47.4` (`lidiag.com`) | `<NEW_IP_LIDIAG>` (`lidiag.com`) | `80`, `443` (público/MPLS), `22` (SSH) | Apache2 + PHP 8.4-FPM + MySQL 8 + Whisper (`127.0.0.1:8001` solo local) |
| **LIDiag Reportes** | `10.35.47.5` (`lidiag-reportes.com`) | `<NEW_IP_REPORTES>` (`lidiag-reportes.com`) | `80`, `443` (público/MPLS), `22` (SSH) | Apache2 SSL directo + PHP-FPM (`>=8.2`, recomendado `8.4`) + MySQL 8 |
| **NAS QNAP (Backups/DICOM)** | `10.35.47.21` | `10.35.47.21` *(confirmar)* | `445` (SMB) | Respaldos de sedes PACS |
| **SAHI SQL Server (HIS)** | `172.16.5.6` *(y por sede en `config_sedes`)* | Sin cambio *(confirmar)* | `1433` (TCP) | Autorizar `<NEW_IP_LIDIAG>` en firewall/ACL SQL Server |
| **PACS Dcm4chee (Sedes)** | Ver `config_sedes.ip_dcm` | Sin cambio *(confirmar)* | `3306` (MySQL), `8080`/`8443` (WADO/Oviyam), `11112` (DICOM) | Crear/actualizar `GRANT` MySQL para `<NEW_IP_LIDIAG>` |
| **TeleRadiología Externa** | `ris.tlimagen.com` | Sin cambio | `443` (HTTPS salida/webhook entrada) | Si hay whitelist de IP, notificar `<NEW_IP_LIDIAG>` / IP pública |
| **Meta WhatsApp API / Webhook** | `graph.facebook.com` / `https://lidiag.com/...` | Sin cambio de URL | `443` (HTTPS) | Actualizar registro DNS `lidiag.com` |
| **Telegram Bot API** | `api.telegram.org` | Sin cambio | `443` (HTTPS salida) | Servicio residente `lidiag-telegram-bot.service` |
| **Transcriptor Whisper STT** | `http://localhost:8001` | `http://127.0.0.1:8001` (loopback) | `8001` (**BLOQUEAR** hacia exterior) | Gestionado por `lidiag-transcriptor.service` |

### Matriz mínima de reglas de firewall / ACL

- [ ] **Internet → LIDiag (`<NEW_IP_LIDIAG>`):** TCP `80`, `443`.
- [ ] **Internet → LIDiag Reportes (`<NEW_IP_REPORTES>`):** TCP `80`, `443`.
- [ ] **Administración → Ambos servidores:** TCP `22` (SSH restringido a IPs de TI/VPN).
- [ ] **LIDiag (`<NEW_IP_LIDIAG>`) → LIDiag Reportes (`<NEW_IP_REPORTES>`):** TCP `443` (API `/api/almacenarLectura` firmada con HMAC-SHA256).
- [ ] **Sedes PACS (MPLS) → LIDiag (`<NEW_IP_LIDIAG>`):** TCP `443` (subida de backups `upload-dcm`, telemetría, dosimetría).
- [ ] **LIDiag (`<NEW_IP_LIDIAG>`) → SAHI SQL Server:** TCP `1433` (todas las sedes configuradas en `config_sedes`).
- [ ] **LIDiag (`<NEW_IP_LIDIAG>`) → Sedes PACS Dcm4chee:** TCP `3306` (MySQL `pacsdb`) y puerto HTTP/HTTPS de WADO/Oviyam.
- [ ] **LIDiag (`<NEW_IP_LIDIAG>`) → Internet:** TCP `443` (Telegram, Meta WhatsApp, TeleRadiología), TCP `465`/`587` (SMTP).

---

## 2. Cronograma y Estimación Real de Tiempos

La migración separa el **trabajo previo en caliente (0 min de caída)** de la **ventana de corte real (downtime)**.

### 2.1 Inventario Real de Producción y Tiempos Recalculados

**Versiones y volúmenes medidos en producción:**

| Servidor | PHP | MySQL | Tamaño Proyecto | Tamaño BD | Notas de paridad |
| :--- | :--- | :--- | :--- | :--- | :--- |
| **LIDiag producción** | `8.4.12` (NTS) | `8.4.3` | **10.02 GB** *(~5–8 GB storage transferible excluyendo `vendor`/`node_modules`)* | **693.95 MB** | Usar **`LIDIAG_PHP_VERSION="8.4"`** y **`LIDIAG_MYSQL_84="true"`** (`--mysql-84`) para evitar downgrade `8.4 → 8.0` |
| **LIDiag Reportes producción** | `8.2.34` (ZTS) | `8.0.30` | **21.8 GB** *(mayormente PDFs en `storage/app/reporte_lecturas/`)* | **~35 MB** *(backup actual; export/import < 30 s)* | Usar **`REPORTES_PHP_VERSION="8.2"`** y **MySQL 8.0** nativo de Ubuntu/Debian |

> **Recomendación de transferencia (`21.8 GB` de PDFs):** Los archivos `.pdf` ya están comprimidos internamente. En enlaces LAN/Datacenter de **1 Gbps**, transfiere con `rsync -a` (sin `-z`) o `tar | ssh` para no saturar CPU intentando recomprimir PDFs. Además, `01_exportar_windows.ps1` ya incluye `--set-gtid-purged=OFF` para evitar errores `ERROR 1227` en MySQL `8.0`/`8.4`.

| Bloque | Tipo | Tiempo estimado | Detalle |
| :--- | :--- | :--- | :--- |
| **Fase 0 — Preparación y aprovisionamiento** | Sin corte (0 min) | **1.5 – 2.5 h** | Firewall/ACLs, `02_provision_lidiag_ubuntu.sh --mysql-84` + `03_provision_reportes_ubuntu.sh --php-version 8.2` en paralelo (incluye compilación PECL `sqlsrv`/`pdo_sqlsrv`, LibreOffice, FFmpeg, venv Whisper CPU + modelo `base`), creación de BDs y clonado de repos |
| **Fase 0 — Pre-sincronización `storage/` (~27–30 GB reales)** | Sin corte (0 min) | **6 min – 1.8 h** *(según enlace)* | **1 Gbps (LAN/DC):** `6 – 12 min` · **100 Mbps:** `45 – 60 min` · **50 Mbps:** `1.5 – 1.8 h` |
| **Fase 1 — Congelamiento + Exportación Windows** | **Con corte** | **5 – 10 min** | `artisan down`, detener tareas programadas/Whisper y ejecutar `01_exportar_windows.ps1` en ambos servidores (`lidiag` BD 694 MB + `lidiag_reportes`) |
| **Fase 2 — Delta `storage/` + Dumps + Importación** | **Con corte** | **15 – 28 min** | Delta `rsync` final + dumps `*_clean.sql` (`3–8 min`) + importación MySQL, Composer, build/migraciones, permisos `www-data`, cachés y reinicio (`12–20 min`, primero `reportes`, luego `lidiag`) |
| **Fase 3 y 4 — DNS/TLS + Verificación + Smoke Tests** | **Con corte** | **10 – 17 min** | Cambio DNS/NAT (TTL 300s), Certbot TLS, `05_verificar_post_migracion.sh` y pruebas funcionales end-to-end |
| **Post-corte — Sedes PACS (`mpls_host`) + Monitoreo** | Sin corte clínico | **30 – 60 min** (+72h rollback) | Actualizar `config.json` en ~7 sedes (~5–10 min/sede). Mientras tanto, el fallback público `https://lidiag.com` sigue recibiendo respaldos |

> **Resumen ejecutivo con datos reales de producción:**  
> - **Trabajo previo en caliente (`provision` + `presync`):** **~2 a 4 horas** (0 min de indisponibilidad, 1–2 días antes).  
> - **Ventana de corte real (downtime):** **30 a 55 minutos** (se recomienda agendar una ventana nocturna o fin de semana de **1.5 horas** con colchón de seguridad/rollback).

### 2.2 Ejecución rápida con el Orquestador Automatizado

Copia [`migracion.conf.example`](../deploy/linux-migration/migracion.conf.example) a `migracion.conf`, completa las IPs/credenciales y ejecuta en orden:

```powershell
# 1. Validar configuracion, herramientas y SSH (dry-run recomendado primero)
.\deploy\linux-migration\migrar_ecosistema.ps1 -ConfigFile .\deploy\linux-migration\migracion.conf -Phase preflight -DryRun
.\deploy\linux-migration\migrar_ecosistema.ps1 -ConfigFile .\deploy\linux-migration\migracion.conf -Phase preflight

# 2. Aprovisionar ambos Ubuntu, crear BDs y clonar repos (en caliente, 0 downtime)
.\deploy\linux-migration\migrar_ecosistema.ps1 -ConfigFile .\deploy\linux-migration\migracion.conf -Phase provision

# 3. Pre-sincronizar storage/ y parchear .env para Linux e IPs nuevas (en caliente, 0 downtime)
.\deploy\linux-migration\migrar_ecosistema.ps1 -ConfigFile .\deploy\linux-migration\migracion.conf -Phase presync

# --- INICIO VENTANA DE CORTE (detener sitios/tareas en Windows primero) ---

# 4. Exportar dumps MySQL saneados + SHA-256 + parche JSON para sedes PACS
.\deploy\linux-migration\migrar_ecosistema.ps1 -ConfigFile .\deploy\linux-migration\migracion.conf -Phase export

# 5. Delta final + importar BDs + desplegar (orden automatico: reportes -> lidiag)
.\deploy\linux-migration\migrar_ecosistema.ps1 -ConfigFile .\deploy\linux-migration\migracion.conf -Phase cutover

# 6. Verificar salud integral de ambos servidores (SAHI, PACS, LibreOffice, Whisper, vistas SQL)
.\deploy\linux-migration\migrar_ecosistema.ps1 -ConfigFile .\deploy\linux-migration\migracion.conf -Phase verify
```

Desde Linux/Git Bash también puede ejecutarse directamente `bash deploy/linux-migration/migrar_ecosistema.sh --config migracion.conf --phase <fase>`.

---

## 3. Inventario de Scripts en `deploy/linux-migration/`

| Archivo | Dónde ejecutar | Función |
| :--- | :--- | :--- |
| `01_exportar_windows.ps1` | Servidores Windows actuales | Exporta dump MySQL, sanea `DEFINER`, calcula SHA-256 e inventario JSON de tablas/vistas/storage |
| `02_provision_lidiag_ubuntu.sh` | Nuevo Ubuntu/Debian LIDiag | Instala PHP 8.4, `sqlsrv`/`pdo_sqlsrv`, ODBC 18, Apache2, MySQL 8, Node 20, Composer, `patch`, FFmpeg, LibreOffice, fuentes, venv Whisper, systemd y cron |
| `03_provision_reportes_ubuntu.sh` | Nuevo Ubuntu/Debian Reportes | Instala PHP-FPM, Apache2 SSL directo, MySQL 8, Node 20, Composer, Certbot y UFW |
| `04_importar_y_aplicar_linux.sh` | Ambos Linux destino | Verifica SHA-256, sanea/importa BD, restaura storage, aplica permisos `www-data`, corre Composer/NPM/migraciones/caches y reinicia servicios |
| `05_verificar_post_migracion.sh` | Ambos Linux destino | Smoke tests automatizados (`[PASS]`/`[WARN]`/`[FAIL]`) de extensiones, BD, vistas, LibreOffice headless, Whisper `:8001`, permisos, HTTPS, SAHI y PACS |
| `templates/` | Plantillas | `.env.lidiag.linux.example`, `.env.reportes.linux.example`, `apache-*.conf`, `*.service`, `lidiag-scheduler.cron`, `mysqld-lidiag.cnf` |

---

## 4. Fase 0 — Preparación Pre-Migración (48–72 horas antes)

- [ ] **DNS:** Bajar el TTL de los registros `A` de `lidiag.com` y `lidiag-reportes.com` a `300` segundos.
- [ ] **Red y Firewall:** Confirmar asignación de `<NEW_IP_LIDIAG>` y `<NEW_IP_REPORTES>` y solicitar apertura de todas las reglas de la matriz de firewall anterior.
- [ ] **MySQL PACS en sedes:** Garantizar permisos de conexión remota desde `<NEW_IP_LIDIAG>` (conservando temporalmente los de `10.35.47.4` para rollback).
- [ ] **Aprovisionar servidor LIDiag (Ubuntu/Debian):**
  ```bash
  sudo bash deploy/linux-migration/02_provision_lidiag_ubuntu.sh \
    --domain lidiag.com \
    --new-ip <NEW_IP_LIDIAG> \
    --reportes-ip <NEW_IP_REPORTES>
  ```
- [ ] **Aprovisionar servidor LIDiag Reportes (Ubuntu/Debian):**
  ```bash
  sudo bash deploy/linux-migration/03_provision_reportes_ubuntu.sh \
    --domain lidiag-reportes.com \
    --new-ip <NEW_IP_REPORTES> \
    --lidiag-ip <NEW_IP_LIDIAG>
  ```
- [ ] **Nota crítica MySQL 8 (`lower_case_table_names`):** En Linux MySQL 8 distingue mayúsculas/minúsculas en nombres de tablas por defecto. Si requieres compatibilidad `lower_case_table_names=1`, configúralo en `/etc/mysql/mysql.conf.d/99-lidiag.cnf` **antes** de inicializar `/var/lib/mysql`.
- [ ] **Clonar repositorios** en `/var/www/lidiag` y `/var/www/lidiag-reportes` y verificar que `APP_KEY` y `API_HMAC_SECRET` se conserven idénticos a producción actual.
- [ ] **Pre-copia en caliente de storage** (reduce la ventana de corte): sincronizar `storage/app/` (y `storage/app_lidiag/microdicom/` en `lidiag`) hacia los nuevos servidores usando `rsync` o archivo comprimido.
- [ ] **Preparar venv Whisper en LIDiag** (si no existía `requirements.txt` durante el primer aprovisionamiento, volver a correr `02_provision_lidiag_ubuntu.sh --skip-ufw` o ejecutar solo la sección de venv + descarga del modelo `base`).
- [ ] **Crear bases de datos y usuarios MySQL** en cada nuevo servidor (`lidiag` / `lidiag_app` y `lidiag_reportes` / `lidiag_reportes_app`).
- [ ] **Confirmar en `.env` de LIDiag Reportes:** `TRUSTED_PROXIES=` **VACÍO** (Apache sirve directo, sin reverse proxy) y `SESSION_SECURE_COOKIE=true`.

---

## 5. Fase 1 — Ventana de Corte (Congelamiento y Exportación en Windows)

- [ ] Comunicar inicio de ventana de mantenimiento y activar `php artisan down` en ambos servidores Windows (o detener sitios en Apache/Laragon).
- [ ] Detener tareas programadas en Windows (`LIDiag_Laravel_Scheduler`, `LIDiag_Backup_Central`, tarea del Bot Telegram, y proceso FastAPI/Whisper puerto `8001`).
- [ ] Exportar **LIDiag** en el servidor Windows `10.35.47.4`:
  ```powershell
  .\deploy\linux-migration\01_exportar_windows.ps1 `
    -AppRole lidiag `
    -ProjectPath "C:\laragon\www\lidiag" `
    -OutputDir "C:\Migracion_Linux\lidiag" `
    -LinuxTargetUserHost "root@<NEW_IP_LIDIAG>"
  ```
- [ ] Exportar **LIDiag Reportes** en el servidor Windows `10.35.47.5`:
  ```powershell
  .\01_exportar_windows.ps1 `
    -AppRole reportes `
    -ProjectPath "C:\laragon\www\lidiag-reportes" `
    -OutputDir "C:\Migracion_Linux\reportes" `
    -LinuxTargetUserHost "root@<NEW_IP_REPORTES>"
  ```
- [ ] Transferir dumps `*_clean.sql`, `*.sha256` y `manifest_inventario_*.json` hacia `/tmp/migracion_lidiag/` en cada servidor Linux.
- [ ] Ejecutar sincronización **delta final** de `storage/app/` (y `storage/app_lidiag/microdicom/` en `lidiag`).

---

## 6. Fase 2 — Importación de BD, Storage y Despliegue en Linux

- [ ] Crear `/var/www/lidiag/.env` partiendo de [`templates/.env.lidiag.linux.example`](../deploy/linux-migration/templates/.env.lidiag.linux.example), conservando `APP_KEY`, `API_HMAC_SECRET`, `TELERADIOLOGIA_HMAC_SECRET`, tokens de WhatsApp/Telegram y credenciales SMTP/SAHI/PACS reales.
- [ ] Crear `/var/www/lidiag-reportes/.env` partiendo de [`templates/.env.reportes.linux.example`](../deploy/linux-migration/templates/.env.reportes.linux.example), conservando `APP_KEY` y el mismo `API_HMAC_SECRET`.
- [ ] Ejecutar despliegue e importación en **LIDiag**:
  ```bash
  sudo bash /var/www/lidiag/deploy/linux-migration/04_importar_y_aplicar_linux.sh \
    --role lidiag \
    --app-dir /var/www/lidiag \
    --sql-dump /tmp/migracion_lidiag/dump_lidiag_*_clean.sql
  ```
- [ ] Ejecutar despliegue e importación en **LIDiag Reportes**:
  ```bash
  sudo bash deploy/linux-migration/04_importar_y_aplicar_linux.sh \
    --role reportes \
    --app-dir /var/www/lidiag-reportes \
    --sql-dump /tmp/migracion_lidiag/dump_reportes_*_clean.sql
  ```
  > **Recordatorio obligatorio en `lidiag-reportes`:** el script ejecuta `php artisan config:clear` y `php artisan view:clear` (sin limpiar vistas compiladas, `fec_lectura` puede mostrarse como `—` sin error visible).
- [ ] Comparar conteos de tablas, vistas y número de archivos en `storage/` contra `manifest_inventario_*.json`.
- [ ] Instalar o emitir certificados TLS con Certbot en ambos servidores:
  ```bash
  sudo certbot --apache -d lidiag.com -d www.lidiag.com
  sudo certbot --apache -d lidiag-reportes.com -d www.lidiag-reportes.com
  ```

---

## 7. Fase 3 — Cambio de Direccionamiento IP e Integraciones

- [ ] En `/var/www/lidiag/.env`, verificar las variables de red y binarios Linux:
  - `MPLS_CENTRAL_HOST=<NEW_IP_LIDIAG>`
  - `URL_API_REPORTES=https://<NEW_IP_REPORTES>`
  - `URL_PORTAL_REPORTES=https://lidiag-reportes.com/`
  - `SANCTUM_STATEFUL_DOMAINS=lidiag.com,lidiag.com:443,<NEW_IP_LIDIAG>`
  - `TRUSTED_HOSTS=lidiag.com,<NEW_IP_LIDIAG>`
  - `CORS_ALLOWED_ORIGINS=https://lidiag.com,https://lidiag.com:443`
  - `LIBREOFFICE_PATH=/usr/bin/soffice`
  - `FFMPEG_BINARIES=/usr/bin/ffmpeg`
  - `FFPROBE_BINARIES=/usr/bin/ffprobe`
  - `MYSQLDUMP_PATH=/usr/bin/mysqldump`
  - `BACKUP_DESTINATION_PATH=/var/backups/lidiag`
  - `BACKUP_DCM_DESTINATION_PATH=/var/backups/lidiag/dcm_sedes`
  - Tras cualquier edición de `.env` en `lidiag`, ejecutar `sudo -u www-data php artisan config:cache`.
- [ ] **Agentes en Sedes PACS (`agente_backups_dcm/config.json`):** actualizar en **todas** las sedes hospitalarias:
  - `"mpls_host": "<NEW_IP_LIDIAG>"`
  - `"api_url": "https://<NEW_IP_LIDIAG>/api/dosimetria/registros"` (o `https://lidiag.com/api/dosimetria/registros`)
  - Si se despliega un nuevo `backup_dcm_agent.py` en sedes, actualizar también `DEFAULT_MPLS_HOST` o asegurarse de que `config.json` incluya `"mpls_host"`.
- [ ] **Permisos MySQL en servidores PACS:** confirmar que `<NEW_IP_LIDIAG>` pueda ejecutar consultas `SELECT`/`DELETE` sobre `pacsdb` (`study`, `mwl_item`) y dumps de respaldo.
- [ ] **SAHI SQL Server:** validar que no existan bloqueos por IP de origen para `<NEW_IP_LIDIAG>` en las sedes activas.
- [ ] **TeleRadiología / Proveedores externos:** actualizar whitelist de IP de origen si aplica; confirmar URL del webhook entrante (`https://lidiag.com/...`).
- [ ] **Meta WhatsApp Webhook:** confirmar accesibilidad HTTPS pública de `https://lidiag.com` con verify token `lidiag_whatsapp_2026`.
- [ ] **Cambio de DNS / NAT:** apuntar `lidiag.com` → nueva IP pública/NAT de `<NEW_IP_LIDIAG>` y `lidiag-reportes.com` → nueva IP pública/NAT de `<NEW_IP_REPORTES>`.
- [ ] **Habilitar UFW** en ambos servidores tras confirmar acceso SSH: `sudo ufw enable`.

---

## 8. Fase 4 — Verificación Post-Migración (Smoke Tests)

### 8.1 Verificación automatizada

- [ ] En **LIDiag Linux**:
  ```bash
  sudo bash /var/www/lidiag/deploy/linux-migration/05_verificar_post_migracion.sh \
    --role lidiag \
    --url https://lidiag.com \
    --reportes-url https://<NEW_IP_REPORTES> \
    --check-sahi \
    --check-pacs \
    --run-backup-test
  ```
- [ ] En **LIDiag Reportes Linux**:
  ```bash
  sudo bash deploy/linux-migration/05_verificar_post_migracion.sh \
    --role reportes \
    --url https://lidiag-reportes.com
  ```

### 8.2 Pruebas funcionales end-to-end

- [ ] **Auth y SPA (LIDiag):** iniciar sesión en `https://lidiag.com`, verificar permisos Spatie y ausencia de errores 401/419/CORS en consola del navegador.
- [ ] **Admisión SAHI:** consultar atenciones recientes (RX/Ecografías) comprobando conexión `sqlsrv`/`pdo_sqlsrv`.
- [ ] **Lectura → PDF → Portal:** generar lectura de prueba, validar PDF generado por LibreOffice headless (fuentes y acentos correctos), enviar a `lidiag-reportes` y verificar que en `https://lidiag-reportes.com/home` la fecha (`fec_lectura`) se muestre correctamente y el PDF descargue.
- [ ] **Audio y Transcripción:** subir/grabar un audio corto, confirmar conversión FFmpeg a MP3 64kbps y transcripción automática vía FastAPI/Whisper (`127.0.0.1:8001`).
- [ ] **PACS / Worklist / Oviyam:** abrir visor DICOM, verificar descarga ZIP (`DicomBurnerController::generateZip`) y reconciliación de `mwl_item`.
- [ ] **Bot Telegram:** confirmar respuesta de `lidiag-telegram-bot.service` (`journalctl -u lidiag-telegram-bot -n 50`).
- [ ] **Correo SMTP:** enviar una notificación de lectura de prueba y validar que el enlace apunte a `https://lidiag-reportes.com/`.
- [ ] **Agentes de sedes:** ejecutar manualmente un respaldo en una sede piloto y verificar recepción en `upload-dcm` vía `<NEW_IP_LIDIAG>` (`storage/logs/laravel.log` y panel `/seguridad-backups`).

---

## 9. Limitaciones Conocidas en Linux

- **Grabación física de CD/DVD (`DicomBurnerController::burn()`):** depende de `resources/burner/burner.exe` y PowerShell (`Get-WmiObject` / `DriveInfo`), por lo que **no funciona en Linux**. Si una sede requiere quemado físico de CD/DVD, debe ejecutarse desde una estación cliente Windows; la generación y descarga de paquetes **ZIP DICOM** (`generateZip`) sí funciona completamente en Linux.
- **LibreOffice headless y fuentes:** las plantillas `.docx` creadas en Windows pueden presentar ligeros cambios de salto de página en Linux; el script `02_provision_lidiag_ubuntu.sh` instala `fonts-liberation`, `fonts-crosextra-carlito` (métrica compatible con Calibri) y `fonts-crosextra-caladea` (métrica compatible con Cambria) para minimizar diferencias.
- **Whisper en CPU:** `lidiag-transcriptor.service` se ejecuta con `--workers 1` para no duplicar memoria RAM del modelo `base`. Mantener `TRANSCRIPTOR_TIMEOUT=300` en `.env`.

---

## 10. Plan de Rollback (Ventana de Contingencia 72h)

Mantener los servidores Windows (`10.35.47.4` y `10.35.47.5`) **encendidos pero en modo mantenimiento / sin tareas programadas** durante al menos 72 horas tras el corte.

Si ocurre un fallo bloqueante dentro de las primeras horas:
1. [ ] Revertir registros DNS/NAT de `lidiag.com` → servidor Windows `10.35.47.4` y `lidiag-reportes.com` → servidor Windows `10.35.47.5`.
2. [ ] Si ya hubo escrituras en Linux durante el periodo activo, exportar un dump delta/completo desde Linux antes de reactivar Windows.
3. [ ] Reactivar Apache/Laragon, `php artisan up`, tareas programadas (`LIDiag_Laravel_Scheduler`, `LIDiag_Backup_Central`, Telegram Bot) y servicio Whisper en Windows.
4. [ ] Revertir `mpls_host` en `config.json` de sedes que se hubieran actualizado a `<NEW_IP_LIDIAG>`.
