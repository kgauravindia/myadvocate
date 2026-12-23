<?php
// dashboard.php - Advocate Profile Management & Handle Claim Dashboard
require_once __DIR__ . '/config/app.php';

if (empty($_SESSION['advocate_id'])) {
    header("Location: login");
    exit;
}

$pageTitle = "Advocate Dashboard - My Advocate";
$db = getDB();

$advId = (int)$_SESSION['advocate_id'];
$advocate = null;
$msg = '';
$error = '';

try {
    $stmt = $db->prepare("SELECT * FROM advocate WHERE id = ? LIMIT 1");
    $stmt->execute([$advId]);
    $advocate = $stmt->fetch();
} catch (Exception $e) {}

if (!$advocate) {
    session_destroy();
    header("Location: login");
    exit;
}

// Record advocate activity in advocate_data table
recordAdvocateSeen($advId);

$isLocked = (
    (!empty($advocate['type']) && in_array(strtoupper(trim((string)$advocate['type'])), ['ACTIVE', 'HIDDEN'], true)) ||
    (!empty($advocate['status']) && strtoupper($advocate['status']) === 'ACTIVE') ||
    in_array(strtolower($advocate['plan_type'] ?? ''), ['registered', 'verified'])
);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = sanitize($_POST['action'] ?? 'update_profile');

    if ($action === 'upload_photo') {
        if (!empty($_FILES['photo']['name'])) {
            $res = uploadAdvocatePhoto($_FILES['photo'], $advId);
            if ($res['success']) {
                $msg = "Profile photo updated successfully.";
                recordAdvocateProfileUpdate($advId, ['photo' => 'Uploaded new profile photograph'], 'advocate');
                $stmt->execute([$advId]);
                $advocate = $stmt->fetch();
            } else {
                $error = $res['error'];
            }
        } else {
            $error = "Please choose a photo file to upload.";
        }
    } elseif ($action === 'upload_id_proof') {
        if (!empty($_FILES['id_proof']['name'])) {
            $res = uploadAdvocateIdProof($_FILES['id_proof'], $advId);
            if ($res['success']) {
                $msg = "ID proof document uploaded successfully. Verification is pending review.";
                recordAdvocateProfileUpdate($advId, ['id_proof' => 'Uploaded ID proof document'], 'advocate');
                $stmt->execute([$advId]);
                $advocate = $stmt->fetch();
            } else {
                $error = $res['error'];
            }
        } else {
            $error = "Please choose an ID proof file to upload.";
        }
    } elseif ($action === 'claim_handle') {
        $rawHandle = trim($_POST['handle'] ?? '');
        // Clean handle: lowercase, only alphanumeric, hyphen, dot, and underscore
        $cleanHandle = strtolower(preg_replace('/[^a-zA-Z0-9._-]/', '', $rawHandle));
        $cleanHandle = trim($cleanHandle, '._-');

        $reservedHandles = ['admin', 'api', 'login', 'register', 'dashboard', 'profile', 'acts', 'courts', 'tools', 'aibe', 'about', 'terms', 'privacy', 'disclaimer', 'contact', 'services', 'pricing', 'faq', 'video', 'college', 'law-college', 'bare-acts'];

        if (empty($cleanHandle) || strlen($cleanHandle) < 3 || strlen($cleanHandle) > 40) {
            $error = "Handle must be between 3 and 40 characters long and can contain letters, numbers, hyphens, and underscores.";
        } elseif (in_array($cleanHandle, $reservedHandles)) {
            $error = "The handle '@" . htmlspecialchars($cleanHandle) . "' is reserved by the system. Please choose a different handle.";
        } else {
            try {
                // Check if another advocate has already claimed this handle
                $chkStmt = $db->prepare("SELECT id FROM advocate WHERE public_url = ? AND id != ? LIMIT 1");
                $chkStmt->execute([$cleanHandle, $advId]);
                if ($chkStmt->fetch()) {
                    $error = "The handle '@" . htmlspecialchars($cleanHandle) . "' is already claimed by another advocate. Please try another handle.";
                } else {
                    $upStmt = $db->prepare("UPDATE advocate SET public_url = ?, updated_at = NOW() WHERE id = ?");
                    $upStmt->execute([$cleanHandle, $advId]);
                    $msg = "Congratulations! Your handle '@" . htmlspecialchars($cleanHandle) . "' has been claimed successfully.";
                    recordAdvocateProfileUpdate($advId, ['public_url' => 'Claimed custom handle @' . $cleanHandle], 'advocate');
                    
                    // Refresh data
                    $stmt->execute([$advId]);
                    $advocate = $stmt->fetch();
                }
            } catch (Exception $e) {
                $error = "Could not save handle. Please try again.";
            }
        }
    } elseif ($action === 'submit_change_request') {
        $reqName = sanitize($_POST['req_name'] ?? '');
        $reqMobile = sanitize($_POST['req_mobile'] ?? '');
        $reqENo = sanitize($_POST['req_e_no'] ?? '');
        $reqEYear = sanitize($_POST['req_e_year'] ?? '');
        $reqBcId = !empty($_POST['req_bc_id']) ? (int)$_POST['req_bc_id'] : null;
        $reqEDate = sanitize($_POST['req_e_date'] ?? '');
        $reason = sanitize($_POST['reason'] ?? '');

        if (empty($reqName) && empty($reqMobile) && empty($reqENo) && empty($reqEYear) && empty($reqBcId) && empty($reqEDate)) {
            $error = "Please specify at least one credential field you wish to change.";
        } elseif (empty($reason)) {
            $error = "Please provide a reason / justification for the change request.";
        } else {
            $docFilename = null;
            if (!empty($_FILES['change_doc']['name'])) {
                $uploadRes = uploadChangeRequestDoc($_FILES['change_doc'], $advId);
                if ($uploadRes['success']) {
                    $docFilename = $uploadRes['filename'];
                } else {
                    $error = $uploadRes['error'];
                }
            }

            if (empty($error)) {
                try {
                    ensureChangeRequestsSchema($db);
                    $originalSnapshot = [
                        'name' => $advocate['name'] ?? '',
                        'mobile' => $advocate['mobile'] ?? '',
                        'e_no' => $advocate['e_no'] ?? '',
                        'e_year' => $advocate['e_year'] ?? '',
                        'bc_id' => $advocate['bc_id'] ?? '',
                        'e_date' => $advocate['e_date'] ?? ''
                    ];
                    $stmtReq = $db->prepare("INSERT INTO advocate_change_requests 
                        (advocate_id, requested_name, requested_mobile, requested_e_no, requested_e_year, requested_bc_id, requested_e_date, field_changes, reason, document_path, status, created_at) 
                        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'PENDING', NOW())");
                    $stmtReq->execute([
                        $advId,
                        $reqName ?: null,
                        $reqMobile ?: null,
                        $reqENo ?: null,
                        $reqEYear ?: null,
                        $reqBcId ?: null,
                        $reqEDate ?: null,
                        json_encode($originalSnapshot, JSON_UNESCAPED_UNICODE),
                        $reason,
                        $docFilename
                    ]);
                    $msg = "Your change request has been submitted to the Admin for verification review. You can track status below.";
                } catch (Exception $e) {
                    $error = "Failed to submit change request: " . $e->getMessage();
                }
            }
        }
    } else {
        // General profile update
        $isLocked = (
            (!empty($advocate['type']) && strtoupper($advocate['type']) === 'ACTIVE') ||
            (!empty($advocate['status']) && strtoupper($advocate['status']) === 'ACTIVE') ||
            in_array(strtolower($advocate['plan_type'] ?? ''), ['registered', 'verified'])
        );

        if ($isLocked) {
            // Preserved locked credentials for Active / Verified advocates
            $name = $advocate['name'];
            $mobile = $advocate['mobile'];
            $eNo = $advocate['e_no'];
            $eYear = $advocate['e_year'];
            $bcId = $advocate['bc_id'];
            $eDate = $advocate['e_date'];
        } else {
            $name = decodeHtmlEntities(trim($_POST['name'] ?? ''));
            $mobile = sanitize($_POST['mobile'] ?? '');
            $eNo = sanitize($_POST['e_no'] ?? '');
            $bcId = sanitize($_POST['bc_id'] ?? '');
            $eDate = sanitize($_POST['e_date'] ?? '');
            $eYear = sanitize($_POST['e_year'] ?? '');
            if (empty($eYear) && !empty($eDate)) {
                if (preg_match('/(\d{4})/', $eDate, $ym)) {
                    $eYear = $ym[1];
                }
            }
        }

        // Editable fields
        $rName = decodeHtmlEntities(trim($_POST['r_name'] ?? ''));
        $gender = sanitize($_POST['gender'] ?? 'Male');
        $dob = sanitize($_POST['dob'] ?? '');
        $email = sanitize($_POST['email'] ?? '');
        $altMobile = sanitize($_POST['alt_mobile'] ?? '');
        $whatsapp = sanitize($_POST['whatsapp'] ?? '');

        // Practicing Courts & Jurisdiction
        $practicingCourtsArr = isset($_POST['practicing_courts']) && is_array($_POST['practicing_courts']) ? array_map('sanitize', $_POST['practicing_courts']) : [];
        $otherCourt = sanitize($_POST['other_court'] ?? '');
        if (!empty($otherCourt)) {
            $practicingCourtsArr[] = $otherCourt;
        }
        $practicingCourtsStr = implode(', ', array_filter(array_unique($practicingCourtsArr)));
        $court = sanitize($_POST['court'] ?? ($practicingCourtsArr[0] ?? ($advocate['court'] ?? 'CC')));
        $hcId = !empty($_POST['hc_id']) && is_numeric($_POST['hc_id']) ? (int)$_POST['hc_id'] : null;
        $aor = sanitize($_POST['aor'] ?? '');

        $practiceArea = decodeHtmlEntities(trim($_POST['practice_area'] ?? ''));
        $baCode = sanitize($_POST['ba_code'] ?? '');
        $sittingAddress = decodeHtmlEntities(trim($_POST['sitting_address'] ?? ''));

        // Education & Academic Credentials
        $education = sanitize($_POST['education'] ?? '');
        $univCode = sanitize($_POST['univ_code'] ?? '');
        if ($univCode === '__OTHER__') {
            $univCode = sanitize($_POST['univ_code_custom'] ?? '');
        }
        $collegeCode = sanitize($_POST['college_code'] ?? '');

        // Languages Known
        $languagesArr = [];
        if (!empty($_POST['languages_select']) && is_array($_POST['languages_select'])) {
            $languagesArr = array_map('decodeHtmlEntities', $_POST['languages_select']);
        }
        if (!empty($_POST['languages'])) {
            $rawLangs = explode(',', $_POST['languages']);
            foreach ($rawLangs as $rl) {
                $trimmed = trim(decodeHtmlEntities($rl));
                if (!empty($trimmed) && !in_array($trimmed, $languagesArr)) {
                    $languagesArr[] = $trimmed;
                }
            }
        }
        $languagesArr = array_filter(array_unique(array_map('trim', $languagesArr)));
        $languagesStr = implode(', ', $languagesArr);
        if (empty($languagesStr)) {
            $languagesStr = 'Hindi, English';
        }

        // Address details
        $address = decodeHtmlEntities(trim($_POST['address'] ?? ''));
        $mohallaVillage = decodeHtmlEntities(trim($_POST['mohalla_village'] ?? ''));
        $stateCode = sanitize($_POST['state_code'] ?? ($advocate['state_code'] ?? ''));
        $districtCode = sanitize($_POST['district_code'] ?? ($advocate['district_code'] ?? ''));
        $pincode = sanitize($_POST['pincode'] ?? '');

        // Privacy & Bio
        $mobileVis = sanitize($_POST['mobile_visibility'] ?? 'REGISTERED');
        $emailVis = sanitize($_POST['email_visibility'] ?? 'REGISTERED');
        $addrVis = sanitize($_POST['address_visibility'] ?? 'PRIVATE');
        $about = decodeHtmlEntities(trim($_POST['about'] ?? ''));

        // Profile Public Visibility (Only toggleable between ACTIVE and HIDDEN when profile is ACTIVE or HIDDEN)
        $currentAdvType = strtoupper(trim((string)($advocate['type'] ?? '')));
        $newAdvType = $advocate['type'] ?? 'PENDING';
        if (in_array($currentAdvType, ['ACTIVE', 'HIDDEN'], true) && isset($_POST['profile_visibility'])) {
            $reqVis = strtoupper(trim((string)$_POST['profile_visibility']));
            if (in_array($reqVis, ['ACTIVE', 'HIDDEN'], true)) {
                $newAdvType = $reqVis;
            }
        }

        // Public Profile Handle / Slug
        $rawPublicUrl = sanitize($_POST['public_url'] ?? ($advocate['public_url'] ?? ''));
        $publicUrl = preg_replace('/[^a-zA-Z0-9_\-\.]/', '', strtolower(trim($rawPublicUrl)));
        if (!empty($publicUrl) && $publicUrl !== ($advocate['public_url'] ?? '')) {
            $chkSlug = $db->prepare("SELECT id FROM advocate WHERE public_url = ? AND id != ? LIMIT 1");
            $chkSlug->execute([$publicUrl, $advId]);
            if ($chkSlug->fetch()) {
                $publicUrl = $advocate['public_url'] ?? generateAdvocatePublicUrl($name, $stateCode, $districtCode, $db, (int)$advId);
                $error = ($error ? $error . ' ' : '') . "Custom profile URL slug was already in use by another advocate. Retained previous URL.";
            }
        } elseif (empty($publicUrl)) {
            $publicUrl = $advocate['public_url'] ?? generateAdvocatePublicUrl($name, $stateCode, $districtCode, $db, (int)$advId);
        }

        try {
            $updateStmt = $db->prepare("UPDATE advocate SET 
                name = ?, r_name = ?, gender = ?, dob = ?, email = ?, mobile = ?, alt_mobile = ?, whatsapp = ?,
                e_no = ?, bc_id = ?, e_date = ?, e_year = ?, court = ?, practicing_courts = ?, hc_id = ?, aor = ?,
                practice_area = ?, languages = ?, ba_code = ?, sitting_address = ?,
                education = ?, univ_code = ?, college_code = ?,
                address = ?, mohalla_village = ?, state_code = ?, district_code = ?, pincode = ?,
                mobile_visibility = ?, email_visibility = ?, address_visibility = ?, about = ?, public_url = ?, type = ?,
                updated_at = NOW() 
                WHERE id = ?");
            $updateStmt->execute([
                $name, $rName, $gender, $dob, $email, $mobile, $altMobile, $whatsapp,
                $eNo, $bcId, $eDate, $eYear, $court, $practicingCourtsStr, $hcId, $aor,
                $practiceArea, $languagesStr, $baCode, $sittingAddress,
                $education, $univCode, $collegeCode,
                $address, $mohallaVillage, $stateCode, $districtCode, $pincode,
                $mobileVis, $emailVis, $addrVis, $about, $publicUrl, $newAdvType,
                $advId
            ]);
            $msg = "Profile details successfully updated and saved.";

            // Record what was updated in advocate_data
            $changedFields = [];
            if (($advocate['name'] ?? '') !== $name) $changedFields['name'] = $name;
            if (($advocate['r_name'] ?? '') !== $rName) $changedFields['r_name'] = $rName;
            if (($advocate['gender'] ?? '') !== $gender) $changedFields['gender'] = $gender;
            if (($advocate['dob'] ?? '') !== $dob) $changedFields['dob'] = $dob;
            if (($advocate['email'] ?? '') !== $email) $changedFields['email'] = $email;
            if (($advocate['mobile'] ?? '') !== $mobile) $changedFields['mobile'] = $mobile;
            if (($advocate['alt_mobile'] ?? '') !== $altMobile) $changedFields['alt_mobile'] = $altMobile;
            if (($advocate['whatsapp'] ?? '') !== $whatsapp) $changedFields['whatsapp'] = $whatsapp;
            if (($advocate['court'] ?? '') !== $court) $changedFields['court'] = $court;
            if ((string)($advocate['hc_id'] ?? '') !== (string)($hcId ?? '')) $changedFields['hc_id'] = (string)$hcId;
            if (($advocate['aor'] ?? '') !== $aor) $changedFields['aor'] = $aor;
            if (($advocate['practicing_courts'] ?? '') !== $practicingCourtsStr) $changedFields['practicing_courts'] = $practicingCourtsStr;
            if (($advocate['practice_area'] ?? '') !== $practiceArea) $changedFields['practice_area'] = $practiceArea;
            if (($advocate['languages'] ?? '') !== $languagesStr) $changedFields['languages'] = $languagesStr;
            if (($advocate['ba_code'] ?? '') !== $baCode) $changedFields['ba_code'] = $baCode;
            if (($advocate['sitting_address'] ?? '') !== $sittingAddress) $changedFields['sitting_address'] = $sittingAddress;
            if (($advocate['education'] ?? '') !== $education) $changedFields['education'] = $education;
            if (($advocate['univ_code'] ?? '') !== $univCode) $changedFields['univ_code'] = $univCode;
            if (($advocate['college_code'] ?? '') !== $collegeCode) $changedFields['college_code'] = $collegeCode;
            if (($advocate['address'] ?? '') !== $address) $changedFields['address'] = $address;
            if (($advocate['mohalla_village'] ?? '') !== $mohallaVillage) $changedFields['mohalla_village'] = $mohallaVillage;
            if (($advocate['state_code'] ?? '') !== $stateCode) $changedFields['state_code'] = $stateCode;
            if (($advocate['district_code'] ?? '') !== $districtCode) $changedFields['district_code'] = $districtCode;
            if (($advocate['pincode'] ?? '') !== $pincode) $changedFields['pincode'] = $pincode;
            if (($advocate['about'] ?? '') !== $about) $changedFields['about'] = 'Updated About & Practice Overview';
            if (($advocate['public_url'] ?? '') !== $publicUrl) $changedFields['public_url'] = $publicUrl;
            if (strtoupper(trim((string)($advocate['type'] ?? ''))) !== strtoupper(trim((string)$newAdvType))) $changedFields['profile_visibility'] = $newAdvType;
            if (empty($changedFields)) {
                $changedFields = ['Profile Details (Saved)'];
            }
            recordAdvocateProfileUpdate($advId, $changedFields, 'advocate');

            if (!empty($_FILES['photo']['name'])) {
                $resPhoto = uploadAdvocatePhoto($_FILES['photo'], $advId);
                if (!$resPhoto['success']) {
                    $error = ($error ? $error . ' ' : '') . $resPhoto['error'];
                }
            }

            if (!empty($_FILES['id_proof']['name'])) {
                $resId = uploadAdvocateIdProof($_FILES['id_proof'], $advId);
                if (!$resId['success']) {
                    $error = ($error ? $error . ' ' : '') . $resId['error'];
                }
            }
            
            // Refresh advocate data
            $stmt->execute([$advId]);
            $advocate = $stmt->fetch();
        } catch (Exception $e) {
            $error = "Error saving profile changes: " . $e->getMessage();
        }
    }
}

