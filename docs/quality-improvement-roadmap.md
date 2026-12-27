# Roadmap der Qualitätsverbesserungen

Alle Teile des Plans der Bibliothek. Stufe 1, die Tabellen-Roadmap (Teile 1 bis 7, `docs/superpowers/specs/2026-12-04-table-reading-roadmap-design.md`), ist mit Release 4.4.1 abgeschlossen; ihre Teile bringen keine Verbesserungen der Prüfung. Stufe 2 («Allgemeine Dokumente») sind die Teile 8 bis 20, die die von der Qualitätsprüfung vorgeschlagenen Verbesserungen umsetzen, und Teil 21, den der Eigentümer am 2026-12-23 eingeplant hat.

Quellen: der Bericht `docs/session-notes/2026-12-19-quality-review-report.md` (Deutsch) mit den Vorschlägen in §6, den Teilen in §7.1, den Entscheiden in §7.2 und den technischen Hinweisen pro Teil in §10. Was innerhalb eines Teils noch offen ist, steht in `docs/open-points.md`. Der Inhalt jedes Teils wird in seinem eigenen Brainstorming festgelegt.

Arbeitseinheiten ab Teil 9 heissen `<Teil><Schritt><Unterschritt>.<weitere Zergliederung>`: der Teil als Zahl, der Schritt als lateinischer Grossbuchstabe, der Unterschritt als lateinischer Kleinbuchstabe, die weitere Zergliederung als Name eines griechischen Buchstabens (`alpha`, `beta`, `gamma`, ...) nach einem Punkt, zum Beispiel `9Ab.gamma` (Regel in `CLAUDE.md`).

## Die Teile

| Teil | Name | Verbesserungen | Setzt voraus | Release | Stand |
| --- | --- | --- | --- | --- | --- |
| 1 | Grundlagen | – | – | 1.1.0 | fertig |
| 2 | Konventionen | – | 1 | 1.2.0 | fertig |
| 3 | Layoutanalyse | – | 2 | 1.3.0 | fertig |
| 4 | Seitenzahlen und Kopfzeilen | – | 3 | 2.0.0 | fertig |
| 5 | Neue Tabellenerkennung | – | 4 | 3.1.0 | fertig |
| 6 | Schema 2.0 | – | 5 | 4.0.0 | fertig |
| 7 | Kleine und dünn besetzte Tabellen | – | 6 | 4.4.1 | fertig |
| 8 | Allgemeiner Korpus und Verlustprüfung | F1, 3 | – | 4.5.0 | fertig |
| 9 | Nichts geht verloren | 1, 2 | 8 | 4.6.0 | veröffentlicht bis `9E`, dazu `9Ga` (Korpuswerkzeug parallel) und `9Gc` (`composer check` parallel, noch ohne Release); `9F` in zwei Unterschritten vor Teil 21 (entschieden 2026-12-27): `9Fa` (2026-12-27) und `9Fb` (2026-12-28) gebaut, noch ohne Release; `9Gb` ist zurückgestellt (2026-12-27) |
| 21 | Gezeichnete Tabellen und ihre Kopfzeilen | 22 | 9 | – | offen |
| 10 | Zeichen | 5 | 8 | – | offen |
| 11 | Messwerte pro Seite, Abschnitt und Dokument | F2, 14 | 8 | – | offen |
| 12 | Zeilentreuer Rückfall und Tabellen ohne Linien | F3, 13 | 11 | – | offen |
| 13 | Spalten mit Einzügen | 19 | 11 | – | offen |
| 14 | Seitenmobiliar | 6, 7 | 11 | – | offen |
| 15 | Textfluss | 8, 9, 16, 20 | 11 | – | offen |
| 16 | Überschriften und Inhaltsverzeichnis | 10, 11 | 11 | – | offen |
| 17 | Scans mit Texterkennung | 4 | 8, 12 | – | offen |
| 18 | Seitenleisten und Spalten in Teilbereichen | 12 | 11, 13 | – | offen |
| 19 | Hervorhebungen und Programmcode | 21, 15 | 15 | – | offen |
| 20 | Seitenarten, Folien, Sprachen | 18 | 11, 12 | – | offen |

