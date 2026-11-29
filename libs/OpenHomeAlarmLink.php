<?php

declare(strict_types=1);

namespace BlueIris;

use Throwable;

final class OpenHomeAlarmLink
{
    public const MODULE_ID = '{763D545E-C8B3-A3E2-130A-006A10D6181F}';
    private const API_VERSION = 1;

    public static function check(int $target, string $source): string
    {
        if (preg_match('/^[A-Za-z0-9][A-Za-z0-9_.:-]{0,127}$/D', $source) !== 1) {
            return 'source_invalid';
        }
        try {
            if ($target <= 0 || !IPS_InstanceExists($target) || (IPS_GetInstance($target)['ModuleInfo']['ModuleID'] ?? null) !== self::MODULE_ID) {
                return 'target_missing';
            }
            if (!function_exists('OHA_GetExternalAlarmEventApi') || !function_exists('OHA_TriggerExternalAlarmEvent')) {
                return 'api_unavailable';
            }
            $reply = @OHA_GetExternalAlarmEventApi($target);
            $api = is_string($reply) ? json_decode($reply, true) : null;
            if (($api['ApiVersion'] ?? null) !== self::API_VERSION || !is_array($api['Sources'] ?? null)) {
                return 'api_incompatible';
            }
            if (($api['Enabled'] ?? null) !== true) {
                return 'api_disabled';
            }
            foreach ($api['Sources'] as $entry) {
                if (($entry['SourceID'] ?? null) === $source) {
                    return ($entry['Enabled'] ?? null) === true ? 'ready' : 'source_disabled';
                }
            }
            return 'source_unknown';
        } catch (Throwable $error) {
            return 'api_unavailable';
        }
    }

    public static function send(int $target, string $source, string $eventID, int $occurredAt): string
    {
        $status = self::check($target, $source);
        if ($status !== 'ready') {
            return $status;
        }

        try {
            $event = ['ApiVersion' => self::API_VERSION, 'EventID' => $eventID, 'SourceID' => $source,
                'EventType'        => 'alarm', 'OccurredAt' => $occurredAt];
            $reply = @OHA_TriggerExternalAlarmEvent($target, json_encode($event, JSON_THROW_ON_ERROR));
            $result = is_string($reply) ? json_decode($reply, true) : null;
            if (($result['ApiVersion'] ?? null) === self::API_VERSION) {
                if (($result['Status'] ?? null) === 'api_disabled') {
                    return 'api_disabled';
                }
                if (($result['SourceID'] ?? null) === $source && in_array($result['Status'] ?? null, [
                    'accepted', 'duplicate', 'already_in_alarm', 'partition_not_armed', 'mode_not_allowed', 'source_disabled'
                ], true)) {
                    return $result['Status'];
                }
            }
        } catch (Throwable $error) {
            // This optional delivery must not interrupt the camera's own alarm event.
        }
        return 'delivery_failed';
    }
}
