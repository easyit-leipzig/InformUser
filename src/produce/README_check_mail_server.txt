CHECK_MAIL_SERVER.PHP – KURZANLEITUNG
=====================================

1. check_mail_server.php in einem Texteditor öffnen.
2. $accessToken durch ein langes zufälliges Token ersetzen.
3. $defaultFromEmail auf eine existierende Adresse Ihrer eigenen Domain setzen.
4. Falls PHPMailer nicht automatisch gefunden wird, $phpMailerAutoload setzen.
5. Datei zusammen mit PHPMailer auf den Alfahosting-Webspace laden.
6. Aufruf:
   https://ihre-domain.de/pfad/check_mail_server.php?token=IHR-TOKEN
7. Zuerst die Diagnosewerte prüfen.
8. Empfängeradresse und Domain-Absender eintragen.
9. Haupttest: "PHPMailer isSendmail() testen".
10. Testmail samt Anhang und Umlauten im Zielpostfach prüfen.
11. Danach optional PHPMailer isMail() und PHP mail() vergleichen.
12. Nach Abschluss check_mail_server.php und check_mail_server.log löschen.

PHPMailer-Suche
---------------
Das Skript sucht automatisch unter anderem in:
- ./vendor/autoload.php
- ../vendor/autoload.php
- ./PHPMailer/vendor/autoload.php
- ./PHPMailer/src/
- ./library/php/classes/PHPMailer/src/

Wichtiger Hinweis
-----------------
Ein erfolgreicher PHP-Rückgabewert bestätigt nur die Übergabe an das lokale
Mailsystem. Prüfen Sie die tatsächliche Zustellung und die empfangenen Header.
