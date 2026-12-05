<?php
declare(strict_types=1);

namespace Perfushopping\Web\Admin;

use Perfushopping\Web\Repo\AdminProductRepo;
use Perfushopping\Web\Repo\DepartamentoRepo;
use Perfushopping\Web\Repo\ProveedorRepo;
use Perfushopping\Web\Repo\StockRepo;
use Perfushopping\Web\Repo\Marketing\FaqRepo;
use Perfushopping\Web\Repo\Marketing\ProductContentRepo;
use Perfushopping\Web\Repo\Marketing\TaxonomyRepo;
use Perfushopping\Web\Repo\Marketing\VideoRepo;
use Perfushopping\Web\Service\AdminAuthService;
use Perfushopping\Web\Service\AiProductDescriptionService;
use Perfushopping\Web\Service\AiTaggingService;
use Perfushopping\Web\Support\Barcode;
use Perfushopping\Web\Support\Csrf;
use Perfushopping\Web\Support\Format;
use Perfushopping\Web\Support\Response;
use Perfushopping\Web\Support\View;

final class ProductController
{
    private AdminProductRepo $repo;
    private AdminAuthService $auth;

    public function __construct()
    {
        $this->repo = new AdminProductRepo();
        $this->auth = new AdminAuthService();
    }

    public function create(array $params): void
    {
        $adminUser = $this->auth->requirePermiso('productos');

        $rubros = $this->repo->allRubros();
        $subrubros = $this->repo->allSubrubros();
        $departamentos = (new DepartamentoRepo())->findAll();
        $proveedores = (new ProveedorRepo())->findAll();
        $ivaOptions = $this->repo->ivaOptions();

        echo View::adminPage('admin/productos/create.php', [
            'adminUser' => $adminUser,
            'rubros' => $rubros,
            'subrubros' => $subrubros,
            'departamentos' => $departamentos,
            'proveedores' => $proveedores,
            'ivaOptions' => $ivaOptions,
            'csrf' => Csrf::token(),
            'flash' => $_SESSION['admin_flash'] ?? null,
            'showOnboarding' => $this->tickOnboarding((int)$adminUser['id']),
            'pageTitle' => 'Nuevo producto',
        ]);
        unset($_SESSION['admin_flash']);
    }

    public function store(array $params): void
    {
        $this->auth->requirePermiso('productos');
        Csrf::check($_POST['_csrf'] ?? null);

        if (\Perfushopping\Web\Support\Env::isDemo() && $this->repo->countProductos() >= 20) {
            $_SESSION['admin_flash'] = ['type' => 'danger', 'text' => 'La demo permite un máximo de 20 productos en el catálogo.'];
            Response::redirect('/admin/productos/nuevo');
        }

        $produ = trim((string)($_POST['produ'] ?? ''));
        if ($produ === '') {
            $_SESSION['admin_flash'] = ['type' => 'danger', 'text' => 'El nombre del producto es obligatorio.'];
            Response::redirect('/admin/productos/nuevo');
        }

        $codrub = (int)($_POST['codrub'] ?? 0);
        $codsub = (int)($_POST['codsub'] ?? 0);
        $codepar = (int)($_POST['codepar'] ?? 0);
        $codprove = trim((string)($_POST['codprove'] ?? ''));
        $iva = (int)($_POST['iva'] ?? 0);
        $ganan1 = (float)str_replace(',', '.', trim((string)($_POST['ganan1'] ?? '0')));
        $ganan2 = (float)str_replace(',', '.', trim((string)($_POST['ganan2'] ?? '0')));
        $precomp = $this->parseMoney((string)($_POST['precomp'] ?? '')) ?? 0;

        $ivaRate = 0;
        $ivaOpts = $this->repo->ivaOptions();
        foreach ($ivaOpts as $opt) {
            if ((int)($opt['codivaprodu'] ?? 0) === $iva) {
                $ivaRate = (float)($opt['tiva'] ?? 0);
                break;
            }
        }

        $precioGross = $this->parseMoney((string)($_POST['precio_gross'] ?? ''));
        $precio1Gross = $this->parseMoney((string)($_POST['precio1_gross'] ?? ''));
        if ($precioGross === null && $precomp > 0 && $ganan1 > 0) {
            $precioNeto = round($precomp * (1 + $ganan1 / 100), 2);
            $precioGross = round($precioNeto * (1 + $ivaRate / 100), 2);
        }
        if ($precio1Gross === null && $precomp > 0 && $ganan2 > 0) {
            $precio1Neto = round($precomp * (1 + $ganan2 / 100), 2);
            $precio1Gross = round($precio1Neto * (1 + $ivaRate / 100), 2);
        }
        if ($precioGross === null || $precio1Gross === null) {
            $_SESSION['admin_flash'] = ['type' => 'danger', 'text' => 'Carga precios o costo + margen.'];
            Response::redirect('/admin/productos/nuevo');
        }

        $precioNeto = $this->grossToNet((float)$precioGross, $ivaRate);
        $precio1Neto = $this->grossToNet((float)$precio1Gross, $ivaRate);

        $idprodu = $this->repo->createProduct($produ, $precioNeto, $precio1Neto, $iva, $precomp, $ganan1, $ganan2);

        $enweb = isset($_POST['enweb']);
        $this->repo->updateProduct($idprodu, '', $precioNeto, $precio1Neto, $enweb, $produ, $codrub, $codsub, $codepar, $codprove, $ganan1, $ganan2, $precomp);

        $_SESSION['admin_flash'] = ['type' => 'ok', 'text' => 'Producto creado correctamente.'];
        Response::redirect('/admin/productos/' . $idprodu);
    }

