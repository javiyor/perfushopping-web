<div class="d-flex justify-content-between align-items-start mb-3">
    <div>
        <h4 class="fw-bold mb-1"><?= ($tipoLiquidacion ?? 'sueldo') === 'sac' ? 'Liquidar SAC (aguinaldo)' : 'Liquidar sueldo' ?></h4>
        <p class="text-muted small"><?= ($tipoLiquidacion ?? 'sueldo') === 'sac' ? 'El cálculo sugerido es la mitad del mayor sueldo bruto registrado en el semestre.' : 'Calculá sueldo + horas + comisiones por período' ?></p>
    </div>
    <a class="btn btn-outline-secondary btn-sm" href="/admin/empleados/liquidaciones">Ver liquidaciones</a>
</div>

<div class="card shadow-sm mb-3">
    <div class="card-body">
        <form method="get" class="row g-2 align-items-end">
            <div class="col-auto">
                <label class="form-label small">Tipo de liquidación</label>
                <select class="form-select form-select-sm" name="tipo_liquidacion" onchange="this.form.submit()">
                    <option value="sueldo" <?= ($tipoLiquidacion ?? 'sueldo') === 'sueldo' ? 'selected' : '' ?>>Sueldo mensual</option>
                    <option value="sac" <?= ($tipoLiquidacion ?? 'sueldo') === 'sac' ? 'selected' : '' ?>>SAC (aguinaldo)</option>
                </select>
            </div>
            <div class="col-auto">
                <label class="form-label small">Vendedor</label>
                <select class="form-select form-select-sm" name="vendedor_id" onchange="this.form.submit()">
                    <option value="">— Seleccionar —</option>
                    <?php foreach ($vendedores as $v): ?>
                    <option value="<?= (int)$v['id'] ?>" <?= (int)$v['id'] === $vendedorId ? 'selected' : '' ?>>
                        <?= htmlspecialchars($v['nombre'] ?? $v['username'] ?? '') ?>
                    </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-auto">
                <label class="form-label small">Período</label>
                <?php if (($tipoLiquidacion ?? 'sueldo') === 'sac'): ?>
                <select class="form-select form-select-sm" name="periodo" onchange="this.form.submit()">
                    <?php for ($year = (int)date('Y'); $year >= (int)date('Y') - 5; $year--): ?>
                        <?php foreach ([1, 2] as $semestre): $opcionPeriodo = $year . '-S' . $semestre; ?>
                        <option value="<?= htmlspecialchars($opcionPeriodo) ?>" <?= $periodo === $opcionPeriodo ? 'selected' : '' ?>><?= $semestre ?>° semestre <?= $year ?></option>
                        <?php endforeach; ?>
                    <?php endfor; ?>
                </select>
                <?php else: ?>
                <input class="form-control form-control-sm" type="month" name="periodo" value="<?= htmlspecialchars($periodo) ?>" onchange="this.form.submit()" />
                <?php endif; ?>
            </div>
            <?php if ($vendedorId > 0 && $config && ($tipoLiquidacion ?? 'sueldo') !== 'sac'): ?>
            <div class="col-auto">
                <label class="form-label small">Gastos desde</label>
                <input class="form-control form-control-sm" type="date" name="gastos_desde" value="<?= htmlspecialchars($gastosDesde ?? '') ?>" required />
            </div>
            <div class="col-auto">
                <label class="form-label small">Gastos hasta</label>
                <input class="form-control form-control-sm" type="date" name="gastos_hasta" value="<?= htmlspecialchars($gastosHasta ?? '') ?>" required />
            </div>
            <div class="col-auto"><button class="btn btn-outline-secondary btn-sm" type="submit">Aplicar período de gastos</button></div>
            <?php endif; ?>
        </form>
    </div>
</div>

