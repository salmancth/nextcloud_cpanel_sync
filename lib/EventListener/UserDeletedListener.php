<?php

declare(strict_types=1);

namespace OCA\CpanelMail\EventListener;

use OCA\CpanelMail\Service\CpanelService;
use OCA\CpanelMail\Service\UserMappingService;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use OCP\User\Events\BeforeUserDeletedEvent;
use Psr\Log\LoggerInterface;

/**
 * Handles the BeforeUserDeletedEvent.
 *
 * The actual deletion prompt is shown in the Admin UI (JavaScript).
 * This listener handles the case when auto_delete = '1' (silent auto-delete)
 * or logs the pending deletion for manual review.
 */
class UserDeletedListener implements IEventListener {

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
        if (!($event instanceof BeforeUserDeletedEvent)) {
            return;
        }

        $userId   = $event->getUser()->getUID();
        $settings = $this->cpanelService->getSettings();
        $mapping  = $this->mappingService->getMapping($userId);

        if (!$mapping) {
            // No known mapping – nothing to do
            return;
        }

        if ($settings['auto_delete'] === '1') {
            // Silently delete the cPanel email
            try {
                $this->cpanelService->deleteEmailAccount($mapping['email']);
                $this->mappingService->removeMapping($userId);
                $this->logger->info(
                    "Auto-deleted cPanel email '{$mapping['email']}' for deleted user '{$userId}'",
                    ['app' => 'cpanelmail']
                );
            } catch (\Exception $e) {
                $this->logger->error(
                    "Failed to auto-delete cPanel email for user '{$userId}': " . $e->getMessage(),
                    ['app' => 'cpanelmail']
                );
            }
        } else {
            // Mark as pending so the admin UI can show a notification
            // The JS modal handles this before the delete action is confirmed
            $this->logger->info(
                "User '{$userId}' deleted. Associated email '{$mapping['email']}' was NOT auto-deleted (auto_delete=0).",
                ['app' => 'cpanelmail']
            );
            // We keep the mapping so the admin can clean it up from the sync panel
        }
    }
}