    public function index(array $params): void
    {
        $adminUser = $this->auth->requirePermiso('productos');
        $q = trim((string)($_GET['q'] ?? ''));
        $codsub = (int)($_GET['codsub'] ?? 0);
        $codrub = (int)($_GET['codrub'] ?? 0);
        $sort = (string)($_GET['sort'] ?? 'id');
        $order = (string)($_GET['order'] ?? 'desc');
        $view = (string)($_GET['view'] ?? '');
        $page = max(1, (int)($_GET['page'] ?? 1));
        $perPage = max(10, min(200, (int)($_GET['per_page'] ?? 60)));

        if (!in_array($sort, ['id','codprodu','produ','marca','categoria','precio','precio1','fecompra'], true)) $sort = 'id';
        if (!in_array($order, ['asc','desc'], true)) $order = 'desc';
        $validViews = ['cards','table'];
        $view = in_array($view, $validViews, true) ? $view : ($_SESSION['product_view'] ?? 'cards');
        if (in_array((string)($_GET['view'] ?? ''), $validViews, true)) $_SESSION['product_view'] = $view;

        $brands = $this->repo->brandOptions();
        $categories = $this->repo->categoryOptions();

        try {
            $result = $this->repo->search($q, $codsub, $codrub, $perPage, $sort, $order, $page, $perPage);
        } catch (\Throwable $e) {
            error_log('ProductController::index search error: ' . $e->getMessage());
            $result = ['items' => [], 'total' => 0, 'page' => 1, 'perPage' => $perPage];
            $_SESSION['admin_flash'] = ['type' => 'danger', 'text' => 'Error al buscar productos: ' . $e->getMessage()];
        }

        $posPromos = [];
        if ($view === 'table' && !empty($result['items'])) {
            try {
                $posPromos = (new \Perfushopping\Web\Repo\PosProductPromoRepo())->getForProducts(
                    array_map(static fn(array $item): int => (int)($item['idprodu'] ?? 0), $result['items'])
                );
            } catch (\Throwable $e) {
                error_log('ProductController::index POS offers: ' . $e->getMessage());
            }
        }

        $brands = $this->repo->brandOptions();
        $categories = $this->repo->categoryOptions();

        echo View::adminPage('admin/productos/list.php', [
            'adminUser' => $adminUser,
            'q' => $q,
            'codsub' => $codsub,
            'codrub' => $codrub,
            'sort' => $sort,
            'order' => $order,
            'view' => $view,
            'page' => $result['page'],
            'perPage' => $result['perPage'],
            'total' => $result['total'],
            'brands' => $brands,
            'categories' => $categories,
            'products' => $result['items'],
            'posPromos' => $posPromos,
            'csrf' => Csrf::token(),
            'flash' => $_SESSION['admin_flash'] ?? null,
            'pageTitle' => 'Productos',
        ]);
        unset($_SESSION['admin_flash']);
    }

    public function show(array $params): void
    {
        $adminUser = $this->auth->requirePermiso('productos');
        $id = (int)($params['id'] ?? 0);

        $product = $this->repo->find($id);
        if (!$product) {
            $_SESSION['admin_flash'] = ['type' => 'danger', 'text' => 'Producto no encontrado.'];
            Response::redirect('/admin/productos');
        }
        $promoRepo = new \Perfushopping\Web\Repo\PosProductPromoRepo();
        $promoRepo->ensureTables();
        $posPromoOferta = $promoRepo->getForProduct($id);
        $variants = $this->repo->variants($id);
        $imagesMap = $this->repo->variantImagesMap(array_map(static fn (array $v): int => (int)($v['idcodgusto'] ?? 0), $variants));
        foreach ($variants as $idx => $variant) {
            $variants[$idx]['images'] = $imagesMap[(int)($variant['idcodgusto'] ?? 0)] ?? [];
        }

        $rubros = $this->repo->allRubros();
        $subrubros = $this->repo->allSubrubros();
        $departamentos = (new DepartamentoRepo())->findAll();
        $proveedores = (new ProveedorRepo())->findAll();

        $contentRepo = new ProductContentRepo();
        $content = $contentRepo->findContent($id) ?? [];
        $relations = $contentRepo->findRelations($id);
        $tags = $contentRepo->findTags($id);
        $productVideos = $contentRepo->findVideos($id);
        $productFaqs = $contentRepo->findFaqs($id);
        $taxonomyTerms = (new TaxonomyRepo())->termsGrouped();
        $allVideos = (new VideoRepo())->findActive();
        $allFaqs = (new FaqRepo())->findActive();

        $score = $contentRepo->computeScore($id, !empty($product['imagen']), !empty($product['observ']));

        echo View::adminPage('admin/productos/edit.php', [
            'adminUser' => $adminUser,
            'product' => $product,
            'posPromoOferta' => $posPromoOferta,
            'variants' => $variants,
            'rubros' => $rubros,
            'subrubros' => $subrubros,
            'departamentos' => $departamentos,
            'proveedores' => $proveedores,
            'csrf' => Csrf::token(),
            'flash' => $_SESSION['admin_flash'] ?? null,
            'showOnboarding' => $this->tickOnboarding((int)$adminUser['id']),
            'pageTitle' => 'Producto: ' . htmlspecialchars(mb_substr((string)($product['produ'] ?? ''), 0, 40)),
            'content' => $content,
            'relations' => $relations,
            'tags' => $tags,
            'videos' => $productVideos,
            'faqs' => $productFaqs,
            'taxonomyTerms' => $taxonomyTerms,
            'relationTypes' => ProductContentRepo::RELATION_TYPES,
            'allVideos' => $allVideos,
            'allFaqs' => $allFaqs,
            'score' => $score,
        ]);
        unset($_SESSION['admin_flash']);
    }

    public function crearCatalogo(array $params): void
    {
        $this->auth->requirePermiso('productos');
        Csrf::check($_POST['_csrf'] ?? null);

        $type = trim((string)($_POST['type'] ?? ''));
        $nombre = trim((string)($_POST['nombre'] ?? ''));
        if ($nombre === '') {
            Response::json(['ok' => false, 'error' => 'El nombre es obligatorio.'], 422);
            return;
        }

        try {
            $pdo = \Perfushopping\Web\Infra\Db::pdo();
            switch ($type) {
                case 'rubro':
                    $st = $pdo->prepare('INSERT INTO rubros (nomrub) VALUES (:n)');
                    $st->execute([':n' => $nombre]);
                    $id = (int)$pdo->lastInsertId();
                    break;
                case 'subrubro':
                    $st = $pdo->prepare('INSERT INTO subrubro (nomsub) VALUES (:n)');
                    $st->execute([':n' => $nombre]);
                    $id = (int)$pdo->lastInsertId();
                    break;
                case 'departamento':
                    $st = $pdo->prepare('INSERT INTO departa (nomdepar) VALUES (:n)');
                    $st->execute([':n' => $nombre]);
                    $id = (int)$pdo->lastInsertId();
                    break;
                default:
                    Response::json(['ok' => false, 'error' => 'Tipo invalido.'], 422);
                    return;
            }
            Response::json(['ok' => true, 'id' => $id, 'nombre' => $nombre], 200);
        } catch (\Throwable $e) {
            Response::json(['ok' => false, 'error' => $e->getMessage()], 500);
        }
    }

    private function tickOnboarding(int $adminUserId): bool
    {
        $repo = new \Perfushopping\Web\Repo\AdminUserRepo();
        if ($repo->onboardingVistas($adminUserId) >= 2) {
            return false;
        }
        $repo->incrementarOnboarding($adminUserId);
        return true;
    }

