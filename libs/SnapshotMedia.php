<?php

declare(strict_types=1);

namespace BlueIris;

final class SnapshotMedia
{
    public static function save(int $instanceID, string $name, string $jpeg): bool
    {
        $id = @IPS_GetObjectIDByIdent('Snapshot', $instanceID);
        if ($id !== false) {
            $media = IPS_MediaExists($id) ? IPS_GetMedia($id) : [];
            return ($media['MediaType'] ?? null) === MEDIATYPE_IMAGE
                && str_replace('\\', '/', $media['MediaFile'] ?? '') === self::filename($id)
                && @IPS_SetMediaContent($id, $jpeg);
        }

        $id = IPS_CreateMedia(MEDIATYPE_IMAGE);
        if (!$id) {
            return false;
        }
        $saved = false;
        try {
            $saved = @IPS_SetMediaFile($id, self::filename($id), false)
                && @IPS_SetMediaContent($id, $jpeg)
                && IPS_SetName($id, $name) !== false
                && IPS_SetParent($id, $instanceID) !== false
                && IPS_SetIdent($id, 'Snapshot') !== false;
            return $saved;
        } finally {
            if (!$saved) {
                IPS_DeleteMedia($id, true);
            }
        }
    }

    private static function filename(int $id): string
    {
        return 'media/blueiris-snapshot-' . $id . '.jpg';
    }
}
