<?php
// calander-2027-old-style.php - 2027 Court & Holiday Calendar (Exact 2026.pdf Design + Website Logo + 2027 Official Holidays)
$year = 2027;

function oldStyleSecondSaturday(int $year, int $month): int {
    $firstDayW = (int)date('w', mktime(0, 0, 0, $month, 1, $year));
    $firstSat = 1 + ((6 - $firstDayW + 7) % 7);
    return $firstSat + 7;
}

// Page 1: Civil Court of Bihar 2027 Red Dates (Sundays + 2nd Saturdays + Civil Court General Holidays)
$page1Holidays = [
    1  => [1, 14, 24, 26],
    2  => [11],
    3  => [6, 9, 10, 11, 22, 23, 24, 26],
    4  => [14, 15, 19],
    5  => [17, 20],
    6  => [16],
    7  => [25],
    8  => [15, 25],
    9  => [14],
    10 => [1, 2, 5, 6, 7, 8, 9, 10, 11, 12, 13, 14, 15, 29, 30, 31],
    11 => [1, 2, 3, 4, 5, 14],
    12 => [25, 26, 27, 28, 29, 30, 31],
];

// Page 2: All Sunday, NI Act & Govt. of Bihar 2027 Holidays in Red (April 1 Bank Holiday NOT red)
$page2Holidays = [
    1  => [15, 24, 26],
    2  => [11, 20],
    3  => [6, 10, 22, 23, 24, 26],
    4  => [14, 15, 19, 23],
    5  => [1, 14, 17, 20],
    6  => [16, 18],
    7  => [25],
    8  => [15, 25],
    9  => [],
    10 => [2, 6, 7, 8, 9, 29, 31],
    11 => [4, 5],
    12 => [25],
];

function renderOldStyleMonthGrid(int $year, int $month, array $extraRedDays, bool $includeSecondSat): string {
    $monthName = date('F', mktime(0, 0, 0, $month, 1, $year));
    $daysInMonth = (int)date('t', mktime(0, 0, 0, $month, 1, $year));
    $firstW = (int)date('w', mktime(0, 0, 0, $month, 1, $year));
    $secondSat = $includeSecondSat ? oldStyleSecondSaturday($year, $month) : -1;

    $html = '<div class="month-box">';
    $html .= '<div class="month-header">' . $monthName . '</div>';
    $html .= '<table class="cal-grid"><thead><tr>';
    foreach (['S', 'M', 'T', 'W', 'T', 'F', 'S'] as $dh) {
        $html .= '<th>' . $dh . '</th>';
    }
    $html .= '</tr></thead><tbody><tr>';

    for ($i = 0; $i < $firstW; $i++) {
        $html .= '<td></td>';
    }

    $col = $firstW;
    for ($d = 1; $d <= $daysInMonth; $d++) {
        $isSun = ($col === 0);
        $isSecondSat = ($d === $secondSat);
        $isHoliday = in_array($d, $extraRedDays, true);
        $cls = ($isSun || $isSecondSat || $isHoliday) ? ' class="red-day"' : '';
        $html .= '<td' . $cls . '>' . $d . '</td>';
        $col++;
        if ($col === 7 && $d < $daysInMonth) {
            $html .= '</tr><tr>';
            $col = 0;
        }
    }

    if ($col > 0 && $col < 7) {
        for ($i = $col; $i < 7; $i++) {
            $html .= '<td></td>';
        }
    }
    $html .= '</tr></tbody></table></div>';
    return $html;
}

$p1Col1 = [
    ['01 जनवरी', 'नववर्ष दिवस'],
    ['14 जनवरी', 'मकर संक्रान्ति [बाँका न्यायमंडल में 15 जनवरी को भी पूर्ण अवकाश रहेगा।]'],
    ['15 जनवरी', 'गुरू गोविन्द सिंह जयंती [केवल पटना सिटी व्यवहार न्यायालय में पूर्ण अवकाश रहेगा।]'],
    ['24 जनवरी', 'शबे-बरात*'],
    ['26 जनवरी', 'गणतन्त्र दिवस'],
    ['11 फरवरी', 'वसन्त पंचमी'],
    ['20 फरवरी', 'माघी पूर्णिमा [केवल पूर्णियाँ, कटिहार, अररिया एवं किशनगंज न्यायमंडलों के लिए]'],
    ['06 मार्च', 'महाशिवरात्रि'],
    ['09 से 11 मार्च', 'ईद-उल-फितर*'],
    ['22 से 24 मार्च', 'होली'],
    ['26 मार्च', 'गुड फ्राइडे'],
    ['14 अप्रैल', 'चैत्र संक्रान्ति / डा० अम्बेडकर जयंती'],
    ['15 अप्रैल', 'श्री रामनवमी'],
    ['19 अप्रैल', 'महावीर जयंती'],
    ['23 अप्रैल', 'वीर कुंवर सिंह जयंती [केवल भोजपुर, बक्सर, रोहतास एवं कैमूर न्यायमंडलों के लिए छुट्टी रहेगी]'],
    ['14 मई', 'जानकी नवमी [केवल सीतामढ़ी एवं शिवहर न्यायालयों में छुट्टी रहेगी।]'],
];

