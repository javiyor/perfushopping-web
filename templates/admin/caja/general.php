<?php
use Perfushopping\Web\Support\Format;
$movimientos = $movimientos ?? [];
$totales = $totales ?? ['total_ingresos' => 0, 'total_egresos' => 0];
$totalesControl = $totalesControl ?? ['ing_controlado' => 0, 'ing_no_controlado' => 0, 'egr_controlado' => 0, 'egr_no_controlado' => 0];
$pasajeNoControlado = (int)($pasajeNoControlado ?? 0);
$cierres = $cierres ?? [];
$gastosPorForma = $gastosPorForma ?? [];
$saldo = (int)($saldo ?? 0);
$tipo = (string)($tipo ?? '');
$desde = (string)($desde ?? '');
$hasta = (string)($hasta ?? '');
$q = (string)($q ?? '');
$filterActionParams = array_filter([
    'tipo' => $tipo,
    'desde' => $desde,
    'hasta' => $hasta,
    'q' => $q,
], static fn(string $value): bool => $value !== '');
$filterActionSuffix = $filterActionParams ? '?' . http_build_query($filterActionParams) : '';
?>
<div class="d-flex justify-content-between align-items-start mb-3">
    <div>
        <h4 class="fw-bold mb-1">Caja General</h4>
        <p class="text-muted small">Movimientos globales de dinero — ingresos y egresos</p>
    </div>
    <div class="d-flex gap-2">
        <a class="btn btn-outline-primary btn-sm" href="/admin/movimientos-bancarios"><i class="bi bi-arrow-left-right"></i> Movimientos bancarios</a>
        <a class="btn btn-outline-secondary btn-sm" href="/admin/caja">Volver a Caja</a>
    </div>
</div>

<div class="modal fade" id="modalEditarMovimientoGeneral" tabindex="-1" aria-labelledby="modalEditarMovimientoGeneralLabel" aria-hidden="true">
    <div class="modal-dialog">
        <form method="post" action="/admin/caja/general/editar<?= htmlspecialchars($filterActionSuffix) ?>" class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="modalEditarMovimientoGeneralLabel">Modificar movimiento de Caja General</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>
            <div class="modal-body">
                <input type="hidden" name="_csrf" value="<?= htmlspecialchars($csrf ?? '') ?>" />
                <input type="hidden" name="id" id="movimientoGeneralId" />
                <div class="mb-3">
                    <label class="form-label" for="movimientoGeneralConcepto">Concepto</label>
                    <input class="form-control" name="concepto" id="movimientoGeneralConcepto" maxlength="255" required />
                </div>
                <div>
                    <label class="form-label" for="movimientoGeneralMonto">Monto</label>
                    <div class="input-group"><span class="input-group-text">$</span><input class="form-control" name="monto" id="movimientoGeneralMonto" type="number" min="0.01" step="0.01" required /></div>
                </div>
                <div class="form-text mt-2">Solo se pueden modificar movimientos pendientes de control.</div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancelar</button>
                <button type="submit" class="btn btn-primary">Guardar cambios</button>
            </div>
        </form>
    </div>
</div>
<script>
(function(){
    const modal = document.getElementById('modalEditarMovimientoGeneral');
    modal.addEventListener('show.bs.modal', function(event){
        const trigger = event.relatedTarget;
        document.getElementById('movimientoGeneralId').value = trigger.dataset.id || '';
        document.getElementById('movimientoGeneralConcepto').value = trigger.dataset.concepto || '';
        document.getElementById('movimientoGeneralMonto').value = trigger.dataset.monto || '';
    });
})();
</script>

