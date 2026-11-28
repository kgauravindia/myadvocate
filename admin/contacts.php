<?php
// admin/contacts.php - Manage Grievances & Contact Inquiries
$pageTitle = "Grievances & Queries";
require_once __DIR__ . '/includes/admin_header.php';

$db = getDB();

$msg = '';
$err = '';
$action = sanitize($_GET['action'] ?? 'list');
$id = (int)($_GET['id'] ?? 0);

// Handle status update / reply with optional official email notification
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $contactId = (int)($_POST['id'] ?? 0);
    $status = sanitize($_POST['status'] ?? 'RESOLVED');
    $reply = trim($_POST['reply'] ?? '');
    $sendEmail = !empty($_POST['send_email']);

    if ($contactId > 0) {
        try {
            // Fetch target contact record
            $fetchStmt = $db->prepare("SELECT * FROM contact WHERE id = ?");
            $fetchStmt->execute([$contactId]);
            $contact = $fetchStmt->fetch();

            if ($contact) {
                // Update database record
                $stmt = $db->prepare("UPDATE contact SET status = ?, reply = ?, updated_at = NOW() WHERE id = ?");
                $stmt->execute([$status, $reply, $contactId]);
                $msg = "Grievance status and response updated successfully.";

                // Dispatch email if requested and reply is non-empty
                if ($sendEmail && !empty($reply)) {
                    $recipientEmail = trim($contact['email'] ?? '');
                    if (!empty($recipientEmail) && filter_var($recipientEmail, FILTER_VALIDATE_EMAIL)) {
                        $emailResult = sendContactReplyEmail($contact, $reply, $status);
                        if (!empty($emailResult['success'])) {
                            $transportInfo = htmlspecialchars($emailResult['transport'] ?? 'SMTP');
                            $msg .= " Official response email was dispatched to <strong>" . htmlspecialchars($recipientEmail) . "</strong> (" . $transportInfo . ").";
                        } else {
                            $err = "Status was saved in database, but email notification could not be delivered: " . htmlspecialchars($emailResult['error'] ?? 'Mail connection error');
                        }
                    } else {
                        $msg .= " (Note: No valid recipient email address on file for this user; email delivery skipped.)";
                    }
                }
            } else {
                $err = "Contact inquiry record #{$contactId} not found.";
            }
        } catch (Exception $e) {
            $err = "Error updating grievance: " . $e->getMessage();
        }
    }
}

// Handle Delete
if ($action === 'delete' && $id > 0) {
    try {
        $del = $db->prepare("DELETE FROM contact WHERE id = ?");
        $del->execute([$id]);
        $msg = "Inquiry #{$id} deleted successfully.";
    } catch (Exception $e) {
        $err = "Error deleting inquiry.";
    }
}

// Filter logic
$statusFilter = sanitize($_GET['status'] ?? '');
$idFilter = (int)($_GET['id'] ?? 0);
$where = ["1=1"];
$params = [];

if ($idFilter > 0 && $action !== 'delete') {
    $where[] = "id = ?";
    $params[] = $idFilter;
} elseif ($statusFilter) {
    $where[] = "status = ?";
    $params[] = $statusFilter;
}

$whereSql = implode(" AND ", $where);
$stmt = $db->prepare("SELECT * FROM contact WHERE $whereSql ORDER BY id DESC LIMIT 100");
$stmt->execute($params);
$contacts = $stmt->fetchAll();

// Count badges
$countAll = $db->query("SELECT COUNT(*) FROM contact")->fetchColumn();
$countPending = $db->query("SELECT COUNT(*) FROM contact WHERE status = 'PENDING' OR status IS NULL OR status = ''")->fetchColumn();
$countResolved = $db->query("SELECT COUNT(*) FROM contact WHERE status = 'RESOLVED'")->fetchColumn();
?>

<div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 1.5rem; flex-wrap: wrap; gap: 1rem;">
    <div>
        <h1 style="font-size: 1.75rem; color: var(--primary); margin: 0; font-family: var(--font-heading); font-weight: 800;">
            <i class="fas fa-headset text-danger me-1"></i> Grievances &amp; Support Inquiries
        </h1>
        <p style="color: var(--text-muted); font-size: 0.875rem; margin: 0.25rem 0 0 0;">
            Review user feedback, profile correction requests, and send official email responses.
        </p>
    </div>
    <div style="display: flex; gap: 0.5rem; flex-wrap: wrap; align-items: center;">
        <a href="contacts.php" class="btn <?= (empty($statusFilter) && $idFilter === 0) ? 'btn-primary' : 'btn-outline' ?> btn-sm">
            All (<?= number_format($countAll) ?>)
        </a>
        <a href="contacts.php?status=PENDING" class="btn <?= $statusFilter === 'PENDING' ? 'btn-primary' : 'btn-outline' ?> btn-sm">
            <i class="fas fa-clock text-warning"></i> Pending (<?= number_format($countPending) ?>)
        </a>
        <a href="contacts.php?status=RESOLVED" class="btn <?= $statusFilter === 'RESOLVED' ? 'btn-primary' : 'btn-outline' ?> btn-sm">
            <i class="fas fa-check-circle text-success"></i> Resolved (<?= number_format($countResolved) ?>)
        </a>
    </div>
