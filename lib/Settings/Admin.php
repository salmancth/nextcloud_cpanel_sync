<?php

declare(strict_types=1);

namespace OCA\CpanelMail\Settings;

use OCP\AppFramework\Http\TemplateResponse;
use OCP\Settings\ISettings;
use OCP\Util;

class Admin implements ISettings {

    public function getForm(): TemplateResponse {
        Util::addScript('cpanelmail', 'admin');
        Util::addStyle('cpanelmail', 'admin');
        return new TemplateResponse('cpanelmail', 'admin/settings');
    }

    public function getSection(): string {
        return 'cpanelmail';
    }

    public function getPriority(): int {
        return 10;
    }
}
