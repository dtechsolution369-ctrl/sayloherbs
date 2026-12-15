<?php
declare(strict_types=1);

/**
 * Saylo Herbs India — API Front Controller
 * Preserves existing ?action=... contract with modular Controllers, Services & Auth.
 */

use App\Controllers\AdminController;
use App\Controllers\BackupController;
use App\Controllers\PublicController;
use App\Helpers\Logger;
use App\Helpers\Response;
use App\Middleware\Auth;
use App\Services\SettingsService;

$config = require dirname(__DIR__) . '/config/app.php';
require_once dirname(__DIR__) . '/config/database.php';

Response::applySecurityHeaders(true);
Response::applyCors($config['allowed_origins']);

$body = Response::jsonBody();
$action = (string) ($_GET['action'] ?? $_POST['action'] ?? ($body['action'] ?? ''));
$action = trim($action);

if ($action === '') {
    Response::err('Missing action parameter.', 400);
}

try {
    $db = saylo_db();
    $auth = new Auth($config);
    $settings = new SettingsService($db, $config);
    $publicCtrl = new PublicController($db, $settings, $config);
    $adminCtrl = new AdminController($db, $auth, $settings, $config);
    $backupCtrl = new BackupController($db, $auth, $settings, $config);

    switch ($action) {
        // ── Public endpoints ──
        case 'public_data':
            $publicCtrl->publicData();
        case 'get_products_file':
            $publicCtrl->getProductsFile();
        case 'save_order':
            $publicCtrl->saveOrder($body);
        case 'save_enquiry':
            $publicCtrl->saveEnquiry($body);

        // ── Admin auth ──
        case 'admin_login':
            $adminCtrl->login($body);
        case 'admin_logout':
            $adminCtrl->logout($body);
        case 'admin_check':
            $adminCtrl->checkAuth();

        // ── Admin upload ──
        case 'upload_image':
            $adminCtrl->uploadImage($body);

        // ── Admin products ──
        case 'get_products':
            $adminCtrl->getProducts();
        case 'save_product':
            $adminCtrl->saveProduct($body);
        case 'delete_product':
            $adminCtrl->deleteProduct($body);
        case 'save_products_file':
            $adminCtrl->saveProductsFile($body);

        // ── Admin hero, logo & settings ──
        case 'save_hero_banners':
            $adminCtrl->saveHeroBanners($body);
        case 'save_logo':
            $adminCtrl->saveLogo($body);
        case 'get_settings':
            $adminCtrl->getSettings();
        case 'save_settings':
            $adminCtrl->saveSettings($body);
        case 'save_announcement':
            $adminCtrl->saveAnnouncement($body);

        // ── Admin orders ──
        case 'get_orders':
            $adminCtrl->getOrders();
        case 'delete_order':
            $adminCtrl->deleteOrder($body);
        case 'clear_orders':
            $adminCtrl->clearOrders($body);

        // ── Admin enquiries ──
        case 'get_enquiries':
            $adminCtrl->getEnquiries();
        case 'update_enquiry_status':
            $adminCtrl->updateEnquiryStatus($body);
        case 'clear_enquiries':
            $adminCtrl->clearEnquiries($body);

        // ── Admin reviews ──
        case 'get_reviews':
            $adminCtrl->getReviews();
        case 'save_review':
            $adminCtrl->saveReview($body);
        case 'delete_review':
            $adminCtrl->deleteReview($body);

        // ── Admin testimonials ──
        case 'get_testimonials':
            $adminCtrl->getTestimonials();
        case 'save_testimonial':
            $adminCtrl->saveTestimonial($body);
        case 'delete_testimonial':
            $adminCtrl->deleteTestimonial($body);

        // ── Admin dashboard ──
        case 'dashboard_stats':
            $adminCtrl->dashboardStats();

        // ── Admin backup & restore ──
        case 'backup_create':
            $backupCtrl->create($body);
        case 'backup_list':
            $backupCtrl->listBackups();
        case 'backup_download':
            $backupCtrl->download($body);
        case 'backup_restore':
            $backupCtrl->restore($body);
        case 'get_backup_email':
            $backupCtrl->getBackupEmail();
        case 'save_backup_email':
            $backupCtrl->saveBackupEmail($body);

        default:
            Response::err('Unknown action.', 404);
    }
} catch (Throwable $e) {
    Logger::error('Unhandled API exception', [
        'action' => $action,
        'type' => get_class($e),
        'error' => $e->getMessage(),
    ]);
    Response::err('Internal server error.', 500);
}
