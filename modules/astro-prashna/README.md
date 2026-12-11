# Prashna

The module builds a chart for the place and instant of a question. The Veda template installs it at `/prashna`. Manual installations can place the figure on another page. The observer menu passes the selected UTC instant and coordinates in a same-origin form. On a direct visit, enter the location, local time and IANA zone. Supply the numeric offset during a repeated local hour.

## Chart and interpretation

The Position block resolves the civil instant. Astronomy supplies the apparent geocentric ephemeris, Lahiri offset, ascendant and mean ascending node. The descending node lies opposite the ascending node. Astrology classifies canonical sidereal longitudes into Rashi and Navamsa, using whole-sign houses in Rashi. Seven classical planets and both nodes share the numbered legend. Northern and southern layouts use the core chart renderer.

The timeline starts at the instant of the question. It shows tithi, karana half-index, nakshatra and yoga over 24 hours. Angular samples are spaced three hours apart. Detected transitions are bracketed to one second in UTC. The calendar weekday (vara) and named karanas are outside this display.

The local reading identifies the lord of Lagna, its house, the Moon's house and whether the Moon occupies the same sign in both charts. The AI task receives those indicators and the requested language.

## Manifest and access

The `chart` permission allows the figure and timeline. `interpret` enables the local reading. Using a configured AI provider additionally requires `explain` and the `explain-prashna` task. The package declares one account tab with a chart section and uses no persistent storage. The calculation request is handled by the selected page placement.

Local readings include versioned reference articles from the Astrology block. The extended AI action uses the same task and access checks as the compact reading. Each section links to its local reference, followed by a synthesis and limitations. See [the interpretation contract](../../docs/veda/interpretation-implementation.md).
