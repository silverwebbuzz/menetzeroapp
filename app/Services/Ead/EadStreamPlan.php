<?php

namespace App\Services\Ead;

use App\Support\Ead\EadReference;

/**
 * The emission source (S01 ...) and source stream (F01 ...) IDs a facility's
 * workbook uses. Sheet 2c2 defines them and sheets 3d1 to 4J refer back to
 * them, so both are numbered here, once.
 *
 * Each stream also gets a stable key (source|fuel|unit), which the full MRV
 * uses to keep a stream's tier and uncertainty when its position changes.
 */
final class EadStreamPlan
{
    /**
     * @return array{
     *   sources: list<array{id: string, name: string, ch4_tonnes: float, total_tonnes: float}>,
     *   streams: list<array{id: string, key: string, source_id: string, source_name: string, fuel: string, unit: string, quantity: ?float, tonnes: float, description: string}>,
     *   sources_combined: int,
     *   streams_dropped: int
     * }
     */
    public static function for(array $emissions): array
    {
        $sources = $emissions['sources'];

        // Sources beyond the 25 rows are added together in the last row so the
        // sheet total still reconciles with 2c2 G30, as the guidance requires.
        $rows = $sources;
        $combined = 0;
        if (count($rows) > EadReference::MAX_SOURCES) {
            $kept = array_slice($rows, 0, EadReference::MAX_SOURCES - 1);
            $rest = array_slice($rows, EadReference::MAX_SOURCES - 1);
            $kept[] = [
                'name' => 'Other Scope 1 sources (' . count($rest) . ' combined)',
                'ch4_tonnes' => array_sum(array_column($rest, 'ch4_tonnes')),
                'total_tonnes' => array_sum(array_column($rest, 'total_tonnes')),
            ];
            $rows = $kept;
            $combined = count($rest);
        }

        $planSources = [];
        foreach ($rows as $i => $source) {
            $planSources[] = [
                'id' => sprintf('S%02d', $i + 1),
                'name' => $source['name'],
                'ch4_tonnes' => (float) ($source['ch4_tonnes'] ?? 0),
                'total_tonnes' => (float) $source['total_tonnes'],
            ];
        }

        $streams = [];
        foreach ($sources as $i => $source) {
            // Sources merged into S25 point their streams at S25.
            $sourceId = $planSources[$i]['id'] ?? sprintf('S%02d', EadReference::MAX_SOURCES);
            foreach ($source['streams'] as $stream) {
                $streams[] = [
                    'key' => self::key($source['name'], $stream['fuel'], $stream['unit']),
                    'source_id' => $sourceId,
                    'source_name' => $source['name'],
                    'fuel' => $stream['fuel'],
                    'unit' => $stream['unit'],
                    'quantity' => $stream['quantity'],
                    'tonnes' => (float) $stream['tonnes'],
                    'description' => strcasecmp($stream['fuel'], $source['name']) === 0
                        ? "{$stream['fuel']} combusted on site"
                        : "{$stream['fuel']} used in {$source['name']}",
                ];
            }
        }

        $dropped = 0;
        if (count($streams) > EadReference::MAX_STREAMS) {
            usort($streams, fn ($a, $b) => $b['tonnes'] <=> $a['tonnes']);
            $dropped = count($streams) - EadReference::MAX_STREAMS;
            $streams = array_slice($streams, 0, EadReference::MAX_STREAMS);
        }

        foreach ($streams as $i => &$stream) {
            $stream = ['id' => sprintf('F%02d', $i + 1)] + $stream;
        }
        unset($stream);

        return [
            'sources' => $planSources,
            'streams' => $streams,
            'sources_combined' => $combined,
            'streams_dropped' => $dropped,
        ];
    }

    public static function key(string $source, string $fuel, string $unit): string
    {
        return mb_strtolower(trim($source) . '|' . trim($fuel) . '|' . trim($unit));
    }
}
