<?php
declare(strict_types=1);

namespace Perfushopping\Web\Repo;

use Perfushopping\Web\Infra\Db;
use Perfushopping\Web\Support\Plazo;

final class CompraRepo
{
    private static ?array $facturaColumns = null;

    /** @return array<int, string> */
    private function facturaColumns(): array
    {
        if (self::$facturaColumns !== null) {
            return self::$facturaColumns;
        }
        try {
            $pdo = Db::pdo();
            $definitions = [
                'fecha_recepcion' => 'DATE DEFAULT NULL',
                'flete_cents' => 'INT NOT NULL DEFAULT 0',
                'bultos_recibidos' => 'INT UNSIGNED DEFAULT NULL',
                'bultos_observacion' => 'VARCHAR(500) DEFAULT NULL',
            ];
            $rows = $pdo->query('SHOW COLUMNS FROM factura_compra')->fetchAll();
            $fields = array_column($rows, 'Field');
            foreach ($definitions as $column => $definition) {
                if (in_array($column, $fields, true)) continue;
                try {
                    $pdo->exec('ALTER TABLE factura_compra ADD COLUMN `' . $column . '` ' . $definition);
                } catch (\Throwable $e) {
                    // Una petición concurrente pudo crear la columna primero.
                    error_log('CompraRepo::facturaColumns ' . $column . ': ' . $e->getMessage());
                }
                $rows = $pdo->query('SHOW COLUMNS FROM factura_compra')->fetchAll();
                $fields = array_column($rows, 'Field');
            }
            self::$facturaColumns = $fields;
        } catch (\Throwable $e) {
            error_log('CompraRepo::facturaColumns: ' . $e->getMessage());
            self::$facturaColumns = [];
        }
        return self::$facturaColumns;
    }

