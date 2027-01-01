<?php
declare(strict_types=1);

namespace Perfushopping\Web\Repo;

use Perfushopping\Web\Infra\Db;

final class GastoRepo
{
    private function gastosColumns(): array
    {
        static $cols = null;
        if ($cols !== null) return $cols;
        try {
            $rows = Db::pdo()->query('SHOW COLUMNS FROM gastos')->fetchAll();
            $cols = array_column($rows, 'Field');
        } catch (\Throwable $e) { $cols = []; }
        return $cols;
    }
    private function hasGastosColumn(string $col): bool
    {
        return in_array($col, $this->gastosColumns(), true);
    }
    private function descColumn(): string
    {
        foreach (['descripcion','concepto','detalle','observacion','descripcion_gasto','nombre'] as $c) {
            if ($this->hasGastosColumn($c)) return $c;
        }
        return 'descripcion';
    }
    private function importeColumn(): string
    {
        foreach (['importe_cents','monto_cents','importe','monto','total_cents'] as $c) {
            if ($this->hasGastosColumn($c)) return $c;
        }
        return 'importe_cents';
    }
    private function hasIdcta1(): bool { return $this->hasGastosColumn('idcta1'); }
    private function pkColumn(): string
    {
        $cols = $this->gastosColumns();
        try {
            $rows = Db::pdo()->query('SHOW COLUMNS FROM gastos')->fetchAll();
            foreach ($rows as $r) {
                if (($r['Key'] ?? '') === 'PRI') return $r['Field'];
            }
            foreach ($rows as $r) {
                if (str_contains($r['Extra'] ?? '', 'auto_increment')) return $r['Field'];
            }
        } catch (\Throwable $e) {}
        foreach (['id','id_gasto','idgasto','id_gastos'] as $c) {
            if (in_array($c, $cols, true)) return $c;
        }
        return $cols[0] ?? 'id';
    }

