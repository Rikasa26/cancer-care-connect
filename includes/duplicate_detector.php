<?php
/**
 * DUPLICATE-AID DETECTION ENGINE (the core idea of the project)
 *
 * A duplicate WARNING is raised when the same patient already RECEIVED aid in the same
 * category (from ANY charity) inside the configured look-back window.
 * Only confirmed deliveries in `aid_history` count - a mere request does not.
 * The engine never blocks automatically: a charity may approve with a written override reason,
 * because clinical needs can change (e.g. an intensified chemotherapy regimen).
 */

/**
 * @return array{
 *   duplicate: bool, lookback_days: int, message: string,
 *   prior: array<int,array>, open_requests: array<int,array>
 * }
 */
function checkDuplicateAid(PDO $pdo, int $patientId, string $categoryId, ?int $ignoreRequestId = null): array
{
    // 1. policy: active rule for the category, else the category default
    $stmt = $pdo->prepare('SELECT lookback_days, is_active FROM duplicate_aid_rules WHERE category_id = ?');
    $stmt->execute([$categoryId]);
    $rule = $stmt->fetch();

    if ($rule && !(int)$rule['is_active']) {
        return ['duplicate' => false, 'lookback_days' => 0, 'prior' => [], 'open_requests' => [],
                'message' => 'Duplicate checking is switched off for this category.'];
    }
    if ($rule) {
        $days = (int)$rule['lookback_days'];
    } else {
        $c = $pdo->prepare('SELECT default_lookback_days FROM aid_categories WHERE id = ?');
        $c->execute([$categoryId]);
        $days = (int)($c->fetchColumn() ?: 30);
    }

    // 2. confirmed deliveries in the window - served by idx_duplicate_lookup
    $stmt = $pdo->prepare(
        'SELECT h.*, c.organization_name, DATEDIFF(CURRENT_DATE, h.disbursed_date) AS days_ago
           FROM aid_history h
           JOIN charities c ON c.id = h.charity_id
          WHERE h.patient_id = ? AND h.category_id = ?
            AND h.disbursed_date >= DATE_SUB(CURRENT_DATE, INTERVAL ? DAY)
          ORDER BY h.disbursed_date DESC'
    );
    $stmt->execute([$patientId, $categoryId, $days]);
    $prior = $stmt->fetchAll();

    // 3. informational: other open requests in the same category (not yet delivered)
    $sql = "SELECT r.request_number, r.status, c.organization_name
              FROM aid_requests r JOIN charities c ON c.id = r.charity_id
             WHERE r.patient_id = ? AND r.category_id = ?
               AND r.status IN ('submitted','under_review','duplicate_flagged','approved')";
    $params = [$patientId, $categoryId];
    if ($ignoreRequestId !== null) {
        $sql .= ' AND r.id <> ?';
        $params[] = $ignoreRequestId;
    }
    $o = $pdo->prepare($sql);
    $o->execute($params);
    $open = $o->fetchAll();

    if ($prior) {
        $p = $prior[0];
        $message = sprintf(
            'DUPLICATE AID WARNING: patient received "%s" (LKR %s) from "%s" %d day(s) ago on %s. Network cooldown for this category is %d days.',
            $p['service_title'], number_format((float)$p['value_lkr']), $p['organization_name'],
            (int)$p['days_ago'], $p['disbursed_date'], $days
        );
    } else {
        $message = "Clean record: no aid delivered in this category in the past {$days} days.";
    }

    return ['duplicate' => count($prior) > 0, 'lookback_days' => $days, 'message' => $message,
            'prior' => $prior, 'open_requests' => $open];
}
