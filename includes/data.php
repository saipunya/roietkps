<?php

require_once __DIR__ . '/loan-status.php';

function public_dashboard_value(PDO $db, string $sql, array $parameters = [])
{
    $query = $db->prepare($sql);
    $query->execute($parameters);
    return $query->fetchColumn();
}

function public_dashboard_month_label(string $monthKey): string
{
    $monthNames = [
        1 => 'ม.ค.',
        2 => 'ก.พ.',
        3 => 'มี.ค.',
        4 => 'เม.ย.',
        5 => 'พ.ค.',
        6 => 'มิ.ย.',
        7 => 'ก.ค.',
        8 => 'ส.ค.',
        9 => 'ก.ย.',
        10 => 'ต.ค.',
        11 => 'พ.ย.',
        12 => 'ธ.ค.',
    ];

    $date = DateTimeImmutable::createFromFormat('!Y-m', $monthKey);
    return $date ? $monthNames[(int) $date->format('n')] : $monthKey;
}

function load_public_dashboard_data(PDO $db, bool $includeRecentLoans = false, ?array $user = null): array
{
    $visibility = loan_visibility_scope($user);
    $visibleLoans = 'FROM loan_applications a LEFT JOIN loan_contracts lc ON lc.loan_application_id = a.id';
    $loanContract = 'JOIN loan_contracts lc ON lc.id = x.contract_id LEFT JOIN loan_applications a ON a.id = lc.loan_application_id';
    $cooperativeCount = (int) public_dashboard_value(
        $db,
        "SELECT COUNT(*) FROM cooperatives WHERE status = 'active'"
    );
    $approvedAmount = (float) public_dashboard_value(
        $db,
        "SELECT COALESCE(SUM(COALESCE(a.approved_amount, a.requested_amount)), 0) {$visibleLoans} WHERE a.status = 'approved' AND {$visibility}"
    );
    $approvedRequests = (int) public_dashboard_value(
        $db,
        "SELECT COUNT(*) {$visibleLoans} WHERE a.status = 'approved' AND {$visibility}"
    );
    $pendingRequests = (int) public_dashboard_value(
        $db,
        "SELECT COUNT(*) {$visibleLoans} WHERE a.status IN ('submitted', 'promotion_review', 'revision_requested', 'province_review') AND {$visibility}"
    );
    $principalPaid = (float) public_dashboard_value(
        $db,
        "SELECT COALESCE(SUM(x.principal_amount), 0) FROM repayments x {$loanContract} WHERE x.voided_at IS NULL AND {$visibility}"
    );
    $overdue = (int) public_dashboard_value(
        $db,
        "SELECT COUNT(DISTINCT x.contract_id) FROM repayment_schedules x {$loanContract} WHERE x.due_date < CURRENT_DATE() AND x.status IN ('scheduled', 'partial', 'overdue') AND {$visibility}"
    );
    $dueSoon = (int) public_dashboard_value(
        $db,
        "SELECT COUNT(DISTINCT x.contract_id) FROM repayment_schedules x {$loanContract} WHERE x.due_date BETWEEN CURRENT_DATE() AND DATE_ADD(CURRENT_DATE(), INTERVAL 30 DAY) AND x.status IN ('scheduled', 'partial') AND {$visibility}"
    );
    $waitingDocuments = (int) public_dashboard_value(
        $db,
        "SELECT COUNT(*) {$visibleLoans} WHERE a.status IN ('draft', 'submitted', 'promotion_review', 'revision_requested') AND {$visibility} AND (a.status = 'revision_requested' OR EXISTS (SELECT 1 FROM loan_documents d WHERE d.loan_application_id = a.id AND d.status = 'needs_revision' AND NOT EXISTS (SELECT 1 FROM loan_documents newer WHERE newer.replaces_document_id = d.id)))"
    );

    $currentMonth = new DateTimeImmutable('first day of this month 00:00:00');
    $monthKeys = [];
    for ($offset = 5; $offset >= 0; $offset--) {
        $monthKeys[] = $currentMonth->modify('-' . $offset . ' months')->format('Y-m');
    }
    $approvedByMonth = array_fill_keys($monthKeys, 0.0);
    $receivedByMonth = array_fill_keys($monthKeys, 0.0);
    $periodStart = $monthKeys[0] . '-01 00:00:00';

    $query = $db->prepare("SELECT DATE_FORMAT(a.approved_at, '%Y-%m') AS month_key, COALESCE(SUM(COALESCE(a.approved_amount, a.requested_amount)), 0) AS total {$visibleLoans} WHERE a.status = 'approved' AND a.approved_at >= ? AND {$visibility} GROUP BY month_key");
    $query->execute([$periodStart]);
    foreach ($query->fetchAll() as $row) {
        if (array_key_exists($row['month_key'], $approvedByMonth)) {
            $approvedByMonth[$row['month_key']] = round((float) $row['total'] / 1000000, 2);
        }
    }

    $query = $db->prepare("SELECT DATE_FORMAT(x.paid_at, '%Y-%m') AS month_key, COALESCE(SUM(x.principal_amount), 0) AS total FROM repayments x {$loanContract} WHERE x.paid_at >= ? AND x.voided_at IS NULL AND {$visibility} GROUP BY month_key");
    $query->execute([$periodStart]);
    foreach ($query->fetchAll() as $row) {
        if (array_key_exists($row['month_key'], $receivedByMonth)) {
            $receivedByMonth[$row['month_key']] = round((float) $row['total'] / 1000000, 2);
        }
    }

    $statusCounts = $db->query("SELECT
        SUM(a.status = 'draft') AS draft_count,
        SUM(a.status IN ('submitted', 'promotion_review', 'province_review')) AS pending_count,
        SUM(a.status = 'revision_requested') AS revision_count,
        SUM(a.status = 'approved' AND (lc.status IS NULL OR lc.status NOT IN ('completed', 'closed', 'cancelled'))) AS approved_count,
        SUM(a.status = 'approved' AND lc.status IN ('completed', 'closed')) AS completed_count,
        SUM(a.status = 'cancelled' OR lc.status = 'cancelled') AS cancelled_count,
        SUM(a.status = 'rejected') AS rejected_count
        {$visibleLoans} WHERE {$visibility}")->fetch() ?: [];

    $statusLabels = [
        'draft_count' => 'ฉบับร่าง',
        'pending_count' => 'เสนอขออนุมัติ',
        'revision_count' => 'ส่งกลับแก้ไข',
        'approved_count' => 'อนุมัติ',
        'completed_count' => 'เสร็จสิ้น',
        'cancelled_count' => 'ยกเลิก',
        'rejected_count' => 'ไม่อนุมัติ',
    ];
    if ($user === null || !account_is_admin($user)) {
        unset($statusLabels['cancelled_count']);
    }

    $recentLoans = [];
    if ($includeRecentLoans) {
        $query = $db->query("SELECT a.application_no, a.requested_amount, a.status, a.created_at, c.name AS organization_name, lc.status AS contract_status {$visibleLoans} JOIN cooperatives c ON c.id = a.cooperative_id WHERE {$visibility} ORDER BY a.created_at DESC, a.id DESC LIMIT 4");
        foreach ($query->fetchAll() as $row) {
            $lifecycle = loan_lifecycle_status($row['status'], $row['contract_status']);
            $recentLoans[] = [
                'application_no' => $row['application_no'],
                'organization_name' => $row['organization_name'],
                'amount' => (float) $row['requested_amount'],
                'date' => date('d/m/Y', strtotime($row['created_at'])),
                'status' => $lifecycle['label'],
            ];
        }
    }

    return [
        'summary' => [
            'cooperatives' => $cooperativeCount,
            'approved_amount' => round($approvedAmount / 1000000, 2),
            'approved_requests' => $approvedRequests,
            'pending_requests' => $pendingRequests,
            'principal_paid' => round($principalPaid / 1000000, 2),
            'overdue' => $overdue,
            'due_soon' => $dueSoon,
            'waiting_documents' => $waitingDocuments,
        ],
        'fund_flow' => [
            'labels' => array_map('public_dashboard_month_label', $monthKeys),
            'approved' => array_values($approvedByMonth),
            'received' => array_values($receivedByMonth),
        ],
        'request_status' => [
            'labels' => array_values($statusLabels),
            'values' => array_map(static fn ($key) => (int) ($statusCounts[$key] ?? 0), array_keys($statusLabels)),
        ],
        'recent_loans' => $recentLoans,
    ];
}
