<?php
$list = $list ?? [];
?>

<div class="d-flex justify-content-between align-items-start mb-3">
    <div>
        <h4 class="fw-bold mb-1">Depósitos</h4>
        <p class="text-muted small mb-0">Administración de la tabla <code>deposito</code>.</p>
    </div>
    <button class="btn btn-accent btn-sm" data-bs-toggle="modal" data-bs-target="#depositoModal" onclick="resetDepositoForm()">
        <i class="bi bi-plus-lg"></i> Nuevo depósito
    </button>
</div>

<?php if (!empty($flash)): ?>
<div class="alert alert-<?= htmlspecialchars((string)($flash['type'] ?? 'info')) ?> alert-dismissible fade show" role="alert">
    <?= htmlspecialchars((string)($flash['text'] ?? '')) ?>
    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Cerrar"></button>
</div>
<?php endif; ?>

<div class="card shadow-sm">
    <div class="table-responsive">
        <table class="table table-admin table-hover mb-0">
            <thead>
                <tr>
                    <th>ID</th>
                    <th>Nombre</th>
                    <th>idsucemp</th>
                    <th>Marca</th>
                    <th>usaclave</th>
                    <th style="width:100px">Acciones</th>
                </tr>
            </thead>
            <tbody>
                <?php if (!$list): ?>
                    <tr><td colspan="6" class="text-muted text-center">No hay depósitos.</td></tr>
                <?php else: ?>
                    <?php foreach ($list as $deposito): ?>
                        <tr>
                            <td><?= (int)($deposito['iddepo'] ?? 0) ?></td>
                            <td><strong><?= htmlspecialchars((string)($deposito['nomdepo'] ?? '')) ?></strong></td>
                            <td><?= $deposito['idsucemp'] === null ? '—' : (int)$deposito['idsucemp'] ?></td>
                            <td><?= (int)($deposito['marca'] ?? 0) ?></td>
                            <td><?= (int)($deposito['usaclave'] ?? 0) ?></td>
                            <td>
                                <button class="btn btn-sm btn-outline-secondary" type="button" onclick='editDeposito(<?= json_encode($deposito, JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_TAG | JSON_HEX_AMP) ?>)' data-bs-toggle="modal" data-bs-target="#depositoModal" title="Editar">
                                    <i class="bi bi-pencil"></i>
                                </button>
                                <form method="post" action="/admin/depositos/delete" style="display:inline" onsubmit="return confirm('¿Eliminar este depósito? Solo se podrá si no tiene movimientos o asignaciones asociados.')">
                                    <input type="hidden" name="_csrf" value="<?= htmlspecialchars($csrf ?? '') ?>" />
                                    <input type="hidden" name="iddepo" value="<?= (int)($deposito['iddepo'] ?? 0) ?>" />
                                    <button class="btn btn-sm btn-outline-danger" type="submit" title="Eliminar"><i class="bi bi-trash"></i></button>
                                </form>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<div class="modal fade" id="depositoModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content">
            <form method="post" action="/admin/depositos/save">
                <input type="hidden" name="_csrf" value="<?= htmlspecialchars($csrf ?? '') ?>" />
                <input type="hidden" name="iddepo" id="depositoId" value="0" />
                <div class="modal-header">
                    <h5 class="modal-title" id="depositoModalTitle">Nuevo depósito</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
                </div>
                <div class="modal-body">
                    <div class="mb-3">
                        <label class="form-label">Nombre <span class="text-danger">*</span></label>
                        <input class="form-control" name="nomdepo" id="depositoNombre" maxlength="50" required />
                    </div>
                    <div class="mb-3">
                        <label class="form-label">ID sucursal ERP <code>idsucemp</code></label>
                        <input class="form-control" type="number" name="idsucemp" id="depositoSucursal" min="0" step="1" />
                        <div class="form-text">Dejalo vacío si no está vinculado a una sucursal ERP.</div>
                    </div>
                    <div class="row g-3">
                        <div class="col-6">
                            <label class="form-label">Marca</label>
                            <input class="form-control" type="number" name="marca" id="depositoMarca" min="0" step="1" value="0" />
                        </div>
                        <div class="col-6">
                            <label class="form-label">Usa clave</label>
                            <input class="form-control" type="number" name="usaclave" id="depositoUsaClave" min="0" step="1" value="0" />
                        </div>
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
function resetDepositoForm() {
    document.getElementById('depositoModalTitle').textContent = 'Nuevo depósito';
    document.getElementById('depositoId').value = '0';
    document.getElementById('depositoNombre').value = '';
    document.getElementById('depositoSucursal').value = '';
    document.getElementById('depositoMarca').value = '0';
    document.getElementById('depositoUsaClave').value = '0';
}
function editDeposito(deposito) {
    document.getElementById('depositoModalTitle').textContent = 'Editar depósito #' + deposito.iddepo;
    document.getElementById('depositoId').value = deposito.iddepo || '0';
    document.getElementById('depositoNombre').value = deposito.nomdepo || '';
    document.getElementById('depositoSucursal').value = deposito.idsucemp === null ? '' : (deposito.idsucemp || '');
    document.getElementById('depositoMarca').value = deposito.marca || '0';
    document.getElementById('depositoUsaClave').value = deposito.usaclave || '0';
}
</script>
