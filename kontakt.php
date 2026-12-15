<?php
/* =========================================================
   Formularversand – Rechtsanwalt Richard Mertens
   Kontaktformular und Online-Formular Scheidung (online-scheidung.html, en/ und ru/online-divorce.html).
   Versand direkt über den STRATO-Webspace, ohne Drittanbieter.
   Es werden KEINE Formulardaten auf dem Server gespeichert –
   die Anfrage geht ausschließlich per E-Mail an die Kanzlei.
   ========================================================= */

declare(strict_types=1);

const MAIL_TO     = 'info@mertens-anwalt.de';      // Empfänger der Formularanfragen
const MAIL_FROM   = 'info@mertens-anwalt.de';      // muss ein bestehendes STRATO-Postfach im selben Paket sein
const SITE_NAME   = 'Website Richard Mertens';
const MIN_SECONDS = 3;                                 // schneller ausgefüllte Formulare gelten als Spam
const TOPICS      = ['Scheidung', 'Häusliche Gewalt', 'Unterhalt', 'Sorge- und Umgangsrecht', 'Zugewinn und Vermögen', 'Internationales Familienrecht', 'Sonstiges'];

// Anhänge: werden nicht gespeichert, sondern nur an die E-Mail gehängt
const MAX_FILES      = 5;
const MAX_FILE_BYTES = 10 * 1024 * 1024;   // je Datei
const MAX_ALL_BYTES  = 15 * 1024 * 1024;   // zusammen
// erlaubte Endungen und der tatsächliche Dateiinhalt (geprüft per finfo, nicht per Browser-Angabe)
const FILE_TYPES = [
    'pdf'  => ['application/pdf'],
    'jpg'  => ['image/jpeg'],
    'jpeg' => ['image/jpeg'],
    'png'  => ['image/png'],
    'doc'  => ['application/msword', 'application/CDFV2', 'application/x-ole-storage'],
    'docx' => ['application/vnd.openxmlformats-officedocument.wordprocessingml.document', 'application/zip', 'application/octet-stream'],
];

// Online-Formular Scheidung: Feldname => Bezeichnung in der E-Mail, gegliedert wie im Formular
const DIVORCE_FIELDS = [
    'Antragstellende Person' => [
        'anrede'       => 'Anrede, Titel',
        'vorname'      => 'Vorname',
        'nachname'     => 'Nachname',
        'geburtsname'  => 'Geburtsname',
        'geburtsdatum' => 'Geburtsdatum',
        'geburtsort'   => 'Geburtsort',
        'staat'        => 'Staatsangehörigkeit(en)',
        'strasse'      => 'Straße und Hausnummer',
        'ort'          => 'PLZ und Ort',
        'email'        => 'E-Mail',
        'phone'        => 'Telefon',
    ],
    'Ehepartner' => [
        'p_anrede'           => 'Anrede, Titel',
        'p_vorname'          => 'Vorname',
        'p_nachname'         => 'Nachname',
        'p_geburtsname'      => 'Geburtsname',
        'p_geburtsdatum'     => 'Geburtsdatum',
        'p_geburtsort'       => 'Geburtsort',
        'p_staat'            => 'Staatsangehörigkeit(en)',
        'p_anschrift_gleich' => 'Dieselbe Anschrift wie antragstellende Person',
        'p_strasse'          => 'Straße und Hausnummer',
        'p_ort'              => 'PLZ und Ort',
    ],
    'Ehe und Trennung' => [
        'ehe_datum'          => 'Datum der Eheschließung',
        'ehe_ort'            => 'Ort der Eheschließung',
        'ehe_aufenthalt'     => 'Aufenthalt bei Eheschließung',
        'ehe_aufenthalt_ort' => 'Ort und Land',
        'tr_datum'           => 'Datum der Trennung',
        'tr_ort'             => 'Letzter gemeinsamer Aufenthaltsort',
        'tr_art'             => 'Art der Trennung',
        'zustimmung'         => 'Ehepartner stimmt der Scheidung zu',
        'schwanger'          => 'Schwangerschaft',
        'geburtstermin'      => 'Voraussichtlicher Geburtstermin',
    ],
    'Einkommen und Regelungen' => [
        'netto'                   => 'Monatliches Nettoeinkommen',
        'p_netto'                 => 'Monatliches Nettoeinkommen Ehepartner',
        'va'                      => 'Regelung zum Versorgungsausgleich',
        'va_art'                  => 'Gewünschte Regelung',
        'va_text'                 => 'Erläuterung',
        'ehevertrag'              => 'Ehevertrag',
        'unterhaltspflicht'       => 'Weitere Unterhaltspflichten',
        'unterhaltspflicht_text'  => 'Erläuterung',
        'wegzug'                  => 'Wegzug ins Ausland geplant',
        'wegzug_text'             => 'Erläuterung',
    ],
];
const DIVORCE_REQUIRED = ['vorname', 'nachname', 'email', 'phone', 'p_vorname', 'p_nachname', 'tr_datum', 'netto', 'p_netto'];

