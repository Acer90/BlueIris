<?php

declare(strict_types=1);

require_once __DIR__ . '/../libs/DataMessage.php';
require_once __DIR__ . '/../libs/TlsTrust.php';
require_once __DIR__ . '/../libs/RecentAlerts.php';
require_once __DIR__ . '/../libs/AlarmEvent.php';

use BlueIris\AlarmEvent;
use BlueIris\DataMessage;
use BlueIris\RecentAlerts;
use BlueIris\TlsTrust;

class BlueIrisGateway extends IPSModule
{
    private const MAX_CERTIFICATE_FILE_SIZE = 64 * 1024;
    private const MAX_SNAPSHOT_BYTES = 8 * 1024 * 1024;

    public function Create()
    {
        parent::Create();

        $this->RegisterPropertyString('IPAddress', '');
        $this->RegisterPropertyInteger('Port', 81);
        $this->RegisterPropertyString('Protocol', 'http');
        $this->RegisterPropertyString('TlsCertificate', '');
        $this->RegisterPropertyInteger('Timeout', 3);
        $this->RegisterPropertyInteger('Interval', 10);
        $this->RegisterPropertyString('Username', 'admin');
        $this->RegisterPropertyString('Password', '');
        $this->RegisterPropertyString('AlarmWebhookToken', '');
        $this->RegisterPropertyBoolean('Debug', false);

        $this->RegisterTimer('SyncData', 0, 'BlueIrisGateway_SyncData($_IPS[\'TARGET\']);');
    }

    public function ApplyChanges()
    {
        parent::ApplyChanges();
        $this->SetBuffer('BlueIrisSession', '');
        if ($this->GetAlarmWebhookToken() !== '') {
            $this->ConfigureAlarmWebhookScript();
        }
        if ($this->GetBaseURL() === null) {
            $this->SetTimerInterval('SyncData', 0);
            return;
        }
        if (!TlsTrust::isValid($this->GetTlsCertificate())) {
            $this->Fail(206, 'Das hinterlegte PEM-Zertifikat ist ungültig oder wird von der PHP-Laufzeit nicht unterstützt.');
            $this->SetTimerInterval('SyncData', 0);
            return;
        }

        $this->SetStatus(106);
        $this->SetTimerInterval('SyncData', max(0, $this->ReadPropertyInteger('Interval')) * 1000);
    }

    public function GetConfigurationForm(): string
    {
        $form = json_decode(file_get_contents(__DIR__ . '/form.json'), true, 512, JSON_THROW_ON_ERROR);
        $certificate = trim($this->ReadPropertyString('TlsCertificate'));
        if ($certificate !== '') {
            foreach ($form['elements'] as $index => $field) {
                if (($field['name'] ?? '') === 'TlsCertificateStatus') {
                    $form['elements'][$index]['caption'] = TlsTrust::isValid($certificate)
                        ? 'PEM certificate stored for HTTPS'
                        : 'Stored PEM certificate is invalid or unsupported';
                    break;
                }
            }
        }
        return json_encode($form, JSON_THROW_ON_ERROR);
    }

    public function ProcessAlarmWebhook(string $method = '', string $signature = '', string $encodedBody = ''): int
    {
        $configuredToken = $this->GetAlarmWebhookToken();
        if ($configuredToken === '') {
            return 404;
        }
        if ($method !== 'POST') {
            return 405;
        }
        // The module has no HTTP request context. Authenticate the forwarded payload without receiving the raw token.
        if (!hash_equals(hash_hmac('sha256', $method . "\n" . $encodedBody, $configuredToken), $signature)) {
            return 403;
        }

        if (strlen($encodedBody) > 4 * intdiv(AlarmEvent::MAX_BODY_BYTES + 3, 3)) {
            return 413;
        }
        $body = base64_decode($encodedBody, true);
        if ($body === false) {
            return 400;
        }
        if (strlen($body) > AlarmEvent::MAX_BODY_BYTES) {
            return 413;
        }
        $event = AlarmEvent::fromWebhook($body);
        if ($event === null) {
            return 422;
        }

        $responses = $this->SendDataToChildren(DataMessage::encode(DataMessage::CAMERA_UPDATE, [
            'cmd' => 'AlarmEvent', 'sname' => $event['camera'], 'payload' => $event
        ]));
        if (is_array($responses) && in_array('alarm-retry', $responses, true)) {
            return 503;
        }
        return is_array($responses) && in_array('alarm-accepted', $responses, true) ? 204 : 404;
    }

