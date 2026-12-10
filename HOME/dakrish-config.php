<?php
// Upload this file to your HOME folder (one level ABOVE public_html), NOT inside public_html.
return [
    // cPanel -> MySQL Databases: names are prefixed with your cPanel username, e.g. cpuser_dakrish
    'db_host' => 'localhost',
    'db_name' => 'CPANELUSER_dakrish',
    'db_user' => 'CPANELUSER_dakrishuser',
    'db_pass' => 'CHANGE_ME',

    // Same values you used as ADMIN_PASSWORD and JWT_SECRET on Render
    'admin_password' => 'CHANGE_ME_STRONG_PASSWORD',
    'jwt_secret'     => 'CHANGE_ME_LONG_RANDOM_TEXT',

    // Where enquiries and applications are emailed
    'contact_to' => 'contact@dakrishsolutions.com',
    // Must be a real mailbox on your domain (cPanel -> Email Accounts), otherwise mail may go to spam
    'mail_from'  => 'contact@dakrishsolutions.com',

    // Private backup copy of resumes (outside public_html). Leave as is.
    'resume_dir' => __DIR__ . '/dakrish-resumes',
];
