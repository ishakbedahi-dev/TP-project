<?php
/**
 * Weighted Sum Model (WSM) Calculation & Ranking Engine
 *
 * Implements multi-criteria decision analysis:
 *  1. Collects available specializations, criteria (benefit/cost), normalized weights,
 *     baseline/student evaluation scores, and real student academic grades.
 *  2. Normalizes values:
 *       - Benefit: r_ij = x_ij / max_i(x_ij)
 *       - Cost:    r_ij = min_i(x_ij) / x_ij
 *  3. Applies normalized weights: weighted_ij = r_ij * w'_j
 *  4. Sums weighted values: S_i = sum_j(weighted_ij)
 *  5. Ranks specializations descending, identifies exact ties, checks min GPA eligibility,
 *     and optionally persists results into dss_results.
 */

declare(strict_types=1);

require_once __DIR__ . '/../config/functions.php';

/**
 * Computes WSM rankings for a single student from real database records.
 */
function computeWsmRankingForStudent(PDO $pdo, int $studentId, bool $persist = true): array
{
    $stStmt = $pdo->prepare(
        'SELECT s.id, s.student_code, s.full_name, s.academic_year, s.department, u.email
         FROM students s
         INNER JOIN users u ON u.id = s.user_id
         WHERE s.id = ? LIMIT 1'
    );
    $stStmt->execute([$studentId]);
    $student = $stStmt->fetch();

    if (!$student) {
        return [
            'can_calculate' => false,
            'missing'       => ['Student record not found.'],
            'rankings'      => [],
        ];
    }

    $academic = calculateStudentAcademicSummary($pdo, $studentId);
    $specializations = $pdo->query(
        'SELECT id, code, name, description, department, min_gpa, required_background, career_prospects
         FROM specializations
         WHERE is_available = 1
         ORDER BY code ASC'
    )->fetchAll();

    $criteria = $pdo->query(
        'SELECT id, name, description, type, weight, linked_category
         FROM criteria
         ORDER BY id ASC'
    )->fetchAll();

    $missing = [];
    if (count($specializations) === 0) {
        $missing[] = 'No available specializations are configured in the system.';
    }
    if (count($criteria) === 0) {
        $missing[] = 'No evaluation criteria are configured in the system.';
    }
    if ($academic['grade_count'] === 0) {
        $missing[] = 'No academic grades have been recorded for this student yet.';
    }

    // Validate criteria weights sum > 0
    $rawWeightSum = 0.0;
    foreach ($criteria as $c) {
        $rawWeightSum += (float)$c['weight'];
    }
    if (count($criteria) > 0 && $rawWeightSum <= 0.0) {
        $missing[] = 'Criterion weights must sum to a positive number.';
    }

    // Check grade availability for any criteria linked to a subject category
    foreach ($criteria as $c) {
        $linkedCat = $c['linked_category'] ?? null;
        if ($linkedCat !== null && $linkedCat !== '') {
            if (!isset($academic['category_averages'][$linkedCat])) {
                $missing[] = "Missing recorded grades in subject category '{$linkedCat}' required for criterion '{$c['name']}'.";
            }
        }
    }

    // Load baseline evaluations and student-specific overrides
    $baselineRows = $pdo->query(
        'SELECT specialization_id, criterion_id, score FROM specialization_evaluations'
    )->fetchAll();
    $baselineMap = [];
    foreach ($baselineRows as $row) {
        $baselineMap[(int)$row['specialization_id']][(int)$row['criterion_id']] = (float)$row['score'];
    }

    $overrideStmt = $pdo->prepare(
        'SELECT specialization_id, criterion_id, score FROM student_evaluations WHERE student_id = ?'
    );
    $overrideStmt->execute([$studentId]);
    $overrideMap = [];
    foreach ($overrideStmt->fetchAll() as $row) {
        $overrideMap[(int)$row['specialization_id']][(int)$row['criterion_id']] = (float)$row['score'];
    }

    // Ensure every specialization-criterion pair has an evaluation score
    $missingPairs = [];
    foreach ($specializations as $sp) {
        $spId = (int)$sp['id'];
        foreach ($criteria as $cr) {
            $crId = (int)$cr['id'];
            $hasOverride = isset($overrideMap[$spId][$crId]);
            $hasBaseline = isset($baselineMap[$spId][$crId]);
            if (!$hasOverride && !$hasBaseline) {
                $missingPairs[] = "{$sp['code']} / {$cr['name']}";
            }
        }
    }

    if (count($missingPairs) > 0) {
        $preview = implode(', ', array_slice($missingPairs, 0, 5));
        $extra = count($missingPairs) > 5 ? ' (and ' . (count($missingPairs) - 5) . ' more)' : '';
        $missing[] = "Missing specialization evaluation scores for: {$preview}{$extra}.";
    }

    if (count($missing) > 0) {
        return [
            'can_calculate' => false,
            'missing'       => $missing,
            'student'       => $student,
            'academic'      => $academic,
            'rankings'      => [],
        ];
    }

    // Step 1: Normalize weights so sum(w'_j) = 1.0
    $normalizedCriteria = [];
    foreach ($criteria as $cr) {
        $crId = (int)$cr['id'];
        $rawW = (float)$cr['weight'];
        $normW = $rawWeightSum > 0 ? ($rawW / $rawWeightSum) : 0.0;
        $normalizedCriteria[$crId] = [
            'id'                => $crId,
            'name'              => $cr['name'],
            'type'              => $cr['type'],
            'raw_weight'        => round($rawW, 4),
            'normalized_weight' => round($normW, 6),
            'linked_category'   => $cr['linked_category'],
        ];
    }

    // Step 2: Build raw decision matrix x_ij
    $rawMatrix = [];
    $cellMeta = [];
    foreach ($specializations as $sp) {
        $spId = (int)$sp['id'];
        foreach ($criteria as $cr) {
            $crId = (int)$cr['id'];
            $linkedCat = $cr['linked_category'] ?? null;

            if (isset($overrideMap[$spId][$crId])) {
                $val = $overrideMap[$spId][$crId];
                $rawMatrix[$spId][$crId] = $val;
                $cellMeta[$spId][$crId] = [
                    'source'         => 'student_override',
                    'baseline_score' => $baselineMap[$spId][$crId] ?? null,
                    'effective_value'=> round($val, 4),
                ];
            } elseif ($linkedCat !== null && $linkedCat !== '' && isset($academic['category_averages'][$linkedCat])) {
                $baseScore = $baselineMap[$spId][$crId];
                $catAvg10  = (float)$academic['category_averages'][$linkedCat]['average_10'];
                $catAvg20  = (float)$academic['category_averages'][$linkedCat]['average_20'];
                // Grade-adjusted competency fit on 1..10 scale:
                // Penalizes deficit when student's category grade is below specialization demand
                $deficit = max(0.0, $baseScore - $catAvg10);
                $fitScore = max(1.0, $baseScore - ($deficit * 1.5));
                $rawMatrix[$spId][$crId] = $fitScore;
                $cellMeta[$spId][$crId] = [
                    'source'             => 'grade_adjusted_fit',
                    'baseline_score'     => round($baseScore, 2),
                    'category'           => $linkedCat,
                    'student_avg_20'     => round($catAvg20, 2),
                    'student_avg_10'     => round($catAvg10, 2),
                    'effective_value'    => round($fitScore, 4),
                ];
            } else {
                $val = $baselineMap[$spId][$crId];
                $rawMatrix[$spId][$crId] = $val;
                $cellMeta[$spId][$crId] = [
                    'source'          => 'baseline',
                    'baseline_score'  => round($val, 2),
                    'effective_value' => round($val, 4),
                ];
            }
        }
    }

    // Step 3: Compute column extrema (max for benefit, min for cost)
    $colMax = [];
    $colMin = [];
    foreach ($criteria as $cr) {
        $crId = (int)$cr['id'];
        $values = [];
        foreach ($specializations as $sp) {
            $values[] = $rawMatrix[(int)$sp['id']][$crId];
        }
        $colMax[$crId] = max($values);
        $colMin[$crId] = min($values);
    }

    // Step 4: Normalize values & compute weighted scores
    $results = [];
    $studentGpa = $academic['gpa'];

    foreach ($specializations as $sp) {
        $spId = (int)$sp['id'];
        $finalScore = 0.0;
        $breakdown = [];

        foreach ($criteria as $cr) {
            $crId = (int)$cr['id'];
            $val = $rawMatrix[$spId][$crId];
            $normW = $normalizedCriteria[$crId]['normalized_weight'];

            if ($cr['type'] === 'benefit') {
                $normVal = $colMax[$crId] > 0.0 ? ($val / $colMax[$crId]) : 0.0;
            } else {
                // Cost criterion: lower is better -> min / val
                $normVal = $val > 0.0 ? ($colMin[$crId] / $val) : 0.0;
            }

            $weightedVal = $normVal * $normW;
            $finalScore += $weightedVal;

            $breakdown[] = [
                'criterion_id'     => $crId,
                'criterion_name'   => $cr['name'],
                'type'             => $cr['type'],
                'raw_weight'       => $normalizedCriteria[$crId]['raw_weight'],
                'normalized_weight'=> $normW,
                'raw_value'        => round($val, 4),
                'normalized_value' => round($normVal, 6),
                'weighted_value'   => round($weightedVal, 6),
                'meta'             => $cellMeta[$spId][$crId],
            ];
        }

        $minGpa = (float)$sp['min_gpa'];
        $meetsMinGpa = $studentGpa !== null ? ($studentGpa >= $minGpa) : false;

        $results[] = [
            'specialization_id'   => $spId,
            'code'                => $sp['code'],
            'name'                => $sp['name'],
            'description'         => $sp['description'],
            'department'          => $sp['department'],
            'min_gpa'             => round($minGpa, 2),
            'required_background' => $sp['required_background'],
            'career_prospects'    => $sp['career_prospects'],
            'final_score'         => round($finalScore, 6),
            'score_percent'       => round($finalScore * 100, 2),
            'meets_min_gpa'       => $meetsMinGpa,
            'breakdown'           => $breakdown,
        ];
    }

    // Step 5: Sort descending by final_score
    usort($results, static function (array $a, array $b): int {
        if ($b['final_score'] !== $a['final_score']) {
            return $b['final_score'] <=> $a['final_score'];
        }
        if ($b['meets_min_gpa'] !== $a['meets_min_gpa']) {
            return (int)$b['meets_min_gpa'] <=> (int)$a['meets_min_gpa'];
        }
        return strcmp($a['code'], $b['code']);
    });

    // Step 6: Assign competition ranks and detect exact ties
    $scoreGroups = [];
    foreach ($results as $idx => $item) {
        $key = number_format($item['final_score'], 6, '.', '');
        $scoreGroups[$key][] = $idx;
    }

    $currentRank = 1;
    $lastScoreKey = null;
    $hasAnyTie = false;
    $topTieNames = [];

    foreach ($results as $idx => &$item) {
        $key = number_format($item['final_score'], 6, '.', '');
        if ($lastScoreKey !== null && $key !== $lastScoreKey) {
            $currentRank = $idx + 1;
        }
        $lastScoreKey = $key;

        $groupIndices = $scoreGroups[$key];
        $isTied = count($groupIndices) > 1;
        if ($isTied) {
            $hasAnyTie = true;
        }

        $tiedWith = [];
        if ($isTied) {
            foreach ($groupIndices as $gIdx) {
                if ($gIdx !== $idx) {
                    $tiedWith[] = $results[$gIdx]['code'] . ': ' . $results[$gIdx]['name'];
                }
            }
        }

        $item['rank_position']  = $currentRank;
        $item['is_tied']        = $isTied;
        $item['tied_with']      = $tiedWith;
        $item['is_recommended'] = ($currentRank === 1);

        if ($currentRank === 1 && $isTied) {
            $topTieNames[] = $item['name'];
        }

        // Build top contributing criteria explanation
        $sortedBreakdown = $item['breakdown'];
        usort($sortedBreakdown, static fn($x, $y) => $y['weighted_value'] <=> $x['weighted_value']);
        $topFactors = array_slice(array_map(
            static fn($b) => $b['criterion_name'] . ' (' . number_format($b['weighted_value'] * 100, 1) . '%)',
            $sortedBreakdown
        ), 0, 2);

        $gpaNote = $item['meets_min_gpa']
            ? "Meets minimum GPA requirement ({$item['min_gpa']}/20)."
            : "Note: Student GPA ({$studentGpa}/20) is below the recommended threshold ({$item['min_gpa']}/20).";

        $tieNote = $isTied
            ? ' Tied in WSM score with: ' . implode(', ', $tiedWith) . '.'
            : '';

        $item['explanation'] = sprintf(
            'Ranked #%d with an overall WSM score of %.2f%%. Strongest drivers: %s. %s%s',
            $currentRank,
            $item['score_percent'],
            implode(' and ', $topFactors),
            $gpaNote,
            $tieNote
        );
    }
    unset($item);

    // Step 7: Persist results into dss_results if requested
    if ($persist) {
        $pdo->beginTransaction();
        try {
            $del = $pdo->prepare('DELETE FROM dss_results WHERE student_id = ?');
            $del->execute([$studentId]);

            $ins = $pdo->prepare(
                'INSERT INTO dss_results
                 (student_id, specialization_id, final_score, rank_position, is_tied, is_recommended,
                  meets_min_gpa, student_gpa, breakdown_json, explanation)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
            );

            foreach ($results as $item) {
                $ins->execute([
                    $studentId,
                    $item['specialization_id'],
                    $item['final_score'],
                    $item['rank_position'],
                    $item['is_tied'] ? 1 : 0,
                    $item['is_recommended'] ? 1 : 0,
                    $item['meets_min_gpa'] ? 1 : 0,
                    $studentGpa,
                    json_encode($item['breakdown'], JSON_UNESCAPED_UNICODE),
                    $item['explanation'],
                ]);
            }

            $pdo->commit();
        } catch (PDOException $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }

    $recommended = array_values(array_filter($results, static fn($r) => $r['is_recommended']));

    return [
        'can_calculate'       => true,
        'missing'             => [],
        'student'             => $student,
        'academic'            => $academic,
        'criteria'            => array_values($normalizedCriteria),
        'raw_weight_sum'      => round($rawWeightSum, 4),
        'weights_normalized'  => abs($rawWeightSum - 1.0) > 0.0001,
        'has_tie'             => $hasAnyTie,
        'top_tie'             => count($topTieNames) > 1,
        'recommended'         => $recommended,
        'rankings'            => $results,
    ];
}

// Direct GET request handler when called as backend/wsm/ranking.php
if (basename($_SERVER['SCRIPT_FILENAME'] ?? '') === 'ranking.php') {
    requireMethods(['GET']);
    $user = requireLogin();
    $pdo = getDbConnection();

    if ($user['role'] === 'admin') {
        $studentId = filter_var($_GET['student_id'] ?? null, FILTER_VALIDATE_INT);
        if (!$studentId || $studentId <= 0) {
            jsonError('Administrator must supply a valid student_id query parameter.', 400);
        }
    } else {
        // Student role: strictly resolve student_id from session
        $student = getAuthenticatedStudent($pdo);
        $studentId = (int)$student['id'];
    }

    try {
        $output = computeWsmRankingForStudent($pdo, $studentId, false);
        jsonSuccess(
            $output['can_calculate']
                ? 'WSM ranking computed successfully.'
                : 'WSM ranking cannot be calculated due to missing data.',
            $output
        );
    } catch (PDOException $e) {
        error_log('[DSS WSM Ranking Error] ' . $e->getMessage());
        jsonError('Failed to compute WSM ranking.', 500);
    }
}