    /** Imports the base64 payload from SelectFile and returns the popup's error message. */
    public function ImportTlsCertificate(string $file): string
    {
        if ($file === '') {
            return $this->Translate('Select a public PEM certificate file.');
        }
        if (strlen($file) > 4 * intdiv(self::MAX_CERTIFICATE_FILE_SIZE + 2, 3)) {
            return $this->Translate('The certificate file exceeds 64 KiB.');
        }
        $decoded = base64_decode($file, true);
        if ($decoded === false) {
            return $this->Translate('The file must contain only public PEM certificates supported by this PHP runtime.');
        }
        if (strlen($decoded) > self::MAX_CERTIFICATE_FILE_SIZE) {
            return $this->Translate('The certificate file exceeds 64 KiB.');
        }
        if (strncmp($decoded, "\xEF\xBB\xBF", 3) === 0) {
            $decoded = substr($decoded, 3);
        }
        $certificate = trim($decoded);
        if ($certificate === '' || !TlsTrust::isValid($certificate)) {
            return $this->Translate('The file must contain only public PEM certificates supported by this PHP runtime.');
        }
        if (IPS_HasChanges($this->InstanceID)) {
            return $this->Translate('Apply or discard pending gateway changes before importing.');
        }

        $previous = $this->ReadPropertyString('TlsCertificate');
        if ($certificate === $previous) {
            return '';
        }
        if (IPS_SetProperty($this->InstanceID, 'TlsCertificate', $certificate) === false) {
            return $this->Translate('The PEM certificate could not be saved.');
        }
        if (IPS_ApplyChanges($this->InstanceID) === false) {
            IPS_SetProperty($this->InstanceID, 'TlsCertificate', $previous);
            return $this->Translate('The PEM certificate could not be saved.');
        }

        $this->ReloadForm();
        return '';
    }

    public function ForwardData($JSONString)
    {
        $message = DataMessage::decode(
            $JSONString,
            DataMessage::CAMERA_REQUEST,
            DataMessage::SYSTEM_REQUEST,
            DataMessage::CONFIGURATOR_REQUEST
        );
        $data = $message['data'] ?? [];
        if (!is_array($data)) {
            return null;
        }

        switch ($message['cmd'] ?? null) {
            case 'GetLink':
                $certificate = $this->GetTlsCertificate();
                $link = [
                    'link' => $this->GetBaseURL(),
                    'user' => $this->ReadPropertyString('Username'),
                    'pw'   => $this->ReadPropertyString('Password')
                ];
                if (!TlsTrust::isValid($certificate)) {
                    $link['link'] = null;
                } elseif ($certificate !== '' && $link['link'] !== null) {
                    $link['tlsCertificate'] = $certificate;
                }
                return json_encode($link);
            case 'CamConfig':
                return $this->SendCommand('camconfig', $data);
            case 'GetSnapshot':
                return (json_decode($JSONString, true)['DataID'] ?? null) === DataMessage::CAMERA_REQUEST
                    ? $this->ReadSnapshot($data['camera'] ?? null)
                    : null;
            case 'SetCameraControl':
                return (json_decode($JSONString, true)['DataID'] ?? null) === DataMessage::CAMERA_REQUEST
                    ? json_encode($this->ChangeCameraControl($data), JSON_THROW_ON_ERROR)
                    : null;
            case 'AlertList':
                return $this->SendCommand('alertlist', $data);
            case 'ClipList':
                return $this->SendCommand('cliplist', $data);
            case 'PTZ':
                return $this->SendCommand('ptz', $data);
            case 'Trigger':
                return $this->SendCommand('trigger', $data);
            case 'Status':
                return $this->SendCommand('status', $data);
            case 'SetProfileMode':
                return (json_decode($JSONString, true)['DataID'] ?? null) === DataMessage::SYSTEM_REQUEST
                    ? json_encode($this->ChangeProfileMode($data), JSON_THROW_ON_ERROR)
                    : null;
            case 'Log':
                return $this->SendCommand('log', $data);
            case 'SysConfig':
                return $this->SendCommand('sysconfig', $data);
        }

        return null;
    }

    public function SendJSONData(string $cmd, string $json_string)
    {
        $session = $this->Login();
        if ($session === 'ERROR') {
            return null;
        }

        $data = json_decode($json_string, true);
        $response = $this->Request($cmd, is_array($data) ? $data : [], $session);
        return $response['raw'] ?? '{}';
    }

