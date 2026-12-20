<?php
declare(strict_types=1);

/**
 * Local XAMPP settings. The running Apache build is PHP 8.2, and this
 * application also runs on PHP 8.5. Root has an empty password in a
 * default XAMPP install; change `pass` if yours is different.
 */
return [
    'name' => 'WebMenu',
    'env' => 'local',
    'base_url' => '',
    'db' => [
        'host' => '127.0.0.1',
        'port' => 3306,
        'name' => 'webmenu',
        'user' => 'root',
        'pass' => '',
        'charset' => 'utf8mb4',
    ],
    /**
     * On WebhostingPad, create this mailbox in cPanel → Email Accounts,
     * set env to production, and put that address here. It must belong
     * to the hosted domain or the host will discard the message.
     * Leave from_email empty on this XAMPP copy; local mode shows the link.
     */
    'mail' => [
        'from_email' => '',
        'from_name' => 'WebMenu',
    ],
    /**
     * OpenAI key for menu name and description suggestions.
     * Leave api_key empty until a restaurant admin should use Suggest.
     * This file is not uploaded by the deploy script.
     */
    'ai' => [
        'api_key' => '',
        'model' => 'gpt-4o-mini',
    ],
];