Die Nummer eines Teils sagt nichts über die Reihenfolge; die gibt die Spalte «Setzt voraus». Schritt `9F` (breite Abbildungen bekommen ihren Hinweis) kommt direkt nach dem Release 4.6.0 und vor Teil 21 (entschieden 2026-12-26): Er schliesst Teil 9 ab, ist vermessen und hängt nicht von Teil 21 ab; zeigt die Messung zu seinem Beginn, dass er grösser ist als ein Schritt, entscheidet der Eigentümer, ob er hinter Teil 21 rückt. Die Messung vom 2026-12-27 zeigte das; der Eigentümer entschied am selben Tag, ihn ganz vor Teil 21 zu bauen, in den Unterschritten `9Fa` (der Platz der Bilder, die zwei breiten Diagramme) und `9Fb` (jede Abbildung nach dem, was die Seitenzeichnung zeigt). `9Fa` ist seit dem 2026-12-27 gebaut, `9Fb` seit dem 2026-12-28; das Release mit dem Vergleich auf dem Host ist der nächste Schritt. Teil 21 steht in der Tabelle unter Teil 9, weil er direkt nach ihm an der Reihe ist, vor Teil 10; seine Nummer behält er, damit kein bestehender Verweis auf die Teile 10 bis 20 falsch wird (entschieden 2026-12-23): Er braucht die getönten Flächen der Seitenzeichnung, und die Tabellen der Rechtstexte haben Vorrang. Von Schritt `9Cb` bekommt er den Begriff der Hintergrundform und ihre Rechtecke an der Region (`VectorRegion::$backgroundBoxes`); gelinierte Tabellen mit getönten Zellen werden seither als Tabellen gelesen. Weisse und sehr helle Tönungen liest die Seitenzeichnung weiterhin nicht, die muss Teil 21 selbst lesen.

## Verworfen

Formulare: keine eigene Erkennung und Umwandlung (Entscheid des Eigentümers vom 2026-12-25). Sie bleiben im Korpus und werden beobachtet: Was andere Verbesserungen an ihnen nebenbei besser oder schlechter machen, wird ausgewiesen. Daraus entsteht kein Ziel und kein eigener Schritt.

Beobachtet heisst: Der Korpusvergleich zeigt jede Änderung an den vier Formularen, die Wortmessung zählt ihre fehlenden Wörter, und die Verlustmessung führt die fünf Seiten des Stipendienformulars auf einer eigenen Zeile («observed, no target»), die nicht zu den richtigen Seiten zählt. Eine Verschlechterung an einem Formular wird in der Prüfung abgewogen wie jede andere Änderung, hält eine Änderung aber nicht allein auf.

Ein Formular, dessen Text als Grafik gilt, ist verschmerzbar: Es entsteht nichts Falsches, der fehlende Text wird gemeldet, und betroffen ist eines von 247 Dokumenten der Korpora. Die Messung und die fertig vermessene Regel stehen in `docs/session-notes/2026-12-25-part-9ca-forms-dropped.md`.

| Einheit | Was entfällt |
| --- | --- |
| Schritt `9Ca` von Teil 9 | «Die Kästen eines Formulars sind keine Grafik»: nach der Messung verworfen, nichts gebaut. Teil 9 endete mit `9Cb`; am 26.12.2026 kam `9D` dazu (ein liniertes Raster mit schmalen Spalten ist eine Texttabelle), nachdem der Blick auf 26.1326.01 im Browser die Ursache gezeigt hatte, und `9E` (die Grenzen der Regel von `9Cb` sind abgesichert) |
| Teil 20 | «Formulare zeilenweise mit getrennten Ankreuzfeldern» und die Seitenart «Formular». Der Teil hiess bis dahin «Seitenarten, Formulare, Folien, Sprachen» |
| Teil 12 | Die Einschätzung der Sicherheit für «Formularbereiche»; Tabellen und Spalten bleiben |

Schon vorher nicht geplant war ein Feldmodell für Formulare (Bericht §7.1).

## Die Verbesserungen

F1 bis F3 sind das Fundament (Bericht §6.1), 1 bis 21 die Einzelverbesserungen (Bericht §6.2), 22 kam später dazu. «Version» ist das Release, das die Verbesserung brachte, oder ihr erstes Stück, wo sie noch läuft.

