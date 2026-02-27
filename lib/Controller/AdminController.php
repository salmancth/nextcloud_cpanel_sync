<?php

declare(strict_types=1);

namespace OCA\CpanelMail\Controller;

use OCA\CpanelMail\Service\CpanelService;
use OCA\CpanelMail\Service\UserMappingService;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IGroupManager;
use OCP\IRequest;
use OCP\IUserManager;

class AdminController extends Controller {

    private CpanelService $cpanelService;
    private UserMappingService $mappingService;
    private IUserManager $userManager;
    private IGroupManager $groupManager;
    private string $userId;

    public function __construct(
        string $AppName,
        IRequest $request,
        CpanelService $cpanelService,
        UserMappingService $mappingService,
        IUserManager $userManager,
        IGroupManager $groupManager,
        string $userId
    ) {
        parent::__construct($AppName, $request);
        $this->cpanelService  = $cpanelService;
        $this->mappingService = $mappingService;
        $this->userManager    = $userManager;
        $this->groupManager   = $groupManager;
        $this->userId         = $userId;
    }

    // -------------------------------------------------------------------------
    // Auth check helper
    // -------------------------------------------------------------------------

    private function requireAdmin(): ?JSONResponse {
        if (!$this->groupManager->isAdmin($this->userId)) {
            return new JSONResponse(
                ['error' => 'Admin privileges required.'],
                Http::STATUS_FORBIDDEN
            );
        }
        return null;
    }

    // -------------------------------------------------------------------------
    // Settings
    // -------------------------------------------------------------------------

    /**
     * @NoCSRFRequired
     * @AuthorizedAdminSetting(settings=OCA\CpanelMail\Settings\Admin)
     */
    public function getSettings(): JSONResponse {
        if ($err = $this->requireAdmin()) return $err;

        $settings = $this->cpanelService->getSettings();
        // Never expose the raw API token in the response
        if (!empty($settings['api_token'])) {
            $settings['api_token_set'] = true;
            $settings['api_token']     = ''; // blank it out for the frontend
        } else {
            $settings['api_token_set'] = false;
        }
        return new JSONResponse($settings);
    }

    /**
     * @AuthorizedAdminSetting(settings=OCA\CpanelMail\Settings\Admin)
     */
    public function saveSettings(): JSONResponse {
        if ($err = $this->requireAdmin()) return $err;

        $data = [
            'cpanel_hostname' => $this->request->getParam('hostname', ''),
            'cpanel_port'     => $this->request->getParam('port', '2083'),
            'cpanel_username' => $this->request->getParam('username', ''),
            'cpanel_domain'   => $this->request->getParam('domain', ''),
            'auto_create'     => $this->request->getParam('auto_create', '1'),
            'auto_delete'     => $this->request->getParam('auto_delete', '0'),
            'default_quota'   => $this->request->getParam('default_quota', '500'),
            'email_prefix'    => $this->request->getParam('email_prefix', ''),
        ];

        // Only update token if a new one was provided
        $newToken = $this->request->getParam('api_token', '');
        if (!empty($newToken)) {
            $data['cpanel_api_token'] = $newToken;
        }

        $this->cpanelService->saveSettings($data);

        return new JSONResponse(['success' => true, 'message' => 'Settings saved.']);
    }

    /**
     * @AuthorizedAdminSetting(settings=OCA\CpanelMail\Settings\Admin)
     */
    public function testConnection(): JSONResponse {
        if ($err = $this->requireAdmin()) return $err;
        $result = $this->cpanelService->testConnection();
        return new JSONResponse($result, $result['success'] ? Http::STATUS_OK : Http::STATUS_BAD_GATEWAY);
    }

    // -------------------------------------------------------------------------
    // Email sync
    // -------------------------------------------------------------------------

    /**
     * @NoCSRFRequired
     * @AuthorizedAdminSetting(settings=OCA\CpanelMail\Settings\Admin)
     */
    public function syncEmails(): JSONResponse {
        if ($err = $this->requireAdmin()) return $err;

        try {
            $cpanelEmails = $this->cpanelService->listEmailAccounts();
            $mappings     = $this->mappingService->getAllMappings();

            // Build a lookup map: email => nc_user_id
            $mappingIndex = [];
            foreach ($mappings as $m) {
                $mappingIndex[strtolower($m['email'])] = $m['nc_user_id'];
            }

            // Enrich cPanel accounts with Nextcloud user info
            foreach ($cpanelEmails as &$acc) {
                $emailKey        = strtolower($acc['email']);
                $ncUser          = $mappingIndex[$emailKey] ?? null;
                $acc['nc_user']  = $ncUser;
                $acc['nc_exists'] = $ncUser ? $this->userManager->userExists($ncUser) : false;
            }
            unset($acc);

            // Find NC users that have no cPanel email yet
            $cpanelEmailSet = array_map(fn($a) => strtolower($a['email']), $cpanelEmails);
            $orphanedMappings = [];
            foreach ($mappings as $m) {
                if (!in_array(strtolower($m['email']), $cpanelEmailSet, true)) {
                    $orphanedMappings[] = [
                        'nc_user_id'  => $m['nc_user_id'],
                        'email'       => $m['email'],
                        'status'      => 'missing_in_cpanel',
                    ];
                }
            }

            return new JSONResponse([
                'success'          => true,
                'cpanel_accounts'  => $cpanelEmails,
                'orphaned_mappings'=> $orphanedMappings,
                'total'            => count($cpanelEmails),
            ]);
        } catch (\Exception $e) {
            return new JSONResponse(
                ['success' => false, 'error' => $e->getMessage()],
                Http::STATUS_INTERNAL_SERVER_ERROR
            );
        }
    }