<?php if ($vendedorId > 0 && $config && $resultado): ?>
<form method="post" action="/admin/empleados/liquidar/guardar" id="liquidacionForm">
    <input type="hidden" name="_csrf" value="<?= htmlspecialchars($csrf ?? '') ?>" />
    <input type="hidden" name="vendedor_id" value="<?= $vendedorId ?>" />
    <input type="hidden" name="tipo_liquidacion" value="<?= htmlspecialchars($tipoLiquidacion ?? 'sueldo') ?>" />
    <input type="hidden" name="periodo" value="<?= htmlspecialchars($periodo) ?>" />
    <input type="hidden" name="gastos_desde" value="<?= htmlspecialchars($gastosDesde ?? '') ?>" />
    <input type="hidden" name="gastos_hasta" value="<?= htmlspecialchars($gastosHasta ?? '') ?>" />
<?php if (($tipoLiquidacion ?? 'sueldo') !== 'sac' && !empty($notasLiquidacion)): ?>
    <div class="alert alert-warning mb-3" role="status">
        <div class="fw-semibold mb-2"><i class="bi bi-bell-fill"></i> Avisos para esta liquidación (<?= count($notasLiquidacion) ?>)</div>
        <?php foreach ($notasLiquidacion as $indiceAviso => $aviso): ?>
            <?php $tipoAviso = ['recordatorio' => 'Recordatorio', 'falta' => 'Falta', 'apercibimiento' => 'Apercibimiento', 'otro' => 'Otro'][$aviso['tipo']] ?? 'Otro'; ?>
            <div class="small <?= $indiceAviso > 0 ? 'mt-2 pt-2 border-top' : '' ?>">
                <strong><?= htmlspecialchars($tipoAviso) ?></strong> · <?= htmlspecialchars(date('d/m/Y', strtotime($aviso['fecha']))) ?><br />
                <?= nl2br(htmlspecialchars($aviso['nota'])) ?>
            </div>
        <?php endforeach; ?>
    </div>
