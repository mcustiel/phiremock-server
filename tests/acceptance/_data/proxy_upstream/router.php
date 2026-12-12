<?php

/**
 * Local upstream used by the proxy acceptance tests.
 *
 * It replies with the request as observed by the upstream so the tests can
 * verify what phiremock forwarded without depending on a public site. A few
 * deterministic paths exercise upstream error and redirect responses.
 */

$requestUri = $_SERVER['REQUEST_URI'] ?? '/';
$path = parse_url($requestUri, PHP_URL_PATH) ?: '/';
$query = parse_url($requestUri, PHP_URL_QUERY) ?: null;

if ($path === '/upstream/missing') {
    header('Content-Type: application/json');
    header('X-Upstream-Fixture: local-missing');
    http_response_code(404);
    echo '{"error":"upstream resource not found","fixture":"local-missing"}';

    return;
}

if ($path === '/upstream/redirect') {
    header('Location: /upstream/redirect-target');
    header('X-Upstream-Fixture: local-redirect');
    http_response_code(302);

    return;
}

if ($path === '/upstream/redirect-target') {
    header('Content-Type: application/json');
    header('X-Upstream-Fixture: local-redirect-target');
    http_response_code(200);
    echo '{"fixture":"local-redirect-target"}';

    return;
}

$headers = [];
foreach ($_SERVER as $name => $value) {
    if (strpos($name, 'HTTP_') === 0) {
        $headerName = str_replace(' ', '-', ucwords(strtolower(str_replace('_', ' ', substr($name, 5)))));
        $headers[$headerName] = $value;
    }
}
if (isset($_SERVER['CONTENT_TYPE'])) {
    $headers['Content-Type'] = $_SERVER['CONTENT_TYPE'];
}

$observedHeaders = [];
foreach (['X-Upstream-Probe', 'Content-Type'] as $headerName) {
    $observedHeaders[$headerName] = $headers[$headerName] ?? null;
}

$observed = [
    'upstream' => 'local-proxy-fixture',
    'method'   => $_SERVER['REQUEST_METHOD'] ?? '',
    'path'     => $path,
    'query'    => $query,
    'headers'  => $observedHeaders,
    'body'     => file_get_contents('php://input'),
];

header('Content-Type: application/json');
header('X-Upstream-Fixture: local');
http_response_code(200);
echo json_encode($observed);
