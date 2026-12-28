# Testfälle app-connect

**Deutsch** · [English](#english)

Der [Changelog](CHANGELOG.md) sagt, was sich geändert hat. Diese Datei zeigt, wie ihr es ausprobiert und woran ihr erkennt, dass es funktioniert. Sie richtet sich an alle, die ein Stud.IP betreiben, und an alle, die die Stud.App nutzen.

Springen: [Alle Fälle](#uebersicht) · [Version 1.3.1](#v1.3.1) · [Version 1.3.0](#v1.3.0) · [Nachschlagen](#nachschlagen) · [Diese Datei pflegen](#pflege)

## Vorbereitung

- Testet zuerst auf einer Testinstanz und sichert vor dem Update die Datenbank.
- Ihr braucht ein root-Konto, ein Testkonto mit Status `autor` und ein Gerät mit der Stud.App.
- `https://studip.example.org` steht für die Adresse eurer Instanz.

<a id="uebersicht"></a>

## Alle Fälle

★ genügt als Kurzprüfung nach einem Update. „Geändert“ nennt die Version, in der sich das erwartete Ergebnis zuletzt geändert hat.

| Fall | ★ | Was | Für | Seit | Geändert |
|---|---|---|---|---|---|
| [AC-001](#ac-001) | ★ | Update und Migrationen | Betreibende | [1.3.1](#v1.3.1) | |
| [AC-002](#ac-002) | ★ | Gerät verbinden | Betreibende | [1.3.1](#v1.3.1) | |
| [AC-003](#ac-003) | ★ | Person sperren und freigeben | Betreibende | [1.3.1](#v1.3.1) | |
| [AC-004](#ac-004) |  | Konto sperren, das schon verbunden ist | Betreibende | [1.3.1](#v1.3.1) | |
| [AC-005](#ac-005) |  | Passwortwechsel beendet Verbindungen | Betreibende | [1.3.1](#v1.3.1) | |
| [AC-006](#ac-006) |  | Höchstdauer einer Verbindung | Betreibende | [1.3.1](#v1.3.1) | |
| [AC-007](#ac-007) | ★ | App-Nachweis beobachten | Betreibende | [1.3.1](#v1.3.1) | |
| [AC-008](#ac-008) |  | App-Nachweis verlangen | Betreibende | [1.3.1](#v1.3.1) | |
| [AC-009](#ac-009) | ★ | Forum ein- und ausschalten | Betreibende | [1.3.1](#v1.3.1) | |
| [AC-010](#ac-010) |  | Falsche Werte in der Konfiguration | Betreibende | [1.3.1](#v1.3.1) | |
| [AC-011](#ac-011) |  | Hinweistext der Hochschule | Betreibende | [1.3.0](#v1.3.0) | |
| [AC-012](#ac-012) | ★ | Fehler über die Referenz finden | Betreibende | [1.3.0](#v1.3.0) | |
| [AC-013](#ac-013) |  | Viele Personen hinter einer Adresse | Betreibende | [1.3.1](#v1.3.1) | |
| [AC-014](#ac-014) | ★ | Aufräumlauf prüfen | Betreibende | [1.3.1](#v1.3.1) | |
| [AC-015](#ac-015) |  | Token-Endpunkt des Kerns bleibt zu | Betreibende | [1.3.1](#v1.3.1) | |
| [AC-016](#ac-016) | ★ | App verbinden | Nutzende | [1.3.1](#v1.3.1) | |
| [AC-017](#ac-017) | ★ | Gerät entfernen | Nutzende | [1.3.1](#v1.3.1) | |

<a id="v1.3.1"></a>

## [1.3.1](CHANGELOG.md#v1.3.1) - 2026-12-28

**Erneut testen:** [AC-011](#ac-011) und [AC-012](#ac-012), wenn ihr von 1.2.x kommt. 1.3.0 gab es nicht einzeln.

### Für Betreibende

<a id="ac-001"></a>

#### AC-001 ★ Update und Migrationen

Changelog: [Hinweise zum Update](CHANGELOG.md#zu-ac-001-1)

1. Plugin 1.3.1 einspielen und in der Plugin-Verwaltung aktivieren.
2. Offene Migrationen ausführen: `027` bis `032`, von 1.2.2 aus auch `021` bis `026`.
3. Die Discovery im Browser öffnen: `https://studip.example.org/jsonapi.php/v1/app-connect/discovery`

**Erwartet:** Keine Migration ist offen. Die Adresse liefert JSON mit dem Namen eurer Hochschule. Ein schon verbundenes Gerät arbeitet ohne neue Anmeldung weiter.  
**Wenn nicht:** `404 app-connect-disabled` heißt, dass `APP_CONNECT_ENABLED` aus ist. Bei einem Serverfehler zuerst die Migrationen prüfen, dann das Fehlerprotokoll von PHP.

<a id="ac-002"></a>

#### AC-002 ★ Gerät verbinden

Changelog: [Neu verbinden](CHANGELOG.md#zu-ac-002-1) · [Gerätename in Mails](CHANGELOG.md#zu-ac-002-2)

1. Als Testkonto: Profil → Einstellungen → Stud.App Verbindung, QR-Code erzeugen und mit der App scannen.
2. Denselben Code mit einem zweiten Gerät scannen.

**Erwartet:** Das erste Gerät erscheint in der Liste, und das Konto bekommt eine Mail. Das zweite Gerät wird abgelehnt, weil jeder Code nur einmal gilt. Die Statistik zählt ein Gerät mehr.  
**Wenn nicht:** Keine Mail: im Fehlerprotokoll nach `connected mail not sent` suchen und den Mailversand von Stud.IP prüfen.

<a id="ac-003"></a>

#### AC-003 ★ Person sperren und freigeben

Changelog: [Kalenderschlüssel bei Sperre](CHANGELOG.md#zu-ac-003-1) · [Sofortiges Ende](CHANGELOG.md#zu-ac-003-2)

1. Admin → System → Stud.App → Gesperrte Personen: Testkonto sperren, während die App verbunden ist.
2. In der App eine Liste neu laden.
3. Neu verbinden versuchen.
4. Sperre aufheben und neu verbinden.

**Erwartet:** Die App meldet die Person ab und nennt die Sperre als Grund ([Meldungen](#meldungen)). Auch der neue Versuch wird mit diesem Grund abgelehnt. In der Statistik steht `403` mit `app-connect-access-blocked`, eingeordnet als „korrekt abgelehnt“. Ein Eintrag im Fehler-Log entsteht nicht. Sperren und Aufheben stehen im Ereignisprotokoll. War ein Kalender-Schlüssel angelegt, liefert das alte Abo nichts mehr. Nach dem Aufheben klappt das Verbinden.  
**Gut zu wissen:** Stud.IP im Browser bleibt für die Person offen.

<a id="ac-004"></a>

#### AC-004 Konto sperren, das schon verbunden ist

Changelog: [Gesperrte Konten](CHANGELOG.md#zu-ac-004-1) · [Sofortiges Ende](CHANGELOG.md#zu-ac-003-2)

1. Das Testkonto in der Benutzerverwaltung des Kerns sperren.
2. In der App eine Liste neu laden.

**Erwartet:** Der Zugang endet mit der nächsten Anfrage, nicht erst nach Ablauf des Tokens. Die App meldet sich ab und sagt, dass das Gerät entfernt wurde oder die Anmeldung abgelaufen ist. Die Sperre selbst nennt sie nicht. In der Statistik steht `401 app-connect-account-unavailable`.  
**Wenn nicht:** `503 app-connect-check-failed` heißt, dass das Plugin den Zugang nicht prüfen konnte und vorsichtshalber ablehnt. Im Fehlerprotokoll steht dazu `app access could not be checked`, meist ein Problem mit der Datenbank.

<a id="ac-005"></a>

#### AC-005 Passwortwechsel beendet Verbindungen

Changelog: [Ende der Verbindung](CHANGELOG.md#zu-ac-005-1)

1. Mit verbundener App das Passwort des Testkontos in Stud.IP ändern.
2. In der App eine Liste neu laden.

**Erwartet:** Alle Geräte des Kontos sind entfernt, die App meldet sich ab.  
**Gut zu wissen:** Verwaltet LDAP oder Shibboleth das Passwort, erfährt Stud.IP vom Wechsel nichts. Dann Geräte von Hand entfernen oder die Person für die App sperren.

<a id="ac-006"></a>

#### AC-006 Höchstdauer einer Verbindung

Changelog: [Höchstdauer](CHANGELOG.md#zu-ac-005-1)

1. `APP_CONNECT_MAX_CONNECTION_DAYS` auf `1` setzen und ein Gerät verbinden.
2. Nach mehr als einem Tag die App öffnen.
3. Den Wert danach zurücksetzen (ab Werk `0`, keine Höchstdauer).

**Erwartet:** Die App verlangt eine neue Verbindung.  
**Achtung:** Der Wert gilt für alle Verbindungen der Instanz. Nur auf einer Testinstanz ausprobieren.

<a id="ac-007"></a>

#### AC-007 ★ App-Nachweis beobachten

Changelog: [App-Nachweis](CHANGELOG.md#zu-ac-007-1)

1. `APP_CONNECT_APP_ATTESTATION` auf `observe` stellen.
2. Den Cronjob „app-connect: Aufräumen“ einmal ausführen.
3. Ein Gerät mit der App ab 1.1.0 aus dem Store neu verbinden.
4. Statistik öffnen, Tabelle „App-Nachweis“.

**Erwartet:** Der Cronjob-Lauf endet mit `revocation list fetched`. Die Tabelle zeigt eine neue Zeile mit dem Ergebnis `valid`. Niemand wird abgelehnt.

So lest ihr die Tabelle:

| Spalte | Wert | Bedeutung |
|---|---|---|
| Prüfstelle | `pairing` / `code` / `refresh` | Verbinden per QR-Code / Anmeldung im Browser / Erneuerung |
| Ergebnis | `valid` | echte Stud.App |
| | `missing` | kein Nachweis, meist eine App vor 1.1 |
| | `invalid` | nicht die Stud.App aus dem Store, etwa ein eigener Build |
| | `revoked` | Google hat den Schlüssel des Geräts gesperrt |
| | `outdated` | nicht prüfbar, weil die Sperrliste fehlt oder älter als sieben Tage ist |
| Kette | `apple` / `rkp` / `factory` / `none` | iPhone, iPad / neueres Android / älteres Android / keine |

**Wenn nicht:** Bleibt die Tabelle leer, prüft, ob die Discovery einen Block `attestation` enthält. Bei `outdated` oder `revocation list not fetched` muss der Server `https://android.googleapis.com/attestation/status` erreichen, gegebenenfalls über `HTTP_PROXY`. Prüft auch, ob die Cronjobs von Stud.IP überhaupt laufen.

<a id="ac-008"></a>

#### AC-008 App-Nachweis verlangen

Changelog: [App-Nachweis](CHANGELOG.md#zu-ac-007-1) · [Nachweis verlangen](CHANGELOG.md#zu-ac-008-1)

Erst nach mindestens vier Wochen `observe`, und wenn `missing` kaum noch vorkommt.

1. `APP_CONNECT_APP_ATTESTATION` auf `enforce` stellen.
2. Die App aus dem Store verbinden.
3. Falls vorhanden: eine App vor 1.1 oder einen eigenen Build verbinden.

**Erwartet:** Die Store-App verbindet sich wie gewohnt. Die anderen werden mit verständlicher Meldung abgelehnt ([Meldungen](#meldungen)). Das Ereignisprotokoll nennt `APP_CONNECT_APP_ATTESTATION=enforce`.  
**Zurück:** Mit `observe` verbinden sich sofort wieder alle. Schon abgemeldete Personen müssen sich neu verbinden.

<a id="ac-009"></a>

#### AC-009 ★ Forum ein- und ausschalten

Changelog: [Forum-Schalter](CHANGELOG.md#zu-ac-009-1)

1. Ab Werk ist `APP_CONNECT_FEATURE_FORUM` aus. In der App nachsehen, dass nirgends ein Forum erscheint.
2. Einschalten, App beenden und neu öffnen.
3. Wieder ausschalten, App beenden und neu öffnen.

**Erwartet:** Eingeschaltet meldet die Discovery unter `features` die Funktion `forum`, und die App zeigt die Kacheln und bietet das Widget „Neues im Forum“ an. Ausgeschaltet verschwindet alles wieder.  
**Wenn nicht:** Zeigt die App „Forum nur im Web“, ist der Schalter in Ordnung. Der Kern gibt derzeit nur Foren frei, die ohne Anmeldung lesbar sind, und antwortet sonst mit `403`. Vor Stud.IP 6.1 gibt es das Forum in der App nicht.  
**Achtung:** Foren deshalb **nicht** ohne Anmeldung lesbar machen, nur damit sie in der App erscheinen.

<a id="ac-010"></a>

#### AC-010 Falsche Werte in der Konfiguration

Changelog: [Warnung nach dem Speichern](CHANGELOG.md#zu-ac-010-1)

1. `APP_CONNECT_STATISTICS_RETENTION_DAYS` auf `-5` setzen und speichern.

**Erwartet:** Ein Hinweis nennt den erlaubten Bereich von 0 bis 3650. Es gilt der Wert ab Werk (90 Tage), nichts wird gelöscht.  
**Achtung:** `0` ist gültig und schaltet Statistik und Fehler-Log aus. Der nächste Aufräumlauf löscht dann beide.

<a id="ac-013"></a>

#### AC-013 Viele Personen hinter einer Adresse

Changelog: [Grenze je Adresse](CHANGELOG.md#zu-ac-013-1)

Im Betrieb beobachten, etwa zu Semesterbeginn im Campus-WLAN.

**Erwartet:** Einzelne falsche Codes blockieren die anderen nicht. Die Grenze liegt jetzt bei 100 Fehlversuchen je Adresse in 10 Minuten.  
**Wenn nicht:** Häuft sich `429` am Token-Endpunkt, versucht jemand massenhaft Codes, oder sehr viele Personen teilen sich eine Adresse. Die Anmeldung im Browser geht weiterhin.

<a id="ac-014"></a>

#### AC-014 ★ Aufräumlauf prüfen

Changelog: [Nachgeholte Änderungen](CHANGELOG.md#zu-ac-014-1)

1. Admin → System → Cronjobs: „app-connect: Aufräumen“ einmal ausführen und das Log öffnen.

**Erwartet:** Der Lauf endet ohne Fehler. Das Log beginnt mit `… changes made without the plugin caught up on`. Eine `0` ist der Normalfall. Danach folgen die Zahlen der entfernten Geräte, Statistik- und Fehlerzeilen.  
**Wenn nicht:** Gibt es keinen Lauf, prüft, ob der Cronjob aktiv ist und die Cronjobs von Stud.IP überhaupt laufen.

<a id="ac-015"></a>

#### AC-015 Token-Endpunkt des Kerns bleibt zu

Changelog: [Secret des App-Clients](CHANGELOG.md#zu-ac-015-1) · [Kern-Endpunkt](CHANGELOG.md#zu-ac-015-2)

1. Prüfen, dass die Migration `030` gelaufen ist.
2. Ein Gerät, das vor dem Update verbunden war, länger als eine Stunde liegen lassen und dann die App öffnen.

**Erwartet:** Die App arbeitet ohne neue Anmeldung weiter. Sie erneuert ihren Zugang nur über das Plugin; der Token-Endpunkt des Kerns gibt ihr nichts mehr.

### Für Nutzende

<a id="ac-016"></a>

#### AC-016 ★ App verbinden

Changelog: [Neu verbinden](CHANGELOG.md#zu-ac-002-1) · [Grenze je Adresse](CHANGELOG.md#zu-ac-013-1)

1. In Stud.IP am Rechner: Profil → Einstellungen → Stud.App Verbindung, QR-Code erzeugen.
2. In der App „QR-Code scannen“ wählen.

**Erwartet:** Die App ist verbunden, und du bekommst eine Mail mit dem Namen des Geräts.  
**Wenn nicht:**

| Meldung | Was du tun kannst |
|---|---|
| Der Code ist abgelaufen oder wurde schon verwendet | In Stud.IP einen neuen Code erzeugen. Er gilt fünf Minuten und nur einmal. |
| Zu viele Versuche | Ein paar Minuten warten oder dich im Browser anmelden |
| Verbinden per QR-Code ist ausgeschaltet | Dich im Browser anmelden |
| Stud.App-Anbindung nicht eingeschaltet | Adresse prüfen, sonst den Support deiner Hochschule fragen |

<a id="ac-017"></a>

#### AC-017 ★ Gerät entfernen

Changelog: [Neu verbinden](CHANGELOG.md#zu-ac-002-1)

1. In Stud.IP unter „Stud.App Verbindung“ das Gerät entfernen.
2. In der App eine Liste neu laden.

**Erwartet:** Die App meldet sich ab, löscht ihre Daten und sagt, dass das Gerät entfernt wurde. Du kannst sie danach neu verbinden.

<a id="v1.3.0"></a>

## [1.3.0](CHANGELOG.md#v1.3.0) - 2026-12-21

Zurückgezogen, der Inhalt steckt in 1.3.1.

### Für Betreibende

<a id="ac-011"></a>

#### AC-011 Hinweistext der Hochschule

Changelog: [Hinweistext](CHANGELOG.md#zu-ac-011-1)

1. `APP_CONNECT_DISCLAIMER` ausfüllen, etwa „Die Stud.App ist kein Angebot der Hochschule.“
2. Ein Gerät per QR-Code verbinden, ein zweites über die Anmeldung im Browser.
3. Den Text ändern, Apps beenden und neu öffnen.

**Erwartet:** Beim QR-Code steht der Hinweis in Stud.IP direkt am Knopf, und die App fragt nicht noch einmal. Nach der Browser-Anmeldung zeigt ihn die App einmal. Nach der Änderung erscheint er erneut.

<a id="ac-012"></a>

#### AC-012 ★ Fehler über die Referenz finden

Changelog: [Fehler-Log](CHANGELOG.md#zu-ac-012-1) · [Referenz im Server-Log](CHANGELOG.md#zu-ac-012-2)

1. Lasst euch von einer Person die Referenz aus der App geben ([Meldungen](#meldungen)).
2. Fehler-Log öffnen und in der Seitenleiste danach suchen.
3. Im Fehlerprotokoll von PHP nach `app-connect error [Referenz]` suchen.

**Erwartet:** Der Eintrag nennt Zeitpunkt, Route, Status, Grund und die Versionen von App, Stud.IP und Plugin. Bei einem Fehler des Kerns steht die Zeile im Serverprotokoll neben dessen Stacktrace.  
**Wenn nicht:** „Zu dieser Referenz gibt es keinen Eintrag.“ heißt: vertippt, schon gelöscht oder die Statistik ist ausgeschaltet. Gleichartige Fehler nimmt der Log höchstens 50 Mal je Stunde auf.

<a id="nachschlagen"></a>

## Nachschlagen

### Wo ihr Ergebnisse ablest

| Was | Wo |
|---|---|
| Aufrufe, Nachweise, Geräte | Admin → System → Stud.App → Statistik |
| einzelne Fehler | Admin → System → Stud.App → Fehler-Log, Suche über die Referenz |
| Sperren | Admin → System → Stud.App → Gesperrte Personen |
| geänderte Einstellungen, Sperren, Web-Anmeldungen | Ereignisprotokoll von Stud.IP, Aktionen `APPCONNECT_*` |
| Ergebnis des Aufräumlaufs | Admin → System → Cronjobs, Log von „app-connect: Aufräumen“ |
| Zeilen des Plugins im Server | Fehlerprotokoll von PHP, Suche nach `app-connect` |

Die Einordnung in der Statistik:

| Einordnung | Bedeutung | Handeln? |
|---|---|---|
| ok | beantwortet | nein |
| korrekt abgelehnt | Das Plugin hat eine Regel angewendet, etwa eine Sperre | nein, außer es sind unerwartet viele |
| Fehler | wahrscheinlich ein Problem, steht auch im Fehler-Log | ja |
| unklar | Status allein reicht nicht für ein Urteil, meist eine Kernroute | bei Häufung ansehen |

<a id="meldungen"></a>

### Meldungen in der App

**Zugang gesperrt**

**Bedeutung:** Deine Hochschule hat die App für dein Konto gesperrt. Stud.IP im Browser geht weiter.

**Was hilft:** Neu installieren hilft nicht. Wende dich an den Support deiner Hochschule.

„Konten mit Admin- oder Root-Rolle können die App an dieser Hochschule nicht nutzen“ ist keine Sperre gegen dich, sondern eine Einstellung der Hochschule.

**Echtheit der App**

| Meldung | Bedeutung | Was hilft |
|---|---|---|
| Deine Hochschule verlangt eine aktuelle Stud.App | Deine Version ist zu alt | App im Store aktualisieren und neu verbinden |
| Diese App oder dieses Gerät kann sich nicht als Stud.App ausweisen | Die App stammt nicht aus dem Store, oder dem Gerät fehlt die nötige Sicherheits-Hardware | App aus App Store oder Google Play installieren. Hilft das nicht: Stud.IP im Browser nutzen und den Support fragen |

**Etwas ist schiefgelaufen**

**Bedeutung:** Eine Anfrage an deine Hochschule ist endgültig gescheitert. Die Meldung nennt HTTP-Status, Code und Referenz.

**Was hilft:** Später noch einmal versuchen. Bleibt es dabei, die Angaben kopieren und an den Support deiner Hochschule schicken. Über die Referenz findet er den Fehler. Sie enthält nichts über dich.

<a id="mails"></a>

### Mails des Plugins

| Betreff | Bedeutung | Was du tun solltest |
|---|---|---|
| Gerät verbunden | Ein Gerät wurde mit deinem Konto verbunden | Nichts, wenn du es warst. Sonst das Gerät sofort entfernen und dein Passwort ändern |
| Verbindung der App beendet | Ein schon verbrauchter Zugangsschlüssel tauchte erneut auf, vielleicht eine Kopie | App neu verbinden. Nutzt du ein Kalender-Abo, den Kalender-Schlüssel zurücksetzen |
| Anmeldung der App beendet | Eine Anmeldung im Browser hat kein Gerät registriert | Nichts, wenn du abgebrochen hast. Warst du es nicht, dein Passwort ändern |

<a id="pflege"></a>

## Diese Datei pflegen

- Neue Versionen kommen oben dazu, wie im [Changelog](CHANGELOG.md). Ältere Abschnitte bleiben stehen.
- Jeder Fall behält seine Nummer für immer. Der nächste neue bekommt die nächste freie Nummer, keine wird neu vergeben.
- Ändert eine Version das erwartete Ergebnis, wird der Fall an seiner Stelle berichtigt. Die Übersicht nennt die Version unter „Geändert“, und der neue Abschnitt führt ihn unter „Erneut testen“ auf.
- Fällt eine Funktion weg, bleibt der Fall mit dem Hinweis „Entfällt seit …“ stehen.
- Changelog und Testfall verweisen aufeinander. Der Eintrag im Changelog beginnt mit einem Anker `zu-ac-…` und endet mit „Test: …“, der Fall nennt den Eintrag in der Zeile „Changelog“.
- Einträge ohne sichtbare Wirkung brauchen keinen Testfall.

---

## English

The [changelog](CHANGELOG.md) says what changed. This file shows how to try it out and how to tell that it works. It is meant for everybody who runs a Stud.IP and for everybody who uses the Stud.App.

Jump to: [All cases](#overview) · [Version 1.3.1](#v1.3.1-en) · [Version 1.3.0](#v1.3.0-en) · [Reference](#reference) · [Maintaining this file](#maintaining)

### Preparation

- Test on a test instance first and back up the database before the update.
- You need a root account, a test account with the status `autor` and a device with the Stud.App.
- `https://studip.example.org` stands for the address of your instance.

<a id="overview"></a>

### All cases

★ is enough for a quick check after an update. "Changed" names the version in which the expected result last changed.

| Case | ★ | What | For | Since | Changed |
|---|---|---|---|---|---|
| [AC-001](#ac-001-en) | ★ | Update and migrations | operators | [1.3.1](#v1.3.1-en) | |
| [AC-002](#ac-002-en) | ★ | Connecting a device | operators | [1.3.1](#v1.3.1-en) | |
| [AC-003](#ac-003-en) | ★ | Blocking and unblocking a person | operators | [1.3.1](#v1.3.1-en) | |
| [AC-004](#ac-004-en) |  | Locking an account that is connected | operators | [1.3.1](#v1.3.1-en) | |
| [AC-005](#ac-005-en) |  | A new password ends connections | operators | [1.3.1](#v1.3.1-en) | |
| [AC-006](#ac-006-en) |  | Maximum age of a connection | operators | [1.3.1](#v1.3.1-en) | |
| [AC-007](#ac-007-en) | ★ | Observing the app check | operators | [1.3.1](#v1.3.1-en) | |
| [AC-008](#ac-008-en) |  | Requiring the app check | operators | [1.3.1](#v1.3.1-en) | |
| [AC-009](#ac-009-en) | ★ | Switching the forum on and off | operators | [1.3.1](#v1.3.1-en) | |
| [AC-010](#ac-010-en) |  | Wrong values in the configuration | operators | [1.3.1](#v1.3.1-en) | |
| [AC-011](#ac-011-en) |  | Notice of the university | operators | [1.3.0](#v1.3.0-en) | |
| [AC-012](#ac-012-en) | ★ | Finding an error by its reference | operators | [1.3.0](#v1.3.0-en) | |
| [AC-013](#ac-013-en) |  | Many people behind one address | operators | [1.3.1](#v1.3.1-en) | |
| [AC-014](#ac-014-en) | ★ | Checking the cleanup | operators | [1.3.1](#v1.3.1-en) | |
| [AC-015](#ac-015-en) |  | The core's token endpoint stays closed | operators | [1.3.1](#v1.3.1-en) | |
| [AC-016](#ac-016-en) | ★ | Connecting the app | users | [1.3.1](#v1.3.1-en) | |
| [AC-017](#ac-017-en) | ★ | Removing a device | users | [1.3.1](#v1.3.1-en) | |

<a id="v1.3.1-en"></a>

### [1.3.1](CHANGELOG.md#v1.3.1-en) - 2026-12-28

**Test again:** [AC-011](#ac-011-en) and [AC-012](#ac-012-en) if you come from 1.2.x. 1.3.0 was not available on its own.

#### For operators

<a id="ac-001-en"></a>

##### AC-001 ★ Update and migrations

Changelog: [Upgrade notes](CHANGELOG.md#zu-ac-001-1-en)

1. Install the plugin 1.3.1 and enable it in the plugin administration.
2. Run the open migrations: `027` to `032`, coming from 1.2.2 also `021` to `026`.
3. Open the discovery in the browser: `https://studip.example.org/jsonapi.php/v1/app-connect/discovery`

**Expected:** No migration is open. The address returns JSON with the name of your university. A device that was already connected goes on working without signing in again.  
**If not:** `404 app-connect-disabled` means that `APP_CONNECT_ENABLED` is off. On a server error check the migrations first, then the PHP error log.

<a id="ac-002-en"></a>

##### AC-002 ★ Connecting a device

Changelog: [Connecting again](CHANGELOG.md#zu-ac-002-1-en) · [Device name in mails](CHANGELOG.md#zu-ac-002-2-en)

1. As the test account: profile → settings → Stud.App connection, create a QR code and scan it with the app.
2. Scan the same code with a second device.

**Expected:** The first device appears in the list, and the account receives a mail. The second device is refused, because every code works only once. The statistics count one device more.  
**If not:** No mail: look for `connected mail not sent` in the error log and check the mail delivery of Stud.IP.

<a id="ac-003-en"></a>

##### AC-003 ★ Blocking and unblocking a person

Changelog: [Calendar key when blocking](CHANGELOG.md#zu-ac-003-1-en) · [Immediate end](CHANGELOG.md#zu-ac-003-2-en)

1. Admin → System → Stud.App → Blocked people: block the test account while the app is connected.
2. Reload a list in the app.
3. Try to connect again.
4. Lift the block and connect again.

**Expected:** The app signs the person out and names the block as the reason ([Messages](#messages-en)). The new attempt is refused for the same reason. The statistics show `403` with `app-connect-access-blocked`, sorted as "correctly refused". There is no entry in the error log. Blocking and unblocking are in the event log. If there was a calendar key, the old subscription returns nothing more. After lifting the block, connecting works.  
**Good to know:** Stud.IP in the browser stays open to the person.

<a id="ac-004-en"></a>

##### AC-004 Locking an account that is connected

Changelog: [Locked accounts](CHANGELOG.md#zu-ac-004-1-en) · [Immediate end](CHANGELOG.md#zu-ac-003-2-en)

1. Lock the test account in the core's user administration.
2. Reload a list in the app.

**Expected:** Access ends with the next request, not only when the token expires. The statistics show `401 app-connect-account-unavailable`.  
**If not:** `503 app-connect-check-failed` means that the plugin could not check the access and refuses to be on the safe side. The error log then says `app access could not be checked`, usually a problem with the database.

<a id="ac-005-en"></a>

##### AC-005 A new password ends connections

Changelog: [End of the connection](CHANGELOG.md#zu-ac-005-1-en)

1. With the app connected, change the password of the test account in Stud.IP.
2. Reload a list in the app.

**Expected:** All devices of the account are removed, the app signs out.  
**Good to know:** If LDAP or Shibboleth manages the password, Stud.IP does not learn about the change. Remove the devices by hand then or block the person for the app.

<a id="ac-006-en"></a>

##### AC-006 Maximum age of a connection

Changelog: [Maximum age](CHANGELOG.md#zu-ac-005-1-en)

1. Set `APP_CONNECT_MAX_CONNECTION_DAYS` to `1` and connect a device.
2. Open the app after more than one day.
3. Set the value back afterwards (default `0`, no maximum age).

**Expected:** The app asks for a new connection.  
**Caution:** The value applies to all connections of the instance. Only try this on a test instance.

<a id="ac-007-en"></a>

##### AC-007 ★ Observing the app check

Changelog: [App check](CHANGELOG.md#zu-ac-007-1-en)

1. Set `APP_CONNECT_APP_ATTESTATION` to `observe`.
2. Run the cron job "app-connect: cleanup" once.
3. Connect a device again with the app from version 1.1.0 from the store.
4. Open the statistics, table "App check".

**Expected:** The run of the cron job ends with `revocation list fetched`. The table shows a new row with the result `valid`. Nobody is refused.

How to read the table:

| Column | Value | Meaning |
|---|---|---|
| Check point | `pairing` / `code` / `refresh` | connecting by QR code / sign-in in the browser / renewal |
| Result | `valid` | genuine Stud.App |
| | `missing` | no proof, usually an app before 1.1 |
| | `invalid` | not the Stud.App from the store, such as a build of your own |
| | `revoked` | Google has revoked the key of the device |
| | `outdated` | cannot be checked, because the revocation list is missing or older than seven days |
| Chain | `apple` / `rkp` / `factory` / `none` | iPhone, iPad / newer Android / older Android / none |

**If not:** If the table stays empty, check whether the discovery contains a block `attestation`. On `outdated` or `revocation list not fetched` the server must be able to reach `https://android.googleapis.com/attestation/status`, through `HTTP_PROXY` if needed. Also check whether the cron jobs of Stud.IP run at all.

<a id="ac-008-en"></a>

##### AC-008 Requiring the app check

Changelog: [App check](CHANGELOG.md#zu-ac-007-1-en) · [Requiring the check](CHANGELOG.md#zu-ac-008-1-en)

Only after at least four weeks of `observe`, and when `missing` hardly occurs any more.

1. Set `APP_CONNECT_APP_ATTESTATION` to `enforce`.
2. Connect the app from the store.
3. If you have one: connect an app before 1.1 or a build of your own.

**Expected:** The app from the store connects as usual. The others are refused with a clear message ([Messages](#messages-en)). The event log names `APP_CONNECT_APP_ATTESTATION=enforce`.  
**Going back:** With `observe` everybody can connect again at once. People who were signed out already have to connect again.

<a id="ac-009-en"></a>

##### AC-009 ★ Switching the forum on and off

Changelog: [Forum switch](CHANGELOG.md#zu-ac-009-1-en)

1. `APP_CONNECT_FEATURE_FORUM` is off by default. Check in the app that no forum appears anywhere.
2. Switch it on, quit the app and open it again.
3. Switch it off, quit the app and open it again.

**Expected:** Switched on, the discovery lists the feature `forum` under `features`, and the app shows the tiles and offers the widget "New in the forums". Switched off, everything disappears again.  
**If not:** If the app shows "Forum on the web only", the switch is fine. The core currently only offers forums that can be read without signing in, and otherwise answers `403`. Before Stud.IP 6.1 there is no forum in the app.  
**Caution:** So do **not** make forums readable without signing in just to have them appear in the app.

<a id="ac-010-en"></a>

##### AC-010 Wrong values in the configuration

Changelog: [Warning after saving](CHANGELOG.md#zu-ac-010-1-en)

1. Set `APP_CONNECT_STATISTICS_RETENTION_DAYS` to `-5` and save.

**Expected:** A notice names the allowed range from 0 to 3650. The default applies (90 days), nothing is deleted.  
**Caution:** `0` is valid and switches statistics and error log off. The next cleanup then deletes both.

<a id="ac-013-en"></a>

##### AC-013 Many people behind one address

Changelog: [Limit per address](CHANGELOG.md#zu-ac-013-1-en)

Watch this in operation, such as at the start of the semester in the campus Wi-Fi.

**Expected:** Single wrong codes do not block the others. The limit is now 100 failed attempts per address in 10 minutes.  
**If not:** If `429` piles up at the token endpoint, somebody is trying codes in large numbers, or very many people share one address. Signing in in the browser still works.

<a id="ac-014-en"></a>

##### AC-014 ★ Checking the cleanup

Changelog: [Changes caught up on](CHANGELOG.md#zu-ac-014-1-en)

1. Admin → System → Cronjobs: run "app-connect: cleanup" once and open the log.

**Expected:** The run ends without an error. The log starts with `… changes made without the plugin caught up on`. A `0` is normal. The numbers of removed devices, statistics rows and error rows follow.  
**If not:** If there is no run, check whether the cron job is active and whether the cron jobs of Stud.IP run at all.

<a id="ac-015-en"></a>

##### AC-015 The core's token endpoint stays closed

Changelog: [Secret of the app client](CHANGELOG.md#zu-ac-015-1-en) · [Core endpoint](CHANGELOG.md#zu-ac-015-2-en)

1. Check that the migration `030` has run.
2. Leave a device that was connected before the update alone for more than an hour and then open the app.

**Expected:** The app goes on working without signing in again. It only renews its access through the plugin; the core's token endpoint gives it nothing any more.

#### For users

<a id="ac-016-en"></a>

##### AC-016 ★ Connecting the app

Changelog: [Connecting again](CHANGELOG.md#zu-ac-002-1-en) · [Limit per address](CHANGELOG.md#zu-ac-013-1-en)

1. In Stud.IP on the computer: profile → settings → Stud.App connection, create a QR code.
2. Choose "Scan QR code" in the app.

**Expected:** The app is connected, and you receive a mail with the name of the device.  
**If not:**

| Message | What you can do |
|---|---|
| The code has expired or was already used | Create a new code in Stud.IP. It is valid for five minutes and only once. |
| Too many attempts | Wait a few minutes or sign in in the browser |
| Connecting by QR code is switched off | Sign in in the browser |
| The Stud.App connection is not switched on | Check the address, otherwise ask the support of your university |

<a id="ac-017-en"></a>

##### AC-017 ★ Removing a device

Changelog: [Connecting again](CHANGELOG.md#zu-ac-002-1-en)

1. Remove the device in Stud.IP under "Stud.App connection".
2. Reload a list in the app.

**Expected:** The app signs out, deletes its data and says that the device was removed. You can connect it again afterwards.

<a id="v1.3.0-en"></a>

### [1.3.0](CHANGELOG.md#v1.3.0-en) - 2026-12-21

Withdrawn, its content is in 1.3.1.

#### For operators

<a id="ac-011-en"></a>

##### AC-011 Notice of the university

Changelog: [Notice](CHANGELOG.md#zu-ac-011-1-en)

1. Fill in `APP_CONNECT_DISCLAIMER`, such as "The Stud.App is not an offering of the university."
2. Connect one device by QR code and a second one by signing in in the browser.
3. Change the text, quit the apps and open them again.

**Expected:** With the QR code the notice is right at the button in Stud.IP, and the app does not ask again. After the sign-in in the browser the app shows it once. After the change it appears again.

<a id="ac-012-en"></a>

##### AC-012 ★ Finding an error by its reference

Changelog: [Error log](CHANGELOG.md#zu-ac-012-1-en) · [Reference in the server log](CHANGELOG.md#zu-ac-012-2-en)

1. Ask a person for the reference from the app ([Messages](#messages-en)).
2. Open the error log and search for it in the sidebar.
3. Search the PHP error log for `app-connect error [reference]`.

**Expected:** The entry names time, route, status, reason and the versions of app, Stud.IP and plugin. For an error of the core the line in the server log is next to its stack trace.  
**If not:** "There is no entry for this reference." means: mistyped, already deleted or the statistics are switched off. Errors of the same kind enter the log at most 50 times per hour.

<a id="reference"></a>

### Reference

#### Where to read results

| What | Where |
|---|---|
| requests, app checks, devices | Admin → System → Stud.App → Statistics |
| single errors | Admin → System → Stud.App → Error log, search by reference |
| blocks | Admin → System → Stud.App → Blocked people |
| changed settings, blocks, web sign-ins | event log of Stud.IP, actions `APPCONNECT_*` |
| result of the cleanup | Admin → System → Cronjobs, log of "app-connect: cleanup" |
| lines of the plugin on the server | PHP error log, search for `app-connect` |

How the statistics sort requests:

| Category | Meaning | Act? |
|---|---|---|
| ok | answered | no |
| correctly refused | the plugin applied a rule, such as a block | no, unless there are unexpectedly many |
| error | probably a problem, also in the error log | yes |
| unclear | the status alone is not enough to judge, usually a core route | look at it if it piles up |

<a id="messages-en"></a>

#### Messages in the app

**Access blocked**

**Meaning:** Your university has blocked the app for your account. Stud.IP in the browser still works.

**What helps:** Installing the app again does not help. Contact the support of your university.

"Admin and root accounts cannot use the app at this institution" is not a block against you but a setting of the university.

**Authenticity of the app**

| Message | Meaning | What helps |
|---|---|---|
| Your university requires an up-to-date Stud.App | Your version is too old | Update the app in the store and connect again |
| This app or device cannot prove that it is Stud.App | The app is not from the store, or the device lacks the security hardware needed | Install the app from the App Store or Google Play. If that does not help: use Stud.IP in the browser and ask the support |

**Something went wrong**

**Meaning:** A request to your university failed for good. The message names HTTP status, code and reference.

**What helps:** Try again later. If it stays, copy the details and send them to the support of your university. The reference lets them find the error. It contains nothing about you.

<a id="mails-en"></a>

#### Mails of the plugin

| Subject | Meaning | What you should do |
|---|---|---|
| Device connected | A device was connected to your account | Nothing if it was you. Otherwise remove the device at once and change your password |
| App connection ended | An access key that was already used turned up again, maybe a copy | Connect the app again. If you use a calendar subscription, reset the calendar key |
| App sign-in ended | A sign-in in the browser registered no device | Nothing if you cancelled. If it was not you, change your password |

<a id="maintaining"></a>

### Maintaining this file

- New versions are added at the top, as in the [changelog](CHANGELOG.md). Older sections stay.
- Every case keeps its number for good. The next new one gets the next free number, none is given twice.
- When a version changes the expected result, the case is corrected in its place. The overview names the version under "Changed", and the new section lists the case under "Test again".
- When a feature is dropped, the case stays with the note "Dropped in …".
- Changelog and test case point to each other. The entry in the changelog starts with an anchor `zu-ac-…-en` and ends with "Test: …", the case names the entry in the line "Changelog".
- Entries without a visible effect need no test case.
