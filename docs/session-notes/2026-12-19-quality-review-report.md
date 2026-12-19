# Qualitätsprüfung pdf-reader: Bericht (2026-12-19, ergänzt 2026-12-20)

Auftrag: `docs/session-notes/2026-12-19-mz-quality-review.md`. Stand der Bibliothek: `develop` 01bdf68 (Release 4.4.1, Profil 33), poppler 26.10. Es wurde nichts am Code geändert.

Zur Umsetzung dient die Roadmap `docs/superpowers/specs/2026-12-04-table-reading-roadmap-design.md` (Stufe 2, Teile 8 bis 20). Sie übernimmt die Vorschläge dieses Berichts und nennt bei jedem Teil die Nummern von hier.

## 1. Das Wichtigste in Kürze

Die Bibliothek wurde an 69 PDFs ausserhalb des bisherigen Korpus geprüft: an den 5 abgelegten Beispielen und an 64 öffentlichen Dokumenten aus dem Internet (wissenschaftliche Texte, Gesetze in sechs Sprachen, Amtsblätter, Gemeindeprotokolle, Geschäftsberichte, Formulare, Folien, Briefe, Lebensläufe, Scans). Amtsblätter und Protokolle kamen am 2026-12-20 dazu.

- **Sie ist robust und schnell.** Kein Dokument brachte sie zum Absturz. Sie braucht etwa 0,1 Sekunden pro Seite.
- **Gewöhnlicher Fliesstext wird gut gelesen, auch in anderen Sprachen.** Schweizer Bundesgesetze lesen sich auf Deutsch, Französisch und Italienisch gleich gut (Note 4 von 5). Ein UNO-Bericht mit 84 Fussnoten kam fast fehlerfrei heraus.
- **Die grössten Schwächen sind keine Feinheiten der Schwellenwerte.** Es sind fehlende Konzepte: Die Bibliothek kennt etwas schlicht nicht (Text über einem Scan, gedrehten Text, Randnummern, Programmcode, Seitenleisten).
- **Am schwersten wiegt, dass Text unbemerkt verloren geht.** Im GAV fehlen die Lohntabellen ganz (6 Seiten). In einem Formular fehlt die Hälfte der Wörter. Von einem gescannten Gemeindeprotokoll bleiben 3 Absätze von 39 Seiten. Die Bibliothek meldet in allen drei Fällen nichts.
- **Zweispaltiger Satz mit Einzügen wird zeilenweise vermischt.** Das deutsche Bundesgesetzblatt ist dadurch unlesbar (Note 1).
- **Die Sprachabhängigkeit ist kleiner als befürchtet, aber vorhanden.** Sie zeigt sich bei Silbentrennung, Inhaltsverzeichnissen und Zahlenformaten.

Mein Vorschlag in einem Satz: zuerst ein zweiter, allgemeiner Korpus mit einer automatischen Prüfung auf verlorenen Text und ein Umbau auf gemeinsame Messwerte (pro Seite gemessen, zu Abschnitten zusammengefasst), danach 21 klar abgegrenzte Verbesserungen (Abschnitt 6).

## 2. Was geprüft wurde

| Gruppe | Dokumente | Beispiele |
| --- | --- | --- |
| Abgelegte Beispiele | 5 | GAV Personalverleih, drei gescannte Verträge und Formulare, ein Datenblatt aus Crystal Reports |
| Wissenschaft und lange Texte | 9 | arXiv-Aufsätze (ein- und zweispaltig), PLOS-Artikel, RFC 9110, ein Lehrbuch mit Programmcode, UNO-Bericht, deutsches Vorlesungsskript |
| Recht, Behörden, andere Sprachen | 13 | Datenschutzgesetz (de, fr, it), Botschaft des Bundesrats (de, fr), UK Act, zwei US-Gesetzesentwürfe, Bundestagsdrucksache, Urteil des Bundesverfassungsgerichts, Genfer Gesetzesentwurf, UNO-Resolution auf Russisch und Arabisch |
| Amtsblätter und Gesetzblätter | 11 | EU-Amtsblatt (DSGVO en und de, Stellungnahme des EWSA en und de, Leitlinien der Kommission, konsolidierte Richtlinie), Journal officiel, zwei Bundesgesetzblätter, zwei Bundestagsdrucksachen |
| Gemeindeprotokolle und Tagesordnungen | 12 | Gemeindeversammlungen (ZH), Einwohnerräte (AG), Conseil communal (VD), Niederschriften (DE), Gemeinderat (AT), Wiener Tagesordnung, Parish Council (UK), City Council (US) |
| Geschäft, Formulare, Gestaltetes | 19 | Formulare (IRS, Kindergeld, Stipendium Schwyz), Rechnung, Geschäftsberichte (Sika, Hochdorf, Berkshire), SBB-Fahrplan, Folien, Handbuch, Magazin, Lebenslauf, Briefe, Scans mit und ohne Texterkennung |

Jedes Dokument wurde umgewandelt und stichprobenweise Seite für Seite mit dem Seitenbild und mit `pdftotext` verglichen. Die Noten (1 unbrauchbar, 5 liest sich wie das Original) sind Urteile aus Stichproben, keine Messung.

