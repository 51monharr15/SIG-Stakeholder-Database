<?php
// Copy to auth_config.php on the server and fill in. auth_config.php is never committed.
return [
    // false = test mode: nothing is refused, would-be refusals are logged and shown as a banner.
    // true  = sign-in rules apply.
    'enforce'  => false,

    'base_url' => 'https://stroke.logicalmodel.net/stakeholders',

    // Each provider appears on the sign-in page once its client_id and client_secret are filled in.
    // Redirect URL to register with each provider: https://stroke.logicalmodel.net/stakeholders/auth_callback.php
    'providers' => [
        'orcid'    => ['client_id' => '', 'client_secret' => ''],
        'google'   => ['client_id' => '', 'client_secret' => ''],
        'linkedin' => ['client_id' => '', 'client_secret' => ''],
    ],

    // Messaging limits
    'messages' => [
        'per_user_per_day'    => 3,   // person-to-person messages each signed-in user can send per day
        'admin_group_per_day' => 3,   // "message everyone in this organisation/project" sends per admin per day
    ],

    // Email sign-in links use the SIG_email_util mail settings (SMTP) on this server.
    'mail' => [
        'mailer_file' => '/home/logicalm/stroke/SIG_email_util/lib/mailer.php',
        'config_file' => '/home/logicalm/stroke/SIG_email_util/config.php',
        'from_name'   => 'Stroke Ecosystem stakeholders',
        'from_email'  => '',   // blank = use SIG_email_util's from address
    ],

    // Site password checked by PHP instead of the web server, so people with a claimed entry can skip it.
    // Leave out to keep the web server's password. To switch over, fill this in and use .htaccess.php-password.
    // 'site_password' => ['file' => '/home/logicalm/stroke/stakeholders/.htpasswd', 'realm' => 'shs'],
];