    public function Login()
    {
        $session = $this->GetBuffer('BlueIrisSession');
        if ($session !== '') {
            $response = $this->Authenticate($session);
            if ($response === null) {
                return 'ERROR';
            }
            if ($response['result'] === 'success') {
                return $this->SaveSession($response);
            }
            $this->SetBuffer('BlueIrisSession', '');
        }

        $challenge = $this->Request('login');
        if ($challenge === null) {
            return 'ERROR';
        }
        $session = $challenge['body']['session'] ?? null;
        if (!is_string($session) || $session === '') {
            $this->Fail(203, 'Blue Iris hat keine Sitzungskennung geliefert.');
            return 'ERROR';
        }

        $response = $this->Authenticate($session);
        if ($response === null) {
            return 'ERROR';
        }
        if ($response['result'] !== 'success') {
            $this->Fail(205, 'Blue Iris hat die Anmeldung abgelehnt.');
            return 'ERROR';
        }

        return $this->SaveSession($response);
    }

    public function Logout(?string $session = null)
    {
        if ($session === null) {
            $this->Fail(203, 'Abmeldung ohne Sitzungskennung.');
            return 'ERROR';
        }

        $response = $this->Request('logout', [], $session);
        if ($response === null) {
            return 'ERROR';
        }
        if ($response['body']['result'] !== 'success') {
            return false;
        }

        if ($session === $this->GetBuffer('BlueIrisSession')) {
            $this->SetBuffer('BlueIrisSession', '');
        }

        return true;
    }

    public function CamList(?string $session = null)
    {
        if ($session === null) {
            $this->Fail(203, 'Kameraliste ohne Sitzungskennung angefordert.');
            return 'ERROR';
        }

        return $this->ReadCameraList($session) ?? [];
    }

    public function SyncData()
    {
        $session = $this->Login();
        if ($session === 'ERROR') {
            return;
        }

        $cameras = $this->ReadCameraList($session);
        if ($cameras !== null) {
            $configuratorCameras = [];
            $camerasWithoutSignal = [];
            $cameraSignalKnown = true;
            foreach ($cameras as $camera) {
                $shortName = $camera['optionValue'] ?? null;
                if (!is_string($shortName) || $shortName === '') {
                    $cameraSignalKnown = false;
                    continue;
                }

                $configuratorCameras[] = [
                    'name'      => $camera['optionDisplay'] ?? $shortName,
                    'shortName' => $shortName,
                    'ptz'       => (bool) ($camera['ptz'] ?? false)
                ];

                $cameraKey = strtolower($shortName);
                $isGroup = $cameraKey === 'index' || str_starts_with($shortName, '@') || is_array($camera['group'] ?? null);
                if (!$isGroup && !in_array($camera['isEnabled'] ?? null, [false, 0, '0'], true)) {
                    $noSignal = $camera['isNoSignal'] ?? null;
                    if (in_array($noSignal, [true, 1, '1'], true)) {
                        $name = $camera['optionDisplay'] ?? null;
                        $camerasWithoutSignal[$cameraKey] = is_string($name) && trim($name) !== '' ? trim($name) : $shortName;
                    } elseif (!in_array($noSignal, [false, 0, '0'], true)) {
                        $cameraSignalKnown = false;
                    }
                }

                $this->SendDataToChildren(DataMessage::encode(DataMessage::CAMERA_UPDATE, [
                    'sname'   => $shortName,
                    'cmd'     => 'CamList',
                    'payload' => $camera
                ]));
            }

            $this->SendDataToChildren(DataMessage::encode(DataMessage::CONFIGURATOR_UPDATE, [
                'cmd'     => 'CamList',
                'payload' => $configuratorCameras
            ]));

            if ($cameraSignalKnown) {
                $this->SendDataToChildren(DataMessage::encode(DataMessage::SYSTEM_UPDATE, [
                    'cmd'     => 'CameraSignal',
                    'payload' => array_values($camerasWithoutSignal)
                ]));
            }
        }

        $profileLock = 'BlueIris.Profile.' . $this->InstanceID;
        if (IPS_SemaphoreEnter($profileLock, 0)) {
            try {
                $status = $this->ReadSystemStatus($session);
            } finally {
                IPS_SemaphoreLeave($profileLock);
            }
            if ($status !== null) {
                $this->SendDataToChildren(DataMessage::encode(DataMessage::SYSTEM_UPDATE, ['cmd' => 'Status', 'payload' => $status]));
            }
        }
        if ($cameras !== null) {
            $this->SyncRecentAlerts($cameras, $session);
        }
    }

