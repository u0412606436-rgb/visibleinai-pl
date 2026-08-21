<?php
/**
 * Bezpłatny test widoczności strony dla robotów AI.
 * Sprawdza dostęp (przeglądarka vs robot), treść w kodzie i dane strukturalne.
 */

declare(strict_types=1);

const UA_HUMAN = 'Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0.0.0 Safari/537.36';
const UA_BOT   = 'Mozilla/5.0 AppleWebKit/537.36 (KHTML, like Gecko); compatible; GPTBot/1.1; +https://openai.com/gptbot';
const LIMIT    = 8;            // ile testów na godzinę z jednego IP
const TIMEOUT  = 12;

/* ---------- proste ograniczenie częstotliwości ---------- */

function rate_ok(): bool
{
    $dir = sys_get_temp_dir() . '/aitest';
    @mkdir($dir, 0700, true);
    $file = $dir . '/' . md5((string)($_SERVER['REMOTE_ADDR'] ?? '')) . '.txt';
    $now  = time();
    $hits = is_readable($file) ? array_filter(array_map('intval', explode(',', (string)file_get_contents($file)))) : [];
    $hits = array_values(array_filter($hits, fn($t) => $now - $t < 3600));
    if (count($hits) >= LIMIT) {
        return false;
    }
    $hits[] = $now;
    @file_put_contents($file, implode(',', $hits));
    return true;
}

/* ---------- normalizacja adresu ---------- */

function clean_url(string $raw): ?string
{
    $raw = trim($raw);
    if ($raw === '' || mb_strlen($raw) > 200) {
        return null;
    }
    if (!preg_match('~^https?://~i', $raw)) {
        $raw = 'https://' . $raw;
    }
    $p = parse_url($raw);
    if (!$p || empty($p['host'])) {
        return null;
    }
    $host = strtolower($p['host']);
    // tylko publiczne adresy — bez localhost i sieci prywatnych
    if (preg_match('~^(localhost|127\.|10\.|192\.168\.|172\.(1[6-9]|2[0-9]|3[01])\.|169\.254\.|\[)~', $host)) {
        return null;
    }
    if (!preg_match('~^[a-z0-9.-]+\.[a-z]{2,}$~', $host)) {
        return null;
    }
    $ip = gethostbyname($host);
    if ($ip === $host || filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false) {
        return null;
    }
    return 'https://' . $host . '/';
}

/* ---------- pobranie ---------- */

function fetch(string $url, string $ua): array
{
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_MAXREDIRS      => 4,
        CURLOPT_TIMEOUT        => TIMEOUT,
        CURLOPT_CONNECTTIMEOUT => 6,
        CURLOPT_USERAGENT      => $ua,
        CURLOPT_SSL_VERIFYPEER => false,
        CURLOPT_SSL_VERIFYHOST => 0,
        CURLOPT_ENCODING       => '',
        CURLOPT_PROTOCOLS      => CURLPROTO_HTTP | CURLPROTO_HTTPS,
        CURLOPT_REDIR_PROTOCOLS=> CURLPROTO_HTTP | CURLPROTO_HTTPS,
    ]);
    $body = curl_exec($ch);
    $code = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    curl_close($ch);
    return ['code' => $code, 'body' => is_string($body) ? $body : ''];
}

/* ---------- analiza ---------- */

