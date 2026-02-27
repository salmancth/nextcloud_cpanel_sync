<?php

declare(strict_types=1);

namespace OCA\CpanelMail\AppInfo;

use OCA\CpanelMail\EventListener\UserCreatedListener;
use OCA\CpanelMail\EventListener\UserDeletedListener;
use OCP\AppFramework\App;
use OCP\AppFramework\Bootstrap\IBootContext;
use OCP\AppFramework\Bootstrap\IBootstrap;
use OCP\AppFramework\Bootstrap\IRegistrationContext;
use OCP\User\Events\UserCreatedEvent;
use OCP\User\Events\BeforeUserDeletedEvent;

class Application extends App implements IBootstrap {

    public const APP_ID = 'cpanelmail';

    public function __construct(array $urlParams = []) {
        parent::__construct(self::APP_ID, $urlParams);
    }

    public function register(IRegistrationContext $context): void {
        $context->registerEventListener(UserCreatedEvent::class, UserCreatedListener::class);
        $context->registerEventListener(BeforeUserDeletedEvent::class, UserDeletedListener::class);
    }

    public function boot(IBootContext $context): void {
        // Nothing needed here for now
    }
}
