<?php
// admin/change_requests.php - Manage Advocate Credential Change Requests
$pageTitle = "Advocate Credential Change Requests";
require_once __DIR__ . '/includes/admin_header.php';

$db = getDB();

// Ensure table schema has AUTO_INCREMENT enabled
ensureChangeRequestsSchema($db);

$msg = '';
$err = '';
$action = sanitize($_GET['action'] ?? 'list');
$id = sanitize($_GET['id'] ?? '');

$barCouncils = getBarCouncils();
$bcMap = [];
foreach ($barCouncils as $bc) {
    $bcMap[$bc['id']] = $bc['name'];
}

// Handle Approve / Reject
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $reqId = isset($_POST['request_id']) && is_numeric($_POST['request_id']) ? (int)$_POST['request_id'] : -1;
    $reqAction = sanitize($_POST['action'] ?? '');
    $adminRemarks = sanitize($_POST['admin_remarks'] ?? '');
    $adminId = (int)($_SESSION['admin_id'] ?? 0);

    if ($reqId >= 0) {
        try {
            $stmtReq = $db->prepare("SELECT r.*, a.name as current_name, a.mobile as current_mobile, a.e_no as current_e_no, a.e_year as current_e_year, a.bc_id as current_bc_id, a.e_date as current_e_date 
                                     FROM advocate_change_requests r 
                                     LEFT JOIN advocate a ON r.advocate_id = a.id 
                                     WHERE r.id = ? LIMIT 1");
            $stmtReq->execute([$reqId]);
            $req = $stmtReq->fetch();

            // Fallback for ID #0: if not found by 0, check by earliest pending request
            if (!$req && $reqId === 0) {
                $stmtFallback = $db->prepare("SELECT r.*, a.name as current_name, a.mobile as current_mobile, a.e_no as current_e_no, a.e_year as current_e_year, a.bc_id as current_bc_id, a.e_date as current_e_date 
                                             FROM advocate_change_requests r 
                                             LEFT JOIN advocate a ON r.advocate_id = a.id 
                                             WHERE r.status = 'PENDING' 
                                             ORDER BY r.id ASC LIMIT 1");
                $stmtFallback->execute();
                $req = $stmtFallback->fetch();
                if ($req) {
                    $reqId = (int)$req['id'];
                }
            }

            if (!$req) {
                $err = "Change request record not found.";
            } elseif ($req['status'] !== 'PENDING') {
                $err = "This change request has already been " . strtolower($req['status']) . ".";
            } elseif ($reqAction === 'approve') {
                // Apply requested modifications to the advocate table
                $upFields = [];
                $upParams = [];
                $changedLog = [];

                if (!empty($req['requested_name'])) {
                    $upFields[] = "name = ?";
                    $upParams[] = $req['requested_name'];
                    $changedLog['name'] = $req['requested_name'];
                }
                if (!empty($req['requested_mobile'])) {
                    $upFields[] = "mobile = ?";
                    $upParams[] = $req['requested_mobile'];
                    $changedLog['mobile'] = $req['requested_mobile'];
                }
                if (!empty($req['requested_e_no'])) {
                    $upFields[] = "e_no = ?";
                    $upParams[] = $req['requested_e_no'];
                    $changedLog['e_no'] = $req['requested_e_no'];
                }

                // Resolve enrollment year: use requested year or extract 4 digits from enrollment date
                $resolvedYear = !empty($req['requested_e_year']) ? trim($req['requested_e_year']) : '';
                if (empty($resolvedYear) && !empty($req['requested_e_date'])) {
                    if (preg_match('/(\d{4})/', $req['requested_e_date'], $ym)) {
                        $resolvedYear = $ym[1];
                    }
                }
                if (!empty($resolvedYear)) {
                    $upFields[] = "e_year = ?";
                    $upParams[] = $resolvedYear;
                    $changedLog['e_year'] = $resolvedYear;
                }

                // Resolve Bar Council: use requested bc_id or auto-detect from enrollment number prefix (e.g. JK/278 -> code 'JK')
                $resolvedBcId = !empty($req['requested_bc_id']) ? (int)$req['requested_bc_id'] : 0;
                if (empty($resolvedBcId) && !empty($req['requested_e_no'])) {
                    $parts = explode('/', trim($req['requested_e_no']));
                    if (!empty($parts[0])) {
                        $code = strtoupper(trim($parts[0]));
                        $bcStmt = $db->prepare("SELECT id FROM bc WHERE UPPER(code) = ? OR UPPER(state_code) = ? LIMIT 1");
                        $bcStmt->execute([$code, $code]);
                        $detectedBcId = $bcStmt->fetchColumn();
                        if ($detectedBcId && (empty($req['current_bc_id']) || $detectedBcId != $req['current_bc_id'])) {
                            $resolvedBcId = (int)$detectedBcId;
                        }
                    }
                }
                if ($resolvedBcId > 0) {
                    $upFields[] = "bc_id = ?";
                    $upParams[] = $resolvedBcId;
                    $changedLog['bc_id'] = $resolvedBcId;
                }

                if (!empty($req['requested_e_date'])) {
                    $upFields[] = "e_date = ?";
                    $upParams[] = $req['requested_e_date'];
                    $changedLog['e_date'] = $req['requested_e_date'];
                }

                if (!empty($upFields)) {
                    // Record snapshot of previous credentials in field_changes if not already recorded
                    if (empty($req['field_changes'])) {
                        $origSnapshot = [
                            'name' => $req['current_name'] ?? '',
                            'mobile' => $req['current_mobile'] ?? '',
                            'e_no' => $req['current_e_no'] ?? '',
                            'e_year' => $req['current_e_year'] ?? '',
                            'bc_id' => $req['current_bc_id'] ?? '',
                            'e_date' => $req['current_e_date'] ?? ''
                        ];
                        $stmtSnap = $db->prepare("UPDATE advocate_change_requests SET field_changes = ? WHERE id = ?");
                        $stmtSnap->execute([json_encode($origSnapshot, JSON_UNESCAPED_UNICODE), $req['id']]);
                    }

                    $upFields[] = "updated_at = NOW()";
                    $upParams[] = $req['advocate_id'];
                    $sqlUp = "UPDATE advocate SET " . implode(", ", $upFields) . " WHERE id = ?";
                    $stmtAdvUp = $db->prepare($sqlUp);
                    $stmtAdvUp->execute($upParams);
                }

                // Update request status
                $stmtReqUp = $db->prepare("UPDATE advocate_change_requests SET status = 'APPROVED', admin_remarks = ?, reviewed_by = ?, reviewed_at = NOW() WHERE id = ?");
                $stmtReqUp->execute([$adminRemarks ?: 'Approved by Administrator.', $adminId, $req['id']]);

                // Record in advocate activity / audit history
                if (!empty($changedLog) && function_exists('recordAdvocateProfileUpdate')) {
                    recordAdvocateProfileUpdate((int)$req['advocate_id'], $changedLog, 'admin');
                }

                // Dispatch SMS notification to advocate mobile if available
                if (function_exists('sendAdvocatePlanSMS')) {
                    try {
                        sendAdvocatePlanSMS((int)$req['advocate_id'], 'ACTIVE credentials verified in myadv.in', 'Advocate Profile');
                    } catch (Exception $smsEx) {}
                }

                $msg = "Change request #" . $req['id'] . " approved successfully! Advocate's credentials have been updated and are now live. <a href='change_requests.php?status=APPROVED' style='color:#15803d;font-weight:700;text-decoration:underline;margin-left:0.5rem;'><i class='fas fa-check-circle me-1'></i>View in Accepted Tab &rarr;</a> <a href='advocate_edit.php?id=" . $req['advocate_id'] . "' target='_blank' style='color:#15803d;font-weight:700;text-decoration:underline;margin-left:0.5rem;'><i class='fas fa-user-pen me-1'></i>Edit Advocate Profile &rarr;</a>";
            } elseif ($reqAction === 'reject') {
                $stmtReqUp = $db->prepare("UPDATE advocate_change_requests SET status = 'REJECTED', admin_remarks = ?, reviewed_by = ?, reviewed_at = NOW() WHERE id = ?");
                $stmtReqUp->execute([$adminRemarks ?: 'Rejected by Administrator.', $adminId, $req['id']]);

                $msg = "Change request #" . $req['id'] . " has been marked as REJECTED.";
            }
        } catch (Exception $e) {
            $err = "Error processing request: " . $e->getMessage();
        }
    } else {
        $err = "Invalid change request ID.";
    }
}

// Handle Delete Request
if ($action === 'delete' && isset($_GET['id']) && is_numeric($_GET['id'])) {
    $delId = (int)$_GET['id'];
    try {
        $del = $db->prepare("DELETE FROM advocate_change_requests WHERE id = ?");
        $del->execute([$delId]);
        $msg = "Change request deleted successfully.";
    } catch (Exception $e) {
        $err = "Error deleting change request.";
    }
}

// Handle Re-open Request (Back to PENDING)
if ($action === 'reopen' && isset($_GET['id']) && is_numeric($_GET['id'])) {
    $reopenId = (int)$_GET['id'];
    try {
        $stmtReopen = $db->prepare("UPDATE advocate_change_requests SET status = 'PENDING', admin_remarks = NULL, reviewed_by = NULL, reviewed_at = NULL WHERE id = ?");
        $stmtReopen->execute([$reopenId]);
        $msg = "Change request #" . $reopenId . " reopened to Pending status.";
    } catch (Exception $e) {
        $err = "Error reopening change request.";
    }
}

// Detail View Page for an individual request
if ($action === 'view' && isset($_GET['id']) && is_numeric($_GET['id'])) {
    $viewId = (int)$_GET['id'];
    $stmtView = $db->prepare("SELECT r.*, 
                                     a.name as adv_name, a.mobile as adv_mobile, a.email as adv_email, a.e_no as adv_e_no, a.e_year as adv_e_year, a.bc_id as adv_bc_id, a.e_date as adv_e_date, a.public_url, a.plan_type, a.type as adv_type, a.status as adv_status,
                                     u.full_name as reviewer_name, u.user_name as reviewer_username
                              FROM advocate_change_requests r
                              LEFT JOIN advocate a ON r.advocate_id = a.id
                              LEFT JOIN op_user u ON r.reviewed_by = u.id
                              WHERE r.id = ? LIMIT 1");
    $stmtView->execute([$viewId]);
    $reqDetail = $stmtView->fetch();

    if ($reqDetail):
        $docUrl = getChangeRequestDocUrl($reqDetail['document_path'] ?? '');
        $currStatus = strtoupper($reqDetail['status'] ?? 'PENDING');
        $orig = !empty($reqDetail['field_changes']) ? @json_decode($reqDetail['field_changes'], true) : [];
?>
    <div style="margin-bottom: 1.5rem;">
        <nav style="font-size: 0.8125rem; color: var(--text-muted); margin-bottom: 0.75rem;">
            <a href="index.php" style="color: var(--primary); text-decoration: none;"><i class="fas fa-home"></i> Admin</a> &bull; 
            <a href="change_requests.php" style="color: var(--primary); text-decoration: none;">Change Requests</a> &bull; 
            <span>Request #<?= $reqDetail['id'] ?></span>
        </nav>

        <div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 1rem;">
            <div>
                <h1 style="font-size: 1.75rem; color: var(--primary); margin: 0; font-family: var(--font-heading); font-weight: 800; display: flex; align-items: center; gap: 0.5rem;">
                    <i class="fas fa-file-shield" style="color: var(--brand-red);"></i> Credential Change Request #<?= $reqDetail['id'] ?>
                </h1>
                <p style="color: var(--text-muted); font-size: 0.875rem; margin: 0.25rem 0 0;">
                    Submitted on <?= date('d M Y, h:i A', strtotime($reqDetail['created_at'])) ?> by <?= sanitize($reqDetail['adv_name'] ?: 'Advocate') ?>
                </p>
            </div>
            <div style="display: flex; gap: 0.5rem;">
                <a href="change_requests.php" class="btn btn-outline btn-sm">
                    <i class="fas fa-arrow-left me-1"></i> Back to Requests
                </a>
                <?php if (!empty($reqDetail['public_url'])): ?>
                    <a href="../profile.php?url=<?= urlencode($reqDetail['public_url']) ?>" target="_blank" class="btn btn-outline-primary btn-sm">
                        <i class="fas fa-eye me-1"></i> View Live Profile
                    </a>
                <?php endif; ?>
                <a href="advocate_edit.php?id=<?= $reqDetail['advocate_id'] ?>" target="_blank" class="btn btn-primary btn-sm">
                    <i class="fas fa-user-pen me-1"></i> Edit Advocate
                </a>
            </div>
        </div>
    </div>

    <!-- Status Banner -->
    <?php if ($currStatus === 'APPROVED'): ?>
        <div class="alert-admin alert-admin-success" style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 0.75rem; margin-bottom: 1.5rem; padding: 1rem 1.25rem;">
            <div style="display: flex; align-items: center; gap: 0.75rem;">
                <i class="fas fa-circle-check" style="font-size: 1.5rem; color: #16a34a;"></i>
                <div>
                    <strong style="font-size: 1rem; display: block;">Change Request Accepted & Applied</strong>
                    <span style="font-size: 0.825rem; opacity: 0.9;">
                        Approved by <strong><?= sanitize($reqDetail['reviewer_name'] ?: 'Administrator') ?></strong> on <?= !empty($reqDetail['reviewed_at']) ? date('d M Y, h:i A', strtotime($reqDetail['reviewed_at'])) : 'N/A' ?>. The advocate's credentials have been updated in the database.
                    </span>
                </div>
            </div>
            <a href="change_requests.php?action=reopen&id=<?= $reqDetail['id'] ?>" onclick="return confirm('Reopen this change request to Pending status?');" class="btn btn-outline-secondary btn-sm" style="font-size: 0.75rem;">
                <i class="fas fa-rotate-left me-1"></i> Re-open to Pending
            </a>
        </div>
    <?php elseif ($currStatus === 'REJECTED'): ?>
        <div class="alert-admin alert-admin-error" style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 0.75rem; margin-bottom: 1.5rem; padding: 1rem 1.25rem;">
            <div style="display: flex; align-items: center; gap: 0.75rem;">
                <i class="fas fa-circle-xmark" style="font-size: 1.5rem; color: #dc2626;"></i>
                <div>
                    <strong style="font-size: 1rem; display: block;">Change Request Rejected</strong>
                    <span style="font-size: 0.825rem; opacity: 0.9;">
                        Rejected by <strong><?= sanitize($reqDetail['reviewer_name'] ?: 'Administrator') ?></strong> on <?= !empty($reqDetail['reviewed_at']) ? date('d M Y, h:i A', strtotime($reqDetail['reviewed_at'])) : 'N/A' ?>. Profile was not modified.
                    </span>
                </div>
            </div>
            <a href="change_requests.php?action=reopen&id=<?= $reqDetail['id'] ?>" onclick="return confirm('Reopen this change request to Pending status for re-verification?');" class="btn btn-outline-secondary btn-sm" style="font-size: 0.75rem;">
                <i class="fas fa-rotate-left me-1"></i> Re-open to Pending
            </a>
        </div>
    <?php else: ?>
        <div class="alert-admin" style="background: #fffbeb; border: 1px solid #fde68a; color: #92400e; display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 0.75rem; margin-bottom: 1.5rem; padding: 1rem 1.25rem; border-radius: var(--radius-md);">
            <div style="display: flex; align-items: center; gap: 0.75rem;">
                <i class="fas fa-clock" style="font-size: 1.5rem; color: #d97706;"></i>
                <div>
                    <strong style="font-size: 1rem; display: block;">Pending Admin Review</strong>
                    <span style="font-size: 0.825rem;">
                        Carefully verify the requested credential changes against the supporting document before clicking <strong>Approve & Apply</strong>.
                    </span>
                </div>
            </div>
        </div>
    <?php endif; ?>

    <div style="display: grid; grid-template-columns: 1fr 1.6fr; gap: 1.5rem; align-items: flex-start;" class="mobile-grid-1">
        <!-- Left: Advocate Info & Document -->
        <div style="display: flex; flex-direction: column; gap: 1.25rem;">
            <!-- Advocate Card -->
            <div style="background: #ffffff; border: 1px solid #e2e8f0; border-radius: var(--radius-md); padding: 1.25rem; box-shadow: var(--shadow-sm);">
                <h3 style="font-size: 1.05rem; font-weight: 700; color: var(--primary); margin: 0 0 1rem; border-bottom: 1px solid #e2e8f0; padding-bottom: 0.5rem; display: flex; align-items: center; gap: 0.4rem;">
                    <i class="fas fa-id-card" style="color: var(--brand-red);"></i> Advocate Information
                </h3>
                <div style="display: flex; flex-direction: column; gap: 0.6rem; font-size: 0.85rem;">
                    <div>
                        <span style="color: #64748b; font-size: 0.75rem; text-transform: uppercase; font-weight: 700; display: block;">Full Name</span>
                        <strong style="font-size: 1rem; color: var(--primary);"><?= sanitize($reqDetail['adv_name'] ?: 'N/A') ?></strong>
                    </div>
                    <div>
                        <span style="color: #64748b; font-size: 0.75rem; text-transform: uppercase; font-weight: 700; display: block;">Mobile & Email</span>
                        <div><i class="fas fa-phone me-1" style="color: #64748b;"></i> <?= sanitize($reqDetail['adv_mobile'] ?: 'N/A') ?></div>
                        <?php if (!empty($reqDetail['adv_email'])): ?>
                            <div><i class="fas fa-envelope me-1" style="color: #64748b;"></i> <?= sanitize($reqDetail['adv_email']) ?></div>
                        <?php endif; ?>
                    </div>
                    <div>
                        <span style="color: #64748b; font-size: 0.75rem; text-transform: uppercase; font-weight: 700; display: block;">Current Bar Council</span>
                        <strong><?= sanitize($bcMap[$reqDetail['adv_bc_id']] ?? 'Not Assigned') ?></strong>
                    </div>
                    <div>
                        <span style="color: #64748b; font-size: 0.75rem; text-transform: uppercase; font-weight: 700; display: block;">Current Enrollment Number</span>
                        <code><?= sanitize($reqDetail['adv_e_no'] ?: 'None') ?></code>
                    </div>
                    <div>
                        <span style="color: #64748b; font-size: 0.75rem; text-transform: uppercase; font-weight: 700; display: block;">Current Enrollment Date & Year</span>
                        <span><?= sanitize($reqDetail['adv_e_date'] ?: 'N/A') ?> <?= !empty($reqDetail['adv_e_year']) ? ' (Year ' . sanitize($reqDetail['adv_e_year']) . ')' : '' ?></span>
                    </div>
                </div>
            </div>

            <!-- Supporting Document Card -->
            <div style="background: #ffffff; border: 1px solid #e2e8f0; border-radius: var(--radius-md); padding: 1.25rem; box-shadow: var(--shadow-sm);">
                <h3 style="font-size: 1.05rem; font-weight: 700; color: var(--primary); margin: 0 0 1rem; border-bottom: 1px solid #e2e8f0; padding-bottom: 0.5rem; display: flex; align-items: center; gap: 0.4rem;">
                    <i class="fas fa-paperclip" style="color: var(--brand-red);"></i> Supporting Document
                </h3>
                <?php if ($docUrl): 
                    $isPdf = (bool)preg_match('/\.pdf$/i', $docUrl);
                ?>
                    <div style="text-align: center;">
                        <?php if (!$isPdf): ?>
                            <a href="<?= sanitize($docUrl) ?>" target="_blank" title="Click to open image in full size">
                                <img src="<?= sanitize($docUrl) ?>" alt="Supporting Document" style="max-width: 100%; max-height: 240px; border-radius: var(--radius-sm); border: 1px solid #cbd5e1; margin-bottom: 0.75rem; display: block; margin-left: auto; margin-right: auto; object-fit: contain;">
                            </a>
                        <?php endif; ?>
                        <a href="<?= sanitize($docUrl) ?>" target="_blank" class="btn btn-outline-primary btn-sm" style="width: 100%; justify-content: center;">
                            <i class="fas <?= $isPdf ? 'fa-file-pdf' : 'fa-arrow-up-right-from-square' ?> me-1"></i> View Supporting Document
                        </a>
                    </div>
                <?php else: ?>
                    <div style="color: var(--text-muted); font-size: 0.85rem; padding: 1rem 0; text-align: center;">
                        <i class="fas fa-file-excel" style="font-size: 1.5rem; margin-bottom: 0.4rem; display: block; opacity: 0.5;"></i>
                        No supporting document was uploaded with this request.
                    </div>
                <?php endif; ?>
            </div>
        </div>

        <!-- Right: Changes Comparison & Admin Decision -->
        <div style="display: flex; flex-direction: column; gap: 1.25rem;">
            <!-- Comparison Table -->
            <div style="background: #ffffff; border: 1px solid #e2e8f0; border-radius: var(--radius-md); padding: 1.25rem; box-shadow: var(--shadow-sm);">
                <h3 style="font-size: 1.05rem; font-weight: 700; color: var(--primary); margin: 0 0 1rem; border-bottom: 1px solid #e2e8f0; padding-bottom: 0.5rem; display: flex; align-items: center; gap: 0.4rem;">
                    <i class="fas fa-right-left" style="color: var(--brand-red);"></i> Requested Credential Modifications
                </h3>

                <table class="admin-table" style="margin: 0; font-size: 0.85rem;">
                    <thead>
                        <tr>
                            <th style="width: 140px;">Credential Field</th>
                            <th>Original / Current Value</th>
                            <th>Requested Value</th>
                            <th style="width: 120px; text-align: right;">Status</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php 
                        $fieldsToCheck = [
                            ['key' => 'name', 'label' => 'Full Name', 'req' => $reqDetail['requested_name'], 'curr' => $orig['name'] ?? $reqDetail['adv_name']],
                            ['key' => 'mobile', 'label' => 'Primary Mobile', 'req' => $reqDetail['requested_mobile'], 'curr' => $orig['mobile'] ?? $reqDetail['adv_mobile']],
                            ['key' => 'e_no', 'label' => 'Enrollment No', 'req' => $reqDetail['requested_e_no'], 'curr' => $orig['e_no'] ?? $reqDetail['adv_e_no']],
                            ['key' => 'e_year', 'label' => 'Enrollment Year', 'req' => $reqDetail['requested_e_year'], 'curr' => $orig['e_year'] ?? $reqDetail['adv_e_year']],
                            ['key' => 'bc_id', 'label' => 'State Bar Council', 'req' => !empty($reqDetail['requested_bc_id']) ? ($bcMap[$reqDetail['requested_bc_id']] ?? ('ID #' . $reqDetail['requested_bc_id'])) : '', 'curr' => $bcMap[$orig['bc_id'] ?? $reqDetail['adv_bc_id']] ?? 'N/A'],
                            ['key' => 'e_date', 'label' => 'Date of Enrollment', 'req' => $reqDetail['requested_e_date'], 'curr' => $orig['e_date'] ?? $reqDetail['adv_e_date']]
                        ];
                        $hasAnyChanges = false;
                        foreach ($fieldsToCheck as $fc): 
                            if (empty($fc['req'])) continue;
                            $hasAnyChanges = true;
                        ?>
                            <tr>
                                <td style="font-weight: 700; color: #475569;"><?= $fc['label'] ?></td>
                                <td>
                                    <?php if ($currStatus === 'APPROVED'): ?>
                                        <span style="color: #64748b;"><?= sanitize($fc['curr'] ?: 'None') ?></span>
                                    <?php else: ?>
                                        <span style="color: #dc2626; text-decoration: line-through;"><?= sanitize($fc['curr'] ?: 'None') ?></span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <strong style="color: #16a34a; font-size: 0.95rem;"><?= sanitize($fc['req']) ?></strong>
                                </td>
                                <td style="text-align: right;">
                                    <?php if ($currStatus === 'APPROVED'): ?>
                                        <span class="badge" style="background: #dcfce7; color: #15803d; font-size: 0.72rem; padding: 0.2rem 0.5rem; border-radius: 9999px;">
                                            <i class="fas fa-check me-1"></i> Applied
                                        </span>
                                    <?php elseif ($currStatus === 'REJECTED'): ?>
                                        <span class="badge" style="background: #fee2e2; color: #b91c1c; font-size: 0.72rem; padding: 0.2rem 0.5rem; border-radius: 9999px;">
                                            <i class="fas fa-xmark me-1"></i> Rejected
                                        </span>
                                    <?php else: ?>
                                        <span class="badge" style="background: #fef3c7; color: #b45309; font-size: 0.72rem; padding: 0.2rem 0.5rem; border-radius: 9999px;">
                                            <i class="fas fa-clock me-1"></i> Pending
                                        </span>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        <?php if (!$hasAnyChanges): ?>
                            <tr>
                                <td colspan="4" style="text-align: center; color: var(--text-muted); padding: 1.5rem;">
                                    No specific credential fields requested for modification.
                                </td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>

            <!-- Reason Box -->
            <div style="background: #ffffff; border: 1px solid #e2e8f0; border-radius: var(--radius-md); padding: 1.25rem; box-shadow: var(--shadow-sm);">
                <h3 style="font-size: 1.05rem; font-weight: 700; color: var(--primary); margin: 0 0 0.75rem; border-bottom: 1px solid #e2e8f0; padding-bottom: 0.5rem;">
                    <i class="fas fa-comment-dots" style="color: var(--brand-red);"></i> Reason &amp; Justification Provided by Advocate
                </h3>
                <div style="background: #f8fafc; border-left: 3px solid var(--primary); padding: 0.85rem 1rem; border-radius: var(--radius-sm); font-size: 0.9rem; color: #334155; line-height: 1.5;">
                    <?= nl2br(sanitize($reqDetail['reason'])) ?>
                </div>
            </div>

            <!-- Admin Notes & Action Panel -->
            <div style="background: #ffffff; border: 1px solid #e2e8f0; border-radius: var(--radius-md); padding: 1.25rem; box-shadow: var(--shadow-sm);">
                <h3 style="font-size: 1.05rem; font-weight: 700; color: var(--primary); margin: 0 0 1rem; border-bottom: 1px solid #e2e8f0; padding-bottom: 0.5rem;">
                    <i class="fas fa-gavel" style="color: var(--brand-red);"></i> Admin Review &amp; Decision
                </h3>

                <?php if ($currStatus === 'PENDING'): ?>
                    <div style="display: flex; flex-direction: column; gap: 1rem;">
                        <!-- Approve Form -->
                        <form method="POST" style="background: #f0fdf4; border: 1px solid #bbf7d0; border-radius: var(--radius-sm); padding: 1rem;" onsubmit="return confirm('Confirm APPROVAL? The advocate credentials will be immediately updated in the live database.');">
                            <input type="hidden" name="request_id" value="<?= $reqDetail['id'] ?>">
                            <input type="hidden" name="action" value="approve">
                            <h4 style="margin: 0 0 0.5rem; font-size: 0.95rem; font-weight: 700; color: #16a34a;">
                                <i class="fas fa-check-circle me-1"></i> Approve &amp; Apply Changes
                            </h4>
                            <div style="margin-bottom: 0.75rem;">
                                <label style="font-size: 0.75rem; font-weight: 700; color: #374151; display: block; margin-bottom: 0.25rem;">Admin Approval Remarks</label>
                                <input type="text" name="admin_remarks" class="filter-input" value="Approved by Admin after verification." style="width: 100%; min-height: 38px;">
                            </div>
                            <button type="submit" class="btn btn-primary btn-sm" style="background: #16a34a; border-color: #16a34a;">
                                <i class="fas fa-check me-1"></i> Approve &amp; Apply Immediately
                            </button>
                        </form>

                        <!-- Reject Form -->
                        <form method="POST" style="background: #fef2f2; border: 1px solid #fecaca; border-radius: var(--radius-sm); padding: 1rem;" onsubmit="return confirm('Confirm REJECTION? The request will be marked as REJECTED and no changes will be applied.');">
                            <input type="hidden" name="request_id" value="<?= $reqDetail['id'] ?>">
                            <input type="hidden" name="action" value="reject">
                            <h4 style="margin: 0 0 0.5rem; font-size: 0.95rem; font-weight: 700; color: #dc2626;">
                                <i class="fas fa-times-circle me-1"></i> Reject Change Request
                            </h4>
                            <div style="margin-bottom: 0.75rem;">
                                <label style="font-size: 0.75rem; font-weight: 700; color: #374151; display: block; margin-bottom: 0.25rem;">Rejection Reason / Admin Note</label>
                                <input type="text" name="admin_remarks" class="filter-input" value="Request could not be verified with Bar Council records." style="width: 100%; min-height: 38px;">
                            </div>
                            <button type="submit" class="btn btn-outline-danger btn-sm">
                                <i class="fas fa-xmark me-1"></i> Reject Request
                            </button>
                        </form>
                    </div>
                <?php else: ?>
                    <div style="background: #f8fafc; border: 1px solid #e2e8f0; border-radius: var(--radius-sm); padding: 1rem; font-size: 0.85rem;">
                        <div style="margin-bottom: 0.5rem;">
                            <strong>Decision:</strong> 
                            <?php if ($currStatus === 'APPROVED'): ?>
                                <span style="color: #16a34a; font-weight: 700;">APPROVED &amp; APPLIED</span>
                            <?php else: ?>
                                <span style="color: #dc2626; font-weight: 700;">REJECTED</span>
                            <?php endif; ?>
                        </div>
                        <div style="margin-bottom: 0.5rem;">
                            <strong>Reviewed By:</strong> <?= sanitize($reqDetail['reviewer_name'] ?: 'Administrator') ?> 
                            (<?= !empty($reqDetail['reviewed_at']) ? date('d M Y, h:i A', strtotime($reqDetail['reviewed_at'])) : 'N/A' ?>)
                        </div>
                        <div>
                            <strong>Admin Note / Remarks:</strong> 
                            <span><?= sanitize($reqDetail['admin_remarks'] ?: 'None recorded.') ?></span>
                        </div>
                    </div>
                    <div style="margin-top: 1rem; display: flex; justify-content: flex-end; gap: 0.5rem;">
                        <a href="change_requests.php?action=delete&id=<?= $reqDetail['id'] ?>" onclick="return confirm('Permanently delete this change request log?');" class="btn btn-outline-danger btn-sm">
                            <i class="fas fa-trash me-1"></i> Delete Record
                        </a>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
<?php 
    require_once __DIR__ . '/includes/admin_footer.php';
    exit;
    endif;
}

// -------------------------------------------------------------
// List View
// -------------------------------------------------------------

// Filter
$statusFilter = strtoupper(sanitize($_GET['status'] ?? ''));
$where = ["1=1"];
$params = [];

if ($statusFilter === 'RESOLVED') {
    $where[] = "r.status IN ('APPROVED', 'REJECTED')";
} elseif (!empty($statusFilter) && in_array($statusFilter, ['PENDING', 'APPROVED', 'REJECTED'])) {
    $where[] = "r.status = ?";
    $params[] = $statusFilter;
}

$whereSql = implode(" AND ", $where);
$stmt = $db->prepare("SELECT r.*, 
                             a.name as adv_name, a.mobile as adv_mobile, a.email as adv_email, a.e_no as adv_e_no, a.e_year as adv_e_year, a.bc_id as adv_bc_id, a.e_date as adv_e_date, a.public_url, a.plan_type, a.type,
                             u.full_name as reviewer_name, u.user_name as reviewer_username
                      FROM advocate_change_requests r
                      LEFT JOIN advocate a ON r.advocate_id = a.id
                      LEFT JOIN op_user u ON r.reviewed_by = u.id
                      WHERE $whereSql 
                      ORDER BY CASE WHEN r.status = 'PENDING' THEN 1 ELSE 2 END, r.id DESC 
                      LIMIT 150");
$stmt->execute($params);
$requests = $stmt->fetchAll();

// Counts for tabs
$cntPending = (int)$db->query("SELECT COUNT(*) FROM advocate_change_requests WHERE status = 'PENDING'")->fetchColumn();
$cntApproved = (int)$db->query("SELECT COUNT(*) FROM advocate_change_requests WHERE status = 'APPROVED'")->fetchColumn();
$cntRejected = (int)$db->query("SELECT COUNT(*) FROM advocate_change_requests WHERE status = 'REJECTED'")->fetchColumn();
$cntTotal = $cntPending + $cntApproved + $cntRejected;
?>

<div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 1.5rem; flex-wrap: wrap; gap: 1rem;">
    <div>
        <h1 style="font-size: 1.75rem; color: var(--primary); margin: 0; font-family: var(--font-heading); font-weight: 800; display: flex; align-items: center; gap: 0.5rem;">
            <i class="fas fa-clipboard-check" style="color: var(--brand-red);"></i> Credential Change Requests
        </h1>
        <p style="color: var(--text-muted); font-size: 0.875rem; margin: 0.25rem 0 0;">
            Review pending change requests and view all verified accepted/rejected credentials.
        </p>
    </div>
    <div style="display: flex; gap: 0.5rem; flex-wrap: wrap;">
        <a href="change_requests.php" class="btn <?= empty($statusFilter) ? 'btn-primary' : 'btn-outline' ?> btn-sm">
            All (<?= $cntTotal ?>)
        </a>
        <a href="change_requests.php?status=PENDING" class="btn <?= $statusFilter === 'PENDING' ? 'btn-primary' : 'btn-outline' ?> btn-sm" style="position: relative;">
            Pending
            <?php if ($cntPending > 0): ?>
                <span class="badge" style="background: #ef4444; color: #fff; font-size: 0.7rem; padding: 0.15rem 0.45rem; border-radius: 9999px; margin-left: 0.35rem;"><?= $cntPending ?></span>
            <?php endif; ?>
        </a>
        <a href="change_requests.php?status=APPROVED" class="btn <?= $statusFilter === 'APPROVED' ? 'btn-primary' : 'btn-outline' ?> btn-sm" style="background: <?= $statusFilter === 'APPROVED' ? '#16a34a' : 'transparent' ?>; border-color: #16a34a; color: <?= $statusFilter === 'APPROVED' ? '#fff' : '#16a34a' ?>;">
            <i class="fas fa-check-circle me-1"></i> Accepted (<?= $cntApproved ?>)
        </a>
        <a href="change_requests.php?status=REJECTED" class="btn <?= $statusFilter === 'REJECTED' ? 'btn-primary' : 'btn-outline' ?> btn-sm" style="background: <?= $statusFilter === 'REJECTED' ? '#dc2626' : 'transparent' ?>; border-color: #dc2626; color: <?= $statusFilter === 'REJECTED' ? '#fff' : '#dc2626' ?>;">
            <i class="fas fa-circle-xmark me-1"></i> Rejected (<?= $cntRejected ?>)
        </a>
    </div>
</div>

<!-- Quick Stat Cards -->
<div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 1rem; margin-bottom: 1.5rem;">
    <!-- All Requests -->
    <a href="change_requests.php" style="text-decoration: none; color: inherit;">
        <div style="background: #ffffff; border: 1px solid <?= empty($statusFilter) ? 'var(--primary)' : '#e2e8f0' ?>; border-radius: var(--radius-md); padding: 1rem 1.25rem; box-shadow: <?= empty($statusFilter) ? '0 0 0 2px var(--primary)' : 'var(--shadow-sm)' ?>; display: flex; align-items: center; justify-content: space-between; transition: all 0.2s;">
            <div>
                <div style="font-size: 0.75rem; font-weight: 700; color: #64748b; text-transform: uppercase;">All Requests</div>
                <div style="font-size: 1.75rem; font-weight: 800; color: var(--primary); margin-top: 0.2rem;"><?= $cntTotal ?></div>
            </div>
            <div style="width: 44px; height: 44px; border-radius: 50%; background: #f1f5f9; display: flex; align-items: center; justify-content: center; color: var(--primary); font-size: 1.25rem;">
                <i class="fas fa-layer-group"></i>
            </div>
        </div>
    </a>

    <!-- Pending Review -->
    <a href="change_requests.php?status=PENDING" style="text-decoration: none; color: inherit;">
        <div style="background: #ffffff; border: 1px solid <?= $statusFilter === 'PENDING' ? '#f59e0b' : '#e2e8f0' ?>; border-radius: var(--radius-md); padding: 1rem 1.25rem; box-shadow: <?= $statusFilter === 'PENDING' ? '0 0 0 2px #f59e0b' : 'var(--shadow-sm)' ?>; display: flex; align-items: center; justify-content: space-between; transition: all 0.2s;">
            <div>
                <div style="font-size: 0.75rem; font-weight: 700; color: #b45309; text-transform: uppercase;">Pending Review</div>
                <div style="font-size: 1.75rem; font-weight: 800; color: #b45309; margin-top: 0.2rem;"><?= $cntPending ?></div>
            </div>
            <div style="width: 44px; height: 44px; border-radius: 50%; background: #fef3c7; display: flex; align-items: center; justify-content: center; color: #b45309; font-size: 1.25rem;">
                <i class="fas fa-clock"></i>
            </div>
        </div>
    </a>

    <!-- Accepted / Approved -->
    <a href="change_requests.php?status=APPROVED" style="text-decoration: none; color: inherit;">
        <div style="background: #ffffff; border: 1px solid <?= $statusFilter === 'APPROVED' ? '#16a34a' : '#e2e8f0' ?>; border-radius: var(--radius-md); padding: 1rem 1.25rem; box-shadow: <?= $statusFilter === 'APPROVED' ? '0 0 0 2px #16a34a' : 'var(--shadow-sm)' ?>; display: flex; align-items: center; justify-content: space-between; transition: all 0.2s;">
            <div>
                <div style="font-size: 0.75rem; font-weight: 700; color: #15803d; text-transform: uppercase;">Accepted &amp; Applied</div>
                <div style="font-size: 1.75rem; font-weight: 800; color: #15803d; margin-top: 0.2rem;"><?= $cntApproved ?></div>
            </div>
            <div style="width: 44px; height: 44px; border-radius: 50%; background: #dcfce7; display: flex; align-items: center; justify-content: center; color: #15803d; font-size: 1.25rem;">
                <i class="fas fa-check-circle"></i>
            </div>
        </div>
    </a>

    <!-- Rejected -->
    <a href="change_requests.php?status=REJECTED" style="text-decoration: none; color: inherit;">
        <div style="background: #ffffff; border: 1px solid <?= $statusFilter === 'REJECTED' ? '#dc2626' : '#e2e8f0' ?>; border-radius: var(--radius-md); padding: 1rem 1.25rem; box-shadow: <?= $statusFilter === 'REJECTED' ? '0 0 0 2px #dc2626' : 'var(--shadow-sm)' ?>; display: flex; align-items: center; justify-content: space-between; transition: all 0.2s;">
            <div>
                <div style="font-size: 0.75rem; font-weight: 700; color: #b91c1c; text-transform: uppercase;">Rejected Requests</div>
                <div style="font-size: 1.75rem; font-weight: 800; color: #b91c1c; margin-top: 0.2rem;"><?= $cntRejected ?></div>
            </div>
            <div style="width: 44px; height: 44px; border-radius: 50%; background: #fee2e2; display: flex; align-items: center; justify-content: center; color: #b91c1c; font-size: 1.25rem;">
                <i class="fas fa-circle-xmark"></i>
            </div>
        </div>
    </a>
</div>

<?php if ($msg): ?>
    <div class="alert-admin alert-admin-success"><i class="fas fa-circle-check"></i> <?= $msg ?></div>
<?php endif; ?>

<?php if ($err): ?>
    <div class="alert-admin alert-admin-error"><i class="fas fa-circle-xmark"></i> <?= sanitize($err) ?></div>
<?php endif; ?>

<div class="table-responsive">
    <table class="admin-table">
        <thead>
            <tr>
                <th style="width: 70px;">Req ID</th>
                <th>Advocate Profile</th>
                <th>Requested Changes</th>
                <th>Reason &amp; Supporting Doc</th>
                <th>Status &amp; Verification</th>
                <th style="text-align: right; min-width: 140px;">Action</th>
            </tr>
        </thead>
        <tbody>
            <?php if (!empty($requests)): ?>
                <?php foreach ($requests as $r): 
                    $currStatus = strtoupper($r['status'] ?? 'PENDING');
                    $docUrl = getChangeRequestDocUrl($r['document_path'] ?? '');
                    $orig = !empty($r['field_changes']) ? @json_decode($r['field_changes'], true) : [];
                ?>
                    <tr style="<?= $currStatus === 'APPROVED' ? 'background: rgba(220, 252, 231, 0.15);' : ($currStatus === 'REJECTED' ? 'background: rgba(254, 226, 226, 0.15);' : '') ?>">
                        <td style="font-weight: 700; color: var(--primary);">
                            <a href="change_requests.php?action=view&id=<?= $r['id'] ?>" style="color: var(--primary); text-decoration: none;">
                                #<?= $r['id'] ?>
                            </a>
                        </td>
                        <td>
                            <div style="font-weight: 700; color: var(--primary); font-size: 0.95rem;">
                                <?= sanitize($r['adv_name'] ?: 'Unknown Advocate') ?>
                            </div>
                            <div style="font-size: 0.78rem; color: var(--text-muted); margin-top: 0.15rem;">
                                <i class="fas fa-phone me-1"></i> <?= sanitize($r['adv_mobile'] ?: 'N/A') ?>
                            </div>
                            <div style="font-size: 0.78rem; color: var(--text-muted);">
                                <i class="fas fa-id-card me-1"></i> Live Enr: <strong style="color: <?= $currStatus === 'APPROVED' ? '#15803d' : 'inherit' ?>;"><?= sanitize($r['adv_e_no'] ?: 'N/A') ?></strong>
                                <?php if ($currStatus === 'APPROVED'): ?>
                                    <span class="badge" style="background: #dcfce7; color: #15803d; font-size: 0.65rem; padding: 0.1rem 0.35rem; border-radius: 9999px;">Live</span>
                                <?php endif; ?>
                            </div>
                            <?php if (!empty($r['adv_bc_id']) && !empty($bcMap[$r['adv_bc_id']])): ?>
                                <div style="font-size: 0.78rem; color: var(--text-muted);">
                                    <i class="fas fa-building-columns me-1"></i> Bar Council: <strong><?= sanitize($bcMap[$r['adv_bc_id']]) ?></strong>
                                </div>
                            <?php endif; ?>
                            <div style="margin-top: 0.35rem; display: flex; gap: 0.35rem; flex-wrap: wrap;">
                                <a href="change_requests.php?action=view&id=<?= $r['id'] ?>" class="btn btn-outline btn-sm" style="padding: 0.15rem 0.5rem; font-size: 0.7rem;">
                                    <i class="fas fa-file-lines me-1"></i> View Details
                                </a>
                                <a href="advocate_edit.php?id=<?= $r['advocate_id'] ?>" target="_blank" class="btn btn-outline btn-sm" style="padding: 0.15rem 0.5rem; font-size: 0.7rem;">
                                    <i class="fas fa-user-pen me-1"></i> Edit Advocate
                                </a>
                                <?php if (!empty($r['public_url'])): ?>
                                    <a href="../profile.php?url=<?= urlencode($r['public_url']) ?>" target="_blank" class="btn btn-outline btn-sm" style="padding: 0.15rem 0.5rem; font-size: 0.7rem; color: #15803d; border-color: #15803d;">
                                        <i class="fas fa-eye me-1"></i> Live Profile
                                    </a>
                                <?php endif; ?>
                            </div>
                        </td>
                        <td style="font-size: 0.85rem;">
                            <div style="background: #f8fafc; border: 1px solid #e2e8f0; border-radius: var(--radius-sm); padding: 0.6rem 0.75rem; display: flex; flex-direction: column; gap: 0.4rem;">
                                <?php if (!empty($r['requested_name'])): 
                                    $origName = $orig['name'] ?? '';
                                ?>
                                    <div>
                                        <span style="font-size: 0.72rem; text-transform: uppercase; font-weight: 700; color: #64748b; display: block;">Full Name:</span>
                                        <?php if ($currStatus === 'APPROVED'): ?>
                                            <div style="display: flex; align-items: center; gap: 0.35rem; flex-wrap: wrap;">
                                                <?php if (!empty($origName) && $origName !== $r['requested_name']): ?>
                                                    <span style="color: #64748b; text-decoration: line-through; font-size: 0.8rem;"><?= sanitize($origName) ?></span>
                                                    <i class="fas fa-arrow-right" style="font-size: 0.65rem; color: #64748b;"></i>
                                                <?php endif; ?>
                                                <strong style="color: #16a34a;"><i class="fas fa-check-circle me-1"></i> <?= sanitize($r['requested_name']) ?></strong>
                                                <span class="badge" style="background: #dcfce7; color: #15803d; font-size: 0.68rem; padding: 0.1rem 0.4rem; border-radius: 9999px;">Accepted</span>
                                            </div>
                                        <?php else: ?>
                                            <span style="color: #dc2626; text-decoration: line-through; font-size: 0.8rem;"><?= sanitize($origName ?: $r['adv_name']) ?></span>
                                            <i class="fas fa-arrow-right mx-1" style="font-size: 0.7rem; color: #64748b;"></i>
                                            <strong style="color: <?= $currStatus === 'REJECTED' ? '#dc2626' : '#16a34a' ?>;"><?= sanitize($r['requested_name']) ?></strong>
                                        <?php endif; ?>
                                    </div>
                                <?php endif; ?>

                                <?php if (!empty($r['requested_mobile'])): 
                                    $origMobile = $orig['mobile'] ?? '';
                                ?>
                                    <div>
                                        <span style="font-size: 0.72rem; text-transform: uppercase; font-weight: 700; color: #64748b; display: block;">Primary Mobile:</span>
                                        <?php if ($currStatus === 'APPROVED'): ?>
                                            <div style="display: flex; align-items: center; gap: 0.35rem; flex-wrap: wrap;">
                                                <?php if (!empty($origMobile) && $origMobile !== $r['requested_mobile']): ?>
                                                    <span style="color: #64748b; text-decoration: line-through; font-size: 0.8rem;"><?= sanitize($origMobile) ?></span>
                                                    <i class="fas fa-arrow-right" style="font-size: 0.65rem; color: #64748b;"></i>
                                                <?php endif; ?>
                                                <strong style="color: #16a34a;"><i class="fas fa-check-circle me-1"></i> <?= sanitize($r['requested_mobile']) ?></strong>
                                                <span class="badge" style="background: #dcfce7; color: #15803d; font-size: 0.68rem; padding: 0.1rem 0.4rem; border-radius: 9999px;">Accepted</span>
                                            </div>
                                        <?php else: ?>
                                            <span style="color: #dc2626; text-decoration: line-through; font-size: 0.8rem;"><?= sanitize($origMobile ?: $r['adv_mobile']) ?></span>
                                            <i class="fas fa-arrow-right mx-1" style="font-size: 0.7rem; color: #64748b;"></i>
                                            <strong style="color: <?= $currStatus === 'REJECTED' ? '#dc2626' : '#16a34a' ?>;"><?= sanitize($r['requested_mobile']) ?></strong>
                                        <?php endif; ?>
                                    </div>
                                <?php endif; ?>

                                <?php if (!empty($r['requested_e_no'])): 
                                    $origENo = $orig['e_no'] ?? '';
                                ?>
                                    <div>
                                        <span style="font-size: 0.72rem; text-transform: uppercase; font-weight: 700; color: #64748b; display: block;">Enrollment No:</span>
                                        <?php if ($currStatus === 'APPROVED'): ?>
                                            <div style="display: flex; align-items: center; gap: 0.35rem; flex-wrap: wrap;">
                                                <?php if (!empty($origENo) && $origENo !== $r['requested_e_no']): ?>
                                                    <span style="color: #64748b; text-decoration: line-through; font-size: 0.8rem;"><?= sanitize($origENo) ?></span>
                                                    <i class="fas fa-arrow-right" style="font-size: 0.65rem; color: #64748b;"></i>
                                                <?php endif; ?>
                                                <strong style="color: #16a34a;"><i class="fas fa-check-circle me-1"></i> <?= sanitize($r['requested_e_no']) ?></strong>
                                                <span class="badge" style="background: #dcfce7; color: #15803d; font-size: 0.68rem; padding: 0.1rem 0.4rem; border-radius: 9999px;">Accepted</span>
                                            </div>
                                        <?php else: ?>
                                            <span style="color: #dc2626; text-decoration: line-through; font-size: 0.8rem;"><?= sanitize($origENo ?: ($r['adv_e_no'] ?: 'None')) ?></span>
                                            <i class="fas fa-arrow-right mx-1" style="font-size: 0.7rem; color: #64748b;"></i>
                                            <strong style="color: <?= $currStatus === 'REJECTED' ? '#dc2626' : '#16a34a' ?>;"><?= sanitize($r['requested_e_no']) ?></strong>
                                        <?php endif; ?>
                                    </div>
                                <?php endif; ?>

                                <?php if (!empty($r['requested_e_year'])): 
                                    $origEYear = $orig['e_year'] ?? '';
                                ?>
                                    <div>
                                        <span style="font-size: 0.72rem; text-transform: uppercase; font-weight: 700; color: #64748b; display: block;">Enrollment Year:</span>
                                        <?php if ($currStatus === 'APPROVED'): ?>
                                            <div style="display: flex; align-items: center; gap: 0.35rem; flex-wrap: wrap;">
                                                <?php if (!empty($origEYear) && $origEYear !== $r['requested_e_year']): ?>
                                                    <span style="color: #64748b; text-decoration: line-through; font-size: 0.8rem;"><?= sanitize($origEYear) ?></span>
                                                    <i class="fas fa-arrow-right" style="font-size: 0.65rem; color: #64748b;"></i>
                                                <?php endif; ?>
                                                <strong style="color: #16a34a;"><i class="fas fa-check-circle me-1"></i> <?= sanitize($r['requested_e_year']) ?></strong>
                                                <span class="badge" style="background: #dcfce7; color: #15803d; font-size: 0.68rem; padding: 0.1rem 0.4rem; border-radius: 9999px;">Accepted</span>
                                            </div>
                                        <?php else: ?>
                                            <span style="color: #dc2626; text-decoration: line-through; font-size: 0.8rem;"><?= sanitize($origEYear ?: ($r['adv_e_year'] ?: 'None')) ?></span>
                                            <i class="fas fa-arrow-right mx-1" style="font-size: 0.7rem; color: #64748b;"></i>
                                            <strong style="color: <?= $currStatus === 'REJECTED' ? '#dc2626' : '#16a34a' ?>;"><?= sanitize($r['requested_e_year']) ?></strong>
                                        <?php endif; ?>
                                    </div>
                                <?php endif; ?>

                                <?php if (!empty($r['requested_bc_id'])): 
                                    $origBcId = $orig['bc_id'] ?? $r['adv_bc_id'];
                                ?>
                                    <div>
                                        <span style="font-size: 0.72rem; text-transform: uppercase; font-weight: 700; color: #64748b; display: block;">Bar Council:</span>
                                        <?php if ($currStatus === 'APPROVED'): ?>
                                            <div style="display: flex; align-items: center; gap: 0.35rem; flex-wrap: wrap;">
                                                <?php if (!empty($origBcId) && $origBcId != $r['requested_bc_id']): ?>
                                                    <span style="color: #64748b; text-decoration: line-through; font-size: 0.8rem;"><?= sanitize($bcMap[$origBcId] ?? 'Not Selected') ?></span>
                                                    <i class="fas fa-arrow-right" style="font-size: 0.65rem; color: #64748b;"></i>
                                                <?php endif; ?>
                                                <strong style="color: #16a34a;"><i class="fas fa-check-circle me-1"></i> <?= sanitize($bcMap[$r['requested_bc_id']] ?? ('ID #' . $r['requested_bc_id'])) ?></strong>
                                                <span class="badge" style="background: #dcfce7; color: #15803d; font-size: 0.68rem; padding: 0.1rem 0.4rem; border-radius: 9999px;">Accepted</span>
                                            </div>
                                        <?php else: ?>
                                            <span style="color: #dc2626; text-decoration: line-through; font-size: 0.8rem;"><?= sanitize($bcMap[$origBcId] ?? 'Not Selected') ?></span>
                                            <i class="fas fa-arrow-right mx-1" style="font-size: 0.7rem; color: #64748b;"></i>
                                            <strong style="color: <?= $currStatus === 'REJECTED' ? '#dc2626' : '#16a34a' ?>;"><?= sanitize($bcMap[$r['requested_bc_id']] ?? ('ID #' . $r['requested_bc_id'])) ?></strong>
                                        <?php endif; ?>
                                    </div>
                                <?php endif; ?>

                                <?php if (!empty($r['requested_e_date'])): 
                                    $origEDate = $orig['e_date'] ?? '';
                                ?>
                                    <div>
                                        <span style="font-size: 0.72rem; text-transform: uppercase; font-weight: 700; color: #64748b; display: block;">Date of Enrollment:</span>
                                        <?php if ($currStatus === 'APPROVED'): ?>
                                            <div style="display: flex; align-items: center; gap: 0.35rem; flex-wrap: wrap;">
                                                <?php if (!empty($origEDate) && $origEDate !== $r['requested_e_date']): ?>
                                                    <span style="color: #64748b; text-decoration: line-through; font-size: 0.8rem;"><?= sanitize($origEDate) ?></span>
                                                    <i class="fas fa-arrow-right" style="font-size: 0.65rem; color: #64748b;"></i>
                                                <?php endif; ?>
                                                <strong style="color: #16a34a;"><i class="fas fa-check-circle me-1"></i> <?= sanitize($r['requested_e_date']) ?></strong>
                                                <span class="badge" style="background: #dcfce7; color: #15803d; font-size: 0.68rem; padding: 0.1rem 0.4rem; border-radius: 9999px;">Accepted</span>
                                            </div>
                                        <?php else: ?>
                                            <span style="color: #dc2626; text-decoration: line-through; font-size: 0.8rem;"><?= sanitize($origEDate ?: ($r['adv_e_date'] ?: 'None')) ?></span>
                                            <i class="fas fa-arrow-right mx-1" style="font-size: 0.7rem; color: #64748b;"></i>
                                            <strong style="color: <?= $currStatus === 'REJECTED' ? '#dc2626' : '#16a34a' ?>;"><?= sanitize($r['requested_e_date']) ?></strong>
                                        <?php endif; ?>
                                    </div>
                                <?php endif; ?>
                            </div>
                        </td>
                        <td style="max-width: 250px;">
                            <div style="font-size: 0.85rem; color: #334155; line-height: 1.4; margin-bottom: 0.5rem;">
                                <strong>Reason:</strong> <?= nl2br(sanitize($r['reason'])) ?>
                            </div>
                            <?php if ($docUrl): ?>
                                <a href="<?= sanitize($docUrl) ?>" target="_blank" class="btn btn-outline btn-sm" style="padding: 0.2rem 0.5rem; font-size: 0.75rem; color: var(--brand-red); border-color: var(--brand-red);">
                                    <i class="fas fa-paperclip me-1"></i> View Supporting Document
                                </a>
                            <?php else: ?>
                                <span style="font-size: 0.75rem; color: var(--text-muted);"><i class="fas fa-file-excel me-1"></i> No document attached</span>
                            <?php endif; ?>

                            <?php if (!empty($r['admin_remarks'])): ?>
                                <div style="margin-top: 0.5rem; background: <?= $currStatus === 'REJECTED' ? '#fef2f2' : '#f0fdf4' ?>; border: 1px dashed <?= $currStatus === 'REJECTED' ? '#fca5a5' : '#86efac' ?>; padding: 0.35rem 0.5rem; border-radius: var(--radius-sm); font-size: 0.75rem; color: <?= $currStatus === 'REJECTED' ? '#991b1b' : '#166534' ?>;">
                                    <strong>Admin Note:</strong> <?= sanitize($r['admin_remarks']) ?>
                                </div>
                            <?php endif; ?>
                        </td>
                        <td>
                            <div style="font-size: 0.78rem; color: var(--text-muted); margin-bottom: 0.35rem;">
                                <div><i class="fas fa-calendar-day me-1"></i> <?= date('d M Y, h:i A', strtotime($r['created_at'])) ?></div>
                                <?php if (!empty($r['reviewed_at'])): ?>
                                    <div style="font-size: 0.72rem; color: #64748b; margin-top: 0.2rem;">
                                        <i class="fas fa-user-check me-1"></i> <?= sanitize($r['reviewer_name'] ?: 'Admin') ?> 
                                        &bull; <?= date('d M Y, h:i A', strtotime($r['reviewed_at'])) ?>
                                    </div>
                                <?php endif; ?>
                            </div>
                            <?php if ($currStatus === 'PENDING'): ?>
                                <span style="background: #fef3c7; color: #b45309; font-size: 0.75rem; font-weight: 700; padding: 0.2rem 0.6rem; border-radius: 9999px; display: inline-flex; align-items: center; gap: 0.25rem;">
                                    <i class="fas fa-clock"></i> Pending Review
                                </span>
                            <?php elseif ($currStatus === 'APPROVED'): ?>
                                <span style="background: #dcfce7; color: #15803d; font-size: 0.75rem; font-weight: 700; padding: 0.2rem 0.6rem; border-radius: 9999px; display: inline-flex; align-items: center; gap: 0.25rem;">
                                    <i class="fas fa-check-circle"></i> Accepted &amp; Applied
                                </span>
                            <?php else: ?>
                                <span style="background: #fee2e2; color: #b91c1c; font-size: 0.75rem; font-weight: 700; padding: 0.2rem 0.6rem; border-radius: 9999px; display: inline-flex; align-items: center; gap: 0.25rem;">
                                    <i class="fas fa-circle-xmark"></i> Rejected
                                </span>
                            <?php endif; ?>
                        </td>
                        <td style="text-align: right;">
                            <?php if ($currStatus === 'PENDING'): ?>
                                <div style="display: flex; flex-direction: column; gap: 0.35rem; align-items: flex-end;">
                                    <!-- Approve Form -->
                                    <form method="POST" onsubmit="return confirm('Are you sure you want to APPROVE this change request? The advocate\'s credentials will be updated immediately.');">
                                        <input type="hidden" name="request_id" value="<?= $r['id'] ?>">
                                        <input type="hidden" name="action" value="approve">
                                        <input type="hidden" name="admin_remarks" value="Approved by Admin after verification.">
                                        <button type="submit" class="btn btn-primary btn-sm" style="padding: 0.3rem 0.65rem; font-size: 0.75rem; background: #16a34a; border-color: #16a34a; width: 100%;">
                                            <i class="fas fa-check me-1"></i> Approve &amp; Apply
                                        </button>
                                    </form>

                                    <!-- Reject Form -->
                                    <form method="POST" onsubmit="return confirm('Are you sure you want to REJECT this change request?');">
                                        <input type="hidden" name="request_id" value="<?= $r['id'] ?>">
                                        <input type="hidden" name="action" value="reject">
                                        <input type="hidden" name="admin_remarks" value="Request could not be verified with Bar Council records.">
                                        <button type="submit" class="btn btn-outline-danger btn-sm" style="padding: 0.3rem 0.65rem; font-size: 0.75rem; width: 100%;">
                                            <i class="fas fa-xmark me-1"></i> Reject
                                        </button>
                                    </form>
                                </div>
                            <?php elseif ($currStatus === 'REJECTED'): ?>
                                <div style="display: flex; gap: 0.35rem; justify-content: flex-end; align-items: center;">
                                    <a href="change_requests.php?action=reopen&id=<?= $r['id'] ?>" onclick="return confirm('Re-open this rejected request back to Pending?');" class="btn btn-outline btn-sm" title="Re-open to Pending" style="padding: 0.2rem 0.5rem; font-size: 0.75rem;">
                                        <i class="fas fa-rotate-left me-1"></i> Reopen
                                    </a>
                                    <a href="change_requests.php?action=delete&id=<?= $r['id'] ?>" onclick="return confirm('Delete this change request record?');" class="btn btn-outline-danger btn-sm" title="Delete" style="padding: 0.2rem 0.5rem; font-size: 0.75rem;">
                                        <i class="fas fa-trash"></i>
                                    </a>
                                </div>
                            <?php else: ?>
                                <div style="display: flex; gap: 0.35rem; justify-content: flex-end; align-items: center;">
                                    <a href="advocate_edit.php?id=<?= $r['advocate_id'] ?>" target="_blank" class="btn btn-outline btn-sm" title="Edit Advocate" style="padding: 0.2rem 0.5rem; font-size: 0.75rem;">
                                        <i class="fas fa-user-pen"></i>
                                    </a>
                                    <a href="change_requests.php?action=delete&id=<?= $r['id'] ?>" onclick="return confirm('Delete this change request record?');" class="btn btn-outline-danger btn-sm" title="Delete" style="padding: 0.2rem 0.5rem; font-size: 0.75rem;">
                                        <i class="fas fa-trash"></i>
                                    </a>
                                </div>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
            <?php else: ?>
                <tr>
                    <td colspan="6" style="text-align: center; padding: 2.5rem; color: var(--text-muted);">
                        <i class="fas fa-inbox" style="font-size: 2.5rem; margin-bottom: 0.75rem; display: block; opacity: 0.4;"></i>
                        <?php if ($statusFilter === 'APPROVED'): ?>
                            No accepted credential change requests found.
                        <?php elseif ($statusFilter === 'REJECTED'): ?>
                            No rejected credential change requests found.
                        <?php elseif ($statusFilter === 'PENDING'): ?>
                            No pending credential change requests to review.
                        <?php else: ?>
                            No credential change requests found.
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endif; ?>
        </tbody>
    </table>
</div>

<?php require_once __DIR__ . '/includes/admin_footer.php'; ?>
