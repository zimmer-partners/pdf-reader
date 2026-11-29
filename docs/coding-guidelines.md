# Coding Guidelines

Ziel: Der Code ist leicht lesbar, sicher, wartbar und nachvollziehbar entstanden. Man versteht auch ausserhalb des Umfelds, was eine Funktion tut.

## Geltung

- Die Regeln gelten für **neuen und geänderten Code**. Wer bestehenden Code anfasst, bringt die angefasste Funktion auf den Stand dieser Regeln, als eigenen `Refactor:`-Commit getrennt von der inhaltlichen Änderung. Gezielte Umbenennungen im grossen Stil folgen dem Vorgehen in C2.
- Ein Refactoring **ändert das Verhalten nie**. Zeigt sich dabei ein Verstoss, der das Verhalten betrifft (z. B. gegen A4 oder A12), wird er in einem eigenen `Fix:`-Commit behoben.
- Mitgelieferter Fremdcode (Vendoring, siehe A14) ist von diesen Regeln und vom Linter ausgenommen und wird nie von Hand geändert.
- Die Regeln sind sprachunabhängig, ausser in Teil B.
- Die Regeln sind nummeriert (A1, A2, …), damit man sie in Reviews und Commits referenzieren kann. Nummern bleiben stabil. Entfällt eine Regel, wird ihre Nummer nicht neu vergeben.

Gliederung:

- **Teil A** enthält allgemeine, sprachunabhängige Regeln.
- **Teil B** enthält Ergänzungen für einzelne Sprachen und Technologien.
- **Teil C** beschreibt den Prozess (Versionierung, Refactoring, Commits).

## Teil A: Allgemeine Regeln

### A1. Namen

Gilt für alle Namen: Funktionen, Methoden, Variablen, Felder, Parameter und Konstanten. Bei kurzen privaten Hilfsfunktionen genügt ein Name, der im Kontext klar ist.

- Ein Funktionsname besteht aus **Verb, Objekt und Bedingung oder Bezug**. Normalfall: `loadUserByEmail`. Mit Bedingung: `retryWithFreshTokenIfDeveloperTokenExpired`.
- Der Name nennt, **was die Funktion bewirkt**. Je ein Beispiel:
  - eine zurückgegebene neue Liste: `buildSortedCopyOfTracks`,
  - einen Seiteneffekt wie Banner oder Log: `logFailedLoginAttempt`,
  - die Bedingung, unter der nichts passiert: `saveDraftUnlessUnchanged`,
  - dass sie Überlappungen sucht oder bearbeitet: `mergeOverlappingTimeRanges`.
- Keine Allerweltsverben ohne Objekt und Bezug: `handle`, `process`, `manage`, `do`, `run`, `request`, `reconcile`. Dasselbe gilt für unspezifische Namen wie `data`, `info`, `item`, `result`, `util`. Kein Fachjargon, den man aus dem Umfeld erraten muss.
- Länge: Es gibt **kein hartes Längenlimit**. Ein Name darf so lang sein, wie er sein muss. Als Richtwert gilt: Braucht ein Name ohne die Bedingung mehr als etwa fünf Wörter, prüfe, ob die Funktion zu viel tut, und teile sie auf, statt den Namen zu kürzen. Ist die Funktion einheitlich, bleibt der lange Name.
- Ein Name mit `And` ist ein Signal, dass die Funktion zwei Dinge tut und aufgeteilt werden sollte (siehe A6).
- Wahrheitswerte (Funktionen, Variablen und Felder) beginnen mit `is`, `has`, `can` oder `should` (`isBusy`, `hasNext`, `canEdit`, `shouldRetry`).
- Parameter, Felder und Konstanten tragen ihre Rolle und, wo es eine gibt, ihre Einheit (`sizeInPixels`, `timeoutInSeconds`, `urlTemplate`, `knownTracks`).
- Ein Wrapper (eine Funktion, die nur eine andere aufruft oder anpasst) trägt denselben Namen wie die aufgerufene Funktion oder einen Namen, der seine eigene Aufgabe vollständig nennt.

### A2. Abkürzungen ausschreiben

- Abkürzungen werden ausgeschrieben, ausser sie sind allgemein bekannt (`id`, `url`, `html`, `http`).
- Beispiele: `event` anstatt `e`, `error` anstatt `err`, `message` anstatt `msg`.
- `el` und `idx` werden beschreibende Namen (`audioElement`, `index`).
- `s` und `ms` bei Zeiten werden `seconds` und `milliseconds`.
- Ausnahmen: Schleifenzähler (`i`, `j`), mathematische Koordinaten (`x`, `y`) und Parameter in kurzen Lambdas, wenn der Kontext eindeutig ist (`items.map(x => x.id)`).