<?php endif; ?>
<?php if (($tipoLiquidacion ?? 'sueldo') === 'sac'): ?>
<div class="row g-3">
    <div class="col-lg-7">
        <div class="card shadow-sm h-100">
            <div class="card-header bg-white fw-semibold">Cálculo del SAC</div>
            <div class="card-body">
                <p class="mb-2">Período semestral: <strong><?= htmlspecialchars($periodo) ?></strong></p>
                <p class="mb-2">Mayor sueldo bruto registrado en el semestre:</p>
                <div class="fs-4 fw-bold mb-2"><?= \Perfushopping\Web\Support\Format::moneyFromCents((int)($resultado['sac_mayor_sueldo_cents'] ?? 0)) ?></div>
                <?php if ((int)($resultado['sac_mayor_sueldo_cents'] ?? 0) <= 0): ?>
                <div class="alert alert-warning py-2 small">No hay liquidaciones de sueldo registradas para este semestre. El importe sugerido es $0; podés ingresar el importe correspondiente manualmente.</div>
                <?php endif; ?>
                <p class="text-muted small mb-0">Se toma el mayor sueldo mensual registrado (sueldo base + horas + comisiones), excluyendo liquidaciones anuladas y otros SAC. El importe sugerido es el 50%; podés modificarlo antes de guardar.</p>
            </div>
        </div>
    </div>
    <div class="col-lg-5">
        <div class="card shadow-sm">
            <div class="card-header bg-white fw-semibold">Liquidación SAC</div>
            <div class="card-body">
                <div class="small mb-3"><strong>Empleado:</strong> <?= htmlspecialchars($config['nombre'] ?? '') ?></div>
                <div class="small mb-3"><strong>Período:</strong> <?= htmlspecialchars($periodo) ?></div>
                <div class="mb-3">
                    <label class="form-label small fw-semibold" for="sacFecha">Fecha de liquidación/pago</label>
                    <input class="form-control form-control-sm" id="sacFecha" name="sac_fecha" type="date" required value="<?= htmlspecialchars(date('Y-m-d')) ?>" />
                </div>
                <label class="form-label fw-semibold" for="sacImporte">Importe a liquidar</label>
                <div class="input-group">
                    <span class="input-group-text">$</span>
                    <input class="form-control" id="sacImporte" name="sac_importe" type="number" min="0.01" step="0.01" required value="<?= number_format(((int)($resultado['sac_importe_calculado_cents'] ?? 0)) / 100, 2, '.', '') ?>" />
                </div>
                <div class="form-text">Importe sugerido (50%): <?= \Perfushopping\Web\Support\Format::moneyFromCents((int)($resultado['sac_importe_calculado_cents'] ?? 0)) ?></div>
                <div class="small text-muted mt-2">Cuenta contable del gasto:
                    <?php if (!empty($cuentaSueldo)): ?>
                        <strong><?= htmlspecialchars((string)$cuentaSueldo['nomcta'] . ' / ' . (string)$cuentaSueldo['nomcta1']) ?></strong>
                    <?php else: ?>
                        <strong class="text-danger">No hay cuenta de sueldo configurada</strong>
                    <?php endif; ?>
                </div>
                <hr />
                <div class="fw-semibold small mb-2">Formas de pago (podés dividir el total en dos)</div>
                <?php foreach ([0, 1] as $indicePago): ?>
                <div class="border rounded p-2 mb-2 sac-pago" data-indice="<?= $indicePago ?>">
                    <div class="small fw-semibold mb-2">Pago <?= $indicePago + 1 ?><?= $indicePago === 1 ? ' (opcional)' : '' ?></div>
                    <div class="row g-2">
                        <div class="col-sm-6">
                            <label class="form-label small mb-1">Forma</label>
                            <select class="form-select form-select-sm sac-pago-forma" name="sac_pagos[<?= $indicePago ?>][forma_pago]">
                                <option value="efectivo">Efectivo</option>
                                <option value="transferencia" <?= empty($bancos) ? 'disabled' : '' ?>>Transferencia</option>
                            </select>
                        </div>
                        <div class="col-sm-6">
                            <label class="form-label small mb-1">Importe</label>
                            <div class="input-group input-group-sm"><span class="input-group-text">$</span><input class="form-control sac-pago-monto" name="sac_pagos[<?= $indicePago ?>][monto]" type="number" min="0" step="0.01" <?= $indicePago === 0 ? 'required' : '' ?> value="<?= $indicePago === 0 ? number_format(((int)($resultado['total_cents'] ?? 0)) / 100, 2, '.', '') : '' ?>" /></div>
                        </div>
                        <div class="col-12 sac-pago-banco-wrap" style="display:none">
                            <label class="form-label small mb-1">Cuenta bancaria</label>
                            <select class="form-select form-select-sm sac-pago-banco" name="sac_pagos[<?= $indicePago ?>][banco_cuenta_id]">
                                <option value="">— Seleccionar banco —</option>
                                <?php foreach (($bancos ?? []) as $banco): ?>
                                <option value="<?= (int)$banco['id'] ?>"><?= htmlspecialchars((string)$banco['banco']) ?><?= !empty($banco['numero_cuenta']) ? ' · ' . htmlspecialchars((string)$banco['numero_cuenta']) : '' ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>
                </div>
                <?php endforeach; ?>
                <div class="small" id="sacPagosResumen"></div>
                <div class="d-flex justify-content-between fw-bold mt-3" style="font-size:20px">
                    <span>SALDO A PAGAR:</span>
                    <span id="liquidacionTotal"><?= \Perfushopping\Web\Support\Format::moneyFromCents((int)($resultado['total_cents'] ?? 0)) ?></span>
                </div>
                <button class="btn btn-accent w-100 py-2 fw-bold mt-3" type="submit" <?= empty($cuentaSueldo) ? 'disabled' : '' ?> onclick="return confirm('Confirmar y registrar este SAC como pagado y gasto?')"><i class="bi bi-calculator"></i> Confirmar SAC y registrar gasto</button>
            </div>
        </div>
    </div>
