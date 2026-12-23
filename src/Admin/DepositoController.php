<?php
declare(strict_types=1);

namespace Perfushopping\Web\Admin;

use Perfushopping\Web\Repo\DepositoRepo;
use Perfushopping\Web\Service\AdminAuthService;
use Perfushopping\Web\Support\Csrf;
use Perfushopping\Web\Support\Response;
use Perfushopping\Web\Support\View;

final class DepositoController
{
    public function index(array $params): void
    {
        $adminUser = (new AdminAuthService())->requirePermiso('productos');
        echo View::adminPage('admin/depositos/list.php', [
            'adminUser' => $adminUser,
            'list' => (new DepositoRepo())->findAll(),
            'csrf' => Csrf::token(),
            'flash' => $_SESSION['admin_flash'] ?? null,
            'pageTitle' => 'Depósitos',
        ]);
        unset($_SESSION['admin_flash']);
    }

    public function save(array $params): void
    {
        (new AdminAuthService())->requirePermiso('productos');
        Csrf::check($_POST['_csrf'] ?? null);

        $id = (int)($_POST['iddepo'] ?? 0);
        $nombre = trim((string)($_POST['nomdepo'] ?? ''));
        $sucursalRaw = trim((string)($_POST['idsucemp'] ?? ''));
        $marcaRaw = trim((string)($_POST['marca'] ?? '0'));
        $claveRaw = trim((string)($_POST['usaclave'] ?? '0'));

        if ($nombre === '' || mb_strlen($nombre, 'UTF-8') > 50) {
            $_SESSION['admin_flash'] = ['type' => 'danger', 'text' => 'Ingresá un nombre de hasta 50 caracteres.'];
            Response::redirect('/admin/depositos');
        }
        if (($sucursalRaw !== '' && !ctype_digit($sucursalRaw)) || !ctype_digit($marcaRaw) || !ctype_digit($claveRaw)) {
            $_SESSION['admin_flash'] = ['type' => 'danger', 'text' => 'Los campos IDs y marcas deben ser enteros no negativos.'];
            Response::redirect('/admin/depositos');
        }

        $repo = new DepositoRepo();
        try {
            $idsucemp = $sucursalRaw === '' ? null : (int)$sucursalRaw;
            if ($id > 0) {
                $repo->update($id, $nombre, $idsucemp, (int)$marcaRaw, (int)$claveRaw);
                $_SESSION['admin_flash'] = ['type' => 'ok', 'text' => 'Depósito actualizado.'];
            } else {
                $repo->create($nombre, $idsucemp, (int)$marcaRaw, (int)$claveRaw);
                $_SESSION['admin_flash'] = ['type' => 'ok', 'text' => 'Depósito creado.'];
            }
        } catch (\Throwable $e) {
            $_SESSION['admin_flash'] = ['type' => 'danger', 'text' => 'No se pudo guardar el depósito: ' . $e->getMessage()];
        }
        Response::redirect('/admin/depositos');
    }

    public function delete(array $params): void
    {
        (new AdminAuthService())->requirePermiso('productos');
        Csrf::check($_POST['_csrf'] ?? null);

        $id = (int)($_POST['iddepo'] ?? 0);
        try {
            if ($id <= 0) {
                throw new \RuntimeException('Depósito inválido.');
            }
            (new DepositoRepo())->delete($id);
            $_SESSION['admin_flash'] = ['type' => 'ok', 'text' => 'Depósito eliminado.'];
        } catch (\Throwable $e) {
            $_SESSION['admin_flash'] = ['type' => 'danger', 'text' => $e->getMessage()];
        }
        Response::redirect('/admin/depositos');
    }
}