function analyse(string $url): array
{
    $human = fetch($url, UA_HUMAN);
    usleep(400000);
    $bot   = fetch($url, UA_BOT);

    $html  = $bot['body'] !== '' ? $bot['body'] : $human['body'];
    $text  = trim(preg_replace('/\s+/u', ' ',
             strip_tags(preg_replace('~<(script|style|noscript)\b.*?</\1>~is', ' ', $html)) ?? ''));
    $chars = mb_strlen($text);

    $schema = preg_match('~application/ld\+json~i', $html) === 1;
    $prices = preg_match_all('~\d[\d\s.,]*\s*(zł|PLN)~iu', $text);

    $rob = fetch(rtrim($url, '/') . '/robots.txt', UA_HUMAN);
    $robotsBlocks = $rob['code'] === 200
        && preg_match('~User-agent:\s*(GPTBot|ClaudeBot|CCBot|Google-Extended|PerplexityBot|anthropic-ai)~i', $rob['body'])
        && preg_match('~Disallow:\s*/\s*$~mi', $rob['body']);

    return [
        'human'  => $human['code'],
        'bot'    => $bot['code'],
        'chars'  => $chars,
        'schema' => $schema,
        'prices' => (int)$prices,
        'robots' => $robotsBlocks,
        'llms'   => fetch(rtrim($url, '/') . '/llms.txt', UA_HUMAN)['code'] === 200,
    ];
}

/* ---------- obsługa żądania ---------- */

$url = null; $res = null; $err = null;
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    $url = clean_url((string)($_POST['url'] ?? ''));
    if ($url === null) {
        $err = 'To nie wygląda na poprawny adres publicznej strony. Przykład: twojafirma.pl';
    } elseif (!rate_ok()) {
        $err = 'Wykonano już kilka testów z tego adresu. Proszę spróbować za godzinę — albo napisać do mnie, sprawdzę ręcznie.';
    } else {
        $res = analyse($url);
    }
}

function e(string $s): string { return htmlspecialchars($s, ENT_QUOTES, 'UTF-8'); }
?>
<!DOCTYPE html>
<html lang="pl">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Bezpłatny test — czy AI widzi Twoją stronę? | Visible in AI</title>
<meta name="description" content="Adres strony wystarczy, żeby w 10 sekund sprawdzić, czy roboty ChatGPT mają do niej dostęp, ile treści widzą i czy znajdą na niej ceny. Bez rejestracji.">
<link rel="canonical" href="https://visibleinai.pl/test/">
<meta property="og:type" content="website">
<meta property="og:title" content="Bezpłatny test — czy AI widzi Twoją stronę?">
<meta property="og:description" content="Wynik w 10 sekund, bez rejestracji. Sprawdź, co widzi robot ChatGPT na Twojej stronie.">
<meta property="og:url" content="https://visibleinai.pl/test/">
<meta property="og:locale" content="pl_PL">
<meta name="robots" content="index, follow">
<link rel="icon" href="data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 64 64'%3E%3Crect width='64' height='64' rx='14' fill='%232438C8'/%3E%3Ctext x='32' y='45' font-family='system-ui,sans-serif' font-weight='800' font-size='36' fill='white' text-anchor='middle'%3EV%3C/text%3E%3C/svg%3E">
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&family=JetBrains+Mono:wght@400;600;700&display=swap">
<link rel="stylesheet" href="/assets/style.css?v=9">
<script type="application/ld+json">
{
  "@context": "https://schema.org",
  "@type": "WebApplication",
  "@id": "https://visibleinai.pl/test/#app",
  "name": "Test widoczności strony dla robotów AI",
  "url": "https://visibleinai.pl/test/",
  "applicationCategory": "BusinessApplication",
  "operatingSystem": "Any",
  "inLanguage": "pl",
  "provider": { "@id": "https://visibleinai.pl/#firma" },
  "description": "Bezpłatne narzędzie: sprawdza, czy roboty asystentów AI mają dostęp do wskazanej strony, ile treści widzą bez uruchamiania skryptów, czy strona zawiera dane strukturalne o firmie oraz ceny.",
  "offers": { "@type": "Offer", "price": "0", "priceCurrency": "PLN" }
}
</script>
<script>
(function(){try{var t=localStorage.getItem("theme");
if(t==="dark"||t==="light")document.documentElement.setAttribute("data-theme",t);}catch(e){}})();
function toggleTheme(){var r=document.documentElement,c=r.getAttribute("data-theme");
if(!c)c=window.matchMedia("(prefers-color-scheme: dark)").matches?"dark":"light";
var n=c==="dark"?"light":"dark";r.setAttribute("data-theme",n);
try{localStorage.setItem("theme",n);}catch(e){}}
</script>
<style>
  .hero-tight { padding-bottom: .75rem !important; }
  .result-tight { padding-top: 1.25rem !important; border-top: none !important; }
  .result-tight .stack-lg { gap: 1.25rem; }
  .form-row { display: flex; gap: .75rem; flex-wrap: wrap; }
  .form-row input[type="url"], .form-row input[type="text"] {
    flex: 1 1 20rem;
    font-family: var(--mono);
    font-size: 1rem;
    padding: .85rem 1.1rem;
    border-radius: 999px;
    border: 1px solid var(--line);
    background: var(--surface);
    color: var(--ink);
  }
  .form-row input:focus { outline: 2px solid var(--accent); outline-offset: 2px; }
  .form-row button { border: none; cursor: pointer; font-family: var(--sans); font-size: 1rem; }
  .verdict { font-size: 1.15rem; line-height: 1.5; }
  .res-row {
    display: grid;
    grid-template-columns: 1fr auto;
    gap: 1rem;
    align-items: center;
    padding: 1rem 1.2rem;
    border-top: 1px solid var(--line-soft);
  }
  .res-row:first-child { border-top: none; }
  .res-label { display: flex; flex-direction: column; gap: .15rem; }
  .res-label b { font-weight: 600; }
  .res-label span { font-size: .88rem; color: var(--muted); }
  .mark { font-family: var(--mono); font-weight: 700; font-size: .85rem; padding: .25rem .7rem; border-radius: 999px; white-space: nowrap; }
  .mark.ok  { color: var(--ok);   background: var(--ok-bg); }
  .mark.bad { color: var(--bad);  background: var(--bad-bg); }
  .mark.mid { color: var(--warn); background: var(--warn-bg); }
