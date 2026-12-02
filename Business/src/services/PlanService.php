<?php
declare(strict_types=1);

namespace App\services;

use InvalidArgumentException;

final class PlanService
{
    public function __construct(private DataService $datos) {}

    private function gimnasio(array $usuario): int
    {
        return (int)($usuario['gimnasio_id'] ?? 0);
    }

    private function admin(array $usuario): bool
    {
        return (int)($usuario['rol_id'] ?? 0) === 1;
    }

    private function fallo(int $estado, string $mensaje): array
    {
        return ['status' => $estado, 'body' => ['success' => false, 'message' => $mensaje]];
    }

    private function id(mixed $id): int
    {
        if ((!is_string($id) && !is_int($id)) || !ctype_digit((string)$id)) {
            return 0;
        }
        $valor = (int)$id;
        return ($valor > 0 && $valor <= 4294967295) ? $valor : 0;
    }

    private function numero(mixed $valor, int $minimo, int $maximo): ?int
    {
        if (!is_int($valor) && !is_string($valor)) return null;
        $n = filter_var($valor, FILTER_VALIDATE_INT, [
            'options' => ['min_range' => $minimo, 'max_range' => $maximo]
        ]);
        return $n === false ? null : $n;
    }

    private function normalizar(array $datos, bool $creando): array
    {
        if (array_key_exists('gimnasio_id', $datos) || array_key_exists('id', $datos)) {
            throw new InvalidArgumentException('El gimnasio y el ID los determina el servidor');
        }
        $nombre = $datos['nombre'] ?? null;
        $descripcion = $datos['descripcion'] ?? null;
        if (!is_string($nombre) || !is_string($descripcion)) {
            throw new InvalidArgumentException('Nombre y descripcion son obligatorios');
        }
        $nombre = trim($nombre);
        $descripcion = trim($descripcion);
        if ($nombre === '' || strlen($nombre) > 100 || $descripcion === '' || strlen($descripcion) > 1000) {
            throw new InvalidArgumentException('Nombre o descripcion invalidos');
        }
        $precio = $datos['precio'] ?? null;
        if (!is_string($precio) && !is_int($precio) && !is_float($precio)) {
            throw new InvalidArgumentException('Precio invalido');
        }
        $precio = (string)$precio;
        if (!preg_match('/^\d{1,10}(?:\.\d{1,2})?$/D', $precio) || (float)$precio <= 0) {
            throw new InvalidArgumentException('Precio debe ser positivo con maximo dos decimales');
        }
        $duracion = $this->numero($datos['duracion_meses'] ?? null, 1, 65535);
        if ($duracion === null) {
            throw new InvalidArgumentException('Duracion en meses invalida');
        }
        $resultado = [
            'nombre' => $nombre,
            'descripcion' => $descripcion,
            'precio' => $precio,
            'duracion_meses' => $duracion
        ];
        if (array_key_exists('activo', $datos)) {
            $activo = $this->numero($datos['activo'], 0, 1);
            if ($activo === null) throw new InvalidArgumentException('Estado activo invalido');
            $resultado['activo'] = $activo;
        } elseif ($creando) {
            $resultado['activo'] = 1;
        }
        return $resultado;
    }

    public function listar(array $usuario, array $filtros): array
    {
        $pagina = $this->numero($filtros['page'] ?? 1, 1, 100000);
        $limite = $this->numero($filtros['limit'] ?? 10, 1, 100);
        if ($pagina === null || $limite === null) return $this->fallo(400, 'Paginacion invalida');
        $q = ['gimnasio_id' => $this->gimnasio($usuario), 'page' => $pagina, 'limit' => $limite];
        if (isset($filtros['nombre'])) {
            if (!is_string($filtros['nombre']) || strlen($filtros['nombre']) > 100) {
                return $this->fallo(400, 'Filtro nombre invalido');
            }
            $q['nombre'] = trim($filtros['nombre']);
        }
        if (!$this->admin($usuario)) {
            $q['activo'] = 1;
        } elseif (isset($filtros['activo'])) {
            $activo = $this->numero($filtros['activo'], 0, 1);
            if ($activo === null) return $this->fallo(400, 'Filtro activo invalido');
            $q['activo'] = $activo;
        }
        return $this->datos->solicitar('GET', 'internal/planes', ['query' => $q]);
    }

    public function obtener(array $usuario, mixed $id): array
    {
        $id = $this->id($id);
        if (!$id) return $this->fallo(400, 'ID invalido');
        $q = ['gimnasio_id' => $this->gimnasio($usuario)];
        if (!$this->admin($usuario)) $q['activo'] = 1;
        return $this->datos->solicitar('GET', 'internal/planes/' . $id, ['query' => $q]);
    }

    public function guardar(array $usuario, array $datos, mixed $id = null): array
    {
        if (!$this->admin($usuario)) return $this->fallo(403, 'Solo Administrador puede gestionar planes');
        if ($id !== null && !($id = $this->id($id))) return $this->fallo(400, 'ID invalido');
        try {
            $datos = $this->normalizar($datos, $id === null);
        } catch (InvalidArgumentException $e) {
            return $this->fallo(400, $e->getMessage());
        }
        $datos['gimnasio_id'] = $this->gimnasio($usuario);
        return $id === null
            ? $this->datos->solicitar('POST', 'internal/planes', ['json' => $datos])
            : $this->datos->solicitar('PUT', 'internal/planes/' . $id, ['json' => $datos]);
    }

    public function eliminar(array $usuario, mixed $id): array
    {
        if (!$this->admin($usuario)) return $this->fallo(403, 'Solo Administrador puede gestionar planes');
        $id = $this->id($id);
        if (!$id) return $this->fallo(400, 'ID invalido');
        return $this->datos->solicitar('DELETE', 'internal/planes/' . $id, [
            'query' => ['gimnasio_id' => $this->gimnasio($usuario)]
        ]);
    }
}
