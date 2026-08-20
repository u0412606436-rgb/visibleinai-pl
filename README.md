# visibleinai.pl

Сайт послуги з підготовки сайтів до видимості в AI-пошуку — ChatGPT Search,
Perplexity, Bing Copilot, Google AI Overviews. Katowice, Polska.

**Живий сайт:** https://visibleinai.pl

## Що всередині

| шлях | що це |
|---|---|
| `index.html` | головна: пояснення проблеми, форма консультації |
| `dlaczego/` | чому AI не бачить сайт — п'ять причин простою мовою |
| `cennik/` | тарифи з відкритими цінами |
| `faq/` | десять питань із розміткою FAQPage |
| `test/index.php` | безкоштовна перевірка сайту на доступ AI-ботам |
| `badanie/` | дослідження 120 сайтів Сілезії |
| `strony/` | створення сайту з нуля |
| `assets/form.php` | обробник форми: honeypot, обмеження за IP, RODO-згода |

## Технічно

Статичний HTML і PHP без фреймворків і збірки — файли кладуться на хостинг як є.

- `robots.txt` розділяє пошукових ботів AI (дозволені) і тренувальні (заблоковані)
- `llms.txt` — короткий опис послуг для мовних моделей
- `sitemap.xml` подається в пошукові системи
- сторінки віддаються за 0.15 с без JavaScript-рендерингу
- підтримка світлої та темної теми через `prefers-color-scheme`

## Перевірка доступу ботів

```bash
curl -A "OAI-SearchBot/1.0" -o /dev/null -w "%{http_code}\n" https://visibleinai.pl/
curl -A "PerplexityBot/1.0" -o /dev/null -w "%{http_code}\n" https://visibleinai.pl/
```

Обидва мають повертати `200` і повний HTML.