<div class="card shadow-sm mb-3">
    <div class="card-body py-2">
        <form method="get" action="/admin/caja/general" class="row g-2 align-items-end">
            <div class="col-auto">
                <label class="form-label small mb-1">Movimientos</label>
                <select class="form-select form-select-sm" name="tipo">
                    <option value="egreso" <?= $tipo === 'egreso' ? 'selected' : '' ?>>Egresos</option>
                    <option value="ingreso" <?= $tipo === 'ingreso' ? 'selected' : '' ?>>Ingresos</option>
                    <option value="todos" <?= $tipo === 'todos' ? 'selected' : '' ?>>Todos</option>
                </select>
            </div>
            <div class="col-auto">
                <label class="form-label small mb-1">Desde</label>
                <input class="form-control form-control-sm" name="desde" type="date" value="<?= htmlspecialchars($desde) ?>" />
            </div>
            <div class="col-auto">
                <label class="form-label small mb-1">Hasta</label>
                <input class="form-control form-control-sm" name="hasta" type="date" value="<?= htmlspecialchars($hasta) ?>" />
            </div>
            <div class="col">
                <label class="form-label small mb-1">Buscar movimiento</label>
                <input class="form-control form-control-sm" name="q" placeholder="Concepto u origen" value="<?= htmlspecialchars($q) ?>" />
            </div>
            <div class="col-auto">
                <button class="btn btn-outline-primary btn-sm" type="submit"><i class="bi bi-funnel"></i> Filtrar</button>
                <a class="btn btn-outline-secondary btn-sm" href="/admin/caja/general">Limpiar</a>
            </div>
        </form>
        <div class="form-text">Egresos se muestran por defecto. El filtro de tipo afecta solo a Movimientos; las fechas aplican también al resumen.</div>
    </div>
</div>

<section class="card shadow-sm mb-3">
    <div class="card-header bg-white fw-semibold">Resumen de cajas · ingresos, egresos y control</div>
    <div class="card-body">
<div class="row g-3 mb-3">
    <div class="col-6 col-md-3">
        <div class="card-dashboard text-center p-3">
            <div class="h5 fw-bold mb-0 text-success"><?= Format::moneyFromCents((int)$totales['total_ingresos']) ?></div>
            <div class="small text-muted">Total ingresos</div>
        </div>
    </div>
    <div class="col-6 col-md-3">
        <div class="card-dashboard text-center p-3">
            <div class="h5 fw-bold mb-0 text-danger"><?= Format::moneyFromCents((int)$totales['total_egresos']) ?></div>
            <div class="small text-muted">Total egresos (efectivo)</div>
        </div>
    </div>
    <div class="col-6 col-md-3">
        <div class="card-dashboard text-center p-3">
            <div class="h5 fw-bold mb-0 <?= $saldo < 0 ? 'text-danger' : 'text-primary' ?>"><?= Format::moneyFromCents($saldo) ?></div>
            <div class="small text-muted">Saldo actual</div>
        </div>
    </div>
    <div class="col-6 col-md-3">
        <div class="card-dashboard text-center p-3">
            <div class="h5 fw-bold mb-0 <?= $pasajeNoControlado > 0 ? 'text-warning' : 'text-muted' ?>"><?= Format::moneyFromCents($pasajeNoControlado) ?></div>
            <div class="small text-muted">Pasaje a Caja General no controlado</div>
        </div>
    </div>
</div>

<div class="row g-3 mb-3">
    <div class="col-6 col-md-3">
        <div class="card-dashboard text-center p-3">
            <div class="h5 fw-bold mb-0 text-success"><?= Format::moneyFromCents((int)$totalesControl['ing_controlado']) ?></div>
            <div class="small text-muted">Ingresos controlados</div>
        </div>
    </div>
    <div class="col-6 col-md-3">
        <div class="card-dashboard text-center p-3">
            <div class="h5 fw-bold mb-0 text-warning"><?= Format::moneyFromCents((int)$totalesControl['ing_no_controlado']) ?></div>
            <div class="small text-muted">Ingresos no controlados</div>
        </div>
    </div>
    <div class="col-6 col-md-3">
        <div class="card-dashboard text-center p-3">
            <div class="h5 fw-bold mb-0 text-success"><?= Format::moneyFromCents((int)$totalesControl['egr_controlado']) ?></div>
            <div class="small text-muted">Egresos controlados</div>
        </div>
    </div>
    <div class="col-6 col-md-3">
        <div class="card-dashboard text-center p-3">
            <div class="h5 fw-bold mb-0 text-warning"><?= Format::moneyFromCents((int)$totalesControl['egr_no_controlado']) ?></div>
            <div class="small text-muted">Egresos no controlados</div>
        </div>
    </div>
</div>
    </div>
</section>

