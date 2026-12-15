<?php
// palier => [niveau min, niveau max, rang]
const PALIERS = [
  1 => [1, 2, 'E'],    2 => [3, 4, 'E'],
  3 => [5, 6, 'D'],    4 => [7, 9, 'D'],
  5 => [10, 12, 'C'],  6 => [13, 15, 'C'],  7 => [16, 19, 'C'],
  8 => [20, 24, 'B'],  9 => [25, 29, 'B'], 10 => [30, 34, 'B'],
 11 => [35, 41, 'A'], 12 => [42, 49, 'A'],
 13 => [50, 999, 'S'],
];
function palierDe(int $lvl): int {
    foreach (PALIERS as $t => [$a, $b]) if ($lvl >= $a && $lvl <= $b) return $t;
    return 13;
}
// Niveau maximum selon le rang validé par une épreuve (E, D, C, B, A, S)
const PLAFOND_NIVEAU = [4, 9, 19, 34, 49, 99999];
const NOMS_RANG = ['E', 'D', 'C', 'B', 'A', 'S'];