    private function ConfigureAlarmWebhookScript(): void
    {
        $script = <<<'PHP'
            <?php
            if (($_IPS['SENDER'] ?? '') !== 'WebHook') {
                return;
            }
            header('Cache-Control: no-store');
            $method = $_SERVER['REQUEST_METHOD'] ?? '';
            $body = file_get_contents('php://input', false, null, 0, BODY_LIMIT);
            if ($body === false) {
                http_response_code(400);
                return;
            }
            $encoded = base64_encode($body);
            $signature = hash_hmac('sha256', $method . "\n" . $encoded, $_SERVER['HTTP_X_BLUEIRIS_EVENT_TOKEN'] ?? '');
            $status = BlueIrisGateway_ProcessAlarmWebhook(IPS_GetParent($_IPS['SELF']), $method, $signature, $encoded);
            if ($status === 405) {
                header('Allow: POST');
            }
            http_response_code($status);
            PHP;
        $script = str_replace('BODY_LIMIT', (string) (AlarmEvent::MAX_BODY_BYTES + 1), $script);

        $id = @IPS_GetObjectIDByIdent('AlarmWebhook', $this->InstanceID);
        if ($id === false) {
            $this->RegisterScript('AlarmWebhook', $this->Translate('Blue Iris alarm webhook'), $script, 0);
            return;
        }
        if (!IPS_ScriptExists($id)) {
            return;
        }

        // Replace only the previously generated script and keep the registered hook target ID.
        $legacy = <<<'PHP'
            <?php
            if (($_IPS['SENDER'] ?? '') === 'WebHook') {
                BlueIrisGateway_ProcessAlarmWebhook(IPS_GetParent($_IPS['SELF']));
            }
            PHP;
        if (str_replace("\r\n", "\n", trim((string) IPS_GetScriptContent($id))) === $legacy) {
            IPS_SetScriptContent($id, $script);
        }
    }

    private function GetAlarmWebhookToken(): string
    {
        $token = $this->ReadPropertyString('AlarmWebhookToken');
        return preg_match('/^[A-Za-z0-9_-]{32,128}$/D', $token) === 1 ? $token : '';
    }

    private function ReadSystemStatus(string $session): ?array
    {
        $body = $this->Request('status', [], $session)['body'] ?? null;
        if (($body['result'] ?? null) !== 'success' || !is_array($body['data'] ?? null)) {
            return null;
        }
        $status = $body['data'];
        $status['profileNames'] = json_decode($this->GetBuffer('ProfileNames'), true) ?? [];
        $status['profileSampleTime'] = microtime(true);
        return $status;
    }

    private function ChangeProfileMode(array $data): array
    {
        // The explicit /admin lock values differ from the values returned by JSON status.
        $lockValues = [0 => 0, 1 => 2, 2 => 1];
        $mode = $data['mode'] ?? null;
        $profile = $data['profile'] ?? null;
        $lock = 'BlueIris.Profile.' . $this->InstanceID;
        $failed = ['confirmed' => false];
        if (!is_int($mode) || !isset($lockValues[$mode]) || ($profile !== null && (!is_int($profile) || $profile < 0 || $profile > 7))
            || !IPS_SemaphoreEnter($lock, 1000)) {
            return $failed;
        }
        try {
            $session = $this->Login();
            if ($session === 'ERROR' || $this->GetBuffer('ProfileAdmin') !== '1') {
                return $failed;
            }
            $before = $this->ReadSystemStatus($session);
            $active = $before['profile'] ?? null;
            $reportedMode = $before['lock'] ?? null;
            if (!in_array($active, [0, 1, 2, 3, 4, 5, 6, 7, '0', '1', '2', '3', '4', '5', '6', '7'], true)
                || !in_array($reportedMode, [0, 1, 2, '0', '1', '2'], true)) {
                return $failed;
            }
            $target = $mode === 0 ? (int) $active : ($profile ?? (int) $active);
            $matches = static fn (array $state): bool => in_array($state['lock'] ?? null, [$mode, (string) $mode], true)
                && ($mode === 0 || in_array($state['profile'] ?? null, [$target, (string) $target], true));
            $profileKeys = array_flip(['profile', 'lock', 'profileNames', 'profileSampleTime']);
            if ($matches($before)) {
                return ['confirmed' => true, 'state' => array_intersect_key($before, $profileKeys)];
            }

            $base = $this->GetBaseURL();
            if ($base === null || !function_exists('curl_init')) {
                return $failed;
            }
            $curl = curl_init($base . '/admin?' . http_build_query(['profile' => $target, 'lock' => $lockValues[$mode]]));
            if ($curl === false) {
                return $failed;
            }
            $timeout = max(1, $this->ReadPropertyInteger('Timeout'));
            curl_setopt_array($curl, [
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_COOKIE         => 'PHPSESSID=' . $session,
                CURLOPT_CONNECTTIMEOUT => $timeout,
                CURLOPT_TIMEOUT        => $timeout,
                CURLOPT_FOLLOWLOCATION => false,
                CURLOPT_SSL_VERIFYPEER => true,
                CURLOPT_SSL_VERIFYHOST => 2
            ]);
            if (!TlsTrust::configure($curl, $this->GetTlsCertificate())) {
                return $failed;
            }
            // A timeout leaves the outcome unknown. Read it back without repeating the command.
            curl_exec($curl);
            $after = $this->ReadSystemStatus($session);
            return $after === null ? $failed : ['confirmed' => $matches($after), 'state' => array_intersect_key($after, $profileKeys)];
        } finally {
            IPS_SemaphoreLeave($lock);
        }
    }

