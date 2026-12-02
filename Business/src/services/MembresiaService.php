<?php
declare(strict_types=1);

namespace App\services;

use DateTimeImmutable;
use InvalidArgumentException;

final class MembresiaService
{
    public function __construct(private DataService $datos) {}

    private function error(int $status, string $message): array
    {
        return ['status' => $status, 'body' => ['success' => false, 'message' => $message]];
    }

    private function numero(mixed $dato, int $min = 1, int $max = 4294967295): ?int
    {
        if (!is_string($dato) && !is_int($dato)) return null;
        if (!preg_match('/^\d+$/D', (string)$dato)) return null;
        $numero = filter_var($dato, FILTER_VALIDATE_INT, ['options' => ['min_range'=>$min, 'max_range'=>$max]]);
        return $numero === false ? null : $numero;
    }

    private function identidad(array $actor): array
    {
        return [
            'gimnasio_id' => (int)$actor['gimnasio_id'],
            'actor_id' => (int)$actor['id'],
            'rol_id' => (int)$actor['rol_id']
        ];
    }

    private function soloAdmin(array $actor): bool
    {
        return (int)$actor['rol_id'] === 1;
    }

    private function fecha(mixed $fecha): ?DateTimeImmutable
    {
        if (!is_string($fecha) || !preg_match('/^\d{4}-\d{2}-\d{2}$/D', $fecha)) return null;
        $obj = DateTimeImmutable::createFromFormat('!Y-m-d', $fecha);
        return $obj && $obj->format('Y-m-d') === $fecha ? $obj : null;
    }

    /** Fecha final inclusiva de un periodo de n meses calendario. */
    private function vencimiento(DateTimeImmutable $fecha, int $meses): DateTimeImmutable
    {
        $inicioMes = $fecha->modify('first day of this month');
        $mesFinal = $inicioMes->modify('+' . $meses . ' months');
        $dia = min((int)$fecha->format('j'), (int)$mesFinal->format('t'));
        return $mesFinal->setDate((int)$mesFinal->format('Y'), (int)$mesFinal->format('m'), $dia)->modify('-1 day');
    }

    public function listar(array $actor, array $filtros, bool $pagos = false): array
    {
        if ($pagos && (int)$actor['rol_id'] === 2) return $this->error(403, 'Entrenador sin permisos financieros');
        $page = $this->numero($filtros['page'] ?? 1, 1, 100000);
        $limit = $this->numero($filtros['limit'] ?? 10, 1, 100);
        if ($page === null || $limit === null) return $this->error(400, 'Paginacion invalida');
        $query = $this->identidad($actor) + ['page'=>$page, 'limit'=>$limit];
        foreach (['cliente_id', 'plan_id'] as $campo) {
            if (!array_key_exists($campo, $filtros)) continue;
            $id = $this->numero($filtros[$campo]);
            if ($id === null) return $this->error(400, 'Filtro invalido: ' . $campo);
            $query[$campo] = $id;
        }
        if (isset($filtros['estado']) && !$pagos) {
            if (!is_string($filtros['estado']) || !in_array($filtros['estado'], ['ACTIVA','VENCIDA','CANCELADA'], true)) {
                return $this->error(400, 'Estado de membresia invalido');
            }
            $query['estado'] = $filtros['estado'];
        }
        if ($pagos && isset($filtros['metodo_pago'])) {
            if (!is_string($filtros['metodo_pago']) || !in_array($filtros['metodo_pago'], ['EFECTIVO','TARJETA','TRANSFERENCIA','SINPE_MOVIL'], true)) {
                return $this->error(400, 'Metodo de pago invalido');
            }
            $query['metodo_pago'] = $filtros['metodo_pago'];
        }
        foreach (['desde','hasta'] as $campo) {
            if (!array_key_exists($campo, $filtros)) continue;
            if (!$this->fecha($filtros[$campo])) return $this->error(400, 'Fecha invalida: ' . $campo);
            $query[$campo] = $filtros[$campo];
        }
        if (isset($query['desde'], $query['hasta']) && $query['desde'] > $query['hasta']) {
            return $this->error(400, 'Rango de fechas invalido');
        }
        return $this->datos->solicitar('GET', $pagos ? 'internal/pagos' : 'internal/membresias', ['query'=>$query]);
    }

