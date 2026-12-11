<?php

declare(strict_types=1);

require_once __DIR__ . '/db.php';
require_once __DIR__ . '/helpers.php';
require_once __DIR__ . '/csrf.php';
require_once __DIR__ . '/ui.php';
require_once __DIR__ . '/uploads.php';
require_once __DIR__ . '/covers.php';
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/../models/User.php';

start_secure_session();