    private function SyncRecentAlerts(array $cameras, string $session): void
    {
        $now = time();
        if ($now - (int) $this->GetBuffer('RecentAlertsPoll') < 60) {
            return;
        }

        $known = [];
        foreach ($cameras as $camera) {
            $shortName = $camera['optionValue'] ?? null;
            if (is_string($shortName) && $shortName !== '' && strtolower($shortName) !== 'index'
                && !str_starts_with($shortName, '@') && !is_array($camera['group'] ?? null)) {
                $known[strtolower($shortName)] = $shortName;
            }
        }
        $viewers = [];
        foreach (IPS_GetInstanceListByModuleID('{5308D185-A3D2-42D0-B6CE-E9D3080CE184}') as $cameraID) {
            if (IPS_GetInstance($cameraID)['ConnectionID'] !== $this->InstanceID) {
                continue;
            }
            $config = json_decode(IPS_GetConfiguration($cameraID), true);
            if (($config['ShowRecentAlerts'] ?? false) !== true || !is_string($config['ShortName'] ?? null)) {
                continue;
            }
            $key = strtolower($config['ShortName']);
            $variable = @IPS_GetObjectIDByIdent('RecentAlerts', $cameraID);
            if (isset($known[$key]) && $variable !== false) {
                $viewers[$key][] = $variable;
            }
        }

        $base = $this->GetBaseURL();
        if ($viewers === [] || $base === null || !IPS_SemaphoreEnter('BlueIris.RecentAlerts.' . $this->InstanceID, 0)) {
            return;
        }

        try {
            if ($now - (int) $this->GetBuffer('RecentAlertsPoll') < 60) {
                return;
            }
            $this->SetBuffer('RecentAlertsPoll', (string) $now);
            $start = $now - RecentAlerts::LOOKBACK;
            $camera = count($viewers) === 1 ? $known[array_key_first($viewers)] : 'index';
            $list = $this->ReadRecentAlertList($camera, $start, $now, $session);
            if ($list === null) {
                return;
            }

            $deadline = microtime(true) + 6;
            $snapshots = [];
            $previous = json_decode($this->GetBuffer('RecentAlertSnapshots'), true) ?? [];
            $selected = RecentAlerts::select($list, array_keys($viewers), $start, $now);
            foreach ($selected as $key => $alerts) {
                if ($camera === 'index' && count($list) >= 2048 && count($alerts) < RecentAlerts::MAX_PER_CAMERA) {
                    // A busy camera can fill the server's combined list before quieter cameras appear.
                    $ownAlerts = microtime(true) < $deadline ? $this->ReadRecentAlertList($known[$key], $start, $now, $session) : null;
                    if ($ownAlerts === null) {
                        continue;
                    }
                    $alerts = RecentAlerts::select($ownAlerts, [$key], $start, $now)[$key];
                }
                $signature = hash('sha256', json_encode([$base, $viewers[$key], $alerts], JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE));
                if (($previous[$key] ?? null) === $signature && !in_array('', array_map('GetValue', $viewers[$key]), true)) {
                    $snapshots[$key] = $signature;
                    continue;
                }
                $complete = true;
                foreach ($alerts as &$alert) {
                    $alert['link'] = $alert['record'] === null ? '' : $base . '/ui3.htm?rec=' . $alert['record'];
                    $alert['preview'] = '';
                    if ($alert['path'] !== null) {
                        $remaining = (int) (($deadline - microtime(true)) * 1000);
                        if ($remaining > 0) {
                            $url = $base . '/alerts/' . rawurlencode($alert['path']);
                            $alert['preview'] = base64_encode($this->ReadJpeg($url, $session, min(1500, $remaining), 65536));
                        }
                        $complete = $complete && $alert['preview'] !== '';
                    }
                    unset($alert['path'], $alert['record']);
                }
                unset($alert);
                $this->SendDataToChildren(DataMessage::encode(DataMessage::CAMERA_UPDATE, [
                    'cmd' => 'RecentAlerts', 'sname' => $known[$key], 'payload' => $alerts
                ]));
                if ($complete) {
                    $snapshots[$key] = $signature;
                }
            }
            $this->SetBuffer('RecentAlertSnapshots', json_encode($snapshots, JSON_THROW_ON_ERROR));
        } finally {
            IPS_SemaphoreLeave('BlueIris.RecentAlerts.' . $this->InstanceID);
        }
    }