$p1Col2 = [
    ['17 मई', 'ईद-उल-जोहा*'],
    ['20 मई', 'भगवान बुद्ध जन्म दिवस'],
    ['16 जून', 'मुहर्रम*'],
    ['25 जुलाई', 'चेहल्लुम*'],
    ['15 अगस्त', 'स्वतंत्रता दिवस / फातिहा दवाज दहुम*'],
    ['25 अगस्त', 'श्री कृष्ण जन्माष्टमी'],
    ['14 सितम्बर', 'अनन्त चतुर्दशी'],
    ['01 अक्टूबर', 'कलश स्थापना'],
    ['02 अक्टूबर', 'महात्मा गाँधी जयंती'],
    ['05 से 15 अक्टूबर', 'दुर्गा पूजा, जिसके अन्तर्गत लक्ष्मी पूजा (15 अक्टूबर) शामिल है। 05 अक्टूबर को अररिया, बाँका, कटिहार, किशनगंज, पूर्णियाँ, भोजपुर, बक्सर, रोहतास एवं कैमूर न्यायमंडलों तथा पटना सिटी व्यवहार न्यायालय में छुट्टी नहीं रहेगी। 05 एवं 06 अक्टूबर को सीतामढ़ी और शिवहर न्यायमंडलों में छुट्टी नहीं रहेगी।'],
    ['29 अक्टू० से 05 नव०', 'दीपावली (29.10.2027), दवात पूजा (31.10.2027) एवं छठ (04.11.2027)'],
    ['14 नवम्बर', 'कार्तिक पूर्णिमा [वैशाली न्यायमंडल में 13 नवम्बर (माह का दूसरा शनिवार) को भी पूर्ण अवकाश रहेगा।]'],
    ['03 दिसम्बर', 'विवाह पंचमी [केवल सीतामढ़ी एवं शिवहर न्यायालयों में छुट्टी रहेगी।]'],
    ['25 से 31 दिसम्बर', 'क्रिसमस अवकाश'],
];

$p2TableRows = [
    ['New Year\'s Day', '-', '-', '01 Jan', '01 Jan'],
    ['Makar Sankranti / Pongal', '-', '-', '14 Jan', '14 Jan'],
    ['Guru Gobind Singh Jayanti', '-', '15 Jan', '15 Jan', '15 Jan'],
    ['Sab E Barat*', '-', '24 Jan', '-', '-'],
    ['Republic Day', '26 Jan', '26 Jan', '26 Jan', '26 Jan'],
    ['Vasant Panchmi', '-', '11 Feb', '11 Feb', '-'],
    ['Local Holiday (PHC)', '-', '-', '12 Feb', '-'],
    ['St Ravi Das Jayanti', '-', '20 Feb', '-', '-'],
    ['Maha Shivaratri', '-', '06 Mar', '06 Mar', '-'],
    ['Id Ul Fitar*', '10 Mar', '10 Mar', '10-11 Mar', '10 Mar'],
    ['Local Holiday (PHC / SCI)', '-', '-', '12 Mar', '11 Mar'],
    ['Bihar Diwas', '22 Mar', '22 Mar', '-', '-'],
    ['Holi', '23-24 Mar', '23-24 Mar', '22-26 Mar', '22-27 Mar'],
    ['Good Friday', '26 Mar', '26 Mar', '-', '26 Mar*'],
    ['Smrat Ashok Astmi / Chait Sakranti', '-', '14 Apr', '14 Apr', '-'],
    ['BR Ambedkar B\'day', '14 Apr', '14 Apr', '14 Apr', '-'],
    ['Sri Ram Navami', '15 Apr', '15 Apr', '15 Apr', '15 Apr'],
    ['Local Holiday (SCI)', '-', '-', '-', '16 Apr'],
    ['Mahavir Jayanti', '19 Apr', '19 Apr', '-', '19 Apr'],
    ['Vir Kunwar Singh Jayanti', '-', '23 Apr', '-', '-'],
    ['May Diwas', '01 May', '01 May', '-', '-'],
    ['Janki Nawami', '-', '14 May', '-', '-'],
    ['Ed-Ul-Joha (Bakrid)*', '17 May', '17 May', '17-18 May', '17 May'],
    ['Budh Purnima', '20 May', '20 May', '-', '20 May'],
    ['Annual Vacation / Partial Working', '-', '-', '24 May-20 Jun', '31 May-11 Jul'],
    ['Muharram*', '16 Jun', '16 Jun', '16 Jun', '16 Jun'],
    ['Kabir Jayanti', '-', '18 Jun', '-', '-'],
    ['Chehallum*', '-', '25 Jul', '-', '-'],
    ['Independence Day', '15 Aug', '15 Aug', '15 Aug', '-'],
    ['H Md. B\'day / F. Dawaz-Dahum*', '15 Aug', '15 Aug', '15 Aug', '-'],
    ['Local Holiday (SCI)', '-', '-', '-', '16 Aug'],
    ['Raksha Bandhan', '-', '-', '17 Aug', '17 Aug'],
    ['Sri Krishna Janmashtami', '25 Aug', '25 Aug', '25 Aug', '25 Aug'],
    ['Ganesh Chaturthi', '-', '-', '04 Sep', '-'],
    ['Kalash Sthapan', '-', '-', '01 Oct', '-'],
    ['Mahatma Gandhi Jayanti', '02 Oct', '02 Oct', '02 Oct', '02 Oct'],
    ['Durga Puja (Saptmi)', '-', '06 Oct', '04-11 Oct', '04-09 Oct'],
    ['Durga Puja (Astami - Dasmi)', '07-09 Oct', '07-09 Oct', '04-11 Oct', '04-09 Oct'],
    ['Dipawali', '29 Oct', '29 Oct', '28 Oct-06 Nov', '26-30 Oct'],
    ['Chitra Gupt / Bhai Duj', '-', '31 Oct', '28 Oct-06 Nov', '-'],
    ['Chath', '04-05 Nov', '04-05 Nov', '28 Oct-06 Nov', '-'],
    ['Kartik Purnima', '-', '-', '14 Nov', '-'],
    ['Christmas Holidays', '25 Dec', '25 Dec', '25-31 Dec', '20-31 Dec'],
];

