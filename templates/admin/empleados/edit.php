<div class="d-flex justify-content-between align-items-start mb-3">
    <div>
        <h4 class="fw-bold mb-1"><?= htmlspecialchars($pageTitle ?? '') ?></h4>
    </div>
    <a class="btn btn-outline-secondary btn-sm" href="/admin/empleados">Volver</a>
</div>

<form method="post" action="/admin/empleados/guardar">
    <input type="hidden" name="_csrf" value="<?= htmlspecialchars($csrf ?? '') ?>" />

    <div class="row g-3">
        <div class="col-lg-6">
            <div class="card shadow-sm">
                <div class="card-header bg-white fw-semibold">Datos del empleado</div>
                <div class="card-body">
                    <div class="mb-3">
                        <label class="form-label small fw-semibold">Vendedor</label>
                        <select class="form-select" name="admin_user_id" <?= $editId > 0 ? 'disabled' : 'required' ?>>
                            <option value="">— Seleccionar —</option>
                            <?php foreach ($vendedores as $v): ?>
                            <option value="<?= (int)$v['id'] ?>" <?= (int)$v['id'] === $editId ? 'selected' : '' ?>>
                                <?= htmlspecialchars($v['nombre'] ?? $v['username'] ?? '') ?> (<?= htmlspecialchars($v['rol'] ?? '') ?>)
                            </option>
                            <?php endforeach; ?>
                        </select>
                        <?php if ($editId > 0): ?>
                        <input type="hidden" name="admin_user_id" value="<?= $editId ?>" />
                        <?php endif; ?>
                    </div>

                    <div class="mb-3">
                        <label class="form-label small fw-semibold">Tipo de liquidación</label>
                        <select class="form-select" name="tipo" required>
                            <option value="fijo" <?= ($config['tipo'] ?? '') === 'fijo' ? 'selected' : '' ?>>Sueldo fijo mensual</option>
                            <option value="horas" <?= ($config['tipo'] ?? '') === 'horas' ? 'selected' : '' ?>>Por horas trabajadas</option>
                            <option value="comision" <?= ($config['tipo'] ?? '') === 'comision' ? 'selected' : '' ?>>Solo comisión</option>
                            <option value="mixto" <?= ($config['tipo'] ?? '') === 'mixto' ? 'selected' : '' ?>>Mixto (fijo + horas + comisión)</option>
                        </select>
                    </div>

                    <div class="row g-2 mb-3">
                        <div class="col-6">
                            <label class="form-label small fw-semibold">Sueldo base mensual ($)</label>
                            <input class="form-control form-control-sm" name="sueldo_base" type="number" value="<?= (int)(($config['sueldo_base_cents'] ?? 0) / 100) ?>" min="0" />
                        </div>
                        <div class="col-6">
                            <label class="form-label small fw-semibold">Valor hora ($)</label>
                            <input class="form-control form-control-sm" name="valor_hora" type="number" value="<?= (int)(($config['valor_hora_cents'] ?? 0) / 100) ?>" min="0" />
                        </div>
                    </div>

                    <div class="form-check mb-3">
                        <input class="form-check-input" type="checkbox" name="activo" value="1" id="chkActivo" <?= ($config['activo'] ?? 1) ? 'checked' : '' ?> />
                        <label class="form-check-label small" for="chkActivo">Empleado activo</label>
                    </div>
                </div>
            </div>
        </div>

        <div class="col-lg-6">
            <div class="card shadow-sm">
                <div class="card-header bg-white fw-semibold">Datos bancarios / CUIL</div>
                <div class="card-body">
                    <div class="mb-3">
                        <label class="form-label small fw-semibold">CUIL</label>
                        <input class="form-control form-control-sm" name="cuil" value="<?= htmlspecialchars($config['cuil'] ?? '') ?>" maxlength="20" />
                    </div>
                    <div class="mb-3">
                        <label class="form-label small fw-semibold">Fecha de ingreso</label>
                        <input class="form-control form-control-sm" type="date" name="fecha_ingreso" value="<?= htmlspecialchars((string)($config['fecha_ingreso'] ?? '')) ?>" />
                        <div class="form-text">Necesaria para calcular vacaciones. No se completa automáticamente.</div>
                    </div>
                    <div class="mb-3">
                        <label class="form-label small fw-semibold">Horario habitual / reintegro</label>
                        <input class="form-control form-control-sm" name="horario_habitual" value="<?= htmlspecialchars((string)($config['horario_habitual'] ?? '')) ?>" maxlength="120" placeholder="Ej.: lunes a viernes 08:00–12:00" />
                    </div>
                    <div class="mb-3">
                        <label class="form-label small fw-semibold">Días de descanso semanal</label>
                        <input class="form-control form-control-sm" name="dias_descanso" value="<?= htmlspecialchars((string)($config['dias_descanso'] ?? '')) ?>" maxlength="40" placeholder="Ej.: domingo o sábado,domingo" />
                        <div class="form-text">Se usa para sugerir el inicio y la reincorporación; dejalo vacío si falta confirmar.</div>
                    </div>
                    <div class="mb-3">
                        <label class="form-label small fw-semibold">Teléfono / WhatsApp</label>
                        <input class="form-control form-control-sm" name="telefono" value="<?= htmlspecialchars((string)($config['telefono'] ?? '')) ?>" maxlength="40" placeholder="Ej.: +54 9 ..." />
                    </div>
                    <div class="mb-3">
                        <label class="form-label small fw-semibold">Sucursal de trabajo</label>
                        <select class="form-select form-select-sm" name="sucursal_trabajo_id">
                            <option value="0">Sin sucursal asignada</option>
                            <?php foreach (($sucursales ?? []) as $sucursal): ?>
                                <option value="<?= (int)$sucursal['id'] ?>" <?= (int)($config['sucursal_trabajo_id'] ?? 0) === (int)$sucursal['id'] ? 'selected' : '' ?>><?= htmlspecialchars((string)($sucursal['nomsuc'] ?? '')) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="mb-3">
                        <label class="form-label small fw-semibold">Banco</label>
                        <input class="form-control form-control-sm" name="banco" value="<?= htmlspecialchars($config['banco'] ?? '') ?>" />
                    </div>
                    <div class="mb-3">
                        <label class="form-label small fw-semibold">CBU</label>
                        <input class="form-control form-control-sm" name="cbu" value="<?= htmlspecialchars($config['cbu'] ?? '') ?>" maxlength="22" />
                    </div>
                </div>
            </div>

            <?php if ($editId > 0): ?>
            <div class="card shadow-sm mt-3" id="comisiones">
                <div class="card-header bg-white fw-semibold d-flex justify-content-between align-items-center">
                    <span>Comisiones por marca</span>
                    <span class="d-flex gap-1">
                        <?php if ($comisiones): ?>
                        <button class="btn btn-sm btn-outline-success" type="button" onclick="compartirComisiones()" title="Copiar estas comisiones a todos los demás empleados"><i class="bi bi-people"></i> Compartir</button>
                        <?php endif; ?>
                        <button class="btn btn-sm btn-outline-primary" type="button" onclick="agregarComision()"><i class="bi bi-plus"></i></button>
                    </span>
                </div>
                <div class="card-body" id="comisionesWrap">
                    <?php if (!$comisiones): ?>
                    <p class="text-muted small mb-0">Sin comisiones configuradas.</p>
                    <?php endif; ?>
                    <?php foreach ($comisiones as $c): ?>
                    <div class="d-flex justify-content-between align-items-center mb-1 comision-row" data-codsub="<?= (int)$c['codsub'] ?>">
                        <span class="small"><?= htmlspecialchars($c['nomsub'] ?? 'Marca #' . $c['codsub']) ?>:</span>
                        <span class="fw-semibold small"><?= htmlspecialchars((string)$c['porcentaje']) ?>%</span>
                        <button class="btn btn-sm btn-outline-danger py-0 px-1" type="button" onclick="eliminarComision(<?= (int)$c['codsub'] ?>)">&times;</button>
                    </div>
                    <?php endforeach; ?>
                </div>
            </div>
            <?php endif; ?>
        </div>
    </div>

    <div class="mt-3">
        <button class="btn btn-accent" type="submit"><i class="bi bi-check-lg"></i> Guardar configuración</button>
    </div>