| Nr. | Verbesserung | Teil | Version | Stand |
| --- | --- | --- | --- | --- |
| F1 | Zweiter Korpus «Allgemein» mit eigener Messlatte (verlorene Wörter, verdächtige Formen; die Referenzseiten tragen die Teile 9 bis 16) | 8 | 4.5.0 | fertig |
| F2 | Messwerte pro Seite, Abschnitt und Dokument | 11 | – | offen |
| F3 | Sicherheitsnetz: Verlust melden (Teil 8), zeilentreue Ausgabe, wo eine Struktur unsicher ist (Teil 12) | 8, 12 | 4.5.0 | läuft |
| 1 | Gedrehten Text lesen statt wegwerfen, Wasserzeichen ausgenommen | 9 | 4.6.0 | fertig |
| 2 | Eine erkannte Grafik verschluckt keinen Fliesstext (Text auf Fotos, Tafeln und getönten Zellen seit `9Cb`; Seitenleisten als Randnotizen: Teil 18) | 9 | 4.6.0 | fertig |
| 3 | Rückfall und Verluste melden | 8 | 4.5.0 | fertig |
| 4 | Scans mit Texterkennung lesen: unsichtbarer Text, Höhen aus der Zeilengeometrie, Wörter zu Zeilen, «enthält Text» pro Seite, ein zeilentreuer einfacher Textweg (Scan-Seiten bekommen seit Teil 8 den einfachen Text) | 17 | 4.5.0 | läuft |
| 5 | Zeichen reparieren: Akzente, Ligaturen, überlappender fetter Text, hochgestellte Zahlen, gesperrte Schrift, weiche Trennstriche, Symbolschriften | 10 | – | offen |
| 6 | Kopf- und Fusszeilen mit Text neben wechselnder Zahl, Seitenzahlen über drei Stellen, kurze Dokumente, Titelblock auf Seite 1 | 14 | – | offen |
| 7 | Rand- und Zeilennummern als eigene Spalte | 14 | – | offen |
| 8 | Silbentrennung ohne Wortliste | 15 | – | offen |
| 9 | Mehr Listenzeichen, erkannt über die Wiederholung am gleichen Einzug | 15 | – | offen |
| 10 | Überschriften: Ebenen aus Nummer und Schriftstufe, «Art. N» mit seinem Titel, kein Satz und kein Betrag als Überschrift, Farbe, Zentrierung, Unterstreichung, Dokumenttitel | 16 | – | offen |
| 11 | Inhaltsverzeichnis an seiner Form erkannt | 16 | – | offen |
| 12 | Seitenleisten und Blöcke nebeneinander: Spalten für Teilbereiche einer Seite | 18 | – | offen |
| 13 | Tabellen ohne Linien: Führungspunkte als Spaltenlücke, sonst zeilentreu | 12 | – | offen |
| 14 | Zahlenformat am Dokument gemessen (Dezimalkomma oder -punkt) | 11 | – | offen |
| 15 | Programmcode und Schrift fester Breite behalten Zeilen und Einrückung | 19 | – | offen |
| 16 | Hochgestellte Absatznummern sind keine Fussnotenzeichen | 15 | – | offen |
| 17 | Schrift von rechts nach links in logischer Reihenfolge (nicht geplant: andere Schriften gehören nicht dazu) | – | – | offen |
| 18 | Ausgabetexte in der Sprache des Dokuments oder neutral (`Labels` seit 4.4.0) | 20 | 4.4.0 | läuft |
| 19 | Zwei Spalten mit Einzügen an der weissen Gasse trennen; Fussnoten pro Spalte | 13 | – | offen |
| 20 | Fussnotenzeichen «(¹)» und «1)», erkannt über die Entsprechung von Zeichen und Note | 15 | – | offen |
| 21 | Fett und kursiv im Fliesstext (in Tabellenzellen seit 4.0.0) | 19 | 4.0.0 | läuft |
| 22 | Kopfzeilen von Tabellen an getönter Fläche und fetter erster Zeile erkennen statt an der Schriftgrösse (nicht aus der Prüfung; vom Eigentümer am 2026-12-23 eingeplant). Am 2026-12-26 erweitert: Linien oder rechteckige Flächen verschiedener Hintergrundfarbe entscheiden, dass etwas eine Tabelle ist; der Inhalt nur, wie eine Zelle gelesen wird; keine Bedingung misst Höhe oder Breite einer Tabellenzelle. Teil 21 heisst seither «Gezeichnete Tabellen und ihre Kopfzeilen» (vorher «Kopfzeilen von Tabellen») und hat zwei Schritte: `21A` Erkennung (zuerst messen, der Eigentümer entscheidet an Beispielen), `21B` Kopfzeilen | 21 | – | offen |

## Zählung

- Teile: 9 von 21 fertig (1 bis 9; Teil 9 in Release 4.6.0, Schritt `9F` gebaut und noch ohne Release), 12 offen (10 bis 21). Als Nächstes das Release, dann Teil 21.
- Verbesserungen: 25 (F1 bis F3 und 1 bis 22). Fertig: 4 (F1, 1, 2, 3). Laufend: 4 (F3, 4, 18, 21). Offen: 17, davon ist 17 nicht geplant.

## Regeln für jeden Teil

Bericht §7.3: zuerst am allgemeinen Korpus messen, eine vermutete Ursache vor dem Entwurf nachweisen, neue Schwellenwerte relativ zu den Messwerten aus Teil 11, keine neuen deutschen Wörter im Code, Richtigkeit ist das Mass, brechende Änderungen werden für 5.0.0 gesammelt, vor jedem Release läuft der Korpusvergleich auf dem Host mit poppler 20.11.
