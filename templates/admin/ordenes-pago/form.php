<?php
$orden = $orden ?? null;
$pagos = $pagos ?? [];
$bancos = $bancos ?? [];
$csrfToken = $csrf ?? '';
$editando = (bool)$orden;
$formasPago = ['efectivo' => 'Efectivo', 'transferencia' => 'Transferencia', 'cheque_propio' => 'Cheque propio', 'cheque_tercero' => 'Cheque de tercero'];
?>
<div class="d-flex justify-content-between align-items-start mb-3">
    <div>
        <h4 class="fw-bold mb-1"><?= $editando ? 'Editar orden de pago ' . htmlspecialchars((string)($orden['codigo'] ?? '')) : 'Nueva orden de pago' ?></h4>
        <p class="text-muted small">Pago a proveedor</p>
    </div>
    <a class="btn btn-outline-secondary btn-sm" href="/admin/ordenes-pago">Volver</a>
</div>

<form method="post" action="<?= $editando ? '/admin/ordenes-pago/editar/guardar' : '/admin/ordenes-pago/guardar' ?>" id="opForm">
    <input type="hidden" name="_csrf" value="<?= htmlspecialchars($csrfToken) ?>" />
    <?php if ($editando): ?><input type="hidden" name="id" value="<?= (int)$orden['id'] ?>" /><?php endif; ?>
    <input type="hidden" name="compra_ids" value="<?= htmlspecialchars((string)($compraIds ?? ($_GET['compra_ids'] ?? ''))) ?>" />
    <input type="hidden" name="ajuste_ids" value="<?= htmlspecialchars((string)($ajusteIds ?? ($_GET['ajuste_ids'] ?? ''))) ?>" />

    <div class="row g-3">
        <div class="col-lg-7">
            <div class="card shadow-sm mb-3">
                <div class="card-header bg-white fw-semibold d-flex justify-content-between align-items-center">
                    <span>Medios de pago</span>
                    <button class="btn btn-sm btn-outline-primary" type="button" onclick="addPago()"><i class="bi bi-plus-lg"></i> Agregar</button>
                </div>
                <div class="card-body p-0">
                    <table class="table table-sm mb-0" id="pagosTable">
                        <thead>
                            <tr>
                                <th>Forma de pago</th>
                                <th>Monto ($)</th>
                                <th style="width:250px">Datos</th>
                                <th style="width:36px"></th>
                            </tr>
                        </thead>
                        <tbody id="pagosBody"></tbody>
                    </table>
                </div>
            </div>
        </div>

        <div class="col-lg-5">
            <div class="card shadow-sm mb-3">
                <div class="card-header bg-white fw-semibold">Proveedor</div>
                <div class="card-body">
                    <div class="mb-2">
                        <label class="form-label small">Buscar proveedor</label>
                        <input class="form-control form-control-sm" id="proveedorSearch" placeholder="Nombre, código o CUIT..." autocomplete="off" value="<?= htmlspecialchars((string)($orden['proveedor_nombre'] ?? $proveedorNombre ?? '')) ?>" />
                        <div id="proveedorSuggestions" style="position:relative"></div>
                    </div>
                    <hr class="my-2" />
                    <div class="row g-2">
                        <div class="col-12">
                            <label class="form-label small">Razón social <span class="text-danger">*</span></label>
                            <input class="form-control form-control-sm" name="proveedor_nombre" id="proveedorNombre" value="<?= htmlspecialchars((string)($orden['proveedor_nombre'] ?? $proveedorNombre ?? '')) ?>" required />
                            <input type="hidden" name="proveedor_id" id="proveedorId" value="<?= (int)($orden['proveedor_id'] ?? $proveedorId ?? 0) ?>" />
                        </div>
                    </div>
                </div>
            </div>

            <div class="card shadow-sm mb-3">
                <div class="card-header bg-white fw-semibold">Detalles</div>
                <div class="card-body">
                    <div class="mb-2">
                        <label class="form-label small">Fecha</label>
                        <input class="form-control form-control-sm" name="fecha" type="date" value="<?= htmlspecialchars((string)($orden['fecha'] ?? date('Y-m-d'))) ?>" required />
                    </div>
                    <div class="mb-2">
                        <label class="form-label small">Concepto</label>
                        <textarea class="form-control form-control-sm" name="concepto" rows="2" placeholder="Motivo del pago"><?= htmlspecialchars((string)($orden['concepto'] ?? $comprobantesLabel ?? '')) ?></textarea>
                    </div>
                </div>
            </div>

            <div class="card shadow-sm mb-3">
                <div class="card-header bg-white fw-semibold">Resumen</div>
                <div class="card-body">
                    <div class="d-flex justify-content-between">
                        <span>Total:</span>
                        <span class="fw-bold" id="resumenTotal">$0,00</span>
                    </div>
                </div>
            </div>

            <button class="btn btn-accent w-100" type="submit"><i class="bi bi-check-lg"></i> <?= $editando ? 'Guardar cambios' : 'Crear orden de pago' ?></button>
        </div>
    </div>