    private function ReadRecentAlertList(string $camera, int $start, int $end, string $session): ?array
    {
        $body = $this->Request('alertlist', [
            'camera' => $camera, 'startdate' => $start, 'enddate' => $end, 'reset' => false
        ], $session, false)['body'] ?? null;
        $list = $body['data'] ?? null;
        return ($body['result'] ?? null) === 'success' && is_array($list) && array_is_list($list) ? $list : null;
    }

    private function ReadSnapshot($camera): string
    {
        if (!is_string($camera) || in_array($camera, ['', '.', '..'], true)
            || strcasecmp($camera, 'index') === 0 || str_starts_with($camera, '@')) {
            return '';
        }
        $session = $this->Login();
        $base = $this->GetBaseURL();
        if ($session === 'ERROR' || $base === null || $this->FindSingleCamera($session, $camera) === null) {
            return '';
        }

        $timeout = max(1, $this->ReadPropertyInteger('Timeout')) * 1000;
        $url = $base . '/image/' . rawurlencode($camera) . '?cache=1';
        $image = $this->ReadJpeg($url, $session, $timeout, self::MAX_SNAPSHOT_BYTES);
        return str_ends_with($image, "\xFF\xD9") ? base64_encode($image) : '';
    }

    private function ReadJpeg(string $url, string $session, int $timeout, int $maxBytes): string
    {
        $curl = curl_init($url);
        if ($curl === false) {
            return '';
        }
        $image = '';
        curl_setopt_array($curl, [
            CURLOPT_COOKIE            => 'PHPSESSID=' . $session,
            CURLOPT_CONNECTTIMEOUT_MS => $timeout,
            CURLOPT_TIMEOUT_MS        => $timeout,
            CURLOPT_FOLLOWLOCATION    => false,
            CURLOPT_SSL_VERIFYPEER    => true,
            CURLOPT_SSL_VERIFYHOST    => 2,
            CURLOPT_HTTPHEADER        => ['Accept: image/jpeg'],
            CURLOPT_WRITEFUNCTION     => static function ($handle, string $part) use (&$image, $maxBytes): int
            {
                if (strlen($image) + strlen($part) > $maxBytes) {
                    return 0;
                }
                $image .= $part;
                return strlen($part);
            }
        ]);
        if (!TlsTrust::configure($curl, $this->GetTlsCertificate()) || curl_exec($curl) === false
            || curl_getinfo($curl, CURLINFO_HTTP_CODE) !== 200
            || (@getimagesizefromstring($image)[2] ?? null) !== IMAGETYPE_JPEG) {
            return '';
        }
        return $image;
    }

    private function ReadCameraList(string $session): ?array
    {
        $response = $this->Request('camlist', [], $session);
        if (($response['body']['result'] ?? null) === 'success' && is_array($response['body']['data'] ?? null)) {
            return $response['body']['data'];
        }

        if ($response !== null) {
            $this->Fail(203, 'Blue Iris hat keine gültige Kameraliste geliefert.');
        }
        return null;
    }