    public function obtener(array $actor, mixed $id, bool $pagos = false): array
    {
        if ($pagos && (int)$actor['rol_id'] === 2) return $this->error(403, 'Entrenador sin permisos financieros');
        $id = $this->numero($id);
        if ($id === null) return $this->error(400, 'ID invalido');
        return $this->datos->solicitar('GET', ($pagos ? 'internal/pagos/' : 'internal/membresias/') . $id, [
            'query'=>$this->identidad($actor)
        ]);
    }

    public function contratar(array $actor, array $datos): array
    {
        if (!$this->soloAdmin($actor)) return $this->error(403, 'Solo Administrador puede registrar membresias y pagos');
        foreach (array_keys($datos) as $campo) {
            if (!in_array($campo, ['cliente_id','plan_id','fecha_inicio','metodo_pago','referencia'], true)) {
                return $this->error(400, 'Campo no permitido: ' . $campo);
            }
        }
        $cliente = $this->numero($datos['cliente_id'] ?? null);
        $plan = $this->numero($datos['plan_id'] ?? null);
        $inicio = $this->fecha($datos['fecha_inicio'] ?? null);
        $metodo = $datos['metodo_pago'] ?? null;
        $referencia = $datos['referencia'] ?? null;
        if ($cliente === null || $plan === null || !$inicio) return $this->error(400, 'Cliente, plan y fecha_inicio obligatorios');
        if (!is_string($metodo) || !in_array($metodo, ['EFECTIVO','TARJETA','TRANSFERENCIA','SINPE_MOVIL'], true)) {
            return $this->error(400, 'Metodo de pago invalido');
        }
        if ($referencia !== null && (!is_string($referencia) || strlen(trim($referencia)) > 100)) {
            return $this->error(400, 'Referencia invalida');
        }
        // Negocios calcula el vencimiento a partir del Plan vigente, nunca del navegador.
        $planResultado = $this->datos->solicitar('GET', 'internal/planes/' . $plan, [
            'query'=>['gimnasio_id'=>(int)$actor['gimnasio_id'],'activo'=>1]
        ]);
        if ($planResultado['status'] !== 200) return $planResultado;
        $planDatos = $planResultado['body']['data'] ?? null;
        if (!is_array($planDatos)) return $this->error(503, 'Respuesta del Plan invalida');
        $duracion = $this->numero($planDatos['duracion_meses'] ?? null, 1, 65535);
        if ($duracion === null) return $this->error(409, 'Plan sin duracion valida');
        $fin = $this->vencimiento($inicio, $duracion);
        if ($fin <= $inicio) return $this->error(400, 'Vencimiento debe ser posterior al inicio');
        return $this->datos->solicitar('POST', 'internal/membresias', ['json'=> $this->identidad($actor) + [
            'cliente_id'=>$cliente,
            'plan_id'=>$plan,
            'fecha_inicio'=>$inicio->format('Y-m-d'),
            'fecha_vencimiento'=>$fin->format('Y-m-d'),
            'metodo_pago'=>$metodo,
            'referencia'=>trim((string)($referencia ?? '')) ?: null
        ]]);
    }

    public function cancelar(array $actor, mixed $id, array $datos): array
    {
        if (!$this->soloAdmin($actor)) return $this->error(403, 'Solo Administrador puede cancelar membresias');
        $id = $this->numero($id);
        if ($id === null) return $this->error(400, 'ID invalido');
        if (array_keys($datos) !== ['motivo_cancelacion'] || !is_string($datos['motivo_cancelacion'])) {
            return $this->error(400, 'Se requiere motivo_cancelacion');
        }
        $motivo = trim($datos['motivo_cancelacion']);
        if ($motivo === '' || strlen($motivo) > 500) return $this->error(400, 'Motivo de cancelacion invalido');
        return $this->datos->solicitar('POST', 'internal/membresias/' . $id . '/cancelar', [
            'json'=>$this->identidad($actor) + ['motivo_cancelacion'=>$motivo]
        ]);
    }
}
