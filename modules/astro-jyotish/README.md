# Natal Jyotish

The Veda template registers the public figure at `/jyotish`. A standalone installation can place the same module in the base theme. The sky menu supplies the selected observer coordinates. Enter the birth date, time and IANA zone independently, with the offset for an ambiguous local hour.

## Calculations and diagrams

The Astronomy block supplies the tropical apparent ephemeris and Lahiri ayanamsa. The Astrology block produces the sidereal frame and the sixteen supported Parashari sign maps. D1 appears beside a selectable division in northern or southern layout. Whole-sign houses, the seven classical planets and both mean lunar nodes use one numbered legend.

Vimshottari and Yogini use a 365.25-day year. The first displayed period starts at birth. Expand a period to see its UTC subperiod boundaries. Yogini withholds periods when rounding changes the source nakshatra. The Shadbala chart compares positional strength (Sthana Bala) on a common virupa scale. A table includes directional, natural and aspect strengths. The module uses a partial calculation and issues no six-part total.

## Profile, permissions and storage

The manifest declares one account tab with input data, calculation, history and comparison. An account holder can use their profile birthday, save their private birth details, recall a stored calculation and compare two snapshots. History records the method result and the source ephemeris version. Saved records belong to the account and method on both supported database engines.

The guest grant is `chart`. Traditional interpretation requires `interpret`. The AI task `explain-jyotish` also requires `explain` and a configured provider. Only the local indicators and language are sent to that task.

The Ashtakavarga worksheet uses the D1 Lagna and the seven classical D1 signs from the current or recalled figure. The shared Astrology operation supplies the raw Bhinna points and twelve Sarva totals. The diagram has a fixed 0–56 scale. The table shows each planet's contribution and the grand total of 337. Local interpretation and the AI evidence identify all signs tied for the highest and lowest totals. Existing private snapshots supply the D1 inputs on recall.

Local readings include versioned reference articles from the Astrology block. The extended AI action uses the same task and access checks as the compact reading. Each section links to its local reference, followed by a synthesis and limitations. See [the interpretation contract](../../docs/veda/interpretation-implementation.md).

An account with interpretation access can request a local or AI reading directly from its saved chart. Analysis compares the reference indicators of two owned snapshots locally. Each choice uses the original chart data and current rules. See [saved interpretation and comparison](../../docs/veda/interpretation-implementation.md).