Lücken der Stichprobe: Das EU-Amtsblatt der Reihe L ist seit 2014 einspaltig. Zweispaltig geprüft wurden eine Stellungnahme aus der Reihe C und zwei Bundesgesetzblätter. Ein zweispaltiges Amtsblatt L von vor 2014 fehlt (EUR-Lex sperrt automatische Abrufe). Bei 13 der 23 neuen Dokumente ist die Quelladresse in der Liste als unbestätigt markiert. Die Ursachen sind teils im Code nachgewiesen, teils vermutet. Die Detailberichte sagen bei jedem Punkt, was davon gilt.

Die Detailberichte und die Quellenlisten (Adresse jedes PDFs) liegen in `docs/session-notes/2026-12-19-quality-review-findings/`. Die heruntergeladenen PDFs selbst liegen nur im temporären Arbeitsverzeichnis und gehen bei einem Neustart verloren.

## 3. Noten im Überblick

| Dokumentart | Note | Schlimmster Fehler |
| --- | --- | --- |
| Schweizer Gesetze (de, fr, it), Genfer Entwurf | 4 bis 4,5 | Hochgestellte Absatznummern werden zu Fussnotenverweisen |
| UNO-Bericht, Word-Dokumente, Medienmitteilung, Brief | 4 | Briefkopf wird zeilenweise vermischt |
| Geschäftsberichte im Schweizer Stil (Sika, Hochdorf) | 4 | Zahlenwerte um Faktor 1000 falsch (nur in den Daten) |
| Botschaft des Bundesrats (de, fr), Bundestagsdrucksache | 3,5 | Seitenzahlen und Kopfzeilen bleiben im Text |
| Gemeindeprotokolle, digital erstellt | 3 bis 4 | Fette Beschlüsse und Rednernamen werden Überschriften, am Zeilenende zerrissen |
| EU-Amtsblatt einspaltig, Journal officiel | 3 bis 3,5 | Fussnoten «(¹)» werden nicht erkannt und zerreissen Absätze, Kopfzeile bleibt (JORF 232-mal) |
| EU-Amtsblatt zweispaltig (Reihe C) | 2,5 bis 3 | Fussnoten beider Spalten laufen ineinander |
| Wissenschaftliche Aufsätze | 2 bis 3 | Umlaute zerlegt («f¨ur»), Text aus Abbildungen im Fliesstext |
| Folien | 3 | Kein Folientitel ist eine Überschrift |
| GAV (Beispiel) | 3 | Sechs Seiten Lohntabellen fehlen |
| Formulare | 1 bis 4 | Die Hälfte des Texts fehlt (Stipendienformular) |
| US-Gesetzesentwürfe, Urteil mit Randnummern | 2 bis 2,5 | Zeilen- und Randnummern stehen mitten im Satz |
| Lehrbuch mit Programmcode | 2 | Code wird wie Fliesstext umbrochen und damit falsch |
| Lebenslauf mit Seitenleiste, Magazin | 1 bis 2 | Spalten zeilenweise vermischt, eine ganze Seite fehlt |
| Fahrplan | 1 | Keine Tabelle erkannt, Zeiten als Fliesstext |
| Bundesgesetzblatt (zweispaltig) | 1 bis 1,5 | Spalten zeilenweise vermischt, jede Zeile ein eigener Absatz |
| Gescannte Protokolle mit Texterkennung | 1 bis 2 | 99 % des Texts fehlen (Payerne), sonst verschobene Absätze |
| Scans mit Texterkennung (drei der Beispiele) | 1 | Tausende Absätze aus je einem Wort |
| Arabisch | 1 | Jede Zeile steht rückwärts |

## 4. Die Schwächen im Einzelnen

### 4.1 Text geht verloren, ohne dass es jemand merkt

Das ist die schwerste Gruppe, weil der Leser den Fehler nicht sehen kann.

- **Gedrehter Text wird weggeworfen.** Im GAV sind die Seiten 30 bis 35 (Anhang 2, die Lohntabellen) quer gesetzt. Sie fehlen in der Ausgabe ganz, ohne Hinweis.
- **Text über Grafiken wird durch «Grafik im PDF» ersetzt.** Im Stipendienformular des Kantons Schwyz bleiben 494 von 954 Wörtern. In einem Magazin fehlt eine ganze Seite (weisser Text auf einem Foto). Die Ursache ist vermutet: Die Stufe, die Vektorgrafiken erkennt, hält Formularkästen und Hintergründe für Abbildungen.
- **Ein Scan mit wenigen sichtbaren Zeichen verliert fast alles.** Das Protokoll von Payerne (39 Seiten) hat auf einigen Anhangseiten 60 sichtbare Zeichen. Das genügt der Prüfung «enthält Text» (Grenze 20 Zeichen). Die rund 76 000 Zeichen der Texterkennung fallen weg, die Ausgabe besteht aus «Annexe 1», «Annexe 2» und einem dritten Absatz.
- **Der Rückfall auf den einfachen Textweg ist still.** Wenn die Layout-Analyse nichts liefert, nimmt die Bibliothek den einfachen Weg und meldet es nicht.