### A3. Dichte Ausdrücke auflösen

- Ein einzelner, kurzer bedingter Ausdruck (Ternary) bleibt.
- Verschachtelte bedingte Ausdrücke und Ketten aus Null-Coalescing und Optional-Chaining werden zu **benannten Konstanten davor**. Als Schwelle gilt: ab zwei Operatoren oder wenn der Ausdruck nicht mehr in eine Zeile passt.

### A4. Fehlerbehandlung

- Ein Fehler wird **behandelt, weitergegeben oder protokolliert**. Er wird nie unbemerkt verschluckt.
- Gefangen werden bestimmte Fehlerarten, nicht pauschal alle.
- Verworfen wird ein Fehler nur bewusst. Ein kurzer Kommentar nennt den Grund (Sprache siehe A9). Das gilt für jede Form des Verwerfens: ein leerer Block (`catch`, `except`, `rescue`) oder ein ignorierter Fehlerwert.
- Fehler, die Datenverlust oder die Sicherheit betreffen, werden nie verworfen.
- Ungültige Zustände werden früh erkannt und gemeldet (fail fast), nicht stillschweigend weitergereicht.
- Fehlermeldungen für Benutzer:innen sagen, was passiert ist und was man tun kann. Sie verraten keine internen Details (Pfade, Stack-Traces, Abfragen). Diese stehen im Log (siehe A15).

### A5. Magische Zahlen und Texte

- Werte mit eigener Bedeutung (Zeiten, Schwellen, Pixelmasse) werden zu **benannten Konstanten**. Eine Konstante steht im kleinsten sinnvollen Geltungsbereich, bei Mehrfachverwendung in einer Datei am Dateianfang, bei Verwendung in mehreren Dateien in einem gemeinsamen Modul.
- Selbsterklärende Werte (`0`, `1`, `100` bei Prozent) sind ausgenommen.
- Die Einheit steht im Namen (`REQUEST_TIMEOUT_IN_SECONDS`). Ein Kommentar ist dann nur nötig, wenn der Wert selbst erklärt werden muss.
- Interne Text-Werte wie Status, Typen oder Rollen (`'pending'`, `'admin'`) werden zu Konstanten oder Aufzählungen (Enums), damit Tippfehler auffallen.
- Sichtbare Texte stehen in der Oberfläche (Templates), nicht in der Logik.
- Ist das Projekt mehrsprachig oder soll es das werden, werden sichtbare Texte von Anfang an zentral verwaltet (i18n). Sonst bleiben sie an ihrem Ort und werden erst bei Bedarf ausgelagert.
- Ein Refactoring nach diesen Regeln verschiebt Texte nie nebenbei.

### A6. Funktionsgrösse und Verantwortung

- Eine Funktion tut **eine Sache** auf einer Abstraktionsebene.
- Richtwerte: höchstens etwa 30 Zeilen, höchstens drei Verschachtelungsebenen, höchstens etwa vier Parameter. Wird ein Richtwert überschritten, braucht es einen guten Grund.
- Frühe Rückkehr (Guard Clauses) statt tiefer Verschachtelung.
- Eine Funktion ist entweder eine Abfrage (liefert einen Wert) oder ein Befehl (bewirkt etwas), nicht beides ohne einen Namen, der beides nennt.

### A7. Duplikate und Abstraktion

- Gleiche Logik an drei Stellen wird zu einer gemeinsamen Funktion.
- Ausnahme: Sicherheits- und Validierungslogik wird schon ab der zweiten Stelle zentralisiert, weil auseinanderlaufende Kopien Lücken öffnen.
- Zwei ähnliche Stellen werden sonst nicht vorzeitig abstrahiert. Man wartet, bis das Muster klar ist.
- Keine Abstraktion «auf Vorrat» für Fälle, die es nicht gibt.
- Duplikate in Tests sind erlaubt, wenn sie die Lesbarkeit erhöhen.

### A8. Konfiguration

- Code und Konfiguration sind getrennt. Hostnamen, Pfade, Schlüssel und umgebungsabhängige Schwellen stehen nicht im Code.
- Es gibt sinnvolle Vorgaben (Defaults). Fehlt ein Pflichtwert, bricht der Start mit einer klaren Fehlermeldung ab.
- Eine Vorlage der Konfiguration ohne echte Werte (z. B. `config.example`) liegt im Repository.
- Geheimnisse (Passwörter, Tokens, Schlüssel) gehören nie ins Repository (siehe A12).

