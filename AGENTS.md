# IP-Symcon-Projektregeln

## Verbindlicher IP-Symcon-Formularstandard

- Version und Build aus der installierten library.json zuerst; direkt danach „Formular aktualisieren“.
- Nur explizit gespeicherte Einstellungen anzeigen; offene Änderungen vor Reload schützen. Keine Geräteaktion, kein IPS_ApplyChanges für UI-Refresh.
- Status/Vorschauen nach Ausführung direkt über UpdateFormField aktualisieren; bei echten Strukturwechseln guarded ReloadForm. Keine Aufforderung zum manuellen Schließen/Öffnen.
- Häufige Einstellungen zuerst; Diagnose, Einrichtung und Wartung getrennt einklappbar. Nachweislich abgeschlossene Migrationen nicht erneut als aktive Assistenten anbieten; offene Probleme, Sicherheitsfunktionen und Sicherungen erhalten.
- Editierbare umfangreiche Listen meist 15–26 Zeilen, größere vorhandene Größen erhalten. Fachlich geordnete Listen mit Drag & Drop, Reihenfolge beim Speichern und Ausführen beachten. Keine Änderung an Sortierung oder Reihenfolge ohne fachliche Notwendigkeit.
- Keine produktiven PHP-Zahl-Literale mit fünf oder mehr Dezimalziffern (Symcon-Referenzprüfung); feste IDs und Zeiten durch gleichwertige Berechnungen ausdrücken.
- Symcon-Dokumentation: https://www.symcon.de/de/llms.txt; PHP-Befehle: https://www.symcon.de/de/llms/function-index.md; Modul-API: https://www.symcon.de/de/llms/function-index-modules.md.
- Tests und Build-Nummer vor Veröffentlichung. Änderungen auf main; vorhandene Installationen, die master verwenden, nicht durch Branch-Umbenennung stören.
