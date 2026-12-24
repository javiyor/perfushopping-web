<?php
declare(strict_types=1);

namespace Perfushopping\Web\Repo;

use Perfushopping\Web\Infra\Db;

final class EmpleadoVacacionesRepo
{
    private static bool $tablesReady = false;

    public function ensureTables(): void
    {
        if (self::$tablesReady) return;
        $pdo = Db::pdo();
        $pdo->exec("CREATE TABLE IF NOT EXISTS empleado_vacaciones (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            admin_user_id INT UNSIGNED NOT NULL,
            periodo SMALLINT UNSIGNED NOT NULL,
            fecha_inicio DATE NOT NULL,
            fecha_fin DATE NOT NULL,
            fecha_reintegro DATE NOT NULL,
            hora_reintegro TIME DEFAULT NULL,
            dias_corridos SMALLINT UNSIGNED NOT NULL,
            dias_derecho_snapshot SMALLINT UNSIGNED DEFAULT NULL,
            sector_snapshot VARCHAR(80) NOT NULL,
            sucursal_id INT UNSIGNED DEFAULT NULL,
            sucursal_nombre_snapshot VARCHAR(120) DEFAULT NULL,
            estado VARCHAR(24) NOT NULL DEFAULT 'borrador',
            fraccionamiento_aceptado TINYINT(1) NOT NULL DEFAULT 0,
            observaciones TEXT DEFAULT NULL,
            notificado_at DATETIME DEFAULT NULL,
            notificado_medio VARCHAR(30) DEFAULT NULL,
            notificacion_snapshot MEDIUMTEXT DEFAULT NULL,
            cancelada_at DATETIME DEFAULT NULL,
            motivo_cancelacion VARCHAR(500) DEFAULT NULL,
            creada_por INT UNSIGNED DEFAULT NULL,
            actualizada_por INT UNSIGNED DEFAULT NULL,
            created_at DATETIME NOT NULL,
            updated_at DATETIME NOT NULL,
            KEY idx_vac_periodo_empleado (periodo, admin_user_id),
            KEY idx_vac_fechas (fecha_inicio, fecha_fin, estado),
            KEY idx_vac_punto (sucursal_id, estado)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        $pdo->exec("CREATE TABLE IF NOT EXISTS empleado_vacaciones_derechos (
            admin_user_id INT UNSIGNED NOT NULL,
            periodo SMALLINT UNSIGNED NOT NULL,
            dias_corresponden SMALLINT UNSIGNED NOT NULL,
            motivo VARCHAR(500) NOT NULL,
            confirmado TINYINT(1) NOT NULL DEFAULT 1,
            updated_by INT UNSIGNED DEFAULT NULL,
            updated_at DATETIME NOT NULL,
            PRIMARY KEY (admin_user_id, periodo),
            KEY idx_vac_derecho_periodo (periodo)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        $pdo->exec("CREATE TABLE IF NOT EXISTS empleado_vacaciones_cupos (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            periodo SMALLINT UNSIGNED NOT NULL,
            sector VARCHAR(80) NOT NULL,
            sucursal_id INT UNSIGNED NOT NULL DEFAULT 0,
            max_simultaneos SMALLINT UNSIGNED NOT NULL DEFAULT 0,
            minimo_activos SMALLINT UNSIGNED NOT NULL DEFAULT 0,
            dias_min_tramo SMALLINT UNSIGNED NOT NULL DEFAULT 1,
            bloquear_exceso TINYINT(1) NOT NULL DEFAULT 1,
            updated_by INT UNSIGNED DEFAULT NULL,
            updated_at DATETIME NOT NULL,
            UNIQUE KEY uq_vac_cupo_periodo (periodo, sector, sucursal_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        $cupoColumns = array_column($pdo->query('SHOW COLUMNS FROM empleado_vacaciones_cupos')->fetchAll(), 'Field');
        if (!in_array('dias_min_tramo', $cupoColumns, true)) {
            $pdo->exec('ALTER TABLE empleado_vacaciones_cupos ADD COLUMN dias_min_tramo SMALLINT UNSIGNED NOT NULL DEFAULT 1 AFTER minimo_activos');
        }
        $pdo->exec("CREATE TABLE IF NOT EXISTS empleado_vacaciones_feriados (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            fecha DATE NOT NULL,
            descripcion VARCHAR(180) NOT NULL,
            tipo VARCHAR(30) NOT NULL DEFAULT 'nacional',
            jurisdiccion VARCHAR(100) NOT NULL DEFAULT 'Argentina',
            created_by INT UNSIGNED DEFAULT NULL,
            created_at DATETIME NOT NULL,
            UNIQUE KEY uq_vac_feriado (fecha, jurisdiccion),
            KEY idx_vac_feriado_fecha (fecha)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        $pdo->exec("CREATE TABLE IF NOT EXISTS empleado_vacaciones_auditoria (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            vacaciones_id BIGINT UNSIGNED NOT NULL,
            admin_user_id INT UNSIGNED DEFAULT NULL,
            accion VARCHAR(30) NOT NULL,
            detalle TEXT DEFAULT NULL,
            created_at DATETIME NOT NULL,
            KEY idx_vac_audit (vacaciones_id, created_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        self::$tablesReady = true;
    }

    /** @return array<int,array<string,mixed>> */
    public function vacacionesDelPeriodo(int $periodo): array
    {
        $this->ensureTables();
        $st = Db::pdo()->prepare("SELECT v.*, a.nombre AS empleado_nombre, a.rol,
                c.nombre AS creada_por_nombre, u.nombre AS actualizada_por_nombre
            FROM empleado_vacaciones v
            INNER JOIN admin_users a ON a.id=v.admin_user_id
            LEFT JOIN admin_users c ON c.id=v.creada_por
            LEFT JOIN admin_users u ON u.id=v.actualizada_por
            WHERE v.periodo=:periodo
            ORDER BY v.fecha_inicio ASC, a.nombre ASC, v.id ASC");
        $st->execute([':periodo' => $periodo]);
        return $st->fetchAll() ?: [];
    }

    /** @return array<int,array<string,mixed>> */
    public function vacacionesEnRango(string $desde, string $hasta): array
    {
        $this->ensureTables();
        $st = Db::pdo()->prepare('SELECT v.*, a.nombre AS empleado_nombre
            FROM empleado_vacaciones v
            INNER JOIN admin_users a ON a.id=v.admin_user_id
            WHERE v.fecha_inicio<=:hasta AND v.fecha_fin>=:desde
            ORDER BY v.fecha_inicio, a.nombre');
        $st->execute([':desde' => $desde, ':hasta' => $hasta]);
        return $st->fetchAll() ?: [];
    }

    /** @return array<string,mixed>|null */
    public function find(int $id): ?array
    {
        $this->ensureTables();
        $st = Db::pdo()->prepare('SELECT * FROM empleado_vacaciones WHERE id=:id LIMIT 1');
        $st->execute([':id' => $id]);
        return $st->fetch() ?: null;
    }

    /** @return array<int,array<string,mixed>> */
    public function feriados(int $year): array
    {
        $this->ensureTables();
        $st = Db::pdo()->prepare('SELECT * FROM empleado_vacaciones_feriados WHERE fecha>=:desde AND fecha<:hasta ORDER BY fecha, jurisdiccion');
        $st->execute([':desde' => $year . '-01-01', ':hasta' => ($year + 1) . '-01-01']);
        return $st->fetchAll() ?: [];
    }

    /** @return array<int,array<string,mixed>> */
    public function feriadosPorRango(string $desde, string $hasta): array
    {
        $this->ensureTables();
        $st = Db::pdo()->prepare('SELECT * FROM empleado_vacaciones_feriados WHERE fecha>=:desde AND fecha<=:hasta ORDER BY fecha, jurisdiccion');
        $st->execute([':desde' => $desde, ':hasta' => $hasta]);
        return $st->fetchAll() ?: [];
    }

    public function guardarFeriado(string $fecha, string $descripcion, string $tipo, string $jurisdiccion, int $adminId): void
    {
        $this->ensureTables();
        $st = Db::pdo()->prepare('INSERT INTO empleado_vacaciones_feriados (fecha, descripcion, tipo, jurisdiccion, created_by, created_at)
            VALUES (:fecha, :descripcion, :tipo, :jurisdiccion, :created_by, NOW())
            ON DUPLICATE KEY UPDATE descripcion=VALUES(descripcion), tipo=VALUES(tipo)');
        $st->execute([
            ':fecha' => $fecha,
            ':descripcion' => $descripcion,
            ':tipo' => $tipo,
            ':jurisdiccion' => $jurisdiccion,
            ':created_by' => $adminId > 0 ? $adminId : null,
        ]);
    }

    public function eliminarFeriado(int $id): bool
    {
        $this->ensureTables();
        $st = Db::pdo()->prepare('DELETE FROM empleado_vacaciones_feriados WHERE id=:id LIMIT 1');
        $st->execute([':id' => $id]);
        return $st->rowCount() > 0;
    }

    /** @return array<int,array<string,mixed>> */
    public function cupos(int $periodo): array
    {
        $this->ensureTables();
        $this->ensureCupoVentas($periodo);
        $st = Db::pdo()->prepare('SELECT c.*, s.nomsuc AS sucursal_nombre
            FROM empleado_vacaciones_cupos c
            LEFT JOIN admin_sucursales s ON s.id=c.sucursal_id
            WHERE c.periodo=:p ORDER BY c.sector, c.sucursal_id');
        $st->execute([':p' => $periodo]);
        return $st->fetchAll() ?: [];
    }

    /** @return array<string,mixed> */
    public function cupoAplicable(int $periodo, string $sector, ?int $sucursalId): array
    {
        $this->ensureTables();
        $this->ensureCupoVentas($periodo);
        if ($sucursalId !== null && $sucursalId > 0) {
            $st = Db::pdo()->prepare('SELECT * FROM empleado_vacaciones_cupos WHERE periodo=:p AND sector=:s AND sucursal_id=:suc LIMIT 1');
            $st->execute([':p' => $periodo, ':s' => $sector, ':suc' => $sucursalId]);
            $row = $st->fetch();
            if ($row) return $row;
        }
        $st = Db::pdo()->prepare('SELECT * FROM empleado_vacaciones_cupos WHERE periodo=:p AND sector=:s AND sucursal_id=0 LIMIT 1');
        $st->execute([':p' => $periodo, ':s' => $sector]);
        return $st->fetch() ?: ['periodo' => $periodo, 'sector' => $sector, 'sucursal_id' => 0, 'max_simultaneos' => 0, 'minimo_activos' => 0, 'dias_min_tramo' => 1, 'bloquear_exceso' => 1];
    }

    public function guardarCupo(int $periodo, string $sector, int $sucursalId, int $maxSimultaneos, int $minimoActivos, int $diasMinTramo, bool $bloquear, int $adminId): void
    {
        $this->ensureTables();
        $st = Db::pdo()->prepare('INSERT INTO empleado_vacaciones_cupos
            (periodo, sector, sucursal_id, max_simultaneos, minimo_activos, dias_min_tramo, bloquear_exceso, updated_by, updated_at)
            VALUES (:periodo, :sector, :sucursal, :maximo, :minimo, :dias_min, :bloquear, :admin, NOW())
            ON DUPLICATE KEY UPDATE max_simultaneos=VALUES(max_simultaneos), minimo_activos=VALUES(minimo_activos), dias_min_tramo=VALUES(dias_min_tramo),
                bloquear_exceso=VALUES(bloquear_exceso), updated_by=VALUES(updated_by), updated_at=NOW()');
        $st->execute([
            ':periodo' => $periodo,
            ':sector' => $sector,
            ':sucursal' => max(0, $sucursalId),
            ':maximo' => max(0, $maxSimultaneos),
            ':minimo' => max(0, $minimoActivos),
            ':dias_min' => max(1, $diasMinTramo),
            ':bloquear' => $bloquear ? 1 : 0,
            ':admin' => $adminId > 0 ? $adminId : null,
        ]);
    }

    public function guardarDerecho(int $empleadoId, int $periodo, int $dias, string $motivo, int $adminId): void
    {
        $this->ensureTables();
        $st = Db::pdo()->prepare('INSERT INTO empleado_vacaciones_derechos
            (admin_user_id, periodo, dias_corresponden, motivo, confirmado, updated_by, updated_at)
            VALUES (:uid,:periodo,:dias,:motivo,1,:admin,NOW())
            ON DUPLICATE KEY UPDATE dias_corresponden=VALUES(dias_corresponden), motivo=VALUES(motivo), confirmado=1,
                updated_by=VALUES(updated_by), updated_at=NOW()');
        $st->execute([':uid' => $empleadoId, ':periodo' => $periodo, ':dias' => $dias, ':motivo' => $motivo, ':admin' => $adminId]);
    }

    /** @return array<int,array<string,mixed>> */
    public function derechosManuales(int $periodo): array
    {
        $this->ensureTables();
        $st = Db::pdo()->prepare('SELECT * FROM empleado_vacaciones_derechos WHERE periodo=:p');
        $st->execute([':p' => $periodo]);
        $out = [];
        foreach ($st->fetchAll() ?: [] as $row) $out[(int)$row['admin_user_id']] = $row;
        return $out;
    }

    /** @param array<string,mixed> $data @return array{ id:int, advertencias:string[] } */
    public function guardarAsignacion(array $data, int $adminId, int $activosAmbito): array
    {
        $this->ensureTables();
        $pdo = Db::pdo();
        $id = (int)($data['id'] ?? 0);
        $status = (string)($data['estado'] ?? 'planificado');
        $permitidos = ['borrador', 'planificado'];
        if (!in_array($status, $permitidos, true)) throw new \RuntimeException('Estado inicial no válido.');
        $pdo->beginTransaction();
        try {
            $current = null;
            if ($id > 0) {
                $st = $pdo->prepare('SELECT * FROM empleado_vacaciones WHERE id=:id FOR UPDATE');
                $st->execute([':id' => $id]);
                $current = $st->fetch() ?: null;
                if (!$current || !in_array((string)$current['estado'], ['borrador', 'planificado'], true)) {
                    throw new \RuntimeException('Solo se pueden editar borradores o vacaciones planificadas.');
                }
            }

            $warnings = [];
        if ($status !== 'borrador') {
                $staffLock = $pdo->prepare('SELECT id FROM admin_users WHERE id=:id FOR UPDATE');
                $staffLock->execute([':id' => (int)$data['admin_user_id']]);
                if ($staffLock->fetchColumn() === false) throw new \RuntimeException('No se encontró el empleado asignado.');

                $cupo = $this->cupoAplicable((int)$data['periodo'], (string)$data['sector'], !empty($data['sucursal_id']) ? (int)$data['sucursal_id'] : null);
                if ((int)($cupo['id'] ?? 0) > 0) {
                    $quotaLock = $pdo->prepare('SELECT id, sucursal_id, max_simultaneos, minimo_activos, dias_min_tramo, bloquear_exceso FROM empleado_vacaciones_cupos WHERE id=:id FOR UPDATE');
                    $quotaLock->execute([':id' => (int)$cupo['id']]);
                    $cupo = $quotaLock->fetch() ?: $cupo;
                }
                $sameEmployeeParams = [
                    ':uid' => (int)$data['admin_user_id'],
                    ':inicio' => (string)$data['fecha_inicio'],
                    ':fin' => (string)$data['fecha_fin'],
                ];
                $sameEmployeeExclude = '';
                if ($id > 0) {
                    $sameEmployeeExclude = ' AND id<>:id';
                    $sameEmployeeParams[':id'] = $id;
                }
                $sameEmployee = $pdo->prepare("SELECT 1 FROM empleado_vacaciones
                    WHERE admin_user_id=:uid AND estado NOT IN ('borrador','cancelado')
                      AND fecha_inicio<=:fin AND fecha_fin>=:inicio{$sameEmployeeExclude}
                    LIMIT 1 FOR UPDATE");
                $sameEmployee->execute($sameEmployeeParams);
                if ($sameEmployee->fetchColumn() !== false) {
                    throw new \RuntimeException('El empleado ya tiene vacaciones activas que se superponen con esas fechas.');
                }
                $max = (int)($cupo['max_simultaneos'] ?? 0);
                $minimum = (int)($cupo['minimo_activos'] ?? 0);
                $block = (int)($cupo['bloquear_exceso'] ?? 1) === 1;
                if ((int)$data['dias_corridos'] < max(1, (int)($cupo['dias_min_tramo'] ?? 1))) {
                    throw new \RuntimeException('El tramo es menor a la duración mínima configurada para este sector/sucursal.');
                }
                if (isset($data['dias_derecho_snapshot']) && is_numeric($data['dias_derecho_snapshot'])) {
                    $consumidosSt = $pdo->prepare("SELECT COALESCE(SUM(dias_corridos),0) FROM empleado_vacaciones
                        WHERE admin_user_id=:uid AND periodo=:periodo AND estado NOT IN ('borrador','cancelado')" . ($id > 0 ? ' AND id<>:id' : ''));
                    $consumidosParams = [':uid' => (int)$data['admin_user_id'], ':periodo' => (int)$data['periodo']];
                    if ($id > 0) $consumidosParams[':id'] = $id;
                    $consumidosSt->execute($consumidosParams);
                    $consumidos = (int)$consumidosSt->fetchColumn();
                    if ($consumidos + (int)$data['dias_corridos'] > (int)$data['dias_derecho_snapshot']) {
                        throw new \RuntimeException('La cantidad supera los días disponibles del período. Revisá el saldo o confirmá una corrección de derecho.');
                    }
                }
                $start = new \DateTimeImmutable((string)$data['fecha_inicio']);
                $end = new \DateTimeImmutable((string)$data['fecha_fin']);
                for ($day = $start; $day <= $end; $day = $day->modify('+1 day')) {
                    $params = [':sector' => $data['sector'], ':fecha_fin' => $day->format('Y-m-d'), ':fecha_inicio' => $day->format('Y-m-d')];
                    $whereSucursal = '';
                    if (!empty($data['sucursal_id']) && (int)($cupo['sucursal_id'] ?? 0) > 0) {
                        $whereSucursal = ' AND sucursal_id=:sucursal';
                        $params[':sucursal'] = (int)$data['sucursal_id'];
                    }
                    $exclude = '';
                    if ($id > 0) {
                        $exclude = ' AND id<>:id';
                        $params[':id'] = $id;
                    }
                    $st = $pdo->prepare("SELECT COUNT(DISTINCT admin_user_id) FROM empleado_vacaciones
                        WHERE sector_snapshot=:sector AND estado NOT IN ('borrador','cancelado')
                          AND fecha_inicio<=:fecha_fin AND fecha_fin>=:fecha_inicio{$whereSucursal}{$exclude}");
                    $st->execute($params);
                    $away = (int)$st->fetchColumn();
                    $reasons = [];
                    if ($max > 0 && $away + 1 > $max) $reasons[] = 'se supera el cupo de ' . $max . ' empleado(s) de vacaciones simultáneos';
                    if ($minimum > 0 && $activosAmbito - $away - 1 < $minimum) $reasons[] = 'quedarían menos de ' . $minimum . ' empleado(s) activos';
                    if ($reasons) {
                        $message = 'El ' . $day->format('d/m/Y') . ': ' . implode(' y ', $reasons) . '.';
                        if ($block) throw new \RuntimeException($message);
                        $warnings[] = $message;
                    }
                }
            }

            $values = [
                ':uid' => (int)$data['admin_user_id'],
                ':periodo' => (int)$data['periodo'],
                ':inicio' => (string)$data['fecha_inicio'],
                ':fin' => (string)$data['fecha_fin'],
                ':reintegro' => (string)$data['fecha_reintegro'],
                ':hora' => ($data['hora_reintegro'] ?? '') !== '' ? $data['hora_reintegro'] : null,
                ':dias' => (int)$data['dias_corridos'],
                ':derecho' => isset($data['dias_derecho_snapshot']) ? max(0, (int)$data['dias_derecho_snapshot']) : null,
                ':sector' => (string)$data['sector'],
                ':sucursal' => !empty($data['sucursal_id']) ? (int)$data['sucursal_id'] : null,
                ':sucursal_nombre' => $data['sucursal_nombre'] ?? null,
                ':estado' => $status,
                ':fraccion' => !empty($data['fraccionamiento_aceptado']) ? 1 : 0,
                ':observaciones' => trim((string)($data['observaciones'] ?? '')) ?: null,
                ':admin' => $adminId > 0 ? $adminId : null,
            ];
            if ($id > 0) {
                $st = $pdo->prepare('UPDATE empleado_vacaciones SET admin_user_id=:uid, periodo=:periodo,
                    fecha_inicio=:inicio, fecha_fin=:fin, fecha_reintegro=:reintegro, hora_reintegro=:hora,
                    dias_corridos=:dias, dias_derecho_snapshot=:derecho, sector_snapshot=:sector, sucursal_id=:sucursal,
                    sucursal_nombre_snapshot=:sucursal_nombre, estado=:estado, fraccionamiento_aceptado=:fraccion,
                    observaciones=:observaciones, actualizada_por=:admin, updated_at=NOW() WHERE id=:id');
                $values[':id'] = $id;
                $st->execute($values);
                $this->auditar($id, $adminId, 'actualizacion', 'Se actualizaron las fechas o datos de la asignación.');
            } else {
                $st = $pdo->prepare('INSERT INTO empleado_vacaciones
                    (admin_user_id, periodo, fecha_inicio, fecha_fin, fecha_reintegro, hora_reintegro,
                     dias_corridos, dias_derecho_snapshot, sector_snapshot, sucursal_id, sucursal_nombre_snapshot,
                    estado, fraccionamiento_aceptado, observaciones, creada_por, actualizada_por, created_at, updated_at)
                    VALUES (:uid,:periodo,:inicio,:fin,:reintegro,:hora,:dias,:derecho,:sector,:sucursal,:sucursal_nombre,
                            :estado,:fraccion,:observaciones,:creada_por,:actualizada_por,NOW(),NOW())');
                $values[':creada_por'] = $adminId > 0 ? $adminId : null;
                $values[':actualizada_por'] = $adminId > 0 ? $adminId : null;
                unset($values[':admin']);
                $st->execute($values);
                $id = (int)$pdo->lastInsertId();
                $this->auditar($id, $adminId, 'creacion', 'Asignación creada en estado ' . $status . '.');
            }
            $pdo->commit();
            return ['id' => $id, 'advertencias' => array_values(array_unique($warnings))];
        } catch (\Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            throw $e;
        }
    }

    public function cambiarEstado(int $id, string $estado, string $motivo, int $adminId): void
    {
        $this->ensureTables();
        if (!in_array($estado, ['planificado', 'notificado', 'en_curso', 'finalizado', 'cancelado'], true)) {
            throw new \RuntimeException('Estado no válido.');
        }
        $current = $this->find($id);
        if (!$current) throw new \RuntimeException('No se encontró la asignación.');
        if ($estado === 'cancelado' && trim($motivo) === '') throw new \RuntimeException('Indicá el motivo de cancelación.');
        $transitions = [
            'borrador' => ['cancelado'],
            'planificado' => ['cancelado'],
            'notificado' => ['en_curso', 'cancelado'],
            'en_curso' => ['finalizado'],
            'finalizado' => [],
            'cancelado' => [],
        ];
        if (!in_array($estado, $transitions[(string)$current['estado']] ?? [], true)) {
            throw new \RuntimeException('Una asignación finalizada o cancelada no se puede volver a modificar.');
        }
        if ($estado === 'en_curso' && date('Y-m-d') < (string)$current['fecha_inicio']) {
            throw new \RuntimeException('No se puede iniciar antes de la fecha de comienzo.');
        }
        if ($estado === 'finalizado' && date('Y-m-d') < (string)$current['fecha_fin']) {
            throw new \RuntimeException('No se puede finalizar antes de la fecha de fin.');
        }
        $st = Db::pdo()->prepare('UPDATE empleado_vacaciones SET estado=:estado,
            notificado_at=CASE WHEN :notificado = 1 THEN COALESCE(notificado_at,NOW()) ELSE notificado_at END,
            notificado_medio=CASE WHEN :medio_set = 1 THEN :medio ELSE notificado_medio END,
            cancelada_at=CASE WHEN :cancelada = 1 THEN NOW() ELSE cancelada_at END,
            motivo_cancelacion=CASE WHEN :motivo_set = 1 THEN :motivo ELSE motivo_cancelacion END,
            actualizada_por=:admin, updated_at=NOW() WHERE id=:id');
        $st->execute([
            ':estado' => $estado,
            ':notificado' => $estado === 'notificado' ? 1 : 0,
            ':medio_set' => $estado === 'notificado' ? 1 : 0,
            ':medio' => $estado === 'notificado' ? 'manual' : null,
            ':cancelada' => $estado === 'cancelado' ? 1 : 0,
            ':motivo_set' => $estado === 'cancelado' ? 1 : 0,
            ':motivo' => $estado === 'cancelado' ? trim($motivo) : null,
            ':admin' => $adminId > 0 ? $adminId : null,
            ':id' => $id,
        ]);
        $this->auditar($id, $adminId, $estado, $estado === 'cancelado' ? trim($motivo) : 'Cambio de estado.');
    }

    /** @return array<string,mixed>|null */
    public function findConEmpleado(int $id): ?array
    {
        $this->ensureTables();
        $st = Db::pdo()->prepare('SELECT v.*, a.nombre, a.username, ec.cuil, ec.telefono, ec.horario_habitual
            FROM empleado_vacaciones v
            INNER JOIN admin_users a ON a.id=v.admin_user_id
            LEFT JOIN empleado_config ec ON ec.admin_user_id=a.id
            WHERE v.id=:id LIMIT 1');
        $st->execute([':id' => $id]);
        return $st->fetch() ?: null;
    }

    public function guardarNotificacion(int $id, string $texto, string $medio, int $adminId): void
    {
        $this->ensureTables();
        $st = Db::pdo()->prepare("UPDATE empleado_vacaciones SET estado='notificado', notificado_at=NOW(), notificado_medio=:medio,
            notificacion_snapshot=:texto, actualizada_por=:admin, updated_at=NOW()
            WHERE id=:id AND estado IN ('planificado','notificado')");
        $st->execute([':medio' => $medio, ':texto' => $texto, ':admin' => $adminId, ':id' => $id]);
        if ($st->rowCount() <= 0) throw new \RuntimeException('Solo se pueden notificar vacaciones planificadas.');
        $this->auditar($id, $adminId, 'notificado', 'Comunicación registrada por ' . $medio . '.');
    }

    private function ensureCupoVentas(int $periodo): void
    {
        $st = Db::pdo()->prepare("INSERT IGNORE INTO empleado_vacaciones_cupos
            (periodo, sector, sucursal_id, max_simultaneos, minimo_activos, dias_min_tramo, bloquear_exceso, updated_at)
            VALUES (:periodo, 'Ventas', 0, 1, 0, 1, 1, NOW())");
        $st->execute([':periodo' => $periodo]);
    }

    private function auditar(int $vacacionesId, int $adminId, string $accion, string $detalle): void
    {
        Db::pdo()->prepare('INSERT INTO empleado_vacaciones_auditoria (vacaciones_id, admin_user_id, accion, detalle, created_at)
            VALUES (:vacaciones,:admin,:accion,:detalle,NOW())')->execute([
                ':vacaciones' => $vacacionesId,
                ':admin' => $adminId > 0 ? $adminId : null,
                ':accion' => $accion,
                ':detalle' => $detalle,
            ]);
    }
}
