<?php

declare(strict_types=1);

namespace BlueIris;

final class RecentAlerts
{
    public const LOOKBACK = 7 * 86400;
    public const MAX_PER_CAMERA = 3;

    public static function select(array $alerts, array $cameras, int $start, int $end): array
    {
        $selected = array_fill_keys($cameras, []);
        foreach ($alerts as $alert) {
            $camera = $alert['camera'] ?? null;
            $date = $alert['date'] ?? null;
            if (!is_string($camera) || !is_int($date) || $date < $start || $date > $end) {
                continue;
            }
            $key = strtolower($camera);
            if (!isset($selected[$key])) {
                continue;
            }

            $path = self::reference($alert['path'] ?? null);
            $clip = self::reference($alert['clip'] ?? null);
            $offset = $alert['offset'] ?? null;
            $id = $path ?? ($date . '-' . $clip . '-' . (is_int($offset) ? $offset : ''));
            // UI3 resolves an alert record to its clip, including the alarm position.
            $target = $path ?? $clip;
            $record = $target === null ? null : explode('.', substr($target, 1), 2)[0];
            if ($path === null && $record !== null && is_int($offset) && $offset > 0) {
                $record .= '-' . $offset;
            }
            $selected[$key][$id] = [
                'date'   => $date,
                'path'   => $path,
                'record' => $record,
                'memo'   => is_string($alert['memo'] ?? null) ? substr(trim($alert['memo']), 0, 512) : ''
            ];
        }

        foreach ($selected as &$rows) {
            uasort($rows, static fn (array $a, array $b): int => $b['date'] <=> $a['date']);
            $rows = array_slice(array_values($rows), 0, self::MAX_PER_CAMERA);
        }
        unset($rows);
        return $selected;
    }

    private static function reference($value): ?string
    {
        return is_string($value) && preg_match('~^@[0-9]{1,20}(?:\.[a-z0-9]{1,8})?$~iD', $value) === 1 ? $value : null;
    }
}