<div class="card shadow-sm mb-3">
    <div class="card-header bg-white fw-semibold d-flex justify-content-between align-items-center">
        <span>Resumen de cajas</span>
        <span class="badge bg-secondary"><?= count($cierres) ?> cierre(s)</span>
    </div>
    <div class="table-responsive" style="max-height:700px;overflow-y:auto">
        <table class="table table-sm mb-0" style="font-size:.8rem">
            <thead>
                <tr>
                    <th>Fecha</th>
                    <th>Caja</th>
                    <th class="text-end">Ingr. efectivo</th>
                    <th class="text-end">Ingr. tarjeta</th>
                    <th class="text-end">Ingr. transferencia</th>
                        <th class="text-end">Total</th>
                        <th class="text-end">Pasaje a Caja Gral</th>
                        <th class="text-end">Dif.</th>
                        <th>Control</th>
                        <th></th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (!$cierres): ?>
                        <tr><td colspan="10" class="text-muted text-center">Sin cierres de caja en el período</td></tr>
                <?php else: ?>
                    <?php foreach ($cierres as $c): ?>
                        <?php $rs = $c['resumen'] ?? ['efectivo' => 0, 'tarjeta' => 0, 'transferencia' => 0, 'total' => 0]; ?>
                        <?php $fh = strtotime($c['updated_at'] ?? $c['created_at'] ?? ''); ?>
                        <tr>
                            <td><?= $fh ? date('d/m/Y H:i', $fh) : htmlspecialchars((string)($c['fecha'] ?? '')) ?></td>
                            <td>Caja #<?= (int)($c['id'] ?? 0) ?> · <?= htmlspecialchars((string)($c['sucursal_nombre'] ?? '')) ?> (<?= htmlspecialchars((string)($c['turno'] ?? '')) ?>) · PV <?= (int)($c['pto_vta'] ?? 0) ?: '—' ?></td>
                            <td class="text-end text-success"><?= Format::moneyFromCents((int)$rs['efectivo']) ?></td>
                            <td class="text-end text-success"><?= Format::moneyFromCents((int)$rs['tarjeta']) ?></td>
                            <td class="text-end text-success"><?= Format::moneyFromCents((int)$rs['transferencia']) ?></td>
                            <td class="text-end fw-bold"><?= Format::moneyFromCents((int)$rs['total']) ?></td>
                            <td class="text-end <?= (int)($c['monto_retirado_cents'] ?? 0) > 0 ? 'fw-bold text-warning' : 'text-muted' ?>"><?= Format::moneyFromCents((int)($c['monto_retirado_cents'] ?? 0)) ?></td>
                            <td class="text-end"><?= (!empty($c['con_diferencia']) || (int)($c['diferencia_cents'] ?? 0) !== 0) ? '<span class="badge bg-warning text-dark">con dif ' . Format::moneyFromCents((int)($c['diferencia_cents'] ?? 0)) . '</span>' : '<span class="text-muted">—</span>' ?></td>
                            <td>
                                <?php if (!empty($c['controlado_por'])): ?>
                                    <span class="badge bg-success"><i class="bi bi-check-lg"></i> OK</span>
                                    <div class="small text-muted"><?= htmlspecialchars((string)($c['controlado_por_nombre'] ?? '')) ?></div>
                                <?php else: ?>
                                    <span class="badge bg-warning text-dark">Pendiente</span>
                                <?php endif; ?>
                            </td>
                            <td class="text-nowrap">
                                <a class="btn btn-outline-primary btn-sm py-0 px-1" title="Imprimir resumen de cierre" href="/admin/caja/cierre/imprimir?id=<?= (int)($c['id'] ?? 0) ?>" target="_blank"><i class="bi bi-printer"></i></a>
                                <form method="post" action="/admin/caja/cierre/controlar<?= htmlspecialchars($filterActionSuffix) ?>" style="display:inline">
                                    <input type="hidden" name="_csrf" value="<?= htmlspecialchars($csrf ?? '') ?>" />
                                    <input type="hidden" name="id" value="<?= (int)($c['id'] ?? 0) ?>" />
                                    <?php if (!empty($c['controlado_por'])): ?>
                                        <input type="hidden" name="accion" value="descontrolar" />
                                        <button class="btn btn-outline-warning btn-sm py-0 px-1" title="Descontrolar"><i class="bi bi-x-lg"></i></button>
                                    <?php else: ?>
                                        <input type="hidden" name="accion" value="controlar" />
                                        <button class="btn btn-outline-success btn-sm py-0 px-1" title="Imputar como correcto"><i class="bi bi-check-lg"></i></button>
                                    <?php endif; ?>
                                </form>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<?php if ($gastosPorForma): ?>
