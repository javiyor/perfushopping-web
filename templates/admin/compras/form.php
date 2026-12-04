<?php
use Perfushopping\Web\Service\ExcelReader;

$compra = $compra ?? [];
$items = $items ?? [];
$cuentas = $cuentas ?? [];
$cuentasGrupo = $cuentasGrupo ?? [];
$depositos = $depositos ?? [];
$depositoDefault = (int)($depositoDefault ?? 0);
$csrfToken = $csrf ?? '';
$isEdit = (int)($compra['id'] ?? 0) > 0;
$mon = static fn ($v) => number_format((float)$v, 2, ',', '.');

$tipos = [
    '' => '— Tipo de comprobante —',
    'Factura A' => 'Factura A', 'Nota de Débito A' => 'Nota de Débito A', 'Nota de Crédito A' => 'Nota de Crédito A', 'Recibo A' => 'Recibo A',
    'Factura B' => 'Factura B', 'Nota de Débito B' => 'Nota de Débito B', 'Nota de Crédito B' => 'Nota de Crédito B', 'Recibo B' => 'Recibo B',
    'Factura C' => 'Factura C', 'Nota de Débito C' => 'Nota de Débito C', 'Nota de Crédito C' => 'Nota de Crédito C', 'Recibo C' => 'Recibo C',
    'Factura M' => 'Factura M', 'Nota de Débito M' => 'Nota de Débito M', 'Nota de Crédito M' => 'Nota de Crédito M',
];
$idcta1Sel = (int)($compra['idcta1'] ?? 0);
?>
<div class="d-flex justify-content-between align-items-start mb-3">
    <div>
        <h4 class="fw-bold mb-1"><?= $isEdit ? 'Editar factura de compra' : 'Nueva factura de compra' ?></h4>
        <p class="text-muted small">Carga manual, por QR o completando una importada. Al guardar con ítems se actualiza stock y precios.</p>
    </div>
    <a class="btn btn-outline-secondary btn-sm" href="/admin/compras"><i class="bi bi-arrow-left"></i> Volver</a>
</div>

<?php if (!$isEdit): ?>
<div class="card shadow-sm mb-3">
    <div class="card-header bg-white fw-semibold"><i class="bi bi-qr-code"></i> Cargar desde QR de ARCA</div>
    <div class="card-body">
        <form method="post" action="/admin/compras/qr" class="row g-2" id="qrForm">
            <input type="hidden" name="_csrf" value="<?= htmlspecialchars($csrfToken) ?>" />
            <div class="col-lg-9">
                <input class="form-control form-control-sm" name="qr" id="qrInput" placeholder="Pegá el texto del QR del comprobante (https://www.afip.gob.ar/fe/qr/?p=1&v=...)" />
            </div>
            <div class="col-lg-3 d-flex gap-2">
                <button class="btn btn-accent btn-sm w-100" type="submit"><i class="bi bi-magic"></i> Completar datos</button>
                <button class="btn btn-outline-secondary btn-sm w-100" type="button" id="btnScanQr"><i class="bi bi-camera-video"></i> Escanear</button>
            </div>
            <div class="col-12" id="qrScannerArea" style="display:none;">
                <div id="qrReader" style="width:100%; max-width:520px"></div>
                <div id="qrScanError" class="text-danger small mt-2" style="display:none"></div>
                <div class="text-muted small mt-1"><i class="bi bi-info-circle"></i> Apuntá la cámara al código QR del comprobante. Al escanearlo, los datos se cargan automáticamente.</div>
            </div>
        </form>
    </div>
</div>
<?php endif; ?>