</style>
</head>
<body>

<nav class="nav">
  <div class="nav-in">
    <a class="brand" href="/">visible<em>in</em>ai</a>
    <div class="nav-links">
      <a href="/dlaczego/">Dlaczego AI Cię nie widzi</a>
      <a href="/cennik/">Cennik</a>
      <a href="/faq/">FAQ</a>
      <a href="/#konsultacja">Kontakt</a>
      <button class="theme-btn" type="button" onclick="toggleTheme()" aria-label="Przełącz motyw jasny i ciemny" title="Motyw jasny / ciemny">
        <span class="th-moon" aria-hidden="true">☾</span><span class="th-sun" aria-hidden="true">☀</span>
      </button>
    </div>
  </div>
</nav>

<div class="wrap">

  <header class="hero<?= $res !== null ? ' hero-tight' : '' ?>">
    <div class="eyebrow">Bezpłatny test &middot; bez rejestracji</div>
    <h1>Sprawdź, co widzi robot ChatGPT</h1>
    <p class="lede narrow">
      Proszę wpisać adres swojej strony. Zostanie odpytana dwa razy — raz jako
      przeglądarka, raz jako robot OpenAI — i widać będzie, czym te odpowiedzi
      się różnią. Wynik w kilkanaście sekund.
    </p>

    <form method="post" class="form-row">
      <input type="text" name="url" inputmode="url" autocomplete="url"
             placeholder="twojafirma.pl" required
             value="<?= $url !== null ? e(preg_replace('~^https://|/$~', '', $url)) : '' ?>">
      <button class="btn" type="submit">Sprawdź stronę</button>
    </form>

    <?php if ($err !== null): ?>
      <div class="card" style="border-color:var(--bad)">
        <p><?= e($err) ?></p>
      </div>
    <?php endif; ?>
  </header>