### A9. Sprache und Kommentare

- Code ist Englisch: Namen, Kommentare, Commit-Nachrichten zum Code, Skripte, Tests, Routen und Branch-Namen. So ist der Code für jede Person im Team und für Werkzeuge verständlich. Die Sprache der Oberfläche und der Inhalte legt das Projekt fest.
- Die Kommentardichte richtet sich nach der Umgebung: kein Kommentar, wo der Name schon alles sagt.
- Kommentare erklären das **Warum**, nicht das Was.
- Kein auskommentierter Code. Die Versionskontrolle bewahrt ihn auf.
- `TODO` und ähnliche Marker verweisen auf einen Grund oder ein Ticket.

### A10. Formatierung

- Formatierung wird **von einem Formatierer und einem Linter** festgelegt und geprüft, nicht von Hand ausgehandelt.
- Pro Sprache gibt es je einen Formatierer und einen Linter, beide mit eingechecktem Regelwerk im Repository.
- Grundlegendes für alle Dateien (Zeichensatz UTF-8, Zeilenende LF, Zeilenumbruch am Dateiende, Einrückung) legt eine `.editorconfig` fest.
- Formatierung und inhaltliche Änderungen gehören in getrennte Commits.
- Der Code ist frei von Linter-Warnungen, oder jede verbleibende Warnung ist einzeln begründet.

### A11. Tests

- Neue Funktionen kommen mit Tests. Ein Bugfix beginnt mit einem Test, der den Fehler reproduziert (Regressionstest).
- Tests prüfen **Verhalten**, nicht Implementierungsdetails. Sie überstehen ein Refactoring.
- Ein Test hat einen Namen, der das erwartete Verhalten beschreibt (z. B. `rejectsUploadWithPathTraversal`), und prüft einen Sachverhalt.
- Tests sind unabhängig voneinander und beliebig wiederholbar: kein gemeinsamer Zustand, keine feste Reihenfolge.
- Tests sind deterministisch: keine Abhängigkeit von Uhrzeit, Zufall oder Netzwerk. Zeit und Zufall werden von aussen übergeben.
- Unit-Tests verwenden keine echten externen Dienste. Integrationstests sind als solche gekennzeichnet und getrennt ausführbar.
- Fehlerfälle, Grenzwerte und Berechtigungen werden mindestens so gründlich getestet wie der Normalfall.
- Testdaten sind künstlich. Echte personenbezogene Daten gehören nie in Tests oder Fixtures (siehe A13).
- Alle Tests laufen vor jedem Merge in einen gemeinsamen Zweig. Fehlschlagende Tests werden nie auskommentiert oder übersprungen, um grün zu werden.

### A12. Sicherheit

Die Regeln sind unabhängig von Sprache und Fachgebiet. Mit «(Web)» markierte Regeln gelten für Webanwendungen.

- **Eingaben sind nicht vertrauenswürdig.** Alles von aussen (Formulare, Dateien, Header, URL, Umgebung, Daten anderer Systeme) wird am Rand validiert: Typ, Länge, Format, erlaubte Werte. Erlaubt wird, was bekannt ist (Allowlist), nicht verboten, was bekannt schlecht ist.
- **Ausgaben werden passend zum Ziel kodiert** (HTML, URL, SQL, Shell, Dateiname), und zwar am Ort der Ausgabe. Befehle und Abfragen werden nie durch Zusammensetzen von Text mit Eingaben gebaut, sondern über parametrisierte Schnittstellen.
- **Dateipfade und Uploads:** Pfade aus Eingaben werden normalisiert und gegen ein erlaubtes Basisverzeichnis geprüft. Dateityp, Grösse und Name werden serverseitig geprüft. Hochgeladene Inhalte werden nie ausgeführt.
- **Authentifizierung und Berechtigung** werden serverseitig bei jedem Zugriff geprüft, nicht nur in der Oberfläche. Standard ist «verweigern».
- **Anmeldeversuche** und andere teure oder missbrauchbare Aktionen sind begrenzt (Rate Limiting).
- **Passwörter** werden nur mit einem dafür vorgesehenen, langsamen Verfahren gehasht (nie selbst gebaut, nie im Klartext gespeichert oder protokolliert).
- **Tokens und Prüfsummen** werden in konstanter Zeit verglichen.
- **Sitzungen und Formulare (Web)** sind gegen Fälschung geschützt (z. B. Token, sichere Cookie-Attribute).
- **Sicherheits-Header (Web)** sind gesetzt, insbesondere eine strenge Content Security Policy (siehe B2).
- **Geheimnisse** stehen nie im Repository, in Logs oder in Fehlermeldungen. Wurde eines versehentlich committet, gilt es als kompromittiert und wird erneuert.
- **Sicherheitsrelevante Ereignisse** (Anmeldung, Fehlversuche, Rechteänderungen, Löschungen) werden protokolliert, mit pseudonymen Kennungen (siehe A13, A15).
- **Abhängigkeiten** werden aktuell gehalten (siehe A14).
- **Prinzip der minimalen Rechte:** Prozesse, Konten und Schlüssel haben nur die nötigen Rechte.
- **Sicher scheitern:** Schlägt eine Sicherheitsprüfung fehl oder wirft sie einen Fehler, wird verweigert, nicht erlaubt.