</form>

<style>
.suggestion-item { padding:6px 10px; cursor:pointer; font-size:13px; border-bottom:1px solid #eee; background:#fff; }
.suggestion-item:hover { background:#f0f0f0; }
.suggestion-item:last-child { border-radius:0 0 6px 6px; }
</style>

<script>
let rowCounter = 1;

document.addEventListener('DOMContentLoaded', function() {
    const initialPayments = <?= json_encode($pagosFormulario ?? [], JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT) ?>;
    if (initialPayments.length) initialPayments.forEach(p => addPago(p));
    else addPago();
});

function addPago(pago = {}) {
    const tbody = document.getElementById('pagosBody');
    const row = document.createElement('tr');
    row.className = 'pago-row';
    row.innerHTML = `
        <td>
            <select class="form-select form-select-sm forma-pago" name="forma_pago[]" onchange="toggleChequeData(this)">
                <?php foreach ($formasPago as $v => $l): ?>
                <option value="<?= htmlspecialchars($v) ?>"><?= htmlspecialchars($l) ?></option>
                <?php endforeach; ?>
            </select>
        </td>
        <td>
            <div class="input-group input-group-sm">
                <span class="input-group-text">$</span>
                <input class="form-control form-control-sm monto-input" name="pago_monto_cents[]" type="number" min="1" step="0.01" oninput="recalcular()" />
            </div>
        </td>
        <td>
            <div class="transfer-data" style="display:none">
                <select class="form-select form-select-sm" name="pago_banco_transfer_id[]" title="Banco propio para debitar la transferencia">
                    <option value="">Banco propio...</option>
                    <?php foreach ($bancos as $b): ?>
                        <option value="<?= (int)$b['id'] ?>"><?= htmlspecialchars(trim((string)($b['banco'] ?? '')) . ' — ' . trim((string)($b['numero_cuenta'] ?? ''))) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="cheque-data" style="display:none">
            <div class="cheque-tercero-data" style="display:none">
            <select class="form-select form-select-sm mb-1" name="pago_cheque_tercero_id[]" onchange="seleccionarChequeTercero(this)" title="Cheque de tercero en cartera">
                <option value="">— Usar cheque de tercero en cartera —</option>
                <?php foreach (($chequesTerceros ?? []) as $ch): ?>
                    <option value="<?= (int)$ch['id'] ?>" data-monto="<?= (int)($ch['monto_cents'] ?? 0) ?>" data-venc="<?= htmlspecialchars(substr((string)($ch['fecha_vencimiento'] ?? ''), 0, 10)) ?>">
                        <?= htmlspecialchars((string)($ch['numero_cheque'] ?? '')) ?> — <?= htmlspecialchars((string)($ch['banco_emisor'] ?? '')) ?> — $<?= number_format((int)($ch['monto_cents'] ?? 0) / 100, 2, ',', '.') ?>
                    </option>
                <?php endforeach; ?>
            </select>
            </div>
            <div class="cheque-propio-data" style="display:none">
            <input type="hidden" name="pago_cheque_propio_id[]" value="" />
            <select class="form-select form-select-sm mb-1" name="pago_banco_cuenta_id[]">
                <option value="">Banco</option>
                <?php foreach ($bancos as $b): ?>
                    <option value="<?= (int)$b['id'] ?>"><?= htmlspecialchars((string)($b['banco'] ?? '')) ?></option>
                <?php endforeach; ?>
            </select>
            <input class="form-control form-control-sm mb-1" name="pago_numero_cheque[]" placeholder="N° cheque" />
            <input class="form-control form-control-sm" name="pago_fecha_vencimiento[]" type="date" title="Vencimiento del cheque" />
            </div>
            </div>
        </td>
        <td><button class="btn btn-sm btn-outline-danger" type="button" onclick="removeRow(this)"><i class="bi bi-x"></i></button></td>
    `;
    tbody.appendChild(row);
    const formSelect = row.querySelector('.forma-pago');
    formSelect.value = pago.forma_pago || 'efectivo';
    row.querySelector('.monto-input').value = pago.monto || '';
    const bancoTransfer = row.querySelector('select[name="pago_banco_transfer_id[]"]');
    if (bancoTransfer && pago.banco_cuenta_id) bancoTransfer.value = String(pago.banco_cuenta_id);
    const bancoPropio = row.querySelector('select[name="pago_banco_cuenta_id[]"]');
    if (bancoPropio && pago.cheque_banco_cuenta_id) bancoPropio.value = String(pago.cheque_banco_cuenta_id);
    const numeroPropio = row.querySelector('input[name="pago_numero_cheque[]"]');
    if (numeroPropio) numeroPropio.value = pago.numero_cheque || '';
    const vencimientoPropio = row.querySelector('input[name="pago_fecha_vencimiento[]"]');
    if (vencimientoPropio) vencimientoPropio.value = pago.cheque_fecha_vencimiento || '';
    const chequePropioId = row.querySelector('input[name="pago_cheque_propio_id[]"]');
    if (chequePropioId) chequePropioId.value = pago.forma_pago === 'cheque_propio' ? String(pago.cheque_id || '') : '';
    const chequeTercero = row.querySelector('select[name="pago_cheque_tercero_id[]"]');
    if (chequeTercero && pago.forma_pago === 'cheque_tercero') {
        chequeTercero.value = String(pago.cheque_id || '');
        row.querySelector('.monto-input').readOnly = true;
    }
    toggleChequeData(formSelect);
    rowCounter++;
    recalcular();
}

function toggleChequeData(sel) {
    const tr = sel.closest('tr');
    const chequeDiv = tr.querySelector('.cheque-data');
    const chequeTerceroDiv = tr.querySelector('.cheque-tercero-data');
    const chequePropioDiv = tr.querySelector('.cheque-propio-data');
    const transferDiv = tr.querySelector('.transfer-data');
    const esChequePropio = sel.value === 'cheque_propio';
    const esChequeTercero = sel.value === 'cheque_tercero';
    const esCheque = esChequePropio || esChequeTercero;
    const esTransfer = sel.value === 'transferencia';
    if (chequeDiv) chequeDiv.style.display = esCheque ? '' : 'none';
    if (chequeTerceroDiv) chequeTerceroDiv.style.display = esChequeTercero ? '' : 'none';
    if (chequePropioDiv) chequePropioDiv.style.display = esChequePropio ? '' : 'none';
    if (transferDiv) transferDiv.style.display = esTransfer ? '' : 'none';
    const montoInput = tr.querySelector('.monto-input');
    const chequeTercero = tr.querySelector('select[name="pago_cheque_tercero_id[]"]');
    if (montoInput) montoInput.readOnly = esChequeTercero && !!(chequeTercero && chequeTercero.value);
    recalcular();
}

function seleccionarChequeTercero(sel) {
    const opt = sel.options[sel.selectedIndex];
    const monto = opt ? opt.getAttribute('data-monto') : null;
    const montoInput = sel.closest('tr').querySelector('.monto-input');
    if (montoInput) montoInput.readOnly = !!(sel.value && monto);
    if (monto && montoInput) {
        montoInput.value = (parseInt(monto, 10) / 100).toFixed(2);
        recalcular();
    }
    const venc = opt ? opt.getAttribute('data-venc') : null;
    const vencInput = sel.closest('tr').querySelector('input[name="pago_fecha_vencimiento[]"]');
    if (vencInput && venc) vencInput.value = venc;
}

function removeRow(btn) {
    const rows = document.querySelectorAll('.pago-row');
    if (rows.length <= 1) return;
    btn.closest('tr').remove();
    recalcular();
}

function recalcular() {
    let total = 0;
    document.querySelectorAll('.monto-input').forEach(inp => {
        total += parseFloat(inp.value) || 0;
    });
    document.getElementById('resumenTotal').textContent = '$' + total.toLocaleString('es-AR', {minimumFractionDigits:2, maximumFractionDigits:2});
}

// Proveedor search
const provInput = document.getElementById('proveedorSearch');
const provSuggestions = document.getElementById('proveedorSuggestions');
if (provInput) {
    let provTimer;
    provInput.addEventListener('input', function() {
        document.getElementById('proveedorId').value = '';
        clearTimeout(provTimer);
        const val = this.value.trim();
        if (val.length < 2) { provSuggestions.innerHTML = ''; return; }
        provTimer = setTimeout(() => {
            fetch('/admin/ordenes-pago/buscar-proveedores?q=' + encodeURIComponent(val))
                .then(r => r.json())
                .then(data => {
                    provSuggestions.innerHTML = '';
                    if (!data || data.length === 0) {
                        provSuggestions.innerHTML = '<div class="suggestion-item text-muted">Sin resultados</div>';
                        return;
                    }
                    data.forEach(p => {
                        const div = document.createElement('div');
                        div.className = 'suggestion-item';
                        div.innerHTML = '<strong>' + esc(p.razon) + '</strong> <span class="text-muted">(' + esc(p.codprove || '') + ') ' + esc(p.cuit || '') + '</span>';
                        div.addEventListener('mousedown', function(e) {
                            e.preventDefault();
                            document.getElementById('proveedorId').value = p.idprovee || 0;
                            document.getElementById('proveedorNombre').value = p.razon || '';
                            provInput.value = p.razon || '';
                            provSuggestions.innerHTML = '';
                        });
                        provSuggestions.appendChild(div);
                    });
                });
        }, 300);
    });
    provInput.addEventListener('blur', function() {
        setTimeout(() => provSuggestions.innerHTML = '', 300);
    });
}

function esc(s) { return String(s).replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;'); }
</script>

<?php if (($monto ?? 0) > 0): ?>
<script>
document.addEventListener('DOMContentLoaded', function() {
    const inp = document.querySelector('.monto-input');
    if (inp) {
        inp.value = '<?= number_format((float)$monto, 2, '.', '') ?>';
        recalcular();
    }
});
</script>
<?php endif; ?>
