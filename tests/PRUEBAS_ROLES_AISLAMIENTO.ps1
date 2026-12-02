#requires -Version 7.0
<#
SistemaGimnasio: controles de roles y aislamiento entre gimnasios.
No crea, edita ni elimina registros: solo usa GET, login y POST que debe devolver 403.
No registra contrasenas ni tokens en el archivo de resultados.
Usuarios de ejemplo del script SQL: power_admin, titan_admin,
power_entrenador, power_cliente1.
#>
$ErrorActionPreference = 'Stop'
$Base = 'http://localhost:9001'
$Web = 'http://localhost:8082'
$Ok = 0
$ErrorCount = 0
$Omitidas = 0
$Detalles = [System.Collections.Generic.List[string]]::new()

function Solicitud {
    param(
        [string]$Metodo,
        [string]$Url,
        [hashtable]$Headers = @{},
        [object]$Body = $null
    )
    $p = @{
        Uri = $Url
        Method = $Metodo
        Headers = $Headers
        TimeoutSec = 40
        SkipHttpErrorCheck = $true
        ErrorAction = 'Stop'
    }
    if ($null -ne $Body) {
        $p.ContentType = 'application/json'
        $p.Body = ConvertTo-Json -InputObject $Body -Depth 10 -Compress
    }
    $r = Invoke-WebRequest @p
    $json = $null
    try { $json = $r.Content | ConvertFrom-Json -Depth 30 -ErrorAction Stop }
    catch { }
    [pscustomobject]@{ Codigo = [int]$r.StatusCode; Json = $json; Texto = [string]$r.Content }
}
function Verificar {
    param([string]$Nombre, [bool]$Cumple, [string]$Detalle)
    if ($Cumple) {
        $script:Ok++
        $script:Detalles.Add("- [OK] $Nombre")
        Write-Host "  [OK] $Nombre" -ForegroundColor Green
    } else {
        $script:ErrorCount++
        $script:Detalles.Add("- [ERROR] $Nombre — $Detalle")
        Write-Host "  [ERROR] $Nombre — $Detalle" -ForegroundColor Red
    }
}
function Omitir([string]$Motivo) {
    $script:Omitidas++
    $script:Detalles.Add("- [OMITIDA] $Motivo")
    Write-Host "  [OMITIDA] $Motivo" -ForegroundColor Yellow
}
function LlamadaComprobada {
    param(
        [string]$Nombre, [string]$Metodo, [string]$Url,
        [hashtable]$Headers = @{}, [int[]]$Esperados = @(200),
        [object]$Body = $null
    )
    try {
        $r = Solicitud -Metodo $Metodo -Url $Url -Headers $Headers -Body $Body
        $exito = ($Esperados -contains $r.Codigo)
        if ($exito -and $r.Json -and ($r.Codigo -ge 400)) {
            $exito = $r.Json.success -ne $true
        }
        Verificar -Nombre $Nombre -Cumple $exito -Detalle "HTTP $($r.Codigo); esperados: $($Esperados -join ', ')"
        return $r
    } catch {
        Verificar -Nombre $Nombre -Cumple $false -Detalle $_.Exception.Message
        return $null
    }
}
function IniciarSesion {
    param([string]$Etiqueta,[string]$UsuarioSugerido,[bool]$Obligatoria=$false)
    $mensaje = "Usuario $Etiqueta [$UsuarioSugerido] (Enter=usar sugerido"
    if (!$Obligatoria) { $mensaje += ', escribir - para omitir' }
    $mensaje += ')'
    $usuario = Read-Host $mensaje
    if ($usuario -eq '-' -and !$Obligatoria) {
        Omitir "Autenticacion $Etiqueta y pruebas dependientes"
        return $null
    }
    if ([string]::IsNullOrWhiteSpace($usuario)) { $usuario = $UsuarioSugerido }
    $segura = Read-Host "Contrasena para $usuario" -AsSecureString
    try {
        $clave = ConvertFrom-SecureString $segura -AsPlainText
        $r = Solicitud -Metodo POST -Url "$Base/api/auth/login" -Body @{ username = $usuario; password = $clave }
    } finally {
        Remove-Variable clave,segura -ErrorAction SilentlyContinue
    }
    $correcto = ($null -ne $r -and $r.Codigo -eq 200 -and ![string]::IsNullOrEmpty($r.Json.data.token))
    Verificar -Nombre "Login $Etiqueta ($usuario)" -Cumple $correcto -Detalle "HTTP $($r.Codigo)"
    if (!$correcto) {
        if ($Obligatoria) { throw "No se pudo iniciar sesion como $Etiqueta. Se detuvo la auditoria." }
        return $null
    }
    return [pscustomobject]@{
        Etiqueta = $Etiqueta
        Usuario = $usuario
        Headers = @{ Authorization = "Bearer $($r.Json.data.token)" }
        UsuarioId = [int]$r.Json.data.usuario.id
        GimnasioId = [int]$r.Json.data.usuario.gimnasio_id
        RolId = [int]$r.Json.data.usuario.rol_id
    }
}
function RevisarLectura([pscustomobject]$Actor,[string]$Recurso) {
    LlamadaComprobada -Nombre "$($Actor.Etiqueta): lista $Recurso" -Metodo GET `
        -Url "$Base/api/${Recurso}?page=1&limit=100" -Headers $Actor.Headers -Esperados @(200)
}
function IdsDe([object]$Respuesta) {
    $ids = @()
    if ($null -eq $Respuesta -or $null -eq $Respuesta.Json) { return $ids }
    foreach ($fila in @($Respuesta.Json.data)) {
        if ($null -ne $fila -and $null -ne $fila.id) { $ids += [int]$fila.id }
    }
    return $ids
}

Write-Host "`n=== SISTEMAGIMNASIO: SEGURIDAD, ROLES Y MULTI-GIMNASIO ===" -ForegroundColor Cyan
Write-Host 'Pruebas no destructivas. Se solicitan claves solo en memoria.'

Write-Host "`n1. Disponibilidad y JWT" -ForegroundColor Cyan
$null = LlamadaComprobada 'Business responde' GET "$Base/health" @{} @(200)
$null = LlamadaComprobada 'Sin JWT: no puede consultar sesion' GET "$Base/api/auth/me" @{} @(401)
$null = LlamadaComprobada 'Sin JWT: no puede leer rutinas' GET "$Base/api/rutinas" @{} @(401)
$null = LlamadaComprobada 'JWT invalido rechazado' GET "$Base/api/auth/me" @{Authorization='Bearer token_invalido_de_prueba'} @(401)

Write-Host "`n2. Administrador PowerFit (obligatorio)" -ForegroundColor Cyan
$power = IniciarSesion 'PowerFit Admin' 'power_admin' $true
Verificar 'Rol y gimnasio de PowerFit Admin' ($power.RolId -eq 1 -and $power.GimnasioId -gt 0) "Rol=$($power.RolId), gym=$($power.GimnasioId)"
$recursos = @('planes','clientes','membresias','pagos','asistencias','entrenadores','ejercicios','rutinas')
$registrosPower = @{}
foreach ($rec in $recursos) { $registrosPower[$rec] = RevisarLectura $power $rec }

Write-Host "`n3. Administrador de otro gimnasio (recomendado)" -ForegroundColor Cyan
$titan = IniciarSesion 'Titan Admin' 'titan_admin'
if ($titan) {
    Verificar 'Tenant distinto: PowerFit frente a Titan' ($power.GimnasioId -ne $titan.GimnasioId) "PowerFit=$($power.GimnasioId), Titan=$($titan.GimnasioId)"
    foreach ($rec in $recursos) {
        $rTitan = RevisarLectura $titan $rec
        $powerIds = @(IdsDe $registrosPower[$rec])
        $titanIds = @(IdsDe $rTitan)
        if ($powerIds.Count -eq 0 -or $titanIds.Count -eq 0) {
            Omitir "Comparacion ${rec}: falta algun registro para comparar"
            continue
        }
        $comunes = @($powerIds | Where-Object { $titanIds -contains $_ })
        Verificar "Listados aislados: $rec" ($comunes.Count -eq 0) "IDs compartidos: $($comunes -join ', ')"
        $idTitan = $titanIds[0]
        $null = LlamadaComprobada "PowerFit NO lee $rec/$idTitan de Titan" GET `
            "$Base/api/$rec/$idTitan" $power.Headers @(403,404)
        $idPower = $powerIds[0]
        $null = LlamadaComprobada "Titan NO lee $rec/$idPower de PowerFit" GET `
            "$Base/api/$rec/$idPower" $titan.Headers @(403,404)
    }
} else {
    Omitir 'Pruebas entre gimnasios no ejecutadas: requiere login Titan Admin'
}

Write-Host "`n4. Rol Entrenador (opcional)" -ForegroundColor Cyan
$trainer = IniciarSesion 'Entrenador' 'power_entrenador'
if ($trainer) {
    Verificar 'El entrenador pertenece a PowerFit y tiene rol 2' ($trainer.RolId -eq 2 -and $trainer.GimnasioId -eq $power.GimnasioId) "Rol=$($trainer.RolId), gym=$($trainer.GimnasioId)"
    $null = RevisarLectura $trainer 'ejercicios'
    $null = RevisarLectura $trainer 'rutinas'
    $null = LlamadaComprobada 'Entrenador NO crea planes' POST "$Base/api/planes" $trainer.Headers @(403) @{}
    $null = LlamadaComprobada 'Entrenador NO crea clientes' POST "$Base/api/clientes" $trainer.Headers @(403) @{}
    $null = LlamadaComprobada 'Entrenador NO crea entrenadores' POST "$Base/api/entrenadores" $trainer.Headers @(403) @{}
    if ($titan) {
                $otroR = RevisarLectura $titan 'rutinas'
        $otrosIds = @(IdsDe $otroR)
        if ($otrosIds.Count -gt 0) {
            $null = LlamadaComprobada 'Entrenador NO lee rutina Titan' GET `
                "$Base/api/rutinas/$($otrosIds[0])" $trainer.Headers @(403,404)
        }
    }
} else { Omitir 'Comprobaciones de rol Entrenador no ejecutadas' }

Write-Host "`n5. Rol Cliente (opcional)" -ForegroundColor Cyan
$client = IniciarSesion 'Cliente' 'power_cliente1'
if ($client) {
    Verificar 'El cliente pertenece a PowerFit y tiene rol 3' ($client.RolId -eq 3 -and $client.GimnasioId -eq $power.GimnasioId) "Rol=$($client.RolId), gym=$($client.GimnasioId)"
    $null = RevisarLectura $client 'rutinas'
    $null = LlamadaComprobada 'Cliente NO crea rutinas' POST "$Base/api/rutinas" $client.Headers @(403) @{}
    $null = LlamadaComprobada 'Cliente NO crea ejercicios' POST "$Base/api/ejercicios" $client.Headers @(403) @{}
    $null = LlamadaComprobada 'Cliente NO crea entrenadores' POST "$Base/api/entrenadores" $client.Headers @(403) @{}
    $null = LlamadaComprobada 'Cliente NO crea planes' POST "$Base/api/planes" $client.Headers @(403) @{}
    if ($titan) {
        $otroR = RevisarLectura $titan 'rutinas'
        $otrosIds = @(IdsDe $otroR)
        if ($otrosIds.Count -gt 0) {
            $null = LlamadaComprobada 'Cliente NO lee rutina de Titan' GET `
                "$Base/api/rutinas/$($otrosIds[0])" $client.Headers @(403,404)
        }
    }
} else { Omitir 'Comprobaciones de rol Cliente no ejecutadas' }

Write-Host "`n6. Proxy y Swagger desde Docker Web" -ForegroundColor Cyan
$null = LlamadaComprobada 'Web responde /login' GET "$Web/login" @{} @(200)
$null = LlamadaComprobada 'Nginx reenvia JWT rechazado' GET "$Web/api/auth/me" @{} @(401)
try {
    $yaml = Invoke-WebRequest -Uri "$Web/api-docs/openapi.yaml" -TimeoutSec 20 -ErrorAction Stop
    if ($yaml.Content -is [byte[]]) {
        $yamlTexto = [System.Text.Encoding]::UTF8.GetString($yaml.Content)
    } else {
        $yamlTexto = [string]$yaml.Content
    }
    $yamlTexto = $yamlTexto.TrimStart([char]0xFEFF)
    $correcto = (
        $yaml.StatusCode -eq 200 -and
        $yamlTexto -match '(?m)^openapi:\s*3\.' -and
        $yamlTexto -match '(?m)^paths:\s*$'
    )
    Verificar 'OpenAPI real disponible (no fallback Angular)' $correcto "HTTP $($yaml.StatusCode)"
} catch {
    Verificar 'OpenAPI real disponible (no fallback Angular)' $false $_.Exception.Message
}

$fecha = Get-Date -Format 'yyyy-MM-dd HH:mm:ss'
$salida = @(
    '# SistemaGimnasio — Auditoria de roles y aislamiento',
    '',
    "Fecha local: $fecha",
    "Exitosas: $Ok  |  Fallidas: $ErrorCount  |  Omitidas: $Omitidas",
    '',
    'Pruebas ejecutadas solo con GET, login y POST con rol no autorizado.',
    'No se realizaron cambios intencionales a registros de negocio.',
    '',
    '## Detalle',
    ''
) + @($Detalles)
try {
    $carpeta = Join-Path (Get-Location) 'docs'
    New-Item -ItemType Directory -Path $carpeta -Force | Out-Null
    $archivo = Join-Path $carpeta 'RESULTADOS_ROLES_AISLAMIENTO.md'
    $salida | Set-Content -LiteralPath $archivo -Encoding utf8
    Write-Host "`nEvidencia guardada en docs/RESULTADOS_ROLES_AISLAMIENTO.md" -ForegroundColor Cyan
} catch { Write-Host "No fue posible escribir la evidencia: $_" -ForegroundColor Yellow }
Write-Host "`nRESULTADO: $Ok exitosas, $ErrorCount fallidas, $Omitidas omitidas." -ForegroundColor Cyan
if ($ErrorCount -gt 0) { exit 1 }