$isLocked = (
    (!empty($advocate['type']) && in_array(strtoupper(trim((string)$advocate['type'])), ['ACTIVE', 'HIDDEN'], true)) ||
    (!empty($advocate['status']) && strtoupper($advocate['status']) === 'ACTIVE') ||
    in_array(strtolower($advocate['plan_type'] ?? ''), ['registered', 'verified'])
);

$currentHandle = ltrim(trim($advocate['public_url'] ?? ''), '@');
$defaultSlug = generateAdvocateSlug($advocate);
$publicProfileUrl = getAdvocateUrl($advocate);
$handleUrl = $currentHandle ? APP_URL . "/@" . urlencode($currentHandle) : APP_URL . "/profile.php?id=" . $advocate['id'];
$advIndex = calculateAdvocateIndex($advocate);

$states = getStates();
$districts = !empty($advocate['state_code']) ? getDistrictsByState($advocate['state_code']) : [];
$barCouncils = getBarCouncils();
$barAssociations = getBarAssociations($advocate['state_code'] ?? '', $advocate['district_code'] ?? '');
$practiceAreasList = getAdvocatePracticeAreas();
$languagesList = getAdvocateLanguages();
$highCourtsList = getHighCourts();
$universitiesList = getLawUniversities();
$initialLawColleges = !empty($advocate['univ_code']) ? getLawCollegesByUniversity($advocate['univ_code']) : [];
$educationOptions = getEducationOptions();
$courtsList = getCourtsList();


$advChangeRequests = [];
try {
    $crStmt = $db->prepare("SELECT * FROM advocate_change_requests WHERE advocate_id = ? ORDER BY id DESC LIMIT 10");
    $crStmt->execute([$advId]);
    $advChangeRequests = $crStmt->fetchAll();
} catch (Exception $e) {}

require_once INCLUDES_PATH . '/header.php';
?>

