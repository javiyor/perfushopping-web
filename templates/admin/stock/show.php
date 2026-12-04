<?php
$producto = $producto ?? null;
$variantes = $variantes ?? [];
$stockDepositos = $stockDepositos ?? [];
$movimientos = $movimientos ?? [];
$comprasVentas = $comprasVentas ?? [];
$movCompras = $movCompras ?? [];
$movVentas = $movVentas ?? [];
if (!$producto):
?>
    <div class="alert alert-warning">Producto no encontrado.</div>
<?php return; endif;
?>
<nav aria-label="breadcrumb" class="mb-3">
    <ol class="breadcrumb">
        <li class="breadcrumb-item"><a href="/admin/stock">Stock</a></li>
        <li class="breadcrumb-item active"><?= htmlspecialchars((string)($producto['produ'] ?? '')) ?></li>
    </ol>
</nav>

<div class="row g-3">
    <div class="col-lg-8">
        <div class="card shadow-sm mb-3">
            <div class="card-header bg-white fw-semibold d-flex justify-content-between align-items-center">
                <span><?= htmlspecialchars((string)($producto['produ'] ?? '')) ?></span>
                <span class="text-muted small"><?= htmlspecialchars((string)($producto['codprodu'] ?? '')) ?></span>
            </div>
            <div class="card-body">
                <div class="row g-3">
                    <div class="col-md-3 text-center">
                        <?php if ($producto['imagen'] ?? ''): ?>
                            <img src="<?= htmlspecialchars(\Perfushopping\Web\Support\Format::uploadUrl((string)$producto['imagen'])) ?>" style="max-width:100%;max-height:150px;border-radius:8px" alt="" />
                        <?php else: ?>
                            <div class="text-muted" style="font-size:60px"><i class="bi bi-image"></i></div>
                        <?php endif; ?>
                    </div>
                    <div class="col-md-9">
                        <dl class="row small mb-0">
                            <dt class="col-sm-4">Código</dt>
                            <dd class="col-sm-8"><?= htmlspecialchars((string)($producto['codprodu'] ?? '-')) ?></dd>
                            <dt class="col-sm-4">Código proveedor</dt>
                            <dd class="col-sm-8"><?= htmlspecialchars((string)($producto['codprodup'] ?? '-')) ?></dd>
                            <dt class="col-sm-4">Departamento</dt>
                            <dd class="col-sm-8"><?= htmlspecialchars((string)($producto['nomdepar'] ?? '-')) ?></dd>
                            <dt class="col-sm-4">Precio venta</dt>
                            <dd class="col-sm-8 fw-bold">$<?= number_format((float)($producto['precio'] ?? 0), 2, ',', '.') ?></dd>
                            <dt class="col-sm-4">Costo</dt>
                            <dd class="col-sm-8">$<?= number_format((float)($producto['precomp'] ?? 0), 2, ',', '.') ?></dd>
                            <dt class="col-sm-4">Stock (ERP)</dt>
                            <dd class="col-sm-8">
                                <span class="fw-bold"><?= (int)($producto['stocact'] ?? 0) ?></span>
                                <span class="text-muted"> / Depósito: <?= (int)($producto['stocdep'] ?? 0) ?></span>
                            </dd>
                        </dl>
                    </div>
                </div>
            </div>
        </div>

        <?php if ($variantes): ?>
        <div class="card shadow-sm mb-3">
            <div class="card-header bg-white fw-semibold d-flex justify-content-between align-items-center">
                <span>Variantes</span>
                <span class="badge bg-secondary"><?= count($variantes) ?></span>
            </div>
            <div class="table-responsive">
                <table class="table table-sm mb-0">
                    <thead>
                        <tr>
                            <th>Variedad</th>
                            <th>Código de barras</th>
                            <th class="text-center">Stock actual</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($variantes as $v): ?>
                            <tr>
                                <td><?= htmlspecialchars((string)($v['nomgusto'] ?? '-')) ?><?= (int)($v['discont'] ?? 0) === 1 ? ' <span class="badge bg-warning text-dark">Discontinuado</span>' : '' ?></td>
                                <td class="small text-muted"><?= htmlspecialchars((string)($v['codscan'] ?? '-')) ?></td>
                                <td class="text-center">
                                    <?php $s = (int)($v['stockact'] ?? 0); ?>
                                    <span class="badge bg-<?= $s <= 0 ? 'danger' : ($s <= 5 ? 'warning text-dark' : 'success') ?>"><?= $s ?></span>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
        <?php endif; ?>

        <?php if ($stockDepositos): ?>
        <div class="card shadow-sm mb-3">
            <div class="card-header bg-white fw-semibold">Stock por depósito</div>
            <div class="table-responsive">
                <table class="table table-sm mb-0">
                    <thead>
                        <tr>
                            <th>Depósito</th>
                            <th>Variedad</th>
                            <th class="text-center">Stock</th>
                            <th class="text-center">Comprado</th>
                            <th class="text-center">Vendido</th>
                            <th class="text-center">Otros mov.</th>
                            <th class="text-center">Calculado</th>
                            <th class="text-center">Estado</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php
                        $cvMap = [];
                        foreach ($comprasVentas as $cv) {
                            $key = (int)$cv['iddepo'] . '-' . ((int)($cv['idcodgusto'] ?? 0));
                            $cvMap[$key] = $cv;
                        }
                        ?>
                        <?php foreach ($stockDepositos as $sd): ?>
                            <?php
                            $key = (int)$sd['iddepo'] . '-' . ((int)($sd['idcodgusto'] ?? 0));
                            $cv = $cvMap[$key] ?? null;
                            $stockActual = (int)($sd['stock'] ?? 0);
                            $comprado = $cv ? (int)$cv['unidades_compradas'] : 0;
                            $vendido = $cv ? (int)$cv['unidades_vendidas'] : 0;
                            $ledger = $cv ? (int)$cv['stock_ledger'] : 0;
                            $otros = $ledger - $comprado + $vendido;
                            $calculado = $comprado - $vendido + $otros;
                            $dif = $stockActual - $calculado;
                            ?>
                            <tr>
                                <td><?= htmlspecialchars((string)($sd['nomdepo'] ?? '-')) ?></td>
                                <td class="small"><?= htmlspecialchars((string)($sd['nomgusto'] ?? 'Principal')) ?></td>
                                <td class="text-center fw-bold"><?= $stockActual ?></td>
                                <td class="text-center text-success small"><?= $comprado ?></td>
                                <td class="text-center text-danger small"><?= $vendido ?></td>
                                <td class="text-center small <?= $otros < 0 ? 'text-danger' : ($otros > 0 ? 'text-success' : 'text-muted') ?>"><?= ($otros > 0 ? '+' : '') . $otros ?></td>
                                <td class="text-center small"><?= $calculado ?></td>
                                <td class="text-center">
                                    <?php if ($dif === 0): ?>
                                        <span class="badge bg-success">OK</span>
                                    <?php else: ?>
                                        <span class="badge bg-danger" title="Stock en tabla menos calculado (comprado − vendido + otros)"><?= ($dif > 0 ? '+' : '') . $dif ?></span>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                    <tfoot class="table-light">
                        <?php
                        $tStock = 0; $tComp = 0; $tVent = 0; $tOtros = 0; $tCalc = 0;
                        foreach ($stockDepositos as $sd) {
                            $key = (int)$sd['iddepo'] . '-' . ((int)($sd['idcodgusto'] ?? 0));
                            $cv = $cvMap[$key] ?? null;
                            $c = $cv ? (int)$cv['unidades_compradas'] : 0;
                            $v = $cv ? (int)$cv['unidades_vendidas'] : 0;
                            $l = $cv ? (int)$cv['stock_ledger'] : 0;
                            $tStock += (int)($sd['stock'] ?? 0);
                            $tComp += $c;
                            $tVent += $v;
                            $tOtros += $l - $c + $v;
                            $tCalc += $l;
                        }
                        $tDif = $tStock - $tCalc;
                        ?>
                        <tr>
                            <td colspan="2" class="text-end fw-bold">Totales</td>
                            <td class="text-center fw-bold"><?= $tStock ?></td>
                            <td class="text-center text-success fw-bold"><?= $tComp ?></td>
                            <td class="text-center text-danger fw-bold"><?= $tVent ?></td>
                            <td class="text-center fw-bold"><?= ($tOtros > 0 ? '+' : '') . $tOtros ?></td>
                            <td class="text-center fw-bold"><?= $tCalc ?></td>
                            <td class="text-center">
                                <?php if ($tDif === 0): ?>
                                    <span class="badge bg-success">OK</span>
                                <?php else: ?>
                                    <span class="badge bg-danger"><?= ($tDif > 0 ? '+' : '') . $tDif ?></span>
                                <?php endif; ?>
                            </td>
                        </tr>
                    </tfoot>
                </table>
            </div>
            <div class="card-body border-top small text-muted">
                Calculado = Comprado − Vendido + Otros movimientos (ajustes, transferencias, importaciones) según el libro de movimientos.
                Estado = Stock de la tabla − Calculado.
                El clamping en 0 y las importaciones sin movimientos pueden explicar diferencias.
            </div>
        </div>
        <?php endif; ?>

        <div class="card shadow-sm mb-3">
            <div class="card-header bg-white p-0">
                <button class="btn btn-link text-decoration-none text-body fw-semibold w-100 d-flex justify-content-between align-items-center px-3 py-2" type="button" data-bs-toggle="collapse" data-bs-target="#stockComprasCollapse" aria-expanded="false" aria-controls="stockComprasCollapse">
                    <span>Movimientos de Compras</span>
                    <i class="bi bi-chevron-down" aria-hidden="true"></i>
                </button>
            </div>
            <div class="collapse" id="stockComprasCollapse">
            <?php if ($movCompras): ?>
            <div class="table-responsive" style="max-height:300px;overflow-y:auto">
                <table class="table table-sm mb-0">
                    <thead>
                        <tr>
                            <th>Fecha</th>
                            <th>Variedad</th>
                            <th class="text-center">Cantidad</th>
                            <th>Depósito</th>
                            <th>Observaciones</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php $totalCompras = 0; ?>
                        <?php foreach ($movCompras as $m): ?>
                            <?php $cant = (int)($m['canti'] ?? 0); ?>
                            <?php $ingreso = $m['iddepoh'] !== null; ?>
                            <?php $totalCompras += $ingreso ? $cant : -$cant; ?>
                            <tr>
                                <td class="small"><?= htmlspecialchars((string)($m['mov_fecha'] ?? '-')) ?></td>
                                <td class="small"><?= htmlspecialchars((string)($m['nomgusto'] ?? '-')) ?></td>
                                <td class="text-center fw-bold <?= $ingreso ? 'text-success' : 'text-danger' ?>"><?= $ingreso ? '+' : '-' ?><?= $cant ?></td>
                                <td class="small"><?= htmlspecialchars((string)($m['nom_depoh'] ?? $m['nom_depod'] ?? '-')) ?></td>
                                <td class="small text-muted"><?= htmlspecialchars((string)($m['notas'] ?? '')) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                    <tfoot class="table-light">
                        <tr>
                            <td colspan="2" class="text-end fw-bold">Total</td>
                            <td class="text-center fw-bold"><?= $totalCompras >= 0 ? '+' : '' ?><?= $totalCompras ?></td>
                            <td colspan="2"></td>
                        </tr>
                    </tfoot>
                </table>
            </div>
            <?php else: ?>
            <div class="card-body text-muted text-center small">Sin movimientos de compras</div>
            <?php endif; ?>
            </div>
        </div>

        <div class="card shadow-sm mb-3">
            <div class="card-header bg-white p-0">
                <button class="btn btn-link text-decoration-none text-body fw-semibold w-100 d-flex justify-content-between align-items-center px-3 py-2" type="button" data-bs-toggle="collapse" data-bs-target="#stockVentasCollapse" aria-expanded="false" aria-controls="stockVentasCollapse">
                    <span>Movimientos de Ventas</span>
                    <i class="bi bi-chevron-down" aria-hidden="true"></i>
                </button>
            </div>
            <div class="collapse" id="stockVentasCollapse">
            <?php if ($movVentas): ?>
            <div class="table-responsive" style="max-height:300px;overflow-y:auto">
                <table class="table table-sm mb-0">
                    <thead>
                        <tr>
                            <th>Fecha</th>
                            <th>Variedad</th>
                            <th class="text-center">Cantidad</th>
                            <th>Depósito</th>
                            <th>Observaciones</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php $totalVentas = 0; ?>
                        <?php foreach ($movVentas as $m): ?>
                            <?php $cant = (int)($m['canti'] ?? 0); ?>
                            <?php $salida = $m['iddepod'] !== null; ?>
                            <?php $totalVentas += $salida ? -$cant : $cant; ?>
                            <tr>
                                <td class="small"><?= htmlspecialchars((string)($m['mov_fecha'] ?? '-')) ?></td>
                                <td class="small"><?= htmlspecialchars((string)($m['nomgusto'] ?? '-')) ?></td>
                                <td class="text-center fw-bold <?= $salida ? 'text-danger' : 'text-success' ?>"><?= $salida ? '-' : '+' ?><?= $cant ?></td>
                                <td class="small"><?= htmlspecialchars((string)($m['nom_depod'] ?? $m['nom_depoh'] ?? '-')) ?></td>
                                <td class="small text-muted"><?= htmlspecialchars((string)($m['notas'] ?? '')) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                    <tfoot class="table-light">
                        <tr>
                            <td colspan="2" class="text-end fw-bold">Total</td>
                            <td class="text-center fw-bold"><?= $totalVentas >= 0 ? '+' : '' ?><?= $totalVentas ?></td>
                            <td colspan="2"></td>
                        </tr>
                    </tfoot>
                </table>
            </div>
            <?php else: ?>
            <div class="card-body text-muted text-center small">Sin movimientos de ventas</div>
            <?php endif; ?>
            </div>
        </div>

        <div class="card shadow-sm">
            <div class="card-header bg-white fw-semibold d-flex justify-content-between align-items-center">
                <span>Movimientos (stock entre depósitos / sin clasificar)</span>
                <span class="badge bg-secondary"><?= count($movimientos) ?></span>
            </div>
            <?php if ($movimientos): ?>
            <div class="table-responsive" style="max-height:400px;overflow-y:auto">
                <table class="table table-sm mb-0">
                    <thead>
                        <tr>
                            <th>Fecha</th>
                            <th>Variedad</th>
                            <th class="text-center">Cantidad</th>
                            <th>Origen</th>
                            <th>Destino</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($movimientos as $m): ?>
                            <?php
                            $cant = (int)($m['canti'] ?? 0);
                            // VFP: iddepod = desde (origen), iddepoh = hacia (destino)
                            $origen = $m['nom_depod'] ?? $m['nom_depoh'] ?? '-';
                            $destino = $m['nom_depoh'] ?? $m['nom_depod'] ?? '-';
                            ?>
                            <tr>
                                <td class="small"><?= htmlspecialchars((string)($m['mov_fecha'] ?? '-')) ?></td>
                                <td class="small"><?= htmlspecialchars((string)($m['nomgusto'] ?? '-')) ?></td>
                                <td class="text-center fw-bold <?= $cant > 0 ? 'text-success' : 'text-danger' ?>"><?= $cant > 0 ? '+' : '' ?><?= $cant ?></td>
                                <td class="small"><?= htmlspecialchars($origen) ?></td>
                                <td class="small"><?= htmlspecialchars($destino) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <?php else: ?>
            <div class="card-body text-muted text-center small">Sin movimientos registrados</div>
            <?php endif; ?>
        </div>
    </div>

    <div class="col-lg-4">
        <div class="card shadow-sm mb-3">
            <div class="card-header bg-white fw-semibold">Resumen</div>
            <div class="card-body">
                <dl class="row small mb-0">
                    <dt class="col-sm-6">Stock total (ERP)</dt>
                    <dd class="col-sm-6 text-end fw-bold"><?= (int)($producto['stocact'] ?? 0) ?></dd>
                    <?php
                    $stockPorDepoResumen = [];
                    foreach ($stockDepositos as $sdr) {
                        $nomb = (string)($sdr['nomdepo'] ?? '-');
                        $stockPorDepoResumen[$nomb] = ($stockPorDepoResumen[$nomb] ?? 0) + (int)($sdr['stock'] ?? 0);
                    }
                    foreach ($stockPorDepoResumen as $nombDepo => $unidadesDepo):
                    ?>
                    <dt class="col-sm-6 small text-muted ps-3"><?= htmlspecialchars($nombDepo) ?></dt>
                    <dd class="col-sm-6 text-end small"><?= $unidadesDepo ?> un.</dd>
                    <?php endforeach; ?>
                    <dt class="col-sm-6">Stock depósito</dt>
                    <dd class="col-sm-6 text-end"><?= (int)($producto['stocdep'] ?? 0) ?></dd>
                    <dt class="col-sm-6">Variantes</dt>
                    <dd class="col-sm-6 text-end"><?= count($variantes) ?></dd>
                    <dt class="col-sm-6">En web</dt>
                    <dd class="col-sm-6 text-end"><?= ($producto['enweb'] ?? 0) ? '<span class="badge bg-success">Sí</span>' : '<span class="badge bg-secondary">No</span>' ?></dd>
                </dl>
            </div>
        </div>

        <div class="card shadow-sm">
            <div class="card-header bg-white fw-semibold">Depósitos disponibles</div>
            <div class="card-body">
                <?php
                $deposNombres = [];
                foreach ($stockDepositos as $sd) {
                    $deposNombres[$sd['nomdepo'] ?? ''] = true;
                }
                ?>
                <?php if ($deposNombres): ?>
                    <ul class="small mb-0">
                        <?php foreach (array_keys($deposNombres) as $nom): ?>
                            <li><?= htmlspecialchars($nom) ?></li>
                        <?php endforeach; ?>
                    </ul>
                <?php else: ?>
                    <p class="text-muted small mb-0">Sin datos de depósito</p>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>
