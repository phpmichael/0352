<?php
// Lets a framework class run on its own: the app's logger (MY_Log) needs the whole
// framework, so logging does nothing here. Common.php keeps an existing function.
if (!function_exists('log_message')) {
    function log_message($level = 'error', $message = '', $php_error = false)
    {
    }
}
