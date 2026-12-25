<?php

// Reduced from gq-config v0.6.2 scripts/wordpress/fake-r2.php.
// An empty bucket. Count every method and accept the control object's PUT.
declare(strict_types=1);

$method = $_SERVER['REQUEST_METHOD'];
$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
file_put_contents('/tmp/requests.log', "$method $path\n", FILE_APPEND | LOCK_EX);

if ($method === 'PUT') {
    header('ETag: "' . md5(file_get_contents('php://input')) . '"');
} else {
    http_response_code(404);
}