$p2Restricted = [
    ['New Year\'s Day', '01 Jan'],
    ['Makar Sankranti', '15 Jan'],
    ['K Thakur Jayanti', '24 Jan'],
    ['Last Friday of Ramjan', '05 Mar'],
    ['Eid-Ul-Fitre (Eid)', '11 Mar'],
    ['Holikadan', '22 Mar'],
    ['Eid-Ul-Joha', '18 May'],
    ['Muharram', '17 Jun'],
    ['AnugrahNSinha Jayanti', '18 Jun'],
    ['Last Monday of Saravan', '16 Aug'],
    ['Raksha Bandahan', '17 Aug'],
    ['Hartalika Tij Vart', '03 Sep'],
    ['Anant Chaturdashi', '14 Sep'],
    ['Vishwakarma Puja', '17 Sep'],
    ['Jitputrika Vrat', '23 Sep'],
    ['Durga Puja (Kalash)', '01 Oct'],
    ['Durga Puja (Ekadsi)', '10 Oct'],
    ['Jai P. Narayan Jayanti', '11 Oct'],
    ['Sri KrishnaSingh Jayanti', '21 Oct'],
    ['Chhath Puja (Kharna)', '03 Nov'],
    ['Dr. Rajendra P Jayanti', '03 Dec'],
    ['Christmas Eve', '24 Dec'],
];

function renderOldStyleHeader(string $yearBadge = '2027'): string {
    return '
    <div class="top-header">
        <div class="brand-left">
            <a href="./" style="display:inline-flex; align-items:center; text-decoration:none;">
                <img src="assets/images/logo-circle.png" alt="MyAdvocate Logo" class="site-logo-img">
            </a>
        </div>
        <div class="header-center">
            <div class="happy-ny">Happy New Year ' . $yearBadge . '</div>
            <div class="adv-team">Raj Kishore Singh \'Advocate\' and Team</div>
            <div class="adv-addr">Office: Umanagar, Chapra, District - Saran, Bihar 841301 [INDIA]</div>
            <div class="adv-contact">help@myadv.in &nbsp;|&nbsp; +91 9931 25 2117 &nbsp;|&nbsp; www.myadv.in</div>
        </div>
        <div class="brand-right">
            <div class="year-3d">' . $yearBadge . '</div>
        </div>
    </div>';
}

function renderOldStyleFooter(): string {
    return '
    <div class="bottom-footer">
        <div class="flourish-left">
            <img src="assets/images/calendar/flourish-left.jpg" alt="" class="flourish-img">
        </div>
        <div class="offerplant-box">
            <div class="op-row">
                <img src="assets/images/calendar/offerplant-logo.png" alt="OfferPlant" class="op-logo-img">
                <div class="op-details">
                    <div class="op-name">OfferPlant Technologies Private Limited</div>
                    <div class="op-contact">ask@offerplant.com | +91 9431426600 | www.offerplant.com</div>
                </div>
            </div>
            <div class="op-services">Contact For : Website Designing | App Development | Digital Promotion | Software Development</div>
        </div>
        <div class="flourish-right">
            <img src="assets/images/calendar/flourish-right.jpg" alt="" class="flourish-img">
        </div>
    </div>';
}
?>
<!DOCTYPE html>
<html lang="hi">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Court Calendar 2027 - MyAdv India</title>
<link rel="icon" type="image/x-icon" href="assets/images/favicon.ico">
<style>
@page {
    size: A4 portrait;
    margin: 4mm;
}
* {
    box-sizing: border-box;
    margin: 0;
    padding: 0;
}
body {
    font-family: 'Calibri', 'Nirmala UI', 'Mangal', 'Segoe UI', Arial, sans-serif;
    color: #111827;
    background: #e2e8f0;
    -webkit-print-color-adjust: exact !important;
    print-color-adjust: exact !important;
}