<?php if ($res !== null): ?>
<?php
  $blocked   = $res['human'] === 200 && $res['bot'] !== 200 && $res['bot'] !== 0;
  $noText    = $res['chars'] < 500;
  $noPrices  = $res['prices'] === 0;
  $noSchema  = !$res['schema'];
  $problems  = (int)$blocked + (int)$noText + (int)$noPrices + (int)$noSchema;
?>
  <section class="result-tight">
    <div class="stack-lg">
      <div class="stack narrow">
        <div class="eyebrow">Wynik &middot; <?= e(date('d.m.Y, H:i')) ?></div>
        <h2><?= e(preg_replace('~^https://|/$~', '', $url)) ?></h2>
        <p class="verdict">
          <?php if ($problems === 0): ?>
            <b>Od strony technicznej jest w porządku.</b> Robot ma dostęp, widzi treść,
            znajduje dane firmy i ceny. Nie ma tu czego naprawiać — i pada to wprost.
          <?php elseif ($blocked): ?>
            <b>Serwer traktuje robota AI inaczej niż człowieka.</b>
            Przeglądarka dostaje odpowiedź <?= (int)$res['human'] ?>, robot OpenAI — <?= (int)$res['bot'] ?>.
            W praktyce asystent nie ma czego przeczytać na tej stronie.
          <?php elseif ($noText): ?>
            <b>Robot widzi prawie pustą stronę.</b> W kodzie źródłowym jest tylko
            <?= (int)$res['chars'] ?> znaków tekstu — treść dokleja się zapewne JavaScriptem,
            już po wczytaniu, a robot tego nie uruchamia.
          <?php else: ?>
            <b>Dostęp jest, ale nie wszystko gra.</b> Poniżej widać, czego brakuje,
            żeby asystent mógł Państwa zacytować.
          <?php endif; ?>
        </p>
      </div>

      <div class="probe">
        <div class="res-row">
          <div class="res-label">
            <b>Dostęp dla robota AI</b>
            <span>przeglądarka <?= (int)$res['human'] ?> &middot; GPTBot <?= (int)$res['bot'] ?></span>
          </div>
          <span class="mark <?= $blocked ? 'bad' : 'ok' ?>"><?= $blocked ? 'blokada' : 'w porządku' ?></span>
        </div>

        <div class="res-row">
          <div class="res-label">
            <b>Treść widoczna w kodzie</b>
            <span><?= number_format($res['chars'], 0, ',', ' ') ?> znaków bez uruchamiania skryptów</span>
          </div>
          <span class="mark <?= $noText ? 'bad' : ($res['chars'] < 2000 ? 'mid' : 'ok') ?>">
            <?= $noText ? 'za mało' : ($res['chars'] < 2000 ? 'skromnie' : 'w porządku') ?>
          </span>
        </div>

        <div class="res-row">
          <div class="res-label">
            <b>Dane strukturalne o firmie</b>
            <span>opis, z którego model bierze fakty: adres, usługi, godziny</span>
          </div>
          <span class="mark <?= $noSchema ? 'bad' : 'ok' ?>"><?= $noSchema ? 'brak' : 'są' ?></span>
        </div>

        <div class="res-row">
          <div class="res-label">
            <b>Ceny na stronie głównej</b>
            <span><?= $res['prices'] > 0 ? 'znaleziono ' . (int)$res['prices'] . ' wzmianek o kwocie' : 'nie znaleziono żadnej kwoty' ?></span>
          </div>
          <span class="mark <?= $noPrices ? 'mid' : 'ok' ?>"><?= $noPrices ? 'brak' : 'są' ?></span>
        </div>

        <?php if ($res['robots']): ?>
        <div class="res-row">
          <div class="res-label">
            <b>robots.txt blokuje roboty AI</b>
            <span>zapis wpisany ręcznie — być może świadoma decyzja</span>
          </div>
          <span class="mark bad">blokada</span>
        </div>
        <?php endif; ?>

        <div class="probe-note">
          Test sprawdza stronę główną. Kod <b>429</b> bywa chwilowy — w pełnym pomiarze
          każdy przypadek mierzony jest trzykrotnie, w schemacie przeglądarka&nbsp;→&nbsp;robot&nbsp;→&nbsp;przeglądarka.
          Test nie sprawdza wizytówki Google ani odpowiedzi asystentów na pytania Państwa klientów —
          <a href="/dlaczego/">to osobne warstwy</a>.
        </div>
      </div>

      <?php if ($problems === 0): ?>
      <div class="cta">
        <div class="eyebrow">Ale to nie cała historia</div>
        <h2>Techniczna warstwa to jedna z trzech</h2>
        <p class="narrow">
          Ten test sprawdził tylko, czy robot ma dostęp do strony i czy jest na niej
          co czytać. To warunek konieczny, ale nie wystarczający — asystenci sięgają
          też do dwóch innych źródeł, których stąd nie widać:
        </p>
        <ul class="checks narrow">
          <li><b>Wizytówka Google.</b> Przy pytaniu „znajdź firmę w mieście" asystent bierze gotową listę z map — nazwa, kategoria, liczba opinii. Strona nie bierze wtedy udziału w ogóle.</li>
          <li><b>Odpowiedzi na pytania Państwa klientów.</b> Można mieć technicznie idealną stronę i nie zostać wymienionym ani razu — widać to na ośmiu takich przypadkach w <a href="/badanie/">badaniu 120 stron</a>.</li>
        </ul>
        <p class="narrow">
          Pełny pomiar obejmuje wszystkie trzy warstwy: podstrony, wizytówkę
          i realne pytania zadane w ChatGPT, Perplexity i Gemini — z zapisem,
          kto jest wymieniany zamiast Państwa.
        </p>
        <a class="btn" href="/#konsultacja" data-modal="pomiar">Zamów raport szczegółowy</a>
        <p class="small dim">Sprawdzenie bezpłatnie: czy ChatGPT wchodzi na stronę, czy widzi tekst, dane firmy i ceny. Raport szczegółowy 500 zł — wszystkie podstrony i pytania klientów w trzech asystentach. <a href="/cennik/">Cennik →</a></p>
      </div>
      <?php endif; ?>

      <?php if ($problems > 0): ?>
      <div class="cta">
        <div class="eyebrow">Co dalej</div>
        <h2>Chcą Państwo zobaczyć całość?</h2>
        <p class="narrow">
          Pełny raport obejmuje wszystkie podstrony, każdy test powtórzony trzy razy
          oraz pytania Państwa klientów zadane w ChatGPT, Perplexity i Gemini —
          z zapisem, kto jest wymieniany zamiast Państwa.
        </p>
        <a class="btn" href="/#konsultacja" data-modal="pomiar">Zamów raport szczegółowy</a>
        <p class="small dim">Sprawdzenie bezpłatnie: czy ChatGPT wchodzi na stronę, czy widzi tekst, dane firmy i ceny. Raport szczegółowy 500 zł — wszystkie podstrony i pytania klientów w trzech asystentach. <a href="/cennik/">Cennik →</a></p>
      </div>
      <?php endif; ?>
    </div>
  </section>
