# SistemaGimnasio - pruebas funcionales de escritura de Entrenadores, Ejercicios y Rutinas
# PowerShell 7+. Solo crea registros de prueba, que al finalizar deja inactivos.
# No modifica entrenadores, ejercicios ni rutinas preexistentes.
# Requisito: Docker Data + Business + db activos y usuario Administrador.

Set-StrictMode -Version Latest
$ErrorActionPreference = 'Stop'
$base = 'http://localhost:9001'
$headers = @{}
$global:pruebasCorrectas = 0

function Afirmar([bool] $condicion, [string] $descripcion) {
    if (-not $condicion) { throw "FALLO: $descripcion" }
    $global:pruebasCorrectas++
    Write-Host "  [OK] $descripcion" -ForegroundColor Green
}

function Peticion {
    param(
        [Parameter(Mandatory)][ValidateSet('GET','POST','PUT','DELETE')][string]$Metodo,
        [Parameter(Mandatory)][string]$Ruta,
        [object]$Datos = $null,
        [int[]]$Esperado = @(200),
        [switch]$SinToken
    )
    $opciones = @{
        Method = $Metodo
        Uri = "${base}${Ruta}"
        SkipHttpErrorCheck = $true
        ErrorAction = 'Stop'
    }
    if (-not $SinToken) { $opciones.Headers = $headers }
    if ($null -ne $Datos) {
        $opciones.ContentType = 'application/json'
        $opciones.Body = ConvertTo-Json -InputObject $Datos -Depth 12 -Compress
    }
    $respuesta = Invoke-WebRequest @opciones
    $estado = [int]$respuesta.StatusCode
    if ($Esperado -notcontains $estado) {
        throw "HTTP $estado en $Metodo $Ruta (esperado $($Esperado -join '/')): $($respuesta.Content)"
    }
    if ([string]::IsNullOrWhiteSpace($respuesta.Content)) { return $null }
    return ($respuesta.Content | ConvertFrom-Json -Depth 25)
}

function Identificador($respuesta, [string]$contexto) {
    if (-not $respuesta.success -or $null -eq $respuesta.data -or $null -eq $respuesta.data.id) {
        throw "No se recibio ID valido: $contexto"
    }
    return [int]$respuesta.data.id
}

$trainerId = 0
$exerciseId = 0
$routineId = 0
$detailId = 0

Write-Host "`n=== SISTEMAGIMNASIO: PRUEBAS DE ESCRITURA ===" -ForegroundColor Cyan
Write-Host 'Se crearán registros de prueba inactivos al finalizar.'
Write-Host 'No se modificaran registros de entrenamiento existentes.'

$usuario = Read-Host 'Usuario Administrador (ej. power_admin)'
$securePassword = Read-Host 'Contrasena' -AsSecureString
$password = ConvertFrom-SecureString -SecureString $securePassword -AsPlainText
try {
    $credenciales = @{ username = $usuario; password = $password }
    $login = Peticion -Metodo POST -Ruta '/api/auth/login' -Datos $credenciales -SinToken
} finally {
    Remove-Variable password,credenciales -ErrorAction SilentlyContinue
}
if (-not $login.success -or -not $login.data.token) { throw 'No se pudo iniciar sesion' }
if ([int]$login.data.usuario.rol_id -ne 1) {
    throw 'Estas pruebas requieren una cuenta Administrador.'
}
$headers = @{ Authorization = "Bearer $($login.data.token)" }
$cliente = 2 # Esteban Rojas, cliente de PowerFit de los datos iniciales.
$tokenPrueba = [guid]::NewGuid().ToString('N').Substring(0,10)

