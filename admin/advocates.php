<?php
// admin/advocates.php - Manage Advocates Directory
$pageTitle = "Manage Advocates";
require_once __DIR__ . '/includes/admin_header.php';

$db = getDB();
$states = getStates();

$msg = '';
$err = '';

// Handle Manual Verification Actions
$action = sanitize($_GET['action'] ?? '');
$actId = (int)($_GET['id'] ?? 0);

if ($actId > 0 && ($action === 'verify' || $action === 'block' || $action === 'reset_pending')) {
    try {
        if ($action === 'verify') {
            $up = $db->prepare("UPDATE advocate SET type = 'ACTIVE', plan_type = 'verified', status = 'ACTIVE', updated_at = NOW() WHERE id = ?");
            $up->execute([$actId]);
            recordAdvocateProfileUpdate($actId, ['type' => 'Manually verified and approved via admin directory'], 'admin');

            // Dispatch approval SMS if function exists
            if (function_exists('sendAdvocateProfileApprovedSMS')) {
                @sendAdvocateProfileApprovedSMS($actId);
            }
            $msg = "Advocate #{$actId} has been successfully verified & approved! Profile is now active.";
        } elseif ($action === 'block') {
            $up = $db->prepare("UPDATE advocate SET type = 'BLOCK', status = 'BLOCKED', updated_at = NOW() WHERE id = ?");
            $up->execute([$actId]);
            recordAdvocateProfileUpdate($actId, ['type' => 'Manually blocked via admin directory'], 'admin');
            if (function_exists('sendAdvocateProfileNotActiveSMS')) {
                @sendAdvocateProfileNotActiveSMS($actId);
            }
            $msg = "Advocate #{$actId} has been blocked. (DLT SMS: Not ACTIVE sent)";
        } elseif ($action === 'reset_pending') {
            $up = $db->prepare("UPDATE advocate SET type = 'PENDING', updated_at = NOW() WHERE id = ?");
            $up->execute([$actId]);
            recordAdvocateProfileUpdate($actId, ['type' => 'Reset to pending verification'], 'admin');
            if (function_exists('sendAdvocateProfileNotActiveSMS')) {
                @sendAdvocateProfileNotActiveSMS($actId);
            }
            $msg = "Advocate #{$actId} set to pending verification. (DLT SMS: Not ACTIVE sent)";
        }
        // Invalidate cached stats so counters refresh immediately
        unset($_SESSION['admin_dashboard_stats'], $_SESSION['admin_dashboard_stats_time'], $_SESSION['admin_nav_counts'], $_SESSION['admin_nav_counts_time']);
    } catch (Exception $e) {
        $err = "Action failed: " . $e->getMessage();
    }
}

// Handle Bulk Actions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    @set_time_limit(300);
    @ini_set('max_execution_time', '300');

    $bulkAction = sanitize($_POST['bulk_action'] ?? '');
    $isAllPending = !empty($_POST['bulk_action_all_pending']);
    $selectedIds = isset($_POST['selected_ids']) && is_array($_POST['selected_ids']) 
        ? array_filter(array_map('intval', $_POST['selected_ids'])) 
        : [];

    if ($isAllPending) {
        $bulkAction = 'all_pending_docs';
    }

    if (empty($bulkAction)) {
        $err = "Please select a bulk action to perform.";
    } elseif (!$isAllPending && empty($selectedIds)) {
        $err = "Please select at least one advocate using the checkboxes.";
    } else {
        try {
            $processedCount = 0;
            $smsSuccessCount = 0;
            $smsFailCount = 0;

            if ($bulkAction === 'all_pending_docs') {
                $stmtPending = $db->prepare("SELECT id, name, mobile, plan_type, type, status FROM advocate WHERE type = 'PENDING' AND mobile IS NOT NULL AND mobile != '' ORDER BY id DESC LIMIT 150");
                $stmtPending->execute();
                $pendingAdvs = $stmtPending->fetchAll(PDO::FETCH_ASSOC);

                foreach ($pendingAdvs as $pAdv) {
                    $processedCount++;
                    $res = sendAdvocateProfileNotActiveSMS($pAdv, 'PENDING for Documents');
                    if (!empty($res['success'])) {
                        $smsSuccessCount++;
                    } else {
                        $smsFailCount++;
                    }
                }
                $msg = "Batch Docs SMS dispatched to {$processedCount} pending advocate(s): {$smsSuccessCount} sent successfully" . ($smsFailCount > 0 ? ", {$smsFailCount} failed." : ".");
            } elseif (!empty($selectedIds)) {
                $inClause = implode(',', array_fill(0, count($selectedIds), '?'));
                $stmtSel = $db->prepare("SELECT id, name, mobile, plan_type, type, status FROM advocate WHERE id IN ($inClause)");
                $stmtSel->execute($selectedIds);
                $targetAdvs = $stmtSel->fetchAll(PDO::FETCH_ASSOC);

                if (empty($targetAdvs)) {
                    $err = "No matching advocate records found for the selected IDs.";
                } else {
                    foreach ($targetAdvs as $tAdv) {
                        $advId = (int)$tAdv['id'];
                        $processedCount++;

                        if ($bulkAction === 'bulk_sms_docs') {
                            $res = sendAdvocateProfileNotActiveSMS($tAdv, 'PENDING for Documents');
                            if (!empty($res['success'])) $smsSuccessCount++; else $smsFailCount++;
                        } elseif ($bulkAction === 'bulk_sms_update') {
                            $res = sendAdvocatePlanSMS($tAdv, 'ACTIVE update it in myadv.in');
                            if (!empty($res['success'])) $smsSuccessCount++; else $smsFailCount++;
                        } elseif ($bulkAction === 'bulk_approve_sms') {
                            $up = $db->prepare("UPDATE advocate SET type = 'ACTIVE', plan_type = 'verified', status = 'ACTIVE', updated_at = NOW() WHERE id = ?");
                            $up->execute([$advId]);
                            recordAdvocateProfileUpdate($advId, ['type' => 'Bulk verified and approved via admin directory'], 'admin');
                            $res = sendAdvocatePlanSMS($tAdv, 'ACTIVE update it in myadv.in');
                            if (!empty($res['success'])) $smsSuccessCount++; else $smsFailCount++;
                        } elseif ($bulkAction === 'bulk_pending_sms') {
                            $up = $db->prepare("UPDATE advocate SET type = 'PENDING', updated_at = NOW() WHERE id = ?");
                            $up->execute([$advId]);
                            recordAdvocateProfileUpdate($advId, ['type' => 'Bulk reset to pending verification'], 'admin');
                            $res = sendAdvocateProfileNotActiveSMS($tAdv, 'PENDING for Documents');
                            if (!empty($res['success'])) $smsSuccessCount++; else $smsFailCount++;
                        } elseif ($bulkAction === 'bulk_approve_only') {
                            $up = $db->prepare("UPDATE advocate SET type = 'ACTIVE', plan_type = 'verified', status = 'ACTIVE', updated_at = NOW() WHERE id = ?");
                            $up->execute([$advId]);
                            recordAdvocateProfileUpdate($advId, ['type' => 'Bulk approved (no SMS) via admin directory'], 'admin');
                        } elseif ($bulkAction === 'bulk_block') {
                            $up = $db->prepare("UPDATE advocate SET type = 'BLOCK', status = 'BLOCKED', updated_at = NOW() WHERE id = ?");
                            $up->execute([$advId]);
                            recordAdvocateProfileUpdate($advId, ['type' => 'Bulk blocked via admin directory'], 'admin');
                        }
                    }

                    if (in_array($bulkAction, ['bulk_sms_docs', 'bulk_sms_update', 'bulk_approve_sms', 'bulk_pending_sms'])) {
                        $msg = "Bulk action completed for {$processedCount} advocate(s): {$smsSuccessCount} SMS sent successfully" . ($smsFailCount > 0 ? ", {$smsFailCount} failed." : ".");
                    } else {
                        $msg = "Bulk action completed for {$processedCount} advocate(s) successfully.";
                    }
                    // Invalidate cached stats after bulk updates
                    unset($_SESSION['admin_dashboard_stats'], $_SESSION['admin_dashboard_stats_time'], $_SESSION['admin_nav_counts'], $_SESSION['admin_nav_counts_time']);
                }
            }
        } catch (Exception $e) {
            $err = "Bulk action failed: " . $e->getMessage();
        }
    }
}

