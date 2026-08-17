<?php

if (!isset($_GET['url'])) {
    http_response_code(400);
    exit("URL missing");
}

$url = trim($_GET['url']);

if (!filter_var($url, FILTER_VALIDATE_URL)) {
    http_response_code(400);
    exit("Invalid URL");
}

$parts = parse_url($url);

if (
    !isset($parts['scheme']) ||
    !in_array(
        strtolower($parts['scheme']),
        ['http', 'https'],
        true
    )
) {
    http_response_code(400);
    exit("Only HTTP/HTTPS URLs are allowed");
}


/* =========================
   CURL
========================= */

if (!function_exists('curl_init')) {
    http_response_code(500);
    exit("PHP cURL is not enabled");
}

$ch = curl_init($url);

curl_setopt_array($ch, [

    CURLOPT_RETURNTRANSFER => true,

    CURLOPT_FOLLOWLOCATION => true,

    CURLOPT_MAXREDIRS => 10,

    CURLOPT_CONNECTTIMEOUT => 15,

    CURLOPT_TIMEOUT => 60,

    CURLOPT_USERAGENT =>
        'Mozilla/5.0 (Linux; Android 13) AppleWebKit/537.36 Chrome/120 Mobile Safari/537.36',

    CURLOPT_ENCODING => '',

    CURLOPT_HEADER => true,

    /*
     * SSL certificate error ko avoid
     */

    CURLOPT_SSL_VERIFYPEER => false,

    CURLOPT_SSL_VERIFYHOST => 0

]);


$response = curl_exec($ch);


if ($response === false) {

    $error = curl_error($ch);

    curl_close($ch);

    http_response_code(502);

    exit(
        "Proxy error: " .
        htmlspecialchars($error)
    );
}


/* =========================
   RESPONSE DATA
========================= */

$headerSize =
    curl_getinfo(
        $ch,
        CURLINFO_HEADER_SIZE
    );

$contentType =
    curl_getinfo(
        $ch,
        CURLINFO_CONTENT_TYPE
    );

$finalURL =
    curl_getinfo(
        $ch,
        CURLINFO_EFFECTIVE_URL
    );

$statusCode =
    curl_getinfo(
        $ch,
        CURLINFO_HTTP_CODE
    );

$body =
    substr(
        $response,
        $headerSize
    );

curl_close($ch);


/* =========================
   STATUS
========================= */

if ($statusCode >= 400) {

    http_response_code($statusCode);

}


/* =========================
   CONTENT TYPE
========================= */

if ($contentType) {

    header(
        "Content-Type: " .
        $contentType
    );

}


/* =========================
   REMOVE FRAME BLOCK
========================= */

header("X-Frame-Options:");

header("Content-Security-Policy:");

header("Content-Security-Policy-Report-Only:");


/* =========================
   HTML
========================= */

$isHTML =
    $contentType &&
    stripos(
        $contentType,
        'text/html'
    ) !== false;


if ($isHTML) {

    /*
     * Remove base tag
     */

    $body =
        preg_replace(
            '/<base\b[^>]*>/i',
            '',
            $body
        );


    /*
     * Rewrite href/src/action
     */

    $body =
        preg_replace_callback(

            '/(\b(?:href|src|action|poster)\s*=\s*)(["\'])(.*?)\2/i',

            function ($m) use ($finalURL) {

                $prefix = $m[1];

                $quote = $m[2];

                $link = trim($m[3]);


                /*
                 * Special URLs
                 */

                if (
                    $link === '' ||
                    strpos($link, '#') === 0 ||
                    stripos($link, 'javascript:') === 0 ||
                    stripos($link, 'data:') === 0 ||
                    stripos($link, 'mailto:') === 0
                ) {

                    return $m[0];

                }


                /*
                 * Absolute
                 */

                if (
                    preg_match(
                        '#^https?://#i',
                        $link
                    )
                ) {

                    $absolute = $link;

                }


                /*
                 * //domain.com
                 */

                elseif (
                    strpos($link, '//') === 0
                ) {

                    $scheme =
                        parse_url(
                            $finalURL,
                            PHP_URL_SCHEME
                        );

                    $absolute =
                        $scheme .
                        ':' .
                        $link;

                }


                /*
                 * Relative
                 */

                else {

                    $absolute =
                        resolveURL(
                            $finalURL,
                            $link
                        );

                }


                /*
                 * Proxy
                 */

                $proxy =
                    'proxy.php?url=' .
                    rawurlencode(
                        $absolute
                    );


                return
                    $prefix .
                    $quote .
                    $proxy .
                    $quote;

            },

            $body

        );

}


/* =========================
   OUTPUT
========================= */

echo $body;


/* =========================
   URL RESOLVER
========================= */

function resolveURL(
    $base,
    $relative
) {

    if (
        preg_match(
            '#^https?://#i',
            $relative
        )
    ) {

        return $relative;

    }


    $p =
        parse_url($base);


    $scheme =
        $p['scheme'] ?? 'https';

    $host =
        $p['host'] ?? '';

    $port =
        isset($p['port'])
        ? ':' . $p['port']
        : '';


    /*
     * Root URL
     */

    if (
        strpos(
            $relative,
            '/'
        ) === 0
    ) {

        return
            $scheme .
            '://' .
            $host .
            $port .
            $relative;

    }


    /*
     * Relative URL
     */

    $path =
        $p['path'] ?? '/';


    $dir =
        rtrim(
            dirname($path),
            '/'
        );


    if (
        $dir === '.' ||
        $dir === '\\'
    ) {

        $dir = '';

    }


    $full =
        $dir .
        '/' .
        $relative;


    $segments =
        explode(
            '/',
            $full
        );


    $result = [];


    foreach ($segments as $segment) {

        if (
            $segment === '' ||
            $segment === '.'
        ) {

            continue;

        }


        if (
            $segment === '..'
        ) {

            array_pop($result);

        }
        else {

            $result[] =
                $segment;

        }

    }


    return
        $scheme .
        '://' .
        $host .
        $port .
        '/' .
        implode(
            '/',
            $result
        );

}

?>