    private function ChangeCameraControl(array $data): array
    {
        $camera = $data['camera'] ?? null;
        $timedPause = ($data['pause'] ?? null) === true;
        $manualRecording = $data['manualRecording'] ?? null;
        $failed = ['confirmed' => false];
        if (!is_string($camera) || $camera === '' || strcasecmp($camera, 'index') === 0 || str_starts_with($camera, '@')
            || $timedPause === is_bool($manualRecording)) {
            return $failed;
        }

        $lock = 'BlueIris.CameraControl.' . $this->InstanceID . '.' . strtolower($camera);
        if (!IPS_SemaphoreEnter($lock, 1000)) {
            return $failed;
        }

        try {
            $session = $this->Login();
            $before = $session !== 'ERROR' ? $this->ReadCameraControlState($session, $camera) : null;
            if ($before === null) {
                return $failed;
            }

            if ($timedPause) {
                if ($before['pause'] === null) {
                    return $failed;
                }
                if ($before['pause'] !== 0) {
                    return $failed + ['alreadyPaused' => true, 'state' => $before];
                }
                // Blue Iris code 10 adds 15 minutes to its timer. Send it only for an unpaused camera.
                $parameters = ['pause' => 10];
            } else {
                if ($before['isManRec'] === null) {
                    return $failed;
                }
                if ($before['isManRec'] === $manualRecording) {
                    return ['confirmed' => true, 'state' => $before];
                }
                $parameters = ['manrec' => $manualRecording];
            }

            // Read back even after a lost response. Repeating the additive pause could extend it.
            $this->Request('camconfig', ['camera' => $camera] + $parameters, $session);
            $after = $this->ReadCameraControlState($session, $camera);
            if ($after === null) {
                return $failed;
            }
            $confirmed = $timedPause
                ? ($after['pause'] ?? 0) > 0 && $after['pause'] <= 900
                : $after['isManRec'] === $manualRecording;
            return ['confirmed' => $confirmed, 'state' => $after];
        } finally {
            IPS_SemaphoreLeave($lock);
        }
    }

    private function FindSingleCamera(string $session, string $shortName): ?array
    {
        foreach ($this->ReadCameraList($session) ?? [] as $camera) {
            if (($camera['optionValue'] ?? null) === $shortName) {
                return is_array($camera['group'] ?? null) ? null : $camera;
            }
        }
        return null;
    }

    private function ReadCameraControlState(string $session, string $shortName): ?array
    {
        $camera = $this->FindSingleCamera($session, $shortName);
        if (!in_array($camera['admin'] ?? null, [true, 1, '1'], true)) {
            return null;
        }

        $pause = $camera['pause'] ?? null;
        $pause = is_int($pause) || is_string($pause)
            ? filter_var($pause, FILTER_VALIDATE_INT, ['options' => ['min_range' => -1], 'flags' => FILTER_NULL_ON_FAILURE])
            : null;
        $manual = $camera['isManRec'] ?? null;
        return [
            'pause'    => $pause,
            'isPaused' => $pause === null ? null : $pause !== 0,
            'isManRec' => in_array($manual, [true, false, 0, 1, '0', '1'], true) ? (bool) $manual : null
        ];
    }

    private function Authenticate(string $session): ?array
    {
        $username = $this->ReadPropertyString('Username');
        $password = $this->ReadPropertyString('Password');

        // Preserve the authentication behavior of existing installations.
        $credentials = preg_replace('/[^A-Za-z0-9. :-]/', '', "$username:$session:$password");
        $response = $this->Request('login', ['response' => md5($credentials)], $session);
        return $response['body'] ?? null;
    }

    private function SaveSession(array $response): string
    {
        $session = $response['session'] ?? null;
        if (!is_string($session) || $session === '') {
            $this->SetBuffer('BlueIrisSession', '');
            $this->Fail(203, 'Die Anmeldung lieferte keine gültige Sitzungskennung.');
            return 'ERROR';
        }

        $this->SetBuffer('BlueIrisSession', $session);
        $profiles = $response['data']['profiles'] ?? null;
        $names = [];
        if (is_array($profiles)) {
            foreach (range(0, 7) as $profile) {
                $name = $profiles[$profile] ?? null;
                if (is_string($name) && trim($name) !== '') {
                    $names[$profile] = trim($name);
                }
            }
        }
        $this->SetBuffer('ProfileNames', json_encode($names, JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE));
        $this->SetBuffer('ProfileAdmin', ($response['data']['admin'] ?? false) === true ? '1' : '0');
        $this->SetStatus(102);
        return $session;
    }

    private function SendCommand(string $command, array $data): string
    {
        $session = $this->Login();
        if ($session === 'ERROR') {
            return '{}';
        }

        $body = $this->Request($command, $data, $session)['body'] ?? null;
        if (($body['result'] ?? null) !== 'success') {
            return '{}';
        }

        if ($command === 'ptz' || $command === 'trigger') {
            return 'success';
        }

        return array_key_exists('data', $body) ? json_encode($body['data'], JSON_THROW_ON_ERROR) : '{}';
    }

