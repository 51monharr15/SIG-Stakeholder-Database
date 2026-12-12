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

    // Email sign-in links use the SIG_email_util mail settings (SMTP) on this server.
    'mail' => [
        'mailer_file' => '/home/logicalm/stroke/SIG_email_util/lib/mailer.php',
        'config_file' => '/home/logicalm/stroke/SIG_email_util/config.php',
        'from_name'   => 'Stroke Ecosystem stakeholders',
        'from_email'  => '',   // blank = use SIG_email_util's from address
    ],
];
