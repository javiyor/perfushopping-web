<?php
declare(strict_types=1);

namespace Perfushopping\Web\Repo;

use Perfushopping\Web\Infra\Db;

final class EmpleadoTareaRepo
{
    private static bool $tableReady = false;

    private function ensureTable(): void
    {
        if (self::$tableReady) return;
        Db::pdo()->exec("CREATE TABLE IF NOT EXISTS empleado_tareas (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            descripcion VARCHAR(500) NOT NULL,
            fecha_limite DATE NOT NULL,
            admin_user_id INT UNSIGNED NOT NULL,
            sucursal_id INT UNSIGNED NOT NULL,
            punto_venta INT UNSIGNED NOT NULL,
            turno VARCHAR(10) NOT NULL,
            fecha_asignacion DATE NOT NULL,
            creada_por INT UNSIGNED DEFAULT NULL,
            completada_at DATETIME DEFAULT NULL,
            completada_por INT UNSIGNED DEFAULT NULL,
            created_at DATETIME NOT NULL,
            updated_at DATETIME NOT NULL,
            KEY idx_empleado_tareas_turno (sucursal_id, punto_venta, turno, fecha_asignacion),
            KEY idx_empleado_tareas_empleado_estado (admin_user_id, completada_at, fecha_limite)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        self::$tableReady = true;
    }

    /** @param int[] $empleadoIds @return array<int,array<string,mixed>> */
    public function empleadosDeTurno(array $empleadoIds): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $empleadoIds), static fn(int $id): bool => $id > 0)));
        if (!$ids) return [];
        $marks = implode(',', array_fill(0, count($ids), '?'));
        $st = Db::pdo()->prepare("SELECT id, nombre, username FROM admin_users WHERE activo=1 AND id IN ({$marks}) ORDER BY nombre ASC");
        $st->execute($ids);
        return $st->fetchAll() ?: [];
    }

    /** @param int[] $empleadoIds @return array<int,array<string,mixed>> */
    public function tareasDelPunto(int $sucursalId, int $puntoVenta, array $empleadoIds): array
    {
        $this->ensureTable();
        $ids = array_values(array_unique(array_filter(array_map('intval', $empleadoIds), static fn(int $id): bool => $id > 0)));
        if ($sucursalId <= 0 || $puntoVenta <= 0 || !$ids) return [];
        $marks = implode(',', array_fill(0, count($ids), '?'));
        $st = Db::pdo()->prepare("SELECT t.*, a.nombre AS empleado_nombre, c.nombre AS completada_por_nombre
            FROM empleado_tareas t
            INNER JOIN admin_users a ON a.id=t.admin_user_id
            LEFT JOIN admin_users c ON c.id=t.completada_por
            WHERE t.sucursal_id=? AND t.punto_venta=? AND t.admin_user_id IN ({$marks})
              AND (t.completada_at IS NULL OR DATE(t.completada_at)=CURDATE())
            ORDER BY t.completada_at IS NOT NULL ASC, t.fecha_limite ASC, t.id DESC");
        $st->execute(array_merge([$sucursalId, $puntoVenta], $ids));
        return $st->fetchAll() ?: [];
    }

    public function crear(string $descripcion, string $fechaLimite, int $empleadoId, int $sucursalId, int $puntoVenta, string $turno, int $fechaAsignacion, int $creadaPor): int
    {
        $this->ensureTable();
        $st = Db::pdo()->prepare('INSERT INTO empleado_tareas
            (descripcion, fecha_limite, admin_user_id, sucursal_id, punto_venta, turno, fecha_asignacion, creada_por, created_at, updated_at)
            VALUES (:descripcion, :limite, :empleado, :sucursal, :pv, :turno, :asignacion, :creada_por, NOW(), NOW())');
        $st->execute([
            ':descripcion' => $descripcion,
            ':limite' => $fechaLimite,
            ':empleado' => $empleadoId,
            ':sucursal' => $sucursalId,
            ':pv' => $puntoVenta,
            ':turno' => $turno,
            ':asignacion' => date('Y-m-d', $fechaAsignacion),
            ':creada_por' => $creadaPor > 0 ? $creadaPor : null,
        ]);
        return (int)Db::pdo()->lastInsertId();
    }

    public function completar(int $id, int $empleadoId, int $sucursalId, int $puntoVenta, int $completadaPor): bool
    {
        $this->ensureTable();
        $st = Db::pdo()->prepare('UPDATE empleado_tareas
            SET completada_at=NOW(), completada_por=:por, updated_at=NOW()
            WHERE id=:id AND admin_user_id=:empleado AND sucursal_id=:sucursal AND punto_venta=:pv AND completada_at IS NULL');
        $st->execute([
            ':por' => $completadaPor,
            ':id' => $id,
            ':empleado' => $empleadoId,
            ':sucursal' => $sucursalId,
            ':pv' => $puntoVenta,
        ]);
        return $st->rowCount() > 0;
    }
}
