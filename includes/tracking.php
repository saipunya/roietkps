<?php

require_once __DIR__ . '/loan-status.php';
require_once __DIR__ . '/loan-contract-documents.php';

$trackingError = '';
$trackingNotice = isset($_SESSION['tracking_notice']) ? (string) $_SESSION['tracking_notice'] : '';
unset($_SESSION['tracking_notice']);
$db = app_db();
$canRegisterContract = $page === 'contracts' && loan_contract_can_register($currentUser);
$canImportLinkedContract = $canRegisterContract && role_is_provincial($currentUser['role_code']);
$canManageContract = $page === 'contracts' && account_can($currentUser, 'contracts.manage');
$isContractAdmin = account_is_admin($currentUser);
$contractOrganizationScope = "c.status = 'active'";
$contractOrganizationParameters = [];
if (!$isContractAdmin) {
    $contractOrganizationScope .= ' AND c.province_id = ?';
    $contractOrganizationParameters[] = (int) $currentUser['province_id'];
}

$contractStatusLabels = loan_contract_status_labels();
$scheduleStatusLabels = [
    'scheduled' => 'รอชำระ',
    'partial' => 'ชำระบางส่วน',
    'paid' => 'ชำระแล้ว',
    'overdue' => 'ค้างชำระ',
    'waived' => 'ยกเว้น',
];
$followUpChannelLabels = [
    'phone' => 'โทรศัพท์',
    'line' => 'LINE',
    'email' => 'อีเมล',
    'letter' => 'หนังสือราชการ',
    'visit' => 'ลงพื้นที่',
    'other' => 'ช่องทางอื่น',
];
$followUpOutcomeLabels = [
    'contacted' => 'ติดต่อได้',
    'promised_payment' => 'รับปากจะชำระ',
    'no_response' => 'ยังติดต่อไม่ได้',
    'disputed' => 'ขอทบทวนยอด',
    'restructure_requested' => 'ขอปรับโครงสร้างหนี้',
    'other' => 'ผลอื่น',
];

function post_approval_scope(array $user): array
{
    if ($user['role_code'] === 'cooperative_user') {
        return ['lc.cooperative_id = ?', [(int) $user['cooperative_id']]];
    }
    if (role_has_province_wide_access($user['role_code'])) {
        return ['c.province_id = ?', [(int) $user['province_id']]];
    }
    if ($user['role_code'] === 'promotion_officer') {
        return ["(a.assigned_officer_id = ? OR EXISTS (SELECT 1 FROM organization_officer_assignments oa WHERE oa.cooperative_id = lc.cooperative_id AND oa.officer_user_id = ? AND (oa.ends_on IS NULL OR oa.ends_on >= CURRENT_DATE())))", [(int) $user['id'], (int) $user['id']]];
    }
    return ['1 = 1', []];
}

function post_approval_schema_ready(PDO $db): bool
{
    try {
        return (bool) $db->query("SHOW TABLES LIKE 'contract_follow_ups'")->fetchColumn();
    } catch (Throwable $exception) {
        return false;
    }
}

function post_approval_money(string $value, string $label, bool $allowZero = true): float
{
    if (!preg_match('/\A\d{1,12}(?:\.\d{1,2})?\z/', $value)) {
        throw new DomainException('กรุณากรอก' . $label . 'ให้ถูกต้อง');
    }
    $amount = (float) $value;
    if ((!$allowZero && $amount <= 0) || ($allowZero && $amount < 0)) {
        throw new DomainException('กรุณากรอก' . $label . 'ให้ถูกต้อง');
    }
    return $amount;
}

function post_approval_contract_terms(): array
{
    $principal = post_approval_money(post_text('principal_amount'), 'เงินต้นตามสัญญา', false);
    $rate = post_text('interest_rate');
    if (!preg_match('/\A\d{1,3}(?:\.\d{1,4})?\z/', $rate) || (float) $rate > 100) {
        throw new DomainException('กรุณากรอกอัตราดอกเบี้ยระหว่าง 0 ถึง 100 เปอร์เซ็นต์');
    }
    $term = filter_var(post_text('term_months'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 600]]);
    if ($term === false) {
        throw new DomainException('กรุณากรอกระยะเวลาสัญญา 1–600 เดือน');
    }
    return ['principal_amount' => $principal, 'interest_rate' => $rate, 'term_months' => $term];
}

function post_approval_contract_number(string $value, bool $required = false): ?string
{
    if ($value === '') {
        if ($required) {
            throw new DomainException('กรุณาระบุเลขที่สัญญา');
        }
        return null;
    }
    if (!preg_match('/\A[A-Za-z0-9._\/-]{1,50}\z/', $value)) {
        throw new DomainException('เลขที่สัญญาใช้ได้เฉพาะภาษาอังกฤษ ตัวเลข จุด ขีดกลาง ขีดล่าง และเครื่องหมายทับ');
    }
    return $value;
}

function post_approval_date(string $value, string $label, bool $required = true): ?string
{
    if ($value === '' && !$required) {
        return null;
    }
    $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value, new DateTimeZone('Asia/Bangkok'));
    $errors = DateTimeImmutable::getLastErrors();
    if (!$date || ($errors !== false && ($errors['warning_count'] > 0 || $errors['error_count'] > 0)) || $date->format('Y-m-d') !== $value) {
        throw new DomainException('กรุณากรอก' . $label . 'ให้ถูกต้อง');
    }
    return $value;
}

function post_approval_datetime(string $value, string $label): string
{
    $date = DateTimeImmutable::createFromFormat('!Y-m-d\TH:i', $value, new DateTimeZone('Asia/Bangkok'));
    $errors = DateTimeImmutable::getLastErrors();
    if (!$date || ($errors !== false && ($errors['warning_count'] > 0 || $errors['error_count'] > 0))) {
        throw new DomainException('กรุณากรอก' . $label . 'ให้ถูกต้อง');
    }
    return $date->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s');
}

function post_approval_datetime_input(?string $utcValue): string
{
    if (!$utcValue) {
        return '';
    }
    try {
        $date = new DateTimeImmutable($utcValue, new DateTimeZone('UTC'));
        return $date->setTimezone(new DateTimeZone('Asia/Bangkok'))->format('Y-m-d\TH:i');
    } catch (Throwable $exception) {
        return '';
    }
}

function post_approval_display_date(?string $value): string
{
    if (!$value) {
        return '—';
    }
    $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value);
    return $date ? $date->format('d/m/Y') : $value;
}

function post_approval_display_datetime(?string $utcValue): string
{
    if (!$utcValue) {
        return '—';
    }
    try {
        $date = new DateTimeImmutable($utcValue, new DateTimeZone('UTC'));
        return $date->setTimezone(new DateTimeZone('Asia/Bangkok'))->format('d/m/Y H:i') . ' น.';
    } catch (Throwable $exception) {
        return $utcValue;
    }
}

function post_approval_today(): string
{
    return (new DateTimeImmutable('today', new DateTimeZone('Asia/Bangkok')))->format('Y-m-d');
}

