<?php
// contact.php - Contact & Grievance Redressal
require_once __DIR__ . '/config/app.php';

$pageTitle = "Contact Us & Profile Corrections - My Advocate";
$pageDescription = "Contact the My Advocate support team for directory assistance, advocate profile claiming inquiries, data corrections, and grievance redressal under BCI norms.";

$msg = '';
$msgType = 'success';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $name = sanitize($_POST['name'] ?? '');
    $email = sanitize($_POST['email'] ?? '');
    $mobile = sanitize($_POST['mobile'] ?? '');
    $subject = sanitize($_POST['subject'] ?? '');
    $message = sanitize($_POST['message'] ?? '');

    if (!empty($name) && !empty($email) && !empty($message)) {
        $db = getDB();
        try {
            $stmt = $db->prepare("INSERT INTO contact (name, mobile, email, subject, message, created_at) VALUES (?, ?, ?, ?, ?, NOW())");
            $stmt->execute([$name, $mobile, $email, $subject, $message]);
            $msg = "Thank you! Your message has been received. Our support team will get back to you shortly at " . htmlspecialchars($email) . ".";
        } catch (Exception $e) {
            $msg = "Your query has been recorded. We will contact you soon.";
        }
    } else {
        $msg = "Please fill in all required fields (Name, Email, Message).";
        $msgType = 'error';
    }
}

require_once INCLUDES_PATH . '/header.php';
$supportEmail = getSiteConfig('inst_email', 'help@myadv.in');
?>

