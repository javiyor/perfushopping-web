<style>
    @page { size: A4 portrait; margin: 10mm; }
    @media print {
        .sidebar, .sidebar-backdrop, .topbar, .screen-controls, .flash-msg { display: none !important; }
        .main-content { width: 100% !important; margin: 0 !important; }
        .content-wrap { padding: 0 !important; margin: 0 !important; }
        .liquidaciones-card { border: 0 !important; box-shadow: none !important; }
        .liquidaciones-card .card-body { padding: 0 !important; }
        .liquidaciones-table { width: 100%; font-size: 9px; }
        .liquidaciones-table th, .liquidaciones-table td { padding: 4px 5px; }
        .liquidaciones-table th:last-child, .liquidaciones-table td:last-child { display: none !important; }
        .badge { color: #111 !important; border: 1px solid #777; background: #fff !important; }
    }
</style>

<div class="d-flex justify-content-between align-items-start mb-3">
    <div>
        <h4 class="fw-bold mb-1">Liquidaciones</h4>
        <p class="text-muted small screen-controls">Historial de sueldos liquidados</p>
    </div>
    <div class="d-flex gap-2 screen-controls">
        <form method="get" class="d-flex gap-2 align-items-center">
            <input class="form-control form-control-sm" type="text" name="periodo" value="<?= htmlspecialchars($periodo) ?>" placeholder="YYYY-MM o YYYY-S1" style="width:170px" />
            <button class="btn btn-outline-secondary btn-sm" type="submit">Filtrar</button>
            <a class="btn btn-accent btn-sm" href="/admin/empleados/liquidar"><i class="bi bi-calculator"></i> Nueva liquidación</a>
        </form>
        <button class="btn btn-outline-primary btn-sm" type="button" onclick="window.print()"><i class="bi bi-printer"></i> Imprimir listado</button>
    </div>
</div>

<div class="card shadow-sm liquidaciones-card">
    <div class="card-body p-0">
        <div class="table-responsive">
        <table class="table table-sm mb-0 liquidaciones-table">
            <thead>
                <tr>
                    <th>Período</th>
                    <th>Empleado</th>
                    <th class="text-end">Sueldo base</th>
                    <th class="text-end">Horas</th>
                    <th class="text-end">Comisión</th>
                    <th class="text-end">Total</th>
                    <th>Estado</th>
                    <th>Fecha</th>
                    <th></th>
                </tr>
            </thead>
            <tbody>
                <?php if (!$list): ?>
                <tr><td colspan="9" class="text-muted text-center py-3">Sin liquidaciones.</td></tr>
                <?php endif; ?>
                <?php foreach ($list as $liq): ?>
                <?php $detalleLiquidacion = json_decode((string)($liq['detalle'] ?? ''), true); if (!is_array($detalleLiquidacion)) $detalleLiquidacion = []; $esSac = ($detalleLiquidacion['tipo_liquidacion'] ?? '') === 'sac'; ?>
                <?php $formasPagoTexto = ''; if (!empty($detalleLiquidacion['pagos']) && is_array($detalleLiquidacion['pagos'])) { $formas = []; foreach ($detalleLiquidacion['pagos'] as $pago) { $forma = ($pago['forma_pago'] ?? '') === 'transferencia' ? 'Transferencia' : 'Efectivo'; if (($pago['forma_pago'] ?? '') === 'transferencia' && !empty($pago['banco_nombre'])) $forma .= ' · ' . (string)$pago['banco_nombre']; $formas[] = $forma; } $formasPagoTexto = implode(' + ', $formas); } elseif (!empty($detalleLiquidacion['forma_pago'])) { $formasPagoTexto = $detalleLiquidacion['forma_pago'] === 'transferencia' ? 'Transferencia' : ($detalleLiquidacion['forma_pago'] === 'mixto' ? 'Pago dividido' : 'Efectivo'); if ($detalleLiquidacion['forma_pago'] === 'transferencia' && !empty($detalleLiquidacion['banco_nombre'])) $formasPagoTexto .= ' · ' . (string)$detalleLiquidacion['banco_nombre']; } ?>
                <tr>
                    <td class="fw-semibold"><?= htmlspecialchars($liq['periodo'] ?? '') ?><?php if ($esSac): ?><br /><span class="badge bg-info text-dark">SAC</span><?php endif; ?></td>
                    <td><?= htmlspecialchars($liq['nombre'] ?? $liq['username'] ?? '') ?></td>
                    <td class="text-end"><?= \Perfushopping\Web\Support\Format::moneyFromCents((int)($liq['sueldo_base_cents'] ?? 0)) ?></td>
                    <td class="text-end"><?= \Perfushopping\Web\Support\Format::moneyFromCents((int)($liq['horas_cents'] ?? 0)) ?></td>
                    <td class="text-end"><?= \Perfushopping\Web\Support\Format::moneyFromCents((int)($liq['comision_cents'] ?? 0)) ?></td>
                    <td class="text-end fw-bold"><?= \Perfushopping\Web\Support\Format::moneyFromCents((int)($liq['total_cents'] ?? 0)) ?></td>
                    <td>
                        <span class="badge bg-<?= $liq['estado'] === 'pagada' ? 'success' : ($liq['estado'] === 'anulada' ? 'secondary' : 'warning') ?>">
                            <?= htmlspecialchars($liq['estado'] ?? '') ?>
                        </span>
                        <?php if ($liq['estado'] === 'pagada' && $formasPagoTexto !== ''): ?>
                        <div class="small text-muted mt-1">
                            <?= htmlspecialchars($formasPagoTexto) ?>
                        </div>
                        <?php endif; ?>
                    </td>
                    <td class="small text-muted"><?= htmlspecialchars(substr($liq['created_at'] ?? '', 0, 10)) ?></td>
                    <td class="text-end">
                        <a class="btn btn-sm btn-outline-primary py-0 px-1" href="/admin/empleados/liquidaciones/<?= (int)$liq['id'] ?>/imprimir" target="_blank" title="<?= $esSac ? 'Imprimir recibo de SAC' : 'Imprimir recibo de sueldo' ?>"><i class="bi bi-printer"></i></a>
                        <?php if ($liq['estado'] === 'calculada'): ?>
                        <button class="btn btn-sm btn-outline-success py-0 px-1" type="button" data-bs-toggle="modal" data-bs-target="#modalPagarLiquidacion" data-liquidacion-id="<?= (int)$liq['id'] ?>" data-liquidacion-empleado="<?= htmlspecialchars($liq['nombre'] ?? $liq['username'] ?? '', ENT_QUOTES) ?>" title="Pagar"><i class="bi bi-check-lg"></i></button>
                        <form method="post" action="/admin/empleados/liquidaciones/anular" style="display:inline">
                            <input type="hidden" name="_csrf" value="<?= htmlspecialchars($csrf ?? '') ?>" />
                            <input type="hidden" name="id" value="<?= (int)$liq['id'] ?>" />
                            <button class="btn btn-sm btn-outline-secondary py-0 px-1" onclick="return confirm('Anular esta liquidación?')" title="Anular"><i class="bi bi-x-lg"></i></button>
                        </form>
                        <?php endif; ?>
                        <?php if ($liq['estado'] === 'anulada'): ?>
                        <form method="post" action="/admin/empleados/liquidaciones/eliminar" style="display:inline">
                            <input type="hidden" name="_csrf" value="<?= htmlspecialchars($csrf ?? '') ?>" />
                            <input type="hidden" name="id" value="<?= (int)$liq['id'] ?>" />
                            <button class="btn btn-sm btn-outline-danger py-0 px-1" onclick="return confirm('Eliminar definitivamente esta liquidación anulada?')" title="Eliminar liquidación anulada"><i class="bi bi-trash"></i></button>
                        </form>
                        <?php endif; ?>
                    </td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
        </div>
    </div>
</div>

<div class="modal fade" id="modalPagarLiquidacion" tabindex="-1" aria-labelledby="modalPagarLiquidacionLabel" aria-hidden="true">
    <div class="modal-dialog">
        <form method="post" action="/admin/empleados/liquidaciones/pagar" class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="modalPagarLiquidacionLabel">Registrar pago de liquidación</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>
            <div class="modal-body">
                <input type="hidden" name="_csrf" value="<?= htmlspecialchars($csrf ?? '') ?>" />
                <input type="hidden" name="id" id="liquidacionPagoId" value="" />
                <p class="small text-muted" id="liquidacionPagoEmpleado"></p>
                <label class="form-label" for="formaPagoLiquidacion">Forma de pago</label>
                <select class="form-select" name="forma_pago" id="formaPagoLiquidacion" required>
                    <option value="efectivo">Efectivo</option>
                    <option value="transferencia" <?= empty($bancos) ? 'disabled' : '' ?>>Transferencia bancaria</option>
                </select>
                <div class="mt-3" id="bancoLiquidacionWrap" style="display:none">
                    <label class="form-label" for="bancoCuentaLiquidacion">Cuenta bancaria</label>
                    <select class="form-select" name="banco_cuenta_id" id="bancoCuentaLiquidacion">
                        <option value="">— Seleccionar banco —</option>
                        <?php foreach (($bancos ?? []) as $banco): ?>
                        <option value="<?= (int)$banco['id'] ?>"><?= htmlspecialchars((string)$banco['banco']) ?><?= !empty($banco['numero_cuenta']) ? ' · ' . htmlspecialchars((string)$banco['numero_cuenta']) : '' ?><?= !empty($banco['cbu']) ? ' · CBU ' . htmlspecialchars((string)$banco['cbu']) : '' ?></option>
                        <?php endforeach; ?>
                    </select>
                    <?php if (empty($bancos)): ?><div class="form-text text-danger">No hay cuentas bancarias activas para seleccionar.</div><?php endif; ?>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancelar</button>
                <button type="submit" class="btn btn-success">Confirmar pago</button>
            </div>
        </form>
    </div>
</div>
<script>
(function(){
    const modal = document.getElementById('modalPagarLiquidacion');
    const forma = document.getElementById('formaPagoLiquidacion');
    const bancoWrap = document.getElementById('bancoLiquidacionWrap');
    const banco = document.getElementById('bancoCuentaLiquidacion');
    const syncForma = function(){
        const transferencia = forma.value === 'transferencia';
        bancoWrap.style.display = transferencia ? '' : 'none';
        banco.required = transferencia;
        if (!transferencia) banco.value = '';
    };
    forma.addEventListener('change', syncForma);
    modal.addEventListener('show.bs.modal', function(event){
        const trigger = event.relatedTarget;
        document.getElementById('liquidacionPagoId').value = trigger.dataset.liquidacionId || '';
        document.getElementById('liquidacionPagoEmpleado').textContent = trigger.dataset.liquidacionEmpleado || '';
        forma.value = 'efectivo';
        banco.value = '';
        syncForma();
    });
})();
</script>
