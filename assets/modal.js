/* Modal z formularzem kontaktowym — wstrzykiwany na każdej stronie */
(function () {
  "use strict";

  var USLUGI = [
    ["pomiar",  "Sprawdzenie strony"],
    ["naprawa", "Naprawa strony"],
    ["strona",  "Nowa strona"],
    ["opieka",  "Opieka miesięczna"],
    ["inne",    "Nie wiem jeszcze"]
  ];

  function chips(sel) {
    return USLUGI.map(function (u, i) {
      var id = "mu_" + u[0];
      var checked = (sel ? u[0] === sel : i === 0) ? " checked" : "";
      return '<input type="radio" name="usluga" id="' + id + '" value="' + u[0] + '"' + checked + '>' +
             '<label for="' + id + '">' + u[1] + "</label>";
    }).join("");
  }

  function build(sel) {
    var d = document.createElement("div");
    d.className = "modal-back";
    d.id = "kontaktModal";
    d.innerHTML =
      '<div class="modal-box" role="dialog" aria-modal="true" aria-labelledby="mTitle">' +
        '<button class="modal-close" type="button" aria-label="Zamknij">✕</button>' +
        '<form class="form-card" id="mForm" novalidate>' +
          '<div class="eyebrow">Bezpłatna konsultacja</div>' +
          '<div>' +
            '<h2 id="mTitle" style="font-size:1.8rem">Porozmawiajmy<br>o Państwa stronie</h2>' +
            '<p class="intro" style="margin-top:.6rem">Odpowiedź w ciągu jednego dnia roboczego. ' +
            'Bez zobowiązań. Wynik zbiorczy — ocenę widoczności strony w AI — przesyłam bezpłatnie; ' +
            'raport szczegółowy z listą przyczyn kosztuje 500 zł.</p>' +
          '</div>' +
          '<div class="honey" aria-hidden="true"><label>Nie wypełniaj<input type="text" name="firma_www" tabindex="-1" autocomplete="off"></label></div>' +
          '<div>' +
            '<span class="f-label">Imię</span>' +
            '<input class="f-input" type="text" name="imie" placeholder="np. Anna Kowalska" required autocomplete="given-name">' +
          '</div>' +
          '<div>' +
            '<span class="f-label">Telefon / WhatsApp</span>' +
            '<div class="f-phone">' +
              '<span class="cc">🇵🇱 +48</span>' +
              '<input class="f-input" type="tel" name="tel" placeholder="600 000 000" autocomplete="tel">' +
            "</div>" +
          "</div>" +
          '<div>' +
            '<span class="f-label">E-mail <span class="opt">(opcjonalnie)</span></span>' +
            '<input class="f-input" type="email" name="email" placeholder="adres@firma.pl" autocomplete="email">' +
          "</div>" +
          '<div>' +
            '<span class="f-label">Adres Państwa strony <span class="opt">(opcjonalnie)</span></span>' +
            '<input class="f-input" type="text" name="strona" placeholder="twojafirma.pl" style="font-family:var(--mono)">' +
          "</div>" +
          '<div>' +
            '<span class="f-label">Czego dotyczy sprawa</span>' +
            '<div class="chips">' + chips(sel) + "</div>" +
          "</div>" +
          '<label class="consent" style="display:flex;gap:.7rem;align-items:flex-start;font-size:.88rem;color:var(--ink-soft)">' +
            '<input type="checkbox" name="zgoda" value="1" required style="margin-top:.25rem;flex-shrink:0">' +
            "<span>Zgadzam się na kontakt w tej sprawie. Dane służą wyłącznie do odpowiedzi.</span>" +
          "</label>" +
          '<div id="mAlert"></div>' +
          '<button class="btn btn-wide" type="submit">Wyślij zgłoszenie →</button>' +
          '<div class="trust"><span class="tick">✓</span><span>Bez spamu · Odpowiedź w jeden dzień roboczy · Dane nie trafiają na listy wysyłkowe</span></div>' +
        "</form>" +
      "</div>";
    document.body.appendChild(d);
    return d;
  }

  var modal = null;

  function open(sel) {
    if (!modal) {
      modal = build(sel);
      modal.querySelector(".modal-close").addEventListener("click", close);
      modal.addEventListener("click", function (e) { if (e.target === modal) close(); });
      modal.querySelector("#mForm").addEventListener("submit", submit);
    } else if (sel) {
      var r = modal.querySelector('input[name="usluga"][value="' + sel + '"]');
      if (r) r.checked = true;
    }
    modal.classList.add("open");
    document.body.classList.add("modal-open");
    var first = modal.querySelector('input[name="imie"]');
    if (first) setTimeout(function () { first.focus(); }, 60);
  }

  function close() {
    if (!modal) return;
    modal.classList.remove("open");
    document.body.classList.remove("modal-open");
  }

  function submit(e) {
    e.preventDefault();
    var form = e.target;
    var btn = form.querySelector('button[type="submit"]');
    var box = form.querySelector("#mAlert");
    btn.disabled = true;
    btn.textContent = "Wysyłam…";
    box.innerHTML = "";

    var fd = new FormData(form);
    fd.append("skad", location.pathname);

    fetch("/assets/form.php", { method: "POST", body: fd })
      .then(function (r) { return r.json(); })
      .then(function (res) {
        if (res.ok) {
          form.innerHTML =
            '<div class="eyebrow">Wysłane</div>' +
            "<h2 style=\"font-size:1.7rem\">Dziękuję — wiadomość dotarła</h2>" +
            '<p class="intro">Odpowiedź w ciągu jednego dnia roboczego. ' +
            '</p>' +
            '<div class="trust"><span class="tick">✓</span><span>W międzyczasie można sprawdzić stronę <a href="/test/">bezpłatnym testem</a>.</span></div>';
        } else {
          box.innerHTML = '<div class="alert bad"><ul><li>' +
            res.errors.map(function (x) { return String(x).replace(/</g, "&lt;"); }).join("</li><li>") +
            "</li></ul></div>";
          btn.disabled = false;
          btn.textContent = "Wyślij zgłoszenie →";
        }
      })
      .catch(function () {
        box.innerHTML = '<div class="alert bad">Nie udało się wysłać. Proszę napisać na ' +
          '<a href="mailto:kontakt@visibleinai.pl">kontakt@visibleinai.pl</a>.</div>';
        btn.disabled = false;
        btn.textContent = "Wyślij zgłoszenie →";
      });
  }

  document.addEventListener("keydown", function (e) {
    if (e.key === "Escape") close();
  });

  document.addEventListener("click", function (e) {
    var t = e.target.closest("[data-modal]");
    if (!t) return;
    e.preventDefault();
    open(t.getAttribute("data-modal") || "");
  });

  window.openKontakt = open;
})();

