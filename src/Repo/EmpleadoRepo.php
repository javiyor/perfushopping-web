<?php
declare(strict_types=1);

namespace Perfushopping\Web\Repo;

use Perfushopping\Web\Infra\Db;

final class EmpleadoRepo
{
    private static bool $asistenciaTableReady = false;
    private static bool $adelantosTableReady = false;
    private static bool $notasTableReady = false;
    private static bool $vacacionesEmployeeColumnsReady = false;

    private function ensureVacacionesEmployeeColumns(): void
    {
        if (self::$vacacionesEmployeeColumnsReady) return;
        (new AdminUserRepo())->hasSucursalTrabajoColumn();
        $pdo = Db::pdo();
        $columns = array_column($pdo->query('SHOW COLUMNS FROM empleado_config')->fetchAll(), 'Field');
        foreach ([
            'fecha_ingreso' => 'DATE DEFAULT NULL',
            'horario_habitual' => 'VARCHAR(120) DEFAULT NULL',
            'dias_descanso' => 'VARCHAR(40) DEFAULT NULL',
            'telefono' => 'VARCHAR(40) DEFAULT NULL',
        ] as $column => $definition) {
            if (!in_array($column, $columns, true)) {
                $pdo->exec('ALTER TABLE empleado_config ADD COLUMN `' . $column . '` ' . $definition);
            }
        }
        self::$vacacionesEmployeeColumnsReady = true;
    }

