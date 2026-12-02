# SistemaGimnasio

Sistema de gestion integral de gimnasios desarrollado como proyecto academico de Desarrollo de Software IV.

Permite administrar distintos gimnasios independientes mediante una arquitectura por capas, autenticacion JWT y control de acceso basado en roles.

## Tecnologias

- Frontend: Angular 22, TypeScript y CSS.
- Aplicacion movil: Capacitor 8 y Android.
- Backend: PHP 8.4, Slim Framework.
- Acceso a datos: Eloquent ORM.
- Base de datos: MySQL 8.4.
- Infraestructura: Docker Compose y Nginx.
- Seguridad: JWT, roles y aislamiento por gimnasio.
- Documentacion API: Swagger / OpenAPI.

## Arquitectura

Angular Web / Aplicacion Android
             |
             v
       Business (PHP)
             |
             v
         Data (PHP)
             |
             v
         MySQL 8.4

Solo la capa Data accede directamente a MySQL.

## Roles

1. Administrador
2. Entrenador
3. Cliente

Cada usuario pertenece a un gimnasio. Las operaciones deben respetar los permisos de su rol y el aislamiento de datos entre gimnasios.

## Modulos

- Autenticacion de usuarios.
- Gestion de planes.
- Gestion de clientes.
- Gestion de entrenadores.
- Catalogo de ejercicios.
- Rutinas de entrenamiento.
- Membresias y pagos.
- Registro de asistencias.
- Reportes administrativos.

## Requisitos

- Docker Desktop con Docker Compose.
- Node.js y pnpm para desarrollo Angular.
- Android Studio para generar APK de Android.
- Git para control de versiones.

## Configuracion inicial

Crear localmente los archivos:

- db_password.txt
- internal_key.txt
- jwt_key.txt

Cada archivo debe contener una clave segura distinta.

Estos archivos son privados y estan excluidos de Git.

La base de datos se inicializa mediante los scripts de db_dump cuando el volumen de MySQL se crea por primera vez.

## Ejecucion

Desde la raiz del proyecto:

    docker compose up -d --build

Comprobar los servicios:

    docker compose ps

## Direcciones locales

- Web: http://localhost:8082
- Business: http://localhost:9001
- Data: http://localhost:8001
- Swagger: http://localhost:8082/api-docs/

MySQL utiliza el puerto 3308 para conexiones desde el equipo anfitrion.

## Desarrollo Angular

    cd Presentation
    pnpm install
    pnpm exec ng serve --proxy-config src/proxy.conf.json

La aplicacion de desarrollo se abre en:

    http://localhost:4200

## Aplicacion Android

Desde Presentation:

    pnpm install
    pnpm exec ng build
    pnpm exec cap sync android
    pnpm exec cap open android

La compilacion de la APK se realiza desde Android Studio.

La configuracion actual de la API movil utiliza 10.0.2.2 para pruebas en el emulador Android. Para dispositivos fisicos o produccion es necesario configurar una API accesible con HTTPS.

## Pruebas

Pruebas unitarias:

    Get-Content .\Business\tests\TrainingInputTest.php -Raw | docker compose exec -T business php

Pruebas de integracion:

    .\tests\PRUEBAS_SMOKE_API.ps1

Pruebas funcionales de entrenamiento:

    .\tests\PRUEBAS_ESCRITURA_ENTRENAMIENTO.ps1

Resultados comprobados durante el desarrollo:

- 23 pruebas unitarias exitosas.
- 13 comprobaciones de integracion exitosas.
- 17 comprobaciones de escritura exitosas.

Total: 53 comprobaciones exitosas en las ejecuciones registradas.

Consultar docs/RESULTADOS_PRUEBAS.md para mas informacion.

## Seguridad

- Las contrasenas de los usuarios se almacenan mediante hashes.
- Las solicitudes protegidas utilizan JWT.
- Los permisos se verifican en el backend.
- Las consultas restringen los datos al gimnasio correspondiente.
- Los archivos de secretos no deben incluirse en el repositorio.
- Las configuraciones HTTP locales no estan destinadas a produccion.

## Estado del proyecto

El sistema web funciona localmente con Docker.

Se ha generado una APK Android de desarrollo. Su funcionamiento en dispositivos reales todavia requiere pruebas.

El despliegue en la nube y la configuracion de produccion estan pendientes.

## Documentacion

La carpeta docs contiene las evidencias de pruebas y los documentos tecnicos del proyecto.