function post_approval_audit(PDO $db, int $actorId, string $action, string $entityType, int $entityId, ?array $oldValues, ?array $newValues): void
{
    $query = $db->prepare('INSERT INTO audit_logs (actor_user_id, action, entity_type, entity_id, old_values, new_values, ip_hash) VALUES (?, ?, ?, ?, ?, ?, ?)');
    $query->execute([
        $actorId,
        $action,
        $entityType,
        $entityId,
        $oldValues === null ? null : json_encode($oldValues, JSON_UNESCAPED_UNICODE),
        $newValues === null ? null : json_encode($newValues, JSON_UNESCAPED_UNICODE),
        hash('sha256', $_SERVER['REMOTE_ADDR'] ?? ''),
    ]);
}

function post_approval_contract_for_update(PDO $db, array $user, int $contractId): array
{
    [$scopeSql, $scopeParameters] = post_approval_scope($user);
    $scopeSql .= ' AND ' . loan_visibility_scope($user);
    $query = $db->prepare("SELECT lc.*, a.application_no, a.assigned_officer_id, a.admin_unlocked_at, c.name AS organization_name, c.province_id FROM loan_contracts lc LEFT JOIN loan_applications a ON a.id = lc.loan_application_id JOIN cooperatives c ON c.id = lc.cooperative_id WHERE lc.id = ? AND {$scopeSql} FOR UPDATE");
    $query->execute(array_merge([$contractId], $scopeParameters));
    $contract = $query->fetch();
    if (!$contract) {
        throw new DomainException('ไม่พบสัญญาหรือคุณไม่มีสิทธิ์เข้าถึงรายการนี้');
    }
    return $contract;
}

function post_approval_contract_transitions(string $status): array
{
    if (loan_contract_waits_for_disbursement($status)) {
        return [$status, 'cancelled'];
    }
    return $status === 'completed' ? ['completed', 'closed'] : [];
}

function post_approval_sync_schedule_status(PDO $db, int $scheduleId): ?string
{
    $query = $db->prepare('SELECT rs.due_date, rs.principal_due, rs.interest_due, rs.penalty_due, COALESCE(SUM(r.principal_amount), 0) AS principal_paid, COALESCE(SUM(r.interest_amount), 0) AS interest_paid, COALESCE(SUM(r.penalty_amount), 0) AS penalty_paid FROM repayment_schedules rs LEFT JOIN repayments r ON r.schedule_id = rs.id AND r.voided_at IS NULL WHERE rs.id = ? GROUP BY rs.id, rs.due_date, rs.principal_due, rs.interest_due, rs.penalty_due');
    $query->execute([$scheduleId]);
    $row = $query->fetch();
    if (!$row) {
        return null;
    }
    $paid = (float) $row['principal_paid'] + (float) $row['interest_paid'] + (float) $row['penalty_paid'];
    $complete = (float) $row['principal_paid'] + 0.009 >= (float) $row['principal_due']
        && (float) $row['interest_paid'] + 0.009 >= (float) $row['interest_due']
        && (float) $row['penalty_paid'] + 0.009 >= (float) $row['penalty_due'];
    $status = $complete ? 'paid' : ($paid > 0 ? 'partial' : ($row['due_date'] < post_approval_today() ? 'overdue' : 'scheduled'));
    $db->prepare('UPDATE repayment_schedules SET status = ?, paid_at = IF(? = \'paid\', COALESCE(paid_at, UTC_TIMESTAMP()), NULL) WHERE id = ?')->execute([$status, $status, $scheduleId]);
    return $status;
}

function post_approval_recalculate_contract(PDO $db, int $contractId): array
{
    $query = $db->prepare("SELECT lc.principal_amount, lc.status, COALESCE((SELECT SUM(r.principal_amount) FROM repayments r WHERE r.contract_id = lc.id AND r.voided_at IS NULL), 0) AS principal_paid, (SELECT COUNT(*) FROM repayment_schedules rs WHERE rs.contract_id = lc.id) AS schedule_count, (SELECT COUNT(*) FROM repayment_schedules rs WHERE rs.contract_id = lc.id AND rs.status NOT IN ('paid', 'waived')) AS pending_count FROM loan_contracts lc WHERE lc.id = ? FOR UPDATE");
    $query->execute([$contractId]);
    $contract = $query->fetch();
    if (!$contract) {
        throw new DomainException('ไม่พบสัญญาที่ต้องการคำนวณใหม่');
    }
    $remaining = max(0, (float) $contract['principal_amount'] - (float) $contract['principal_paid']);
    $allSchedulesSettled = (int) $contract['schedule_count'] === 0 || (int) $contract['pending_count'] === 0;
    $newStatus = $remaining <= 0.009 && $allSchedulesSettled ? 'completed' : 'active';
    $db->prepare('UPDATE loan_contracts SET outstanding_principal = ?, status = ? WHERE id = ?')->execute([$remaining, $newStatus, $contractId]);
    return ['remaining' => $remaining, 'status' => $newStatus];
}