### A13. Datenschutz

Die Regeln sind unabhängig vom Fachgebiet.

- **Datensparsamkeit:** Es werden nur Daten erhoben und gespeichert, die gebraucht werden, und nur so lange wie nötig.
- **Klassifizierung:** Es ist klar, welche Daten personenbezogen oder besonders schützenswert sind. Massgebend ist das anwendbare Recht, in der Schweiz Art. 5 lit. c DSG (z. B. Gesundheit, ethnische Herkunft, Massnahmen der sozialen Hilfe), in der EU Art. 9 DSGVO.
- **Logs** nennen Personen nur über pseudonyme Kennungen (z. B. Konto-ID), nie über Name, E-Mail-Adresse oder Inhalte von Nachrichten, Dokumenten oder Formularen. Logs haben eine begrenzte Aufbewahrungsdauer (siehe A15).
- **Testdaten und Beispiele** sind künstlich, in Code, Tests, Dokumentation und Fehlermeldungen.
- **Weitergabe** an Dritte (externe Dienste, Analytics, Bibliotheken mit Netzwerkzugriff) erfolgt nur bewusst und dokumentiert. Personenbezogene Daten stehen nie in URLs, Headern oder Anfragen an Dritte ohne ausdrückliche Freigabe.
- **Löschen** heisst wirklich löschen, auch in Sicherungen und Zwischenspeichern, soweit möglich. Der Löschweg ist dokumentiert.
- **Zugriff** auf personenbezogene Daten ist auf die nötigen Personen und Rollen beschränkt und nachvollziehbar.
- **Export und Entwicklung:** Echte Daten verlassen die Produktionsumgebung nur auf ausdrückliche Entscheidung.

### A14. Abhängigkeiten

- **Aufnahme:** Eine Bibliothek kommt nur dazu, wenn sie ein echtes Problem löst, das selbst zu bauen aufwendig oder riskant wäre (z. B. Markdown-Parser, Passwort-Hashing, Kryptografie). Triviales (kleine Hilfsfunktionen) wird selbst geschrieben.
- **Prüfung vor der Aufnahme:**
  - Wird sie gepflegt (letzte Veröffentlichung, offene Sicherheitsmeldungen)?
  - Passt ihre Lizenz zum Projekt?
  - Wie gross sind Anzahl und Tiefe der Unterabhängigkeiten?
  - Hat sie Netzwerkzugriff? Dann gilt A13 (Weitergabe).
- **Versionen:** Versionen sind festgeschrieben (Lockfile im Repository). Updates werden bewusst eingespielt, nicht automatisch beim Bauen.
- **Updates:** Abhängigkeiten werden regelmässig auf Updates und bekannte Lücken geprüft, mit dem Werkzeug des Paketmanagers (z. B. `composer audit`, `npm audit`), und bei Sicherheitsmeldungen sofort aktualisiert. Die Verantwortung trägt, wer den Code pflegt. Das Projekt benennt diese Rolle.
- **Herkunft:** Nur aus offiziellen Paketquellen und mit dem gängigen Paketmanager der Sprache (z. B. Composer, npm, pip). Keine Skripte oder Bibliotheken von beliebigen URLs und kein Ausführen heruntergeladener Skripte (`curl | sh`).
- **Eingebundene Fremdteile:** Bibliotheken werden, wo möglich, mit dem Code mitgeliefert (Vendoring), damit die Umgebung sie nicht installieren muss. System-Komponenten (z. B. Laufzeit, Datenbank, Systemwerkzeuge) werden dagegen installiert, nicht eingebunden. Die gewählte Variante ist im Projekt dokumentiert.
- **Entfernen:** Ungenutzte Abhängigkeiten werden entfernt. Jede Aufnahme oder Entfernung steht mit Begründung im Änderungsprotokoll des Projekts.

