<?php

declare(strict_types=1);

namespace BlueIris {
    // The pinned Symcon stubs register media but do not implement reading or saving their files.
    function IPS_GetMedia(int $id): array
    {
        \IPS\MediaManager::checkMedia($id);
        $media = new \ReflectionProperty(\IPS\MediaManager::class, 'medias');
        return $media->getValue()[$id];
    }

    function IPS_SetMediaFile(int $id, string $file, bool $mustExist): bool
    {
        \IPS\MediaManager::checkMedia($id);
        if ($mustExist && ($GLOBALS['rejectStreamMediaWrite'] ?? null) === $id) {
            return false;
        }
        $media = new \ReflectionProperty(\IPS\MediaManager::class, 'medias');
        $entries = $media->getValue();
        $entries[$id]['MediaFile'] = $file;
        $media->setValue(null, $entries);
        return true;
    }

    function IPS_SetMediaContent(int $id, string $content): bool
    {
        $entry = IPS_GetMedia($id);
        if ($entry['MediaFile'] === '' || ($GLOBALS['rejectSnapshotContentWrite'] ?? false)) {
            return false;
        }
        $media = new \ReflectionProperty(\IPS\MediaManager::class, 'medias');
        $entries = $media->getValue();
        $entries[$id]['Content'] = $content;
        $media->setValue(null, $entries);
        return true;
    }
}