</div>

<?php if ($idFilter > 0): ?>
    <div style="background: #eff6ff; border: 1px solid #bfdbfe; border-radius: var(--radius); padding: 0.75rem 1rem; margin-bottom: 1.25rem; display: flex; justify-content: space-between; align-items: center;">
        <span style="color: #1e40af; font-size: 0.875rem; font-weight: 600;">
            <i class="fas fa-filter me-1"></i> Filtering by Inquiry ID: #<?= $idFilter ?>
        </span>
        <a href="contacts.php" class="btn btn-outline btn-xs" style="background: #ffffff;">View All Inquiries</a>
    </div>
<?php endif; ?>

<?php if ($msg): ?>
    <div class="alert-admin alert-admin-success"><i class="fas fa-circle-check"></i> <?= $msg ?></div>
<?php endif; ?>

<?php if ($err): ?>
    <div class="alert-admin alert-admin-error"><i class="fas fa-circle-xmark"></i> <?= $err ?></div>
<?php endif; ?>

<!-- Contacts List Table -->
<div class="table-responsive">
    <table class="admin-table">
        <thead>
            <tr>
                <th style="width: 60px;">ID</th>
                <th style="min-width: 170px;">Sender Details</th>
                <th style="min-width: 280px;">Subject &amp; Message</th>
                <th style="min-width: 130px;">Date Received</th>
                <th style="width: 100px;">Status</th>
                <th style="text-align: right; min-width: 140px;">Action / Resolution</th>
            </tr>
        </thead>
        <tbody>
            <?php if (!empty($contacts)): ?>
                <?php foreach ($contacts as $c): 
                    $currStatus = strtoupper($c['status'] ?? 'PENDING');
                    if (empty($currStatus)) $currStatus = 'PENDING';
                    
                    $contactData = [
                        'id' => (int)$c['id'],
                        'name' => $c['name'] ?? '',
                        'email' => $c['email'] ?? '',
                        'mobile' => $c['mobile'] ?? '',
                        'subject' => $c['subject'] ?? '',
                        'message' => $c['message'] ?? '',
                        'status' => $currStatus,
                        'reply' => $c['reply'] ?? ''
                    ];
                    $jsonEncoded = htmlspecialchars(json_encode($contactData), ENT_QUOTES, 'UTF-8');
                ?>
                    <tr>
                        <td><strong>#<?= $c['id'] ?></strong></td>
                        <td>
                            <strong><?= sanitize($c['name']) ?></strong><br>
                            <?php if (!empty($c['email'])): ?>
                                <small style="color: var(--text-muted);"><i class="fas fa-envelope text-primary"></i> <a href="mailto:<?= sanitize($c['email']) ?>" style="color: inherit; text-decoration: none;"><?= sanitize($c['email']) ?></a></small><br>
                            <?php else: ?>
                                <small style="color: var(--text-muted);"><i class="fas fa-envelope"></i> No Email</small><br>
                            <?php endif; ?>
                            <?php if (!empty($c['mobile'])): ?>
                                <small style="color: var(--text-muted);"><i class="fas fa-phone text-success"></i> <?= sanitize($c['mobile']) ?></small>
                            <?php endif; ?>
                        </td>
                        <td style="max-width: 340px;">
                            <div style="font-weight: 700; color: var(--primary); margin-bottom: 0.25rem;">
                                <?= sanitize($c['subject'] ?: 'Inquiry / Grievance') ?>
                            </div>
                            <div style="font-size: 0.8125rem; color: var(--text-main); background: #f9fafb; padding: 0.5rem 0.65rem; border-radius: 4px; border: 1px solid var(--border-color); max-height: 100px; overflow-y: auto;">
                                <?= nl2br(sanitize($c['message'] ?? '')) ?>
                            </div>
                            <?php if (!empty($c['reply'])): ?>
                                <div style="margin-top: 0.45rem; font-size: 0.75rem; color: #065f46; background: #ecfdf5; border-left: 3px solid #10b981; padding: 0.4rem 0.5rem; border-radius: 3px;">
                                    <strong><i class="fas fa-paper-plane me-1"></i> Admin Response:</strong> <?= nl2br(sanitize($c['reply'])) ?>
                                </div>
                            <?php endif; ?>
                        </td>
                        <td>
                            <small style="color: var(--text-muted);">
                                <?= !empty($c['created_at']) ? date('d M Y, h:i A', strtotime($c['created_at'])) : 'Recent' ?>
                            </small>
                            <?php if (!empty($c['updated_at']) && $c['updated_at'] !== $c['created_at']): ?>
                                <br><small style="color: #6b7280; font-size: 0.7rem;">Updated: <?= date('d M, h:i A', strtotime($c['updated_at'])) ?></small>
                            <?php endif; ?>
                        </td>
                        <td>
                            <?php if ($currStatus === 'RESOLVED'): ?>
                                <span class="badge-verification badge-verified" style="font-size: 0.7rem; background: #dcfce7; color: #15803d; border-color: #86efac;">
                                    <i class="fas fa-check"></i> RESOLVED
                                </span>
                            <?php elseif ($currStatus === 'PROCESSING'): ?>
                                <span class="badge-verification badge-verified" style="font-size: 0.7rem; background: #fef3c7; color: #b45309; border-color: #fde68a;">
                                    <i class="fas fa-arrows-rotate"></i> IN PROGRESS
                                </span>
                            <?php else: ?>
                                <span class="badge-verification badge-basic" style="font-size: 0.7rem; background: #fef2f2; color: #b91c1c; border-color: #fca5a5;">
                                    <i class="fas fa-clock"></i> PENDING
                                </span>
                            <?php endif; ?>
                        </td>
                        <td style="text-align: right; white-space: nowrap;">
                            <button type="button" class="btn btn-outline btn-sm" onclick='openReplyModalWithData(<?= $jsonEncoded ?>)' style="font-weight: 600;">
                                <i class="fas fa-reply text-primary"></i> Reply &amp; Update
                            </button>
                            <a href="contacts.php?action=delete&id=<?= $c['id'] ?>" class="btn btn-outline btn-sm" style="color: #dc2626;" onclick="return confirm('Delete this inquiry permanently?');" title="Delete">
                                <i class="fas fa-trash"></i>
                            </a>
                        </td>
                    </tr>
                <?php endforeach; ?>
            <?php else: ?>
                <tr>
                    <td colspan="6" style="text-align: center; padding: 3rem 1.5rem; color: var(--text-muted);">
                        <i class="fas fa-inbox" style="font-size: 2rem; color: #cbd5e1; display: block; margin-bottom: 0.5rem;"></i>
                        No grievances or support inquiries found in this view.
                    </td>
                </tr>
            <?php endif; ?>
        </tbody>
    </table>