### 4.2 Scans mit Texterkennung

Drei der fünf Beispiele (Einschreibebogen, Rahmenvereinbarung, Einsatzvertrag) sind Scans mit unsichtbarem Text darüber. Die Ursache ist nachgewiesen:

1. Die Bibliothek ruft poppler so auf, dass unsichtbarer Text übersprungen wird. Die Layout-Analyse erhält 0 Textstücke. Mit dem Schalter `-hidden` sind es beim Einsatzvertrag 187.
2. Der einfache Textweg liefert dann fast jedes Wort als eigene Zeile, weil jedes Wort eine eigene Grösse und Grundlinie hat. So entstehen 2467 Absätze auf 4 Seiten.
3. Der Schalter allein genügt nicht. Im Versuch verschwand der Text danach an einem Filter für «unlesbar kleine Schrift» (5 Pixel): Die Texterkennung meldet die Worthöhe etwa dreimal zu klein. Mit korrigierten Höhen kam aller Text durch, Listen funktionierten, die zwei Spalten blieben aber vermischt.

Das betrifft jedes gescannte Dokument mit Texterkennung, also sehr viele Verträge, Archivalien und Behördenpost. Unter den 12 Gemeindeprotokollen waren 3 solche Scans.

Der einfache Textweg selbst ist schwach: Absatzgrenzen sind um eine Zeile verschoben, Abstimmungsergebnisse («abgegebene Stimmen: 22») stehen neben der falschen Beschriftung, Anwesenheitslisten werden ein einziger Absatz.

### 4.3 Zeichen kommen falsch an

- **Umlaute und Akzente zerlegt:** «f¨ur», «Universit¨at» (206-mal in einem deutschen Vorlesungsskript). Dokumente aus LaTeX mit älteren Schriften sind auf Deutsch kaum lesbar. `pdftotext` setzt die Zeichen richtig zusammen, der von der Bibliothek benutzte Weg nicht.
- **Fetter Text verdoppelt:** «LLeitsätzeeitsätze» im Urteil des Bundesverfassungsgerichts. Das ist eine neue Spielart des bekannten Doppeltext-Problems.
- **Arabisch steht rückwärts.** Schriften von rechts nach links sind heute unbrauchbar. Russisch ist gut.
- **Hochgestellte Zahlen werden normale Ziffern:** aus 10⁹ wird «109». In Tabellen ist das eine falsche Zahl.
- **Ligaturen** («ﬁ») bleiben Sonderzeichen (1053-mal im RFC). Das stört die Suche.
- **Symbolschriften** in Lebensläufen kommen als Buchstaben heraus («z», «È»).
- **Gesperrte Schrift bleibt zerlegt:** «b e s c h l i e s s t :», «T A G E S O R D N U N G» (in 4 Protokollen und im EU-Amtsblatt).
- **Weiche Trennstriche am Zeilenende werden ein Leerzeichen:** «Aus schuss» (134-mal in der deutschen DSGVO).

### 4.4 Seitenmobiliar bleibt im Text

- **Kopfzeilen mit Text und wechselnder Zahl** bleiben stehen: «Drucksache 20/6300 – 12 – Deutscher Bundestag» auf 28 von 28 Seiten, «Chapter K. Title» 95-mal als Überschrift im Lehrbuch, die Fusszeile auf 47 von 48 Folien. Sie zerreissen Absätze am Seitenwechsel.
- **Weitere Formen, die bleiben:** «– 3 –» mit Text daneben (Bundestagsdrucksache, 214 Seiten), «Texte 10 sur 133» (Journal officiel, 232-mal), Blattnummern eines Protokollbuchs («1571»). Die Kopfzeile des EU-Amtsblatts wird dagegen überall entfernt.
- **Vierstellige Seitenzahlen** (Bundesblatt, «6643») werden nicht erkannt. Die Grenze liegt bei drei Stellen. Das trifft jede Botschaft des Bundesrats.
- **Rand- und Zeilennummern** werden in den Satz gewoben: «Representa- 2 tives» (US-Entwürfe), «nur 31 durch» (Urteil). Die Regel für Randnotizen lehnt Zahlen ab.
- **Kurze Dokumente** (unter drei Seiten) bekommen gar keine Kopfzeilen-Erkennung.
- Der umgekehrte Fall kommt auch vor: «MEDIENMITTEILUNG» wird auch auf Seite 1 entfernt, wo es der Titel ist. Ein Stadtratsprotokoll aus den USA verliert so seinen ganzen Titelblock.

### 4.5 Spalten und Lesereihenfolge

