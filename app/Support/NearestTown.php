<?php

namespace App\Support;

/** The town closest to a point: resources/places/towns.tsv (GeoNames, CC BY 4.0). Worked out here, so no other company learns where a member is. */
class NearestTown
{
    /** @return array{town: string, region: ?string, country: string, km: int}|null */
    public static function to(float $lat, float $lng): ?array
    {
        $best = null;
        $file = fopen(resource_path('places/towns.tsv'), 'r');
        while (($line = fgets($file)) !== false) {
            [$name, $region, $country, $a, $b] = explode("\t", rtrim($line, "\n"));
            $side = abs((float) $b - $lng);
            $km = 111.2 * hypot((float) $a - $lat, min($side, 360 - $side) * cos(deg2rad($lat)));
            if ($best === null || $km < $best['km']) {
                $best = ['town' => $name, 'region' => $region ?: null, 'country' => $country, 'km' => $km];
            }
        }
        fclose($file);

        return $best && $best['km'] < 400 ? ['km' => (int) round($best['km'])] + $best : null;
    }
}
