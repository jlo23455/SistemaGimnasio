<?php
declare(strict_types=1);

namespace App\services;

use DateTimeImmutable;

final class AsistenciaService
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
        $n = filter_var($dato, FILTER_VALIDATE_INT, ['options' => ['min_range' => $min, 'max_range' => $max]]);
        return $n === false ? null : $n;
    }

    private function identidad(array $actor): array
    {
        return [
            'gimnasio_id' => (int)$actor['gimnasio_id'],
            'actor_id' => (int)$actor['id'],
            'rol_id' => (int)$actor['rol_id']
        ];
    }

    private function fechaValida(mixed $fecha): bool
    {
        if (!is_string($fecha) || !preg_match('/^\d{4}-\d{2}-\d{2}$/D', $fecha)) return false;
        $valor = DateTimeImmutable::createFromFormat('!Y-m-d', $fecha);
        return $valor !== false && $valor->format('Y-m-d') === $fecha;
    }

    public function listar(array $actor, array $filtros): array
    {
        $page = $this->numero($filtros['page'] ?? 1, 1, 100000);
        $limit = $this->numero($filtros['limit'] ?? 10, 1, 100);
        if (!$page || !$limit) return $this->error(400, 'Paginacion invalida');
        $query = $this->identidad($actor) + ['page' => $page, 'limit' => $limit];
        if (array_key_exists('cliente_id', $filtros)) {
            $clienteId = $this->numero($filtros['cliente_id']);
            if (!$clienteId) return $this->error(400, 'cliente_id invalido');
            $query['cliente_id'] = $clienteId;
        }
        foreach (['desde', 'hasta'] as $campo) {
            if (!array_key_exists($campo, $filtros)) continue;
            if (!$this->fechaValida($filtros[$campo])) return $this->error(400, 'Fecha invalida: ' . $campo);
            $query[$campo] = $filtros[$campo];
        }
        if (isset($query['desde'], $query['hasta']) && $query['desde'] > $query['hasta']) {
            return $this->error(400, 'Rango de fechas invalido');
        }
        foreach (array_keys($filtros) as $campo) {
            if (!in_array($campo, ['page', 'limit', 'cliente_id', 'desde', 'hasta'], true)) {
                return $this->error(400, 'Filtro no permitido: ' . $campo);
            }
        }
        return $this->datos->solicitar('GET', 'internal/asistencias', ['query' => $query]);
    }

    public function obtener(array $actor, mixed $id): array
    {
        $id = $this->numero($id);
        if (!$id) return $this->error(400, 'ID invalido');
        return $this->datos->solicitar('GET', 'internal/asistencias/' . $id, [
            'query' => $this->identidad($actor)
        ]);
    }

    public function registrar(array $actor, array $datos): array
    {
        if (!in_array((int)$actor['rol_id'], [1, 2], true)) {
            return $this->error(403, 'No tiene permisos para registrar asistencias');
        }
        if (array_keys($datos) !== ['cliente_id']) {
            return $this->error(400, 'Solo se acepta cliente_id; fecha y hora las asigna el servidor');
        }
        $cliente = $this->numero($datos['cliente_id']);
        if (!$cliente) return $this->error(400, 'cliente_id invalido');
        return $this->datos->solicitar('POST', 'internal/asistencias', [
            'json' => $this->identidad($actor) + ['cliente_id' => $cliente]
        ]);
    }
}
