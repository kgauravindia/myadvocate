<?php
// calander-2027.php - Interactive 2027 Court & Holiday Calendar (Bihar Civil Court, Patna High Court, SCI, NI Act & Govt. of Bihar)
require_once __DIR__ . '/config/app.php';

$pageTitle = "Court Calendar 2027 - Bihar Civil Court, Patna High Court, SCI & Govt. of Bihar";
$pageDescription = "Interactive 2027 holiday calendar for Bihar Civil Courts, Patna High Court, Supreme Court of India, NI Act 1881, and Government of Bihar.";

$year = 2027;

function cal2027SecondSaturday(int $year, int $month): int {
    $firstDayW = (int)date('w', mktime(0, 0, 0, $month, 1, $year));
    $firstSat = 1 + ((6 - $firstDayW + 7) % 7);
    return $firstSat + 7;
}

// Civil Court 2027 Holiday Map (month => [day => label])
$civilGeneralHolidays = [
    1  => [1 => 'नववर्ष दिवस (New Year\'s Day)', 14 => 'मकर संक्रान्ति (Makar Sankranti)', 24 => 'शबे-बरात* (Shab-e-Barat)', 26 => 'गणतन्त्र दिवस (Republic Day)'],
    2  => [11 => 'वसन्त पंचमी (Vasant Panchami)'],
    3  => [6 => 'महाशिवरात्रि (Mahashivratri)', 9 => 'ईद-उल-फितर* (Id-ul-Fitr)', 10 => 'ईद-उल-फितर* (Id-ul-Fitr)', 11 => 'ईद-उल-फितर* (Id-ul-Fitr)', 22 => 'होली (Holi)', 23 => 'होली (Holi)', 24 => 'होली (Holi)', 26 => 'गुड फ्राइडे (Good Friday)'],
    4  => [14 => 'चैत्र संक्रान्ति / डॉ० अम्बेडकर जयंती', 15 => 'श्री रामनवमी (Ram Navami)', 19 => 'महावीर जयंती (Mahavir Jayanti)'],
    5  => [17 => 'ईद-उल-जोहा* (Bakrid)', 20 => 'भगवान बुद्ध जन्म दिवस (Buddha Purnima)'],
    6  => [16 => 'मुहर्रम* (Muharram)'],
    7  => [25 => 'चेहल्लुम* (Chehallum)'],
    8  => [15 => 'स्वतंत्रता दिवस / फातिहा दवाज दहुम*', 25 => 'श्री कृष्ण जन्माष्टमी (Janmashtami)'],
    9  => [14 => 'अनन्त चतुर्दशी (Anant Chaturdashi)'],
    10 => [
        1 => 'कलश स्थापना', 2 => 'महात्मा गाँधी जयंती',
        5 => 'दुर्गा पूजा', 6 => 'दुर्गा पूजा', 7 => 'दुर्गा पूजा', 8 => 'दुर्गा पूजा',
        9 => 'दुर्गा पूजा', 10 => 'दुर्गा पूजा', 11 => 'दुर्गा पूजा', 12 => 'दुर्गा पूजा',
        13 => 'दुर्गा पूजा', 14 => 'दुर्गा पूजा', 15 => 'दुर्गा पूजा / लक्ष्मी पूजा',
        29 => 'दीपावली (Diwali)', 30 => 'दीपावली अवकाश', 31 => 'दवात पूजा / भाई दूज'
    ],
    11 => [1 => 'दीपावली / छठ अवकाश', 2 => 'दीपावली / छठ अवकाश', 3 => 'छठ (खरना)', 4 => 'छठ पूजा', 5 => 'छठ पूजा', 14 => 'कार्तिक पूर्णिमा'],
    12 => [25 => 'क्रिसमस अवकाश', 26 => 'क्रिसमस अवकाश', 27 => 'क्रिसमस अवकाश', 28 => 'क्रिसमस अवकाश', 29 => 'क्रिसमस अवकाश', 30 => 'क्रिसमस अवकाश', 31 => 'क्रिसमस अवकाश'],
];

// Regional Civil Court Holidays (not marked red unless Sunday / 2nd Saturday)
$civilRegionalHolidays = [
    1  => [15 => 'गुरू गोविन्द सिंह जयंती (केवल पटना सिटी / बाँका मकर संक्रान्ति)'],
    2  => [20 => 'माघी पूर्णिमा (पूर्णियाँ, कटिहार, अररिया, किशनगंज)'],
    4  => [23 => 'वीर कुंवर सिंह जयंती (भोजपुर, बक्सर, रोहतास, कैमूर)'],
    5  => [14 => 'जानकी नवमी (सीतामढ़ी एवं शिवहर)'],
    11 => [13 => 'कार्तिक पूर्णिमा (वैशाली - माह का दूसरा शनिवार)'],
    12 => [3 => 'विवाह पंचमी (सीतामढ़ी एवं शिवहर)'],
];

