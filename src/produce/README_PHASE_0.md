# InformUser – Phase 0

## Ziel

Diese Umgebung bildet den unveränderten Ausgangsstand der Klassen `InformUser.php` und `Message.php` ab. Die Dateien können anschließend phasenweise bearbeitet und gegen dieselben Testfälle geprüft werden.

## Datenbank

Datenbankname: `easyit_leipzig`

Importreihenfolge:

1. `sql/00_create_database.sql`
2. `sql/01_create_tables.sql`
3. `sql/02_insert_example_data.sql`
4. optional `sql/03_verify_phase_0.sql`

Enthaltene Tabellen:

- `role`
- `user`
- `account`
- `message`
- `message_user`

Die Struktur berücksichtigt sämtliche Spalten, auf die die beiden gelieferten Klassen zugreifen.

## Installation unter XAMPP

1. Den Ordner beispielsweise nach `C:\xampp\htdocs\InformUser_Phase_0` kopieren.
2. Die SQL-Dateien in phpMyAdmin in der angegebenen Reihenfolge importieren.
3. Falls nötig, Zugangsdaten in `library/php/classes/config.php` anpassen.
4. Im Browser öffnen:

   `http://localhost/InformUser_Phase_0/library/php/classes/test_runner.php`

## Sicherer E-Mail-Test

Die mitgelieferte PHPMailer-Testklasse versendet keine echte E-Mail. Jeder Versand wird als JSON-Datensatz in `logs/mail.log` geschrieben.

Damit kann die bestehende Klasse ohne SMTP-Zugang getestet werden. In einer späteren Phase wird der Adapter gegen die echte PHPMailer-Installation oder Mailpit ausgetauscht.

## Bekannte Abhängigkeiten von Message.php

Damit die unveränderte Klasse funktioniert, enthält die Testumgebung zusätzlich:

- `functions.php`
- `classes/User.php`
- `library/ini/settings.ini`
- Sessionwert `$_SESSION['user_id']`

## Phase-0-Abnahmekriterien

- Datenbankverbindung zeigt `easyit_leipzig`.
- Vier Rollen und sieben Benutzer werden angezeigt.
- Einzel- und Rollenempfänger können geladen werden.
- E-Mail-Tests erzeugen Einträge in `logs/mail.log`.
- Interne Tests erzeugen Datensätze in `message` und `message_user`.
- Beide Originalklassen bleiben unverändert.

## Zentrale index.php

Nach dem Import der SQL-Dateien wird die Testumgebung jetzt ausschließlich über die Projektwurzel geöffnet:

`http://localhost/InformUser_Phase_0/`

Die `index.php` bietet:

- Prüfung der Verbindung zu `easyit_leipzig`
- Anzeige aller Tabellenzähler
- dynamische Auswahl von Absenderrolle oder Absenderbenutzer
- dynamische Auswahl von Empfängerrolle oder Einzelbenutzer
- Test der Modi `email`, `message`, `both` und `intelligent`
- frei bearbeitbare Betreffzeilen und HTML-Inhalte
- Auswertung der tatsächlich erzeugten Datensätze
- Anzeige der letzten internen Nachrichten
- Anzeige und Löschung des simulierten E-Mail-Protokolls

Der bisherige `test_runner.php` bleibt als einfacher technischer Direkt-Test erhalten.

## Korrigierte zentrale Transportkonfiguration

Die Datei `InformUser.php` bleibt in Phase 0 strukturell unverändert. Sie erzeugt weiterhin ein Objekt der Klasse `PHPMailer\\PHPMailer\\PHPMailer` und ruft dessen `send()`-Methode auf.

Die lokale Transportkonfiguration liegt ausschließlich in:

`library/php/classes/mail_transport.php`

Voreinstellung für die bekannte XAMPP-/Mailpit-Installation:

```php
'sendmail_command' => 'D:\\xampp\\mailpit\\mailpit.exe sendmail -S 127.0.0.1:1025'
```

Mailpit muss vor dem Test gestartet sein. Die Oberfläche ist normalerweise erreichbar unter:

`http://localhost:8025`

Auf einem Produktivserver wird nur der Eintrag `sendmail_command` auf den dort vorhandenen Sendmail-Aufruf geändert, beispielsweise:

```php
'sendmail_command' => '/usr/sbin/sendmail -bs'
```

Wichtig: Die Transportanpassung erfolgt in Phase 0 außerhalb von `InformUser.php`. Damit bleibt der Ausgangsstand der zu überarbeitenden Klasse unverändert und kann in jeder späteren Phase gegen dieselbe Testoberfläche geprüft werden.

## Phase 0.2 – Versand mit Dateianhängen

Die Testoberfläche unterstützt jetzt bis zu fünf Dateianhänge pro Testversand.
Jede Datei darf höchstens 10 MB groß sein. Zulässige Endungen:

- PDF, TXT, CSV
- JPG, JPEG, PNG, GIF
- DOC, DOCX
- XLS, XLSX
- ZIP

Der Transport bleibt unverändert:

```text
InformUser.php -> PHPMailer -> Sendmail -> Mailpit
```

Die Erweiterung ist rückwärtskompatibel. Bestehende Aufrufe von `sendUserInfo()`
ohne fünften Parameter funktionieren weiterhin. Anhänge werden optional als Array
übergeben:

```php
$attachments = [
    [
        'path' => 'C:/xampp/htdocs/InformUser_Phase_0/test_attachments/anhang_test.txt',
        'name' => 'anhang_test.txt'
    ]
];

$inform->sendUserInfo(
    $titleEmail,
    $titleMessage,
    $contentEmail,
    $contentMessage,
    $attachments
);
```

### Test

1. `index.php` öffnen.
2. Versandmodus `E-Mail` oder `Beide Kanäle` wählen.
3. Unter **Dateianhänge** eine oder mehrere Dateien auswählen.
4. Test ausführen.
5. Mailpit unter `http://localhost:8025` öffnen.
6. Nachricht öffnen und Dateinamen, Dateigröße und Downloadbarkeit prüfen.

Die hochgeladenen temporären Dateien werden nach dem Versand gelöscht.


## Phase 0.2.1 – Anhangslimit

Die Testoberfläche akzeptiert jetzt maximal 20 Anhänge pro Versand. Jede Datei darf weiterhin höchstens 10 MB groß sein. Bei 21 oder mehr Dateien wird der Versand mit einer verständlichen Fehlermeldung abgebrochen.

Für große Sammeluploads müssen in der lokalen `php.ini` insbesondere `max_file_uploads`, `post_max_size` und `upload_max_filesize` ausreichend hoch eingestellt sein. Empfohlene Testwerte:

```ini
max_file_uploads = 20
upload_max_filesize = 10M
post_max_size = 220M
```

Nach Änderungen an der `php.ini` muss Apache neu gestartet werden.
