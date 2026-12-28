# Changelog

**Deutsch** · [English](#english)

Alle nennenswerten Änderungen an diesem Projekt stehen in dieser Datei. Das Format folgt
[Keep a Changelog](https://keepachangelog.com/de/1.1.0/), die Versionen folgen
[Semantic Versioning](https://semver.org/lang/de/).

<a id="v1.3.1"></a>

## [1.3.1] - 2026-12-28

Zum Ausprobieren: [Testfälle zu 1.3.1](TESTCASES.md#v1.3.1)

Diese Version schließt mehrere Sicherheitslücken und führt den Nachweis der echten Stud.App
ein. Bitte aktualisieren.

### Sicherheit

- Die lesenden Routen `user-events`, `course-dates/places` und `user-language` verlangen ein Token
  des App-Clients wie die übrigen Routen mit Anmeldung. Web-Sitzung und HTTP Basic ergeben
  `401 app-connect-token-required` (GHSA-4jqf-qw9r-q2j5).
- `web-login` nimmt kein Passwort über HTTP Basic mehr an. Einen Link für die Anmeldung im Web
  bekommt nur noch das Token des App-Clients, jeder Link gehört damit zu einer App-Verbindung und
  endet mit ihr. Die Grenze für falsche Passwörter an dieser Route entfällt
  (GHSA-v66h-vmp3-rpxj).
- <a id="zu-ac-004-1"></a>Gesperrte, abgelaufene, nicht aktivierte oder gelöschte Konten und Rollen ohne App-Zugang
  verlieren den Zugang mit der nächsten Anfrage (`401 app-connect-account-unavailable`), auch an
  den Kern-Routen, statt erst mit dem Ablauf des Access-Tokens. Eine Sperre durch root gilt auch,
  wenn der Widerruf des Tokens scheitert. Lässt sich der Zugang nicht prüfen, antwortet das Plugin
  `503 app-connect-check-failed`, statt die Anfrage durchzulassen (GHSA-x6jq-6733-5559).
  Test: [AC-004](TESTCASES.md#ac-004).
- Eine Browser-Anmeldung, die kein Gerät registriert, bekommt nur ihr erstes Access-Token. Die
  Erneuerung wird abgelehnt, das Token-Paar widerrufen, und die Person bekommt die Mail
  „Anmeldung der App beendet“. Web-Login und Kalenderschlüssel gibt es nur für ein Token mit
  registriertem Gerät (`403 app-connect-device-required`) (GHSA-5pc7-8cr6-6mxf).
- <a id="zu-ac-008-1"></a>Instanzen können den Nachweis der echten Stud.App verlangen, siehe „App-Nachweis“ unter
  „Neu“ (GHSA-7chq-75xx-cqmx).
  Test: [AC-008](TESTCASES.md#ac-008).
- <a id="zu-ac-015-2"></a>Am Token-Endpunkt des Kerns lehnt das Plugin jetzt jeden Antrag des App-Clients ab, auch den
  Code-Tausch nach der Anmeldung im Browser, nicht nur die Erneuerung. Nur der Endpunkt des
  Plugins prüft den App-Nachweis und die Regeln, wer die App nutzen darf. Unter `enforce` lehnt
  `POST devices` eine Anmeldung ohne geprüften Schlüssel ab
  (`403 app-connect-attestation-required`) (#117).
  Der App-Client wird dabei wie im Kern an der Zahl seiner Client-ID erkannt, nicht an ihrer
  Schreibweise. Das gilt auch für die Regeln, wer die App nutzen darf.
  Test: [AC-015](TESTCASES.md#ac-015).
- <a id="zu-ac-015-1"></a>Der App-Client trägt im Kern jetzt ein zufälliges Secret, das niemand kennt. Der Token-Endpunkt
  des Kerns lehnt ihn damit auch dann ab, wenn eine Anfrage ohne das Plugin läuft: Stud.IP lässt
  sich je Sitzung ohne Plugins aufrufen. Bisher ließen sich dort mit einem eigenen Konto der
  App-Nachweis, die Bindung an ein Gerät und die Regeln zum App-Zugang umgehen. Bestehende
  Verbindungen bleiben erhalten. Der Endpunkt des Plugins verlangt bei der Anmeldung im Browser
  immer PKCE.
  Test: [AC-015](TESTCASES.md#ac-015).
- <a id="zu-ac-003-2"></a>Wird ein Konto gesperrt oder verliert es die Berechtigung für die App, enden seine
  App-Verbindungen sofort. Bisher wies erst die Prüfung der nächsten Anfrage das Token ab.
  Tests: [AC-003](TESTCASES.md#ac-003), [AC-004](TESTCASES.md#ac-004).
- Ohne die PHP-Erweiterung sodium nimmt der Kern Access-Tokens in weiteren Schreibweisen an. Die
  Prüfung des App-Zugangs erkennt jetzt auch diese.
- <a id="zu-ac-003-1"></a>Sperrt root eine Person für die App, setzt das Plugin auch ihren Kalenderschlüssel zurück,
  wenn der Kalenderschlüssel eingeschaltet ist. Die Mail „Verbindung der App beendet“ nennt
  Personen mit Kalenderschlüssel die Seite, auf der sie ihn zurücksetzen (#121).
  Test: [AC-003](TESTCASES.md#ac-003).
- Zu viele abgelehnte Token-Anfragen von einer Adresse beantwortet das Plugin mit `429`, ohne die
  Tokens zu öffnen. Jedes Öffnen kostet Rechenzeit.
- Lassen sich die Einstellungen des Plugins nicht lesen, antwortet es auf Anfragen mit einem
  Access-Token `503 app-connect-check-failed`, statt sie ungeprüft durchzulassen.
- <a id="zu-ac-014-1"></a>Was root in einer Sitzung ohne Plugins ändert (App-Verbindung oder Plugin ausschalten, Konto
  sperren oder löschen), holt der tägliche Aufräum-Cronjob jetzt nach. Bei ausgeschalteter
  App-Verbindung weist das Plugin auch ein übersehenes Token ab.
  Test: [AC-014](TESTCASES.md#ac-014).
- Von zwei gleichzeitigen Einlösungen desselben Codes nach der Browser-Anmeldung bekommt nur noch
  eine Tokens.

### Neu

- <a id="zu-ac-005-1"></a>App-Verbindungen enden jetzt auch, wenn die Person in Stud.IP ein neues Passwort setzt, wenn
  ein schon verbrauchtes Refresh-Token erneut vorgelegt wird (die Person bekommt dann die Mail
  „Verbindung der App beendet“) und nach einer einstellbaren Höchstdauer
  (`APP_CONNECT_MAX_CONNECTION_DAYS`, ab Werk keine) (#88). Ging die Antwort auf eine Erneuerung
  verloren, darf die App mit dem alten Refresh-Token noch einmal erneuern, solange niemand die
  neuen Tokens benutzt hat. Bisher war sie danach abgemeldet.
  Tests: [AC-005](TESTCASES.md#ac-005), [AC-006](TESTCASES.md#ac-006).
- <a id="zu-ac-007-1"></a>App-Nachweis: Instanzen können verlangen, dass sich die App bei Kopplung, Anmeldung im Browser
  und jeder Token-Erneuerung als echte Stud.App ausweist (App Attest unter iOS, Key Attestation
  unter Android). Das Plugin prüft selbst, ohne Apple oder Google anzurufen; der Cronjob lädt
  nur die öffentliche Sperrliste von Google. Der geprüfte Schlüssel wird am Gerät gespeichert,
  jede Erneuerung ist damit unterschrieben. Einstellung `APP_CONNECT_APP_ATTESTATION` mit `off`
  (ab Werk), `observe` und `enforce`, dazu `APP_CONNECT_APP_ATTESTATION_ANDROID_RKP_ONLY`.
  Neue Route `attestation/challenge`, Block `attestation` in der Discovery, Tabelle
  „App-Nachweis“ in der Statistik. Der Code-Tausch der Browser-Anmeldung nimmt jetzt auch die
  Gerätedaten und verbindet das Gerät dann gleich. Ein Zertifikat, das bis zu fünf Minuten
  später beginnt, gilt als gültig, damit eine leicht nachgehende Serveruhr die echte App nicht
  ablehnt. Unter Android gilt eine Kette nur, wenn allein das Zertifikat des Schlüssels eine
  KeyDescription trägt (#113) und der Schlüssel ein EC-Schlüssel ist (#131); fehlerhafte
  Zertifikate werden abgelehnt statt mit einem Serverfehler beantwortet (#115). Eigene Builds,
  Fork-Builds und Custom-ROMs werden nicht eigens unterstützt (#100).
  Tests: [AC-007](TESTCASES.md#ac-007), [AC-008](TESTCASES.md#ac-008).

- <a id="zu-ac-009-1"></a>Schalter `APP_CONNECT_FEATURE_FORUM` für die Foren der Veranstaltungen in der App, ab Werk aus.
  Solange er aus ist, zeigen die Apps nichts vom Forum an. Die Discovery meldet ihn als Funktion
  `forum`.
  Test: [AC-009](TESTCASES.md#ac-009).

### Geändert

- <a id="zu-ac-013-1"></a>Die Grenze für fehlgeschlagene Kopplungen je Adresse steigt von 10 auf 100 in 10 Minuten. Teilen
  sich viele Personen eine Adresse, etwa im Campus-WLAN hinter NAT, konnte eine einzelne Person das
  Koppeln für alle blockieren (#85).
  Tests: [AC-013](TESTCASES.md#ac-013), [AC-016](TESTCASES.md#ac-016).
- Die Grenze für Challenges des App-Nachweises liegt bei 300 je Adresse in 10 Minuten, damit sich
  auch hinter NAT viele Personen kurz nacheinander verbinden können.
- Für alle Grenzen je Adresse zählt eine IPv6-Adresse mit ihrem /64-Präfix. Ein einzelner
  Anschluss hat meist ein ganzes /64 und konnte so mit jeder Adresse einen neuen Zähler beginnen
  (#119).
- <a id="zu-ac-010-1"></a>Nach dem Speichern warnt die Konfiguration, wenn `APP_CONNECT_STATISTICS_RETENTION_DAYS` oder
  `APP_CONNECT_MAX_CONNECTION_DAYS` keine ganze Zahl von 0 bis 3650 ist. Eine negative
  Aufbewahrung gilt als ab Werk (90 Tage) statt als 0, die Zählung und Fehler-Log gelöscht hätte
  (#125).
  Test: [AC-010](TESTCASES.md#ac-010).

### Behoben

- <a id="zu-ac-002-1"></a>Verbindet sich ein Gerät neu, dessen Tokens schon beendet waren, bleiben die neuen Tokens
  gültig. Bisher widerrief das Plugin sie gleich mit.
  Tests: [AC-002](TESTCASES.md#ac-002), [AC-016](TESTCASES.md#ac-016), [AC-017](TESTCASES.md#ac-017).
- Schickt die App die Registrierung nach der Browser-Anmeldung zweimal gleichzeitig, gilt die
  erste, die zweite bekommt `409`. Bisher kam `500`.
- Der Kalender-Abruf nennt sein Zeitfenster (`meta.window`) und enthält auch Kurstermine, die zu
  Beginn des Fensters schon laufen.
- <a id="zu-ac-002-2"></a>Der Gerätename in den Mails kann keinen Link mehr enthalten.
  Test: [AC-002](TESTCASES.md#ac-002).
- Ein Logo auf dem eigenen Server lädt der Cronjob auch dann, wenn `$ABSOLUTE_URI_STUDIP` fehlt.
  Ein Logo, das während eines Abrufs hochgeladen wird, bleibt erhalten.
- Beim Einschalten warnt das Plugin, wenn die Apps die Adresse der Instanz nicht annehmen, etwa
  wegen eines eigenen Ports.
- Die Hinweise auf fehlende Schlüssel oder Support-Adresse stehen auf allen drei Seiten unter
  Admin → System → Stud.App. Zahlen und Zeiten dort folgen der Sprache der Oberfläche.
- Die Route `user-events` schneidet eigene Termine und Veranstaltungstermine an denselben
  Grenzen des Fensters ab. Bisher kamen eigene Termine des 15. Tags mit, und beim Blättern
  erschienen sie doppelt (#123).
- Ein Token eines gelöschten Kontos bekommt `401 app-connect-account-unavailable` statt
  `403 app-connect-access-privileged` (#127).
- Fragt die App den Kalenderschlüssel zweimal gleichzeitig zum ersten Mal ab, bekommen beide
  Antworten denselben Schlüssel (#129).
- Die Zahlen der Statistik stehen in der normalen Schriftfarbe statt in der Farbe von Links
  (#138).

### Entwicklung

- Ende-zu-Ende-Tests prüfen jetzt mit einem zweiten, echten OAuth2-Client, dass dessen Tokens an
  `me/ical-key`, `web-login` und `devices` scheitern und dass Token- und Widerrufs-Endpunkt seine
  Tokens nicht anrühren. Dieselben Routen werden auch mit Web-Sitzung und HTTP Basic geprüft. Die
  CI führt die Ende-zu-Ende-Tests für Stud.IP 6.0 bis 6.3 aus, bisher nur 6.0 und 6.3 (#86).
- Statische Analyse mit PHPStan (Stufe 3) gegen die Quellen des Kerns, in der CI als eigener
  Schritt (`make analyse`). Die Actions der Workflows sind auf Commit-SHAs festgelegt und werden
  über Dependabot aktualisiert. Zwei Docblocks standen an der falschen Methode (#87).
- Bausteine, die den Nachweis der echten Stud.App prüfen, ohne Apple oder Google anzurufen: App
  Attest unter iOS und Key Attestation unter Android, mit eigenen kleinen Lesern für CBOR und DER
  und den Wurzelzertifikaten von Apple und Google im Plugin. Vertrag `contract/attestation.md`
  mit Testvektoren aus Apples Beispiel und echten Geräteketten.
- Die App-ID der iOS-App steht im Code nur noch als Hash, so wie ihn auch der App-Nachweis von
  Apple enthält (#143).
- Die Tabelle der verbrauchten Refresh-Tokens führt die Gerätezeile im selben Spaltentyp wie die
  Gerätetabelle (#134).
- Der Lizenztext liegt zusätzlich als `LICENSE` im Hauptordner, wo GitHub ihn sucht (#141).

### Hinweise zum Update

- <a id="zu-ac-001-1"></a>Sechs Migrationen: `027` (verbrauchte Refresh-Tokens, Höchstdauer einer Verbindung), `028`
  (App-Nachweis), `029` (Schalter für das Forum), `030` (Secret des App-Clients) und `031`
  (Erneuerung nach einer verlorenen Antwort); `032` berichtigt eine Beschreibung. Von 1.2.2 oder 1.2.3 aus
  laufen dazu `021` bis `026` aus 1.3.0, von älteren 1.2-Versionen aus auch `018` bis
  `020`.
  Test: [AC-001](TESTCASES.md#ac-001).
- Der App-Nachweis ist ab Werk aus. Erst einige Wochen `observe` und die Tabelle „App-Nachweis“
  der Statistik ansehen, dann `enforce`. Unter `enforce` verbinden nur die Apps ab Version 1.1.
- Der App-Nachweis braucht die PHP-Erweiterung OpenSSL, die Stud.IP für OAuth2 ohnehin
  voraussetzt.
- Der Token-Endpunkt des Kerns gibt dem App-Client keine Tokens mehr. Die Apps nutzen ihn
  nicht und sind davon nicht betroffen.

<a id="v1.3.0"></a>

## [1.3.0] - 2026-12-21

Zum Ausprobieren: [Testfälle zu 1.3.0](TESTCASES.md#v1.3.0)

Das Release 1.3.0 ist zurückgezogen. Sein Inhalt steckt vollständig in 1.3.1; bitte 1.3.1
installieren.

Diese Version bündelt mehrere Erweiterungen rund um Transparenz, Statistik und Fehlersuche.
Sie enthält auch die Änderung aus 1.2.3, die nicht einzeln veröffentlicht wurde (#60).

### Sicherheit

- Die Regeln, wer die App nutzen darf, und der Schutz des Kern-Endpunkts vor Erneuerungen des
  App-Clients gelten unabhängig davon, wie die Adresse einer Anfrage geschrieben ist. Auch die
  Anmeldung im Browser gibt einem ausgeschlossenen Konto keine Tokens mehr
  (#68, GHSA-572j-mjc9-p86p).

### Neu

- <a id="zu-ac-011-1"></a>Konfigurierbarer Hinweistext auf der Seite „Stud.App Verbindung“ (`APP_CONNECT_DISCLAIMER`,
  zweisprachig mit `APP_CONNECT_DISCLAIMER_EN`): Eine Hochschule kann damit klarstellen, dass
  die Stud.App eine Drittanwendung und kein Angebot der Hochschule ist. Leer: kein Hinweis. Der
  Text wird der App über die Discovery mitgegeben, damit sie ihn bei der ersten Nutzung einmalig
  anzeigen und bestätigen lassen kann (#62, #66). Seite und App verwenden denselben Text, höchstens
  2000 Zeichen; das Plugin warnt nach dem Speichern, wenn es ihn nicht verwenden kann (#72).
  Bestätigt wird er nur einmal: beim Koppeln durch das Erzeugen des QR-Codes, nach einer Anmeldung
  im Browser in der App (#83).
  Test: [AC-011](TESTCASES.md#ac-011).
- Die Statistik der App-Aufrufe (Admin → System → Stud.App) schlüsselt Aufrufe jetzt nach
  Route, Status und Grund auf und ordnet sie ein (ok, korrekt abgelehnt, Fehler, unklar), damit
  erkennbar wird, ob ein 4xx/5xx ein echtes Instanz-Problem oder eine korrekt abgelehnte Anfrage
  ist. Der Grund ist der Fehlercode des Plugins; Kernrouten zeigen nur den Status (#65).
- <a id="zu-ac-012-1"></a>Neuer anonymer Fehler-Log (eigene Unterseite): ein Eintrag je Aufruf, der wahrscheinlich ein
  Problem ist (5xx sowie vom Plugin wegen falscher App-Angaben abgelehnte 4xx), mit Zeit,
  Methode, Route-Schablone, Grund, Plattform, App-, Core- und Plugin-Version, kurzer Ursache und
  einer zufälligen Referenz, die die App anzeigt. Ohne Person, Gerät oder Token. Aufbewahrung wie
  die Statistik (`APP_CONNECT_STATISTICS_RETENTION_DAYS`) (#65). Gleichartige Fehler nimmt der
  Log höchstens 50 Mal je Stunde auf; ein Suchfeld findet Einträge über die Referenz (#71).
  Test: [AC-012](TESTCASES.md#ac-012).
- Lehnt der Token-Endpunkt ein Konto ab, das die App nicht nutzen darf, nennt der OAuth2-Fehler
  in `app_connect_code` den Grund. Die App kann damit eine Sperre von einem entfernten Gerät
  unterscheiden (#70).
- <a id="zu-ac-012-2"></a>Jeder protokollierte Fehler bekommt eine Referenz, auch ein Kern-5xx ohne Plugin-Fehlercode,
  und das Plugin schreibt dazu je eine Zeile ins Server-Log (`app-connect error [Referenz]
  Status Methode Route`). So lässt sich ein gemeldeter Fehler über die Referenz im Server-Log
  wiederfinden, bei einem Kern-5xx direkt neben dem Stacktrace des Kerns (#65).
  Test: [AC-012](TESTCASES.md#ac-012).
- Die App sendet ihre Version anonym im Kopf `X-App-Version` mit; sie erscheint nur im Fehler-Log
  und benennt den Build, nicht das Gerät oder die Person (#65).

### Geändert

- Statistik-Seite (Admin → System → Stud.App): Der Überblick nennt jetzt zuerst die aktuell
  gekoppelten Geräte je Plattform und, wie viele im gewählten Zeitraum neu gekoppelt wurden.
  Die missverständliche Zeile „Aufrufe der App“ entfällt; die Tabelle „Aufrufe nach Art“
  bekommt eine Summenzeile (#64).
- Das Logo für die App verwaltet root in der Konfiguration: Admin → System → Konfiguration,
  „Logo für die App verwalten“ in der Seitenleiste. Bisher stand es auf „Stud.App Verbindung“ (#69).
- Die Hinweise auf fehlende OAuth2-Schlüssel und auf die fehlende Support-Adresse stehen unter
  Admin → System → Stud.App (#69).
- Die Statistik zählt auch Aufrufe, die wegen einer Sperre abgelehnt werden, und nennt die Gründe
  des Token-Endpunkts (#71).
- Betreiberhandbuch und Datenschutz-Textbaustein beschreiben Fehler-Log, App-Version, Hinweistext
  und den Schalter für Admin- und Root-Konten. **Bitte gleicht eure Datenschutzerklärung mit dem
  Textbaustein ab** (#73).

<a id="v1.2.3"></a>

## [1.2.3] - 2026-12-17

Nicht einzeln veröffentlicht, enthalten in 1.3.0.

### Behoben

- `APP_CONNECT_WEB_LOGIN_PRIVILEGED` wirkt jetzt auf die gesamte App-Verbindung von admin-
  und root-Konten, nicht mehr nur auf die Anmeldung im Web. Aus (Vorgabe) blendet den
  Profileintrag „Stud.App Verbindung“ aus, lehnt die Kopplung ab und trennt bereits
  verbundene Geräte dieser Konten an der JSON:API (`403 app-connect-access-privileged`) und
  beim Token-Refresh. Der Server widerruft die Tokens dabei nicht; die Stud.App meldet sich aber
  ab und wird nach dem Wiedereinschalten neu verbunden. Noch verbundene Geräte lassen sich weiter
  entfernen. Bisher zeigte das Profil trotz „Aus“ einen QR-Code, und eine Verbindung war
  möglich (#60).

<a id="v1.2.2"></a>

## [1.2.2] - 2026-12-15

### Neu

- Anonyme Statistik der App-Aufrufe unter Admin → System → Stud.App: Aufrufe der App an der
  JSON:API je Tag nach Methode, Route, Status und Plattform, ohne Person und ohne einzelnes
  Gerät, dazu die verbundenen Geräte je Plattform. Aufbewahrt nach
  `APP_CONNECT_STATISTICS_RETENTION_DAYS` (ab Werk 90 Tage; 0 schaltet die Zählung aus)
  (#53).
- Die Statistik lässt sich als CSV exportieren: die gespeicherten Zeilen des gewählten
  Zeitraums, im Format der übrigen Exporte von Stud.IP (#56).
- root kann Personen für die App sperren und die Sperre wieder aufheben, unter Admin →
  System → Stud.App oder in der Seitenleiste von „Person verwalten“. Die Sperre trennt
  sofort alle Geräte, verhindert neues Verbinden und lehnt Tokens der App an der JSON:API
  ab; Stud.IP im Browser bleibt nutzbar. Betreiberhandbuch, Benutzeranleitung und
  Datenschutz-Textbaustein sind ergänzt (#52).

### Behoben

- Die App-Verbindung lässt sich nur einschalten, wenn die OAuth2-Schlüssel des Kerns da und
  für den Webserver lesbar sind; sonst verweist die Meldung auf die Fehlerbehebung im
  Betreiberhandbuch, ohne Pfade oder Dateinamen zu nennen. Ist die Verbindung schon an,
  zeigt „Stud.App Verbindung“ root einen Hinweis. Bisher scheiterte die Anmeldung aus der
  App erst mit „Das OAuth2-Setup dieser Stud.IP-Installation ist fehlerhaft“. README und
  Betreiberhandbuch nennen die Schlüssel als Voraussetzung, die Einrichtungsschritte
  beginnen mit ihrer Prüfung, und die Fehlerbehebung beschreibt Ursache und Behebung (#50).
- Der Cronjob „app-connect: Aufräumen“ scheiterte mit dem Datenbankfehler 1267 („Illegal
  mix of collations“), wenn die OAuth2-Tabellen des Kerns in einer anderen Sortierung
  angelegt sind als die des Plugins, etwa `utf8mb4_general_ci`. Stud.IP schaltet den
  Cronjob danach ab. Eine Migration stellt die Token-IDs des Plugins auf `latin1_bin` um;
  der Vergleich gelingt nun mit jeder Sortierung. Nach dem Update `plugin:migrate`
  ausführen und den Cronjob unter Admin → System → Cronjobs wieder aktivieren (#58).

<a id="v1.2.1"></a>

## [1.2.1] - 2026-11-20

Version 1.2.1 setzt die Befunde eines zweiten externen Audits von Version 1.2.0
(Stand 13.11.) um.

### Sicherheit

- Die Sperre des Refresh am Token-Endpunkt des Kerns erkennt den App-Client auch im
  `Authorization`-Header. Unter PHP-FPM ließ sie sich umgehen, wenn der Client nur dort
  stand (GHSA-89w3-2cc5-878m).
- Falsche Passwörter bei der Anmeldung im Web per HTTP Basic sind auf 5 je Person in
  15 Minuten begrenzt; wer eine Sitzung der Person hat, kann das Passwort nicht mehr
  durchprobieren (#23).
- Der Datenexport nennt seine Spalten; die Hashes von Kopplungscodes und Links fallen weg
  (#24).
- Die Grenzen für alle Anfragen zusammen liegen bei 1000 fehlgeschlagenen Kopplungen und
  1200 Widerrufen je Minute. Ein einzelner Client konnte bisher die Kopplung für alle
  sperren oder jede Abmeldung scheitern lassen (#25).
- Der Abruf des Logos über einen Proxy geht an die geprüfte Adresse; bisher löste der Proxy
  den Namen selbst noch einmal auf (#26).
- Alle Routen verlangen, dass die App-Verbindung an ist und der App-Client existiert. Wer
  welche Route aufrufen darf, steht in `contract/route-access.md` (#29).

### Änderungen

- Parameter eines unerwarteten Typs (etwa `client_id[]`) ergeben den dokumentierten
  Fehler statt einer Warnung mit Status 200 (#20).
- Die Controller sind für PHP 8.2 und neuer vorbereitet (`#[\AllowDynamicProperties]`)
  (#22).
- Die Einstellungen werden je Anfrage einmal gelesen, die Discovery bleibt eine Minute im
  Cache des Kerns; Änderungen in der Sektion „Stud.App“ und am Logo gelten sofort (#27,
  #34).
- Die Mail „Gerät verbunden“ geht nach der Antwort hinaus; die Kopplung wartet nicht mehr
  auf den Mailserver (#28).
- Die Seiten laden ihre Skripte aus eigenen Dateien statt inline, für eine strenge Content
  Security Policy (#32).
- Weiterleitungen beim Abruf des Logos werden wie im Browser aufgelöst, Termine und
  Turnusse des Kalenders gesammelt geladen (#34).
- Innerer Umbau ohne Verhaltensänderung: gemeinsame Prüfungen, ein Antwortaufbau, Logik
  aus den Views, eigener Controller für das Logo, `TokenLineage`, `OperatorConfigListener`,
  Einstellungen der Routen über den Konstruktor (#21, #30, #31, #33, #34).

### Funktionen

- Stud.IP unter einem Unterpfad (etwa `https://example.org/studip/`) lässt sich verbinden.
  QR-Code und Verbindungslink tragen den Basispfad mit (`path` im Verbindungslink,
  Vertrag Abschnitt 3); die Apps erkennen eine Instanz an Server und Pfad. Abgelehnt wird
  nur noch ein Pfad, der sich nicht in den Link übernehmen lässt. Dafür braucht es
  App-Versionen, die den Basispfad kennen; ältere ignorieren ihn und melden „keine
  Stud.App-Verbindung“ (#6).

### Entwicklung

- Die Unit-Tests laufen in GitHub Actions auch mit PHP 8.4, Deprecations im eigenen Code
  lassen sie scheitern (#22). Neue End-to-End-Tests für die Punkte oben.
- End-to-End-Tests gegen ein echtes Stud.IP in Docker (`make test-e2e STUDIP=6.0` bis
  `6.3`), an der Wurzel und unter `/studip`: Discovery, Landing-Page, Kopplung, Erneuern
  und Widerruf, die Sperre des Refresh am Kern-Endpunkt, gesperrtes Konto, Ausschalten der
  App-Verbindung, Anmeldung im Web aus der App und der QR-Code im Profil. GitHub Actions
  führt sie für 6.0 und 6.3 aus (#12).

<a id="v1.2.0"></a>

## [1.2.0] - 2026-11-13

Version 1.2.0 setzt die Befunde eines externen Audits von Version 1.1.1 um.

### Sicherheit

- Kopplung, Erneuerung der Tokens und Anmeldung im Web prüfen das Konto wie die
  Passwortanmeldung des Kerns. Ein abgelaufenes, gesperrtes oder noch nicht aktiviertes
  Konto kann kein Gerät verbinden, und ein verbundenes Gerät verliert bei der nächsten
  Erneuerung den Zugang (GHSA-74w7-wfwq-mqj6).
- Der Token-Endpunkt des Kerns lehnt die Erneuerung von Tokens des App-Clients ab; die Apps
  erneuern ohnehin über das Plugin. Eine dort erneuerte Kette konnte „Gerät entfernen“
  entgehen. Ist eine Kette trotzdem gebrochen, beendet das Entfernen alle gültigen
  Anmeldungen der Person ohne Gerät, statt Nachfolger über Zeitstempel zu suchen
  (GHSA-96vf-38vj-xw35).
- Erneuern, Entfernen und Widerrufen sperren Gerätezeile und Refresh-Token in fester
  Reihenfolge. Zwei gleichzeitige Erneuerungen oder eine Erneuerung während des Entfernens
  konnten bisher eine gültige Token-Familie ohne Gerät hinterlassen (GHSA-mpgv-rh37-3q3h).
- Die Zähler der Grenzen (Kopplung, Widerruf, Kalender-Schlüssel) liegen in der neuen
  Tabelle `app_connect_counters` und zählen atomar. Im Cache konnten sich gleichzeitige
  Anfragen gegenseitig überschreiben, sodass die Grenzen nicht griffen
  (GHSA-h233-jcr9-9x32).
- Konten mit den Rollen admin und root nutzen die Anmeldung im Web aus der App nur, wenn
  der neue Schalter `APP_CONNECT_WEB_LOGIN_PRIVILEGED` an ist; ab Werk ist er aus (#8).
- Ausschalten von `APP_CONNECT_ENABLED` beendet alle Verbindungen endgültig: Alle Geräte
  gelten als entfernt, alle Tokens der App werden widerrufen. Bisher wurden alte
  Verbindungen nach dem Wiedereinschalten wieder gültig. Deaktivieren des Plugins pausiert
  weiterhin nur (#9).

### Funktionen

- Das Plugin liefert das Logo der Hochschule selbst aus: `GET /jsonapi.php/v1/app-connect/logo`
  ohne Anmeldung, mit `ETag`/`304` und einen Tag cachebar. Die Apps laden das Logo nur vom
  Server der Instanz; ein Logo auf einem anderen Server erschien bisher nicht (#1).
  - Das Plugin ruft die Adresse aus `APP_CONNECT_LOGO_URL` nach dem Speichern und täglich
    im Cronjob ab und speichert eine geprüfte Kopie in der neuen Tabelle `app_connect_logo`:
    nur https, keine internen Netze, höchstens drei Weiterleitungen, PNG, JPEG oder WebP bis
    512 KB mit 32 bis 2048 Pixeln je Seite; SVG wird abgelehnt. Scheitert ein späterer
    Abruf, bleibt die letzte gute Kopie.
  - Statt einer Adresse kann root auf „Stud.App Verbindung“ eine Bilddatei hochladen (gleiche
    Prüfungen). Sie hat Vorrang vor `APP_CONNECT_LOGO_URL`, bis sie entfernt wird.
  - `branding.logoUrl` in der Discovery zeigt auf die Route, mit einer Version für den
    Cache, und fehlt ohne gültiges Bild.
  - Für root zeigt „Stud.App Verbindung“ das Logo, den Zeitpunkt des Abrufs oder den Grund
    der Ablehnung sowie „Logo neu laden“.

### Änderungen

- „Gerät entfernen“ sagt, was endet und was nicht: Die App auf dem Gerät verliert den
  Zugang; ein Kalender-Abo und eine im Browser geöffnete Sitzung bleiben. Bestätigung,
  Meldung, Hilfetext und Nutzer-Doku nennen das (#7).
- Die Spalte „Zuletzt verwendet“ heißt „Zuletzt aktiv“ und zeigt den Tag der letzten
  Token-Erneuerung; der Hilfetext erklärt das (#11).
- Liegt Stud.IP unter einem Unterpfad (etwa `/studip`), lässt sich die App-Verbindung nicht
  einschalten, und das Plugin sagt warum. Die Apps erreichen solche Instanzen nicht;
  Admin-Doku und Vertrag nennen die Voraussetzung (#6).

### Dokumentation

- Die Admin-Doku sagt, dass die Funktionsschalter steuern, was die App anbietet, und keine
  Berechtigungen sind; serverseitig gesperrt werden nur die Routen des Plugins (#10).

### Entwicklung

- Integrationstests gegen MariaDB (`make test-integration`), unter anderem für das
  einmalige Einlösen von Kopplungscode und Web-Ticket bei gleichzeitigen Anfragen. GitHub
  Actions prüft jede Änderung mit PHP 8.1 bis 8.3 (#12).

### Hinweise zum Update

- Drei Migrationen: `015` (Logo), `016` (Schalter für admin und root), `017` (Zähler).
- Nach dem Update gelten die Zähler der Grenzen neu; die Werte im Cache werden nicht mehr
  gelesen.
- admin- und root-Konten öffnen Stud.IP-Seiten aus der App erst wieder ohne Anmeldung,
  wenn ihr `APP_CONNECT_WEB_LOGIN_PRIVILEGED` einschaltet.

<a id="v1.1.1"></a>

## [1.1.1] - 2026-11-08

### Änderungen

- Das Manifest nennt Stud.IP 6.3 als höchste Version. Das Plugin läuft mit Stud.IP 6.0
  bis 6.3; der Kern vergleicht nur Haupt- und Nebenversion, sodass jedes 6.3.x passt.
- Der Widerruf lässt 300 statt 30 Anfragen je Adresse in 10 Minuten zu. Hinter einem
  gemeinsamen Netz der Hochschule (NAT, Proxy) teilen sich viele Personen eine Adresse;
  die Grenze für die ganze Instanz bleibt bei 300 je Minute.

<a id="v1.1.0"></a>

## [1.1.0] - 2026-11-08

### Funktionen

- Widerruf nach RFC 7009: `POST /jsonapi.php/v1/app-connect/revoke`, in der Discovery als
  `oauth2.revocationEndpoint` angekündigt. Beim Abmelden in der App enden Tokens und Gerät
  auch auf dem Server.

### Änderungen

- Die Zähler der Grenzen speichern Adressen nur noch als HMAC mit einem zufälligen
  Schlüssel der Installation.
- Ohne `APP_CONNECT_SUPPORT_EMAIL` weisen Konfiguration und „Stud.App Verbindung“ darauf
  hin, dass Meldungen von Inhalten an support@studapp2.de gehen.

### Dokumentation

- Der Datenschutzbaustein nennt OpenMensa, Links, Web-Anmeldung, Ereignisprotokoll und den
  Meldeweg; die Grenze bei `REMOTE_ADDR` hinter Proxys ist beschrieben.

<a id="v1.0.0"></a>

## [1.0.0] - 2026-11-02

Erste veröffentlichte Version.

### Funktionen

- **Discovery**: `GET /jsonapi.php/v1/app-connect/discovery` liefert die öffentlichen
  Instanzdaten aus einer festen Feld-Allowlist, mit `ETag`/`304` und
  `404 app-connect-disabled`, solange die App-Verbindung aus ist; dazu die Sprache der
  Instanz (`instance.locale`) und die eingeschalteten Funktionen.
- **Ein OAuth2-Client**: ein öffentlicher PKCE-Client „Stud.App“ für alle
  App-Installationen, beim Einschalten angelegt oder wiederverwendet, beim Ausschalten
  sowie beim Deaktivieren oder Deinstallieren des Plugins widerrufen. „Entwickelt durch“
  unter „Drittanwendungen“ verweist auf studapp2.de.
- **Token-Endpunkt**: `POST /jsonapi.php/v1/app-connect/token` für den App-Client
  (`authorization_code`, `refresh_token`, `urn:studip:app-connect:pairing`); die
  Erneuerung führt die Gerätebindung mit.
- **Verbinden aus dem Profil**: Seite Profil → Einstellungen → „Stud.App Verbindung“
  direkt über „Drittanwendungen“: einmaliger Kopplungscode (26 Zeichen, fünf Minuten, nur
  als Hash gespeichert) als QR-Code, Rückmeldung der Verbindung, Liste aller Geräte mit
  Entfernen und Beenden von Anmeldungen ohne Gerät. Die erste Einlösung eines Codes
  gewinnt; Fehlversuche sind je Adresse und insgesamt begrenzt (`429 slow_down`).
- **Registrierung nach Browser-Anmeldung**: `POST /jsonapi.php/v1/app-connect/devices`
  bindet das aufrufende Token an ein Gerät (`201`, `409`, wenn schon gebunden).
- **Widerruf**: Entfernen eines Geräts widerruft seine ganze Token-Kette, auch Tokens,
  die am Endpunkt des Kerns erneuert wurden; ein Widerruf unter „Drittanwendungen“ beendet
  das Gerät ebenfalls.
- **Verbindungsmail**: bei jeder neuen Verbindung (in der Sprache der Person), ohne
  Code und ohne IP-Adresse; der Link führt auf die beim Einschalten gespeicherte Adresse.
- **Landing-Page**: `plugins.php/appconnect/get` mit Store-Links und „In der App
  öffnen“; der Code bleibt im URL-Fragment (`no-store`, `no-referrer`).
- **Kalender**: `GET /jsonapi.php/v1/app-connect/user-events` liefert für zwei Wochen
  eigene Termine, Termine der im Kalender angezeigten Veranstaltungen und Ausfälle, jeder
  Veranstaltungstermin mit der Farbgruppe der Person (`color`), in den Ressourcen der
  Kern-Route `users/{id}/events`, jedes Vorkommen einer Serie als eigene Ressource;
  Funktion `userEvents`, Schalter `APP_CONNECT_FEATURE_USER_EVENTS`.
- **Kalender-Schlüssel**: `GET`/`DELETE /jsonapi.php/v1/app-connect/me/ical-key` gibt
  den eigenen iCal-Schlüssel und die `webcal://`-Adresse heraus bzw. setzt ihn zurück, nur
  für das Token der App; Funktion `icalKey`, Schalter `APP_CONNECT_FEATURE_ICAL_KEY`.
  Neue Schlüssel erzeugt das Plugin selbst (32 Zeichen aus `random_int`), höchstens fünf
  pro Person und Stunde (`429`); ein vorhandener Schlüssel bleibt.
- **Orte von Terminen**: `GET /jsonapi.php/v1/app-connect/course-dates/places` liefert die
  gebuchten Räume von bis zu 50 Terminen mit Koordinaten und Raumfinder-Link, sonst die
  Freitext-Raumangabe; Funktion `eventPlaces`.
- **Sprache der Person**: `GET /jsonapi.php/v1/app-connect/user-language` liefert die
  Profilsprache oder die Vorgabe der Instanz; Funktion `userLanguage`.
- **Anmeldung im Web aus der App**: `POST /jsonapi.php/v1/app-connect/web-login` liefert
  einen einmaligen Link (60 Sekunden, nur als Hash gespeichert); der Browser fragt „Als
  <Name> anmelden?“, bevor er anmeldet. Funktion `webLogin`, Schalter
  `APP_CONNECT_FEATURE_WEB_LOGIN`.
- **Courseware**: die Discovery meldet `courseware`, solange das Kernmodul Courseware
  aktiv ist; `APP_CONNECT_FEATURE_COURSEWARE` schaltet es aus.
- **Betreiber-Einstellungen**: Konfigurationseinträge der Sektion „Stud.App“ unter Admin →
  System → Konfiguration: App-Verbindung, Kopplung, Profileintrag, Name und Kurzname,
  Datenschutzerklärung, Store-Links, Support-Adresse, Logo, Akzentfarbe, Links, Mensa-Quelle,
  Raumfinder und Schalter der Funktionen. Adressen nur mit `https://`.
- **Aufbewahrung**: täglicher Cronjob: Kopplungscodes einen Tag nach Ablauf, Links für die
  Anmeldung im Web einen Tag nach Ausstellung, Gerätezeilen einen Monat nach Ablauf ihres
  Refresh-Tokens; das Löschen eines Kontos entfernt dessen Zeilen sofort. Einträge des
  Ereignisprotokolls zu Web-Anmeldung und Kalender-Schlüssel laufen nach 90 Tagen ab.
- **Sprachen**: Seiten, Verbindungsmail und Cronjob auf Deutsch und Englisch (eigene
  Textdomäne `app-connect`); die Seiten siezen wie die übrige Oberfläche von Stud.IP.
- **Datenauskunft**: Geräte, Kopplungscodes und Links für die Anmeldung im Web erscheinen
  in der Personendaten-Auskunft von Stud.IP (`PrivacyPlugin`).
- **Schutz der Seiten**: die Seiten des Plugins lassen sich nicht einbetten
  (`X-Frame-Options`, `frame-ancestors`).
- **Lizenz**: GPL-3.0-or-later mit Zusatzbedingungen nach Abschnitt 7
  (`SUPPLEMENTAL-TERMS.txt`): Namensnennung und Lizenzhinweis bleiben in den rechtlichen
  Hinweisen erhalten, geänderte Fassungen sind zu kennzeichnen. Die Hilfelasche von
  „Stud.App Verbindung“ und „App holen“ erklärt die Seite und zeigt am Ende diese Hinweise.
- **Vertrag**: JSON-Schema der Discovery, Regeln für Verbindungslinks, Landing-Page und
  Routen sowie gemeinsame Test-Vektoren für Plugin und Apps.
- **Dokumentation**: Anleitungen für Nutzende, Betreiber und Entwicklung; `make dist`
  baut das Plugin-ZIP, derselbe Commit ergibt immer dieselbe Datei.

---

## English

All notable changes to this project are documented in this file. The format follows
[Keep a Changelog](https://keepachangelog.com/en/1.1.0/); versions follow
[Semantic Versioning](https://semver.org/).

<a id="v1.3.1-en"></a>

### [1.3.1] - 2026-12-28

To try it out: [test cases for 1.3.1](TESTCASES.md#v1.3.1-en)

This version closes several security gaps and introduces proof of the genuine Stud.App. Please
update.

#### Security

- The reading routes `user-events`, `course-dates/places` and `user-language` require a token of
  the app client, like the plugin's other routes that need a sign-in. A web session and HTTP Basic
  get `401 app-connect-token-required` (GHSA-4jqf-qw9r-q2j5).
- `web-login` no longer accepts a password over HTTP Basic. Only a token of the app client gets a
  link for the web sign-in, so every link belongs to an app connection and ends with it. The limit
  for wrong passwords at this route is gone (GHSA-v66h-vmp3-rpxj).
- <a id="zu-ac-004-1-en"></a>Locked, expired, not activated or deleted accounts and roles without app access lose access with
  the next request (`401 app-connect-account-unavailable`), also at the core's routes, instead of
  only when the access token expires. A block set by root holds even when revoking the token
  fails. When access cannot be checked, the plugin answers `503 app-connect-check-failed` instead
  of letting the request through (GHSA-x6jq-6733-5559).
  Test: [AC-004](TESTCASES.md#ac-004-en).
- A browser sign-in that registers no device gets only its first access token. The refresh is
  refused, the token pair revoked, and the person gets the mail "App sign-in ended". Web login and
  the calendar key are only available to a token with a registered device
  (`403 app-connect-device-required`) (GHSA-5pc7-8cr6-6mxf).
- <a id="zu-ac-008-1-en"></a>Instances can require proof of the genuine Stud.App, see "App check" under "Added"
  (GHSA-7chq-75xx-cqmx).
  Test: [AC-008](TESTCASES.md#ac-008-en).
- <a id="zu-ac-015-2-en"></a>At the core's token endpoint the plugin now refuses every request of the app client, also the
  code exchange after the browser sign-in, not only the refresh. Only the plugin's endpoint checks
  the app attestation and the rules who may use the app. Under `enforce`, `POST devices` refuses a
  sign-in without a checked key (`403 app-connect-attestation-required`) (#117).
  The app client is recognised by the number of its client id, as in the core, not by how it is
  written. This also holds for the rules who may use the app.
  Test: [AC-015](TESTCASES.md#ac-015-en).
- <a id="zu-ac-015-1-en"></a>In the core the app client now carries a random secret nobody knows. With it the core's token
  endpoint refuses the client also when a request runs without the plugin: Stud.IP can be used
  without plugins per session. Before, someone with an account of their own could get past the app
  check, the binding to a device and the rules who may use the app there. Existing connections
  stay. The plugin's endpoint always requires PKCE for the browser sign-in.
  Test: [AC-015](TESTCASES.md#ac-015-en).
- <a id="zu-ac-003-2-en"></a>When an account is locked or loses its permission to use the app, its app connections end at
  once. Before, only the check of the next request turned the token away.
  Tests: [AC-003](TESTCASES.md#ac-003-en), [AC-004](TESTCASES.md#ac-004-en).
- Without the PHP extension sodium the core accepts access tokens in further spellings. The check
  of app access now recognises these as well.
- <a id="zu-ac-003-1-en"></a>When root blocks a person for the app, the plugin also resets their calendar key, if the
  calendar key is switched on. The mail "App connection ended" names the page to reset it to
  people who have a calendar key (#121).
  Test: [AC-003](TESTCASES.md#ac-003-en).
- Too many refused token requests from one address are answered with `429` without opening the
  tokens. Each opening costs computing time.
- When the plugin's settings cannot be read, requests with an access token get
  `503 app-connect-check-failed` instead of passing unchecked.
- <a id="zu-ac-014-1-en"></a>What root changes in a session without plugins (switching off the app connection or the plugin,
  locking or deleting an account), the daily cleanup cronjob now catches up on. While the app
  connection is switched off, the plugin also refuses a token that was missed.
  Test: [AC-014](TESTCASES.md#ac-014-en).
- Of two exchanges of the same code at once after the browser sign-in, only one gets tokens now.

#### Added

- <a id="zu-ac-005-1-en"></a>App connections now also end when the person sets a new password in Stud.IP, when a refresh
  token that was already used up is presented again (the person then gets the mail "App
  connection ended"), and after a configurable maximum age (`APP_CONNECT_MAX_CONNECTION_DAYS`,
  none by default) (#88). When the answer to a refresh got lost, the app may refresh with the
  old refresh token once more, as long as nobody has used the new tokens. Before, it was signed
  out.
  Tests: [AC-005](TESTCASES.md#ac-005-en), [AC-006](TESTCASES.md#ac-006-en).
- <a id="zu-ac-007-1-en"></a>App check: instances can require the app to prove at pairing, at the browser sign-in and at
  every token refresh that it is the genuine Stud.App (App Attest on iOS, Key Attestation on
  Android). The plugin verifies this itself, without calling Apple or Google; the cron job only
  downloads Google's public revocation list. The verified key is stored with the device, and
  every refresh is signed with it. Setting `APP_CONNECT_APP_ATTESTATION` with `off` (default),
  `observe` and `enforce`, plus `APP_CONNECT_APP_ATTESTATION_ANDROID_RKP_ONLY`. New route
  `attestation/challenge`, block `attestation` in the discovery, table "App check" in the
  statistics. The code exchange of the browser sign-in now also takes the device data and then
  connects the device at once. A certificate that starts up to five minutes later counts as
  valid, so a server clock slightly behind does not refuse the genuine app. On Android a chain
  counts only when the key's certificate alone carries a KeyDescription (#113) and the key is an
  EC key (#131); malformed certificates are refused instead of answered with a server error
  (#115). Own builds, fork builds and custom ROMs are not specifically supported (#100).
  Tests: [AC-007](TESTCASES.md#ac-007-en), [AC-008](TESTCASES.md#ac-008-en).

- <a id="zu-ac-009-1-en"></a>Switch `APP_CONNECT_FEATURE_FORUM` for the courses' forums in the app, off by default. While it
  is off, the apps show nothing of the forum. The discovery announces it as the feature `forum`.
  Test: [AC-009](TESTCASES.md#ac-009-en).

#### Changed

- <a id="zu-ac-013-1-en"></a>The limit for failed pairings per address rises from 10 to 100 in 10 minutes. Where many people
  share one address, such as a campus network behind NAT, a single person could block pairing for
  everyone (#85).
  Tests: [AC-013](TESTCASES.md#ac-013-en), [AC-016](TESTCASES.md#ac-016-en).
- The limit for challenges of the app check is 300 per address in 10 minutes, so that many people
  behind NAT can connect shortly after one another.
- For every limit per address an IPv6 address counts by its /64 prefix. A single connection
  usually holds a whole /64 and could start a new counter with every address (#119).
- <a id="zu-ac-010-1-en"></a>After saving, the configuration warns when `APP_CONNECT_STATISTICS_RETENTION_DAYS` or
  `APP_CONNECT_MAX_CONNECTION_DAYS` is not a whole number from 0 to 3650. A negative retention
  counts as the default (90 days) instead of 0, which would have deleted the statistics and the
  error log (#125).
  Test: [AC-010](TESTCASES.md#ac-010-en).

#### Fixed

- <a id="zu-ac-002-1-en"></a>When a device whose tokens had already ended connects again, the new tokens stay valid. Before,
  the plugin revoked them right away.
  Tests: [AC-002](TESTCASES.md#ac-002-en), [AC-016](TESTCASES.md#ac-016-en), [AC-017](TESTCASES.md#ac-017-en).
- When the app sends the registration after the browser sign-in twice at once, the first one
  counts and the second gets `409`. Before, it got `500`.
- The calendar route names its window (`meta.window`) and also returns course dates that are
  already running when the window begins.
- <a id="zu-ac-002-2-en"></a>The device name in the mails can no longer contain a link.
  Test: [AC-002](TESTCASES.md#ac-002-en).
- The cronjob fetches a logo on the instance's own server also when `$ABSOLUTE_URI_STUDIP` is
  missing. A logo uploaded during a fetch stays.
- When switched on, the plugin warns if the apps do not accept the instance's address, for example
  because of its own port.
- The notices about missing keys or a missing support address appear on all three pages under
  Admin → System → Stud.App. Numbers and times there follow the interface language.
- The route `user-events` cuts personal entries and course dates at the same edges of the
  window. Before, personal entries of the 15th day came along and showed up twice when paging
  (#123).
- A token of a deleted account gets `401 app-connect-account-unavailable` instead of
  `403 app-connect-access-privileged` (#127).
- When the app asks for the calendar key twice at once for the first time, both answers get the
  same key (#129).
- The numbers of the statistics are shown in the normal text colour instead of the colour of
  links (#138).

#### Development

- End-to-end tests now use a second, genuine OAuth2 client to check that its tokens fail at
  `me/ical-key`, `web-login` and `devices`, and that the token and revocation endpoints leave its
  tokens alone. The same routes are checked with a web session and HTTP Basic as well. The CI runs
  the end-to-end tests for Stud.IP 6.0 to 6.3, before only 6.0 and 6.3 (#86).
- Static analysis with PHPStan (level 3) against the core's sources, as a step of its own in the
  CI (`make analyse`). The workflows' Actions are pinned to commit SHAs and updated through
  Dependabot. Two docblocks stood at the wrong method (#87).
- Building blocks that verify proof of the genuine Stud.App without calling Apple or Google: App
  Attest on iOS and Key Attestation on Android, with small own readers for CBOR and DER and
  Apple's and Google's root certificates in the plugin. Contract `contract/attestation.md` with
  test vectors from Apple's sample and real device chains.
- The App ID of the iOS app is in the code only as its hash, as Apple's proof contains it (#143).
- The table of used-up refresh tokens keeps the device row in the same column type as the device
  table (#134).
- The license text is also in the root folder as `LICENSE`, where GitHub looks for it (#141).

#### Upgrade notes

- <a id="zu-ac-001-1-en"></a>Six migrations: `027` (used-up refresh tokens, maximum age of a connection), `028` (app
  check), `029` (switch for the forum), `030` (secret of the app client) and `031` (refresh after
  a lost answer); `032` corrects a description. From 1.2.2 or 1.2.3, `021` to
  `026` of 1.3.0 run as well, from earlier 1.2 versions also `018` to `020`.
  Test: [AC-001](TESTCASES.md#ac-001-en).
- The app check is off by default. Run `observe` for some weeks and look at the table "App check"
  in the statistics first, then `enforce`. Under `enforce` only the apps from version 1.1 on
  connect.
- The app check needs the PHP extension OpenSSL, which Stud.IP requires for OAuth2 anyway.
- The core's token endpoint no longer hands out tokens to the app client. The apps do not use it
  and are not affected.

<a id="v1.3.0-en"></a>

### [1.3.0] - 2026-12-21

To try it out: [test cases for 1.3.0](TESTCASES.md#v1.3.0-en)

The release 1.3.0 is withdrawn. Its content is fully contained in 1.3.1; please install 1.3.1.

This version bundles several extensions around transparency, statistics and debugging. It also
contains the change of 1.2.3, which was not released on its own (#60).

#### Security

- The rules for who may use the app, and the guard that keeps refreshes of the app client away
  from the core's endpoint, hold however the address of a request is written. The sign-in in the
  browser no longer gives tokens to an account kept out of the app either
  (#68, GHSA-572j-mjc9-p86p).

#### Added

- <a id="zu-ac-011-1-en"></a>Configurable notice on the "Stud.App Verbindung" page (`APP_CONNECT_DISCLAIMER`, bilingual
  with `APP_CONNECT_DISCLAIMER_EN`): a university can state that the Stud.App is a third-party
  application and not an offering of the university. Empty: no notice. The text is announced to
  the app through the discovery, so the app can show it once on first use and have it confirmed
  (#62, #66). Page and app use the same text, at most 2000 characters; the plugin warns after
  saving when it cannot use it (#72). It is confirmed only once: by creating the QR code when
  pairing, in the app after signing in through the browser (#83).
  Test: [AC-011](TESTCASES.md#ac-011-en).
- The statistics of the app's requests (Admin → System → Stud.App) now break requests down by
  route, status and reason and sort each into a category (ok, correctly refused, error, unclear),
  so it is visible whether a 4xx/5xx is a real instance problem or a correctly refused request.
  The reason is the plugin's error code; core routes show only the status (#65).
- <a id="zu-ac-012-1-en"></a>A new anonymous error log (its own sub-page): one row per request that is likely a problem (any
  5xx, and 4xx the plugin refused because the app sent something wrong), with the time, method,
  route pattern, reason, platform, app, core and plugin version, a short cause and a random
  reference the app shows. Without a person, device or token. Kept as long as the statistics
  (`APP_CONNECT_STATISTICS_RETENTION_DAYS`) (#65). Errors of the same kind enter the log at most
  50 times per hour; a search field finds entries by their reference (#71).
  Test: [AC-012](TESTCASES.md#ac-012-en).
- When the token endpoint refuses an account that may not use the app, the OAuth2 error names the
  reason in `app_connect_code`, so the app can tell a block from a removed device (#70).
- <a id="zu-ac-012-2-en"></a>Every logged error gets a reference, a core 5xx without a plugin error code included, and the
  plugin writes one line per error to the server log (`app-connect error [reference] status
  method route`). A reported error can thus be found again by its reference in the server log,
  for a core 5xx right next to the core's stack trace (#65).
  Test: [AC-012](TESTCASES.md#ac-012-en).
- The app sends its version anonymously in the `X-App-Version` header; it appears only in the
  error log and names the build, not the device or the person (#65).

#### Changed

- Statistics page (Admin → System → Stud.App): the overview now leads with the currently
  connected devices per platform and how many were newly connected in the chosen period. The
  misleading "requests of the app" line is gone; the per-type call table gets a sum row (#64).
- root manages the logo of the app in the configuration: Admin → System → Konfiguration, "Logo für
  die App verwalten" in the sidebar. It used to be on "Stud.App Verbindung" (#69).
- The notices about missing OAuth2 keys and a missing support address are under Admin → System →
  Stud.App (#69).
- The statistics also count requests refused because of a block and name the reasons of the token
  endpoint (#71).
- The operator's manual and the text for your privacy policy describe the error log, the app
  version, the notice and the switch for admin and root accounts. **Please check your privacy
  policy against the text** (#73).

<a id="v1.2.3-en"></a>

### [1.2.3] - 2026-12-17

Not released on its own, contained in 1.3.0.

#### Fixed

- `APP_CONNECT_WEB_LOGIN_PRIVILEGED` now governs the whole app connection of admin and root
  accounts, not only the web login. Off (the default) hides the profile entry "Stud.App
  Verbindung", refuses pairing, and cuts already connected devices of these accounts at the
  JSON:API (`403 app-connect-access-privileged`) and on the token refresh. The server
  does not revoke the tokens; the Stud.App, however, signs out and is connected anew after
  switching back on. Devices still connected can be removed. Until now the profile showed a
  QR code despite "off", and a connection was possible (#60).

<a id="v1.2.2-en"></a>

### [1.2.2] - 2026-12-15

#### Added

- Anonymous statistics of the app's requests under Admin → System → Stud.App: the app's
  requests at the JSON:API per day by method, route, status and platform, without a person
  or a single device, plus the connected devices per platform. Kept for
  `APP_CONNECT_STATISTICS_RETENTION_DAYS` (90 days by default; 0 switches counting off)
  (#53).
- The statistics can be exported as CSV: the stored rows of the chosen period, in the
  format of Stud.IP's other exports (#56).
- root can block people for the app and lift the block again, under Admin → System →
  Stud.App or in the sidebar of "Person verwalten". The block disconnects all devices at
  once, prevents connecting again and refuses the app's tokens at the JSON:API; Stud.IP in
  the browser remains usable. Operator manual, user guide and privacy paragraph are
  extended (#52).

#### Fixed

- The app connection can only be switched on while the core's OAuth2 keys exist and the
  web server can read them; otherwise the message points to troubleshooting in the
  operator manual, without naming paths or files. If the connection is on
  already, "Stud.App Verbindung" shows root a notice. So far signing in from the app only
  failed with "Das OAuth2-Setup dieser Stud.IP-Installation ist fehlerhaft". README and
  operator manual list the keys as a requirement, the setup steps start by checking them,
  and troubleshooting describes cause and fix (#50).
- The cron job "app-connect: Aufräumen" failed with database error 1267 ("Illegal mix of
  collations") where the core's OAuth2 tables have another collation than the plugin's,
  such as `utf8mb4_general_ci`. Stud.IP then switches the cron job off. A migration moves
  the plugin's token ids to `latin1_bin`; the comparison now works with any collation.
  After the update run `plugin:migrate` and switch the cron job back on under Admin →
  System → Cronjobs (#58).

<a id="v1.2.1-en"></a>

### [1.2.1] - 2026-11-20

Version 1.2.1 addresses the findings of a second external audit of version 1.2.0 (as
of 13 November).

#### Security

- The refused refresh at the core's token endpoint also recognises the app client in the
  `Authorization` header. Under PHP-FPM it could be bypassed when the client was named
  only there (GHSA-89w3-2cc5-878m).
- Wrong passwords at the web login with HTTP Basic are limited to 5 per person in 15
  minutes; whoever holds a session of the person can no longer guess the password (#23).
- The data export names its columns; the hashes of pairing codes and links are left out
  (#24).
- The overall limits are 1000 failed pairings and 1200 revocations per minute. So far a
  single client could block pairing for everyone or make every sign-out fail (#25).
- Fetching the logo through a proxy goes to the checked address; so far the proxy resolved
  the name again itself (#26).
- Every route requires the app connection to be on and the app client to exist. Who may
  call which route is in `contract/route-access.md` (#29).

#### Changes

- Parameters of an unexpected type (such as `client_id[]`) get the documented error
  instead of a warning with status 200 (#20).
- The controllers are ready for PHP 8.2 and later (`#[\AllowDynamicProperties]`) (#22).
- The settings are read once per request, the discovery stays in the core's cache for a
  minute; changes in the section "Stud.App" and to the logo apply at once (#27, #34).
- The mail "Gerät verbunden" goes out after the response; pairing no longer waits for the
  mail server (#28).
- The pages load their scripts from files instead of inline, for a strict Content Security
  Policy (#32).
- Redirects when fetching the logo are resolved like a browser does, the dates and cycles
  of the calendar are loaded together (#34).
- Internal restructuring without a change in behaviour: shared checks, one way to write
  answers, logic out of the views, a controller of its own for the logo, `TokenLineage`,
  `OperatorConfigListener`, settings of the routes through the constructor (#21, #30, #31,
  #33, #34).

#### Features

- Stud.IP below a path (such as `https://example.org/studip/`) can be connected. QR code
  and connect link carry the base path (`path` in the connect link, contract section 3);
  the apps identify an instance by host and path. Only a path that cannot go into the link
  is still refused. This needs app versions that know the base path; older ones ignore it
  and report "no Stud.App connection" (#6).

#### Development

- The unit tests run with PHP 8.4 in GitHub Actions as well, and deprecations in the
  plugin's own code fail them (#22). New end-to-end tests for the points above.
- End-to-end tests against a real Stud.IP in Docker (`make test-e2e STUDIP=6.0` to `6.3`),
  at the root and below `/studip`: discovery, landing page, pairing, refresh and
  revocation, the refused refresh at the core endpoint, a locked account, switching the
  app connection off, the web login from the app and the QR code on the profile page.
  GitHub Actions runs them for 6.0 and 6.3 (#12).

<a id="v1.2.0-en"></a>

### [1.2.0] - 2026-11-13

Version 1.2.0 addresses the findings of an external audit of version 1.1.1.

#### Security

- Pairing, token refresh and the web login check the account like the core's password
  login. An expired, locked or not yet activated account cannot connect a device, and a
  connected device loses access at its next refresh (GHSA-74w7-wfwq-mqj6).
- The core's token endpoint refuses to refresh tokens of the app client; the apps refresh
  through the plugin anyway. A chain refreshed there could escape "remove device". If a
  chain is broken all the same, removal ends every valid sign-in of the person without a
  device instead of looking for successors by time stamp (GHSA-96vf-38vj-xw35).
- Refresh, removal and revocation lock the device row and the refresh token in a fixed
  order. Two simultaneous refreshes or a refresh during removal could leave a valid token
  family without a device (GHSA-mpgv-rh37-3q3h).
- The limit counters (pairing, revocation, calendar key) live in the new table
  `app_connect_counters` and count atomically. In the cache, concurrent requests could
  overwrite each other, so the limits did not hold (GHSA-h233-jcr9-9x32).
- Accounts with the roles admin and root use the web login from the app only when the new
  switch `APP_CONNECT_WEB_LOGIN_PRIVILEGED` is on; it is off by default (#8).
- Switching `APP_CONNECT_ENABLED` off ends every connection for good: all devices count as
  removed and all tokens of the app are revoked. So far, old connections became valid again
  after switching on. Disabling the plugin still only pauses (#9).

#### Features

- The plugin serves the institution logo itself: `GET /jsonapi.php/v1/app-connect/logo`
  without sign-in, with `ETag`/`304` and cacheable for a day. The apps load the logo only
  from the instance's server; a logo on another server did not show so far (#1).
  - The plugin fetches the address in `APP_CONNECT_LOGO_URL` after it is saved and daily in
    the cronjob and keeps a checked copy in the new table `app_connect_logo`: https only, no
    internal networks, at most three redirects, PNG, JPEG or WebP up to 512 KB with 32 to
    2048 pixels per side; SVG is refused. If a later fetch fails, the last good copy stays.
  - Instead of an address, root can upload a picture on "Stud.App Verbindung" (same checks).
    It takes precedence over `APP_CONNECT_LOGO_URL` until it is removed.
  - `branding.logoUrl` in the discovery points to the route, with a version for caches, and
    is left out without a valid picture.
  - For root, "Stud.App Verbindung" shows the logo, when it was fetched or why it was
    refused, and "Logo neu laden" (fetch the logo again).

#### Changes

- "Gerät entfernen" (remove device) says what ends and what does not: the app on the
  device loses access; a calendar subscription and a session open in the browser stay.
  Confirmation, message, help text and user docs say so (#7).
- The column "Zuletzt verwendet" is now "Zuletzt aktiv" (last active) and shows the day of
  the last token refresh; the help text explains this (#11).
- If Stud.IP is installed below a path (such as `/studip`), the app connection cannot be
  switched on, and the plugin says why. The apps cannot reach such instances; admin docs
  and contract name the requirement (#6).

#### Documentation

- The admin docs say that the feature switches control what the app offers and are not
  permissions; only the plugin's own routes are blocked on the server (#10).

#### Development

- Integration tests against MariaDB (`make test-integration`), among them the one-time
  redemption of pairing code and web ticket under concurrent requests. GitHub Actions
  checks every change with PHP 8.1 to 8.3 (#12).

#### Upgrade notes

- Three migrations: `015` (logo), `016` (switch for admin and root), `017` (counters).
- After the update the limit counters start over; the values in the cache are no longer
  read.
- admin and root accounts open Stud.IP pages from the app without signing in again only
  once you switch `APP_CONNECT_WEB_LOGIN_PRIVILEGED` on.

<a id="v1.1.1-en"></a>

### [1.1.1] - 2026-11-08

#### Changes

- The manifest names Stud.IP 6.3 as the highest version. The plugin runs on Stud.IP 6.0
  to 6.3; the core compares only major and minor version, so every 6.3.x fits.
- Revocation allows 300 instead of 30 requests per address in 10 minutes. Behind a shared
  university network (NAT, proxy) many people share one address; the limit for the whole
  instance stays at 300 per minute.

<a id="v1.1.0-en"></a>

### [1.1.0] - 2026-11-08

#### Features

- Revocation under RFC 7009: `POST /jsonapi.php/v1/app-connect/revoke`, announced in the
  discovery as `oauth2.revocationEndpoint`. Signing out in the app ends the tokens and the
  device on the server as well.

#### Changes

- The rate limit counters store addresses only as an HMAC with a random secret of the
  installation.
- Without `APP_CONNECT_SUPPORT_EMAIL`, the configuration and "Stud.App Verbindung" point
  out that content reports go to support@studapp2.de.

#### Documentation

- The privacy paragraph names OpenMensa, links, the web login, the event log and the
  reporting path; the limit of `REMOTE_ADDR` behind proxies is described.

<a id="v1.0.0-en"></a>

### [1.0.0] - 2026-11-02

First published version.

#### Features

- **Discovery**: `GET /jsonapi.php/v1/app-connect/discovery` returns the public instance
  data from a fixed field allowlist, with `ETag`/`304` and `404 app-connect-disabled`
  while the app connection is off; it includes the site language (`instance.locale`) and
  the enabled features.
- **One OAuth2 client**: one public PKCE client "Stud.App" for all app installations,
  created or reused on switch-on and revoked on switch-off as well as when the plugin is
  disabled or uninstalled. "Entwickelt durch" on "Drittanwendungen" links to studapp2.de.
- **Token endpoint**: `POST /jsonapi.php/v1/app-connect/token` for the app client
  (`authorization_code`, `refresh_token`, `urn:studip:app-connect:pairing`); refreshing
  keeps the device binding.
- **Connect from the profile**: page Profile → Settings → "Stud.App Verbindung", right
  above "Drittanwendungen": a one-time pairing code (26 characters, five minutes, stored
  only as a hash) shown as QR code, live confirmation, a list of all devices with removal
  and ending sign-ins without a device. The first redemption of a code wins; failures are
  rate limited per address and globally (`429 slow_down`).
- **Registration after a browser sign-in**: `POST /jsonapi.php/v1/app-connect/devices`
  binds the calling token to a device (`201`, `409` when already bound).
- **Revocation**: removing a device revokes its whole token lineage, including tokens
  renewed at the core endpoint; revoking the app on "Drittanwendungen" ends the device as
  well.
- **Connection mail**: on every new connection (in the person's language), without
  code or IP address; the link uses the address recorded at switch-on.
- **Landing page**: `plugins.php/appconnect/get` with store links and "Open in the
  app"; the code stays in the URL fragment (`no-store`, `no-referrer`).
- **Calendar**: `GET /jsonapi.php/v1/app-connect/user-events` returns personal entries,
  dates of courses shown in the calendar and cancelled dates for two weeks, each course
  date with the person's colour group of the course (`color`), in the resource shapes of
  the core route `users/{id}/events`, every occurrence of a series as a resource of its
  own; feature `userEvents`, switch `APP_CONNECT_FEATURE_USER_EVENTS`.
- **Calendar key**: `GET`/`DELETE /jsonapi.php/v1/app-connect/me/ical-key` hands out the
  person's own iCal key and the `webcal://` address or resets it, only for the app's
  token; feature `icalKey`, switch `APP_CONNECT_FEATURE_ICAL_KEY`. New keys are made by
  the plugin (32 characters from `random_int`), at most five per person and hour (`429`);
  an existing key stays.
- **Places of course dates**: `GET /jsonapi.php/v1/app-connect/course-dates/places`
  returns the booked rooms of up to 50 dates with coordinates and a room finder link, or
  the free-text room; feature `eventPlaces`.
- **Language of the person**: `GET /jsonapi.php/v1/app-connect/user-language` returns the
  profile language or the site's default; feature `userLanguage`.
- **Web login from the app**: `POST /jsonapi.php/v1/app-connect/web-login` returns a
  one-time link (60 seconds, stored only as a hash); the browser asks "Als <name>
  anmelden?" before signing in. Feature `webLogin`, switch `APP_CONNECT_FEATURE_WEB_LOGIN`.
- **Courseware**: the discovery reports `courseware` while the core module Courseware is
  active; `APP_CONNECT_FEATURE_COURSEWARE` switches it off.
- **Operator settings**: configuration entries of the section "Stud.App" under Admin →
  System → Konfiguration: app connection, pairing, profile entry, name and short name,
  privacy policy, store links, support address, logo, accent colour, links, mensa source,
  room finder and feature switches. Addresses must be https.
- **Retention**: daily cronjob: pairing codes a day after they expired, web login links a
  day after they were issued, device rows a month after their refresh token expired;
  deleting an account removes its rows at once. Event log entries about the web login and
  the calendar key expire after 90 days.
- **Languages**: pages, connection mail and cronjob in German and English (own text
  domain `app-connect`); the pages address people formally, like the rest of Stud.IP.
- **Data export**: devices, pairing codes and web login links appear in the Stud.IP
  personal data view and export (`PrivacyPlugin`).
- **Page protection**: the plugin's pages may not be framed (`X-Frame-Options`,
  `frame-ancestors`).
- **License**: GPL-3.0-or-later with additional terms under section 7
  (`SUPPLEMENTAL-TERMS.txt`): attribution and license notice stay in the legal notices,
  modified versions must be marked. The help bar of "Stud.App connection" and "Get the app"
  explains the page and shows these notices at the end.
- **Contract**: JSON schema of the discovery, rules for connect links, landing page and
  routes, and shared test vectors for plugin and apps.
- **Documentation**: guides for users, operators and developers; `make dist` builds the
  plugin ZIP, the same commit always yields the same file.
