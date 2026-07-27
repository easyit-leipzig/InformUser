# InformUser: develop und produce

## develop

Der Ordner `develop` ist der vollständige Entwicklungsstand. Er verwendet die lokale Datenbank `easyit_leipzig` mit XAMPP-Standardzugang und Mailpit als Sendmail-Ersatz. Git-Metadaten, Testseiten, Testanhänge und Entwicklungsprotokolle dürfen hier vorhanden sein.

## produce

Der Ordner `produce` ist der bereinigte Serverstand. Er verwendet die vorhandene Server-Datenbankkonfiguration und das systemweite Sendmail. Der Stand enthält weder einen `.git`-Ordner noch sonstige Git-Steuerdateien. Testanhänge, Test-TODO-Seiten, vorhandene Laufzeit-Uploads und Protokollinhalte wurden entfernt.

## Installation

Für die lokale Arbeit nur den Inhalt von `develop` verwenden. Für den Server ausschließlich den Inhalt von `produce` hochladen. Die Ordner `logs` und `runtime_uploads` müssen für PHP beschreibbar bleiben.
