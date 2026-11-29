# H3 – Laufzeitnachweis für das Store-Review

| Prüfgegenstand | Stand |
| --- | --- |
| Symcon 9.1 | **Bestanden** am 29.11.2026 auf der Windows-Testinstallation |
| Symcon 9.0 | **Offen** |
| Ausgangsversion | Originalpaket des Stable-Releases `6974` für Bundle `blueiris`, Version `2.0.2.0`, Build `6` |
| Zielversion | `dev` bei `fff7c6d8b34813d6bcaedba3d84541590d44a4bd`, Version `3.0.0.0`, Build `7` |

## Prüfergebnisse unter Symcon 9.1

| Prüfung | Nachweis |
| --- | --- |
| Neuanlage | Gateway, Kamera, Konfigurator und Systeminstanz ließen sich ohne Zugangsdaten anlegen. Alle vier Konfigurationsformulare waren verfügbar. Das Gateway meldete die ausstehende Einrichtung mit Status `104`. |
| Zwei Gateways | Zwei lokale Testdienste meldeten denselben Kamera-Kurznamen `Front.1` und unterschiedliche aktive Profile. Jede Systeminstanz zeigte das Profil ihres Gateways. Jeder Konfigurator listete nur die Kamera und Systeminstanz seines Gateways. |
| Upgrade und Medien-IDs | Die Store-Version legte für die Testkamera ein HTTP-MJPEG-Medium mit dem Ident `Stream` an. Nach dem lokalen Laden von `dev` blieb dessen ID erhalten. **Stream-Adresse aktualisieren** stellte `Stream` unter derselben ID auf RTSPS um und ergänzte `MJPEG` über HTTPS. Beim zweiten Aktualisieren blieben beide IDs stabil. [Dokumentierte Medienmigration](../SymconBlueIrisCam/README.md#4-hinweise-zur-verwendung) |
| Streamtransport | RTSPS lieferte über TLS bei `DESCRIBE` Status `200` und eine Videobeschreibung im SDP. HTTPS-MJPEG lieferte Status `200` und JPEG-Bilddaten. Beide migrierten Medienadressen stimmten exakt mit den Adressen von „+All cameras“ auf der Testinstallation überein. |
| Live-Wiedergabe | Der Anwender bestätigte ein laufendes Bild für „+All cameras“ in der nativen Symcon-Kachel und in der nativen IPSView-App mit dem vorhandenen Profil **Testing**. |

## Rückkehr zum Ausgangszustand

Beim vorübergehenden Laden des Store-Pakets wurden Einstellungen zweier vorhandener Testinstanzen zurückgesetzt. Nach dem erneuten Laden von `dev` wurden diese Werte wiederhergestellt. Die Prüfsummen aller fünf vorhandenen BlueIris-Instanzkonfigurationen stimmten wieder mit dem Ausgangszustand überein. Die temporären Testobjekte und lokalen Testdienste wurden entfernt. Die Arbeiten fanden auf dem Testsystem statt. Das Produktivsystem und der Store-Eintrag blieben unverändert.
