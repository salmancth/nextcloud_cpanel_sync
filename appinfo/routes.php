<?php
return [
    'routes' => [
        // Admin API routes
        ['name' => 'admin#getSettings',    'url' => '/admin/settings',           'verb' => 'GET'],
        ['name' => 'admin#saveSettings',   'url' => '/admin/settings',           'verb' => 'POST'],
        ['name' => 'admin#testConnection', 'url' => '/admin/test-connection',    'verb' => 'POST'],
        ['name' => 'admin#syncEmails',     'url' => '/admin/sync',               'verb' => 'GET'],
        ['name' => 'admin#createEmail',    'url' => '/admin/email',              'verb' => 'POST'],
        ['name' => 'admin#deleteEmail',    'url' => '/admin/email/{email}',      'verb' => 'DELETE'],
        ['name' => 'admin#getEmailQuota',  'url' => '/admin/email/{email}/quota','verb' => 'GET'],
        ['name' => 'admin#updatePassword', 'url' => '/admin/email/{email}/password', 'verb' => 'PUT'],
        ['name' => 'admin#getUserMapping', 'url' => '/admin/mappings',           'verb' => 'GET'],
    ],
];