/* Formularz na stronie głównej — ta sama obsługa co modal */
(function () {
  "use strict";
  var form = document.getElementById("leadForm");
  if (!form) return;

  form.addEventListener("submit", function (e) {
    e.preventDefault();
    var btn = form.querySelector('button[type="submit"]');
    var box = document.getElementById("leadAlert");
    btn.disabled = true;
    btn.textContent = "Wysyłam…";
    box.innerHTML = "";

    var fd = new FormData(form);
    fd.append("skad", "strona główna");

    fetch("/assets/form.php", { method: "POST", body: fd })
      .then(function (r) { return r.json(); })
      .then(function (res) {
        if (res.ok) {
          form.innerHTML =
            '<div class="eyebrow">Wysłane</div>' +
            '<h3 style="font-size:1.5rem">Dziękuję — wiadomość dotarła</h3>' +
            '<p class="intro">Odpowiedź w ciągu jednego dnia roboczego. ' +
            '</p>' +
            '<div class="trust"><span class="tick">✓</span><span>W międzyczasie można sprawdzić stronę <a href="/test/">bezpłatnym testem</a>.</span></div>';
        } else {
          box.innerHTML = '<div class="alert bad"><ul><li>' +
            res.errors.map(function (x) { return String(x).replace(/</g, "&lt;"); }).join("</li><li>") +
            "</li></ul></div>";
          btn.disabled = false;
          btn.textContent = "Poproś o kontakt →";
        }
      })
      .catch(function () {
        box.innerHTML = '<div class="alert bad">Nie udało się wysłać. Proszę napisać na ' +
          '<a href="mailto:kontakt@visibleinai.pl">kontakt@visibleinai.pl</a>.</div>';
        btn.disabled = false;
        btn.textContent = "Poproś o kontakt →";
      });
  });
})();
