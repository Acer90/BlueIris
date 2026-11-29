<?php

declare(strict_types=1);

namespace BlueIris;

use DateTimeImmutable;
use DateTimeZone;
use Exception;

final class AlarmEvent
{
    public const MAX_BODY_BYTES = 4096;

    public static function fromWebhook(string $body): ?array
    {
        $parts = explode('|', $body, 5);
        if (count($parts) !== 5 || preg_match('//u', $body) !== 1) {
            return null;
        }

        [$id, $time, $camera, $trigger, $aiResult] = array_map('trim', $parts);
        if (preg_match('/^@?[A-Za-z0-9][A-Za-z0-9._:-]{0,79}$/D', $id) !== 1 || in_array($id, ['0', '@0'], true)
            || $camera === '' || strlen($camera) > 256 || strlen($trigger) > 256
            || preg_match('/[\x00-\x1F\x7F]/', $camera . $trigger) === 1
            || preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}(?:\.\d{1,6})?(?:Z|[+-](?:[01]\d|2[0-3]):?[0-5]\d)$/D', $time) !== 1) {
            return null;
        }

        try {
            $date = new DateTimeImmutable($time);
        } catch (Exception $error) {
            return null;
        }
        $errors = DateTimeImmutable::getLastErrors();
        if (($errors['warning_count'] ?? 0) !== 0 || ($errors['error_count'] ?? 0) !== 0 || $date->getTimestamp() <= 0) {
            return null;
        }

        return [
            'id'        => $id,
            'timestamp' => $date->getTimestamp(),
            'time'      => $date->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d\TH:i:s.u\Z'),
            'camera'    => $camera,
            'trigger'   => $trigger,
            'aiResult'  => $aiResult
        ];
    }
}
