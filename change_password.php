<?php

declare(strict_types=1);

require __DIR__ . '/includes/bootstrap.php';
require_login();

header('Location: ' . url('profile.php#password'));
exit;