$wantsJson = str_contains($_SERVER['HTTP_ACCEPT'] ?? '', 'application/json');
// Sprache des Formulars: Deutsch (Startseite), Englisch (/en/) oder Russisch (/ru/).
// Ist $_POST leer (Upload zu groß), wird sie aus der aufrufenden Seite abgeleitet.
$lang = $_POST['lang'] ?? '';
if ($lang === '' && preg_match('#/(en|ru)/#', (string)parse_url($_SERVER['HTTP_REFERER'] ?? '', PHP_URL_PATH), $m)) {
    $lang = $m[1];
}
$lang = in_array($lang, ['en', 'ru'], true) ? $lang : 'de';

// Welches Formular? Auch hier hilft bei leerem $_POST die aufrufende Seite.
$isDivorce = ($_POST['formular'] ?? '') === 'scheidung'
    || (empty($_POST) && preg_match('#/online-(scheidung|divorce)#', (string)parse_url($_SERVER['HTTP_REFERER'] ?? '', PHP_URL_PATH)) === 1);

const LANG_NAMES = ['de' => 'Deutsch', 'en' => 'Englisch', 'ru' => 'Russisch'];
const DIVORCE_PAGES = ['de' => 'online-scheidung', 'en' => 'en/online-divorce', 'ru' => 'ru/online-divorce'];
const TARGETS    = [   // ohne JavaScript: Bestätigungsseite bzw. zurück zum Formular
    'de' => ['danke', './#anfrage'],
    'en' => ['en/thank-you', 'en/#enquiry'],
    'ru' => ['ru/thank-you', 'ru/#enquiry'],
];

// $sent = true nur, wenn die E-Mail wirklich verschickt wurde (nicht bei der Schein-Erfolgsmeldung
// für Spam-Bots) – script.js löst nur dann das Conversion-Ereignis aus.
function respond(bool $ok, string $message, bool $json, bool $sent = false): never
{
    global $lang, $isDivorce;
    if ($json) {
        header('Content-Type: application/json; charset=utf-8');
        http_response_code($ok ? 200 : 400);
        echo json_encode(['success' => $ok, 'sent' => $sent, 'message' => $message], JSON_UNESCAPED_UNICODE);
    } else {
        header('Location: ' . ($isDivorce && !$ok ? DIVORCE_PAGES[$lang] : TARGETS[$lang][$ok ? 0 : 1]), true, 303);
    }
    exit;
}

/* ---------- nur POST von dieser Website ---------- */
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    respond(false, 'Ungültige Anfrage.', $wantsJson);
}

$fileError = [
    'de' => 'Die Unterlagen konnten nicht angenommen werden. Bitte senden Sie bis zu 5 Dateien (PDF, JPG, PNG, Word), zusammen höchstens 15 MB.',
    'en' => 'The documents could not be accepted. Please send up to 5 files (PDF, JPG, PNG, Word), 15 MB in total.',
    'ru' => 'Не удалось принять документы. Пожалуйста, отправьте не более 5 файлов (PDF, JPG, PNG, Word) общим размером до 15 МБ.',
][$lang];