    // -------------------------------------------------------------------------
    // Manual email management
    // -------------------------------------------------------------------------

    /**
     * @AuthorizedAdminSetting(settings=OCA\CpanelMail\Settings\Admin)
     */
    public function createEmail(): JSONResponse {
        if ($err = $this->requireAdmin()) return $err;

        $username = trim($this->request->getParam('username', ''));
        $password = $this->request->getParam('password', '');
        $quota    = (int) $this->request->getParam('quota', 0);
        $ncUser   = trim($this->request->getParam('nc_user', ''));

        if (empty($username)) {
            return new JSONResponse(['success' => false, 'error' => 'Username is required.'], Http::STATUS_BAD_REQUEST);
        }
        if (empty($password)) {
            $password = $this->cpanelService->generatePassword();
        }

        try {
            $result = $this->cpanelService->createEmailAccount($username, $password, $quota);
            if ($result['success'] && !empty($ncUser)) {
                $this->mappingService->addMapping($ncUser, $result['email']);
            }
            $result['generated_password'] = $password;
            return new JSONResponse($result);
        } catch (\Exception $e) {
            return new JSONResponse(
                ['success' => false, 'error' => $e->getMessage()],
                Http::STATUS_INTERNAL_SERVER_ERROR
            );
        }
    }

    /**
     * @AuthorizedAdminSetting(settings=OCA\CpanelMail\Settings\Admin)
     */
    public function deleteEmail(string $email): JSONResponse {
        if ($err = $this->requireAdmin()) return $err;

        $email = urldecode($email);

        try {
            $result = $this->cpanelService->deleteEmailAccount($email);
            // Remove mapping if one exists
            $mapping = $this->mappingService->getMappingByEmail($email);
            if ($mapping) {
                $this->mappingService->removeMapping($mapping['nc_user_id']);
            }
            return new JSONResponse($result);
        } catch (\Exception $e) {
            return new JSONResponse(
                ['success' => false, 'error' => $e->getMessage()],
                Http::STATUS_INTERNAL_SERVER_ERROR
            );
        }
    }

    /**
     * @NoCSRFRequired
     * @AuthorizedAdminSetting(settings=OCA\CpanelMail\Settings\Admin)
     */
    public function getEmailQuota(string $email): JSONResponse {
        if ($err = $this->requireAdmin()) return $err;

        try {
            $quota = $this->cpanelService->getEmailQuota(urldecode($email));
            return new JSONResponse(['success' => true, 'data' => $quota]);
        } catch (\Exception $e) {
            return new JSONResponse(
                ['success' => false, 'error' => $e->getMessage()],
                Http::STATUS_INTERNAL_SERVER_ERROR
            );
        }
    }

    /**
     * @AuthorizedAdminSetting(settings=OCA\CpanelMail\Settings\Admin)
     */
    public function updatePassword(string $email): JSONResponse {
        if ($err = $this->requireAdmin()) return $err;

        $password = $this->request->getParam('password', '');
        if (empty($password)) {
            $password = $this->cpanelService->generatePassword();
        }

        try {
            $result = $this->cpanelService->updateEmailPassword(urldecode($email), $password);
            $result['generated_password'] = $password;
            return new JSONResponse($result);
        } catch (\Exception $e) {
            return new JSONResponse(
                ['success' => false, 'error' => $e->getMessage()],
                Http::STATUS_INTERNAL_SERVER_ERROR
            );
        }
    }

    /**
     * @NoCSRFRequired
     * @AuthorizedAdminSetting(settings=OCA\CpanelMail\Settings\Admin)
     */
    public function getUserMapping(): JSONResponse {
        if ($err = $this->requireAdmin()) return $err;
        return new JSONResponse(['success' => true, 'data' => $this->mappingService->getAllMappings()]);
    }
}