### A15. Logging

- Jeder Eintrag hat einen Zeitstempel, eine Stufe und genug Kontext, um ihn einzuordnen (z. B. Vorgang, pseudonyme Kennung).
- Stufen: **Fehler** (etwas ist schiefgegangen und braucht Aufmerksamkeit), **Warnung** (ungewöhnlich, aber abgefangen), **Info** (wichtige Vorgänge). Ausführliche Diagnose-Ausgaben sind im Betrieb aus.
- Logs enthalten keine Geheimnisse und keine Inhalte (siehe A12, A13).
- Logs haben eine festgelegte Aufbewahrungsdauer und werden danach automatisch gelöscht.
- Logs liegen ausserhalb der Versionskontrolle und sind vor öffentlichem Zugriff geschützt.

### A16. Dokumentation

- Ein README sagt, wie man das Projekt aufsetzt, startet und testet.
- Grössere Entscheidungen stehen mit Begründung im Änderungsprotokoll des Projekts.
- Ändert sich das Verhalten, ändert sich die zugehörige Dokumentation im selben Commit.

## Teil B: Sprachen und Technologien

### B1. Namensstil

- Der Namensstil (`camelCase`, `snake_case`, Schreibweise von Klassen und Konstanten) folgt der Konvention der jeweiligen Sprache. Die Prinzipien aus Teil A (Aussagekraft, Einheiten, Wahrheitswerte) gelten unabhängig davon.
- Wahrheitswerte: Wo die Sprachkonvention andere Formen nahelegt (z. B. `is_`-Präfix in `snake_case`), gilt die Konvention.
- Akronyme werden wie Wörter geschrieben (`userId`, `HtmlParser`, nicht `userID`, `HTMLParser`), ausser die Sprachkonvention verlangt es anders.

### B2. HTML-Templates und Webfrontend

- DOM-IDs, CSS-Klassen, Storage-Schlüssel und Events sind selbsterklärend benannt und folgen einem einheitlichen Schema, z. B. kebab-case für CSS-Klassen (`message-list-item`), ein Projektpräfix für Storage-Schlüssel (`myapp.draftMessage`) und ein Partizip für Events (`messageDeleted`).
- Diese Namen leben ausserhalb des Codes weiter. Für ihre Umbenennung gilt C2.
- Sichtbare Texte: siehe A5.
- Keine Inline-Skripte, Inline-Event-Handler (`onclick`, `onsubmit`) oder Inline-Styles, damit eine strenge Content Security Policy greift (siehe A12).
- **Barrierefreiheit:** semantisches HTML, Beschriftungen für alle Formularfelder, Alternativtexte für Bilder, vollständige Bedienung per Tastatur und ausreichender Kontrast.

### B3. Weitere Sprachen

Pro Sprache kann ein eigener Abschnitt folgen: gewählte Formatierungs- und Lint-Werkzeuge (siehe A10), Eigenheiten bei der Fehlerbehandlung und besondere Sicherheitsfallen.

## Teil C: Prozess

### C1. Versionierung

- Das Projekt steht unter der Versionskontrolle von `git` und `git flow`. Sie dienen der Versionierung und der Dokumentation des Fortschritts. Es wird regelmässig nach `origin` gepusht.
- Binärdateien und Dateien über etwa 1 MB liegen in Git LFS. Neue Dateitypen dieser Art kommen in die LFS-Regeln.
- Branch-Namen sind Englisch (siehe A9), z. B. `feature/permanent-message-delete`.
- Änderungen an Code, Skripten, Konfiguration und Dokumentation laufen immer über einen Feature-, Bugfix- oder Hotfix-Branch (git flow) und werden von dort nach `develop` gemergt. Weitere Ausnahmen (z. B. reine Inhaltsänderungen) legt das Projekt fest.
- Eigenständige Änderungen an Dokumentation, Regeln und Instruktionen (z. B. README, Guidelines, Instruktionen für Agenten), die nicht Teil eines Features, Bugfixes oder Hotfixes sind, dürfen direkt auf `develop` committet werden (Präfix `Docs:`). Gehört Dokumentation zu einer Code-Änderung, bleibt sie in deren Branch (siehe A16). Konfiguration ist davon ausgenommen.
- Vor jeder Änderung wird geprüft, ob es ein Feature (neue Funktion), ein Bugfix (Fehler in `develop`) oder ein Hotfix (dringender Fehler in `main`) ist. Der passende Branch wird mit `git flow feature|bugfix|hotfix start` geöffnet. Im Zweifel wird nachgefragt.
- Gepushte Historie auf `develop` und `main` wird nie umgeschrieben (kein Force-Push).
- Releases laufen über git flow nach `main`. Versionsnummern folgen Semantic Versioning. Vor jedem Release-Branch wird nach der Versionsnummer gefragt und eine vorgeschlagen (nach Stand der Änderungen seit dem letzten Tag: Patch, Minor oder Major).

