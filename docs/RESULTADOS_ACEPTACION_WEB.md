# SistemaGimnasio — Pruebas de aceptación Web

Fecha: 01/12/2026
Entorno: Angular y API ejecutándose mediante Docker.
Resultado: 5 pruebas funcionales exitosas.

## Pruebas realizadas

1. Contratación de membresía:
   APROBADA. Se comprobó que también se registra el pago.

2. Cancelación de membresía:
   APROBADA. El pago permanece en el historial.

3. Registro de asistencia:
   APROBADA. Se permite registrar una asistencia válida.

4. Asistencia duplicada:
   APROBADA. Se rechaza el segundo registro del mismo día.

5. Reportes administrativos:
   APROBADA. Se probaron los filtros y la exportación CSV
   de los cuatro reportes.

## Observaciones

Las operaciones fueron verificadas manualmente en Angular.

Las pruebas de seguridad, integración y validaciones unitarias
se encuentran documentadas en los archivos de pruebas anteriores.

La APK Android ha sido compilada, pero sigue pendiente su
ejecución en un emulador o dispositivo Android.

El despliegue público con HTTPS continúa pendiente.
