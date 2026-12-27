<?php

namespace App\Services\Results;

class MeritRanking
{
    public function mergeSort(array $rows, callable $compare): array
    {
        $n = count($rows);
        if ($n < 2) {
            return array_values($rows);
        }
        $mid = intdiv($n, 2);
        $left = $this->mergeSort(array_slice($rows, 0, $mid), $compare);
        $right = $this->mergeSort(array_slice($rows, $mid), $compare);
        $merged = [];
        $i = 0;
        $j = 0;
        while ($i < count($left) && $j < count($right)) {
            $merged[] = $compare($left[$i], $right[$j]) <= 0 ? $left[$i++] : $right[$j++];
        }
        while ($i < count($left)) {
            $merged[] = $left[$i++];
        }while ($j < count($right)) {
            $merged[] = $right[$j++];
        }

        return $merged;
    }

    public function scoreCompare(array $a, array $b): int
    {
        $percent = ExactArithmetic::ratioCompare($a['exact']['obtained'], $a['exact']['maximum'], $b['exact']['obtained'], $b['exact']['maximum']);
        if ($percent !== 0) {
            return -$percent;
        }

        return -ExactArithmetic::ratioCompare($a['exact']['weighted'], $a['exact']['credits'], $b['exact']['weighted'], $b['exact']['credits']);
    }

    public function rank(array $rows): array
    {
        ExactArithmetic::available();
        $groups = [];
        $descriptors = [];
        foreach ($rows as $key => $row) {
            $rows[$key]['rank_number'] = null;
            $canonical = ExactArithmetic::canonical($row['comparability_snapshot']);
            $signature = hash('sha256', $canonical, true);
            $hex = bin2hex($signature);
            if (isset($descriptors[$hex]) && $descriptors[$hex] !== $canonical) {
                throw new \LogicException('Comparability digest collision; refusing mixed cohorts.');
            }
            $descriptors[$hex] = $canonical;
            $rows[$key]['comparability_signature'] = $signature;
            if ($row['result_status'] === 'Pass') {
                $groups[$hex][] = $key;
            }
        }
        foreach ($groups as $keys) {
            $ordered = $this->mergeSort($keys, function ($a, $b) use ($rows) {
                $score = $this->scoreCompare($rows[$a], $rows[$b]);

                return $score !== 0 ? $score : strcmp($rows[$a]['student_code'], $rows[$b]['student_code']);
            });
            $previous = null;
            $rank = 0;
            foreach ($ordered as $position => $key) {
                if ($previous === null || $this->scoreCompare($rows[$previous], $rows[$key]) !== 0) {
                    $rank = $position + 1;
                }$rows[$key]['rank_number'] = $rank;
                $previous = $key;
            }
        }

        return $rows;
    }
}
