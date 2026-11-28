<?php

declare(strict_types=1);

// PHP's built-in HTTP server does not accept TLS connections.
if (PHP_SAPI === 'cli') {
    $context = stream_context_create(['ssl' => ['local_cert' => $argv[1]]]);
    $server = stream_socket_server('tls://127.0.0.1:0', $errno, $error, STREAM_SERVER_BIND | STREAM_SERVER_LISTEN, $context);
    if ($server === false) {
        exit(1);
    }
    echo stream_socket_get_name($server, false), "\n";
    fflush(STDOUT);

    while (($client = @stream_socket_accept($server, 15)) !== false) {
        stream_set_timeout($client, 2);
        $request = fgets($client);
        while (($header = fgets($client)) !== false && trim($header) !== '') {
        }

        $path = is_string($request) ? parse_url(explode(' ', $request)[1] ?? '', PHP_URL_PATH) : '';
        if (is_string($path) && preg_match('~^/mjpg/(?:Cam%20One|@index)/video\.mjpg$~', $path) === 1) {
            fwrite($client, "HTTP/1.1 200 OK\r\nContent-Type: multipart/x-mixed-replace; boundary=frame\r\nConnection: close\r\n\r\n--frame\r\n");
        } else {
            fwrite($client, "HTTP/1.1 503 Service Unavailable\r\nContent-Length: 0\r\nConnection: close\r\n\r\n");
        }
        fclose($client);
    }
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST' || $_SERVER['REQUEST_URI'] !== '/json') {
    http_response_code(404);
    return;
}

header('Content-Type: application/json');
$request = json_decode(file_get_contents('php://input'), true, 512, JSON_THROW_ON_ERROR);
$session = $request['session'] ?? '';
$command = $request['cmd'] ?? '';
$success = ['result' => 'success'];
$failure = ['result' => 'fail'];
$fixtureSession = 'fixture-session';

if ($command === 'login') {
    if ($session === '') {
        $response = $failure + ['session' => $fixtureSession];
    } elseif ($session === $fixtureSession && ($request['response'] ?? '') === md5('fixture-user:fixture-session:fixture-password')) {
        $response = $success + ['session' => $fixtureSession];
    } else {
        $response = $failure;
    }
} elseif ($session !== $fixtureSession || ($_COOKIE['PHPSESSID'] ?? '') !== $fixtureSession) {
    $response = $failure;
} else {
    switch ($command) {
        case 'camlist':
            $response = $success + ['data' => [
                ['optionValue' => 'Front.1', 'optionDisplay' => 'Eingang Süd', 'isRecording' => true, 'isNoSignal' => true],
                ['optionValue' => 'Front.1', 'optionDisplay' => 'Eingang Süd', 'isRecording' => true, 'isNoSignal' => true],
                ['optionValue' => 'Front.10', 'optionDisplay' => 'Eingang Nord', 'isRecording' => false, 'isNoSignal' => false],
                ['optionValue' => 'Other', 'optionDisplay' => 'Garage', 'isEnabled' => false, 'isNoSignal' => true],
                ['optionValue' => 'index', 'optionDisplay' => '+All cameras', 'isNoSignal' => true],
                ['optionValue' => 'Overview', 'optionDisplay' => 'Overview', 'group' => ['Front.1'], 'isNoSignal' => true]
            ]];
            break;
        case 'status':
            $response = $success + ['data' => [
                'profile'  => $request['profile'] ?? 1,
                'cpu'      => 36,
                'ram'      => 64 * 1024 * 1024,
                'uptime'   => '00:17:32',
                'schedule' => 'Test',
                'warnings' => '3',
                'disks'    => [
                    ['disk' => 'Test A', 'allocated' => 3072, 'used' => 512, 'free' => 1536, 'total' => 4096],
                    ['disk' => 'Test B', 'allocated' => 1024, 'used' => 0, 'free' => 4096, 'total' => 4096],
                    ['disk' => 'Invalid', 'allocated' => 512, 'used' => 0, 'free' => 'unknown', 'total' => 1024]
                ]
            ]];
            break;
        case 'cliplist':
        case 'alertlist':
        case 'log':
            $response = $success + ['data' => [$command]];
            break;
        case 'sysconfig':
        case 'camconfig':
            unset($request['cmd'], $request['session']);
            $response = $success + ['data' => $request];
            break;
        case 'ptz':
            $response = ($request['updown'] ?? null) === 1 ? $success : $failure;
            break;
        case 'trigger':
        case 'logout':
            $response = $success;
            break;
        case 'http-error':
            http_response_code(503);
            $response = $failure;
            break;
        case 'invalid-json':
            echo '<html>';
            return;
        case 'timeout':
            usleep(1_500_000);
            $response = $success;
            break;
        default:
            $response = $failure;
            break;
    }
}

echo json_encode($response, JSON_THROW_ON_ERROR);