// Upload größer als die Server-Grenze: PHP verwirft dann den ganzen Formularinhalt
if (empty($_POST) && (int)($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) {
    respond(false, [
        'de' => 'Die Unterlagen sind zu groß. Bitte senden Sie zusammen höchstens 15 MB.',
        'en' => 'The documents are too large. Please send no more than 15 MB in total.',
        'ru' => 'Документы слишком большие. Пожалуйста, отправьте не более 15 МБ в сумме.',
    ][$lang], $wantsJson);
}

$origin = $_SERVER['HTTP_ORIGIN'] ?? $_SERVER['HTTP_REFERER'] ?? '';
$host   = $_SERVER['HTTP_HOST'] ?? '';
if ($origin !== '' && parse_url($origin, PHP_URL_HOST) !== $host) {
    respond(false, 'Ungültige Anfrage.', $wantsJson);
}

/* ---------- Spamschutz ohne Drittanbieter ---------- */
// 1. Fallen-Feld: für Menschen unsichtbar, Bots füllen es aus
if (trim((string)($_POST['website'] ?? '')) !== '') {
    respond(true, 'OK', $wantsJson);            // Bots bekommen eine scheinbare Erfolgsmeldung
}
// 2. Zeitprüfung: Zeitstempel wird per JavaScript beim Laden gesetzt
$ts = (int)($_POST['ts'] ?? 0);
if ($ts > 0 && (time() - intdiv($ts, 1000)) < MIN_SECONDS) {
    respond(true, 'OK', $wantsJson);
}

/* ---------- Eingaben prüfen ---------- */
$required = [
    'de' => 'Bitte füllen Sie alle Pflichtfelder aus.',
    'en' => 'Please fill in all required fields.',
    'ru' => 'Пожалуйста, заполните все обязательные поля.',
][$lang];
$clean = static fn(string $key, int $max): string =>
    mb_substr(trim(str_replace(["\r", "\n"], ' ', is_string($_POST[$key] ?? '') ? (string)($_POST[$key] ?? '') : '')), 0, $max);

$name    = $clean('name', 120);
$phone   = $clean('phone', 40);
$email   = $clean('email', 160);
$topic   = $clean('anliegen', 60);
$message = mb_substr(trim(is_string($_POST['message'] ?? '') ? (string)($_POST['message'] ?? '') : ''), 0, 5000);

if ($isDivorce) {
    foreach (DIVORCE_REQUIRED as $key) {
        if ($clean($key, 300) === '') {
            respond(false, $required, $wantsJson);
        }
    }
} elseif ($name === '' || $message === '' || !in_array($topic, TOPICS, true)) {
    respond(false, $required, $wantsJson);
}
if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
    respond(false, [
        'de' => 'Bitte geben Sie eine gültige E-Mail-Adresse ein.',
        'en' => 'Please enter a valid email address.',
        'ru' => 'Пожалуйста, введите корректный адрес электронной почты.',
    ][$lang], $wantsJson);
}
if (!$isDivorce && $phone !== '' && !preg_match('/^[0-9 +()\/.\-]{5,40}$/', $phone)) {
    respond(false, [
        'de' => 'Bitte prüfen Sie die Telefonnummer.',
        'en' => 'Please check the phone number.',
        'ru' => 'Пожалуйста, проверьте номер телефона.',
    ][$lang], $wantsJson);
}

/* ---------- Anhänge prüfen ---------- */
$attachments = [];
$upload = $_FILES['anhang'] ?? null;
if (is_array($upload) && is_array($upload['name'])) {
    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $total = 0;
    foreach ($upload['name'] as $i => $original) {
        $error = $upload['error'][$i];
        if ($error === UPLOAD_ERR_NO_FILE) {
            continue;                                   // leeres Feld
        }
        if ($error !== UPLOAD_ERR_OK || !is_uploaded_file($upload['tmp_name'][$i])) {
            respond(false, $fileError, $wantsJson);
        }
        $size = (int)$upload['size'][$i];
        $ext  = strtolower(pathinfo((string)$original, PATHINFO_EXTENSION));
        $mime = (string)$finfo->file($upload['tmp_name'][$i]);
        $total += $size;
        if (
            count($attachments) >= MAX_FILES
            || $size <= 0 || $size > MAX_FILE_BYTES || $total > MAX_ALL_BYTES
            || !isset(FILE_TYPES[$ext]) || !in_array($mime, FILE_TYPES[$ext], true)
        ) {
            respond(false, $fileError, $wantsJson);
        }
        // Dateiname bereinigen: nur sichere Zeichen, Endung bleibt erhalten
        $base = preg_replace('/[^A-Za-z0-9._-]+/', '_', pathinfo((string)$original, PATHINFO_FILENAME));
        $base = trim(mb_substr((string)$base, 0, 80), '._') ?: 'anhang';
        $attachments[] = [
            'name' => $base . '.' . $ext,
            'mime' => FILE_TYPES[$ext][0],
            'data' => (string)file_get_contents($upload['tmp_name'][$i]),
        ];
    }
}

