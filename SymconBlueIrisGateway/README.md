# SymconBlueIrisGateway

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
Dieses Modul dient zum Abrufen und Steuern der [Blue Iris Software](https://blueirissoftware.com/)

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
Dieses Modul wird durch den Konfigurator automatisch angelegt.

Trage die Adresse des Blue-Iris-Servers und den Benutzernamen ein. Das Gateway wartet nach **Übernehmen** auf die erste erfolgreiche Anmeldung. Mit **Daten synchronisieren** kannst du sie sofort anstoßen, auch bei deaktivierter automatischer Abfrage.

Für HTTPS wähle **Protokoll** → **HTTPS** und trage den dafür in Blue Iris eingerichteten Port ein. Der in **IP-Adresse** eingetragene Hostname bzw. die IP-Adresse muss zum Zertifikat passen. Bei einer fehlgeschlagenen TLS- oder Zertifikatsprüfung zeigt das Gateway einen HTTPS-Fehler an.

Für ein selbstsigniertes Serverzertifikat wähle **HTTPS-Zertifikat importieren**. Wähle die öffentliche Zertifikatsdatei im PEM-Format aus und klicke auf **Ins Formular laden**. Unter **PEM-Zertifikat manuell bearbeiten** kannst du den vorgeschlagenen Inhalt prüfen. Mit **Übernehmen** speicherst du das Zertifikat zusammen mit deinen übrigen Formularänderungen. Für ein von einer privaten CA ausgestelltes Serverzertifikat importiere das öffentliche CA-Zertifikat. Der Dialog akzeptiert PEM-Dateien mit der Endung `.pem`, `.crt` oder `.cer` bis 64 KiB. Die PFX mit dem privaten Schlüssel bleibt auf dem Blue-Iris-Server.

Unter **PEM-Zertifikat manuell bearbeiten** kannst du den Text mit `BEGIN CERTIFICATE` und `END CERTIFICATE` auch einfügen, ändern oder leer lassen. Speichere manuelle Änderungen mit **Übernehmen**. Ein leeres Feld verwendet den Standard-Zertifikatsspeicher von Symcon. Das Modul verwendet das hinterlegte PEM für die JSON-API und die HTTPS-Prüfung der MJPEG-Adresse. Dafür sind PHP ab 8.2, OpenSSL und cURL mit `CURLOPT_CAINFO_BLOB` erforderlich.

## 5. Einrichten im Modul
    
1. Das Kürzel der Shortname wird in BlueIris definiert, dieser Dient auch diesen Modul zur verknüpfung mit der richtigen Kamera

### Alarmereignisse empfangen

1. Hinterlege im Gateway unter **Token für Alarm-WebHook** ein eigenes zufälliges Token mit 32 bis 128 Zeichen aus `A–Z`, `a–z`, `0–9`, `_` und `-`. Ein geeignetes Token erzeugst du beispielsweise mit `bin2hex(random_bytes(32))`. Nach **Übernehmen** erscheint unter dem Gateway das Skript **Blue-Iris-Alarm-WebHook**.
2. Verknüpfe in der Symcon-Kerninstanz **WebHook Control** einen eindeutigen Pfad wie `/hook/blueiris-alert-<Gateway-ID>` mit diesem Skript. Verwende für den Aufruf eine interne HTTPS-Adresse von Symcon.
3. Aktiviere **Alarmereignisse für Automationen** in den gewünschten Symcon-Kamerainstanzen dieses Gateways.
4. Ergänze in Blue Iris bei **On Alert** die Aktion **Web request or MQTT** und wähle `https://`. Trage die Symcon-Adresse mit dem zugeordneten Pfad ohne `https://` in das Adressfeld ein. Verwende die folgenden Einträge in **Add HTTP headers** und **Post/payload**.

```text
X-BlueIris-Event-Token: <dein Token>
```

```text
&ALERT_DB|&ALERT_TIME|&CAM|&TYPE|&MEMO
```

Blue Iris muss für den Alarm einen Datenbankeintrag und dessen Zeitstempel liefern. Symcon akzeptiert den WebHook per POST mit passendem Token. Ein leerer Token im Gateway deaktiviert den Empfang. [Blue-Iris-Webanfragen und Makros](https://blueirissoftware.com/BlueIris.PDF#page=185) · [WebHook Control](https://www.symcon.de/de/llms/modules/webhook-control.md)

Nach dem Modulupdate wird das ursprünglich erzeugte Alarm-WebHook-Skript beim Anwenden der Gateway-Konfiguration aktualisiert. Seine Skript-ID und die Zuordnung in **WebHook Control** bleiben erhalten. Eigene Änderungen am Skript bleiben bestehen.

## 6. PHP-Befehlsreferenz

<!-- language: php -->
 ```php
 <?php
  // !!!!!!!!!
  //die angabe zur den einzelnen Parametern kann der BlueIris API (https://www.houselogix.com/docs/blue-iris/BlueIris/json.htm) entommen werden
  // !!!!!!!!!
 
  //ID der Instance BlueIrisCam
  $instanceID = 54321;
  
  //gibt die sessionId nach den Loginwert zurück
  $sessionID = BlueIrisGateway_Login($instanceID);
  
  //Über diese Funktion, kann selbständig Daten an den BlueIris Webserver gesendet werden.
  //die ausgabe erfolgt als JSON String!
  BlueIrisGateway_SendJSONData($instanceID, string $cmd, string $json_string);
  
  //gibt alle Cams mit Information aus
  //die ausgabe erfolgt als JSON String!
  BlueIrisGateway_CamList($instanceID, $sessionID);
  
  //Synchronisiert die BlueIris-Daten mit den Child-Instancen
  //wird durch das Festgelegt Interval ausgeführt.
  BlueIrisGateway_SyncData($instanceID);
  
  //logt die Benutzer(SessionID) wieder aus
  BlueIrisGateway_Logout($instanceID, $sessionID);
```

## 7. Parameter / Modul-Infos

GUID des Modules (z.B. wenn Instanz per PHP angelegt werden soll):  

| Instanz |                  GUID                   |
|:-------:|:---------------------------------------:|
| Device  | {E138AFDC-D1E0-B462-A5E5-AF24F57D4686}  |

Eigenschaften des 'Device' für Get/SetProperty-Befehle:  

| Eigenschaft |  Typ   | Standardwert  |                                                      Funktion                                                       |
|:-----------:|:------:|:-------------:|:-------------------------------------------------------------------------------------------------------------------:|
|  IPAddress  | string | leer | IP-Adresse oder Hostname des Blue-Iris-Webservers |
|  Protocol   | string |  `http`      |  `http` oder `https` für JSON-API und MJPEG                                                               |
|  TlsCertificate | string | leer | Öffentliches PEM-Zertifikat für die HTTPS-Verbindungen des Moduls |
|    Port     |  int   |      81       |                                            Port des BlueIris Webservers                                             |
|   Timeout   |  int   |       3       |                              Maximale Dauer pro HTTP-Anfrage in Sekunden                               |
|  Username   | string |     admin     | Benutzername für das BlueIris Webinterface<br/>Für die konfiguration über die Webapi sind Adminrechte erforderlich! |
|  Password   | string |               |                                       Passwort für den Webinterface-Benutzer                                        |
|  Interval   |  int   |      10       |                                           Abfrage interval (in Sekunden)                                            |
|    Debug    |  bool  |     false     |                                    Zeigt bereinigte Fehlermeldungen in der Debug-Konsole                                    |

## 8. Datenaustausch

 weiter Information folgen später

## 9. Anhang/Quelle
- [Forum](https://community.symcon.de/t/blueiris-module/44482)
- [BlueIris API Doku](https://www.houselogix.com/docs/blue-iris/BlueIris/json.htm)
## 10. Lizenz

  IPS-Modul:  
  [GNU GENERAL PUBLIC LICENSE](http://www.gnu.org/licenses/)  