- **Zwei Spalten mit Einzügen werden nicht getrennt.** Im Bundesgesetzblatt laufen die Zeilen beider Spalten ineinander: «Der Bundestag hat mit Zustimmung des Bundes- der Absetzung für Abnutzung…». Im längeren der beiden Blätter (112 Seiten) wird zudem jede Zeile ein eigener Absatz. poppler liefert die Textstücke sauber pro Spalte, der Fehler liegt also in der Bibliothek. Vermutete Ursache: Die Spaltenerkennung verlangt, dass die Zeilen der rechten Spalte an derselben Stelle beginnen. Änderungsgesetze rücken aber «a)», «aa)» und Zitate ein. Bündig gesetzte Spalten (EU-Amtsblatt Reihe C) werden richtig gelesen, auch unter einem Titel über die ganze Breite.
- **Fussnoten unter zwei Spalten** laufen ineinander oder werden eine falsche Tabelle.
- **Seitenleisten und nebeneinander stehende Blöcke** werden zeilenweise vermischt: Lebenslauf («EXPERIENCE MY LIFE PHILOSOPHY»), Briefkopf, Magazin, Unterschriftenblock, Titelblock von Formularen. Die Spaltenanalyse erwartet Spalten, die über den grössten Teil der Seite laufen (vermutet).
- **Text aus Abbildungen** (Achsenbeschriftungen, Kästchen in Diagrammen) läuft in den Fliesstext. Um eine Abbildung oben in einer Spalte bricht die Reihenfolge.

### 4.6 Überschriften

- **Alle auf einer Ebene:** Die 66 Überschriften des GAV sind alle Ebene 1. «Art. 12» steht als eigener Absatz über seinem Titel.
- **Falsche Überschriften** aus kurzen fetten Zeilen: «Total $93.50», die Unterschrift eines Briefs, fette Summenzeilen einer Erfolgsrechnung, Bildlegenden.
- **Verpasste Überschriften:** fette Zwischentitel in Textgrösse, Folientitel, farbige Titel (Farbe wird nicht ausgewertet), ein Titel, dessen Stil nur einmal vorkommt («Diploma Supplement»).
- **Titel des Dokuments** oft falsch: das Datum, eine Copyright-Zeile oder die Autorenzeile.
- **Fette Sätze werden Überschriften und reissen am Zeilenende:** In Protokollen sind Beschlüsse und Abstimmungsergebnisse fett gesetzt. Daraus wird «# Der Antrag wurde … an-» und danach ein Absatz «genommen.». Fette Rednernamen werden Überschriften der Ebene 1, gleichrangig mit den Traktanden (etwa 110 im Einwohnerrat Zofingen).
- **Zentrierte und unterstrichene Titel** werden nicht gesehen. Ein Protokoll aus Österreich hat auf 7 Seiten keine einzige Überschrift.
- **Rechtstexte bleiben flach:** Im EU-Amtsblatt sind Kapitel, Abschnitt und Artikel alle Ebene 1, «Article 1» steht getrennt von seinem Titel. Dasselbe Muster wie beim GAV.
- **Eingerückte Titel am Absatzanfang** («Biomass data. Biomass data were collected…») nehmen die ganze erste Zeile mit.

### 4.7 Listen

- Nur wenige Aufzählungszeichen sind bekannt (•, –, -). «·», gezeichnete Punkte und «(a)», «(i)» sind keine Listen. Die Punkte kleben dann zu Absätzen zusammen (GAV: 29 Punkte in 13 Absätzen).
- Schweizer Listen («a.», «1.», verschachtelt) sind dagegen einwandfrei.

### 4.8 Tabellen

- **Tabellen ohne Linien** werden oft verpasst: Führungspunkte («Umsatz ........ 12»), Fahrplan, Rechnungspositionen, Erfolgsrechnung eines englischen Abschlusses.
- **Wenn eine Tabelle misslingt, ist das Ergebnis schlechter als gar kein Versuch:** Zeilen kleben zu Fliesstext, oder eine Zelle enthält einen ganzen Block als Wortsalat (IRS 1040).
- **Englische Zahlen bekommen falsche Werte:** «26,041» wird als 26,041 statt 26 041 gespeichert. Der Text liest sich richtig, die Daten sind um Faktor 1000 falsch. Das trifft auch englische Berichte von Schweizer Firmen.
- **Eine ganzseitige Tabelle mit Linien** (namentliche Abstimmung, Zofingen) wird ein einziger Absatz. Wer wie gestimmt hat, ist nicht mehr lesbar. Die Ursache ist nicht geklärt.
- Tabellen im Stil der Schweizer Finanzberichte funktionieren gut, auch auf Englisch. Kopfblöcke von Protokollen (Datum, Ort, Vorsitz) mit fetten Beschriftungen werden saubere Tabellen, ebenso die Synopse einer Bundestagsdrucksache.

### 4.9 Silbentrennung

Die Regel ist deutsch: Ein Trennstrich am Zeilenende fällt weg, wenn die nächste Zeile klein beginnt, ausser nach einer festen Liste deutscher Wörter («und», «oder», …). Folgen in anderen Sprachen: «Englishto-German», «highlevel», «celuici», «avantprojet», «vis-àvis», «sousdirecteur». Eine am Zeilenende umbrochene Internetadresse verliert ihre zweite Hälfte.

### 4.10 Inhaltsverzeichnisse und Fussnoten