// NI Act & Bihar Govt 2027 Holiday Map (month => [day => label])
$govtHolidays = [
    1  => [15 => 'Guru Gobind Singh Jayanti', 24 => 'Shab-e-Barat*', 26 => 'Republic Day (NI Act)'],
    2  => [11 => 'Vasant Panchami', 20 => 'Sant Ravidas Jayanti'],
    3  => [6 => 'Maha Shivaratri', 10 => 'Id-ul-Fitr* (NI Act)', 22 => 'Bihar Diwas (NI Act)', 23 => 'Holi (NI Act)', 24 => 'Holi (NI Act)', 26 => 'Good Friday (NI Act)'],
    4  => [14 => 'Samrat Ashok Ashtami / Ambedkar Jayanti (NI Act)', 15 => 'Ram Navami (NI Act)', 19 => 'Mahavir Jayanti (NI Act)', 23 => 'Veer Kunwar Singh Jayanti'],
    5  => [1 => 'May Day (NI Act)', 14 => 'Janaki Navami', 17 => 'Id-ul-Zuha* (NI Act)', 20 => 'Buddha Purnima (NI Act)'],
    6  => [16 => 'Muharram* (NI Act)', 18 => 'Kabir Jayanti'],
    7  => [25 => 'Chehallum*'],
    8  => [15 => 'Independence Day / Hazrat Md. Birthday* (NI Act)', 25 => 'Janmashtami (NI Act)'],
    9  => [],
    10 => [2 => 'Mahatma Gandhi Jayanti (NI Act)', 6 => 'Durga Puja (Saptami)', 7 => 'Durga Puja (Ashtami - NI Act)', 8 => 'Durga Puja (Navami - NI Act)', 9 => 'Durga Puja (Dashami - NI Act)', 29 => 'Diwali (NI Act)', 31 => 'Chitragupta Puja / Bhai Dooj'],
    11 => [4 => 'Chhath Puja (NI Act)', 5 => 'Chhath Puja (NI Act)'],
    12 => [25 => 'Christmas Day (NI Act)'],
];

function renderCal2027Month(int $year, int $month, array $redMap, array $regionalMap, bool $markSecondSat): string {
    $monthName = date('F', mktime(0, 0, 0, $month, 1, $year));
    $daysInMonth = (int)date('t', mktime(0, 0, 0, $month, 1, $year));
    $firstW = (int)date('w', mktime(0, 0, 0, $month, 1, $year));
    $secondSat = $markSecondSat ? cal2027SecondSaturday($year, $month) : -1;

    $html = '<div class="cal27-month-card">';
    $html .= '<div class="cal27-month-title">' . $monthName . ' 2027</div>';
    $html .= '<table class="cal27-grid"><thead><tr>';
    foreach (['Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat'] as $idx => $dh) {
        $cls = ($idx === 0) ? ' class="sun-col"' : '';
        $html .= '<th' . $cls . '>' . $dh . '</th>';
    }
    $html .= '</tr></thead><tbody><tr>';

    for ($i = 0; $i < $firstW; $i++) {
        $html .= '<td class="empty-cell"></td>';
    }

    $col = $firstW;
    for ($d = 1; $d <= $daysInMonth; $d++) {
        $isSun = ($col === 0);
        $isSecondSat = ($d === $secondSat);
        $holidayTitle = $redMap[$d] ?? '';
        $regTitle = $regionalMap[$d] ?? '';

        $classes = [];
        $titles = [];
        if ($isSun) {
            $classes[] = 'is-red';
            $titles[] = 'Sunday';
        }
        if ($isSecondSat) {
            $classes[] = 'is-red';
            $titles[] = 'Second Saturday';
        }
        if ($holidayTitle !== '') {
            $classes[] = 'is-red';
            $titles[] = $holidayTitle;
        }
        if ($regTitle !== '') {
            $classes[] = 'is-regional';
            $titles[] = 'Regional: ' . $regTitle;
        }
        // Special note for April 1 Bank Holiday in Govt view
        if (!$markSecondSat && $month === 4 && $d === 1) {
            $classes[] = 'is-bank';
            $titles[] = 'Annual Bank Account Closing Holiday (Not a general public holiday)';
        }

        $clsAttr = !empty($classes) ? ' class="' . implode(' ', array_unique($classes)) . '"' : '';
        $titleAttr = !empty($titles) ? ' title="' . sanitize(implode(' | ', $titles)) . '"' : '';
        $html .= '<td' . $clsAttr . $titleAttr . '><span>' . $d . '</span></td>';

        $col++;
        if ($col === 7 && $d < $daysInMonth) {
            $html .= '</tr><tr>';
            $col = 0;
        }
    }

    if ($col > 0 && $col < 7) {
        for ($i = $col; $i < 7; $i++) {
            $html .= '<td class="empty-cell"></td>';
        }
    }
    $html .= '</tr></tbody></table></div>';
    return $html;
}

