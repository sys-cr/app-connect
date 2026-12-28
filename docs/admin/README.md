# Betreiberhandbuch

**Deutsch** · [English](#english)

Mit app-connect verbinden sich die Stud.App-Apps (iOS, Android) mit eurer Stud.IP-Instanz.
Die Apps enthalten keine Daten einer Instanz; sie lesen alles aus diesem Plugin. Das Plugin
verändert den Stud.IP-Kern nicht: Alles, was die Apps über die JSON:API des Kerns hinaus
brauchen, kommt aus den eigenen Routen des Plugins.

## Voraussetzungen

- Stud.IP 6.0 bis 6.3, PHP 8.1 oder neuer. Das Plugin-ZIP braucht zur
  Laufzeit keine Composer-Pakete.
- Die PHP-Erweiterung OpenSSL. Der App-Nachweis prüft damit Zertifikate und Signaturen.
  Stud.IP braucht sie für OAuth2 ohnehin, sie ist also auf jeder Instanz mit OAuth2 da.
- HTTPS für die ganze Instanz.
- Die OAuth2-Schlüssel des Kerns in `config/oauth2/` (`private.key`, `public.key`,
  `encryption_key.php`), lesbar für den Webserver. Stud.IP legt sie nicht von selbst an,
  und über die Weboberfläche lassen sie sich nicht anlegen: Wer den Server betreut, erzeugt
  sie einmalig vor der Installation des Plugins. Ohne sie lässt sich die App-Verbindung
  nicht einschalten. Prüfen und Schritte: [Fehlerbehebung](#fehlerbehebung).
- Stud.IP im Wurzelpfad seines Servers (`https://studip.example.org/`) oder unter einem
  Unterpfad (`https://example.org/studip/`). Den Unterpfad tragen QR-Code und
  Verbindungslink mit; ihn verstehen nur App-Versionen, die den Basispfad kennen, ältere
  melden „keine Stud.App-Verbindung“. Der Pfad darf bis zu acht Abschnitte aus Buchstaben,
  Ziffern und `-`, `.`, `_`, `~` haben, sonst lässt sich die App-Verbindung nicht
  einschalten. Der Server braucht einen Namen und den üblichen HTTPS-Port: Eine Adresse mit
  eigenem Port wie `https://studip.example.org:8443/` nehmen die Apps nicht an. Einzelheiten:
  [`contract/connect-link.md`](../../contract/connect-link.md).
- `$ABSOLUTE_URI_STUDIP` in `config/config_local.inc.php` gesetzt. Ohne diesen Wert leitet
  Stud.IP seine eigene Adresse aus dem `Host`-Header jeder Anfrage ab, und ein gefälschter
  Header kann eine fremde Adresse in erzeugte Links bringen. Das Plugin speichert die
  Adresse beim Einschalten der App-Verbindung und verwendet sie für den Link in der
  Verbindungsmail; Kern und Discovery verwenden die Adresse der Anfrage.
- Hinter einem Reverse-Proxy oder Load-Balancer muss `REMOTE_ADDR` die echte
  Client-Adresse sein (Apache `mod_remoteip`, nginx `real_ip`, jeweils nur für die Adressen
  eurer Proxys). Das Plugin liest `REMOTE_ADDR` wie der Kern; Stud.IP wertet
  `X-Forwarded-For` nicht aus, und das Plugin tut es auch nicht, weil ein Client diesen
  Header selbst setzen kann. Die Kopplung zählt Fehlversuche je Adresse, der
  Widerrufs-Endpunkt und der App-Nachweis Anfragen je Adresse. Kommen alle Anfragen von der Adresse des Proxys,
  teilen sich alle Personen einen Zähler: Wenige falsche Codes sperren dann die Kopplung für
  alle, und nach 300 Abmeldungen in 10 Minuten widerruft der Server keine weiteren Tokens
  (die Apps melden sich trotzdem ab, das Token bleibt dann bis zu seinem Ablauf gültig).
- Der Cron-Worker von Stud.IP muss laufen: Der Aufräum-Job des Plugins löscht abgelaufene
  Daten.

## App-Verbindung einschalten

**Vorher:** Als `root` unter Admin → System → OAuth2 prüfen, dass alle drei Schlüssel grüne
Haken haben (Datei existiert, lesbar, Zugriffsrechte). Sonst zuerst den Serverbetrieb die
Schlüssel anlegen lassen, siehe [Fehlerbehebung](#fehlerbehebung).

1. Das Plugin-ZIP `app-connect-<Version>.zip` aus den
   [Releases](https://github.com/sys-cr/app-connect/releases/latest) herunterladen, als `root` unter Admin → System →
   Plugins hochladen und aktivieren. Wer aus dem Quellcode baut, erhält mit `make dist`
   dasselbe ZIP unter `dist/`. Die Migrationen des Plugins laufen bei der Installation und
   bei jedem Update (`cli/studip plugin:migrate app-connect`).
2. Als `root` Admin → System → Konfiguration öffnen, Sektion **Stud.App**, und
   `APP_CONNECT_ENABLED` einschalten.
   - Das Plugin legt einen OAuth2-Client für alle App-Installationen an oder verwendet den
     bisherigen wieder. Sein Secret ist zufällig und niemandem bekannt: Der Token-Endpunkt des
     Kerns bleibt ihm so verschlossen, Tokens gibt es nur am Endpunkt des Plugins (mit PKCE).
   - Diesen Client bitte nicht in der OAuth2-Verwaltung des Kerns bearbeiten; das Plugin
     verwaltet ihn.
   - Das Plugin gibt sich außerdem für die Rolle „Nobody“ frei, weil Discovery, Token- und
     Widerrufs-Endpunkt und das Logo ohne Sitzung aufgerufen werden.
3. Optional, in derselben Sektion:

   | Eintrag | Bedeutung |
   |---|---|
   | `APP_CONNECT_PAIRING_ENABLED` | Verbinden per QR-Code aus dem Profil (ab Werk aus: einschalten, sobald die Instanz eingerichtet ist) |
   | `APP_CONNECT_PROFILE_ENTRY` | der Eintrag „Stud.App Verbindung“ unter Profil → Einstellungen (ab Werk an) |
   | `APP_CONNECT_INSTANCE_NAME`, `APP_CONNECT_INSTANCE_SHORT_NAME` | Name und Kurzname in der App |
   | `APP_CONNECT_PRIVACY_POLICY_URL` | Adresse eurer Datenschutzerklärung |
   | `APP_CONNECT_STORE_APP_STORE`, `APP_CONNECT_STORE_GOOGLE_PLAY` | Store-Links auf der Seite „App holen“ |
   | `APP_CONNECT_FEATURE_COURSE_CATALOGUE`, `APP_CONNECT_FEATURE_BLUBBER`, `APP_CONNECT_FEATURE_MENSA` | Veranstaltungssuche und Vorlesungsverzeichnis, Blubber-Chat und Mensa in der App (alle ab Werk aus) |
   | `APP_CONNECT_FEATURE_FORUM` | Foren der Veranstaltungen in der App (ab Werk aus), siehe [Forum](#forum) |
   | `APP_CONNECT_ROOM_FINDER_PROPERTY` | Name der Raumeigenschaft mit dem Link zu eurem Raumfinder (z. B. `Lageplan`); die Apps zeigen ihn neben dem Raum eines Termins (nur https) |
   | `APP_CONNECT_SUPPORT_EMAIL` | Support-Adresse eurer Einrichtung; die Apps bieten sie für Hilfe und zum Melden von Inhalten an (Barrieren in der App gehen an den Stud.App-Support). **Bitte eintragen:** Ohne Adresse gehen Meldungen von Inhalten an support@studapp2.de, den Support des Projekts Stud.App, und nicht an eure Hochschule. Solange die Adresse fehlt, zeigen die Konfiguration nach dem Speichern und Admin → System → Stud.App einen Hinweis |
   | `APP_CONNECT_DISCLAIMER`, `APP_CONNECT_DISCLAIMER_EN` | euer Hinweistext auf Deutsch und Englisch, etwa dass die Stud.App kein Angebot der Hochschule ist, siehe [Hinweistext](#hinweistext) |
   | `APP_CONNECT_LOGO_URL` | Adresse des Logos (https); das Plugin ruft das Bild ab und liefert es den Apps von diesem Server aus; hochladen geht auch, siehe [Logo](#logo) |
   | `APP_CONNECT_ACCENT_COLOR` | Akzentfarbe (`#RRGGBB`); die Apps leiten daraus ein kontrastsicheres Farbschema ab |
   | `APP_CONNECT_LINK_HOMEPAGE`, `APP_CONNECT_LINK_CAMPUS_MANAGEMENT`, `APP_CONNECT_LINK_LIBRARY`, `APP_CONNECT_LINK_IT_HELP` | Links in der App (https) |
   | `APP_CONNECT_MENSA_OPENMENSA_IDS`, `APP_CONNECT_MENSA_URL` | Quelle der Mensa: OpenMensa-IDs (durch Komma getrennt, die erste ist die Vorgabe) oder ein Link zum Speiseplan; nötig für `APP_CONNECT_FEATURE_MENSA` |
   | `APP_CONNECT_FEATURE_MESSAGES`, `APP_CONNECT_FEATURE_EVENT_PLACES` | Nachrichten und Orte von Terminen in der App (ab Werk an) |
   | `APP_CONNECT_FEATURE_COURSEWARE` | Courseware in der App lesen (ab Werk an; nur solange das Kernmodul Courseware aktiv ist) |
   | `APP_CONNECT_FEATURE_WEB_LOGIN` | Stud.IP-Seiten aus der App ohne erneute Anmeldung öffnen (ab Werk an, siehe [Anmeldung im Web aus der App](#anmeldung-im-web-aus-der-app)) |
   | `APP_CONNECT_WEB_LOGIN_PRIVILEGED` | Konten mit den Rollen admin und root dürfen die App verbinden und nutzen (ab Werk aus), siehe [Admin- und Root-Konten](#admin--und-root-konten) |
   | `APP_CONNECT_FEATURE_ICAL_KEY` | Kalender aus der App abonnieren (ab Werk an, siehe [Kalender-Schlüssel](#kalender-schlüssel)) |
   | `APP_CONNECT_FEATURE_USER_EVENTS` | Kalender der Person in einem Abruf mit den Farben der Veranstaltungen (ab Werk an); aus setzt die App ihn aus den Routen des Kerns zusammen |
   | `APP_CONNECT_STATISTICS_RETENTION_DAYS` | Tage, die Statistik und Fehler-Log der App-Aufrufe aufbewahrt werden (ab Werk 90, höchstens 3650); 0 schaltet beides aus, siehe [Statistik und Sperren](#statistik-und-sperren). Ein negativer Wert gilt als 90 |
   | `APP_CONNECT_MAX_CONNECTION_DAYS` | Höchstdauer einer App-Verbindung in Tagen ab dem Verbinden (ab Werk 0: keine, höchstens 3650); danach muss die App neu verbunden werden. Ein negativer Wert gilt als 0 |
   | `APP_CONNECT_APP_ATTESTATION` | Nachweis der echten Stud.App: `off` (ab Werk), `observe` oder `enforce`, siehe [App-Nachweis](#app-nachweis) |
   | `APP_CONNECT_APP_ATTESTATION_ANDROID_RKP_ONLY` | unter Android nur Schlüssel aus der Fernbereitstellung von Google (ab Werk aus), siehe [App-Nachweis](#app-nachweis) |

   Adressen müssen mit `https://` beginnen, die Support-Adresse muss eine E-Mail-Adresse
   sein, die Farbe `#RRGGBB` und die OpenMensa-IDs Zahlen. Der Editor des Kerns nimmt alles
   an; das Plugin zeigt deshalb nach dem Speichern einen Hinweis und verwendet andere Werte
   nicht. Die Adresse eures Stud.IP braucht keinen Eintrag: Das Plugin nimmt sie von der
   Instanz.

   Die Schalter `APP_CONNECT_FEATURE_*` steuern, was die App anbietet, und sind keine
   Berechtigungen. Die App erhält den OAuth2-Scope `api` und erreicht damit die JSON:API so
   weit, wie der Kern sie der Person freigibt, auch bei ausgeschaltetem Schalter. Serverseitig
   gesperrt werden nur die Routen des Plugins: Web-Anmeldung, Kalender-Schlüssel, Kalender der
   Person und Orte von Terminen. Soll ein Zugriff wirklich verboten sein, etwa auf
   Nachrichten oder Blubber, regelt ihr das über die Rechte, Module und Einstellungen des
   Kerns.

Ausschalten von `APP_CONNECT_ENABLED` beendet alle Verbindungen endgültig: Der Client wird
widerrufen, alle Geräte gelten als entfernt, alle Tokens der App werden widerrufen. Erneutes
Einschalten verwendet denselben Client wieder, aber jede Person muss die App neu verbinden.

Deaktiviert ihr das Plugin in der Plugin-Verwaltung, pausiert die Verbindung nur: Der
Client wird widerrufen, und die Apps verlieren sofort den Zugang. Aktiviert ihr das Plugin
wieder, während `APP_CONNECT_ENABLED` an ist, gilt der Client wieder, und noch gültige
Verbindungen funktionieren weiter. Wollt ihr alle Verbindungen beenden, schaltet ihr
`APP_CONNECT_ENABLED` aus.

## Logo

Die Apps laden das Logo nur vom Server eurer Stud.IP-Instanz: Ein Bild von einem anderen
Server verriete diesem, wann jemand die App öffnet. Das Plugin ruft deshalb die Adresse aus
`APP_CONNECT_LOGO_URL` selbst ab, prüft das Bild, speichert eine Kopie und liefert sie unter
`jsonapi.php/v1/app-connect/logo` aus. Die Discovery nennt diese Adresse als
`branding.logoUrl`, mit einer Version (`?v=…`), die sich mit jedem neuen Bild ändert. Das
gilt auch, wenn das Logo schon auf dem Stud.IP-Server liegt.

- Abgerufen wird gleich nach dem Speichern der Adresse und danach täglich durch den
  Cronjob „app-connect: Aufräumen“. Unter Admin → System → Konfiguration öffnet „Logo für
  die App verwalten“ in der Seitenleiste das gespeicherte Logo mit dem Zeitpunkt des Abrufs
  oder dem Grund der Ablehnung und der Schaltfläche „Logo neu laden“. Denselben Dialog gibt es
  unter Admin → System → Stud.App.
- Angenommen werden PNG, JPEG und WebP bis 512 KB mit 32 bis 2048 Pixeln je Seite. Die Art
  erkennt das Plugin an den Bytes, nicht am `Content-Type`. SVG wird abgelehnt: Die Apps
  zeigen nur Rastergrafiken, und ein SVG kann Skripte enthalten.
- Nur `https://` ohne Zugangsdaten, 5 Sekunden je Anfrage, höchstens drei Weiterleitungen,
  jede wieder auf `https://`. Adressen, deren Server in ein internes Netz zeigt (Loopback,
  private Netze, Link-Local, reservierte Bereiche), ruft das Plugin nicht ab; ausgenommen
  ist der Server eurer Instanz selbst. Ist `HTTP_PROXY` gesetzt, geht der Abruf wie die
  Anfragen des Kerns über den Proxy (außer für Server in `HTTP_PROXY_IGNORE`). Der Tunnel
  geht dann zur geprüften Adresse, nicht zu dem Namen, den der Proxy selbst auflösen würde.
- Scheitert ein späterer Abruf derselben Adresse, liefert das Plugin weiter das zuletzt
  geladene Bild aus und zeigt den Fehler. Eine neue Adresse ersetzt das alte Bild; gelingt
  ihr Abruf nicht, bekommen die Apps kein Logo, bis er gelingt.
- Ohne gültiges Bild fehlt `branding.logoUrl` in der Discovery, und die Apps zeigen ein
  allgemeines Symbol. Leert ihr `APP_CONNECT_LOGO_URL`, löscht das Plugin die Kopie.
- Statt einer Adresse kann root im selben Dialog eine Bilddatei hochladen. Sie
  durchläuft dieselben Prüfungen (PNG, JPEG oder WebP, kein SVG) und hat Vorrang: Solange
  sie da ist, ruft das Plugin die Adresse nicht ab und liefert sie nicht aus. „Hochgeladenes
  Logo entfernen“ schaltet zurück auf die Adresse und ruft sie gleich ab.

## Hinweistext

Mit `APP_CONNECT_DISCLAIMER` hinterlegt ihr einen eigenen Hinweis, etwa dass die Stud.App
eine Drittanwendung und kein Angebot der Hochschule ist. Jede Person
bestätigt ihn je Gerät einmal: beim Verbinden per QR-Code auf „Stud.App Verbindung“, wo er
direkt am Knopf steht, oder nach der Anmeldung im Browser in der App. Ändert ihr den Text,
fragt die App erneut. Wer den Hinweis bestätigt hat, merkt sich nur die App; das Plugin hält
die bestätigte Fassung beim Kopplungscode fest, bis dieser gelöscht wird. `APP_CONNECT_DISCLAIMER_EN` ist die englische Fassung für Personen
mit englischer Oberfläche; ohne sie erscheint der deutsche Text. Der englische Text allein
wird nicht verwendet. Jeder Text darf höchstens 2000 Zeichen lang sein. Das Plugin meldet
nach dem Speichern, wenn es einen Text nicht verwenden kann.

## Forum

`APP_CONNECT_FEATURE_FORUM` schaltet die Foren der Veranstaltungen in der App ein. Ab Werk ist
der Schalter aus, und die App zeigt dann nichts vom Forum an: weder die Kacheln in der
Veranstaltungsliste und in der Veranstaltung noch das Widget auf der Startseite. Eine Änderung
erreicht verbundene Apps, sobald sie die Angaben der Instanz das nächste Mal abrufen.

Die App liest die Foren ab Stud.IP 6.1 über die JSON:API des Kerns. Der Kern gibt dort derzeit nur
Foren frei, die ohne Anmeldung lesbar sind; für die übrigen antwortet er mit `403`. In diesen
Veranstaltungen und vor Stud.IP 6.1 führt die App zum Forum im Browser.

## Geräte verbinden

Personen ab Status `autor` finden **Stud.App Verbindung** unter Profil → Einstellungen,
direkt über „Drittanwendungen“. Dort können sie

- einen QR-Code mit einmaligem Kopplungscode erzeugen (fünf Minuten gültig, der erste Scan
  gewinnt; die Datenbank speichert nur den Hash),
- jedes verbundene Gerät sehen, ob per QR-Code oder per Browser-Anmeldung, und entfernen;
  Entfernen beendet den Zugang des Geräts sofort, auch für Tokens, die das Gerät später
  erneuert hat, und das Gerät lässt sich danach wieder verbinden,
- Anmeldungen der App beenden, die keinem Gerät zugeordnet sind.

Verbundene Apps stehen außerdem unter „Drittanwendungen“ (durch den Kern). Verwaltet und
entfernt werden Geräte auf „Stud.App Verbindung“; ein Widerruf unter „Drittanwendungen“
beendet das Gerät ebenfalls. Meldet sich jemand in der App ab, widerruft die App ihre Tokens
am Widerrufs-Endpunkt des Plugins; das Gerät gilt dann als entfernt.

Jede neue Verbindung schickt eine Mail an das Konto mit Gerätename, Plattform, Zeitpunkt und
einem Link zu „Stud.App Verbindung“. Eine Browser-Anmeldung, die kein Gerät registriert,
endet nach spätestens einer Stunde und löst die Mail „Anmeldung der App beendet“ aus. In der Sektion „Stud.App“ lassen sich der Eintrag
„Stud.App Verbindung“ oder nur der QR-Code ausschalten (die Apps verbinden sich dann über
die Browser-Anmeldung) und die Links für App Store und Google Play setzen, die die
öffentliche Seite `plugins.php/appconnect/get` zeigt. Diese Seite öffnet der QR-Code, wenn
die App nicht installiert ist.

Fehlgeschlagene Kopplungsversuche sind auf 100 je Adresse in 10 Minuten und 1000 je Minute
insgesamt begrenzt. Ein Code hat 130 Bit, Raten ist aussichtslos; beide Grenzen begrenzen nur
die Last. Die Grenze je Adresse ist bewusst hoch, weil sich oft ein ganzes Campus-Netz hinter
NAT eine Adresse teilt. Für alle Grenzen je Adresse zählt eine IPv6-Adresse mit ihrem
/64-Präfix, weil ein einzelner Anschluss meist ein ganzes /64 hat.

Kopplung, Erneuerung der Tokens und Anmeldung im Web prüfen das Konto wie die
Passwortanmeldung des Kerns: nicht gesperrt, nicht abgelaufen, E-Mail-Adresse bestätigt,
Status ab `autor`. Ein gesperrtes oder abgelaufenes Konto kann kein Gerät verbinden; ein
schon verbundenes Gerät verliert den Zugang mit der nächsten Anfrage (`401
app-connect-account-unavailable`), die folgende Erneuerung scheitert, und das Gerät gilt
dann als entfernt.

Außerdem enden App-Verbindungen,

- wenn die Person in Stud.IP ein neues Passwort setzt oder ein Admin es ändert: alle ihre
  Geräte, Anmeldungen ohne Gerät und ein offener QR-Code. Wird das Passwort außerhalb von
  Stud.IP verwaltet (LDAP, Shibboleth), erfährt Stud.IP davon nichts; dort hilft nur das
  Entfernen der Geräte auf „Stud.App Verbindung“ oder die Sperre für die App;
- wenn ein schon verbrauchtes Refresh-Token erneut vorgelegt wird. Das deutet auf eine Kopie
  hin (RFC 9700). Das Gerät gilt als entfernt, und die Person bekommt die Mail „Verbindung
  der App beendet“. Ging die Antwort auf die Erneuerung verloren, etwa im Funkloch, hat noch
  niemand die neuen Tokens benutzt. Dann erneuert die App mit dem alten Token noch einmal, und
  die Verbindung bleibt. Innerhalb einer Minute nach der Erneuerung beendet eine Wiederholung
  in keinem Fall die Verbindung;
- nach der Höchstdauer `APP_CONNECT_MAX_CONNECTION_DAYS`, gerechnet ab dem Verbinden. Ab Werk
  gibt es keine.

## Anmeldung im Web aus der App

Öffnet eine App eine Seite der Weboberfläche (Eintragen in eine Veranstaltung, Courseware,
die die App nicht darstellen kann, „In Stud.IP öffnen“), fragt sie das Plugin nach einem
einmaligen Link (60 Sekunden gültig, nur als Hash gespeichert, höchstens 10 je Person in
5 Minuten). Der Browser fragt „Als <Name> anmelden?“ und meldet erst nach Bestätigung an;
ist in diesem Browser jemand anderes angemeldet, sagt die Seite das vorher. Ist dieselbe
Person schon angemeldet, öffnet sich die Seite direkt. Die Bestätigung verhindert, dass ein
Link aus einem fremden Konto einen Browser unbemerkt in dieses Konto anmeldet.

Ein zweiter Faktor eures Identity Providers (Shibboleth, OIDC) wird dabei nicht abgefragt,
die Zwei-Faktor-Authentisierung von Stud.IP schon. Schaltet `APP_CONNECT_FEATURE_WEB_LOGIN`
aus, wenn jede Web-Sitzung über euren Identity Provider laufen muss. Konten mit den Rollen
admin und root nutzen die Anmeldung im Web aus der App nur, wenn ihr
`APP_CONNECT_WEB_LOGIN_PRIVILEGED` einschaltet; ab Werk melden sie sich im Browser wie
gewohnt an. Prüft die Anmeldung im Web aus der App gegen die Anmelderichtlinie eurer
Hochschule. Einzelheiten: [`contract/web-login.md`](../../contract/web-login.md).

## Admin- und Root-Konten

`APP_CONNECT_WEB_LOGIN_PRIVILEGED` gilt für die ganze App-Verbindung dieser Konten, nicht nur
für die Anmeldung im Web. Ab Werk ist der Schalter aus:

- Der Eintrag „Stud.App Verbindung“ fehlt im Profil, und weder QR-Code noch Anmeldung im
  Browser geben der App Tokens.
- Schon verbundene Geräte werden an der JSON:API mit `403 app-connect-access-privileged` und
  beim Erneuern der Tokens abgelehnt. Die App meldet die Person dann ab und nennt den Grund.
- Solange noch Geräte verbunden sind, bleibt „Stud.App Verbindung“ erreichbar, damit die
  Person sie entfernen kann.

Der Server widerruft die Tokens dabei nicht. Die Stud.App löscht sie beim Abmelden aber
selbst: Schaltet ihr den Schalter wieder ein, verbindet die Person die App neu. Logo,
Statistik und Sperren verwaltet root unabhängig von diesem Schalter.

## Kalender-Schlüssel

Stud.IP liefert den persönlichen Kalender einer Person unter
`dispatch.php/ical/index/<Schlüssel>` ohne Sitzung aus; der Schlüssel ist die ganze
Berechtigung. Die App holt diesen Schlüssel über das Plugin, damit die Person den Kalender
mit einem Schritt im Gerätekalender abonnieren kann, und kann ihn zurücksetzen. Das geht
nur mit dem Token der App, nie mit dem Token einer anderen Anwendung oder mit Passwort.
Der Schlüssel liegt dort, wo der Kern ihn ablegt, und der Export des Kerns liefert den
Kalender wie gewohnt aus. Neue Schlüssel erzeugt das Plugin aber selbst: 32 Kleinbuchstaben
und Ziffern aus einem kryptografischen Zufallsgenerator statt der acht Zeichen aus `rand()`,
die der Kern auf der Kalender-Seite vergibt. Eine Person bekommt höchstens fünf neue
Schlüssel pro Stunde (`429`). Ein vorhandener Schlüssel bleibt, bis die Person ihn
zurücksetzt, damit bestehende Abos weiterlaufen. Das Ende einer Verbindung ändert daran
nichts: Endet sie, weil ein verbrauchter Zugangsschlüssel erneut auftaucht, nennt die Mail
an die Person die Kalender-Seite zum Zurücksetzen. Sperrt root die Person für die App,
setzt das Plugin den Schlüssel selbst zurück. Ausgeschaltet
(`APP_CONNECT_FEATURE_ICAL_KEY`) bleibt der Weg über die Kalender-Seite im Browser.
Einzelheiten: [`contract/ical-key.md`](../../contract/ical-key.md).

## App-Nachweis

Die Client-ID der App ist öffentlich, und die Stud.App ist freie Software. Eine nachgebaute
App kann sich deshalb mit derselben Client-ID als Stud.App ausgeben: Gibt ihr eine Person
den QR-Code oder stimmt im Browser zu, bekäme sie Tokens. Der App-Nachweis schließt das:
Die App weist bei der Kopplung, bei der Anmeldung im Browser und bei jeder Erneuerung nach,
dass sie die von Apple und Google signierte Stud.App auf einem echten Gerät ist.

- **iOS:** App Attest. Die App erzeugt einen Schlüssel in der Secure Enclave und lässt ihn
  einmal von Apple bestätigen.
- **Android:** Key Attestation. Das Gerät bestätigt den Schlüssel selbst, mit einer
  Zertifikatskette bis zu Google.

Das Plugin prüft beides selbst, gegen die mitgelieferten Wurzelzertifikate von Apple und
Google. Es ruft weder Apple noch Google an und braucht kein Konto, keinen Schlüssel und
keinen zentralen Dienst. Einziger Abruf: Der Cronjob „app-connect: Aufräumen“ lädt die
öffentliche Sperrliste von Google für Android-Schlüssel
(`https://android.googleapis.com/attestation/status`), ohne Daten zu Personen oder Geräten,
über den Proxy aus `HTTP_PROXY`. Der geprüfte öffentliche Schlüssel wird am Gerät
gespeichert; jede Erneuerung ist damit unterschrieben, ein kopierter Refresh-Token allein
reicht dann nicht mehr. Einzelheiten:
[`contract/attestation.md`](../../contract/attestation.md).

**Betriebsarten** (`APP_CONNECT_APP_ATTESTATION`):

| Wert | Wirkung |
|---|---|
| `off` (ab Werk) | wie bisher: kein Nachweis, nichts gezählt, die Discovery kündigt nichts an |
| `observe` | Nachweise werden geprüft und unter Admin → System → Stud.App → Statistik gezählt, abgelehnt wird nichts. Gültige Schlüssel werden an die Geräte gebunden; schon verbundene Geräte reichen ihren Schlüssel bei der nächsten Erneuerung nach |
| `enforce` | Kopplung, Anmeldung im Browser und Erneuerung nur mit gültigem Nachweis |

**Empfehlung:** erst mindestens vier Wochen `observe` und die Tabelle „App-Nachweis“ der
Statistik ansehen. Bei `enforce` werden abgelehnt:

- App-Versionen ohne Nachweis: Kopplung und Anmeldung mit `app_connect_attestation_required`
  („Bitte aktualisieren Sie die Stud.App.“), schon verbundene Geräte bei der nächsten
  Erneuerung, wenn sie unter `observe` keinen Schlüssel nachgereicht haben. Sie müssen sich
  neu verbinden;
- eigene Builds und Builds aus anderen Quellen, etwa F-Droid, weil sie anders signiert sind,
  sowie Entwicklungs-Builds: `app_connect_attestation_invalid` („Diese App oder dieses Gerät
  kann sich nicht als Stud.App ausweisen.“);
- Geräte ohne passende Sicherheits-Hardware und Android-Schlüssel, die Google gesperrt hat.

Geräte mit entsperrtem Bootloader werden zugelassen und nur gezählt
(`/app-connect/attestation/boot/…`). Custom-ROMs und gerootete Geräte deckt der Nachweis
nicht eigens ab; wer das eigene Gerät manipuliert, kann sich selbst täuschen.

**Android-Strenge:** Ältere Android-Geräte haben einen Schlüssel aus dem Werk; neuere
bekommen ihn aus der Fernbereitstellung von Google (RKP), mit Zertifikaten, die höchstens
zwei Monate gelten. Werksschlüssel sind von einzelnen Modellen öffentlich geworden. Das
Plugin nimmt beide an, Werksschlüssel aber nur mit einer Sperrliste, die höchstens sieben
Tage alt ist; sonst zählt der Nachweis als `outdated` und wird bei `enforce` abgelehnt. Die
Statistikseite warnt dann. `APP_CONNECT_APP_ATTESTATION_ANDROID_RKP_ONLY` lässt nur
RKP-Schlüssel zu. Das lehnt auch viele echte, ältere Geräte ab; erst einschalten, wenn die
Statistik kaum noch Werksketten (`factory`) zeigt.

**Statistik:** Die Tabelle „App-Nachweis“ zählt je Prüfstelle (`pairing`, `code`,
`refresh`), Ergebnis (`valid`, `missing`, `invalid`, `revoked`, `outdated`), Art der Kette
(`apple`, `rkp`, `factory`, `none`) und Plattform, anonym.

## Statistik und Sperren

Unter Admin → System → **Stud.App** findet root drei Seiten. Fehlen die OAuth2-Schlüssel
oder die Support-Adresse, steht dort ein Hinweis.

**Statistik:** Das Plugin zählt die Aufrufe der App an der JSON:API. Als Aufruf der App
gilt eine Anfrage mit einem gültigen Zugangstoken der App, an den Kern oder an das Plugin,
und jede Anfrage an die eigenen Routen des Plugins (`app-connect/…`), die nur die App
aufruft. Anfragen anderer Anwendungen und des Browsers zählt das Plugin nicht. Gezählt wird
nach der Antwort, je Tag und anonym: nach Methode, Route, wie die JSON:API sie kennt (etwa
`/v1/courses/{id}/memberships`, nie die Adresse mit Kennungen), Status der Antwort und
Plattform (iOS, Android oder ohne Gerät) und Grund. Der Grund ist der Fehlercode des
Plugins, etwa `app-connect-feature-off`; Kernrouten haben keinen. Daraus ergibt sich die
Einordnung als ok, korrekt abgelehnt, Fehler oder unklar. Person, Gerät und Token werden nicht gespeichert;
vom Gerät bleibt nur die Plattform.

Die Seite zeigt die Summen nach Art, nach Status und je Tag für 7, 30, 90 oder 365 Tage,
soweit die Aufbewahrungsfrist reicht, oder für die ganze Frist, und wie viele Geräte je Plattform zurzeit verbunden
und im Zeitraum neu gekoppelt sind. Bei langen Zeiträumen können entfernte und lange nicht
genutzte Geräte in dieser zweiten Zahl fehlen, weil ihre Zeilen schon gelöscht sind. „Als CSV exportieren“ in der Seitenleiste liefert die gespeicherten Zeilen des
Zeitraums für eigene Auswertungen: je Tag, Methode, Route, Status, Grund und Plattform die Anzahl
der Aufrufe, als UTF-8 mit Semikolon wie die übrigen Exporte von Stud.IP. Wie lange die Statistik bleibt, legt
`APP_CONNECT_STATISTICS_RETENTION_DAYS` fest (ab Werk 90 Tage, höchstens 3650); 0 schaltet
die Zählung aus, und der nächste Aufräumlauf löscht, was gezählt wurde. Jede gezählte
Anfrage kostet einen kurzen Lesezugriff auf die Datenbank und, nachdem die Antwort gesendet
ist, einen kurzen Schreibzugriff.

**Fehler-Log:** Aufrufe, die wahrscheinlich ein Problem sind, stehen zusätzlich einzeln im
Fehler-Log: Serverfehler (5xx) des Kerns oder des Plugins und Aufrufe, die das Plugin wegen
falscher Angaben der App abgelehnt hat. Ein Eintrag nennt Zeitpunkt, Methode, Route, Status,
Grund, kurze Ursache, Plattform, die Versionen von App, Stud.IP und Plugin und eine zufällige
Referenz. Die App-Version sendet die App im Kopf `X-App-Version` mit.

- Bei Fehlern des Plugins zeigt die App die Referenz an. Meldet eine Person sie, findet ihr
  den Eintrag über das Suchfeld in der Seitenleiste.
- Zu jedem Eintrag schreibt das Plugin eine Zeile in das Fehlerprotokoll von PHP:
  `app-connect error [Referenz] Status Methode Route`. Bei einem Fehler des Kerns steht sie
  neben dessen Stacktrace.
- Gleichartige Fehler (gleicher Status und Grund) nimmt der Log höchstens 50 Mal je Stunde
  auf; die Statistik zählt alle.
- Der Log bleibt so lange wie die Statistik. Bei `APP_CONNECT_STATISTICS_RETENTION_DAYS` = 0
  wird nichts protokolliert.

Ein Eintrag enthält weder Person noch Gerät noch Token noch IP-Adresse. Über Zeitpunkt oder
Referenz lässt er sich aber den Protokollen eures Webservers zuordnen, die eine IP-Adresse
enthalten können, und über eine gemeldete Referenz der Person, die sie meldet. Die Zeile im
PHP-Protokoll löscht nicht das Plugin; sie folgt der Aufbewahrung eurer Server-Protokolle.

**Gesperrte Personen:** root kann eine Person für die App sperren: auf dieser Seite über
die Personensuche oder unter Admin → Benutzer → „Person verwalten“ in der Seitenleiste
(„Für die Stud.App sperren“). Die Sperre

- trennt sofort alle Geräte der Person und widerruft ihre Tokens der App, auch die ohne
  Gerätezuordnung, und verwirft einen offenen QR-Code;
- verhindert neues Verbinden per QR-Code und per Anmeldung im Browser, das Erneuern von
  Tokens und die Anmeldung im Web aus der App;
- lehnt jede Anfrage mit einem Token der App für diese Person an der JSON:API mit `403` und
  dem Code `app-connect-access-blocked` ab und widerruft das Token.

Stud.IP im Browser bleibt der Person offen; wer auch das sperren will, nutzt die
Kontosperre des Kerns. Auf „Stud.App Verbindung“ sieht die Person einen Hinweis statt des
QR-Codes. Aufgehoben wird die Sperre in der Liste oder in der Seitenleiste von „Person
verwalten“ („Stud.App-Sperre aufheben“); danach verbindet die Person die App neu. Sperren
und Aufheben stehen im Ereignisprotokoll.

## Fehlerbehebung

### „Das OAuth2-Setup dieser Stud.IP-Installation ist fehlerhaft“

**Was passiert:** Die App lässt sich nicht verbinden. Beim Anmelden aus der App zeigt
Stud.IP diese Meldung. Das Plugin lässt die App-Verbindung gar nicht erst einschalten, oder
Admin → System → Stud.App zeigt einen Hinweis, dass die App sich nicht anmelden kann.

**Ursache:** Meldet sich die App an, stellt Stud.IP ihr ein Zugangstoken aus und
unterschreibt es mit einem geheimen Schlüssel. Diese Schlüssel sind drei Dateien in
`config/oauth2/` des Stud.IP-Verzeichnisses: `private.key`, `public.key` und
`encryption_key.php`. Stud.IP bringt sie nicht mit und legt sie auch nicht von selbst an;
sie werden bei der Einrichtung einmal auf dem Server erzeugt. Fehlen sie oder kann der
Webserver sie nicht lesen, stellt Stud.IP keine Tokens aus. Das betrifft jede Anwendung,
die sich über OAuth2 bei Stud.IP anmeldet, nicht nur die Stud.App. Über die
Weboberfläche lassen sich die Schlüssel nicht anlegen, auch nicht durch einen Client in
der OAuth2-Verwaltung des Kerns.

**Erkennen:** Admin → System → OAuth2 zeigt für jeden Schlüssel, ob die Datei existiert,
lesbar ist und die richtigen Zugriffsrechte hat. Alle drei brauchen grüne Haken.

**Beheben:** Das ist Sache des Serverbetriebs. Wer den Server betreut:

1. erzeugt die Schlüssel mit dem Stud.IP-Konsolenbefehl `oauth2:keys` im
   Stud.IP-Verzeichnis, als ein Nutzer, der in `config/oauth2/` schreiben darf;
2. sorgt dafür, dass der Webserver die drei Dateien lesen kann. Der Befehl legt sie mit
   den Rechten `0660` an, sie müssen also der Gruppe gehören, unter der der Webserver
   läuft;
3. prüft unter Admin → System → OAuth2, dass alle Haken grün sind.

Danach lässt sich die App-Verbindung einschalten und die App koppeln. Neustarten oder
das Plugin neu installieren ist nicht nötig.

**Einmalig, mit zwei Hinweisen:** Die Schlüssel bleiben gültig, solange es die Dateien
gibt.

- Der Ordner `config/oauth2/` muss bei Updates und Umzügen von Stud.IP erhalten bleiben.
  Die Versionsverwaltung von Stud.IP führt diese Dateien bewusst nicht; wer die
  Installation durch einen frischen Stand ersetzt, verliert sie.
- Vorhandene Schlüssel nicht neu erzeugen (Option `--force`): Neue Schlüssel machen alle
  bestehenden Anmeldungen ungültig, alle müssten ihre App neu verbinden.

## API-Endpunkte des Plugins

Alle Routen liegen unter `/jsonapi.php/v1/`. Fehler sind JSON:API-Fehlerdokumente mit einem
Anwendungscode (`errors[0].code`); Token- und Widerrufs-Endpunkt antworten mit
OAuth2-Fehlern (`invalid_grant`, `invalid_client`, …) nach RFC 6749. Jede Route antwortet
`404 app-connect-disabled`, solange `APP_CONNECT_ENABLED` aus ist.

| Route | Anmeldung | Funktion |
|---|---|---|
| `GET app-connect/discovery` | keine | Öffentliche Instanzdaten, mit denen die Apps starten: Name, Adressen, Client-ID und Endpunkte des OAuth2-Clients, eingeschaltete Funktionen und (falls gesetzt) Gestaltung, Links, Mensa-Quelle. Aus einer festen Feldliste; enthält nie Geheimnisse. `ETag`/`304`, 5 Minuten cachebar. Der Server hält sie eine Minute im Cache von Stud.IP; Änderungen in der Sektion „Stud.App“ und am Logo gelten sofort, andere (etwa Sprache oder Courseware) spätestens nach dieser Minute. Schema: [`contract/discovery.schema.json`](../../contract/discovery.schema.json) |
| `GET app-connect/logo` | keine | Die Kopie des Logos (siehe [Logo](#logo)) mit dem geprüften `Content-Type`, `ETag`/`304`, einen Tag cachebar; `404 app-connect-no-logo` ohne gültige Kopie. In der Discovery als `branding.logoUrl` |
| `POST app-connect/token` | keine (Client-ID der App) | Token-Endpunkt des App-Clients: `authorization_code` (Browser-Anmeldung mit PKCE), `refresh_token` (behält die Gerätebindung) und der Kopplungs-Grant (QR-Code, `urn:studip:app-connect:pairing`). Andere Clients werden abgewiesen. Darf das Konto die App nicht nutzen, nennt der OAuth2-Fehler in `app_connect_code` den Grund. Fehlgeschlagene Kopplungen sind begrenzt (`429 slow_down`). Mit eingeschaltetem [App-Nachweis](#app-nachweis) tragen Kopplung, Code-Tausch und Erneuerung den Nachweis; der Code-Tausch nimmt auch die Gerätedaten der Kopplung und verbindet das Gerät dann gleich |
| `POST app-connect/attestation/challenge` | keine | Einmalige Challenge für den App-Nachweis, 300 Sekunden gültig. `201`; `404 app-connect-attestation-off`, solange er aus ist; höchstens 300 je Adresse in 10 Minuten und 3000 je Minute insgesamt (`429`, `Retry-After`). In der Discovery als `attestation.challengeEndpoint`. [`contract/attestation.md`](../../contract/attestation.md) |
| `POST app-connect/revoke` | keine (Client-ID der App) | Widerruf nach RFC 7009 beim Abmelden in der App: `token` (Refresh- oder Access-Token) und `client_id`. Widerruft das Token, das andere Token seines Paars und das gebundene Gerät. Antwortet `200` auch für unbekannte, abgelaufene oder fremde Tokens, damit sich Tokens damit nicht prüfen lassen. Höchstens 300 Anfragen je Adresse in 10 Minuten und 1200 je Minute insgesamt (`503`, `Retry-After`). In der Discovery als `oauth2.revocationEndpoint`. [`contract/token-revocation.md`](../../contract/token-revocation.md) |
| `POST app-connect/devices` | App-Token | Registriert das Gerät nach einer Browser-Anmeldung und schickt die Verbindungsmail. `201`; `409 app-connect-already-registered`, wenn die Anmeldung schon gebunden ist; `403 app-connect-attestation-required` unter `enforce`, wenn die Anmeldung keinen geprüften App-Nachweis hat; `401`/`403` für andere Tokens. Ohne Registrierung lässt sich die Anmeldung nicht erneuern: Sie endet nach spätestens einer Stunde, und die Person bekommt die Mail „Anmeldung der App beendet“. Web-Login und Kalender-Schlüssel gibt es erst nach der Registrierung (`403 app-connect-device-required`) |
| `GET app-connect/course-dates/places?filter[ids]=…` | App-Token | Wo bis zu 50 Termine stattfinden: gebuchte Räume mit Koordinaten (Raum, Gebäude oder Standort) und Raumfinder-Link, sonst die Freitext-Raumangabe. Termine, die die Person nicht sehen darf, fehlen. Funktion `eventPlaces`. [`contract/course-date-places.md`](../../contract/course-date-places.md) |
| `GET app-connect/user-language` | App-Token | Die Sprache, in der die Person Stud.IP nutzt (Profil, sonst die Vorgabe der Instanz). Funktion `userLanguage`. [`contract/user-language.md`](../../contract/user-language.md) |
| `GET app-connect/user-events?filter[timestamp]=…` | App-Token | Der Kalender der Person für zwei Wochen wie im Web-Kalender: eigene Termine, Termine der im Kalender angezeigten Veranstaltungen und Ausfälle, jeder Veranstaltungstermin mit der Farbgruppe der Person (`color`, 0–8). Dieselben Ressourcen wie die Kern-Route `users/{id}/events`. Funktion `userEvents`. [`contract/user-events.md`](../../contract/user-events.md) |
| `POST app-connect/web-login` | App-Token | Einmaliger Link für die Anmeldung im Web (oben). `429` nach 10 Links in 5 Minuten. [`contract/web-login.md`](../../contract/web-login.md) |
| `GET`/`DELETE app-connect/me/ical-key` | App-Token | Der Kalender-Schlüssel der Person und die `webcal://`-Adresse; der erste Aufruf legt einen Schlüssel an (höchstens fünf pro Stunde, sonst `429`), `DELETE` setzt ihn zurück und beendet jedes Abo darauf. `401`/`403` für andere Anmeldungen. Funktion `icalKey`. [`contract/ical-key.md`](../../contract/ical-key.md) |

Seiten des Plugins (`plugins.php/appconnect/…`):

| Seite | Anmeldung | Funktion |
|---|---|---|
| `connect` | ab `autor` | „Stud.App Verbindung“: QR-Code, Geräteliste, Geräte entfernen |
| `logo` | `root` | Logo der App: Zustand, neu laden, hochladen, entfernen; Dialog aus der Seitenleiste der Konfiguration |
| `manage` | `root` | Admin → System → Stud.App: Statistik, Fehler-Log, gesperrte Personen |
| `get` | keine | „App holen“: Store-Links und „In der App öffnen“; der Kopplungscode bleibt im URL-Fragment |
| `web/enter`, `web/redeem`, `web/confirm` | keine | Anmeldung im Web aus der App |

Zu welcher Funktion eine Route gehört, kündigt die Discovery an; die Apps nutzen eine Route
nur, wenn ihre Funktion angekündigt ist. Die Funktionsliste steuert, was die App zeigt; sie
ist kein Zugriffsschutz: Die JSON:API-Routen des Kerns bleiben für angemeldete Personen
trotzdem erreichbar.

## Was die Apps vom Stud.IP-Kern nutzen

Alles Weitere kommt aus der JSON:API des Kerns mit dem OAuth2-Token der Person, ohne
Kernänderung: Veranstaltungen, Semester, Mitgliedschaften (mit der Farbgruppe, Attribut
`group`; die Apps können sie mit `PATCH course-memberships/{id}` ändern), Termine je
Veranstaltung (`courses/{id}/events`) und der persönliche Kalender, Stundenplan, Ordner und
Dateien (Download über `file-refs/{id}/content`), Ankündigungen, Nachrichten, Blubber,
Courseware sowie Bilder von Personen und Veranstaltungen (`meta.avatar`).

Mit eingeschaltetem `display_errors` landen PHP-Warnungen der Kern-Route
`file-refs/{id}/content` in der heruntergeladenen Datei. Im Betrieb `display_errors`
ausgeschaltet lassen.

## Aufbewahrung

Ein Cronjob „app-connect: Aufräumen“ (vom Plugin angelegt und eingeschaltet, täglich um
03:17; Admin → System → Cronjobs) löscht

- Kopplungscodes einen Tag nach Ablauf,
- Links für die Anmeldung im Web einen Tag nach Ausstellung,
- Gerätezeilen einen Monat nach Ablauf des Refresh-Tokens des Geräts: entfernte Geräte
  ebenso wie Geräte, die nicht mehr genutzt wurden,
- Tage der Statistik und Einträge des Fehler-Logs nach
  `APP_CONNECT_STATISTICS_RETENTION_DAYS` (ab Werk 90 Tage).

Derselbe Job ruft das Logo neu ab (siehe [Logo](#logo)). Ist der App-Nachweis eingeschaltet,
lädt er die Sperrliste von Google und löscht abgelaufene Challenges und Nachweise, die kein
Gerät übernommen hat.

Wird ein Konto gelöscht, verschwinden seine Geräte, Codes, Links und eine Sperre sofort.
Die Personendaten von Stud.IP (Benutzerverwaltung → Aktionen → „Anzeige Personendaten“
bzw. „Export Personendaten als CSV“) enthalten Geräte, Kopplungscodes und Links einer
Person mit Zeitpunkten und den IDs der zugehörigen Tokens, ohne die Hashes der Codes und
Links, dazu eine Sperre; Statistik und Fehler-Log enthalten keine Kennung einer Person.
Ereignisprotokoll-Einträge zu Web-Anmeldungen, zum Kalender-Schlüssel und zu Sperren
löscht der Kern nach 90 Tagen; die übrigen Einträge des Plugins folgen euren Einstellungen
des Ereignisprotokolls.

| Daten | Ort | Form |
|---|---|---|
| Kopplungscodes | `app_connect_pairing_codes` | SHA-256-Hash, Person, Geräte-ID, Fassung des bestätigten Hinweistextes, Zeitpunkte |
| Geräte | `app_connect_devices` | in der App gewählter Gerätename, Plattform, Art der Verbindung, IDs der OAuth2-Tokens (nicht die Tokens), Zeitpunkte; mit App-Nachweis der öffentliche Schlüssel der App, unter iOS seine Key-ID und sein Zähler, Art der Kette, Zeitpunkt des Nachweises; mit dem Gerät gelöscht und im Datenexport enthalten |
| Challenges des App-Nachweises | `app_connect_attestation_challenges` | SHA-256-Hash, Ablauf (5 Minuten), Zeitpunkt der Verwendung; keine Personendaten |
| Nachweise vor der Registrierung | `app_connect_pending_attestations` | ID des Access-Tokens, öffentlicher Schlüssel und Art der Kette, bis die App ihr Gerät registriert, höchstens eine Stunde |
| Sperrliste von Google | `app_connect_settings` | Seriennummern gesperrter Android-Attestierungsschlüssel und Abrufzeit; keine Personendaten |
| Links für die Anmeldung im Web | `app_connect_web_login_tickets` | SHA-256-Hash, Person, zu öffnende Seite, Verweis auf Token und Gerät, Zeitpunkte |
| Kalender-Schlüssel | Konfiguration der Person (Kern, `IcalExport`) | wie vom Kern verwaltet; das Plugin legt ihn an oder löscht ihn, ein Zähler der neuen Schlüssel liegt eine Stunde in `app_connect_counters` |
| Logo | `app_connect_logo` | eine Zeile: Adresse oder Kennung `upload`, Bild (PNG, JPEG oder WebP, höchstens 512 KB), SHA-256, Zeitpunkte von Abruf oder Hochladen und letztem Versuch, Grund einer Ablehnung; keine Personendaten. Gelöscht, wenn `APP_CONNECT_LOGO_URL` geleert und kein Logo hochgeladen ist, wenn root das hochgeladene Logo entfernt oder wenn das Plugin deinstalliert wird |
| Einstellungen | `config` (Sektion „Stud.App“), `app_connect_settings` | eure Einstellungen, Client-ID, gespeicherte Adresse, zufälliger Schlüssel für die Zähler der Grenzen |
| Fehlversuche beim Koppeln | `app_connect_counters` | Zähler je Adresse, 10 Minuten |
| Abgelehnte Token-Erneuerungen und Code-Tausche | `app_connect_counters` | Zähler je Adresse, 10 Minuten |
| Angeforderte Challenges des App-Nachweises | `app_connect_counters` | Zähler je Adresse, 10 Minuten |
| Widerrufe von Tokens | `app_connect_counters` | Zähler je Adresse, 10 Minuten |
| Verbrauchte Refresh-Tokens | `app_connect_replaced_tokens` | ID des Tokens (nicht das Token), Gerätezeile, Zeitpunkt, ob die neuen Tokens benutzt wurden; ein Monat |
| Statistik der App-Aufrufe | `app_connect_usage` | Tag, Methode, Route, Status, Grund, Plattform, Anzahl; keine Person, kein Gerät, kein Token |
| Fehler-Log | `app_connect_errors` | Zeitpunkt, Methode, Route, Status, Grund, Ursache, Plattform, Versionen von App, Stud.IP und Plugin, Referenz; keine Person, kein Gerät, kein Token, keine IP-Adresse |
| Gesperrte Personen | `app_connect_blocked_users` | Person, wer gesperrt hat, Zeitpunkt; bis root die Sperre aufhebt oder das Konto gelöscht wird |

Die Zähler liegen in der Datenbank, damit gleichzeitige Anfragen alle gezählt werden und
alle Webserver dieselben Werte sehen; der Aufräum-Cronjob löscht abgelaufene. Sie enthalten
keine IP-Adressen. Statt der Adresse steht dort ein HMAC-SHA256
mit dem Schlüssel der Installation, gekürzt auf 128 Bit; ohne diesen Schlüssel lässt sich
die Adresse auch durch Ausprobieren aller IPv4-Adressen nicht zurückgewinnen. Der Schlüssel
entsteht bei der ersten Anfrage und liegt nur in `app_connect_settings`.

## Ereignisprotokoll

Ein- und Ausschalten, Anlegen oder Wiederverwenden des Clients, geänderte Einstellungen,
Anmeldungen im Web (angefordert, angemeldet, abgelehnt), Anlegen und Zurücksetzen des
Kalender-Schlüssels sowie Sperren und Freigeben einer Person für die App stehen im
Ereignisprotokoll von Stud.IP (Aktionen `APPCONNECT_*`), mit der Person, nie mit Link
oder Schlüssel. Ein Wechsel der Betriebsart des App-Nachweises nennt den neuen Wert
(`APP_CONNECT_APP_ATTESTATION=enforce`).

## Datenschutz-Textbaustein

Die Nutzung der App ist eine Verarbeitung **eurer Hochschule**, nicht des Herausgebers der
App. Ergänzt eure Datenschutzerklärung; ersetzt die Platzhalter, streicht die Absätze in
eckigen Klammern, deren Funktion bei euch aus ist, und lasst den Text prüfen.
`{{SPEICHERDAUER-STATISTIK}}` ist der Wert von `APP_CONNECT_STATISTICS_RETENTION_DAYS`.
`{{SUPPORT-ADRESSE}}` ist der Wert von `APP_CONNECT_SUPPORT_EMAIL`; ist er leer, gehen
Meldungen an support@studapp2.de, und der Satz lautet dann nur „Sie geht an
support@studapp2.de (Projekt Stud.App).“

```markdown
### Nutzung der App Stud.App

Sie können Stud.IP auch über die App Stud.App für iOS und Android nutzen. Ihre Inhalte
(Veranstaltungen, Dateien, Nachrichten usw.) ruft die App nur von unserer Stud.IP-Instanz ab.
Die Anmeldung erfolgt über unsere Anmeldeseite im Browser Ihres Geräts oder über einen
QR-Code aus Ihrem Stud.IP-Profil; die App erhält kein Passwort, sondern ein Zugriffstoken,
das auf Ihrem Gerät gespeichert wird. Melden Sie sich in der App ab, widerruft die App das
Token bei uns. Zu jedem verbundenen Gerät speichern wir Gerätename, Plattform, Zeitpunkt der
Verbindung und der letzten Nutzung [und den öffentlichen Schlüssel der App]; Sie sehen und entfernen Ihre Geräte im Profil unter
„Stud.App Verbindung“ und erhalten nach jeder Verbindung eine E-Mail. Die in der App
angezeigten Inhalte werden auf Ihrem Gerät zwischengespeichert. Der Herausgeber der App
erhält nur Nachrichten, die Sie ihm selbst schicken (siehe „Inhalte melden“).

Für die Einrichtung ruft die App ohne Anmeldung öffentliche Angaben unserer Instanz ab
(Name, Adressen, Farben, Logo, Links, verfügbare Funktionen). Dabei verarbeiten wir wie bei jedem
Seitenaufruf Ihre IP-Adresse in den Server-Protokollen ({{SPEICHERDAUER-SERVERLOG}}).

Links der App (z. B. zur Bibliothek oder zur Website der Hochschule) öffnet die App in Ihrem
Browser; für diese Seiten gelten die Datenschutzerklärungen ihrer Anbieter.

[Wenn die Anmeldung im Web eingeschaltet ist:] Öffnen Sie aus der App eine Seite unserer
Stud.IP-Weboberfläche, meldet ein einmaliger Link (60 Sekunden gültig) Sie dort im Browser
an, nachdem Sie bestätigt haben. Das Anfordern und Einlösen solcher Links sowie abgelehnte
Einlösungen halten wir mit Ihrer Kennung im Ereignisprotokoll von Stud.IP fest; diese Einträge löschen wir nach
90 Tagen.

[Wenn der App-Nachweis eingeschaltet ist:] Damit sich nur die echte Stud.App mit Ihrem
Konto verbinden kann, weist die App bei der Verbindung und bei jeder Erneuerung des
Zugriffs nach, dass sie unverändert vom Herausgeber stammt. Dazu erzeugt sie auf Ihrem
Gerät einen Schlüssel in der Sicherheits-Hardware des Geräts. Zu Ihrem verbundenen Gerät
speichern wir den öffentlichen Teil dieses Schlüssels; er wird mit dem Gerät gelöscht.
Auf iPhones lässt die App den Schlüssel einmal von Apple bestätigen. Apple erfährt dabei,
dass die Stud.App auf diesem Gerät einen Schlüssel erzeugt hat, aber weder Ihr Konto noch
unsere Hochschule noch Inhalte. Auf Android-Geräten bestätigt das Gerät den Schlüssel
selbst, ohne Verbindung zu Google. Wir übermitteln dafür keine Daten an Apple oder
Google; wir laden lediglich regelmäßig eine öffentliche Sperrliste von Google, ohne Bezug
zu Personen.

[Wenn eine Mensa über OpenMensa eingerichtet ist:] Den Speiseplan der Mensa ruft die App
direkt bei OpenMensa (openmensa.org) ab. Dabei erhält OpenMensa Ihre IP-Adresse und die
Kennung der gewählten Mensa, aber keine Angaben zu Ihrer Person oder Ihrem Stud.IP-Konto.

[Wenn der Kalender-Schlüssel eingeschaltet ist:] Richten Sie in der App ein Kalender-Abo
ein, legt Stud.IP dafür einen persönlichen Schlüssel an. Ihre Kalender-App ruft Ihre Termine
damit unmittelbar bei uns ab, auch wenn Sie sich in der App abmelden; dabei verarbeiten wir
Ihre IP-Adresse in den Server-Protokollen. Sie können den Schlüssel in der App zurücksetzen,
womit jedes Abo darauf endet. Das Anlegen und Zurücksetzen halten wir im Ereignisprotokoll
fest und löschen diese Einträge nach 90 Tagen.

[Wenn die Statistik der App-Aufrufe eingeschaltet ist:] Für den Betrieb zählen wir anonym,
wie oft die App welche Schnittstelle unserer Instanz aufruft, je Tag und nach Plattform
(iOS, Android). Dabei speichern wir weder Ihre Person noch Ihr Gerät noch Inhalte der
Aufrufe; die Zahlen löschen wir nach {{SPEICHERDAUER-STATISTIK}} Tagen. Schlägt ein Aufruf
wegen eines Fehlers fehl, halten wir zur Fehlersuche Zeitpunkt, Schnittstelle, Fehlerart,
Plattform, App-Version und eine zufällige Referenz fest, ohne Ihre Person oder Ihr Gerät. Die
App kann Ihnen die Referenz anzeigen; melden Sie uns den Fehler damit, können wir den Eintrag
Ihrer Meldung zuordnen. Diese Einträge löschen wir nach derselben Frist. Eine Zeile mit der
Referenz steht außerdem in den Server-Protokollen ({{SPEICHERDAUER-SERVERLOG}}).

Wir können den Zugang zur App für ein Konto sperren, etwa bei Missbrauch. Dann trennen wir
die verbundenen Geräte, und die App lässt sich nicht mehr verbinden, bis wir die Sperre
aufheben; Stud.IP im Browser bleibt nutzbar. Sperren und Aufheben halten wir im
Ereignisprotokoll fest und löschen diese Einträge nach 90 Tagen.

Inhalte melden: Melden Sie in der App einen Inhalt (z. B. eine Nachricht oder einen
Blubber-Beitrag), bereitet die App eine E-Mail in Ihrem Mail-Programm vor. Sie geht an
{{SUPPORT-ADRESSE}} oder, falls keine Support-Adresse hinterlegt ist, an support@studapp2.de
(Projekt Stud.App). Die vorbereitete Nachricht enthält nur die Art und die Kennungen des
Inhalts und die Uhrzeit, nicht den Inhalt selbst. Mit dem Senden erhält die empfangende
Stelle wie bei jeder E-Mail Ihre Absenderangaben und alles, was Sie ergänzen (z. B. den
Grund der Meldung). Rückmeldungen zu Barrieren in der App gehen auf demselben Weg an
support@studapp2.de.

[Nur wenn Matomo eingerichtet ist. Dafür gibt es keine Einstellung, siehe `docs/dev/README.md`:] Wenn Sie in der App der Nutzungsstatistik zustimmen,
sendet die App pseudonyme Nutzungsereignisse (z. B. geöffnete Bereiche, App-Version,
Plattform) an unsere Matomo-Instanz. Rechtsgrundlage ist Ihre Einwilligung (Art. 6 Abs. 1
lit. a DSGVO, § 25 Abs. 1 TDDDG). Sie können sie in der App jederzeit widerrufen.

Rechtsgrundlage der App-Nutzung ist {{RECHTSGRUNDLAGE}}.
```

## Lizenzhinweis

Die Hilfelasche („Hilfe“) von „Stud.App Verbindung“ und „App holen“ erklärt kurz die Seite
und nennt am Ende, klein abgesetzt, den rechtlichen Hinweis: „app-connect wurde von Bodo
Steffen (© 2026) entwickelt“, die Lizenz (GPL-3.0-or-later mit den Zusatzbedingungen in
`SUPPLEMENTAL-TERMS.txt`), das Recht zur Weitergabe, den Ausschluss der Gewährleistung und
einen Link zur Lizenz. Die Lasche zeigt der Kern erst ab dem Status „autor“; wer „App holen“
ohne Anmeldung öffnet, sieht den Hinweis deshalb am Ende der Seite. Die Zusatzbedingungen
verlangen, dass diese Hinweise die Nennung und den Lizenzhinweis behalten; eine geänderte
Fassung darf sie umformulieren und an anderer Stelle zeigen und ist als geändert zu
kennzeichnen. Das Plugin-Verzeichnis enthält `LICENSE` und `SUPPLEMENTAL-TERMS.txt`.

---

## English

app-connect lets the Stud.App apps (iOS, Android) connect to your Stud.IP instance. The
apps contain no data about any instance; they read everything from this plugin. The plugin
does not change the Stud.IP core: everything the apps need beyond the core's JSON:API comes
from the plugin's own routes.

### Requirements

- Stud.IP 6.0 to 6.3, PHP 8.1 or later. The plugin ZIP needs no Composer
  packages at runtime.
- The PHP extension OpenSSL. The app check uses it to verify certificates and signatures.
  Stud.IP needs it for OAuth2 anyway, so it is present on every instance with OAuth2.
- HTTPS for the whole instance.
- The core's OAuth2 keys in `config/oauth2/` (`private.key`, `public.key`,
  `encryption_key.php`), readable by the web server. Stud.IP does not create them by
  itself, and they cannot be created through the web interface: whoever runs the server
  creates them once before the plugin is installed. Without them the app connection cannot
  be switched on. How to check, and the steps: [Troubleshooting](#troubleshooting).
- Stud.IP at the root path of its server (`https://studip.example.org/`) or below a path
  (`https://example.org/studip/`). QR code and connect link carry the path; only app
  versions that know the base path understand it, older ones report "no Stud.App
  connection". The path may have up to eight segments of letters, digits and `-`, `.`, `_`,
  `~`; otherwise the app connection cannot be switched on. Details:
  [`contract/connect-link.md`](../../contract/connect-link.md).
- `$ABSOLUTE_URI_STUDIP` set in `config/config_local.inc.php`. Without it Stud.IP derives
  its own address from the `Host` header of each request, and a forged header could put a
  foreign address into generated links. The plugin records the address when you switch the
  app connection on and uses it for the link in the connection mail; the core and the
  discovery use the request's address.
- Behind a reverse proxy or load balancer, `REMOTE_ADDR` must be the real client address
  (Apache `mod_remoteip`, nginx `real_ip`, each trusting only the addresses of your
  proxies). The plugin reads `REMOTE_ADDR` as the core does; Stud.IP does not evaluate
  `X-Forwarded-For`, and neither does the plugin, because a client can set that header
  itself. Pairing counts failed attempts per address, the revocation endpoint counts
  requests per address, and so does the app check. If every request comes from the proxy's address, everyone shares
  one counter: a few wrong codes then block pairing for everyone, and after 300 sign-outs in
  10 minutes the server revokes no further tokens (the apps still sign out; the token then
  stays valid until it expires).
- The Stud.IP cron worker must run: the plugin's cleanup job deletes expired data.

### Switching the app connection on

**First:** as `root`, check under Admin → System → OAuth2 that all three keys have green
checkmarks (file exists, readable, permissions). Otherwise have whoever runs the server
create the keys first, see [Troubleshooting](#troubleshooting).

1. Download the plugin ZIP `app-connect-<version>.zip` from the
   [Releases](https://github.com/sys-cr/app-connect/releases/latest), then, as `root`, upload and activate it under Admin →
   System → Plugins. If you build from source, `make dist` produces the same ZIP in
   `dist/`. The plugin's migrations run on installation and on every update
   (`cli/studip plugin:migrate app-connect`).
2. As `root`, open Admin → System → Konfiguration and the section **Stud.App**, and set
   `APP_CONNECT_ENABLED` to on.
   - The plugin creates one OAuth2 client for all app installations, or reuses the one it
     created before. Its secret is random and known to nobody: this keeps the core's token
     endpoint closed to it, and tokens come only from the plugin's endpoint (with PKCE).
   - Please do not edit this client in the core OAuth2 administration; the plugin manages
     it.
   - The plugin also allows the role "Nobody" to load it, because the discovery, the logo,
     the token and the revocation endpoint are called without a session.
3. Optional, in the same section:

   | Entry | Meaning |
   |---|---|
   | `APP_CONNECT_PAIRING_ENABLED` | connecting by QR code from the profile (off by default: switch it on once the instance is configured) |
   | `APP_CONNECT_PROFILE_ENTRY` | the entry "Stud.App connection" under Profile → Settings (on by default) |
   | `APP_CONNECT_INSTANCE_NAME`, `APP_CONNECT_INSTANCE_SHORT_NAME` | name and short name shown in the app |
   | `APP_CONNECT_PRIVACY_POLICY_URL` | address of your privacy policy |
   | `APP_CONNECT_STORE_APP_STORE`, `APP_CONNECT_STORE_GOOGLE_PLAY` | store links on the page "Get the app" |
   | `APP_CONNECT_FEATURE_COURSE_CATALOGUE`, `APP_CONNECT_FEATURE_BLUBBER`, `APP_CONNECT_FEATURE_MENSA` | course search and catalogue, Blubber chat and mensa in the app (all off by default) |
   | `APP_CONNECT_FEATURE_FORUM` | the courses' forums in the app (off by default), see [Forum](#forum-1) |
   | `APP_CONNECT_ROOM_FINDER_PROPERTY` | name of the room property that holds a link to your room finder (e.g. `Lageplan`); the apps show it next to the room of a course date (https only) |
   | `APP_CONNECT_SUPPORT_EMAIL` | support address of your institution; the apps offer it for help and for reporting content (barriers in the app go to the Stud.App support). **Please set it:** without an address, content reports go to support@studapp2.de, the support of the Stud.App project, and not to your university. While it is missing, the configuration after saving and Admin → System → Stud.App show a notice |
   | `APP_CONNECT_DISCLAIMER`, `APP_CONNECT_DISCLAIMER_EN` | your notice in German and English, for example that the Stud.App is not an offering of the university, see [Notice](#notice) |
   | `APP_CONNECT_LOGO_URL` | address of the logo (https); the plugin fetches the picture and serves it to the apps from this server; uploading works as well, see [Logo](#logo-1) |
   | `APP_CONNECT_ACCENT_COLOR` | accent colour (`#RRGGBB`); the apps derive a contrast-safe colour scheme from it |
   | `APP_CONNECT_LINK_HOMEPAGE`, `APP_CONNECT_LINK_CAMPUS_MANAGEMENT`, `APP_CONNECT_LINK_LIBRARY`, `APP_CONNECT_LINK_IT_HELP` | links shown in the app (https) |
   | `APP_CONNECT_MENSA_OPENMENSA_IDS`, `APP_CONNECT_MENSA_URL` | mensa source: OpenMensa ids (comma separated, the first is the default) or a web menu link; needed for `APP_CONNECT_FEATURE_MENSA` |
   | `APP_CONNECT_FEATURE_MESSAGES`, `APP_CONNECT_FEATURE_EVENT_PLACES` | messages and places of course dates in the app (on by default) |
   | `APP_CONNECT_FEATURE_COURSEWARE` | reading Courseware in the app (on by default; only while the core module Courseware is active) |
   | `APP_CONNECT_FEATURE_WEB_LOGIN` | web pages opened from the app without signing in again (on by default, see [Web login from the app](#web-login-from-the-app)) |
   | `APP_CONNECT_WEB_LOGIN_PRIVILEGED` | accounts with the roles admin and root may connect and use the app (off by default), see [Admin and root accounts](#admin-and-root-accounts) |
   | `APP_CONNECT_FEATURE_ICAL_KEY` | subscribing to the calendar from the app (on by default, see [Calendar key](#calendar-key)) |
   | `APP_CONNECT_FEATURE_USER_EVENTS` | the person's calendar in one call with the course colours (on by default); when off, the app builds it from the core routes |
   | `APP_CONNECT_STATISTICS_RETENTION_DAYS` | days the statistics and the error log of the app's requests are kept (90 by default, at most 3650); 0 switches both off, see [Statistics and blocking](#statistics-and-blocking). A negative value counts as 90 |
   | `APP_CONNECT_MAX_CONNECTION_DAYS` | maximum age of an app connection in days from connecting (0 by default: none, at most 3650); after that the app has to be connected anew. A negative value counts as 0 |
   | `APP_CONNECT_APP_ATTESTATION` | proof of the genuine Stud.App: `off` (default), `observe` or `enforce`, see [App check](#app-check) |
   | `APP_CONNECT_APP_ATTESTATION_ANDROID_RKP_ONLY` | on Android only keys from Google's remote provisioning (off by default), see [App check](#app-check) |

   Addresses must start with `https://`, the support address must be an e-mail address,
   the colour `#RRGGBB` and the OpenMensa ids numbers; the core editor accepts anything, so
   the plugin shows a warning after saving and does not use other values. The address of
   your Stud.IP needs no entry: the plugin takes it from the instance.

   The `APP_CONNECT_FEATURE_*` switches control what the app offers; they are not
   permissions. The app gets the OAuth2 scope `api` and reaches the JSON:API as far as the
   core grants it to the person, even with a switch off. Only the plugin's own routes are
   blocked on the server: web login, calendar key, the person's calendar and places of
   course dates. To really forbid an access, for example to messages or Blubber, use the
   core's permissions, modules and settings.

Switching `APP_CONNECT_ENABLED` off ends every connection for good: the client is revoked,
every device counts as removed and every token of the app is revoked. Switching on again
reuses the same client, but everyone has to connect the app again.

Disabling the plugin in the plugin administration only pauses the connection: the client is
revoked and the apps lose access at once. Enabling the plugin again while
`APP_CONNECT_ENABLED` is on lifts the revocation, and connections that are still valid work
again. To end all connections, switch `APP_CONNECT_ENABLED` off.

### Logo

The apps load the logo only from your Stud.IP instance's own server: a picture from another
server would tell that server when someone opens the app. The plugin therefore fetches the
address in `APP_CONNECT_LOGO_URL` itself, checks the picture, keeps a copy and serves it at
`jsonapi.php/v1/app-connect/logo`. The discovery names that address as `branding.logoUrl`,
with a version (`?v=…`) that changes with every new picture. This also applies when the logo
already lives on the Stud.IP server.

- The plugin fetches the logo right after the address is saved and then daily in the cronjob
  "app-connect: cleanup". Under Admin → System → Konfiguration, "Logo für die App verwalten"
  (manage the logo for the app) in the sidebar opens the stored logo, when it was fetched or
  why it was refused, and the button "Logo neu laden" (fetch the logo again). The same dialog
  is available under Admin → System → Stud.App.
- PNG, JPEG and WebP up to 512 KB with 32 to 2048 pixels per side are accepted. The plugin
  recognises the type by the bytes, not by the `Content-Type`. SVG is refused: the apps show
  raster pictures only, and an SVG can contain scripts.
- Only `https://` without credentials, 5 seconds per request, at most three redirects, each
  to `https://` again. Addresses whose server points into an internal network (loopback,
  private networks, link-local, reserved ranges) are not fetched; your instance's own server
  is the exception. With `HTTP_PROXY` set, the fetch goes through the proxy like the core's
  own requests (except for servers in `HTTP_PROXY_IGNORE`). The tunnel then goes to the
  checked address, not to the name the proxy would resolve itself.
- If a later fetch of the same address fails, the plugin keeps serving the last good picture
  and shows the error. A new address replaces the old picture; if it cannot be fetched, the
  apps get no logo until it can.
- Without a valid picture, `branding.logoUrl` is left out of the discovery and the apps show
  a generic symbol. Emptying `APP_CONNECT_LOGO_URL` deletes the copy.
- Instead of an address, root can upload a picture in the same dialog. It passes the
  same checks (PNG, JPEG or WebP, no SVG) and takes precedence: while it is there, the plugin
  neither fetches nor serves the address. "Hochgeladenes Logo entfernen" (remove uploaded
  logo) switches back to the address and fetches it at once.

### Notice

`APP_CONNECT_DISCLAIMER` holds a notice of your own, for example that the Stud.App is a
third-party application and not an offering of the university. Everyone
confirms it once per device: when connecting by QR code on "Stud.App connection", where it
stands next to the button, or in the app after signing in through the browser. When you change
the text, the app asks again. Only the app remembers who confirmed the notice; the plugin keeps
the confirmed version with the pairing code until that is deleted. `APP_CONNECT_DISCLAIMER_EN` is the English version for people with an
English interface; without it, the German text appears. The English text alone is not used.
Each text may be at most 2000 characters long. After saving, the plugin says so when it cannot
use a text.

### Forum

`APP_CONNECT_FEATURE_FORUM` switches the courses' forums in the app on. It is off by default, and
the app then shows nothing of the forum: neither the tiles in the course list and in the course
nor the widget on the home screen. Connected apps pick up a change the next time they fetch the
details of the instance.

The app reads the forums through the core's JSON:API, from Stud.IP 6.1 on. The core currently
serves only forums there that can be read without signing in; for all others it answers `403`. In
those courses, and before Stud.IP 6.1, the app leads to the forum in the browser.

### Connecting devices

People with at least `autor` status find **Stud.App connection** under Profile → Settings,
right above "Drittanwendungen". There they

- create a QR code with a one-time pairing code (valid five minutes, the first scan wins;
  the database keeps only its hash),
- see every connected device, by QR code or by browser sign-in, and remove it; removing
  ends the device's access at once, including tokens the device renewed later, and the
  device can be connected again afterwards,
- end app sign-ins that are not assigned to a device.

Once connected, the app is also listed on "Drittanwendungen" (by the core). Devices are
managed and removed on "Stud.App connection"; revoking the app on "Drittanwendungen" ends
the device as well. When someone signs out in the app, the app revokes its tokens at the
plugin's revocation endpoint; the device then counts as removed.

Every new connection sends a mail to the account with the device name, the platform, the
time and a link to "Stud.App connection". A browser sign-in that registers no device ends
after an hour at most and sends the mail "App sign-in ended". In the configuration section "Stud.App" you can
switch off the entry "Stud.App connection" or only the QR code (the apps then connect
through the browser sign-in), and set the App Store and Google Play links shown on the
public page `plugins.php/appconnect/get`, which the QR code opens when the app is not
installed.

Failed pairing attempts are limited to 100 per address in 10 minutes and 1000 per minute
overall. A code has 130 bits, so guessing is hopeless; both limits only cap the load. The
limit per address is high on purpose, since a whole campus network behind NAT often shares
one address. For every limit per address an IPv6 address counts by its /64 prefix, since a
single connection usually holds a whole /64.

Pairing, token refresh and the web login check the account like the core's password login:
not locked, not expired, e-mail address confirmed, status `autor` or higher. A locked or
expired account cannot connect a device; a device already connected loses access with its
next request (`401 app-connect-account-unavailable`), the refresh that follows fails, and the
device then counts as removed.

App connections also end

- when the person sets a new password in Stud.IP or an admin changes it: all their devices,
  sign-ins without a device and an open QR code. Where the password is kept outside Stud.IP
  (LDAP, Shibboleth), Stud.IP does not learn of the change; there only removing the devices on
  "Stud.App connection" or blocking the person for the app helps;
- when a refresh token that was already used up is presented again. That points to a copy
  (RFC 9700). The device counts as removed, and the person gets the mail "App connection
  ended". When the answer to the refresh got lost, for example without reception, nobody has
  used the new tokens yet. The app then refreshes with the old token once more, and the
  connection stays. Within a minute of the refresh a repeat never ends the connection;
- after the maximum age `APP_CONNECT_MAX_CONNECTION_DAYS`, counted from connecting. By default
  there is none.

### Web login from the app

When an app opens a page of the web interface (course enrolment, Courseware that the app
cannot show, "Open in Stud.IP"), it asks the plugin for a one-time link (valid 60 seconds,
stored only as a hash, at most 10 per person in 5 minutes). The browser shows "Als <name>
anmelden?" and signs in only after the person confirms; if someone else is signed in in
that browser, the page says so first. If the same person is signed in already, the page
opens directly. The confirmation prevents a link made from someone else's account from
signing a browser into that account unnoticed.

A second factor of your identity provider (Shibboleth, OIDC) is not asked for; Stud.IP's
own two-factor authentication still is. Switch `APP_CONNECT_FEATURE_WEB_LOGIN` off if every
web session must pass your identity provider. Accounts with the roles admin and root use
the web login from the app only if you switch `APP_CONNECT_WEB_LOGIN_PRIVILEGED` on; by
default they sign in on the web as usual. Check the web login from the app against your
university's sign-in policy. Details: [`contract/web-login.md`](../../contract/web-login.md).

### Admin and root accounts

`APP_CONNECT_WEB_LOGIN_PRIVILEGED` governs the whole app connection of these accounts, not only
the web login. By default it is off:

- The entry "Stud.App connection" is missing from the profile, and neither the QR code nor the
  sign-in in the browser gives the app tokens.
- Devices connected before are refused at the JSON:API with `403 app-connect-access-privileged`
  and when they refresh their tokens. The app then signs the person out and names the reason.
- While devices are still connected, "Stud.App connection" stays reachable, so the person can
  remove them.

The server does not revoke the tokens. The Stud.App, however, deletes them when it signs out:
once you switch the entry on again, the person connects the app anew. root manages the logo,
the statistics and blocks independently of this switch.

### Calendar key

Stud.IP serves a person's calendar at `dispatch.php/ical/index/<key>` without a session;
the key is the whole authorisation. The app fetches this key through the plugin, so the
person can subscribe the calendar in the device calendar in one step, and can reset it.
This works only with the app's token, never with another application's token or a
password. The key lives where the core keeps it, and the core's export serves the calendar
as before. New keys, however, are made by the plugin: 32 lower-case letters and digits from a
cryptographic random generator instead of the eight characters from `rand()` that the core
hands out on the calendar page. A person gets at most five new keys an hour (`429`). An
existing key stays until the person resets it, so existing subscriptions keep working. The
end of a connection does not change that: when it ends because a used-up access key shows
up again, the mail to the person names the calendar page to reset it. When root blocks the
person for the app, the plugin resets the key itself.
Switched off
(`APP_CONNECT_FEATURE_ICAL_KEY`), the way through the calendar page in the browser remains.
Details: [`contract/ical-key.md`](../../contract/ical-key.md).

### App check

The app's client id is public, and Stud.App is free software. A copied app can therefore
pass itself off as Stud.App with the same client id: once a person gives it the QR code or
approves it in the browser, it would get tokens. The app check closes this: at pairing, at
the browser sign-in and at every refresh the app proves that it is Stud.App as Apple and
Google sign it, on a real device.

- **iOS:** App Attest. The app creates a key in the Secure Enclave and has Apple confirm it
  once.
- **Android:** Key Attestation. The device confirms the key itself, with a certificate
  chain up to Google.

The plugin checks both itself, against Apple's and Google's root certificates it ships. It
calls neither Apple nor Google and needs no account, no key and no central service. The
only fetch: the cron job "app-connect: cleanup" downloads Google's public revocation list
for Android keys (`https://android.googleapis.com/attestation/status`), without any data on
persons or devices, through the proxy in `HTTP_PROXY`. The verified public key is stored
with the device; every refresh is signed with it, so a copied refresh token alone is no
longer enough. Details: [`contract/attestation.md`](../../contract/attestation.md).

**Modes** (`APP_CONNECT_APP_ATTESTATION`):

| Value | Effect |
|---|---|
| `off` (default) | as before: no check, nothing counted, the discovery announces nothing |
| `observe` | attestations are checked and counted under Admin → System → Stud.App → Statistics, nothing is refused. Valid keys are bound to the devices; devices connected before add their key at their next refresh |
| `enforce` | pairing, browser sign-in and refresh only with a valid attestation |

**Recommendation:** run `observe` for at least four weeks and look at the table "App check"
of the statistics first. Under `enforce` these are refused:

- app versions without the check: pairing and sign-in with `app_connect_attestation_required`
  ("Please update Stud.App."), devices connected before at their next refresh unless they
  added a key under `observe`. They have to connect anew;
- own builds and builds from other sources, such as F-Droid, since they are signed
  differently, and development builds: `app_connect_attestation_invalid` ("This app or device
  cannot prove that it is Stud.App.");
- devices without suitable security hardware, and Android keys Google revoked.

Devices with an unlocked bootloader are admitted and only counted
(`/app-connect/attestation/boot/…`). Custom ROMs and rooted devices are not specifically
covered; whoever manipulates their own device can fool themselves.

**Strictness on Android:** older Android devices have a key from the factory; newer ones get
theirs from Google's remote key provisioning (RKP), with certificates valid for two months
at most. Factory keys of some models have become public. The plugin accepts both, factory
keys only with a revocation list at most seven days old; otherwise the attestation counts
as `outdated` and is refused under `enforce`. The statistics page warns then.
`APP_CONNECT_APP_ATTESTATION_ANDROID_RKP_ONLY` admits RKP keys only. That refuses many
genuine older devices as well; switch it on only once the statistics show hardly any
factory chains (`factory`).

**Statistics:** the table "App check" counts per check point (`pairing`, `code`, `refresh`),
result (`valid`, `missing`, `invalid`, `revoked`, `outdated`), kind of chain (`apple`, `rkp`,
`factory`, `none`) and platform, anonymously.

### Statistics and blocking

Under Admin → System → **Stud.App** root finds three pages. A notice there says when the
OAuth2 keys or the support address are missing.

**Statistics:** the plugin counts the app's requests at the JSON:API. A request counts as
the app's when it carries a valid access token of the app, to the core or to the plugin,
and any request to the plugin's own routes (`app-connect/…`), which only the app calls.
Requests of other applications and of the browser are not counted. Counting happens after
the response, per day and anonymously: by method, the route as the JSON:API knows it (such
as `/v1/courses/{id}/memberships`, never the address with ids), status of the response and
platform (iOS, Android or without device) and reason. The reason is the error code of the
plugin, such as `app-connect-feature-off`; core routes have none. It decides whether a request
is sorted as ok, correctly refused, an error or unclear. Person, device and token are not stored; of the
device only the platform remains.

The page shows the totals by kind, by status and per day for 7, 30, 90 or 365 days, as
far as the retention period reaches, or for the whole period, and how many devices per platform are connected right
now and were newly paired in the period. For long periods, devices that were removed or not
used for a long time may be missing from the second number, because their rows are deleted. "Als CSV exportieren" in the sidebar returns the stored rows of the period for your
own analyses: per day, method, route, status, reason and platform the number of requests, as UTF-8
with semicolons like Stud.IP's other exports. `APP_CONNECT_STATISTICS_RETENTION_DAYS` sets how long the statistics are kept (90
days by default, at most 3650); 0 switches counting off, and the next cleanup deletes what
was counted. Each counted request costs one short database read and, after the response has
been sent, one short write.

**Error log:** requests that are probably a problem are also listed one by one in the error
log: server errors (5xx) of the core or the plugin, and requests the plugin refused because
the app sent something wrong. An entry names the time, method, route, status, reason, short
cause, platform, the versions of the app, Stud.IP and the plugin, and a random reference. The
app sends its version in the header `X-App-Version`.

- For errors of the plugin, the app shows the reference. When a person reports it, the search
  field in the sidebar finds the entry.
- For each entry the plugin writes one line to PHP's error log:
  `app-connect error [reference] status method route`. For an error of the core it stands next
  to the core's stack trace.
- Errors of the same kind (same status and reason) enter the log at most 50 times per hour; the
  statistics count all of them.
- The log is kept as long as the statistics. With `APP_CONNECT_STATISTICS_RETENTION_DAYS` = 0
  nothing is logged.

An entry contains no person, device, token or IP address. By its time or reference, however, it
can be matched with the logs of your web server, which may contain an IP address, and by a
reported reference with the person who reports it. The plugin does not delete the line in PHP's
log; it follows the retention of your server logs.

**Blocked people:** root can block a person for the app: on this page with the person
search, or under Admin → Benutzer → "Person verwalten" in the sidebar ("Für die Stud.App
sperren"). The block

- disconnects all of the person's devices at once and revokes their app tokens, also
  those without a device, and discards an open QR code;
- prevents connecting again by QR code or by signing in through the browser, refreshing
  tokens and the web login from the app;
- refuses any request with an app token of this person at the JSON:API with `403` and the
  code `app-connect-access-blocked`, and revokes the token.

Stud.IP in the browser stays open to the person; to close that as well, use the core's
account lock. On "Stud.App Verbindung" the person sees a notice instead of the QR code.
The block is lifted in the list or in the sidebar of "Person verwalten" ("Stud.App-Sperre
aufheben"); the person then connects the app again. Blocking and lifting are recorded in
the event log.

### Troubleshooting

#### "Das OAuth2-Setup dieser Stud.IP-Installation ist fehlerhaft"

**What happens:** The app cannot connect. When signing in from the app, Stud.IP shows this
message ("The OAuth2 setup of this Stud.IP installation is faulty"). The plugin does not let
you switch the app connection on, or Admin → System → Stud.App shows a notice that the
app cannot sign in.

**Cause:** When the app signs in, Stud.IP issues it an access token and signs it with a
secret key. These keys are three files in `config/oauth2/` of the Stud.IP directory:
`private.key`, `public.key` and `encryption_key.php`. Stud.IP does not ship them and does
not create them by itself; they are created once on the server during setup. If they are
missing or the web server cannot read them, Stud.IP issues no tokens. This affects every
application that signs in to Stud.IP via OAuth2, not only the Stud.App. The keys cannot be
created through the web interface, not even by adding a client in the core's OAuth2
administration.

**Checking:** Admin → System → OAuth2 shows for each key whether the file exists, is
readable and has the right permissions. All three need green checkmarks.

**Fixing:** This is up to whoever runs the server. They:

1. create the keys with the Stud.IP console command `oauth2:keys` in the Stud.IP
   directory, as a user allowed to write to `config/oauth2/`;
2. make sure the web server can read the three files. The command creates them with mode
   `0660`, so they must belong to the group the web server runs as;
3. check under Admin → System → OAuth2 that all checkmarks are green.

Afterwards the app connection can be switched on and the app connected. No restart and no
reinstall of the plugin is needed.

**Once, with two notes:** The keys stay valid as long as the files exist.

- Keep the folder `config/oauth2/` across Stud.IP updates and moves. Stud.IP's version
  control deliberately does not track these files; replacing the installation with a
  fresh copy loses them.
- Do not create existing keys anew (option `--force`): new keys invalidate every existing
  sign-in, and everyone would have to connect their app again.

### API endpoints of the plugin

All routes live below `/jsonapi.php/v1/`. Errors are JSON:API error documents with an
application code (`errors[0].code`); the token and revocation endpoints answer OAuth2
errors (`invalid_grant`, `invalid_client`, …) as RFC 6749 describes. Every route answers
`404 app-connect-disabled` while `APP_CONNECT_ENABLED` is off.

| Route | Sign-in | What it does |
|---|---|---|
| `GET app-connect/discovery` | none | Public instance data the apps start with: name, addresses, OAuth2 client id and endpoints, enabled features, and (if you set them) branding, links, mensa source. Built from a fixed list of fields; never contains secrets. `ETag`/`304`, cacheable for 5 minutes. The server keeps it in the Stud.IP cache for a minute; changes in the section "Stud.App" and to the logo apply at once, others (such as language or Courseware) within that minute. Schema: [`contract/discovery.schema.json`](../../contract/discovery.schema.json) |
| `GET app-connect/logo` | none | The copy of the logo (see [Logo](#logo-1)) with the checked `Content-Type`, `ETag`/`304`, cacheable for a day; `404 app-connect-no-logo` without a valid copy. Announced in the discovery as `branding.logoUrl` |
| `POST app-connect/token` | none (app client id) | Token endpoint of the app client: `authorization_code` (browser sign-in with PKCE), `refresh_token` (keeps the device binding) and the pairing grant (QR code, `urn:studip:app-connect:pairing`). Other clients are refused. When the account may not use the app, the OAuth2 error names the reason in `app_connect_code`. Failed pairing attempts are rate limited (`429 slow_down`). With the [app check](#app-check) on, pairing, code exchange and refresh carry the attestation; the code exchange also takes the device data of a pairing and then connects the device at once |
| `POST app-connect/attestation/challenge` | none | one-time challenge for the app check, valid for 300 seconds. `201`; `404 app-connect-attestation-off` while it is off; at most 300 per address in 10 minutes and 3000 per minute overall (`429`, `Retry-After`). In the discovery as `attestation.challengeEndpoint`. [`contract/attestation.md`](../../contract/attestation.md) |
| `POST app-connect/revoke` | none (app client id) | Revocation per RFC 7009 when someone signs out in the app: `token` (refresh or access token) and `client_id`. Revokes the token, the other token of its pair and the bound device. Answers `200` for unknown, expired or foreign tokens as well, so it cannot be used to test tokens. At most 300 requests per address in 10 minutes and 1200 per minute overall (`503`, `Retry-After`). Announced in the discovery as `oauth2.revocationEndpoint`. [`contract/token-revocation.md`](../../contract/token-revocation.md) |
| `POST app-connect/devices` | app token | Registers the device after a browser sign-in and sends the connection mail. `201`; `409 app-connect-already-registered` when the sign-in is bound already; `403 app-connect-attestation-required` under `enforce` when the sign-in has no checked app attestation; `401`/`403` for other tokens. Without a registration the sign-in cannot be refreshed: it ends after an hour at most, and the person gets the mail "App sign-in ended". The web login and the calendar key come only after the registration (`403 app-connect-device-required`) |
| `GET app-connect/course-dates/places?filter[ids]=…` | app token | Where up to 50 course dates take place: booked rooms with coordinates (room, building or site) and the room finder link, else the free-text room. Dates the person may not see are left out. Feature `eventPlaces`. [`contract/course-date-places.md`](../../contract/course-date-places.md) |
| `GET app-connect/user-language` | app token | The language the person uses Stud.IP in (profile, else the site default). Feature `userLanguage`. [`contract/user-language.md`](../../contract/user-language.md) |
| `GET app-connect/user-events?filter[timestamp]=…` | app token | The person's calendar for two weeks as the web calendar shows it: personal entries, dates of courses shown in the calendar and cancelled dates, each course date with the person's colour group of the course (`color`, 0–8). Same resource shapes as the core route `users/{id}/events`. Feature `userEvents`. [`contract/user-events.md`](../../contract/user-events.md) |
| `POST app-connect/web-login` | app token | One-time link for the web login (above). `429` after 10 links in 5 minutes. [`contract/web-login.md`](../../contract/web-login.md) |
| `GET`/`DELETE app-connect/me/ical-key` | app token | The person's calendar key and the `webcal://` address; the first call creates a key (at most five an hour, otherwise `429`), `DELETE` resets it and stops every subscription built on it. `401`/`403` for other sign-ins. Feature `icalKey`. [`contract/ical-key.md`](../../contract/ical-key.md) |

Pages of the plugin (`plugins.php/appconnect/…`):

| Page | Sign-in | What it does |
|---|---|---|
| `connect` | `autor` and up | "Stud.App connection": QR code, device list, removing devices |
| `logo` | `root` | logo of the app: state, fetching again, uploading, removing; a dialog from the sidebar of the configuration |
| `manage` | `root` | Admin → System → Stud.App: statistics, error log, blocked people |
| `get` | none | "Get the app": store links and "Open in the app"; the pairing code stays in the URL fragment |
| `web/enter`, `web/redeem`, `web/confirm` | none | web login from the app |

The features a route belongs to are announced in the discovery; the apps use a route only
when its feature is announced. The feature list decides what the app shows; it is not
access control: the core's JSON:API routes stay reachable for signed-in users regardless.

### What the apps use from the Stud.IP core

Everything else comes from the core's JSON:API with the person's OAuth2 token, without
changes to the core: courses, semesters, course memberships (including the colour group,
attribute `group`; the apps may change it with `PATCH course-memberships/{id}`), course
dates (`courses/{id}/events`) and the personal calendar, schedule entries, folders and
files (download via `file-refs/{id}/content`), news, messages, Blubber, Courseware, and
user and course pictures (`meta.avatar`).

With `display_errors` on, PHP warnings of the core route `file-refs/{id}/content` end up in
the downloaded file. Keep `display_errors` off in production.

### Retention

A cronjob "app-connect: cleanup" (German: "app-connect: Aufräumen"; registered and switched
on by the plugin, daily at 03:17; Admin → System → Cronjobs) deletes

- pairing codes a day after they expired,
- web login links a day after they were issued,
- device rows a month after the device's refresh token expired: removed devices as well
  as devices that were not used again,
- days of the statistics and entries of the error log after
  `APP_CONNECT_STATISTICS_RETENTION_DAYS` (90 days by default).

The same job fetches the logo again (see [Logo](#logo-1)). With the app check on, it
downloads Google's revocation list and deletes expired challenges and attestations no device
took up.

When an account is deleted, its devices, codes, web login links and a block are removed at
once. The Stud.IP personal data view and export (user administration →
actions → "Anzeige Personendaten" / "Export Personendaten als CSV") contain a person's
devices, pairing codes and web login links with their times and the ids of the related
tokens, without the hashes of codes and links, plus a block. The statistics and the
error log hold no identifier of a person.
Event log entries about web logins, the calendar key and blocks are deleted by the core
after 90 days; the other entries of the plugin follow your event log settings.

| Data | Where | Form |
|---|---|---|
| pairing codes | `app_connect_pairing_codes` | SHA-256 hash, person, device id, version of the confirmed notice, times |
| devices | `app_connect_devices` | device name chosen in the app, platform, how it was connected, ids of the OAuth2 tokens (not the tokens), times; with the app check the app's public key, on iOS its key id and counter, kind of chain, time of the attestation; deleted with the device and part of the data export |
| challenges of the app check | `app_connect_attestation_challenges` | SHA-256 hash, expiry (5 minutes), time of use; no personal data |
| attestations before registration | `app_connect_pending_attestations` | id of the access token, public key and kind of chain until the app registers its device, one hour at most |
| Google's revocation list | `app_connect_settings` | serial numbers of revoked Android attestation keys and time of the fetch; no personal data |
| web login links | `app_connect_web_login_tickets` | SHA-256 hash, person, page to open, token/device reference, times |
| calendar key | the person's configuration (core, `IcalExport`) | as the core keeps it; the plugin creates or deletes it, a count of new keys stays in `app_connect_counters` for an hour |
| logo | `app_connect_logo` | one row: address or the marker `upload`, picture (PNG, JPEG or WebP, at most 512 KB), SHA-256, times of the fetch or upload and the last attempt, reason of a refusal; no personal data. Deleted when `APP_CONNECT_LOGO_URL` is emptied and no logo is uploaded, when root removes the uploaded logo, or when the plugin is uninstalled |
| settings | `config` (section "Stud.App"), `app_connect_settings` | your settings, client id, recorded address, random key for the limit counters |
| failed pairing attempts | `app_connect_counters` | counter per address, 10 minutes |
| refused token refreshes and code exchanges | `app_connect_counters` | counter per address, 10 minutes |
| requested challenges of the app check | `app_connect_counters` | counter per address, 10 minutes |
| token revocations | `app_connect_counters` | counter per address, 10 minutes |
| used-up refresh tokens | `app_connect_replaced_tokens` | id of the token (not the token), device row, time, whether the new tokens were used; one month |
| statistics of the app's requests | `app_connect_usage` | day, method, route, status, reason, platform, count; no person, no device, no token |
| error log | `app_connect_errors` | time, method, route, status, reason, cause, platform, versions of the app, Stud.IP and the plugin, reference; no person, no device, no token, no IP address |
| blocked people | `app_connect_blocked_users` | person, who blocked, time; until root lifts the block or the account is deleted |

The counters live in the database, so concurrent requests are all counted and every web
server sees the same values; the cleanup cronjob deletes expired ones. They hold no IP
addresses. In place of the address they hold an
HMAC-SHA256 with the installation's key, shortened to 128 bits; without that key the address
cannot be recovered, not even by trying every IPv4 address. The key is created on the first
request and lives only in `app_connect_settings`.

### Event log

Switching on and off, creating or reusing the client, changing settings, web logins
(requested, signed in, refused), creating or resetting the calendar key, and blocking or
unblocking a person for the app are recorded in the Stud.IP event log (actions
`APPCONNECT_*`), with the person, never the link or the key. A change of the app check's
mode names the new value (`APP_CONNECT_APP_ATTESTATION=enforce`).

### Privacy paragraph for your policy

Using the app is processing by **your university**, not by the app's publisher. Add a
paragraph to your privacy policy; replace the placeholders, drop the paragraphs in square
brackets whose feature is off on your instance, and have the text reviewed. The German
section above carries the wording for a German policy; this is the same text in English.
`{{STATISTICS-RETENTION}}` is the value of `APP_CONNECT_STATISTICS_RETENTION_DAYS`.
`{{SUPPORT-ADDRESS}}` is the value of `APP_CONNECT_SUPPORT_EMAIL`; if it is empty, reports
go to support@studapp2.de, and the sentence then only reads "It goes to support@studapp2.de
(the Stud.App project)."

```markdown
### Using the Stud.App app

You can also use Stud.IP through the app Stud.App for iOS and Android. The app fetches your
content (courses, files, messages and so on) from our Stud.IP instance only. You sign in on
our sign-in page in your device's browser or with a QR code from your Stud.IP profile; the
app never receives your password but an access token, which is stored on your device. When
you sign out in the app, the app revokes the token with us. For every connected device we
store the device name, the platform, when it was connected and when it was last used [and
the app's public key]; you
see and remove your devices in your profile under "Stud.App Verbindung" and receive an
e-mail after every new connection. Content shown in the app is cached on your device. The
app's publisher receives only messages you send them yourself (see "Reporting content").

To set itself up, the app fetches public information about our instance without signing in
(name, addresses, colours, logo, links, available features). As with every page request, we
process your IP address in the server logs ({{SERVER-LOG-RETENTION}}).

Links in the app (for example to the library or the university website) open in your
browser; the privacy policies of their providers apply to those pages.

[If the web login is switched on:] When you open a page of our Stud.IP web interface from
the app, a one-time link (valid for 60 seconds) signs you in there in the browser after you
confirm. We record requesting and redeeming such links, and refused redemptions, with your
user id in the Stud.IP event log and delete these entries after 90 days.

[If the app check is switched on:] So that only the genuine Stud.App can connect to your
account, the app proves when connecting and whenever it renews its access that it comes
unmodified from its publisher. To do so, it creates a key in your device's security
hardware. We store the public part of this key with your connected device; it is deleted
together with the device. On iPhones the app has Apple confirm the key once. Apple learns
that Stud.App created a key on this device, but neither your account nor our university
nor any content. On Android devices the device confirms the key itself, without
contacting Google. We do not send any data to Apple or Google for this; we only download
a public revocation list from Google at regular intervals, unrelated to any person.

[If a canteen is set up through OpenMensa:] The app fetches the canteen menu directly from
OpenMensa (openmensa.org). OpenMensa receives your IP address and the id of the chosen
canteen, but nothing about you or your Stud.IP account.

[If the calendar key is switched on:] When you set up a calendar subscription in the app,
Stud.IP creates a personal key for it. Your calendar app uses it to fetch your events
directly from us, even after you sign out of the app; we process your IP address in the
server logs when it does. You can reset the key in the app, which ends every subscription
built on it. We record creating and resetting the key in the event log and delete these
entries after 90 days.

[If the statistics of app requests are switched on:] For operating the service we count
anonymously how often the app calls which interface of our instance, per day and by
platform (iOS, Android). We store neither your person nor your device nor the content of
the requests; we delete the numbers after {{STATISTICS-RETENTION}} days. When a request fails
because of an error, we record the time, interface, kind of error, platform, app version and a
random reference for troubleshooting, without your person or your device. The app may show you
the reference; if you report the error with it, we can match the entry with your report. We
delete these entries after the same period. A line with the reference is also in the server
logs ({{SERVER-LOG-RETENTION}}).

We can block an account's access to the app, for example in case of misuse. We then
disconnect the connected devices, and the app cannot be connected again until we lift the
block; Stud.IP in the browser remains usable. We record blocking and lifting in the event
log and delete these entries after 90 days.

Reporting content: when you report content in the app (for example a message or a Blubber
post), the app prepares an e-mail in your mail program. It goes to {{SUPPORT-ADDRESS}} or,
if no support address is set, to support@studapp2.de (the Stud.App project). The prepared
message contains only the kind and the ids of the content and the time, not the content
itself. When you send it, the recipient receives your sender details, as with any e-mail,
and anything you add (for example the reason for the report). Feedback about barriers in the app goes
to support@studapp2.de the same way.

[Only when Matomo is set up. There is no setting for it, see `docs/dev/README.md`:] If you agree to usage statistics in the app, the app
sends pseudonymous usage events (for example sections opened, app version, platform) to our
Matomo instance. The legal basis is your consent (Art. 6(1)(a) GDPR, § 25(1) TDDDG). You can
withdraw it in the app at any time.

The legal basis for using the app is {{LEGAL-BASIS}}.
```

### License notice

The help bar ("Hilfe") of "Stud.App connection" and "Get the app" briefly explains the page
and, small and set apart at the end, shows the legal notice: "app-connect was developed by
Bodo Steffen (© 2026)", the license (GPL-3.0-or-later with the additional terms in
`SUPPLEMENTAL-TERMS.txt`), the right to convey, the absence of warranty and a link to the
license. The core shows the help bar from the status "autor" on, so visitors who open "Get
the app" without signing in see the notice at the end of the page. The additional terms
require these notices to keep the attribution and the license notice; a modified version may
reword them, show them elsewhere and must be marked as modified. The plugin directory
contains `LICENSE` and `SUPPLEMENTAL-TERMS.txt`.
