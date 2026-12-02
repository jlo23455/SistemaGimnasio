<?php
declare(strict_types=1);

/** Pruebas unitarias sin DB, JWT, Apache ni dependencias externas. */
require_once is_file('/var/www/html/src/services/TrainingInput.php')
    ? '/var/www/html/src/services/TrainingInput.php'
    : dirname(__DIR__) . '/src/services/TrainingInput.php';
use App\services\TrainingInput as T;

$ok=0;
$fail=0;
function check(string $nombre, callable $assertion): void {
    global $ok, $fail;
    try { $assertion(); $ok++; echo "[OK] {$nombre}\n"; }
    catch (Throwable $e) { $fail++; fwrite(STDERR, "[ERROR] {$nombre}: {$e->getMessage()}\n"); }
}
function same(mixed $expected, mixed $actual): void {
    if ($expected !== $actual) throw new RuntimeException('Esperado '.var_export($expected,true).' | recibido '.var_export($actual,true));
}
function mustThrow(callable $action): void {
    try { $action(); } catch (InvalidArgumentException) { return; }
    throw new RuntimeException('Se esperaba InvalidArgumentException');
}

check('ID numérico válido', fn()=>same(12,T::id('12')));
check('Rechazar ID cero', fn()=>same(null,T::id('0')));
check('Rechazar ID negativo', fn()=>same(null,T::id('-1')));
check('Rechazar ID con caracteres', fn()=>same(null,T::id('12abc')));
check('Rechazar ID sobre el máximo', fn()=>same(null,T::id('4294967296')));
check('Paginación por defecto', fn()=>same(['page'=>1,'limit'=>10],T::positivePagination([])));
check('Rechazar límite superior a 100', fn()=>same(null,T::positivePagination(['limit'=>101])));
check('Rechazar página cero', fn()=>same(null,T::positivePagination(['page'=>0])));
check('Reconocer Administrador', fn()=>same(true,T::isAdmin(['rol_id'=>1])));
check('Entrenador habilitado para rutinas', fn()=>same(true,T::canTrain(['rol_id'=>2])));
check('Cliente no puede gestionar rutinas', fn()=>same(false,T::canTrain(['rol_id'=>3])));
check('Identidad del actor', fn()=>same(['gimnasio_id'=>1,'actor_id'=>2,'rol_id'=>2],T::actor(['id'=>2,'gimnasio_id'=>1,'rol_id'=>2])));
check('Normalizar espacios de texto', fn()=>same('Sentadilla',T::text('  Sentadilla  ','nombre',150)));
check('Rechazar nombre vacío', fn()=>mustThrow(fn()=>T::text('   ','nombre',150)));
check('Permitir campo opcional nulo', fn()=>same(null,T::text(null,'especialidad',150,true)));
check('Rechazar exceso de longitud', fn()=>mustThrow(fn()=>T::text('abcdef','nombre',5)));
check('Validar series enteras', fn()=>same(3,T::number('3','series',1,65535)));
check('Rechazar cero series', fn()=>mustThrow(fn()=>T::number(0,'series',1,65535)));
check('Validar carga decimal', fn()=>same('10.50',T::money('10.50','carga_kg')));
check('Rechazar más de dos decimales', fn()=>mustThrow(fn()=>T::money('10.505','carga_kg')));
check('Rechazar campo desconocido', fn()=>mustThrow(fn()=>T::fields(['gimnasio_id'=>2],['nombre'])));
check('Permitir filtro vacío', fn()=>T::fields([],['page','limit'],true));
check('Rechazar cambio vacío', fn()=>mustThrow(fn()=>T::fields([],['nombre'])));

fwrite(STDOUT,"\nResultado: {$ok} correctas, {$fail} fallidas.\n");
exit($fail>0?1:0);