    /** Active employees, including sales users without an employee_config row yet. */
    public function empleadosParaVacaciones(): array
    {
        $this->ensureVacacionesEmployeeColumns();
        return Db::pdo()->query("SELECT a.id AS admin_user_id, a.nombre, a.username, a.rol,
                    a.sucursal_trabajo_id, s.nomsuc AS sucursal_nombre,
                    ec.id AS empleado_config_id, ec.cuil, ec.fecha_ingreso, ec.horario_habitual, ec.dias_descanso, ec.telefono,
                    COALESCE(ec.activo, 1) AS empleado_activo
                FROM admin_users a
                LEFT JOIN empleado_config ec ON ec.admin_user_id=a.id
                LEFT JOIN admin_sucursales s ON s.id=a.sucursal_trabajo_id
                WHERE a.activo=1 AND (a.rol='ventas' OR ec.admin_user_id IS NOT NULL)
                  AND COALESCE(ec.activo, 1)=1
                ORDER BY a.nombre ASC")->fetchAll();
    }

    /** Días distintos registrados como asistencia u horas en el rango indicado. */
    public function diasTrabajadosPeriodo(int $adminUserId, string $desde, string $hasta): int
    {
        if ($adminUserId <= 0) return 0;
        try {
            $this->ensureAsistenciaTable();
            $st = Db::pdo()->prepare('SELECT COUNT(*) FROM (
                    SELECT fecha FROM empleado_asistencia_turnos
                    WHERE admin_user_id=:uid1 AND confirmado=1 AND fecha BETWEEN :desde1 AND :hasta1
                    UNION
                    SELECT fecha FROM empleado_horas
                    WHERE admin_user_id=:uid2 AND horas>0 AND fecha BETWEEN :desde2 AND :hasta2
                ) dias_trabajados');
            $st->execute([
                ':uid1' => $adminUserId,
                ':desde1' => $desde,
                ':hasta1' => $hasta,
                ':uid2' => $adminUserId,
                ':desde2' => $desde,
                ':hasta2' => $hasta,
            ]);
            return (int)$st->fetchColumn();
        } catch (\Throwable $e) {
            error_log('EmpleadoRepo::diasTrabajadosPeriodo: ' . $e->getMessage());
            return 0;
        }
    }

    private function ensureNotasTable(): void
    {
        if (self::$notasTableReady) return;
        Db::pdo()->exec("CREATE TABLE IF NOT EXISTS empleado_notas (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            admin_user_id INT UNSIGNED NOT NULL,
            tipo VARCHAR(30) NOT NULL,
            fecha DATE NOT NULL,
            nota TEXT NOT NULL,
            notificar_liquidacion TINYINT(1) NOT NULL DEFAULT 1,
            creado_por INT UNSIGNED DEFAULT NULL,
            created_at DATETIME NOT NULL,
            KEY idx_emp_notas_periodo (admin_user_id, fecha, notificar_liquidacion)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        self::$notasTableReady = true;
    }

    public function notasEmpleado(int $adminUserId): array
    {
        $this->ensureNotasTable();
        $st = Db::pdo()->prepare('SELECT id, tipo, fecha, nota, notificar_liquidacion, created_at
            FROM empleado_notas WHERE admin_user_id=:uid ORDER BY fecha DESC, id DESC');
        $st->execute([':uid' => $adminUserId]);
        return $st->fetchAll();
    }

    public function notasParaLiquidacion(int $adminUserId, string $periodo): array
    {
        $this->ensureNotasTable();
        $inicio = $periodo . '-01';
        $fin = (new \DateTimeImmutable($inicio))->modify('+1 month')->format('Y-m-d');
        $st = Db::pdo()->prepare('SELECT id, tipo, fecha, nota FROM empleado_notas
            WHERE admin_user_id=:uid AND notificar_liquidacion=1 AND fecha>=:inicio AND fecha<:fin
            ORDER BY fecha, id');
        $st->execute([':uid' => $adminUserId, ':inicio' => $inicio, ':fin' => $fin]);
        return $st->fetchAll();
    }

    public function guardarNotaEmpleado(int $adminUserId, string $tipo, string $fecha, string $nota, bool $notificar, int $creadoPor): void
    {
        $this->ensureNotasTable();
        $st = Db::pdo()->prepare('INSERT INTO empleado_notas
            (admin_user_id, tipo, fecha, nota, notificar_liquidacion, creado_por, created_at)
            VALUES (:uid, :tipo, :fecha, :nota, :notificar, :creado_por, NOW())');
        $st->execute([
            ':uid' => $adminUserId,
            ':tipo' => $tipo,
            ':fecha' => $fecha,
            ':nota' => $nota,
            ':notificar' => $notificar ? 1 : 0,
            ':creado_por' => $creadoPor,
        ]);
    }

    public function eliminarNotaEmpleado(int $id, int $adminUserId): bool
    {
        $this->ensureNotasTable();
        $st = Db::pdo()->prepare('DELETE FROM empleado_notas WHERE id=:id AND admin_user_id=:uid LIMIT 1');
        $st->execute([':id' => $id, ':uid' => $adminUserId]);
        return $st->rowCount() > 0;
    }

    private function ensureAdelantosTable(): void
    {
        if (self::$adelantosTableReady) return;
        Db::pdo()->exec("CREATE TABLE IF NOT EXISTS empleado_adelantos (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            gasto_id INT UNSIGNED NOT NULL UNIQUE,
            admin_user_id INT UNSIGNED NOT NULL,
            fecha DATE NOT NULL,
            importe_cents INT NOT NULL,
            liquidacion_id INT UNSIGNED DEFAULT NULL,
            created_at DATETIME NOT NULL,
            KEY idx_emp_adelanto_periodo (admin_user_id, fecha, liquidacion_id),
            KEY idx_emp_adelanto_liquidacion (liquidacion_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        self::$adelantosTableReady = true;
    }

    public function prepararAdelantos(): void
    {
        $this->ensureAdelantosTable();
    }

    public function empleadoActivo(int $adminUserId): bool
    {
        $st = Db::pdo()->prepare('SELECT COUNT(*) FROM empleado_config ec INNER JOIN admin_users a ON a.id=ec.admin_user_id WHERE ec.admin_user_id=:id AND ec.activo=1 AND a.activo=1');
        $st->execute([':id' => $adminUserId]);
        return (int)$st->fetchColumn() > 0;
    }

    public function sincronizarAdelanto(int $gastoId, int $adminUserId, string $fecha, int $importeCents): void
    {
        $this->ensureAdelantosTable();
        if ($adminUserId <= 0) {
            $this->eliminarAdelanto($gastoId);
            return;
        }
        $st = Db::pdo()->prepare('INSERT INTO empleado_adelantos (gasto_id, admin_user_id, fecha, importe_cents, created_at)
            VALUES (:gasto, :uid, :fecha, :importe, NOW())
            ON DUPLICATE KEY UPDATE admin_user_id=VALUES(admin_user_id), fecha=VALUES(fecha), importe_cents=VALUES(importe_cents)');
        $st->execute([':gasto'=>$gastoId, ':uid'=>$adminUserId, ':fecha'=>$fecha, ':importe'=>$importeCents]);
    }

    /** Associates a salary expense with its liquidation without exposing it as a future advance. */
    private function asociarGastoLiquidacion(int $gastoId, int $adminUserId, string $fecha, int $importeCents, int $liquidacionId): void
    {
        $this->ensureAdelantosTable();
        $st = Db::pdo()->prepare('INSERT INTO empleado_adelantos (gasto_id, admin_user_id, fecha, importe_cents, liquidacion_id, created_at)
            VALUES (:gasto, :uid, :fecha, :importe, :liquidacion, NOW())
            ON DUPLICATE KEY UPDATE admin_user_id=VALUES(admin_user_id), fecha=VALUES(fecha), importe_cents=VALUES(importe_cents), liquidacion_id=VALUES(liquidacion_id)');
        $st->execute([
            ':gasto' => $gastoId,
            ':uid' => $adminUserId,
            ':fecha' => $fecha,
            ':importe' => $importeCents,
            ':liquidacion' => $liquidacionId,
        ]);
    }

    public function eliminarAdelanto(int $gastoId): void
    {
        $this->ensureAdelantosTable();
        Db::pdo()->prepare('DELETE FROM empleado_adelantos WHERE gasto_id=:gasto')->execute([':gasto'=>$gastoId]);
    }

    public function adelantoAsignado(int $gastoId): bool
    {
        $this->ensureAdelantosTable();
        $st = Db::pdo()->prepare('SELECT liquidacion_id FROM empleado_adelantos WHERE gasto_id=:gasto LIMIT 1');
        $st->execute([':gasto'=>$gastoId]);
        $id = $st->fetchColumn();
        return $id !== false && $id !== null;
    }

    public function fechaInicioAdelantos(int $adminUserId): string
    {
        $this->ensureAdelantosTable();
        $st = Db::pdo()->prepare("SELECT DATE(MAX(pagada_at)) FROM empleado_liquidacion WHERE admin_user_id=:uid AND estado='pagada'");
        $st->execute([':uid'=>$adminUserId]);
        $ultimaLiquidacion = (string)($st->fetchColumn() ?: '');
        if ($ultimaLiquidacion !== '') return $ultimaLiquidacion;

        $st = Db::pdo()->prepare('SELECT MIN(fecha) FROM empleado_adelantos WHERE admin_user_id=:uid AND liquidacion_id IS NULL AND fecha<=CURRENT_DATE()');
        $st->execute([':uid'=>$adminUserId]);
        return (string)($st->fetchColumn() ?: date('Y-m-01'));
    }

    public function adelantosDisponibles(int $adminUserId, string $desde, string $hasta): array
    {
        $this->ensureAdelantosTable();
        $st = Db::pdo()->prepare('SELECT id, gasto_id, fecha, importe_cents FROM empleado_adelantos
            WHERE admin_user_id=:uid AND liquidacion_id IS NULL AND fecha BETWEEN :desde AND :hasta
            ORDER BY fecha, id');
        $st->execute([':uid'=>$adminUserId, ':desde'=>$desde, ':hasta'=>$hasta]);
        return $this->agregarDescripcionGastos($st->fetchAll());
    }

    private function adelantosSeleccionados(int $adminUserId, array $ids, string $desde, string $hasta, bool $forUpdate = false): array
    {
        $this->ensureAdelantosTable();
        $ids = array_values(array_unique(array_filter(array_map('intval', $ids), static fn(int $id): bool => $id > 0)));
        if (!$ids) return [];
        $holders = [];
        $params = [':uid'=>$adminUserId, ':desde'=>$desde, ':hasta'=>$hasta];
        foreach ($ids as $i => $id) {
            $key = ':advance'.$i;
            $holders[] = $key;
            $params[$key] = $id;
        }
        $st = Db::pdo()->prepare('SELECT id, gasto_id, fecha, importe_cents FROM empleado_adelantos
            WHERE admin_user_id=:uid AND liquidacion_id IS NULL AND fecha BETWEEN :desde AND :hasta
              AND id IN ('.implode(',', $holders).') ORDER BY fecha, id'.($forUpdate ? ' FOR UPDATE' : ''));
        $st->execute($params);
        return $this->agregarDescripcionGastos($st->fetchAll());
    }

    private function agregarDescripcionGastos(array $adelantos): array
    {
        $gastosRepo = new GastoRepo();
        foreach ($adelantos as &$adelanto) {
            $gasto = $gastosRepo->findById((int)$adelanto['gasto_id']);
            $adelanto['descripcion'] = (string)($gasto['descripcion'] ?? $gasto['concepto'] ?? 'Adelanto de sueldo');
        }
        unset($adelanto);
        return $adelantos;
    }

    private function ensureAsistenciaTable(): void
    {
        if (self::$asistenciaTableReady) return;
        Db::pdo()->exec("CREATE TABLE IF NOT EXISTS empleado_asistencia_turnos (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            admin_user_id INT UNSIGNED NOT NULL,
            sucursal_id INT UNSIGNED NOT NULL,
            turno VARCHAR(10) NOT NULL,
            fecha DATE NOT NULL,
            horas DECIMAL(5,2) NOT NULL DEFAULT 4.00,
            confirmado TINYINT(1) NOT NULL DEFAULT 1,
            created_by INT UNSIGNED DEFAULT NULL,
            created_at DATETIME NOT NULL,
            UNIQUE KEY uq_empleado_asistencia_turno (admin_user_id, fecha, turno),
            KEY idx_empleado_asistencia_fecha (fecha),
            KEY idx_empleado_asistencia_user (admin_user_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        $columns = array_column(Db::pdo()->query('SHOW COLUMNS FROM empleado_asistencia_turnos')->fetchAll(), 'Field');
        if (!in_array('confirmado', $columns, true)) {
            Db::pdo()->exec('ALTER TABLE empleado_asistencia_turnos ADD COLUMN confirmado TINYINT(1) NOT NULL DEFAULT 1 AFTER horas');
        }
        self::$asistenciaTableReady = true;
    }

    /** Persiste como 4 horas cada turno en el que el vendedor fue marcado presente. */
    public function registrarAsistenciaTurno(array $adminUserIds, int $sucursalId, string $turno, string $fecha, int $createdBy): int
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $adminUserIds), static fn(int $id): bool => $id > 0)));
        if (!$ids || $sucursalId <= 0 || !in_array($turno, ['manana', 'tarde'], true) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $fecha)) {
            return 0;
        }
        $this->ensureAsistenciaTable();
        $st = Db::pdo()->prepare('INSERT IGNORE INTO empleado_asistencia_turnos
            (admin_user_id, sucursal_id, turno, fecha, horas, created_by, created_at)
            VALUES (:uid, :sucursal, :turno, :fecha, 4.00, :created_by, NOW())');
        $registradas = 0;
        foreach ($ids as $id) {
            $st->execute([
                ':uid' => $id,
                ':sucursal' => $sucursalId,
                ':turno' => $turno,
                ':fecha' => $fecha,
                ':created_by' => $createdBy > 0 ? $createdBy : null,
            ]);
            $registradas += $st->rowCount();
        }
        return $registradas;
    }

    public function turnosPresentesMes(int $adminUserId, string $periodo): array
    {
        $this->ensureAsistenciaTable();
        $st = Db::pdo()->prepare("SELECT et.*, s.nomsuc AS sucursal_nombre
            FROM empleado_asistencia_turnos et
            LEFT JOIN admin_sucursales s ON s.id = et.sucursal_id
            WHERE et.admin_user_id = :uid AND DATE_FORMAT(et.fecha, '%Y-%m') = :periodo
            ORDER BY et.fecha ASC, et.turno ASC");
        $st->execute([':uid' => $adminUserId, ':periodo' => $periodo]);
        return $st->fetchAll();
    }

    public function horasTurnosMes(int $adminUserId, string $periodo): float
    {
        return (float)$this->resumenHorasMes($adminUserId, $periodo)['horas_turnos'];
    }

    /** Horas manuales por fecha prevalecen sobre el cómputo automático de turnos de ese día. */
    public function resumenHorasMes(int $adminUserId, string $periodo): array
    {
        $horasManualesPorFecha = [];
        foreach ($this->horasDelMes($adminUserId, $periodo) as $registro) {
            $fecha = (string)($registro['fecha'] ?? '');
            if ($fecha !== '') {
                $horasManualesPorFecha[$fecha] = ($horasManualesPorFecha[$fecha] ?? 0.0) + (float)($registro['horas'] ?? 0);
            }
        }

        $horasTurnos = 0.0;
        $turnosIncluidos = 0;
        foreach ($this->turnosPresentesMes($adminUserId, $periodo) as $turno) {
            if ((int)($turno['confirmado'] ?? 1) !== 1) continue;
            $fecha = (string)($turno['fecha'] ?? '');
            if ($fecha === '' || isset($horasManualesPorFecha[$fecha])) continue;
            $horasTurnos += (float)($turno['horas'] ?? 4);
            $turnosIncluidos++;
        }

        $manuales = array_sum($horasManualesPorFecha);
        return [
            'horas_manuales' => (float)$manuales,
            'horas_turnos' => $horasTurnos,
            'total_horas' => (float)($manuales + $horasTurnos),
            'turnos_incluidos' => $turnosIncluidos,
        ];
    }

    public function listConfig(): array
    {
        $this->ensureVacacionesEmployeeColumns();
        return Db::pdo()->query('
            SELECT ec.*, a.nombre, a.username, a.rol, a.email, a.sucursal_trabajo_id, a.activo AS user_activo
            FROM empleado_config ec
            INNER JOIN admin_users a ON a.id = ec.admin_user_id
            ORDER BY a.nombre ASC
        ')->fetchAll();
    }

    public function listVendedoresDisponibles(): array
    {
        return Db::pdo()->query("
            SELECT a.id, a.nombre, a.username, a.rol
            FROM admin_users a
            WHERE a.activo = 1 AND a.rol IN ('ventas','superadmin')
            ORDER BY a.nombre ASC
        ")->fetchAll();
    }

    public function findConfig(int $adminUserId): ?array
    {
        $this->ensureVacacionesEmployeeColumns();
        $st = Db::pdo()->prepare('
            SELECT ec.*, a.nombre, a.username, a.rol, a.email, a.sucursal_trabajo_id, a.activo AS user_activo
            FROM empleado_config ec
            INNER JOIN admin_users a ON a.id = ec.admin_user_id
            WHERE ec.admin_user_id = :id
            LIMIT 1
        ');
        $st->execute([':id' => $adminUserId]);
        return $st->fetch() ?: null;
    }

    public function findVendedor(int $adminUserId): ?array
    {
        $st = Db::pdo()->prepare("
            SELECT id, nombre, username, rol
            FROM admin_users
            WHERE id = :id AND activo = 1 AND rol IN ('ventas','superadmin')
            LIMIT 1
        ");
        $st->execute([':id' => $adminUserId]);
        return $st->fetch() ?: null;
    }

    public function saveConfig(int $adminUserId, array $data): void
    {
        $this->ensureVacacionesEmployeeColumns();
        $pdo = Db::pdo();
        $st = $pdo->prepare('
            INSERT INTO empleado_config (admin_user_id, tipo, sueldo_base_cents, valor_hora_cents, cuil, fecha_ingreso, horario_habitual, dias_descanso, telefono, banco, cbu, activo, created_at, updated_at)
            VALUES (:uid, :tipo, :sueldo, :hora, :cuil, :fecha_ingreso, :horario_habitual, :dias_descanso, :telefono, :banco, :cbu, :activo, NOW(), NOW())
            ON DUPLICATE KEY UPDATE
                tipo = VALUES(tipo),
                sueldo_base_cents = VALUES(sueldo_base_cents),
                valor_hora_cents = VALUES(valor_hora_cents),
                cuil = VALUES(cuil),
                fecha_ingreso = VALUES(fecha_ingreso),
                horario_habitual = VALUES(horario_habitual),
                dias_descanso = VALUES(dias_descanso),
                telefono = VALUES(telefono),
                banco = VALUES(banco),
                cbu = VALUES(cbu),
                activo = VALUES(activo),
                updated_at = NOW()
        ');
        $st->execute([
            ':uid' => $adminUserId,
            ':tipo' => $data['tipo'],
            ':sueldo' => (int)($data['sueldo_base_cents'] ?? 0),
            ':hora' => (int)($data['valor_hora_cents'] ?? 0),
            ':cuil' => $data['cuil'] ?? null,
            ':fecha_ingreso' => ($data['fecha_ingreso'] ?? '') !== '' ? $data['fecha_ingreso'] : null,
            ':horario_habitual' => trim((string)($data['horario_habitual'] ?? '')) ?: null,
            ':dias_descanso' => trim((string)($data['dias_descanso'] ?? '')) ?: null,
            ':telefono' => trim((string)($data['telefono'] ?? '')) ?: null,
            ':banco' => $data['banco'] ?? null,
            ':cbu' => $data['cbu'] ?? null,
            ':activo' => (int)($data['activo'] ?? 1),
        ]);
    }

    public function getComisiones(int $adminUserId): array
    {
        $st = Db::pdo()->prepare('
            SELECT ec.*, s.nomsub
            FROM empleado_comisiones ec
            LEFT JOIN subrubro s ON s.codsub = ec.codsub
            WHERE ec.admin_user_id = :uid
            ORDER BY s.nomsub ASC
        ');
        $st->execute([':uid' => $adminUserId]);
        return $st->fetchAll();
    }

    public function saveComision(int $adminUserId, int $codsub, float $porcentaje): void
    {
        $st = Db::pdo()->prepare('
            INSERT INTO empleado_comisiones (admin_user_id, codsub, porcentaje, created_at)
            VALUES (:uid, :codsub, :pct, NOW())
            ON DUPLICATE KEY UPDATE porcentaje = VALUES(porcentaje)
        ');
        $st->execute([':uid' => $adminUserId, ':codsub' => $codsub, ':pct' => $porcentaje]);
    }

    public function deleteComision(int $adminUserId, int $codsub): void
    {
        $st = Db::pdo()->prepare('DELETE FROM empleado_comisiones WHERE admin_user_id = :uid AND codsub = :codsub LIMIT 1');
        $st->execute([':uid' => $adminUserId, ':codsub' => $codsub]);
    }

    /** Copia las comisiones del empleado a todos los demás empleados activos (ventas/superadmin). Devuelve a cuántos. */
    public function compartirComisiones(int $sourceUserId): int
    {
        $pdo = Db::pdo();
        try {
            $pdo->beginTransaction();

            $st = $pdo->prepare("
                DELETE ec FROM empleado_comisiones ec
                INNER JOIN admin_users a ON a.id = ec.admin_user_id
                WHERE a.activo = 1 AND a.rol IN ('ventas','superadmin') AND ec.admin_user_id <> :src
            ");
            $st->execute([':src' => $sourceUserId]);

            $st = $pdo->prepare("
                INSERT INTO empleado_comisiones (admin_user_id, codsub, porcentaje, created_at)
                SELECT a.id, src.codsub, src.porcentaje, NOW()
                FROM empleado_comisiones src
                CROSS JOIN admin_users a
                WHERE src.admin_user_id = :src
                  AND a.activo = 1 AND a.rol IN ('ventas','superadmin') AND a.id <> :src
                ON DUPLICATE KEY UPDATE porcentaje = VALUES(porcentaje)
            ");
            $st->execute([':src' => $sourceUserId]);

            $st = $pdo->prepare("
                SELECT COUNT(DISTINCT ec.admin_user_id)
                FROM empleado_comisiones ec
                INNER JOIN admin_users a ON a.id = ec.admin_user_id
                WHERE a.activo = 1 AND a.rol IN ('ventas','superadmin') AND ec.admin_user_id <> :src
            ");
            $st->execute([':src' => $sourceUserId]);
            $empleados = (int)$st->fetchColumn();

            $pdo->commit();
            return $empleados;
        } catch (\Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }

    /**
     * Comisiones ganadas por marca y total por empleado en un periodo (YYYY-MM).
     * Considera facturas emitidas aunque todavía no tengan CAE.
     * Si $soloUid viene informado, devuelve solo ese empleado.
     */
    public function comisionesGanadas(string $periodo, ?int $soloUid = null): array
    {
        $pdo = Db::pdo();

        $sql = "
            SELECT ec.admin_user_id, a.nombre, ec.tipo
            FROM empleado_config ec
            INNER JOIN admin_users a ON a.id = ec.admin_user_id
            WHERE a.activo = 1 AND a.rol IN ('ventas','superadmin')
        ";
        $params = [];
        if ($soloUid !== null && $soloUid > 0) {
            $sql .= ' AND ec.admin_user_id = :uidEmp';
            $params[':uidEmp'] = $soloUid;
        }
        $sql .= ' ORDER BY a.nombre ASC';
        $st = $pdo->prepare($sql);
        $st->execute($params);

        $empleados = [];
        foreach ($st->fetchAll() as $r) {
            $uid = (int)$r['admin_user_id'];
            $empleados[$uid] = [
                'admin_user_id' => $uid,
                'nombre' => (string)$r['nombre'],
                'tipo' => (string)$r['tipo'],
                'marcas' => [],
                'total_cents' => 0,
            ];
        }

        $sql = "
            SELECT ec.admin_user_id, ec.codsub, ec.porcentaje, s.nomsub
            FROM empleado_comisiones ec
            INNER JOIN empleado_config cfg ON cfg.admin_user_id = ec.admin_user_id
            LEFT JOIN subrubro s ON s.codsub = ec.codsub
        ";
        $params = [];
        if ($soloUid !== null && $soloUid > 0) {
            $sql .= ' WHERE ec.admin_user_id = :uidCom';
            $params[':uidCom'] = $soloUid;
        }
        $sql .= ' ORDER BY ec.admin_user_id, s.nomsub ASC';
        $st = $pdo->prepare($sql);
        $st->execute($params);

        $seed = [];
        foreach ($st->fetchAll() as $r) {
            $uid = (int)$r['admin_user_id'];
            if (!isset($empleados[$uid])) {
                continue;
            }
            $cod = (int)$r['codsub'];
            $pct = (float)$r['porcentaje'];
            $seed[$uid][$cod] = count($empleados[$uid]['marcas']);
            $empleados[$uid]['marcas'][] = [
                'codsub' => $cod,
                'marca' => $r['nomsub'] !== null && $r['nomsub'] !== '' ? (string)$r['nomsub'] : ('Marca #' . $cod),
                'porcentaje' => $pct,
                'ventas_cents' => 0,
                'comision_cents' => 0,
            ];
        }

        $sql = "
            SELECT f.vendedor_id, COALESCE(p.codsub, 0) AS codsub,
                   CASE WHEN f.tipo_comprobante = 'NC' THEN -fi.total_cents ELSE fi.total_cents END AS total_cents
            FROM factura_items fi
            INNER JOIN facturas f ON f.id = fi.factura_id
            LEFT JOIN producto p ON p.idprodu = fi.idprodu
            WHERE f.estado = 'emitida'
              AND f.vendedor_id IS NOT NULL
              AND DATE_FORMAT(f.fecha, '%Y-%m') = :periodo
        ";
        $params = [':periodo' => $periodo];
        if ($soloUid !== null && $soloUid > 0) {
            $sql .= ' AND f.vendedor_id = :uidVent';
            $params[':uidVent'] = $soloUid;
        }
        $st = $pdo->prepare($sql);
        $st->execute($params);

        foreach ($st->fetchAll() as $r) {
            $uid = (int)$r['vendedor_id'];
            $cod = (int)$r['codsub'];
            if (!isset($seed[$uid][$cod])) {
                continue;
            }
            $total = (int)$r['total_cents'];
            $row = &$empleados[$uid]['marcas'][$seed[$uid][$cod]];
            $row['ventas_cents'] += $total;
            $row['comision_cents'] += (int)round($total * $row['porcentaje'] / 100);
            unset($row);
        }

        foreach ($empleados as $uid => $emp) {
            $totalEmp = 0;
            foreach ($emp['marcas'] as $m) {
                $totalEmp += (int)$m['comision_cents'];
            }
            $empleados[$uid]['total_cents'] = $totalEmp;
        }

        return array_values($empleados);
    }

    public function listMarcas(): array
    {
        return Db::pdo()->query('SELECT codsub, nomsub FROM subrubro ORDER BY nomsub ASC')->fetchAll();
    }

    public function horasDelMes(int $adminUserId, string $periodo): array
    {
        $st = Db::pdo()->prepare("
            SELECT * FROM empleado_horas
            WHERE admin_user_id = :uid AND DATE_FORMAT(fecha, '%Y-%m') = :periodo
            ORDER BY fecha ASC
        ");
        $st->execute([':uid' => $adminUserId, ':periodo' => $periodo]);
        return $st->fetchAll();
    }

    public function horasManualesMes(int $adminUserId, string $periodo): float
    {
        $st = Db::pdo()->prepare("
            SELECT COALESCE(SUM(horas), 0) FROM empleado_horas
            WHERE admin_user_id = :uid AND DATE_FORMAT(fecha, '%Y-%m') = :periodo
        ");
        $st->execute([':uid' => $adminUserId, ':periodo' => $periodo]);
        return (float)$st->fetchColumn();
    }

    public function totalHorasMes(int $adminUserId, string $periodo): float
    {
        return (float)$this->resumenHorasMes($adminUserId, $periodo)['total_horas'];
    }

    public function guardarHoras(int $adminUserId, string $fecha, float $horas, string $concepto, int $createdBy): int
    {
        $st = Db::pdo()->prepare('
            INSERT INTO empleado_horas (admin_user_id, fecha, horas, concepto, created_by, created_at)
            VALUES (:uid, :fecha, :horas, :concepto, :cb, NOW())
        ');
        $st->execute([
            ':uid' => $adminUserId,
            ':fecha' => $fecha,
            ':horas' => $horas,
            ':concepto' => $concepto ?: null,
            ':cb' => $createdBy,
        ]);
        return (int)Db::pdo()->lastInsertId();
    }

    public function actualizarHoras(int $id, int $adminUserId, string $fecha, float $horas, string $concepto): bool
    {
        $st = Db::pdo()->prepare('UPDATE empleado_horas
            SET fecha = :fecha, horas = :horas, concepto = :concepto
            WHERE id = :id AND admin_user_id = :uid LIMIT 1');
        $st->execute([
            ':fecha' => $fecha,
            ':horas' => $horas,
            ':concepto' => $concepto !== '' ? $concepto : null,
            ':id' => $id,
            ':uid' => $adminUserId,
        ]);
        if ($st->rowCount() > 0) return true;
        $check = Db::pdo()->prepare('SELECT COUNT(*) FROM empleado_horas WHERE id = :id AND admin_user_id = :uid');
        $check->execute([':id' => $id, ':uid' => $adminUserId]);
        return (int)$check->fetchColumn() > 0;
    }

    /** Guarda confirmaciones y horas editadas para los turnos presentes de un mes. */
    public function guardarConfirmacionTurnos(int $adminUserId, string $periodo, array $turnosConfirmados, array $horasPorTurno): void
    {
        $this->ensureAsistenciaTable();
        $inicio = $periodo . '-01';
        $fin = (new \DateTimeImmutable($inicio))->modify('+1 month')->format('Y-m-d');
        $ids = array_values(array_unique(array_filter(array_map('intval', $turnosConfirmados), static fn(int $id): bool => $id > 0)));
        $pdo = Db::pdo();
        $pdo->beginTransaction();
        try {
            $pdo->prepare('UPDATE empleado_asistencia_turnos SET confirmado = 0
                WHERE admin_user_id = :uid AND fecha >= :desde AND fecha < :hasta')
                ->execute([':uid' => $adminUserId, ':desde' => $inicio, ':hasta' => $fin]);

            $actualizarHoras = $pdo->prepare('UPDATE empleado_asistencia_turnos
                SET horas = :horas WHERE id = :id AND admin_user_id = :uid AND fecha >= :desde AND fecha < :hasta');
            foreach ($horasPorTurno as $id => $horas) {
                $id = (int)$id;
                $horas = (float)$horas;
                if ($id <= 0 || $horas < 0.5 || $horas > 24) continue;
                $actualizarHoras->execute([':horas' => $horas, ':id' => $id, ':uid' => $adminUserId, ':desde' => $inicio, ':hasta' => $fin]);
            }

            if ($ids) {
                $marks = implode(',', array_fill(0, count($ids), '?'));
                $sql = "UPDATE empleado_asistencia_turnos SET confirmado = 1 WHERE admin_user_id = ? AND fecha >= ? AND fecha < ? AND id IN ({$marks})";
                $pdo->prepare($sql)->execute(array_merge([$adminUserId, $inicio, $fin], $ids));
            }
            $pdo->commit();
        } catch (\Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            throw $e;
        }
    }

    public function eliminarHoras(int $id, int $adminUserId): bool
    {
        $st = Db::pdo()->prepare('DELETE FROM empleado_horas WHERE id = :id AND admin_user_id = :uid LIMIT 1');
        $st->execute([':id' => $id, ':uid' => $adminUserId]);
        return $st->rowCount() > 0;
    }

    public function ventasDelMes(int $vendedorId, string $periodo): array
    {
        $st = Db::pdo()->prepare("
            SELECT fi.*, p.codsub, f.tipo_comprobante
            FROM factura_items fi
            INNER JOIN facturas f ON f.id = fi.factura_id
            LEFT JOIN producto p ON p.idprodu = fi.idprodu
            WHERE f.vendedor_id = :vid
              AND f.estado = 'emitida'
              AND DATE_FORMAT(f.fecha, '%Y-%m') = :periodo
            ORDER BY f.fecha ASC
        ");
        $st->execute([':vid' => $vendedorId, ':periodo' => $periodo]);
        return $st->fetchAll();
    }

    public function comisionesDelVendedor(int $vendedorId): array
    {
        $st = Db::pdo()->prepare('
            SELECT ec.codsub, ec.porcentaje
            FROM empleado_comisiones ec
            WHERE ec.admin_user_id = :uid
        ');
        $st->execute([':uid' => $vendedorId]);
        $result = [];
        foreach ($st->fetchAll() as $row) {
            $result[(int)$row['codsub']] = (float)$row['porcentaje'];
        }
        return $result;
    }

    public function calcularLiquidacion(int $vendedorId, string $periodo, array $adelantoIds = [], string $adelantosDesde = '', string $adelantosHasta = ''): array
    {
        $config = $this->findConfig($vendedorId);
        if (!$config) {
            throw new \RuntimeException('El empleado no tiene configuración salarial.');
        }

        $sueldoBase = (int)$config['sueldo_base_cents'];
        $valorHora = (int)$config['valor_hora_cents'];
        $resumenHoras = $this->resumenHorasMes($vendedorId, $periodo);
        $horasManuales = $resumenHoras['horas_manuales'];
        $horasTurnos = $resumenHoras['horas_turnos'];
        $totalHoras = $resumenHoras['total_horas'];
        $tipo = (string)$config['tipo'];
        $sueldoBaseAplicado = in_array($tipo, ['fijo', 'mixto'], true) ? $sueldoBase : 0;
        $horasCents = in_array($tipo, ['horas', 'mixto'], true) ? (int)round($totalHoras * $valorHora) : 0;

        $comisionCents = 0;
        $comisiones = $this->comisionesDelVendedor($vendedorId);
        if ($comisiones) {
            $items = $this->ventasDelMes($vendedorId, $periodo);
            foreach ($items as $it) {
                $codsub = (int)($it['codsub'] ?? 0);
                $pct = $comisiones[$codsub] ?? 0;
                if ($pct > 0) {
                    $importeVenta = (int)$it['total_cents'];
                    if ((string)($it['tipo_comprobante'] ?? '') === 'NC') $importeVenta = -$importeVenta;
                    $comisionCents += (int)round($importeVenta * $pct / 100);
                }
            }
        }

        $adelantos = $this->adelantosSeleccionados($vendedorId, $adelantoIds, $adelantosDesde, $adelantosHasta);
        $adelantoCents = array_sum(array_map(static fn(array $a): int => (int)$a['importe_cents'], $adelantos));
        $total = $sueldoBaseAplicado + $horasCents + $comisionCents - $adelantoCents;

        return [
            'admin_user_id' => $vendedorId,
            'periodo' => $periodo,
            'tipo' => $tipo,
            'sueldo_base_cents' => $sueldoBaseAplicado,
            'horas_cents' => $horasCents,
            'comision_cents' => $comisionCents,
            'adelanto_cents' => $adelantoCents,
            'adelanto_ids' => array_map(static fn(array $a): int => (int)$a['id'], $adelantos),
            'adelantos_desde' => $adelantosDesde,
            'adelantos_hasta' => $adelantosHasta,
            'total_cents' => $total,
            'horas_manuales' => $horasManuales,
            'horas_turnos' => $horasTurnos,
            'total_horas' => $totalHoras,
            'turnos_presentes' => $resumenHoras['turnos_incluidos'],
            'valor_hora_cents' => $valorHora,
            'detalle' => json_encode([
                'total_horas' => $totalHoras,
                'horas_manuales' => $horasManuales,
                'horas_turnos' => $horasTurnos,
                'turnos_incluidos' => $resumenHoras['turnos_incluidos'],
                'comisiones_aplicadas' => $comisiones,
                'adelanto_cents' => $adelantoCents,
            ]),
        ];
    }

    /** Calculates the SAC as half of the highest gross monthly salary recorded in the semester. */
    public function calcularSacLiquidacion(int $vendedorId, string $periodo, ?int $importeCents = null): array
    {
        if (!preg_match('/^(\d{4})-S([12])$/', $periodo, $matches)) {
            throw new \RuntimeException('El período del SAC debe ser un semestre válido.');
        }
        if (!$this->findConfig($vendedorId)) {
            throw new \RuntimeException('El empleado no tiene configuración salarial.');
        }

        $year = (int)$matches[1];
        $semestre = (int)$matches[2];
        $primerMes = $semestre === 1 ? 1 : 7;
        $desde = sprintf('%04d-%02d', $year, $primerMes);
        $hasta = sprintf('%04d-%02d', $year, $primerMes + 5);
        $st = Db::pdo()->prepare("SELECT COALESCE(MAX(sueldo_base_cents + horas_cents + comision_cents), 0)
            FROM empleado_liquidacion
            WHERE admin_user_id=:uid AND periodo>=:desde AND periodo<=:hasta AND estado<>'anulada'
              AND COALESCE(JSON_UNQUOTE(JSON_EXTRACT(detalle, '$.tipo_liquidacion')), '')<>'sac'");
        $st->execute([':uid' => $vendedorId, ':desde' => $desde, ':hasta' => $hasta]);
        $mayorSueldoCents = (int)$st->fetchColumn();
        $importeCalculado = (int)round($mayorSueldoCents / 2);
        $importe = $importeCents ?? $importeCalculado;
        if ($importe < 0) throw new \RuntimeException('El importe del SAC no puede ser negativo.');

        return [
            'admin_user_id' => $vendedorId,
            'periodo' => $periodo,
            'tipo' => 'sac',
            'sueldo_base_cents' => $importe,
            'horas_cents' => 0,
            'comision_cents' => 0,
            'adelanto_cents' => 0,
            'adelanto_ids' => [],
            'adelantos_desde' => '',
            'adelantos_hasta' => '',
            'total_cents' => $importe,
            'sac_mayor_sueldo_cents' => $mayorSueldoCents,
            'sac_importe_calculado_cents' => $importeCalculado,
            'detalle' => json_encode([
                'tipo_liquidacion' => 'sac',
                'semestre' => $semestre,
                'mayor_sueldo_bruto_cents' => $mayorSueldoCents,
                'importe_calculado_cents' => $importeCalculado,
                'importe_cents' => $importe,
            ], JSON_UNESCAPED_UNICODE),
        ];
    }

    public function guardarLiquidacion(array $liq, int $createdBy): int
    {
        // Table creation may implicitly commit; initialize before the transaction starts.
        $this->ensureAdelantosTable();
        $pdo = Db::pdo();
        $pdo->beginTransaction();
        try {
        $detalle = json_decode((string)($liq['detalle'] ?? ''), true);
        $esSac = is_array($detalle) && ($detalle['tipo_liquidacion'] ?? '') === 'sac';
        if ($esSac) {
            $duplicado = $pdo->prepare("SELECT COUNT(*) FROM empleado_liquidacion
                WHERE admin_user_id=:uid AND periodo=:periodo AND estado<>'anulada'
                  AND COALESCE(JSON_UNQUOTE(JSON_EXTRACT(detalle, '$.tipo_liquidacion')), '')='sac'");
            $duplicado->execute([':uid' => (int)$liq['admin_user_id'], ':periodo' => (string)$liq['periodo']]);
            if ((int)$duplicado->fetchColumn() > 0) {
                throw new \RuntimeException('Ya existe una liquidación SAC activa para este semestre. Anulá la anterior para registrar otra.');
            }
        }
        $adelantoIds = $esSac ? [] : (array)($liq['adelanto_ids'] ?? []);
        $adelantos = $esSac ? [] : $this->adelantosSeleccionados(
            (int)$liq['admin_user_id'],
            $adelantoIds,
            (string)($liq['adelantos_desde'] ?? ''),
            (string)($liq['adelantos_hasta'] ?? ''),
            true
        );
        $expectedIds = array_values(array_unique(array_filter(array_map('intval', $adelantoIds), static fn(int $id): bool => $id > 0)));
        if (count($adelantos) !== count($expectedIds)) {
            throw new \RuntimeException('Uno o más gastos seleccionados ya no están disponibles. Revisá el período y volvé a calcular la liquidación.');
        }
        $adelantoCents = array_sum(array_map(static fn(array $a): int => (int)$a['importe_cents'], $adelantos));
        $liq['adelanto_cents'] = $adelantoCents;
        if ($esSac) {
            $liq['total_cents'] = (int)$liq['sueldo_base_cents'];
        } else {
            $liq['total_cents'] = (int)$liq['sueldo_base_cents'] + (int)$liq['horas_cents'] + (int)$liq['comision_cents'] - $adelantoCents;
        }
        if (is_array($detalle)) {
            $detalle['adelanto_cents'] = $adelantoCents;
            if ($esSac) $detalle['importe_cents'] = (int)$liq['total_cents'];
            $liq['detalle'] = json_encode($detalle);
        }
        $st = $pdo->prepare('
            INSERT INTO empleado_liquidacion (admin_user_id, periodo, sueldo_base_cents, horas_cents, comision_cents, total_cents, estado, detalle, created_by, created_at)
            VALUES (:uid, :periodo, :sueldo, :horas, :comision, :total, :estado, :detalle, :cb, NOW())
        ');
        $st->execute([
            ':uid' => $liq['admin_user_id'],
            ':periodo' => $liq['periodo'],
            ':sueldo' => $liq['sueldo_base_cents'],
            ':horas' => $liq['horas_cents'],
            ':comision' => $liq['comision_cents'],
            ':total' => $liq['total_cents'],
            ':estado' => 'calculada',
            ':detalle' => $liq['detalle'] ?? null,
            ':cb' => $createdBy,
        ]);
        $liquidacionId = (int)$pdo->lastInsertId();
        if ($adelantos) {
            $link = $pdo->prepare('UPDATE empleado_adelantos SET liquidacion_id=:liq WHERE id=:id AND liquidacion_id IS NULL');
            foreach ($adelantos as $adelanto) $link->execute([':liq'=>$liquidacionId, ':id'=>(int)$adelanto['id']]);
        }
        $pdo->commit();
        return $liquidacionId;
        } catch (\Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            throw $e;
        }
    }

    /** Saves a SAC as paid and records each payment portion as a salary expense. */
    public function guardarLiquidacionSacPagada(
        array $liq,
        int $createdBy,
        array $pagos,
        int $sucursalId = 0,
        int $puntoVenta = 0,
        string $fechaPago = ''
    ): int {
        $detalle = json_decode((string)($liq['detalle'] ?? ''), true);
        if (!is_array($detalle) || ($detalle['tipo_liquidacion'] ?? '') !== 'sac') {
            throw new \RuntimeException('La liquidación indicada no es un SAC.');
        }
        $this->ensureAdelantosTable();
        $config = $this->findConfig((int)($liq['admin_user_id'] ?? 0));
        if (!$config) throw new \RuntimeException('No se encontró la configuración del empleado.');
        $gastosRepo = new GastoRepo();
        $cuentaSueldo = $gastosRepo->cuentaSueldo();
        if (!$cuentaSueldo) throw new \RuntimeException('No hay una cuenta contable de sueldos configurada.');
        $cajaRepo = new CajaRepo();
        $cajaRepo->saldoGeneral(); // Prepare its table before opening the transaction.
        $fechaPago = $fechaPago !== '' ? $fechaPago : date('Y-m-d');
        $fechaValida = \DateTimeImmutable::createFromFormat('!Y-m-d', $fechaPago);
        if (!$fechaValida || $fechaValida->format('Y-m-d') !== $fechaPago) {
            throw new \RuntimeException('La fecha de pago no es válida.');
        }

        $pdo = Db::pdo();
        $pdo->beginTransaction();
        try {
            $st = $pdo->prepare("SELECT id, estado FROM empleado_liquidacion
                WHERE admin_user_id=:uid AND periodo=:periodo AND estado<>'anulada'
                  AND COALESCE(JSON_UNQUOTE(JSON_EXTRACT(detalle, '$.tipo_liquidacion')), '')='sac'
                ORDER BY id DESC FOR UPDATE");
            $st->execute([':uid' => (int)$liq['admin_user_id'], ':periodo' => (string)$liq['periodo']]);
            $liquidacionesExistentes = $st->fetchAll();
            if (count($liquidacionesExistentes) > 1) {
                throw new \RuntimeException('Hay más de una liquidación SAC activa para este semestre. Revisá el historial antes de continuar.');
            }
            if ($liquidacionesExistentes && $liquidacionesExistentes[0]['estado'] !== 'calculada') {
                throw new \RuntimeException('La liquidación SAC de este semestre ya fue procesada.');
            }

            $normalizados = [];
            $totalPagos = 0;
            foreach ($pagos as $pago) {
                if (!is_array($pago)) continue;
                $forma = trim((string)($pago['forma_pago'] ?? ''));
                $montoCents = (int)($pago['monto_cents'] ?? 0);
                $bancoCuentaId = (int)($pago['banco_cuenta_id'] ?? 0);
                if (!in_array($forma, ['efectivo', 'transferencia'], true) || $montoCents <= 0) {
                    throw new \RuntimeException('Cada forma de pago debe tener un medio válido y un importe mayor a cero.');
                }
                $banco = null;
                if ($forma === 'transferencia') {
                    if ($bancoCuentaId <= 0) throw new \RuntimeException('Seleccioná una cuenta bancaria para cada transferencia.');
                    $st = $pdo->prepare('SELECT id, banco, numero_cuenta, cbu FROM banco_cuentas WHERE id=:id AND activo=1 LIMIT 1');
                    $st->execute([':id' => $bancoCuentaId]);
                    $banco = $st->fetch();
                    if (!$banco) throw new \RuntimeException('Una de las cuentas bancarias seleccionadas no está activa.');
                }
                $normalizados[] = [
                    'forma_pago' => $forma,
                    'monto_cents' => $montoCents,
                    'banco_cuenta_id' => $forma === 'transferencia' ? $bancoCuentaId : null,
                    'banco_nombre' => $banco ? (string)$banco['banco'] : null,
                    'banco_numero_cuenta' => $banco ? (string)($banco['numero_cuenta'] ?? '') : null,
                    'banco_cbu' => $banco ? (string)($banco['cbu'] ?? '') : null,
                ];
                $totalPagos += $montoCents;
            }
            $totalLiquidacion = (int)($liq['total_cents'] ?? 0);
            if (!$normalizados || count($normalizados) > 2 || $totalPagos !== $totalLiquidacion) {
                throw new \RuntimeException('Los importes de pago deben sumar exactamente el total del SAC y usar como máximo dos formas de pago.');
            }

            $detalle['forma_pago'] = count($normalizados) === 1 ? $normalizados[0]['forma_pago'] : 'mixto';
            $detalle['pagos'] = $normalizados;
            $detalle['pagado_por_id'] = $createdBy;
            $detalle['fecha_pago'] = $fechaPago;
            $detalle['adelanto_cents'] = 0;
            if ($liquidacionesExistentes) {
                $liquidacionId = (int)$liquidacionesExistentes[0]['id'];
                $pdo->prepare("UPDATE empleado_liquidacion SET sueldo_base_cents=:sueldo, horas_cents=0, comision_cents=0,
                    total_cents=:total, detalle=:detalle WHERE id=:id AND estado='calculada' LIMIT 1")
                    ->execute([
                        ':sueldo' => $totalLiquidacion,
                        ':total' => $totalLiquidacion,
                        ':detalle' => json_encode($detalle, JSON_UNESCAPED_UNICODE),
                        ':id' => $liquidacionId,
                    ]);
            } else {
                $insert = $pdo->prepare("INSERT INTO empleado_liquidacion
                    (admin_user_id, periodo, sueldo_base_cents, horas_cents, comision_cents, total_cents, estado, detalle, created_by, created_at)
                    VALUES (:uid, :periodo, :sueldo, 0, 0, :total, 'calculada', :detalle, :cb, NOW())");
                $insert->execute([
                    ':uid' => (int)$liq['admin_user_id'],
                    ':periodo' => (string)$liq['periodo'],
                    ':sueldo' => $totalLiquidacion,
                    ':total' => $totalLiquidacion,
                    ':detalle' => json_encode($detalle, JSON_UNESCAPED_UNICODE),
                    ':cb' => $createdBy,
                ]);
                $liquidacionId = (int)$pdo->lastInsertId();
            }
            $nombreEmpleado = trim((string)($config['nombre'] ?? $config['username'] ?? 'Empleado'));
            $gastosIds = [];
            foreach ($normalizados as $indice => &$pago) {
                $formaTexto = $pago['forma_pago'] === 'transferencia' ? 'transferencia bancaria' : 'efectivo';
                $concepto = 'Pago SAC ' . (string)$liq['periodo'] . ' - ' . $nombreEmpleado;
                if (count($normalizados) > 1) $concepto .= ' (' . ($indice + 1) . '/' . count($normalizados) . ' ' . $formaTexto . ')';
                $gastoId = $gastosRepo->create([
                    'fecha' => $fechaPago,
                    'idcta1' => (int)$cuentaSueldo['idcta1'],
                    'descripcion' => $concepto,
                    'importe_cents' => (int)$pago['monto_cents'],
                    'forma_pago' => $pago['forma_pago'],
                    'caja_destino' => 'general',
                    'banco_cuenta_id' => (int)($pago['banco_cuenta_id'] ?? 0),
                    'cheque_id' => 0,
                    'sucursal_id' => $sucursalId,
                    'punto_venta' => $puntoVenta,
                    'created_by' => $createdBy,
                ]);
                if ($gastoId <= 0) throw new \RuntimeException('No se pudo registrar uno de los gastos del SAC.');
                $this->asociarGastoLiquidacion($gastoId, (int)$liq['admin_user_id'], $fechaPago, (int)$pago['monto_cents'], $liquidacionId);
                if ($pago['forma_pago'] === 'efectivo') {
                    $movimientoId = $cajaRepo->agregarMovimientoGeneral('egreso', 'gasto', $gastoId, 'Gasto: ' . $concepto, (int)$pago['monto_cents'], $createdBy, $fechaPago . ' ' . date('H:i:s'));
                    if ($movimientoId <= 0) throw new \RuntimeException('No se pudo registrar el egreso de efectivo en Caja General.');
                } else {
                    (new BancoMovimientoRepo())->create((int)$pago['banco_cuenta_id'], 'debito', 'gasto', $gastoId, 'Gasto: ' . $concepto, (int)$pago['monto_cents'], $fechaPago, $createdBy);
                }
                $pago['gasto_id'] = $gastoId;
                $gastosIds[] = $gastoId;
            }
            unset($pago);
            $detalle['pagos'] = $normalizados;
            $detalle['gastos_ids'] = $gastosIds;
            $st = $pdo->prepare("UPDATE empleado_liquidacion SET estado='pagada', pagada_at=NOW(), detalle=:detalle
                WHERE id=:id AND estado='calculada' LIMIT 1");
            $st->execute([':detalle' => json_encode($detalle, JSON_UNESCAPED_UNICODE), ':id' => $liquidacionId]);
            if ($st->rowCount() !== 1) throw new \RuntimeException('No se pudo confirmar el pago del SAC.');
            $pdo->commit();
            return $liquidacionId;
        } catch (\Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            throw $e;
        }
    }

    public function listLiquidaciones(string $periodo = '', int $adminUserId = 0): array
    {
        $sql = '
            SELECT el.*, a.nombre, a.username
            FROM empleado_liquidacion el
            INNER JOIN admin_users a ON a.id = el.admin_user_id
        ';
        $params = [];
        $wheres = [];

        if ($periodo !== '') {
            $wheres[] = 'el.periodo = :periodo';
            $params[':periodo'] = $periodo;
        }
        if ($adminUserId > 0) {
            $wheres[] = 'el.admin_user_id = :uid';
            $params[':uid'] = $adminUserId;
        }

        if ($wheres) {
            $sql .= ' WHERE ' . implode(' AND ', $wheres);
        }
        $sql .= ' ORDER BY el.created_at DESC';

        $st = Db::pdo()->prepare($sql);
        $st->execute($params);
        return $st->fetchAll();
    }

    public function findLiquidacion(int $id): ?array
    {
        $st = Db::pdo()->prepare('
            SELECT el.*, a.nombre, a.username
            FROM empleado_liquidacion el
            INNER JOIN admin_users a ON a.id = el.admin_user_id
            WHERE el.id = :id LIMIT 1
        ');
        $st->execute([':id' => $id]);
        return $st->fetch() ?: null;
    }

    public function adelantosDeLiquidacion(int $liquidacionId): array
    {
        $this->ensureAdelantosTable();
        $st = Db::pdo()->prepare('SELECT gasto_id, fecha, importe_cents FROM empleado_adelantos WHERE liquidacion_id=:id ORDER BY fecha, id');
        $st->execute([':id'=>$liquidacionId]);
        return $this->agregarDescripcionGastos($st->fetchAll());
    }

    public function marcarPagada(int $id, int $userId, string $formaPago, int $bancoCuentaId = 0): void
    {
        if (!in_array($formaPago, ['efectivo', 'transferencia'], true)) {
            throw new \RuntimeException('Seleccioná efectivo o transferencia como forma de pago.');
        }

        $pdo = Db::pdo();
        $pdo->beginTransaction();
        try {
            $st = $pdo->prepare('SELECT estado, detalle FROM empleado_liquidacion WHERE id=:id FOR UPDATE');
            $st->execute([':id' => $id]);
            $liq = $st->fetch();
            if (!$liq || $liq['estado'] !== 'calculada') {
                throw new \RuntimeException('La liquidación no existe o ya fue procesada.');
            }

            $banco = null;
            if ($formaPago === 'transferencia') {
                if ($bancoCuentaId <= 0) {
                    throw new \RuntimeException('Seleccioná la cuenta bancaria desde la que se realizó la transferencia.');
                }
                $st = $pdo->prepare('SELECT id, banco, numero_cuenta, cbu FROM banco_cuentas WHERE id=:id AND activo=1 LIMIT 1');
                $st->execute([':id' => $bancoCuentaId]);
                $banco = $st->fetch();
                if (!$banco) throw new \RuntimeException('La cuenta bancaria seleccionada no está disponible.');
            }

            $detalle = json_decode((string)($liq['detalle'] ?? ''), true);
            if (!is_array($detalle)) $detalle = [];
            $detalle['forma_pago'] = $formaPago;
            $detalle['pagado_por_id'] = $userId;
            if ($formaPago === 'transferencia') {
                $detalle['banco_cuenta_id'] = (int)$banco['id'];
                $detalle['banco_nombre'] = (string)$banco['banco'];
                $detalle['banco_numero_cuenta'] = (string)($banco['numero_cuenta'] ?? '');
                $detalle['banco_cbu'] = (string)($banco['cbu'] ?? '');
            } else {
                unset($detalle['banco_cuenta_id'], $detalle['banco_nombre'], $detalle['banco_numero_cuenta'], $detalle['banco_cbu']);
            }

            $st = $pdo->prepare("UPDATE empleado_liquidacion SET estado='pagada', pagada_at=NOW(), detalle=:detalle WHERE id=:id AND estado='calculada' LIMIT 1");
            $st->execute([':detalle' => json_encode($detalle, JSON_UNESCAPED_UNICODE), ':id' => $id]);
            if ($st->rowCount() !== 1) throw new \RuntimeException('No se pudo actualizar el estado de la liquidación.');
            $pdo->commit();
        } catch (\Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            throw $e;
        }
    }

    public function anularLiquidacion(int $id): void
    {
        // CREATE TABLE can implicitly commit in MySQL; make sure it runs before opening the transaction.
        $this->ensureAdelantosTable();
        $pdo = Db::pdo();
        $pdo->beginTransaction();
        try {
            $st = $pdo->prepare("UPDATE empleado_liquidacion SET estado = 'anulada' WHERE id = :id AND estado = 'calculada' LIMIT 1");
            $st->execute([':id' => $id]);
            if ($st->rowCount() > 0) {
                $pdo->prepare('UPDATE empleado_adelantos SET liquidacion_id=NULL WHERE liquidacion_id=:id')->execute([':id'=>$id]);
            }
            $pdo->commit();
        } catch (\Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            throw $e;
        }
    }

    public function eliminarLiquidacionAnulada(int $id): bool
    {
        $this->ensureAdelantosTable();
        $pdo = Db::pdo();
        $pdo->beginTransaction();
        try {
            $st = $pdo->prepare('SELECT estado FROM empleado_liquidacion WHERE id=:id FOR UPDATE');
            $st->execute([':id'=>$id]);
            if ($st->fetchColumn() !== 'anulada') {
                $pdo->rollBack();
                return false;
            }
            $pdo->prepare('UPDATE empleado_adelantos SET liquidacion_id=NULL WHERE liquidacion_id=:id')->execute([':id'=>$id]);
            $st = $pdo->prepare("DELETE FROM empleado_liquidacion WHERE id=:id AND estado='anulada' LIMIT 1");
            $st->execute([':id'=>$id]);
            $deleted = $st->rowCount() > 0;
            $pdo->commit();
            return $deleted;
        } catch (\Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            throw $e;
        }
    }

    public function facturasVendedorMes(int $vendedorId, string $periodo): array
    {
        $st = Db::pdo()->prepare("
            SELECT f.id, f.codigo, f.tipo_comprobante, f.fecha, f.total_cents, f.cliente_nombre, f.cae
            FROM facturas f
            WHERE f.vendedor_id = :vid
              AND f.estado = 'emitida'
              AND DATE_FORMAT(f.fecha, '%Y-%m') = :periodo
            ORDER BY f.fecha DESC
        ");
        $st->execute([':vid' => $vendedorId, ':periodo' => $periodo]);
        return $st->fetchAll();
    }
}