    public function save(array $params): void
    {
        $this->auth->requirePermiso('productos');
        Csrf::check($_POST['_csrf'] ?? null);

        $idprodu = (int)($_POST['idprodu'] ?? 0);
        $product = $this->repo->find($idprodu);
        if (!$product) {
            $_SESSION['admin_flash'] = ['type' => 'danger', 'text' => 'Producto no encontrado.'];
            Response::redirect('/admin/productos');
        }

        $observ = trim((string)($_POST['observ'] ?? ''));
        $precioBruto = $this->parseMoney((string)($_POST['precio_gross'] ?? ''));
        $precio1Bruto = $this->parseMoney((string)($_POST['precio1_gross'] ?? ''));
        $enweb = isset($_POST['enweb']);
        if ($precioBruto === null || $precio1Bruto === null) {
            $_SESSION['admin_flash'] = ['type' => 'danger', 'text' => 'Carga precios validos.'];
            Response::redirect('/admin/productos/' . $idprodu);
        }

        $produ = trim((string)($_POST['produ'] ?? ''));
        $codrub = (int)($_POST['codrub'] ?? 0);
        $codsub = (int)($_POST['codsub'] ?? 0);
        $codepar = (int)($_POST['codepar'] ?? 0);
        $codprove = trim((string)($_POST['codprove'] ?? ''));
        $ganan1 = (float)str_replace(',', '.', trim((string)($_POST['ganan1'] ?? '0')));
        $ganan2 = (float)str_replace(',', '.', trim((string)($_POST['ganan2'] ?? '0')));
        $ivaRate = (float)($product['tiva'] ?? 0);
        $costoRaw = (string)($_POST['costo_base'] ?? $_POST['precomp'] ?? '');
        $costoBase = $this->parseMoney($costoRaw);
        if (trim($costoRaw) !== '' && $costoBase === null) {
            $_SESSION['admin_flash'] = ['type' => 'danger', 'text' => 'Ingresá un costo válido.'];
            Response::redirect('/admin/productos/' . $idprodu);
        }
        $costoBase ??= 0;
        $bonifRaw = trim((string)($_POST['bonificacion_pct'] ?? ''));
        $bonifPct = $bonifRaw === '' ? 0 : $this->parseMoney($bonifRaw);
        if ($bonifPct === null || $bonifPct > 100) {
            $_SESSION['admin_flash'] = ['type' => 'danger', 'text' => 'La bonificación debe ser un porcentaje entre 0 y 100.'];
            Response::redirect('/admin/productos/' . $idprodu);
        }
        $precomp = round($costoBase * (1 - $bonifPct / 100), 2);
        if (isset($_POST['costo_iva_incluido'])) {
            $precomp = $this->grossToNet($precomp, $ivaRate);
        }

        $promoData = null;
        if (array_key_exists('promo_final_gross', $_POST)) {
            $promoGrossRaw = trim((string)($_POST['promo_final_gross'] ?? ''));
            $promoGross = $this->parseMoney($promoGrossRaw);
            if ($promoGrossRaw !== '' && $promoGross === null) {
                $_SESSION['admin_flash'] = ['type' => 'danger', 'text' => 'Ingresá un precio final de oferta válido.'];
                Response::redirect('/admin/productos/' . $idprodu);
            }
            $expiryRaw = trim((string)($_POST['promo_fecha_hasta'] ?? ''));
            $unitsRaw = trim((string)($_POST['promo_unidades_limite'] ?? ''));
            if ($promoGross !== null && $promoGross > 0) {
                $expiry = null;
                if ($expiryRaw !== '') {
                    $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $expiryRaw);
                    if (!$date || $date->format('Y-m-d') !== $expiryRaw) {
                        $_SESSION['admin_flash'] = ['type' => 'danger', 'text' => 'La fecha de vencimiento de la oferta no es válida.'];
                        Response::redirect('/admin/productos/' . $idprodu);
                    }
                    $expiry = $expiryRaw;
                }
                $units = null;
                if ($unitsRaw !== '') {
                    if (!ctype_digit($unitsRaw) || (int)$unitsRaw <= 0) {
                        $_SESSION['admin_flash'] = ['type' => 'danger', 'text' => 'El límite de unidades debe ser un entero mayor a cero.'];
                        Response::redirect('/admin/productos/' . $idprodu);
                    }
                    $units = (int)$unitsRaw;
                }
                if ($expiry === null && $units === null) {
                    $_SESSION['admin_flash'] = ['type' => 'danger', 'text' => 'La oferta debe tener una fecha de vencimiento, un límite de unidades o ambos.'];
                    Response::redirect('/admin/productos/' . $idprodu);
                }
                $promoData = ['price_cents' => (int)round($promoGross * 100), 'expires_on' => $expiry, 'units_limit' => $units];
            } else {
                $promoData = ['price_cents' => null, 'expires_on' => null, 'units_limit' => null];
            }
        }

        $this->repo->updateProduct($idprodu, $observ, $this->grossToNet($precioBruto, $ivaRate), $this->grossToNet($precio1Bruto, $ivaRate), $enweb, $produ, $codrub, $codsub, $codepar, $codprove, $ganan1, $ganan2, $precomp);

        if ($promoData !== null) {
            (new \Perfushopping\Web\Repo\PosProductPromoRepo())->saveOffer(
                $idprodu,
                $promoData['price_cents'],
                $promoData['expires_on'],
                $promoData['units_limit']
            );
        }

        $this->saveCommercial((int)$idprodu, (array)($_POST['commercial'] ?? []));

