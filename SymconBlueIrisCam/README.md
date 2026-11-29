# SymconBlueIrisCam

Dieses Modul dient zum Abrufen und Steuern einer einzeln Kamera in BlueIris.

## Dokumentation

**Inhaltsverzeichnis**

1. [Funktionsumfang](#1-funktionsumfang)
2. [Voraussetzungen](#2-voraussetzungen)
3. [Installation](#3-installation)
4. [Hinweise zur Verwendung](#4-hinweise-zur-verwendung)
5. [Einrichten](#5-einrichten)
6. [PHP-Befehlsreferenz](#6-php-befehlsreferenz)
7. [Parameter / Modul-Infos](#7-parameter--modul-infos)
8. [Datenaustausch](#8-datenaustausch)
9. [Anhang/Quelle](#9-anhang)
10. [Lizenz](#10-lizenz)

## 1. Funktionsumfang
  Dieses Modul dient zum Abrufen und Steuern einer einzeln Kamera in BlueIris. [Blue Iris Software](https://blueirissoftware.com/)

## 2. Voraussetzungen

  - IP-Symcon ab Version 9.0
  - angelegter Benutzer (Zur Konfiguration werden Adminrechten benötigt) in Blue Iris
  - Aktivierter Webserver der vom IP-Symcon Server aus erreichbar ist
 
## 3. Installation

   1. **Bibliothek hinzufügen**\
       `https://github.com/Acer90/SymconModule`  
        oder kostenlos im Modulstore unter "Blue Iris"
   2. Erstellen der Konfigurator Instance
   3. Konfiguration des Gateways
   4. Erstellen der Module über den Konfigurator

## 4. Hinweise zur Verwendung
Lege das Kameramodul über den Konfigurator an. **Stream-Medien Datei erstellen** legt die Medien unter der Kamerainstanz an. Bei einem HTTPS-Gateway entstehen zwei Medien.

- **Stream** (`Stream`) verwendet RTSPS für die Symcon-Kachel-Visualisierung.
- **MJPEG** (`MJPEG`) verwendet HTTPS für IPSView.

Ist nur ein RTSP- oder RTSPS-Medium mit dem Ident `Stream` vorhanden, ergänzt die Aktion bei einem HTTPS-Gateway das fehlende MJPEG-Medium. Die Adresse und die ID des vorhandenen Mediums bleiben gleich.

**Stream-Adresse aktualisieren** verwendet die aktuelle Gateway-Adresse und den Blue-Iris-Kurznamen der Kamera oder Gruppe. Es aktualisiert beide Medien unter ihren bestehenden IDs und ergänzt ein fehlendes Medienobjekt, wenn eines der beiden bereits existiert. Namen und Optionen vorhandener Medien bleiben erhalten, etwa `decode=-1` beim RTSPS-Stream. Die beiden Blue-Iris-Gruppen verwenden `index` und `@index`.

Wenn bisher nur `Stream` vorhanden war, übernimmt dieses Objekt bei der Aktualisierung die RTSPS-Adresse unter derselben ID. Wähle in IPSView für Ansichten, die bisher auf `Stream` verwiesen haben, anschließend das Medium mit Ident `MJPEG`. Ein bereits eingebundenes MJPEG-Medium kann den Ident `MJPEG` erhalten, damit die Aktion seine vorhandene ID verwendet.

Das Modul prüft die HTTPS-MJPEG-Adresse mit dem optionalen Gateway-PEM, bevor es die Medien speichert. Die Kachel-Wiedergabe übernimmt Symcon über RTSPS am konfigurierten HTTPS-Port. Ein HTTP-Gateway kann weiterhin bestehende MJPEG-Adressen aktualisieren.

## 5. Einrichten im Modul

Die Sichtbarkeit bereits angelegter Kameravariablen stellst du im Symcon-Objektbaum ein. Deaktivierte Funktionen behalten ihre Variablen und deren Sichtbarkeit. Die zugehörigen Schaltaktionen stehen nur bei aktivierter Funktion zur Verfügung.

**Standbild abrufen** lädt ein JPEG von der Einzelkamera. Die Aktion ist in der Konfiguration der Kamera und in der Detailansicht der Kamerakachel verfügbar. Beim ersten erfolgreichen Abruf legt Symcon unter der Kamera das Bildmedium **Standbild** (`Snapshot`) an. Weitere Abrufe aktualisieren die Datei unter derselben Medien-ID. Schlägt der Abruf fehl, bleibt das letzte Bild erhalten. Das Gateway-Konto benötigt Zugriff auf das Kamerabild in Blue Iris.

Unter **Zusätzliche Kamerasteuerung aktivieren** kannst du die folgenden Aktionen für eine Einzelkamera freischalten. Das Gateway-Konto braucht in Blue Iris Verwaltungsrechte für diese Kamera.

- **Zeitpause → 15 Minuten pausieren** startet eine 15-minütige Pause in Blue Iris. Über **Pause** kannst du sie vorzeitig beenden. Wenn die Kamera bereits pausiert ist, bleibt ihre bestehende Pause bestehen.
- **Manuelle Aufnahme** startet oder stoppt die manuelle Aufnahme. Der Schalter zeigt den von Blue Iris gemeldeten Zustand an. **Aufnahme** zeigt weiterhin den allgemeinen Aufnahmestatus an, auch bei automatischen Aufnahmen.

**Letzte Alarme anzeigen** ergänzt unter der Einzelkamera die lesbare HTML-Variable **Letzte Alarme**. Sie zeigt bis zu drei Alarme aus den letzten sieben Tagen mit Uhrzeit, Blue-Iris-KI-Ergebnis, Vorschaubild und Link zur Aufnahme in UI3. Der Clip-Link startet an der Alarmposition, wenn Blue Iris einen Offset liefert. UI3 verwendet die normale Browser-Anmeldung.

Die Funktion ist pro Kamera optional. Das Gateway aktualisiert die Alarme höchstens einmal pro Minute. Wenn die gemeinsame Liste von Blue Iris ihr Limit erreicht, fragt das Gateway fehlende Alarme für einzelne Kameras gezielt ab. Bei einer fehlgeschlagenen Listenabfrage bleibt die letzte Übersicht erhalten. Ein Vorschaubild erscheint, wenn Blue Iris für den Alarm ein JPEG bereitstellt.

### Alarmereignisse für Automationen

**Alarmereignisse für Automationen aktivieren** ergänzt die Variablen **Alarmzeitpunkt**, **Alarmkamera**, **Alarmauslöser**, **Alarm-KI-Ergebnis** und **Alarmereignis**. Die Ereignisse kommen aus der Alarmaktion von Blue Iris. Der Empfang wird einmal am Gateway eingerichtet. [Einrichtung am Gateway](../SymconBlueIrisGateway/README.md#alarmereignisse-empfangen)

Wähle für eine Symcon-Automation **Bei Änderung** der Variablen **Alarmereignis** (`AlertEvent`). In einem ausgelösten PHP-Ereignis enthält `$_IPS['VALUE']` die JSON-Daten genau dieses Alarms. Die einzelnen Statusvariablen zeigen den zuletzt empfangenen Alarm der Kamera.

| JSON-Feld | Bedeutung |
|---|---|
| `id` | Alarm-ID aus der Datenbank von Blue Iris |
| `timestamp` | Alarmzeitpunkt als Unix-Zeit in Sekunden |
| `time` | Alarmzeitpunkt in UTC als ISO-8601-Text mit Nachkommastellen |
| `camera` | Blue-Iris-Kurzname der Kamera |
| `trigger` | Triggerquelle aus `&TYPE`, etwa `MOTION_A` |
| `aiResult` | KI-Ergebnis aus `&MEMO`, etwa `person:92%` |

Fehlende Angaben zu Triggerquelle oder KI-Ergebnis werden als leerer Text weitergegeben. Bei erneuter Zustellung eines der letzten 128 Alarme derselben Kamerainstanz bleibt der Ereigniswert unverändert.

### OpenHomeAlarm anbinden

Die Weiterleitung ist pro Kamera optional. Sie verwendet die lokale Alarmereignis-Schnittstelle von OpenHomeAlarm (API-Version 1) in derselben Symcon-Installation.

1. Richte für die Kamera die **Alarmereignisse für Automationen** ein. Wähle die gewünschte Triggerquelle oder KI-Objekte bereits in der Blue-Iris-Alarmaktion aus.
2. Lege in OpenHomeAlarm unter **Externe Alarmereignis-Schnittstelle** eine aktive Quellen-ID wie `blueiris.eingang` an. Wähle den Alarmbereich und die erlaubten Scharfmodi. Übernimm die Konfiguration bei unscharfer Anlage.
3. Aktiviere in der Kamerainstanz unter **OpenHomeAlarm (optional)** die Weiterleitung. Wähle die OpenHomeAlarm-Instanz und trage dieselbe Quellen-ID ein. Verwende je Kamera eine eigene Quellen-ID.
4. Nach dem Übernehmen liest **OpenHomeAlarm-Verbindung prüfen** die Schnittstellenversion und Quellenfreigabe aus. Die Prüfung sendet kein Alarmereignis.

**Letzte Weiterleitung an OpenHomeAlarm** zeigt das Ergebnis der letzten Zustellung. OpenHomeAlarm entscheidet anhand seiner Quellenfreigabe, des Bereichszustands, des Scharfmodus und des ursprünglichen Alarmzeitpunkts. Fehlgeschlagene Zustellungen werden nicht später nachgeholt. Blue Iris stellt das Alarmereignis weiterhin für deine Symcon-Automationen bereit. [Einrichtung in OpenHomeAlarm](https://github.com/Burki24/OpenHomeAlarm/blob/dev/OpenHomeAlarm/README.md#externe-alarmereignis-schnittstelle)
    
1. Das Kürzel der Shortname wird in BlueIris definiert, dieser Dient auch diesen Modul zur verknüpfung mit der richtigen Kamera

## 6. PHP-Befehlsreferenz

<!-- language: php -->
 ```php
 <?php
  // !!!!!!!!!
  //die angabe zur den einzelnen Parametern kann der BlueIris API (https://www.houselogix.com/docs/blue-iris/BlueIris/json.htm) entommen werden
  // !!!!!!!!!
 
  //ID der Instance BlueIrisCam
  $instanceID = 54321;

  // Aktuelles JPEG als Symcon-Bildmedium speichern. Gibt bei Erfolg true zurück.
  SymconBlueIrisCam_RefreshSnapshot($instanceID);
  
  //Zum Abrufen der CamConfig 
  //die ausgabe erfolgt als JSON String!
  SymconBlueIrisCam_CamConfig($instanceID, bool $reset = null, bool $enable = null, int $pause = null, bool $motion = null, bool $schedule = null, bool $ptzcycle = null, bool $ptzevents = null, int $alerts = null, int $record = null);

  //Abrufen der AlertList (einzelne Cam)
  //die ausgabe erfolgt als JSON String!
  SymconBlueIrisCam_AlertList($instanceID, int $startdate = null, bool $reset = null);
  
  //Abrufen der Clipliste (einzelne Cam)
  //die ausgabe erfolgt als JSON String!
  SymconBlueIrisCam_ClipList($instanceID, int $startdate = null, int $enddate = null, bool $tiles = null);
  
  //Zum steruen von PTZ Cameras
  //$button: this value determines the PTZ operation performed:
      //0: Pan left
      //1: Pan right
      //2: Tilt up
      //3: Tilt down
      //4: Center or home (if supported by camera)
      //5: Zoom in
      //6: Zoom out
      //8..10: Power mode, 50, 60, or outdoor
      //11..26: Brightness 0-15
      //27..33: Contrast 0-6
      //34..35: IR on, off
      //101..120: Go to preset position 1..20
  //$updown: send a value of 1 to indicate that a complementary "stop" event will follow; send 0 otherwise and the camera will be moved for a preset duration
  SymconBlueIrisCam_PTZ($instanceID, int $button = 4, int $updown = null);
  
  //löst die Aufnahme funktion aus (wie als wäre eine Bewegung erkannt worden)
  SymconBlueIrisCam_Trigger($instanceID);
  
  //erstellt ein Mediafile unterhalb der Instance (Siehe Button Modul)
  SymconBlueIrisCam_CreateMediaFile($instanceID)
```

## 7. Parameter / Modul-Infos

GUID des Modules (z.B. wenn Instanz per PHP angelegt werden soll):  

| Instanz |                  GUID                   |
|:-------:|:---------------------------------------:|
| Device  | {5308D185-A3D2-42D0-B6CE-E9D3080CE184}  |

Eigenschaften des 'Device' für Get/SetProperty-Befehle:  

| Eigenschaft |  Typ   | Standardwert |                                        Funktion                                         |
|:-----------:|:------:|:------------:|:---------------------------------------------------------------------------------------:|
| Short Name  | string |              | Kürzel der Kamera, über dieses wird die <br/>Instance mit der BlueIris Kamera verknüpft |
|   Use PTZ   |  bool  |    false     |     Ist dieser Eigenschaft aktiv, so werden zusätzliche Variablen für PTZ angelegt.     |
|  Show FPS   |  bool  |    false     |      Ist dieser Eigenschaft aktiv, wird zusätzlich die FPS der kamera mit ausgeben      |
|    Debug    |  bool  |    false     |                      Zeigt Diagnosemeldungen zu Kameraaktionen in der Debug-Konsole                      |

## 8. Datenaustausch

 weiter Information siehe Symcon BlueIris Gateway Modul

## 9. Anhang/Quelle
- [Forum](https://community.symcon.de/t/blueiris-module/44482)
- [BlueIris API Doku](https://www.houselogix.com/docs/blue-iris/BlueIris/json.htm)
## 10. Lizenz

  IPS-Modul:  
  [GNU GENERAL PUBLIC LICENSE](http://www.gnu.org/licenses/)  
