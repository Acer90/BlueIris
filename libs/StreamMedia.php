<?php

declare(strict_types=1);

namespace BlueIris;

require_once __DIR__ . '/TlsTrust.php';

final class StreamMedia
{
    public static function apply(int $instanceID, string $shortName, array $connection, bool $create): bool
    {
        $baseURL = $connection['link'] ?? null;
        $certificate = $connection['tlsCertificate'] ?? '';
        $origin = is_string($baseURL) ? parse_url($baseURL) : false;
        $scheme = $origin['scheme'] ?? '';
        if (!in_array($scheme, ['http', 'https'], true)
            || empty($origin['host']) || empty($origin['port'])
            || array_diff_key($origin, array_flip(['scheme', 'host', 'port'])) !== []
            || !is_string($certificate)) {
            return false;
        }

        $lock = 'BlueIris.StreamMedia.' . $instanceID;
        if (!IPS_SemaphoreEnter($lock, 1000)) {
            return false;
        }

        try {
            $media = [];
            foreach (['Stream', 'MJPEG'] as $ident) {
                $id = @IPS_GetObjectIDByIdent($ident, $instanceID);
                $current = $id !== false && IPS_MediaExists($id) ? IPS_GetMedia($id) : [];
                if ($id !== false && ($current['MediaType'] ?? null) !== 3) {
                    return false;
                }
                $media[$ident] = ['id' => $id, 'file' => $current['MediaFile'] ?? null];
            }

            $streamFile = $media['Stream']['file'];
            $hasRtsp = in_array(parse_url($streamFile ?? '', PHP_URL_SCHEME), ['rtsp', 'rtsps'], true);
            if ($create && $media['Stream']['id'] !== false
                && ($scheme !== 'https' || !$hasRtsp || $media['MJPEG']['id'] !== false)) {
                return true;
            }
            if (!$create && $media['Stream']['id'] === false && $media['MJPEG']['id'] === false) {
                return false;
            }

            $group = strtolower($shortName);
            $path = in_array($group, ['index', '@index'], true) ? $group : rawurlencode($shortName);
            $user = $connection['user'] ?? '';
            $password = $connection['pw'] ?? '';
            $credentials = is_string($user) && $user !== '' && is_string($password) && $password !== ''
                ? ['user' => $user, 'pw' => $password]
                : [];

            // A legacy Stream object may contain the existing MJPEG options.
            $mjpegFile = $media['MJPEG']['file'] ?? ($hasRtsp ? null : $streamFile);
            $mjpegURL = self::mjpegURL($baseURL, $path, $mjpegFile, $credentials);
            if ($scheme === 'http') {
                if ($media['MJPEG']['id'] !== false) {
                    return self::save($instanceID, $media, ['MJPEG' => $mjpegURL]);
                }

                return !$hasRtsp && self::save($instanceID, $media, ['Stream' => $mjpegURL]);
            }

            if (!self::canOpenMjpeg($mjpegURL, $certificate)) {
                return false;
            }

            if ($create && $hasRtsp) {
                return self::save($instanceID, $media, ['MJPEG' => $mjpegURL]);
            }

            $rtspsURL = self::rtspsURL($baseURL, $path, $hasRtsp ? $streamFile : null, $credentials);
            return self::save($instanceID, $media, ['Stream' => $rtspsURL, 'MJPEG' => $mjpegURL]);
        } catch (\Throwable $exception) {
            return false;
        } finally {
            IPS_SemaphoreLeave($lock);
        }
    }

    private static function mjpegURL(string $baseURL, string $path, ?string $previous, array $credentials): string
    {
        $previousParts = parse_url($previous ?? '') ?: [];
        parse_str($previousParts['query'] ?? '', $options);
        $authenticated = $previous === null || $previous === '' || strpos($baseURL, 'http://') === 0
            || isset($previousParts['user']) || isset($options['user']) || isset($options['pw']);
        unset($options['user'], $options['pw']);
        if ($authenticated) {
            $options += $credentials;
        }

        return self::withQuery($baseURL . '/mjpg/' . $path . '/video.mjpg', $options);
    }

    private static function rtspsURL(string $baseURL, string $path, ?string $previous, array $credentials): string
    {
        $previousParts = parse_url($previous ?? '') ?: [];
        parse_str($previousParts['query'] ?? '', $options);
        $authenticated = $previous === null || isset($previousParts['user']) || isset($options['user']) || isset($options['pw']);
        unset($options['user'], $options['pw']);
        $authentication = $authenticated && $credentials !== []
            ? rawurlencode($credentials['user']) . ':' . rawurlencode($credentials['pw']) . '@'
            : '';

        return self::withQuery('rtsps://' . $authentication . substr($baseURL, strlen('https://')) . '/' . $path, $options);
    }

    private static function withQuery(string $url, array $options): string
    {
        return $options === [] ? $url : $url . '?' . http_build_query($options, '', '&', PHP_QUERY_RFC3986);
    }

    private static function save(int $instanceID, array $media, array $urls): bool
    {
        $changed = [];
        $complete = false;
        try {
            foreach ($urls as $ident => $url) {
                $id = $media[$ident]['id'];
                $previous = $media[$ident]['file'];
                if ($previous === $url) {
                    continue;
                }

                if ($id === false) {
                    $id = IPS_CreateMedia(3);
                    if (!$id) {
                        return false;
                    }
                    $changed[$id] = null;
                    if (!@IPS_SetMediaFile($id, $url, true)
                        || IPS_SetName($id, $ident) === false
                        || IPS_SetParent($id, $instanceID) === false
                        || IPS_SetIdent($id, $ident) === false) {
                        return false;
                    }
                } else {
                    $changed[$id] = $previous ?? '';
                    if (!@IPS_SetMediaFile($id, $url, true)) {
                        return false;
                    }
                }
            }
            $complete = true;
            return true;
        } finally {
            if (!$complete) {
                foreach (array_reverse($changed, true) as $id => $previous) {
                    if ($previous === null) {
                        IPS_DeleteMedia($id, false);
                    } elseif ((IPS_GetMedia($id)['MediaFile'] ?? '') !== $previous) {
                        @IPS_SetMediaFile($id, $previous, false);
                    }
                }
            }
        }
    }

    private static function canOpenMjpeg(string $url, string $certificate): bool
    {
        if (!function_exists('curl_init')) {
            return false;
        }

        $received = false;
        $handle = curl_init($url);
        if ($handle === false) {
            return false;
        }
        curl_setopt_array($handle, [
            CURLOPT_CONNECTTIMEOUT => 3,
            CURLOPT_TIMEOUT        => 5,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_WRITEFUNCTION  => static function ($handle, string $chunk) use (&$received): int
            {
                $received = $chunk !== '';
                return 0;
            }
        ]);
        if (!TlsTrust::configure($handle, $certificate)) {
            return false;
        }
        curl_exec($handle);

        $type = (string) curl_getinfo($handle, CURLINFO_CONTENT_TYPE);
        return $received
            && curl_errno($handle) === CURLE_WRITE_ERROR
            && curl_getinfo($handle, CURLINFO_HTTP_CODE) === 200
            && stripos($type, 'multipart/x-mixed-replace') === 0;
    }
}
