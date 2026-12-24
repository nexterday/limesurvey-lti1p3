# LTI-1.3-Tool für LimeSurvey: Anleitung

Mit diesem Plugin öffnen Lernende LimeSurvey-Umfragen direkt aus ihrem Kurs, ohne zweite Anmeldung. Es funktioniert mit Lernplattformen, die LTI 1.3 unterstützen. Getestet sind Moodle 4.5 und 5.3, ILIAS 11.8 und OpenOLAT 19.1.6. Andere Plattformen sollten funktionieren, sind aber nicht getestet.

Ausführlicher ist die [englische Dokumentation](../../README.md).

- [Einrichten (LimeSurvey-Administration)](#einrichten)
- [Umfrage freigeben (Umfrage-Verantwortliche)](#umfrage-freigeben)
- [Im Kurs verwenden (Lehrpersonen)](#im-kurs-verwenden)
- [Anonyme Umfragen](#anonyme-umfragen)
- [Datenschutz](#datenschutz)

## Einrichten

Voraussetzungen: LimeSurvey 6 oder 7, PHP ab 8.1 und eine Adresse mit **https**.

1. `Lti1p3Tool-<Version>.zip` von der [Seite mit den Versionen](https://github.com/nexterday/limesurvey-lti1p3/releases) herunterladen.
2. In der Plugin-Verwaltung von LimeSurvey hochladen, installieren und aktivieren. Im Hauptmenü erscheint **LTI 1.3**.

### Plattform automatisch verbinden

1. **LTI 1.3 > Registrierungsadresse erstellen**. Die Adresse wird einmal angezeigt, gilt 24 Stunden und nur einmal. Behandeln Sie sie wie ein Passwort.
2. **Moodle:** *Website-Administration > Plugins > Aktivitäten > Externes Tool > Tools verwalten*. Adresse einfügen, *LTI Advantage hinzufügen*, bestätigen, danach das Tool aktivieren.
   **ILIAS:** Objekt *LTI-Consumer* anlegen, eigene Einstellungen mit dynamischer Registrierung wählen, Adresse einfügen. Als Parameter `survey=<Nummer>` eintragen.
3. Auf der Bestätigungsseite beide Adressen prüfen.

### Plattform von Hand verbinden

Die Adressen für die Plattform stehen auf der Seite **LTI 1.3**. Umgekehrt tragen Sie die Werte der Plattform unter **Plattform hinzufügen** ein und wählen danach **Verbindung testen**. Für OpenOLAT ist das der einzige getestete Weg. Es erzeugt seinen Schlüssel erst beim ersten Start, vorher meldet der Test, dass kein Schlüssel vorhanden ist.

Eine neue Bereitstellung (*Deployment*) muss auf der Seite der Plattform freigegeben werden.

Klappt etwas nicht, zeigt **LTI 1.3 > Letzte Probleme** die Einzelheiten.

### Geplante Aufgabe

Alle fünf Minuten mit dem Benutzer des Webservers ausführen:

```
*/5 * * * * php /pfad/zu/limesurvey/application/commands/console.php plugin cron --interval=5
```

Sie wiederholt fehlgeschlagene Übertragungen, sendet zurückgehaltene Ergebnisse nach dem Ende anonymer Umfragen und löscht alte Daten.

### Sichern und entfernen

- Sichern Sie `application/config/security.php` zusammen mit der Datenbank. Geht die Datei verloren, werden Lernende nicht mehr erkannt und könnten erneut teilnehmen.
- **Beim Deinstallieren bleiben die Tabellen des Plugins erhalten.** Um sie und die Einstellungen zu löschen, führen Sie vorher, solange das Plugin aktiv ist, diesen Befehl aus:

```
php application/commands/console.php plugin index --target=Lti1p3Tool --function=uninstall --option=confirm
```

## Umfrage freigeben

1. In der Umfrage die Einstellungen der Plugins öffnen, dort **Lti1p3Tool**.
2. Die Umfrage für Lernplattformen öffnen und speichern. Dabei entsteht eine Teilnehmerliste. **Ab dann können nur noch Personen mit Zugangsschlüssel teilnehmen**, nicht mehr alle mit der Adresse der Umfrage.
3. Umfrage aktivieren.

An die Plattform gehen wahlweise volle Punkte für die Teilnahme, Punkte aus einer Formel oder nichts. Namen und E-Mail-Adressen werden nur dann in der Teilnehmerliste gespeichert, wenn Sie das einschalten. Kopierte Umfragen sind für Plattformen zuerst geschlossen.

## Im Kurs verwenden

1. Aktivität mit dem LimeSurvey-Tool anlegen.
2. Umfrage auswählen. Bietet die Plattform keine Auswahl, `survey=<Nummer>` als eigenen Parameter eintragen.
3. In einem **neuen Fenster** öffnen lassen und bei Bedarf die Bewertung einschalten.

Lehrpersonen sehen eine Übersicht statt der Umfrage. **Selbst teilnehmen** speichert echte Antworten.

**Bei OpenOLAT 19.1.6 bitte nicht «Teilnehmende aus dem Kurs laden» verwenden:** Personen würden doppelt eingetragen.

## Anonyme Umfragen

Die Plattform erfährt nur, dass jemand teilgenommen hat, nie Punkte. Ergebnisse warten, bis genügend verschiedene Personen fertig sind (Vorgabe: 5), und werden dann gemeinsam gesendet. Lehrpersonen sehen auf der Seite des Plugins nicht, wer fertig ist, und können das Warten nicht beenden.

**Grenzen, die Sie kennen müssen:**

- **Endet die Umfrage, werden die übrigen Ergebnisse gesendet, auch wenn weniger Personen teilgenommen haben.** Bei zwei Teilnehmenden zeigt das Bewertungsbuch, wer sie sind.
- Wer in LimeSurvey sowohl die Teilnehmerliste als auch die Antworten sieht, kann Zeiten vergleichen. Geben Sie dieses Recht nur wenigen Personen.
- Freitexte, seltene Angaben und der Datumsstempel können auf eine Person hinweisen. Schalten Sie Datumsstempel und IP-Adresse in der Umfrage aus.
- Wer vollen Zugriff auf den Server hat und Zeiten vergleicht, kann Antworten unter Umständen zuordnen.

Versprechen Sie deshalb keine vollständige Anonymität. Richtig ist: «Ihre Antworten werden ohne Verbindung zu Ihrem Namen gespeichert.»

## Datenschutz

Welche Daten gespeichert, gesendet und wann gelöscht werden, steht in der [Übersicht zum Datenschutz](../privacy.md) (englisch). Das Plugin kontaktiert nur die verbundenen Plattformen und sendet keine Nutzungsdaten.
