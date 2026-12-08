<?php
// Optional local Mock Bank configuration. Copy to config.local.php only on your machine.
// Keep config.local.php out of shared archives. Disabled by default in .env.example.
return [
    'secret' => '', // set locally to the same MOCK_BANK_SECRET; minimum 16 characters
    'callback_url' => 'http://127.0.0.1:8010/payments/callback',
];