$civilListRows = [
    ['01 जनवरी 2027', 'शुक्रवार', 'नववर्ष दिवस', 'सामान्य अवकाश'],
    ['14 जनवरी 2027', 'गुरुवार', 'मकर संक्रान्ति (बाँका में 15 जनवरी को भी पूर्ण अवकाश)', 'सामान्य अवकाश'],
    ['15 जनवरी 2027', 'शुक्रवार', 'गुरू गोविन्द सिंह जयंती (केवल पटना सिटी व्यवहार न्यायालय)', 'क्षेत्रीय अवकाश'],
    ['24 जनवरी 2027', 'रविवार', 'शबे-बरात*', 'सामान्य अवकाश'],
    ['26 जनवरी 2027', 'मंगलवार', 'गणतन्त्र दिवस', 'सामान्य अवकाश'],
    ['11 फरवरी 2027', 'गुरुवार', 'वसन्त पंचमी', 'सामान्य अवकाश'],
    ['20 फरवरी 2027', 'शनिवार', 'माघी पूर्णिमा (पूर्णियाँ, कटिहार, अररिया, किशनगंज)', 'क्षेत्रीय अवकाश'],
    ['06 मार्च 2027', 'शनिवार', 'महाशिवरात्रि', 'सामान्य अवकाश'],
    ['09 से 11 मार्च 2027', 'मंगल–गुरु', 'ईद-उल-फितर*', 'सामान्य अवकाश'],
    ['22 से 24 मार्च 2027', 'सोम–बुध', 'होली', 'सामान्य अवकाश'],
    ['26 मार्च 2027', 'शुक्रवार', 'गुड फ्राइडे', 'सामान्य अवकाश'],
    ['14 अप्रैल 2027', 'बुधवार', 'चैत्र संक्रान्ति / डा० भीमराव अम्बेडकर जयंती', 'सामान्य अवकाश'],
    ['15 अप्रैल 2027', 'गुरुवार', 'श्री रामनवमी', 'सामान्य अवकाश'],
    ['19 अप्रैल 2027', 'सोमवार', 'महावीर जयंती', 'सामान्य अवकाश'],
    ['23 अप्रैल 2027', 'शुक्रवार', 'वीर कुंवर सिंह जयंती (भोजपुर, बक्सर, रोहतास, कैमूर)', 'क्षेत्रीय अवकाश'],
    ['14 मई 2027', 'शुक्रवार', 'जानकी नवमी (केवल सीतामढ़ी एवं शिवहर)', 'क्षेत्रीय अवकाश'],
    ['17 मई 2027', 'सोमवार', 'ईद-उल-जोहा*', 'सामान्य अवकाश'],
    ['20 मई 2027', 'गुरुवार', 'भगवान बुद्ध जन्म दिवस', 'सामान्य अवकाश'],
    ['16 जून 2027', 'बुधवार', 'मुहर्रम*', 'सामान्य अवकाश'],
    ['25 जुलाई 2027', 'रविवार', 'चेहल्लुम*', 'सामान्य अवकाश'],
    ['15 अगस्त 2027', 'रविवार', 'स्वतंत्रता दिवस / फातिहा दवाज दहुम*', 'सामान्य अवकाश'],
    ['25 अगस्त 2027', 'बुधवार', 'श्री कृष्ण जन्माष्टमी', 'सामान्य अवकाश'],
    ['14 सितम्बर 2027', 'मंगलवार', 'अनन्त चतुर्दशी', 'सामान्य अवकाश'],
    ['01 अक्टूबर 2027', 'शुक्रवार', 'कलश स्थापना', 'सामान्य अवकाश'],
    ['02 अक्टूबर 2027', 'शनिवार', 'महात्मा गाँधी जयंती', 'सामान्य अवकाश'],
    ['05 से 15 अक्टूबर 2027', 'मंगल–शुक्र', 'दुर्गा पूजा एवं लक्ष्मी पूजा (15.10.2027) (जिला-वार अपवाद सहित)', 'सामान्य अवकाश'],
    ['29 अक्टू० से 05 नव०', 'शुक्र–शुक्र', 'दीपावली (29.10), दवात पूजा (31.10) एवं छठ (04.11)', 'सामान्य अवकाश'],
    ['14 नवम्बर 2027', 'रविवार', 'कार्तिक पूर्णिमा (वैशाली में 13 नव० दूसरा शनिवार भी अवकाश)', 'सामान्य अवकाश'],
    ['03 दिसम्बर 2027', 'शुक्रवार', 'विवाह पंचमी (केवल सीतामढ़ी एवं शिवहर)', 'क्षेत्रीय अवकाश'],
    ['25 से 31 दिसम्बर 2027', 'शनि–शुक्र', 'क्रिसमस अवकाश', 'सामान्य अवकाश'],
];

