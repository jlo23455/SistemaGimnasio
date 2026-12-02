# SistemaGimnasio — Resultados de pruebas

Fecha: 01/12/2026

## Pruebas unitarias
Archivo: Business/tests/TrainingInputTest.php

- Pruebas exitosas: 23
- Pruebas fallidas: 0
- Resultado: APROBADO

## Pruebas de integración
Archivo: tests/PRUEBAS_SMOKE_API.ps1

- Comprobaciones exitosas: 13
- Comprobaciones fallidas: 0
- Resultado: APROBADO

Se verificaron:
- Disponibilidad de Business.
- Protección de endpoints sin JWT.
- Inicio de sesión y validación de sesión.
- Consultas de Planes, Clientes, Membresías y Pagos.
- Consultas de Asistencias, Entrenadores, Ejercicios y Rutinas.

## Pruebas de escritura
Archivo: tests/PRUEBAS_ESCRITURA_ENTRENAMIENTO.ps1

- Comprobaciones exitosas: 17
- Comprobaciones fallidas: 0
- Resultado: APROBADO

Se verificaron:
- Creación, edición y desactivación de entrenadores.
- Creación, edición y desactivación de ejercicios.
- Creación y edición de rutinas.
- Gestión de detalles de rutina.
- Conservación de registros históricos inactivos.

## Resultado general

53 comprobaciones exitosas.
0 comprobaciones fallidas en las últimas ejecuciones.

Las pruebas de integración de solo lectura no modificaron
los registros de negocio.

Las pruebas de escritura utilizaron registros temporales
que quedaron inactivos al finalizar.

Nota: Estos resultados no sustituyen las pruebas de
aceptación, seguridad y funcionamiento en dispositivos reales.