    /** Totales mensuales de fletes registrados y pagados al recibir las compras, por proveedor/fecha. */
    public function fletesPagadosPorMes(string $mes): array
    {
        $this->facturaColumns();
        if (!preg_match('/^\d{4}-\d{2}$/', $mes)) {
            throw new \InvalidArgumentException('El mes debe tener formato AAAA-MM.');
        }
        $primerDia = \DateTimeImmutable::createFromFormat('!Y-m-d', $mes . '-01');
        if (!$primerDia || $primerDia->format('Y-m') !== $mes) {
            throw new \InvalidArgumentException('El mes seleccionado no es válido.');
        }
        $desde = $primerDia->format('Y-m-d');
        $hasta = $primerDia->modify('last day of this month')->format('Y-m-d');
        $proveedorKey = "CASE
            WHEN NULLIF(TRIM(cuit_proveedor), '') IS NOT NULL THEN CONCAT('cuit:', TRIM(cuit_proveedor))
            WHEN idprovee IS NOT NULL THEN CONCAT('id:', idprovee)
            ELSE CONCAT('razon:', LOWER(TRIM(COALESCE(razon_proveedor, ''))))
        END";
        $st = Db::pdo()->prepare("
            SELECT fecha_recepcion,
                   {$proveedorKey} AS proveedor_key,
                   COALESCE(NULLIF(MAX(NULLIF(TRIM(razon_proveedor), '')), ''),
                       MAX(NULLIF(TRIM(cuit_proveedor), '')), 'Proveedor sin identificar') AS proveedor,
                   MAX(NULLIF(TRIM(cuit_proveedor), '')) AS cuit_proveedor,
                   COALESCE(SUM(imp_neto_gravado), 0) AS neto_gravado,
                   COALESCE(SUM(COALESCE(bultos_recibidos, 0)), 0) AS bultos_recibidos,
                   COALESCE(SUM(CASE WHEN flete_cents > 0 THEN flete_cents ELSE 0 END), 0) AS flete_pagado_cents,
                   GROUP_CONCAT(DISTINCT NULLIF(TRIM(bultos_observacion), '') SEPARATOR ' · ') AS bultos_observacion,
                   COUNT(*) AS comprobantes,
                   SUM(CASE WHEN flete_cents > 0 THEN 1 ELSE 0 END) AS fletes_pagados,
                   GROUP_CONCAT(CASE WHEN flete_cents > 0 THEN id END ORDER BY id ASC SEPARATOR ',') AS compra_ids
            FROM factura_compra
            WHERE fecha_recepcion BETWEEN :desde AND :hasta
              AND COALESCE(estado, '') <> 'anulada'
            GROUP BY fecha_recepcion, {$proveedorKey}
            HAVING SUM(CASE WHEN flete_cents > 0 THEN 1 ELSE 0 END) > 0
            ORDER BY fecha_recepcion DESC, proveedor ASC
        ");
        $st->execute([':desde' => $desde, ':hasta' => $hasta]);
        return $st->fetchAll();
    }

    public function asegurarCamposFleteRecepcion(): void
    {
        $this->facturaColumns();
    }

    private static ?array $itemsColumns = null;

    /** @return array<int, string> */
    private function itemsColumns(): array
    {
        if (self::$itemsColumns !== null) {
            return self::$itemsColumns;
        }
        try {
            $rows = Db::pdo()->query('SHOW COLUMNS FROM factura_compra_items')->fetchAll();
            self::$itemsColumns = array_column($rows, 'Field');
        } catch (\Throwable $e) {
            self::$itemsColumns = [];
        }
        return self::$itemsColumns;
    }

    /** Agrega snapshots de precios para poder revertir compras aplicadas. */
    private function ensurePriceSnapshotColumns(): bool
    {
        $definitions = [
            'prev_precomp' => 'ADD COLUMN prev_precomp DECIMAL(14,2) NULL DEFAULT NULL',
            'prev_precio' => 'ADD COLUMN prev_precio DECIMAL(14,2) NULL DEFAULT NULL',
            'prev_precio1' => 'ADD COLUMN prev_precio1 DECIMAL(14,2) NULL DEFAULT NULL',
            'prev_fecompra' => 'ADD COLUMN prev_fecompra DATE NULL DEFAULT NULL',
            'applied_precomp' => 'ADD COLUMN applied_precomp DECIMAL(14,2) NULL DEFAULT NULL',
            'applied_precio' => 'ADD COLUMN applied_precio DECIMAL(14,2) NULL DEFAULT NULL',
            'applied_precio1' => 'ADD COLUMN applied_precio1 DECIMAL(14,2) NULL DEFAULT NULL',
            'applied_fecompra' => 'ADD COLUMN applied_fecompra DATE NULL DEFAULT NULL',
        ];
        $columns = $this->itemsColumns();
        foreach ($definitions as $column => $ddl) {
            if (in_array($column, $columns, true)) continue;
            try {
                Db::pdo()->exec("ALTER TABLE factura_compra_items {$ddl}");
            } catch (\Throwable $e) {
                // Si la columna ya existe por una petición concurrente, refrescar y continuar.
            }
            self::$itemsColumns = null;
            $columns = $this->itemsColumns();
        }
        return count(array_intersect(array_keys($definitions), $columns)) === count($definitions);
    }

    /** @param array{q?:string, estado?:string, desde?:string, hasta?:string} $f
     *  @return array<int, array<string,mixed>>
     */
    public function findAll(array $f = []): array
    {
        $params = [];
        $where = [];

        $q = trim((string)($f['q'] ?? ''));
        if ($q !== '') {
            $where[] = '(fc.razon_proveedor LIKE :q OR fc.cuit_proveedor LIKE :q OR fc.tipo LIKE :q OR CONCAT(fc.punto_venta, "-", fc.numero_desde) LIKE :q)';
            $params[':q'] = '%' . $q . '%';
        }
        $estado = trim((string)($f['estado'] ?? ''));
        if ($estado !== '') {
            $where[] = 'fc.estado = :e';
            $params[':e'] = $estado;
        }
        $desde = trim((string)($f['desde'] ?? ''));
        if ($desde !== '') {
            $where[] = 'fc.fecha >= :desde';
            $params[':desde'] = $desde;
        }
        $hasta = trim((string)($f['hasta'] ?? ''));
        if ($hasta !== '') {
            $where[] = 'fc.fecha <= :hasta';
            $params[':hasta'] = $hasta;
        }

        $sql = '
            SELECT fc.*,
                   pv.razon AS proveedor_razon,
                   c1.nomcta1 AS cuenta_nombre,
                   c.nomcta AS cuenta_grupo,
                   (SELECT COUNT(*) FROM factura_compra_items i WHERE i.factura_compra_id = fc.id) AS items_count,
                   au.nombre AS created_by_nombre
            FROM factura_compra fc
            LEFT JOIN proveedo pv ON pv.idprovee = fc.idprovee
            LEFT JOIN contable1 c1 ON c1.idcta1 = fc.idcta1
            LEFT JOIN contable c ON c.idcta = c1.idcta
            LEFT JOIN admin_users au ON au.id = fc.created_by
        ';
        if ($where) {
            $sql .= ' WHERE ' . implode(' AND ', $where);
        }
        $sql .= ' ORDER BY fc.fecha DESC, fc.id DESC LIMIT 500';

        $st = Db::pdo()->prepare($sql);
        $st->execute($params);
        return $st->fetchAll();
    }

    /** @return array<string,mixed>|null */
    public function findById(int $id): ?array
    {
        $this->facturaColumns();
        $st = Db::pdo()->prepare('
            SELECT fc.*,
                   pv.razon AS proveedor_razon,
                   c1.nomcta1 AS cuenta_nombre,
                   c.nomcta AS cuenta_grupo,
                   d.nomdepo AS deposito_nombre,
                   au.nombre AS created_by_nombre
            FROM factura_compra fc
            LEFT JOIN proveedo pv ON pv.idprovee = fc.idprovee
            LEFT JOIN contable1 c1 ON c1.idcta1 = fc.idcta1
            LEFT JOIN contable c ON c.idcta = c1.idcta
            LEFT JOIN deposito d ON d.iddepo = fc.iddepo
            LEFT JOIN admin_users au ON au.id = fc.created_by
            WHERE fc.id = :id LIMIT 1
        ');
        $st->execute([':id' => $id]);
        return $st->fetch() ?: null;
    }

    /** @return array<int, array<string,mixed>> */
    public function items(int $facturaCompraId): array
    {
        $st = Db::pdo()->prepare('
            SELECT i.*, p.codprodu, g.nomgusto
            FROM factura_compra_items i
            LEFT JOIN producto p ON p.idprodu = i.idprodu
            LEFT JOIN gustos g ON g.idcodgusto = i.idcodgusto
            WHERE i.factura_compra_id = :id
            ORDER BY i.id ASC
        ');
        $st->execute([':id' => $facturaCompraId]);
        return $st->fetchAll();
    }

    public function existsComprobante(string $cuit, string $tipo, string $puntoVenta, string $numero): bool
    {
        return $this->findComprobanteId($cuit, $tipo, $puntoVenta, $numero) !== null;
    }

    public function findComprobanteId(string $cuit, string $tipo, string $puntoVenta, string $numero, int $excludeId = 0): ?int
    {
        $sql = '
            SELECT id FROM factura_compra
            WHERE cuit_proveedor = :c AND tipo = :t AND punto_venta = :pv AND numero_desde = :n';
        $params = [
            ':c' => $cuit,
            ':t' => $tipo,
            ':pv' => $puntoVenta,
            ':n' => $numero,
        ];
        if ($excludeId > 0) {
            $sql .= ' AND id <> :exclude_id';
            $params[':exclude_id'] = $excludeId;
        }
        $sql .= ' ORDER BY id ASC LIMIT 1';
        $st = Db::pdo()->prepare($sql);
        $st->execute($params);
        $id = $st->fetchColumn();
        return $id !== false ? (int)$id : null;
    }

    /** @param array<string,mixed> $d */
    public function insert(array $d): int
    {
        $cols = $this->facturaColumns();
        $extraCols = [];
        $extraVals = [];
        if (in_array('ret_ing_brutos', $cols, true)) {
            $extraCols[] = 'ret_ing_brutos';
            $extraVals[] = ':ret_ib';
        }
        if (in_array('ret_iva', $cols, true)) {
            $extraCols[] = 'ret_iva';
            $extraVals[] = ':ret_iva';
        }
        if (in_array('plazo_cuotas', $cols, true)) {
            $extraCols[] = 'plazo_cuotas';
            $extraVals[] = ':plazo_cuotas';
        }
        if (in_array('plazo_dias', $cols, true)) {
            $extraCols[] = 'plazo_dias';
            $extraVals[] = ':plazo_dias';
        }
        if (in_array('fecha_recepcion', $cols, true)) {
            $extraCols[] = 'fecha_recepcion';
            $extraVals[] = ':frecep';
        }
        if (in_array('flete_cents', $cols, true)) {
            $extraCols[] = 'flete_cents';
            $extraVals[] = ':flete_cents';
        }
        if (in_array('flete_pct', $cols, true)) {
            $extraCols[] = 'flete_pct';
            $extraVals[] = ':flete_pct';
        }
        if (in_array('flete_transporte_id', $cols, true)) {
            $extraCols[] = 'flete_transporte_id';
            $extraVals[] = ':flete_tid';
        }
        if (in_array('flete_transporte', $cols, true)) {
            $extraCols[] = 'flete_transporte';
            $extraVals[] = ':flete_tnom';
        }
        if (in_array('bultos_recibidos', $cols, true)) {
            $extraCols[] = 'bultos_recibidos';
            $extraVals[] = ':bultos_recibidos';
        }
        if (in_array('bultos_observacion', $cols, true)) {
            $extraCols[] = 'bultos_observacion';
            $extraVals[] = ':bultos_observacion';
        }
        $extraColsSql = $extraCols ? ', ' . implode(', ', $extraCols) : '';
        $extraValsSql = $extraVals ? ', ' . implode(', ', $extraVals) : '';
        $st = Db::pdo()->prepare('
            INSERT INTO factura_compra
              (origen, estado, fecha, tipo, punto_venta, numero_desde, numero_hasta, cod_autorizacion,
               cuit_proveedor, razon_proveedor, idprovee, moneda, tipo_cambio, imp_neto_gravado,
               imp_no_gravado, imp_exento, otros_tributos, imp_iva' . $extraColsSql . ', imp_total, idcta1, iddepo,
               observaciones, created_by)
            VALUES
              (:origen, :estado, :fecha, :tipo, :pv, :nd, :nh, :cae,
               :cuit, :razon, :idprov, :moneda, :tc, :ing, :inng, :iex, :ot, :iva' . $extraValsSql . ', :total, :idcta1, :depo,
               :obs, :cb)
        ');
        $p = $this->params($d);
        foreach (['ret_ing_brutos' => ':ret_ib', 'ret_iva' => ':ret_iva', 'plazo_cuotas' => ':plazo_cuotas', 'plazo_dias' => ':plazo_dias', 'fecha_recepcion' => ':frecep', 'flete_cents' => ':flete_cents', 'flete_pct' => ':flete_pct', 'flete_transporte_id' => ':flete_tid', 'flete_transporte' => ':flete_tnom', 'bultos_recibidos' => ':bultos_recibidos', 'bultos_observacion' => ':bultos_observacion'] as $col => $ph) {
            if (!in_array($col, $cols, true)) {
                unset($p[$ph]);
            }
        }
        $st->execute($p);
        return (int)Db::pdo()->lastInsertId();
    }

    /** @param array<string,mixed> $d */
    public function update(int $id, array $d): void
    {
        $cols = $this->facturaColumns();
        $extraSet = '';
        if (in_array('ret_ing_brutos', $cols, true)) {
            $extraSet .= ', ret_ing_brutos = :ret_ib';
        }
        if (in_array('ret_iva', $cols, true)) {
            $extraSet .= ', ret_iva = :ret_iva';
        }
        if (in_array('plazo_cuotas', $cols, true)) {
            $extraSet .= ', plazo_cuotas = :plazo_cuotas';
        }
        if (in_array('plazo_dias', $cols, true)) {
            $extraSet .= ', plazo_dias = :plazo_dias';
        }
        if (in_array('fecha_recepcion', $cols, true)) {
            $extraSet .= ', fecha_recepcion = :frecep';
        }
        if (in_array('flete_cents', $cols, true)) {
            $extraSet .= ', flete_cents = :flete_cents';
        }
        if (in_array('flete_pct', $cols, true)) {
            $extraSet .= ', flete_pct = :flete_pct';
        }
        if (in_array('flete_transporte_id', $cols, true)) {
            $extraSet .= ', flete_transporte_id = :flete_tid';
        }
        if (in_array('flete_transporte', $cols, true)) {
            $extraSet .= ', flete_transporte = :flete_tnom';
        }
        if (in_array('bultos_recibidos', $cols, true)) {
            $extraSet .= ', bultos_recibidos = :bultos_recibidos';
        }
        if (in_array('bultos_observacion', $cols, true)) {
            $extraSet .= ', bultos_observacion = :bultos_observacion';
        }
        $st = Db::pdo()->prepare('
            UPDATE factura_compra SET
              estado = :estado, fecha = :fecha, tipo = :tipo, punto_venta = :pv,
              numero_desde = :nd, numero_hasta = :nh, cod_autorizacion = :cae,
              cuit_proveedor = :cuit, razon_proveedor = :razon, idprovee = :idprov,
              moneda = :moneda, tipo_cambio = :tc, imp_neto_gravado = :ing,
              imp_no_gravado = :inng, imp_exento = :iex, otros_tributos = :ot,
              imp_iva = :iva' . $extraSet . ', imp_total = :total, idcta1 = :idcta1, iddepo = :depo,
              observaciones = :obs
            WHERE id = :id LIMIT 1
        ');
        $p = $this->params($d);
        // El UPDATE no toca origen ni created_by: deben salir del binding.
        unset($p[':origen'], $p[':cb']);
        foreach (['ret_ing_brutos' => ':ret_ib', 'ret_iva' => ':ret_iva', 'plazo_cuotas' => ':plazo_cuotas', 'plazo_dias' => ':plazo_dias', 'fecha_recepcion' => ':frecep', 'flete_cents' => ':flete_cents', 'flete_pct' => ':flete_pct', 'flete_transporte_id' => ':flete_tid', 'flete_transporte' => ':flete_tnom', 'bultos_recibidos' => ':bultos_recibidos', 'bultos_observacion' => ':bultos_observacion'] as $col => $ph) {
            if (!in_array($col, $cols, true)) {
                unset($p[$ph]);
            }
        }
        $p[':id'] = $id;
        $st->execute($p);
    }

    /** @return array<int> productos cuyo precio histórico anterior no pudo reconstruirse. */
    public function delete(int $id): array
    {
        $precioNoReconstruido = [];
        $compra = $this->findById($id);
        if ($compra && (string)($compra['estado'] ?? '') === 'completa') {
            $items = $this->itemsActuales($id);
            if ($items) {
                $precioNoReconstruido = $this->revertirCompraAplicada($compra, $items);
            }
        }
        (new StockRepo())->desenlazarCompra($id);
        Db::pdo()->prepare('DELETE FROM factura_compra WHERE id = :id LIMIT 1')->execute([':id' => $id]);
        return $precioNoReconstruido;
    }

    /** @return array<string,mixed> */
    private function params(array $d): array
    {
        return [
            ':origen' => (string)($d['origen'] ?? 'manual'),
            ':estado' => (string)($d['estado'] ?? 'pendiente'),
            ':fecha' => ($d['fecha'] ?? '') !== '' ? (string)$d['fecha'] : null,
            ':frecep' => (($d['fecha_recepcion'] ?? '') !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)$d['fecha_recepcion'])) ? (string)$d['fecha_recepcion'] : null,
            ':flete_cents' => max(0, (int)($d['flete_cents'] ?? 0)),
            ':flete_pct' => isset($d['flete_pct']) && $d['flete_pct'] !== '' && $d['flete_pct'] !== null ? round((float)$d['flete_pct'], 2) : null,
            ':flete_tid' => ((int)($d['flete_transporte_id'] ?? 0)) > 0 ? (int)$d['flete_transporte_id'] : null,
            ':flete_tnom' => trim((string)($d['flete_transporte'] ?? '')) !== '' ? trim((string)$d['flete_transporte']) : null,
            ':bultos_recibidos' => ($d['bultos_recibidos'] ?? null) !== null && $d['bultos_recibidos'] !== '' ? max(0, (int)$d['bultos_recibidos']) : null,
            ':bultos_observacion' => trim((string)($d['bultos_observacion'] ?? '')) !== '' ? mb_substr(trim((string)$d['bultos_observacion']), 0, 500) : null,
            ':tipo' => (string)($d['tipo'] ?? ''),
            ':pv' => (string)($d['punto_venta'] ?? ''),
            ':nd' => (string)($d['numero_desde'] ?? ''),
            ':nh' => (string)($d['numero_hasta'] ?? ''),
            ':cae' => (string)($d['cod_autorizacion'] ?? '') !== '' ? (string)$d['cod_autorizacion'] : null,
            ':cuit' => (string)($d['cuit_proveedor'] ?? ''),
            ':razon' => (string)($d['razon_proveedor'] ?? ''),
            ':idprov' => ((int)($d['idprovee'] ?? 0)) > 0 ? (int)$d['idprovee'] : null,
            ':moneda' => (string)($d['moneda'] ?? 'PES'),
            ':tc' => (float)($d['tipo_cambio'] ?? 1) > 0 ? (float)$d['tipo_cambio'] : 1,
            ':ing' => (float)($d['imp_neto_gravado'] ?? 0),
            ':inng' => (float)($d['imp_no_gravado'] ?? 0),
            ':iex' => (float)($d['imp_exento'] ?? 0),
            ':ot' => (float)($d['otros_tributos'] ?? 0),
            ':iva' => (float)($d['imp_iva'] ?? 0),
            ':ret_ib' => (float)($d['ret_ing_brutos'] ?? 0),
            ':ret_iva' => (float)($d['ret_iva'] ?? 0),
            ':plazo_cuotas' => max(1, (int)($d['plazo_cuotas'] ?? 1)),
            ':plazo_dias' => (string)($d['plazo_dias'] ?? ''),
            ':total' => (float)($d['imp_total'] ?? 0),
            ':idcta1' => ((int)($d['idcta1'] ?? 0)) > 0 ? (int)$d['idcta1'] : null,
            ':depo' => ((int)($d['iddepo'] ?? 0)) > 0 ? (int)$d['iddepo'] : null,
            ':obs' => (string)($d['observaciones'] ?? ''),
            ':cb' => ((int)($d['created_by'] ?? 0)) > 0 ? (int)$d['created_by'] : null,
        ];
    }

    // ── Cuentas contables ──

    /** @return array<int, array<string,mixed>> */
    public function cuentas(): array
    {
        $st = Db::pdo()->query('
            SELECT c.idcta, c.nomcta, c1.idcta1, c1.nomcta1
            FROM contable1 c1
            INNER JOIN contable c ON c.idcta = c1.idcta
            ORDER BY c.nomcta ASC, c1.nomcta1 ASC
        ');
        return $st->fetchAll();
    }

    /** @return array<int, array<string,mixed>> */
    public function cuentasGrupo(): array
    {
        $st = Db::pdo()->query('SELECT idcta, nomcta FROM contable ORDER BY nomcta ASC');
        return $st->fetchAll();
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

    public function actualizarCuenta(int $idcta, string $nomcta): void
    {
        $st = Db::pdo()->prepare('UPDATE contable SET nomcta = :n WHERE idcta = :i LIMIT 1');
        $st->execute([':n' => trim($nomcta), ':i' => $idcta]);
    }

    public function actualizarSubcuenta(int $idcta1, string $nomcta1, int $idcta): void
    {
        $st = Db::pdo()->prepare('UPDATE contable1 SET nomcta1 = :n, idcta = :c WHERE idcta1 = :i LIMIT 1');
        $st->execute([':n' => trim($nomcta1), ':c' => $idcta, ':i' => $idcta1]);
    }

    /** Cantidad de comprobantes/gastos que usan una subcuenta (para no borrarla si está en uso). */
    public function usoSubcuenta(int $idcta1): int
    {
        $total = 0;
        foreach (['factura_compra', 'gastos'] as $tabla) {
            try {
                $st = Db::pdo()->prepare("SELECT COUNT(*) FROM {$tabla} WHERE idcta1 = :i");
                $st->execute([':i' => $idcta1]);
                $total += (int)$st->fetchColumn();
            } catch (\Throwable $e) {
                continue;
            }
        }
        return $total;
    }

    public function eliminarSubcuenta(int $idcta1): bool
    {
        if ($this->usoSubcuenta($idcta1) > 0) {
            return false;
        }
        Db::pdo()->prepare('DELETE FROM contable1 WHERE idcta1 = :i LIMIT 1')->execute([':i' => $idcta1]);
        return true;
    }

    public function eliminarCuenta(int $idcta): bool
    {
        $st = Db::pdo()->prepare('SELECT COUNT(*) FROM contable1 WHERE idcta = :i');
        $st->execute([':i' => $idcta]);
        if ((int)$st->fetchColumn() > 0) {
            return false;
        }
        Db::pdo()->prepare('DELETE FROM contable WHERE idcta = :i LIMIT 1')->execute([':i' => $idcta]);
        return true;
    }

    // ── Proveedores ──

    /** Busca transportes en la tabla legacy `transporte` (puede no existir: devuelve []). */
    public function searchTransportes(string $q, int $limit = 10): array
    {
        $limit = max(1, min(20, $limit));
        $q = trim($q);
        if ($q === '') {
            return [];
        }
        try {
            $st = Db::pdo()->prepare('
                SELECT idtranspor, nomtranspor FROM transporte
                WHERE nomtranspor LIKE :like
                ORDER BY nomtranspor ASC LIMIT ' . $limit
            );
            $st->execute([':like' => '%' . $q . '%']);
            return $st->fetchAll();
        } catch (\Throwable $e) {
            return [];
        }
    }

    public function proveedorByCuit(string $cuit): ?array
    {
        $cuit = preg_replace('/\D/', '', (string)$cuit);
        if ($cuit === '' || $cuit === '0') {
            return null;
        }
        $st = Db::pdo()->prepare('SELECT * FROM proveedo WHERE cuit = :c LIMIT 1');
        $st->execute([':c' => $cuit]);
        return $st->fetch() ?: null;
    }

    /** Crea un proveedor si no existe por CUIT. Devuelve idprovee. */
    public function proveedorEnsure(string $cuit, string $razon): ?int
    {
        $cuit = preg_replace('/\D/', '', (string)$cuit);
        if ($cuit === '' || $cuit === '0') {
            return null;
        }
        $existing = $this->proveedorByCuit($cuit);
        if ($existing) {
            if (trim((string)$existing['razon']) === '' && trim($razon) !== '' && !self::esCondicionIva($razon)) {
                Db::pdo()->prepare('UPDATE proveedo SET razon = :r WHERE idprovee = :i LIMIT 1')
                    ->execute([':r' => $razon, ':i' => (int)$existing['idprovee']]);
            }
            return (int)$existing['idprovee'];
        }

        $st = Db::pdo()->query('SELECT COALESCE(MAX(idprovee), 0) + 1 AS next FROM proveedo');
        $next = (int)$st->fetchColumn();
        $codprove = str_pad((string)$next, 5, '0', STR_PAD_LEFT);

        $ins = Db::pdo()->prepare('
            INSERT INTO proveedo (codprove, razon, cuit, activo, fealta)
            VALUES (:cp, :r, :c, 1, CURDATE())
        ');
        $ins->execute([':cp' => $codprove, ':r' => ($razon !== '' && !self::esCondicionIva($razon)) ? $razon : ('Proveedor ' . $cuit), ':c' => $cuit]);
        return (int)Db::pdo()->lastInsertId();
    }

    /** true si el texto es exactamente una condición IVA (no una razón social). */
    public static function esCondicionIva(string $txt): bool
    {
        $t = mb_strtolower(trim($txt));
        if ($t === '') {
            return false;
        }
        return in_array($t, [
            'responsable inscripto', 'responsable inscripta', 'monotributista', 'monotributo',
            'exento', 'exenta', 'consumidor final', 'no categorizado', 'no alcanzado',
            'sujeto exento', 'no responsable', 'iva responsable inscripto', 'iva exento',
            'monotributista social', 'pequeño contribuyente',
        ], true);
    }

    public static function esNotaCredito(string $tipo): bool
    {
        $tipo = mb_strtolower(trim($tipo));
        $ascii = function_exists('iconv') ? @iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $tipo) : false;
        if (is_string($ascii) && $ascii !== '') $tipo = strtolower(str_replace(["'", '`'], '', $ascii));
        return str_contains($tipo, 'nota de credito')
            || str_contains($tipo, 'nota credito')
            || (bool)preg_match('/(?:^|\s)nc(?:$|[\s\/-]|[a-z]$)/i', $tipo);
    }

    /**
     * Razón social efectiva para persistir en la factura: la cargada, o la del
     * proveedor por idprovee / CUIT cuando vino vacía (importación ARCA, QR).
     */
    public function resolverRazon(?int $idprovee, string $cuit, string $razon): string
    {
        $razon = trim($razon);
        if ($razon !== '') {
            return $razon;
        }

        if (($idprovee ?: 0) > 0) {
            $st = Db::pdo()->prepare('SELECT razon FROM proveedo WHERE idprovee = :i LIMIT 1');
            $st->execute([':i' => $idprovee]);
            $r = trim((string)($st->fetchColumn() ?: ''));
            if ($r !== '') {
                return $r;
            }
        }

        $cuit = (string)preg_replace('/\D/', '', $cuit);
        if ($cuit !== '' && $cuit !== '0') {
            $st = Db::pdo()->prepare('SELECT razon FROM proveedo WHERE cuit = :c LIMIT 1');
            $st->execute([':c' => $cuit]);
            $r = trim((string)($st->fetchColumn() ?: ''));
            if ($r !== '') {
                return $r;
            }
        }

        return '';
    }

    /**
     * Cronograma de vencimientos del plazo de pago.
     * @return array<int, array{cuota:int, dias:int, fecha:?string, monto:float}>
     */
    public function cronogramaPlazo(array $compra): array
    {
        return Plazo::cronograma($compra);
    }

    // ── Depósitos ──

    /** @return array<int, array<string,mixed>> */
    public function depositosVenta(): array
    {
        $st = Db::pdo()->query('SELECT iddepo, nomdepo FROM deposito WHERE marca = 2 ORDER BY nomdepo ASC');
        return $st->fetchAll();
    }

    public function depositoPrincipal(): int
    {
        $st = Db::pdo()->query('SELECT iddepo FROM deposito WHERE marca = 2 ORDER BY iddepo ASC LIMIT 1');
        $v = $st->fetchColumn();
        return $v !== false ? (int)$v : 0;
    }

    // ── Aplicar ítems: stock + precios ──

    /**
     * @param array<int, array{idprodu:int, idcodgusto:?int, product_name:string, qty:float, unit_cost:float, bonif_pct:float}> $items
     */
    public function aplicarItems(int $facturaCompraId, array $items, int $iddepo, string $fecha, ?string $notas): void
    {
        $hasPriceSnapshot = $this->ensurePriceSnapshotColumns();
        $pdo = Db::pdo();
        $pdo->beginTransaction();
        try {
            // Limpiar ítems previos (re-carga)
            $pdo->prepare('DELETE FROM factura_compra_items WHERE factura_compra_id = :id')->execute([':id' => $facturaCompraId]);

            $hasBonif = in_array('bonif_pct', $this->itemsColumns(), true);
            $itemColumns = ['factura_compra_id', 'idprodu', 'idcodgusto', 'product_name', 'qty', 'unit_cost', 'line_total'];
            $itemValues = [':fc', ':prod', ':gusto', ':name', ':qty', ':cost', ':line'];
            if ($hasBonif) {
                $itemColumns[] = 'bonif_pct';
                $itemValues[] = ':bonif';
            }
            if ($hasPriceSnapshot) {
                foreach (['prev_precomp','prev_precio','prev_precio1','prev_fecompra'] as $column) {
                    $itemColumns[] = $column;
                    $itemValues[] = ':' . $column;
                }
            }
            $stItem = $pdo->prepare('
                INSERT INTO factura_compra_items (' . implode(', ', $itemColumns) . ')
                VALUES (' . implode(', ', $itemValues) . ')
            ');

            $cabIds = [];
            $priceBeforeByProduct = [];
            foreach ($items as $it) {
                $idprodu = (int)($it['idprodu'] ?? 0);
                if ($idprodu <= 0) {
                    continue;
                }
                $idcodgusto = ((int)($it['idcodgusto'] ?? 0)) > 0 ? (int)$it['idcodgusto'] : null;
                $qty = (float)($it['qty'] ?? 1);
                if ($qty <= 0) {
                    continue;
                }
                $unitCost = (float)($it['unit_cost'] ?? 0);
                $bonif = min(100.0, max(0.0, (float)($it['bonif_pct'] ?? 0)));
                $netCost = round($unitCost * (1 - $bonif / 100), 2);
                $name = (string)($it['product_name'] ?? '');

                // Stock + precios por producto
                $prod = $this->productoCosto($idprodu);
                if ($prod) {
                    if (!isset($priceBeforeByProduct[$idprodu])) {
                        $priceBeforeByProduct[$idprodu] = $prod;
                    }
                    if ($idcodgusto === null) {
                        $idcodgusto = $this->resolveVariant($idprodu);
                    }
                    if ($netCost > 0) {
                        $precomp = $netCost;
                        $ganan1 = (float)($prod['ganan1'] ?? 0);
                        $ganan2 = (float)($prod['ganan2'] ?? 0);
                        $precio = round($precomp * (1 + $ganan1 / 100), 2);
                        $precio1 = round($precomp * (1 + $ganan2 / 100), 2);
                        $pdo->prepare('
                            UPDATE producto
                            SET precomp = :pc, precio = :p, precio1 = :p1, fecompra = :f
                            WHERE idprodu = :id LIMIT 1
                        ')->execute([
                            ':pc' => $precomp, ':p' => $precio, ':p1' => $precio1,
                            ':f' => $fecha !== '' ? $fecha : null, ':id' => $idprodu,
                        ]);
                    }
                    // Movimiento de stock (compra)
                    $pdo->prepare('
                        INSERT INTO stockcab (iddepoh, iddepod, fecha, notas, tipo_movimiento)
                        VALUES (:depoh, NULL, :fecha, :notas, \'compra\')
                    ')->execute([':depoh' => $iddepo, ':fecha' => $fecha, ':notas' => $notas]);
                    $cabId = (int)$pdo->lastInsertId();
                    $cabIds[] = $cabId;

                    $pdo->prepare('
                        INSERT INTO stockdet (idstockcab, idprodu, idcodgusto, canti)
                        VALUES (:cab, :prod, :gusto, :cant)
                    ')->execute([':cab' => $cabId, ':prod' => $idprodu, ':gusto' => $idcodgusto, ':cant' => $qty]);

                    $this->addStockDeposito($pdo, $idprodu, $idcodgusto, $iddepo, $qty);
                    $this->recalcularProducto($pdo, $idprodu, $idcodgusto);
                }

                $itemParams = [
                    ':fc' => $facturaCompraId,
                    ':prod' => $idprodu,
                    ':gusto' => $idcodgusto,
                    ':name' => $name,
                    ':qty' => $qty,
                    ':cost' => $unitCost,
                    ':line' => round($qty * $netCost, 2),
                ];
                if ($hasBonif) {
                    $itemParams[':bonif'] = $bonif;
                }
                if ($hasPriceSnapshot) {
                    $previous = $priceBeforeByProduct[$idprodu] ?? [];
                    $itemParams[':prev_precomp'] = $previous['precomp'] ?? null;
                    $itemParams[':prev_precio'] = $previous['precio'] ?? null;
                    $itemParams[':prev_precio1'] = $previous['precio1'] ?? null;
                    $itemParams[':prev_fecompra'] = $previous['fecompra'] ?? null;
                }
                $stItem->execute($itemParams);
            }

            if ($hasPriceSnapshot) {
                $getPrice = $pdo->prepare('SELECT precomp, precio, precio1, fecompra FROM producto WHERE idprodu = :id LIMIT 1');
                $setApplied = $pdo->prepare('UPDATE factura_compra_items SET applied_precomp = :precomp, applied_precio = :precio, applied_precio1 = :precio1, applied_fecompra = :fecompra WHERE factura_compra_id = :fc AND idprodu = :id');
                foreach (array_keys($priceBeforeByProduct) as $idprodu) {
                    $getPrice->execute([':id' => $idprodu]);
                    $now = $getPrice->fetch();
                    if (!$now) continue;
                    $setApplied->execute([
                        ':precomp' => $now['precomp'],
                        ':precio' => $now['precio'],
                        ':precio1' => $now['precio1'],
                        ':fecompra' => $now['fecompra'],
                        ':fc' => $facturaCompraId,
                        ':id' => $idprodu,
                    ]);
                }
            }

            $pdo->commit();
        } catch (\Throwable $e) {
            $pdo->rollBack();
            throw $e;
        }

        // Un solo grupo por factura de compra (fuera de la transacción: el ensure hace DDL)
        if (!empty($cabIds)) {
            try {
                $stockRepo = new StockRepo();
                $stockRepo->asegurarGrupo($cabIds);
                $stockRepo->enlazarCompra($cabIds, $facturaCompraId);
            } catch (\Throwable $e) {
                error_log('CompraRepo::aplicarItems asegurarGrupo: ' . $e->getMessage());
            }
        }
    }

    /** @return array<string,mixed>|null */
    private function productoCosto(int $idprodu): ?array
    {
        $st = Db::pdo()->prepare('SELECT idprodu, precomp, precio, precio1, ganan1, ganan2, fecompra FROM producto WHERE idprodu = :id LIMIT 1');
        $st->execute([':id' => $idprodu]);
        return $st->fetch() ?: null;
    }

    public function resolveVariant(int $idprodu): ?int
    {
        $st = Db::pdo()->prepare('SELECT idcodgusto AS g FROM gustos WHERE idprodu = :id ORDER BY discont ASC, idcodgusto ASC LIMIT 1');
        $st->execute([':id' => $idprodu]);
        $v = $st->fetchColumn();
        return $v !== false && $v !== null ? (int)$v : null;
    }

    /**
     * Persiste los ítems de un comprobante ya aplicado (no vuelve a sumar stock).
     * @param array<int, array{idprodu:int, idcodgusto:?int, product_name:string, qty:float, unit_cost:float, bonif_pct:float}> $items
     */
    public function reemplazarItems(int $facturaCompraId, array $items): void
    {
        $pdo = Db::pdo();
        $pdo->beginTransaction();
        try {
            $pdo->prepare('DELETE FROM factura_compra_items WHERE factura_compra_id = :id')->execute([':id' => $facturaCompraId]);
            $hasBonif = in_array('bonif_pct', $this->itemsColumns(), true);
            $st = $pdo->prepare('
                INSERT INTO factura_compra_items (factura_compra_id, idprodu, idcodgusto, product_name, qty, unit_cost, line_total' . ($hasBonif ? ', bonif_pct' : '') . ')
                VALUES (:fc, :prod, :gusto, :name, :qty, :cost, :line' . ($hasBonif ? ', :bonif' : '') . ')
            ');
            foreach ($items as $it) {
                $idprodu = (int)($it['idprodu'] ?? 0);
                if ($idprodu <= 0) {
                    continue;
                }
                $qty = (float)($it['qty'] ?? 1);
                if ($qty <= 0) {
                    continue;
                }
                $unitCost = (float)($it['unit_cost'] ?? 0);
                $bonif = min(100.0, max(0.0, (float)($it['bonif_pct'] ?? 0)));
                $netCost = round($unitCost * (1 - $bonif / 100), 2);
                $itemParams = [
                    ':fc' => $facturaCompraId,
                    ':prod' => $idprodu,
                    ':gusto' => ((int)($it['idcodgusto'] ?? 0)) > 0 ? (int)$it['idcodgusto'] : null,
                    ':name' => (string)($it['product_name'] ?? ''),
                    ':qty' => $qty,
                    ':cost' => $unitCost,
                    ':line' => round($qty * $netCost, 2),
                ];
                if ($hasBonif) {
                    $itemParams[':bonif'] = $bonif;
                }
                $st->execute($itemParams);
            }
            $pdo->commit();
        } catch (\Throwable $e) {
            $pdo->rollBack();
            throw $e;
        }
    }

    /** Ítems guardados actualmente (para revertir al editar). */
    public function itemsActuales(int $facturaCompraId): array
    {
        $st = Db::pdo()->prepare('SELECT * FROM factura_compra_items WHERE factura_compra_id = :id ORDER BY id ASC');
        $st->execute([':id' => $facturaCompraId]);
        return $st->fetchAll();
    }

    /**
     * Re-aplicar ítems de una compra ya aplicada: revierte el efecto anterior
     * con egresos compensatorios (tipo devolucion_compra) y aplica los nuevos
     * (precios + ingreso de stock).
     * @param array<int, array{idprodu:int, idcodgusto:?int, qty:float}> $oldItems
     * @param array<int, array{idprodu:int, idcodgusto:?int, product_name:string, qty:float, unit_cost:float, bonif_pct:float}> $newItems
     */
    public function reaplicarItems(int $facturaCompraId, array $oldItems, int $oldDepo, array $newItems, int $newDepo, string $fecha, string $notas): void
    {
        $this->ensurePriceSnapshotColumns();
        $pdo = Db::pdo();
        $pdo->beginTransaction();
        try {
            foreach ($oldItems as $it) {
                $idprodu = (int)($it['idprodu'] ?? 0);
                if ($idprodu <= 0) {
                    continue;
                }
                $idcodgusto = ((int)($it['idcodgusto'] ?? 0)) > 0 ? (int)$it['idcodgusto'] : null;
                $qty = (float)($it['qty'] ?? 0);
                if ($qty <= 0 || $oldDepo <= 0) {
                    continue;
                }
                if (!$this->productoCosto($idprodu)) {
                    continue;
                }
                $pdo->prepare("INSERT INTO stockcab (iddepoh, iddepod, fecha, notas, tipo_movimiento)
                    VALUES (NULL, :depod, :fecha, :notas, 'devolucion_compra')")
                    ->execute([':depod' => $oldDepo, ':fecha' => $fecha, ':notas' => $notas]);
                $cabId = (int)$pdo->lastInsertId();
                $pdo->prepare('INSERT INTO stockdet (idstockcab, idprodu, idcodgusto, canti)
                    VALUES (:cab, :prod, :gusto, :cant)')
                    ->execute([':cab' => $cabId, ':prod' => $idprodu, ':gusto' => $idcodgusto, ':cant' => $qty]);
                $this->addStockDeposito($pdo, $idprodu, $idcodgusto, $oldDepo, -$qty);
                $this->recalcularProducto($pdo, $idprodu, $idcodgusto);
            }
            $this->restaurarPreciosCompra($facturaCompraId, $oldItems, false);
            $pdo->commit();
        } catch (\Throwable $e) {
            $pdo->rollBack();
            throw $e;
        }
        $this->aplicarItems($facturaCompraId, $newItems, $newDepo, $fecha, $notas);
    }

    /** Revierte stock y precios modificados por una compra completada antes de borrarla. */
    private function revertirCompraAplicada(array $compra, array $items): array
    {
        $this->ensurePriceSnapshotColumns();
        $stockRepo = new StockRepo();
        $hasGrupo = $stockRepo->ensureGrupoColumn();
        $pdo = Db::pdo();
        $compraId = (int)$compra['id'];
        $iddepo = (int)($compra['iddepo'] ?? 0);
        if ($iddepo <= 0) {
            $iddepo = $this->depositoPrincipal();
        }
        $cabIds = [];
        $grupo = null;
        $preciosNoReconstruidos = [];
        $pdo->beginTransaction();
        try {
            if ($iddepo > 0) {
                foreach ($items as $item) {
                    $idprodu = (int)($item['idprodu'] ?? 0);
                    $idgusto = ((int)($item['idcodgusto'] ?? 0)) > 0 ? (int)$item['idcodgusto'] : null;
                    $qty = (float)($item['qty'] ?? 0);
                    if ($idprodu <= 0 || $qty <= 0 || !$this->productoCosto($idprodu)) {
                        continue;
                    }
                    if ($hasGrupo) {
                        $stCab = $pdo->prepare("INSERT INTO stockcab (iddepoh, iddepod, fecha, notas, tipo_movimiento, grupo_id)
                            VALUES (NULL, :depo, CURDATE(), :notas, 'devolucion_compra', :grupo)");
                        $stCab->execute([
                            ':depo' => $iddepo,
                            ':notas' => 'Anulación factura de compra #' . $compraId,
                            ':grupo' => $grupo,
                        ]);
                    } else {
                        $stCab = $pdo->prepare("INSERT INTO stockcab (iddepoh, iddepod, fecha, notas, tipo_movimiento)
                            VALUES (NULL, :depo, CURDATE(), :notas, 'devolucion_compra')");
                        $stCab->execute([':depo' => $iddepo, ':notas' => 'Anulación factura de compra #' . $compraId]);
                    }
                    $cabId = (int)$pdo->lastInsertId();
                    if ($grupo === null) {
                        $grupo = $cabId;
                        if ($hasGrupo) {
                            $pdo->prepare('UPDATE stockcab SET grupo_id = :g WHERE idcabstock = :id LIMIT 1')->execute([':g' => $grupo, ':id' => $cabId]);
                        }
                    } elseif ($hasGrupo) {
                        $pdo->prepare('UPDATE stockcab SET grupo_id = :g WHERE idcabstock = :id LIMIT 1')->execute([':g' => $grupo, ':id' => $cabId]);
                    }
                    $cabIds[] = $cabId;
                    $pdo->prepare('INSERT INTO stockdet (idstockcab, idprodu, idcodgusto, canti) VALUES (:cab, :prod, :gusto, :qty)')
                        ->execute([':cab' => $cabId, ':prod' => $idprodu, ':gusto' => $idgusto, ':qty' => $qty]);
                    $this->addStockDeposito($pdo, $idprodu, $idgusto, $iddepo, -$qty);
                    $this->recalcularProducto($pdo, $idprodu, $idgusto);
                }
            }

            $preciosNoReconstruidos = $this->restaurarPreciosCompra($compraId, $items, true, $compra);
            $pdo->commit();
        } catch (\Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
        if ($cabIds) {
            try {
                $stockRepo->asegurarGrupo($cabIds);
            } catch (\Throwable $e) {
                error_log('CompraRepo::revertirCompraAplicada asegurarGrupo: ' . $e->getMessage());
            }
        }
        return $preciosNoReconstruidos;
    }

    /** Restaura el snapshot previo, o el costo de la compra completa anterior en datos históricos. */
    private function restaurarPreciosCompra(int $compraId, array $items, bool $soloSiEsUltimaAplicacion, ?array $compra = null): array
    {
        $pdo = Db::pdo();
        $itemsCols = $this->itemsColumns();
        $hasSnapshots = in_array('prev_precomp', $itemsCols, true)
            && in_array('applied_precomp', $itemsCols, true);
        $porProducto = [];
        $sinPrecio = [];
        foreach ($items as $item) {
            $idprodu = (int)($item['idprodu'] ?? 0);
            if ($idprodu > 0 && !isset($porProducto[$idprodu])) {
                $porProducto[$idprodu] = $item;
            }
        }
        foreach ($porProducto as $idprodu => $item) {
            $latest = $pdo->prepare("SELECT fc.id, fc.updated_at FROM factura_compra_items i
                INNER JOIN factura_compra fc ON fc.id = i.factura_compra_id
                WHERE i.idprodu = :p AND fc.id <> :fc AND fc.estado = 'completa'
                ORDER BY fc.updated_at DESC, fc.id DESC LIMIT 1");
            $latest->execute([':p' => $idprodu, ':fc' => $compraId]);
            $otraCompra = $latest->fetch() ?: null;
            if ($soloSiEsUltimaAplicacion && $otraCompra && $compra) {
                $fechaOtra = strtotime((string)($otraCompra['updated_at'] ?? '')) ?: 0;
                $fechaEsta = strtotime((string)($compra['updated_at'] ?? '')) ?: 0;
                if ($fechaOtra > $fechaEsta || ($fechaOtra === $fechaEsta && (int)$otraCompra['id'] > $compraId)) {
                    continue;
                }
            }

            $prod = $this->productoCosto((int)$idprodu);
            if (!$prod) continue;
            if ($soloSiEsUltimaAplicacion && $hasSnapshots) {
                $priceStillFromThisCompra = true;
                foreach (['precomp', 'precio', 'precio1'] as $field) {
                    $appliedField = 'applied_' . $field;
                    if (isset($item[$appliedField]) && $item[$appliedField] !== null
                        && round((float)$prod[$field], 2) !== round((float)$item[$appliedField], 2)) {
                        $priceStillFromThisCompra = false;
                        break;
                    }
                }
                if ($priceStillFromThisCompra && ($item['applied_precomp'] ?? null) === null) {
                    $bonif = in_array('bonif_pct', $itemsCols, true) ? (float)($item['bonif_pct'] ?? 0) : 0.0;
                    $expected = round((float)($item['unit_cost'] ?? 0) * (1 - min(100, max(0, $bonif)) / 100), 2);
                    if (round((float)$prod['precomp'], 2) !== $expected) {
                        $priceStillFromThisCompra = false;
                    }
                }
                if (!$priceStillFromThisCompra) {
                    // Un cambio de precio posterior/manual ya reemplazó al de esta compra.
                    continue;
                }
            }

            $restaurado = false;
            if ($hasSnapshots && isset($item['prev_precomp']) && $item['prev_precomp'] !== null) {
                $pdo->prepare('UPDATE producto SET precomp = :pc, precio = :p, precio1 = :p1, fecompra = :f WHERE idprodu = :id LIMIT 1')
                    ->execute([
                        ':pc' => (float)$item['prev_precomp'],
                        ':p' => (float)($item['prev_precio'] ?? 0),
                        ':p1' => (float)($item['prev_precio1'] ?? 0),
                        ':f' => $item['prev_fecompra'] ?? null,
                        ':id' => (int)$idprodu,
                    ]);
                $restaurado = true;
            } elseif ($otraCompra) {
                $hasBonif = in_array('bonif_pct', $itemsCols, true);
                $bonifSelect = $hasBonif ? 'i.bonif_pct' : '0 AS bonif_pct';
                $appliedPrecompSelect = in_array('applied_precomp', $itemsCols, true) ? 'i.applied_precomp' : 'NULL AS applied_precomp';
                $appliedPrecioSelect = in_array('applied_precio', $itemsCols, true) ? 'i.applied_precio' : 'NULL AS applied_precio';
                $appliedPrecio1Select = in_array('applied_precio1', $itemsCols, true) ? 'i.applied_precio1' : 'NULL AS applied_precio1';
                $prev = $pdo->prepare("SELECT i.unit_cost, {$bonifSelect}, fc.fecha, {$appliedPrecompSelect}, {$appliedPrecioSelect}, {$appliedPrecio1Select}
                    FROM factura_compra_items i
                    INNER JOIN factura_compra fc ON fc.id = i.factura_compra_id
                    WHERE i.idprodu = :p AND fc.id <> :fc AND fc.estado = 'completa'
                    ORDER BY fc.updated_at DESC, fc.id DESC, i.id DESC LIMIT 1");
                $prev->execute([':p' => $idprodu, ':fc' => $compraId]);
                $prevRow = $prev->fetch() ?: null;
                if ($prevRow) {
                    $neto = round((float)$prevRow['unit_cost'] * (1 - min(100, max(0, (float)$prevRow['bonif_pct'])) / 100), 2);
                    $precio = $prevRow['applied_precio'] !== null ? (float)$prevRow['applied_precio'] : round($neto * (1 + (float)$prod['ganan1'] / 100), 2);
                    $precio1 = $prevRow['applied_precio1'] !== null ? (float)$prevRow['applied_precio1'] : round($neto * (1 + (float)$prod['ganan2'] / 100), 2);
                    if ($prevRow['applied_precomp'] !== null) $neto = (float)$prevRow['applied_precomp'];
                    $pdo->prepare('UPDATE producto SET precomp = :pc, precio = :p, precio1 = :p1, fecompra = :f WHERE idprodu = :id LIMIT 1')
                        ->execute([':pc' => $neto, ':p' => $precio, ':p1' => $precio1, ':f' => $prevRow['fecha'] ?? null, ':id' => (int)$idprodu]);
                    $restaurado = true;
                }
            }
            if (!$restaurado && $soloSiEsUltimaAplicacion) {
                error_log('CompraRepo: no hay snapshot previo de precios para producto ' . $idprodu . ' al eliminar compra ' . $compraId);
                $sinPrecio[] = (int)$idprodu;
            }
        }
        return array_values(array_unique($sinPrecio));
    }

    private function addStockDeposito(\PDO $pdo, int $idprodu, ?int $idcodgusto, int $iddepo, float $qty): void
    {
        $st = $pdo->prepare('
            SELECT idstock, stock FROM stock
            WHERE iddepo = :depo AND idprodu = :prod AND (idcodgusto = :g OR (idcodgusto IS NULL AND :g2 IS NULL))
            LIMIT 1
        ');
        $st->execute([':depo' => $iddepo, ':prod' => $idprodu, ':g' => $idcodgusto, ':g2' => $idcodgusto]);
        $existing = $st->fetch();

        if ($existing) {
            $pdo->prepare('UPDATE stock SET stock = :s WHERE idstock = :id LIMIT 1')
                ->execute([':s' => (float)$existing['stock'] + $qty, ':id' => (int)$existing['idstock']]);
        } else {
            $pdo->prepare('INSERT INTO stock (iddepo, idprodu, idcodgusto, stock) VALUES (:depo, :prod, :g, :s)')
                ->execute([':depo' => $iddepo, ':prod' => $idprodu, ':g' => $idcodgusto, ':s' => $qty]);
        }
    }

    private function recalcularProducto(\PDO $pdo, int $idprodu, ?int $idcodgusto): void
    {
        $st = $pdo->prepare('SELECT COALESCE(SUM(stock), 0) FROM stock WHERE idprodu = :p');
        $st->execute([':p' => $idprodu]);
        $pdo->prepare('UPDATE producto SET stocact = :s WHERE idprodu = :id LIMIT 1')
            ->execute([':s' => (float)$st->fetchColumn(), ':id' => $idprodu]);

        if ($idcodgusto) {
            $sg = $pdo->prepare('SELECT COALESCE(SUM(stock), 0) FROM stock WHERE idcodgusto = :g');
            $sg->execute([':g' => $idcodgusto]);
            $pdo->prepare('UPDATE gustos SET stockact = :s WHERE idcodgusto = :id LIMIT 1')
                ->execute([':s' => (float)$sg->fetchColumn(), ':id' => $idcodgusto]);
        }
    }
}
