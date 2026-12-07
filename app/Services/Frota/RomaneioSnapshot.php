<?php

namespace App\Services\Frota;

final class RomaneioSnapshot
{
    /** Stable across SQLite text JSON and MySQL binary JSON object key ordering. */
    public static function hash(array $snapshot): string
    {
        return hash('sha256', json_encode(self::ordered($snapshot), JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
    }

    private static function ordered(array $value): array
    {
        if (!array_is_list($value)) ksort($value, SORT_STRING);
        foreach ($value as &$item) if (is_array($item)) $item = self::ordered($item);
        return $value;
    }
}