### C2. Vorgehen beim Umbenennen und Refactoring

- Ein Commit pro Modul oder Klasse. Reihenfolge: zuerst Module ohne Abhängigkeiten zu anderem Projektcode und ohne Seiteneffekte, dann kleine Klassen, dann grosse Klassen, der Kern zuletzt.
- Wird ein öffentlicher Name geändert, enthält derselbe Commit alle Aufrufer, auch in anderen Modulen, die Tests und die Stellen in der Dokumentation.
- **Namen, die ausserhalb des Codes weiterleben** (URLs und Routen, Storage-Schlüssel, Konfigurations- und Datenfelder, Dateiformate, Schnittstellen), werden in einem Refactoring nicht umbenannt. Ihre Umbenennung ist eine Verhaltensänderung und braucht eine Migration oder eine Übergangsphase, in der beide Namen gelten.
- Nach jeder Umbenennung wird im ganzen Repository nach dem alten Namen gesucht (z. B. mit `grep`), auch in Templates, Konfiguration, Dokumentation und Aufrufen über Text-Namen (Routen, dynamische Aufrufe).
- Alle öffentlichen Umbenennungen stehen im Änderungsprotokoll des Projekts (Alt, Neu, Klasse oder Modul). Den Ort legt das Projekt fest.

### C3. Prüfung nach Umbenennen und Refactoring

- Nach jedem Commit laufen die schnellen Prüfungen (Syntax/Linter, Verdrahtungstest, Suche nach dem alten Namen).
- Nach dem letzten Commit eines Moduls oder einer Klasse laufen die betroffenen Tests. Vor dem Merge läuft die ganze Testsuite (siehe A11).
- Dauert die ganze Testsuite nur wenige Sekunden, ist es einfacher, sie nach jedem Commit zu starten.
- Pro Modul oder Klasse werden die String-Literale vor und nach der Änderung verglichen (z. B. mit einem Skript, das sie extrahiert und die Listen gegenüberstellt). Unterschiede müssen erklärbar sein.
- Setzt ein Ausdruck Text aus Teilen zusammen, bleibt das Ergebnis Zeichen für Zeichen gleich. Ein Leerzeichen am Anfang oder Ende eines Teils, das nicht offensichtlich ist, bekommt einen Kommentar, damit es nicht als Fehler bereinigt wird.
- Ein statischer Verdrahtungstest fängt vergessene Aufrufe: Er sammelt alle aufgerufenen Namen und prüft, dass jeder eine Definition hat. Aufrufe über Text-Namen findet er nicht, für sie gilt die Suche aus C2.

### C4. Commits

- Ein Commit enthält **eine logische Änderung**.
- Commit-Nachrichten sind Englisch (siehe A9). Die Betreffzeile hat die Form `Präfix: Imperativ`, höchstens etwa 72 Zeichen, und sagt, was der Commit bewirkt (so, dass der Satz «If applied, this commit will …» passt).
  - Präfixe: `Feat:` (neue Funktion), `Fix:` (Fehlerbehebung), `Refactor:` (Umbau ohne Verhaltensänderung), `Test:`, `Docs:`, `Chore:` (Wartung, Abhängigkeiten, Werkzeuge). Weitere Präfixe legt das Projekt fest.
  - Richtig: `Fix: reject uploads outside the base directory`, `Refactor: rename idx to index in the track list`, `Docs: describe the backup procedure`.
  - Falsch: `Fixed upload bug` (Vergangenheitsform, ohne Präfix), `Upload` (sagt nicht, was passiert), `Fix: stuff` (unspezifisch, siehe A1).
- Wo es nötig ist, erklärt ein Text unter der Betreffzeile das Warum.
