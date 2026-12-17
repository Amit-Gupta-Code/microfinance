<?php

return [
    // Encrypted backups (AES-256-GCM). Keep a copy of this key OFFLINE.
    'backup_key' => env('BACKUP_ENCRYPTION_KEY'),
    'backup_keep_last' => (int) env('BACKUP_KEEP_LAST', 14),

    // Integrations are intentionally disabled — this app never moves money or messages borrowers.
    'sms_enabled' => (bool) env('SMS_ENABLED', false),
    'whatsapp_enabled' => (bool) env('WHATSAPP_ENABLED', false),

    // Future: authorized eSign provider (Aadhaar eSign ASP etc.). Not implemented; canvas
    // signatures are captured acknowledgements only.
    'esign_provider' => env('ESIGN_PROVIDER'),
];
