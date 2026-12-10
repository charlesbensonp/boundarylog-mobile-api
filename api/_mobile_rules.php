
<?php

// Mobile API version of the original BoundaryLog calculation rules.

const MAX_AMOUNT = 100000;

// Weeks run Monday to Sunday.
function week_monday(string $date): string
{
    return (new DateTimeImmutable($date))
        ->modify('monday this week')
        ->format('Y-m-d');
}

// Calculate weekly expected boundary, payments, and carried shortage.
function driver_shortage(
    int $driverId,
    bool $withWeeks = true,
    ?string $today = null
): ?array {
    $today = $today ?? date('Y-m-d');

    $s = db()->prepare(
        'SELECT d.id, d.full_name, un.body_number, un.daily_boundary
         FROM drivers d
         LEFT JOIN units un ON un.id = d.unit_id
         WHERE d.id = ?'
    );

    $s->execute([$driverId]);
    $drv = $s->fetch();

    if (!$drv) {
        return null;
    }

    $daily = $drv['daily_boundary'] !== null
        ? (float)$drv['daily_boundary']
        : 0.0;

    $s = db()->prepare(
        'SELECT date, amount
         FROM remittances
         WHERE driver_id = ?
         ORDER BY date'
    );

    $s->execute([$driverId]);

    $paidByWeek = [];
    $first = null;

    foreach ($s->fetchAll() as $r) {
        $first = $first ?? $r['date'];
        $wk = week_monday($r['date']);

        $paidByWeek[$wk] = ($paidByWeek[$wk] ?? 0.0)
            + (float)$r['amount'];
    }

    $weeks = [];
    $carry = 0.0;
    $totalPaid = 0.0;

    if ($first !== null) {
        $todayD = new DateTimeImmutable($today);
        $last = new DateTimeImmutable(week_monday($today));

        for (
            $w = new DateTimeImmutable(week_monday($first));
            $w <= $last;
            $w = $w->modify('+7 days')
        ) {
            $weekEnd = $w->modify('+6 days');
            $counted = $weekEnd < $todayD ? $weekEnd : $todayD;

            $days = (int)$w->diff($counted)->days + 1;
            $expected = round($days * $daily, 2);
            $paid = round(
                $paidByWeek[$w->format('Y-m-d')] ?? 0.0,
                2
            );

            $shortage = round(
                max(0.0, $carry + $expected - $paid),
                2
            );

            $weeks[] = [
                'week_start' => $w->format('Y-m-d'),
                'week_end' => $weekEnd->format('Y-m-d'),
                'days_counted' => $days,
                'expected' => $expected,
                'carried_in' => round($carry, 2),
                'paid' => $paid,
                'shortage' => $shortage,
            ];

            $totalPaid += $paid;
            $carry = $shortage;
        }
    }

    $out = [
        'driver_id' => (int)$drv['id'],
        'full_name' => $drv['full_name'],
        'body_number' => $drv['body_number'],
        'daily_boundary' => $daily,
        'weekly_boundary' => round($daily * 7, 2),
        'total_paid' => round($totalPaid, 2),
        'outstanding_shortage' => round($carry, 2),
    ];

    if ($withWeeks) {
        $out['weeks'] = $weeks;
    }

    return $out;
}

// Find remittances not recorded by an operator.
function remittances_not_by_operator(): array
{
    return db()->query(
        "SELECT r.id, r.driver_id, r.date, r.amount,
                u.username AS recorded_by_username,
                u.role AS recorded_by_role
         FROM remittances r
         JOIN users u ON u.id = r.recorded_by
         WHERE u.role <> 'operator'
         ORDER BY r.id"
    )->fetchAll();
}