        $_SESSION['admin_flash'] = ['type' => 'ok', 'text' => 'Producto actualizado.'];
        Response::redirect('/admin/productos/' . $idprodu);
    }

    public function saveDescription(array $params): void
    {
        $this->auth->requirePermiso('productos');
        Csrf::check($_POST['_csrf'] ?? null);

        $idprodu = (int)($_POST['idprodu'] ?? 0);
        $observ = trim((string)($_POST['observ'] ?? ''));

        $product = $this->repo->find($idprodu);
        if (!$product) {
            Response::json(['ok' => false, 'error' => 'Producto no encontrado.'], 404);
            return;
        }

        $this->repo->saveDescription($idprodu, $observ);
        Response::json(['ok' => true]);
    }

    public function savePrecios(array $params): void
    {
        $this->auth->requirePermiso('productos');
        Csrf::check($_POST['_csrf'] ?? null);

        $idprodu = (int)($_POST['idprodu'] ?? 0);
        $product = $this->repo->find($idprodu);
        if (!$product) {
            Response::json(['ok' => false, 'error' => 'Producto no encontrado.'], 404);
            return;
        }

        $precioBruto = $this->parseMoney((string)($_POST['precio_gross'] ?? ''));
        $precio1Bruto = $this->parseMoney((string)($_POST['precio1_gross'] ?? ''));
        if ($precioBruto === null || $precio1Bruto === null) {
            Response::json(['ok' => false, 'error' => 'Carga precios válidos.'], 422);
            return;
        }

        $ganan1 = (float)str_replace(',', '.', trim((string)($_POST['ganan1'] ?? '0')));
        $ganan2 = (float)str_replace(',', '.', trim((string)($_POST['ganan2'] ?? '0')));
        $precomp = $this->parseMoney((string)($_POST['precomp'] ?? '')) ?? 0;
        if ($precomp < 0) $precomp = 0;

        $ivaRate = (float)($product['tiva'] ?? 0);
        $precioNeto = $this->grossToNet($precioBruto, $ivaRate);
        $precio1Neto = $this->grossToNet($precio1Bruto, $ivaRate);
        $this->repo->updatePrecios($idprodu, $precioNeto, $precio1Neto, $ganan1, $ganan2, $precomp);

        $cambioPrecio = round((float)($product['precio'] ?? 0), 4) !== round($precioNeto, 4)
            || round((float)($product['precio1'] ?? 0), 4) !== round($precio1Neto, 4)
            || round((float)($product['precomp'] ?? 0), 4) !== round($precomp, 4);

        Response::json([
            'ok' => true,
            'precio' => $precioNeto,
            'precio1' => $precio1Neto,
            'precio_gross' => $precioBruto,
            'precio1_gross' => $precio1Bruto,
            'fecompra' => $cambioPrecio ? date('Y-m-d') : (string)($product['fecompra'] ?? ''),
        ]);
    }

    public function savePosOffer(array $params): void
    {
        $this->auth->requirePermiso('productos');
        Csrf::check($_POST['_csrf'] ?? null);

        $idprodu = (int)($_POST['idprodu'] ?? 0);
        $product = $idprodu > 0 ? $this->repo->find($idprodu) : null;
        if (!$product) {
            Response::json(['ok' => false, 'error' => 'Producto no encontrado.'], 404);
            return;
        }

        $priceRaw = trim((string)($_POST['promo_final_gross'] ?? ''));
        $price = $this->parseMoney($priceRaw);
        if ($priceRaw !== '' && ($price === null || $price <= 0)) {
            Response::json(['ok' => false, 'error' => 'Ingresá un precio promocional válido mayor a cero.'], 422);
            return;
        }
        if ($priceRaw === '') {
            try {
                (new \Perfushopping\Web\Repo\PosProductPromoRepo())->saveOffer($idprodu, null, null, null);
                Response::json(['ok' => true, 'message' => 'Oferta desactivada.']);
            } catch (\Throwable $e) {
                Response::json(['ok' => false, 'error' => $e->getMessage()], 500);
            }
            return;
        }
        $expiryRaw = trim((string)($_POST['promo_fecha_hasta'] ?? ''));
        $unitsRaw = trim((string)($_POST['promo_unidades_limite'] ?? ''));
        $expiry = null;
        if ($expiryRaw !== '') {
            $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $expiryRaw);
            if (!$date || $date->format('Y-m-d') !== $expiryRaw) {
                Response::json(['ok' => false, 'error' => 'La fecha de vencimiento no es válida.'], 422);
                return;
            }
            $expiry = $expiryRaw;
        }
        $units = null;
        if ($unitsRaw !== '') {
            if (!ctype_digit($unitsRaw) || (int)$unitsRaw <= 0) {
                Response::json(['ok' => false, 'error' => 'Las unidades promo deben ser un entero mayor a cero.'], 422);
                return;
            }
            $units = (int)$unitsRaw;
        }
        if ($expiry === null && $units === null) {
            Response::json(['ok' => false, 'error' => 'Configurá una fecha de vencimiento, un límite de unidades o ambos.'], 422);
            return;
        }

        try {
            (new \Perfushopping\Web\Repo\PosProductPromoRepo())->saveOffer(
                $idprodu,
                (int)round((float)$price * 100),
                $expiry,
                $units
            );
            Response::json(['ok' => true, 'message' => 'Oferta guardada.']);
        } catch (\Throwable $e) {
            Response::json(['ok' => false, 'error' => $e->getMessage()], 500);
        }
    }

    public function uploadMainImage(array $params): void
    {
        $this->auth->requirePermiso('productos');
        Csrf::check($_POST['_csrf'] ?? null);
        $idprodu = (int)($_POST['idprodu'] ?? 0);

        $product = $this->repo->find($idprodu);
        if (!$product) {
            $_SESSION['admin_flash'] = ['type' => 'danger', 'text' => 'Producto no encontrado.'];
            Response::redirect('/admin/productos');
        }

        $files = $this->normalizeFilesArray($_FILES['images'] ?? null);
        if (!$files) {
            $_SESSION['admin_flash'] = ['type' => 'danger', 'text' => 'Selecciona al menos una imagen.'];
            Response::redirect('/admin/productos/' . $idprodu);
        }

        try {
            $dir = $this->resolveUploadDir();
            $first = $files[0];
            $filename = $this->storeUploadedImage($first, $dir, 'p' . $idprodu . '-main');
            $this->repo->updateMainImage($idprodu, $filename);
            $_SESSION['admin_flash'] = ['type' => 'ok', 'text' => 'Imagen principal actualizada.'];
        } catch (\Throwable $e) {
            $_SESSION['admin_flash'] = ['type' => 'danger', 'text' => $e->getMessage()];
        }
        Response::redirect('/admin/productos/' . $idprodu);
    }

    public function clearMainImage(array $params): void
    {
        $this->auth->requirePermiso('productos');
        Csrf::check($_POST['_csrf'] ?? null);
        $idprodu = (int)($_POST['idprodu'] ?? 0);

        $product = $this->repo->find($idprodu);
        if (!$product) {
            $_SESSION['admin_flash'] = ['type' => 'danger', 'text' => 'Producto no encontrado.'];
            Response::redirect('/admin/productos');
        }
        $this->repo->updateMainImage($idprodu, '');
        $_SESSION['admin_flash'] = ['type' => 'ok', 'text' => 'Imagen principal quitada.'];
        Response::redirect('/admin/productos/' . $idprodu);
    }