<?php endif; ?>

  <section>
    <div class="stack-lg">
      <div class="stack narrow">
        <div class="eyebrow">Czego ten test nie sprawdza</div>
        <h2>Klient pyta na pięć różnych sposobów</h2>
        <p class="dim">
          Od typu pytania zależy, skąd asystent bierze odpowiedź — i czy Państwa
          strona w ogóle bierze w tym udział. To najczęstsze nieporozumienie w tym temacie.
        </p>
      </div>

      <div class="tbl">
        <table>
          <thead>
            <tr><th>Jak pyta klient</th><th>Skąd asystent bierze odpowiedź</th><th>Co decyduje</th></tr>
          </thead>
          <tbody>
            <tr>
              <td><b>„znajdź dobrego X w Katowicach"</b><br><span class="small dim">pytanie ogólne</span></td>
              <td>baza miejsc Google</td>
              <td>wizytówka: ocena, liczba opinii, kategoria — <b>strona nie bierze udziału</b></td>
            </tr>
            <tr>
              <td><b>„ile kosztuje X"</b><br><span class="small dim">pytanie o cenę</span></td>
              <td>wyszukiwanie po stronach</td>
              <td>opublikowane kwoty — cytowani są ci, którzy podali konkret</td>
            </tr>
            <tr>
              <td><b>„X czynne w sobotę", „bezbólowo", „bez glutenu"</b><br><span class="small dim">pytanie o cechę</span></td>
              <td>strony i opinie</td>
              <td>czy ta cecha jest gdziekolwiek napisana słowami</td>
            </tr>
            <tr>
              <td><b>„firma A czy firma B"</b><br><span class="small dim">porównanie</span></td>
              <td>strony obu firm plus portale</td>
              <td>kto ma więcej konkretów do porównania</td>
            </tr>
            <tr>
              <td><b>„na kiedy najbliższy termin", „czy dojeżdżacie do…"</b><br><span class="small dim">pytanie o warunki</span></td>
              <td>strona, jeśli jest tam odpowiedź</td>
              <td>zwykle nikt tego nie pisze — wygrywa pierwszy, kto napisze</td>
            </tr>
          </tbody>
        </table>
      </div>

      <p class="narrow">
        <b>Reguła:</b> im bardziej konkretne pytanie, tym więcej zależy od Waszej strony.
        Pierwsze pytanie wygrywa wizytówka Google. Pozostałe cztery — treść, której
        asystent może użyć jako cytatu.
      </p>
    </div>
  </section>

  <section>
    <div class="stack-lg">
      <div class="stack narrow">
        <div class="eyebrow">Mechanika cen</div>
        <h2>Dlaczego brak ceny kosztuje najwięcej</h2>
      </div>

      <div class="stack narrow">
        <p>
          Asystent nie zgaduje kwot. Jeśli w pytaniu pada „ile kosztuje", szuka
          w tekście liczby z walutą — i cytuje tę stronę, na której ją znalazł.
          Nie ma liczby, nie ma cytatu.
        </p>
        <p>
          Firmie bez cen przydarza się jedna z dwóch rzeczy. Albo asystent ją
          pomija i wymienia konkurencję, albo — co gorsza — <b>wymienia ją, ale
          widełki cenowe bierze ze strony konkurenta</b>. Wtedy to konkurent
          ustala, ile zdaniem asystenta kosztuje Wasza praca.
        </p>
      </div>

      <div class="grid grid-2">
        <div class="card">
          <span class="tag">Przypadek z pomiaru</span>
          <h3>Pierwsze miejsce, cudze ceny</h3>
          <p class="dim small">
            Firma fotowoltaiczna ze Śląska: w odpowiedzi ChatGPT wymieniona
            <b>jako pierwsza</b> — najlepsze opinie w regionie. Ale widełki
            cenowe w tej samej odpowiedzi pochodzą ze stron dwóch konkurentów.
            Na jej podstronach o fotowoltaice nie było ani jednej liczby;
            u cytowanego konkurenta — kilkadziesiąt, z czego większość
            w jednym artykule „ile kosztuje instalacja".
          </p>
        </div>
        <div class="card">
          <span class="tag">Co z tym zrobić</span>
          <h3>Nie musicie ujawniać wszystkiego</h3>
          <p class="dim small">
            Nie chodzi o pełny cennik dla konkurencji. Wystarczą <b>widełki
            przypisane do konkretnego zakresu</b>: „instalacja 10 kW — od 28 do 42 tys. zł",
            „przegląd — 250 zł". Asystent potrzebuje liczby powiązanej z usługą.
            Sama kwota gdzieś w tekście, bez kontekstu, nie wystarcza — widać to na firmie, która miała dziewięć cen i mimo to nie była cytowana.
          </p>
        </div>
      </div>

      <p class="small dim narrow">
        Test liczy tylko wzmianki o kwocie na stronie głównej. To zgrubny
        wskaźnik — pełny pomiar obejmuje podstrony z ofertą i to, czy kwota
        jest powiązana z konkretną usługą. <a href="/dlaczego/">Więcej o mechanizmach →</a>
      </p>
    </div>
  </section>


