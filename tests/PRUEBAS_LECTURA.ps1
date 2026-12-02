# Ejecutar desde PowerShell 7 con los 4 contenedores arriba.
$ErrorActionPreference = 'Stop'
$base = 'http://localhost:9001'
$usuario = Read-Host 'Usuario (por ejemplo power_admin)'
$segura = Read-Host 'Contrasena' -AsSecureString
$clave = ConvertFrom-SecureString -SecureString $segura -AsPlainText
$body = @{ username=$usuario; password=$clave } | ConvertTo-Json -Compress
Remove-Variable clave
$login = Invoke-RestMethod -Method Post -Uri "$base/api/auth/login" -Body $body -ContentType 'application/json'
Remove-Variable body
if (!$login.success -or !$login.data.token) { throw 'Login fallido' }
$headers = @{ Authorization = "Bearer $($login.data.token)" }
foreach ($modulo in @('entrenadores','ejercicios','rutinas')) {
    Write-Host "`n=== $modulo ===" -ForegroundColor Cyan
    $respuesta = Invoke-RestMethod -Method Get -Uri "${base}/api/${modulo}?page=1&limit=10" -Headers $headers
    if (!$respuesta.success) { throw "Respuesta incorrecta en $modulo" }
    $respuesta | ConvertTo-Json -Depth 7
}
Write-Host "`nPruebas de lectura terminadas sin modificar MySQL." -ForegroundColor Green
