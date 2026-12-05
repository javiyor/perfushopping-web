<?php
$list = $list ?? [];
?>

<div class="d-flex justify-content-between align-items-start mb-3">
    <div>
        <h4 class="fw-bold mb-1">Proveedores</h4>
        <p class="text-muted small">Gestión de proveedores del sistema ERP (tabla <code>proveedo</code>)</p>
    </div>
    <button class="btn btn-accent btn-sm" data-bs-toggle="modal" data-bs-target="#provModal" onclick="resetProvForm()">
        <i class="bi bi-plus-lg"></i> Nuevo
    </button>
</div>

<div class="card shadow-sm mb-3">
    <div class="card-body py-2">
        <form method="get" action="/admin/proveedores" class="row g-2">
            <div class="col-lg-10">
                <input class="form-control form-control-sm" name="q" value="<?= htmlspecialchars($q ?? '') ?>" placeholder="Buscar por razón social, código o CUIT" />
            </div>
            <div class="col-lg-2">
                <button class="btn btn-accent btn-sm w-100" type="submit"><i class="bi bi-search"></i> Buscar</button>
            </div>
        </form>
    </div>
</div>

<div class="card shadow-sm">
    <div class="table-responsive">
        <table class="table table-admin table-hover mb-0">
            <thead>
                <tr>
                    <th>ID</th>
                    <th>Código</th>
                    <th>Razón social</th>
                    <th>CUIT</th>
                    <th>Transferencias</th>
                    <th>Teléfono</th>
                    <th>Email</th>
                    <th>Localidad</th>
                    <th>Productos</th>
                    <th>Estado</th>
                    <th style="width:90px">Acción</th>
                </tr>
            </thead>
            <tbody>
                <?php if (!$list): ?>
                    <tr><td colspan="11" class="text-muted text-center">Sin proveedores.</td></tr>
                <?php else: ?>
                    <?php foreach ($list as $p): ?>
                        <tr class="<?= empty($p['activo']) ? 'table-light text-muted' : '' ?>">
                            <td><?= (int)($p['idprovee'] ?? 0) ?></td>
                            <td><code><?= htmlspecialchars((string)($p['codprove'] ?? '')) ?></code></td>
                            <td><strong><?= htmlspecialchars((string)($p['razon'] ?? '')) ?></strong></td>
                            <td><?= htmlspecialchars((string)($p['cuit'] ?? '-')) ?></td>
                            <td class="small">
                                <?php if (!empty($p['cbu'])): ?><div>CBU: <code><?= htmlspecialchars((string)$p['cbu']) ?></code></div><?php endif; ?>
                                <?php if (!empty($p['alias_transferencia'])): ?><div>Alias: <code><?= htmlspecialchars((string)$p['alias_transferencia']) ?></code></div><?php endif; ?>
                                <?php if (empty($p['cbu']) && empty($p['alias_transferencia'])): ?><span class="text-muted">—</span><?php endif; ?>
                            </td>
                            <td><?= htmlspecialchars((string)($p['tele'] ?? '-')) ?></td>
                            <td><?= htmlspecialchars((string)($p['mail'] ?? '-')) ?></td>
                            <td><?= htmlspecialchars((string)($p['Localidad'] ?? '-')) ?></td>
                            <td class="text-center"><?= (int)($p['product_count'] ?? 0) ?></td>
                            <td>
                                <?php if (!empty($p['activo'])): ?>
                                    <span class="badge bg-success">Activo</span>
                                <?php else: ?>
                                    <span class="badge bg-secondary">Inactivo</span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <button class="btn btn-sm btn-outline-secondary" onclick='editProv(<?= json_encode($p, JSON_HEX_APOS) ?>)' data-bs-toggle="modal" data-bs-target="#provModal">
                                    <i class="bi bi-pencil"></i>
                                </button>
                                <form method="post" action="/admin/proveedores/delete" style="display:inline" onsubmit="return confirm('Eliminar? Los productos se desvincularán.')">
                                    <input type="hidden" name="_csrf" value="<?= htmlspecialchars($csrf ?? '') ?>" />
                                    <input type="hidden" name="id" value="<?= (int)($p['idprovee'] ?? 0) ?>" />
                                    <button class="btn btn-sm btn-outline-danger" type="submit"><i class="bi bi-trash"></i></button>
                                </form>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<div class="modal fade" id="provModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <form method="post" action="/admin/proveedores/save">
                <input type="hidden" name="_csrf" value="<?= htmlspecialchars($csrf ?? '') ?>" />
                <input type="hidden" name="id" id="provId" value="0" />
                <div class="modal-header">
                    <h5 class="modal-title" id="provModalTitle">Nuevo proveedor</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div class="row g-2">
                        <div class="col-md-4">
                            <label class="form-label">Código / ID</label>
                            <input class="form-control" name="codprove" id="provCodigo" readonly placeholder="Se asigna automáticamente" />
                            <div class="form-text">Al crear se usa el ID generado por el sistema.</div>
                        </div>
                        <div class="col-md-8">
                            <label class="form-label">Razón social <span class="text-danger">*</span></label>
                            <input class="form-control" name="razon" id="provRazon" required />
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">CUIT</label>
                            <input class="form-control" name="cuit" id="provCuit" />
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">CBU / CVU</label>
                            <input class="form-control" name="cbu" id="provCbu" type="text" inputmode="numeric" maxlength="22" placeholder="22 dígitos" />
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Alias de transferencia</label>
                            <input class="form-control" name="alias_transferencia" id="provAliasTransferencia" maxlength="100" placeholder="alias.banco.proveedor" />
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Teléfono</label>
                            <input class="form-control" name="tele" id="provTele" />
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Email</label>
                            <input class="form-control" name="mail" id="provMail" type="email" />
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Localidad</label>
                            <input class="form-control" name="localidad" id="provLocalidad" />
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Dirección</label>
                            <input class="form-control" name="direc" id="provDirec" />
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Cód. Postal</label>
                            <input class="form-control" name="codpost" id="provCodpost" />
                        </div>
                        <div class="col-12">
                            <label class="form-label">Observaciones <span class="text-muted">(otros datos)</span></label>
                            <textarea class="form-control" name="observaciones" id="provObservaciones" rows="3" maxlength="4000" placeholder="Datos bancarios adicionales, horarios, condiciones…"></textarea>
                        </div>
                    </div>
                    <div class="form-check mt-3">
                        <input class="form-check-input" type="checkbox" name="activo" id="provActivo" checked />
                        <label class="form-check-label">Activo</label>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancelar</button>
                    <button class="btn btn-accent" type="submit">Guardar</button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