$comparisonRows = [
    ['New Year\'s Day', '—', '—', '01 Jan', '01 Jan'],
    ['Makar Sankranti / Pongal', '—', '—', '14 Jan', '14 Jan'],
    ['Guru Gobind Singh Jayanti', '—', '15 Jan', '15 Jan', '15 Jan'],
    ['Shab-e-Barat*', '—', '24 Jan', '—', '—'],
    ['Republic Day', '26 Jan', '26 Jan', '26 Jan', '26 Jan'],
    ['Vasant Panchami', '—', '11 Feb', '11 Feb', '—'],
    ['Local Holiday (PHC)', '—', '—', '12 Feb', '—'],
    ['Sant Ravidas Jayanti', '—', '20 Feb', '—', '—'],
    ['Maha Shivaratri', '—', '06 Mar', '06 Mar', '—'],
    ['Id-ul-Fitr*', '10 Mar', '10 Mar', '10–11 Mar', '10 Mar'],
    ['Local Holiday (PHC / SCI)', '—', '—', '12 Mar', '11 Mar'],
    ['Bihar Diwas', '22 Mar', '22 Mar', '—', '—'],
    ['Holi', '23–24 Mar', '23–24 Mar', '22–26 Mar', '22–27 Mar'],
    ['Good Friday', '26 Mar', '26 Mar', '—', '26 Mar*'],
    ['Annual Bank Account Closing', '01 Apr (Bank)', '—', '—', '—'],
    ['Samrat Ashok Ashtami / Chaitra Sankranti', '—', '14 Apr', '14 Apr', '—'],
    ['Dr. B.R. Ambedkar Jayanti', '14 Apr', '14 Apr', '14 Apr', '—'],
    ['Sri Ram Navami', '15 Apr', '15 Apr', '15 Apr', '15 Apr'],
    ['Local Holiday (SCI)', '—', '—', '—', '16 Apr'],
    ['Mahavir Jayanti', '19 Apr', '19 Apr', '—', '19 Apr'],
    ['Veer Kunwar Singh Jayanti', '—', '23 Apr', '—', '—'],
    ['May Day (Labour Day)', '01 May', '01 May', '—', '—'],
    ['Janaki Navami', '—', '14 May', '—', '—'],
    ['Id-ul-Zuha (Bakrid)*', '17 May', '17 May', '17–18 May', '17 May'],
    ['Buddha Purnima', '20 May', '20 May', '—', '20 May'],
    ['Annual Vacation / Partial Court Days', '—', '—', '24 May – 20 Jun', '31 May – 11 Jul'],
    ['Muharram*', '16 Jun', '16 Jun', '16 Jun', '16 Jun'],
    ['Kabir Jayanti', '—', '18 Jun', '—', '—'],
    ['Chehallum*', '—', '25 Jul', '—', '—'],
    ['Independence Day', '15 Aug', '15 Aug', '15 Aug', '— (Sun)'],
    ['Hazrat Md. Birthday / Fatiha Dwaz-Dahum*', '15 Aug', '15 Aug', '15 Aug', '— (Sun)'],
    ['Local Holiday (SCI)', '—', '—', '—', '16 Aug'],
    ['Raksha Bandhan', '—', '—', '17 Aug', '17 Aug'],
    ['Sri Krishna Janmashtami', '25 Aug', '25 Aug', '25 Aug', '25 Aug'],
    ['Ganesh Chaturthi', '—', '—', '04 Sep', '—'],
    ['Kalash Sthapana', '—', '—', '01 Oct', '—'],
    ['Mahatma Gandhi Jayanti', '02 Oct', '02 Oct', '02 Oct', '02 Oct'],
    ['Durga Puja (Saptami)', '—', '06 Oct', '04–11 Oct', '04–09 Oct'],
    ['Durga Puja (Ashtami – Dashami)', '07–09 Oct', '07–09 Oct', '04–11 Oct', '04–09 Oct'],
    ['Deepawali (Diwali)', '29 Oct', '29 Oct', '28 Oct – 06 Nov', '26–30 Oct'],
    ['Chitragupta Puja / Bhai Dooj', '—', '31 Oct', '28 Oct – 06 Nov', '—'],
    ['Chhath Puja', '04–05 Nov', '04–05 Nov', '28 Oct – 06 Nov', '—'],
    ['Kartik Purnima / Guru Nanak Jayanti', '—', '—', '14 Nov', '— (Sun)'],
    ['Christmas Holidays', '25 Dec', '25 Dec', '25–31 Dec', '20 Dec – 01 Jan 2028'],
];