<div class="card shadow-sm mb-3">
    <div class="card-header bg-white fw-semibold">Gastos en efectivo de caja general por forma de pago</div>
    <div class="table-responsive">
        <table class="table table-sm mb-0">
            <thead>
                <tr>
                    <th>Forma de pago</th>
                    <th class="text-center">Cantidad</th>
                    <th class="text-end">Total</th>
                </tr>
            </thead>
            <tbody>
                <?php $tg = 0; foreach ($gastosPorForma as $g): $tg += (int)($g['total'] ?? 0); ?>
                    <tr>
                        <td><span class="badge bg-light text-dark border"><?= htmlspecialchars((string)($g['forma_pago'] ?? '')) ?></span></td>
                        <td class="text-center"><?= (int)($g['cantidad'] ?? 0) ?></td>
                        <td class="text-end fw-bold"><?= Format::moneyFromCents((int)($g['total'] ?? 0)) ?></td>
                    </tr>
                <?php endforeach; ?>
                <tr class="table-light">
                    <td class="fw-bold" colspan="2">Total gastos caja general</td>
                    <td class="text-end fw-bold"><?= Format::moneyFromCents($tg) ?></td>
                </tr>
            </tbody>
        </table>
    </div>
</div>
<?php endif; ?>

<div class="row g-3">
    <div class="col-lg-4">
        <div class="card shadow-sm mb-3">
            <div class="card-header bg-white fw-semibold">Nuevo movimiento directo</div>
            <div class="card-body">
                <form method="post" action="/admin/caja/general/guardar<?= htmlspecialchars($filterActionSuffix) ?>">
                    <input type="hidden" name="_csrf" value="<?= htmlspecialchars($csrf ?? '') ?>" />

                    <div class="mb-3">
                        <label class="form-label small fw-semibold">Tipo</label>
                        <select class="form-select" name="tipo" required>
                            <option value="ingreso">Ingreso</option>
                            <option value="egreso">Egreso</option>
                        </select>
                    </div>

                    <div class="mb-3">
                        <label class="form-label small fw-semibold">Concepto</label>
                        <input class="form-control" name="concepto" required placeholder="Ej: Gasto general, depósito..." />
                    </div>

                    <div class="mb-3">
                        <label class="form-label small fw-semibold">Monto</label>
                        <div class="input-group">
                            <span class="input-group-text">$</span>
                            <input class="form-control" name="monto_cents" type="number" required min="0.01" step="0.01" />
                        </div>
                        <div class="form-text">En pesos (ej: 200 = $200,00)</div>
                    </div>

                    <button class="btn btn-accent" type="submit"><i class="bi bi-check-lg"></i> Registrar</button>
                </form>
            </div>
        </div>

        <div class="card shadow-sm mb-3">
            <div class="card-header bg-white fw-semibold">Transferencia banco ↔ caja</div>
            <div class="card-body">
                <form method="post" action="/admin/caja/general/transferir<?= htmlspecialchars($filterActionSuffix) ?>">
                    <input type="hidden" name="_csrf" value="<?= htmlspecialchars($csrf ?? '') ?>" />

                    <div class="mb-3">
                        <label class="form-label small fw-semibold">Dirección</label>
                        <select class="form-select" name="direccion" required>
                            <option value="caja_a_banco">Caja general → Banco</option>
                            <option value="banco_a_caja">Banco → Caja general</option>
                        </select>
                    </div>

                    <div class="mb-3">
                        <label class="form-label small fw-semibold">Cuenta bancaria</label>
                        <select class="form-select" name="banco_cuenta_id" required>
                            <option value="">— Seleccionar —</option>
                            <?php foreach (($bancos ?? []) as $b): ?>
                                <option value="<?= (int)($b['id'] ?? 0) ?>"><?= htmlspecialchars((string)(($b['banco'] ?? '') . ' ' . ($b['numero_cuenta'] ?? ''))) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="mb-3">
                        <label class="form-label small fw-semibold">Concepto</label>
                        <input class="form-control" name="concepto" placeholder="Ej: Depósito de caja general..." />
                    </div>

                    <div class="mb-3">
                        <label class="form-label small fw-semibold">Monto</label>
                        <div class="input-group">
                            <span class="input-group-text">$</span>
                            <input class="form-control" name="monto_cents" type="number" required min="0.01" step="0.01" />
                        </div>
                        <div class="form-text">En pesos (ej: 200 = $200,00). Valida fondos en ambos sentidos.</div>
                    </div>

                    <button class="btn btn-accent" type="submit"><i class="bi bi-arrow-left-right"></i> Transferir</button>
                </form>
            </div>
        </div>

    </div>

    <div class="col-lg-8">
        <div class="card shadow-sm">
            <div class="card-header bg-white fw-semibold d-flex justify-content-between align-items-center">
                <span>Movimientos</span>
                <span class="badge bg-secondary"><?= count($movimientos) ?> registro(s)</span>
            </div>
            <div class="table-responsive" style="max-height:500px;overflow-y:auto">
                <table class="table table-sm mb-0">
                    <thead>
                        <tr>
                            <th>Fecha</th>
                            <th>Tipo</th>
                            <th>Origen</th>
                            <th>Concepto</th>
                            <th class="text-end">Monto</th>
                            <th>Controlado</th>
                            <th>Acción</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (!$movimientos): ?>
                            <tr><td colspan="7" class="text-muted text-center">Sin movimientos</td></tr>
                        <?php else: ?>
                            <?php foreach ($movimientos as $m): ?>
                                <?php $origenLabels = ['cierre_caja'=>'Cierre caja','directo'=>'Directo','gasto'=>'Gasto','deposito_banco'=>'Depósito banco','retiro_banco'=>'Retiro banco','envio'=>'Envío']; ?>
                                <?php $movimientoControlado = !empty($m['controlado']) || !empty($m['controlado_resumen']); ?>
                                <tr>
                                    <td class="small"><?= date('d/m/Y H:i', strtotime($m['created_at'] ?? '')) ?></td>
                                    <td><span class="badge bg-<?= $m['tipo'] === 'ingreso' ? 'success' : 'danger' ?>"><?= htmlspecialchars($m['tipo']) ?></span></td>
                                    <td class="small"><?= htmlspecialchars($origenLabels[$m['origen'] ?? ''] ?? $m['origen'] ?? '-') ?></td>
                                    <td><?= htmlspecialchars((string)($m['concepto'] ?? '')) ?></td>
                                    <td class="text-end fw-bold"><?= Format::moneyFromCents((int)($m['monto_cents'] ?? 0)) ?></td>
                                    <td>
                                        <?php if ($movimientoControlado): ?>
                                            <span class="badge bg-success"><i class="bi bi-check-lg"></i> Controlado</span>
                                            <div class="small text-muted"><?= htmlspecialchars((string)($m['controlado_por_nombre'] ?? '')) ?></div>
                                        <?php else: ?>
                                            <span class="badge bg-warning text-dark">Pendiente</span>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <?php if (!$movimientoControlado): ?>
                                            <button class="btn btn-outline-primary btn-sm" type="button" title="Modificar" data-bs-toggle="modal" data-bs-target="#modalEditarMovimientoGeneral" data-id="<?= (int)$m['id'] ?>" data-concepto="<?= htmlspecialchars((string)($m['concepto'] ?? ''), ENT_QUOTES) ?>" data-monto="<?= number_format(((int)($m['monto_cents'] ?? 0)) / 100, 2, '.', '') ?>"><i class="bi bi-pencil"></i></button>
                                            <form method="post" action="/admin/caja/general/controlar<?= htmlspecialchars($filterActionSuffix) ?>" style="display:inline">
                                                <input type="hidden" name="_csrf" value="<?= htmlspecialchars($csrf ?? '') ?>" />
                                                <input type="hidden" name="id" value="<?= (int)$m['id'] ?>" />
                                                <input type="hidden" name="accion" value="controlar" />
                                                <button class="btn btn-outline-success btn-sm" title="Controlar"><i class="bi bi-check-lg"></i></button>
                                            </form>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>