- Ein Inhaltsverzeichnis wird am Titelwort erkannt. «CONTENTS» ist nicht bekannt, die Einträge werden Absätze. «Table des matières» und «Inhaltsverzeichnis» werden zweispaltige Tabellen. Mehrzeilige Einträge werden Überschriften.
- Hochgestellte Absatznummern der Bundesgesetze werden zu Fussnotenverweisen, wenn auf der Seite eine Fussnote mit derselben Nummer steht. In allen drei Sprachen gleich.
- **Die Fussnoten des EU-Amtsblatts werden nie erkannt.** Das Zeichen ist dort «(¹)», eine hochgestellte Ziffer in normalen Klammern. Die Noten werden Absätze, zwei kleben zusammen, und sie zerreissen den Erwägungsgrund, der über die Seite läuft (7-mal in der englischen DSGVO). Bekannt ist bereits, dass auch die Form «1)» nicht gelesen wird.
- **Hervorhebungen im Fliesstext gehen verloren.** Fett und kursiv werden nur in Tabellenzellen bewahrt. In Protokollen trägt Fett aber Bedeutung (Rednername am Absatzanfang, «Beschluss:»).

### 4.11 Programmcode und Formulare

- **Programmcode** hat kein eigenes Konzept. Zeilen werden wie Fliesstext zusammengezogen, Einrückungen gehen verloren. Python-Code wird dadurch falsch.
- **Formulare** bleiben zeilenweise lesbar, aber Ankreuzfelder werden in die Frage gewoben («Kindergeld bean- ja nein tragt»), und Beschriftung und Wert kleben zusammen. Ausgefüllte Werte sind in der Ausgabe vorhanden.

## 5. Schwellenwerte, Sprache und Aufbau des Codes

### 5.1 Schwellenwerte (Ziel 3)

Der Code enthält rund 311 Schwellenwerte. Sie sind fast alle sauber benannt.

| Art | Anzahl | Urteil |
| --- | --- | --- |
| Relativ (in Zeilenhöhen, Schriftgrössen, Seitenanteilen) | etwa 115 | gut, allgemein verwendbar |
| Zählwerte, Zeichen- und Wortgrenzen, Anteile | etwa 127 | teils allgemein, teils auf den Korpus abgestimmt |
| Absolut in Pixeln oder Punkt | etwa 69 | 37 harmlos (Toleranzen von wenigen Pixeln), 28 sollten mit der Schrift mitwachsen, 4 sollten am Dokument gemessen werden |

- **Die riskantesten absoluten Werte** stecken in der Spaltenerkennung: 200 Pixel Mindestbreite einer Textspalte, 12 Pixel Spaltenabstand, 150 Pixel Abstand zwischen Textzellen. Sie passen zu A4 mit 10 bis 12 Punkt Schrift.
- **Im Test zeigte sich das kaum:** Folien, US-Letter und ein Handbuch mit 8 Punkt Schrift machten keine Schwellenwert-Fehler sichtbar. Die absoluten Werte sind ein Risiko, aber nicht das Hauptproblem.
- **Zeichen- und Wortgrenzen** (zum Beispiel «höchstens 40 Zeichen», «8 Zeilen mit 45 Zeichen») hängen von Sprache und Spaltenbreite ab. Sie gehören in Anteile der gemessenen Zeilenbreite umgerechnet.
- **Dieselbe Grösse wird mehrfach gemessen:** die Schriftgrösse des Fliesstexts an etwa 9 Stellen, der Zeilenabstand in 9 Stufen, die übliche Zeilenbreite auf 4 Arten. Das ist der Ansatzpunkt für den Umbau.

### 5.2 Sprache (Ziel 3)

Vieles läuft schon über die einstellbaren «Konventionen». Fest im Code stehen noch:

- die deutschen Bindewörter der Silbentrennung und «und/oder» in Tabellenzeilen,
- deutsche Titel von Verzeichnissen, «n.a.» und «k.A.» für fehlende Werte,
- die Annahme «nach einer Nummer folgt ein grossgeschriebenes Wort» (gilt für deutsche Substantive),
- Zahlenmuster mit Apostroph und Punkt an vier Stellen. Dokumente mit Dezimalkomma werden dort falsch gelesen. Ein Feld für das Dezimalzeichen fehlt in den Konventionen.
- die deutschen Texte der Ausgabe («Abbildung im PDF») als Standard auch in englischen Dokumenten.

Die meisten dieser Angaben lassen sich **am Dokument messen** statt vorgeben: Tausender- und Dezimalzeichen aus den Zahlen des Dokuments, das Wort vor der Seitenzahl aus der Wiederholung, ein Inhaltsverzeichnis aus seiner Form (Einträge mit Seitenzahl am rechten Rand). Für den Rest genügen kleine Wortlisten pro Sprache, die man wählen kann.

Die zweite Runde (Amtsblätter, Protokolle) bestätigt das Bild: Dort scheitert die Erkennung an festen Formen statt an Messwerten. Eine Spalte wird am gemeinsamen Zeilenanfang erkannt, ein Fussnotenzeichen an seiner Schreibweise, eine Überschrift an Fettdruck allein.

### 5.3 Aufbau (Ziel 6)