    public function findAll(array $f = []): array
    {
        $pk = $this->pkColumn();
        $hasFecha = $this->hasGastosColumn('fecha');
        $hasCreatedBy = $this->hasGastosColumn('created_by');
        $hasIdcta1 = $this->hasGastosColumn('idcta1');
        $hasBanco = $this->hasGastosColumn('banco_cuenta_id');
        $hasCheque = $this->hasGastosColumn('cheque_id');
        $descCol = $this->descColumn();
        $hasDesc = $this->hasGastosColumn($descCol);

        $params = [];
        $where = [];
        $q = trim((string)($f['q'] ?? ''));
        if ($q !== '' && $hasDesc) {
            if ($hasIdcta1) {
                $where[] = "(g.`$descCol` LIKE :q OR c1.nomcta1 LIKE :q)";
            } else {
                $where[] = "g.`$descCol` LIKE :q";
            }
            $params[':q'] = '%' . $q . '%';
        }
        $desde = trim((string)($f['desde'] ?? ''));
        if ($desde !== '' && $hasFecha) { $where[] = 'g.fecha >= :desde'; $params[':desde'] = $desde; }
        $hasta = trim((string)($f['hasta'] ?? ''));
        if ($hasta !== '' && $hasFecha) { $where[] = 'g.fecha <= :hasta'; $params[':hasta'] = $hasta; }

        $selectCuenta = $hasIdcta1 ? 'c1.nomcta1 AS cuenta_nombre, c.nomcta AS cuenta_grupo,' : 'NULL AS cuenta_nombre, NULL AS cuenta_grupo,';
        $joinCuenta = $hasIdcta1 ? ' LEFT JOIN contable1 c1 ON c1.idcta1 = g.idcta1 LEFT JOIN contable c ON c.idcta = c1.idcta' : '';
        $selectBanco = $hasBanco ? 'bc.banco AS banco_nombre,' : 'NULL AS banco_nombre,';
        $joinBanco = $hasBanco ? ' LEFT JOIN banco_cuentas bc ON bc.id = g.banco_cuenta_id' : '';
        $selectCheque = $hasCheque ? 'ch.numero_cheque, ch.banco_emisor, ch.fecha_vencimiento AS cheque_venc, ch.titular AS cheque_titular,' : 'NULL AS numero_cheque, NULL AS banco_emisor, NULL AS cheque_venc, NULL AS cheque_titular,';
        $joinCheque = $hasCheque ? ' LEFT JOIN cheques ch ON ch.id = g.cheque_id' : '';
        $selectCreated = $hasCreatedBy ? 'au.nombre AS created_by_nombre' : 'NULL AS created_by_nombre';
        $joinCreated = $hasCreatedBy ? ' LEFT JOIN admin_users au ON au.id = g.created_by' : '';
        $orderBy = $hasFecha ? "g.fecha DESC, g.`$pk` DESC" : "g.`$pk` DESC";

        $sql = "SELECT g.*, g.`$pk` AS id, (SELECT aa.admin_user_id FROM empleado_adelantos aa WHERE aa.gasto_id=g.`$pk` LIMIT 1) AS empleado_id, $selectCuenta $selectBanco $selectCheque $selectCreated FROM gastos g$joinCuenta$joinBanco$joinCheque$joinCreated";
        if ($where) $sql .= ' WHERE ' . implode(' AND ', $where);
        $sql .= " ORDER BY $orderBy LIMIT 500";
        try {
            $st = Db::pdo()->prepare($sql);
            $st->execute($params);
            $rows = $st->fetchAll();
            foreach ($rows as &$r) { if (!isset($r['id']) && isset($r[$pk])) $r['id'] = $r[$pk]; }
            return $rows;
        } catch (\Throwable $e) {
            error_log('GastoRepo::findAll fallback: '.$e->getMessage());
            try {
                $sql2 = "SELECT * FROM gastos ORDER BY `$pk` DESC LIMIT 500";
                $st2 = Db::pdo()->query($sql2);
                $rows2 = $st2->fetchAll();
                foreach ($rows2 as &$r) { if (!isset($r['id']) && isset($r[$pk])) $r['id'] = $r[$pk]; }
                return $rows2;
            } catch (\Throwable $e2) {
                error_log('GastoRepo::findAll fallback2: '.$e2->getMessage());
                try {
                    $st3 = Db::pdo()->query('SELECT * FROM gastos LIMIT 500');
                    $rows3 = $st3->fetchAll();
                    $pk3 = $this->pkColumn();
                    foreach ($rows3 as &$r) { if (!isset($r['id']) && isset($r[$pk3])) $r['id'] = $r[$pk3]; }
                    return $rows3;
                } catch (\Throwable $e3) {
                    error_log('GastoRepo::findAll fallback3: '.$e3->getMessage());
                    return [];
                }
            }
        }
    }