</div>
<script>
(function(){
    const input = document.getElementById('sacImporte');
    const total = document.getElementById('liquidacionTotal');
    const resumen = document.getElementById('sacPagosResumen');
    const fmt = new Intl.NumberFormat('es-AR', {style:'currency', currency:'ARS'});
    const syncPago = function(row){
        const forma = row.querySelector('.sac-pago-forma');
        const monto = row.querySelector('.sac-pago-monto');
        const wrap = row.querySelector('.sac-pago-banco-wrap');
        const banco = row.querySelector('.sac-pago-banco');
        const transferencia = forma.value === 'transferencia' && Number(monto.value || 0) > 0;
        wrap.style.display = transferencia ? '' : 'none';
        banco.required = transferencia;
        if (!transferencia) banco.value = '';
    };
    const update = function(){
        total.textContent = fmt.format(Number(input.value) || 0);
        let pagosCents = 0;
        document.querySelectorAll('.sac-pago').forEach(function(row){
            syncPago(row);
            pagosCents += Math.round((Number(row.querySelector('.sac-pago-monto').value) || 0) * 100);
        });
        const totalCents = Math.round((Number(input.value) || 0) * 100);
        const ok = pagosCents === totalCents && totalCents > 0;
        resumen.className = 'small ' + (ok ? 'text-success' : 'text-danger');
        resumen.textContent = 'Distribuido: ' + fmt.format(pagosCents / 100) + (ok ? ' · coincide con el total' : ' · debe coincidir con el total del SAC');
        return ok;
    };
    document.querySelectorAll('.sac-pago-forma, .sac-pago-monto').forEach(function(inputPago){ inputPago.addEventListener('change', update); inputPago.addEventListener('input', update); });
    input.addEventListener('input', update);
    document.getElementById('liquidacionForm').addEventListener('submit', function(event){
        if (!update()) { event.preventDefault(); alert('Los importes de las formas de pago deben sumar exactamente el total del SAC.'); }
    });
    update();
})();
</script>
<?php else: ?>
<div class="row g-3">
    <div class="col-lg-7">
        <div class="card shadow-sm">
            <div class="card-header bg-white fw-semibold">Gastos y adelantos disponibles para descontar</div>
            <div class="card-body p-0">
                <?php if (!$adelantos): ?>
                    <p class="text-muted text-center py-4 mb-0">No hay gastos de sueldo en el período seleccionado.</p>
                <?php else: ?>
                <div class="table-responsive">
                    <table class="table table-sm mb-0">
                        <thead><tr><th>Incluir</th><th>Fecha</th><th>Detalle</th><th class="text-end">Importe</th></tr></thead>
                        <tbody>
                        <?php foreach ($adelantos as $adelanto): ?>
                            <tr>
                                <td><input class="form-check-input adelanto-check" type="checkbox" name="adelanto_ids[]" value="<?= (int)$adelanto['id'] ?>" data-cents="<?= (int)$adelanto['importe_cents'] ?>" checked aria-label="Incluir gasto"></td>
                                <td class="text-nowrap"><?= htmlspecialchars($adelanto['fecha'] ?? '') ?></td>
                                <td><?= htmlspecialchars($adelanto['descripcion'] ?? 'Adelanto de sueldo') ?></td>
                                <td class="text-end text-nowrap"><?= \Perfushopping\Web\Support\Format::moneyFromCents((int)$adelanto['importe_cents']) ?></td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                <?php endif; ?>
            </div>
            <?php if ($adelantos): ?>
            <div class="card-footer bg-white small text-muted">Marcá los gastos que correspondan descontar de esta liquidación. El período se puede cambiar arriba.</div>
            <?php endif; ?>
        </div>
    </div>
    <div class="col-lg-5">
        <div class="card shadow-sm">
            <div class="card-header bg-white fw-semibold">Liquidación</div>
            <div class="card-body">
                <dl class="row small mb-0">
                    <dt class="col-sm-6">Empleado:</dt>
                    <dd class="col-sm-6"><?= htmlspecialchars($config['nombre'] ?? '') ?></dd>
                    <dt class="col-sm-6">Período:</dt>
                    <dd class="col-sm-6"><?= htmlspecialchars($periodo) ?></dd>
                    <dt class="col-sm-6">Tipo:</dt>
                    <dd class="col-sm-6"><?= htmlspecialchars($config['tipo'] ?? '') ?></dd>
                    <dt class="col-sm-6">Turnos automáticos computados:</dt>
                    <dd class="col-sm-6"><?= (int)($resultado['turnos_presentes'] ?? 0) ?> × 4 h = <?= htmlspecialchars((string)($resultado['horas_turnos'] ?? 0)) ?> h</dd>
                    <dt class="col-sm-6">Horas manuales:</dt>
                    <dd class="col-sm-6"><?= htmlspecialchars((string)($resultado['horas_manuales'] ?? 0)) ?> h</dd>
                    <dt class="col-sm-6">Horas totales:</dt>
                    <dd class="col-sm-6 fw-semibold"><?= htmlspecialchars((string)($resultado['total_horas'] ?? 0)) ?> h</dd>
                </dl>
                <hr />
                <dl class="row small mb-0">
                    <dt class="col-sm-6">Sueldo base:</dt>
                    <dd class="col-sm-6 text-end"><?= \Perfushopping\Web\Support\Format::moneyFromCents((int)($resultado['sueldo_base_cents'] ?? 0)) ?></dd>
                    <?php if (($resultado['horas_cents'] ?? 0) > 0): ?>
                    <dt class="col-sm-6">Horas:</dt>
                    <dd class="col-sm-6 text-end"><?= htmlspecialchars((string)($resultado['total_horas'] ?? 0)) ?> h × <?= \Perfushopping\Web\Support\Format::moneyFromCents((int)($resultado['valor_hora_cents'] ?? 0)) ?> = <?= \Perfushopping\Web\Support\Format::moneyFromCents((int)($resultado['horas_cents'] ?? 0)) ?></dd>
                    <?php endif; ?>
                    <?php if (($resultado['comision_cents'] ?? 0) > 0): ?>
                    <dt class="col-sm-6">Comisiones:</dt>
                    <dd class="col-sm-6 text-end"><?= \Perfushopping\Web\Support\Format::moneyFromCents((int)($resultado['comision_cents'] ?? 0)) ?></dd>
                    <?php endif; ?>
                    <dt class="col-sm-6">Gastos seleccionados:</dt>
                    <dd class="col-sm-6 text-end text-danger" id="adelantoTotal">− <?= \Perfushopping\Web\Support\Format::moneyFromCents((int)($resultado['adelanto_cents'] ?? 0)) ?></dd>
                </dl>
                <hr />
                <div class="d-flex justify-content-between fw-bold" style="font-size:20px">
                    <span>SALDO A PAGAR:</span>
                    <span id="liquidacionTotal"><?= \Perfushopping\Web\Support\Format::moneyFromCents((int)($resultado['total_cents'] ?? 0)) ?></span>
                </div>

                <button class="btn btn-accent w-100 py-2 fw-bold mt-3" type="submit" onclick="return confirm('Guardar esta liquidación?')">
                    <i class="bi bi-calculator"></i> Guardar liquidación
                </button>
            </div>
        </div>
    </div>
</div>
</form>
<script>
(function(){
    const gross = <?= (int)($resultado['sueldo_base_cents'] ?? 0) + (int)($resultado['horas_cents'] ?? 0) + (int)($resultado['comision_cents'] ?? 0) ?>;
    const fmt = new Intl.NumberFormat('es-AR', {style:'currency', currency:'ARS'});
    const update = function(){
        let deductions = 0;
        document.querySelectorAll('.adelanto-check:checked').forEach(function(input){ deductions += Number(input.dataset.cents || 0); });
        document.getElementById('adelantoTotal').textContent = '− ' + fmt.format(deductions / 100);
        document.getElementById('liquidacionTotal').textContent = fmt.format((gross - deductions) / 100);
    };
    document.querySelectorAll('.adelanto-check').forEach(function(input){ input.addEventListener('change', update); });
})();
</script>
<?php endif; ?>
<?php elseif ($vendedorId > 0 && !$config): ?>
<div class="alert alert-warning">Este vendedor no tiene configuración salarial. <a href="/admin/empleados/<?= $vendedorId ?>">Configurar ahora</a></div>
<?php endif; ?>