// Fetch Global Counts for Quick Filter Pills (Cached in session for blazing-fast loads)
$now = time();
$advCountsTime = $_SESSION['admin_adv_counts_time'] ?? 0;
if ($now - $advCountsTime > 60 || !isset($_SESSION['admin_adv_counts']) || isset($_GET['refresh_counts'])) {
    try {
        $advRow = $db->query("
            SELECT 
                COUNT(*) as total,
                SUM(CASE WHEN type = 'PENDING' THEN 1 ELSE 0 END) as pending,
                SUM(CASE WHEN type = 'ACTIVE' OR type = 'VERIFIED' OR status = 'ACTIVE' THEN 1 ELSE 0 END) as active,
                SUM(CASE WHEN updated_at >= DATE_SUB(NOW(), INTERVAL 30 DAY) THEN 1 ELSE 0 END) as updated
            FROM advocate
        ")->fetch(PDO::FETCH_ASSOC);

        $_SESSION['admin_adv_counts'] = [
            'all' => (int)($advRow['total'] ?? 0),
            'pending' => (int)($advRow['pending'] ?? 0),
            'active' => (int)($advRow['active'] ?? 0),
            'updated' => (int)($advRow['updated'] ?? 0)
        ];
        $_SESSION['admin_adv_counts_time'] = $now;
    } catch (Exception $e) {}
}

$allCount = $_SESSION['admin_adv_counts']['all'] ?? 0;
$pendingCount = $_SESSION['admin_adv_counts']['pending'] ?? 0;
$activeCount = $_SESSION['admin_adv_counts']['active'] ?? 0;
$updatedCount = $_SESSION['admin_adv_counts']['updated'] ?? 0;

$search = sanitize($_GET['q'] ?? '');
$state = sanitize($_GET['state'] ?? '');
$plan = sanitize($_GET['plan'] ?? '');
$type = sanitize($_GET['type'] ?? '');
$sort = sanitize($_GET['sort'] ?? 'id_desc');
$updatedPeriod = sanitize($_GET['updated'] ?? '');
$page = max(1, (int)($_GET['page'] ?? 1));
$perPage = isset($_GET['limit']) && in_array((int)$_GET['limit'], [10, 25, 50, 100]) ? (int)$_GET['limit'] : 25;
$offset = ($page - 1) * $perPage;

$whereClauses = ["1=1"];
$params = [];

if (!empty($search)) {
    if (is_numeric($search) && strlen($search) >= 10) {
        $whereClauses[] = "a.mobile LIKE ?";
        $params[] = "%" . $search . "%";
    } elseif (is_numeric($search) && strlen($search) <= 6) {
        $whereClauses[] = "a.e_no = ?";
        $params[] = $search;
    } else {
        $whereClauses[] = "(a.name LIKE ? OR a.email LIKE ? OR a.court LIKE ?)";
        $params[] = "%" . $search . "%";
        $params[] = "%" . $search . "%";
        $params[] = "%" . $search . "%";
    }
}

if (!empty($state)) {
    $whereClauses[] = "a.state_code = ?";
    $params[] = $state;
}

if (!empty($plan)) {
    $whereClauses[] = "a.plan_type = ?";
    $params[] = $plan;
}

if (!empty($type)) {
    if ($type === 'PENDING') {
        $whereClauses[] = "a.type = 'PENDING'";
    } else {
        $whereClauses[] = "a.type = ?";
        $params[] = $type;
    }
}

// Filter by profile update recency
if (!empty($updatedPeriod)) {
    if ($updatedPeriod === 'today') {
        $whereClauses[] = "a.updated_at >= CURDATE()";
    } elseif ($updatedPeriod === '7days') {
        $whereClauses[] = "a.updated_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)";
    } elseif ($updatedPeriod === '30days') {
        $whereClauses[] = "a.updated_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)";
    } elseif ($updatedPeriod === 'any') {
        $whereClauses[] = "a.updated_at IS NOT NULL";
    }
}

$whereSql = implode(" AND ", $whereClauses);

// Count matching records efficiently
if (empty($search) && empty($state) && empty($plan) && empty($updatedPeriod)) {
    if (empty($type)) {
        $totalCount = $allCount;
    } elseif ($type === 'PENDING') {
        $totalCount = $pendingCount;
    } elseif ($type === 'ACTIVE' || $type === 'VERIFIED') {
        $totalCount = $activeCount;
    } else {
        $cStmt = $db->prepare("SELECT COUNT(*) FROM advocate a WHERE $whereSql");
        $cStmt->execute($params);
        $totalCount = (int)$cStmt->fetchColumn();
    }
} else {
    $cStmt = $db->prepare("SELECT COUNT(*) FROM advocate a WHERE $whereSql");
    $cStmt->execute($params);
    $totalCount = (int)$cStmt->fetchColumn();
}

$totalPages = max(1, (int)ceil($totalCount / $perPage));

// Sorting order for Phase 1 ID selection
$orderSql = "a.id DESC";
if ($sort === 'updated') {
    $orderSql = "a.updated_at DESC, a.id DESC";
} elseif ($sort === 'updated_asc') {
    $orderSql = "a.updated_at ASC, a.id ASC";
} elseif ($sort === 'created') {
    $orderSql = "a.created_at DESC, a.id DESC";
} elseif ($sort === 'name') {
    $orderSql = "a.name ASC, a.id DESC";
} elseif ($sort === 'id_asc') {
    $orderSql = "a.id ASC";
}

// Phase 1: Rapid Indexed ID Scan (Sub-5ms execution using MySQL indexes)
$idSql = "SELECT a.id FROM advocate a WHERE $whereSql ORDER BY $orderSql LIMIT $perPage OFFSET $offset";
$pageIds = [];
try {
    $idStmt = $db->prepare($idSql);
    $idStmt->execute($params);
    $pageIds = $idStmt->fetchAll(PDO::FETCH_COLUMN);
} catch (Exception $e) {
    $pageIds = [];
}

// Phase 2: Fetch detailed advocate row data for ONLY the current page's IDs (Fast & 100% MariaDB/MySQL Compatible)
$advocates = [];
if (!empty($pageIds)) {
    $inClause = implode(',', array_map('intval', $pageIds));
    try {
        $rawAdvocates = $db->query("SELECT a.* FROM advocate a WHERE a.id IN ($inClause) ORDER BY FIELD(a.id, $inClause)")->fetchAll(PDO::FETCH_ASSOC);

        // Fetch bar council metadata for lookup
        static $bcMap = null;
        if ($bcMap === null) {
            $bcMap = [];
            try {
                $bcRows = $db->query("SELECT id, name, code, state_code, url_1 FROM bc")->fetchAll(PDO::FETCH_ASSOC);
                foreach ($bcRows as $bcr) {
                    $bcMap['id_' . $bcr['id']] = $bcr;
                    if (!empty($bcr['state_code']) && !isset($bcMap['st_' . $bcr['state_code']])) {
                        $bcMap['st_' . $bcr['state_code']] = $bcr;
                    }
                }
            } catch (Exception $bce) {}
        }

        // Fetch latest advocate_data metadata for these page IDs
        $adMap = [];
        try {
            $adStmt = $db->query("SELECT advocate_id, last_update_summary, last_update_fields, last_updated_at AS profile_updated_at, update_history FROM advocate_data WHERE advocate_id IN ($inClause)");
            while ($adRow = $adStmt->fetch(PDO::FETCH_ASSOC)) {
                $adMap[(int)$adRow['advocate_id']] = $adRow;
            }
        } catch (Exception $ade) {}

        // Combine into unified, guaranteed unique advocate list
        $deduped = [];
        foreach ($rawAdvocates as $adv) {
            $aid = (int)$adv['id'];
            if (isset($deduped[$aid])) continue;

            $bcInfo = $bcMap['id_' . ($adv['bc_id'] ?? 0)] ?? ($bcMap['st_' . ($adv['state_code'] ?? '')] ?? null);
            $adv['bc_verify_url'] = $bcInfo['url_1'] ?? null;
            $adv['bc_name'] = $bcInfo['name'] ?? null;
            $adv['bc_code'] = $bcInfo['code'] ?? null;

            $adInfo = $adMap[$aid] ?? null;
            $adv['last_update_summary'] = $adInfo['last_update_summary'] ?? null;
            $adv['last_update_fields'] = $adInfo['last_update_fields'] ?? null;
            $adv['profile_updated_at'] = $adInfo['profile_updated_at'] ?? null;
            $adv['update_history'] = $adInfo['update_history'] ?? null;

            $deduped[$aid] = $adv;
        }
        $advocates = array_values($deduped);
    } catch (Exception $e) {
        $advocates = [];
    }
}

$startItem = $totalCount > 0 ? $offset + 1 : 0;
$endItem = min($offset + $perPage, $totalCount);
?>

<div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 1.5rem; flex-wrap: wrap; gap: 1rem;">
    <div>
        <h1 style="font-size: 1.75rem; color: var(--primary); margin: 0;">Advocate Directory (<?= number_format($totalCount) ?> Records)</h1>
        <p style="color: var(--text-muted); font-size: 0.875rem; margin: 0;">Search, manually verify registered advocates, edit, and manage listings.</p>
    </div>
    <div style="display: flex; gap: 0.5rem; flex-wrap: wrap;">
        <a href="advocates.php?type=PENDING" class="btn btn-outline btn-sm" style="display: inline-flex; align-items: center; gap: 0.35rem; <?= $type === 'PENDING' ? 'border-color: #f59e0b; color: #b45309; background: #fef3c7;' : '' ?>">
            <i class="fas fa-user-clock" style="color: #f59e0b;"></i> Pending (<?= number_format($pendingCount) ?>)
        </a>
        <a href="advocate_add.php" class="btn btn-primary btn-sm"><i class="fas fa-plus"></i> Add New Advocate</a>
    </div>
</div>

<?php if ($msg): ?>
    <div class="alert-admin alert-admin-success"><i class="fas fa-circle-check"></i> <?= sanitize($msg) ?></div>
<?php endif; ?>
<?php if ($err): ?>
    <div class="alert-admin alert-admin-error"><i class="fas fa-circle-xmark"></i> <?= sanitize($err) ?></div>
<?php endif; ?>

<!-- Quick Status Pills -->
<div style="display: flex; gap: 0.5rem; margin-bottom: 1rem; flex-wrap: wrap;">
    <a href="advocates.php" class="btn btn-sm <?= empty($type) && empty($updatedPeriod) && $sort !== 'updated' ? 'btn-dark' : 'btn-outline' ?>" style="font-size: 0.8rem; padding: 0.3rem 0.75rem; border-radius: 9999px;">
        All Advocates (<?= number_format($allCount) ?>)
    </a>
    <a href="advocates.php?sort=updated" class="btn btn-sm <?= $sort === 'updated' || !empty($updatedPeriod) ? 'btn-dark' : 'btn-outline' ?>" style="font-size: 0.8rem; padding: 0.3rem 0.75rem; border-radius: 9999px; <?= $sort === 'updated' || !empty($updatedPeriod) ? 'background: #059669; border-color: #059669; color: #ffffff;' : 'color: #047857; border-color: #a7f3d0; background: #ecfdf5;' ?>">
        <i class="fas fa-clock-rotate-left"></i> Recently Updated (<?= number_format($updatedCount) ?>)
    </a>
    <a href="advocates.php?type=PENDING" class="btn btn-sm <?= $type === 'PENDING' ? 'btn-primary' : 'btn-outline' ?>" style="font-size: 0.8rem; padding: 0.3rem 0.75rem; border-radius: 9999px; <?= $type === 'PENDING' ? 'background: #f59e0b; border-color: #f59e0b; color: #ffffff;' : 'color: #b45309; border-color: #fcd34d; background: #fffbeb;' ?>">
        <i class="fas fa-clock"></i> Pending Verification (<?= number_format($pendingCount) ?>)
    </a>
    <a href="advocates.php?type=ACTIVE" class="btn btn-sm <?= $type === 'ACTIVE' ? 'btn-dark' : 'btn-outline' ?>" style="font-size: 0.8rem; padding: 0.3rem 0.75rem; border-radius: 9999px;">
        <i class="fas fa-check-circle" style="color: #10b981;"></i> Active / Verified (<?= number_format($activeCount) ?>)
    </a>
</div>

<!-- Search / Filter Bar (Streamlined 2-Line Design) -->
<div class="stat-box" style="margin-bottom: 1rem; padding: 0.85rem 1rem; background: #ffffff; border: 1px solid #e2e8f0; border-radius: 12px; box-shadow: 0 2px 8px rgba(0,0,0,0.03);">
    <form action="advocates.php" method="GET" style="display: flex; flex-direction: column; gap: 0.6rem; margin: 0;">
        
        <!-- Line 1: Primary Search, State Bar Council, Status, and Action Buttons -->
        <div style="display: flex; gap: 0.5rem; align-items: center; flex-wrap: wrap;">
            <div style="flex: 2; min-width: 220px; position: relative;">
                <i class="fas fa-search" style="position: absolute; left: 0.75rem; top: 50%; transform: translateY(-50%); color: #94a3b8; font-size: 0.85rem; pointer-events: none;"></i>
                <input type="text" name="q" value="<?= sanitize($search) ?>" placeholder="Search Name, Mobile, Email, Enrollment No..." class="filter-input" style="padding-left: 2.1rem; height: 38px; font-size: 0.85rem; width: 100%; box-sizing: border-box;">
            </div>

            <div style="flex: 1; min-width: 140px;">
                <select name="state" class="filter-select" style="height: 38px; font-size: 0.85rem; width: 100%;">
                    <option value="">All State Bar Councils</option>
                    <?php foreach ($states as $sCode => $sName): ?>
                        <option value="<?= sanitize($sCode) ?>" <?= $state === $sCode ? 'selected' : '' ?>><?= sanitize($sName) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div style="flex: 1; min-width: 130px;">
                <select name="type" class="filter-select" style="height: 38px; font-size: 0.85rem; width: 100%;">
                    <option value="">All Statuses</option>
                    <option value="PENDING" <?= $type === 'PENDING' ? 'selected' : '' ?>>Pending Verification</option>
                    <option value="ACTIVE" <?= $type === 'ACTIVE' ? 'selected' : '' ?>>Active / Approved</option>
                    <option value="VERIFIED" <?= $type === 'VERIFIED' ? 'selected' : '' ?>>Verified</option>
                    <option value="HIDDEN" <?= $type === 'HIDDEN' ? 'selected' : '' ?>>Hidden from Public</option>
                    <option value="BLOCK" <?= $type === 'BLOCK' ? 'selected' : '' ?>>Blocked</option>
                </select>
            </div>

            <div style="display: flex; gap: 0.35rem; align-items: center;">
                <button type="submit" class="btn btn-primary btn-sm" style="height: 38px; padding: 0 1rem; font-weight: 700; display: inline-flex; align-items: center; gap: 0.4rem; white-space: nowrap;">
                    <i class="fas fa-filter"></i> Filter
                </button>
                <a href="advocates.php" class="btn btn-outline btn-sm" style="height: 38px; padding: 0 0.85rem; display: inline-flex; align-items: center; gap: 0.3rem; white-space: nowrap;" title="Reset Filters">
                    <i class="fas fa-rotate-left"></i> Reset
                </a>
            </div>
        </div>

        <!-- Line 2: Refinements (Sort, Activity, Plan, Limit) & Real-time Record Count -->
        <div style="display: flex; gap: 0.5rem; align-items: center; flex-wrap: wrap; justify-content: space-between; padding-top: 0.5rem; border-top: 1px solid #f1f5f9;">
            <div style="display: flex; gap: 0.5rem; align-items: center; flex-wrap: wrap; flex: 1;">
                <div style="min-width: 140px;">
                    <select name="sort" class="filter-select" style="height: 32px; font-size: 0.8rem; padding: 0.2rem 0.6rem;">
                        <option value="id_desc" <?= $sort === 'id_desc' ? 'selected' : '' ?>>Sort: Newest ID</option>
                        <option value="updated" <?= $sort === 'updated' ? 'selected' : '' ?>>Sort: Recently Updated</option>
                        <option value="created" <?= $sort === 'created' ? 'selected' : '' ?>>Sort: Registration Date</option>
                        <option value="name" <?= $sort === 'name' ? 'selected' : '' ?>>Sort: Name (A-Z)</option>
                        <option value="id_asc" <?= $sort === 'id_asc' ? 'selected' : '' ?>>Sort: Oldest ID</option>
                    </select>
                </div>

                <div style="min-width: 140px;">
                    <select name="updated" class="filter-select" style="height: 32px; font-size: 0.8rem; padding: 0.2rem 0.6rem;">
                        <option value="">Activity: All</option>
                        <option value="any" <?= $updatedPeriod === 'any' ? 'selected' : '' ?>>Updated Profiles Only</option>
                        <option value="today" <?= $updatedPeriod === 'today' ? 'selected' : '' ?>>Updated Today</option>
                        <option value="7days" <?= $updatedPeriod === '7days' ? 'selected' : '' ?>>Updated Last 7 Days</option>
                        <option value="30days" <?= $updatedPeriod === '30days' ? 'selected' : '' ?>>Updated Last 30 Days</option>
                    </select>
                </div>

                <div style="min-width: 120px;">
                    <select name="plan" class="filter-select" style="height: 32px; font-size: 0.8rem; padding: 0.2rem 0.6rem;">
                        <option value="">Plan: All</option>
                        <option value="basic" <?= $plan === 'basic' ? 'selected' : '' ?>>Basic (Public)</option>
                        <option value="registered" <?= $plan === 'registered' ? 'selected' : '' ?>>Registered</option>
                        <option value="verified" <?= $plan === 'verified' ? 'selected' : '' ?>>Verified</option>
                    </select>
                </div>

                <div style="display: flex; align-items: center; gap: 0.35rem;">
                    <span style="font-size: 0.75rem; color: var(--text-muted); font-weight: 700; text-transform: uppercase;">Show:</span>
                    <select name="limit" class="filter-select" style="height: 32px; font-size: 0.8rem; padding: 0.2rem 0.5rem; width: auto;" onchange="this.form.submit()">
                        <option value="10" <?= $perPage === 10 ? 'selected' : '' ?>>10 records</option>
                        <option value="25" <?= $perPage === 25 ? 'selected' : '' ?>>25 records</option>
                        <option value="50" <?= $perPage === 50 ? 'selected' : '' ?>>50 records</option>
                        <option value="100" <?= $perPage === 100 ? 'selected' : '' ?>>100 records</option>
                    </select>
                </div>
            </div>

            <!-- Result Count Badge on Right of Line 2 -->
            <div style="display: flex; align-items: center; gap: 0.5rem; font-size: 0.8rem; color: var(--text-muted);">
                <span>Showing <strong style="color: var(--primary);"><?= number_format($startItem) ?>–<?= number_format($endItem) ?></strong> of <strong style="color: var(--primary);"><?= number_format($totalCount) ?></strong></span>
                <span class="badge" style="background: var(--bg-alt); color: var(--text-muted); font-size: 0.72rem; padding: 0.2rem 0.5rem; border-radius: 9999px; border: 1px solid var(--border-color);">Page <?= $page ?>/<?= $totalPages ?></span>
            </div>
        </div>
    </form>
</div>

<!-- Table & Bulk Actions Form -->
<form method="POST" action="advocates.php<?= !empty($_SERVER['QUERY_STRING']) ? '?' . htmlspecialchars($_SERVER['QUERY_STRING']) : '' ?>" id="bulkAdvocatesForm" onsubmit="return confirmBulkAction();">

<!-- Bulk Action Toolbar -->
<div class="stat-box" style="margin-bottom: 0.75rem; padding: 0.75rem 1rem; background: #f8fafc; border: 1px solid #e2e8f0; display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 0.75rem;">
    <div style="display: flex; align-items: center; gap: 0.75rem; flex-wrap: wrap;">
        <div style="display: flex; align-items: center; gap: 0.5rem; font-weight: 600; font-size: 0.875rem; color: #1e293b;">
            <i class="fas fa-tasks" style="color: var(--primary);"></i>
            <span>Bulk Actions:</span>
            <span id="selectedCountBadge" class="badge" style="background: #e2e8f0; color: #475569; font-size: 0.75rem; padding: 0.25rem 0.6rem; border-radius: 9999px;">0 Selected</span>
        </div>
        <select name="bulk_action" id="bulkActionSelect" class="filter-select" style="min-width: 260px; height: 36px; font-size: 0.85rem;" onchange="handleBulkSelectChange()">
            <option value="">-- Choose Bulk Action --</option>
            <optgroup label="SMS Notifications">
                <option value="bulk_sms_docs">📨 Send SMS: PENDING for Documents</option>
                <option value="bulk_sms_update">📨 Send SMS: ACTIVE update it in myadv.in</option>
            </optgroup>
            <optgroup label="Status Updates & SMS">
                <option value="bulk_approve_sms">✅ Approve & Send Active SMS</option>
                <option value="bulk_pending_sms">⏳ Mark Pending & Send Docs SMS</option>
            </optgroup>
            <optgroup label="Status Only (No SMS)">
                <option value="bulk_approve_only">Approve / Activate (No SMS)</option>
                <option value="bulk_block">Block Selected</option>
            </optgroup>
        </select>
        <button type="submit" id="applyBulkBtn" name="apply_bulk" class="btn btn-primary btn-sm" style="height: 36px; padding: 0 1rem; display: inline-flex; align-items: center; gap: 0.4rem;" disabled>
            <i class="fas fa-play"></i> Apply to Selected
        </button>
    </div>
    <div style="display: flex; align-items: center; gap: 0.5rem;">
        <button type="submit" name="bulk_action_all_pending" value="1" class="btn btn-warning btn-sm" style="height: 36px; background: #f59e0b; border-color: #f59e0b; color: #fff; font-weight: 600; display: inline-flex; align-items: center; gap: 0.4rem;" onclick="return confirm('Send PENDING for Documents SMS to ALL pending advocates (up to 150 pending records)?');">
            <i class="fas fa-paper-plane"></i> Send Docs SMS to All Pending (<?= number_format($pendingCount) ?>)
        </button>
    </div>
</div>

<!-- Table -->
<div class="stat-box" style="padding: 0; overflow: hidden; border-radius: 12px; border: 1px solid #e2e8f0;">
    <div class="table-responsive">
        <table class="admin-table">
            <thead>
                <tr>
                    <th style="width: 34px; text-align: center;">
                        <input type="checkbox" id="selectAllAdv" title="Select all on this page" style="cursor: pointer; width: 15px; height: 15px;" onchange="toggleSelectAll(this)">
                    </th>
                    <th style="width: 60px;">ID</th>
                    <th>Advocate Name</th>
                    <th>Mobile / Email</th>
                    <th>Enrollment No.</th>
                    <th>State / District</th>
                    <th>Status &amp; Index</th>
                    <th>Reg &amp; Updated</th>
                    <th style="text-align: right; width: 110px;">Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php if (!empty($advocates)): ?>
                    <?php foreach ($advocates as $adv): 
                        $badge = getVerificationBadge($adv);
                        $advIndex = calculateAdvocateIndex($adv);
                        $isPendingAdv = strtoupper(trim((string)($adv['type'] ?? ''))) === 'PENDING';
                    ?>
                        <tr style="<?= $isPendingAdv ? 'background: #fffdf5;' : '' ?>" id="row_adv_<?= $adv['id'] ?>">
                            <td style="text-align: center; width: 34px;">
                                <input type="checkbox" name="selected_ids[]" value="<?= (int)$adv['id'] ?>" class="adv-checkbox" style="cursor: pointer; width: 15px; height: 15px;" onchange="updateSelectedCount()">
                            </td>
                            <td style="font-weight: 700; font-size: 0.8rem; white-space: nowrap;">#<?= $adv['id'] ?></td>
                            <td>
                                <div style="font-weight: 700; font-size: 0.84rem; max-width: 150px; line-height: 1.3;"><a href="advocate_edit.php?id=<?= $adv['id'] ?>" style="color: var(--primary); text-decoration: none;"><?= sanitize($adv['name'] ?: 'Unnamed Advocate') ?></a></div>
                                <small style="color: var(--text-muted); font-size: 0.72rem; display: block; margin-top: 1px;"><i class="fas fa-gavel"></i> <?= sanitize(getCourtName($adv['court'] ?? '')) ?></small>
                            </td>
                            <td>
                                <div style="white-space: nowrap; font-size: 0.78rem; font-weight: 600;"><i class="fas fa-phone" style="font-size:0.68rem; color: #64748b; width: 13px;"></i> <?= sanitize($adv['mobile'] ?: '—') ?></div>
                                <div style="font-size: 0.72rem; color: var(--text-muted); max-width: 150px; overflow: hidden; text-overflow: ellipsis; white-space: nowrap;" title="<?= sanitize($adv['email']) ?>"><i class="fas fa-envelope" style="font-size:0.68rem; width: 13px;"></i> <?= sanitize($adv['email'] ?: '—') ?></div>
                            </td>
                            <td>
                                <strong style="font-size: 0.8rem; white-space: nowrap;"><?= sanitize($adv['e_no'] ?: '—') ?></strong><?= $adv['e_year'] ? '/' . sanitize($adv['e_year']) : '' ?>
                                <div style="margin-top: 2px; display: flex; flex-direction: column; gap: 2px; align-items: flex-start;">
                                    <?php if (!empty($adv['bc_verify_url'])): ?>
                                        <a href="<?= sanitize($adv['bc_verify_url']) ?>" target="_blank" rel="noopener noreferrer" class="badge" style="background: #fef2f2; color: #dc2626; border: 1px solid #fca5a5; font-size: 0.65rem; text-decoration: none; padding: 1px 4px; display: inline-flex; align-items: center; gap: 2px; font-weight: 700; white-space: nowrap;" title="Verify on <?= sanitize($adv['bc_code'] ?? 'Bar Council') ?> Official Portal">
                                            <i class="fas fa-shield-halved"></i> Verify BC
                                        </a>
                                    <?php endif; ?>
                                    <?php 
                                    $rawProof = trim((string)($adv['id_proof'] ?? ''));
                                    if (!empty($rawProof) && $rawProof !== '0' && strtolower($rawProof) !== 'null'): 
                                        $proofUrl = getAdvocateIdProofUrl($rawProof);
                                        $fullProofUrl = (strpos($proofUrl, 'http') === 0) ? $proofUrl : '../' . ltrim($proofUrl, '/');
                                        $isPdf = (bool)preg_match('/\.pdf$/i', $rawProof);
                                    ?>
                                        <button type="button" class="badge" onclick="openProofModal('<?= sanitize($fullProofUrl) ?>', '<?= sanitize(addslashes($adv['name'] ?: 'Advocate')) ?>', '<?= sanitize(addslashes($adv['e_no'] ?: '')) ?><?= $adv['e_year'] ? '/' . sanitize($adv['e_year']) : '' ?>', <?= $isPdf ? 'true' : 'false' ?>)" style="background: #ecfdf5; color: #047857; border: 1px solid #a7f3d0; font-size: 0.65rem; padding: 1px 4px; cursor: pointer; display: inline-flex; align-items: center; gap: 2px; font-weight: 700; white-space: nowrap;" title="Quick View ID Proof">
                                            <i class="fas <?= $isPdf ? 'fa-file-pdf' : 'fa-id-card' ?>"></i> View ID Proof
                                        </button>
                                    <?php endif; ?>
                                </div>
                            </td>
                            <td style="white-space: nowrap;">
                                <div style="font-size: 0.8rem; font-weight: 600;"><?= sanitize(getDistrictName($adv['district_code'] ?? '')) ?></div>
                                <small style="color: var(--text-muted); font-size: 0.72rem;"><?= sanitize(getStateName($adv['state_code'] ?? '')) ?></small>
                            </td>
                            <td>
                                <div style="display: flex; flex-direction: column; gap: 0.25rem; align-items: flex-start; white-space: nowrap;">
                                    <span class="badge-verification <?= $badge['badge_class'] ?>" style="font-size: 0.7rem; padding: 0.15rem 0.45rem;">
                                        <i class="fas <?= $badge['icon'] ?? 'fa-id-card' ?>"></i> <?= $badge['label'] ?>
                                    </span>
                                    <?= renderAdvocateIndexBadge($advIndex, 'compact') ?>
                                </div>
                            </td>
                            <td>
                                <div style="font-size: 0.74rem; line-height: 1.35; white-space: nowrap;">
                                    <div style="display: flex; align-items: center; gap: 0.35rem;" title="Date of Registration: <?= !empty($adv['created_at']) ? date('d M Y, h:i A', strtotime($adv['created_at'])) : 'N/A' ?>">
                                        <i class="fas fa-calendar-plus" style="color: var(--primary); font-size: 0.68rem; width: 12px; text-align: center;"></i>
                                        <span style="font-weight: 700; color: var(--text-main);">
                                            <?= !empty($adv['created_at']) && $adv['created_at'] !== '0000-00-00 00:00:00' ? date('d M Y', strtotime($adv['created_at'])) : '—' ?>
                                        </span>
                                        <?php if (!empty($adv['created_at']) && $adv['created_at'] !== '0000-00-00 00:00:00'): ?>
                                            <span style="font-size: 0.68rem; color: #64748b; font-weight: 500;"><?= date('h:i A', strtotime($adv['created_at'])) ?></span>
                                        <?php endif; ?>
                                    </div>
                                    <?php 
                                        $displayUpdated = !empty($adv['profile_updated_at']) ? $adv['profile_updated_at'] : (!empty($adv['updated_at']) ? $adv['updated_at'] : null);
                                        $isRecentlyUpdated = false;
                                        if ($displayUpdated && $displayUpdated !== '0000-00-00 00:00:00') {
                                            $upTime = strtotime($displayUpdated);
                                            $isRecentlyUpdated = ($upTime >= (time() - 86400 * 7));
                                        }
                                    ?>
                                    <div style="display: flex; align-items: center; gap: 0.35rem; margin-top: 0.15rem;" title="Last Updated: <?= !empty($displayUpdated) ? date('d M Y, h:i A', strtotime($displayUpdated)) : 'Not updated' ?>">
                                        <i class="fas fa-clock-rotate-left" style="color: <?= !empty($displayUpdated) && $displayUpdated !== '0000-00-00 00:00:00' ? ($isRecentlyUpdated ? '#059669' : '#16a34a') : 'var(--text-light)' ?>; font-size: 0.68rem; width: 12px; text-align: center;"></i>
                                        <span style="font-weight: 600; color: <?= !empty($displayUpdated) && $displayUpdated !== '0000-00-00 00:00:00' ? ($isRecentlyUpdated ? '#047857' : '#15803d') : '#94a3b8' ?>;">
                                            <?= !empty($displayUpdated) && $displayUpdated !== '0000-00-00 00:00:00' ? date('d M Y', strtotime($displayUpdated)) : 'Not updated' ?>
                                        </span>
                                        <?php if (!empty($displayUpdated) && $displayUpdated !== '0000-00-00 00:00:00'): ?>
                                            <span style="font-size: 0.68rem; color: #16a34a; font-weight: 600;"><?= date('h:i A', strtotime($displayUpdated)) ?></span>
                                        <?php endif; ?>
                                    </div>
                                    <?php if (!empty($adv['last_update_summary'])): ?>
                                        <div style="margin-top: 0.2rem;">
                                            <span class="badge" style="background: #e0f2fe; color: #0369a1; border: 1px solid #bae6fd; font-size: 0.65rem; padding: 1px 5px; border-radius: 4px; display: inline-flex; align-items: center; gap: 3px; max-width: 170px; overflow: hidden; text-overflow: ellipsis; white-space: nowrap;" title="Recent Profile Updates: <?= sanitize($adv['last_update_summary']) ?>">
                                                <i class="fas fa-pen-to-square"></i> <?= sanitize($adv['last_update_summary']) ?>
                                            </span>
                                        </div>
                                    <?php endif; ?>
                                </div>
                            </td>
                            <td style="white-space: nowrap; text-align: right;">
                                <div style="display: inline-flex; gap: 0.25rem; align-items: center; justify-content: flex-end;">
                                    <?php if ($isPendingAdv): ?>
                                        <a href="advocates.php?action=verify&id=<?= $adv['id'] ?>&type=<?= urlencode($type) ?>&page=<?= $page ?>" class="btn btn-primary btn-sm" onclick="return confirm('Manually verify and approve advocate <?= htmlspecialchars(addslashes($adv['name'] ?: '')) ?>?');" style="background: #059669; border-color: #059669; font-weight: 700; padding: 0.25rem 0.45rem; font-size: 0.72rem; display: inline-flex; align-items: center; gap: 0.25rem;" title="Manually Verify & Approve">
                                            <i class="fas fa-circle-check"></i> <span>Verify</span>
                                        </a>
                                    <?php endif; ?>
                                    <?php if (!empty($adv['bc_verify_url'])): ?>
                                        <a href="<?= sanitize($adv['bc_verify_url']) ?>" target="_blank" rel="noopener noreferrer" class="btn btn-outline btn-sm" style="color: #dc2626; border-color: #fca5a5; font-size: 0.72rem; padding: 0.25rem 0.4rem;" title="Verify on Bar Council Portal (opens in new tab)">
                                            <i class="fas fa-shield-halved"></i>
                                        </a>
                                    <?php endif; ?>
                                    <a href="advocate_edit.php?id=<?= $adv['id'] ?>" class="btn btn-outline btn-sm" style="padding: 0.25rem 0.45rem; font-size: 0.72rem;" title="Edit Profile">
                                        <i class="fas fa-pen"></i>
                                    </a>
                                    <a href="impersonate.php?type=advocate&id=<?= $adv['id'] ?>" target="_blank" class="btn btn-dark btn-sm" style="font-size: 0.72rem; font-weight: 700; padding: 0.25rem 0.45rem; display: inline-flex; align-items: center;" title="Login as Advocate">
                                        <i class="fas fa-right-to-bracket"></i>
                                    </a>
                                    <a href="../<?= getAdvocateUrl($adv) ?>" target="_blank" class="btn btn-outline-gold btn-sm" style="padding: 0.25rem 0.45rem; font-size: 0.72rem;" title="Public View">
                                        <i class="fas fa-eye"></i>
                                    </a>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php else: ?>
                    <tr><td colspan="9" style="text-align: center; padding: 3rem; color: var(--text-muted);">No advocates match your search.</td></tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>
</form>

<!-- ID Proof Lightbox Modal -->
<div id="proofModal" style="display: none; position: fixed; inset: 0; background: rgba(0,0,0,0.78); z-index: 9999; align-items: center; justify-content: center; padding: 1rem;">
    <div style="background: white; border-radius: 12px; max-width: 720px; width: 100%; max-height: 92vh; display: flex; flex-direction: column; overflow: hidden; box-shadow: 0 25px 50px -12px rgba(0,0,0,0.35);">
        <div style="display: flex; justify-content: space-between; align-items: center; padding: 1rem 1.25rem; border-bottom: 1px solid #e2e8f0; background: #f8fafc;">
            <div>
                <h4 id="proofModalTitle" style="margin: 0; font-size: 1.05rem; font-weight: 700; color: var(--primary);">Advocate ID Proof</h4>
                <div id="proofModalSubtitle" style="font-size: 0.8rem; color: var(--text-muted); margin-top: 2px;"></div>
            </div>
            <button type="button" onclick="closeProofModal()" style="background: none; border: none; font-size: 1.5rem; cursor: pointer; color: #64748b; padding: 0.25rem; line-height: 1;">&times;</button>
        </div>
        <div id="proofModalBody" style="padding: 1rem; overflow: auto; text-align: center; flex: 1; background: #0f172a; display: flex; align-items: center; justify-content: center; min-height: 300px;">
            <img id="proofModalImg" src="" alt="ID Proof" style="max-width: 100%; max-height: 65vh; object-fit: contain; border-radius: 6px; box-shadow: 0 4px 6px -1px rgba(0,0,0,0.5);">
            <div id="proofModalPdf" style="display: none; color: #fff; padding: 2rem;">
                <i class="fas fa-file-pdf" style="font-size: 3.5rem; color: #ef4444; margin-bottom: 1rem;"></i>
                <div style="font-weight: 600; font-size: 1.1rem; margin-bottom: 1rem;">PDF Document Uploaded</div>
                <a id="proofModalPdfLink" href="#" target="_blank" class="btn btn-danger btn-sm">
                    <i class="fas fa-arrow-up-right-from-square me-1"></i> Open PDF in New Tab
                </a>
            </div>
        </div>
        <div style="padding: 0.75rem 1.25rem; border-top: 1px solid #e2e8f0; display: flex; justify-content: space-between; align-items: center; background: #f8fafc;">
            <a id="proofModalOpenBtn" href="#" target="_blank" rel="noopener noreferrer" class="btn btn-primary btn-sm">
                <i class="fas fa-arrow-up-right-from-square me-1"></i> Open Full Image (New Tab)
            </a>
            <button type="button" onclick="closeProofModal()" class="btn btn-outline btn-sm">Close</button>
        </div>
    </div>
</div>

<style>
.selected-row {
    background-color: #f0f7ff !important;
}
</style>

<script>
function toggleSelectAll(master) {
    var checkboxes = document.querySelectorAll('.adv-checkbox');
    checkboxes.forEach(function(cb) {
        cb.checked = master.checked;
        var row = cb.closest('tr');
        if (row) {
            if (master.checked) {
                row.classList.add('selected-row');
            } else {
                row.classList.remove('selected-row');
            }
        }
    });
    updateSelectedCount();
}

function updateSelectedCount() {
    var checkedBoxes = document.querySelectorAll('.adv-checkbox:checked');
    var count = checkedBoxes.length;
    var totalOnPage = document.querySelectorAll('.adv-checkbox').length;
    var badge = document.getElementById('selectedCountBadge');
    var applyBtn = document.getElementById('applyBulkBtn');
    var selectMaster = document.getElementById('selectAllAdv');
    var actionSelect = document.getElementById('bulkActionSelect');

    // Also update row highlighting for individually clicked checkboxes
    document.querySelectorAll('.adv-checkbox').forEach(function(cb) {
        var row = cb.closest('tr');
        if (row) {
            if (cb.checked) {
                row.classList.add('selected-row');
            } else {
                row.classList.remove('selected-row');
            }
        }
    });

    if (badge) {
        badge.textContent = count + ' Selected';
        if (count > 0) {
            badge.style.background = '#dbeafe';
            badge.style.color = '#1d4ed8';
            badge.style.fontWeight = '700';
        } else {
            badge.style.background = '#e2e8f0';
            badge.style.color = '#475569';
            badge.style.fontWeight = 'normal';
        }
    }

    if (applyBtn) {
        var hasAction = actionSelect && actionSelect.value !== '';
        applyBtn.disabled = !(count > 0 && hasAction);
    }

    if (selectMaster && totalOnPage > 0) {
        selectMaster.checked = (count === totalOnPage);
        selectMaster.indeterminate = (count > 0 && count < totalOnPage);
    }
}

function handleBulkSelectChange() {
    updateSelectedCount();
}

function confirmBulkAction() {
    // If clicked the "SMS All Pending" button, onclick handled it
    if (document.activeElement && document.activeElement.name === 'bulk_action_all_pending') {
        return true;
    }

    var actionSelect = document.getElementById('bulkActionSelect');
    var count = document.querySelectorAll('.adv-checkbox:checked').length;

    if (!actionSelect || !actionSelect.value) {
        alert('Please select an action from the Bulk Actions dropdown.');
        return false;
    }
    if (count === 0) {
        alert('Please select at least one advocate checkbox.');
        return false;
    }

    var actionText = actionSelect.options[actionSelect.selectedIndex].text;
    return confirm('Are you sure you want to apply:\n\n"' + actionText + '"\n\nto ' + count + ' selected advocate(s)?');
}

function openProofModal(url, name, eno, isPdf) {
    var modal = document.getElementById('proofModal');
    var img = document.getElementById('proofModalImg');
    var pdfBox = document.getElementById('proofModalPdf');
    var pdfLink = document.getElementById('proofModalPdfLink');
    var openBtn = document.getElementById('proofModalOpenBtn');
    
    document.getElementById('proofModalTitle').innerText = name || 'Advocate ID Proof';
    document.getElementById('proofModalSubtitle').innerText = eno ? 'Enrollment: ' + eno : '';
    openBtn.href = url;

    if (isPdf) {
        img.style.display = 'none';
        pdfBox.style.display = 'block';
        pdfLink.href = url;
    } else {
        pdfBox.style.display = 'none';
        img.style.display = 'block';
        img.src = url;
    }

    modal.style.display = 'flex';
}

function closeProofModal() {
    var modal = document.getElementById('proofModal');
    var img = document.getElementById('proofModalImg');
    modal.style.display = 'none';
    img.src = '';
}

document.addEventListener('keydown', function(e) {
    if (e.key === 'Escape') {
        closeProofModal();
    }
});
document.getElementById('proofModal').addEventListener('click', function(e) {
    if (e.target === this) {
        closeProofModal();
    }
});
</script>

<!-- Pagination -->
<?= renderPagination($page, $totalPages, 'advocates.php', $_GET) ?>

<?php require_once __DIR__ . '/includes/admin_footer.php'; ?>
