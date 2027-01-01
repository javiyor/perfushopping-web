<?php
declare(strict_types=1);

require __DIR__ . '/../src/bootstrap.php';

// Referral capture (30 days)
if (isset($_GET['ref']) && is_string($_GET['ref'])) {
    $ref = strtoupper(trim($_GET['ref']));
    if ($ref !== '' && preg_match('/^[A-Z0-9]{4,24}$/', $ref)) {
        setcookie('ref_code', $ref, [
            'expires' => time() + 60 * 60 * 24 * 30,
            'path' => '/',
            'secure' => (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off'),
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
        $_COOKIE['ref_code'] = $ref;
    }
}

use Perfushopping\Web\Support\Response;
use Perfushopping\Web\Support\Router;
use Perfushopping\Web\Controller\HomeController;
use Perfushopping\Web\Controller\ProductController;
use Perfushopping\Web\Controller\CartController;
use Perfushopping\Web\Controller\CheckoutController;
use Perfushopping\Web\Controller\AuthController;
use Perfushopping\Web\Controller\MercadoPagoController;
use Perfushopping\Web\Controller\NaveController;
use Perfushopping\Web\Controller\LegalController;
use Perfushopping\Web\Controller\AffiliateController;
use Perfushopping\Web\Controller\ApiSyncController;
use Perfushopping\Web\Controller\ApiUploadController;
use Perfushopping\Web\Controller\ApiSyncTablesController;
use Perfushopping\Web\Controller\DemoTechController;
use Perfushopping\Web\Controller\SearchController;
use Perfushopping\Web\Controller\NquireController;
use Perfushopping\Web\Controller\PromoTarjetasController as PromoTarjetasController;
use Perfushopping\Web\Controller\MetaWebhookController;
use Perfushopping\Web\Controller\AdminProductController;
use Perfushopping\Web\Admin\AuthController as AdminAuthController;
use Perfushopping\Web\Admin\DashboardController as AdminDashboardController;
use Perfushopping\Web\Admin\UserController as AdminUserController;
use Perfushopping\Web\Admin\ProductController as AdminProductControllerNew;
use Perfushopping\Web\Admin\ImportController as AdminImportController;
use Perfushopping\Web\Admin\PriceUpdateController as AdminPriceUpdateController;
use Perfushopping\Web\Admin\PromoTarjetaController as AdminPromoTarjetaController;
use Perfushopping\Web\Admin\DepartamentoController as AdminDepartamentoController;
use Perfushopping\Web\Admin\DepositoController as AdminDepositoController;
use Perfushopping\Web\Admin\CustomerController as AdminCustomerController;
use Perfushopping\Web\Admin\ProveedorController as AdminProveedorController;
use Perfushopping\Web\Admin\PresupuestoController as AdminPresupuestoController;
use Perfushopping\Web\Admin\RemitoController as AdminRemitoController;
use Perfushopping\Web\Admin\FacturaController as AdminFacturaController;
use Perfushopping\Web\Admin\VoucherController as AdminVoucherController;
use Perfushopping\Web\Admin\UbicacionController as AdminUbicacionController;
use Perfushopping\Web\Admin\FormaPagoController as AdminFormaPagoController;
use Perfushopping\Web\Admin\ReciboController as AdminReciboController;
use Perfushopping\Web\Admin\CtaCteController as AdminCtaCteController;
use Perfushopping\Web\Admin\SesionController as AdminSesionController;
use Perfushopping\Web\Admin\StockController as AdminStockController;
use Perfushopping\Web\Admin\PrintConfigController as AdminPrintConfigController;
use Perfushopping\Web\Admin\ReporteController as AdminReporteController;
use Perfushopping\Web\Admin\OrdenCompraController as AdminOrdenCompraController;
use Perfushopping\Web\Admin\CajaController as AdminCajaController;
use Perfushopping\Web\Admin\ArcaController as AdminArcaController;
use Perfushopping\Web\Admin\EmpleadoController as AdminEmpleadoController;
use Perfushopping\Web\Admin\EmpleadoTareaController as AdminEmpleadoTareaController;
use Perfushopping\Web\Admin\VacacionesController as AdminVacacionesController;
use Perfushopping\Web\Admin\ProveedorCtaCteController as AdminProveedorCtaCteController;
use Perfushopping\Web\Admin\WebOrderController as AdminWebOrderController;
use Perfushopping\Web\Admin\WebUserController as AdminWebUserController;
use Perfushopping\Web\Admin\WholesaleController as AdminWholesaleController;
use Perfushopping\Web\Admin\AffiliateController as AdminAffiliateController;
use Perfushopping\Web\Admin\WithdrawalController as AdminWithdrawalController;
use Perfushopping\Web\Admin\WhatsappCatalog\Controller as AdminWhatsAppCatalogController;
use Perfushopping\Web\Admin\CapacitacionController as AdminCapacitacionController;
use Perfushopping\Web\Admin\CorreoController as AdminCorreoController;
use Perfushopping\Web\Admin\ChequeController as AdminChequeController;
use Perfushopping\Web\Admin\OrdenPagoController as AdminOrdenPagoController;
use Perfushopping\Web\Admin\EmailController as AdminEmailController;
use Perfushopping\Web\Admin\BadgeController as AdminBadgeController;
use Perfushopping\Web\Admin\SucursalController as AdminSucursalController;
use Perfushopping\Web\Admin\EmpresaController as AdminEmpresaController;
use Perfushopping\Web\Admin\NotaPedidoController as AdminNotaPedidoController;
use Perfushopping\Web\Admin\CompraController as AdminCompraController;
use Perfushopping\Web\Admin\PuntosController as AdminPuntosController;
use Perfushopping\Web\Admin\PortadaController as AdminPortadaController;
use Perfushopping\Web\Admin\PromoWebController as AdminPromoWebController;
use Perfushopping\Web\Admin\EnvioController as AdminEnvioController;
use Perfushopping\Web\Admin\SocialInboxController as AdminSocialInboxController;
use Perfushopping\Web\Admin\GastoController as AdminGastoController;
use Perfushopping\Web\Admin\BancoController as AdminBancoController;
use Perfushopping\Web\Admin\BancoCuentaController as AdminBancoCuentaController;
use Perfushopping\Web\Admin\BancoMovimientoController as AdminBancoMovimientoController;
use Perfushopping\Web\Admin\CuentaContableController as AdminCuentaContableController;
use Perfushopping\Web\Admin\Marketing\AnalyticsController as AdminMarketingAnalyticsController;
use Perfushopping\Web\Admin\Marketing\ArticleController as AdminMarketingArticleController;
use Perfushopping\Web\Admin\Marketing\BrandBlockController as AdminMarketingBrandBlockController;
use Perfushopping\Web\Admin\Marketing\BrandPageController as AdminMarketingBrandPageController;
use Perfushopping\Web\Admin\Marketing\CampaignBlockController as AdminMarketingCampaignBlockController;
use Perfushopping\Web\Admin\Marketing\CampaignController as AdminMarketingCampaignController;
use Perfushopping\Web\Admin\Marketing\EntitySearchController as AdminMarketingEntitySearchController;
use Perfushopping\Web\Admin\Marketing\FaqController as AdminMarketingFaqController;
use Perfushopping\Web\Admin\Marketing\HomeBlockController as AdminMarketingHomeBlockController;
use Perfushopping\Web\Admin\Marketing\NeedController as AdminMarketingNeedController;
use Perfushopping\Web\Admin\Marketing\QuizController as AdminMarketingQuizController;
use Perfushopping\Web\Admin\Marketing\RoutineController as AdminMarketingRoutineController;
use Perfushopping\Web\Admin\Marketing\TopicController as AdminMarketingTopicController;
use Perfushopping\Web\Admin\Marketing\VideoController as AdminMarketingVideoController;
use Perfushopping\Web\Controller\Marketing\AnalyticsController as PublicAnalyticsController;
use Perfushopping\Web\Controller\Marketing\ArticleController as PublicArticleController;
use Perfushopping\Web\Controller\Marketing\BrandPageController as PublicBrandPageController;
use Perfushopping\Web\Controller\Marketing\CampaignController as PublicCampaignController;
use Perfushopping\Web\Controller\Marketing\LearnController;
use Perfushopping\Web\Controller\Marketing\NeedController as PublicNeedController;
use Perfushopping\Web\Controller\Marketing\QuizController as PublicQuizController;
use Perfushopping\Web\Controller\Marketing\RoutineController as PublicRoutineController;
use Perfushopping\Web\Controller\Marketing\TopicController as PublicTopicController;
use Perfushopping\Web\Controller\Marketing\VideoController as PublicVideoController;

$router = new Router();

// Health
$router->get('/health', [\Perfushopping\Web\Controller\HealthController::class, 'check']);
// Public - Catalog feed para Meta (sin auth)
$router->get('/catalog_products.csv', [\Perfushopping\Web\Controller\CatalogFeedController::class, 'csv']);
$router->get('/', [HomeController::class, 'index']);
$router->get('/buscar', [SearchController::class, 'index']);
$router->post('/api/nquire/price', [NquireController::class, 'price']);

$router->get('/p/(?P<id>\d+)', [ProductController::class, 'show']);
// Marketing / contenido público
$router->get('/aprende', [LearnController::class, 'index']);
$router->get('/aprende/videos/(?P<slug>[a-z0-9-]+)', [PublicVideoController::class, 'show']);
$router->get('/articulos', [PublicArticleController::class, 'index']);
$router->get('/articulos/(?P<slug>[a-z0-9-]+)', [PublicArticleController::class, 'show']);
$router->get('/temas', [PublicTopicController::class, 'index']);
$router->get('/temas/(?P<slug>[a-z0-9-]+)', [PublicTopicController::class, 'show']);
$router->get('/soluciones', [PublicNeedController::class, 'index']);
$router->get('/soluciones/(?P<slug>[a-z0-9-]+)', [PublicNeedController::class, 'show']);
$router->get('/rutinas', [PublicRoutineController::class, 'index']);
$router->get('/rutinas/(?P<slug>[a-z0-9-]+)', [PublicRoutineController::class, 'show']);
$router->get('/campanas', [PublicCampaignController::class, 'index']);
$router->get('/campanas/(?P<slug>[a-z0-9-]+)', [PublicCampaignController::class, 'show']);
$router->get('/marcas/(?P<slug>[a-z0-9-]+)', [PublicBrandPageController::class, 'show']);
$router->post('/api/a/event', [PublicAnalyticsController::class, 'event']);
$router->get('/api/a/pixel.gif', [PublicAnalyticsController::class, 'sessionPixel']);
$router->get('/encontra-tu-rutina', [PublicQuizController::class, 'index']);
$router->get('/encontra-tu-rutina/(?P<slug>[a-z0-9-]+)', [PublicQuizController::class, 'show']);
$router->post('/encontra-tu-rutina/(?P<slug>[a-z0-9-]+)/resultado', [PublicQuizController::class, 'result']);

// Legal
$router->get('/terms', [LegalController::class, 'terms']);
$router->get('/politica-de-privacidad', [LegalController::class, 'privacy']);
$router->get('/eliminacion-de-datos', [LegalController::class, 'dataDeletion']);
// Backwards-compatible alias to the current privacy policy.
$router->get('/privacy', [LegalController::class, 'privacy']);
$router->get('/terms/affiliate', [LegalController::class, 'affiliateTerms']);

// Cart
$router->get('/cart', [CartController::class, 'view']);
$router->post('/cart/add', [CartController::class, 'add']);
$router->post('/cart/add-routine', [CartController::class, 'addRoutine']);
$router->get('/cart/add-routine/(?P<id>\d+)', [CartController::class, 'addRoutineById']);
$router->post('/cart/update', [CartController::class, 'update']);
$router->post('/cart/remove', [CartController::class, 'remove']);
$router->post('/cart/clear', [CartController::class, 'clear']);

// Checkout
$router->get('/checkout', [CheckoutController::class, 'index']);
$router->post('/checkout', [CheckoutController::class, 'submit']);

// Payments (minorista)
$router->post('/pay/mp', [MercadoPagoController::class, 'createPreference']);
$router->get('/pay/mp/start', [MercadoPagoController::class, 'start']);
$router->get('/pay/mp/success', [MercadoPagoController::class, 'success']);
$router->get('/pay/mp/pending', [MercadoPagoController::class, 'pending']);
$router->get('/pay/mp/failure', [MercadoPagoController::class, 'failure']);

// Webhook
$router->post('/mp/webhook', [MercadoPagoController::class, 'webhook']);
$router->get('/webhooks/meta', [MetaWebhookController::class, 'verify']);
$router->post('/webhooks/meta', [MetaWebhookController::class, 'receive']);

// Payments Nave (minorista)
$router->get('/pay/nave/diagnose', [NaveController::class, 'diagnose']);
$router->get('/pay/nave/start', [NaveController::class, 'start']);
$router->get('/pay/nave/success', [NaveController::class, 'success']);
$router->get('/pay/nave/pending', [NaveController::class, 'pending']);
$router->get('/pay/nave/failure', [NaveController::class, 'failure']);

// Webhook
$router->post('/nave/webhook', [NaveController::class, 'webhook']);

// Auth
$router->get('/login', [AuthController::class, 'loginForm']);
$router->post('/login', [AuthController::class, 'login']);
$router->get('/register', [AuthController::class, 'registerForm']);
$router->post('/register', [AuthController::class, 'register']);
$router->post('/activate/resend', [AuthController::class, 'resendActivation']);
$router->post('/logout', [AuthController::class, 'logout']);
$router->get('/activate', [AuthController::class, 'activateForm']);
$router->post('/activate', [AuthController::class, 'activate']);
$router->get('/account/password', [AuthController::class, 'passwordForm']);
$router->post('/account/password', [AuthController::class, 'passwordSave']);

// Wholesale
$router->get('/wholesale/request', [AuthController::class, 'wholesaleRequestForm']);
$router->post('/wholesale/request', [AuthController::class, 'wholesaleRequest']);

// Affiliate (all registered users)
$router->get('/affiliate', [AffiliateController::class, 'dashboard']);
$router->post('/affiliate/withdraw', [AffiliateController::class, 'requestWithdraw']);

// Eventos (capacitaciones)
$router->get('/eventos/capacitaciones', [DemoTechController::class, 'index']);
$router->get('/eventos/capacitaciones/profesionales', [DemoTechController::class, 'professionalsForm']);
$router->post('/eventos/capacitaciones/profesionales', [DemoTechController::class, 'professionalsSubmit']);
$router->get('/eventos/capacitaciones/clientes', [DemoTechController::class, 'clientsForm']);
$router->post('/eventos/capacitaciones/clientes', [DemoTechController::class, 'clientsSubmit']);
// Mantener rutas viejas por compatibilidad
$router->get('/eventos/demo-tecnica', [DemoTechController::class, 'index']);
$router->get('/promociones', [PromoTarjetasController::class, 'index']);
$router->get('/promociones/(?P<id>\d+)', [PromoTarjetasController::class, 'show']);
$router->get('/eventos/demo-tecnica/profesionales', [DemoTechController::class, 'professionalsForm']);
$router->post('/eventos/demo-tecnica/profesionales', [DemoTechController::class, 'professionalsSubmit']);
$router->get('/eventos/demo-tecnica/clientes', [DemoTechController::class, 'clientsForm']);
$router->post('/eventos/demo-tecnica/clientes', [DemoTechController::class, 'clientsSubmit']);

// API (VFP sync)
$router->post('/api/v1/sync', [ApiSyncController::class, 'sync']);
$router->post('/api/v1/upload', [ApiUploadController::class, 'uploadBase64']);
$router->post('/api/v1/sync-tables', [ApiSyncTablesController::class, 'push']);
$router->post('/api/v1/recalcular-stock', [ApiSyncTablesController::class, 'recalcular']);

// Admin - Nuevo sistema
$router->get('/admin/login', [AdminAuthController::class, 'loginForm']);
$router->post('/admin/login', [AdminAuthController::class, 'login']);
$router->post('/admin/logout', [AdminAuthController::class, 'logout']);
$router->get('/admin', [AdminDashboardController::class, 'index']);
$router->get('/admin/usuarios', [AdminUserController::class, 'index']);
$router->post('/admin/usuarios/save', [AdminUserController::class, 'save']);
$router->post('/admin/usuarios/delete', [AdminUserController::class, 'delete']);

// Admin - Correo Argentino
$router->get('/admin/correo', [AdminCorreoController::class, 'index']);
$router->post('/admin/correo/auth', [AdminCorreoController::class, 'auth']);
$router->post('/admin/correo/agencies', [AdminCorreoController::class, 'agencies']);
$router->get('/admin/correo/saved', [AdminCorreoController::class, 'savedAgencies']);
$router->get('/admin/productos', [AdminProductControllerNew::class, 'index']);
$router->get('/admin/productos/nuevo', [AdminProductControllerNew::class, 'create']);
$router->post('/admin/productos/crear', [AdminProductControllerNew::class, 'store']);
$router->post('/admin/productos/crear-catalogo', [AdminProductControllerNew::class, 'crearCatalogo']);
$router->get('/admin/productos/(?P<id>\d+)', [AdminProductControllerNew::class, 'show']);
$router->post('/admin/productos/save', [AdminProductControllerNew::class, 'save']);
$router->post('/admin/productos/save-description', [AdminProductControllerNew::class, 'saveDescription']);
$router->post('/admin/productos/save-precios', [AdminProductControllerNew::class, 'savePrecios']);
$router->post('/admin/productos/save-pos-offer', [AdminProductControllerNew::class, 'savePosOffer']);
$router->post('/admin/productos/main-image', [AdminProductControllerNew::class, 'uploadMainImage']);
$router->post('/admin/productos/delete', [AdminProductControllerNew::class, 'delete']);
$router->post('/admin/productos/variant/create', [AdminProductControllerNew::class, 'createVariant']);
$router->post('/admin/productos/variant/delete', [AdminProductControllerNew::class, 'deleteVariant']);
$router->post('/admin/productos/variant/update', [AdminProductControllerNew::class, 'updateVariant']);
$router->post('/admin/productos/main-image/clear', [AdminProductControllerNew::class, 'clearMainImage']);
$router->post('/admin/productos/variant-logistics', [AdminProductControllerNew::class, 'saveVariantLogistics']);
$router->post('/admin/productos/variant-images', [AdminProductControllerNew::class, 'uploadVariantImages']);
$router->post('/admin/productos/variant-images/delete', [AdminProductControllerNew::class, 'deleteVariantImage']);
$router->post('/admin/productos/variant/barcode', [AdminProductControllerNew::class, 'saveBarcode']);
$router->post('/admin/productos/describe', [AdminProductControllerNew::class, 'describe']);
$router->post('/admin/productos/describe-commercial', [AdminProductControllerNew::class, 'describeCommercial']);
$router->post('/admin/productos/ai-tags', [AdminProductControllerNew::class, 'aiTags']);
$router->get('/admin/productos/etiquetas/(?P<id>\d+)', [AdminProductControllerNew::class, 'printLabels']);
$router->post('/admin/productos/etiquetas/(?P<id>\d+)', [AdminProductControllerNew::class, 'printLabels']);
$router->post('/admin/productos/etiquetas/epl/(?P<id>\d+)', [AdminProductControllerNew::class, 'etiquetasEpl']);
$router->get('/admin/productos/etiquetas-a4', [AdminProductControllerNew::class, 'etiquetasA4']);
$router->post('/admin/productos/etiquetas-a4/imprimir', [AdminProductControllerNew::class, 'etiquetasA4Imprimir']);

// Admin - Marketing
$router->get('/admin/marketing/videos', [AdminMarketingVideoController::class, 'index']);
$router->get('/admin/marketing/videos/nuevo', [AdminMarketingVideoController::class, 'create']);
$router->get('/admin/marketing/videos/buscar-productos', [AdminMarketingVideoController::class, 'searchProducts']);
$router->get('/admin/marketing/videos/editar/(?P<id>\d+)', [AdminMarketingVideoController::class, 'edit']);
$router->get('/admin/marketing/videos/(?P<id>\d+)', [AdminMarketingVideoController::class, 'edit']);
$router->post('/admin/marketing/videos/guardar', [AdminMarketingVideoController::class, 'save']);
$router->post('/admin/marketing/videos/eliminar', [AdminMarketingVideoController::class, 'delete']);

$router->get('/admin/marketing/articulos', [AdminMarketingArticleController::class, 'index']);
$router->get('/admin/marketing/articulos/nuevo', [AdminMarketingArticleController::class, 'create']);
$router->get('/admin/marketing/articulos/editar/(?P<id>\d+)', [AdminMarketingArticleController::class, 'edit']);
$router->get('/admin/marketing/articulos/(?P<id>\d+)', [AdminMarketingArticleController::class, 'edit']);
$router->post('/admin/marketing/articulos/guardar', [AdminMarketingArticleController::class, 'save']);
$router->post('/admin/marketing/articulos/eliminar', [AdminMarketingArticleController::class, 'delete']);

$router->get('/admin/marketing/faqs', [AdminMarketingFaqController::class, 'index']);
$router->post('/admin/marketing/faqs/guardar', [AdminMarketingFaqController::class, 'save']);
$router->post('/admin/marketing/faqs/eliminar', [AdminMarketingFaqController::class, 'delete']);

$router->get('/admin/marketing/temas', [AdminMarketingTopicController::class, 'index']);
$router->get('/admin/marketing/temas/nuevo', [AdminMarketingTopicController::class, 'create']);
$router->get('/admin/marketing/temas/(?P<id>\d+)', [AdminMarketingTopicController::class, 'edit']);
$router->post('/admin/marketing/temas/guardar', [AdminMarketingTopicController::class, 'save']);
$router->post('/admin/marketing/temas/eliminar', [AdminMarketingTopicController::class, 'delete']);

$router->get('/admin/marketing/necesidades', [AdminMarketingNeedController::class, 'index']);
$router->get('/admin/marketing/necesidades/nuevo', [AdminMarketingNeedController::class, 'create']);
$router->get('/admin/marketing/necesidades/(?P<id>\d+)', [AdminMarketingNeedController::class, 'edit']);
$router->post('/admin/marketing/necesidades/guardar', [AdminMarketingNeedController::class, 'save']);
$router->post('/admin/marketing/necesidades/eliminar', [AdminMarketingNeedController::class, 'delete']);

$router->get('/admin/marketing/home', [AdminMarketingHomeBlockController::class, 'index']);
$router->get('/admin/marketing/home/nuevo', [AdminMarketingHomeBlockController::class, 'create']);
$router->get('/admin/marketing/home/(?P<id>\d+)', [AdminMarketingHomeBlockController::class, 'edit']);
$router->post('/admin/marketing/home/guardar', [AdminMarketingHomeBlockController::class, 'save']);
$router->post('/admin/marketing/home/eliminar', [AdminMarketingHomeBlockController::class, 'delete']);
$router->post('/admin/marketing/home/toggle', [AdminMarketingHomeBlockController::class, 'toggle']);
$router->post('/admin/marketing/home/reordenar', [AdminMarketingHomeBlockController::class, 'reorder']);

$router->get('/admin/marketing/rutinas', [AdminMarketingRoutineController::class, 'index']);
$router->get('/admin/marketing/rutinas/nuevo', [AdminMarketingRoutineController::class, 'create']);
$router->get('/admin/marketing/rutinas/(?P<id>\d+)', [AdminMarketingRoutineController::class, 'edit']);
$router->post('/admin/marketing/rutinas/guardar', [AdminMarketingRoutineController::class, 'save']);
$router->post('/admin/marketing/rutinas/eliminar', [AdminMarketingRoutineController::class, 'delete']);

$router->get('/admin/marketing/recomendadores', [AdminMarketingQuizController::class, 'index']);
$router->get('/admin/marketing/recomendadores/nuevo', [AdminMarketingQuizController::class, 'create']);
$router->get('/admin/marketing/recomendadores/(?P<id>\d+)', [AdminMarketingQuizController::class, 'edit']);
$router->post('/admin/marketing/recomendadores/guardar', [AdminMarketingQuizController::class, 'save']);
$router->post('/admin/marketing/recomendadores/eliminar', [AdminMarketingQuizController::class, 'delete']);
$router->post('/admin/marketing/recomendadores/pregunta/guardar', [AdminMarketingQuizController::class, 'saveQuestion']);
$router->post('/admin/marketing/recomendadores/pregunta/eliminar', [AdminMarketingQuizController::class, 'deleteQuestion']);
$router->post('/admin/marketing/recomendadores/opcion/guardar', [AdminMarketingQuizController::class, 'saveOption']);
$router->post('/admin/marketing/recomendadores/opcion/eliminar', [AdminMarketingQuizController::class, 'deleteOption']);
$router->post('/admin/marketing/recomendadores/regla/guardar', [AdminMarketingQuizController::class, 'saveRule']);
$router->post('/admin/marketing/recomendadores/regla/eliminar', [AdminMarketingQuizController::class, 'deleteRule']);

$router->get('/admin/marketing/campanas', [AdminMarketingCampaignController::class, 'index']);
$router->get('/admin/marketing/campanas/nuevo', [AdminMarketingCampaignController::class, 'create']);
$router->get('/admin/marketing/campanas/(?P<id>\d+)', [AdminMarketingCampaignController::class, 'edit']);
$router->post('/admin/marketing/campanas/guardar', [AdminMarketingCampaignController::class, 'save']);
$router->post('/admin/marketing/campanas/eliminar', [AdminMarketingCampaignController::class, 'delete']);

$router->get('/admin/marketing/campanas/(?P<campaign_id>\d+)/bloques', [AdminMarketingCampaignBlockController::class, 'index']);
$router->get('/admin/marketing/campanas/(?P<campaign_id>\d+)/bloques/nuevo', [AdminMarketingCampaignBlockController::class, 'create']);
$router->get('/admin/marketing/campanas/(?P<campaign_id>\d+)/bloques/(?P<id>\d+)', [AdminMarketingCampaignBlockController::class, 'edit']);
$router->post('/admin/marketing/campanas/(?P<campaign_id>\d+)/bloques/guardar', [AdminMarketingCampaignBlockController::class, 'save']);
$router->post('/admin/marketing/campanas/(?P<campaign_id>\d+)/bloques/eliminar', [AdminMarketingCampaignBlockController::class, 'delete']);
$router->post('/admin/marketing/campanas/(?P<campaign_id>\d+)/bloques/ordenar', [AdminMarketingCampaignBlockController::class, 'reorder']);

$router->get('/admin/marketing/marcas', [AdminMarketingBrandPageController::class, 'index']);
$router->get('/admin/marketing/marcas/nuevo', [AdminMarketingBrandPageController::class, 'create']);
$router->get('/admin/marketing/marcas/(?P<id>\d+)', [AdminMarketingBrandPageController::class, 'edit']);
$router->post('/admin/marketing/marcas/guardar', [AdminMarketingBrandPageController::class, 'save']);
$router->post('/admin/marketing/marcas/eliminar', [AdminMarketingBrandPageController::class, 'delete']);

$router->get('/admin/marketing/marcas/(?P<page_id>\d+)/bloques', [AdminMarketingBrandBlockController::class, 'index']);
$router->get('/admin/marketing/marcas/(?P<page_id>\d+)/bloques/nuevo', [AdminMarketingBrandBlockController::class, 'create']);
$router->get('/admin/marketing/marcas/(?P<page_id>\d+)/bloques/(?P<id>\d+)', [AdminMarketingBrandBlockController::class, 'edit']);
$router->post('/admin/marketing/marcas/(?P<page_id>\d+)/bloques/guardar', [AdminMarketingBrandBlockController::class, 'save']);
$router->post('/admin/marketing/marcas/(?P<page_id>\d+)/bloques/eliminar', [AdminMarketingBrandBlockController::class, 'delete']);
$router->post('/admin/marketing/marcas/(?P<page_id>\d+)/bloques/ordenar', [AdminMarketingBrandBlockController::class, 'reorder']);

$router->get('/admin/marketing/analytics', [AdminMarketingAnalyticsController::class, 'index']);

$router->get('/admin/api/entity-search', [AdminMarketingEntitySearchController::class, 'search']);
$router->get('/admin/productos/importar', [AdminImportController::class, 'form']);
$router->post('/admin/productos/importar/preview', [AdminImportController::class, 'preview']);
$router->post('/admin/productos/importar/confirm', [AdminImportController::class, 'confirm']);
$router->get('/admin/productos/actualizar-precios', [AdminPriceUpdateController::class, 'index']);
$router->post('/admin/productos/actualizar-precios', [AdminPriceUpdateController::class, 'apply']);
$router->get('/admin/promo-tarjetas', [AdminPromoTarjetaController::class, 'index']);
$router->post('/admin/promo-tarjetas/save', [AdminPromoTarjetaController::class, 'save']);
$router->post('/admin/promo-tarjetas/delete', [AdminPromoTarjetaController::class, 'delete']);
$router->post('/admin/promo-tarjetas/delete-image', [AdminPromoTarjetaController::class, 'deleteImage']);
$router->get('/admin/formas-pago', [AdminFormaPagoController::class, 'index']);
$router->post('/admin/formas-pago/save', [AdminFormaPagoController::class, 'save']);
$router->post('/admin/formas-pago/toggle', [AdminFormaPagoController::class, 'toggle']);
$router->post('/admin/formas-pago/delete', [AdminFormaPagoController::class, 'delete']);
$router->get('/admin/departamentos', [AdminDepartamentoController::class, 'index']);
$router->post('/admin/departamentos/save', [AdminDepartamentoController::class, 'save']);
$router->post('/admin/departamentos/delete', [AdminDepartamentoController::class, 'delete']);
$router->get('/admin/depositos', [AdminDepositoController::class, 'index']);
$router->post('/admin/depositos/save', [AdminDepositoController::class, 'save']);
$router->post('/admin/depositos/delete', [AdminDepositoController::class, 'delete']);
$router->get('/admin/clientes', [AdminCustomerController::class, 'index']);
$router->get('/admin/clientes/(?P<id>\d+)', [AdminCustomerController::class, 'detail']);
$router->post('/admin/clientes/nota', [AdminCustomerController::class, 'addNota']);
$router->post('/admin/clientes/ctacte/habilitar', [AdminCustomerController::class, 'habilitarCuentaCorriente']);
$router->post('/admin/clientes/editar', [AdminCustomerController::class, 'editar']);
$router->post('/admin/clientes/eliminar', [AdminCustomerController::class, 'eliminar']);
$router->get('/admin/clientes/buscar-arca', [AdminCustomerController::class, 'buscarArca']);
$router->post('/admin/clientes/crear-desde-arca', [AdminCustomerController::class, 'crearDesdeArca']);
$router->get('/admin/proveedores', [AdminProveedorController::class, 'index']);
$router->post('/admin/proveedores/save', [AdminProveedorController::class, 'save']);
$router->post('/admin/proveedores/delete', [AdminProveedorController::class, 'delete']);
$router->get('/admin/proveedores/ctacte', [AdminProveedorCtaCteController::class, 'index']);
$router->post('/admin/proveedores/ctacte/sincronizar', [AdminProveedorCtaCteController::class, 'sincronizar']);
$router->post('/admin/proveedores/ctacte/ajuste/guardar', [AdminProveedorCtaCteController::class, 'guardarAjuste']);
$router->post('/admin/proveedores/ctacte/aplicar-creditos', [AdminProveedorCtaCteController::class, 'aplicarCreditos']);
$router->post('/admin/proveedores/ctacte/desimputar-anticipo', [AdminProveedorCtaCteController::class, 'desimputarAnticipo']);
$router->get('/admin/proveedores/ctacte/(?P<id>\d+)', [AdminProveedorCtaCteController::class, 'movimientos']);
$router->get('/admin/presupuestos', [AdminPresupuestoController::class, 'index']);
$router->get('/admin/presupuestos/nuevo', [AdminPresupuestoController::class, 'create']);
$router->post('/admin/presupuestos/guardar', [AdminPresupuestoController::class, 'store']);
$router->get('/admin/presupuestos/(?P<id>\d+)', [AdminPresupuestoController::class, 'show']);
$router->post('/admin/presupuestos/estado', [AdminPresupuestoController::class, 'estado']);
$router->post('/admin/presupuestos/delete', [AdminPresupuestoController::class, 'delete']);
$router->get('/admin/presupuestos/buscar-productos', [AdminPresupuestoController::class, 'searchProducts']);
$router->get('/admin/presupuestos/buscar-clientes', [AdminPresupuestoController::class, 'searchClientes']);
$router->get('/admin/remitos', [AdminRemitoController::class, 'index']);
$router->get('/admin/remitos/nuevo', [AdminRemitoController::class, 'create']);
$router->post('/admin/remitos/guardar', [AdminRemitoController::class, 'store']);
$router->get('/admin/remitos/(?P<id>\d+)', [AdminRemitoController::class, 'show']);
$router->post('/admin/remitos/estado', [AdminRemitoController::class, 'estado']);
$router->post('/admin/remitos/delete', [AdminRemitoController::class, 'delete']);
$router->get('/admin/remitos/buscar-productos', [AdminRemitoController::class, 'searchProducts']);
$router->get('/admin/remitos/buscar-clientes', [AdminRemitoController::class, 'searchClientes']);
$router->get('/admin/remitos/buscar-presupuestos', [AdminRemitoController::class, 'searchPresupuestos']);
$router->get('/admin/remitos/buscar-proveedores', [AdminRemitoController::class, 'searchProveedores']);
$router->get('/admin/facturas', [AdminFacturaController::class, 'pos']);
$router->get('/voucher/(?P<code>[A-Z0-9-]+)', [AdminVoucherController::class, 'publicView']);
$router->post('/voucher/(?P<code>[A-Z0-9-]+)/pdf', [AdminVoucherController::class, 'downloadPdf']);
$router->get('/admin/vouchers', [AdminVoucherController::class, 'index']);
$router->post('/admin/vouchers/generar', [AdminVoucherController::class, 'generate']);
$router->post('/admin/vouchers/anular', [AdminVoucherController::class, 'cancel']);
$router->post('/admin/vouchers/diseno', [AdminVoucherController::class, 'saveDesign']);
$router->get('/admin/facturas/comprobantes', [AdminFacturaController::class, 'index']);
$router->get('/admin/facturas/diagnostico-stock', [AdminFacturaController::class, 'diagnosticoStock']);
$router->get('/admin/facturas/nueva', [AdminFacturaController::class, 'pos']);
$router->post('/admin/facturas/guardar', [AdminFacturaController::class, 'store']);
$router->get('/admin/facturas/cuenta-corriente-habilitada', [AdminFacturaController::class, 'cuentaCorrienteHabilitada']);
$router->get('/admin/facturas/pagos', [AdminFacturaController::class, 'pagos']);
$router->get('/admin/facturas/pagos/editar/(?P<id>\d+)', [AdminFacturaController::class, 'editarPagos']);
$router->post('/admin/facturas/pagos/actualizar', [AdminFacturaController::class, 'actualizarPagos']);
$router->post('/admin/facturas/pagos/aprobar', [AdminFacturaController::class, 'aprobarSolicitudPagos']);
$router->post('/admin/facturas/pagos/rechazar', [AdminFacturaController::class, 'rechazarSolicitudPagos']);
$router->get('/admin/facturas/ediciones-pendientes', [AdminFacturaController::class, 'edicionesPendientes']);
$router->post('/admin/facturas/ediciones/rechazar', [AdminFacturaController::class, 'rechazarEdicionFactura']);
$router->get('/admin/facturas/editar/(?P<id>\d+)', [AdminFacturaController::class, 'editar']);
$router->post('/admin/facturas/actualizar', [AdminFacturaController::class, 'actualizar']);
$router->get('/admin/facturas/(?P<id>\d+)', [AdminFacturaController::class, 'show']);
$router->post('/admin/facturas/estado', [AdminFacturaController::class, 'estado']);
$router->post('/admin/facturas/delete', [AdminFacturaController::class, 'delete']);
$router->get('/admin/facturas/buscar-productos', [AdminFacturaController::class, 'searchProducts']);
$router->get('/admin/facturas/buscar-clientes', [AdminFacturaController::class, 'searchClientes']);
$router->post('/admin/facturas/clientes/crear', [AdminFacturaController::class, 'crearCliente']);
$router->get('/admin/facturas/buscar-remitos', [AdminFacturaController::class, 'searchRemitos']);
$router->get('/admin/facturas/buscar-presupuestos', [AdminFacturaController::class, 'searchPresupuestos']);
$router->get('/admin/facturas/buscar-pedidos', [AdminFacturaController::class, 'searchPedidos']);
$router->get('/admin/facturas/buscar-comprobantes', [AdminFacturaController::class, 'searchComprobantes']);
$router->get('/admin/facturas/imprimir/(?P<id>\d+)', [AdminFacturaController::class, 'print']);
$router->get('/admin/facturas/pdf/(?P<id>\d+)', [AdminFacturaController::class, 'pdf']);
$router->get('/admin/facturas/puntos/(?P<id>\d+)', [AdminFacturaController::class, 'puntos']);
$router->post('/admin/facturas/(?P<id>\d+)/enviar-email', [AdminFacturaController::class, 'sendEmail']);
$router->get('/admin/envios', [AdminEnvioController::class, 'index']);
$router->post('/admin/envios/entregar', [AdminEnvioController::class, 'entregar']);
$router->post('/admin/envios/cobrar', [AdminEnvioController::class, 'cobrar']);
$router->post('/admin/envios/cancelar', [AdminEnvioController::class, 'cancelar']);
$router->post('/admin/envios/numero', [AdminEnvioController::class, 'guardarNumero']);
$router->get('/admin/recibos', [AdminReciboController::class, 'create']);
$router->get('/admin/recibos/comprobantes', [AdminReciboController::class, 'index']);
$router->get('/admin/recibos/nuevo', [AdminReciboController::class, 'create']);
$router->post('/admin/recibos/guardar', [AdminReciboController::class, 'store']);
$router->post('/admin/recibos/actualizar', [AdminReciboController::class, 'update']);
$router->get('/admin/recibos/(?P<id>\d+)', [AdminReciboController::class, 'show']);
$router->post('/admin/recibos/estado', [AdminReciboController::class, 'estado']);
$router->post('/admin/recibos/delete', [AdminReciboController::class, 'delete']);
$router->get('/admin/recibos/buscar-clientes', [AdminReciboController::class, 'searchClientes']);
$router->get('/admin/recibos/buscar-facturas', [AdminReciboController::class, 'searchFacturas']);
$router->get('/admin/recibos/imprimir/(?P<id>\d+)', [AdminReciboController::class, 'print']);
$router->get('/admin/ctacte', [AdminCtaCteController::class, 'index']);
$router->post('/admin/ctacte/erp/pagar', [AdminCtaCteController::class, 'pagarErp']);
$router->get('/admin/ctacte/erp/(?P<id>\d+)/pago-sin-imputar', [AdminCtaCteController::class, 'pagoErpSinImputarForm']);
$router->post('/admin/ctacte/erp/pago-sin-imputar', [AdminCtaCteController::class, 'pagoErpSinImputar']);
$router->get('/admin/ctacte/erp/(?P<id>\d+)', [AdminCtaCteController::class, 'showErp']);
$router->get('/admin/ctacte/(?P<id>\d+)', [AdminCtaCteController::class, 'show']);
$router->get('/admin/ctacte/ajuste/(?P<id>\d+)', [AdminCtaCteController::class, 'ajuste']);
$router->post('/admin/ctacte/ajuste/guardar', [AdminCtaCteController::class, 'storeAjuste']);
$router->get('/admin/ctacte/buscar-clientes', [AdminCtaCteController::class, 'searchClientes']);
$router->get('/admin/puntos', [AdminPuntosController::class, 'index']);
$router->get('/admin/puntos/saldo', [AdminPuntosController::class, 'saldo']);
$router->get('/admin/puntos/(?P<id>\d+)', [AdminPuntosController::class, 'show']);
$router->post('/admin/puntos/ajustar', [AdminPuntosController::class, 'ajustar']);
$router->post('/admin/puntos/config', [AdminPuntosController::class, 'saveConfig']);
$router->post('/admin/puntos/marcas', [AdminPuntosController::class, 'saveMarca']);
$router->post('/admin/puntos/productos', [AdminPuntosController::class, 'saveProducto']);
$router->get('/admin/sesion/iniciar', [AdminSesionController::class, 'iniciar']);
$router->post('/admin/sesion/guardar', [AdminSesionController::class, 'guardar']);
$router->post('/admin/sesion/cerrar', [AdminSesionController::class, 'cerrar']);
$router->get('/admin/badges', [AdminBadgeController::class, 'badges']);
$router->get('/admin/stock', [AdminStockController::class, 'index']);
$router->get('/admin/stock/reposicion', [AdminStockController::class, 'reposicion']);
$router->get('/admin/stock/exportar-excel', [AdminStockController::class, 'exportarExcel']);
$router->get('/admin/stock/imprimir', [AdminStockController::class, 'imprimir']);
$router->post('/admin/stock/recalcular', [AdminStockController::class, 'recalcular']);
$router->get('/admin/stock/(?P<id>\d+)', [AdminStockController::class, 'show']);
$router->get('/admin/stock/ajuste', [AdminStockController::class, 'ajuste']);
$router->get('/admin/stock/ajuste/(?P<id>\d+)', [AdminStockController::class, 'ajuste']);
$router->post('/admin/stock/ajuste/guardar', [AdminStockController::class, 'storeAjuste']);
$router->post('/admin/stock/ajuste/aprobar', [AdminStockController::class, 'aprobarSolicitudAjuste']);
$router->post('/admin/stock/ajuste/aprobar-varias', [AdminStockController::class, 'aprobarSolicitudesAjuste']);
$router->post('/admin/stock/ajuste/rechazar', [AdminStockController::class, 'rechazarSolicitudAjuste']);
$router->get('/admin/stock/ajuste/buscar-productos', [AdminStockController::class, 'searchAjusteProductos']);
$router->get('/admin/stock/ajuste/variantes', [AdminStockController::class, 'ajusteVariantes']);
$router->get('/admin/stock/ajuste/stock-deposito', [AdminStockController::class, 'stockEnDeposito']);
$router->get('/admin/stock/ajuste/imprimir', [AdminStockController::class, 'imprimirAjuste']);
$router->post('/admin/stock/ajuste/anular', [AdminStockController::class, 'anularAjuste']);
$router->post('/admin/stock/discont', [AdminStockController::class, 'toggleDiscont']);
$router->post('/admin/stock/eliminar-discontinuadas', [AdminStockController::class, 'eliminarDiscontinuadas']);

// Admin - Notas de pedido
$router->get('/admin/nota-pedido', [AdminNotaPedidoController::class, 'index']);
$router->get('/admin/nota-pedido/nueva', [AdminNotaPedidoController::class, 'create']);
$router->post('/admin/nota-pedido/guardar', [AdminNotaPedidoController::class, 'store']);
$router->get('/admin/nota-pedido/(?P<id>\d+)', [AdminNotaPedidoController::class, 'show']);
$router->get('/admin/nota-pedido/buscar-proveedores', [AdminNotaPedidoController::class, 'searchProveedores']);

// Admin - Configuración de impresión
$router->get('/admin/impresion/config', [AdminPrintConfigController::class, 'index']);
$router->get('/admin/impresion/impresoras', [AdminPrintConfigController::class, 'impresoras']);
$router->post('/admin/impresion/impresora/guardar', [AdminPrintConfigController::class, 'impresoraSave']);
$router->post('/admin/impresion/impresora/toggle', [AdminPrintConfigController::class, 'impresoraToggle']);
$router->post('/admin/impresion/impresora/eliminar', [AdminPrintConfigController::class, 'impresoraDelete']);
$router->post('/admin/impresion/impresora/etiquetas', [AdminPrintConfigController::class, 'impresoraEtiquetasSet']);
$router->get('/admin/impresion/spooler', [AdminPrintConfigController::class, 'spooler']);
$router->get('/admin/impresion/cola', [AdminPrintConfigController::class, 'colaData']);
$router->post('/admin/impresion/cola/ack', [AdminPrintConfigController::class, 'colaAck']);
$router->get('/api/print/jobs', [AdminPrintConfigController::class, 'apiJobs']);
$router->post('/api/print/ack', [AdminPrintConfigController::class, 'apiAck']);
$router->get('/admin/ordenes-compra', [AdminOrdenCompraController::class, 'index']);
$router->get('/admin/ordenes-compra/nueva', [AdminOrdenCompraController::class, 'create']);
$router->post('/admin/ordenes-compra/guardar', [AdminOrdenCompraController::class, 'store']);
$router->get('/admin/ordenes-compra/(?P<id>\d+)', [AdminOrdenCompraController::class, 'show']);
$router->post('/admin/ordenes-compra/estado', [AdminOrdenCompraController::class, 'estado']);
$router->post('/admin/ordenes-compra/delete', [AdminOrdenCompraController::class, 'delete']);
$router->get('/admin/ordenes-compra/buscar-productos', [AdminOrdenCompraController::class, 'searchProducts']);
$router->get('/admin/ordenes-compra/buscar-proveedores', [AdminOrdenCompraController::class, 'searchProveedores']);
$router->post('/admin/ordenes-compra/guardar-recepcion', [AdminOrdenCompraController::class, 'guardarRecepcion']);
$router->get('/admin/ordenes-compra/fletes', [AdminOrdenCompraController::class, 'fletes']);
$router->get('/admin/ordenes-compra/descargar-comprobante/(?P<id>\d+)', [AdminOrdenCompraController::class, 'descargarComprobante']);
$router->get('/admin/caja', [AdminCajaController::class, 'index']);
$router->get('/admin/caja/diagnostico', [AdminCajaController::class, 'diagnostico']);
$router->get('/admin/caja/abrir', [AdminCajaController::class, 'abrirForm']);
$router->post('/admin/caja/abrir/guardar', [AdminCajaController::class, 'abrirStore']);
$router->get('/admin/caja/movimientos', [AdminCajaController::class, 'movimientos']);
$router->post('/admin/caja/movimientos/guardar', [AdminCajaController::class, 'storeMovimiento']);
$router->get('/admin/caja/arqueo', [AdminCajaController::class, 'arqueoForm']);
$router->post('/admin/caja/arqueo/guardar', [AdminCajaController::class, 'storeArqueo']);
$router->get('/admin/caja/cierre', [AdminCajaController::class, 'cierreForm']);
$router->post('/admin/caja/cierre/guardar', [AdminCajaController::class, 'cierreStore']);
$router->get('/admin/caja/cierre/imprimir', [AdminCajaController::class, 'cierrePrint']);
$router->get('/admin/caja/general', [AdminCajaController::class, 'general']);
$router->post('/admin/caja/general/guardar', [AdminCajaController::class, 'storeGeneralMovimiento']);
$router->post('/admin/caja/general/transferir', [AdminCajaController::class, 'storeTransferencia']);
$router->post('/admin/caja/general/controlar', [AdminCajaController::class, 'controlarMovimiento']);
$router->post('/admin/caja/general/editar', [AdminCajaController::class, 'editarMovimientoGeneral']);
$router->post('/admin/caja/cierre/controlar', [AdminCajaController::class, 'controlarCierre']);
$router->get('/admin/caja/apertura/ajuste', [AdminCajaController::class, 'solicitarAjusteForm']);
$router->post('/admin/caja/apertura/ajuste/guardar', [AdminCajaController::class, 'solicitarAjusteStore']);
$router->post('/admin/caja/apertura/turno/guardar', [AdminCajaController::class, 'solicitarAjusteTurnoAperturaStore']);
$router->get('/admin/caja/cierre/(?P<id>\d+)/ajuste', [AdminCajaController::class, 'solicitarAjusteCierreForm']);
$router->post('/admin/caja/cierre/ajuste/guardar', [AdminCajaController::class, 'solicitarAjusteCierreStore']);
$router->get('/admin/caja/ajustes', [AdminCajaController::class, 'ajustes']);
$router->post('/admin/caja/ajuste/resolver', [AdminCajaController::class, 'resolverAjusteStore']);
$router->get('/admin/arca', [AdminArcaController::class, 'index']);
$router->get('/admin/arca/config', [AdminArcaController::class, 'config']);
$router->post('/admin/arca/config/guardar', [AdminArcaController::class, 'configSave']);
$router->get('/admin/arca/diagnostico', [AdminArcaController::class, 'diagnostico']);
$router->get('/admin/arca/diagnostico-wsfe', [AdminArcaController::class, 'diagnosticoWsfe']);
$router->post('/admin/arca/test', [AdminArcaController::class, 'testConnection']);
$router->post('/admin/arca/reenviar', [AdminArcaController::class, 'reenviar']);
$router->post('/admin/ubicacion/guardar', [AdminUbicacionController::class, 'guardar']);
$router->get('/admin/ubicaciones', [AdminUbicacionController::class, 'index']);
$router->get('/admin/ubicaciones/data', [AdminUbicacionController::class, 'data']);
$router->post('/admin/ubicaciones/token/crear', [AdminUbicacionController::class, 'crearToken']);
$router->post('/admin/ubicaciones/token/revocar', [AdminUbicacionController::class, 'revocarToken']);
$router->get('/api/ubicacion', [AdminUbicacionController::class, 'apiGuardar']);
$router->post('/api/ubicacion', [AdminUbicacionController::class, 'apiGuardar']);
$router->post('/admin/arca/generar-csr', [AdminArcaController::class, 'generarCsr']);
$router->post('/admin/arca/cargar-certificado', [AdminArcaController::class, 'cargarCertificado']);
$router->get('/admin/arca/certificado', [AdminArcaController::class, 'descargarCertificado']);
$router->get('/admin/arca/clave', [AdminArcaController::class, 'descargarClave']);
$router->get('/admin/reportes', [AdminReporteController::class, 'index']);
$router->get('/admin/reportes/data', [AdminReporteController::class, 'data']);

// Admin - Cheques
$router->get('/admin/cheques', [AdminChequeController::class, 'index']);
$router->get('/admin/cheques/emitir', [AdminChequeController::class, 'emitirForm']);
$router->post('/admin/cheques/emitir/guardar', [AdminChequeController::class, 'emitirStore']);
$router->get('/admin/cheques/buscar-proveedores', [AdminChequeController::class, 'searchProveedores']);
$router->get('/admin/cheques/(?P<id>\d+)/editar', [AdminChequeController::class, 'editForm']);
$router->post('/admin/cheques/guardar', [AdminChequeController::class, 'update']);
$router->get('/admin/cheques/(?P<id>\d+)', [AdminChequeController::class, 'show']);
$router->post('/admin/cheques/estado', [AdminChequeController::class, 'estado']);
$router->post('/admin/cheques/eliminar', [AdminChequeController::class, 'eliminar']);

// Admin - Sucursales
$router->get('/admin/sucursales', [AdminSucursalController::class, 'index']);
$router->post('/admin/sucursales/save', [AdminSucursalController::class, 'save']);

// Admin - Empresa
$router->get('/admin/empresa', [AdminEmpresaController::class, 'edit']);
$router->post('/admin/empresa/guardar', [AdminEmpresaController::class, 'save']);
$router->post('/admin/empresa/logo/eliminar', [AdminEmpresaController::class, 'removeLogo']);

// Admin - Email (IMAP)
$router->get('/email/desuscribir', [AdminEmailController::class, 'desuscribir']);
$router->post('/email/desuscribir', [AdminEmailController::class, 'desuscribir']);
$router->get('/admin/email', [AdminEmailController::class, 'inbox']);
$router->get('/admin/email/redactar', [AdminEmailController::class, 'redactar']);
$router->post('/admin/email/enviar', [AdminEmailController::class, 'enviarMensaje']);
$router->get('/admin/email/publicidad', [AdminEmailController::class, 'publicidad']);
$router->post('/admin/email/publicidad/enviar', [AdminEmailController::class, 'enviarPublicidad']);
$router->get('/admin/email/nuevos', [AdminEmailController::class, 'nuevos']);
$router->get('/admin/email/(?P<uid>\d+)/adjunto', [AdminEmailController::class, 'adjunto']);
$router->get('/admin/email/(?P<uid>\d+)', [AdminEmailController::class, 'view']);
$router->post('/admin/email/responder', [AdminEmailController::class, 'responder']);
$router->post('/admin/email/carpeta', [AdminEmailController::class, 'crearCarpeta']);
$router->post('/admin/email/mover', [AdminEmailController::class, 'mover']);
$router->post('/admin/email/mover-grupo', [AdminEmailController::class, 'moverGrupo']);
$router->post('/admin/email/eliminar', [AdminEmailController::class, 'eliminar']);
$router->post('/admin/email/quitar', [AdminEmailController::class, 'quitar']);

 // Admin - Mensajes de redes
$router->get('/admin/mensajes', [AdminSocialInboxController::class, 'index']);
$router->post('/admin/mensajes/tomar', [AdminSocialInboxController::class, 'take']);
$router->post('/admin/mensajes/liberar', [AdminSocialInboxController::class, 'release']);
$router->post('/admin/mensajes/cerrar', [AdminSocialInboxController::class, 'close']);
$router->post('/admin/mensajes/reabrir', [AdminSocialInboxController::class, 'reopen']);
$router->post('/admin/mensajes/nota', [AdminSocialInboxController::class, 'note']);
$router->post('/admin/mensajes/responder', [AdminSocialInboxController::class, 'responder']);
 // Admin - Gastos varios
$router->get('/admin/gastos', [AdminGastoController::class, 'index']);
$router->post('/admin/gastos/guardar', [AdminGastoController::class, 'store']);
$router->post('/admin/gastos/actualizar', [AdminGastoController::class, 'update']);
$router->post('/admin/gastos/eliminar', [AdminGastoController::class, 'eliminar']);
$router->get('/admin/caja/depositar', [AdminGastoController::class, 'depositarForm']);
$router->post('/admin/caja/depositar', [AdminGastoController::class, 'depositarStore']);
$router->get('/admin/bancos', [AdminBancoController::class, 'index']);
$router->post('/admin/bancos/save', [AdminBancoController::class, 'save']);
$router->post('/admin/bancos/delete', [AdminBancoController::class, 'delete']);
$router->get('/admin/banco-cuentas', [AdminBancoCuentaController::class, 'index']);
$router->post('/admin/banco-cuentas/save', [AdminBancoCuentaController::class, 'save']);
$router->post('/admin/banco-cuentas/delete', [AdminBancoCuentaController::class, 'delete']);
$router->post('/admin/banco-cuentas/cobro/save', [AdminBancoCuentaController::class, 'saveCobro']);
$router->post('/admin/banco-cuentas/cobro/delete-tarjeta', [AdminBancoCuentaController::class, 'deleteCobroTarjeta']);
$router->get('/admin/movimientos-bancarios', [AdminBancoMovimientoController::class, 'index']);

// Admin - Cuentas contables
$router->get('/admin/cuentas-contables', [AdminCuentaContableController::class, 'index']);
$router->post('/admin/cuentas-contables/guardar-cuenta', [AdminCuentaContableController::class, 'saveCuenta']);
$router->post('/admin/cuentas-contables/guardar-subcuenta', [AdminCuentaContableController::class, 'saveSubcuenta']);
$router->post('/admin/cuentas-contables/eliminar-cuenta', [AdminCuentaContableController::class, 'deleteCuenta']);
$router->post('/admin/cuentas-contables/eliminar-subcuenta', [AdminCuentaContableController::class, 'deleteSubcuenta']);

// Admin - Catálogo WhatsApp Business
$router->get('/admin/whatsApp-catalog', [AdminWhatsAppCatalogController::class, 'index']);
$router->get('/admin/whatsApp-catalog/generate', [AdminWhatsAppCatalogController::class, 'generate']);
$router->get('/admin/whatsApp-catalog/download', [AdminWhatsAppCatalogController::class, 'download']);

// Admin - Órdenes de pago a proveedores
$router->get('/admin/ordenes-pago', [AdminOrdenPagoController::class, 'index']);
$router->get('/admin/ordenes-pago/nueva', [AdminOrdenPagoController::class, 'create']);
$router->get('/admin/ordenes-pago/(?P<id>\d+)/editar', [AdminOrdenPagoController::class, 'edit']);
$router->post('/admin/ordenes-pago/guardar', [AdminOrdenPagoController::class, 'store']);
$router->post('/admin/ordenes-pago/editar/guardar', [AdminOrdenPagoController::class, 'update']);
$router->get('/admin/ordenes-pago/(?P<id>\d+)', [AdminOrdenPagoController::class, 'show']);
$router->post('/admin/ordenes-pago/estado', [AdminOrdenPagoController::class, 'estado']);
$router->post('/admin/ordenes-pago/delete', [AdminOrdenPagoController::class, 'delete']);
$router->get('/admin/ordenes-pago/buscar-proveedores', [AdminOrdenPagoController::class, 'searchProveedores']);
$router->get('/admin/ordenes-pago/deuda-proveedor', [AdminOrdenPagoController::class, 'deudaProveedor']);

// Admin - Empleados / Sueldos
$router->get('/admin/empleados', [AdminEmpleadoController::class, 'index']);
$router->get('/admin/empleados/vacaciones/resumen', [AdminVacacionesController::class, 'resumen']);
$router->get('/admin/empleados/vacaciones', [AdminVacacionesController::class, 'index']);
$router->post('/admin/empleados/vacaciones/guardar', [AdminVacacionesController::class, 'save']);
$router->post('/admin/empleados/vacaciones/derecho', [AdminVacacionesController::class, 'derechoGuardar']);
$router->post('/admin/empleados/vacaciones/cupo', [AdminVacacionesController::class, 'cupoGuardar']);
$router->post('/admin/empleados/vacaciones/feriado/guardar', [AdminVacacionesController::class, 'feriadoGuardar']);
$router->post('/admin/empleados/vacaciones/feriado/eliminar', [AdminVacacionesController::class, 'feriadoEliminar']);
$router->post('/admin/empleados/vacaciones/estado', [AdminVacacionesController::class, 'estado']);
$router->post('/admin/empleados/vacaciones/notificar', [AdminVacacionesController::class, 'notificar']);
$router->get('/admin/empleados/vacaciones/nota/(?P<id>\d+)', [AdminVacacionesController::class, 'notaPdf']);
$router->post('/admin/tareas/guardar', [AdminEmpleadoTareaController::class, 'store']);
$router->post('/admin/tareas/completar', [AdminEmpleadoTareaController::class, 'complete']);
$router->get('/admin/empleados/nuevo', [AdminEmpleadoController::class, 'edit']);
$router->get('/admin/empleados/(?P<id>\d+)', [AdminEmpleadoController::class, 'edit']);
$router->get('/admin/empleados/comisiones', [AdminEmpleadoController::class, 'comisionesInforme']);
$router->post('/admin/empleados/guardar', [AdminEmpleadoController::class, 'save']);
$router->post('/admin/empleados/notas/guardar', [AdminEmpleadoController::class, 'notaStore']);
$router->post('/admin/empleados/notas/eliminar', [AdminEmpleadoController::class, 'notaDelete']);
$router->post('/admin/empleados/comisiones/guardar', [AdminEmpleadoController::class, 'saveComision']);
$router->post('/admin/empleados/comisiones/eliminar', [AdminEmpleadoController::class, 'deleteComision']);
$router->post('/admin/empleados/comisiones/compartir', [AdminEmpleadoController::class, 'compartirComisiones']);
$router->get('/admin/empleados/horas', [AdminEmpleadoController::class, 'horas']);
$router->post('/admin/empleados/horas/guardar', [AdminEmpleadoController::class, 'horasStore']);
$router->post('/admin/empleados/horas/actualizar', [AdminEmpleadoController::class, 'horasUpdate']);
$router->post('/admin/empleados/horas/confirmar-turnos', [AdminEmpleadoController::class, 'horasGuardarConfirmacionTurnos']);
$router->post('/admin/empleados/horas/eliminar', [AdminEmpleadoController::class, 'horasDelete']);
$router->get('/admin/empleados/liquidar', [AdminEmpleadoController::class, 'liquidar']);
$router->post('/admin/empleados/liquidar/guardar', [AdminEmpleadoController::class, 'liquidarStore']);
$router->get('/admin/empleados/liquidaciones', [AdminEmpleadoController::class, 'liquidaciones']);
$router->get('/admin/empleados/liquidaciones/(?P<id>\d+)/imprimir', [AdminEmpleadoController::class, 'imprimirLiquidacion']);
$router->post('/admin/empleados/liquidaciones/pagar', [AdminEmpleadoController::class, 'liquidacionPagada']);
$router->post('/admin/empleados/liquidaciones/anular', [AdminEmpleadoController::class, 'liquidacionAnular']);
$router->post('/admin/empleados/liquidaciones/eliminar', [AdminEmpleadoController::class, 'liquidacionEliminar']);
$router->get('/admin/orders', [AdminWebOrderController::class, 'index']);
$router->get('/admin/prepare', [AdminWebOrderController::class, 'prepare']);
$router->post('/admin/order/status', [AdminWebOrderController::class, 'status']);
$router->post('/admin/orders/archive-abandoned', [AdminWebOrderController::class, 'archiveAbandoned']);
$router->post('/admin/orders/recover-abandoned', [AdminWebOrderController::class, 'recoverAbandoned']);
$router->get('/admin/users', [AdminWebUserController::class, 'index']);
$router->post('/admin/users/save', [AdminWebUserController::class, 'save']);
$router->post('/admin/users/role', [AdminWebUserController::class, 'roleSave']);
$router->post('/admin/users/password', [AdminWebUserController::class, 'passwordReset']);
$router->post('/admin/users/block', [AdminWebUserController::class, 'toggleBlock']);
$router->post('/admin/users/delete', [AdminWebUserController::class, 'delete']);
$router->get('/admin/wholesale', [AdminWholesaleController::class, 'index']);
$router->post('/admin/wholesale/approve', [AdminWholesaleController::class, 'approve']);
$router->post('/admin/wholesale/reject', [AdminWholesaleController::class, 'reject']);
$router->post('/admin/affiliate/release', [AdminAffiliateController::class, 'release']);
$router->get('/admin/withdrawals', [AdminWithdrawalController::class, 'index']);
$router->post('/admin/withdrawals/approve', [AdminWithdrawalController::class, 'approve']);
$router->post('/admin/withdrawals/paid', [AdminWithdrawalController::class, 'paid']);
$router->post('/admin/withdrawals/reject', [AdminWithdrawalController::class, 'reject']);

// Admin - Capacitaciones
$router->get('/admin/capacitaciones', [AdminCapacitacionController::class, 'index']);
$router->post('/admin/capacitaciones/status', [AdminCapacitacionController::class, 'status']);
$router->get('/admin/capacitaciones/horarios', [AdminCapacitacionController::class, 'horarios']);
$router->post('/admin/capacitaciones/horarios/save', [AdminCapacitacionController::class, 'horariosSave']);

// Admin - Portada
$router->get('/admin/portada', [AdminPortadaController::class, 'index']);
$router->post('/admin/portada/guardar', [AdminPortadaController::class, 'save']);
$router->post('/admin/portada/confianza/guardar', [AdminPortadaController::class, 'saveTrustMedia']);
$router->post('/admin/portada/manual/agregar', [AdminPortadaController::class, 'addManual']);
$router->post('/admin/portada/manual/agregar-varios', [AdminPortadaController::class, 'addManyManual']);
$router->post('/admin/portada/manual/quitar', [AdminPortadaController::class, 'removeManual']);
$router->post('/admin/portada/manual/vaciar', [AdminPortadaController::class, 'clearManual']);
$router->post('/admin/portada/manual/orden', [AdminPortadaController::class, 'reorderManual']);
$router->get('/admin/portada/buscar', [AdminPortadaController::class, 'searchJson']);
$router->get('/admin/promos', [AdminPromoWebController::class, 'index']);
$router->post('/admin/promos/agregar', [AdminPromoWebController::class, 'add']);
$router->post('/admin/promos/quitar', [AdminPromoWebController::class, 'remove']);
$router->post('/admin/promos/activo', [AdminPromoWebController::class, 'toggle']);
$router->post('/admin/promos/orden', [AdminPromoWebController::class, 'reorder']);
$router->post('/admin/promos/banner/guardar', [AdminPromoWebController::class, 'saveBanner']);
$router->post('/admin/promos/banner/quitar', [AdminPromoWebController::class, 'removeBanner']);
$router->post('/admin/promos/banner/activo', [AdminPromoWebController::class, 'toggleBanner']);
$router->post('/admin/promos/banner/orden', [AdminPromoWebController::class, 'reorderBanners']);

// Admin - Facturas de compra
$router->get('/admin/compras', [AdminCompraController::class, 'index']);
$router->get('/admin/compras/importar', [AdminCompraController::class, 'importar']);
$router->post('/admin/compras/importar', [AdminCompraController::class, 'importar']);
$router->post('/admin/compras/importar/confirmar', [AdminCompraController::class, 'importConfirm']);
$router->get('/admin/compras/nueva', [AdminCompraController::class, 'create']);
$router->post('/admin/compras/qr', [AdminCompraController::class, 'qr']);
$router->get('/admin/compras/productos', [AdminCompraController::class, 'searchProducts']);
$router->get('/admin/compras/buscar-proveedores', [AdminCompraController::class, 'searchProveedores']);
$router->get('/admin/compras/buscar-transportes', [AdminCompraController::class, 'searchTransportes']);
$router->post('/admin/compras/guardar', [AdminCompraController::class, 'store']);
$router->post('/admin/compras/cuenta', [AdminCompraController::class, 'setCuenta']);
$router->post('/admin/compras/delete', [AdminCompraController::class, 'delete']);
$router->get('/admin/compras/(?P<id>\d+)/editar', [AdminCompraController::class, 'edit']);
$router->get('/admin/compras/(?P<id>\d+)', [AdminCompraController::class, 'show']);

try {
    $path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
    // If the user hits /index.php directly, treat it as the home.
    if ($path === '/index.php') {
        $path = '/';
    }
    $router->dispatch($_SERVER['REQUEST_METHOD'] ?? 'GET', $path);
} catch (Throwable $e) {
    Response::error($e);
}