$govtRestrictedRows = [
    ['01 Jan (Fri)', 'New Year\'s Day'],
    ['15 Jan (Fri)', 'Makar Sankranti'],
    ['24 Jan (Sun)', 'Karpoori Thakur Jayanti'],
    ['05 Mar (Fri)', 'Last Friday of Ramzan'],
    ['11 Mar (Thu)', 'Id-ul-Fitr (Eid)'],
    ['22 Mar (Mon)', 'Holikadahan'],
    ['18 May (Tue)', 'Id-ul-Zuha (Bakrid)'],
    ['17 Jun (Thu)', 'Muharram'],
    ['18 Jun (Fri)', 'Anugrah Narayan Sinha Jayanti'],
    ['16 Aug (Mon)', 'Last Monday of Shravan'],
    ['17 Aug (Tue)', 'Raksha Bandhan'],
    ['03 Sep (Fri)', 'Hartalika Teej Vrat'],
    ['14 Sep (Tue)', 'Anant Chaturdashi'],
    ['17 Sep (Fri)', 'Vishwakarma Puja'],
    ['23 Sep (Thu)', 'Jivitputrika Vrat'],
    ['01 Oct (Fri)', 'Durga Puja (Kalash Sthapana)'],
    ['10 Oct (Sun)', 'Durga Puja (Ekadashi)'],
    ['11 Oct (Mon)', 'Jai Prakash Narayan Jayanti'],
    ['21 Oct (Thu)', 'Sri Krishna Singh Jayanti'],
    ['03 Nov (Wed)', 'Chhath Puja (Kharna)'],
    ['03 Dec (Fri)', 'Dr. Rajendra Prasad Jayanti'],
    ['24 Dec (Fri)', 'Christmas Eve'],
];

require_once INCLUDES_PATH . '/header.php';
?>

