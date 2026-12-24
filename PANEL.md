# Panel admina — sewingataga.co.uk/panel

Prosty panel po polsku (PHP, bez bazy danych) do:

- włączania banera o zamknięciu sklepu (szablon **Święta** z gwiazdką i życzeniami albo **Urlop**),
- edycji godzin otwarcia (status „Open now” w hero, okienko z godzinami, sekcja z mapą),
- zmiany cen w sekcji Pricing,
- synchronizacji godzin otwarcia („Godziny regularne”) i dni zamknięcia („Godziny specjalne”) z wizytówką Google Business Profile.

## Jak to działa

- Domyślne ceny, godziny otwarcia i baner są w `src/data/site-settings.json` (wbudowane w stronę przy buildzie).
- Panel zapisuje zmiany na serwerze w `panel/data/settings.json`.
- Strona przy każdym wejściu pobiera aktualne ustawienia z `/panel/api/settings.php`,
  więc **„Zapisz” w panelu = zmiana od razu na produkcji**, bez ponownego builda.
- Jeśli API nie odpowie, strona pokazuje wartości wbudowane (nic się nie psuje).
- Baner pokazuje się od momentu zapisu do ostatniego dnia zamknięcia włącznie i znika sam w dniu ponownego otwarcia (czas UK).

## Pierwsze wdrożenie (jednorazowo)

1. `npm run build`
2. Wgrywanie jest automatyczne, patrz „Wgrywanie na serwer” niżej.
   Razem z nią trafi katalog `panel/` (z plikami `.htaccess`).
3. Plik `public/panel/setup-key.php` (nie jest w gicie) zawiera jednorazowy klucz instalacyjny
   i trafia na serwer razem z `dist/panel/`.
4. Wejdź na `https://sewingataga.co.uk/panel/setup.php`, wpisz klucz i utwórz dwa konta
   (równe uprawnienia). Strona instalacji blokuje się sama po utworzeniu kont.
5. Usuń `panel/setup-key.php` z serwera.

Przy kolejnych wdrożeniach `dist/` nie nadpisze danych panelu (`panel/data/*.json` powstają tylko na serwerze).

## Google Business Profile

1. Google Cloud Console → włącz **My Business Account Management API** i **My Business Business Information API**.
2. Projekt musi mieć przyznany dostęp do API Business Profile (formularz Google; bez niego limit zapytań = 0).
3. OAuth consent screen: status **In production** (w trybie „Testing” połączenie wygasa po 7 dniach).
4. Credentials → OAuth client ID (Web application) → Authorized redirect URI:
   `https://sewingataga.co.uk/panel/google-callback.php`
5. W panelu: zakładka **Google** → „Ustawienia techniczne” → wpisz Client ID i Client secret → **Połącz z Google**.

Po „Opublikuj baner” panel pyta „Czy opublikować też na profilu firmy w Google?”. Bez odpowiedzi „Tak” nic nie wysyła.
Po „Tak” ponawia wysyłkę sam (przy wejściu do panelu i w tle przy odwiedzinach strony), aż Google ją przyjmie.
Wyłączenie banera usuwa z Google dni zamknięcia, które dodał panel.
Dni zamknięcia wpisane ręcznie w Google zostają; panel dopisuje tylko brakujące. Specjalne godziny otwarcia w dniach zamknięcia są zastępowane.
Zapis w zakładce **Godziny** nadpisuje godziny regularne w Google tym, co jest w panelu.

## Facebook (publikacja banera)

1. developers.facebook.com → **Moje aplikacje → Utwórz aplikację**, przypadek użycia **„Zarządzaj wszystkim na stronie”**
   (uprawnienia `pages_show_list`, `pages_manage_posts`, `pages_read_engagement`). Aplikacja może zostać w trybie
   deweloperskim: publikujemy tylko na własnej stronie, a łączy się administrator aplikacji, więc App Review nie jest potrzebny.
2. Logowanie przez Facebooka → Ustawienia → **Valid OAuth Redirect URIs**:
   `https://sewingataga.co.uk/panel/facebook-callback.php`
3. W panelu: zakładka **Facebook** → „Ustawienia techniczne” → App ID i App secret → **Połącz z Facebookiem** → zaznacz stronę firmy.

Po opublikowaniu banera (i po pytaniu o Google) panel pyta „Czy opublikować też na Facebooku?”. Treść dobiera się do szablonu
(Święta / Urlop), można ją poprawić, a po publikacji panel pokazuje link do posta.

## Galeria, wiadomości, opinie, statystyki

- **Galeria**: zdjęcia z panelu trafiają do `/uploads/gallery/` (poza `dist/`, więc wdrożenie ich nie nadpisuje) i są
  dopisywane na górze kolumn w sekcji Gallery na stronie. Telefon zmniejsza zdjęcie przed wysłaniem, serwer zapisuje je jako WebP.
- **Wiadomości**: formularz kontaktowy najpierw zapisuje wiadomość przez `/panel/api/message.php`, potem wysyła maila
  przez `/api/contact.php`. Wiadomości starsze niż 12 miesięcy usuwają się same.
- **Opinie**: Business Profile API v4 (`accounts/*/locations/*/reviews`), odświeżane najwyżej co 6 godzin; można odpowiadać z panelu.
  Wymaga zatwierdzonego dostępu do API (do tego czasu zakładka pokazuje komunikat).
- **Statystyki**: `/panel/api/track.php` liczy wyświetlenia i kliknięcia (telefon, e-mail, WhatsApp, dojazd) bez ciasteczek;
  unikalnych odwiedzających liczy dzienny, solony skrót IP+przeglądarka, kasowany następnego dnia.

## Pliki

- `public/panel/` — panel (PHP), `lib/` i `data/` są zablokowane dla przeglądarki.
- `src/lib/site-settings.ts` — typy, pobieranie ustawień, daty.
- `src/pages/panel/defaults.json.ts` — buduje `panel/defaults.json` (punkt startowy panelu).

## Wgrywanie na serwer (GitHub Actions)

Każdy push na `main` buduje stronę (`.github/workflows/deploy.yml`) i odkłada gotową wersję na gałęzi `deploy`.
Potem serwer sam ją stamtąd pobiera (`/panel/update.php`). Nie potrzeba do tego żadnych haseł.
Aktualizacja niczego nie usuwa i nie rusza: `panel/data`, `panel/setup-key.php`, `uploads`, `api`.
