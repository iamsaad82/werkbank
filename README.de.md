# Werkbank

![License: GPL-2.0-or-later](https://img.shields.io/badge/license-GPL--2.0--or--later-blue)
![Version 0.12.2](https://img.shields.io/badge/version-0.12.2-informational)
![WordPress 6.2+](https://img.shields.io/badge/WordPress-6.2%2B-21759b?logo=wordpress&logoColor=white)
![PHP 7.4+](https://img.shields.io/badge/PHP-7.4%2B-777bb4?logo=php&logoColor=white)
![Node 18+](https://img.shields.io/badge/Node.js-18%2B-5fa04e?logo=nodedotjs&logoColor=white)
![MCP](https://img.shields.io/badge/protocol-MCP-121416)
![Status: early](https://img.shields.io/badge/status-early-orange)

![Die Werkbank-Seite in WordPress](docs/werkbank.png)

Befristeter MCP-Zugang zu einer WordPress-Seite, für Umbauten mit Claude. Von [pxl.systems](https://pxl.systems). English: [README.md](README.md)

Lizenz: GPL-2.0-or-later. Keine Gewähr, vor jedem Einsatz eine Sicherung anlegen.

## Installieren

1. **WordPress:** [werkbank.zip](https://github.com/iamsaad82/werkbank/releases/latest/download/werkbank.zip) unter Plugins → Installieren → Plugin hochladen, aktivieren. Genau diese Datei nehmen: „Source code (zip)“ und „Download ZIP“ von GitHub lehnt WordPress ab („kein gültiger Header“). Ab 0.12.0 erscheinen neue Versionen unter „Plugins“ wie jedes Update: Die Seite fragt dafür die GitHub-Releases bei `api.github.com` ab, du klickst auf „Jetzt aktualisieren“.
2. **Claude**, einmal je Computer: in Claude Desktop [werkbank.mcpb](https://github.com/iamsaad82/werkbank/releases/latest/download/werkbank.mcpb) doppelklicken, für Claude Code `npm install -g github:iamsaad82/werkbank && werkbank setup`.
3. **Verbinden:** in Claude „Verbinde example.com mit der Werkbank“ schreiben, im Browser auf **Erlauben** klicken. Kein Schlüssel zum Kopieren.

## Einsatz
1. Sicherung der Kundenseite anlegen (Hoster oder `wp db export` + `wp-content`).
2. Plugin als ZIP installieren und aktivieren.
3. Werkzeuge → Werkbank: Schlüssel erzeugen, den angezeigten Befehl im Terminal ausführen.
4. In einer neuen Claude-Sitzung arbeiten.
5. Zugang sperren, Plugin löschen, `claude mcp remove werkbank`.

## Grenzen
- Der Schlüssel wirkt wie ein Admin-Zugang. Er führt selbst keinen PHP-Code aus und schreibt keine beliebigen Dateien, aber Inhalte dürfen Skripte enthalten und Abilities anderer Plugins können mehr. Für PHP: SSH mit WP-CLI.
- Neue Plugins installieren nur, wenn es beim Erzeugen des Schlüssels angehakt ist.
- Nicht öffentliche Inhaltstypen (Bestellungen, Formulareinträge, Code-Schnipsel) sind gesperrt.
- Installieren und Aktualisieren von Plugins lässt sich nicht zurücknehmen.
- Geheimnisse in Einstellungen werden verborgen (Erkennung am Namen, nicht vollständig).

## Seite in WordPress

Unter Werkzeuge → Werkbank: Status des Zugangs mit Sperren, wartende Freigaben, Änderungen mit Zurücknehmen und neue Schlüssel. Die Schriften in `werkbank/assets/` (OFL) liegen bei, es wird nichts von fremden Servern geladen.

## SSH
Wenn der Hoster es anbietet, eigenen Schlüssel dort hinterlegen (kein Passwort weitergeben).
Was pro Kunde per SSH nötig war, wandert als Werkzeug in dieses Plugin.

## Gestalten und ansehen

`get_design` liest das Theme, `preview_link` zeigt Entwürfe 1 Stunde ohne Anmeldung (für Screenshots), dazu Vorlagen, globale Stile, Seiten-CSS, Bild-Upload und Menüs.

## Baukästen

`page_outline` und `element_change` arbeiten mit Elementor, Divi 4 und 5, WPBakery, Bricks (nur ändern) und Blöcken. Mit installiertem Elementor 4.4.4 geprüft (klassische Widgets: lesen, ändern, kopieren, undo), nicht mit Atomic-Elementen. Divi, WPBakery und Bricks nur am Datenformat. YOOtheme, Beaver: nur `get_content` und `update_content`.

## Finden

`find_text` sagt, wo ein Text steht: Seiten, Baukasten-Layouts, Vorlagen, Menüs, Widgets, Theme-Einstellungen und CSS.

## Updates vorher prüfen

`update_check` zeigt, was gegen offene Plugin-Updates spricht: Voraussetzungen, fehlende Lizenz, Sprünge der Hauptversion, zusammengehörige Plugins und solche, zu denen WordPress nichts weiß. Es führt nichts aus und sagt Konflikte nicht sicher voraus.

## Rankingschutz beim Umbau

`seo_snapshot` hält vorher fest, was Suchmaschinen sehen: Adressen, Titel, Beschreibung, erste Überschrift, noindex. `seo_compare` zeigt nach dem Umbau, was fehlt oder sich geändert hat. `redirects` legt dauerhafte Weiterleitungen an, nur auf die eigene Website. Dafür entsteht ein kleines Plugin, das auch ohne die Werkbank weiterleitet. Höchstens 500 Adressen, Weiterleitungen nur für Pfade ohne Query.

## Übergabebericht

Auf der Seite in WordPress: „Übergabebericht öffnen“, dann drucken oder als PDF sichern. Drin stehen die Zusammenfassung (`report_summary`), der Vorher-Nachher-Vergleich, alle geltenden Änderungen, ob der Zugang gesperrt ist und was auf der Website bleibt. Vor dem Löschen des Plugins sichern.

## Andocken

`list_abilities` und `run_ability` nutzen, was Plugins über die WordPress-Abilities anbieten. `rest_get` liest REST-Routen. Löschende und personenbezogene Zugriffe sind gesperrt, Abilities haben kein undo.

## Direkt oder mit Freigabe

Beim Schlüssel wählen. **Direkt** (Standard): Claude ändert auch Live-Seiten, baut größere Umbauten an einer Kopie und stellt sie mit `go_live` live, alles mit undo. **Mit Freigabe**: Live-Seiten sind gesperrt, live stellt nur ein Mensch unter Werkzeuge → Werkbank. CSS, Menüs, Vorlagen und Theme-Einstellungen wirken in beiden Fällen sofort.

## Inhaltstypen

`list_types`, `save_post_type` (mit Feldern), `save_taxonomy`, `remove_type`, `list_terms`, `save_term`, `set_terms`. Eigene Typen registriert ein kleines Plugin `werkbank-inhaltstypen`, das auf der Kundenseite bleibt. Felder ausgeben mit `[feld name="..."]`.

## Mehrere Websites

`hub/werkbank.mjs` ist die Zentrale: eine MCP-Verbindung für alle Seiten, jedes Werkzeug verlangt `site`.

    claude mcp add --scope user werkbank -- node /pfad/zu/werkbank.mjs
    werkbank connect kunde.de         # Browser öffnet sich, Erlauben klicken
    werkbank add https://kunde.de     # ohne Browser: Schlüssel aus WordPress einfügen
    werkbank check                    # alle Seiten mit Updates und Ablauf
    werkbank remove kunde.de

Zugänge liegen in `~/.config/werkbank/sites.json` (Rechte 600).

Die Werkzeugliste der Zentrale steht fest in `hub/tools.json`, Seiten können sie nicht ändern. Nach Änderungen an den Werkzeugen die Datei aus `tools/list` einer eigenen Testseite neu erzeugen und zusammen mit `werkbank.mjs` kopieren.
