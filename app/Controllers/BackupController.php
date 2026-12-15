<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Helpers\Response;
use App\Middleware\Auth;
use App\Services\BackupService;
use App\Services\SettingsService;
use PDO;
use RuntimeException;

/**
 * Handles authenticated backup & restore API endpoints safely.
 */
class BackupController
{
    private Auth $auth;
    private SettingsService $settings;
    private BackupService $backups;

    /** @param array<string, mixed> $config */
    public function __construct(PDO $db, Auth $auth, SettingsService $settings, array $config)
    {
        $this->auth = $auth;
        $this->settings = $settings;
        $this->backups = new BackupService(
            $db,
            (string) $config['backups_dir'],
            (bool) ($config['mail_enabled'] ?? false)
        );
    }

    /** @param array<string, mixed> $body */
    public function create(array $body): never
    {
        Response::requireMethod('POST');
        $this->auth->requireAdminCsrf($body);

        try {
            $result = $this->backups->createBackup();
            Response::ok($result, 201);
        } catch (RuntimeException $e) {
            Response::err($e->getMessage(), 500);
        }
    }

    public function listBackups(): never
    {
        Response::requireMethod('GET');
        $this->auth->requireAdmin();

        Response::ok($this->backups->listBackups());
    }

    /** @param array<string, mixed> $body */
    public function download(array $body): never
    {
        Response::requireMethod('GET');
        $this->auth->requireAdmin();

        $fname = Response::cleanString($_GET['file'] ?? $body['file'] ?? '', 100);
        try {
            Response::ok($this->backups->readBackup($fname));
        } catch (RuntimeException $e) {
            Response::err($e->getMessage(), 400);
        }
    }

    /** @param array<string, mixed> $body */
    public function restore(array $body): never
    {
        Response::requireMethod('POST');
        $this->auth->requireAdminCsrf($body);

        $payload = $body['data'] ?? null;
        if (!is_array($payload)) {
            Response::err('Invalid backup data payload.');
        }
        $dryRun = !empty($body['dry_run']);

        try {
            Response::ok($this->backups->restoreBackup($payload, $dryRun));
        } catch (RuntimeException $e) {
            Response::err($e->getMessage(), 400);
        }
    }

    public function getBackupEmail(): never
    {
        Response::requireMethod('GET');
        $this->auth->requireAdmin();
        Response::ok(['email' => $this->settings->get('backup_email', '') ?? '']);
    }

    /** @param array<string, mixed> $body */
    public function saveBackupEmail(array $body): never
    {
        Response::requireMethod('POST');
        $this->auth->requireAdminCsrf($body);

        $email = Response::cleanString($body['email'] ?? '', 255);
        if ($email !== '' && filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            Response::err('Invalid email address.');
        }
        $this->settings->set('backup_email', $email);
        Response::ok(['saved' => $email]);
    }
}