function resetProvForm() {
    document.getElementById('provModalTitle').textContent = 'Nuevo proveedor';
    document.getElementById('provId').value = '0';
    ['provCodigo','provRazon','provCuit','provCbu','provAliasTransferencia','provTele','provMail','provLocalidad','provDirec','provCodpost','provObservaciones'].forEach(id => document.getElementById(id).value = '');
    document.getElementById('provActivo').checked = true;
}
function editProv(p) {
    document.getElementById('provModalTitle').textContent = 'Editar proveedor';
    document.getElementById('provId').value = p.idprovee;
    document.getElementById('provCodigo').value = p.codprove || '';
    document.getElementById('provRazon').value = p.razon || '';
    document.getElementById('provCuit').value = p.cuit || '';
    document.getElementById('provCbu').value = p.cbu || '';
    document.getElementById('provAliasTransferencia').value = p.alias_transferencia || '';
    document.getElementById('provObservaciones').value = p.observaciones || '';
    document.getElementById('provTele').value = p.tele || '';
    document.getElementById('provMail').value = p.mail || '';
    document.getElementById('provLocalidad').value = p.Localidad || '';
    document.getElementById('provDirec').value = p.direc || '';
    document.getElementById('provCodpost').value = p.codpost || '';
    document.getElementById('provActivo').checked = p.activo == 1;
}
<?php if (!empty($openNew)): ?>
document.addEventListener('DOMContentLoaded', function(){
    resetProvForm();
    const modalEl = document.getElementById('provModal');
    if (modalEl && window.bootstrap && bootstrap.Modal){
        bootstrap.Modal.getOrCreateInstance(modalEl).show();
    }
});
<?php endif; ?>
</script>