/* Screen Toolbar */
.screen-toolbar {
    position: sticky;
    top: 0;
    z-index: 100;
    background: #0f172a;
    color: #ffffff;
    padding: 8px 18px;
    display: flex;
    align-items: center;
    justify-content: space-between;
    flex-wrap: wrap;
    gap: 10px;
    box-shadow: 0 4px 12px rgba(0,0,0,0.2);
}
.screen-toolbar-title {
    display: flex;
    align-items: center;
    gap: 10px;
    font-weight: 700;
    font-size: 14px;
}
.screen-toolbar-title img {
    height: 28px;
    width: 28px;
    border-radius: 50%;
    background: #fff;
}
.screen-toolbar-actions {
    display: flex;
    gap: 8px;
    flex-wrap: wrap;
}
.tb-btn {
    padding: 6px 13px;
    border-radius: 6px;
    font-size: 12.5px;
    font-weight: 700;
    text-decoration: none;
    cursor: pointer;
    border: none;
    display: inline-flex;
    align-items: center;
    gap: 6px;
}
.tb-btn-primary { background: #dc2626; color: #fff; }
.tb-btn-gold { background: #f59e0b; color: #111827; }
.tb-btn-outline { background: rgba(255,255,255,0.12); color: #fff; border: 1px solid rgba(255,255,255,0.25); }

.pages-wrapper {
    padding: 14px 10px;
    display: flex;
    flex-direction: column;
    align-items: center;
    gap: 16px;
}

.page {
    width: 202mm;
    height: 289mm;
    background: #ffffff;
    box-shadow: 0 10px 30px rgba(0,0,0,0.18);
    display: flex;
    flex-direction: column;
    justify-content: space-between;
    page-break-after: always;
    overflow: hidden;
    padding: 2.5mm 3mm;
}
.page:last-child {
    page-break-after: auto;
}

@media print {
    body { background: #ffffff !important; }
    .no-print { display: none !important; }
    .pages-wrapper { padding: 0 !important; gap: 0 !important; display: block !important; }
    .page {
        box-shadow: none !important;
        margin: 0 auto !important;
        padding: 1mm 1.5mm !important;
    }
}

/* Header */
.top-header {
    display: flex;
    align-items: center;
    justify-content: space-between;
    margin-bottom: 1.5mm;
    padding: 0 1mm;
}
.brand-left {
    width: 34mm;
    display: flex;
    align-items: center;
}
.site-logo-img {
    height: 17mm;
    width: auto;
    object-fit: contain;
}
.header-center {
    text-align: center;
    flex: 1;
}
.happy-ny {
    font-size: 16pt;
    font-weight: 900;
    color: #7f1d1d;
    line-height: 1.05;
}
.adv-team {
    font-size: 11pt;
    font-weight: 800;
    color: #b91c1c;
    margin-top: 0.3mm;
}
.adv-addr {
    font-size: 7.6pt;
    font-weight: 600;
    color: #111827;
    margin-top: 0.2mm;
}
.adv-contact {
    font-size: 8.5pt;
    font-weight: 800;
    color: #15803d;
    margin-top: 0.2mm;
}
.brand-right {
    width: 34mm;
    text-align: right;
}
.year-3d {
    font-family: 'Segoe UI', Arial, sans-serif;
    font-size: 26pt;
    font-weight: 900;
    background: linear-gradient(180deg, #f87171 0%, #dc2626 55%, #991b1b 100%);
    -webkit-background-clip: text;
    -webkit-text-fill-color: transparent;
    -webkit-text-stroke: 0.6px #7f1d1d;
    filter: drop-shadow(1.5px 1.5px 0px rgba(127, 29, 29, 0.35));
    letter-spacing: 0.5px;
    line-height: 1;
}

/* Main 3-Column Body */
.main-body {
    display: flex;
    gap: 2.5mm;
    flex: 1;
    min-height: 0;
}
.col-months {
    width: 44.5mm;
    display: flex;
    flex-direction: column;
    justify-content: space-between;
}
.col-center {
    flex: 1;
    display: flex;
    flex-direction: column;
    justify-content: space-between;
    min-width: 0;
}

/* Month Boxes - Tight & Balanced */
.month-box {
    border: 0.5px solid #cbd5e1;
    border-radius: 2px;
    overflow: hidden;
    background: #fff;
}
.page-1 .month-header {
    background: linear-gradient(90deg, #991b1b, #dc2626);
    color: #ffffff;
}
.page-2 .month-header {
    background: linear-gradient(90deg, #0f766e, #0d9488);
    color: #ffffff;
}
.month-header {
    text-align: center;
    font-size: 9pt;
    font-weight: 800;
    padding: 0.55mm 0;
    letter-spacing: 0.3px;
}
.cal-grid {
    width: 100%;
    border-collapse: collapse;
    table-layout: fixed;
    font-size: 8pt;
    font-weight: 700;
}
.cal-grid th {
    text-align: center;
    padding: 0.5mm 0;
    border-bottom: 0.6px solid #cbd5e1;
    color: #1e293b;
    font-size: 7.4pt;
    font-weight: 800;
    background: #f8fafc;
}
.cal-grid td {
    text-align: center;
    padding: 0.55mm 0;
    color: #111827;
}
.cal-grid td.red-day {
    color: #dc2626;
    font-weight: 800;
}

/* Center Banner */
.page-1 .title-banner {
    background: linear-gradient(90deg, #0f766e, #0d9488);
    color: #ffffff;
}
.page-2 .title-banner {
    background: linear-gradient(90deg, #991b1b, #dc2626);
    color: #ffffff;
}
.title-banner {
    text-align: center;
    font-weight: 800;
    font-size: 11.2pt;
    padding: 1.1mm 2mm;
    border-radius: 2px;
}
.subtitle-one-line {
    text-align: center;
    font-size: 5.75pt;
    font-weight: 700;
    color: #0f766e;
    white-space: nowrap;
    margin-top: 0.45mm;
    letter-spacing: -0.1px;
}

/* Promo & QR Strip (Page 1) */
.promo-strip {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 2mm;
    padding: 0.8mm 1mm;
}
.app-phone-img {
    height: 33mm;
    width: auto;
    object-fit: contain;
    flex-shrink: 0;
    border: 1.5px solid #1e293b;
    border-radius: 4px;
    background: #ffffff;
}
.promo-mid {
    flex: 1;
    font-size: 6.9pt;
    line-height: 1.3;
}
.promo-mid-title {
    font-weight: 800;
    color: #111827;
    text-decoration: underline;
    margin-bottom: 0.4mm;
}
.promo-urls {
    font-weight: 800;
    color: #0f172a;
    font-size: 6.9pt;
    margin-top: 0.4mm;
}
.social-row {
    display: flex;
    align-items: center;
    gap: 1.5mm;
    margin-top: 0.8mm;
}
.gplay-img {
    height: 6.2mm;
    width: auto;
    object-fit: contain;
}
.social-strip-img {
    height: 5.8mm;
    width: auto;
    object-fit: contain;
}
.qr-box {
    text-align: center;
    width: 18mm;
    flex-shrink: 0;
}
.qr-box img {
    width: 16mm;
    height: 16mm;
    display: block;
    margin: 0 auto;
}
.qr-label {
    font-size: 6pt;
    font-weight: 800;
    color: #111827;
    line-height: 1.1;
    margin-bottom: 0.4mm;
}

/* Page 1 Holiday 2-Column List */
.p1-holidays {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 2.5mm;
    font-size: 7pt;
    line-height: 1.32;
    background: #f8fafc;
    border: 0.7px solid #cbd5e1;
    border-radius: 3px;
    padding: 1.8mm 2mm;
}
.p1-hol-row {
    display: flex;
    gap: 1.2mm;
    margin-bottom: 0.85mm;
    align-items: flex-start;
}
.p1-date {
    width: 19mm;
    flex-shrink: 0;
    font-weight: 800;
    color: #991b1b;
}
.p1-name {
    flex: 1;
    color: #111827;
    font-weight: 600;
}

/* Notes & Boxes */
.note-box {
    border: 0.8px solid #991b1b;
    border-radius: 2px;
    padding: 0.9mm 1.5mm;
    font-size: 6.45pt;
    line-height: 1.28;
    background: #fff;
}
.caseos-bar {
    border: 0.8px solid #fca5a5;
    border-radius: 3px;
    padding: 0.7mm 2mm;
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 2.5mm;
    font-size: 7.2pt;
    font-weight: 700;
    color: #0f172a;
    background: linear-gradient(90deg, #fff5f5 0%, #fef2f2 100%);
}
.caseos-logo-img {
    height: 4.8mm;
    width: auto;
    object-fit: contain;
}
.restricted-p1 {
    border: 0.8px solid #0f766e;
    border-radius: 2px;
    padding: 0.9mm 1.5mm;
    font-size: 6.35pt;
    line-height: 1.28;
    background: #f0fdfa;
}
.websites-box {
    font-size: 6.5pt;
    line-height: 1.28;
    padding: 0.3mm 0.5mm;
}
.websites-title {
    text-align: center;
    font-weight: 800;
    font-size: 7.2pt;
    color: #111827;
}
.websites-grid {
    display: flex;
    justify-content: space-between;
}
.gov-note {
    border-bottom: 1px dashed #334155;
    font-weight: 800;
    font-size: 6.5pt;
    text-align: center;
    padding-bottom: 0.4mm;
}

/* Page 2 Comparison Table */
.p2-table {
    width: 100%;
    border-collapse: collapse;
    font-size: 6.2pt;
    line-height: 1.15;
}
.p2-table th {
    background: #991b1b;
    color: #ffffff;
    padding: 0.55mm 1mm;
    text-align: left;
    font-weight: 800;
    font-size: 6.4pt;
}
.p2-table td {
    padding: 0.36mm 1mm;
    border-bottom: 0.4px solid #e2e8f0;
    font-weight: 600;
    color: #111827;
}
.p2-table tr:nth-child(even) td {
    background: #f8fafc;
}

/* Page 2 Mid Banner */
.p2-social-bar {
    display: flex;
    align-items: center;
    justify-content: space-between;
    padding: 0.6mm 1.5mm;
    border: 0.7px solid #cbd5e1;
    border-radius: 3px;
    background: #f8fafc;
}
.p2-reg-bar {
    background: #fef2f2;
    border: 0.6px solid #fecaca;
    color: #991b1b;
    text-align: center;
    font-size: 7pt;
    font-weight: 800;
    padding: 0.5mm;
    border-radius: 2px;
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 1.5mm;
}
.inline-icon {
    height: 3.6mm;
    width: auto;
    vertical-align: middle;
}

/* Page 2 Restricted Holidays */
.p2-restricted-box {
    border: 0.8px solid #1e293b;
    padding: 0.75mm 1.3mm;
    font-size: 5.95pt;
    line-height: 1.2;
}
.p2-restricted-title {
    font-weight: 800;
    color: #991b1b;
    font-size: 6.5pt;
    margin-bottom: 0.4mm;
}
.p2-restricted-grid {
    display: grid;
    grid-template-columns: repeat(3, 1fr);
    gap: 0.25mm 2mm;
}
.p2-res-item {
    display: flex;
    justify-content: space-between;
}
.p2-cyber {
    font-weight: 800;
    color: #b91c1c;
    text-align: right;
}

/* Security Tips */
.security-box {
    border: 0.8px solid #1e293b;
    padding: 0.75mm 1.3mm;
    font-size: 5.95pt;
    line-height: 1.2;
}
.security-title {
    text-align: center;
    font-weight: 800;
    font-size: 6.6pt;
    margin-bottom: 0.35mm;
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 1mm;
}
.p2-notes {
    font-size: 5.95pt;
    line-height: 1.2;
    color: #1e293b;
}

/* Bottom Footer */
.bottom-footer {
    display: flex;
    align-items: center;
    justify-content: space-between;
    margin-top: 1mm;
    padding-top: 0.5mm;
}
.flourish-img {
    height: 10mm;
    width: auto;
    object-fit: contain;
}
.offerplant-box {
    border: 0.8px solid #1e293b;
    border-radius: 2px;
    padding: 0.6mm 2.5mm;
    text-align: center;
    background: #ffffff;
}
.op-row {
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 2mm;
}
.op-logo-img {
    height: 8.5mm;
    width: auto;
    object-fit: contain;
}
.op-name {
    font-size: 9pt;
    font-weight: 900;
    color: #b91c1c;
}
.op-contact {
    font-size: 6.5pt;
    font-weight: 700;
    color: #111827;
}
.op-services {
    font-size: 6.2pt;
    font-weight: 700;
    color: #1e293b;
    border-top: 0.5px solid #cbd5e1;
    margin-top: 0.3mm;
    padding-top: 0.25mm;
}
</style>
</head>
<body>

<div class="screen-toolbar no-print">
    <div class="screen-toolbar-title">
        <img src="assets/images/logo-circle.png" alt="MyAdv">
        <span>Court Calendar 2027 — Classic 2-Page PDF Wall Style</span>
    </div>
    <div class="screen-toolbar-actions">
        <button type="button" class="tb-btn tb-btn-gold" onclick="window.print()">&#128424; Print / Save PDF</button>
        <a href="2027.pdf" target="_blank" class="tb-btn tb-btn-primary">&#128196; Download 2027.pdf</a>
        <a href="calander-2027.php" class="tb-btn tb-btn-outline">&#128197; Interactive View</a>
        <a href="calendars.php" class="tb-btn tb-btn-outline">&larr; All Calendars</a>
    </div>
</div>

<div class="pages-wrapper">
    <!-- ==================== PAGE 1: CIVIL COURT (HINDI) ==================== -->
    <div class="page page-1">
        <?= renderOldStyleHeader('2027') ?>

        <div class="main-body">
            <div class="col-months">
                <?php for ($m = 1; $m <= 6; $m++): ?>
                    <?= renderOldStyleMonthGrid($year, $m, $page1Holidays[$m], true) ?>
                <?php endfor; ?>
            </div>

            <div class="col-center">
                <div>
                    <div class="title-banner">वर्ष 2027 में मनायी जाने वाली व्यवहार न्यायालय की छुट्टियाँ</div>
                    <div class="subtitle-one-line">(सन 1887 ई० के अधिनियम की धारा 15 द्वारा प्रदत्त शक्तियों के अन्तर्गत उच्च न्यायालय, पटना द्वारा निर्धारित)</div>
                </div>

                <div class="promo-strip">
                    <img src="assets/images/calendar/app-phone.jpg" alt="MyAdv India App" class="app-phone-img">
                    <div class="promo-mid">
                        <div class="promo-mid-title">Scan QR code to download MyAdv India App</div>
                        <div>&#9679; Search Advocates, State Bar Council</div>
                        <div>&#9679; Show Display Board, Case Status</div>
                        <div>&#9679; Download FIR, Acts, Rules, Notice etc.</div>
                        <div class="promo-urls">www.myadv.in | www.olaw.in | www.advocateindex.com</div>
                        <div class="social-row">
                            <img src="assets/images/calendar/google-play.png" alt="Google Play" class="gplay-img">
                            <img src="assets/images/calendar/social-icons.png" alt="Social" class="social-strip-img">
                        </div>
                    </div>
                    <div class="qr-box">
                        <div class="qr-label">Follow Us<br>@MyAdvocateAI</div>
                        <img src="assets/images/calendar/qr-myadv.png" alt="QR Code">
                    </div>
                </div>

                <div class="p1-holidays">
                    <div>
                        <?php foreach ($p1Col1 as $item): ?>
                            <div class="p1-hol-row">
                                <span class="p1-date"><?= $item[0] ?></span>
                                <span class="p1-name"><?= $item[1] ?></span>
                            </div>
                        <?php endforeach; ?>
                    </div>
                    <div>
                        <?php foreach ($p1Col2 as $item): ?>
                            <div class="p1-hol-row">
                                <span class="p1-date"><?= $item[0] ?></span>
                                <span class="p1-name"><?= $item[1] ?></span>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>

                <div class="note-box">
                    <strong>नोट - *</strong> चन्द्रमा के दृष्टिगोचर होने के अनुसार प्रधान जिला एवं सत्र न्यायाधीश तिथि में परिवर्तन कर सकते हैं। फलस्वरूप, कार्य-दिवस की हानि होने पर किसी अन्य अवकाश या माह के दूसरे शनिवार को कार्य-दिवस घोषित किया जा सकता है।<br>
                    <strong>1.</strong> लाल रंग रविवार, महीने के दूसरे शनिवार एवं अन्य छुट्टियों के द्योतक हैं।<br>
                    <strong>2.</strong> 15 जनवरी (पटना सिटी), 20 फरवरी, 23 अप्रैल, 14 मई, 13 नवम्बर (द्वितीय शनिवार) एवं 03 दिसम्बर क्षेत्रीय छुट्टियाँ हैं। जिस कारण इन्हें (13 नवम्बर को छोड़कर) लाल रंग से नहीं दर्शाया गया है।
                </div>

                <div class="caseos-bar">
                    <img src="assets/images/calendar/caseos-logo.png" alt="CaseOS" class="caseos-logo-img">
                    <span>| &nbsp;For Advocates &nbsp;|&nbsp; Case Management System &nbsp;|&nbsp; <strong>https://caseos.olaw.in</strong></span>
                </div>

                <div class="restricted-p1">
                    <strong>प्रतिबंधित छुट्टियाँ -</strong> गुरु गोविन्द सिंह जयंती (15 जनवरी), रमजान का अंतिम जुमा* (05 मार्च), ईस्टर मंडे (29 मार्च), ईद-उल-जोहा* (त्योहार का अगला दिन) (18 मई), मुहर्रम* (त्योहार के पूर्व का दिन) (15 जून), रक्षाबंधन (17 अगस्त) और महालया (29 सितम्बर)। उपरोक्त प्रतिबंधित अवकाशों में से पूरे वर्ष में किन्हीं दो अवकाशों का (अधिकतम दो) उपयोग किया जा सकता है। कर्मियों को पूर्वानुमोदन लेना होगा और ऐसा अनुमोदन सामान्यतः आकस्मिक अवकाश की स्वीकृति के लिए सक्षम पदाधिकारी द्वारा दिया जा सकेगा। सरकारी कामकाज की आवश्यकताओं को ध्यान में रखकर ऐसे अवकाश की मंजूरी दी जा सकेगी।
                </div>

                <div class="websites-box">
                    <div class="websites-title">Important Website for Advocates</div>
                    <div class="websites-grid">
                        <span><strong>Supreme Court of India:</strong> https://sci.gov.in</span>
                        <span><strong>Patna High Court:</strong> https://patnahighcourt.gov.in</span>
                    </div>
                    <div class="websites-grid">
                        <span><strong>All India eCourts:</strong> https://ecourts.gov.in</span>
                        <span></span>
                    </div>
                    <div class="gov-note">Any website ending with gov.in or nic.in is controlled by government</div>
                </div>
            </div>

            <div class="col-months">
                <?php for ($m = 7; $m <= 12; $m++): ?>
                    <?= renderOldStyleMonthGrid($year, $m, $page1Holidays[$m], true) ?>
                <?php endfor; ?>
            </div>
        </div>

        <?= renderOldStyleFooter() ?>
    </div>

    <!-- ==================== PAGE 2: COMPARISON TABLE (ENGLISH) ==================== -->
    <div class="page page-2">
        <?= renderOldStyleHeader('2027') ?>

        <div class="main-body">
            <div class="col-months">
                <?php for ($m = 1; $m <= 6; $m++): ?>
                    <?= renderOldStyleMonthGrid($year, $m, $page2Holidays[$m], false) ?>
                <?php endfor; ?>
            </div>

            <div class="col-center">
                <div class="title-banner" style="font-size: 9.8pt;">Holidays of NI Act, Govt. of Bihar, Patna High Court and SCI of 2027</div>

                <table class="p2-table">
                    <thead>
                        <tr>
                            <th style="width: 38%;">Holiday</th>
                            <th style="width: 14%;">NI Act</th>
                            <th style="width: 14%;">State Govt</th>
                            <th style="width: 17%;">PHC</th>
                            <th style="width: 17%;">SCI</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($p2TableRows as $r): ?>
                            <tr>
                                <td><?= htmlspecialchars($r[0]) ?></td>
                                <td><?= htmlspecialchars($r[1]) ?></td>
                                <td><?= htmlspecialchars($r[2]) ?></td>
                                <td><?= htmlspecialchars($r[3]) ?></td>
                                <td><?= htmlspecialchars($r[4]) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>

                <div class="p2-social-bar">
                    <strong style="font-size: 8pt; color: #0f172a;">@MyAdvocateAI</strong>
                    <img src="assets/images/calendar/google-play.png" alt="Google Play" class="gplay-img">
                    <img src="assets/images/calendar/social-icons.png" alt="Social" class="social-strip-img">
                </div>

                <div class="p2-reg-bar">
                    <img src="assets/images/calendar/finger-icon.png" alt="" class="inline-icon">
                    <span>1.7 लाख से ज्यादा अधिवक्ता https://myadv.in पर पंजीकृत हैं, अपना नाम अभी दर्ज करें।</span>
                </div>

                <div class="p2-restricted-box">
                    <div class="p2-restricted-title">Restricted Holidays (For State Govt. of Bihar Employees — Max 3 in 2027)</div>
                    <div class="p2-restricted-grid">
                        <?php foreach ($p2Restricted as $rh): ?>
                            <div class="p2-res-item">
                                <span><?= htmlspecialchars($rh[0]) ?></span>
                                <strong><?= htmlspecialchars($rh[1]) ?></strong>
                            </div>
                        <?php endforeach; ?>
                        <div class="p2-cyber">Cyber Crime Helpline – 1903</div>
                    </div>
                </div>

                <div class="caseos-bar">
                    <img src="assets/images/calendar/caseos-logo.png" alt="CaseOS" class="caseos-logo-img">
                    <span>| &nbsp;For Advocates &nbsp;|&nbsp; Case Management System &nbsp;|&nbsp; <strong>https://caseos.olaw.in</strong></span>
                </div>

                <div class="security-box">
                    <div class="security-title">
                        <img src="assets/images/calendar/lock-icon.png" alt="" class="inline-icon">
                        <span>Security Tips by OfferPlant</span>
                    </div>
                    <div><strong>Never share your OTP, CVV, ATM PIN, UPI PIN, internet banking username, or passwords with anyone.</strong></div>
                    <div><strong>Always update your financial and banking applications before making any payment.</strong></div>
                    <div><strong>Pay only on secure websites that start with https:// and show a lock icon in the address bar.</strong></div>
                    <div>As per guidelines, the bank must resolve your complaint within 90 days from the date of receipt.</div>
                    <div>No bank, wallet, or Reserve Bank of India official ever asks for OTP or PIN on phone/WhatsApp/SMS.</div>
                    <div>For more details, visit the official website of Reserve Bank of India: https://rbi.org.in</div>
                </div>

                <div class="p2-notes">
                    <strong>Note: - 1.</strong> The Honourable Patna High Court (PHC), Honourable Supreme Court of India (SCI) holiday description available on official websites.<br>
                    <strong>2.</strong> All Sunday, NI Act &amp; Govt. of Bihar holiday shown in red colour. Holiday shown here according to Gazette Notification of Govt. of Bihar No – 3/H-01/2026 GA 19063 dated 15.10.2026.<br>
                    <strong>3.</strong> 1 April 2027 is bank yearly holiday not shown in red colour. &nbsp;<strong>4.</strong> * Muslim festivals holiday date may change according to movement of moon.
                </div>
            </div>

            <div class="col-months">
                <?php for ($m = 7; $m <= 12; $m++): ?>
                    <?= renderOldStyleMonthGrid($year, $m, $page2Holidays[$m], false) ?>
                <?php endfor; ?>
            </div>
        </div>

        <?= renderOldStyleFooter() ?>
    </div>
</div>

</body>
</html>
