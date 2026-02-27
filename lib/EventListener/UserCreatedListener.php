<?php

declare(strict_types=1);

namespace OCA\CpanelMail\EventListener;

use OCA\CpanelMail\Service\CpanelService;
use OCA\CpanelMail\Service\UserMappingService;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use OCP\User\Events\UserCreatedEvent;
use Psr\Log\LoggerInterface;

class UserCreatedListener implements IEventListener {

    private CpanelService $cpanelService;
    private UserMappingService $mappingService;
    private LoggerInterface $logger;

    public function __construct(
        CpanelService $cpanelService,
        UserMappingService $mappingService,
        LoggerInterface $logger
    ) {
        $this->cpanelService  = $cpanelService;
        $this->mappingService = $mappingService;
        $this->logger         = $logger;
    }

    public function handle(Event $event): void {
        if (!($event instanceof UserCreatedEvent)) {
            return;
        }

        $settings = $this->cpanelService->getSettings();

        // Only act if auto-create is enabled and cPanel is configured
        if ($settings['auto_create'] !== '1') {
            return;
        }
        if (empty($settings['hostname']) || empty($settings['domain'])) {
            return;
        }

        $userId   = $event->getUid();
        $password = $this->cpanelService->generatePassword(16);

        try {
            $result = $this->cpanelService->createEmailAccount($userId, $password);

            if ($result['success']) {
                // Store the mapping and password (hashed) for reference
                $this->mappingService->addMapping($userId, $result['email']);
                $this->logger->info(
                    "Auto-created cPanel email for new user '{$userId}': {$result['email']}",
                    ['app' => 'cpanelmail']
                );
            }
        } catch (\Exception $e) {
            // Log but don't block user creation
            $this->logger->error(
                "Failed to auto-create cPanel email for user '{$userId}': " . $e->getMessage(),
                ['app' => 'cpanelmail']
            );
        }
    }
}
