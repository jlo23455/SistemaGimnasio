# PowerShell 7+. Sólo GET y POST login; no escribe registros de negocio.
$ErrorActionPreference = 'Stop'
$base = 'http://localhost:9001'
$aprobadas = 0
$fallidas = 0

function Revisar([string]$nombre,[string]$metodo,[string]$ruta,[int]$esperado,[hashtable]$headers=@{},[object]$body=$null) {
    $args = @{ Uri = "$base$ruta"; Method = $metodo; Headers = $headers; TimeoutSec = 40; SkipHttpErrorCheck = $true }
    if ($null -ne $body) { $args.Body = ($body | ConvertTo-Json -Depth 8); $args.ContentType = 'application/json' }
    try {
        $response = Invoke-WebRequest @args
        $status = [int]$response.StatusCode
        if ($status -ne $esperado) { throw "Esperado HTTP $esperado, recibido $status - $($response.Content)" }
        if ($status -eq 200) {
            $json = $response.Content | ConvertFrom-Json
            if ($ruta -ne '/health' -and $json.success -ne $true) { throw 'Respuesta sin success=true' }
        }
        $script:aprobadas++
        Write-Host "  [OK] $nombre ($status)" -ForegroundColor Green
        return $response
    } catch {
        $script:fallidas++
        Write-Host "  [ERROR] $nombre - $_" -ForegroundColor Red
        return $null
    }
}

Write-Host "`n=== SMOKE API SISTEMAGIMNASIO (SOLO LECTURA) ==="
$null = Revisar 'Business health' 'GET' '/health' 200
$null = Revisar 'Bloqueo sin JWT: /api/auth/me' 'GET' '/api/auth/me' 401
$null = Revisar 'Bloqueo sin JWT: /api/rutinas' 'GET' '/api/rutinas' 401
$usuario = Read-Host 'Usuario Administrador (ej. power_admin)'
$clave = Read-Host 'Contrasena' -AsSecureString
try {
    $password = ConvertFrom-SecureString $clave -AsPlainText
    $login = Revisar 'Autenticacion' 'POST' '/api/auth/login' 200 @{} @{ username=$usuario; password=$password }
} finally {
    Remove-Variable password,clave -ErrorAction SilentlyContinue
}
if ($null -eq $login) { throw 'No se pudo iniciar sesion. Se detienen pruebas protegidas.' }
$datos = $login.Content | ConvertFrom-Json
$headers = @{ Authorization = "Bearer $($datos.data.token)" }
$null = Revisar 'Sesion JWT' 'GET' '/api/auth/me' 200 $headers
foreach ($recurso in @('planes','clientes','membresias','pagos','asistencias','entrenadores','ejercicios','rutinas')) {
    $null = Revisar "Listado $recurso" 'GET' "/api/${recurso}?page=1&limit=10" 200 $headers
}
Write-Host "`nRESULTADO: $aprobadas exitosas, $fallidas fallidas. No se modificaron registros de negocio."
if ($fallidas -gt 0) { exit 1 }
