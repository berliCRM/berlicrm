<?php
/**
 * Orders berlimap stops by geographic distance for an open route.
 * @package berlimap
 */

require_once 'modules/berlimap/lib/Spatial.php';

final class BerliMapRoute
{
    /** Keep the exact search bounded; larger sets use nearest neighbour and 2-opt. */
    private const EXACT_LIMIT = 11;

    /** Order the supplied stops along an open route. */
    public static function order(array $stops): array
    {
        $count = count($stops);
        if ($count < 3) {
            return $stops;
        }

        $distances = array_fill(0, $count, array_fill(0, $count, 0.0));
        for ($first = 0; $first < $count; ++$first) {
            for ($second = $first + 1; $second < $count; ++$second) {
                $a = $stops[$first];
                $b = $stops[$second];
                $distance = BerliMapSpatial::distance($a['longitude'], $a['latitude'], $b['longitude'], $b['latitude']);
                $distances[$first][$second] = $distances[$second][$first] = $distance;
            }
        }

        $order = $count <= self::EXACT_LIMIT ? self::shortestPath($distances) : self::approximatePath($distances);
        return array_map(static fn(int $index) => $stops[$index], $order);
    }

    /** Find the minimum-cost open path over all starts and endpoints. */
    private static function shortestPath(array $distances): array
    {
        $count = count($distances);
        $fullMask = (1 << $count) - 1;
        $costs = [];
        $previous = [];
        for ($index = 0; $index < $count; ++$index) {
            $costs[1 << $index][$index] = 0.0;
        }
        for ($mask = 1; $mask < $fullMask; ++$mask) {
            foreach ($costs[$mask] as $last => $cost) {
                for ($next = 0; $next < $count; ++$next) {
                    $bit = 1 << $next;
                    if ($mask & $bit) {
                        continue;
                    }
                    $nextMask = $mask | $bit;
                    $nextCost = $cost + $distances[$last][$next];
                    if ($nextCost < ($costs[$nextMask][$next] ?? INF)) {
                        $costs[$nextMask][$next] = $nextCost;
                        $previous[$nextMask][$next] = $last;
                    }
                }
            }
        }

        $last = array_search(min($costs[$fullMask]), $costs[$fullMask], true);
        $path = [];
        $mask = $fullMask;
        while ($mask) {
            $path[] = $last;
            $parent = $previous[$mask][$last] ?? 0;
            $mask ^= 1 << $last;
            $last = $parent;
        }
        return $path[0] < end($path) ? $path : array_reverse($path);
    }

    /** Compare several starting points before improving the best path. */
    private static function approximatePath(array $distances): array
    {
        $count = count($distances);
        $farthest = array_search(max($distances[0]), $distances[0], true);
        $opposite = array_search(max($distances[$farthest]), $distances[$farthest], true);
        $best = range(0, $count - 1);
        $bestLength = self::length($best, $distances);
        foreach (array_unique([0, $farthest, $opposite]) as $start) {
            $remaining = array_fill_keys(range(0, $count - 1), true);
            unset($remaining[$start]);
            $path = [$start];
            $last = $start;
            while ($remaining) {
                $nearest = null;
                $distance = INF;
                foreach ($remaining as $index => $_) {
                    if ($distances[$last][$index] < $distance) {
                        $nearest = $index;
                        $distance = $distances[$last][$index];
                    }
                }
                $path[] = $last = $nearest;
                unset($remaining[$nearest]);
            }
            $length = self::length($path, $distances);
            if ($length < $bestLength) {
                $best = $path;
                $bestLength = $length;
            }
        }

        // Reversing a segment changes only the links at its ends.
        for ($pass = 0; $pass < 10; ++$pass) {
            $saving = 0.000001;
            $segment = null;
            for ($left = 0; $left < $count - 1; ++$left) {
                $first = $best[$left];
                for ($right = $left + 1; $right < $count; ++$right) {
                    $last = $best[$right];
                    $delta = 0.0;
                    if ($left > 0) {
                        $prior = $best[$left - 1];
                        $delta += $distances[$prior][$first] - $distances[$prior][$last];
                    }
                    if ($right + 1 < $count) {
                        $following = $best[$right + 1];
                        $delta += $distances[$last][$following] - $distances[$first][$following];
                    }
                    if ($delta > $saving) {
                        $saving = $delta;
                        $segment = [$left, $right - $left + 1];
                    }
                }
            }
            if ($segment === null) {
                break;
            }
            [$start, $length] = $segment;
            array_splice($best, $start, $length, array_reverse(array_slice($best, $start, $length)));
        }

        return $best[0] < end($best) ? $best : array_reverse($best);
    }

    /** Sum the distances between consecutive stops. */
    private static function length(array $path, array $distances): float
    {
        $length = 0.0;
        for ($index = 1, $count = count($path); $index < $count; ++$index) {
            $length += $distances[$path[$index - 1]][$path[$index]];
        }
        return $length;
    }
}