    public function findById(int $id): ?array
    {
        $pk = $this->pkColumn();
        $hasIdcta1 = $this->hasGastosColumn('idcta1');
        $hasBanco = $this->hasGastosColumn('banco_cuenta_id');
        $hasCheque = $this->hasGastosColumn('cheque_id');
        $hasCreatedBy = $this->hasGastosColumn('created_by');
        $selectCuenta = $hasIdcta1 ? 'c1.nomcta1 AS cuenta_nombre, c.nomcta AS cuenta_grupo,' : 'NULL AS cuenta_nombre, NULL AS cuenta_grupo,';
        $joinCuenta = $hasIdcta1 ? ' LEFT JOIN contable1 c1 ON c1.idcta1=g.idcta1 LEFT JOIN contable c ON c.idcta=c1.idcta' : '';
        $selectBanco = $hasBanco ? 'bc.banco AS banco_nombre,' : 'NULL AS banco_nombre,';
        $joinBanco = $hasBanco ? ' LEFT JOIN banco_cuentas bc ON bc.id=g.banco_cuenta_id' : '';
        $selectCheque = $hasCheque ? 'ch.numero_cheque, ch.banco_emisor, ch.fecha_vencimiento AS cheque_venc, ch.titular AS cheque_titular,' : 'NULL AS numero_cheque, NULL AS banco_emisor, NULL AS cheque_venc, NULL AS cheque_titular,';
        $joinCheque = $hasCheque ? ' LEFT JOIN cheques ch ON ch.id = g.cheque_id' : '';
        $selectCreated = $hasCreatedBy ? 'au.nombre AS created_by_nombre' : 'NULL AS created_by_nombre';
        $joinCreated = $hasCreatedBy ? ' LEFT JOIN admin_users au ON au.id=g.created_by' : '';
        $sql = "SELECT g.*, g.`$pk` AS id, (SELECT aa.admin_user_id FROM empleado_adelantos aa WHERE aa.gasto_id=g.`$pk` LIMIT 1) AS empleado_id, $selectCuenta $selectBanco $selectCheque $selectCreated FROM gastos g$joinCuenta$joinBanco$joinCheque$joinCreated WHERE g.`$pk`=:id LIMIT 1";
        try {
            $st = Db::pdo()->prepare($sql);
            $st->execute([':id'=>$id]);
            return $st->fetch() ?: null;
        } catch (\Throwable $e) {
            error_log('GastoRepo::findById fallback: '.$e->getMessage());
            $st2 = Db::pdo()->prepare("SELECT * FROM gastos WHERE `$pk`=:id LIMIT 1");
            $st2->execute([':id'=>$id]);
            $row = $st2->fetch() ?: null;
            if ($row && !isset($row['id']) && isset($row[$pk])) $row['id'] = $row[$pk];
            return $row;
        }
    }

    public function create(array $data): int
    {
        $descCol = $this->descColumn();
        $importeCol = $this->importeColumn();
        $cols = [];
        $placeholders = [];
        $params = [];
        $map = [
            'fecha' => 'fecha',
            'idcta1' => 'idcta1',
            'desc' => $descCol,
            'importe' => $importeCol,
            'forma_pago' => 'forma_pago',
            'caja_destino' => 'caja_destino',
            'banco_cuenta_id' => 'banco_cuenta_id',
            'cheque_id' => 'cheque_id',
            'sucursal_id' => 'sucursal_id',
            'punto_venta' => 'punto_venta',
            'created_by' => 'created_by',
        ];
        $values = [
            'fecha' => $data['fecha'],
            'idcta1' => $data['idcta1'] ?? null,
            'desc' => trim((string)$data['descripcion']),
            'importe' => (int)($data['importe_cents'] ?? 0),
            'forma_pago' => $data['forma_pago'],
            'caja_destino' => $data['caja_destino'] ?? 'general',
            'banco_cuenta_id' => $data['banco_cuenta_id'] ?: null,
            'cheque_id' => $data['cheque_id'] ?: null,
            'sucursal_id' => $data['sucursal_id'] ?: null,
            'punto_venta' => $data['punto_venta'] ?: null,
            'created_by' => $data['created_by'] ?: null,
        ];
        foreach ($map as $key => $col) {
            if (!$this->hasGastosColumn($col)) continue;
            $cols[] = "`$col`";
            $placeholders[] = ':'.$key;
            $params[':'.$key] = $values[$key];
        }
        if ($this->hasGastosColumn('created_at')) { $cols[] = 'created_at'; $placeholders[] = 'NOW()'; }
        elseif ($this->hasGastosColumn('created')) { $cols[] = 'created'; $placeholders[] = 'NOW()'; }
        if ($this->hasGastosColumn('updated_at')) { $cols[] = 'updated_at'; $placeholders[] = 'NOW()'; }
        elseif ($this->hasGastosColumn('updated')) { $cols[] = 'updated'; $placeholders[] = 'NOW()'; }
        elseif ($this->hasGastosColumn('fecha_alta')) { $cols[] = 'fecha_alta'; $placeholders[] = 'NOW()'; }
        if (!$cols) {
            throw new \RuntimeException('Tabla gastos sin columnas compatibles');
        }
        $sql = 'INSERT INTO gastos ('.implode(', ', $cols).') VALUES ('.implode(', ', $placeholders).')';
        $st = Db::pdo()->prepare($sql);
        $st->execute($params);
        return (int)Db::pdo()->lastInsertId();
    }

