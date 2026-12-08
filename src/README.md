# Quellcode

PHP-Code, der nie direkt aufgerufen wird (`.htaccess` sperrt den Ordner). Die Seiten in `public/` laden ihn über
`public/app_root.php` → `src/bootstrap.php`.

| Datei | Inhalt |
|---|---|
| `bootstrap.php` | Konfiguration laden, Zeitzone, Fehleranzeige, Composer-Autoload, Sicherheits-Header, `cfg()` |
| `helpers.php` | Datenbank (PDO), Ausgabe (`e()`), Session, CSRF, Login/Rollen, Mail, Log, Altersklassen, Formularfelder |
| `wertung.php` | Teilnehmerliste, Einzel-, Mannschafts- und Familienwertung |
| `zeitimport.php` | Prüfung der Zeilen beim Zeit-Import (ohne PhpSpreadsheet, damit testbar) |
| `excel.php` | Excel-Hilfen (PhpSpreadsheet): Zeile, Kopfzeile, Blatt, Download; Text immer als Text |
| `layout.php` | Seitenrahmen der öffentlichen Seiten |
| `admin_layout.php` | Seitenrahmen der Verwaltung, POST-Buttons mit Rückfrage |

Grundregeln: PHP 8.1 als Untergrenze; Datenbank nur über Prepared Statements; jede Ausgabe durch `e()`;
jedes POST-Formular mit `csrf_field()` und `csrf_check()`.