namespace {
    function checkStreamMedia(string $gatewayModule, string $cameraModule): void
    {
        $config = tempnam(sys_get_temp_dir(), 'blueiris-tls-');
        $fixture = null;
        $stream = null;
        try {
            file_put_contents($config, "[req]\ndistinguished_name=dn\n[dn]\n[server]\nsubjectAltName=IP:127.0.0.1\n");
            $options = ['config' => $config, 'private_key_bits' => 2048];
            $key = openssl_pkey_new($options);
            $request = openssl_csr_new(['commonName' => '127.0.0.1'], $key, $options);
            $certificate = openssl_csr_sign($request, null, $key, 1, $options + ['x509_extensions' => 'server']);
            check(true, openssl_x509_export($certificate, $pem), 'TLS fixture exports the public certificate');
            check(true, openssl_pkey_export($key, $privateKey, null, $options), 'TLS fixture exports its ephemeral key');
            file_put_contents($config, $pem . $privateKey);

            $discard = DIRECTORY_SEPARATOR === '\\' ? 'NUL' : '/dev/null';
            $fixture = proc_open(
                [PHP_BINARY, __DIR__ . '/blue-iris-fixture.php', $config],
                [0 => ['file', $discard, 'r'], 1 => ['pipe', 'w'], 2 => ['file', $discard, 'a']],
                $pipes,
                __DIR__
            );
            check(true, is_resource($fixture), 'TLS fixture starts');
            $stream = $pipes[1];
            stream_set_timeout($stream, 5);
            $host = trim(fgets($stream) ?: '');
            check(1, preg_match('~^127\.0\.0\.1:\d+$~', $host), 'TLS fixture is listening on loopback');
            $port = (int) parse_url('https://' . $host, PHP_URL_PORT);

            $gateway = IPS_CreateInstance($gatewayModule);
            foreach (['IPAddress' => '127.0.0.1', 'Port' => $port, 'Protocol' => 'https', 'TlsCertificate' => $pem,
                'Username'        => 'viewer@example.invalid', 'Password' => 'fixture / pass'] as $name => $setting) {
                IPS_SetProperty($gateway, $name, $setting);
            }
            IPS_ApplyChanges($gateway);

            $camera = IPS_CreateInstance($cameraModule);
            IPS_DisconnectInstance($camera);
            IPS_ConnectInstance($camera, $gateway);
            IPS_SetProperty($camera, 'ShortName', 'Cam One');
            IPS_ApplyChanges($camera);

            SymconBlueIrisCam_CreateMediaFile($camera);
            $native = mediaID($camera);
            $mjpeg = @IPS_GetObjectIDByIdent('MJPEG', $camera);
            check(true, $mjpeg !== false, 'Creating HTTPS media provides a separate MJPEG object');
            check(false, $native === $mjpeg, 'Native and MJPEG media have distinct IDs');
            check('rtsps://viewer%40example.invalid:fixture%20%2F%20pass@' . $host . '/Cam%20One', BlueIris\IPS_GetMedia($native)['MediaFile'], 'Native URL uses RTSPS with encoded user info and short name');
            check('https://' . $host . '/mjpg/Cam%20One/video.mjpg?user=viewer%40example.invalid&pw=fixture%20%2F%20pass', BlueIris\IPS_GetMedia($mjpeg)['MediaFile'], 'MJPEG uses HTTPS and encoded query credentials');

            BlueIris\IPS_SetMediaFile($native, 'rtsps://old.invalid:443/Cam%20One?decode=-1', false);
            BlueIris\IPS_SetMediaFile($mjpeg, 'https://old.invalid:443/mjpg/Cam%20One/video.mjpg?h=480', false);
            IPS_SetName($mjpeg, 'Existing group-view alias');
            check(true, SymconBlueIrisCam_UpdateMediaFile($camera), 'Refresh updates both existing media');
            $nativeURL = 'rtsps://' . $host . '/Cam%20One?decode=-1';
            $mjpegURL = 'https://' . $host . '/mjpg/Cam%20One/video.mjpg?h=480';
            check($nativeURL, BlueIris\IPS_GetMedia($native)['MediaFile'], 'Existing native playback options and anonymous access are preserved');
            check($mjpegURL, BlueIris\IPS_GetMedia($mjpeg)['MediaFile'], 'Existing MJPEG playback options and anonymous access are preserved');
            check($native, mediaID($camera), 'Refresh preserves the native ID');
            check($mjpeg, IPS_GetObjectIDByIdent('MJPEG', $camera), 'Refresh preserves the MJPEG ID');
            check('Existing group-view alias', IPS_GetName($mjpeg), 'Refresh preserves the custom media name');
            check(true, SymconBlueIrisCam_UpdateMediaFile($camera), 'Refreshing again is idempotent');

            IPS_SetProperty($camera, 'ShortName', '@Index');
            IPS_ApplyChanges($camera);
            $GLOBALS['rejectStreamMediaWrite'] = $mjpeg;
            check(false, SymconBlueIrisCam_UpdateMediaFile($camera), 'Rejection of the second media write is reported');
            unset($GLOBALS['rejectStreamMediaWrite']);
            check($nativeURL, BlueIris\IPS_GetMedia($native)['MediaFile'], 'Rejection restores the previous native address');
            check($mjpegURL, BlueIris\IPS_GetMedia($mjpeg)['MediaFile'], 'Rejection preserves the previous MJPEG address');
            check(true, SymconBlueIrisCam_UpdateMediaFile($camera), 'The same refresh succeeds on retry');
            check('rtsps://' . $host . '/@index?decode=-1', BlueIris\IPS_GetMedia($native)['MediaFile'], 'Cycle groups use the canonical @index RTSPS path');
            check('https://' . $host . '/mjpg/@index/video.mjpg?h=480', BlueIris\IPS_GetMedia($mjpeg)['MediaFile'], 'Cycle groups use the canonical @index MJPEG path');

            $nativeOnly = IPS_CreateInstance($cameraModule);
            IPS_DisconnectInstance($nativeOnly);
            IPS_ConnectInstance($nativeOnly, $gateway);
            IPS_SetProperty($nativeOnly, 'ShortName', 'Cam One');
            IPS_ApplyChanges($nativeOnly);
            $existingNative = IPS_CreateMedia(3);
            IPS_SetParent($existingNative, $nativeOnly);
            IPS_SetIdent($existingNative, 'Stream');
            $configuredNativeURL = 'rtsps://custom.invalid:443/Cam%20One?decode=-1';
            BlueIris\IPS_SetMediaFile($existingNative, $configuredNativeURL, false);
            SymconBlueIrisCam_CreateMediaFile($nativeOnly);
            $createdMjpeg = @IPS_GetObjectIDByIdent('MJPEG', $nativeOnly);
            check(true, $createdMjpeg !== false, 'Creating stream media completes an existing RTSPS-only setup');
            check($existingNative, mediaID($nativeOnly), 'Completing the media set retains the native media ID');
            check($configuredNativeURL, BlueIris\IPS_GetMedia($existingNative)['MediaFile'], 'Completing the media set retains the configured native address');
            check(
                'https://' . $host . '/mjpg/Cam%20One/video.mjpg?user=viewer%40example.invalid&pw=fixture%20%2F%20pass',
                BlueIris\IPS_GetMedia($createdMjpeg)['MediaFile'],
                'The added MJPEG medium uses the configured HTTPS gateway'
            );
            SymconBlueIrisCam_CreateMediaFile($nativeOnly);
            check($createdMjpeg, IPS_GetObjectIDByIdent('MJPEG', $nativeOnly), 'Creating again retains the added media ID');

            $legacy = IPS_CreateInstance($cameraModule);
            IPS_DisconnectInstance($legacy);
            IPS_ConnectInstance($legacy, $gateway);
            IPS_SetProperty($legacy, 'ShortName', 'Cam One');
            IPS_ApplyChanges($legacy);
            $legacyStream = IPS_CreateMedia(3);
            IPS_SetParent($legacyStream, $legacy);
            IPS_SetIdent($legacyStream, 'Stream');
            BlueIris\IPS_SetMediaFile($legacyStream, 'http://old.invalid:81/mjpg/Cam%20One/video.mjpg?h=480', false);
            check(true, SymconBlueIrisCam_UpdateMediaFile($legacy), 'A legacy single stream gains a separate MJPEG medium');
            check($legacyStream, mediaID($legacy), 'Upgrading a legacy stream preserves its ID');
            $legacyMjpeg = IPS_GetObjectIDByIdent('MJPEG', $legacy);
            check($mjpegURL, BlueIris\IPS_GetMedia($legacyMjpeg)['MediaFile'], 'Legacy MJPEG options move to the dedicated medium');

            IPS_SetProperty($legacy, 'ShortName', 'missing');
            IPS_ApplyChanges($legacy);
            $before = BlueIris\IPS_GetMedia($legacyStream)['MediaFile'];
            check(false, SymconBlueIrisCam_UpdateMediaFile($legacy), 'An unavailable HTTPS-MJPEG stream rejects the update');
            check($before, BlueIris\IPS_GetMedia($legacyStream)['MediaFile'], 'Failure to verify MJPEG preserves the native address');
            check($mjpegURL, BlueIris\IPS_GetMedia($legacyMjpeg)['MediaFile'], 'Failure to verify MJPEG preserves the MJPEG address');

            $cycleNative = BlueIris\IPS_GetMedia($native)['MediaFile'];
            IPS_SetProperty($gateway, 'Protocol', 'http');
            IPS_ApplyChanges($gateway);
            check(true, SymconBlueIrisCam_UpdateMediaFile($camera), 'An HTTP gateway still updates the dedicated MJPEG address');
            check($cycleNative, BlueIris\IPS_GetMedia($native)['MediaFile'], 'An HTTP gateway preserves the existing RTSPS address');
            check(
                'http://' . $host . '/mjpg/@index/video.mjpg?h=480&user=viewer%40example.invalid&pw=fixture%20%2F%20pass',
                BlueIris\IPS_GetMedia($mjpeg)['MediaFile'],
                'HTTP mode retains the configured query credentials'
            );

            foreach (['Protocol' => 'https', 'Username' => 'fixture-user', 'Password' => 'fixture-password'] as $name => $setting) {
                IPS_SetProperty($gateway, $name, $setting);
            }
            IPS_ApplyChanges($gateway);
            check(true, SymconBlueIrisCam_RefreshSnapshot($nativeOnly), 'The snapshot can be downloaded through verified HTTPS');
            $snapshot = IPS_GetObjectIDByIdent('Snapshot', $nativeOnly);
            $image = BlueIris\IPS_GetMedia($snapshot)['Content'];
            check(true, str_contains(base64_decode($image, true), 'TLS image'), 'The authenticated HTTPS endpoint supplies the saved content');

            IPS_SetProperty($gateway, 'TlsCertificate', '');
            IPS_ApplyChanges($gateway);
            check(false, SymconBlueIrisCam_RefreshSnapshot($nativeOnly), 'The snapshot rejects an untrusted certificate');
            check($image, BlueIris\IPS_GetMedia($snapshot)['Content'], 'A TLS failure preserves the last image');
        } finally {
            unset($GLOBALS['rejectStreamMediaWrite']);
            if (is_resource($stream)) {
                fclose($stream);
            }
            if (is_resource($fixture)) {
                proc_terminate($fixture);
                proc_close($fixture);
            }
            if (is_string($config)) {
                unlink($config);
            }
        }
    }
}
