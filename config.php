<?php
date_default_timezone_set('Asia/Bangkok');

/**
 * Load key=value pairs from project .env file (without overriding real OS env vars).
 */
if (!function_exists('dekcom_load_env')) {
    function dekcom_load_env(string $filePath): array
    {
        static $loaded = [];
        if (isset($loaded[$filePath])) {
            return $loaded[$filePath];
        }
        $vars = [];
        if (is_readable($filePath)) {
            $lines = file($filePath, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [];
            foreach ($lines as $line) {
                $trimmed = trim($line);
                if ($trimmed === '' || $trimmed[0] === '#') {
                    continue;
                }
                if (strncmp($trimmed, 'export ', 7) === 0) {
                    $trimmed = trim(substr($trimmed, 7));
                }
                $eqPos = strpos($trimmed, '=');
                if ($eqPos === false) {
                    continue;
                }
                $key = trim(substr($trimmed, 0, $eqPos));
                $val = trim(substr($trimmed, $eqPos + 1));
                if ($key === '') {
                    continue;
                }
                if ($val !== '' && ($val[0] === '"' || $val[0] === "'")) {
                    $quote = $val[0];
                    $endPos = strrpos($val, $quote);
                    if ($endPos !== false && $endPos > 0) {
                        $val = substr($val, 1, $endPos - 1);
                    }
                } else {
                    $commentPos = strpos($val, ' #');
                    if ($commentPos !== false) {
                        $val = trim(substr($val, 0, $commentPos));
                    }
                }
                $vars[$key] = $val;
                if (!array_key_exists($key, $_ENV) && getenv($key) === false) {
                    $_ENV[$key] = $val;
                }
            }
        }
        return $loaded[$filePath] = $vars;
    }

    function env_config(string $key, string $default = ''): string
    {
        $envVars = dekcom_load_env(__DIR__ . '/.env');
        if (array_key_exists($key, $_ENV)) {
            return (string)$_ENV[$key];
        }
        $osVal = getenv($key);
        if ($osVal !== false) {
            return (string)$osVal;
        }
        return array_key_exists($key, $envVars) ? $envVars[$key] : $default;
    }
}

dekcom_load_env(__DIR__ . '/.env');

define('DB_HOST', env_config('DB_HOST', '127.0.0.1'));
define('DB_NAME', env_config('DB_NAME', 'dekcom_coffee'));
define('DB_USER', env_config('DB_USER', 'root'));
define('DB_PASS', env_config('DB_PASS', ''));

define('PROMPTPAY_ID', env_config('PROMPTPAY_ID', 'yourid'));         // เบอร์/เลขบัตร พร้อมเพย์
define('ACCOUNT_NAME', env_config('ACCOUNT_NAME', 'name'));
define('PAYNOI_API_KEY', env_config('PAYNOI_API_KEY', 'apikey'));
define('PAYNOI_RECORD_KEY', env_config('PAYNOI_RECORD_KEY', '100568')); // 100568 กสิกร / 100569 กรุงศรี / 100570 SCB / 100571 กรุงไทย+G Wallet / 100572 ออมสิน
define('CRON_SECRET', env_config('CRON_SECRET', 'change-me'));
define('ORDER_TTL_MIN', (int)env_config('ORDER_TTL_MIN', '15'));
define('MAX_UNIQUE_SATANG', (int)env_config('MAX_UNIQUE_SATANG', '0'));