<div class="container" style="padding-top: 2rem; padding-bottom: 4rem;">
    <!-- Breadcrumbs -->
    <nav style="font-size: 0.8125rem; color: var(--text-muted); margin-bottom: 1.25rem;">
        <a href="./">Home</a> &bull; <span>Contact Us</span>
    </nav>

    <!-- Page Header -->
    <div style="margin-bottom: 2rem;">
        <h1 style="font-size: 2.2rem; font-weight: 800; color: var(--primary); margin-bottom: 0.5rem; font-family: var(--font-heading);">
            <i class="fas fa-headset text-danger me-1"></i> Contact &amp; Grievance Redressal
        </h1>
        <p style="color: var(--text-muted); font-size: 1rem; max-width: 760px; margin: 0; line-height: 1.6;">
            Have a question, advocate profile claiming or correction request, or data grievance? Reach us directly via email or send us a message below.
        </p>
    </div>

    <!-- Quick Contact Details Cards -->
    <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(280px, 1fr)); gap: 1.25rem; margin-bottom: 2.25rem;">
        <!-- Official Support Email Card -->
        <div class="stat-box" style="padding: 1.5rem; border-left: 4px solid var(--brand-red); display: flex; gap: 1rem; align-items: flex-start;">
            <div style="width: 48px; height: 48px; border-radius: 50%; background: #fee2e2; color: #dc2626; display: flex; align-items: center; justify-content: center; font-size: 1.25rem; flex-shrink: 0;">
                <i class="fas fa-envelope"></i>
            </div>
            <div>
                <div style="font-size: 0.8125rem; font-weight: 700; text-transform: uppercase; color: var(--text-muted); letter-spacing: 0.5px; margin-bottom: 0.25rem;">
                    Official Support Email
                </div>
                <div style="font-size: 1.15rem; font-weight: 800; color: var(--primary); margin-bottom: 0.25rem;">
                    <a href="mailto:<?= sanitize($supportEmail) ?>" style="color: inherit; text-decoration: none;">
                        <?= sanitize($supportEmail) ?>
                    </a>
                </div>
                <div style="font-size: 0.8125rem; color: var(--text-muted); line-height: 1.4;">
                    Direct grievance redressal, verification, and profile correction support.
                </div>
            </div>
        </div>

        <!-- Corporate Office Location Card -->
        <div class="stat-box" style="padding: 1.5rem; border-left: 4px solid #2563eb; display: flex; gap: 1rem; align-items: flex-start;">
            <div style="width: 48px; height: 48px; border-radius: 50%; background: #dbeafe; color: #2563eb; display: flex; align-items: center; justify-content: center; font-size: 1.25rem; flex-shrink: 0;">
                <i class="fas fa-map-location-dot"></i>
            </div>
            <div>
                <div style="font-size: 0.8125rem; font-weight: 700; text-transform: uppercase; color: var(--text-muted); letter-spacing: 0.5px; margin-bottom: 0.25rem;">
                    Corporate Office
                </div>
                <div style="font-size: 1.05rem; font-weight: 800; color: var(--primary); margin-bottom: 0.25rem;">
                    MyAdv India
                </div>
                <div style="font-size: 0.8125rem; color: var(--text-muted); line-height: 1.4; margin-bottom: 0.35rem;">
                    Prabhunath Nagar
                </div>
                <a href="https://maps.app.goo.gl/7pg4fiJS8EsGmaX8A" target="_blank" rel="noopener noreferrer" style="font-size: 0.8125rem; font-weight: 700; color: var(--brand-red); text-decoration: none; display: inline-flex; align-items: center; gap: 0.3rem;">
                    <i class="fas fa-arrow-up-right-from-square" style="font-size: 0.75rem;"></i> View on Google Maps &rarr;
                </a>
            </div>
        </div>

        <!-- Grievance & SLA Card -->
        <div class="stat-box" style="padding: 1.5rem; border-left: 4px solid #16a34a; display: flex; gap: 1rem; align-items: flex-start;">
            <div style="width: 48px; height: 48px; border-radius: 50%; background: #dcfce7; color: #16a34a; display: flex; align-items: center; justify-content: center; font-size: 1.25rem; flex-shrink: 0;">
                <i class="fas fa-shield-halved"></i>
            </div>
            <div>
                <div style="font-size: 0.8125rem; font-weight: 700; text-transform: uppercase; color: var(--text-muted); letter-spacing: 0.5px; margin-bottom: 0.25rem;">
                    Grievance Redressal
                </div>
                <div style="font-size: 1.05rem; font-weight: 800; color: var(--primary); margin-bottom: 0.25rem;">
                    BCI Norms Compliant
                </div>
                <div style="font-size: 0.8125rem; color: var(--text-muted); line-height: 1.4;">
                    Inquiries and profile updates are addressed within 24 to 48 business hours.
                </div>
            </div>
        </div>
    </div>

    <!-- Main Section: Form & Map Grid -->
    <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(320px, 1fr)); gap: 2rem; align-items: start;">
        <!-- Left Column: Send Message Form -->
        <div class="stat-box" style="padding: 2.25rem 2rem;">
            <h2 style="font-size: 1.35rem; font-weight: 800; color: var(--primary); margin-top: 0; margin-bottom: 1.25rem; font-family: var(--font-heading);">
                <i class="fas fa-paper-plane text-danger me-1"></i> Send a Direct Message
            </h2>

            <?php if ($msg): ?>
                <div class="stat-box" style="background: <?= $msgType === 'success' ? '#f0fdf4' : '#fef2f2' ?>; border-color: <?= $msgType === 'success' ? '#86efac' : '#fca5a5' ?>; color: <?= $msgType === 'success' ? '#166534' : '#991b1b' ?>; margin-bottom: 1.5rem; font-weight: 600; padding: 1rem 1.25rem;">
                    <i class="fas <?= $msgType === 'success' ? 'fa-circle-check' : 'fa-circle-exclamation' ?> me-1"></i> <?= sanitize($msg) ?>
                </div>
            <?php endif; ?>

            <form action="contact" method="POST">
                <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(180px, 1fr)); gap: 1rem;">
                    <div class="filter-group">
                        <label class="filter-label" style="font-weight: 700;">Your Name *</label>
                        <input type="text" name="name" class="filter-input" placeholder="e.g. Adv. Amit Roy" required>
                    </div>
                    <div class="filter-group">
                        <label class="filter-label" style="font-weight: 700;">Your Email *</label>
                        <input type="email" name="email" class="filter-input" placeholder="you@example.com" required>
                    </div>
                </div>

                <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(180px, 1fr)); gap: 1rem;">
                    <div class="filter-group">
                        <label class="filter-label" style="font-weight: 700;">Mobile Number (Optional)</label>
                        <input type="tel" name="mobile" class="filter-input" placeholder="e.g. 9876543210">
                    </div>
                    <div class="filter-group">
                        <label class="filter-label" style="font-weight: 700;">Subject / Purpose *</label>
                        <select name="subject" class="filter-select">
                            <option value="Profile Correction">Profile Correction / Update Request</option>
                            <option value="Profile Removal">Directory Removal Request</option>
                            <option value="Advocate Verification">Advocate Verification Inquiry</option>
                            <option value="Law College / University">Law College / University Listing</option>
                            <option value="General Inquiry">General Inquiry / Feedback</option>
                        </select>
                    </div>
                </div>

                <div class="filter-group">
                    <label class="filter-label" style="font-weight: 700;">Message / Details *</label>
                    <textarea name="message" class="filter-input" rows="5" placeholder="Please provide enrollment number, bar council, or specific page URL if requesting advocate profile updates..." required></textarea>
                </div>

                <button type="submit" class="btn btn-primary" style="width: 100%; font-weight: 700; padding: 0.85rem;">
                    <i class="fas fa-paper-plane me-1"></i> Submit Message &amp; Request
                </button>
            </form>
        </div>

        <!-- Right Column: Interactive Google Map -->
        <div class="stat-box" style="padding: 1.75rem; display: flex; flex-direction: column;">
            <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 1rem; flex-wrap: wrap; gap: 0.5rem;">
                <h2 style="font-size: 1.25rem; font-weight: 800; color: var(--primary); margin: 0; font-family: var(--font-heading);">
                    <i class="fas fa-location-dot text-danger me-1"></i> Locate Us on Map
                </h2>
                <a href="https://maps.app.goo.gl/7pg4fiJS8EsGmaX8A" target="_blank" rel="noopener noreferrer" class="btn btn-outline btn-xs" style="font-weight: 700; border-radius: 999px;">
                    <i class="fas fa-arrow-up-right-from-square me-1"></i> Open Google Maps
                </a>
            </div>

            <!-- Responsive Google Maps Embed -->
            <div style="position: relative; width: 100%; height: 320px; border-radius: var(--radius); overflow: hidden; border: 1px solid var(--border-color); background: #e2e8f0; margin-bottom: 1rem;">
                <iframe 
                    title="MyAdv India Location"
                    src="https://www.google.com/maps/embed?origin=mfe&amp;pb=!1m3!2m1!1s25.7938085,84.7476062!6i17!3m1!1sen!5m1!1sen" 
                    width="100%" 
                    height="100%" 
                    style="border:0;" 
                    allowfullscreen="" 
                    loading="lazy" 
                    referrerpolicy="no-referrer-when-downgrade">
                </iframe>
            </div>

            <!-- Address & Navigation Card -->
            <div style="background: #f8fafc; border: 1px solid var(--border-color); border-radius: var(--radius); padding: 0.85rem 1rem; font-size: 0.8125rem;">
                <div style="font-weight: 800; color: var(--primary); margin-bottom: 0.25rem;">
                    MyAdv India &bull; Corporate Office
                </div>
                <div style="color: var(--text-muted); line-height: 1.5; margin-bottom: 0.5rem;">
                    Prabhunath Nagar
                </div>
                <div style="display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 0.5rem; border-top: 1px dashed var(--border-color); padding-top: 0.5rem;">
                    <span style="color: var(--text-muted); font-size: 0.75rem;">
                        <i class="fas fa-compass me-1"></i> 25.7938° N, 84.7476° E
                    </span>
                    <a href="https://maps.app.goo.gl/7pg4fiJS8EsGmaX8A" target="_blank" rel="noopener noreferrer" style="color: var(--brand-red); text-decoration: none; font-weight: 700; font-size: 0.8rem;">
                        Get Directions <i class="fas fa-arrow-right ms-1"></i>
                    </a>
                </div>
            </div>
        </div>
    </div>
</div>

<?php require_once INCLUDES_PATH . '/footer.php'; ?>