<div class="container" style="padding-top: 1.5rem; padding-bottom: 4rem;">
    <!-- Breadcrumbs -->
    <nav style="font-size: 0.8125rem; color: var(--text-muted); margin-bottom: 1rem;">
        <a href="./" style="color: var(--primary); text-decoration: none;"><i class="fas fa-home"></i> Home</a> &bull; 
        <span>Dashboard</span> &bull; 
        <span><?= sanitize($advocate['name']) ?></span>
    </nav>

    <!-- Header Banner -->
    <div style="display: flex; justify-content: space-between; align-items: flex-start; margin-bottom: 1.5rem; flex-wrap: wrap; gap: 1rem;">
        <div>
            <div style="display: flex; align-items: center; gap: 0.5rem; flex-wrap: wrap; margin-bottom: 0.5rem;">
                <span style="display: inline-flex; align-items: center; gap: 0.4rem; background: #fee2e2; color: var(--brand-red); padding: 0.25rem 0.75rem; border-radius: 9999px; font-size: 0.75rem; font-weight: 700;">
                    <i class="fas fa-id-card"></i> Enr: <?= sanitize($advocate['e_no']) ?><?= !empty($advocate['e_year']) ? '/' . sanitize($advocate['e_year']) : '' ?>
                </span>
                <?= renderAdvocateIndexBadge($advIndex, 'pill') ?>
            </div>
            <h1 style="font-size: clamp(1.5rem, 4vw, 2rem); font-weight: 800; color: var(--primary); margin-bottom: 0.25rem;">
                Advocate Dashboard
            </h1>
            <p style="color: var(--text-muted); font-size: 0.9rem; margin-bottom: 0;">
                Welcome back, <strong><?= sanitize($advocate['name']) ?></strong>! Manage your profile, custom URL, and verified details.
            </p>
        </div>
        <div style="display: flex; gap: 0.5rem; flex-wrap: wrap; width: auto;" class="mobile-w-full">
            <a href="<?= $publicProfileUrl ?>" class="btn btn-outline-primary btn-sm" target="_blank" style="flex: 1; text-align: center; justify-content: center; min-height: 38px;">
                <i class="fas fa-eye me-1"></i> View Live Profile
            </a>
            <a href="logout.php" class="btn btn-outline btn-sm" style="flex: 0; min-height: 38px; justify-content: center;">
                <i class="fas fa-right-from-bracket"></i>
            </a>
        </div>
    </div>

    <!-- Alert Notifications -->
    <?php if ($msg): ?>
        <div class="stat-box" style="margin-bottom: 1.5rem; background: #f0fdf4; border-color: #86efac; color: #166534; font-weight: 600; display: flex; align-items: center; gap: 0.65rem; padding: 1rem 1.25rem; border-radius: var(--radius-md);">
            <i class="fas fa-circle-check" style="color: #16a34a; font-size: 1.25rem; flex-shrink: 0;"></i>
            <span style="font-size: 0.9375rem;"><?= sanitize($msg) ?></span>
        </div>
    <?php endif; ?>

    <?php if ($error): ?>
        <div class="stat-box" style="margin-bottom: 1.5rem; background: #fef2f2; border-color: #fca5a5; color: #b91c1c; font-weight: 600; display: flex; align-items: center; gap: 0.65rem; padding: 1rem 1.25rem; border-radius: var(--radius-md);">
            <i class="fas fa-triangle-exclamation" style="font-size: 1.25rem; flex-shrink: 0;"></i>
            <span style="font-size: 0.9375rem;"><?= sanitize($error) ?></span>
        </div>
    <?php endif; ?>

    <?php if (strtoupper(trim((string)($advocate['type'] ?? ''))) === 'PENDING'): ?>
        <div class="stat-box" style="margin-bottom: 1.5rem; background: #fffbeb; border: 1px solid #fde68a; color: #92400e; padding: 1rem 1.25rem; border-radius: var(--radius-md); display: flex; align-items: flex-start; gap: 0.85rem;">
            <i class="fas fa-clock" style="color: #f59e0b; font-size: 1.35rem; margin-top: 0.15rem; flex-shrink: 0;"></i>
            <div>
                <div style="font-weight: 700; font-size: 0.95rem; margin-bottom: 0.2rem; color: #78350f;">Profile Under Manual Verification</div>
                <div style="font-size: 0.875rem; color: #92400e; line-height: 1.45;">
                    Your advocate registration has been recorded and is currently awaiting manual authentication by our administration team. Your dashboard tools remain operational, and your verified badge will activate upon approval.
                </div>
            </div>
        </div>
    <?php endif; ?>

    <?php if (strtoupper(trim((string)($advocate['type'] ?? ''))) === 'HIDDEN'): ?>
        <div class="stat-box" style="margin-bottom: 1.5rem; background: #f8fafc; border: 1px solid #cbd5e1; color: #334155; padding: 1rem 1.25rem; border-radius: var(--radius-md); display: flex; align-items: flex-start; gap: 0.85rem;">
            <i class="fas fa-eye-slash" style="color: #64748b; font-size: 1.35rem; margin-top: 0.15rem; flex-shrink: 0;"></i>
            <div>
                <div style="font-weight: 700; font-size: 0.95rem; margin-bottom: 0.2rem; color: #1e293b;">Your Profile is Currently Hidden from Public</div>
                <div style="font-size: 0.875rem; color: #475569; line-height: 1.45;">
                    Your profile is not visible in public search results or directory listings. You can switch it back to <strong>Visible (ACTIVE)</strong> anytime in the <strong>Contact Privacy &amp; Visibility</strong> section below.
                </div>
            </div>
        </div>
    <?php endif; ?>

    <!-- ADVOCATE INDEX COMPLETION HERO CARD -->
    <div class="adv-index-meter-box" style="margin-bottom: 1.75rem; border-top: 4px solid <?= $advIndex['color'] ?>; background: #ffffff; border-radius: var(--radius-lg); box-shadow: var(--shadow-sm); padding: 1.25rem 1.5rem;">
        <div style="display: flex; justify-content: space-between; align-items: flex-start; flex-wrap: wrap; gap: 1rem; margin-bottom: 0.75rem;">
            <div>
                <div style="display: flex; align-items: center; gap: 0.5rem; margin-bottom: 0.25rem;">
                    <span class="adv-index-badge <?= $advIndex['badge_class'] ?>" style="font-size: 0.75rem; padding: 0.2rem 0.6rem;">
                        <i class="fas fa-bolt"></i> <?= $advIndex['grade'] ?> &bull; <?= $advIndex['label'] ?>
                    </span>
                    <span style="font-size: 0.8125rem; font-weight: 700; color: var(--text-muted);">
                        Profile Completeness
                    </span>
                </div>
                <h2 style="font-size: clamp(1.15rem, 3vw, 1.35rem); font-weight: 800; color: var(--primary); margin: 0;">
                    Profile is <span style="color: <?= $advIndex['color'] ?>;"><?= $advIndex['percent'] ?>% Complete</span>
                </h2>
            </div>
            <div style="text-align: right;">
                <div style="font-size: 1.75rem; font-weight: 900; color: <?= $advIndex['color'] ?>; line-height: 1;">
                    <?= $advIndex['percent'] ?>%
                </div>
                <small style="color: var(--text-muted); font-weight: 600; font-size: 0.75rem;">
                    <?= $advIndex['completed_count'] ?> of <?= $advIndex['total_count'] ?> Verified
                </small>
            </div>
        </div>

        <!-- Progress Bar -->
        <div class="adv-index-meter-bar-bg" style="height: 10px; margin: 0.5rem 0 1rem; border-radius: 9999px; background: #f1f5f9; overflow: hidden;">
            <div class="adv-index-meter-bar-fill" style="width: <?= $advIndex['percent'] ?>%; height: 100%; border-radius: 9999px; background: linear-gradient(90deg, <?= $advIndex['color'] ?> 0%, var(--brand-gold) 100%); transition: width 0.4s ease;"></div>
        </div>

        <!-- Checklist Grid -->
        <div class="adv-index-checklist" style="display: grid; grid-template-columns: repeat(auto-fit, minmax(180px, 1fr)); gap: 0.5rem;">
            <?php foreach ($advIndex['breakdown'] as $b): ?>
                <div class="adv-index-item <?= $b['completed'] ? 'completed' : 'pending' ?>" style="display: flex; justify-content: space-between; align-items: center; padding: 0.5rem 0.75rem; border-radius: var(--radius-sm); font-size: 0.8125rem; background: <?= $b['completed'] ? '#f0fdf4' : '#f8fafc' ?>; border: 1px solid <?= $b['completed'] ? '#bbf7d0' : '#e2e8f0' ?>; color: <?= $b['completed'] ? '#166534' : '#64748b' ?>;">
                    <div style="display: flex; align-items: center; gap: 0.4rem; overflow: hidden; text-overflow: ellipsis; white-space: nowrap;">
                        <i class="fas <?= $b['completed'] ? 'fa-circle-check text-success' : 'fa-circle-exclamation' ?>"></i>
                        <span title="<?= sanitize($b['tip']) ?>" style="font-weight: 600;"><?= sanitize($b['title']) ?></span>
                    </div>
                    <span style="font-weight: 700; font-size: 0.75rem; margin-left: 0.25rem; white-space: nowrap;">
                        <?= $b['completed'] ? '+' . $b['weight'] . '%' : 'Missing' ?>
                    </span>
                </div>
            <?php endforeach; ?>
        </div>
    </div>

    <!-- 1. CLAIM PUBLIC URL HERO CARD -->
    <div class="stat-box" style="padding: 1.5rem; margin-bottom: 2rem; border-top: 4px solid var(--brand-gold); background: linear-gradient(135deg, rgba(255, 251, 235, 0.75) 0%, rgba(254, 242, 242, 0.75) 100%); border-radius: var(--radius-lg); box-shadow: var(--shadow-sm);">
        <div style="display: flex; justify-content: space-between; align-items: flex-start; flex-wrap: wrap; gap: 1.25rem;">
            <div style="max-width: 620px; width: 100%;">
                <div style="display: flex; align-items: center; gap: 0.5rem; margin-bottom: 0.35rem; flex-wrap: wrap;">
                    <span class="badge-verification badge-verified" style="font-size: 0.75rem; padding: 0.2rem 0.6rem;">
                        <i class="fas fa-link"></i> Public Profile URL
                    </span>
                    <?php if ($currentHandle): ?>
                        <span style="font-size: 0.75rem; font-weight: 700; color: #15803d; background: #dcfce7; padding: 0.2rem 0.5rem; border-radius: var(--radius-sm);">
                            <i class="fas fa-check-circle"></i> Active: @<?= sanitize($currentHandle) ?>
                        </span>
                    <?php endif; ?>
                </div>

                <h2 style="font-size: 1.25rem; font-weight: 800; color: var(--primary); margin-bottom: 0.35rem;">
                    <?= $currentHandle ? 'Your Unique Profile Handle' : 'Claim Your Unique Public Profile URL' ?>
                </h2>
                <p style="color: var(--text-main); font-size: 0.875rem; line-height: 1.5; margin-bottom: 0.85rem;">
                    Share your personalized profile link on visiting cards, court documents, and WhatsApp.
                </p>

                <?php if ($currentHandle): ?>
                    <div style="background: #ffffff; border: 1px solid var(--border-color); border-radius: var(--radius-md); padding: 0.65rem 0.85rem; margin-bottom: 0.85rem; display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 0.5rem;">
                        <div style="font-family: monospace; font-size: 0.9rem; font-weight: 700; color: var(--primary); word-break: break-all;">
                            <span style="color: var(--text-muted);">https://myadv.in/@</span><span style="color: var(--brand-red);"><?= sanitize($currentHandle) ?></span>
                        </div>
                        <div style="display: flex; gap: 0.5rem; width: 100%; max-width: 220px;" class="handle-action-row">
                            <button type="button" class="btn btn-outline btn-sm btn-copy-link" data-url="https://myadv.in/@<?= sanitize($currentHandle) ?>" style="flex: 1; justify-content: center; font-size: 0.8125rem;">
                                <i class="fas fa-link me-1"></i> Copy
                            </button>
                            <a href="<?= $publicProfileUrl ?>" target="_blank" class="btn btn-primary btn-sm" style="flex: 1; justify-content: center; font-size: 0.8125rem;">
                                <i class="fas fa-arrow-up-right-from-square me-1"></i> Open
                            </a>
                        </div>
                    </div>
                <?php endif; ?>

                <!-- Claim / Edit Form -->
                <form action="dashboard" method="POST">
                    <input type="hidden" name="action" value="claim_handle">
                    <div style="display: flex; gap: 0.5rem; flex-wrap: wrap;">
                        <div style="position: relative; flex: 1; min-width: 180px;">
                            <input type="text" name="handle" class="filter-input" value="<?= sanitize($currentHandle ?: $defaultSlug) ?>" placeholder="yourhandle (e.g. kumargaurav)" required pattern="[a-zA-Z0-9._-]{3,40}" style="font-weight: 600; min-height: 42px;">
                        </div>
                        <button type="submit" class="btn btn-primary btn-md" style="font-weight: 700; min-height: 42px; padding: 0 1.25rem;">
                            <i class="fas fa-badge-check me-1"></i> <?= $currentHandle ? 'Update Handle' : 'Claim Handle' ?>
                        </button>
                    </div>
                    <small style="display: block; margin-top: 0.35rem; color: var(--text-muted); font-size: 0.75rem;">
                        Allowed: letters, numbers, hyphens, underscores (3-40 chars).
                    </small>
                </form>
            </div>

            <!-- Share Card -->
            <div style="background: #ffffff; border: 1px solid var(--border-color); border-radius: var(--radius-md); padding: 1rem; width: 100%; max-width: 260px; text-align: center;" class="share-box-mobile">
                <div style="font-size: 0.8125rem; font-weight: 700; color: var(--text-muted); margin-bottom: 0.5rem;">
                    Quick Share Profile
                </div>
                <div style="display: flex; flex-direction: column; gap: 0.5rem;">
                    <?php $shareLink = $currentHandle ? "https://myadv.in/@" . urlencode($currentHandle) : "https://myadv.in/profile.php?id=" . $advocate['id']; ?>
                    <a href="https://api.whatsapp.com/send?text=<?= urlencode("Connect with Advocate " . $advocate['name'] . " on My Advocate: " . $shareLink) ?>" target="_blank" rel="noopener noreferrer" class="btn btn-outline-success btn-sm" style="width: 100%; justify-content: center; color: #16a34a; border-color: #86efac; min-height: 38px;">
                        <i class="fab fa-whatsapp me-1"></i> WhatsApp
                    </a>
                    <button type="button" class="btn btn-outline btn-sm btn-copy-link" data-url="<?= sanitize($shareLink) ?>" style="width: 100%; justify-content: center; min-height: 38px;">
                        <i class="fas fa-copy me-1"></i> Copy Link
                    </button>
                </div>
            </div>
        </div>
    </div>

    <!-- 2. MAIN DASHBOARD CONTENT GRID -->
    <div class="dash-layout-grid">
        <style>
            .dash-layout-grid {
                display: grid;
                grid-template-columns: 2fr 1fr;
                gap: 1.75rem;
                align-items: start;
            }
            .form-grid-2 {
                display: grid;
                grid-template-columns: 1fr 1fr;
                gap: 1rem;
                margin-bottom: 1rem;
            }
            .court-checkbox-grid {
                display: grid;
                grid-template-columns: repeat(auto-fit, minmax(140px, 1fr));
                gap: 0.65rem;
                background: #ffffff;
                padding: 0.85rem 1rem;
                border-radius: var(--radius-md);
                border: 1px solid var(--border-color);
            }
            .court-check-card {
                display: flex;
                align-items: center;
                gap: 0.5rem;
                font-size: 0.875rem;
                font-weight: 600;
                cursor: pointer;
                padding: 0.4rem 0.5rem;
                border-radius: 6px;
                transition: background 0.2s;
            }
            .court-check-card:hover {
                background: #f8fafc;
            }
            .radio-group-row {
                display: flex;
                gap: 0.75rem;
                align-items: center;
                flex-wrap: wrap;
                padding-top: 0.25rem;
            }
            .radio-card-pill {
                display: inline-flex;
                align-items: center;
                gap: 0.4rem;
                font-size: 0.875rem;
                font-weight: 600;
                cursor: pointer;
                padding: 0.45rem 0.85rem;
                border-radius: 9999px;
                background: #ffffff;
                border: 1px solid var(--border-color);
                transition: all 0.2s;
            }
            .radio-card-pill:has(input:checked) {
                background: #fee2e2;
                border-color: var(--brand-red);
                color: var(--brand-red);
            }
            .phone-input-group {
                display: flex;
                align-items: stretch;
            }
            .phone-input-prefix {
                padding: 0 0.75rem;
                background: #f1f5f9;
                border: 1px solid var(--border-color);
                border-right: none;
                border-radius: var(--radius-md) 0 0 var(--radius-md);
                font-weight: 700;
                font-size: 0.8125rem;
                color: var(--text-muted);
                display: flex;
                align-items: center;
                justify-content: center;
            }
            .phone-input-field {
                border-radius: 0 var(--radius-md) var(--radius-md) 0 !important;
            }
            .section-card-box {
                background: #ffffff;
                padding: 1.5rem;
                border-radius: var(--radius-lg);
                border: 1px solid var(--border-color);
                margin-bottom: 1.5rem;
                box-shadow: var(--shadow-sm);
            }
            .input-locked {
                background-color: #f1f5f9 !important;
                color: #475569 !important;
                border-color: #cbd5e1 !important;
                cursor: not-allowed !important;
                font-weight: 600 !important;
            }
            .prefix-locked {
                background-color: #e2e8f0 !important;
                color: #64748b !important;
            }
            .locked-badge {
                font-size: 0.7rem;
                font-weight: 700;
                color: var(--brand-red);
                background: #fee2e2;
                padding: 0.15rem 0.5rem;
                border-radius: 9999px;
                display: inline-flex;
                align-items: center;
                gap: 0.25rem;
            }

            @media(max-width: 991px) {
                .dash-layout-grid {
                    grid-template-columns: 1fr !important;
                }
                .share-box-mobile {
                    max-width: 100% !important;
                }
            }
            @media(max-width: 640px) {
                .form-grid-2 {
                    grid-template-columns: 1fr !important;
                    gap: 0.75rem;
                }
                .section-card-box {
                    padding: 1.15rem 1rem !important;
                }
                .upload-grid-row {
                    grid-template-columns: 1fr !important;
                }
                .mobile-w-full {
                    width: 100% !important;
                }
                .handle-action-row {
                    max-width: 100% !important;
                }
            }
        </style>

        <!-- Left Column: Edit Form & Documents -->
        <div style="display: flex; flex-direction: column; gap: 1.75rem;">
            
            <!-- Photo & ID Proof Upload Card -->
            <div class="stat-box" style="padding: 1.5rem; border-top: 4px solid var(--brand-red); border-radius: var(--radius-lg); box-shadow: var(--shadow-sm);">
                <h3 style="font-size: 1.15rem; font-weight: 700; margin-bottom: 1.25rem; color: var(--primary); display: flex; align-items: center; gap: 0.5rem;">
                    <i class="fas fa-camera-rotate" style="color: var(--brand-red);"></i> Profile Photograph &amp; ID Proof
                </h3>

                <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 1.25rem;" class="upload-grid-row">

                    <!-- 1. Advocate Photograph -->
                    <div style="background: #f8fafc; border: 1px solid var(--border-color); border-radius: var(--radius-md); padding: 1.15rem; display: flex; flex-direction: column; justify-content: space-between;">
                        <div>
                            <div style="display: flex; align-items: center; gap: 0.85rem; margin-bottom: 0.75rem;">
                                <div style="width: 60px; height: 60px; border-radius: 50%; overflow: hidden; background: #ffffff; border: 2px solid var(--brand-gold); display: flex; align-items: center; justify-content: center; font-size: 1.35rem; font-weight: 800; color: var(--brand-red); flex-shrink: 0; box-shadow: var(--shadow-sm);">
                                    <?php 
                                    $dashPhotoUrl = getAdvocatePhotoUrl($advocate['photo'] ?? '');
                                    if ($dashPhotoUrl): 
                                    ?>
                                        <img src="<?= sanitize($dashPhotoUrl) ?>" alt="<?= sanitize($advocate['name']) ?>" style="width: 100%; height: 100%; object-fit: cover;">
                                    <?php else: ?>
                                        <?= strtoupper(substr(trim($advocate['name'] ?: 'A'), 0, 1)) ?>
                                    <?php endif; ?>
                                </div>
                                <div>
                                    <h4 style="font-size: 0.95rem; font-weight: 700; color: var(--primary); margin: 0 0 0.15rem;">Profile Photograph</h4>
                                    <span style="font-size: 0.75rem; color: var(--text-muted);">Max 50 KB (JPG, PNG)</span>
                                </div>
                            </div>
                        </div>

                        <form action="dashboard" method="POST" enctype="multipart/form-data">
                            <input type="hidden" name="action" value="upload_photo">
                            <div style="margin-bottom: 0.65rem;">
                                <input type="file" name="photo" accept=".jpg,.jpeg,.png" required class="filter-input" style="padding: 0.4rem 0.5rem; font-size: 0.8125rem; min-height: 38px;">
                            </div>
                            <button type="submit" class="btn btn-primary btn-sm" style="width: 100%; justify-content: center; min-height: 36px;">
                                <i class="fas fa-cloud-arrow-up me-1"></i> Upload Photo
                            </button>
                        </form>
                    </div>

                    <!-- 2. ID Proof Document -->
                    <div style="background: #f8fafc; border: 1px solid var(--border-color); border-radius: var(--radius-md); padding: 1.15rem; display: flex; flex-direction: column; justify-content: space-between;">
                        <div>
                            <div style="display: flex; align-items: center; gap: 0.75rem; margin-bottom: 0.75rem;">
                                <div style="width: 44px; height: 44px; border-radius: var(--radius-md); background: #fef2f2; color: var(--brand-red); display: flex; align-items: center; justify-content: center; font-size: 1.15rem; flex-shrink: 0;">
                                    <i class="fas fa-id-card-clip"></i>
                                </div>
                                <div>
                                    <h4 style="font-size: 0.95rem; font-weight: 700; color: var(--primary); margin: 0 0 0.15rem;">ID Proof Document</h4>
                                    <span style="font-size: 0.75rem; color: var(--text-muted);">Max 100 KB (JPG, PNG, PDF)</span>
                                </div>
                            </div>
                            <?php 
                            $dashIdUrl = getAdvocateIdProofUrl($advocate['id_proof'] ?? '');
                            if ($dashIdUrl): 
                                $dashIsPdf = (bool)preg_match('/\.pdf$/i', $dashIdUrl);
                            ?>
                                <div style="margin-bottom: 0.75rem; text-align: center;">
                                    <?php if (!$dashIsPdf): ?>
                                        <a href="<?= sanitize($dashIdUrl) ?>" target="_blank" rel="noopener noreferrer" title="Click to view full image in new tab">
                                            <img src="<?= sanitize($dashIdUrl) ?>" alt="ID Proof" style="max-width: 100%; max-height: 180px; object-fit: contain; border-radius: 6px; border: 1px solid #cbd5e1; box-shadow: 0 1px 3px rgba(0,0,0,0.1); background: #fff; margin-bottom: 0.5rem; display: block; margin-left: auto; margin-right: auto;">
                                        </a>
                                    <?php endif; ?>
                                    <a href="<?= sanitize($dashIdUrl) ?>" target="_blank" rel="noopener noreferrer" class="btn btn-outline-success btn-sm" style="padding: 0.25rem 0.6rem; font-size: 0.75rem; width: 100%; justify-content: center;">
                                        <i class="fas <?= $dashIsPdf ? 'fa-file-pdf' : 'fa-arrow-up-right-from-square' ?> me-1"></i> View Uploaded ID Document
                                    </a>
                                </div>
                            <?php else: ?>
                                <div style="margin-bottom: 0.75rem;">
                                    <span style="display: inline-flex; align-items: center; gap: 0.35rem; font-size: 0.75rem; color: #b45309; background: #fef3c7; padding: 0.2rem 0.5rem; border-radius: var(--radius-sm); font-weight: 600;">
                                        <i class="fas fa-clock"></i> ID Proof Pending Upload
                                    </span>
                                </div>
                            <?php endif; ?>
                        </div>

                        <form action="dashboard" method="POST" enctype="multipart/form-data">
                            <input type="hidden" name="action" value="upload_id_proof">
                            <div style="margin-bottom: 0.65rem;">
                                <input type="file" name="id_proof" accept=".jpg,.jpeg,.png,.pdf" required class="filter-input" style="padding: 0.4rem 0.5rem; font-size: 0.8125rem; min-height: 38px;">
                            </div>
                            <button type="submit" class="btn btn-outline-primary btn-sm" style="width: 100%; justify-content: center; min-height: 36px;">
                                <i class="fas fa-shield-halved me-1"></i> Upload ID Proof
                            </button>
                        </form>
                    </div>
                </div>
            </div>

            <!-- Profile Info Form with 3 Clean Mobile-Friendly Sections -->
            <?php 
            $savedCourts = array_map('trim', explode(',', $advocate['practicing_courts'] ?? ''));
            if (empty($savedCourts) && !empty($advocate['court'])) {
                $savedCourts[] = $advocate['court'];
            }
            $isDistrictCourt = in_array('District Court', $savedCourts) || in_array('CC', $savedCourts) || in_array('District', $savedCourts);
            $isHighCourt = in_array('High Court', $savedCourts) || in_array('HC', $savedCourts);
            $isSupremeCourt = in_array('Supreme Court', $savedCourts) || in_array('SC', $savedCourts);
            $isTribunals = in_array('Tribunals', $savedCourts) || in_array('TR', $savedCourts) || in_array('Tribunal', $savedCourts) || in_array('DRT', $savedCourts) || in_array('NCLT', $savedCourts);

            $standardCourts = ['District Court', 'CC', 'District', 'High Court', 'HC', 'Supreme Court', 'SC', 'Tribunals', 'TR', 'Tribunal', 'DRT', 'NCLT'];
            $otherCourtsList = array_diff($savedCourts, $standardCourts);
            $otherCourtVal = implode(', ', $otherCourtsList);
            ?>
            <div class="stat-box" style="padding: 1.5rem; border-radius: var(--radius-lg); box-shadow: var(--shadow-sm);" id="profile-edit">
                <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 1.5rem; border-bottom: 2px solid var(--border-color); padding-bottom: 0.85rem; flex-wrap: wrap; gap: 0.5rem;">
                    <div>
                        <h3 style="font-size: 1.25rem; font-weight: 800; color: var(--primary); margin: 0; display: flex; align-items: center; gap: 0.5rem;">
                            <i class="fas fa-user-pen" style="color: var(--brand-red);"></i> Update Advocate Profile
                        </h3>
                        <p style="font-size: 0.8125rem; color: var(--text-muted); margin: 0.2rem 0 0;">
                            Keep your personal, professional, and address information up to date.
                        </p>
                    </div>
                </div>

                <?php if ($isLocked): ?>
                    <div style="background: #f8fafc; border: 1px solid #e2e8f0; border-left: 4px solid var(--brand-red); padding: 0.85rem 1.15rem; border-radius: var(--radius-sm); margin-bottom: 1.25rem; font-size: 0.8125rem; color: #475569; display: flex; justify-content: space-between; align-items: center; gap: 1rem; flex-wrap: wrap;">
                        <div style="display: flex; align-items: center; gap: 0.6rem; flex: 1; min-width: 260px;">
                            <i class="fas fa-shield-halved" style="color: var(--brand-red); font-size: 1.15rem; flex-shrink: 0;"></i>
                            <span><strong>Verified Bar Credentials Locked:</strong> Name, Primary Mobile, Bar Council, Enrollment Number, and Enrollment Date are locked to protect authenticity. Need to update these?</span>
                        </div>
                        <div>
                            <button type="button" class="btn btn-outline-primary btn-sm" onclick="toggleChangeRequestBox()" style="white-space: nowrap; font-size: 0.78rem; font-weight: 700; padding: 0.35rem 0.75rem;">
                                <i class="fas fa-file-pen me-1"></i> Request Change from Admin
                            </button>
                        </div>
                    </div>

                    <!-- Change Request Submission Form Box (Collapsible) -->
                    <div id="changeRequestBox" style="display: <?= !empty($error) && isset($_POST['action']) && $_POST['action'] === 'submit_change_request' ? 'block' : 'none' ?>; background: #ffffff; border: 2px solid var(--brand-gold); border-radius: var(--radius-md); padding: 1.25rem; margin-bottom: 1.5rem; box-shadow: var(--shadow-md);">
                        <div style="display: flex; justify-content: space-between; align-items: flex-start; margin-bottom: 1rem; border-bottom: 1px solid #e2e8f0; padding-bottom: 0.75rem;">
                            <div>
                                <h4 style="margin: 0; font-size: 1.05rem; font-weight: 800; color: var(--primary); display: flex; align-items: center; gap: 0.5rem;">
                                    <i class="fas fa-clipboard-question" style="color: var(--brand-red);"></i> Request Verified Credential Modification
                                </h4>
                                <p style="margin: 0.25rem 0 0; font-size: 0.78rem; color: var(--text-muted);">
                                    Fill in only the specific fields you need modified. All requests are verified by portal administrators before being updated.
                                </p>
                            </div>
                            <button type="button" onclick="toggleChangeRequestBox()" style="background: none; border: none; font-size: 1.15rem; color: var(--text-muted); cursor: pointer;" aria-label="Close form">
                                <i class="fas fa-xmark"></i>
                            </button>
                        </div>

                        <form action="dashboard#profile-edit" method="POST" enctype="multipart/form-data">
                            <input type="hidden" name="action" value="submit_change_request">

                            <div class="form-grid-2" style="margin-bottom: 0.75rem;">
                                <!-- Requested Full Name -->
                                <div class="filter-group" style="margin-bottom: 0;">
                                    <label class="filter-label" style="font-weight: 700; font-size: 0.8rem;">New Full Name (if changing)</label>
                                    <input type="text" name="req_name" class="filter-input" placeholder="e.g. <?= sanitize($advocate['name']) ?>" style="min-height: 38px; font-size: 0.85rem;">
                                </div>

                                <!-- Requested Primary Mobile -->
                                <div class="filter-group" style="margin-bottom: 0;">
                                    <label class="filter-label" style="font-weight: 700; font-size: 0.8rem;">New Primary Mobile Number (if changing)</label>
                                    <input type="tel" name="req_mobile" class="filter-input" placeholder="10-digit mobile number" style="min-height: 38px; font-size: 0.85rem;">
                                </div>
                            </div>

                            <div class="form-grid-2" style="margin-bottom: 0.75rem;">
                                <!-- Requested Enrollment No -->
                                <div class="filter-group" style="margin-bottom: 0;">
                                    <label class="filter-label" style="font-weight: 700; font-size: 0.8rem;">New Bar Council Enrollment No (if changing)</label>
                                    <input type="text" name="req_e_no" class="filter-input" placeholder="e.g. <?= sanitize($advocate['e_no'] ?: 'BR/1234/2018') ?>" style="min-height: 38px; font-size: 0.85rem;">
                                </div>

                                <!-- Requested Bar Council -->
                                <div class="filter-group" style="margin-bottom: 0;">
                                    <label class="filter-label" style="font-weight: 700; font-size: 0.8rem;">New State Bar Council (if changing)</label>
                                    <select name="req_bc_id" class="filter-select" style="min-height: 38px; font-size: 0.85rem;">
                                        <option value="">Leave unchanged (Keep current)</option>
                                        <?php foreach ($barCouncils as $bc): ?>
                                            <option value="<?= sanitize($bc['id']) ?>"><?= sanitize($bc['name']) ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                            </div>

                            <div class="form-grid-2" style="margin-bottom: 0.75rem;">
                                <!-- Requested Enrollment Date & Year -->
                                <div class="filter-group" style="margin-bottom: 0;">
                                    <label class="filter-label" style="font-weight: 700; font-size: 0.8rem;">New Date of Enrollment &amp; Year (if changing)</label>
                                    <div style="display: grid; grid-template-columns: 1.2fr 1fr; gap: 0.5rem;">
                                        <input type="text" name="req_e_date" class="filter-input" placeholder="DD/MM/YYYY" style="min-height: 38px; font-size: 0.85rem;">
                                        <input type="number" name="req_e_year" class="filter-input" placeholder="YYYY" min="1950" max="<?= date('Y') ?>" style="min-height: 38px; font-size: 0.85rem;">
                                    </div>
                                </div>

                                <!-- Supporting Document -->
                                <div class="filter-group" style="margin-bottom: 0;">
                                    <label class="filter-label" style="font-weight: 700; font-size: 0.8rem;">Supporting Document (Bar Council Certificate / ID Proof)</label>
                                    <input type="file" name="change_doc" accept=".jpg,.jpeg,.png,.pdf" class="filter-input" style="min-height: 38px; padding: 0.35rem 0.5rem; font-size: 0.8rem;">
                                    <small style="font-size: 0.7rem; color: var(--text-muted);">Max 500 KB (PDF, JPG, PNG)</small>
                                </div>
                            </div>

                            <!-- Reason for Change -->
                            <div class="filter-group" style="margin-bottom: 1rem;">
                                <label class="filter-label" style="font-weight: 700; font-size: 0.8rem;">Reason / Justification for Change Request *</label>
                                <textarea name="reason" class="filter-input" rows="2" required placeholder="Explain why these credentials need to be updated (e.g. Typographical error correction, updated enrollment certificate from Bar Council, transfer of state bar, etc.)" style="font-size: 0.85rem; padding: 0.5rem 0.75rem;"></textarea>
                            </div>

                            <div style="display: flex; justify-content: flex-end; gap: 0.75rem;">
                                <button type="button" onclick="toggleChangeRequestBox()" class="btn btn-outline btn-sm">Cancel</button>
                                <button type="submit" class="btn btn-primary btn-sm" style="font-weight: 700; min-height: 38px;">
                                    <i class="fas fa-paper-plane me-1"></i> Submit Request to Admin
                                </button>
                            </div>
                        </form>
                    </div>

                    <!-- Change Request History / Status (if any exist) -->
                    <?php if (!empty($advChangeRequests)): ?>
                        <div style="background: #f8fafc; border: 1px solid #e2e8f0; border-radius: var(--radius-md); padding: 1rem; margin-bottom: 1.25rem;">
                            <h5 style="margin: 0 0 0.75rem; font-size: 0.85rem; font-weight: 800; color: var(--primary); display: flex; align-items: center; gap: 0.4rem;">
                                <i class="fas fa-history" style="color: var(--brand-red);"></i> Your Submitted Change Requests
                            </h5>
                            <div class="table-responsive" style="margin: 0;">
                                <table style="width: 100%; border-collapse: collapse; font-size: 0.78rem;">
                                    <thead>
                                        <tr style="border-bottom: 1px solid #cbd5e1; text-align: left; color: #64748b;">
                                            <th style="padding: 0.4rem 0.5rem;">Req ID</th>
                                            <th style="padding: 0.4rem 0.5rem;">Requested Modifications</th>
                                            <th style="padding: 0.4rem 0.5rem;">Date</th>
                                            <th style="padding: 0.4rem 0.5rem;">Status</th>
                                            <th style="padding: 0.4rem 0.5rem;">Admin Remarks</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($advChangeRequests as $cr): 
                                            $crStatus = strtoupper($cr['status'] ?? 'PENDING');
                                            $modList = [];
                                            if (!empty($cr['requested_name'])) $modList[] = 'Name: ' . $cr['requested_name'];
                                            if (!empty($cr['requested_mobile'])) $modList[] = 'Mobile: ' . $cr['requested_mobile'];
                                            if (!empty($cr['requested_e_no'])) $modList[] = 'Enr No: ' . $cr['requested_e_no'];
                                            if (!empty($cr['requested_e_year'])) $modList[] = 'Year: ' . $cr['requested_e_year'];
                                            if (!empty($cr['requested_e_date'])) $modList[] = 'Enr Date: ' . $cr['requested_e_date'];
                                        ?>
                                            <tr style="border-bottom: 1px solid #e2e8f0;">
                                                <td style="padding: 0.5rem; font-weight: 700; color: var(--primary);">#<?= $cr['id'] ?></td>
                                                <td style="padding: 0.5rem;"><?= !empty($modList) ? sanitize(implode(', ', $modList)) : 'Credential Review' ?></td>
                                                <td style="padding: 0.5rem; color: #64748b;"><?= date('d M Y', strtotime($cr['created_at'])) ?></td>
                                                <td style="padding: 0.5rem;">
                                                    <?php if ($crStatus === 'PENDING'): ?>
                                                        <span style="background: #fef3c7; color: #b45309; font-weight: 700; padding: 0.15rem 0.45rem; border-radius: 9999px; font-size: 0.72rem; display: inline-flex; align-items: center; gap: 0.25rem;">
                                                            <i class="fas fa-clock"></i> Pending Review
                                                        </span>
                                                    <?php elseif ($crStatus === 'APPROVED'): ?>
                                                        <span style="background: #dcfce7; color: #15803d; font-weight: 700; padding: 0.15rem 0.45rem; border-radius: 9999px; font-size: 0.72rem; display: inline-flex; align-items: center; gap: 0.25rem;">
                                                            <i class="fas fa-check-circle"></i> Approved &amp; Applied
                                                        </span>
                                                    <?php else: ?>
                                                        <span style="background: #fee2e2; color: #b91c1c; font-weight: 700; padding: 0.15rem 0.45rem; border-radius: 9999px; font-size: 0.72rem; display: inline-flex; align-items: center; gap: 0.25rem;">
                                                            <i class="fas fa-circle-xmark"></i> Rejected
                                                        </span>
                                                    <?php endif; ?>
                                                </td>
                                                <td style="padding: 0.5rem; color: #475569; font-style: italic;">
                                                    <?= sanitize($cr['admin_remarks'] ?: ($crStatus === 'PENDING' ? 'Under Admin verification' : '-')) ?>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    <?php endif; ?>

                    <script>
                        function toggleChangeRequestBox() {
                            var box = document.getElementById('changeRequestBox');
                            if (box) {
                                if (box.style.display === 'none' || box.style.display === '') {
                                    box.style.display = 'block';
                                    box.scrollIntoView({ behavior: 'smooth', block: 'start' });
                                } else {
                                    box.style.display = 'none';
                                }
                            }
                        }
                    </script>
                <?php endif; ?>
                
                <form action="dashboard#profile-edit" method="POST" enctype="multipart/form-data">
                    <input type="hidden" name="action" value="update_profile">

                    <!-- =========================================================
                         SECTION 1: PERSONAL INFORMATION
                         ========================================================= -->
                    <div class="section-card-box" style="border-left: 4px solid var(--brand-red);">
                        <h4 style="font-size: 1rem; font-weight: 800; color: var(--primary); margin: 0 0 1.15rem; display: flex; align-items: center; gap: 0.5rem; text-transform: uppercase; letter-spacing: 0.5px;">
                            <i class="fas fa-id-badge" style="color: var(--brand-red);"></i> Personal Information
                        </h4>

                        <div class="form-grid-2">
                            <!-- Full Name -->
                            <div class="filter-group" style="margin-bottom: 0;">
                                <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 0.25rem;">
                                    <label class="filter-label" style="font-weight: 700; margin-bottom: 0;">Full Name *</label>
                                    <?php if ($isLocked): ?>
                                        <span class="locked-badge" title="Verified Name cannot be modified"><i class="fas fa-lock"></i> Locked</span>
                                    <?php endif; ?>
                                </div>
                                <input type="text" name="name" class="filter-input <?= $isLocked ? 'input-locked' : '' ?>" value="<?= sanitize($advocate['name'] ?? '') ?>" required <?= $isLocked ? 'readonly' : '' ?> placeholder="Full Name as per Bar Council" style="min-height: 42px;">
                            </div>

                            <!-- Father's Name -->
                            <div class="filter-group" style="margin-bottom: 0;">
                                <label class="filter-label" style="font-weight: 700;">Father’s Name</label>
                                <input type="text" name="r_name" class="filter-input" value="<?= sanitize($advocate['r_name'] ?? '') ?>" placeholder="Father's / Relative's Name" style="min-height: 42px;">
                            </div>
                        </div>

                        <div class="form-grid-2">
                            <!-- Gender -->
                            <div class="filter-group" style="margin-bottom: 0;">
                                <label class="filter-label" style="font-weight: 700; margin-bottom: 0.4rem;">Gender</label>
                                <div class="radio-group-row">
                                    <label class="radio-card-pill">
                                        <input type="radio" name="gender" value="Male" <?= (strtolower($advocate['gender'] ?? 'male') === 'male') ? 'checked' : '' ?>>
                                        <i class="fas fa-person"></i> Male
                                    </label>
                                    <label class="radio-card-pill">
                                        <input type="radio" name="gender" value="Female" <?= (strtolower($advocate['gender'] ?? '') === 'female') ? 'checked' : '' ?>>
                                        <i class="fas fa-person-dress"></i> Female
                                    </label>
                                    <label class="radio-card-pill">
                                        <input type="radio" name="gender" value="Other" <?= (strtolower($advocate['gender'] ?? '') === 'other') ? 'checked' : '' ?>>
                                        <i class="fas fa-genderless"></i> Other
                                    </label>
                                </div>
                            </div>

                            <!-- Date of Birth -->
                            <div class="filter-group" style="margin-bottom: 0;">
                                <label class="filter-label" style="font-weight: 700;">Date of Birth (DD/MM/YYYY)</label>
                                <input type="text" name="dob" class="filter-input" value="<?= sanitize($advocate['dob'] ?? '') ?>" placeholder="DD/MM/YYYY (e.g. 15/08/1985)" style="min-height: 42px;">
                            </div>
                        </div>

                        <div class="form-grid-2">
                            <!-- Email ID -->
                            <div class="filter-group" style="margin-bottom: 0;">
                                <label class="filter-label" style="font-weight: 700;">Email ID</label>
                                <input type="email" name="email" class="filter-input" value="<?= sanitize($advocate['email'] ?? '') ?>" placeholder="advocate@example.com" style="min-height: 42px;">
                            </div>

                            <!-- WhatsApp Contact Number -->
                            <div class="filter-group" style="margin-bottom: 0;">
                                <label class="filter-label" style="font-weight: 700; display: flex; justify-content: space-between; align-items: center;">
                                    <span><i class="fab fa-whatsapp" style="color: #16a34a;"></i> WhatsApp Number</span>
                                    <span style="font-size: 0.72rem; color: var(--text-muted); font-weight: normal;">Direct client chat</span>
                                </label>
                                <div class="phone-input-group">
                                    <span class="phone-input-prefix" style="color: #16a34a;"><i class="fab fa-whatsapp"></i> +91</span>
                                    <input type="tel" name="whatsapp" class="filter-input phone-input-field" style="font-size: 0.85rem; min-height: 42px;" value="<?= sanitize($advocate['whatsapp'] ?? '') ?>" placeholder="10-digit WhatsApp number" pattern="[0-9]{10}">
                                </div>
                            </div>
                        </div>

                        <!-- Mobile Numbers -->
                        <div class="filter-group" style="margin-top: 0.85rem; margin-bottom: 0;">
                            <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 0.25rem;">
                                <label class="filter-label" style="font-weight: 700; margin-bottom: 0;">Calling Numbers (Primary &amp; Alternate)</label>
                                <?php if ($isLocked): ?>
                                    <span class="locked-badge" title="Registered Mobile cannot be modified"><i class="fas fa-lock"></i> Primary Locked</span>
                                <?php endif; ?>
                            </div>
                            <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 0.5rem;" class="mobile-stack-gap">
                                <div class="phone-input-group">
                                    <span class="phone-input-prefix <?= $isLocked ? 'prefix-locked' : '' ?>">+91</span>
                                    <input type="tel" name="mobile" class="filter-input phone-input-field <?= $isLocked ? 'input-locked' : '' ?>" style="font-size: 0.85rem; min-height: 42px;" value="<?= sanitize($advocate['mobile'] ?? '') ?>" <?= $isLocked ? 'readonly' : '' ?> placeholder="Primary Mobile">
                                </div>
                                <div class="phone-input-group">
                                    <span class="phone-input-prefix">+91</span>
                                    <input type="tel" name="alt_mobile" class="filter-input phone-input-field" style="font-size: 0.85rem; min-height: 42px;" value="<?= sanitize($advocate['alt_mobile'] ?? '') ?>" placeholder="Secondary Mobile">
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- =========================================================
                         SECTION 2: PROFESSIONAL DETAILS
                         ========================================================= -->
                    <div class="section-card-box" style="border-left: 4px solid var(--brand-gold);">
                        <h4 style="font-size: 1rem; font-weight: 800; color: var(--primary); margin: 0 0 1.15rem; display: flex; align-items: center; gap: 0.5rem; text-transform: uppercase; letter-spacing: 0.5px;">
                            <i class="fas fa-scale-balanced" style="color: var(--brand-gold-dark);"></i> Professional Details
                        </h4>

                        <div class="form-grid-2">
                            <!-- Bar Council Enrollment Number -->
                            <div class="filter-group" style="margin-bottom: 0;">
                                <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 0.25rem;">
                                    <label class="filter-label" style="font-weight: 700; margin-bottom: 0;">Bar Council Enrollment Number</label>
                                    <?php if ($isLocked): ?>
                                        <span class="locked-badge" title="Verified Enrollment Number cannot be modified"><i class="fas fa-lock"></i> Locked</span>
                                    <?php endif; ?>
                                </div>
                                <input type="text" name="e_no" class="filter-input <?= $isLocked ? 'input-locked' : '' ?>" value="<?= sanitize($advocate['e_no'] ?? '') ?>" <?= $isLocked ? 'readonly' : '' ?> placeholder="e.g. BR/1234/2018 or D/567/2015" style="min-height: 42px;">
                            </div>

                            <!-- State Bar Council Name -->
                            <div class="filter-group" style="margin-bottom: 0;">
                                <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 0.25rem;">
                                    <label class="filter-label" style="font-weight: 700; margin-bottom: 0;">State Bar Council Name</label>
                                    <?php if ($isLocked): ?>
                                        <span class="locked-badge" title="Verified Bar Council cannot be modified"><i class="fas fa-lock"></i> Locked</span>
                                    <?php endif; ?>
                                </div>
                                <?php if ($isLocked): ?>
                                    <?php 
                                    $currentBcName = 'State Bar Council';
                                    foreach ($barCouncils as $bc) {
                                        if ((string)($advocate['bc_id'] ?? '') === (string)$bc['id'] || (!empty($advocate['state_code']) && $advocate['state_code'] === $bc['state_code'] && empty($advocate['bc_id']))) {
                                            $currentBcName = $bc['name'];
                                            break;
                                        }
                                    }
                                    ?>
                                    <input type="text" class="filter-input input-locked" value="<?= sanitize($currentBcName) ?>" readonly style="min-height: 42px;">
                                    <input type="hidden" name="bc_id" value="<?= sanitize($advocate['bc_id'] ?? '') ?>">
                                <?php else: ?>
                                    <select name="bc_id" class="filter-select" style="min-height: 42px;">
                                        <option value="">Select State Bar Council</option>
                                        <?php foreach ($barCouncils as $bc): ?>
                                            <option value="<?= sanitize($bc['id']) ?>" <?= ((string)$advocate['bc_id'] === (string)$bc['id'] || (!empty($advocate['state_code']) && $advocate['state_code'] === $bc['state_code'] && empty($advocate['bc_id']))) ? 'selected' : '' ?>>
                                                <?= sanitize($bc['name']) ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                <?php endif; ?>
                            </div>
                        </div>

                        <div class="form-grid-2">
                            <!-- Date of Enrollment & Year -->
                            <div class="filter-group" style="margin-bottom: 0;">
                                <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 0.25rem;">
                                    <label class="filter-label" style="font-weight: 700; margin-bottom: 0;">Date of Enrollment &amp; Year</label>
                                    <?php if ($isLocked): ?>
                                        <span class="locked-badge" title="Verified Date & Year cannot be modified"><i class="fas fa-lock"></i> Locked</span>
                                    <?php endif; ?>
                                </div>
                                <div style="display: grid; grid-template-columns: 1.2fr 1fr; gap: 0.5rem;">
                                    <input type="text" name="e_date" class="filter-input <?= $isLocked ? 'input-locked' : '' ?>" value="<?= sanitize($advocate['e_date'] ?? '') ?>" <?= $isLocked ? 'readonly' : '' ?> placeholder="DD/MM/YYYY" style="min-height: 42px;">
                                    <input type="number" name="e_year" class="filter-input <?= $isLocked ? 'input-locked' : '' ?>" value="<?= sanitize($advocate['e_year'] ?? '') ?>" <?= $isLocked ? 'readonly' : '' ?> placeholder="YYYY" min="1950" max="<?= date('Y') ?>" style="min-height: 42px;">
                                </div>
                            </div>

                            <!-- Name of Associations -->
                            <div class="filter-group" style="margin-bottom: 0;">
                                <label class="filter-label" style="font-weight: 700;">Name of Associations</label>
                                <select name="ba_code" class="filter-select" style="min-height: 42px;">
                                    <option value="">Select Bar Association</option>
                                    <?php foreach ($barAssociations as $ba): ?>
                                        <option value="<?= sanitize($ba['code']) ?>" <?= ($advocate['ba_code'] ?? '') === $ba['code'] ? 'selected' : '' ?>>
                                            <?= sanitize($ba['name']) ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                        </div>

                        <div class="form-grid-2" style="margin-top: 0.85rem;">
                            <!-- Primary Court Jurisdiction -->
                            <div class="filter-group" style="margin-bottom: 0;">
                                <label class="filter-label" style="font-weight: 700;">Primary Court Jurisdiction</label>
                                <select name="court" class="filter-select" style="min-height: 42px;">
                                    <?php foreach ($courtsList as $cCode => $cName): ?>
                                        <option value="<?= sanitize($cCode) ?>" <?= (strtoupper($advocate['court'] ?? '') === strtoupper($cCode)) ? 'selected' : '' ?>>
                                            <?= sanitize($cName) ?> (<?= sanitize($cCode) ?>)
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>

                            <!-- High Court Affiliation -->
                            <div class="filter-group" style="margin-bottom: 0;">
                                <label class="filter-label" style="font-weight: 700;">High Court Affiliation (if applicable)</label>
                                <select name="hc_id" class="filter-select" style="min-height: 42px;">
                                    <option value="">None / District Practitioner</option>
                                    <?php foreach ($highCourtsList as $hc): ?>
                                        <option value="<?= (int)$hc['id'] ?>" <?= ((string)($advocate['hc_id'] ?? '') === (string)$hc['id']) ? 'selected' : '' ?>>
                                            <?= sanitize($hc['name']) ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                        </div>

                        <!-- Advocate-on-Record (AOR) Details -->
                        <div class="filter-group" style="margin-top: 0.85rem; margin-bottom: 1rem;">
                            <label class="filter-label" style="font-weight: 700; display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap;">
                                <span>Advocate-on-Record (AOR) Roll / Reg. Number</span>
                                <span style="font-size: 0.72rem; color: var(--text-muted); font-weight: normal;">Supreme Court / High Court AOR</span>
                            </label>
                            <input type="text" name="aor" class="filter-input" value="<?= sanitize($advocate['aor'] ?? '') ?>" placeholder="e.g. SC AOR Reg. No. 1234 or 'Designated AOR'" style="min-height: 42px;">
                        </div>

                        <!-- Practicing Courts -->
                        <div class="filter-group" style="margin-bottom: 1rem;">
                            <label class="filter-label" style="font-weight: 700; margin-bottom: 0.4rem;">Practicing Courts</label>
                            <div class="court-checkbox-grid">
                                <label class="court-check-card">
                                    <input type="checkbox" name="practicing_courts[]" value="District Court" <?= $isDistrictCourt ? 'checked' : '' ?>>
                                    <span>District Court</span>
                                </label>
                                <label class="court-check-card">
                                    <input type="checkbox" name="practicing_courts[]" value="High Court" <?= $isHighCourt ? 'checked' : '' ?>>
                                    <span>High Court</span>
                                </label>
                                <label class="court-check-card">
                                    <input type="checkbox" name="practicing_courts[]" value="Supreme Court" <?= $isSupremeCourt ? 'checked' : '' ?>>
                                    <span>Supreme Court</span>
                                </label>
                                <label class="court-check-card">
                                    <input type="checkbox" name="practicing_courts[]" value="Tribunals" <?= $isTribunals ? 'checked' : '' ?>>
                                    <span>Tribunals</span>
                                </label>
                            </div>
                            <div style="margin-top: 0.5rem; display: flex; align-items: center; gap: 0.5rem; flex-wrap: wrap;">
                                <span style="font-size: 0.8125rem; font-weight: 700; color: var(--text-muted); white-space: nowrap;">Other Courts:</span>
                                <input type="text" name="other_court" class="filter-input" style="padding: 0.4rem 0.75rem; font-size: 0.85rem; flex: 1; min-width: 180px; min-height: 38px;" value="<?= sanitize($otherCourtVal) ?>" placeholder="e.g. NGT, CAT, DRT, Family Court, Consumer Forum">
                            </div>
                        </div>

                        <!-- Specialization (Optional - Powered by advocate_config) -->
                        <div class="filter-group" style="margin-bottom: 1.25rem;">
                            <label class="filter-label" style="font-weight: 700; display: flex; justify-content: space-between; align-items: center;">
                                <span>Specialization (Practice Areas)</span>
                                <span style="font-size: 0.72rem; color: var(--text-muted); font-weight: normal;">Click tags below or type to auto-complete</span>
                            </label>
                            <input type="text" name="practice_area" id="practiceAreaInput" list="practiceAreasDatalist" class="filter-input" value="<?= sanitize($advocate['practice_area'] ?? '') ?>" placeholder="e.g. Civil Law, Property Disputes, Criminal Defense, Family Law" style="min-height: 42px;">
                            <datalist id="practiceAreasDatalist">
                                <?php foreach ($practiceAreasList as $pa): ?>
                                    <option value="<?= sanitize($pa) ?>"></option>
                                <?php endforeach; ?>
                            </datalist>

                            <!-- Quick Select Chips from advocate_config -->
                            <div style="margin-top: 0.5rem; display: flex; flex-wrap: wrap; gap: 0.35rem; max-height: 84px; overflow-y: auto; padding: 0.25rem 0;">
                                <?php 
                                $popularAreas = array_slice($practiceAreasList, 0, 18);
                                foreach ($popularAreas as $pa): 
                                ?>
                                    <button type="button" class="btn btn-outline btn-sm" onclick="addPracticeArea('<?= addslashes(sanitize($pa)) ?>')" style="padding: 0.15rem 0.5rem; font-size: 0.72rem; border-radius: 9999px; background: #f8fafc; border-color: #cbd5e1; color: #475569;">
                                        + <?= sanitize($pa) ?>
                                    </button>
                                <?php endforeach; ?>
                            </div>
                        </div>

                        <script>
                            function addPracticeArea(areaName) {
                                var input = document.getElementById('practiceAreaInput');
                                if (!input) return;
                                var current = input.value.trim();
                                if (!current) {
                                    input.value = areaName;
                                } else {
                                    var parts = current.split(',').map(function(s) { return s.trim(); });
                                    if (parts.indexOf(areaName) === -1) {
                                        input.value = current + ', ' + areaName;
                                    }
                                }
                            }
                        </script>

                        <!-- Languages Known (Spoken & Practicing) -->
                        <div class="filter-group" style="margin-bottom: 1.25rem;">
                            <div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 0.5rem; margin-bottom: 0.4rem;">
                                <label class="filter-label" style="font-weight: 700; margin-bottom: 0; display: flex; align-items: center; gap: 0.45rem;">
                                    <i class="fas fa-language" style="color: var(--brand-red); font-size: 1.1rem;"></i>
                                    <span>Languages Known (भाषाएँ) *</span>
                                </label>
                                <div style="display: flex; align-items: center; gap: 0.4rem;">
                                    <button type="button" class="btn btn-outline btn-sm" onclick="setLanguagePreset(['Hindi', 'English'])" style="padding: 0.15rem 0.5rem; font-size: 0.72rem; border-radius: 9999px; background: #f8fafc; border-color: #cbd5e1; color: #334155;">
                                        Hindi + English
                                    </button>
                                    <button type="button" class="btn btn-outline btn-sm" onclick="clearLanguages()" style="padding: 0.15rem 0.5rem; font-size: 0.72rem; border-radius: 9999px; color: #dc2626; border-color: #fecaca; background: #fff5f5;">
                                        Clear
                                    </button>
                                </div>
                            </div>
                            <p style="font-size: 0.78rem; color: var(--text-muted); margin: 0 0 0.5rem;">
                                Select all languages you communicate, draft, or consult in. Click chips below to toggle or add custom languages.
                            </p>

                            <!-- Interactive Chips -->
                            <?php 
                            $savedLanguages = array_filter(array_map('trim', explode(',', $advocate['languages'] ?? 'Hindi, English')));
                            if (empty($savedLanguages)) {
                                $savedLanguages = ['Hindi', 'English'];
                            }
                            ?>
                            <div id="languageChipsContainer" style="display: flex; flex-wrap: wrap; gap: 0.4rem; margin-bottom: 0.65rem;">
                                <?php foreach ($languagesList as $lang): 
                                    $isSelected = in_array(strtolower($lang), array_map('strtolower', $savedLanguages));
                                ?>
                                    <button type="button" 
                                            class="lang-chip-btn <?= $isSelected ? 'lang-chip-active' : '' ?>" 
                                            data-lang="<?= sanitize($lang) ?>"
                                            onclick="toggleLanguage('<?= addslashes(sanitize($lang)) ?>')"
                                            style="display: inline-flex; align-items: center; gap: 0.35rem; padding: 0.25rem 0.65rem; font-size: 0.78rem; font-weight: 600; border-radius: 9999px; cursor: pointer; transition: all 0.15s ease; border: 1.5px solid <?= $isSelected ? 'var(--primary)' : '#cbd5e1' ?>; background: <?= $isSelected ? 'var(--primary)' : '#ffffff' ?>; color: <?= $isSelected ? '#ffffff' : '#334155' ?>;">
                                        <i class="fas <?= $isSelected ? 'fa-check' : 'fa-plus' ?>" style="font-size: 0.68rem;"></i>
                                        <span><?= sanitize($lang) ?></span>
                                    </button>
                                <?php endforeach; ?>
                            </div>

                            <!-- Text Input for Custom / Added Languages -->
                            <div style="position: relative;">
                                <input type="text" name="languages" id="languagesInput" list="languagesDatalist" class="filter-input" value="<?= sanitize(implode(', ', $savedLanguages)) ?>" placeholder="e.g. Hindi, English, Bengali, Punjabi" style="min-height: 42px;">
                                <datalist id="languagesDatalist">
                                    <?php foreach ($languagesList as $lang): ?>
                                        <option value="<?= sanitize($lang) ?>"></option>
                                    <?php endforeach; ?>
                                </datalist>
                            </div>
                            <small style="font-size: 0.72rem; color: var(--text-muted); display: block; margin-top: 0.25rem;">
                                Click above chips to toggle, or type any regional languages separated by commas.
                            </small>
                        </div>

                        <script>
                            function updateLanguageChips() {
                                var input = document.getElementById('languagesInput');
                                if (!input) return;
                                var current = input.value.split(',').map(function(s) { return s.trim().toLowerCase(); }).filter(Boolean);
                                var buttons = document.querySelectorAll('#languageChipsContainer .lang-chip-btn');
                                buttons.forEach(function(btn) {
                                    var lang = (btn.getAttribute('data-lang') || '').toLowerCase();
                                    var icon = btn.querySelector('i');
                                    if (current.indexOf(lang) !== -1) {
                                        btn.style.borderColor = 'var(--primary)';
                                        btn.style.background = 'var(--primary)';
                                        btn.style.color = '#ffffff';
                                        if (icon) {
                                            icon.className = 'fas fa-check';
                                        }
                                    } else {
                                        btn.style.borderColor = '#cbd5e1';
                                        btn.style.background = '#ffffff';
                                        btn.style.color = '#334155';
                                        if (icon) {
                                            icon.className = 'fas fa-plus';
                                        }
                                    }
                                });
                            }

                            function toggleLanguage(langName) {
                                var input = document.getElementById('languagesInput');
                                if (!input) return;
                                var parts = input.value.split(',').map(function(s) { return s.trim(); }).filter(Boolean);
                                var lowerParts = parts.map(function(s) { return s.toLowerCase(); });
                                var idx = lowerParts.indexOf(langName.toLowerCase());
                                if (idx !== -1) {
                                    parts.splice(idx, 1);
                                } else {
                                    parts.push(langName);
                                }
                                input.value = parts.join(', ');
                                updateLanguageChips();
                            }

                            function setLanguagePreset(presetArray) {
                                var input = document.getElementById('languagesInput');
                                if (!input) return;
                                input.value = presetArray.join(', ');
                                updateLanguageChips();
                            }

                            function clearLanguages() {
                                var input = document.getElementById('languagesInput');
                                if (!input) return;
                                input.value = '';
                                updateLanguageChips();
                            }

                            var langInp = document.getElementById('languagesInput');
                            if (langInp) {
                                langInp.addEventListener('input', updateLanguageChips);
                            }
                        </script>

                        <!-- Sitting Place Address -->
                        <div class="filter-group" style="margin-bottom: 0;">
                            <label class="filter-label" style="font-weight: 700;">Sitting Place Address</label>
                            <input type="text" name="sitting_address" class="filter-input" value="<?= sanitize($advocate['sitting_address'] ?? '') ?>" placeholder="e.g. Chamber No. 42, Civil Court Complex / Lawyers Chamber Block" style="min-height: 42px;">
                        </div>
                    </div>

                    <!-- =========================================================
                         SECTION: ACADEMIC QUALIFICATIONS & LEGAL EDUCATION
                         ========================================================= -->
                    <div class="section-card-box" style="border-left: 4px solid #0284c7;">
                        <h4 style="font-size: 1rem; font-weight: 800; color: var(--primary); margin: 0 0 1.15rem; display: flex; align-items: center; gap: 0.5rem; text-transform: uppercase; letter-spacing: 0.5px;">
                            <i class="fas fa-graduation-cap" style="color: #0284c7;"></i> Academic Qualifications &amp; Legal Education
                        </h4>

                        <div class="form-grid-2">
                            <!-- Legal Degree / Education Level -->
                            <div class="filter-group" style="margin-bottom: 0;">
                                <label class="filter-label" style="font-weight: 700; display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap;">
                                    <span>Law Degree / Course</span>
                                    <span style="font-size: 0.72rem; color: var(--text-muted); font-weight: normal;">Click chip or type</span>
                                </label>
                                <input type="text" name="education" id="educationInput" list="educationDatalist" class="filter-input" value="<?= sanitize(getEducationDegree($advocate['education'] ?? '')) ?>" placeholder="e.g. Graduate (LL.B.) or Post Graduate (LL.M.)" style="min-height: 42px;">
                                <datalist id="educationDatalist">
                                    <?php foreach ($educationOptions as $eVal => $eLbl): ?>
                                        <option value="<?= sanitize($eVal) ?>"><?= sanitize($eLbl) ?></option>
                                    <?php endforeach; ?>
                                </datalist>
                                <!-- Quick Select Chips for Law Courses -->
                                <div style="margin-top: 0.45rem; display: flex; flex-wrap: wrap; gap: 0.35rem;">
                                    <?php 
                                    $lawCourseChips = [
                                        'Graduate (LL.B.)', 
                                        'Integrated (B.A. LL.B.)', 
                                        'Integrated (B.B.A. LL.B.)', 
                                        'Integrated (B.Com. LL.B.)', 
                                        'Post Graduate (LL.M.)', 
                                        'Doctorate (Ph.D. in Law)',
                                        'Post Graduate Diploma in Law'
                                    ];
                                    $currentEdu = getEducationDegree($advocate['education'] ?? '');
                                    foreach ($lawCourseChips as $eduChip): 
                                        $isChipActive = (strcasecmp($currentEdu, $eduChip) === 0 || stripos($currentEdu, $eduChip) !== false);
                                    ?>
                                        <button type="button" class="btn btn-sm edu-course-chip" onclick="selectLawCourse('<?= addslashes($eduChip) ?>', this)" style="padding: 0.2rem 0.6rem; font-size: 0.75rem; border-radius: 9999px; background: <?= $isChipActive ? 'var(--primary)' : '#f8fafc' ?>; border: 1px solid <?= $isChipActive ? 'var(--primary)' : '#cbd5e1' ?>; color: <?= $isChipActive ? '#ffffff' : '#334155' ?>; font-weight: 600; cursor: pointer; transition: all 0.2s;">
                                            <i class="fas <?= $isChipActive ? 'fa-check' : 'fa-plus' ?>" style="font-size: 0.65rem; margin-right: 0.25rem;"></i><?= $eduChip ?>
                                        </button>
                                    <?php endforeach; ?>
                                </div>
                            </div>

                            <script>
                                function selectLawCourse(courseName, btn) {
                                    var input = document.getElementById('educationInput');
                                    if (input) input.value = courseName;
                                    document.querySelectorAll('.edu-course-chip').forEach(function(b) {
                                        b.style.background = '#f8fafc';
                                        b.style.borderColor = '#cbd5e1';
                                        b.style.color = '#334155';
                                        var icon = b.querySelector('i');
                                        if (icon) icon.className = 'fas fa-plus';
                                    });
                                    if (btn) {
                                        btn.style.background = 'var(--primary)';
                                        btn.style.borderColor = 'var(--primary)';
                                        btn.style.color = '#ffffff';
                                        var icon = btn.querySelector('i');
                                        if (icon) icon.className = 'fas fa-check';
                                    }
                                }
                            </script>

                            <!-- Law University / Institute -->
                            <div class="filter-group" style="margin-bottom: 0;">
                                <label class="filter-label" style="font-weight: 700; display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap;">
                                    <span>Law University / Institute</span>
                                    <span style="font-size: 0.72rem; color: #059669; font-weight: 600;">(<?= count($universitiesList) ?> Law Universities across India)</span>
                                </label>
                                <?php 
                                $matchedUniv = false;
                                foreach ($universitiesList as $univ) {
                                    if (!empty($advocate['univ_code']) && ($advocate['univ_code'] === $univ['code'] || $advocate['univ_code'] === $univ['name'] || stripos($advocate['univ_code'], $univ['code']) !== false)) {
                                        $matchedUniv = true;
                                        break;
                                    }
                                }
                                ?>
                                <select name="univ_code" id="univ_code_select" class="filter-select" style="min-height: 42px;" onchange="handleLawUnivChange(this.value)">
                                    <option value="">-- Select Law University / Institute --</option>
                                    <?php foreach ($universitiesList as $univ): 
                                        $isSel = (!empty($advocate['univ_code']) && ($advocate['univ_code'] === $univ['code'] || $advocate['univ_code'] === $univ['name'] || stripos($advocate['univ_code'], $univ['code']) !== false));
                                        $st = !empty($univ['state_name']) ? $univ['state_name'] : ($univ['state_code'] ?? '');
                                    ?>
                                        <option value="<?= sanitize($univ['code']) ?>" <?= $isSel ? 'selected' : '' ?> data-colleges="<?= (int)($univ['law_col_count'] ?? 0) ?>">
                                            <?= sanitize($univ['name']) ?><?= $st ? ' [' . sanitize($st) . ']' : '' ?><?= !empty($univ['law_col_count']) ? ' (' . $univ['law_col_count'] . ' Law Colleges)' : '' ?>
                                        </option>
                                    <?php endforeach; ?>
                                    <option value="__OTHER__" <?= (!empty($advocate['univ_code']) && !$matchedUniv) ? 'selected' : '' ?>>-- Other / University Not Listed --</option>
                                </select>
                                <div id="custom_univ_box" style="margin-top: 0.45rem; <?= (!empty($advocate['univ_code']) && !$matchedUniv) ? '' : 'display: none;' ?>">
                                    <input type="text" name="univ_code_custom" id="univ_code_custom" class="filter-input" value="<?= (!empty($advocate['univ_code']) && !$matchedUniv) ? sanitize($advocate['univ_code']) : '' ?>" placeholder="Type your University name here..." style="min-height: 38px;">
                                </div>
                            </div>
                        </div>

                        <!-- Law College / Campus -->
                        <div class="filter-group" style="margin-top: 0.85rem; margin-bottom: 0;">
                            <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 0.25rem; flex-wrap: wrap;">
                                <label class="filter-label" style="font-weight: 700; margin-bottom: 0;">Law College / Campus Name</label>
                                <span id="law_colleges_hint" style="font-size: 0.75rem; color: #059669; font-weight: 600;">
                                    <?= !empty($initialLawColleges) ? count($initialLawColleges) . ' Law Colleges available' : '' ?>
                                </span>
                            </div>
                            <input type="text" name="college_code" id="college_code_input" list="lawCollegesDatalist" class="filter-input" value="<?= sanitize($advocate['college_code'] ?? '') ?>" placeholder="Type college name or choose from affiliated law colleges..." style="min-height: 42px;">
                            <datalist id="lawCollegesDatalist">
                                <?php if (!empty($initialLawColleges)): ?>
                                    <?php foreach ($initialLawColleges as $lc): ?>
                                        <option value="<?= sanitize($lc['name']) ?>"><?= sanitize($lc['district'] ? $lc['district'] . ', ' . $lc['state'] : $lc['state']) ?></option>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </datalist>
                        </div>
                    </div>

                    <script>
                        function handleLawUnivChange(val) {
                            var customBox = document.getElementById('custom_univ_box');
                            var customInput = document.getElementById('univ_code_custom');
                            var datalist = document.getElementById('lawCollegesDatalist');
                            var hint = document.getElementById('law_colleges_hint');

                            if (val === '__OTHER__') {
                                if (customBox) customBox.style.display = 'block';
                                if (customInput) customInput.focus();
                                if (hint) hint.innerText = '';
                                if (datalist) datalist.innerHTML = '';
                                return;
                            } else {
                                if (customBox) customBox.style.display = 'none';
                            }

                            if (!val) {
                                if (hint) hint.innerText = '';
                                if (datalist) datalist.innerHTML = '';
                                return;
                            }

                            if (hint) hint.innerText = 'Loading law colleges...';

                            // Call new clean /api/ endpoint (never /ais/)
                            fetch('api/get_law_colleges.php?univ_code=' + encodeURIComponent(val))
                                .then(function(res) { return res.json(); })
                                .then(function(data) {
                                    if (datalist) {
                                        datalist.innerHTML = '';
                                        if (Array.isArray(data) && data.length > 0) {
                                            data.forEach(function(item) {
                                                var opt = document.createElement('option');
                                                opt.value = item.name;
                                                if (item.district) {
                                                    opt.label = item.district + (item.state ? ', ' + item.state : '');
                                                }
                                                datalist.appendChild(opt);
                                            });
                                            if (hint) hint.innerText = '✓ ' + data.length + ' Law Colleges available';
                                        } else {
                                            if (hint) hint.innerText = 'Type your campus / college name';
                                        }
                                    }
                                })
                                .catch(function() {
                                    if (hint) hint.innerText = '';
                                });
                        }
                    </script>

                    <!-- =========================================================
                         SECTION: ADDRESS DETAILS (Home/Office)
                         ========================================================= -->
                    <div class="section-card-box" style="border-left: 4px solid #3b82f6;">
                        <h4 style="font-size: 1rem; font-weight: 800; color: var(--primary); margin: 0 0 1.15rem; display: flex; align-items: center; gap: 0.5rem; text-transform: uppercase; letter-spacing: 0.5px;">
                            <i class="fas fa-location-dot" style="color: #2563eb;"></i> Address Details (Home/Office)
                        </h4>

                        <!-- Address -->
                        <div class="filter-group" style="margin-bottom: 1rem;">
                            <label class="filter-label" style="font-weight: 700;">Address</label>
                            <textarea name="address" class="filter-input" rows="2" placeholder="Full Street Address, House/Office Number, Landmark..."><?= sanitize($advocate['address'] ?? '') ?></textarea>
                        </div>

                        <div class="form-grid-2">
                            <!-- Mohalla / Village -->
                            <div class="filter-group" style="margin-bottom: 0;">
                                <label class="filter-label" style="font-weight: 700;">Mohalla / Village</label>
                                <input type="text" name="mohalla_village" class="filter-input" value="<?= sanitize($advocate['mohalla_village'] ?? '') ?>" placeholder="Mohalla / Village Name" style="min-height: 42px;">
                            </div>

                            <!-- Pin Code -->
                            <div class="filter-group" style="margin-bottom: 0;">
                                <label class="filter-label" style="font-weight: 700;">Pin Code</label>
                                <input type="text" name="pincode" class="filter-input" value="<?= sanitize($advocate['pincode'] ?? '') ?>" maxlength="6" pattern="[0-9]{6}" placeholder="6-digit PIN code (e.g. 110001)" style="min-height: 42px;">
                            </div>
                        </div>

                        <div class="form-grid-2">
                            <!-- State / UT -->
                            <div class="filter-group" style="margin-bottom: 0;">
                                <label class="filter-label" style="font-weight: 700;">State / UT</label>
                                <select name="state_code" id="dash_state_select" class="filter-select state-cascade" data-target="#dash_district_select" style="min-height: 42px;">
                                    <option value="">Select State / UT</option>
                                    <?php foreach ($states as $sCode => $sName): ?>
                                        <option value="<?= sanitize($sCode) ?>" <?= ($advocate['state_code'] ?? '') === $sCode ? 'selected' : '' ?>>
                                            <?= sanitize($sName) ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>

                            <!-- District -->
                            <div class="filter-group" style="margin-bottom: 0;">
                                <label class="filter-label" style="font-weight: 700;">District</label>
                                <select name="district_code" id="dash_district_select" class="filter-select" style="min-height: 42px;">
                                    <option value="">Select District</option>
                                    <?php foreach ($districts as $d): ?>
                                        <option value="<?= sanitize($d['code']) ?>" <?= ($advocate['district_code'] ?? '') === $d['code'] ? 'selected' : '' ?>>
                                            <?= sanitize($d['name']) ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                        </div>
                    </div>

                    <!-- Professional Summary, Bio & Custom Handle -->
                    <div class="section-card-box" style="border-left: 4px solid #8b5cf6;">
                        <h4 style="font-size: 1rem; font-weight: 800; color: var(--primary); margin: 0 0 1rem; display: flex; align-items: center; gap: 0.5rem; text-transform: uppercase; letter-spacing: 0.5px;">
                            <i class="fas fa-file-lines" style="color: #7c3aed;"></i> Professional Summary, Bio &amp; Custom Web Handle
                        </h4>

                        <!-- Custom Profile URL Handle -->
                        <div class="filter-group" style="margin-bottom: 1.15rem;">
                            <label class="filter-label" style="font-weight: 700; display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap;">
                                <span><i class="fas fa-link" style="color: #7c3aed;"></i> Personalized Profile URL (Public Handle)</span>
                                <span style="font-size: 0.72rem; color: var(--text-muted); font-weight: normal;">Letters, numbers, hyphens only</span>
                            </label>
                            <div style="display: flex; align-items: stretch; border: 1.5px solid var(--border-color); border-radius: var(--radius-md); overflow: hidden; background: #ffffff;">
                                <span style="background: #f1f5f9; padding: 0.5rem 0.85rem; color: #475569; font-weight: 700; font-size: 0.85rem; border-right: 1px solid var(--border-color); display: flex; align-items: center; white-space: nowrap;">
                                    myadv.in/@
                                </span>
                                <input type="text" name="public_url" id="publicUrlInput" class="filter-input" value="<?= sanitize($currentHandle ?: $defaultSlug) ?>" placeholder="e.g. rajesh-kumar-patna" pattern="[a-zA-Z0-9_\-\.]+" style="border: none; border-radius: 0; min-height: 42px; font-weight: 700; color: var(--primary);">
                            </div>
                            <small style="font-size: 0.72rem; color: var(--text-muted); display: block; margin-top: 0.25rem;">
                                Your public handle links directly to your profile page. Current link: <a href="<?= $publicProfileUrl ?>" target="_blank" style="color: var(--primary); font-weight: 600;"><?= $publicProfileUrl ?></a>
                            </small>
                        </div>

                        <div class="filter-group" style="margin-bottom: 0;">
                            <label class="filter-label" style="font-weight: 700;">About / Legal Experience &amp; Practice Overview</label>
                            <textarea name="about" class="filter-input" rows="4" placeholder="Describe your legal experience, notable court appearances, and practice profile..."><?= sanitize($advocate['about'] ?? '') ?></textarea>
                        </div>
                    </div>

                    <!-- Privacy Settings -->
                    <div class="section-card-box" style="border-left: 4px solid #10b981;">
                        <h4 style="font-size: 1rem; font-weight: 800; color: var(--primary); margin: 0 0 1.15rem; display: flex; align-items: center; gap: 0.5rem; text-transform: uppercase; letter-spacing: 0.5px;">
                            <i class="fas fa-shield-halved" style="color: #059669;"></i> Contact Privacy &amp; Visibility
                        </h4>
                        
                        <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(180px, 1fr)); gap: 1rem;">
                            <div>
                                <label class="filter-label" style="font-weight: 600;">Mobile Visibility</label>
                                <select name="mobile_visibility" class="filter-select" style="min-height: 42px;">
                                    <option value="PUBLIC" <?= ($advocate['mobile_visibility'] ?? '') === 'PUBLIC' ? 'selected' : '' ?>>Public (All Users)</option>
                                    <option value="REGISTERED" <?= ($advocate['mobile_visibility'] ?? '') === 'REGISTERED' ? 'selected' : '' ?>>Registered Only</option>
                                    <option value="PRIVATE" <?= ($advocate['mobile_visibility'] ?? '') === 'PRIVATE' ? 'selected' : '' ?>>Hidden (Private)</option>
                                </select>
                            </div>

                            <div>
                                <label class="filter-label" style="font-weight: 600;">Email Visibility</label>
                                <select name="email_visibility" class="filter-select" style="min-height: 42px;">
                                    <option value="PUBLIC" <?= ($advocate['email_visibility'] ?? '') === 'PUBLIC' ? 'selected' : '' ?>>Public (All Users)</option>
                                    <option value="REGISTERED" <?= ($advocate['email_visibility'] ?? '') === 'REGISTERED' ? 'selected' : '' ?>>Registered Only</option>
                                    <option value="PRIVATE" <?= ($advocate['email_visibility'] ?? '') === 'PRIVATE' ? 'selected' : '' ?>>Hidden (Private)</option>
                                </select>
                            </div>

                            <div>
                                <label class="filter-label" style="font-weight: 600;">Address Visibility</label>
                                <select name="address_visibility" class="filter-select" style="min-height: 42px;">
                                    <option value="PUBLIC" <?= ($advocate['address_visibility'] ?? '') === 'PUBLIC' ? 'selected' : '' ?>>Public</option>
                                    <option value="PRIVATE" <?= ($advocate['address_visibility'] ?? '') === 'PRIVATE' ? 'selected' : '' ?>>Private</option>
                                </select>
                            </div>

                            <?php 
                            $dashAdvType = strtoupper(trim((string)($advocate['type'] ?? '')));
                            if (in_array($dashAdvType, ['ACTIVE', 'HIDDEN'], true)): 
                            ?>
                            <div>
                                <label class="filter-label" style="font-weight: 700; color: #991b1b;">
                                    <i class="fas fa-eye-slash" style="margin-right: 0.25rem;"></i> Public Profile Visibility
                                </label>
                                <select name="profile_visibility" class="filter-select" style="min-height: 42px; border-color: <?= $dashAdvType === 'HIDDEN' ? '#f59e0b' : '#10b981' ?>; font-weight: 600;">
                                    <option value="ACTIVE" <?= $dashAdvType === 'ACTIVE' ? 'selected' : '' ?>>Public / Visible (ACTIVE)</option>
                                    <option value="HIDDEN" <?= $dashAdvType === 'HIDDEN' ? 'selected' : '' ?>>Hide Profile from Public (HIDDEN)</option>
                                </select>
                            </div>
                            <?php endif; ?>
                        </div>
                    </div>

                    <!-- Action Buttons -->
                    <div style="display: flex; gap: 0.75rem; align-items: center; flex-wrap: wrap;" class="mobile-action-bar">
                        <button type="submit" class="btn btn-primary btn-md" style="font-weight: 800; padding: 0.75rem 2rem; min-height: 46px; font-size: 1rem; flex: 1; max-width: 280px; justify-content: center;">
                            <i class="fas fa-floppy-disk me-1"></i> Save Profile Details
                        </button>
                        <a href="<?= $publicProfileUrl ?>" target="_blank" class="btn btn-outline btn-md" style="font-weight: 600; min-height: 46px; padding: 0.75rem 1.5rem; justify-content: center;">
                            <i class="fas fa-eye me-1"></i> Preview Profile
                        </a>
                    </div>
                </form>
            </div>
        </div>

        <!-- Right Column: Sidebar Info -->
        <div style="display: flex; flex-direction: column; gap: 1.5rem;">
            
            <!-- Credentials Box -->
            <div class="stat-box" style="padding: 1.25rem; border-radius: var(--radius-lg);">
                <h4 style="font-size: 0.95rem; font-weight: 700; margin-bottom: 0.75rem; color: var(--primary);">
                    <i class="fas fa-certificate text-primary"></i> Enrollment Credentials
                </h4>
                <div style="margin-bottom: 0.75rem;">
                    <span class="badge-verification badge-verified" style="font-size: 0.8125rem;">
                        <i class="fas fa-id-card"></i> <?= sanitize($advocate['e_no']) ?><?= !empty($advocate['e_year']) ? ' / ' . sanitize($advocate['e_year']) : '' ?>
                    </span>
                </div>
                <div style="font-size: 0.8125rem; color: var(--text-muted); line-height: 1.6;">
                    <div>State Bar: <strong><?= sanitize(getStateName($advocate['state_code'] ?? '')) ?: 'Not specified' ?></strong></div>
                    <div>Court: <strong><?= sanitize(getCourtsList()[$advocate['court'] ?? 'CC'] ?? 'Civil & District Court') ?></strong></div>
                </div>
            </div>

            <!-- Membership Tier Box -->
            <div class="stat-box" style="padding: 1.25rem; border-top: 3px solid var(--brand-red); border-radius: var(--radius-lg);">
                <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 0.5rem;">
                    <h4 style="font-size: 0.95rem; font-weight: 700; color: var(--primary); margin: 0;">Membership Plan</h4>
                    <span class="badge-verification badge-verified" style="text-transform: uppercase; font-size: 0.75rem;">
                        <?= sanitize($advocate['plan_type'] ?: 'Registered') ?>
                    </span>
                </div>
                <p style="font-size: 0.8125rem; color: var(--text-muted); line-height: 1.5; margin-bottom: 1rem;">
                    Upgrade to Premium Verification to unlock verified badges, prioritized directory ranking, and enhanced profile visibility.
                </p>
                <a href="pricing" class="btn btn-outline-primary btn-sm" style="width: 100%; justify-content: center; min-height: 38px;">
                    <i class="fas fa-shield-halved me-1"></i> View Verification Plans
                </a>
            </div>

            <!-- Profile Tip Box -->
            <div class="stat-box" style="background: #eff6ff; border-color: #bfdbfe; padding: 1.25rem; border-radius: var(--radius-lg);">
                <h4 style="font-size: 0.95rem; color: #1e3a8a; font-weight: 700; margin-bottom: 0.5rem;">
                    <i class="fas fa-lightbulb" style="color: #f59e0b;"></i> Pro Tip
                </h4>
                <p style="font-size: 0.8125rem; color: #1e40af; line-height: 1.5; margin-bottom: 0;">
                    Your custom handle: <strong>myadv.in/@<?= sanitize($currentHandle ?: 'yourname') ?></strong>. Print it on visiting cards or share directly with clients.
                </p>
            </div>
        </div>
    </div>
</div>

<?php require_once INCLUDES_PATH . '/footer.php'; ?>
