# Korrigierte Serverversion

## Behobene Fehler

- Keine Tokenprüfung mehr.
- `check_mail_server.php` im Hauptverzeichnis leitet auf den geschützten Administratorbereich weiter.
- Echte Anmeldung über `admin/login.php`.
- Administratorrolle wird bei jedem Aufruf aus `user`, `account` und `role` geprüft.
- PHPMailer liegt genau unter `library/php/classes/PHPMailer/`.
- Die PHPMailer-Dateien werden aus den Klassen heraus relativ zum Klassenverzeichnis geladen.

## PHPMailer-Struktur

```
library/php/classes/
├── InformUser.php
├── Message.php
└── PHPMailer/
    ├── Exception.php
    └── PHPMailer.php
```

## Bestehende Datenbank aktualisieren

`sql/04_admin_login_existing_db.sql` importieren.

## Anmeldung

- Benutzername: `admin`
- Passwort: `admin`

Danach im Browser öffnen:

```
/check_mail_server.php
```

Das Skript leitet automatisch auf `/admin/check_mail_server.php` und bei fehlender Anmeldung auf `/admin/login.php` weiter.

## Alfahosting

In `library/php/classes/config.php` die echten MySQL-Zugangsdaten eintragen. Der Absender für Testmails muss eine zur eigenen Domain gehörende E-Mail-Adresse sein.

Nach dem erfolgreichen Test das Standardpasswort ändern.
