# SistemaGimnasio — Documentación técnica de la API

## Arquitectura

Angular 22 / Capacitor 8 → Business (PHP 8.4, Slim 4, JWT, servicios) → Data (PHP 8.4, Slim 4, Eloquent) → MySQL 8.4. Business es el único servicio expuesto al frontend para operaciones de negocio; Data consulta MySQL y expone rutas internas en la red Docker.

## Roles y aislamiento

- **Administrador (1)**: gestiona recursos del propio gimnasio.
- **Entrenador (2)**: consulta datos permitidos y gestiona rutinas/ejercicios según su asignación.
- **Cliente (3)**: consulta sus datos permitidos.

Business obtiene la identidad del JWT. La base de datos limita los recursos por gimnasio; los permisos se validan también en Data. Nunca enviar `gimnasio_id` desde el navegador para decidir pertenencia.

## Endpoints públicos

- `GET /health` — verifica Business y Data.
- `POST /api/auth/login` — `username`, `password`; devuelve token JWT de vida breve.

Todos los demás endpoints `/api/*` documentados requieren `Authorization: Bearer <JWT>`.

## Módulos

| Recurso | Métodos |
|---|---|
| `/api/planes` | GET paginado; POST; GET/PUT/DELETE `/{id}` |
| `/api/clientes` | GET paginado; POST; GET/PUT/DELETE `/{id}` |
| `/api/entrenadores` | GET paginado; POST; GET/PUT/DELETE `/{id}` |
| `/api/ejercicios` | GET paginado; POST; GET/PUT/DELETE `/{id}` |
| `/api/rutinas` | GET paginado; POST; GET/PUT/DELETE `/{id}`; POST `/{id}/activar` |
| `/api/rutinas/{id}/detalles` | GET/POST; PUT/DELETE `/{detalle}` |
| `/api/membresias` | GET paginado; POST contratación + pago; GET `/{id}`; POST `/{id}/cancelar` |
| `/api/pagos` | GET paginado; GET `/{id}` |
| `/api/asistencias` | GET paginado; POST; GET `/{id}` |

En las operaciones `DELETE` de entidades principales se aplica desactivación lógica. Los pagos no se eliminan. La fecha y hora de asistencia se determinan en el servidor con la zona horaria del gimnasio; no se permite duplicar entrada el mismo día local.

## Seguridad

- JWT HS256 y comprobación de identidad actual.
- Contraseñas almacenadas como hash BCrypt; nunca se devuelven al cliente.
- Aislamiento entre gimnasios y por rol.
- Credenciales y claves secretas en archivos fuera de Git.
- No habilitar HTTP en claro fuera del entorno de desarrollo. Requiere HTTPS para nube/producción.

## Pruebas entregadas

- **Unitarias sin DB:** `Business/tests/TrainingInputTest.php`, ejecutadas con PHP 8.4 CLI en el contenedor.
- **Integración de solo lectura:** `tests/PRUEBAS_SMOKE_API.ps1`, ejecutadas desde PowerShell 7.
- **Pruebas de escritura existentes:** pruebas específicas de Entrenadores, Ejercicios y Rutinas ya ejecutadas por el equipo; no ejecutarlas en datos productivos.

## Swagger UI

La documentación estática se encuentra en `Presentation/public/api-docs/`. Angular la copia a `dist/presentation/browser/api-docs/` durante `ng build`. Se sirve desde **`http://localhost:8082/api-docs/`** después de reconstruir únicamente el contenedor Web. Si no carga la interfaz, se puede abrir `http://localhost:8082/api-docs/openapi.yaml`; la interfaz necesita conexión a Internet para cargar los JS/CSS públicos de Swagger UI.

En Swagger, usa **Authorize** e introduce solo el token JWT. Para mantener la seguridad, evita publicar el token en screenshots o logs. `Try it out` en métodos de escritura modifica registros reales.

## Estado y límites

La especificación OpenAPI documenta rutas existentes; no implementa endpoints nuevos ni sustituye la ejecución de pruebas de los roles Entrenador/Cliente, despliegue cloud, APK en dispositivo real, ni una batería completa de pruebas unitarias. Los esquemas de entrada de los `PUT` son referencias orientativas: los servicios admiten actualizaciones parciales, y cada campo conserva sus validaciones en PHP.