    public function cuentas(): array
    {
        $st = Db::pdo()->query('SELECT c.idcta, c.nomcta, c1.idcta1, c1.nomcta1 FROM contable1 c1 INNER JOIN contable c ON c.idcta=c1.idcta ORDER BY c.nomcta ASC, c1.nomcta1 ASC');
        return $st->fetchAll();
    }

    /** First account configured for salary expenses, matching the expense form's rule. */
    public function cuentaSueldo(): ?array
    {
        foreach ($this->cuentas() as $cuenta) {
            if (stripos((string)($cuenta['nomcta1'] ?? ''), 'sueldo') !== false
                || stripos((string)($cuenta['nomcta'] ?? ''), 'sueldo') !== false) {
                return $cuenta;
            }
        }
        return null;
    }

    public function update(int $id, array $data): void
    {
        $pk = $this->pkColumn();
        $set = [];
        $params = [':id' => $id];
        $map = [
            'fecha' => 'fecha',
            'idcta1' => 'idcta1',
            'desc' => $this->descColumn(),
            'importe' => $this->importeColumn(),
            'forma_pago' => 'forma_pago',
            'caja_destino' => 'caja_destino',
            'banco_cuenta_id' => 'banco_cuenta_id',
            'cheque_id' => 'cheque_id',
        ];
        $values = [
            'fecha' => $data['fecha'],
            'idcta1' => $data['idcta1'] ?? null,
            'desc' => trim((string)($data['descripcion'] ?? '')),
            'importe' => (int)($data['importe_cents'] ?? 0),
            'forma_pago' => $data['forma_pago'],
            'caja_destino' => $data['caja_destino'] ?? 'general',
            'banco_cuenta_id' => ($data['banco_cuenta_id'] ?? 0) ?: null,
            'cheque_id' => ($data['cheque_id'] ?? 0) ?: null,
        ];
        foreach ($map as $key => $col) {
            if (!$this->hasGastosColumn($col)) continue;
            $set[] = "`$col` = :$key";
            $params[":$key"] = $values[$key];
        }
        if ($this->hasGastosColumn('updated_at')) $set[] = 'updated_at = NOW()';
        elseif ($this->hasGastosColumn('updated')) $set[] = 'updated = NOW()';
        if (!$set) return;
        Db::pdo()->prepare("UPDATE gastos SET " . implode(', ', $set) . " WHERE `$pk` = :id LIMIT 1")->execute($params);
    }

    public function delete(int $id): void
    {
        Db::pdo()->prepare("DELETE FROM gastos WHERE `{$this->pkColumn()}` = :id LIMIT 1")->execute([':id' => $id]);
    }

    /** Gastos en efectivo con caja_destino = general agrupados por forma de pago. */
    public function totalesCajaGeneralPorForma(?string $desde = null, ?string $hasta = null): array
    {
        if (!$this->hasGastosColumn('caja_destino') || !$this->hasGastosColumn('forma_pago')) {
            return [];
        }
        $imp = $this->importeColumn();
        if (!$this->hasGastosColumn($imp)) {
            return [];
        }
        $hasFecha = $this->hasGastosColumn('fecha');
        $sql = "SELECT forma_pago, COUNT(*) AS cantidad, COALESCE(SUM(`$imp`), 0) AS total
                FROM gastos WHERE caja_destino = 'general' AND forma_pago = 'efectivo'";
        $params = [];
        if ($desde !== null && $desde !== '' && $hasFecha) {
            $sql .= ' AND fecha >= :desde';
            $params[':desde'] = $desde;
        }
        if ($hasta !== null && $hasta !== '' && $hasFecha) {
            $sql .= ' AND fecha <= :hasta';
            $params[':hasta'] = $hasta;
        }
        $sql .= ' GROUP BY forma_pago ORDER BY total DESC';
        try {
            $st = Db::pdo()->prepare($sql);
            $st->execute($params);
            return $st->fetchAll();
        } catch (\Throwable $e) {
            error_log('GastoRepo::totalesCajaGeneralPorForma error: ' . $e->getMessage());
            return [];
        }
    }

