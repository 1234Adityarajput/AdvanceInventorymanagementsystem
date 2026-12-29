<?php
	// Suppress deprecation notices (e.g., FILTER_SANITIZE_STRING on PHP 8.1+) from breaking AJAX responses
	error_reporting(E_ALL & ~E_DEPRECATED);

	// Load .env file if present (for local development)
	$envPaths = [
		__DIR__ . '/../../.env',
		__DIR__ . '/../../../.env',
	];
	foreach ($envPaths as $envPath) {
		if (is_file($envPath) && is_readable($envPath)) {
			$lines = file($envPath, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
			if ($lines !== false) {
				foreach ($lines as $line) {
					$trimmed = trim($line);
					if ($trimmed === '' || strpos($trimmed, '#') === 0) {
						continue;
					}
					$parts = explode('=', $trimmed, 2);
					if (count($parts) === 2) {
						$key = trim($parts[0]);
						$val = trim($parts[1]);
						$val = trim($val, "\"'");
						if (getenv($key) === false) {
							putenv("$key=$val");
							$_ENV[$key] = $val;
						}
					}
				}
			}
			break;
		}
	}

	// Root url for the site
	$rootUrl = getenv('ROOT_URL');
	define('ROOT_URL', $rootUrl !== false && $rootUrl !== '' ? $rootUrl : '/');

	// Cloudflare D1 parameters
	define('CF_ACCOUNT_ID', getenv('CF_ACCOUNT_ID') ?: '');
	define('CF_D1_DATABASE_ID', getenv('CF_D1_DATABASE_ID') ?: '');
	define('CF_API_TOKEN', getenv('CF_API_TOKEN') ?: '');
	define('DB_NAME', getenv('CF_D1_DB_NAME') ?: 'advanceinventorymanagementsystem');
?>
