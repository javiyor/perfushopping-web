<?php
declare(strict_types=1);

namespace Perfushopping\Web\Repo;

use Perfushopping\Web\Infra\Db;

final class ReciboRepo
{
    private static bool $paymentTableReady = false;

    private function ensurePaymentTable(): void
    {
        if (self::$paymentTableReady) return;
        $pdo = Db::pdo();
        $pdo->exec("CREATE TABLE IF NOT EXISTS recibo_pagos (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            recibo_id INT UNSIGNED NOT NULL,
            factura_id INT UNSIGNED DEFAULT NULL,
            forma_pago VARCHAR(40) DEFAULT NULL,
            cheque_id INT UNSIGNED DEFAULT NULL,
            monto_cents INT NOT NULL DEFAULT 0,
            KEY idx_recibo_pagos_recibo (recibo_id),
            KEY idx_recibo_pagos_factura (factura_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

        foreach ([
            'forma_pago' => 'VARCHAR(40) DEFAULT NULL AFTER factura_id',
            'cheque_id' => 'INT UNSIGNED DEFAULT NULL AFTER forma_pago',
        ] as $column => $definition) {
            $st = $pdo->query("SHOW COLUMNS FROM recibo_pagos LIKE '{$column}'");
            if ($st->fetch() === false) {
                $pdo->exec('ALTER TABLE recibo_pagos ADD COLUMN `' . $column . '` ' . $definition);
            }
        }
        $this->ensurePuntoVentaColumn();
        self::$paymentTableReady = true;
    }

    public function ensurePuntoVentaColumn(): void
    {
        $pdo = Db::pdo();
        $st = $pdo->query("SHOW COLUMNS FROM recibos LIKE 'punto_venta'");
        if ($st->fetch() === false) {
            $pdo->exec('ALTER TABLE recibos ADD COLUMN punto_venta INT UNSIGNED NOT NULL DEFAULT 1');
            $pdo->exec('ALTER TABLE recibos ADD KEY idx_recibos_punto_venta (punto_venta)');
        }
    }

    /** Prepara el storage antes de abrir una transacción externa que insertará recibos. */
    public function ensurePaymentStorage(): void
    {
        $this->ensurePaymentTable();
    }

    public function search(string $q = '', string $estado = '', int $limit = 60, string $fecha = '', int $puntoVenta = 0): array
    {
        try {
            $this->ensurePaymentTable();
            $limit = max(1, min(200, $limit));
            $q = trim($q);
            $estado = trim($estado);
            $params = [];
            $where = [];

            if ($puntoVenta > 0) {
                $where[] = 'r.punto_venta = :punto_venta';
                $params[':punto_venta'] = $puntoVenta;
            }

            if ($q !== '') {
                $where[] = '(r.codigo LIKE :like OR r.cliente_nombre LIKE :like OR r.cliente_cuit LIKE :like)';
                $params[':like'] = '%' . $q . '%';
            }
            if ($estado !== '') {
                $where[] = 'r.estado = :estado';
                $params[':estado'] = $estado;
            }
            if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $fecha)) {
                $where[] = 'r.fecha = :fecha';
                $params[':fecha'] = $fecha;
            }

            $sql = '
                SELECT r.*, a.nombre AS created_by_nombre,
                       GROUP_CONCAT(CONCAT(rp.factura_id, \'|\', rp.monto_cents) SEPARATOR \';\') AS pagos_info
                FROM recibos r
                LEFT JOIN admin_users a ON a.id = r.created_by
                LEFT JOIN recibo_pagos rp ON rp.recibo_id = r.id
            ';
            if ($where) {
                $sql .= ' WHERE ' . implode(' AND ', $where);
            }
            $sql .= ' GROUP BY r.id ORDER BY r.created_at DESC, r.id DESC LIMIT ' . $limit;

            $st = Db::pdo()->prepare($sql);
            $st->execute($params);
            return $st->fetchAll();
        } catch (\Throwable $e) {
            error_log('ReciboRepo::search error: ' . $e->getMessage());
            return [];
        }
    }

    public function findById(int $id, int $puntoVenta = 0): ?array
    {
        $this->ensurePaymentTable();
        $sql = '
            SELECT r.*, a.nombre AS created_by_nombre
            FROM recibos r
            LEFT JOIN admin_users a ON a.id = r.created_by
            WHERE r.id = :i';
        $params = [':i' => $id];
        if ($puntoVenta > 0) {
            $sql .= ' AND r.punto_venta = :pv';
            $params[':pv'] = $puntoVenta;
        }
        $sql .= ' LIMIT 1';
        $st = Db::pdo()->prepare($sql);
        $st->execute($params);
        return $st->fetch() ?: null;
    }

    public function pagos(int $reciboId): array
    {
        try {
            $this->ensurePaymentTable();
            $st = Db::pdo()->prepare('
                SELECT rp.*, f.codigo AS factura_codigo, f.total_cents AS factura_total,
                       c.banco_emisor AS cheque_banco, c.numero_cheque, c.titular AS cheque_titular, c.fecha_vencimiento AS cheque_vto
                FROM recibo_pagos rp
                LEFT JOIN facturas f ON f.id = rp.factura_id
                LEFT JOIN cheques c ON c.id = rp.cheque_id
                WHERE rp.recibo_id = :r
                ORDER BY rp.id ASC
            ');
            $st->execute([':r' => $reciboId]);
            return $st->fetchAll();
        } catch (\Throwable $e) {
            error_log('ReciboRepo::pagos error: ' . $e->getMessage());
            return [];
        }
    }

    public function nextCodigo(string $tipo = 'REC-B'): string
    {
        $st = Db::pdo()->query("SELECT COUNT(*) FROM recibos WHERE YEAR(created_at) = YEAR(CURDATE())");
        $count = (int)$st->fetchColumn();
        return 'REC-' . date('Ymd') . '-' . str_pad((string)($count + 1), 4, '0', STR_PAD_LEFT);
    }

    public function create(array $data, array $pagos): int
    {
        $this->ensurePaymentTable();
        $pdo = Db::pdo();
        $ownsTransaction = !$pdo->inTransaction();
        if ($ownsTransaction) {
            $pdo->beginTransaction();
        }
        try {
            $st = $pdo->prepare('
                INSERT INTO recibos (codigo, tipo_comprobante, cliente_id, idclien, cliente_nombre, cliente_cuit, cliente_direc, cliente_condicion_iva, fecha, monto_cents, forma_pago, concepto, estado, notas, created_by, punto_venta, created_at, updated_at)
                VALUES (:codigo, :tipo, :cliente_id, :idclien, :cliente_nombre, :cliente_cuit, :cliente_direc, :cliente_condicion_iva, :fecha, :monto, :forma_pago, :concepto, :estado, :notas, :created_by, :punto_venta, NOW(), NOW())
            ');
            $st->execute([
                ':codigo' => $data['codigo'],
                ':tipo' => $data['tipo_comprobante'],
                ':cliente_id' => $data['cliente_id'],
                ':idclien' => $data['idclien'],
                ':cliente_nombre' => $data['cliente_nombre'],
                ':cliente_cuit' => $data['cliente_cuit'],
                ':cliente_direc' => $data['cliente_direc'],
                ':cliente_condicion_iva' => $data['cliente_condicion_iva'],
                ':fecha' => $data['fecha'],
                ':monto' => $data['monto_cents'],
                ':forma_pago' => $data['forma_pago'],
                ':concepto' => $data['concepto'],
                ':estado' => $data['estado'] ?? 'emitido',
                ':notas' => $data['notas'],
                ':created_by' => $data['created_by'],
                ':punto_venta' => max(1, (int)($data['punto_venta'] ?? 1)),
            ]);
            $id = (int)$pdo->lastInsertId();

            $stp = $pdo->prepare('INSERT INTO recibo_pagos (recibo_id, factura_id, forma_pago, cheque_id, monto_cents) VALUES (:rid, :fid, :forma, :chq, :monto)');
            foreach ($pagos as $pg) {
                $stp->execute([
                    ':rid' => $id,
                    ':fid' => $pg['factura_id'],
                    ':forma' => $pg['forma_pago'] ?? null,
                    ':chq' => $pg['cheque_id'] ?? null,
                    ':monto' => $pg['monto_cents'],
                ]);
            }

            if ($ownsTransaction) {
                $pdo->commit();
            }
            return $id;
        } catch (\Throwable $e) {
            if ($ownsTransaction && $pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }

    public function updateEstado(int $id, string $estado): void
    {
        $st = Db::pdo()->prepare('UPDATE recibos SET estado = :e, updated_at = NOW() WHERE id = :i LIMIT 1');
        $st->execute([':e' => $estado, ':i' => $id]);
    }

    public function updateDatos(int $id, string $fecha, string $concepto, string $notas): void
    {
        $st = Db::pdo()->prepare('UPDATE recibos SET fecha = :f, concepto = :c, notas = :n, updated_at = NOW() WHERE id = :i LIMIT 1');
        $st->execute([':f' => $fecha, ':c' => $concepto, ':n' => $notas, ':i' => $id]);
    }

    public function delete(int $id): void
    {
        $st = Db::pdo()->prepare('DELETE FROM recibos WHERE id = :i LIMIT 1');
        $st->execute([':i' => $id]);
    }

    public function findClienteWeb(string $q, int $limit = 10): array
    {
        $limit = max(1, min(20, $limit));
        $q = trim($q);
        if ($q === '') return [];

        $st = Db::pdo()->prepare('
            SELECT COALESCE(w.id, 0) AS id, c.idclien,
                   c.razon AS name, c.cuit, c.direc, c.tele AS phone, c.mail AS email,
                   c.Localidad AS city,
                   COALESCE(c.condicion_iva, \'consumidor_final\') AS condicion_iva
            FROM clientes c
            LEFT JOIN web_users w ON w.cliente_id = c.idclien
            WHERE c.razon LIKE :like OR c.cuit LIKE :like2
            ORDER BY c.razon ASC
            LIMIT ' . $limit
        );
        $st->execute([':like' => '%' . $q . '%', ':like2' => '%' . $q . '%']);
        $rows = $st->fetchAll();
        foreach ($rows as &$r) {
            $r['condicion_iva'] = FacturaRepo::normalizeCondIva($r['condicion_iva'] ?? null);
        }
        return $rows;
    }

    public function findFacturasPendientes(int $clienteId): array
    {
        try {
            $this->ensurePaymentTable();
            $st = Db::pdo()->prepare('
                SELECT f.id, f.codigo, f.tipo_comprobante, f.total_cents, f.fecha,
                       COALESCE(SUM(rp.monto_cents), 0) AS pagado_cents
                FROM facturas f
                LEFT JOIN recibo_pagos rp ON rp.factura_id = f.id AND rp.recibo_id IN (SELECT id FROM recibos WHERE estado = \'emitido\')
                WHERE f.cliente_id = :c AND f.estado = \'emitida\'
                GROUP BY f.id
                HAVING (f.total_cents - COALESCE(SUM(rp.monto_cents), 0)) > 0
                ORDER BY f.fecha ASC
            ');
            $st->execute([':c' => $clienteId]);
            return $st->fetchAll();
        } catch (\Throwable $e) {
            error_log('ReciboRepo::findFacturasPendientes error: ' . $e->getMessage());
            return [];
        }
    }

    public function findFacturasPendientesErp(int $idclien): array
    {
        if ($idclien <= 0) {
            return [];
        }
        try {
            $this->ensurePaymentTable();
            $st = Db::pdo()->prepare("
                SELECT pendientes.*
                FROM (
                    SELECT cta.factura_id AS id,
                           COALESCE(f.codigo, cta.concepto) AS codigo,
                           f.tipo_comprobante,
                           COALESCE(f.total_cents, cta.total_ctacte_cents) AS total_cents,
                           COALESCE(f.fecha, DATE(cta.fecha)) AS fecha,
                           cta.total_ctacte_cents,
                           COALESCE(pagado.pagado_cents, 0) AS pagado_cents,
                           cta.total_ctacte_cents - COALESCE(pagado.pagado_cents, 0) AS pendiente_cents
                    FROM (
                        SELECT origen_id AS factura_id, SUM(monto_cents) AS total_ctacte_cents,
                               MAX(concepto) AS concepto, MIN(created_at) AS fecha
                        FROM ctacte_movimientos
                        WHERE idclien = :c AND cliente_id IS NULL
                          AND tipo = 'debito' AND origen = 'factura' AND origen_id IS NOT NULL
                        GROUP BY origen_id
                    ) cta
                    LEFT JOIN facturas f ON f.id = cta.factura_id
                    LEFT JOIN (
                        SELECT rp.factura_id, SUM(rp.monto_cents) AS pagado_cents
                        FROM recibo_pagos rp
                        INNER JOIN recibos r ON r.id = rp.recibo_id AND r.estado = 'emitido'
                        WHERE rp.factura_id IS NOT NULL
                        GROUP BY rp.factura_id
                    ) pagado ON pagado.factura_id = f.id
                ) pendientes
                WHERE pendientes.pendiente_cents > 0
                ORDER BY pendientes.fecha ASC, pendientes.id ASC
            ");
            $st->execute([':c' => $idclien]);
            return $st->fetchAll();
        } catch (\Throwable $e) {
            error_log('ReciboRepo::findFacturasPendientesErp idclien=' . $idclien . ' error: ' . $e->getMessage());
            return [];
        }
    }

    public function findClienteErpByWebId(int $webUserId): ?array
    {
        $st = Db::pdo()->prepare('
            SELECT c.*
            FROM clientes c
            INNER JOIN web_users w ON w.cliente_id = c.idclien
            WHERE w.id = :id LIMIT 1
        ');
        $st->execute([':id' => $webUserId]);
        return $st->fetch() ?: null;
    }
}
