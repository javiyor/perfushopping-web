<?php
$list = $list ?? [];
$q = (string)($q ?? '');
$codepar = (int)($codepar ?? 0);
$stockFilter = (string)($stockFilter ?? '');
$codrub = (int)($codrub ?? 0);
$codsub = (int)($codsub ?? 0);
$codprove = trim((string)($codprove ?? ''));
$iddepo = (int)($iddepo ?? 0);
$desde = (string)($desde ?? '');
$hasta = (string)($hasta ?? '');
$rubros = $rubros ?? [];
$subrubros = $subrubros ?? [];
$proveedores = $proveedores ?? [];
$depositos = $depositos ?? [];
$stockFilters = ['' => 'Todos', 'sin_stock' => 'Sin stock', 'bajo_stock' => 'Stock bajo (≤5)', 'con_stock' => 'Con stock'];
$enweb = (string)($enweb ?? '');
$webFilters = ['' => 'Web: todos', '1' => 'Publicados', '0' => 'No publicados'];
$discontinuados = (string)($discontinuados ?? '');
$discontinuadosFilters = ['' => 'Estado: todos', '0' => 'No discontinuados', '1' => 'Discontinuados'];
$isSuper = ($adminUser['rol'] ?? '') === 'superadmin';
$page = (int)($page ?? 1);
$lastPage = (int)($lastPage ?? 1);
$perPage = (int)($perPage ?? 500);
$total = (int)($total ?? 0);
$perPageOptions = $perPageOptions ?? [50, 80, 100, 200, 300, 500];
$qs = static function (array $overrides = []) use ($q, $codepar, $stockFilter, $codrub, $codsub, $codprove, $iddepo, $desde, $hasta, $enweb, $discontinuados, $perPage): string {
    $p = [
        'q' => $q, 'codepar' => $codepar, 'stock' => $stockFilter,
        'codrub' => $codrub, 'codsub' => $codsub, 'codprove' => $codprove,
        'iddepo' => $iddepo, 'desde' => $desde, 'hasta' => $hasta, 'enweb' => $enweb,
        'discontinuados' => $discontinuados, 'per_page' => $perPage,
    ];
    foreach ($overrides as $k => $v) {
        $p[$k] = $v;
    }
    foreach ($p as $k => $v) {
        if ($v === '' || $v === 0) unset($p[$k]);
    }
    return http_build_query($p);
};
?>
<style>
.stock-located-row { outline:3px solid #0d6efd; outline-offset:-3px; background-color:#cfe2ff !important; }
.stock-table tbody td:nth-child(11), .stock-table tbody td:nth-child(12) { font-size:1.1rem; font-weight:600; }
.stock-table tbody td:nth-child(11) .badge { min-width:2.3rem; padding:.4em .55em; font-size:.95rem; }
.stock-table tfoot td:nth-child(11), .stock-table tfoot td:nth-child(12) { font-size:1rem; }
@media (max-width: 768px) {
    .stock-table tbody td:nth-child(11), .stock-table tbody td:nth-child(12) { font-size:1rem; }
    .stock-table tbody td:nth-child(11) .badge { font-size:.9rem; }
}
</style>
<div class="d-flex justify-content-between align-items-start mb-3">
    <div>
        <h4 class="fw-bold mb-1">Stock</h4>
        <p class="text-muted small">Control de inventario</p>
    </div>
    <div class="d-flex gap-2 flex-wrap justify-content-end">
        <form method="post" action="/admin/stock/recalcular" onsubmit="return confirm('Recalcular todo el stock desde los movimientos?')">
            <input type="hidden" name="_csrf" value="<?= htmlspecialchars($csrf ?? '') ?>" />
            <button class="btn btn-outline-secondary btn-sm" type="submit"><i class="bi bi-arrow-repeat"></i> Recalcular</button>
        </form>
        <a class="btn btn-outline-secondary btn-sm" href="/admin/nota-pedido"><i class="bi bi-list-ul"></i> Notas generadas</a>
        <a class="btn btn-outline-info btn-sm" href="/admin/stock/reposicion"><i class="bi bi-arrow-left-right"></i> Reposición entre depósitos</a>
        <button class="btn btn-accent btn-sm" id="btnNotaPedido" onclick="irANotaPedido()"><i class="bi bi-file-text"></i> Nota de pedido <span id="npCount" class="badge bg-light text-dark" style="display:none"></span></button>
        <button class="btn btn-outline-secondary btn-sm" id="btnNpLimpiar" type="button" title="Limpiar cantidades acumuladas de todas las páginas"><i class="bi bi-x-lg"></i></button>
        <a class="btn btn-outline-primary btn-sm" href="/admin/stock/ajuste#historialStock"><i class="bi bi-clock-history"></i> Movimientos por grupo</a>
        <a class="btn btn-accent btn-sm" href="/admin/stock/ajuste"><i class="bi bi-pencil-square"></i> Ajuste manual</a>
        <a class="btn btn-outline-success btn-sm" href="/admin/stock/exportar-excel?<?= htmlspecialchars($_SERVER['QUERY_STRING'] ?? '') ?>" onclick="return irStockExport(this.href)"><i class="bi bi-file-earmark-excel"></i> Excel</a>
            <a class="btn btn-outline-primary btn-sm" href="/admin/stock/imprimir?<?= htmlspecialchars($_SERVER['QUERY_STRING'] ?? '') ?>" onclick="return irStockExport(this.href)"><i class="bi bi-printer"></i> Imprimir</a>
        <?php if ($isSuper): ?>
            <button class="btn btn-outline-danger btn-sm" onclick="eliminarDiscontinuadas()"><i class="bi bi-trash"></i> Eliminar disc.</button>
        <?php endif; ?>
    </div>
</div>

<div class="card shadow-sm mb-3">
    <div class="card-body py-2">
        <div class="input-group input-group-sm">
            <input class="form-control" type="search" id="stockLocateInput" placeholder="Ubicar por código de barra o descripción en esta página…" autocomplete="off" />
            <button class="btn btn-outline-primary" type="button" id="stockLocateButton"><i class="bi bi-crosshair"></i> Ubicar</button>
        </div>
        <div class="small text-muted mt-1">Ubica y resalta el producto en los resultados actuales, sin cambiar los filtros ni la consulta.</div>
        <div class="small mt-1" id="stockLocateStatus" aria-live="polite"></div>
    </div>
</div>

<div class="card shadow-sm mb-3">
    <div class="card-body">
        <form method="get" action="/admin/stock" class="row g-2">
            <div class="col-lg-3">
                <input class="form-control form-control-sm" name="q" value="<?= htmlspecialchars($q) ?>" placeholder="Buscar producto..." />
            </div>
            <div class="col-lg-2">
                <select class="form-select form-select-sm" name="codprove">
                    <option value="">Todos los proveedores</option>
                    <?php foreach ($proveedores as $p): ?>
                        <option value="<?= htmlspecialchars((string)($p['codprove'] ?? '')) ?>" <?= $codprove === (string)($p['codprove'] ?? '') ? 'selected' : '' ?>><?= htmlspecialchars($p['nomprovee'] ?? '') ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-lg-2">
                <select class="form-select form-select-sm" name="codsub">
                    <option value="0">Todas las marcas</option>
                    <?php foreach ($subrubros as $s): ?>
                        <option value="<?= (int)$s['codsub'] ?>" <?= $codsub === (int)$s['codsub'] ? 'selected' : '' ?>><?= htmlspecialchars($s['nomsub'] ?? '') ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-lg-2">
                <select class="form-select form-select-sm" name="codrub">
                    <option value="0">Todas las categorías</option>
                    <?php foreach ($rubros as $r): ?>
                        <option value="<?= (int)$r['codrub'] ?>" <?= $codrub === (int)$r['codrub'] ? 'selected' : '' ?>><?= htmlspecialchars($r['nomrub'] ?? '') ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-lg-2">
                <select class="form-select form-select-sm" name="stock">
                    <?php foreach ($stockFilters as $v => $l): ?>
                        <option value="<?= htmlspecialchars($v) ?>" <?= $stockFilter === $v ? 'selected' : '' ?>><?= htmlspecialchars($l) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-lg-2">
                <select class="form-select form-select-sm" name="enweb" title="Publicación web">
                    <?php foreach ($webFilters as $v => $l): ?>
                        <option value="<?= htmlspecialchars($v) ?>" <?= $enweb === (string)$v ? 'selected' : '' ?>><?= htmlspecialchars($l) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-lg-2">
                <select class="form-select form-select-sm" name="discontinuados" title="Estado de discontinuado">
                    <?php foreach ($discontinuadosFilters as $v => $label): ?>
                        <option value="<?= htmlspecialchars($v) ?>" <?= $discontinuados === $v ? 'selected' : '' ?>><?= htmlspecialchars($label) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-lg-2">
                <select class="form-select form-select-sm" name="iddepo">
                    <option value="0">Todos los depósitos</option>
                    <?php foreach ($depositos as $d): ?>
                        <option value="<?= (int)$d['iddepo'] ?>" <?= $iddepo === (int)$d['iddepo'] ? 'selected' : '' ?>><?= htmlspecialchars($d['nomdepo'] ?? '') ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-lg-2">
                <input type="date" class="form-control form-control-sm" name="desde" value="<?= htmlspecialchars($desde) ?>" />
            </div>
            <div class="col-lg-2">
                <input type="date" class="form-control form-control-sm" name="hasta" value="<?= htmlspecialchars($hasta) ?>" />
            </div>
            <div class="col-lg-1">
                <button class="btn btn-accent btn-sm w-100" type="submit"><i class="bi bi-search"></i></button>
            </div>
            <div class="col-lg-1">
                <?php if ($q !== '' || $codprove !== '' || $codsub > 0 || $codrub > 0 || $stockFilter !== '' || $iddepo > 0 || $enweb !== '' || $discontinuados !== ''): ?>
                    <a class="btn btn-outline-secondary btn-sm w-100" href="/admin/stock?desde=<?= urlencode($desde) ?>&hasta=<?= urlencode($hasta) ?>">Limpiar</a>
                <?php endif; ?>
            </div>
            <div class="col-12">
                <details>
                    <summary class="small text-muted" style="cursor:pointer">Columnas a descargar / imprimir (por defecto: Producto, Variedad, Código y Stock)</summary>
                    <div class="d-flex flex-wrap gap-3 mt-1">
                        <?php $colsMap = $colsMap ?? []; $colsSel = $colsSel ?? ['produ', 'nomgusto', 'codigo', 'stock_deposito']; ?>
                        <?php foreach ($colsMap as $ck => $cl): ?>
                            <label class="small"><input type="checkbox" class="form-check-input col-sel" name="cols[]" value="<?= htmlspecialchars($ck) ?>" <?= in_array($ck, $colsSel, true) ? 'checked' : '' ?> /> <?= htmlspecialchars($cl) ?></label>
                        <?php endforeach; ?>
                    </div>
                </details>
            </div>
        </form>
    </div>
</div>

<div class="card shadow-sm">
    <div class="table-responsive">
        <table class="table table-admin table-hover mb-0 stock-table" style="font-size:13px">
            <thead>
                <tr>
                    <th style="width:40px"></th>
                    <th style="min-width:200px">Producto</th>
                    <th>Variedad</th>
                    <th>Sucursal</th>
                    <th>Código</th>
                    <th>Proveedor</th>
                    <th>Marca</th>
                    <th>Categoría</th>
                    <th class="text-end">Precio</th>
                    <th class="text-end">Costo</th>
                    <th class="text-center" style="width:55px">Stock</th>
                    <th class="text-center" style="width:60px">Ventas</th>
                    <th class="text-center" style="width:60px">Pedir</th>
                    <th class="text-center" style="width:38px">Disc.</th>
                    <th style="width:50px"></th>
                </tr>
            </thead>
            <tbody>
                <?php if (!$list): ?>
                    <tr><td colspan="15" class="text-muted text-center">Sin productos.</td></tr>
                <?php else: ?>
                    <?php
                    $prevId = -1;
                    $totalStockValor = 0.0;
                    $totalVendidoValor = 0.0;
                    ?>
                    <?php foreach ($list as $p): ?>
                        <?php $gid = (int)($p['idcodgusto'] ?? 0); $isFirst = ($gid !== $prevId); $prevId = $gid; ?>
                        <?php $stock = (int)($p['stock_deposito'] ?? 0); ?>
                        <?php
                        $totalStockValor += $stock * (float)($p['precomp'] ?? 0);
                        $totalVendidoValor += (float)($p['total_vendido'] ?? 0) * (float)($p['precomp'] ?? 0);
                        ?>
                        <tr style="<?= $isFirst ? 'border-top:2px solid #adb5bd' : '' ?>"
                            data-stock-locate="<?= htmlspecialchars(mb_strtolower((string)($p['produ'] ?? '') . ' ' . (string)($p['codscan'] ?? '') . ' ' . (string)($p['codprodu'] ?? '') . ' ' . (string)($p['codprodup'] ?? ''), 'UTF-8'), ENT_QUOTES, 'UTF-8') ?>">
                            <td>
                                <?php if ($p['imagen'] ?? ''): ?>
                                    <img src="<?= htmlspecialchars(\Perfushopping\Web\Support\Format::uploadUrl((string)$p['imagen'])) ?>" style="width:32px;height:32px;object-fit:cover;border-radius:4px" alt="" />
                                <?php else: ?>
                                    <span class="text-muted"><i class="bi bi-image"></i></span>
                                <?php endif; ?>
                            </td>
                            <td><strong><?= htmlspecialchars((string)($p['produ'] ?? '-')) ?></strong><?php if ((int)($p['enweb'] ?? 1) !== 1): ?> <span class="badge bg-secondary" style="font-size:9px" title="No publicado en la web">No web</span><?php endif; ?></td>
                            <td class="small"><?= htmlspecialchars((string)($p['nomgusto'] ?? '-')) ?></td>
                            <td class="small text-muted"><?= htmlspecialchars((string)($p['nomdepo'] ?? '-')) ?></td>
                            <td class="small text-muted"><?= htmlspecialchars((string)($p['codscan'] ?: $p['codprodu'] ?? '')) ?></td>
                            <td class="small"><?= htmlspecialchars((string)($p['nomprovee'] ?? '-')) ?></td>
                            <td class="small"><?= htmlspecialchars((string)($p['nomsub'] ?? '-')) ?></td>
                            <td class="small"><?= htmlspecialchars((string)($p['nomrub'] ?? '-')) ?></td>
                            <td class="text-end small">$<?= number_format((float)($p['precio'] ?? 0), 2, ',', '.') ?></td>
                            <td class="text-end small text-muted">$<?= number_format((float)($p['precomp'] ?? 0), 2, ',', '.') ?></td>
                            <td class="text-center">
                                <?php if ($stock <= 0): ?>
                                    <span class="badge bg-danger">0</span>
                                <?php elseif ($stock <= 5): ?>
                                    <span class="badge bg-warning text-dark"><?= $stock ?></span>
                                <?php else: ?>
                                    <span class="badge bg-success"><?= $stock ?></span>
                                <?php endif; ?>
                            </td>
                            <td class="text-center"><?= (int)($p['total_vendido'] ?? 0) ?></td>
                            <td class="text-center">
                                <?php if ($isFirst): ?>
                                    <input type="number" class="form-control form-control-sm np-qty" style="width:55px;text-align:center" min="0" value="0"
                                        data-idprodu="<?= (int)($p['idprodu'] ?? 0) ?>"
                                        data-idcodgusto="<?= $gid ?>"
                                        data-producto="<?= htmlspecialchars((string)($p['produ'] ?? ''), ENT_QUOTES) ?>"
                                        data-variedad="<?= htmlspecialchars((string)($p['nomgusto'] ?? ''), ENT_QUOTES) ?>"
                                        data-codscan="<?= htmlspecialchars((string)($p['codscan'] ?? ''), ENT_QUOTES) ?>"
                                        data-codprodup="<?= htmlspecialchars((string)($p['codprodup'] ?? ''), ENT_QUOTES) ?>"
                                        data-precomp="<?= htmlspecialchars((string)($p['precomp'] ?? '0'), ENT_QUOTES) ?>" />
                                <?php endif; ?>
                            </td>
                            <td class="text-center">
                                <?php if ($isFirst): ?>
                                    <input type="checkbox" class="form-check-input np-disc" style="cursor:pointer"
                                        data-idcodgusto="<?= $gid ?>"
                                        <?= (int)($p['discont'] ?? 0) === 1 ? 'checked' : '' ?> />
                                <?php endif; ?>
                            </td>
                            <td><a class="btn btn-sm btn-outline-secondary" href="/admin/stock/<?= (int)($p['idprodu'] ?? 0) ?>"><i class="bi bi-eye"></i></a></td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
            <?php if ($list): ?>
                <tfoot class="table-light">
                    <tr>
                        <td colspan="10" class="text-end fw-bold">Total de esta página</td>
                        <td class="text-center fw-bold">$<?= number_format($totalStockValor, 2, ',', '.') ?></td>
                        <td class="text-center fw-bold">$<?= number_format($totalVendidoValor, 2, ',', '.') ?></td>
                        <td></td>
                        <td></td>
                        <td></td>
                    </tr>
                </tfoot>
            <?php endif; ?>
        </table>
    </div>
    <div class="card-footer d-flex justify-content-between align-items-center flex-wrap gap-2 small py-2">
        <span class="text-muted"><?= $total ?> filas &middot; P&aacute;gina <?= $page ?> de <?= $lastPage ?></span>
        <form method="get" action="/admin/stock" class="d-flex flex-wrap align-items-center gap-2">
            <?php foreach ([
                'q' => $q, 'codepar' => $codepar, 'stock' => $stockFilter, 'codrub' => $codrub,
                'codsub' => $codsub, 'codprove' => $codprove, 'iddepo' => $iddepo,
                'desde' => $desde, 'hasta' => $hasta, 'enweb' => $enweb, 'discontinuados' => $discontinuados,
            ] as $key => $value): if ($value !== '' && $value !== 0): ?>
                <input type="hidden" name="<?= htmlspecialchars($key) ?>" value="<?= htmlspecialchars((string)$value) ?>" />
            <?php endif; endforeach; ?>
            <?php foreach ($colsSel as $selectedColumn): ?>
                <input type="hidden" name="cols[]" value="<?= htmlspecialchars((string)$selectedColumn) ?>" />
            <?php endforeach; ?>
            <label class="d-flex align-items-center gap-1 mb-0">
                Filas
                <select class="form-select form-select-sm" name="per_page" style="width:auto" onchange="this.form.submit()">
                    <?php foreach ($perPageOptions as $option): ?>
                        <option value="<?= (int)$option ?>" <?= $perPage === (int)$option ? 'selected' : '' ?>><?= (int)$option ?></option>
                    <?php endforeach; ?>
                </select>
                por página
            </label>
            <label class="d-flex align-items-center gap-1 mb-0">
                Ir a página
                <input class="form-control form-control-sm" type="number" name="page" min="1" max="<?= $lastPage ?>" value="<?= $page ?>" required style="width:82px" />
                de <?= $lastPage ?>
            </label>
            <button class="btn btn-sm btn-outline-primary" type="submit">Ir</button>
        </form>
        <?php if ($lastPage > 1): ?><div class="d-flex gap-2">
            <?php if ($page > 1): ?>
                <a class="btn btn-sm btn-outline-secondary" href="/admin/stock?<?= $qs(['page' => $page - 1]) ?>">&laquo; Anterior</a>
            <?php endif; ?>
            <?php if ($page < $lastPage): ?>
                <a class="btn btn-sm btn-outline-secondary" href="/admin/stock?<?= $qs(['page' => $page + 1]) ?>">Siguiente &raquo;</a>
            <?php endif; ?>
        </div><?php endif; ?>
    </div>
</div>

<script>
function stockColsQuery() {
    const cols = [];
    document.querySelectorAll('.col-sel:checked').forEach(function(cb) { cols.push(cb.value); });
    const usados = cols.length ? cols : ['produ', 'nomgusto', 'codigo', 'stock_deposito'];
    const p = new URLSearchParams();
    usados.forEach(function(c) { p.append('cols[]', c); });
    return p.toString();
}
function irStockExport(base) {
    const qm = base.indexOf('?');
    const url = qm >= 0 ? base.substring(0, qm) : base;
    const params = new URLSearchParams(qm >= 0 ? base.substring(qm + 1) : '');
    params.delete('cols[]');
    const cur = params.toString();
    const extra = stockColsQuery();
    window.location.href = url + '?' + (cur ? cur + '&' : '') + extra;
    return false;
}
function ubicarProductoStock() {
    const input = document.getElementById('stockLocateInput');
    const status = document.getElementById('stockLocateStatus');
    const query = (input?.value || '').trim().toLocaleLowerCase('es');
    document.querySelectorAll('tr.stock-located-row').forEach(tr => tr.classList.remove('stock-located-row'));
    if (!query) {
        if (status) status.textContent = 'Ingresá un código de barra o una descripción.';
        return;
    }
    const rows = Array.from(document.querySelectorAll('tbody tr[data-stock-locate]'));
    const match = rows.find(tr => (tr.dataset.stockLocate || '').toLocaleLowerCase('es').includes(query));
    if (!match) {
        if (status) status.textContent = 'No se encontró en los resultados visibles. Los filtros y la consulta siguen intactos.';
        return;
    }
    match.classList.add('stock-located-row');
    match.scrollIntoView({behavior: 'smooth', block: 'center'});
    if (status) status.textContent = 'Producto ubicado en los resultados actuales.';
}
document.getElementById('stockLocateButton')?.addEventListener('click', ubicarProductoStock);
document.getElementById('stockLocateInput')?.addEventListener('keydown', function(e) {
    if (e.key === 'Enter') { e.preventDefault(); ubicarProductoStock(); }
});
function npKey(idprodu, idcodgusto) { return String(idprodu) + '|' + String(idcodgusto); }
function npLeerAcumulado() {
    try {
        const raw = sessionStorage.getItem('np_items');
        const arr = raw ? JSON.parse(raw) : [];
        return Array.isArray(arr) ? arr : [];
    } catch(e) { return []; }
}
// Guarda las cantidades de la página visible dentro del acumulado (reemplaza, no duplica).
function npGuardarPaginaActual() {
    const map = {};
    npLeerAcumulado().forEach(function(it) {
        if ((it.qty || 0) > 0) map[npKey(it.idprodu, it.idcodgusto)] = it;
    });
    document.querySelectorAll('.np-qty').forEach(function(inp) {
        const key = npKey(parseInt(inp.dataset.idprodu) || 0, parseInt(inp.dataset.idcodgusto) || 0);
        const qty = parseInt(inp.value) || 0;
        if (qty > 0) {
            map[key] = {
                idprodu: parseInt(inp.dataset.idprodu) || 0,
                idcodgusto: parseInt(inp.dataset.idcodgusto) || 0,
                producto: inp.dataset.producto || '',
                variedad: inp.dataset.variedad || '',
                codscan: inp.dataset.codscan || '',
                codprodup: inp.dataset.codprodup || '',
                precomp: parseFloat(inp.dataset.precomp) || 0,
                qty: qty,
            };
        } else {
            delete map[key];
        }
    });
    const items = Object.values(map);
    try { sessionStorage.setItem('np_items', JSON.stringify(items)); } catch(e) {}
    return items;
}
function npActualizarContador() {
    const items = npLeerAcumulado();
    const total = items.reduce(function(a, it) { return a + (parseInt(it.qty) || 0); }, 0);
    const el = document.getElementById('npCount');
    if (el) {
        el.textContent = items.length ? ('(' + items.length + ' ítems · ' + total + ' u.)') : '';
        el.style.display = items.length ? '' : 'none';
    }
}
function npRestaurarPagina() {
    const map = {};
    npLeerAcumulado().forEach(function(it) { map[npKey(it.idprodu, it.idcodgusto)] = it.qty || 0; });
    document.querySelectorAll('.np-qty').forEach(function(inp) {
        const key = npKey(parseInt(inp.dataset.idprodu) || 0, parseInt(inp.dataset.idcodgusto) || 0);
        if ((map[key] || 0) > 0) inp.value = map[key];
    });
    npActualizarContador();
}
function irANotaPedido() {
    const items = npGuardarPaginaActual();
    npActualizarContador();
    if (items.length === 0) {
        alert('Primero ingresá cantidades en la columna "Pedir".');
        return;
    }
    window.location.href = '/admin/nota-pedido/nueva';
}
function npLimpiar() {
    try { sessionStorage.removeItem('np_items'); } catch(e) {}
    document.querySelectorAll('.np-qty').forEach(function(inp) { inp.value = 0; });
    npActualizarContador();
}
npRestaurarPagina();
// Guardar lo cargado antes de cambiar de página o filtrar, para no perderlo
document.querySelectorAll('.card-footer a.btn').forEach(function(a) {
    a.addEventListener('click', function() { npGuardarPaginaActual(); });
});
(function() {
    const f = document.querySelector('form[action="/admin/stock"]');
    if (f) f.addEventListener('submit', function() { npGuardarPaginaActual(); });
    const btnLimpiar = document.getElementById('btnNpLimpiar');
    if (btnLimpiar) btnLimpiar.addEventListener('click', npLimpiar);
})();

const csrfToken = <?= json_encode($csrf ?? '') ?>;

document.querySelectorAll('.np-disc').forEach(function(cb) {
    cb.addEventListener('change', function() {
        const fd = new FormData();
        fd.append('_csrf', csrfToken);
        fd.append('idcodgusto', this.dataset.idcodgusto);
        if (this.checked) fd.append('discont', '1');
        fetch('/admin/stock/discont', { method: 'POST', body: fd })
            .then(r => r.json())
            .then(res => {
                if (!res.ok) {
                    alert('Error al actualizar discontinuada: ' + (res.error || 'desconocido'));
                    this.checked = !this.checked;
                }
            })
            .catch(() => {
                alert('Error de conexión');
                this.checked = !this.checked;
            });
    });
});

function eliminarDiscontinuadas() {
    const ids = [];
    document.querySelectorAll('.np-disc:checked').forEach(function(cb) {
        ids.push(parseInt(cb.dataset.idcodgusto) || 0);
    });
    if (ids.length === 0) {
        alert('No hay variedades discontinuadas seleccionadas.');
        return;
    }
    if (!confirm('Eliminar definitivamente ' + ids.length + ' variedad(es) discontinuada(s)? Esta acción no se puede deshacer.')) return;

    const fd = new FormData();
    fd.append('_csrf', csrfToken);
    ids.forEach(id => fd.append('ids[]', String(id)));
    fetch('/admin/stock/eliminar-discontinuadas', { method: 'POST', body: fd })
        .then(() => window.location.reload())
        .catch(() => alert('Error al eliminar.'));
}
</script>
