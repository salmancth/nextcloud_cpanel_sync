<?php

declare(strict_types=1);

namespace OCA\CpanelMail\Service;

use OCP\IConfig;
use OCP\ILogger;
use Psr\Log\LoggerInterface;

class CpanelService {

    private IConfig $config;
    private LoggerInterface $logger;
    private string $appId = 'cpanelmail';

    public function __construct(IConfig $config, LoggerInterface $logger) {
        $this->config = $config;
        $this->logger = $logger;
    }

    // -------------------------------------------------------------------------
    // Configuration helpers
    // -------------------------------------------------------------------------

    public function getSettings(): array {
        return [
            'hostname'      => $this->config->getAppValue($this->appId, 'cpanel_hostname', ''),
            'port'          => $this->config->getAppValue($this->appId, 'cpanel_port', '2083'),
            'username'      => $this->config->getAppValue($this->appId, 'cpanel_username', ''),
            'api_token'     => $this->config->getAppValue($this->appId, 'cpanel_api_token', ''),
            'domain'        => $this->config->getAppValue($this->appId, 'cpanel_domain', ''),
            'auto_create'   => $this->config->getAppValue($this->appId, 'auto_create', '1'),
            'auto_delete'   => $this->config->getAppValue($this->appId, 'auto_delete', '0'),
            'default_quota' => $this->config->getAppValue($this->appId, 'default_quota', '500'),
            'email_prefix'  => $this->config->getAppValue($this->appId, 'email_prefix', ''),
        ];
    }

    public function saveSettings(array $settings): void {
        $allowed = [
            'cpanel_hostname', 'cpanel_port', 'cpanel_username',
            'cpanel_api_token', 'cpanel_domain', 'auto_create',
            'auto_delete', 'default_quota', 'email_prefix',
        ];
        foreach ($allowed as $key) {
            if (isset($settings[$key])) {
                $this->config->setAppValue($this->appId, $key, (string) $settings[$key]);
            }
        }
    }

    // -------------------------------------------------------------------------
    // cPanel UAPI HTTP call
    // -------------------------------------------------------------------------

    private function callUAPI(string $module, string $function, array $params = []): array {
        $settings = $this->getSettings();

        if (empty($settings['hostname']) || empty($settings['username']) || empty($settings['api_token'])) {
            throw new \RuntimeException('cPanel connection not configured. Please check Admin Settings.');
        }

        $host  = rtrim($settings['hostname'], '/');
        $port  = (int) $settings['port'] ?: 2083;
        $user  = $settings['username'];
        $token = $settings['api_token'];

        $url = "https://{$host}:{$port}/execute/{$module}/{$function}";

        $ch = curl_init();
        curl_setopt_array($ch, [
            CURLOPT_URL            => $url,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_SSL_VERIFYPEER => false, // Set to true in production with proper certs
            CURLOPT_SSL_VERIFYHOST => false,
            CURLOPT_HTTPHEADER     => [
                "Authorization: cpanel {$user}:{$token}",
                'Content-Type: application/x-www-form-urlencoded',
            ],
            CURLOPT_TIMEOUT        => 30,
        ]);

        if (!empty($params)) {
            curl_setopt($ch, CURLOPT_POST, true);
            curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($params));
        }

        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $error    = curl_error($ch);
        curl_close($ch);

        if ($error) {
            $this->logger->error('cPanel curl error: ' . $error, ['app' => $this->appId]);
            throw new \RuntimeException('Connection failed: ' . $error);
        }

        if ($httpCode === 401 || $httpCode === 403) {
            throw new \RuntimeException('Authentication failed. Check your cPanel API token.');
        }

        $data = json_decode($response, true);
        if (json_last_error() !== JSON_ERROR_NONE) {
            throw new \RuntimeException('Invalid response from cPanel API (HTTP ' . $httpCode . ')');
        }

        if (isset($data['status']) && $data['status'] === 0) {
            $errors = implode('; ', $data['errors'] ?? ['Unknown error']);
            throw new \RuntimeException('cPanel API error: ' . $errors);
        }

