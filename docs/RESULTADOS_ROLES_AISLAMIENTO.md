# SistemaGimnasio — Auditoria de roles y aislamiento

Fecha local: 2026-12-01 19:55:56
Exitosas: 69  |  Fallidas: 0  |  Omitidas: 0

Pruebas ejecutadas solo con GET, login y POST con rol no autorizado.
No se realizaron cambios intencionales a registros de negocio.

## Detalle

- [OK] Business responde
- [OK] Sin JWT: no puede consultar sesion
- [OK] Sin JWT: no puede leer rutinas
- [OK] JWT invalido rechazado
- [OK] Login PowerFit Admin (power_admin)
- [OK] Rol y gimnasio de PowerFit Admin
- [OK] PowerFit Admin: lista planes
- [OK] PowerFit Admin: lista clientes
- [OK] PowerFit Admin: lista membresias
- [OK] PowerFit Admin: lista pagos
- [OK] PowerFit Admin: lista asistencias
- [OK] PowerFit Admin: lista entrenadores
- [OK] PowerFit Admin: lista ejercicios
- [OK] PowerFit Admin: lista rutinas
- [OK] Login Titan Admin (titan_admin)
- [OK] Tenant distinto: PowerFit frente a Titan
- [OK] Titan Admin: lista planes
- [OK] Listados aislados: planes
- [OK] PowerFit NO lee planes/3 de Titan
- [OK] Titan NO lee planes/1 de PowerFit
- [OK] Titan Admin: lista clientes
- [OK] Listados aislados: clientes
- [OK] PowerFit NO lee clientes/3 de Titan
- [OK] Titan NO lee clientes/1 de PowerFit
- [OK] Titan Admin: lista membresias
- [OK] Listados aislados: membresias
- [OK] PowerFit NO lee membresias/4 de Titan
- [OK] Titan NO lee membresias/5 de PowerFit
- [OK] Titan Admin: lista pagos
- [OK] Listados aislados: pagos
- [OK] PowerFit NO lee pagos/4 de Titan
- [OK] Titan NO lee pagos/5 de PowerFit
- [OK] Titan Admin: lista asistencias
- [OK] Listados aislados: asistencias
- [OK] PowerFit NO lee asistencias/4 de Titan
- [OK] Titan NO lee asistencias/5 de PowerFit
- [OK] Titan Admin: lista entrenadores
- [OK] Listados aislados: entrenadores
- [OK] PowerFit NO lee entrenadores/2 de Titan
- [OK] Titan NO lee entrenadores/1 de PowerFit
- [OK] Titan Admin: lista ejercicios
- [OK] Listados aislados: ejercicios
- [OK] PowerFit NO lee ejercicios/4 de Titan
- [OK] Titan NO lee ejercicios/1 de PowerFit
- [OK] Titan Admin: lista rutinas
- [OK] Listados aislados: rutinas
- [OK] PowerFit NO lee rutinas/4 de Titan
- [OK] Titan NO lee rutinas/6 de PowerFit
- [OK] Login Entrenador (power_entrenador)
- [OK] El entrenador pertenece a PowerFit y tiene rol 2
- [OK] Entrenador: lista ejercicios
- [OK] Entrenador: lista rutinas
- [OK] Entrenador NO crea planes
- [OK] Entrenador NO crea clientes
- [OK] Entrenador NO crea entrenadores
- [OK] Titan Admin: lista rutinas
- [OK] Entrenador NO lee rutina Titan
- [OK] Login Cliente (power_cliente1)
- [OK] El cliente pertenece a PowerFit y tiene rol 3
- [OK] Cliente: lista rutinas
- [OK] Cliente NO crea rutinas
- [OK] Cliente NO crea ejercicios
- [OK] Cliente NO crea entrenadores
- [OK] Cliente NO crea planes
- [OK] Titan Admin: lista rutinas
- [OK] Cliente NO lee rutina de Titan
- [OK] Web responde /login
- [OK] Nginx reenvia JWT rechazado
- [OK] OpenAPI real disponible (no fallback Angular)
