<?php
/**
 * Wspólna obsługa zgłoszeń: formularz na /kontakt/ i modal na każdej stronie.
 * Wywołanie AJAX zwraca JSON, zwykły POST — przekierowanie.
 */

declare(strict_types=1);

const TO    = 'liubunpawel@gmail.com';
const FROM  = 'kontakt@visibleinai.pl';
const LIMIT = 6;

const USLUGI = [
    'pomiar'  => 'Sprawdzenie strony — wynik zbiorczy bezpłatnie',
    'naprawa' => 'Naprawa istniejącej strony — od 3 000 zł',
    'strona'  => 'Nowa strona od zera — od 4 500 zł',
    'opieka'  => 'Opieka i comiesięczny raport — od 500 zł/mies.',
    'inne'    => 'Nie wiem jeszcze',
];

function form_rate_ok(): bool
{
    $dir = sys_get_temp_dir() . '/vkontakt';
    @mkdir($dir, 0700, true);
    $f = $dir . '/' . md5((string)($_SERVER['REMOTE_ADDR'] ?? '')) . '.txt';
    $now = time();
    $hits = is_readable($f) ? array_filter(array_map('intval', explode(',', (string)file_get_contents($f)))) : [];
    $hits = array_values(array_filter($hits, fn($t) => $now - $t < 3600));
    if (count($hits) >= LIMIT) return false;
    $hits[] = $now;
    @file_put_contents($f, implode(',', $hits));
    return true;
}

function form_clean(string $v, int $max = 300): string
{
    return mb_substr(trim(preg_replace('/[\r\n\t]+/u', ' ', $v) ?? ''), 0, $max);
}

/**
 * @return array{ok:bool, errors:string[], data:array}
 */
function form_handle(): array
{
    $out = ['ok' => false, 'errors' => [], 'data' => []];

    // pułapka na roboty
    if (trim((string)($_POST['firma_www'] ?? '')) !== '') {
        $out['ok'] = true;
        return $out;
    }

    $d = [
        'imie'   => form_clean((string)($_POST['imie'] ?? ''), 100),
        'tel'    => form_clean((string)($_POST['tel'] ?? ''), 40),
        'email'  => form_clean((string)($_POST['email'] ?? ''), 150),
        'strona' => form_clean((string)($_POST['strona'] ?? ''), 150),
        'usluga' => (string)($_POST['usluga'] ?? 'inne'),
        'tresc'  => mb_substr(trim((string)($_POST['tresc'] ?? '')), 0, 3000),
    ];
    if (!isset(USLUGI[$d['usluga']])) $d['usluga'] = 'inne';
    $out['data'] = $d;

    if ($d['imie'] === '') {
        $out['errors'][] = 'Proszę podać imię — muszę wiedzieć, jak się zwracać.';
    }
    if ($d['tel'] === '' && $d['email'] === '') {
        $out['errors'][] = 'Proszę zostawić telefon albo e-mail — inaczej nie mam jak odpowiedzieć.';
    }
    if ($d['email'] !== '' && !filter_var($d['email'], FILTER_VALIDATE_EMAIL)) {
        $out['errors'][] = 'Adres e-mail wygląda na niepoprawny.';
    }
    if (empty($_POST['zgoda'])) {
        $out['errors'][] = 'Potrzebuję zgody na kontakt w tej sprawie.';
    }
    if (!$out['errors'] && !form_rate_ok()) {
        $out['errors'][] = 'Wysłano już kilka zgłoszeń z tego adresu. Proszę napisać bezpośrednio: ' . TO;
    }
    if ($out['errors']) return $out;

    $tel = $d['tel'] !== '' ? (str_starts_with($d['tel'], '+') ? $d['tel'] : '+48 ' . $d['tel']) : '—';

    $body = "Nowe zgłoszenie z visibleinai.pl\n"
          . str_repeat('-', 46) . "\n"
          . "Imię:    {$d['imie']}\n"
          . "Telefon: {$tel}\n"
          . 'E-mail:  ' . ($d['email'] ?: '—') . "\n"
          . 'Strona:  ' . ($d['strona'] ?: '—') . "\n"
          . 'Usługa:  ' . USLUGI[$d['usluga']] . "\n"
          . str_repeat('-', 46) . "\n"
          . ($d['tresc'] !== '' ? $d['tresc'] : '(bez wiadomości)') . "\n"
          . str_repeat('-', 46) . "\n"
          . 'Data:   ' . date('Y-m-d H:i:s') . "\n"
          . 'Skąd:   ' . form_clean((string)($_POST['skad'] ?? ($_SERVER['HTTP_REFERER'] ?? '—')), 200) . "\n"
          . 'IP:     ' . ($_SERVER['REMOTE_ADDR'] ?? '—') . "\n";

    $headers = 'From: Formularz visibleinai.pl <' . FROM . ">\r\n"
             . ($d['email'] !== '' ? 'Reply-To: ' . $d['email'] . "\r\n" : '')
             . "Content-Type: text/plain; charset=UTF-8\r\n";

    $subject = '=?UTF-8?B?' . base64_encode('Zgłoszenie: ' . USLUGI[$d['usluga']]) . '?=';

    if (@mail(TO, $subject, $body, $headers)) {
        $out['ok'] = true;
        $out['data'] = [];
    } else {
        $out['errors'][] = 'Coś poszło nie tak z wysyłką. Proszę napisać na ' . TO . ' — odpowiem tak samo szybko.';
    }
    return $out;
}

/* --- tryb AJAX: /assets/form.php wywołane bezpośrednio --- */
if (basename((string)($_SERVER['SCRIPT_NAME'] ?? '')) === 'form.php') {
    header('Content-Type: application/json; charset=utf-8');
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
        http_response_code(405);
        echo json_encode(['ok' => false, 'errors' => ['Metoda niedozwolona']], JSON_UNESCAPED_UNICODE);
        exit;
    }
    $r = form_handle();
    echo json_encode(['ok' => $r['ok'], 'errors' => $r['errors']], JSON_UNESCAPED_UNICODE);
    exit;
}