$trackingSchemaReady = post_approval_schema_ready($db);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $postLimit = loan_document_ini_bytes('post_max_size');
    if ($postLimit > 0 && !$_POST && !$_FILES && (int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > $postLimit) {
        http_response_code(413);
        $trackingError = 'ขนาดไฟล์รวมเกินที่เซิร์ฟเวอร์รับได้ กรุณาแบ่งอัปโหลดเป็นชุดเล็กลง';
    } elseif (!csrf_valid($_POST['csrf_token'] ?? null)) {
        http_response_code(403);
        $trackingError = 'แบบฟอร์มไม่ถูกต้อง กรุณาลองใหม่';
    } else {
        $storedContractFiles = [];
        try {
            $operation = post_text('operation');
            $contractId = filter_var(post_text('contract_id'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) ?: 0;

            if ($operation === 'import_linked_contract') {
                if (!$canImportLinkedContract) {
                    throw new DomainException('คุณไม่มีสิทธิ์นำเข้าสัญญาจากคำขอกู้');
                }
                $applicationId = filter_var(post_text('application_id'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) ?: 0;
                $contractNo = post_approval_contract_number(post_text('contract_no'), true);
                $startDate = post_approval_date(post_text('start_date'), 'วันที่เริ่มสัญญา', false);
                $maturityDate = post_approval_date(post_text('maturity_date'), 'วันที่ครบกำหนดสัญญา', false);
                $db->beginTransaction();
                loan_post_approval_store($db, $currentUser, $applicationId, 'contract', $_FILES['contract_files'] ?? [], $storedContractFiles, true);

                $query = $db->prepare('SELECT id, maturity_date FROM loan_contracts WHERE loan_application_id = ? FOR UPDATE');
                $query->execute([$applicationId]);
                $contract = $query->fetch();
                $contractId = (int) $contract['id'];
                $maturityDate = $maturityDate ?? $contract['maturity_date'];
                if ($startDate && $maturityDate && $maturityDate <= $startDate) {
                    throw new DomainException('วันที่ครบกำหนดต้องอยู่หลังวันที่เริ่มสัญญา');
                }
                $db->prepare('UPDATE loan_contracts SET contract_no = ?, start_date = ?, maturity_date = ? WHERE id = ?')
                    ->execute([$contractNo, $startDate, $maturityDate, $contractId]);
                post_approval_audit($db, (int) $currentUser['id'], 'contract.import', 'loan_contract', $contractId, null,
                    ['application_id' => $applicationId, 'contract_no' => $contractNo, 'start_date' => $startDate, 'maturity_date' => $maturityDate, 'status' => 'pending_disbursement']);
                workflow_complete_tasks($db, 'contract_preparation', 'loan_application', $applicationId, (int) $currentUser['id']);
                $db->commit();
                $_SESSION['tracking_notice'] = 'นำเข้าสัญญาเงินกู้แล้ว สถานะยังไม่เบิกจ่าย';
                header('Location: dashboard.php?page=contracts&contract=' . $contractId, true, 303);
                exit;
            }

            if ($operation === 'create_manual_contract') {
                if (!$canRegisterContract) {
                    throw new DomainException('คุณไม่มีสิทธิ์เพิ่มสัญญาเงินกู้');
                }
                $cooperativeId = filter_var(post_text('cooperative_id'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) ?: 0;
                $contractNo = post_approval_contract_number(post_text('contract_no'), true);
                $terms = post_approval_contract_terms();
                $startDate = post_approval_date(post_text('start_date'), 'วันที่เริ่มสัญญา', false);
                $maturityDate = post_approval_date(post_text('maturity_date'), 'วันที่ครบกำหนดสัญญา', false);
                if ($startDate && $maturityDate && $maturityDate <= $startDate) {
                    throw new DomainException('วันที่ครบกำหนดต้องอยู่หลังวันที่เริ่มสัญญา');
                }
                $uploads = loan_document_prepare_batch($_FILES['contract_files'] ?? [], 0);
                $db->beginTransaction();
                $organization = $db->prepare("SELECT c.id FROM cooperatives c WHERE c.id = ? AND {$contractOrganizationScope} FOR UPDATE");
                $organization->execute(array_merge([$cooperativeId], $contractOrganizationParameters));
                if (!$organization->fetchColumn()) {
                    throw new DomainException('กรุณาเลือกหน่วยงานที่เปิดใช้งานและอยู่ในขอบเขตของบัญชี');
                }
                $query = $db->prepare("INSERT INTO loan_contracts
                    (cooperative_id, contract_no, principal_amount, interest_rate, term_months, start_date, maturity_date, outstanding_principal, status, created_by)
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'pending_disbursement', ?)");
                $query->execute([$cooperativeId, $contractNo, $terms['principal_amount'], $terms['interest_rate'], $terms['term_months'], $startDate, $maturityDate,
                    $terms['principal_amount'], (int) $currentUser['id']]);
                $contractId = (int) $db->lastInsertId();
                $contract = post_approval_contract_for_update($db, $currentUser, $contractId);
                loan_contract_store_documents($db, $currentUser, $contract, $uploads, $storedContractFiles);
                post_approval_audit($db, (int) $currentUser['id'], 'contract.create_manual', 'loan_contract', $contractId, null,
                    $terms + ['contract_no' => $contractNo, 'cooperative_id' => $cooperativeId, 'start_date' => $startDate, 'maturity_date' => $maturityDate, 'status' => 'pending_disbursement']);
                $db->commit();
                $_SESSION['tracking_notice'] = 'นำเข้าสัญญาเงินกู้แล้ว สถานะยังไม่เบิกจ่าย';
                header('Location: dashboard.php?page=contracts&contract=' . $contractId, true, 303);
                exit;
            }

            if ($operation === 'upload_manual_contract_documents') {
                if (!$canRegisterContract) {
                    throw new DomainException('คุณไม่มีสิทธิ์แนบไฟล์สัญญา');
                }
                $uploads = loan_document_prepare_batch($_FILES['contract_files'] ?? [], 0);
                $db->beginTransaction();
                $contract = post_approval_contract_for_update($db, $currentUser, $contractId);
                $attachedCount = loan_contract_store_documents($db, $currentUser, $contract, $uploads, $storedContractFiles);
                $db->commit();
                $_SESSION['tracking_notice'] = $attachedCount > 0 ? 'แนบไฟล์สัญญาเรียบร้อยแล้ว' : 'ไฟล์ที่เลือกมีอยู่ในสัญญานี้แล้ว';
                header('Location: dashboard.php?page=contracts&contract=' . $contractId . '#manual-contract-documents', true, 303);
                exit;
            }

            if ($operation === 'save_contract') {
                if (!$canManageContract) {
                    throw new DomainException('คุณไม่มีสิทธิ์จัดการสัญญา');
                }
                $contractNo = post_approval_contract_number(post_text('contract_no'));
                $startDate = post_approval_date(post_text('start_date'), 'วันที่เริ่มสัญญา', false);
                $maturityDate = post_approval_date(post_text('maturity_date'), 'วันที่ครบกำหนดสัญญา', false);
                $targetStatus = post_text('contract_status');
                $cancellationReason = post_text('cancellation_reason');
                if ($startDate && $maturityDate && $maturityDate <= $startDate) {
                    throw new DomainException('วันที่ครบกำหนดต้องอยู่หลังวันที่เริ่มสัญญา');
                }
                $db->beginTransaction();
                $contract = post_approval_contract_for_update($db, $currentUser, $contractId);
                if (!in_array($targetStatus, post_approval_contract_transitions($contract['status']), true)) {
                    throw new DomainException('ไม่สามารถเปลี่ยนสัญญาไปยังสถานะที่เลือกได้');
                }
                $isCancellation = $targetStatus === 'cancelled' && $contract['status'] !== 'cancelled';
                if ($isCancellation && (mb_strlen($cancellationReason, 'UTF-8') < 5 || mb_strlen($cancellationReason, 'UTF-8') > 1000)) {
                    throw new DomainException('กรุณาระบุเหตุผลการยกเลิกสัญญา 5–1,000 ตัวอักษร');
                }
                if ($contractNo === null && $contract['loan_application_id'] === null) {
                    throw new DomainException('กรุณาระบุเลขที่สัญญา');
                }
                if ($isCancellation) {
                    $query = $db->prepare("UPDATE loan_contracts SET contract_no = ?, start_date = ?, maturity_date = ?, status = 'cancelled', cancelled_at = UTC_TIMESTAMP(), cancelled_by = ?, cancellation_reason = ? WHERE id = ?");
                    $query->execute([$contractNo, $startDate, $maturityDate, (int) $currentUser['id'], $cancellationReason, $contractId]);
                } else {
                    $query = $db->prepare('UPDATE loan_contracts SET contract_no = ?, start_date = ?, maturity_date = ?, status = ? WHERE id = ?');
                    $query->execute([$contractNo, $startDate, $maturityDate, $targetStatus, $contractId]);
                }
                $oldValues = ['contract_no' => $contract['contract_no'], 'status' => $contract['status']];
                $newValues = ['contract_no' => $contractNo, 'status' => $targetStatus, 'reason' => $isCancellation ? $cancellationReason : null];
                if (!$isCancellation && loan_contract_can_edit_terms($currentUser, $contract)) {
                    $terms = post_approval_contract_terms();
                    $db->prepare('UPDATE loan_contracts SET principal_amount = ?, interest_rate = ?, term_months = ?, outstanding_principal = ? WHERE id = ?')
                        ->execute([$terms['principal_amount'], $terms['interest_rate'], $terms['term_months'], $terms['principal_amount'], $contractId]);
                    $oldValues += array_intersect_key($contract, $terms);
                    $newValues += $terms;
                }
                post_approval_audit($db, (int) $currentUser['id'], $isCancellation ? 'contract.cancel' : 'contract.update', 'loan_contract', $contractId, $oldValues, $newValues);
                if ($contract['loan_application_id'] !== null && $isCancellation && notification_schema_ready($db)) {
                    $db->prepare("UPDATE workflow_tasks SET status = 'cancelled', completed_at = COALESCE(completed_at, UTC_TIMESTAMP()), completed_by = ? WHERE task_type = 'contract_preparation' AND entity_type = 'loan_application' AND entity_id = ? AND status IN ('open', 'in_progress')")
                        ->execute([(int) $currentUser['id'], (int) $contract['loan_application_id']]);
                }
                if ($isCancellation) {
                    $recipients = notification_active_user_ids($db, 'cooperative_user', null, (int) $contract['cooperative_id']);
                    if (!empty($contract['assigned_officer_id'])) {
                        $recipients[] = (int) $contract['assigned_officer_id'];
                    }
                    $recipients = array_merge($recipients, notification_provincial_user_ids($db, (int) $contract['province_id']));
                    $recipients = array_values(array_filter(array_unique(array_map('intval', $recipients)), static function ($userId) use ($currentUser) {
                        return $userId > 0 && $userId !== (int) $currentUser['id'];
                    }));
                    notification_create_for_users($db, $recipients, 'contract_cancelled', 'สัญญาถูกยกเลิก', 'สัญญา ' . ($contractNo ?? $contract['application_no']) . ' ถูกยกเลิก: ' . mb_substr($cancellationReason, 0, 180, 'UTF-8'), 'urgent', 'dashboard.php?page=contracts&contract=' . $contractId, 'contract:' . $contractId . ':cancelled', 'loan_contract', $contractId);
                }
                $db->commit();
                $_SESSION['tracking_notice'] = $isCancellation ? 'ยกเลิกสัญญาแล้ว ระบบเก็บเหตุผลและประวัติการดำเนินการเรียบร้อย' : 'บันทึกข้อมูลสัญญาแล้ว';
                $contractTarget = $isCancellation && !account_is_admin($currentUser) ? '' : '&contract=' . $contractId;
                header('Location: dashboard.php?page=contracts' . $contractTarget, true, 303);
                exit;
            }

            if ($operation === 'activate_contract') {
                if (!$canManageContract) {
                    throw new DomainException('คุณไม่มีสิทธิ์บันทึกการเบิกจ่าย');
                }
                $disbursedAt = post_approval_datetime(post_text('disbursed_at'), 'วันและเวลาเบิกจ่าย');
                $db->beginTransaction();
                $contract = post_approval_contract_for_update($db, $currentUser, $contractId);
                if (!loan_contract_waits_for_disbursement($contract['status']) || $contract['disbursed_at'] !== null) {
                    throw new DomainException('สัญญานี้ไม่อยู่ในสถานะที่บันทึกการเบิกจ่ายได้');
                }
                if ($contract['admin_unlocked_at'] !== null) {
                    throw new DomainException('คำขอนี้กำลังแก้ไขข้อมูลที่อนุมัติ กรุณาบันทึกการเบิกจ่ายหลังระบบล็อกข้อมูลอีกครั้ง');
                }
                if (!$contract['contract_no'] || !$contract['start_date'] || !$contract['maturity_date']) {
                    throw new DomainException('กรุณาบันทึกเลขที่สัญญา วันที่เริ่ม และวันที่ครบกำหนดก่อนบันทึกการเบิกจ่าย');
                }
                $db->prepare("UPDATE loan_contracts SET status = 'active', disbursed_at = ?, locked_at = COALESCE(locked_at, UTC_TIMESTAMP()) WHERE id = ?")->execute([$disbursedAt, $contractId]);
                post_approval_audit($db, (int) $currentUser['id'], 'contract.disburse', 'loan_contract', $contractId, ['status' => $contract['status']], ['status' => 'active', 'disbursed_at' => $disbursedAt]);
                if ($contract['loan_application_id'] !== null) {
                    workflow_complete_tasks($db, 'contract_preparation', 'loan_application', (int) $contract['loan_application_id'], (int) $currentUser['id']);
                }
                $cooperativeUsers = notification_active_user_ids($db, 'cooperative_user', null, (int) $contract['cooperative_id']);
                notification_create_for_users($db, $cooperativeUsers, 'contract', 'สัญญาเริ่มใช้งานแล้ว', 'สัญญา ' . $contract['contract_no'] . ' บันทึกการเบิกจ่ายแล้ว กรุณาติดตามกำหนดชำระในระบบ', 'normal', 'dashboard.php?page=debt&contract=' . $contractId, 'contract:' . $contractId . ':active', 'loan_contract', $contractId);
                $db->commit();
                $_SESSION['tracking_notice'] = 'บันทึกการเบิกจ่ายและเปิดใช้งานสัญญาแล้ว กรุณาเพิ่มตารางชำระ';
                header('Location: dashboard.php?page=contracts&contract=' . $contractId, true, 303);
                exit;
            }

            if ($operation === 'save_schedule') {
                if (!account_can($currentUser, 'contracts.manage')) {
                    throw new DomainException('คุณไม่มีสิทธิ์จัดการตารางชำระ');
                }
                $scheduleId = filter_var(post_text('schedule_id'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) ?: 0;
                $installmentNo = filter_var(post_text('installment_no'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 600]]) ?: 0;
                $dueDate = post_approval_date(post_text('due_date'), 'วันครบกำหนด');
                $principalDue = post_approval_money(post_text('principal_due'), 'เงินต้น');
                $interestDue = post_approval_money(post_text('interest_due'), 'ดอกเบี้ย');
                $penaltyDue = post_approval_money(post_text('penalty_due'), 'ค่าปรับ');
                if (!$installmentNo || $principalDue + $interestDue + $penaltyDue <= 0) {
                    throw new DomainException('กรุณาระบุงวดและยอดที่ต้องชำระ');
                }
                $db->beginTransaction();
                $contract = post_approval_contract_for_update($db, $currentUser, $contractId);
                if ($contract['status'] !== 'active') {
                    throw new DomainException('เพิ่มตารางชำระได้เมื่อสัญญาอยู่ระหว่างชำระ');
                }
                if ($contract['start_date'] && $dueDate < $contract['start_date']) {
                    throw new DomainException('วันครบกำหนดงวดต้องไม่อยู่ก่อนวันเริ่มสัญญา');
                }
                $oldSchedule = null;
                if ($scheduleId) {
                    $query = $db->prepare('SELECT rs.* FROM repayment_schedules rs WHERE rs.id = ? AND rs.contract_id = ? FOR UPDATE');
                    $query->execute([$scheduleId, $contractId]);
                    $oldSchedule = $query->fetch();
                    if (!$oldSchedule) {
                        throw new DomainException('ไม่พบงวดชำระที่ต้องการแก้ไข');
                    }
                    $query = $db->prepare('SELECT COUNT(*) FROM repayments WHERE schedule_id = ? AND voided_at IS NULL');
                    $query->execute([$scheduleId]);
                    if ((int) $query->fetchColumn() > 0) {
                        throw new DomainException('งวดที่มีรายการรับชำระแล้วไม่สามารถแก้ไขได้');
                    }
                }
                $query = $db->prepare('SELECT COALESCE(SUM(principal_due), 0) FROM repayment_schedules WHERE contract_id = ? AND id <> ?');
                $query->execute([$contractId, $scheduleId]);
                if ((float) $query->fetchColumn() + $principalDue > (float) $contract['principal_amount'] + 0.009) {
                    throw new DomainException('ยอดเงินต้นรวมในตารางชำระเกินเงินต้นตามสัญญา');
                }
                $status = $dueDate < post_approval_today() ? 'overdue' : 'scheduled';
                if ($scheduleId) {
                    $query = $db->prepare('UPDATE repayment_schedules SET installment_no = ?, due_date = ?, principal_due = ?, interest_due = ?, penalty_due = ?, status = ?, paid_at = NULL WHERE id = ?');
                    $query->execute([$installmentNo, $dueDate, $principalDue, $interestDue, $penaltyDue, $status, $scheduleId]);
                } else {
                    $query = $db->prepare('INSERT INTO repayment_schedules (contract_id, installment_no, due_date, principal_due, interest_due, penalty_due, status) VALUES (?, ?, ?, ?, ?, ?, ?)');
                    $query->execute([$contractId, $installmentNo, $dueDate, $principalDue, $interestDue, $penaltyDue, $status]);
                    $scheduleId = (int) $db->lastInsertId();
                }
                post_approval_audit($db, (int) $currentUser['id'], $oldSchedule ? 'repayment_schedule.update' : 'repayment_schedule.create', 'repayment_schedule', $scheduleId, $oldSchedule ?: null, ['contract_id' => $contractId, 'installment_no' => $installmentNo, 'due_date' => $dueDate, 'principal_due' => $principalDue, 'interest_due' => $interestDue, 'penalty_due' => $penaltyDue]);
                $db->commit();
                $_SESSION['tracking_notice'] = $oldSchedule ? 'แก้ไขงวดชำระแล้ว' : 'เพิ่มงวดชำระแล้ว';
                header('Location: dashboard.php?page=contracts&contract=' . $contractId, true, 303);
                exit;
            }

            if (in_array($operation, ['record_repayment', 'correct_repayment'], true)) {
                if (!account_can($currentUser, 'repayments.record')) {
                    throw new DomainException('คุณไม่มีสิทธิ์บันทึกรับชำระ');
                }
                $isCorrection = $operation === 'correct_repayment';
                $originalRepaymentId = $isCorrection ? (filter_var(post_text('repayment_id'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) ?: 0) : 0;
                $correctionReason = $isCorrection ? post_text('correction_reason') : '';
                if ($isCorrection && (!$originalRepaymentId || mb_strlen($correctionReason, 'UTF-8') < 5 || mb_strlen($correctionReason, 'UTF-8') > 1000)) {
                    throw new DomainException('กรุณาระบุเหตุผลการแก้ไขรายการรับชำระ 5–1,000 ตัวอักษร');
                }
                $scheduleId = filter_var(post_text('schedule_id'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) ?: 0;
                $receiptNo = post_text('receipt_no');
                $paidAt = post_approval_datetime(post_text('paid_at'), 'วันและเวลารับชำระ');
                $principalAmount = post_approval_money(post_text('principal_amount'), 'เงินต้นรับชำระ');
                $interestAmount = post_approval_money(post_text('interest_amount'), 'ดอกเบี้ยรับชำระ');
                $penaltyAmount = post_approval_money(post_text('penalty_amount'), 'ค่าปรับรับชำระ');
                $paymentChannel = post_text('payment_channel');
                $note = post_text('payment_note');
                if (!preg_match('/\A[A-Za-z0-9._\/-]{1,50}\z/', $receiptNo)) {
                    throw new DomainException('เลขที่ใบรับใช้ได้เฉพาะภาษาอังกฤษ ตัวเลข จุด ขีดกลาง ขีดล่าง และเครื่องหมายทับ');
                }
                if ($principalAmount + $interestAmount + $penaltyAmount <= 0 || mb_strlen($paymentChannel, 'UTF-8') > 100 || mb_strlen($note, 'UTF-8') > 1000) {
                    throw new DomainException('กรุณาตรวจสอบยอดรับชำระและรายละเอียด');
                }
                $db->beginTransaction();
                $contract = post_approval_contract_for_update($db, $currentUser, $contractId);
                if ((!$isCorrection && $contract['status'] !== 'active') || ($isCorrection && !in_array($contract['status'], ['active', 'completed'], true))) {
                    throw new DomainException('สัญญาไม่อยู่ในสถานะที่บันทึกหรือแก้ไขรายการรับชำระได้');
                }
                $oldRepayment = null;
                if ($isCorrection) {
                    $query = $db->prepare('SELECT * FROM repayments WHERE id = ? AND contract_id = ? AND voided_at IS NULL FOR UPDATE');
                    $query->execute([$originalRepaymentId, $contractId]);
                    $oldRepayment = $query->fetch();
                    if (!$oldRepayment) {
                        throw new DomainException('ไม่พบรายการรับชำระที่แก้ไข หรือรายการถูกยกเลิกแล้ว');
                    }
                }
                if ($scheduleId) {
                    $query = $db->prepare('SELECT id FROM repayment_schedules WHERE id = ? AND contract_id = ? FOR UPDATE');
                    $query->execute([$scheduleId, $contractId]);
                    if (!$query->fetchColumn()) {
                        throw new DomainException('งวดชำระที่เลือกไม่อยู่ในสัญญานี้');
                    }
                }
                $query = $db->prepare('SELECT COALESCE(SUM(principal_amount), 0) FROM repayments WHERE contract_id = ? AND voided_at IS NULL AND id <> ?');
                $query->execute([$contractId, $originalRepaymentId]);
                if ((float) $query->fetchColumn() + $principalAmount > (float) $contract['principal_amount'] + 0.009) {
                    throw new DomainException('ยอดเงินต้นรับชำระรวมเกินเงินต้นตามสัญญา');
                }
                if ($oldRepayment) {
                    $db->prepare('UPDATE repayments SET voided_at = UTC_TIMESTAMP(), voided_by = ?, void_reason = ? WHERE id = ?')->execute([(int) $currentUser['id'], $correctionReason, $originalRepaymentId]);
                }
                $query = $db->prepare('INSERT INTO repayments (replaces_repayment_id, contract_id, schedule_id, receipt_no, paid_at, principal_amount, interest_amount, penalty_amount, payment_channel, note, recorded_by) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)');
                $query->execute([$originalRepaymentId ?: null, $contractId, $scheduleId ?: null, $receiptNo, $paidAt, $principalAmount, $interestAmount, $penaltyAmount, $paymentChannel ?: null, $note ?: null, $currentUser['id']]);
                $repaymentId = (int) $db->lastInsertId();
                $affectedSchedules = array_unique(array_filter([$scheduleId, (int) ($oldRepayment['schedule_id'] ?? 0)]));
                foreach ($affectedSchedules as $affectedScheduleId) {
                    $scheduleStatus = post_approval_sync_schedule_status($db, (int) $affectedScheduleId);
                    if ($scheduleStatus === 'paid') {
                        workflow_complete_tasks($db, 'repayment_followup', 'repayment_schedule', (int) $affectedScheduleId, (int) $currentUser['id']);
                    }
                }
                $contractResult = post_approval_recalculate_contract($db, $contractId);
                post_approval_audit($db, (int) $currentUser['id'], $isCorrection ? 'repayment.correct' : 'repayment.record', 'repayment', $repaymentId, $oldRepayment ?: null, ['contract_id' => $contractId, 'replaces_repayment_id' => $originalRepaymentId ?: null, 'schedule_id' => $scheduleId ?: null, 'receipt_no' => $receiptNo, 'principal_amount' => $principalAmount, 'interest_amount' => $interestAmount, 'penalty_amount' => $penaltyAmount, 'correction_reason' => $correctionReason ?: null]);
                $cooperativeUsers = notification_active_user_ids($db, 'cooperative_user', null, (int) $contract['cooperative_id']);
                notification_create_for_users($db, $cooperativeUsers, 'repayment', $isCorrection ? 'แก้ไขรายการรับชำระแล้ว' : 'บันทึกรับชำระแล้ว', 'สัญญา ' . ($contract['contract_no'] ?? $contract['application_no']) . ' รับชำระรวม ' . number_format($principalAmount + $interestAmount + $penaltyAmount, 2) . ' บาท', 'normal', 'dashboard.php?page=debt&contract=' . $contractId, 'repayment:' . $repaymentId . ':' . ($isCorrection ? 'corrected' : 'recorded'), 'repayment', $repaymentId);
                $db->commit();
                $_SESSION['tracking_notice'] = $isCorrection ? 'บันทึกรายการรับชำระฉบับแก้ไขแล้ว โดยเก็บรายการเดิมไว้ในประวัติ' : ($contractResult['status'] === 'completed' ? 'บันทึกรับชำระแล้วและเงินต้นครบตามสัญญา' : 'บันทึกรับชำระแล้ว');
                header('Location: dashboard.php?page=debt&contract=' . $contractId, true, 303);
                exit;
            }

            if ($operation === 'void_repayment') {
                if (!account_can($currentUser, 'repayments.record')) {
                    throw new DomainException('คุณไม่มีสิทธิ์ยกเลิกรายการรับชำระ');
                }
                $repaymentId = filter_var(post_text('repayment_id'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) ?: 0;
                $voidReason = post_text('void_reason');
                if (!$repaymentId || mb_strlen($voidReason, 'UTF-8') < 5 || mb_strlen($voidReason, 'UTF-8') > 1000) {
                    throw new DomainException('กรุณาระบุเหตุผลการยกเลิก 5–1,000 ตัวอักษร');
                }
                $db->beginTransaction();
                $contract = post_approval_contract_for_update($db, $currentUser, $contractId);
                if (!in_array($contract['status'], ['active', 'completed'], true)) {
                    throw new DomainException('สัญญาไม่อยู่ในสถานะที่ยกเลิกรายการรับชำระได้');
                }
                $query = $db->prepare('SELECT * FROM repayments WHERE id = ? AND contract_id = ? AND voided_at IS NULL FOR UPDATE');
                $query->execute([$repaymentId, $contractId]);
                $repayment = $query->fetch();
                if (!$repayment) {
                    throw new DomainException('ไม่พบรายการรับชำระ หรือรายการถูกยกเลิกแล้ว');
                }
                $db->prepare('UPDATE repayments SET voided_at = UTC_TIMESTAMP(), voided_by = ?, void_reason = ? WHERE id = ?')->execute([(int) $currentUser['id'], $voidReason, $repaymentId]);
                if ($repayment['schedule_id']) {
                    post_approval_sync_schedule_status($db, (int) $repayment['schedule_id']);
                }
                post_approval_recalculate_contract($db, $contractId);
                post_approval_audit($db, (int) $currentUser['id'], 'repayment.void', 'repayment', $repaymentId, $repayment, ['void_reason' => $voidReason]);
                $db->commit();
                $_SESSION['tracking_notice'] = 'ยกเลิกรายการรับชำระแล้ว รายการเดิมยังคงอยู่ในประวัติ';
                header('Location: dashboard.php?page=debt&contract=' . $contractId, true, 303);
                exit;
            }

            if (in_array($operation, ['record_follow_up', 'correct_follow_up'], true)) {
                if (!account_can($currentUser, 'debt.record_follow_up') || !$trackingSchemaReady) {
                    throw new DomainException('คุณไม่มีสิทธิ์บันทึกผลติดตามหรือยังไม่ติดตั้งฐานข้อมูลส่วนติดตาม');
                }
                $isCorrection = $operation === 'correct_follow_up';
                $originalFollowUpId = $isCorrection ? (filter_var(post_text('follow_up_id'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) ?: 0) : 0;
                $correctionReason = $isCorrection ? post_text('correction_reason') : '';
                if ($isCorrection && (!$originalFollowUpId || mb_strlen($correctionReason, 'UTF-8') < 5 || mb_strlen($correctionReason, 'UTF-8') > 1000)) {
                    throw new DomainException('กรุณาระบุเหตุผลการแก้ไขบันทึกติดตาม 5–1,000 ตัวอักษร');
                }
                $scheduleId = filter_var(post_text('schedule_id'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) ?: 0;
                $followedUpAt = post_approval_datetime(post_text('followed_up_at'), 'วันและเวลาติดตาม');
                $channel = post_text('follow_up_channel');
                $outcome = post_text('follow_up_outcome');
                $note = post_text('follow_up_note');
                $nextDate = post_approval_date(post_text('next_follow_up_date'), 'วันที่ติดตามครั้งถัดไป', false);
                $channels = ['phone', 'line', 'email', 'letter', 'visit', 'other'];
                $outcomes = ['contacted', 'promised_payment', 'no_response', 'disputed', 'restructure_requested', 'other'];
                if (!in_array($channel, $channels, true) || !in_array($outcome, $outcomes, true) || $note === '' || mb_strlen($note, 'UTF-8') > 2000) {
                    throw new DomainException('กรุณาระบุผลการติดตามให้ครบถ้วน');
                }
                $db->beginTransaction();
                $contract = post_approval_contract_for_update($db, $currentUser, $contractId);
                if (!in_array($contract['status'], ['active', 'completed'], true)) {
                    throw new DomainException('สัญญานี้ยังไม่อยู่ในขั้นตอนติดตามการชำระ');
                }
                $oldFollowUp = null;
                if ($isCorrection) {
                    $query = $db->prepare('SELECT * FROM contract_follow_ups WHERE id = ? AND contract_id = ? AND voided_at IS NULL FOR UPDATE');
                    $query->execute([$originalFollowUpId, $contractId]);
                    $oldFollowUp = $query->fetch();
                    if (!$oldFollowUp) {
                        throw new DomainException('ไม่พบบันทึกติดตามที่แก้ไข หรือรายการถูกยกเลิกแล้ว');
                    }
                }
                if ($scheduleId) {
                    $query = $db->prepare('SELECT id FROM repayment_schedules WHERE id = ? AND contract_id = ?');
                    $query->execute([$scheduleId, $contractId]);
                    if (!$query->fetchColumn()) {
                        throw new DomainException('งวดชำระที่เลือกไม่อยู่ในสัญญานี้');
                    }
                }
                if ($oldFollowUp) {
                    $db->prepare('UPDATE contract_follow_ups SET voided_at = UTC_TIMESTAMP(), voided_by = ?, void_reason = ? WHERE id = ?')->execute([(int) $currentUser['id'], $correctionReason, $originalFollowUpId]);
                }
                $query = $db->prepare('INSERT INTO contract_follow_ups (replaces_follow_up_id, contract_id, schedule_id, followed_up_at, channel, outcome, note, next_follow_up_date, created_by) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)');
                $query->execute([$originalFollowUpId ?: null, $contractId, $scheduleId ?: null, $followedUpAt, $channel, $outcome, $note, $nextDate, $currentUser['id']]);
                $followUpId = (int) $db->lastInsertId();
                post_approval_audit($db, (int) $currentUser['id'], $isCorrection ? 'debt.follow_up_correct' : 'debt.follow_up', 'contract_follow_up', $followUpId, $oldFollowUp ?: null, ['contract_id' => $contractId, 'replaces_follow_up_id' => $originalFollowUpId ?: null, 'schedule_id' => $scheduleId ?: null, 'outcome' => $outcome, 'next_follow_up_date' => $nextDate, 'correction_reason' => $correctionReason ?: null]);
                if (notification_schema_ready($db)) {
                    $query = $db->prepare("UPDATE workflow_tasks SET status = 'completed', completed_at = UTC_TIMESTAMP(), completed_by = ? WHERE task_type = 'debt_follow_up' AND entity_type = 'loan_contract' AND entity_id = ? AND assigned_user_id = ? AND status IN ('open', 'in_progress')");
                    $query->execute([$currentUser['id'], $contractId, $currentUser['id']]);
                }
                if ($nextDate) {
                    $nextDueAt = (new DateTimeImmutable($nextDate . ' 09:00:00', new DateTimeZone('Asia/Bangkok')))
                        ->setTimezone(new DateTimeZone('UTC'))
                        ->format('Y-m-d H:i:s');
                    workflow_task_upsert($db, [
                        'task_type' => 'debt_follow_up',
                        'entity_type' => 'loan_contract',
                        'entity_id' => $contractId,
                        'cooperative_id' => (int) $contract['cooperative_id'],
                        'province_id' => (int) $contract['province_id'],
                        'assigned_user_id' => (int) $currentUser['id'],
                        'title' => 'ติดตามสัญญา ' . ($contract['contract_no'] ?? $contract['application_no']),
                        'description' => $contract['organization_name'],
                        'priority' => 'warning',
                        'due_at' => $nextDueAt,
                        'action_url' => 'dashboard.php?page=debt&contract=' . $contractId,
                        'source_key' => 'follow-up:' . $followUpId . ':user:' . (int) $currentUser['id'],
                    ]);
                }
                $db->commit();
                $_SESSION['tracking_notice'] = $isCorrection ? 'บันทึกผลติดตามฉบับแก้ไขแล้ว โดยเก็บรายการเดิมไว้ในประวัติ' : 'บันทึกผลการติดตามแล้ว';
                header('Location: dashboard.php?page=debt&contract=' . $contractId, true, 303);
                exit;
            }

            if ($operation === 'void_follow_up') {
                if (!account_can($currentUser, 'debt.record_follow_up') || !$trackingSchemaReady) {
                    throw new DomainException('คุณไม่มีสิทธิ์ยกเลิกบันทึกติดตาม');
                }
                $followUpId = filter_var(post_text('follow_up_id'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) ?: 0;
                $voidReason = post_text('void_reason');
                if (!$followUpId || mb_strlen($voidReason, 'UTF-8') < 5 || mb_strlen($voidReason, 'UTF-8') > 1000) {
                    throw new DomainException('กรุณาระบุเหตุผลการยกเลิก 5–1,000 ตัวอักษร');
                }
                $db->beginTransaction();
                post_approval_contract_for_update($db, $currentUser, $contractId);
                $query = $db->prepare('SELECT * FROM contract_follow_ups WHERE id = ? AND contract_id = ? AND voided_at IS NULL FOR UPDATE');
                $query->execute([$followUpId, $contractId]);
                $followUp = $query->fetch();
                if (!$followUp) {
                    throw new DomainException('ไม่พบบันทึกติดตาม หรือรายการถูกยกเลิกแล้ว');
                }
                $db->prepare('UPDATE contract_follow_ups SET voided_at = UTC_TIMESTAMP(), voided_by = ?, void_reason = ? WHERE id = ?')->execute([(int) $currentUser['id'], $voidReason, $followUpId]);
                post_approval_audit($db, (int) $currentUser['id'], 'debt.follow_up_void', 'contract_follow_up', $followUpId, $followUp, ['void_reason' => $voidReason]);
                $db->commit();
                $_SESSION['tracking_notice'] = 'ยกเลิกบันทึกติดตามแล้ว รายการเดิมยังคงอยู่ในประวัติ';
                header('Location: dashboard.php?page=debt&contract=' . $contractId, true, 303);
                exit;
            }
        } catch (Throwable $exception) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            if ($storedContractFiles) {
                loan_document_remove_stored_files($storedContractFiles);
            }
            if ($exception instanceof DomainException) {
                http_response_code(422);
                $trackingError = $exception->getMessage();
            } elseif ($exception instanceof PDOException && (int) ($exception->errorInfo[1] ?? 0) === 1062) {
                http_response_code(422);
                $trackingError = 'เลขที่สัญญา เลขที่ใบรับ หรืองวดชำระซ้ำกับข้อมูลเดิม';
            } else {
                throw $exception;
            }
        }
    }
}

[$trackingScopeSql, $trackingScopeParameters] = post_approval_scope($currentUser);
$trackingScopeSql .= ' AND ' . loan_visibility_scope($currentUser);
$overdueUpdate = $db->prepare("UPDATE repayment_schedules rs JOIN loan_contracts lc ON lc.id = rs.contract_id LEFT JOIN loan_applications a ON a.id = lc.loan_application_id JOIN cooperatives c ON c.id = lc.cooperative_id SET rs.status = 'overdue' WHERE rs.due_date < CURRENT_DATE() AND rs.status = 'scheduled' AND {$trackingScopeSql}");
$overdueUpdate->execute($trackingScopeParameters);

$query = $db->prepare("SELECT
    lc.*, a.application_no, a.purpose, a.assigned_officer_id, a.admin_unlocked_at,
    c.name AS organization_name, c.province_id, u.full_name AS officer_name, canceller.full_name AS cancelled_by_name,
    (SELECT COUNT(*) FROM repayment_schedules rs WHERE rs.contract_id = lc.id) AS schedule_count,
    (SELECT COUNT(*) FROM repayment_schedules rs WHERE rs.contract_id = lc.id AND (rs.status = 'overdue' OR (rs.due_date < CURRENT_DATE() AND rs.status IN ('scheduled', 'partial')))) AS overdue_count,
    (SELECT MIN(rs.due_date) FROM repayment_schedules rs WHERE rs.contract_id = lc.id AND rs.status IN ('scheduled', 'partial', 'overdue')) AS next_due_date,
    (SELECT COALESCE(SUM(r.principal_amount), 0) FROM repayments r WHERE r.contract_id = lc.id AND r.voided_at IS NULL) AS principal_paid
    FROM loan_contracts lc
    LEFT JOIN loan_applications a ON a.id = lc.loan_application_id
    JOIN cooperatives c ON c.id = lc.cooperative_id
    LEFT JOIN users u ON u.id = a.assigned_officer_id
    LEFT JOIN users canceller ON canceller.id = lc.cancelled_by
    WHERE {$trackingScopeSql}
    ORDER BY FIELD(lc.status, 'active', 'pending_disbursement', 'signed', 'awaiting_signature', 'pending_review', 'draft', 'awaiting_preparation', 'completed', 'closed', 'cancelled'), COALESCE(lc.maturity_date, '9999-12-31'), lc.id DESC");
$query->execute($trackingScopeParameters);
$contractRows = $query->fetchAll();

$showContractRegistration = $canRegisterContract && (($_GET['action'] ?? '') === 'new'
    || ($_SERVER['REQUEST_METHOD'] === 'POST' && in_array(post_text('operation'), ['create_manual_contract', 'import_linked_contract'], true)));
$importFromApplication = $canImportLinkedContract && ($_GET['source'] ?? 'application') !== 'direct';
$contractRegistrationOrganizations = [];
$contractRegistrationApplications = [];
if ($showContractRegistration && $importFromApplication) {
    $query = $db->prepare("SELECT a.id, a.application_no, c.name AS organization_name
        FROM loan_applications a JOIN cooperatives c ON c.id = a.cooperative_id
        LEFT JOIN loan_contracts lc ON lc.loan_application_id = a.id
        WHERE c.province_id = ? AND a.status = 'approved' AND a.admin_unlocked_at IS NULL AND lc.id IS NULL
        ORDER BY a.approved_at DESC, a.id DESC");
    $query->execute([(int) $currentUser['province_id']]);
    $contractRegistrationApplications = $query->fetchAll();
} elseif ($showContractRegistration) {
    $query = $db->prepare("SELECT c.id, c.name, p.name AS province_name FROM cooperatives c JOIN provinces p ON p.id = c.province_id
        WHERE {$contractOrganizationScope} ORDER BY c.name, p.name, c.id");
    $query->execute($contractOrganizationParameters);
    $contractRegistrationOrganizations = $query->fetchAll();
}

$trackingSummary = ['total' => count($contractRows), 'preparation' => 0, 'active' => 0, 'overdue' => 0, 'outstanding' => 0.0];
foreach ($contractRows as $contractRow) {
    if (loan_contract_waits_for_disbursement($contractRow['status'])) {
        $trackingSummary['preparation']++;
    }
    if ($contractRow['status'] === 'active') {
        $trackingSummary['active']++;
        $trackingSummary['outstanding'] += (float) $contractRow['outstanding_principal'];
    }
    $trackingSummary['overdue'] += (int) $contractRow['overdue_count'];
}

$selectedContractId = isset($_GET['contract']) && is_scalar($_GET['contract']) ? (int) $_GET['contract'] : 0;
$selectedContract = null;
foreach ($contractRows as $contractRow) {
    if ((int) $contractRow['id'] === $selectedContractId) {
        $selectedContract = $contractRow;
        break;
    }
}

$repaymentSchedules = [];
$repaymentRows = [];
$followUpRows = [];
$scheduleEdit = null;
$repaymentEdit = null;
$repaymentVoid = null;
$followUpEdit = null;
$followUpVoid = null;
$manualContractDocuments = [];
$canViewManualContractDocuments = $page === 'contracts' && $selectedContract && $selectedContract['loan_application_id'] === null
    && ($isContractAdmin || account_can($currentUser, 'loans.view'));
$nextInstallmentNo = 1;
if ($selectedContract) {
    if ($canViewManualContractDocuments) {
        $query = $db->prepare('SELECT d.id, d.original_name, d.file_size, d.created_at, u.full_name AS uploader_name
            FROM loan_contract_documents d JOIN users u ON u.id = d.uploaded_by WHERE d.contract_id = ? ORDER BY d.created_at DESC, d.id DESC');
        $query->execute([$selectedContract['id']]);
        $manualContractDocuments = $query->fetchAll();
    }
    $query = $db->prepare('SELECT rs.*, (SELECT COALESCE(SUM(r.principal_amount), 0) FROM repayments r WHERE r.schedule_id = rs.id AND r.voided_at IS NULL) AS principal_paid, (SELECT COALESCE(SUM(r.interest_amount), 0) FROM repayments r WHERE r.schedule_id = rs.id AND r.voided_at IS NULL) AS interest_paid, (SELECT COALESCE(SUM(r.penalty_amount), 0) FROM repayments r WHERE r.schedule_id = rs.id AND r.voided_at IS NULL) AS penalty_paid FROM repayment_schedules rs WHERE rs.contract_id = ? ORDER BY rs.installment_no, rs.due_date, rs.id');
    $query->execute([$selectedContract['id']]);
    $repaymentSchedules = $query->fetchAll();
    if ($repaymentSchedules) {
        $nextInstallmentNo = max(array_map(function ($row) { return (int) $row['installment_no']; }, $repaymentSchedules)) + 1;
    }
    $scheduleEditId = isset($_GET['schedule']) && is_scalar($_GET['schedule']) ? (int) $_GET['schedule'] : 0;
    foreach ($repaymentSchedules as $scheduleRow) {
        if ((int) $scheduleRow['id'] === $scheduleEditId && (float) $scheduleRow['principal_paid'] + (float) $scheduleRow['interest_paid'] + (float) $scheduleRow['penalty_paid'] <= 0) {
            $scheduleEdit = $scheduleRow;
            break;
        }
    }
    $query = $db->prepare('SELECT r.*, rs.installment_no, u.full_name AS recorder_name FROM repayments r LEFT JOIN repayment_schedules rs ON rs.id = r.schedule_id JOIN users u ON u.id = r.recorded_by WHERE r.contract_id = ? ORDER BY r.paid_at DESC, r.id DESC');
    $query->execute([$selectedContract['id']]);
    $repaymentRows = $query->fetchAll();
    if ($trackingSchemaReady) {
        $query = $db->prepare('SELECT f.*, rs.installment_no, u.full_name AS creator_name FROM contract_follow_ups f LEFT JOIN repayment_schedules rs ON rs.id = f.schedule_id JOIN users u ON u.id = f.created_by WHERE f.contract_id = ? ORDER BY f.followed_up_at DESC, f.id DESC');
        $query->execute([$selectedContract['id']]);
        $followUpRows = $query->fetchAll();
    }
    $repaymentEditId = isset($_GET['payment_edit']) && is_scalar($_GET['payment_edit']) ? (int) $_GET['payment_edit'] : 0;
    $repaymentVoidId = isset($_GET['payment_void']) && is_scalar($_GET['payment_void']) ? (int) $_GET['payment_void'] : 0;
    foreach ($repaymentRows as $repaymentRow) {
        if ($repaymentRow['voided_at'] === null && (int) $repaymentRow['id'] === $repaymentEditId) {
            $repaymentEdit = $repaymentRow;
        }
        if ($repaymentRow['voided_at'] === null && (int) $repaymentRow['id'] === $repaymentVoidId) {
            $repaymentVoid = $repaymentRow;
        }
    }
    $followUpEditId = isset($_GET['followup_edit']) && is_scalar($_GET['followup_edit']) ? (int) $_GET['followup_edit'] : 0;
    $followUpVoidId = isset($_GET['followup_void']) && is_scalar($_GET['followup_void']) ? (int) $_GET['followup_void'] : 0;
    foreach ($followUpRows as $followUpRow) {
        if ($followUpRow['voided_at'] === null && (int) $followUpRow['id'] === $followUpEditId) {
            $followUpEdit = $followUpRow;
        }
        if ($followUpRow['voided_at'] === null && (int) $followUpRow['id'] === $followUpVoidId) {
            $followUpVoid = $followUpRow;
        }
    }
}

$nowBangkok = new DateTimeImmutable('now', new DateTimeZone('Asia/Bangkok'));
$defaultDatetimeInput = $nowBangkok->format('Y-m-d\TH:i');