<form method="post" action="/admin/compras/guardar" id="compraForm">
    <input type="hidden" name="_csrf" value="<?= htmlspecialchars($csrfToken) ?>" />
    <input type="hidden" name="id" value="<?= (int)($compra['id'] ?? 0) ?>" />
    <input type="hidden" name="origen" value="<?= htmlspecialchars((string)($compra['origen'] ?? 'manual')) ?>" />

    <div class="row g-3">
        <div class="col-lg-7">
            <div class="card shadow-sm mb-3">
                <div class="card-header bg-white fw-semibold d-flex justify-content-between align-items-center">
                    <span>Ítems</span>
                    <button class="btn btn-sm btn-outline-primary" type="button" onclick="addRow()"><i class="bi bi-plus-lg"></i> Agregar producto</button>
                </div>
                <div class="card-body p-0">
                    <table class="table table-sm mb-0" id="itemsTable">
                        <thead>
                            <tr>
                                <th style="min-width:240px">Producto</th>
                                <th style="min-width:130px">Variedad</th>
                                <th style="width:54px">Cant.</th>
                                <th style="width:82px">Costo unit.</th>
                                <th style="width:58px">Bonif %</th>
                                <th style="width:85px">Subtotal</th>
                                <th style="width:28px"></th>
                            </tr>
                        </thead>
                        <tbody id="itemsBody"></tbody>
                        <tfoot>
                            <tr>
                                <td colspan="5" class="text-end small text-muted">Total líneas</td>
                                <td class="text-end small fw-bold" id="itemsFootTotal">$0,00</td>
                                <td></td>
                            </tr>
                        </tfoot>
                    </table>
                    <div class="p-2 text-muted small">
                        <i class="bi bi-info-circle"></i> Al guardar con ítems, se suma stock al depósito y se recalculan los precios con los márgenes del producto.
                    </div>
                </div>
            </div>
        </div>

        <div class="col-lg-5">
            <div class="card shadow-sm mb-3">
                <div class="card-header bg-white fw-semibold">Comprobante</div>
                <div class="card-body">
                    <div class="row g-2">
                        <div class="col-4">
                            <label class="form-label small">Fecha <span class="text-danger">*</span></label>
                            <input class="form-control form-control-sm" name="fecha" id="fecha" type="date" value="<?= htmlspecialchars((string)($compra['fecha'] ?? date('Y-m-d'))) ?>" required />
                        </div>
                        <div class="col-4">
                            <label class="form-label small">Fecha recepción</label>
                            <input class="form-control form-control-sm" name="fecha_recepcion" id="fechaRecepcion" type="date" value="<?= htmlspecialchars((string)($compra['fecha_recepcion'] ?? ($compra['fecha'] ?? date('Y-m-d')))) ?>" title="Fecha de recepción del pedido" />
                        </div>
                        <div class="col-4">
                            <label class="form-label small">Tipo</label>
                            <select class="form-select form-select-sm" name="tipo">
                                <?php foreach ($tipos as $v => $l): ?>
                                    <option value="<?= htmlspecialchars($v) ?>" <?= (string)($compra['tipo'] ?? '') === $v ? 'selected' : '' ?>><?= htmlspecialchars($l) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-4">
                            <label class="form-label small">Punto venta</label>
                            <input class="form-control form-control-sm" name="punto_venta" value="<?= htmlspecialchars((string)($compra['punto_venta'] ?? '')) ?>" />
                        </div>
                        <div class="col-4">
                            <label class="form-label small">N° desde</label>
                            <input class="form-control form-control-sm" name="numero_desde" value="<?= htmlspecialchars((string)($compra['numero_desde'] ?? '')) ?>" />
                        </div>
                        <div class="col-4">
                            <label class="form-label small">N° hasta</label>
                            <input class="form-control form-control-sm" name="numero_hasta" value="<?= htmlspecialchars((string)($compra['numero_hasta'] ?? '')) ?>" />
                        </div>
                        <div class="col-12">
                            <label class="form-label small">Cód. autorización (CAE)</label>
                            <input class="form-control form-control-sm" name="cod_autorizacion" value="<?= htmlspecialchars((string)($compra['cod_autorizacion'] ?? '')) ?>" />
                        </div>
                    </div>
                </div>
            </div>

            <div class="card shadow-sm mb-3">
                <div class="card-header bg-white fw-semibold d-flex justify-content-between align-items-center">
                    <span>Proveedor</span>
                    <a class="btn btn-outline-primary btn-sm" href="/admin/proveedores?nuevo=1" target="_blank" rel="noopener">
                        <i class="bi bi-person-plus"></i> Nuevo proveedor
                    </a>
                </div>
                <div class="card-body">
                    <div class="row g-2">
                        <div class="col-12 position-relative">
                            <label class="form-label small">Buscar proveedor cargado</label>
                            <input class="form-control form-control-sm" id="proveedorSearch" placeholder="Escribí razón social, código o CUIT y elegí de la lista" autocomplete="off" />
                            <div id="proveedorResults" class="list-group mt-1" style="display:none;position:absolute;z-index:1050;max-height:260px;overflow-y:auto;left:0;right:0"></div>
                        </div>
                        <div class="col-6">
                            <label class="form-label small">CUIT <span class="text-danger">*</span></label>
                            <input class="form-control form-control-sm" name="cuit_proveedor" id="cuitProveedor" value="<?= htmlspecialchars((string)($compra['cuit_proveedor'] ?? '')) ?>" placeholder="20-12345678-9" required />
                        </div>
                        <div class="col-6">
                            <label class="form-label small">Razón social <span class="text-danger">*</span></label>
                            <input class="form-control form-control-sm" name="razon_proveedor" id="razonProveedor" value="<?= htmlspecialchars((string)($compra['razon_proveedor'] ?? '')) ?>" required />
                        </div>
                        <div class="col-12 form-text small">Si el CUIT no existe como proveedor, se crea automáticamente al guardar.</div>
                    </div>
                </div>
            </div>

            <div class="card shadow-sm mb-3">
                <div class="card-header bg-white fw-semibold">Importes</div>
                <div class="card-body">
                    <div class="row g-2">
                        <div class="col-6">
                            <label class="form-label small">Moneda</label>
                            <select class="form-select form-select-sm" name="moneda">
                                <?php foreach (['PES' => 'Peso argentino', 'USD' => 'Dólar', 'EUR' => 'Euro'] as $v => $l): ?>
                                    <option value="<?= $v ?>" <?= (string)($compra['moneda'] ?? 'PES') === $v ? 'selected' : '' ?>><?= htmlspecialchars($l) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-6">
                            <label class="form-label small">Tipo cambio</label>
                            <input class="form-control form-control-sm" name="tipo_cambio" type="number" step="0.0001" min="0" value="<?= htmlspecialchars((string)($compra['tipo_cambio'] ?? 1)) ?>" />
                        </div>
                        <div class="col-6">
                            <label class="form-label small">Neto gravado</label>
                            <input class="form-control form-control-sm importe-input" name="imp_neto_gravado" id="imp_neto_gravado" value="<?= htmlspecialchars((string)($compra['imp_neto_gravado'] ?? '0')) ?>" />
                        </div>
                        <div class="col-6">
                            <label class="form-label small">No gravado</label>
                            <input class="form-control form-control-sm importe-input" name="imp_no_gravado" id="imp_no_gravado" value="<?= htmlspecialchars((string)($compra['imp_no_gravado'] ?? '0')) ?>" />
                        </div>
                        <div class="col-6">
                            <label class="form-label small">Exento</label>
                            <input class="form-control form-control-sm importe-input" name="imp_exento" id="imp_exento" value="<?= htmlspecialchars((string)($compra['imp_exento'] ?? '0')) ?>" />
                        </div>
                        <div class="col-6">
                            <label class="form-label small">Otros tributos</label>
                            <input class="form-control form-control-sm importe-input" name="otros_tributos" id="otros_tributos" value="<?= htmlspecialchars((string)($compra['otros_tributos'] ?? '0')) ?>" />
                        </div>
                        <div class="col-6">
                            <label class="form-label small">IVA</label>
                            <input class="form-control form-control-sm importe-input" name="imp_iva" id="imp_iva" value="<?= htmlspecialchars((string)($compra['imp_iva'] ?? '0')) ?>" />
                            <div class="form-text">Se calcula automáticamente al cambiar el neto gravado (21%). Podés modificarlo manualmente.</div>
                        </div>
                        <div class="col-6">
                            <label class="form-label small">Ret. Ing. Brutos</label>
                            <input class="form-control form-control-sm importe-input" name="ret_ing_brutos" value="<?= htmlspecialchars((string)($compra['ret_ing_brutos'] ?? '0')) ?>" />
                        </div>
                        <div class="col-6">
                            <label class="form-label small">Ret. IVA</label>
                            <input class="form-control form-control-sm importe-input" name="ret_iva" value="<?= htmlspecialchars((string)($compra['ret_iva'] ?? '0')) ?>" />
                        </div>
                        <div class="col-6">
                            <label class="form-label small fw-bold">Total</label>
                            <input class="form-control form-control-sm importe-input fw-bold" name="imp_total" id="imp_total" value="<?= htmlspecialchars((string)($compra['imp_total'] ?? '0')) ?>" />
                        </div>
                    </div>
                </div>
            </div>

            <div class="card shadow-sm mb-3">
                <div class="card-header bg-white fw-semibold">Flete</div>
                <div class="card-body">
                    <div class="row g-2">
                        <div class="col-12 position-relative">
                            <label class="form-label small">Transporte que entregó</label>
                            <input class="form-control form-control-sm" id="fleteTransporteSearch" placeholder="Buscar en tabla transporte..." autocomplete="off" value="<?= htmlspecialchars((string)($compra['flete_transporte'] ?? '')) ?>" />
                            <input type="hidden" name="flete_transporte_id" id="fleteTransporteId" value="<?= (int)($compra['flete_transporte_id'] ?? 0) ?>" />
                            <input type="hidden" name="flete_transporte" id="fleteTransporteNombre" value="<?= htmlspecialchars((string)($compra['flete_transporte'] ?? '')) ?>" />
                            <div id="fleteTransporteResults" class="list-group mt-1" style="display:none;position:absolute;z-index:1050;max-height:220px;overflow-y:auto;left:0;right:0"></div>
                        </div>
                        <div class="col-6">
                            <label class="form-label small">Monto flete</label>
                            <input class="form-control form-control-sm" name="flete_monto" id="fleteMonto" inputmode="decimal" placeholder="0.00" value="<?= ((int)($compra['flete_cents'] ?? 0) > 0) ? htmlspecialchars(number_format((int)$compra['flete_cents'] / 100, 2, '.', '')) : '' ?>" />
                        </div>
                        <div class="col-6">
                            <label class="form-label small">% sobre gravado</label>
                            <input class="form-control form-control-sm" id="fletePct" readonly tabindex="-1" value="<?= (isset($compra['flete_pct']) && $compra['flete_pct'] !== null && $compra['flete_pct'] !== '') ? htmlspecialchars((string)$compra['flete_pct']) : '' ?>" />
                        </div>
                        <div class="col-6">
                            <label class="form-label small">Bultos recibidos</label>
                            <input class="form-control form-control-sm" name="bultos_recibidos" type="number" min="0" step="1" value="<?= ($compra['bultos_recibidos'] ?? null) !== null ? (int)$compra['bultos_recibidos'] : '' ?>" placeholder="Cantidad de paquetes" />
                        </div>
                        <div class="col-12">
                            <label class="form-label small">Observación de recepción <span class="text-muted">(opcional)</span></label>
                            <input class="form-control form-control-sm" name="bultos_observacion" maxlength="500" value="<?= htmlspecialchars((string)($compra['bultos_observacion'] ?? '')) ?>" placeholder="Ej.: embalaje roto, bultos mojados…" />
                        </div>
                    </div>
                </div>
            </div>

            <div class="card shadow-sm mb-3">
                <div class="card-header bg-white fw-semibold">Plazo de pago</div>
                <div class="card-body">
                    <div class="row g-2">
                        <div class="col-6">
                            <label class="form-label small">Cuotas</label>
                            <input class="form-control form-control-sm" name="plazo_cuotas" id="plazoCuotas" type="number" min="1" max="36" value="<?= (int)($compra['plazo_cuotas'] ?? 1) ?>" />
                        </div>
                        <div class="col-6">
                            <label class="form-label small">Días por cuota (CSV)</label>
                            <input class="form-control form-control-sm" name="plazo_dias" id="plazoDias" value="<?= htmlspecialchars((string)($compra['plazo_dias'] ?? '')) ?>" placeholder="30,60,90" />
                        </div>
                    </div>
                    <div class="form-text small mb-2">Días desde la fecha del comprobante para cada cuota. Si hay menos días que cuotas, se repite el último.</div>
                    <div id="plazoPreview" class="small"></div>
                </div>
            </div>

            <div class="card shadow-sm mb-3">
                <div class="card-header bg-white fw-semibold">Cuenta contable y depósito</div>
                <div class="card-body">
                    <div class="mb-2">
                        <label class="form-label small">Cuenta contable</label>
                        <select class="form-select form-select-sm" name="idcta1" id="idcta1Sel">
                            <option value="0">— Crear subcuenta —</option>
                            <?php foreach ($cuentas as $c): ?>
                                <option value="<?= (int)$c['idcta1'] ?>" <?= $idcta1Sel === (int)$c['idcta1'] ? 'selected' : '' ?>><?= htmlspecialchars((string)$c['nomcta'] . ' › ' . $c['nomcta1']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div id="nuevaCuentaBox" class="row g-2 <?= $idcta1Sel > 0 ? 'd-none' : '' ?>">
                        <div class="col-6">
                            <label class="form-label small">Grupo</label>
                            <select class="form-select form-select-sm" name="idcta">
                                <?php if (!$cuentasGrupo): ?>
                                    <option value="0">No hay grupos</option>
                                <?php endif; ?>
                                <?php foreach ($cuentasGrupo as $g): ?>
                                    <option value="<?= (int)$g['idcta'] ?>"><?= htmlspecialchars((string)$g['nomcta']) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-6">
                            <label class="form-label small">Nombre subcuenta</label>
                            <input class="form-control form-control-sm" name="nueva_subcuenta" placeholder="Ej: Compras mayoristas" />
                        </div>
                    </div>
                    <div class="mb-2">
                        <label class="form-label small">Depósito de stock</label>
                        <select class="form-select form-select-sm" name="iddepo">
                            <?php if (!$depositos): ?>
                                <option value="0">No hay depósitos de venta</option>
                            <?php endif; ?>
                            <?php foreach ($depositos as $d): ?>
                                <option value="<?= (int)$d['iddepo'] ?>" <?= (int)($compra['iddepo'] ?? $depositoDefault) === (int)$d['iddepo'] ? 'selected' : '' ?>><?= htmlspecialchars((string)$d['nomdepo']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>
            </div>

            <div class="card shadow-sm mb-3">
                <div class="card-header bg-white fw-semibold">Observaciones</div>
                <div class="card-body">
                    <textarea class="form-control form-control-sm" name="observaciones" rows="2" placeholder="Notas, condiciones..."><?= htmlspecialchars((string)($compra['observaciones'] ?? '')) ?></textarea>
                </div>
            </div>

            <button class="btn btn-accent w-100" type="submit"><i class="bi bi-check-lg"></i> Guardar factura</button>
        </div>
    </div>
</form>

<style>
.prod-suggestions { position:absolute; z-index:1050; width:100%; }
.suggestion-item { padding:4px 8px; cursor:pointer; font-size:12px; line-height:1.15; border-bottom:1px solid #eee; background:#fff; }
.suggestion-item:hover { background:#f0f0f0; }
.suggestion-item:last-child { border-radius:0 0 6px 6px; }
#itemsTable { font-size:.72rem; }
#itemsTable th, #itemsTable td { padding:.14rem .25rem!important; line-height:1.12; vertical-align:middle; }
#itemsTable th:nth-child(1) { min-width:240px; width:34%; }
#itemsTable th:nth-child(2) { min-width:135px; width:18%; }
#itemsTable th:nth-child(3) { width:54px; }
#itemsTable th:nth-child(4) { width:94px; }
#itemsTable th:nth-child(5) { width:62px; }
#itemsTable th:nth-child(6) { width:88px; }
#itemsTable th:nth-child(7) { width:30px; }
#itemsTable .form-control, #itemsTable .form-select { min-height:1.55rem; padding:.1rem .25rem; font-size:.72rem; line-height:1.1; }
#itemsTable .input-group-text { padding:.1rem .25rem; font-size:.7rem; }
#itemsTable .btn-sm { padding:.08rem .22rem; font-size:.7rem; line-height:1.1; }
#itemsTable .prod-input { min-width:220px; }
#itemsTable .variedad-select { min-width:128px; }
#itemsTable .line-total { white-space:nowrap; padding-top:.12rem!important; }
</style>

<script>
let rowCounter = 1;
const COMPRA_PROD_SEARCH_LIMIT = 50;

// Autocompletado de proveedor desde la tabla proveedo.
(function() {
    const input = document.getElementById('proveedorSearch');
    const results = document.getElementById('proveedorResults');
    if (!input || !results) return;
    const esc = function(s) {
        const d = document.createElement('div');
        d.textContent = s || '';
        return d.innerHTML;
    };
    let t = null;
    input.addEventListener('input', function() {
        clearTimeout(t);
        const q = this.value.trim();
        if (q.length < 2) { results.style.display = 'none'; return; }
        t = setTimeout(function() {
            fetch('/admin/compras/buscar-proveedores?q=' + encodeURIComponent(q))
                .then(function(r) { return r.json(); })
                .then(function(data) {
                    results.innerHTML = '';
                    if (!data || !data.length) {
                        results.innerHTML = '<span class="list-group-item list-group-item-action text-muted small">Sin resultados: completá CUIT y razón manualmente</span>';
                    } else {
                        data.forEach(function(p) {
                            const a = document.createElement('a');
                            a.className = 'list-group-item list-group-item-action';
                            a.href = '#';
                            a.innerHTML = '<div><strong>' + esc(p.razon) + '</strong></div>'
                                + '<div class="small text-muted">CUIT: ' + esc(p.cuit || '-') + (p.codprove ? ' · Cód: ' + esc(p.codprove) : '') + '</div>';
                            a.addEventListener('click', function(e) {
                                e.preventDefault();
                                document.getElementById('cuitProveedor').value = p.cuit || '';
                                document.getElementById('razonProveedor').value = p.razon || '';
                                input.value = p.razon || '';
                                results.style.display = 'none';
                            });
                            results.appendChild(a);
                        });
                    }
                    results.style.display = 'block';
                })
                .catch(function() { results.style.display = 'none'; });
        }, 250);
    });
    document.addEventListener('click', function(e) {
        if (!input.contains(e.target) && !results.contains(e.target)) {
            results.style.display = 'none';
        }
    });
})();

document.addEventListener('DOMContentLoaded', function() {
    <?php if ($items): ?>
        <?php foreach ($items as $it): ?>
            addRow({
                idprodu: <?= (int)($it['idprodu'] ?? 0) ?>,
                idcodgusto: <?= (int)($it['idcodgusto'] ?? 0) ?>,
                product_name: <?= json_encode((string)($it['product_name'] ?? ($it['codprodu'] ?? ''))) ?>,
                nomgusto: <?= json_encode((string)($it['nomgusto'] ?? '')) ?>,
                qty: <?= (float)($it['qty'] ?? 1) ?>,
                unit_cost: <?= (float)($it['unit_cost'] ?? 0) ?>,
                precomp: <?= (float)($it['unit_cost'] ?? 0) ?>,
                bonif_pct: <?= (float)($it['bonif_pct'] ?? 0) ?>,
                variants: <?= json_encode($it['variants'] ?? [], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE) ?>
            });
        <?php endforeach; ?>
    <?php else: ?>
        addRow();
    <?php endif; ?>
    recalcular();
});

function addRow(data) {
    const tbody = document.getElementById('itemsBody');
    const row = document.createElement('tr');
    row.className = 'item-row';
    const name = data ? data.product_name || '' : '';
    const idcodgusto = data ? (data.idcodgusto || '') : '';
    const nomgusto = data ? (data.nomgusto || '') : '';
    const qty = data ? data.qty : 1;
    const cost = data ? (data.unit_cost || data.precomp || 0) : 0;
    const bonif = data ? (data.bonif_pct || 0) : 0;
    row.innerHTML = `
        <td>
            <input class="form-control form-control-sm prod-input" name="item_name[]" placeholder="Buscar producto por nombre, código o ID..." autocomplete="off" value="${esc(name)}" title="${esc(name)}" />
            <input type="hidden" name="item_idprodu[]" class="idprodu" value="${data ? data.idprodu || '' : ''}" />
            <div class="prod-suggestions"></div>
        </td>
        <td>
            <select class="form-select form-select-sm variedad-select">
                <option value="">—</option>
            </select>
            <input type="hidden" class="idcodgusto" name="item_idcodgusto[]" value="" />
        </td>
        <td><input class="form-control form-control-sm qty-input" name="item_qty[]" type="number" value="${qty}" min="0" step="1" /></td>
        <td>
            <div class="input-group input-group-sm">
                <span class="input-group-text">$</span>
                <input class="form-control form-control-sm cost-input" name="item_cost[]" type="number" value="${cost}" min="0" step="0.01" />
            </div>
        </td>
        <td>
            <div class="input-group input-group-sm">
                <input class="form-control form-control-sm bonif-input" name="item_bonif[]" type="number" value="${bonif}" min="0" max="100" step="0.01" />
                <span class="input-group-text">%</span>
            </div>
        </td>
        <td class="text-end line-total pt-3 small">$0,00</td>
        <td><button class="btn btn-sm btn-outline-danger" type="button" onclick="removeRow(this)"><i class="bi bi-x"></i></button></td>
    `;
    tbody.appendChild(row);
    setupRow(row);
    const vs = row.querySelector('.variedad-select');
    const variedadHidden = row.querySelector('.idcodgusto');
    if (data && Array.isArray(data.variants) && data.variants.length) {
        const options = ['<option value="">—</option>'];
        data.variants.forEach(function(v) {
            const id = parseInt(v.idcodgusto) || 0;
            const label = (v.nomgusto || '') + (v.codscan ? ' (' + v.codscan + ')' : '') + (Number(v.discont || 0) === 1 ? ' · DISCONTINUADO' : '');
            options.push('<option value="' + id + '" data-gusto="' + id + '" data-idprodu="' + (data.idprodu || '') + '">' + esc(label) + '</option>');
        });
        vs.innerHTML = options.join('');
    }
    if (data && data.idcodgusto && nomgusto) {
        if (!Array.from(vs.options).some(function(opt) { return String(opt.value) === String(data.idcodgusto); })) {
            const opt = document.createElement('option');
            opt.value = String(data.idcodgusto);
            opt.dataset.gusto = String(data.idcodgusto);
            opt.dataset.idprodu = String(data.idprodu || '');
            opt.textContent = nomgusto;
            vs.appendChild(opt);
        }
        vs.value = String(data.idcodgusto);
    }
    if (variedadHidden && data && data.idcodgusto) variedadHidden.value = String(data.idcodgusto);
    if (data && data.lockVariety && data.idcodgusto && nomgusto) {
        vs.innerHTML = '<option value="' + data.idcodgusto + '" data-gusto="' + data.idcodgusto + '" data-idprodu="' + (data.idprodu || '') + '" selected>' + esc(nomgusto) + '</option>';
        vs.dataset.locked = '1';
        vs.disabled = true;
        if (variedadHidden) variedadHidden.value = String(data.idcodgusto);
    }
    rowCounter++;
    recalcular();
}

function setupRow(row) {
    const input = row.querySelector('.prod-input');
    const suggestions = row.querySelector('.prod-suggestions');
    const idprodu = row.querySelector('.idprodu');
    const variedadSelect = row.querySelector('.variedad-select');
    const variedadHidden = row.querySelector('.idcodgusto');
    const qtyInput = row.querySelector('.qty-input');
    const costInput = row.querySelector('.cost-input');
    const bonifInput = row.querySelector('.bonif-input');

    let timer;
    input.addEventListener('input', function() {
        clearTimeout(timer);
        const val = this.value.trim();
        if (val.length < 2) { suggestions.innerHTML = ''; return; }
        timer = setTimeout(() => searchProducts(val, suggestions, row), 250);
    });

    input.addEventListener('keydown', function(e) {
        if (e.key === 'Enter') {
            e.preventDefault();
            clearTimeout(timer);
            const val = this.value.trim();
            if (val.length >= 2) { searchProducts(val, suggestions, row); }
        }
    });

    input.addEventListener('blur', function() {
        setTimeout(() => suggestions.innerHTML = '', 300);
    });

    variedadSelect.addEventListener('change', function() {
        if (variedadSelect.dataset.locked === '1') return;
        const opt = this.selectedOptions[0];
        idprodu.value = opt && opt.dataset.idprodu ? opt.dataset.idprodu : idprodu.value;
        if (variedadHidden) variedadHidden.value = opt && opt.dataset.gusto ? opt.dataset.gusto : '';
        variedadSelect.disabled = !(opt && opt.dataset.gusto);
    });

    qtyInput.addEventListener('input', recalcular);
    costInput.addEventListener('input', recalcular);
    bonifInput.addEventListener('input', recalcular);
}

function searchProducts(q, container, row) {
    fetch('/admin/compras/productos?q=' + encodeURIComponent(q) + '&limit=' + COMPRA_PROD_SEARCH_LIMIT)
        .then(r => r.json())
        .then(data => {
            container.innerHTML = '';
            if (!data || data.length === 0) {
                container.innerHTML = '<div class="suggestion-item text-muted">Sin resultados</div>';
                return;
            }
            if (data.length === 1 && data[0].matched_variant && String(data[0].matched_variant.codscan || '').trim() === q.trim()) {
                selectProduct(data[0], row, container);
                return;
            }
            data.forEach(p => {
                const div = document.createElement('div');
                div.className = 'suggestion-item';
                const costStr = p.precomp ? '$' + Number(p.precomp).toLocaleString('es-AR', {minimumFractionDigits:2}) : '';
                const provStr = p.codprodup ? ' Prov:' + esc(p.codprodup) : '';
                const barStr = p.matched_variant && p.matched_variant.codscan ? ' BAR:' + esc(p.matched_variant.codscan) : '';
                div.innerHTML = '<strong>' + esc(p.produ) + '</strong> <span class="text-muted">(' + esc(p.codprodu) + ')' + provStr + barStr + ' ' + costStr + '</span>';
                div.addEventListener('mousedown', function(e) {
                    e.preventDefault();
                    selectProduct(p, row, container);
                });
                container.appendChild(div);
            });
            if (data.length >= COMPRA_PROD_SEARCH_LIMIT) {
                const more = document.createElement('div');
                more.className = 'suggestion-item text-muted';
                more.textContent = 'Puede haber más resultados: escribí más caracteres o el código exacto.';
                container.appendChild(more);
            }
        });
}

function selectProduct(p, row, container) {
    const productInput = row.querySelector('.prod-input');
    productInput.value = p.produ || '';
    productInput.title = p.produ || '';
    row.querySelector('.idprodu').value = p.idprodu || '';
    container.innerHTML = '';
    row.querySelector('.cost-input').value = p.precomp || 0;
    recalcular();

    const vs = row.querySelector('.variedad-select');
    const hidden = row.querySelector('.idcodgusto');
    vs.innerHTML = '<option value="">—</option>';
    vs.disabled = false;
    delete vs.dataset.locked;
    if (hidden) hidden.value = '';
    row.querySelector('.idprodu').value = p.idprodu || '';
    if (p.variants && p.variants.length > 0) {
        let selectedIdx = -1;
        p.variants.forEach((v, i) => {
            const opt = document.createElement('option');
            opt.value = v.idcodgusto || '';
            opt.dataset.gusto = v.idcodgusto || '';
            opt.dataset.idprodu = p.idprodu || '';
            opt.textContent = (v.nomgusto || '') + (v.codscan ? ' (' + v.codscan + ')' : '') + (Number(v.discont || 0) === 1 ? ' · DISCONTINUADO' : '');
            vs.appendChild(opt);
            if (p.matched_variant && String(v.idcodgusto) === String(p.matched_variant.idcodgusto)) {
                selectedIdx = i + 1;
            }
        });
        if (p.matched_variant && selectedIdx < 0) {
            const opt = document.createElement('option');
            opt.value = p.matched_variant.idcodgusto || '';
            opt.dataset.gusto = p.matched_variant.idcodgusto || '';
            opt.dataset.idprodu = p.idprodu || '';
            opt.textContent = (p.matched_variant.nomgusto || '') + (p.matched_variant.codscan ? ' (' + p.matched_variant.codscan + ')' : '') + (Number(p.matched_variant.discont || 0) === 1 ? ' · DISCONTINUADO' : '');
            vs.appendChild(opt);
            selectedIdx = vs.options.length - 1;
        }
        vs.selectedIndex = selectedIdx > 0 ? selectedIdx : 1;
        if (hidden) hidden.value = vs.value || '';
        if (p.matched_variant && p.matched_variant.idcodgusto) {
            // Una coincidencia exacta de codscan fija esa variedad en esta línea.
            vs.value = String(p.matched_variant.idcodgusto);
            vs.disabled = true;
            vs.dataset.locked = '1';
            if (hidden) hidden.value = vs.value;
        }
        vs.dispatchEvent(new Event('change'));
    } else if (p.matched_variant && p.matched_variant.idcodgusto) {
        const opt = document.createElement('option');
        opt.value = p.matched_variant.idcodgusto;
        opt.dataset.gusto = p.matched_variant.idcodgusto;
        opt.dataset.idprodu = p.idprodu || '';
        opt.textContent = (p.matched_variant.nomgusto || '') + (p.matched_variant.codscan ? ' (' + p.matched_variant.codscan + ')' : '') + (Number(p.matched_variant.discont || 0) === 1 ? ' · DISCONTINUADO' : '');
        vs.appendChild(opt);
        vs.selectedIndex = 1;
        vs.disabled = true;
        vs.dataset.locked = '1';
        if (hidden) hidden.value = vs.value;
    }
}

function removeRow(btn) {
    const rows = document.querySelectorAll('.item-row');
    if (rows.length <= 1) return;
    btn.closest('tr').remove();
    recalcular();
}

function recalcular() {
    let totalLineas = 0;
    document.querySelectorAll('.item-row').forEach(row => {
        const qty = parseFloat(row.querySelector('.qty-input').value) || 0;
        const cost = parseFloat(row.querySelector('.cost-input').value) || 0;
        const bonifRaw = parseFloat(row.querySelector('.bonif-input').value) || 0;
        const bonif = Math.min(100, Math.max(0, bonifRaw));
        const line = qty * cost * (1 - bonif / 100);
        totalLineas += line;
        row.querySelector('.line-total').textContent = '$' + line.toLocaleString('es-AR', {minimumFractionDigits:2});
    });
    const foot = document.getElementById('itemsFootTotal');
    if (foot) foot.textContent = '$' + totalLineas.toLocaleString('es-AR', {minimumFractionDigits:2});
}

// ── Plazo de pago ──
// Total del comprobante = neto + no gravado + exento + otros tributos + IVA.
function parseImporte(v) {
    if (v === null || v === undefined) return 0;
    return parseFloat(String(v).replace(',', '.')) || 0;
}
function calcTotalCompra() {
    var total = parseImporte(document.getElementById('imp_neto_gravado').value)
        + parseImporte(document.getElementById('imp_no_gravado').value)
        + parseImporte(document.getElementById('imp_exento').value)
        + parseImporte(document.getElementById('otros_tributos').value)
        + parseImporte(document.getElementById('imp_iva').value);
    var el = document.getElementById('imp_total');
    if (el) el.value = total.toFixed(2);
    calcFletePct();
    if (typeof previewPlazo === 'function') previewPlazo();
}
document.querySelectorAll('.importe-input').forEach(function(el) {
    if (el.name !== 'imp_total' && el.id !== 'imp_neto_gravado' && el.id !== 'imp_iva') el.addEventListener('input', calcTotalCompra);
});
var netoGravadoInput = document.getElementById('imp_neto_gravado');
var ivaInput = document.getElementById('imp_iva');
if (netoGravadoInput && ivaInput) {
    netoGravadoInput.addEventListener('input', function() {
        var neto = parseImporte(this.value);
        ivaInput.value = (Math.round((neto * 0.21 + Number.EPSILON) * 100) / 100).toFixed(2);
        calcTotalCompra();
    });
    ivaInput.addEventListener('input', function() {
        calcTotalCompra();
    });
}

// % del flete sobre el neto gravado (solo informativo: el flete no suma al total).
function calcFletePct() {
    var monto = parseImporte(document.getElementById('fleteMonto').value);
    var neto = parseImporte(document.getElementById('imp_neto_gravado').value);
    var el = document.getElementById('fletePct');
    if (el) el.value = (monto > 0 && neto > 0) ? (monto / neto * 100).toFixed(2) : '';
}
document.getElementById('fleteMonto').addEventListener('input', calcFletePct);
document.addEventListener('DOMContentLoaded', calcTotalCompra);

// Buscador de transporte (tabla transporte).
(function() {
    var input = document.getElementById('fleteTransporteSearch');
    var results = document.getElementById('fleteTransporteResults');
    if (!input || !results) return;
    var esc = function(s) {
        var d = document.createElement('div');
        d.textContent = s || '';
        return d.innerHTML;
    };
    var t = null;
    input.addEventListener('input', function() {
        document.getElementById('fleteTransporteId').value = '0';
        document.getElementById('fleteTransporteNombre').value = this.value.trim();
        clearTimeout(t);
        var q = this.value.trim();
        if (q.length < 2) { results.style.display = 'none'; return; }
        t = setTimeout(function() {
            fetch('/admin/compras/buscar-transportes?q=' + encodeURIComponent(q))
                .then(function(r) { return r.json(); })
                .then(function(data) {
                    results.innerHTML = '';
                    if (!data || !data.length) {
                        results.innerHTML = '<span class="list-group-item list-group-item-action text-muted small">Sin resultados: queda el nombre escrito</span>';
                    } else {
                        data.forEach(function(tr) {
                            var a = document.createElement('a');
                            a.className = 'list-group-item list-group-item-action';
                            a.href = '#';
                            a.innerHTML = '<strong>' + esc(tr.nomtranspor) + '</strong>';
                            a.addEventListener('click', function(e) {
                                e.preventDefault();
                                input.value = tr.nomtranspor || '';
                                document.getElementById('fleteTransporteId').value = tr.idtranspor || 0;
                                document.getElementById('fleteTransporteNombre').value = tr.nomtranspor || '';
                                results.style.display = 'none';
                            });
                            results.appendChild(a);
                        });
                    }
                    results.style.display = 'block';
                })
                .catch(function() { results.style.display = 'none'; });
        }, 250);
    });
    document.addEventListener('click', function(e) {
        if (!input.contains(e.target) && !results.contains(e.target)) {
            results.style.display = 'none';
        }
    });
})();

function plazoDiasArray() {
    return (document.getElementById('plazoDias').value || '')
        .split(',')
        .map(s => parseInt(s.trim(), 10))
        .filter(n => !isNaN(n) && n >= 0);
}

function previewPlazo() {
    const box = document.getElementById('plazoPreview');
    if (!box) return;
    const cuotas = Math.max(1, parseInt(document.getElementById('plazoCuotas').value, 10) || 1);
    const dias = plazoDiasArray();
    const total = parseFloat(document.getElementById('imp_total').value) || 0;
    const fechaVal = document.getElementById('fecha').value;
    if (!fechaVal || total <= 0) { box.innerHTML = ''; return; }
    const base = new Date(fechaVal + 'T00:00:00');
    const monto = Math.round((total / cuotas) * 100) / 100;
    let html = '<table class="table table-sm table-borderless mb-0"><tbody>';
    let acum = 0;
    for (let i = 0; i < cuotas; i++) {
        const d = dias.length ? (dias[i] !== undefined ? dias[i] : dias[dias.length - 1]) : 0;
        const f = new Date(base); f.setDate(f.getDate() + d);
        const esUltima = i === cuotas - 1;
        const importe = esUltima ? Math.round((total - acum) * 100) / 100 : monto;
        acum += importe;
        html += '<tr><td class="text-muted">Cuota ' + (i + 1) + (d > 0 ? ' (a ' + d + ' días)' : ' (contado)') + '</td><td class="text-end">' + f.toLocaleDateString('es-AR') + '</td><td class="text-end fw-bold">$' + importe.toLocaleString('es-AR', {minimumFractionDigits: 2}) + '</td></tr>';
    }
    box.innerHTML = html + '</tbody></table>';
}

['plazoCuotas', 'plazoDias', 'imp_total', 'fecha'].forEach(id => {
    const el = document.getElementById(id);
    if (el) el.addEventListener('input', previewPlazo);
});
document.addEventListener('DOMContentLoaded', previewPlazo);

document.addEventListener('change', function(e) {
    if (e.target && e.target.id === 'idcta1Sel') {
        document.getElementById('nuevaCuentaBox').classList.toggle('d-none', parseInt(e.target.value) > 0);
    }
});

function esc(s) { return String(s).replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;'); }
</script>

<?php if (!$isEdit): ?>
<script>
let _html5QrCode = null;

function loadHtml5QrLib(cb){
    if (typeof Html5Qrcode !== 'undefined'){ cb(); return; }
    const s = document.createElement('script');
    s.src = 'https://cdnjs.cloudflare.com/ajax/libs/html5-qrcode/2.3.8/html5-qrcode.min.js';
    s.onload = cb;
    s.onerror = function(){ showScanError('No se pudo cargar el lector de QR.'); };
    document.head.appendChild(s);
}

function showScanError(msg){
    const e = document.getElementById('qrScanError');
    if (e){ e.textContent = msg || ''; e.style.display = msg ? 'block' : 'none'; }
}

function stopScanner(){
    if (_html5QrCode){
        _html5QrCode.stop().then(function(){ try{ _html5QrCode.clear(); }catch(x){} }).catch(function(){});
        _html5QrCode = null;
    }
    const area = document.getElementById('qrScannerArea');
    if (area) area.style.display = 'none';
}

function startWithConfig(config){
    _html5QrCode = new Html5Qrcode('qrReader');
    const input = document.getElementById('qrInput');
    return _html5QrCode.start(
        config,
        { fps: 10, qrbox: { min: 250, max: 460 } },
        function(decoded){
            if (input){ input.value = decoded; }
            stopScanner();
            const form = document.getElementById('qrForm');
            if (form){ form.submit(); }
        },
        function(){ /* onFrameError: silenciado */ }
    );
}

function startScanner(){
    const area = document.getElementById('qrScannerArea');
    if (area) area.style.display = 'block';
    showScanError('');

    loadHtml5QrLib(function(){
        if (_html5QrCode){ try{ _html5QrCode.clear(); }catch(x){} _html5QrCode = null; }
        const mobileOrTablet = isMobileOrTablet();
        const configs = mobileOrTablet
            ? [{ facingMode: { exact: 'environment' } }, { facingMode: { ideal: 'environment' } }]
            : [{ facingMode: { ideal: 'user' } }, { facingMode: 'user' }];

        function tryConfig(index, lastError){
            if (index >= configs.length){
                const cameraName = mobileOrTablet ? 'trasera' : 'del equipo';
                showScanError('No se pudo iniciar la cámara ' + cameraName + ': ' + (lastError && lastError.message ? lastError.message : lastError));
                return;
            }
            startWithConfig(configs[index]).catch(function(e){
                if (_html5QrCode){ try{ _html5QrCode.clear(); }catch(x){} _html5QrCode = null; }
                tryConfig(index + 1, e);
            });
        }

        tryConfig(0, null);
    });
}

function isMobileOrTablet(){
    if (navigator.userAgentData && navigator.userAgentData.mobile){ return true; }
    const ua = navigator.userAgent || '';
    const mobileUa = /Android|iPhone|iPad|iPod|Mobile|Tablet/i.test(ua);
    const ipadOs = navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1;
    return mobileUa || ipadOs;
}

document.addEventListener('DOMContentLoaded', function(){
    const btn = document.getElementById('btnScanQr');
    if (btn){
        btn.addEventListener('click', function(e){
            e.preventDefault();
            startScanner();
        });
        btn.addEventListener('keydown', function(e){
            if (e.key === 'Enter' || e.keyCode === 13){
                e.preventDefault();
                startScanner();
            }
        });
    }
});
</script>
<?php endif; ?>
