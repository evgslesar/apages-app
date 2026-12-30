<?php

/*
 * Keitaro local landing shim.
 *
 * Upload this file as the index.php of a local landing and replace the three
 * values below with the platform URL, the landing slug and the render token.
 * Keitaro passes its macros in the query string; the server substitutes them
 * into the compiled landing.
 */

$platformUrl = 'https://your-platform.example';
$slug = 'chondrodox-si-demo';
$renderToken = 'replace-with-KEITARO_RENDER_TOKEN';

$query = http_build_query([
    'subid' => isset($_GET['subid']) && is_string($_GET['subid']) ? $_GET['subid'] : '{subid}',
    'pixel' => isset($_GET['pixel']) && is_string($_GET['pixel']) ? $_GET['pixel'] : '',
    'city' => isset($_GET['city']) && is_string($_GET['city']) ? $_GET['city'] : '',
]);

$curl = curl_init(rtrim($platformUrl, '/').'/render/'.$slug.'?'.$query);

curl_setopt_array($curl, [
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_CONNECTTIMEOUT => 3,
    CURLOPT_TIMEOUT => 5,
    CURLOPT_HTTPHEADER => [
        'X-Render-Token: '.$renderToken,
    ],
]);

$html = curl_exec($curl);
$status = (int) curl_getinfo($curl, CURLINFO_HTTP_CODE);
curl_close($curl);

if ($html === false) {
    http_response_code(502);
    echo 'Landing is temporarily unavailable.';

    return;
}

http_response_code($status >= 200 && $status < 500 ? $status : 502);
echo $html;