<style>
.cal27-wrap {
    padding-top: 2rem;
    padding-bottom: 4rem;
}
.cal27-hero {
    background: linear-gradient(135deg, #ffffff 0%, #fffbeb 55%, #fef2f2 100%);
    border-left: 5px solid var(--brand-red);
    margin-bottom: 1.5rem;
}
.cal27-tabs {
    display: flex;
    gap: 0.75rem;
    flex-wrap: wrap;
    margin-bottom: 1.5rem;
}
.cal27-tab-btn {
    padding: 0.65rem 1.25rem;
    border-radius: var(--radius-md);
    border: 1px solid var(--border-color);
    background: #ffffff;
    color: var(--text-main);
    font-weight: 700;
    font-size: 0.9rem;
    cursor: pointer;
    display: inline-flex;
    align-items: center;
    gap: 0.5rem;
    transition: all 0.2s ease;
}
.cal27-tab-btn.active {
    background: var(--brand-red);
    border-color: var(--brand-red);
    color: #ffffff;
    box-shadow: 0 4px 12px rgba(185, 28, 28, 0.2);
}
.cal27-panel {
    display: none;
}
.cal27-panel.active {
    display: block;
}
.cal27-legend {
    display: flex;
    gap: 1.25rem;
    flex-wrap: wrap;
    align-items: center;
    padding: 0.75rem 1rem;
    background: var(--bg-alt);
    border: 1px solid var(--border-color);
    border-radius: var(--radius-md);
    margin-bottom: 1.25rem;
    font-size: 0.84rem;
    font-weight: 600;
}
.cal27-dot {
    width: 12px;
    height: 12px;
    border-radius: 50%;
    display: inline-block;
    margin-right: 0.35rem;
    vertical-align: middle;
}
.cal27-months-grid {
    display: grid;
    grid-template-columns: repeat(4, 1fr);
    gap: 1rem;
    margin-bottom: 2rem;
}
@media (max-width: 1024px) {
    .cal27-months-grid { grid-template-columns: repeat(3, 1fr); }
}
@media (max-width: 768px) {
    .cal27-months-grid { grid-template-columns: repeat(2, 1fr); }
}
@media (max-width: 480px) {
    .cal27-months-grid { grid-template-columns: 1fr; }
}
.cal27-month-card {
    background: #ffffff;
    border: 1px solid var(--border-color);
    border-radius: var(--radius-md);
    overflow: hidden;
    box-shadow: var(--shadow-sm);
}
.cal27-month-title {
    background: linear-gradient(90deg, #f59e0b, #fbbf24);
    color: #111827;
    font-weight: 800;
    font-size: 0.95rem;
    text-align: center;
    padding: 0.45rem 0.5rem;
}
#panel-govt .cal27-month-title {
    background: linear-gradient(90deg, #eab308, #a3e635);
}
.cal27-grid {
    width: 100%;
    border-collapse: collapse;
    table-layout: fixed;
    font-size: 0.82rem;
}
.cal27-grid th {
    text-align: center;
    padding: 0.4rem 0.15rem;
    font-weight: 700;
    color: var(--text-muted);
    border-bottom: 1px solid var(--border-color);
    font-size: 0.75rem;
}
.cal27-grid th.sun-col {
    color: #dc2626;
}
.cal27-grid td {
    text-align: center;
    padding: 0.35rem 0.1rem;
    font-weight: 600;
    color: var(--text-main);
}
.cal27-grid td span {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    width: 26px;
    height: 26px;
    border-radius: 50%;
}
.cal27-grid td.is-red span {
    color: #dc2626;
    font-weight: 800;
    background: #fef2f2;
}
.cal27-grid td.is-regional span {
    border: 1.5px dashed #d97706;
    color: #b45309;
    font-weight: 800;
}
.cal27-grid td.is-bank span {
    border: 1.5px dashed #0284c7;
    color: #0369a1;
    font-weight: 800;
}
.cal27-search-bar {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 1rem;
    flex-wrap: wrap;
    padding: 1rem 1.25rem;
    background: #fafafa;
    border-bottom: 1px solid var(--border-color);
}
.cal27-table {
    width: 100%;
    border-collapse: collapse;
    font-size: 0.875rem;
}
.cal27-table th {
    background: var(--bg-alt);
    color: var(--primary);
    font-weight: 700;
    text-align: left;
    padding: 0.75rem 1rem;
    border-bottom: 2px solid var(--border-color);
}
.cal27-table td {
    padding: 0.65rem 1rem;
    border-bottom: 1px solid var(--border-color);
    vertical-align: top;
}
.cal27-table tr:hover td {
    background: #fdf8f6;
}
.cal27-rh-grid {
    display: grid;
    grid-template-columns: repeat(auto-fill, minmax(260px, 1fr));
    gap: 0.65rem;
}
.cal27-rh-item {
    display: flex;
    justify-content: space-between;
    align-items: center;
    padding: 0.55rem 0.85rem;
    background: var(--bg-alt);
    border: 1px solid var(--border-color);
    border-radius: var(--radius-sm);
    font-size: 0.84rem;
}
@media print {
    .site-header, .site-footer, .cal27-tabs, .no-print { display: none !important; }
    .cal27-panel { display: block !important; page-break-after: always; }
    .cal27-months-grid { grid-template-columns: repeat(4, 1fr) !important; gap: 0.5rem !important; }
}
</style>

<div class="container cal27-wrap">
    <!-- Breadcrumbs -->
    <nav class="no-print" style="font-size: 0.8125rem; color: var(--text-muted); margin-bottom: 1.25rem;">
        <a href="./">Home</a> &bull; <a href="calendars.php">Court Calendars</a> &bull; <span>Calendar 2027</span>
    </nav>

    <!-- Hero Banner -->
    <div class="stat-box cal27-hero">
        <div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 1rem;">
            <div>
                <span class="badge-verification badge-verified" style="margin-bottom: 0.5rem;">
                    <i class="fas fa-calendar-check"></i> Official 2027 Schedule
                </span>
                <h1 style="font-size: 2rem; color: var(--primary); margin: 0.25rem 0;">
                    Court &amp; Holiday Calendar 2027
                </h1>
                <p style="color: var(--text-muted); font-size: 0.92rem; max-width: 720px; margin: 0;">
                    Bihar Civil Courts (व्यवहार न्यायालय), Patna High Court, Supreme Court of India, NI Act 1881 &amp; Govt. of Bihar (Notification No. 3/H-01/2026-SA.PRA. 19063 dated 15.10.2026).
                </p>
            </div>
            <div class="no-print" style="display: flex; gap: 0.5rem; flex-wrap: wrap;">
                <a href="2027.pdf" target="_blank" class="btn btn-primary">
                    <i class="fas fa-file-pdf"></i> Download 2027.pdf
                </a>
                <button type="button" onclick="window.print()" class="btn btn-outline">
                    <i class="fas fa-print"></i> Print Page
                </button>
            </div>
        </div>
    </div>

    <!-- View Switcher Tabs -->
    <div class="cal27-tabs no-print">
        <button type="button" class="cal27-tab-btn active" onclick="switchCalTab('civil', this)">
            <i class="fas fa-gavel"></i> व्यवहार न्यायालय 2027 (Civil Court Bihar)
        </button>
        <button type="button" class="cal27-tab-btn" onclick="switchCalTab('govt', this)">
            <i class="fas fa-landmark"></i> NI Act, State Govt, Patna High Court &amp; SCI (2027)
        </button>
    </div>

    <!-- TAB 1: BIHAR CIVIL COURT 2027 -->
    <div id="panel-civil" class="cal27-panel active">
        <div class="cal27-legend">
            <span><span class="cal27-dot" style="background: #dc2626;"></span> रविवार, माह का दूसरा शनिवार एवं सामान्य अवकाश</span>
            <span><span class="cal27-dot" style="background: #fffbeb; border: 1.5px dashed #d97706;"></span> क्षेत्रीय अवकाश (केवल निर्दिष्ट न्यायमंडलों के लिए)</span>
            <span style="color: var(--text-muted); font-weight: 500;">(किसी भी तिथि पर माउस ले जाकर विवरण देखें)</span>
        </div>

        <div class="cal27-months-grid">
            <?php for ($m = 1; $m <= 12; $m++): ?>
                <?= renderCal2027Month($year, $m, $civilGeneralHolidays[$m], $civilRegionalHolidays[$m] ?? [], true) ?>
            <?php endfor; ?>
        </div>

        <!-- Civil Court Holiday List -->
        <div class="stat-box" style="padding: 0; overflow: hidden; margin-bottom: 1.5rem;">
            <div class="cal27-search-bar">
                <h2 style="font-size: 1.15rem; color: var(--primary); margin: 0;">
                    <i class="fas fa-list-ul" style="color: var(--brand-red);"></i> वर्ष 2027 में मनायी जाने वाली व्यवहार न्यायालय की छुट्टियाँ
                </h2>
                <input type="text" id="civilSearchInput" class="filter-input no-print" style="max-width: 280px; height: 36px; font-size: 0.85rem;" placeholder="छुट्टी या महीना खोजें..." onkeyup="filterCalTable('civilSearchInput', 'civilHolidayTable')">
            </div>
            <div style="overflow-x: auto;">
                <table class="cal27-table" id="civilHolidayTable">
                    <thead>
                        <tr>
                            <th style="width: 190px;">तिथि</th>
                            <th style="width: 110px;">दिन</th>
                            <th>पर्व / अवकाश का नाम</th>
                            <th style="width: 140px;">प्रकार</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($civilListRows as $row): ?>
                            <tr>
                                <td style="font-weight: 700; color: var(--primary);"><?= sanitize($row[0]) ?></td>
                                <td><?= sanitize($row[1]) ?></td>
                                <td style="font-weight: 600;"><?= sanitize($row[2]) ?></td>
                                <td>
                                    <span class="badge" style="font-size: 0.72rem; padding: 0.2rem 0.55rem; border-radius: 9999px; <?= $row[3] === 'क्षेत्रीय अवकाश' ? 'background: #fef3c7; color: #b45309;' : 'background: #fef2f2; color: #b91c1c;' ?>">
                                        <?= sanitize($row[3]) ?>
                                    </span>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>

        <!-- Civil Court Restricted Holidays & Notes -->
        <div class="stat-box" style="margin-bottom: 1.5rem; background: #fffdf5; border-left: 4px solid #f59e0b;">
            <h3 style="font-size: 1rem; color: var(--primary); margin-bottom: 0.5rem;">
                <i class="fas fa-circle-info" style="color: #d97706;"></i> प्रतिबंधित छुट्टियाँ एवं महत्वपूर्ण टिप्पणियाँ (व्यवहार न्यायालय 2027)
            </h3>
            <p style="font-size: 0.86rem; line-height: 1.6; color: var(--text-main); margin-bottom: 0.5rem;">
                <strong>प्रतिबंधित छुट्टियाँ (अधिकतम 2):</strong> गुरु गोविन्द सिंह जयंती (15 जनवरी), रमजान का अंतिम जुमा* (05 मार्च), ईस्टर मंडे (29 मार्च), ईद-उल-जोहा* त्योहार का अगला दिन (18 मई), मुहर्रम* त्योहार के पूर्व का दिन (15 जून), रक्षाबंधन (17 अगस्त) एवं महालया (29 सितम्बर)।
            </p>
            <p style="font-size: 0.82rem; color: var(--text-muted); margin: 0;">
                <strong>नोट:</strong> * चन्द्रमा के दृष्टिगोचर होने के अनुसार मुस्लिम त्योहारों की तिथि में परिवर्तन हो सकता है। दुर्गा पूजा के अन्तर्गत 05 अक्टूबर को अररिया, बाँका, कटिहार, किशनगंज, पूर्णियाँ, भोजपुर, बक्सर, रोहतास, कैमूर तथा पटना सिटी व्यवहार न्यायालय में एवं 05–06 अक्टूबर को सीतामढ़ी और शिवहर न्यायमंडलों में छुट्टी नहीं रहेगी।
            </p>
        </div>
    </div>

    <!-- TAB 2: NI ACT, STATE GOVT, PHC & SCI 2027 -->
    <div id="panel-govt" class="cal27-panel">
        <div class="cal27-legend">
            <span><span class="cal27-dot" style="background: #dc2626;"></span> Sundays, NI Act &amp; Govt. of Bihar Holidays</span>
            <span><span class="cal27-dot" style="background: #f0f9ff; border: 1.5px dashed #0284c7;"></span> 01 April: Annual Bank Account Closing (Not shown in red)</span>
        </div>

        <div class="cal27-months-grid">
            <?php for ($m = 1; $m <= 12; $m++): ?>
                <?= renderCal2027Month($year, $m, $govtHolidays[$m], [], false) ?>
            <?php endfor; ?>
        </div>

        <!-- Unified Comparison Table -->
        <div class="stat-box" style="padding: 0; overflow: hidden; margin-bottom: 1.5rem;">
            <div class="cal27-search-bar">
                <h2 style="font-size: 1.15rem; color: var(--primary); margin: 0;">
                    <i class="fas fa-table" style="color: var(--brand-red);"></i> Holidays of NI Act, Govt. of Bihar, Patna High Court &amp; SCI (2027)
                </h2>
                <input type="text" id="govtSearchInput" class="filter-input no-print" style="max-width: 280px; height: 36px; font-size: 0.85rem;" placeholder="Search holiday or month..." onkeyup="filterCalTable('govtSearchInput', 'govtHolidayTable')">
            </div>
            <div style="overflow-x: auto;">
                <table class="cal27-table" id="govtHolidayTable">
                    <thead>
                        <tr>
                            <th>Holiday</th>
                            <th style="width: 130px;">NI Act (1881)</th>
                            <th style="width: 130px;">State Govt (Bihar)</th>
                            <th style="width: 160px;">Patna High Court</th>
                            <th style="width: 170px;">Supreme Court (SCI)</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($comparisonRows as $r): ?>
                            <tr>
                                <td style="font-weight: 700; color: var(--primary);"><?= sanitize($r[0]) ?></td>
                                <td><?= sanitize($r[1]) ?></td>
                                <td><?= sanitize($r[2]) ?></td>
                                <td><?= sanitize($r[3]) ?></td>
                                <td><?= sanitize($r[4]) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>

        <!-- Patna High Court Half-Day Holidays -->
        <div class="stat-box" style="margin-bottom: 1.5rem;">
            <h3 style="font-size: 1rem; color: var(--primary); margin-bottom: 0.5rem;">
                <i class="fas fa-clock" style="color: var(--brand-red);"></i> Patna High Court — Half-Day Holidays (2027)
            </h3>
            <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(260px, 1fr)); gap: 0.75rem; font-size: 0.875rem;">
                <div style="padding: 0.65rem 0.9rem; background: var(--bg-alt); border-radius: var(--radius-sm); border: 1px solid var(--border-color);">
                    <strong>Chehallum* (25 Jul 2027):</strong> Falls on Sunday
                </div>
                <div style="padding: 0.65rem 0.9rem; background: var(--bg-alt); border-radius: var(--radius-sm); border: 1px solid var(--border-color);">
                    <strong>Anant Chaturdashi (14 Sep 2027, Tue):</strong> Court till 2:15 P.M. | Office till 1:45 P.M.
                </div>
            </div>
        </div>

        <!-- State Govt Restricted Holidays -->
        <div class="stat-box" style="margin-bottom: 1.5rem;">
            <h3 style="font-size: 1rem; color: var(--primary); margin-bottom: 0.75rem;">
                <i class="fas fa-calendar-plus" style="color: var(--brand-red);"></i> Restricted Holidays — Govt. of Bihar Employees (Max 3 out of 22 in 2027)
            </h3>
            <div class="cal27-rh-grid">
                <?php foreach ($govtRestrictedRows as $rh): ?>
                    <div class="cal27-rh-item">
                        <span><?= sanitize($rh[1]) ?></span>
                        <strong style="color: var(--primary); white-space: nowrap; margin-left: 0.5rem;"><?= sanitize($rh[0]) ?></strong>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>
    </div>
</div>

<script>
function switchCalTab(tab, btn) {
    document.querySelectorAll('.cal27-panel').forEach(p => p.classList.remove('active'));
    document.querySelectorAll('.cal27-tab-btn').forEach(b => b.classList.remove('active'));
    document.getElementById('panel-' + tab).classList.add('active');
    btn.classList.add('active');
}

function filterCalTable(inputId, tableId) {
    const filter = document.getElementById(inputId).value.toLowerCase();
    const rows = document.getElementById(tableId).querySelectorAll('tbody tr');
    rows.forEach(row => {
        const text = row.textContent.toLowerCase();
        row.style.display = text.includes(filter) ? '' : 'none';
    });
}
</script>

<?php require_once INCLUDES_PATH . '/footer.php'; ?>