</form>

<?php if ($editId > 0 && $config): ?>
<div class="card shadow-sm mt-3" id="notas-empleado">
    <div class="card-header bg-white fw-semibold">Notas y avisos</div>
    <div class="card-body">
        <p class="text-muted small">Agendá recordatorios, faltas o apercibimientos. Los avisos seleccionados aparecerán al liquidar el período de su fecha.</p>
        <form method="post" action="/admin/empleados/notas/guardar" class="row g-2 align-items-end mb-4">
            <input type="hidden" name="_csrf" value="<?= htmlspecialchars($csrf ?? '') ?>" />
            <input type="hidden" name="admin_user_id" value="<?= $editId ?>" />
            <div class="col-md-3">
                <label class="form-label small fw-semibold">Categoría</label>
                <select class="form-select form-select-sm" name="tipo" required>
                    <option value="recordatorio">Recordatorio</option>
                    <option value="falta">Falta</option>
                    <option value="apercibimiento">Apercibimiento</option>
                    <option value="otro">Otro</option>
                </select>
            </div>
            <div class="col-md-2">
                <label class="form-label small fw-semibold">Fecha</label>
                <input class="form-control form-control-sm" type="date" name="fecha" value="<?= date('Y-m-d') ?>" required />
            </div>
            <div class="col-md-7">
                <label class="form-label small fw-semibold">Nota</label>
                <textarea class="form-control form-control-sm" name="nota" rows="2" maxlength="5000" required></textarea>
            </div>
            <div class="col-md-8">
                <div class="form-check">
                    <input class="form-check-input" type="checkbox" name="notificar_liquidacion" id="notificarLiquidacion" value="1" checked />
                    <label class="form-check-label small" for="notificarLiquidacion">Mostrar como aviso al liquidar ese período</label>
                </div>
            </div>
            <div class="col-md-4 text-md-end">
                <button class="btn btn-accent btn-sm" type="submit"><i class="bi bi-calendar-plus"></i> Agendar nota</button>
            </div>
        </form>

        <?php if (!$notas): ?>
        <p class="text-muted small mb-0">Todavía no hay notas agendadas.</p>
        <?php else: ?>
        <div class="table-responsive">
            <table class="table table-sm align-middle mb-0">
                <thead><tr><th>Fecha</th><th>Categoría</th><th>Nota</th><th>Aviso en liquidación</th><th></th></tr></thead>
                <tbody>
                <?php foreach ($notas as $notaItem): ?>
                    <?php $tipoNota = ['recordatorio' => 'Recordatorio', 'falta' => 'Falta', 'apercibimiento' => 'Apercibimiento', 'otro' => 'Otro'][$notaItem['tipo']] ?? 'Otro'; ?>
                    <tr>
                        <td class="text-nowrap"><?= htmlspecialchars(date('d/m/Y', strtotime($notaItem['fecha']))) ?></td>
                        <td><?= htmlspecialchars($tipoNota) ?></td>
                        <td><?= nl2br(htmlspecialchars($notaItem['nota'])) ?></td>
                        <td><?= (int)$notaItem['notificar_liquidacion'] ? 'Sí' : 'No' ?></td>
                        <td class="text-end">
                            <form method="post" action="/admin/empleados/notas/eliminar" onsubmit="return confirm('¿Eliminar esta nota?')">
                                <input type="hidden" name="_csrf" value="<?= htmlspecialchars($csrf ?? '') ?>" />
                                <input type="hidden" name="admin_user_id" value="<?= $editId ?>" />
                                <input type="hidden" name="id" value="<?= (int)$notaItem['id'] ?>" />
                                <button class="btn btn-sm btn-outline-danger" type="submit" aria-label="Eliminar nota"><i class="bi bi-trash"></i></button>
                            </form>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php endif; ?>
    </div>