</div>

<footer>
  <div class="wrap">

    <div class="foot-top">
      <div class="foot-block">
        <div class="foot-eyebrow">Zasięg działania</div>
        <div class="foot-name">Katowice &middot; Śląsk</div>
        <div class="foot-line">Cała Polska — obsługa zdalna, rozmowa przez telefon albo wideo.</div>
        <span class="foot-tag">Odpowiedź w jeden dzień roboczy</span>
      </div>

      <div class="foot-block">
        <div class="foot-eyebrow">Czym się zajmuję</div>
        <div class="foot-line">Pomiar widoczności strony w ChatGPT, Perplexity i Gemini</div>
        <div class="foot-line">Naprawa tego, co blokuje roboty AI</div>
        <div class="foot-line">Budowa stron gotowych pod odczyt przez AI</div>
        <div class="foot-line">Comiesięczna kontrola i raport</div>
      </div>

      <div class="foot-block">
        <div class="foot-eyebrow">Zasady</div>
        <div class="foot-line">Sprawdzenie strony bezpłatnie: czy ChatGPT na nią wchodzi, czy widzi tekst, dane firmy i ceny.</div>
        <div class="foot-line">Raport szczegółowy 500 zł: wszystkie podstrony, każdy test trzy razy, pytania klientów w trzech asystentach.</div>
        <div class="foot-line">Wycena naprawy przed pracami, nie w trakcie.</div>
        <div class="foot-line">Bez obietnic miejsca w odpowiedziach AI.</div>
        <div class="foot-line">Nazwy firm z pomiarów nie są publikowane.</div>
      </div>
    </div>

    <div class="foot-mid">
      <a class="foot-logo" href="/">visible<em>in</em>ai</a>

      <nav class="foot-nav">
        <a href="/">Strona główna</a>
        <a href="/test/">Bezpłatny test</a>
        <a href="/dlaczego/">Dlaczego AI Cię nie widzi</a>
        <a href="/badanie/">Badanie 120 stron</a>
        <a href="/strony/">Strony www</a>
        <a href="/cennik/">Cennik</a>
        <a href="/faq/">FAQ</a>
        <a href="/#konsultacja">Kontakt</a>
      </nav>

      <div class="foot-social">
        <a href="mailto:kontakt@visibleinai.pl" aria-label="E-mail" title="E-mail">
          <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M20 4H4a2 2 0 0 0-2 2v12a2 2 0 0 0 2 2h16a2 2 0 0 0 2-2V6a2 2 0 0 0-2-2zm0 4.24-8 4.99-8-4.99V6l8 5 8-5v2.24z"/></svg>
        </a>
        </div>
    </div>

    <div class="foot-bottom">
      <div class="foot-contacts">
        <a href="/#konsultacja" data-modal="inne">Formularz kontaktowy</a>
        <span class="sep">&middot;</span>
        <a href="mailto:kontakt@visibleinai.pl">kontakt@visibleinai.pl</a>
      </div>
      <p>&copy; 2026 Visible in AI &middot; Katowice</p>
      <p>Metoda i pomiary są jawne celowo — każde zdanie na tej stronie można sprawdzić samodzielnie.</p>
    </div>

  </div>
</footer>

<script src="/assets/modal.js?v=3" defer></script>
</body>
</html>
