<?php
// The PHP built-in server ignores auto_prepend_file, so start it with this router instead:
//   php -d pcov.enabled=1 -d pcov.directory=<repo> -S 127.0.0.1:8000 -t public tests/tools/coverage/router.php
require __DIR__ . '/prepend.php';
return require __DIR__ . '/../../../public/index.php';