try {
    Write-Host "`n1. Autenticacion" -ForegroundColor Cyan
    $noAutorizado = Peticion -Metodo GET -Ruta '/api/rutinas' -Esperado @(401) -SinToken
    Afirmar (-not $noAutorizado.success) 'Las rutas protegidas rechazan solicitudes sin JWT (401)'

    Write-Host "`n2. Entrenadores" -ForegroundColor Cyan
    $nuevoEntrenador = @{
        username = "qa_tr_$tokenPrueba"
        password = "Prueba!1$([guid]::NewGuid().ToString('N'))"
        nombre_completo = 'Entrenador Temporal QA'
        especialidad = 'Prueba automatizada'
        activo = 1
    }
    $creadoEntrenador = Peticion -Metodo POST -Ruta '/api/entrenadores' -Datos $nuevoEntrenador -Esperado @(201)
    $trainerId = Identificador $creadoEntrenador 'Entrenador'
    Afirmar ($trainerId -gt 0) "Crear entrenador de prueba (ID $trainerId)"
    $editadoEntrenador = Peticion -Metodo PUT -Ruta "/api/entrenadores/$trainerId" -Datos @{ especialidad = 'QA editada' }
    Afirmar ($editadoEntrenador.data.especialidad -eq 'QA editada') 'Editar especialidad del entrenador'

    Write-Host "`n3. Ejercicios" -ForegroundColor Cyan
    $creadoEjercicio = Peticion -Metodo POST -Ruta '/api/ejercicios' -Datos @{
        nombre = "Ejercicio temporal $tokenPrueba"
        descripcion = 'Movimiento creado por una prueba funcional'
        grupo_muscular = 'General'
        activo = 1
    } -Esperado @(201)
    $exerciseId = Identificador $creadoEjercicio 'Ejercicio'
    Afirmar ($exerciseId -gt 0) "Crear ejercicio de prueba (ID $exerciseId)"
    $editadoEjercicio = Peticion -Metodo PUT -Ruta "/api/ejercicios/$exerciseId" -Datos @{
        descripcion = 'Descripcion actualizada por QA'
    }
    Afirmar ($editadoEjercicio.data.descripcion -eq 'Descripcion actualizada por QA') 'Editar descripcion de ejercicio'

    Write-Host "`n4. Rutinas y detalles" -ForegroundColor Cyan
    # Rutina INACTIVA: no modifica la rutina activa que pudiera tener el cliente.
    $creadaRutina = Peticion -Metodo POST -Ruta '/api/rutinas' -Datos @{
        cliente_id = $cliente
        nombre = "Rutina temporal QA $tokenPrueba"
        objetivo = 'Validar CRUD sin modificar rutinas activas'
        observaciones = 'Registro academico de prueba'
        activa = 0
    } -Esperado @(201)
    $routineId = Identificador $creadaRutina 'Rutina'
    Afirmar ([int]$creadaRutina.data.activa -eq 0) "Crear rutina inactiva de prueba (ID $routineId)"
    $editadaRutina = Peticion -Metodo PUT -Ruta "/api/rutinas/$routineId" -Datos @{
        objetivo = 'Objetivo actualizado QA'
    }
    Afirmar ($editadaRutina.data.objetivo -eq 'Objetivo actualizado QA') 'Editar rutina'

    $creadoDetalle = Peticion -Metodo POST -Ruta "/api/rutinas/$routineId/detalles" -Datos @{
        ejercicio_id = $exerciseId
        numero_sesion = 1
        orden = 1
        series = 3
        repeticiones = 10
        descanso_segundos = 45
    } -Esperado @(201)
    $detailId = Identificador $creadoDetalle 'Detalle'
    Afirmar ($detailId -gt 0) "Agregar ejercicio a rutina (detalle ID $detailId)"
    $editadoDetalle = Peticion -Metodo PUT -Ruta "/api/rutinas/$routineId/detalles/$detailId" -Datos @{
        series = 4
        repeticiones = 12
    }
    Afirmar ([int]$editadoDetalle.data.series -eq 4 -and [int]$editadoDetalle.data.repeticiones -eq 12) 'Modificar series y repeticiones'
    $detalleListado = Peticion -Metodo GET -Ruta "/api/rutinas/$routineId/detalles"
    Afirmar (@($detalleListado.data).Count -ge 1) 'Consultar los detalles de rutina'

    Write-Host "`n5. Limpieza controlada" -ForegroundColor Cyan
    $detalleBorrado = Peticion -Metodo DELETE -Ruta "/api/rutinas/$routineId/detalles/$detailId"
    Afirmar ($detalleBorrado.success) 'Eliminar detalle de prueba'
    $detailId = 0
    $rutinaBaja = Peticion -Metodo DELETE -Ruta "/api/rutinas/$routineId"
    Afirmar ($rutinaBaja.success) 'Mantener la rutina de prueba inactiva'
    $rutinaFinal = Peticion -Metodo GET -Ruta "/api/rutinas/$routineId"
    Afirmar ([int]$rutinaFinal.data.activa -eq 0) 'Confirmar rutina inactiva'

    $ejercicioBaja = Peticion -Metodo DELETE -Ruta "/api/ejercicios/$exerciseId"
    Afirmar ($ejercicioBaja.success) 'Desactivar ejercicio de prueba'
    $ejercicioFinal = Peticion -Metodo GET -Ruta "/api/ejercicios/$exerciseId"
    Afirmar ([int]$ejercicioFinal.data.activo -eq 0) 'Confirmar ejercicio inactivo'

    $entrenadorBaja = Peticion -Metodo DELETE -Ruta "/api/entrenadores/$trainerId"
    Afirmar ($entrenadorBaja.success) 'Desactivar entrenador de prueba'
    $entrenadorFinal = Peticion -Metodo GET -Ruta "/api/entrenadores/$trainerId"
    Afirmar ([int]$entrenadorFinal.data.activo -eq 0 -and [int]$entrenadorFinal.data.usuario_activo -eq 0) 'Confirmar entrenador y usuario inactivos'

    Write-Host "`nPRUEBAS FINALIZADAS: $global:pruebasCorrectas comprobaciones exitosas." -ForegroundColor Green
    Write-Host 'Los registros de prueba quedan como historial inactivo.'
    Write-Host 'Los registros originales de entrenamiento no se han modificado.'
}
finally {
    # Ante un error, intentar dejar inactivos los elementos de prueba que se hayan creado.
    # Nunca activar/desactivar o modificar rutinas originales de los clientes.
    if ($detailId -gt 0 -and $routineId -gt 0) {
        try { $null = Peticion -Metodo DELETE -Ruta "/api/rutinas/$routineId/detalles/$detailId" } catch {
            Write-Warning "Revisar detalle de prueba ID $detailId : $($_.Exception.Message)"
        }
    }
    if ($routineId -gt 0) {
        try { $null = Peticion -Metodo DELETE -Ruta "/api/rutinas/$routineId" } catch {
            Write-Warning "Revisar rutina de prueba ID $routineId : $($_.Exception.Message)"
        }
    }
    if ($exerciseId -gt 0) {
        try { $null = Peticion -Metodo DELETE -Ruta "/api/ejercicios/$exerciseId" } catch {
            Write-Warning "Revisar ejercicio de prueba ID $exerciseId : $($_.Exception.Message)"
        }
    }
    if ($trainerId -gt 0) {
        try { $null = Peticion -Metodo DELETE -Ruta "/api/entrenadores/$trainerId" } catch {
            Write-Warning "Revisar entrenador de prueba ID $trainerId : $($_.Exception.Message)"
        }
    }
}