</div>
<?php endif; ?>

<?php if ($editId > 0 && $marcas): ?>
<div id="comisionModal" class="modal fade" tabindex="-1">
    <div class="modal-dialog modal-sm">
        <div class="modal-content">
            <div class="modal-header">
                <h6 class="modal-title">Agregar comisión</h6>
                <button class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div class="mb-3">
                    <label class="form-label small">Marca</label>
                    <select class="form-select form-select-sm" id="nuevaMarca">
                        <option value="">— Seleccionar —</option>
                        <?php foreach ($marcas as $m): ?>
                        <option value="<?= (int)$m['codsub'] ?>"><?= htmlspecialchars($m['nomsub'] ?? '') ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="mb-3">
                    <label class="form-label small">% comisión</label>
                    <input class="form-control form-control-sm" type="number" id="nuevoPct" value="0" step="0.01" min="0" max="100" />
                </div>
            </div>
            <div class="modal-footer">
                <button class="btn btn-sm btn-accent" onclick="guardarComision()">Guardar</button>
            </div>
        </div>
    </div>
</div>

<script>
const editId = <?= $editId ?>;
const csrf = '<?= htmlspecialchars($csrf ?? '') ?>';

function agregarComision() {
    const m = new bootstrap.Modal(document.getElementById('comisionModal'));
    m.show();
}

