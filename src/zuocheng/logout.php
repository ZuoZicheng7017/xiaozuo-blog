<?php
declare(strict_types=1);

require_once __DIR__ . '/inc.php';

auth_logout();
adm_redirect('index.php');