        return $data;
    }

    // -------------------------------------------------------------------------
    // Email Account Methods
    // -------------------------------------------------------------------------

    /**
     * List all email accounts on the configured domain
     */
    public function listEmailAccounts(): array {
        $settings = $this->getSettings();
        $domain   = $settings['domain'];

        $response = $this->callUAPI('Email', 'list_pops', ['domain' => $domain]);

        $accounts = [];
        foreach ($response['data'] ?? [] as $account) {
            $accounts[] = [
                'email'     => $account['email']     ?? '',
                'user'      => $account['user']      ?? '',
                'domain'    => $account['domain']    ?? '',
                'quota_mb'  => $account['_quota']    ?? 0,
                'used_mb'   => $account['mboxsize']  ?? 0,
                'suspended' => $account['suspended'] ?? false,
            ];
        }

        return $accounts;
    }

    /**
     * Create a new email account
     */
    public function createEmailAccount(string $username, string $password, int $quotaMb = 0): array {
        $settings = $this->getSettings();
        $domain   = $settings['domain'];
        $prefix   = $settings['email_prefix'];
        $quota    = $quotaMb > 0 ? $quotaMb : (int) $settings['default_quota'];

        // Apply prefix if configured
        $emailUser = $prefix ? $prefix . $username : $username;
        // Sanitize: cPanel email usernames must be lowercase, no spaces
        $emailUser = strtolower(preg_replace('/[^a-z0-9._\-]/i', '', $emailUser));

        if (empty($emailUser)) {
            throw new \InvalidArgumentException('Invalid email username derived from: ' . $username);
        }

        $params = [
            'email'    => $emailUser,
            'password' => $password,
            'domain'   => $domain,
            'quota'    => $quota,
        ];

        $response = $this->callUAPI('Email', 'add_pop', $params);

        $this->logger->info("Created cPanel email: {$emailUser}@{$domain}", ['app' => $this->appId]);

        return [
            'success' => true,
            'email'   => "{$emailUser}@{$domain}",
            'message' => "Email account {$emailUser}@{$domain} created successfully.",
        ];
    }

    /**
     * Delete an email account
     */
    public function deleteEmailAccount(string $emailAddress): array {
        $settings = $this->getSettings();
        $domain   = $settings['domain'];

        // Accept full email or just username
        if (strpos($emailAddress, '@') !== false) {
            [$emailUser, $emailDomain] = explode('@', $emailAddress, 2);
        } else {
            $emailUser   = $emailAddress;
            $emailDomain = $domain;
        }

        $this->callUAPI('Email', 'delete_pop', [
            'email'  => $emailUser,
            'domain' => $emailDomain,
        ]);

        $this->logger->info("Deleted cPanel email: {$emailUser}@{$emailDomain}", ['app' => $this->appId]);

        return [
            'success' => true,
            'message' => "Email account {$emailUser}@{$emailDomain} deleted successfully.",
        ];
    }

    /**
     * Update email account password
     */
    public function updateEmailPassword(string $emailAddress, string $newPassword): array {
        $settings = $this->getSettings();
        $domain   = $settings['domain'];

        if (strpos($emailAddress, '@') !== false) {
            [$emailUser, $emailDomain] = explode('@', $emailAddress, 2);
        } else {
            $emailUser   = $emailAddress;
            $emailDomain = $domain;
        }

        $this->callUAPI('Email', 'passwd_pop', [
            'email'    => $emailUser,
            'password' => $newPassword,
            'domain'   => $emailDomain,
        ]);

        return [
            'success' => true,
            'message' => "Password updated for {$emailUser}@{$emailDomain}.",
        ];
    }

    /**
     * Get quota info for a specific email account
     */
    public function getEmailQuota(string $emailAddress): array {
        $settings = $this->getSettings();
        $domain   = $settings['domain'];

        if (strpos($emailAddress, '@') !== false) {
            [$emailUser] = explode('@', $emailAddress, 2);
        } else {
            $emailUser = $emailAddress;
        }

        $response = $this->callUAPI('Email', 'get_pop_quota', [
            'account' => $emailUser,
            'domain'  => $domain,
        ]);

        return $response['data'] ?? [];
    }

    /**
     * Test connection to cPanel
     */
    public function testConnection(): array {
        try {
            $response = $this->callUAPI('Email', 'list_pops', ['domain' => $this->getSettings()['domain']]);
            return [
                'success' => true,
                'message' => 'Connection successful! Found ' . count($response['data'] ?? []) . ' email account(s).',
            ];
        } catch (\Exception $e) {
            return [
                'success' => false,
                'message' => $e->getMessage(),
            ];
        }
    }

    /**
     * Check if a specific email account exists
     */
    public function emailExists(string $emailUser): bool {
        try {
            $accounts = $this->listEmailAccounts();
            foreach ($accounts as $account) {
                if (strtolower($account['user']) === strtolower($emailUser)) {
                    return true;
                }
            }
            return false;
        } catch (\Exception $e) {
            $this->logger->warning('Could not check email existence: ' . $e->getMessage(), ['app' => $this->appId]);
            return false;
        }
    }

    /**
     * Generate a secure random password
     */
    public function generatePassword(int $length = 16): string {
        $chars    = 'abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ0123456789!@#$%^&*';
        $password = '';
        for ($i = 0; $i < $length; $i++) {
            $password .= $chars[random_int(0, strlen($chars) - 1)];
        }
        return $password;
    }
}