Der Ablauf heute: Layout lesen und vermessen, dann 16 Stufen in fester Reihenfolge, dann Verweise und Tabellenbedeutung. Fünf Stufen und mehrere Zusätze im Tabellenbau sind speziell für Finanzberichte (Kontonummern, Randziffern, Betragslisten).

Was fehlt:

- **Ein gemeinsames Massblatt des Dokuments.** Jede Stufe misst für sich.
- **Eine Einschätzung der Sicherheit.** Eine unsichere Tabelle wird trotzdem als Tabelle ausgegeben oder zu Fliesstext verklebt. Es gibt keinen lesbaren Mittelweg.
- **Eine Einordnung der Seite.** Eine Formularseite, eine Folie und eine Textseite durchlaufen dieselben Regeln.

## 6. Vorschläge

### 6.1 Erster Schritt: Fundament (vor allen Einzelverbesserungen)

Die Einzelverbesserungen unten lassen sich ohne dieses Fundament nicht sicher umsetzen, weil heute nur die Tabellen der Finanzberichte gemessen werden. Ich schlage drei Teile vor, in dieser Reihenfolge.

**F1. Zweiter Korpus «Allgemein» mit eigener Messlatte.**
- Die 64 öffentlichen Dokumente dieser Prüfung als Grundstock (Quellen sind festgehalten; unbestätigte Adressen sind vor der Aufnahme zu prüfen), getrennt vom bisherigen Korpus. Der bisherige bleibt unverändert der Massstab für bs-docs.
- Eine automatische Prüfung pro Dokument, die ohne Handarbeit auskommt:
  - **Verlorener Text:** Jedes Wort aus `pdftotext` muss in der Ausgabe vorkommen. `pdftotext` liest auch den unsichtbaren Text eines Scans mit. Diese eine Zahl hätte die fehlenden Lohntabellen, das halbe Formular und das Protokoll mit 99 % Verlust sofort gezeigt.
  - **Verdächtige Formen:** Absätze aus einem Wort, wiederholte Zeilen am Seitenanfang, zerlegte Akzente, gesperrte Buchstaben, Überschriften, die mit einem Trennstrich enden.
- Für wenige Seiten pro Dokumentart eine von Hand geprüfte Referenz, wie heute bei den Tabellen.
- Die privaten Beispiele (Verträge) gehören nicht ins Repository. Sie können lokal als dritter Korpus dienen.

**F2. Ein gestuftes Massblatt: Seite, Abschnitt, Dokument.**
- Einmal messen, überall verwenden: Schriftgrösse und Zeilenabstand des Fliesstexts, übliche Zeilenbreite, Ziffernbreite, Textrahmen, Spaltenmodell, Zahlenformat.
- **Nicht ein Wert pro Dokument.** Zusammengesetzte Dokumente würden sonst scheitern, weil ein Mittelwert zu keinem Teil passt. Beispiele aus der Stichprobe: der GAV mit quer gesetztem Anhang, die Botschaft mit angehängtem Gesetzesentwurf, der Geschäftsbericht mit Jahresrechnung in kleiner Tabellenschrift, Folien mit Kapitel- und Inhaltsfolien. Deshalb vier Stufen:
  1. **Gemessen wird pro Seite.** Jeder Wert trägt mit, auf wie vielen Zeilen er beruht.
  2. **Abschnitte entstehen aus den Seiten.** Aufeinanderfolgende Seiten mit übereinstimmenden Werten bilden einen Abschnitt. Ein Wechsel von Seitenformat oder Ausrichtung, Fliesstextgrösse oder Spaltenmodell beginnt einen neuen. Der Abschnitt wird gemessen, nicht aus der Kapitelgliederung erraten.
  3. **Abgefragt wird die feinste Stufe mit genug Belegen.** Eine Seite mit wenig Text (Titelseite, Tabellenseite, Folie mit drei Zeilen) übernimmt die Werte ihres Abschnitts, ein unklarer Abschnitt die des Dokuments.
  4. **Bereiche innerhalb einer Seite** (Seitenleiste, Kasten, Tabelle) bekommen bei Bedarf später eine eigene Stufe darunter (zusammen mit Nr. 12).
- **Ansätze dazu gibt es im Code schon,** jede Stufe macht es aber für sich. `DigitWidths` misst pro Seite. `BodyEdges` übernimmt bei zu wenig Text die Ränder der nächsten passenden Seite. Die Kopfzeilen-Erkennung sucht Wiederholungen über Seiten hinweg. Das Massblatt führt diese Logik an einer Stelle zusammen.
- Die 28 absoluten Schwellenwerte und die Zeichengrenzen werden in diesen Einheiten ausgedrückt.
- Das ist intern machbar, ohne die öffentliche Schnittstelle zu brechen. Für Dokumente aus einem Guss, also auch den bisherigen Korpus, fallen alle Seiten in einen Abschnitt, und die Ergebnisse ändern sich kaum. Jede Abweichung wird wie bisher geprüft.