function guardarComision() {
    const codsub = parseInt(document.getElementById('nuevaMarca').value);
    const pct = parseFloat(document.getElementById('nuevoPct').value);
    if (!codsub) { alert('Seleccioná una marca'); return; }
    if (pct <= 0) { alert('Ingresá un % válido'); return; }

    fetch('/admin/empleados/comisiones/guardar', {
        method: 'POST',
        headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
        body: new URLSearchParams({ _csrf: csrf, admin_user_id: editId, codsub, porcentaje: pct }),
    })
    .then(r => r.json())
    .then(res => {
        if (!res.ok) { alert(res.error); return; }
        const sel = document.getElementById('nuevaMarca');
        const nombre = sel.selectedOptions.length ? sel.selectedOptions[0].textContent : ('Marca #' + codsub);
        const wrap = document.getElementById('comisionesWrap');
        let row = wrap.querySelector('.comision-row[data-codsub="' + codsub + '"]');
        if (row) {
            row.querySelector('.fw-semibold').textContent = pct + '%';
        } else {
            const ph = wrap.querySelector('p');
            if (ph) ph.remove();
            row = document.createElement('div');
            row.className = 'd-flex justify-content-between align-items-center mb-1 comision-row';
            row.dataset.codsub = codsub;
            row.innerHTML = '<span class="small"></span><span class="fw-semibold small"></span><button class="btn btn-sm btn-outline-danger py-0 px-1" type="button">&times;</button>';
            row.children[0].textContent = nombre + ':';
            row.children[1].textContent = pct + '%';
            row.children[2].onclick = function() { eliminarComision(codsub); };
            wrap.appendChild(row);
        }
        const m = bootstrap.Modal.getInstance(document.getElementById('comisionModal'));
        if (m) m.hide();
    });
}

function eliminarComision(codsub) {
    if (!confirm('Eliminar esta comisión?')) return;
    fetch('/admin/empleados/comisiones/eliminar', {
        method: 'POST',
        headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
        body: new URLSearchParams({ _csrf: csrf, admin_user_id: editId, codsub }),
    })
    .then(r => r.json())
    .then(res => {
        if (!res.ok) { alert(res.error); return; }
        const row = document.querySelector('.comision-row[data-codsub="' + codsub + '"]');
        if (row) row.remove();
        const wrap = document.getElementById('comisionesWrap');
        if (wrap && !wrap.querySelector('.comision-row')) {
            wrap.innerHTML = '<p class="text-muted small mb-0">Sin comisiones configuradas.</p>';
        }
    });
}

function compartirComisiones() {
    if (!confirm('¿Compartir estas comisiones con todos los demás empleados?\n\nSe reemplazarán las comisiones existentes de cada uno por las de este empleado.')) return;
    fetch('/admin/empleados/comisiones/compartir', {
        method: 'POST',
        headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
        body: new URLSearchParams({ _csrf: csrf, admin_user_id: editId }),
    })
    .then(r => r.json())
    .then(res => {
        if (res.ok) alert(res.empleados > 0 ? ('Comisiones compartidas con ' + res.empleados + ' empleado(s).') : 'No hay otros empleados para compartir.');
        else alert(res.error);
    });
}
</script>
<?php endif; ?>