    /** Totaliza los gastos del período en centavos. */
    public function totalCentsPeriodo(string $desde, string $hasta): int
    {
        $importe = $this->importeColumn();
        if (!$this->hasGastosColumn($importe) || !$this->hasGastosColumn('fecha')) {
            return 0;
        }
        try {
            $st = Db::pdo()->prepare("SELECT COALESCE(SUM(`{$importe}`), 0) FROM gastos WHERE fecha BETWEEN :desde AND :hasta");
            $st->execute([':desde' => $desde, ':hasta' => $hasta]);
            return (int)$st->fetchColumn();
        } catch (\Throwable $e) {
            error_log('GastoRepo::totalCentsPeriodo error: ' . $e->getMessage());
            return 0;
        }
    }

    /** Totales de gastos del período agrupados por cuenta contable. */
    public function totalCentsPeriodoPorCuenta(string $desde, string $hasta): array
    {
        $importe = $this->importeColumn();
        if (!$this->hasGastosColumn($importe) || !$this->hasGastosColumn('fecha')) {
            return [];
        }
        $hasCuenta = $this->hasIdcta1();
        $cuentaSelect = $hasCuenta
            ? "COALESCE(NULLIF(TRIM(c1.nomcta1), ''), 'Sin cuenta') AS cuenta, COALESCE(NULLIF(TRIM(c.nomcta), ''), 'Sin grupo') AS cuenta_grupo"
            : "'Sin cuenta' AS cuenta, 'Sin grupo' AS cuenta_grupo";
        $cuentaJoin = $hasCuenta
            ? ' LEFT JOIN contable1 c1 ON c1.idcta1 = g.idcta1 LEFT JOIN contable c ON c.idcta = c1.idcta'
            : '';
        $groupBy = $hasCuenta ? ' GROUP BY g.idcta1, c1.nomcta1, c.nomcta' : '';
        try {
            $st = Db::pdo()->prepare("SELECT {$cuentaSelect}, COUNT(*) AS cantidad,
                    COALESCE(SUM(g.`{$importe}`), 0) AS total_cents
                FROM gastos g{$cuentaJoin}
                WHERE g.fecha BETWEEN :desde AND :hasta
                {$groupBy}
                ORDER BY total_cents DESC, cuenta ASC");
            $st->execute([':desde' => $desde, ':hasta' => $hasta]);
            return $st->fetchAll();
        } catch (\Throwable $e) {
            error_log('GastoRepo::totalCentsPeriodoPorCuenta error: ' . $e->getMessage());
            return [];
        }
    }

    public function crearSubcuenta(string $nomcta1, int $idcta): int
    {
        $st = Db::pdo()->prepare('INSERT INTO contable1 (nomcta1, idcta) VALUES (:n, :c)');
        $st->execute([':n' => trim($nomcta1), ':c' => $idcta]);
        return (int)Db::pdo()->lastInsertId();
    }

    public function crearCuenta(string $nomcta): int
    {
        $st = Db::pdo()->prepare('INSERT INTO contable (nomcta) VALUES (:n)');
        $st->execute([':n' => trim($nomcta)]);
        return (int)Db::pdo()->lastInsertId();
    }
}