/* ---------- E-Mail an die Kanzlei ---------- */
$subject = mb_encode_mimeheader(
    $isDivorce
        ? 'Neues Scheidungsformular' . ($lang !== 'de' ? ' (' . LANG_NAMES[$lang] . ')' : '') . ': ' . $clean('vorname', 60) . ' ' . $clean('nachname', 60)
        : 'Neue Anfrage über die Website' . ($lang !== 'de' ? ' (' . LANG_NAMES[$lang] . ')' : '') . ': ' . $topic,
    'UTF-8',
    'B'
);
$sentAt = "-------------------------------------\n"
        . 'Gesendet am ' . date('d.m.Y \u\m H:i') . " Uhr\n";
$fileList = $attachments ? implode(', ', array_column($attachments, 'name')) : '–';

if ($isDivorce) {
    $body = "Neues Online-Formular Scheidung\n"
          . "=====================================\n"
          . 'Sprache des Formulars: ' . LANG_NAMES[$lang] . "\n";
    foreach (DIVORCE_FIELDS as $section => $fields) {
        $body .= "\n" . mb_strtoupper($section) . "\n";
        foreach ($fields as $key => $label) {
            $value = $clean($key, 1000);
            $body .= "{$label}: " . ($value !== '' ? $value : '–') . "\n";
        }
    }
    $body .= "\nWÜNSCHE UND ANMERKUNGEN\n" . ($message !== '' ? $message : '–') . "\n\n"
           . "Anhänge: {$fileList}\n\n"
           . $sentAt;
} else {
    $body = "Neue Anfrage über das Kontaktformular\n"
          . "=====================================\n\n"
          . "Name:     {$name}\n"
          . "E-Mail:   {$email}\n"
          . "Telefon:  " . ($phone !== '' ? $phone : '–') . "\n"
          . "Anliegen: {$topic}\n"
          . 'Sprache:  ' . ($lang === 'de' ? 'Deutsch' : LANG_NAMES[$lang] . ' (Anfrage über die ' . ['en' => 'englische', 'ru' => 'russische'][$lang] . ' Seite)') . "\n\n"
          . "Nachricht:\n{$message}\n\n"
          . "Anhänge:  {$fileList}\n\n"
          . $sentAt;
}

$headers = [
    'From'         => mb_encode_mimeheader(SITE_NAME, 'UTF-8', 'B') . ' <' . MAIL_FROM . '>',
    'Reply-To'     => $email,
    'MIME-Version' => '1.0',
    'X-Mailer'     => 'PHP',
];

if ($attachments) {
    // Text + Dateien als multipart/mixed
    $boundary = 'rm-' . bin2hex(random_bytes(12));
    $headers['Content-Type'] = "multipart/mixed; boundary=\"{$boundary}\"";
    $mailBody = "--{$boundary}\r\n"
              . "Content-Type: text/plain; charset=UTF-8\r\n"
              . "Content-Transfer-Encoding: 8bit\r\n\r\n"
              . $body . "\r\n";
    foreach ($attachments as $file) {
        $mailBody .= "--{$boundary}\r\n"
                   . "Content-Type: {$file['mime']}; name=\"{$file['name']}\"\r\n"
                   . "Content-Transfer-Encoding: base64\r\n"
                   . "Content-Disposition: attachment; filename=\"{$file['name']}\"\r\n\r\n"
                   . chunk_split(base64_encode($file['data'])) . "\r\n";
    }
    $mailBody .= "--{$boundary}--\r\n";
} else {
    $headers['Content-Type'] = 'text/plain; charset=UTF-8';
    $headers['Content-Transfer-Encoding'] = '8bit';
    $mailBody = $body;
}

$sent = mail(MAIL_TO, $subject, $mailBody, $headers, '-f' . MAIL_FROM);

if (!$sent) {
    respond(false, 'Die Anfrage konnte nicht gesendet werden.', $wantsJson);
}
respond(true, 'Vielen Dank. Ihre Anfrage ist angekommen.', $wantsJson, true);
