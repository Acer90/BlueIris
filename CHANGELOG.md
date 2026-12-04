# Unveröffentlicht

## Neu

- Die Bibliothek wird im GitHub-Repository [Burki24/BlueIris](https://github.com/Burki24/BlueIris) weitergeführt. Als Autoren sind Swen Babenschneider und Burkhard Kneiseler aufgeführt.
- Diese Bibliotheksversion setzt IP-Symcon 9.0 oder höher voraus. Aktualisiere eine ältere Symcon-Installation vor dem Wechsel auf diesen Stand.
- Gateway und MJPEG-Stream können über HTTPS mit Zertifikatsprüfung verbunden werden. Vorhandene Stream-Medien lassen sich über ihre bisherige Medien-ID auf die neue Adresse umstellen.
- Das Gateway kann ein öffentliches PEM-Zertifikat für die HTTPS-API und die Prüfung von MJPEG-Streams verwenden.
- In der Symcon-Konsole lässt sich eine öffentliche PEM-Zertifikatdatei ins Gateway-Formular laden. Das Gateway verwendet das Zertifikat nach dem Speichern mit **Übernehmen**.
- **Stream-Adresse aktualisieren** pflegt RTSPS für Symcon-Kacheln und HTTPS-MJPEG für IPSView in zwei Medienobjekten. Vorhandene Medien-IDs bleiben erhalten. Achtung: Wähle für bisher mit `Stream` verknüpfte IPSView-Ansichten einmal das Medium `MJPEG`.
- Die Systeminstanz zeigt die letzte erfolgreiche Blue-Iris-Verbindung, Kameras ohne Signal, die Anzahl der Warnungen und den Speicherstatus einschließlich Überbelegung an.
- Einzelkameras können ihre drei letzten Alarme mit Vorschaubild, KI-Ergebnis und Link zur Aufnahme in UI3 anzeigen.
- Die Systeminstanz übernimmt Blue-Iris-Profilnamen und bietet optional bestätigte Aktionen für temporären Profilwechsel, Halten und Fortsetzen des Zeitplans.
- Einzelkameras können in Symcon für 15 Minuten pausiert werden. Die optionale Kamerasteuerung kann außerdem manuelle Aufnahmen starten und stoppen und zeigt ihren bestätigten Zustand an.
- **Standbild abrufen** speichert für jede Einzelkamera ein aktuelles JPEG als eigenes Symcon-Bildmedium. Weitere Abrufe behalten die Medien-ID bei.
- Einzelkameras können neue Blue-Iris-Alarme per authentifiziertem WebHook als Symcon-Ereignisquelle mit Zeitpunkt, Kamera, Auslöser und KI-Ergebnis an Automationen weitergeben.
- Einzelkameras können neue Blue-Iris-Alarme optional über eine freigegebene Quelle an OpenHomeAlarm in derselben Symcon-Installation weiterleiten.

## Fixes

- Kameravariablen behalten ihre eingestellte Sichtbarkeit auch beim erneuten Übernehmen der Konfiguration.
- Neue Gateways warten auf die Serveradresse und den Benutzernamen. Die Verbindung wird nach erfolgreicher Blue-Iris-Anmeldung als hergestellt angezeigt.
- Fehlermeldungen beim Aktualisieren der Stream-Adresse und beim Abrufen eines Standbilds folgen der Sprache der Symcon-Konsole.
- Der Alarm-WebHook übergibt die empfangenen Alarmdaten korrekt an das Gateway und liefert den HTTP-Status zurück. Bestehende Zuordnungen zum erzeugten WebHook-Skript bleiben erhalten.
- Behebt veraltete PHP-Aufrufe und Parametersignaturen bei Verwendung von PHP 8.5.
- Gateway und System halten beim Start das eingestellte Abfrageintervall ein. Das Gateway beendet hängende HTTP-Anfragen und erneuert abgelaufene Sitzungen.
- Der Konfigurator ordnet Kameras und Systeminstanzen ihrem jeweiligen Blue-Iris-Gateway zu. Bereits eingerichtete Kameras bleiben auch ohne aktuelle Erkennung sichtbar.
- Kamerastatus wird nur an die Instanz mit dem passenden Kurznamen weitergegeben. Sonderzeichen in neu angelegten Stream-URLs werden korrekt kodiert.
- Kamera- und Systembefehle geben die dokumentierten PTZ- und Systemoptionen korrekt an Blue Iris weiter.
- **Stream-Medien Datei erstellen** ergänzt bei einem HTTPS-Gateway das fehlende MJPEG-Medium, wenn bereits ein RTSP- oder RTSPS-Medium existiert. Dessen Adresse und Medien-ID bleiben erhalten.
