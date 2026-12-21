<?php

require_once __DIR__ . '/email_crypto.php';
require_once __DIR__ . '/verification_code.php';
require_once __DIR__ . '/sqm_uid.php';
require_once __DIR__ . '/verification_email.php';
require_once __DIR__ . '/mailgun.php';

function vytvorRegistracniId()
{
    return random_bytes(16);
}

