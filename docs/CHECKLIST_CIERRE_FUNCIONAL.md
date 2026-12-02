# SistemaGimnasio — Lista de aceptación final

Usar cuentas y registros de demostración. Una captura de cada pantalla relevante sirve como evidencia. No colocar tokens ni contraseñas en las capturas.

## Web desde Docker (`http://localhost:8082`)

- [ ] Sesión como `power_admin` permite Dashboard, Planes y Clientes, Operaciones, Reportes y Entrenamiento.
- [ ] Contratar una membresía para un cliente de prueba elegible; comprobar que se registra **también el pago**. Si ya existen contratos de prueba, usar uno distinto y verificar que la duplicación se rechaza con mensaje claro.
- [ ] Cancelar únicamente la membresía de prueba y comprobar que su pago sigue en historial. Evitar cancelar membresías de los datos de demostración.
- [ ] Registrar asistencia de un cliente con membresía vigente; comprobar que el segundo registro del mismo día local se rechaza.
- [ ] Comprobar que una membresía vencida no permite asistencia.
- [ ] En Reportes: abrir los cuatro, aplicar al menos un filtro en cada uno y guardar captura del resultado.
- [ ] Exportar CSV de cada reporte y abrir al menos uno en Excel para comprobar encabezados, columnas, importes y caracteres acentuados.
- [ ] Como Entrenador, verificar que no aparezca una función de administración restringida y que solo vea las rutinas/clientes asignados.
- [ ] Como Cliente, comprobar que solo puede consultar sus rutinas. No debe aparecer alta de entrenador/plan.
- [ ] Cerrar sesión: intentar abrir directamente `/dashboard` y comprobar redirección o rechazo.

## Android / dispositivo móvil

- [ ] Guardar la APK debug generada (ya completado según evidencia previa).
- [ ] Ejecutar la APK en un **emulador Android** si la computadora lo permite; alternativa: dispositivo Android prestado para prueba.
- [ ] Verificar conexión a la API (`10.0.2.2:9001` funciona **solo en emulador** con Docker activo).
- [ ] Iniciar sesión, consultar rutinas y comprobar el guardado/recuperación de una anotación en **Mi bitácora local** después de cerrar y reabrir la aplicación.
- [ ] Guardar captura del dispositivo o un registro del resultado. Sin ejecución no marcar la APK como funcional: solo compilada.
- [ ] Si se utiliza iPhone, probar Safari como **web móvil**, separado de la prueba de APK Android. Safari no ejecuta APK.

## Seguridad, nube y entregables

- [ ] Script `tests/PRUEBAS_ROLES_AISLAMIENTO.ps1` sin fallos y con pruebas de ambos gimnasios.
- [ ] Revisar cambios de Git antes de publicar, especialmente script SQL de datos ficticios y configuración de secretos.
- [ ] Verificar despliegue en la nube con HTTPS, datos persistentes, copias de seguridad y sin puertos públicos para Data o MySQL.
- [ ] Registrar URL pública, resultados de disponibilidad y capturas del despliegue cuando efectivamente exista.
- [ ] Actualizar manual y documentación técnica **después** de completar pruebas; describir lo no comprobado como pendiente.
- [ ] Segundo commit de Git con evidencias y documentos. Repositorio remoto solo después de revisión de secretos.