**F3. Sicherheitsnetz «nichts verlieren, im Zweifel Zeile für Zeile».**
- Am Ende prüft die Bibliothek selbst, ob aller Text angekommen ist, und meldet Lücken.
- Wo eine Erkennung unsicher ist (Tabelle, Spalten, Formularbereich, Fussnoten unter zwei Spalten), gibt sie den Bereich zeilentreu aus: jede Zeile des Originals eine Zeile, in der Reihenfolge des Originals. Das ist weniger schön, aber lesbar. Es entspricht Ziel 4.

Erst danach lohnt sich eine **grobe Einordnung der Seiten** (Fliesstext, Tabellenseite, Formular, Folie, Scan). Sie wählt, welche Stufen laufen. Die Finanzstufen werden so zu einem Paket, das nur auf passenden Seiten läuft. Die Grundlage dafür (Stufen nennen ihre Vorgänger und Nachfolger) ist seit 4.4.0 vorhanden. Eigene Profile pro Dokumentart, die ein Projekt von Hand wählt, halte ich nicht für nötig.

### 6.2 Einzelverbesserungen

Nutzen und Aufwand sind Schätzungen. «Risiko» meint die Gefahr für die Ergebnisse von bs-docs.

| Nr. | Verbesserung | Nutzen | Aufwand | Risiko |
| --- | --- | --- | --- | --- |
| 1 | **Gedrehten Text lesen** statt wegwerfen (quer gesetzte Tabellenseiten), Wasserzeichen ausgenommen | hoch | mittel | klein |
| 2 | **Text unter Grafiken behalten:** Eine erkannte Grafik darf keinen Fliesstext verschlucken | hoch | mittel | mittel |
| 3 | **Rückfall und Verluste melden** (heute still) | mittel | klein | keines |
| 4 | **Scans mit Texterkennung lesen:** unsichtbaren Text einlesen, Höhen aus der Zeilengeometrie, Wörter zu Zeilen fügen. Die Prüfung «enthält Text» pro Seite statt pro Dokument, damit wenige sichtbare Zeichen den Scan nicht verdecken. Den einfachen Textweg zeilentreu machen | hoch | gross | klein (eigener Weg) |
| 5 | **Zeichen reparieren:** Akzente mit dem Buchstaben verbinden, Ligaturen auflösen, überlappenden fetten Text einmal lesen, hochgestellte Zahlen kennzeichnen, gesperrte Schrift zusammenziehen, weiche Trennstriche als Trennung lesen | hoch | mittel | klein |
| 6 | **Kopf- und Fusszeilen mit Text und wechselnder Zahl** entfernen («– 3 –» mit Text, «Texte 10 sur 133»), Seitenzahlen mit mehr als drei Stellen, auch in kurzen Dokumenten. Auf der ersten Seite bleibt ein wiederholter Titelblock stehen | hoch | mittel | mittel |
| 7 | **Rand- und Zeilennummern** als eigene Spalte erkennen und vom Text trennen | mittel | mittel | klein |
| 8 | **Silbentrennung ohne Wortliste:** Ein Wort wird zusammengezogen, wenn es im Dokument auch ungetrennt vorkommt, sonst bleibt der Strich. Internetadressen bleiben ganz | mittel | klein | mittel |
| 9 | **Mehr Listenzeichen:** «·», gezeichnete Punkte, «(a)», «(i)». Erkennung über die Wiederholung am gleichen Einzug statt über eine feste Zeichenliste | mittel | klein bis mittel | klein |
| 10 | **Überschriften:** Ebenen aus Nummer und Schriftstufe, «Art. N» mit seinem Titel verbinden, keine Überschrift aus Zeilen mit Betrag oder in Tabellennähe, kein ganzer fetter Satz als Überschrift (Satzende, mehrere Zeilen), Farbe, Zentrierung und Unterstreichung als Merkmal, Dokumenttitel | hoch | gross | mittel |
| 11 | **Inhaltsverzeichnis an der Form erkennen** (Einträge, Führungspunkte, Seitenzahl rechts), nicht am Titelwort | mittel | mittel | klein |
| 12 | **Seitenleisten und Blöcke nebeneinander:** Spalten auch für Teilbereiche einer Seite | hoch | gross | mittel |
| 13 | **Tabellen ohne Linien:** Führungspunkte als Spaltenlücke lesen. Misslingt die Tabelle, zeilentreu ausgeben (F3) | mittel | mittel | mittel |
| 14 | **Zahlenformat am Dokument erkennen** (Komma oder Punkt als Dezimalzeichen) | mittel | klein | klein |
| 15 | **Programmcode und Schrift fester Breite:** Zeilen und Einrückung erhalten, als eigener Block | mittel | mittel | klein |
| 16 | **Hochgestellte Absatznummern** von Fussnotenzeichen unterscheiden (fortlaufend am Absatzanfang) | mittel | klein | mittel |
| 17 | **Schrift von rechts nach links:** Zeilen in logische Reihenfolge bringen | nur für diese Sprachen | mittel | keines |
| 18 | **Ausgabetexte:** Sprache der Beschriftungen am Dokument wählen oder neutral halten | klein | klein | keines |
| 19 | **Zwei Spalten mit Einzügen trennen** (Gesetzblätter): Die Spalte wird an der durchgehenden weissen Gasse erkannt, nicht am gemeinsamen Zeilenanfang. Fussnoten unter Spalten pro Spalte lesen | hoch | mittel | mittel |
| 20 | **Fussnotenzeichen in weiteren Formen:** «(¹)» und «1)». Erkennung über die Entsprechung von Zeichen im Text und Note am Seitenfuss statt über eine feste Form | mittel | mittel | mittel |
| 21 | **Fett und kursiv im Fliesstext bewahren** (heute nur in Tabellenzellen). Voraussetzung dafür, dass ein Projekt Redebeiträge und Beschlüsse auszeichnen kann | mittel | mittel | klein |

