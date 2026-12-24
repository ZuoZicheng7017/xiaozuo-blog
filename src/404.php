<?php
/* ErrorDocument 404 指向这里 */

declare(strict_types=1);

require_once __DIR__ . '/inc/notfound.php';

not_found(posts_summary());