</div>

<!-- Reply & Resolution Modal -->
<div id="replyModal" style="display:none; position: fixed; inset: 0; background: rgba(0,0,0,0.65); z-index: 9999; align-items: center; justify-content: center; padding: 1.5rem;">
    <div style="background: #ffffff; border-radius: var(--radius-lg); max-width: 580px; width: 100%; max-height: 90vh; overflow-y: auto; padding: 1.75rem; border-top: 5px solid var(--brand-red); box-shadow: 0 20px 25px -5px rgba(0, 0, 0, 0.3);">
        <div style="display: flex; justify-content: space-between; align-items: flex-start; margin-bottom: 1rem;">
            <div>
                <h3 style="margin: 0; font-family: var(--font-heading); color: var(--primary); font-size: 1.35rem;" id="modalHeading">
                    Review &amp; Reply Inquiry
                </h3>
                <p id="modalUserText" style="color: var(--text-muted); font-size: 0.85rem; margin: 0.25rem 0 0 0;"></p>
            </div>
            <button type="button" onclick="closeReplyModal()" style="background: none; border: none; font-size: 1.25rem; color: var(--text-muted); cursor: pointer; padding: 0.25rem;">
                <i class="fas fa-xmark"></i>
            </button>
        </div>

        <!-- Original Message Box -->
        <div style="background: #f8fafc; border: 1px solid var(--border-color); border-radius: var(--radius); padding: 0.85rem 1rem; margin-bottom: 1.25rem; font-size: 0.8125rem;">
            <div style="font-weight: 700; color: var(--primary); margin-bottom: 0.25rem;" id="modalSubject"></div>
            <div style="color: var(--text-main); white-space: pre-wrap; max-height: 120px; overflow-y: auto; line-height: 1.5;" id="modalMessage"></div>
        </div>

        <form action="contacts.php<?= $idFilter > 0 ? '?id=' . $idFilter : '' ?>" method="POST">
            <input type="hidden" name="id" id="modalContactId">
            
            <div class="filter-group" style="margin-bottom: 1rem;">
                <label class="filter-label" style="font-weight: 700;">Resolution Status</label>
                <select name="status" id="modalStatus" class="filter-select" style="width: 100%; padding: 0.5rem;">
                    <option value="PENDING">PENDING (Awaiting Review)</option>
                    <option value="PROCESSING">IN PROGRESS / UNDER INVESTIGATION</option>
                    <option value="RESOLVED">RESOLVED (Action Taken &amp; Closed)</option>
                </select>
            </div>

            <div class="filter-group" style="margin-bottom: 1rem;">
                <label class="filter-label" style="font-weight: 700;">Official Response / Action Note</label>
                <textarea name="reply" id="modalReply" class="filter-input" rows="4" style="width: 100%; padding: 0.65rem;" placeholder="Type response note or resolution details for the user..." required></textarea>
                <small style="color: var(--text-muted); font-size: 0.75rem;">This response is stored on the portal and automatically emailed to the user when checked below.</small>
            </div>

            <div id="modalEmailOption" style="background: #f0fdf4; border: 1px solid #bbf7d0; border-radius: var(--radius); padding: 0.75rem 1rem; margin-bottom: 1.25rem;">
                <label style="display: flex; align-items: flex-start; gap: 0.6rem; margin: 0; cursor: pointer; font-size: 0.85rem; font-weight: 600; color: #166534;">
                    <input type="checkbox" name="send_email" id="modalSendEmail" value="1" checked style="margin-top: 3px;">
                    <div>
                        <span>Send official reply email to user</span>
                        <div style="font-weight: normal; font-size: 0.75rem; color: #15803d;" id="modalEmailRecipientHint">
                            Recipient: <strong id="modalRecipientEmail">help@myadv.in</strong> (via Hostinger Authenticated SMTP)
                        </div>
                    </div>
                </label>
            </div>

            <div style="display: flex; justify-content: flex-end; gap: 0.5rem; margin-top: 1.25rem;">
                <button type="button" class="btn btn-outline btn-sm" onclick="closeReplyModal()">Cancel</button>
                <button type="submit" class="btn btn-primary btn-sm" style="font-weight: 700;">
                    <i class="fas fa-paper-plane me-1"></i> Send Reply &amp; Save
                </button>
            </div>
        </form>
    </div>