### 6.3 Empfohlene Reihenfolge

1. **F1** (Korpus und Verlustprüfung) und **Nr. 3** (melden). Damit wird alles Weitere messbar.
2. **Nr. 1, 2, 5:** Text, der fehlt oder verstümmelt ist. Das sind die Fehler, die ein Leser nicht selbst ausgleichen kann.
3. **F2** (gestuftes Massblatt), zusammen mit **Nr. 14**.
4. **F3** (Sicherheitsnetz), danach **Nr. 13**.
5. **Nr. 6, 7, 8, 9, 16, 19, 20:** abgegrenzte Lesefehler im Fliesstext. Nr. 19 zuerst, weil sie ganze Dokumente unlesbar macht.
6. **Nr. 4** (Scans) als eigenes Vorhaben. Es öffnet eine grosse neue Dokumentklasse.
7. **Nr. 10, 11, 12:** die grossen Brocken, die das Massblatt voraussetzen.
8. **Nr. 15, 17, 18, 21** nach Bedarf.

## 7. Neue Dokumentarten (Ziel 5)

| Art | Lohnt es sich? | Begründung |
| --- | --- | --- |
| **Scans mit Texterkennung** | ja | Kein eigener Dokumenttyp, sondern ein anderer Leseweg. Er berührt die übrigen Dokumente nicht. Sehr häufig. |
| **Formulare** | ja, in bescheidener Form | Ziel ist «lesbar Zeile für Zeile, nichts verloren», nicht eine Erkennung von Feld und Wert. Das ist dasselbe Sicherheitsnetz wie F3 und gefährdet nichts. Formulare sind billig erkennbar (Eintrag in den PDF-Angaben, viele kleine Kästen). |
| **Folien** | ja, klein | Erkennbar an Querformat und gleichem Titelstil oben auf jeder Seite. Es braucht nur «erste grosse Zeile ist der Titel» und Nr. 6. |
| **Gemeindeprotokolle** | kein eigener Typ | Die Fehler sind allgemein (Scans, fette Sätze als Überschriften, Titelblock, Hervorhebungen). Redebeiträge und Beschlüsse kann ein Projekt mit den bestehenden eigenen Blockarten auszeichnen (`speaker-turn`, `decision`), ohne Änderung am Datenformat. Dafür braucht es Nr. 21. |
| **Amtsblätter und Gesetzblätter** | kein eigener Typ | Es fehlen Nr. 19 (Spalten mit Einzügen) und Nr. 20 (Fussnotenzeichen). Beides hilft auch anderen Dokumenten. |
| **Briefe, Lebensläufe, Magazine** | kein eigener Typ | Ihnen fehlt Nr. 12 (Seitenleisten). Das hilft allen Dokumenten. |
| **Fahrpläne, dichte Tabellen ohne Linien** | vorerst nein | Hoher Aufwand, geringe Verbreitung. Mit F3 werden sie wenigstens zeilentreu lesbar. |
| **Schrift von rechts nach links** | nur bei Bedarf | Abgegrenzt, aber ohne Nutzen für die heutigen Anwender. |

Die Gefahr für die bisherigen Dokumente liegt nicht in neuen Arten, sondern in Änderungen an gemeinsamen Regeln (Nr. 6, 8, 10, 12). Dort entscheidet wie bisher der Vergleich auf beiden Korpora.

## 8. Offene Punkte dieser Prüfung

- Vermutete Ursachen sind vor der Umsetzung nachzuweisen, vor allem bei Nr. 2 (Text unter Grafiken), Nr. 12 (Seitenleisten) und Nr. 19 (Spalten mit Einzügen). Ungeklärt ist auch, warum die ganzseitige Abstimmungstabelle von Zofingen nicht gelesen wird.
- Die absoluten Schwellenwerte wurden im Code gezählt, aber nicht gezielt mit sehr grosser oder sehr kleiner Schrift geprüft. Die wenigen Dokumente dieser Art zeigten keine Fehler.
- Ein zweispaltiges EU-Amtsblatt der Reihe L (vor 2014) und A5-Broschüren fehlen in der Stichprobe.
- Ein Befund der ersten Runde ist zu präzisieren: Kopfzeilen werden nicht generell schlecht entfernt. In den Protokollen und im EU-Amtsblatt gelingt es, in einem Fall zu eifrig. Es bleiben die Formen mit Text neben einer wechselnden Zahl.
- Die Prüfung lief nur mit poppler 26.10. Der Host von bs-docs hat 20.11.
