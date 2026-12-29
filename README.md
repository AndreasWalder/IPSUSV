# IPSUSV

IP-Symcon-Modul für eine APC / Schneider Electric Easy UPS am USB-Anschluss des Windows-Servers. Zielgerät: **SRVPM1KIL-E**, 1000 VA / 900 W, mit externen SRV36BP-9A-Akkukästen.

**Version 0.1: Softwaretests vorhanden; an dieser USV noch nicht getestet.** Der direkte USB/COM-Zugriff setzt einen passenden USB-Seriell-Treiber und das Protokoll **PI01** voraus. Für ein anderes Easy-UPS-Modell ist die Kompatibilität nicht zugesichert. Das Modul prüft das Protokoll bei jedem Abruf; eine andere Antwort wird als Diagnose gemeldet.

## Installation unter Windows

1. Den zur Easy-UPS-Serie passenden [Schneider USB-Seriell-Treiber](https://www.se.com/us/en/faqs/FAQ000223363/) installieren und die USV mit dem vorgesehenen USB-Kommunikationskabel anschließen.
2. Im Windows-Geräte-Manager unter **Anschlüsse (COM & LPT)** den zugehörigen COM-Port ermitteln.
3. In IP-Symcon unter **Modul Control** dieses Repository hinzufügen: `https://github.com/AndreasWalder/IPSUSV`.
4. Unter Hersteller **Andreas Walder** eine Instanz **IPSUSV** erstellen. Im verbundenen **Serial Port** den COM-Port auswählen und **2400 Baud, 8 Datenbits, keine Parität, 1 Stopbit** einstellen. Die Verbindung öffnen und übernehmen. Falls erforderlich: DTR aktiv, RTS inaktiv.
5. In der USV-Instanz **USV-Abfragen aktivieren** wählen und übernehmen. Mit **Jetzt abfragen**, **Diagnose anzeigen** und dem Debug-Fenster die ersten Antworten prüfen.

Der COM-Port darf jeweils nur von einem Programm geöffnet sein. Für diese direkte Anbindung muss PowerChute den Port freigeben. Diese Version übernimmt **keinen automatischen Server-Shutdown**. Wer einen bestehenden PowerChute-Shutdown verwendet, sollte vor einem Wechsel dessen Ersatz festlegen.

**Update auf Build 5:** In Modul Control aktualisieren, anschließend die bestehende IPSUSV-Instanz öffnen und **Übernehmen** wählen. Die Konfigurationsseite und **Diagnose anzeigen** nennen den geladenen Build (`moduleBuild: 5`). Der Poll-Timer und die Konfigurationsschaltflächen verwenden jetzt den Symcon-Kernaufruf `IPS_RequestAction`; sie benötigen keine generierten `USV_Tick`-, `USV_RequestStatus`- oder `USV_GetSnapshot`-Funktionen. Der Timer prüft außerdem Kernelbereitschaft und Existenz der Zielinstanz. Bereits laufende Instanzen behalten ihre Einstellungen. Interne Batteriekonfigurationsfelder wie `BatteryStringsConfigured` bleiben ausschließlich im Diagnose-Snapshot.

## Werte

| Wert | Bedeutung |
|---|---|
| USV-Status | Netzbetrieb, Akkubetrieb, Standby, Bypass, Test oder Störung |
| Daten aktuell | Nur nach einem vollständig erfolgreichen Abruf wahr |
| Batterieladung | Von der USV gemeldeter Prozentwert |
| Geschätzte Restlaufzeit | Von der USV gemeldete Minuten; keine eigene Ah-Hochrechnung |
| Auslastung | Von der USV gemeldeter Prozentwert |
| Scheinleistung | Aus gemeldeter Ausgangsspannung × Ausgangsstrom berechnet; begrenzte Auflösung |
| Eingangs-/Ausgangswerte | Spannung, Frequenz und Ausgangsstrom |
| USV-Temperatur | Wenn vom Gerät geliefert; sonst Rohwert −1 und kein Temperaturwert im Snapshot |
| Batteriespannung (USV-Rohwert) | Gemeldeter Wert ohne Annahme über Block-/Strangskalierung |
| Diagnose | Letzter erfolgreicher Abruf und Kommunikationsfehler |

Eine gemessene **Wirkleistung in Watt** ist in dieser Version nicht verfügbar. VA werden nicht als Watt ausgegeben. Angaben zur konfigurierten Batterieanzahl im Diagnose-Snapshot sind keine Erkennung der tatsächlich angeschlossenen Akkukästen.

Ein Abruf besteht aus QPI → QGS → QMOD → QBV. Das Modul sendet ausschließlich diese vier Leseabfragen mit CR als Abschluss. Es setzt weder Akkukapazität noch Ladestrom und schaltet die USV nicht aus. Fragmentierte Telegramme werden zusammengesetzt; Fehler und Zeitüberschreitungen verwerfen den aktuellen Zyklus. Alte Variablenwerte bleiben zur Diagnose stehen und müssen zusammen mit `CommunicationOK` und `LastSuccess` bewertet werden. `USV_GetSnapshot()` liefert bei inaktiver, getrennter oder veralteter Verbindung keine aktuellen Messwerte.

## Alexa-Haussteuerung

Mit der zugehörigen Erweiterung von **[IPSAlexaHaussteuerung](https://github.com/AndreasWalder/IPSAlexaHaussteuerung)**:

1. Beide Module in IP-Symcon aktualisieren und die Alexa-Haussteuerungsinstanz übernehmen, damit die Sprachskripte erneuert werden.
2. Im **RoomsCatalog-Konfigurator → USV – USB-Modul mit Alexa verknüpfen** die USV-Instanz auswählen.
3. **USV scannen**, dann **USV nach EDIT übernehmen**.
4. **EDIT NACH PROD ÜBERNEHMEN** verwenden.

Im geöffneten Haussteuerung-Skill sind unter anderem möglich:

- „Wie geht es meiner USV?“
- „Wie lange hält meine USV noch?“
- „Wie voll ist der Akku meiner USV?“
- „Wie hoch ist die Auslastung meiner USV?“
- „Hat meine USV eine Störung?“

Alexa erhält aktuelle, freigegebene Werte und eine Übersicht für die vorhandene dynamische Statusseite. USV-Fragen werden lokal beantwortet. Ohne aktuelle USB-Daten wird deren Fehlen gemeldet. Eine erste Version unterstützt genau eine freigegebene USV; mehrere Quellen werden nicht still zusammengefasst.

## Diagnose vor Ort

Wenn keine Kommunikation zustande kommt, Treiber und COM-Port prüfen. Für einen unabhängigen Lesetest den Symcon-Serial-Port deaktivieren und PowerChute schließen; anschließend in PowerShell aus diesem Verzeichnis:

```powershell
.\docs\Read-USVDiagnostics.ps1 -Port COM6
```

COM6 durch den tatsächlichen Anschluss ersetzen. Für die Weiterentwicklung reichen die vier Antworten QPI, QGS, QMOD und QBV; der Test liest keine Seriennummer. Nach dem Test den Serial Port wieder aktivieren.

## Entwicklertests und Quellen

```sh
php tests/test_usv.php
```

Protokollfelder und Einheiten wurden anhand des [NUT-PI01-Treibers](https://github.com/networkupstools/nut/blob/master/drivers/nutdrv_qx_voltronic.c) geprüft. Ein [Gerätebericht zur verwandten SRV2KI-E-Serie](https://networkupstools.org/historic/v2.8.5/ddl/APC/Easy_UPS_On-Line_SRV2KI-E.html) dokumentiert USB-UART und 2400/8N1; er ersetzt keinen Test des SRVPM1KIL-E. Der Datenfluss verwendet die [offizielle IP-Symcon-Serial-Port-Schnittstelle](https://www.symcon.de/de/service/dokumentation/entwicklerbereich/sdk-tools/sdk-php/datenfluss/).
