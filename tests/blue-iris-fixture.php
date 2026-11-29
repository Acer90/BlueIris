<?php

declare(strict_types=1);

function snapshotFixtureImage(string $label): string
{
    $jpeg = base64_decode('/9j/4AAQSkZJRgABAQAAAQABAAD/2wBDAAgGBgcGBQgHBwcJCQgKDBQNDAsLDBkSEw8UHRofHh0aHBwgJC4nICIsIxwcKDcpLDAxNDQ0Hyc5PTgyPC4zNDL/wAALCAABAAEBAREA/8QAFAABAAAAAAAAAAAAAAAAAAAACP/EABQQAQAAAAAAAAAAAAAAAAAAAAD/2gAIAQEAAD8AP7//2Q==', true);
    // A JPEG comment identifies the synthetic frame while keeping it decodable.
    return substr($jpeg, 0, 2) . "\xFF\xFE" . pack('n', strlen($label) + 2) . $label . substr($jpeg, 2);
}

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
        $headers = [];
        while (($header = fgets($client)) !== false && trim($header) !== '') {
            [$key, $value] = explode(':', $header, 2);
            $headers[strtolower($key)] = trim($value);
        }

        $target = is_string($request) ? (explode(' ', $request)[1] ?? '') : '';
        $path = parse_url($target, PHP_URL_PATH);
        if (is_string($path) && preg_match('~^/mjpg/(?:Cam%20One|@index)/video\.mjpg$~', $path) === 1) {
            fwrite($client, "HTTP/1.1 200 OK\r\nContent-Type: multipart/x-mixed-replace; boundary=frame\r\nConnection: close\r\n\r\n--frame\r\n");
        } elseif ($target === '/json' && (int) ($headers['content-length'] ?? 0) > 0) {
            $data = json_decode(stream_get_contents($client, (int) $headers['content-length']), true, 512, JSON_THROW_ON_ERROR);
            $response = ['result' => 'fail'];
            if ($data === ['cmd' => 'login']) {
                $response['session'] = 'fixture-session';
            } elseif (($data['session'] ?? '') === 'fixture-session' && ($headers['cookie'] ?? '') === 'PHPSESSID=fixture-session') {
                if (($data['cmd'] ?? '') === 'login' && ($data['response'] ?? '') === md5('fixture-user:fixture-session:fixture-password')) {
                    $response = ['result' => 'success', 'session' => 'fixture-session'];
                } elseif (($data['cmd'] ?? '') === 'camlist') {
                    $response = ['result' => 'success', 'data' => [['optionValue' => 'Cam One']]];
                }
            }
            $body = json_encode($response, JSON_THROW_ON_ERROR);
            fwrite($client, "HTTP/1.1 200 OK\r\nContent-Type: application/json\r\nContent-Length: " . strlen($body) . "\r\nConnection: close\r\n\r\n" . $body);
        } elseif ($target === '/image/Cam%20One?cache=1' && ($headers['cookie'] ?? '') === 'PHPSESSID=fixture-session') {
            $body = snapshotFixtureImage('TLS image');
            fwrite($client, "HTTP/1.1 200 OK\r\nContent-Type: image/jpeg\r\nContent-Length: " . strlen($body) . "\r\nConnection: close\r\n\r\n" . $body);
        } else {
            fwrite($client, "HTTP/1.1 503 Service Unavailable\r\nContent-Length: 0\r\nConnection: close\r\n\r\n");
        }
        fclose($client);
    }
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'GET' && $_SERVER['REQUEST_URI'] === '/alerts/%4090001.bvr' && ($_COOKIE['PHPSESSID'] ?? '') === 'fixture-session') {
    header('Content-Type: image/jpeg');
    echo hex2bin('ffd8ffc0000b080001000101011100ffd9');
    return;
}

$profileStateFile = getenv('BLUEIRIS_PROFILE_FIXTURE_STATE');
$profileState = $profileStateFile && is_file($profileStateFile)
    ? json_decode(file_get_contents($profileStateFile), true, 512, JSON_THROW_ON_ERROR)
    : ['profile' => 1, 'lock' => 0, 'writes' => 0];
