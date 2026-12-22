<?php
// Replaces application/errors/error_php.php in the test site only. It records the
// error for the test to report and prints nothing, so redirects and cookies still work.
file_put_contents(__DIR__.'/../../php-errors.log', "$severity: $message in $filepath:$line\n", FILE_APPEND);