public function saveVariantLogistics(array $params): void
    {
        $this->auth->requirePermiso('productos');
        Csrf::check($_POST['_csrf'] ?? null);

        $idprodu = (int)($_POST['idprodu'] ?? 0);
        $idcodgusto = (int)($_POST['idcodgusto'] ?? 0);
        $weightG = max(0, (int)($_POST['weight_g'] ?? 0));
        $heightCm = max(0, (int)($_POST['height_cm'] ?? 0));
        $widthCm = max(0, (int)($_POST['width_cm'] ?? 0));
        $depthCm = max(0, (int)($_POST['depth_cm'] ?? 0));
        $productCategory = trim((string)($_POST['product_category'] ?? ''));

        $product = $this->repo->find($idprodu);
        if (!$product) {
            $_SESSION['admin_flash'] = ['type' => 'danger', 'text' => 'Producto no encontrado.'];
            Response::redirect('/admin/productos/' . $idprodu);
        }

        $this->repo->updateVariantLogistics($idcodgusto, $weightG, $heightCm, $widthCm, $depthCm, $productCategory);
        $_SESSION['admin_flash'] = ['type' => 'ok', 'text' => 'Datos logisticos actualizados.'];
        Response::redirect('/admin/productos/' . $idprodu);
    }

    public function updateVariant(array $params): void
    {
        $this->auth->requirePermiso('productos');
        Csrf::check($_POST['_csrf'] ?? null);

        $idprodu = (int)($_POST['idprodu'] ?? 0);
        $idcodgusto = (int)($_POST['idcodgusto'] ?? 0);
        $nomgusto = trim((string)($_POST['nomgusto'] ?? ''));

        if ($idprodu <= 0 || $idcodgusto <= 0 || $nomgusto === '') {
            $_SESSION['admin_flash'] = ['type' => 'danger', 'text' => 'Datos inválidos.'];
            Response::redirect('/admin/productos/' . max(0, $idprodu));
        }

        $this->repo->updateVariant($idcodgusto, $nomgusto);
        $_SESSION['admin_flash'] = ['type' => 'ok', 'text' => 'Variedad actualizada.'];
        Response::redirect('/admin/productos/' . $idprodu);
    }

    public function uploadVariantImages(array $params): void
    {
        $this->auth->requirePermiso('productos');
        Csrf::check($_POST['_csrf'] ?? null);
        $idprodu = (int)($_POST['idprodu'] ?? 0);
        $idcodgusto = (int)($_POST['idcodgusto'] ?? 0);

        $product = $this->repo->find($idprodu);
        if (!$product) {
            $_SESSION['admin_flash'] = ['type' => 'danger', 'text' => 'Producto no encontrado.'];
            Response::redirect('/admin/productos');
        }

        $files = $this->normalizeFilesArray($_FILES['images'] ?? null);
        if (!$files) {
            $_SESSION['admin_flash'] = ['type' => 'danger', 'text' => 'Selecciona al menos una imagen.'];
            Response::redirect('/admin/productos/' . $idprodu);
        }

        $saved = 0;
        $current = $this->repo->countVariantImages($idcodgusto);
        try {
            $dir = $this->resolveUploadDir();
            foreach ($files as $idx => $file) {
                if (($current + $saved) >= 6) break;
                $filename = $this->storeUploadedImage($file, $dir, 'p' . $idprodu . '-g' . $idcodgusto . '-' . ($idx + 1));
                $this->repo->insertVariantImage($idprodu, $idcodgusto, $filename);
                $saved++;
            }
        } catch (\Throwable $e) {
            $_SESSION['admin_flash'] = ['type' => 'danger', 'text' => $e->getMessage()];
            Response::redirect('/admin/productos/' . $idprodu);
        }
        $_SESSION['admin_flash'] = ['type' => 'ok', 'text' => 'Imagenes cargadas: ' . $saved . '.'];
        Response::redirect('/admin/productos/' . $idprodu);
    }

    public function deleteVariantImage(array $params): void
    {
        $this->auth->requirePermiso('productos');
        Csrf::check($_POST['_csrf'] ?? null);
        $idprodu = (int)($_POST['idprodu'] ?? 0);
        $idcodgusto = (int)($_POST['idcodgusto'] ?? 0);
        $idimagen = (int)($_POST['idimagen'] ?? 0);
        if ($idprodu <= 0 || $idcodgusto <= 0 || $idimagen <= 0) {
            $_SESSION['admin_flash'] = ['type' => 'danger', 'text' => 'Parametros invalidos.'];
            Response::redirect('/admin/productos/' . max(0, $idprodu));
        }
        $this->repo->deleteVariantImage($idimagen, $idprodu, $idcodgusto);
        $_SESSION['admin_flash'] = ['type' => 'ok', 'text' => 'Imagen quitada.'];
        Response::redirect('/admin/productos/' . $idprodu);
    }

    public function describe(array $params): void
    {
        $this->auth->requirePermiso('productos');
        Csrf::check($_POST['_csrf'] ?? null);
        $idprodu = (int)($_POST['idprodu'] ?? 0);

        $product = $this->repo->find($idprodu);
        if (!$product) {
            Response::json(['ok' => false, 'error' => 'Producto no encontrado.'], 404);
            return;
        }
        $variants = $this->repo->variants($idprodu);
        try {
            $text = (new AiProductDescriptionService())->generate($product, $variants);
            Response::json(['ok' => true, 'description' => $text]);
        } catch (\Throwable $e) {
            Response::json(['ok' => false, 'error' => $e->getMessage()], 500);
        }
    }

    public function describeCommercial(array $params): void
    {
        $this->auth->requirePermiso('productos');
        Csrf::check($_POST['_csrf'] ?? null);
        $idprodu = (int)($_POST['idprodu'] ?? 0);

        $product = $this->repo->find($idprodu);
        if (!$product) {
            Response::json(['ok' => false, 'error' => 'Producto no encontrado.'], 404);
            return;
        }
        $variants = $this->repo->variants($idprodu);
        try {
            $result = (new AiCommercialContentService())->suggestForProduct($product, $variants);
            Response::json(['ok' => true, 'content' => $result['content'], 'tags' => $result['tags']]);
        } catch (\Throwable $e) {
            Response::json(['ok' => false, 'error' => $e->getMessage()], 500);
        }
    }

    public function aiTags(array $params): void
    {
        $this->auth->requirePermiso('productos');
        Csrf::check($_POST['_csrf'] ?? null);
        $idprodu = (int)($_POST['idprodu'] ?? 0);

        $product = $this->repo->find($idprodu);
        if (!$product) {
            Response::json(['ok' => false, 'error' => 'Producto no encontrado.'], 404);
            return;
        }
        $variants = $this->repo->variants($idprodu);
        try {
            $tags = (new AiTaggingService())->suggestAndApply($idprodu, $product, $variants);
            Response::json(['ok' => true, 'tags' => $tags]);
        } catch (\Throwable $e) {
            Response::json(['ok' => false, 'error' => $e->getMessage()], 500);
        }
    }

    public function delete(array $params): void
    {
        $this->auth->requirePermiso('productos');
        Csrf::check($_POST['_csrf'] ?? null);
        $idprodu = (int)($_POST['idprodu'] ?? 0);
        if ($idprodu <= 0) {
            $_SESSION['admin_flash'] = ['type' => 'danger', 'text' => 'ID invalido.'];
            Response::redirect('/admin/productos');
        }
        $this->repo->deleteProduct($idprodu);
        $_SESSION['admin_flash'] = ['type' => 'ok', 'text' => 'Producto eliminado permanentemente.'];
        Response::redirect('/admin/productos');
    }

    public function saveBarcode(array $params): void
    {
        $this->auth->requirePermiso('productos');
        Csrf::check($_POST['_csrf'] ?? null);

        $idprodu = (int)($_POST['idprodu'] ?? 0);
        $idcodgusto = (int)($_POST['idcodgusto'] ?? 0);
        $codscan = trim((string)($_POST['codscan'] ?? ''));

        if ($idprodu <= 0 || $idcodgusto <= 0 || $codscan === '') {
            Response::json(['ok' => false, 'error' => 'Datos inválidos.']);
            return;
        }

        $this->repo->updateVariantBarcode($idcodgusto, $codscan);
        Response::json(['ok' => true]);
    }

    public function printLabels(array $params): void
    {
        $this->auth->requirePermiso('productos');
        $id = (int)($params['id'] ?? 0);

        $product = $this->repo->find($id);
        if (!$product) {
            $_SESSION['admin_flash'] = ['type' => 'danger', 'text' => 'Producto no encontrado.'];
            Response::redirect('/admin/productos');
        }

        $variants = $this->repo->variants($id);
        if (!$variants) {
            $_SESSION['admin_flash'] = ['type' => 'warning', 'text' => 'El producto no tiene variedades para etiquetar.'];
            Response::redirect('/admin/productos/' . $id);
        }

        // Si es POST, usar selección del usuario
        $selectedVariants = [];
        $quantities = [];
        $showWholesale = ($_SERVER['REQUEST_METHOD'] === 'POST')
            ? isset($_POST['precio_mayorista'])
            : (($_GET['mayorista'] ?? '0') === '1');
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $selectedVariants = $_POST['variants'] ?? [];
            $quantities = $_POST['qty'] ?? [];
            $variants = array_filter($variants, function($v) use ($selectedVariants) {
                return in_array((int)($v['idcodgusto'] ?? 0), $selectedVariants);
            });
        }

        $impresoraEtiquetas = null;
        try {
            $impresoraEtiquetas = (new \Perfushopping\Web\Repo\PrintJobRepo())->impresoraEtiquetas();
        } catch (\Throwable $e) {
            $impresoraEtiquetas = null;
        }

        echo View::render('admin/productos/labels.php', [
            'product' => $product,
            'variants' => $variants,
            'showPrice' => ($_GET['precio'] ?? '1') === '1',
            'showDesc' => ($_GET['desc'] ?? '1') === '1',
            'showVariant' => ($_GET['variedad'] ?? '1') === '1',
            'showWholesale' => $showWholesale,
            'quantities' => $quantities,
            'selectedVariants' => $selectedVariants,
            'impresoraEtiquetas' => $impresoraEtiquetas,
        ]);
    }

    /**
     * Descarga las etiquetas como archivo EPL (Eltron/Honeywell) para
     * impresoras térmicas tipo PC42t que no rasterizan HTML del navegador.
     * Stock: 80mm, 2 columnas de 38x25mm con 1mm de separación.
     */
    public function etiquetasEpl(array $params): void
    {
        $this->auth->requirePermiso('productos');
        $id = (int)($params['id'] ?? 0);

        $product = $this->repo->find($id);
        if (!$product) {
            $_SESSION['admin_flash'] = ['type' => 'danger', 'text' => 'Producto no encontrado.'];
            Response::redirect('/admin/productos');
        }

        $selectedVariants = array_map('intval', (array)($_POST['variants'] ?? []));
        $quantities = (array)($_POST['qty'] ?? []);
        $showWholesale = isset($_POST['precio_mayorista']);
        $dpi = ((int)($_POST['dpi'] ?? 203)) === 300 ? 300 : 203;
        $rot = (int)($_POST['rot'] ?? 0);
        if (!in_array($rot, [0, 1, 2, 3], true)) {
            $rot = 0;
        }

        $variants = array_values(array_filter($this->repo->variants($id), function ($v) use ($selectedVariants) {
            return in_array((int)($v['idcodgusto'] ?? 0), $selectedVariants, true);
        }));
        if (!$variants) {
            $_SESSION['admin_flash'] = ['type' => 'warning', 'text' => 'Seleccioná al menos una variedad.'];
            Response::redirect('/admin/productos/etiquetas/' . $id);
        }

        $epl = $this->buildEpl($product, $variants, $quantities, $dpi, $rot, $showWholesale);
        header('Content-Type: text/plain; charset=us-ascii');
        header('Content-Disposition: attachment; filename="etiquetas-' . $id . '.epl"');
        header('Content-Length: ' . strlen($epl));
        echo $epl;
        exit;
    }

    private function buildEpl(array $product, array $variants, array $quantities, int $dpi, int $rot = 0, bool $showWholesale = false): string
    {
        $dpm = $dpi / 25.4;
        $labelW = (int)round(38 * $dpm);
        $labelH = (int)round(25 * $dpm);
        $gap = (int)round(1 * $dpm);
        $pageW = (int)round(80 * $dpm);
        $marginX = (int)round(1.5 * $dpm);
        $marginY = (int)round(1 * $dpm);

        $fontSmall = $dpi === 300 ? 3 : 2;
        $fontBig = $dpi === 300 ? 4 : 3;
        $lhSmall = $dpi === 300 ? 15 : 12;
        $lhBig = $dpi === 300 ? 20 : 15;
        $narrow = $dpi === 300 ? 3 : 2;

        $tiva = (float)($product['tiva'] ?? 0);
        $price = '$' . number_format((float)($product['precio'] ?? 0) * (1 + $tiva / 100), 0, ',', '.');
        $priceWs = 'May $' . number_format((float)($product['precio1'] ?? 0) * (1 + $tiva / 100), 0, ',', '.');
        $idprodu = (int)($product['idprodu'] ?? 0);
        $nameLines = str_split($this->eplText((string)($product['produ'] ?? '')), $dpi === 300 ? 26 : 36);

        $labels = [];
        foreach ($variants as $v) {
            $vid = (int)($v['idcodgusto'] ?? 0);
            $qty = max(1, (int)($quantities[$vid] ?? 1));
            $codscan = trim((string)($v['codscan'] ?? ''));
            $ean = ($codscan !== '' && strlen($codscan) === 13 && ctype_digit($codscan))
                ? $codscan
                : Barcode::ean13($vid);
            $nomgusto = trim((string)($v['nomgusto'] ?? ''));
            $sub = '#' . $idprodu . ($nomgusto !== '' ? ' / ' . $this->eplText($nomgusto) : '');
            for ($i = 0; $i < $qty; $i++) {
                $labels[] = ['ean' => $ean, 'nameLines' => $nameLines, 'sub' => $sub];
            }
        }
        if (!$labels) {
            return "N\n";
        }

        $out = "N\nq{$pageW}\nQ{$labelH},{$gap}\n";
        foreach (array_chunk($labels, 2) as $row) {
            $out .= "N\n";
            foreach ($row as $col => $lb) {
                $x = $marginX + $col * ($labelW + $gap);
                $y = $marginY;
                foreach ($lb['nameLines'] as $line) {
                    if ($line === '') {
                        continue;
                    }
                    $out .= 'A' . $x . ',' . $y . ',' . $rot . ',' . $fontSmall . ',1,1,N,"' . $line . "\"\n";
                    $y += $lhSmall + 1;
                }
                $out .= 'A' . $x . ',' . $y . ',' . $rot . ',' . $fontSmall . ',1,1,N,"' . $lb['sub'] . "\"\n";
                $y += $lhSmall + 3;
                $out .= 'A' . $x . ',' . $y . ',' . $rot . ',' . $fontBig . ',1,1,N,"' . $price . "\"\n";
                $y += $lhBig + 2;
                if ($showWholesale) {
                    $out .= 'A' . $x . ',' . $y . ',' . $rot . ',' . $fontSmall . ',1,1,N,"' . $priceWs . "\"\n";
                    $y += $lhSmall + 3;
                }
                $barH = max((int)round(8 * $dpm), $labelH - $y - 4);
                // EPL barcode syntax: B x,y,rotation,type,narrow,wide,height,HRI,data.
                // Type 3 is EAN-13; pass the first 12 digits so the printer adds its check digit.
                $out .= 'B' . $x . ',' . $y . ',' . $rot . ',3,' . $narrow . ',7,' . $barH . ',B,"' . substr($lb['ean'], 0, 12) . "\"\n";
            }
            $out .= "P1\n";
        }
        return $out;
    }

    private function eplText(string $s): string
    {
        $s = @iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $s) ?: '';
        $s = str_replace(['"', "\n", "\r"], ["'", ' ', ''], $s);
        return (string)preg_replace('/[^ -~]/', '', $s);
    }

    public function etiquetasA4(array $params): void
    {
        $adminUser = $this->auth->requirePermiso('productos');

        $q = trim((string)($_GET['q'] ?? ''));
        $codsub = (int)($_GET['codsub'] ?? 0);
        $codrub = (int)($_GET['codrub'] ?? 0);
        $fecDesde = trim((string)($_GET['fecdesde'] ?? ''));
        $fecHasta = trim((string)($_GET['fechasta'] ?? ''));
        $iddepo = (int)($_GET['iddepo'] ?? 0);
        $conStock = ($_GET['stock'] ?? '1') === '1';
        $page = max(1, (int)($_GET['page'] ?? 1));
        $perPage = 50;

        $result = $this->repo->etiquetasList($q, $codsub, $codrub, $fecDesde, $fecHasta, $iddepo ?: null, $conStock, $perPage, $page);

        $depositos = array_values(array_filter(
            (new StockRepo())->depositos(),
            static fn ($d) => (int)($d['marca'] ?? 0) === 2
        ));

        echo View::adminPage('admin/productos/etiquetas-a4.php', [
            'adminUser' => $adminUser,
            'rows' => $result['items'],
            'total' => $result['total'],
            'page' => $result['page'],
            'perPage' => $result['perPage'],
            'q' => $q,
            'codsub' => $codsub,
            'codrub' => $codrub,
            'fecDesde' => $fecDesde,
            'fecHasta' => $fecHasta,
            'iddepo' => $iddepo,
            'conStock' => $conStock,
            'brands' => $this->repo->brandOptions(),
            'categories' => $this->repo->categoryOptions(),
            'depositos' => $depositos,
            'csrf' => Csrf::token(),
            'pageTitle' => 'Etiquetas de precio A4',
        ]);
    }

    public function etiquetasA4Imprimir(array $params): void
    {
        $this->auth->requirePermiso('productos');
        Csrf::check($_POST['_csrf'] ?? null);

        $sel = array_map('intval', (array)($_POST['sel'] ?? []));
        $qty = (array)($_POST['qty'] ?? []);
        if (!$sel) {
            $_SESSION['admin_flash'] = ['type' => 'warning', 'text' => 'Tildá al menos una variedad para imprimir.'];
            Response::redirect('/admin/productos/etiquetas-a4');
        }

        $rows = $this->repo->etiquetasPorIds($sel);
        $labels = [];
        foreach ($rows as $row) {
            $idg = (int)($row['idcodgusto'] ?? 0);
            if (!in_array($idg, $sel, true)) {
                continue;
            }
            $n = max(1, min(999, (int)($qty[$idg] ?? 1)));
            $codscan = preg_replace('/\D/', '', (string)($row['codscan'] ?? ''));
            $precio = (float)($row['precio'] ?? 0) * (1 + (float)($row['tiva'] ?? 0) / 100);
            for ($i = 0; $i < $n; $i++) {
                $labels[] = [
                    'idprodu' => (int)($row['idprodu'] ?? 0),
                    'produ' => (string)($row['produ'] ?? ''),
                    'nomgusto' => (string)($row['nomgusto'] ?? ''),
                    'codscan' => $codscan,
                    'precio' => $precio,
                ];
            }
        }
        if (!$labels) {
            $_SESSION['admin_flash'] = ['type' => 'warning', 'text' => 'No hay etiquetas para imprimir.'];
            Response::redirect('/admin/productos/etiquetas-a4');
        }

        echo View::render('admin/productos/etiquetas-a4-print.php', [
            'labels' => $labels,
        ]);
    }

    public function createVariant(array $params): void
    {
        $this->auth->requirePermiso('productos');
        Csrf::check($_POST['_csrf'] ?? null);

        $idprodu = (int)($_POST['idprodu'] ?? 0);
        $nomgusto = trim((string)($_POST['nomgusto'] ?? ''));
        $codscan = trim((string)($_POST['codscan'] ?? ''));

        if ($idprodu <= 0 || $nomgusto === '') {
            $_SESSION['admin_flash'] = ['type' => 'danger', 'text' => 'Nombre de variedad obligatorio.'];
            Response::redirect('/admin/productos/' . $idprodu);
        }

        $product = $this->repo->find($idprodu);
        if (!$product) {
            $_SESSION['admin_flash'] = ['type' => 'danger', 'text' => 'Producto no encontrado.'];
            Response::redirect('/admin/productos');
        }

        $idcodgusto = $this->repo->createVariant($idprodu, $nomgusto, $codscan);

        // Upload image if provided
        if (isset($_FILES['imagen']) && $_FILES['imagen']['error'] === UPLOAD_ERR_OK) {
            try {
                $dir = $this->resolveUploadDir();
                $filename = $this->storeUploadedImage($_FILES['imagen'], $dir, 'p' . $idprodu . '-g' . $idcodgusto);
                $this->repo->insertVariantImage($idprodu, $idcodgusto, $filename);
            } catch (\Throwable $e) {
                $_SESSION['admin_flash'] = ['type' => 'warning', 'text' => 'Variedad creada, pero error al subir imagen: ' . $e->getMessage()];
                Response::redirect('/admin/productos/' . $idprodu);
            }
        }

        $_SESSION['admin_flash'] = ['type' => 'ok', 'text' => 'Variedad "' . htmlspecialchars($nomgusto) . '" creada.'];
        Response::redirect('/admin/productos/' . $idprodu);
    }

    public function deleteVariant(array $params): void
    {
        $this->auth->requirePermiso('productos');
        Csrf::check($_POST['_csrf'] ?? null);
        $idprodu = (int)($_POST['idprodu'] ?? 0);
        $idcodgusto = (int)($_POST['idcodgusto'] ?? 0);
        if ($idprodu <= 0 || $idcodgusto <= 0) {
            $_SESSION['admin_flash'] = ['type' => 'danger', 'text' => 'Parametros invalidos.'];
            Response::redirect('/admin/productos/' . max(0, $idprodu));
        }
        $this->repo->deleteVariant($idcodgusto);
        $_SESSION['admin_flash'] = ['type' => 'ok', 'text' => 'Variedad eliminada.'];
        Response::redirect('/admin/productos/' . $idprodu);
    }

    private function saveCommercial(int $productId, array $commercial): void
    {
        $repo = new ProductContentRepo();
        $repo->saveContent($productId, $commercial);

        $relations = [];
        foreach ((array)($commercial['relations'] ?? []) as $rel) {
            $rid = (int)($rel['related_id'] ?? 0);
            if ($rid <= 0 || $rid === $productId) continue;
            $relations[] = [
                'related_id' => $rid,
                'type' => trim((string)($rel['type'] ?? 'complement')),
                'sort_order' => 0,
            ];
        }
        $repo->saveRelations($productId, $relations);

        $tags = [];
        foreach ((array)($commercial['tags'] ?? []) as $key => $values) {
            $key = trim((string)$key);
            if ($key === '') continue;
            foreach ((array)$values as $value) {
                $value = trim((string)$value);
                if ($value === '') continue;
                $tags[] = ['taxonomy_key' => $key, 'term_value' => $value, 'source' => 'manual', 'ai_suggested' => 0, 'verified' => 1];
            }
        }
        $repo->saveTags($productId, $tags);

        $videoIds = array_values(array_filter(array_map('intval', (array)($commercial['videos'] ?? []))));
        $repo->saveVideos($productId, $videoIds);

        $faqIds = array_values(array_filter(array_map('intval', (array)($commercial['faqs'] ?? []))));
        $repo->saveFaqs($productId, $faqIds);
    }

    private function grossToNet(float $gross, float $ivaRate): float
    {
        $factor = 1.0 + ($ivaRate / 100.0);
        return $factor > 0 ? round($gross / $factor, 2) : round($gross, 2);
    }

    private function parseMoney(string $value): ?float
    {
        $value = trim(str_replace(['$', ' '], '', $value));
        if ($value === '') return null;
        if (str_contains($value, ',') && str_contains($value, '.')) {
            $value = str_replace('.', '', $value);
            $value = str_replace(',', '.', $value);
        } else {
            $value = str_replace(',', '.', $value);
        }
        if (!is_numeric($value) || (float)$value < 0) return null;
        return round((float)$value, 2);
    }

    private function normalizeFilesArray(mixed $raw): array
    {
        if (!is_array($raw) || !isset($raw['name'])) return [];
        $out = [];
        if (is_array($raw['name'])) {
            foreach ($raw['name'] as $i => $name) {
                $out[] = [
                    'name' => is_string($name) ? $name : '',
                    'tmp_name' => is_array($raw['tmp_name'] ?? null) && isset($raw['tmp_name'][$i]) && is_string($raw['tmp_name'][$i]) ? $raw['tmp_name'][$i] : '',
                    'size' => is_array($raw['size'] ?? null) && isset($raw['size'][$i]) ? (int)$raw['size'][$i] : 0,
                    'error' => is_array($raw['error'] ?? null) && isset($raw['error'][$i]) ? (int)$raw['error'][$i] : UPLOAD_ERR_NO_FILE,
                ];
            }
        } else {
            $out[] = [
                'name' => is_string($raw['name']) ? $raw['name'] : '',
                'tmp_name' => is_string($raw['tmp_name'] ?? '') ? $raw['tmp_name'] : '',
                'size' => (int)($raw['size'] ?? 0),
                'error' => (int)($raw['error'] ?? UPLOAD_ERR_NO_FILE),
            ];
        }
        return array_values(array_filter($out, static fn(array $f): bool => $f['error'] === UPLOAD_ERR_OK && $f['tmp_name'] !== ''));
    }

    private function resolveUploadDir(): string
    {
        $base = defined('APP_BASE_DIR') ? (string)APP_BASE_DIR : (string)realpath(__DIR__ . '/../..');
        $candidates = [
            rtrim($base, '/\\') . '/public_html/upload',
            rtrim($base, '/\\') . '/public/upload',
            rtrim($base, '/\\') . '/upload',
        ];
        foreach ($candidates as $candidate) {
            if (is_dir($candidate) || @mkdir($candidate, 0775, true)) {
                return $candidate;
            }
        }
        throw new \RuntimeException('No se encontro directorio de uploads.');
    }

    private function storeUploadedImage(array $file, string $dir, string $prefix): string
    {
        if ($file['size'] > 8 * 1024 * 1024) throw new \RuntimeException('Maximo 8 MB por archivo.');
        if (!is_uploaded_file($file['tmp_name'])) throw new \RuntimeException('Archivo subido invalido.');

        $original = $this->normalizeFilename($file['name']);
        $ext = strtolower(pathinfo($original, PATHINFO_EXTENSION));
        if (!in_array($ext, ['jpg', 'jpeg', 'png', 'webp'], true)) throw new \RuntimeException('Solo JPG, PNG o WEBP.');

        $prefix = trim($prefix, '-');
        $filename = $this->uniqueFilename($dir, $prefix . '-' . $original);
        $dest = rtrim($dir, '/\\') . DIRECTORY_SEPARATOR . $filename;
        $tmpDest = $dest . '.tmp_' . bin2hex(random_bytes(6));
        if (!move_uploaded_file($file['tmp_name'], $tmpDest)) throw new \RuntimeException('No se pudo mover la imagen.');
        @chmod($tmpDest, 0644);
        if (!@rename($tmpDest, $dest)) { @unlink($tmpDest); throw new \RuntimeException('No se pudo guardar.'); }
        return $filename;
    }

    private function normalizeFilename(string $value): string
    {
        $value = trim($value);
        $value = str_replace('\\', '/', $value);
        $value = basename($value);
        $value = trim($value, "\"' ");
        $value = preg_replace('/\s+/', '-', $value) ?? $value;
        $value = mb_strtolower($value);
        $value = str_replace(['á','é','í','ó','ú','ñ','ü'], ['a','e','i','o','u','n','u'], $value);
        $value = preg_replace('/[^a-z0-9._-]+/', '-', $value) ?? $value;
        $value = trim($value, '-.');
        return $value ?: 'imagen';
    }

    private function uniqueFilename(string $dir, string $filename): string
    {
        $name = pathinfo($filename, PATHINFO_FILENAME);
        $ext = strtolower(pathinfo($filename, PATHINFO_EXTENSION));
        $candidate = $filename;
        $i = 1;
        while (is_file(rtrim($dir, '/\\') . DIRECTORY_SEPARATOR . $candidate)) {
            $candidate = $name . '-' . $i . ($ext ? '.' . $ext : '');
            $i++;
        }
        return $candidate;
    }
}