if ($_SERVER['REQUEST_METHOD'] === 'GET' && str_starts_with($_SERVER['REQUEST_URI'], '/image/')) {
    if (($_COOKIE['PHPSESSID'] ?? '') !== 'fixture-session' || ($_GET['cache'] ?? '') !== '1'
        || !in_array($_SERVER['REQUEST_URI'], ['/image/Front.1?cache=1', '/image/Front.10?cache=1', '/image/Room%20%26%20Door?cache=1'], true)) {
        http_response_code(403);
        return;
    }
    $fixtureImage = snapshotFixtureImage($_SERVER['REQUEST_URI'] . ' frame ' . ($profileState['snapshotFrame'] ?? 1));
    header('Content-Type: image/jpeg');
    echo match ($profileState['snapshotResponse'] ?? '') {
        'html'      => '<html>Fixture login</html>',
        'truncated' => substr($fixtureImage, 0, -2),
        default     => $fixtureImage
    };
    return;
}
if ($_SERVER['REQUEST_METHOD'] === 'GET' && parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH) === '/admin') {
    if (($_COOKIE['PHPSESSID'] ?? '') !== 'fixture-session' || !$profileStateFile
        || !preg_match('/^[0-7]$/D', $_GET['profile'] ?? '') || !preg_match('/^[0-2]$/D', $_GET['lock'] ?? '')) {
        http_response_code(403);
        return;
    }
    ++$profileState['writes'];
    if ((int) $_GET['profile'] !== 7) {
        $profileState['lock'] = [0, 2, 1][(int) $_GET['lock']];
        $profileState['profile'] = $profileState['lock'] === 0 ? 1 : (int) $_GET['profile'];
    }
    file_put_contents($profileStateFile, json_encode($profileState, JSON_THROW_ON_ERROR));
    return;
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
        $response = $success + ['session' => $fixtureSession, 'data' => [
            'admin' => $profileState['admin'] ?? true, 'profiles' => ['Inactive', 'Day', 'Night', 'Vacation', '', '', '', 'Rejected']
        ]];
    } else {
        $response = $failure;
    }
} elseif ($session !== $fixtureSession || ($_COOKIE['PHPSESSID'] ?? '') !== $fixtureSession) {
    $response = $failure;
} else {
    switch ($command) {
        case 'camlist':
            $cameraState = $profileState['camera'] ?? [];
            $pause = $cameraState['pause'] ?? 0;
            $front = ['optionValue' => 'Front.1', 'optionDisplay' => 'Eingang Süd', 'isRecording' => true, 'isNoSignal' => true,
                'admin'             => $profileState['admin'] ?? true, 'pause' => $pause, 'isPaused' => $pause !== 0, 'isManRec' => $cameraState['isManRec'] ?? false];
            $response = $success + ['data' => [
                $front,
                $front,
                ['optionValue' => 'Front.10', 'optionDisplay' => 'Eingang Nord', 'isRecording' => false, 'isNoSignal' => false],
                ['optionValue' => 'Room & Door', 'optionDisplay' => 'Room and door', 'isNoSignal' => false],
                ['optionValue' => 'Other', 'optionDisplay' => 'Garage', 'isEnabled' => false, 'isNoSignal' => true],
                ['optionValue' => 'index', 'optionDisplay' => '+All cameras', 'isNoSignal' => true],
                ['optionValue' => 'Overview', 'optionDisplay' => 'Overview', 'group' => ['Front.1'], 'isNoSignal' => true,
                    'admin'    => true, 'pause' => 0, 'isManRec' => false]
            ]];
            break;
        case 'status':
            $response = $success + ['data' => [
                'profile'  => $request['profile'] ?? $profileState['profile'],
                'lock'     => (string) $profileState['lock'],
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
        case 'alertlist':
            if (isset($request['enddate'])) {
                $now = time();
                $latest = ['camera' => 'Front.1', 'date' => $now - 10, 'path' => '@90001.bvr', 'clip' => '@70001.bvr', 'offset' => 2500, 'memo' => 'person:92% <tag>'];
                $other = ['camera' => 'Front.10', 'date' => $now - 5, 'path' => '@90100.bvr', 'memo' => 'other camera'];
                if (($request['camera'] ?? '') === 'Front.10') {
                    $response = $success + ['data' => [$other]];
                    break;
                }
                $response = $success + ['data' => [
                    ['camera' => 'Front.1', 'date' => $now - 120, 'path' => '@90004.bvr', 'memo' => 'old alarm'],
                    $latest,
                    $other,
                    ['camera' => 'Front.1', 'date' => $now - 40, 'clip' => '@70003.bvr', 'offset' => 500, 'memo' => ''],
                    $latest,
                    ['camera' => 'Front.1', 'date' => $now - 25, 'path' => '@90002.bvr', 'clip' => '//example.invalid', 'memo' => 'vehicle']
                ]];
                if (($request['camera'] ?? '') === 'index') {
                    unset($response['data'][2]);
                    $response['data'] = array_pad(array_values($response['data']), 2048, $latest);
                }
                break;
            }
            // The existing AlertList method returns the original payload.
            $response = $success + ['data' => [$command]];
            break;
        case 'cliplist':
        case 'log':
            $response = $success + ['data' => [$command]];
            break;
        case 'camconfig':
            if ($profileStateFile && ($request['camera'] ?? '') === 'Overview' && (isset($request['pause']) || isset($request['manrec']))) {
                $profileState['groupWrite'] = true;
                file_put_contents($profileStateFile, json_encode($profileState, JSON_THROW_ON_ERROR));
                $response = $failure;
                break;
            }
            if ($profileStateFile && ($request['camera'] ?? '') === 'Front.1' && (isset($request['pause']) || isset($request['manrec']))) {
                $cameraState = $profileState['camera'] ?? ['pause' => 0, 'isManRec' => false, 'writes' => []];
                unset($request['cmd'], $request['session']);
                $cameraState['writes'][] = $request;
                if (($request['pause'] ?? null) === 10 && $cameraState['pause'] >= 0) {
                    $cameraState['pause'] += 900;
                } elseif (in_array($request['pause'] ?? null, [-1, 0], true)) {
                    $cameraState['pause'] = $request['pause'];
                }
                if (is_bool($request['manrec'] ?? null) && !($profileState['ignoreManRec'] ?? false)) {
                    $cameraState['isManRec'] = $request['manrec'];
                }
                $profileState['camera'] = $cameraState;
                file_put_contents($profileStateFile, json_encode($profileState, JSON_THROW_ON_ERROR));
                $response = $success + ['data' => ['pause' => $cameraState['pause']]];
                break;
            }
            // The legacy CamConfig method exposes the response data unchanged.
            // Fall through to the generic fixture response.
            // No break. Add additional comment above this line if intentional
        case 'sysconfig':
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