    private function GetBaseURL(): ?string
    {
        $protocol = $this->ReadPropertyString('Protocol');
        $port = $this->ReadPropertyInteger('Port');
        if (!in_array($protocol, ['http', 'https'], true) || $port < 1 || $port > 65535) {
            $this->Fail(201, 'Protokoll oder Port ist ungültig.');
            return null;
        }

        $host = trim($this->ReadPropertyString('IPAddress'));
        if ($host === '' || trim($this->ReadPropertyString('Username')) === '') {
            $this->SetStatus(104);
            return null;
        }
        if (filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6) !== false) {
            $host = '[' . $host . ']';
        }

        return $protocol . '://' . $host . ':' . $port;
    }

    private function Request(string $command, array $data = [], ?string $session = null, bool $reportFailure = true): ?array
    {
        $request = ['cmd' => $command];
        if ($session !== null) {
            $request['session'] = $session;
        }
        unset($data['session']);

        if (!function_exists('curl_init')) {
            $this->Fail(203, 'Die PHP-Erweiterung cURL ist nicht verfügbar.');
            return null;
        }

        $baseURL = $this->GetBaseURL();
        if ($baseURL === null) {
            return null;
        }

        $timeout = max(1, $this->ReadPropertyInteger('Timeout'));
        $curl = curl_init($baseURL . '/json');
        if ($curl === false) {
            $this->Fail(203, 'Die Blue-Iris-Verbindung konnte nicht initialisiert werden.');
            return null;
        }

        $options = [
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => json_encode($request + $data, JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE),
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => $timeout,
            CURLOPT_TIMEOUT        => $timeout,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_HTTPHEADER     => ['Content-Type: application/json']
        ];
        if ($session !== null) {
            $options[CURLOPT_COOKIE] = 'PHPSESSID=' . $session;
        }
        curl_setopt_array($curl, $options);
        if (!TlsTrust::configure($curl, $this->GetTlsCertificate())) {
            if ($reportFailure) {
                $this->Fail(206, 'Das hinterlegte PEM-Zertifikat konnte nicht für die HTTPS-Verbindung aktiviert werden.');
            }
            return null;
        }

        $raw = curl_exec($curl);
        if ($raw === false) {
            if (!$reportFailure) {
                return null;
            }
            $transportError = curl_errno($curl);
            if (in_array($transportError, [CURLE_SSL_CACERT, CURLE_SSL_CACERT_BADFILE, CURLE_SSL_CERTPROBLEM], true)) {
                $this->Fail(206, 'Das HTTPS-Zertifikat von Blue Iris konnte nicht geprüft werden.');
            } elseif ($transportError === CURLE_SSL_CONNECT_ERROR) {
                $this->Fail(206, 'Die TLS-Verbindung zu Blue Iris konnte nicht aufgebaut werden.');
            } else {
                $this->Fail(in_array($transportError, [CURLE_OPERATION_TIMEDOUT, CURLE_COULDNT_CONNECT], true) ? 204 : 203, 'Blue Iris ist nicht erreichbar.');
            }
            return null;
        }

        $httpStatus = curl_getinfo($curl, CURLINFO_HTTP_CODE);
        if ($httpStatus < 200 || $httpStatus >= 300) {
            if ($reportFailure) {
                $this->Fail(in_array($httpStatus, [401, 403], true) ? 205 : 203, 'Blue Iris meldet HTTP-Status ' . $httpStatus . '.');
            }
            return null;
        }

        $body = json_decode($raw, true);
        if (!is_array($body) || !in_array($body['result'] ?? null, ['success', 'fail'], true)) {
            if ($reportFailure) {
                $this->Fail(203, 'Blue Iris hat keine gültige JSON-Antwort geliefert.');
            }
            return null;
        }

        return ['raw' => $raw, 'body' => $body];
    }

    private function GetTlsCertificate(): string
    {
        return $this->ReadPropertyString('Protocol') === 'https' ? trim($this->ReadPropertyString('TlsCertificate')) : '';
    }

    private function Fail(int $status, string $message): void
    {
        $this->SetStatus($status);
        if ($this->ReadPropertyBoolean('Debug')) {
            $this->SendDebug('BlueIris Gateway', $message, 0);
        }
    }
}
