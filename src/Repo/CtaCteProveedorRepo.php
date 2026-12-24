<?php
declare(strict_types=1);

namespace Perfushopping\Web\Repo;

use Perfushopping\Web\Infra\Db;
use Perfushopping\Web\Repo\OrdenPagoRepo;
use Perfushopping\Web\Support\Plazo;

final class CtaCteProveedorRepo
{
    private static bool $creditApplicationsTableReady = false;

    private function ensureCreditApplicationsTable(): void
    {
        if (self::$creditApplicationsTableReady) return;
        Db::pdo()->exec("CREATE TABLE IF NOT EXISTS ctacte_proveedor_credito_aplicaciones (
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            proveedor_id INT UNSIGNED NOT NULL,
            credito_movimiento_id BIGINT UNSIGNED NOT NULL,
            debito_movimiento_id BIGINT UNSIGNED NOT NULL,
            monto_cents BIGINT UNSIGNED NOT NULL,
            created_by INT UNSIGNED DEFAULT NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            KEY idx_cta_prov_credito_app_credito (credito_movimiento_id),
            KEY idx_cta_prov_credito_app_debito (debito_movimiento_id),
            KEY idx_cta_prov_credito_app_proveedor (proveedor_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        self::$creditApplicationsTableReady = true;
    }

    private function movimientoCompraId(int $compraId, int $proveedorId): int
    {
        $st = Db::pdo()->prepare("SELECT id FROM ctacte_proveedor_movimientos
            WHERE origen='compra' AND origen_id=:c AND proveedor_id=:p ORDER BY id DESC LIMIT 1");
        $st->execute([':c' => $compraId, ':p' => $proveedorId]);
        return (int)$st->fetchColumn();
    }

    private function creditosAplicadosDesde(int $movimientoId): int
    {
        $this->ensureCreditApplicationsTable();
        $st = Db::pdo()->prepare('SELECT COALESCE(SUM(monto_cents), 0) FROM ctacte_proveedor_credito_aplicaciones WHERE credito_movimiento_id=:m');
        $st->execute([':m' => $movimientoId]);
        return (int)$st->fetchColumn();
    }

    private function creditosAplicadosAl(int $movimientoId): int
    {
        $this->ensureCreditApplicationsTable();
        $st = Db::pdo()->prepare('SELECT COALESCE(SUM(monto_cents), 0) FROM ctacte_proveedor_credito_aplicaciones WHERE debito_movimiento_id=:m');
        $st->execute([':m' => $movimientoId]);
        return (int)$st->fetchColumn();
    }

    /** Credits applied against a purchase debit, used to compute its true remaining amount. */
    public function creditosAplicadosCompra(int $facturaCompraId, int $proveedorId): int
    {
        if ($facturaCompraId <= 0 || $proveedorId <= 0) return 0;
        $this->ensureCreditApplicationsTable();
        $st = Db::pdo()->prepare("SELECT COALESCE(SUM(a.monto_cents), 0)
            FROM ctacte_proveedor_credito_aplicaciones a
            INNER JOIN ctacte_proveedor_movimientos d ON d.id=a.debito_movimiento_id
            WHERE d.proveedor_id=:p AND d.tipo='debito' AND d.origen='compra' AND d.origen_id=:c");
        $st->execute([':p' => $proveedorId, ':c' => $facturaCompraId]);
        return (int)$st->fetchColumn();
    }

    /** Removes purchase allocations when an OP is intentionally kept as an advance credit. */
    public function desimputarOrdenPagoAnticipada(int $ordenPagoId, int $proveedorId): int
    {
        if ($ordenPagoId <= 0 || $proveedorId <= 0) {
            throw new \RuntimeException('Orden de pago o proveedor inválido.');
        }
        $this->ensureCreditApplicationsTable();
        (new OrdenPagoRepo())->ensureCtacteAjustesTable();
        $pdo = Db::pdo();
        $pdo->beginTransaction();
        try {
            $orderSt = $pdo->prepare("SELECT proveedor_id, estado FROM ordenes_pago WHERE id=:id LIMIT 1 FOR UPDATE");
            $orderSt->execute([':id' => $ordenPagoId]);
            $order = $orderSt->fetch();
            if (!$order || (int)($order['proveedor_id'] ?? 0) !== $proveedorId || (string)($order['estado'] ?? '') !== 'pagada') {
                throw new \RuntimeException('La OP no está pagada o no pertenece a este proveedor.');
            }

            $creditSt = $pdo->prepare("SELECT id FROM ctacte_proveedor_movimientos
                WHERE proveedor_id=:p AND origen='op' AND origen_id=:op AND tipo='credito'
                ORDER BY id DESC LIMIT 1 FOR UPDATE");
            $creditSt->execute([':p' => $proveedorId, ':op' => $ordenPagoId]);
            $movementId = (int)$creditSt->fetchColumn();
            if ($movementId <= 0) {
                throw new \RuntimeException('No se encontró el crédito de cuenta corriente de la OP.');
            }
            $delete = $pdo->prepare('DELETE FROM orden_pago_compras WHERE orden_pago_id=:op');
            $delete->execute([':op' => $ordenPagoId]);
            $removed = $delete->rowCount();
            $deleteCredits = $pdo->prepare('DELETE FROM ctacte_proveedor_credito_aplicaciones WHERE credito_movimiento_id=:movement');
            $deleteCredits->execute([':movement' => $movementId]);
            $removed += $deleteCredits->rowCount();
            $deleteAdjustments = $pdo->prepare('DELETE FROM orden_pago_ctacte_ajustes WHERE orden_pago_id=:op');
            $deleteAdjustments->execute([':op' => $ordenPagoId]);
            $removed += $deleteAdjustments->rowCount();
            $pdo->commit();
            return $removed;
        } catch (\Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            throw $e;
        }
    }

    /** Apply selected, unused account credits against selected debit documents. */
    public function aplicarCreditosPendientes(int $proveedorId, array $creditoIds, array $debitoIds, int $adminId): int
    {
        $creditoIds = array_values(array_unique(array_filter(array_map('intval', $creditoIds), static fn(int $id): bool => $id > 0)));
        $debitoIds = array_values(array_unique(array_filter(array_map('intval', $debitoIds), static fn(int $id): bool => $id > 0)));
        if ($proveedorId <= 0 || !$creditoIds || !$debitoIds) throw new \RuntimeException('Seleccioná al menos un crédito y un débito pendientes.');
        $this->ensureCreditApplicationsTable();
        $orderRepo = new OrdenPagoRepo();
        $orderRepo->ensureCtacteAjustesTable();
        $allIds = array_values(array_unique(array_merge($creditoIds, $debitoIds)));
        $marks = implode(',', array_fill(0, count($allIds), '?'));
        $pdo = Db::pdo();
        $pdo->beginTransaction();
        try {
            $st = $pdo->prepare("SELECT id, proveedor_id, tipo, origen, origen_id, monto_cents
                FROM ctacte_proveedor_movimientos
                WHERE proveedor_id=? AND id IN ({$marks}) FOR UPDATE");
            $st->execute(array_merge([$proveedorId], $allIds));
            $movements = [];
            foreach ($st->fetchAll() ?: [] as $row) $movements[(int)$row['id']] = $row;
            if (count($movements) !== count($allIds)) throw new \RuntimeException('Algún documento ya no pertenece a este proveedor.');

            $purchaseIds = [];
            foreach ($movements as $movement) {
                if ((string)$movement['origen'] === 'compra') $purchaseIds[] = (int)$movement['origen_id'];
            }
            $purchaseDocs = [];
            if ($purchaseIds) {
                $purchaseIds = array_values(array_unique($purchaseIds));
                $purchaseMarks = implode(',', array_fill(0, count($purchaseIds), '?'));
                $docs = $pdo->prepare("SELECT id, idprovee, tipo, estado FROM factura_compra WHERE id IN ({$purchaseMarks})");
                $docs->execute($purchaseIds);
                foreach ($docs->fetchAll() ?: [] as $doc) $purchaseDocs[(int)$doc['id']] = $doc;
            }

            foreach ($creditoIds as $creditId) {
                $m = $movements[$creditId];
                if ((string)$m['tipo'] !== 'credito' || !$this->esDocumentoCredito($m, $purchaseDocs, $proveedorId)) {
                    throw new \RuntimeException('La selección contiene un documento que no es un crédito aplicable.');
                }
            }
            foreach ($debitoIds as $debitId) {
                $m = $movements[$debitId];
                if ((string)$m['tipo'] !== 'debito' || !$this->esDocumentoDebito($m, $purchaseDocs, $proveedorId)) {
                    throw new \RuntimeException('La selección contiene un documento que no es un débito pendiente.');
                }
            }

            $creditMarks = implode(',', array_fill(0, count($creditoIds), '?'));
            $appliedCredits = $pdo->prepare("SELECT credito_movimiento_id, COALESCE(SUM(monto_cents),0) AS total
                FROM ctacte_proveedor_credito_aplicaciones WHERE credito_movimiento_id IN ({$creditMarks}) GROUP BY credito_movimiento_id");
            $appliedCredits->execute($creditoIds);
            $usedCredit = [];
            foreach ($appliedCredits->fetchAll() ?: [] as $row) $usedCredit[(int)$row['credito_movimiento_id']] = (int)$row['total'];

            $debitMarks = implode(',', array_fill(0, count($debitoIds), '?'));
            $appliedDebits = $pdo->prepare("SELECT debito_movimiento_id, COALESCE(SUM(monto_cents),0) AS total
                FROM ctacte_proveedor_credito_aplicaciones WHERE debito_movimiento_id IN ({$debitMarks}) GROUP BY debito_movimiento_id");
            $appliedDebits->execute($debitoIds);
            $usedDebit = [];
            foreach ($appliedDebits->fetchAll() ?: [] as $row) $usedDebit[(int)$row['debito_movimiento_id']] = (int)$row['total'];

            $debitRemaining = [];
            foreach ($debitoIds as $debitId) {
                $m = $movements[$debitId];
                $paymentApplied = (string)$m['origen'] === 'compra'
                    ? $orderRepo->totalAsignadoCompra((int)$m['origen_id'])
                    : $orderRepo->totalAsignadoAjuste($debitId);
                $debitRemaining[$debitId] = max(0, (int)$m['monto_cents'] - $paymentApplied - ($usedDebit[$debitId] ?? 0));
            }

            $insert = $pdo->prepare('INSERT INTO ctacte_proveedor_credito_aplicaciones (proveedor_id, credito_movimiento_id, debito_movimiento_id, monto_cents, created_by) VALUES (:p,:c,:d,:m,:u)');
            $totalApplied = 0;
            foreach ($creditoIds as $creditId) {
                $creditMovement = $movements[$creditId];
                $alreadyAssigned = (int)($usedCredit[$creditId] ?? 0);
                if ((string)($creditMovement['origen'] ?? '') === 'op') {
                    $alreadyAssigned += $orderRepo->totalAsignadoOrdenPagoCompra((int)$creditMovement['origen_id'], $proveedorId);
                }
                $creditRemaining = max(0, (int)$creditMovement['monto_cents'] - $alreadyAssigned);
                foreach ($debitoIds as $debitId) {
                    if ($creditRemaining <= 0) break;
                    $amount = min($creditRemaining, $debitRemaining[$debitId] ?? 0);
                    if ($amount <= 0) continue;
                    $insert->execute([':p' => $proveedorId, ':c' => $creditId, ':d' => $debitId, ':m' => $amount, ':u' => $adminId]);
                    $creditRemaining -= $amount;
                    $debitRemaining[$debitId] -= $amount;
                    $totalApplied += $amount;
                }
            }
            if ($totalApplied <= 0) throw new \RuntimeException('Los créditos seleccionados no tienen saldo disponible para aplicar.');
            $pdo->commit();
            return $totalApplied;
        } catch (\Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            throw $e;
        }
    }

    private function esDocumentoCredito(array $movement, array $purchaseDocs, int $proveedorId): bool
    {
        $origin = (string)($movement['origen'] ?? '');
        if ($origin === 'ajuste') return true;
        if ($origin === 'op') {
            $st = Db::pdo()->prepare("SELECT proveedor_id, estado FROM ordenes_pago WHERE id = :id LIMIT 1");
            $st->execute([':id' => (int)($movement['origen_id'] ?? 0)]);
            $order = $st->fetch();
            return $order
                && (int)($order['proveedor_id'] ?? 0) === $proveedorId
                && (string)($order['estado'] ?? '') === 'pagada';
        }
        if ($origin !== 'compra') return false;
        $doc = $purchaseDocs[(int)($movement['origen_id'] ?? 0)] ?? null;
        return $doc && (int)$doc['idprovee'] === $proveedorId && (string)($doc['estado'] ?? '') !== 'anulada'
            && CompraRepo::esNotaCredito((string)($doc['tipo'] ?? ''));
    }

    private function esDocumentoDebito(array $movement, array $purchaseDocs, int $proveedorId): bool
    {
        $origin = (string)($movement['origen'] ?? '');
        if ($origin === 'ajuste') return true;
        if ($origin !== 'compra') return false;
        $doc = $purchaseDocs[(int)($movement['origen_id'] ?? 0)] ?? null;
        return $doc && (int)$doc['idprovee'] === $proveedorId && (string)($doc['estado'] ?? '') !== 'anulada'
            && !CompraRepo::esNotaCredito((string)($doc['tipo'] ?? ''));
    }
    public function listarConSaldo(string $q = ''): array
    {
        $q = trim($q);
        $params = [];
        $having = 'HAVING saldo_cents != 0';
        $where = '';

        if ($q !== '') {
            $where = 'WHERE m.proveedor_nombre LIKE :like';
            $params[':like'] = '%' . $q . '%';
            $having = '';
        }

        $sql = "
            SELECT m.proveedor_id, m.proveedor_nombre,
                   COALESCE(SUM(CASE WHEN m.tipo = 'debito' THEN m.monto_cents ELSE 0 END), 0) AS debitos,
                   COALESCE(SUM(CASE WHEN m.tipo = 'credito' THEN m.monto_cents ELSE 0 END), 0) AS creditos,
                   COALESCE(SUM(CASE WHEN m.tipo = 'debito' THEN m.monto_cents ELSE -m.monto_cents END), 0) AS saldo_cents,
                   MAX(m.created_at) AS ultimo_mov
            FROM ctacte_proveedor_movimientos m
            {$where}
            GROUP BY m.proveedor_id, m.proveedor_nombre
            {$having}
            ORDER BY m.proveedor_nombre ASC
            LIMIT 100
        ";
        $st = Db::pdo()->prepare($sql);
        $st->execute($params);
        return $st->fetchAll();
    }

    public function movimientos(?int $proveedorId = null, string $q = '', int $limit = 100): array
    {
        $limit = max(1, min(500, $limit));
        $params = [];
        $where = [];

        if ($proveedorId !== null) {
            $where[] = 'm.proveedor_id = :pid';
            $params[':pid'] = $proveedorId;
        }
        if (trim($q) !== '') {
            $where[] = '(m.proveedor_nombre LIKE :like OR m.concepto LIKE :like2)';
            $params[':like'] = '%' . $q . '%';
            $params[':like2'] = '%' . $q . '%';
        }

        $sql = '
            SELECT m.*, a.nombre AS created_by_nombre
            FROM ctacte_proveedor_movimientos m
            LEFT JOIN admin_users a ON a.id = m.created_by
        ';
        if ($where) {
            $sql .= ' WHERE ' . implode(' AND ', $where);
        }
        $sql .= ' ORDER BY m.id DESC LIMIT ' . $limit;

        $st = Db::pdo()->prepare($sql);
        $st->execute($params);
        return $st->fetchAll();
    }

    public function saldoActual(?int $proveedorId = null): int
    {
        $params = [];
        $where = '';
        if ($proveedorId !== null) {
            $where = ' WHERE proveedor_id = :pid';
            $params[':pid'] = $proveedorId;
        }

        $st = Db::pdo()->prepare("
            SELECT COALESCE(SUM(CASE WHEN tipo = 'debito' THEN monto_cents ELSE -monto_cents END), 0)
            FROM ctacte_proveedor_movimientos{$where}
        ");
        $st->execute($params);
        return (int)$st->fetchColumn();
    }

    public function ultimoSaldo(?int $proveedorId = null, string $proveedorNombre = ''): int
    {
        $params = [];
        $where = '';
        if ($proveedorId !== null) {
            $where = ' WHERE proveedor_id = :pid';
            $params[':pid'] = $proveedorId;
        } elseif ($proveedorNombre !== '') {
            $where = ' WHERE proveedor_nombre = :pn';
            $params[':pn'] = $proveedorNombre;
        }

        $st = Db::pdo()->prepare("
            SELECT saldo_after_cents FROM ctacte_proveedor_movimientos{$where} ORDER BY id DESC LIMIT 1
        ");
        $st->execute($params);
        $val = $st->fetchColumn();
        return $val !== false ? (int)$val : 0;
    }

    /** @param array<int,int> $proveedorIds @return array<int,array{vencido_cents:int,credito_pendiente_cents:int,vencido_neto_cents:int}> */
    public function resumenVencidoPorProveedor(array $proveedorIds): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $proveedorIds), static fn(int $id): bool => $id > 0)));
        if (!$ids) return [];
        $this->ensureCreditApplicationsTable();
        $marks = implode(',', array_fill(0, count($ids), '?'));
        $summary = [];
        foreach ($ids as $id) $summary[$id] = ['vencido_cents' => 0, 'credito_pendiente_cents' => 0, 'vencido_neto_cents' => 0];

        $sql = "
            SELECT fc.id, fc.idprovee, fc.fecha, fc.imp_total, fc.plazo_cuotas, fc.plazo_dias, fc.tipo,
                   COALESCE(asig.total, 0) + COALESCE(credit_asig.total, 0) AS asignado_cents
            FROM factura_compra fc
            LEFT JOIN (
                SELECT opc.factura_compra_id, SUM(opc.monto_cents) AS total
                FROM orden_pago_compras opc
                INNER JOIN ordenes_pago o ON o.id=opc.orden_pago_id AND o.estado='pagada'
                INNER JOIN factura_compra fc ON fc.id=opc.factura_compra_id AND COALESCE(fc.estado, '') <> 'anulada'
                WHERE o.proveedor_id = fc.idprovee
                GROUP BY opc.factura_compra_id
            ) asig ON asig.factura_compra_id = fc.id
            LEFT JOIN ctacte_proveedor_movimientos dm ON dm.origen='compra' AND dm.origen_id=fc.id AND dm.proveedor_id=fc.idprovee AND dm.tipo='debito'
            LEFT JOIN (
                SELECT debito_movimiento_id, SUM(monto_cents) AS total
                FROM ctacte_proveedor_credito_aplicaciones GROUP BY debito_movimiento_id
            ) credit_asig ON credit_asig.debito_movimiento_id = dm.id
            WHERE fc.idprovee IN ({$marks}) AND COALESCE(fc.estado, '') <> 'anulada'
        ";
        $st = Db::pdo()->prepare($sql);
        $st->execute($ids);
        $today = date('Y-m-d');
        foreach ($st->fetchAll() ?: [] as $row) {
            if (CompraRepo::esNotaCredito((string)($row['tipo'] ?? ''))) continue;
            $providerId = (int)$row['idprovee'];
            if (!isset($summary[$providerId])) continue;
            $totalCents = max(0, (int)round((float)($row['imp_total'] ?? 0) * 100));
            $assignedCents = max(0, min($totalCents, (int)($row['asignado_cents'] ?? 0)));
            $schedule = Plazo::cronograma($row);
            $summary[$providerId]['vencido_cents'] += $this->vencidoPorCronograma($schedule, $assignedCents, $today);
        }

        $credits = Db::pdo()->prepare("SELECT m.proveedor_id, SUM(m.monto_cents)
            FROM ctacte_proveedor_movimientos m
            LEFT JOIN ordenes_pago o ON o.id=m.origen_id AND m.origen='op'
            WHERE m.tipo='credito' AND m.proveedor_id IN ({$marks})
              AND ((m.origen='op' AND o.estado='pagada') OR m.origen IN ('compra', 'ajuste'))
            GROUP BY m.proveedor_id");
        $credits->execute($ids);
        $creditByProvider = [];
        foreach ($credits->fetchAll(\PDO::FETCH_NUM) ?: [] as $row) $creditByProvider[(int)$row[0]] = (int)$row[1];

        $assigned = Db::pdo()->prepare("SELECT o.proveedor_id, SUM(opc.monto_cents) AS total, fc.tipo
            FROM orden_pago_compras opc
            INNER JOIN ordenes_pago o ON o.id=opc.orden_pago_id AND o.estado='pagada'
            INNER JOIN factura_compra fc ON fc.id=opc.factura_compra_id AND COALESCE(fc.estado, '') <> 'anulada'
            WHERE o.proveedor_id IN ({$marks}) AND o.proveedor_id = fc.idprovee
            GROUP BY o.proveedor_id, fc.tipo");
        $assigned->execute($ids);
        $assignedByProvider = [];
        foreach ($assigned->fetchAll() ?: [] as $row) {
            if (CompraRepo::esNotaCredito((string)($row['tipo'] ?? ''))) continue;
            $id = (int)$row['proveedor_id'];
            $assignedByProvider[$id] = ($assignedByProvider[$id] ?? 0) + (int)$row['total'];
        }
        $creditApplied = Db::pdo()->prepare("SELECT m.proveedor_id, COALESCE(SUM(a.monto_cents),0) AS total
            FROM ctacte_proveedor_credito_aplicaciones a
            INNER JOIN ctacte_proveedor_movimientos m ON m.id=a.credito_movimiento_id
            WHERE m.proveedor_id IN ({$marks})
            GROUP BY m.proveedor_id");
        $creditApplied->execute($ids);
        foreach ($creditApplied->fetchAll() ?: [] as $row) {
            $providerId = (int)$row['proveedor_id'];
            $assignedByProvider[$providerId] = ($assignedByProvider[$providerId] ?? 0) + (int)$row['total'];
        }
        foreach ((new OrdenPagoRepo())->ajustesAsignadosPorProveedor($ids) as $id => $amount) {
            $assignedByProvider[$id] = ($assignedByProvider[$id] ?? 0) + $amount;
        }

        foreach ($summary as $id => &$values) {
            $values['credito_pendiente_cents'] = max(0, ($creditByProvider[$id] ?? 0) - ($assignedByProvider[$id] ?? 0));
            $values['vencido_neto_cents'] = max(0, $values['vencido_cents'] - $values['credito_pendiente_cents']);
        }
        unset($values);
        return $summary;
    }

    /** @param array<int,array{fecha:?string,monto:float}> $schedule */
    private function vencidoPorCronograma(array $schedule, int $assignedCents, string $today): int
    {
        $vencido = 0;
        $saldoAsignado = max(0, $assignedCents);
        foreach ($schedule as $installment) {
            $amount = max(0, (int)round((float)($installment['monto'] ?? 0) * 100));
            $paid = min($amount, $saldoAsignado);
            $saldoAsignado -= $paid;
            $dueDate = (string)($installment['fecha'] ?? '');
            if ($dueDate !== '' && $dueDate < $today) $vencido += $amount - $paid;
        }
        return $vencido;
    }

    public function agregarMovimiento(
        string $tipo,
        string $origen,
        ?int $origenId,
        ?int $proveedorId,
        string $proveedorNombre,
        int $montoCents,
        string $concepto,
        int $createdBy
    ): int {
        $saldoActual = $this->ultimoSaldo($proveedorId, $proveedorNombre);
        $saldoAfter = $tipo === 'debito' ? $saldoActual + $montoCents : $saldoActual - $montoCents;

        $st = Db::pdo()->prepare('
            INSERT INTO ctacte_proveedor_movimientos (proveedor_id, proveedor_nombre, tipo, origen, origen_id, monto_cents, saldo_after_cents, concepto, created_by, created_at)
            VALUES (:pid, :pn, :tipo, :origen, :oid, :monto, :saldo_after, :concepto, :cb, NOW())
        ');
        $st->execute([
            ':pid' => $proveedorId,
            ':pn' => $proveedorNombre,
            ':tipo' => $tipo,
            ':origen' => $origen,
            ':oid' => $origenId,
            ':monto' => $montoCents,
            ':saldo_after' => $saldoAfter,
            ':concepto' => $concepto,
            ':cb' => $createdBy,
        ]);
        return (int)Db::pdo()->lastInsertId();
    }

    public function creditoAplicadoOrdenPago(int $ordenPagoId): int
    {
        $this->ensureCreditApplicationsTable();
        $st = Db::pdo()->prepare("SELECT COALESCE(SUM(a.monto_cents), 0)
            FROM ctacte_proveedor_credito_aplicaciones a
            INNER JOIN ctacte_proveedor_movimientos m ON m.id=a.credito_movimiento_id
            WHERE m.origen='op' AND m.origen_id=:id AND m.tipo='credito'");
        $st->execute([':id' => $ordenPagoId]);
        return (int)$st->fetchColumn();
    }

    public function actualizarCreditoOrdenPago(int $ordenPagoId, ?int $proveedorId, string $proveedorNombre, int $montoCents, string $concepto, int $createdBy): void
    {
        $st = Db::pdo()->prepare("SELECT id, proveedor_id, proveedor_nombre FROM ctacte_proveedor_movimientos
            WHERE origen='op' AND origen_id=:id AND tipo='credito' ORDER BY id DESC LIMIT 1");
        $st->execute([':id' => $ordenPagoId]);
        $movimiento = $st->fetch() ?: null;
        if (!$movimiento) {
            $this->agregarMovimiento('credito', 'op', $ordenPagoId, $proveedorId, $proveedorNombre, $montoCents, $concepto, $createdBy);
            return;
        }

        $oldProviderId = (int)($movimiento['proveedor_id'] ?? 0);
        $oldProviderName = (string)($movimiento['proveedor_nombre'] ?? '');
        Db::pdo()->prepare('UPDATE ctacte_proveedor_movimientos SET proveedor_id=:pid, proveedor_nombre=:nombre,
            monto_cents=:monto, concepto=:concepto, created_by=:created_by WHERE id=:id LIMIT 1')->execute([
                ':pid' => $proveedorId,
                ':nombre' => $proveedorNombre,
                ':monto' => $montoCents,
                ':concepto' => $concepto,
                ':created_by' => $createdBy,
                ':id' => (int)$movimiento['id'],
            ]);

        $newProviderKey = $proveedorId !== null && $proveedorId > 0 ? 'id:' . $proveedorId : 'nm:' . $proveedorNombre;
        $oldProviderKey = $oldProviderId > 0 ? 'id:' . $oldProviderId : 'nm:' . $oldProviderName;
        $this->recalcularSaldos($oldProviderId > 0 ? $oldProviderId : null, $oldProviderName);
        if ($newProviderKey !== $oldProviderKey) {
            $this->recalcularSaldos(($proveedorId ?? 0) > 0 ? $proveedorId : null, $proveedorNombre);
        }
    }

    public function anularMovimientosPorOrigen(string $origen, int $origenId): void
    {
        $pdo = Db::pdo();
        $st = $pdo->prepare('SELECT * FROM ctacte_proveedor_movimientos WHERE origen = :o AND origen_id = :oid ORDER BY id ASC');
        $st->execute([':o' => $origen, ':oid' => $origenId]);
        $movs = $st->fetchAll();

        if (!$movs) return;

        $pdo->beginTransaction();
        try {
            $del = $pdo->prepare('DELETE FROM ctacte_proveedor_movimientos WHERE origen = :o AND origen_id = :oid');
            $del->execute([':o' => $origen, ':oid' => $origenId]);

            $grupos = [];
            foreach ($movs as $m) {
                $pid = (int)($m['proveedor_id'] ?? 0);
                $pn = (string)($m['proveedor_nombre'] ?? '');
                $key = $pid > 0 ? 'id:' . $pid : 'nm:' . $pn;
                $grupos[$key] = [$pid, $pn];
            }
            foreach ($grupos as [$pid, $pn]) {
                $this->recalcularSaldos($pid > 0 ? $pid : null, $pn);
            }

            $pdo->commit();
        } catch (\Throwable $e) {
            $pdo->rollBack();
            throw $e;
        }
    }

    public function recalcularSaldos(?int $proveedorId = null, string $proveedorNombre = ''): void
    {
        $params = [];
        $where = '';
        if ($proveedorId !== null) {
            $where = ' WHERE proveedor_id = :pid';
            $params[':pid'] = $proveedorId;
        } elseif ($proveedorNombre !== '') {
            $where = ' WHERE proveedor_nombre = :pn AND proveedor_id IS NULL';
            $params[':pn'] = $proveedorNombre;
        } else {
            return;
        }

        $movs = Db::pdo()->prepare('
            SELECT id, tipo, monto_cents FROM ctacte_proveedor_movimientos' . $where . ' ORDER BY id ASC
        ');
        $movs->execute($params);
        $saldo = 0;
        $upd = Db::pdo()->prepare('UPDATE ctacte_proveedor_movimientos SET saldo_after_cents = :s WHERE id = :id');
        foreach ($movs as $m) {
            if ($m['tipo'] === 'debito') {
                $saldo += (int)$m['monto_cents'];
            } else {
                $saldo -= (int)$m['monto_cents'];
            }
            $upd->execute([':s' => $saldo, ':id' => $m['id']]);
        }
    }

    /** Corrige movimientos previos de notas de crédito cargadas como débito. */
    public function normalizarNotasCreditoCompra(): int
    {
        $st = Db::pdo()->query("
            SELECT m.id, m.proveedor_id, m.proveedor_nombre, fc.tipo, fc.imp_total
            FROM ctacte_proveedor_movimientos m
            INNER JOIN factura_compra fc ON fc.id = m.origen_id
            WHERE m.origen = 'compra' AND m.tipo = 'debito' AND COALESCE(fc.estado, '') <> 'anulada'
        ");
        $movimientos = [];
        foreach ($st->fetchAll() ?: [] as $row) {
            if (CompraRepo::esNotaCredito((string)($row['tipo'] ?? ''))) $movimientos[] = $row;
        }
        if (!$movimientos) return 0;

        $pdo = Db::pdo();
        $pdo->beginTransaction();
        try {
            $update = $pdo->prepare("UPDATE ctacte_proveedor_movimientos SET tipo='credito', monto_cents=:m WHERE id=:id LIMIT 1");
            $providers = [];
            foreach ($movimientos as $row) {
                $update->execute([
                    ':m' => (int)round(abs((float)($row['imp_total'] ?? 0)) * 100),
                    ':id' => (int)$row['id'],
                ]);
                $providerId = (int)($row['proveedor_id'] ?? 0);
                $providerName = (string)($row['proveedor_nombre'] ?? '');
                $key = $providerId > 0 ? 'id:' . $providerId : 'name:' . $providerName;
                $providers[$key] = [$providerId, $providerName];
            }
            foreach ($providers as [$providerId, $providerName]) {
                $this->recalcularSaldos($providerId > 0 ? $providerId : null, $providerName);
            }
            $pdo->commit();
            return count($movimientos);
        } catch (\Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            throw $e;
        }
    }

    /**
     * Backfill: genera débitos/créditos en ctacte de los comprobantes de compra,
     * en orden de fecha, y recalcula saldos. Idempotente.
     * @return array{insertadas:int, omitidas:int}
     */
    public function sincronizarCompras(int $adminId): array
    {
        $pdo = Db::pdo();
        $rows = $pdo->query("
            SELECT fc.id, fc.idprovee, fc.razon_proveedor, fc.cuit_proveedor, fc.tipo,
                   fc.punto_venta, fc.numero_desde, fc.imp_total
            FROM factura_compra fc
            WHERE COALESCE(fc.estado, '') <> 'anulada'
            ORDER BY fc.fecha ASC, fc.id ASC
        ")->fetchAll();

        $insertadas = 0;
        $omitidas = 0;
        foreach ($rows as $r) {
            $compraId = (int)$r['id'];
            $impTotal = (float)($r['imp_total'] ?? 0);
            $notaCredito = CompraRepo::esNotaCredito((string)($r['tipo'] ?? ''));
            if (abs($impTotal) <= 0) {
                $omitidas++;
                continue;
            }

            $idprovee = (int)($r['idprovee'] ?? 0) ?: null;
            $razon = trim((string)($r['razon_proveedor'] ?? ''));
            if ($razon === '') {
                $razon = $this->razonProveedor($pdo, $idprovee, (string)($r['cuit_proveedor'] ?? ''));
            }
            if ($razon === '') {
                $razon = 'Proveedor';
            }

            $this->anularMovimientosPorOrigen('compra', $compraId);
            $this->agregarMovimiento(
                $notaCredito ? 'credito' : 'debito',
                'compra',
                $compraId,
                $idprovee,
                $razon,
                (int)round(abs($impTotal) * 100),
                ($notaCredito ? 'Nota de crédito ' : 'Compra ') . (string)$r['tipo'] . ' ' . (string)$r['punto_venta'] . '-' . (string)$r['numero_desde'] . ' — ' . $razon,
                $adminId
            );
            $insertadas++;
        }

        return ['insertadas' => $insertadas, 'omitidas' => $omitidas];
    }

    /**
     * Backfill idempotente: asigna el remanente sin asignar de cada OP a las
     * facturas impagas del proveedor (FIFO por fecha). Cubre las OP creadas
     * antes de existir la tabla orden_pago_compras. Devuelve filas creadas.
     */
    public function sincronizarAsignaciones(?int $proveedorId = null): int
    {
        $pdo = Db::pdo();
        $this->ensureCreditApplicationsTable();

        if ($proveedorId !== null) {
            $pids = [$proveedorId];
        } else {
            $st = $pdo->query("
                SELECT o.proveedor_id
                FROM ordenes_pago o
                LEFT JOIN (
                    SELECT opc.orden_pago_id, SUM(opc.monto_cents) AS asignado
                    FROM orden_pago_compras opc
                    INNER JOIN ordenes_pago op ON op.id=opc.orden_pago_id AND op.estado='pagada'
                    INNER JOIN factura_compra fc ON fc.id = opc.factura_compra_id AND COALESCE(fc.estado, '') <> 'anulada'
                    WHERE op.proveedor_id=fc.idprovee
                      AND UPPER(fc.tipo) NOT LIKE '%NOTA%CR%DITO%' AND UPPER(fc.tipo) NOT LIKE 'NC%'
                    GROUP BY opc.orden_pago_id
                ) x ON x.orden_pago_id = o.id
                WHERE o.proveedor_id IS NOT NULL AND o.estado = 'pagada'
                  AND (o.monto_cents - COALESCE(x.asignado, 0)) > 0
                GROUP BY o.proveedor_id
            ");
            $pids = array_map('intval', $st->fetchAll(\PDO::FETCH_COLUMN) ?: []);
        }

        $creadas = 0;
        $ins = $pdo->prepare('
            INSERT INTO orden_pago_compras (orden_pago_id, factura_compra_id, monto_cents, created_at)
            VALUES (:op, :compra, :monto, NOW())
        ');
        foreach ($pids as $pid) {
            if ($pid <= 0) {
                continue;
            }
            $ops = $pdo->prepare("SELECT id, monto_cents FROM ordenes_pago WHERE proveedor_id = :p AND estado='pagada' ORDER BY id ASC");
            $ops->execute([':p' => $pid]);
            $ops = $ops->fetchAll();
            if (!$ops) {
                continue;
            }
            $facts = $pdo->prepare("SELECT id, imp_total FROM factura_compra WHERE idprovee = :p AND COALESCE(estado, '') <> 'anulada' AND UPPER(tipo) NOT LIKE '%NOTA%CR%DITO%' AND UPPER(tipo) NOT LIKE 'NC%' ORDER BY fecha ASC, id ASC");
            $facts->execute([':p' => $pid]);
            $facts = $facts->fetchAll();
            if (!$facts) {
                continue;
            }

            $opIds = array_column($ops, 'id');
            $in = implode(',', array_map('intval', $opIds));
            $asigOp = [];
            foreach ($pdo->query("SELECT opc.orden_pago_id, COALESCE(SUM(opc.monto_cents), 0) AS t
                FROM orden_pago_compras opc
                INNER JOIN ordenes_pago op ON op.id=opc.orden_pago_id AND op.estado='pagada'
                INNER JOIN factura_compra fc ON fc.id=opc.factura_compra_id AND COALESCE(fc.estado, '') <> 'anulada'
                WHERE opc.orden_pago_id IN ($in) AND op.proveedor_id=fc.idprovee
                  AND UPPER(fc.tipo) NOT LIKE '%NOTA%CR%DITO%' AND UPPER(fc.tipo) NOT LIKE 'NC%'
                GROUP BY opc.orden_pago_id")->fetchAll() as $r) {
                $asigOp[(int)$r['orden_pago_id']] = (int)$r['t'];
            }
            $factIds = array_column($facts, 'id');
            $inF = implode(',', array_map('intval', $factIds));
            $asigFact = [];
            foreach ($pdo->query("SELECT opc.factura_compra_id, COALESCE(SUM(opc.monto_cents), 0) AS t
                FROM orden_pago_compras opc
                INNER JOIN ordenes_pago op ON op.id=opc.orden_pago_id AND op.estado='pagada'
                INNER JOIN factura_compra fc ON fc.id=opc.factura_compra_id AND COALESCE(fc.estado, '') <> 'anulada'
                WHERE opc.factura_compra_id IN ($inF) AND op.proveedor_id=fc.idprovee
                GROUP BY opc.factura_compra_id")->fetchAll() as $r) {
                $asigFact[(int)$r['factura_compra_id']] = (int)$r['t'];
            }
            foreach ($pdo->query("SELECT d.origen_id AS factura_compra_id, COALESCE(SUM(a.monto_cents), 0) AS t
                FROM ctacte_proveedor_credito_aplicaciones a
                INNER JOIN ctacte_proveedor_movimientos d ON d.id=a.debito_movimiento_id
                WHERE d.proveedor_id=" . (int)$pid . " AND d.tipo='debito' AND d.origen='compra'
                  AND d.origen_id IN ($inF)
                GROUP BY d.origen_id")->fetchAll() as $r) {
                $facturaId = (int)$r['factura_compra_id'];
                $asigFact[$facturaId] = ($asigFact[$facturaId] ?? 0) + (int)$r['t'];
            }

            $pdo->beginTransaction();
            try {
                foreach ($ops as $op) {
                    $opId = (int)$op['id'];
                    $restante = (int)$op['monto_cents'] - ($asigOp[$opId] ?? 0);
                    if ($restante <= 0) {
                        continue;
                    }
                    foreach ($facts as $f) {
                        if ($restante <= 0) {
                            break;
                        }
                        $fid = (int)$f['id'];
                        $pend = (int)round(((float)($f['imp_total'] ?? 0)) * 100) - ($asigFact[$fid] ?? 0);
                        $a = min($pend, $restante);
                        if ($a > 0) {
                            $ins->execute([':op' => $opId, ':compra' => $fid, ':monto' => $a]);
                            $asigFact[$fid] = ($asigFact[$fid] ?? 0) + $a;
                            $restante -= $a;
                            $creadas++;
                        }
                    }
                }
                $pdo->commit();
            } catch (\Throwable $e) {
                $pdo->rollBack();
                throw $e;
            }
        }

        return $creadas;
    }

    /**
     * Comprobantes de compra de un proveedor con cronograma y estado según
     * las asignaciones reales de las órdenes de pago.
     * @return array<int, array{id:int, tipo:string, punto_venta:string, numero_desde:string, fecha:?string, imp_total:float, cronograma:array, estado:string, pendiente:float, vencido:float}>
     */
    public function comprobantesConPlazo(?int $proveedorId, string $cuit = ''): array
    {
        $this->ensureCreditApplicationsTable();
        $pdo = Db::pdo();
        $params = [];
        $where = '';
        if ($proveedorId !== null) {
            $where = " WHERE fc.idprovee = :pid AND COALESCE(fc.estado, '') <> 'anulada'";
            $params[':pid'] = $proveedorId;
        } elseif ($cuit !== '') {
            $where = " WHERE fc.cuit_proveedor = :c AND COALESCE(fc.estado, '') <> 'anulada'";
            $params[':c'] = $cuit;
        } else {
            return [];
        }

        $rows = $pdo->prepare('
            SELECT fc.id, fc.tipo, fc.punto_venta, fc.numero_desde, fc.fecha,
                   fc.imp_total, fc.plazo_cuotas, fc.plazo_dias
            FROM factura_compra fc' . $where . '
            ORDER BY fc.fecha ASC, fc.id ASC
        ');
        $rows->execute($params);
        $comprobantes = $rows->fetchAll();

        $opRepo = new OrdenPagoRepo();
        $out = [];
        foreach ($comprobantes as $c) {
            $esCredito = CompraRepo::esNotaCredito((string)($c['tipo'] ?? ''));
            $total = abs((float)($c['imp_total'] ?? 0));
            $movimientoId = $proveedorId !== null ? $this->movimientoCompraId((int)$c['id'], $proveedorId) : 0;
            $pagoAsignadoCents = $esCredito ? 0 : $opRepo->totalAsignadoCompra((int)$c['id']);
            $creditoAplicadoCents = $movimientoId > 0
                ? ($esCredito ? $this->creditosAplicadosDesde($movimientoId) : $this->creditosAplicadosAl($movimientoId))
                : 0;
            $asignadoCents = $pagoAsignadoCents + $creditoAplicadoCents;
            $asignado = $asignadoCents / 100;
            if ($esCredito) {
                $pendiente = max(0, $total - $creditoAplicadoCents / 100);
                $estado = $pendiente > 0 ? 'Crédito pendiente' : 'Imputada';
            } else {
                $pendiente = max(0, round($total - $asignado, 2));
                if ($pendiente <= 0) {
                    $estado = 'Pagada';
                    $pendiente = 0;
                } elseif ($asignado > 0) {
                    $estado = 'Parcial';
                } else {
                    $estado = 'Pendiente';
                }
            }
            $cronograma = $esCredito ? [] : Plazo::cronograma($c);
            $ultima = end($cronograma);
            $vencidoCents = $esCredito ? 0 : $this->vencidoPorCronograma($cronograma, min((int)round($total * 100), max(0, $asignadoCents)), date('Y-m-d'));
            $out[] = [
                'id' => (int)$c['id'],
                'tipo' => (string)($c['tipo'] ?? ''),
                'punto_venta' => (string)($c['punto_venta'] ?? ''),
                'numero_desde' => (string)($c['numero_desde'] ?? ''),
                'fecha' => $c['fecha'],
                'imp_total' => $total,
                'cronograma' => $cronograma,
                'vencimiento' => ($ultima['fecha'] ?? null) ?: null,
                'estado' => $estado,
                'pendiente' => $pendiente,
                'es_credito' => $esCredito,
                'movimiento_id' => $movimientoId,
                'vencido_cents' => $vencidoCents,
                'vencido' => $vencidoCents / 100,
            ];
        }
        if ($proveedorId !== null) {
            $adjustments = $pdo->prepare("SELECT id, monto_cents, concepto, created_at, tipo
                FROM ctacte_proveedor_movimientos
                WHERE proveedor_id=:p AND tipo IN ('debito', 'credito') AND origen='ajuste'
                ORDER BY created_at ASC, id ASC");
            $adjustments->execute([':p' => $proveedorId]);
            foreach ($adjustments->fetchAll() ?: [] as $adjustment) {
                $movementId = (int)$adjustment['id'];
                $totalCents = max(0, (int)$adjustment['monto_cents']);
                $isCredit = (string)$adjustment['tipo'] === 'credito';
                $creditApplicationCents = $isCredit ? $this->creditosAplicadosDesde($movementId) : $this->creditosAplicadosAl($movementId);
                $paymentAssignedCents = $isCredit ? 0 : min($totalCents, $opRepo->totalAsignadoAjuste($movementId));
                $assignedCents = $paymentAssignedCents + $creditApplicationCents;
                $pendingCents = max(0, $totalCents - $assignedCents);
                $state = $isCredit ? ($pendingCents > 0 ? 'Crédito pendiente' : 'Imputada') : ($pendingCents <= 0 ? 'Pagada' : ($assignedCents > 0 ? 'Parcial' : 'Pendiente'));
                $out[] = [
                    'id' => $movementId,
                    'tipo' => $isCredit ? 'Ajuste crédito' : 'Ajuste débito',
                    'punto_venta' => '',
                    'numero_desde' => (string)$movementId,
                    'fecha' => $adjustment['created_at'],
                    'imp_total' => $totalCents / 100,
                    'cronograma' => [],
                    'vencimiento' => null,
                    'estado' => $state,
                    'pendiente' => $pendingCents / 100,
                    'es_credito' => $isCredit,
                    'es_ajuste' => true,
                    'movimiento_id' => $movementId,
                    'concepto' => (string)($adjustment['concepto'] ?? ''),
                    'vencido_cents' => 0,
                    'vencido' => 0,
                ];
            }

            $opCredits = $pdo->prepare("SELECT m.id, m.origen_id, m.monto_cents, m.concepto, m.created_at, o.codigo
                FROM ctacte_proveedor_movimientos m
                INNER JOIN ordenes_pago o ON o.id=m.origen_id AND o.estado='pagada' AND o.proveedor_id=m.proveedor_id
                WHERE m.proveedor_id=:p AND m.tipo='credito' AND m.origen='op'
                ORDER BY m.created_at ASC, m.id ASC");
            $opCredits->execute([':p' => $proveedorId]);
            foreach ($opCredits->fetchAll() ?: [] as $opCredit) {
                $movementId = (int)$opCredit['id'];
                $orderId = (int)$opCredit['origen_id'];
                $totalCents = max(0, (int)$opCredit['monto_cents']);
                $assignedCents = (new OrdenPagoRepo())->totalAsignadoOrdenPagoCompra($orderId, $proveedorId);
                $appliedCents = $this->creditosAplicadosDesde($movementId);
                $pendingCents = max(0, $totalCents - $assignedCents - $appliedCents);
                if ($pendingCents <= 0) continue;
                $out[] = [
                    'id' => $movementId,
                    'tipo' => 'Pago OP',
                    'punto_venta' => '',
                    'numero_desde' => '',
                    'fecha' => $opCredit['created_at'],
                    'imp_total' => $pendingCents / 100,
                    'cronograma' => [],
                    'vencimiento' => null,
                    'estado' => 'Crédito pendiente',
                    'pendiente' => $pendingCents / 100,
                    'es_credito' => true,
                    'es_op_credito' => true,
                    'movimiento_id' => $movementId,
                    'orden_pago_id' => $orderId,
                    'codigo' => (string)($opCredit['codigo'] ?? ''),
                    'concepto' => (string)($opCredit['concepto'] ?? ''),
                    'vencido_cents' => 0,
                    'vencido' => 0,
                ];
            }
        }
        usort($out, static function (array $a, array $b): int {
            $dueA = (string)($a['vencimiento'] ?? '');
            $dueB = (string)($b['vencimiento'] ?? '');
            if ($dueA !== $dueB) {
                if ($dueA === '') return 1;
                if ($dueB === '') return -1;
                return strcmp($dueA, $dueB);
            }

            $documentA = trim((string)($a['tipo'] ?? '') . ' ' . (string)($a['punto_venta'] ?? '') . '-' . (string)($a['numero_desde'] ?? ''));
            $documentB = trim((string)($b['tipo'] ?? '') . ' ' . (string)($b['punto_venta'] ?? '') . '-' . (string)($b['numero_desde'] ?? ''));
            $byDocument = strnatcasecmp($documentA, $documentB);
            return $byDocument !== 0 ? $byDocument : ((int)$a['id'] <=> (int)$b['id']);
        });
        return $out;
    }

    private function razonProveedor(\PDO $pdo, ?int $idprovee, string $cuit): string
    {
        if ($idprovee !== null && $idprovee > 0) {
            $st = $pdo->prepare('SELECT razon FROM proveedo WHERE idprovee = :i LIMIT 1');
            $st->execute([':i' => $idprovee]);
            $r = trim((string)($st->fetchColumn() ?: ''));
            if ($r !== '') {
                return $r;
            }
        }
        $cuit = (string)preg_replace('/\D/', '', $cuit);
        if ($cuit !== '' && $cuit !== '0') {
            $st = $pdo->prepare('SELECT razon FROM proveedo WHERE cuit = :c LIMIT 1');
            $st->execute([':c' => $cuit]);
            $r = trim((string)($st->fetchColumn() ?: ''));
            if ($r !== '') {
                return $r;
            }
        }
        return '';
    }
}