</div>

<script>
function openReplyModalWithData(data) {
    document.getElementById('modalContactId').value = data.id || '';
    document.getElementById('modalHeading').innerText = 'Review & Reply Inquiry #' + (data.id || '');
    
    let userDetails = (data.name || 'Anonymous');
    if (data.email) userDetails += ' &bull; ' + data.email;
    if (data.mobile) userDetails += ' &bull; ' + data.mobile;
    document.getElementById('modalUserText').innerHTML = userDetails;

    document.getElementById('modalSubject').innerText = 'Subject: ' + (data.subject || 'Inquiry / Grievance');
    document.getElementById('modalMessage').innerText = data.message || '(No message provided)';

    document.getElementById('modalStatus').value = data.status || 'RESOLVED';
    document.getElementById('modalReply').value = data.reply || '';

    const emailOptionBox = document.getElementById('modalEmailOption');
    const sendEmailCheckbox = document.getElementById('modalSendEmail');
    const recipientEmailSpan = document.getElementById('modalRecipientEmail');

    if (data.email && data.email.indexOf('@') > 0) {
        emailOptionBox.style.display = 'block';
        recipientEmailSpan.innerText = data.email;
        sendEmailCheckbox.checked = true;
        sendEmailCheckbox.disabled = false;
    } else {
        emailOptionBox.style.display = 'none';
        recipientEmailSpan.innerText = 'No email on file';
        sendEmailCheckbox.checked = false;
        sendEmailCheckbox.disabled = true;
    }

    document.getElementById('replyModal').style.display = 'flex';
}

function closeReplyModal() {
    document.getElementById('replyModal').style.display = 'none';
}

// Close modal when clicking outside
window.addEventListener('click', function(e) {
    const modal = document.getElementById('replyModal');
    if (e.target === modal) {
        closeReplyModal();
    }
});

// Auto-open modal if single inquiry is filtered
<?php if ($idFilter > 0 && !empty($contacts)): ?>
window.addEventListener('DOMContentLoaded', function() {
    <?php 
    $firstContact = $contacts[0];
    $autoData = [
        'id' => (int)$firstContact['id'],
        'name' => $firstContact['name'] ?? '',
        'email' => $firstContact['email'] ?? '',
        'mobile' => $firstContact['mobile'] ?? '',
        'subject' => $firstContact['subject'] ?? '',
        'message' => $firstContact['message'] ?? '',
        'status' => strtoupper($firstContact['status'] ?? 'PENDING'),
        'reply' => $firstContact['reply'] ?? ''
    ];
    ?>
    openReplyModalWithData(<?= json_encode($autoData) ?>);
});
<?php endif; ?>
</script>

<?php require_once __DIR__ . '/includes/admin_footer.php'; ?>
