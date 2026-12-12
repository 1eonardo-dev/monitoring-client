<?php

// Router for PHP's built-in server: records the last request and answers
// according to the path, so StreamTransport can be tested against real HTTP.
$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);

file_put_contents(getenv('MC_OUT'), json_encode([
    'path' => $path,
    'method' => $_SERVER['REQUEST_METHOD'],
    'headers' => function_exists('getallheaders') ? getallheaders() : [],
    'body' => file_get_contents('php://input'),
]));

if ($path === '/unprocessable') {
    http_response_code(422);
    echo '{"message":"invalid"}';

    return;
}

if ($path === '/boom') {
    http_response_code(500);

    return;
}

http_response_code(201);
echo '{"accepted":true}';
